<?php

use App\Enums\PurchaseOrderStatus;
use App\Enums\SerialStatus;
use App\Enums\WarehouseType;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Company;
use App\Models\GoodsReceipt;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\StockBalance;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Identity\RbacCatalogService;
use App\Services\Inventory\StockLedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('po approval does not add stock while partial and full goods receipts update stock outstanding payable and reject duplicate imei', function () {
    $company = Company::factory()->create();
    $roles = app(RbacCatalogService::class)->seedDefaultRolesForCompany($company)->keyBy('code');
    $purchasing = User::factory()->withGlobalRole($roles->get('PURCHASING'))->create();

    $branch = Branch::factory()->create(['company_id' => $company->id, 'code' => 'CB-01']);
    $wh = Warehouse::factory()->ofType(WarehouseType::MAIN)->create(['branch_id' => $branch->id, 'code' => 'MAIN-01']);
    $supplier = Supplier::factory()->create(['company_id' => $company->id, 'payment_terms_days' => 30]);

    $cat = Category::factory()->create(['company_id' => $company->id]);
    $unit = Unit::factory()->create(['company_id' => $company->id, 'precision' => 0]);

    $hpProduct = Product::factory()->serialized()->create(['company_id' => $company->id, 'category_id' => $cat->id, 'brand_id' => null]);
    $hpVariant = ProductVariant::factory()->create(['product_id' => $hpProduct->id, 'unit_id' => $unit->id]);

    $accProduct = Product::factory()->quantity()->create(['company_id' => $company->id, 'category_id' => $cat->id, 'brand_id' => null]);
    $accVariant = ProductVariant::factory()->create(['product_id' => $accProduct->id, 'unit_id' => $unit->id]);

    // 1. Create Draft PO: 2 serialized HP @ 10,000,000 + 10 quantity accessories @ 100,000
    $poRes = $this->actingAs($purchasing)
        ->postJson('/purchasing/orders', [
            'branch_id' => $branch->id,
            'warehouse_id' => $wh->id,
            'supplier_id' => $supplier->id,
            'order_date' => '2026-12-17',
            'items' => [
                ['product_variant_id' => $hpVariant->id, 'quantity' => '2', 'unit_price' => '10000000.00'],
                ['product_variant_id' => $accVariant->id, 'quantity' => '10', 'unit_price' => '100000.00'],
            ],
        ])
        ->assertCreated();

    $po = PurchaseOrder::query()->with('items')->findOrFail((int) $poRes->json('data.id'));
    expect($po->status)->toBe(PurchaseOrderStatus::DRAFT)
        ->and((string) $po->grand_total)->toBe('21000000.00');

    // Submit & Approve PO
    $this->actingAs($purchasing)->postJson("/purchasing/orders/{$po->id}/submit")->assertOk();
    $this->actingAs($purchasing)->postJson("/purchasing/orders/{$po->id}/approve")->assertOk();

    // AC #2: PO approved does NOT automatically add stock!
    expect($po->refresh()->status)->toBe(PurchaseOrderStatus::APPROVED)
        ->and(StockBalance::query()->count())->toBe(0)
        ->and(ProductSerial::query()->count())->toBe(0);

    $hpPoItem = $po->items->firstWhere('product_variant_id', $hpVariant->id);
    $accPoItem = $po->items->firstWhere('product_variant_id', $accVariant->id);

    // 2. Partial Goods Receipt #1: receive 1 HP + 6 accessories
    $gr1Res = $this->actingAs($purchasing)
        ->postJson("/purchasing/orders/{$po->id}/receipts", [
            'items' => [
                [
                    'purchase_order_item_id' => $hpPoItem->id,
                    'qty_received' => '1',
                    'new_serials' => [['imei1' => '351234567890001']],
                ],
                [
                    'purchase_order_item_id' => $accPoItem->id,
                    'qty_received' => '6',
                ],
            ],
        ])
        ->assertCreated();

    expect($po->refresh()->status)->toBe(PurchaseOrderStatus::PARTIALLY_RECEIVED)
        ->and($hpPoItem->refresh()->outstandingQuantity())->toBe('1.0000')
        ->and($accPoItem->refresh()->outstandingQuantity())->toBe('4.0000');

    // Verify stock added & supplier payable created
    $gr1 = GoodsReceipt::query()->with('supplierInvoice')->findOrFail((int) $gr1Res->json('data.id'));
    expect((string) $gr1->total_cost)->toBe('10600000.00')
        ->and((string) $gr1->supplierInvoice->total)->toBe('10600000.00')
        ->and(StockBalance::query()->where('warehouse_id', $wh->id)->where('product_variant_id', $hpVariant->id)->first()->quantity)->toBe('1.0000')
        ->and(StockBalance::query()->where('warehouse_id', $wh->id)->where('product_variant_id', $accVariant->id)->first()->quantity)->toBe('6.0000');

    // AC #5: Duplicate IMEI rejected on second receipt!
    $this->actingAs($purchasing)
        ->postJson("/purchasing/orders/{$po->id}/receipts", [
            'items' => [[
                'purchase_order_item_id' => $hpPoItem->id,
                'qty_received' => '1',
                'new_serials' => [['imei1' => '351234567890001']],
            ]],
        ])
        ->assertUnprocessable();

    // Over-receipt without allow_over_receipt rejected
    $this->actingAs($purchasing)
        ->postJson("/purchasing/orders/{$po->id}/receipts", [
            'items' => [[
                'purchase_order_item_id' => $accPoItem->id,
                'qty_received' => '5',
            ]],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('items.0.qty_received');

    // 3. Partial Goods Receipt #2 completes the PO: receive remaining 1 HP + 4 accessories
    $this->actingAs($purchasing)
        ->postJson("/purchasing/orders/{$po->id}/receipts", [
            'items' => [
                [
                    'purchase_order_item_id' => $hpPoItem->id,
                    'qty_received' => '1',
                    'new_serials' => [['imei1' => '351234567890002']],
                ],
                [
                    'purchase_order_item_id' => $accPoItem->id,
                    'qty_received' => '4',
                ],
            ],
        ])
        ->assertCreated();

    expect($po->refresh()->status)->toBe(PurchaseOrderStatus::RECEIVED)
        ->and($hpPoItem->refresh()->outstandingQuantity())->toBe('0.0000')
        ->and($accPoItem->refresh()->outstandingQuantity())->toBe('0.0000')
        ->and(app(StockLedgerService::class)->reconcileWarehouseVariant($wh, $hpVariant)['matched'])->toBeTrue()
        ->and(app(StockLedgerService::class)->reconcileWarehouseVariant($wh, $accVariant)['matched'])->toBeTrue();
});

test('purchase return reduces stock and supplier payable and cannot exceed received unreturned quantity', function () {
    $company = Company::factory()->create();
    $roles = app(RbacCatalogService::class)->seedDefaultRolesForCompany($company)->keyBy('code');
    $purchasing = User::factory()->withGlobalRole($roles->get('PURCHASING'))->create();

    $branch = Branch::factory()->create(['company_id' => $company->id]);
    $wh = Warehouse::factory()->ofType(WarehouseType::MAIN)->create(['branch_id' => $branch->id]);
    $supplier = Supplier::factory()->create(['company_id' => $company->id]);

    $cat = Category::factory()->create(['company_id' => $company->id]);
    $unit = Unit::factory()->create(['company_id' => $company->id, 'precision' => 0]);

    $hpProduct = Product::factory()->serialized()->create(['company_id' => $company->id, 'category_id' => $cat->id, 'brand_id' => null]);
    $hpVariant = ProductVariant::factory()->create(['product_id' => $hpProduct->id, 'unit_id' => $unit->id]);
    $accProduct = Product::factory()->quantity()->create(['company_id' => $company->id, 'category_id' => $cat->id, 'brand_id' => null]);
    $accVariant = ProductVariant::factory()->create(['product_id' => $accProduct->id, 'unit_id' => $unit->id]);

    $poRes = $this->actingAs($purchasing)->postJson('/purchasing/orders', [
        'branch_id' => $branch->id,
        'warehouse_id' => $wh->id,
        'supplier_id' => $supplier->id,
        'order_date' => '2026-12-17',
        'items' => [
            ['product_variant_id' => $hpVariant->id, 'quantity' => '1', 'unit_price' => '5000000.00'],
            ['product_variant_id' => $accVariant->id, 'quantity' => '5', 'unit_price' => '100000.00'],
        ],
    ])->assertCreated();

    $po = PurchaseOrder::query()->with('items')->findOrFail((int) $poRes->json('data.id'));
    $this->actingAs($purchasing)->postJson("/purchasing/orders/{$po->id}/submit")->assertOk();
    $this->actingAs($purchasing)->postJson("/purchasing/orders/{$po->id}/approve")->assertOk();

    $grRes = $this->actingAs($purchasing)->postJson("/purchasing/orders/{$po->id}/receipts", [
        'items' => [
            [
                'purchase_order_item_id' => $po->items->firstWhere('product_variant_id', $hpVariant->id)->id,
                'qty_received' => '1',
                'new_serials' => [['imei1' => '355555555555551']],
            ],
            [
                'purchase_order_item_id' => $po->items->firstWhere('product_variant_id', $accVariant->id)->id,
                'qty_received' => '5',
            ],
        ],
    ])->assertCreated();

    $gr = GoodsReceipt::query()->with(['items.serials', 'supplierInvoice'])->findOrFail((int) $grRes->json('data.id'));
    $grHpItem = $gr->items->firstWhere('product_variant_id', $hpVariant->id);
    $grAccItem = $gr->items->firstWhere('product_variant_id', $accVariant->id);
    $serial = $grHpItem->serials->firstOrFail();

    // Return 1 HP + 2 accessories -> total credit note = 5,200,000.00
    $this->actingAs($purchasing)
        ->postJson("/purchasing/receipts/{$gr->id}/returns", [
            'reason' => 'Unit cacat layar & 2 aksesoris sobek',
            'items' => [
                ['goods_receipt_item_id' => $grHpItem->id, 'quantity' => '1', 'serial_ids' => [$serial->id]],
                ['goods_receipt_item_id' => $grAccItem->id, 'quantity' => '2'],
            ],
        ])
        ->assertCreated();

    expect($serial->refresh()->status)->toBe(SerialStatus::WRITTEN_OFF)
        ->and($serial->warehouse_id)->toBeNull()
        ->and(StockBalance::query()->where('warehouse_id', $wh->id)->where('product_variant_id', $accVariant->id)->first()->quantity)->toBe('3.0000')
        ->and((string) $gr->supplierInvoice->refresh()->credit_note_total)->toBe('5200000.00')
        ->and($gr->supplierInvoice->outstandingBalance())->toBe('300000.00');

    // Trying to return 4 more accessories when only 3 remain MUST fail!
    $this->actingAs($purchasing)
        ->postJson("/purchasing/receipts/{$gr->id}/returns", [
            'reason' => 'Over return',
            'items' => [
                ['goods_receipt_item_id' => $grAccItem->id, 'quantity' => '4'],
            ],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('items.0.quantity');
});
