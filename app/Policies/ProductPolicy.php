<?php

namespace App\Policies;

use App\Models\Product;
use App\Models\User;

class ProductPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && ($user->hasPermission('catalog.view') || $user->hasPermission('catalog.manage'));
    }

    public function view(User $user, Product $product): bool
    {
        return $this->viewAny($user) && (int) $product->company_id === (int) $user->company_id;
    }

    public function create(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && $user->hasPermission('catalog.manage');
    }

    public function update(User $user, Product $product): bool
    {
        return $this->create($user) && (int) $product->company_id === (int) $user->company_id;
    }

    public function delete(User $user, Product $product): bool
    {
        return $this->update($user, $product);
    }
}
