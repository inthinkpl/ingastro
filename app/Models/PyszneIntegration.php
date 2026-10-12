<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PyszneIntegration extends Model
{
    use HasFactory;

    protected $table = 'pyszne_integrations';

    protected $fillable = [
        'location_id',
        'restaurant_id',
        'api_key',
        'api_secret',
        'is_active',
        'auto_accept_orders',
        'last_menu_synced_at',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'auto_accept_orders' => 'boolean',
        'last_menu_synced_at' => 'datetime',
    ];
}