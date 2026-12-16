<?php

namespace App\Services\Inventory;

use App\Enums\ProductCondition;
use App\Enums\SerialStatus;
use App\Enums\StockMovementType;
use App\Models\Branch;
use App\Models\Company;
use App\Models\ProductSerial;
use App\Models\ProductVariant;
use App\Models\SerialIdentifier;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\StockMovementItem;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Catalog\ProductCatalogService;
use App\Services\Foundation\ActiveContextService;
use App\Services\Foundation\DocumentSequenceService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class StockLedgerService
{
    private const MAX_ATTEMPTS = 10;

    public function __construct(
        private readonly DocumentSequenceService $sequenceService,
        private readonly ActiveContextService $contextService,
        private readonly ProductCatalogService $catalogService,
    ) {}

    /**
     * Post an atomic stock movement updating ledger, stock_balances, and product_serials in one transaction.
     *
     * Each item array supports:
     * - product_variant_id: int
     * - from_warehouse_id?: ?int
     * - to_warehouse_id?: ?int
     * - quantity: string|int
     * - unit_cost?: ?string
     * - serial_ids?: list<int> (for outgoing/transfer/return movements of SERIALIZED items)
     * - new_serials?: list<array{imei1: string, imei2?: ?string, serial_number?: ?string, condition?: string, unit_cost?: ?string}> (for RECEIPT/USED_PURCHASE/ADJUSTMENT IN of SERIALIZED items)
     *
     * @param  list<array<string, mixed>>  $items
     */
    public function postMovement(
        Company $company,
        Branch $branch,
        User $actor,
        StockMovementType $type,
        array $items,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?string $notes = null,
        ?StockMovement $reversedMovement = null,
    ): StockMovement {
        if ($items === []) {
            throw ValidationException::withMessages([
                'items' => 'Mutasi stok harus memiliki minimal satu item.',
            ]);
        }

        $this->contextService->assertUsableForTransaction($company, $branch);

        $attempt = 0;

        while (true) {
            $attempt++;

            try {
                return DB::transaction(function () use (
                    $company,
                    $branch,
                    $actor,
                    $type,
                    $items,
                    $referenceType,
                    $referenceId,
                    $notes,
                    $reversedMovement,
                ): StockMovement {
                    $generated = $this->sequenceService->nextNumber($company, 'STOCK_MOVEMENT', 'SM', $branch);
                    $now = now('UTC');

                    $movement = StockMovement::query()->create([
                        'company_id' => $company->id,
                        'branch_id' => $branch->id,
                        'movement_number' => $generated->formattedNumber,
                        'movement_type' => $type->value,
                        'reference_type' => $referenceType,
                        'reference_id' => $referenceId,
                        'reversed_movement_id' => $reversedMovement?->id,
                        'status' => StockMovement::STATUS_DRAFT,
                        'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
                        'created_by' => $actor->id,
                    ]);

                    foreach ($items as $index => $itemData) {
                        $this->processMovementItem($company, $movement, $type, $itemData, $index, $now);
                    }

                    $movement->forceFill([
                        'status' => StockMovement::STATUS_POSTED,
                        'posted_at' => $now,
                        'posted_by' => $actor->id,
                    ])->save();

                    return $movement->refresh()->load([
                        'branch',
                        'items.variant.product',
                        'items.fromWarehouse',
                        'items.toWarehouse',
                        'items.serials',
                    ]);
                }, 5);
            } catch (DeadlockException|UniqueConstraintViolationException|QueryException $exception) {
                if ($exception instanceof QueryException && $this->isDuplicateIdentifierException($exception)) {
                    throw ValidationException::withMessages([
                        'imei' => 'IMEI atau serial number sudah terdaftar secara global dan tidak boleh duplikat.',
                    ]);
                }

                if ($attempt >= self::MAX_ATTEMPTS || ! $this->isRetryableLockException($exception)) {
                    throw $exception;
                }

                usleep(random_int(15_000, 50_000));
            }
        }
    }

    /**
     * Reverse a posted movement by creating a new REVERSAL movement (original remains immutable).
     */
    public function reverseMovement(StockMovement $movement, User $actor, string $reason): StockMovement
    {
        if (! $movement->isPosted()) {
            throw ValidationException::withMessages([
                'movement' => 'Hanya movement berstatus POSTED yang dapat di-reverse.',
            ]);
        }

        if ($movement->movement_type === StockMovementType::REVERSAL) {
            throw ValidationException::withMessages([
                'movement' => 'Dokumen reversal tidak dapat di-reverse ulang.',
            ]);
        }

        if ($movement->reversal()->exists()) {
            throw ValidationException::withMessages([
                'movement' => 'Movement ini sudah pernah di-reverse sebelumnya.',
            ]);
        }

        $movement->loadMissing(['company', 'branch', 'items.variant.product', 'items.serials']);

        $reverseItems = [];
        foreach ($movement->items as $item) {
            $entry = [
                'product_variant_id' => $item->product_variant_id,
                'from_warehouse_id' => $item->to_warehouse_id,
                'to_warehouse_id' => $item->from_warehouse_id,
                'quantity' => (string) $item->quantity,
                'unit_cost' => $item->unit_cost !== null ? (string) $item->unit_cost : null,
                'is_reversal' => true,
                'original_movement_type' => $movement->movement_type->value,
            ];

            if ($item->variant->product->isSerialized()) {
                $entry['serial_ids'] = $item->serials->pluck('id')->map(static fn ($id): int => (int) $id)->all();
            }

            $reverseItems[] = $entry;
        }

        return $this->postMovement(
            company: $movement->company,
            branch: $movement->branch,
            actor: $actor,
            type: StockMovementType::REVERSAL,
            items: $reverseItems,
            referenceType: StockMovement::class,
            referenceId: $movement->id,
            notes: 'Reversal '.$movement->movement_number.': '.trim($reason),
            reversedMovement: $movement,
        );
    }

    /**
     * Reconcile projected stock_balances against immutable posted stock ledger.
     *
     * @return array{warehouse_id: int, product_variant_id: int, balance_qty: string, ledger_qty: string, variance: string, matched: bool}
     */
    public function reconcileWarehouseVariant(Warehouse $warehouse, ProductVariant $variant): array
    {
        $balance = StockBalance::query()
            ->where('warehouse_id', $warehouse->id)
            ->where('product_variant_id', $variant->id)
            ->first();

        $balanceQty = BigDecimal::of($balance ? (string) $balance->quantity : '0')->toScale(4);

        $inRows = StockMovementItem::query()
            ->where('product_variant_id', $variant->id)
            ->where('to_warehouse_id', $warehouse->id)
            ->whereHas('movement', static fn ($q) => $q->where('status', StockMovement::STATUS_POSTED))
            ->pluck('quantity');

        $outRows = StockMovementItem::query()
            ->where('product_variant_id', $variant->id)
            ->where('from_warehouse_id', $warehouse->id)
            ->whereHas('movement', static fn ($q) => $q->where('status', StockMovement::STATUS_POSTED))
            ->pluck('quantity');

        $ledgerQty = BigDecimal::zero()->toScale(4);
        foreach ($inRows as $q) {
            $ledgerQty = $ledgerQty->plus(BigDecimal::of((string) $q));
        }
        foreach ($outRows as $q) {
            $ledgerQty = $ledgerQty->minus(BigDecimal::of((string) $q));
        }

        $ledgerQty = $ledgerQty->toScale(4);
        $variance = $balanceQty->minus($ledgerQty)->toScale(4);

        return [
            'warehouse_id' => (int) $warehouse->id,
            'product_variant_id' => (int) $variant->id,
            'balance_qty' => (string) $balanceQty,
            'ledger_qty' => (string) $ledgerQty,
            'variance' => (string) $variance,
            'matched' => $variance->isZero(),
        ];
    }

    public function updateLowStockThreshold(Warehouse $warehouse, ProductVariant $variant, ?string $threshold): StockBalance
    {
        $normalized = null;
        if ($threshold !== null && trim($threshold) !== '') {
            if (! preg_match('/^\d+(\.\d{1,4})?$/', trim($threshold))) {
                throw ValidationException::withMessages([
                    'low_stock_threshold' => 'Threshold low-stock harus berupa angka non-negatif.',
                ]);
            }
            $normalized = (string) BigDecimal::of(trim($threshold))->toScale(4, RoundingMode::HALF_UP);
        }

        return DB::transaction(function () use ($warehouse, $variant, $normalized): StockBalance {
            $balance = $this->lockOrCreateBalance($warehouse->id, $variant->id);
            $balance->low_stock_threshold = $normalized;
            $balance->save();

            return $balance->refresh();
        });
    }

    /**
     * Lock (or safely initialize then lock) a stock_balances row.
     */
    public function lockOrCreateBalance(int $warehouseId, int $variantId): StockBalance
    {
        $balance = StockBalance::query()
            ->where('warehouse_id', $warehouseId)
            ->where('product_variant_id', $variantId)
            ->lockForUpdate()
            ->first();

        if ($balance !== null) {
            return $balance;
        }

        $now = now('UTC');
        StockBalance::query()->insertOrIgnore([
            'warehouse_id' => $warehouseId,
            'product_variant_id' => $variantId,
            'quantity' => '0.0000',
            'reserved_quantity' => '0.0000',
            'avg_unit_cost' => '0.00',
            'low_stock_threshold' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        /** @var StockBalance $locked */
        $locked = StockBalance::query()
            ->where('warehouse_id', $warehouseId)
            ->where('product_variant_id', $variantId)
            ->lockForUpdate()
            ->firstOrFail();

        return $locked;
    }

    /**
     * @param  array<string, mixed>  $itemData
     */
    private function processMovementItem(
        Company $company,
        StockMovement $movement,
        StockMovementType $type,
        array $itemData,
        int $index,
        Carbon $now,
    ): void {
        $isReversal = (bool) ($itemData['is_reversal'] ?? false);

        /** @var ProductVariant|null $variant */
        $variant = ProductVariant::query()
            ->with(['product', 'unit'])
            ->find((int) ($itemData['product_variant_id'] ?? 0));

        if (! $variant || ! $variant->product || (int) $variant->product->company_id !== (int) $company->id) {
            throw ValidationException::withMessages([
                "items.{$index}.product_variant_id" => 'Varian produk tidak ditemukan pada perusahaan ini.',
            ]);
        }

        if (! $isReversal) {
            $this->catalogService->assertVariantUsableForTransaction($variant);
        }

        $fromWarehouse = isset($itemData['from_warehouse_id']) && $itemData['from_warehouse_id'] !== null && $itemData['from_warehouse_id'] !== ''
            ? Warehouse::query()->with('branch')->find((int) $itemData['from_warehouse_id'])
            : null;
        $toWarehouse = isset($itemData['to_warehouse_id']) && $itemData['to_warehouse_id'] !== null && $itemData['to_warehouse_id'] !== ''
            ? Warehouse::query()->with('branch')->find((int) $itemData['to_warehouse_id'])
            : null;

        if ($fromWarehouse === null && $toWarehouse === null) {
            throw ValidationException::withMessages([
                "items.{$index}" => 'Minimal salah satu gudang asal atau gudang tujuan harus ditentukan.',
            ]);
        }

        if ($fromWarehouse !== null && $toWarehouse !== null && (int) $fromWarehouse->id === (int) $toWarehouse->id) {
            throw ValidationException::withMessages([
                "items.{$index}.to_warehouse_id" => 'Gudang asal dan gudang tujuan tidak boleh sama.',
            ]);
        }

        if ($fromWarehouse !== null) {
            $this->contextService->assertUsableForTransaction($company, $fromWarehouse->branch, $fromWarehouse);
        }
        if ($toWarehouse !== null) {
            $this->contextService->assertUsableForTransaction($company, $toWarehouse->branch, $toWarehouse);
        }

        $qtyDecimal = $this->parsePositiveQuantity($itemData['quantity'] ?? null, $variant, $index);
        $unitCostDecimal = $this->parseNullableUnitCost($itemData['unit_cost'] ?? null, $index);

        // Lock balances in deterministic order (warehouse_id ASC) to prevent deadlocks
        $warehouseIdsToLock = array_values(array_filter([
            $fromWarehouse?->id,
            $toWarehouse?->id,
        ]));
        sort($warehouseIdsToLock);

        /** @var array<int, StockBalance> $lockedBalances */
        $lockedBalances = [];
        foreach ($warehouseIdsToLock as $whId) {
            $lockedBalances[$whId] = $this->lockOrCreateBalance($whId, $variant->id);
        }

        // Handle outgoing stock deduction & oversell protection
        $effectiveUnitCost = $unitCostDecimal;
        if ($fromWarehouse !== null) {
            $fromBalance = $lockedBalances[$fromWarehouse->id];
            $currentQty = BigDecimal::of((string) $fromBalance->quantity);
            $reservedQty = BigDecimal::of((string) $fromBalance->reserved_quantity);
            $availableQty = $currentQty->minus($reservedQty);

            if ($availableQty->isLessThan($qtyDecimal)) {
                throw ValidationException::withMessages([
                    "items.{$index}.quantity" => "Stok tersedia tidak mencukupi pada gudang {$fromWarehouse->code} (tersedia: {$availableQty->toScale(4)}, diminta: {$qtyDecimal->toScale(4)}).",
                ]);
            }

            $fromBalance->quantity = (string) $currentQty->minus($qtyDecimal)->toScale(4);
            $fromBalance->save();

            if ($effectiveUnitCost === null) {
                $effectiveUnitCost = BigDecimal::of((string) $fromBalance->avg_unit_cost)->toScale(2);
            }
        }

        // Handle incoming stock & Moving Weighted Average for QUANTITY items
        if ($toWarehouse !== null) {
            $toBalance = $lockedBalances[$toWarehouse->id];
            $oldQty = BigDecimal::of((string) $toBalance->quantity);
            $oldAvg = BigDecimal::of((string) $toBalance->avg_unit_cost);
            $newQty = $oldQty->plus($qtyDecimal);

            if ($variant->product->isQuantity() && $effectiveUnitCost !== null && $newQty->isPositive()) {
                $totalValue = $oldQty->multipliedBy($oldAvg)->plus($qtyDecimal->multipliedBy($effectiveUnitCost));
                $toBalance->avg_unit_cost = (string) $totalValue->dividedBy($newQty, 2, RoundingMode::HALF_UP);
            } elseif ($variant->product->isSerialized() && $effectiveUnitCost !== null) {
                $toBalance->avg_unit_cost = (string) $effectiveUnitCost->toScale(2);
            }

            $toBalance->quantity = (string) $newQty->toScale(4);
            $toBalance->save();
        }

        // Handle serialized unit creation or transitions
        $attachedSerialIds = [];
        if ($variant->product->isSerialized()) {
            $attachedSerialIds = $this->processSerializedUnits(
                company: $company,
                variant: $variant,
                type: $type,
                itemData: $itemData,
                qtyInt: $qtyDecimal->toInt(),
                fromWarehouse: $fromWarehouse,
                toWarehouse: $toWarehouse,
                defaultUnitCost: $effectiveUnitCost,
                index: $index,
                now: $now,
            );
        }

        $movementItem = StockMovementItem::query()->create([
            'stock_movement_id' => $movement->id,
            'product_variant_id' => $variant->id,
            'from_warehouse_id' => $fromWarehouse?->id,
            'to_warehouse_id' => $toWarehouse?->id,
            'quantity' => (string) $qtyDecimal->toScale(4),
            'unit_cost' => $effectiveUnitCost !== null ? (string) $effectiveUnitCost->toScale(2) : null,
        ]);

        if ($attachedSerialIds !== []) {
            $movementItem->serials()->attach($attachedSerialIds);
        }
    }

    /**
     * @param  array<string, mixed>  $itemData
     * @return list<int>
     */
    private function processSerializedUnits(
        Company $company,
        ProductVariant $variant,
        StockMovementType $type,
        array $itemData,
        int $qtyInt,
        ?Warehouse $fromWarehouse,
        ?Warehouse $toWarehouse,
        ?BigDecimal $defaultUnitCost,
        int $index,
        Carbon $now,
    ): array {
        $isReversal = (bool) ($itemData['is_reversal'] ?? false);

        // Creating brand new serial units (RECEIPT, USED_PURCHASE, or ADJUSTMENT IN)
        if (! $isReversal && $fromWarehouse === null && $toWarehouse !== null && in_array($type, [
            StockMovementType::RECEIPT,
            StockMovementType::USED_PURCHASE,
            StockMovementType::ADJUSTMENT,
        ], true)) {
            $newSerials = $itemData['new_serials'] ?? [];

            if (! is_array($newSerials) || count($newSerials) !== $qtyInt) {
                throw ValidationException::withMessages([
                    "items.{$index}.new_serials" => 'Jumlah IMEI/serial yang dilampirkan ('.count((array) $newSerials).") harus sama dengan quantity ({$qtyInt}).",
                ]);
            }

            $createdIds = [];
            foreach ($newSerials as $sIdx => $serialInput) {
                $imei1 = $this->normalizeImei($serialInput['imei1'] ?? null, "items.{$index}.new_serials.{$sIdx}.imei1", true);
                $imei2 = $this->normalizeImei($serialInput['imei2'] ?? null, "items.{$index}.new_serials.{$sIdx}.imei2", false);
                $sn = isset($serialInput['serial_number']) && trim((string) $serialInput['serial_number']) !== ''
                    ? strtoupper(trim((string) $serialInput['serial_number']))
                    : null;

                if ($imei2 !== null && $imei1 === $imei2) {
                    throw ValidationException::withMessages([
                        "items.{$index}.new_serials.{$sIdx}.imei2" => 'IMEI2 tidak boleh sama dengan IMEI1.',
                    ]);
                }

                $conditionValue = strtoupper(trim((string) ($serialInput['condition'] ?? $variant->condition->value)));
                $condition = ProductCondition::tryFrom($conditionValue) ?? $variant->condition;
                $unitCost = isset($serialInput['unit_cost']) && $serialInput['unit_cost'] !== ''
                    ? $this->parseNullableUnitCost($serialInput['unit_cost'], $index)
                    : ($defaultUnitCost ?? BigDecimal::zero()->toScale(2));

                $initialStatus = isset($serialInput['status']) && $serialInput['status'] === SerialStatus::RECEIVED->value
                    ? SerialStatus::RECEIVED
                    : SerialStatus::AVAILABLE;

                $serial = ProductSerial::query()->create([
                    'company_id' => $company->id,
                    'product_variant_id' => $variant->id,
                    'imei1' => $imei1,
                    'imei2' => $imei2,
                    'serial_number' => $sn,
                    'warehouse_id' => $toWarehouse->id,
                    'status' => $initialStatus->value,
                    'condition' => $condition->value,
                    'unit_cost' => (string) ($unitCost ?? BigDecimal::zero())->toScale(2),
                    'received_at' => $now,
                ]);

                // Insert cross-column unique identifiers (prevents IMEI1 <-> IMEI2 collision globally)
                SerialIdentifier::query()->create([
                    'product_serial_id' => $serial->id,
                    'identifier_type' => 'IMEI1',
                    'identifier_value' => $imei1,
                ]);

                if ($imei2 !== null) {
                    SerialIdentifier::query()->create([
                        'product_serial_id' => $serial->id,
                        'identifier_type' => 'IMEI2',
                        'identifier_value' => $imei2,
                    ]);
                }

                if ($sn !== null) {
                    SerialIdentifier::query()->create([
                        'product_serial_id' => $serial->id,
                        'identifier_type' => 'SERIAL',
                        'identifier_value' => $sn,
                    ]);
                }

                $createdIds[] = (int) $serial->id;
            }

            return $createdIds;
        }

        // Existing serials transition (SALE, TRANSFER_OUT, TRANSFER_IN, SERVICE_ISSUE, SALE_RETURN, ADJUSTMENT OUT, REVERSAL)
        $serialIds = array_values(array_unique(array_map('intval', $itemData['serial_ids'] ?? [])));

        if (count($serialIds) !== $qtyInt) {
            throw ValidationException::withMessages([
                "items.{$index}.serial_ids" => 'Jumlah serial yang dipilih ('.count($serialIds).") harus sama dengan quantity ({$qtyInt}).",
            ]);
        }

        sort($serialIds);

        $serials = ProductSerial::query()
            ->whereIn('id', $serialIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($serials->count() !== $qtyInt) {
            throw ValidationException::withMessages([
                "items.{$index}.serial_ids" => 'Sebagian serial tidak ditemukan.',
            ]);
        }

        foreach ($serials as $serial) {
            if ((int) $serial->company_id !== (int) $company->id || (int) $serial->product_variant_id !== (int) $variant->id) {
                throw ValidationException::withMessages([
                    "items.{$index}.serial_ids" => "Serial {$serial->imei1} tidak sesuai dengan varian produk atau perusahaan.",
                ]);
            }

            if ($isReversal) {
                $this->applyReversalToSerial($serial, $fromWarehouse, $toWarehouse, $index);

                continue;
            }

            if ($fromWarehouse !== null && (int) $serial->warehouse_id !== (int) $fromWarehouse->id) {
                throw ValidationException::withMessages([
                    "items.{$index}.serial_ids" => "Serial {$serial->imei1} tidak berada pada gudang asal {$fromWarehouse->code}.",
                ]);
            }

            [$targetStatus, $targetWarehouseId, $soldAt] = $this->resolveSerialTargetState($serial, $type, $toWarehouse, $now, $index);

            if (! $serial->status->canTransitionTo($targetStatus)) {
                throw ValidationException::withMessages([
                    "items.{$index}.serial_ids" => "Transisi status serial {$serial->imei1} dari {$serial->status->value} ke {$targetStatus->value} tidak diizinkan.",
                ]);
            }

            $serial->forceFill([
                'status' => $targetStatus->value,
                'warehouse_id' => $targetWarehouseId,
                'sold_at' => $soldAt,
            ])->save();
        }

        return $serialIds;
    }

    /**
     * @return array{0: SerialStatus, 1: ?int, 2: ?Carbon}
     */
    private function resolveSerialTargetState(
        ProductSerial $serial,
        StockMovementType $type,
        ?Warehouse $toWarehouse,
        Carbon $now,
        int $index,
    ): array {
        return match ($type) {
            StockMovementType::SALE => [SerialStatus::SOLD, null, $now],
            StockMovementType::TRANSFER_OUT => [SerialStatus::IN_TRANSIT, $toWarehouse?->id, null],
            StockMovementType::TRANSFER_IN => [SerialStatus::AVAILABLE, $toWarehouse?->id, null],
            StockMovementType::SALE_RETURN => [SerialStatus::RETURNED, $toWarehouse?->id, null],
            StockMovementType::SERVICE_ISSUE => [SerialStatus::UNDER_SERVICE, null, null],
            StockMovementType::SERVICE_RETURN => [SerialStatus::AVAILABLE, $toWarehouse?->id, null],
            StockMovementType::ADJUSTMENT => $toWarehouse !== null
                ? [SerialStatus::AVAILABLE, $toWarehouse->id, null]
                : [SerialStatus::WRITTEN_OFF, null, null],
            default => throw ValidationException::withMessages([
                "items.{$index}.serial_ids" => "Tipe mutasi {$type->value} tidak mendukung transisi serial ini.",
            ]),
        };
    }

    private function applyReversalToSerial(
        ProductSerial $serial,
        ?Warehouse $fromWarehouse,
        ?Warehouse $toWarehouse,
        int $index,
    ): void {
        // Reversing a RECEIPT (removing unit from warehouse back to WRITTEN_OFF)
        if ($fromWarehouse !== null && $toWarehouse === null) {
            if ((int) $serial->warehouse_id !== (int) $fromWarehouse->id || ! in_array($serial->status, [SerialStatus::AVAILABLE, SerialStatus::RECEIVED], true)) {
                throw ValidationException::withMessages([
                    "items.{$index}.serial_ids" => "Serial {$serial->imei1} tidak dapat di-reverse karena sudah berpindah atau berstatus {$serial->status->value}.",
                ]);
            }

            $serial->forceFill([
                'status' => SerialStatus::WRITTEN_OFF->value,
                'warehouse_id' => null,
            ])->save();

            return;
        }

        // Reversing a SALE / SERVICE_ISSUE / ADJUSTMENT OUT (restoring unit back into warehouse)
        if ($fromWarehouse === null && $toWarehouse !== null) {
            if (! in_array($serial->status, [SerialStatus::SOLD, SerialStatus::UNDER_SERVICE, SerialStatus::WRITTEN_OFF], true)) {
                throw ValidationException::withMessages([
                    "items.{$index}.serial_ids" => "Serial {$serial->imei1} tidak dalam status yang dapat dipulihkan ({$serial->status->value}).",
                ]);
            }

            $serial->forceFill([
                'status' => SerialStatus::AVAILABLE->value,
                'warehouse_id' => $toWarehouse->id,
                'sold_at' => null,
            ])->save();

            return;
        }

        // Reversing warehouse-to-warehouse transfer
        if ($fromWarehouse !== null && $toWarehouse !== null) {
            if ((int) $serial->warehouse_id !== (int) $fromWarehouse->id) {
                throw ValidationException::withMessages([
                    "items.{$index}.serial_ids" => "Serial {$serial->imei1} tidak berada di gudang {$fromWarehouse->code} untuk di-reverse.",
                ]);
            }

            $serial->forceFill([
                'status' => SerialStatus::AVAILABLE->value,
                'warehouse_id' => $toWarehouse->id,
            ])->save();
        }
    }

    private function parsePositiveQuantity(mixed $raw, ProductVariant $variant, int $index): BigDecimal
    {
        $str = trim((string) $raw);
        if ($str === '' || ! preg_match('/^\d+(\.\d{1,4})?$/', $str)) {
            throw ValidationException::withMessages([
                "items.{$index}.quantity" => 'Quantity harus berupa angka positif.',
            ]);
        }

        $qty = BigDecimal::of($str);
        if (! $qty->isPositive()) {
            throw ValidationException::withMessages([
                "items.{$index}.quantity" => 'Quantity harus lebih besar dari 0.',
            ]);
        }

        $precision = $variant->product->isSerialized() ? 0 : (int) ($variant->unit?->precision ?? 0);
        if ($precision === 0 && $qty->stripTrailingZeros()->getScale() > 0) {
            throw ValidationException::withMessages([
                "items.{$index}.quantity" => 'Quantity untuk produk ini harus berupa bilangan bulat.',
            ]);
        }

        if ($qty->stripTrailingZeros()->getScale() > $precision) {
            throw ValidationException::withMessages([
                "items.{$index}.quantity" => "Quantity melebihi batas presisi unit ({$precision} desimal).",
            ]);
        }

        return $qty->toScale(4);
    }

    private function parseNullableUnitCost(mixed $raw, int $index): ?BigDecimal
    {
        if ($raw === null || trim((string) $raw) === '') {
            return null;
        }

        $str = trim((string) $raw);
        if (! preg_match('/^\d+(\.\d{1,2})?$/', $str)) {
            throw ValidationException::withMessages([
                "items.{$index}.unit_cost" => 'Unit cost harus berupa angka non-negatif (maksimal 2 desimal).',
            ]);
        }

        return BigDecimal::of($str)->toScale(2);
    }

    private function normalizeImei(mixed $raw, string $field, bool $required): ?string
    {
        $str = trim((string) $raw);

        if ($str === '') {
            if ($required) {
                throw ValidationException::withMessages([
                    $field => 'IMEI1 wajib diisi untuk produk SERIALIZED.',
                ]);
            }

            return null;
        }

        if (! preg_match('/^\d{15}$/', $str)) {
            throw ValidationException::withMessages([
                $field => 'IMEI harus terdiri dari tepat 15 digit angka.',
            ]);
        }

        return $str;
    }

    private function isDuplicateIdentifierException(UniqueConstraintViolationException|QueryException $exception): bool
    {
        $message = strtolower($exception->getMessage());

        return ($exception instanceof UniqueConstraintViolationException
            || (string) ($exception->errorInfo[0] ?? '') === '23000'
            || (string) ($exception->errorInfo[0] ?? '') === '23505')
            && (str_contains($message, 'serial_identifiers')
                || str_contains($message, 'product_serials_imei')
                || str_contains($message, 'product_serials_sn')
                || str_contains($message, 'product_serials.imei')
                || str_contains($message, 'product_serials.serial_number'));
    }

    private function isRetryableLockException(Throwable $exception): bool
    {
        if ($exception instanceof DeadlockException) {
            return true;
        }

        $sqlState = $exception instanceof QueryException
            ? (string) ($exception->errorInfo[0] ?? $exception->getCode())
            : (string) $exception->getCode();
        $driverCode = $exception instanceof QueryException
            ? (int) ($exception->errorInfo[1] ?? 0)
            : 0;
        $message = strtolower($exception->getMessage());

        return in_array($sqlState, ['40001', '40P01'], true)
            || in_array($driverCode, [5, 6, 1205, 1213], true)
            || str_contains($message, 'database is locked')
            || str_contains($message, 'deadlock')
            || str_contains($message, 'lock wait timeout');
    }
}
