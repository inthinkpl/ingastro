<?php

namespace App\Listeners;

use App\Events\OrderStatusUpdated;
use App\Models\Tenant;
use App\Notifications\OrderStatusPushNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Schema;

class SendOrderStatusPushListener implements ShouldQueue
{
    use InteractsWithQueue;

    /**
     * Obsługuje zdarzenie zmiany statusu zamówienia.
     */
    public function handle(OrderStatusUpdated $event): void
    {
        $order = $event->order;

        // Jeśli worker kolejki nie zainicjalizował tenanta automatycznie, spróbuj ustalić go z modelu zamówienia
        if (function_exists('tenancy') && !tenancy()->initialized) {
            $tenantId = $order->tenant_id ?? $this->resolveTenantIdFromOrderConnection($order);
            if ($tenantId && ($tenant = Tenant::on('mysql')->find($tenantId))) {
                tenancy()->initialize($tenant);
            }
        }

        // Ochrona przed wykonaniem na bazie centralnej, jeśli tabela push_subscriptions istnieje tylko w bazach lokali
        if (!Schema::hasTable('push_subscriptions')) {
            return;
        }

        // 1. Scenariusz A: Zalogowany użytkownik z aktywną subskrypcją Web Push na swoim koncie
        if ($order->user && $order->user->pushSubscriptions()->exists()) {
            $order->user->notify(new OrderStatusPushNotification($order, $order->status));
            return;
        }

        // 2. Scenariusz B: Klient niezalogowany (Gość) z subskrypcją przypisaną do zamówienia
        if ($order->pushSubscriptions()->exists()) {
            $order->notify(new OrderStatusPushNotification($order, $order->status));
        }
    }

    private function resolveTenantIdFromOrderConnection(object $order): ?string
    {
        try {
            $dbName = $order->getConnection()->getDatabaseName();
            if ($dbName && str_starts_with($dbName, 'tenant_')) {
                return substr($dbName, strlen('tenant_'));
            }
        } catch (\Throwable $e) {
        }

        return null;
    }
}