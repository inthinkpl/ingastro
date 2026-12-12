<?php

namespace App\Console\Commands;

use App\Models\EmailTemplate;
use App\Models\Tenant;
use App\Services\SaaSMailer;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class CheckExpiringSubscriptions extends Command
{
    protected $signature = 'tenants:check-expiring-subscriptions
                            {--dry-run : Symulacja działania bez wysyłania e-maili i zapisu zmian}';

    protected $description = 'Sprawdza wygasające subskrypcje i triale tenantów (7, 3, 1 dzień przed końcem) oraz wysyła przypomnienia e-mail.';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $this->ensureDefaultEmailTemplates();

        $today = Carbon::today();
        $reminderDays = [7, 3, 1];

        $tenants = Tenant::on('mysql')
            ->with('domains')
            ->whereNull('archived_at')
            ->where('id', '!=', 'demo')
            ->whereNotNull('subscription_ends_at')
            ->whereIn('subscription_status', ['active', 'trialing', 'on_trial'])
            ->get();

        $sentCount = 0;
        $expiredCount = 0;

        foreach ($tenants as $tenant) {
            $endsAt = $tenant->subscription_ends_at instanceof \DateTimeInterface
                ? Carbon::instance($tenant->subscription_ends_at)->startOfDay()
                : Carbon::parse($tenant->subscription_ends_at)->startOfDay();

            $daysLeft = (int) $today->diffInDays($endsAt, false);
            $targetDateStr = $endsAt->format('Y-m-d');

            $isReminderDay = in_array($daysLeft, $reminderDays, true);
            $isJustExpired = $daysLeft < 0;

            if (!$isReminderDay && !$isJustExpired) {
                continue;
            }

            $reminderType = $isJustExpired ? 'expired' : "{$daysLeft}_days";

            $alreadySent = DB::connection('mysql')
                ->table('subscription_reminder_logs')
                ->where('tenant_id', (string) $tenant->id)
                ->where('reminder_type', $reminderType)
                ->where('target_end_date', $targetDateStr)
                ->exists();

            if ($alreadySent) {
                continue;
            }

            $contact = $this->resolveTenantContact($tenant);

            if (empty($contact['email'])) {
                $this->warn("[{$tenant->id}] Brak adresu e-mail administratora — pominięto.");
                continue;
            }

            $isTrial = in_array($tenant->subscription_status, ['trialing', 'on_trial'], true);
            $subLabel = $isTrial ? 'okres próbny (Trial)' : 'subskrypcja modułów InGastro';

            if ($isReminderDay) {
                $this->info("[{$tenant->id}] Przypomnienie ({$daysLeft} dni do końca: {$targetDateStr}) -> {$contact['email']}");

                if (!$dryRun) {
                    $sent = SaaSMailer::send('subscription_expiring', $contact['email'], [
                        'admin_name'        => $contact['admin_name'],
                        'restaurant_name'   => $contact['restaurant_name'],
                        'days_left'         => (string) $daysLeft,
                        'expires_at'        => $endsAt->format('d.m.Y'),
                        'subscription_type' => $subLabel,
                        'billing_url'       => $contact['billing_url'],
                    ]);

                    if ($sent) {
                        $this->recordLog((string) $tenant->id, $reminderType, $targetDateStr, $contact['email']);
                        $sentCount++;
                    }
                }
            } elseif ($isJustExpired) {
                $this->warn("[{$tenant->id}] Subskrypcja wygasła ({$targetDateStr}) -> zmiana statusu na expired + wysyłka e-maila.");

                if (!$dryRun) {
                    $tenant->update(['subscription_status' => 'expired']);

                    $sent = SaaSMailer::send('subscription_expired', $contact['email'], [
                        'admin_name'        => $contact['admin_name'],
                        'restaurant_name'   => $contact['restaurant_name'],
                        'expires_at'        => $endsAt->format('d.m.Y'),
                        'subscription_type' => $subLabel,
                        'billing_url'       => $contact['billing_url'],
                    ]);

                    if ($sent) {
                        $this->recordLog((string) $tenant->id, 'expired', $targetDateStr, $contact['email']);
                        $expiredCount++;
                    }
                }
            }
        }

        $this->line("Zakończono. Wysłane przypomnienia: {$sentCount}, wygasłe konta: {$expiredCount}.");

        return self::SUCCESS;
    }

    private function resolveTenantContact(Tenant $tenant): array
    {
        $domain = $tenant->domains->first()?->domain;
        $scheme = parse_url(config('app.url'), PHP_URL_SCHEME) ?: 'https';

        $data = [
            'admin_name'      => 'Właściciel',
            'restaurant_name' => $tenant->company_name ?: (string) $tenant->id,
            'email'           => null,
            'billing_url'     => $domain ? "{$scheme}://{$domain}/admin/settings" : config('app.url'),
        ];

        try {
            $tenant->run(function () use (&$data) {
                $admin = \App\Models\User::where('role', 'admin')->first();
                if ($admin) {
                    $data['admin_name'] = $admin->name;
                    $data['email'] = $admin->email;
                }

                $name = DB::table('system_settings')->where('key', 'restaurant_name')->value('value');
                if ($name) {
                    $data['restaurant_name'] = $name;
                }
            });
        } catch (\Throwable $e) {
        }

        return $data;
    }

    private function recordLog(string $tenantId, string $reminderType, string $targetDate, string $email): void
    {
        DB::connection('mysql')->table('subscription_reminder_logs')->insert([
            'tenant_id'       => $tenantId,
            'reminder_type'   => $reminderType,
            'target_end_date' => $targetDate,
            'sent_to_email'   => $email,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);
    }

    private function ensureDefaultEmailTemplates(): void
    {
        EmailTemplate::on('mysql')->firstOrCreate(
            ['event_key' => 'subscription_expiring'],
            [
                'name'                => 'Przypomnienie o wygasającej subskrypcji / Trialu',
                'subject'             => 'Twoja subskrypcja InGastro wygasa za {{days_left}} dni ({{restaurant_name}})',
                'body'                => "Cześć {{admin_name}},\n\nPrzypominamy, że Twój {{subscription_type}} dla lokalu {{restaurant_name}} wygasa dnia {{expires_at}} (pozostało dni: {{days_left}}).\n\nAby zachować ciągłość działania systemu POS, KDS oraz zamówień online, przedłuż subskrypcję w panelu lokalu:\n{{billing_url}}\n\nPozdrawiamy,\nZespół InGastro",
                'is_active'           => true,
                'available_variables' => [
                    'admin_name'        => 'Imię administratora lokalu',
                    'restaurant_name'   => 'Nazwa restauracji',
                    'days_left'         => 'Liczba dni do wygaśnięcia (7, 3 lub 1)',
                    'expires_at'        => 'Data wygaśnięcia (DD.MM.RRRR)',
                    'subscription_type' => 'Typ pakietu (Trial / Subskrypcja)',
                    'billing_url'       => 'Bezpośredni link do ustawień subskrypcji',
                ],
            ]
        );

        EmailTemplate::on('mysql')->firstOrCreate(
            ['event_key' => 'subscription_expired'],
            [
                'name'                => 'Powiadomienie o wygaśnięciu subskrypcji',
                'subject'             => 'Subskrypcja dla lokalu {{restaurant_name}} wygasła',
                'body'                => "Cześć {{admin_name}},\n\nTwój {{subscription_type}} dla lokalu {{restaurant_name}} wygasł w dniu {{expires_at}}.\n\nDostęp do modułów płatnych został tymczasowo ograniczony. Twoje dane pozostają bezpieczne — możesz w każdej chwili reaktywować wybrane moduły tutaj:\n{{billing_url}}\n\nPozdrawiamy,\nZespół InGastro",
                'is_active'           => true,
                'available_variables' => [
                    'admin_name'        => 'Imię administratora lokalu',
                    'restaurant_name'   => 'Nazwa restauracji',
                    'expires_at'        => 'Data wygaśnięcia (DD.MM.RRRR)',
                    'subscription_type' => 'Typ pakietu',
                    'billing_url'       => 'Bezpośredni link do odnowienia subskrypcji',
                ],
            ]
        );
    }
}