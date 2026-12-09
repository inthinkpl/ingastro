<?php

namespace App\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Stancl\Tenancy\Database\Models\Domain;
use Stancl\Tenancy\Events\DomainCreated;

class ProvisionTenantSsl implements ShouldQueue
{
    public int $tries = 3;
    public int $backoff = 30;

    public function handle(DomainCreated $event): void
    {
        $centralHost = preg_replace('/^www\./', '', parse_url(config('app.url'), PHP_URL_HOST) ?: 'ingastro.pl');

        // Zbieramy domenę główną, www oraz wszystkie domeny tenantów z bazy centralnej
        $domains = Domain::on('mysql')
            ->pluck('domain')
            ->map(fn (string $d) => strtolower(trim($d)))
            ->filter()
            ->prepend('www.' . $centralHost)
            ->unique()
            ->reject(fn (string $d) => $d === $centralHost)
            ->take(98) // Limit Let's Encrypt to 100 domen SAN na jeden certyfikat
            ->values()
            ->all();

        if (empty($domains)) {
            return;
        }

        $sanList = implode(',', $domains);

        $command = sprintf(
            'sudo /usr/bin/clpctl lets-encrypt:install:certificate --domainName=%s --subjectAlternativeName=%s',
            escapeshellarg($centralHost),
            escapeshellarg($sanList)
        );

        $result = Process::timeout(120)->run($command);

        if ($result->failed()) {
            Log::error('Błąd generowania certyfikatu SSL przez clpctl', [
                'new_domain' => $event->domain->domain,
                'output'     => $result->output(),
                'error'      => $result->errorOutput(),
            ]);

            throw new \RuntimeException('Nie udało się wystawić certyfikatu SSL: ' . $result->errorOutput());
        }

        Log::info('Certyfikat SSL zaktualizowany pomyślnie', [
            'new_domain' => $event->domain->domain,
            'san_count'  => count($domains),
        ]);
    }
}