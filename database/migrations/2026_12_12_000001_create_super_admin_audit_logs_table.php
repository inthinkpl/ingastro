<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Połączenie centralne przechowujące logi Super Admin HQ
     */
    protected $connection = 'mysql';

    public function up(): void
    {
        Schema::connection('mysql')->create('super_admin_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->string('admin_email', 255)->index();
            $table->string('action', 100)->index();
            $table->string('target_type', 80)->nullable()->index();
            $table->string('target_id', 100)->nullable()->index();
            $table->string('summary', 500);
            $table->json('changes')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::connection('mysql')->dropIfExists('super_admin_audit_logs');
    }
};