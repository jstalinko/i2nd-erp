<?php

namespace App\Providers;

use App\Models\Branch;
use App\Models\User;
use App\Services\Catalog\Contracts\ProductUsageChecker;
use App\Services\Catalog\DefaultProductUsageChecker;
use App\Services\Foundation\Contracts\WarehouseUsageChecker;
use App\Services\Foundation\DefaultWarehouseUsageChecker;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(WarehouseUsageChecker::class, DefaultWarehouseUsageChecker::class);
        $this->app->singleton(ProductUsageChecker::class, DefaultProductUsageChecker::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('permission', static function (User $user, string $permissionCode, Branch|int|null $branch = null): bool {
            return $user->hasPermission($permissionCode, $branch);
        });

        $this->configurePublicApiRateLimiters();
    }

    private function configurePublicApiRateLimiters(): void
    {
        RateLimiter::for('public-api', static function (Request $request): Limit {
            $limit = max(1, (int) config('public_api.rate_limits.general', 120));

            return Limit::perMinute($limit)->by('public-api:'.$request->ip());
        });

        RateLimiter::for('public-api-search', static function (Request $request): Limit {
            $limit = max(1, (int) config('public_api.rate_limits.search', 60));

            return Limit::perMinute($limit)->by('public-api-search:'.$request->ip());
        });

        RateLimiter::for('public-api-availability', static function (Request $request): Limit {
            $limit = max(1, (int) config('public_api.rate_limits.availability', 60));

            return Limit::perMinute($limit)->by('public-api-availability:'.$request->ip());
        });
    }
}
