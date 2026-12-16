<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\StoreProductBarcodeRequest;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\ProductVariant;
use App\Services\Catalog\ProductCatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ProductBarcodeController extends Controller
{
    public function __construct(
        private readonly ProductCatalogService $catalogService,
    ) {}

    public function store(StoreProductBarcodeRequest $request, Product $product, ProductVariant $variant): RedirectResponse|JsonResponse
    {
        abort_if((int) $variant->product_id !== (int) $product->id, 404);

        $barcode = $this->catalogService->addBarcode($variant, $request->validated());

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $barcode], 201);
        }

        return back()->with('success', "Barcode {$barcode->barcode} berhasil ditambahkan.");
    }

    public function setPrimary(Request $request, Product $product, ProductVariant $variant, ProductBarcode $barcode): RedirectResponse|JsonResponse
    {
        Gate::authorize('update', $product);
        abort_if((int) $variant->product_id !== (int) $product->id || (int) $barcode->product_variant_id !== (int) $variant->id, 404);

        $updated = $this->catalogService->setPrimaryBarcode($barcode);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $updated]);
        }

        return back()->with('success', "Barcode {$updated->barcode} dijadikan barcode utama.");
    }

    public function destroy(Request $request, Product $product, ProductVariant $variant, ProductBarcode $barcode): RedirectResponse|JsonResponse
    {
        Gate::authorize('update', $product);
        abort_if((int) $variant->product_id !== (int) $product->id || (int) $barcode->product_variant_id !== (int) $variant->id, 404);

        $code = $barcode->barcode;
        $this->catalogService->deleteBarcode($barcode);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['deleted' => true]);
        }

        return back()->with('success', "Barcode {$code} berhasil dihapus.");
    }
}
