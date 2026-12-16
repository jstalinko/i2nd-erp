<?php

namespace App\Policies;

use App\Models\Supplier;
use App\Models\User;

class SupplierPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && ($user->hasPermission('purchases.view') || $user->hasPermission('purchases.create'));
    }

    public function view(User $user, Supplier $supplier): bool
    {
        return $this->viewAny($user) && (int) $supplier->company_id === (int) $user->company_id;
    }

    public function create(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && $user->hasPermission('purchases.create');
    }

    public function update(User $user, Supplier $supplier): bool
    {
        return $this->create($user) && (int) $supplier->company_id === (int) $user->company_id;
    }

    public function delete(User $user, Supplier $supplier): bool
    {
        return $this->update($user, $supplier);
    }
}
