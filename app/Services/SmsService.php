<?php

namespace App\Services;

use App\Models\SystemSetting;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SmsService
{
    /**
     * Wysyła wiadomość SMS przy użyciu konfiguracji zapisanej w ustawieniach lokalu.
     */
    public function send(string $toPhone, string $message): bool
    {
        $driver   = (string) SystemSetting::get('sms_driver', 'log');
        $apiToken = (string) SystemSetting::get('sms_api_token', '');
        $apiSecret = (string) SystemSetting::get('sms_api_secret', '');
        $sender   = trim((string) SystemSetting::get('sms_sender_name', ''));

        if ($driver === 'disabled') {
            throw new Exception('Wysyłka wiadomości SMS jest wyłączona w ustawieniach lokalu.');
        }

        if ($driver === 'log') {
            Log::info("[SMS TEST / LOG] Do: {$toPhone} | Nadawca: " . ($sender ?: 'domyślny') . " | Treść: {$message}");
            return true;
        }

        if ($driver === 'smsapi') {
            if ($apiToken === '') {
                throw new Exception('Brak tokenu API SMSAPI.pl w ustawieniach lokalu.');
            }

            $payload = [
                'to'      => ltrim($toPhone, '+'),
                'message' => $message,
                'format'  => 'json',
            ];

            if ($sender !== '') {
                $payload['from'] = $sender;
            }

            $response = Http::withToken($apiToken)
                ->asForm()
                ->timeout(10)
                ->post('https://api.smsapi.pl/sms.do', $payload);

            $data = $response->json();

            if (!$response->successful() || isset($data['error'])) {
                $errorMsg = $data['message'] ?? $response->body();
                Log::error("SMSAPI Error [{$toPhone}]: {$errorMsg}");
                throw new Exception('Błąd operatora SMSAPI: ' . $errorMsg);
            }

            return true;
        }

        if ($driver === 'smslabs') {
            if ($apiToken === '' || $apiSecret === '') {
                throw new Exception('Brak klucza App Key lub Secret Key dla SMSLabs w ustawieniach lokalu.');
            }

            $payload = [
                'flash'        => false,
                'expiration'   => 0,
                'phone_number' => $toPhone,
                'message'      => $message,
            ];

            if ($sender !== '') {
                $payload['sender_id'] = $sender;
            }

            $response = Http::withBasicAuth($apiToken, $apiSecret)
                ->timeout(10)
                ->put('https://api.smslabs.net.pl/apiSms/sendSms', $payload);

            if (!$response->successful()) {
                Log::error("SMSLabs Error [{$toPhone}]: " . $response->body());
                throw new Exception('Błąd operatora SMSLabs: ' . $response->body());
            }

            return true;
        }

        throw new Exception("Nieobsługiwany dostawca SMS: {$driver}");
    }
}