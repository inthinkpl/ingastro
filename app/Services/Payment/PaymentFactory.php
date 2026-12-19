<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Models\SystemSetting;
use Exception;

class PaymentFactory
{
    public static function make(?string $requestedDriver = null): PaymentGatewayInterface
    {
        $driver = SystemSetting::get('payment_gateway', 'payu');

        return match ($driver) {
            'payu'       => new drivers\PayUDriver(),
            'stripe'     => new drivers\StripeDriver(),
            'simulation' => new drivers\SimulationDriver(),
            default      => throw new Exception("Niewspierany sterownik płatności: {$driver}"),
        };
    }
}