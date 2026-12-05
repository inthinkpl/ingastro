<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('orders') && !Schema::hasColumn('orders', 'packaging_cost')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->decimal('packaging_cost', 10, 2)->default(0);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('orders') && Schema::hasColumn('orders', 'packaging_cost')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropColumn('packaging_cost');
            });
        }
    }
};
