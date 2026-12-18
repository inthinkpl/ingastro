<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Central\CentralSubscriptionController;
use App\Models\SystemModule;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Stripe\Checkout\Session as StripeSession;
use Stripe\Stripe;

class SubscriptionController extends Controller
{
    /**
     * Obsługa tradycyjnego przekierowania GET z adresu /subscription/checkout/{planId}
     */
    public function checkout(Request $request, $planId)
    {
        $request->merge(['plan_id' => $planId]);

        $response = app(CentralSubscriptionController::class)->checkoutStripe($request);

        if ($response instanceof \Illuminate\Http\JsonResponse) {
            $data = $response->getData(true);
            if (!empty($data['url'])) {
                return redirect()->away($data['url']);
            }
        }

        return back()->with('error', 'Nie udało się wygenerować sesji płatności Stripe.');
    }

    /**
     * Dedykowana strona potwierdzenia zakupu po powrocie ze Stripe Checkout.
     */
    public function success(Request $request)
    {
        $tenant    = tenant();
        $sessionId = (string) $request->query('session_id', '');

        $summary = [
            'session_id'       => $sessionId,
            'payment_status'   => 'paid',
            'is_trial'         => false,
            'trial_ends_at'    => null,
            'valid_until'      => null,
            'amount_paid'      => 0.0,
            'amount_recurring' => 0.0,
            'currency'         => 'PLN',
            'customer_email'   => $request->user()?->email ?? '',
            'modules'          => [],
            'verified'         => false,
        ];

        $stripeSecret = (string) config('services.stripe.secret');

        if ($tenant && $sessionId !== '' && str_starts_with($stripeSecret, 'sk_')) {
            try {
                Stripe::setApiKey($stripeSecret);

                $session = StripeSession::retrieve([
                    'id'     => $sessionId,
                    'expand' => ['subscription', 'line_items'],
                ]);

                // Weryfikacja, czy sesja należy do bieżącego lokalu
                $metaTenantId = (string) ($session->metadata->tenant_id ?? '');
                if ($metaTenantId === '' || $metaTenantId === (string) $tenant->id) {
                    $summary['verified']       = true;
                    $summary['payment_status'] = (string) ($session->payment_status ?? 'paid');
                    $summary['currency']       = strtoupper((string) ($session->currency ?? 'pln'));
                    $summary['amount_paid']    = round(((int) ($session->amount_total ?? 0)) / 100, 2);
                    $summary['customer_email'] = $session->customer_details->email ?? $summary['customer_email'];

                    // Odczyt wykupionych modułów z metadanych sesji
                    $rawModules = $session->metadata->modules ?? null;
                    $moduleKeys = is_string($rawModules)
                        ? (json_decode($rawModules, true) ?? [])
                        : (array) ($rawModules ?? []);

                    if (!empty($moduleKeys)) {
                        $modules = SystemModule::on('mysql')
                            ->whereIn('key', $moduleKeys)
                            ->get(['key', 'name', 'description', 'price_monthly']);

                        $summary['modules'] = $modules->map(fn ($m) => [
                            'key'           => $m->key,
                            'name'          => $m->name,
                            'description'   => $m->description,
                            'price_monthly' => (float) $m->price_monthly,
                        ])->values()->toArray();

                        $summary['amount_recurring'] = round((float) $modules->sum('price_monthly'), 2);
                    }

                    // Fallback: jeśli brak metadanych modułów, użyj line_items ze Stripe
                    if (empty($summary['modules']) && isset($session->line_items->data)) {
                        $items = [];
                        $recurringSum = 0.0;
                        foreach ($session->line_items->data as $item) {
                            $price = round(((int) ($item->amount_total ?? 0)) / 100, 2);
                            $items[] = [
                                'key'           => (string) ($item->id ?? uniqid()),
                                'name'          => (string) ($item->description ?? 'Moduł InGastro'),
                                'description'   => null,
                                'price_monthly' => $price,
                            ];
                            $recurringSum += $price;
                        }
                        $summary['modules']          = $items;
                        $summary['amount_recurring'] = round($recurringSum, 2);
                    }

                    // Odczyt daty ważności / okresu próbnego z obiektu Subscription
                    $sub = $session->subscription ?? null;
                    if (is_object($sub)) {
                        if (($sub->status ?? '') === 'trialing') {
                            $summary['is_trial'] = true;
                            if (!empty($sub->trial_end)) {
                                $summary['trial_ends_at'] = Carbon::createFromTimestamp($sub->trial_end)->format('d.m.Y');
                            }
                        }

                        if (!empty($sub->current_period_end)) {
                            $summary['valid_until'] = Carbon::createFromTimestamp($sub->current_period_end)->format('d.m.Y');
                        }
                    }

                    // Aktualizacja statusu w bazie lokalnej na wypadek opóźnienia webhooka
                    if (in_array($session->payment_status, ['paid', 'no_payment_required'], true)) {
                        $updateData = [
                            'archived_at'         => null,
                            'subscription_status' => $summary['is_trial'] ? 'trial' : 'active',
                        ];

                        if (!empty($moduleKeys)) {
                            $updateData['enabled_features'] = array_values(array_unique($moduleKeys));
                        }

                        if (is_object($sub) && !empty($sub->current_period_end)) {
                            $updateData['subscription_ends_at'] = Carbon::createFromTimestamp($sub->current_period_end);
                        }

                        $tenant->update($updateData);
                    }
                }
            } catch (\Throwable $e) {
                Log::warning("Nie udało się pobrać sesji Stripe Checkout ({$sessionId}): " . $e->getMessage());
            }
        }

        // Fallback daty i modułów z rekordu tenanta (jeśli użytkownik odświeżył stronę bez session_id)
        if ($tenant && !$summary['verified']) {
            $keys = (array) ($tenant->enabled_features ?? []);
            if (!empty($keys)) {
                $modules = SystemModule::on('mysql')
                    ->whereIn('key', $keys)
                    ->get(['key', 'name', 'description', 'price_monthly']);

                $summary['modules'] = $modules->map(fn ($m) => [
                    'key'           => $m->key,
                    'name'          => $m->name,
                    'description'   => $m->description,
                    'price_monthly' => (float) $m->price_monthly,
                ])->values()->toArray();

                $summary['amount_recurring'] = round((float) $modules->sum('price_monthly'), 2);
            }

            if ($tenant->subscription_ends_at) {
                $summary['valid_until'] = Carbon::parse($tenant->subscription_ends_at)->format('d.m.Y');
            }
        }

        return Inertia::render('Subscription/Success', [
            'summary'        => $summary,
            'restaurantName' => $tenant?->company_name ?: ($tenant?->id ?? 'Twój lokal'),
        ]);
    }
}