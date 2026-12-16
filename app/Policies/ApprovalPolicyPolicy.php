<?php

namespace App\Policies;

use App\Models\ApprovalPolicy;
use App\Models\User;

class ApprovalPolicyPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->company_id !== null;
    }

    public function manage(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && ($user->is_admin || $user->hasPermission('roles.manage') || $user->hasPermission('company.manage'));
    }

    public function update(User $user, ApprovalPolicy $policy): bool
    {
        return $this->manage($user) && (int) $policy->company_id === (int) $user->company_id;
    }
}
