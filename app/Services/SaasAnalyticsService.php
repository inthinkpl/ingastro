<?php

namespace App\Services;

use App\Models\SubscriptionInvoice;
use App\Models\SystemModule;
use App\Models\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

class SaasAnalyticsService
{
    /**
     * Zwraca kompletny pakiet KPI i szeregów czasowych dla panelu HQ.
     */
    public function getMetrics(int $months = 12): array
    {
        $months = in_array($months, [6, 12], true) ? $months : 12;

        $modules = SystemModule::on('mysql')
            ->get()
            ->keyBy('key');

        $modulePrices = $modules->map(fn ($m) => (float) $m->price_monthly)->toArray();

        // Wykluczamy konto demonstracyjne ze statystyk finansowych
        $tenants = Tenant::on('mysql')
            ->where('id', '!=', 'demo')
            ->get();

        $hasInvoicesTable = Schema::connection('mysql')->hasTable('subscription_invoices');
        $invoices = $hasInvoicesTable
            ? SubscriptionInvoice::on('mysql')->where('status', 'paid')->get()
            : collect([]);

        $paidTenantIdsFromInvoices = $invoices->pluck('tenant_id')->unique()->flip();

        // Klasyfikacja bieżąca lokali
        $activePayingTenants = collect();
        $trialTenants        = collect();
        $churnedTenants      = collect();
        $everPaidTenants     = collect();

        foreach ($tenants as $tenant) {
            $status     = (string) ($tenant->subscription_status ?? 'trial');
            $isArchived = !is_null($tenant->archived_at);
            $hasInvoice = $paidTenantIdsFromInvoices->has((string) $tenant->id);

            if (!$isArchived && in_array($status, ['active', 'past_due'], true)) {
                $activePayingTenants->push($tenant);
                $everPaidTenants->push($tenant);
            } elseif (!$isArchived && in_array($status, ['trial', 'trialing'], true)) {
                $trialTenants->push($tenant);
            } else {
                $churnedTenants->push($tenant);
                if ($hasInvoice) {
                    $everPaidTenants->push($tenant);
                }
            }
        }

        // 1. Bieżące MRR, ARR oraz ARPU
        $currentMrr = 0.0;
        $moduleStats = [];

        foreach ($modules as $key => $mod) {
            $moduleStats[$key] = [
                'key'           => $key,
                'name'          => $mod->name,
                'price_monthly' => (float) $mod->price_monthly,
                'active_count'  => 0,
                'mrr_share'     => 0.0,
            ];
        }

        foreach ($activePayingTenants as $tenant) {
            $features = $this->normalizeFeatures($tenant->enabled_features);
            foreach ($features as $featureKey) {
                $price = $modulePrices[$featureKey] ?? 0.0;
                $currentMrr += $price;

                if (isset($moduleStats[$featureKey])) {
                    $moduleStats[$featureKey]['active_count']++;
                    $moduleStats[$featureKey]['mrr_share'] += $price;
                }
            }
        }

        $currentMrr  = round($currentMrr, 2);
        $currentArr  = round($currentMrr * 12, 2);
        $payingCount = $activePayingTenants->count();
        $arpu        = $payingCount > 0 ? round($currentMrr / $payingCount, 2) : 0.0;

        // 2. Współczynnik konwersji Trial -> Płatny
        $totalEligibleForConversion = $tenants->count();
        $conversionRate = $totalEligibleForConversion > 0
            ? round(($everPaidTenants->count() / $totalEligibleForConversion) * 100, 1)
            : 0.0;

        // 3. Miesięczny Churn Rate (ostatnie 30 dni)
        $thirtyDaysAgo = now()->subDays(30);
        $churnedLast30Days = $churnedTenants->filter(function ($t) use ($thirtyDaysAgo, $paidTenantIdsFromInvoices) {
            // Liczymy odejścia lokali, które były płatne lub wygasły w ostatnich 30 dniach
            $changedAt = $t->archived_at ?? $t->updated_at;
            $wasRelevant = $paidTenantIdsFromInvoices->has((string) $t->id) || !is_null($t->stripe_subscription_id);
            return $wasRelevant && $changedAt && Carbon::parse($changedAt)->gte($thirtyDaysAgo);
        })->count();

        $activeAtStartOfPeriod = $payingCount + $churnedLast30Days;
        $churnRate = $activeAtStartOfPeriod > 0
            ? round(($churnedLast30Days / $activeAtStartOfPeriod) * 100, 1)
            : 0.0;

        // 4. Historia MRR/ARR i przyrostu lokali w ujęciu miesięcznym (6 lub 12 miesięcy)
        $history = $this->buildMonthlyHistory($tenants, $invoices, $modulePrices, $months);

        // Dynamika MRR miesiąc do miesiąca (MoM)
        $prevMonthMrr = count($history) >= 2
            ? (float) $history[count($history) - 2]['mrr']
            : 0.0;

        $mrrGrowthPercent = $prevMonthMrr > 0
            ? round((($currentMrr - $prevMonthMrr) / $prevMonthMrr) * 100, 1)
            : ($currentMrr > 0 ? 100.0 : 0.0);

        // Ranking modułów wg generowanego MRR
        $moduleLeaderboard = collect($moduleStats)
            ->map(function ($item) use ($currentMrr, $payingCount) {
                $item['mrr_share']      = round($item['mrr_share'], 2);
                $item['revenue_pct']    = $currentMrr > 0 ? round(($item['mrr_share'] / $currentMrr) * 100, 1) : 0.0;
                $item['adoption_pct']   = $payingCount > 0 ? round(($item['active_count'] / $payingCount) * 100, 1) : 0.0;
                return $item;
            })
            ->sortByDesc('mrr_share')
            ->values()
            ->toArray();

        return [
            'period_months' => $months,
            'generated_at'  => now()->format('Y-m-d H:i'),
            'kpis'          => [
                'mrr'                => $currentMrr,
                'arr'                => $currentArr,
                'mrr_growth_pct'     => $mrrGrowthPercent,
                'conversion_rate'    => $conversionRate,
                'converted_count'    => $everPaidTenants->count(),
                'total_tenants'      => $totalEligibleForConversion,
                'churn_rate'         => $churnRate,
                'churned_30d_count'  => $churnedLast30Days,
                'arpu'               => $arpu,
                'paying_tenants'     => $payingCount,
                'trial_tenants'      => $trialTenants->count(),
                'churned_total'      => $churnedTenants->count(),
            ],
            'history'            => $history,
            'module_leaderboard' => $moduleLeaderboard,
        ];
    }

