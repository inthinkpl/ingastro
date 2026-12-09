<?php

namespace App\Actions;

use App\Events\OrderPlaced;
use App\Jobs\PrintKitchenTicketJob;
use App\Jobs\ProcessOrderJob;
use App\Models\DiscountCode;
use App\Models\Ingredient;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductOption;
use App\Models\ProductVariant;
use App\Models\SystemSetting;
use App\Services\Delivery\GeocodingService;
use App\Services\Delivery\RouteOptimizationService;
use App\Services\LoyaltyService;
use App\Services\PromotionService;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreateOrderAction
{
    /**
     * Sprawdza, czy tenant ma aktywny moduł magazynu i receptur BOM.
     */
    private function hasBomModule(): bool
    {
        $rawFeatures = tenant()?->enabled_features ?? [];
        $features = is_string($rawFeatures) ? (json_decode($rawFeatures, true) ?? []) : (array) $rawFeatures;

        return in_array('inventory_bom', $features, true);
    }

    /**
     * Sprawdza, czy tenant ma aktywny moduł programu lojalnościowego.
     */
    private function hasLoyaltyModule(): bool
    {
        $rawFeatures = tenant()?->enabled_features ?? [];
        $features = is_string($rawFeatures) ? (json_decode($rawFeatures, true) ?? []) : (array) $rawFeatures;

        return in_array('loyalty', $features, true);
    }

    /**
     * Waliduje wymagane grupy opcji dla produktu (np. Mięso, Sos) i zwraca snapshot oraz łączną dopłatę.
     *
     * @return array{snapshot: array, extra_price: float}
     */
    private function resolveSelectedOptions(ProductVariant $variant, array $selectedOptionIds): array
    {
        $product = $variant->product;
        if (!$product) {
            return ['snapshot' => [], 'extra_price' => 0.00];
        }

        $product->loadMissing('activeOptionGroups.activeOptions');
        $groups = $product->activeOptionGroups;

        if ($groups->isEmpty()) {
            return ['snapshot' => [], 'extra_price' => 0.00];
        }

        $selectedIds = collect($selectedOptionIds)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $snapshot = [];
        $extraPrice = 0.00;

        foreach ($groups as $group) {
            $validOptions = $group->activeOptions->keyBy('id');
            $chosenInGroup = $selectedIds
                ->filter(fn ($id) => $validOptions->has($id))
                ->map(fn ($id) => $validOptions->get($id))
                ->values();

            $count = $chosenInGroup->count();
            $minRequired = $group->is_required ? max(1, (int) $group->min_selections) : 0;

            if ($count < $minRequired) {
                throw ValidationException::withMessages([
                    'items' => "Produkt \"{$product->name}\" wymaga wyboru opcji z grupy: {$group->name}.",
                ]);
            }

            if ($group->selection_type === 'single' && $count > 1) {
                throw ValidationException::withMessages([
                    'items' => "W grupie \"{$group->name}\" dla produktu \"{$product->name}\" można wybrać tylko jedną opcję.",
                ]);
            }

            if ($group->max_selections !== null && $count > (int) $group->max_selections) {
                throw ValidationException::withMessages([
                    'items' => "W grupie \"{$group->name}\" dla produktu \"{$product->name}\" można wybrać maksymalnie {$group->max_selections} opcji.",
                ]);
            }

            foreach ($chosenInGroup as $option) {
                /** @var ProductOption $option */
                $optPrice = (float) $option->price_modifier;
                $extraPrice += $optPrice;

                $snapshot[] = [
                    'group_id'   => $group->id,
                    'group_name' => $group->name,
                    'option_id'  => $option->id,
                    'name'       => $option->name,
                    'price'      => round($optPrice, 2),
                ];
            }
        }

        return [
            'snapshot'    => $snapshot,
            'extra_price' => round($extraPrice, 2),
        ];
    }

    /**
     * Wykonuje pełny potok zapisu zamówienia oraz aktualizacji magazynu, promocji i programu lojalnościowego.
     */
    public function execute(array $data): Order
    {
        return DB::transaction(function () use ($data) {

            $onlineMethods = ['online', 'blik', 'payu'];
            $isOnlinePayment = in_array($data['payment_method'] ?? 'gotówka', $onlineMethods, true);

            $initialStatus = $isOnlinePayment ? 'oczekuje na płatność' : 'nowe';
            $bomActive = $this->hasBomModule();
            $packagingCost = in_array($data['type'], ['wynos', 'dostawa'], true)
                && filter_var(SystemSetting::get('packaging_fee_enabled', '0'), FILTER_VALIDATE_BOOLEAN)
                    ? round((float) SystemSetting::get('packaging_fee_amount', 0), 2)
                    : 0.00;

            // 1. Tworzymy zamówienie w bazie wraz z uwagami i numerem NIP
            $order = Order::create([
                'tracking_token'   => Str::random(32),
                'user_id'          => $data['user_id'] ?? null,
                'phone'            => $data['phone'] ?? null,
                'type'             => $data['type'],
                'location_id'      => $data['location_id'] ?? null,
                'table_number'     => $data['table_number'] ?? null,
                'status'           => $initialStatus,
                'payment_method'   => $data['payment_method'] ?? 'gotówka',
                'payment_status'   => $data['payment_status'] ?? 'nieopłacone',
                'is_fiscalized'    => false,
                'fiscal_status'    => 'pending',
                'delivery_address' => $data['delivery_address'] ?? null,
                'delivery_zone_id' => $data['delivery_zone_id'] ?? null,
                'source'           => $data['source'] ?? ($data['type'] === 'lokal' && !auth()->check() ? 'qr_table' : null),
                'notes'            => $data['notes'] ?? null,
                'nip'              => !empty($data['nip']) ? preg_replace('/[^0-9A-Za-z]/', '', $data['nip']) : null,
                'packaging_cost'   => $packagingCost,
                'total_price'      => 0.00,
            ]);

            $totalPrice = 0.00;
            $itemsForPromo = [];

            // 2. Przetwarzamy pozycje z koszyka wraz ze snapshotem VAT, PTU, wymaganymi opcjami i składnikami EXTRA
            foreach ($data['items'] as $itemData) {
                $variant = ProductVariant::with(['ingredients', 'product.activeOptionGroups.activeOptions'])
                    ->findOrFail($itemData['product_variant_id']);

                $rawSelectedOptions = $itemData['selected_options'] ?? $itemData['option_ids'] ?? [];
                $selectedOptionIds = collect($rawSelectedOptions)->map(function ($entry) {
                    return is_array($entry) ? ($entry['option_id'] ?? $entry['id'] ?? null) : $entry;
                })->filter()->values()->all();

                $optionsResult = $this->resolveSelectedOptions($variant, $selectedOptionIds);

                $modifiers = $bomActive ? ($itemData['modifiers'] ?? []) : [];

                $extrasUnitPrice = 0.00;
                if ($bomActive && !empty($modifiers)) {
                    $addIngredientIds = collect($modifiers)
                        ->where('action', 'ADD')
                        ->pluck('ingredient_id')
                        ->filter()
                        ->values()
                        ->all();

                    if (!empty($addIngredientIds)) {
                        $extraPricesMap = Ingredient::whereIn('id', $addIngredientIds)
                            ->pluck('extra_price', 'id');

                        foreach ($addIngredientIds as $ingId) {
                            $extrasUnitPrice += (float) ($extraPricesMap[$ingId] ?? 0.00);
                        }
                    }
                }

                $unitPrice = round((float) $variant->price + $optionsResult['extra_price'] + $extrasUnitPrice, 2);
                $subtotal = round($unitPrice * $itemData['quantity'], 2);
                $totalPrice += $subtotal;

                $vatRate = (float) ($variant->product?->vat_rate ?? 8.00);
                $fiscalPtu = $variant->product?->fiscal_ptu ?? 'B';

                $orderItem = $order->items()->create([
                    'product_variant_id' => $variant->id,
                    'quantity'           => $itemData['quantity'],
                    'subtotal'           => $subtotal,
                    'vat_rate'           => $vatRate,
                    'fiscal_ptu'         => $fiscalPtu,
                    'selected_options'   => !empty($optionsResult['snapshot']) ? $optionsResult['snapshot'] : null,
                ]);

                $itemsForPromo[] = [
                    'product_variant_id' => $variant->id,
                    'quantity'           => $itemData['quantity'],
                    'price'              => $unitPrice,
                ];

                if ($bomActive) {
                    $this->processInventory($variant, $itemData['quantity'], $modifiers, $orderItem, $data);
                }
            }

            // 3. SILNIK AUTOMATYCZNYCH PROMOCJI (PromotionService)
            $promoService = new PromotionService();
            $promoResult = $promoService->calculatePromotions($itemsForPromo);
            $automaticDiscount = (float) ($promoResult['discount_amount'] ?? 0.00);

            if (!empty($promoResult['free_items'])) {
                foreach ($promoResult['free_items'] as $freeItem) {
                    $freeVariant = ProductVariant::with('product')->find($freeItem['product_variant_id']);

                    $order->items()->create([
                        'product_variant_id' => $freeItem['product_variant_id'],
                        'quantity'           => $freeItem['quantity'],
                        'subtotal'           => 0.00,
                        'vat_rate'           => (float) ($freeVariant?->product?->vat_rate ?? 8.00),
                        'fiscal_ptu'         => $freeVariant?->product?->fiscal_ptu ?? 'B',
                    ]);
                }
            }

            // 4. Obsługa ręcznych kodów rabatowych
            $discountAmount = 0.00;

            if (!empty($data['discount_code'])) {
                $code = strtoupper(trim($data['discount_code']));
                $discount = DiscountCode::where('code', $code)
                    ->where('is_active', true)
                    ->first();

                if ($discount && ($totalPrice >= $discount->min_order_amount)) {
                    if (!$discount->expires_at || $discount->expires_at->isFuture()) {
                        $discountAmount = $discount->calculateDiscount($totalPrice);
                        $discount->increment('times_used');
                    }
                }
            }

            $totalDiscount = $automaticDiscount + $discountAmount;
            $remainingAfterPromos = max(0.00, $totalPrice - $totalDiscount);

            // 5. PROGRAM LOJALNOŚCIOWY – WERYFIKACJA KODU OTP Z CACHE I ODJĘCIE PUNKTÓW
            $loyaltyDiscount = 0.00;
            if ($this->hasLoyaltyModule() && !empty($data['phone'])) {
                $loyaltyService = app(LoyaltyService::class);
                $loyaltyService->getOrCreateCustomer(
                    $data['phone'],
                    $data['customer_name'] ?? null,
                    $data['customer_email'] ?? null
                );

                if ((float) ($data['loyalty_discount'] ?? 0) > 0 && $remainingAfterPromos > 0) {
                    $loyaltyDiscount = $loyaltyService->redeemVerifiedDiscount(
                        $data['phone'],
                        $order,
                        $remainingAfterPromos
                    );
                }
            }

            $finalPrice = max(0.00, $remainingAfterPromos - $loyaltyDiscount);

            $order->update([
                'discount_amount'  => $totalDiscount,
                'loyalty_discount' => $loyaltyDiscount,
                'total_price'      => round($finalPrice + $packagingCost, 2),
            ]);

            // 6. OBSŁUGA DOSTAWY, GEOLOKALIZACJI I KIEROWCY
            if ($order->type === 'dostawa' && !empty($order->delivery_address)) {
                $geocoder = new GeocodingService();
                $coords = $geocoder->geocodeAddress($order->delivery_address);

                if ($coords) {
                    $order->update([
                        'lat' => $coords['lat'],
                        'lng' => $coords['lng'],
                    ]);
                }

                $routeService = new RouteOptimizationService();
                $routeService->assignZoneAndDriver($order);

                if ($order->driver_id) {
                    $routeService->optimizeDriverRoute($order->driver_id);
                }
            }

            // 7. URUCHOMIENIE PROCESÓW PO ZATWIERDZENIU TRANSAKCJI (KDS / Drukarki / Redisa)
            if (!$isOnlinePayment) {
                DB::afterCommit(function () use ($order) {
                    try {
                        event(new OrderPlaced($order));
                    } catch (\Throwable $e) {
                        Log::warning("Błąd broadcastu OrderPlaced dla zamówienia #{$order->id}: " . $e->getMessage());
                    }

                    ProcessOrderJob::dispatch($order);
                    PrintKitchenTicketJob::dispatch($order);
                });
            }

            return $order;
        });
    }

    /**
     * Obsługa Silnika Receptur i Blokad Pesymistycznych
     */
    private function processInventory(ProductVariant $variant, int $quantity, array $modifiers, OrderItem $orderItem, array $orderData = []): void
    {
        $excludedIngredientIds = [];
        foreach ($modifiers as $mod) {
            if ($mod['action'] === 'REMOVE') {
                $excludedIngredientIds[] = $mod['ingredient_id'];

                $orderItem->modifiers()->create([
                    'ingredient_id' => $mod['ingredient_id'],
                    'action'        => 'REMOVE',
                ]);
            }
        }

        foreach ($variant->ingredients as $ingredient) {
            if (in_array($ingredient->id, $excludedIngredientIds, true)) {
                continue;
            }

            $lockedIngredient = Ingredient::where('id', $ingredient->id)
                ->lockForUpdate()
                ->first();

            if (!$lockedIngredient) {
                continue;
            }

            $amountNeeded = $ingredient->pivot->amount_needed * $quantity;
            $currentStock = $lockedIngredient->stock_local;

            if ($currentStock < $amountNeeded) {
                $isEcommerce = ($orderData['source'] ?? '') === 'ecommerce'
                    || ($orderData['type'] ?? '') === 'dostawa'
                    || request()->input('type') === 'dostawa'
                    || request()->routeIs('api.*');

                $isForcedByWaiter = request()->input('ignore_stock') === true
                    || ($orderData['ignore_stock'] ?? false) === true;

                if ($isEcommerce || $isForcedByWaiter) {
                    $lockedIngredient->update(['stock_local' => 0]);
                } else {
                    throw ValidationException::withMessages([
                        'missing_ingredient' => $lockedIngredient->name,
                    ]);
                }
            } else {
                $lockedIngredient->decrement('stock_local', $amountNeeded);
            }
        }

        foreach ($modifiers as $mod) {
            if ($mod['action'] === 'ADD') {
                $lockedIngredient = Ingredient::where('id', $mod['ingredient_id'])
                    ->lockForUpdate()
                    ->first();

                if (!$lockedIngredient) {
                    continue;
                }

                $extraAmount = 0.05 * $quantity;

                $isEcommerce = ($orderData['source'] ?? '') === 'ecommerce'
                    || ($orderData['type'] ?? '') === 'dostawa'
                    || request()->input('type') === 'dostawa'
                    || request()->routeIs('api.*');

                $isForcedByWaiter = request()->input('ignore_stock') === true
                    || ($orderData['ignore_stock'] ?? false) === true;

                if ($lockedIngredient->stock_local < $extraAmount) {
                    if ($isEcommerce || $isForcedByWaiter) {
                        $lockedIngredient->update(['stock_local' => 0]);
                    } else {
                        throw new Exception("Brak surowca na dodatek EXTRA: {$lockedIngredient->name}. Wycofuję zamówienie.");
                    }
                } else {
                    $lockedIngredient->decrement('stock_local', $extraAmount);
                }

                $orderItem->modifiers()->create([
                    'ingredient_id' => $mod['ingredient_id'],
                    'action'        => 'ADD',
                ]);
            }
        }
    }
}