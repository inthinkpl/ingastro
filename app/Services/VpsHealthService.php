<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Redis;

class VpsHealthService
{
    private const BACKUP_DIR = 'app/private/tenant-backups';

    public function getVpsAndAuditData(): array
    {
        return [
            'vps'               => $this->getHardwareMetrics(),
            'services_ping'     => $this->getServicesPing(),
            'backup_audit'      => $this->auditBackupFreshness(),
            'production_checks' => $this->getProductionChecklist(),
        ];
    }

    public function getHardwareMetrics(): array
    {
        $load = function_exists('sys_getloadavg') ? sys_getloadavg() : [0.0, 0.0, 0.0];
        $cpuCores = 1;
        if (is_readable('/proc/cpuinfo')) {
            $count = substr_count((string) file_get_contents('/proc/cpuinfo'), 'processor');
            if ($count > 0) {
                $cpuCores = $count;
            }
        }

        $memTotalMb = 0.0;
        $memAvailableMb = 0.0;
        if (is_readable('/proc/meminfo')) {
            $meminfo = (string) file_get_contents('/proc/meminfo');
            if (preg_match('/MemTotal:\s+(\d+)\s+kB/i', $meminfo, $m)) {
                $memTotalMb = round(((int) $m[1]) / 1024, 1);
            }
            if (preg_match('/MemAvailable:\s+(\d+)\s+kB/i', $meminfo, $m)) {
                $memAvailableMb = round(((int) $m[1]) / 1024, 1);
            }
        }
        $memUsedMb = max(0.0, round($memTotalMb - $memAvailableMb, 1));
        $memPercent = $memTotalMb > 0 ? round(($memUsedMb / $memTotalMb) * 100, 1) : 0.0;

        $diskPath = storage_path();
        $diskTotal = @disk_total_space($diskPath) ?: 0;
        $diskFree = @disk_free_space($diskPath) ?: 0;
        $diskUsedPercent = $diskTotal > 0 ? round((($diskTotal - $diskFree) / $diskTotal) * 100, 1) : 0.0;

        return [
            'cpu_cores'         => $cpuCores,
            'load_1m'           => round((float) ($load[0] ?? 0), 2),
            'load_5m'           => round((float) ($load[1] ?? 0), 2),
            'load_15m'          => round((float) ($load[2] ?? 0), 2),
            'ram_total_mb'      => $memTotalMb,
            'ram_used_mb'       => $memUsedMb,
            'ram_used_percent'  => $memPercent,
            'disk_total_gb'     => round($diskTotal / 1024 / 1024 / 1024, 2),
            'disk_free_gb'      => round($diskFree / 1024 / 1024 / 1024, 2),
            'disk_used_percent' => $diskUsedPercent,
        ];
    }

    public function getServicesPing(): array
    {
        $mysqlOk = false;
        $mysqlMs = null;
        try {
            $t0 = microtime(true);
            DB::connection('mysql')->select('SELECT 1');
            $mysqlMs = round((microtime(true) - $t0) * 1000, 1);
            $mysqlOk = true;
        } catch (\Throwable) {
        }

        $redisOk = false;
        try {
            if (config('cache.default') === 'redis' || config('queue.default') === 'redis') {
                Redis::ping();
                $redisOk = true;
            } else {
                Cache::put('vps_ping_check', 'ok', 10);
                $redisOk = Cache::get('vps_ping_check') === 'ok';
            }
        } catch (\Throwable) {
        }

        $lastBeat = Cache::get('system:scheduler_heartbeat');
        $cronAlive = $lastBeat
            ? Carbon::parse($lastBeat)->greaterThan(now()->subMinutes(3))
            : false;

        return [
            'mysql_ok'     => $mysqlOk,
            'mysql_ms'     => $mysqlMs,
            'redis_ok'     => $redisOk,
            'cron_alive'   => $cronAlive,
            'cron_last_at' => $lastBeat ?: 'Brak pulsu (sprawdź crontab)',
        ];
    }

    public function auditBackupFreshness(): array
    {
        $dir = storage_path(self::BACKUP_DIR);
        $files = File::exists($dir) ? File::files($dir) : [];

        $activeTenants = Tenant::on('mysql')
            ->whereNull('archived_at')
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->toArray();

        $latestPerTenant = [];
        foreach ($files as $file) {
            if (preg_match('/^backup_([a-zA-Z0-9_-]+)_\d{4}-\d{2}-\d{2}/', $file->getFilename(), $m)) {
                $tId = $m[1];
                $mtime = $file->getMTime();
                if (!isset($latestPerTenant[$tId]) || $mtime > $latestPerTenant[$tId]) {
                    $latestPerTenant[$tId] = $mtime;
                }
            }
        }

        $threshold = now()->subHours(26)->timestamp;
        $staleTenants = [];

        foreach ($activeTenants as $tenantId) {
            $lastTs = $latestPerTenant[$tenantId] ?? null;
            if (!$lastTs || $lastTs < $threshold) {
                $staleTenants[] = [
                    'tenant_id'      => $tenantId,
                    'last_backup_at' => $lastTs ? Carbon::createFromTimestamp($lastTs)->format('Y-m-d H:i') : 'Brak kopii',
                ];
            }
        }

        return [
            'stale_tenants' => $staleTenants,
            'all_fresh'     => empty($staleTenants),
        ];
    }

    public function getProductionChecklist(): array
    {
        $appEnv = (string) config('app.env');
        $appDebug = (bool) config('app.debug');
        $appUrl = (string) config('app.url');
        $stripeSecret = (string) config('services.stripe.secret');
        $stripeWebhook = (string) config('services.stripe.webhook_secret');
        $queueDriver = (string) config('queue.default');
        $sessionSecure = (bool) config('session.secure');

        return [
            [
                'key'     => 'app_debug',
                'label'   => 'APP_DEBUG wyłączony (false)',
                'passed'  => $appDebug === false,
                'details' => $appDebug ? 'KRYTYCZNE: APP_DEBUG=true na produkcji!' : 'Wyłączony',
                'level'   => 'critical',
            ],
            [
                'key'     => 'https_session',
                'label'   => 'Wymuszone HTTPS (APP_URL + SESSION_SECURE_COOKIE)',
                'passed'  => str_starts_with($appUrl, 'https://') && ($appEnv !== 'production' || $sessionSecure),
                'details' => "{$appUrl} (secure_cookie: " . ($sessionSecure ? 'true' : 'false') . ')',
                'level'   => 'critical',
            ],
            [
                'key'     => 'async_queue',
                'label'   => 'Kolejki asynchroniczne (QUEUE_CONNECTION != sync)',
                'passed'  => $queueDriver !== 'sync',
                'details' => "Sterownik: {$queueDriver}",
                'level'   => 'critical',
            ],
            [
                'key'     => 'stripe_live',
                'label'   => 'Klucze produkcyjne Stripe (sk_live_ + whsec_)',
                'passed'  => str_starts_with($stripeSecret, 'sk_live_') && str_starts_with($stripeWebhook, 'whsec_'),
                'details' => str_starts_with($stripeSecret, 'sk_live_') ? 'Tryb LIVE aktywny' : 'Wykryto klucze testowe lub brak kluczy',
                'level'   => 'warning',
            ],
        ];
    }
}