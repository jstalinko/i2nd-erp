<?php

namespace Database\Seeders;

use App\Enums\WarehouseType;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Models\UserBranchAccess;
use App\Models\Warehouse;
use App\Services\Identity\RbacCatalogService;
use Illuminate\Database\Seeder;

/**
 * Development / example data seeder only (not for production).
 */
class FoundationSeeder extends Seeder
{
    public function run(): void
    {
        $company = Company::query()->firstOrCreate(
            ['code' => 'I2ND'],
            [
                'name' => 'i2ndstore Retail',
                'legal_name' => 'PT i2ndstore Teknologi Nusantara',
                'tax_number' => null,
                'currency_code' => 'IDR',
                'timezone' => 'Asia/Jakarta',
                'locale' => 'id_ID',
                'is_active' => true,
            ]
        );

        $roles = app(RbacCatalogService::class)
            ->seedDefaultRolesForCompany($company)
            ->keyBy('code');

        $sampleBranches = [
            ['code' => 'HO-01', 'name' => 'Cabang Pusat Contoh', 'city' => 'Jakarta Selatan', 'province' => 'DKI Jakarta', 'address' => 'Jl. Contoh Pusat No. 1'],
            ['code' => 'CB-02', 'name' => 'Cabang Bandung Contoh', 'city' => 'Bandung', 'province' => 'Jawa Barat', 'address' => 'Jl. Contoh Asia Afrika No. 2'],
            ['code' => 'CB-03', 'name' => 'Cabang Surabaya Contoh', 'city' => 'Surabaya', 'province' => 'Jawa Timur', 'address' => 'Jl. Contoh Tunjungan No. 3'],
        ];

        $branches = [];
        foreach ($sampleBranches as $item) {
            $branch = Branch::query()->firstOrCreate(
                ['company_id' => $company->id, 'code' => $item['code']],
                [
                    'name' => $item['name'],
                    'address' => $item['address'],
                    'city' => $item['city'],
                    'province' => $item['province'],
                    'is_active' => true,
                ]
            );

            $branches[] = $branch;

            foreach ([
                ['code' => 'STORE', 'name' => 'Gudang Toko '.$branch->code, 'type' => WarehouseType::STORE->value],
                ['code' => 'MAIN', 'name' => 'Gudang Utama '.$branch->code, 'type' => WarehouseType::MAIN->value],
                ['code' => 'SERVICE', 'name' => 'Gudang Service '.$branch->code, 'type' => WarehouseType::SERVICE->value],
                ['code' => 'TRANSIT', 'name' => 'Gudang Transit '.$branch->code, 'type' => WarehouseType::TRANSIT->value],
            ] as $wh) {
                Warehouse::query()->firstOrCreate(
                    ['branch_id' => $branch->id, 'code' => $wh['code']],
                    [
                        'name' => $wh['name'],
                        'type' => $wh['type'],
                        'is_active' => true,
                    ]
                );
            }
        }

        User::query()->updateOrCreate(
            ['email' => 'admin@example.test'],
            [
                'company_id' => $company->id,
                'global_role_id' => $roles->get('OWNER')?->id,
                'name' => 'Owner Contoh',
                'password' => 'password',
                'is_admin' => false,
                'is_active' => true,
                'email_verified_at' => now(),
            ]
        );

        $multiBranchUser = User::query()->updateOrCreate(
            ['email' => 'manager@example.test'],
            [
                'company_id' => $company->id,
                'global_role_id' => null,
                'name' => 'Manager Multi-Cabang Contoh',
                'password' => 'password',
                'is_admin' => false,
                'is_active' => true,
                'email_verified_at' => now(),
            ]
        );

        $branchManagerRole = $roles->get('BRANCH_MANAGER');

        foreach (array_slice($branches, 0, 2) as $index => $branch) {
            UserBranchAccess::query()->updateOrCreate(
                ['user_id' => $multiBranchUser->id, 'branch_id' => $branch->id],
                [
                    'role_id' => $branchManagerRole?->id,
                    'warehouse_id' => null,
                    'is_default' => $index === 0,
                    'is_active' => true,
                ]
            );
        }
    }
}
