<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && $user->hasPermission('users.manage');
    }

    public function view(User $user, User $target): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && (int) $user->company_id === (int) $target->company_id
            && $user->hasPermission('users.manage');
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, User $target): bool
    {
        return $this->view($user, $target);
    }
}
