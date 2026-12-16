<?php

namespace App\Services\Governance;

use App\Models\ApprovalHistory;
use App\Models\ApprovalPolicy;
use App\Models\ApprovalRequest;
use App\Models\ApprovalStep;
use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ApprovalWorkflowService
{
    public function __construct(
        private readonly AuditLoggerService $auditLogger,
    ) {}

    /**
     * Create or update a configurable multi-level approval policy.
     *
     * @param  array{
     *     code: string,
     *     name: string,
     *     document_type: string,
     *     branch_id?: ?int,
     *     threshold_amount?: ?string,
     *     is_active?: bool,
     *     enforce_maker_checker?: bool,
     *     steps: list<array{sequence?: int, approver_role_id?: ?int, approver_user_id?: ?int}>
     * }  $data
     */
    public function createPolicy(Company $company, User $actor, array $data): ApprovalPolicy
    {
        $steps = $this->normalizePolicySteps($company->id, $data['steps'] ?? []);

        return DB::transaction(function () use ($company, $actor, $data, $steps): ApprovalPolicy {
            $policy = ApprovalPolicy::query()->create([
                'company_id' => $company->id,
                'code' => strtoupper(trim($data['code'])),
                'name' => trim($data['name']),
                'document_type' => strtoupper(trim($data['document_type'])),
                'branch_id' => ! empty($data['branch_id']) ? (int) $data['branch_id'] : null,
                'threshold_amount' => isset($data['threshold_amount']) && trim((string) $data['threshold_amount']) !== ''
                    ? (string) BigDecimal::of(trim((string) $data['threshold_amount']))->toScale(2)
                    : null,
                'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
                'configuration' => [
                    'enforce_maker_checker' => array_key_exists('enforce_maker_checker', $data) ? (bool) $data['enforce_maker_checker'] : true,
                    'auto_post' => false,
                    'steps' => $steps,
                ],
            ]);

            $this->auditLogger->log(
                companyId: $company->id,
                module: 'approval',
                action: 'approval_policy.created',
                subjectType: ApprovalPolicy::class,
                subjectId: $policy->id,
                actor: $actor,
                branchId: $policy->branch_id,
                newValues: $policy->toArray(),
            );

            return $policy;
        });
    }

    /**
     * Find the best matching active approval policy for a document type, branch, and amount.
     */
    public function resolvePolicy(int $companyId, string $documentType, ?int $branchId = null, ?string $amount = null): ?ApprovalPolicy
    {
        $docType = strtoupper(trim($documentType));
        $amountDecimal = $amount !== null && trim($amount) !== ''
            ? BigDecimal::of(trim($amount))->toScale(2)
            : BigDecimal::zero()->toScale(2);

        $candidates = ApprovalPolicy::query()
            ->forCompany($companyId)
            ->where('document_type', $docType)
            ->where('is_active', true)
            ->where(function ($q) use ($branchId): void {
                $q->whereNull('branch_id');
                if ($branchId !== null) {
                    $q->orWhere('branch_id', $branchId);
                }
            })
            ->get();

        // Prefer branch-specific policy & highest matching threshold <= amount
        $matching = $candidates->filter(static function (ApprovalPolicy $p) use ($amountDecimal): bool {
            if ($p->threshold_amount === null) {
                return true;
            }

            return $amountDecimal->isGreaterThanOrEqualTo(BigDecimal::of((string) $p->threshold_amount));
        })->sortByDesc(static function (ApprovalPolicy $p) use ($branchId): array {
            return [
                $p->branch_id !== null && (int) $p->branch_id === (int) $branchId ? 1 : 0,
                $p->threshold_amount !== null ? (float) $p->threshold_amount : -1,
            ];
        });

        return $matching->first();
    }

    /**
     * Submit an approval request following the resolved or explicitly specified multi-level policy.
     *
     * @param  array{
     *     document_type: string,
     *     document_id: int,
     *     document_number?: ?string,
     *     branch_id?: ?int,
     *     amount?: ?string,
     *     approval_policy_id?: ?int,
     *     notes?: ?string
     * }  $data
     */
    public function submitRequest(Company $company, User $requester, array $data): ApprovalRequest
    {
        $branchId = ! empty($data['branch_id']) ? (int) $data['branch_id'] : null;
        $amount = isset($data['amount']) && trim((string) $data['amount']) !== ''
            ? (string) BigDecimal::of(trim((string) $data['amount']))->toScale(2)
            : null;

        $policy = ! empty($data['approval_policy_id'])
            ? ApprovalPolicy::query()->forCompany($company->id)->where('is_active', true)->find((int) $data['approval_policy_id'])
            : $this->resolvePolicy($company->id, (string) $data['document_type'], $branchId, $amount);

        if (! $policy) {
            throw ValidationException::withMessages([
                'approval_policy_id' => 'Tidak ditemukan policy approval aktif yang cocok untuk dokumen ini.',
            ]);
        }

        $stepsConfig = $policy->configuration['steps'] ?? [];
        if ($stepsConfig === []) {
            throw ValidationException::withMessages([
                'approval_policy_id' => 'Policy approval tidak memiliki step approver yang dikonfigurasi.',
            ]);
        }

        return DB::transaction(function () use ($company, $requester, $policy, $branchId, $amount, $data, $stepsConfig): ApprovalRequest {
            $now = now('UTC');
            $request = ApprovalRequest::query()->create([
                'company_id' => $company->id,
                'branch_id' => $branchId,
                'approval_policy_id' => $policy->id,
                'document_type' => strtoupper(trim((string) $data['document_type'])),
                'document_id' => (int) $data['document_id'],
                'document_number' => isset($data['document_number']) ? trim((string) $data['document_number']) : null,
                'amount' => $amount,
                'requested_by' => $requester->id,
                'status' => ApprovalRequest::STATUS_PENDING,
                'submitted_at' => $now,
            ]);

            foreach ($stepsConfig as $idx => $stepCfg) {
                ApprovalStep::query()->create([
                    'approval_request_id' => $request->id,
                    'sequence' => (int) ($stepCfg['sequence'] ?? ($idx + 1)),
                    'approver_role_id' => $stepCfg['approver_role_id'] ?? null,
                    'approver_user_id' => $stepCfg['approver_user_id'] ?? null,
                    'status' => ApprovalStep::STATUS_PENDING,
                ]);
            }

            ApprovalHistory::query()->create([
                'approval_request_id' => $request->id,
                'user_id' => $requester->id,
                'action' => 'SUBMITTED',
                'notes' => isset($data['notes']) ? trim((string) $data['notes']) : null,
                'metadata' => ['policy_code' => $policy->code, 'steps_count' => count($stepsConfig)],
                'created_at' => $now,
            ]);

            $this->auditLogger->log(
                companyId: $company->id,
                module: 'approval',
                action: 'approval_request.submitted',
                subjectType: ApprovalRequest::class,
                subjectId: $request->id,
                actor: $requester,
                branchId: $branchId,
                newValues: [
                    'document_type' => $request->document_type,
                    'document_id' => $request->document_id,
                    'document_number' => $request->document_number,
                    'amount' => $request->amount,
                    'policy_code' => $policy->code,
                ],
            );

            return $request->load(['policy', 'steps.approverRole', 'steps.approverUser', 'histories']);
        });
    }

    /**
     * Approve the current active pending step (enforces step order, approver role/user authority, and maker-checker).
     * Never auto-posts documents.
     */
    public function approveStep(ApprovalRequest $approvalRequest, User $actor, ?string $notes = null): ApprovalRequest
    {
        return DB::transaction(function () use ($approvalRequest, $actor, $notes): ApprovalRequest {
            /** @var ApprovalRequest $locked */
            $locked = ApprovalRequest::query()
                ->whereKey($approvalRequest->id)
                ->with(['policy', 'steps'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== ApprovalRequest::STATUS_PENDING) {
                throw ValidationException::withMessages([
                    'request' => 'Hanya permintaan approval berstatus PENDING yang dapat disetujui.',
                ]);
            }

            /** @var ApprovalStep|null $currentStep */
            $currentStep = $locked->steps->firstWhere('status', ApprovalStep::STATUS_PENDING);
            if (! $currentStep) {
                throw ValidationException::withMessages([
                    'request' => 'Tidak ada step approval tersisa.',
                ]);
            }

            $this->assertCanActOnStep($locked, $currentStep, $actor);

            $now = now('UTC');
            $currentStep->forceFill([
                'status' => ApprovalStep::STATUS_APPROVED,
                'acted_by' => $actor->id,
                'acted_at' => $now,
                'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
            ])->save();

            $hasMorePending = $locked->steps()
                ->where('status', ApprovalStep::STATUS_PENDING)
                ->exists();

            if (! $hasMorePending) {
                $locked->forceFill([
                    'status' => ApprovalRequest::STATUS_APPROVED,
                    'completed_at' => $now,
                ])->save();
            }

            ApprovalHistory::query()->create([
                'approval_request_id' => $locked->id,
                'user_id' => $actor->id,
                'action' => 'APPROVED_STEP',
                'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
                'metadata' => ['sequence' => $currentStep->sequence, 'final_status' => $locked->status],
                'created_at' => $now,
            ]);

            $this->auditLogger->log(
                companyId: $locked->company_id,
                module: 'approval',
                action: 'approval_request.approved',
                subjectType: ApprovalRequest::class,
                subjectId: $locked->id,
                actor: $actor,
                branchId: $locked->branch_id,
                newValues: [
                    'sequence' => $currentStep->sequence,
                    'status' => $locked->status,
                    'document_type' => $locked->document_type,
                    'document_id' => $locked->document_id,
                ],
            );

            return $locked->refresh()->load(['steps.approverRole', 'steps.approverUser', 'steps.actor', 'histories.user']);
        });
    }

    /**
     * Reject the current pending step with a mandatory reason.
     */
    public function rejectStep(ApprovalRequest $approvalRequest, User $actor, string $reason): ApprovalRequest
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages([
                'reason' => 'Alasan penolakan approval wajib diisi.',
            ]);
        }

        return DB::transaction(function () use ($approvalRequest, $actor, $reason): ApprovalRequest {
            /** @var ApprovalRequest $locked */
            $locked = ApprovalRequest::query()
                ->whereKey($approvalRequest->id)
                ->with(['policy', 'steps'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== ApprovalRequest::STATUS_PENDING) {
                throw ValidationException::withMessages([
                    'request' => 'Hanya permintaan approval berstatus PENDING yang dapat ditolak.',
                ]);
            }

            /** @var ApprovalStep|null $currentStep */
            $currentStep = $locked->steps->firstWhere('status', ApprovalStep::STATUS_PENDING);
            if (! $currentStep) {
                throw ValidationException::withMessages([
                    'request' => 'Tidak ada step approval tersisa.',
                ]);
            }

            $this->assertCanActOnStep($locked, $currentStep, $actor);

            $now = now('UTC');
            $cleanReason = trim($reason);

            $currentStep->forceFill([
                'status' => ApprovalStep::STATUS_REJECTED,
                'acted_by' => $actor->id,
                'acted_at' => $now,
                'notes' => $cleanReason,
            ])->save();

            // Mark all subsequent pending steps as SKIPPED
            $locked->steps()
                ->where('status', ApprovalStep::STATUS_PENDING)
                ->update(['status' => ApprovalStep::STATUS_SKIPPED, 'updated_at' => $now]);

            $locked->forceFill([
                'status' => ApprovalRequest::STATUS_REJECTED,
                'completed_at' => $now,
            ])->save();

            ApprovalHistory::query()->create([
                'approval_request_id' => $locked->id,
                'user_id' => $actor->id,
                'action' => 'REJECTED_STEP',
                'notes' => $cleanReason,
                'metadata' => ['sequence' => $currentStep->sequence],
                'created_at' => $now,
            ]);

            $this->auditLogger->log(
                companyId: $locked->company_id,
                module: 'approval',
                action: 'approval_request.rejected',
                subjectType: ApprovalRequest::class,
                subjectId: $locked->id,
                actor: $actor,
                branchId: $locked->branch_id,
                newValues: [
                    'sequence' => $currentStep->sequence,
                    'status' => $locked->status,
                    'reason' => $cleanReason,
                ],
            );

            return $locked->refresh()->load(['steps.approverRole', 'steps.approverUser', 'steps.actor', 'histories.user']);
        });
    }

    /**
     * @throws AuthorizationException
     */
    private function assertCanActOnStep(ApprovalRequest $request, ApprovalStep $step, User $actor): void
    {
        if ((int) $actor->company_id !== (int) $request->company_id || ! $actor->is_active) {
            throw new AuthorizationException('Anda tidak berwenang memproses approval ini.');
        }

        if ($request->branch_id !== null && ! $actor->hasGlobalBranchAccess() && ! $actor->canAccessBranch($request->branch_id)) {
            throw new AuthorizationException('Anda tidak memiliki akses cabang untuk approval ini.');
        }

        $enforceMakerChecker = (bool) ($request->policy?->configuration['enforce_maker_checker'] ?? true);
        if ($enforceMakerChecker && (int) $actor->id === (int) $request->requested_by) {
            throw ValidationException::withMessages([
                'approval' => 'Kebijakan maker-checker: pemohon tidak dapat menyetujui atau menolak permintaannya sendiri.',
            ]);
        }

        if ($step->approver_user_id !== null && (int) $step->approver_user_id !== (int) $actor->id) {
            throw new AuthorizationException('Step approval ini hanya dapat diproses oleh approver yang ditunjuk.');
        }

        if ($step->approver_role_id !== null) {
            $hasRole = (int) $actor->global_role_id === (int) $step->approver_role_id;
            if (! $hasRole) {
                $hasRole = $actor->activeBranchAccesses()
                    ->filter(static fn ($a): bool => $request->branch_id === null || (int) $a->branch_id === (int) $request->branch_id)
                    ->contains(static fn ($a): bool => (int) $a->role_id === (int) $step->approver_role_id);
            }

            if (! $hasRole) {
                throw new AuthorizationException('Anda tidak memiliki role yang berwenang untuk step approval urutan ini.');
            }
        }
    }

    /**
     * @param  list<array{sequence?: int, approver_role_id?: ?int, approver_user_id?: ?int}>  $rawSteps
     * @return list<array{sequence: int, approver_role_id: ?int, approver_user_id: ?int}>
     */
    private function normalizePolicySteps(int $companyId, array $rawSteps): array
    {
        if ($rawSteps === []) {
            throw ValidationException::withMessages([
                'steps' => 'Policy approval harus memiliki minimal satu step approver.',
            ]);
        }

        $normalized = [];
        foreach ($rawSteps as $idx => $s) {
            $roleId = ! empty($s['approver_role_id']) ? (int) $s['approver_role_id'] : null;
            $userId = ! empty($s['approver_user_id']) ? (int) $s['approver_user_id'] : null;

            if ($roleId === null && $userId === null) {
                throw ValidationException::withMessages([
                    "steps.{$idx}" => 'Setiap step harus menentukan role approver atau user approver.',
                ]);
            }

            if ($roleId !== null && ! Role::query()->where('company_id', $companyId)->whereKey($roleId)->exists()) {
                throw ValidationException::withMessages([
                    "steps.{$idx}.approver_role_id" => 'Role approver tidak ditemukan pada perusahaan ini.',
                ]);
            }

            if ($userId !== null && ! User::query()->where('company_id', $companyId)->whereKey($userId)->exists()) {
                throw ValidationException::withMessages([
                    "steps.{$idx}.approver_user_id" => 'User approver tidak ditemukan pada perusahaan ini.',
                ]);
            }

            $normalized[] = [
                'sequence' => $idx + 1,
                'approver_role_id' => $roleId,
                'approver_user_id' => $userId,
            ];
        }

        return $normalized;
    }
}
