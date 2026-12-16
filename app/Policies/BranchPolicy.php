<?php

namespace App\Policies;

use App\Models\Branch;
use App\Models\User;

class BranchPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->company_id !== null;
    }

    public function view(User $user, Branch $branch): bool
    {
        return $user->is_active && $user->canAccessBranch($branch);
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->hasPermission('branches.manage');
    }

    public function update(User $user, Branch $branch): bool
    {
        return $user->is_active
            && (int) $user->company_id === (int) $branch->company_id
            && $user->hasPermission('branches.manage', $branch);
    }

    public function toggleStatus(User $user, Branch $branch): bool
    {
        return $this->update($user, $branch);
    }

    public function export(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && $user->hasPermission('reports.export');
    }
}
