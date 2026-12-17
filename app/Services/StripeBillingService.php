<?php

namespace App\Services;

use App\Models\SuperAdminAuditLog;
use App\Models\SystemModule;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Stripe\BillingPortal\Session as PortalSession;
use Stripe\Event;
use Stripe\Stripe;
use Stripe\Webhook;

class StripeBillingService
{
    public const DEFAULT_GRACE_DAYS = 7;

    public static function bootStripe(): void
    {
        Stripe::setApiKey((string) config('services.stripe.secret'));
    }

    /**
     * Weryfikuje podpis webhooka Stripe-Signature i zwraca obiekt zdarzenia.
     */
    public static function verifyWebhookEvent(string $payload, string $signature): Event
    {
        $secret = (string) config('services.stripe.webhook_secret');

        return Webhook::constructEvent($payload, $signature, $secret);
    }

    /**
     * Główny router zdarzeń Stripe z ochroną idempotentności.
     */
    public static function handleEvent(Event $event): array
    {
        $alreadyHandled = DB::connection('mysql')
            ->table('stripe_webhook_events')
            ->where('stripe_event_id', $event->id)
            ->exists();

        if ($alreadyHandled) {
            return ['status' => 'duplicate', 'event_id' => $event->id];
        }

        $object = $event->data->object;
        $tenant = self::resolveTenantFromStripeObject($object);

        try {
            $result = match ($event->type) {
                'checkout.session.completed'    => self::handleCheckoutSessionCompleted($object, $tenant),
                'invoice.paid'                  => self::handleInvoicePaid($object, $tenant),
                'invoice.payment_failed'        => self::handlePaymentFailed($object, $tenant),
                'customer.subscription.updated' => self::handleSubscriptionUpdated($object, $tenant),
                'customer.subscription.deleted' => self::handleSubscriptionDeleted($object, $tenant),
                default                         => 'ignored',
            };

            DB::connection('mysql')->table('stripe_webhook_events')->insert([
                'stripe_event_id' => $event->id,
                'event_type'      => $event->type,
                'tenant_id'       => $tenant?->id,
                'status'          => $result === 'ignored' ? 'ignored' : 'processed',
                'processed_at'    => now(),
                'created_at'      => now(),
                'updated_at'      => now(),
            ]);

            return ['status' => $result, 'event_id' => $event->id, 'tenant_id' => $tenant?->id];
        } catch (\Throwable $e) {
            DB::connection('mysql')->table('stripe_webhook_events')->insert([
                'stripe_event_id' => $event->id,
                'event_type'      => $event->type,
                'tenant_id'       => $tenant?->id,
                'status'          => 'failed',
                'error_message'   => mb_substr($e->getMessage(), 0, 1000),
                'processed_at'    => now(),
                'created_at'      => now(),
                'updated_at'      => now(),
            ]);

            throw $e;
        }
    }

    /**
     * Obsługa zakończonego procesu Stripe Checkout:
     * aktywacja wykupionych modułów (enabled_features) i aktualizacja statusu lokalu.
     */
    private static function handleCheckoutSessionCompleted(object $session, ?Tenant &$tenant): string
    {
        if (! $tenant) {
            $tenantId = $session->metadata->tenant_id ?? null;
            if ($tenantId) {
                $tenant = Tenant::on('mysql')->find($tenantId);
            }
        }

        if (! $tenant && ! empty($session->customer)) {
            $tenant = Tenant::on('mysql')
                ->where('stripe_customer_id', $session->customer)
                ->first();
        }

        if (! $tenant) {
            throw new \RuntimeException('Nie udało się powiązać checkout.session.completed z żadnym lokalem.');
        }

        $rawModules     = $session->metadata->modules ?? null;
        $decodedModules = is_string($rawModules)
            ? (json_decode($rawModules, true) ?? [])
            : (array) ($rawModules ?? []);

        $updateData = [
            'subscription_status'  => 'active',
            'archived_at'          => null,
            'dunning_attempts'     => 0,
            'grace_period_ends_at' => null,
            'payment_failed_at'    => null,
            'last_payment_error'   => null,
            'subscription_ends_at' => now()->addMonth(),
        ];

        if (! empty($session->customer)) {
            $updateData['stripe_customer_id'] = (string) $session->customer;
        }

        if (! empty($session->subscription)) {
            $updateData['stripe_subscription_id'] = (string) $session->subscription;
        }

        if (! empty($decodedModules)) {
            $updateData['enabled_features'] = array_values(array_unique($decodedModules));
        }

        $tenant->update($updateData);

        $activeKeys = ! empty($decodedModules)
            ? $decodedModules
            : (array) ($tenant->enabled_features ?? ['pos']);

        $activeModules = SystemModule::on('mysql')
            ->whereIn('key', $activeKeys)
            ->get();

        $moduleNames = $activeModules->pluck('name')->implode(', ');
        $mrrAmount   = $activeModules->sum('price_monthly');

        SuperAdminAuditLog::record(
            'stripe.checkout_completed',
            "Aktywowano subskrypcję i moduły dla {$tenant->id}: " . ($moduleNames ?: implode(', ', $activeKeys)),
            'tenant',
            (string) $tenant->id,
            [
                'modules' => $activeKeys,
                'mrr'     => $mrrAmount,
            ]
        );

        // Wysyłka powiadomienia o aktywacji pakietu modułów
        $contact = self::getTenantContactData($tenant);
        if (! empty($contact['email'])) {
            try {
                SaaSMailer::send('subscription_updated', $contact['email'], [
                    'admin_name'      => $contact['admin_name'],
                    'restaurant_name' => $contact['restaurant_name'],
                    'active_modules'  => $moduleNames ?: implode(', ', $activeKeys),
                    'mrr_amount'      => number_format((float) $mrrAmount, 2, ',', ' ') . ' PLN',
                ]);
            } catch (\Throwable $e) {
                Log::warning("Błąd wysyłki maila subscription_updated dla {$tenant->id}: " . $e->getMessage());
            }
        }

        return 'processed';
    }

