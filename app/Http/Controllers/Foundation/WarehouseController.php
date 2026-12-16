<?php

namespace App\Http\Controllers\Foundation;

use App\Enums\WarehouseType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Foundation\StoreWarehouseRequest;
use App\Http\Requests\Foundation\UpdateWarehouseRequest;
use App\Models\Branch;
use App\Models\Warehouse;
use App\Services\Foundation\Contracts\WarehouseUsageChecker;
use App\Services\Foundation\WarehouseService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WarehouseController extends Controller
{
    public function __construct(
        private readonly WarehouseService $warehouseService,
        private readonly WarehouseUsageChecker $usageChecker,
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        Gate::authorize('viewAny', Warehouse::class);

        $search = trim((string) $request->query('search', ''));
        $branchId = $request->query('branch_id');
        $type = strtoupper(trim((string) $request->query('type', '')));
        $status = (string) $request->query('status', 'all');

        $query = Warehouse::query()
            ->accessibleBy($request->user())
            ->with('branch:id,code,name,city,is_active')
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($nested) use ($search): void {
                    $nested->where('code', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%");
                });
            })
            ->when($branchId !== null && $branchId !== '', static fn ($q) => $q->where('branch_id', (int) $branchId))
            ->when($type !== '' && in_array($type, WarehouseType::values(), true), static fn ($q) => $q->where('type', $type))
            ->when($status === 'active', static fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', static fn ($q) => $q->where('is_active', false))
            ->orderBy('branch_id')
            ->orderBy('code');

        $warehouses = $query->paginate(15)->withQueryString();

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json($warehouses);
        }

        $branches = Branch::query()
            ->accessibleBy($request->user())
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'is_active']);

        return Inertia::render('Foundation/Warehouses/Index', [
            'warehouses' => $warehouses->through(static fn (Warehouse $warehouse): array => [
                'id' => $warehouse->id,
                'branch_id' => $warehouse->branch_id,
                'branch_code' => $warehouse->branch?->code,
                'branch_name' => $warehouse->branch?->name,
                'branch_is_active' => $warehouse->branch?->is_active,
                'code' => $warehouse->code,
                'name' => $warehouse->name,
                'type' => $warehouse->type->value,
                'type_label' => $warehouse->type->label(),
                'is_active' => $warehouse->is_active,
            ]),
            'branches' => $branches,
            'warehouseTypes' => WarehouseType::options(),
            'filters' => [
                'search' => $search,
                'branch_id' => $branchId ? (string) $branchId : '',
                'type' => $type,
                'status' => $status,
            ],
            'canCreate' => $request->user()->can('create', Warehouse::class),
            'canExport' => $request->user()->can('export', Warehouse::class),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        Gate::authorize('export', Warehouse::class);

        $warehouses = Warehouse::query()
            ->accessibleBy($request->user())
            ->with('branch:id,code,name')
            ->orderBy('branch_id')
            ->orderBy('code')
            ->get();

        return response()->streamDownload(function () use ($warehouses): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, ['branch_code', 'branch_name', 'warehouse_code', 'warehouse_name', 'type', 'status']);

            foreach ($warehouses as $warehouse) {
                fputcsv($handle, [
                    $warehouse->branch?->code ?? '',
                    $warehouse->branch?->name ?? '',
                    $warehouse->code,
                    $warehouse->name,
                    $warehouse->type->value,
                    $warehouse->is_active ? 'ACTIVE' : 'INACTIVE',
                ]);
            }

            fclose($handle);
        }, 'warehouses-export.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', Warehouse::class);

        $branches = Branch::query()
            ->accessibleBy($request->user())
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'is_active']);

        return Inertia::render('Foundation/Warehouses/Form', [
            'warehouse' => null,
            'branches' => $branches,
            'warehouseTypes' => WarehouseType::options(),
            'defaultBranchId' => $request->query('branch_id') ? (int) $request->query('branch_id') : null,
            'hasTransactions' => false,
        ]);
    }

    public function store(StoreWarehouseRequest $request): RedirectResponse|JsonResponse
    {
        $branch = Branch::query()->findOrFail((int) $request->validated('branch_id'));
        Gate::authorize('update', $branch);

        $warehouse = $this->warehouseService->create($branch, $request->validated());

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $warehouse], 201);
        }

        return redirect()
            ->route('warehouses.show', $warehouse)
            ->with('success', "Gudang {$warehouse->name} berhasil dibuat.");
    }

    public function show(Request $request, Warehouse $warehouse): Response|JsonResponse
    {
        $warehouse->load('branch:id,company_id,code,name,city,province,is_active');
        Gate::authorize('view', $warehouse);

        $payload = [
            'id' => $warehouse->id,
            'branch_id' => $warehouse->branch_id,
            'code' => $warehouse->code,
            'name' => $warehouse->name,
            'type' => $warehouse->type->value,
            'type_label' => $warehouse->type->label(),
            'address' => $warehouse->address,
            'is_active' => $warehouse->is_active,
            'has_transactions' => $this->usageChecker->hasTransactions($warehouse),
            'created_at' => $warehouse->created_at?->toIso8601String(),
            'updated_at' => $warehouse->updated_at?->toIso8601String(),
            'branch' => $warehouse->branch ? [
                'id' => $warehouse->branch->id,
                'code' => $warehouse->branch->code,
                'name' => $warehouse->branch->name,
                'city' => $warehouse->branch->city,
                'province' => $warehouse->branch->province,
                'is_active' => $warehouse->branch->is_active,
            ] : null,
        ];

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $payload]);
        }

        return Inertia::render('Foundation/Warehouses/Show', [
            'warehouse' => $payload,
            'canUpdate' => $request->user()->can('update', $warehouse),
        ]);
    }

    public function edit(Request $request, Warehouse $warehouse): Response
    {
        $warehouse->load('branch');
        Gate::authorize('update', $warehouse);

        $branches = Branch::query()
            ->accessibleBy($request->user())
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'is_active']);

        return Inertia::render('Foundation/Warehouses/Form', [
            'warehouse' => [
                'id' => $warehouse->id,
                'branch_id' => $warehouse->branch_id,
                'code' => $warehouse->code,
                'name' => $warehouse->name,
                'type' => $warehouse->type->value,
                'address' => $warehouse->address,
                'is_active' => $warehouse->is_active,
            ],
            'branches' => $branches,
            'warehouseTypes' => WarehouseType::options(),
            'defaultBranchId' => $warehouse->branch_id,
            'hasTransactions' => $this->usageChecker->hasTransactions($warehouse),
        ]);
    }

    public function update(UpdateWarehouseRequest $request, Warehouse $warehouse): RedirectResponse|JsonResponse
    {
        $updated = $this->warehouseService->update(
            $warehouse,
            $request->validated(),
            $request->boolean('allow_code_change')
        );

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $updated]);
        }

        return redirect()
            ->route('warehouses.show', $updated)
            ->with('success', "Gudang {$updated->name} berhasil diperbarui.");
    }

    public function toggleStatus(Request $request, Warehouse $warehouse): RedirectResponse|JsonResponse
    {
        $warehouse->load('branch');
        Gate::authorize('toggleStatus', $warehouse);

        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $updated = $this->warehouseService->setActive($warehouse, (bool) $validated['is_active']);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $updated]);
        }

        $statusLabel = $updated->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Gudang {$updated->name} berhasil {$statusLabel}.");
    }
}
