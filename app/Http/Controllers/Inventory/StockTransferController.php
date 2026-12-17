<?php

namespace App\Http\Controllers\Inventory;

use App\Enums\SerialStatus;
use App\Enums\WarehouseType;
use App\Http\Controllers\Controller;
use App\Models\ProductSerial;
use App\Models\ProductVariant;
use App\Models\StockBalance;
use App\Models\StockTransfer;
use App\Models\StockTransferDiscrepancy;
use App\Models\Warehouse;
use App\Services\Inventory\StockTransferService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StockTransferController extends Controller
{
    public function __construct(
        private readonly StockTransferService $transferService,
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        Gate::authorize('viewAny', StockTransfer::class);

        $user = $request->user();
        $search = trim((string) $request->query('search', ''));
        $status = trim((string) $request->query('status', ''));

        $transfers = StockTransfer::query()
            ->accessibleBy($user)
            ->with([
                'sourceWarehouse.branch:id,code,name',
                'destinationWarehouse.branch:id,code,name',
                'requester:id,name',
                'approver:id,name',
            ])
            ->withCount(['items', 'discrepancies'])
            ->when($search !== '', static fn ($q) => $q->where('transfer_number', 'like', "%{$search}%"))
            ->when($status !== '', static fn ($q) => $q->where('status', $status))
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $transformed = $transfers->through(static fn (StockTransfer $t): array => [
            'id' => $t->id,
            'transfer_number' => $t->transfer_number,
            'status' => $t->status->value,
            'status_label' => $t->status->label(),
            'source' => "{$t->sourceWarehouse->branch->code} / {$t->sourceWarehouse->code} — {$t->sourceWarehouse->name}",
            'destination' => "{$t->destinationWarehouse->branch->code} / {$t->destinationWarehouse->code} — {$t->destinationWarehouse->name}",
            'is_inter_branch' => (int) $t->sourceWarehouse->branch_id !== (int) $t->destinationWarehouse->branch_id,
            'requester' => $t->requester?->name,
            'approver' => $t->approver?->name,
            'items_count' => $t->items_count,
            'discrepancies_count' => $t->discrepancies_count,
            'requested_at' => $t->requested_at?->toIso8601String(),
            'shipped_at' => $t->shipped_at?->toIso8601String(),
            'received_at' => $t->received_at?->toIso8601String(),
        ]);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json($transformed);
        }

        return Inertia::render('Inventory/Transfers/Index', [
            'transfers' => $transformed,
            'filters' => ['search' => $search, 'status' => $status],
            'canCreate' => $user->can('create', StockTransfer::class),
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', StockTransfer::class);

        $user = $request->user();
        $companyId = (int) $user->company_id;

        $allCompanyWarehouses = Warehouse::query()
            ->where('is_active', true)
            ->where('type', '!=', WarehouseType::TRANSIT->value)
            ->whereHas('branch', static fn ($q) => $q->where('company_id', $companyId)->where('is_active', true))
            ->with('branch:id,company_id,code,name')
            ->orderBy('branch_id')
            ->orderBy('name')
            ->get();

        $sourceWarehouses = $allCompanyWarehouses
            ->filter(static fn (Warehouse $w): bool => $user->canAccessWarehouse($w))
            ->values();

        $mapWarehouse = static fn (Warehouse $w): array => [
            'id' => $w->id,
            'branch_id' => $w->branch_id,
            'branch_code' => $w->branch->code,
            'branch_name' => $w->branch->name,
            'code' => $w->code,
            'name' => $w->name,
            'type' => $w->type->value,
        ];

        return Inertia::render('Inventory/Transfers/Create', [
            'sourceWarehouses' => $sourceWarehouses->map($mapWarehouse)->all(),
            'destinationWarehouses' => $allCompanyWarehouses->map($mapWarehouse)->all(),
        ]);
    }

    public function sourceStock(Request $request): JsonResponse
    {
        Gate::authorize('create', StockTransfer::class);

        $validated = $request->validate([
            'warehouse_id' => ['required', 'integer'],
        ]);

        $user = $request->user();
        $warehouse = Warehouse::query()->with('branch')->findOrFail((int) $validated['warehouse_id']);

        if ((int) $warehouse->branch->company_id !== (int) $user->company_id || ! $user->canAccessWarehouse($warehouse)) {
            abort(403, 'Anda tidak memiliki akses ke gudang asal ini.');
        }

        $balances = StockBalance::query()
            ->where('warehouse_id', $warehouse->id)
            ->where('quantity', '>', 0)
            ->get()
            ->keyBy('product_variant_id');

        $variantIds = $balances->keys()->all();
        if ($variantIds === []) {
            return response()->json(['data' => []]);
        }

        $serialsByVariant = ProductSerial::query()
            ->where('warehouse_id', $warehouse->id)
            ->where('status', SerialStatus::AVAILABLE->value)
            ->whereIn('product_variant_id', $variantIds)
            ->orderBy('id')
            ->get(['id', 'product_variant_id', 'imei1', 'imei2', 'serial_number'])
            ->groupBy('product_variant_id');

        $variants = ProductVariant::query()
            ->whereIn('id', $variantIds)
            ->where('is_active', true)
            ->whereHas('product', static fn ($q) => $q->where('company_id', $user->company_id)->where('is_active', true))
            ->with(['product:id,name,product_type', 'unit:id,abbreviation'])
            ->orderBy('sku')
            ->get();

        $data = $variants->map(static function (ProductVariant $v) use ($balances, $serialsByVariant): array {
            $bal = $balances->get($v->id);
            $serials = $serialsByVariant->get($v->id, collect());

            return [
                'id' => $v->id,
                'sku' => $v->sku,
                'product_name' => $v->product->name,
                'variant_name' => $v->variant_name,
                'product_type' => $v->product->product_type->value,
                'unit_code' => $v->unit?->abbreviation ?? 'PCS',
                'available_quantity' => $v->product->isSerialized()
                    ? (string) $serials->count()
                    : ($bal ? $bal->availableQuantity() : '0.0000'),
                'available_serials' => $serials->map(static fn (ProductSerial $s): array => [
                    'id' => $s->id,
                    'imei1' => $s->imei1,
                    'serial_number' => $s->serial_number,
                ])->values()->all(),
            ];
        })->filter(static fn (array $row): bool => (float) $row['available_quantity'] > 0)->values()->all();

        return response()->json(['data' => $data]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('create', StockTransfer::class);

        $validated = $request->validate([
            'source_warehouse_id' => ['required', 'integer'],
            'destination_warehouse_id' => ['required', 'integer', 'different:source_warehouse_id'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_variant_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'regex:/^\d+(\.\d{1,4})?$/'],
            'items.*.serial_ids' => ['sometimes', 'array'],
            'items.*.serial_ids.*' => ['integer'],
        ]);

        $user = $request->user();
        $sourceWh = Warehouse::query()->with('branch')->findOrFail((int) $validated['source_warehouse_id']);
        $destWh = Warehouse::query()->with('branch')->findOrFail((int) $validated['destination_warehouse_id']);

        if ((int) $sourceWh->branch->company_id !== (int) $user->company_id || ! $user->canAccessWarehouse($sourceWh)) {
            abort(403, 'Anda tidak memiliki akses ke gudang asal ini.');
        }

        if ((int) $destWh->branch->company_id !== (int) $user->company_id) {
            abort(403, 'Gudang tujuan tidak termasuk dalam perusahaan ini.');
        }

        $transfer = $this->transferService->create(
            company: $user->company,
            sourceWarehouse: $sourceWh,
            destinationWarehouse: $destWh,
            requester: $user,
            items: $validated['items'],
            notes: $validated['notes'] ?? null,
        );

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $transfer], 201);
        }

        return redirect()
            ->route('inventory.transfers.show', $transfer)
            ->with('success', "Draft transfer {$transfer->transfer_number} berhasil dibuat.");
    }

    public function show(Request $request, StockTransfer $transfer): Response|JsonResponse
    {
        Gate::authorize('view', $transfer);

        $transfer->load([
            'sourceWarehouse.branch:id,code,name',
            'transitWarehouse:id,code,name',
            'destinationWarehouse.branch:id,code,name',
            'requester:id,name',
            'approver:id,name',
            'shipper:id,name',
            'receiver:id,name',
            'shipMovement:id,movement_number,posted_at',
            'movements:id,movement_number,movement_type,posted_at,notes,reference_type,reference_id',
            'items.variant.product:id,name,product_type',
            'items.serials:id,imei1,imei2,serial_number,status,warehouse_id',
            'discrepancies.item.variant.product:id,name',
            'discrepancies.serial:id,imei1,status',
            'discrepancies.reporter:id,name',
            'discrepancies.approver:id,name',
            'discrepancies.adjustmentMovement:id,movement_number',
        ]);

        $payload = [
            'id' => $transfer->id,
            'transfer_number' => $transfer->transfer_number,
            'status' => $transfer->status->value,
            'status_label' => $transfer->status->label(),
            'notes' => $transfer->notes,
            'rejected_reason' => $transfer->rejected_reason,
            'requested_at' => $transfer->requested_at?->toIso8601String(),
            'approved_at' => $transfer->approved_at?->toIso8601String(),
            'shipped_at' => $transfer->shipped_at?->toIso8601String(),
            'received_at' => $transfer->received_at?->toIso8601String(),
            'requester' => $transfer->requester?->name,
            'requester_id' => $transfer->requested_by,
            'approver' => $transfer->approver?->name,
            'shipper' => $transfer->shipper?->name,
            'receiver' => $transfer->receiver?->name,
            'source_warehouse' => [
                'id' => $transfer->sourceWarehouse->id,
                'code' => $transfer->sourceWarehouse->code,
                'name' => $transfer->sourceWarehouse->name,
                'branch_code' => $transfer->sourceWarehouse->branch->code,
                'branch_name' => $transfer->sourceWarehouse->branch->name,
            ],
            'transit_warehouse' => $transfer->transitWarehouse ? [
                'id' => $transfer->transitWarehouse->id,
                'code' => $transfer->transitWarehouse->code,
                'name' => $transfer->transitWarehouse->name,
            ] : null,
            'destination_warehouse' => [
                'id' => $transfer->destinationWarehouse->id,
                'code' => $transfer->destinationWarehouse->code,
                'name' => $transfer->destinationWarehouse->name,
                'branch_code' => $transfer->destinationWarehouse->branch->code,
                'branch_name' => $transfer->destinationWarehouse->branch->name,
            ],
            'movements' => $transfer->movements->map(static fn ($m): array => [
                'id' => $m->id,
                'movement_number' => $m->movement_number,
                'movement_type' => $m->movement_type->value,
                'posted_at' => $m->posted_at?->toIso8601String(),
                'notes' => $m->notes,
            ])->all(),
            'items' => $transfer->items->map(static fn ($item): array => [
                'id' => $item->id,
                'product_variant_id' => $item->product_variant_id,
                'product_name' => $item->variant?->product?->name,
                'variant_sku' => $item->variant?->sku,
                'product_type' => $item->variant?->product?->product_type?->value,
                'quantity' => (string) $item->quantity,
                'received_quantity' => (string) $item->received_quantity,
                'discrepancy_quantity' => (string) $item->discrepancy_quantity,
                'remaining_transit_quantity' => $item->remainingTransitQuantity(),
                'unit_cost' => $item->unit_cost !== null ? (string) $item->unit_cost : null,
                'serials' => $item->serials->map(static fn ($s): array => [
                    'id' => $s->id,
                    'imei1' => $s->imei1,
                    'serial_status' => $s->status->value,
                    'transfer_status' => $s->pivot?->status,
                    'received_at' => $s->pivot?->received_at,
                    'discrepancy_notes' => $s->pivot?->discrepancy_notes,
                ])->all(),
            ])->all(),
            'discrepancies' => $transfer->discrepancies->map(static fn (StockTransferDiscrepancy $d): array => [
                'id' => $d->id,
                'item_id' => $d->stock_transfer_item_id,
                'product_name' => $d->item?->variant?->product?->name,
                'variant_sku' => $d->item?->variant?->sku,
                'imei1' => $d->serial?->imei1,
                'discrepancy_type' => $d->discrepancy_type,
                'quantity' => (string) $d->quantity,
                'notes' => $d->notes,
                'status' => $d->status,
                'reporter' => $d->reporter?->name,
                'reported_by' => $d->reported_by,
                'approver' => $d->approver?->name,
                'rejected_reason' => $d->rejected_reason,
                'adjustment_movement' => $d->adjustmentMovement ? [
                    'id' => $d->adjustmentMovement->id,
                    'movement_number' => $d->adjustmentMovement->movement_number,
                ] : null,
            ])->all(),
        ];

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $payload]);
        }

        $user = $request->user();

        return Inertia::render('Inventory/Transfers/Show', [
            'transfer' => $payload,
            'canApprove' => $user->can('approve', $transfer),
            'canShip' => $user->can('ship', $transfer),
            'canReceive' => $user->can('receive', $transfer),
            'currentUserId' => $user->id,
            'enforceMakerChecker' => (bool) config('erp.transfer.enforce_maker_checker', true),
        ]);
    }

    public function submit(Request $request, StockTransfer $transfer): RedirectResponse|JsonResponse
    {
        Gate::authorize('ship', $transfer);

        $updated = $this->transferService->submit($transfer);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $updated]);
        }

        return back()->with('success', "Transfer {$updated->transfer_number} diajukan untuk approval.");
    }

    public function approve(Request $request, StockTransfer $transfer): RedirectResponse|JsonResponse
    {
        Gate::authorize('approve', $transfer);

        $updated = $this->transferService->approve($transfer, $request->user());

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $updated]);
        }

        return back()->with('success', "Transfer {$updated->transfer_number} berhasil disetujui.");
    }

    public function reject(Request $request, StockTransfer $transfer): RedirectResponse|JsonResponse
    {
        Gate::authorize('approve', $transfer);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $updated = $this->transferService->reject($transfer, $request->user(), (string) $validated['reason']);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $updated]);
        }

        return back()->with('success', "Transfer {$updated->transfer_number} ditolak.");
    }

    public function cancel(Request $request, StockTransfer $transfer): RedirectResponse|JsonResponse
    {
        Gate::authorize('ship', $transfer);

        $updated = $this->transferService->cancel($transfer);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $updated]);
        }

        return back()->with('success', "Transfer {$updated->transfer_number} dibatalkan.");
    }

    public function ship(Request $request, StockTransfer $transfer): RedirectResponse|JsonResponse
    {
        Gate::authorize('ship', $transfer);

        $updated = $this->transferService->ship($transfer, $request->user());

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $updated]);
        }

        return back()->with('success', "Pengiriman transfer {$updated->transfer_number} berhasil diposting. Stok masuk status IN_TRANSIT.");
    }

    public function receive(Request $request, StockTransfer $transfer): RedirectResponse|JsonResponse
    {
        Gate::authorize('receive', $transfer);

        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.stock_transfer_item_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'regex:/^\d+(\.\d{1,4})?$/'],
            'items.*.serial_ids' => ['sometimes', 'array'],
            'items.*.serial_ids.*' => ['integer'],
        ]);

        $updated = $this->transferService->receive($transfer, $request->user(), $validated['items']);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $updated]);
        }

        return back()->with('success', "Penerimaan transfer {$updated->transfer_number} berhasil diposting (status: {$updated->status->value}).");
    }

    public function reportDiscrepancy(Request $request, StockTransfer $transfer): RedirectResponse|JsonResponse
    {
        Gate::authorize('receive', $transfer);

        $validated = $request->validate([
            'stock_transfer_item_id' => ['required', 'integer'],
            'discrepancy_type' => ['required', 'string', 'in:MISSING,DAMAGED,SHORTAGE'],
            'quantity' => ['required', 'regex:/^\d+(\.\d{1,4})?$/'],
            'product_serial_id' => ['nullable', 'integer'],
            'notes' => ['required', 'string', 'max:500'],
        ]);

        $discrepancy = $this->transferService->reportDiscrepancy($transfer, $request->user(), $validated);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $discrepancy], 201);
        }

        return back()->with('success', 'Laporan selisih transfer berhasil dikirim untuk approval.');
    }

    public function approveDiscrepancy(Request $request, StockTransfer $transfer, StockTransferDiscrepancy $discrepancy): RedirectResponse|JsonResponse
    {
        Gate::authorize('approve', $transfer);
        if ((int) $discrepancy->stock_transfer_id !== (int) $transfer->id) {
            abort(404);
        }

        $updated = $this->transferService->approveDiscrepancy($discrepancy, $request->user());

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $updated]);
        }

        return back()->with('success', 'Selisih transfer disetujui dan stok transit telah disesuaikan.');
    }

    public function rejectDiscrepancy(Request $request, StockTransfer $transfer, StockTransferDiscrepancy $discrepancy): RedirectResponse|JsonResponse
    {
        Gate::authorize('approve', $transfer);
        if ((int) $discrepancy->stock_transfer_id !== (int) $transfer->id) {
            abort(404);
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $updated = $this->transferService->rejectDiscrepancy($discrepancy, $request->user(), (string) $validated['reason']);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $updated]);
        }

        return back()->with('success', 'Laporan selisih transfer telah ditolak.');
    }
}
