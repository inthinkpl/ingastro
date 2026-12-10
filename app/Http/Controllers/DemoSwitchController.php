<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class DemoSwitchController extends Controller
{
    public function switchRole(Request $request, string $role)
    {
        $host = $request->getHost();
        $isDemoEnvironment = app()->environment('local')
            || str_starts_with($host, 'demo.')
            || (function_exists('tenancy') && tenancy()->initialized && tenant('id') === 'demo');

        abort_unless($isDemoEnvironment, 403);

        $roleMap = [
            'shop'    => ['email' => null,                  'db_role' => null,      'redirect' => '/'],
            'admin'   => ['email' => 'demo@ingastro.pl',    'db_role' => 'admin',   'redirect' => '/dashboard'],
            'manager' => ['email' => 'manager@ingastro.pl', 'db_role' => 'manager', 'redirect' => '/manager/dashboard'],
            'waiter'  => ['email' => 'kelner@ingastro.pl',  'db_role' => 'waiter',  'redirect' => '/pos'],
            'staff'   => ['email' => 'kelner@ingastro.pl',  'db_role' => 'waiter',  'redirect' => '/pos'],
            'chef'    => ['email' => 'kucharz@ingastro.pl', 'db_role' => 'chef',    'redirect' => '/kds'],
            'driver'  => ['email' => 'kierowca@ingastro.pl','db_role' => 'driver',  'redirect' => '/driver'],
        ];

        abort_unless(isset($roleMap[$role]), 404);

        if ($role === 'shop') {
            return redirect($roleMap['shop']['redirect']);
        }

        $targetConfig = $roleMap[$role];

        $user = User::where('email', $targetConfig['email'])->first()
            ?? User::where('role', $targetConfig['db_role'])->first();

        if ($user) {
            Auth::login($user);
            $request->session()->regenerate();
        }

        return redirect($targetConfig['redirect']);
    }
}