<?php

namespace Database\Factories;

use App\Models\Permission;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Permission>
 */
class PermissionFactory extends Factory
{
    protected $model = Permission::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $module = fake()->randomElement(['sales', 'purchases', 'inventory', 'service', 'finance', 'users']);
        $action = fake()->unique()->lexify('action_????');

        return [
            'name' => ucfirst($module).' '.$action,
            'code' => "{$module}.{$action}",
            'module' => $module,
        ];
    }
}
