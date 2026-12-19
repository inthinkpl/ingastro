<?php

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Models\SystemModule;
use App\Models\SystemSetting;
use App\Models\Tenant;
use App\Services\InvoiceService;
use App\Services\SaaSMailer;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CentralSubscriptionController extends Controller
{
    /**
     * Inicjalizacja płatności Stripe Checkout dla skomponowanego zestawu modułów
     */
    public function checkoutStripe(Request $request)
    {
        $validModuleKeys = SystemModule::on('mysql')
            ->where('is_active', true)
            ->pluck('key')
            ->toArray();

        $request->validate([
            'modules'   => 'required|array|min:1',
            'modules.*' => 'required|string',
        ]);

        // Odfiltrowanie ewentualnych legacy kluczy (np. ecommerce, online_orders, inventory, promotions)
        $selectedKeys = array_values(array_unique(array_intersect(
            $request->input('modules', []),
            $validModuleKeys
        )));

        if (empty($selectedKeys)) {
            return response()->json([
                'message' => 'Nie wybrano żadnego aktywnego modułu dostępnego do płatności.'
            ], 422);
        }

        // 🛡️ Weryfikacja zależności: QR Ordering wymaga aktywnego modułu Sklep Online (shop)
        if (in_array('qr_ordering', $selectedKeys, true) && !in_array('shop', $selectedKeys, true)) {
            return response()->json([
                'message' => 'Moduł „Zamawianie przy stoliku (QR Menu)” wymaga jednoczesnego aktywowania modułu Sklep Online (E-Commerce).'
            ], 422);
        }

        $stripeSecret = config('services.stripe.secret');

        // 🛡️ Weryfikacja poprawności klucza Stripe Secret w konfiguracji przed połączeniem
        if (empty($stripeSecret) || !str_starts_with($stripeSecret, 'sk_')) {
            Log::error('Błąd Stripe API: Nieprawidłowy lub brakujący STRIPE_SECRET w pliku .env');
            return response()->json([
                'message' => 'Błąd konfiguracji płatności: Klucz Stripe Secret Key jest nieprawidłowy lub nie został załadowany z pliku .env.'
            ], 500);
        }

        $tenant = tenant();

        // 🛡️ Pobranie wybranych aktywnych modułów z bazy centralnej (mysql)
        $selectedModules = SystemModule::on('mysql')
            ->whereIn('key', $selectedKeys)
            ->where('is_active', true)
            ->get();

        if ($selectedModules->isEmpty()) {
            return response()->json([
                'message' => 'Nie znaleziono aktywnych modułów wybranych do płatności.'
            ], 400);
        }

        // Wyliczenie pozostałych dni okresu próbnego (do doliczenia po natychmiastowej płatności)
        $remainingTrialDays = 0;
        if ($tenant->subscription_status === 'trial' && $tenant->subscription_ends_at) {
            $trialEndsAt = Carbon::parse($tenant->subscription_ends_at);
            if ($trialEndsAt->isFuture()) {
                $remainingTrialDays = (int) now()->diffInDays($trialEndsAt);
            }
        }

        \Stripe\Stripe::setApiKey($stripeSecret);

        try {
            // Tworzenie lub pobranie ID klienta w Stripe
            if (!$tenant->stripe_customer_id) {
                $restaurantName = class_exists(SystemSetting::class)
                    ? SystemSetting::get('restaurant_name', $tenant->id)
                    : $tenant->id;

                $customer = \Stripe\Customer::create([
                    'email'    => $request->user()?->email ?? 'admin@' . $tenant->id . '.com',
                    'name'     => $restaurantName,
                    'metadata' => ['tenant_id' => $tenant->id],
                ]);

                // Aktualizacja identyfikatora Stripe w bazie centralnej
                Tenant::on('mysql')->where('id', $tenant->id)->update([
                    'stripe_customer_id' => $customer->id
                ]);
                $tenant->stripe_customer_id = $customer->id;
            }

            // Tworzenie pozycji (line_items) dla każdego wybranego modułu
            $lineItems = [];
            foreach ($selectedModules as $module) {
                $lineItems[] = [
                    'price_data' => [
                        'currency'     => 'pln',
                        'product_data' => [
                            'name'        => 'Moduł InGastro: ' . $module->name,
                            'description' => $module->description,
                        ],
                        'unit_amount'  => (int) (round($module->price_monthly, 2) * 100),
                        'recurring'    => ['interval' => 'month'],
                    ],
                    'quantity'   => 1,
                ];
            }

            $moduleKeysJson = json_encode($selectedModules->pluck('key')->toArray());

            // Utworzenie sesji Checkout w Stripe — płatność pobierana OD RAZU (bez trial_period_days)
            $session = \Stripe\Checkout\Session::create([
                'customer'             => $tenant->stripe_customer_id,
                'payment_method_types' => ['card'],
                'line_items'           => $lineItems,
                'mode'                 => 'subscription',
                'subscription_data'    => [
                    'metadata' => [
                        'tenant_id'            => $tenant->id,
                        'modules'              => $moduleKeysJson,
                        'remaining_trial_days' => $remainingTrialDays,
                    ],
                ],
                'success_url'          => route('subscription.success') . '?session_id={CHECKOUT_SESSION_ID}',
                'cancel_url'           => route('admin.settings.edit', ['tab' => 'subscription', 'subscription' => 'cancel']),
                'metadata'             => [
                    'tenant_id'            => $tenant->id,
                    'modules'              => $moduleKeysJson,
                    'remaining_trial_days' => $remainingTrialDays,
                ],
            ]);

            return response()->json(['url' => $session->url]);

        } catch (\Stripe\Exception\ApiErrorException $e) {
            Log::error('Stripe API Error: ' . $e->getMessage());
            return response()->json([
                'message' => 'Błąd Stripe API: ' . $e->getMessage()
            ], 400);
        } catch (\Throwable $e) {
            Log::error('Inicjalizacja Checkout Błąd: ' . $e->getMessage());
            return response()->json([
                'message' => 'Wystąpił błąd podczas generowania sesji płatności: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Webhook odbierający zdarzenia płatności od Stripe
     */
    public function handleStripeWebhook(Request $request)
    {
        $payload = $request->getContent();
        $sigHeader = $request->header('Stripe-Signature');
        $endpointSecret = config('services.stripe.webhook_secret');

        try {
            $event = \Stripe\Webhook::constructEvent($payload, $sigHeader, $endpointSecret);
        } catch (\Exception $e) {
            Log::error('Stripe Webhook Error: ' . $e->getMessage());
            return response()->json(['error' => $e->getMessage()], 400);
        }

        switch ($event->type) {
            case 'checkout.session.completed':
                $session    = $event->data->object;
                $tenantId   = $session->metadata->tenant_id ?? null;
                $rawModules = $session->metadata->modules ?? null;

                if ($tenantId) {
                    $tenant = Tenant::on('mysql')->find($tenantId);
                    if ($tenant) {
                        $decodedModules = is_string($rawModules)
                            ? (json_decode($rawModules, true) ?? [])
                            : (array) ($rawModules ?? []);

                        // Jeśli lokal ma jeszcze niewykorzystane dni (np. trial), doliczamy 30 dni do tej daty
                        $remainingDays = (int) ($session->metadata->remaining_trial_days ?? 0);
                        $newEndsAt = $remainingDays > 0
                            ? now()->addDays($remainingDays + 30)
                            : $this->calculateExtendedEndDate($tenant);

                        $tenantData = [
                            'subscription_status'    => 'active',
                            'archived_at'            => null,
                            'subscription_ends_at'   => $newEndsAt,
                            'stripe_subscription_id' => $session->subscription,
                        ];

                        if (!empty($decodedModules)) {
                            $tenantData['enabled_features'] = array_values($decodedModules);
                        }

                        $tenant->update($tenantData);

                        // Powiadomienie o zmianie/aktywacji pakietu modułów (A la Carte)
                        $contact = $this->getTenantContactData($tenant);
                        if (!empty($contact['email'])) {
                            $activeKeys = !empty($decodedModules)
                                ? $decodedModules
                                : (array) ($tenant->enabled_features ?? ['pos']);

                            $activeModulesCollection = SystemModule::on('mysql')
                                ->whereIn('key', $activeKeys)
                                ->get();

                            $moduleNames = $activeModulesCollection->pluck('name')->implode(', ');
                            $mrrAmount   = $activeModulesCollection->sum('price_monthly');

                            SaaSMailer::send('subscription_updated', $contact['email'], [
                                'admin_name'      => $contact['admin_name'],
                                'restaurant_name' => $contact['restaurant_name'],
                                'active_modules'  => $moduleNames ?: implode(', ', $activeKeys),
                                'mrr_amount'      => number_format((float) $mrrAmount, 2, ',', ' ') . ' PLN',
                            ]);
                        }
                    }
                }
                break;

            case 'customer.subscription.updated':
                $subscription = $event->data->object;
                $tenant = Tenant::on('mysql')->where('stripe_subscription_id', $subscription->id)->first();

                if ($tenant) {
                    $newStatus = $subscription->status === 'active' ? 'active' : $subscription->status;
                    $updateData = [
                        'subscription_status'  => $newStatus,
                        'subscription_ends_at' => Carbon::createFromTimestamp($subscription->current_period_end),
                    ];

                    if ($newStatus === 'active') {
                        $updateData['archived_at'] = null;
                    }

                    $tenant->update($updateData);
                }
                break;

            case 'invoice.payment_succeeded':
                $invoice = $event->data->object;
                $customerId = $invoice->customer;

                $tenant = Tenant::on('mysql')->where('stripe_customer_id', $customerId)->first();

                if ($tenant) {
                    $tenant->update([
                        'subscription_status'  => 'active',
                        'archived_at'          => null,
                        'subscription_ends_at' => $this->calculateExtendedEndDate($tenant),
                    ]);

                    // Wygenerowanie faktury VAT PDF i wysyłka do właściciela lokalu
                    $contact = $this->getTenantContactData($tenant);
                    if (!empty($contact['email']) && class_exists(InvoiceService::class)) {
                        try {
                            $result = InvoiceService::createInvoiceForTenant(
                                $tenant,
                                'Abonament InGastro (Stripe)'
                            );

                            SaaSMailer::send('invoice_generated', $contact['email'], [
                                'admin_name'      => $contact['admin_name'],
                                'restaurant_name' => $contact['restaurant_name'],
                                'company_name'    => $tenant->company_name ?: $contact['restaurant_name'],
                                'nip'             => $tenant->nip ?? '',
                                'invoice_number'  => $result['invoice']->number,
                                'invoice_amount'  => number_format($result['invoice']->amount_gross, 2, ',', ' ') . ' PLN',
                            ], [$result['pdf_path']]);
                        } catch (\Throwable $e) {
                            Log::error("Błąd generowania/wysyłki faktury dla tenanta {$tenant->id}: " . $e->getMessage());
                        }
                    }
                }
                break;

            case 'invoice.payment_failed':
            case 'customer.subscription.deleted':
                $invoiceOrSub = $event->data->object;
                $customerId   = $invoiceOrSub->customer;

                $tenant = Tenant::on('mysql')->where('stripe_customer_id', $customerId)->first();
                if ($tenant) {
                    $tenant->update(['subscription_status' => 'expired']);
                }
                break;
        }

        return response()->json(['status' => 'success']);
    }

    /**
     * Oblicza nową datę ważności: zachowuje pozostałe dni (np. trial) i dolicza 30 opłaconych dni.
     */
    private function calculateExtendedEndDate(Tenant $tenant): Carbon
    {
        $baseDate = ($tenant->subscription_ends_at && Carbon::parse($tenant->subscription_ends_at)->isFuture())
            ? Carbon::parse($tenant->subscription_ends_at)
            : now();

        return $baseDate->copy()->addDays(30);
    }

    /**
     * Pobiera adres e-mail, imię administratora oraz nazwę lokalu z bazy tenanta
     */
    private function getTenantContactData(Tenant $tenant): array
    {
        $data = [
            'email'           => '',
            'admin_name'      => 'Administrator',
            'restaurant_name' => $tenant->id,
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
}