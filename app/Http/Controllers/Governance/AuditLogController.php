<?php

namespace App\Http\Controllers\Governance;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AuditLogController extends Controller
{
    public function index(Request $request): Response|JsonResponse
    {
        Gate::authorize('viewAny', AuditLog::class);

        $user = $request->user();
        $module = trim((string) $request->query('module', ''));
        $action = trim((string) $request->query('action', ''));
        $userId = $request->query('user_id') ? (int) $request->query('user_id') : null;
        $branchId = $request->query('branch_id') ? (int) $request->query('branch_id') : null;
        $dateFrom = trim((string) $request->query('date_from', ''));
        $dateTo = trim((string) $request->query('date_to', ''));

        $logs = AuditLog::query()
            ->accessibleBy($user)
            ->with(['user:id,name,email', 'branch:id,code'])
            ->when($module !== '', static fn ($q) => $q->where('module', $module))
            ->when($action !== '', static fn ($q) => $q->where('action', 'like', "%{$action}%"))
            ->when($userId !== null, static fn ($q) => $q->where('user_id', $userId))
            ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
            ->when($dateFrom !== '', static fn ($q) => $q->whereDate('created_at', '>=', $dateFrom))
            ->when($dateTo !== '', static fn ($q) => $q->whereDate('created_at', '<=', $dateTo))
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        $transformed = $logs->through(static fn (AuditLog $log): array => [
            'id' => $log->id,
            'module' => $log->module,
            'action' => $log->action,
            'subject_type' => class_basename($log->subject_type),
            'subject_id' => $log->subject_id,
            'user_name' => $log->user?->name ?? 'System',
            'branch_code' => $log->branch?->code ?? 'HQ',
            'old_values' => $log->old_values,
            'new_values' => $log->new_values,
            'ip_address' => $log->ip_address,
            'created_at' => $log->created_at?->toIso8601String(),
        ]);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json($transformed);
        }

        $users = User::query()->where('company_id', $user->company_id)->orderBy('name')->get(['id', 'name']);
        $branches = Branch::query()->accessibleBy($user)->orderBy('code')->get(['id', 'code', 'name']);

        return Inertia::render('Governance/AuditLogs/Index', [
            'logs' => $transformed,
            'users' => $users,
            'branches' => $branches,
            'filters' => [
                'module' => $module,
                'action' => $action,
                'user_id' => $userId,
                'branch_id' => $branchId,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
            ],
        ]);
    }
}
