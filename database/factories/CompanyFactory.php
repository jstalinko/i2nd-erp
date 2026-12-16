<?php

namespace Database\Factories;

use App\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Company>
 */
class CompanyFactory extends Factory
{
    protected $model = Company::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->company();

        return [
            'name' => $name,
            'code' => strtoupper(fake()->unique()->bothify('CMP-###')),
            'legal_name' => 'PT '.$name,
            'tax_number' => fake()->optional()->numerify('##.###.###.#-###.###'),
            'currency_code' => 'IDR',
            'timezone' => 'Asia/Jakarta',
            'locale' => 'id_ID',
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
