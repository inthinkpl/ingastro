<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\SystemSetting;
use App\Services\Payment\PaymentFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PaymentController extends Controller
{
    public function process(Order $order)
    {
        $onlineEnabled = filter_var(SystemSetting::get('online_payments_enabled', '0'), FILTER_VALIDATE_BOOLEAN);

        if (!$onlineEnabled) {
            return response()->json([
                'error' => 'Płatności online są wyłączone dla tego lokalu. Wybierz płatność przy odbiorze.'
            ], 422);
        }

        if ($order->payment_status === 'opłacone') {
            return response()->json([
                'redirect_url' => !empty($order->tracking_token)
                    ? route('order.status', ['token' => $order->tracking_token])
                    : route('shop.index'),
            ]);
        }

        try {
            $gateway = PaymentFactory::make($order->payment_method);
            $redirectUrl = $gateway->purchase($order);

            return response()->json(['redirect_url' => $redirectUrl]);
        } catch (\Exception $e) {
            Log::error('Błąd procesowania płatności: ' . $e->getMessage());
            return response()->json(['error' => 'Błąd bramki płatniczej: ' . $e->getMessage()], 500);
        }
    }

    public function simulationView(Order $order)
    {
        abort(404, 'Moduł symulacji płatności jest wyłączony.');
    }

    public function simulationConfirm(Order $order)
    {
        abort(404, 'Moduł symulacji płatności jest wyłączony.');
    }

    public function webhook(Request $request)
    {
        // Przekierowujemy obsługę PayU do zweryfikowanego kryptograficznie PayUDrivera
        return app(\App\Services\Payment\drivers\PayUDriver::class)->webhook($request);
    }
}