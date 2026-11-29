<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Category;
use Illuminate\Support\Facades\Log;

class PyszneMenuService
{
    /**
     * Alias metody budującej strukturę menu (dla podglądu JSON)
     */
    public function buildMenuStructure(): array
    {
        return $this->buildMenuPayload();
    }

    /**
     * Buduje strukturę JSON gotową do wysłania do Pyszne.pl API
     */
    public function buildMenuPayload(): array
    {
        $menuData = [
            'currency'   => 'PLN',
            'categories' => []
        ];

        try {
            $categories = Category::all();

            // Sprawdzamy relacje istniejące w modelu Product
            $productModel = new Product();
            $relations = [];
            
            if (method_exists($productModel, 'variants')) {
                $relations[] = 'variants';
            }
            if (method_exists($productModel, 'category')) {
                $relations[] = 'category';
            }

            $products = !empty($relations) 
                ? Product::with($relations)->get() 
                : Product::all();

            $groupedProducts = $products->groupBy('category_id');

            foreach ($categories as $category) {
                $categoryProducts = $groupedProducts->get($category->id, collect([]));

                $productsList = [];

                foreach ($categoryProducts as $product) {
                    // Pomijamy nieaktywne produkty (jeśli pole is_active występuje w bazie)
                    if (isset($product->is_active) && !$product->is_active) {
                        continue;
                    }

                    $variantsData = [];
                    $variantsCollection = method_exists($product, 'variants') && $product->relationLoaded('variants')
                        ? $product->variants
                        : (method_exists($product, 'variants') ? $product->variants()->get() : collect([]));

                    foreach ($variantsCollection as $variant) {
                        $variantsData[] = [
                            'id'     => (string) $variant->id,
                            'name'   => $variant->size_name ?? $variant->name ?? 'Domyślny',
                            'price'  => (float) ($variant->price ?? 0),
                            'sku'    => $variant->sku ?? ('VAR-' . $variant->id),
                        ];
                    }

                    $firstVariantPrice = count($variantsData) > 0 ? $variantsData[0]['price'] : 0;

                    $productsList[] = [
                        'id'          => (string) $product->id,
                        'name'        => $product->name,
                        'description' => $product->description ?? '',
                        'price'       => (float) ($product->price ?? $firstVariantPrice),
                        'variants'    => $variantsData,
                    ];
                }

                $menuData['categories'][] = [
                    'id'       => (string) $category->id,
                    'name'     => $category->name,
                    'products' => $productsList,
                ];
            }

        } catch (\Throwable $e) {
            Log::error('Błąd generowania struktury PyszneMenuService: ' . $e->getMessage());
            
            return [
                'error'   => 'Błąd generowania menu',
                'message' => $e->getMessage(),
            ];
        }

        return $menuData;
    }

    /**
     * Wysyła wygenerowany payload do API Pyszne.pl
     */
    public function pushMenuToPyszne(string $apiKey, string $restaurantId): bool
    {
        $payload = $this->buildMenuPayload();

        // Przykład produkcyjnego zapytania HTTP do API Pyszne.pl
        /*
        $response = \Illuminate\Support\Facades\Http::withHeaders([
            'Authorization' => 'Bearer ' . $apiKey,
            'Content-Type'  => 'application/json',
        ])->post("https://api.pyszne.pl/v1/restaurants/{$restaurantId}/menu", $payload);

        return $response->successful();
        */

        return true; // Symulacja udanego eksportu na czas testów
    }

    /**
     * Wysyła aktualizację statusu zamówienia do API Pyszne.pl
     */
    public function updateOrderStatus(string $orderId, string $internalStatus): bool
    {
        $integration = \App\Models\PyszneIntegration::first();
        if (!$integration || !$integration->api_key) {
            return false;
        }

        // Mapowanie naszych wewnętrznych statusów na statusy akceptowane przez API dostawców (Hubrise / Takeaway API)
        $pyszneStatus = match ($internalStatus) {
            'w_przygotowaniu' => 'accepted', // Kucharz kliknął "Rozpocznij pracę"
            'gotowe'          => 'ready',    // Kucharz kliknął "Oznacz jako gotowe"
            'wydane'          => 'dispatched', // Zamówienie opuściło kuchnię / wydane kurierowi
            default           => null,
        };

        if (!$pyszneStatus) return false;

        try {
            // Symulacja wysyłki do API (odkomentuj w produkcji)
            /*
            $response = \Illuminate\Support\Facades\Http::withHeaders([
                'Authorization' => 'Bearer ' . $integration->api_key,
                'Content-Type'  => 'application/json',
            ])->post("https://api.pyszne.pl/v1/orders/{$orderId}/status", [
                'status' => $pyszneStatus
            ]);
            
            return $response->successful();
            */
            
            \Illuminate\Support\Facades\Log::info("Symulacja: Wysłano status [{$pyszneStatus}] dla zamówienia #{$orderId} do Pyszne.pl");
            return true;

        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error("Błąd aktualizacji statusu w Pyszne.pl: " . $e->getMessage());
            return false;
        }
    }
}