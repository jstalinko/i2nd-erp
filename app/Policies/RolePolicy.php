<?php

namespace App\Policies;

use App\Models\Role;
use App\Models\User;

class RolePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && $user->hasPermission('roles.manage');
    }

    public function view(User $user, Role $role): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && (int) $user->company_id === (int) $role->company_id
            && $user->hasPermission('roles.manage');
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Role $role): bool
    {
        return $this->view($user, $role);
    }

    public function delete(User $user, Role $role): bool
    {
        return $this->view($user, $role);
    }
}
