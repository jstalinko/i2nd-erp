<?php

namespace App\Http\Controllers\Foundation;

use App\Http\Controllers\Controller;
use App\Http\Requests\Foundation\StoreBranchRequest;
use App\Http\Requests\Foundation\UpdateBranchRequest;
use App\Models\Branch;
use App\Models\Warehouse;
use App\Services\Foundation\BranchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BranchController extends Controller
{
    public function __construct(
        private readonly BranchService $branchService,
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        Gate::authorize('viewAny', Branch::class);

        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', 'all');

        $query = Branch::query()
            ->accessibleBy($request->user())
            ->withCount('warehouses')
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($nested) use ($search): void {
                    $nested->where('code', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                        ->orWhere('city', 'like', "%{$search}%")
                        ->orWhere('province', 'like', "%{$search}%");
                });
            })
            ->when($status === 'active', static fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', static fn ($q) => $q->where('is_active', false))
            ->orderBy('code');

        $branches = $query->paginate(15)->withQueryString();

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json($branches);
        }

        return Inertia::render('Foundation/Branches/Index', [
            'branches' => $branches->through(static fn (Branch $branch): array => [
                'id' => $branch->id,
                'code' => $branch->code,
                'name' => $branch->name,
                'city' => $branch->city,
                'province' => $branch->province,
                'phone' => $branch->phone,
                'latitude' => $branch->latitude,
                'longitude' => $branch->longitude,
                'google_maps_url' => $branch->google_maps_url,
                'resolved_google_maps_url' => $branch->resolvedGoogleMapsUrl(),
                'work_start_time' => $branch->work_start_time ?? '09:00',
                'work_end_time' => $branch->work_end_time ?? '17:00',
                'attendance_radius_meters' => (int) ($branch->attendance_radius_meters ?? 100),
                'is_active' => $branch->is_active,
                'warehouses_count' => $branch->warehouses_count,
            ]),
            'filters' => [
                'search' => $search,
                'status' => $status,
            ],
            'canCreate' => $request->user()->can('create', Branch::class),
            'canExport' => $request->user()->can('export', Branch::class),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        Gate::authorize('export', Branch::class);

        $branches = Branch::query()
            ->accessibleBy($request->user())
            ->withCount('warehouses')
            ->orderBy('code')
            ->get();

        return response()->streamDownload(function () use ($branches): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, ['code', 'name', 'city', 'province', 'phone', 'latitude', 'longitude', 'google_maps_url', 'work_start_time', 'work_end_time', 'attendance_radius_meters', 'warehouses_count', 'status']);

            foreach ($branches as $branch) {
                fputcsv($handle, [
                    $branch->code,
                    $branch->name,
                    $branch->city,
                    $branch->province,
                    $branch->phone ?? '',
                    $branch->latitude ?? '',
                    $branch->longitude ?? '',
                    $branch->resolvedGoogleMapsUrl() ?? '',
                    $branch->work_start_time ?? '09:00',
                    $branch->work_end_time ?? '17:00',
                    (int) ($branch->attendance_radius_meters ?? 100),
                    $branch->warehouses_count,
                    $branch->is_active ? 'ACTIVE' : 'INACTIVE',
                ]);
            }

            fclose($handle);
        }, 'branches-export.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', Branch::class);

        return Inertia::render('Foundation/Branches/Form', [
            'branch' => null,
            'hasDocuments' => false,
        ]);
    }

    public function store(StoreBranchRequest $request): RedirectResponse|JsonResponse
    {
        $company = $request->user()->company;
        abort_if($company === null, 403);

        $branch = $this->branchService->create($company, $request->validated());

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $branch], 201);
        }

        return redirect()
            ->route('branches.show', $branch)
            ->with('success', "Cabang {$branch->name} berhasil dibuat.");
    }

    public function show(Request $request, Branch $branch): Response|JsonResponse
    {
        Gate::authorize('view', $branch);

        $branch->load([
            'warehouses' => static fn ($query) => $query->orderBy('code'),
            'documentSequences' => static fn ($query) => $query->orderBy('document_type')->orderByDesc('period_key'),
        ]);

        foreach ($branch->warehouses as $warehouse) {
            $warehouse->setRelation('branch', $branch);
        }

        $visibleWarehouses = $branch->warehouses
            ->filter(static fn ($warehouse): bool => $request->user()->canAccessWarehouse($warehouse))
            ->values();

        $payload = [
            'id' => $branch->id,
            'company_id' => $branch->company_id,
            'code' => $branch->code,
            'name' => $branch->name,
            'address' => $branch->address,
            'city' => $branch->city,
            'province' => $branch->province,
            'postal_code' => $branch->postal_code,
            'phone' => $branch->phone,
            'latitude' => $branch->latitude,
            'longitude' => $branch->longitude,
            'google_maps_url' => $branch->google_maps_url,
            'resolved_google_maps_url' => $branch->resolvedGoogleMapsUrl(),
            'work_start_time' => $branch->work_start_time ?? '09:00',
            'work_end_time' => $branch->work_end_time ?? '17:00',
            'attendance_radius_meters' => (int) ($branch->attendance_radius_meters ?? 100),
            'is_active' => $branch->is_active,
            'has_documents' => $branch->hasDocuments(),
            'created_at' => $branch->created_at?->toIso8601String(),
            'updated_at' => $branch->updated_at?->toIso8601String(),
            'warehouses' => $visibleWarehouses->map(static fn ($warehouse): array => [
                'id' => $warehouse->id,
                'code' => $warehouse->code,
                'name' => $warehouse->name,
                'type' => $warehouse->type->value,
                'type_label' => $warehouse->type->label(),
                'address' => $warehouse->address,
                'is_active' => $warehouse->is_active,
            ])->all(),
            'document_sequences' => $branch->documentSequences->map(static fn ($seq): array => [
                'id' => $seq->id,
                'document_type' => $seq->document_type,
                'prefix' => $seq->prefix,
                'period_key' => $seq->period_key,
                'current_number' => $seq->current_number,
                'padding' => $seq->padding,
            ])->all(),
        ];

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $payload]);
        }

        return Inertia::render('Foundation/Branches/Show', [
            'branch' => $payload,
            'canUpdate' => $request->user()->can('update', $branch),
            'canCreateWarehouse' => $request->user()->can('create', Warehouse::class),
        ]);
    }

    public function edit(Request $request, Branch $branch): Response
    {
        Gate::authorize('update', $branch);

        return Inertia::render('Foundation/Branches/Form', [
            'branch' => [
                'id' => $branch->id,
                'code' => $branch->code,
                'name' => $branch->name,
                'address' => $branch->address,
                'city' => $branch->city,
                'province' => $branch->province,
                'postal_code' => $branch->postal_code,
                'phone' => $branch->phone,
                'latitude' => $branch->latitude,
                'longitude' => $branch->longitude,
                'google_maps_url' => $branch->google_maps_url,
                'work_start_time' => $branch->work_start_time ?? '09:00',
                'work_end_time' => $branch->work_end_time ?? '17:00',
                'attendance_radius_meters' => (int) ($branch->attendance_radius_meters ?? 100),
                'is_active' => $branch->is_active,
            ],
            'hasDocuments' => $branch->hasDocuments(),
        ]);
    }

    public function update(UpdateBranchRequest $request, Branch $branch): RedirectResponse|JsonResponse
    {
        $updated = $this->branchService->update(
            $branch,
            $request->validated(),
            $request->boolean('allow_code_change')
        );

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $updated]);
        }

        return redirect()
            ->route('branches.show', $updated)
            ->with('success', "Cabang {$updated->name} berhasil diperbarui.");
    }

    public function toggleStatus(Request $request, Branch $branch): RedirectResponse|JsonResponse
    {
        Gate::authorize('toggleStatus', $branch);

        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $updated = $this->branchService->setActive($branch, (bool) $validated['is_active']);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $updated]);
        }

        $statusLabel = $updated->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Cabang {$updated->name} berhasil {$statusLabel}.");
    }
}
