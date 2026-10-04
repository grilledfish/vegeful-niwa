<?php

namespace App\Providers;

use App\Contracts\PaymentGateway;
use App\Contracts\WeatherProvider;
use App\Models\User;
use App\Policies\AuditLogPolicy;
use App\Policies\DashboardPolicy;
use App\Policies\InventoryDashboardPolicy;
use App\Policies\PurchaseAnalysisPolicy;
use App\Policies\ReorderSuggestionPolicy;
use App\Services\FakeWeatherProvider;
use App\Services\MockPaymentGateway;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(PaymentGateway::class, MockPaymentGateway::class);
        $this->app->bind(WeatherProvider::class, FakeWeatherProvider::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('viewDashboard', [DashboardPolicy::class, 'view']);
        Gate::define('viewAnyAuditLog', [AuditLogPolicy::class, 'viewAny']);
        Gate::define('viewAuditLog', [AuditLogPolicy::class, 'view']);
        Gate::define('viewInventoryDashboard', [InventoryDashboardPolicy::class, 'view']);
        Gate::define('viewPurchaseAnalysis', [PurchaseAnalysisPolicy::class, 'view']);
        Gate::define('viewReorderSuggestions', [ReorderSuggestionPolicy::class, 'view']);
        foreach (['ADMIN', 'OWNER', 'BUYER', 'INPUT', 'REVIEWER', 'USER'] as $role) {
            Gate::define("role.$role", fn (User $user): bool => $user->hasRole($role));
        }
    }
}
