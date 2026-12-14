<?php

namespace App\Console\Commands;

use App\Models\SuperAdminAuditLog;
use App\Models\Tenant;
use App\Services\TenantDatabaseBackupService;
use Illuminate\Console\Command;

class BackupAllTenantsCommand extends Command
{
    /**
     * Sygnatura komendy Artisan
     */
    protected $signature = 'tenants:backup-all
                            {--retention=14 : Liczba dni przechowywania kopii zapasowych SQL przed ich automatycznym usunięciem}
                            {--include-demo : Uwzględnij również środowisko demonstracyjne (demo)}';

    /**
     * Opis komendy
     */
    protected $description = 'Tworzy kopie zapasowe SQL baz danych wszystkich lokali i usuwa pliki starsze niż zadany okres retencji';

    public function handle(): int
    {
        $retentionDays = max(1, (int) $this->option('retention'));
        $includeDemo = (bool) $this->option('include-demo');

        $query = Tenant::on('mysql')->orderBy('id');
        if (!$includeDemo) {
            $query->where('id', '!=', 'demo');
        }

        $tenants = $query->get();

        if ($tenants->isEmpty()) {
            $this->info('Brak lokali do wykonania kopii zapasowej.');
        }

        $successCount = 0;
        $failedCount = 0;
        $totalSizeMb = 0.0;
        $errors = [];

        foreach ($tenants as $tenant) {
            try {
                $result = TenantDatabaseBackupService::createBackupForTenant($tenant);
                $successCount++;
                $totalSizeMb += (float) $result['size_mb'];

                $this->line("✔ [{$tenant->id}] Utworzono {$result['filename']} ({$result['size_mb']} MB, {$result['method']})");
            } catch (\Throwable $e) {
                $failedCount++;
                $errors[$tenant->id] = $e->getMessage();

                $this->error("✖ [{$tenant->id}] Błąd kopii zapasowej: " . $e->getMessage());
            }
        }

        $pruned = TenantDatabaseBackupService::pruneOldBackups($retentionDays);
        $totalSizeMb = round($totalSizeMb, 2);

        if ($pruned['deleted_count'] > 0) {
            $this->line("🧹 Retencja ({$retentionDays} dni): usunięto {$pruned['deleted_count']} starych plików (zwolniono {$pruned['freed_mb']} MB).");
        } else {
            $this->line("🧹 Retencja ({$retentionDays} dni): brak przeterminowanych kopii do usunięcia.");
        }

        try {
            SuperAdminAuditLog::on('mysql')->create([
                'admin_email' => 'system@cron',
                'action'      => 'database.scheduled_backup',
                'target_type' => 'database',
                'target_id'   => 'tenants:backup-all',
                'summary'     => "Nocny backup baz tenantów: sukces {$successCount}, błędy {$failedCount}, usunięto starych: {$pruned['deleted_count']} (retencja {$retentionDays} dni)",
                'changes'     => [
                    'success_count'   => $successCount,
                    'failed_count'    => $failedCount,
                    'total_size_mb'   => $totalSizeMb,
                    'retention_days'  => $retentionDays,
                    'pruned_count'    => $pruned['deleted_count'],
                    'pruned_freed_mb' => $pruned['freed_mb'],
                    'errors'          => $errors,
                ],
                'ip_address'  => '127.0.0.1',
            ]);
        } catch (\Throwable $e) {
            // Nie przerywamy komendy, jeśli zapis do dziennika audytu się nie powiedzie
        }

        $this->info("Zakończono: utworzono {$successCount} kopii ({$totalSizeMb} MB), błędów: {$failedCount}.");

        return $failedCount > 0 ? self::FAILURE : self::SUCCESS;
    }
}