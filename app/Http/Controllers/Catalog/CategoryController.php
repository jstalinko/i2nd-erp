<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\StoreCategoryRequest;
use App\Http\Requests\Catalog\UpdateCategoryRequest;
use App\Models\Category;
use App\Services\Catalog\CategoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CategoryController extends Controller
{
    public function __construct(
        private readonly CategoryService $categoryService,
    ) {}

    public function index(Request $request): Response|JsonResponse
    {
        Gate::authorize('viewAny', Category::class);

        $categories = Category::query()
            ->forCompany((int) $request->user()->company_id)
            ->with('parent:id,code,name')
            ->withCount(['children', 'products'])
            ->orderBy('code')
            ->get()
            ->map(static fn (Category $cat): array => [
                'id' => $cat->id,
                'parent_id' => $cat->parent_id,
                'parent_code' => $cat->parent?->code,
                'parent_name' => $cat->parent?->name,
                'code' => $cat->code,
                'name' => $cat->name,
                'is_active' => $cat->is_active,
                'children_count' => $cat->children_count,
                'products_count' => $cat->products_count,
            ]);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $categories]);
        }

        return Inertia::render('Catalog/Categories/Index', [
            'categories' => $categories,
            'canManage' => $request->user()->can('create', Category::class),
        ]);
    }

    public function store(StoreCategoryRequest $request): RedirectResponse|JsonResponse
    {
        $category = $this->categoryService->create($request->user()->company, $request->validated());

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $category], 201);
        }

        return back()->with('success', "Kategori {$category->name} berhasil dibuat.");
    }

    public function update(UpdateCategoryRequest $request, Category $category): RedirectResponse|JsonResponse
    {
        $updated = $this->categoryService->update($category, $request->validated());

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['data' => $updated]);
        }

        return back()->with('success', "Kategori {$updated->name} berhasil diperbarui.");
    }

    public function destroy(Request $request, Category $category): RedirectResponse|JsonResponse
    {
        Gate::authorize('delete', $category);
        $name = $category->name;
        $this->categoryService->delete($category);

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json(['deleted' => true]);
        }

        return back()->with('success', "Kategori {$name} berhasil dihapus.");
    }
}
