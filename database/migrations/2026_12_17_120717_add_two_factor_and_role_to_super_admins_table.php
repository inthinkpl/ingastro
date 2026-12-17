<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('mysql')->table('super_admins', function (Blueprint $table) {
            if (! Schema::connection('mysql')->hasColumn('super_admins', 'role')) {
                $table->string('role', 20)->default('support')->after('password'); // owner | support
            }
            if (! Schema::connection('mysql')->hasColumn('super_admins', 'is_active')) {
                $table->boolean('is_active')->default(true)->after('role');
            }
            if (! Schema::connection('mysql')->hasColumn('super_admins', 'two_factor_secret')) {
                $table->text('two_factor_secret')->nullable()->after('is_active');
            }
            if (! Schema::connection('mysql')->hasColumn('super_admins', 'two_factor_recovery_codes')) {
                $table->text('two_factor_recovery_codes')->nullable()->after('two_factor_secret');
            }
            if (! Schema::connection('mysql')->hasColumn('super_admins', 'two_factor_confirmed_at')) {
                $table->timestamp('two_factor_confirmed_at')->nullable()->after('two_factor_recovery_codes');
            }
            if (! Schema::connection('mysql')->hasColumn('super_admins', 'last_login_at')) {
                $table->timestamp('last_login_at')->nullable()->after('two_factor_confirmed_at');
            }
        });

        // Pierwsze istniejące konto w tabeli automatycznie oznaczamy jako właściciela (owner)
        $firstAdminId = DB::connection('mysql')->table('super_admins')->orderBy('id')->value('id');
        if ($firstAdminId) {
            DB::connection('mysql')->table('super_admins')
                ->where('id', $firstAdminId)
                ->update(['role' => 'owner']);
        }
    }

    public function down(): void
    {
        Schema::connection('mysql')->table('super_admins', function (Blueprint $table) {
            $table->dropColumn([
                'role',
                'is_active',
                'two_factor_secret',
                'two_factor_recovery_codes',
                'two_factor_confirmed_at',
                'last_login_at',
            ]);
        });
    }
};