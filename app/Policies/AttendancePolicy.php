<?php

namespace App\Policies;

use App\Models\Attendance;
use App\Models\User;

class AttendancePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->company_id !== null;
    }

    public function viewAll(User $user): bool
    {
        if (! $user->is_active || $user->company_id === null) {
            return false;
        }

        return $user->isCompanyAdmin()
            || $user->hasPermission('attendance.view_all')
            || $user->hasPermission('users.manage')
            || $user->hasPermission('audit.view');
    }

    public function view(User $user, Attendance $attendance): bool
    {
        if (! $user->is_active || (int) $user->company_id !== (int) $attendance->company_id) {
            return false;
        }

        if ((int) $attendance->user_id === (int) $user->id) {
            return true;
        }

        if (! $this->viewAll($user)) {
            return false;
        }

        return $user->canAccessBranch($attendance->branch_id);
    }

    public function record(User $user): bool
    {
        return $user->is_active && $user->company_id !== null;
    }

    public function export(User $user): bool
    {
        if (! $this->viewAll($user)) {
            return false;
        }

        return $user->isCompanyAdmin()
            || $user->hasPermission('reports.export')
            || $user->hasPermission('attendance.view_all');
    }
}
