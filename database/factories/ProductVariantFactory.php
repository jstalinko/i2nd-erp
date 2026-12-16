<?php

namespace Database\Factories;

use App\Enums\ProductCondition;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductVariant>
 */
class ProductVariantFactory extends Factory
{
    protected $model = ProductVariant::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'sku' => strtoupper(fake()->unique()->bothify('VAR-#####')),
            'variant_name' => fake()->words(2, true),
            'color' => fake()->optional()->safeColorName(),
            'capacity' => fake()->optional()->randomElement(['64GB', '128GB', '256GB', '512GB']),
            'condition' => ProductCondition::NEW->value,
            'unit_id' => Unit::factory(),
            'default_selling_price' => '1500000.00',
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
