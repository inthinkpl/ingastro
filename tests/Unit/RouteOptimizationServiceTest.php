<?php

namespace Tests\Unit;

use App\Models\Order;
use App\Services\Delivery\RouteOptimizationService;
use Tests\TestCase;

class RouteOptimizationServiceTest extends TestCase
{
    public function test_orders_pending_delivery_stops_by_proximity_and_appends_stops_without_coordinates(): void
    {
        config([
            'app.pizzeria_lat' => 0,
            'app.pizzeria_lng' => 0,
        ]);

        $orders = collect([
            $this->order(1, 0.03, 0),
            $this->order(2, 0.01, 0),
            $this->order(3, 0.02, 0),
            $this->order(5, null, null, 8),
            $this->order(4, null, null, 3),
        ]);

        $route = app(RouteOptimizationService::class)->orderByOptimalRoute($orders);

        $this->assertSame([2, 3, 1, 4, 5], $route->pluck('id')->all());
        $this->assertSame([1, 2, 3, 4, 5], $route->pluck('route_sequence')->all());
    }

    public function test_keeps_deliveries_already_in_progress_in_their_existing_order(): void
    {
        config([
            'app.pizzeria_lat' => 0,
            'app.pizzeria_lng' => 0,
        ]);

        $orders = collect([
            $this->order(10, 0.03, 0, 2, 'w_dostawie'),
            $this->order(11, 0.01, 0, 1, 'w_dostawie'),
            $this->order(12, 0.02, 0),
        ]);

        $route = app(RouteOptimizationService::class)->orderByOptimalRoute($orders);

        $this->assertSame([11, 10, 12], $route->pluck('id')->all());
        $this->assertSame([1, 2, 3], $route->pluck('route_sequence')->all());
    }

    public function test_improves_the_nearest_neighbor_route_with_two_opt(): void
    {
        config([
            'app.pizzeria_lat' => 0,
            'app.pizzeria_lng' => 0,
        ]);

        $coordinates = [
            [1, 3],
            [2, 7],
            [7, 6],
            [7, 3],
            [8, 9],
            [8, 6],
        ];
        $orders = collect($coordinates)
            ->map(fn (array $point, int $index) => $this->order(
                $index + 1,
                $point[0] / 1000,
                $point[1] / 1000,
            ));

        $route = app(RouteOptimizationService::class)->orderByOptimalRoute($orders);

        $this->assertSame([1, 2, 5, 6, 3, 4], $route->pluck('id')->all());
    }

    private function order(int $id, ?float $lat, ?float $lng, ?int $routeSequence = null, string $status = 'gotowe'): Order
    {
        $order = new Order([
            'lat' => $lat,
            'lng' => $lng,
            'route_sequence' => $routeSequence,
            'status' => $status,
        ]);
        $order->id = $id;

        return $order;
    }
}
