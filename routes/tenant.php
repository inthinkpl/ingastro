<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Illuminate\Http\Request;
use App\Services\PromotionService;
use App\Models\Promotion;
use App\Models\User;

// IMPORTY KONTROLERÓW GLOBALNYCH
use App\Http\Controllers\ShopController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\DiscountController;
use App\Http\Controllers\Shop\LoyaltyShopController;
use App\Http\Controllers\SubscriptionController;

// IMPORTY KONTROLERÓW PANELU ERP
use App\Http\Controllers\Admin\CustomDomainController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\StoreAppearanceController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\DiscountCodeController;
use App\Http\Controllers\Admin\OrderAdminController;
use App\Http\Controllers\Admin\WarehouseController;
use App\Http\Controllers\Admin\PyszneIntegrationController;
use App\Http\Controllers\Admin\LocationController;

use App\Http\Controllers\Manager\ProductController;
use App\Http\Controllers\Manager\ProductOptionGroupController;
use App\Http\Controllers\Manager\DeliveryZoneController;
use App\Http\Controllers\Manager\LoyaltyAdminController;
use App\Http\Controllers\InventoryController;
use App\Http\Controllers\DriverDeliveryController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\RcpController;
use App\Http\Controllers\BomController;
use App\Http\Controllers\Manager\PromotionController;
use App\Http\Controllers\Central\CentralSubscriptionController;
use App\Http\Controllers\Central\SubscriptionInvoiceController;

use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;

