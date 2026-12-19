<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\CreateOrderAction;
use App\Events\OrderPlaced;
use App\Events\OrderStatusUpdated;
use App\Models\Ingredient;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SystemSetting;
use App\Services\Fiscal\FiscalPayloadBuilder;
use App\Services\LoyaltyService;
use App\Services\Payment\PaymentFactory;
use App\Services\PyszneMenuService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Inertia;

class OrderController extends Controller
{
    /**
     * Wyświetla panel kasy dotykowej POS dla kelnera wraz z otwartymi rachunkami stolikowymi.
     */
    public function pos()
    {
        $products = Product::with([
                'variants.ingredients',
                'activeOptionGroups.activeOptions',
            ])
            ->where('is_active', true)
            ->orderBy('category')
            ->get();

        $ingredients = Ingredient::orderBy('name', 'asc')->get();

        $unpaidTableOrders = Order::with([
                'items.variant.product',
                'items.modifiers.ingredient',
            ])
            ->where('type', 'lokal')
            ->where(function ($q) {
                $q->whereNull('payment_status')
                  ->orWhere('payment_status', '!=', 'opłacone');
            })
            ->whereNotIn('status', ['anulowane'])
            ->whereDate('created_at', today())
            ->orderBy('created_at', 'desc')
            ->get();

        return Inertia::render('Waiter/POS', [
            'products'          => $products,
            'ingredients'       => $ingredients,
            'unpaidTableOrders' => $unpaidTableOrders,
            'fiscalConfig'      => [
                'mode'       => SystemSetting::get('fiscal_mode', 'manual'),
                'bridge_url' => SystemSetting::get('fiscal_bridge_url', 'http://localhost:9100/print'),
                'protocol'   => SystemSetting::get('fiscal_printer_protocol', 'posnet'),
            ],
        ]);
    }

    /**
     * Rozliczenie nieopłaconego zamówienia stolikowego przez kelnera na POS.
     */
    public function markPaid(Request $request, Order $order)
    {
        $validated = $request->validate([
            'payment_method' => 'required|in:gotówka,karta',
        ]);

        $order->update([
            'payment_method' => $validated['payment_method'],
            'payment_status' => 'opłacone',
        ]);

        if (class_exists('\App\Events\OrderPlaced')) {
            broadcast(new OrderPlaced($order))->toOthers();
        }

        return redirect()->back()->with('success', "Stolik nr {$order->table_number} rozliczony ({$validated['payment_method']}).");
    }

    /**
     * Rejestruje fiskalizację zamówienia (ręcznie, po potwierdzeniu z mostka LAN lub przez kasę wirtualną).
     */
    public function fiscalize(Request $request, Order $order, FiscalPayloadBuilder $payloadBuilder)
    {
        $validated = $request->validate([
            'action'                => 'nullable|in:prepare_bridge,confirm',
            'fiscal_receipt_number' => 'nullable|string|max:64',
            'e_receipt_url'         => 'nullable|string|max:500',
            'fiscal_error'          => 'nullable|string|max:1000',
        ]);

        $mode = SystemSetting::get('fiscal_mode', 'manual');

        if ($mode === 'disabled') {
            return redirect()->back()->with('error', 'Moduł fiskalizacji jest wyłączone w ustawieniach lokalu.');
        }

        if ($mode === 'local_bridge' && ($validated['action'] ?? 'confirm') === 'prepare_bridge') {
            return response()->json([
                'bridge_url' => SystemSetting::get('fiscal_bridge_url', 'http://localhost:9100/print'),
                'payload'    => $payloadBuilder->build($order),
            ]);
        }

        if (!empty($validated['fiscal_error'])) {
            $order->update([
                'is_fiscalized' => false,
                'fiscal_status' => 'failed',
                'fiscal_driver' => $mode === 'local_bridge'
                    ? 'bridge_' . SystemSetting::get('fiscal_printer_protocol', 'posnet')
                    : $mode,
                'fiscal_error'  => $validated['fiscal_error'],
            ]);

            return redirect()->back()->with('error', 'Błąd drukarki fiskalnej: ' . $validated['fiscal_error']);
        }

        $driver = match ($mode) {
            'local_bridge' => 'bridge_' . SystemSetting::get('fiscal_printer_protocol', 'posnet'),
            'virtual_pos'  => 'virtual_pos',
            default        => 'manual',
        };

        $order->update([
            'is_fiscalized'         => true,
            'fiscal_status'         => $mode === 'manual' ? 'manual' : 'printed',
            'fiscal_driver'         => $driver,
            'fiscal_receipt_number' => $validated['fiscal_receipt_number'] ?? $order->fiscal_receipt_number,
            'e_receipt_url'         => $validated['e_receipt_url'] ?? $order->e_receipt_url,
            'fiscal_error'          => null,
            'fiscalized_at'         => now(),
        ]);

        return redirect()->back()->with('success', "Zamówienie #{$order->id} oznaczone jako zafiskalizowane.");
    }

