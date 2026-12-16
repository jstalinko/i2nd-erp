<?php

namespace App\Http\Controllers\Governance;

use App\Http\Controllers\Controller;
use App\Models\ApprovalPolicy;
use App\Models\ApprovalRequest;
use App\Models\Branch;
use App\Models\Role;
use App\Models\User;
use App\Services\Governance\ApprovalWorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ApprovalController extends Controller
{
    public function __construct(
        private readonly ApprovalWorkflowService $workflowService,
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        Gate::authorize('viewAny', ApprovalRequest::class);

        $user = $request->user();
        $companyId = (int) $user->company_id;

        $policies = ApprovalPolicy::query()
            ->forCompany($companyId)
            ->with('branch:id,code,name')
            ->orderBy('document_type')
            ->orderBy('code')
            ->get();

        $requests = ApprovalRequest::query()
            ->accessibleBy($user)
            ->with([
                'branch:id,code',
                'policy:id,code,name',
                'requester:id,name',
                'steps.approverRole:id,code,name',
                'steps.approverUser:id,name',
                'steps.actor:id,name',
                'histories.user:id,name',
            ])
            ->orderByDesc('id')
            ->paginate(20);

        $transformedRequests = $requests->through(static fn (ApprovalRequest $r): array => [
            'id' => $r->id,
            'document_type' => $r->document_type,
            'document_id' => $r->document_id,
            'document_number' => $r->document_number,
            'amount' => $r->amount !== null ? (string) $r->amount : null,
            'branch_code' => $r->branch?->code ?? 'HQ',
            'policy_name' => $r->policy?->name,
            'requester' => $r->requester?->name,
            'status' => $r->status,
            'submitted_at' => $r->submitted_at?->toIso8601String(),
            'completed_at' => $r->completed_at?->toIso8601String(),
            'steps' => $r->steps->map(static fn ($s): array => [
                'id' => $s->id,
                'sequence' => $s->sequence,
                'approver_role' => $s->approverRole?->name,
                'approver_user' => $s->approverUser?->name,
                'status' => $s->status,
                'actor' => $s->actor?->name,
                'acted_at' => $s->acted_at?->toIso8601String(),
                'notes' => $s->notes,
            ])->all(),
        ]);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'policies' => $policies,
                'requests' => $transformedRequests,
            ]);
        }

        $roles = Role::query()->where('company_id', $companyId)->orderBy('name')->get(['id', 'code', 'name']);
        $users = User::query()->where('company_id', $companyId)->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $branches = Branch::query()->accessibleBy($user)->orderBy('code')->get(['id', 'code', 'name']);

        return Inertia::render('Governance/Approvals/Index', [
            'policies' => $policies->map(static fn (ApprovalPolicy $p): array => [
                'id' => $p->id,
                'code' => $p->code,
                'name' => $p->name,
                'document_type' => $p->document_type,
                'branch_code' => $p->branch?->code ?? 'Semua Cabang',
                'threshold_amount' => $p->threshold_amount !== null ? (string) $p->threshold_amount : null,
                'is_active' => $p->is_active,
                'enforce_maker_checker' => (bool) ($p->configuration['enforce_maker_checker'] ?? true),
                'steps_count' => count($p->configuration['steps'] ?? []),
            ])->all(),
            'requests' => $transformedRequests,
            'roles' => $roles,
            'users' => $users,
            'branches' => $branches,
            'canManagePolicies' => $user->can('manage', ApprovalPolicy::class),
        ]);
    }

    public function storePolicy(Request $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('manage', ApprovalPolicy::class);

        $companyId = (int) $request->user()->company_id;
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);

        $validated = $request->validate([
            'code' => [
                'required',
                'string',
                'max:60',
                Rule::unique('approval_policies', 'code')->where(static fn ($q) => $q->where('company_id', $companyId)),
            ],
            'name' => ['required', 'string', 'max:150'],
            'document_type' => ['required', 'string', 'max:80'],
            'branch_id' => ['nullable', 'integer'],
            'threshold_amount' => ['nullable', 'regex:/^\d+(\.\d{1,2})?$/'],
            'enforce_maker_checker' => ['sometimes', 'boolean'],
            'steps' => ['required', 'array', 'min:1'],
            'steps.*.approver_role_id' => ['nullable', 'integer'],
            'steps.*.approver_user_id' => ['nullable', 'integer'],
        ]);

        $policy = $this->workflowService->createPolicy($request->user()->company, $request->user(), $validated);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $policy], 201);
        }

        return back()->with('success', "Policy approval {$policy->code} berhasil dibuat.");
    }

    public function submitRequest(Request $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('viewAny', ApprovalRequest::class);

        $validated = $request->validate([
            'document_type' => ['required', 'string', 'max:80'],
            'document_id' => ['required', 'integer'],
            'document_number' => ['nullable', 'string', 'max:80'],
            'branch_id' => ['nullable', 'integer'],
            'amount' => ['nullable', 'regex:/^\d+(\.\d{1,2})?$/'],
            'approval_policy_id' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $approvalRequest = $this->workflowService->submitRequest($request->user()->company, $request->user(), $validated);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $approvalRequest], 201);
        }

        return back()->with('success', 'Permintaan approval berhasil dikirim.');
    }

    public function approveStep(Request $request, ApprovalRequest $approvalRequest): RedirectResponse|JsonResponse
    {
        Gate::authorize('view', $approvalRequest);

        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $updated = $this->workflowService->approveStep($approvalRequest, $request->user(), $validated['notes'] ?? null);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $updated]);
        }

        return back()->with('success', "Step approval berhasil disetujui (status: {$updated->status}).");
    }

    public function rejectStep(Request $request, ApprovalRequest $approvalRequest): RedirectResponse|JsonResponse
    {
        Gate::authorize('view', $approvalRequest);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $updated = $this->workflowService->rejectStep($approvalRequest, $request->user(), (string) $validated['reason']);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $updated]);
        }

        return back()->with('success', 'Permintaan approval telah ditolak.');
    }
}
