<?php

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Models\SystemModule;
use App\Models\EmailTemplate;
use App\Services\SaaSMailer;
use App\Services\InvoiceService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class CentralAdminController extends Controller
{
    private function getCentralHost(): string
    {
        return config('tenancy.central_domains')[0]
            ?? parse_url(config('app.url'), PHP_URL_HOST)
            ?? 'ingastro.pl';
    }

    /**
     * Główny dashboard Super Admina z podglądem lokali, modułów i szablonów e-mail
     */
    public function index(Request $request)
    {
        $status = $request->get('status', 'active'); // 'active' lub 'archived'

        $modules = SystemModule::on('mysql')->orderBy('sort_order', 'asc')->get();
        $emailTemplates = EmailTemplate::on('mysql')->get();
        $allActiveModuleKeys = $modules->where('is_active', true)->pluck('key')->values()->toArray();

        $query = Tenant::on('mysql')->with(['domains']);

        if ($status === 'archived') {
            $query->archived();
        } else {
            $query->active();
        }

        $tenants = $query->get()->map(function ($tenant) use ($allActiveModuleKeys) {
            $subStatus = $tenant->subscription_status ?? 'active';
            $isTrial = in_array($subStatus, ['trialing', 'on_trial'], true);

            if ($isTrial && $tenant->isOnActiveTrial()) {
                $enabledFeatures = $allActiveModuleKeys;
            } else {
                $enabledFeatures = $tenant->enabled_features ?? ['pos', 'shop', 'kds'];
                if (is_string($enabledFeatures)) {
                    $enabledFeatures = json_decode($enabledFeatures, true) ?? ['pos', 'shop', 'kds'];
                }
            }

            $daysInArchive = $tenant->archived_at ? (int) $tenant->archived_at->diffInDays(now()) : 0;
            $daysLeft = max(0, 60 - $daysInArchive);

            // Dociągnięcie dodatkowych danych kontaktowych z bazy lokalu
            $restaurantDetails = [
                'restaurant_name' => $tenant->id,
                'admin_name'      => '',
                'email'           => '',
                'phone'           => '',
            ];

            try {
                $tenant->run(function () use (&$restaurantDetails) {
                    $admin = \App\Models\User::where('role', 'admin')->first();
                    $name  = DB::table('system_settings')->where('key', 'restaurant_name')->value('value');
                    $phone = DB::table('system_settings')->where('key', 'phone')->value('value');

                    if ($admin) {
                        $restaurantDetails['admin_name'] = $admin->name;
                        $restaurantDetails['email']      = $admin->email;
                    }
                    if ($name) {
                        $restaurantDetails['restaurant_name'] = $name;
                    }
                    if ($phone) {
                        $restaurantDetails['phone'] = $phone;
                    }
                });
            } catch (\Throwable $e) {
                // Obsługa ew. braku bazy danych lokalu
            }

            return [
                'id'                   => $tenant->id,
                'domain'               => $tenant->domains->first()?->domain,
                'subscription_status'  => $subStatus,
                'subscription_ends_at' => $tenant->subscription_ends_at 
                    ? (is_string($tenant->subscription_ends_at) 
                        ? $tenant->subscription_ends_at 
                        : $tenant->subscription_ends_at->format('Y-m-d')) 
                    : '',
                'enabled_features'     => array_values((array) $enabledFeatures),
                'company_name'         => $tenant->company_name ?? '',
                'nip'                  => $tenant->nip ?? '',
                'address'              => $tenant->address ?? '',
                'postal_code'          => $tenant->postal_code ?? '',
                'city'                 => $tenant->city ?? '',
                'restaurant_name'      => $restaurantDetails['restaurant_name'],
                'admin_name'           => $restaurantDetails['admin_name'],
                'email'                => $restaurantDetails['email'],
                'phone'                => $restaurantDetails['phone'],
                'created_at'           => $tenant->created_at ? $tenant->created_at->format('Y-m-d') : null,
                'archived_at'          => $tenant->archived_at ? $tenant->archived_at->format('Y-m-d H:i') : null,
                'days_left_to_purge'   => $daysLeft,
            ];
        });

        // MRR liczymy wyłącznie z aktywnych płatnych subskrypcji (bez darmowego 14-dniowego triala)
        $totalMrr = $tenants->where('subscription_status', 'active')->sum(function ($t) use ($modules) {
            $features = $t['enabled_features'];
            return $modules->whereIn('key', $features)->sum('price_monthly');
        });

        return Inertia::render('Central/Admin/Dashboard', [
            'tenants'        => $tenants,
            'modules'        => $modules,
            'emailTemplates' => $emailTemplates,
            'currentTab'     => $status,
            'stats'          => [
                'total_tenants'        => Tenant::on('mysql')->count(),
                'active_subscriptions' => Tenant::on('mysql')->active()->where('subscription_status', 'active')->count(),
                'trial_tenants'        => Tenant::on('mysql')->active()->whereIn('subscription_status', ['trialing', 'on_trial'])->count(),
                'archived_tenants'     => Tenant::on('mysql')->archived()->count(),
                'monthly_mrr'          => (float) $totalMrr,
            ]
        ]);
    }

    /**
     * Przeniesienie tenanta do archiwum na 60 dni
     */
    public function archiveTenant($tenant)
    {
        $tenantModel = $tenant instanceof Tenant ? $tenant : Tenant::on('mysql')->findOrFail($tenant);

        $tenantModel->update([
            'archived_at'         => now(),
            'subscription_status' => 'expired'
        ]);

        return redirect()->back()->with('success', "Tenant {$tenantModel->id} został przeniesiony do archiwum na 60 dni.");
    }

    /**
     * Przywrócenie tenanta z archiwum
     */
    public function restoreTenant($id)
    {
        $tenant = Tenant::on('mysql')->findOrFail($id);

        $tenant->update([
            'archived_at'         => null,
            'subscription_status' => 'active'
        ]);

        return redirect()->back()->with('success', "Tenant {$tenant->id} został pomyślnie przywrócony z archiwum.");
    }

    /**
     * Trwałe usunięcie tenanta wraz z bazą danych i plikami
     */
    public function forceDeleteTenant($id)
    {
        $tenant = Tenant::on('mysql')->findOrFail($id);
        $tenantId = $tenant->id;

        $tenant->purgeCompletely();

        return redirect()->back()->with('success', "Tenant {$tenantId} oraz jego baza danych i pliki zostały bezpowrotnie usunięte.");
    }

    /**
     * Rejestracja nowego lokalu gastronomicznego z poziomu Super Admina
     */
    public function storeTenant(Request $request)
    {
        $centralHost = $this->getCentralHost();

        $validated = $request->validate([
            'restaurant_name'      => ['required', 'string', 'max:255'],
            'subdomain'            => [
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
            'admin_name'           => ['required', 'string', 'max:255'],
            'email'                => ['required', 'string', 'email', 'max:255'],
            'phone'                => ['nullable', 'string', 'max:50'],
            'password'             => ['required', 'string', 'min:8'],
            'enabled_features'     => ['required', 'array', 'min:1'],
            'subscription_ends_at' => ['nullable', 'date'],

            // Dane do faktury VAT PL
            'company_name'         => ['required', 'string', 'max:255'],
            'nip'                  => ['required', 'string', 'regex:/^[0-9]{10}$/'],
            'address'              => ['required', 'string', 'max:255'],
            'postal_code'          => ['required', 'string', 'max:10'],
            'city'                 => ['required', 'string', 'max:255'],

            // Opcje powiadomień
            'send_welcome_email'   => ['boolean'],
            'send_invoice_email'   => ['boolean'],
        ]);

        // Wymuszenie obecności modułu podstawowego POS
        $features = $validated['enabled_features'];
        if (!in_array('pos', $features)) {
            $features[] = 'pos';
        }

        $subdomain  = Str::slug($validated['subdomain']);
        $fullDomain = "{$subdomain}.{$centralHost}";

        // 1. Kopiowanie domyślnych zasobów/zdjęć ze wzorca
        $sourcePath = storage_path('app/public/products');
        $tenantStorageDir = storage_path("tenant_{$subdomain}/app/public/products");

        if (File::exists($sourcePath)) {
            File::makeDirectory($tenantStorageDir, 0755, true, true);
            File::copyDirectory($sourcePath, $tenantStorageDir);
        }

        // 2. Utworzenie rekordu Tenanta w bazie centralnej
        $tenant = Tenant::on('mysql')->create([
            'id'                   => $subdomain,
            'tenancy_db_name'      => 'tenant_' . $subdomain,
            'enabled_features'     => $features,
            'subscription_status'  => 'active',
            'subscription_ends_at' => $validated['subscription_ends_at'] ?: null,
            'company_name'         => $validated['company_name'],
            'nip'                  => $validated['nip'],
            'address'              => $validated['address'],
            'postal_code'          => $validated['postal_code'],
            'city'                 => $validated['city'],
        ]);

        $tenant->createDomain(['domain' => $fullDomain]);

        // 3. Utworzenie konta administratora i wpisanie ustawień lokalu
        $tenant->run(function () use ($validated) {
            \App\Models\User::create([
                'name'     => $validated['admin_name'],
                'email'    => $validated['email'],
                'password' => bcrypt($validated['password']),
                'role'     => 'admin',
            ]);

            $settings = [
                'restaurant_name'     => $validated['restaurant_name'],
                'company_name'        => $validated['company_name'],
                'company_nip'         => $validated['nip'],
                'company_address'     => $validated['address'],
                'company_postal_code' => $validated['postal_code'],
                'company_city'        => $validated['city'],
                'phone'               => $validated['phone'] ?? '',
            ];

            foreach ($settings as $key => $value) {
                DB::table('system_settings')->updateOrInsert(
                    ['key' => $key],
                    ['value' => $value, 'created_at' => now(), 'updated_at' => now()]
                );
            }
        });

        // 4. Wysyłka e-maila powitalnego
        if ($request->boolean('send_welcome_email')) {
            SaaSMailer::send('welcome_tenant', $validated['email'], [
                'admin_name'      => $validated['admin_name'],
                'restaurant_name' => $validated['restaurant_name'],
                'login_url'       => 'https://' . $fullDomain . '/login'
            ]);
        }

        // 5. Generowanie faktury VAT i wysyłka jako załącznik PDF
        if ($request->boolean('send_invoice_email')) {
            $result = InvoiceService::createInvoiceForTenant($tenant, 'Aktywacja Abonamentu InGastro');
            
            SaaSMailer::send('invoice_generated', $validated['email'], [
                'admin_name'      => $validated['admin_name'],
                'restaurant_name' => $validated['restaurant_name'],
                'company_name'    => $validated['company_name'],
                'nip'             => $validated['nip'],
                'invoice_number'  => $result['invoice']->number,
                'invoice_amount'  => number_format($result['invoice']->amount_gross, 2, ',', ' ') . ' PLN',
            ], [$result['pdf_path']]);
        }

        return redirect()->back()->with('success', 'Nowy lokal gastronomiczny został pomyślnie utworzony!');
    }

    /**
     * Aktualizacja pełnych danych fakturowych, kontaktowych i subskrypcji wybranego lokalu
     */
    public function updateTenantSubscription(Request $request, $tenant)
    {
        $validated = $request->validate([
            'restaurant_name'      => ['required', 'string', 'max:255'],
            'admin_name'           => ['required', 'string', 'max:255'],
            'email'                => ['required', 'email', 'max:255'],
            'phone'                => ['nullable', 'string', 'max:50'],
            'company_name'         => ['required', 'string', 'max:255'],
            'nip'                  => ['required', 'string', 'regex:/^[0-9]{10}$/'],
            'address'              => ['required', 'string', 'max:255'],
            'postal_code'          => ['required', 'string', 'max:10'],
            'city'                 => ['required', 'string', 'max:255'],
            'enabled_features'     => ['nullable', 'array'],
            'subscription_ends_at' => ['nullable', 'date'],
            'subscription_status'  => ['required', 'in:active,trialing,expired,cancelled'],
        ]);

        $tenantModel = $tenant instanceof Tenant ? $tenant : Tenant::on('mysql')->findOrFail($tenant);

        $oldFeatures = $tenantModel->enabled_features ?? [];
        if (is_string($oldFeatures)) {
            $oldFeatures = json_decode($oldFeatures, true) ?? [];
        }

        if ($validated['subscription_status'] === 'trialing' && empty($validated['enabled_features'])) {
            $features = Tenant::getAllAvailableFeatureKeys();
        } else {
            $features = $validated['enabled_features'] ?? $oldFeatures;
            if (is_array($features) && !in_array('pos', $features)) {
                $features[] = 'pos';
            }
        }

        // 1. Zapis poprawek w bazie centralnej
        $tenantModel->update([
            'enabled_features'     => array_values((array) $features),
            'subscription_ends_at' => $validated['subscription_ends_at'] ?: null,
            'subscription_status'  => $validated['subscription_status'],
            'company_name'         => $validated['company_name'],
            'nip'                  => $validated['nip'],
            'address'              => $validated['address'],
            'postal_code'          => $validated['postal_code'],
            'city'                 => $validated['city'],
        ]);

        // 2. Zapis w bazie lokalu
        $tenantModel->run(function () use ($validated) {
            $admin = \App\Models\User::where('role', 'admin')->first();
            if ($admin) {
                $admin->update([
                    'name'  => $validated['admin_name'],
                    'email' => $validated['email'],
                ]);
            }

            $settings = [
                'restaurant_name'     => $validated['restaurant_name'],
                'company_name'        => $validated['company_name'],
                'company_nip'         => $validated['nip'],
                'company_address'     => $validated['address'],
                'company_postal_code' => $validated['postal_code'],
                'company_city'        => $validated['city'],
                'phone'               => $validated['phone'] ?? '',
            ];

            foreach ($settings as $key => $value) {
                DB::table('system_settings')->updateOrInsert(
                    ['key' => $key],
                    ['value' => $value, 'updated_at' => now()]
                );
            }
        });

// 3. Powiadomienie e-mail przy zmianie pakietu modułów (A la Carte)
        $sortedOld = collect($oldFeatures)->sort()->values()->all();
        $sortedNew = collect($features)->sort()->values()->all();

        if ($sortedOld !== $sortedNew) {
            $activeModulesCollection = SystemModule::on('mysql')
                ->whereIn('key', $features)
                ->get();

            $moduleNames = $activeModulesCollection->pluck('name')->implode(', ');
            $mrrAmount   = $activeModulesCollection->sum('price_monthly');

            SaaSMailer::send('subscription_updated', $validated['email'], [
                'admin_name'      => $validated['admin_name'],
                'restaurant_name' => $validated['restaurant_name'],
                'active_modules'  => $moduleNames ?: implode(', ', $features),
                'mrr_amount'      => number_format((float) $mrrAmount, 2, ',', ' ') . ' PLN',
            ]);
        }

        return redirect()->back()->with('success', 'Dane lokalu, subskrypcja oraz moduły zostały zaktualizowane.');
    }

    /**
     * Edycja parametrów modułu systemowego
     */
    public function updateModule(Request $request, SystemModule $module)
    {
        $validated = $request->validate([
            'name'          => ['required', 'string', 'max:255'],
            'price_monthly' => ['required', 'numeric', 'min:0'],
            'is_active'     => ['required', 'boolean'],
            'description'   => ['nullable', 'string'],
        ]);

        $module->update($validated);

        return redirect()->back()->with('success', "Cena i parametry modułu {$module->name} zostały pomyślnie zaktualizowane.");
    }

    /**
     * Rejestracja nowego modułu w cenniku
     */
    public function storeModule(Request $request)
    {
        $validated = $request->validate([
            'key'           => ['required', 'string', 'max:50', Rule::unique('mysql.system_modules', 'key')],
            'name'          => ['required', 'string', 'max:255'],
            'description'   => ['nullable', 'string'],
            'price_monthly' => ['required', 'numeric', 'min:0'],
            'is_active'     => ['boolean'],
        ]);

        SystemModule::on('mysql')->create($validated);

        return redirect()->back()->with('success', 'Nowy moduł systemowy został dodany.');
    }

    /**
     * Aktualizacja treści szablonu powiadomień e-mail
     */
    public function updateEmailTemplate(Request $request, $id)
    {
        $template = EmailTemplate::on('mysql')->findOrFail($id);
        
        $validated = $request->validate([
            'subject'   => ['required', 'string', 'max:255'],
            'body'      => ['required', 'string'],
            'is_active' => ['boolean'],
        ]);

        $template->update($validated);

        return redirect()->back()->with('success', 'Szablon e-mail został zaktualizowany.');
    }

    /**
     * Wysyłka testowa wskazanego szablonu (natychmiastowa, z raportowaniem błędów SMTP)
     */
    public function sendTestEmail(Request $request, $id)
    {
        $template = EmailTemplate::on('mysql')->findOrFail($id);

        $validated = $request->validate([
            'test_email' => ['required', 'email'],
        ]);

        $dummyVars = [];
        if (is_array($template->available_variables)) {
            foreach ($template->available_variables as $key => $label) {
                $dummyVars[$key] = '[TEST] ' . $label;
            }
        }

        $sent = SaaSMailer::send($template->event_key, $validated['test_email'], $dummyVars, [], true);

        if (!$sent) {
            return redirect()->back()->with('error', 'Nie udało się wysłać wiadomości testowej. Sprawdź konfigurację SMTP w .env oraz storage/logs/laravel.log.');
        }

        return redirect()->back()->with('success', 'Testowy e-mail został wysłany na: ' . $validated['test_email']);
    }
}