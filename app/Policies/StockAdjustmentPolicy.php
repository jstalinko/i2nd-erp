<?php

namespace App\Policies;

use App\Models\StockAdjustment;
use App\Models\User;

class StockAdjustmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && ($user->hasPermission('inventory.view') || $user->hasPermission('inventory.adjust'));
    }

    public function view(User $user, StockAdjustment $adjustment): bool
    {
        if (! $this->viewAny($user) || (int) $adjustment->company_id !== (int) $user->company_id) {
            return false;
        }

        $warehouse = $adjustment->relationLoaded('warehouse')
            ? $adjustment->warehouse
            : $adjustment->warehouse()->with('branch')->first();

        return $warehouse !== null && $user->canAccessWarehouse($warehouse);
    }

    public function create(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && $user->hasPermission('inventory.adjust');
    }

    public function submit(User $user, StockAdjustment $adjustment): bool
    {
        return $this->view($user, $adjustment)
            && $user->hasPermission('inventory.adjust', $adjustment->branch_id);
    }

    public function approve(User $user, StockAdjustment $adjustment): bool
    {
        return $this->view($user, $adjustment)
            && $user->hasPermission('inventory.approve', $adjustment->branch_id);
    }

    public function post(User $user, StockAdjustment $adjustment): bool
    {
        return $this->view($user, $adjustment)
            && ($user->hasPermission('inventory.approve', $adjustment->branch_id) || $user->hasPermission('inventory.adjust', $adjustment->branch_id));
    }
}
