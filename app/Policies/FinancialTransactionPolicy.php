<?php

namespace App\Policies;

use App\Models\FinancialTransaction;
use App\Models\User;

class FinancialTransactionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && ($user->hasPermission('finance.view') || $user->hasPermission('finance.post') || $user->hasPermission('audit.view'));
    }

    public function view(User $user, FinancialTransaction $transaction): bool
    {
        if (! $this->viewAny($user) || (int) $transaction->company_id !== (int) $user->company_id) {
            return false;
        }

        if ($user->hasGlobalBranchAccess() || $transaction->branch_id === null) {
            return $user->hasGlobalBranchAccess() || $user->hasPermission('finance.view');
        }

        return $user->canAccessBranch($transaction->branch_id);
    }

    public function post(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && $user->hasPermission('finance.post');
    }

    public function reverse(User $user, FinancialTransaction $transaction): bool
    {
        return $this->view($user, $transaction) && $this->post($user);
    }
}
