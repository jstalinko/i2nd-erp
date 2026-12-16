<?php

use App\Enums\ServiceTicketStatus;
use App\Enums\StockMovementType;
use App\Enums\WarehouseType;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Company;
use App\Models\Customer;
use App\Models\FinancialTransaction;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\ProductVariant;
use App\Models\ServicePart;
use App\Models\ServiceTicket;
use App\Models\StockBalance;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserBranchAccess;
use App\Models\Warehouse;
use App\Services\Finance\CoreFinanceBootstrapService;
use App\Services\Identity\RbacCatalogService;
use App\Services\Inventory\StockLedgerService;
use Brick\Math\BigDecimal;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('full service ticket lifecycle enforces status transitions single sparepart issue separated revenue accounting qc gate and configurable warranty', function () {
    $company = Company::factory()->create();
    $roles = app(RbacCatalogService::class)->seedDefaultRolesForCompany($company)->keyBy('code');
    $finance = app(CoreFinanceBootstrapService::class)->ensureForCompany($company);

    $branch = Branch::factory()->create(['company_id' => $company->id, 'code' => 'CB-01']);
    $partsWh = Warehouse::factory()->ofType(WarehouseType::SERVICE)->create(['branch_id' => $branch->id, 'code' => 'PARTS-01']);

    $owner = User::factory()->withGlobalRole($roles->get('OWNER'))->create();
    $tech = User::factory()->forCompany($company)->create();
    UserBranchAccess::query()->create([
        'user_id' => $tech->id,
        'branch_id' => $branch->id,
        'role_id' => $roles->get('TECHNICIAN')->id,
        'is_default' => true,
        'is_active' => true,
    ]);

    $customer = Customer::factory()->create(['company_id' => $company->id, 'name' => 'Rina Kusuma']);

    $cat = Category::factory()->create(['company_id' => $company->id]);
    $unit = Unit::factory()->create(['company_id' => $company->id, 'precision' => 0]);
    $lcdProduct = Product::factory()->quantity()->create(['company_id' => $company->id, 'category_id' => $cat->id, 'brand_id' => null, 'name' => 'LCD iPhone 13 Original']);
    $lcdVariant = ProductVariant::factory()->create([
        'product_id' => $lcdProduct->id,
        'unit_id' => $unit->id,
        'sku' => 'PART-LCD-IP13',
        'default_selling_price' => '1500000.00',
    ]);

    // Seed 5 LCD spareparts @ cost 900,000
    app(StockLedgerService::class)->postMovement($company, $branch, $owner, StockMovementType::RECEIPT, [[
        'product_variant_id' => $lcdVariant->id,
        'to_warehouse_id' => $partsWh->id,
        'quantity' => '5',
        'unit_cost' => '900000.00',
    ]]);

    // 1. Register service ticket (customer device MUST NOT be added to product_serials!)
    $createRes = $this->actingAs($tech)
        ->postJson('/service/tickets', [
            'branch_id' => $branch->id,
            'customer_id' => $customer->id,
            'device_brand' => 'Apple',
            'device_model' => 'iPhone 13',
            'imei' => '356666666666661',
            'complaint' => 'Layar pecah bergaris',
            'physical_condition' => 'Bezel baret ringan, unit menyala normal',
            'accessories_notes' => 'Tanpa SIM card, casing bening',
            'assigned_technician_id' => $tech->id,
        ])
        ->assertCreated();

    $ticket = ServiceTicket::query()->findOrFail((int) $createRes->json('data.id'));
    expect($ticket->status)->toBe(ServiceTicketStatus::RECEIVED)
        ->and($ticket->ticket_number)->toContain('SRV-')
        ->and(ProductSerial::query()->where('imei1', '356666666666661')->exists())->toBeFalse();

    // 2. Record diagnosis & estimate (Labor 300,000 + Parts est 1,500,000) -> moves to WAITING_APPROVAL
    $diagRes = $this->actingAs($tech)
        ->postJson("/service/tickets/{$ticket->id}/diagnoses", [
            'diagnosis' => 'LCD retak perlu penggantian modul layar',
            'estimated_labor' => '300000.00',
            'estimated_parts' => '1500000.00',
            'require_approval' => true,
        ])
        ->assertCreated();

    $diagId = (int) $diagRes->json('data.id');
    expect($ticket->refresh()->status)->toBe(ServiceTicketStatus::WAITING_APPROVAL);

    // Approve diagnosis -> moves to IN_PROGRESS
    $this->actingAs($tech)
        ->postJson("/service/tickets/{$ticket->id}/diagnoses/{$diagId}/approve", ['notes' => 'Pelanggan setuju via WhatsApp'])
        ->assertOk();
    expect($ticket->refresh()->status)->toBe(ServiceTicketStatus::IN_PROGRESS);

    // 3. Add PLANNED sparepart -> stock MUST NOT be deducted yet
    $partRes = $this->actingAs($tech)
        ->postJson("/service/tickets/{$ticket->id}/parts", [
            'product_variant_id' => $lcdVariant->id,
            'warehouse_id' => $partsWh->id,
            'quantity' => '1',
            'unit_price' => '1500000.00',
        ])
        ->assertCreated();

    $partId = (int) $partRes->json('data.id');
    $balance = StockBalance::query()->where('warehouse_id', $partsWh->id)->where('product_variant_id', $lcdVariant->id)->firstOrFail();
    expect((string) $balance->quantity)->toBe('5.0000');

    // Confirm / Issue sparepart -> stock deducted ONCE (5 -> 4)
    $this->actingAs($tech)->postJson("/service/tickets/{$ticket->id}/parts/{$partId}/issue")->assertOk();
    expect((string) $balance->refresh()->quantity)->toBe('4.0000')
        ->and(ServicePart::query()->findOrFail($partId)->issue_status)->toBe(ServicePart::STATUS_ISSUED);

    // AC #5: Re-issuing the same sparepart is REJECTED (cannot deduct stock twice!)
    $this->actingAs($tech)->postJson("/service/tickets/{$ticket->id}/parts/{$partId}/issue")->assertUnprocessable();
    expect((string) $balance->refresh()->quantity)->toBe('4.0000');

    // Ticket fees: labor 300,000 + parts 1,500,000 = 1,800,000
    expect((string) $ticket->refresh()->labor_fee)->toBe('300000.00')
        ->and((string) $ticket->parts_fee)->toBe('1500000.00')
        ->and((string) $ticket->total_fee)->toBe('1800000.00');

    // 4. AC #3: Invalid status jump (IN_PROGRESS -> DELIVERED skipping QC) MUST be rejected!
    $this->actingAs($tech)
        ->postJson("/service/tickets/{$ticket->id}/status", ['status' => ServiceTicketStatus::DELIVERED->value])
        ->assertUnprocessable();

    // Valid QC workflow: IN_PROGRESS -> QUALITY_CONTROL -> COMPLETED
    $this->actingAs($tech)
        ->postJson("/service/tickets/{$ticket->id}/status", ['status' => ServiceTicketStatus::QUALITY_CONTROL->value, 'notes' => 'LCD terpasang, lanjut QC'])
        ->assertOk();
    $this->actingAs($tech)
        ->postJson("/service/tickets/{$ticket->id}/status", ['status' => ServiceTicketStatus::COMPLETED->value, 'notes' => 'Lulus QC layar & touch'])
        ->assertOk();

    // 5. AC #6: Payment via unified Finance `payments` + separated Labor (4103) & Parts (4104) revenue!
    $qris = $finance['payment_methods']['QRIS'];
    $payRes = $this->actingAs($tech)
        ->postJson("/service/tickets/{$ticket->id}/payments", [
            'payment_method_id' => $qris->id,
            'amount' => '1800000.00',
        ])
        ->assertCreated();

    $payment = Payment::query()->findOrFail((int) $payRes->json('data.id'));
    $payJournal = FinancialTransaction::query()
        ->where('source_type', Payment::class)
        ->where('source_id', $payment->id)
        ->with('lines.account')
        ->firstOrFail();

    $laborLine = $payJournal->lines->first(fn ($l) => $l->account->code === CoreFinanceBootstrapService::ACC_SERVICE_LABOR_REVENUE);
    $partsLine = $payJournal->lines->first(fn ($l) => $l->account->code === CoreFinanceBootstrapService::ACC_SERVICE_PARTS_REVENUE);
    expect((string) $laborLine->credit)->toBe('300000.00')
        ->and((string) $partsLine->credit)->toBe('1500000.00');

    // 6. Deliver device -> creates configurable warranty (45 days) & posts balanced COGS journal (900,000)
    $this->actingAs($tech)
        ->postJson("/service/tickets/{$ticket->id}/status", [
            'status' => ServiceTicketStatus::DELIVERED->value,
            'notes' => 'Diserahkan ke pelanggan',
            'warranty_days' => 45,
            'warranty_terms' => 'Garansi LCD 45 hari non-human error.',
        ])
        ->assertOk();

    $ticket->refresh()->load(['warranty', 'statusHistories', 'journal.lines']);
    expect($ticket->status)->toBe(ServiceTicketStatus::DELIVERED)
        ->and($ticket->warranty)->not->toBeNull()
        ->and($ticket->warranty->warranty_days)->toBe(45)
        ->and($ticket->statusHistories->count())->toBeGreaterThanOrEqual(6);

    // Balanced COGS journal on delivery
    $debitSum = BigDecimal::zero()->toScale(2);
    $creditSum = BigDecimal::zero()->toScale(2);
    foreach ($ticket->journal->lines as $l) {
        $debitSum = $debitSum->plus(BigDecimal::of((string) $l->debit))->toScale(2);
        $creditSum = $creditSum->plus(BigDecimal::of((string) $l->credit))->toScale(2);
    }
    expect((string) $debitSum)->toBe('900000.00')
        ->and((string) $creditSum)->toBe('900000.00');
});