/*
|--------------------------------------------------------------------------
| TENANT ROUTES (Wszystkie trasy pojedynczego lokalu)
|--------------------------------------------------------------------------
*/
Route::middleware([
    'web',
    InitializeTenancyByDomain::class,
    PreventAccessFromCentralDomains::class,
])->group(function () {

    /*
    |--------------------------------------------------------------------------
    | 🔑 TRASY AUTORYZACJI TENANTA (LOGIN, LOGOUT, LOGOWANIE)
    |--------------------------------------------------------------------------
    */
    require __DIR__.'/auth.php';

    /*
    |--------------------------------------------------------------------------
    | 🛡️ IMPERSONACJA SUPER ADMINA Z PANELU CENTRALNEGO (JEDNORAZOWY TOKEN)
    |--------------------------------------------------------------------------
    */
    Route::get('/impersonate/{token}', function (string $token) {
        $payload = tenancy()->central(function () use ($token) {
            return Cache::pull("super_admin_impersonate:{$token}");
        });

        if (!$payload || ($payload['tenant_id'] ?? null) !== (string) tenant('id')) {
            abort(403, 'Link impersonacji wygasł lub jest nieprawidłowy.');
        }

        $admin = User::where('role', 'admin')->first();
        if (!$admin) {
            abort(404, 'Brak konta administratora w tym lokalu.');
        }

        Auth::guard('web')->login($admin);
        request()->session()->regenerate();

        Log::info('SuperAdmin impersonation login', [
            'tenant_id'   => tenant('id'),
            'super_admin' => $payload['super_admin'] ?? 'unknown',
            'admin_email' => $admin->email,
        ]);

        return redirect()->route('dashboard');
    })->name('tenant.impersonate');

    /*
    |--------------------------------------------------------------------------
    | 🚀 AUTOMATYCZNE LOGOWANIE I PRZEŁĄCZANIE RÓL W DEMO (demo.*)
    |--------------------------------------------------------------------------
    */
    Route::match(['get', 'post'], '/demo-login', function (Request $request) {
        $isDemo = app()->environment('local')
            || str_starts_with($request->getHost(), 'demo.')
            || (function_exists('tenancy') && tenancy()->initialized && tenant('id') === 'demo');

        abort_unless($isDemo, 404);

        $role = $request->input('role', 'admin');

        $roleConfig = [
            'shop'    => ['emails' => [],                      'roles' => [],                  'default_to' => '/'],
            'admin'   => ['emails' => ['demo@ingastro.pl'],    'roles' => ['admin'],           'default_to' => '/dashboard'],
            'manager' => ['emails' => ['manager@ingastro.pl'], 'roles' => ['manager'],         'default_to' => '/manager/dashboard'],
            'staff'   => ['emails' => ['kelner@ingastro.pl'],  'roles' => ['staff', 'waiter'], 'default_to' => '/pos'],
            'waiter'  => ['emails' => ['kelner@ingastro.pl'],  'roles' => ['staff', 'waiter'], 'default_to' => '/pos'],
            'chef'    => ['emails' => ['kucharz@ingastro.pl'], 'roles' => ['chef'],            'default_to' => '/kds'],
            'driver'  => ['emails' => ['kierowca@ingastro.pl'],'roles' => ['driver'],          'default_to' => '/driver/dashboard'],
        ];

        $cfg = $roleConfig[$role] ?? $roleConfig['admin'];

        if ($role === 'shop') {
            return redirect('/');
        }

        $demoUser = User::whereIn('email', $cfg['emails'])->first()
            ?? User::whereIn('role', $cfg['roles'])->first()
            ?? User::where('email', 'demo@ingastro.pl')->first()
            ?? User::where('role', 'admin')->first()
            ?? User::first();

        abort_unless($demoUser, 404, 'Konto demo nie zostało jeszcze zainicjowane.');

        Auth::login($demoUser);
        $request->session()->regenerate();

        $allowedPaths = [
            '/',
            '/menu',
            '/pos',
            '/kds',
            '/driver/dashboard',
            '/dashboard',
            '/manager/dashboard',
            '/manager/products',
            '/admin/orders',
            '/manager/inventory',
            '/manager/loyalty',
            '/admin/settings',
        ];

        $target = $request->input('to', $cfg['default_to']);

        if (!in_array($target, $allowedPaths, true)) {
            $target = $cfg['default_to'];
        }

        return redirect($target);
    })->name('tenant.demo.login');

    Route::match(['get', 'post'], '/demo/switch/{role}', function (Request $request, string $role) {
        $request->merge(['role' => $role]);
        return redirect()->route('tenant.demo.login', ['role' => $role]);
    })->name('demo.switch');

    /*
    |--------------------------------------------------------------------------
    | 🖼️ WYIZOLOWANY STORAGE ASSETÓW TENANTA
    |--------------------------------------------------------------------------
    */
    Route::get('/tenantasset/{path}', function ($path) {
        $tenantId = tenant('id');
        $cleanPath = ltrim($path, '/');

        $candidates = [
            storage_path("tenant_{$tenantId}/app/public/{$cleanPath}"),
            storage_path("tenant{$tenantId}/app/public/{$cleanPath}"),
        ];

        foreach ($candidates as $filePath) {
            if (file_exists($filePath) && is_file($filePath)) {
                return response()->file($filePath);
            }
        }

        abort(404);
    })->where('path', '.*')->name('tenant.asset');

    /*
    |--------------------------------------------------------------------------
    | 🔗 PUBLICZNE WEBHOOKI EXTERNAL API (PYSZNE.PL / BRAMKI PŁATNOŚCI)
    |--------------------------------------------------------------------------
    */
    Route::post('/webhook/pyszne', [PyszneIntegrationController::class, 'webhook'])->name('pyszne.webhook');
    Route::post('/payment/webhook', [PaymentController::class, 'webhook'])->name('payment.webhook');
    Route::post('/payment/payu/webhook', [\App\Services\Payment\drivers\PayUDriver::class, 'webhook'])->name('payment.payu.webhook');
    Route::post('/push/subscribe', [PushSubscriptionController::class, 'subscribe'])->name('push.subscribe');

    /*
    |--------------------------------------------------------------------------
    | 1A. PUBLICZNA WIZYTÓWKA LOKALU I KARTA DAŃ (Dostępna dla każdego tenanta)
    |--------------------------------------------------------------------------
    */
    Route::get('/', [ShopController::class, 'index'])->name('shop.index');
    Route::get('/menu', [ShopController::class, 'menu'])->name('shop.menu');

    Route::get('/promotions', function () {
        return response()->json(Promotion::where('is_active', true)->with('rewardVariant.product')->get());
    })->name('promotions.public');

    /*
    |--------------------------------------------------------------------------
    | 1B. ZAMAWIANIE ONLINE I PŁATNOŚCI (Wymaga wykupionego modułu E-Commerce)
    |--------------------------------------------------------------------------
    */
    Route::middleware(['ecommerce.active', 'feature:shop'])->group(function () {
        Route::post('/order/store', [OrderController::class, 'store'])->name('order.store');

        Route::post('/promotions/calculate', function (Request $request, PromotionService $promotionService) {
            $cartItems = $request->input('items', []);
            $result = $promotionService->calculatePromotions($cartItems);
            return response()->json($result);
        })->name('promotions.calculate');

        // 🎁 PUBLICZNE TRASY PROGRAMU LOJALNOŚCIOWEGO (WERYFIKACJA W KOSZYKU)
        Route::prefix('loyalty')->name('loyalty.')->group(function () {
            Route::post('/check-points', [LoyaltyShopController::class, 'checkPoints'])->name('check');
            Route::post('/send-otp', [LoyaltyShopController::class, 'sendOtp'])->name('send-otp');
            Route::post('/verify-otp', [LoyaltyShopController::class, 'verifyOtp'])->name('verify-otp');
        });

        Route::prefix('payment')->group(function () {
            Route::get('/process/{order}', [PaymentController::class, 'process'])->name('payment.process');
            Route::get('/order/status/{token}', [ShopController::class, 'orderStatus'])->name('order.status');
            Route::post('/discount/validate', [DiscountController::class, 'validateCode'])->name('discount.validate');
        });
    });

    /*
    |--------------------------------------------------------------------------
    | 2. SYSTEM ERP - TRASY ZABEZPIECZONE PANELU PRACOWNICZEGO
    |--------------------------------------------------------------------------
    */
    Route::middleware(['auth', 'verified'])->group(function () {

        Route::get('/dashboard', function () {
            $role = auth()->user()?->role;

            return match ($role) {
                'chef'            => redirect()->route('kds.index'),
                'driver'          => redirect()->route('driver.dashboard'),
                'staff', 'waiter' => redirect()->route('pos.index'),
                default           => app(\App\Http\Controllers\TenantDashboardController::class)->index(),
            };
        })->name('dashboard');

        /*
         * ─── 💳 INICJALIZACJA PŁATNOŚCI ZA SUBSKRYPCJĘ SAAS DLA TENANTA (A LA CARTE) ───
         */
        Route::middleware(['role:admin'])->group(function () {
            Route::post('/subscription/checkout', [CentralSubscriptionController::class, 'checkoutStripe'])
                ->name('tenant.subscription.checkout');

            Route::get('/subscription/success', [CentralSubscriptionController::class, 'success'])
                ->name('subscription.success');

            Route::post('/subscription/portal', [\App\Http\Controllers\Central\CentralStripeBillingController::class, 'portal'])
                ->name('subscription.portal');
        });

        /*
         * ─── ⏱️ REJESTRACJA CZASU PRACY (RCP) - SZYBKIE AKCJE DLA UŻYTKOWNIKÓW ───
         */
        Route::middleware(['feature:rcp'])->group(function () {
            Route::post('/rcp/clock-in', [RcpController::class, 'clockIn'])->name('rcp.clock-in');
            Route::post('/rcp/toggle-pause', [RcpController::class, 'togglePause'])->name('rcp.toggle-pause');
            Route::post('/rcp/clock-out', [RcpController::class, 'clockOut'])->name('rcp.clock-out');
        });

        /*
         * ─── PODGLĄD ZAMÓWIEŃ DLA PERSONELU ───
         */
        Route::prefix('admin')->name('admin.')->group(function () {
            Route::get('/orders', [OrderAdminController::class, 'index'])->middleware('permission:orders.view')->name('orders.index');
            Route::patch('/orders/{order}/status', [OrderAdminController::class, 'updateStatus'])->middleware('permission:orders.view')->name('orders.update-status');
            Route::post('/orders/{order}/fiscalize', [OrderController::class, 'fiscalize'])->middleware('permission:orders.view')->name('orders.fiscalize');
        });

        /*
         * ─── MODUŁ ADMINISTRATORA I USTAWIEŃ GLOBALNYCH (Dostęp kontrolowany przez macierz permission) ───
         */
        Route::middleware(['role:admin,manager,staff,waiter,chef,driver'])->prefix('admin')->name('admin.')->group(function () {

            // 🏢 Zarządzanie Lokalami (Moduł Multi-Location)
            Route::middleware(['feature:multi_location', 'permission:locations.manage'])->group(function () {
                Route::get('/locations', [LocationController::class, 'index'])->name('locations.index');
                Route::post('/locations', [LocationController::class, 'store'])->name('locations.store');
                Route::put('/locations/{location}', [LocationController::class, 'update'])->name('locations.update');
                Route::post('/locations/switch', [LocationController::class, 'switchLocation'])->name('locations.switch');
            });

            // 📄 Pobieranie Faktury Subskrypcyjnej PDF
            Route::middleware(['role:admin'])->group(function () {
                Route::get('/subscription/invoice/{invoice}/download', [SubscriptionInvoiceController::class, 'download'])->name('subscription.invoice.download');
            });

            // ⏱️ Rejestracja Czasu Pracy (RCP)
            Route::middleware(['feature:rcp', 'permission:rcp.view'])->group(function () {
                Route::get('/rcp', [RcpController::class, 'index'])->name('rcp.index');
                Route::post('/rcp', [RcpController::class, 'store'])->name('rcp.store');
                Route::put('/rcp/{shift}', [RcpController::class, 'update'])->name('rcp.update');
            });

            // Główne Ustawienia Globalne
            Route::middleware('permission:settings.general')->group(function () {
                Route::get('/settings', [SettingsController::class, 'edit'])->name('settings.edit');
                Route::post('/settings', [SettingsController::class, 'save'])->name('settings.save');
                Route::put('/settings/notifications', [SettingsController::class, 'updateNotifications'])->name('settings.notifications.update');
                Route::put('/settings/fiscal', [SettingsController::class, 'updateFiscal'])->name('settings.fiscal.update');

                // 🌐 Samoobsługowe zarządzanie własną domeną (Custom Domain)
                Route::prefix('settings/domains')
                    ->name('settings.domains.')
                    ->group(function () {
                        Route::post('/', [CustomDomainController::class, 'store'])
                            ->middleware('throttle:10,1')
                            ->name('store');

                        Route::post('/{domain}/verify', [CustomDomainController::class, 'verify'])
                            ->middleware('throttle:10,1')
                            ->name('verify');

                        Route::post('/{domain}/primary', [CustomDomainController::class, 'setPrimary'])
                            ->name('set_primary');

                        Route::delete('/{domain}', [CustomDomainController::class, 'destroy'])
                            ->name('destroy');
                    });

                // 📱 Konfiguracja Bramki SMS (Program Lojalnościowy OTP)
                Route::put('/settings/sms', [SettingsController::class, 'updateSms'])->name('settings.sms.update');
                Route::post('/settings/sms/test', [SettingsController::class, 'testSms'])->name('settings.sms.test');

                // 🎨 Ustawienia Motywu oraz Mini-CMS Strony E-Commerce
                Route::patch('/settings/theme', [StoreAppearanceController::class, 'updateTheme'])->name('settings.updateTheme');
                Route::post('/settings/cms', [StoreAppearanceController::class, 'updateCms'])->name('store-appearance.cms');

                // 🔐 Zapis Macierzy Uprawnień Ról
                Route::post('/permissions', [UserController::class, 'updatePermissions'])->name('permissions.update');
            });

            // 💳 Konfiguracja Bramki Płatności PayU
            Route::middleware('permission:settings.payments')->group(function () {
                Route::post('/settings/payment', [SettingsController::class, 'updatePayment'])->name('settings.payment');
                Route::post('/settings/payment/test', [SettingsController::class, 'testPayu'])->name('settings.payment.test');
            });

            // 🔗 Integracja Pyszne.pl
            Route::middleware('permission:integrations.manage')->group(function () {
                Route::get('/integrations/pyszne', [PyszneIntegrationController::class, 'index'])->name('integrations.pyszne');
                Route::put('/integrations/pyszne', [PyszneIntegrationController::class, 'update'])->name('integrations.pyszne.update');
                Route::post('/integrations/pyszne/push-menu', [PyszneIntegrationController::class, 'pushMenu'])->name('integrations.pyszne.push');
                Route::get('/integrations/pyszne/preview-json', [PyszneIntegrationController::class, 'previewJson'])->name('integrations.pyszne.preview');
            });

            // 👥 Zarządzanie Zespołem
            Route::middleware('permission:users.manage')->group(function () {
                Route::get('/users', [UserController::class, 'index'])->name('users.index');
                Route::post('/users', [UserController::class, 'store'])->name('users.store');
                Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
                Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
            });

            // 🎟️ Trasy Zarządzania Kodami Rabatowymi
            Route::middleware('permission:promotions.manage')->group(function () {
                Route::post('/discount-codes', [DiscountCodeController::class, 'store'])->name('discount-codes.store');
                Route::patch('/discount-codes/{discountCode}/toggle', [DiscountCodeController::class, 'toggle'])->name('discount-codes.toggle');
                Route::delete('/discount-codes/{discountCode}', [DiscountCodeController::class, 'destroy'])->name('discount-codes.destroy');
            });
        });

        /*
         * ─── MODUŁ MENEDŻERA (Dostęp kontrolowany przez macierz permission) ───
         */
        Route::middleware(['role:manager,admin,staff,waiter,chef,driver'])->prefix('manager')->name('manager.')->group(function () {

            // 📊 Dashboard BI / Finansowy
            Route::get('/dashboard', function () {
                $totalRevenue = 0;
                try {
                    $totalRevenue = \App\Models\Order::where('payment_status', 'opłacone')->sum('total_price')
                        ?? \App\Models\Order::where('payment_status', 'opłacone')->sum('total')
                        ?? 0;
                } catch (\Exception $e) {
                    $totalRevenue = 0;
                }

                $totalOrders = 0;
                try {
                    $totalOrders = \App\Models\Order::count();
                } catch (\Exception $e) {
                    $totalOrders = 0;
                }

                $warehouseValue = 0;
                try {
                    foreach (\App\Models\Ingredient::all() as $ing) {
                        $stock = $ing->stock_main ?? $ing->stock ?? $ing->amount ?? $ing->quantity ?? 0;
                        $price = $ing->price ?? $ing->purchase_price ?? $ing->cost ?? 0;
                        $warehouseValue += ($stock * $price);
                    }
                } catch (\Exception $e) {
                    $warehouseValue = 0;
                }

                $types = ['lokal' => 0, 'wynos' => 0, 'dostawa' => 0];
                try {
                    $types['lokal'] = \App\Models\Order::where('type', 'lokal')->count();
                    $types['wynos'] = \App\Models\Order::where('type', 'wynos')->count();
                    $types['dostawa'] = \App\Models\Order::where('type', 'dostawa')->count();
                } catch (\Exception $e) {
                }

                $topProducts = [];
                try {
                    $topItems = \Illuminate\Support\Facades\DB::table('order_items')
                        ->join('product_variants', 'order_items.product_variant_id', '=', 'product_variants.id')
                        ->join('products', 'product_variants.product_id', '=', 'products.id')
                        ->select('products.name', \Illuminate\Support\Facades\DB::raw('SUM(order_items.quantity) as qty'))
                        ->groupBy('products.id', 'products.name')
                        ->orderBy('qty', 'desc')->take(5)->get();
                    foreach ($topItems as $item) {
                        $topProducts[] = ['name' => $item->name, 'qty' => (int)$item->qty];
                    }
                } catch (\Exception $e) {
                    $topProducts = [];
                }

                return Inertia::render('Manager/Dashboard', [
                    'stats' => [
                        'total_revenue'   => (float)$totalRevenue,
                        'total_orders'    => (int)$totalOrders,
                        'warehouse_value' => (float)$warehouseValue,
                        'types'           => $types,
                        'top_products'    => $topProducts
                    ]
                ]);
            })->middleware('permission:dashboard.financial')->name('dashboard');

            // 🏷️ Zarządzanie Promocjami
            Route::middleware('permission:promotions.manage')->group(function () {
                Route::get('/promotions', [PromotionController::class, 'index'])->name('promotions.index');
                Route::post('/promotions', [PromotionController::class, 'store'])->name('promotions.store');
                Route::patch('/promotions/{promotion}/toggle', [PromotionController::class, 'toggle'])->name('promotions.toggle');
                Route::delete('/promotions/{promotion}', [PromotionController::class, 'destroy'])->name('promotions.destroy');
            });

            // 🍕 Kreator produktów karty dań, grup opcji wyboru i receptury BOM
            Route::middleware('permission:products.manage')->group(function () {
                Route::get('/products', [ProductController::class, 'index'])->name('products.index');
                Route::post('/products', [ProductController::class, 'store'])->name('products.store');
                Route::put('/products/{product}', [ProductController::class, 'update'])->name('products.update');
                Route::delete('/products/{product}', [ProductController::class, 'destroy'])->name('products.destroy');

                Route::post('/products/{product}/variants', [ProductController::class, 'storeVariant'])->name('products.variants.store');
                Route::delete('/products/variants/{variant}', [ProductController::class, 'destroyVariant'])->name('products.variants.destroy');

                // Szablony wymaganych i opcjonalnych grup wyboru (np. Wybór mięsa, Wybór sosu)
                Route::post('/option-groups', [ProductOptionGroupController::class, 'store'])->name('option_groups.store');
                Route::put('/option-groups/{optionGroup}', [ProductOptionGroupController::class, 'update'])->name('option_groups.update');
                Route::delete('/option-groups/{optionGroup}', [ProductOptionGroupController::class, 'destroy'])->name('option_groups.destroy');

                Route::middleware(['feature:inventory_bom'])->group(function () {
                    Route::post('/products/variants/{variant}/recipe', [ProductController::class, 'saveRecipe'])->name('products.save_recipe');
                    Route::post('/bom/save-variant-recipe', [BomController::class, 'saveVariantRecipe'])->name('bom.save-variant-recipe');
                });
            });

            // 📦 Gospodarka magazynowa surowców
            Route::middleware(['permission:inventory.manage', 'feature:inventory_bom'])->group(function () {
                Route::get('/inventory', [InventoryController::class, 'index'])->name('inventory');
                Route::post('/inventory', [InventoryController::class, 'store'])->name('inventory.store');
                Route::put('/inventory/{ingredient}', [InventoryController::class, 'update'])->name('inventory.update');
                Route::delete('/inventory/{ingredient}', [InventoryController::class, 'destroy'])->name('inventory.destroy');
                Route::post('/inventory/{ingredient}/restock', [InventoryController::class, 'restock'])->name('restock');

                Route::get('/warehouse', [WarehouseController::class, 'index'])->name('warehouse.index');
                Route::post('/warehouse/transfer', [WarehouseController::class, 'transfer'])->name('warehouse.transfer');
            });

            // 🎁 Program Lojalnościowy i CRM Klientów
            Route::middleware(['permission:loyalty.manage', 'feature:loyalty'])->group(function () {
                Route::get('/loyalty', [LoyaltyAdminController::class, 'index'])->name('loyalty.index');
                Route::put('/loyalty/settings', [LoyaltyAdminController::class, 'updateSettings'])->name('loyalty.settings.update');
                Route::post('/loyalty/customers/{customer}/adjust', [LoyaltyAdminController::class, 'adjustPoints'])->name('loyalty.adjust');
            });

            // 💵 Rozliczanie gotówki kurierów
            Route::middleware(['permission:reconciliation.view', 'feature:delivery'])->group(function () {
                Route::get('/reconciliation', [DriverDeliveryController::class, 'managerIndex'])->name('reconciliation.index');
                Route::post('/reconciliation/settle/{driver}', [DriverDeliveryController::class, 'settleDriver'])->name('reconciliation.settle');
            });

            // 🗺️ Zarządzanie strefami dostaw
            Route::middleware(['permission:delivery_zones.manage', 'feature:delivery'])->group(function () {
                Route::get('/delivery-zones', [DeliveryZoneController::class, 'index'])->name('delivery_zones.index');
                Route::post('/delivery-zones', [DeliveryZoneController::class, 'store'])->name('delivery_zones.store');
                Route::put('/delivery-zones/{deliveryZone}', [DeliveryZoneController::class, 'update'])->name('delivery_zones.update');
                Route::delete('/delivery-zones/{deliveryZone}', [DeliveryZoneController::class, 'destroy'])->name('delivery_zones.destroy');
            });

            Route::post('/orders/{order}/assign-driver', [DriverDeliveryController::class, 'assignDriver'])->middleware(['permission:orders.view', 'feature:delivery'])->name('orders.assign_driver');
        });

        /*
         * ─── ⏸️ SZYBKIE WSTRZYMYWANIE ZAMÓWIEŃ ONLINE (TABAKA W POS/KDS) ───
         */
        Route::middleware(['role:chef,staff,waiter,manager,admin'])
            ->post('/ecommerce/pause', [OrderController::class, 'toggleEcommercePause'])
            ->name('ecommerce.pause');

        /*
         * ─── 🖨️ WYDRUK TERMICZNY BONU / RACHUNKU (80MM) ───
         */
        Route::middleware(['role:chef,staff,waiter,driver,manager,admin'])
            ->get('/order/{order}/print-receipt', [OrderController::class, 'printReceipt'])
            ->name('order.printReceipt');

        /*
         * ─── MODUŁ KUCHNI (CHEF / KDS) ───
         */
        Route::middleware(['role:chef,staff,waiter,driver,admin,manager', 'permission:kds.access', 'feature:kds'])->group(function () {
            Route::get('/kds', [OrderController::class, 'kds'])->name('kds.index');
            Route::match(['post', 'put', 'patch'], '/order/{order}/update-status', [OrderController::class, 'updateStatus'])->name('order.updateStatus');
            Route::match(['post', 'put', 'patch'], '/order/{order}/next-status', [OrderController::class, 'updateStatus'])->name('order.nextStatus');
        });

        /*
         * ─── MODUŁ SALI / KASY (STAFF / POS) ───
         */
        Route::middleware(['role:staff,waiter,chef,driver,admin,manager', 'permission:pos.access', 'feature:pos'])->prefix('pos')->name('pos.')->group(function () {
            Route::get('/', [OrderController::class, 'pos'])->name('index');
            Route::patch('/orders/{order}/mark-paid', [OrderController::class, 'markPaid'])->name('orders.markPaid');
            Route::post('/orders/{order}/fiscalize', [OrderController::class, 'fiscalize'])->name('orders.fiscalize');
        });

        /*
         * ─── ZABEZPIECZONY SEKTOR KIEROWCÓW (DRIVER) ───
         */
        Route::middleware(['role:driver,staff,waiter,chef,manager,admin', 'permission:delivery.access', 'feature:delivery'])->prefix('driver')->name('driver.')->group(function () {
            Route::get('/dashboard', [DriverDeliveryController::class, 'index'])->name('dashboard');
            Route::post('/orders/{order}/take', [DriverDeliveryController::class, 'takeOrder'])->name('take');
            Route::post('/orders/{order}/pickup', [DriverDeliveryController::class, 'pickupOrder'])->name('pickup');
            Route::post('/orders/{order}/complete', [DriverDeliveryController::class, 'completeOrder'])->name('complete');
        });

        Route::get('/pos-panel-compatibility-alias', function () {
            return redirect()->route('pos.index');
        })->name('order.pos');
    });

});