<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Unit>
 */
class UnitFactory extends Factory
{
    protected $model = Unit::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'name' => 'Unit '.fake()->unique()->word(),
            'abbreviation' => strtoupper(fake()->unique()->lexify('U??')),
            'precision' => 0,
            'is_active' => true,
        ];
    }
}
