<?php

namespace App\Policies;

use App\Models\Unit;
use App\Models\User;

class UnitPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && ($user->hasPermission('catalog.view') || $user->hasPermission('catalog.manage'));
    }

    public function view(User $user, Unit $unit): bool
    {
        return $this->viewAny($user) && (int) $unit->company_id === (int) $user->company_id;
    }

    public function create(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && $user->hasPermission('catalog.manage');
    }

    public function update(User $user, Unit $unit): bool
    {
        return $this->create($user) && (int) $unit->company_id === (int) $user->company_id;
    }

    public function delete(User $user, Unit $unit): bool
    {
        return $this->update($user, $unit);
    }
}
