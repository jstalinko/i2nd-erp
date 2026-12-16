<?php

namespace Database\Factories;

use App\Enums\WarehouseType;
use App\Models\Branch;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Warehouse>
 */
class WarehouseFactory extends Factory
{
    protected $model = Warehouse::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'code' => strtoupper(fake()->unique()->bothify('WH-###')),
            'name' => 'Gudang '.fake()->word(),
            'type' => fake()->randomElement(WarehouseType::cases())->value,
            'address' => fake()->optional()->streetAddress(),
            'is_active' => true,
        ];
    }

    public function ofType(WarehouseType $type): static
    {
        return $this->state(fn () => ['type' => $type->value]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
