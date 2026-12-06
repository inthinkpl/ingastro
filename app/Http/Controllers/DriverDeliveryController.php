<?php

namespace App\Http\Controllers;

use App\Events\OrderStatusUpdated;
use App\Models\Order;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\Delivery\RouteOptimizationService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Inertia\Inertia;

class DriverDeliveryController extends Controller
{
    /**
     * Wyświetla aktywną trasę kierowcy oraz wszystkie zamówienia z dostawą.
     */
    public function index()
    {
        $user = auth()->user();

        // 1. Pobieramy adres lokalu z Ustawień Globalnych tenanta (zamiast ul. Świętego Mikołaja 2/2)
        $restaurantAddress = $this->getRestaurantAddress();
        $pizzeriaCoords = $this->getRestaurantCoordinates($restaurantAddress);

        // Nadpisujemy config w trakcie żądania, aby RouteOptimizationService również używał adresu lokalu tenanta
        config([
            'app.pizzeria_lat' => $pizzeriaCoords['lat'],
            'app.pizzeria_lng' => $pizzeriaCoords['lng'],
        ]);

        // 2. Pobieramy aktywne zamówienia z dostawą wraz z pozycjami i opcjami
        $query = Order::with([
                'deliveryZone',
                'items.variant.product',
                'items.modifiers.ingredient',
            ])
            ->where('type', 'dostawa')
            ->whereIn('status', ['nowe', 'w_przygotowaniu', 'gotowe', 'w_dostawie']);

        if ($user->role === 'driver') {
            $query->where(function ($q) use ($user) {
                $q->where('driver_id', $user->id)
                  ->orWhereNull('driver_id');
            });
        } else {
            $query->with('driver:id,name');
        }

        $orders = $query->get()->map(function (Order $order) use ($pizzeriaCoords) {
            return $this->ensureOrderCoordinates($order, $pizzeriaCoords);
        });

        // 3. Sortowanie według optymalnej trasy (Lokal -> #1 -> #2 -> #3...)
        if ($user->role === 'driver') {
            $orders = $this->sortByNearestNeighbor($orders, $pizzeriaCoords['lat'], $pizzeriaCoords['lng']);

            foreach ($orders as $index => $order) {
                $order->setAttribute('route_stop', $index + 1);
                $order->setAttribute('route_sequence', $index + 1);
                $order->setAttribute('route_group', 'driver-' . $user->id);
                $order->setAttribute('route_group_label', 'Moja trasa');               
            }
        } else {
            $orders = $orders
                ->groupBy(fn (Order $order) => $order->driver_id ?? 0)
                ->sortKeys()
                ->flatMap(function (Collection $routeOrders, $driverId) use ($pizzeriaCoords) {
                    $orderedRoute = $this->sortByNearestNeighbor(
                        $routeOrders,
                        $pizzeriaCoords['lat'],
                        $pizzeriaCoords['lng']
                    );

                    $driver = $routeOrders->first()?->driver;
                    $group = $driverId ? 'driver-' . $driverId : 'unassigned';
                    $label = $driver?->name ?? 'Do przypisania';

                    foreach ($orderedRoute as $index => $order) {
                        $order->setAttribute('route_stop', $index + 1);
                        $order->setAttribute('route_sequence', $index + 1);
                        $order->setAttribute('route_group', $group);
                        $order->setAttribute('route_group_label', $label);
                    }

                    return $orderedRoute;
                })
                ->values();
        }

        return Inertia::render('Driver/Dashboard', [
            'orders'           => $orders,
            'can_navigate'     => $user->role === 'driver',
            'pizzeria_address' => $restaurantAddress,
            'pizzeria_coords'  => $pizzeriaCoords,
        ]);
    }

