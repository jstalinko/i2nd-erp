<?php

namespace App\Policies;

use App\Models\ProductSerial;
use App\Models\User;

class ProductSerialPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && ($user->hasPermission('inventory.view') || $user->hasPermission('inventory.adjust'));
    }

    public function view(User $user, ProductSerial $serial): bool
    {
        if (! $this->viewAny($user) || (int) $serial->company_id !== (int) $user->company_id) {
            return false;
        }

        if ($user->hasGlobalBranchAccess()) {
            return true;
        }

        if ($serial->warehouse_id !== null) {
            $warehouse = $serial->relationLoaded('warehouse') ? $serial->warehouse : $serial->warehouse()->with('branch')->first();
            if ($warehouse && $user->canAccessWarehouse($warehouse)) {
                return true;
            }
        }

        $accessibleBranchIds = $user->accessibleBranchIds();

        return $serial->movementItems()
            ->whereHas('movement', static fn ($q) => $q->whereIn('branch_id', $accessibleBranchIds))
            ->exists();
    }
}
