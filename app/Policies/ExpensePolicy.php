<?php

namespace App\Policies;

use App\Models\Expense;
use App\Models\User;

class ExpensePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && ($user->hasPermission('finance.view') || $user->hasPermission('finance.post') || $user->hasPermission('audit.view'));
    }

    public function view(User $user, Expense $expense): bool
    {
        return $this->viewAny($user)
            && (int) $expense->company_id === (int) $user->company_id
            && $user->canAccessBranch($expense->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && ($user->hasPermission('finance.post') || $user->hasPermission('finance.view'));
    }

    public function approve(User $user, Expense $expense): bool
    {
        return $this->view($user, $expense)
            && $user->hasPermission('finance.post', $expense->branch_id);
    }

    public function post(User $user, Expense $expense): bool
    {
        return $this->approve($user, $expense);
    }
}
