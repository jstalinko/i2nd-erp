<?php

use App\Enums\WarehouseType;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Models\UserBranchAccess;
use App\Models\Warehouse;
use App\Services\Foundation\ActiveContextService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

test('multi-branch user can switch active branch and warehouse context', function () {
    $company = Company::factory()->create();
    $branchA = Branch::factory()->create(['company_id' => $company->id, 'code' => 'BR-A']);
    $branchB = Branch::factory()->create(['company_id' => $company->id, 'code' => 'BR-B']);
    $warehouseA = Warehouse::factory()->ofType(WarehouseType::STORE)->create(['branch_id' => $branchA->id, 'code' => 'WH-A']);
    $warehouseB = Warehouse::factory()->ofType(WarehouseType::STORE)->create(['branch_id' => $branchB->id, 'code' => 'WH-B']);

    $user = User::factory()->forCompany($company)->create(['is_admin' => false]);

    UserBranchAccess::query()->create([
        'user_id' => $user->id,
        'branch_id' => $branchA->id,
        'is_default' => true,
        'is_active' => true,
    ]);
    UserBranchAccess::query()->create([
        'user_id' => $user->id,
        'branch_id' => $branchB->id,
        'is_default' => false,
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->postJson('/context/switch', [
            'branch_id' => $branchB->id,
            'warehouse_id' => $warehouseB->id,
        ])
        ->assertOk()
        ->assertJsonPath('data.branch.id', $branchB->id)
        ->assertJsonPath('data.warehouse.id', $warehouseB->id);

    expect(session(ActiveContextService::SESSION_BRANCH_KEY))->toBe($branchB->id)
        ->and(session(ActiveContextService::SESSION_WAREHOUSE_KEY))->toBe($warehouseB->id);

    // Mismatched warehouse from Branch A while selecting Branch B fails validation
    $this->actingAs($user)
        ->postJson('/context/switch', [
            'branch_id' => $branchB->id,
            'warehouse_id' => $warehouseA->id,
        ])
        ->assertUnprocessable();
});

test('user cannot switch to unauthorized branch or inactive branch or inactive warehouse', function () {
    $company = Company::factory()->create();
    $branchAllowed = Branch::factory()->create(['company_id' => $company->id]);
    $branchDenied = Branch::factory()->create(['company_id' => $company->id]);
    $branchInactive = Branch::factory()->inactive()->create(['company_id' => $company->id]);
    $warehouseInactive = Warehouse::factory()->inactive()->create(['branch_id' => $branchAllowed->id]);

    $user = User::factory()->forCompany($company)->create(['is_admin' => false]);

    UserBranchAccess::query()->create([
        'user_id' => $user->id,
        'branch_id' => $branchAllowed->id,
        'is_default' => true,
        'is_active' => true,
    ]);
    UserBranchAccess::query()->create([
        'user_id' => $user->id,
        'branch_id' => $branchInactive->id,
        'is_default' => false,
        'is_active' => true,
    ]);

    $this->actingAs($user)
        ->postJson('/context/switch', ['branch_id' => $branchDenied->id])
        ->assertForbidden();

    $this->actingAs($user)
        ->postJson('/context/switch', ['branch_id' => $branchInactive->id])
        ->assertUnprocessable();

    $this->actingAs($user)
        ->postJson('/context/switch', [
            'branch_id' => $branchAllowed->id,
            'warehouse_id' => $warehouseInactive->id,
        ])
        ->assertUnprocessable();
});

test('inactive branch or warehouse cannot be used for new transactions', function () {
    $service = app(ActiveContextService::class);
    $company = Company::factory()->create();
    $activeBranch = Branch::factory()->create(['company_id' => $company->id]);
    $inactiveBranch = Branch::factory()->inactive()->create(['company_id' => $company->id]);
    $inactiveWarehouse = Warehouse::factory()->inactive()->create(['branch_id' => $activeBranch->id]);

    expect(fn () => $service->assertUsableForTransaction($company, $inactiveBranch))
        ->toThrow(ValidationException::class);

    expect(fn () => $service->assertUsableForTransaction($company, $activeBranch, $inactiveWarehouse))
        ->toThrow(ValidationException::class);
});
