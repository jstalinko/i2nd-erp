<?php

namespace App\Policies;

use App\Models\Sale;
use App\Models\User;

class SalePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && ($user->hasPermission('sales.view') || $user->hasPermission('sales.create'));
    }

    public function view(User $user, Sale $sale): bool
    {
        return $this->viewAny($user)
            && (int) $sale->company_id === (int) $user->company_id
            && $user->canAccessBranch($sale->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && $user->hasPermission('sales.create');
    }

    public function post(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && $user->hasPermission('sales.post');
    }
}
