<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Ingredient;
use App\Models\SystemSetting;
use App\Models\Location;
use App\Models\Order;
use App\Models\Promotion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;

class ShopController extends Controller
{
    private function formatTenantImage(?string $path): ?string
    {
        if (!$path) {
            return null;
        }
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }
        $clean = ltrim($path, '/');
        if (str_starts_with($clean, 'storage/')) {
            $clean = substr($clean, 8);
        }
        return tenant_asset($clean);
    }

    private function formatProductImage($product)
    {
        if ($product->image) {
            $product->image = $this->formatTenantImage($product->image);
        }
        return $product;
    }

    private function getTenantFeatures(): array
    {
        $tenantModules = tenant()?->enabled_features
            ?? tenant('enabled_features')
            ?? tenant('modules')
            ?? tenant('features')
            ?? [];

        if (is_string($tenantModules)) {
            $tenantModules = json_decode($tenantModules, true) ?? [];
        }

        return is_array($tenantModules) ? $tenantModules : [];
    }

    private function hasBomEnabled(): bool
    {
        return in_array('inventory_bom', $this->getTenantFeatures(), true);
    }

    private function hasMultiLocationEnabled(): bool
    {
        return in_array('multi_location', $this->getTenantFeatures(), true);
    }

    private function isEcommerceEnabled(): bool
    {
        $tenantModules = $this->getTenantFeatures();

        if (empty($tenantModules)) {
            return false;
        }

        $hasModule = in_array('shop', $tenantModules, true)
            || in_array('ecommerce', $tenantModules, true)
            || in_array('online_orders', $tenantModules, true);

        if (!$hasModule) {
            return false;
        }

        if (!filter_var(SystemSetting::get('is_ecommerce_active', '1'), FILTER_VALIDATE_BOOLEAN)) {
            return false;
        }

        $pausedUntilRaw = SystemSetting::get('ecommerce_paused_until');
        if ($pausedUntilRaw) {
            if (Carbon::parse($pausedUntilRaw)->isFuture()) {
                return false;
            }
            SystemSetting::set('ecommerce_paused_until', '');
        }

        return true;
    }

    private function hasOnlinePayment(): bool
    {
        $onlineEnabled = filter_var(SystemSetting::get('online_payments_enabled', '0'), FILTER_VALIDATE_BOOLEAN);
        if (!$onlineEnabled) {
            return false;
        }

        $gateway = SystemSetting::get('payment_gateway', 'payu');

        if ($gateway === 'payu') {
            return !empty(SystemSetting::get('payu_pos_id'))
                && !empty(SystemSetting::get('payu_client_id'))
                && !empty(SystemSetting::get('payu_client_secret'))
                && !empty(SystemSetting::get('payu_second_key'));
        }

        return false;
    }

    private function getCmsSettings(): array
    {
        $restaurantName = SystemSetting::get('restaurant_name', 'Nasz Lokal');

        return [
            'restaurant_name'  => $restaurantName,
            'logo_path'        => $this->formatTenantImage(SystemSetting::get('cms_logo_path')),
            'hero_badge'       => SystemSetting::get('cms_hero_badge', 'Świeże składniki i autorskie receptury'),
            'hero_title'       => $this->formatTenantImage(SystemSetting::get('cms_hero_title'))
                ? SystemSetting::get('cms_hero_title')
                : SystemSetting::get('cms_hero_title', $restaurantName . ' – Zamów online z dostawą lub odbiorem'),
            'hero_subtitle'    => SystemSetting::get('cms_hero_subtitle', 'Wybierz swoje ulubione dania z naszej karty i złóż zamówienie w kilkanaście sekund.'),
            'hero_image_path'  => $this->formatTenantImage(SystemSetting::get('cms_hero_image_path')),
            'about_title'      => SystemSetting::get('cms_about_title', ''),
            'about_text'       => SystemSetting::get('cms_about_text', ''),
            'contact_title'    => SystemSetting::get('cms_contact_title', 'Odwiedź nas lub zadzwoń'),
            'contact_subtitle' => SystemSetting::get('cms_contact_subtitle', 'Masz pytania dotyczące menu lub dostawy? Skontaktuj się z naszym lokalem.'),
            'opening_hours'    => SystemSetting::get('cms_opening_hours', "Pon - Czw: 11:00 - 22:00\nPt - Sob: 11:00 - 23:00\nNiedziela: 12:00 - 22:00"),
            'contact_phone'    => SystemSetting::get('restaurant_phone', ''),
            'contact_email'    => SystemSetting::get('restaurant_email', ''),
            'map_embed_url'    => SystemSetting::get('cms_map_embed_url', ''),
            'privacy_policy'   => SystemSetting::get('cms_privacy_policy', ''),
            'terms_of_service' => SystemSetting::get('cms_terms_of_service', ''),
        ];
    }

    public function index()
    {
        $hasEcommerceModule = $this->isEcommerceEnabled();
        $hasBomModule = $this->hasBomEnabled();
        $hasMultiLocationFeature = $this->hasMultiLocationEnabled();

        $relations = [
            'variants' => function ($query) {
                $query->where('is_active', true);
            },
            'activeOptionGroups.activeOptions',
        ];

        if ($hasBomModule) {
            $relations[] = 'variants.ingredients';
        }

        $productsQuery = Product::query();
        if (method_exists(Product::class, 'hasGlobalScope') && Product::hasGlobalScope('location_filter')) {
            $productsQuery->withoutGlobalScope('location_filter');
        }

        $products = $productsQuery->with($relations)
            ->where('is_active', true)
            ->orderBy('category')
            ->get()
            ->map(fn ($p) => $this->formatProductImage($p));

        $locations = Schema::hasTable('locations')
            ? Location::where('is_active', true)->get()
            : collect([]);

        $promotions = Schema::hasTable('promotions')
            ? Promotion::where('is_active', true)->with('rewardVariant.product')->get()
            : collect([]);

        return Inertia::render('Shop/Index', [
            'hasEcommerceModule'   => $hasEcommerceModule,
            'hasBomModule'         => $hasBomModule,
            'hasOnlinePayment'     => $this->hasOnlinePayment(),
            'cmsSettings'          => $this->getCmsSettings(),
            'products'             => $products,
            'promotions'           => $promotions,
            'locations'            => $locations,
            'hasMultiLocation'     => $hasMultiLocationFeature && $locations->count() > 1,
            'minOrderAmount'       => (float) SystemSetting::get('min_order_amount', 40.00),
            'freeDeliverySettings' => [
                'enabled'   => filter_var(SystemSetting::get('free_delivery_enabled', '1'), FILTER_VALIDATE_BOOLEAN),
                'minAmount' => (float) SystemSetting::get('free_delivery_min_amount', 60.00),
            ],
            'packagingFeeSettings' => [
                'enabled' => filter_var(SystemSetting::get('packaging_fee_enabled', '0'), FILTER_VALIDATE_BOOLEAN),
                'amount'  => (float) SystemSetting::get('packaging_fee_amount', 0),
            ],
            'upsellSettings'       => [
                'enabled' => filter_var(SystemSetting::get('upsell_enabled', '1'), FILTER_VALIDATE_BOOLEAN),
            ],
            'halfHalfSettings'     => [
                'enabled' => filter_var(SystemSetting::get('half_half_enabled', '1'), FILTER_VALIDATE_BOOLEAN),
            ],
        ]);
    }

    public function menu()
    {
        $hasEcommerceModule = $this->isEcommerceEnabled();
        $hasBomModule = $this->hasBomEnabled();
        $hasMultiLocationFeature = $this->hasMultiLocationEnabled();

        $relations = [
            'variants' => function ($query) {
                $query->where('is_active', true);
            },
            'activeOptionGroups.activeOptions',
        ];

        if ($hasBomModule) {
            $relations[] = 'variants.ingredients';
        }

        $productsQuery = Product::query();
        if (method_exists(Product::class, 'hasGlobalScope') && Product::hasGlobalScope('location_filter')) {
            $productsQuery->withoutGlobalScope('location_filter');
        }

        $products = $productsQuery->with($relations)
            ->where('is_active', true)
            ->orderBy('category')
            ->get()
            ->map(fn ($p) => $this->formatProductImage($p));

        $locations = Schema::hasTable('locations')
            ? Location::where('is_active', true)->get()
            : collect([]);

        $promotions = Schema::hasTable('promotions')
            ? Promotion::where('is_active', true)->with('rewardVariant.product')->get()
            : collect([]);

        return Inertia::render('Shop/Menu', [
            'hasEcommerceModule'   => $hasEcommerceModule,
            'hasBomModule'         => $hasBomModule,
            'hasOnlinePayment'     => $this->hasOnlinePayment(),
            'cmsSettings'          => $this->getCmsSettings(),
            'products'             => $products,
            'promotions'           => $promotions,
            'locations'            => $locations,
            'hasMultiLocation'     => $hasMultiLocationFeature && $locations->count() > 1,
            'ingredients'          => $hasBomModule ? Ingredient::all() : collect([]),
            'minOrderAmount'       => (float) SystemSetting::get('min_order_amount', 40.00),
            'freeDeliverySettings' => [
                'enabled'   => filter_var(SystemSetting::get('free_delivery_enabled', '1'), FILTER_VALIDATE_BOOLEAN),
                'minAmount' => (float) SystemSetting::get('free_delivery_min_amount', 60.00),
            ],
            'packagingFeeSettings' => [
                'enabled' => filter_var(SystemSetting::get('packaging_fee_enabled', '0'), FILTER_VALIDATE_BOOLEAN),
                'amount'  => (float) SystemSetting::get('packaging_fee_amount', 0),
            ],
            'upsellSettings'       => [
                'enabled' => filter_var(SystemSetting::get('upsell_enabled', '1'), FILTER_VALIDATE_BOOLEAN),
            ],
            'halfHalfSettings'     => [
                'enabled' => filter_var(SystemSetting::get('half_half_enabled', '1'), FILTER_VALIDATE_BOOLEAN),
            ],
        ]);
    }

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
            'restaurantName'  => SystemSetting::get('restaurant_name', 'Nasz Lokal'),
            'restaurantPhone' => SystemSetting::get('restaurant_phone', ''),
        ]);
    }
}