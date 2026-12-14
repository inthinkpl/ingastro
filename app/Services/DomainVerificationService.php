<?php

namespace App\Services;

use App\Models\Tenant;
use App\Models\TenantDomain;
use Illuminate\Support\Carbon;
use Throwable;

class DomainVerificationService
{
    /**
     * Zwraca docelowe rekordy DNS (CNAME oraz fallback A), na które właściciel lokalu
     * powinien skierować własną domenę.
     */
    public static function getDnsInstructions(Tenant $tenant, string $customDomain = ''): array
    {
        $cnameTarget = $tenant->getSystemSubdomainName();
        $centralHost = config('tenancy.central_domains')[0]
            ?? parse_url((string) config('app.url'), PHP_URL_HOST)
            ?? 'ingastro.pl';

        $serverIp = self::resolveServerIpv4($centralHost);
        $cleanDomain = self::normalizeDomain($customDomain);
        $parts = $cleanDomain !== '' ? explode('.', $cleanDomain) : [];
        $isApexDomain = count($parts) === 2; // np. restauracja.pl (wymaga A/ALIAS), subdomena np. zamow.restauracja.pl (CNAME)

        return [
            'cname_target'   => $cnameTarget,
            'server_ipv4'    => $serverIp,
            'central_host'   => $centralHost,
            'is_apex_domain' => $isApexDomain,
            'recommended_record' => $isApexDomain
                ? [
                    'type'  => 'A',
                    'host'  => '@',
                    'value' => $serverIp ?: 'Adres IP serwera SaaS',
                ]
                : [
                    'type'  => 'CNAME',
                    'host'  => $parts[0] ?? 'zamow',
                    'value' => $cnameTarget,
                ],
        ];
    }

    /**
     * Wykonuje pełną weryfikację DNS oraz certyfikatu SSL/TLS dla pojedynczej domeny tenanta
     * i zapisuje wynik w bazie centralnej.
     */
    public static function verifyDomain(TenantDomain $domain): array
    {
        $tenant = $domain->tenant ?? Tenant::on('mysql')->find($domain->tenant_id);
        $hostname = self::normalizeDomain((string) $domain->domain);

        $expectedCname = $tenant ? $tenant->getSystemSubdomainName() : '';
        $centralHost = config('tenancy.central_domains')[0]
            ?? parse_url((string) config('app.url'), PHP_URL_HOST)
            ?? 'ingastro.pl';
        $expectedServerIp = self::resolveServerIpv4($centralHost);

        // 1. Subdomena systemowa w środowisku lokalnym
        if ($domain->isSubdomain() && self::isLocalHost($hostname)) {
            $domain->update([
                'dns_status'     => TenantDomain::DNS_VERIFIED,
                'dns_checked_at' => now(),
                'dns_records'    => [
                    'mode'  => 'local_dev',
                    'cname' => [],
                    'a'     => ['127.0.0.1'],
                    'aaaa'  => [],
                ],
                'ssl_status'     => TenantDomain::SSL_ACTIVE,
                'ssl_issuer'     => 'Local Development Environment',
                'ssl_expires_at' => null,
                'last_error'     => null,
            ]);

            return [
                'domain'     => $hostname,
                'dns_status' => TenantDomain::DNS_VERIFIED,
                'ssl_status' => TenantDomain::SSL_ACTIVE,
                'message'    => "Subdomena lokalna {$hostname} jest aktywna w środowisku deweloperskim.",
            ];
        }

        // 2. Inspekcja rekordów DNS (CNAME, A, AAAA)
        $dnsResult = self::inspectDns($hostname, $expectedCname, $expectedServerIp, $domain->isSubdomain());

        // 3. Inspekcja certyfikatu SSL/TLS na porcie 443 (tylko jeśli DNS wskazuje na serwer lub domena odpowiada)
        $sslResult = self::inspectSslCertificate($hostname);

        $lastError = $dnsResult['error'] ?? $sslResult['error'] ?? null;

        $domain->update([
            'dns_status'     => $dnsResult['status'],
            'dns_checked_at' => now(),
            'dns_records'    => $dnsResult['records'],
            'ssl_status'     => $sslResult['status'],
            'ssl_issuer'     => $sslResult['issuer'],
            'ssl_expires_at' => $sslResult['expires_at'],
            'last_error'     => $lastError,
        ]);

        $summaryParts = [
            "Domena {$hostname}",
            "DNS: " . strtoupper($dnsResult['status']),
            "SSL: " . strtoupper($sslResult['status']),
        ];

        if ($lastError) {
            $summaryParts[] = $lastError;
        }

        return [
            'domain'     => $hostname,
            'dns_status' => $dnsResult['status'],
            'ssl_status' => $sslResult['status'],
            'message'    => implode(' · ', $summaryParts),
        ];
    }

