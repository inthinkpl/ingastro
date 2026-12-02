<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureFeatureEnabled
{
    /**
     * Słownik czytelnych nazw modułów do komunikatów błędów dla użytkownika
     */
    protected array $featureNames = [
        'shop'           => 'Sklep E-Commerce & Zamówienia Online',
        'ecommerce'      => 'Sklep E-Commerce & Zamówienia Online',
        'online_orders'  => 'Zamówienia Online',
        'pos'            => 'System POS do przyjmowania zamówień w lokalu',
        'kds'            => 'Ekran Kuchenny (KDS)',
        'delivery'       => 'Moduł i Aplikacja dla Kurierów',
        'inventory_bom'  => 'Gospodarka Magazynowa & Receptury BOM',
        'inventory'      => 'Gospodarka Magazynowa & Receptury BOM',
        'loyalty'        => 'Program Lojalnościowy i Kody Rabatowe',
        'promotions'     => 'Promocje i Gratisy',
        'rcp'            => 'Ewidencja i Czas Pracy (RCP)',
        'multi_location' => 'Wsparcie dla wielu lokalizacji',
        'custom_domain'  => 'Własna domena',
        'qr_ordering'    => 'Zamówienia ze stolika (QR Menu)',
    ];

    /**
     * Obsługuje nadchodzące żądanie i weryfikuje dostępność funkcji dla tenanta.
     */
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        $tenant = tenant();

        // 1. Jeśli brak kontekstu tenanta (np. domeny centralne), przepuszczamy żądanie
        if (!$tenant) {
            return $next($request);
        }

        // 2. Weryfikacja dostępu (uwzględnia aktywny 14-dniowy okres próbny oraz przypisane moduły)
        $hasAccess = method_exists($tenant, 'hasFeature')
            ? $tenant->hasFeature($feature)
            : false;

        // 3. Jeśli moduł jest nieaktywny, blokujemy dostęp
        if (!$hasAccess) {
            $readableName = $this->featureNames[$feature] ?? $feature;
            $message = "Moduł \"{$readableName}\" nie jest aktywny na Twoim koncie.";

            if ($request->header('X-Inertia')) {
                return redirect()
                    ->back(fallback: route('dashboard'))
                    ->with('locked_feature', [
                        'message' => $message,
                        'feature' => $feature,
                        'name'    => $readableName,
                    ]);
            }

            if ($request->wantsJson() || $request->expectsJson()) {
                return response()->json([
                    'message' => $message,
                    'feature' => $feature,
                ], 403);
            }

            return redirect()
                ->route('dashboard')
                ->with('locked_feature', [
                    'message' => $message,
                    'feature' => $feature,
                    'name'    => $readableName,
                ]);
        }

        return $next($request);
    }
}