<?php

namespace App\Services\Identity;

use App\Models\Company;
use App\Models\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RoleService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Company $company, array $data): Role
    {
        return DB::transaction(function () use ($company, $data): Role {
            $role = Role::query()->create([
                'company_id' => $company->id,
                'code' => strtoupper(trim((string) $data['code'])),
                'name' => trim((string) $data['name']),
                'description' => isset($data['description']) && trim((string) $data['description']) !== ''
                    ? trim((string) $data['description'])
                    : null,
                'is_global' => (bool) ($data['is_global'] ?? false),
                'is_system' => false,
            ]);

            $permissionIds = array_map('intval', $data['permission_ids'] ?? []);
            $role->permissions()->sync($permissionIds);

            return $role->load('permissions');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Role $role, array $data): Role
    {
        return DB::transaction(function () use ($role, $data): Role {
            $newCode = strtoupper(trim((string) $data['code']));

            if ($role->is_system && $newCode !== $role->code) {
                throw ValidationException::withMessages([
                    'code' => 'Kode role bawaan tidak dapat diubah.',
                ]);
            }

            $role->fill([
                'code' => $newCode,
                'name' => trim((string) $data['name']),
                'description' => isset($data['description']) && trim((string) $data['description']) !== ''
                    ? trim((string) $data['description'])
                    : null,
                'is_global' => array_key_exists('is_global', $data)
                    ? (bool) $data['is_global']
                    : $role->is_global,
            ]);

            $role->save();

            if (array_key_exists('permission_ids', $data)) {
                $permissionIds = array_map('intval', $data['permission_ids'] ?? []);
                $role->permissions()->sync($permissionIds);
            }

            return $role->refresh()->load('permissions');
        });
    }

    public function delete(Role $role): void
    {
        if ($role->is_system) {
            throw ValidationException::withMessages([
                'role' => 'Role bawaan sistem tidak dapat dihapus.',
            ]);
        }

        if ($role->globalUsers()->exists() || $role->branchAccesses()->exists()) {
            throw ValidationException::withMessages([
                'role' => 'Role masih digunakan oleh pengguna dan tidak dapat dihapus.',
            ]);
        }

        DB::transaction(function () use ($role): void {
            $role->permissions()->detach();
            $role->delete();
        });
    }
}
