<?php

namespace App\Console\Commands;

use App\Models\SuperAdminAuditLog;
use App\Models\TenantDomain;
use App\Services\DomainVerificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class VerifyTenantDomainsCommand extends Command
{
    /**
     * Sygnatura komendy CRON z opcjonalnymi filtrami do ręcznego uruchamiania.
     */
    protected $signature = 'tenants:verify-domains
                            {--only-custom : Weryfikuj wyłącznie własne domeny (Custom Domains)}
                            {--tenant= : Ogranicz audyt do wybranego identyfikatora lokalu}';

    /**
     * Opis komendy w liście php artisan list.
     */
    protected $description = 'Weryfikuje rekordy DNS oraz ważność certyfikatów SSL wszystkich aktywnych lokali SaaS.';

    public function handle(DomainVerificationService $verificationService): int
    {
        $onlyCustom = (bool) $this->option('only-custom');
        $tenantFilter = $this->option('tenant');

        $query = TenantDomain::on('mysql')
            ->with('tenant')
            ->whereHas('tenant', function ($q) use ($tenantFilter) {
                $q->whereNull('archived_at')
                    ->where('id', '!=', 'demo');

                if ($tenantFilter) {
                    $q->where('id', $tenantFilter);
                }
            })
            ->orderByRaw("CASE WHEN type = 'custom' THEN 0 ELSE 1 END")
            ->orderBy('id');

        if ($onlyCustom) {
            $query->where('type', TenantDomain::TYPE_CUSTOM);
        }

        $domains = $query->get();

        if ($domains->isEmpty()) {
            $this->info('Brak aktywnych domen spełniających kryteria audytu.');
            return self::SUCCESS;
        }

        $this->info("Rozpoczynam audyt DNS & SSL dla {$domains->count()} domen...");

        $stats = [
            'checked'      => 0,
            'healthy'      => 0,
            'expiring_ssl' => 0,
            'ssl_errors'   => 0,
            'dns_issues'   => 0,
        ];

        $alerts = [];

        foreach ($domains as $domain) {
            try {
                $updated = $verificationService->verifyDomain($domain);
                $stats['checked']++;

                $hasDnsIssue = $updated->dns_status !== 'verified';
                $hasSslError = !in_array($updated->ssl_status, ['active', 'expiring'], true);
                $isSslExpiring = $updated->ssl_status === 'expiring';

                if ($hasDnsIssue) {
                    $stats['dns_issues']++;
                }

                if ($hasSslError) {
                    $stats['ssl_errors']++;
                } elseif ($isSslExpiring) {
                    $stats['expiring_ssl']++;
                }

                if (!$hasDnsIssue && !$hasSslError && !$isSslExpiring) {
                    $stats['healthy']++;
                } else {
                    $alerts[] = [
                        'id'                 => $updated->id,
                        'tenant_id'          => $updated->tenant_id,
                        'domain'             => $updated->domain,
                        'type'               => $updated->type,
                        'dns_status'         => $updated->dns_status,
                        'ssl_status'         => $updated->ssl_status,
                        'ssl_expires_at'     => $updated->ssl_expires_at?->format('Y-m-d H:i'),
                        'ssl_days_remaining' => $updated->ssl_days_remaining,
                        'last_error'         => $updated->last_error,
                    ];
                }

                // Krótka pauza (150 ms), aby uniknąć rate-limitingu zapytań DNS/TLS
                usleep(150_000);
            } catch (\Throwable $e) {
                $stats['ssl_errors']++;
                Log::warning("Błąd audytu domeny {$domain->domain}: " . $e->getMessage());
            }
        }

        $summaryPayload = [
            'ran_at' => now()->format('Y-m-d H:i:s'),
            'stats'  => $stats,
            'alerts' => $alerts,
        ];

        Cache::forever('central_domains_audit_summary', $summaryPayload);

        // Zapis śladu audytowego w bazie centralnej HQ
        try {
            if (class_exists(SuperAdminAuditLog::class)) {
                SuperAdminAuditLog::on('mysql')->create([
                    'action'      => 'system.domains_cron_audit',
                    'tenant_id'   => $tenantFilter ?: null,
                    'description' => sprintf(
                        'Automatyczny audyt CRON DNS/SSL: sprawdzono %d domen (OK: %d, wygasający SSL: %d, błędy SSL: %d, problemy DNS: %d).',
                        $stats['checked'],
                        $stats['healthy'],
                        $stats['expiring_ssl'],
                        $stats['ssl_errors'],
                        $stats['dns_issues']
                    ),
                    'ip_address'  => '127.0.0.1',
                    'user_agent'  => 'Artisan CRON Scheduler',
                ]);
            }
        } catch (\Throwable $e) {
            Log::debug('Pominięto zapis SuperAdminAuditLog w CRON: ' . $e->getMessage());
        }

        $this->table(
            ['Sprawdzone', 'Poprawne (DNS+SSL)', 'Wygasający SSL (<=14d)', 'Błędy SSL', 'Problemy DNS'],
            [[
                $stats['checked'],
                $stats['healthy'],
                $stats['expiring_ssl'],
                $stats['ssl_errors'],
                $stats['dns_issues'],
            ]]
        );

        if (!empty($alerts)) {
            $this->warn('Wykryto ' . count($alerts) . ' domen wymagających uwagi — szczegóły zapisano dla panelu Super Admin HQ.');
        } else {
            $this->info('Wszystkie sprawdzone domeny mają poprawny DNS oraz ważny certyfikat SSL.');
        }

        return self::SUCCESS;
    }
}