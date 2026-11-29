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

        // 2. Pobieramy aktywne moduły przypisane do tenanta z bazy centralnej
        $rawFeatures = $tenant->getAttribute('enabled_features')
            ?? $tenant->enabled_features
            ?? $tenant->getAttribute('modules')
            ?? $tenant->getAttribute('features')
            ?? $tenant->modules
            ?? $tenant->features
            ?? null;

        // Fallback dla danych zapisanych w obiekcie/polu JSON data
        if ($rawFeatures === null) {
            $tenantData = $tenant->data ?? [];
            if (is_string($tenantData)) {
                $tenantData = json_decode($tenantData, true) ?? [];
            }
            if (is_array($tenantData)) {
                $rawFeatures = $tenantData['enabled_features'] ?? $tenantData['modules'] ?? $tenantData['features'] ?? null;
            }
        }

        if (is_string($rawFeatures)) {
            $rawFeatures = json_decode($rawFeatures, true);
        }

        // 3. Sprawdzamy dostęp na podstawie odczytanych modułów
        $hasAccess = false;

        if (is_array($rawFeatures)) {
            $hasAccess = in_array($feature, $rawFeatures, true);
        } else {
            $tenant->loadMissing('plan');
            $plan = $tenant->plan;

            if ($plan && $plan->features) {
                $features = is_array($plan->features) 
                    ? $plan->features 
                    : (json_decode($plan->features, true) ?? []);

                $hasAccess = in_array($feature, $features, true);
            }
        }

        // 4. Jeśli moduł jest nieaktywny, blokujemy dostęp
        if (!$hasAccess) {
            $readableName = $this->featureNames[$feature] ?? $feature;
            $message = "Moduł \"{$readableName}\" nie jest aktywny na Twoim koncie.";

            // Nawigacja Inertia (<Link> lub router.visit) -> poprawny redirect z danymi do popupa
            if ($request->header('X-Inertia')) {
                return redirect()
                    ->back(fallback: route('dashboard'))
                    ->with('locked_feature', [
                        'message' => $message,
                        'feature' => $feature,
                        'name'    => $readableName,
                    ]);
            }

            // Czyste zapytania API / Axios (bez Inertia)
            if ($request->wantsJson() || $request->expectsJson()) {
                return response()->json([
                    'message' => $message,
                    'feature' => $feature,
                ], 403);
            }

            // Tradycyjne wejście z paska adresu (pełne przeładowanie strony)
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