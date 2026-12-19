<?php

use App\Http\Controllers\Central\TenantRegisterController;
use App\Http\Controllers\Central\CentralAdminController;
use App\Http\Controllers\Central\CentralSubscriptionController;
use App\Http\Controllers\Central\CentralStripeBillingController;
use App\Http\Controllers\Central\SuperAdminAuthController;
use App\Http\Controllers\Central\SuperAdminTwoFactorController;
use App\Http\Controllers\Central\SuperAdminTeamController;
use App\Http\Controllers\Central\CentralAlertController;
use App\Http\Controllers\Central\CentralTenantTemplateController;
use App\Http\Controllers\Central\SaasAnalyticsController;
use App\Models\TenantDomain;
use App\Services\DomainVerificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Wewnętrzny endpoint autoryzujący On-Demand TLS dla serwera Caddy (poza Route::domain, odpowiada na 127.0.0.1:8000)
Route::get('/internal/caddy-domain-check', function (Request $request) {
    if (!in_array($request->ip(), ['127.0.0.1', '::1'], true)) {
        abort(403);
    }

    $domain = DomainVerificationService::normalizeDomain((string) $request->query('domain', ''));
    if ($domain === '') {
        return response('Missing domain', 400);
    }

    // 1. Zezwól na domeny centralne (np. ingastro.pl) oraz wszystkie subdomeny (*.ingastro.pl)
    foreach (config('tenancy.central_domains', ['ingastro.pl']) as $centralHost) {
        $centralHost = DomainVerificationService::normalizeDomain((string) $centralHost);
        if ($centralHost !== '' && ($domain === $centralHost || str_ends_with($domain, '.' . $centralHost))) {
            return response('OK', 200);
        }
    }

    // 2. Zezwól na własne domeny dodane przez właścicieli lokali w centralnej tabeli domains
    $exists = TenantDomain::on('mysql')
        ->where('domain', $domain)
        ->exists();

    return $exists
        ? response('OK', 200)
        : response('Domain not registered', 404);
});

$centralDomains = config('tenancy.central_domains', ['localhost', '127.0.0.1']);
$adminPrefix = trim(config('app.super_admin_path', 'super-admin'), '/');

