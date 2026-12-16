<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Services\Sales\SaleReturnService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SaleReturnController extends Controller
{
    public function __construct(
        private readonly SaleReturnService $returnService,
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        Gate::authorize('viewAny', SaleReturn::class);

        $returns = SaleReturn::query()
            ->accessibleBy($request->user())
            ->with(['branch:id,code', 'sale:id,invoice_number', 'creator:id,name', 'approver:id,name'])
            ->orderByDesc('id')
            ->paginate(20);

        $transformed = $returns->through(static fn (SaleReturn $ret): array => [
            'id' => $ret->id,
            'return_number' => $ret->return_number,
            'branch_code' => $ret->branch?->code,
            'invoice_number' => $ret->sale?->invoice_number,
            'sale_id' => $ret->sale_id,
            'reason' => $ret->reason,
            'status' => $ret->status,
            'refund_total' => (string) $ret->refund_total,
            'created_by' => $ret->creator?->name,
            'approved_by' => $ret->approver?->name,
            'posted_at' => $ret->posted_at?->toIso8601String(),
            'created_at' => $ret->created_at?->toIso8601String(),
        ]);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json($transformed);
        }

        return Inertia::render('Sales/Returns/Index', [
            'returns' => $transformed,
        ]);
    }

    public function store(Request $request, Sale $sale): RedirectResponse|JsonResponse
    {
        Gate::authorize('view', $sale);
        Gate::authorize('create', SaleReturn::class);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.sale_item_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'regex:/^\d+(\.\d{1,4})?$/'],
            'items.*.condition' => ['nullable', 'string', 'max:40'],
            'items.*.restock_warehouse_id' => ['nullable', 'integer'],
            'items.*.serial_ids' => ['sometimes', 'array'],
            'items.*.serial_ids.*' => ['integer'],
        ]);

        $saleReturn = $this->returnService->create(
            sale: $sale,
            actor: $request->user(),
            reason: (string) $validated['reason'],
            items: $validated['items'],
        );

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $saleReturn], 201);
        }

        return redirect()
            ->route('sales.returns.show', $saleReturn)
            ->with('success', "Pengajuan retur {$saleReturn->return_number} berhasil dibuat (menunggu persetujuan).");
    }

    public function show(Request $request, SaleReturn $saleReturn): Response|JsonResponse
    {
        Gate::authorize('view', $saleReturn);

        $saleReturn->load([
            'branch:id,code,name',
            'sale:id,invoice_number,grand_total,status',
            'creator:id,name',
            'approver:id,name',
            'movement:id,movement_number',
            'journal.lines.account:id,code,name',
            'items.saleItem.variant.product:id,name,product_type',
            'items.restockWarehouse:id,code,name,type',
            'items.serials:id,imei1,status',
        ]);

        $payload = [
            'id' => $saleReturn->id,
            'return_number' => $saleReturn->return_number,
            'reason' => $saleReturn->reason,
            'status' => $saleReturn->status,
            'refund_total' => (string) $saleReturn->refund_total,
            'rejected_reason' => $saleReturn->rejected_reason,
            'created_by' => $saleReturn->creator?->name,
            'approved_by' => $saleReturn->approver?->name,
            'approved_at' => $saleReturn->approved_at?->toIso8601String(),
            'posted_at' => $saleReturn->posted_at?->toIso8601String(),
            'branch' => ['code' => $saleReturn->branch->code, 'name' => $saleReturn->branch->name],
            'sale' => [
                'id' => $saleReturn->sale->id,
                'invoice_number' => $saleReturn->sale->invoice_number,
                'grand_total' => (string) $saleReturn->sale->grand_total,
                'status' => $saleReturn->sale->status,
            ],
            'movement' => $saleReturn->movement ? [
                'id' => $saleReturn->movement->id,
                'movement_number' => $saleReturn->movement->movement_number,
            ] : null,
            'journal' => $saleReturn->journal ? [
                'id' => $saleReturn->journal->id,
                'transaction_number' => $saleReturn->journal->transaction_number,
                'lines' => $saleReturn->journal->lines->map(static fn ($l): array => [
                    'id' => $l->id,
                    'account_code' => $l->account?->code,
                    'account_name' => $l->account?->name,
                    'debit' => (string) $l->debit,
                    'credit' => (string) $l->credit,
                    'description' => $l->description,
                ])->all(),
            ] : null,
            'items' => $saleReturn->items->map(static fn ($item): array => [
                'id' => $item->id,
                'product_name' => $item->saleItem?->variant?->product?->name,
                'variant_sku' => $item->saleItem?->variant?->sku,
                'quantity' => (string) $item->quantity,
                'condition' => $item->condition,
                'restock_warehouse' => $item->restockWarehouse ? "{$item->restockWarehouse->code} — {$item->restockWarehouse->name}" : null,
                'unit_cost' => (string) $item->unit_cost,
                'refund_amount' => (string) $item->refund_amount,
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

        return Inertia::render('Sales/Returns/Show', [
            'saleReturn' => $payload,
            'canApprove' => $request->user()->can('approve', $saleReturn),
            'canPost' => $request->user()->can('post', $saleReturn),
        ]);
    }

    public function approve(Request $request, SaleReturn $saleReturn): RedirectResponse|JsonResponse
    {
        Gate::authorize('approve', $saleReturn);

        $approved = $this->returnService->approve($saleReturn, $request->user());

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $approved]);
        }

        return back()->with('success', "Retur {$approved->return_number} berhasil disetujui. Silakan posting retur untuk memperbarui stok & jurnal.");
    }

    public function reject(Request $request, SaleReturn $saleReturn): RedirectResponse|JsonResponse
    {
        Gate::authorize('approve', $saleReturn);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $rejected = $this->returnService->reject($saleReturn, $request->user(), (string) $validated['reason']);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $rejected]);
        }

        return back()->with('success', "Retur {$rejected->return_number} telah ditolak.");
    }

    public function post(Request $request, SaleReturn $saleReturn): RedirectResponse|JsonResponse
    {
        Gate::authorize('post', $saleReturn);

        $posted = $this->returnService->post($saleReturn, $request->user());

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $posted]);
        }

        return back()->with('success', "Retur {$posted->return_number} berhasil diposting. Barang masuk gudang inspeksi (status RETURNED) & jurnal pembalikan tercatat.");
    }
}
