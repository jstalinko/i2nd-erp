<?php

namespace App\Services\PublicApi;

use App\Enums\ProductType;
use App\Enums\SerialStatus;
use App\Models\Branch;
use App\Models\Company;
use App\Models\ProductSerial;
use App\Models\ProductVariant;
use App\Models\StockBalance;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;

class PublicStockAvailabilityService
{
    public const STATUS_AVAILABLE = 'available';

    public const STATUS_LOW_STOCK = 'low_stock';

    public const STATUS_OUT_OF_STOCK = 'out_of_stock';

    public const STATUS_UNKNOWN = 'unknown';

    /**
     * Compute accurate sellable stock per (variant_id, branch_id) without exposing unit counts publicly.
     *
     * Rules (Single Source of Truth matching ERP POS):
     * - SERIALIZED variants: COUNT(*) of product_serials with status = 'AVAILABLE' in active sellable warehouses.
     *   Automatically excludes RESERVED, RECEIVED (pending QC), IN_TRANSIT, RETURNED, UNDER_SERVICE, DEFECTIVE, SOLD, WRITTEN_OFF.
     * - QUANTITY variants: SUM(MAX(0, quantity - reserved_quantity)) from stock_balances in active sellable warehouses.
     *
     * @param  Collection<int, ProductVariant>  $variants
     * @param  Collection<int, Branch>  $publicBranches
     * @param  list<string>  $sellableWarehouseTypes
     * @return array{
     *     matrix: array<int, array<int, string>>,
     *     thresholds: array<int, array<int, string>>
     * }
     */
    public function computeVariantBranchMatrix(
        Company $company,
        Collection $variants,
        Collection $publicBranches,
        array $sellableWarehouseTypes,
    ): array {
        if ($variants->isEmpty() || $publicBranches->isEmpty() || $sellableWarehouseTypes === []) {
            return ['matrix' => [], 'thresholds' => []];
        }

        $branchIds = $publicBranches->pluck('id')->map(static fn ($id): int => (int) $id)->all();

        $serializedVariantIds = [];
        $quantityVariantIds = [];

        foreach ($variants as $variant) {
            if ($variant->product?->product_type === ProductType::SERIALIZED) {
                $serializedVariantIds[] = (int) $variant->id;
            } else {
                $quantityVariantIds[] = (int) $variant->id;
            }
        }

        /** @var array<int, array<int, BigDecimal>> $qtyMap */
        $qtyMap = [];
        /** @var array<int, array<int, BigDecimal>> $thresholdMap */
        $thresholdMap = [];

        // 1. SERIALIZED variants: count strictly AVAILABLE serials in active sellable warehouses
        if ($serializedVariantIds !== []) {
            $serialRows = ProductSerial::query()
                ->selectRaw('product_serials.product_variant_id, warehouses.branch_id, COUNT(*) as available_count')
                ->join('warehouses', 'warehouses.id', '=', 'product_serials.warehouse_id')
                ->where('product_serials.company_id', $company->id)
                ->where('product_serials.status', SerialStatus::AVAILABLE->value)
                ->whereIn('product_serials.product_variant_id', $serializedVariantIds)
                ->where('warehouses.is_active', true)
                ->whereIn('warehouses.type', $sellableWarehouseTypes)
                ->whereIn('warehouses.branch_id', $branchIds)
                ->groupBy('product_serials.product_variant_id', 'warehouses.branch_id')
                ->get();

            foreach ($serialRows as $row) {
                $variantId = (int) $row->product_variant_id;
                $branchId = (int) $row->branch_id;
                $count = BigDecimal::of((string) $row->available_count)->toScale(4);
                $qtyMap[$variantId][$branchId] = $count;
            }
        }

        // 2. QUANTITY variants: sum MAX(0, quantity - reserved_quantity) across active sellable warehouses
        if ($quantityVariantIds !== []) {
            $balanceRows = StockBalance::query()
                ->select([
                    'stock_balances.product_variant_id',
                    'warehouses.branch_id',
                    'stock_balances.quantity',
                    'stock_balances.reserved_quantity',
                    'stock_balances.low_stock_threshold',
                ])
                ->join('warehouses', 'warehouses.id', '=', 'stock_balances.warehouse_id')
                ->whereIn('stock_balances.product_variant_id', $quantityVariantIds)
                ->where('warehouses.is_active', true)
                ->whereIn('warehouses.type', $sellableWarehouseTypes)
                ->whereIn('warehouses.branch_id', $branchIds)
                ->get();

            foreach ($balanceRows as $row) {
                $variantId = (int) $row->product_variant_id;
                $branchId = (int) $row->branch_id;

                $available = BigDecimal::of((string) $row->quantity)
                    ->minus(BigDecimal::of((string) $row->reserved_quantity));

                if ($available->isNegative()) {
                    $available = BigDecimal::zero();
                }

                $existing = $qtyMap[$variantId][$branchId] ?? BigDecimal::zero();
                $qtyMap[$variantId][$branchId] = $existing->plus($available)->toScale(4);

                if ($row->low_stock_threshold !== null) {
                    $thresh = BigDecimal::of((string) $row->low_stock_threshold);
                    $existingThresh = $thresholdMap[$variantId][$branchId] ?? BigDecimal::zero();
                    $thresholdMap[$variantId][$branchId] = $existingThresh->plus($thresh)->toScale(4);
                }
            }
        }

        // Convert to normalized decimal strings
        $matrix = [];
        foreach ($qtyMap as $vId => $branches) {
            foreach ($branches as $bId => $val) {
                $matrix[$vId][$bId] = (string) $val->toScale(4);
            }
        }

        $thresholds = [];
        foreach ($thresholdMap as $vId => $branches) {
            foreach ($branches as $bId => $val) {
                $thresholds[$vId][$bId] = (string) $val->toScale(4);
            }
        }

        return [
            'matrix' => $matrix,
            'thresholds' => $thresholds,
        ];
    }

