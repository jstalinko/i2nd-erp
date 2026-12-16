<?php

namespace App\Policies;

use App\Models\AuditLog;
use App\Models\User;

class AuditLogPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && ($user->hasPermission('audit.view') || $user->is_admin);
    }

    public function view(User $user, AuditLog $log): bool
    {
        if (! $this->viewAny($user) || (int) $log->company_id !== (int) $user->company_id) {
            return false;
        }

        if ($user->hasGlobalBranchAccess() || $log->branch_id === null) {
            return true;
        }

        return $user->canAccessBranch($log->branch_id);
    }

    public function update(User $user, AuditLog $log): bool
    {
        return false;
    }

    public function delete(User $user, AuditLog $log): bool
    {
        return false;
    }
}
