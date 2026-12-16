<?php

namespace App\Services\Inventory;

use App\Enums\StockAdjustmentStatus;
use App\Enums\StockMovementType;
use App\Models\StockAdjustment;
use App\Models\StockAdjustmentItem;
use App\Models\StockOpname;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Foundation\ActiveContextService;
use App\Services\Foundation\DocumentSequenceService;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockAdjustmentService
{
    public function __construct(
        private readonly DocumentSequenceService $sequenceService,
        private readonly ActiveContextService $contextService,
        private readonly StockLedgerService $ledgerService,
    ) {}

    /**
     * @param  list<array{product_variant_id: int, direction: string, quantity: string, unit_cost?: ?string, notes?: ?string}>  $items
     */
    public function create(
        Warehouse $warehouse,
        User $actor,
        string $reason,
        array $items,
        ?StockOpname $opname = null,
        StockAdjustmentStatus $initialStatus = StockAdjustmentStatus::DRAFT,
        ?User $approver = null,
    ): StockAdjustment {
        $warehouse->loadMissing('branch.company');
        $branch = $warehouse->branch;
        $company = $branch->company;

        $this->contextService->assertUsableForTransaction($company, $branch, $warehouse);

        if ($items === []) {
            throw ValidationException::withMessages([
                'items' => 'Adjustment harus memiliki minimal satu item.',
            ]);
        }

        return DB::transaction(function () use ($company, $branch, $warehouse, $actor, $reason, $items, $opname, $initialStatus, $approver): StockAdjustment {
            $generated = $this->sequenceService->nextNumber($company, 'STOCK_ADJUSTMENT', 'ADJ', $branch);

            $adjustment = StockAdjustment::query()->create([
                'company_id' => $company->id,
                'branch_id' => $branch->id,
                'warehouse_id' => $warehouse->id,
                'stock_opname_id' => $opname?->id,
                'adjustment_number' => $generated->formattedNumber,
                'reason' => trim($reason),
                'status' => $initialStatus->value,
                'created_by' => $actor->id,
                'approved_by' => $initialStatus === StockAdjustmentStatus::APPROVED ? $approver?->id : null,
                'approved_at' => $initialStatus === StockAdjustmentStatus::APPROVED ? now('UTC') : null,
            ]);

            foreach ($items as $idx => $item) {
                $direction = strtoupper(trim((string) ($item['direction'] ?? '')));
                if (! in_array($direction, [StockAdjustmentItem::DIRECTION_IN, StockAdjustmentItem::DIRECTION_OUT], true)) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.direction" => 'Arah adjustment harus IN atau OUT.',
                    ]);
                }

                $qtyStr = trim((string) ($item['quantity'] ?? ''));
                if ($qtyStr === '' || ! preg_match('/^\d+(\.\d{1,4})?$/', $qtyStr) || ! BigDecimal::of($qtyStr)->isPositive()) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.quantity" => 'Quantity adjustment harus lebih besar dari 0.',
                    ]);
                }

                StockAdjustmentItem::query()->create([
                    'stock_adjustment_id' => $adjustment->id,
                    'product_variant_id' => (int) $item['product_variant_id'],
                    'direction' => $direction,
                    'quantity' => (string) BigDecimal::of($qtyStr)->toScale(4),
                    'unit_cost' => isset($item['unit_cost']) && trim((string) $item['unit_cost']) !== ''
                        ? (string) BigDecimal::of(trim((string) $item['unit_cost']))->toScale(2)
                        : null,
                    'notes' => isset($item['notes']) && trim((string) $item['notes']) !== ''
                        ? trim((string) $item['notes'])
                        : null,
                ]);
            }

            return $adjustment->load(['items.variant.product', 'warehouse.branch']);
        });
    }

    public function submit(StockAdjustment $adjustment): StockAdjustment
    {
        if ($adjustment->status !== StockAdjustmentStatus::DRAFT) {
            throw ValidationException::withMessages([
                'adjustment' => 'Hanya adjustment berstatus DRAFT yang dapat diajukan approval.',
            ]);
        }

        $adjustment->status = StockAdjustmentStatus::PENDING_APPROVAL;
        $adjustment->save();

        return $adjustment->refresh();
    }

    public function approve(StockAdjustment $adjustment, User $approver): StockAdjustment
    {
        if ($adjustment->status !== StockAdjustmentStatus::PENDING_APPROVAL) {
            throw ValidationException::withMessages([
                'adjustment' => 'Hanya adjustment berstatus PENDING_APPROVAL yang dapat disetujui.',
            ]);
        }

        if ((int) $adjustment->created_by === (int) $approver->id && ! $approver->hasGlobalBranchAccess()) {
            throw ValidationException::withMessages([
                'adjustment' => 'Pembuat adjustment tidak dapat menyetujui permintaannya sendiri (maker-checker).',
            ]);
        }

        $adjustment->forceFill([
            'status' => StockAdjustmentStatus::APPROVED->value,
            'approved_by' => $approver->id,
            'approved_at' => now('UTC'),
            'rejected_reason' => null,
        ])->save();

        return $adjustment->refresh();
    }

    public function reject(StockAdjustment $adjustment, User $approver, string $reason): StockAdjustment
    {
        if ($adjustment->status !== StockAdjustmentStatus::PENDING_APPROVAL) {
            throw ValidationException::withMessages([
                'adjustment' => 'Hanya adjustment berstatus PENDING_APPROVAL yang dapat ditolak.',
            ]);
        }

        if (trim($reason) === '') {
            throw ValidationException::withMessages([
                'rejected_reason' => 'Alasan penolakan wajib diisi.',
            ]);
        }

        $adjustment->forceFill([
            'status' => StockAdjustmentStatus::REJECTED->value,
            'approved_by' => $approver->id,
            'approved_at' => now('UTC'),
            'rejected_reason' => trim($reason),
        ])->save();

        return $adjustment->refresh();
    }

    /**
     * Separate validated posting action that writes to stock_movements & updates stock_balances.
     *
     * @param  array<int, array{serial_ids?: list<int>, new_serials?: list<array<string, mixed>>}>  $serialPayloadByItemId
     */
    public function post(StockAdjustment $adjustment, User $actor, array $serialPayloadByItemId = []): StockAdjustment
    {
        if ($adjustment->status !== StockAdjustmentStatus::APPROVED) {
            throw ValidationException::withMessages([
                'adjustment' => 'Hanya adjustment yang sudah APPROVED yang dapat diposting ke stok.',
            ]);
        }

        return DB::transaction(function () use ($adjustment, $actor, $serialPayloadByItemId): StockAdjustment {
            /** @var StockAdjustment $locked */
            $locked = StockAdjustment::query()
                ->whereKey($adjustment->id)
                ->with(['company', 'branch', 'warehouse', 'items.variant.product'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== StockAdjustmentStatus::APPROVED || $locked->stock_movement_id !== null) {
                throw ValidationException::withMessages([
                    'adjustment' => 'Adjustment ini sudah diposting sebelumnya.',
                ]);
            }

            $movementItems = [];
            foreach ($locked->items as $item) {
                $isIn = $item->direction === StockAdjustmentItem::DIRECTION_IN;
                $extra = $serialPayloadByItemId[$item->id] ?? [];

                $movementItems[] = [
                    'product_variant_id' => $item->product_variant_id,
                    'from_warehouse_id' => $isIn ? null : $locked->warehouse_id,
                    'to_warehouse_id' => $isIn ? $locked->warehouse_id : null,
                    'quantity' => (string) $item->quantity,
                    'unit_cost' => $item->unit_cost !== null ? (string) $item->unit_cost : null,
                    ...$extra,
                ];
            }

            $movement = $this->ledgerService->postMovement(
                company: $locked->company,
                branch: $locked->branch,
                actor: $actor,
                type: StockMovementType::ADJUSTMENT,
                items: $movementItems,
                referenceType: StockAdjustment::class,
                referenceId: $locked->id,
                notes: "Adjustment {$locked->adjustment_number}: {$locked->reason}",
            );

            $locked->forceFill([
                'status' => StockAdjustmentStatus::POSTED->value,
                'posted_at' => now('UTC'),
                'stock_movement_id' => $movement->id,
            ])->save();

            return $locked->refresh()->load(['movement', 'items.variant.product']);
        });
    }
}
