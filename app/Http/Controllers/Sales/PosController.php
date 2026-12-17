<?php

namespace App\Http\Controllers\Sales;

use App\Enums\SerialStatus;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\FinancialAccount;
use App\Models\PaymentMethod;
use App\Models\ProductBarcode;
use App\Models\ProductSerial;
use App\Models\ProductVariant;
use App\Models\Sale;
use App\Models\StockBalance;
use App\Models\Warehouse;
use App\Services\Finance\CoreFinanceBootstrapService;
use App\Services\Foundation\ActiveContextService;
use App\Services\Sales\PosSaleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PosController extends Controller
{
    public function __construct(
        private readonly ActiveContextService $contextService,
        private readonly CoreFinanceBootstrapService $financeBootstrap,
        private readonly PosSaleService $posSaleService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('create', Sale::class);

        $user = $request->user();
        $company = $user->company;
        $this->financeBootstrap->ensureForCompany($company);

        $context = $this->contextService->resolveContext($user, $request);
        $activeBranchId = $context['branch']['id'] ?? null;
        $activeWarehouseId = $context['warehouse']['id'] ?? null;

        $requestedWarehouseId = $request->query('warehouse_id') ? (int) $request->query('warehouse_id') : $activeWarehouseId;

        $accessibleWarehouses = Warehouse::query()
            ->whereHas('branch', static fn ($q) => $q->where('company_id', $company->id)->where('is_active', true))
            ->where('is_active', true)
            ->with('branch:id,company_id,code,name')
            ->orderBy('name')
            ->get()
            ->filter(static fn (Warehouse $w): bool => $user->canAccessWarehouse($w))
            ->values();

        $selectedWarehouse = $accessibleWarehouses->firstWhere('id', $requestedWarehouseId)
            ?? $accessibleWarehouses->first();

        $selectedBranchId = $selectedWarehouse?->branch_id ?? $activeBranchId;

        $customers = Customer::query()
            ->forCompany($company->id)
            ->active()
            ->orderBy('name')
            ->get(['id', 'customer_code', 'name', 'phone']);

        $paymentMethods = PaymentMethod::query()
            ->forCompany($company->id)
            ->where('is_active', true)
            ->orderBy('id')
            ->get(['id', 'code', 'name']);

        $financialAccounts = FinancialAccount::query()
            ->forCompany($company->id)
            ->where('is_active', true)
            ->orderBy('id')
            ->get(['id', 'name', 'account_kind', 'account_id']);

        $catalogItems = [];
        if ($selectedWarehouse !== null) {
            $balances = StockBalance::query()
                ->where('warehouse_id', $selectedWarehouse->id)
                ->get()
                ->keyBy('product_variant_id');

            $availableSerialsByVariant = ProductSerial::query()
                ->where('warehouse_id', $selectedWarehouse->id)
                ->where('status', SerialStatus::AVAILABLE->value)
                ->orderBy('id')
                ->get(['id', 'product_variant_id', 'imei1', 'imei2', 'serial_number', 'unit_cost'])
                ->groupBy('product_variant_id');

            $variants = ProductVariant::query()
                ->where('is_active', true)
                ->whereHas('product', static fn ($q) => $q->where('company_id', $company->id)->where('is_active', true))
                ->with(['product:id,name,product_type', 'unit:id,abbreviation', 'barcodes:id,product_variant_id,barcode,is_primary'])
                ->orderBy('sku')
                ->limit(250)
                ->get();

            $catalogItems = $variants->map(static function (ProductVariant $v) use ($balances, $availableSerialsByVariant): array {
                $bal = $balances->get($v->id);
                $serials = $availableSerialsByVariant->get($v->id, collect());

                return [
                    'id' => $v->id,
                    'sku' => $v->sku,
                    'product_name' => $v->product->name,
                    'variant_name' => $v->variant_name,
                    'tracking_type' => $v->product->product_type->value,
                    'unit_code' => $v->unit?->abbreviation ?? 'PCS',
                    'default_selling_price' => (string) $v->default_selling_price,
                    'available_quantity' => $v->product->isSerialized()
                        ? (string) $serials->count()
                        : ($bal ? $bal->availableQuantity() : '0.0000'),
                    'available_serials' => $v->product->isSerialized()
                        ? $serials->take(50)->map(static fn (ProductSerial $s): array => [
                            'id' => $s->id,
                            'imei1' => $s->imei1,
                            'imei2' => $s->imei2,
                            'serial_number' => $s->serial_number,
                        ])->values()->all()
                        : [],
                ];
            })->values()->all();
        }

        return Inertia::render('Sales/Pos', [
            'warehouses' => $accessibleWarehouses->map(static fn (Warehouse $w): array => [
                'id' => $w->id,
                'branch_id' => $w->branch_id,
                'branch_code' => $w->branch->code,
                'branch_name' => $w->branch->name,
                'code' => $w->code,
                'name' => $w->name,
                'type' => $w->type->value,
            ])->all(),
            'selectedWarehouseId' => $selectedWarehouse?->id,
            'selectedBranchId' => $selectedBranchId,
            'customers' => $customers,
            'paymentMethods' => $paymentMethods,
            'financialAccounts' => $financialAccounts,
            'catalogItems' => $catalogItems,
            'posConfig' => [
                'max_discount_percent_without_approval' => (string) config('erp.pos.max_discount_percent_without_approval', '10.00'),
                'allow_credit_sales' => (bool) config('erp.pos.allow_credit_sales', false),
                'default_tax_percent' => (string) config('erp.pos.default_tax_percent', '0.00'),
            ],
            'canApproveDiscount' => $selectedBranchId !== null && $user->hasPermission('sales.return', $selectedBranchId),
            'canPost' => $user->can('post', Sale::class),
        ]);
    }

    public function scan(Request $request): JsonResponse
    {
        Gate::authorize('create', Sale::class);

        $validated = $request->validate([
            'warehouse_id' => ['required', 'integer'],
            'code' => ['required', 'string', 'max:120'],
        ]);

        $user = $request->user();
        $companyId = (int) $user->company_id;
        $code = trim((string) $validated['code']);

        $warehouse = Warehouse::query()
            ->with('branch')
            ->find((int) $validated['warehouse_id']);

        if (! $warehouse || (int) $warehouse->branch->company_id !== $companyId) {
            return response()->json(['message' => 'Gudang tidak ditemukan.'], 404);
        }

        if (! $user->canAccessWarehouse($warehouse)) {
            abort(403, 'Anda tidak memiliki akses ke gudang ini.');
        }

        // 1. Check serialized unit (IMEI1 / IMEI2 / Serial Number)
        $serial = ProductSerial::query()
            ->where('company_id', $companyId)
            ->where(function ($q) use ($code): void {
                $q->where('imei1', $code)
                    ->orWhere('imei2', $code)
                    ->orWhere('serial_number', $code);
            })
            ->with(['variant.product', 'variant.unit'])
            ->first();

        if ($serial !== null) {
            if ($serial->status !== SerialStatus::AVAILABLE || (int) $serial->warehouse_id !== (int) $warehouse->id) {
                throw ValidationException::withMessages([
                    'code' => "IMEI {$serial->imei1} tidak tersedia di gudang {$warehouse->code} (status: {$serial->status->value}).",
                ]);
            }

            return response()->json([
                'kind' => 'serial',
                'serial' => [
                    'id' => $serial->id,
                    'imei1' => $serial->imei1,
                    'imei2' => $serial->imei2,
                    'serial_number' => $serial->serial_number,
                ],
                'variant' => [
                    'id' => $serial->variant->id,
                    'sku' => $serial->variant->sku,
                    'product_name' => $serial->variant->product->name,
                    'variant_name' => $serial->variant->variant_name,
                    'tracking_type' => $serial->variant->product->product_type->value,
                    'unit_code' => $serial->variant->unit?->abbreviation ?? 'PCS',
                    'default_selling_price' => (string) $serial->variant->default_selling_price,
                ],
            ]);
        }

        // 2. Check ProductBarcode or ProductVariant SKU
        $barcodeMatch = ProductBarcode::query()
            ->where('company_id', $companyId)
            ->where('barcode', $code)
            ->whereHas('variant.product', static fn ($q) => $q->where('company_id', $companyId)->where('is_active', true))
            ->with(['variant.product', 'variant.unit'])
            ->first();

        $variant = $barcodeMatch?->variant;

        if ($variant === null) {
            $variant = ProductVariant::query()
                ->where('is_active', true)
                ->where(function ($q) use ($code): void {
                    $q->where('sku', $code)->orWhere('sku', strtoupper($code));
                })
                ->whereHas('product', static fn ($q) => $q->where('company_id', $companyId)->where('is_active', true))
                ->with(['product', 'unit'])
                ->first();
        }

        if ($variant === null || ! $variant->is_active) {
            return response()->json(['message' => "Barcode / SKU / IMEI '{$code}' tidak ditemukan."], 404);
        }

        if ($variant->product->isSerialized()) {
            $availableSerials = ProductSerial::query()
                ->where('warehouse_id', $warehouse->id)
                ->where('product_variant_id', $variant->id)
                ->where('status', SerialStatus::AVAILABLE->value)
                ->orderBy('id')
                ->limit(50)
                ->get(['id', 'imei1', 'imei2', 'serial_number']);

            return response()->json([
                'kind' => 'serialized_variant',
                'variant' => [
                    'id' => $variant->id,
                    'sku' => $variant->sku,
                    'product_name' => $variant->product->name,
                    'variant_name' => $variant->variant_name,
                    'tracking_type' => $variant->product->product_type->value,
                    'unit_code' => $variant->unit?->abbreviation ?? 'PCS',
                    'default_selling_price' => (string) $variant->default_selling_price,
                ],
                'available_serials' => $availableSerials,
            ]);
        }

        $balance = StockBalance::query()
            ->where('warehouse_id', $warehouse->id)
            ->where('product_variant_id', $variant->id)
            ->first();

        return response()->json([
            'kind' => 'variant',
            'variant' => [
                'id' => $variant->id,
                'sku' => $variant->sku,
                'product_name' => $variant->product->name,
                'variant_name' => $variant->variant_name,
                'tracking_type' => $variant->product->product_type->value,
                'unit_code' => $variant->unit?->abbreviation ?? 'PCS',
                'default_selling_price' => (string) $variant->default_selling_price,
            ],
            'available_quantity' => $balance ? $balance->availableQuantity() : '0.0000',
        ]);
    }

    public function checkout(Request $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('post', Sale::class);

        $validated = $request->validate([
            'branch_id' => ['required', 'integer'],
            'warehouse_id' => ['required', 'integer'],
            'customer_id' => ['nullable', 'integer'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'allow_credit' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_variant_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'regex:/^\d+(\.\d{1,4})?$/'],
            'items.*.unit_price' => ['required', 'regex:/^\d+(\.\d{1,2})?$/'],
            'items.*.discount_amount' => ['nullable', 'regex:/^\d+(\.\d{1,2})?$/'],
            'items.*.tax_amount' => ['nullable', 'regex:/^\d+(\.\d{1,2})?$/'],
            'items.*.serial_ids' => ['sometimes', 'array'],
            'items.*.serial_ids.*' => ['integer'],
            'payments' => ['sometimes', 'array'],
            'payments.*.payment_method_id' => ['required_with:payments', 'integer'],
            'payments.*.financial_account_id' => ['nullable', 'integer'],
            'payments.*.amount' => ['required_with:payments', 'regex:/^\d+(\.\d{1,2})?$/'],
        ]);

        $user = $request->user();
        $branch = Branch::query()->findOrFail((int) $validated['branch_id']);
        $warehouse = Warehouse::query()->with('branch')->findOrFail((int) $validated['warehouse_id']);

        if ((int) $branch->company_id !== (int) $user->company_id || ! $user->canAccessBranch($branch)) {
            abort(403, 'Anda tidak memiliki akses ke cabang ini.');
        }

        if (! $user->canAccessWarehouse($warehouse)) {
            abort(403, 'Anda tidak memiliki akses ke gudang ini.');
        }

        if (! $user->hasPermission('sales.post', $branch)) {
            abort(403, 'Anda tidak memiliki izin memposting penjualan pada cabang ini.');
        }

        $result = $this->posSaleService->checkout(
            company: $user->company,
            branch: $branch,
            warehouse: $warehouse,
            cashier: $user,
            data: $validated,
        );

        $sale = $result['sale'];
        $replayed = $result['idempotent_replay'];

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'data' => $sale,
                'idempotent_replay' => $replayed,
            ], $replayed ? 200 : 201);
        }

        $msg = $replayed
            ? "Transaksi duplikat dicegah (idempotent). Menampilkan invoice {$sale->invoice_number}."
            : "Transaksi POS {$sale->invoice_number} berhasil diposting.";

        return redirect()
            ->route('sales.show', $sale)
            ->with('success', $msg);
    }
}
