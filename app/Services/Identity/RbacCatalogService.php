<?php

namespace App\Services\Identity;

use App\Models\Company;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class RbacCatalogService
{
    /**
     * Default permission definitions (initial seed, extensible via DB).
     *
     * @return list<array{code: string, name: string, module: string}>
     */
    public function defaultPermissions(): array
    {
        return [
            ['code' => 'dashboard.view', 'name' => 'Lihat Dashboard', 'module' => 'dashboard'],
            ['code' => 'company.view', 'name' => 'Lihat Pengaturan Perusahaan', 'module' => 'foundation'],
            ['code' => 'company.manage', 'name' => 'Kelola Pengaturan Perusahaan', 'module' => 'foundation'],
            ['code' => 'branches.view', 'name' => 'Lihat Cabang', 'module' => 'foundation'],
            ['code' => 'branches.manage', 'name' => 'Kelola Cabang', 'module' => 'foundation'],
            ['code' => 'warehouses.view', 'name' => 'Lihat Gudang', 'module' => 'foundation'],
            ['code' => 'warehouses.manage', 'name' => 'Kelola Gudang', 'module' => 'foundation'],
            ['code' => 'catalog.view', 'name' => 'Lihat Katalog Produk', 'module' => 'catalog'],
            ['code' => 'catalog.manage', 'name' => 'Kelola Katalog Produk & Import', 'module' => 'catalog'],
            ['code' => 'sales.view', 'name' => 'Lihat Penjualan', 'module' => 'sales'],
            ['code' => 'sales.create', 'name' => 'Buat Transaksi Penjualan', 'module' => 'sales'],
            ['code' => 'sales.post', 'name' => 'Posting Penjualan', 'module' => 'sales'],
            ['code' => 'sales.return', 'name' => 'Proses Retur Penjualan', 'module' => 'sales'],
            ['code' => 'purchases.view', 'name' => 'Lihat Pembelian', 'module' => 'purchases'],
            ['code' => 'purchases.create', 'name' => 'Buat Purchase Order & Penerimaan', 'module' => 'purchases'],
            ['code' => 'purchases.approve', 'name' => 'Setujui Purchase Order', 'module' => 'purchases'],
            ['code' => 'inventory.view', 'name' => 'Lihat Stok & IMEI', 'module' => 'inventory'],
            ['code' => 'inventory.adjust', 'name' => 'Ajukan/Proses Stock Adjustment & Opname', 'module' => 'inventory'],
            ['code' => 'inventory.approve', 'name' => 'Setujui Stock Opname & Adjustment', 'module' => 'inventory'],
            ['code' => 'transfer.create', 'name' => 'Buat Transfer Stok', 'module' => 'transfer'],
            ['code' => 'transfer.approve', 'name' => 'Setujui Transfer Stok', 'module' => 'transfer'],
            ['code' => 'service.manage', 'name' => 'Kelola Tiket & Pekerjaan Service', 'module' => 'service'],
            ['code' => 'finance.view', 'name' => 'Lihat Keuangan & Akuntansi', 'module' => 'finance'],
            ['code' => 'finance.post', 'name' => 'Posting Pembayaran & Jurnal', 'module' => 'finance'],
            ['code' => 'reports.export', 'name' => 'Ekspor Laporan & Data', 'module' => 'reports'],
            ['code' => 'users.manage', 'name' => 'Kelola Pengguna & Akses Cabang', 'module' => 'identity'],
            ['code' => 'roles.manage', 'name' => 'Kelola Role & Permission', 'module' => 'identity'],
            ['code' => 'attendance.view_all', 'name' => 'Lihat Rekap Absensi Semua Karyawan', 'module' => 'attendance'],
            ['code' => 'audit.view', 'name' => 'Lihat Audit Trail', 'module' => 'audit'],
        ];
    }

    /**
     * Initial configurable role templates per company (seed awal, bukan batas permanen).
     *
     * @return list<array{code: string, name: string, description: string, is_global: bool, permissions: list<string>}>
     */
    public function defaultRoles(): array
    {
        $allPermissions = array_column($this->defaultPermissions(), 'code');

        return [
            [
                'code' => 'OWNER',
                'name' => 'Owner',
                'description' => 'Pemilik perusahaan dengan akses penuh lintas cabang.',
                'is_global' => true,
                'permissions' => $allPermissions,
            ],
            [
                'code' => 'SUPER_ADMIN',
                'name' => 'Super Admin',
                'description' => 'Administrator sistem dengan akses penuh lintas cabang.',
                'is_global' => true,
                'permissions' => $allPermissions,
            ],
            [
                'code' => 'FINANCE',
                'name' => 'Finance',
                'description' => 'Tim keuangan dan akuntansi.',
                'is_global' => true,
                'permissions' => [
                    'dashboard.view',
                    'company.view',
                    'branches.view',
                    'warehouses.view',
                    'catalog.view',
                    'sales.view',
                    'purchases.view',
                    'finance.view',
                    'finance.post',
                    'reports.export',
                ],
            ],
            [
                'code' => 'PURCHASING',
                'name' => 'Purchasing',
                'description' => 'Tim pembelian supplier dan pengadaan.',
                'is_global' => true,
                'permissions' => [
                    'dashboard.view',
                    'branches.view',
                    'warehouses.view',
                    'catalog.view',
                    'catalog.manage',
                    'purchases.view',
                    'purchases.create',
                    'purchases.approve',
                    'inventory.view',
                    'reports.export',
                ],
            ],
            [
                'code' => 'AUDITOR',
                'name' => 'Auditor',
                'description' => 'Pemeriksa kepatuhan dan laporan (read-only + export).',
                'is_global' => true,
                'permissions' => [
                    'dashboard.view',
                    'company.view',
                    'branches.view',
                    'warehouses.view',
                    'catalog.view',
                    'sales.view',
                    'purchases.view',
                    'inventory.view',
                    'finance.view',
                    'reports.export',
                    'attendance.view_all',
                    'audit.view',
                ],
            ],
            [
                'code' => 'BRANCH_MANAGER',
                'name' => 'Branch Manager',
                'description' => 'Kepala cabang dengan akses operasional pada cabang yang ditugaskan.',
                'is_global' => false,
                'permissions' => [
                    'dashboard.view',
                    'company.view',
                    'branches.view',
                    'warehouses.view',
                    'catalog.view',
                    'sales.view',
                    'sales.create',
                    'sales.post',
                    'sales.return',
                    'purchases.view',
                    'purchases.create',
                    'inventory.view',
                    'inventory.adjust',
                    'inventory.approve',
                    'transfer.create',
                    'transfer.approve',
                    'service.manage',
                    'finance.view',
                    'reports.export',
                    'attendance.view_all',
                ],
            ],
            [
                'code' => 'CASHIER',
                'name' => 'Cashier',
                'description' => 'Kasir POS pada cabang yang ditugaskan.',
                'is_global' => false,
                'permissions' => [
                    'dashboard.view',
                    'branches.view',
                    'warehouses.view',
                    'catalog.view',
                    'sales.view',
                    'sales.create',
                    'sales.post',
                    'inventory.view',
                ],
            ],
            [
                'code' => 'SALES',
                'name' => 'Sales',
                'description' => 'Staf penjualan pada cabang yang ditugaskan.',
                'is_global' => false,
                'permissions' => [
                    'dashboard.view',
                    'branches.view',
                    'warehouses.view',
                    'catalog.view',
                    'sales.view',
                    'sales.create',
                    'inventory.view',
                ],
            ],
            [
                'code' => 'TECHNICIAN',
                'name' => 'Technician',
                'description' => 'Teknisi service HP pada cabang yang ditugaskan.',
                'is_global' => false,
                'permissions' => [
                    'dashboard.view',
                    'branches.view',
                    'warehouses.view',
                    'catalog.view',
                    'service.manage',
                    'inventory.view',
                ],
            ],
            [
                'code' => 'WAREHOUSE_STAFF',
                'name' => 'Warehouse Staff',
                'description' => 'Staf gudang untuk penerimaan, stok, dan transfer pada gudang/cabang yang ditugaskan.',
                'is_global' => false,
                'permissions' => [
                    'dashboard.view',
                    'branches.view',
                    'warehouses.view',
                    'catalog.view',
                    'inventory.view',
                    'inventory.adjust',
                    'transfer.create',
                    'purchases.view',
                ],
            ],
        ];
    }

    /**
     * @return Collection<int, Permission>
     */
    public function seedPermissions(): Collection
    {
        foreach ($this->defaultPermissions() as $item) {
            Permission::query()->firstOrCreate(
                ['code' => $item['code']],
                [
                    'name' => $item['name'],
                    'module' => $item['module'],
                ]
            );
        }

        return Permission::query()->orderBy('module')->orderBy('code')->get();
    }

    /**
     * @return Collection<int, Role>
     */
    public function seedDefaultRolesForCompany(Company $company): Collection
    {
        return DB::transaction(function () use ($company): Collection {
            $permissions = $this->seedPermissions()->keyBy('code');

            foreach ($this->defaultRoles() as $template) {
                $role = Role::query()->firstOrCreate(
                    [
                        'company_id' => $company->id,
                        'code' => $template['code'],
                    ],
                    [
                        'name' => $template['name'],
                        'description' => $template['description'],
                        'is_global' => $template['is_global'],
                        'is_system' => true,
                    ]
                );

                $permissionIds = collect($template['permissions'])
                    ->map(static fn (string $code): ?int => $permissions->get($code)?->id)
                    ->filter()
                    ->values()
                    ->all();

                if ($role->wasRecentlyCreated) {
                    $role->permissions()->sync($permissionIds);
                } elseif ($role->is_system) {
                    $role->permissions()->syncWithoutDetaching($permissionIds);
                }
            }

            return Role::query()
                ->forCompany($company->id)
                ->with('permissions')
                ->orderBy('code')
                ->get();
        });
    }
}