    /**
     * Rekonstruuje szereg czasowy MRR, ARR oraz przychodów z faktur dla ostatnich N miesięcy.
     */
    private function buildMonthlyHistory($tenants, $invoices, array $modulePrices, int $months): array
    {
        $series = [];
        $now = now()->startOfMonth();

        for ($i = $months - 1; $i >= 0; $i--) {
            $monthStart = $now->copy()->subMonths($i);
            $monthEnd   = $monthStart->copy()->endOfMonth();
            $ym         = $monthStart->format('Y-m');

            // MRR aktywnych lokali na koniec danego miesiąca
            $monthMrr = 0.0;
            $activeInMonth = 0;
            $newSignups = 0;

            foreach ($tenants as $tenant) {
                $createdAt = $tenant->created_at ? Carbon::parse($tenant->created_at) : null;
                if ($createdAt && $createdAt->between($monthStart, $monthEnd)) {
                    $newSignups++;
                }

                // Pomijamy lokale utworzone po końcu analizowanego miesiąca
                if ($createdAt && $createdAt->gt($monthEnd)) {
                    continue;
                }

                $status     = (string) ($tenant->subscription_status ?? 'trial');
                $archivedAt = $tenant->archived_at ? Carbon::parse($tenant->archived_at) : null;

                // Jeśli lokal był archiwizowany przed końcem analizowanego miesiąca, nie generował już MRR
                if ($archivedAt && $archivedAt->lte($monthEnd)) {
                    continue;
                }

                // Dla bieżącego miesiąca bierzemy aktualny stan płatny; dla przeszłych szacujemy po aktywnych/fakturach
                $isCurrentMonth = ($i === 0);
                $wasActive = $isCurrentMonth
                    ? in_array($status, ['active', 'past_due'], true)
                    : (in_array($status, ['active', 'past_due'], true) || $invoices->where('tenant_id', (string) $tenant->id)->isNotEmpty());

                if ($wasActive) {
                    $activeInMonth++;
                    foreach ($this->normalizeFeatures($tenant->enabled_features) as $key) {
                        $monthMrr += ($modulePrices[$key] ?? 0.0);
                    }
                }
            }

            // Rzeczywiste wpływy z faktur VAT w danym miesiącu
            $invoicedGross = $invoices->filter(function ($inv) use ($monthStart, $monthEnd) {
                $paidAt = $inv->paid_at ? Carbon::parse($inv->paid_at) : null;
                return $paidAt && $paidAt->between($monthStart, $monthEnd);
            })->sum(fn ($inv) => (float) ($inv->amount_gross ?? 0));

            $series[] = [
                'ym'             => $ym,
                'label'          => $monthStart->translatedFormat('M Y'),
                'short_label'    => $monthStart->format('m/y'),
                'mrr'            => round($monthMrr, 2),
                'arr'            => round($monthMrr * 12, 2),
                'invoiced_gross' => round($invoicedGross, 2),
                'active_tenants' => $activeInMonth,
                'new_signups'    => $newSignups,
            ];
        }

        return $series;
    }

    private function normalizeFeatures($features): array
    {
        if (is_string($features)) {
            $features = json_decode($features, true) ?? [];
        }
        return is_array($features) ? array_values(array_unique($features)) : [];
    }
}