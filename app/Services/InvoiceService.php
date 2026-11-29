<?php

namespace App\Services;

use App\Models\Tenant;
use App\Models\SubscriptionInvoice;
use App\Models\SystemModule;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;

class InvoiceService
{
    /**
     * Wygenerowanie nowej faktury VAT dla tenanta i zapisanie w bazie centralnej
     */
    public static function createInvoiceForTenant(Tenant $tenant, string $planName = 'Subskrypcja Modułowa', float $customNetAmount = null): array
    {
        // 1. Obliczenie sumy netto na podstawie aktywnych modułów (jeśli nie przekazano kwoty)
        if ($customNetAmount === null) {
            $enabledFeatures = $tenant->enabled_features ?? ['pos'];
            if (is_string($enabledFeatures)) {
                $enabledFeatures = json_decode($enabledFeatures, true) ?? ['pos'];
            }

            $customNetAmount = (float) SystemModule::on('mysql')
                ->whereIn('key', $enabledFeatures)
                ->sum('price_monthly');
        }

        $vatRate = 0.23; // 23% VAT w Polsce dla usług SaaS
        $amountNet = round($customNetAmount, 2);
        $amountVat = round($amountNet * $vatRate, 2);
        $amountGross = round($amountNet + $amountVat, 2);

        // 2. Generowanie unikalnego numeru faktury (np. FV/2026/10/0001)
        $year = date('Y');
        $month = date('m');
        $prefix = "FV/{$year}/{$month}/";

        $lastInvoice = SubscriptionInvoice::on('mysql')
            ->where('number', 'LIKE', "{$prefix}%")
            ->orderBy('id', 'desc')
            ->first();

        $nextSequence = 1;
        if ($lastInvoice) {
            $parts = explode('/', $lastInvoice->number);
            $lastNumber = (int) end($parts);
            $nextSequence = $lastNumber + 1;
        }

        $invoiceNumber = $prefix . str_pad($nextSequence, 4, '0', STR_PAD_LEFT);

        // 3. Zapis rekordu w bazie danych
        $invoice = SubscriptionInvoice::on('mysql')->create([
            'tenant_id'    => $tenant->id,
            'number'       => $invoiceNumber,
            'plan_name'    => $planName,
            'amount_net'   => $amountNet,
            'amount_gross' => $amountGross,
            'status'       => 'paid',
            'paid_at'      => now(),
        ]);

        // 4. Generowanie pliku PDF i zapis w storage
        $pdfPath = self::generatePdf($invoice, $tenant);

        return [
            'invoice'  => $invoice,
            'pdf_path' => $pdfPath,
        ];
    }

    /**
     * Generowanie pliku PDF faktury za pomocą dompdf
     */
    public static function generatePdf(SubscriptionInvoice $invoice, Tenant $tenant): string
    {
        $seller = [
            'name'        => config('app.name', 'InGastro SaaS Sp. z o.o.'),
            'nip'         => '1234567890',
            'address'     => 'ul. Innowacyjna 10',
            'postal_code' => '00-001',
            'city'        => 'Warszawa',
            'bank_account'=> '12 1050 0000 0000 1234 5678 9012',
        ];

        $buyer = [
            'name'        => $tenant->company_name ?? $tenant->id,
            'nip'         => $tenant->nip ?? '-',
            'address'     => $tenant->address ?? '-',
            'postal_code' => $tenant->postal_code ?? '-',
            'city'        => $tenant->city ?? '-',
        ];

        $vatAmount = round($invoice->amount_gross - $invoice->amount_net, 2);

        $pdf = Pdf::loadView('pdf.invoice', [
            'invoice'   => $invoice,
            'seller'    => $seller,
            'buyer'     => $buyer,
            'vatAmount' => $vatAmount,
        ]);

        $filename = 'invoices/' . str_replace('/', '_', $invoice->number) . '.pdf';
        Storage::disk('local')->put($filename, $pdf->output());

        return storage_path('app/' . $filename);
    }
}