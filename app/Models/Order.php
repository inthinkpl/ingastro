<?php

namespace App\Models;

use App\Traits\BelongsToLocation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use NotificationChannels\WebPush\HasPushSubscriptions;

class Order extends Model
{
    use HasPushSubscriptions, BelongsToLocation;

    protected $fillable = [
        'tracking_token',
        'user_id',
        'type',
        'status',
        'payment_method',
        'payment_status',
        'is_fiscalized',
        'fiscal_status',
        'fiscal_driver',
        'fiscal_receipt_number',
        'e_receipt_url',
        'fiscal_error',
        'fiscalized_at',
        'table_number',
        'phone',
        'delivery_address',
        'delivery_cost',
        'packaging_cost',
        'discount_amount',
        'loyalty_discount',
        'total_price',
        'delivery_zone_id',
        'lat',
        'lng',
        'driver_id',
        'route_sequence',
        'location_id',
        'source',
        'notes',
        'nip',
    ];

    protected $casts = [
        'is_fiscalized'    => 'boolean',
        'fiscalized_at'    => 'datetime',
        'total_price'      => 'decimal:2',
        'delivery_cost'    => 'decimal:2',
        'packaging_cost'   => 'decimal:2',
        'discount_amount'  => 'decimal:2',
        'loyalty_discount' => 'decimal:2',
    ];

    // Relacja: Zamówienie ma wiele pozycji (np. 2x Margherita, 1x Cola)
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    public function deliveryZone(): BelongsTo
    {
        return $this->belongsTo(DeliveryZone::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }
}