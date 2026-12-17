<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'company_id',
        'global_role_id',
        'name',
        'email',
        'username',
        'phone',
        'password',
        'is_admin',
        'is_active',
        'last_login_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function globalRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'global_role_id');
    }

    public function branchAccesses(): HasMany
    {
        return $this->hasMany(UserBranchAccess::class);
    }

    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class, 'user_branch_access')
            ->withPivot(['role_id', 'warehouse_id', 'is_default', 'is_active'])
            ->withTimestamps();
    }

    public function hasGlobalBranchAccess(): bool
    {
        if (! $this->is_active || $this->company_id === null) {
            return false;
        }

        if ($this->is_admin) {
            return true;
        }

        $globalRole = $this->relationLoaded('globalRole')
            ? $this->globalRole
            : $this->globalRole()->first();

        if ($globalRole !== null && (int) $globalRole->company_id === (int) $this->company_id && $globalRole->is_global) {
            return true;
        }

        return $this->activeBranchAccesses()
            ->contains(function (UserBranchAccess $access): bool {
                $role = $access->relationLoaded('role') ? $access->role : $access->role()->first();

                return $role !== null
                    && (int) $role->company_id === (int) $this->company_id
                    && $role->is_global;
            });
    }

    public function isCompanyAdmin(): bool
    {
        if (! $this->is_active || $this->company_id === null) {
            return false;
        }

        if ($this->is_admin) {
            return true;
        }

        return $this->hasPermission('users.manage')
            && $this->hasPermission('roles.manage');
    }

    /**
     * @return Collection<int, UserBranchAccess>
     */
    public function activeBranchAccesses(): Collection
    {
        if ($this->relationLoaded('branchAccesses')) {
            return $this->branchAccesses->filter(
                static fn (UserBranchAccess $access): bool => $access->is_active
            )->values();
        }

        return $this->branchAccesses()->active()->with('role.permissions')->get();
    }

    /**
     * @return list<int>
     */
    public function accessibleBranchIds(): array
    {
        if (! $this->is_active || $this->company_id === null) {
            return [];
        }

        if ($this->hasGlobalBranchAccess()) {
            return Branch::query()
                ->where('company_id', $this->company_id)
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->all();
        }

        return $this->activeBranchAccesses()
            ->pluck('branch_id')
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    public function canAccessBranch(Branch|int $branch): bool
    {
        if (! $this->is_active || $this->company_id === null) {
            return false;
        }

        if ($branch instanceof Branch) {
            $companyId = $branch->company_id ?? Branch::query()->whereKey($branch->id)->value('company_id');
            if ((int) $companyId !== (int) $this->company_id) {
                return false;
            }

            if ($this->hasGlobalBranchAccess()) {
                return true;
            }

            return in_array((int) $branch->id, $this->accessibleBranchIds(), true);
        }

        return Branch::query()
            ->accessibleBy($this)
            ->where('branches.id', $branch)
            ->exists();
    }

    public function canAccessWarehouse(Warehouse $warehouse): bool
    {
        if (! $this->is_active || $this->company_id === null) {
            return false;
        }

        $branch = $warehouse->relationLoaded('branch') ? $warehouse->branch : null;

        if ($branch === null || $branch->company_id === null) {
            $branch = $warehouse->branch()->first();
        }

        if (! $branch || (int) $branch->company_id !== (int) $this->company_id) {
            return false;
        }

        if ($this->hasGlobalBranchAccess()) {
            return true;
        }

        $access = $this->activeBranchAccesses()
            ->first(static fn (UserBranchAccess $item): bool => (int) $item->branch_id === (int) $warehouse->branch_id);

        if (! $access) {
            return false;
        }

        return $access->warehouse_id === null || (int) $access->warehouse_id === (int) $warehouse->id;
    }

    /**
     * Return all effective permission codes for this user, optionally scoped to a specific branch.
     *
     * @return list<string>
     */
    public function permissionCodes(Branch|int|null $branch = null): array
    {
        if (! $this->is_active || $this->company_id === null) {
            return [];
        }

        if ($this->is_admin && $this->global_role_id === null) {
            return ['*'];
        }

        $branchId = $branch instanceof Branch ? (int) $branch->id : ($branch !== null ? (int) $branch : null);

        if ($branch !== null && ! $this->canAccessBranch($branch)) {
            return [];
        }

        $codes = [];

        $this->loadMissing(['globalRole.permissions', 'branchAccesses.role.permissions']);

        if ($this->globalRole !== null && (int) $this->globalRole->company_id === (int) $this->company_id) {
            foreach ($this->globalRole->permissions as $permission) {
                $codes[] = $permission->code;
            }
        }

        foreach ($this->activeBranchAccesses() as $access) {
            if ($branchId !== null && (int) $access->branch_id !== $branchId) {
                $role = $access->role;
                if ($role === null || ! $role->is_global) {
                    continue;
                }
            }

            $role = $access->role;
            if ($role === null || (int) $role->company_id !== (int) $this->company_id) {
                continue;
            }

            foreach ($role->permissions as $permission) {
                $codes[] = $permission->code;
            }
        }

        return array_values(array_unique($codes));
    }

    public function hasPermission(string $permissionCode, Branch|int|null $branch = null): bool
    {
        if (! $this->is_active || $this->company_id === null) {
            return false;
        }

        if ($branch !== null && ! $this->canAccessBranch($branch)) {
            return false;
        }

        $codes = $this->permissionCodes($branch);

        return in_array('*', $codes, true) || in_array($permissionCode, $codes, true);
    }

    /**
     * Resolve the user's primary role/position label for display on the portal and layout.
     *
     * @return array{role_code: ?string, role_name: string, scope_label: string}
     */
    public function activePosition(?int $branchId = null): array
    {
        $this->loadMissing(['globalRole', 'branchAccesses.role']);

        if ($this->globalRole !== null && (int) $this->globalRole->company_id === (int) $this->company_id) {
            return [
                'role_code' => $this->globalRole->code,
                'role_name' => $this->globalRole->name,
                'scope_label' => $this->globalRole->is_global ? 'Global (Semua Cabang)' : 'Scope Cabang',
            ];
        }

        if ($this->is_admin) {
            return [
                'role_code' => 'ADMIN',
                'role_name' => 'Admin Perusahaan',
                'scope_label' => 'Global (Semua Cabang)',
            ];
        }

        $activeAccesses = $this->activeBranchAccesses();

        $access = ($branchId !== null
            ? $activeAccesses->firstWhere('branch_id', $branchId)
            : null)
            ?? $activeAccesses->firstWhere('is_default', true)
            ?? $activeAccesses->first();

        if ($access !== null && $access->role !== null) {
            return [
                'role_code' => $access->role->code,
                'role_name' => $access->role->name,
                'scope_label' => $access->role->is_global ? 'Global (Semua Cabang)' : 'Scope Cabang',
            ];
        }

        return [
            'role_code' => null,
            'role_name' => 'Staff',
            'scope_label' => 'Scope Cabang',
        ];
    }
}
