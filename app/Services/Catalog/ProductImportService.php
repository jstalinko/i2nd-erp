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
use App\Models\ProductVariant;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProductImportService
{
    private const REQUIRED_HEADERS = [
        'product_sku',
        'product_name',
        'product_type',
        'category_code',
        'variant_sku',
        'variant_name',
        'unit_abbreviation',
    ];

    public const ALL_HEADERS = [
        'product_sku',
        'product_name',
        'product_type',
        'category_code',
        'brand_code',
        'variant_sku',
        'variant_name',
        'color',
        'capacity',
        'condition',
        'unit_abbreviation',
        'barcode',
        'barcode_type',
        'default_selling_price',
        'description',
    ];

    public function templateCsv(): string
    {
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            return '';
        }

        fputcsv($handle, self::ALL_HEADERS);
        fputcsv($handle, [
            'IP15P',
            'iPhone 15 Pro',
            'SERIALIZED',
            'SMARTPHONE',
            'APPLE',
            'IP15P-256-BLK',
            'iPhone 15 Pro 256GB Black',
            'Black Titanium',
            '256GB',
            'NEW',
            'UNIT',
            '8991234567890',
            'EAN13',
            '18500000.00',
            'Garansi Resmi',
        ]);
        fputcsv($handle, [
            'CASE-IP15',
            'Silicone Case iPhone 15',
            'QUANTITY',
            'ACCESSORIES',
            '',
            'CASE-IP15-CLR',
            'Clear Case iPhone 15',
            'Clear',
            '',
            'NEW',
            'PCS',
            '8991234567891',
            'EAN13',
            '150000.00',
            'Aksesoris pelindung',
        ]);

        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    /**
     * Validate CSV rows without committing anything to the database.
     *
     * @return array<string, mixed>
     */
    public function preview(Company $company, User $user, string $csvContent): array
    {
        $parsed = $this->parseCsv($csvContent);
        $headers = $parsed['headers'];
        $rawRows = $parsed['rows'];

        $missingHeaders = array_values(array_diff(self::REQUIRED_HEADERS, $headers));
        if ($missingHeaders !== []) {
            throw ValidationException::withMessages([
                'file' => 'Header CSV tidak lengkap. Kolom wajib yang hilang: '.implode(', ', $missingHeaders),
            ]);
        }

        if ($rawRows === []) {
            throw ValidationException::withMessages([
                'file' => 'File CSV tidak memiliki baris data untuk diimpor.',
            ]);
        }

        $categories = Category::query()->forCompany($company->id)->get()->keyBy('code');
        $brands = Brand::query()->forCompany($company->id)->get()->keyBy('code');
        $units = Unit::query()->forCompany($company->id)->get()->keyBy('abbreviation');

        $existingProductSkus = Product::query()
            ->forCompany($company->id)
            ->pluck('sku')
            ->flip()
            ->all();

        $existingBarcodes = ProductBarcode::query()
            ->where('company_id', $company->id)
            ->pluck('barcode')
            ->flip()
            ->all();

        $seenProductsInCsv = [];
        $seenVariantKeysInCsv = [];
        $seenBarcodesInCsv = [];

        $previewRows = [];
        $validPayloads = [];
        $validCount = 0;
        $failedCount = 0;

        foreach ($rawRows as $entry) {
            $rowNumber = $entry['row_number'];
            $data = $entry['data'];
            $errors = [];

            $productSku = strtoupper(trim((string) ($data['product_sku'] ?? '')));
            $productName = trim((string) ($data['product_name'] ?? ''));
            $productType = strtoupper(trim((string) ($data['product_type'] ?? '')));
            $categoryCode = strtoupper(trim((string) ($data['category_code'] ?? '')));
            $brandCode = strtoupper(trim((string) ($data['brand_code'] ?? '')));
            $variantSku = strtoupper(trim((string) ($data['variant_sku'] ?? '')));
            $variantName = trim((string) ($data['variant_name'] ?? ''));
            $color = trim((string) ($data['color'] ?? ''));
            $capacity = trim((string) ($data['capacity'] ?? ''));
            $condition = strtoupper(trim((string) ($data['condition'] ?? ProductCondition::NEW->value)));
            if ($condition === '') {
                $condition = ProductCondition::NEW->value;
            }
            $unitAbbr = strtoupper(trim((string) ($data['unit_abbreviation'] ?? '')));
            $barcode = trim((string) ($data['barcode'] ?? ''));
            $barcodeType = strtoupper(trim((string) ($data['barcode_type'] ?? BarcodeType::CODE128->value)));
            if ($barcodeType === '') {
                $barcodeType = BarcodeType::CODE128->value;
            }
            $priceRaw = trim((string) ($data['default_selling_price'] ?? ''));
            $description = trim((string) ($data['description'] ?? ''));

            // Validate required fields & formats
            if ($productSku === '') {
                $errors[] = 'product_sku wajib diisi.';
            } elseif (! preg_match('/^[A-Z0-9._-]+$/', $productSku)) {
                $errors[] = 'product_sku hanya boleh berisi huruf, angka, titik, strip, atau underscore.';
            } elseif (isset($existingProductSkus[$productSku])) {
                $errors[] = "SKU produk '{$productSku}' sudah terdaftar di database.";
            }

            if ($productName === '') {
                $errors[] = 'product_name wajib diisi.';
            }

            if (! in_array($productType, ProductType::values(), true)) {
                $errors[] = "product_type '{$productType}' tidak valid (harus SERIALIZED atau QUANTITY).";
            }

            $category = $categories->get($categoryCode);
            if ($categoryCode === '' || ! $category) {
                $errors[] = "category_code '{$categoryCode}' tidak ditemukan pada perusahaan.";
            } elseif (! $category->is_active) {
                $errors[] = "Kategori '{$categoryCode}' berstatus nonaktif.";
            }

            $brand = null;
            if ($brandCode !== '') {
                $brand = $brands->get($brandCode);
                if (! $brand) {
                    $errors[] = "brand_code '{$brandCode}' tidak ditemukan pada perusahaan.";
                } elseif (! $brand->is_active) {
                    $errors[] = "Brand '{$brandCode}' berstatus nonaktif.";
                }
            }

            if ($variantSku === '') {
                $errors[] = 'variant_sku wajib diisi.';
            } elseif (! preg_match('/^[A-Z0-9._-]+$/', $variantSku)) {
                $errors[] = 'variant_sku hanya boleh berisi huruf, angka, titik, strip, atau underscore.';
            }

            if ($variantName === '') {
                $errors[] = 'variant_name wajib diisi.';
            }

            if (! in_array($condition, ProductCondition::values(), true)) {
                $errors[] = "condition '{$condition}' tidak valid (NEW, USED, atau REFURBISHED).";
            }

            $unit = $units->get($unitAbbr);
            if ($unitAbbr === '' || ! $unit) {
                $errors[] = "unit_abbreviation '{$unitAbbr}' tidak ditemukan pada perusahaan.";
            } elseif (! $unit->is_active) {
                $errors[] = "Unit '{$unitAbbr}' berstatus nonaktif.";
            } elseif ($productType === ProductType::SERIALIZED->value && $unit->precision !== 0) {
                $errors[] = "Produk SERIALIZED wajib memakai unit berpresisi 0 (unit '{$unitAbbr}' memiliki presisi {$unit->precision}).";
            }

            $normalizedPrice = null;
            if ($priceRaw !== '') {
                if (! preg_match('/^\d+(\.\d{1,2})?$/', $priceRaw)) {
                    $errors[] = "default_selling_price '{$priceRaw}' bukan angka desimal non-negatif yang valid.";
                } else {
                    if (! str_contains($priceRaw, '.')) {
                        $normalizedPrice = $priceRaw.'.00';
                    } else {
                        [$intPart, $decPart] = explode('.', $priceRaw, 2);
                        $normalizedPrice = $intPart.'.'.str_pad($decPart, 2, '0');
                    }
                }
            }

            if ($barcode !== '') {
                if (! in_array($barcodeType, BarcodeType::values(), true)) {
                    $errors[] = "barcode_type '{$barcodeType}' tidak valid.";
                }

                if (isset($existingBarcodes[$barcode])) {
                    $errors[] = "Barcode '{$barcode}' sudah terdaftar di database.";
                } elseif (isset($seenBarcodesInCsv[$barcode])) {
                    $errors[] = "Barcode '{$barcode}' duplikat dengan baris {$seenBarcodesInCsv[$barcode]}.";
                }
            }

            // Cross-row product consistency & variant uniqueness inside CSV
            if ($productSku !== '' && $variantSku !== '') {
                $variantKey = $productSku.'|'.$variantSku;
                if (isset($seenVariantKeysInCsv[$variantKey])) {
                    $errors[] = "Kombinasi SKU produk & varian '{$variantSku}' duplikat dengan baris {$seenVariantKeysInCsv[$variantKey]}.";
                }

                if (isset($seenProductsInCsv[$productSku])) {
                    $prev = $seenProductsInCsv[$productSku];
                    if ($prev['product_type'] !== $productType || $prev['category_code'] !== $categoryCode || $prev['product_name'] !== $productName) {
                        $errors[] = "Definisi produk untuk SKU '{$productSku}' tidak konsisten dengan baris {$prev['row_number']}.";
                    }
                }
            }

            $isValid = $errors === [];

            if ($isValid) {
                $validCount++;
                $seenVariantKeysInCsv[$productSku.'|'.$variantSku] = $rowNumber;
                if (! isset($seenProductsInCsv[$productSku])) {
                    $seenProductsInCsv[$productSku] = [
                        'row_number' => $rowNumber,
                        'product_name' => $productName,
                        'product_type' => $productType,
                        'category_code' => $categoryCode,
                    ];
                }
                if ($barcode !== '') {
                    $seenBarcodesInCsv[$barcode] = $rowNumber;
                }

                $validPayloads[] = [
                    'row_number' => $rowNumber,
                    'product_sku' => $productSku,
                    'product_name' => $productName,
                    'product_type' => $productType,
                    'category_id' => $category->id,
                    'brand_id' => $brand?->id,
                    'description' => $description !== '' ? $description : null,
                    'variant_sku' => $variantSku,
                    'variant_name' => $variantName,
                    'color' => $color !== '' ? $color : null,
                    'capacity' => $capacity !== '' ? $capacity : null,
                    'condition' => $condition,
                    'unit_id' => $unit->id,
                    'default_selling_price' => $normalizedPrice,
                    'barcode' => $barcode !== '' ? $barcode : null,
                    'barcode_type' => $barcodeType,
                ];
            } else {
                $failedCount++;
            }

            $previewRows[] = [
                'row_number' => $rowNumber,
                'status' => $isValid ? 'valid' : 'failed',
                'errors' => $errors,
                'data' => [
                    'product_sku' => $productSku,
                    'product_name' => $productName,
                    'product_type' => $productType,
                    'category_code' => $categoryCode,
                    'brand_code' => $brandCode,
                    'variant_sku' => $variantSku,
                    'variant_name' => $variantName,
                    'condition' => $condition,
                    'unit_abbreviation' => $unitAbbr,
                    'barcode' => $barcode,
                    'default_selling_price' => $normalizedPrice ?? $priceRaw,
                ],
            ];
        }

        $previewToken = (string) Str::uuid();
        Cache::put(
            $this->cacheKey($company->id, $user->id, $previewToken),
            [
                'valid_payloads' => $validPayloads,
                'summary' => [
                    'total_rows' => count($previewRows),
                    'valid_rows' => $validCount,
                    'failed_rows' => $failedCount,
                ],
            ],
            now()->addMinutes(30)
        );

        return [
            'preview_token' => $previewToken,
            'summary' => [
                'total_rows' => count($previewRows),
                'valid_rows' => $validCount,
                'failed_rows' => $failedCount,
            ],
            'rows' => $previewRows,
        ];
    }

    /**
     * Commit previously previewed valid rows only after explicit user confirmation.
     *
     * @return array{products_created: int, variants_created: int, barcodes_created: int}
     */
    public function commit(Company $company, User $user, string $previewToken, bool $confirmed): array
    {
        if (! $confirmed) {
            throw ValidationException::withMessages([
                'confirmed' => 'Konfirmasi eksplisit diperlukan sebelum menyimpan hasil import.',
            ]);
        }

        $key = $this->cacheKey($company->id, $user->id, $previewToken);
        /** @var array{valid_payloads: list<array<string, mixed>>, summary: array<string, int>}|null $cached */
        $cached = Cache::pull($key);

        if ($cached === null) {
            throw ValidationException::withMessages([
                'preview_token' => 'Sesi preview import tidak ditemukan, sudah digunakan, atau telah kedaluwarsa. Silakan upload ulang.',
            ]);
        }

        $payloads = $cached['valid_payloads'];

        if ($payloads === []) {
            throw ValidationException::withMessages([
                'preview_token' => 'Tidak ada baris valid untuk disimpan.',
            ]);
        }

        return DB::transaction(function () use ($company, $payloads): array {
            $createdProducts = [];
            $productsCount = 0;
            $variantsCount = 0;
            $barcodesCount = 0;

            foreach ($payloads as $row) {
                $sku = $row['product_sku'];

                if (! isset($createdProducts[$sku])) {
                    $alreadyExists = Product::query()
                        ->forCompany($company->id)
                        ->where('sku', $sku)
                        ->exists();

                    if ($alreadyExists) {
                        throw ValidationException::withMessages([
                            'preview_token' => "SKU produk '{$sku}' sudah muncul di database sejak preview dibuat.",
                        ]);
                    }

                    $createdProducts[$sku] = Product::query()->create([
                        'company_id' => $company->id,
                        'category_id' => $row['category_id'],
                        'brand_id' => $row['brand_id'],
                        'sku' => $sku,
                        'name' => $row['product_name'],
                        'product_type' => $row['product_type'],
                        'description' => $row['description'],
                        'is_active' => true,
                    ]);
                    $productsCount++;
                }

                /** @var Product $product */
                $product = $createdProducts[$sku];

                $variant = ProductVariant::query()->create([
                    'product_id' => $product->id,
                    'sku' => $row['variant_sku'],
                    'variant_name' => $row['variant_name'],
                    'color' => $row['color'],
                    'capacity' => $row['capacity'],
                    'condition' => $row['condition'],
                    'unit_id' => $row['unit_id'],
                    'default_selling_price' => $row['default_selling_price'],
                    'is_active' => true,
                ]);
                $variantsCount++;

                if ($row['barcode'] !== null) {
                    $barcodeExists = ProductBarcode::query()
                        ->where('company_id', $company->id)
                        ->where('barcode', $row['barcode'])
                        ->exists();

                    if ($barcodeExists) {
                        throw ValidationException::withMessages([
                            'preview_token' => "Barcode '{$row['barcode']}' sudah terdaftar di database sejak preview dibuat.",
                        ]);
                    }

                    ProductBarcode::query()->create([
                        'company_id' => $company->id,
                        'product_variant_id' => $variant->id,
                        'barcode' => $row['barcode'],
                        'barcode_type' => $row['barcode_type'],
                        'is_primary' => true,
                    ]);
                    $barcodesCount++;
                }
            }

            return [
                'products_created' => $productsCount,
                'variants_created' => $variantsCount,
                'barcodes_created' => $barcodesCount,
            ];
        });
    }

    private function cacheKey(int $companyId, int $userId, string $token): string
    {
        return "catalog_import:{$companyId}:{$userId}:{$token}";
    }

    /**
     * @return array{headers: list<string>, rows: list<array{row_number: int, data: array<string, string>}>}
     */
    private function parseCsv(string $csvContent): array
    {
        $clean = preg_replace('/^\xEF\xBB\xBF/', '', $csvContent) ?? $csvContent;
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            return ['headers' => [], 'rows' => []];
        }

        fwrite($handle, $clean);
        rewind($handle);

        $headerRow = fgetcsv($handle);
        if (! is_array($headerRow)) {
            fclose($handle);

            return ['headers' => [], 'rows' => []];
        }

        $headers = array_map(
            static fn ($col): string => strtolower(trim((string) $col)),
            $headerRow
        );

        $rows = [];
        $lineNumber = 1;
        while (($values = fgetcsv($handle)) !== false) {
            $lineNumber++;

            // Skip completely blank lines
            $nonEmpty = array_filter($values, static fn ($v): bool => trim((string) $v) !== '');
            if ($nonEmpty === []) {
                continue;
            }

            $assoc = [];
            foreach ($headers as $idx => $header) {
                if ($header === '') {
                    continue;
                }
                $assoc[$header] = isset($values[$idx]) ? trim((string) $values[$idx]) : '';
            }

            $rows[] = [
                'row_number' => $lineNumber,
                'data' => $assoc,
            ];
        }

        fclose($handle);

        return [
            'headers' => array_values(array_filter($headers, static fn (string $h): bool => $h !== '')),
            'rows' => $rows,
        ];
    }
}
