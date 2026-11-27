<?php

namespace App\Providers;

use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(SettingsService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('access-admin', fn (User $user): bool => $user->isAdmin());

        $this->applyStoredAppName();
    }

    /**
     * The admin-editable app_name setting overrides APP_NAME once migrated.
     */
    private function applyStoredAppName(): void
    {
        try {
            $name = $this->app->make(SettingsService::class)->get('app_name');
        } catch (\Throwable) {
            // Settings are unavailable before the first migration.
            return;
        }

        if (is_string($name) && $name !== '') {
            config(['app.name' => $name]);
        }
    }
}
