<?php

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Services\SaasAnalyticsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SaasAnalyticsController extends Controller
{
    public function __construct(
        private readonly SaasAnalyticsService $analyticsService
    ) {}

    /**
     * Zwraca przeliczone metryki SaaS dla wybranego horyzontu (6 lub 12 miesięcy).
     */
    public function index(Request $request)
    {
        $months = (int) $request->query('months', 12);

        return response()->json(
            $this->analyticsService->getMetrics($months)
        );
    }

    /**
     * Eksportuje raport zarządczy MRR/ARR i KPI do pliku CSV (tylko rola owner).
     */
    public function exportCsv(Request $request)
    {
        $admin = Auth::guard('super_admin')->user();
        if (!$admin || ($admin->role ?? 'support') !== 'owner') {
            abort(403, 'Eksport raportów finansowych wymaga uprawnień Owner.');
        }

        $months = (int) $request->query('months', 12);
        $data   = $this->analyticsService->getMetrics($months);
        $kpis   = $data['kpis'];

        $filename = 'ingastro-saas-analytics-' . now()->format('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($data, $kpis) {
            $handle = fopen('php://output', 'w');
            // BOM UTF-8 dla poprawnego otwierania polskich znaków w Excelu
            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, ['PODSUMOWANIE KPI SAAS INGASTRO', $data['generated_at']], ';');
            fputcsv($handle, ['MRR (PLN netto)', number_format($kpis['mrr'], 2, ',', '')], ';');
            fputcsv($handle, ['ARR (PLN netto)', number_format($kpis['arr'], 2, ',', '')], ';');
            fputcsv($handle, ['ARPU (PLN netto)', number_format($kpis['arpu'], 2, ',', '')], ';');
            fputcsv($handle, ['Konwersja Trial -> Platny (%)', number_format($kpis['conversion_rate'], 1, ',', '')], ';');
            fputcsv($handle, ['Churn Rate 30d (%)', number_format($kpis['churn_rate'], 1, ',', '')], ';');
            fputcsv($handle, ['Placace lokale', $kpis['paying_tenants']], ';');
            fputcsv($handle, ['Lokale w okresie probnym (Trial)', $kpis['trial_tenants']], ';');
            fputcsv($handle, [], ';');

            fputcsv($handle, ['HISTORIA MIESIECZNA', 'MRR (PLN)', 'ARR (PLN)', 'Faktury Brutto (PLN)', 'Aktywne Lokale', 'Nowe Rejestracje'], ';');
            foreach ($data['history'] as $row) {
                fputcsv($handle, [
                    $row['ym'],
                    number_format($row['mrr'], 2, ',', ''),
                    number_format($row['arr'], 2, ',', ''),
                    number_format($row['invoiced_gross'], 2, ',', ''),
                    $row['active_tenants'],
                    $row['new_signups'],
                ], ';');
            }

            fputcsv($handle, [], ';');
            fputcsv($handle, ['PRZYCHOD WG MODULOW (A LA CARTE)', 'Cena mies. (PLN)', 'Aktywne lokale', 'Udzial MRR (PLN)', 'Udzial w MRR (%)'], ';');
            foreach ($data['module_leaderboard'] as $mod) {
                fputcsv($handle, [
                    $mod['name'],
                    number_format($mod['price_monthly'], 2, ',', ''),
                    $mod['active_count'],
                    number_format($mod['mrr_share'], 2, ',', ''),
                    number_format($mod['revenue_pct'], 1, ',', ''),
                ], ';');
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}