<?php

namespace App\Policies;

use App\Models\StockTransfer;
use App\Models\User;

class StockTransferPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && ($user->hasPermission('inventory.view') || $user->hasPermission('transfer.create') || $user->hasPermission('transfer.approve'));
    }

    public function view(User $user, StockTransfer $transfer): bool
    {
        if (! $this->viewAny($user) || (int) $transfer->company_id !== (int) $user->company_id) {
            return false;
        }

        if ($user->hasGlobalBranchAccess()) {
            return true;
        }

        $transfer->loadMissing(['sourceWarehouse', 'destinationWarehouse']);

        return $user->canAccessBranch($transfer->sourceWarehouse->branch_id)
            || $user->canAccessBranch($transfer->destinationWarehouse->branch_id);
    }

    public function create(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && $user->hasPermission('transfer.create');
    }

    public function approve(User $user, StockTransfer $transfer): bool
    {
        if (! $this->view($user, $transfer)) {
            return false;
        }

        $transfer->loadMissing(['sourceWarehouse', 'destinationWarehouse']);

        return $user->hasPermission('transfer.approve', $transfer->sourceWarehouse->branch_id)
            || $user->hasPermission('transfer.approve', $transfer->destinationWarehouse->branch_id);
    }

    public function ship(User $user, StockTransfer $transfer): bool
    {
        if (! $this->view($user, $transfer)) {
            return false;
        }

        $transfer->loadMissing(['sourceWarehouse.branch']);

        return $user->canAccessWarehouse($transfer->sourceWarehouse)
            && ($user->hasPermission('transfer.create', $transfer->sourceWarehouse->branch_id)
                || $user->hasPermission('transfer.approve', $transfer->sourceWarehouse->branch_id));
    }

    public function receive(User $user, StockTransfer $transfer): bool
    {
        if (! $this->view($user, $transfer)) {
            return false;
        }

        $transfer->loadMissing(['destinationWarehouse.branch']);

        return $user->canAccessWarehouse($transfer->destinationWarehouse)
            && ($user->hasPermission('transfer.create', $transfer->destinationWarehouse->branch_id)
                || $user->hasPermission('transfer.approve', $transfer->destinationWarehouse->branch_id)
                || $user->hasPermission('inventory.adjust', $transfer->destinationWarehouse->branch_id));
    }
}
