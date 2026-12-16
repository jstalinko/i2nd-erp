<?php

namespace App\Services\Inventory;

use App\Enums\StockAdjustmentStatus;
use App\Enums\StockOpnameStatus;
use App\Models\StockAdjustment;
use App\Models\StockAdjustmentItem;
use App\Models\StockBalance;
use App\Models\StockOpname;
use App\Models\StockOpnameItem;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Foundation\ActiveContextService;
use App\Services\Foundation\DocumentSequenceService;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockOpnameService
{
    public function __construct(
        private readonly DocumentSequenceService $sequenceService,
        private readonly ActiveContextService $contextService,
        private readonly StockAdjustmentService $adjustmentService,
    ) {}

    /**
     * Start a stock opname session by snapshotting current system_qty for variants in the warehouse.
     *
     * @param  list<int>|null  $variantIds
     */
    public function create(Warehouse $warehouse, User $actor, ?string $notes = null, ?array $variantIds = null): StockOpname
    {
        $warehouse->loadMissing('branch.company');
        $branch = $warehouse->branch;
        $company = $branch->company;

        $this->contextService->assertUsableForTransaction($company, $branch, $warehouse);

        return DB::transaction(function () use ($company, $branch, $warehouse, $actor, $notes, $variantIds): StockOpname {
            $generated = $this->sequenceService->nextNumber($company, 'STOCK_OPNAME', 'OPN', $branch);

            $opname = StockOpname::query()->create([
                'company_id' => $company->id,
                'branch_id' => $branch->id,
                'warehouse_id' => $warehouse->id,
                'opname_number' => $generated->formattedNumber,
                'status' => StockOpnameStatus::IN_PROGRESS->value,
                'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
                'started_at' => now('UTC'),
                'created_by' => $actor->id,
            ]);

            $balances = StockBalance::query()
                ->where('warehouse_id', $warehouse->id)
                ->when($variantIds !== null && $variantIds !== [], static fn ($q) => $q->whereIn('product_variant_id', $variantIds))
                ->get()
                ->keyBy('product_variant_id');

            $targetVariantIds = $variantIds !== null && $variantIds !== []
                ? array_values(array_unique(array_map('intval', $variantIds)))
                : $balances->keys()->map(static fn ($id): int => (int) $id)->all();

            foreach ($targetVariantIds as $variantId) {
                $balance = $balances->get($variantId);

                StockOpnameItem::query()->create([
                    'stock_opname_id' => $opname->id,
                    'product_variant_id' => $variantId,
                    'system_qty' => $balance ? (string) $balance->quantity : '0.0000',
                    'physical_qty' => null,
                    'difference_qty' => null,
                ]);
            }

            return $opname->load(['items.variant.product', 'warehouse.branch']);
        });
    }

    /**
     * @param  list<array{item_id: int, physical_qty: string, notes?: ?string}>  $counts
     */
    public function recordCounts(StockOpname $opname, array $counts): StockOpname
    {
        if (! in_array($opname->status, [StockOpnameStatus::DRAFT, StockOpnameStatus::IN_PROGRESS], true)) {
            throw ValidationException::withMessages([
                'opname' => 'Opname tidak dapat diubah karena sudah disubmit atau selesai.',
            ]);
        }

        return DB::transaction(function () use ($opname, $counts): StockOpname {
            $items = $opname->items()->get()->keyBy('id');

            foreach ($counts as $idx => $entry) {
                $itemId = (int) ($entry['item_id'] ?? 0);
                /** @var StockOpnameItem|null $item */
                $item = $items->get($itemId);

                if (! $item) {
                    throw ValidationException::withMessages([
                        "counts.{$idx}.item_id" => 'Item opname tidak ditemukan.',
                    ]);
                }

                $rawPhysical = trim((string) ($entry['physical_qty'] ?? ''));
                if ($rawPhysical === '' || ! preg_match('/^\d+(\.\d{1,4})?$/', $rawPhysical)) {
                    throw ValidationException::withMessages([
                        "counts.{$idx}.physical_qty" => 'Jumlah fisik harus berupa angka non-negatif.',
                    ]);
                }

                $physical = BigDecimal::of($rawPhysical)->toScale(4);
                $system = BigDecimal::of((string) $item->system_qty)->toScale(4);
                $diff = $physical->minus($system)->toScale(4);

                $item->forceFill([
                    'physical_qty' => (string) $physical,
                    'difference_qty' => (string) $diff,
                    'notes' => isset($entry['notes']) && trim((string) $entry['notes']) !== ''
                        ? trim((string) $entry['notes'])
                        : null,
                ])->save();
            }

            return $opname->refresh()->load(['items.variant.product']);
        });
    }

    public function submit(StockOpname $opname): StockOpname
    {
        if ($opname->status !== StockOpnameStatus::IN_PROGRESS) {
            throw ValidationException::withMessages([
                'opname' => 'Hanya opname berstatus IN_PROGRESS yang dapat disubmit.',
            ]);
        }

        $uncounted = $opname->items()->whereNull('physical_qty')->exists();
        if ($uncounted) {
            throw ValidationException::withMessages([
                'opname' => 'Semua item opname harus diisi jumlah fisiknya sebelum disubmit.',
            ]);
        }

        $opname->status = StockOpnameStatus::SUBMITTED;
        $opname->save();

        return $opname->refresh();
    }

    /**
     * Approve a submitted opname and create a linked StockAdjustment for any non-zero variances.
     * Note: Approval does NOT mutate stock immediately; posting the adjustment is a separate validated action.
     *
     * @return array{opname: StockOpname, adjustment: ?StockAdjustment}
     */
    public function approve(StockOpname $opname, User $approver): array
    {
        if ($opname->status !== StockOpnameStatus::SUBMITTED) {
            throw ValidationException::withMessages([
                'opname' => 'Hanya opname berstatus SUBMITTED yang dapat disetujui.',
            ]);
        }

        if ((int) $opname->created_by === (int) $approver->id && ! $approver->hasGlobalBranchAccess()) {
            throw ValidationException::withMessages([
                'opname' => 'Pembuat opname tidak dapat menyetujui opname miliknya sendiri (maker-checker).',
            ]);
        }

        return DB::transaction(function () use ($opname, $approver): array {
            $opname->loadMissing(['warehouse.branch.company', 'items']);

            $opname->forceFill([
                'status' => StockOpnameStatus::COMPLETED->value,
                'approved_by' => $approver->id,
                'completed_at' => now('UTC'),
            ])->save();

            $varianceItems = [];
            foreach ($opname->items as $item) {
                $diff = BigDecimal::of((string) ($item->difference_qty ?? '0'));
                if ($diff->isZero()) {
                    continue;
                }

                $varianceItems[] = [
                    'product_variant_id' => $item->product_variant_id,
                    'direction' => $diff->isPositive() ? StockAdjustmentItem::DIRECTION_IN : StockAdjustmentItem::DIRECTION_OUT,
                    'quantity' => (string) $diff->abs()->toScale(4),
                    'notes' => "Selisih opname {$opname->opname_number}",
                ];
            }

            $adjustment = null;
            if ($varianceItems !== []) {
                $adjustment = $this->adjustmentService->create(
                    warehouse: $opname->warehouse,
                    actor: $approver,
                    reason: "Penyesuaian dari Stock Opname {$opname->opname_number}",
                    items: $varianceItems,
                    opname: $opname,
                    initialStatus: StockAdjustmentStatus::APPROVED,
                    approver: $approver,
                );
            }

            return [
                'opname' => $opname->refresh(),
                'adjustment' => $adjustment,
            ];
        });
    }
}
