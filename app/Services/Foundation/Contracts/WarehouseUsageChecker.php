<?php

namespace App\Services\Foundation\Contracts;

use App\Models\Warehouse;

interface WarehouseUsageChecker
{
    public function hasDocuments(Warehouse $warehouse): bool;

    public function hasTransactions(Warehouse $warehouse): bool;
}
