<?php

namespace App\Models;

use App\Traits\BelongsToLocation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Ingredient extends Model
{
    use BelongsToLocation;

    protected $fillable = [
        'name',
        'stock_main',
        'stock_local',
        'min_stock_local',
        'unit',
        'purchase_price',
        'extra_price',
        'location_id',
    ];

    protected $casts = [
        'stock_main'      => 'float',
        'stock_local'     => 'float',
        'min_stock_local' => 'float',
        'purchase_price'  => 'float',
        'extra_price'     => 'float',
    ];

    // Relacja wiele-do-wielu: Składnik należy do wielu wariantów produktów
    public function variants(): BelongsToMany
    {
        return $this->belongsToMany(ProductVariant::class, 'ingredient_variant')
                    ->withPivot('amount_needed')
                    ->withTimestamps();
    }
}