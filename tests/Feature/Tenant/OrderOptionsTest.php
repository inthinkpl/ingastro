<?php

namespace Tests\Feature\Tenant;

use Tests\TestCase;
use App\Http\Controllers\OrderController;
use App\Models\User;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductOptionGroup;
use App\Models\ProductOption;
use App\Models\Ingredient;
use App\Models\Order;
use App\Models\Tenant;
use App\Models\SystemSetting;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;

class OrderOptionsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            ValidateCsrfToken::class,
            VerifyCsrfToken::class,
        ]);

        $tenant = Tenant::with('domains')->where('id', 'alek')->first()
            ?? Tenant::with('domains')->first();

        if ($tenant && function_exists('tenancy')) {
            tenancy()->initialize($tenant);

            $domain = $tenant->domains->first()?->domain;
            if ($domain) {
                URL::forceRootUrl("http://{$domain}");
            }

            $features = $tenant->enabled_features ?? [];
            if (is_string($features)) {
                $features = json_decode($features, true) ?? [];
            }

            $tenant->update([
                'enabled_features' => array_values(array_unique(array_merge($features, [
                    'inventory_bom',
                    'qr_ordering',
                ]))),
            ]);

            Product::where('name', 'like', '% Test%')->get()->each(function ($p) {
                $p->optionGroups()->detach();
                $p->variants()->each(function ($v) {
                    $v->ingredients()->detach();
                    $v->delete();
                });
                $p->delete();
            });

            Ingredient::where('name', 'like', '% Test%')->delete();
        }
    }

    protected function tearDown(): void
    {
        if (function_exists('tenancy') && tenancy()->initialized) {
            tenancy()->end();
        }

        parent::tearDown();
    }

    private function withCsrf()
    {
        return $this->withSession(['_token' => 'test-csrf-token'])
            ->withHeader('X-CSRF-TOKEN', 'test-csrf-token');
    }

    private function resolveUpdateStatusUrl(Order $order): string
    {
        $route = Route::getRoutes()->getByAction(OrderController::class . '@updateStatus');
        if ($route && $route->getName()) {
            return route($route->getName(), $order);
        }

        return url("/orders/{$order->id}/status");
    }

    public function test_wymusza_wybor_wymaganych_opcji_oraz_limit_wyborow(): void
    {
        $suffix = Str::random(5);

        $product = Product::create([
            'name'      => "Kebab Rollo Test {$suffix}",
            'category'  => 'Kebab',
            'is_active' => true,
            'vat_rate'  => 8.00,
        ]);

        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'size_name'  => 'Duży',
            'price'      => 28.00,
        ]);

        $meatGroup = ProductOptionGroup::create([
            'name'           => "Wybór mięsa Test {$suffix}",
            'selection_type' => 'single',
            'is_required'    => true,
            'min_selections' => 1,
            'max_selections' => 1,
            'is_active'      => true,
        ]);

        $chicken = ProductOption::create([
            'product_option_group_id' => $meatGroup->id,
            'name'                    => 'Kurczak',
            'price_modifier'          => 0.00,
            'is_active'               => true,
        ]);

        $beef = ProductOption::create([
            'product_option_group_id' => $meatGroup->id,
            'name'                    => 'Wołowina',
            'price_modifier'          => 4.00,
            'is_active'               => true,
        ]);

        $product->optionGroups()->attach($meatGroup->id);

        try {
            // 1. Brak wymaganego mięsa -> 422
            $this->withCsrf()->postJson(route('order.store'), [
                'type'  => 'wynos',
                'phone' => '500100200',
                'items' => [
                    [
                        'product_variant_id' => $variant->id,
                        'quantity'           => 1,
                        'selected_options'   => [],
                    ],
                ],
            ])->assertStatus(422);

            // 2. Próba wybrania dwóch mięs przy selection_type = single -> 422
            $this->withCsrf()->postJson(route('order.store'), [
                'type'  => 'wynos',
                'phone' => '500100200',
                'items' => [
                    [
                        'product_variant_id' => $variant->id,
                        'quantity'           => 1,
                        'selected_options'   => [
                            ['option_id' => $chicken->id, 'name' => 'Kurczak', 'price' => 0],
                            ['option_id' => $beef->id, 'name' => 'Wołowina', 'price' => 4],
                        ],
                    ],
                ],
            ])->assertStatus(422);
        } finally {
            $product->optionGroups()->detach();
            $meatGroup->options()->delete();
            $meatGroup->delete();
            $variant->delete();
            $product->delete();
        }
    }

    public function test_ignoruje_zanizona_cene_z_frontendu_i_wylicza_kwote_z_bazy(): void
    {
        $suffix = Str::random(5);

        $product = Product::create([
            'name'      => "Burger Szefa Test {$suffix}",
            'category'  => 'Burgery',
            'is_active' => true,
            'vat_rate'  => 8.00,
        ]);

        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'size_name'  => '200g',
            'price'      => 34.00,
        ]);

        $group = ProductOptionGroup::create([
            'name'           => "Stopień wysmażenia Test {$suffix}",
            'selection_type' => 'single',
            'is_required'    => true,
            'min_selections' => 1,
            'max_selections' => 1,
            'is_active'      => true,
        ]);

        $option = ProductOption::create([
            'product_option_group_id' => $group->id,
            'name'                    => 'Medium + Ser Cheddar',
            'price_modifier'          => 5.50,
            'is_active'               => true,
        ]);

        $product->optionGroups()->attach($group->id);

        $extraBacon = Ingredient::create([
            'name'        => "Bekon Test {$suffix}",
            'unit'        => 'kg',
            'stock_local' => 10.00,
            'extra_price' => 4.50,
        ]);

        $order = null;

        try {
            $this->withoutExceptionHandling();

            // Rzeczywista kwota: 2 * (34.00 + 5.50 + 4.50) = 88.00 zł
            $this->withCsrf()->postJson(route('order.store'), [
                'type'           => 'wynos',
                'payment_method' => 'gotówka',
                'phone'          => '500300400',
                'items'          => [
                    [
                        'product_variant_id' => $variant->id,
                        'quantity'           => 2,
                        'price'              => 0.01,
                        'selected_options'   => [
                            ['option_id' => $option->id, 'name' => 'Medium + Ser Cheddar', 'price' => 0.00],
                        ],
                        'modifiers' => [
                            ['ingredient_id' => $extraBacon->id, 'action' => 'ADD'],
                        ],
                    ],
                ],
            ])->assertRedirect();

            $order = Order::where('phone', '500300400')->latest('id')->firstOrFail();

            $this->assertEquals(88.00, (float) $order->total_price);
            $this->assertCount(1, $order->items->first()->selected_options);
            $this->assertEquals(5.50, (float) $order->items->first()->selected_options[0]['price']);
        } finally {
            if ($order) {
                $order->items()->each(function ($item) {
                    $item->modifiers()->delete();
                    $item->delete();
                });
                $order->delete();
            }

            $product->optionGroups()->detach();
            $group->options()->delete();
            $group->delete();
            $variant->delete();
            $product->delete();
            $extraBacon->delete();
        }
    }

    public function test_poprawnie_sciaga_stany_magazynowe_bom(): void
    {
        $suffix = Str::random(5);
        $staff = User::first() ?? User::factory()->create();

        $cheese = Ingredient::create(['name' => "Mozzarella Test {$suffix}", 'unit' => 'kg', 'stock_local' => 5.00, 'extra_price' => 4.00]);
        $onion  = Ingredient::create(['name' => "Cebula Test {$suffix}", 'unit' => 'kg', 'stock_local' => 5.00, 'extra_price' => 2.00]);
        $ham    = Ingredient::create(['name' => "Szynka Test {$suffix}", 'unit' => 'kg', 'stock_local' => 5.00, 'extra_price' => 5.00]);

        $product = Product::create(['name' => "Pizza Capricciosa Test {$suffix}", 'category' => 'Pizza', 'is_active' => true]);
        $variant = ProductVariant::create(['product_id' => $product->id, 'size_name' => '32cm', 'price' => 36.00]);

        $variant->ingredients()->attach([
            $cheese->id => ['amount_needed' => 0.15],
            $onion->id  => ['amount_needed' => 0.05],
        ]);

        $order = null;

        try {
            $this->withCsrf()->actingAs($staff)->post(route('order.store'), [
                'type'           => 'lokal',
                'table_number'   => 4,
                'payment_method' => 'gotówka',
                'items'          => [
                    [
                        'product_variant_id' => $variant->id,
                        'quantity'           => 2,
                        'modifiers'          => [
                            ['ingredient_id' => $onion->id, 'action' => 'REMOVE'],
                            ['ingredient_id' => $ham->id, 'action' => 'ADD'],
                        ],
                    ],
                ],
            ])->assertRedirect();

            $order = Order::latest('id')->firstOrFail();

            $route = Route::getRoutes()->getByAction(OrderController::class . '@updateStatus');
            $method = in_array('PATCH', $route?->methods() ?? []) ? 'patch' : 'post';

            $this->withCsrf()->actingAs($staff)->{$method}($this->resolveUpdateStatusUrl($order), [
                'status' => 'gotowe',
            ])->assertRedirect();

            $this->assertEquals(4.70, (float) $cheese->fresh()->stock_local);
            $this->assertEquals(5.00, (float) $onion->fresh()->stock_local);
            $this->assertEquals(4.90, (float) $ham->fresh()->stock_local);
        } finally {
            if ($order) {
                $order->items()->each(function ($item) {
                    $item->modifiers()->delete();
                    $item->delete();
                });
                $order->delete();
            }

            $variant->ingredients()->detach();
            $variant->delete();
            $product->delete();
            $cheese->delete();
            $onion->delete();
            $ham->delete();
        }
    }

    public function test_nalicza_oplate_za_opakowanie_tylko_do_zamowien_na_wynos_i_dostawe(): void
    {
        $suffix = Str::random(5);
        $phone = '500' . random_int(100000, 999999);
        $deliveryPhone = '500' . random_int(100000, 999999);
        $previousEnabled = SystemSetting::get('packaging_fee_enabled');
        $previousAmount = SystemSetting::get('packaging_fee_amount');

        $product = Product::create([
            'name'      => "Pizza Opakowanie Test {$suffix}",
            'category'  => 'Pizza',
            'is_active' => true,
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'size_name'  => '32cm',
            'price'      => 20.00,
        ]);

        SystemSetting::set('packaging_fee_enabled', true);
        SystemSetting::set('packaging_fee_amount', '3.50');

        try {
            $this->withCsrf()->post(route('order.store'), [
                'type'  => 'wynos',
                'phone' => $phone,
                'items' => [
                    ['product_variant_id' => $variant->id, 'quantity' => 1],
                ],
            ])->assertRedirect();

            $takeoutOrder = Order::where('phone', $phone)->latest('id')->firstOrFail();
            $this->assertSame('3.50', $takeoutOrder->packaging_cost);
            $this->assertSame('23.50', $takeoutOrder->total_price);

            $this->withCsrf()->post(route('order.store'), [
                'type'         => 'lokal',
                'table_number' => 4,
                'phone'        => $phone,
                'items'        => [
                    ['product_variant_id' => $variant->id, 'quantity' => 1],
                ],
            ])->assertRedirect();

            $dineInOrder = Order::where('phone', $phone)->latest('id')->firstOrFail();
            $this->assertSame('0.00', $dineInOrder->packaging_cost);
            $this->assertSame('20.00', $dineInOrder->total_price);

            $this->withCsrf()->post(route('order.store'), [
                'type'  => 'dostawa',
                'phone' => $deliveryPhone,
                'items' => [
                    ['product_variant_id' => $variant->id, 'quantity' => 1],
                ],
            ])->assertRedirect();

            $deliveryOrder = Order::where('phone', $deliveryPhone)->latest('id')->firstOrFail();
            $this->assertSame('3.50', $deliveryOrder->packaging_cost);
            $this->assertSame('23.50', $deliveryOrder->total_price);
        } finally {
            Order::whereIn('phone', [$phone, $deliveryPhone])->get()->each(function ($order) {
                $order->items()->each(function ($item) {
                    $item->modifiers()->delete();
                    $item->delete();
                });
                $order->delete();
            });
            $variant->delete();
            $product->delete();

            foreach ([
                'packaging_fee_enabled' => $previousEnabled,
                'packaging_fee_amount' => $previousAmount,
            ] as $key => $value) {
                if ($value === null) {
                    SystemSetting::where('key', $key)->delete();
                } else {
                    SystemSetting::set($key, $value);
                }
            }
        }
    }
}