<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\RolePermission;
use Illuminate\Http\Request;

class RolePermissionController extends Controller
{
    /**
     * Słownik wszystkich modułów/funkcji w systemie ERP.
     */
    public static function getAvailablePermissions(): array
    {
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
     * Zapisuje zaktualizowaną macierz uprawnień ról.
     */
    public function update(Request $request)
    {
        $validated = $request->validate([
            'matrix' => 'required|array',
        ]);

        $allowedKeys = array_keys(self::getAvailablePermissions());
        $allowedRoles = ['manager', 'staff', 'chef', 'driver'];

        foreach ($allowedRoles as $role) {
            if (!array_key_exists($role, $validated['matrix'])) {
                continue;
            }

            $rawPermissions = is_array($validated['matrix'][$role]) ? $validated['matrix'][$role] : [];
            $cleanPermissions = array_values(array_unique(array_intersect($rawPermissions, $allowedKeys)));

            // Czyszczenie dotychczasowych uprawnień roli i zapis nowych
            RolePermission::where('role', $role)->delete();

            foreach ($cleanPermissions as $perm) {
                RolePermission::create([
                    'role'       => $role,
                    'permission' => $perm,
                ]);
            }

            // Synchronizacja aliasu roli 'waiter' ze 'staff'
            if ($role === 'staff') {
                RolePermission::where('role', 'waiter')->delete();

                foreach ($cleanPermissions as $perm) {
                    RolePermission::create([
                        'role'       => 'waiter',
                        'permission' => $perm,
                    ]);
                }
            }
        }

        return redirect()->back()->with('success', 'Uprawnienia ról zostały zaktualizowane.');
    }
}