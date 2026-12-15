<?php

namespace App\Console\Commands;

use App\Models\TenantDomain;
use App\Services\DomainVerificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class VerifyTenantDomains extends Command
{
    protected $signature = 'tenants:verify-domains {--domain= : Opcjonalnie zweryfikuj tylko jedną konkretną domenę}';
    protected $aliases = ['domains:verify'];
    protected $description = 'Weryfikuje rekordy DNS i certyfikaty SSL dla domen tenantów przy użyciu DomainVerificationService';

    public function handle(): int
    {
        if ($singleDomain = $this->option('domain')) {
            $normalized = DomainVerificationService::normalizeDomain((string) $singleDomain);
            $domainModel = TenantDomain::on('mysql')->where('domain', $normalized)->first();

            if (! $domainModel) {
                $this->error("Nie znaleziono domeny {$normalized} w bazie centralnej.");
                return self::FAILURE;
            }

            $result = DomainVerificationService::verifyDomain($domainModel);
            $this->info("{$normalized}: {$result['message']}");
        } else {
            DomainVerificationService::verifyAllDomains();
        }

        // Aktualizacja podsumowania dla kafelka System Health w Dashboardzie HQ
        $activeDomains = TenantDomain::on('mysql')
            ->whereHas('tenant', fn ($q) => $q->whereNull('archived_at')->where('id', '!=', 'demo'))
            ->get();

        $stats = [
            'checked'      => $activeDomains->count(),
            'healthy'      => $activeDomains->where('dns_status', TenantDomain::DNS_VERIFIED)
                                            ->where('ssl_status', TenantDomain::SSL_ACTIVE)
                                            ->count(),
            'expiring_ssl' => $activeDomains->where('ssl_status', 'expiring')->count(),
            'ssl_errors'   => $activeDomains->whereIn('ssl_status', ['error', TenantDomain::SSL_PENDING])->count(),
            'dns_issues'   => $activeDomains->where('dns_status', '!=', TenantDomain::DNS_VERIFIED)->count(),
        ];

        Cache::put('central_domains_audit_summary', [
            'ran_at' => now()->format('Y-m-d H:i'),
            'stats'  => $stats,
        ], now()->addDays(7));

        $this->info(sprintf(
            'Audyt zakończony: sprawdzono %d domen (OK: %d, wygasający SSL: %d, błędy SSL: %d, problemy DNS: %d).',
            $stats['checked'],
            $stats['healthy'],
            $stats['expiring_ssl'],
            $stats['ssl_errors'],
            $stats['dns_issues']
        ));

        return self::SUCCESS;
    }
}