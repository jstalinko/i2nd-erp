<?php

namespace App\Services\Catalog;

use App\Enums\BarcodeType;
use App\Enums\ProductCondition;
use App\Enums\ProductType;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\ProductPublicProfile;
use App\Models\ProductVariant;
use App\Models\Unit;
use App\Services\Catalog\Contracts\ProductUsageChecker;
use App\Services\PublicApi\PublicSlugHelper;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProductCatalogService
{
    public function __construct(
        private readonly ProductUsageChecker $usageChecker,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createProduct(Company $company, array $data): Product
    {
        return DB::transaction(function () use ($company, $data): Product {
            $category = Category::query()
                ->where('company_id', $company->id)
                ->find((int) $data['category_id']);

            if (! $category) {
                throw ValidationException::withMessages([
                    'category_id' => 'Kategori tidak valid untuk perusahaan ini.',
                ]);
            }

            $brandId = null;
            if (isset($data['brand_id']) && $data['brand_id'] !== '' && $data['brand_id'] !== null) {
                $brand = Brand::query()
                    ->where('company_id', $company->id)
                    ->find((int) $data['brand_id']);

                if (! $brand) {
                    throw ValidationException::withMessages([
                        'brand_id' => 'Brand tidak valid untuk perusahaan ini.',
                    ]);
                }

                $brandId = $brand->id;
            }

            $productType = $data['product_type'] instanceof ProductType
                ? $data['product_type']
                : ProductType::from(strtoupper(trim((string) $data['product_type'])));

            $product = Product::query()->create([
                'company_id' => $company->id,
                'category_id' => $category->id,
                'brand_id' => $brandId,
                'sku' => strtoupper(trim((string) $data['sku'])),
                'name' => trim((string) $data['name']),
                'product_type' => $productType->value,
                'description' => isset($data['description']) && trim((string) $data['description']) !== ''
                    ? trim((string) $data['description'])
                    : null,
                'images' => $this->normalizeImages($data['images'] ?? null),
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            ]);

            if (! empty($data['initial_variant']) && is_array($data['initial_variant'])) {
                $variant = $this->createVariant($product, $data['initial_variant']);

                if (! empty($data['initial_variant']['barcode'])) {
                    $this->addBarcode($variant, [
                        'barcode' => $data['initial_variant']['barcode'],
                        'barcode_type' => $data['initial_variant']['barcode_type'] ?? BarcodeType::CODE128->value,
                        'is_primary' => true,
                    ]);
                }
            }

            if (array_key_exists('is_public', $data)) {
                $this->syncPublicVisibility($product, (bool) $data['is_public']);
            }

            return $product->load(['category', 'brand', 'publicProfile', 'variants.unit', 'variants.barcodes']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateProduct(Product $product, array $data): Product
    {
        return DB::transaction(function () use ($product, $data): Product {
            $category = Category::query()
                ->where('company_id', $product->company_id)
                ->find((int) $data['category_id']);

            if (! $category) {
                throw ValidationException::withMessages([
                    'category_id' => 'Kategori tidak valid untuk perusahaan ini.',
                ]);
            }

            $brandId = null;
            if (isset($data['brand_id']) && $data['brand_id'] !== '' && $data['brand_id'] !== null) {
                $brand = Brand::query()
                    ->where('company_id', $product->company_id)
                    ->find((int) $data['brand_id']);

                if (! $brand) {
                    throw ValidationException::withMessages([
                        'brand_id' => 'Brand tidak valid untuk perusahaan ini.',
                    ]);
                }

                $brandId = $brand->id;
            }

            $newType = $data['product_type'] instanceof ProductType
                ? $data['product_type']
                : ProductType::from(strtoupper(trim((string) $data['product_type'])));

            if ($newType !== $product->product_type) {
                if ($this->usageChecker->productHasTransactions($product)) {
                    throw ValidationException::withMessages([
                        'product_type' => 'Tipe produk tidak dapat diubah setelah produk memiliki transaksi.',
                    ]);
                }

                if ($newType === ProductType::SERIALIZED) {
                    $hasFractionalUnit = $product->variants()
                        ->whereHas('unit', static fn ($q) => $q->where('precision', '>', 0))
                        ->exists();

                    if ($hasFractionalUnit) {
                        throw ValidationException::withMessages([
                            'product_type' => 'Produk SERIALIZED hanya dapat menggunakan unit dengan presisi 0.',
                        ]);
                    }
                }
            }

            $product->fill([
                'category_id' => $category->id,
                'brand_id' => $brandId,
                'sku' => strtoupper(trim((string) $data['sku'])),
                'name' => trim((string) $data['name']),
                'product_type' => $newType->value,
                'description' => isset($data['description']) && trim((string) $data['description']) !== ''
                    ? trim((string) $data['description'])
                    : null,
            ]);

            if (array_key_exists('images', $data)) {
                $product->images = $this->normalizeImages($data['images']);
            }

            if (array_key_exists('is_active', $data)) {
                $product->is_active = (bool) $data['is_active'];
            }

            $product->save();

            if (array_key_exists('is_public', $data)) {
                $this->syncPublicVisibility($product, (bool) $data['is_public']);
            }

            return $product->refresh()->load(['category', 'brand', 'publicProfile']);
        });
    }

    /**
     * @return list<string>|null
     */
    private function normalizeImages(mixed $raw): ?array
    {
        if (! is_array($raw)) {
            return null;
        }

        $clean = array_values(array_unique(array_filter(
            array_map(static fn (mixed $v): string => trim((string) $v), $raw),
            static fn (string $v): bool => $v !== ''
        )));

        return $clean === [] ? null : $clean;
    }

    private function syncPublicVisibility(Product $product, bool $isPublic): void
    {
        $existingProfile = $product->publicProfile()->first();

        if ($existingProfile !== null) {
            if ($existingProfile->is_public !== $isPublic) {
                $existingProfile->is_public = $isPublic;
                $existingProfile->save();
            }

            return;
        }

        ProductPublicProfile::query()->create([
            'company_id' => $product->company_id,
            'product_id' => $product->id,
            'slug' => $this->generateUniquePublicSlug($product),
            'is_public' => $isPublic,
            'is_featured' => false,
            'sort_order' => 0,
        ]);
    }

    private function generateUniquePublicSlug(Product $product): string
    {
        $base = PublicSlugHelper::forProduct($product);
        $candidate = substr($base, 0, 190);
        $suffix = 2;

        while (
            ProductPublicProfile::query()
                ->where('company_id', $product->company_id)
                ->where('slug', $candidate)
                ->exists()
        ) {
            $candidate = substr($base, 0, 180).'-'.$suffix;
            $suffix++;
        }

        return $candidate;
    }

    public function setProductActive(Product $product, bool $isActive): Product
    {
        $product->is_active = $isActive;
        $product->save();

        return $product->refresh();
    }

    public function deleteProduct(Product $product): void
    {
        if ($this->usageChecker->productHasTransactions($product)) {
            throw ValidationException::withMessages([
                'product' => 'Produk yang sudah memiliki transaksi tidak boleh dihapus; silakan nonaktifkan.',
            ]);
        }

        DB::transaction(function () use ($product): void {
            $product->variants()->each(static function (ProductVariant $variant): void {
                $variant->barcodes()->delete();
                $variant->delete();
            });
            $product->delete();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createVariant(Product $product, array $data): ProductVariant
    {
        return DB::transaction(function () use ($product, $data): ProductVariant {
            $unit = $this->resolveAndValidateUnit($product, (int) $data['unit_id']);

            $condition = $data['condition'] instanceof ProductCondition
                ? $data['condition']
                : ProductCondition::from(strtoupper(trim((string) ($data['condition'] ?? ProductCondition::NEW->value))));

            $price = $this->normalizeDecimalString($data['default_selling_price'] ?? null);

            return ProductVariant::query()->create([
                'product_id' => $product->id,
                'sku' => strtoupper(trim((string) $data['sku'])),
                'variant_name' => trim((string) $data['variant_name']),
                'color' => isset($data['color']) && trim((string) $data['color']) !== ''
                    ? trim((string) $data['color'])
                    : null,
                'capacity' => isset($data['capacity']) && trim((string) $data['capacity']) !== ''
                    ? trim((string) $data['capacity'])
                    : null,
                'condition' => $condition->value,
                'unit_id' => $unit->id,
                'default_selling_price' => $price,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateVariant(ProductVariant $variant, array $data): ProductVariant
    {
        return DB::transaction(function () use ($variant, $data): ProductVariant {
            $variant->loadMissing('product');
            $unit = $this->resolveAndValidateUnit($variant->product, (int) $data['unit_id']);

            $condition = $data['condition'] instanceof ProductCondition
                ? $data['condition']
                : ProductCondition::from(strtoupper(trim((string) $data['condition'])));

            $price = $this->normalizeDecimalString($data['default_selling_price'] ?? null);

            $variant->fill([
                'sku' => strtoupper(trim((string) $data['sku'])),
                'variant_name' => trim((string) $data['variant_name']),
                'color' => isset($data['color']) && trim((string) $data['color']) !== ''
                    ? trim((string) $data['color'])
                    : null,
                'capacity' => isset($data['capacity']) && trim((string) $data['capacity']) !== ''
                    ? trim((string) $data['capacity'])
                    : null,
                'condition' => $condition->value,
                'unit_id' => $unit->id,
                'default_selling_price' => $price,
            ]);

            if (array_key_exists('is_active', $data)) {
                $variant->is_active = (bool) $data['is_active'];
            }

            $variant->save();

            return $variant->refresh()->load(['unit', 'barcodes']);
        });
    }

    public function deleteVariant(ProductVariant $variant): void
    {
        if ($this->usageChecker->variantHasTransactions($variant)) {
            throw ValidationException::withMessages([
                'variant' => 'Varian yang sudah memiliki transaksi tidak boleh dihapus; silakan nonaktifkan.',
            ]);
        }

        DB::transaction(function () use ($variant): void {
            $variant->barcodes()->delete();
            $variant->delete();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function addBarcode(ProductVariant $variant, array $data): ProductBarcode
    {
        return DB::transaction(function () use ($variant, $data): ProductBarcode {
            $variant->loadMissing('product');
            $companyId = (int) $variant->product->company_id;
            $normalizedBarcode = trim((string) $data['barcode']);

            $duplicate = ProductBarcode::query()
                ->where('company_id', $companyId)
                ->where('barcode', $normalizedBarcode)
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'barcode' => 'Barcode sudah digunakan oleh varian lain pada perusahaan ini.',
                ]);
            }

            $barcodeType = $data['barcode_type'] instanceof BarcodeType
                ? $data['barcode_type']
                : BarcodeType::from(strtoupper(trim((string) ($data['barcode_type'] ?? BarcodeType::CODE128->value))));

            $hasAnyBarcode = $variant->barcodes()->exists();
            $isPrimary = array_key_exists('is_primary', $data)
                ? (bool) $data['is_primary']
                : ! $hasAnyBarcode;

            if ($isPrimary) {
                $variant->barcodes()->update(['is_primary' => false]);
            }

            return ProductBarcode::query()->create([
                'company_id' => $companyId,
                'product_variant_id' => $variant->id,
                'barcode' => $normalizedBarcode,
                'barcode_type' => $barcodeType->value,
                'is_primary' => $isPrimary,
            ]);
        });
    }

    public function setPrimaryBarcode(ProductBarcode $barcode): ProductBarcode
    {
        return DB::transaction(function () use ($barcode): ProductBarcode {
            ProductBarcode::query()
                ->where('product_variant_id', $barcode->product_variant_id)
                ->update(['is_primary' => false]);

            $barcode->is_primary = true;
            $barcode->save();

            return $barcode->refresh();
        });
    }

    public function deleteBarcode(ProductBarcode $barcode): void
    {
        DB::transaction(function () use ($barcode): void {
            $wasPrimary = $barcode->is_primary;
            $variantId = $barcode->product_variant_id;

            $barcode->delete();

            if ($wasPrimary) {
                $next = ProductBarcode::query()
                    ->where('product_variant_id', $variantId)
                    ->orderBy('id')
                    ->first();

                if ($next) {
                    $next->is_primary = true;
                    $next->save();
                }
            }
        });
    }

    public function findByBarcode(Company $company, string $barcode): ?ProductBarcode
    {
        $normalized = trim($barcode);

        if ($normalized === '') {
            return null;
        }

        return ProductBarcode::query()
            ->where('company_id', $company->id)
            ->where('barcode', $normalized)
            ->with(['variant.product.category', 'variant.product.brand', 'variant.unit'])
            ->first();
    }

    public function assertProductUsableForTransaction(Product $product): void
    {
        if (! $product->is_active) {
            throw ValidationException::withMessages([
                'product_id' => 'Produk nonaktif tidak dapat digunakan pada transaksi baru.',
            ]);
        }

        if (! $product->hasActiveVariant()) {
            throw ValidationException::withMessages([
                'product_id' => 'Produk harus memiliki minimal satu varian aktif sebelum digunakan pada transaksi.',
            ]);
        }
    }

    public function assertVariantUsableForTransaction(ProductVariant $variant): void
    {
        $variant->loadMissing(['product', 'unit']);

        if (! $variant->product || ! $variant->product->is_active) {
            throw ValidationException::withMessages([
                'product_variant_id' => 'Produk nonaktif tidak dapat digunakan pada transaksi baru.',
            ]);
        }

        if (! $variant->is_active) {
            throw ValidationException::withMessages([
                'product_variant_id' => 'Varian nonaktif tidak dapat digunakan pada transaksi baru.',
            ]);
        }

        if ($variant->product->isSerialized() && $variant->unit && $variant->unit->precision !== 0) {
            throw ValidationException::withMessages([
                'product_variant_id' => 'Varian produk SERIALIZED harus menggunakan unit dengan presisi 0.',
            ]);
        }
    }

    private function resolveAndValidateUnit(Product $product, int $unitId): Unit
    {
        $unit = Unit::query()
            ->where('company_id', $product->company_id)
            ->find($unitId);

        if (! $unit) {
            throw ValidationException::withMessages([
                'unit_id' => 'Unit tidak valid untuk perusahaan ini.',
            ]);
        }

        if ($product->isSerialized() && $unit->precision !== 0) {
            throw ValidationException::withMessages([
                'unit_id' => 'Produk SERIALIZED wajib menggunakan unit dengan presisi 0 (satuan utuh).',
            ]);
        }

        return $unit;
    }

    private function normalizeDecimalString(mixed $value): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        $str = trim((string) $value);
        if (! preg_match('/^\d+(\.\d{1,2})?$/', $str)) {
            throw ValidationException::withMessages([
                'default_selling_price' => 'Harga jual default harus berupa angka non-negatif dengan maksimal 2 angka desimal.',
            ]);
        }

        if (! str_contains($str, '.')) {
            return $str.'.00';
        }

        [$intPart, $decPart] = explode('.', $str, 2);

        return $intPart.'.'.str_pad($decPart, 2, '0');
    }
}
