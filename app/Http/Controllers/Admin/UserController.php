<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\RolePermission;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;

class UserController extends Controller
{
    /**
     * Zwraca pełny, ujednolicony słownik wszystkich modułów i uprawnień w systemie.
     */
    public static function getPermissionsDictionary(): array
    {
        if (method_exists(RolePermissionController::class, 'getAvailablePermissions')) {
            $fromRoleController = RolePermissionController::getAvailablePermissions();
            if (is_array($fromRoleController) && count($fromRoleController) >= 16) {
                return $fromRoleController;
            }
        }

        return [
            'pos.access'            => 'Kasa POS (Sala / Kelner)',
            'kds.access'            => 'Ekran Kuchenny KDS',
            'delivery.access'       => 'Panel Kuriera (Dostawy)',
            'orders.view'           => 'Lista i Obsługa Zamówień',
            'dashboard.financial'   => 'Dashboard BI / Finansowy',
            'products.manage'       => 'Karta Dań, Opcje i Receptury BOM',
            'inventory.manage'      => 'Magazyn Surowców i Magazyn Główny (MM)',
            'loyalty.manage'        => 'Program Lojalnościowy i CRM',
            'promotions.manage'     => 'Promocje i Kody Rabatowe',
            'delivery_zones.manage' => 'Strefy Dostaw',
            'reconciliation.view'   => 'Rozliczanie Gotówki Kurierów',
            'rcp.view'              => 'Ewidencja Czasu Pracy (RCP)',
            'users.manage'          => 'Zarządzanie Zespołem (Pracownicy)',
            'locations.manage'      => 'Zarządzanie Lokalami (Multi-Lokal)',
            'integrations.manage'   => 'Integracje Zewnętrzne (Pyszne.pl)',
            'settings.general'      => 'Ustawienia Globalne, Fiskalne, SMS i CMS',
        ];
    }

    /**
     * Wyświetla listę pracowników oraz aktualną macierz uprawnień ról.
     */
    public function index()
    {
        $activeLocationId = session('active_location_id');

        // Pobieramy pracowników przypisanych do wybranego lokalu lub konta ogólne (np. admini bez location_id)
        $usersQuery = User::orderBy('name', 'asc');

        if ($activeLocationId) {
            $usersQuery->where(function ($query) use ($activeLocationId) {
                $query->where('location_id', $activeLocationId)
                      ->orWhereNull('location_id');
            });
        }

        $users = $usersQuery->get();
        $availablePermissions = self::getPermissionsDictionary();

        // Pobranie obecnych uprawnień z bazy danych zmapowanych na rolę
        $allRolePermissions = RolePermission::all();
        $staffPermissions = $allRolePermissions
            ->whereIn('role', ['staff', 'waiter'])
            ->pluck('permission')
            ->unique()
            ->values()
            ->all();

        $rolePermissions = [
            'manager' => $allRolePermissions->where('role', 'manager')->pluck('permission')->unique()->values()->all(),
            'staff'   => $staffPermissions,
            'chef'    => $allRolePermissions->where('role', 'chef')->pluck('permission')->unique()->values()->all(),
            'driver'  => $allRolePermissions->where('role', 'driver')->pluck('permission')->unique()->values()->all(),
        ];

        return Inertia::render('Admin/Users', [
            'users'                => $users,
            'availablePermissions' => $availablePermissions,
            'rolePermissions'      => $rolePermissions,
        ]);
    }

    /**
     * Zapisuje zaktualizowaną macierz uprawnień dla poszczególnych ról.
     */
    public function updatePermissions(Request $request)
    {
        $validated = $request->validate([
            'matrix'         => 'required|array',
            'matrix.manager' => 'nullable|array',
            'matrix.staff'   => 'nullable|array',
            'matrix.chef'    => 'nullable|array',
            'matrix.driver'  => 'nullable|array',
        ]);

        $allowedKeys = array_keys(self::getPermissionsDictionary());
        $matrix = $validated['matrix'];

        foreach (['manager', 'staff', 'chef', 'driver'] as $role) {
            $cleanPermissions = array_values(array_unique(array_intersect(
                $matrix[$role] ?? [],
                $allowedKeys
            )));

            // 1. Czyszczenie dotychczasowych uprawnień roli
            RolePermission::where('role', $role)->delete();

            // 2. Przypisanie nowych uprawnień wybranych z macierzy
            foreach ($cleanPermissions as $permissionKey) {
                RolePermission::create([
                    'role'       => $role,
                    'permission' => $permissionKey,
                ]);
            }

            // 3. Synchronizacja aliasu roli 'waiter' ze 'staff'
            if ($role === 'staff') {
                RolePermission::where('role', 'waiter')->delete();
                foreach ($cleanPermissions as $permissionKey) {
                    RolePermission::create([
                        'role'       => 'waiter',
                        'permission' => $permissionKey,
                    ]);
                }
            }
        }

        return redirect()->back()->with('success', 'Macierz uprawnień ról została pomyślnie zaktualizowana.');
    }

    /**
     * Tworzy nowe konto pracownicze (C z cyklu CRUD).
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name'     => 'required|string|max:255',
            'email'    => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:6',
            'role'     => 'required|in:admin,manager,chef,waiter,driver,staff',
        ]);

        $user = new User();
        $user->name = $validated['name'];
        $user->email = $validated['email'];
        $user->role = $validated['role'];
        $user->password = Hash::make($validated['password']);

        // Przypisanie pracownika do aktywnego lokalu
        if (session()->has('active_location_id')) {
            $user->location_id = session('active_location_id');
        }

        $user->save();

        return redirect()->back()->with('success', "Konto pracownika {$user->name} zostało pomyślnie utworzone.");
    }

    /**
     * Aktualizuje profil pracownika (U z cyklu CRUD).
     */
    public function update(Request $request, User $user)
    {
        $validated = $request->validate([
            'name'     => 'required|string|max:255',
            'email'    => 'required|string|email|max:255|unique:users,email,' . $user->id,
            'password' => 'nullable|string|min:6',
            'role'     => 'required|in:admin,manager,chef,waiter,driver,staff',
        ]);

        $user->name = $validated['name'];
        $user->email = $validated['email'];
        $user->role = $validated['role'];

        if (!empty($validated['password'])) {
            $user->password = Hash::make($validated['password']);
        }

        $user->save();

        return redirect()->back()->with('success', "Dane pracownika {$user->name} zostały zaktualizowane.");
    }

    /**
     * Usuwa konto pracownika z systemu (D z cyklu CRUD).
     */
    public function destroy(User $user)
    {
        if (auth()->id() === $user->id) {
            return redirect()->back()->with('error', 'Błąd: Nie możesz usunąć własnego konta administratora!');
        }

        $user->delete();

        return redirect()->back()->with('success', 'Konto pracownika zostało pomyślnie usunięte z bazy danych.');
    }
}