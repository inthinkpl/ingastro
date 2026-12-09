<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Stancl\Tenancy\Database\Models\Domain;

class SyncTenantsSsl extends Command
{
    protected $signature = 'ssl:sync-tenants {--dry-run : Wyświetl polecenie clpctl bez jego uruchamiania}';
    protected $description = 'Synchronizuje i odświeża certyfikat SSL Let\'s Encrypt dla wszystkich domen tenantów w CloudPanel';

    public function handle(): int
    {
        $centralHost = preg_replace('/^www\./', '', parse_url(config('app.url'), PHP_URL_HOST) ?: 'ingastro.pl');

        $domains = Domain::on('mysql')
            ->pluck('domain')
            ->map(fn (string $d) => strtolower(trim($d)))
            ->filter()
            ->prepend('www.' . $centralHost)
            ->unique()
            ->reject(fn (string $d) => $d === $centralHost)
            ->take(98) // Limit Let's Encrypt: maks. 100 domen SAN w jednym certyfikacie
            ->values()
            ->all();

        if (empty($domains)) {
            $this->warn('Brak dodatkowych domen tenantów do synchronizacji.');
            return self::SUCCESS;
        }

        $sanList = implode(',', $domains);

        $command = sprintf(
            'sudo /usr/bin/clpctl lets-encrypt:install:certificate --domainName=%s --subjectAlternativeName=%s',
            escapeshellarg($centralHost),
            escapeshellarg($sanList)
        );

        $this->info("Domena główna: {$centralHost}");
        $this->info('Liczba domen SAN (' . count($domains) . '):');
        foreach ($domains as $domain) {
            $this->line(" - {$domain}");
        }

        if ($this->option('dry-run')) {
            $this->newLine();
            $this->comment('Tryb --dry-run. Polecenie do wykonania:');
            $this->line($command);
            return self::SUCCESS;
        }

        $this->newLine();
        $this->info('Generowanie certyfikatu SSL przez clpctl...');

        $result = Process::timeout(120)->run($command);

        if ($result->failed()) {
            Log::error('Ręczna synchronizacja SSL (ssl:sync-tenants) nie powiodła się', [
                'output' => $result->output(),
                'error'  => $result->errorOutput(),
            ]);

            $this->error('Błąd clpctl: ' . ($result->errorOutput() ?: $result->output()));
            return self::FAILURE;
        }

        Log::info('Ręczna synchronizacja SSL zakończona sukcesem', [
            'san_count' => count($domains),
        ]);

        $this->info('Certyfikat SSL został pomyślnie zaktualizowany dla wszystkich domen.');
        return self::SUCCESS;
    }
}