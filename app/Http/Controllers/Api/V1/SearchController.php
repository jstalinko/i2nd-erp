<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SearchProductsRequest;
use App\Models\Branch;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\PublicApi\PublicCatalogQueryService;
use App\Services\PublicApi\PublicCompanyResolver;
use App\Services\PublicApi\PublicSlugHelper;
use App\Services\PublicApi\PublicStockAvailabilityService;
use App\Support\ApiResponse;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

class SearchController extends Controller
{
    public function __construct(
        private readonly PublicCompanyResolver $companyResolver,
        private readonly PublicCatalogQueryService $catalogQuery,
        private readonly PublicStockAvailabilityService $stockService,
    ) {}

    public function __invoke(SearchProductsRequest $request): JsonResponse
    {
        $company = $this->companyResolver->resolve();
        if ($company === null) {
            return ApiResponse::success(['products' => []]);
        }

        $settings = $this->companyResolver->resolvedSettings($company);
        $validated = $request->validated();

        $perPage = (int) ($validated['per_page'] ?? config('public_api.pagination.default_per_page', 20));
        $q = trim((string) ($validated['q'] ?? ''));
        $sort = (string) ($validated['sort'] ?? 'featured');
        $availableOnly = (bool) ($validated['available_only'] ?? false);

        $publicBranches = $this->catalogQuery->publicBranches($company);
        $scopedBranches = $publicBranches;

        if (! empty($validated['branch_id'])) {
            $scopedBranches = $scopedBranches->where('id', (int) $validated['branch_id'])->values();
        } elseif (! empty($validated['branch'])) {
            $slug = strtolower(trim((string) $validated['branch']));
            $scopedBranches = $scopedBranches->filter(
                static fn (Branch $b): bool => strtolower(PublicSlugHelper::forBranch($b)) === $slug
            )->values();
        }

        if (! empty($validated['city'])) {
            $city = strtolower(trim((string) $validated['city']));
            $scopedBranches = $scopedBranches->filter(
                static fn (Branch $b): bool => strtolower((string) $b->city) === $city
            )->values();
        }

        $emptyMeta = [
            'current_page' => 1,
            'per_page' => $perPage,
            'total' => 0,
            'last_page' => 1,
            'stock_as_of' => now($settings['timezone'])->toIso8601String(),
        ];

        $query = $this->catalogQuery->basePublicProductsQuery($company, $settings);

        $rawCategory = $validated['category_id'] ?? $validated['category'] ?? null;
        if ($rawCategory !== null && trim((string) $rawCategory) !== '') {
            $categoryId = $this->catalogQuery->resolveCategoryId($company, $rawCategory);
            if ($categoryId === null) {
                return ApiResponse::success(['products' => []], 'Request successful', $emptyMeta);
            }
            $query->where('products.category_id', $categoryId);
        }

        $rawBrand = $validated['brand_id'] ?? $validated['brand'] ?? null;
        if ($rawBrand !== null && trim((string) $rawBrand) !== '') {
            $brandId = $this->catalogQuery->resolveBrandId($company, $rawBrand);
            if ($brandId === null) {
                return ApiResponse::success(['products' => []], 'Request successful', $emptyMeta);
            }
            $query->where('products.brand_id', $brandId);
        }

        if ($q !== '') {
            $like = '%'.$q.'%';
            $query->where(static function (Builder $nested) use ($like): void {
                $nested->where('products.name', 'like', $like)
                    ->orWhere('products.sku', 'like', $like)
                    ->orWhere('products.description', 'like', $like)
                    ->orWhereHas('brand', static fn (Builder $bq) => $bq->where('name', 'like', $like))
                    ->orWhereHas('category', static fn (Builder $cq) => $cq->where('name', 'like', $like))
                    ->orWhereHas('activeVariants', static function (Builder $vq) use ($like): void {
                        $vq->where('variant_name', 'like', $like)
                            ->orWhere('sku', 'like', $like)
                            ->orWhere('color', 'like', $like)
                            ->orWhere('capacity', 'like', $like);
                    });
            });
        }

        $hasBranchScopeFilter = ! empty($validated['branch_id']) || ! empty($validated['branch']) || ! empty($validated['city']);
        if ($availableOnly || $hasBranchScopeFilter) {
            if ($scopedBranches->isEmpty()) {
                return ApiResponse::success(['products' => []], 'Request successful', $emptyMeta);
            }

            $candidateVariants = ProductVariant::query()
                ->active()
                ->whereIn('product_id', (clone $query)->select('products.id'))
                ->with('product:id,product_type')
                ->get();

            $computed = $this->stockService->computeVariantBranchMatrix(
                $company,
                $candidateVariants,
                $scopedBranches,
                $settings['sellable_warehouse_types'],
            );

            $inStockProductIds = [];
            foreach ($candidateVariants as $variant) {
                foreach ($scopedBranches as $branch) {
                    $qty = $computed['matrix'][$variant->id][$branch->id] ?? '0.0000';
                    if (BigDecimal::of($qty)->isPositive()) {
                        $inStockProductIds[(int) $variant->product_id] = true;
                        break;
                    }
                }
            }

            if ($inStockProductIds === []) {
                return ApiResponse::success(['products' => []], 'Request successful', $emptyMeta);
            }

            $query->whereIn('products.id', array_keys($inStockProductIds));
        }

        $query->select('products.*');
        match ($sort) {
            'newest' => $query->orderByDesc('products.created_at')->orderByDesc('products.id'),
            'name_asc' => $query->orderBy('products.name'),
            'name_desc' => $query->orderByDesc('products.name'),
            'price_asc' => $query->orderByRaw(
                '(SELECT MIN(default_selling_price) FROM product_variants WHERE product_variants.product_id = products.id AND product_variants.is_active = 1 AND product_variants.default_selling_price IS NOT NULL) IS NULL ASC'
            )->orderByRaw(
                '(SELECT MIN(default_selling_price) FROM product_variants WHERE product_variants.product_id = products.id AND product_variants.is_active = 1 AND product_variants.default_selling_price IS NOT NULL) ASC'
            ),
            'price_desc' => $query->orderByRaw(
                '(SELECT MAX(default_selling_price) FROM product_variants WHERE product_variants.product_id = products.id AND product_variants.is_active = 1 AND product_variants.default_selling_price IS NOT NULL) IS NULL ASC'
            )->orderByRaw(
                '(SELECT MAX(default_selling_price) FROM product_variants WHERE product_variants.product_id = products.id AND product_variants.is_active = 1 AND product_variants.default_selling_price IS NOT NULL) DESC'
            ),
            default => $query->leftJoin('product_public_profiles as ppp', 'ppp.product_id', '=', 'products.id')
                ->orderByRaw('COALESCE(ppp.is_featured, 0) DESC')
                ->orderByRaw('COALESCE(ppp.sort_order, 9999) ASC')
                ->orderBy('products.name'),
        };

        $paginator = $query
            ->with([
                'category:id,company_id,parent_id,code,name,is_active',
                'brand:id,company_id,code,name,is_active',
                'publicProfile',
                'productImages',
                'activeVariants' => static fn ($vq) => $vq->with('unit:id,name,abbreviation,precision')->orderBy('default_selling_price')->orderBy('id'),
            ])
            ->paginate($perPage);

        $pageProducts = collect($paginator->items());
        $pageVariants = $pageProducts->flatMap(static function (Product $p) {
            foreach ($p->activeVariants as $v) {
                $v->setRelation('product', $p);
            }

            return $p->activeVariants;
        })->values();

        $stockData = $this->stockService->computeVariantBranchMatrix(
            $company,
            $pageVariants,
            $scopedBranches,
            $settings['sellable_warehouse_types'],
        );

        $products = $pageProducts->map(fn (Product $product): array => $this->catalogQuery->formatProduct(
            product: $product,
            branches: $scopedBranches,
            matrix: $stockData['matrix'],
            thresholds: $stockData['thresholds'],
            settings: $settings,
            includeDetail: false,
            includeBranchesSummary: true,
        ))->values()->all();

        return ApiResponse::paginated($paginator, ['products' => $products], 'Request successful', [
            'stock_as_of' => now($settings['timezone'])->toIso8601String(),
        ]);
    }
}
