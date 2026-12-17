<?php

namespace App\Services;

use App\Models\AlertLog;
use App\Models\AlertRecipient;
use App\Models\Tenant;
use App\Models\TenantDomain;
use App\Models\TenantUsageStat;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

class OperationalAlertService
{
    public const DEDUP_HOURS = 24;

    /**
     * Skanuje platformę i wysyła alerty do subskrybowanych odbiorców z blokadą duplikatów (24h).
     */
    public static function evaluateAndNotify(): array
    {
        $recipients = AlertRecipient::on('mysql')
            ->where('is_active', true)
            ->get();

        if ($recipients->isEmpty()) {
            return [
                'incidents_found' => 0,
                'emails_sent'     => 0,
                'skipped_dedup'   => 0,
                'message'         => 'Brak aktywnych odbiorców alertów.',
            ];
        }

        $incidents = self::collectIncidents();
        $emailsSent = 0;
        $skippedDedup = 0;

        foreach ($incidents as $incident) {
            foreach ($recipients as $recipient) {
                if (! $recipient->wantsEvent($incident['event_type'])) {
                    continue;
                }

                // Anty-spam: sprawdź czy ten sam incydent był już wysłany na ten e-mail w ciągu ostatnich 24h
                $alreadySent = AlertLog::on('mysql')
                    ->where('incident_key', $incident['incident_key'])
                    ->where('recipient_email', $recipient->email)
                    ->where('sent_at', '>=', now()->subHours(self::DEDUP_HOURS))
                    ->exists();

                if ($alreadySent) {
                    $skippedDedup++;
                    continue;
                }

                $sent = self::sendEmail(
                    $recipient->email,
                    $recipient->name,
                    $incident['subject'],
                    $incident['summary'],
                    $incident['severity']
                );

                if ($sent) {
                    AlertLog::on('mysql')->create([
                        'incident_key'    => $incident['incident_key'],
                        'event_type'      => $incident['event_type'],
                        'severity'        => $incident['severity'],
                        'recipient_email' => $recipient->email,
                        'subject'         => $incident['subject'],
                        'summary'         => $incident['summary'],
                        'sent_at'         => now(),
                    ]);

                    $recipient->update(['last_notified_at' => now()]);
                    $emailsSent++;
                }
            }
        }

        return [
            'incidents_found' => count($incidents),
            'emails_sent'     => $emailsSent,
            'skipped_dedup'   => $skippedDedup,
            'message'         => "Wykryto incydentów: " . count($incidents) . ", wysłano alertów: {$emailsSent}, pominięto (anty-spam 24h): {$skippedDedup}.",
        ];
    }

    /**
     * Wysyła testowy alert na wskazany adres odbiorcy.
     */
    public static function sendTestAlert(AlertRecipient $recipient): bool
    {
        $eventLabels = collect($recipient->subscribed_events ?? [])
            ->map(fn ($key) => AlertRecipient::EVENT_TYPES[$key] ?? $key)
            ->implode(', ');

        $subject = '[TEST] Alert operacyjny InGastro HQ';
        $summary = "To jest wiadomość testowa z Centrum Alertów InGastro HQ.\n\n"
            . "Odbiorca: {$recipient->name} ({$recipient->email})\n"
            . "Aktywne subskrypcje: " . ($eventLabels ?: 'Brak zaznaczonych zdarzeń');

        $sent = self::sendEmail($recipient->email, $recipient->name, $subject, $summary, 'warning');

        if ($sent) {
            AlertLog::on('mysql')->create([
                'incident_key'    => 'test:' . $recipient->id . ':' . now()->timestamp,
                'event_type'      => 'test',
                'severity'        => 'warning',
                'recipient_email' => $recipient->email,
                'subject'         => $subject,
                'summary'         => $summary,
                'sent_at'         => now(),
            ]);
            $recipient->update(['last_notified_at' => now()]);
        }

        return $sent;
    }

