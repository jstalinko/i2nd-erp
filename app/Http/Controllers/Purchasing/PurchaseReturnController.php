<?php

namespace App\Http\Controllers\Purchasing;

use App\Http\Controllers\Controller;
use App\Models\GoodsReceipt;
use App\Models\PurchaseReturn;
use App\Services\Purchasing\PurchaseReturnService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PurchaseReturnController extends Controller
{
    public function __construct(
        private readonly PurchaseReturnService $returnService,
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        Gate::authorize('viewAny', PurchaseReturn::class);

        $returns = PurchaseReturn::query()
            ->accessibleBy($request->user())
            ->with(['branch:id,code', 'supplier:id,name', 'goodsReceipt:id,receipt_number', 'creator:id,name'])
            ->orderByDesc('id')
            ->paginate(20);

        $transformed = $returns->through(static fn (PurchaseReturn $ret): array => [
            'id' => $ret->id,
            'return_number' => $ret->return_number,
            'branch_code' => $ret->branch?->code,
            'supplier_name' => $ret->supplier?->name,
            'receipt_number' => $ret->goodsReceipt?->receipt_number,
            'reason' => $ret->reason,
            'status' => $ret->status,
            'total' => (string) $ret->total,
            'posted_at' => $ret->posted_at?->toIso8601String(),
        ]);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json($transformed);
        }

        return Inertia::render('Purchasing/Returns/Index', [
            'returns' => $transformed,
        ]);
    }

    public function store(Request $request, GoodsReceipt $receipt): RedirectResponse|JsonResponse
    {
        Gate::authorize('view', $receipt);
        Gate::authorize('create', PurchaseReturn::class);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.goods_receipt_item_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'regex:/^\d+(\.\d{1,4})?$/'],
            'items.*.serial_ids' => ['sometimes', 'array'],
        ]);

        $purchaseReturn = $this->returnService->createAndPost(
            receipt: $receipt,
            actor: $request->user(),
            reason: (string) $validated['reason'],
            items: $validated['items'],
        );

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $purchaseReturn], 201);
        }

        return redirect()
            ->route('purchasing.returns.show', $purchaseReturn)
            ->with('success', "Retur pembelian {$purchaseReturn->return_number} berhasil diposting.");
    }

    public function show(Request $request, PurchaseReturn $purchaseReturn): Response|JsonResponse
    {
        Gate::authorize('view', $purchaseReturn);

        $purchaseReturn->load([
            'branch:id,code,name',
            'warehouse:id,code,name',
            'supplier:id,code,name',
            'goodsReceipt:id,receipt_number',
            'movement:id,movement_number',
            'poster:id,name',
            'items.variant.product',
            'items.serials:id,imei1,status',
        ]);

        $payload = [
            'id' => $purchaseReturn->id,
            'return_number' => $purchaseReturn->return_number,
            'reason' => $purchaseReturn->reason,
            'status' => $purchaseReturn->status,
            'total' => (string) $purchaseReturn->total,
            'posted_at' => $purchaseReturn->posted_at?->toIso8601String(),
            'posted_by' => $purchaseReturn->poster?->name,
            'branch' => ['code' => $purchaseReturn->branch->code, 'name' => $purchaseReturn->branch->name],
            'warehouse' => ['code' => $purchaseReturn->warehouse->code, 'name' => $purchaseReturn->warehouse->name],
            'supplier' => ['code' => $purchaseReturn->supplier->code, 'name' => $purchaseReturn->supplier->name],
            'goods_receipt' => ['id' => $purchaseReturn->goodsReceipt->id, 'receipt_number' => $purchaseReturn->goodsReceipt->receipt_number],
            'movement' => $purchaseReturn->movement ? ['id' => $purchaseReturn->movement->id, 'movement_number' => $purchaseReturn->movement->movement_number] : null,
            'items' => $purchaseReturn->items->map(static fn ($item): array => [
                'id' => $item->id,
                'product_name' => $item->variant?->product?->name,
                'variant_sku' => $item->variant?->sku,
                'quantity' => (string) $item->quantity,
                'unit_cost' => (string) $item->unit_cost,
                'line_total' => (string) $item->line_total,
                'serials' => $item->serials->map(static fn ($s): array => ['id' => $s->id, 'imei1' => $s->imei1])->all(),
            ])->all(),
        ];

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $payload]);
        }

        return Inertia::render('Purchasing/Returns/Show', [
            'purchaseReturn' => $payload,
        ]);
    }
}
