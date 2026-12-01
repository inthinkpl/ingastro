<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('orders')) {
            Schema::table('orders', function (Blueprint $table) {
                if (!Schema::hasColumn('orders', 'notes')) {
                    $table->text('notes')->nullable()->after('delivery_address');
                }
                if (!Schema::hasColumn('orders', 'nip')) {
                    $table->string('nip', 20)->nullable()->after('notes');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('orders')) {
            Schema::table('orders', function (Blueprint $table) {
                if (Schema::hasColumn('orders', 'notes')) {
                    $table->dropColumn('notes');
                }
                if (Schema::hasColumn('orders', 'nip')) {
                    $table->dropColumn('nip');
                }
            });
        }
    }
};