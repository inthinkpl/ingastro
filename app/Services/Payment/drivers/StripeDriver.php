<?php

namespace App\Services\Payment\drivers;

use App\Events\OrderCreatedEvent;
use App\Models\Order;
use App\Models\SystemSetting;
use App\Services\Payment\PaymentGatewayInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Stripe\Checkout\Session;
use Stripe\Stripe;
use Stripe\Webhook;

class StripeDriver implements PaymentGatewayInterface
{
    protected string $secretKey;
    protected string $webhookSecret;

    public function __construct()
    {
        $this->secretKey     = (string) SystemSetting::get('stripe_secret_key', '');
        $this->webhookSecret = (string) SystemSetting::get('stripe_webhook_secret', '');
    }

    /**
     * Tworzy sesję płatności Stripe Checkout dla zamówienia klienta i zwraca URL bramki.
     */
    public function purchase(Order $order): string
    {
        if (empty($this->secretKey)) {
            throw new \Exception('Brak klucza Stripe Secret Key w ustawieniach płatności lokalu.');
        }

        try {
            Stripe::setApiKey($this->secretKey);

            $amountInGrosze = (int) round($order->total_price * 100);
            $restaurantName = SystemSetting::get('restaurant_name', 'InGastro');
            $successUrl = $order->tracking_token
                ? route('order.status', ['token' => $order->tracking_token])
                : route('shop.index');

            $session = Session::create([
                'payment_method_types' => ['card', 'blik', 'p24'],
                'mode'                 => 'payment',
                'line_items'           => [[
                    'price_data' => [
                        'currency'     => 'pln',
                        'product_data' => [
                            'name' => "Zamówienie #{$order->id} - {$restaurantName}",
                        ],
                        'unit_amount'  => $amountInGrosze,
                    ],
                    'quantity'   => 1,
                ]],
                'metadata'             => [
                    'order_id'  => (string) $order->id,
                    'tenant_id' => (string) (tenant('id') ?? ''),
                ],
                'success_url'          => $successUrl,
                'cancel_url'           => route('shop.index'),
            ]);

            $order->update([
                'transaction_id' => $session->id,
            ]);

            return $session->url;
        } catch (\Throwable $e) {
            Log::error("Stripe Purchase Exception [Order #{$order->id}]: " . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Weryfikuje podpis webhooka Stripe (checkout.session.completed) i księguje wpłatę.
     */
    public function verify(Request $request): bool
    {
        $payload   = $request->getContent();
        $sigHeader = $request->header('Stripe-Signature');

        if (empty($this->webhookSecret) || !$sigHeader) {
            Log::warning('Stripe Tenant Webhook: Brak klucza stripe_webhook_secret lub nagłówka Stripe-Signature.');
            return false;
        }

        try {
            $event = Webhook::constructEvent($payload, $sigHeader, $this->webhookSecret);
        } catch (\Throwable $e) {
            Log::critical('ALERT: Nieprawidłowy podpis webhooka Stripe lokalu: ' . $e->getMessage());
            return false;
        }

        if ($event->type === 'checkout.session.completed') {
            $session = $event->data->object;
            $orderId = $session->metadata->order_id ?? null;

            $order = $orderId ? Order::find($orderId) : null;
            if ($order && ($session->payment_status ?? '') === 'paid') {
                if ($order->payment_status !== 'opłacone') {
                    $order->update([
                        'payment_status' => 'opłacone',
                    ]);

                    event(new OrderCreatedEvent($order));
                    Log::info("Stripe: Zamówienie #{$order->id} zostało pomyślnie opłacone online.");
                }

                return true;
            }
        }

        return false;
    }
}