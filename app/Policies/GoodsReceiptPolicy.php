<?php

namespace App\Policies;

use App\Models\GoodsReceipt;
use App\Models\User;

class GoodsReceiptPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && ($user->hasPermission('purchases.view') || $user->hasPermission('purchases.create'));
    }

    public function view(User $user, GoodsReceipt $receipt): bool
    {
        return $this->viewAny($user)
            && (int) $receipt->company_id === (int) $user->company_id
            && $user->canAccessBranch($receipt->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && ($user->hasPermission('purchases.create') || $user->hasPermission('inventory.adjust'));
    }
}
