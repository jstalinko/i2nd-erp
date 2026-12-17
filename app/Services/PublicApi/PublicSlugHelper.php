<?php

namespace App\Services\PublicApi;

use App\Models\Branch;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Support\Str;

final class PublicSlugHelper
{
    public static function forBranch(Branch $branch): string
    {
        if ($branch->relationLoaded('publicProfile') && $branch->publicProfile !== null && $branch->publicProfile->slug !== '') {
            return $branch->publicProfile->slug;
        }

        return Str::slug($branch->code) ?: 'branch-'.$branch->id;
    }

    public static function forProduct(Product $product): string
    {
        if ($product->relationLoaded('publicProfile') && $product->publicProfile !== null && $product->publicProfile->slug !== '') {
            return $product->publicProfile->slug;
        }

        $base = Str::slug($product->name.'-'.$product->sku);

        return $base !== '' ? $base : 'product-'.$product->id;
    }

    public static function forCategory(Category $category): string
    {
        return Str::slug($category->code) ?: 'category-'.$category->id;
    }

    public static function forBrand(Brand $brand): string
    {
        return Str::slug($brand->code) ?: 'brand-'.$brand->id;
    }

    /**
     * Normalize Indonesian / international phone into E.164 digits only (no +, spaces, or punctuation).
     */
    public static function normalizeWhatsapp(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', trim($raw));

        if ($digits === null || $digits === '') {
            return null;
        }

        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '62'.$digits;
        }

        return $digits;
    }
}
