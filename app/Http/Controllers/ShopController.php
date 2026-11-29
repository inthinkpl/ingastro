<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Ingredient;
use App\Models\SystemSetting;
use App\Models\Location;
use App\Models\Order;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class ShopController extends Controller
{
    /**
     * Formatowanie ścieżki zdjęcia produktu na potrzeby tenanta
     */
    private function formatProductImage($product)
    {
        if ($product->image) {
            $path = ltrim($product->image, '/');
            if (str_starts_with($path, 'storage/')) {
                $path = substr($path, 8);
            }
            // Zwraca pełny URL np. http://napoli.localhost/tenantasset/products/pizza.jpg
            $product->image = tenant_asset($path);
        }
        return $product;
    }

        /**
         * Sprawdza, czy tenant ma wykupiony i aktywny moduł E-Commerce / Zamówienia Online
         */
        private function isEcommerceEnabled(): bool
        {
            // Pobieramy moduły przypisane do tenanta z centralnej bazy (sprawdzamy klucze 'modules' oraz 'features')
            $tenantModules = tenant('modules') ?? tenant('features') ?? [];

            if (is_string($tenantModules)) {
                $tenantModules = json_decode($tenantModules, true) ?? [];
            }

            // Jeśli tenant nie ma żadnych modułów lub ma pustą tablicę -> E-commerce WYŁĄCZONY
            if (empty($tenantModules) || !is_array($tenantModules)) {
                return false;
            }

            // Sprawdzamy czy na liście wykupionych modułów tenanta jest 'ecommerce' lub 'online_orders'
            return in_array('ecommerce', $tenantModules) || in_array('online_orders', $tenantModules);
        }

    /**
     * Strona główna sklepu e-commerce / cyfrowego menu
     */
    public function index()
    {
        $hasEcommerceModule = $this->isEcommerceEnabled();

        // Pobieramy produkty z pominięciem ewentualnych filtrów lokalu z panelu admina
        $productsQuery = Product::query();
        if (method_exists(Product::class, 'hasGlobalScope') && Product::hasGlobalScope('location_filter')) {
            $productsQuery->withoutGlobalScope('location_filter');
        }

        $products = $productsQuery->with(['variants' => function($query) {
                $query->where('is_active', true);
            }, 'variants.ingredients'])
            ->where('is_active', true)
            ->orderBy('category')
            ->get()
            ->map(fn($p) => $this->formatProductImage($p));

        // Pobieramy aktywne lokale tenanta
        $locations = Schema::hasTable('locations') 
            ? Location::where('is_active', true)->get() 
            : collect([]);

        $hasMultiLocation = $locations->count() > 1;

        return Inertia::render('Shop/Index', [
            'hasEcommerceModule'   => $hasEcommerceModule,
            'products'             => $products,
            'locations'            => $locations,
            'hasMultiLocation'     => $hasMultiLocation,
            'minOrderAmount'       => (float) SystemSetting::get('min_order_amount', 40.00),
            'freeDeliverySettings' => [
                'enabled'   => filter_var(SystemSetting::get('free_delivery_enabled', '1'), FILTER_VALIDATE_BOOLEAN),
                'minAmount' => (float) SystemSetting::get('free_delivery_min_amount', 60.00),
            ],
            'upsellSettings'       => [
                'enabled'   => filter_var(SystemSetting::get('upsell_enabled', '1'), FILTER_VALIDATE_BOOLEAN),
            ],
            'halfHalfSettings'     => [
                'enabled'   => filter_var(SystemSetting::get('half_half_enabled', '1'), FILTER_VALIDATE_BOOLEAN),
            ],
        ]);
    }

    /**
     * Strona karty dań / menu (podgląd bez koszyka lub pełny)
     */
    public function menu()
    {
        $hasEcommerceModule = $this->isEcommerceEnabled();

        $productsQuery = Product::query();
        if (method_exists(Product::class, 'hasGlobalScope') && Product::hasGlobalScope('location_filter')) {
            $productsQuery->withoutGlobalScope('location_filter');
        }

        $products = $productsQuery->with(['variants' => function($query) {
                $query->where('is_active', true);
            }, 'variants.ingredients'])
            ->where('is_active', true)
            ->orderBy('category')
            ->get()
            ->map(fn($p) => $this->formatProductImage($p));

        $locations = Schema::hasTable('locations') 
            ? Location::where('is_active', true)->get() 
            : collect([]);

        return Inertia::render('Shop/Menu', [
            'hasEcommerceModule'   => $hasEcommerceModule,
            'products'             => $products,
            'locations'            => $locations,
            'hasMultiLocation'     => $locations->count() > 1,
            'ingredients'          => Ingredient::all(),
            'minOrderAmount'       => (float) SystemSetting::get('min_order_amount', 40.00),
            'freeDeliverySettings' => [
                'enabled'   => filter_var(SystemSetting::get('free_delivery_enabled', '1'), FILTER_VALIDATE_BOOLEAN),
                'minAmount' => (float) SystemSetting::get('free_delivery_min_amount', 60.00),
            ],
            'upsellSettings'       => [
                'enabled'   => filter_var(SystemSetting::get('upsell_enabled', '1'), FILTER_VALIDATE_BOOLEAN),
            ],
            'halfHalfSettings'     => [
                'enabled'   => filter_var(SystemSetting::get('half_half_enabled', '1'), FILTER_VALIDATE_BOOLEAN),
            ],
        ]);
    }

    /**
     * Śledzenie statusu zamówienia klienta po tokenie
     */
    public function orderStatus(string $token)
    {
        $order = Order::with([
                'items.variant.product',
                'items.modifiers.ingredient',
                'deliveryZone',
                'location'
            ])
            ->where('tracking_token', $token)
            ->firstOrFail();

        $order->items->each(function ($item) {
            if (optional($item->variant->product)->image) {
                $item->variant->product = $this->formatProductImage($item->variant->product);
            }
        });

        return Inertia::render('Shop/OrderStatus', [
            'order'           => $order,
            'restaurantPhone' => SystemSetting::get('restaurant_phone', '+48 500 600 700'),
        ]);
    }
}