    /**
     * Wyświetla monitor kuchenny KDS dla szefa kuchni.
     */
    public function kds()
    {
        $orders = Order::with([
                'items.variant.product',
                'items.modifiers.ingredient',
                'driver'
            ])
            ->whereIn('status', ['nowe', 'w_przygotowaniu', 'gotowe'])
            ->where(function ($query) {
                $query->whereNotIn('payment_method', ['online', 'blik', 'payu'])
                      ->orWhere('payment_status', 'opłacone');
            })
            ->orderBy('created_at', 'asc')
            ->get();

        return Inertia::render('Chef/KDS', [
            'orders' => $orders
        ]);
    }

    /**
     * Szybkie wstrzymanie lub wznowienie zamówień online z poziomu POS / KDS (Tabaka).
     */
    public function toggleEcommercePause(Request $request)
    {
        $validated = $request->validate([
            'duration' => 'required|string|in:resume,30,60,120,eod',
        ]);

        if ($validated['duration'] === 'resume') {
            SystemSetting::set('ecommerce_paused_until', '');

            return redirect()->back()->with('success', 'Zamówienia online zostały wznowione.');
        }

        $until = match ($validated['duration']) {
            '30'  => now()->addMinutes(30),
            '60'  => now()->addMinutes(60),
            '120' => now()->addMinutes(120),
            'eod' => now()->endOfDay(),
        };

        SystemSetting::set('ecommerce_paused_until', $until->toDateTimeString());

        return redirect()->back()->with('success', 'Zamawianie online wstrzymane do godz. ' . $until->format('H:i') . '.');
    }

