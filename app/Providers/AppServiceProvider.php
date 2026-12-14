<?php

namespace App\Providers;

use App\Events\OrderStatusUpdated;
use App\Listeners\ProvisionTenantSsl;
use App\Listeners\SendOrderStatusPushListener;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Stancl\Tenancy\Events\DomainCreated;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        config(['webpush.database_connection' => null]);
        
        // Wymuś HTTPS na środowisku produkcyjnym, aby uniknąć błędów Mixed Content
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        Vite::prefetch(concurrency: 3);

        Event::listen(
            OrderStatusUpdated::class,
            SendOrderStatusPushListener::class
        );

        Event::listen(
            DomainCreated::class,
            ProvisionTenantSsl::class
        );
    }
}