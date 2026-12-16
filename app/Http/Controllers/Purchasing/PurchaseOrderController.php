<?php

namespace App\Http\Controllers\Purchasing;

use App\Enums\PurchaseOrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\GoodsReceipt;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Services\Purchasing\PurchaseOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PurchaseOrderController extends Controller
{
    public function __construct(
        private readonly PurchaseOrderService $poService,
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        Gate::authorize('viewAny', PurchaseOrder::class);

        $user = $request->user();
        $status = strtoupper(trim((string) $request->query('status', '')));
        $search = trim((string) $request->query('search', ''));

        $orders = PurchaseOrder::query()
            ->accessibleBy($user)
            ->with(['branch:id,code,name', 'warehouse:id,code,name', 'supplier:id,code,name', 'creator:id,name'])
            ->withCount(['items', 'goodsReceipts'])
            ->when($status !== '' && in_array($status, PurchaseOrderStatus::values(), true), static fn ($q) => $q->where('status', $status))
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($nested) use ($search): void {
                    $nested->where('po_number', 'like', "%{$search}%")
                        ->orWhereHas('supplier', static fn ($sq) => $sq->where('name', 'like', "%{$search}%"));
                });
            })
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $transformed = $orders->through(static fn (PurchaseOrder $po): array => [
            'id' => $po->id,
            'po_number' => $po->po_number,
            'order_date' => $po->order_date?->toDateString(),
            'expected_date' => $po->expected_date?->toDateString(),
            'status' => $po->status->value,
            'status_label' => $po->status->label(),
            'branch_code' => $po->branch?->code,
            'warehouse_code' => $po->warehouse?->code,
            'supplier_name' => $po->supplier?->name,
            'grand_total' => (string) $po->grand_total,
            'items_count' => $po->items_count,
            'goods_receipts_count' => $po->goods_receipts_count,
        ]);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json($transformed);
        }

        return Inertia::render('Purchasing/Orders/Index', [
            'orders' => $transformed,
            'statuses' => PurchaseOrderStatus::options(),
            'filters' => ['status' => $status, 'search' => $search],
            'canCreate' => $user->can('create', PurchaseOrder::class),
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', PurchaseOrder::class);

        $user = $request->user();

        return Inertia::render('Purchasing/Orders/Create', [
            'suppliers' => Supplier::query()->forCompany($user->company_id)->active()->orderBy('name')->get(['id', 'code', 'name', 'payment_terms_days']),
            'warehouses' => Warehouse::query()->accessibleBy($user)->active()->with('branch:id,code,name')->orderBy('code')->get(['id', 'branch_id', 'code', 'name']),
            'variants' => ProductVariant::query()
                ->active()
                ->whereHas('product', static fn ($q) => $q->where('company_id', $user->company_id)->where('is_active', true))
                ->with(['product:id,sku,name,product_type', 'unit:id,abbreviation,precision'])
                ->orderBy('sku')
                ->get(['id', 'product_id', 'sku', 'variant_name', 'unit_id', 'default_selling_price']),
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('create', PurchaseOrder::class);

        $validated = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'order_date' => ['required', 'date'],
            'expected_date' => ['nullable', 'date', 'after_or_equal:order_date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'items.*.quantity' => ['required', 'regex:/^\d+(\.\d{1,4})?$/'],
            'items.*.unit_price' => ['required', 'regex:/^\d+(\.\d{1,2})?$/'],
            'items.*.discount_amount' => ['nullable', 'regex:/^\d+(\.\d{1,2})?$/'],
            'items.*.tax_amount' => ['nullable', 'regex:/^\d+(\.\d{1,2})?$/'],
        ]);

        $branch = Branch::query()->findOrFail((int) $validated['branch_id']);
        Gate::authorize('view', $branch);
        Gate::authorize('permission', ['purchases.create', $branch]);

        $warehouse = Warehouse::query()->with('branch')->findOrFail((int) $validated['warehouse_id']);
        Gate::authorize('view', $warehouse);

        $supplier = Supplier::query()->findOrFail((int) $validated['supplier_id']);

        $po = $this->poService->create(
            company: $request->user()->company,
            branch: $branch,
            warehouse: $warehouse,
            supplier: $supplier,
            actor: $request->user(),
            data: $validated,
        );

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $po], 201);
        }

        return redirect()
            ->route('purchasing.orders.show', $po)
            ->with('success', "Purchase Order {$po->po_number} berhasil dibuat.");
    }

    public function show(Request $request, PurchaseOrder $order): Response|JsonResponse
    {
        Gate::authorize('view', $order);

        $order->load([
            'branch:id,code,name',
            'warehouse:id,code,name',
            'supplier:id,code,name,payment_terms_days',
            'creator:id,name',
            'approver:id,name',
            'items.variant.product',
            'items.variant.unit',
            'goodsReceipts' => static fn ($q) => $q->with('receiver:id,name')->orderByDesc('id'),
        ]);

        $payload = [
            'id' => $order->id,
            'po_number' => $order->po_number,
            'order_date' => $order->order_date?->toDateString(),
            'expected_date' => $order->expected_date?->toDateString(),
            'status' => $order->status->value,
            'status_label' => $order->status->label(),
            'can_receive_goods' => $order->status->canReceiveGoods(),
            'subtotal' => (string) $order->subtotal,
            'discount_total' => (string) $order->discount_total,
            'tax_total' => (string) $order->tax_total,
            'grand_total' => (string) $order->grand_total,
            'notes' => $order->notes,
            'rejected_reason' => $order->rejected_reason,
            'created_by' => $order->creator?->name,
            'approved_by' => $order->approver?->name,
            'approved_at' => $order->approved_at?->toIso8601String(),
            'branch' => ['id' => $order->branch->id, 'code' => $order->branch->code, 'name' => $order->branch->name],
            'warehouse' => ['id' => $order->warehouse->id, 'code' => $order->warehouse->code, 'name' => $order->warehouse->name],
            'supplier' => ['id' => $order->supplier->id, 'code' => $order->supplier->code, 'name' => $order->supplier->name, 'payment_terms_days' => $order->supplier->payment_terms_days],
            'items' => $order->items->map(static fn ($item): array => [
                'id' => $item->id,
                'product_variant_id' => $item->product_variant_id,
                'product_name' => $item->variant?->product?->name,
                'product_type' => $item->variant?->product?->product_type?->value,
                'variant_sku' => $item->variant?->sku,
                'variant_name' => $item->variant?->variant_name,
                'unit_abbreviation' => $item->variant?->unit?->abbreviation,
                'quantity' => (string) $item->quantity,
                'received_quantity' => (string) $item->received_quantity,
                'outstanding_quantity' => $item->outstandingQuantity(),
                'unit_price' => (string) $item->unit_price,
                'discount_amount' => (string) $item->discount_amount,
                'tax_amount' => (string) $item->tax_amount,
                'line_total' => (string) $item->line_total,
            ])->all(),
            'goods_receipts' => $order->goodsReceipts->map(static fn ($gr): array => [
                'id' => $gr->id,
                'receipt_number' => $gr->receipt_number,
                'received_at' => $gr->received_at?->toIso8601String(),
                'status' => $gr->status,
                'total_cost' => (string) $gr->total_cost,
                'received_by' => $gr->receiver?->name,
            ])->all(),
        ];

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $payload]);
        }

        return Inertia::render('Purchasing/Orders/Show', [
            'order' => $payload,
            'canSubmit' => $request->user()->can('submit', $order),
            'canApprove' => $request->user()->can('approve', $order),
            'canCancel' => $request->user()->can('cancel', $order),
            'canReceive' => $request->user()->can('create', GoodsReceipt::class),
        ]);
    }

    public function submit(Request $request, PurchaseOrder $order): RedirectResponse|JsonResponse
    {
        Gate::authorize('submit', $order);
        $updated = $this->poService->submit($order);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $updated]);
        }

        return back()->with('success', "PO {$updated->po_number} diajukan untuk approval.");
    }

    public function approve(Request $request, PurchaseOrder $order): RedirectResponse|JsonResponse
    {
        Gate::authorize('approve', $order);
        $updated = $this->poService->approve($order, $request->user());

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $updated]);
        }

        return back()->with('success', "PO {$updated->po_number} disetujui dan siap untuk penerimaan barang.");
    }

    public function reject(Request $request, PurchaseOrder $order): RedirectResponse|JsonResponse
    {
        Gate::authorize('approve', $order);
        $validated = $request->validate(['rejected_reason' => ['required', 'string', 'max:500']]);
        $updated = $this->poService->reject($order, $request->user(), (string) $validated['rejected_reason']);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $updated]);
        }

        return back()->with('success', "PO {$updated->po_number} ditolak.");
    }

    public function cancel(Request $request, PurchaseOrder $order): RedirectResponse|JsonResponse
    {
        Gate::authorize('cancel', $order);
        $updated = $this->poService->cancel($order);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $updated]);
        }

        return back()->with('success', "PO {$updated->po_number} dibatalkan.");
    }
}
