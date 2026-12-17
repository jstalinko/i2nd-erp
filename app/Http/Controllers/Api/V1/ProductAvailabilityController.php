<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Services\PublicApi\PublicCatalogQueryService;
use App\Services\PublicApi\PublicCompanyResolver;
use App\Services\PublicApi\PublicStockAvailabilityService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductAvailabilityController extends Controller
{
    public function __construct(
        private readonly PublicCompanyResolver $companyResolver,
        private readonly PublicCatalogQueryService $catalogQuery,
        private readonly PublicStockAvailabilityService $stockService,
    ) {}

    public function __invoke(Request $request, string $slug): JsonResponse
    {
        $validated = $request->validate([
            'variant_id' => ['nullable', 'integer', 'min:1'],
            'city' => ['nullable', 'string', 'max:100'],
        ]);

        $company = $this->companyResolver->resolve();
        if ($company === null) {
            return ApiResponse::error('Product not found', 404);
        }

        $settings = $this->companyResolver->resolvedSettings($company);
        $product = $this->catalogQuery->findPublicProductBySlug($company, $settings, $slug);

        if ($product === null) {
            return ApiResponse::error('Product not found', 404);
        }

        $variantId = isset($validated['variant_id']) ? (int) $validated['variant_id'] : null;
        if ($variantId !== null && ! $product->activeVariants->contains('id', $variantId)) {
            return ApiResponse::error('Product variant not found', 404);
        }

        foreach ($product->activeVariants as $variant) {
            $variant->setRelation('product', $product);
        }

        $branches = $this->catalogQuery->publicBranches($company);
        if (! empty($validated['city'])) {
            $city = strtolower(trim((string) $validated['city']));
            $branches = $branches->filter(
                static fn (Branch $b): bool => strtolower((string) $b->city) === $city
            )->values();
        }

        $stockData = $this->stockService->computeVariantBranchMatrix(
            $company,
            $product->activeVariants,
            $branches,
            $settings['sellable_warehouse_types'],
        );

        $data = $this->catalogQuery->formatProductAvailability(
            product: $product,
            branches: $branches,
            matrix: $stockData['matrix'],
            thresholds: $stockData['thresholds'],
            settings: $settings,
            variantId: $variantId,
        );

        return ApiResponse::success($data, 'Request successful', [
            'stock_as_of' => now($settings['timezone'])->toIso8601String(),
            'disclaimer' => 'Status ketersediaan stok dapat berubah sewaktu-waktu. Silakan konfirmasi kepada admin cabang melalui WhatsApp sebelum berkunjung.',
        ]);
    }
}
