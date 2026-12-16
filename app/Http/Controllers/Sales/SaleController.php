<?php

namespace App\Http\Controllers\Sales;

use App\Enums\WarehouseType;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Warehouse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SaleController extends Controller
{
    public function index(Request $request): Response|JsonResponse
    {
        Gate::authorize('viewAny', Sale::class);

        $user = $request->user();
        $search = trim((string) $request->query('search', ''));
        $branchId = $request->query('branch_id') ? (int) $request->query('branch_id') : null;
        $status = trim((string) $request->query('status', ''));

        $sales = Sale::query()
            ->accessibleBy($user)
            ->with(['branch:id,code,name', 'warehouse:id,code,name', 'customer:id,name', 'cashier:id,name'])
            ->withCount('returns')
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($nested) use ($search): void {
                    $nested->where('invoice_number', 'like', "%{$search}%")
                        ->orWhereHas('customer', static fn ($cq) => $cq->where('name', 'like', "%{$search}%"));
                });
            })
            ->when($branchId !== null, static fn ($q) => $q->where('branch_id', $branchId))
            ->when($status !== '', static fn ($q) => $q->where('status', $status))
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $transformed = $sales->through(static fn (Sale $sale): array => [
            'id' => $sale->id,
            'invoice_number' => $sale->invoice_number,
            'sale_date' => $sale->sale_date?->toIso8601String(),
            'status' => $sale->status,
            'branch_code' => $sale->branch?->code,
            'warehouse_code' => $sale->warehouse?->code,
            'customer_name' => $sale->customer?->name ?? 'Walk-in Customer',
            'cashier_name' => $sale->cashier?->name,
            'grand_total' => (string) $sale->grand_total,
            'paid_total' => (string) $sale->paid_total,
            'change_total' => (string) $sale->change_total,
            'returns_count' => $sale->returns_count,
        ]);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json($transformed);
        }

        $branches = Branch::query()
            ->accessibleBy($user)
            ->orderBy('code')
            ->get(['id', 'code', 'name']);

        return Inertia::render('Sales/Index', [
            'sales' => $transformed,
            'branches' => $branches,
            'filters' => [
                'search' => $search,
                'branch_id' => $branchId,
                'status' => $status,
            ],
            'canUsePos' => $user->can('create', Sale::class),
        ]);
    }

    public function show(Request $request, Sale $sale): Response|JsonResponse
    {
        Gate::authorize('view', $sale);

        $sale->load([
            'company:id,name,currency_code',
            'branch:id,code,name,address,phone',
            'warehouse:id,code,name',
            'customer:id,customer_code,name,phone',
            'cashier:id,name',
            'movement:id,movement_number',
            'journal.lines.account:id,code,name',
            'receivable',
            'paymentAllocations.payment.paymentMethod:id,code,name',
            'paymentAllocations.payment.financialAccount:id,name,account_kind',
            'items.variant.product:id,name,product_type',
            'items.serials:id,imei1,imei2,serial_number,status',
            'returns.creator:id,name',
        ]);

        $branchWarehouses = Warehouse::query()
            ->where('branch_id', $sale->branch_id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'type']);

        $defaultReturnWarehouse = $branchWarehouses->firstWhere('type', WarehouseType::RETURN)
            ?? $branchWarehouses->firstWhere('id', $sale->warehouse_id)
            ?? $branchWarehouses->first();

        $payload = [
            'id' => $sale->id,
            'invoice_number' => $sale->invoice_number,
            'sale_date' => $sale->sale_date?->toIso8601String(),
            'posted_at' => $sale->posted_at?->toIso8601String(),
            'status' => $sale->status,
            'subtotal' => (string) $sale->subtotal,
            'discount_total' => (string) $sale->discount_total,
            'tax_total' => (string) $sale->tax_total,
            'grand_total' => (string) $sale->grand_total,
            'paid_total' => (string) $sale->paid_total,
            'change_total' => (string) $sale->change_total,
            'notes' => $sale->notes,
            'branch' => ['id' => $sale->branch->id, 'code' => $sale->branch->code, 'name' => $sale->branch->name],
            'warehouse' => ['id' => $sale->warehouse->id, 'code' => $sale->warehouse->code, 'name' => $sale->warehouse->name],
            'customer' => $sale->customer ? [
                'id' => $sale->customer->id,
                'customer_code' => $sale->customer->customer_code,
                'name' => $sale->customer->name,
                'phone' => $sale->customer->phone,
            ] : null,
            'cashier' => $sale->cashier ? ['id' => $sale->cashier->id, 'name' => $sale->cashier->name] : null,
            'movement' => $sale->movement ? ['id' => $sale->movement->id, 'movement_number' => $sale->movement->movement_number] : null,
            'journal' => $sale->journal ? [
                'id' => $sale->journal->id,
                'transaction_number' => $sale->journal->transaction_number,
                'status' => $sale->journal->status,
                'lines' => $sale->journal->lines->map(static fn ($l): array => [
                    'id' => $l->id,
                    'account_code' => $l->account?->code,
                    'account_name' => $l->account?->name,
                    'debit' => (string) $l->debit,
                    'credit' => (string) $l->credit,
                    'description' => $l->description,
                ])->all(),
            ] : null,
            'receivable' => $sale->receivable ? [
                'id' => $sale->receivable->id,
                'total' => (string) $sale->receivable->total,
                'paid_total' => (string) $sale->receivable->paid_total,
                'outstanding' => $sale->receivable->outstandingBalance(),
                'due_date' => $sale->receivable->due_date?->toDateString(),
                'status' => $sale->receivable->status,
            ] : null,
            'payments' => $sale->paymentAllocations->map(static fn ($alloc): array => [
                'id' => $alloc->id,
                'payment_number' => $alloc->payment?->payment_number,
                'method_code' => $alloc->payment?->paymentMethod?->code,
                'method_name' => $alloc->payment?->paymentMethod?->name,
                'account_name' => $alloc->payment?->financialAccount?->name,
                'amount' => (string) $alloc->amount,
                'paid_at' => $alloc->payment?->paid_at?->toIso8601String(),
            ])->all(),
            'items' => $sale->items->map(static fn ($item): array => [
                'id' => $item->id,
                'product_variant_id' => $item->product_variant_id,
                'product_name' => $item->variant?->product?->name,
                'variant_sku' => $item->variant?->sku,
                'variant_name' => $item->variant?->variant_name,
                'tracking_type' => $item->variant?->product?->product_type?->value,
                'quantity' => (string) $item->quantity,
                'returned_quantity' => (string) $item->returned_quantity,
                'returnable_quantity' => $item->returnableQuantity(),
                'unit_price' => (string) $item->unit_price,
                'discount_amount' => (string) $item->discount_amount,
                'tax_amount' => (string) $item->tax_amount,
                'unit_cost' => (string) $item->unit_cost,
                'line_total' => (string) $item->line_total,
                'serials' => $item->serials->map(static fn ($s): array => [
                    'id' => $s->id,
                    'imei1' => $s->imei1,
                    'imei2' => $s->imei2,
                    'serial_number' => $s->serial_number,
                    'status' => $s->status->value,
                    'active_serial_key' => $s->pivot?->active_serial_key,
                ])->all(),
            ])->all(),
            'returns' => $sale->returns->map(static fn (SaleReturn $r): array => [
                'id' => $r->id,
                'return_number' => $r->return_number,
                'status' => $r->status,
                'refund_total' => (string) $r->refund_total,
                'reason' => $r->reason,
                'created_by' => $r->creator?->name,
                'created_at' => $r->created_at?->toIso8601String(),
            ])->all(),
        ];

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $payload]);
        }

        return Inertia::render('Sales/Show', [
            'sale' => $payload,
            'returnWarehouses' => $branchWarehouses->map(static fn (Warehouse $w): array => [
                'id' => $w->id,
                'code' => $w->code,
                'name' => $w->name,
                'type' => $w->type->value,
            ])->all(),
            'defaultReturnWarehouseId' => $defaultReturnWarehouse?->id,
            'canCreateReturn' => $request->user()->can('create', SaleReturn::class),
        ]);
    }

    public function receipt(Request $request, Sale $sale): Response
    {
        Gate::authorize('view', $sale);

        $sale->load([
            'company:id,name,legal_name,currency_code',
            'branch:id,code,name,address,phone',
            'warehouse:id,code,name',
            'customer:id,name,phone',
            'cashier:id,name',
            'paymentAllocations.payment.paymentMethod:id,code,name',
            'items.variant.product:id,name',
            'items.serials:id,imei1',
            'receivable',
        ]);

        return Inertia::render('Sales/Receipt', [
            'receipt' => [
                'id' => $sale->id,
                'invoice_number' => $sale->invoice_number,
                'sale_date' => $sale->sale_date?->toIso8601String(),
                'company' => [
                    'name' => $sale->company->name,
                    'legal_name' => $sale->company->legal_name,
                    'currency_code' => $sale->company->currency_code,
                ],
                'branch' => [
                    'code' => $sale->branch->code,
                    'name' => $sale->branch->name,
                    'address' => $sale->branch->address,
                    'phone' => $sale->branch->phone,
                ],
                'warehouse' => $sale->warehouse->name,
                'cashier' => $sale->cashier?->name,
                'customer' => $sale->customer?->name ?? 'Walk-in Customer',
                'subtotal' => (string) $sale->subtotal,
                'discount_total' => (string) $sale->discount_total,
                'tax_total' => (string) $sale->tax_total,
                'grand_total' => (string) $sale->grand_total,
                'paid_total' => (string) $sale->paid_total,
                'change_total' => (string) $sale->change_total,
                'notes' => $sale->notes,
                'receivable_outstanding' => $sale->receivable?->outstandingBalance(),
                'items' => $sale->items->map(static fn ($item): array => [
                    'product_name' => $item->variant?->product?->name,
                    'variant_name' => $item->variant?->variant_name,
                    'sku' => $item->variant?->sku,
                    'quantity' => (string) $item->quantity,
                    'unit_price' => (string) $item->unit_price,
                    'discount_amount' => (string) $item->discount_amount,
                    'line_total' => (string) $item->line_total,
                    'imeis' => $item->serials->pluck('imei1')->all(),
                ])->all(),
                'payments' => $sale->paymentAllocations->map(static fn ($a): array => [
                    'method' => $a->payment?->paymentMethod?->name,
                    'amount' => (string) $a->amount,
                ])->all(),
            ],
        ]);
    }
}
