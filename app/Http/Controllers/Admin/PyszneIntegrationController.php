<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\PyszneIntegration;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\PyszneMenuService;
use Illuminate\Support\Facades\Log;

class PyszneIntegrationController extends Controller
{
    public function index()
    {
        $integration = PyszneIntegration::first() ?? new PyszneIntegration();

        return Inertia::render('Central/Admin/Integrations/Pyszne', [
            'integration' => $integration,
        ]);
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'restaurant_id'      => 'required|string',
            'api_key'            => 'required|string',
            'api_secret'         => 'nullable|string',
            'is_active'          => 'boolean',
            'auto_accept_orders' => 'boolean',
        ]);

        $integration = PyszneIntegration::firstOrCreate([]);
        $integration->update($validated);

        return redirect()->back()->with('success', 'Ustawienia Pyszne.pl zostały zapisane.');
    }

    /**
     * Wypycha menu do Pyszne.pl lub rejestruje symulację (gdy brak produkcyjnych kluczy/URL).
     */
    public function pushMenu(PyszneMenuService $menuService)
    {
        $integration = PyszneIntegration::first();

        // Jeśli brak kluczy API – wykonajmy bezpieczną symulację (Simulated Push)
        if (!$integration || !$integration->api_key || !$integration->is_active) {
            if ($integration) {
                $integration->update([
                    'last_menu_synced_at' => now(),
                    'last_sync_status'    => 'simulated',
                ]);
            }
            return redirect()->back()->with('success', 'Menu zostało wygenerowane i przeanalizowane w trybie symulacji (simulated).');
        }

        $success = $menuService->pushMenuToPyszne($integration->api_key, $integration->restaurant_id);

        if ($success) {
            $integration->update([
                'last_menu_synced_at' => now(),
                'last_sync_status'    => 'success',
            ]);
            return redirect()->back()->with('success', 'Menu zostało pomyślnie wysłane do Pyszne.pl!');
        }

        $integration->update(['last_sync_status' => 'error']);
        return redirect()->back()->with('error', 'Wystąpił błąd podczas wysyłania menu do Pyszne.pl.');
    }

    /**
     * Zwraca podgląd struktury JSON karty dań gotowej do wysyłki do Pyszne.pl.
     */
    public function previewJson(PyszneMenuService $menuService)
    {
        try {
            $menuData = $menuService->buildMenuStructure();

            return response()->json([
                'status' => 'success',
                'json'   => json_encode($menuData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
            ]);
        } catch (\Throwable $e) {
            Log::error('Błąd generowania podglądu JSON dla Pyszne.pl: ' . $e->getMessage(), [
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json([
                'status'  => 'error',
                'message' => $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')'
            ], 500);
        }
    }

    /**
     * Odbiera natychmiastowe powiadomienie (Webhook PUSH) o nowym zamówieniu z Pyszne.pl
     */
    public function webhook(Request $request)
    {
        Log::info('Odebrano Webhook z Pyszne.pl:', $request->all());

        $payload = $request->all();

        $integration = PyszneIntegration::first();
        if (!$integration || !$integration->is_active || !$integration->auto_accept_orders) {
            return response()->json([
                'status'  => 'ignored', 
                'message' => 'Integracja Pyszne.pl jest wyłączona lub automatyczna akceptacja jest nieaktywna'
            ], 200);
        }

        try {
            $order = Order::create([
                'source'           => 'pyszne',
                'type'             => $payload['delivery_type'] ?? 'dostawa',
                'status'           => 'nowe',
                'payment_status'   => 'opłacone',
                'payment_method'   => 'Pyszne.pl Online',
                'total_price'      => $payload['total_price'] ?? 0,
                'customer_name'    => $payload['customer']['name'] ?? 'Klient Pyszne.pl',
                'customer_phone'   => $payload['customer']['phone'] ?? '',
                'delivery_address' => $payload['customer']['address'] ?? '',
                'notes'            => $payload['notes'] ?? 'Zamówienie złożone przez Pyszne.pl',
            ]);

            if (isset($payload['items']) && is_array($payload['items'])) {
                foreach ($payload['items'] as $item) {
                    OrderItem::create([
                        'order_id'           => $order->id,
                        'product_variant_id' => $item['variant_id'] ?? null,
                        'quantity'           => $item['quantity'] ?? 1,
                        'price'              => $item['price'] ?? 0,
                        'notes'              => $item['notes'] ?? null,
                    ]);
                }
            }

            return response()->json([
                'status'   => 'success',
                'order_id' => $order->id
            ], 200);

        } catch (\Exception $e) {
            Log::error('Błąd tworzenia zamówienia z Pyszne.pl: ' . $e->getMessage());
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 500);
        }
    }
}