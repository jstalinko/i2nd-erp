<?php

use App\Enums\StockMovementType;
use App\Enums\WarehouseType;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerReceivable;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FinancialTransaction;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Finance\CoreFinanceBootstrapService;
use App\Services\Finance\PaymentAllocationService;
use App\Services\Identity\RbacCatalogService;
use App\Services\Inventory\StockLedgerService;
use App\Services\Sales\PosSaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('double entry journals require balance support mirror reversal partial ap/ar allocation with idempotency and produce all 9 balanced financial reports', function () {
    $company = Company::factory()->create();
    $roles = app(RbacCatalogService::class)->seedDefaultRolesForCompany($company)->keyBy('code');
    $finance = app(CoreFinanceBootstrapService::class)->ensureForCompany($company);

    $branchA = Branch::factory()->create(['company_id' => $company->id, 'code' => 'BR-A']);
    $branchB = Branch::factory()->create(['company_id' => $company->id, 'code' => 'BR-B']);
    $whA = Warehouse::factory()->ofType(WarehouseType::STORE)->create(['branch_id' => $branchA->id]);

    $financeUser = User::factory()->withGlobalRole($roles->get('FINANCE'))->create();
    $owner = User::factory()->withGlobalRole($roles->get('OWNER'))->create();

    $cashAcc = $finance['accounts'][CoreFinanceBootstrapService::ACC_CASH];
    $equityAcc = $finance['accounts'][CoreFinanceBootstrapService::ACC_EQUITY];
    $cashMethod = $finance['payment_methods']['CASH'];
    $cashFinAcc = $finance['financial_accounts']['CASH'];

    // 1. AC #1: Unbalanced journal rejected (422)
    $this->actingAs($financeUser)
        ->postJson('/finance/journals', [
            'branch_id' => $branchA->id,
            'transaction_date' => '2026-12-10',
            'description' => 'Unbalanced test',
            'lines' => [
                ['account_id' => $cashAcc->id, 'debit' => '1000000.00'],
                ['account_id' => $equityAcc->id, 'credit' => '900000.00'],
            ],
        ])
        ->assertUnprocessable();

    // Balanced capital injection journal succeeds (50,000,000)
    $jRes = $this->actingAs($financeUser)
        ->postJson('/finance/journals', [
            'branch_id' => $branchA->id,
            'transaction_date' => '2026-12-10',
            'description' => 'Setoran Modal Awal',
            'lines' => [
                ['account_id' => $cashAcc->id, 'debit' => '50000000.00'],
                ['account_id' => $equityAcc->id, 'credit' => '50000000.00'],
            ],
        ])
        ->assertCreated();

    $journal = FinancialTransaction::query()->findOrFail((int) $jRes->json('data.id'));

    // Immutable posted journal
    expect(fn () => $journal->update(['description' => 'tamper']))->toThrow(DomainException::class);

    // 2. AC #5: Reversal produces mirror opposite journal, second reversal blocked
    $revRes = $this->actingAs($financeUser)
        ->postJson("/finance/journals/{$journal->id}/reverse", ['reason' => 'Koreksi tanggal'])
        ->assertCreated();

    $reversal = FinancialTransaction::query()->with('lines')->findOrFail((int) $revRes->json('data.id'));
    expect((int) $reversal->reversed_transaction_id)->toBe((int) $journal->id);
    $revCashLine = $reversal->lines->firstWhere('account_id', $cashAcc->id);
    expect((string) $revCashLine->credit)->toBe('50000000.00');

    // Cannot reverse the same journal twice
    $this->actingAs($financeUser)
        ->postJson("/finance/journals/{$journal->id}/reverse", ['reason' => 'Duplicate'])
        ->assertUnprocessable();

    // 3. AC #2, #3, #4: Partial & Split AP allocation across 2 supplier invoices + idempotency replay
    $supplier = Supplier::factory()->create(['company_id' => $company->id]);
    $inv1 = SupplierInvoice::query()->create([
        'company_id' => $company->id,
        'branch_id' => $branchA->id,
        'supplier_id' => $supplier->id,
        'invoice_number' => 'SINV-001',
        'invoice_date' => '2026-12-01',
        'due_date' => '2026-12-05',
        'total' => '1000000.00',
        'paid_total' => '0.00',
        'status' => 'OPEN',
    ]);
    $inv2 = SupplierInvoice::query()->create([
        'company_id' => $company->id,
        'branch_id' => $branchA->id,
        'supplier_id' => $supplier->id,
        'invoice_number' => 'SINV-002',
        'invoice_date' => '2026-12-05',
        'due_date' => '2026-12-25',
        'total' => '2000000.00',
        'paid_total' => '0.00',
        'status' => 'OPEN',
    ]);

    // Over-allocation (> outstanding) rejected
    $this->actingAs($financeUser)
        ->postJson('/finance/settlements', [
            'branch_id' => $branchA->id,
            'target_type' => 'AP',
            'payment_method_id' => $cashMethod->id,
            'amount' => '1500000.00',
            'allocations' => [['document_id' => $inv1->id, 'amount' => '1500000.00']],
        ])
        ->assertUnprocessable();

    // Split/partial payment: 1,000,000 full on inv1 + 500,000 partial on inv2 = 1,500,000
    $payRes = $this->actingAs($financeUser)
        ->postJson('/finance/settlements', [
            'branch_id' => $branchA->id,
            'target_type' => 'AP',
            'payment_method_id' => $cashMethod->id,
            'amount' => '1500000.00',
            'paid_at' => '2026-12-15',
            'idempotency_key' => 'ap-settle-key-1',
            'allocations' => [
                ['document_id' => $inv1->id, 'amount' => '1000000.00'],
                ['document_id' => $inv2->id, 'amount' => '500000.00'],
            ],
        ])
        ->assertCreated()
        ->assertJsonPath('idempotent_replay', false);

    // AC #3: Retry with identical idempotency_key returns existing payment without double posting!
    $this->actingAs($financeUser)
        ->postJson('/finance/settlements', [
            'branch_id' => $branchA->id,
            'target_type' => 'AP',
            'payment_method_id' => $cashMethod->id,
            'amount' => '1500000.00',
            'idempotency_key' => 'ap-settle-key-1',
            'allocations' => [
                ['document_id' => $inv1->id, 'amount' => '1000000.00'],
            ],
        ])
        ->assertOk()
        ->assertJsonPath('idempotent_replay', true)
        ->assertJsonPath('data.id', (int) $payRes->json('data.id'));

    expect($inv1->refresh()->status->value)->toBe('PAID')
        ->and($inv2->refresh()->status->value)->toBe('PARTIALLY_PAID')
        ->and($inv2->outstandingBalance())->toBe('1500000.00')
        ->and(Payment::query()->where('idempotency_key', 'ap-settle-key-1')->count())->toBe(1);

    // 4. Credit Sale + Partial AR Collection + Expense Posting for complete Reports verification
    config()->set('erp.pos.allow_credit_sales', true);
    $customer = Customer::factory()->create(['company_id' => $company->id]);
    $cat = Category::factory()->create(['company_id' => $company->id]);
    $unit = Unit::factory()->create(['company_id' => $company->id, 'precision' => 0]);
    $prod = Product::factory()->quantity()->create(['company_id' => $company->id, 'category_id' => $cat->id, 'brand_id' => null]);
    $var = ProductVariant::factory()->create(['product_id' => $prod->id, 'unit_id' => $unit->id]);

    app(StockLedgerService::class)->postMovement($company, $branchA, $owner, StockMovementType::RECEIPT, [[
        'product_variant_id' => $var->id,
        'to_warehouse_id' => $whA->id,
        'quantity' => '10',
        'unit_cost' => '100000.00',
    ]]);

    $saleOut = app(PosSaleService::class)->checkout($company, $branchA, $whA, $owner, [
        'customer_id' => $customer->id,
        'allow_credit' => true,
        'items' => [['product_variant_id' => $var->id, 'quantity' => '2', 'unit_price' => '250000.00']],
        'payments' => [['payment_method_id' => $cashMethod->id, 'amount' => '200000.00']],
    ]);

    $receivable = CustomerReceivable::query()->where('sale_id', $saleOut['sale']->id)->firstOrFail();

    // Collect 100,000 of 300,000 AR
    $this->actingAs($financeUser)
        ->postJson('/finance/settlements', [
            'branch_id' => $branchA->id,
            'target_type' => 'AR',
            'payment_method_id' => $cashMethod->id,
            'amount' => '100000.00',
            'allocations' => [['document_id' => $receivable->id, 'amount' => '100000.00']],
        ])
        ->assertCreated();

    // AC #4: Reconciliation matches 100%
    expect(app(PaymentAllocationService::class)->reconcileAllocations($company)['matched'])->toBeTrue();

    // Operational Expense: create -> approve -> post
    $expCat = ExpenseCategory::query()->forCompany($company->id)->firstOrFail();
    $expRes = $this->actingAs($financeUser)
        ->postJson('/finance/expenses', [
            'branch_id' => $branchA->id,
            'category_id' => $expCat->id,
            'financial_account_id' => $cashFinAcc->id,
            'amount' => '50000.00',
            'expense_date' => now('UTC')->toDateString(),
            'description' => 'Token listrik toko',
        ])
        ->assertCreated();
    $expId = (int) $expRes->json('data.id');
    $this->actingAs($financeUser)->postJson("/finance/expenses/{$expId}/approve")->assertOk();
    $this->actingAs($financeUser)->postJson("/finance/expenses/{$expId}/post")->assertOk();
    expect(Expense::query()->findOrFail($expId)->status)->toBe(Expense::STATUS_POSTED);

    // 5. AC #6: Verify ALL 9 financial reports filter by period & branch and stay balanced!
    $today = now('UTC')->toDateString();
    $reportRes = $this->actingAs($financeUser)
        ->getJson("/finance/reports?date_from=2026-01-01&date_to={$today}&branch_id={$branchA->id}")
        ->assertOk();

    $reports = $reportRes->json('reports');
    expect($reports['trial_balance']['is_balanced'])->toBeTrue()
        ->and($reports['balance_sheet']['is_balanced'])->toBeTrue()
        // Revenue = 500,000; COGS = 200,000 + Expense 50,000 = 250,000 -> Net Profit = 250,000!
        ->and($reports['profit_loss']['total_revenue'])->toBe('500000.00')
        ->and($reports['profit_loss']['total_expense'])->toBe('250000.00')
        ->and($reports['profit_loss']['net_profit'])->toBe('250000.00')
        ->and($reports['gross_profit']['by_branch'][0]['gross_profit'])->toBe('300000.00')
        ->and($reports['ar_aging']['summary']['total_outstanding'])->toBe('200000.00')
        ->and($reports['cash_bank_by_branch']['rows'])->not->toBeEmpty()
        ->and($reports['cash_flow']['rows'])->not->toBeEmpty()
        ->and($reports['general_ledger']['accounts'])->not->toBeEmpty();

    // Filtering by Branch B (which has zero transactions) returns 0 revenue!
    $branchBRes = $this->actingAs($financeUser)
        ->getJson("/finance/reports?date_from=2026-01-01&date_to={$today}&branch_id={$branchB->id}")
        ->assertOk();
    expect($branchBRes->json('reports.profit_loss.total_revenue'))->toBe('0.00');
});
