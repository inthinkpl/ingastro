<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;
use Throwable;

class CentralSetting extends Model
{
    /**
     * Wymuszenie połączenia z bazą centralną SaaS.
     */
    protected $connection = 'mysql';

    protected $table = 'central_settings';

    private const CACHE_KEY = 'central_settings:ksef_runtime_v1';

    protected $fillable = [
        'key',
        'value',
        'is_encrypted',
    ];

    protected $casts = [
        'is_encrypted' => 'boolean',
    ];

    /**
     * Zapisuje pojedyncze ustawienie w bazie centralnej (opcjonalnie szyfrując wartość).
     */
    public static function setValue(string $key, mixed $value, bool $encrypt = false): void
    {
        if (!self::tableExists()) {
            return;
        }

        $storedValue = null;
        if ($value !== null && $value !== '') {
            $stringValue = is_bool($value) ? ($value ? '1' : '0') : (string) $value;
            $storedValue = $encrypt ? Crypt::encryptString($stringValue) : $stringValue;
        }

        self::on('mysql')->updateOrCreate(
            ['key' => $key],
            [
                'value'        => $storedValue,
                'is_encrypted' => $encrypt && $storedValue !== null,
            ]
        );

        self::clearRuntimeCache();
    }

    /**
     * Pobiera pojedyncze ustawienie z bazy centralnej z automatycznym odszyfrowaniem.
     */
    public static function getValue(string $key, mixed $default = null): mixed
    {
        $all = self::getAllMapped();

        if (!array_key_exists($key, $all) || $all[$key] === null || $all[$key] === '') {
            return $default;
        }

        return $all[$key];
    }

    /**
     * Zwraca pełną, scaloną konfigurację Sprzedawcy oraz KSeF (baza centralna -> fallback config/ksef.php).
     */
    public static function getKsefRuntimeConfig(): array
    {
        $baseSeller = config('ksef.seller', []);

        $seller = [
            'name'         => (string) self::getValue('invoice_seller_name', $baseSeller['name'] ?? config('app.name', 'InGastro SaaS')),
            'nip'          => preg_replace('/\D+/', '', (string) self::getValue('invoice_seller_nip', $baseSeller['nip'] ?? '')),
            'address'      => (string) self::getValue('invoice_seller_address', $baseSeller['address'] ?? ''),
            'postal_code'  => (string) self::getValue('invoice_seller_postal_code', $baseSeller['postal_code'] ?? ''),
            'city'         => (string) self::getValue('invoice_seller_city', $baseSeller['city'] ?? ''),
            'country_code' => (string) self::getValue('invoice_seller_country', $baseSeller['country_code'] ?? 'PL'),
            'bank_account' => preg_replace('/\s+/', '', (string) self::getValue('invoice_seller_bank_account', $baseSeller['bank_account'] ?? '')),
            'email'        => (string) self::getValue('invoice_seller_email', $baseSeller['email'] ?? ''),
        ];

        $enabledRaw = self::getValue('ksef_enabled', null);
        $enabled = $enabledRaw !== null
            ? filter_var($enabledRaw, FILTER_VALIDATE_BOOLEAN)
            : (bool) config('ksef.enabled', true);

        $autoSendRaw = self::getValue('ksef_auto_send', null);
        $autoSend = $autoSendRaw !== null
            ? filter_var($autoSendRaw, FILTER_VALIDATE_BOOLEAN)
            : (bool) config('ksef.auto_send', false);

        $env = (string) self::getValue('ksef_env', config('ksef.env', 'test'));
        if (!in_array($env, ['test', 'demo', 'prod'], true)) {
            $env = 'test';
        }

        $token = (string) self::getValue('ksef_token', config('ksef.token', ''));
        $pkwiu = (string) self::getValue('ksef_pkwiu', config('ksef.schema.pkwiu', '62.01.11.0'));
        $vatRate = (int) self::getValue('ksef_vat_rate', config('ksef.schema.vat_rate', 23));

        return [
            'seller' => $seller,
            'ksef'   => [
                'enabled'   => $enabled,
                'env'       => $env,
                'token'     => trim($token),
                'has_token' => trim($token) !== '',
                'auto_send' => $autoSend,
                'pkwiu'     => $pkwiu,
                'vat_rate'  => $vatRate,
            ],
        ];
    }

    /**
     * Zapisuje komplet ustawień Sprzedawcy oraz integracji KSeF z panelu Super Admin HQ.
     */
    public static function saveKsefAndSellerSettings(array $data): void
    {
        self::setValue('invoice_seller_name', trim((string) ($data['seller_name'] ?? '')));
        self::setValue('invoice_seller_nip', preg_replace('/\D+/', '', (string) ($data['seller_nip'] ?? '')));
        self::setValue('invoice_seller_address', trim((string) ($data['seller_address'] ?? '')));
        self::setValue('invoice_seller_postal_code', trim((string) ($data['seller_postal_code'] ?? '')));
        self::setValue('invoice_seller_city', trim((string) ($data['seller_city'] ?? '')));
        self::setValue('invoice_seller_country', strtoupper(trim((string) ($data['seller_country'] ?? 'PL'))));
        self::setValue('invoice_seller_bank_account', preg_replace('/\s+/', '', (string) ($data['seller_bank_account'] ?? '')));
        self::setValue('invoice_seller_email', trim((string) ($data['seller_email'] ?? '')));

        self::setValue('ksef_enabled', (bool) ($data['ksef_enabled'] ?? true));
        self::setValue('ksef_env', (string) ($data['ksef_env'] ?? 'test'));
        self::setValue('ksef_auto_send', (bool) ($data['ksef_auto_send'] ?? false));
        self::setValue('ksef_pkwiu', trim((string) ($data['ksef_pkwiu'] ?? '62.01.11.0')));
        self::setValue('ksef_vat_rate', (int) ($data['ksef_vat_rate'] ?? 23));

        // Obsługa tokena: wyczyszczenie na żądanie lub zapis nowej wartości (puste pole zachowuje dotychczasowy token)
        if (!empty($data['clear_ksef_token'])) {
            self::setValue('ksef_token', null, true);
        } elseif (isset($data['ksef_token']) && trim((string) $data['ksef_token']) !== '') {
            self::setValue('ksef_token', trim((string) $data['ksef_token']), true);
        }

        self::clearRuntimeCache();
    }

    public static function clearRuntimeCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    private static function getAllMapped(): array
    {
        if (!self::tableExists()) {
            return [];
        }

        return Cache::remember(self::CACHE_KEY, 300, function () {
            $rows = self::on('mysql')->get(['key', 'value', 'is_encrypted']);
            $mapped = [];

            foreach ($rows as $row) {
                if ($row->value === null || $row->value === '') {
                    $mapped[$row->key] = null;
                    continue;
                }

                if ($row->is_encrypted) {
                    try {
                        $mapped[$row->key] = Crypt::decryptString($row->value);
                    } catch (Throwable $e) {
                        $mapped[$row->key] = null;
                    }
                } else {
                    $mapped[$row->key] = $row->value;
                }
            }

            return $mapped;
        });
    }

    private static function tableExists(): bool
    {
        try {
            return Schema::connection('mysql')->hasTable('central_settings');
        } catch (Throwable $e) {
            return false;
        }
    }
}