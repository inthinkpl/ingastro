<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class EnsureSuperAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        // 1. Blokada dostępu z subdomeny tenanta
        if (function_exists('tenant') && tenant()) {
            abort(404);
        }

        // 2. Opcjonalna biała lista IP z config/app.php
        $allowedIpsRaw = (string) config('app.super_admin_allowed_ips', '');
        if (trim($allowedIpsRaw) !== '') {
            $allowedIps = array_map('trim', explode(',', $allowedIpsRaw));
            if (!in_array($request->ip(), $allowedIps, true)) {
                Log::alert('Zablokowane IP przy próbie dostępu do Central HQ', [
                    'ip'  => $request->ip(),
                    'url' => $request->fullUrl(),
                ]);
                abort(404);
            }
        }

        // 3. Weryfikacja osobnego guarda super_admin
        $admin = Auth::guard('super_admin')->user();

        if (!$admin || !$admin->is_active) {
            if ($admin && !$admin->is_active) {
                Auth::guard('super_admin')->logout();
            }

            return redirect()->route('central.admin.login');
        }

        return $next($request);
    }
}