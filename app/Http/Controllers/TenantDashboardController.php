<?php

namespace App\Http\Controllers;

use App\Models\DeliveryZone;
use App\Models\Ingredient;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\SystemSetting;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;

class TenantDashboardController extends Controller
{
    public function index()
    {
        $today = Carbon::today();

        // 1. KPI Dnia (Utarg, Liczba zamówień, Średni koszyk, Struktura płatności)
        $todayOrdersQuery = Order::whereDate('created_at', $today)
            ->where('status', '!=', 'anulowane');

        $todayRevenue = (float) (clone $todayOrdersQuery)->sum('total_price');
        $todayOrdersCount = (int) (clone $todayOrdersQuery)->count();
        $avgOrderValue = $todayOrdersCount > 0 ? round($todayRevenue / $todayOrdersCount, 2) : 0;

        $paymentBreakdown = (clone $todayOrdersQuery)
            ->select('payment_method', DB::raw('SUM(total_price) as total'))
            ->groupBy('payment_method')
            ->pluck('total', 'payment_method')
            ->toArray();

        // 2. Puls Kuchni i Dostaw (Live Status z KDS i Kierowców)
        $livePulse = [
            'nowe'            => Order::where('status', 'nowe')->count(),
            'w_przygotowaniu' => Order::where('status', 'w_przygotowaniu')->count(),
            'gotowe'          => Order::where('status', 'gotowe')->count(),
            'w_dostawie'      => Order::where('status', 'w_dostawie')->count(),
        ];

        // 3. Kanały sprzedaży oraz udział Pyszne.pl dzisiaj
        $channelTypes = (clone $todayOrdersQuery)
            ->select('type', DB::raw('COUNT(*) as count'))
            ->groupBy('type')
            ->pluck('count', 'type')
            ->toArray();

        $pyszneOrdersToday = Schema::hasColumn('orders', 'source')
            ? (clone $todayOrdersQuery)->where('source', 'pyszne')->count()
            : 0;

        $pyszneActive = false;
        if (Schema::hasTable('pyszne_integrations')) {
            $pyszneActive = (bool) DB::table('pyszne_integrations')->value('is_active');
        }

        // 4. Alerty Magazynowe (Surowce gdzie stan lokalny <= min_stock_local)
        $lowStockIngredients = Ingredient::whereColumn('stock_local', '<=', 'min_stock_local')
            ->orderByRaw('(stock_local - min_stock_local) ASC')
            ->take(6)
            ->get(['id', 'name', 'unit', 'stock_local', 'min_stock_local', 'stock_main']);

        // 5. Zespół na zmianie (RCP Live) + Estymowany Koszt Pracy (Labor Cost %)
        $activeShifts = [];
        $laborCostToday = 0;

        if (class_exists(\App\Models\WorkShift::class) && Schema::hasTable('work_shifts')) {
            $hasHourlyRate = Schema::hasColumn('users', 'hourly_rate');

            $activeShifts = \App\Models\WorkShift::with('user:id,name,role')
                ->whereNull('clock_out')
                ->orderBy('clock_in')
                ->get();

            $todayShifts = \App\Models\WorkShift::with($hasHourlyRate ? 'user:id,hourly_rate' : 'user:id')
                ->whereDate('clock_in', $today)
                ->get();

            foreach ($todayShifts as $shift) {
                $end = $shift->clock_out ? Carbon::parse($shift->clock_out) : Carbon::now();
                $minutes = max(0, Carbon::parse($shift->clock_in)->diffInMinutes($end) - ($shift->break_minutes ?? 0));
                $rate = $hasHourlyRate ? ($shift->user?->hourly_rate ?? 0) : 0;
                $laborCostToday += ($minutes / 60) * $rate;
            }
        }

        $laborCostPercent = $todayRevenue > 0 ? round(($laborCostToday / $todayRevenue) * 100, 1) : 0;

        // 6. Top 5 Bestsellerów Dnia
        $topProductsToday = OrderItem::select('product_variant_id', DB::raw('SUM(quantity) as total_qty'))
            ->whereHas('order', function ($q) use ($today) {
                $q->whereDate('created_at', $today)->where('status', '!=', 'anulowane');
            })
            ->with('variant.product')
            ->groupBy('product_variant_id')
            ->orderByDesc('total_qty')
            ->take(5)
            ->get()
            ->map(fn ($item) => [
                'name' => ($item->variant && $item->variant->product)
                    ? $item->variant->product->name . ' (' . $item->variant->size_name . ')'
                    : 'Produkt',
                'qty'  => (int) $item->total_qty,
            ]);

        // 7. Checklista Startowa (Onboarding nowego lokalu)
        $hasRestaurantData = !empty(SystemSetting::get('restaurant_name'))
            && !empty(SystemSetting::get('restaurant_phone'))
            && !empty(SystemSetting::get('restaurant_address'));

        $hasProducts = Schema::hasTable('products') && Product::count() > 0;

        $hasAppearance = !empty(SystemSetting::get('cms_hero_title'))
            || !empty(SystemSetting::get('cms_logo_path'));

        $hasDeliveryZones = Schema::hasTable('delivery_zones') && DeliveryZone::count() > 0;

        $onboardingSteps = [
            [
                'key'         => 'restaurant_data',
                'title'       => 'Uzupełnij dane kontaktowe i adres lokalu',
                'description' => 'Nazwa restauracji, telefon i adres widoczne dla klientów oraz na paragonach.',
                'completed'   => $hasRestaurantData,
                'route'       => route('admin.settings.edit'),
                'cta'         => 'Ustawienia lokalu',
            ],
            [
                'key'         => 'menu_products',
                'title'       => 'Dodaj pierwsze pozycje do karty dań',
                'description' => 'Wprowadź dania, warianty rozmiarowe, gramaturę oraz listę alergenów.',
                'completed'   => $hasProducts,
                'route'       => route('manager.products.index'),
                'cta'         => 'Kreator Menu',
            ],
            [
                'key'         => 'store_cms',
                'title'       => 'Spersonalizuj wygląd strony i baner powitalny',
                'description' => 'Wgraj logo, zdjęcie główne oraz wybierz jasny lub ciemny motyw sklepu.',
                'completed'   => $hasAppearance,
                'route'       => route('admin.settings.edit'),
                'cta'         => 'Wygląd sklepu',
            ],
            [
                'key'         => 'delivery_zones',
                'title'       => 'Skonfiguruj strefy dostaw i minimalną kwotę zamówienia',
                'description' => 'Określ zasięg dowozu, koszt dostawy oraz próg darmowej dostawy.',
                'completed'   => $hasDeliveryZones,
                'route'       => route('manager.delivery_zones.index'),
                'cta'         => 'Strefy dostaw',
            ],
        ];

        $completedStepsCount = collect($onboardingSteps)->where('completed', true)->count();

        return Inertia::render('Dashboard', [
            'kpi' => [
                'today_revenue'      => round($todayRevenue, 2),
                'today_orders'       => $todayOrdersCount,
                'avg_order_value'    => $avgOrderValue,
                'labor_cost_today'   => round($laborCostToday, 2),
                'labor_cost_percent' => $laborCostPercent,
                'payments'           => [
                    'gotowka' => round((float) ($paymentBreakdown['gotówka'] ?? $paymentBreakdown['gotowka'] ?? 0), 2),
                    'karta'   => round((float) ($paymentBreakdown['karta'] ?? 0), 2),
                    'online'  => round((float) ($paymentBreakdown['online'] ?? 0), 2),
                ],
            ],
            'livePulse'           => $livePulse,
            'channels'            => [
                'lokal'         => (int) ($channelTypes['lokal'] ?? 0),
                'wynos'         => (int) ($channelTypes['wynos'] ?? 0),
                'dostawa'       => (int) ($channelTypes['dostawa'] ?? 0),
                'pyszne_count'  => (int) $pyszneOrdersToday,
                'pyszne_active' => $pyszneActive,
            ],
            'lowStockIngredients' => $lowStockIngredients,
            'activeShifts'        => $activeShifts,
            'topProductsToday'    => $topProductsToday,
            'onboarding'          => [
                'steps'     => $onboardingSteps,
                'completed' => $completedStepsCount,
                'total'     => count($onboardingSteps),
            ],
        ]);
    }
}