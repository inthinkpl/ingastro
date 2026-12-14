<?php

namespace App\Jobs;

use App\Models\Order;
use App\Models\Tenant;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Mike42\Escpos\Printer;
use Mike42\Escpos\PrintConnectors\DummyPrintConnector;

class PrintKitchenTicketJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Automatycznie usuwa zadanie z kolejki, jeśli zamówienie zostało usunięte przed wydrukiem.
     */
    public bool $deleteWhenMissingModels = true;

    protected ?Order $order;

    public function __construct(?Order $order)
    {
        $this->order = $order;
    }

    public function handle(): void
    {
        if (!$this->order || !$this->order->exists) {
            Log::warning('--- [Most Sprzętowy] Pominięto wydruk bonu: zamówienie nie istnieje lub zostało usunięte. ---');
            return;
        }

        $this->ensureTenantContext();

        Log::info("--- [Most Sprzętowy] Generowanie struktury ESC/POS dla zamówienia #{$this->order->id} ---");

        // 1. Inicjalizacja wirtualnego konektora drukarki
        $connector = new DummyPrintConnector();
        $printer = new Printer($connector);

        try {
            // 2. Formatowanie bonu kuchennego
            $printer->selectPrintMode(Printer::MODE_DOUBLE_WIDTH | Printer::MODE_DOUBLE_HEIGHT);
            $printer->setJustification(Printer::JUSTIFY_CENTER);
            $printer->text("BON KUCHENNY\n");
            $printer->text("#" . $this->order->id . "\n\n");

            $printer->selectPrintMode(Printer::MODE_FONT_A);
            $printer->setJustification(Printer::JUSTIFY_LEFT);
            $printer->text("Typ: " . strtoupper((string) $this->order->type) . "\n");
            $printer->text("Godzina: " . ($this->order->created_at?->format('H:i:s') ?? now()->format('H:i:s')) . "\n");
            $printer->text("--------------------------------\n");

            // 3. Pętla pozycji menu do przygotowania
            $this->order->loadMissing(['items.variant.product', 'items.modifiers.ingredient']);

            foreach ($this->order->items as $item) {
                $productName = $item->variant?->product?->name ?? $item->product_name ?? 'Pozycja menu';
                $sizeName    = $item->variant?->size_name;

                $printer->selectPrintMode(Printer::MODE_DOUBLE_WIDTH);
                $printer->text("{$item->quantity}x {$productName}\n");

                if ($sizeName) {
                    $printer->selectPrintMode(Printer::MODE_FONT_B);
                    $printer->text("   Rozmiar: {$sizeName}\n");
                }

                // Modyfikatory (BEZ / EXTRA) na wydruku
                if ($item->modifiers && $item->modifiers->count() > 0) {
                    foreach ($item->modifiers as $mod) {
                        $ingredientName = $mod->ingredient?->name ?? 'Składnik';
                        $prefix = $mod->action === 'ADD' ? "[+] EXTRA: " : "[-] BEZ: ";
                        $printer->text("   {$prefix}{$ingredientName}\n");
                    }
                }
                $printer->text("\n");
            }

            $printer->selectPrintMode(Printer::MODE_FONT_A);
            $printer->text("--------------------------------\n");

            if ($this->order->type === 'dostawa' && $this->order->delivery_address) {
                $printer->text("ADRES: " . $this->order->delivery_address . "\n");
            }

            $printer->text("\n\n\n");

            // 4. Komenda ucinania papieru (Hardware Cut)
            $printer->cut();

            // 5. Pobieramy surowe bajty ESC/POS
            $rawBytes = $connector->getData();

            Log::info("--- [Most Sprzętowy] Sukces! Wygenerowano " . strlen($rawBytes) . " bajtów sterujących ESC/POS. Komenda CUT wysłana. ---");
        } finally {
            $printer->close();
        }
    }

    private function ensureTenantContext(): void
    {
        if (!function_exists('tenancy') || tenancy()->initialized || !$this->order) {
            return;
        }

        try {
            $dbName = $this->order->getConnection()->getDatabaseName();
            if ($dbName && str_starts_with($dbName, 'tenant_')) {
                $tenantId = substr($dbName, strlen('tenant_'));
                if ($tenant = Tenant::on('mysql')->find($tenantId)) {
                    tenancy()->initialize($tenant);
                }
            }
        } catch (\Throwable $e) {
        }
    }
}