    /**
     * Po opłaceniu faktury w Stripe: aktywuje subskrypcję, czyści grace period i wystawia fakturę VAT.
     */
    private static function handleInvoicePaid(object $stripeInvoice, ?Tenant $tenant): string
    {
        if (! $tenant) {
            return 'ignored';
        }

        $periodEnd = isset($stripeInvoice->lines->data[0]->period->end)
            ? \Illuminate\Support\Carbon::createFromTimestamp($stripeInvoice->lines->data[0]->period->end)
            : now()->addMonth();

        $tenant->update([
            'stripe_customer_id'     => $stripeInvoice->customer ?? $tenant->stripe_customer_id,
            'stripe_subscription_id' => $stripeInvoice->subscription ?? $tenant->stripe_subscription_id,
            'subscription_status'    => 'active',
            'subscription_ends_at'   => $periodEnd,
            'payment_failed_at'      => null,
            'grace_period_ends_at'   => null,
            'dunning_attempts'       => 0,
            'last_payment_error'     => null,
        ]);

        // Wystawienie faktury VAT w centralnej tabeli invoices
        $grossAmount = round(((int) ($stripeInvoice->amount_paid ?? 0)) / 100, 2);
        if ($grossAmount > 0) {
            self::createVatInvoice($tenant, $grossAmount, (string) ($stripeInvoice->id ?? ''), (string) ($stripeInvoice->currency ?? 'pln'));
        }

        SuperAdminAuditLog::record(
            'stripe.invoice_paid',
            "Opłacono fakturę Stripe ({$grossAmount} zł) dla lokalu {$tenant->id}",
            'tenant',
            (string) $tenant->id,
            ['stripe_invoice_id' => $stripeInvoice->id ?? null, 'period_end' => $periodEnd->toDateString()]
        );

        return 'processed';
    }

    /**
     * Po nieudanej płatności: włącza stan past_due, ustawia grace period (7 dni) i wysyła e-mail Dunning.
     */
    private static function handlePaymentFailed(object $stripeInvoice, ?Tenant $tenant): string
    {
        if (! $tenant) {
            return 'ignored';
        }

        $graceDays = (int) config('services.stripe.grace_period_days', self::DEFAULT_GRACE_DAYS);
        $attempts  = (int) $tenant->dunning_attempts + 1;
        $graceEnd  = $tenant->grace_period_ends_at ?: now()->addDays($graceDays);
        $errorMsg  = $stripeInvoice->last_finalization_error->message
            ?? 'Odrzucona płatność kartą lub brak środków.';

        $tenant->update([
            'subscription_status'  => 'past_due',
            'payment_failed_at'    => $tenant->payment_failed_at ?: now(),
            'grace_period_ends_at' => $graceEnd,
            'dunning_attempts'     => $attempts,
            'last_payment_error'   => mb_substr((string) $errorMsg, 0, 250),
        ]);

        self::sendDunningEmail($tenant, $graceEnd, $attempts, (string) $errorMsg);

        SuperAdminAuditLog::record(
            'stripe.payment_failed',
            "Nieudana płatność Stripe (próba #{$attempts}) dla lokalu {$tenant->id} — grace period do {$graceEnd->format('Y-m-d')}",
            'tenant',
            (string) $tenant->id,
            ['stripe_invoice_id' => $stripeInvoice->id ?? null, 'attempts' => $attempts]
        );

        return 'processed';
    }

