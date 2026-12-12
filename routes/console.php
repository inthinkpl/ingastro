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

// Codzienne sprawdzanie wygasających subskrypcji i wysyłka przypomnień (7, 3, 1 dzień przed końcem)
Schedule::command('tenants:check-expiring-subscriptions')
    ->dailyAt('09:00')
    ->withoutOverlapping();

// Nocna agregacja statystyk użycia wszystkich lokali dla Super Admin HQ
Schedule::command('tenants:aggregate-stats')
    ->dailyAt('02:00')
    ->withoutOverlapping();    