<?php

namespace App\Http\Controllers\Catalog;

use App\Enums\BarcodeType;
use App\Enums\ProductCondition;
use App\Enums\ProductType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\StoreProductRequest;
use App\Http\Requests\Catalog\UpdateProductRequest;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use App\Services\Catalog\Contracts\ProductUsageChecker;
use App\Services\Catalog\ProductCatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ProductController extends Controller
{
    public function __construct(
        private readonly ProductCatalogService $catalogService,
        private readonly ProductUsageChecker $usageChecker,
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        Gate::authorize('viewAny', Product::class);

        $companyId = (int) $request->user()->company_id;
        $search = trim((string) $request->query('search', ''));
        $categoryId = $request->query('category_id');
        $brandId = $request->query('brand_id');
        $productType = strtoupper(trim((string) $request->query('product_type', '')));
        $status = (string) $request->query('status', 'all');

        $products = Product::query()
            ->forCompany($companyId)
            ->with(['category:id,code,name', 'brand:id,code,name'])
            ->withCount(['variants', 'activeVariants'])
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($nested) use ($search): void {
                    $nested->where('sku', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                        ->orWhereHas('variants', function ($vq) use ($search): void {
                            $vq->where('sku', 'like', "%{$search}%")
                                ->orWhere('variant_name', 'like', "%{$search}%")
                                ->orWhereHas('barcodes', static fn ($bq) => $bq->where('barcode', 'like', "%{$search}%"));
                        });
                });
            })
            ->when($categoryId !== null && $categoryId !== '', static fn ($q) => $q->where('category_id', (int) $categoryId))
            ->when($brandId !== null && $brandId !== '', static fn ($q) => $q->where('brand_id', (int) $brandId))
            ->when($productType !== '' && in_array($productType, ProductType::values(), true), static fn ($q) => $q->where('product_type', $productType))
            ->when($status === 'active', static fn ($q) => $q->where('is_active', true))
            ->when($status === 'inactive', static fn ($q) => $q->where('is_active', false))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        $transformed = $products->through(static fn (Product $product): array => [
            'id' => $product->id,
            'sku' => $product->sku,
            'name' => $product->name,
            'product_type' => $product->product_type->value,
            'product_type_label' => $product->product_type->label(),
            'category_name' => $product->category?->name,
            'brand_name' => $product->brand?->name,
            'variants_count' => $product->variants_count,
            'active_variants_count' => $product->active_variants_count,
            'is_transaction_ready' => $product->is_active && $product->active_variants_count > 0,
            'is_active' => $product->is_active,
        ]);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json($transformed);
        }

        return Inertia::render('Catalog/Products/Index', [
            'products' => $transformed,
            'categories' => Category::query()->forCompany($companyId)->orderBy('name')->get(['id', 'code', 'name']),
            'brands' => Brand::query()->forCompany($companyId)->orderBy('name')->get(['id', 'code', 'name']),
            'productTypes' => ProductType::options(),
            'filters' => [
                'search' => $search,
                'category_id' => $categoryId ? (string) $categoryId : '',
                'brand_id' => $brandId ? (string) $brandId : '',
                'product_type' => $productType,
                'status' => $status,
            ],
            'canManage' => $request->user()->can('create', Product::class),
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', Product::class);

        $companyId = (int) $request->user()->company_id;

        return Inertia::render('Catalog/Products/Form', [
            'product' => null,
            'hasTransactions' => false,
            ...$this->formOptions($companyId),
        ]);
    }

    public function store(StoreProductRequest $request): RedirectResponse|JsonResponse
    {
        $product = $this->catalogService->createProduct($request->user()->company, $request->validated());

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $product], 201);
        }

        return redirect()
            ->route('catalog.products.show', $product)
            ->with('success', "Produk {$product->name} berhasil dibuat.");
    }

    public function show(Request $request, Product $product): Response|JsonResponse
    {
        Gate::authorize('view', $product);

        $product->load([
            'category:id,code,name',
            'brand:id,code,name',
            'publicProfile:id,product_id,is_public',
            'variants' => static fn ($q) => $q->with([
                'unit:id,name,abbreviation,precision',
                'barcodes' => static fn ($bq) => $bq->orderByDesc('is_primary')->orderBy('barcode'),
            ])->orderBy('sku'),
        ]);

        $payload = [
            'id' => $product->id,
            'sku' => $product->sku,
            'name' => $product->name,
            'product_type' => $product->product_type->value,
            'product_type_label' => $product->product_type->label(),
            'description' => $product->description,
            'images' => $product->images ?? [],
            'is_active' => $product->is_active,
            'is_public' => $product->publicProfile ? $product->publicProfile->is_public : true,
            'has_transactions' => $this->usageChecker->productHasTransactions($product),
            'is_transaction_ready' => $product->is_active && $product->hasActiveVariant(),
            'category' => $product->category ? [
                'id' => $product->category->id,
                'code' => $product->category->code,
                'name' => $product->category->name,
            ] : null,
            'brand' => $product->brand ? [
                'id' => $product->brand->id,
                'code' => $product->brand->code,
                'name' => $product->brand->name,
            ] : null,
            'variants' => $product->variants->map(static fn ($variant): array => [
                'id' => $variant->id,
                'sku' => $variant->sku,
                'variant_name' => $variant->variant_name,
                'color' => $variant->color,
                'capacity' => $variant->capacity,
                'condition' => $variant->condition->value,
                'condition_label' => $variant->condition->label(),
                'unit_id' => $variant->unit_id,
                'unit_abbreviation' => $variant->unit?->abbreviation,
                'unit_precision' => $variant->unit?->precision,
                'default_selling_price' => $variant->default_selling_price,
                'is_active' => $variant->is_active,
                'barcodes' => $variant->barcodes->map(static fn ($bc): array => [
                    'id' => $bc->id,
                    'barcode' => $bc->barcode,
                    'barcode_type' => $bc->barcode_type->value,
                    'barcode_type_label' => $bc->barcode_type->label(),
                    'is_primary' => $bc->is_primary,
                ])->all(),
            ])->all(),
        ];

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $payload]);
        }

        return Inertia::render('Catalog/Products/Show', [
            'product' => $payload,
            'units' => Unit::query()->forCompany($product->company_id)->active()->orderBy('abbreviation')->get(['id', 'name', 'abbreviation', 'precision']),
            'conditions' => ProductCondition::options(),
            'barcodeTypes' => BarcodeType::options(),
            'canManage' => $request->user()->can('update', $product),
        ]);
    }

    public function edit(Request $request, Product $product): Response
    {
        Gate::authorize('update', $product);

        $product->loadMissing('publicProfile:id,product_id,is_public');

        return Inertia::render('Catalog/Products/Form', [
            'product' => [
                'id' => $product->id,
                'category_id' => $product->category_id,
                'brand_id' => $product->brand_id,
                'sku' => $product->sku,
                'name' => $product->name,
                'product_type' => $product->product_type->value,
                'description' => $product->description,
                'images' => $product->images ?? [],
                'is_active' => $product->is_active,
                'is_public' => $product->publicProfile ? $product->publicProfile->is_public : true,
            ],
            'hasTransactions' => $this->usageChecker->productHasTransactions($product),
            ...$this->formOptions($product->company_id),
        ]);
    }

    public function update(UpdateProductRequest $request, Product $product): RedirectResponse|JsonResponse
    {
        $updated = $this->catalogService->updateProduct($product, $request->validated());

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $updated]);
        }

        return redirect()
            ->route('catalog.products.show', $updated)
            ->with('success', "Produk {$updated->name} berhasil diperbarui.");
    }

    public function toggleStatus(Request $request, Product $product): RedirectResponse|JsonResponse
    {
        Gate::authorize('update', $product);

        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $updated = $this->catalogService->setProductActive($product, (bool) $validated['is_active']);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $updated]);
        }

        $label = $updated->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Produk {$updated->name} berhasil {$label}.");
    }

    public function destroy(Request $request, Product $product): RedirectResponse|JsonResponse
    {
        Gate::authorize('delete', $product);

        $name = $product->name;
        $this->catalogService->deleteProduct($product);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['deleted' => true]);
        }

        return redirect()
            ->route('catalog.products.index')
            ->with('success', "Produk {$name} berhasil dihapus.");
    }

    public function lookupBarcode(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Product::class);

        $barcode = (string) $request->query('barcode', '');
        $found = $this->catalogService->findByBarcode($request->user()->company, $barcode);

        if (! $found) {
            return response()->json(['message' => 'Barcode tidak ditemukan.'], 404);
        }

        return response()->json([
            'data' => [
                'barcode' => $found->barcode,
                'barcode_type' => $found->barcode_type->value,
                'is_primary' => $found->is_primary,
                'variant' => [
                    'id' => $found->variant->id,
                    'sku' => $found->variant->sku,
                    'variant_name' => $found->variant->variant_name,
                    'condition' => $found->variant->condition->value,
                    'default_selling_price' => $found->variant->default_selling_price,
                    'is_active' => $found->variant->is_active,
                    'unit' => $found->variant->unit?->abbreviation,
                ],
                'product' => [
                    'id' => $found->variant->product->id,
                    'sku' => $found->variant->product->sku,
                    'name' => $found->variant->product->name,
                    'product_type' => $found->variant->product->product_type->value,
                    'is_active' => $found->variant->product->is_active,
                ],
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(int $companyId): array
    {
        return [
            'categories' => Category::query()->forCompany($companyId)->active()->orderBy('name')->get(['id', 'code', 'name']),
            'brands' => Brand::query()->forCompany($companyId)->active()->orderBy('name')->get(['id', 'code', 'name']),
            'units' => Unit::query()->forCompany($companyId)->active()->orderBy('abbreviation')->get(['id', 'name', 'abbreviation', 'precision']),
            'productTypes' => ProductType::options(),
            'conditions' => ProductCondition::options(),
            'barcodeTypes' => BarcodeType::options(),
        ];
    }
}
