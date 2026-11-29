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
        // 1. Bezpieczne usunięcie bazy danych zapytaniem IF EXISTS (nie wyrzuci błędu 1008, gdy baza nie istnieje)
        $dbName = $this->tenancy_db_name ?? ('tenant_' . $this->id);
        try {
            DB::statement("DROP DATABASE IF EXISTS `{$dbName}`");
        } catch (\Throwable $e) {
            // Ignorujemy ew. błędy brakującej bazy
        }

        // 2. Usunięcie katalogów z plikami tenanta ze storage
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

        // 3. Usunięcie powiązanych domen
        $this->domains()->delete();

        // 4. Usunięcie wpisu tenanta z bazy centralnej
        try {
            $this->delete();
        } catch (\Throwable $e) {
            // Jeśli event listener Tenancy rzuci błąd przy ponownej próbie usunięcia usuniętej bazy,
            // usuwamy rekord bezpośrednio z tabeli centralnej 'tenants'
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
     * Sprawdza, czy tenant ma dostęp do podanej funkcji (wspiera okres próbny i datę wygaśnięcia).
     */
    public function hasFeature(string $feature): bool
    {
        $status = $this->subscription_status ?? 'expired';
        $isOnTrial = in_array($status, ['on_trial', 'trialing'], true);

        // Jeśli subskrypcja nie jest aktywna ani w trakcie okresu próbnego -> brak dostępu
        if ($status !== 'active' && !$isOnTrial) {
            return false;
        }

        // 🛡️ W trakcie okresu próbnego (trial) udostępniamy pełny pakiet funkcji
        if ($isOnTrial) {
            return true;
        }

        // 🛡️ Automatyczne dociągnięcie planu, jeśli relacja nie została wcześniej załadowana
        $this->loadMissing('plan');

        if (!$this->plan) {
            return false;
        }

        $features = $this->plan->features ?? [];

        if (is_string($features)) {
            $features = json_decode($features, true) ?? [];
        }

        return is_array($features) && in_array($feature, $features, true);
    }

    /**
     * Zwraca URL do pliku ze storage tenanta
     */
    public static function asset(string $path): string
    {
        $tenant = tenant();
        if (!$tenant) {
            return asset($path);
        }

        return url("/tenantasset/{$path}");
    }
}