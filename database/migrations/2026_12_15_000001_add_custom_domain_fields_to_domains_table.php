<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('mysql')->table('domains', function (Blueprint $table) {
            if (!Schema::connection('mysql')->hasColumn('domains', 'type')) {
                $table->string('type', 20)->default('subdomain')->after('tenant_id'); // subdomain | custom
            }
            if (!Schema::connection('mysql')->hasColumn('domains', 'is_primary')) {
                $table->boolean('is_primary')->default(false)->after('type');
            }
            if (!Schema::connection('mysql')->hasColumn('domains', 'dns_status')) {
                $table->string('dns_status', 20)->default('pending')->after('is_primary'); // pending | verified | mismatch | error
            }
            if (!Schema::connection('mysql')->hasColumn('domains', 'dns_checked_at')) {
                $table->timestamp('dns_checked_at')->nullable()->after('dns_status');
            }
            if (!Schema::connection('mysql')->hasColumn('domains', 'dns_records')) {
                $table->json('dns_records')->nullable()->after('dns_checked_at');
            }
            if (!Schema::connection('mysql')->hasColumn('domains', 'ssl_status')) {
                $table->string('ssl_status', 20)->default('pending')->after('dns_records'); // pending | active | expiring | error
            }
            if (!Schema::connection('mysql')->hasColumn('domains', 'ssl_issuer')) {
                $table->string('ssl_issuer', 150)->nullable()->after('ssl_status');
            }
            if (!Schema::connection('mysql')->hasColumn('domains', 'ssl_expires_at')) {
                $table->timestamp('ssl_expires_at')->nullable()->after('ssl_issuer');
            }
            if (!Schema::connection('mysql')->hasColumn('domains', 'last_error')) {
                $table->string('last_error', 500)->nullable()->after('ssl_expires_at');
            }
        });

        // Oznaczenie dotychczasowych subdomen systemowych jako zweryfikowanych i głównych
        $centralDomains = config('tenancy.central_domains', ['localhost', '127.0.0.1']);
        $domains = DB::connection('mysql')->table('domains')->orderBy('id')->get();
        $tenantsWithPrimary = [];

        foreach ($domains as $row) {
            $isSystemSubdomain = false;
            foreach ($centralDomains as $centralHost) {
                $centralHost = trim((string) $centralHost);
                if ($centralHost !== '' && ($row->domain === $centralHost || str_ends_with($row->domain, '.' . $centralHost))) {
                    $isSystemSubdomain = true;
                    break;
                }
            }

            $isPrimary = !isset($tenantsWithPrimary[$row->tenant_id]);
            if ($isPrimary) {
                $tenantsWithPrimary[$row->tenant_id] = true;
            }

            DB::connection('mysql')
                ->table('domains')
                ->where('id', $row->id)
                ->update([
                    'type'       => $isSystemSubdomain ? 'subdomain' : 'custom',
                    'is_primary' => $isPrimary,
                    'dns_status' => $isSystemSubdomain ? 'verified' : 'pending',
                    'ssl_status' => $isSystemSubdomain ? 'active' : 'pending',
                ]);
        }
    }

    public function down(): void
    {
        Schema::connection('mysql')->table('domains', function (Blueprint $table) {
            $columns = [
                'type',
                'is_primary',
                'dns_status',
                'dns_checked_at',
                'dns_records',
                'ssl_status',
                'ssl_issuer',
                'ssl_expires_at',
                'last_error',
            ];

            foreach ($columns as $col) {
                if (Schema::connection('mysql')->hasColumn('domains', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};