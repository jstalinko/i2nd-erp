<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\ProductVariant;
use App\Models\StockBalance;
use App\Models\Warehouse;
use App\Services\Inventory\StockLedgerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StockBalanceController extends Controller
{
    public function __construct(
        private readonly StockLedgerService $ledgerService,
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        Gate::authorize('permission', 'inventory.view');

        $user = $request->user();
        $branchId = $request->query('branch_id');
        $warehouseId = $request->query('warehouse_id');
        $search = trim((string) $request->query('search', ''));
        $lowStockOnly = $request->boolean('low_stock');

        $balances = StockBalance::query()
            ->accessibleBy($user)
            ->with([
                'warehouse:id,branch_id,code,name,type,is_active',
                'warehouse.branch:id,code,name',
                'variant:id,product_id,sku,variant_name,condition,unit_id',
                'variant.product:id,sku,name,product_type',
                'variant.unit:id,abbreviation,precision',
            ])
            ->when($branchId !== null && $branchId !== '', static fn ($q) => $q->whereHas('warehouse', static fn ($wq) => $wq->where('branch_id', (int) $branchId)))
            ->when($warehouseId !== null && $warehouseId !== '', static fn ($q) => $q->where('warehouse_id', (int) $warehouseId))
            ->when($search !== '', function ($q) use ($search): void {
                $q->whereHas('variant', function ($vq) use ($search): void {
                    $vq->where('sku', 'like', "%{$search}%")
                        ->orWhere('variant_name', 'like', "%{$search}%")
                        ->orWhereHas('product', static fn ($pq) => $pq->where('sku', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"));
                });
            })
            ->when($lowStockOnly, static fn ($q) => $q->whereNotNull('low_stock_threshold')->whereRaw('(quantity - reserved_quantity) <= low_stock_threshold'))
            ->orderBy('warehouse_id')
            ->orderBy('product_variant_id')
            ->paginate(20)
            ->withQueryString();

        $transformed = $balances->through(static fn (StockBalance $b): array => [
            'id' => $b->id,
            'warehouse_id' => $b->warehouse_id,
            'warehouse_code' => $b->warehouse?->code,
            'warehouse_name' => $b->warehouse?->name,
            'branch_id' => $b->warehouse?->branch_id,
            'branch_code' => $b->warehouse?->branch?->code,
            'branch_name' => $b->warehouse?->branch?->name,
            'product_variant_id' => $b->product_variant_id,
            'product_name' => $b->variant?->product?->name,
            'product_type' => $b->variant?->product?->product_type?->value,
            'variant_sku' => $b->variant?->sku,
            'variant_name' => $b->variant?->variant_name,
            'unit_abbreviation' => $b->variant?->unit?->abbreviation,
            'quantity' => (string) $b->quantity,
            'reserved_quantity' => (string) $b->reserved_quantity,
            'available_quantity' => $b->availableQuantity(),
            'avg_unit_cost' => (string) $b->avg_unit_cost,
            'low_stock_threshold' => $b->low_stock_threshold !== null ? (string) $b->low_stock_threshold : null,
            'is_low_stock' => $b->isLowStock(),
        ]);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json($transformed);
        }

        return Inertia::render('Inventory/Balances/Index', [
            'balances' => $transformed,
            'branches' => Branch::query()->accessibleBy($user)->orderBy('code')->get(['id', 'code', 'name']),
            'warehouses' => Warehouse::query()->accessibleBy($user)->with('branch:id,code')->orderBy('code')->get(['id', 'branch_id', 'code', 'name', 'type']),
            'filters' => [
                'branch_id' => $branchId ? (string) $branchId : '',
                'warehouse_id' => $warehouseId ? (string) $warehouseId : '',
                'search' => $search,
                'low_stock' => $lowStockOnly,
            ],
            'canAdjust' => $user->hasPermission('inventory.adjust'),
        ]);
    }

    public function updateThreshold(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'product_variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'low_stock_threshold' => ['nullable', 'regex:/^\d+(\.\d{1,4})?$/'],
        ]);

        $warehouse = Warehouse::query()->with('branch')->findOrFail((int) $validated['warehouse_id']);
        Gate::authorize('view', $warehouse);
        Gate::authorize('permission', ['inventory.adjust', $warehouse->branch_id]);

        $variant = ProductVariant::query()->with('product')->findOrFail((int) $validated['product_variant_id']);
        abort_if((int) $variant->product->company_id !== (int) $request->user()->company_id, 403);

        $balance = $this->ledgerService->updateLowStockThreshold(
            $warehouse,
            $variant,
            isset($validated['low_stock_threshold']) ? (string) $validated['low_stock_threshold'] : null
        );

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $balance]);
        }

        return back()->with('success', 'Low-stock threshold berhasil diperbarui.');
    }

    public function reconcile(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'product_variant_id' => ['required', 'integer', 'exists:product_variants,id'],
        ]);

        $warehouse = Warehouse::query()->with('branch')->findOrFail((int) $validated['warehouse_id']);
        Gate::authorize('view', $warehouse);
        Gate::authorize('permission', ['inventory.view', $warehouse->branch_id]);

        $variant = ProductVariant::query()->with('product')->findOrFail((int) $validated['product_variant_id']);
        abort_if((int) $variant->product->company_id !== (int) $request->user()->company_id, 403);

        return response()->json([
            'data' => $this->ledgerService->reconcileWarehouseVariant($warehouse, $variant),
        ]);
    }
}
