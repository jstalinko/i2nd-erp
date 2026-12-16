<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\ProductVariant;
use App\Models\StockAdjustment;
use App\Models\Warehouse;
use App\Services\Inventory\StockAdjustmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StockAdjustmentController extends Controller
{
    public function __construct(
        private readonly StockAdjustmentService $adjustmentService,
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        Gate::authorize('viewAny', StockAdjustment::class);

        $user = $request->user();

        $adjustments = StockAdjustment::query()
            ->accessibleBy($user)
            ->with([
                'warehouse:id,branch_id,code,name',
                'warehouse.branch:id,code,name',
                'creator:id,name',
                'approver:id,name',
                'movement:id,movement_number',
            ])
            ->withCount('items')
            ->orderByDesc('id')
            ->paginate(20);

        $transformed = $adjustments->through(static fn (StockAdjustment $adj): array => [
            'id' => $adj->id,
            'adjustment_number' => $adj->adjustment_number,
            'reason' => $adj->reason,
            'status' => $adj->status->value,
            'status_label' => $adj->status->label(),
            'branch_code' => $adj->warehouse?->branch?->code,
            'warehouse_code' => $adj->warehouse?->code,
            'warehouse_name' => $adj->warehouse?->name,
            'items_count' => $adj->items_count,
            'created_by' => $adj->creator?->name,
            'approved_by' => $adj->approver?->name,
            'movement_id' => $adj->stock_movement_id,
            'movement_number' => $adj->movement?->movement_number,
        ]);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json($transformed);
        }

        return Inertia::render('Inventory/Adjustments/Index', [
            'adjustments' => $transformed,
            'warehouses' => Warehouse::query()->accessibleBy($user)->active()->orderBy('code')->get(['id', 'branch_id', 'code', 'name']),
            'variants' => ProductVariant::query()
                ->active()
                ->whereHas('product', static fn ($q) => $q->where('company_id', $user->company_id)->where('is_active', true))
                ->with('product:id,name,product_type')
                ->orderBy('sku')
                ->get(['id', 'product_id', 'sku', 'variant_name']),
            'canCreate' => $user->can('create', StockAdjustment::class),
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('create', StockAdjustment::class);

        $validated = $request->validate([
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'reason' => ['required', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'items.*.direction' => ['required', 'in:IN,OUT'],
            'items.*.quantity' => ['required', 'regex:/^\d+(\.\d{1,4})?$/'],
            'items.*.unit_cost' => ['nullable', 'regex:/^\d+(\.\d{1,2})?$/'],
            'items.*.notes' => ['nullable', 'string', 'max:500'],
        ]);

        $warehouse = Warehouse::query()->with('branch')->findOrFail((int) $validated['warehouse_id']);
        Gate::authorize('view', $warehouse);
        Gate::authorize('permission', ['inventory.adjust', $warehouse->branch_id]);

        $adjustment = $this->adjustmentService->create(
            warehouse: $warehouse,
            actor: $request->user(),
            reason: (string) $validated['reason'],
            items: $validated['items'],
        );

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $adjustment], 201);
        }

        return redirect()
            ->route('inventory.adjustments.show', $adjustment)
            ->with('success', "Draft adjustment {$adjustment->adjustment_number} berhasil dibuat.");
    }

    public function show(Request $request, StockAdjustment $adjustment): Response|JsonResponse
    {
        Gate::authorize('view', $adjustment);

        $adjustment->load([
            'warehouse.branch',
            'opname:id,opname_number',
            'creator:id,name',
            'approver:id,name',
            'movement:id,movement_number',
            'items.variant.product',
            'items.variant.unit',
        ]);

        $payload = [
            'id' => $adjustment->id,
            'adjustment_number' => $adjustment->adjustment_number,
            'reason' => $adjustment->reason,
            'status' => $adjustment->status->value,
            'status_label' => $adjustment->status->label(),
            'rejected_reason' => $adjustment->rejected_reason,
            'approved_at' => $adjustment->approved_at?->toIso8601String(),
            'posted_at' => $adjustment->posted_at?->toIso8601String(),
            'created_by' => $adjustment->creator?->name,
            'approved_by' => $adjustment->approver?->name,
            'warehouse' => [
                'id' => $adjustment->warehouse->id,
                'code' => $adjustment->warehouse->code,
                'name' => $adjustment->warehouse->name,
                'branch_code' => $adjustment->warehouse->branch?->code,
            ],
            'opname' => $adjustment->opname ? [
                'id' => $adjustment->opname->id,
                'opname_number' => $adjustment->opname->opname_number,
            ] : null,
            'movement' => $adjustment->movement ? [
                'id' => $adjustment->movement->id,
                'movement_number' => $adjustment->movement->movement_number,
            ] : null,
            'items' => $adjustment->items->map(static fn ($item): array => [
                'id' => $item->id,
                'product_variant_id' => $item->product_variant_id,
                'product_name' => $item->variant?->product?->name,
                'product_type' => $item->variant?->product?->product_type?->value,
                'variant_sku' => $item->variant?->sku,
                'variant_name' => $item->variant?->variant_name,
                'unit_abbreviation' => $item->variant?->unit?->abbreviation,
                'direction' => $item->direction,
                'quantity' => (string) $item->quantity,
                'unit_cost' => $item->unit_cost !== null ? (string) $item->unit_cost : null,
                'notes' => $item->notes,
            ])->all(),
        ];

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $payload]);
        }

        return Inertia::render('Inventory/Adjustments/Show', [
            'adjustment' => $payload,
            'canSubmit' => $request->user()->can('submit', $adjustment),
            'canApprove' => $request->user()->can('approve', $adjustment),
            'canPost' => $request->user()->can('post', $adjustment),
        ]);
    }

    public function submit(Request $request, StockAdjustment $adjustment): RedirectResponse|JsonResponse
    {
        Gate::authorize('submit', $adjustment);

        $updated = $this->adjustmentService->submit($adjustment);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $updated]);
        }

        return back()->with('success', 'Adjustment diajukan untuk approval.');
    }

    public function approve(Request $request, StockAdjustment $adjustment): RedirectResponse|JsonResponse
    {
        Gate::authorize('approve', $adjustment);

        $updated = $this->adjustmentService->approve($adjustment, $request->user());

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $updated]);
        }

        return back()->with('success', 'Adjustment disetujui. Silakan lakukan posting untuk memengaruhi saldo stok.');
    }

    public function reject(Request $request, StockAdjustment $adjustment): RedirectResponse|JsonResponse
    {
        Gate::authorize('approve', $adjustment);

        $validated = $request->validate([
            'rejected_reason' => ['required', 'string', 'max:500'],
        ]);

        $updated = $this->adjustmentService->reject($adjustment, $request->user(), (string) $validated['rejected_reason']);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $updated]);
        }

        return back()->with('success', 'Adjustment ditolak.');
    }

    public function post(Request $request, StockAdjustment $adjustment): RedirectResponse|JsonResponse
    {
        Gate::authorize('post', $adjustment);

        $validated = $request->validate([
            'serial_payloads' => ['sometimes', 'array'],
        ]);

        $posted = $this->adjustmentService->post(
            $adjustment,
            $request->user(),
            $validated['serial_payloads'] ?? []
        );

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $posted]);
        }

        return back()->with('success', "Adjustment {$posted->adjustment_number} berhasil diposting ke stock ledger.");
    }
}
