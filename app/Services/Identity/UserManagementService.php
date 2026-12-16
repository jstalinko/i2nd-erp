<?php

namespace App\Services\Identity;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use App\Models\UserBranchAccess;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class UserManagementService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Company $company, array $data): User
    {
        return DB::transaction(function () use ($company, $data): User {
            $globalRoleId = $this->validateGlobalRole($company, $data['global_role_id'] ?? null);

            $user = User::query()->create([
                'company_id' => $company->id,
                'global_role_id' => $globalRoleId,
                'name' => trim((string) $data['name']),
                'email' => strtolower(trim((string) $data['email'])),
                'username' => isset($data['username']) && trim((string) $data['username']) !== ''
                    ? strtolower(trim((string) $data['username']))
                    : null,
                'phone' => isset($data['phone']) && trim((string) $data['phone']) !== ''
                    ? trim((string) $data['phone'])
                    : null,
                'password' => (string) $data['password'],
                'is_admin' => false,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            ]);

            $this->syncBranchAccesses($company, $user, $data['branch_accesses'] ?? []);

            return $user->load(['globalRole', 'branchAccesses.branch', 'branchAccesses.role', 'branchAccesses.warehouse']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $actor, User $target, array $data): User
    {
        return DB::transaction(function () use ($actor, $target, $data): User {
            $company = $target->company;
            if (! $company) {
                throw ValidationException::withMessages([
                    'user' => 'Pengguna tidak terhubung ke perusahaan.',
                ]);
            }

            $isActive = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $target->is_active;

            if ((int) $actor->id === (int) $target->id && ! $isActive) {
                throw ValidationException::withMessages([
                    'is_active' => 'Anda tidak dapat menonaktifkan akun Anda sendiri.',
                ]);
            }

            $globalRoleId = array_key_exists('global_role_id', $data)
                ? $this->validateGlobalRole($company, $data['global_role_id'])
                : $target->global_role_id;

            $username = array_key_exists('username', $data)
                ? (isset($data['username']) && trim((string) $data['username']) !== ''
                    ? strtolower(trim((string) $data['username']))
                    : null)
                : $target->username;

            $target->fill([
                'global_role_id' => $globalRoleId,
                'name' => trim((string) $data['name']),
                'email' => strtolower(trim((string) $data['email'])),
                'username' => $username,
                'phone' => isset($data['phone']) && trim((string) $data['phone']) !== ''
                    ? trim((string) $data['phone'])
                    : null,
                'is_active' => $isActive,
            ]);

            if (isset($data['password']) && trim((string) $data['password']) !== '') {
                $target->password = (string) $data['password'];
            }

            $target->save();

            if (array_key_exists('branch_accesses', $data)) {
                $this->syncBranchAccesses($company, $target, $data['branch_accesses'] ?? []);
            }

            if (! $target->is_active) {
                $this->terminateUserSessions($target);
            }

            return $target->refresh()->load(['globalRole', 'branchAccesses.branch', 'branchAccesses.role', 'branchAccesses.warehouse']);
        });
    }

    private function validateGlobalRole(Company $company, mixed $globalRoleId): ?int
    {
        if ($globalRoleId === null || $globalRoleId === '') {
            return null;
        }

        $role = Role::query()
            ->where('company_id', $company->id)
            ->find((int) $globalRoleId);

        if (! $role) {
            throw ValidationException::withMessages([
                'global_role_id' => 'Role global tidak ditemukan pada perusahaan ini.',
            ]);
        }

        if (! $role->is_global) {
            throw ValidationException::withMessages([
                'global_role_id' => 'Role yang dipilih tidak dikonfigurasi memiliki global scope.',
            ]);
        }

        return (int) $role->id;
    }

    /**
     * @param  array<int, array<string, mixed>>  $branchAccesses
     */
    private function syncBranchAccesses(Company $company, User $user, array $branchAccesses): void
    {
        $seenBranches = [];
        $normalized = [];
        $hasDefault = false;

        foreach ($branchAccesses as $index => $row) {
            $branchId = (int) ($row['branch_id'] ?? 0);
            $roleId = (int) ($row['role_id'] ?? 0);
            $warehouseId = isset($row['warehouse_id']) && $row['warehouse_id'] !== '' && $row['warehouse_id'] !== null
                ? (int) $row['warehouse_id']
                : null;
            $isActive = array_key_exists('is_active', $row) ? (bool) $row['is_active'] : true;
            $isDefault = (bool) ($row['is_default'] ?? false);

            if (in_array($branchId, $seenBranches, true)) {
                throw ValidationException::withMessages([
                    "branch_accesses.{$index}.branch_id" => 'Cabang tidak boleh diduplikasi pada assignment pengguna yang sama.',
                ]);
            }
            $seenBranches[] = $branchId;

            $branch = Branch::query()
                ->where('company_id', $company->id)
                ->find($branchId);

            if (! $branch) {
                throw ValidationException::withMessages([
                    "branch_accesses.{$index}.branch_id" => 'Cabang tidak valid untuk perusahaan ini.',
                ]);
            }

            $role = Role::query()
                ->where('company_id', $company->id)
                ->find($roleId);

            if (! $role) {
                throw ValidationException::withMessages([
                    "branch_accesses.{$index}.role_id" => 'Role tidak valid untuk perusahaan ini.',
                ]);
            }

            if ($warehouseId !== null) {
                $warehouseBelongsToBranch = Warehouse::query()
                    ->where('id', $warehouseId)
                    ->where('branch_id', $branch->id)
                    ->exists();

                if (! $warehouseBelongsToBranch) {
                    throw ValidationException::withMessages([
                        "branch_accesses.{$index}.warehouse_id" => 'Gudang yang dipilih harus milik cabang terkait.',
                    ]);
                }
            }

            if ($isDefault && $isActive) {
                if ($hasDefault) {
                    $isDefault = false;
                } else {
                    $hasDefault = true;
                }
            } else {
                $isDefault = false;
            }

            $normalized[] = [
                'branch_id' => $branch->id,
                'role_id' => $role->id,
                'warehouse_id' => $warehouseId,
                'is_default' => $isDefault,
                'is_active' => $isActive,
            ];
        }

        if (! $hasDefault && count($normalized) > 0) {
            foreach ($normalized as $idx => $item) {
                if ($item['is_active']) {
                    $normalized[$idx]['is_default'] = true;
                    break;
                }
            }
        }

        $user->branchAccesses()->delete();

        foreach ($normalized as $item) {
            UserBranchAccess::query()->create([
                'user_id' => $user->id,
                ...$item,
            ]);
        }
    }

    private function terminateUserSessions(User $user): void
    {
        if (config('session.driver') === 'database' && Schema::hasTable((string) config('session.table', 'sessions'))) {
            DB::table((string) config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->delete();
        }
    }
}
