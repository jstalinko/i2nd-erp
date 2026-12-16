<?php

namespace Database\Factories;

use App\Enums\BarcodeType;
use App\Models\Company;
use App\Models\ProductBarcode;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductBarcode>
 */
class ProductBarcodeFactory extends Factory
{
    protected $model = ProductBarcode::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'product_variant_id' => ProductVariant::factory(),
            'barcode' => fake()->unique()->ean13(),
            'barcode_type' => BarcodeType::EAN13->value,
            'is_primary' => true,
        ];
    }
}
