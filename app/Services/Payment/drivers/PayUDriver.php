<?php

declare(strict_types=1);

namespace App\Services\Payment\drivers;

use App\Models\Order;
use App\Models\SystemSetting;
use App\Services\Payment\PaymentGatewayInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PayUDriver implements PaymentGatewayInterface
{
    protected string $posId;
    protected string $clientId;
    protected string $clientSecret;
    protected string $secondKey;
    protected string $baseUrl;

    public function __construct()
    {
        $this->posId        = trim((string) SystemSetting::get('payu_pos_id', ''));
        $this->clientId     = trim((string) SystemSetting::get('payu_client_id', ''));
        $this->clientSecret = trim((string) SystemSetting::get('payu_client_secret', ''));
        $this->secondKey    = trim((string) SystemSetting::get('payu_second_key', ''));

        $env = SystemSetting::get('payu_env', 'sandbox');
        $this->baseUrl = $env === 'production'
            ? 'https://secure.payu.com'
            : 'https://secure.snd.payu.com';
    }

    /**
     * Rejestruje zamówienie w API PayU i zwraca link przekierowania do płatności.
     */
    public function purchase(Order $order): string
    {
        if ($this->posId === '' || $this->clientId === '' || $this->clientSecret === '' || $this->secondKey === '') {
            throw new \Exception('Niekompletna konfiguracja bramki PayU w ustawieniach lokalu.');
        }

        try {
            $accessToken = $this->getAccessToken();

            $amountInGrosze = (int) round(((float) $order->total_price) * 100);
            if ($amountInGrosze < 100) {
                throw new \Exception('Minimalna kwota płatności PayU to 1,00 PLN.');
            }

            $restaurantName = SystemSetting::get('restaurant_name', 'Restauracja');

            $continueUrl = !empty($order->tracking_token)
                ? route('order.status', ['token' => $order->tracking_token])
                : route('shop.index');

            // Dane kupującego (wymagane przez PayU dla BLIK / kart / portfeli)
            $fullName = trim((string) ($order->customer_name ?? 'Klient'));
            $nameParts = preg_split('/\s+/', $fullName, 2);
            $firstName = $nameParts[0] ?: 'Klient';
            $lastName  = $nameParts[1] ?? 'Online';

            $buyer = [
                'email'     => filter_var($order->customer_email, FILTER_VALIDATE_EMAIL)
                    ? $order->customer_email
                    : 'zamowienia@' . (request()->getHost() ?: 'ingastro.pl'),
                'phone'     => preg_replace('/[^0-9+]/', '', (string) ($order->customer_phone ?? '')),
                'firstName' => mb_substr($firstName, 0, 60),
                'lastName'  => mb_substr($lastName, 0, 60),
                'language'  => 'pl',
            ];

            $payload = [
                'notifyUrl'     => route('payment.payu.webhook'),
                'continueUrl'   => $continueUrl,
                'customerIp'    => request()->ip() ?: '127.0.0.1',
                'merchantPosId' => $this->posId,
                'description'   => "Zamówienie #{$order->id} - {$restaurantName}",
                'currencyCode'  => 'PLN',
                'totalAmount'   => $amountInGrosze,
                'extOrderId'    => (string) $order->id,
                'buyer'         => $buyer,
                'products'      => [
                    [
                        'name'      => "Zamówienie #{$order->id} ({$restaurantName})",
                        'unitPrice' => $amountInGrosze,
                        'quantity'  => 1,
                    ],
                ],
            ];

            $response = Http::withToken($accessToken)
                ->withOptions(['allow_redirects' => false])
                ->post("{$this->baseUrl}/api/v2_1/orders", $payload);

            if ($response->status() === 302 || $response->successful()) {
                $responseData = $response->json();

                if (empty($responseData['redirectUri'])) {
                    throw new \Exception('Brak adresu redirectUri w odpowiedzi PayU: ' . $response->body());
                }

                $order->update([
                    'transaction_id' => $responseData['orderId'] ?? null,
                ]);

                return $responseData['redirectUri'];
            }

            throw new \Exception('Błąd tworzenia zamówienia PayU: ' . $response->body());
        } catch (\Exception $e) {
            Log::error("PayU Purchase Exception [Order #{$order->id}]: " . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Punkt końcowy HTTP dla powiadomień PayU.
     * Zwraca 200 OK dla każdego poprawnie podpisanego powiadomienia.
     */
    public function webhook(Request $request): JsonResponse
    {
        $verified = $this->verify($request);

        return response()->json(
            ['status' => $verified ? 'OK' : 'INVALID_SIGNATURE'],
            $verified ? 200 : 400
        );
    }

    /**
     * Weryfikuje podpis MD5 i aktualizuje stan zamówienia w bazie tenanta.
     */
    public function verify(Request $request): bool
    {
        $signatureHeader = $request->header('OpenPayU-Signature');
        if (!$signatureHeader) {
            Log::warning('PayU Webhook: Brak nagłówka OpenPayU-Signature.');
            return false;
        }

        parse_str(str_replace(';', '&', $signatureHeader), $signatureArgs);
        $payuSignature = (string) ($signatureArgs['signature'] ?? '');

        $expectedSignature = md5($request->getContent() . $this->secondKey);

        if ($payuSignature === '' || !hash_equals($expectedSignature, $payuSignature)) {
            Log::critical('ALERT: Nieprawidłowy podpis cyfrowy webhooka PayU!', [
                'tenant_id' => function_exists('tenant') ? tenant('id') : null,
            ]);
            return false;
        }

        $notification = $request->all();
        if (!isset($notification['order'])) {
            return true;
        }

        $extOrderId = $notification['order']['extOrderId'] ?? null;
        $payuStatus = $notification['order']['status'] ?? null;
        $payuOrderId = $notification['order']['orderId'] ?? null;

        $order = $extOrderId ? Order::find($extOrderId) : null;
        if (!$order) {
            Log::warning("PayU Webhook: Nie znaleziono zamówienia extOrderId={$extOrderId}");
            return true;
        }

        if ($payuStatus === 'COMPLETED') {
            if ($order->payment_status !== 'opłacone') {
                $updateData = [
                    'payment_status' => 'opłacone',
                    'transaction_id' => $payuOrderId ?: $order->transaction_id,
                ];

                // Jeśli zamówienie czekało na opłacenie przed wejściem na kuchnię, przełączamy na 'nowe'
                if (in_array($order->status, ['oczekujące', 'oczekujące_na_płatność', 'pending_payment'], true)) {
                    $updateData['status'] = 'nowe';
                }

                $order->update($updateData);

                // Powiadomienie KDS / POS i kolejki realizacji
                if (class_exists(\App\Events\OrderCreatedEvent::class)) {
                    event(new \App\Events\OrderCreatedEvent($order));
                }
                if (class_exists(\App\Events\OrderPlaced::class)) {
                    broadcast(new \App\Events\OrderPlaced($order))->toOthers();
                }
                if (class_exists(\App\Jobs\ProcessOrderJob::class)) {
                    \App\Jobs\ProcessOrderJob::dispatch($order);
                }
                if (class_exists(\App\Jobs\PrintKitchenTicketJob::class)) {
                    \App\Jobs\PrintKitchenTicketJob::dispatch($order);
                }

                Log::info("PayU: Zamówienie #{$order->id} zostało pomyślnie opłacone online.");
            }
        } elseif ($payuStatus === 'CANCELED') {
            if ($order->payment_status !== 'opłacone') {
                $order->update([
                    'payment_status' => 'anulowane',
                ]);
                Log::info("PayU: Płatność dla zamówienia #{$order->id} została anulowana przez klienta lub wygasła.");
            }
        }

        return true;
    }

    /**
     * Pobiera i buforuje tymczasowy token dostępowy OAuth2 z serwerów PayU.
     */
    protected function getAccessToken(): string
    {
        $cacheKey = 'payu_oauth_token_' . md5($this->baseUrl . '|' . $this->clientId);

        if (Cache::has($cacheKey)) {
            return (string) Cache::get($cacheKey);
        }

        $response = Http::asForm()->post("{$this->baseUrl}/pl/standard/oauth/authorize", [
            'grant_type'    => 'client_credentials',
            'client_id'     => $this->clientId,
            'client_secret' => $this->clientSecret,
        ]);

        if ($response->successful() && !empty($response->json()['access_token'])) {
            $data = $response->json();
            $token = (string) $data['access_token'];
            $ttl = max(60, ((int) ($data['expires_in'] ?? 3600)) - 120);

            Cache::put($cacheKey, $token, now()->addSeconds($ttl));

            return $token;
        }

        throw new \Exception('Nie udało się pobrać tokenu autoryzacji OAuth z PayU: ' . $response->body());
    }
}