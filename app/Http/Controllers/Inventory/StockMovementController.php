<?php

namespace App\Http\Controllers\Inventory;

use App\Enums\StockMovementType;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\Inventory\StockLedgerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class StockMovementController extends Controller
{
    public function __construct(
        private readonly StockLedgerService $ledgerService,
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        Gate::authorize('viewAny', StockMovement::class);

        $user = $request->user();
        $warehouseId = $request->query('warehouse_id');
        $type = strtoupper(trim((string) $request->query('movement_type', '')));
        $search = trim((string) $request->query('search', ''));

        $movements = StockMovement::query()
            ->accessibleBy($user)
            ->with([
                'branch:id,code,name',
                'poster:id,name',
                'reversal:id,reversed_movement_id,movement_number',
                'items.variant:id,product_id,sku,variant_name',
                'items.variant.product:id,name,product_type',
                'items.fromWarehouse:id,code,name',
                'items.toWarehouse:id,code,name',
            ])
            ->when($warehouseId !== null && $warehouseId !== '', static function ($q) use ($warehouseId): void {
                $q->whereHas('items', static function ($iq) use ($warehouseId): void {
                    $iq->where('from_warehouse_id', (int) $warehouseId)
                        ->orWhere('to_warehouse_id', (int) $warehouseId);
                });
            })
            ->when($type !== '' && in_array($type, StockMovementType::values(), true), static fn ($q) => $q->where('movement_type', $type))
            ->when($search !== '', static fn ($q) => $q->where('movement_number', 'like', "%{$search}%"))
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $transformed = $movements->through(static fn (StockMovement $m): array => [
            'id' => $m->id,
            'movement_number' => $m->movement_number,
            'movement_type' => $m->movement_type->value,
            'movement_type_label' => $m->movement_type->label(),
            'status' => $m->status,
            'branch_code' => $m->branch?->code,
            'branch_name' => $m->branch?->name,
            'posted_at' => $m->posted_at?->toIso8601String(),
            'posted_by' => $m->poster?->name,
            'is_reversed' => $m->reversal !== null,
            'reversal_number' => $m->reversal?->movement_number,
            'notes' => $m->notes,
            'items_summary' => $m->items->map(static fn ($item): array => [
                'variant_sku' => $item->variant?->sku,
                'product_name' => $item->variant?->product?->name,
                'from_warehouse' => $item->fromWarehouse?->code,
                'to_warehouse' => $item->toWarehouse?->code,
                'quantity' => (string) $item->quantity,
            ])->all(),
        ]);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json($transformed);
        }

        return Inertia::render('Inventory/Movements/Index', [
            'movements' => $transformed,
            'warehouses' => Warehouse::query()->accessibleBy($user)->orderBy('code')->get(['id', 'code', 'name']),
            'movementTypes' => StockMovementType::options(),
            'filters' => [
                'warehouse_id' => $warehouseId ? (string) $warehouseId : '',
                'movement_type' => $type,
                'search' => $search,
            ],
            'canCreate' => $user->can('create', StockMovement::class),
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', StockMovement::class);

        $user = $request->user();

        return Inertia::render('Inventory/Movements/Create', [
            'warehouses' => Warehouse::query()
                ->accessibleBy($user)
                ->active()
                ->with('branch:id,code,name')
                ->orderBy('code')
                ->get(['id', 'branch_id', 'code', 'name', 'type']),
            'variants' => ProductVariant::query()
                ->active()
                ->whereHas('product', static fn ($q) => $q->where('company_id', $user->company_id)->where('is_active', true))
                ->with(['product:id,sku,name,product_type', 'unit:id,abbreviation,precision'])
                ->orderBy('sku')
                ->get(['id', 'product_id', 'sku', 'variant_name', 'unit_id', 'condition']),
            'movementTypes' => [
                ['value' => StockMovementType::RECEIPT->value, 'label' => StockMovementType::RECEIPT->label()],
                ['value' => StockMovementType::SALE->value, 'label' => StockMovementType::SALE->label()],
                ['value' => StockMovementType::SERVICE_ISSUE->value, 'label' => StockMovementType::SERVICE_ISSUE->label()],
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('create', StockMovement::class);

        $validated = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'movement_type' => ['required', Rule::enum(StockMovementType::class)],
            'reference_type' => ['nullable', 'string', 'max:80'],
            'reference_id' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'items.*.from_warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'items.*.to_warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'items.*.quantity' => ['required'],
            'items.*.unit_cost' => ['nullable'],
            'items.*.serial_ids' => ['sometimes', 'array'],
            'items.*.new_serials' => ['sometimes', 'array'],
        ]);

        $branch = Branch::query()->findOrFail((int) $validated['branch_id']);
        Gate::authorize('view', $branch);
        Gate::authorize('permission', ['inventory.adjust', $branch]);

        foreach ($validated['items'] as $item) {
            if (! empty($item['from_warehouse_id'])) {
                $fromWh = Warehouse::query()->with('branch')->findOrFail((int) $item['from_warehouse_id']);
                Gate::authorize('view', $fromWh);
            }
            if (! empty($item['to_warehouse_id'])) {
                $toWh = Warehouse::query()->with('branch')->findOrFail((int) $item['to_warehouse_id']);
                Gate::authorize('view', $toWh);
            }
        }

        $movement = $this->ledgerService->postMovement(
            company: $request->user()->company,
            branch: $branch,
            actor: $request->user(),
            type: StockMovementType::from((string) $validated['movement_type']),
            items: $validated['items'],
            referenceType: $validated['reference_type'] ?? 'MANUAL_INVENTORY',
            referenceId: isset($validated['reference_id']) ? (int) $validated['reference_id'] : null,
            notes: $validated['notes'] ?? null,
        );

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $movement], 201);
        }

        return redirect()
            ->route('inventory.movements.show', $movement)
            ->with('success', "Mutasi stok {$movement->movement_number} berhasil diposting.");
    }

    public function show(Request $request, StockMovement $movement): Response|JsonResponse
    {
        Gate::authorize('view', $movement);

        $movement->load([
            'branch:id,code,name',
            'creator:id,name',
            'poster:id,name',
            'reversedMovement:id,movement_number',
            'reversal:id,reversed_movement_id,movement_number',
            'items.variant.product',
            'items.variant.unit',
            'items.fromWarehouse:id,code,name',
            'items.toWarehouse:id,code,name',
            'items.serials:id,imei1,imei2,serial_number,status',
        ]);

        $payload = [
            'id' => $movement->id,
            'movement_number' => $movement->movement_number,
            'movement_type' => $movement->movement_type->value,
            'movement_type_label' => $movement->movement_type->label(),
            'status' => $movement->status,
            'reference_type' => $movement->reference_type,
            'reference_id' => $movement->reference_id,
            'notes' => $movement->notes,
            'posted_at' => $movement->posted_at?->toIso8601String(),
            'posted_by' => $movement->poster?->name,
            'created_by' => $movement->creator?->name,
            'branch' => $movement->branch ? ['id' => $movement->branch->id, 'code' => $movement->branch->code, 'name' => $movement->branch->name] : null,
            'reversed_movement' => $movement->reversedMovement ? ['id' => $movement->reversedMovement->id, 'movement_number' => $movement->reversedMovement->movement_number] : null,
            'reversal' => $movement->reversal ? ['id' => $movement->reversal->id, 'movement_number' => $movement->reversal->movement_number] : null,
            'items' => $movement->items->map(static fn ($item): array => [
                'id' => $item->id,
                'product_name' => $item->variant?->product?->name,
                'product_type' => $item->variant?->product?->product_type?->value,
                'variant_sku' => $item->variant?->sku,
                'variant_name' => $item->variant?->variant_name,
                'unit_abbreviation' => $item->variant?->unit?->abbreviation,
                'from_warehouse' => $item->fromWarehouse ? "{$item->fromWarehouse->code} — {$item->fromWarehouse->name}" : null,
                'to_warehouse' => $item->toWarehouse ? "{$item->toWarehouse->code} — {$item->toWarehouse->name}" : null,
                'quantity' => (string) $item->quantity,
                'unit_cost' => $item->unit_cost !== null ? (string) $item->unit_cost : null,
                'serials' => $item->serials->map(static fn ($s): array => [
                    'id' => $s->id,
                    'imei1' => $s->imei1,
                    'status' => $s->status->value,
                ])->all(),
            ])->all(),
        ];

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $payload]);
        }

        return Inertia::render('Inventory/Movements/Show', [
            'movement' => $payload,
            'canReverse' => $request->user()->can('reverse', $movement)
                && $movement->isPosted()
                && $movement->movement_type !== StockMovementType::REVERSAL
                && $movement->reversal === null,
        ]);
    }

    public function reverse(Request $request, StockMovement $movement): RedirectResponse|JsonResponse
    {
        Gate::authorize('reverse', $movement);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $reversal = $this->ledgerService->reverseMovement($movement, $request->user(), (string) $validated['reason']);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $reversal], 201);
        }

        return redirect()
            ->route('inventory.movements.show', $reversal)
            ->with('success', "Reversal {$reversal->movement_number} berhasil diposting.");
    }
}
