<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

class PurgeArchivedTenants extends Command
{
    protected $signature = 'tenants:purge-archived';
    protected $description = 'Trwale usuwa z bazy i dysku tenantów przebywających w archiwum ponad 60 dni';

    public function handle(): int
    {
        $cutoffDate = Carbon::now()->subDays(60);

        $expiredTenants = Tenant::archived()
            ->where('archived_at', '<=', $cutoffDate)
            ->get();

        if ($expiredTenants->isEmpty()) {
            $this->info('Brak tenantów kwalifikujących się do usunięcia.');
            return Command::SUCCESS;
        }

        foreach ($expiredTenants as $tenant) {
            try {
                $tenantId = $tenant->id;
                $tenant->purgeCompletely();
                Log::info("Automatycznie usunięto tenanta po 60 dniach: {$tenantId}");
                $this->info("Usunięto tenanta: {$tenantId}");
            } catch (\Throwable $e) {
                Log::error("Błąd podczas czyszczenia tenanta {$tenant->id}: " . $e->getMessage());
                $this->error("Błąd przy tenantu {$tenant->id}: {$e->getMessage()}");
            }
        }

        return Command::SUCCESS;
    }
}