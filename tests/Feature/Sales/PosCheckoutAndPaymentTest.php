<?php

use App\Enums\SerialStatus;
use App\Enums\StockMovementType;
use App\Enums\WarehouseType;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerReceivable;
use App\Models\FinancialTransaction;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\ProductSerial;
use App\Models\ProductVariant;
use App\Models\Sale;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserBranchAccess;
use App\Models\Warehouse;
use App\Services\Finance\CoreFinanceBootstrapService;
use App\Services\Identity\RbacCatalogService;
use App\Services\Inventory\StockLedgerService;
use App\Services\Inventory\StockReservationService;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function setupPosFixture(): array
{
    $company = Company::factory()->create();
    $roles = app(RbacCatalogService::class)->seedDefaultRolesForCompany($company)->keyBy('code');
    $finance = app(CoreFinanceBootstrapService::class)->ensureForCompany($company);

    $branch = Branch::factory()->create(['company_id' => $company->id, 'code' => 'CB-01']);
    $storeWh = Warehouse::factory()->ofType(WarehouseType::STORE)->create(['branch_id' => $branch->id, 'code' => 'STORE-01']);
    $otherWh = Warehouse::factory()->ofType(WarehouseType::MAIN)->create(['branch_id' => $branch->id, 'code' => 'MAIN-01']);

    $owner = User::factory()->withGlobalRole($roles->get('OWNER'))->create();

    $cashier = User::factory()->forCompany($company)->create();
    UserBranchAccess::query()->create([
        'user_id' => $cashier->id,
        'branch_id' => $branch->id,
        'role_id' => $roles->get('CASHIER')->id,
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

    $cat = Category::factory()->create(['company_id' => $company->id]);
    $unit = Unit::factory()->create(['company_id' => $company->id, 'precision' => 0]);

    $hpProduct = Product::factory()->serialized()->create(['company_id' => $company->id, 'category_id' => $cat->id, 'brand_id' => null]);
    $hpVariant = ProductVariant::factory()->create([
        'product_id' => $hpProduct->id,
        'unit_id' => $unit->id,
        'sku' => 'IP15-128-BLK',
        'default_selling_price' => '12000000.00',
    ]);

    $accProduct = Product::factory()->quantity()->create(['company_id' => $company->id, 'category_id' => $cat->id, 'brand_id' => null]);
    $accVariant = ProductVariant::factory()->create([
        'product_id' => $accProduct->id,
        'unit_id' => $unit->id,
        'sku' => 'CASE-IP15-CLR',
        'default_selling_price' => '150000.00',
    ]);
    ProductBarcode::query()->create([
        'company_id' => $company->id,
        'product_variant_id' => $accVariant->id,
        'barcode' => '8991234567890',
        'is_primary' => true,
    ]);

    $ledger = app(StockLedgerService::class);
    $ledger->postMovement($company, $branch, $owner, StockMovementType::RECEIPT, [
        [
            'product_variant_id' => $hpVariant->id,
            'to_warehouse_id' => $storeWh->id,
            'quantity' => '2',
            'unit_cost' => '10000000.00',
            'new_serials' => [
                ['imei1' => '351111111111111'],
                ['imei1' => '351111111111112'],
            ],
        ],
        [
            'product_variant_id' => $hpVariant->id,
            'to_warehouse_id' => $otherWh->id,
            'quantity' => '1',
            'unit_cost' => '10000000.00',
            'new_serials' => [
                ['imei1' => '351111111111119'],
            ],
        ],
        [
            'product_variant_id' => $accVariant->id,
            'to_warehouse_id' => $storeWh->id,
            'quantity' => '10',
            'unit_cost' => '80000.00',
        ],
    ]);

    $serial1 = ProductSerial::query()->where('imei1', '351111111111111')->firstOrFail();
    $serial2 = ProductSerial::query()->where('imei1', '351111111111112')->firstOrFail();
    $serialOtherWh = ProductSerial::query()->where('imei1', '351111111111119')->firstOrFail();

    return compact(
        'company',
        'roles',
        'finance',
        'branch',
        'storeWh',
        'otherWh',
        'owner',
        'cashier',
        'manager',
        'hpVariant',
        'accVariant',
        'serial1',
        'serial2',
        'serialOtherWh',
    );
}

test('cashier sells serialized imei and quantity items with split payment deducting stock and posting balanced journal', function () {
    $fx = setupPosFixture();
    $customer = Customer::factory()->create(['company_id' => $fx['company']->id, 'name' => 'Budi Santoso']);

    // 1. Scan IMEI and barcode via POS scan endpoint
    $this->actingAs($fx['cashier'])
        ->getJson("/sales/pos/scan?warehouse_id={$fx['storeWh']->id}&code=351111111111111")
        ->assertOk()
        ->assertJsonPath('kind', 'serial')
        ->assertJsonPath('serial.id', $fx['serial1']->id);

    $this->actingAs($fx['cashier'])
        ->getJson("/sales/pos/scan?warehouse_id={$fx['storeWh']->id}&code=8991234567890")
        ->assertOk()
        ->assertJsonPath('kind', 'variant')
        ->assertJsonPath('variant.id', $fx['accVariant']->id);

    // 2. Checkout with Split Payment: 1 HP (12,000,000) + 2 Cases (300,000) = 12,300,000
    // Paid: QRIS 10,000,000 + Cash 2,500,000 = 12,500,000 -> change 200,000
    $qris = $fx['finance']['payment_methods']['QRIS'];
    $cash = $fx['finance']['payment_methods']['CASH'];

    $res = $this->actingAs($fx['cashier'])
        ->postJson('/sales/pos/checkout', [
            'branch_id' => $fx['branch']->id,
            'warehouse_id' => $fx['storeWh']->id,
            'customer_id' => $customer->id,
            'idempotency_key' => 'pos-checkout-key-001',
            'items' => [
                [
                    'product_variant_id' => $fx['hpVariant']->id,
                    'quantity' => '1',
                    'unit_price' => '12000000.00',
                    'serial_ids' => [$fx['serial1']->id],
                ],
                [
                    'product_variant_id' => $fx['accVariant']->id,
                    'quantity' => '2',
                    'unit_price' => '150000.00',
                ],
            ],
            'payments' => [
                ['payment_method_id' => $qris->id, 'amount' => '10000000.00'],
                ['payment_method_id' => $cash->id, 'amount' => '2500000.00'],
            ],
        ])
        ->assertCreated()
        ->assertJsonPath('idempotent_replay', false);

    $sale = Sale::query()
        ->with(['items', 'paymentAllocations.payment', 'journal.lines'])
        ->findOrFail((int) $res->json('data.id'));

    // Totals & Change
    expect($sale->status)->toBe(Sale::STATUS_POSTED)
        ->and((string) $sale->grand_total)->toBe('12300000.00')
        ->and((string) $sale->paid_total)->toBe('12300000.00')
        ->and((string) $sale->change_total)->toBe('200000.00');

    // Stock deducted atomically
    expect($fx['serial1']->refresh()->status)->toBe(SerialStatus::SOLD);
    $accBalance = StockBalance::query()
        ->where('warehouse_id', $fx['storeWh']->id)
        ->where('product_variant_id', $fx['accVariant']->id)
        ->firstOrFail();
    expect((string) $accBalance->quantity)->toBe('8.0000');

    // Unit cost snapshotted on sale_items
    $hpSaleItem = $sale->items->firstWhere('product_variant_id', $fx['hpVariant']->id);
    $accSaleItem = $sale->items->firstWhere('product_variant_id', $fx['accVariant']->id);
    expect((string) $hpSaleItem->unit_cost)->toBe('10000000.00')
        ->and((string) $accSaleItem->unit_cost)->toBe('80000.00');

    // Split payments & allocations accurate (QRIS 10,000,000 + net Cash 2,300,000 = 12,300,000)
    expect($sale->paymentAllocations)->toHaveCount(2);
    $allocSum = $sale->paymentAllocations->reduce(
        static fn (BigDecimal $carry, PaymentAllocation $a): BigDecimal => $carry->plus(BigDecimal::of((string) $a->amount)),
        BigDecimal::zero()
    )->toScale(2);
    expect((string) $allocSum)->toBe('12300000.00');

    // Balanced double-entry journal (Debit == Credit):
    // Debits: QRIS 10,000,000 + Cash 2,300,000 + COGS 10,160,000 = 22,460,000
    // Credits: Revenue 12,300,000 + Inventory 10,160,000 = 22,460,000
    expect($sale->journal)->not->toBeNull();
    $debitSum = BigDecimal::zero()->toScale(2);
    $creditSum = BigDecimal::zero()->toScale(2);
    foreach ($sale->journal->lines as $line) {
        $debitSum = $debitSum->plus(BigDecimal::of((string) $line->debit))->toScale(2);
        $creditSum = $creditSum->plus(BigDecimal::of((string) $line->credit))->toScale(2);
    }
    expect((string) $debitSum)->toBe('22460000.00')
        ->and((string) $creditSum)->toBe('22460000.00');

    // Printable receipt route works
    $this->actingAs($fx['cashier'])
        ->get("/sales/{$sale->id}/receipt")
        ->assertOk();

    // 3. AC #6: Retrying with the same idempotency_key returns existing invoice without duplicates
    $replayRes = $this->actingAs($fx['cashier'])
        ->postJson('/sales/pos/checkout', [
            'branch_id' => $fx['branch']->id,
            'warehouse_id' => $fx['storeWh']->id,
            'customer_id' => $customer->id,
            'idempotency_key' => 'pos-checkout-key-001',
            'items' => [
                [
                    'product_variant_id' => $fx['hpVariant']->id,
                    'quantity' => '1',
                    'unit_price' => '12000000.00',
                    'serial_ids' => [$fx['serial1']->id],
                ],
            ],
            'payments' => [
                ['payment_method_id' => $cash->id, 'amount' => '12000000.00'],
            ],
        ])
        ->assertOk()
        ->assertJsonPath('idempotent_replay', true)
        ->assertJsonPath('data.id', $sale->id);

    expect(Sale::query()->count())->toBe(1)
        ->and(Payment::query()->count())->toBe(2)
        ->and(FinancialTransaction::query()->count())->toBe(1)
        ->and(StockMovement::query()->where('movement_type', StockMovementType::SALE->value)->count())->toBe(1);
});

test('non-available imeis (sold, reserved, wrong warehouse) are rejected on scan and checkout', function () {
    $fx = setupPosFixture();
    $cash = $fx['finance']['payment_methods']['CASH'];

    // Reserve serial2
    app(StockReservationService::class)->reserve(
        company: $fx['company'],
        branch: $fx['branch'],
        warehouse: $fx['storeWh'],
        variant: $fx['hpVariant'],
        quantity: '1',
        referenceType: 'HOLD_ORDER',
        referenceId: 1,
        actor: $fx['owner'],
        serial: $fx['serial2'],
    );

    // Reserved IMEI rejected on scan and checkout
    $this->actingAs($fx['cashier'])
        ->getJson("/sales/pos/scan?warehouse_id={$fx['storeWh']->id}&code=351111111111112")
        ->assertUnprocessable();

    $this->actingAs($fx['cashier'])
        ->postJson('/sales/pos/checkout', [
            'branch_id' => $fx['branch']->id,
            'warehouse_id' => $fx['storeWh']->id,
            'items' => [[
                'product_variant_id' => $fx['hpVariant']->id,
                'quantity' => '1',
                'unit_price' => '12000000.00',
                'serial_ids' => [$fx['serial2']->id],
            ]],
            'payments' => [['payment_method_id' => $cash->id, 'amount' => '12000000.00']],
        ])
        ->assertUnprocessable();

    // IMEI in different warehouse rejected
    $this->actingAs($fx['cashier'])
        ->postJson('/sales/pos/checkout', [
            'branch_id' => $fx['branch']->id,
            'warehouse_id' => $fx['storeWh']->id,
            'items' => [[
                'product_variant_id' => $fx['hpVariant']->id,
                'quantity' => '1',
                'unit_price' => '12000000.00',
                'serial_ids' => [$fx['serialOtherWh']->id],
            ]],
            'payments' => [['payment_method_id' => $cash->id, 'amount' => '12000000.00']],
        ])
        ->assertUnprocessable();

    // Sell serial1, then verify selling it again is rejected
    $this->actingAs($fx['cashier'])
        ->postJson('/sales/pos/checkout', [
            'branch_id' => $fx['branch']->id,
            'warehouse_id' => $fx['storeWh']->id,
            'items' => [[
                'product_variant_id' => $fx['hpVariant']->id,
                'quantity' => '1',
                'unit_price' => '12000000.00',
                'serial_ids' => [$fx['serial1']->id],
            ]],
            'payments' => [['payment_method_id' => $cash->id, 'amount' => '12000000.00']],
        ])
        ->assertCreated();

    $this->actingAs($fx['cashier'])
        ->postJson('/sales/pos/checkout', [
            'branch_id' => $fx['branch']->id,
            'warehouse_id' => $fx['storeWh']->id,
            'items' => [[
                'product_variant_id' => $fx['hpVariant']->id,
                'quantity' => '1',
                'unit_price' => '12000000.00',
                'serial_ids' => [$fx['serial1']->id],
            ]],
            'payments' => [['payment_method_id' => $cash->id, 'amount' => '12000000.00']],
        ])
        ->assertUnprocessable();
});

test('discount exceeding threshold requires manager permission and credit sale respects policy', function () {
    $fx = setupPosFixture();
    $cash = $fx['finance']['payment_methods']['CASH'];
    $customer = Customer::factory()->create(['company_id' => $fx['company']->id]);

    // Default max discount without approval is 10%. 20% discount (30,000 off 150,000) rejected for cashier.
    $this->actingAs($fx['cashier'])
        ->postJson('/sales/pos/checkout', [
            'branch_id' => $fx['branch']->id,
            'warehouse_id' => $fx['storeWh']->id,
            'items' => [[
                'product_variant_id' => $fx['accVariant']->id,
                'quantity' => '1',
                'unit_price' => '150000.00',
                'discount_amount' => '30000.00',
            ]],
            'payments' => [['payment_method_id' => $cash->id, 'amount' => '120000.00']],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['discount']);

    // Manager (has sales.return) can grant 20% discount
    $this->actingAs($fx['manager'])
        ->postJson('/sales/pos/checkout', [
            'branch_id' => $fx['branch']->id,
            'warehouse_id' => $fx['storeWh']->id,
            'items' => [[
                'product_variant_id' => $fx['accVariant']->id,
                'quantity' => '1',
                'unit_price' => '150000.00',
                'discount_amount' => '30000.00',
            ]],
            'payments' => [['payment_method_id' => $cash->id, 'amount' => '120000.00']],
        ])
        ->assertCreated();

    // Credit sale disabled by default -> underpayment rejected
    config()->set('erp.pos.allow_credit_sales', false);
    $this->actingAs($fx['cashier'])
        ->postJson('/sales/pos/checkout', [
            'branch_id' => $fx['branch']->id,
            'warehouse_id' => $fx['storeWh']->id,
            'customer_id' => $customer->id,
            'allow_credit' => true,
            'items' => [[
                'product_variant_id' => $fx['accVariant']->id,
                'quantity' => '1',
                'unit_price' => '150000.00',
            ]],
            'payments' => [['payment_method_id' => $cash->id, 'amount' => '50000.00']],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['payments']);

    // Enable credit sales policy -> creates CustomerReceivable & balanced AR journal
    config()->set('erp.pos.allow_credit_sales', true);
    $creditRes = $this->actingAs($fx['cashier'])
        ->postJson('/sales/pos/checkout', [
            'branch_id' => $fx['branch']->id,
            'warehouse_id' => $fx['storeWh']->id,
            'customer_id' => $customer->id,
            'allow_credit' => true,
            'items' => [[
                'product_variant_id' => $fx['accVariant']->id,
                'quantity' => '1',
                'unit_price' => '150000.00',
            ]],
            'payments' => [['payment_method_id' => $cash->id, 'amount' => '50000.00']],
        ])
        ->assertCreated();

    $receivable = CustomerReceivable::query()->where('sale_id', (int) $creditRes->json('data.id'))->firstOrFail();
    expect((string) $receivable->total)->toBe('150000.00')
        ->and((string) $receivable->paid_total)->toBe('50000.00')
        ->and($receivable->outstandingBalance())->toBe('100000.00')
        ->and($receivable->status)->toBe('PARTIALLY_PAID');
});

test('pos index loads accessible warehouses and catalog items with stock for cashier', function () {
    $fx = setupPosFixture();

    $response = $this->actingAs($fx['cashier'])
        ->get('/sales/pos?warehouse_id='.$fx['storeWh']->id)
        ->assertOk();

    $page = $response->viewData('page');

    expect($page['component'])->toBe('Sales/Pos')
        ->and($page['props']['selectedWarehouseId'])->toBe($fx['storeWh']->id)
        ->and($page['props']['warehouses'])->not->toBeEmpty()
        ->and($page['props']['catalogItems'])->toHaveCount(2);

    $bySku = collect($page['props']['catalogItems'])->keyBy('sku');
    expect($bySku->get('IP15-128-BLK')['available_quantity'])->toBe('2')
        ->and($bySku->get('IP15-128-BLK')['available_serials'])->toHaveCount(2)
        ->and((float) $bySku->get('CASE-IP15-CLR')['available_quantity'])->toBe(10.0);
});
