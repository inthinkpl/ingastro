<?php

namespace App\Services;

use App\Models\CentralSetting;
use App\Models\SubscriptionInvoice;
use App\Models\Tenant;
use DOMDocument;
use DOMElement;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class KsefInvoiceService
{
    /**
     * Testuje połączenie z bramką KSeF MF (AuthorisationChallenge -> InitToken -> Terminate)
     * dla zapisanych ustawień sprzedawcy oraz tokena autoryzacyjnego.
     */
    public static function testConnection(): array
    {
        $runtime = CentralSetting::getKsefRuntimeConfig();
        $seller = $runtime['seller'];
        $ksef = $runtime['ksef'];

        $sellerNip = preg_replace('/\D+/', '', (string) ($seller['nip'] ?? ''));
        if (strlen($sellerNip) !== 10) {
            throw new RuntimeException('Nieprawidłowy NIP sprzedawcy (wymagane dokładnie 10 cyfr). Uzupełnij dane firmy przed testem.');
        }

        $env = (string) ($ksef['env'] ?? 'test');
        $token = trim((string) ($ksef['token'] ?? ''));
        $baseUrl = rtrim((string) config("ksef.endpoints.{$env}", 'https://ksef-test.mf.gov.pl/api'), '/');
        $startedAt = microtime(true);

        // Gdy środowisko to test/demo i nie wpisano jeszcze tokena MF — sprawdzenie osiągalności bramki / trybu symulacji
        if ($token === '' && $env !== 'prod') {
            $challengeReachable = false;
            $gatewayNote = 'brak połączenia zewnętrznego — aktywny lokalny tryb symulacji FA(3)';

            try {
                $probe = Http::timeout(10)
                    ->acceptJson()
                    ->post("{$baseUrl}/online/Session/AuthorisationChallenge", [
                        'contextIdentifier' => [
                            'type'       => 'onip',
                            'identifier' => $sellerNip,
                        ],
                    ]);

                if ($probe->successful()) {
                    $challengeReachable = true;
                    $gatewayNote = 'bramka MF KSeF odpowiada poprawnie (AuthorisationChallenge OK)';
                }
            } catch (Throwable $e) {
            }

            $latencyMs = (int) round((microtime(true) - $startedAt) * 1000);

            return [
                'ok'          => true,
                'mode'        => 'simulation',
                'env'         => strtoupper($env),
                'seller_nip'  => $sellerNip,
                'latency_ms'  => $latencyMs,
                'reachable'   => $challengeReachable,
                'message'     => "Konfiguracja poprawna (środowisko {$env}, NIP {$sellerNip}, czas: {$latencyMs} ms). Brak tokena KSeF — {$gatewayNote}.",
            ];
        }

        if ($token === '') {
            throw new RuntimeException('Dla środowiska produkcyjnego (PROD) wymagane jest podanie aktywnego tokena autoryzacyjnego KSeF.');
        }

        // Krok 1: Pobranie wyzwania autoryzacyjnego (AuthorisationChallenge)
        $challengeResponse = Http::timeout(15)
            ->acceptJson()
            ->post("{$baseUrl}/online/Session/AuthorisationChallenge", [
                'contextIdentifier' => [
                    'type'       => 'onip',
                    'identifier' => $sellerNip,
                ],
            ]);

        if (!$challengeResponse->successful()) {
            throw new RuntimeException('Bramka KSeF odrzuciła żądanie wyzwania (AuthorisationChallenge): ' . $challengeResponse->body());
        }

        $challengeData = $challengeResponse->json();
        $challenge = $challengeData['challenge'] ?? null;
        $timestamp = $challengeData['timestamp'] ?? now()->utc()->format('Y-m-d\TH:i:s.v\Z');

        if (!$challenge) {
            throw new RuntimeException('Brak pola challenge w odpowiedzi z API KSeF.');
        }

        // Krok 2: Weryfikacja tokena i NIP poprzez otwarcie testowej sesji interaktywnej (InitToken)
        $timestampMs = Carbon::parse($timestamp)->getTimestampMs();
        $encryptedToken = base64_encode("{$token}|{$timestampMs}");
        $initXml = self::buildInitSessionTokenXml($challenge, $sellerNip, $encryptedToken);

        $sessionResponse = Http::timeout(20)
            ->withHeaders([
                'Content-Type' => 'application/octet-stream',
                'Accept'       => 'application/json',
            ])
            ->withBody($initXml, 'application/octet-stream')
            ->post("{$baseUrl}/online/Session/InitToken");

        if (!$sessionResponse->successful()) {
            throw new RuntimeException('Autoryzacja tokenem KSeF nie powiodła się (sprawdź poprawność tokena, uprawnienia oraz NIP): ' . $sessionResponse->body());
        }

        $sessionData = $sessionResponse->json();
        $sessionToken = $sessionData['sessionToken']['token'] ?? null;
        $sessionRef = $sessionData['referenceNumber'] ?? '—';

        if (!$sessionToken) {
            throw new RuntimeException('API KSeF nie zwróciło tokena sesyjnego po InitToken.');
        }

        // Krok 3: Natychmiastowe zamknięcie sesji testowej (Terminate)
        try {
            Http::timeout(10)
                ->withHeaders([
                    'SessionToken' => $sessionToken,
                    'Accept'       => 'application/json',
                ])
                ->get("{$baseUrl}/online/Session/Terminate");
        } catch (Throwable $e) {
        }

        $latencyMs = (int) round((microtime(true) - $startedAt) * 1000);

        return [
            'ok'                => true,
            'mode'              => 'live',
            'env'               => strtoupper($env),
            'seller_nip'        => $sellerNip,
            'session_reference' => $sessionRef,
            'latency_ms'        => $latencyMs,
            'message'           => "Połączenie z KSeF ({$env}) zweryfikowane pomyślnie! NIP {$sellerNip} autoryzowany (sesja testowa: {$sessionRef}, czas: {$latencyMs} ms).",
        ];
    }

    /**
     * Generuje dokument XML zgodny ze strukturą logiczną e-Faktury FA(3)
     * i zapisuje go w storage/app/ksef/xml/.
     */
    public static function generateFa3Xml(SubscriptionInvoice $invoice, ?Tenant $tenant = null): string
    {
        $tenant = $tenant ?? $invoice->tenant ?? Tenant::on('mysql')->find($invoice->tenant_id);

        $runtime = CentralSetting::getKsefRuntimeConfig();
        $seller = $runtime['seller'];
        $ksef = $runtime['ksef'];
        $schema = config('ksef.schema', []);

        $sellerNip = preg_replace('/\D+/', '', (string) ($seller['nip'] ?? ''));
        if (strlen($sellerNip) !== 10) {
            throw new RuntimeException('Nieprawidłowy NIP sprzedawcy w konfiguracji (wymagane 10 cyfr).');
        }

        $buyerNip = preg_replace('/\D+/', '', (string) ($invoice->nip ?? $tenant?->nip ?? ''));
        if (strlen($buyerNip) !== 10) {
            throw new RuntimeException("Faktura {$invoice->number} nie posiada poprawnego 10-cyfrowego NIP nabywcy.");
        }

        $buyerName = trim((string) ($invoice->company_name ?? $tenant?->company_name ?? $invoice->tenant_id));
        $buyerStreet = trim((string) ($tenant?->address ?? 'Brak danych adresowych'));
        $buyerPostal = trim((string) ($tenant?->postal_code ?? '00-000'));
        $buyerCity = trim((string) ($tenant?->city ?? 'Polska'));
        $buyerAddressLine2 = trim("{$buyerPostal} {$buyerCity}");

        $issuedAt = $invoice->issued_at ?? $invoice->paid_at ?? $invoice->created_at ?? now();
        $paidAt = $invoice->paid_at ?? $issuedAt;

        $vatRate = (int) ($ksef['vat_rate'] ?? $schema['vat_rate'] ?? 23);
        $pkwiu = trim((string) ($ksef['pkwiu'] ?? $schema['pkwiu'] ?? '62.01.11.0'));

        $amountNet = round((float) $invoice->amount_net, 2);
        $amountVat = round((float) ($invoice->amount_vat > 0 ? $invoice->amount_vat : ($invoice->amount_gross - $amountNet)), 2);
        $amountGross = round((float) $invoice->amount_gross, 2);

        $namespace = (string) ($schema['namespace'] ?? 'http://crd.gov.pl/wzor/2025/06/25/13775/');

        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->formatOutput = true;

        $faktura = $dom->createElementNS($namespace, 'Faktura');
        $faktura->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:xsi', 'http://www.w3.org/2001/XMLSchema-instance');
        $dom->appendChild($faktura);

        // 1. Naglowek
        $naglowek = $dom->createElement('Naglowek');
        $faktura->appendChild($naglowek);

        $kodFormularza = $dom->createElement('KodFormularza', (string) ($schema['form_code'] ?? 'FA'));
        $kodFormularza->setAttribute('kodSystemowy', 'FA (3)');
        $kodFormularza->setAttribute('wersjaSchemy', (string) ($schema['schema_version'] ?? '1-0E'));
        $naglowek->appendChild($kodFormularza);

        $naglowek->appendChild($dom->createElement('WariantFormularza', (string) ($schema['variant'] ?? '3')));
        $naglowek->appendChild($dom->createElement('DataWytworzeniaFa', now()->utc()->format('Y-m-d\TH:i:s\Z')));
        $naglowek->appendChild($dom->createElement('SystemInfo', 'InGastro SaaS ERP'));

        // 2. Podmiot1 (Sprzedawca)
        $podmiot1 = $dom->createElement('Podmiot1');
        $faktura->appendChild($podmiot1);

        $daneId1 = $dom->createElement('DaneIdentyfikacyjne');
        $daneId1->appendChild($dom->createElement('NIP', $sellerNip));
        self::appendTextNode($dom, $daneId1, 'Nazwa', (string) ($seller['name'] ?: 'InGastro SaaS'));
        $podmiot1->appendChild($daneId1);

        $adres1 = $dom->createElement('Adres');
        $adres1->appendChild($dom->createElement('KodKraju', (string) ($seller['country_code'] ?: 'PL')));
        self::appendTextNode($dom, $adres1, 'AdresL1', (string) ($seller['address'] ?: 'ul. Innowacyjna 10'));
        self::appendTextNode($dom, $adres1, 'AdresL2', trim(($seller['postal_code'] ?: '00-001') . ' ' . ($seller['city'] ?: 'Warszawa')));
        $podmiot1->appendChild($adres1);

        if (!empty($seller['email'])) {
            $kontakt1 = $dom->createElement('DaneKontaktowe');
            self::appendTextNode($dom, $kontakt1, 'Email', (string) $seller['email']);
            $podmiot1->appendChild($kontakt1);
        }

        // 3. Podmiot2 (Nabywca - Tenant)
        $podmiot2 = $dom->createElement('Podmiot2');
        $faktura->appendChild($podmiot2);

        $daneId2 = $dom->createElement('DaneIdentyfikacyjne');
        $daneId2->appendChild($dom->createElement('NIP', $buyerNip));
        self::appendTextNode($dom, $daneId2, 'Nazwa', $buyerName);
        $podmiot2->appendChild($daneId2);

        $adres2 = $dom->createElement('Adres');
        $adres2->appendChild($dom->createElement('KodKraju', 'PL'));
        self::appendTextNode($dom, $adres2, 'AdresL1', $buyerStreet);
        self::appendTextNode($dom, $adres2, 'AdresL2', $buyerAddressLine2);
        $podmiot2->appendChild($adres2);

        $podmiot2->appendChild($dom->createElement('JST', '2'));
        $podmiot2->appendChild($dom->createElement('GV', '2'));

        // 4. Fa (Dane merytoryczne faktury)
        $fa = $dom->createElement('Fa');
        $faktura->appendChild($fa);

        $fa->appendChild($dom->createElement('KodWaluty', 'PLN'));
        $fa->appendChild($dom->createElement('P_1', $issuedAt->format('Y-m-d')));
        self::appendTextNode($dom, $fa, 'P_1M', (string) ($seller['city'] ?: 'Warszawa'));
        self::appendTextNode($dom, $fa, 'P_2', (string) $invoice->number);
        $fa->appendChild($dom->createElement('P_6', $paidAt->format('Y-m-d')));

        // Podsumowanie stawki podstawowej 23%
        $fa->appendChild($dom->createElement('P_13_1', self::formatMoney($amountNet)));
        $fa->appendChild($dom->createElement('P_14_1', self::formatMoney($amountVat)));
        $fa->appendChild($dom->createElement('P_15', self::formatMoney($amountGross)));

        // Adnotacje obowiązkowe FA(3)
        $adnotacje = $dom->createElement('Adnotacje');
        $adnotacje->appendChild($dom->createElement('P_16', '2'));
        $adnotacje->appendChild($dom->createElement('P_17', '2'));
        $adnotacje->appendChild($dom->createElement('P_18', '2'));
        $adnotacje->appendChild($dom->createElement('P_18A', '2'));
        $zwolnienie = $dom->createElement('Zwolnienie');
        $zwolnienie->appendChild($dom->createElement('P_19N', '1'));
        $adnotacje->appendChild($zwolnienie);
        $noweSrodki = $dom->createElement('NoweSrodkiTransportu');
        $noweSrodki->appendChild($dom->createElement('P_22N', '1'));
        $adnotacje->appendChild($noweSrodki);
        $adnotacje->appendChild($dom->createElement('P_23', '2'));
        $pmarzy = $dom->createElement('PMarzy');
        $pmarzy->appendChild($dom->createElement('P_PMarzyN', '1'));
        $adnotacje->appendChild($pmarzy);
        $fa->appendChild($adnotacje);

        $fa->appendChild($dom->createElement('RodzajFaktury', 'VAT'));

        // Pozycja faktury (FaWiersz)
        $wiersz = $dom->createElement('FaWiersz');
        $wiersz->appendChild($dom->createElement('NrWierszaFa', '1'));
        self::appendTextNode($dom, $wiersz, 'P_7', (string) ($invoice->plan_name ?: 'Subskrypcja oprogramowania SaaS InGastro'));
        $wiersz->appendChild($dom->createElement('P_8A', 'szt.'));
        $wiersz->appendChild($dom->createElement('P_8B', '1'));
        $wiersz->appendChild($dom->createElement('P_9A', self::formatMoney($amountNet)));
        $wiersz->appendChild($dom->createElement('P_11', self::formatMoney($amountNet)));
        $wiersz->appendChild($dom->createElement('P_12', (string) $vatRate));
        if ($pkwiu !== '') {
            $wiersz->appendChild($dom->createElement('PKWiU', $pkwiu));
        }
        $fa->appendChild($wiersz);

        // Płatność
        $platnosc = $dom->createElement('Platnosc');
        if ($invoice->status === 'paid') {
            $platnosc->appendChild($dom->createElement('Zaplacono', '1'));
            $platnosc->appendChild($dom->createElement('DataZaplaty', $paidAt->format('Y-m-d')));
        }
        $platnosc->appendChild($dom->createElement('FormaPlatnosci', '6'));

        if (!empty($seller['bank_account'])) {
            $rachunek = $dom->createElement('RachunekBankowy');
            $rachunek->appendChild($dom->createElement('NrRB', (string) $seller['bank_account']));
            $platnosc->appendChild($rachunek);
        }
        $fa->appendChild($platnosc);

        $xmlContent = $dom->saveXML();
        if ($xmlContent === false) {
            throw new RuntimeException('Nie udało się wygenerować pliku XML FA(3).');
        }

        $safeNumber = str_replace(['/', '\\', ' '], '_', (string) $invoice->number);
        $relativePath = "ksef/xml/{$safeNumber}_FA3.xml";
        Storage::disk('local')->put($relativePath, $xmlContent);

        $invoice->update([
            'ksef_xml_path' => $relativePath,
        ]);

        return $xmlContent;
    }

    /**
     * Wysyła pojedynczą fakturę do KSeF (API MF lub tryb symulacji testowej bez tokena).
     */
    public static function sendInvoice(SubscriptionInvoice $invoice): array
    {
        $runtime = CentralSetting::getKsefRuntimeConfig();
        $seller = $runtime['seller'];
        $ksef = $runtime['ksef'];

        if (!($ksef['enabled'] ?? true)) {
            throw new RuntimeException('Integracja KSeF jest wyłączona w ustawieniach KSeF.');
        }

        if ($invoice->isKsefAccepted()) {
            return [
                'status'                => 'accepted',
                'ksef_reference_number' => $invoice->ksef_reference_number,
                'message'               => "Faktura {$invoice->number} została już wcześniej przyjęta w KSeF ({$invoice->ksef_reference_number}).",
            ];
        }

        try {
            $xmlContent = self::generateFa3Xml($invoice);
            $env = (string) ($ksef['env'] ?? 'test');
            $token = trim((string) ($ksef['token'] ?? ''));

            if ($token === '' && $env !== 'prod') {
                return self::simulateTestGatewaySubmission($invoice, $xmlContent, (string) ($seller['nip'] ?? '1234567890'));
            }

            if ($token === '') {
                throw new RuntimeException('Brak skonfigurowanego tokena autoryzacyjnego KSeF dla środowiska PROD.');
            }

            $baseUrl = rtrim((string) config("ksef.endpoints.{$env}", 'https://ksef-test.mf.gov.pl/api'), '/');
            $sellerNip = preg_replace('/\D+/', '', (string) ($seller['nip'] ?? ''));

            // Krok 1: Pobranie wyzwania autoryzacyjnego (AuthorisationChallenge)
            $challengeResponse = Http::timeout(20)
                ->acceptJson()
                ->post("{$baseUrl}/online/Session/AuthorisationChallenge", [
                    'contextIdentifier' => [
                        'type'       => 'onip',
                        'identifier' => $sellerNip,
                    ],
                ]);

            if (!$challengeResponse->successful()) {
                throw new RuntimeException('Błąd KSeF AuthorisationChallenge: ' . $challengeResponse->body());
            }

            $challengeData = $challengeResponse->json();
            $challenge = $challengeData['challenge'] ?? null;
            $timestamp = $challengeData['timestamp'] ?? now()->utc()->format('Y-m-d\TH:i:s.v\Z');

            if (!$challenge) {
                throw new RuntimeException('Brak pola challenge w odpowiedzi z API KSeF.');
            }

            // Krok 2: Inicjalizacja sesji interaktywnej tokenem KSeF
            $timestampMs = Carbon::parse($timestamp)->getTimestampMs();
            $encryptedToken = base64_encode("{$token}|{$timestampMs}");
            $initXml = self::buildInitSessionTokenXml($challenge, $sellerNip, $encryptedToken);

            $sessionResponse = Http::timeout(25)
                ->withHeaders([
                    'Content-Type' => 'application/octet-stream',
                    'Accept'       => 'application/json',
                ])
                ->withBody($initXml, 'application/octet-stream')
                ->post("{$baseUrl}/online/Session/InitToken");

            if (!$sessionResponse->successful()) {
                throw new RuntimeException('Błąd inicjalizacji sesji KSeF (InitToken): ' . $sessionResponse->body());
            }

            $sessionData = $sessionResponse->json();
            $sessionToken = $sessionData['sessionToken']['token'] ?? null;
            $sessionRef = $sessionData['referenceNumber'] ?? null;

            if (!$sessionToken) {
                throw new RuntimeException('API KSeF nie zwróciło tokena sesyjnego.');
            }

            // Krok 3: Wysłanie struktury XML FA(3)
            $invoiceHash = base64_encode(hash('sha256', $xmlContent, true));
            $invoiceSize = strlen($xmlContent);

            $sendResponse = Http::timeout(30)
                ->withHeaders([
                    'SessionToken' => $sessionToken,
                    'Accept'       => 'application/json',
                ])
                ->put("{$baseUrl}/online/Invoice/Send", [
                    'invoiceHash' => [
                        'hashSHA'  => [
                            'algorithm' => 'SHA-256',
                            'encoding'  => 'Base64',
                            'value'     => $invoiceHash,
                        ],
                        'fileSize' => $invoiceSize,
                    ],
                    'invoicePayload' => [
                        'type'        => 'plain',
                        'invoiceBody' => base64_encode($xmlContent),
                    ],
                ]);

            if (!$sendResponse->successful()) {
                throw new RuntimeException('Błąd wysyłki faktury FA(3) do KSeF: ' . $sendResponse->body());
            }

            $sendData = $sendResponse->json();
            $elementRef = $sendData['elementReferenceNumber'] ?? null;

            // Zamknięcie sesji interaktywnej (żądanie wygenerowania UPO)
            Http::timeout(15)
                ->withHeaders([
                    'SessionToken' => $sessionToken,
                    'Accept'       => 'application/json',
                ])
                ->get("{$baseUrl}/online/Session/Terminate");

            $invoice->update([
                'ksef_status'            => SubscriptionInvoice::KSEF_STATUS_PENDING,
                'ksef_reference_number'  => $elementRef,
                'ksef_session_reference' => $sessionRef,
                'ksef_sent_at'           => now(),
                'ksef_error'             => null,
            ]);

            return self::checkStatusAndFetchUpo($invoice->fresh());
        } catch (Throwable $e) {
            $invoice->update([
                'ksef_status' => SubscriptionInvoice::KSEF_STATUS_ERROR,
                'ksef_error'  => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    /**
     * Sprawdza status przetwarzania faktury w KSeF i zapisuje plik UPO XML.
     */
    public static function checkStatusAndFetchUpo(SubscriptionInvoice $invoice): array
    {
        $runtime = CentralSetting::getKsefRuntimeConfig();
        $seller = $runtime['seller'];
        $ksef = $runtime['ksef'];

        $env = (string) ($ksef['env'] ?? 'test');
        $token = trim((string) ($ksef['token'] ?? ''));

        if ($token === '' && $env !== 'prod') {
            if ($invoice->ksef_status === SubscriptionInvoice::KSEF_STATUS_ACCEPTED && $invoice->ksef_upo_path) {
                return [
                    'status'                => 'accepted',
                    'ksef_reference_number' => $invoice->ksef_reference_number,
                    'message'               => "UPO dla faktury {$invoice->number} jest już pobrane ({$invoice->ksef_reference_number}).",
                ];
            }

            return self::simulateTestGatewaySubmission(
                $invoice,
                self::getOrGenerateXml($invoice),
                (string) ($seller['nip'] ?? '1234567890')
            );
        }

        if (empty($invoice->ksef_session_reference)) {
            throw new RuntimeException('Brak numeru referencyjnego sesji KSeF dla tej faktury.');
        }

        $baseUrl = rtrim((string) config("ksef.endpoints.{$env}", 'https://ksef-test.mf.gov.pl/api'), '/');
        $sessionRef = $invoice->ksef_session_reference;

        $statusResponse = Http::timeout(20)
            ->acceptJson()
            ->get("{$baseUrl}/common/Status/{$sessionRef}");

        if (!$statusResponse->successful()) {
            throw new RuntimeException('Nie udało się odczytać statusu sesji KSeF: ' . $statusResponse->body());
        }

        $statusData = $statusResponse->json();
        $processingCode = (int) ($statusData['processingCode'] ?? 0);

        if ($processingCode === 200 && !empty($statusData['upo'])) {
            $upoXml = base64_decode((string) $statusData['upo'], true) ?: (string) $statusData['upo'];
            $ksefNumber = self::extractKsefNumberFromUpo($upoXml) ?: $invoice->ksef_reference_number;

            $safeNumber = str_replace(['/', '\\', ' '], '_', (string) $invoice->number);
            $upoPath = "ksef/upo/{$safeNumber}_UPO.xml";
            Storage::disk('local')->put($upoPath, $upoXml);

            $invoice->update([
                'ksef_status'           => SubscriptionInvoice::KSEF_STATUS_ACCEPTED,
                'ksef_reference_number' => $ksefNumber,
                'ksef_upo_path'         => $upoPath,
                'ksef_upo_received_at'  => now(),
                'ksef_error'            => null,
            ]);

            return [
                'status'                => 'accepted',
                'ksef_reference_number' => $ksefNumber,
                'message'               => "Faktura {$invoice->number} przyjęta w KSeF. Numer KSeF: {$ksefNumber}",
            ];
        }

        if ($processingCode >= 400) {
            $desc = (string) ($statusData['processingDescription'] ?? 'Odrzucono przez bramkę KSeF');
            $invoice->update([
                'ksef_status' => SubscriptionInvoice::KSEF_STATUS_ERROR,
                'ksef_error'  => "Kod {$processingCode}: {$desc}",
            ]);

            throw new RuntimeException("KSeF odrzucił dokument ({$processingCode}): {$desc}");
        }

        return [
            'status'                => 'pending',
            'ksef_reference_number' => $invoice->ksef_reference_number,
            'message'               => "Dokument w trakcie przetwarzania przez MF KSeF (kod: {$processingCode}). Spróbuj pobrać UPO za chwilę.",
        ];
    }

    /**
     * Zbiorcza wysyłka wielu faktur do KSeF.
     */
    public static function sendBatch(iterable $invoices): array
    {
        $sent = 0;
        $skipped = 0;
        $errors = [];

        foreach ($invoices as $invoice) {
            if (!$invoice->canSendToKsef()) {
                $skipped++;
                continue;
            }

            try {
                self::sendInvoice($invoice);
                $sent++;
            } catch (Throwable $e) {
                $errors[] = "{$invoice->number}: {$e->getMessage()}";
            }
        }

        return [
            'sent'    => $sent,
            'skipped' => $skipped,
            'errors'  => $errors,
        ];
    }

    /**
     * Eksport rejestru sprzedaży VAT do pliku CSV (UTF-8 BOM, separator ;) dla wybranego miesiąca (YYYY-MM).
     */
    public static function exportCsv(string $monthKey): array
    {
        $invoices = self::getInvoicesForMonth($monthKey);

        $headers = [
            'Numer faktury',
            'Data wystawienia',
            'Data zapłaty',
            'Nabywca (Firma)',
            'NIP nabywcy',
            'Opis usługi',
            'Netto (PLN)',
            'VAT 23% (PLN)',
            'Brutto (PLN)',
            'Status płatności',
            'Status KSeF',
            'Numer KSeF',
            'Data przyjęcia KSeF',
        ];

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, $headers, ';');

        foreach ($invoices as $inv) {
            $issuedDate = ($inv->issued_at ?? $inv->paid_at ?? $inv->created_at)?->format('Y-m-d') ?? '';
            $paidDate = $inv->paid_at?->format('Y-m-d') ?? '';
            $ksefDate = ($inv->ksef_upo_received_at ?? $inv->ksef_sent_at)?->format('Y-m-d H:i') ?? '';
            $vatAmount = $inv->calculated_vat;

            fputcsv($stream, [
                $inv->number,
                $issuedDate,
                $paidDate,
                $inv->company_name ?? $inv->tenant?->company_name ?? $inv->tenant_id,
                $inv->nip ?? $inv->tenant?->nip ?? '',
                $inv->plan_name,
                number_format((float) $inv->amount_net, 2, ',', ''),
                number_format((float) $vatAmount, 2, ',', ''),
                number_format((float) $inv->amount_gross, 2, ',', ''),
                $inv->status === 'paid' ? 'Opłacona' : $inv->status,
                $inv->getKsefStatusLabel(),
                $inv->ksef_reference_number ?? '',
                $ksefDate,
            ], ';');
        }

        rewind($stream);
        $csvContent = stream_get_contents($stream) ?: '';
        fclose($stream);

        $safeMonth = preg_replace('/[^0-9\-]/', '', $monthKey) ?: date('Y-m');
        $filename = "Rejestr_Sprzedazy_InGastro_{$safeMonth}.csv";

        return [
            'filename' => $filename,
            'content'  => $csvContent,
            'mime'     => 'text/csv; charset=UTF-8',
        ];
    }

    /**
     * Eksport struktury JPK_FA(4) XML dla wybranego miesiąca (YYYY-MM).
     */
    public static function exportJpkFa(string $monthKey): array
    {
        $invoices = self::getInvoicesForMonth($monthKey);
        $runtime = CentralSetting::getKsefRuntimeConfig();
        $seller = $runtime['seller'];

        $periodStart = Carbon::createFromFormat('Y-m', $monthKey)->startOfMonth();
        $periodEnd = $periodStart->copy()->endOfMonth();

        $sellerNip = preg_replace('/\D+/', '', (string) ($seller['nip'] ?: '1234567890'));
        $jpkNs = 'http://jpk.mf.gov.pl/wzor/2022/02/17/02171/';

        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->formatOutput = true;

        $jpk = $dom->createElementNS($jpkNs, 'JPK');
        $jpk->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:etd', 'http://crd.gov.pl/xml/schematy/dziedzinowe/mf/2021/06/08/eD/DefinicjeTypy/');
        $dom->appendChild($jpk);

        // 1. Naglowek JPK_FA(4)
        $naglowek = $dom->createElement('Naglowek');
        $jpk->appendChild($naglowek);

        $kodFormularza = $dom->createElement('KodFormularza', 'JPK_FA');
        $kodFormularza->setAttribute('kodSystemowy', 'JPK_FA (4)');
        $kodFormularza->setAttribute('wersjaSchemy', '1-0');
        $naglowek->appendChild($kodFormularza);

        $naglowek->appendChild($dom->createElement('WariantFormularza', '4'));
        $naglowek->appendChild($dom->createElement('CelZlozenia', '1'));
        $naglowek->appendChild($dom->createElement('DataWytworzeniaJPK', now()->utc()->format('Y-m-d\TH:i:s\Z')));
        $naglowek->appendChild($dom->createElement('DataOd', $periodStart->format('Y-m-d')));
        $naglowek->appendChild($dom->createElement('DataDo', $periodEnd->format('Y-m-d')));
        $naglowek->appendChild($dom->createElement('KodUrzedu', '1471'));

        // 2. Podmiot1 (Sprzedawca)
        $podmiot1 = $dom->createElement('Podmiot1');
        $jpk->appendChild($podmiot1);

        $identyfikator = $dom->createElement('IdentyfikatorPodmiotu');
        $identyfikator->appendChild($dom->createElement('etd:NIP', $sellerNip));
        self::appendTextNode($dom, $identyfikator, 'etd:PelnaNazwa', (string) ($seller['name'] ?: 'InGastro SaaS'));
        $podmiot1->appendChild($identyfikator);

        $adres = $dom->createElement('AdresPodmiotu');
        $adres->appendChild($dom->createElement('etd:KodKraju', (string) ($seller['country_code'] ?: 'PL')));
        self::appendTextNode($dom, $adres, 'etd:Wojewodztwo', 'mazowieckie');
        self::appendTextNode($dom, $adres, 'etd:Powiat', 'm. st. Warszawa');
        self::appendTextNode($dom, $adres, 'etd:Gmina', 'Warszawa');
        self::appendTextNode($dom, $adres, 'etd:Ulica', (string) ($seller['address'] ?: 'ul. Innowacyjna 10'));
        self::appendTextNode($dom, $adres, 'etd:NrDomu', '1');
        self::appendTextNode($dom, $adres, 'etd:Miejscowosc', (string) ($seller['city'] ?: 'Warszawa'));
        self::appendTextNode($dom, $adres, 'etd:KodPocztowy', (string) ($seller['postal_code'] ?: '00-001'));
        $podmiot1->appendChild($adres);

        // 3. Faktura (rekordy faktur)
        $totalGross = 0.0;
        $totalNet = 0.0;

        foreach ($invoices as $inv) {
            $issuedDate = ($inv->issued_at ?? $inv->paid_at ?? $inv->created_at)?->format('Y-m-d') ?? now()->format('Y-m-d');
            $buyerName = trim((string) ($inv->company_name ?? $inv->tenant?->company_name ?? $inv->tenant_id));
            $buyerAddress = trim((string) (($inv->tenant?->address ?? '') . ', ' . ($inv->tenant?->postal_code ?? '') . ' ' . ($inv->tenant?->city ?? '')), ', ');
            $buyerNip = preg_replace('/\D+/', '', (string) ($inv->nip ?? $inv->tenant?->nip ?? ''));

            $net = round((float) $inv->amount_net, 2);
            $vat = round((float) $inv->calculated_vat, 2);
            $gross = round((float) $inv->amount_gross, 2);

            $totalNet += $net;
            $totalGross += $gross;

            $fNode = $dom->createElement('Faktura');
            $fNode->appendChild($dom->createElement('KodWaluty', 'PLN'));
            $fNode->appendChild($dom->createElement('P_1', $issuedDate));
            self::appendTextNode($dom, $fNode, 'P_2A', (string) $inv->number);
            self::appendTextNode($dom, $fNode, 'P_3A', $buyerName);
            self::appendTextNode($dom, $fNode, 'P_3B', $buyerAddress !== '' ? $buyerAddress : 'Polska');
            self::appendTextNode($dom, $fNode, 'P_3C', (string) ($seller['name'] ?: 'InGastro SaaS'));
            self::appendTextNode($dom, $fNode, 'P_3D', (string) ($seller['address'] ?: 'ul. Innowacyjna 10'));
            $fNode->appendChild($dom->createElement('P_4B', $sellerNip));
            if (strlen($buyerNip) === 10) {
                $fNode->appendChild($dom->createElement('P_5B', $buyerNip));
            }
            $fNode->appendChild($dom->createElement('P_6', $issuedDate));
            $fNode->appendChild($dom->createElement('P_13_1', self::formatMoney($net)));
            $fNode->appendChild($dom->createElement('P_14_1', self::formatMoney($vat)));
            $fNode->appendChild($dom->createElement('P_15', self::formatMoney($gross)));
            $fNode->appendChild($dom->createElement('P_16', 'false'));
            $fNode->appendChild($dom->createElement('P_17', 'false'));
            $fNode->appendChild($dom->createElement('P_18', 'false'));
            $fNode->appendChild($dom->createElement('P_18A', 'false'));
            $fNode->appendChild($dom->createElement('P_19', 'false'));
            $fNode->appendChild($dom->createElement('P_22', 'false'));
            $fNode->appendChild($dom->createElement('P_23', 'false'));
            $fNode->appendChild($dom->createElement('P_106E_2', 'false'));
            $fNode->appendChild($dom->createElement('P_106E_3', 'false'));
            $fNode->appendChild($dom->createElement('RodzajFaktury', 'VAT'));
            $jpk->appendChild($fNode);
        }

        // 4. FakturaCtrl
        $fakturaCtrl = $dom->createElement('FakturaCtrl');
        $fakturaCtrl->appendChild($dom->createElement('LiczbaFaktur', (string) $invoices->count()));
        $fakturaCtrl->appendChild($dom->createElement('WartoscFaktur', self::formatMoney($totalGross)));
        $jpk->appendChild($fakturaCtrl);

        // 5. FakturaWiersz
        foreach ($invoices as $inv) {
            $net = round((float) $inv->amount_net, 2);

            $wNode = $dom->createElement('FakturaWiersz');
            self::appendTextNode($dom, $wNode, 'P_2B', (string) $inv->number);
            self::appendTextNode($dom, $wNode, 'P_7', (string) ($inv->plan_name ?: 'Subskrypcja oprogramowania SaaS InGastro'));
            $wNode->appendChild($dom->createElement('P_8A', 'szt.'));
            $wNode->appendChild($dom->createElement('P_8B', '1'));
            $wNode->appendChild($dom->createElement('P_9A', self::formatMoney($net)));
            $wNode->appendChild($dom->createElement('P_11', self::formatMoney($net)));
            $wNode->appendChild($dom->createElement('P_12', '23'));
            $jpk->appendChild($wNode);
        }

        // 6. FakturaWierszCtrl
        $wierszCtrl = $dom->createElement('FakturaWierszCtrl');
        $wierszCtrl->appendChild($dom->createElement('LiczbaWierszyFaktur', (string) $invoices->count()));
        $wierszCtrl->appendChild($dom->createElement('WartoscWierszyFaktur', self::formatMoney($totalNet)));
        $jpk->appendChild($wierszCtrl);

        $xmlContent = $dom->saveXML() ?: '';
        $safeMonth = preg_replace('/[^0-9\-]/', '', $monthKey) ?: date('Y-m');
        $filename = "JPK_FA_{$safeMonth}_InGastro.xml";

        return [
            'filename' => $filename,
            'content'  => $xmlContent,
            'mime'     => 'application/xml; charset=UTF-8',
        ];
    }

    public static function resolveOrGenerateXmlPath(SubscriptionInvoice $invoice): string
    {
        if (!empty($invoice->ksef_xml_path) && Storage::disk('local')->exists($invoice->ksef_xml_path)) {
            return storage_path('app/' . $invoice->ksef_xml_path);
        }

        self::generateFa3Xml($invoice);
        $invoice->refresh();

        return storage_path('app/' . $invoice->ksef_xml_path);
    }

    public static function resolveUpoPath(SubscriptionInvoice $invoice): ?string
    {
        if (!empty($invoice->ksef_upo_path) && Storage::disk('local')->exists($invoice->ksef_upo_path)) {
            return storage_path('app/' . $invoice->ksef_upo_path);
        }

        return null;
    }

    private static function getInvoicesForMonth(string $monthKey): Collection
    {
        $start = Carbon::createFromFormat('Y-m', $monthKey)->startOfMonth();
        $end = $start->copy()->endOfMonth();

        return SubscriptionInvoice::on('mysql')
            ->with('tenant')
            ->where(function ($query) use ($start, $end) {
                $query->whereBetween('issued_at', [$start, $end])
                    ->orWhere(function ($q) use ($start, $end) {
                        $q->whereNull('issued_at')
                            ->whereBetween('created_at', [$start, $end]);
                    });
            })
            ->orderBy('id')
            ->get();
    }

    private static function getOrGenerateXml(SubscriptionInvoice $invoice): string
    {
        if (!empty($invoice->ksef_xml_path) && Storage::disk('local')->exists($invoice->ksef_xml_path)) {
            return (string) Storage::disk('local')->get($invoice->ksef_xml_path);
        }

        return self::generateFa3Xml($invoice);
    }

    private static function simulateTestGatewaySubmission(SubscriptionInvoice $invoice, string $xmlContent, string $sellerNip): array
    {
        $cleanSellerNip = preg_replace('/\D+/', '', $sellerNip) ?: '1234567890';
        $datePart = now()->format('Ymd');
        $hashPart = strtoupper(substr(hash('sha256', $xmlContent . $invoice->number), 0, 12));
        $ksefNumber = "{$cleanSellerNip}-{$datePart}-{$hashPart}-TEST";
        $sessionRef = now()->format('Ymd') . '-SE-' . strtoupper(substr(md5((string) $invoice->id), 0, 10)) . '-00';

        $upoXml = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<Potwierdzenie xmlns="http://ksef.mf.gov.pl/schema/gtw/svc/online/types/2021/10/01/0001">
    <NazwaPodmiotuPrzyjmujacego>Ministerstwo Finansów - Środowisko Testowe KSeF</NazwaPodmiotuPrzyjmujacego>
    <NumerReferencyjnySesji>{$sessionRef}</NumerReferencyjnySesji>
    <OpisPotwierdzenia>
        <Strona>1</Strona>
        <LiczbaStron>1</LiczbaStron>
        <ZakresDokumentowOd>1</ZakresDokumentowOd>
        <ZakresDokumentowDo>1</ZakresDokumentowDo>
        <CalkowitaLiczbaDokumentow>1</CalkowitaLiczbaDokumentow>
    </OpisPotwierdzenia>
    <Dokument>
        <NipSprzedawcy>{$cleanSellerNip}</NipSprzedawcy>
        <NumerKSeFDokumentu>{$ksefNumber}</NumerKSeFDokumentu>
        <NumerFaktury>{$invoice->number}</NumerFaktury>
        <DataWystawieniaFaktury>{$invoice->created_at?->format('Y-m-d')}</DataWystawieniaFaktury>
        <DataPrzeslaniaDokumentu>{$invoice->created_at?->utc()->format('Y-m-d\TH:i:s\Z')}</DataPrzeslaniaDokumentu>
        <DataNadaniaNumeruKSeF>{now()->utc()->format('Y-m-d\TH:i:s\Z')}</DataNadaniaNumeruKSeF>
        <SkrotDokumentu>{base64_encode(hash('sha256', $xmlContent, true))}</SkrotDokumentu>
    </Dokument>
</Potwierdzenie>
XML;

        $safeNumber = str_replace(['/', '\\', ' '], '_', (string) $invoice->number);
        $upoPath = "ksef/upo/{$safeNumber}_UPO.xml";
        Storage::disk('local')->put($upoPath, $upoXml);

        $invoice->update([
            'ksef_status'            => SubscriptionInvoice::KSEF_STATUS_ACCEPTED,
            'ksef_reference_number'  => $ksefNumber,
            'ksef_session_reference' => $sessionRef,
            'ksef_upo_path'          => $upoPath,
            'ksef_sent_at'           => now(),
            'ksef_upo_received_at'   => now(),
            'ksef_error'             => null,
        ]);

        return [
            'status'                => 'accepted',
            'ksef_reference_number' => $ksefNumber,
            'message'               => "Faktura {$invoice->number} przyjęta w trybie testowym KSeF. Numer KSeF: {$ksefNumber}",
        ];
    }

    private static function buildInitSessionTokenXml(string $challenge, string $nip, string $encryptedToken): string
    {
        return <<<XML
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<ns3:InitSessionTokenRequest xmlns:ns2="http://ksef.mf.gov.pl/schema/gtw/svc/types/2021/10/01/0001" xmlns:ns3="http://ksef.mf.gov.pl/schema/gtw/svc/online/auth/request/2021/10/01/0001">
    <ns3:Context>
        <ns2:Challenge>{$challenge}</ns2:Challenge>
        <ns2:Identifier xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:type="ns2:SubjectIdentifierByCompanyType">
            <ns2:Identifier>{$nip}</ns2:Identifier>
        </ns2:Identifier>
        <ns2:DocumentType>
            <ns2:Service>KSeF</ns2:Service>
            <ns2:FormCode>
                <ns2:SystemCode>FA (3)</ns2:SystemCode>
                <ns2:SchemaVersion>1-0E</ns2:SchemaVersion>
                <ns2:TargetNamespace>http://crd.gov.pl/wzor/2025/06/25/13775/</ns2:TargetNamespace>
                <ns2:Value>FA</ns2:Value>
            </ns2:FormCode>
        </ns2:DocumentType>
        <ns2:Token>{$encryptedToken}</ns2:Token>
    </ns3:Context>
</ns3:InitSessionTokenRequest>
XML;
    }

    private static function extractKsefNumberFromUpo(string $upoXml): ?string
    {
        if (preg_match('/<NumerKSeFDokumentu>([^<]+)<\/NumerKSeFDokumentu>/', $upoXml, $matches)) {
            return trim($matches[1]);
        }

        return null;
    }

    private static function appendTextNode(DOMDocument $dom, DOMElement $parent, string $tagName, string $value): void
    {
        $el = $dom->createElement($tagName);
        $el->appendChild($dom->createTextNode($value));
        $parent->appendChild($el);
    }

    private static function formatMoney(float $amount): string
    {
        return number_format($amount, 2, '.', '');
    }
}