    /**
     * Zbiorcza diagnostyka DNS & SSL dla wszystkich domen zarejestrowanych w platformie.
     */
    public static function verifyAllDomains(): array
    {
        $domains = TenantDomain::on('mysql')->with('tenant')->orderBy('id')->get();

        $checked = 0;
        $verified = 0;
        $issues = 0;

        foreach ($domains as $domain) {
            $res = self::verifyDomain($domain);
            $checked++;

            if ($res['dns_status'] === TenantDomain::DNS_VERIFIED && in_array($res['ssl_status'], [TenantDomain::SSL_ACTIVE, TenantDomain::SSL_EXPIRING], true)) {
                $verified++;
            } else {
                $issues++;
            }
        }

        return [
            'checked'  => $checked,
            'verified' => $verified,
            'issues'   => $issues,
        ];
    }

    /**
     * Normalizuje nazwę domeny (usuwa protokół, ścieżkę, port oraz białe znaki).
     */
    public static function normalizeDomain(string $raw): string
    {
        $value = mb_strtolower(trim($raw));
        $value = preg_replace('#^https?://#i', '', $value);
        $value = explode('/', $value)[0];
        $value = explode(':', $value)[0];

        return rtrim($value, '.');
    }

    private static function inspectDns(string $hostname, string $expectedCname, ?string $expectedServerIp, bool $isSystemSubdomain): array
    {
        $cnameRecords = [];
        $aRecords = [];
        $aaaaRecords = [];

        try {
            $rawCname = @dns_get_record($hostname, DNS_CNAME) ?: [];
            foreach ($rawCname as $rec) {
                if (!empty($rec['target'])) {
                    $cnameRecords[] = rtrim(mb_strtolower((string) $rec['target']), '.');
                }
            }

            $rawA = @dns_get_record($hostname, DNS_A) ?: [];
            foreach ($rawA as $rec) {
                if (!empty($rec['ip'])) {
                    $aRecords[] = (string) $rec['ip'];
                }
            }

            $rawAaaa = @dns_get_record($hostname, DNS_AAAA) ?: [];
            foreach ($rawAaaa as $rec) {
                if (!empty($rec['ipv6'])) {
                    $aaaaRecords[] = (string) $rec['ipv6'];
                }
            }
        } catch (Throwable $e) {
            return [
                'status'  => TenantDomain::DNS_ERROR,
                'records' => ['cname' => [], 'a' => [], 'aaaa' => []],
                'error'   => 'Błąd zapytania DNS: ' . $e->getMessage(),
            ];
        }

        // Fallback przez gethostbyname, gdy dns_get_record nie zwrócił A (np. CNAME spłaszczony przez Cloudflare)
        if (empty($aRecords)) {
            $resolved = @gethostbyname($hostname);
            if ($resolved && $resolved !== $hostname && filter_var($resolved, FILTER_VALIDATE_IP)) {
                $aRecords[] = $resolved;
            }
        }

        $recordsPayload = [
            'cname'           => array_values(array_unique($cnameRecords)),
            'a'               => array_values(array_unique($aRecords)),
            'aaaa'            => array_values(array_unique($aaaaRecords)),
            'expected_cname'  => $expectedCname,
            'expected_server' => $expectedServerIp,
        ];

        if (empty($cnameRecords) && empty($aRecords) && empty($aaaaRecords)) {
            return [
                'status'  => TenantDomain::DNS_PENDING,
                'records' => $recordsPayload,
                'error'   => 'Brak rekordów DNS (CNAME/A) w publicznych serwerach nazw — propagacja w toku lub brak wpisu.',
            ];
        }

        $expectedCnameClean = rtrim(mb_strtolower($expectedCname), '.');
        $cnameMatches = $expectedCnameClean !== '' && in_array($expectedCnameClean, $recordsPayload['cname'], true);
        $ipMatches = $expectedServerIp !== null && in_array($expectedServerIp, $recordsPayload['a'], true);

        if ($cnameMatches || $ipMatches || ($isSystemSubdomain && !empty($recordsPayload['a']))) {
            return [
                'status'  => TenantDomain::DNS_VERIFIED,
                'records' => $recordsPayload,
                'error'   => null,
            ];
        }

        $foundSummary = !empty($recordsPayload['cname'])
            ? 'CNAME -> ' . implode(', ', $recordsPayload['cname'])
            : 'A -> ' . implode(', ', $recordsPayload['a']);

        $expectedSummary = $expectedServerIp
            ? "CNAME {$expectedCnameClean} lub A {$expectedServerIp}"
            : "CNAME {$expectedCnameClean}";

        return [
            'status'  => TenantDomain::DNS_MISMATCH,
            'records' => $recordsPayload,
            'error'   => "Niezgodny cel DNS (wykryto: {$foundSummary}; oczekiwano: {$expectedSummary}).",
        ];
    }

