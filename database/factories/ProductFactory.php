<?php

namespace Database\Factories;

use App\Enums\ProductType;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    protected $model = Product::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'category_id' => Category::factory(),
            'brand_id' => Brand::factory(),
            'sku' => strtoupper(fake()->unique()->bothify('PRD-#####')),
            'name' => fake()->words(3, true),
            'product_type' => ProductType::SERIALIZED->value,
            'description' => fake()->optional()->sentence(),
            'is_active' => true,
        ];
    }

    public function serialized(): static
    {
        return $this->state(fn () => ['product_type' => ProductType::SERIALIZED->value]);
    }

    public function quantity(): static
    {
        return $this->state(fn () => ['product_type' => ProductType::QUANTITY->value]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
