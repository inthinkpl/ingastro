<?php

namespace App\Services\Payment\drivers;

use App\Models\Order;
use App\Models\SystemSetting;
use App\Services\Payment\PaymentGatewayInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
        // Pobieramy klucze konfiguracyjne z tabeli ustawień systemowych lokalu
        $this->posId        = (string) SystemSetting::get('payu_pos_id', '');
        $this->clientId     = (string) SystemSetting::get('payu_client_id', '');
        $this->clientSecret = (string) SystemSetting::get('payu_client_secret', '');
        $this->secondKey    = (string) SystemSetting::get('payu_second_key', '');

        // Dynamiczne przełączanie między środowiskiem testowym (Sandbox) a produkcją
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
        try {
            // 1. Autoryzacja i pobranie tokena Access Token z PayU
            $accessToken = $this->getAccessToken();

            // 2. Przygotowanie danych zamówienia (PayU wymaga kwot w groszach)
            $amountInGrosze = (int) round($order->total_price * 100);
            $restaurantName = SystemSetting::get('restaurant_name', 'restauracji');

            $payload = [
                'notifyUrl'     => route('payment.payu.webhook'),
                'continueUrl'   => route('shop.index'),
                'customerIp'    => request()->ip() ?? '127.0.0.1',
                'merchantPosId' => $this->posId,
                'description'   => "Zamówienie #{$order->id} - {$restaurantName}",
                'currencyCode'  => 'PLN',
                'totalAmount'   => $amountInGrosze,
                'extOrderId'    => (string) $order->id,
                'products'      => [
                    [
                        'name'      => "Pozycje z zamówienia #{$order->id}",
                        'unitPrice' => $amountInGrosze,
                        'quantity'  => 1,
                    ],
                ],
            ];

            // 3. Wysłanie zapytania POST tworzącego zamówienie w PayU
            $response = Http::withToken($accessToken)
                ->withOptions(['allow_redirects' => false])
                ->post("{$this->baseUrl}/api/v2_1/orders", $payload);

            // PayU przy sukcesie zwraca kod 302 i obiekt JSON z redirectUri
            if ($response->status() === 302 || $response->successful()) {
                $responseData = $response->json();

                if (empty($responseData['redirectUri'])) {
                    throw new \Exception('Brak adresu redirectUri w odpowiedzi PayU: ' . $response->body());
                }

                // Zapisujemy oficjalny identyfikator transakcji PayU w bazie danych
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
     * Punkt końcowy HTTP dla powiadomień PayU (zwraca 200 OK po poprawnym przetworzeniu).
     */
    public function webhook(Request $request): JsonResponse
    {
        $verified = $this->verify($request);

        return response()->json(
            ['status' => $verified ? 'OK' : 'IGNORED'],
            $verified ? 200 : 400
        );
    }

    /**
     * Weryfikuje asynchroniczny webhook (powiadomienie) przysłany przez serwer PayU.
     */
    public function verify(Request $request): bool
    {
        // 1. Walidacja podpisu cyfrowego (OpenPayU-Signature)
        $signatureHeader = $request->header('OpenPayU-Signature');
        if (!$signatureHeader) {
            Log::warning('PayU Webhook: Brak nagłówka podpisu cyfrowego.');
            return false;
        }

        // Wyciągamy sygnaturę MD5 z nagłówka (np. signature=123456...;algorithm=MD5)
        parse_str(str_replace(';', '&', $signatureHeader), $signatureArgs);
        $payuSignature = (string) ($signatureArgs['signature'] ?? '');

        // Obliczamy własną sygnaturę na podstawie surowego body i klucza SecondKey z bazy danych
        $expectedSignature = md5($request->getContent() . $this->secondKey);

        if ($payuSignature === '' || !hash_equals($expectedSignature, $payuSignature)) {
            Log::critical('ALERT: Próba sfałszowania płatności PayU! Sygnatury się nie zgadzają.');
            return false;
        }

        // 2. Przetwarzanie statusu transakcji
        $notification = $request->all();
        if (isset($notification['order'])) {
            $extOrderId = $notification['order']['extOrderId'] ?? null;
            $payuStatus = $notification['order']['status'] ?? null;

            $order = $extOrderId ? Order::find($extOrderId) : null;
            if ($order && $payuStatus === 'COMPLETED') {
                if ($order->payment_status !== 'opłacone') {
                    // Księgujemy wpłatę w bazie danych
                    $order->update([
                        'payment_status' => 'opłacone',
                    ]);

                    // Budzimy monitor kucharza (KDS) przez WebSocket
                    event(new \App\Events\OrderCreatedEvent($order));

                    Log::info("PayU: Zamówienie #{$order->id} zostało pomyślnie opłacone online.");
                }

                return true;
            }
        }

        return false;
    }

    /**
     * Pobiera tymczasowy token dostępowy OAuth2 z serwerów PayU.
     */
    protected function getAccessToken(): string
    {
        $response = Http::asForm()->post("{$this->baseUrl}/pl/standard/oauth/authorize", [
            'grant_type'    => 'client_credentials',
            'client_id'     => $this->clientId,
            'client_secret' => $this->clientSecret,
        ]);

        if ($response->successful() && !empty($response->json()['access_token'])) {
            return $response->json()['access_token'];
        }

        throw new \Exception('Nie udało się pobrać tokenu autoryzacji OAuth z PayU: ' . $response->body());
    }
}