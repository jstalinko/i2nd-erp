<?php

namespace App\Http\Controllers\Purchasing;

use App\Http\Controllers\Controller;
use App\Models\GoodsReceipt;
use App\Models\PurchaseOrder;
use App\Models\PurchaseReturn;
use App\Services\Purchasing\GoodsReceiptService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class GoodsReceiptController extends Controller
{
    public function __construct(
        private readonly GoodsReceiptService $receiptService,
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        Gate::authorize('viewAny', GoodsReceipt::class);

        $receipts = GoodsReceipt::query()
            ->accessibleBy($request->user())
            ->with([
                'branch:id,code,name',
                'warehouse:id,code,name',
                'purchaseOrder:id,po_number,supplier_id',
                'purchaseOrder.supplier:id,name',
                'receiver:id,name',
                'supplierInvoice:id,goods_receipt_id,invoice_number,status',
            ])
            ->orderByDesc('id')
            ->paginate(20);

        $transformed = $receipts->through(static fn (GoodsReceipt $gr): array => [
            'id' => $gr->id,
            'receipt_number' => $gr->receipt_number,
            'po_id' => $gr->purchase_order_id,
            'po_number' => $gr->purchaseOrder?->po_number,
            'supplier_name' => $gr->purchaseOrder?->supplier?->name,
            'branch_code' => $gr->branch?->code,
            'warehouse_code' => $gr->warehouse?->code,
            'received_at' => $gr->received_at?->toIso8601String(),
            'status' => $gr->status,
            'total_cost' => (string) $gr->total_cost,
            'received_by' => $gr->receiver?->name,
            'invoice_number' => $gr->supplierInvoice?->invoice_number,
        ]);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json($transformed);
        }

        return Inertia::render('Purchasing/Receipts/Index', [
            'receipts' => $transformed,
        ]);
    }

    public function store(Request $request, PurchaseOrder $order): RedirectResponse|JsonResponse
    {
        Gate::authorize('view', $order);
        Gate::authorize('create', GoodsReceipt::class);

        $validated = $request->validate([
            'received_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'allow_over_receipt' => ['sometimes', 'boolean'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.purchase_order_item_id' => ['required', 'integer'],
            'items.*.qty_received' => ['required', 'regex:/^\d+(\.\d{1,4})?$/'],
            'items.*.unit_cost' => ['nullable', 'regex:/^\d+(\.\d{1,2})?$/'],
            'items.*.new_serials' => ['sometimes', 'array'],
        ]);

        $receipt = $this->receiptService->createAndPost(
            po: $order,
            actor: $request->user(),
            items: $validated['items'],
            receivedAt: isset($validated['received_at']) ? Carbon::parse((string) $validated['received_at']) : null,
            notes: $validated['notes'] ?? null,
            allowOverReceipt: (bool) ($validated['allow_over_receipt'] ?? false),
        );

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $receipt], 201);
        }

        return redirect()
            ->route('purchasing.receipts.show', $receipt)
            ->with('success', "Goods Receipt {$receipt->receipt_number} berhasil diposting ke stok dan hutang supplier.");
    }

    public function show(Request $request, GoodsReceipt $receipt): Response|JsonResponse
    {
        Gate::authorize('view', $receipt);

        $receipt->load([
            'branch:id,code,name',
            'warehouse:id,code,name',
            'purchaseOrder.supplier',
            'receiver:id,name',
            'movement:id,movement_number',
            'supplierInvoice',
            'items.variant.product',
            'items.variant.unit',
            'items.serials:id,imei1,imei2,serial_number,status,warehouse_id',
            'returns:id,goods_receipt_id,return_number,total,status,posted_at',
        ]);

        $payload = [
            'id' => $receipt->id,
            'receipt_number' => $receipt->receipt_number,
            'status' => $receipt->status,
            'received_at' => $receipt->received_at?->toIso8601String(),
            'posted_at' => $receipt->posted_at?->toIso8601String(),
            'total_cost' => (string) $receipt->total_cost,
            'notes' => $receipt->notes,
            'received_by' => $receipt->receiver?->name,
            'branch' => ['code' => $receipt->branch->code, 'name' => $receipt->branch->name],
            'warehouse' => ['code' => $receipt->warehouse->code, 'name' => $receipt->warehouse->name],
            'purchase_order' => [
                'id' => $receipt->purchaseOrder->id,
                'po_number' => $receipt->purchaseOrder->po_number,
                'supplier_name' => $receipt->purchaseOrder->supplier?->name,
            ],
            'movement' => $receipt->movement ? [
                'id' => $receipt->movement->id,
                'movement_number' => $receipt->movement->movement_number,
            ] : null,
            'supplier_invoice' => $receipt->supplierInvoice ? [
                'id' => $receipt->supplierInvoice->id,
                'invoice_number' => $receipt->supplierInvoice->invoice_number,
                'due_date' => $receipt->supplierInvoice->due_date?->toDateString(),
                'total' => (string) $receipt->supplierInvoice->total,
                'credit_note_total' => (string) $receipt->supplierInvoice->credit_note_total,
                'paid_total' => (string) $receipt->supplierInvoice->paid_total,
                'outstanding' => $receipt->supplierInvoice->outstandingBalance(),
                'status' => $receipt->supplierInvoice->status->value,
            ] : null,
            'items' => $receipt->items->map(static fn ($item): array => [
                'id' => $item->id,
                'product_name' => $item->variant?->product?->name,
                'product_type' => $item->variant?->product?->product_type?->value,
                'variant_sku' => $item->variant?->sku,
                'variant_name' => $item->variant?->variant_name,
                'unit_abbreviation' => $item->variant?->unit?->abbreviation,
                'qty_expected' => (string) $item->qty_expected,
                'qty_received' => (string) $item->qty_received,
                'returned_qty' => (string) $item->returned_qty,
                'returnable_qty' => $item->returnableQuantity(),
                'unit_cost' => (string) $item->unit_cost,
                'serials' => $item->serials->map(static fn ($s): array => [
                    'id' => $s->id,
                    'imei1' => $s->imei1,
                    'status' => $s->status->value,
                ])->all(),
            ])->all(),
            'returns' => $receipt->returns->map(static fn ($ret): array => [
                'id' => $ret->id,
                'return_number' => $ret->return_number,
                'total' => (string) $ret->total,
                'status' => $ret->status,
            ])->all(),
        ];

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $payload]);
        }

        return Inertia::render('Purchasing/Receipts/Show', [
            'receipt' => $payload,
            'canReturn' => $request->user()->can('create', PurchaseReturn::class),
        ]);
    }
}
