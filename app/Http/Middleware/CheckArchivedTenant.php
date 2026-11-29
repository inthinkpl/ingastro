<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckArchivedTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = tenant();

        // Jeśli tenant jest zarchiwizowane
        if ($tenant && $tenant->archived_at) {
            $allowedRoutes = [
                'admin.settings.edit',
                'subscription.checkout',
                'logout',
            ];

            $currentRoute = $request->route()?->getName();

            // Przepuszczamy wyłącznie żądania do zakładek płatności i wylogowania
            if (!in_array($currentRoute, $allowedRoutes) && !$request->is('subscription/*')) {
                return redirect()->route('admin.settings.edit', ['tab' => 'subscription'])
                    ->with('warning', 'Twoje konto jest w stanie archiwizacji. Opłać wybrane moduły, aby odblokować pełen dostęp.');
            }
        }

        return $next($request);
    }
}