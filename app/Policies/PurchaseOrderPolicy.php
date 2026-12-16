<?php

namespace App\Policies;

use App\Models\PurchaseOrder;
use App\Models\User;

class PurchaseOrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && ($user->hasPermission('purchases.view') || $user->hasPermission('purchases.create'));
    }

    public function view(User $user, PurchaseOrder $order): bool
    {
        return $this->viewAny($user)
            && (int) $order->company_id === (int) $user->company_id
            && $user->canAccessBranch($order->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && $user->hasPermission('purchases.create');
    }

    public function submit(User $user, PurchaseOrder $order): bool
    {
        return $this->view($user, $order)
            && $user->hasPermission('purchases.create', $order->branch_id);
    }

    public function approve(User $user, PurchaseOrder $order): bool
    {
        return $this->view($user, $order)
            && $user->hasPermission('purchases.approve', $order->branch_id);
    }

    public function cancel(User $user, PurchaseOrder $order): bool
    {
        return $this->view($user, $order)
            && ($user->hasPermission('purchases.approve', $order->branch_id) || $user->hasPermission('purchases.create', $order->branch_id));
    }
}