    /**
     * Resolve public availability status from internal decimal quantity (never returning the count).
     *
     * @return array{in_stock: bool, stock_status: string, stock_label: string}
     */
    public function resolvePublicStatus(
        string $availableDecimal,
        ?string $customThreshold,
        int $defaultLowStockThreshold,
    ): array {
        $qty = BigDecimal::of($availableDecimal);

        if (! $qty->isPositive()) {
            return [
                'in_stock' => false,
                'stock_status' => self::STATUS_OUT_OF_STOCK,
                'stock_label' => self::labelFor(self::STATUS_OUT_OF_STOCK),
            ];
        }

        $threshold = $customThreshold !== null
            ? BigDecimal::of($customThreshold)
            : BigDecimal::of((string) max(1, $defaultLowStockThreshold));

        if ($threshold->isPositive() && $qty->isLessThanOrEqualTo($threshold)) {
            return [
                'in_stock' => true,
                'stock_status' => self::STATUS_LOW_STOCK,
                'stock_label' => self::labelFor(self::STATUS_LOW_STOCK),
            ];
        }

        return [
            'in_stock' => true,
            'stock_status' => self::STATUS_AVAILABLE,
            'stock_label' => self::labelFor(self::STATUS_AVAILABLE),
        ];
    }

    public static function labelFor(string $status): string
    {
        return match ($status) {
            self::STATUS_AVAILABLE => 'Tersedia',
            self::STATUS_LOW_STOCK => 'Stok Terbatas',
            self::STATUS_OUT_OF_STOCK => 'Tidak Tersedia',
            default => 'Hubungi Admin',
        };
    }

    /**
     * Format single variant selling price for public display (never falls back to cost).
     *
     * @return array{amount: int, currency: string, display: string}|null
     */
    public function formatVariantPrice(?string $sellingPrice, string $currency, bool $showPublicPrice): ?array
    {
        if (! $showPublicPrice || $sellingPrice === null || trim($sellingPrice) === '') {
            return null;
        }

        $decimal = BigDecimal::of($sellingPrice);
        if ($decimal->isNegative()) {
            return null;
        }

        $rounded = $decimal->toScale(0, RoundingMode::HALF_UP)->toInt();

        return [
            'amount' => $rounded,
            'currency' => $currency,
            'display' => $this->formatCurrencyDisplay($rounded, $currency),
        ];
    }

    /**
     * Format product-level price summary across active variants.
     *
     * @param  Collection<int, ProductVariant>  $variants
     * @return array{amount: int, min_amount: int, max_amount: int, currency: string, display: string, is_range: bool}|null
     */
    public function formatProductPriceRange(Collection $variants, string $currency, bool $showPublicPrice): ?array
    {
        if (! $showPublicPrice) {
            return null;
        }

        $amounts = [];
        foreach ($variants as $variant) {
            if ($variant->default_selling_price === null || trim((string) $variant->default_selling_price) === '') {
                continue;
            }
            $dec = BigDecimal::of((string) $variant->default_selling_price);
            if ($dec->isNegative()) {
                continue;
            }
            $amounts[] = $dec->toScale(0, RoundingMode::HALF_UP)->toInt();
        }

        if ($amounts === []) {
            return null;
        }

        $min = min($amounts);
        $max = max($amounts);
        $isRange = $min !== $max;

        return [
            'amount' => $min,
            'min_amount' => $min,
            'max_amount' => $max,
            'currency' => $currency,
            'display' => $isRange
                ? $this->formatCurrencyDisplay($min, $currency).' - '.$this->formatCurrencyDisplay($max, $currency)
                : $this->formatCurrencyDisplay($min, $currency),
            'is_range' => $isRange,
        ];
    }

    private function formatCurrencyDisplay(int $amount, string $currency): string
    {
        if (strtoupper($currency) === 'IDR') {
            return 'Rp'.number_format($amount, 0, ',', '.');
        }

        return strtoupper($currency).' '.number_format($amount, 0, ',', '.');
    }
}
