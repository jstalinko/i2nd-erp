<?php

namespace App\Policies;

use App\Models\StockOpname;
use App\Models\User;

class StockOpnamePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && ($user->hasPermission('inventory.view') || $user->hasPermission('inventory.adjust'));
    }

    public function view(User $user, StockOpname $opname): bool
    {
        if (! $this->viewAny($user) || (int) $opname->company_id !== (int) $user->company_id) {
            return false;
        }

        $warehouse = $opname->relationLoaded('warehouse')
            ? $opname->warehouse
            : $opname->warehouse()->with('branch')->first();

        return $warehouse !== null && $user->canAccessWarehouse($warehouse);
    }

    public function create(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && $user->hasPermission('inventory.adjust');
    }

    public function update(User $user, StockOpname $opname): bool
    {
        return $this->view($user, $opname)
            && $user->hasPermission('inventory.adjust', $opname->branch_id);
    }

    public function approve(User $user, StockOpname $opname): bool
    {
        return $this->view($user, $opname)
            && $user->hasPermission('inventory.approve', $opname->branch_id);
    }
}
