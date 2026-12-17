<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AlertLog extends Model
{
    protected $connection = 'mysql';
    protected $table = 'alert_logs';

    protected $fillable = [
        'incident_key',
        'event_type',
        'severity',
        'recipient_email',
        'subject',
        'summary',
        'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
        ];
    }
}