<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Services\PublicApi\PublicCompanyResolver;
use App\Services\PublicApi\PublicSlugHelper;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

class BrandController extends Controller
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

        $brands = Brand::query()
            ->forCompany($company->id)
            ->active()
            ->withCount([
                'products as products_count' => static function (Builder $pq) use ($settings): void {
                    $pq->where('is_active', true)
                        ->whereHas('activeVariants')
                        ->whereHas('category', static function (Builder $cq) use ($settings): void {
                            $cq->where('is_active', true);
                            if (! $settings['show_sparepart_category']) {
                                $cq->whereRaw('UPPER(code) != ?', ['SPAREPART']);
                            }
                        })
                        ->where(static function (Builder $vis): void {
                            $vis->whereDoesntHave('publicProfile')
                                ->orWhereHas('publicProfile', static fn (Builder $prof) => $prof->where('is_public', true));
                        });
                },
            ])
            ->orderBy('name')
            ->get(['id', 'company_id', 'code', 'name'])
            ->map(static fn (Brand $brand): array => [
                'id' => $brand->id,
                'name' => $brand->name,
                'slug' => PublicSlugHelper::forBrand($brand),
                'products_count' => (int) $brand->products_count,
            ])
            ->values()
            ->all();

        return ApiResponse::success($brands);
    }
}
