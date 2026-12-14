<?php

namespace App\Console\Commands;

use App\Models\DeliveryZone;
use App\Models\Ingredient;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Promotion;
use App\Models\RolePermission;
use App\Models\SystemSetting;
use App\Models\Tenant;
use App\Models\TenantDomain;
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

        $allFeatures = Tenant::getAllAvailableFeatureKeys();

        if (empty($allFeatures)) {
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
                'custom_domain',
            ];
        } elseif (!in_array('custom_domain', $allFeatures, true)) {
            $allFeatures[] = 'custom_domain';
        }

        $existingDomain = Domain::where('domain', $demoDomain)->first();
        $tenant = $existingDomain?->tenant ?? Tenant::find('demo');

        if (!$tenant) {
            $tenant = new Tenant(['id' => 'demo']);
        }

        // forceFill gwarantuje zapis statusu subskrypcji i modułów niezależnie od $fillable
        $tenant->forceFill([
            'name'                 => 'InGastro Demo Pizzeria & Bistro',
            'enabled_features'     => array_values(array_unique($allFeatures)),
            'subscription_status'  => 'active',
            'subscription_ends_at' => now()->addYears(10),
            'trial_ends_at'        => now()->addYears(10),
            'archived_at'          => null,
        ])->save();

        if (!$existingDomain && !$tenant->domains()->where('domain', $demoDomain)->exists()) {
            $tenant->domains()->create([
                'domain'     => $demoDomain,
                'type'       => TenantDomain::TYPE_SUBDOMAIN,
                'is_primary' => true,
                'dns_status' => TenantDomain::DNS_VERIFIED,
                'ssl_status' => TenantDomain::SSL_ACTIVE,
            ]);
        }

        $createdStaffSummary = [];

        $tenant->run(function () use (&$createdStaffSummary) {
            Schema::disableForeignKeyConstraints();

            $tablesToTruncate = [
                'role_permissions',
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

            // 1. Zespół Demo — klucze ról zgodne z middleware w routes/tenant.php (admin, manager, chef, staff, driver)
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
                'staff' => [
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
                $preset = $roleDefinitions[$roleKey] ?? ($roleKey === 'waiter' ? $roleDefinitions['staff'] : [
                    'name' => 'Pracownik (' . ucfirst($roleKey) . ')',
                    'email' => Str::slug($roleKey) . '@ingastro.pl',
                    'hourly_rate' => 30.00,
                    'shift_hours_ago' => 1.5,
                    'break_minutes' => 0,
                    'on_shift' => true,
                ]);

                $payload = array_filter([
                    'name' => $preset['name'],
                    'password' => Hash::make('demo1234'),
                    'role' => $roleKey,
                    'hourly_rate' => $preset['hourly_rate'],
                    'email_verified_at' => now(),
                    'is_active' => true,
                ], fn ($key) => in_array($key, $userCols, true), ARRAY_FILTER_USE_KEY);

                $user = User::updateOrCreate(['email' => $preset['email']], $payload);
                $user->forceFill($payload)->save();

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

            // 1A. Uprawnienia ról w tabeli role_permissions
            if (Schema::hasTable('role_permissions')) {
                $permissionsByRole = [
                    'manager' => [
                        'dashboard.access',
                        'dashboard.view',
                        'dashboard.financial',
                        'pos.access',
                        'kds.access',
                        'orders.view',
                        'orders.manage',
                        'products.manage',
                        'inventory.manage',
                        'loyalty.manage',
                        'promotions.manage',
                        'users.manage',
                        'rcp.view',
                        'reconciliation.view',
                        'delivery_zones.manage',
                        'settings.general',
                        'settings.discounts',
                        'settings.payments',
                    ],
                    'staff' => [
                        'pos.access',
                        'orders.view',
                    ],
                    'waiter' => [
                        'pos.access',
                        'orders.view',
                    ],
                    'chef' => [
                        'kds.access',
                        'orders.view',
                    ],
                    'driver' => [
                        'delivery.access',
                        'orders.view',
                    ],
                ];

                foreach ($permissionsByRole as $roleName => $perms) {
                    foreach ($perms as $permission) {
                        RolePermission::firstOrCreate([
                            'role' => $roleName,
                            'permission' => $permission,
                        ]);
                    }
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

            // 2. Ustawienia globalne lokalu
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

                DeliveryZone::create([
                    'name' => 'Strefa 3 – Kleosin i Ignatki (do 8 km)',
                    'min_order_amount' => 45.00,
                    'delivery_fee' => 8.00,
                    'free_delivery_from' => 85.00,
                    'is_active' => true,
                ]);
            }

            // 4. Surowce magazynowe (BOM)
            $ingCols = Schema::getColumnListing('ingredients');
            $createIngredient = fn (array $payload) => Ingredient::forceCreate(
                array_filter($payload, fn ($key) => in_array($key, $ingCols, true), ARRAY_FILTER_USE_KEY)
            );

            $cheese = $createIngredient([
                'name' => 'Ser Mozzarella Fior di Latte',
                'unit' => 'kg',
                'stock_main' => 25.0,
                'stock_local' => 12.0,
                'min_stock_local' => 6.0,
                'price' => 28.00,
                'purchase_price' => 28.00,
                'extra_price' => 5.00,
            ]);

            $salami = $createIngredient([
                'name' => 'Salami Spianata Piccante',
                'unit' => 'kg',
                'stock_main' => 12.0,
                'stock_local' => 5.5,
                'min_stock_local' => 3.0,
                'price' => 45.00,
                'purchase_price' => 45.00,
                'extra_price' => 6.00,
            ]);

            $ham = $createIngredient([
                'name' => 'Szynka Prosciutto Cotto',
                'unit' => 'kg',
                'stock_main' => 14.0,
                'stock_local' => 6.0,
                'min_stock_local' => 3.0,
                'price' => 34.00,
                'purchase_price' => 34.00,
                'extra_price' => 5.00,
            ]);

            $mushrooms = $createIngredient([
                'name' => 'Pieczarki świeże krojone',
                'unit' => 'kg',
                'stock_main' => 15.0,
                'stock_local' => 7.0,
                'min_stock_local' => 4.0,
                'price' => 12.00,
                'purchase_price' => 12.00,
                'extra_price' => 3.50,
            ]);

            $jalapeno = $createIngredient([
                'name' => 'Papryczki Jalapeño',
                'unit' => 'kg',
                'stock_main' => 8.0,
                'stock_local' => 3.2,
                'min_stock_local' => 2.0,
                'price' => 19.00,
                'purchase_price' => 19.00,
                'extra_price' => 3.50,
            ]);

            $olives = $createIngredient([
                'name' => 'Oliwki czarne Kalamata',
                'unit' => 'kg',
                'stock_main' => 6.0,
                'stock_local' => 1.2,
                'min_stock_local' => 2.5,
                'price' => 26.00,
                'purchase_price' => 26.00,
                'extra_price' => 4.00,
            ]);

            $arugula = $createIngredient([
                'name' => 'Rukola świeża',
                'unit' => 'kg',
                'stock_main' => 4.0,
                'stock_local' => 2.0,
                'min_stock_local' => 1.0,
                'price' => 24.00,
                'purchase_price' => 24.00,
                'extra_price' => 3.00,
            ]);

            $parmesan = $createIngredient([
                'name' => 'Ser Grana Padano DOP',
                'unit' => 'kg',
                'stock_main' => 8.0,
                'stock_local' => 3.5,
                'min_stock_local' => 1.5,
                'price' => 58.00,
                'purchase_price' => 58.00,
                'extra_price' => 6.00,
            ]);

            $redOnion = $createIngredient([
                'name' => 'Czerwona cebula',
                'unit' => 'kg',
                'stock_main' => 15.0,
                'stock_local' => 6.5,
                'min_stock_local' => 3.0,
                'price' => 5.50,
                'purchase_price' => 5.50,
                'extra_price' => 2.50,
            ]);

            $beef = $createIngredient([
                'name' => 'Wołowina sezonowana 100%',
                'unit' => 'kg',
                'stock_main' => 30.0,
                'stock_local' => 14.0,
                'min_stock_local' => 8.0,
                'price' => 42.00,
                'purchase_price' => 42.00,
                'extra_price' => 10.00,
            ]);

            $cheddar = $createIngredient([
                'name' => 'Ser Cheddar dojrzewający',
                'unit' => 'kg',
                'stock_main' => 10.0,
                'stock_local' => 4.5,
                'min_stock_local' => 2.5,
                'price' => 36.00,
                'purchase_price' => 36.00,
                'extra_price' => 4.50,
            ]);

            $bacon = $createIngredient([
                'name' => 'Boczek wędzony chrupiący',
                'unit' => 'kg',
                'stock_main' => 9.0,
                'stock_local' => 1.4,
                'min_stock_local' => 3.0,
                'price' => 32.00,
                'purchase_price' => 32.00,
                'extra_price' => 5.00,
            ]);

            $potatoes = $createIngredient([
                'name' => 'Frytki stekowe belgijskie',
                'unit' => 'kg',
                'stock_main' => 60.0,
                'stock_local' => 22.0,
                'min_stock_local' => 10.0,
                'price' => 8.50,
                'purchase_price' => 8.50,
                'extra_price' => 0.00,
            ]);

            $garlicSauce = $createIngredient([
                'name' => 'Sos czosnkowy autorski',
                'unit' => 'l',
                'stock_main' => 15.0,
                'stock_local' => 6.0,
                'min_stock_local' => 3.0,
                'price' => 14.00,
                'purchase_price' => 14.00,
                'extra_price' => 0.00,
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
                'description' => 'Sos pomidorowy, mozzarella, włoskie salami piccante, papryczki jalapeño, czerwona cebula.',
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

            $capricciosa = Product::create([
                'name' => 'Pizza Capricciosa',
                'category' => 'Pizza',
                'description' => 'Sos pomidorowy San Marzano, mozzarella Fior di Latte, szynka Prosciutto Cotto, świeże pieczarki, oliwki Kalamata.',
                'image_path' => 'https://images.unsplash.com/photo-1513104890138-7c749659a591?auto=format&fit=crop&w=800&q=80',
                'is_active' => true,
                'show_bom_ingredients' => true,
            ]);
            $capricciosaSmall = ProductVariant::create([
                'product_id' => $capricciosa->id,
                'size_name' => 'Mała (30 cm)',
                'price' => 34.00,
                'is_active' => true,
            ]);
            $capricciosaLarge = ProductVariant::create([
                'product_id' => $capricciosa->id,
                'size_name' => 'Duża (40 cm)',
                'price' => 45.00,
                'is_active' => true,
            ]);

            $parma = Product::create([
                'name' => 'Pizza Bianco & Grana',
                'category' => 'Pizza',
                'description' => 'Kremowy sos śmietanowy, mozzarella Fior di Latte, płatki dojrzewającego Grana Padano DOP, świeża rukola.',
                'image_path' => 'https://images.unsplash.com/photo-1565299624946-b28f40a0ae38?auto=format&fit=crop&w=800&q=80',
                'is_active' => true,
                'show_bom_ingredients' => true,
            ]);
            $parmaSmall = ProductVariant::create([
                'product_id' => $parma->id,
                'size_name' => 'Mała (30 cm)',
                'price' => 36.00,
                'is_active' => true,
            ]);
            $parmaLarge = ProductVariant::create([
                'product_id' => $parma->id,
                'size_name' => 'Duża (40 cm)',
                'price' => 48.00,
                'is_active' => true,
            ]);

            $burger = Product::create([
                'name' => 'Classic Smash Burger',
                'category' => 'Burgery',
                'description' => '200g sezonowanej wołowiny, podwójny cheddar, pikle, czerwona cebula, autorski sos firmowy w maślanej bułce brioche.',
                'image_path' => 'https://images.unsplash.com/photo-1568901346375-23c9450c58cd?auto=format&fit=crop&w=800&q=80',
                'is_active' => true,
                'show_bom_ingredients' => true,
            ]);
            $burgerVariant = ProductVariant::create([
                'product_id' => $burger->id,
                'size_name' => 'Porcja 380g',
                'price' => 36.00,
                'is_active' => true,
            ]);

            $baconBurger = Product::create([
                'name' => 'Double Bacon BBQ Burger',
                'category' => 'Burgery',
                'description' => '2x150g soczystej wołowiny, chrupiący boczek wędzony, podwójny ser cheddar, krążki czerwonej cebuli, dymny sos BBQ.',
                'image_path' => 'https://images.unsplash.com/photo-1553979459-d2229ba7433b?auto=format&fit=crop&w=800&q=80',
                'is_active' => true,
                'show_bom_ingredients' => true,
            ]);
            $baconBurgerVariant = ProductVariant::create([
                'product_id' => $baconBurger->id,
                'size_name' => 'Porcja 460g',
                'price' => 44.00,
                'is_active' => true,
            ]);

            // Stopień wysmażenia mięsa w burgerach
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
                        $baconBurger->{$groupRelationMethod}()->sync([$donenessGroup->id]);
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

            $fries = Product::create([
                'name' => 'Frytki Stekowe z Rozmarynem',
                'category' => 'Dodatki',
                'description' => 'Chrupiące frytki belgijskie z gruboziarnistą solą morską i świeżym rozmarynem.',
                'image_path' => 'https://images.unsplash.com/photo-1573080496219-bb080dd4f877?auto=format&fit=crop&w=800&q=80',
                'is_active' => true,
            ]);
            $friesVariant = ProductVariant::create([
                'product_id' => $fries->id,
                'size_name' => 'Porcja 250g',
                'price' => 14.00,
                'is_active' => true,
            ]);

            $sauce = Product::create([
                'name' => 'Sos Czosnkowy Domowy',
                'category' => 'Dodatki',
                'description' => 'Kremowy sos na bazie świeżego czosnku, jogurtu greckiego i ziół.',
                'image_path' => 'https://images.unsplash.com/photo-1472476443507-c7a5948772fc?auto=format&fit=crop&w=800&q=80',
                'is_active' => true,
            ]);
            $sauceVariant = ProductVariant::create([
                'product_id' => $sauce->id,
                'size_name' => '100 ml',
                'price' => 5.00,
                'is_active' => true,
            ]);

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

            $lemonade = Product::create([
                'name' => 'Domowa Lemoniada Cytrusowa',
                'category' => 'Napoje',
                'description' => 'Świeżo wyciskane cytryny, pomarańcze, liście mięty i woda źródlana.',
                'image_path' => 'https://images.unsplash.com/photo-1513558161293-cdaf765ed2fd?auto=format&fit=crop&w=800&q=80',
                'is_active' => true,
            ]);
            $lemonadeVariant = ProductVariant::create([
                'product_id' => $lemonade->id,
                'size_name' => 'Karafka 0,4 L',
                'price' => 13.00,
                'is_active' => true,
            ]);

            // Powiązania receptur BOM z wariantami produktów
            if (Schema::hasTable('ingredient_variant') && method_exists($margheritaLarge, 'ingredients')) {
                $margheritaSmall->ingredients()->sync([
                    $cheese->id => ['amount_needed' => 0.12],
                ]);
                $margheritaLarge->ingredients()->sync([
                    $cheese->id => ['amount_needed' => 0.18],
                ]);

                $diavolaSmall->ingredients()->sync([
                    $cheese->id => ['amount_needed' => 0.12],
                    $salami->id => ['amount_needed' => 0.06],
                    $jalapeno->id => ['amount_needed' => 0.03],
                    $redOnion->id => ['amount_needed' => 0.03],
                ]);
                $diavolaLarge->ingredients()->sync([
                    $cheese->id => ['amount_needed' => 0.18],
                    $salami->id => ['amount_needed' => 0.10],
                    $jalapeno->id => ['amount_needed' => 0.05],
                    $redOnion->id => ['amount_needed' => 0.05],
                ]);

                $capricciosaSmall->ingredients()->sync([
                    $cheese->id => ['amount_needed' => 0.12],
                    $ham->id => ['amount_needed' => 0.07],
                    $mushrooms->id => ['amount_needed' => 0.06],
                    $olives->id => ['amount_needed' => 0.03],
                ]);
                $capricciosaLarge->ingredients()->sync([
                    $cheese->id => ['amount_needed' => 0.18],
                    $ham->id => ['amount_needed' => 0.11],
                    $mushrooms->id => ['amount_needed' => 0.09],
                    $olives->id => ['amount_needed' => 0.05],
                ]);

                $parmaSmall->ingredients()->sync([
                    $cheese->id => ['amount_needed' => 0.12],
                    $parmesan->id => ['amount_needed' => 0.04],
                    $arugula->id => ['amount_needed' => 0.02],
                ]);
                $parmaLarge->ingredients()->sync([
                    $cheese->id => ['amount_needed' => 0.18],
                    $parmesan->id => ['amount_needed' => 0.06],
                    $arugula->id => ['amount_needed' => 0.04],
                ]);

                $burgerVariant->ingredients()->sync([
                    $beef->id => ['amount_needed' => 0.20],
                    $cheddar->id => ['amount_needed' => 0.04],
                    $redOnion->id => ['amount_needed' => 0.03],
                ]);

                $baconBurgerVariant->ingredients()->sync([
                    $beef->id => ['amount_needed' => 0.30],
                    $cheddar->id => ['amount_needed' => 0.06],
                    $bacon->id => ['amount_needed' => 0.05],
                    $redOnion->id => ['amount_needed' => 0.04],
                ]);

                $friesVariant->ingredients()->sync([
                    $potatoes->id => ['amount_needed' => 0.25],
                ]);

                $sauceVariant->ingredients()->sync([
                    $garlicSauce->id => ['amount_needed' => 0.10],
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

                Promotion::create($buildPromoData([
                    'name' => 'Sos Czosnkowy Gratis do Pizzy',
                    'type' => 'free_product',
                    'required_category' => 'Pizza',
                    'required_size_name' => 'Dowolny',
                    'min_quantity' => 1,
                    'reward_variant_id' => $sauceVariant->id,
                    'reward_quantity' => 1,
                    'value' => 0,
                    'is_active' => true,
                ]));
            }

            // 7. Przykładowe zamówienia
            $orderCols = Schema::getColumnListing('orders');
            $itemCols = Schema::getColumnListing('order_items');

            $pickupType = 'lokal';
            $typeCol = DB::selectOne("SHOW COLUMNS FROM `orders` WHERE Field = 'type'");
            if ($typeCol && isset($typeCol->Type) && str_starts_with(strtolower($typeCol->Type), 'enum(')) {
                preg_match_all("/'([^']+)'/", $typeCol->Type, $typeMatches);
                $allowedTypes = $typeMatches[1] ?? [];
                $pickupCandidates = ['odbior', 'odbior_wlasny', 'odbior_osobisty', 'na_wynos', 'wynos', 'pickup', 'takeaway', 'lokal'];
                $pickupType = collect($pickupCandidates)->first(fn ($t) => in_array($t, $allowedTypes, true))
                    ?? ($allowedTypes[0] ?? 'lokal');
            }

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
                'created_at' => now()->subMinutes(18),
            ]);
            $createOrderItem($order1->id, $diavolaLarge->id, 1, 46.00);
            $createOrderItem($order1->id, $margheritaLarge->id, 1, 39.00);

            $order2 = $createOrder([
                'order_number' => 'DEMO-102',
                'tracking_token' => Str::random(32),
                'customer_name' => 'Stolik #4',
                'type' => 'lokal',
                'table_number' => '4',
                'status' => 'w_przygotowaniu',
                'payment_method' => 'gotówka',
                'payment_status' => 'nieopłacone',
                'subtotal' => 98.00,
                'total_price' => 98.00,
                'total' => 98.00,
                'created_at' => now()->subMinutes(12),
            ]);
            $createOrderItem($order2->id, $burgerVariant->id, 2, 36.00);
            $createOrderItem($order2->id, $lemonadeVariant->id, 2, 13.00);

            $order3 = $createOrder([
                'order_number' => 'DEMO-103',
                'tracking_token' => Str::random(32),
                'customer_name' => 'Magdalena Nowak',
                'phone' => '602 303 404',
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
                'subtotal' => 60.00,
                'total_price' => 60.00,
                'total' => 60.00,
                'notes' => 'Klatka B, domofon 12',
                'created_at' => now()->subMinutes(26),
            ]);
            $createOrderItem($order3->id, $diavolaLarge->id, 1, 46.00);
            $createOrderItem($order3->id, $colaVariant->id, 1, 9.00);
            $createOrderItem($order3->id, $sauceVariant->id, 1, 5.00);

            $order4 = $createOrder([
                'order_number' => 'DEMO-104',
                'tracking_token' => Str::random(32),
                'customer_name' => 'Stolik #7 (QR)',
                'type' => 'lokal',
                'table_number' => '7',
                'status' => 'nowe',
                'payment_method' => 'online',
                'payment_status' => 'opłacone',
                'subtotal' => 93.00,
                'total_price' => 93.00,
                'total' => 93.00,
                'notes' => 'Prosimy o podanie pizzy razem z burgerem',
                'created_at' => now()->subMinutes(4),
            ]);
            $createOrderItem($order4->id, $capricciosaLarge->id, 1, 45.00);
            $createOrderItem($order4->id, $parmaLarge->id, 1, 48.00);

            $order5 = $createOrder([
                'order_number' => 'DEMO-105',
                'tracking_token' => Str::random(32),
                'customer_name' => 'Tomasz Zieliński',
                'phone' => '512 444 888',
                'customer_phone' => '512 444 888',
                'type' => 'dostawa',
                'delivery_address' => 'ul. Lipowa 18/4, 15-427 Białystok',
                'delivery_lat' => 53.1336,
                'delivery_lng' => 23.1512,
                'lat' => 53.1336,
                'lng' => 23.1512,
                'status' => 'w_przygotowaniu',
                'payment_method' => 'online',
                'payment_status' => 'opłacone',
                'subtotal' => 102.00,
                'total_price' => 102.00,
                'total' => 102.00,
                'notes' => 'Biuro na 2 piętrze',
                'created_at' => now()->subMinutes(8),
            ]);
            $createOrderItem($order5->id, $baconBurgerVariant->id, 2, 44.00);
            $createOrderItem($order5->id, $friesVariant->id, 1, 14.00);

            $order6 = $createOrder([
                'order_number' => 'DEMO-106',
                'tracking_token' => Str::random(32),
                'customer_name' => 'Karolina Wiśniewska',
                'phone' => '690 111 222',
                'customer_phone' => '690 111 222',
                'type' => $pickupType,
                'status' => 'gotowe',
                'payment_method' => 'online',
                'payment_status' => 'opłacone',
                'subtotal' => 69.00,
                'total_price' => 69.00,
                'total' => 69.00,
                'notes' => 'Odbiór osobisty przy barze',
                'created_at' => now()->subMinutes(15),
            ]);
            $createOrderItem($order6->id, $parmaSmall->id, 1, 36.00);
            $createOrderItem($order6->id, $margheritaSmall->id, 1, 29.00);
            $createOrderItem($order6->id, $sauceVariant->id, 1, 4.00);

            $order7 = $createOrder([
                'order_number' => 'DEMO-100',
                'tracking_token' => Str::random(32),
                'customer_name' => 'Michał Lewandowski',
                'phone' => '505 777 999',
                'customer_phone' => '505 777 999',
                'type' => 'dostawa',
                'delivery_address' => 'ul. Mickiewicza 25, 15-213 Białystok',
                'delivery_lat' => 53.1248,
                'delivery_lng' => 23.1662,
                'lat' => 53.1248,
                'lng' => 23.1662,
                'status' => 'dostarczone',
                'driver_id' => $driverUser?->id,
                'courier_id' => $driverUser?->id,
                'payment_method' => 'online',
                'payment_status' => 'opłacone',
                'subtotal' => 129.00,
                'total_price' => 129.00,
                'total' => 129.00,
                'created_at' => now()->subHours(2),
            ]);
            $createOrderItem($order7->id, $capricciosaLarge->id, 1, 45.00);
            $createOrderItem($order7->id, $diavolaLarge->id, 1, 46.00);
            $createOrderItem($order7->id, $burgerVariant->id, 1, 38.00);
        });

        $this->info("Konto demo ({$demoDomain}, tenant ID: {$tenant->id}) zresetowane.");

        foreach ($createdStaffSummary as $staff) {
            $this->line(" - [{$staff['role']}] {$staff['name']} -> {$staff['email']}");
        }

        return self::SUCCESS;
    }
}