<?php

use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| CONSOLE ROUTES & SCHEDULER (Laravel 11)
|--------------------------------------------------------------------------
*/

Schedule::command('tenants:purge-archived')->daily();

Schedule::command('demo:reset')
    ->everyThreeHours()
    ->withoutOverlapping()
    ->appendOutputTo(storage_path('logs/demo-reset.log'));

// Uruchamianie weryfikacji subskrypcji codziennie o północy
Schedule::command('app:check-subscriptions')
    ->daily()
    ->onOneServer()
    ->runInBackground();

Schedule::command('tenants:aggregate-stats')
    ->hourly()
    ->withoutOverlapping()
    ->runInBackground();