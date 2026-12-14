<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SuperAdminAuditLog;
use App\Models\Tenant;
use App\Models\TenantDomain;
use App\Services\DomainVerificationService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CustomDomainController extends Controller
{
    /**
     * Maksymalna liczba własnych domen na jeden lokal w trybie samoobsługowym.
     */
    private const MAX_CUSTOM_DOMAINS_PER_TENANT = 3;

    /**
     * Sprawdza, czy bieżący lokal jest środowiskiem demonstracyjnym (niezależnie od tego, czy ID to 'demo', czy UUID).
     */
    private static function isDemoTenant(?Tenant $tenant): bool
    {
        if (!$tenant) {
            return false;
        }

        if ((string) $tenant->id === 'demo') {
            return true;
        }

        $currentHost = strtolower((string) request()->getHost());
        if ($currentHost !== '' && str_starts_with($currentHost, 'demo.')) {
            return true;
        }

        return TenantDomain::on('mysql')
            ->where('tenant_id', (string) $tenant->id)
            ->where('domain', 'like', 'demo.%')
            ->exists();
    }

    /**
     * Zwraca znormalizowany stan domen i konfiguracji DNS do przekazania w ustawieniach lokalu (SettingsController).
     */
    public static function getSettingsPayload(): array
    {
        /** @var Tenant|null $tenant */
        $tenant = tenant();
        if (!$tenant) {
            return [
                'has_feature'   => false,
                'is_demo'       => false,
                'domains'       => [],
                'cname_target'  => '',
                'server_ipv4'   => null,
                'max_domains'   => self::MAX_CUSTOM_DOMAINS_PER_TENANT,
            ];
        }

        $tenantId = (string) $tenant->id;
        $centralHost = config('tenancy.central_domains')[0]
            ?? parse_url((string) config('app.url'), PHP_URL_HOST)
            ?? 'ingastro.pl';

        $serverIpv4 = gethostbyname($centralHost) !== $centralHost ? gethostbyname($centralHost) : null;
        $cnameTarget = $tenant->getSystemSubdomainName();

        $domains = TenantDomain::on('mysql')
            ->where('tenant_id', $tenantId)
            ->orderByDesc('is_primary')
            ->orderBy('id')
            ->get()
            ->map(function (TenantDomain $dom) use ($cnameTarget) {
                return [
                    'id'                 => $dom->id,
                    'domain'             => $dom->domain,
                    'type'               => $dom->type ?? TenantDomain::TYPE_SUBDOMAIN,
                    'is_primary'         => (bool) $dom->is_primary,
                    'cname_target'       => $cnameTarget,
                    'dns_status'         => $dom->dns_status ?? TenantDomain::DNS_PENDING,
                    'dns_checked_at'     => $dom->dns_checked_at ? $dom->dns_checked_at->format('Y-m-d H:i') : null,
                    'dns_records'        => $dom->dns_records ?? ['cname' => [], 'a' => [], 'aaaa' => []],
                    'ssl_status'         => $dom->ssl_status ?? TenantDomain::SSL_PENDING,
                    'ssl_issuer'         => $dom->ssl_issuer,
                    'ssl_expires_at'     => $dom->ssl_expires_at ? $dom->ssl_expires_at->format('Y-m-d') : null,
                    'ssl_days_remaining' => $dom->ssl_days_remaining,
                    'last_error'         => $dom->last_error,
                    'can_set_primary'    => $dom->isSubdomain() || $dom->dns_status === TenantDomain::DNS_VERIFIED,
                    'created_at'         => $dom->created_at ? $dom->created_at->format('Y-m-d') : '—',
                ];
            })
            ->values()
            ->toArray();

        return [
            'has_feature'  => $tenant->hasFeature('custom_domain'),
            'is_demo'      => self::isDemoTenant($tenant),
            'domains'      => $domains,
            'cname_target' => $cnameTarget,
            'server_ipv4'  => $serverIpv4,
            'max_domains'  => self::MAX_CUSTOM_DOMAINS_PER_TENANT,
        ];
    }

    /**
     * Podpięcie nowej własnej domeny przez właściciela lokalu.
     */
    public function store(Request $request)
    {
        /** @var Tenant|null $tenant */
        $tenant = tenant();
        if (!$tenant) {
            abort(403, 'Brak aktywnego kontekstu lokalu.');
        }

        if (!$tenant->hasFeature('custom_domain')) {
            return redirect()->back()->with('error', 'Twój aktualny plan subskrypcyjny nie obejmuje modułu Własna Domena (Custom Domain).');
        }

        if (self::isDemoTenant($tenant)) {
            return redirect()->back()->with('error', 'W środowisku demonstracyjnym podpinanie własnych domen jest wyłączone.');
        }

        $tenantId = (string) $tenant->id;

        $existingCustomCount = TenantDomain::on('mysql')
            ->where('tenant_id', $tenantId)
            ->where('type', TenantDomain::TYPE_CUSTOM)
            ->count();

        if ($existingCustomCount >= self::MAX_CUSTOM_DOMAINS_PER_TENANT) {
            return redirect()->back()->with('error', 'Osiągnięto limit ' . self::MAX_CUSTOM_DOMAINS_PER_TENANT . ' własnych domen dla tego lokalu.');
        }

        $normalized = DomainVerificationService::normalizeDomain((string) $request->input('domain', ''));
        $request->merge(['domain' => $normalized]);

        $validated = $request->validate([
            'domain' => [
                'required',
                'string',
                'max:190',
                'regex:/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/',
                Rule::unique('mysql.domains', 'domain'),
            ],
        ], [
            'domain.required' => 'Wpisz adres własnej domeny lub subdomeny.',
            'domain.regex'    => 'Podaj poprawną nazwę domeny (np. zamow.mojarestauracja.pl lub mojarestauracja.pl).',
            'domain.unique'   => 'Ta domena jest już używana przez inny lokal na platformie.',
        ]);

        // Blokada domen należących do puli systemowej platformy
        foreach (config('tenancy.central_domains', ['localhost', '127.0.0.1']) as $centralHost) {
            $centralHost = DomainVerificationService::normalizeDomain((string) $centralHost);
            if ($centralHost !== '' && ($normalized === $centralHost || str_ends_with($normalized, '.' . $centralHost))) {
                return redirect()->back()->withErrors([
                    'domain' => "Nie można podpiąć adresu z domeny systemowej ({$centralHost}). Podaj swoją własną domenę.",
                ]);
            }
        }

        // Nowa domena startuje zawsze jako niegłówna (is_primary = false) — ochrona anti-lockout
        $domainRecord = TenantDomain::on('mysql')->create([
            'tenant_id'  => $tenantId,
            'domain'     => $normalized,
            'type'       => TenantDomain::TYPE_CUSTOM,
            'is_primary' => false,
            'dns_status' => TenantDomain::DNS_PENDING,
            'ssl_status' => TenantDomain::SSL_PENDING,
        ]);

        $verification = DomainVerificationService::verifyDomain($domainRecord);

        $this->recordTenantAudit(
            'domain.tenant_custom_added',
            "Właściciel lokalu {$tenantId} dodał własną domenę {$normalized} (DNS: {$verification['dns_status']}, SSL: {$verification['ssl_status']})",
            $normalized,
            [
                'tenant_id'  => $tenantId,
                'dns_status' => $verification['dns_status'],
                'ssl_status' => $verification['ssl_status'],
            ]
        );

        return redirect()->back()->with('success', "Domena {$normalized} została dodana. {$verification['message']}");
    }

    /**
     * Ponowna weryfikacja rekordów DNS i certyfikatu SSL przez właściciela lokalu.
     */
    public function verify($domainId)
    {
        $tenant = tenant();
        if (!$tenant || !$tenant->hasFeature('custom_domain')) {
            return redirect()->back()->with('error', 'Brak dostępu do modułu Własna Domena.');
        }

        $domain = TenantDomain::on('mysql')
            ->where('tenant_id', (string) $tenant->id)
            ->findOrFail($domainId);

        $result = DomainVerificationService::verifyDomain($domain);

        return redirect()->back()->with('success', $result['message']);
    }

    /**
     * Ustawienie domeny jako głównej (Primary) — wyłącznie po poprawnej weryfikacji DNS (ochrona Anti-Lockout).
     */
    public function setPrimary($domainId)
    {
        $tenant = tenant();
        if (!$tenant || !$tenant->hasFeature('custom_domain')) {
            return redirect()->back()->with('error', 'Brak dostępu do modułu Własna Domena.');
        }

        if (self::isDemoTenant($tenant)) {
            return redirect()->back()->with('error', 'W środowisku demonstracyjnym zmiana domeny głównej jest wyłączona.');
        }

        $tenantId = (string) $tenant->id;

        $domain = TenantDomain::on('mysql')
            ->where('tenant_id', $tenantId)
            ->findOrFail($domainId);

        if ($domain->isCustom() && $domain->dns_status !== TenantDomain::DNS_VERIFIED) {
            return redirect()->back()->with(
                'error',
                "Nie można ustawić domeny {$domain->domain} jako głównej, dopóki rekordy DNS nie zostaną zweryfikowane (aktualny status: {$domain->dns_status})."
            );
        }

        TenantDomain::on('mysql')
            ->where('tenant_id', $tenantId)
            ->update(['is_primary' => false]);

        $domain->update(['is_primary' => true]);

        $this->recordTenantAudit(
            'domain.tenant_primary_set',
            "Właściciel lokalu {$tenantId} ustawił domenę {$domain->domain} jako główną (Primary)",
            $domain->domain,
            ['tenant_id' => $tenantId]
        );

        return redirect()->back()->with('success', "Adres {$domain->domain} został ustawiony jako główna domena Twojego lokalu.");
    }

    /**
     * Usunięcie własnej domeny przez właściciela lokalu (z automatycznym przywróceniem subdomeny systemowej jako głównej).
     */
    public function destroy(Request $request, $domainId)
    {
        $tenant = tenant();
        if (!$tenant) {
            abort(403);
        }

        if (self::isDemoTenant($tenant)) {
            return redirect()->back()->with('error', 'W środowisku demonstracyjnym odpinanie domen jest wyłączone.');
        }

        $tenantId = (string) $tenant->id;

        $domain = TenantDomain::on('mysql')
            ->where('tenant_id', $tenantId)
            ->findOrFail($domainId);

        if ($domain->isSubdomain()) {
            return redirect()->back()->with('error', 'Nie można usunąć podstawowej subdomeny systemowej lokalu.');
        }

        $hostname = $domain->domain;
        $wasPrimary = (bool) $domain->is_primary;
        $currentHost = strtolower($request->getHost());

        $domain->delete();

        $fallbackDomain = null;
        if ($wasPrimary) {
            $fallbackDomain = TenantDomain::on('mysql')
                ->where('tenant_id', $tenantId)
                ->orderByRaw("CASE WHEN type = 'subdomain' THEN 0 ELSE 1 END")
                ->orderBy('id')
                ->first();

            if ($fallbackDomain) {
                $fallbackDomain->update(['is_primary' => true]);
            }
        }

        $this->recordTenantAudit(
            'domain.tenant_custom_deleted',
            "Właściciel lokalu {$tenantId} odpiął własną domenę {$hostname}",
            $hostname,
            ['tenant_id' => $tenantId]
        );

        // Jeśli użytkownik przeglądał panel właśnie przez usuniętą domenę, przekieruj go bezpiecznie na subdomenę systemową
        if ($currentHost === strtolower($hostname) && $fallbackDomain) {
            $scheme = $request->getScheme();
            return redirect()->away("{$scheme}://{$fallbackDomain->domain}/admin/settings");
        }

        return redirect()->back()->with('success', "Własna domena {$hostname} została odpięta od lokalu.");
    }

    private function recordTenantAudit(string $action, string $description, string $targetId, array $changes = []): void
    {
        try {
            if (!class_exists(SuperAdminAuditLog::class)) {
                return;
            }

            $userEmail = auth()->user()?->email ?? 'tenant-admin';

            SuperAdminAuditLog::on('mysql')->create([
                'admin_email' => $userEmail,
                'action'      => $action,
                'target_type' => 'domain',
                'target_id'   => $targetId,
                'summary'     => $description,
                'changes'     => $changes,
                'ip_address'  => request()->ip(),
            ]);
        } catch (\Throwable $e) {
            // Nie przerywamy żądania lokalu przy błędzie zapisu logu audytowego
        }
    }
}