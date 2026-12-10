<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;
use App\Models\SystemSetting; 
use App\Models\RolePermission;
use App\Models\WorkShift;
use App\Models\Plan;
use App\Models\GlobalAnnouncement;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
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
        $themeMode            = 'dark';
        $ecommercePausedUntil = null;
        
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
        $user = null;

        if (tenant()) {
            try {
                $user = $request->user();
            } catch (\Throwable $e) {
                $user = null;
            }
            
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
                        SystemSetting::where('key', 'ecommerce_paused_until')->delete();
                        Cache::flush();
                    }
                }
            } catch (\Throwable $e) {}

            // Pobieranie danych subskrypcji i modułów z bazy centralnej
            try {
                $tenant = tenant();
                if ($tenant) {
                    $status = $tenant->subscription_status ?? 'expired';
                    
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

                    $isOnTrial = method_exists($tenant, 'isOnActiveTrial')
                        ? $tenant->isOnActiveTrial()
                        : in_array($status, ['on_trial', 'trialing'], true);

                    $plan = $tenant->plan_id ? Plan::on('mysql')->find($tenant->plan_id) : null;

                    $tenantFeatures = method_exists($tenant, 'getEffectiveFeatures')
                        ? $tenant->getEffectiveFeatures()
                        : [];

                    $subscriptionInfo = [
                        'plan_id'   => $tenant->plan_id ?? 1,
                        'plan_name' => $isOnTrial ? 'Pakiet Próbny (14 Dni - Pełny Dostęp)' : ($plan?->name ?? 'Starter'),
                        'ends_at'   => $endsAt,
                        'status'    => $isOnTrial ? 'trialing' : $status,
                    ];
                }
            } catch (\Throwable $e) {
                Log::error('Błąd w middleware HandleInertiaRequests: ' . $e->getMessage());
            }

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

        $isDemo = str_starts_with($request->getHost(), 'demo.')
            || (function_exists('tenancy') && tenancy()->initialized && tenant('id') === 'demo');

        return array_merge(parent::share($request), [
            'is_demo' => $isDemo,
            'global_announcement' => function () {
                try {
                    $ann = GlobalAnnouncement::on('mysql')
                        ->currentlyVisible()
                        ->latest('id')
                        ->first();

                    if (!$ann) {
                        return null;
                    }

                    return [
                        'id'             => $ann->id,
                        'title'          => $ann->title,
                        'message'        => $ann->message,
                        'type'           => $ann->type,
                        'link_text'      => $ann->link_text,
                        'link_url'       => $ann->link_url,
                        'is_dismissible' => (bool) $ann->is_dismissible,
                        'version_key'    => $ann->id . '_' . $ann->updated_at?->timestamp,
                    ];
                } catch (\Throwable $e) {
                    return null;
                }
            },
            'auth' => [
                'user'            => $user,
                'role'            => $user?->role,
                'permissions'     => $permissions,
                'active_shift'    => $activeShift,
                'tenant_features' => $tenantFeatures,
            ],
            'tenant_modules'       => $tenantFeatures,
            'archive_info'         => $archiveInfo,
            'ecommercePausedUntil' => $ecommercePausedUntil,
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