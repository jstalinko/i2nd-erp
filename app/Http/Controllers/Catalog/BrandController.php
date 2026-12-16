<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\StoreBrandRequest;
use App\Http\Requests\Catalog\UpdateBrandRequest;
use App\Models\Brand;
use App\Services\Catalog\BrandService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class BrandController extends Controller
{
    public function __construct(
        private readonly BrandService $brandService,
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        Gate::authorize('viewAny', Brand::class);

        $brands = Brand::query()
            ->forCompany((int) $request->user()->company_id)
            ->withCount('products')
            ->orderBy('code')
            ->get()
            ->map(static fn (Brand $brand): array => [
                'id' => $brand->id,
                'code' => $brand->code,
                'name' => $brand->name,
                'is_active' => $brand->is_active,
                'products_count' => $brand->products_count,
            ]);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $brands]);
        }

        return Inertia::render('Catalog/Brands/Index', [
            'brands' => $brands,
            'canManage' => $request->user()->can('create', Brand::class),
        ]);
    }

    public function store(StoreBrandRequest $request): RedirectResponse|JsonResponse
    {
        $brand = $this->brandService->create($request->user()->company, $request->validated());

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $brand], 201);
        }

        return back()->with('success', "Brand {$brand->name} berhasil dibuat.");
    }

    public function update(UpdateBrandRequest $request, Brand $brand): RedirectResponse|JsonResponse
    {
        $updated = $this->brandService->update($brand, $request->validated());

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $updated]);
        }

        return back()->with('success', "Brand {$updated->name} berhasil diperbarui.");
    }

    public function destroy(Request $request, Brand $brand): RedirectResponse|JsonResponse
    {
        Gate::authorize('delete', $brand);
        $name = $brand->name;
        $this->brandService->delete($brand);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['deleted' => true]);
        }

        return back()->with('success', "Brand {$name} berhasil dihapus.");
    }
}
