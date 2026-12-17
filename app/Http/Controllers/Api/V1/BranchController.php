<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\BranchIndexRequest;
use App\Models\Branch;
use App\Services\PublicApi\PublicCatalogQueryService;
use App\Services\PublicApi\PublicCompanyResolver;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class BranchController extends Controller
{
    public function __construct(
        private readonly PublicCompanyResolver $companyResolver,
        private readonly PublicCatalogQueryService $catalogQuery,
    ) {}

    public function index(BranchIndexRequest $request): JsonResponse
    {
        $company = $this->companyResolver->resolve();
        if ($company === null) {
            return ApiResponse::success([], 'Request successful', ['cities' => []]);
        }

        $validated = $request->validated();
        $q = strtolower(trim((string) ($validated['q'] ?? '')));
        $city = strtolower(trim((string) ($validated['city'] ?? '')));

        $allBranches = $this->catalogQuery->publicBranches($company);
        $cities = $allBranches->pluck('city')->filter()->unique()->sort()->values()->all();

        $filtered = $allBranches->filter(static function (Branch $branch) use ($q, $city): bool {
            if ($city !== '' && strtolower((string) $branch->city) !== $city) {
                return false;
            }

            if ($q !== '') {
                $haystack = strtolower(implode(' ', [
                    $branch->name,
                    $branch->code,
                    $branch->city,
                    $branch->province,
                    $branch->address,
                ]));

                return str_contains($haystack, $q);
            }

            return true;
        })->values();

        $data = $filtered->map(fn (Branch $branch): array => $this->catalogQuery->formatBranch($branch))->all();

        return ApiResponse::success($data, 'Request successful', [
            'total' => count($data),
            'cities' => $cities,
        ]);
    }

    public function show(string $slug): JsonResponse
    {
        $company = $this->companyResolver->resolve();
        if ($company === null) {
            return ApiResponse::error('Branch not found', 404);
        }

        $branch = $this->catalogQuery->findPublicBranchBySlug($company, $slug);
        if ($branch === null) {
            return ApiResponse::error('Branch not found', 404);
        }

        return ApiResponse::success($this->catalogQuery->formatBranch($branch));
    }
}
