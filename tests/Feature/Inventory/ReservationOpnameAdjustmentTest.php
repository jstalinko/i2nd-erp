<?php

use App\Enums\StockAdjustmentStatus;
use App\Enums\StockMovementType;
use App\Enums\StockOpnameStatus;
use App\Enums\WarehouseType;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockAdjustment;
use App\Models\StockBalance;
use App\Models\StockOpname;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserBranchAccess;
use App\Models\Warehouse;
use App\Services\Identity\RbacCatalogService;
use App\Services\Inventory\StockLedgerService;
use App\Services\Inventory\StockReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

test('reservation reduces available stock without changing physical stock and prevents overselling reserved quantity', function () {
    $company = Company::factory()->create();
    $roles = app(RbacCatalogService::class)->seedDefaultRolesForCompany($company)->keyBy('code');
    $owner = User::factory()->withGlobalRole($roles->get('OWNER'))->create();

    $branch = Branch::factory()->create(['company_id' => $company->id]);
    $wh = Warehouse::factory()->ofType(WarehouseType::STORE)->create(['branch_id' => $branch->id]);
    $cat = Category::factory()->create(['company_id' => $company->id]);
    $unit = Unit::factory()->create(['company_id' => $company->id, 'precision' => 0]);
    $product = Product::factory()->quantity()->create(['company_id' => $company->id, 'category_id' => $cat->id, 'brand_id' => null]);
    $variant = ProductVariant::factory()->create(['product_id' => $product->id, 'unit_id' => $unit->id]);

    $ledger = app(StockLedgerService::class);
    $resService = app(StockReservationService::class);

    $ledger->postMovement($company, $branch, $owner, StockMovementType::RECEIPT, [[
        'product_variant_id' => $variant->id,
        'to_warehouse_id' => $wh->id,
        'quantity' => '10',
        'unit_cost' => '50000.00',
    ]]);

    // Reserve 4 units
    $reservation = $resService->reserve($company, $branch, $wh, $variant, '4', 'DRAFT_SALE', 99, $owner);

    $balance = StockBalance::query()->where('warehouse_id', $wh->id)->where('product_variant_id', $variant->id)->firstOrFail();
    expect((string) $balance->quantity)->toBe('10.0000')
        ->and((string) $balance->reserved_quantity)->toBe('4.0000')
        ->and($balance->availableQuantity())->toBe('6.0000');

    // Selling 7 units must fail because only 6 available
    expect(fn () => $ledger->postMovement($company, $branch, $owner, StockMovementType::SALE, [[
        'product_variant_id' => $variant->id,
        'from_warehouse_id' => $wh->id,
        'quantity' => '7',
    ]]))->toThrow(ValidationException::class);

    // Release reservation -> available returns to 10
    $resService->release($reservation);
    expect($balance->refresh()->reserved_quantity)->toBe('0.0000')
        ->and($balance->availableQuantity())->toBe('10.0000');
});

test('stock opname calculates variances creates approved adjustment after approval and posts stock separately', function () {
    $company = Company::factory()->create();
    $roles = app(RbacCatalogService::class)->seedDefaultRolesForCompany($company)->keyBy('code');

    $branch = Branch::factory()->create(['company_id' => $company->id]);
    $wh = Warehouse::factory()->ofType(WarehouseType::STORE)->create(['branch_id' => $branch->id]);
    $cat = Category::factory()->create(['company_id' => $company->id]);
    $unit = Unit::factory()->create(['company_id' => $company->id, 'precision' => 0]);
    $product = Product::factory()->quantity()->create(['company_id' => $company->id, 'category_id' => $cat->id, 'brand_id' => null]);
    $variant = ProductVariant::factory()->create(['product_id' => $product->id, 'unit_id' => $unit->id]);

    $whStaff = User::factory()->forCompany($company)->create();
    UserBranchAccess::query()->create([
        'user_id' => $whStaff->id,
        'branch_id' => $branch->id,
        'role_id' => $roles->get('WAREHOUSE_STAFF')->id,
        'is_default' => true,
        'is_active' => true,
    ]);

    $manager = User::factory()->forCompany($company)->create();
    UserBranchAccess::query()->create([
        'user_id' => $manager->id,
        'branch_id' => $branch->id,
        'role_id' => $roles->get('BRANCH_MANAGER')->id,
        'is_default' => true,
        'is_active' => true,
    ]);

    // Seed initial stock = 10
    app(StockLedgerService::class)->postMovement($company, $branch, $whStaff, StockMovementType::RECEIPT, [[
        'product_variant_id' => $variant->id,
        'to_warehouse_id' => $wh->id,
        'quantity' => '10',
        'unit_cost' => '75000.00',
    ]]);

    // 1. Warehouse staff starts opname (snapshots system_qty = 10)
    $opnameRes = $this->actingAs($whStaff)
        ->postJson('/inventory/opnames', [
            'warehouse_id' => $wh->id,
            'notes' => 'Opname bulanan',
        ])
        ->assertCreated();

    $opname = StockOpname::query()->with('items')->findOrFail((int) $opnameRes->json('data.id'));
    expect($opname->items)->toHaveCount(1)
        ->and((string) $opname->items->first()->system_qty)->toBe('10.0000');

    // 2. Staff records physical count = 8 (difference = -2)
    $this->actingAs($whStaff)
        ->putJson("/inventory/opnames/{$opname->id}/counts", [
            'counts' => [[
                'item_id' => $opname->items->first()->id,
                'physical_qty' => '8',
                'notes' => '2 pcs rusak',
            ]],
        ])
        ->assertOk();

    expect((string) $opname->items()->first()->difference_qty)->toBe('-2.0000');

    // 3. Staff submits opname (and cannot approve it themselves!)
    $this->actingAs($whStaff)->postJson("/inventory/opnames/{$opname->id}/submit")->assertOk();
    $this->actingAs($whStaff)->postJson("/inventory/opnames/{$opname->id}/approve")->assertForbidden();

    // 4. Branch manager approves opname -> creates APPROVED adjustment, stock balance STILL 10 before posting!
    $approveRes = $this->actingAs($manager)
        ->postJson("/inventory/opnames/{$opname->id}/approve")
        ->assertOk();

    expect($opname->refresh()->status)->toBe(StockOpnameStatus::COMPLETED);

    $adjustmentId = (int) $approveRes->json('data.adjustment.id');
    $adjustment = StockAdjustment::query()->findOrFail($adjustmentId);
    expect($adjustment->status)->toBe(StockAdjustmentStatus::APPROVED);

    $balance = StockBalance::query()->where('warehouse_id', $wh->id)->where('product_variant_id', $variant->id)->firstOrFail();
    expect((string) $balance->quantity)->toBe('10.0000');

    // 5. Separate posting action adjusts stock to 8 and reconciles cleanly with ledger
    $this->actingAs($manager)
        ->postJson("/inventory/adjustments/{$adjustment->id}/post")
        ->assertOk();

    expect($adjustment->refresh()->status)->toBe(StockAdjustmentStatus::POSTED)
        ->and($balance->refresh()->quantity)->toBe('8.0000')
        ->and(app(StockLedgerService::class)->reconcileWarehouseVariant($wh, $variant)['matched'])->toBeTrue();
});
