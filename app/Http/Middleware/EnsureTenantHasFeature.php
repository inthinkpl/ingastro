<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantHasFeature
{
    /**
     * Obsługa weryfikacji aktywnego modułu tenanta.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     * @param  string  $feature Klucz modułu przekazany w rutingu (np. 'inventory_bom', 'kds')
     */
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        $tenant = tenant();

        // Jeśli nie jesteśmy w kontekście tenanta, przepuszczamy zapytanie
        if (!$tenant) {
            return $next($request);
        }

        // Pobieramy aktywne funkcje tenanta
        $enabledFeatures = $tenant->getAttribute('enabled_features') 
            ?? $tenant->enabled_features 
            ?? $tenant->modules 
            ?? $tenant->features 
            ?? [];

        if (is_string($enabledFeatures)) {
            $enabledFeatures = json_decode($enabledFeatures, true) ?? [];
        }

        // Sprawdzamy czy wymagany moduł znajduje się na liście
        if (!is_array($enabledFeatures) || !in_array($feature, $enabledFeatures, true)) {
            // Opcja A: Przerwanie zapytania z kodem 403 Forbidden
            abort(403, 'Twój lokal nie posiada aktywnego modułu: ' . $feature);

            // Opcja B (alternatywna): Przekierowanie na Dashboard z komunikatem flash
            // return redirect()->route('admin.dashboard')->with('error', 'Brak dostępu do modułu w Twoim pakiecie.');
        }

        return $next($request);
    }
}