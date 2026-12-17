<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Services\PublicApi\PublicCompanyResolver;
use App\Services\PublicApi\PublicSlugHelper;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

class CategoryController extends Controller
{
    public function __construct(
        private readonly PublicCompanyResolver $companyResolver,
    ) {}

    public function __invoke(): JsonResponse
    {
        $company = $this->companyResolver->resolve();
        if ($company === null) {
            return ApiResponse::success([]);
        }

        $settings = $this->companyResolver->resolvedSettings($company);

        $query = Category::query()
            ->forCompany($company->id)
            ->active()
            ->withCount([
                'products as products_count' => static function (Builder $pq): void {
                    $pq->where('is_active', true)
                        ->whereHas('activeVariants')
                        ->where(static function (Builder $vis): void {
                            $vis->whereDoesntHave('publicProfile')
                                ->orWhereHas('publicProfile', static fn (Builder $prof) => $prof->where('is_public', true));
                        });
                },
            ])
            ->orderBy('name');

        if (! $settings['show_sparepart_category']) {
            $query->whereRaw('UPPER(code) != ?', ['SPAREPART']);
        }

        $categories = $query->get(['id', 'company_id', 'parent_id', 'code', 'name'])
            ->map(static fn (Category $category): array => [
                'id' => $category->id,
                'parent_id' => $category->parent_id,
                'name' => $category->name,
                'slug' => PublicSlugHelper::forCategory($category),
                'products_count' => (int) $category->products_count,
            ])
            ->values()
            ->all();

        return ApiResponse::success($categories);
    }
}
