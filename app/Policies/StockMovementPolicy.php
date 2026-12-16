<?php

namespace App\Policies;

use App\Models\StockMovement;
use App\Models\User;

class StockMovementPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && ($user->hasPermission('inventory.view') || $user->hasPermission('inventory.adjust'));
    }

    public function view(User $user, StockMovement $movement): bool
    {
        return $this->viewAny($user)
            && (int) $movement->company_id === (int) $user->company_id
            && $user->canAccessBranch($movement->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && $user->hasPermission('inventory.adjust');
    }

    public function reverse(User $user, StockMovement $movement): bool
    {
        return $user->is_active
            && (int) $movement->company_id === (int) $user->company_id
            && $user->hasPermission('inventory.approve', $movement->branch_id);
    }
}
