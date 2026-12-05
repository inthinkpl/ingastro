<?php

namespace App\Services\Fiscal;

use App\Models\Order;
use App\Models\SystemSetting;

class FiscalPayloadBuilder
{
    public function build(Order $order): array
    {
        $order->loadMissing([
            'items.variant.product',
            'items.modifiers.ingredient',
        ]);

        $protocol = SystemSetting::get('fiscal_printer_protocol', 'posnet');
        $lines = [];

        foreach ($order->items as $item) {
            $productName = $item->variant?->product?->name ?? 'Pozycja';
            $sizeName = $item->variant?->size_name;

            $optionNames = collect($item->selected_options ?? [])
                ->pluck('name')
                ->filter()
                ->implode(', ');

            $fullName = $productName;
            if ($sizeName) {
                $fullName .= " ({$sizeName})";
            }
            if ($optionNames !== '') {
                $fullName .= " [{$optionNames}]";
            }

            $qty = max(1, (int) $item->quantity);
            $lineGross = round((float) $item->subtotal, 2);
            $unitGross = round($lineGross / $qty, 2);
            $vatRate = (float) ($item->vat_rate ?? $item->variant?->product?->vat_rate ?? 8.00);

            $lines[] = [
                'name'       => mb_substr($fullName, 0, 40),
                'full_name'  => $fullName,
                'quantity'   => $qty,
                'unit_price' => $unitGross,
                'total'      => $lineGross,
                'vat_rate'   => $vatRate,
                'ptu'        => $item->fiscal_ptu ?: $this->mapVatToPtu($vatRate),
            ];
        }

        if ((float) ($order->delivery_cost ?? 0) > 0) {
            $deliveryGross = round((float) $order->delivery_cost, 2);
            $lines[] = [
                'name'       => 'Dostawa',
                'full_name'  => 'Koszt dostawy',
                'quantity'   => 1,
                'unit_price' => $deliveryGross,
                'total'      => $deliveryGross,
                'vat_rate'   => 23.00,
                'ptu'        => 'A',
            ];
        }

        if ((float) ($order->packaging_cost ?? 0) > 0) {
            $packagingGross = round((float) $order->packaging_cost, 2);
            $lines[] = [
                'name'       => 'Opakowanie',
                'full_name'  => 'Opłata za opakowanie',
                'quantity'   => 1,
                'unit_price' => $packagingGross,
                'total'      => $packagingGross,
                'vat_rate'   => 23.00,
                'ptu'        => 'A',
            ];
        }

        return [
            'protocol'       => $protocol,
            'order_id'       => $order->id,
            'print_url'      => route('order.printReceipt', $order->id),
            'buyer_nip'      => $order->nip ?: null,
            'payment_method' => $this->mapPaymentMethod($order->payment_method),
            'discount'       => round((float) (($order->discount_amount ?? 0) + ($order->loyalty_discount ?? 0)), 2),
            'total_gross'    => round((float) ($order->total_price ?? 0), 2),
            'currency'       => 'PLN',
            'cashier'        => auth()->user()?->name ?? 'POS',
            'lines'          => $lines,
        ];
    }

    private function mapVatToPtu(float $vatRate): string
    {
        return match (true) {
            $vatRate >= 22.0 => 'A', // 23%
            $vatRate >= 7.0  => 'B', // 8% (gastronomia)
            $vatRate >= 4.0  => 'C', // 5%
            $vatRate > 0.0   => 'D', // 0%
            default          => 'E', // ZW
        };
    }

    private function mapPaymentMethod(?string $method): string
    {
        return match ($method) {
            'karta'                  => 'card',
            'online', 'blik', 'payu' => 'online',
            default                  => 'cash',
        };
    }
}