    /**
     * Odbiór paczki z pizzerii / rozpoczęcie kursu.
     */
    public function pickupOrder(Order $order)
    {
        $driverId = $order->driver_id ?? auth()->id();

        $order->update([
            'status'    => 'w_dostawie',
            'driver_id' => $driverId,
        ]);

        if ($driverId) {
            $this->syncConfigWithRestaurantCoords();
            app(RouteOptimizationService::class)->optimizeDriverRoute($driverId);
        }

        event(new OrderStatusUpdated($order));

        return redirect()->back()->with('success', "Zamówienie #{$order->id} odebrane z kuchni.");
    }

    /**
     * Oznaczenie zamówienia jako dostarczone do klienta.
     */
    public function completeOrder(Order $order)
    {
        $order->update([
            'status'         => 'dostarczone',
            'payment_status' => 'opłacone',
        ]);

        if ($order->driver_id) {
            $this->syncConfigWithRestaurantCoords();
            app(RouteOptimizationService::class)->optimizeDriverRoute($order->driver_id);
        }

        event(new OrderStatusUpdated($order));

        return redirect()->back()->with('success', "Zamówienie #{$order->id} zostało pomyślnie dostarczone.");
    }

    /**
     * Ręczne przypisanie kierowcy przez Menedżera.
     */
    public function assignDriver(Request $request, Order $order)
    {
        $validated = $request->validate([
            'driver_id' => 'required|exists:users,id',
        ]);

        $order->update([
            'driver_id' => $validated['driver_id'],
        ]);

        $this->syncConfigWithRestaurantCoords();
        app(RouteOptimizationService::class)->optimizeDriverRoute($validated['driver_id']);

        event(new OrderStatusUpdated($order));

        return redirect()->back()->with('success', "Zamówienie #{$order->id} zostało przypisane do kierowcy.");
    }

    /**
     * Widok rozliczenia kasetki gotówkowej u Menedżera.
     */
    public function managerIndex()
    {
        $drivers = User::where('role', 'driver')
            ->with(['orders' => function ($q) {
                $q->where('type', 'dostawa')
                  ->where('status', 'dostarczone')
                  ->where('payment_method', 'gotówka')
                  ->where('payment_status', 'opłacone');
            }])
            ->get()
            ->map(function ($driver) {
                $cashAmount = $driver->orders->sum('total_price');
                return [
                    'id'             => $driver->id,
                    'name'           => $driver->name,
                    'email'          => $driver->email,
                    'unsettled_cash' => (float) $cashAmount,
                    'orders_count'   => $driver->orders->count(),
                ];
            });

        return Inertia::render('Manager/Reconciliation', [
            'drivers' => $drivers,
        ]);
    }

    /**
     * Zerowanie stanu kasetki kierowcy.
     */
    public function settleDriver(User $driver)
    {
        Order::where('driver_id', $driver->id)
            ->where('type', 'dostawa')
            ->where('status', 'dostarczone')
            ->where('payment_method', 'gotówka')
            ->update(['payment_status' => 'rozliczone_menedżer']);

        return redirect()->back()->with('success', "Gotówka kierowcy {$driver->name} została rozliczona.");
    }

    /**
     * Pobiera adres lokalu z Ustawień Globalnych.
     */
    private function getRestaurantAddress(): string
    {
        return trim((string) (
            SystemSetting::get('restaurant_address')
            ?: SystemSetting::get('address')
            ?: 'ul. Legionowa 14, 15-099 Białystok'
        ));
    }

    /**
     * Wyznacza współrzędne GPS lokalu z ustawień lub geokodowania adresu.
     */
    private function getRestaurantCoordinates(string $restaurantAddress): array
    {
        $savedLat = (float) SystemSetting::get('restaurant_lat', 0);
        $savedLng = (float) SystemSetting::get('restaurant_lng', 0);

        if ($savedLat !== 0.0 && $savedLng !== 0.0) {
            return ['lat' => $savedLat, 'lng' => $savedLng];
        }

        return $this->geocodeAddress($restaurantAddress, ['lat' => 53.1301, 'lng' => 23.1558]);
    }

