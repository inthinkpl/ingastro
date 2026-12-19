<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\VpsHealthService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SystemHealthCheckCommand extends Command
{
    protected $signature = 'system:health-check {--notify : Wyślij alert e-mail do Super Admina przy wykryciu anomalii}';

    protected $description = 'Strażnik VPS: sprawdza dysk, RAM, MySQL/Redis, kolejki oraz świeżość kopii w tenant-backups';

    public function handle(VpsHealthService $healthService): int
    {
        $data = $healthService->getVpsAndAuditData();
        $alerts = [];

        if ($data['vps']['disk_used_percent'] >= 85.0) {
            $alerts[] = sprintf('Mało miejsca na dysku VPS: %.1f%% zajęte (wolne %.2f GB).', $data['vps']['disk_used_percent'], $data['vps']['disk_free_gb']);
        }

        if ($data['vps']['ram_total_mb'] > 0 && $data['vps']['ram_used_percent'] >= 90.0) {
            $alerts[] = sprintf('Wysokie zużycie RAM: %.1f%% (%.0f / %.0f MB).', $data['vps']['ram_used_percent'], $data['vps']['ram_used_mb'], $data['vps']['ram_total_mb']);
        }

        if (!$data['services_ping']['mysql_ok']) {
            $alerts[] = 'Brak połączenia z centralną bazą MySQL!';
        }

        if (!$data['services_ping']['redis_ok']) {
            $alerts[] = 'Błąd połączenia z serwerem Redis / Cache!';
        }

        $failed24h = DB::connection('mysql')->table('failed_jobs')
            ->where('failed_at', '>=', now()->subDay())
            ->count();
        if ($failed24h > 0) {
            $alerts[] = "Wykryto {$failed24h} nieudanych zadań w failed_jobs w ciągu ostatnich 24h.";
        }

        if (!$data['backup_audit']['all_fresh']) {
            $missing = collect($data['backup_audit']['stale_tenants'])->pluck('tenant_id')->implode(', ');
            $alerts[] = "Brak świeżej kopii zapasowej (>26h) w tenant-backups dla lokali: {$missing}.";
        }

        if (empty($alerts)) {
            $this->info('VPS Health OK.');
            return self::SUCCESS;
        }

        Log::warning('InGastro VPS Health Alert', ['alerts' => $alerts]);

        if ($this->option('notify') && Cache::add('system:health_alert_cooldown', true, now()->addHours(2))) {
            $adminEmail = config('mail.admin_alert_email') ?: config('mail.from.address');
            if ($adminEmail) {
                Mail::raw(
                    "Alerty produkcyjne InGastro (" . config('app.url') . "):\n\n- " . implode("\n- ", $alerts),
                    fn ($m) => $m->to($adminEmail)->subject('[ALERT VPS] InGastro — ostrzeżenie infrastruktury')
                );
            }
        }

        return self::FAILURE;
    }
}