    private static function handleSubscriptionUpdated(object $subscription, ?Tenant $tenant): string
    {
        if (! $tenant) {
            return 'ignored';
        }

        $statusMap = [
            'active'   => 'active',
            'trialing' => 'trial',
            'past_due' => 'past_due',
            'canceled' => 'canceled',
            'unpaid'   => 'suspended',
        ];

        $mapped = $statusMap[$subscription->status ?? ''] ?? 'active';

        $updates = [
            'stripe_subscription_id' => $subscription->id ?? $tenant->stripe_subscription_id,
            'subscription_status'    => $mapped,
        ];

        if (isset($subscription->current_period_end)) {
            $updates['subscription_ends_at'] = \Illuminate\Support\Carbon::createFromTimestamp($subscription->current_period_end);
        }

        $tenant->update($updates);

        return 'processed';
    }

    private static function handleSubscriptionDeleted(object $subscription, ?Tenant $tenant): string
    {
        if (! $tenant) {
            return 'ignored';
        }

        $tenant->update([
            'subscription_status'  => 'canceled',
            'grace_period_ends_at' => null,
        ]);

        SuperAdminAuditLog::record(
            'stripe.subscription_deleted',
            "Subskrypcja Stripe została anulowana dla lokalu {$tenant->id}",
            'tenant',
            (string) $tenant->id
        );

        return 'processed';
    }

    /**
     * Generuje link do Stripe Customer Portal dla wskazanego lokalu.
     */
    public static function createCustomerPortalUrl(Tenant $tenant, string $returnUrl): string
    {
        if (empty($tenant->stripe_customer_id)) {
            throw new \RuntimeException('Ten lokal nie ma jeszcze przypisanego identyfikatora klienta Stripe.');
        }

        self::bootStripe();

        $session = PortalSession::create([
            'customer'   => $tenant->stripe_customer_id,
            'return_url' => $returnUrl,
        ]);

        return $session->url;
    }

    private static function createVatInvoice(Tenant $tenant, float $grossAmount, string $stripeInvoiceId, string $currency): void
    {
        if (! Schema::connection('mysql')->hasTable('invoices')) {
            return;
        }

        $cols = array_flip(Schema::connection('mysql')->getColumnListing('invoices'));

        // Zapobiega duplikatowi dla tego samego stripe_invoice_id
        if (isset($cols['stripe_invoice_id']) && $stripeInvoiceId !== '') {
            $exists = DB::connection('mysql')->table('invoices')->where('stripe_invoice_id', $stripeInvoiceId)->exists();
            if ($exists) {
                return;
            }
        }

        $vatRate = 23.0;
        $netAmount = round($grossAmount / (1 + $vatRate / 100), 2);
        $vatAmount = round($grossAmount - $netAmount, 2);

        $countThisMonth = DB::connection('mysql')
            ->table('invoices')
            ->whereYear('created_at', now()->year)
            ->whereMonth('created_at', now()->month)
            ->count() + 1;

        $invoiceNumber = sprintf('FV/%s/%02d/%04d', now()->year, now()->month, $countThisMonth);

        $payload = [
            'tenant_id'         => $tenant->id,
            'invoice_number'    => $invoiceNumber,
            'number'            => $invoiceNumber,
            'stripe_invoice_id' => $stripeInvoiceId,
            'buyer_name'        => $tenant->company_name ?: (string) $tenant->id,
            'buyer_nip'         => $tenant->nip ?? null,
            'amount_net'        => $netAmount,
            'net_amount'        => $netAmount,
            'vat_rate'          => $vatRate,
            'amount_vat'        => $vatAmount,
            'vat_amount'        => $vatAmount,
            'amount_gross'      => $grossAmount,
            'gross_amount'      => $grossAmount,
            'currency'          => strtoupper($currency),
            'status'            => 'paid',
            'ksef_status'       => config('services.stripe.auto_ksef_queue', false) ? 'pending' : 'not_sent',
            'issued_at'         => now(),
            'paid_at'           => now(),
            'created_at'        => now(),
            'updated_at'        => now(),
        ];

        $filtered = array_intersect_key($payload, $cols);
        if (! empty($filtered)) {
            DB::connection('mysql')->table('invoices')->insert($filtered);
        }
    }

