<?php

namespace App\Policies;

use App\Models\Company;
use App\Models\User;

class CompanyPolicy
{
    public function view(User $user, Company $company): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && (int) $user->company_id === (int) $company->id;
    }

    public function update(User $user, Company $company): bool
    {
        return $user->is_active
            && $user->company_id !== null
            && (int) $user->company_id === (int) $company->id
            && $user->hasPermission('company.manage');
    }
}
