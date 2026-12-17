<?php

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Models\SuperAdmin;
use App\Models\SuperAdminAuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class SuperAdminTeamController extends Controller
{
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name'     => ['required', 'string', 'max:120'],
            'email'    => ['required', 'email', 'max:190', Rule::unique('mysql.super_admins', 'email')],
            'password' => ['required', 'string', 'min:10'],
            'role'     => ['required', Rule::in(['owner', 'support'])],
        ]);

        $member = SuperAdmin::on('mysql')->create([
            'name'      => $validated['name'],
            'email'     => $validated['email'],
            'password'  => Hash::make($validated['password']),
            'role'      => $validated['role'],
            'is_active' => true,
        ]);

        SuperAdminAuditLog::record(
            'team.member_created',
            "Dodano konto zespołu HQ: {$member->email} (rola: {$member->role})",
            'super_admin',
            (string) $member->id
        );

        return redirect()->back()->with('success', "Konto {$member->email} zostało utworzone. Przy pierwszym logowaniu użytkownik skonfiguruje 2FA.");
    }

    public function update(Request $request, $id)
    {
        $member = SuperAdmin::on('mysql')->findOrFail($id);
        $currentAdmin = auth('super_admin')->user();

        $validated = $request->validate([
            'role'      => ['required', Rule::in(['owner', 'support'])],
            'is_active' => ['required', 'boolean'],
        ]);

        if ($member->id === $currentAdmin->id && (! $validated['is_active'] || $validated['role'] !== 'owner')) {
            return redirect()->back()->with('error', 'Nie możesz odebrać sobie roli Owner ani dezaktywować własnego konta.');
        }

        $member->update($validated);

        SuperAdminAuditLog::record(
            'team.member_updated',
            "Zaktualizowano konto HQ {$member->email} (rola: {$member->role}, aktywne: " . ($member->is_active ? 'tak' : 'nie') . ')',
            'super_admin',
            (string) $member->id
        );

        return redirect()->back()->with('success', "Uprawnienia konta {$member->email} zostały zaktualizowane.");
    }

    public function resetTwoFactor($id)
    {
        $member = SuperAdmin::on('mysql')->findOrFail($id);

        $member->update([
            'two_factor_secret'         => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at'   => null,
        ]);

        SuperAdminAuditLog::record(
            'team.2fa_reset',
            "Zresetowano 2FA dla konta HQ {$member->email}",
            'super_admin',
            (string) $member->id
        );

        return redirect()->back()->with('success', "2FA dla konta {$member->email} zostało zresetowane. Użytkownik skonfiguruje je ponownie przy kolejnym logowaniu.");
    }
}