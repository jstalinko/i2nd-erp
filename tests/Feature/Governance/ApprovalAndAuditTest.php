<?php

use App\Models\ApprovalRequest;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Models\UserBranchAccess;
use App\Services\Governance\AuditLoggerService;
use App\Services\Identity\RbacCatalogService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('multi-level approval enforces step order maker-checker role authority rejection reasons and append-only redacted audit logs', function () {
    $company = Company::factory()->create();
    $roles = app(RbacCatalogService::class)->seedDefaultRolesForCompany($company)->keyBy('code');

    $branchA = Branch::factory()->create(['company_id' => $company->id, 'code' => 'BR-A']);

    $owner = User::factory()->withGlobalRole($roles->get('OWNER'))->create();
    $auditor = User::factory()->withGlobalRole($roles->get('AUDITOR'))->create();

    $managerA = User::factory()->forCompany($company)->create();
    UserBranchAccess::query()->create([
        'user_id' => $managerA->id,
        'branch_id' => $branchA->id,
        'role_id' => $roles->get('BRANCH_MANAGER')->id,
        'is_default' => true,
        'is_active' => true,
    ]);

    $staffA = User::factory()->forCompany($company)->create();
    UserBranchAccess::query()->create([
        'user_id' => $staffA->id,
        'branch_id' => $branchA->id,
        'role_id' => $roles->get('WAREHOUSE_STAFF')->id,
        'is_default' => true,
        'is_active' => true,
    ]);

    // 1. Non-admin cannot create approval policy
    $this->actingAs($staffA)
        ->postJson('/governance/approvals/policies', [
            'code' => 'PO-HIGH',
            'name' => 'PO High Value',
            'document_type' => 'PURCHASE_ORDER',
            'steps' => [['approver_role_id' => $roles->get('OWNER')->id]],
        ])
        ->assertForbidden();

    // AC #1: Admin creates 2-level policy (Step 1: BRANCH_MANAGER, Step 2: OWNER, maker-checker ON)
    $this->actingAs($owner)
        ->postJson('/governance/approvals/policies', [
            'code' => 'PO-HIGH',
            'name' => 'PO High Value Multi-Level',
            'document_type' => 'PURCHASE_ORDER',
            'branch_id' => $branchA->id,
            'threshold_amount' => '10000000.00',
            'enforce_maker_checker' => true,
            'steps' => [
                ['approver_role_id' => $roles->get('BRANCH_MANAGER')->id],
                ['approver_role_id' => $roles->get('OWNER')->id],
            ],
        ])
        ->assertCreated();

    // 2. Staff submits approval request (amount 15,000,000 >= threshold)
    $reqRes = $this->actingAs($staffA)
        ->postJson('/governance/approvals/requests', [
            'document_type' => 'PURCHASE_ORDER',
            'document_id' => 501,
            'document_number' => 'PO-BR-A-0001',
            'branch_id' => $branchA->id,
            'amount' => '15000000.00',
        ])
        ->assertCreated();

    $reqId = (int) $reqRes->json('data.id');

    // AC #2 & #3: Step 2 approver (Owner) CANNOT jump ahead before Step 1 (Branch Manager)!
    $this->actingAs($owner)->postJson("/governance/approvals/requests/{$reqId}/approve")->assertForbidden();
    // Unauthorized role (Staff) CANNOT approve Step 1
    $this->actingAs($staffA)->postJson("/governance/approvals/requests/{$reqId}/approve")->assertUnprocessable();

    // Step 1 approved by Branch Manager -> still PENDING waiting for Step 2
    $this->actingAs($managerA)
        ->postJson("/governance/approvals/requests/{$reqId}/approve", ['notes' => 'Checked by manager'])
        ->assertOk()
        ->assertJsonPath('data.status', ApprovalRequest::STATUS_PENDING);

    // Step 2 approved by Owner -> now APPROVED!
    $this->actingAs($owner)
        ->postJson("/governance/approvals/requests/{$reqId}/approve", ['notes' => 'Final approval'])
        ->assertOk()
        ->assertJsonPath('data.status', ApprovalRequest::STATUS_APPROVED);

    // 3. AC #4 & #5: Maker-checker blocks Manager self-approving own request; rejection requires reason
    $req2Res = $this->actingAs($managerA)
        ->postJson('/governance/approvals/requests', [
            'document_type' => 'PURCHASE_ORDER',
            'document_id' => 502,
            'document_number' => 'PO-BR-A-0002',
            'branch_id' => $branchA->id,
            'amount' => '12000000.00',
        ])
        ->assertCreated();
    $req2Id = (int) $req2Res->json('data.id');

    // Manager is requester -> blocked by maker-checker!
    $this->actingAs($managerA)
        ->postJson("/governance/approvals/requests/{$req2Id}/approve")
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['approval']);

    // Create another manager on Branch A to test rejection requiring reason
    $managerA2 = User::factory()->forCompany($company)->create();
    UserBranchAccess::query()->create([
        'user_id' => $managerA2->id,
        'branch_id' => $branchA->id,
        'role_id' => $roles->get('BRANCH_MANAGER')->id,
        'is_default' => true,
        'is_active' => true,
    ]);

    $this->actingAs($managerA2)
        ->postJson("/governance/approvals/requests/{$req2Id}/reject", ['reason' => ''])
        ->assertUnprocessable();

    $this->actingAs($managerA2)
        ->postJson("/governance/approvals/requests/{$req2Id}/reject", ['reason' => 'Harga melebihi budget'])
        ->assertOk()
        ->assertJsonPath('data.status', ApprovalRequest::STATUS_REJECTED);

    // 4. AC #6 & #7: Audit logs generated, secret keys redacted, strictly append-only, role-gated
    $secretLog = app(AuditLoggerService::class)->log(
        companyId: $company->id,
        module: 'auth',
        action: 'auth.test_redaction',
        subjectType: User::class,
        subjectId: $owner->id,
        actor: $owner,
        newValues: ['email' => $owner->email, 'password' => 'SuperSecret123!', 'api_token' => 'tok_live_999'],
    );

    expect($secretLog->new_values['password'])->toBe('[REDACTED]')
        ->and($secretLog->new_values['api_token'])->toBe('[REDACTED]')
        ->and($secretLog->new_values['email'])->toBe($owner->email);

    // Append-only: cannot update or delete AuditLog
    expect(fn () => $secretLog->update(['action' => 'tampered']))->toThrow(DomainException::class);
    expect(fn () => $secretLog->delete())->toThrow(DomainException::class);

    // Regular staff without audit.view cannot view audit logs; Auditor CAN view & filter
    $this->actingAs($staffA)->getJson('/governance/audit-logs')->assertForbidden();
    $this->actingAs($auditor)->getJson('/governance/audit-logs?module=approval')->assertOk();
    expect(AuditLog::query()->where('module', 'approval')->count())->toBeGreaterThanOrEqual(4);

    // UI smoke checks
    $this->actingAs($owner)->get('/governance/approvals')->assertOk();
    $this->actingAs($owner)->get('/governance/audit-logs')->assertOk();
});
