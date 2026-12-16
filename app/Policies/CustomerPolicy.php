<?php

namespace App\Policies;

use App\Models\Customer;
use App\Models\User;

class CustomerPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && ($user->hasPermission('sales.view') || $user->hasPermission('sales.create') || $user->hasPermission('service.manage'));
    }

    public function view(User $user, Customer $customer): bool
    {
        return $this->viewAny($user) && (int) $customer->company_id === (int) $user->company_id;
    }

    public function create(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && ($user->hasPermission('sales.create') || $user->hasPermission('service.manage'));
    }

    public function update(User $user, Customer $customer): bool
    {
        return $this->create($user) && (int) $customer->company_id === (int) $user->company_id;
    }
}
