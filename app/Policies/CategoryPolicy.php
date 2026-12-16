<?php

namespace App\Policies;

use App\Models\Category;
use App\Models\User;

class CategoryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && ($user->hasPermission('catalog.view') || $user->hasPermission('catalog.manage'));
    }

    public function view(User $user, Category $category): bool
    {
        return $this->viewAny($user) && (int) $category->company_id === (int) $user->company_id;
    }

    public function create(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && $user->hasPermission('catalog.manage');
    }

    public function update(User $user, Category $category): bool
    {
        return $this->create($user) && (int) $category->company_id === (int) $user->company_id;
    }

    public function delete(User $user, Category $category): bool
    {
        return $this->update($user, $category);
    }
}
