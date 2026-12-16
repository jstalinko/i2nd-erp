<?php

namespace App\Http\Middleware;

use App\Services\Foundation\ActiveContextService;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    public function __construct(
        private readonly ActiveContextService $activeContextService,
    ) {}

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $resolvedContext = $user ? $this->activeContextService->resolveContext($user, $request) : null;
        $activeBranchId = $resolvedContext['branch']['id'] ?? null;
        $position = $user ? $user->activePosition($activeBranchId !== null ? (int) $activeBranchId : null) : null;

        return [
            ...parent::share($request),
            'app' => [
                'name' => config('app.name', 'i2ndstore ERP'),
            ],
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'company_id' => $user->company_id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'username' => $user->username,
                    'phone' => $user->phone,
                    'is_admin' => $user->isCompanyAdmin(),
                    'has_global_scope' => $user->hasGlobalBranchAccess(),
                    'is_active' => $user->is_active,
                    'role_code' => $position['role_code'],
                    'role_name' => $position['role_name'],
                    'scope_label' => $position['scope_label'],
                    'last_login_at' => $user->last_login_at?->toIso8601String(),
                ] : null,
                'permissions' => $user
                    ? fn (): array => $user->permissionCodes($activeBranchId)
                    : [],
            ],
            'activeContext' => $resolvedContext,
            'flash' => [
                'success' => fn (): mixed => $request->hasSession() ? $request->session()->get('success') : null,
                'error' => fn (): mixed => $request->hasSession() ? $request->session()->get('error') : null,
            ],
        ];
    }
}
