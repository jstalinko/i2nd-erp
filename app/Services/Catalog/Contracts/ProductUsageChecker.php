<?php

namespace App\Services\Catalog\Contracts;

use App\Models\Product;
use App\Models\ProductVariant;

interface ProductUsageChecker
{
    public function productHasTransactions(Product $product): bool;

    public function variantHasTransactions(ProductVariant $variant): bool;
}
