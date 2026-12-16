<?php

namespace App\Http\Controllers\Inventory;

use App\Enums\SerialStatus;
use App\Http\Controllers\Controller;
use App\Models\ProductSerial;
use App\Models\Warehouse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ProductSerialController extends Controller
{
    public function index(Request $request): Response|JsonResponse
    {
        Gate::authorize('viewAny', ProductSerial::class);

        $user = $request->user();
        $search = trim((string) $request->query('search', ''));
        $warehouseId = $request->query('warehouse_id');
        $status = strtoupper(trim((string) $request->query('status', '')));

        $serials = ProductSerial::query()
            ->accessibleBy($user)
            ->with([
                'variant:id,product_id,sku,variant_name',
                'variant.product:id,sku,name',
                'warehouse:id,branch_id,code,name',
                'warehouse.branch:id,code,name',
            ])
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($nested) use ($search): void {
                    $nested->where('imei1', 'like', "%{$search}%")
                        ->orWhere('imei2', 'like', "%{$search}%")
                        ->orWhere('serial_number', 'like', "%{$search}%")
                        ->orWhereHas('variant', static fn ($vq) => $vq->where('sku', 'like', "%{$search}%")->orWhere('variant_name', 'like', "%{$search}%"));
                });
            })
            ->when($warehouseId !== null && $warehouseId !== '', static fn ($q) => $q->where('warehouse_id', (int) $warehouseId))
            ->when($status !== '' && in_array($status, SerialStatus::values(), true), static fn ($q) => $q->where('status', $status))
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $transformed = $serials->through(static fn (ProductSerial $s): array => [
            'id' => $s->id,
            'imei1' => $s->imei1,
            'imei2' => $s->imei2,
            'serial_number' => $s->serial_number,
            'status' => $s->status->value,
            'status_label' => $s->status->label(),
            'condition' => $s->condition->value,
            'condition_label' => $s->condition->label(),
            'unit_cost' => (string) $s->unit_cost,
            'received_at' => $s->received_at?->toIso8601String(),
            'sold_at' => $s->sold_at?->toIso8601String(),
            'product_name' => $s->variant?->product?->name,
            'variant_sku' => $s->variant?->sku,
            'variant_name' => $s->variant?->variant_name,
            'warehouse_code' => $s->warehouse?->code,
            'warehouse_name' => $s->warehouse?->name,
            'branch_code' => $s->warehouse?->branch?->code,
        ]);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json($transformed);
        }

        return Inertia::render('Inventory/Serials/Index', [
            'serials' => $transformed,
            'warehouses' => Warehouse::query()->accessibleBy($user)->orderBy('code')->get(['id', 'code', 'name']),
            'statuses' => SerialStatus::options(),
            'filters' => [
                'search' => $search,
                'warehouse_id' => $warehouseId ? (string) $warehouseId : '',
                'status' => $status,
            ],
        ]);
    }

    public function show(Request $request, ProductSerial $serial): Response|JsonResponse
    {
        $serial->load([
            'variant.product',
            'variant.unit',
            'warehouse.branch',
            'movementItems' => static fn ($q) => $q->with([
                'movement.branch',
                'movement.poster:id,name',
                'fromWarehouse:id,code,name',
                'toWarehouse:id,code,name',
            ])->orderBy('id'),
        ]);

        Gate::authorize('view', $serial);

        $payload = [
            'id' => $serial->id,
            'imei1' => $serial->imei1,
            'imei2' => $serial->imei2,
            'serial_number' => $serial->serial_number,
            'status' => $serial->status->value,
            'status_label' => $serial->status->label(),
            'condition' => $serial->condition->value,
            'condition_label' => $serial->condition->label(),
            'unit_cost' => (string) $serial->unit_cost,
            'received_at' => $serial->received_at?->toIso8601String(),
            'sold_at' => $serial->sold_at?->toIso8601String(),
            'variant' => [
                'id' => $serial->variant->id,
                'sku' => $serial->variant->sku,
                'variant_name' => $serial->variant->variant_name,
                'product_name' => $serial->variant->product->name,
            ],
            'warehouse' => $serial->warehouse ? [
                'id' => $serial->warehouse->id,
                'code' => $serial->warehouse->code,
                'name' => $serial->warehouse->name,
                'branch_code' => $serial->warehouse->branch?->code,
                'branch_name' => $serial->warehouse->branch?->name,
            ] : null,
            'history' => $serial->movementItems->map(static fn ($item): array => [
                'movement_id' => $item->movement->id,
                'movement_number' => $item->movement->movement_number,
                'movement_type' => $item->movement->movement_type->value,
                'movement_type_label' => $item->movement->movement_type->label(),
                'branch_code' => $item->movement->branch?->code,
                'from_warehouse' => $item->fromWarehouse ? "{$item->fromWarehouse->code} — {$item->fromWarehouse->name}" : null,
                'to_warehouse' => $item->toWarehouse ? "{$item->toWarehouse->code} — {$item->toWarehouse->name}" : null,
                'posted_at' => $item->movement->posted_at?->toIso8601String(),
                'posted_by' => $item->movement->poster?->name,
                'notes' => $item->movement->notes,
            ])->all(),
        ];

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $payload]);
        }

        return Inertia::render('Inventory/Serials/Show', [
            'serial' => $payload,
        ]);
    }

    public function scan(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', ProductSerial::class);

        $code = trim((string) $request->query('code', ''));
        if ($code === '') {
            return response()->json(['message' => 'Parameter code wajib diisi.'], 422);
        }

        $serial = ProductSerial::query()
            ->accessibleBy($request->user())
            ->with(['variant.product', 'warehouse.branch'])
            ->where(function ($q) use ($code): void {
                $q->where('imei1', $code)
                    ->orWhere('imei2', $code)
                    ->orWhere('serial_number', strtoupper($code));
            })
            ->first();

        if (! $serial) {
            return response()->json(['message' => 'IMEI / Serial tidak ditemukan dalam ruang lingkup akses Anda.'], 404);
        }

        return response()->json([
            'data' => [
                'id' => $serial->id,
                'imei1' => $serial->imei1,
                'imei2' => $serial->imei2,
                'serial_number' => $serial->serial_number,
                'status' => $serial->status->value,
                'warehouse_id' => $serial->warehouse_id,
                'warehouse_code' => $serial->warehouse?->code,
                'branch_code' => $serial->warehouse?->branch?->code,
                'product_variant_id' => $serial->product_variant_id,
                'variant_sku' => $serial->variant?->sku,
                'product_name' => $serial->variant?->product?->name,
                'unit_cost' => (string) $serial->unit_cost,
            ],
        ]);
    }
}
