<?php

namespace App\Models;

use App\Traits\BelongsToLocation; // 👈 1. IMPORT TRAITA
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    use BelongsToLocation; // 👈 2. PODPIĘCIE TRAITA

    protected $fillable = [
        'name',
        'category',
        'description',
        'allergens',
        'image_path',
        'is_active',
        'location_id', // 👈 3. DODANO location_id
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * Relacja: Produkt ma wiele wariantów.
     */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    /**
     * Pomocnicza relacja: Pobiera wyłącznie aktywne warianty produktu.
     */
    public function activeVariants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->where('is_active', true);
    }
}