    private function syncConfigWithRestaurantCoords(): void
    {
        $coords = $this->getRestaurantCoordinates($this->getRestaurantAddress());
        config([
            'app.pizzeria_lat' => $coords['lat'],
            'app.pizzeria_lng' => $coords['lng'],
        ]);
    }

    /**
     * Upewnia się, że zamówienie ma przypisane współrzędne lat/lng dla mapy i sortowania.
     */
    private function ensureOrderCoordinates(Order $order, array $fallbackCoords): Order
    {
        $lat = (float) ($order->delivery_lat ?? $order->lat ?? 0);
        $lng = (float) ($order->delivery_lng ?? $order->lng ?? 0);

        if ($lat === 0.0 || $lng === 0.0) {
            $coords = $this->geocodeAddress((string) $order->delivery_address, $fallbackCoords);
            $lat = $coords['lat'];
            $lng = $coords['lng'];
        }

        $order->setAttribute('lat', $lat);
        $order->setAttribute('lng', $lng);
        $order->setAttribute('delivery_lat', $lat);
        $order->setAttribute('delivery_lng', $lng);

        return $order;
    }

    /**
     * Sortuje kolekcję zamówień algorytmem Najbliższego Sąsiada od adresu lokalu.
     */
    private function sortByNearestNeighbor(Collection $orders, float $startLat, float $startLng): Collection
    {
        $unvisited = $orders->values()->all();
        $ordered = [];
        $currentLat = $startLat;
        $currentLng = $startLng;

        while (!empty($unvisited)) {
            $closestIndex = 0;
            $shortestDistance = PHP_FLOAT_MAX;

            foreach ($unvisited as $idx => $order) {
                $lat = (float) ($order->delivery_lat ?? $order->lat ?? 0);
                $lng = (float) ($order->delivery_lng ?? $order->lng ?? 0);
                $dist = $this->haversineKm($currentLat, $currentLng, $lat, $lng);

                if ($dist < $shortestDistance) {
                    $shortestDistance = $dist;
                    $closestIndex = $idx;
                }
            }

            $nextOrder = $unvisited[$closestIndex];
            $nextOrder->setAttribute('distance_km', round($shortestDistance, 2));

            $ordered[] = $nextOrder;
            $currentLat = (float) ($nextOrder->delivery_lat ?? $nextOrder->lat ?? $currentLat);
            $currentLng = (float) ($nextOrder->delivery_lng ?? $nextOrder->lng ?? $currentLng);

            array_splice($unvisited, $closestIndex, 1);
        }

        return collect($ordered);
    }

    private function haversineKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        if ($lat1 === 0.0 || $lng1 === 0.0 || $lat2 === 0.0 || $lng2 === 0.0) {
            return 9999.0;
        }

        $earthRadius = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) * sin($dLat / 2)
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
            * sin($dLng / 2) * sin($dLng / 2);

        return $earthRadius * (2 * atan2(sqrt($a), sqrt(1 - $a)));
    }

    private function geocodeAddress(string $address, array $fallback): array
    {
        $clean = trim($address);
        if ($clean === '') {
            return $fallback;
        }

        $cacheKey = 'geo_addr_' . md5(mb_strtolower($clean));

        return Cache::rememberForever($cacheKey, function () use ($clean, $fallback) {
            try {
                $response = Http::withHeaders([
                    'User-Agent' => 'InGastroERP/1.0 (kontakt@ingastro.pl)',
                ])->timeout(4)->get('https://nominatim.openstreetmap.org/search', [
                    'q'      => $clean . ', Polska',
                    'format' => 'json',
                    'limit'  => 1,
                ]);

                if ($response->successful() && !empty($response->json()[0])) {
                    return [
                        'lat' => (float) $response->json()[0]['lat'],
                        'lng' => (float) $response->json()[0]['lon'],
                    ];
                }
            } catch (\Throwable $e) {
                // fallback poniżej
            }

            return $fallback;
        });
    }
}