<?php

namespace App\Providers;

use App\Models\User;
use App\Services\Payments\BachsGateway;
use App\Services\Payments\FakeGateway;
use App\Services\Payments\PaymentGateway;
use App\Services\SettingsService;
use App\Services\WalletService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        if (app()->environment('local') && blank(config('bachs.api_key'))) {
            config(['bachs.fake' => true]);
        }

        $this->app->singleton(SettingsService::class);
        $this->app->singleton(WalletService::class);

        $this->app->singleton(FakeGateway::class);

        $this->app->singleton(BachsGateway::class, fn (): BachsGateway => new BachsGateway(
            baseUrl: (string) config('bachs.base_url'),
            apiKey: config('bachs.api_key'),
            webhookSecret: config('bachs.webhook_secret'),
            currency: (string) config('bachs.currency'),
            webhookTolerance: (int) config('bachs.webhook_tolerance'),
            timeout: (int) config('bachs.timeout'),
        ));

        $this->app->singleton(PaymentGateway::class, fn ($app): PaymentGateway => config('bachs.fake')
            ? $app->make(FakeGateway::class)
            : $app->make(BachsGateway::class));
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
