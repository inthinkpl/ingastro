<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class SubscriptionCoupon extends Model
{
    /**
     * Połączenie centralne przechowujące kody rabatowe SaaS
     */
    protected $connection = 'mysql';

    protected $table = 'subscription_coupons';

    protected $fillable = [
        'code',
        'name',
        'discount_type',
        'discount_value',
        'duration_months',
        'max_uses',
        'used_count',
        'applicable_modules',
        'valid_from',
        'valid_until',
        'is_active',
    ];

    protected $casts = [
        'discount_value'     => 'float',
        'duration_months'    => 'integer',
        'max_uses'           => 'integer',
        'used_count'         => 'integer',
        'applicable_modules' => 'array',
        'valid_from'         => 'date',
        'valid_until'        => 'date',
        'is_active'          => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saving(function (SubscriptionCoupon $coupon) {
            if (!empty($coupon->code)) {
                $coupon->code = mb_strtoupper(trim($coupon->code));
            }
        });
    }

    /**
     * Zakres aktywnych kuponów
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Weryfikuje czy kod rabatowy jest aktualnie ważny i spełnia warunki użycia
     */
    public function isValid(?array $selectedModuleKeys = null): bool
    {
        if (!$this->is_active) {
            return false;
        }

        if ($this->max_uses !== null && $this->used_count >= $this->max_uses) {
            return false;
        }

        $today = Carbon::today();

        if ($this->valid_from && $today->lt($this->valid_from->startOfDay())) {
            return false;
        }

        if ($this->valid_until && $today->gt($this->valid_until->endOfDay())) {
            return false;
        }

        if (
            !empty($this->applicable_modules) &&
            is_array($this->applicable_modules) &&
            $selectedModuleKeys !== null
        ) {
            $matchingModules = array_intersect($this->applicable_modules, $selectedModuleKeys);
            if (empty($matchingModules)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Oblicza wartość rabatu dla podanej kwoty bazowej
     */
    public function calculateDiscount(float $amount): float
    {
        if ($amount <= 0) {
            return 0.0;
        }

        if ($this->discount_type === 'percent') {
            $percent = min(100.0, max(0.0, (float) $this->discount_value));
            return round($amount * ($percent / 100), 2);
        }

        return round(min($amount, max(0.0, (float) $this->discount_value)), 2);
    }

    /**
     * Zwraca kwotę po naliczeniu rabatu (nigdy poniżej 0.00)
     */
    public function applyDiscount(float $amount): float
    {
        return max(0.0, round($amount - $this->calculateDiscount($amount), 2));
    }

    /**
     * Rejestruje pojedyncze użycie kodu rabatowego
     */
    public function incrementUsage(): void
    {
        $this->increment('used_count');
    }

    /**
     * Wyszukuje ważny kupon po jego kodzie
     */
    public static function findValidByCode(string $code, ?array $selectedModuleKeys = null): ?self
    {
        $normalized = mb_strtoupper(trim($code));
        if ($normalized === '') {
            return null;
        }

        $coupon = static::on('mysql')->where('code', $normalized)->first();

        if (!$coupon || !$coupon->isValid($selectedModuleKeys)) {
            return null;
        }

        return $coupon;
    }
}