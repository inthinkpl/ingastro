<?php

namespace App\Console\Commands;

use App\Models\DeliveryZone;
use App\Models\Ingredient;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Promotion;
use App\Models\SystemSetting;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Stancl\Tenancy\Database\Models\Domain;

class ResetDemoTenant extends Command
{
    protected $signature = 'demo:reset';
    protected $description = 'Resetuje i zasila przykładowymi danymi interaktywne konto demo (co 3h)';

    public function handle(): int
    {
        $centralHost = parse_url(config('app.url'), PHP_URL_HOST) ?: 'ingastro.pl';
        $demoDomain = 'demo.' . preg_replace('/^www\./', '', $centralHost);

        $allFeatures = [
            'pos',
            'shop',
            'qr_ordering',
            'kds',
            'delivery',
            'inventory_bom',
            'loyalty',
            'rcp',
            'pyszne_integration',
            'multi_location',
        ];

        $existingDomain = Domain::where('domain', $demoDomain)->first();
        $tenant = $existingDomain?->tenant ?? Tenant::find('demo');

        if (!$tenant) {
            $tenant = Tenant::create([
                'id' => 'demo',
                'name' => 'InGastro Demo Pizzeria & Bistro',
                'enabled_features' => $allFeatures,
            ]);
        } else {
            $tenant->update([
                'name' => 'InGastro Demo Pizzeria & Bistro',
                'enabled_features' => $allFeatures,
            ]);
        }

        if (!$existingDomain && !$tenant->domains()->where('domain', $demoDomain)->exists()) {
            $tenant->domains()->create(['domain' => $demoDomain]);
        }

        $tenant->run(function () {
            Schema::disableForeignKeyConstraints();

            $tablesToTruncate = [
                'work_shifts',
                'order_item_modifiers',
                'order_items',
                'orders',
                'promotions',
                'product_option_group_product',
                'product_options',
                'product_option_groups',
                'ingredient_variant',
                'product_variants',
                'products',
                'ingredients',
                'delivery_zones',
            ];

            foreach ($tablesToTruncate as $table) {
                if (Schema::hasTable($table)) {
                    DB::table($table)->truncate();
                }
            }

            Schema::enableForeignKeyConstraints();

            // 1. Użytkownicy Demo (Kierownik + Kucharz dla podglądu zespołu w RCP)
            $userCols = Schema::getColumnListing('users');

            $adminData = array_filter([
                'name' => 'Kierownik Demo',
                'password' => Hash::make('demo1234'),
                'role' => 'admin',
                'hourly_rate' => 38.00,
                'email_verified_at' => now(),
            ], fn ($key) => in_array($key, $userCols, true), ARRAY_FILTER_USE_KEY);

            $demoAdmin = User::updateOrCreate(
                ['email' => 'demo@ingastro.pl'],
                $adminData
            );

            $chefData = array_filter([
                'name' => 'Marek (Pizzaiolo)',
                'password' => Hash::make('demo1234'),
                'role' => 'chef',
                'hourly_rate' => 32.00,
                'email_verified_at' => now(),
            ], fn ($key) => in_array($key, $userCols, true), ARRAY_FILTER_USE_KEY);

            $demoChef = User::updateOrCreate(
                ['email' => 'kucharz@ingastro.pl'],
                $chefData
            );

            // 1B. Aktywne zmiany w RCP (z dopasowaniem do ENUM kolumny status)
            if (class_exists(\App\Models\WorkShift::class) && Schema::hasTable('work_shifts')) {
                $shiftCols = Schema::getColumnListing('work_shifts');

                $activeShiftStatus = null;
                $statusCol = DB::selectOne("SHOW COLUMNS FROM `work_shifts` WHERE Field = 'status'");
                if ($statusCol && isset($statusCol->Type) && str_starts_with(strtolower($statusCol->Type), 'enum(')) {
                    preg_match_all("/'([^']+)'/", $statusCol->Type, $enumMatches);
                    $allowedStatuses = $enumMatches[1] ?? [];
                    $preferred = ['aktywna', 'w_trakcie', 'rozpoczeta', 'working', 'active', 'open'];
                    $activeShiftStatus = collect($preferred)->first(fn ($s) => in_array($s, $allowedStatuses, true))
                        ?? ($statusCol->Default ?: ($allowedStatuses[0] ?? null));
                } elseif ($statusCol && $statusCol->Default !== null) {
                    $activeShiftStatus = $statusCol->Default;
                }

                $threeHoursAgo = now()->subHours(3);
                $adminClockIn = $threeHoursAgo->isToday()
                    ? $threeHoursAgo
                    : now()->startOfDay()->addMinutes(15);

                $twoHoursAgo = now()->subHours(2)->subMinutes(10);
                $chefClockIn = $twoHoursAgo->isToday()
                    ? $twoHoursAgo
                    : now()->startOfDay()->addMinutes(30);

                $createShift = function (array $payload) use ($shiftCols, $activeShiftStatus) {
                    if ($activeShiftStatus !== null) {
                        $payload['status'] = $activeShiftStatus;
                    }
                    $filtered = array_filter(
                        $payload,
                        fn ($key) => in_array($key, $shiftCols, true),
                        ARRAY_FILTER_USE_KEY
                    );
                    \App\Models\WorkShift::forceCreate($filtered);
                };

                $createShift([
                    'user_id' => $demoAdmin->id,
                    'clock_in' => $adminClockIn,
                    'clock_out' => null,
                    'break_minutes' => 15,
                    'hourly_rate' => 38.00,
                ]);

                $createShift([
                    'user_id' => $demoChef->id,
                    'clock_in' => $chefClockIn,
                    'clock_out' => null,
                    'break_minutes' => 0,
                    'hourly_rate' => 32.00,
                ]);
            }

            // 2. Ustawienia lokalu, adres i Mini-CMS
            $settings = [
                'restaurant_name' => 'Bella Napoli Demo',
                'restaurant_address' => 'ul. Marszałkowska 14, 00-590 Warszawa',
                'restaurant_phone' => '+48 500 600 700',
                'restaurant_email' => 'demo@ingastro.pl',
                'is_ecommerce_active' => '1',
                'ecommerce_paused_until' => '',
                'min_order_amount' => '35.00',
                'free_delivery_enabled' => '1',
                'free_delivery_min_amount' => '70.00',
                'upsell_enabled' => '1',
                'half_half_enabled' => '1',
                'cms_hero_badge' => 'Prawdziwy piec opalany drewnem • Dostawa w 35 min',
                'cms_hero_title' => 'Bella Napoli – Najlepsza Pizza i Burgery w Mieście',
                'cms_hero_subtitle' => 'Zamów bezpośrednio online bez prowizji portali i odbierz darmowe dania w naszych promocjach!',
            ];

            foreach ($settings as $key => $value) {
                SystemSetting::set($key, $value);
            }

            // 3. Strefy dostaw
            if (Schema::hasTable('delivery_zones')) {
                DeliveryZone::create([
                    'name' => 'Strefa 1 – Centrum (do 4 km)',
                    'min_order_amount' => 35.00,
                    'delivery_fee' => 5.00,
                    'free_delivery_from' => 70.00,
                    'is_active' => true,
                ]);

                DeliveryZone::create([
                    'name' => 'Strefa 2 – Przedmieścia (4–8 km)',
                    'min_order_amount' => 50.00,
                    'delivery_fee' => 10.00,
                    'free_delivery_from' => 100.00,
                    'is_active' => true,
                ]);
            }

            // 4. Surowce magazynowe (BOM + wycena magazynu)
            $ingCols = Schema::getColumnListing('ingredients');
            $createIngredient = function (array $payload) use ($ingCols) {
                $filtered = array_filter(
                    $payload,
                    fn ($key) => in_array($key, $ingCols, true),
                    ARRAY_FILTER_USE_KEY
                );
                return Ingredient::forceCreate($filtered);
            };

            $flour = $createIngredient([
                'name' => 'Mąka Caputo 00',
                'unit' => 'kg',
                'stock_main' => 50,
                'stock_local' => 20,
                'min_stock_local' => 10,
                'price' => 6.50,
                'purchase_price' => 6.50,
                'extra_price' => 0,
            ]);

            $cheese = $createIngredient([
                'name' => 'Ser Mozzarella Fior di Latte',
                'unit' => 'kg',
                'stock_main' => 25,
                'stock_local' => 10,
                'min_stock_local' => 8,
                'price' => 28.00,
                'purchase_price' => 28.00,
                'extra_price' => 5.00,
            ]);

            $salami = $createIngredient([
                'name' => 'Salami Spianata Piccante',
                'unit' => 'kg',
                'stock_main' => 12,
                'stock_local' => 5,
                'min_stock_local' => 4,
                'price' => 45.00,
                'purchase_price' => 45.00,
                'extra_price' => 6.00,
            ]);

            // 5. Produkty i warianty
            $margherita = Product::create([
                'name' => 'Pizza Margherita',
                'category' => 'Pizza',
                'description' => 'Sos z pomidorów San Marzano DOP, świeża mozzarella Fior di Latte, bazylia, oliwa extra virgin.',
                'image' => 'https://images.unsplash.com/photo-1574071318508-1cdbab80d002?auto=format&fit=crop&w=800&q=80',
                'is_active' => true,
            ]);
            $margheritaSmall = ProductVariant::create([
                'product_id' => $margherita->id,
                'size_name' => 'Mała (30 cm)',
                'price' => 29.00,
                'is_active' => true,
            ]);
            $margheritaLarge = ProductVariant::create([
                'product_id' => $margherita->id,
                'size_name' => 'Duża (40 cm)',
                'price' => 39.00,
                'is_active' => true,
            ]);

            $diavola = Product::create([
                'name' => 'Pizza Diavola',
                'category' => 'Pizza',
                'description' => 'Sos pomidorowy, mozzarella, włoskie salami piccante, papryczki jalapeno, czerwona cebula.',
                'image' => 'https://images.unsplash.com/photo-1628840042765-356cda07504e?auto=format&fit=crop&w=800&q=80',
                'is_active' => true,
            ]);
            ProductVariant::create([
                'product_id' => $diavola->id,
                'size_name' => 'Mała (30 cm)',
                'price' => 35.00,
                'is_active' => true,
            ]);
            $diavolaLarge = ProductVariant::create([
                'product_id' => $diavola->id,
                'size_name' => 'Duża (40 cm)',
                'price' => 46.00,
                'is_active' => true,
            ]);

            $burger = Product::create([
                'name' => 'Classic Smash Burger',
                'category' => 'Burgery',
                'description' => '200g sezonowanej wołowiny, podwójny cheddar, pikle, karmelizowana cebula, autorski sos firmowy.',
                'image' => 'https://images.unsplash.com/photo-1568901346375-23c9450c58cd?auto=format&fit=crop&w=800&q=80',
                'is_active' => true,
            ]);
            $burgerVariant = ProductVariant::create([
                'product_id' => $burger->id,
                'size_name' => 'Porcja 380g',
                'price' => 36.00,
                'is_active' => true,
            ]);

            // Wymagany wybór stopnia wysmażenia mięsa dla burgera
            $groupRelationMethod = method_exists($burger, 'optionGroups')
                ? 'optionGroups'
                : (method_exists($burger, 'activeOptionGroups') ? 'activeOptionGroups' : null);

            if ($groupRelationMethod) {
                $groupRelation = $burger->{$groupRelationMethod}();
                $groupModel = $groupRelation->getRelated();
                $groupTable = $groupModel->getTable();

                if ($groupRelation instanceof BelongsToMany && Schema::hasTable($groupRelation->getTable())) {
                    Schema::disableForeignKeyConstraints();
                    DB::table($groupRelation->getTable())->truncate();
                    Schema::enableForeignKeyConstraints();
                }

                if (Schema::hasTable($groupTable)) {
                    $groupCols = Schema::getColumnListing($groupTable);

                    $rawGroupPayload = [
                        'name' => 'Stopień wysmażenia mięsa',
                        'title' => 'Stopień wysmażenia mięsa',
                        'type' => 'single',
                        'selection_type' => 'single',
                        'is_required' => true,
                        'required' => true,
                        'min_selections' => 1,
                        'min_select' => 1,
                        'max_selections' => 1,
                        'max_select' => 1,
                        'sort_order' => 1,
                        'is_active' => true,
                    ];

                    if ($groupRelation instanceof HasMany) {
                        $rawGroupPayload[$groupRelation->getForeignKeyName()] = $burger->id;
                    }

                    $groupPayload = array_filter(
                        $rawGroupPayload,
                        fn ($key) => in_array($key, $groupCols, true),
                        ARRAY_FILTER_USE_KEY
                    );

                    $donenessGroup = $groupModel->newInstance();
                    $donenessGroup->forceFill($groupPayload)->save();

                    if ($groupRelation instanceof BelongsToMany) {
                        $groupRelation->sync([$donenessGroup->id]);
                    }

                    $optRelationMethod = method_exists($donenessGroup, 'options')
                        ? 'options'
                        : (method_exists($donenessGroup, 'activeOptions') ? 'activeOptions' : null);

                    if ($optRelationMethod) {
                        $optRelation = $donenessGroup->{$optRelationMethod}();
                        $optModel = $optRelation->getRelated();
                        $optTable = $optModel->getTable();

                        if (Schema::hasTable($optTable)) {
                            $optCols = Schema::getColumnListing($optTable);

                            $donenessLevels = [
                                'Medium Rare (lekko krwisty)',
                                'Medium (średnio wysmażony)',
                                'Medium Well (dobrze wysmażony)',
                                'Well Done (mocno wysmażony)',
                            ];

                            $attachedOptionIds = [];

                            foreach ($donenessLevels as $index => $label) {
                                $rawOptPayload = [
                                    'name' => $label,
                                    'title' => $label,
                                    'price' => 0.00,
                                    'extra_price' => 0.00,
                                    'price_modifier' => 0.00,
                                    'sort_order' => $index + 1,
                                    'is_active' => true,
                                ];

                                if ($optRelation instanceof HasMany) {
                                    $rawOptPayload[$optRelation->getForeignKeyName()] = $donenessGroup->id;
                                }

                                $optPayload = array_filter(
                                    $rawOptPayload,
                                    fn ($key) => in_array($key, $optCols, true),
                                    ARRAY_FILTER_USE_KEY
                                );

                                $optInstance = $optModel->newInstance();
                                $optInstance->forceFill($optPayload)->save();
                                $attachedOptionIds[] = $optInstance->id;
                            }

                            if ($optRelation instanceof BelongsToMany) {
                                $optRelation->sync($attachedOptionIds);
                            }
                        }
                    }
                }
            }

            $cola = Product::create([
                'name' => 'Coca-Cola 0,5L',
                'category' => 'Napoje',
                'description' => 'Schłodzony napój gazowany w butelce 500 ml.',
                'image' => 'https://images.unsplash.com/photo-1622483767028-3f66f32aef97?auto=format&fit=crop&w=800&q=80',
                'is_active' => true,
            ]);
            $colaVariant = ProductVariant::create([
                'product_id' => $cola->id,
                'size_name' => '0,5 L',
                'price' => 9.00,
                'is_active' => true,
            ]);

            // Powiązanie receptur BOM dla pizzy
            if (Schema::hasTable('ingredient_variant') && method_exists($margheritaLarge, 'ingredients')) {
                $margheritaLarge->ingredients()->sync([
                    $flour->id => ['amount_needed' => 0.30],
                    $cheese->id => ['amount_needed' => 0.18],
                ]);

                $diavolaLarge->ingredients()->sync([
                    $flour->id => ['amount_needed' => 0.30],
                    $cheese->id => ['amount_needed' => 0.18],
                    $salami->id => ['amount_needed' => 0.10],
                ]);
            }

            // 6. Dwie aktywne promocje widoczne w sekcji HERO
            if (Schema::hasTable('promotions')) {
                $promoColumns = Schema::getColumnListing('promotions');

                $buildPromoData = function (array $payload) use ($promoColumns) {
                    return array_filter(
                        $payload,
                        fn ($key) => in_array($key, $promoColumns, true),
                        ARRAY_FILTER_USE_KEY
                    );
                };

                Promotion::create($buildPromoData([
                    'name' => 'Uczta Pizzy 2 + 1 Gratis',
                    'type' => 'free_product',
                    'required_category' => 'Pizza',
                    'required_size_name' => 'Duża (40 cm)',
                    'min_quantity' => 2,
                    'reward_variant_id' => $margheritaSmall->id,
                    'reward_quantity' => 1,
                    'value' => 0,
                    'is_active' => true,
                ]));

                Promotion::create($buildPromoData([
                    'name' => 'Zestaw Burgerowy z Napojem',
                    'type' => 'free_product',
                    'required_category' => 'Burgery',
                    'required_size_name' => 'Dowolny',
                    'min_quantity' => 2,
                    'reward_variant_id' => $colaVariant->id,
                    'reward_quantity' => 1,
                    'value' => 0,
                    'is_active' => true,
                ]));
            }

            // 7. Przykładowe zamówienia na KDS i POS
            $orderCols = Schema::getColumnListing('orders');
            $itemCols = Schema::getColumnListing('order_items');

            $createOrder = function (array $data) use ($orderCols) {
                $filtered = array_filter(
                    $data,
                    fn ($key) => in_array($key, $orderCols, true),
                    ARRAY_FILTER_USE_KEY
                );
                return Order::forceCreate($filtered);
            };

            $createOrderItem = function (int $orderId, int $variantId, int $qty, float $unitPrice) use ($itemCols) {
                $subtotal = round($qty * $unitPrice, 2);
                $data = [
                    'order_id' => $orderId,
                    'product_variant_id' => $variantId,
                    'quantity' => $qty,
                    'price' => $unitPrice,
                    'unit_price' => $unitPrice,
                    'subtotal' => $subtotal,
                    'total' => $subtotal,
                    'total_price' => $subtotal,
                ];
                $filtered = array_filter(
                    $data,
                    fn ($key) => in_array($key, $itemCols, true),
                    ARRAY_FILTER_USE_KEY
                );
                return OrderItem::forceCreate($filtered);
            };

            $order1 = $createOrder([
                'order_number' => 'DEMO-101',
                'tracking_token' => Str::random(32),
                'customer_name' => 'Jan Kowalski',
                'customer_phone' => '501202303',
                'type' => 'dostawa',
                'delivery_address' => 'ul. Marszałkowska 14/8',
                'status' => 'w_przygotowaniu',
                'payment_method' => 'online',
                'payment_status' => 'opłacone',
                'subtotal' => 85.00,
                'total_price' => 85.00,
                'total' => 85.00,
                'notes' => 'Proszę zadzwonić domofonem nr 8',
            ]);

            $createOrderItem($order1->id, $diavolaLarge->id, 1, 46.00);
            $createOrderItem($order1->id, $margheritaLarge->id, 1, 39.00);

            $order2 = $createOrder([
                'order_number' => 'DEMO-102',
                'tracking_token' => Str::random(32),
                'customer_name' => 'Stolik #4',
                'type' => 'lokal',
                'table_number' => '4',
                'status' => 'nowe',
                'payment_method' => 'gotówka',
                'payment_status' => 'nieopłacone',
                'subtotal' => 72.00,
                'total_price' => 72.00,
                'total' => 72.00,
            ]);

            $createOrderItem($order2->id, $burgerVariant->id, 2, 36.00);
        });

        $this->info("Konto demo ({$demoDomain}, tenant ID: {$tenant->id}) zostało pomyślnie zresetowane z pełnymi danymi KPI, RCP oraz promocjami.");

        return self::SUCCESS;
    }
}