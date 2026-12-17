<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\PublicApi\PublicCatalogQueryService;
use App\Services\PublicApi\PublicCompanyResolver;
use App\Services\PublicApi\PublicStockAvailabilityService;
use App\Support\ApiResponse;
use Brick\Math\BigDecimal;
use Illuminate\Http\JsonResponse;

class StockSummaryController extends Controller
{
    public function __construct(
        private readonly PublicCompanyResolver $companyResolver,
        private readonly PublicCatalogQueryService $catalogQuery,
        private readonly PublicStockAvailabilityService $stockService,
    ) {}

    public function __invoke(): JsonResponse
    {
        $company = $this->companyResolver->resolve();
        if ($company === null) {
            return ApiResponse::success([
                'active_branches_count' => 0,
                'total_catalog_products' => 0,
                'in_stock_products_count' => 0,
                'multi_branch_products_count' => 0,
            ]);
        }

        $settings = $this->companyResolver->resolvedSettings($company);
        $publicBranches = $this->catalogQuery->publicBranches($company);

        $products = $this->catalogQuery->basePublicProductsQuery($company, $settings)
            ->with(['activeVariants'])
            ->get();

        $variants = $products->flatMap(static function (Product $p) {
            foreach ($p->activeVariants as $v) {
                $v->setRelation('product', $p);
            }

            return $p->activeVariants;
        })->values();

        $computed = $this->stockService->computeVariantBranchMatrix(
            $company,
            $variants,
            $publicBranches,
            $settings['sellable_warehouse_types'],
        );

        $inStockProducts = 0;
        $multiBranchProducts = 0;

        foreach ($products as $product) {
            $branchesWithStock = [];
            foreach ($product->activeVariants as $variant) {
                foreach ($publicBranches as $branch) {
                    $qty = $computed['matrix'][$variant->id][$branch->id] ?? '0.0000';
                    if (BigDecimal::of($qty)->isPositive()) {
                        $branchesWithStock[$branch->id] = true;
                    }
                }
            }

            $countBranches = count($branchesWithStock);
            if ($countBranches >= 1) {
                $inStockProducts++;
            }
            if ($countBranches >= 2) {
                $multiBranchProducts++;
            }
        }

        return ApiResponse::success([
            'active_branches_count' => $publicBranches->count(),
            'total_catalog_products' => $products->count(),
            'in_stock_products_count' => $inStockProducts,
            'multi_branch_products_count' => $multiBranchProducts,
        ], 'Request successful', [
            'stock_as_of' => now($settings['timezone'])->toIso8601String(),
        ]);
    }
}
