<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSuperAdminTwoFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        $admin = auth('super_admin')->user();

        if (! $admin) {
            return redirect()->route('central.admin.login');
        }

        // Wymuszenie konfiguracji 2FA przy pierwszym logowaniu
        if (! $admin->hasConfirmedTwoFactor()) {
            return redirect()->route('central.admin.2fa.setup');
        }

        // Wymuszenie weryfikacji 2FA w bieżącej sesji
        if (! $request->session()->get('super_admin_2fa_verified', false)) {
            return redirect()->route('central.admin.2fa.challenge');
        }

        return $next($request);
    }
}