    /**
     * Składanie nowego zamówienia (Obsługuje POS kelnera oraz koszyk E-commerce WWW).
     */
    public function store(Request $request, CreateOrderAction $createOrderAction)
    {
        $validated = $request->validate([
            'type'                                  => 'required|in:lokal,wynos,dostawa',
            'payment_method'                        => 'nullable|in:gotówka,karta,online,blik,payu',
            'table_number'                          => 'nullable|integer',
            'location_id'                           => 'nullable|integer',
            'phone'                                 => 'nullable|string|max:30',
            'customer_name'                         => 'nullable|string|max:120',
            'customer_email'                        => 'nullable|email|max:150',
            'delivery_address'                      => 'nullable|string|max:500',
            'delivery_zone_id'                      => 'nullable|integer',
            'notes'                                 => 'nullable|string|max:500',
            'nip'                                   => 'nullable|string|max:20',
            'discount_code'                         => 'nullable|string|max:50',
            'loyalty_discount'                      => 'nullable|numeric|min:0',
            'source'                                => 'nullable|string|max:50',
            'ignore_stock'                          => 'nullable|boolean',
            'items'                                 => 'required|array|min:1',
            'items.*.product_variant_id'            => 'required|exists:product_variants,id',
            'items.*.quantity'                      => 'required|integer|min:1',
            'items.*.selected_options'              => 'nullable|array',
            'items.*.selected_options.*.group_id'   => 'nullable|integer',
            'items.*.selected_options.*.group_name' => 'nullable|string|max:120',
            'items.*.selected_options.*.option_id'  => 'nullable|integer',
            'items.*.selected_options.*.name'       => 'required_with:items.*.selected_options|string|max:120',
            'items.*.selected_options.*.price'      => 'nullable|numeric|min:0',
            'items.*.modifiers'                     => 'nullable|array',
            'items.*.modifiers.*.ingredient_id'     => 'required|exists:ingredients,id',
            'items.*.modifiers.*.action'            => 'required|in:ADD,REMOVE',
        ]);

        $isPosOrder = $request->input('source') === 'pos'
            || (auth()->check() && str_contains((string) $request->headers->get('referer'), '/pos'));

        if ($isPosOrder && empty($validated['source'])) {
            $validated['source'] = 'pos';
        }

        if ($validated['type'] === 'lokal' && !auth()->check()) {
            $rawFeatures = tenant()?->enabled_features ?? [];
            $features = is_string($rawFeatures) ? (json_decode($rawFeatures, true) ?? []) : (array) $rawFeatures;

            if (!in_array('qr_ordering', $features, true)) {
                return back()->withErrors([
                    'type' => 'Zamawianie bezpośrednio do stolika (QR Ordering) nie jest aktywne w tym lokalu.'
                ]);
            }

            $request->validate([
                'table_number' => 'required|integer|min:1|max:500',
            ]);
        }

        $onlineMethods = ['online', 'blik', 'payu'];
        $requestedPaymentMethod = $request->input('payment_method');
        $isOnlinePayment = !$isPosOrder && in_array($requestedPaymentMethod, $onlineMethods, true);

        if ($isOnlinePayment) {
            $onlineEnabled = filter_var(SystemSetting::get('online_payments_enabled', '0'), FILTER_VALIDATE_BOOLEAN);

            if (!$onlineEnabled) {
                return back()->withErrors([
                    'payment_method' => 'Płatności online są obecnie wyłączone w tym lokalu. Wybierz płatność przy odbiorze.'
                ]);
            }

            $validated['payment_method'] = 'payu';
        }

        $order = $createOrderAction->execute($validated);

        if (!$isOnlinePayment) {
            if (class_exists('\App\Events\OrderPlaced')) {
                broadcast(new OrderPlaced($order))->toOthers();
            }
        }

        if (empty($order->tracking_token)) {
            $order->update([
                'tracking_token' => Str::random(32)
            ]);
        }

        // Zamówienia nabite na kasie POS przez kelnera pozostają na ekranie kasy
        if ($isPosOrder) {
            return redirect()
                ->route('pos.index')
                ->with('success', "Zamówienie #{$order->id} zostało wysłane na kuchnię (KDS).");
        }

        // Przekierowanie klienta do bramki płatności PayU
        if ($isOnlinePayment) {
            try {
                if ($order->payment_method !== 'payu') {
                    $order->update(['payment_method' => 'payu']);
                }

                $gateway = PaymentFactory::make('payu');
                $redirectUrl = $gateway->purchase($order);

                if (str_starts_with($redirectUrl, 'http') && !str_contains($redirectUrl, request()->getHost())) {
                    return Inertia::location($redirectUrl);
                }

                return redirect($redirectUrl);
            } catch (\Throwable $e) {
                Log::error("Błąd inicjalizacji płatności PayU dla zamówienia #{$order->id}: " . $e->getMessage());

                return back()->withErrors([
                    'payment_method' => 'Nie udało się połączyć z bramką płatności PayU. Spróbuj ponownie za chwilę lub wybierz płatność przy odbiorze.'
                ]);
            }
        }

        return redirect()->route('order.status', ['token' => $order->tracking_token]);
    }

