<?php

namespace App\Models;

use Stancl\Tenancy\Database\Models\Tenant as BaseTenant;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Database\Concerns\HasDatabase;
use Stancl\Tenancy\Database\Concerns\HasDomains;
use Laravel\Cashier\Billable;
use Laravel\Cashier\Subscription;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;

class Tenant extends BaseTenant implements TenantWithDatabase
{
    use Billable;
    use HasDatabase, HasDomains;

    /**
     * 🛡️ Wymuszenie połączenia z bazą centralną dla modelu Tenanta i Cashiera!
     */
    protected $connection = 'mysql';

    /**
     * Rzutowanie typów kolumn
     */
    protected $casts = [
        'subscription_ends_at' => 'datetime',
        'archived_at'          => 'datetime',
    ];

    /**
     * Wprowadź tutaj dodatkowe kolumny przechowywane w bazie centralnej.
     */
    public static function getCustomColumns(): array
    {
        return [
            'id',
            'plan_id',
            'subscription_ends_at',
            'subscription_status',
            'stripe_customer_id',
            'stripe_subscription_id',
            'p24_recurring_token',
            'archived_at',
            'created_at',
            'updated_at',
        ];
    }

/**
     * Relacja do wszystkich domen tenanta (domena główna zawsze pierwsza).
     */
    public function domains()
    {
        return $this->hasMany(config('tenancy.domain_model', TenantDomain::class), 'tenant_id')
            ->orderByDesc('is_primary')
            ->orderBy('id');
    }

    /**
     * Zwraca domenę główną lokalu (lub pierwszą dostępną).
     */
    public function getPrimaryDomainName(): ?string
    {
        $domains = $this->relationLoaded('domains') ? $this->domains : $this->domains()->get();

        return $domains->firstWhere('is_primary', true)?->domain
            ?? $domains->first()?->domain;
    }

    /**
     * Zwraca systemową subdomenę tenanta (cel rekordu CNAME dla domen własnych).
     */
    public function getSystemSubdomainName(): string
    {
        $domains = $this->relationLoaded('domains') ? $this->domains : $this->domains()->get();
        $systemDomain = $domains->firstWhere('type', TenantDomain::TYPE_SUBDOMAIN)?->domain;

        if ($systemDomain) {
            return $systemDomain;
        }

        $centralHost = config('tenancy.central_domains')[0]
            ?? parse_url((string) config('app.url'), PHP_URL_HOST)
            ?? 'ingastro.pl';

        return "{$this->id}.{$centralHost}";
    }

    /**
     * Scope filtrujący tylko aktywnych tenantów (niezarchiwizowanych)
     */
    public function scopeActive($query)
    {
        return $query->whereNull('archived_at');
    }

    /**
     * Scope filtrujący zarchiwizowanych tenantów
     */
    public function scopeArchived($query)
    {
        return $query->whereNotNull('archived_at');
    }

    /**
     * 🗑️ Całkowite, bezpowrotne usunięcie tenanta: bazy danych, plików z dysku, domen i rekordu centralnego
     */
    public function purgeCompletely(): void
    {
        $dbName = $this->tenancy_db_name ?? ('tenant_' . $this->id);
        try {
            DB::statement("DROP DATABASE IF EXISTS `{$dbName}`");
        } catch (\Throwable $e) {
            // Ignorujemy ew. błędy brakującej bazy
        }

        if (Storage::disk('local')->exists("tenants/{$this->id}")) {
            Storage::disk('local')->deleteDirectory("tenants/{$this->id}");
        }

        if (Storage::disk('local')->exists("tenant_{$this->id}")) {
            Storage::disk('local')->deleteDirectory("tenant_{$this->id}");
        }

        $tenantCustomStorage = storage_path("tenant_{$this->id}");
        if (File::exists($tenantCustomStorage)) {
            File::deleteDirectory($tenantCustomStorage);
        }

        $this->domains()->delete();

        try {
            $this->delete();
        } catch (\Throwable $e) {
            DB::table('tenants')->where('id', $this->id)->delete();
        }
    }

    /**
     * Relacja do planu subskrypcyjnego w bazie centralnej.
     */
    public function plan()
    {
        return $this->belongsTo(Plan::class, 'plan_id');
    }

    /**
     * 📄 Relacja do faktur subskrypcyjnych w bazie centralnej
     */
    public function invoices()
    {
        return $this->hasMany(SubscriptionInvoice::class, 'tenant_id')
            ->setConnection('mysql')
            ->orderBy('created_at', 'desc');
    }

