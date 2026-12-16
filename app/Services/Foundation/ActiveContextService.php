<?php

namespace App\Services\Foundation;

use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ActiveContextService
{
    public const SESSION_BRANCH_KEY = 'foundation.active_branch_id';

    public const SESSION_WAREHOUSE_KEY = 'foundation.active_warehouse_id';

    /**
     * Validate that company, branch, and optional warehouse can be used for new transactions.
     */
    public function assertUsableForTransaction(Company $company, Branch $branch, ?Warehouse $warehouse = null): void
    {
        if (! $company->is_active) {
            throw ValidationException::withMessages([
                'company_id' => 'Perusahaan nonaktif tidak dapat digunakan untuk transaksi baru.',
            ]);
        }

        if ((int) $branch->company_id !== (int) $company->id) {
            throw ValidationException::withMessages([
                'branch_id' => 'Cabang tidak milik perusahaan yang aktif.',
            ]);
        }

        if (! $branch->is_active) {
            throw ValidationException::withMessages([
                'branch_id' => 'Cabang nonaktif tidak dapat digunakan untuk transaksi baru.',
            ]);
        }

        if ($warehouse !== null) {
            if ((int) $warehouse->branch_id !== (int) $branch->id) {
                throw ValidationException::withMessages([
                    'warehouse_id' => 'Gudang tidak milik cabang yang dipilih.',
                ]);
            }

            if (! $warehouse->is_active) {
                throw ValidationException::withMessages([
                    'warehouse_id' => 'Gudang nonaktif tidak dapat digunakan untuk transaksi baru.',
                ]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function resolveContext(User $user, Request $request): array
    {
        $user->loadMissing(['company', 'branchAccesses']);

        $company = $user->company;

        if (! $company) {
            return [
                'company' => null,
                'branch' => null,
                'warehouse' => null,
                'accessible_branches' => [],
                'accessible_warehouses' => [],
            ];
        }

        $accessibleBranches = Branch::query()
            ->accessibleBy($user)
            ->with(['warehouses' => static function ($query): void {
                $query->orderBy('name');
            }])
            ->orderBy('name')
            ->get();

        foreach ($accessibleBranches as $branch) {
            foreach ($branch->warehouses as $warehouse) {
                $warehouse->setRelation('branch', $branch);
            }
        }

        $sessionBranchId = $request->hasSession()
            ? $request->session()->get(self::SESSION_BRANCH_KEY)
            : null;

        $activeBranch = null;

        if ($sessionBranchId !== null) {
            $activeBranch = $accessibleBranches->firstWhere('id', (int) $sessionBranchId);
        }

        if (! $activeBranch) {
            $defaultAccess = $user->activeBranchAccesses()->firstWhere('is_default', true);

            if ($defaultAccess) {
                $activeBranch = $accessibleBranches->firstWhere('id', (int) $defaultAccess->branch_id);
            }
        }

        if (! $activeBranch) {
            $activeBranch = $accessibleBranches->firstWhere('is_active', true)
                ?? $accessibleBranches->first();
        }

        $accessibleWarehouses = collect();
        $activeWarehouse = null;

        if ($activeBranch) {
            $accessibleWarehouses = $activeBranch->warehouses
                ->filter(static fn (Warehouse $warehouse): bool => $user->canAccessWarehouse($warehouse))
                ->values();

            $sessionWarehouseId = $request->hasSession()
                ? $request->session()->get(self::SESSION_WAREHOUSE_KEY)
                : null;

            if ($sessionWarehouseId !== null) {
                $activeWarehouse = $accessibleWarehouses->firstWhere('id', (int) $sessionWarehouseId);
            }

            if (! $activeWarehouse) {
                $branchAccess = $user->activeBranchAccesses()
                    ->firstWhere('branch_id', (int) $activeBranch->id);

                if ($branchAccess && $branchAccess->warehouse_id !== null) {
                    $activeWarehouse = $accessibleWarehouses->firstWhere('id', (int) $branchAccess->warehouse_id);
                }
            }

            if (! $activeWarehouse) {
                $activeWarehouse = $accessibleWarehouses->firstWhere('is_active', true)
                    ?? $accessibleWarehouses->first();
            }

            if ($request->hasSession()) {
                $request->session()->put(self::SESSION_BRANCH_KEY, $activeBranch->id);
                $request->session()->put(self::SESSION_WAREHOUSE_KEY, $activeWarehouse?->id);
            }
        }

        return [
            'company' => [
                'id' => $company->id,
                'code' => $company->code,
                'name' => $company->name,
                'currency_code' => $company->currency_code,
                'timezone' => $company->timezone,
                'locale' => $company->locale,
                'is_active' => $company->is_active,
            ],
            'branch' => $activeBranch ? [
                'id' => $activeBranch->id,
                'code' => $activeBranch->code,
                'name' => $activeBranch->name,
                'city' => $activeBranch->city,
                'is_active' => $activeBranch->is_active,
            ] : null,
            'warehouse' => $activeWarehouse ? [
                'id' => $activeWarehouse->id,
                'branch_id' => $activeWarehouse->branch_id,
                'code' => $activeWarehouse->code,
                'name' => $activeWarehouse->name,
                'type' => $activeWarehouse->type->value,
                'type_label' => $activeWarehouse->type->label(),
                'is_active' => $activeWarehouse->is_active,
            ] : null,
            'accessible_branches' => $accessibleBranches->map(static fn (Branch $branch): array => [
                'id' => $branch->id,
                'code' => $branch->code,
                'name' => $branch->name,
                'city' => $branch->city,
                'is_active' => $branch->is_active,
                'warehouses' => $branch->warehouses
                    ->filter(static fn (Warehouse $warehouse): bool => $user->canAccessWarehouse($warehouse))
                    ->values()
                    ->map(static fn (Warehouse $warehouse): array => [
                        'id' => $warehouse->id,
                        'code' => $warehouse->code,
                        'name' => $warehouse->name,
                        'type' => $warehouse->type->value,
                        'type_label' => $warehouse->type->label(),
                        'is_active' => $warehouse->is_active,
                    ])
                    ->all(),
            ])->all(),
            'accessible_warehouses' => $accessibleWarehouses->map(static fn (Warehouse $warehouse): array => [
                'id' => $warehouse->id,
                'code' => $warehouse->code,
                'name' => $warehouse->name,
                'type' => $warehouse->type->value,
                'type_label' => $warehouse->type->label(),
                'is_active' => $warehouse->is_active,
            ])->all(),
        ];
    }

    /**
     * @throws AuthorizationException
     */
    public function switchContext(User $user, Request $request, int $branchId, ?int $warehouseId = null): void
    {
        $branch = Branch::query()->find($branchId);

        if (! $branch || ! $user->canAccessBranch($branch)) {
            throw new AuthorizationException('Anda tidak memiliki akses ke cabang yang dipilih.');
        }

        if (! $branch->is_active) {
            throw ValidationException::withMessages([
                'branch_id' => 'Cabang nonaktif tidak dapat dipilih sebagai cabang aktif untuk transaksi.',
            ]);
        }

        $selectedWarehouseId = null;

        if ($warehouseId !== null) {
            $warehouse = Warehouse::query()->with('branch')->find($warehouseId);

            if (! $warehouse || (int) $warehouse->branch_id !== (int) $branch->id) {
                throw ValidationException::withMessages([
                    'warehouse_id' => 'Gudang tidak ditemukan pada cabang yang dipilih.',
                ]);
            }

            if (! $user->canAccessWarehouse($warehouse)) {
                throw new AuthorizationException('Anda tidak memiliki akses ke gudang yang dipilih.');
            }

            if (! $warehouse->is_active) {
                throw ValidationException::withMessages([
                    'warehouse_id' => 'Gudang nonaktif tidak dapat dipilih sebagai gudang aktif.',
                ]);
            }

            $selectedWarehouseId = $warehouse->id;
        } else {
            $firstActiveWarehouse = $branch->warehouses()
                ->active()
                ->orderBy('name')
                ->get()
                ->first(static fn (Warehouse $warehouse): bool => $user->canAccessWarehouse($warehouse));

            $selectedWarehouseId = $firstActiveWarehouse?->id;
        }

        $request->session()->put(self::SESSION_BRANCH_KEY, $branch->id);
        $request->session()->put(self::SESSION_WAREHOUSE_KEY, $selectedWarehouseId);
    }
}
