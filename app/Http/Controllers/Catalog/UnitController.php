<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\StoreUnitRequest;
use App\Http\Requests\Catalog\UpdateUnitRequest;
use App\Models\Unit;
use App\Services\Catalog\UnitService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class UnitController extends Controller
{
    public function __construct(
        private readonly UnitService $unitService,
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        Gate::authorize('viewAny', Unit::class);

        $units = Unit::query()
            ->forCompany((int) $request->user()->company_id)
            ->withCount('variants')
            ->orderBy('abbreviation')
            ->get()
            ->map(static fn (Unit $unit): array => [
                'id' => $unit->id,
                'name' => $unit->name,
                'abbreviation' => $unit->abbreviation,
                'precision' => $unit->precision,
                'is_active' => $unit->is_active,
                'variants_count' => $unit->variants_count,
            ]);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $units]);
        }

        return Inertia::render('Catalog/Units/Index', [
            'units' => $units,
            'canManage' => $request->user()->can('create', Unit::class),
        ]);
    }

    public function store(StoreUnitRequest $request): RedirectResponse|JsonResponse
    {
        $unit = $this->unitService->create($request->user()->company, $request->validated());

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $unit], 201);
        }

        return back()->with('success', "Unit {$unit->name} berhasil dibuat.");
    }

    public function update(UpdateUnitRequest $request, Unit $unit): RedirectResponse|JsonResponse
    {
        $updated = $this->unitService->update($unit, $request->validated());

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $updated]);
        }

        return back()->with('success', "Unit {$updated->name} berhasil diperbarui.");
    }

    public function destroy(Request $request, Unit $unit): RedirectResponse|JsonResponse
    {
        Gate::authorize('delete', $unit);
        $name = $unit->name;
        $this->unitService->delete($unit);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['deleted' => true]);
        }

        return back()->with('success', "Unit {$name} berhasil dihapus.");
    }
}