    private static function sendDunningEmail(Tenant $tenant, \DateTimeInterface $graceEnd, int $attempts, string $errorMsg): void
    {
        $email = $tenant->email ?? $tenant->owner_email ?? null;
        if (! $email) {
            return;
        }

        $label   = $tenant->company_name ?: (string) $tenant->id;
        $dateStr = $graceEnd->format('Y-m-d');
        $subject = "[InGastro.pl] Problem z płatnością za subskrypcję — {$label}";

        $domain = DB::connection('mysql')
            ->table('domains')
            ->where('tenant_id', $tenant->id)
            ->orderByDesc('is_primary')
            ->value('domain');

        $billingUrl = $domain
            ? "https://{$domain}/admin/settings?tab=subscription"
            : url('/');

        $html = '<div style="font-family: sans-serif; max-width: 600px; margin: 0 auto; border: 1px solid #e2e8f0; border-radius: 12px; overflow: hidden;">'
            . '<div style="background: #0f172a; padding: 16px 20px; color: #ffffff;"><strong>InGastro.pl — Rozliczenia</strong></div>'
            . '<div style="padding: 24px 20px; color: #1e293b; font-size: 14px; line-height: 1.6;">'
            . "<p>Nie udało się pobrać opłaty za subskrypcję dla lokalu <strong>" . e($label) . "</strong> (próba #{$attempts}).</p>"
            . "<p><strong>Powód:</strong> " . e($errorMsg) . "</p>"
            . "<p>Twój lokal pozostaje aktywny w ramach okresu karencji (grace period) do <strong>{$dateStr}</strong>. Po tym terminie dostęp może zostać czasowo zawieszony.</p>"
            . '<p style="margin: 24px 0;">'
            . '<a href="' . e($billingUrl) . '" style="display: inline-block; background: #f59e0b; color: #0f172a; font-weight: bold; text-decoration: none; padding: 12px 22px; border-radius: 8px;">Zaktualizuj kartę i opłać subskrypcję</a>'
            . '</p>'
            . '<p style="font-size: 12px; color: #64748b;">Jeśli przycisk nie działa, skopiuj ten adres do przeglądarki: ' . e($billingUrl) . '</p>'
            . '</div></div>';

        try {
            Mail::html($html, fn ($m) => $m->to($email, $label)->subject($subject));
        } catch (\Throwable $e) {
            // Błąd SMTP nie powinien blokować zapisu webhooka
        }
    }

    /**
     * Pobiera adres e-mail, imię administratora i nazwę lokalu z bazy tenanta.
     */
    private static function getTenantContactData(Tenant $tenant): array
    {
        $data = [
            'email'           => '',
            'admin_name'      => 'Administrator',
            'restaurant_name' => $tenant->company_name ?: (string) $tenant->id,
        ];

        try {
            $tenant->run(function () use (&$data) {
                $admin = \App\Models\User::where('role', 'admin')->first();
                $name  = DB::table('system_settings')
                    ->where('key', 'restaurant_name')
                    ->value('value');

                if ($admin) {
                    $data['email']      = $admin->email;
                    $data['admin_name'] = $admin->name;
                }
                if ($name) {
                    $data['restaurant_name'] = $name;
                }
            });
        } catch (\Throwable $e) {
            Log::warning("Nie udało się odczytać danych kontaktowych tenanta {$tenant->id}: " . $e->getMessage());
        }

        return $data;
    }

    private static function resolveTenantFromStripeObject(object $object): ?Tenant
    {
        $customerId = $object->customer ?? null;
        $subId      = $object->subscription ?? ($object->object === 'subscription' ? $object->id : null);
        $metaTenant = $object->metadata->tenant_id ?? null;

        if ($metaTenant) {
            $t = Tenant::on('mysql')->find($metaTenant);
            if ($t) {
                return $t;
            }
        }

        if ($customerId) {
            $t = Tenant::on('mysql')->where('stripe_customer_id', $customerId)->first();
            if ($t) {
                return $t;
            }
        }

        if ($subId) {
            return Tenant::on('mysql')->where('stripe_subscription_id', $subId)->first();
        }

        return null;
    }
}