<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\ProductSerial;
use App\Models\ProductVariant;
use App\Models\StockReservation;
use App\Models\Warehouse;
use App\Services\Inventory\StockReservationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StockReservationController extends Controller
{
    public function __construct(
        private readonly StockReservationService $reservationService,
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        Gate::authorize('viewAny', StockReservation::class);

        $user = $request->user();

        $reservations = StockReservation::query()
            ->accessibleBy($user)
            ->with([
                'warehouse:id,branch_id,code,name',
                'warehouse.branch:id,code,name',
                'variant:id,product_id,sku,variant_name',
                'variant.product:id,name,product_type',
                'serial:id,imei1,status',
                'creator:id,name',
            ])
            ->orderByDesc('id')
            ->paginate(20);

        $transformed = $reservations->through(static fn (StockReservation $r): array => [
            'id' => $r->id,
            'warehouse_code' => $r->warehouse?->code,
            'warehouse_name' => $r->warehouse?->name,
            'branch_code' => $r->warehouse?->branch?->code,
            'product_name' => $r->variant?->product?->name,
            'variant_sku' => $r->variant?->sku,
            'serial_imei1' => $r->serial?->imei1,
            'reference_type' => $r->reference_type,
            'reference_id' => $r->reference_id,
            'quantity' => (string) $r->quantity,
            'status' => $r->status->value,
            'status_label' => $r->status->label(),
            'expires_at' => $r->expires_at?->toIso8601String(),
            'created_by' => $r->creator?->name,
        ]);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json($transformed);
        }

        return Inertia::render('Inventory/Reservations/Index', [
            'reservations' => $transformed,
            'warehouses' => Warehouse::query()->accessibleBy($user)->active()->orderBy('code')->get(['id', 'branch_id', 'code', 'name']),
            'variants' => ProductVariant::query()
                ->active()
                ->whereHas('product', static fn ($q) => $q->where('company_id', $user->company_id)->where('is_active', true))
                ->with('product:id,name,product_type')
                ->orderBy('sku')
                ->get(['id', 'product_id', 'sku', 'variant_name']),
            'canReserve' => $user->can('create', StockReservation::class),
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('create', StockReservation::class);

        $validated = $request->validate([
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'product_variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'product_serial_id' => ['nullable', 'integer', 'exists:product_serials,id'],
            'quantity' => ['required', 'regex:/^\d+(\.\d{1,4})?$/'],
            'reference_type' => ['required', 'string', 'max:80'],
            'reference_id' => ['required', 'integer', 'min:1'],
            'expires_at' => ['nullable', 'date'],
        ]);

        $warehouse = Warehouse::query()->with('branch')->findOrFail((int) $validated['warehouse_id']);
        Gate::authorize('view', $warehouse);

        $variant = ProductVariant::query()->with('product')->findOrFail((int) $validated['product_variant_id']);
        abort_if((int) $variant->product->company_id !== (int) $request->user()->company_id, 403);

        $serial = isset($validated['product_serial_id']) && $validated['product_serial_id'] !== null
            ? ProductSerial::query()->findOrFail((int) $validated['product_serial_id'])
            : null;

        $reservation = $this->reservationService->reserve(
            company: $request->user()->company,
            branch: $warehouse->branch,
            warehouse: $warehouse,
            variant: $variant,
            quantity: (string) $validated['quantity'],
            referenceType: (string) $validated['reference_type'],
            referenceId: (int) $validated['reference_id'],
            actor: $request->user(),
            serial: $serial,
            expiresAt: isset($validated['expires_at']) ? Carbon::parse((string) $validated['expires_at'])->utc() : null,
        );

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $reservation], 201);
        }

        return back()->with('success', 'Reservasi stok berhasil dibuat.');
    }

    public function release(Request $request, StockReservation $reservation): RedirectResponse|JsonResponse
    {
        Gate::authorize('release', $reservation);

        $released = $this->reservationService->release($reservation);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $released]);
        }

        return back()->with('success', 'Reservasi stok berhasil dilepas.');
    }
}
