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

        $createdStaffSummary = [];

        $tenant->run(function () use (&$createdStaffSummary) {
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

            // 1. Zespół Demo — wszystkie role dostępne w systemie (hasło: demo1234)
            $userCols = Schema::getColumnListing('users');

            $roleDefinitions = [
                'admin' => [
                    'name' => 'Kierownik Demo (Admin)',
                    'email' => 'demo@ingastro.pl',
                    'hourly_rate' => 40.00,
                    'shift_hours_ago' => 3.5,
                    'break_minutes' => 15,
                    'on_shift' => true,
                ],
                'manager' => [
                    'name' => 'Anna (Menedżer Zmiany)',
                    'email' => 'manager@ingastro.pl',
                    'hourly_rate' => 36.00,
                    'shift_hours_ago' => 2.5,
                    'break_minutes' => 0,
                    'on_shift' => true,
                ],
                'chef' => [
                    'name' => 'Marek (Pizzaiolo / Kucharz)',
                    'email' => 'kucharz@ingastro.pl',
                    'hourly_rate' => 33.00,
                    'shift_hours_ago' => 3.0,
                    'break_minutes' => 15,
                    'on_shift' => true,
                ],
                'waiter' => [
                    'name' => 'Karolina (Kelner / POS)',
                    'email' => 'kelner@ingastro.pl',
                    'hourly_rate' => 28.50,
                    'shift_hours_ago' => 2.2,
                    'break_minutes' => 0,
                    'on_shift' => true,
                ],
                'driver' => [
                    'name' => 'Piotr (Kierowca / Dostawca)',
                    'email' => 'kierowca@ingastro.pl',
                    'hourly_rate' => 30.00,
                    'shift_hours_ago' => 1.8,
                    'break_minutes' => 0,
                    'on_shift' => true,
                ],
            ];

            $targetRoles = array_keys($roleDefinitions);
            $roleCol = DB::selectOne("SHOW COLUMNS FROM `users` WHERE Field = 'role'");

            if ($roleCol && isset($roleCol->Type) && str_starts_with(strtolower($roleCol->Type), 'enum(')) {
                preg_match_all("/'([^']+)'/", $roleCol->Type, $enumMatches);
                if (!empty($enumMatches[1])) {
                    $targetRoles = $enumMatches[1];
                }
            }

            $usersByRole = [];
            $shiftCandidates = [];

            foreach ($targetRoles as $roleKey) {
                $preset = $roleDefinitions[$roleKey] ?? [
                    'name' => 'Pracownik (' . ucfirst($roleKey) . ')',
                    'email' => Str::slug($roleKey) . '@ingastro.pl',
                    'hourly_rate' => 30.00,
                    'shift_hours_ago' => 1.5,
                    'break_minutes' => 0,
                    'on_shift' => true,
                ];

                $payload = array_filter([
                    'name' => $preset['name'],
                    'password' => Hash::make('demo1234'),
                    'role' => $roleKey,
                    'hourly_rate' => $preset['hourly_rate'],
                    'email_verified_at' => now(),
                    'is_active' => true,
                ], fn ($key) => in_array($key, $userCols, true), ARRAY_FILTER_USE_KEY);

                $user = User::updateOrCreate(['email' => $preset['email']], $payload);

                $usersByRole[$roleKey] = $user;
                $createdStaffSummary[] = [
                    'role' => $roleKey,
                    'name' => $preset['name'],
                    'email' => $preset['email'],
                ];

                if ($preset['on_shift']) {
                    $shiftCandidates[] = [
                        'user' => $user,
                        'hours_ago' => $preset['shift_hours_ago'],
                        'break_minutes' => $preset['break_minutes'],
                        'hourly_rate' => $preset['hourly_rate'],
                    ];
                }
            }

            // 1B. Aktywne zmiany w RCP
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

                foreach ($shiftCandidates as $index => $item) {
                    $minutesBack = (int) round($item['hours_ago'] * 60);
                    $rawClockIn = now()->subMinutes($minutesBack);
                    $clockIn = $rawClockIn->isToday()
                        ? $rawClockIn
                        : now()->startOfDay()->addMinutes(10 + ($index * 5));

                    $shiftPayload = [
                        'user_id' => $item['user']->id,
                        'clock_in' => $clockIn,
                        'clock_out' => null,
                        'break_minutes' => $item['break_minutes'],
                        'hourly_rate' => $item['hourly_rate'],
                    ];

                    if ($activeShiftStatus !== null) {
                        $shiftPayload['status'] = $activeShiftStatus;
                    }

                    \App\Models\WorkShift::forceCreate(array_filter(
                        $shiftPayload,
                        fn ($key) => in_array($key, $shiftCols, true),
                        ARRAY_FILTER_USE_KEY
                    ));
                }
            }

            // 2. Ustawienia globalne lokalu (ul. Legionowa 14, Białystok)
            $settings = [
                'restaurant_name' => 'Bella Napoli Demo',
                'restaurant_address' => 'ul. Legionowa 14, 15-099 Białystok',
                'restaurant_lat' => '53.1301',
                'restaurant_lng' => '23.1558',
                'restaurant_phone' => '+48 500 600 700',
                'restaurant_email' => 'demo@ingastro.pl',
                'is_ecommerce_active' => '1',
                'ecommerce_paused_until' => '',
                'min_order_amount' => '35.00',
                'free_delivery_enabled' => '1',
                'free_delivery_min_amount' => '70.00',
                'upsell_enabled' => '1',
                'half_half_enabled' => '1',
                'cms_hero_badge' => 'Prawdziwy piec opalany drewnem • Dostawa Białystok i Wasilków',
                'cms_hero_title' => 'Bella Napoli – Najlepsza Pizza i Burgery w Białymstoku',
                'cms_hero_subtitle' => 'Zamów bezpośrednio online bez prowizji portali i odbierz darmowe dania w naszych promocjach!',
            ];

            foreach ($settings as $key => $value) {
                SystemSetting::set($key, $value);
            }

            // 3. Strefy dostaw
            if (Schema::hasTable('delivery_zones')) {
                DeliveryZone::create([
                    'name' => 'Strefa 1 – Białystok Centrum (do 5 km)',
                    'min_order_amount' => 35.00,
                    'delivery_fee' => 5.00,
                    'free_delivery_from' => 70.00,
                    'is_active' => true,
                ]);

                DeliveryZone::create([
                    'name' => 'Strefa 2 – Wasilków i okolice (5–12 km)',
                    'min_order_amount' => 50.00,
                    'delivery_fee' => 10.00,
                    'free_delivery_from' => 100.00,
                    'is_active' => true,
                ]);
            }

            // 4. Surowce magazynowe (BOM)
            $ingCols = Schema::getColumnListing('ingredients');
            $createIngredient = fn (array $payload) => Ingredient::forceCreate(
                array_filter($payload, fn ($key) => in_array($key, $ingCols, true), ARRAY_FILTER_USE_KEY)
            );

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
                'image_path' => 'https://images.unsplash.com/photo-1574071318508-1cdbab80d002?auto=format&fit=crop&w=800&q=80',
                'is_active' => true,
                'show_bom_ingredients' => true,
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
                'image_path' => 'https://images.unsplash.com/photo-1628840042765-356cda07504e?auto=format&fit=crop&w=800&q=80',
                'is_active' => true,
                'show_bom_ingredients' => true,
            ]);
            $diavolaSmall = ProductVariant::create([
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
                'image_path' => 'https://images.unsplash.com/photo-1568901346375-23c9450c58cd?auto=format&fit=crop&w=800&q=80',
                'is_active' => true,
            ]);
            $burgerVariant = ProductVariant::create([
                'product_id' => $burger->id,
                'size_name' => 'Porcja 380g',
                'price' => 36.00,
                'is_active' => true,
            ]);

            // Stopień wysmażenia mięsa w burgerze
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

                    $donenessGroup = $groupModel->newInstance();
                    $donenessGroup->forceFill(array_filter(
                        $rawGroupPayload,
                        fn ($key) => in_array($key, $groupCols, true),
                        ARRAY_FILTER_USE_KEY
                    ))->save();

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

                                $optInstance = $optModel->newInstance();
                                $optInstance->forceFill(array_filter(
                                    $rawOptPayload,
                                    fn ($key) => in_array($key, $optCols, true),
                                    ARRAY_FILTER_USE_KEY
                                ))->save();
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
                'image_path' => 'https://images.unsplash.com/photo-1622483767028-3f66f32aef97?auto=format&fit=crop&w=800&q=80',
                'is_active' => true,
            ]);
            $colaVariant = ProductVariant::create([
                'product_id' => $cola->id,
                'size_name' => '0,5 L',
                'price' => 9.00,
                'is_active' => true,
            ]);

            if (Schema::hasTable('ingredient_variant') && method_exists($margheritaLarge, 'ingredients')) {
                $margheritaSmall->ingredients()->sync([
                    $flour->id => ['amount_needed' => 0.20],
                    $cheese->id => ['amount_needed' => 0.12],
                ]);

                $margheritaLarge->ingredients()->sync([
                    $flour->id => ['amount_needed' => 0.30],
                    $cheese->id => ['amount_needed' => 0.18],
                ]);

                $diavolaSmall->ingredients()->sync([
                    $flour->id => ['amount_needed' => 0.20],
                    $cheese->id => ['amount_needed' => 0.12],
                    $salami->id => ['amount_needed' => 0.06],
                ]);

                $diavolaLarge->ingredients()->sync([
                    $flour->id => ['amount_needed' => 0.30],
                    $cheese->id => ['amount_needed' => 0.18],
                    $salami->id => ['amount_needed' => 0.10],
                ]);
            }

            // 6. Promocje w sekcji HERO
            if (Schema::hasTable('promotions')) {
                $promoColumns = Schema::getColumnListing('promotions');
                $buildPromoData = fn (array $payload) => array_filter(
                    $payload,
                    fn ($key) => in_array($key, $promoColumns, true),
                    ARRAY_FILTER_USE_KEY
                );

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

            // 7. Zamówienia testujące optymalizację trasy (Białystok ul. Legionowa 14 -> ul. Warszawska -> Wasilków ul. Krucza)
            $orderCols = Schema::getColumnListing('orders');
            $itemCols = Schema::getColumnListing('order_items');

            $createOrder = fn (array $data) => Order::forceCreate(
                array_filter($data, fn ($key) => in_array($key, $orderCols, true), ARRAY_FILTER_USE_KEY)
            );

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
                return OrderItem::forceCreate(
                    array_filter($data, fn ($key) => in_array($key, $itemCols, true), ARRAY_FILTER_USE_KEY)
                );
            };

            $driverUser = $usersByRole['driver']
                ?? $usersByRole['courier']
                ?? $usersByRole['delivery']
                ?? null;

            // Zamówienie #1 (ID=1): Wasilków, ul. Krucza (dalej od lokalu, oczekuje na odbiór z kuchni -> pomarańczowy marker #2)
            $order1 = $createOrder([
                'order_number' => 'DEMO-101',
                'tracking_token' => Str::random(32),
                'customer_name' => 'Jan Kowalski',
                'phone' => '501 202 303',
                'customer_phone' => '501 202 303',
                'type' => 'dostawa',
                'delivery_address' => 'ul. Krucza 10, 16-010 Wasilków',
                'delivery_lat' => 53.2045,
                'delivery_lng' => 23.2032,
                'lat' => 53.2045,
                'lng' => 23.2032,
                'status' => 'gotowe',
                'driver_id' => $driverUser?->id,
                'courier_id' => $driverUser?->id,
                'payment_method' => 'online',
                'payment_status' => 'opłacone',
                'subtotal' => 85.00,
                'total_price' => 85.00,
                'total' => 85.00,
                'notes' => 'Dom jednorodzinny, furtka otwarta',
            ]);

            $createOrderItem($order1->id, $diavolaLarge->id, 1, 46.00);
            $createOrderItem($order1->id, $margheritaLarge->id, 1, 39.00);

            // Zamówienie #2 (ID=2): W lokalu (nie dotyczy kuriera)
            $order2 = $createOrder([
                'order_number' => 'DEMO-102',
                'tracking_token' => Str::random(32),
                'customer_name' => 'Stolik #4',
                'type' => 'lokal',
                'table_number' => '4',
                'status' => 'w_przygotowaniu',
                'payment_method' => 'gotówka',
                'payment_status' => 'nieopłacone',
                'subtotal' => 72.00,
                'total_price' => 72.00,
                'total' => 72.00,
            ]);

            $createOrderItem($order2->id, $burgerVariant->id, 2, 36.00);

            // Zamówienie #3 (ID=3): Białystok, ul. Warszawska (najbliżej ul. Legionowej 14 -> zielony marker #1 jako pierwszy punkt!)
            $order3 = $createOrder([
                'order_number' => 'DEMO-103',
                'tracking_token' => Str::random(32),
                'customer_name' => 'Magdalena Nowak',
                'phone' => '501 202 303',
                'customer_phone' => '602 303 404',
                'type' => 'dostawa',
                'delivery_address' => 'ul. Warszawska 42, 15-077 Białystok',
                'delivery_lat' => 53.1319,
                'delivery_lng' => 23.1685,
                'lat' => 53.1319,
                'lng' => 23.1685,
                'status' => 'w_dostawie',
                'driver_id' => $driverUser?->id,
                'courier_id' => $driverUser?->id,
                'payment_method' => 'karta',
                'payment_status' => 'nieopłacone',
                'subtotal' => 55.00,
                'total_price' => 55.00,
                'total' => 55.00,
                'notes' => 'Klatka B, domofon 12',
            ]);

            $createOrderItem($order3->id, $diavolaLarge->id, 1, 46.00);
            $createOrderItem($order3->id, $colaVariant->id, 1, 9.00);
        });

        $this->info("Konto demo ({$demoDomain}, tenant ID: {$tenant->id}) zresetowane.");

        foreach ($createdStaffSummary as $staff) {
            $this->line(" - [{$staff['role']}] {$staff['name']} -> {$staff['email']}");
        }

        return self::SUCCESS;
    }
}