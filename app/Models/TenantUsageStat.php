<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantUsageStat extends Model
{
    protected $connection = 'mysql';

    protected $fillable = [
        'tenant_id',
        'orders_total',
        'orders_last_7d',
        'orders_last_30d',
        'gmv_last_30d',
        'orders_pos_30d',
        'orders_shop_30d',
        'orders_pyszne_30d',
        'last_order_at',
        'last_login_at',
        'products_count',
        'users_count',
        'has_delivery_zones',
        'has_online_payments',
        'onboarding_progress',
        'sms_sent_month',
        'fiscal_errors_24h',
        'storage_mb',
        'health_score',
        'upsell_suggestion',
        'aggregated_at',
    ];

    protected $casts = [
        'gmv_last_30d'        => 'decimal:2',
        'last_order_at'       => 'datetime',
        'last_login_at'       => 'datetime',
        'has_delivery_zones'  => 'boolean',
        'has_online_payments' => 'boolean',
        'aggregated_at'       => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id', 'id');
    }
}