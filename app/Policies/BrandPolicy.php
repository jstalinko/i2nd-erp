<?php

namespace App\Policies;

use App\Models\Brand;
use App\Models\User;

class BrandPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && ($user->hasPermission('catalog.view') || $user->hasPermission('catalog.manage'));
    }

    public function view(User $user, Brand $brand): bool
    {
        return $this->viewAny($user) && (int) $brand->company_id === (int) $user->company_id;
    }

    public function create(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && $user->hasPermission('catalog.manage');
    }

    public function update(User $user, Brand $brand): bool
    {
        return $this->create($user) && (int) $brand->company_id === (int) $user->company_id;
    }

    public function delete(User $user, Brand $brand): bool
    {
        return $this->update($user, $brand);
    }
}
