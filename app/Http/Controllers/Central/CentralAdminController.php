<?php

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Controller;
use App\Models\CentralSetting;
use App\Models\Tenant;
use App\Models\TenantDomain;
use App\Models\TenantUsageStat;
use App\Models\SystemModule;
use App\Models\EmailTemplate;
use App\Models\GlobalAnnouncement;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionCoupon;
use App\Models\SuperAdminAuditLog;
use App\Models\SuperAdmin;
use App\Services\DomainVerificationService;
use App\Services\SaaSMailer;
use App\Services\InvoiceService;
use App\Services\KsefInvoiceService;
use App\Services\TenantDatabaseBackupService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class CentralAdminController extends Controller
{
    private function getCentralHost(): string
    {
        return config('tenancy.central_domains')[0]
            ?? parse_url(config('app.url'), PHP_URL_HOST)
            ?? 'ingastro.pl';
    }

    /**
     * Główny dashboard Super Admina z podglądem lokali, analityką SaaS, modułami, kuponami, fakturami, KSeF, domenami, komunikatami, audytem, systemem i bazami danych
     */
    public function index(Request $request)
    {
        $status = $request->get('status', 'active'); // 'active' lub 'archived'

        $modules = SystemModule::on('mysql')->orderBy('sort_order', 'asc')->get();
        $emailTemplates = EmailTemplate::on('mysql')->get();
        $allActiveModuleKeys = $modules->where('is_active', true)->pluck('key')->values()->toArray();

        $announcementModel = GlobalAnnouncement::on('mysql')->latest('id')->first();
        $announcement = $announcementModel ? [
            'id'             => $announcementModel->id,
            'title'          => $announcementModel->title,
            'message'        => $announcementModel->message,
            'type'           => $announcementModel->type,
            'link_text'      => $announcementModel->link_text ?? '',
            'link_url'       => $announcementModel->link_url ?? '',
            'is_active'      => (bool) $announcementModel->is_active,
            'is_dismissible' => (bool) $announcementModel->is_dismissible,
            'expires_at'     => $announcementModel->expires_at ? $announcementModel->expires_at->format('Y-m-d\TH:i') : '',
        ] : [
            'id'             => null,
            'title'          => '',
            'message'        => '',
            'type'           => 'info',
            'link_text'      => '',
            'link_url'       => '',
            'is_active'      => false,
            'is_dismissible' => true,
            'expires_at'     => '',
        ];

        $usageStatsMap = TenantUsageStat::on('mysql')->get()->keyBy('tenant_id');

        $query = Tenant::on('mysql')->with(['domains']);

        if ($status === 'archived') {
            $query->archived();
        } else {
            $query->active();
        }

        $tenants = $query->get()->map(function ($tenant) use ($allActiveModuleKeys, $usageStatsMap) {
            $subStatus = $tenant->subscription_status ?? 'active';
            $isTrial = in_array($subStatus, ['trialing', 'on_trial'], true);

            if ($isTrial && $tenant->isOnActiveTrial()) {
                $enabledFeatures = $allActiveModuleKeys;
            } else {
                $enabledFeatures = $tenant->enabled_features ?? ['pos', 'shop', 'kds'];
                if (is_string($enabledFeatures)) {
                    $enabledFeatures = json_decode($enabledFeatures, true) ?? ['pos', 'shop', 'kds'];
                }
            }

            $daysInArchive = $tenant->archived_at ? (int) $tenant->archived_at->diffInDays(now()) : 0;
            $daysLeft = max(0, 60 - $daysInArchive);

            $endsAtCarbon = $tenant->subscription_ends_at
                ? (is_string($tenant->subscription_ends_at)
                    ? \Illuminate\Support\Carbon::parse($tenant->subscription_ends_at)
                    : $tenant->subscription_ends_at)
                : null;

            $daysToExpire = $endsAtCarbon ? (int) now()->startOfDay()->diffInDays($endsAtCarbon->copy()->startOfDay(), false) : null;

            $restaurantDetails = [
                'restaurant_name' => $tenant->id,
                'admin_name'      => '',
                'email'           => '',
                'phone'           => '',
            ];

            try {
                $tenant->run(function () use (&$restaurantDetails) {
                    $admin = \App\Models\User::where('role', 'admin')->first();
                    $name  = DB::table('system_settings')->where('key', 'restaurant_name')->value('value');
                    $phone = DB::table('system_settings')->where('key', 'phone')->value('value');

                    if ($admin) {
                        $restaurantDetails['admin_name'] = $admin->name;
                        $restaurantDetails['email']      = $admin->email;
                    }
                    if ($name) {
                        $restaurantDetails['restaurant_name'] = $name;
                    }
                    if ($phone) {
                        $restaurantDetails['phone'] = $phone;
                    }
                });
            } catch (\Throwable $e) {
            }

            $stat = $usageStatsMap->get((string) $tenant->id);
            $primaryDomain = $tenant->getPrimaryDomainName() ?? $tenant->domains->first()?->domain;

            return [
                'id'                   => $tenant->id,
                'domain'               => $primaryDomain,
                'system_subdomain'     => $tenant->getSystemSubdomainName(),
                'domains_count'        => $tenant->domains->count(),
                'subscription_status'  => $subStatus,
                'subscription_ends_at' => $endsAtCarbon ? $endsAtCarbon->format('Y-m-d') : '',
                'days_to_expire'       => $daysToExpire,
                'enabled_features'     => array_values((array) $enabledFeatures),
                'company_name'         => $tenant->company_name ?? '',
                'nip'                  => $tenant->nip ?? '',
                'address'              => $tenant->address ?? '',
                'postal_code'          => $tenant->postal_code ?? '',
                'city'                 => $tenant->city ?? '',
                'restaurant_name'      => $restaurantDetails['restaurant_name'],
                'admin_name'           => $restaurantDetails['admin_name'],
                'email'                => $restaurantDetails['email'],
                'phone'                => $restaurantDetails['phone'],
                'created_at'           => $tenant->created_at ? $tenant->created_at->format('Y-m-d') : null,
                'archived_at'          => $tenant->archived_at ? $tenant->archived_at->format('Y-m-d H:i') : null,
                'days_left_to_purge'   => $daysLeft,
                'usage'                => $stat ? [
                    'orders_total'        => $stat->orders_total,
                    'orders_last_7d'      => $stat->orders_last_7d,
                    'orders_last_30d'     => $stat->orders_last_30d,
                    'gmv_last_30d'        => (float) $stat->gmv_last_30d,
                    'orders_pos_30d'      => $stat->orders_pos_30d,
                    'orders_shop_30d'     => $stat->orders_shop_30d,
                    'orders_pyszne_30d'   => $stat->orders_pyszne_30d,
                    'last_order_at'       => $stat->last_order_at ? $stat->last_order_at->diffForHumans() : 'Brak zamówień',
                    'last_login_at'       => $stat->last_login_at ? $stat->last_login_at->diffForHumans() : 'Brak danych',
                    'products_count'      => $stat->products_count,
                    'users_count'         => $stat->users_count,
                    'onboarding_progress' => $stat->onboarding_progress,
                    'sms_sent_month'      => $stat->sms_sent_month,
                    'fiscal_errors_24h'   => $stat->fiscal_errors_24h,
                    'storage_mb'          => $stat->storage_mb,
                    'health_score'        => $stat->health_score,
                    'upsell_suggestion'   => $stat->upsell_suggestion,
                    'aggregated_at'       => $stat->aggregated_at ? $stat->aggregated_at->format('Y-m-d H:i') : null,
                ] : null,
            ];
        });

        $allTenantsCollection = Tenant::on('mysql')->with('domains')->orderBy('id')->get();
        $allTenantsMap = $allTenantsCollection->keyBy('id');

        // Etap 13: Lista domen systemowych i własnych (Custom Domains) wraz ze stanem DNS & SSL
        $domains = collect();
        try {
            $domains = TenantDomain::on('mysql')
                ->orderBy('tenant_id')
                ->orderByDesc('is_primary')
                ->orderBy('id')
                ->get()
                ->map(function (TenantDomain $dom) use ($allTenantsMap) {
                    $t = $allTenantsMap->get((string) $dom->tenant_id);
                    $cnameTarget = $t ? $t->getSystemSubdomainName() : '';

                    return [
                        'id'                 => $dom->id,
                        'tenant_id'          => (string) $dom->tenant_id,
                        'company_name'       => $t?->company_name ?: (string) $dom->tenant_id,
                        'domain'             => $dom->domain,
                        'type'               => $dom->type ?? TenantDomain::TYPE_SUBDOMAIN,
                        'is_primary'         => (bool) $dom->is_primary,
                        'cname_target'       => $cnameTarget,
                        'dns_status'         => $dom->dns_status ?? TenantDomain::DNS_PENDING,
                        'dns_checked_at'     => $dom->dns_checked_at ? $dom->dns_checked_at->format('Y-m-d H:i') : null,
                        'dns_records'        => $dom->dns_records ?? ['cname' => [], 'a' => [], 'aaaa' => []],
                        'ssl_status'         => $dom->ssl_status ?? TenantDomain::SSL_PENDING,
                        'ssl_issuer'         => $dom->ssl_issuer,
                        'ssl_expires_at'     => $dom->ssl_expires_at ? $dom->ssl_expires_at->format('Y-m-d') : null,
                        'ssl_days_remaining' => $dom->ssl_days_remaining,
                        'last_error'         => $dom->last_error,
                        'created_at'         => $dom->created_at ? $dom->created_at->format('Y-m-d') : '—',
                    ];
                })
                ->values();
        } catch (\Throwable $e) {
            // Kolumny Etapu 13 mogą jeszcze nie istnieć przed uruchomieniem migracji
        }

        $centralHost = $this->getCentralHost();
        $domainConfig = [
            'central_host' => $centralHost,
            'server_ipv4'  => gethostbyname($centralHost) !== $centralHost ? gethostbyname($centralHost) : null,
        ];

        $invoices = SubscriptionInvoice::on('mysql')
            ->orderByDesc('created_at')
            ->limit(250)
            ->get()
            ->map(function ($inv) use ($allTenantsMap) {
                $t = $allTenantsMap->get((string) $inv->tenant_id);
                if ($t && !$inv->relationLoaded('tenant')) {
                    $inv->setRelation('tenant', $t);
                }

                $gross = (float) ($inv->amount_gross ?? $inv->amount ?? 0);
                $net   = (float) ($inv->amount_net ?? round($gross / 1.23, 2));
                $vat   = (float) ($inv->amount_vat > 0 ? $inv->amount_vat : round($gross - $net, 2));
                $nip   = $inv->nip ?? $t?->nip ?? '';

                return [
                    'id'                    => $inv->id,
                    'number'                => $inv->number ?? ('FV/' . $inv->id),
                    'tenant_id'             => (string) $inv->tenant_id,
                    'company_name'          => $inv->company_name ?? $t?->company_name ?? $inv->tenant_id,
                    'nip'                   => $nip !== '' ? $nip : '—',
                    'description'           => $inv->plan_name ?? $inv->description ?? $inv->title ?? 'Subskrypcja SaaS InGastro',
                    'amount_net'            => $net,
                    'amount_vat'            => $vat,
                    'amount_gross'          => $gross,
                    'status'                => $inv->status ?? 'paid',
                    'issued_at'             => ($inv->issued_at ?? $inv->created_at)?->format('Y-m-d'),
                    'month_key'             => ($inv->issued_at ?? $inv->created_at)?->format('Y-m'),
                    'ksef_status'           => $inv->ksef_status ?? SubscriptionInvoice::KSEF_STATUS_NOT_SENT,
                    'ksef_status_label'     => $inv->getKsefStatusLabel(),
                    'ksef_reference_number' => $inv->ksef_reference_number,
                    'ksef_sent_at'          => $inv->ksef_sent_at ? $inv->ksef_sent_at->format('Y-m-d H:i') : null,
                    'ksef_upo_received_at'  => $inv->ksef_upo_received_at ? $inv->ksef_upo_received_at->format('Y-m-d H:i') : null,
                    'ksef_error'            => $inv->ksef_error,
                    'can_send_ksef'         => $inv->canSendToKsef(),
                    'has_ksef_xml'          => !empty($inv->ksef_xml_path) || $inv->canSendToKsef() || $inv->isKsefAccepted(),
                    'has_ksef_upo'          => !empty($inv->ksef_upo_path),
                ];
            })
            ->values();

        $runtimeKsef = CentralSetting::getKsefRuntimeConfig();
        $sellerRuntime = $runtimeKsef['seller'];
        $ksefRuntime = $runtimeKsef['ksef'];
        $rawToken = (string) ($ksefRuntime['token'] ?? '');
        $maskedToken = '';
        if ($rawToken !== '') {
            $maskedToken = mb_strlen($rawToken) >= 10
                ? mb_substr($rawToken, 0, 6) . '••••••••' . mb_substr($rawToken, -4)
                : '••••••••••••';
        }

        $ksefConfig = [
            'enabled'             => (bool) ($ksefRuntime['enabled'] ?? true),
            'env'                 => (string) ($ksefRuntime['env'] ?? 'test'),
            'has_token'           => (bool) ($ksefRuntime['has_token'] ?? false),
            'token_masked'        => $maskedToken,
            'auto_send'           => (bool) ($ksefRuntime['auto_send'] ?? false),
            'pkwiu'               => (string) ($ksefRuntime['pkwiu'] ?? '62.01.11.0'),
            'vat_rate'            => (int) ($ksefRuntime['vat_rate'] ?? 23),
            'seller_name'         => (string) ($sellerRuntime['name'] ?? ''),
            'seller_nip'          => (string) ($sellerRuntime['nip'] ?? ''),
            'seller_address'      => (string) ($sellerRuntime['address'] ?? ''),
            'seller_postal_code'  => (string) ($sellerRuntime['postal_code'] ?? ''),
            'seller_city'         => (string) ($sellerRuntime['city'] ?? ''),
            'seller_country'      => (string) ($sellerRuntime['country_code'] ?? 'PL'),
            'seller_bank_account' => (string) ($sellerRuntime['bank_account'] ?? ''),
            'seller_email'        => (string) ($sellerRuntime['email'] ?? ''),
        ];

        // Etap 10: Kody rabatowe i promocje subskrypcyjne
        $coupons = collect();
        try {
            $coupons = SubscriptionCoupon::on('mysql')
                ->orderByDesc('is_active')
                ->orderByDesc('id')
                ->get()
                ->map(function ($coupon) {
                    return [
                        'id'                 => $coupon->id,
                        'code'               => $coupon->code,
                        'name'               => $coupon->name,
                        'discount_type'      => $coupon->discount_type,
                        'discount_value'     => (float) $coupon->discount_value,
                        'duration_months'    => $coupon->duration_months,
                        'max_uses'           => $coupon->max_uses,
                        'used_count'         => (int) $coupon->used_count,
                        'applicable_modules' => $coupon->applicable_modules ?? [],
                        'valid_from'         => $coupon->valid_from ? $coupon->valid_from->format('Y-m-d') : '',
                        'valid_until'        => $coupon->valid_until ? $coupon->valid_until->format('Y-m-d') : '',
                        'is_active'          => (bool) $coupon->is_active,
                        'is_currently_valid' => $coupon->isValid(),
                        'created_at'         => $coupon->created_at ? $coupon->created_at->format('Y-m-d') : '—',
                    ];
                })
                ->values();
        } catch (\Throwable $e) {
        }

        // Etap 11: Bazy danych tenantów, zajętość przestrzeni i kopie zapasowe SQL / SQL.GZ
        $databaseBackups = TenantDatabaseBackupService::listBackups();
        $backupsByTenant = collect($databaseBackups)->groupBy('tenant_id');

        $centralDbName = (string) config('database.connections.mysql.database', 'ingastro');
        $tenantDbNames = $allTenantsCollection
            ->map(fn ($t) => $t->tenancy_db_name ?: ('tenant_' . $t->id))
            ->push($centralDbName)
            ->unique()
            ->values()
            ->toArray();

        $dbSizeMap = TenantDatabaseBackupService::getDatabasesSizeMap($tenantDbNames);

        $tenantDatabases = $allTenantsCollection->map(function ($t) use ($dbSizeMap, $usageStatsMap, $backupsByTenant) {
            $tenantId = (string) $t->id;
            $dbName = $t->tenancy_db_name ?: ('tenant_' . $tenantId);
            $stat = $usageStatsMap->get($tenantId);
            $tenantBackups = $backupsByTenant->get($tenantId, collect());
            $latestBackup = $tenantBackups->first();

            return [
                'tenant_id'           => $tenantId,
                'company_name'        => $t->company_name ?: $tenantId,
                'subscription_status' => $t->subscription_status ?? 'active',
                'is_archived'         => $t->archived_at !== null,
                'db_name'             => $dbName,
                'db_size_mb'          => (float) ($dbSizeMap[$dbName] ?? 0),
                'storage_mb'          => (float) ($stat?->storage_mb ?? 0),
                'orders_total'        => (int) ($stat?->orders_total ?? 0),
                'backups_count'       => $tenantBackups->count(),
                'last_backup_at'      => $latestBackup['created_at'] ?? null,
            ];
        })->values();

        $databaseOps = [
            'central_db_name'       => $centralDbName,
            'central_db_size_mb'    => (float) ($dbSizeMap[$centralDbName] ?? 0),
            'total_db_size_mb'      => round($tenantDatabases->sum('db_size_mb'), 2),
            'total_storage_mb'      => round($tenantDatabases->sum('storage_mb'), 2),
            'total_backups_size_mb' => round(collect($databaseBackups)->sum('size_mb'), 2),
            'tenants'               => $tenantDatabases,
            'backups'               => $databaseBackups,
        ];

        $reminderLogs = DB::connection('mysql')
            ->table('subscription_reminder_logs')
            ->orderByDesc('created_at')
            ->limit(100)
            ->get()
            ->map(function ($log) {
                return [
                    'id'              => $log->id,
                    'tenant_id'       => $log->tenant_id,
                    'reminder_type'   => $log->reminder_type,
                    'target_end_date' => $log->target_end_date,
                    'sent_to_email'   => $log->sent_to_email,
                    'sent_at'         => $log->created_at
                        ? \Illuminate\Support\Carbon::parse($log->created_at)->format('Y-m-d H:i')
                        : '—',
                ];
            })
            ->values();

        $auditLogs = collect();
        try {
            $auditLogs = SuperAdminAuditLog::on('mysql')
                ->orderByDesc('id')
                ->limit(250)
                ->get()
                ->map(function ($log) {
                    return [
                        'id'          => $log->id,
                        'admin_email' => $log->admin_email,
                        'action'      => $log->action,
                        'target_type' => $log->target_type,
                        'target_id'   => $log->target_id,
                        'summary'     => $log->summary,
                        'changes'     => $log->changes,
                        'ip_address'  => $log->ip_address,
                        'created_at'  => $log->created_at ? $log->created_at->format('Y-m-d H:i:s') : '—',
                    ];
                })
                ->values();
        } catch (\Throwable $e) {
        }

        // Etap 9: Telemetria kolejek (jobs / failed_jobs) oraz kondycji infrastruktury
        $pendingJobsCount = 0;
        $failedJobs = collect();
        try {
            if (Schema::connection('mysql')->hasTable('jobs')) {
                $pendingJobsCount = DB::connection('mysql')->table('jobs')->count();
            }
            if (Schema::connection('mysql')->hasTable('failed_jobs')) {
                $failedJobs = DB::connection('mysql')
                    ->table('failed_jobs')
                    ->orderByDesc('failed_at')
                    ->limit(50)
                    ->get()
                    ->map(function ($job) {
                        $payload = json_decode($job->payload ?? '{}', true) ?: [];
                        $jobName = $payload['displayName'] ?? ($payload['job'] ?? 'Nieznane zadanie');
                        $lines = explode("\n", (string) ($job->exception ?? ''));
                        $firstLine = trim($lines[0] ?? 'Brak opisu wyjątku');

                        return [
                            'id'                => $job->id,
                            'uuid'              => $job->uuid ?? null,
                            'connection'        => $job->connection ?? 'database',
                            'queue'             => $job->queue ?? 'default',
                            'job_name'          => $jobName,
                            'exception_summary' => Str::limit($firstLine, 180),
                            'exception_full'    => Str::limit((string) ($job->exception ?? ''), 4000),
                            'failed_at'         => $job->failed_at
                                ? \Illuminate\Support\Carbon::parse($job->failed_at)->format('Y-m-d H:i:s')
                                : '—',
                        ];
                    })
                    ->values();
            }
        } catch (\Throwable $e) {
        }

        $lastAggregatedAt = TenantUsageStat::on('mysql')->max('aggregated_at');
        $lastReminderSentAt = DB::connection('mysql')->table('subscription_reminder_logs')->max('created_at');

        $demoLogPath = storage_path('logs/demo-reset.log');
        $lastDemoResetAt = File::exists($demoLogPath)
            ? \Illuminate\Support\Carbon::createFromTimestamp(File::lastModified($demoLogPath))->format('Y-m-d H:i')
            : null;

        $fiscalAlertTenants = $usageStatsMap
            ->except(['demo'])
            ->filter(fn ($stat) => (int) $stat->fiscal_errors_24h > 0)
            ->map(function ($stat) use ($allTenantsMap) {
                $t = $allTenantsMap->get((string) $stat->tenant_id);
                return [
                    'tenant_id'         => (string) $stat->tenant_id,
                    'company_name'      => $t?->company_name ?: (string) $stat->tenant_id,
                    'fiscal_errors_24h' => (int) $stat->fiscal_errors_24h,
                    'last_order_at'     => $stat->last_order_at ? $stat->last_order_at->diffForHumans() : 'Brak danych',
                    'aggregated_at'     => $stat->aggregated_at ? $stat->aggregated_at->format('Y-m-d H:i') : '—',
                ];
            })
            ->sortByDesc('fiscal_errors_24h')
            ->values();

        // Etap 14: Alerty z zadania CRON monitorującego certyfikaty SSL i delegację DNS lokali
        $domainAuditCache = Cache::get('central_domains_audit_summary', []);
        $lastDomainAuditAt = $domainAuditCache['ran_at'] ?? null;

        $domainAlerts = collect();
        try {
            $domainAlerts = TenantDomain::on('mysql')
                ->whereHas('tenant', fn ($q) => $q->whereNull('archived_at')->where('id', '!=', 'demo'))
                ->where(function ($q) {
                    $q->where('dns_status', '!=', TenantDomain::DNS_VERIFIED)
                        ->orWhereNotIn('ssl_status', [TenantDomain::SSL_ACTIVE]);
                })
                ->orderByRaw("CASE WHEN ssl_status = 'error' OR dns_status IN ('error', 'mismatch') THEN 0 WHEN ssl_status = 'expiring' THEN 1 ELSE 2 END")
                ->orderBy('ssl_expires_at')
                ->get()
                ->map(function (TenantDomain $dom) use ($allTenantsMap) {
                    $t = $allTenantsMap->get((string) $dom->tenant_id);

                    return [
                        'id'                 => $dom->id,
                        'tenant_id'          => (string) $dom->tenant_id,
                        'company_name'       => $t?->company_name ?: (string) $dom->tenant_id,
                        'domain'             => $dom->domain,
                        'type'               => $dom->type ?? TenantDomain::TYPE_SUBDOMAIN,
                        'dns_status'         => $dom->dns_status ?? TenantDomain::DNS_PENDING,
                        'ssl_status'         => $dom->ssl_status ?? TenantDomain::SSL_PENDING,
                        'ssl_issuer'         => $dom->ssl_issuer,
                        'ssl_expires_at'     => $dom->ssl_expires_at ? $dom->ssl_expires_at->format('Y-m-d') : null,
                        'ssl_days_remaining' => $dom->ssl_days_remaining,
                        'dns_checked_at'     => $dom->dns_checked_at ? $dom->dns_checked_at->format('Y-m-d H:i') : null,
                        'last_error'         => $dom->last_error,
                    ];
                })
                ->values();
        } catch (\Throwable $e) {
        }

        $vpsDiagnostics = app(\App\Services\VpsHealthService::class)->getVpsAndAuditData();

        $systemHealth = [
            'php_version'          => PHP_VERSION,
            'laravel_version'      => app()->version(),
            'queue_driver'         => config('queue.default', 'sync'),
            'cache_driver'         => config('cache.default', 'file'),
            'app_env'              => config('app.env', 'production'),
            'pending_jobs_count'   => $pendingJobsCount,
            'failed_jobs_count'    => $failedJobs->count(),
            'failed_jobs'          => $failedJobs,
            'fiscal_alert_tenants' => $fiscalAlertTenants,
            'domain_alerts'        => $domainAlerts,
            'domain_alerts_count'  => $domainAlerts->count(),
            'last_domain_audit_at' => $lastDomainAuditAt,
            'last_aggregated_at'   => $lastAggregatedAt ? \Illuminate\Support\Carbon::parse($lastAggregatedAt)->format('Y-m-d H:i') : null,
            'last_reminder_at'     => $lastReminderSentAt ? \Illuminate\Support\Carbon::parse($lastReminderSentAt)->format('Y-m-d H:i') : null,
            'last_demo_reset_at'   => $lastDemoResetAt,
            'demo_exists'          => Tenant::on('mysql')->where('id', 'demo')->exists(),
            'archived_count'       => Tenant::on('mysql')->archived()->count(),
            'vps'                  => $vpsDiagnostics['vps'],
            'services_ping'        => $vpsDiagnostics['services_ping'],
            'backup_audit'         => $vpsDiagnostics['backup_audit'],
            'production_checks'    => $vpsDiagnostics['production_checks'],
        ];

        $allActiveTenants = Tenant::on('mysql')->active()->where('id', '!=', 'demo')->get();
        $paidTenants = $allActiveTenants->where('subscription_status', 'active');

        $totalMrr = $paidTenants->sum(function ($t) use ($modules) {
            $features = is_string($t->enabled_features)
                ? (json_decode($t->enabled_features, true) ?? [])
                : ($t->enabled_features ?? []);
            return $modules->whereIn('key', $features)->sum('price_monthly');
        });

        $moduleBreakdown = $modules->map(function ($mod) use ($paidTenants, $allActiveTenants) {
            $paidCount = $paidTenants->filter(function ($t) use ($mod) {
                $features = is_string($t->enabled_features)
                    ? (json_decode($t->enabled_features, true) ?? [])
                    : ($t->enabled_features ?? []);
                return in_array($mod->key, $features, true);
            })->count();

            $adoptionPercent = $allActiveTenants->count() > 0
                ? (int) round(($paidCount / $allActiveTenants->count()) * 100)
                : 0;

            return [
                'key'              => $mod->key,
                'name'             => $mod->name,
                'price_monthly'    => (float) $mod->price_monthly,
                'paid_tenants'     => $paidCount,
                'adoption_percent' => $adoptionPercent,
                'module_mrr'       => (float) ($paidCount * $mod->price_monthly),
            ];
        })->sortByDesc('module_mrr')->values();

        $prodStats = $usageStatsMap->except(['demo']);
        $totalGmv30d = (float) $prodStats->sum('gmv_last_30d');
        $totalOrders30d = (int) $prodStats->sum('orders_last_30d');
        $totalSmsMonth = (int) $prodStats->sum('sms_sent_month');
        $totalFiscalErrors = (int) $prodStats->sum('fiscal_errors_24h');
        $atRiskCount = $prodStats->where('health_score', '<', 40)->count();

        $currentAdmin = auth('super_admin')->user();

        $teamMembers = $currentAdmin?->isOwner()
        ? SuperAdmin::on('mysql')
        ->orderBy('role')
        ->orderBy('id')
        ->get(['id', 'name', 'email', 'role', 'is_active', 'two_factor_confirmed_at', 'last_login_at'])
        ->map(fn ($m) => [
            'id'            => $m->id,
            'name'          => $m->name,
            'email'         => $m->email,
            'role'          => $m->role,
            'is_active'     => (bool) $m->is_active,
            'has_2fa'       => $m->two_factor_confirmed_at !== null,
            'last_login_at' => $m->last_login_at?->format('Y-m-d H:i') ?? 'Nigdy',
        ])
        ->values()
    : [];

        return Inertia::render('Central/Admin/Dashboard', [
            // Etap 18: Stripe Billing, Webhooki & Dunning
            'stripeConfig' => [
                'secret_configured'  => ! empty(config('services.stripe.secret')),
                'secret_masked'      => config('services.stripe.secret')
                    ? substr((string) config('services.stripe.secret'), 0, 8) . '••••' . substr((string) config('services.stripe.secret'), -4)
                    : null,
                'mode'               => str_starts_with((string) config('services.stripe.secret'), 'sk_live_')
                    ? 'live'
                    : (! empty(config('services.stripe.secret')) ? 'test' : 'none'),
                'webhook_configured' => ! empty(config('services.stripe.webhook_secret')),
                'webhook_url'        => url('/stripe/webhook'),
                'grace_period_days'  => (int) config('services.stripe.grace_period_days', 7),
                'auto_ksef_queue'    => (bool) config('services.stripe.auto_ksef_queue', false),
            ],
            'stripeWebhookEvents' => \Illuminate\Support\Facades\Schema::connection('mysql')->hasTable('stripe_webhook_events')
                ? \Illuminate\Support\Facades\DB::connection('mysql')
                    ->table('stripe_webhook_events')
                    ->orderByDesc('processed_at')
                    ->limit(50)
                    ->get()
                    ->map(fn ($e) => [
                        'id'              => $e->id,
                        'stripe_event_id' => $e->stripe_event_id,
                        'event_type'      => $e->event_type,
                        'tenant_id'       => $e->tenant_id,
                        'status'          => $e->status,
                        'error_message'   => $e->error_message,
                        'processed_at'    => $e->processed_at
                            ? \Illuminate\Support\Carbon::parse($e->processed_at)->format('Y-m-d H:i')
                            : '—',
                    ])->values()
                : [],
            'dunningTenants' => \App\Models\Tenant::on('mysql')
                ->whereIn('subscription_status', ['past_due', 'suspended'])
                ->orderBy('grace_period_ends_at')
                ->get()
                ->map(fn ($t) => [
                    'id'                   => $t->id,
                    'company_name'         => $t->company_name ?: (string) $t->id,
                    'subscription_status'  => $t->subscription_status,
                    'dunning_attempts'     => (int) ($t->dunning_attempts ?? 0),
                    'grace_period_ends_at' => $t->grace_period_ends_at
                        ? \Illuminate\Support\Carbon::parse($t->grace_period_ends_at)->format('Y-m-d H:i')
                        : null,
                    'last_payment_error'   => $t->last_payment_error,
                ])->values(),

            'analytics' => app(\App\Services\SaasAnalyticsService::class)->getMetrics(12),
            'industryTemplates' => \App\Services\TenantIndustryTemplateService::getTemplatesCatalog(),
            'currentAdminRole' => $currentAdmin?->role ?? 'support',
            'teamMembers'      => $teamMembers,
            'alertRecipients' => \App\Models\AlertRecipient::on('mysql')->orderBy('id')->get()->map(fn ($r) => [
                    'id'                => $r->id,
                    'name'              => $r->name,
                    'email'             => $r->email,
                    'subscribed_events' => $r->subscribed_events ?? [],
                    'is_active'         => (bool) $r->is_active,
                    'last_notified_at'  => $r->last_notified_at?->format('Y-m-d H:i') ?? 'Nigdy',
                ])->values(),
                'alertLogs' => \App\Models\AlertLog::on('mysql')->orderByDesc('sent_at')->limit(50)->get()->map(fn ($l) => [
                    'id'              => $l->id,
                    'event_type'      => $l->event_type,
                    'severity'        => $l->severity,
                    'recipient_email' => $l->recipient_email,
                    'subject'         => $l->subject,
                    'sent_at'         => $l->sent_at?->format('Y-m-d H:i') ?? '—',
                ])->values(),
                'alertEventTypes' => \App\Models\AlertRecipient::EVENT_TYPES,
            'tenants'          => $tenants,
            'domains'          => $domains,
            'domainConfig'     => $domainConfig,
            'modules'          => $modules,
            'moduleBreakdown'  => $moduleBreakdown,
            'emailTemplates'   => $emailTemplates,
            'reminderLogs'     => $reminderLogs,
            'auditLogs'        => $auditLogs,
            'systemHealth'     => $systemHealth,
            'databaseOps'      => $databaseOps,
            'announcement'     => $announcement,
            'invoices'         => $invoices,
            'ksefConfig'       => $ksefConfig,
            'coupons'          => $coupons,
            'currentTab'       => $status,
            'lastAggregatedAt' => $lastAggregatedAt ? \Illuminate\Support\Carbon::parse($lastAggregatedAt)->format('Y-m-d H:i') : null,
            'stats'            => [
                'total_tenants'        => Tenant::on('mysql')->where('id', '!=', 'demo')->count(),
                'active_subscriptions' => $paidTenants->count(),
                'trial_tenants'        => $allActiveTenants->whereIn('subscription_status', ['trialing', 'on_trial'])->count(),
                'archived_tenants'     => Tenant::on('mysql')->archived()->count(),
                'monthly_mrr'          => (float) $totalMrr,
                'gmv_30d'              => $totalGmv30d,
                'orders_30d'           => $totalOrders30d,
                'sms_sent_month'       => $totalSmsMonth,
                'fiscal_errors_24h'    => $totalFiscalErrors,
                'at_risk_tenants'      => $atRiskCount,
            ]
        ]);
    }

    /**
     * Etap 14: Ręczne uruchomienie zadania weryfikującego DNS i ważność certyfikatów SSL lokali
     */
    public function runDomainsAudit(Request $request)
    {
        $singleDomain = $request->input('domain');
        $params = $singleDomain ? ['--domain' => (string) $singleDomain] : [];

        Artisan::call('domains:verify', $params);
        $output = trim(Artisan::output());

        // Aktualizacja podsumowania dla kafelka System Health w Dashboardzie HQ
        $activeDomains = TenantDomain::on('mysql')
            ->whereHas('tenant', fn ($q) => $q->whereNull('archived_at')->where('id', '!=', 'demo'))
            ->get();

        $stats = [
            'checked'      => $activeDomains->count(),
            'healthy'      => $activeDomains->where('dns_status', TenantDomain::DNS_VERIFIED)->where('ssl_status', TenantDomain::SSL_ACTIVE)->count(),
            'expiring_ssl' => $activeDomains->where('ssl_status', 'expiring')->count(),
            'ssl_errors'   => $activeDomains->whereIn('ssl_status', ['error', TenantDomain::SSL_PENDING])->count(),
            'dns_issues'   => $activeDomains->where('dns_status', '!=', TenantDomain::DNS_VERIFIED)->count(),
        ];

        Cache::put('central_domains_audit_summary', [
            'ran_at' => now()->format('Y-m-d H:i'),
            'stats'  => $stats,
        ], now()->addDays(7));

        SuperAdminAuditLog::record(
            'system.domains_audit_manual',
            $singleDomain
                ? "Ręcznie uruchomiono weryfikację DNS & SSL dla domeny {$singleDomain}"
                : 'Ręcznie uruchomiono audyt DNS & SSL wszystkich aktywnych lokali (domains:verify)',
            'system',
            $singleDomain ?: 'domains:verify',
            ['output' => Str::limit($output ?: 'OK', 1500)]
        );

        return redirect()->back()->with(
            'success',
            "Audyt DNS & SSL zakończony: sprawdzono {$stats['checked']} domen (OK: {$stats['healthy']}, wygasający SSL: {$stats['expiring_ssl']}, błędy SSL: {$stats['ssl_errors']}, problemy DNS: {$stats['dns_issues']})."
        );
    }

    /**
     * Etap 13: Przypisanie nowej własnej domeny (Custom Domain) do wybranego lokalu i uruchomienie testu DNS/SSL
     */
    public function storeDomain(Request $request)
    {
        $normalized = DomainVerificationService::normalizeDomain((string) $request->input('domain', ''));
        $request->merge(['domain' => $normalized]);

        $validated = $request->validate([
            'tenant_id'  => ['required', 'string', 'exists:mysql.tenants,id'],
            'domain'     => [
                'required',
                'string',
                'max:190',
                'regex:/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/',
                Rule::unique('mysql.domains', 'domain'),
            ],
            'is_primary' => ['boolean'],
        ], [
            'domain.regex'  => 'Podaj poprawną nazwę domeny (np. zamow.mojarestauracja.pl lub mojarestauracja.pl).',
            'domain.unique' => 'Ta domena jest już przypisana do innego lokalu w systemie.',
        ]);

        if ($validated['tenant_id'] === 'demo') {
            return redirect()->back()->with('error', 'Nie można przypisywać własnych domen do środowiska demonstracyjnego (demo).');
        }

        // Blokada dodawania domen centralnych jako domen własnych tenanta
        foreach (config('tenancy.central_domains', ['localhost', '127.0.0.1']) as $centralHost) {
            $centralHost = DomainVerificationService::normalizeDomain((string) $centralHost);
            if ($centralHost !== '' && ($normalized === $centralHost || str_ends_with($normalized, '.' . $centralHost))) {
                return redirect()->back()->withErrors([
                    'domain' => "Domena {$normalized} należy do puli domen systemowych platformy ({$centralHost}).",
                ]);
            }
        }

        $tenant = Tenant::on('mysql')->findOrFail($validated['tenant_id']);
        $makePrimary = $request->boolean('is_primary', false);

        if ($makePrimary) {
            TenantDomain::on('mysql')
                ->where('tenant_id', (string) $tenant->id)
                ->update(['is_primary' => false]);
        }

        $domainRecord = TenantDomain::on('mysql')->create([
            'tenant_id'  => (string) $tenant->id,
            'domain'     => $normalized,
            'type'       => TenantDomain::TYPE_CUSTOM,
            'is_primary' => $makePrimary,
            'dns_status' => TenantDomain::DNS_PENDING,
            'ssl_status' => TenantDomain::SSL_PENDING,
        ]);

        $verification = DomainVerificationService::verifyDomain($domainRecord);

        SuperAdminAuditLog::record(
            'domain.custom_added',
            "Przypisano własną domenę {$normalized} do lokalu {$tenant->id} (DNS: {$verification['dns_status']}, SSL: {$verification['ssl_status']})",
            'domain',
            $normalized,
            [
                'tenant_id'  => (string) $tenant->id,
                'domain'     => $normalized,
                'is_primary' => $makePrimary,
                'dns_status' => $verification['dns_status'],
                'ssl_status' => $verification['ssl_status'],
            ]
        );

        return redirect()->back()->with('success', "Domena {$normalized} została dodana. {$verification['message']}");
    }

    /**
     * Etap 13: Diagnostyka rekordów DNS oraz certyfikatu SSL/TLS dla pojedynczej domeny
     */
    public function verifyDomain($domainId)
    {
        $domain = TenantDomain::on('mysql')->with('tenant')->findOrFail($domainId);
        $result = DomainVerificationService::verifyDomain($domain);

        SuperAdminAuditLog::record(
            'domain.verified',
            "Sprawdzono DNS & SSL dla domeny {$domain->domain} (DNS: {$result['dns_status']}, SSL: {$result['ssl_status']})",
            'domain',
            $domain->domain,
            [
                'tenant_id'  => (string) $domain->tenant_id,
                'dns_status' => $result['dns_status'],
                'ssl_status' => $result['ssl_status'],
            ]
        );

        return redirect()->back()->with('success', $result['message']);
    }

    /**
     * Etap 13: Zbiorcza weryfikacja DNS oraz SSL dla wszystkich domen na platformie
     */
    public function verifyAllDomains()
    {
        $summary = DomainVerificationService::verifyAllDomains();

        SuperAdminAuditLog::record(
            'domain.verified_all',
            "Wykonano zbiorczy audyt DNS & SSL dla {$summary['checked']} domen (poprawne: {$summary['verified']}, wymagające uwagi: {$summary['issues']})",
            'domain',
            'all',
            $summary
        );

        return redirect()->back()->with(
            'success',
            "Audyt DNS & SSL zakończony: sprawdzono {$summary['checked']} domen (aktywne: {$summary['verified']}, oczekujące/ostrzeżenia: {$summary['issues']})."
        );
    }

    /**
     * Etap 13: Ustawienie wybranej domeny jako domeny głównej (Primary) dla lokalu
     */
    public function setPrimaryDomain($domainId)
    {
        $domain = TenantDomain::on('mysql')->findOrFail($domainId);

        TenantDomain::on('mysql')
            ->where('tenant_id', (string) $domain->tenant_id)
            ->update(['is_primary' => false]);

        $domain->update(['is_primary' => true]);

        SuperAdminAuditLog::record(
            'domain.primary_set',
            "Ustawiono domenę {$domain->domain} jako główną (Primary) dla lokalu {$domain->tenant_id}",
            'domain',
            $domain->domain,
            ['tenant_id' => (string) $domain->tenant_id]
        );

        return redirect()->back()->with('success', "Domena {$domain->domain} jest teraz domeną główną lokalu {$domain->tenant_id}.");
    }

    /**
     * Etap 13: Odpięcie własnej domeny (Custom Domain) od lokalu
     */
    public function destroyDomain($domainId)
    {
        $domain = TenantDomain::on('mysql')->findOrFail($domainId);

        if ($domain->isSubdomain()) {
            return redirect()->back()->with('error', 'Nie można usunąć podstawowej subdomeny systemowej lokalu.');
        }

        $tenantId = (string) $domain->tenant_id;
        $hostname = $domain->domain;
        $wasPrimary = (bool) $domain->is_primary;

        $domain->delete();

        if ($wasPrimary) {
            $fallbackDomain = TenantDomain::on('mysql')
                ->where('tenant_id', $tenantId)
                ->orderBy('id')
                ->first();

            if ($fallbackDomain) {
                $fallbackDomain->update(['is_primary' => true]);
            }
        }

        SuperAdminAuditLog::record(
            'domain.custom_deleted',
            "Odpięto własną domenę {$hostname} od lokalu {$tenantId}",
            'domain',
            $hostname,
            ['tenant_id' => $tenantId]
        );

        return redirect()->back()->with('success', "Własna domena {$hostname} została usunięta z lokalu {$tenantId}.");
    }

    /**
     * Etap 12: Zapis ustawień Sprzedawcy (wystawcy faktur SaaS) oraz bramki KSeF FA(3) w bazie centralnej
     */
    public function updateKsefSettings(Request $request)
    {
        $request->merge([
            'seller_nip'          => preg_replace('/\D+/', '', (string) $request->input('seller_nip', '')),
            'seller_bank_account' => preg_replace('/\s+/', '', (string) $request->input('seller_bank_account', '')),
            'seller_country'      => strtoupper(trim((string) $request->input('seller_country', 'PL'))),
        ]);

        $validated = $request->validate([
            'seller_name'         => ['required', 'string', 'max:255'],
            'seller_nip'          => ['required', 'string', 'regex:/^[0-9]{10}$/'],
            'seller_address'      => ['required', 'string', 'max:255'],
            'seller_postal_code'  => ['required', 'string', 'max:12'],
            'seller_city'         => ['required', 'string', 'max:120'],
            'seller_country'      => ['required', 'string', 'size:2'],
            'seller_bank_account' => ['nullable', 'string', 'max:34'],
            'seller_email'        => ['nullable', 'email', 'max:255'],
            'ksef_enabled'        => ['boolean'],
            'ksef_env'            => ['required', 'in:test,demo,prod'],
            'ksef_token'          => ['nullable', 'string', 'max:1000'],
            'clear_ksef_token'    => ['boolean'],
            'ksef_auto_send'      => ['boolean'],
            'ksef_pkwiu'          => ['nullable', 'string', 'max:30'],
            'ksef_vat_rate'       => ['required', 'integer', 'in:0,5,8,23'],
        ], [
            'seller_nip.regex' => 'NIP sprzedawcy musi składać się z dokładnie 10 cyfr.',
        ]);

        if (
            $validated['ksef_env'] === 'prod'
            && !$request->boolean('clear_ksef_token')
            && trim((string) ($validated['ksef_token'] ?? '')) === ''
        ) {
            $currentRuntime = CentralSetting::getKsefRuntimeConfig();
            if (!($currentRuntime['ksef']['has_token'] ?? false)) {
                return redirect()->back()->withErrors([
                    'ksef_token' => 'Dla środowiska produkcyjnego (PROD) podanie tokena autoryzacyjnego KSeF jest wymagane.',
                ]);
            }
        }

        CentralSetting::saveKsefAndSellerSettings([
            ...$validated,
            'ksef_enabled'     => $request->boolean('ksef_enabled', true),
            'ksef_auto_send'   => $request->boolean('ksef_auto_send', false),
            'clear_ksef_token' => $request->boolean('clear_ksef_token', false),
        ]);

        SuperAdminAuditLog::record(
            'invoice.ksef_settings_updated',
            "Zaktualizowano dane wystawcy faktur ({$validated['seller_name']}, NIP: {$validated['seller_nip']}) oraz ustawienia KSeF (środowisko: {$validated['ksef_env']})",
            'settings',
            'ksef',
            [
                'seller_name'    => $validated['seller_name'],
                'seller_nip'     => $validated['seller_nip'],
                'ksef_enabled'   => $request->boolean('ksef_enabled', true),
                'ksef_env'       => $validated['ksef_env'],
                'ksef_auto_send' => $request->boolean('ksef_auto_send', false),
                'token_changed'  => trim((string) ($validated['ksef_token'] ?? '')) !== '' || $request->boolean('clear_ksef_token'),
            ]
        );

        return redirect()->back()->with('success', 'Dane sprzedawcy oraz ustawienia KSeF zostały zapisane.');
    }

    /**
     * Etap 12: Test połączenia z bramką KSeF MF dla aktualnie zapisanych ustawień
     */
    public function testKsefConnection()
    {
        try {
            $result = KsefInvoiceService::testConnection();

            SuperAdminAuditLog::record(
                'invoice.ksef_connection_tested',
                "Przetestowano połączenie z KSeF ({$result['env']}, tryb: {$result['mode']}, czas: {$result['latency_ms']} ms) — wynik OK",
                'settings',
                'ksef_test',
                [
                    'env'        => $result['env'],
                    'mode'       => $result['mode'],
                    'seller_nip' => $result['seller_nip'],
                    'latency_ms' => $result['latency_ms'],
                ]
            );

            return redirect()->back()->with('success', $result['message']);
        } catch (\Throwable $e) {
            SuperAdminAuditLog::record(
                'invoice.ksef_connection_failed',
                "Nieudany test połączenia z KSeF: {$e->getMessage()}",
                'settings',
                'ksef_test',
                ['error' => $e->getMessage()]
            );

            return redirect()->back()->with('error', 'Test połączenia z KSeF nie powiódł się: ' . $e->getMessage());
        }
    }

    /**
     * Etap 12: Wysyłka pojedynczej faktury subskrypcyjnej do KSeF (FA(3))
     */
    public function sendInvoiceToKsef($invoiceId)
    {
        $invoice = SubscriptionInvoice::on('mysql')->with('tenant')->findOrFail($invoiceId);

        try {
            $result = KsefInvoiceService::sendInvoice($invoice);

            SuperAdminAuditLog::record(
                'invoice.ksef_sent',
                "Wysłano fakturę {$invoice->number} do KSeF (status: {$result['status']}, nr KSeF: " . ($result['ksef_reference_number'] ?? '—') . ')',
                'invoice',
                (string) $invoice->id,
                [
                    'invoice_number'        => $invoice->number,
                    'ksef_status'           => $result['status'],
                    'ksef_reference_number' => $result['ksef_reference_number'] ?? null,
                ]
            );

            return redirect()->back()->with('success', $result['message']);
        } catch (\Throwable $e) {
            SuperAdminAuditLog::record(
                'invoice.ksef_error',
                "Błąd wysyłki faktury {$invoice->number} do KSeF: {$e->getMessage()}",
                'invoice',
                (string) $invoice->id,
                [
                    'invoice_number' => $invoice->number,
                    'error'          => $e->getMessage(),
                ]
            );

            return redirect()->back()->with('error', "Błąd KSeF dla faktury {$invoice->number}: {$e->getMessage()}");
        }
    }

    /**
     * Etap 12: Zbiorcza wysyłka faktur do KSeF (wybrane ID lub wszystkie niewysłane z danego miesiąca)
     */
    public function sendInvoicesBatchToKsef(Request $request)
    {
        $validated = $request->validate([
            'invoice_ids'   => ['nullable', 'array'],
            'invoice_ids.*' => ['integer'],
            'month'         => ['nullable', 'regex:/^\d{4}-\d{2}$/'],
        ]);

        $query = SubscriptionInvoice::on('mysql')
            ->with('tenant')
            ->whereIn('ksef_status', [
                SubscriptionInvoice::KSEF_STATUS_NOT_SENT,
                SubscriptionInvoice::KSEF_STATUS_ERROR,
            ]);

        if (!empty($validated['invoice_ids'])) {
            $query->whereIn('id', $validated['invoice_ids']);
        } elseif (!empty($validated['month'])) {
            $start = \Illuminate\Support\Carbon::createFromFormat('Y-m', $validated['month'])->startOfMonth();
            $end = $start->copy()->endOfMonth();
            $query->where(function ($q) use ($start, $end) {
                $q->whereBetween('issued_at', [$start, $end])
                    ->orWhere(function ($sub) use ($start, $end) {
                        $sub->whereNull('issued_at')->whereBetween('created_at', [$start, $end]);
                    });
            });
        }

        $invoices = $query->orderBy('id')->get();

        if ($invoices->isEmpty()) {
            return redirect()->back()->with('error', 'Brak kwalifikujących się faktur do wysyłki KSeF w wybranym zakresie.');
        }

        $summary = KsefInvoiceService::sendBatch($invoices);

        SuperAdminAuditLog::record(
            'invoice.ksef_batch_sent',
            "Zbiorcza wysyłka faktur do KSeF: wysłano {$summary['sent']}, pominięto {$summary['skipped']}, błędów " . count($summary['errors']),
            'invoice',
            'batch',
            [
                'month'   => $validated['month'] ?? 'all',
                'sent'    => $summary['sent'],
                'skipped' => $summary['skipped'],
                'errors'  => array_slice($summary['errors'], 0, 10),
            ]
        );

        if (!empty($summary['errors']) && $summary['sent'] === 0) {
            return redirect()->back()->with('error', 'Błąd wysyłki KSeF: ' . implode(' | ', array_slice($summary['errors'], 0, 3)));
        }

        $message = "Wysyłka zbiorcza KSeF zakończona: przyjęto {$summary['sent']} faktur.";
        if ($summary['skipped'] > 0) {
            $message .= " Pominięto (brak poprawnego NIP): {$summary['skipped']}.";
        }
        if (!empty($summary['errors'])) {
            $message .= ' Błędy (' . count($summary['errors']) . '): ' . implode(' | ', array_slice($summary['errors'], 0, 2));
        }

        return redirect()->back()->with('success', $message);
    }

    /**
     * Etap 12: Sprawdzenie statusu przetwarzania faktury w KSeF i pobranie UPO
     */
    public function checkInvoiceKsefUpo($invoiceId)
    {
        $invoice = SubscriptionInvoice::on('mysql')->with('tenant')->findOrFail($invoiceId);

        try {
            $result = KsefInvoiceService::checkStatusAndFetchUpo($invoice);

            if ($result['status'] === 'accepted') {
                SuperAdminAuditLog::record(
                    'invoice.ksef_upo_fetched',
                    "Pobrano UPO z KSeF dla faktury {$invoice->number} (nr KSeF: " . ($result['ksef_reference_number'] ?? '—') . ')',
                    'invoice',
                    (string) $invoice->id
                );
            }

            return redirect()->back()->with('success', $result['message']);
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', "Nie udało się pobrać statusu/UPO KSeF dla {$invoice->number}: {$e->getMessage()}");
        }
    }

    /**
     * Etap 12: Pobranie struktury e-Faktury XML FA(3)
     */
    public function downloadInvoiceKsefXml($invoiceId)
    {
        $invoice = SubscriptionInvoice::on('mysql')->with('tenant')->findOrFail($invoiceId);

        try {
            $xmlPath = KsefInvoiceService::resolveOrGenerateXmlPath($invoice);
            $safeFilename = str_replace(['/', '\\', ' '], '_', (string) $invoice->number) . '_FA3.xml';

            return response()->download($xmlPath, $safeFilename, [
                'Content-Type' => 'application/xml; charset=UTF-8',
            ]);
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', "Nie udało się wygenerować pliku XML FA(3): {$e->getMessage()}");
        }
    }

    /**
     * Etap 12: Pobranie Urzędowego Poświadczenia Odbioru (UPO XML) z KSeF
     */
    public function downloadInvoiceKsefUpo($invoiceId)
    {
        $invoice = SubscriptionInvoice::on('mysql')->findOrFail($invoiceId);
        $upoPath = KsefInvoiceService::resolveUpoPath($invoice);

        if (!$upoPath) {
            return redirect()->back()->with('error', "Brak zapisanego pliku UPO dla faktury {$invoice->number}. Najpierw wyślij fakturę do KSeF lub odśwież jej status.");
        }

        $safeFilename = str_replace(['/', '\\', ' '], '_', (string) $invoice->number) . '_UPO.xml';

        return response()->download($upoPath, $safeFilename, [
            'Content-Type' => 'application/xml; charset=UTF-8',
        ]);
    }

    /**
     * Etap 12: Eksport rejestru sprzedaży VAT do pliku CSV dla wybranego miesiąca (YYYY-MM)
     */
    public function exportInvoicesCsv(Request $request)
    {
        $validated = $request->validate([
            'month' => ['nullable', 'regex:/^\d{4}-\d{2}$/'],
        ]);

        $month = $validated['month'] ?? now()->format('Y-m');
        $export = KsefInvoiceService::exportCsv($month);

        SuperAdminAuditLog::record(
            'invoice.exported_csv',
            "Wygenerowano eksport księgowy CSV rejestru sprzedaży za okres {$month} ({$export['filename']})",
            'invoice',
            $month
        );

        return response($export['content'], 200, [
            'Content-Type'        => $export['mime'],
            'Content-Disposition' => 'attachment; filename="' . $export['filename'] . '"',
        ]);
    }

    /**
     * Etap 12: Eksport pliku kontrolnego JPK_FA(4) XML dla wybranego miesiąca (YYYY-MM)
     */
    public function exportInvoicesJpkFa(Request $request)
    {
        $validated = $request->validate([
            'month' => ['nullable', 'regex:/^\d{4}-\d{2}$/'],
        ]);

        $month = $validated['month'] ?? now()->format('Y-m');
        $export = KsefInvoiceService::exportJpkFa($month);

        SuperAdminAuditLog::record(
            'invoice.exported_jpk_fa',
            "Wygenerowano plik JPK_FA(4) XML za okres {$month} ({$export['filename']})",
            'invoice',
            $month
        );

        return response($export['content'], 200, [
            'Content-Type'        => $export['mime'],
            'Content-Disposition' => 'attachment; filename="' . $export['filename'] . '"',
        ]);
    }

    /**
     * Etap 11: Ręczne uruchomienie pełnego backupu wszystkich baz tenantów z retencją 14 dni
     */
    public function backupAllTenants()
    {
        try {
            $exitCode = Artisan::call('tenants:backup-all', ['--retention' => 14]);
            $output = trim(Artisan::output());
            $lines = array_values(array_filter(array_map('trim', explode("\n", $output))));
            $summaryLine = !empty($lines) ? end($lines) : 'Pełny backup wszystkich baz tenantów został wykonany.';

            SuperAdminAuditLog::record(
                'database.manual_backup_all',
                "Ręcznie uruchomiono pełny backup wszystkich baz tenantów (retencja 14 dni): {$summaryLine}",
                'database',
                'tenants:backup-all',
                [
                    'exit_code' => $exitCode,
                    'output'    => Str::limit($output, 2000),
                ]
            );

            if ($exitCode !== 0) {
                return redirect()->back()->with('error', "Backup zakończył się z błędami: {$summaryLine}");
            }

            return redirect()->back()->with('success', $summaryLine);
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', 'Błąd podczas wykonywania pełnego backupu baz: ' . $e->getMessage());
        }
    }

    /**
     * Etap 11: Utworzenie skompresowanej kopii zapasowej (.sql.gz / .sql) dla wybranej bazy tenanta
     */
    public function createTenantBackup($tenantId)
    {
        $tenant = Tenant::on('mysql')->findOrFail($tenantId);

        try {
            $result = TenantDatabaseBackupService::createBackupForTenant($tenant);

            SuperAdminAuditLog::record(
                'database.backup_created',
                "Utworzono kopię zapasową {$result['filename']} dla lokalu {$tenant->id} ({$result['size_mb']} MB, metoda: {$result['method']})",
                'database',
                (string) $tenant->id,
                [
                    'filename' => $result['filename'],
                    'db_name'  => $result['db_name'],
                    'size_mb'  => $result['size_mb'],
                    'method'   => $result['method'],
                ]
            );

            return redirect()->back()->with('success', "Kopia zapasowa {$result['filename']} ({$result['size_mb']} MB) została utworzona.");
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', "Błąd podczas tworzenia kopii zapasowej dla lokalu {$tenant->id}: " . $e->getMessage());
        }
    }

    /**
     * Etap 11: Ręczne wgranie zewnętrznego pliku kopii zapasowej (.sql.gz lub .sql) do repozytorium
     */
    public function uploadTenantBackup(Request $request)
    {
        $validated = $request->validate([
            'tenant_id'   => ['required', 'string', 'exists:mysql.tenants,id'],
            'backup_file' => ['required', 'file', 'max:512000'],
        ], [
            'tenant_id.required'   => 'Wybierz docelowy lokal dla wgrywanej kopii zapasowej.',
            'tenant_id.exists'     => 'Wybrany lokal nie istnieje.',
            'backup_file.required' => 'Wybierz plik kopii zapasowej (.sql.gz lub .sql).',
            'backup_file.file'     => 'Przesłany obiekt nie jest prawidłowym plikiem.',
        ]);

        $tenant = Tenant::on('mysql')->findOrFail($validated['tenant_id']);
        $uploadedFile = $request->file('backup_file');
        $originalFilename = $uploadedFile?->getClientOriginalName() ?? 'nieznany';

        try {
            $result = TenantDatabaseBackupService::storeUploadedBackup($tenant, $uploadedFile);

            SuperAdminAuditLog::record(
                'database.backup_uploaded',
                "Wgrano ręcznie kopię zapasową {$result['filename']} dla lokalu {$tenant->id} ({$result['size_mb']} MB, plik źródłowy: {$originalFilename})",
                'database',
                (string) $tenant->id,
                [
                    'filename'      => $result['filename'],
                    'original_name' => $originalFilename,
                    'size_mb'       => $result['size_mb'],
                    'is_compressed' => $result['is_compressed'],
                ]
            );

            return redirect()->back()->with(
                'success',
                "Kopia zapasowa {$result['filename']} ({$result['size_mb']} MB) została zapisana w repozytorium dla lokalu {$tenant->id}."
            );
        } catch (\Throwable $e) {
            return redirect()->back()->with(
                'error',
                "Błąd podczas wgrywania kopii zapasowej dla lokalu {$tenant->id}: " . $e->getMessage()
            );
        }
    }

    /**
     * Etap 11: Bezpieczne odtworzenie bazy danych wybranego lokalu z pliku .sql.gz lub .sql
     */
    public function restoreTenantBackup(Request $request)
    {
        $validated = $request->validate([
            'tenant_id'         => ['required', 'string', 'exists:mysql.tenants,id'],
            'filename'          => ['required', 'string', 'max:255'],
            'confirm_tenant_id' => ['required', 'string', 'same:tenant_id'],
        ], [
            'confirm_tenant_id.same' => 'Wpisany identyfikator lokalu nie zgadza się z docelowym lokalem.',
        ]);

        $tenant = Tenant::on('mysql')->findOrFail($validated['tenant_id']);

        try {
            $result = TenantDatabaseBackupService::restoreBackupForTenant($tenant, $validated['filename']);

            SuperAdminAuditLog::record(
                'database.backup_restored',
                "Odtworzono bazę lokalu {$tenant->id} z pliku {$result['restored_file']} (metoda: {$result['method']}, kopia bezpieczeństwa: {$result['pre_restore_backup']})",
                'database',
                (string) $tenant->id,
                [
                    'restored_file'       => $result['restored_file'],
                    'db_name'             => $result['db_name'],
                    'method'              => $result['method'],
                    'pre_restore_backup'  => $result['pre_restore_backup'],
                    'pre_restore_size_mb' => $result['pre_restore_size_mb'],
                ]
            );

            try {
                Artisan::call('tenants:aggregate-stats', ['--tenant' => (string) $tenant->id]);
            } catch (\Throwable $e) {
            }

            return redirect()->back()->with(
                'success',
                "Baza lokalu {$tenant->id} została pomyślnie odtworzona z pliku {$result['restored_file']} (utworzono kopię bezpieczeństwa: {$result['pre_restore_backup']})."
            );
        } catch (\Throwable $e) {
            return redirect()->back()->with(
                'error',
                "Błąd podczas odtwarzania bazy dla lokalu {$tenant->id}: " . $e->getMessage()
            );
        }
    }

    /**
     * Etap 11: Pobranie wybranego pliku kopii zapasowej (.sql.gz lub .sql)
     */
    public function downloadTenantBackup($filename)
    {
        $path = TenantDatabaseBackupService::resolveBackupPath((string) $filename);

        if (!$path) {
            return redirect()->back()->with('error', 'Wybrany plik kopii zapasowej nie istnieje.');
        }

        $safeName = basename($path);
        $contentType = str_ends_with($safeName, '.gz') ? 'application/gzip' : 'application/sql';

        SuperAdminAuditLog::record(
            'database.backup_downloaded',
            "Pobrano plik kopii zapasowej {$safeName}",
            'database',
            $safeName
        );

        return response()->download($path, $safeName, [
            'Content-Type' => $contentType,
        ]);
    }

    /**
     * Etap 11: Usunięcie pliku kopii zapasowej (.sql.gz lub .sql)
     */
    public function deleteTenantBackup($filename)
    {
        $path = TenantDatabaseBackupService::resolveBackupPath((string) $filename);

        if (!$path) {
            return redirect()->back()->with('error', 'Wybrany plik kopii zapasowej nie istnieje.');
        }

        $safeName = basename($path);
        File::delete($path);

        SuperAdminAuditLog::record(
            'database.backup_deleted',
            "Usunięto plik kopii zapasowej {$safeName}",
            'database',
            $safeName
        );

        return redirect()->back()->with('success', "Plik kopii zapasowej {$safeName} został usunięty.");
    }

    /**
     * Etap 11: Uruchomienie migracji schematu baz danych wszystkich tenantów (tenants:migrate)
     */
    public function runTenantsMigrate()
    {
        try {
            Artisan::call('tenants:migrate', ['--force' => true]);
            $output = trim(Artisan::output());

            SuperAdminAuditLog::record(
                'database.tenants_migrated',
                'Uruchomiono migracje schematu baz danych wszystkich lokali (tenants:migrate --force)',
                'database',
                'tenants:migrate',
                ['output' => Str::limit($output ?: 'OK', 1500)]
            );

            return redirect()->back()->with('success', $output ?: 'Migracje wszystkich baz tenantów zostały pomyślnie wykonane.');
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', 'Błąd podczas wykonywania migracji tenantów: ' . $e->getMessage());
        }
    }

    /**
     * Etap 10: Utworzenie nowego kodu rabatowego / promocji subskrypcyjnej
     */
    public function storeCoupon(Request $request)
    {
        $request->merge([
            'code' => mb_strtoupper(trim((string) $request->input('code'))),
        ]);

        $validated = $request->validate([
            'code'                 => ['required', 'string', 'max:50', 'alpha_dash', Rule::unique('mysql.subscription_coupons', 'code')],
            'name'                 => ['required', 'string', 'max:150'],
            'discount_type'        => ['required', 'in:percent,fixed'],
            'discount_value'       => ['required', 'numeric', 'min:0.01'],
            'duration_months'      => ['nullable', 'integer', 'min:1', 'max:60'],
            'max_uses'             => ['nullable', 'integer', 'min:1'],
            'applicable_modules'   => ['nullable', 'array'],
            'applicable_modules.*' => ['string', 'max:50'],
            'valid_from'           => ['nullable', 'date'],
            'valid_until'          => ['nullable', 'date', 'after_or_equal:valid_from'],
            'is_active'            => ['boolean'],
        ]);

        if ($validated['discount_type'] === 'percent' && (float) $validated['discount_value'] > 100) {
            return redirect()->back()->withErrors(['discount_value' => 'Rabat procentowy nie może przekraczać 100%.']);
        }

        $coupon = SubscriptionCoupon::on('mysql')->create([
            'code'               => $validated['code'],
            'name'               => $validated['name'],
            'discount_type'      => $validated['discount_type'],
            'discount_value'     => $validated['discount_value'],
            'duration_months'    => $validated['duration_months'] ?? null,
            'max_uses'           => $validated['max_uses'] ?? null,
            'used_count'         => 0,
            'applicable_modules' => !empty($validated['applicable_modules']) ? array_values($validated['applicable_modules']) : null,
            'valid_from'         => $validated['valid_from'] ?: null,
            'valid_until'        => $validated['valid_until'] ?: null,
            'is_active'          => $request->boolean('is_active', true),
        ]);

        $discountLabel = $coupon->discount_type === 'percent'
            ? "{$coupon->discount_value}%"
            : "{$coupon->discount_value} PLN";

        SuperAdminAuditLog::record(
            'coupon.created',
            "Utworzono kod rabatowy {$coupon->code} ({$coupon->name}, zniżka: {$discountLabel})",
            'coupon',
            $coupon->code,
            [
                'code'            => $coupon->code,
                'name'            => $coupon->name,
                'discount_type'   => $coupon->discount_type,
                'discount_value'  => (float) $coupon->discount_value,
                'duration_months' => $coupon->duration_months,
                'max_uses'        => $coupon->max_uses,
                'valid_from'      => $validated['valid_from'] ?: null,
                'valid_until'     => $validated['valid_until'] ?: null,
            ]
        );

        return redirect()->back()->with('success', "Kod rabatowy {$coupon->code} został utworzony.");
    }

    /**
     * Etap 10: Aktualizacja istniejącego kodu rabatowego
     */
    public function updateCoupon(Request $request, $id)
    {
        $coupon = SubscriptionCoupon::on('mysql')->findOrFail($id);

        $request->merge([
            'code' => mb_strtoupper(trim((string) $request->input('code'))),
        ]);

        $validated = $request->validate([
            'code'                 => ['required', 'string', 'max:50', 'alpha_dash', Rule::unique('mysql.subscription_coupons', 'code')->ignore($coupon->id)],
            'name'                 => ['required', 'string', 'max:150'],
            'discount_type'        => ['required', 'in:percent,fixed'],
            'discount_value'       => ['required', 'numeric', 'min:0.01'],
            'duration_months'      => ['nullable', 'integer', 'min:1', 'max:60'],
            'max_uses'             => ['nullable', 'integer', 'min:1'],
            'applicable_modules'   => ['nullable', 'array'],
            'applicable_modules.*' => ['string', 'max:50'],
            'valid_from'           => ['nullable', 'date'],
            'valid_until'          => ['nullable', 'date', 'after_or_equal:valid_from'],
            'is_active'            => ['boolean'],
        ]);

        if ($validated['discount_type'] === 'percent' && (float) $validated['discount_value'] > 100) {
            return redirect()->back()->withErrors(['discount_value' => 'Rabat procentowy nie może przekraczać 100%.']);
        }

        $before = [
            'code'           => $coupon->code,
            'discount_type'  => $coupon->discount_type,
            'discount_value' => (float) $coupon->discount_value,
            'max_uses'       => $coupon->max_uses,
            'is_active'      => (bool) $coupon->is_active,
        ];

        $coupon->update([
            'code'               => $validated['code'],
            'name'               => $validated['name'],
            'discount_type'      => $validated['discount_type'],
            'discount_value'     => $validated['discount_value'],
            'duration_months'    => $validated['duration_months'] ?? null,
            'max_uses'           => $validated['max_uses'] ?? null,
            'applicable_modules' => !empty($validated['applicable_modules']) ? array_values($validated['applicable_modules']) : null,
            'valid_from'         => $validated['valid_from'] ?: null,
            'valid_until'        => $validated['valid_until'] ?: null,
            'is_active'          => $request->boolean('is_active', true),
        ]);

        SuperAdminAuditLog::record(
            'coupon.updated',
            "Zaktualizowano kod rabatowy {$coupon->code} ({$coupon->name})",
            'coupon',
            $coupon->code,
            [
                'before' => $before,
                'after'  => [
                    'code'           => $coupon->code,
                    'discount_type'  => $coupon->discount_type,
                    'discount_value' => (float) $coupon->discount_value,
                    'max_uses'       => $coupon->max_uses,
                    'is_active'      => (bool) $coupon->is_active,
                ],
            ]
        );

        return redirect()->back()->with('success', "Kod rabatowy {$coupon->code} został zaktualizowany.");
    }

    /**
     * Etap 10: Szybkie włączenie / wyłączenie kodu rabatowego
     */
    public function toggleCoupon($id)
    {
        $coupon = SubscriptionCoupon::on('mysql')->findOrFail($id);
        $newState = !$coupon->is_active;

        $coupon->update(['is_active' => $newState]);

        SuperAdminAuditLog::record(
            'coupon.toggled',
            ($newState ? 'Aktywowano' : 'Dezaktywowano') . " kod rabatowy {$coupon->code}",
            'coupon',
            $coupon->code,
            ['is_active' => $newState]
        );

        return redirect()->back()->with('success', "Kod {$coupon->code} został " . ($newState ? 'aktywowany' : 'dezaktywowany') . '.');
    }

    /**
     * Etap 10: Usunięcie kodu rabatowego
     */
    public function destroyCoupon($id)
    {
        $coupon = SubscriptionCoupon::on('mysql')->findOrFail($id);
        $code = $coupon->code;
        $usedCount = $coupon->used_count;

        $coupon->delete();

        SuperAdminAuditLog::record(
            'coupon.deleted',
            "Usunięto kod rabatowy {$code} (liczba wcześniejszych użyć: {$usedCount})",
            'coupon',
            $code,
            ['used_count' => $usedCount]
        );

        return redirect()->back()->with('success', "Kod rabatowy {$code} został usunięty.");
    }

    /**
     * Ponowienie pojedynczego nieudanego zadania z kolejki (failed_jobs)
     */
    public function retryFailedJob($id)
    {
        Artisan::call('queue:retry', ['id' => [(string) $id]]);

        SuperAdminAuditLog::record(
            'system.job_retried',
            "Ponowiono nieudane zadanie w kolejce (ID: {$id})",
            'queue',
            (string) $id
        );

        return redirect()->back()->with('success', "Zadanie #{$id} zostało przywrócone do kolejki.");
    }

    /**
     * Ponowienie wszystkich nieudanych zadań z kolejki
     */
    public function retryAllFailedJobs()
    {
        Artisan::call('queue:retry', ['id' => ['all']]);

        SuperAdminAuditLog::record(
            'system.jobs_retried_all',
            'Ponowiono wszystkie nieudane zadania w kolejce (queue:retry all)',
            'queue',
            'all'
        );

        return redirect()->back()->with('success', 'Wszystkie nieudane zadania zostały przywrócone do kolejki.');
    }

    /**
     * Usunięcie pojedynczego nieudanego zadania z kolejki
     */
    public function forgetFailedJob($id)
    {
        Artisan::call('queue:forget', ['id' => (string) $id]);

        SuperAdminAuditLog::record(
            'system.job_forgotten',
            "Usunięto nieudane zadanie z kolejki (ID: {$id})",
            'queue',
            (string) $id
        );

        return redirect()->back()->with('success', "Nieudane zadanie #{$id} zostało usunięte.");
    }

    /**
     * Wyczyszczenie całej tabeli nieudanych zadań (queue:flush)
     */
    public function flushFailedJobs()
    {
        Artisan::call('queue:flush');

        SuperAdminAuditLog::record(
            'system.jobs_flushed',
            'Wyczyszczono wszystkie nieudane zadania z kolejki (queue:flush)',
            'queue',
            'flush'
        );

        return redirect()->back()->with('success', 'Lista nieudanych zadań została wyczyszczona.');
    }

    /**
     * Ręczne uruchomienie czyszczenia przeterminowanych lokali w archiwum (> 60 dni)
     */
    public function runPurgeArchived()
    {
        Artisan::call('tenants:purge-archived');
        $output = trim(Artisan::output());

        SuperAdminAuditLog::record(
            'system.purge_archived',
            'Ręcznie uruchomiono czyszczenie przeterminowanego archiwum lokali',
            'system',
            'tenants:purge-archived',
            ['output' => $output ?: 'OK']
        );

        return redirect()->back()->with('success', $output ?: 'Procedura czyszczenia archiwum została wykonana.');
    }

    /**
     * Ręczne uruchomienie nocnej weryfikacji statusów subskrypcji (app:check-subscriptions)
     */
    public function runCheckSubscriptions()
    {
        Artisan::call('app:check-subscriptions');
        $output = trim(Artisan::output());

        SuperAdminAuditLog::record(
            'system.check_subscriptions',
            'Ręcznie uruchomiono weryfikację statusów subskrypcji (app:check-subscriptions)',
            'system',
            'app:check-subscriptions',
            ['output' => $output ?: 'OK']
        );

        return redirect()->back()->with('success', $output ?: 'Weryfikacja statusów subskrypcji została wykonana.');
    }

    /**
     * Ręczne zresetowanie lokalu demonstracyjnego (demo:reset)
     */
    public function runDemoReset()
    {
        Artisan::call('demo:reset');
        $output = trim(Artisan::output());

        try {
            $logLine = '[' . now()->format('Y-m-d H:i:s') . '] [HQ Manual] ' . ($output ?: 'Demo reset completed') . PHP_EOL;
            File::append(storage_path('logs/demo-reset.log'), $logLine);
        } catch (\Throwable $e) {
        }

        SuperAdminAuditLog::record(
            'system.demo_reset',
            'Ręcznie zresetowano środowisko demonstracyjne (demo:reset)',
            'system',
            'demo:reset',
            ['output' => $output ?: 'OK']
        );

        return redirect()->back()->with('success', $output ?: 'Środowisko demonstracyjne (demo) zostało pomyślnie zresetowane.');
    }

    /**
     * Masowa wysyłka wiadomości e-mail (mailing) do wybranych lub posegmentowanych lokali
     */
    public function broadcastEmail(Request $request)
    {
        $validated = $request->validate([
            'recipient_mode' => ['required', 'in:all_active,paid,trial,at_risk,selected'],
            'selected_ids'   => ['nullable', 'array'],
            'selected_ids.*' => ['string'],
            'subject'        => ['required', 'string', 'max:255'],
            'body'           => ['required', 'string', 'max:20000'],
            'is_test'        => ['boolean'],
            'test_email'     => ['nullable', 'required_if:is_test,true', 'email', 'max:255'],
        ]);

        $renderContent = function (string $template, array $vars): string {
            foreach ($vars as $key => $value) {
                $template = str_replace('{{' . $key . '}}', (string) $value, $template);
            }
            return $template;
        };

        $formatHtmlBody = function (string $rawBody): string {
            if ($rawBody === strip_tags($rawBody)) {
                return '<div style="font-family: sans-serif; font-size: 14px; line-height: 1.6; color: #1e293b;">'
                    . nl2br(e($rawBody))
                    . '</div>';
            }
            return $rawBody;
        };

        if ($request->boolean('is_test')) {
            $sampleVars = [
                'admin_name'      => 'Jan Kowalski (Test)',
                'restaurant_name' => 'Przykładowa Restauracja',
                'company_name'    => 'Restauracja Testowa Sp. z o.o.',
                'nip'             => '1234567890',
                'login_url'       => config('app.url') . '/login',
                'expires_at'      => now()->addDays(14)->format('d.m.Y'),
            ];

            $finalSubject = '[TEST] ' . $renderContent($validated['subject'], $sampleVars);
            $finalHtml    = $formatHtmlBody($renderContent($validated['body'], $sampleVars));

            Mail::html($finalHtml, function ($message) use ($validated, $finalSubject) {
                $message->to($validated['test_email'])->subject($finalSubject);
            });

            return redirect()->back()->with('success', "Wiadomość testowa została wysłana na adres {$validated['test_email']}.");
        }

        $query = Tenant::on('mysql')
            ->with('domains')
            ->active()
            ->where('id', '!=', 'demo');

        $mode = $validated['recipient_mode'];

        if ($mode === 'paid') {
            $query->where('subscription_status', 'active');
        } elseif ($mode === 'trial') {
            $query->whereIn('subscription_status', ['trialing', 'on_trial']);
        } elseif ($mode === 'at_risk') {
            $atRiskIds = TenantUsageStat::on('mysql')
                ->where('health_score', '<', 40)
                ->pluck('tenant_id')
                ->toArray();
            $query->whereIn('id', $atRiskIds);
        } elseif ($mode === 'selected') {
            $ids = $validated['selected_ids'] ?? [];
            if (empty($ids)) {
                return redirect()->back()->with('error', 'Nie zaznaczono żadnego lokalu do wysyłki.');
            }
            $query->whereIn('id', $ids);
        }

        $tenants = $query->get();
        $scheme = parse_url(config('app.url'), PHP_URL_SCHEME) ?: 'https';

        $sentCount = 0;
        $skippedCount = 0;

        foreach ($tenants as $tenant) {
            $contact = [
                'admin_name'      => 'Właściciel',
                'restaurant_name' => $tenant->company_name ?: (string) $tenant->id,
                'email'           => null,
            ];

            try {
                $tenant->run(function () use (&$contact) {
                    $admin = \App\Models\User::where('role', 'admin')->first();
                    if ($admin) {
                        $contact['admin_name'] = $admin->name;
                        $contact['email']      = $admin->email;
                    }
                    $name = DB::table('system_settings')->where('key', 'restaurant_name')->value('value');
                    if ($name) {
                        $contact['restaurant_name'] = $name;
                    }
                });
            } catch (\Throwable $e) {
            }

            if (empty($contact['email'])) {
                $skippedCount++;
                continue;
            }

            $domain = $tenant->getPrimaryDomainName() ?? $tenant->domains->first()?->domain;
            $expiresAt = $tenant->subscription_ends_at
                ? \Illuminate\Support\Carbon::parse($tenant->subscription_ends_at)->format('d.m.Y')
                : 'bezterminowo';

            $vars = [
                'admin_name'      => $contact['admin_name'],
                'restaurant_name' => $contact['restaurant_name'],
                'company_name'    => $tenant->company_name ?? $contact['restaurant_name'],
                'nip'             => $tenant->nip ?? '—',
                'login_url'       => $domain ? "{$scheme}://{$domain}/login" : config('app.url'),
                'expires_at'      => $expiresAt,
            ];

            $finalSubject = $renderContent($validated['subject'], $vars);
            $finalHtml    = $formatHtmlBody($renderContent($validated['body'], $vars));

            try {
                Mail::html($finalHtml, function ($message) use ($contact, $finalSubject) {
                    $message->to($contact['email'], $contact['admin_name'])->subject($finalSubject);
                });
                $sentCount++;
            } catch (\Throwable $e) {
                $skippedCount++;
            }
        }

        SuperAdminAuditLog::record(
            'tenant.broadcast_email',
            "Wysłano masowy mailing \"{$validated['subject']}\" (grupa: {$mode}, wysłano: {$sentCount}, pominięto: {$skippedCount})",
            'mailing',
            $mode,
            [
                'recipient_mode' => $mode,
                'subject'        => $validated['subject'],
                'sent_count'     => $sentCount,
                'skipped_count'  => $skippedCount,
                'selected_ids'   => $mode === 'selected' ? ($validated['selected_ids'] ?? []) : null,
            ]
        );

        $msg = "Mailing zakończony: wysłano {$sentCount} wiadomości.";
        if ($skippedCount > 0) {
            $msg .= " Pominięto (brak e-maila lub błąd): {$skippedCount}.";
        }

        return redirect()->back()->with('success', $msg);
    }

    /**
     * Ręczne uruchomienie sprawdzania wygasających subskrypcji i wysyłki przypomnień
     */
    public function runExpirationCheck()
    {
        Artisan::call('tenants:check-expiring-subscriptions');
        $output = trim(Artisan::output());

        SuperAdminAuditLog::record(
            'system.expiration_check',
            'Ręcznie uruchomiono sprawdzanie wygasających subskrypcji i przypomnień',
            'system',
            'tenants:check-expiring-subscriptions',
            ['output' => $output ?: 'OK']
        );

        return redirect()->back()->with('success', $output ?: 'Sprawdzanie wygasających subskrypcji zostało wykonane.');
    }

    /**
     * Pobranie pliku PDF wybranej faktury VAT z poziomu Super Admin HQ
     */
    public function downloadInvoice($invoiceId)
    {
        $invoice = SubscriptionInvoice::on('mysql')->findOrFail($invoiceId);
        $safeFilename = str_replace(['/', '\\'], '_', $invoice->number ?? "faktura_{$invoice->id}") . '.pdf';

        if (!empty($invoice->pdf_path)) {
            $normalizedPath = ltrim($invoice->pdf_path, '/');

            if (file_exists($invoice->pdf_path)) {
                return response()->download($invoice->pdf_path, $safeFilename);
            }
            if (file_exists(storage_path($normalizedPath))) {
                return response()->download(storage_path($normalizedPath), $safeFilename);
            }
            if (file_exists(storage_path('app/' . $normalizedPath))) {
                return response()->download(storage_path('app/' . $normalizedPath), $safeFilename);
            }
            if (Storage::disk('local')->exists($normalizedPath)) {
                return Storage::disk('local')->download($normalizedPath, $safeFilename);
            }
            if (Storage::disk('public')->exists($normalizedPath)) {
                return Storage::disk('public')->download($normalizedPath, $safeFilename);
            }
        }

        $candidatePaths = [
            storage_path("app/invoices/{$safeFilename}"),
            storage_path("app/private/invoices/{$safeFilename}"),
            storage_path("app/public/invoices/{$safeFilename}"),
        ];

        foreach ($candidatePaths as $path) {
            if (file_exists($path)) {
                return response()->download($path, $safeFilename);
            }
        }

        if (method_exists(InvoiceService::class, 'generatePdfForInvoice')) {
            $generatedPath = InvoiceService::generatePdfForInvoice($invoice);
            if ($generatedPath && file_exists($generatedPath)) {
                return response()->download($generatedPath, $safeFilename);
            }
        }

        if (class_exists(\Barryvdh\DomPDF\Facade\Pdf::class)) {
            $tenant = Tenant::on('mysql')->find($invoice->tenant_id);
            $viewName = collect(['pdf.subscription-invoice', 'pdf.invoice', 'invoices.pdf'])
                ->first(fn ($v) => view()->exists($v));

            if ($viewName) {
                $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView($viewName, [
                    'invoice' => $invoice,
                    'tenant'  => $tenant,
                ]);

                return $pdf->download($safeFilename);
            }
        }

        return redirect()->back()->with('error', "Nie znaleziono pliku PDF dla faktury {$invoice->number} (sprawdź pdf_path w tabeli subscription_invoices lub metodę generowania w InvoiceService).");
    }

    /**
     * Ręczne wystawienie faktury VAT dla wybranego lokalu z poziomu Super Admin HQ
     */
    public function issueManualInvoice(Request $request)
    {
        $validated = $request->validate([
            'tenant_id'   => ['required', 'string', 'exists:mysql.tenants,id'],
            'description' => ['required', 'string', 'max:255'],
            'amount'      => ['nullable', 'numeric', 'min:0.01'],
            'send_email'  => ['boolean'],
        ]);

        $tenant = Tenant::on('mysql')->findOrFail($validated['tenant_id']);

        $result = InvoiceService::createInvoiceForTenant(
            $tenant,
            $validated['description'],
            isset($validated['amount']) ? (float) $validated['amount'] : null
        );

        SuperAdminAuditLog::record(
            'invoice.manual_issued',
            "Wystawiono ręcznie fakturę {$result['invoice']->number} dla lokalu {$tenant->id} ({$result['invoice']->amount_gross} PLN brutto)",
            'invoice',
            (string) $result['invoice']->id,
            [
                'tenant_id'      => (string) $tenant->id,
                'invoice_number' => $result['invoice']->number,
                'description'    => $validated['description'],
                'amount_gross'   => (float) $result['invoice']->amount_gross,
                'ksef_status'    => $result['invoice']->ksef_status,
                'send_email'     => $request->boolean('send_email', true),
            ]
        );

        if ($request->boolean('send_email', true)) {
            $adminEmail = null;
            $adminName = 'Właściciel';
            $restaurantName = $tenant->id;

            try {
                $tenant->run(function () use (&$adminEmail, &$adminName, &$restaurantName) {
                    $admin = \App\Models\User::where('role', 'admin')->first();
                    if ($admin) {
                        $adminEmail = $admin->email;
                        $adminName = $admin->name;
                    }
                    $name = DB::table('system_settings')->where('key', 'restaurant_name')->value('value');
                    if ($name) {
                        $restaurantName = $name;
                    }
                });
            } catch (\Throwable $e) {
            }

            if ($adminEmail) {
                $attachments = !empty($result['pdf_path']) && file_exists($result['pdf_path'])
                    ? [$result['pdf_path']]
                    : [];

                SaaSMailer::send('invoice_generated', $adminEmail, [
                    'admin_name'      => $adminName,
                    'restaurant_name' => $restaurantName,
                    'company_name'    => $tenant->company_name ?? $restaurantName,
                    'nip'             => $tenant->nip ?? '—',
                    'invoice_number'  => $result['invoice']->number,
                    'invoice_amount'  => number_format((float) $result['invoice']->amount_gross, 2, ',', ' ') . ' PLN',
                ], $attachments);
            }
        }

        return redirect()->back()->with('success', "Faktura {$result['invoice']->number} została wystawiona dla lokalu {$tenant->id}.");
    }

    /**
     * Zapis lub wyłączenie globalnego komunikatu wyświetlanego wszystkim lokalom
     */
    public function updateAnnouncement(Request $request)
    {
        $validated = $request->validate([
            'title'          => ['required', 'string', 'max:150'],
            'message'        => ['required', 'string', 'max:1000'],
            'type'           => ['required', 'in:info,success,warning,danger'],
            'link_text'      => ['nullable', 'string', 'max:60'],
            'link_url'       => ['nullable', 'url', 'max:255'],
            'is_active'      => ['boolean'],
            'is_dismissible' => ['boolean'],
            'expires_at'     => ['nullable', 'date'],
        ]);

        $record = GlobalAnnouncement::on('mysql')->latest('id')->first();
        $oldState = $record ? [
            'title'     => $record->title,
            'type'      => $record->type,
            'is_active' => (bool) $record->is_active,
        ] : null;

        if ($record) {
            $record->update($validated);
        } else {
            $record = GlobalAnnouncement::on('mysql')->create($validated);
        }

        $isActive = $request->boolean('is_active');

        SuperAdminAuditLog::record(
            'announcement.updated',
            ($isActive ? 'Opublikowano' : 'Zapisano jako nieaktywny') . " globalny komunikat: \"{$validated['title']}\"",
            'announcement',
            (string) $record->id,
            [
                'before' => $oldState,
                'after'  => [
                    'title'     => $validated['title'],
                    'type'      => $validated['type'],
                    'is_active' => $isActive,
                ],
            ]
        );

        $statusMsg = $isActive
            ? 'Globalny komunikat został opublikowany we wszystkich lokalach.'
            : 'Globalny komunikat został zapisany jako nieaktywny.';

        return redirect()->back()->with('success', $statusMsg);
    }

    public function refreshStats()
    {
        Artisan::call('tenants:aggregate-stats');

        SuperAdminAuditLog::record(
            'system.stats_refreshed',
            'Ręcznie przeliczono statystyki telemetrii wszystkich lokali',
            'system',
            'tenants:aggregate-stats'
        );

        return redirect()->back()->with('success', 'Statystyki użycia wszystkich lokali zostały zaktualizowane.');
    }

    public function impersonateTenant(Request $request, $id)
    {
        $tenant = Tenant::on('mysql')->with('domains')->findOrFail($id);
        $domain = $tenant->getPrimaryDomainName() ?? $tenant->domains->first()?->domain;

        if (!$domain) {
            return redirect()->back()->with('error', "Lokal {$tenant->id} nie ma przypisanej domeny.");
        }

        $token = Str::random(48);
        $superAdminEmail = auth('super_admin')->user()?->email ?? 'super-admin';

        Cache::put("super_admin_impersonate:{$token}", [
            'tenant_id'   => (string) $tenant->id,
            'issued_at'   => now()->toDateTimeString(),
            'super_admin' => $superAdminEmail,
        ], now()->addSeconds(60));

        SuperAdminAuditLog::record(
            'tenant.impersonated',
            "Zalogowano jako Super Admin (impersonacja) do panelu lokalu {$tenant->id} ({$domain})",
            'tenant',
            (string) $tenant->id,
            [
                'domain'      => $domain,
                'super_admin' => $superAdminEmail,
            ]
        );

        $scheme = $request->getScheme();
        $port = $request->getPort();
        $portSuffix = in_array($port, [80, 443], true) ? '' : ":{$port}";

        return Inertia::location("{$scheme}://{$domain}{$portSuffix}/impersonate/{$token}");
    }

    public function extendSubscription(Request $request, $id)
    {
        $days = (int) $request->input('days', 7);
        $tenant = Tenant::on('mysql')->findOrFail($id);

        $oldEndsAt = $tenant->subscription_ends_at
            ? \Illuminate\Support\Carbon::parse($tenant->subscription_ends_at)->format('Y-m-d')
            : null;
        $oldStatus = $tenant->subscription_status;

        $baseDate = $tenant->subscription_ends_at && \Illuminate\Support\Carbon::parse($tenant->subscription_ends_at)->isFuture()
            ? \Illuminate\Support\Carbon::parse($tenant->subscription_ends_at)
            : now();

        $newEndsAt = $baseDate->addDays($days)->format('Y-m-d');
        $newStatus = in_array($tenant->subscription_status, ['expired', 'cancelled'], true)
            ? 'trialing'
            : $tenant->subscription_status;

        $tenant->update([
            'archived_at'          => null,
            'subscription_ends_at' => $newEndsAt,
            'subscription_status'  => $newStatus,
        ]);

        SuperAdminAuditLog::record(
            'tenant.subscription_extended',
            "Przedłużono ważność lokalu {$tenant->id} o {$days} dni (do {$newEndsAt})",
            'tenant',
            (string) $tenant->id,
            [
                'days_added' => $days,
                'before'     => ['subscription_ends_at' => $oldEndsAt, 'subscription_status' => $oldStatus],
                'after'      => ['subscription_ends_at' => $newEndsAt, 'subscription_status' => $newStatus],
            ]
        );

        return redirect()->back()->with('success', "Przedłużono ważność konta {$tenant->id} o {$days} dni (do {$newEndsAt}).");
    }

    public function archiveTenant($tenant)
    {
        $tenantModel = $tenant instanceof Tenant ? $tenant : Tenant::on('mysql')->findOrFail($tenant);
        $oldStatus = $tenantModel->subscription_status;

        $tenantModel->update([
            'archived_at'         => now(),
            'subscription_status' => 'expired'
        ]);

        SuperAdminAuditLog::record(
            'tenant.archived',
            "Przeniesiono lokal {$tenantModel->id} do archiwum (60 dni karencji)",
            'tenant',
            (string) $tenantModel->id,
            [
                'before' => ['subscription_status' => $oldStatus, 'archived_at' => null],
                'after'  => ['subscription_status' => 'expired', 'archived_at' => now()->format('Y-m-d H:i')],
            ]
        );

        return redirect()->back()->with('success', "Tenant {$tenantModel->id} został przeniesiony do archiwum na 60 dni.");
    }

    public function restoreTenant($id)
    {
        $tenant = Tenant::on('mysql')->findOrFail($id);

        $tenant->update([
            'archived_at'         => null,
            'subscription_status' => 'active'
        ]);

        SuperAdminAuditLog::record(
            'tenant.restored',
            "Przywrócono lokal {$tenant->id} z archiwum do statusu active",
            'tenant',
            (string) $tenant->id,
            [
                'before' => ['subscription_status' => 'expired'],
                'after'  => ['subscription_status' => 'active'],
            ]
        );

        return redirect()->back()->with('success', "Tenant {$tenant->id} został pomyślnie przywrócony z archiwum.");
    }

    public function forceDeleteTenant($id)
    {
        $tenant = Tenant::on('mysql')->findOrFail($id);
        $tenantId = (string) $tenant->id;
        $companyName = $tenant->company_name;
        $nip = $tenant->nip;

        SuperAdminAuditLog::record(
            'tenant.force_deleted',
            "Trwale usunięto lokal {$tenantId} wraz z bazą danych i plikami",
            'tenant',
            $tenantId,
            [
                'company_name' => $companyName,
                'nip'          => $nip,
            ]
        );

        $tenant->purgeCompletely();

        return redirect()->back()->with('success', "Tenant {$tenantId} oraz jego baza danych i pliki zostały bezpowrotnie usunięte.");
    }

    public function storeTenant(Request $request)
    {
        $centralHost = $this->getCentralHost();

        $validated = $request->validate([
            'restaurant_name'      => ['required', 'string', 'max:255'],
            'subdomain'            => [
                'required', 
                'string', 
                'alpha_dash', 
                'max:50', 
                function ($attribute, $value, $fail) use ($centralHost) {
                    $candidateDomain = Str::slug($value) . '.' . $centralHost;
                    if (DB::table('domains')->where('domain', $candidateDomain)->exists()) {
                        $fail('Ten adres subdomeny jest już zajęty.');
                    }
                },
            ],
            'admin_name'           => ['required', 'string', 'max:255'],
            'email'                => ['required', 'string', 'email', 'max:255'],
            'phone'                => ['nullable', 'string', 'max:50'],
            'password'             => ['required', 'string', 'min:8'],
            'enabled_features'     => ['required', 'array', 'min:1'],
            'subscription_ends_at' => ['nullable', 'date'],
            'company_name'         => ['required', 'string', 'max:255'],
            'nip'                  => ['required', 'string', 'regex:/^[0-9]{10}$/'],
            'address'              => ['required', 'string', 'max:255'],
            'postal_code'          => ['required', 'string', 'max:10'],
            'city'                 => ['required', 'string', 'max:255'],
            'send_welcome_email'   => ['boolean'],
            'send_invoice_email'   => ['boolean'],
        ]);

        $features = $validated['enabled_features'];
        if (!in_array('pos', $features)) {
            $features[] = 'pos';
        }

        $subdomain  = Str::slug($validated['subdomain']);
        $fullDomain = "{$subdomain}.{$centralHost}";

        $sourcePath = storage_path('app/public/products');
        $tenantStorageDir = storage_path("tenant_{$subdomain}/app/public/products");

        if (File::exists($sourcePath)) {
            File::makeDirectory($tenantStorageDir, 0755, true, true);
            File::copyDirectory($sourcePath, $tenantStorageDir);
        }

        $tenant = Tenant::on('mysql')->create([
            'id'                   => $subdomain,
            'tenancy_db_name'      => 'tenant_' . $subdomain,
            'enabled_features'     => $features,
            'subscription_status'  => 'active',
            'subscription_ends_at' => $validated['subscription_ends_at'] ?: null,
            'company_name'         => $validated['company_name'],
            'nip'                  => $validated['nip'],
            'address'              => $validated['address'],
            'postal_code'          => $validated['postal_code'],
            'city'                 => $validated['city'],
        ]);

        $tenant->createDomain([
            'domain'     => $fullDomain,
            'type'       => TenantDomain::TYPE_SUBDOMAIN,
            'is_primary' => true,
            'dns_status' => TenantDomain::DNS_VERIFIED,
            'ssl_status' => TenantDomain::SSL_ACTIVE,
        ]);

        $tenant->run(function () use ($validated) {
            \App\Models\User::create([
                'name'     => $validated['admin_name'],
                'email'    => $validated['email'],
                'password' => bcrypt($validated['password']),
                'role'     => 'admin',
            ]);

            $settings = [
                'restaurant_name'     => $validated['restaurant_name'],
                'company_name'        => $validated['company_name'],
                'company_nip'         => $validated['nip'],
                'company_address'     => $validated['address'],
                'company_postal_code' => $validated['postal_code'],
                'company_city'        => $validated['city'],
                'phone'               => $validated['phone'] ?? '',
            ];

            foreach ($settings as $key => $value) {
                DB::table('system_settings')->updateOrInsert(
                    ['key' => $key],
                    ['value' => $value, 'created_at' => now(), 'updated_at' => now()]
                );
            }

            UserController::seedDefaultPermissionsIfNeeded();
        });

        SuperAdminAuditLog::record(
            'tenant.created',
            "Utworzono nowy lokal {$subdomain} ({$validated['restaurant_name']}, NIP: {$validated['nip']})",
            'tenant',
            $subdomain,
            [
                'domain'               => $fullDomain,
                'restaurant_name'      => $validated['restaurant_name'],
                'company_name'         => $validated['company_name'],
                'nip'                  => $validated['nip'],
                'admin_email'          => $validated['email'],
                'enabled_features'     => array_values($features),
                'subscription_ends_at' => $validated['subscription_ends_at'] ?: null,
            ]
        );

        if ($request->boolean('send_welcome_email')) {
            SaaSMailer::send('welcome_tenant', $validated['email'], [
                'admin_name'      => $validated['admin_name'],
                'restaurant_name' => $validated['restaurant_name'],
                'login_url'       => 'https://' . $fullDomain . '/login'
            ]);
        }

        if ($request->boolean('send_invoice_email')) {
            $result = InvoiceService::createInvoiceForTenant($tenant, 'Aktywacja Abonamentu InGastro');
            
            SaaSMailer::send('invoice_generated', $validated['email'], [
                'admin_name'      => $validated['admin_name'],
                'restaurant_name' => $validated['restaurant_name'],
                'company_name'    => $validated['company_name'],
                'nip'             => $validated['nip'],
                'invoice_number'  => $result['invoice']->number,
                'invoice_amount'  => number_format($result['invoice']->amount_gross, 2, ',', ' ') . ' PLN',
            ], [$result['pdf_path']]);
        }

        Artisan::call('tenants:aggregate-stats', ['--tenant' => $subdomain]);

        return redirect()->back()->with('success', 'Nowy lokal gastronomiczny został pomyślnie utworzony!');
    }

    public function updateTenantSubscription(Request $request, $tenant)
    {
        $validated = $request->validate([
            'restaurant_name'      => ['required', 'string', 'max:255'],
            'admin_name'           => ['required', 'string', 'max:255'],
            'email'                => ['required', 'email', 'max:255'],
            'phone'                => ['nullable', 'string', 'max:50'],
            'company_name'         => ['required', 'string', 'max:255'],
            'nip'                  => ['required', 'string', 'regex:/^[0-9]{10}$/'],
            'address'              => ['required', 'string', 'max:255'],
            'postal_code'          => ['required', 'string', 'max:10'],
            'city'                 => ['required', 'string', 'max:255'],
            'enabled_features'     => ['nullable', 'array'],
            'subscription_ends_at' => ['nullable', 'date'],
            'subscription_status'  => ['required', 'in:active,trialing,expired,cancelled'],
        ]);

        $tenantModel = $tenant instanceof Tenant ? $tenant : Tenant::on('mysql')->findOrFail($tenant);

        $oldFeatures = $tenantModel->enabled_features ?? [];
        if (is_string($oldFeatures)) {
            $oldFeatures = json_decode($oldFeatures, true) ?? [];
        }

        $beforeSnapshot = [
            'subscription_status'  => $tenantModel->subscription_status,
            'subscription_ends_at' => $tenantModel->subscription_ends_at
                ? \Illuminate\Support\Carbon::parse($tenantModel->subscription_ends_at)->format('Y-m-d')
                : null,
            'enabled_features'     => array_values((array) $oldFeatures),
            'company_name'         => $tenantModel->company_name,
            'nip'                  => $tenantModel->nip,
        ];

        if ($validated['subscription_status'] === 'trialing' && empty($validated['enabled_features'])) {
            $features = Tenant::getAllAvailableFeatureKeys();
        } else {
            $features = $validated['enabled_features'] ?? $oldFeatures;
            if (is_array($features) && !in_array('pos', $features)) {
                $features[] = 'pos';
            }
        }

        $normalizedFeatures = array_values((array) $features);
        $newEndsAt = $validated['subscription_ends_at'] ?: null;

        $tenantModel->update([
            'enabled_features'     => $normalizedFeatures,
            'subscription_ends_at' => $newEndsAt,
            'subscription_status'  => $validated['subscription_status'],
            'company_name'         => $validated['company_name'],
            'nip'                  => $validated['nip'],
            'address'              => $validated['address'],
            'postal_code'          => $validated['postal_code'],
            'city'                 => $validated['city'],
        ]);

        $tenantModel->run(function () use ($validated) {
            $admin = \App\Models\User::where('role', 'admin')->first();
            if ($admin) {
                $admin->update([
                    'name'  => $validated['admin_name'],
                    'email' => $validated['email'],
                ]);
            }

            $settings = [
                'restaurant_name'     => $validated['restaurant_name'],
                'company_name'        => $validated['company_name'],
                'company_nip'         => $validated['nip'],
                'company_address'     => $validated['address'],
                'company_postal_code' => $validated['postal_code'],
                'company_city'        => $validated['city'],
                'phone'               => $validated['phone'] ?? '',
            ];

            foreach ($settings as $key => $value) {
                DB::table('system_settings')->updateOrInsert(
                    ['key' => $key],
                    ['value' => $value, 'updated_at' => now()]
                );
            }
        });

        $afterSnapshot = [
            'subscription_status'  => $validated['subscription_status'],
            'subscription_ends_at' => $newEndsAt,
            'enabled_features'     => $normalizedFeatures,
            'company_name'         => $validated['company_name'],
            'nip'                  => $validated['nip'],
        ];

        SuperAdminAuditLog::record(
            'tenant.updated',
            "Zaktualizowano subskrypcję i dane lokalu {$tenantModel->id} (status: {$validated['subscription_status']})",
            'tenant',
            (string) $tenantModel->id,
            [
                'before' => $beforeSnapshot,
                'after'  => $afterSnapshot,
            ]
        );

        $sortedOld = collect($oldFeatures)->sort()->values()->all();
        $sortedNew = collect($features)->sort()->values()->all();

        if ($sortedOld !== $sortedNew) {
            $activeModulesCollection = SystemModule::on('mysql')
                ->whereIn('key', $features)
                ->get();

            $moduleNames = $activeModulesCollection->pluck('name')->implode(', ');
            $mrrAmount   = $activeModulesCollection->sum('price_monthly');

            SaaSMailer::send('subscription_updated', $validated['email'], [
                'admin_name'      => $validated['admin_name'],
                'restaurant_name' => $validated['restaurant_name'],
                'active_modules'  => $moduleNames ?: implode(', ', $features),
                'mrr_amount'      => number_format((float) $mrrAmount, 2, ',', ' ') . ' PLN',
            ]);
        }

        return redirect()->back()->with('success', 'Dane lokalu, subskrypcja oraz moduły zostały zaktualizowane.');
    }

    public function updateModule(Request $request, SystemModule $module)
    {
        $validated = $request->validate([
            'name'          => ['required', 'string', 'max:255'],
            'price_monthly' => ['required', 'numeric', 'min:0'],
            'is_active'     => ['required', 'boolean'],
            'description'   => ['nullable', 'string'],
        ]);

        $before = [
            'name'          => $module->name,
            'price_monthly' => (float) $module->price_monthly,
            'is_active'     => (bool) $module->is_active,
        ];

        $module->update($validated);

        SuperAdminAuditLog::record(
            'module.updated',
            "Zmieniono cennik/parametry modułu {$module->key} ({$module->price_monthly} PLN/mies.)",
            'module',
            (string) $module->key,
            [
                'before' => $before,
                'after'  => [
                    'name'          => $validated['name'],
                    'price_monthly' => (float) $validated['price_monthly'],
                    'is_active'     => (bool) $validated['is_active'],
                ],
            ]
        );

        return redirect()->back()->with('success', "Cena i parametry modułu {$module->name} zostały pomyślnie zaktualizowane.");
    }

    public function storeModule(Request $request)
    {
        $validated = $request->validate([
            'key'           => ['required', 'string', 'max:50', Rule::unique('mysql.system_modules', 'key')],
            'name'          => ['required', 'string', 'max:255'],
            'description'   => ['nullable', 'string'],
            'price_monthly' => ['required', 'numeric', 'min:0'],
            'is_active'     => ['boolean'],
        ]);

        SystemModule::on('mysql')->create($validated);

        SuperAdminAuditLog::record(
            'module.created',
            "Dodano nowy moduł systemowy {$validated['key']} ({$validated['name']})",
            'module',
            (string) $validated['key'],
            $validated
        );

        return redirect()->back()->with('success', 'Nowy moduł systemowy został dodany.');
    }

    public function updateEmailTemplate(Request $request, $id)
    {
        $template = EmailTemplate::on('mysql')->findOrFail($id);
        
        $validated = $request->validate([
            'subject'   => ['required', 'string', 'max:255'],
            'body'      => ['required', 'string'],
            'is_active' => ['boolean'],
        ]);

        $before = [
            'subject'   => $template->subject,
            'is_active' => (bool) $template->is_active,
        ];

        $template->update($validated);

        SuperAdminAuditLog::record(
            'email_template.updated',
            "Zaktualizowano szablon e-mail \"{$template->event_key}\"",
            'email_template',
            (string) $template->event_key,
            [
                'before' => $before,
                'after'  => [
                    'subject'   => $validated['subject'],
                    'is_active' => (bool) ($validated['is_active'] ?? $template->is_active),
                ],
            ]
        );

        return redirect()->back()->with('success', 'Szablon e-mail został zaktualizowany.');
    }

    public function sendTestEmail(Request $request, $id)
    {
        $template = EmailTemplate::on('mysql')->findOrFail($id);

        $validated = $request->validate([
            'test_email' => ['required', 'email'],
        ]);

        $dummyVars = [];
        if (is_array($template->available_variables)) {
            foreach ($template->available_variables as $key => $label) {
                $dummyVars[$key] = '[TEST] ' . $label;
            }
        }

        $sent = SaaSMailer::send($template->event_key, $validated['test_email'], $dummyVars, [], true);

        if (!$sent) {
            return redirect()->back()->with('error', 'Nie udało się wysłać wiadomości testowej. Sprawdź konfigurację SMTP w .env oraz storage/logs/laravel.log.');
        }

        return redirect()->back()->with('success', 'Testowy e-mail został wysłany na: ' . $validated['test_email']);
    }
}