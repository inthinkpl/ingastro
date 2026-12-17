<?php

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Models\SuperAdminAuditLog;
use App\Services\TotpService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class SuperAdminTwoFactorController extends Controller
{
    public function showSetup(Request $request)
    {
        $admin = auth('super_admin')->user();

        if ($admin->hasConfirmedTwoFactor()) {
            return redirect()->route('central.admin.dashboard');
        }

        $secret = $request->session()->get('pending_2fa_secret');
        if (! $secret) {
            $secret = TotpService::generateSecret();
            $request->session()->put('pending_2fa_secret', $secret);
        }

        $otpAuthUri = TotpService::getOtpAuthUri('InGastro HQ', $admin->email, $secret);

        return Inertia::render('Central/Admin/TwoFactorSetup', [
            'secret'     => $secret,
            'otpAuthUri' => $otpAuthUri,
            'email'      => $admin->email,
        ]);
    }

    public function confirmSetup(Request $request)
    {
        $request->validate([
            'code' => ['required', 'string', 'min:6', 'max:10'],
        ]);

        $admin = auth('super_admin')->user();
        $secret = $request->session()->get('pending_2fa_secret');

        if (! $secret || ! TotpService::verifyCode($secret, $request->input('code'))) {
            return back()->withErrors(['code' => 'Nieprawidłowy kod z aplikacji uwierzytelniającej.']);
        }

        $recoveryCodes = TotpService::generateRecoveryCodes(8);

        $admin->update([
            'two_factor_secret'         => $secret,
            'two_factor_recovery_codes' => $recoveryCodes,
            'two_factor_confirmed_at'   => now(),
            'last_login_at'             => now(),
        ]);

        $request->session()->forget('pending_2fa_secret');
        $request->session()->put('super_admin_2fa_verified', true);

        SuperAdminAuditLog::record(
            'security.2fa_enabled',
            "Aktywowano uwierzytelnianie 2FA (TOTP) dla konta {$admin->email}",
            'super_admin',
            (string) $admin->id
        );

        return redirect()->route('central.admin.dashboard')
            ->with('recovery_codes', $recoveryCodes)
            ->with('success', '2FA zostało aktywowane. Zapisz swoje kody zapasowe w bezpiecznym miejscu!');
    }

    public function showChallenge()
    {
        $admin = auth('super_admin')->user();

        if (! $admin->hasConfirmedTwoFactor()) {
            return redirect()->route('central.admin.2fa.setup');
        }

        return Inertia::render('Central/Admin/TwoFactorChallenge', [
            'email' => $admin->email,
        ]);
    }

    public function verifyChallenge(Request $request)
    {
        $request->validate([
            'code' => ['required', 'string', 'max:32'],
        ]);

        $admin = auth('super_admin')->user();
        $inputCode = strtoupper(trim((string) $request->input('code')));

        // 1. Sprawdź standardowy 6-cyfrowy kod TOTP
        if (TotpService::verifyCode((string) $admin->two_factor_secret, $inputCode)) {
            $request->session()->put('super_admin_2fa_verified', true);
            $admin->update(['last_login_at' => now()]);

            return redirect()->intended(route('central.admin.dashboard'));
        }

        // 2. Sprawdź jednorazowy kod zapasowy (recovery code)
        $recoveryCodes = $admin->two_factor_recovery_codes ?? [];
        if (in_array($inputCode, $recoveryCodes, true)) {
            $remaining = array_values(array_diff($recoveryCodes, [$inputCode]));
            $admin->update([
                'two_factor_recovery_codes' => $remaining,
                'last_login_at'             => now(),
            ]);

            $request->session()->put('super_admin_2fa_verified', true);

            SuperAdminAuditLog::record(
                'security.2fa_recovery_used',
                "Zalogowano kodem zapasowym 2FA (pozostało: " . count($remaining) . ") — {$admin->email}",
                'super_admin',
                (string) $admin->id
            );

            return redirect()->intended(route('central.admin.dashboard'))
                ->with('success', 'Zalogowano kodem zapasowym. Pozostało kodów: ' . count($remaining));
        }

        return back()->withErrors(['code' => 'Nieprawidłowy kod TOTP lub kod zapasowy.']);
    }
}