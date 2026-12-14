<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Wymuszenie połączenia z bazą centralną SaaS.
     */
    protected $connection = 'mysql';

    public function up(): void
    {
        Schema::connection('mysql')->table('subscription_invoices', function (Blueprint $table) {
            // Dane uzupełniające faktury (jeśli nie zostały dodane we wcześniejszych migracjach)
            if (!Schema::connection('mysql')->hasColumn('subscription_invoices', 'amount_vat')) {
                $table->decimal('amount_vat', 10, 2)->default(0)->after('amount_net');
            }
            if (!Schema::connection('mysql')->hasColumn('subscription_invoices', 'company_name')) {
                $table->string('company_name')->nullable()->after('tenant_id');
            }
            if (!Schema::connection('mysql')->hasColumn('subscription_invoices', 'nip')) {
                $table->string('nip', 20)->nullable()->after('company_name');
            }
            if (!Schema::connection('mysql')->hasColumn('subscription_invoices', 'pdf_path')) {
                $table->string('pdf_path')->nullable()->after('status');
            }
            if (!Schema::connection('mysql')->hasColumn('subscription_invoices', 'issued_at')) {
                $table->timestamp('issued_at')->nullable()->after('paid_at');
            }

            // Pola integracji Krajowego Systemu e-Faktur (KSeF FA(3))
            if (!Schema::connection('mysql')->hasColumn('subscription_invoices', 'ksef_status')) {
                $table->string('ksef_status', 30)->default('not_sent')->index()->after('status');
                // Możliwe wartości: not_sent | pending | accepted | error
            }
            if (!Schema::connection('mysql')->hasColumn('subscription_invoices', 'ksef_reference_number')) {
                $table->string('ksef_reference_number', 100)->nullable()->index()->after('ksef_status');
            }
            if (!Schema::connection('mysql')->hasColumn('subscription_invoices', 'ksef_session_reference')) {
                $table->string('ksef_session_reference', 100)->nullable()->after('ksef_reference_number');
            }
            if (!Schema::connection('mysql')->hasColumn('subscription_invoices', 'ksef_xml_path')) {
                $table->string('ksef_xml_path')->nullable()->after('ksef_session_reference');
            }
            if (!Schema::connection('mysql')->hasColumn('subscription_invoices', 'ksef_upo_path')) {
                $table->string('ksef_upo_path')->nullable()->after('ksef_xml_path');
            }
            if (!Schema::connection('mysql')->hasColumn('subscription_invoices', 'ksef_sent_at')) {
                $table->timestamp('ksef_sent_at')->nullable()->after('ksef_upo_path');
            }
            if (!Schema::connection('mysql')->hasColumn('subscription_invoices', 'ksef_upo_received_at')) {
                $table->timestamp('ksef_upo_received_at')->nullable()->after('ksef_sent_at');
            }
            if (!Schema::connection('mysql')->hasColumn('subscription_invoices', 'ksef_error')) {
                $table->text('ksef_error')->nullable()->after('ksef_upo_received_at');
            }
        });
    }

    public function down(): void
    {
        Schema::connection('mysql')->table('subscription_invoices', function (Blueprint $table) {
            $columns = [
                'ksef_status',
                'ksef_reference_number',
                'ksef_session_reference',
                'ksef_xml_path',
                'ksef_upo_path',
                'ksef_sent_at',
                'ksef_upo_received_at',
                'ksef_error',
            ];

            foreach ($columns as $column) {
                if (Schema::connection('mysql')->hasColumn('subscription_invoices', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};