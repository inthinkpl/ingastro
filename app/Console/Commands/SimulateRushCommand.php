<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Actions\CreateOrderAction;
use App\Models\Product;
use App\Models\Ingredient;
use App\Models\Tenant;

class SimulateRushCommand extends Command
{
    protected $signature = 'demo:simulate-rush
                            {--tenant= : ID lub subdomena tenanta}
                            {--count=25 : Liczba zamówień do wygenerowania}';

    protected $description = 'Symuluje wzmożony ruch (tabakę) na KDS, POS i w dostawach dla wybranego tenanta';

    public function handle(CreateOrderAction $createOrderAction): int
    {
        $tenantIdentifier = $this->option('tenant');
        $count = max(1, (int) $this->option('count'));

        if ($tenantIdentifier && class_exists(Tenant::class)) {
            $tenant = Tenant::where('id', $tenantIdentifier)
                ->orWhereHas('domains', fn ($q) => $q->where('domain', 'like', "%{$tenantIdentifier}%"))
                ->first();

            if (!$tenant) {
                $this->error("Nie znaleziono tenanta: {$tenantIdentifier}");
                return self::FAILURE;
            }

            $tenant->run(fn () => $this->generateOrders($createOrderAction, $count));
        } else {
            $this->generateOrders($createOrderAction, $count);
        }

        return self::SUCCESS;
    }

    private function generateOrders(CreateOrderAction $createOrderAction, int $count): void
    {
        $products = Product::with(['variants', 'activeOptionGroups.activeOptions'])
            ->where('is_active', true)
            ->get()
            ->filter(fn ($p) => $p->variants->isNotEmpty())
            ->values();

        if ($products->isEmpty()) {
            $this->error('Brak aktywnych produktów z wariantami w bazie tenanta.');
            return;
        }

        $ingredients = Ingredient::all();
        $types = ['lokal', 'wynos', 'dostawa'];
        $payments = ['gotówka', 'karta', 'blik'];
        $streets = [
            'ul. Kościuszki 45/2',
            'ul. Noniewicza 18',
            'ul. Pułaskiego 72A',
            'ul. Mickiewicza 11',
            'ul. Reja 30/8',
        ];
        $notesPool = [
            null,
            null,
            'Proszę dzwonić domofonem 12',
            'Bez sztućców, dziękuję',
            'Sos osobno w pojemniczku',
            'Proszę mocno wypiec',
        ];

        $this->info("Generowanie {$count} zamówień testowych...");
        $bar = $this->output->createProgressBar($count);
        $bar->start();

        $created = 0;

        for ($i = 0; $i < $count; $i++) {
            $type = $types[array_rand($types)];
            $itemsCount = rand(1, 3);
            $itemsPayload = [];

            for ($j = 0; $j < $itemsCount; $j++) {
                $product = $products->random();
                $variant = $product->variants->random();

                // Dobór opcji zgodnie z wymaganiami produktu
                $selectedOptions = [];
                foreach ($product->activeOptionGroups as $group) {
                    $available = $group->activeOptions;
                    if ($available->isEmpty()) {
                        continue;
                    }

                    if ($group->is_required || rand(0, 1) === 1) {
                        $take = $group->selection_type === 'single'
                            ? 1
                            : min($available->count(), max(1, (int) ($group->min_selections ?: 1)));

                        foreach ($available->random($take) as $opt) {
                            $selectedOptions[] = [
                                'group_id'   => $group->id,
                                'group_name' => $group->name,
                                'option_id'  => $opt->id,
                                'name'       => $opt->name,
                                'price'      => (float) $opt->price_modifier,
                            ];
                        }
                    }
                }

                // Losowe modyfikatory EXTRA / BEZ
                $modifiers = [];
                if ($ingredients->isNotEmpty() && rand(0, 2) === 1) {
                    $ing = $ingredients->random();
                    $modifiers[] = [
                        'ingredient_id' => $ing->id,
                        'action'        => rand(0, 1) ? 'ADD' : 'REMOVE',
                    ];
                }

                $itemsPayload[] = [
                    'product_variant_id' => $variant->id,
                    'quantity'           => rand(1, 2),
                    'selected_options'   => $selectedOptions,
                    'modifiers'          => $modifiers,
                ];
            }

            try {
                $order = $createOrderAction->execute([
                    'type'             => $type,
                    'table_number'     => $type === 'lokal' ? rand(1, 15) : null,
                    'payment_method'   => $payments[array_rand($payments)],
                    'payment_status'   => $type === 'lokal' ? 'nieopłacone' : (rand(0, 1) ? 'opłacone' : 'nieopłacone'),
                    'phone'            => '50' . rand(1000000, 9999999),
                    'delivery_address' => $type === 'dostawa' ? $streets[array_rand($streets)] : null,
                    'notes'            => $notesPool[array_rand($notesPool)],
                    'source'           => $type === 'lokal' ? 'pos' : 'ecommerce',
                    'ignore_stock'     => true,
                    'items'            => $itemsPayload,
                ]);

                // Część zamówień przesuwamy od razu do realizacji na KDS
                $kdsStatus = ['nowe', 'nowe', 'w_przygotowaniu', 'gotowe'][array_rand(['nowe', 'nowe', 'w_przygotowaniu', 'gotowe'])];
                $order->update([
                    'status'     => $kdsStatus,
                    'created_at' => now()->subMinutes(rand(1, 35)),
                ]);

                $created++;
            } catch (\Throwable $e) {
                $this->newLine();
                $this->warn("Pominięto zamówienie #{$i}: " . $e->getMessage());
            }

            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);
        $this->info("Gotowe! Utworzono {$created} zamówień testowych.");
    }
}