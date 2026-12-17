<?php

namespace App\Services;

use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class TenantIndustryTemplateService
{
    /**
     * Lista dostępnych szablonów branżowych do wyświetlenia w HQ.
     */
    public static function getTemplatesCatalog(): array
    {
        return array_map(
            fn (string $key, array $tpl) => [
                'key'              => $key,
                'name'             => $tpl['name'],
                'description'      => $tpl['description'],
                'categories_count' => count($tpl['categories']),
                'products_count'   => collect($tpl['categories'])->sum(fn ($c) => count($c['products'] ?? [])),
                'vat_default'      => $tpl['vat_default'],
                'accent'           => $tpl['accent'],
            ],
            array_keys(self::definitions()),
            array_values(self::definitions())
        );
    }

    /**
     * Definicje presetów branżowych.
     */
    public static function definitions(): array
    {
        return [
            'pizzeria' => [
                'name'        => 'Pizzeria',
                'description' => 'Pizze klasyczne i premium, sosy, napoje, standardowe dodatki (ser, salami, jalapeno) oraz VAT 8%/23%.',
                'vat_default' => 8,
                'accent'      => 'amber',
                'categories'  => [
                    [
                        'name'     => 'Pizza 32 cm',
                        'products' => [
                            ['name' => 'Margherita', 'price' => 32.00, 'vat' => 8, 'description' => 'Sos pomidorowy, mozzarella fior di latte, świeża bazylia.'],
                            ['name' => 'Capricciosa', 'price' => 39.00, 'vat' => 8, 'description' => 'Sos pomidorowy, mozzarella, szynka cotto, pieczarki.'],
                            ['name' => 'Pepperoni', 'price' => 41.00, 'vat' => 8, 'description' => 'Sos pomidorowy, mozzarella, pikantne salami pepperoni.'],
                            ['name' => 'Diavola', 'price' => 43.00, 'vat' => 8, 'description' => 'Sos pomidorowy, mozzarella, spianata piccante, jalapeno, cebula.'],
                        ],
                    ],
                    [
                        'name'     => 'Sosy i dodatki',
                        'products' => [
                            ['name' => 'Sos czosnkowy', 'price' => 5.00, 'vat' => 8, 'description' => 'Domowy sos czosnkowy na bazie jogurtu i majonezu.'],
                            ['name' => 'Sos pomidorowy pikantny', 'price' => 5.00, 'vat' => 8, 'description' => 'Sos z pomidorów pelati z płatkami chili.'],
                        ],
                    ],
                    [
                        'name'     => 'Napoje',
                        'products' => [
                            ['name' => 'Coca-Cola 0,5l', 'price' => 9.00, 'vat' => 23, 'description' => 'Napój gazowany butelka.'],
                            ['name' => 'Woda gazowana 0,5l', 'price' => 7.00, 'vat' => 23, 'description' => 'Woda mineralna.'],
                        ],
                    ],
                ],
                'modifiers' => [
                    ['name' => 'Dodatkowa mozzarella', 'price' => 6.00],
                    ['name' => 'Salami pepperoni', 'price' => 7.00],
                    ['name' => 'Pieczarki', 'price' => 5.00],
                    ['name' => 'Jalapeno', 'price' => 4.00],
                    ['name' => 'Rukola', 'price' => 5.00],
                ],
            ],

            'burgerownia' => [
                'name'        => 'Burgerownia',
                'description' => 'Burgery wołowe i kurczakowe, frytki, zestawy, sosy autorskie oraz dodatki (ser cheddar, bekon, jajko).',
                'vat_default' => 8,
                'accent'      => 'orange',
                'categories'  => [
                    [
                        'name'     => 'Burgery wołowe',
                        'products' => [
                            ['name' => 'Classic Burger', 'price' => 34.00, 'vat' => 8, 'description' => 'Wołowina 180g, sałata, pomidor, czerwona cebula, ogórek kiszony, sos.'],
                            ['name' => 'Cheeseburger', 'price' => 37.00, 'vat' => 8, 'description' => 'Wołowina 180g, podwójny cheddar, pikle, cebula, sos burgerowy.'],
                            ['name' => 'Bacon BBQ', 'price' => 42.00, 'vat' => 8, 'description' => 'Wołowina 180g, chrupiący bekon, cheddar, krążki cebulowe, sos BBQ.'],
                        ],
                    ],
                    [
                        'name'     => 'Dodatki i frytki',
                        'products' => [
                            ['name' => 'Frytki belgijskie', 'price' => 14.00, 'vat' => 8, 'description' => 'Chrupiące frytki ze skórką (200g).'],
                            ['name' => 'Frytki z batatów', 'price' => 18.00, 'vat' => 8, 'description' => 'Słodkie frytki z batatów (180g).'],
                            ['name' => 'Krążki cebulowe (6 szt.)', 'price' => 15.00, 'vat' => 8, 'description' => 'Panierowane krążki cebulowe.'],
                        ],
                    ],
                    [
                        'name'     => 'Napoje',
                        'products' => [
                            ['name' => 'Lemoniada cytrynowa 0,4l', 'price' => 12.00, 'vat' => 23, 'description' => 'Domowa lemoniada z miętą.'],
                            ['name' => 'Cola Zero 0,33l', 'price' => 8.00, 'vat' => 23, 'description' => 'Puszka schłodzona.'],
                        ],
                    ],
                ],
                'modifiers' => [
                    ['name' => 'Dodatkowy kotlet wołowy', 'price' => 14.00],
                    ['name' => 'Plaster sera cheddar', 'price' => 4.00],
                    ['name' => 'Chrupiący bekon', 'price' => 6.00],
                    ['name' => 'Jajko sadzone', 'price' => 5.00],
                ],
            ],

            'kebab' => [
                'name'        => 'Kebab',
                'description' => 'Rollo/lawasz, kebab w bułce, talerze, boxy oraz wybór mięs i sosów (łagodny, mieszany, ostry).',
                'vat_default' => 8,
                'accent'      => 'red',
                'categories'  => [
                    [
                        'name'     => 'Kebab w bułce i lawaszu',
                        'products' => [
                            ['name' => 'Kebab w bułce — kurczak', 'price' => 26.00, 'vat' => 8, 'description' => 'Świeża bułka, mięso z kurczaka, surówki, sos do wyboru.'],
                            ['name' => 'Rollo lawasz — wołowina', 'price' => 29.00, 'vat' => 8, 'description' => 'Cienki lawasz, wołowina, surówki, sos do wyboru.'],
                            ['name' => 'Rollo lawasz — mieszany', 'price' => 29.00, 'vat' => 8, 'description' => 'Kurczak + wołowina, surówki, sos do wyboru.'],
                        ],
                    ],
                    [
                        'name'     => 'Boxy i talerze',
                        'products' => [
                            ['name' => 'Kebab Box z frytkami', 'price' => 28.00, 'vat' => 8, 'description' => 'Mięso do wyboru, frytki, surówki, sos.'],
                            ['name' => 'Talerz Kebab Mega', 'price' => 38.00, 'vat' => 8, 'description' => 'Duża porcja mięsa, frytki lub ryż, zestaw surówek, sos.'],
                        ],
                    ],
                    [
                        'name'     => 'Napoje',
                        'products' => [
                            ['name' => 'Ayran 0,25l', 'price' => 7.00, 'vat' => 8, 'description' => 'Tradycyjny napój jogurtowy.'],
                            ['name' => 'Pepsi 0,33l', 'price' => 8.00, 'vat' => 23, 'description' => 'Puszka.'],
                        ],
                    ],
                ],
                'modifiers' => [
                    ['name' => 'Dodatkowe mięso', 'price' => 8.00],
                    ['name' => 'Ser feta', 'price' => 5.00],
                    ['name' => 'Sos czosnkowy', 'price' => 3.00],
                    ['name' => 'Sos ostry', 'price' => 3.00],
                ],
            ],

            'sushi' => [
                'name'        => 'Sushi',
                'description' => 'Hosomaki, Futomaki, Uramaki, zestawy sushi oraz dodatki (imbir, wasabi, sos sojowy, pałeczki).',
                'vat_default' => 8,
                'accent'      => 'emerald',
                'categories'  => [
                    [
                        'name'     => 'Hosomaki (6 szt.)',
                        'products' => [
                            ['name' => 'Hosomaki Łosoś', 'price' => 22.00, 'vat' => 8, 'description' => 'Ryż, nori, świeży łosoś.'],
                            ['name' => 'Hosomaki Ogórek', 'price' => 16.00, 'vat' => 8, 'description' => 'Ryż, nori, ogórek, sezam.'],
                        ],
                    ],
                    [
                        'name'     => 'Uramaki (8 szt.)',
                        'products' => [
                            ['name' => 'California Gold', 'price' => 39.00, 'vat' => 8, 'description' => 'Łosoś pieczony, awokado, ogórek, serek, tobiko.'],
                            ['name' => 'Philadelphia', 'price' => 37.00, 'vat' => 8, 'description' => 'Świeży łosoś, serek philadelphia, ogórek, sezam.'],
                        ],
                    ],
                    [
                        'name'     => 'Zestawy Sushi',
                        'products' => [
                            ['name' => 'Zestaw Start (18 szt.)', 'price' => 79.00, 'vat' => 8, 'description' => 'Mix hosomaki, uramaki i nigiri dla 1-2 osób.'],
                            ['name' => 'Zestaw Rodzinny (42 szt.)', 'price' => 169.00, 'vat' => 8, 'description' => 'Bogaty zestaw rolek surowych i pieczonych.'],
                        ],
                    ],
                    [
                        'name'     => 'Dodatki i napoje',
                        'products' => [
                            ['name' => 'Dodatkowy sos sojowy', 'price' => 4.00, 'vat' => 8, 'description' => 'Butelka 30 ml.'],
                            ['name' => 'Zielona herbata Matcha', 'price' => 14.00, 'vat' => 23, 'description' => 'Schłodzony napój 0,33l.'],
                        ],
                    ],
                ],
                'modifiers' => [
                    ['name' => 'Imbir marynowany', 'price' => 4.00],
                    ['name' => 'Wasabi', 'price' => 3.00],
                    ['name' => 'Sos teriyaki', 'price' => 5.00],
                    ['name' => 'Dodatkowy komplet pałeczek', 'price' => 2.00],
                ],
            ],
        ];
    }

    /**
     * Wgrywa wybrany szablon branżowy do bazy wskazanego tenanta.
     */
    public static function applyToTenant(Tenant $tenant, string $templateKey, bool $wipeExisting = false): array
    {
        $definitions = self::definitions();
        if (! isset($definitions[$templateKey])) {
            throw new \InvalidArgumentException("Nieznany szablon branżowy: {$templateKey}");
        }

        $tpl = $definitions[$templateKey];
        $stats = ['categories' => 0, 'products' => 0, 'modifiers' => 0];

        $tenant->run(function () use ($tpl, $wipeExisting, &$stats) {
            if ($wipeExisting) {
                DB::statement('SET FOREIGN_KEY_CHECKS=0');
                foreach (['products', 'categories', 'modifiers', 'extras', 'addons'] as $table) {
                    if (Schema::hasTable($table)) {
                        DB::table($table)->truncate();
                    }
                }
                DB::statement('SET FOREIGN_KEY_CHECKS=1');
            }

            $now = now();
            $hasCategories = Schema::hasTable('categories');
            $hasProducts   = Schema::hasTable('products');

            if (! $hasCategories || ! $hasProducts) {
                throw new \RuntimeException('Baza lokalu nie posiada wymaganych tabel categories / products.');
            }

            $catColumns  = Schema::getColumnListing('categories');
            $prodColumns = Schema::getColumnListing('products');

            foreach ($tpl['categories'] as $sortIdx => $catData) {
                $catPayload = self::filterColumns([
                    'name'        => $catData['name'],
                    'slug'        => Str::slug($catData['name']),
                    'sort_order'  => $sortIdx + 1,
                    'position'    => $sortIdx + 1,
                    'is_active'   => 1,
                    'active'      => 1,
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ], $catColumns);

                $categoryId = DB::table('categories')->insertGetId($catPayload);
                $stats['categories']++;

                foreach ($catData['products'] as $pIdx => $prod) {
                    $prodPayload = self::filterColumns([
                        'category_id'  => $categoryId,
                        'name'         => $prod['name'],
                        'slug'         => Str::slug($prod['name']) . '-' . Str::random(4),
                        'description'  => $prod['description'] ?? '',
                        'price'        => $prod['price'],
                        'price_brutto' => $prod['price'],
                        'vat_rate'     => $prod['vat'] ?? $tpl['vat_default'],
                        'tax_rate'     => $prod['vat'] ?? $tpl['vat_default'],
                        'sort_order'   => $pIdx + 1,
                        'position'     => $pIdx + 1,
                        'is_active'    => 1,
                        'is_available' => 1,
                        'active'       => 1,
                        'created_at'   => $now,
                        'updated_at'   => $now,
                    ], $prodColumns);

                    DB::table('products')->insert($prodPayload);
                    $stats['products']++;
                }
            }

            // Opcjonalnie dodatki / modyfikatory (jeśli tabela istnieje w schemacie tenanta)
            $modifierTable = collect(['modifiers', 'addons', 'extras'])
                ->first(fn ($t) => Schema::hasTable($t));

            if ($modifierTable && ! empty($tpl['modifiers'])) {
                $modColumns = Schema::getColumnListing($modifierTable);
                foreach ($tpl['modifiers'] as $mod) {
                    $modPayload = self::filterColumns([
                        'name'       => $mod['name'],
                        'price'      => $mod['price'],
                        'is_active'  => 1,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ], $modColumns);

                    DB::table($modifierTable)->insert($modPayload);
                    $stats['modifiers']++;
                }
            }
        });

        return $stats;
    }

    private static function filterColumns(array $payload, array $existingColumns): array
    {
        return array_intersect_key($payload, array_flip($existingColumns));
    }
}