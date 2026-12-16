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
 * Development / demo user seeder for every RBAC role level with one branch.
 * Do NOT use these demo credentials in production.
 */
class DemoUserSeeder extends Seeder
{
    public const DEMO_PASSWORD = 'Password123!';

    public function run(): void
    {
        $company = Company::query()->firstOrCreate(
            ['code' => 'I2ND'],
            [
                'name' => 'i2ndstore Demo Retail',
                'legal_name' => 'PT i2ndstore Demo Nusantara',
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

        $branch = Branch::query()->firstOrCreate(
            [
                'company_id' => $company->id,
                'code' => 'CB-01',
            ],
            [
                'name' => 'Cabang Utama Demo',
                'address' => 'Jl. Demo Pusat No. 1',
                'city' => 'Jakarta Selatan',
                'province' => 'DKI Jakarta',
                'postal_code' => '12190',
                'phone' => '021-5550101',
                'is_active' => true,
            ]
        );

        $warehouses = [];
        foreach ([
            ['code' => 'STORE-01', 'name' => 'Gudang Toko CB-01', 'type' => WarehouseType::STORE->value],
            ['code' => 'MAIN-01', 'name' => 'Gudang Utama CB-01', 'type' => WarehouseType::MAIN->value],
            ['code' => 'SVC-01', 'name' => 'Gudang Service CB-01', 'type' => WarehouseType::SERVICE->value],
            ['code' => 'TRN-01', 'name' => 'Gudang Transit CB-01', 'type' => WarehouseType::TRANSIT->value],
            ['code' => 'RTN-01', 'name' => 'Gudang Retur CB-01', 'type' => WarehouseType::RETURN->value],
        ] as $item) {
            $warehouses[$item['type']] = Warehouse::query()->firstOrCreate(
                [
                    'branch_id' => $branch->id,
                    'code' => $item['code'],
                ],
                [
                    'name' => $item['name'],
                    'type' => $item['type'],
                    'is_active' => true,
                ]
            );
        }

        $demoAccounts = [
            [
                'role_code' => 'OWNER',
                'name' => 'Demo Owner',
                'email' => 'owner@demo.test',
                'username' => 'owner',
                'phone' => '081100000001',
                'scope' => 'global',
                'warehouse_type' => null,
            ],
            [
                'role_code' => 'SUPER_ADMIN',
                'name' => 'Demo Super Admin',
                'email' => 'superadmin@demo.test',
                'username' => 'superadmin',
                'phone' => '081100000002',
                'scope' => 'global',
                'warehouse_type' => null,
            ],
            [
                'role_code' => 'FINANCE',
                'name' => 'Demo Finance',
                'email' => 'finance@demo.test',
                'username' => 'finance',
                'phone' => '081100000003',
                'scope' => 'global',
                'warehouse_type' => null,
            ],
            [
                'role_code' => 'PURCHASING',
                'name' => 'Demo Purchasing',
                'email' => 'purchasing@demo.test',
                'username' => 'purchasing',
                'phone' => '081100000004',
                'scope' => 'global',
                'warehouse_type' => null,
            ],
            [
                'role_code' => 'AUDITOR',
                'name' => 'Demo Auditor',
                'email' => 'auditor@demo.test',
                'username' => 'auditor',
                'phone' => '081100000005',
                'scope' => 'global',
                'warehouse_type' => null,
            ],
            [
                'role_code' => 'BRANCH_MANAGER',
                'name' => 'Demo Branch Manager',
                'email' => 'branch.manager@demo.test',
                'username' => 'branch.manager',
                'phone' => '081100000006',
                'scope' => 'branch',
                'warehouse_type' => null,
            ],
            [
                'role_code' => 'CASHIER',
                'name' => 'Demo Cashier',
                'email' => 'cashier@demo.test',
                'username' => 'cashier',
                'phone' => '081100000007',
                'scope' => 'branch',
                'warehouse_type' => WarehouseType::STORE->value,
            ],
            [
                'role_code' => 'SALES',
                'name' => 'Demo Sales',
                'email' => 'sales@demo.test',
                'username' => 'sales',
                'phone' => '081100000008',
                'scope' => 'branch',
                'warehouse_type' => WarehouseType::STORE->value,
            ],
            [
                'role_code' => 'TECHNICIAN',
                'name' => 'Demo Technician',
                'email' => 'technician@demo.test',
                'username' => 'technician',
                'phone' => '081100000009',
                'scope' => 'branch',
                'warehouse_type' => WarehouseType::SERVICE->value,
            ],
            [
                'role_code' => 'WAREHOUSE_STAFF',
                'name' => 'Demo Warehouse Staff',
                'email' => 'warehouse@demo.test',
                'username' => 'warehouse',
                'phone' => '081100000010',
                'scope' => 'branch',
                'warehouse_type' => WarehouseType::MAIN->value,
            ],
        ];

        foreach ($demoAccounts as $account) {
            $role = $roles->get($account['role_code']);
            if (! $role) {
                continue;
            }

            $isGlobal = $account['scope'] === 'global';

            $user = User::query()->updateOrCreate(
                ['email' => $account['email']],
                [
                    'company_id' => $company->id,
                    'global_role_id' => $isGlobal ? $role->id : null,
                    'name' => $account['name'],
                    'username' => $account['username'],
                    'phone' => $account['phone'],
                    'password' => self::DEMO_PASSWORD,
                    'is_admin' => false,
                    'is_active' => true,
                    'email_verified_at' => now(),
                ]
            );

            $warehouseId = $account['warehouse_type'] !== null
                ? ($warehouses[$account['warehouse_type']]->id ?? null)
                : null;

            UserBranchAccess::query()->updateOrCreate(
                [
                    'user_id' => $user->id,
                    'branch_id' => $branch->id,
                ],
                [
                    'role_id' => $role->id,
                    'warehouse_id' => $warehouseId,
                    'is_default' => true,
                    'is_active' => true,
                ]
            );
        }
    }
}
