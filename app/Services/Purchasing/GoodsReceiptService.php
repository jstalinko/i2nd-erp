<?php

namespace App\Services\Purchasing;

use App\Enums\PurchaseOrderStatus;
use App\Enums\StockMovementType;
use App\Enums\SupplierInvoiceStatus;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\SupplierInvoice;
use App\Models\User;
use App\Services\Foundation\ActiveContextService;
use App\Services\Foundation\DocumentSequenceService;
use App\Services\Inventory\StockLedgerService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GoodsReceiptService
{
    public function __construct(
        private readonly DocumentSequenceService $sequenceService,
        private readonly ActiveContextService $contextService,
        private readonly StockLedgerService $ledgerService,
    ) {}

    /**
     * Create and atomically post a Goods Receipt against an approved PO (supports partial receipts).
     *
     * @param  list<array{purchase_order_item_id: int, qty_received: string, unit_cost?: ?string, new_serials?: list<array<string, mixed>>}>  $items
     */
    public function createAndPost(
        PurchaseOrder $po,
        User $actor,
        array $items,
        ?Carbon $receivedAt = null,
        ?string $notes = null,
        bool $allowOverReceipt = false,
    ): GoodsReceipt {
        if ($items === []) {
            throw ValidationException::withMessages([
                'items' => 'Penerimaan barang harus memiliki minimal satu item.',
            ]);
        }

        if ($allowOverReceipt && ! $actor->hasPermission('purchases.approve', $po->branch_id)) {
            throw ValidationException::withMessages([
                'allow_over_receipt' => 'Anda tidak memiliki izin override over-receipt (memerlukan purchases.approve).',
            ]);
        }

        return DB::transaction(function () use ($po, $actor, $items, $receivedAt, $notes, $allowOverReceipt): GoodsReceipt {
            /** @var PurchaseOrder $lockedPo */
            $lockedPo = PurchaseOrder::query()
                ->whereKey($po->id)
                ->with(['company', 'branch', 'warehouse', 'supplier'])
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedPo->status->canReceiveGoods()) {
                throw ValidationException::withMessages([
                    'purchase_order' => "PO berstatus {$lockedPo->status->value} tidak dapat menerima barang (wajib APPROVED atau PARTIALLY_RECEIVED).",
                ]);
            }

            $this->contextService->assertUsableForTransaction($lockedPo->company, $lockedPo->branch, $lockedPo->warehouse);

            $poItems = PurchaseOrderItem::query()
                ->where('purchase_order_id', $lockedPo->id)
                ->with(['variant.product', 'variant.unit'])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $movementItems = [];
            $receiptItemPayloads = [];
            $totalCost = BigDecimal::zero()->toScale(2);
            $seenPoItemIds = [];

            foreach ($items as $idx => $entry) {
                $poItemId = (int) ($entry['purchase_order_item_id'] ?? 0);
                if (in_array($poItemId, $seenPoItemIds, true)) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.purchase_order_item_id" => 'Item PO yang sama tidak boleh diduplikasi dalam satu goods receipt.',
                    ]);
                }
                $seenPoItemIds[] = $poItemId;

                /** @var PurchaseOrderItem|null $poItem */
                $poItem = $poItems->get($poItemId);
                if (! $poItem) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.purchase_order_item_id" => 'Item PO tidak ditemukan pada Purchase Order ini.',
                    ]);
                }

                $qtyReceived = BigDecimal::of(trim((string) ($entry['qty_received'] ?? '0')))->toScale(4);
                if (! $qtyReceived->isPositive()) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.qty_received" => 'Jumlah diterima harus lebih besar dari 0.',
                    ]);
                }

                $outstanding = BigDecimal::of($poItem->outstandingQuantity())->toScale(4);
                if ($qtyReceived->isGreaterThan($outstanding) && ! $allowOverReceipt) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.qty_received" => "Jumlah diterima ({$qtyReceived}) melebihi sisa outstanding PO ({$outstanding}).",
                    ]);
                }

                // Default unit cost = net line cost / ordered qty (or unit_price)
                $defaultCost = BigDecimal::of((string) $poItem->unit_price)->toScale(2);
                $unitCost = isset($entry['unit_cost']) && trim((string) $entry['unit_cost']) !== ''
                    ? BigDecimal::of(trim((string) $entry['unit_cost']))->toScale(2)
                    : $defaultCost;

                $lineCost = $qtyReceived->multipliedBy($unitCost)->toScale(2, RoundingMode::HALF_UP);
                $totalCost = $totalCost->plus($lineCost)->toScale(2);

                $movementEntry = [
                    'product_variant_id' => $poItem->product_variant_id,
                    'from_warehouse_id' => null,
                    'to_warehouse_id' => $lockedPo->warehouse_id,
                    'quantity' => (string) $qtyReceived,
                    'unit_cost' => (string) $unitCost,
                ];

                if ($poItem->variant->product->isSerialized()) {
                    $movementEntry['new_serials'] = $entry['new_serials'] ?? [];
                }

                $movementItems[] = $movementEntry;
                $receiptItemPayloads[] = [
                    'po_item' => $poItem,
                    'qty_expected' => (string) $outstanding,
                    'qty_received' => (string) $qtyReceived,
                    'unit_cost' => (string) $unitCost,
                ];
            }

            $now = now('UTC');
            $effectiveReceivedAt = $receivedAt?->copy()->utc() ?? $now;
            $generated = $this->sequenceService->nextNumber($lockedPo->company, 'GOODS_RECEIPT', 'GR', $lockedPo->branch);

            $receipt = GoodsReceipt::query()->create([
                'company_id' => $lockedPo->company_id,
                'branch_id' => $lockedPo->branch_id,
                'warehouse_id' => $lockedPo->warehouse_id,
                'purchase_order_id' => $lockedPo->id,
                'receipt_number' => $generated->formattedNumber,
                'received_at' => $effectiveReceivedAt,
                'status' => GoodsReceipt::STATUS_DRAFT,
                'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
                'received_by' => $actor->id,
                'total_cost' => (string) $totalCost,
            ]);

            $movement = $this->ledgerService->postMovement(
                company: $lockedPo->company,
                branch: $lockedPo->branch,
                actor: $actor,
                type: StockMovementType::RECEIPT,
                items: $movementItems,
                referenceType: GoodsReceipt::class,
                referenceId: $receipt->id,
                notes: "Goods Receipt {$receipt->receipt_number} untuk {$lockedPo->po_number}",
            );

            $movementItemsList = $movement->items->values();

            foreach ($receiptItemPayloads as $idx => $payload) {
                /** @var PurchaseOrderItem $poItem */
                $poItem = $payload['po_item'];

                $grItem = GoodsReceiptItem::query()->create([
                    'goods_receipt_id' => $receipt->id,
                    'purchase_order_item_id' => $poItem->id,
                    'product_variant_id' => $poItem->product_variant_id,
                    'qty_expected' => $payload['qty_expected'],
                    'qty_received' => $payload['qty_received'],
                    'returned_qty' => '0.0000',
                    'unit_cost' => $payload['unit_cost'],
                ]);

                $matchingMovementItem = $movementItemsList->get($idx);
                if ($matchingMovementItem && $matchingMovementItem->serials->isNotEmpty()) {
                    $grItem->serials()->attach($matchingMovementItem->serials->pluck('id')->all());
                }

                // Update PO item received_quantity
                $poItem->received_quantity = (string) BigDecimal::of((string) $poItem->received_quantity)
                    ->plus(BigDecimal::of($payload['qty_received']))
                    ->toScale(4);
                $poItem->save();
            }

            $receipt->forceFill([
                'status' => GoodsReceipt::STATUS_POSTED,
                'posted_at' => $now,
                'stock_movement_id' => $movement->id,
            ])->save();

            // Refresh PO status (PARTIALLY_RECEIVED vs RECEIVED)
            $allFulfilled = $poItems->every(static function (PurchaseOrderItem $item): bool {
                return BigDecimal::of((string) $item->received_quantity)
                    ->isGreaterThanOrEqualTo(BigDecimal::of((string) $item->quantity));
            });

            $lockedPo->forceFill([
                'status' => $allFulfilled
                    ? PurchaseOrderStatus::RECEIVED->value
                    : PurchaseOrderStatus::PARTIALLY_RECEIVED->value,
                'posted_at' => $lockedPo->posted_at ?? $now,
            ])->save();

            // Create supplier payable record (SupplierInvoice) per receipt policy
            $invoiceSeq = $this->sequenceService->nextNumber($lockedPo->company, 'SUPPLIER_INVOICE', 'AP', $lockedPo->branch);
            $termsDays = (int) ($lockedPo->supplier?->payment_terms_days ?? 0);

            SupplierInvoice::query()->create([
                'company_id' => $lockedPo->company_id,
                'branch_id' => $lockedPo->branch_id,
                'supplier_id' => $lockedPo->supplier_id,
                'purchase_order_id' => $lockedPo->id,
                'goods_receipt_id' => $receipt->id,
                'invoice_number' => $invoiceSeq->formattedNumber,
                'invoice_date' => $effectiveReceivedAt->toDateString(),
                'due_date' => $effectiveReceivedAt->copy()->addDays($termsDays)->toDateString(),
                'total' => (string) $totalCost,
                'credit_note_total' => '0.00',
                'paid_total' => '0.00',
                'status' => SupplierInvoiceStatus::OPEN->value,
            ]);

            return $receipt->refresh()->load([
                'purchaseOrder.supplier',
                'warehouse.branch',
                'movement',
                'supplierInvoice',
                'items.variant.product',
                'items.serials',
            ]);
        }, 5);
    }
}
