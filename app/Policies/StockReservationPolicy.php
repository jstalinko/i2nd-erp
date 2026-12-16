<?php

namespace App\Policies;

use App\Models\StockReservation;
use App\Models\User;

class StockReservationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && ($user->hasPermission('inventory.view') || $user->hasPermission('inventory.adjust'));
    }

    public function view(User $user, StockReservation $reservation): bool
    {
        if (! $this->viewAny($user) || (int) $reservation->company_id !== (int) $user->company_id) {
            return false;
        }

        $warehouse = $reservation->relationLoaded('warehouse')
            ? $reservation->warehouse
            : $reservation->warehouse()->with('branch')->first();

        return $warehouse !== null && $user->canAccessWarehouse($warehouse);
    }

    public function create(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && ($user->hasPermission('inventory.adjust') || $user->hasPermission('sales.create'));
    }

    public function release(User $user, StockReservation $reservation): bool
    {
        return $this->view($user, $reservation)
            && ($user->hasPermission('inventory.adjust', $reservation->branch_id) || $user->hasPermission('sales.create', $reservation->branch_id));
    }
}
