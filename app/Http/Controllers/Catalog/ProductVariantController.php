<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\StoreProductVariantRequest;
use App\Http\Requests\Catalog\UpdateProductVariantRequest;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Catalog\ProductCatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ProductVariantController extends Controller
{
    public function __construct(
        private readonly ProductCatalogService $catalogService,
    ) {}

    public function store(StoreProductVariantRequest $request, Product $product): RedirectResponse|JsonResponse
    {
        $variant = $this->catalogService->createVariant($product, $request->validated());

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $variant], 201);
        }

        return back()->with('success', "Varian {$variant->variant_name} berhasil ditambahkan.");
    }

    public function update(UpdateProductVariantRequest $request, Product $product, ProductVariant $variant): RedirectResponse|JsonResponse
    {
        abort_if((int) $variant->product_id !== (int) $product->id, 404);

        $updated = $this->catalogService->updateVariant($variant, $request->validated());

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $updated]);
        }

        return back()->with('success', "Varian {$updated->variant_name} berhasil diperbarui.");
    }

    public function destroy(Request $request, Product $product, ProductVariant $variant): RedirectResponse|JsonResponse
    {
        Gate::authorize('update', $product);
        abort_if((int) $variant->product_id !== (int) $product->id, 404);

        $name = $variant->variant_name;
        $this->catalogService->deleteVariant($variant);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['deleted' => true]);
        }

        return back()->with('success', "Varian {$name} berhasil dihapus.");
    }
}
