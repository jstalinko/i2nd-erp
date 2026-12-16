<?php

use App\Enums\SerialStatus;
use App\Enums\StockMovementType;
use App\Enums\WarehouseType;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Company;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\ProductVariant;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserBranchAccess;
use App\Models\Warehouse;
use App\Services\Finance\CoreFinanceBootstrapService;
use App\Services\Identity\RbacCatalogService;
use App\Services\Inventory\StockLedgerService;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

test('sales return requires approval leaves original sale immutable moves imei to RETURNED inspection status and posts balanced reversal journal', function () {
    $company = Company::factory()->create();
    $roles = app(RbacCatalogService::class)->seedDefaultRolesForCompany($company)->keyBy('code');
    $finance = app(CoreFinanceBootstrapService::class)->ensureForCompany($company);

    $branch = Branch::factory()->create(['company_id' => $company->id, 'code' => 'CB-01']);
    $storeWh = Warehouse::factory()->ofType(WarehouseType::STORE)->create(['branch_id' => $branch->id, 'code' => 'STORE-01']);
    $returnWh = Warehouse::factory()->ofType(WarehouseType::RETURN)->create(['branch_id' => $branch->id, 'code' => 'RET-01']);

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
    $hpVariant = ProductVariant::factory()->create(['product_id' => $hpProduct->id, 'unit_id' => $unit->id]);

    app(StockLedgerService::class)->postMovement($company, $branch, $owner, StockMovementType::RECEIPT, [[
        'product_variant_id' => $hpVariant->id,
        'to_warehouse_id' => $storeWh->id,
        'quantity' => '1',
        'unit_cost' => '9000000.00',
        'new_serials' => [['imei1' => '352222222222221']],
    ]]);

    $serial = ProductSerial::query()->where('imei1', '352222222222221')->firstOrFail();
    $cash = $finance['payment_methods']['CASH'];

    // 1. Cashier sells IMEI
    $saleRes = $this->actingAs($cashier)
        ->postJson('/sales/pos/checkout', [
            'branch_id' => $branch->id,
            'warehouse_id' => $storeWh->id,
            'items' => [[
                'product_variant_id' => $hpVariant->id,
                'quantity' => '1',
                'unit_price' => '11000000.00',
                'serial_ids' => [$serial->id],
            ]],
            'payments' => [['payment_method_id' => $cash->id, 'amount' => '11000000.00']],
        ])
        ->assertCreated();

    $sale = Sale::query()->with('items')->findOrFail((int) $saleRes->json('data.id'));
    $saleItem = $sale->items->firstOrFail();

    // 2. Posted Sale is immutable (cannot be updated or deleted directly)
    expect(fn () => $sale->update(['notes' => 'tampered']))->toThrow(DomainException::class);
    expect(fn () => $sale->delete())->toThrow(DomainException::class);

    // 3. Cashier creates a Sales Return request (PENDING_APPROVAL)
    $retRes = $this->actingAs($cashier)
        ->postJson("/sales/{$sale->id}/returns", [
            'reason' => 'Speaker bermasalah saat dicoba pelanggan',
            'items' => [[
                'sale_item_id' => $saleItem->id,
                'quantity' => '1',
                'condition' => 'DEFECTIVE',
                'serial_ids' => [$serial->id],
            ]],
        ])
        ->assertCreated();

    $saleReturn = SaleReturn::query()->findOrFail((int) $retRes->json('data.id'));
    expect($saleReturn->status)->toBe(SaleReturn::STATUS_PENDING_APPROVAL);

    // Cashier does NOT have sales.return -> cannot approve or post
    $this->actingAs($cashier)->postJson("/sales/returns/{$saleReturn->id}/approve")->assertForbidden();
    $this->actingAs($cashier)->postJson("/sales/returns/{$saleReturn->id}/post")->assertForbidden();

    // Cannot post before approval
    $this->actingAs($manager)->postJson("/sales/returns/{$saleReturn->id}/post")->assertUnprocessable();

    // 4. Branch Manager approves and posts return
    $this->actingAs($manager)->postJson("/sales/returns/{$saleReturn->id}/approve")->assertOk();
    $this->actingAs($manager)->postJson("/sales/returns/{$saleReturn->id}/post")->assertOk();

    $saleReturn->refresh()->load('journal.lines');
    $serial->refresh();

    // Returned IMEI is in RETURN warehouse with status RETURNED (NOT automatically AVAILABLE!)
    expect($saleReturn->status)->toBe(SaleReturn::STATUS_POSTED)
        ->and($serial->status)->toBe(SerialStatus::RETURNED)
        ->and((int) $serial->warehouse_id)->toBe((int) $returnWh->id);

    // active_serial_key cleared on sale_item_serials
    $activeKey = DB::table('sale_item_serials')
        ->where('sale_item_id', $saleItem->id)
        ->where('product_serial_id', $serial->id)
        ->value('active_serial_key');
    expect($activeKey)->toBeNull();

    // Refund payment OUT created & balanced reversal journal posted
    $refundPayment = Payment::query()
        ->where('reference_type', SaleReturn::class)
        ->where('reference_id', $saleReturn->id)
        ->firstOrFail();
    expect($refundPayment->direction)->toBe(Payment::DIRECTION_OUT)
        ->and((string) $refundPayment->amount)->toBe('11000000.00');

    // Reversal journal: Debit Sales Return 11M + Inventory 9M = 20M; Credit Cash 11M + COGS 9M = 20M
    $debitSum = BigDecimal::zero()->toScale(2);
    $creditSum = BigDecimal::zero()->toScale(2);
    foreach ($saleReturn->journal->lines as $line) {
        $debitSum = $debitSum->plus(BigDecimal::of((string) $line->debit))->toScale(2);
        $creditSum = $creditSum->plus(BigDecimal::of((string) $line->credit))->toScale(2);
    }
    expect((string) $debitSum)->toBe('20000000.00')
        ->and((string) $creditSum)->toBe('20000000.00');

    // Over-return rejected
    $this->actingAs($cashier)
        ->postJson("/sales/{$sale->id}/returns", [
            'reason' => 'Duplicate return',
            'items' => [[
                'sale_item_id' => $saleItem->id,
                'quantity' => '1',
                'serial_ids' => [$serial->id],
            ]],
        ])
        ->assertUnprocessable();
});

