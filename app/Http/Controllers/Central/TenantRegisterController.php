<?php

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\Tenant;
use App\Services\SaaSMailer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Inertia\Inertia;

class TenantRegisterController extends Controller
{
    private function getCentralHost(): string
    {
        return config('tenancy.central_domains')[0]
            ?? parse_url(config('app.url'), PHP_URL_HOST)
            ?? 'ingastro.pl';
    }

    public function create()
    {
        return Inertia::render('Central/Register', [
            'centralDomain' => $this->getCentralHost(),
        ]);
    }

    public function store(Request $request)
    {
        $centralHost = $this->getCentralHost();

        $validated = $request->validate([
            'restaurant_name' => ['required', 'string', 'max:255'],
            'subdomain' => [
                'required',
                'string',
                'alpha_dash',
                'max:50',
                function ($attribute, $value, $fail) use ($centralHost) {
                    $candidateDomain = Str::slug($value) . '.' . $centralHost;
                    if (DB::table('domains')->where('domain', $candidateDomain)->exists()) {
                        $fail('Ten adres subdomeny jest już zajęty.');
                    }
                },
            ],
            'admin_name' => ['required', 'string', 'max:255'],
            'email'      => ['required', 'string', 'email', 'max:255'],
            'password'   => ['required', 'string', 'min:8', 'confirmed'],
            'plan_id'    => ['nullable', 'exists:plans,id'],
        ]);

        $subdomain  = Str::slug($validated['subdomain']);
        $fullDomain = "{$subdomain}.{$centralHost}";

        // Pobieramy wybrany plan lub pierwszy dostępny z bazy centralnej jako domyślny
        $defaultPlanId = $validated['plan_id'] ?? Plan::first()?->id;

        // Pobieramy wszystkie aktywne moduły platformy na start 14-dniowego okresu próbnego
        $trialFeatures = Tenant::getAllAvailableFeatureKeys();

        // 1. Tworzenie Tenanta z 14-dniowym okresem próbnym (Trialing) i pełnym dostępem do modułów
        $tenant = Tenant::create([
            'id'                   => $subdomain,
            'tenancy_db_name'      => 'tenant_' . $subdomain,
            'plan_id'              => $defaultPlanId,
            'subscription_status'  => 'trialing',
            'subscription_ends_at' => now()->addDays(14),
            'enabled_features'     => $trialFeatures,
        ]);

        $tenant->createDomain([
            'domain'     => $fullDomain,
            'type'       => \App\Models\TenantDomain::TYPE_SUBDOMAIN,
            'is_primary' => true,
            'dns_status' => \App\Models\TenantDomain::DNS_VERIFIED,
            'ssl_status' => \App\Models\TenantDomain::SSL_ACTIVE,
        ]);

        // 2. Kopiowanie plików z wykorzystaniem kontekstu tenanta
        $sourcePath = storage_path('app/public/products');

        $tenantStorageDir = storage_path("tenant_{$subdomain}/app/public/products");
        if (!File::exists(storage_path("tenant_{$subdomain}"))) {
            $tenantStorageDir = storage_path("tenant{$subdomain}/app/public/products");
        }

        if (File::exists($sourcePath)) {
            File::makeDirectory($tenantStorageDir, 0755, true, true);
            File::copyDirectory($sourcePath, $tenantStorageDir);
        }

        // 3. Inicjalizacja danych w bazie tenanta
        $tenant->run(function () use ($validated) {
            \App\Models\User::create([
                'name'     => $validated['admin_name'],
                'email'    => $validated['email'],
                'password' => bcrypt($validated['password']),
                'role'     => 'admin',
            ]);

            DB::table('system_settings')->updateOrInsert(
                ['key' => 'restaurant_name'],
                ['value' => $validated['restaurant_name'], 'created_at' => now(), 'updated_at' => now()]
            );

            UserController::seedDefaultPermissionsIfNeeded();
        });

        // 4. Wysyłka powiadomienia powitalnego po samodzielnej rejestracji
        $protocol = request()->secure() ? 'https://' : 'http://';
        SaaSMailer::send('welcome_tenant', $validated['email'], [
            'admin_name'      => $validated['admin_name'],
            'restaurant_name' => $validated['restaurant_name'],
            'login_url'       => $protocol . $fullDomain . '/login',
        ]);

        return Inertia::location($protocol . $fullDomain . '/login');
    }
}