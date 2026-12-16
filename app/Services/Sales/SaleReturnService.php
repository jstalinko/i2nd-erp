<?php

namespace App\Services\Sales;

use App\Enums\StockMovementType;
use App\Enums\WarehouseType;
use App\Models\CustomerReceivable;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Finance\CoreFinanceBootstrapService;
use App\Services\Finance\JournalPostingService;
use App\Services\Foundation\ActiveContextService;
use App\Services\Foundation\DocumentSequenceService;
use App\Services\Governance\AuditLoggerService;
use App\Services\Inventory\StockLedgerService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaleReturnService
{
    public function __construct(
        private readonly DocumentSequenceService $sequenceService,
        private readonly ActiveContextService $contextService,
        private readonly StockLedgerService $ledgerService,
        private readonly CoreFinanceBootstrapService $financeBootstrap,
        private readonly JournalPostingService $journalService,
    ) {}

    /**
     * Create a return request (status = PENDING_APPROVAL). Original posted Sale is never modified.
     *
     * @param  list<array{sale_item_id: int, quantity: string, condition?: string, restock_warehouse_id?: ?int, serial_ids?: list<int>}>  $items
     */
    public function create(Sale $sale, User $actor, string $reason, array $items): SaleReturn
    {
        if (! $sale->isPosted()) {
            throw ValidationException::withMessages([
                'sale' => 'Retur hanya dapat diajukan untuk invoice penjualan yang sudah POSTED.',
            ]);
        }

        if (trim($reason) === '') {
            throw ValidationException::withMessages([
                'reason' => 'Alasan retur penjualan wajib diisi.',
            ]);
        }

        if ($items === []) {
            throw ValidationException::withMessages([
                'items' => 'Retur penjualan harus memiliki minimal satu item.',
            ]);
        }

        return DB::transaction(function () use ($sale, $actor, $reason, $items): SaleReturn {
            $sale->loadMissing(['company', 'branch', 'warehouse', 'items.variant.product', 'items.serials']);
            $saleItems = $sale->items->keyBy('id');

            // Default inspection warehouse: branch RETURN warehouse if exists, otherwise sale warehouse
            $defaultReturnWarehouse = Warehouse::query()
                ->where('branch_id', $sale->branch_id)
                ->where('type', WarehouseType::RETURN->value)
                ->where('is_active', true)
                ->first() ?? $sale->warehouse;

            $refundTotal = BigDecimal::zero()->toScale(2);
            $preparedItems = [];

            foreach ($items as $idx => $entry) {
                /** @var SaleItem|null $saleItem */
                $saleItem = $saleItems->get((int) ($entry['sale_item_id'] ?? 0));
                if (! $saleItem) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.sale_item_id" => 'Item penjualan tidak ditemukan pada invoice ini.',
                    ]);
                }

                $qty = BigDecimal::of(trim((string) ($entry['quantity'] ?? '0')))->toScale(4);
                if (! $qty->isPositive()) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.quantity" => 'Jumlah retur harus lebih besar dari 0.',
                    ]);
                }

                $returnable = BigDecimal::of($saleItem->returnableQuantity())->toScale(4);
                if ($qty->isGreaterThan($returnable)) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.quantity" => "Jumlah retur ({$qty}) melebihi sisa yang dapat diretur ({$returnable}).",
                    ]);
                }

                $restockWhId = ! empty($entry['restock_warehouse_id'])
                    ? (int) $entry['restock_warehouse_id']
                    : (int) $defaultReturnWarehouse->id;

                $restockWh = Warehouse::query()->where('branch_id', $sale->branch_id)->where('is_active', true)->find($restockWhId);
                if (! $restockWh) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.restock_warehouse_id" => 'Gudang penerimaan retur tidak valid pada cabang ini.',
                    ]);
                }

                $serialIds = [];
                if ($saleItem->variant->product->isSerialized()) {
                    $serialIds = array_values(array_unique(array_map('intval', $entry['serial_ids'] ?? [])));
                    $allowedSerialIds = $saleItem->serials->pluck('id')->map(static fn ($id): int => (int) $id)->all();

                    if (count($serialIds) !== $qty->toInt()) {
                        throw ValidationException::withMessages([
                            "items.{$idx}.serial_ids" => 'Jumlah IMEI retur harus sama dengan quantity.',
                        ]);
                    }

                    foreach ($serialIds as $sid) {
                        if (! in_array($sid, $allowedSerialIds, true)) {
                            throw ValidationException::withMessages([
                                "items.{$idx}.serial_ids" => 'Serial yang dipilih bukan berasal dari item penjualan ini.',
                            ]);
                        }
                    }
                }

                // Proportional refund amount based on net line_total / ordered qty
                $unitNetPrice = BigDecimal::of((string) $saleItem->line_total)
                    ->dividedBy(BigDecimal::of((string) $saleItem->quantity), 4, RoundingMode::HALF_UP);
                $refundAmount = $qty->multipliedBy($unitNetPrice)->toScale(2, RoundingMode::HALF_UP);
                $refundTotal = $refundTotal->plus($refundAmount)->toScale(2);

                $preparedItems[] = [
                    'sale_item_id' => $saleItem->id,
                    'quantity' => (string) $qty,
                    'condition' => strtoupper(trim((string) ($entry['condition'] ?? 'NEEDS_INSPECTION'))),
                    'restock_warehouse_id' => $restockWh->id,
                    'unit_cost' => (string) $saleItem->unit_cost,
                    'refund_amount' => (string) $refundAmount,
                    'serial_ids' => $serialIds,
                ];
            }

            $seq = $this->sequenceService->nextNumber($sale->company, 'SALE_RETURN', 'SR', $sale->branch);

            $saleReturn = SaleReturn::query()->create([
                'company_id' => $sale->company_id,
                'branch_id' => $sale->branch_id,
                'sale_id' => $sale->id,
                'return_number' => $seq->formattedNumber,
                'reason' => trim($reason),
                'status' => SaleReturn::STATUS_PENDING_APPROVAL,
                'refund_total' => (string) $refundTotal,
                'created_by' => $actor->id,
            ]);

            foreach ($preparedItems as $item) {
                $retItem = SaleReturnItem::query()->create([
                    'sale_return_id' => $saleReturn->id,
                    'sale_item_id' => $item['sale_item_id'],
                    'quantity' => $item['quantity'],
                    'condition' => $item['condition'],
                    'restock_warehouse_id' => $item['restock_warehouse_id'],
                    'unit_cost' => $item['unit_cost'],
                    'refund_amount' => $item['refund_amount'],
                ]);

                if ($item['serial_ids'] !== []) {
                    $retItem->serials()->attach($item['serial_ids']);
                }
            }

            return $saleReturn->load(['sale', 'items.saleItem.variant.product', 'items.serials', 'items.restockWarehouse']);
        });
    }

    public function approve(SaleReturn $saleReturn, User $approver): SaleReturn
    {
        if ($saleReturn->status !== SaleReturn::STATUS_PENDING_APPROVAL) {
            throw ValidationException::withMessages([
                'sale_return' => 'Hanya retur berstatus PENDING_APPROVAL yang dapat disetujui.',
            ]);
        }

        $saleReturn->forceFill([
            'status' => SaleReturn::STATUS_APPROVED,
            'approved_by' => $approver->id,
            'approved_at' => now('UTC'),
            'rejected_reason' => null,
        ])->save();

        return $saleReturn->refresh();
    }

    public function reject(SaleReturn $saleReturn, User $approver, string $reason): SaleReturn
    {
        if ($saleReturn->status !== SaleReturn::STATUS_PENDING_APPROVAL) {
            throw ValidationException::withMessages([
                'sale_return' => 'Hanya retur berstatus PENDING_APPROVAL yang dapat ditolak.',
            ]);
        }

        $saleReturn->forceFill([
            'status' => SaleReturn::STATUS_REJECTED,
            'approved_by' => $approver->id,
            'approved_at' => now('UTC'),
            'rejected_reason' => trim($reason),
        ])->save();

        return $saleReturn->refresh();
    }

    /**
     * Post an APPROVED sale return:
     * - Restores returned units into RETURNED status (NOT automatically AVAILABLE; requires inspection!)
     * - Clears active_serial_key on sale_item_serials without altering immutable Sale header
     * - Posts refund payment & balanced reversal journal
     */
    public function post(SaleReturn $saleReturn, User $actor): SaleReturn
    {
        if ($saleReturn->status !== SaleReturn::STATUS_APPROVED) {
            throw ValidationException::withMessages([
                'sale_return' => 'Hanya retur berstatus APPROVED yang dapat diposting.',
            ]);
        }

        return DB::transaction(function () use ($saleReturn, $actor): SaleReturn {
            /** @var SaleReturn $locked */
            $locked = SaleReturn::query()
                ->whereKey($saleReturn->id)
                ->with(['company', 'branch', 'sale', 'items.saleItem.variant.product', 'items.serials', 'items.restockWarehouse'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== SaleReturn::STATUS_APPROVED || $locked->stock_movement_id !== null) {
                throw ValidationException::withMessages([
                    'sale_return' => 'Retur ini sudah diposting sebelumnya.',
                ]);
            }

            $this->contextService->assertUsableForTransaction($locked->company, $locked->branch);

            $movementItems = [];
            $totalReturnedCogs = BigDecimal::zero()->toScale(2);

            foreach ($locked->items as $item) {
                $saleItem = SaleItem::query()->whereKey($item->sale_item_id)->lockForUpdate()->firstOrFail();
                $qty = BigDecimal::of((string) $item->quantity)->toScale(4);
                $returnable = BigDecimal::of($saleItem->returnableQuantity())->toScale(4);

                if ($qty->isGreaterThan($returnable)) {
                    throw ValidationException::withMessages([
                        'sale_return' => 'Jumlah retur melebihi sisa item penjualan yang belum diretur.',
                    ]);
                }

                $unitCost = BigDecimal::of((string) $item->unit_cost)->toScale(2);
                $totalReturnedCogs = $totalReturnedCogs->plus(
                    $qty->multipliedBy($unitCost)->toScale(2, RoundingMode::HALF_UP)
                )->toScale(2);

                $serialIds = $item->serials->pluck('id')->map(static fn ($id): int => (int) $id)->all();

                $entry = [
                    'product_variant_id' => $saleItem->product_variant_id,
                    'from_warehouse_id' => null,
                    'to_warehouse_id' => $item->restock_warehouse_id,
                    'quantity' => (string) $qty,
                    'unit_cost' => (string) $unitCost,
                ];
                if ($serialIds !== []) {
                    $entry['serial_ids'] = $serialIds;
                }
                $movementItems[] = $entry;

                $saleItem->returned_quantity = (string) BigDecimal::of((string) $saleItem->returned_quantity)
                    ->plus($qty)
                    ->toScale(4);
                $saleItem->save();

                if ($serialIds !== []) {
                    DB::table('sale_item_serials')
                        ->where('sale_item_id', $saleItem->id)
                        ->whereIn('product_serial_id', $serialIds)
                        ->update(['active_serial_key' => null]);
                }
            }

            // Stock movement SALE_RETURN transitions SOLD serials -> RETURNED (not AVAILABLE!)
            $movement = $this->ledgerService->postMovement(
                company: $locked->company,
                branch: $locked->branch,
                actor: $actor,
                type: StockMovementType::SALE_RETURN,
                items: $movementItems,
                referenceType: SaleReturn::class,
                referenceId: $locked->id,
                notes: "Retur Penjualan {$locked->return_number} atas {$locked->sale->invoice_number}",
            );

            $finance = $this->financeBootstrap->ensureForCompany($locked->company);
            $accounts = $finance['accounts'];
            $cashMethod = $finance['payment_methods']['CASH'];
            $cashAccount = $finance['financial_accounts']['CASH'];

            $now = now('UTC');
            $refundTotal = BigDecimal::of((string) $locked->refund_total)->toScale(2);

            $receivableReduction = BigDecimal::zero()->toScale(2);
            $receivable = CustomerReceivable::query()
                ->where('sale_id', $locked->sale_id)
                ->lockForUpdate()
                ->first();

            if ($receivable && $refundTotal->isPositive()) {
                $outstanding = BigDecimal::of($receivable->outstandingBalance())->toScale(2);
                if ($outstanding->isPositive()) {
                    $receivableReduction = $refundTotal->isGreaterThan($outstanding)
                        ? $outstanding
                        : $refundTotal;

                    $newPaidTotal = BigDecimal::of((string) $receivable->paid_total)
                        ->plus($receivableReduction)
                        ->toScale(2);
                    $receivableTotal = BigDecimal::of((string) $receivable->total)->toScale(2);

                    $receivable->forceFill([
                        'paid_total' => (string) $newPaidTotal,
                        'status' => $newPaidTotal->isGreaterThanOrEqualTo($receivableTotal) ? 'PAID' : 'PARTIALLY_PAID',
                    ])->save();
                }
            }

            $cashRefund = $refundTotal->minus($receivableReduction)->toScale(2);

            if ($cashRefund->isPositive()) {
                $paySeq = $this->sequenceService->nextNumber($locked->company, 'PAYMENT', 'PAY', $locked->branch);
                $refundPayment = Payment::query()->create([
                    'company_id' => $locked->company_id,
                    'branch_id' => $locked->branch_id,
                    'payment_number' => $paySeq->formattedNumber,
                    'direction' => Payment::DIRECTION_OUT,
                    'payment_method_id' => $cashMethod->id,
                    'financial_account_id' => $cashAccount->id,
                    'amount' => (string) $cashRefund,
                    'paid_at' => $now,
                    'status' => 'POSTED',
                    'reference_type' => SaleReturn::class,
                    'reference_id' => $locked->id,
                    'created_by' => $actor->id,
                ]);

                PaymentAllocation::query()->create([
                    'payment_id' => $refundPayment->id,
                    'allocatable_type' => SaleReturn::class,
                    'allocatable_id' => $locked->id,
                    'amount' => (string) $cashRefund,
                ]);
            }

            $journalLines = [];
            if ($refundTotal->isPositive()) {
                $journalLines[] = [
                    'account_id' => $accounts[CoreFinanceBootstrapService::ACC_SALES_RETURN]->id,
                    'debit' => (string) $refundTotal,
                    'description' => "Retur Penjualan {$locked->return_number}",
                ];

                if ($receivableReduction->isPositive()) {
                    $journalLines[] = [
                        'account_id' => $accounts[CoreFinanceBootstrapService::ACC_RECEIVABLE]->id,
                        'credit' => (string) $receivableReduction,
                        'description' => "Pengurangan Piutang Retur {$locked->return_number}",
                    ];
                }

                if ($cashRefund->isPositive()) {
                    $journalLines[] = [
                        'account_id' => $cashAccount->account_id,
                        'credit' => (string) $cashRefund,
                        'description' => "Refund Kas {$locked->return_number}",
                    ];
                }
            }

            if ($totalReturnedCogs->isPositive()) {
                $journalLines[] = [
                    'account_id' => $accounts[CoreFinanceBootstrapService::ACC_INVENTORY]->id,
                    'debit' => (string) $totalReturnedCogs,
                    'description' => "Pemulihan Persediaan Retur {$locked->return_number}",
                ];
                $journalLines[] = [
                    'account_id' => $accounts[CoreFinanceBootstrapService::ACC_COGS]->id,
                    'credit' => (string) $totalReturnedCogs,
                    'description' => "Pembalikan HPP {$locked->return_number}",
                ];
            }

            $journal = $journalLines !== []
                ? $this->journalService->postBalancedJournal(
                    company: $locked->company,
                    branch: $locked->branch,
                    actor: $actor,
                    description: "Retur Penjualan {$locked->return_number}",
                    lines: $journalLines,
                    sourceType: SaleReturn::class,
                    sourceId: $locked->id,
                    transactionDate: $now,
                )
                : null;

            $locked->forceFill([
                'status' => SaleReturn::STATUS_POSTED,
                'posted_at' => $now,
                'stock_movement_id' => $movement->id,
                'financial_transaction_id' => $journal?->id,
            ])->save();

            app(AuditLoggerService::class)->log(
                companyId: $locked->company_id,
                module: 'sales',
                action: 'sale_return.posted',
                subjectType: SaleReturn::class,
                subjectId: $locked->id,
                actor: $actor,
                branchId: $locked->branch_id,
                newValues: [
                    'return_number' => $locked->return_number,
                    'sale_id' => $locked->sale_id,
                    'refund_total' => (string) $locked->refund_total,
                ],
            );

            return $locked->refresh()->load(['sale', 'movement', 'journal.lines.account', 'items.serials']);
        });
    }
}
