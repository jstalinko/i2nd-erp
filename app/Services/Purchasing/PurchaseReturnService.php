<?php

namespace App\Services\Purchasing;

use App\Enums\SerialStatus;
use App\Enums\StockMovementType;
use App\Enums\SupplierInvoiceStatus;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\ProductSerial;
use App\Models\PurchaseReturn;
use App\Models\PurchaseReturnItem;
use App\Models\SupplierInvoice;
use App\Models\User;
use App\Services\Foundation\ActiveContextService;
use App\Services\Foundation\DocumentSequenceService;
use App\Services\Inventory\StockLedgerService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PurchaseReturnService
{
    public function __construct(
        private readonly DocumentSequenceService $sequenceService,
        private readonly ActiveContextService $contextService,
        private readonly StockLedgerService $ledgerService,
    ) {}

    /**
     * Create and post a supplier purchase return from a posted GoodsReceipt.
     *
     * @param  list<array{goods_receipt_item_id: int, quantity: string, serial_ids?: list<int>}>  $items
     */
    public function createAndPost(
        GoodsReceipt $receipt,
        User $actor,
        string $reason,
        array $items,
    ): PurchaseReturn {
        if (trim($reason) === '') {
            throw ValidationException::withMessages([
                'reason' => 'Alasan retur pembelian wajib diisi.',
            ]);
        }

        if ($items === []) {
            throw ValidationException::withMessages([
                'items' => 'Retur pembelian harus memiliki minimal satu item.',
            ]);
        }

        return DB::transaction(function () use ($receipt, $actor, $reason, $items): PurchaseReturn {
            /** @var GoodsReceipt $lockedReceipt */
            $lockedReceipt = GoodsReceipt::query()
                ->whereKey($receipt->id)
                ->with(['company', 'branch', 'warehouse', 'purchaseOrder.supplier', 'supplierInvoice'])
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedReceipt->isPosted()) {
                throw ValidationException::withMessages([
                    'goods_receipt' => 'Retur hanya dapat dibuat dari goods receipt yang sudah POSTED.',
                ]);
            }

            $this->contextService->assertUsableForTransaction(
                $lockedReceipt->company,
                $lockedReceipt->branch,
                $lockedReceipt->warehouse
            );

            $grItems = GoodsReceiptItem::query()
                ->where('goods_receipt_id', $lockedReceipt->id)
                ->with(['variant.product', 'serials'])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $movementItems = [];
            $returnItemPayloads = [];
            $returnTotal = BigDecimal::zero()->toScale(2);

            foreach ($items as $idx => $entry) {
                $grItemId = (int) ($entry['goods_receipt_item_id'] ?? 0);
                /** @var GoodsReceiptItem|null $grItem */
                $grItem = $grItems->get($grItemId);

                if (! $grItem) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.goods_receipt_item_id" => 'Item goods receipt tidak ditemukan.',
                    ]);
                }

                $qty = BigDecimal::of(trim((string) ($entry['quantity'] ?? '0')))->toScale(4);
                if (! $qty->isPositive()) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.quantity" => 'Jumlah retur harus lebih besar dari 0.',
                    ]);
                }

                $returnable = BigDecimal::of($grItem->returnableQuantity())->toScale(4);
                if ($qty->isGreaterThan($returnable)) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.quantity" => "Jumlah retur ({$qty}) melebihi jumlah yang diterima dan belum diretur ({$returnable}).",
                    ]);
                }

                $serialIds = [];
                if ($grItem->variant->product->isSerialized()) {
                    $serialIds = array_values(array_unique(array_map('intval', $entry['serial_ids'] ?? [])));
                    $allowedSerialIds = $grItem->serials->pluck('id')->map(static fn ($id): int => (int) $id)->all();

                    if (count($serialIds) !== $qty->toInt()) {
                        throw ValidationException::withMessages([
                            "items.{$idx}.serial_ids" => 'Jumlah IMEI yang dipilih untuk retur harus sama dengan quantity.',
                        ]);
                    }

                    foreach ($serialIds as $sid) {
                        if (! in_array($sid, $allowedSerialIds, true)) {
                            throw ValidationException::withMessages([
                                "items.{$idx}.serial_ids" => 'Serial yang dipilih bukan berasal dari goods receipt item ini.',
                            ]);
                        }

                        $serial = ProductSerial::query()->find($sid);
                        if (! $serial || $serial->status !== SerialStatus::AVAILABLE || (int) $serial->warehouse_id !== (int) $lockedReceipt->warehouse_id) {
                            throw ValidationException::withMessages([
                                "items.{$idx}.serial_ids" => 'Serial tidak dalam status AVAILABLE di gudang penerimaan untuk diretur.',
                            ]);
                        }
                    }
                }

                $unitCost = BigDecimal::of((string) $grItem->unit_cost)->toScale(2);
                $lineTotal = $qty->multipliedBy($unitCost)->toScale(2, RoundingMode::HALF_UP);
                $returnTotal = $returnTotal->plus($lineTotal)->toScale(2);

                $movementEntry = [
                    'product_variant_id' => $grItem->product_variant_id,
                    'from_warehouse_id' => $lockedReceipt->warehouse_id,
                    'to_warehouse_id' => null,
                    'quantity' => (string) $qty,
                    'unit_cost' => (string) $unitCost,
                ];

                if ($serialIds !== []) {
                    $movementEntry['serial_ids'] = $serialIds;
                }

                $movementItems[] = $movementEntry;
                $returnItemPayloads[] = [
                    'gr_item' => $grItem,
                    'quantity' => (string) $qty,
                    'unit_cost' => (string) $unitCost,
                    'line_total' => (string) $lineTotal,
                    'serial_ids' => $serialIds,
                ];
            }

            $now = now('UTC');
            $generated = $this->sequenceService->nextNumber($lockedReceipt->company, 'PURCHASE_RETURN', 'PR', $lockedReceipt->branch);

            $purchaseReturn = PurchaseReturn::query()->create([
                'company_id' => $lockedReceipt->company_id,
                'branch_id' => $lockedReceipt->branch_id,
                'warehouse_id' => $lockedReceipt->warehouse_id,
                'supplier_id' => $lockedReceipt->purchaseOrder->supplier_id,
                'goods_receipt_id' => $lockedReceipt->id,
                'return_number' => $generated->formattedNumber,
                'reason' => trim($reason),
                'status' => PurchaseReturn::STATUS_DRAFT,
                'total' => (string) $returnTotal,
                'created_by' => $actor->id,
            ]);

            $movement = $this->ledgerService->postMovement(
                company: $lockedReceipt->company,
                branch: $lockedReceipt->branch,
                actor: $actor,
                type: StockMovementType::ADJUSTMENT,
                items: $movementItems,
                referenceType: PurchaseReturn::class,
                referenceId: $purchaseReturn->id,
                notes: "Retur Pembelian {$purchaseReturn->return_number}: {$purchaseReturn->reason}",
            );

            foreach ($returnItemPayloads as $payload) {
                /** @var GoodsReceiptItem $grItem */
                $grItem = $payload['gr_item'];

                $retItem = PurchaseReturnItem::query()->create([
                    'purchase_return_id' => $purchaseReturn->id,
                    'goods_receipt_item_id' => $grItem->id,
                    'product_variant_id' => $grItem->product_variant_id,
                    'quantity' => $payload['quantity'],
                    'unit_cost' => $payload['unit_cost'],
                    'line_total' => $payload['line_total'],
                ]);

                if ($payload['serial_ids'] !== []) {
                    $retItem->serials()->attach($payload['serial_ids']);
                }

                $grItem->returned_qty = (string) BigDecimal::of((string) $grItem->returned_qty)
                    ->plus(BigDecimal::of($payload['quantity']))
                    ->toScale(4);
                $grItem->save();
            }

            $purchaseReturn->forceFill([
                'status' => PurchaseReturn::STATUS_POSTED,
                'stock_movement_id' => $movement->id,
                'posted_by' => $actor->id,
                'posted_at' => $now,
            ])->save();

            // Reduce supplier payable via credit_note_total on linked SupplierInvoice
            if ($lockedReceipt->supplierInvoice) {
                /** @var SupplierInvoice $invoice */
                $invoice = SupplierInvoice::query()
                    ->whereKey($lockedReceipt->supplierInvoice->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $newCredit = BigDecimal::of((string) $invoice->credit_note_total)
                    ->plus($returnTotal)
                    ->toScale(2);

                $invoice->credit_note_total = (string) $newCredit;

                if (BigDecimal::of($invoice->outstandingBalance())->isZero()) {
                    $invoice->status = SupplierInvoiceStatus::PAID;
                }

                $invoice->save();
            }

            return $purchaseReturn->refresh()->load([
                'supplier',
                'goodsReceipt.supplierInvoice',
                'movement',
                'items.variant.product',
                'items.serials',
            ]);
        }, 5);
    }
}