foreach ($centralDomains as $index => $domain) {
    Route::domain($domain)->group(function () use ($index, $adminPrefix) {

        // Strona Główna SaaS (Landing Page)
        $homeRoute = Route::get('/', function () {
            return Inertia::render('Central/Home');
        });
        if ($index === 0) $homeRoute->name('central.home');

        // Publiczny Formularz Rejestracji Lokalu Gastronomicznego
        $registerGet = Route::get('/register-restaurant', [TenantRegisterController::class, 'create']);
        $registerPost = Route::post('/register-restaurant', [TenantRegisterController::class, 'store']);
        if ($index === 0) {
            $registerGet->name('central.register');
            $registerPost->name('central.register.store');
        }

        // Przekierowanie do Stripe Checkout dla Modułów
        $checkoutRoute = Route::post('/subscription/checkout', [CentralSubscriptionController::class, 'checkoutStripe'])
            ->middleware(['auth']);
        if ($index === 0) $checkoutRoute->name('subscription.checkout');

        // Etap 18: Portal zarządzania płatnościami (Stripe Customer Portal) dla zalogowanego lokalu
        $portalRoute = Route::post('/subscription/portal', [CentralStripeBillingController::class, 'customerPortal'])
            ->middleware(['auth']);
        if ($index === 0) $portalRoute->name('subscription.portal');

        // Etap 18: Idempotentny webhook Stripe (wyłączony z CSRF w bootstrap/app.php)
        $webhookRoute = Route::post('/stripe/webhook', [CentralStripeBillingController::class, 'webhook']);
        if ($index === 0) $webhookRoute->name('central.webhooks.stripe');

        // Panel Centralny Super Admina (ukryty prefix + osobny guard super_admin)
        Route::prefix($adminPrefix)->group(function () use ($index) {
            $loginGet  = Route::get('/login', [SuperAdminAuthController::class, 'showLogin']);
            $loginPost = Route::post('/login', [SuperAdminAuthController::class, 'login'])->middleware('throttle:10,1');
            $logout    = Route::post('/logout', [SuperAdminAuthController::class, 'logout']);

            if ($index === 0) {
                $loginGet->name('central.admin.login');
                $loginPost->name('central.admin.login.post');
                $logout->name('central.admin.logout');
            }

            // Etap 15: Konfiguracja i weryfikacja 2FA (po zalogowaniu hasłem, przed wejściem do HQ)
            Route::middleware(['super_admin', 'throttle:20,1'])->group(function () use ($index) {
                $setupGet      = Route::get('/2fa/setup', [SuperAdminTwoFactorController::class, 'showSetup']);
                $setupPost     = Route::post('/2fa/setup', [SuperAdminTwoFactorController::class, 'confirmSetup']);
                $challengeGet  = Route::get('/2fa/challenge', [SuperAdminTwoFactorController::class, 'showChallenge']);
                $challengePost = Route::post('/2fa/challenge', [SuperAdminTwoFactorController::class, 'verifyChallenge']);

                if ($index === 0) {
                    $setupGet->name('central.admin.2fa.setup');
                    $setupPost->name('central.admin.2fa.setup.confirm');
                    $challengeGet->name('central.admin.2fa.challenge');
                    $challengePost->name('central.admin.2fa.challenge.verify');
                }
            });

            // Główny panel HQ (wymaga zalogowania + zweryfikowanego 2FA)
            Route::middleware(['super_admin', 'super_admin_2fa', 'throttle:60,1'])->group(function () use ($index) {
                // Trasy dostępne dla Owner oraz Support
                $dashRoute               = Route::get('/', [CentralAdminController::class, 'index']);
                $refreshStatsRoute       = Route::post('/stats/refresh', [CentralAdminController::class, 'refreshStats']);
                $announcementRoute       = Route::put('/announcement', [CentralAdminController::class, 'updateAnnouncement']);
                $storeInvoiceRoute       = Route::post('/invoices', [CentralAdminController::class, 'issueManualInvoice']);
                $downloadInvoiceRoute    = Route::get('/invoices/{invoice}/download', [CentralAdminController::class, 'downloadInvoice']);
                $storeRoute              = Route::post('/tenants', [CentralAdminController::class, 'storeTenant']);
                $broadcastEmailRoute     = Route::post('/tenants/broadcast-email', [CentralAdminController::class, 'broadcastEmail']);
                $updateRoute             = Route::put('/tenants/{tenant}/subscription', [CentralAdminController::class, 'updateTenantSubscription']);
                $impersonateRoute        = Route::post('/tenants/{id}/impersonate', [CentralAdminController::class, 'impersonateTenant']);
                $extendRoute             = Route::post('/tenants/{id}/extend', [CentralAdminController::class, 'extendSubscription']);
                $archiveRoute            = Route::put('/tenants/{tenant}/archive', [CentralAdminController::class, 'archiveTenant']);
                $restoreRoute            = Route::put('/tenants/{id}/restore', [CentralAdminController::class, 'restoreTenant']);
                $updateEmailRoute        = Route::put('/email-templates/{id}', [CentralAdminController::class, 'updateEmailTemplate']);
                $testEmailRoute          = Route::post('/email-templates/{id}/test', [CentralAdminController::class, 'sendTestEmail']);
                $runRemindersRoute       = Route::post('/reminders/run', [CentralAdminController::class, 'runExpirationCheck']);

                // Etap 9: System, Kolejki & CRON (operacyjne)
                $retryJobRoute           = Route::post('/system/jobs/{id}/retry', [CentralAdminController::class, 'retryFailedJob']);
                $retryAllJobsRoute       = Route::post('/system/jobs/retry-all', [CentralAdminController::class, 'retryAllFailedJobs']);
                $forgetJobRoute          = Route::delete('/system/jobs/{id}', [CentralAdminController::class, 'forgetFailedJob']);
                $flushJobsRoute          = Route::delete('/system/jobs-flush', [CentralAdminController::class, 'flushFailedJobs']);
                $checkSubscriptionsRoute = Route::post('/system/check-subscriptions', [CentralAdminController::class, 'runCheckSubscriptions']);
                $resetDemoRoute          = Route::post('/system/reset-demo', [CentralAdminController::class, 'runDemoReset']);
                $verifyDomainsCronRoute  = Route::post('/system/verify-domains', [CentralAdminController::class, 'runDomainsAudit']);

                // Etap 12: Podgląd/pobieranie XML i UPO (dostępne dla obu ról)
                $ksefDownloadXmlRoute    = Route::get('/invoices/{invoice}/ksef/xml', [CentralAdminController::class, 'downloadInvoiceKsefXml']);
                $ksefDownloadUpoRoute    = Route::get('/invoices/{invoice}/ksef/upo', [CentralAdminController::class, 'downloadInvoiceKsefUpo']);

                // Etap 13: Własne Domeny Lokali (Custom Domains), Tester DNS oraz Inspekcja SSL
                $storeDomainRoute        = Route::post('/domains', [CentralAdminController::class, 'storeDomain']);
                $verifyAllDomainsRoute   = Route::post('/domains/verify-all', [CentralAdminController::class, 'verifyAllDomains']);
                $verifyDomainRoute       = Route::post('/domains/{domain}/verify', [CentralAdminController::class, 'verifyDomain']);
                $primaryDomainRoute      = Route::patch('/domains/{domain}/primary', [CentralAdminController::class, 'setPrimaryDomain']);
                $destroyDomainRoute      = Route::delete('/domains/{domain}', [CentralAdminController::class, 'destroyDomain']);

                // Etap 19: Analityka Zarządcza SaaS (MRR, ARR, Trial-to-Paid, Churn, ARPU)
                $analyticsIndexRoute     = Route::get('/analytics', [SaasAnalyticsController::class, 'index']);
                $analyticsExportRoute    = Route::get('/analytics/export', [SaasAnalyticsController::class, 'exportCsv']);

                if ($index === 0) {
                    $dashRoute->name('central.admin.dashboard');
                    $refreshStatsRoute->name('central.admin.stats.refresh');
                    $announcementRoute->name('central.admin.announcement.update');
                    $storeInvoiceRoute->name('central.admin.invoices.store');
                    $downloadInvoiceRoute->name('central.admin.invoices.download');
                    $storeRoute->name('central.admin.tenants.store');
                    $broadcastEmailRoute->name('central.admin.tenants.broadcast_email');
                    $updateRoute->name('central.admin.tenants.subscription.update');
                    $impersonateRoute->name('central.admin.tenants.impersonate');
                    $extendRoute->name('central.admin.tenants.extend');
                    $archiveRoute->name('central.admin.tenants.archive');
                    $restoreRoute->name('central.admin.tenants.restore');
                    $updateEmailRoute->name('central.admin.email-templates.update');
                    $testEmailRoute->name('central.admin.email-templates.test');
                    $runRemindersRoute->name('central.admin.reminders.run');
                    $retryJobRoute->name('central.admin.system.retry_job');
                    $retryAllJobsRoute->name('central.admin.system.retry_all_jobs');
                    $forgetJobRoute->name('central.admin.system.forget_job');
                    $flushJobsRoute->name('central.admin.system.flush_jobs');
                    $checkSubscriptionsRoute->name('central.admin.system.check_subscriptions');
                    $resetDemoRoute->name('central.admin.system.reset_demo');
                    $verifyDomainsCronRoute->name('central.admin.system.verify_domains');
                    $ksefDownloadXmlRoute->name('central.admin.invoices.ksef.xml');
                    $ksefDownloadUpoRoute->name('central.admin.invoices.ksef.upo');
                    $storeDomainRoute->name('central.admin.domains.store');
                    $verifyAllDomainsRoute->name('central.admin.domains.verify_all');
                    $verifyDomainRoute->name('central.admin.domains.verify');
                    $primaryDomainRoute->name('central.admin.domains.primary');
                    $destroyDomainRoute->name('central.admin.domains.destroy');
                    $analyticsIndexRoute->name('central.admin.analytics.index');
                    $analyticsExportRoute->name('central.admin.analytics.export');
                }

                // Etap 15: Strefa krytyczna — WYŁĄCZNIE dla roli `owner`
                Route::middleware(['super_admin_role:owner'])->group(function () use ($index) {
                    $forceDeleteRoute        = Route::delete('/tenants/{id}/force-delete', [CentralAdminController::class, 'forceDeleteTenant']);
                    $updateModuleRoute       = Route::put('/modules/{module}', [CentralAdminController::class, 'updateModule']);
                    $purgeArchivedRoute      = Route::post('/system/purge-archived', [CentralAdminController::class, 'runPurgeArchived']);

                    // Etap 10: Kody Rabatowe i Promocje Subskrypcyjne
                    $storeCouponRoute        = Route::post('/coupons', [CentralAdminController::class, 'storeCoupon']);
                    $updateCouponRoute       = Route::put('/coupons/{id}', [CentralAdminController::class, 'updateCoupon']);
                    $toggleCouponRoute       = Route::patch('/coupons/{id}/toggle', [CentralAdminController::class, 'toggleCoupon']);
                    $destroyCouponRoute      = Route::delete('/coupons/{id}', [CentralAdminController::class, 'destroyCoupon']);

                    // Etap 11: Bazy Danych & Kopie Zapasowe SQL
                    $backupAllRoute          = Route::post('/database/backup-all', [CentralAdminController::class, 'backupAllTenants']);
                    $createBackupRoute       = Route::post('/database/backup/{tenantId}', [CentralAdminController::class, 'createTenantBackup']);
                    $uploadBackupRoute       = Route::post('/database/upload', [CentralAdminController::class, 'uploadTenantBackup']);
                    $restoreBackupRoute      = Route::post('/database/restore', [CentralAdminController::class, 'restoreTenantBackup']);
                    $downloadBackupRoute     = Route::get('/database/backups/{filename}/download', [CentralAdminController::class, 'downloadTenantBackup']);
                    $deleteBackupRoute       = Route::delete('/database/backups/{filename}', [CentralAdminController::class, 'deleteTenantBackup']);
                    $migrateTenantsRoute     = Route::post('/database/migrate', [CentralAdminController::class, 'runTenantsMigrate']);

                    // Etap 12: Konfiguracja, wysyłka KSeF FA(3) oraz eksport księgowy
                    $ksefSettingsUpdateRoute = Route::put('/invoices/ksef/settings', [CentralAdminController::class, 'updateKsefSettings']);
                    $ksefTestConnRoute       = Route::post('/invoices/ksef/test-connection', [CentralAdminController::class, 'testKsefConnection']);
                    $ksefSendSingleRoute     = Route::post('/invoices/{invoice}/ksef/send', [CentralAdminController::class, 'sendInvoiceToKsef']);
                    $ksefSendBatchRoute      = Route::post('/invoices/ksef/send-batch', [CentralAdminController::class, 'sendInvoicesBatchToKsef']);
                    $ksefCheckUpoRoute       = Route::post('/invoices/{invoice}/ksef/check-upo', [CentralAdminController::class, 'checkInvoiceKsefUpo']);
                    $exportInvoicesCsvRoute  = Route::get('/invoices/export/csv', [CentralAdminController::class, 'exportInvoicesCsv']);
                    $exportInvoicesJpkRoute  = Route::get('/invoices/export/jpk-fa', [CentralAdminController::class, 'exportInvoicesJpkFa']);

                    // Etap 15: Zarządzanie zespołem HQ
                    $teamStoreRoute          = Route::post('/team', [SuperAdminTeamController::class, 'store']);
                    $teamUpdateRoute         = Route::put('/team/{id}', [SuperAdminTeamController::class, 'update']);
                    $teamReset2faRoute       = Route::post('/team/{id}/reset-2fa', [SuperAdminTeamController::class, 'resetTwoFactor']);

                    // Etap 16: Centrum Alertów Operacyjnych HQ
                    $alertStoreRoute         = Route::post('/alerts/recipients', [CentralAlertController::class, 'store']);
                    $alertUpdateRoute        = Route::put('/alerts/recipients/{id}', [CentralAlertController::class, 'update']);
                    $alertDeleteRoute        = Route::delete('/alerts/recipients/{id}', [CentralAlertController::class, 'destroy']);
                    $alertTestRoute          = Route::post('/alerts/recipients/{id}/test', [CentralAlertController::class, 'test']);
                    $alertRunRoute           = Route::post('/alerts/run', [CentralAlertController::class, 'runNow']);

                    // Etap 17: Szablony branżowe i klonowanie lokali
                    $tplApplyRoute           = Route::post('/templates/apply', [CentralTenantTemplateController::class, 'applyTemplate']);
                    $cloneTenantRoute        = Route::post('/templates/clone', [CentralTenantTemplateController::class, 'cloneTenant']);

                    // Etap 18: Stripe Billing, Dunning, konfiguracja i test połączenia
                    $graceExtendRoute        = Route::post('/tenants/{tenantId}/grace-period', [CentralStripeBillingController::class, 'extendGracePeriod']);
                    $stripeSettingsRoute     = Route::put('/billing/stripe/settings', [CentralStripeBillingController::class, 'updateSettings']);
                    $stripeTestRoute         = Route::post('/billing/stripe/test', [CentralStripeBillingController::class, 'testConnection']);
                    $dunningRunRoute         = Route::post('/billing/dunning/run', [CentralStripeBillingController::class, 'runDunningNow']);

                    if ($index === 0) {
                        $forceDeleteRoute->name('central.admin.tenants.force_delete');
                        $updateModuleRoute->name('central.admin.modules.update');
                        $purgeArchivedRoute->name('central.admin.system.purge_archived');
                        $storeCouponRoute->name('central.admin.coupons.store');
                        $updateCouponRoute->name('central.admin.coupons.update');
                        $toggleCouponRoute->name('central.admin.coupons.toggle');
                        $destroyCouponRoute->name('central.admin.coupons.destroy');
                        $backupAllRoute->name('central.admin.database.backup_all');
                        $createBackupRoute->name('central.admin.database.backup');
                        $uploadBackupRoute->name('central.admin.database.upload');
                        $restoreBackupRoute->name('central.admin.database.restore');
                        $downloadBackupRoute->name('central.admin.database.download');
                        $deleteBackupRoute->name('central.admin.database.destroy');
                        $migrateTenantsRoute->name('central.admin.database.migrate');
                        $ksefSettingsUpdateRoute->name('central.admin.invoices.ksef.settings.update');
                        $ksefTestConnRoute->name('central.admin.invoices.ksef.test');
                        $ksefSendSingleRoute->name('central.admin.invoices.ksef.send');
                        $ksefSendBatchRoute->name('central.admin.invoices.ksef.send_batch');
                        $ksefCheckUpoRoute->name('central.admin.invoices.ksef.check_upo');
                        $exportInvoicesCsvRoute->name('central.admin.invoices.export.csv');
                        $exportInvoicesJpkRoute->name('central.admin.invoices.export.jpk_fa');
                        $teamStoreRoute->name('central.admin.team.store');
                        $teamUpdateRoute->name('central.admin.team.update');
                        $teamReset2faRoute->name('central.admin.team.reset_2fa');
                        $alertStoreRoute->name('central.admin.alerts.store');
                        $alertUpdateRoute->name('central.admin.alerts.update');
                        $alertDeleteRoute->name('central.admin.alerts.destroy');
                        $alertTestRoute->name('central.admin.alerts.test');
                        $alertRunRoute->name('central.admin.alerts.run');
                        $tplApplyRoute->name('central.admin.templates.apply');
                        $cloneTenantRoute->name('central.admin.templates.clone');
                        $graceExtendRoute->name('central.admin.tenants.grace_extend');
                        $stripeSettingsRoute->name('central.admin.billing.stripe.settings');
                        $stripeTestRoute->name('central.admin.billing.stripe.test');
                        $dunningRunRoute->name('central.admin.billing.dunning.run');
                    }
                });
            });
        });

    });
}