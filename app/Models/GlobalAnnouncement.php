<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class GlobalAnnouncement extends Model
{
    protected $connection = 'mysql';

    protected $fillable = [
        'title',
        'message',
        'type',
        'link_text',
        'link_url',
        'is_active',
        'is_dismissible',
        'expires_at',
    ];

    protected $casts = [
        'is_active'      => 'boolean',
        'is_dismissible' => 'boolean',
        'expires_at'     => 'datetime',
    ];

    public function scopeCurrentlyVisible(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where(function (Builder $q) {
                $q->whereNull('expires_at')
                  ->orWhere('expires_at', '>', now());
            });
    }
}