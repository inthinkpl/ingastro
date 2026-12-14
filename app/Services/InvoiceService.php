<?php

namespace App\Services;

use App\Models\CentralSetting;
use App\Models\SubscriptionInvoice;
use App\Models\SystemModule;
use App\Models\Tenant;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class InvoiceService
{
    /**
     * Wygenerowanie nowej faktury VAT dla tenanta, zapisanie PDF oraz pliku XML FA(3) dla KSeF.
     */
    public static function createInvoiceForTenant(
        Tenant $tenant,
        string $planName = 'Subskrypcja Modułowa',
        ?float $customNetAmount = null
    ): array {
        $runtime = CentralSetting::getKsefRuntimeConfig();
        $ksefConfig = $runtime['ksef'];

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

        $vatRate = ((int) ($ksefConfig['vat_rate'] ?? config('ksef.schema.vat_rate', 23))) / 100;
        $amountNet = round($customNetAmount, 2);
        $amountVat = round($amountNet * $vatRate, 2);
        $amountGross = round($amountNet + $amountVat, 2);

        // 2. Generowanie unikalnego numeru faktury (np. FV/2026/12/0001)
        $year = date('Y');
        $month = date('m');
        $prefix = "FV/{$year}/{$month}/";

        $lastInvoice = SubscriptionInvoice::on('mysql')
            ->where('number', 'LIKE', "{$prefix}%")
            ->orderBy('id', 'desc')
            ->first();

        $nextSequence = 1;
        if ($lastInvoice) {
            $parts = explode('/', (string) $lastInvoice->number);
            $lastNumber = (int) end($parts);
            $nextSequence = $lastNumber + 1;
        }

        $invoiceNumber = $prefix . str_pad((string) $nextSequence, 4, '0', STR_PAD_LEFT);
        $now = now();

        // 3. Zapis rekordu w bazie centralnej
        $invoice = SubscriptionInvoice::on('mysql')->create([
            'tenant_id'    => (string) $tenant->id,
            'company_name' => $tenant->company_name ?: (string) $tenant->id,
            'nip'          => $tenant->nip ? preg_replace('/\D+/', '', (string) $tenant->nip) : null,
            'number'       => $invoiceNumber,
            'plan_name'    => $planName,
            'amount_net'   => $amountNet,
            'amount_vat'   => $amountVat,
            'amount_gross' => $amountGross,
            'status'       => 'paid',
            'ksef_status'  => SubscriptionInvoice::KSEF_STATUS_NOT_SENT,
            'paid_at'      => $now,
            'issued_at'    => $now,
        ]);

        // 4. Generowanie pliku PDF i zapis ścieżki w rekordzie faktury
        $pdfPath = self::generatePdf($invoice, $tenant);

        // 5. Generowanie XML FA(3) oraz opcjonalna automatyczna wysyłka do KSeF
        if (($ksefConfig['enabled'] ?? true) && $invoice->canSendToKsef()) {
            try {
                KsefInvoiceService::generateFa3Xml($invoice, $tenant);

                if ($ksefConfig['auto_send'] ?? false) {
                    KsefInvoiceService::sendInvoice($invoice->fresh());
                }
            } catch (Throwable $e) {
                Log::warning("KSeF auto-process skipped for invoice {$invoice->number}: {$e->getMessage()}");
            }
        }

        return [
            'invoice'  => $invoice->fresh(),
            'pdf_path' => $pdfPath,
        ];
    }

    /**
     * Generowanie pliku PDF faktury za pomocą dompdf na podstawie danych sprzedawcy z CentralSetting.
     */
    public static function generatePdf(SubscriptionInvoice $invoice, Tenant $tenant): string
    {
        $runtime = CentralSetting::getKsefRuntimeConfig();
        $sellerConfig = $runtime['seller'];

        $seller = [
            'name'         => $sellerConfig['name'] ?: config('app.name', 'InGastro SaaS Sp. z o.o.'),
            'nip'          => $sellerConfig['nip'] ?: '1234567890',
            'address'      => $sellerConfig['address'] ?: 'ul. Innowacyjna 10',
            'postal_code'  => $sellerConfig['postal_code'] ?: '00-001',
            'city'         => $sellerConfig['city'] ?: 'Warszawa',
            'bank_account' => self::formatBankAccount((string) ($sellerConfig['bank_account'] ?? '')),
            'email'        => $sellerConfig['email'] ?? '',
        ];

        $buyer = [
            'name'        => $invoice->company_name ?? $tenant->company_name ?? $tenant->id,
            'nip'         => $invoice->nip ?? $tenant->nip ?? '-',
            'address'     => $tenant->address ?? '-',
            'postal_code' => $tenant->postal_code ?? '-',
            'city'        => $tenant->city ?? '-',
        ];

        $vatAmount = $invoice->calculated_vat;

        $pdf = Pdf::loadView('pdf.invoice', [
            'invoice'   => $invoice,
            'seller'    => $seller,
            'buyer'     => $buyer,
            'vatAmount' => $vatAmount,
        ]);

        $filename = 'invoices/' . str_replace(['/', '\\'], '_', (string) $invoice->number) . '.pdf';
        Storage::disk('local')->put($filename, $pdf->output());

        $invoice->update([
            'pdf_path' => $filename,
        ]);

        return storage_path('app/' . $filename);
    }

    /**
     * Ponowne wygenerowanie pliku PDF dla istniejącego rekordu faktury (fallback pobierania).
     */
    public static function generatePdfForInvoice(SubscriptionInvoice $invoice): ?string
    {
        $tenant = $invoice->tenant ?? Tenant::on('mysql')->find($invoice->tenant_id);
        if (!$tenant) {
            return null;
        }

        return self::generatePdf($invoice, $tenant);
    }

    private static function formatBankAccount(string $rawAccount): string
    {
        $digits = preg_replace('/\D+/', '', $rawAccount);
        if (strlen($digits) !== 26) {
            return $rawAccount !== '' ? $rawAccount : '12 1050 0000 0000 1234 5678 9012';
        }

        return substr($digits, 0, 2) . ' ' . trim(chunk_split(substr($digits, 2), 4, ' '));
    }
}