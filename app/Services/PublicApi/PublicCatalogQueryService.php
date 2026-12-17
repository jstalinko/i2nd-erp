<?php

namespace App\Services\PublicApi;

use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductVariant;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class PublicCatalogQueryService
{
    public function __construct(
        private readonly PublicStockAvailabilityService $stockService,
    ) {}

    /**
     * Get all active & publicly visible branches for a company.
     *
     * @return Collection<int, Branch>
     */
    public function publicBranches(Company $company): Collection
    {
        return Branch::query()
            ->forCompany($company->id)
            ->active()
            ->where(static function (Builder $query): void {
                $query->whereDoesntHave('publicProfile')
                    ->orWhereHas('publicProfile', static fn (Builder $pq) => $pq->where('is_public', true));
            })
            ->with('publicProfile')
            ->get()
            ->sortBy([
                static fn (Branch $b): int => (int) ($b->publicProfile?->sort_order ?? 9999),
                static fn (Branch $b): string => $b->name,
            ])
            ->values();
    }

    public function findPublicBranchBySlug(Company $company, string $slug): ?Branch
    {
        $normalized = strtolower(trim($slug));
        if ($normalized === '') {
            return null;
        }

        return $this->publicBranches($company)
            ->first(static fn (Branch $b): bool => strtolower(PublicSlugHelper::forBranch($b)) === $normalized);
    }

    /**
     * Base Eloquent query for active, publicly visible products with at least one active variant.
     *
     * @param  array<string, mixed>  $settings
     */
    public function basePublicProductsQuery(Company $company, array $settings): Builder
    {
        $query = Product::query()
            ->where('products.company_id', $company->id)
            ->where('products.is_active', true)
            ->whereHas('activeVariants')
            ->whereHas('category', static fn (Builder $cq) => $cq->where('is_active', true))
            ->where(static function (Builder $pq): void {
                $pq->whereDoesntHave('publicProfile')
                    ->orWhereHas('publicProfile', static fn (Builder $prof) => $prof->where('is_public', true));
            });

        if (! ($settings['show_sparepart_category'] ?? false)) {
            $query->whereHas('category', static fn (Builder $cq) => $cq->whereRaw('UPPER(code) != ?', ['SPAREPART']));
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    public function findPublicProductBySlug(Company $company, array $settings, string $slug): ?Product
    {
        $normalized = strtolower(trim($slug));
        if ($normalized === '') {
            return null;
        }

        // First try fast exact lookup via product_public_profiles.slug
        $direct = $this->basePublicProductsQuery($company, $settings)
            ->whereHas('publicProfile', static fn (Builder $q) => $q->whereRaw('LOWER(slug) = ?', [$normalized]))
            ->with([
                'category:id,company_id,parent_id,code,name,is_active',
                'brand:id,company_id,code,name,is_active',
                'publicProfile',
                'productImages',
                'activeVariants' => static fn ($vq) => $vq->with('unit:id,name,abbreviation,precision')->orderBy('default_selling_price')->orderBy('id'),
            ])
            ->first();

        if ($direct !== null) {
            return $direct;
        }

        // Fallback for products without explicit product_public_profiles row
        $candidates = $this->basePublicProductsQuery($company, $settings)
            ->whereDoesntHave('publicProfile')
            ->with([
                'category:id,company_id,parent_id,code,name,is_active',
                'brand:id,company_id,code,name,is_active',
                'publicProfile',
                'productImages',
                'activeVariants' => static fn ($vq) => $vq->with('unit:id,name,abbreviation,precision')->orderBy('default_selling_price')->orderBy('id'),
            ])
            ->get();

        return $candidates->first(
            static fn (Product $p): bool => strtolower(PublicSlugHelper::forProduct($p)) === $normalized
        );
    }

    /**
     * Format a public branch payload (only public fields — never internal company/ERP metadata).
     *
     * @return array<string, mixed>
     */
    public function formatBranch(Branch $branch): array
    {
        $profile = $branch->relationLoaded('publicProfile') ? $branch->publicProfile : null;
        $phone = ($profile?->public_phone !== null && trim($profile->public_phone) !== '')
            ? trim($profile->public_phone)
            : $branch->phone;

        $latitude = $profile?->latitude ?? $branch->latitude;
        $longitude = $profile?->longitude ?? $branch->longitude;
        $googleMapsUrl = $profile?->resolvedGoogleMapsUrl() ?? $branch->resolvedGoogleMapsUrl();

        if ($googleMapsUrl === null && $latitude !== null && $longitude !== null) {
            $googleMapsUrl = sprintf('https://www.google.com/maps?q=%s,%s', $latitude, $longitude);
        }

        return [
            'id' => $branch->id,
            'code' => $branch->code,
            'name' => $branch->name,
            'slug' => PublicSlugHelper::forBranch($branch),
            'address' => $branch->address,
            'city' => $branch->city,
            'province' => $branch->province,
            'postal_code' => $branch->postal_code,
            'phone' => $phone,
            'whatsapp' => PublicSlugHelper::normalizeWhatsapp($profile?->whatsapp),
            'latitude' => $latitude,
            'longitude' => $longitude,
            'google_maps_url' => $googleMapsUrl,
            'opening_hours' => $profile?->opening_hours,
            'is_active' => $branch->is_active,
        ];
    }

    /**
     * Build product listing/detail payload with variants[] and status-only availability (no unit counts).
     *
     * @param  Collection<int, Branch>  $branches
     * @param  array<int, array<int, string>>  $matrix
     * @param  array<int, array<int, string>>  $thresholds
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    public function formatProduct(
        Product $product,
        Collection $branches,
        array $matrix,
        array $thresholds,
        array $settings,
        bool $includeDetail = false,
        bool $includeBranchesSummary = false,
    ): array {
        $currency = (string) ($settings['currency'] ?? 'IDR');
        $showPrice = (bool) ($settings['show_public_price'] ?? true);
        $lowStockThreshold = (int) ($settings['low_stock_threshold'] ?? 3);

        /** @var Collection<int, ProductVariant> $variants */
        $variants = $product->relationLoaded('activeVariants') ? $product->activeVariants : collect();
        $resolvedImages = $product->resolvedPublicImages();
        $profile = $product->relationLoaded('publicProfile') ? $product->publicProfile : null;

        $branchAggregates = [];
        foreach ($branches as $branch) {
            $branchAggregates[$branch->id] = BigDecimal::zero()->toScale(4);
        }

        $formattedVariants = [];
        $productTotal = BigDecimal::zero()->toScale(4);

        foreach ($variants as $variant) {
            $variantTotal = BigDecimal::zero()->toScale(4);
            $variantAvailableBranches = 0;

            foreach ($branches as $branch) {
                $qtyStr = $matrix[$variant->id][$branch->id] ?? '0.0000';
                $qty = BigDecimal::of($qtyStr);
                if ($qty->isPositive()) {
                    $variantTotal = $variantTotal->plus($qty)->toScale(4);
                    $variantAvailableBranches++;
                    $branchAggregates[$branch->id] = $branchAggregates[$branch->id]->plus($qty)->toScale(4);
                }
            }

            $productTotal = $productTotal->plus($variantTotal)->toScale(4);
            $variantStatus = $this->stockService->resolvePublicStatus(
                (string) $variantTotal,
                null,
                $lowStockThreshold
            );

            $formattedVariants[] = [
                'id' => $variant->id,
                'sku' => $variant->sku,
                'variant_name' => $variant->variant_name,
                'color' => $variant->color,
                'capacity' => $variant->capacity,
                'condition' => $variant->condition?->value ?? 'NEW',
                'condition_label' => $variant->condition?->label() ?? 'Baru',
                'price' => $this->stockService->formatVariantPrice(
                    $variant->default_selling_price !== null ? (string) $variant->default_selling_price : null,
                    $currency,
                    $showPrice
                ),
                'availability' => [
                    'in_stock' => $variantStatus['in_stock'],
                    'stock_status' => $variantStatus['stock_status'],
                    'stock_label' => $variantStatus['stock_label'],
                    'available_branches' => $variantAvailableBranches,
                ],
            ];
        }

        $availableBranchSummaries = [];
        $availableBranchCount = 0;
        foreach ($branches as $branch) {
            $branchQty = $branchAggregates[$branch->id];
            if ($branchQty->isPositive()) {
                $availableBranchCount++;
                if ($includeBranchesSummary) {
                    $bStatus = $this->stockService->resolvePublicStatus((string) $branchQty, null, $lowStockThreshold);
                    $bProfile = $branch->relationLoaded('publicProfile') ? $branch->publicProfile : null;
                    $availableBranchSummaries[] = [
                        'id' => $branch->id,
                        'name' => $branch->name,
                        'slug' => PublicSlugHelper::forBranch($branch),
                        'city' => $branch->city,
                        'whatsapp' => PublicSlugHelper::normalizeWhatsapp($bProfile?->whatsapp),
                        'in_stock' => $bStatus['in_stock'],
                        'stock_status' => $bStatus['stock_status'],
                        'stock_label' => $bStatus['stock_label'],
                    ];
                }
            }
        }

        $productStatus = $this->stockService->resolvePublicStatus((string) $productTotal, null, $lowStockThreshold);
        $primaryImageUrl = $resolvedImages[0]['url'] ?? $product->placeholderImageUrl();

        $payload = [
            'id' => $product->id,
            'sku' => $product->sku,
            'name' => $product->name,
            'slug' => PublicSlugHelper::forProduct($product),
            'product_type' => $product->product_type?->value,
            'is_featured' => (bool) ($profile?->is_featured ?? false),
            'brand' => $product->brand ? [
                'id' => $product->brand->id,
                'name' => $product->brand->name,
                'slug' => PublicSlugHelper::forBrand($product->brand),
            ] : null,
            'category' => $product->category ? [
                'id' => $product->category->id,
                'name' => $product->category->name,
                'slug' => PublicSlugHelper::forCategory($product->category),
            ] : null,
            'image' => $primaryImageUrl,
            'price' => $this->stockService->formatProductPriceRange($variants, $currency, $showPrice),
            'availability' => [
                'in_stock' => $productStatus['in_stock'],
                'stock_status' => $productStatus['stock_status'],
                'stock_label' => $productStatus['stock_label'],
                'available_branches' => $availableBranchCount,
            ],
            'variants' => $formattedVariants,
        ];

        if ($includeBranchesSummary) {
            $payload['branches'] = $availableBranchSummaries;
        }

        if ($includeDetail) {
            $description = ($profile?->public_description !== null && trim($profile->public_description) !== '')
                ? $profile->public_description
                : $product->description;

            $payload['description'] = $description;
            $payload['specifications'] = is_array($profile?->specifications) ? $profile->specifications : [];
            $payload['images'] = $resolvedImages;
        }

        return $payload;
    }

    /**
     * Format branch-by-branch availability for a product (optionally filtered to a single variant).
     * Never returns exact unit counts.
     *
     * @param  Collection<int, Branch>  $branches
     * @param  array<int, array<int, string>>  $matrix
     * @param  array<int, array<int, string>>  $thresholds
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    public function formatProductAvailability(
        Product $product,
        Collection $branches,
        array $matrix,
        array $thresholds,
        array $settings,
        ?int $variantId = null,
    ): array {
        $lowStockThreshold = (int) ($settings['low_stock_threshold'] ?? 3);

        /** @var Collection<int, ProductVariant> $allVariants */
        $allVariants = $product->relationLoaded('activeVariants') ? $product->activeVariants : collect();
        $scopedVariants = $variantId !== null
            ? $allVariants->where('id', $variantId)->values()
            : $allVariants;

        $branchRows = [];
        $availableBranchCount = 0;
        $globalTotal = BigDecimal::zero()->toScale(4);

        foreach ($branches as $branch) {
            $branchTotal = BigDecimal::zero()->toScale(4);
            $customThreshold = null;
            $variantAvailabilityInBranch = [];

            foreach ($scopedVariants as $variant) {
                $qtyStr = $matrix[$variant->id][$branch->id] ?? '0.0000';
                $qty = BigDecimal::of($qtyStr);
                $vThreshold = $thresholds[$variant->id][$branch->id] ?? null;

                $branchTotal = $branchTotal->plus($qty)->toScale(4);
                if ($vThreshold !== null) {
                    $customThreshold = $customThreshold === null
                        ? $vThreshold
                        : (string) BigDecimal::of($customThreshold)->plus(BigDecimal::of($vThreshold))->toScale(4);
                }

                $vStatus = $this->stockService->resolvePublicStatus($qtyStr, $vThreshold, $lowStockThreshold);
                $variantAvailabilityInBranch[] = [
                    'variant_id' => $variant->id,
                    'sku' => $variant->sku,
                    'variant_name' => $variant->variant_name,
                    'condition' => $variant->condition?->value ?? 'NEW',
                    'in_stock' => $vStatus['in_stock'],
                    'stock_status' => $vStatus['stock_status'],
                    'stock_label' => $vStatus['stock_label'],
                ];
            }

            $globalTotal = $globalTotal->plus($branchTotal)->toScale(4);
            $bStatus = $this->stockService->resolvePublicStatus((string) $branchTotal, $customThreshold, $lowStockThreshold);

            if ($bStatus['in_stock']) {
                $availableBranchCount++;
            }

            $branchData = $this->formatBranch($branch);
            $branchRows[] = [
                'branch_id' => $branch->id,
                'branch_name' => $branch->name,
                'branch_slug' => $branchData['slug'],
                'address' => $branchData['address'],
                'city' => $branchData['city'],
                'province' => $branchData['province'],
                'phone' => $branchData['phone'],
                'whatsapp' => $branchData['whatsapp'],
                'latitude' => $branchData['latitude'],
                'longitude' => $branchData['longitude'],
                'google_maps_url' => $branchData['google_maps_url'],
                'opening_hours' => $branchData['opening_hours'],
                'in_stock' => $bStatus['in_stock'],
                'stock_status' => $bStatus['stock_status'],
                'stock_label' => $bStatus['stock_label'],
                'variants' => $variantAvailabilityInBranch,
            ];
        }

        // Sort available branches first, then low_stock, then out_of_stock
        usort($branchRows, static function (array $a, array $b): int {
            $rank = static fn (string $s): int => match ($s) {
                PublicStockAvailabilityService::STATUS_AVAILABLE => 0,
                PublicStockAvailabilityService::STATUS_LOW_STOCK => 1,
                default => 2,
            };

            return $rank($a['stock_status']) <=> $rank($b['stock_status'])
                ?: strcmp((string) $a['branch_name'], (string) $b['branch_name']);
        });

        $globalStatus = $this->stockService->resolvePublicStatus((string) $globalTotal, null, $lowStockThreshold);

        return [
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
                'slug' => PublicSlugHelper::forProduct($product),
            ],
            'availability' => [
                'in_stock' => $globalStatus['in_stock'],
                'stock_status' => $globalStatus['stock_status'],
                'stock_label' => $globalStatus['stock_label'],
                'available_branches' => $availableBranchCount,
            ],
            'branches' => $branchRows,
        ];
    }

    /**
     * Resolve category by numeric ID or slug/code.
     */
    public function resolveCategoryId(Company $company, mixed $rawCategory): ?int
    {
        if ($rawCategory === null || trim((string) $rawCategory) === '') {
            return null;
        }

        $value = trim((string) $rawCategory);
        if (ctype_digit($value)) {
            return (int) $value;
        }

        $normalized = strtolower($value);
        $category = Category::query()
            ->forCompany($company->id)
            ->active()
            ->get(['id', 'code'])
            ->first(static fn (Category $c): bool => strtolower(PublicSlugHelper::forCategory($c)) === $normalized || strtolower($c->code) === $normalized);

        return $category?->id;
    }

    /**
     * Resolve brand by numeric ID or slug/code/name.
     */
    public function resolveBrandId(Company $company, mixed $rawBrand): ?int
    {
        if ($rawBrand === null || trim((string) $rawBrand) === '') {
            return null;
        }

        $value = trim((string) $rawBrand);
        if (ctype_digit($value)) {
            return (int) $value;
        }

        $normalized = strtolower($value);
        $brand = Brand::query()
            ->forCompany($company->id)
            ->active()
            ->get(['id', 'code', 'name'])
            ->first(static fn (Brand $b): bool => strtolower(PublicSlugHelper::forBrand($b)) === $normalized
                || strtolower($b->code) === $normalized
                || strtolower($b->name) === $normalized);

        return $brand?->id;
    }
}