    /**
     * Aktualizacja statusu zamówienia przez kucharza na monitorze KDS, dostawcę lub managera.
     */
    public function updateStatus(Request $request, Order $order, LoyaltyService $loyaltyService, PyszneMenuService $pyszneService)
    {
        $validated = $request->validate([
            'status' => 'required|string'
        ]);

        $oldStatus = $order->status;
        $requestedStatus = $validated['status'];

        if (in_array($requestedStatus, ['wydane', 'w_dostawie', 'odbierz_z_kuchni'], true)) {
            if ($order->type === 'dostawa') {
                $newStatus = 'w_dostawie';
            } else {
                $newStatus = 'zrealizowane';
            }
        } else {
            $newStatus = $requestedStatus;
        }

        $order->update([
            'status' => $newStatus
        ]);

        event(new OrderStatusUpdated($order));

        if ($order->source === 'pyszne') {
            $pyszneService->updateOrderStatus($order->id, $newStatus);
        }

        $rawFeatures = tenant()?->enabled_features ?? [];
        $features = is_string($rawFeatures) ? (json_decode($rawFeatures, true) ?? []) : (array) $rawFeatures;
        $bomAlreadyDeducted = in_array('inventory_bom', $features, true);

        if (!$bomAlreadyDeducted && in_array($newStatus, ['gotowe', 'w_dostawie', 'wydane', 'zrealizowane'], true) && !in_array($oldStatus, ['gotowe', 'w_dostawie', 'wydane', 'zrealizowane'], true)) {
            $this->deductStockForOrder($order);
        }

        if (in_array($newStatus, ['gotowe', 'w_dostawie', 'dostarczone', 'wydane', 'zrealizowane'], true) && !in_array($oldStatus, ['gotowe', 'w_dostawie', 'dostarczone', 'wydane', 'zrealizowane'], true)) {
            try {
                $loyaltyService->addPointsForOrder($order);
            } catch (\Exception $e) {
                Log::error("Błąd naliczania punktów lojalnościowych dla zamówienia #{$order->id}: " . $e->getMessage());
            }
        }

        if (class_exists('\App\Events\OrderPlaced')) {
            broadcast(new OrderPlaced($order))->toOthers();
        }

        return redirect()->back()->with('success', 'Status zaktualizowany.');
    }

    /**
     * Zapisuje recepturę (BOM) dla konkretnego wariantu produktu.
     */
    public function saveRecipe(Request $request, $variantId)
    {
        $request->validate([
            'ingredients' => 'required|array',
            'ingredients.*.id' => 'required|exists:ingredients,id',
            'ingredients.*.quantity' => 'nullable|numeric|min:0.001',
            'ingredients.*.amount_needed' => 'nullable|numeric|min:0.001',
        ]);

        $variant = ProductVariant::findOrFail($variantId);

        $syncData = [];
        foreach ($request->input('ingredients') as $ing) {
            $amount = $ing['amount_needed'] ?? $ing['quantity'] ?? 0;
            $syncData[$ing['id']] = ['amount_needed' => $amount];
        }

        $variant->ingredients()->sync($syncData);

        return redirect()->back()->with('success', 'Receptura dla wariantu została zapisana!');
    }

    /**
     * Wewnętrzna metoda ściągająca surowce ze stanu (BOM).
     */
    public function deductStockForOrder(Order $order): void
    {
        $order->load(['items.variant.ingredients', 'items.modifiers']);

        foreach ($order->items as $item) {
            $variant = $item->variant;
            if (!$variant) {
                continue;
            }

            foreach ($variant->ingredients as $ingredient) {
                $recipeQty = $ingredient->pivot->amount_needed;

                $isRemoved = $item->modifiers
                    ->where('ingredient_id', $ingredient->id)
                    ->where('action', 'REMOVE')
                    ->isNotEmpty();

                if ($isRemoved) {
                    continue;
                }

                $totalDeduction = $recipeQty * $item->quantity;
                $ingredient->decrement('stock_local', $totalDeduction);
            }

            $addModifiers = $item->modifiers->where('action', 'ADD');
            foreach ($addModifiers as $modifier) {
                $extraIngredient = Ingredient::find($modifier->ingredient_id);
                if ($extraIngredient) {
                    $extraQty = $modifier->quantity ?? $modifier->amount ?? 0.05;
                    $totalExtraDeduction = $extraQty * $item->quantity;
                    $extraIngredient->decrement('stock_local', $totalExtraDeduction);
                }
            }
        }
    }

    /**
     * Widok wydruku bonu kuchennego / rachunku dla kierowcy (drukarka termiczna 80mm).
     */
    public function printReceipt(Order $order)
    {
        $order->load([
            'items.variant.product',
            'items.modifiers.ingredient',
            'deliveryZone',
            'location'
        ]);

        return Inertia::render('Erp/PrintReceipt', [
            'order'             => $order,
            'restaurantName'    => SystemSetting::get('restaurant_name', 'Ingastro Lokal'),
            'restaurantAddress' => SystemSetting::get('restaurant_address', ''),
            'restaurantPhone'   => SystemSetting::get('restaurant_phone', ''),
            'restaurantNip'     => SystemSetting::get('restaurant_nip', ''),
        ]);
    }
}