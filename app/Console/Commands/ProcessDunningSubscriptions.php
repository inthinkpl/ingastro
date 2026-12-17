<?php

namespace App\Console\Commands;

use App\Models\SuperAdminAuditLog;
use App\Models\Tenant;
use Illuminate\Console\Command;

class ProcessDunningSubscriptions extends Command
{
    protected $signature = 'billing:process-dunning';
    protected $description = 'Zawiesza lokale, którym wygasł okres karencji (grace period) po nieudanej płatności Stripe.';

    public function handle(): int
    {
        $expiredTenants = Tenant::on('mysql')
            ->where('subscription_status', 'past_due')
            ->whereNotNull('grace_period_ends_at')
            ->where('grace_period_ends_at', '<', now())
            ->get();

        foreach ($expiredTenants as $tenant) {
            $tenant->update([
                'subscription_status' => 'suspended',
            ]);

            SuperAdminAuditLog::record(
                'stripe.auto_suspended',
                "Automatycznie zawieszono lokal {$tenant->id} po wygaśnięciu grace period.",
                'tenant',
                (string) $tenant->id
            );
        }

        $this->info("Zawieszono lokali po wygaśnięciu grace period: {$expiredTenants->count()}.");

        return self::SUCCESS;
    }
}