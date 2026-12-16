<?php

use App\Enums\StockMovementType;
use App\Enums\WarehouseType;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockTransfer;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserBranchAccess;
use App\Models\Warehouse;
use App\Services\Identity\RbacCatalogService;
use App\Services\Inventory\StockLedgerService;
use App\Services\Inventory\StockReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('transfer blocks same warehouse overselling available stock maker self-approval and unauthorized branch access', function () {
    $company = Company::factory()->create();
    $roles = app(RbacCatalogService::class)->seedDefaultRolesForCompany($company)->keyBy('code');

    $branchA = Branch::factory()->create(['company_id' => $company->id, 'code' => 'BR-A']);
    $branchB = Branch::factory()->create(['company_id' => $company->id, 'code' => 'BR-B']);
    $branchC = Branch::factory()->create(['company_id' => $company->id, 'code' => 'BR-C']);

    $whA = Warehouse::factory()->ofType(WarehouseType::MAIN)->create(['branch_id' => $branchA->id]);
    $whB = Warehouse::factory()->ofType(WarehouseType::STORE)->create(['branch_id' => $branchB->id]);
    Warehouse::factory()->ofType(WarehouseType::STORE)->create(['branch_id' => $branchC->id]);

    $owner = User::factory()->withGlobalRole($roles->get('OWNER'))->create();

    $managerA = User::factory()->forCompany($company)->create();
    UserBranchAccess::query()->create([
        'user_id' => $managerA->id,
        'branch_id' => $branchA->id,
        'role_id' => $roles->get('BRANCH_MANAGER')->id,
        'is_default' => true,
        'is_active' => true,
    ]);

    $managerC = User::factory()->forCompany($company)->create();
    UserBranchAccess::query()->create([
        'user_id' => $managerC->id,
        'branch_id' => $branchC->id,
        'role_id' => $roles->get('BRANCH_MANAGER')->id,
        'is_default' => true,
        'is_active' => true,
    ]);

    $cat = Category::factory()->create(['company_id' => $company->id]);
    $unit = Unit::factory()->create(['company_id' => $company->id, 'precision' => 0]);
    $product = Product::factory()->quantity()->create(['company_id' => $company->id, 'category_id' => $cat->id, 'brand_id' => null]);
    $variant = ProductVariant::factory()->create(['product_id' => $product->id, 'unit_id' => $unit->id]);

    // Seed 5 units at whA, then reserve 2 -> only 3 available!
    app(StockLedgerService::class)->postMovement($company, $branchA, $owner, StockMovementType::RECEIPT, [[
        'product_variant_id' => $variant->id,
        'to_warehouse_id' => $whA->id,
        'quantity' => '5',
        'unit_cost' => '50000.00',
    ]]);

    app(StockReservationService::class)->reserve(
        company: $company,
        branch: $branchA,
        warehouse: $whA,
        variant: $variant,
        quantity: '2',
        referenceType: 'HOLD',
        referenceId: 99,
        actor: $owner,
    );

    // 1. Source == Destination rejected
    $this->actingAs($managerA)
        ->postJson('/inventory/transfers', [
            'source_warehouse_id' => $whA->id,
            'destination_warehouse_id' => $whA->id,
            'items' => [['product_variant_id' => $variant->id, 'quantity' => '1']],
        ])
        ->assertUnprocessable();

    // 2. AC #7: Requesting 4 units when only 3 available (5 physical - 2 reserved) is rejected!
    $this->actingAs($managerA)
        ->postJson('/inventory/transfers', [
            'source_warehouse_id' => $whA->id,
            'destination_warehouse_id' => $whB->id,
            'items' => [['product_variant_id' => $variant->id, 'quantity' => '4']],
        ])
        ->assertUnprocessable();

    // 3. Requesting 3 units succeeds, submit -> maker (managerA) CANNOT self-approve!
    $res = $this->actingAs($managerA)
        ->postJson('/inventory/transfers', [
            'source_warehouse_id' => $whA->id,
            'destination_warehouse_id' => $whB->id,
            'items' => [['product_variant_id' => $variant->id, 'quantity' => '3']],
        ])
        ->assertCreated();

    $transfer = StockTransfer::query()->findOrFail((int) $res->json('data.id'));
    $this->actingAs($managerA)->postJson("/inventory/transfers/{$transfer->id}/submit")->assertOk();

    // Maker-checker rejects self-approval
    $this->actingAs($managerA)
        ->postJson("/inventory/transfers/{$transfer->id}/approve")
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['approval']);

    // Owner approves (distinct checker)
    $this->actingAs($owner)->postJson("/inventory/transfers/{$transfer->id}/approve")->assertOk();

    // Reserve 1 more unit before shipment -> now only 2 available -> shipment of 3 MUST FAIL!
    app(StockReservationService::class)->reserve(
        company: $company,
        branch: $branchA,
        warehouse: $whA,
        variant: $variant,
        quantity: '1',
        referenceType: 'HOLD',
        referenceId: 100,
        actor: $owner,
    );

    $this->actingAs($managerA)
        ->postJson("/inventory/transfers/{$transfer->id}/ship")
        ->assertUnprocessable();

    // Branch C manager cannot view or act on Branch A -> Branch B transfer
    $this->actingAs($managerC)->getJson("/inventory/transfers/{$transfer->id}")->assertForbidden();
    $this->actingAs($managerC)->getJson('/inventory/transfers')->assertOk()->assertJsonCount(0, 'data');

    // UI route smoke checks
    $this->actingAs($owner)->get('/inventory/transfers')->assertOk();
    $this->actingAs($owner)->get('/inventory/transfers/create')->assertOk();
    $this->actingAs($owner)->get("/inventory/transfers/{$transfer->id}")->assertOk();
    $this->actingAs($owner)->getJson("/inventory/transfers/source-stock?warehouse_id={$whA->id}")->assertOk();
});
