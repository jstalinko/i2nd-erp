<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\Role;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Role>
 */
class RoleFactory extends Factory
{
    protected $model = Role::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'name' => fake()->jobTitle(),
            'code' => strtoupper(fake()->unique()->bothify('ROLE_###')),
            'description' => fake()->optional()->sentence(),
            'is_global' => false,
            'is_system' => false,
        ];
    }

    public function global(): static
    {
        return $this->state(fn () => ['is_global' => true]);
    }
}
