<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use App\Models\Order;
use App\Models\Tenant;

class ClearDemoOrdersCommand extends Command
{
    protected $signature = 'demo:clear-orders
                            {--tenant= : ID lub subdomena tenanta}
                            {--all : Usuń WSZYSTKIE zamówienia z bazy tenanta (nie tylko testowe)}
                            {--force : Pomiń pytanie o potwierdzenie}';

    protected $description = 'Usuwa wygenerowane zamówienia testowe (lub wszystkie zamówienia) z bazy tenanta';

    public function handle(): int
    {
        $tenantIdentifier = $this->option('tenant');

        if ($tenantIdentifier && class_exists(Tenant::class)) {
            $tenant = Tenant::where('id', $tenantIdentifier)
                ->orWhereHas('domains', fn ($q) => $q->where('domain', 'like', "%{$tenantIdentifier}%"))
                ->first();

            if (!$tenant) {
                $this->error("Nie znaleziono tenanta: {$tenantIdentifier}");
                return self::FAILURE;
            }

            $tenant->run(fn () => $this->clearOrders($tenant->id));
        } else {
            $this->clearOrders('bieżący');
        }

        return self::SUCCESS;
    }

    private function clearOrders(string $tenantLabel): void
    {
        $clearAll = (bool) $this->option('all');

        $query = Order::query();

        if (!$clearAll) {
            $demoStreets = [
                'ul. Kościuszki 45/2',
                'ul. Noniewicza 18',
                'ul. Pułaskiego 72A',
                'ul. Mickiewicza 11',
                'ul. Reja 30/8',
            ];

            $demoNotes = [
                'Proszę dzwonić domofonem 12',
                'Bez sztućców, dziękuję',
                'Sos osobno w pojemniczku',
                'Proszę mocno wypiec',
            ];

            $query->where(function ($q) use ($demoStreets, $demoNotes) {
                $q->where('phone', 'regexp', '^50[0-9]{7}$')
                  ->orWhereIn('delivery_address', $demoStreets)
                  ->orWhereIn('notes', $demoNotes);
            });
        }

        $count = $query->count();

        if ($count === 0) {
            $this->info("Brak zamówień do usunięcia u tenanta [{$tenantLabel}].");
            return;
        }

        $scopeLabel = $clearAll ? 'WSZYSTKICH zamówień' : 'zamówień testowych';

        if (!$this->option('force') && !$this->confirm("Czy na pewno usunąć {$count} {$scopeLabel} u tenanta [{$tenantLabel}]?")) {
            $this->warn('Anulowano.');
            return;
        }

        DB::transaction(function () use ($query) {
            $orderIds = (clone $query)->pluck('id');

            if ($orderIds->isEmpty()) {
                return;
            }

            $itemIds = DB::table('order_items')
                ->whereIn('order_id', $orderIds)
                ->pluck('id');

            if ($itemIds->isNotEmpty()) {
                DB::table('order_modifiers')->whereIn('order_item_id', $itemIds)->delete();
                DB::table('order_items')->whereIn('id', $itemIds)->delete();
            }

            Order::whereIn('id', $orderIds)->delete();
        });

        $this->info("Usunięto {$count} {$scopeLabel} u tenanta [{$tenantLabel}].");
    }
}