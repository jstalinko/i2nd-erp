<?php

namespace App\Services\Finance;

use App\Models\Branch;
use App\Models\Company;
use App\Models\CustomerReceivable;
use App\Models\FinancialAccount;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\PaymentMethod;
use App\Models\Sale;
use App\Models\SupplierInvoice;
use App\Models\User;
use App\Services\Foundation\ActiveContextService;
use App\Services\Foundation\DocumentSequenceService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PaymentAllocationService
{
    public function __construct(
        private readonly DocumentSequenceService $sequenceService,
        private readonly ActiveContextService $contextService,
        private readonly CoreFinanceBootstrapService $financeBootstrap,
        private readonly JournalPostingService $journalService,
    ) {}

    /**
     * Record a unified payment (OUT for AP SupplierInvoices, IN for AR CustomerReceivables)
     * with split/partial allocations, idempotency_key replay protection, and balanced double-entry journal.
     *
     * @param  array{
     *     target_type: 'AP'|'AR',
     *     payment_method_id: int,
     *     financial_account_id?: ?int,
     *     amount: string,
     *     paid_at?: ?string,
     *     idempotency_key?: ?string,
     *     allocations: list<array{document_id: int, amount: string}>
     * }  $data
     * @return array{payment: Payment, idempotent_replay: bool}
     */
    public function recordAllocatedPayment(Company $company, Branch $branch, User $actor, array $data): array
    {
        $idempotencyKey = isset($data['idempotency_key']) && trim((string) $data['idempotency_key']) !== ''
            ? trim((string) $data['idempotency_key'])
            : null;

        if ($idempotencyKey !== null) {
            $existing = Payment::query()
                ->where('company_id', $company->id)
                ->where('idempotency_key', $idempotencyKey)
                ->with(['paymentMethod', 'financialAccount', 'allocations'])
                ->first();

            if ($existing !== null) {
                return ['payment' => $existing, 'idempotent_replay' => true];
            }
        }

        $this->contextService->assertUsableForTransaction($company, $branch);

        $targetType = strtoupper(trim((string) ($data['target_type'] ?? '')));
        if (! in_array($targetType, ['AP', 'AR'], true)) {
            throw ValidationException::withMessages([
                'target_type' => 'Tipe alokasi harus AP (Hutang Supplier) atau AR (Piutang Pelanggan).',
            ]);
        }

        $allocationsInput = $data['allocations'] ?? [];
        if (! is_array($allocationsInput) || $allocationsInput === []) {
            throw ValidationException::withMessages([
                'allocations' => 'Minimal satu dokumen target alokasi wajib dipilih.',
            ]);
        }

        $paymentAmount = BigDecimal::of(trim((string) ($data['amount'] ?? '0')))->toScale(2, RoundingMode::HALF_UP);
        if (! $paymentAmount->isPositive()) {
            throw ValidationException::withMessages([
                'amount' => 'Nominal pembayaran harus lebih besar dari 0.',
            ]);
        }

        $finance = $this->financeBootstrap->ensureForCompany($company);
        $accounts = $finance['accounts'];

        try {
            $payment = DB::transaction(function () use ($company, $branch, $actor, $data, $targetType, $allocationsInput, $paymentAmount, $idempotencyKey, $accounts): Payment {
                $method = PaymentMethod::query()
                    ->forCompany($company->id)
                    ->where('is_active', true)
                    ->find((int) ($data['payment_method_id'] ?? 0));

                if (! $method) {
                    throw ValidationException::withMessages([
                        'payment_method_id' => 'Metode pembayaran tidak valid.',
                    ]);
                }

                $finAccount = ! empty($data['financial_account_id'])
                    ? FinancialAccount::query()->forCompany($company->id)->where('is_active', true)->find((int) $data['financial_account_id'])
                    : $this->financeBootstrap->defaultFinancialAccountForMethod($company, $method);

                if (! $finAccount) {
                    throw ValidationException::withMessages([
                        'financial_account_id' => 'Akun kas/bank pembayaran tidak valid.',
                    ]);
                }

                $totalAllocated = BigDecimal::zero()->toScale(2);
                $preparedAllocs = [];
                $seenDocs = [];

                foreach ($allocationsInput as $idx => $entry) {
                    $docId = (int) ($entry['document_id'] ?? 0);
                    if (in_array($docId, $seenDocs, true)) {
                        throw ValidationException::withMessages([
                            "allocations.{$idx}.document_id" => 'Dokumen target yang sama tidak boleh duplikat dalam satu pembayaran.',
                        ]);
                    }
                    $seenDocs[] = $docId;

                    $allocAmount = BigDecimal::of(trim((string) ($entry['amount'] ?? '0')))->toScale(2, RoundingMode::HALF_UP);
                    if (! $allocAmount->isPositive()) {
                        throw ValidationException::withMessages([
                            "allocations.{$idx}.amount" => 'Nominal alokasi harus lebih besar dari 0.',
                        ]);
                    }

                    $totalAllocated = $totalAllocated->plus($allocAmount)->toScale(2);

                    if ($targetType === 'AP') {
                        /** @var SupplierInvoice|null $doc */
                        $doc = SupplierInvoice::query()
                            ->where('company_id', $company->id)
                            ->whereKey($docId)
                            ->lockForUpdate()
                            ->first();

                        if (! $doc) {
                            throw ValidationException::withMessages([
                                "allocations.{$idx}.document_id" => 'Invoice supplier tidak ditemukan.',
                            ]);
                        }

                        $outstanding = BigDecimal::of($doc->outstandingBalance())->toScale(2);
                        if ($allocAmount->isGreaterThan($outstanding)) {
                            throw ValidationException::withMessages([
                                "allocations.{$idx}.amount" => "Alokasi ({$allocAmount}) melebihi sisa hutang invoice {$doc->invoice_number} ({$outstanding}).",
                            ]);
                        }

                        $preparedAllocs[] = [
                            'model' => $doc,
                            'type' => SupplierInvoice::class,
                            'amount' => $allocAmount,
                        ];
                    } else {
                        /** @var CustomerReceivable|null $doc */
                        $doc = CustomerReceivable::query()
                            ->where('company_id', $company->id)
                            ->whereKey($docId)
                            ->lockForUpdate()
                            ->first();

                        if (! $doc) {
                            throw ValidationException::withMessages([
                                "allocations.{$idx}.document_id" => 'Piutang pelanggan tidak ditemukan.',
                            ]);
                        }

                        $outstanding = BigDecimal::of($doc->outstandingBalance())->toScale(2);
                        if ($allocAmount->isGreaterThan($outstanding)) {
                            throw ValidationException::withMessages([
                                "allocations.{$idx}.amount" => "Alokasi ({$allocAmount}) melebihi sisa piutang ({$outstanding}).",
                            ]);
                        }

                        $preparedAllocs[] = [
                            'model' => $doc,
                            'type' => CustomerReceivable::class,
                            'amount' => $allocAmount,
                        ];
                    }
                }

                if ($totalAllocated->isGreaterThan($paymentAmount)) {
                    throw ValidationException::withMessages([
                        'allocations' => "Total alokasi ({$totalAllocated}) melebihi nilai pembayaran ({$paymentAmount}).",
                    ]);
                }

                $now = ! empty($data['paid_at']) ? Carbon::parse((string) $data['paid_at'])->utc() : now('UTC');
                $paySeq = $this->sequenceService->nextNumber($company, 'PAYMENT', 'PAY', $branch);

                $payment = Payment::query()->create([
                    'company_id' => $company->id,
                    'branch_id' => $branch->id,
                    'payment_number' => $paySeq->formattedNumber,
                    'direction' => $targetType === 'AP' ? Payment::DIRECTION_OUT : Payment::DIRECTION_IN,
                    'payment_method_id' => $method->id,
                    'financial_account_id' => $finAccount->id,
                    'amount' => (string) $totalAllocated,
                    'paid_at' => $now,
                    'status' => 'POSTED',
                    'reference_type' => $targetType === 'AP' ? SupplierInvoice::class : CustomerReceivable::class,
                    'reference_id' => $preparedAllocs[0]['model']->id,
                    'idempotency_key' => $idempotencyKey,
                    'created_by' => $actor->id,
                ]);

                foreach ($preparedAllocs as $pa) {
                    /** @var SupplierInvoice|CustomerReceivable $doc */
                    $doc = $pa['model'];
                    /** @var BigDecimal $allocAmount */
                    $allocAmount = $pa['amount'];

                    PaymentAllocation::query()->create([
                        'payment_id' => $payment->id,
                        'allocatable_type' => $pa['type'],
                        'allocatable_id' => $doc->id,
                        'amount' => (string) $allocAmount,
                    ]);

                    $newPaid = BigDecimal::of((string) $doc->paid_total)->plus($allocAmount)->toScale(2);
                    $docTotal = BigDecimal::of((string) $doc->total)->toScale(2);

                    $doc->forceFill([
                        'paid_total' => (string) $newPaid,
                        'status' => $newPaid->isGreaterThanOrEqualTo($docTotal) ? 'PAID' : 'PARTIALLY_PAID',
                    ])->save();
                }

                // Balanced double-entry journal
                if ($targetType === 'AP') {
                    $lines = [
                        [
                            'account_id' => $accounts[CoreFinanceBootstrapService::ACC_PAYABLE]->id,
                            'debit' => (string) $totalAllocated,
                            'description' => "Pembayaran Hutang Supplier ({$payment->payment_number})",
                        ],
                        [
                            'account_id' => $finAccount->account_id,
                            'credit' => (string) $totalAllocated,
                            'description' => "Kas/Bank Keluar ({$method->name})",
                        ],
                    ];
                    $desc = "Pembayaran Hutang Supplier {$payment->payment_number}";
                } else {
                    $lines = [
                        [
                            'account_id' => $finAccount->account_id,
                            'debit' => (string) $totalAllocated,
                            'description' => "Penerimaan Piutang ({$method->name})",
                        ],
                        [
                            'account_id' => $accounts[CoreFinanceBootstrapService::ACC_RECEIVABLE]->id,
                            'credit' => (string) $totalAllocated,
                            'description' => "Pelunasan Piutang Pelanggan ({$payment->payment_number})",
                        ],
                    ];
                    $desc = "Pelunasan Piutang Pelanggan {$payment->payment_number}";
                }

                $this->journalService->postBalancedJournal(
                    company: $company,
                    branch: $branch,
                    actor: $actor,
                    description: $desc,
                    lines: $lines,
                    sourceType: Payment::class,
                    sourceId: $payment->id,
                    transactionDate: $now,
                );

                return $payment->load(['paymentMethod', 'financialAccount', 'allocations']);
            });

            return ['payment' => $payment, 'idempotent_replay' => false];
        } catch (UniqueConstraintViolationException|QueryException $e) {
            if ($idempotencyKey !== null && (str_contains(strtolower($e->getMessage()), 'payments_idempotency_unique') || str_contains(strtolower($e->getMessage()), 'payments.idempotency_key'))) {
                $existing = Payment::query()
                    ->where('company_id', $company->id)
                    ->where('idempotency_key', $idempotencyKey)
                    ->with(['paymentMethod', 'financialAccount', 'allocations'])
                    ->first();

                if ($existing !== null) {
                    return ['payment' => $existing, 'idempotent_replay' => true];
                }
            }

            throw $e;
        }
    }

    /**
     * Reconcile SupplierInvoice and CustomerReceivable paid_total against payment_allocations.
     *
     * @return array{ap_mismatches: int, ar_mismatches: int, matched: bool}
     */
    public function reconcileAllocations(Company $company): array
    {
        $apMismatches = 0;
        $invoices = SupplierInvoice::query()->where('company_id', $company->id)->get();
        foreach ($invoices as $inv) {
            $allocSum = PaymentAllocation::query()
                ->where('allocatable_type', SupplierInvoice::class)
                ->where('allocatable_id', $inv->id)
                ->pluck('amount')
                ->reduce(static fn (BigDecimal $c, $a): BigDecimal => $c->plus(BigDecimal::of((string) $a)), BigDecimal::zero())
                ->toScale(2);

            if (! $allocSum->isEqualTo(BigDecimal::of((string) $inv->paid_total)->toScale(2))) {
                $apMismatches++;
            }
        }

        $arMismatches = 0;
        $receivables = CustomerReceivable::query()->where('company_id', $company->id)->with('sale')->get();
        foreach ($receivables as $rec) {
            // Note: CustomerReceivable.paid_total includes initial POS down-payment on Sale + subsequent AR allocations
            $saleAllocs = PaymentAllocation::query()
                ->where('allocatable_type', Sale::class)
                ->where('allocatable_id', $rec->sale_id)
                ->pluck('amount')
                ->reduce(static fn (BigDecimal $c, $a): BigDecimal => $c->plus(BigDecimal::of((string) $a)), BigDecimal::zero())
                ->toScale(2);

            $arAllocs = PaymentAllocation::query()
                ->where('allocatable_type', CustomerReceivable::class)
                ->where('allocatable_id', $rec->id)
                ->pluck('amount')
                ->reduce(static fn (BigDecimal $c, $a): BigDecimal => $c->plus(BigDecimal::of((string) $a)), BigDecimal::zero())
                ->toScale(2);

            $combined = $saleAllocs->plus($arAllocs)->toScale(2);
            if (! $combined->isEqualTo(BigDecimal::of((string) $rec->paid_total)->toScale(2))) {
                $arMismatches++;
            }
        }

        return [
            'ap_mismatches' => $apMismatches,
            'ar_mismatches' => $arMismatches,
            'matched' => $apMismatches === 0 && $arMismatches === 0,
        ];
    }
}
