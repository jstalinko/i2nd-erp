<?php

namespace App\Policies;

use App\Models\ApprovalRequest;
use App\Models\User;

class ApprovalRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->company_id !== null;
    }

    public function view(User $user, ApprovalRequest $request): bool
    {
        if (! $this->viewAny($user) || (int) $request->company_id !== (int) $user->company_id) {
            return false;
        }

        if ($user->hasGlobalBranchAccess() || $request->branch_id === null) {
            return true;
        }

        return $user->canAccessBranch($request->branch_id);
    }
}
