<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;
use App\Models\SystemSetting; 
use App\Models\RolePermission;
use App\Models\WorkShift;
use App\Models\Plan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    public function share(Request $request): array
    {
        $restaurantName       = 'Ingastro';
        $restaurantPhone      = '';
        $restaurantAddress    = '';
        $themeMode            = 'dark'; // Domyślny motyw e-commerce tenanta
        $ecommercePausedUntil = null;   // Godzina końca pauzy ("Tabaka" w POS/KDS)
        
        $tenantFeatures = [];
        $subscriptionInfo = [
            'plan_id'   => null,
            'plan_name' => 'Brak Planu',
            'ends_at'   => 'Bezterminowo',
            'status'    => 'expired',
        ];

        $archiveInfo = null;
        $permissions = [];
        $activeShift = null;
        $user = $request->user();

        // 🛡️ WYKONUJEMY TYLKO W KONTEKŚCIE TENANTA (SUBDOMENA)
        if (tenant()) {
            
            // Pobieranie ustawień lokalu, motywu e-commerce i stanu pauzy sklepu
            try {
                $restaurantName    = SystemSetting::get('restaurant_name', 'ingastro');
                $restaurantPhone   = SystemSetting::get('restaurant_phone', '');
                $restaurantAddress = SystemSetting::get('restaurant_address', '');
                $themeMode         = SystemSetting::get('theme_mode', 'dark');

                $pausedUntilRaw = SystemSetting::get('ecommerce_paused_until');
                if ($pausedUntilRaw) {
                    $pausedUntil = Carbon::parse($pausedUntilRaw);
                    if ($pausedUntil->isFuture()) {
                        $ecommercePausedUntil = $pausedUntil->format('H:i');
                    } else {
                        SystemSetting::updateOrCreate(
                            ['key' => 'ecommerce_paused_until'],
                            ['value' => '']
                        );
                    }
                }
            } catch (\Throwable $e) {}

            // Pobieranie danych subskrypcji i modułów z bazy centralnej
            try {
                $tenant = tenant();
                if ($tenant) {
                    $status = $tenant->subscription_status ?? 'expired';
                    
                    // ⏳ WYLICZANIE CZASU ARCHIWIZACJI DLA TENANTA
                    if ($tenant->archived_at) {
                        $archivedAt = $tenant->archived_at instanceof \DateTimeInterface 
                            ? Carbon::instance($tenant->archived_at) 
                            : Carbon::parse($tenant->archived_at);

                        $purgeDate = $archivedAt->copy()->addDays(60);
                        $now = Carbon::now();

                        $daysLeft = max(0, (int) $now->diffInDays($purgeDate, false));
                        $hoursLeft = max(0, (int) $now->diffInHours($purgeDate, false) % 24);

                        $archiveInfo = [
                            'is_archived' => true,
                            'archived_at' => $archivedAt->format('Y-m-d H:i'),
                            'purge_date'  => $purgeDate->format('Y-m-d H:i'),
                            'days_left'   => $daysLeft,
                            'hours_left'  => $hoursLeft,
                        ];
                    }

                    // Weryfikacja daty wygaśnięcia
                    $endsAtRaw = $tenant->subscription_ends_at ?? $tenant->trial_ends_at ?? null;
                    $endsAt = 'Bezterminowo';

                    if ($endsAtRaw) {
                        $endsAtCarbon = $endsAtRaw instanceof \DateTimeInterface 
                            ? Carbon::instance($endsAtRaw) 
                            : Carbon::parse($endsAtRaw);

                        $endsAt = $endsAtCarbon->format('Y-m-d');

                        if ($endsAtCarbon->isPast() && $status !== 'active') {
                            $status = 'expired';
                        }
                    }

                    $isOnTrial = in_array($status, ['on_trial', 'trialing'], true);
                    $isActive  = $status === 'active' || $isOnTrial;

                    if ($isActive) {
                        // 1. ODBIÓR Z DEDYKOWANEJ KOLUMNY 'enabled_features'
                        $rawFeatures = $tenant->getAttribute('enabled_features')
                            ?? $tenant->enabled_features
                            ?? $tenant->getAttribute('modules') 
                            ?? $tenant->getAttribute('features')
                            ?? $tenant->modules 
                            ?? $tenant->features 
                            ?? null;

                        // 2. ODBIÓR Z POLA JSON DATA (FALLBACK)
                        if ($rawFeatures === null) {
                            $tenantData = $tenant->data ?? [];
                            if (is_string($tenantData)) {
                                $tenantData = json_decode($tenantData, true) ?? [];
                            }
                            if (is_array($tenantData)) {
                                $rawFeatures = $tenantData['enabled_features'] ?? $tenantData['modules'] ?? $tenantData['features'] ?? null;
                            }
                        }

                        if (is_string($rawFeatures)) {
                            $rawFeatures = json_decode($rawFeatures, true);
                        }

                        // 3. AKCEPTACJA ZAPISANEJ LISTY (W TYM PUSTEJ TABLICY [])
                        if (is_array($rawFeatures)) {
                            $tenantFeatures = array_values($rawFeatures);
                        } else {
                            // 4. FALLBACK DO PLANU SUBSKRYPCJI
                            $plan = $tenant->plan_id ? Plan::on('mysql')->find($tenant->plan_id) : null;
                            $planFeatures = $plan?->features ?? [];

                            if (is_string($planFeatures)) {
                                $planFeatures = json_decode($planFeatures, true) ?? [];
                            }

                            if ($isOnTrial && empty($planFeatures)) {
                                $planFeatures = [
                                    'shop', 'ecommerce', 'online_orders', 'pos', 'kds', 
                                    'delivery', 'inventory_bom', 'inventory', 'loyalty', 
                                    'rcp', 'multi_location', 'custom_domain'
                                ];
                            }

                            $tenantFeatures = is_array($planFeatures) ? array_values($planFeatures) : [];
                        }
                    }

                    $subscriptionInfo = [
                        'plan_id'   => $tenant->plan_id ?? 1,
                        'plan_name' => $plan?->name ?? ($isOnTrial ? 'Pakiet Próbny (14 Dni)' : 'Starter'),
                        'ends_at'   => $endsAt,
                        'status'    => $isOnTrial ? 'trialing' : $status,
                    ];
                }
            } catch (\Throwable $e) {
                Log::error('Błąd w middleware HandleInertiaRequests: ' . $e->getMessage());
            }

            // Pobieranie uprawnień użytkownika i aktywnej zmiany (RCP)
            if ($user) {
                try {
                    $activeShift = WorkShift::where('user_id', $user->id)
                        ->whereIn('status', ['working', 'on_break'])
                        ->latest('clock_in')
                        ->first();

                    if (isset($user->role) && $user->role === 'admin') {
                        $permissions = ['*'];
                    } else {
                        $permissions = RolePermission::where('role', $user->role ?? '')
                            ->pluck('permission')
                            ->toArray();
                    }
                } catch (\Throwable $e) {
                    $permissions = [];
                }
            }
        }
        
        config(['app.name' => $restaurantName]);

        return array_merge(parent::share($request), [
            'auth' => [
                'user'            => $user,
                'role'            => $user?->role,
                'permissions'     => $permissions,
                'active_shift'    => $activeShift,
                'tenant_features' => $tenantFeatures,
            ],
            'tenant_modules'       => $tenantFeatures,
            'archive_info'         => $archiveInfo,
            'ecommercePausedUntil' => $ecommercePausedUntil, // 👈 Stan pauzy ("Tabaka") dla POS/KDS
            'storeSettings'        => [
                'theme_mode' => $themeMode,
            ],
            'restaurant' => [
                'name'         => $restaurantName,
                'address'      => $restaurantAddress,
                'phone'        => $restaurantPhone,
                'subscription' => $subscriptionInfo,
            ],
            'flash' => [
                'success'        => fn () => $request->session()->get('success'),
                'error'          => fn () => $request->session()->get('error'),
                'warning'        => fn () => $request->session()->get('warning'),
                'locked_feature' => fn () => $request->session()->get('locked_feature'),
            ],
        ]);
    }
}