test('branch scope and role permissions enforce pos and sales isolation across branches', function () {
    $company = Company::factory()->create();
    $roles = app(RbacCatalogService::class)->seedDefaultRolesForCompany($company)->keyBy('code');
    $finance = app(CoreFinanceBootstrapService::class)->ensureForCompany($company);

    $branchA = Branch::factory()->create(['company_id' => $company->id, 'code' => 'BR-A']);
    $branchB = Branch::factory()->create(['company_id' => $company->id, 'code' => 'BR-B']);
    $whA = Warehouse::factory()->ofType(WarehouseType::STORE)->create(['branch_id' => $branchA->id]);
    $whB = Warehouse::factory()->ofType(WarehouseType::STORE)->create(['branch_id' => $branchB->id]);

    $owner = User::factory()->withGlobalRole($roles->get('OWNER'))->create();
    $cat = Category::factory()->create(['company_id' => $company->id]);
    $unit = Unit::factory()->create(['company_id' => $company->id, 'precision' => 0]);
    $product = Product::factory()->quantity()->create(['company_id' => $company->id, 'category_id' => $cat->id, 'brand_id' => null]);
    $variant = ProductVariant::factory()->create(['product_id' => $product->id, 'unit_id' => $unit->id]);

    app(StockLedgerService::class)->postMovement($company, $branchB, $owner, StockMovementType::RECEIPT, [[
        'product_variant_id' => $variant->id,
        'to_warehouse_id' => $whB->id,
        'quantity' => '5',
        'unit_cost' => '50000.00',
    ]]);

    $cash = $finance['payment_methods']['CASH'];

    // Create a sale in Branch B as owner
    $saleBRes = $this->actingAs($owner)
        ->postJson('/sales/pos/checkout', [
            'branch_id' => $branchB->id,
            'warehouse_id' => $whB->id,
            'items' => [[
                'product_variant_id' => $variant->id,
                'quantity' => '1',
                'unit_price' => '100000.00',
            ]],
            'payments' => [['payment_method_id' => $cash->id, 'amount' => '100000.00']],
        ])
        ->assertCreated();
    $saleBId = (int) $saleBRes->json('data.id');

    // Branch A manager cannot view Branch B sale/receipt or checkout in Branch B
    $managerA = User::factory()->forCompany($company)->create();
    UserBranchAccess::query()->create([
        'user_id' => $managerA->id,
        'branch_id' => $branchA->id,
        'role_id' => $roles->get('BRANCH_MANAGER')->id,
        'is_default' => true,
        'is_active' => true,
    ]);

    $this->actingAs($managerA)->getJson("/sales/{$saleBId}")->assertForbidden();
    $this->actingAs($managerA)->get("/sales/{$saleBId}/receipt")->assertForbidden();
    $this->actingAs($managerA)->getJson('/sales')->assertOk()->assertJsonCount(0, 'data');
    $this->actingAs($managerA)->postJson('/sales/pos/checkout', [
        'branch_id' => $branchB->id,
        'warehouse_id' => $whB->id,
        'items' => [['product_variant_id' => $variant->id, 'quantity' => '1', 'unit_price' => '100000.00']],
        'payments' => [['payment_method_id' => $cash->id, 'amount' => '100000.00']],
    ])->assertForbidden();

    // SALES role (without sales.post) cannot post checkout
    $salesStaff = User::factory()->forCompany($company)->create();
    UserBranchAccess::query()->create([
        'user_id' => $salesStaff->id,
        'branch_id' => $branchA->id,
        'role_id' => $roles->get('SALES')->id,
        'is_default' => true,
        'is_active' => true,
    ]);

    $this->actingAs($salesStaff)->postJson('/sales/pos/checkout', [
        'branch_id' => $branchA->id,
        'warehouse_id' => $whA->id,
        'items' => [['product_variant_id' => $variant->id, 'quantity' => '1', 'unit_price' => '100000.00']],
        'payments' => [['payment_method_id' => $cash->id, 'amount' => '100000.00']],
    ])->assertForbidden();

    // Customer CRUD & Inertia screen smoke checks
    $custRes = $this->actingAs($owner)
        ->postJson('/sales/customers', [
            'customer_code' => 'cust-01',
            'name' => 'Andi Wijaya',
            'phone' => '08123456789',
        ])
        ->assertCreated();

    $custId = (int) $custRes->json('data.id');
    $this->actingAs($owner)
        ->putJson("/sales/customers/{$custId}", [
            'customer_code' => 'CUST-01',
            'name' => 'Andi Wijaya Updated',
            'phone' => '08123456789',
        ])
        ->assertOk()
        ->assertJsonPath('data.name', 'Andi Wijaya Updated');

    $this->actingAs($owner)
        ->get('/sales/pos')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Sales/Pos', false)
            ->has('financialAccounts', 3)
            ->where('financialAccounts.0.account_kind', 'CASH')
        );
    $this->actingAs($owner)->get('/sales')->assertOk();
    $this->actingAs($owner)->get("/sales/{$saleBId}")->assertOk();
    $this->actingAs($owner)->get("/sales/{$saleBId}/receipt")->assertOk();
    $this->actingAs($owner)->get('/sales/returns')->assertOk();
    $this->actingAs($owner)->get('/sales/customers')->assertOk();
});
