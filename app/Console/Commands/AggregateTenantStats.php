<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Models\TenantUsageStat;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

class AggregateTenantStats extends Command
{
    protected $signature = 'tenants:aggregate-stats {--tenant= : Opcjonalne ID konkretnego tenanta}';
    protected $description = 'Agreguje statystyki użycia, adopcji modułów i błędów ze wszystkich baz tenantów do centrali.';

    public function handle(): int
    {
        $query = Tenant::on('mysql');
        if ($tenantId = $this->option('tenant')) {
            $query->where('id', $tenantId);
        }

        $tenants = $query->get();

        if ($tenants->isEmpty()) {
            $this->warn('Brak tenantów do przetworzenia.');
            return self::SUCCESS;
        }

        $this->info("Rozpoczynam agregację statystyk dla {$tenants->count()} lokali...");

        foreach ($tenants as $tenant) {
            try {
                $metrics = $this->collectMetricsForTenant($tenant);

                TenantUsageStat::updateOrCreate(
                    ['tenant_id' => (string) $tenant->id],
                    $metrics
                );

                $this->line(" ✔ [{$tenant->id}] Health: {$metrics['health_score']}% | Zamówienia 30d: {$metrics['orders_last_30d']}");
            } catch (\Throwable $e) {
                $this->error(" ✖ [{$tenant->id}] Błąd agregacji: {$e->getMessage()}");
            }
        }

        $this->info('Agregacja zakończona pomyślnie.');
        return self::SUCCESS;
    }

