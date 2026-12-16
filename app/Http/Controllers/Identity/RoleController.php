<?php

namespace App\Http\Controllers\Identity;

use App\Http\Controllers\Controller;
use App\Http\Requests\Identity\StoreRoleRequest;
use App\Http\Requests\Identity\UpdateRoleRequest;
use App\Models\Permission;
use App\Models\Role;
use App\Services\Identity\RoleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class RoleController extends Controller
{
    public function __construct(
        private readonly RoleService $roleService,
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        Gate::authorize('viewAny', Role::class);

        $roles = Role::query()
            ->forCompany((int) $request->user()->company_id)
            ->withCount(['permissions', 'branchAccesses', 'globalUsers'])
            ->orderByDesc('is_global')
            ->orderBy('code')
            ->get()
            ->map(static fn (Role $role): array => [
                'id' => $role->id,
                'code' => $role->code,
                'name' => $role->name,
                'description' => $role->description,
                'is_global' => $role->is_global,
                'is_system' => $role->is_system,
                'permissions_count' => $role->permissions_count,
                'users_count' => $role->branch_accesses_count + $role->global_users_count,
            ]);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $roles]);
        }

        return Inertia::render('Identity/Roles/Index', [
            'roles' => $roles,
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', Role::class);

        return Inertia::render('Identity/Roles/Form', [
            'role' => null,
            'permissionGroups' => $this->groupedPermissions(),
        ]);
    }

    public function store(StoreRoleRequest $request): RedirectResponse|JsonResponse
    {
        $company = $request->user()->company;
        abort_if($company === null, 403);

        $role = $this->roleService->create($company, $request->validated());

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $role], 201);
        }

        return redirect()
            ->route('roles.index')
            ->with('success', "Role {$role->name} berhasil dibuat.");
    }

    public function edit(Request $request, Role $role): Response
    {
        Gate::authorize('update', $role);
        $role->load('permissions:id');

        return Inertia::render('Identity/Roles/Form', [
            'role' => [
                'id' => $role->id,
                'code' => $role->code,
                'name' => $role->name,
                'description' => $role->description,
                'is_global' => $role->is_global,
                'is_system' => $role->is_system,
                'permission_ids' => $role->permissions->pluck('id')->map(static fn ($id): int => (int) $id)->all(),
            ],
            'permissionGroups' => $this->groupedPermissions(),
        ]);
    }

    public function update(UpdateRoleRequest $request, Role $role): RedirectResponse|JsonResponse
    {
        $updated = $this->roleService->update($role, $request->validated());

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $updated]);
        }

        return redirect()
            ->route('roles.index')
            ->with('success', "Role {$updated->name} berhasil diperbarui.");
    }

    public function destroy(Request $request, Role $role): RedirectResponse|JsonResponse
    {
        Gate::authorize('delete', $role);

        $name = $role->name;
        $this->roleService->delete($role);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['deleted' => true]);
        }

        return redirect()
            ->route('roles.index')
            ->with('success', "Role {$name} berhasil dihapus.");
    }

    /**
     * @return list<array{module: string, permissions: list<array{id: int, code: string, name: string}>}>
     */
    private function groupedPermissions(): array
    {
        return Permission::query()
            ->orderBy('module')
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'module'])
            ->groupBy('module')
            ->map(static fn ($items, $module): array => [
                'module' => (string) $module,
                'permissions' => $items->map(static fn (Permission $p): array => [
                    'id' => $p->id,
                    'code' => $p->code,
                    'name' => $p->name,
                ])->values()->all(),
            ])
            ->values()
            ->all();
    }
}
