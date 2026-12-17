<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AlertRecipient extends Model
{
    protected $connection = 'mysql';
    protected $table = 'alert_recipients';

    public const EVENT_TYPES = [
        'fiscal_errors'    => 'Błędy drukarek fiskalnych (24h)',
        'ssl_expiring'     => 'Wygasający lub błędny certyfikat SSL',
        'dns_issues'       => 'Błędy delegacji DNS domen',
        'failed_jobs'      => 'Nieudane zadania w kolejce (failed_jobs)',
        'low_health_score' => 'Krytycznie niski Health Score lokalu (< 40)',
    ];

    protected $fillable = [
        'name',
        'email',
        'subscribed_events',
        'is_active',
        'last_notified_at',
    ];

    protected function casts(): array
    {
        return [
            'subscribed_events' => 'array',
            'is_active'         => 'boolean',
            'last_notified_at'  => 'datetime',
        ];
    }

    public function wantsEvent(string $eventType): bool
    {
        if (! $this->is_active) {
            return false;
        }

        $events = $this->subscribed_events ?? [];

        return in_array($eventType, $events, true);
    }
}