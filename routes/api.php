<?php

use App\Http\Controllers\Api\V1\BranchController;
use App\Http\Controllers\Api\V1\BrandController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\ProductAvailabilityController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\PublicConfigController;
use App\Http\Controllers\Api\V1\SearchController;
use App\Http\Controllers\Api\V1\StockSummaryController;
use App\Support\ApiResponse;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')
    ->name('api.v1.')
    ->middleware(['force.json'])
    ->group(function (): void {
        Route::get('/health', HealthController::class)
            ->middleware(['throttle:public-api', 'public.cache:health'])
            ->name('health');

        Route::get('/public-config', PublicConfigController::class)
            ->middleware(['throttle:public-api', 'public.cache:public_config'])
            ->name('public-config');

        Route::get('/categories', CategoryController::class)
            ->middleware(['throttle:public-api', 'public.cache:taxonomy'])
            ->name('categories.index');

        Route::get('/brands', BrandController::class)
            ->middleware(['throttle:public-api', 'public.cache:taxonomy'])
            ->name('brands.index');

        Route::get('/branches', [BranchController::class, 'index'])
            ->middleware(['throttle:public-api', 'public.cache:branches'])
            ->name('branches.index');

        Route::get('/branches/{slug}', [BranchController::class, 'show'])
            ->middleware(['throttle:public-api', 'public.cache:branches'])
            ->name('branches.show');

        Route::get('/products', [ProductController::class, 'index'])
            ->middleware(['throttle:public-api', 'public.cache:products'])
            ->name('products.index');

        Route::get('/products/{slug}', [ProductController::class, 'show'])
            ->middleware(['throttle:public-api', 'public.cache:products'])
            ->name('products.show');

        Route::get('/products/{slug}/availability', ProductAvailabilityController::class)
            ->middleware(['throttle:public-api-availability', 'public.cache:availability'])
            ->name('products.availability');

        Route::get('/search', SearchController::class)
            ->middleware(['throttle:public-api-search', 'public.cache:search'])
            ->name('search');

        Route::get('/stock-summary', StockSummaryController::class)
            ->middleware(['throttle:public-api-availability', 'public.cache:availability'])
            ->name('stock-summary');

        Route::fallback(static function () {
            return ApiResponse::error('Endpoint not found', 404);
        });
    });
