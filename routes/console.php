<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;
use App\Console\Commands\VerifyTenantDomainsCommand;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Agregacja telemetrii i statystyk użycia lokali dla Super Admin HQ (co godzinę)
Schedule::command('tenants:aggregate-stats')
    ->hourly()
    ->withoutOverlapping()
    ->runInBackground();

// Nocna weryfikacja statusów subskrypcji i wygasających okresów próbnych
Schedule::command('app:check-subscriptions')
    ->dailyAt('01:30')
    ->withoutOverlapping();

// Rozliczanie monitów i windykacji subskrypcji (dunning)
Schedule::command('billing:process-dunning')
    ->dailyAt('02:00')
    ->withoutOverlapping();

// Automatyczne kopie zapasowe SQL baz danych wszystkich lokali z retencją 14 dni
Schedule::command('tenants:backup-all --retention=14')
    ->dailyAt('03:15')
    ->withoutOverlapping()
    ->runInBackground();

// Codzienny nocny audyt rekordów DNS oraz ważności certyfikatów SSL lokali
Schedule::command(VerifyTenantDomainsCommand::class)
    ->dailyAt('03:30')
    ->withoutOverlapping()
    ->onOneServer()
    ->runInBackground();

// Trwałe usuwanie lokali przebywających w archiwum dłużej niż 60 dni
Schedule::command('tenants:purge-archived')
    ->dailyAt('04:00')
    ->withoutOverlapping();

// Cotygodniowe czyszczenie historii webhooków Stripe starszych niż 90 dni
Schedule::call(function () {
    if (Schema::connection('mysql')->hasTable('stripe_webhook_events')) {
        DB::connection('mysql')
            ->table('stripe_webhook_events')
            ->where('processed_at', '<', now()->subDays(90))
            ->delete();
    }
})->weekly()->sundays()->at('04:15')->name('stripe:prune-webhook-events')->withoutOverlapping();

// Codzienny reset środowiska demonstracyjnego (demo)
Schedule::command('demo:reset')
    ->dailyAt('04:30')
    ->withoutOverlapping();

// Wysyłka przypomnień e-mail o zbliżającym się wygaśnięciu subskrypcji
Schedule::command('tenants:check-expiring-subscriptions')
    ->dailyAt('08:00')
    ->withoutOverlapping();

// Cykliczne sprawdzanie statusów DNS i ważności SSL w Harmonogramie Laravela
Schedule::command('domains:verify')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->runInBackground();

Schedule::command('tenants:verify-domains')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->runInBackground();

// Harmonogram wysyłania powiadomień e-mail o błędach operacyjnych lokali
Schedule::command('alerts:check-operational')
    ->everyFifteenMinutes()
    ->withoutOverlapping();

// Heartbeat potwierdzający, że systemowy Cron działa poprawnie
Schedule::call(function () {
    Cache::put('system:scheduler_heartbeat', now()->toDateTimeString(), now()->addMinutes(10));
})->everyMinute()->name('system-scheduler-heartbeat');

// Automatyczny audyt kondycji VPS, kolejek i świeżości backupów co 15 minut
Schedule::command('system:health-check --notify')
    ->everyFifteenMinutes()
    ->withoutOverlapping();