<?php

namespace Database\Seeders;

use App\Enums\WarehouseType;
use App\Models\Branch;
use App\Models\Warehouse;
use Illuminate\Database\Seeder;

/**
 * Seeds one main warehouse ("Gudang Utama") for every branch.
 * Idempotent: safe to run multiple times.
 */
class WarehouseSeeder extends Seeder
{
    public function run(): void
    {
        Branch::query()->each(function (Branch $branch): void {
            Warehouse::query()->firstOrCreate(
                [
                    'branch_id' => $branch->id,
                    'code' => 'MAIN',
                ],
                [
                    'name' => 'Gudang Utama '.$branch->name,
                    'type' => WarehouseType::MAIN->value,
                    'address' => $branch->address,
                    'is_active' => true,
                ]
            );
        });
    }
}
