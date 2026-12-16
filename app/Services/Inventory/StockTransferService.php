<?php

namespace App\Services\Inventory;

use App\Enums\SerialStatus;
use App\Enums\StockMovementType;
use App\Enums\StockTransferStatus;
use App\Enums\WarehouseType;
use App\Models\Branch;
use App\Models\Company;
use App\Models\ProductSerial;
use App\Models\ProductVariant;
use App\Models\StockBalance;
use App\Models\StockTransfer;
use App\Models\StockTransferDiscrepancy;
use App\Models\StockTransferItem;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Catalog\ProductCatalogService;
use App\Services\Foundation\ActiveContextService;
use App\Services\Foundation\DocumentSequenceService;
use Brick\Math\BigDecimal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockTransferService
{
    public function __construct(
        private readonly DocumentSequenceService $sequenceService,
        private readonly ActiveContextService $contextService,
        private readonly ProductCatalogService $catalogService,
        private readonly StockLedgerService $ledgerService,
    ) {}

    /**
     * Create a DRAFT stock transfer between two distinct active warehouses in the same company.
     *
     * @param  list<array{product_variant_id: int, quantity: string, serial_ids?: list<int>}>  $items
     */
    public function create(
        Company $company,
        Warehouse $sourceWarehouse,
        Warehouse $destinationWarehouse,
        User $requester,
        array $items,
        ?string $notes = null,
    ): StockTransfer {
        if ((int) $sourceWarehouse->id === (int) $destinationWarehouse->id) {
            throw ValidationException::withMessages([
                'destination_warehouse_id' => 'Gudang asal dan gudang tujuan harus berbeda.',
            ]);
        }

        $sourceWarehouse->loadMissing('branch');
        $destinationWarehouse->loadMissing('branch');

        $this->contextService->assertUsableForTransaction($company, $sourceWarehouse->branch, $sourceWarehouse);
        $this->contextService->assertUsableForTransaction($company, $destinationWarehouse->branch, $destinationWarehouse);

        if ($items === []) {
            throw ValidationException::withMessages([
                'items' => 'Transfer stok harus memiliki minimal satu item.',
            ]);
        }

        return DB::transaction(function () use ($company, $sourceWarehouse, $destinationWarehouse, $requester, $items, $notes): StockTransfer {
            $seenVariants = [];
            $prepared = [];

            foreach ($items as $idx => $entry) {
                $variantId = (int) ($entry['product_variant_id'] ?? 0);
                if (in_array($variantId, $seenVariants, true)) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.product_variant_id" => 'Varian produk yang sama tidak boleh duplikat dalam satu transfer.',
                    ]);
                }
                $seenVariants[] = $variantId;

                /** @var ProductVariant|null $variant */
                $variant = ProductVariant::query()->with(['product', 'unit'])->find($variantId);
                if (! $variant || (int) $variant->product->company_id !== (int) $company->id) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.product_variant_id" => 'Varian produk tidak valid untuk perusahaan ini.',
                    ]);
                }

                $this->catalogService->assertVariantUsableForTransaction($variant);

                $qtyStr = trim((string) ($entry['quantity'] ?? ''));
                if ($qtyStr === '' || ! preg_match('/^\d+(\.\d{1,4})?$/', $qtyStr)) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.quantity" => 'Quantity transfer harus berupa angka positif.',
                    ]);
                }

                $qty = BigDecimal::of($qtyStr)->toScale(4);
                if (! $qty->isPositive()) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.quantity" => 'Quantity transfer harus lebih besar dari 0.',
                    ]);
                }

                // Validate available stock in source warehouse
                $balance = StockBalance::query()
                    ->where('warehouse_id', $sourceWarehouse->id)
                    ->where('product_variant_id', $variant->id)
                    ->first();

                $available = BigDecimal::of($balance ? $balance->availableQuantity() : '0.0000')->toScale(4);
                if ($qty->isGreaterThan($available)) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.quantity" => "Stok tersedia di {$sourceWarehouse->code} tidak mencukupi (tersedia: {$available}, diminta: {$qty}).",
                    ]);
                }

                $serialIds = [];
                if ($variant->product->isSerialized()) {
                    if ($qty->stripTrailingZeros()->getScale() > 0) {
                        throw ValidationException::withMessages([
                            "items.{$idx}.quantity" => 'Quantity untuk produk serialized harus bilangan bulat.',
                        ]);
                    }

                    $serialIds = array_values(array_unique(array_map('intval', $entry['serial_ids'] ?? [])));
                    if (count($serialIds) !== $qty->toInt()) {
                        throw ValidationException::withMessages([
                            "items.{$idx}.serial_ids" => 'Jumlah IMEI yang dipilih harus sama dengan quantity.',
                        ]);
                    }

                    $serials = ProductSerial::query()->whereIn('id', $serialIds)->get();
                    if ($serials->count() !== count($serialIds)) {
                        throw ValidationException::withMessages([
                            "items.{$idx}.serial_ids" => 'Sebagian IMEI tidak ditemukan.',
                        ]);
                    }

                    foreach ($serials as $serial) {
                        if ((int) $serial->warehouse_id !== (int) $sourceWarehouse->id
                            || (int) $serial->product_variant_id !== (int) $variant->id
                            || $serial->status !== SerialStatus::AVAILABLE) {
                            throw ValidationException::withMessages([
                                "items.{$idx}.serial_ids" => "IMEI {$serial->imei1} tidak tersedia di gudang {$sourceWarehouse->code} (status: {$serial->status->value}).",
                            ]);
                        }
                    }
                }

                $prepared[] = [
                    'product_variant_id' => $variant->id,
                    'quantity' => (string) $qty,
                    'serial_ids' => $serialIds,
                ];
            }

            $seq = $this->sequenceService->nextNumber($company, 'STOCK_TRANSFER', 'TRF', $sourceWarehouse->branch);

            $transfer = StockTransfer::query()->create([
                'company_id' => $company->id,
                'transfer_number' => $seq->formattedNumber,
                'source_warehouse_id' => $sourceWarehouse->id,
                'destination_warehouse_id' => $destinationWarehouse->id,
                'requested_by' => $requester->id,
                'status' => StockTransferStatus::DRAFT,
                'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
                'requested_at' => now('UTC'),
            ]);

            foreach ($prepared as $item) {
                $tItem = StockTransferItem::query()->create([
                    'stock_transfer_id' => $transfer->id,
                    'product_variant_id' => $item['product_variant_id'],
                    'quantity' => $item['quantity'],
                    'received_quantity' => '0.0000',
                    'discrepancy_quantity' => '0.0000',
                ]);

                if ($item['serial_ids'] !== []) {
                    $pivotData = [];
                    foreach ($item['serial_ids'] as $sid) {
                        $pivotData[$sid] = ['status' => 'PENDING'];
                    }
                    $tItem->serials()->attach($pivotData);
                }
            }

            return $transfer->load(['sourceWarehouse.branch', 'destinationWarehouse.branch', 'items.variant.product', 'items.serials']);
        });
    }

    public function submit(StockTransfer $transfer): StockTransfer
    {
        if ($transfer->status !== StockTransferStatus::DRAFT) {
            throw ValidationException::withMessages([
                'transfer' => 'Hanya transfer berstatus DRAFT yang dapat diajukan untuk approval.',
            ]);
        }

        $transfer->forceFill([
            'status' => StockTransferStatus::PENDING_APPROVAL,
        ])->save();

        return $transfer->refresh();
    }

    public function approve(StockTransfer $transfer, User $approver): StockTransfer
    {
        if ($transfer->status !== StockTransferStatus::PENDING_APPROVAL) {
            throw ValidationException::withMessages([
                'transfer' => 'Hanya transfer berstatus PENDING_APPROVAL yang dapat disetujui.',
            ]);
        }

        $this->assertMakerChecker($transfer->requested_by, $approver->id);

        $transfer->forceFill([
            'status' => StockTransferStatus::APPROVED,
            'approved_by' => $approver->id,
            'approved_at' => now('UTC'),
            'rejected_reason' => null,
        ])->save();

        return $transfer->refresh();
    }

    public function reject(StockTransfer $transfer, User $approver, string $reason): StockTransfer
    {
        if ($transfer->status !== StockTransferStatus::PENDING_APPROVAL) {
            throw ValidationException::withMessages([
                'transfer' => 'Hanya transfer berstatus PENDING_APPROVAL yang dapat ditolak.',
            ]);
        }

        $this->assertMakerChecker($transfer->requested_by, $approver->id);

        if (trim($reason) === '') {
            throw ValidationException::withMessages([
                'reason' => 'Alasan penolakan wajib diisi.',
            ]);
        }

        $transfer->forceFill([
            'status' => StockTransferStatus::REJECTED,
            'approved_by' => $approver->id,
            'approved_at' => now('UTC'),
            'rejected_reason' => trim($reason),
        ])->save();

        return $transfer->refresh();
    }

    public function cancel(StockTransfer $transfer): StockTransfer
    {
        if (! in_array($transfer->status, [
            StockTransferStatus::DRAFT,
            StockTransferStatus::PENDING_APPROVAL,
            StockTransferStatus::APPROVED,
        ], true)) {
            throw ValidationException::withMessages([
                'transfer' => 'Transfer yang sudah dikirim atau selesai tidak dapat dibatalkan.',
            ]);
        }

        $transfer->forceFill([
            'status' => StockTransferStatus::CANCELLED,
        ])->save();

        return $transfer->refresh();
    }

    /**
     * Post Shipment: deducts source warehouse stock, moves stock & serials to transit warehouse (status IN_TRANSIT).
     */
    public function ship(StockTransfer $transfer, User $shipper): StockTransfer
    {
        return DB::transaction(function () use ($transfer, $shipper): StockTransfer {
            /** @var StockTransfer $locked */
            $locked = StockTransfer::query()
                ->whereKey($transfer->id)
                ->with(['company', 'sourceWarehouse.branch', 'destinationWarehouse.branch', 'items.variant.product', 'items.serials'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== StockTransferStatus::APPROVED || $locked->ship_movement_id !== null) {
                throw ValidationException::withMessages([
                    'transfer' => 'Hanya transfer berstatus APPROVED yang dapat dikirim (shipment).',
                ]);
            }

            $sourceWh = $locked->sourceWarehouse;
            $destWh = $locked->destinationWarehouse;
            $transitWh = $this->resolveOrCreateTransitWarehouse($sourceWh->branch, $sourceWh->id, $destWh->id);

            $movementItems = [];
            foreach ($locked->items as $item) {
                $entry = [
                    'product_variant_id' => $item->product_variant_id,
                    'from_warehouse_id' => $sourceWh->id,
                    'to_warehouse_id' => $transitWh->id,
                    'quantity' => (string) $item->quantity,
                ];

                if ($item->variant->product->isSerialized()) {
                    $entry['serial_ids'] = $item->serials->pluck('id')->map(static fn ($id): int => (int) $id)->all();
                }

                $movementItems[] = $entry;
            }

            // Atomically deduct source -> transit and move serials to IN_TRANSIT
            $movement = $this->ledgerService->postMovement(
                company: $locked->company,
                branch: $sourceWh->branch,
                actor: $shipper,
                type: StockMovementType::TRANSFER_OUT,
                items: $movementItems,
                referenceType: StockTransfer::class,
                referenceId: $locked->id,
                notes: "Pengiriman Transfer {$locked->transfer_number} ({$sourceWh->code} -> {$destWh->code})",
            );

            $movementItemsByVariant = $movement->items->keyBy('product_variant_id');

            foreach ($locked->items as $item) {
                $mItem = $movementItemsByVariant->get($item->product_variant_id);
                if ($mItem && $mItem->unit_cost !== null) {
                    $item->unit_cost = (string) $mItem->unit_cost;
                    $item->save();
                }

                if ($item->serials->isNotEmpty()) {
                    DB::table('stock_transfer_serials')
                        ->where('stock_transfer_item_id', $item->id)
                        ->update(['status' => 'IN_TRANSIT', 'updated_at' => now('UTC')]);
                }
            }

            $locked->forceFill([
                'status' => StockTransferStatus::IN_TRANSIT,
                'transit_warehouse_id' => $transitWh->id,
                'shipped_by' => $shipper->id,
                'shipped_at' => now('UTC'),
                'ship_movement_id' => $movement->id,
            ])->save();

            return $locked->refresh()->load(['sourceWarehouse', 'transitWarehouse', 'destinationWarehouse', 'shipMovement', 'items.serials']);
        });
    }

    /**
     * Post full or partial receipt at destination warehouse (transit -> destination).
     *
     * @param  list<array{stock_transfer_item_id: int, quantity: string, serial_ids?: list<int>}>  $items
     */
    public function receive(StockTransfer $transfer, User $receiver, array $items): StockTransfer
    {
        if ($items === []) {
            throw ValidationException::withMessages([
                'items' => 'Minimal satu item harus diterima.',
            ]);
        }

        return DB::transaction(function () use ($transfer, $receiver, $items): StockTransfer {
            /** @var StockTransfer $locked */
            $locked = StockTransfer::query()
                ->whereKey($transfer->id)
                ->with(['company', 'sourceWarehouse.branch', 'transitWarehouse.branch', 'destinationWarehouse.branch', 'items.variant.product', 'items.serials'])
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($locked->status, [StockTransferStatus::IN_TRANSIT, StockTransferStatus::PARTIALLY_RECEIVED], true)) {
                throw ValidationException::withMessages([
                    'transfer' => 'Penerimaan hanya dapat dilakukan untuk transfer berstatus IN_TRANSIT atau PARTIALLY_RECEIVED.',
                ]);
            }

            $transitWh = $locked->transitWarehouse;
            $destWh = $locked->destinationWarehouse;
            if (! $transitWh) {
                throw ValidationException::withMessages([
                    'transfer' => 'Gudang transit tidak ditemukan pada dokumen transfer ini.',
                ]);
            }

            $itemsById = $locked->items->keyBy('id');
            $movementItems = [];
            $receiptUpdates = [];

            foreach ($items as $idx => $entry) {
                /** @var StockTransferItem|null $tItem */
                $tItem = $itemsById->get((int) ($entry['stock_transfer_item_id'] ?? 0));
                if (! $tItem) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.stock_transfer_item_id" => 'Item transfer tidak ditemukan.',
                    ]);
                }

                $qtyStr = trim((string) ($entry['quantity'] ?? ''));
                if ($qtyStr === '' || ! preg_match('/^\d+(\.\d{1,4})?$/', $qtyStr)) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.quantity" => 'Quantity penerimaan harus berupa angka positif.',
                    ]);
                }

                $qty = BigDecimal::of($qtyStr)->toScale(4);
                if (! $qty->isPositive()) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.quantity" => 'Quantity penerimaan harus lebih besar dari 0.',
                    ]);
                }

                $remaining = BigDecimal::of($tItem->remainingTransitQuantity())->toScale(4);
                if ($qty->isGreaterThan($remaining)) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.quantity" => "Quantity penerimaan ({$qty}) melebihi sisa barang di transit ({$remaining}).",
                    ]);
                }

                $serialIds = [];
                if ($tItem->variant->product->isSerialized()) {
                    if ($qty->stripTrailingZeros()->getScale() > 0) {
                        throw ValidationException::withMessages([
                            "items.{$idx}.quantity" => 'Quantity penerimaan produk serialized harus bilangan bulat.',
                        ]);
                    }

                    $serialIds = array_values(array_unique(array_map('intval', $entry['serial_ids'] ?? [])));
                    if (count($serialIds) !== $qty->toInt()) {
                        throw ValidationException::withMessages([
                            "items.{$idx}.serial_ids" => 'Jumlah IMEI yang diterima harus sama dengan quantity.',
                        ]);
                    }

                    $inTransitSerialIds = $tItem->serials
                        ->filter(static fn (ProductSerial $s): bool => $s->pivot?->status === 'IN_TRANSIT')
                        ->pluck('id')
                        ->map(static fn ($id): int => (int) $id)
                        ->all();

                    foreach ($serialIds as $sid) {
                        if (! in_array($sid, $inTransitSerialIds, true)) {
                            throw ValidationException::withMessages([
                                "items.{$idx}.serial_ids" => 'Sebagian IMEI yang dipilih tidak berstatus IN_TRANSIT pada item transfer ini.',
                            ]);
                        }
                    }
                }

                $moveEntry = [
                    'product_variant_id' => $tItem->product_variant_id,
                    'from_warehouse_id' => $transitWh->id,
                    'to_warehouse_id' => $destWh->id,
                    'quantity' => (string) $qty,
                    'unit_cost' => $tItem->unit_cost !== null ? (string) $tItem->unit_cost : null,
                ];
                if ($serialIds !== []) {
                    $moveEntry['serial_ids'] = $serialIds;
                }
                $movementItems[] = $moveEntry;

                $receiptUpdates[] = [
                    'item' => $tItem,
                    'qty' => $qty,
                    'serial_ids' => $serialIds,
                ];
            }

            $this->ledgerService->postMovement(
                company: $locked->company,
                branch: $destWh->branch,
                actor: $receiver,
                type: StockMovementType::TRANSFER_IN,
                items: $movementItems,
                referenceType: StockTransfer::class,
                referenceId: $locked->id,
                notes: "Penerimaan Transfer {$locked->transfer_number} di {$destWh->code}",
            );

            $now = now('UTC');
            foreach ($receiptUpdates as $upd) {
                /** @var StockTransferItem $tItem */
                $tItem = $upd['item'];
                $tItem->received_quantity = (string) BigDecimal::of((string) $tItem->received_quantity)
                    ->plus($upd['qty'])
                    ->toScale(4);
                $tItem->save();

                if ($upd['serial_ids'] !== []) {
                    DB::table('stock_transfer_serials')
                        ->where('stock_transfer_item_id', $tItem->id)
                        ->whereIn('product_serial_id', $upd['serial_ids'])
                        ->update([
                            'status' => 'RECEIVED',
                            'received_at' => $now,
                            'updated_at' => $now,
                        ]);
                }
            }

            $this->syncTransferCompletionStatus($locked, $receiver, $now);

            return $locked->refresh()->load(['items.serials', 'discrepancies', 'movements']);
        });
    }

    /**
     * Report a discrepancy (MISSING, DAMAGED, SHORTAGE) on transit items. Requires approval to write off from transit.
     *
     * @param  array{stock_transfer_item_id: int, discrepancy_type: string, quantity: string, notes: string, product_serial_id?: ?int}  $data
     */
    public function reportDiscrepancy(StockTransfer $transfer, User $reporter, array $data): StockTransferDiscrepancy
    {
        return DB::transaction(function () use ($transfer, $reporter, $data): StockTransferDiscrepancy {
            /** @var StockTransfer $locked */
            $locked = StockTransfer::query()
                ->whereKey($transfer->id)
                ->with(['items.variant.product', 'items.serials'])
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($locked->status, [StockTransferStatus::IN_TRANSIT, StockTransferStatus::PARTIALLY_RECEIVED], true)) {
                throw ValidationException::withMessages([
                    'transfer' => 'Laporan selisih hanya dapat dibuat saat transfer berstatus IN_TRANSIT atau PARTIALLY_RECEIVED.',
                ]);
            }

            /** @var StockTransferItem|null $tItem */
            $tItem = $locked->items->firstWhere('id', (int) ($data['stock_transfer_item_id'] ?? 0));
            if (! $tItem) {
                throw ValidationException::withMessages([
                    'stock_transfer_item_id' => 'Item transfer tidak ditemukan.',
                ]);
            }

            $type = strtoupper(trim((string) ($data['discrepancy_type'] ?? '')));
            if (! in_array($type, [
                StockTransferDiscrepancy::TYPE_MISSING,
                StockTransferDiscrepancy::TYPE_DAMAGED,
                StockTransferDiscrepancy::TYPE_SHORTAGE,
            ], true)) {
                throw ValidationException::withMessages([
                    'discrepancy_type' => 'Tipe selisih harus MISSING, DAMAGED, atau SHORTAGE.',
                ]);
            }

            $qty = BigDecimal::of(trim((string) ($data['quantity'] ?? '0')))->toScale(4);
            if (! $qty->isPositive()) {
                throw ValidationException::withMessages([
                    'quantity' => 'Quantity selisih harus lebih besar dari 0.',
                ]);
            }

            $pendingQty = StockTransferDiscrepancy::query()
                ->where('stock_transfer_item_id', $tItem->id)
                ->where('status', StockTransferDiscrepancy::STATUS_PENDING_APPROVAL)
                ->pluck('quantity')
                ->reduce(
                    static fn (BigDecimal $carry, $q): BigDecimal => $carry->plus(BigDecimal::of((string) $q)),
                    BigDecimal::zero()
                )
                ->toScale(4);

            $maxReportable = BigDecimal::of($tItem->remainingTransitQuantity())->minus($pendingQty)->toScale(4);
            if ($qty->isGreaterThan($maxReportable)) {
                throw ValidationException::withMessages([
                    'quantity' => "Quantity selisih ({$qty}) melebihi sisa transit yang belum dilaporkan ({$maxReportable}).",
                ]);
            }

            $serialId = null;
            if ($tItem->variant->product->isSerialized()) {
                if (! $qty->isEqualTo(BigDecimal::one())) {
                    throw ValidationException::withMessages([
                        'quantity' => 'Laporan selisih produk serialized dicatat per 1 unit IMEI.',
                    ]);
                }

                $serialId = ! empty($data['product_serial_id']) ? (int) $data['product_serial_id'] : null;
                $matchingSerial = $tItem->serials->firstWhere('id', $serialId);
                if (! $matchingSerial || $matchingSerial->pivot?->status !== 'IN_TRANSIT') {
                    throw ValidationException::withMessages([
                        'product_serial_id' => 'IMEI yang dipilih tidak berstatus IN_TRANSIT pada item transfer ini.',
                    ]);
                }

                $alreadyOpen = StockTransferDiscrepancy::query()
                    ->where('stock_transfer_item_id', $tItem->id)
                    ->where('product_serial_id', $serialId)
                    ->whereIn('status', [StockTransferDiscrepancy::STATUS_PENDING_APPROVAL, StockTransferDiscrepancy::STATUS_APPROVED])
                    ->exists();

                if ($alreadyOpen) {
                    throw ValidationException::withMessages([
                        'product_serial_id' => 'IMEI ini sudah memiliki laporan selisih aktif.',
                    ]);
                }
            }

            return StockTransferDiscrepancy::query()->create([
                'stock_transfer_id' => $locked->id,
                'stock_transfer_item_id' => $tItem->id,
                'product_serial_id' => $serialId,
                'discrepancy_type' => $type,
                'quantity' => (string) $qty,
                'notes' => trim((string) $data['notes']),
                'status' => StockTransferDiscrepancy::STATUS_PENDING_APPROVAL,
                'reported_by' => $reporter->id,
            ]);
        });
    }

    /**
     * Approve discrepancy (enforces maker-checker): writes off missing/damaged stock from transit via ADJUSTMENT movement.
     */
    public function approveDiscrepancy(StockTransferDiscrepancy $discrepancy, User $approver): StockTransferDiscrepancy
    {
        return DB::transaction(function () use ($discrepancy, $approver): StockTransferDiscrepancy {
            /** @var StockTransferDiscrepancy $lockedDisc */
            $lockedDisc = StockTransferDiscrepancy::query()
                ->whereKey($discrepancy->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedDisc->status !== StockTransferDiscrepancy::STATUS_PENDING_APPROVAL) {
                throw ValidationException::withMessages([
                    'discrepancy' => 'Hanya laporan selisih berstatus PENDING_APPROVAL yang dapat disetujui.',
                ]);
            }

            $this->assertMakerChecker($lockedDisc->reported_by, $approver->id);

            /** @var StockTransfer $transfer */
            $transfer = StockTransfer::query()
                ->whereKey($lockedDisc->stock_transfer_id)
                ->with(['company', 'transitWarehouse.branch', 'destinationWarehouse.branch', 'items.variant.product'])
                ->lockForUpdate()
                ->firstOrFail();

            /** @var StockTransferItem $tItem */
            $tItem = $transfer->items->firstWhere('id', $lockedDisc->stock_transfer_item_id);
            $qty = BigDecimal::of((string) $lockedDisc->quantity)->toScale(4);
            $remaining = BigDecimal::of($tItem->remainingTransitQuantity())->toScale(4);

            if ($qty->isGreaterThan($remaining)) {
                throw ValidationException::withMessages([
                    'discrepancy' => "Sisa barang di transit ({$remaining}) lebih kecil dari quantity selisih ({$qty}).",
                ]);
            }

            $moveItem = [
                'product_variant_id' => $tItem->product_variant_id,
                'from_warehouse_id' => $transfer->transit_warehouse_id,
                'to_warehouse_id' => null,
                'quantity' => (string) $qty,
                'unit_cost' => $tItem->unit_cost !== null ? (string) $tItem->unit_cost : null,
            ];

            if ($lockedDisc->product_serial_id !== null) {
                $moveItem['serial_ids'] = [$lockedDisc->product_serial_id];
            }

            $adjMovement = $this->ledgerService->postMovement(
                company: $transfer->company,
                branch: $transfer->destinationWarehouse->branch,
                actor: $approver,
                type: StockMovementType::ADJUSTMENT,
                items: [$moveItem],
                referenceType: StockTransferDiscrepancy::class,
                referenceId: $lockedDisc->id,
                notes: "Selisih Transfer {$transfer->transfer_number} ({$lockedDisc->discrepancy_type}): {$lockedDisc->notes}",
            );

            $now = now('UTC');

            $tItem->discrepancy_quantity = (string) BigDecimal::of((string) $tItem->discrepancy_quantity)
                ->plus($qty)
                ->toScale(4);
            $tItem->save();

            if ($lockedDisc->product_serial_id !== null) {
                $pivotStatus = $lockedDisc->discrepancy_type === StockTransferDiscrepancy::TYPE_DAMAGED ? 'DAMAGED' : 'LOST';
                DB::table('stock_transfer_serials')
                    ->where('stock_transfer_item_id', $tItem->id)
                    ->where('product_serial_id', $lockedDisc->product_serial_id)
                    ->update([
                        'status' => $pivotStatus,
                        'discrepancy_notes' => $lockedDisc->notes,
                        'updated_at' => $now,
                    ]);
            }

            $lockedDisc->forceFill([
                'status' => StockTransferDiscrepancy::STATUS_APPROVED,
                'approved_by' => $approver->id,
                'approved_at' => $now,
                'adjustment_movement_id' => $adjMovement->id,
            ])->save();

            $this->syncTransferCompletionStatus($transfer, $approver, $now);

            return $lockedDisc->refresh();
        });
    }

    public function rejectDiscrepancy(StockTransferDiscrepancy $discrepancy, User $approver, string $reason): StockTransferDiscrepancy
    {
        if ($discrepancy->status !== StockTransferDiscrepancy::STATUS_PENDING_APPROVAL) {
            throw ValidationException::withMessages([
                'discrepancy' => 'Hanya laporan selisih berstatus PENDING_APPROVAL yang dapat ditolak.',
            ]);
        }

        $this->assertMakerChecker($discrepancy->reported_by, $approver->id);

        $discrepancy->forceFill([
            'status' => StockTransferDiscrepancy::STATUS_REJECTED,
            'approved_by' => $approver->id,
            'approved_at' => now('UTC'),
            'rejected_reason' => trim($reason),
        ])->save();

        return $discrepancy->refresh();
    }

    private function assertMakerChecker(int $makerId, int $checkerId): void
    {
        if (config('erp.transfer.enforce_maker_checker', true) && $makerId === $checkerId) {
            throw ValidationException::withMessages([
                'approval' => 'Kebijakan maker-checker: pembuat pengajuan tidak dapat menyetujui atau menolak dokumennya sendiri.',
            ]);
        }
    }

    private function resolveOrCreateTransitWarehouse(Branch $sourceBranch, int $sourceWarehouseId, int $destinationWarehouseId): Warehouse
    {
        $existing = Warehouse::query()
            ->where('branch_id', $sourceBranch->id)
            ->where('type', WarehouseType::TRANSIT->value)
            ->where('is_active', true)
            ->whereNotIn('id', [$sourceWarehouseId, $destinationWarehouseId])
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $code = 'TRN-'.strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $sourceBranch->code));
        if (Warehouse::query()->where('branch_id', $sourceBranch->id)->where('code', $code)->exists()) {
            $code .= '-'.random_int(10, 99);
        }

        return Warehouse::query()->create([
            'branch_id' => $sourceBranch->id,
            'code' => substr($code, 0, 30),
            'name' => "Gudang Transit {$sourceBranch->name}",
            'type' => WarehouseType::TRANSIT,
            'is_active' => true,
        ]);
    }

    private function syncTransferCompletionStatus(StockTransfer $transfer, User $actor, Carbon $now): void
    {
        $transfer->load('items');
        $allResolved = true;
        foreach ($transfer->items as $item) {
            if (BigDecimal::of($item->remainingTransitQuantity())->isPositive()) {
                $allResolved = false;
                break;
            }
        }

        $transfer->forceFill([
            'status' => $allResolved ? StockTransferStatus::RECEIVED : StockTransferStatus::PARTIALLY_RECEIVED,
            'received_by' => $actor->id,
            'received_at' => $allResolved ? $now : $transfer->received_at,
        ])->save();
    }
}
