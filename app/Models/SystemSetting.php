<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class SystemSetting extends Model
{
    use HasFactory;

    protected $table = 'system_settings';

    protected $fillable = ['key', 'value'];

    protected static function booted(): void
    {
        static::saved(function (SystemSetting $setting) {
            Cache::forget("system_setting_{$setting->key}");
        });

        static::deleted(function (SystemSetting $setting) {
            Cache::forget("system_setting_{$setting->key}");
        });
    }

    /**
     * Pobiera wartość ustawienia z bazy / cache.
     */
    public static function get(string $key,$default = null)
    {
        return Cache::remember("system_setting_{$key}", 3600, function () use ($key,$default) {
            $setting = static::where('key',$key)->first();
            return $setting ? $setting->value :$default;
        });
    }

    /**
     * Zapisuje lub aktualizuje ustawienie i czyści cache.
     */
    public static function set(string $key,$value): void
    {
        if (is_bool($value)) {
            $storedValue =$value ? '1' : '0';
        } else {
            $storedValue = $value === null ? '' : (string) $value;
        }

        static::updateOrCreate(
            ['key' => $key],
            ['value' => $storedValue]
        );

        Cache::forget("system_setting_{$key}");
    }
}