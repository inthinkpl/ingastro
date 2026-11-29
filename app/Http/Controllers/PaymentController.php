<?php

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

        try {
            $gateway = PaymentFactory::make($order->payment_method);
            $redirectUrl = $gateway->purchase($order);

            return response()->json(['redirect_url' => $redirectUrl]);
        } catch (\Exception $e) {
            Log::error('Błąd procesowania płatności: ' . $e->getMessage());
            return response()->json(['error' => 'Błąd bramki płatniczej: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Symulacja płatności jest wyłączona na produkcji.
     */
    public function simulationView(Order $order)
    {
        abort(404, 'Moduł symulacji płatności jest wyłączony.');
    }

    /**
     * Symulacja płatności jest wyłączona na produkcji.
     */
    public function simulationConfirm(Order $order)
    {
        abort(404, 'Moduł symulacji płatności jest wyłączony.');
    }

    public function webhook(Request $request)
    {
        Log::info('Odebrano webhook płatności online:', $request->all());

        $orderId = $request->input('orderId') ?? $request->input('extOrderId');
        $order = Order::find($orderId);

        if (!$order) {
            return response()->json(['error' => 'Zamówienie nie istnieje'], 404);
        }

        $status = $request->input('status');

        if ($status === 'COMPLETED' || $request->input('payment_status') === 'SUCCESS') {
            if ($order->payment_status !== 'opłacone') {
                $this->activatePaidOrder($order);
            }
        }

        return response()->json(['status' => 'ok']);
    }

    private function activatePaidOrder(Order $order): void
    {
        $order->update([
            'payment_status' => 'opłacone',
            'status'         => 'nowe'
        ]);

        if (class_exists('\App\Events\OrderPlaced')) {
            broadcast(new \App\Events\OrderPlaced($order))->toOthers();
        }

        if (class_exists('\App\Jobs\ProcessOrderJob')) {
            \App\Jobs\ProcessOrderJob::dispatch($order);
        }

        if (class_exists('\App\Jobs\PrintKitchenTicketJob')) {
            \App\Jobs\PrintKitchenTicketJob::dispatch($order);
        }
    }
}