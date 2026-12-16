<?php

namespace App\Policies;

use App\Models\ServiceTicket;
use App\Models\User;

class ServiceTicketPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && ($user->hasPermission('service.manage') || $user->hasPermission('audit.view'));
    }

    public function view(User $user, ServiceTicket $ticket): bool
    {
        if (! $this->viewAny($user) || (int) $ticket->company_id !== (int) $user->company_id) {
            return false;
        }

        if ($user->hasGlobalBranchAccess()) {
            return true;
        }

        if (! $user->canAccessBranch($ticket->branch_id)) {
            return false;
        }

        if (ServiceTicket::userHasBroadBranchServiceAccess($user, (int) $ticket->branch_id)) {
            return true;
        }

        // Pure Technician: only tickets assigned to them or created by them in their branch
        return (int) $ticket->assigned_technician_id === (int) $user->id
            || (int) $ticket->created_by === (int) $user->id;
    }

    public function create(User $user): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && $user->hasPermission('service.manage');
    }

    public function manage(User $user, ServiceTicket $ticket): bool
    {
        return $this->view($user, $ticket)
            && $user->hasPermission('service.manage', $ticket->branch_id);
    }
}
