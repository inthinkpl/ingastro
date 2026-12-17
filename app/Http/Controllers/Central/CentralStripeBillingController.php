<?php

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Models\SuperAdminAuditLog;
use App\Models\Tenant;
use App\Services\StripeBillingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Stripe\Account;
use Stripe\Stripe;

class CentralStripeBillingController extends Controller
{
    public function webhook(Request $request)
    {
        $payload   = $request->getContent();
        $signature = (string) $request->header('Stripe-Signature', '');

        try {
            $event = StripeBillingService::verifyWebhookEvent($payload, $signature);
        } catch (\Throwable $e) {
            return response()->json(['error' => 'Invalid signature: ' . $e->getMessage()], 400);
        }

        try {
            $result = StripeBillingService::handleEvent($event);

            return response()->json($result, 200);
        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    public function customerPortal(Request $request)
    {
        $tenantId = $request->user()?->tenant_id ?? (function_exists('tenant') ? tenant('id') : null);
        $tenant   = $tenantId ? Tenant::on('mysql')->find($tenantId) : null;

        if (! $tenant) {
            return redirect()->back()->with('error', 'Nie udało się rozpoznać lokalu.');
        }

        try {
            $url = StripeBillingService::createCustomerPortalUrl($tenant, url()->previous());

            return redirect()->away($url);
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', 'Nie udało się otworzyć portalu Stripe: ' . $e->getMessage());
        }
    }

    public function extendGracePeriod(Request $request, string $tenantId)
    {
        $validated = $request->validate([
            'days' => ['required', 'integer', 'min:1', 'max:30'],
        ]);

        $tenant = Tenant::on('mysql')->findOrFail($tenantId);
        $base   = $tenant->grace_period_ends_at && $tenant->grace_period_ends_at->isFuture()
            ? $tenant->grace_period_ends_at
            : now();

        $newEnd = $base->copy()->addDays((int) $validated['days']);

        $tenant->update([
            'subscription_status'  => 'past_due',
            'grace_period_ends_at' => $newEnd,
        ]);

        SuperAdminAuditLog::record(
            'stripe.grace_extended',
            "Przedłużono grace period dla {$tenant->id} o {$validated['days']} dni (do {$newEnd->format('Y-m-d')})",
            'tenant',
            (string) $tenant->id
        );

        return redirect()->back()->with('success', "Grace period dla {$tenant->id} przedłużony do {$newEnd->format('Y-m-d')}.");
    }

    /**
     * Testuje połączenie z API Stripe na podstawie skonfigurowanego klucza STRIPE_SECRET.
     */
    public function testConnection()
    {
        $secret = (string) config('services.stripe.secret');

        if ($secret === '') {
            return redirect()->back()->with('error', 'Brak skonfigurowanego klucza STRIPE_SECRET.');
        }

        try {
            Stripe::setApiKey($secret);
            $account = Account::retrieve();
            $mode    = str_starts_with($secret, 'sk_live_') ? 'LIVE (Produkcja)' : 'TEST (Sandbox)';
            $label   = $account->settings->dashboard->display_name ?? $account->email ?? $account->id;

            SuperAdminAuditLog::record(
                'stripe.connection_tested',
                "Poprawny test połączenia Stripe [{$mode}]: {$label}",
                'system',
                'stripe'
            );

            return redirect()->back()->with(
                'success',
                "Połączenie ze Stripe działa poprawnie! Tryb: {$mode}, konto: {$label} (ID: {$account->id})."
            );
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', 'Błąd połączenia ze Stripe: ' . $e->getMessage());
        }
    }

    /**
     * Zapisuje konfigurację Stripe do pliku .env (puste pola kluczy pozostawiają obecne wartości bez zmian).
     */
    public function updateSettings(Request $request)
    {
        $validated = $request->validate([
            'stripe_secret'         => ['nullable', 'string', 'max:255'],
            'stripe_webhook_secret' => ['nullable', 'string', 'max:255'],
            'grace_period_days'     => ['required', 'integer', 'min:1', 'max:60'],
            'auto_ksef_queue'       => ['required', 'boolean'],
        ]);

        $updates = [
            'STRIPE_GRACE_PERIOD_DAYS' => (string) $validated['grace_period_days'],
            'STRIPE_AUTO_KSEF_QUEUE'   => $validated['auto_ksef_queue'] ? 'true' : 'false',
        ];

        if (! empty($validated['stripe_secret'])) {
            $updates['STRIPE_SECRET'] = trim($validated['stripe_secret']);
        }
        if (! empty($validated['stripe_webhook_secret'])) {
            $updates['STRIPE_WEBHOOK_SECRET'] = trim($validated['stripe_webhook_secret']);
        }

        $envPath = base_path('.env');
        if (! file_exists($envPath) || ! is_writable($envPath)) {
            return redirect()->back()->with('error', 'Plik .env nie istnieje lub nie ma uprawnień do zapisu.');
        }

        $envContent = file_get_contents($envPath);

        foreach ($updates as $key => $value) {
            $pattern = "/^{$key}=.*/m";
            $line    = "{$key}={$value}";

            if (preg_match($pattern, $envContent)) {
                $envContent = preg_replace($pattern, $line, $envContent);
            } else {
                $envContent .= PHP_EOL . $line;
            }
        }

        file_put_contents($envPath, $envContent);
        Artisan::call('config:clear');
        Artisan::call('queue:restart');

        SuperAdminAuditLog::record(
            'stripe.settings_updated',
            'Zaktualizowano ustawienia integracji Stripe i Dunning w HQ.',
            'system',
            'stripe',
            [
                'grace_period_days' => $validated['grace_period_days'],
                'auto_ksef_queue'   => $validated['auto_ksef_queue'],
                'secret_updated'    => ! empty($validated['stripe_secret']),
                'webhook_updated'   => ! empty($validated['stripe_webhook_secret']),
            ]
        );

        return redirect()->back()->with('success', 'Zapisano konfigurację Stripe i odświeżono cache konfiguracji.');
    }

    /**
     * Ręcznie uruchamia komendę CRON billing:process-dunning.
     */
    public function runDunningNow()
    {
        Artisan::call('billing:process-dunning');
        $output = trim(Artisan::output());

        SuperAdminAuditLog::record(
            'stripe.dunning_manual',
            "Ręcznie uruchomiono billing:process-dunning: {$output}",
            'system',
            'billing:process-dunning'
        );

        return redirect()->back()->with('success', $output ?: 'Wykonano sprawdzenie zaległych subskrypcji.');
    }
}