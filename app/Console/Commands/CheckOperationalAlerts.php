<?php

namespace App\Console\Commands;

use App\Services\OperationalAlertService;
use Illuminate\Console\Command;

class CheckOperationalAlerts extends Command
{
    protected $signature = 'alerts:check-operational';
    protected $description = 'Skanuje incydenty HQ i wysyła alerty e-mail do subskrybowanych odbiorców (deduplikacja 24h).';

    public function handle(): int
    {
        $result = OperationalAlertService::evaluateAndNotify();
        $this->info($result['message']);

        return self::SUCCESS;
    }
}