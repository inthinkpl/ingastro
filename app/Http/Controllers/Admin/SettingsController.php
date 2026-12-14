<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Admin\CustomDomainController;
use App\Http\Controllers\Admin\RolePermissionController;
use App\Http\Controllers\Admin\UserController;
use App\Models\DiscountCode;
use App\Models\NotificationSetting;
use App\Models\PyszneIntegration;
use App\Models\RolePermission;
use App\Models\SubscriptionInvoice;
use App\Models\SystemModule;
use App\Models\SystemSetting;
use App\Services\LoyaltyService;
use App\Services\SmsService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;

class SettingsController extends Controller
{
    private function formatTenantImage(?string $path): ?string
    {
        if (!$path) {
            return null;
        }
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }
        $clean = ltrim($path, '/');
        if (str_starts_with($clean, 'storage/')) {
            $clean = substr($clean, 8);
        }
        return tenant_asset($clean);
    }

    private function getCmsSettings(): array
    {
        $restaurantName = SystemSetting::get('restaurant_name', 'Ingastro');

        return [
            'restaurant_name'  => $restaurantName,
            'logo_path'        => $this->formatTenantImage(SystemSetting::get('cms_logo_path')),
            'hero_badge'       => $this->formatTenantImage(SystemSetting::get('cms_hero_badge')) ? SystemSetting::get('cms_hero_badge') : SystemSetting::get('cms_hero_badge', 'Świeże składniki i autorskie receptury'),
            'hero_title'       => SystemSetting::get('cms_hero_title', $restaurantName . ' – Zamów online z dostawą lub odbiorem'),
            'hero_subtitle'    => SystemSetting::get('cms_hero_subtitle', 'Wybierz swoje ulubione dania z naszej karty i złóż zamówienie w kilkanaście sekund.'),
            'hero_image_path'  => $this->formatTenantImage(SystemSetting::get('cms_hero_image_path')),
            'about_title'      => SystemSetting::get('cms_about_title', ''),
            'about_text'       => SystemSetting::get('cms_about_text', ''),
            'contact_title'    => SystemSetting::get('cms_contact_title', 'Odwiedź nas lub zadzwoń'),
            'contact_subtitle' => SystemSetting::get('cms_contact_subtitle', 'Masz pytania dotyczące menu lub dostawy? Skontaktuj się z naszym lokalem.'),
            'opening_hours'    => SystemSetting::get('cms_opening_hours', "Pon - Czw: 11:00 - 22:00\nPt - Sob: 11:00 - 23:00\nNiedziela: 12:00 - 22:00"),
            'contact_phone'    => SystemSetting::get('restaurant_phone', ''),
            'contact_email'    => SystemSetting::get('restaurant_email', ''),
            'map_embed_url'    => SystemSetting::get('cms_map_embed_url', ''),
            'privacy_policy'   => SystemSetting::get('cms_privacy_policy', ''),
        ];
    }

    /**
     * Wyświetla panel ustawień globalnych ERP i ładuje aktualne parametry z bazy.
     */
    public function edit(Request $request)
    {
        UserController::seedDefaultPermissionsIfNeeded();

        $savedPermissions = RolePermission::all()->groupBy('role')->map(function ($group) {
            return $group->pluck('permission')->toArray();
        });

        try {
            $allModules = SystemModule::on('mysql')
                ->where('is_active', true)
                ->orderBy('sort_order', 'asc')
                ->get();
        } catch (\Throwable $e) {
            $allModules = collect([]);
        }

        try {
            $pyszneIntegration = PyszneIntegration::first() ?? new PyszneIntegration();
        } catch (\Throwable $e) {
            $pyszneIntegration = new PyszneIntegration();
        }

        $tenant = tenant();
        $subscriptionInfo = null;

        if ($tenant) {
            $endsAtFormatted = 'Bezterminowo';
            if ($tenant->subscription_ends_at) {
                if ($tenant->subscription_ends_at instanceof \DateTimeInterface) {
                    $endsAtFormatted = $tenant->subscription_ends_at->format('Y-m-d');
                } else {
                    $endsAtFormatted = Carbon::parse($tenant->subscription_ends_at)->format('Y-m-d');
                }
            }

            try {
                $invoices = SubscriptionInvoice::on('mysql')
                    ->where('tenant_id', (string) $tenant->id)
                    ->latest('paid_at')
                    ->get()
                    ->map(fn($inv) => [
                        'id'           => $inv->id,
                        'number'       => $inv->number,
                        'plan_name'    => $inv->plan_name,
                        'amount_gross' => $inv->amount_gross,
                        'paid_at'      => $inv->paid_at ? $inv->paid_at->format('Y-m-d H:i') : '',
                        'status'       => $inv->status,
                    ]);
            } catch (\Throwable $e) {
                $invoices = collect([]);
            }

            $enabledFeatures = $tenant->enabled_features ?? ['pos', 'shop', 'kds'];
            if (is_string($enabledFeatures)) {
                $enabledFeatures = json_decode($enabledFeatures, true) ?? ['pos', 'shop', 'kds'];
            }

            $subscriptionInfo = [
                'status'   => $tenant->subscription_status ?? 'active',
                'ends_at'  => $endsAtFormatted,
                'features' => $enabledFeatures,
                'invoices' => $invoices,
            ];
        }

        return Inertia::render('Admin/Settings', [
            'restaurantName'        => SystemSetting::get('restaurant_name', 'Ingastro'),
            'restaurantPhone'       => SystemSetting::get('restaurant_phone', ''),
            'restaurantAddress'     => SystemSetting::get('restaurant_address', ''),
            'restaurantNip'         => SystemSetting::get('restaurant_nip', ''),
            'minOrderAmount'        => (float) SystemSetting::get('min_order_amount', 40.00),
            'packagingFeeEnabled'   => filter_var(SystemSetting::get('packaging_fee_enabled', '0'), FILTER_VALIDATE_BOOLEAN),
            'packagingFeeAmount'    => (float) SystemSetting::get('packaging_fee_amount', 0),

            'isEcommerceActive'     => filter_var(SystemSetting::get('is_ecommerce_active', '1'), FILTER_VALIDATE_BOOLEAN),
            'freeDeliveryEnabled'   => filter_var(SystemSetting::get('free_delivery_enabled', '0'), FILTER_VALIDATE_BOOLEAN),
            'freeDeliveryMinAmount' => (float) SystemSetting::get('free_delivery_min_amount', 60.00),
            'upsellEnabled'         => filter_var(SystemSetting::get('upsell_enabled', '1'), FILTER_VALIDATE_BOOLEAN),
            'halfHalfEnabled'       => filter_var(SystemSetting::get('half_half_enabled', '1'), FILTER_VALIDATE_BOOLEAN),

            'currentGateway'        => SystemSetting::get('payment_gateway', 'simulation'),
            'payuEnv'               => SystemSetting::get('payu_env', 'sandbox'),
            'payuPosId'             => SystemSetting::get('payu_pos_id', ''),
            'payuClientId'          => SystemSetting::get('payu_client_id', ''),
            'payuClientSecret'      => SystemSetting::get('payu_client_secret', ''),
            'payuSecondKey'         => SystemSetting::get('payu_second_key', ''),
            'discountCodes'         => DiscountCode::latest()->get(),
            'notificationSettings'  => NotificationSetting::all(),
            'availablePermissions'  => RolePermissionController::getAvailablePermissions(),
            'rolePermissions'       => $savedPermissions,
            'authRole'              => $request->user()->role,

            'subscription'          => $subscriptionInfo,
            'allModules'            => $allModules,
            'pyszneIntegration'     => $pyszneIntegration,

            // 🌐 Własne domeny i statusy DNS / SSL lokalu (Etap 14)
            'customDomains'         => CustomDomainController::getSettingsPayload(),

            // 🖼️ Dane Mini-CMS strony www lokalu
            'cmsSettings'           => $this->getCmsSettings(),

            // 🧾 Ustawienia fiskalizacji i paragonów
            'fiscalSettings'        => [
                'fiscal_mode'             => SystemSetting::get('fiscal_mode', 'manual'),
                'fiscal_bridge_url'       => SystemSetting::get('fiscal_bridge_url') ?: 'http://localhost:9100/print',
                'fiscal_printer_protocol' => SystemSetting::get('fiscal_printer_protocol') ?: 'posnet',
                'fiscal_virtual_api_key'  => SystemSetting::get('fiscal_virtual_api_key', ''),
            ],

            // 📱 Ustawienia bramki SMS (Program Lojalnościowy OTP)
            'smsSettings'           => [
                'sms_driver'      => SystemSetting::get('sms_driver', 'log'),
                'sms_api_token'   => SystemSetting::get('sms_api_token', ''),
                'sms_api_secret'  => SystemSetting::get('sms_api_secret', ''),
                'sms_sender_name' => SystemSetting::get('sms_sender_name', ''),
            ],
        ]);
    }

    /**
     * Zapisuje lub aktualizuje konfigurację w bazie danych.
     */
    public function save(Request $request)
    {
        $validated = $request->validate([
            'restaurant_name'          => 'required|string|max:255',
            'restaurant_phone'         => 'nullable|string|max:50',
            'restaurant_address'       => 'nullable|string|max:500',
            'restaurant_nip'           => 'nullable|string|max:20',
            'payment_gateway'          => 'nullable|string|in:simulation,payu,stripe',
            'payu_env'                 => 'nullable|string|in:sandbox,production',
            'min_order_amount'         => 'required|numeric|min:0',
            'packaging_fee_enabled'    => 'required|boolean',
            'packaging_fee_amount'     => 'required|numeric|min:0|max:9999.99',
            'is_ecommerce_active'      => 'required|boolean',
            'free_delivery_enabled'    => 'required|boolean',
            'free_delivery_min_amount' => 'required|numeric|min:0',
            'upsell_enabled'           => 'required|boolean',
            'half_half_enabled'        => 'nullable|boolean',
            'payu_pos_id'              => 'nullable|required_if:payment_gateway,payu|string|max:100',
            'payu_client_id'           => 'nullable|required_if:payment_gateway,payu|string|max:100',
            'payu_client_secret'       => 'nullable|required_if:payment_gateway,payu|string|max:255',
            'payu_second_key'         => 'nullable|required_if:payment_gateway,payu|string|max:255',
        ]);

        $booleanKeys = [
            'is_ecommerce_active',
            'free_delivery_enabled',
            'packaging_fee_enabled',
            'upsell_enabled',
            'half_half_enabled',
        ];

        foreach ($validated as $key => $value) {
            if (in_array($key, $booleanKeys, true)) {
                SystemSetting::set($key, filter_var($value, FILTER_VALIDATE_BOOLEAN));
            } else {
                SystemSetting::set($key, $value ?? '');
            }
        }

        return redirect()->back()->with('success', 'Wszystkie parametry systemowe, finansowe i rekomendacji zostały poprawnie zabezpieczone.');
    }

    /**
     * Zapisuje ustawienia fiskalizacji i drukarki paragonów.
     */
    public function updateFiscal(Request $request)
    {
        $validated = $request->validate([
            'fiscal_mode'             => 'required|in:disabled,manual,local_bridge,virtual_pos',
            'fiscal_bridge_url'       => 'nullable|required_if:fiscal_mode,local_bridge|url|max:255',
            'fiscal_printer_protocol' => 'nullable|in:posnet,novitus,elzab',
            'fiscal_virtual_api_key'  => 'nullable|string|max:255',
        ]);

        foreach ($validated as $key => $value) {
            SystemSetting::set($key, $value ?? '');
        }

        return redirect()->back()->with('success', 'Konfiguracja fiskalizacji i paragonów została zapisana.');
    }

    /**
     * Zapisuje konfigurację bramki SMS dla programu lojalnościowego.
     */
    public function updateSms(Request $request)
    {
        $validated = $request->validate([
            'sms_driver'      => 'required|in:disabled,log,smsapi,smslabs',
            'sms_api_token'   => 'nullable|required_if:sms_driver,smsapi,smslabs|string|max:255',
            'sms_api_secret'  => 'nullable|required_if:sms_driver,smslabs|string|max:255',
            'sms_sender_name' => 'nullable|string|max:11',
        ]);

        foreach ($validated as $key => $value) {
            SystemSetting::set($key, $value ?? '');
        }

        return redirect()->back()->with('success', 'Konfiguracja bramki SMS została zapisana.');
    }

    /**
     * Wysyła testową wiadomość SMS na wskazany numer telefonu.
     */
    public function testSms(Request $request, SmsService $smsService, LoyaltyService $loyaltyService)
    {
        $validated = $request->validate([
            'test_phone' => 'required|string|min:9|max:20',
        ]);

        try {
            $normalized = $loyaltyService->normalizePhone($validated['test_phone']);
            $restaurant = SystemSetting::get('restaurant_name', 'InGastro');
            $smsService->send($normalized, "Test bramki SMS z systemu {$restaurant}. Konfiguracja działa poprawnie!");

            return redirect()->back()->with('success', "Testowy SMS został wysłany na numer {$normalized}.");
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', 'Nie udało się wysłać SMS: ' . $e->getMessage());
        }
    }

    /**
     * Zapisuje zaktualizowane szablony powiadomień Web Push.
     */
    public function updateNotifications(Request $request)
    {
        $validated = $request->validate([
            'settings'                  => 'required|array',
            'settings.*.id'             => 'required|exists:notification_settings,id',
            'settings.*.title_template' => 'required|string|max:255',
            'settings.*.body_template'  => 'required|string|max:500',
        ]);

        foreach ($validated['settings'] as $setting) {
            NotificationSetting::where('id', $setting['id'])->update([
                'title_template' => $setting['title_template'],
                'body_template'  => $setting['body_template'],
            ]);
        }

        return redirect()->back()->with('success', 'Szablony powiadomień Web Push zostały pomyślnie zaktualizowane.');
    }
}