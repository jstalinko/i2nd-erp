<?php

use App\Enums\StockMovementType;
use App\Enums\WarehouseType;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\ProductVariant;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserBranchAccess;
use App\Models\Warehouse;
use App\Services\Finance\CoreFinanceBootstrapService;
use App\Services\Identity\RbacCatalogService;
use App\Services\Inventory\StockLedgerService;
use App\Services\Sales\PosSaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('owner dashboard consolidated reports and csv exports respect branch scope permissions and audit trail', function () {
    $company = Company::factory()->create();
    $roles = app(RbacCatalogService::class)->seedDefaultRolesForCompany($company)->keyBy('code');
    $finance = app(CoreFinanceBootstrapService::class)->ensureForCompany($company);

    $branchA = Branch::factory()->create(['company_id' => $company->id, 'code' => 'BR-A']);
    $branchB = Branch::factory()->create(['company_id' => $company->id, 'code' => 'BR-B']);
    $whA = Warehouse::factory()->ofType(WarehouseType::STORE)->create(['branch_id' => $branchA->id]);

    $owner = User::factory()->withGlobalRole($roles->get('OWNER'))->create();

    $managerA = User::factory()->forCompany($company)->create();
    UserBranchAccess::query()->create([
        'user_id' => $managerA->id,
        'branch_id' => $branchA->id,
        'role_id' => $roles->get('BRANCH_MANAGER')->id,
        'is_default' => true,
        'is_active' => true,
    ]);

    $cashierA = User::factory()->forCompany($company)->create();
    UserBranchAccess::query()->create([
        'user_id' => $cashierA->id,
        'branch_id' => $branchA->id,
        'role_id' => $roles->get('CASHIER')->id,
        'is_default' => true,
        'is_active' => true,
    ]);

    $cat = Category::factory()->create(['company_id' => $company->id]);
    $unit = Unit::factory()->create(['company_id' => $company->id, 'precision' => 0]);
    $hpProd = Product::factory()->serialized()->create(['company_id' => $company->id, 'category_id' => $cat->id, 'brand_id' => null]);
    $hpVar = ProductVariant::factory()->create(['product_id' => $hpProd->id, 'unit_id' => $unit->id]);

    app(StockLedgerService::class)->postMovement($company, $branchA, $owner, StockMovementType::RECEIPT, [[
        'product_variant_id' => $hpVar->id,
        'to_warehouse_id' => $whA->id,
        'quantity' => '1',
        'unit_cost' => '8000000.00',
        'new_serials' => [['imei1' => '354444444444441']],
    ]]);
    $serial = ProductSerial::query()->where('imei1', '354444444444441')->firstOrFail();

    app(PosSaleService::class)->checkout($company, $branchA, $whA, $owner, [
        'items' => [[
            'product_variant_id' => $hpVar->id,
            'quantity' => '1',
            'unit_price' => '10000000.00',
            'serial_ids' => [$serial->id],
        ]],
        'payments' => [['payment_method_id' => $finance['payment_methods']['CASH']->id, 'amount' => '10000000.00']],
    ]);

    $today = now('UTC')->toDateString();

    // 1. AC #1: Owner Dashboard returns accurate reconciled figures filtered by branch
    $dashA = $this->actingAs($owner)->getJson("/dashboard?date_from=2026-01-01&date_to={$today}&branch_id={$branchA->id}")->assertOk();
    expect($dashA->json('kpi.sales_period'))->toBe('10000000.00')
        ->and($dashA->json('kpi.gross_profit'))->toBe('2000000.00');

    $dashB = $this->actingAs($owner)->getJson("/dashboard?date_from=2026-01-01&date_to={$today}&branch_id={$branchB->id}")->assertOk();
    expect($dashB->json('kpi.sales_period'))->toBe('0.00');

    // 2. AC #2: Branch A manager cannot view Branch B dashboard, reports, or export
    $this->actingAs($managerA)->getJson("/dashboard?branch_id={$branchB->id}")->assertForbidden();
    $this->actingAs($managerA)->getJson("/reports?branch_id={$branchB->id}")->assertForbidden();
    $this->actingAs($managerA)->get("/reports/export?dataset=sales_by_imei&branch_id={$branchB->id}")->assertForbidden();

    // 3. AC #3: Cashier (without reports.export) gets 403 on export; Owner succeeds & creates AuditLog!
    $this->actingAs($cashierA)->get('/reports/export?dataset=sales_by_imei')->assertForbidden();

    $exportRes = $this->actingAs($owner)
        ->get("/reports/export?dataset=sales_by_imei&date_from=2026-01-01&date_to={$today}")
        ->assertOk();

    expect($exportRes->streamedContent())->toContain('354444444444441')
        ->and(AuditLog::query()->where('action', 'report.exported')->exists())->toBeTrue();

    // UI smoke checks
    $this->actingAs($owner)->get('/dashboard')->assertOk();
    $this->actingAs($owner)->get('/reports')->assertOk();
});
