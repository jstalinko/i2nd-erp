<?php

namespace App\Http\Controllers\Foundation;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Warehouse;
use App\Services\Reports\ConsolidatedReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __construct(
        private readonly ConsolidatedReportService $reportService,
    ) {}

    public function home(Request $request): Response|JsonResponse|RedirectResponse
    {
        $user = $request->user();

        if (! $user) {
            return Inertia::render('Foundation/Welcome');
        }

        if (! $user->is_active) {
            Auth::logout();

            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                return response()->json([
                    'message' => 'Akun Anda berstatus nonaktif.',
                ], 403);
            }

            return redirect()
                ->route('login')
                ->withErrors(['email' => 'Akun Anda berstatus nonaktif. Hubungi administrator.']);
        }

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'data' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'username' => $user->username,
                    'email' => $user->email,
                    'is_active' => $user->is_active,
                    'position' => $user->activePosition(),
                ],
            ]);
        }

        return Inertia::render('Foundation/Portal');
    }

    public function dashboard(Request $request): Response|JsonResponse
    {
        $user = $request->user();

        $today = now('UTC')->toDateString();
        $dateFrom = (string) $request->query('date_from', now('UTC')->startOfMonth()->toDateString());
        $dateTo = (string) $request->query('date_to', $today);
        $branchId = $request->query('branch_id') ? (int) $request->query('branch_id') : null;

        if ($branchId !== null && ! $user->hasGlobalBranchAccess() && ! $user->canAccessBranch($branchId)) {
            abort(403, 'Anda tidak memiliki akses ke cabang tersebut.');
        }

        $branchQuery = Branch::query()->accessibleBy($user);
        $warehouseQuery = Warehouse::query()->accessibleBy($user);

        $kpi = $user->company_id !== null
            ? $this->reportService->ownerDashboard($user, $dateFrom, $dateTo, $branchId)
            : null;

        $payload = [
            'stats' => [
                'total_branches' => (clone $branchQuery)->count(),
                'active_branches' => (clone $branchQuery)->active()->count(),
                'total_warehouses' => (clone $warehouseQuery)->count(),
                'active_warehouses' => (clone $warehouseQuery)->active()->count(),
            ],
            'kpi' => $kpi,
            'filters' => [
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'branch_id' => $branchId,
            ],
            'branches' => (clone $branchQuery)->orderBy('code')->get(['id', 'code', 'name']),
            'recentBranches' => (clone $branchQuery)
                ->withCount('warehouses')
                ->orderBy('name')
                ->limit(6)
                ->get()
                ->map(static fn (Branch $branch): array => [
                    'id' => $branch->id,
                    'code' => $branch->code,
                    'name' => $branch->name,
                    'city' => $branch->city,
                    'province' => $branch->province,
                    'is_active' => $branch->is_active,
                    'warehouses_count' => $branch->warehouses_count,
                ]),
        ];

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json($payload);
        }

        return Inertia::render('Foundation/Dashboard', $payload);
    }
}
