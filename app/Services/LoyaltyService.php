<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\LoyaltySetting;
use App\Models\LoyaltyTransaction;
use App\Models\Order;
use App\Models\SystemSetting;
use Exception;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class LoyaltyService
{
    /**
     * Normalizuje numer telefonu do formatu E.164 (np. +48785555455).
     */
    public function normalizePhone(string $phone): string
    {
        $cleaned = preg_replace('/[^0-9]/', '', $phone);
        $cleaned = preg_replace('/^0+/', '', $cleaned);

        if (strlen($cleaned) === 9) {
            return '+48' . $cleaned;
        }

        return '+' . $cleaned;
    }

    /**
     * Znajduje lub tworzy klienta na podstawie numeru telefonu i uzupełnia brakujące dane kontaktowe.
     */
    public function getOrCreateCustomer(string $phone, ?string $name = null, ?string $email = null): Customer
    {
        $normalizedPhone = $this->normalizePhone($phone);

        $customer = Customer::firstOrCreate(
            ['phone' => $normalizedPhone],
            [
                'name'           => $name,
                'email'          => $email,
                'points_balance' => 0,
                'total_spent'    => 0,
                'total_orders'   => 0,
            ]
        );

        $updates = [];
        if (empty($customer->name) && !empty($name)) {
            $updates['name'] = $name;
        }
        if (empty($customer->email) && !empty($email)) {
            $updates['email'] = $email;
        }
        if (!empty($updates)) {
            $customer->update($updates);
        }

        return $customer;
    }

    /**
     * Nalicza punkty po pomyślnym zrealizowaniu zamówienia (idempotentnie).
     */
    public function addPointsForOrder(Order $order): void
    {
        $settings = LoyaltySetting::first();
        if (!$settings || !$settings->enabled || empty($order->phone)) {
            return;
        }

        DB::transaction(function () use ($order, $settings) {
            $alreadyAwarded = LoyaltyTransaction::where('order_id', $order->id)
                ->where('type', 'EARNED')
                ->lockForUpdate()
                ->exists();

            if ($alreadyAwarded) {
                return;
            }

            $customer = $this->getOrCreateCustomer(
                $order->phone,
                $order->customer_name ?? null,
                $order->customer_email ?? null
            );

            $grossTotal   = (float) ($order->total_price ?? $order->total ?? 0);
            $deliveryCost = Schema::hasColumn($order->getTable(), 'delivery_cost')
                ? (float) ($order->delivery_cost ?? 0)
                : 0.0;

            $orderTotal   = max(0.0, $grossTotal - $deliveryCost);
            $earnedPoints = (int) floor($orderTotal * (float) $settings->earn_rate);

            if ($earnedPoints <= 0) {
                return;
            }

            $customer->increment('points_balance', $earnedPoints);
            $customer->increment('total_spent', $orderTotal);
            $customer->increment('total_orders');
            $customer->update(['last_order_at' => now()]);

            LoyaltyTransaction::create([
                'customer_id' => $customer->id,
                'order_id'    => $order->id,
                'type'        => 'EARNED',
                'points'      => $earnedPoints,
                'description' => "Punkty za zamówienie #{$order->id}",
            ]);
        });
    }

    /**
     * Generuje 4-cyfrowy kod OTP i zapisuje go w cache na 5 minut.
     */
    public function sendVerificationCode(string $phone): bool
    {
        $normalizedPhone = $this->normalizePhone($phone);
        $customer = Customer::where('phone', $normalizedPhone)->first();
        $settings = LoyaltySetting::first();

        if (!$customer || !$settings || !$settings->enabled) {
            throw new Exception('Brak kwalifikujących się punktów dla podanego numeru.');
        }

        if ($customer->points_balance < $settings->min_points_to_redeem) {
            throw new Exception("Wymagane minimum to {$settings->min_points_to_redeem} pkt, aby skorzystać z rabatu.");
        }

        $code     = (string) random_int(1000, 9999);
        $cacheKey = $this->getOtpCacheKey($normalizedPhone);

        Cache::put($cacheKey, [
            'code'     => $code,
            'points'   => $customer->points_balance,
            'attempts' => 0,
        ], now()->addMinutes(5));

        $restaurantName = class_exists(SystemSetting::class)
            ? SystemSetting::get('restaurant_name', 'InGastro')
            : 'InGastro';

        // TODO: Podpięcie produkcyjnej bramki SMS (np. SMSAPI / SMSLabs):
        // \App\Services\SmsService::send($normalizedPhone, "Twój kod do odbioru rabatu w {$restaurantName} to: {$code}");

        if (!app()->isProduction()) {
            Log::info("KOD SMS LOJALNOŚĆ [{$normalizedPhone}]: {$code}");
        }

        return true;
    }

    /**
     * Weryfikuje kod OTP i autoryzuje rabat punktowy dla koszyka na 30 minut.
     */
    public function verifyAndCalculateDiscount(string $phone, string $code): float
    {
        $normalizedPhone = $this->normalizePhone($phone);
        $cacheKey   = $this->getOtpCacheKey($normalizedPhone);
        $cachedData = Cache::get($cacheKey);

        if (!$cachedData) {
            throw new Exception('Kod weryfikacyjny wygasł lub nie został wygenerowany.');
        }

        if (($cachedData['attempts'] ?? 0) >= 3) {
            Cache::forget($cacheKey);
            throw new Exception('Przekroczono limit prób. Wygeneruj nowy kod SMS.');
        }

        if (!hash_equals((string) $cachedData['code'], trim((string) $code))) {
            $cachedData['attempts'] = ($cachedData['attempts'] ?? 0) + 1;
            Cache::put($cacheKey, $cachedData, now()->addMinutes(5));
            throw new Exception('Nieprawidłowy kod weryfikacyjny!');
        }

        $settings = LoyaltySetting::first();
        $customer = Customer::where('phone', $normalizedPhone)->first();

        if (!$customer || !$settings || !$settings->enabled) {
            Cache::forget($cacheKey);
            throw new Exception('Program lojalnościowy jest nieaktywny lub konto klienta nie istnieje.');
        }

        $discountAmount = round((float) $customer->points_balance * (float) $settings->point_value, 2);

        Cache::put($this->getVerifiedCacheKey($normalizedPhone), [
            'customer_id'     => $customer->id,
            'points_to_spend' => (float) $customer->points_balance,
            'discount_amount' => $discountAmount,
        ], now()->addMinutes(30));

        Cache::forget($cacheKey);

        return $discountAmount;
    }

    /**
     * Realizuje zweryfikowany kodem SMS rabat punktowy przy składaniu zamówienia,
     * odejmuje punkty z salda klienta i zwraca faktycznie przyznany rabat (PLN).
     */
    public function redeemVerifiedDiscount(string $phone, Order $order, float $maxDiscountableAmount): float
    {
        $normalizedPhone = $this->normalizePhone($phone);
        $verifiedKey     = $this->getVerifiedCacheKey($normalizedPhone);
        $verifiedData    = Cache::get($verifiedKey);

        if (!$verifiedData || $maxDiscountableAmount <= 0) {
            return 0.00;
        }

        $settings = LoyaltySetting::first();
        if (!$settings || !$settings->enabled || (float) $settings->point_value <= 0) {
            Cache::forget($verifiedKey);
            return 0.00;
        }

        $customer = Customer::where('id', $verifiedData['customer_id'])
            ->lockForUpdate()
            ->first();

        if (!$customer || (float) $customer->points_balance < (float) $settings->min_points_to_redeem) {
            Cache::forget($verifiedKey);
            return 0.00;
        }

        $pointValue          = (float) $settings->point_value;
        $maxCustomerDiscount = round((float) $customer->points_balance * $pointValue, 2);
        $appliedDiscount     = min($maxDiscountableAmount, $maxCustomerDiscount);

        if ($appliedDiscount <= 0) {
            Cache::forget($verifiedKey);
            return 0.00;
        }

        $pointsToDeduct = min(
            (float) $customer->points_balance,
            round($appliedDiscount / $pointValue, 2)
        );

        $customer->update([
            'points_balance' => max(0.0, round((float) $customer->points_balance - $pointsToDeduct, 2)),
        ]);

        LoyaltyTransaction::create([
            'customer_id' => $customer->id,
            'order_id'    => $order->id,
            'type'        => 'REDEEMED',
            'points'      => -$pointsToDeduct,
            'description' => "Wykorzystanie punktów na rabat ({$appliedDiscount} zł) w zamówieniu #{$order->id}",
        ]);

        Cache::forget($verifiedKey);

        return round($appliedDiscount, 2);
    }

    private function getOtpCacheKey(string $normalizedPhone): string
    {
        $tenantPrefix = (string) (tenant('id') ?? 'central');
        return "loyalty_otp_{$tenantPrefix}_" . md5($normalizedPhone);
    }

    private function getVerifiedCacheKey(string $normalizedPhone): string
    {
        $tenantPrefix = (string) (tenant('id') ?? 'central');
        return "loyalty_verified_{$tenantPrefix}_" . md5($normalizedPhone);
    }
}