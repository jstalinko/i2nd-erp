<?php

namespace App\Providers;

use App\Models\Branch;
use App\Models\User;
use App\Services\Catalog\Contracts\ProductUsageChecker;
use App\Services\Catalog\DefaultProductUsageChecker;
use App\Services\Foundation\Contracts\WarehouseUsageChecker;
use App\Services\Foundation\DefaultWarehouseUsageChecker;
use Illuminate\Support\Facades\Gate;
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
    }
}
