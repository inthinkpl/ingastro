<?php

namespace App\Models;

use App\Traits\BelongsToLocation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    use BelongsToLocation;

    protected $fillable = [
        'name',
        'category',
        'description',
        'allergens',
        'image_path',
        'is_active',
        'show_bom_ingredients',
        'location_id',
        'vat_rate',
        'fiscal_ptu',
    ];

    protected $appends = [
        'image',
    ];

    protected $attributes = [
        'vat_rate'   => 8.00,
        'fiscal_ptu' => 'B',
    ];

    protected $casts = [
        'is_active'            => 'boolean',
        'show_bom_ingredients' => 'boolean',
        'vat_rate'             => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::saving(function (Product $product) {
            if ($product->isDirty('vat_rate') && !$product->isDirty('fiscal_ptu')) {
                $rate = (float) $product->vat_rate;
                $product->fiscal_ptu = match (true) {
                    $rate >= 22.0 => 'A', // 23%
                    $rate >= 7.0  => 'B', // 8%
                    $rate >= 4.0  => 'C', // 5%
                    $rate > 0.0   => 'D', // 0%
                    default       => 'E', // zw.
                };
            }
        });
    }

    /**
     * Zwraca pełny publiczny adres URL zdjęcia produktu (obsługuje tenant_asset oraz zewnętrzne URL-e).
     */
    public function getImageAttribute($value): ?string
    {
        $path = $this->attributes['image_path'] ?? $value;

        if (!$path) {
            return null;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        $clean = ltrim($path, '/');
        if (str_starts_with($clean, 'storage/')) {
            $clean = substr($clean, 8);
        }

        return function_exists('tenant_asset') && tenant()
            ? tenant_asset($clean)
            : asset('storage/' . $clean);
    }

    /**
     * Mapuje zapis do wirtualnego pola 'image' na kolumnę 'image_path'.
     */
    public function setImageAttribute($value): void
    {
        $this->attributes['image_path'] = $value;
    }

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

    /**
     * Grupy opcji wyboru (np. Wybór mięsa, Wybór sosu) przypisane do produktu.
     */
    public function optionGroups(): BelongsToMany
    {
        return $this->belongsToMany(ProductOptionGroup::class, 'product_option_group_product')
            ->withPivot('sort_order')
            ->orderByPivot('sort_order')
            ->orderBy('product_option_groups.sort_order');
    }

    /**
     * Tylko aktywne grupy opcji wraz z aktywnymi pozycjami wyboru.
     */
    public function activeOptionGroups(): BelongsToMany
    {
        return $this->optionGroups()
            ->where('product_option_groups.is_active', true)
            ->with('activeOptions');
    }
}