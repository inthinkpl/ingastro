<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSuperAdminRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $admin = auth('super_admin')->user();

        if (! $admin || ! $admin->is_active) {
            auth('super_admin')->logout();
            return redirect()->route('central.admin.login')
                ->withErrors(['email' => 'Konto administratora jest nieaktywne.']);
        }

        if (! empty($roles) && ! in_array($admin->role, $roles, true)) {
            if ($request->expectsJson() || $request->header('X-Inertia')) {
                return redirect()->back()->with(
                    'error',
                    'Brak uprawnień. Ta operacja wymaga roli właściciela platformy (Owner).'
                );
            }

            abort(403, 'Brak uprawnień do wykonania tej operacji.');
        }

        return $next($request);
    }
}