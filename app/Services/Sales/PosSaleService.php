<?php

namespace App\Services\Sales;

use App\Enums\SerialStatus;
use App\Enums\StockMovementType;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\CustomerReceivable;
use App\Models\FinancialAccount;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\PaymentMethod;
use App\Models\ProductSerial;
use App\Models\ProductVariant;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockBalance;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Catalog\ProductCatalogService;
use App\Services\Finance\CoreFinanceBootstrapService;
use App\Services\Finance\JournalPostingService;
use App\Services\Foundation\ActiveContextService;
use App\Services\Foundation\DocumentSequenceService;
use App\Services\Governance\AuditLoggerService;
use App\Services\Inventory\StockLedgerService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class PosSaleService
{
    private const MAX_ATTEMPTS = 10;

    public function __construct(
        private readonly DocumentSequenceService $sequenceService,
        private readonly ActiveContextService $contextService,
        private readonly ProductCatalogService $catalogService,
        private readonly StockLedgerService $ledgerService,
        private readonly CoreFinanceBootstrapService $financeBootstrap,
        private readonly JournalPostingService $journalService,
    ) {}

    /**
     * Atomically checkout & post a POS sale:
     * - Idempotency check
     * - Discount threshold enforcement
     * - Lock & deduct stock/serials (prevents double-selling IMEI & overselling)
     * - Snapshot unit_cost on sale_items for accurate COGS
     * - Record split payments & payment_allocations (or customer_receivables if credit enabled)
     * - Post balanced double-entry journal (Revenue + COGS)
     *
     * @param  array<string, mixed>  $data
     * @return array{sale: Sale, idempotent_replay: bool}
     */
    public function checkout(
        Company $company,
        Branch $branch,
        Warehouse $warehouse,
        User $cashier,
        array $data,
    ): array {
        $idempotencyKey = isset($data['idempotency_key']) && trim((string) $data['idempotency_key']) !== ''
            ? trim((string) $data['idempotency_key'])
            : null;

        if ($idempotencyKey !== null) {
            $existing = Sale::query()
                ->where('company_id', $company->id)
                ->where('idempotency_key', $idempotencyKey)
                ->with(['items.variant.product', 'items.serials', 'paymentAllocations.payment.paymentMethod', 'journal.lines.account', 'receivable'])
                ->first();

            if ($existing !== null) {
                return ['sale' => $existing, 'idempotent_replay' => true];
            }
        }

        $this->contextService->assertUsableForTransaction($company, $branch, $warehouse);

        $itemsInput = $data['items'] ?? [];
        if (! is_array($itemsInput) || $itemsInput === []) {
            throw ValidationException::withMessages([
                'items' => 'Keranjang POS tidak boleh kosong.',
            ]);
        }

        $customer = null;
        if (! empty($data['customer_id'])) {
            $customer = Customer::query()
                ->where('company_id', $company->id)
                ->where('is_active', true)
                ->find((int) $data['customer_id']);

            if (! $customer) {
                throw ValidationException::withMessages([
                    'customer_id' => 'Pelanggan tidak ditemukan atau nonaktif.',
                ]);
            }
        }

        $finance = $this->financeBootstrap->ensureForCompany($company);
        $accounts = $finance['accounts'];

        $attempt = 0;

        while (true) {
            $attempt++;

            try {
                $sale = DB::transaction(function () use (
                    $company,
                    $branch,
                    $warehouse,
                    $cashier,
                    $customer,
                    $data,
                    $itemsInput,
                    $idempotencyKey,
                    $accounts,
                ): Sale {
                    $now = now('UTC');

                    $subtotal = BigDecimal::zero()->toScale(2);
                    $discountTotal = BigDecimal::zero()->toScale(2);
                    $taxTotal = BigDecimal::zero()->toScale(2);
                    $grandTotal = BigDecimal::zero()->toScale(2);
                    $totalCogs = BigDecimal::zero()->toScale(2);

                    $preparedItems = [];
                    $movementItems = [];

                    foreach ($itemsInput as $idx => $entry) {
                        /** @var ProductVariant|null $variant */
                        $variant = ProductVariant::query()
                            ->with(['product', 'unit'])
                            ->find((int) ($entry['product_variant_id'] ?? 0));

                        if (! $variant || (int) $variant->product->company_id !== (int) $company->id) {
                            throw ValidationException::withMessages([
                                "items.{$idx}.product_variant_id" => 'Varian produk tidak valid untuk perusahaan ini.',
                            ]);
                        }

                        $this->catalogService->assertVariantUsableForTransaction($variant);

                        $qty = BigDecimal::of(trim((string) $entry['quantity']))->toScale(4);
                        if (! $qty->isPositive()) {
                            throw ValidationException::withMessages([
                                "items.{$idx}.quantity" => 'Quantity harus lebih besar dari 0.',
                            ]);
                        }

                        $unitPrice = BigDecimal::of(trim((string) $entry['unit_price']))->toScale(2);
                        $itemDiscount = BigDecimal::of(trim((string) ($entry['discount_amount'] ?? '0')))->toScale(2);
                        $itemTax = BigDecimal::of(trim((string) ($entry['tax_amount'] ?? '0')))->toScale(2);

                        $gross = $qty->multipliedBy($unitPrice)->toScale(2, RoundingMode::HALF_UP);
                        if ($itemDiscount->isGreaterThan($gross)) {
                            throw ValidationException::withMessages([
                                "items.{$idx}.discount_amount" => 'Diskon item melebihi subtotal item.',
                            ]);
                        }

                        $lineTotal = $gross->minus($itemDiscount)->plus($itemTax)->toScale(2);

                        // Snapshot unit_cost with row locks for accurate COGS
                        $serialIds = [];
                        if ($variant->product->isSerialized()) {
                            $serialIds = array_values(array_unique(array_map('intval', $entry['serial_ids'] ?? [])));
                            if ($qty->stripTrailingZeros()->getScale() > 0 || count($serialIds) !== $qty->toInt()) {
                                throw ValidationException::withMessages([
                                    "items.{$idx}.serial_ids" => 'Jumlah IMEI yang dipilih harus sama dengan quantity.',
                                ]);
                            }

                            sort($serialIds);
                            $serials = ProductSerial::query()
                                ->whereIn('id', $serialIds)
                                ->orderBy('id')
                                ->lockForUpdate()
                                ->get();

                            if ($serials->count() !== count($serialIds)) {
                                throw ValidationException::withMessages([
                                    "items.{$idx}.serial_ids" => 'Sebagian IMEI tidak ditemukan.',
                                ]);
                            }

                            $serialCostSum = BigDecimal::zero()->toScale(2);
                            foreach ($serials as $serial) {
                                if ((int) $serial->warehouse_id !== (int) $warehouse->id
                                    || (int) $serial->product_variant_id !== (int) $variant->id
                                    || $serial->status !== SerialStatus::AVAILABLE) {
                                    throw ValidationException::withMessages([
                                        "items.{$idx}.serial_ids" => "IMEI {$serial->imei1} tidak tersedia (status: {$serial->status->value}).",
                                    ]);
                                }
                                $serialCostSum = $serialCostSum->plus(BigDecimal::of((string) $serial->unit_cost))->toScale(2);
                            }

                            $snapshotUnitCost = $serialCostSum->dividedBy($qty, 2, RoundingMode::HALF_UP);
                            $lineCogs = $serialCostSum;
                        } else {
                            $balance = StockBalance::query()
                                ->where('warehouse_id', $warehouse->id)
                                ->where('product_variant_id', $variant->id)
                                ->lockForUpdate()
                                ->first();

                            $snapshotUnitCost = $balance
                                ? BigDecimal::of((string) $balance->avg_unit_cost)->toScale(2)
                                : BigDecimal::zero()->toScale(2);
                            $lineCogs = $qty->multipliedBy($snapshotUnitCost)->toScale(2, RoundingMode::HALF_UP);
                        }

                        $subtotal = $subtotal->plus($gross)->toScale(2);
                        $discountTotal = $discountTotal->plus($itemDiscount)->toScale(2);
                        $taxTotal = $taxTotal->plus($itemTax)->toScale(2);
                        $grandTotal = $grandTotal->plus($lineTotal)->toScale(2);
                        $totalCogs = $totalCogs->plus($lineCogs)->toScale(2);

                        $preparedItems[] = [
                            'product_variant_id' => $variant->id,
                            'quantity' => (string) $qty,
                            'unit_price' => (string) $unitPrice,
                            'discount_amount' => (string) $itemDiscount,
                            'tax_amount' => (string) $itemTax,
                            'unit_cost' => (string) $snapshotUnitCost,
                            'line_total' => (string) $lineTotal,
                            'serial_ids' => $serialIds,
                        ];

                        $movementEntry = [
                            'product_variant_id' => $variant->id,
                            'from_warehouse_id' => $warehouse->id,
                            'to_warehouse_id' => null,
                            'quantity' => (string) $qty,
                            'unit_cost' => (string) $snapshotUnitCost,
                        ];
                        if ($serialIds !== []) {
                            $movementEntry['serial_ids'] = $serialIds;
                        }
                        $movementItems[] = $movementEntry;
                    }

                    // Enforce configurable discount threshold requiring approval
                    $maxDiscountPct = BigDecimal::of((string) config('erp.pos.max_discount_percent_without_approval', '10.00'));
                    if ($subtotal->isPositive() && $discountTotal->isPositive()) {
                        $actualPct = $discountTotal->multipliedBy(BigDecimal::of('100'))
                            ->dividedBy($subtotal, 2, RoundingMode::HALF_UP);

                        $canApproveDiscount = $cashier->hasPermission('sales.return', $branch);
                        if ($actualPct->isGreaterThan($maxDiscountPct) && ! $canApproveDiscount) {
                            throw ValidationException::withMessages([
                                'discount' => "Diskon ({$actualPct}%) melebihi batas kasir ({$maxDiscountPct}%) dan memerlukan approval manager.",
                            ]);
                        }
                    }

                    // Validate split payments & credit policy
                    $paymentsInput = $data['payments'] ?? [];
                    $allowCredit = (bool) ($data['allow_credit'] ?? false) && (bool) config('erp.pos.allow_credit_sales', false);

                    $totalTendered = BigDecimal::zero()->toScale(2);
                    $preparedPayments = [];

                    foreach ($paymentsInput as $pIdx => $pData) {
                        $method = PaymentMethod::query()
                            ->forCompany($company->id)
                            ->where('is_active', true)
                            ->find((int) ($pData['payment_method_id'] ?? 0));

                        if (! $method) {
                            throw ValidationException::withMessages([
                                "payments.{$pIdx}.payment_method_id" => 'Metode pembayaran tidak valid.',
                            ]);
                        }

                        $amount = BigDecimal::of(trim((string) ($pData['amount'] ?? '0')))->toScale(2);
                        if (! $amount->isPositive()) {
                            throw ValidationException::withMessages([
                                "payments.{$pIdx}.amount" => 'Nominal pembayaran harus lebih besar dari 0.',
                            ]);
                        }

                        $finAccount = ! empty($pData['financial_account_id'])
                            ? FinancialAccount::query()->forCompany($company->id)->where('is_active', true)->find((int) $pData['financial_account_id'])
                            : $this->financeBootstrap->defaultFinancialAccountForMethod($company, $method);

                        if (! $finAccount) {
                            throw ValidationException::withMessages([
                                "payments.{$pIdx}.financial_account_id" => 'Akun kas/bank pembayaran tidak valid.',
                            ]);
                        }

                        $totalTendered = $totalTendered->plus($amount)->toScale(2);
                        $preparedPayments[] = [
                            'method' => $method,
                            'financial_account' => $finAccount,
                            'tendered' => $amount,
                        ];
                    }

                    if ($totalTendered->isLessThan($grandTotal)) {
                        if (! $allowCredit) {
                            throw ValidationException::withMessages([
                                'payments' => "Total pembayaran ({$totalTendered}) kurang dari grand total ({$grandTotal}).",
                            ]);
                        }

                        if ($customer === null) {
                            throw ValidationException::withMessages([
                                'customer_id' => 'Pelanggan wajib dipilih untuk transaksi penjualan kredit.',
                            ]);
                        }
                    }

                    $changeTotal = $totalTendered->isGreaterThan($grandTotal)
                        ? $totalTendered->minus($grandTotal)->toScale(2)
                        : BigDecimal::zero()->toScale(2);

                    $allocatedPaidTotal = $totalTendered->isGreaterThan($grandTotal)
                        ? $grandTotal
                        : $totalTendered;

                    $receivableAmount = $grandTotal->minus($allocatedPaidTotal)->toScale(2);

                    // Allocate tendered payments up to grand_total (net of cash change)
                    $remainingToAllocate = $allocatedPaidTotal;
                    $allocatedPayments = [];
                    foreach ($preparedPayments as $pp) {
                        if (! $remainingToAllocate->isPositive()) {
                            break;
                        }
                        $alloc = $pp['tendered']->isGreaterThan($remainingToAllocate)
                            ? $remainingToAllocate
                            : $pp['tendered'];
                        $remainingToAllocate = $remainingToAllocate->minus($alloc)->toScale(2);
                        $allocatedPayments[] = [
                            'method' => $pp['method'],
                            'financial_account' => $pp['financial_account'],
                            'amount' => $alloc->toScale(2),
                        ];
                    }

                    $invSeq = $this->sequenceService->nextNumber($company, 'SALE_INVOICE', 'INV', $branch);

                    $sale = Sale::query()->create([
                        'company_id' => $company->id,
                        'branch_id' => $branch->id,
                        'warehouse_id' => $warehouse->id,
                        'invoice_number' => $invSeq->formattedNumber,
                        'customer_id' => $customer?->id,
                        'cashier_id' => $cashier->id,
                        'sale_date' => $now,
                        'status' => Sale::STATUS_DRAFT,
                        'subtotal' => (string) $subtotal,
                        'discount_total' => (string) $discountTotal,
                        'tax_total' => (string) $taxTotal,
                        'grand_total' => (string) $grandTotal,
                        'paid_total' => (string) $allocatedPaidTotal,
                        'change_total' => (string) $changeTotal,
                        'notes' => isset($data['notes']) && trim((string) $data['notes']) !== '' ? trim((string) $data['notes']) : null,
                        'idempotency_key' => $idempotencyKey,
                    ]);

                    // Deduct stock atomically via StockLedgerService
                    $movement = $this->ledgerService->postMovement(
                        company: $company,
                        branch: $branch,
                        actor: $cashier,
                        type: StockMovementType::SALE,
                        items: $movementItems,
                        referenceType: Sale::class,
                        referenceId: $sale->id,
                        notes: "Penjualan POS {$sale->invoice_number}",
                    );

                    foreach ($preparedItems as $item) {
                        $saleItem = SaleItem::query()->create([
                            'sale_id' => $sale->id,
                            'product_variant_id' => $item['product_variant_id'],
                            'quantity' => $item['quantity'],
                            'returned_quantity' => '0.0000',
                            'unit_price' => $item['unit_price'],
                            'discount_amount' => $item['discount_amount'],
                            'tax_amount' => $item['tax_amount'],
                            'unit_cost' => $item['unit_cost'],
                            'line_total' => $item['line_total'],
                        ]);

                        foreach ($item['serial_ids'] as $serialId) {
                            $saleItem->serials()->attach($serialId, [
                                'active_serial_key' => $serialId,
                            ]);
                        }
                    }

                    // Create unified Finance Payments & PaymentAllocations + Journal lines
                    $journalLines = [];

                    foreach ($allocatedPayments as $idx => $ap) {
                        $paySeq = $this->sequenceService->nextNumber($company, 'PAYMENT', 'PAY', $branch);
                        $payment = Payment::query()->create([
                            'company_id' => $company->id,
                            'branch_id' => $branch->id,
                            'payment_number' => $paySeq->formattedNumber,
                            'direction' => Payment::DIRECTION_IN,
                            'payment_method_id' => $ap['method']->id,
                            'financial_account_id' => $ap['financial_account']->id,
                            'amount' => (string) $ap['amount'],
                            'paid_at' => $now,
                            'status' => 'POSTED',
                            'reference_type' => Sale::class,
                            'reference_id' => $sale->id,
                            'idempotency_key' => $idempotencyKey !== null ? "{$idempotencyKey}:pay:{$idx}" : null,
                            'created_by' => $cashier->id,
                        ]);

                        PaymentAllocation::query()->create([
                            'payment_id' => $payment->id,
                            'allocatable_type' => Sale::class,
                            'allocatable_id' => $sale->id,
                            'amount' => (string) $ap['amount'],
                        ]);

                        $journalLines[] = [
                            'account_id' => $ap['financial_account']->account_id,
                            'debit' => (string) $ap['amount'],
                            'description' => "Pembayaran {$ap['method']->name} {$sale->invoice_number}",
                        ];
                    }

                    if ($receivableAmount->isPositive() && $customer !== null) {
                        CustomerReceivable::query()->create([
                            'company_id' => $company->id,
                            'branch_id' => $branch->id,
                            'customer_id' => $customer->id,
                            'sale_id' => $sale->id,
                            'due_date' => $now->copy()->addDays(14)->toDateString(),
                            'total' => (string) $grandTotal,
                            'paid_total' => (string) $allocatedPaidTotal,
                            'status' => $allocatedPaidTotal->isPositive() ? 'PARTIALLY_PAID' : 'OPEN',
                        ]);

                        $journalLines[] = [
                            'account_id' => $accounts[CoreFinanceBootstrapService::ACC_RECEIVABLE]->id,
                            'debit' => (string) $receivableAmount,
                            'description' => "Piutang {$sale->invoice_number}",
                        ];
                    }

                    if ($grandTotal->isPositive()) {
                        $journalLines[] = [
                            'account_id' => $accounts[CoreFinanceBootstrapService::ACC_SALES_REVENUE]->id,
                            'credit' => (string) $grandTotal,
                            'description' => "Pendapatan Penjualan {$sale->invoice_number}",
                        ];
                    }

                    if ($totalCogs->isPositive()) {
                        $journalLines[] = [
                            'account_id' => $accounts[CoreFinanceBootstrapService::ACC_COGS]->id,
                            'debit' => (string) $totalCogs,
                            'description' => "HPP {$sale->invoice_number}",
                        ];
                        $journalLines[] = [
                            'account_id' => $accounts[CoreFinanceBootstrapService::ACC_INVENTORY]->id,
                            'credit' => (string) $totalCogs,
                            'description' => "Pengurangan Persediaan {$sale->invoice_number}",
                        ];
                    }

                    $journal = $journalLines !== []
                        ? $this->journalService->postBalancedJournal(
                            company: $company,
                            branch: $branch,
                            actor: $cashier,
                            description: "Penjualan POS {$sale->invoice_number}",
                            lines: $journalLines,
                            sourceType: Sale::class,
                            sourceId: $sale->id,
                            transactionDate: $now,
                        )
                        : null;

                    $sale->forceFill([
                        'status' => Sale::STATUS_POSTED,
                        'stock_movement_id' => $movement->id,
                        'financial_transaction_id' => $journal?->id,
                        'posted_at' => $now,
                    ])->save();

                    app(AuditLoggerService::class)->log(
                        companyId: $company->id,
                        module: 'sales',
                        action: $discountTotal->isPositive() ? 'sale.posted_with_discount' : 'sale.posted',
                        subjectType: Sale::class,
                        subjectId: $sale->id,
                        actor: $cashier,
                        branchId: $branch->id,
                        newValues: [
                            'invoice_number' => $sale->invoice_number,
                            'discount_total' => (string) $discountTotal,
                            'grand_total' => (string) $grandTotal,
                        ],
                    );

                    return $sale->refresh()->load([
                        'branch',
                        'warehouse',
                        'customer',
                        'cashier',
                        'items.variant.product',
                        'items.serials',
                        'paymentAllocations.payment.paymentMethod',
                        'journal.lines.account',
                        'receivable',
                    ]);
                }, 5);

                return ['sale' => $sale, 'idempotent_replay' => false];
            } catch (DeadlockException|UniqueConstraintViolationException|QueryException $exception) {
                if ($idempotencyKey !== null && $this->isIdempotencyDuplicate($exception)) {
                    $existing = Sale::query()
                        ->where('company_id', $company->id)
                        ->where('idempotency_key', $idempotencyKey)
                        ->with(['items.variant.product', 'items.serials', 'paymentAllocations.payment.paymentMethod', 'journal.lines.account', 'receivable'])
                        ->first();

                    if ($existing !== null) {
                        return ['sale' => $existing, 'idempotent_replay' => true];
                    }
                }

                if ($this->isActiveSerialDuplicate($exception)) {
                    throw ValidationException::withMessages([
                        'items' => 'Salah satu IMEI sudah terjual pada transaksi lain.',
                    ]);
                }

                if ($attempt >= self::MAX_ATTEMPTS || ! $this->isRetryableLock($exception)) {
                    throw $exception;
                }

                usleep(random_int(15_000, 50_000));
            }
        }
    }

    private function isIdempotencyDuplicate(Throwable $e): bool
    {
        $msg = strtolower($e->getMessage());

        return str_contains($msg, 'sales_idempotency_unique') || str_contains($msg, 'sales.idempotency_key');
    }

    private function isActiveSerialDuplicate(Throwable $e): bool
    {
        $msg = strtolower($e->getMessage());

        return str_contains($msg, 'sale_item_serials_active_unique') || str_contains($msg, 'active_serial_key');
    }

    private function isRetryableLock(Throwable $e): bool
    {
        if ($e instanceof DeadlockException) {
            return true;
        }

        $msg = strtolower($e->getMessage());

        return str_contains($msg, 'database is locked')
            || str_contains($msg, 'deadlock')
            || str_contains($msg, 'lock wait timeout');
    }
}
