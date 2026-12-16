<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\StockOpname;
use App\Models\Warehouse;
use App\Services\Inventory\StockOpnameService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StockOpnameController extends Controller
{
    public function __construct(
        private readonly StockOpnameService $opnameService,
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        Gate::authorize('viewAny', StockOpname::class);

        $user = $request->user();

        $opnames = StockOpname::query()
            ->accessibleBy($user)
            ->with([
                'warehouse:id,branch_id,code,name',
                'warehouse.branch:id,code,name',
                'creator:id,name',
                'approver:id,name',
                'adjustment:id,stock_opname_id,adjustment_number,status',
            ])
            ->withCount('items')
            ->orderByDesc('id')
            ->paginate(20);

        $transformed = $opnames->through(static fn (StockOpname $op): array => [
            'id' => $op->id,
            'opname_number' => $op->opname_number,
            'status' => $op->status->value,
            'status_label' => $op->status->label(),
            'branch_code' => $op->warehouse?->branch?->code,
            'warehouse_code' => $op->warehouse?->code,
            'warehouse_name' => $op->warehouse?->name,
            'items_count' => $op->items_count,
            'started_at' => $op->started_at?->toIso8601String(),
            'completed_at' => $op->completed_at?->toIso8601String(),
            'created_by' => $op->creator?->name,
            'approved_by' => $op->approver?->name,
            'adjustment_id' => $op->adjustment?->id,
            'adjustment_number' => $op->adjustment?->adjustment_number,
        ]);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json($transformed);
        }

        return Inertia::render('Inventory/Opnames/Index', [
            'opnames' => $transformed,
            'warehouses' => Warehouse::query()->accessibleBy($user)->active()->with('branch:id,code')->orderBy('code')->get(['id', 'branch_id', 'code', 'name']),
            'canCreate' => $user->can('create', StockOpname::class),
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('create', StockOpname::class);

        $validated = $request->validate([
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'variant_ids' => ['nullable', 'array'],
            'variant_ids.*' => ['integer', 'exists:product_variants,id'],
        ]);

        $warehouse = Warehouse::query()->with('branch')->findOrFail((int) $validated['warehouse_id']);
        Gate::authorize('view', $warehouse);
        Gate::authorize('permission', ['inventory.adjust', $warehouse->branch_id]);

        $opname = $this->opnameService->create(
            $warehouse,
            $request->user(),
            $validated['notes'] ?? null,
            $validated['variant_ids'] ?? null,
        );

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $opname], 201);
        }

        return redirect()
            ->route('inventory.opnames.show', $opname)
            ->with('success', "Stock opname {$opname->opname_number} berhasil dimulai.");
    }

    public function show(Request $request, StockOpname $opname): Response|JsonResponse
    {
        Gate::authorize('view', $opname);

        $opname->load([
            'warehouse.branch',
            'creator:id,name',
            'approver:id,name',
            'adjustment:id,stock_opname_id,adjustment_number,status',
            'items.variant.product',
            'items.variant.unit',
        ]);

        $payload = [
            'id' => $opname->id,
            'opname_number' => $opname->opname_number,
            'status' => $opname->status->value,
            'status_label' => $opname->status->label(),
            'notes' => $opname->notes,
            'started_at' => $opname->started_at?->toIso8601String(),
            'completed_at' => $opname->completed_at?->toIso8601String(),
            'created_by' => $opname->creator?->name,
            'approved_by' => $opname->approver?->name,
            'warehouse' => [
                'id' => $opname->warehouse->id,
                'code' => $opname->warehouse->code,
                'name' => $opname->warehouse->name,
                'branch_code' => $opname->warehouse->branch?->code,
            ],
            'adjustment' => $opname->adjustment ? [
                'id' => $opname->adjustment->id,
                'adjustment_number' => $opname->adjustment->adjustment_number,
                'status' => $opname->adjustment->status->value,
            ] : null,
            'items' => $opname->items->map(static fn ($item): array => [
                'id' => $item->id,
                'product_variant_id' => $item->product_variant_id,
                'product_name' => $item->variant?->product?->name,
                'variant_sku' => $item->variant?->sku,
                'variant_name' => $item->variant?->variant_name,
                'unit_abbreviation' => $item->variant?->unit?->abbreviation,
                'system_qty' => (string) $item->system_qty,
                'physical_qty' => $item->physical_qty !== null ? (string) $item->physical_qty : '',
                'difference_qty' => $item->difference_qty !== null ? (string) $item->difference_qty : null,
                'notes' => $item->notes ?? '',
            ])->all(),
        ];

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $payload]);
        }

        return Inertia::render('Inventory/Opnames/Show', [
            'opname' => $payload,
            'canEdit' => $request->user()->can('update', $opname),
            'canApprove' => $request->user()->can('approve', $opname),
        ]);
    }

    public function recordCounts(Request $request, StockOpname $opname): RedirectResponse|JsonResponse
    {
        Gate::authorize('update', $opname);

        $validated = $request->validate([
            'counts' => ['required', 'array', 'min:1'],
            'counts.*.item_id' => ['required', 'integer'],
            'counts.*.physical_qty' => ['required', 'regex:/^\d+(\.\d{1,4})?$/'],
            'counts.*.notes' => ['nullable', 'string', 'max:500'],
        ]);

        $updated = $this->opnameService->recordCounts($opname, $validated['counts']);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $updated]);
        }

        return back()->with('success', 'Hasil perhitungan fisik berhasil disimpan.');
    }

    public function submit(Request $request, StockOpname $opname): RedirectResponse|JsonResponse
    {
        Gate::authorize('update', $opname);

        $submitted = $this->opnameService->submit($opname);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $submitted]);
        }

        return back()->with('success', "Stock opname {$submitted->opname_number} berhasil disubmit untuk approval.");
    }

    public function approve(Request $request, StockOpname $opname): RedirectResponse|JsonResponse
    {
        Gate::authorize('approve', $opname);

        $result = $this->opnameService->approve($opname, $request->user());

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $result]);
        }

        $msg = $result['adjustment']
            ? "Opname disetujui dan adjustment {$result['adjustment']->adjustment_number} dibuat (siap diposting)."
            : 'Opname disetujui tanpa selisih stok.';

        return back()->with('success', $msg);
    }
}
