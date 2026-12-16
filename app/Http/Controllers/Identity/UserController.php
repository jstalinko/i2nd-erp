<?php

namespace App\Http\Controllers\Identity;

use App\Http\Controllers\Controller;
use App\Http\Requests\Identity\StoreUserRequest;
use App\Http\Requests\Identity\UpdateUserRequest;
use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use App\Services\Identity\UserManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function __construct(
        private readonly UserManagementService $userService,
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        Gate::authorize('viewAny', User::class);

        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', 'all');

        $users = User::query()
            ->where('company_id', $request->user()->company_id)
            ->with([
                'globalRole:id,code,name,is_global',
                'branchAccesses.branch:id,code,name',
                'branchAccesses.role:id,code,name',
                'branchAccesses.warehouse:id,code,name',
            ])
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($nested) use ($search): void {
                    $nested->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('username', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->when($status === 'active', static fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', static fn ($q) => $q->where('is_active', false))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        $transformed = $users->through(static fn (User $user): array => [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'username' => $user->username,
            'phone' => $user->phone,
            'is_active' => $user->is_active,
            'last_login_at' => $user->last_login_at?->toIso8601String(),
            'global_role' => $user->globalRole ? [
                'id' => $user->globalRole->id,
                'code' => $user->globalRole->code,
                'name' => $user->globalRole->name,
            ] : null,
            'branch_accesses' => $user->branchAccesses->map(static fn ($access): array => [
                'id' => $access->id,
                'branch_code' => $access->branch?->code,
                'branch_name' => $access->branch?->name,
                'role_code' => $access->role?->code,
                'role_name' => $access->role?->name,
                'warehouse_code' => $access->warehouse?->code,
                'is_default' => $access->is_default,
                'is_active' => $access->is_active,
            ])->all(),
        ]);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json($transformed);
        }

        return Inertia::render('Identity/Users/Index', [
            'users' => $transformed,
            'filters' => [
                'search' => $search,
                'status' => $status,
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', User::class);

        return Inertia::render('Identity/Users/Form', [
            'targetUser' => null,
            ...$this->formOptions((int) $request->user()->company_id),
        ]);
    }

    public function store(StoreUserRequest $request): RedirectResponse|JsonResponse
    {
        $company = $request->user()->company;
        abort_if($company === null, 403);

        $user = $this->userService->create($company, $request->validated());

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $user], 201);
        }

        return redirect()
            ->route('users.index')
            ->with('success', "Pengguna {$user->name} berhasil ditambahkan.");
    }

    public function edit(Request $request, User $user): Response
    {
        Gate::authorize('update', $user);

        $user->load(['branchAccesses']);

        return Inertia::render('Identity/Users/Form', [
            'targetUser' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'username' => $user->username,
                'phone' => $user->phone,
                'is_active' => $user->is_active,
                'global_role_id' => $user->global_role_id,
                'branch_accesses' => $user->branchAccesses->map(static fn ($access): array => [
                    'branch_id' => $access->branch_id,
                    'role_id' => $access->role_id,
                    'warehouse_id' => $access->warehouse_id,
                    'is_default' => $access->is_default,
                    'is_active' => $access->is_active,
                ])->all(),
            ],
            ...$this->formOptions((int) $request->user()->company_id),
        ]);
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse|JsonResponse
    {
        $updated = $this->userService->update($request->user(), $user, $request->validated());

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $updated]);
        }

        return redirect()
            ->route('users.index')
            ->with('success', "Pengguna {$updated->name} berhasil diperbarui.");
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(int $companyId): array
    {
        $roles = Role::query()
            ->forCompany($companyId)
            ->orderByDesc('is_global')
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'is_global']);

        $branches = Branch::query()
            ->forCompany($companyId)
            ->with(['warehouses' => static fn ($q) => $q->orderBy('code')])
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'is_active'])
            ->map(static fn (Branch $branch): array => [
                'id' => $branch->id,
                'code' => $branch->code,
                'name' => $branch->name,
                'is_active' => $branch->is_active,
                'warehouses' => $branch->warehouses->map(static fn ($wh): array => [
                    'id' => $wh->id,
                    'code' => $wh->code,
                    'name' => $wh->name,
                    'type' => $wh->type->value,
                    'is_active' => $wh->is_active,
                ])->all(),
            ]);

        return [
            'roles' => $roles,
            'globalRoles' => $roles->where('is_global', true)->values(),
            'branches' => $branches,
        ];
    }
}
