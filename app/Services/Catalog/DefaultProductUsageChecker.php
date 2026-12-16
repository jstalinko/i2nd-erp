<?php

namespace App\Services\Catalog;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Catalog\Contracts\ProductUsageChecker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DefaultProductUsageChecker implements ProductUsageChecker
{
    private const VARIANT_TRANSACTION_TABLES = [
        'product_serials',
        'stock_balances',
        'stock_movement_items',
        'stock_reservations',
        'stock_opname_items',
        'purchase_order_items',
        'goods_receipt_items',
        'sale_items',
        'stock_transfer_items',
        'service_parts',
        'used_phone_items',
    ];

    public function productHasTransactions(Product $product): bool
    {
        $variantIds = $product->variants()->pluck('id')->all();

        if ($variantIds === []) {
            return false;
        }

        foreach (self::VARIANT_TRANSACTION_TABLES as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'product_variant_id')) {
                if (DB::table($table)->whereIn('product_variant_id', $variantIds)->exists()) {
                    return true;
                }
            }
        }

        return false;
    }

    public function variantHasTransactions(ProductVariant $variant): bool
    {
        foreach (self::VARIANT_TRANSACTION_TABLES as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'product_variant_id')) {
                if (DB::table($table)->where('product_variant_id', $variant->id)->exists()) {
                    return true;
                }
            }
        }

        return false;
    }
}