    /**
     * Zbiera bieżące incydenty z bazy centralnej.
     */
    private static function collectIncidents(): array
    {
        $incidents = [];
        $tenantsMap = Tenant::on('mysql')->whereNull('archived_at')->get()->keyBy('id');

        // 1. Błędy fiskalne (24h) oraz krytycznie niski Health Score (< 40)
        $stats = TenantUsageStat::on('mysql')
            ->where('tenant_id', '!=', 'demo')
            ->get();

        foreach ($stats as $stat) {
            $tenant = $tenantsMap->get((string) $stat->tenant_id);
            if (! $tenant) {
                continue;
            }
            $label = $tenant->company_name ?: (string) $stat->tenant_id;

            if ((int) $stat->fiscal_errors_24h > 0) {
                $incidents[] = [
                    'incident_key' => "fiscal_errors:{$stat->tenant_id}",
                    'event_type'   => 'fiscal_errors',
                    'severity'     => 'critical',
                    'subject'      => "[KRYTYCZNY] Błędy fiskalne ({$stat->fiscal_errors_24h}) — {$label}",
                    'summary'      => "Lokal {$label} (ID: {$stat->tenant_id}) zgłosił {$stat->fiscal_errors_24h} błędów drukarki fiskalnej w ciągu ostatnich 24h.",
                ];
            }

            if ((int) $stat->health_score < 40) {
                $incidents[] = [
                    'incident_key' => "low_health_score:{$stat->tenant_id}",
                    'event_type'   => 'low_health_score',
                    'severity'     => 'warning',
                    'subject'      => "[UWAGA] Niski Health Score ({$stat->health_score}/100) — {$label}",
                    'summary'      => "Lokal {$label} (ID: {$stat->tenant_id}) ma krytycznie niski wynik Health Score ({$stat->health_score}/100). Ryzyko rezygnacji (churn) lub problemu technicznego.",
                ];
            }
        }

        // 2. Wygasający / błędny SSL oraz problemy DNS
        try {
            $problemDomains = TenantDomain::on('mysql')
                ->whereHas('tenant', fn ($q) => $q->whereNull('archived_at')->where('id', '!=', 'demo'))
                ->get();

            foreach ($problemDomains as $dom) {
                $dnsStatus = $dom->dns_status ?? TenantDomain::DNS_PENDING;
                $sslStatus = $dom->ssl_status ?? TenantDomain::SSL_PENDING;
                $daysLeft = $dom->ssl_days_remaining;

                if ($dnsStatus !== TenantDomain::DNS_VERIFIED) {
                    $incidents[] = [
                        'incident_key' => "dns_issues:{$dom->domain}",
                        'event_type'   => 'dns_issues',
                        'severity'     => $dnsStatus === 'error' ? 'critical' : 'warning',
                        'subject'      => "[DNS] Problem z domeną {$dom->domain} ({$dnsStatus})",
                        'summary'      => "Domena {$dom->domain} (lokal: {$dom->tenant_id}) ma nieprawidłowy status DNS: {$dnsStatus}. Szczegóły: " . ($dom->last_error ?: 'brak'),
                    ];
                }

                if ($sslStatus === 'error' || $sslStatus === 'expiring' || ($daysLeft !== null && $daysLeft < 14)) {
                    $daysText = $daysLeft !== null ? " (pozostało dni: {$daysLeft})" : '';
                    $incidents[] = [
                        'incident_key' => "ssl_expiring:{$dom->domain}",
                        'event_type'   => 'ssl_expiring',
                        'severity'     => $sslStatus === 'error' || ($daysLeft !== null && $daysLeft <= 3) ? 'critical' : 'warning',
                        'subject'      => "[SSL] Alert certyfikatu dla {$dom->domain}{$daysText}",
                        'summary'      => "Certyfikat SSL dla domeny {$dom->domain} (lokal: {$dom->tenant_id}) wymaga uwagi. Status: {$sslStatus}{$daysText}. Błąd: " . ($dom->last_error ?: 'brak'),
                    ];
                }
            }
        } catch (\Throwable $e) {
            // Kolumny domen mogą być w trakcie migracji
        }

        // 3. Nieudane zadania w kolejce (failed_jobs)
        try {
            if (Schema::connection('mysql')->hasTable('failed_jobs')) {
                $failedCount = DB::connection('mysql')->table('failed_jobs')->count();
                if ($failedCount > 0) {
                    $latestFailed = DB::connection('mysql')
                        ->table('failed_jobs')
                        ->orderByDesc('failed_at')
                        ->first();

                    $incidents[] = [
                        'incident_key' => "failed_jobs:count_{$failedCount}",
                        'event_type'   => 'failed_jobs',
                        'severity'     => 'critical',
                        'subject'      => "[KOLEJKA] Nieudane zadania w failed_jobs ({$failedCount})",
                        'summary'      => "W tabeli failed_jobs znajduje się {$failedCount} nieudanych zadań. Ostatnie niepowodzenie: " . ($latestFailed->failed_at ?? '—'),
                    ];
                }
            }
        } catch (\Throwable $e) {
        }

        return $incidents;
    }

    private static function sendEmail(string $toEmail, string $toName, string $subject, string $summary, string $severity): bool
    {
        $badgeColor = $severity === 'critical' ? '#dc2626' : '#d97706';
        $badgeLabel = $severity === 'critical' ? 'KRYTYCZNY' : 'OSTRZEŻENIE';

        $html = '<div style="font-family: sans-serif; max-width: 600px; margin: 0 auto; border: 1px solid #e2e8f0; border-radius: 12px; overflow: hidden;">'
            . '<div style="background: #0f172a; padding: 16px 20px; color: #ffffff;">'
            . '<span style="background:' . $badgeColor . '; color:#fff; font-size:11px; font-weight:bold; padding:3px 8px; border-radius:6px; margin-right:8px;">' . $badgeLabel . '</span>'
            . '<strong style="font-size:15px;">InGastro HQ — Monitoring</strong>'
            . '</div>'
            . '<div style="padding: 20px; color: #1e293b; font-size: 14px; line-height: 1.6;">'
            . nl2br(e($summary))
            . '<hr style="border:none; border-top:1px solid #e2e8f0; margin:18px 0;" />'
            . '<p style="font-size:12px; color:#64748b; margin:0;">Otrzymujesz tę wiadomość, ponieważ Twój adres jest zapisany w Centrum Alertów HQ (blokada duplikatów: ' . self::DEDUP_HOURS . 'h).</p>'
            . '</div></div>';

        try {
            Mail::html($html, function ($message) use ($toEmail, $toName, $subject) {
                $message->to($toEmail, $toName)->subject($subject);
            });

            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }
}