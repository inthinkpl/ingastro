<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\Builder;

trait BelongsToLocation
{
    protected static function bootBelongsToLocation(): void
    {
        // 1. Automatyczne przypisywanie active_location_id podczas tworzenia nowego rekordu
        static::creating(function ($model) {
            if (empty($model->location_id) && session()->has('active_location_id')) {
                $model->location_id = session('active_location_id');
            }
        });

        // 2. Automatyczne filtrowanie zapytań po active_location_id
        static::addGlobalScope('location_filter', function (Builder $builder) {
            if (session()->has('active_location_id')) {
                $builder->where($builder->getModel()->getTable() . '.location_id', session('active_location_id'));
            }
        });
    }

    // Relacja pomocnicza do Modelu Location
    public function location()
    {
        return $this->belongsTo(\App\Models\Location::class);
    }
}