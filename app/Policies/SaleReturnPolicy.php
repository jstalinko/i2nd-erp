<?php

namespace App\Policies;

use App\Models\SaleReturn;
use App\Models\User;

class SaleReturnPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && ($user->hasPermission('sales.view') || $user->hasPermission('sales.return'));
    }

    public function view(User $user, SaleReturn $saleReturn): bool
    {
        return $this->viewAny($user)
            && (int) $saleReturn->company_id === (int) $user->company_id
            && $user->canAccessBranch($saleReturn->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && ($user->hasPermission('sales.create') || $user->hasPermission('sales.return'));
    }

    public function approve(User $user, SaleReturn $saleReturn): bool
    {
        return $this->view($user, $saleReturn)
            && $user->hasPermission('sales.return', $saleReturn->branch_id);
    }

    public function post(User $user, SaleReturn $saleReturn): bool
    {
        return $this->approve($user, $saleReturn);
    }
}
