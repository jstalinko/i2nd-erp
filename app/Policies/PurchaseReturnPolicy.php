<?php

namespace App\Policies;

use App\Models\PurchaseReturn;
use App\Models\User;

class PurchaseReturnPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && ($user->hasPermission('purchases.view') || $user->hasPermission('purchases.create'));
    }

    public function view(User $user, PurchaseReturn $return): bool
    {
        return $this->viewAny($user)
            && (int) $return->company_id === (int) $user->company_id
            && $user->canAccessBranch($return->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && $user->hasPermission('purchases.create');
    }
}
