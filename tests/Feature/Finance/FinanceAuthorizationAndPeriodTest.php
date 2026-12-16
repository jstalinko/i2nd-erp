<?php

use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Models\UserBranchAccess;
use App\Services\Finance\CoreFinanceBootstrapService;
use App\Services\Identity\RbacCatalogService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('closed accounting period blocks posting and finance permissions isolate read-only vs posting roles', function () {
    $company = Company::factory()->create();
    $roles = app(RbacCatalogService::class)->seedDefaultRolesForCompany($company)->keyBy('code');
    $finance = app(CoreFinanceBootstrapService::class)->ensureForCompany($company);

    $branchA = Branch::factory()->create(['company_id' => $company->id, 'code' => 'BR-A']);
    $branchB = Branch::factory()->create(['company_id' => $company->id, 'code' => 'BR-B']);

    $financeUser = User::factory()->withGlobalRole($roles->get('FINANCE'))->create();

    // Branch Manager has finance.view ONLY (no finance.post) on Branch A
    $managerA = User::factory()->forCompany($company)->create();
    UserBranchAccess::query()->create([
        'user_id' => $managerA->id,
        'branch_id' => $branchA->id,
        'role_id' => $roles->get('BRANCH_MANAGER')->id,
        'is_default' => true,
        'is_active' => true,
    ]);

    // Cashier has NO finance.view or finance.post
    $cashierA = User::factory()->forCompany($company)->create();
    UserBranchAccess::query()->create([
        'user_id' => $cashierA->id,
        'branch_id' => $branchA->id,
        'role_id' => $roles->get('CASHIER')->id,
        'is_default' => true,
        'is_active' => true,
    ]);

    $cashAcc = $finance['accounts'][CoreFinanceBootstrapService::ACC_CASH];
    $equityAcc = $finance['accounts'][CoreFinanceBootstrapService::ACC_EQUITY];

    // 1. Create and CLOSE accounting period Nov 2026
    $periodRes = $this->actingAs($financeUser)
        ->postJson('/finance/periods', [
            'name' => 'November 2026',
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-30',
        ])
        ->assertCreated();

    $periodId = (int) $periodRes->json('data.id');
    $this->actingAs($financeUser)->postJson("/finance/periods/{$periodId}/close")->assertOk();

    // Posting into CLOSED period is REJECTED (422)
    $this->actingAs($financeUser)
        ->postJson('/finance/journals', [
            'branch_id' => $branchA->id,
            'transaction_date' => '2026-11-15',
            'description' => 'Backdated journal into closed period',
            'lines' => [
                ['account_id' => $cashAcc->id, 'debit' => '100000.00'],
                ['account_id' => $equityAcc->id, 'credit' => '100000.00'],
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['transaction_date']);

    // 2. AC #7: Authorization & branch scoping
    // Manager A can view Branch A reports, CANNOT view Branch B reports, CANNOT post journals or close periods
    $this->actingAs($managerA)->getJson("/finance/reports?branch_id={$branchA->id}")->assertOk();
    $this->actingAs($managerA)->getJson("/finance/reports?branch_id={$branchB->id}")->assertForbidden();
    $this->actingAs($managerA)->postJson('/finance/journals', [
        'branch_id' => $branchA->id,
        'transaction_date' => '2026-12-15',
        'description' => 'Unauthorized post',
        'lines' => [
            ['account_id' => $cashAcc->id, 'debit' => '100000.00'],
            ['account_id' => $equityAcc->id, 'credit' => '100000.00'],
        ],
    ])->assertForbidden();

    // Cashier gets 403 on all finance routes
    $this->actingAs($cashierA)->getJson('/finance/reports')->assertForbidden();
    $this->actingAs($cashierA)->getJson('/finance/journals')->assertForbidden();

    // UI smoke checks for Finance user
    $this->actingAs($financeUser)->get('/finance/reports')->assertOk();
    $this->actingAs($financeUser)->get('/finance/journals')->assertOk();
    $this->actingAs($financeUser)->get('/finance/settlements')->assertOk();
    $this->actingAs($financeUser)->get('/finance/expenses')->assertOk();
    $this->actingAs($financeUser)->get('/finance/accounts')->assertOk();
});