    private static function inspectSslCertificate(string $hostname): array
    {
        if (self::isLocalHost($hostname)) {
            return [
                'status'     => TenantDomain::SSL_ACTIVE,
                'issuer'     => 'Localhost',
                'expires_at' => null,
                'error'      => null,
            ];
        }

        $context = stream_context_create([
            'ssl' => [
                'capture_peer_cert' => true,
                'verify_peer'       => false,
                'verify_peer_name'  => false,
                'SNI_enabled'       => true,
                'peer_name'         => $hostname,
            ],
        ]);

        $errno = 0;
        $errstr = '';
        $client = @stream_socket_client(
            "ssl://{$hostname}:443",
            $errno,
            $errstr,
            8,
            STREAM_CLIENT_CONNECT,
            $context
        );

        if (!$client) {
            return [
                'status'     => TenantDomain::SSL_PENDING,
                'issuer'     => null,
                'expires_at' => null,
                'error'      => 'Brak aktywnego certyfikatu SSL na porcie 443 (oczekiwanie na wystawienie certyfikatu HTTPS).',
            ];
        }

        $params = stream_context_get_params($client);
        fclose($client);

        $certResource = $params['options']['ssl']['peer_certificate'] ?? null;
        if (!$certResource) {
            return [
                'status'     => TenantDomain::SSL_ERROR,
                'issuer'     => null,
                'expires_at' => null,
                'error'      => 'Serwer odpowiedział na porcie 443, ale nie przesłał certyfikatu X.509.',
            ];
        }

        $parsed = @openssl_x509_parse($certResource);
        if (!is_array($parsed)) {
            return [
                'status'     => TenantDomain::SSL_ERROR,
                'issuer'     => null,
                'expires_at' => null,
                'error'      => 'Nie udało się odczytać struktury certyfikatu X.509.',
            ];
        }

        $issuer = (string) ($parsed['issuer']['O'] ?? $parsed['issuer']['CN'] ?? 'Nieznany wystawca SSL');
        $validFrom = isset($parsed['validFrom_time_t']) ? Carbon::createFromTimestamp((int) $parsed['validFrom_time_t']) : null;
        $validTo = isset($parsed['validTo_time_t']) ? Carbon::createFromTimestamp((int) $parsed['validTo_time_t']) : null;

        // Weryfikacja, czy certyfikat obejmuje tę domenę (CN lub SubjectAltName)
        $sanRaw = (string) ($parsed['extensions']['subjectAltName'] ?? '');
        $cn = mb_strtolower((string) ($parsed['subject']['CN'] ?? ''));
        $coveredDomains = [];

        if ($cn !== '') {
            $coveredDomains[] = $cn;
        }
        if ($sanRaw !== '' && preg_match_all('/DNS:([^,\s]+)/i', $sanRaw, $matches)) {
            foreach ($matches[1] as $sanHost) {
                $coveredDomains[] = mb_strtolower(trim($sanHost));
            }
        }

        $domainMatched = self::certificateCoversHostname($hostname, array_unique($coveredDomains));

        if (!$domainMatched) {
            return [
                'status'     => TenantDomain::SSL_ERROR,
                'issuer'     => $issuer,
                'expires_at' => $validTo,
                'error'      => "Certyfikat SSL ({$issuer}) nie obejmuje nazwy {$hostname}.",
            ];
        }

        if ($validFrom && $validFrom->isFuture()) {
            return [
                'status'     => TenantDomain::SSL_ERROR,
                'issuer'     => $issuer,
                'expires_at' => $validTo,
                'error'      => "Certyfikat SSL nie jest jeszcze ważny (od {$validFrom->format('Y-m-d')}).",
            ];
        }

        if ($validTo && $validTo->isPast()) {
            return [
                'status'     => TenantDomain::SSL_ERROR,
                'issuer'     => $issuer,
                'expires_at' => $validTo,
                'error'      => "Certyfikat SSL wygasł dnia {$validTo->format('Y-m-d')}!",
            ];
        }

        $daysLeft = $validTo ? (int) now()->diffInDays($validTo, false) : 90;
        $status = $daysLeft <= 14 ? TenantDomain::SSL_EXPIRING : TenantDomain::SSL_ACTIVE;

        return [
            'status'     => $status,
            'issuer'     => $issuer,
            'expires_at' => $validTo,
            'error'      => $status === TenantDomain::SSL_EXPIRING
                ? "Certyfikat SSL ({$issuer}) wygasa za {$daysLeft} dni ({$validTo?->format('Y-m-d')})."
                : null,
        ];
    }

    private static function certificateCoversHostname(string $hostname, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            if ($pattern === $hostname) {
                return true;
            }
            if (str_starts_with($pattern, '*.')) {
                $suffix = substr($pattern, 1); // np. .ingastro.pl
                if (str_ends_with($hostname, $suffix) && substr_count($hostname, '.') === substr_count($pattern, '.')) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function resolveServerIpv4(string $centralHost): ?string
    {
        $clean = self::normalizeDomain($centralHost);
        if ($clean === '' || self::isLocalHost($clean)) {
            return null;
        }

        $ip = @gethostbyname($clean);
        if ($ip && $ip !== $clean && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return $ip;
        }

        return null;
    }

    private static function isLocalHost(string $hostname): bool
    {
        return $hostname === 'localhost'
            || $hostname === '127.0.0.1'
            || str_ends_with($hostname, '.localhost')
            || str_ends_with($hostname, '.local')
            || str_ends_with($hostname, '.test');
    }
}