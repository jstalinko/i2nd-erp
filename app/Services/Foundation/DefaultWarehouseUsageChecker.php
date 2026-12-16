<?php

namespace App\Services\Foundation;

use App\Models\Warehouse;
use App\Services\Foundation\Contracts\WarehouseUsageChecker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DefaultWarehouseUsageChecker implements WarehouseUsageChecker
{
    public function hasDocuments(Warehouse $warehouse): bool
    {
        return $this->hasTransactions($warehouse);
    }

    public function hasTransactions(Warehouse $warehouse): bool
    {
        if (Schema::hasTable('stock_movement_items')) {
            $exists = DB::table('stock_movement_items')
                ->where('from_warehouse_id', $warehouse->id)
                ->orWhere('to_warehouse_id', $warehouse->id)
                ->exists();

            if ($exists) {
                return true;
            }
        }

        foreach (['stock_balances', 'goods_receipts', 'sales', 'stock_opnames', 'stock_adjustments'] as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'warehouse_id')) {
                if (DB::table($table)->where('warehouse_id', $warehouse->id)->exists()) {
                    return true;
                }
            }
        }

        return false;
    }
}
