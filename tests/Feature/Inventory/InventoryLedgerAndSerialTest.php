<?php

use App\Enums\SerialStatus;
use App\Enums\StockMovementType;
use App\Enums\WarehouseType;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\ProductVariant;
use App\Models\StockBalance;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Identity\RbacCatalogService;
use App\Services\Inventory\StockLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

test('serialized receipt creates unique serials enforces cross-column imei uniqueness and prevents selling sold unit twice', function () {
    $company = Company::factory()->create();
    $roles = app(RbacCatalogService::class)->seedDefaultRolesForCompany($company)->keyBy('code');
    $owner = User::factory()->withGlobalRole($roles->get('OWNER'))->create();

    $branch = Branch::factory()->create(['company_id' => $company->id, 'code' => 'CB-01']);
    $storeWh = Warehouse::factory()->ofType(WarehouseType::STORE)->create(['branch_id' => $branch->id, 'code' => 'STORE-01']);
    $cat = Category::factory()->create(['company_id' => $company->id]);
    $unit = Unit::factory()->create(['company_id' => $company->id, 'abbreviation' => 'UNIT', 'precision' => 0]);

    $product = Product::factory()->serialized()->create([
        'company_id' => $company->id,
        'category_id' => $cat->id,
        'brand_id' => null,
    ]);
    $variant = ProductVariant::factory()->create(['product_id' => $product->id, 'unit_id' => $unit->id]);

    $ledger = app(StockLedgerService::class);

    // 1. Receipt 2 serialized units
    $receipt = $ledger->postMovement(
        company: $company,
        branch: $branch,
        actor: $owner,
        type: StockMovementType::RECEIPT,
        items: [[
            'product_variant_id' => $variant->id,
            'to_warehouse_id' => $storeWh->id,
            'quantity' => '2',
            'unit_cost' => '15000000.00',
            'new_serials' => [
                ['imei1' => '351111111111111', 'imei2' => '351111111111112', 'serial_number' => 'SN-001', 'unit_cost' => '15000000.00'],
                ['imei1' => '351111111111113', 'serial_number' => 'SN-002', 'unit_cost' => '15200000.00'],
            ],
        ]],
        referenceType: 'TEST_GR',
        referenceId: 1,
    );

    expect($receipt->isPosted())->toBeTrue()
        ->and(ProductSerial::query()->count())->toBe(2);

    $balance = StockBalance::query()->where('warehouse_id', $storeWh->id)->where('product_variant_id', $variant->id)->firstOrFail();
    expect((string) $balance->quantity)->toBe('2.0000');

    // 2. Cross-column IMEI collision: trying to insert imei2 of row 1 as imei1 of a new row must be rejected!
    expect(fn () => $ledger->postMovement(
        company: $company,
        branch: $branch,
        actor: $owner,
        type: StockMovementType::RECEIPT,
        items: [[
            'product_variant_id' => $variant->id,
            'to_warehouse_id' => $storeWh->id,
            'quantity' => '1',
            'unit_cost' => '15000000.00',
            'new_serials' => [
                ['imei1' => '351111111111112'],
            ],
        ]],
    ))->toThrow(ValidationException::class);

    // 3. Mismatched serial count vs quantity rejected
    expect(fn () => $ledger->postMovement(
        company: $company,
        branch: $branch,
        actor: $owner,
        type: StockMovementType::RECEIPT,
        items: [[
            'product_variant_id' => $variant->id,
            'to_warehouse_id' => $storeWh->id,
            'quantity' => '2',
            'new_serials' => [
                ['imei1' => '359999999999999'],
            ],
        ]],
    ))->toThrow(ValidationException::class);

    // 4. Sell 1 serial unit -> status becomes SOLD, warehouse_id becomes null, balance drops to 1
    $serial1 = ProductSerial::query()->where('imei1', '351111111111111')->firstOrFail();

    $sale = $ledger->postMovement(
        company: $company,
        branch: $branch,
        actor: $owner,
        type: StockMovementType::SALE,
        items: [[
            'product_variant_id' => $variant->id,
            'from_warehouse_id' => $storeWh->id,
            'quantity' => '1',
            'serial_ids' => [$serial1->id],
        ]],
        referenceType: 'TEST_SALE',
        referenceId: 10,
    );

    expect($serial1->refresh()->status)->toBe(SerialStatus::SOLD)
        ->and($serial1->warehouse_id)->toBeNull()
        ->and($balance->refresh()->quantity)->toBe('1.0000');

    // 5. Selling SOLD serial again without valid return flow MUST fail
    expect(fn () => $ledger->postMovement(
        company: $company,
        branch: $branch,
        actor: $owner,
        type: StockMovementType::SALE,
        items: [[
            'product_variant_id' => $variant->id,
            'from_warehouse_id' => $storeWh->id,
            'quantity' => '1',
            'serial_ids' => [$serial1->id],
        ]],
    ))->toThrow(ValidationException::class);

    // 6. Reconcile balance against immutable ledger
    $reconcile = $ledger->reconcileWarehouseVariant($storeWh, $variant);
    expect($reconcile['matched'])->toBeTrue()
        ->and($reconcile['balance_qty'])->toBe('1.0000')
        ->and($reconcile['ledger_qty'])->toBe('1.0000')
        ->and($reconcile['variance'])->toBe('0.0000');

    // 7. Posted movement is immutable (cannot be updated or deleted directly)
    expect(fn () => $sale->update(['notes' => 'Tampered']))->toThrow(DomainException::class);
    expect(fn () => $sale->delete())->toThrow(DomainException::class);

    // 8. Reversing sale restores serial to AVAILABLE in warehouse and balance back to 2.0000
    $reversal = $ledger->reverseMovement($sale, $owner, 'Salah input unit');
    expect($reversal->movement_type)->toBe(StockMovementType::REVERSAL)
        ->and($serial1->refresh()->status)->toBe(SerialStatus::AVAILABLE)
        ->and($serial1->warehouse_id)->toBe($storeWh->id)
        ->and($balance->refresh()->quantity)->toBe('2.0000');

    $reconcileAfterReversal = $ledger->reconcileWarehouseVariant($storeWh, $variant);
    expect($reconcileAfterReversal['matched'])->toBeTrue()
        ->and($reconcileAfterReversal['balance_qty'])->toBe('2.0000');

    // Reversing a second time is rejected
    expect(fn () => $ledger->reverseMovement($sale, $owner, 'Double reverse'))
        ->toThrow(ValidationException::class);
});

