<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // 🌐 Zaufanie nagłówkom reverse proxy (Caddy: X-Forwarded-Proto, X-Forwarded-For)
        // Usunięto sztywne trustHosts(), aby nie blokować ingastro.pl ani własnych domen tenantów
        $middleware->trustProxies(at: '*');

        // 🛡️ Włączamy obsługę domen stanowych (Sanctum / Inertia)
        $middleware->statefulApi();

        // 💳 Wykluczenie webhooków Stripe, płatności oraz Pyszne.pl z weryfikacji CSRF
        $middleware->validateCsrfTokens(except: [
            'stripe/*',
            'stripe/webhook',
            'api/webhooks/stripe',
            'payment/webhook',
            'payment/payu/webhook',
            'webhook/pyszne',
        ]);

        // Rejestracja aliasów middleware dla ról, uprawnień, modułów, planów subskrypcji i archiwum
        $middleware->alias([
            'role'                => \App\Http\Middleware\RoleMiddleware::class,
            'permission'          => \App\Http\Middleware\CheckPermission::class,
            'ecommerce.active'    => \App\Http\Middleware\EnsureEcommerceIsActive::class,
            'feature'             => \App\Http\Middleware\EnsureFeatureEnabled::class,
            'tenant.not_archived' => \App\Http\Middleware\CheckArchivedTenant::class,
            'super_admin'         => \App\Http\Middleware\EnsureSuperAdmin::class,
            'super_admin_role' => \App\Http\Middleware\EnsureSuperAdminRole::class,
            'super_admin_2fa'  => \App\Http\Middleware\EnsureSuperAdminTwoFactor::class,    
        ]);

        $middleware->web(append: [
            \App\Http\Middleware\HandleInertiaRequests::class,
            \Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();