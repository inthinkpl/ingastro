<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <title>Faktura VAT {{ $invoice->number }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1e293b; line-height: 1.4; }
        .header-table, .details-table, .items-table, .summary-table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        .title { font-size: 20px; font-weight: bold; color: #0f172a; text-transform: uppercase; }
        .subtitle { font-size: 9px; color: #64748b; }
        .box { background: #f8fafc; border: 1px solid #e2e8f0; padding: 12px; border-radius: 6px; }
        .box-title { font-size: 10px; font-weight: bold; text-transform: uppercase; color: #64748b; margin-bottom: 6px; }
        .items-table th { background: #0f172a; color: #ffffff; padding: 8px; font-size: 10px; text-transform: uppercase; text-align: left; }
        .items-table td { padding: 8px; border-bottom: 1px solid #e2e8f0; }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .font-bold { font-weight: bold; }
        .total-box { background: #f1f5f9; font-size: 13px; font-weight: bold; }
    </style>
</head>
<body>

    <!-- NAGŁÓWEK DOKUMENTU -->
    <table class="header-table">
        <tr>
            <td>
                <div class="title">FAKTURA VAT</div>
                <div class="subtitle">NR: {{ $invoice->number }}</div>
            </td>
            <td class="text-right">
                <div>Data wystawienia: <strong>{{ $invoice->created_at->format('Y-m-d') }}</strong></div>
                <div>Data sprzedaży: <strong>{{ $invoice->paid_at ? $invoice->paid_at->format('Y-m-d') : date('Y-m-d') }}</strong></div>
                <div>Status: <strong style="color: #16a34a;">ZAPŁACONO</strong></div>
            </td>
        </tr>
    </table>

    <!-- SPRZEDAWCA I NABYWCA -->
    <table class="details-table">
        <tr>
            <td width="48%" style="vertical-align: top;">
                <div class="box">
                    <div class="box-title">Sprzedawca</div>
                    <strong>{{ $seller['name'] }}</strong><br>
                    {{ $seller['address'] }}<br>
                    {{ $seller['postal_code'] }} {{ $seller['city'] }}<br>
                    NIP: <strong>{{ $seller['nip'] }}</strong>
                </div>
            </td>
            <td width="4%"></td>
            <td width="48%" style="vertical-align: top;">
                <div class="box">
                    <div class="box-title">Nabywca</div>
                    <strong>{{ $buyer['name'] }}</strong><br>
                    {{ $buyer['address'] }}<br>
                    {{ $buyer['postal_code'] }} {{ $buyer['city'] }}<br>
                    NIP: <strong>{{ $buyer['nip'] }}</strong>
                </div>
            </td>
        </tr>
    </table>

    <!-- POZYCJE FAKTURY -->
    <table class="items-table">
        <thead>
            <tr>
                <th width="5%">Lp.</th>
                <th width="40%">Nazwa Usługi / Pakietu</th>
                <th class="text-center" width="8%">Ilość</th>
                <th class="text-right" width="15%">Cena Netto</th>
                <th class="text-center" width="10%">VAT</th>
                <th class="text-right" width="22%">Wartość Brutto</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td class="text-center">1</td>
                <td>
                    <strong>{{ $invoice->plan_name }}</strong><br>
                    <small style="color: #64748b;">Abonament miesięczny - InGastro ERP</small>
                </td>
                <td class="text-center">1</td>
                <td class="text-right">{{ number_format($invoice->amount_net, 2, ',', ' ') }} zł</td>
                <td class="text-center">23%</td>
                <td class="text-right font-bold">{{ number_format($invoice->amount_gross, 2, ',', ' ') }} zł</td>
            </tr>
        </tbody>
    </table>

    <!-- PODSUMOWANIE PODATKOWE VAT -->
    <table class="summary-table">
        <tr>
            <td width="50%">
                <div class="box">
                    <div class="box-title">Forma Płatności</div>
                    <strong>Szybka płatność online (Stripe / Karta)</strong><br>
                    <small>Zapłacono w dniu: {{ $invoice->paid_at->format('Y-m-d H:i') }}</small>
                </div>
            </td>
            <td width="50%">
                <table class="items-table" style="margin-bottom: 0;">
                    <thead>
                        <tr>
                            <th>Netto</th>
                            <th>Stawka</th>
                            <th>Kwota VAT</th>
                            <th>Brutto</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td class="text-right">{{ number_format($invoice->amount_net, 2, ',', ' ') }} zł</td>
                            <td class="text-center">23%</td>
                            <td class="text-right">{{ number_format($vatAmount, 2, ',', ' ') }} zł</td>
                            <td class="text-right font-bold">{{ number_format($invoice->amount_gross, 2, ',', ' ') }} zł</td>
                        </tr>
                        <tr class="total-box">
                            <td colspan="2" class="text-right">Razem do zapłaty:</td>
                            <td colspan="2" class="text-right" style="color: #0f172a;">
                                {{ number_format($invoice->amount_gross, 2, ',', ' ') }} PLN
                            </td>
                        </tr>
                    </tbody>
                </table>
            </td>
        </tr>
    </table>

</body>
</html>