test('quantity receipt computes moving weighted average cost and prevents overselling', function () {
    $company = Company::factory()->create();
    $roles = app(RbacCatalogService::class)->seedDefaultRolesForCompany($company)->keyBy('code');
    $owner = User::factory()->withGlobalRole($roles->get('OWNER'))->create();

    $branch = Branch::factory()->create(['company_id' => $company->id]);
    $wh = Warehouse::factory()->ofType(WarehouseType::STORE)->create(['branch_id' => $branch->id]);
    $cat = Category::factory()->create(['company_id' => $company->id]);
    $unit = Unit::factory()->create(['company_id' => $company->id, 'abbreviation' => 'PCS', 'precision' => 0]);

    $product = Product::factory()->quantity()->create([
        'company_id' => $company->id,
        'category_id' => $cat->id,
        'brand_id' => null,
    ]);
    $variant = ProductVariant::factory()->create(['product_id' => $product->id, 'unit_id' => $unit->id]);

    $ledger = app(StockLedgerService::class);

    // Receipt 10 pcs @ 100,000
    $ledger->postMovement($company, $branch, $owner, StockMovementType::RECEIPT, [[
        'product_variant_id' => $variant->id,
        'to_warehouse_id' => $wh->id,
        'quantity' => '10',
        'unit_cost' => '100000.00',
    ]]);

    // Receipt 10 pcs @ 120,000 -> Moving Weighted Average = 110,000.00
    $ledger->postMovement($company, $branch, $owner, StockMovementType::RECEIPT, [[
        'product_variant_id' => $variant->id,
        'to_warehouse_id' => $wh->id,
        'quantity' => '10',
        'unit_cost' => '120000.00',
    ]]);

    $balance = StockBalance::query()->where('warehouse_id', $wh->id)->where('product_variant_id', $variant->id)->firstOrFail();
    expect((string) $balance->quantity)->toBe('20.0000')
        ->and((string) $balance->avg_unit_cost)->toBe('110000.00');

    // Attempt to sell 25 pcs -> rejected (no negative stock)
    expect(fn () => $ledger->postMovement($company, $branch, $owner, StockMovementType::SALE, [[
        'product_variant_id' => $variant->id,
        'from_warehouse_id' => $wh->id,
        'quantity' => '25',
    ]]))->toThrow(ValidationException::class);

    // Sell 8 pcs -> balance 12
    $ledger->postMovement($company, $branch, $owner, StockMovementType::SALE, [[
        'product_variant_id' => $variant->id,
        'from_warehouse_id' => $wh->id,
        'quantity' => '8',
    ]]);

    expect($balance->refresh()->quantity)->toBe('12.0000')
        ->and($ledger->reconcileWarehouseVariant($wh, $variant)['matched'])->toBeTrue();
});
