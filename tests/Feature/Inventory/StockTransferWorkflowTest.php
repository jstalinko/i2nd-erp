<?php

use App\Enums\SerialStatus;
use App\Enums\StockMovementType;
use App\Enums\StockTransferStatus;
use App\Enums\WarehouseType;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\ProductVariant;
use App\Models\StockBalance;
use App\Models\StockTransfer;
use App\Models\StockTransferDiscrepancy;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserBranchAccess;
use App\Models\Warehouse;
use App\Services\Identity\RbacCatalogService;
use App\Services\Inventory\StockLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('inter-branch transfer enforces maker-checker approval creates transit stock supports partial receipt discrepancy approval and full imei traceability', function () {
    $company = Company::factory()->create();
    $roles = app(RbacCatalogService::class)->seedDefaultRolesForCompany($company)->keyBy('code');

    $branchA = Branch::factory()->create(['company_id' => $company->id, 'code' => 'BR-A']);
    $branchB = Branch::factory()->create(['company_id' => $company->id, 'code' => 'BR-B']);

    $whSource = Warehouse::factory()->ofType(WarehouseType::MAIN)->create(['branch_id' => $branchA->id, 'code' => 'MAIN-A']);
    $whTransit = Warehouse::factory()->ofType(WarehouseType::TRANSIT)->create(['branch_id' => $branchA->id, 'code' => 'TRN-A']);
    $whDest = Warehouse::factory()->ofType(WarehouseType::STORE)->create(['branch_id' => $branchB->id, 'code' => 'STORE-B']);

    $owner = User::factory()->withGlobalRole($roles->get('OWNER'))->create();

    $staffA = User::factory()->forCompany($company)->create();
    UserBranchAccess::query()->create([
        'user_id' => $staffA->id,
        'branch_id' => $branchA->id,
        'role_id' => $roles->get('WAREHOUSE_STAFF')->id,
        'is_default' => true,
        'is_active' => true,
    ]);

    $managerA = User::factory()->forCompany($company)->create();
    UserBranchAccess::query()->create([
        'user_id' => $managerA->id,
        'branch_id' => $branchA->id,
        'role_id' => $roles->get('BRANCH_MANAGER')->id,
        'is_default' => true,
        'is_active' => true,
    ]);

    $staffB = User::factory()->forCompany($company)->create();
    UserBranchAccess::query()->create([
        'user_id' => $staffB->id,
        'branch_id' => $branchB->id,
        'role_id' => $roles->get('WAREHOUSE_STAFF')->id,
        'is_default' => true,
        'is_active' => true,
    ]);

    $managerB = User::factory()->forCompany($company)->create();
    UserBranchAccess::query()->create([
        'user_id' => $managerB->id,
        'branch_id' => $branchB->id,
        'role_id' => $roles->get('BRANCH_MANAGER')->id,
        'is_default' => true,
        'is_active' => true,
    ]);

    $cat = Category::factory()->create(['company_id' => $company->id]);
    $unit = Unit::factory()->create(['company_id' => $company->id, 'precision' => 0]);

    $hpProduct = Product::factory()->serialized()->create(['company_id' => $company->id, 'category_id' => $cat->id, 'brand_id' => null]);
    $hpVariant = ProductVariant::factory()->create(['product_id' => $hpProduct->id, 'unit_id' => $unit->id]);

    $accProduct = Product::factory()->quantity()->create(['company_id' => $company->id, 'category_id' => $cat->id, 'brand_id' => null]);
    $accVariant = ProductVariant::factory()->create(['product_id' => $accProduct->id, 'unit_id' => $unit->id]);

    // Seed initial stock at Source Warehouse (Branch A): 2 HP + 10 Accessories
    app(StockLedgerService::class)->postMovement($company, $branchA, $owner, StockMovementType::RECEIPT, [
        [
            'product_variant_id' => $hpVariant->id,
            'to_warehouse_id' => $whSource->id,
            'quantity' => '2',
            'unit_cost' => '9500000.00',
            'new_serials' => [
                ['imei1' => '357000000000001'],
                ['imei1' => '357000000000002'],
            ],
        ],
        [
            'product_variant_id' => $accVariant->id,
            'to_warehouse_id' => $whSource->id,
            'quantity' => '10',
            'unit_cost' => '40000.00',
        ],
    ]);

    $serial1 = ProductSerial::query()->where('imei1', '357000000000001')->firstOrFail();
    $serial2 = ProductSerial::query()->where('imei1', '357000000000002')->firstOrFail();

    // 1. Branch A warehouse staff creates DRAFT transfer (2 HP + 5 Accessories)
    $createRes = $this->actingAs($staffA)
        ->postJson('/inventory/transfers', [
            'source_warehouse_id' => $whSource->id,
            'destination_warehouse_id' => $whDest->id,
            'notes' => 'Restock cabang B',
            'items' => [
                [
                    'product_variant_id' => $hpVariant->id,
                    'quantity' => '2',
                    'serial_ids' => [$serial1->id, $serial2->id],
                ],
                [
                    'product_variant_id' => $accVariant->id,
                    'quantity' => '5',
                ],
            ],
        ])
        ->assertCreated();

    $transfer = StockTransfer::query()->with('items')->findOrFail((int) $createRes->json('data.id'));
    $hpItem = $transfer->items->firstWhere('product_variant_id', $hpVariant->id);
    $accItem = $transfer->items->firstWhere('product_variant_id', $accVariant->id);

    expect($transfer->status)->toBe(StockTransferStatus::DRAFT);

    // 2. Submit for approval; cannot ship before approval
    $this->actingAs($staffA)->postJson("/inventory/transfers/{$transfer->id}/submit")->assertOk();
    $this->actingAs($staffA)->postJson("/inventory/transfers/{$transfer->id}/ship")->assertUnprocessable();

    // StaffA lacks transfer.approve -> 403
    $this->actingAs($staffA)->postJson("/inventory/transfers/{$transfer->id}/approve")->assertForbidden();

    // Manager A approves (separate user -> maker-checker satisfied)
    $this->actingAs($managerA)->postJson("/inventory/transfers/{$transfer->id}/approve")->assertOk();
    expect($transfer->refresh()->status)->toBe(StockTransferStatus::APPROVED);

    // 3. Ship transfer: deducts source, adds to transit, serials move to IN_TRANSIT at transit warehouse
    $this->actingAs($staffA)->postJson("/inventory/transfers/{$transfer->id}/ship")->assertOk();

    $transfer->refresh();
    expect($transfer->status)->toBe(StockTransferStatus::IN_TRANSIT)
        ->and((int) $transfer->transit_warehouse_id)->toBe((int) $whTransit->id);

    // Source reduced, Transit populated
    expect((string) StockBalance::query()->where('warehouse_id', $whSource->id)->where('product_variant_id', $hpVariant->id)->value('quantity'))->toBe('0.0000')
        ->and((string) StockBalance::query()->where('warehouse_id', $whSource->id)->where('product_variant_id', $accVariant->id)->value('quantity'))->toBe('5.0000')
        ->and((string) StockBalance::query()->where('warehouse_id', $whTransit->id)->where('product_variant_id', $hpVariant->id)->value('quantity'))->toBe('2.0000')
        ->and((string) StockBalance::query()->where('warehouse_id', $whTransit->id)->where('product_variant_id', $accVariant->id)->value('quantity'))->toBe('5.0000');

    // IMEI traceability during transit
    expect($serial1->refresh()->status)->toBe(SerialStatus::IN_TRANSIT)
        ->and((int) $serial1->warehouse_id)->toBe((int) $whTransit->id)
        ->and($serial2->refresh()->status)->toBe(SerialStatus::IN_TRANSIT);

    // Shipped transfer cannot be deleted!
    expect(fn () => $transfer->delete())->toThrow(DomainException::class);

    // 4. Partial receipt at Branch B: receive serial1 (1 HP) + 3 Accessories
    $this->actingAs($staffB)
        ->postJson("/inventory/transfers/{$transfer->id}/receive", [
            'items' => [
                [
                    'stock_transfer_item_id' => $hpItem->id,
                    'quantity' => '1',
                    'serial_ids' => [$serial1->id],
                ],
                [
                    'stock_transfer_item_id' => $accItem->id,
                    'quantity' => '3',
                ],
            ],
        ])
        ->assertOk();

    expect($transfer->refresh()->status)->toBe(StockTransferStatus::PARTIALLY_RECEIVED)
        ->and($serial1->refresh()->status)->toBe(SerialStatus::AVAILABLE)
        ->and((int) $serial1->warehouse_id)->toBe((int) $whDest->id)
        ->and((string) StockBalance::query()->where('warehouse_id', $whDest->id)->where('product_variant_id', $hpVariant->id)->value('quantity'))->toBe('1.0000')
        ->and((string) StockBalance::query()->where('warehouse_id', $whDest->id)->where('product_variant_id', $accVariant->id)->value('quantity'))->toBe('3.0000')
        ->and((string) StockBalance::query()->where('warehouse_id', $whTransit->id)->where('product_variant_id', $accVariant->id)->value('quantity'))->toBe('2.0000');

    // 5. Remaining 2 accessories received; serial2 reported DAMAGED in transit!
    $this->actingAs($staffB)
        ->postJson("/inventory/transfers/{$transfer->id}/receive", [
            'items' => [
                ['stock_transfer_item_id' => $accItem->id, 'quantity' => '2'],
            ],
        ])
        ->assertOk();

    $discRes = $this->actingAs($staffB)
        ->postJson("/inventory/transfers/{$transfer->id}/discrepancies", [
            'stock_transfer_item_id' => $hpItem->id,
            'discrepancy_type' => StockTransferDiscrepancy::TYPE_DAMAGED,
            'quantity' => '1',
            'product_serial_id' => $serial2->id,
            'notes' => 'Layar pecah saat pengiriman kurir',
        ])
        ->assertCreated();

    $discId = (int) $discRes->json('data.id');

    // Manager B approves discrepancy -> transit stock written off, serial2 -> WRITTEN_OFF, transfer closes to RECEIVED!
    $this->actingAs($managerB)
        ->postJson("/inventory/transfers/{$transfer->id}/discrepancies/{$discId}/approve")
        ->assertOk();

    expect($transfer->refresh()->status)->toBe(StockTransferStatus::RECEIVED)
        ->and($serial2->refresh()->status)->toBe(SerialStatus::WRITTEN_OFF)
        ->and((string) StockBalance::query()->where('warehouse_id', $whTransit->id)->where('product_variant_id', $hpVariant->id)->value('quantity'))->toBe('0.0000')
        ->and((string) StockBalance::query()->where('warehouse_id', $whTransit->id)->where('product_variant_id', $accVariant->id)->value('quantity'))->toBe('0.0000');

    // Verify full ledger reconciliation across source, transit, and destination!
    $ledger = app(StockLedgerService::class);
    expect($ledger->reconcileWarehouseVariant($whSource, $accVariant)['matched'])->toBeTrue()
        ->and($ledger->reconcileWarehouseVariant($whTransit, $accVariant)['matched'])->toBeTrue()
        ->and($ledger->reconcileWarehouseVariant($whDest, $accVariant)['matched'])->toBeTrue();
});