    /**
     * 🛡️ Nadpisanie relacji Cashiera dla subskrypcji — zawsze wymuszamy bazę centralną (mysql)
     */
    public function subscriptions()
    {
        return $this->hasMany(Subscription::class, $this->getForeignKey())
            ->setConnection('mysql')
            ->orderBy('created_at', 'desc');
    }

    /**
     * 🛡️ Nadpisanie domyślnego połączenia Cashiera
     */
    public function getConnectionName()
    {
        return 'mysql';
    }

    /**
     * Zwraca pełną listę kluczy modułów dostępnych na platformie (z centralnej tabeli system_modules).
     */
    public static function getAllAvailableFeatureKeys(): array
    {
        $fallbackKeys = [
            'pos',
            'shop',
            'ecommerce',
            'online_orders',
            'kds',
            'delivery',
            'inventory_bom',
            'inventory',
            'loyalty',
            'promotions',
            'rcp',
            'multi_location',
            'custom_domain',
            'qr_ordering',
        ];

        try {
            $dbKeys = SystemModule::on('mysql')
                ->where('is_active', true)
                ->pluck('key')
                ->toArray();

            if (!empty($dbKeys)) {
                return array_values(array_unique(array_merge($dbKeys, $fallbackKeys)));
            }
        } catch (\Throwable $e) {
            // Fallback do listy zapasowej
        }

        return $fallbackKeys;
    }

    /**
     * Sprawdza, czy tenant znajduje się obecnie w aktywnym 14-dniowym okresie próbnym.
     */
    public function isOnActiveTrial(): bool
    {
        $status = $this->subscription_status ?? 'expired';

        if (!in_array($status, ['on_trial', 'trialing'], true)) {
            return false;
        }

        $endsAtRaw = $this->subscription_ends_at ?? $this->trial_ends_at ?? null;
        if (!$endsAtRaw) {
            return true;
        }

        $endsAt = $endsAtRaw instanceof \DateTimeInterface
            ? Carbon::instance($endsAtRaw)
            : Carbon::parse($endsAtRaw);

        return !$endsAt->isPast();
    }

    /**
     * Zwraca efektywną listę aktywnych modułów dla tenanta (uwzględnia 14-dniowy trial oraz wykupione dodatki).
     */
    public function getEffectiveFeatures(): array
    {
        $status = $this->subscription_status ?? 'expired';

        if ($this->isOnActiveTrial()) {
            return self::getAllAvailableFeatureKeys();
        }

        if ($status !== 'active') {
            return [];
        }

        $rawFeatures = $this->getAttribute('enabled_features')
            ?? $this->enabled_features
            ?? $this->getAttribute('modules')
            ?? $this->getAttribute('features')
            ?? $this->modules
            ?? $this->features
            ?? null;

        if ($rawFeatures === null) {
            $tenantData = $this->data ?? [];
            if (is_string($tenantData)) {
                $tenantData = json_decode($tenantData, true) ?? [];
            }
            if (is_array($tenantData)) {
                $rawFeatures = $tenantData['enabled_features'] ?? $tenantData['modules'] ?? $tenantData['features'] ?? null;
            }
        }

        if (is_string($rawFeatures)) {
            $rawFeatures = json_decode($rawFeatures, true);
        }

        if (is_array($rawFeatures)) {
            return array_values($rawFeatures);
        }

        $this->loadMissing('plan');
        if ($this->plan && $this->plan->features) {
            $planFeatures = is_array($this->plan->features)
                ? $this->plan->features
                : (json_decode($this->plan->features, true) ?? []);

            return is_array($planFeatures) ? array_values($planFeatures) : [];
        }

        return ['pos'];
    }

    /**
     * Sprawdza, czy tenant ma dostęp do podanej funkcji (wspiera okres próbny i datę wygaśnięcia).
     */
    public function hasFeature(string $feature): bool
    {
        return in_array($feature, $this->getEffectiveFeatures(), true);
    }

    /**
     * Zwraca URL do pliku ze storage tenanta (ignoruje gotowe linki http/https i duplikaty prefiksów).
     */
    public static function asset(string $path): string
    {
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        $clean = ltrim($path, '/');

        if (str_starts_with($clean, 'tenantasset/')) {
            return url('/' . $clean);
        }

        if (str_starts_with($clean, 'storage/')) {
            $clean = substr($clean, 8);
        }

        $tenant = tenant();
        if (!$tenant) {
            return asset('storage/' . $clean);
        }

        return url("/tenantasset/{$clean}");
    }
}