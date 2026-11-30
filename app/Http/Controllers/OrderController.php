<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Product;
use App\Models\Ingredient;
use App\Models\ProductVariant;
use App\Models\SystemSetting;
use App\Actions\CreateOrderAction;
use App\Events\OrderPlaced;
use App\Events\OrderStatusUpdated;
use App\Services\Payment\PaymentFactory;
use App\Services\LoyaltyService;
use App\Services\PyszneMenuService; // 👈 Import serwisu Pyszne.pl
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Inertia\Inertia;

class OrderController extends Controller
{
    /**
     * Wyświetla panel kasy dotykowej POS dla kelnera.
     */
    public function pos()
    {
        $products = Product::with('variants')->where('is_active', true)->orderBy('category')->get();
        $ingredients = Ingredient::orderBy('name', 'asc')->get();

        return Inertia::render('Waiter/POS', [
            'products' => $products,
            'ingredients' => $ingredients
        ]);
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
            SystemSetting::where('key', 'ecommerce_paused_until')->delete();
            Cache::flush();

            return redirect()->back()->with('success', 'Zamówienia online zostały wznowione.');
        }

        $until = match ($validated['duration']) {
            '30'  => now()->addMinutes(30),
            '60'  => now()->addMinutes(60),
            '120' => now()->addMinutes(120),
            'eod' => now()->endOfDay(),
        };

        SystemSetting::updateOrCreate(
            ['key' => 'ecommerce_paused_until'],
            ['value' => $until->toDateTimeString()]
        );
        Cache::flush();

        return redirect()->back()->with('success', 'Zamawianie online wstrzymane do godz. ' . $until->format('H:i') . '.');
    }

    /**
     * Składanie nowego zamówienia (Obsługuje POS kelnera oraz koszyk E-commerce WWW).
     */
    public function store(Request $request, CreateOrderAction $createOrderAction)
    {
        $validated = $request->validate([
            'type' => 'required|in:lokal,wynos,dostawa',
            'payment_method' => 'nullable|in:gotówka,karta,online,blik,payu',
            'table_number' => 'nullable|integer',
            'delivery_address' => 'nullable|string|max:500',
            'items' => 'required|array|min:1',
            'items.*.product_variant_id' => 'required|exists:product_variants,id',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.modifiers' => 'nullable|array',
            'items.*.modifiers.*.ingredient_id' => 'required|exists:ingredients,id',
            'items.*.modifiers.*.action' => 'required|in:ADD,REMOVE',
        ]);

        $order = $createOrderAction->execute($validated);

        $onlineMethods = ['online', 'blik', 'payu'];

        if (!in_array($request->input('payment_method'), $onlineMethods)) {
            if (class_exists('\App\Events\OrderPlaced')) {
                broadcast(new OrderPlaced($order))->toOthers();
            }
        }

        if (in_array($request->input('payment_method'), $onlineMethods)) {
            $gateway = PaymentFactory::make($request->input('payment_method'));
            $redirectUrl = $gateway->purchase($order);

            if (str_starts_with($redirectUrl, 'http') && !str_contains($redirectUrl, request()->getHost())) {
                return Inertia::location($redirectUrl);
            }

            return redirect($redirectUrl);
        }

        if (empty($order->tracking_token)) {
            $order->update([
                'tracking_token' => Str::random(32)
            ]);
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

        // 🎯 OBSŁUGA PRZEPŁYWU KDS I DOSTAWY:
        if (in_array($requestedStatus, ['wydane', 'w_dostawie', 'odbierz_z_kuchni'])) {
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

        // 🚀 DWUKIERUNKOWA SYNCHRONIZACJA Z PYSZNE.PL
        if ($order->source === 'pyszne') {
            $pyszneService->updateOrderStatus($order->id, $newStatus);
        }

        // 📦 AUTOMATYKA BOM: Zdejmij surowce z Magazynu Lokalnego
        if (in_array($newStatus, ['gotowe', 'w_dostawie', 'wydane', 'zrealizowane']) && !in_array($oldStatus, ['gotowe', 'w_dostawie', 'wydane', 'zrealizowane'])) {
            $this->deductStockForOrder($order);
        }

        // 🎁 AUTOMATYKA PROGRAMU LOJALNOŚCIOWEGO
        if (in_array($newStatus, ['gotowe', 'w_dostawie', 'dostarczone', 'wydane', 'zrealizowane']) && !in_array($oldStatus, ['gotowe', 'w_dostawie', 'dostarczone', 'wydane', 'zrealizowane'])) {
            try {
                $loyaltyService->addPointsForOrder($order);
            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::error("Błąd naliczania punktów lojalnościowych dla zamówienia #{$order->id}: " . $e->getMessage());
            }
        }

        if (class_exists('\App\Events\OrderPlaced')) {
            broadcast(new OrderPlaced($order))->toOthers();
        }

        return redirect()->back()->with('success', "Status zaktualizowany.");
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
            if (!$variant) continue;

            // 1. Analiza bazowej receptury
            foreach ($variant->ingredients as $ingredient) {
                $recipeQty = $ingredient->pivot->amount_needed;

                $isRemoved = $item->modifiers
                    ->where('ingredient_id', $ingredient->id)
                    ->where('action', 'REMOVE')
                    ->isNotEmpty();

                if ($isRemoved) continue; 

                $totalDeduction = $recipeQty * $item->quantity;
                $ingredient->decrement('stock_local', $totalDeduction);
            }

            // 2. Modyfikatory "DODATKOWO"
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
}