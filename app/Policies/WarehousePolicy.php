<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Warehouse;

class WarehousePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->company_id !== null;
    }

    public function view(User $user, Warehouse $warehouse): bool
    {
        return $user->is_active && $user->canAccessWarehouse($warehouse);
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->hasPermission('warehouses.manage');
    }

    public function update(User $user, Warehouse $warehouse): bool
    {
        if (! $user->is_active) {
            return false;
        }

        $branch = $warehouse->relationLoaded('branch') ? $warehouse->branch : $warehouse->branch()->first();

        return $branch !== null
            && (int) $branch->company_id === (int) $user->company_id
            && $user->hasPermission('warehouses.manage', $branch);
    }

    public function toggleStatus(User $user, Warehouse $warehouse): bool
    {
        return $this->update($user, $warehouse);
    }

    public function export(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && $user->hasPermission('reports.export');
    }
}
