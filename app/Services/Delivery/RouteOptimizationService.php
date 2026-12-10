<?php

namespace App\Services\Delivery;

use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\SystemSetting;

class RouteOptimizationService
{
    private float $pizzeriaLat;
    private float $pizzeriaLng;

    public function __construct()
    {
        $savedLat = (float) SystemSetting::get('restaurant_lat', 0);
        $savedLng = (float) SystemSetting::get('restaurant_lng', 0);

        $this->pizzeriaLat = $savedLat !== 0.0
            ? $savedLat
            : (float) config('app.pizzeria_lat', 53.1301);

        $this->pizzeriaLng = $savedLng !== 0.0
            ? $savedLng
            : (float) config('app.pizzeria_lng', 23.1558);
    }

    public function calculateDistance(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371.0;

        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a = sin($dLat / 2) * sin($dLat / 2)
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
            * sin($dLon / 2) * sin($dLon / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return round($earthRadius * $c, 2);
    }

    public function assignZoneAndDriver(Order $order): void
    {
        [$orderLat, $orderLng] = $this->extractOrderCoordinates($order);

        if ($orderLat === 0.0 || $orderLng === 0.0) {
            return;
        }

        $distanceKm = $this->calculateDistance($this->pizzeriaLat, $this->pizzeriaLng, $orderLat, $orderLng);

        $zone = DeliveryZone::where('is_active', true)
            ->where('max_distance_km', '>=', $distanceKm)
            ->orderBy('max_distance_km', 'asc')
            ->first();

        if ($zone) {
            $order->delivery_zone_id = $zone->id;

            if ($zone->default_driver_id && !$order->driver_id) {
                $order->driver_id = $zone->default_driver_id;
            }

            $order->save();
        }
    }

    public function optimizeDriverRoute(int $driverId): void
    {
        $orders = Order::where('driver_id', $driverId)
            ->where('type', 'dostawa')
            ->whereIn('status', ['nowe', 'w_przygotowaniu', 'gotowe', 'w_dostawie'])
            ->get();

        if ($orders->isEmpty()) {
            return;
        }

        $withCoords = [];
        $withoutCoords = [];

        foreach ($orders as $ord) {
            [$lat, $lng] = $this->extractOrderCoordinates($ord);
            if ($lat !== 0.0 && $lng !== 0.0) {
                $withCoords[] = ['order' => $ord, 'lat' => $lat, 'lng' => $lng];
            } else {
                $withoutCoords[] = $ord;
            }
        }

        $sequence = 1;
        $currentLat = $this->pizzeriaLat;
        $currentLng = $this->pizzeriaLng;

        while (!empty($withCoords)) {
            $nearestKey = null;
            $minDistance = INF;

            foreach ($withCoords as $key => $entry) {
                $dist = $this->calculateDistance($currentLat, $currentLng, $entry['lat'], $entry['lng']);
                if ($dist < $minDistance) {
                    $minDistance = $dist;
                    $nearestKey = $key;
                }
            }

            if ($nearestKey !== null) {
                $nextEntry = $withCoords[$nearestKey];
                $nextEntry['order']->update(['route_sequence' => $sequence]);

                $currentLat = $nextEntry['lat'];
                $currentLng = $nextEntry['lng'];

                unset($withCoords[$nearestKey]);
                $sequence++;
            }
        }

        foreach ($withoutCoords as $ord) {
            $ord->update(['route_sequence' => $sequence]);
            $sequence++;
        }
    }

    private function extractOrderCoordinates(Order $order): array
    {
        $lat = (float) ($order->delivery_lat ?? $order->lat ?? 0);
        $lng = (float) ($order->delivery_lng ?? $order->lng ?? 0);

        return [$lat, $lng];
    }
}