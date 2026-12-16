<?php

namespace App\Policies;

use App\Models\UsedPhonePurchase;
use App\Models\User;

class UsedPhonePurchasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && ($user->hasPermission('purchases.view') || $user->hasPermission('purchases.create') || $user->hasPermission('audit.view'));
    }

    public function view(User $user, UsedPhonePurchase $purchase): bool
    {
        return $this->viewAny($user)
            && (int) $purchase->company_id === (int) $user->company_id
            && $user->canAccessBranch($purchase->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && $user->hasPermission('purchases.create');
    }

    public function approve(User $user, UsedPhonePurchase $purchase): bool
    {
        return $this->view($user, $purchase)
            && ($user->hasPermission('purchases.approve', $purchase->branch_id)
                || $user->hasPermission('inventory.approve', $purchase->branch_id)
                || $user->hasPermission('sales.return', $purchase->branch_id));
    }

    public function post(User $user, UsedPhonePurchase $purchase): bool
    {
        return $this->view($user, $purchase)
            && ($user->hasPermission('purchases.create', $purchase->branch_id)
                || $user->hasPermission('purchases.approve', $purchase->branch_id));
    }
}
