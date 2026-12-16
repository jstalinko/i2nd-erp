<?php

use App\Enums\WarehouseType;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Models\UserBranchAccess;
use App\Models\Warehouse;
use App\Services\Identity\RbacCatalogService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('each initial role enforces allowed and denied permissions and branch scoping across url api and export', function () {
    $company = Company::factory()->create();
    $roles = app(RbacCatalogService::class)->seedDefaultRolesForCompany($company)->keyBy('code');

    $branchA = Branch::factory()->create(['company_id' => $company->id, 'code' => 'BR-ALPHA', 'name' => 'Cabang Alpha']);
    $branchB = Branch::factory()->create(['company_id' => $company->id, 'code' => 'BR-BETA', 'name' => 'Cabang Beta']);
    $warehouseA = Warehouse::factory()->ofType(WarehouseType::STORE)->create(['branch_id' => $branchA->id, 'code' => 'WH-A']);
    $warehouseB = Warehouse::factory()->ofType(WarehouseType::STORE)->create(['branch_id' => $branchB->id, 'code' => 'WH-B']);

    // 1. OWNER (global scope, full permissions)
    $owner = User::factory()->withGlobalRole($roles->get('OWNER'))->create();
    expect($owner->hasGlobalBranchAccess())->toBeTrue()
        ->and($owner->hasPermission('users.manage'))->toBeTrue()
        ->and($owner->hasPermission('roles.manage'))->toBeTrue()
        ->and($owner->hasPermission('finance.post'))->toBeTrue()
        ->and($owner->hasPermission('audit.view'))->toBeTrue();

    $this->actingAs($owner)->getJson("/branches/{$branchB->id}")->assertOk();
    $ownerExport = $this->actingAs($owner)->get('/branches/export')->assertOk();
    expect($ownerExport->streamedContent())
        ->toContain('BR-ALPHA')
        ->toContain('BR-BETA');

    // 2. AUDITOR (global read + export + audit.view, denied mutations)
    $auditor = User::factory()->withGlobalRole($roles->get('AUDITOR'))->create();
    expect($auditor->hasPermission('audit.view'))->toBeTrue()
        ->and($auditor->hasPermission('reports.export'))->toBeTrue()
        ->and($auditor->hasPermission('users.manage'))->toBeFalse()
        ->and($auditor->hasPermission('sales.post'))->toBeFalse();

    $this->actingAs($auditor)->getJson('/branches')->assertOk()->assertJsonCount(2, 'data');
    $this->actingAs($auditor)->get('/branches/export')->assertOk();
    $this->actingAs($auditor)->getJson('/users')->assertForbidden();
    $this->actingAs($auditor)->postJson('/branches', [
        'code' => 'BR-X',
        'name' => 'Denied',
        'address' => 'Test',
        'city' => 'Test',
        'province' => 'Test',
    ])->assertForbidden();

    // 3. BRANCH_MANAGER assigned ONLY to Branch A
    $manager = User::factory()->forCompany($company)->create();
    UserBranchAccess::query()->create([
        'user_id' => $manager->id,
        'branch_id' => $branchA->id,
        'role_id' => $roles->get('BRANCH_MANAGER')->id,
        'is_default' => true,
        'is_active' => true,
    ]);

    expect($manager->hasGlobalBranchAccess())->toBeFalse()
        ->and($manager->hasPermission('sales.return', $branchA))->toBeTrue()
        ->and($manager->hasPermission('sales.return', $branchB))->toBeFalse()
        ->and($manager->hasPermission('transfer.approve', $branchA))->toBeTrue()
        ->and($manager->hasPermission('users.manage'))->toBeFalse();

    // Manager can view Branch A, blocked on Branch B by URL and API
    $this->actingAs($manager)->get("/branches/{$branchA->id}")->assertOk();
    $this->actingAs($manager)->get("/branches/{$branchB->id}")->assertForbidden();
    $this->actingAs($manager)->getJson("/branches/{$branchB->id}")->assertForbidden();
    $this->actingAs($manager)->getJson("/warehouses/{$warehouseB->id}")->assertForbidden();

    // Manager export MUST only contain Branch A & Warehouse A (scoped export!)
    $managerBranchExport = $this->actingAs($manager)->get('/branches/export')->assertOk();
    expect($managerBranchExport->streamedContent())
        ->toContain('BR-ALPHA')
        ->not->toContain('BR-BETA');

    $managerWarehouseExport = $this->actingAs($manager)->get('/warehouses/export')->assertOk();
    expect($managerWarehouseExport->streamedContent())
        ->toContain('WH-A')
        ->not->toContain('WH-B');

    // 4. CASHIER on Branch A
    $cashier = User::factory()->forCompany($company)->create();
    UserBranchAccess::query()->create([
        'user_id' => $cashier->id,
        'branch_id' => $branchA->id,
        'role_id' => $roles->get('CASHIER')->id,
        'is_default' => true,
        'is_active' => true,
    ]);

    expect($cashier->hasPermission('sales.create', $branchA))->toBeTrue()
        ->and($cashier->hasPermission('sales.post', $branchA))->toBeTrue()
        ->and($cashier->hasPermission('sales.return', $branchA))->toBeFalse()
        ->and($cashier->hasPermission('inventory.adjust', $branchA))->toBeFalse()
        ->and($cashier->hasPermission('reports.export'))->toBeFalse();

    $this->actingAs($cashier)->get('/branches/export')->assertForbidden();
    $this->actingAs($cashier)->getJson('/users')->assertForbidden();
    $this->actingAs($cashier)->getJson('/roles')->assertForbidden();

    // 5. TECHNICIAN on Branch A
    $technician = User::factory()->forCompany($company)->create();
    UserBranchAccess::query()->create([
        'user_id' => $technician->id,
        'branch_id' => $branchA->id,
        'role_id' => $roles->get('TECHNICIAN')->id,
        'is_default' => true,
        'is_active' => true,
    ]);

    expect($technician->hasPermission('service.manage', $branchA))->toBeTrue()
        ->and($technician->hasPermission('service.manage', $branchB))->toBeFalse()
        ->and($technician->hasPermission('sales.post', $branchA))->toBeFalse()
        ->and($technician->hasPermission('finance.post', $branchA))->toBeFalse();

    // 6. WAREHOUSE_STAFF scoped to Warehouse A only
    $whStaff = User::factory()->forCompany($company)->create();
    UserBranchAccess::query()->create([
        'user_id' => $whStaff->id,
        'branch_id' => $branchA->id,
        'role_id' => $roles->get('WAREHOUSE_STAFF')->id,
        'warehouse_id' => $warehouseA->id,
        'is_default' => true,
        'is_active' => true,
    ]);

    expect($whStaff->hasPermission('inventory.adjust', $branchA))->toBeTrue()
        ->and($whStaff->hasPermission('transfer.create', $branchA))->toBeTrue()
        ->and($whStaff->hasPermission('transfer.approve', $branchA))->toBeFalse()
        ->and($whStaff->canAccessWarehouse($warehouseA))->toBeTrue()
        ->and($whStaff->canAccessWarehouse($warehouseB))->toBeFalse();

    // 7. FINANCE & PURCHASING role permissions check
    $finance = User::factory()->withGlobalRole($roles->get('FINANCE'))->create();
    expect($finance->hasPermission('finance.post'))->toBeTrue()
        ->and($finance->hasPermission('purchases.approve'))->toBeFalse();

    $purchasing = User::factory()->withGlobalRole($roles->get('PURCHASING'))->create();
    expect($purchasing->hasPermission('purchases.approve'))->toBeTrue()
        ->and($purchasing->hasPermission('finance.post'))->toBeFalse();
});
