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

        if ($tenant && ($tenant->archived_at || $tenant->subscription_status === 'suspended')) {
            $allowedRoutes = [
                'admin.settings.edit',
                'subscription.checkout',
                'subscription.portal',
                'logout',
            ];

            $currentRoute = $request->route()?->getName();

            if (! in_array($currentRoute, $allowedRoutes, true) && ! $request->is('subscription/*')) {
                $message = $tenant->archived_at
                    ? 'Twoje konto jest w stanie archiwizacji. Opłać wybrane moduły, aby odblokować pełen dostęp.'
                    : 'Dostęp do lokalu został tymczasowo zawieszony z powodu nieudanej płatności. Zaktualizuj kartę lub opłać subskrypcję, aby odblokować system.';

                return redirect()->route('admin.settings.edit', ['tab' => 'subscription'])
                    ->with('warning', $message);
            }
        }

        return $next($request);
    }
}