    private function collectMetricsForTenant(Tenant $tenant): array
    {
        $now = Carbon::now();
        $date7d = $now->copy()->subDays(7);
        $date30d = $now->copy()->subDays(30);
        $date24h = $now->copy()->subHours(24);
        $monthStart = $now->copy()->startOfMonth();

        $enabledFeatures = $tenant->enabled_features ?? [];
        if (is_string($enabledFeatures)) {
            $enabledFeatures = json_decode($enabledFeatures, true) ?? [];
        }

        // Rozmiar plików tenanta w MB
        $storageMb = $this->calculateTenantStorageMb((string) $tenant->id);

        return $tenant->run(function () use ($date7d, $date30d, $date24h, $monthStart, $enabledFeatures, $storageMb, $now) {
            $ordersTotal = 0;
            $orders7d = 0;
            $orders30d = 0;
            $gmv30d = 0.0;
            $ordersPos30d = 0;
            $ordersShop30d = 0;
            $ordersPyszne30d = 0;
            $lastOrderAt = null;
            $fiscalErrors24h = 0;
            $deliveryOrders30d = 0;

            if (Schema::hasTable('orders')) {
                $ordersTotal = DB::table('orders')->count();
                $orders7d = DB::table('orders')->where('created_at', '>=', $date7d)->count();
                $orders30d = DB::table('orders')->where('created_at', '>=', $date30d)->count();

                $totalCol = Schema::hasColumn('orders', 'total_price') ? 'total_price' : 'total';
                if (Schema::hasColumn('orders', 'payment_status')) {
                    $gmv30d = (float) DB::table('orders')
                        ->where('created_at', '>=', $date30d)
                        ->where('payment_status', 'opłacone')
                        ->sum($totalCol);
                } else {
                    $gmv30d = (float) DB::table('orders')
                        ->where('created_at', '>=', $date30d)
                        ->sum($totalCol);
                }

                $lastOrderRaw = DB::table('orders')->max('created_at');
                $lastOrderAt = $lastOrderRaw ? Carbon::parse($lastOrderRaw) : null;

                if (Schema::hasColumn('orders', 'source')) {
                    $ordersPos30d = DB::table('orders')->where('created_at', '>=', $date30d)->where('source', 'pos')->count();
                    $ordersShop30d = DB::table('orders')->where('created_at', '>=', $date30d)->whereIn('source', ['shop', 'web', 'qr'])->count();
                    $ordersPyszne30d = DB::table('orders')->where('created_at', '>=', $date30d)->where('source', 'pyszne')->count();
                }

                if (Schema::hasColumn('orders', 'type')) {
                    $deliveryOrders30d = DB::table('orders')
                        ->where('created_at', '>=', $date30d)
                        ->where('type', 'dostawa')
                        ->count();
                }

                if (Schema::hasColumn('orders', 'fiscal_status')) {
                    $fiscalErrors24h = DB::table('orders')
                        ->where('updated_at', '>=', $date24h)
                        ->where('fiscal_status', 'failed')
                        ->count();
                }
            }

            $productsCount = Schema::hasTable('products') ? DB::table('products')->count() : 0;
            $usersCount = Schema::hasTable('users') ? DB::table('users')->count() : 0;
            $hasDeliveryZones = Schema::hasTable('delivery_zones') && DB::table('delivery_zones')->exists();

            $hasOnlinePayments = false;
            if (Schema::hasTable('system_settings')) {
                $gateway = DB::table('system_settings')->where('key', 'payment_gateway')->value('value');
                $hasOnlinePayments = in_array($gateway, ['payu', 'stripe'], true);
            }

            $lastLoginAt = null;
            if (Schema::hasTable('users') && Schema::hasColumn('users', 'last_login_at')) {
                $rawLogin = DB::table('users')->max('last_login_at');
                $lastLoginAt = $rawLogin ? Carbon::parse($rawLogin) : null;
            } elseif (Schema::hasTable('sessions')) {
                $lastActivity = DB::table('sessions')->max('last_activity');
                $lastLoginAt = $lastActivity ? Carbon::createFromTimestamp((int) $lastActivity) : null;
            }

            // Licznik SMS z bieżącego miesiąca (jeśli istnieje tabela loyalty_otps lub sms_logs)
            $smsSentMonth = 0;
            if (Schema::hasTable('loyalty_otps')) {
                $smsSentMonth = DB::table('loyalty_otps')->where('created_at', '>=', $monthStart)->count();
            }

            // 1. Obliczenie postępu onboardingu (4 kamienie milowe po 25%)
            $onboardingProgress = 25; // Krok 1: Rejestracja ukończona
            if ($productsCount >= 5) {
                $onboardingProgress += 25; // Krok 2: Wprowadzone menu
            }
            if ($hasDeliveryZones || $hasOnlinePayments) {
                $onboardingProgress += 25; // Krok 3: Skonfigurowana sprzedaż/dostawa
            }
            if ($ordersTotal >= 1) {
                $onboardingProgress += 25; // Krok 4: Pierwsze zamówienie
            }

            // 2. Obliczenie Health Score (0 - 100)
            $healthScore = 20; // Baza za aktywne konto
            if ($productsCount >= 5) {
                $healthScore += 15;
            }
            if ($orders7d >= 1) {
                $healthScore += 30;
            } elseif ($orders30d >= 1) {
                $healthScore += 15;
            }
            if ($orders7d >= 20) {
                $healthScore += 20;
            }
            if ($lastOrderAt && $lastOrderAt->greaterThanOrEqualTo($now->copy()->subDays(2))) {
                $healthScore += 15;
            }
            if ($fiscalErrors24h > 0) {
                $healthScore = max(10, $healthScore - 15);
            }
            $healthScore = min(100, $healthScore);

            // 3. Inteligentna rekomendacja upsell (A la Carte)
            $upsell = null;
            if ($deliveryOrders30d >= 15 && !in_array('delivery', $enabledFeatures, true)) {
                $upsell = 'Moduł Kurier (dużo dostaw bez aplikacji kierowcy)';
            } elseif ($orders30d >= 50 && !in_array('loyalty', $enabledFeatures, true)) {
                $upsell = 'Program Lojalnościowy (wysoka baza stałych zamówień)';
            } elseif ($orders30d >= 30 && !in_array('inventory_bom', $enabledFeatures, true)) {
                $upsell = 'Magazyn Surowców & BOM (kontrola food-cost)';
            }

            return [
                'orders_total'        => $ordersTotal,
                'orders_last_7d'      => $orders7d,
                'orders_last_30d'     => $orders30d,
                'gmv_last_30d'        => $gmv30d,
                'orders_pos_30d'      => $ordersPos30d,
                'orders_shop_30d'     => $ordersShop30d,
                'orders_pyszne_30d'   => $ordersPyszne30d,
                'last_order_at'       => $lastOrderAt,
                'last_login_at'       => $lastLoginAt,
                'products_count'      => $productsCount,
                'users_count'         => $usersCount,
                'has_delivery_zones'  => $hasDeliveryZones,
                'has_online_payments' => $hasOnlinePayments,
                'onboarding_progress' => $onboardingProgress,
                'sms_sent_month'      => $smsSentMonth,
                'fiscal_errors_24h'   => $fiscalErrors24h,
                'storage_mb'          => $storageMb,
                'health_score'        => $healthScore,
                'upsell_suggestion'   => $upsell,
                'aggregated_at'       => $now,
            ];
        });
    }

    private function calculateTenantStorageMb(string $tenantId): int
    {
        $paths = [
            storage_path("tenant_{$tenantId}"),
            storage_path("tenant{$tenantId}"),
        ];

        $bytes = 0;
        foreach ($paths as $path) {
            if (File::exists($path) && File::isDirectory($path)) {
                foreach (File::allFiles($path) as $file) {
                    $bytes += $file->getSize();
                }
            }
        }

        return (int) round($bytes / 1024 / 1024);
    }
}