<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Zamówienia (orders)
        if (Schema::hasTable('orders') && !Schema::hasColumn('orders', 'location_id')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->foreignId('location_id')->nullable()->constrained('locations')->nullOnDelete();
            });
        }

        // 2. Produkty w menu (products)
        if (Schema::hasTable('products') && !Schema::hasColumn('products', 'location_id')) {
            Schema::table('products', function (Blueprint $table) {
                $table->foreignId('location_id')->nullable()->constrained('locations')->nullOnDelete();
            });
        }

        // 3. Magazyn surowców / BOM (ingredients)
        if (Schema::hasTable('ingredients') && !Schema::hasColumn('ingredients', 'location_id')) {
            Schema::table('ingredients', function (Blueprint $table) {
                $table->foreignId('location_id')->nullable()->constrained('locations')->nullOnDelete();
            });
        }

        // 4. Strefy dostaw (delivery_zones)
        if (Schema::hasTable('delivery_zones') && !Schema::hasColumn('delivery_zones', 'location_id')) {
            Schema::table('delivery_zones', function (Blueprint $table) {
                $table->foreignId('location_id')->nullable()->constrained('locations')->nullOnDelete();
            });
        }

        // 5. Użytkownicy / Pracownicy (users)
        if (Schema::hasTable('users') && !Schema::hasColumn('users', 'location_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->foreignId('location_id')->nullable()->constrained('locations')->nullOnDelete();
            });
        }

        // 6. Zmiany pracy - RCP (work_shifts)
        if (Schema::hasTable('work_shifts') && !Schema::hasColumn('work_shifts', 'location_id')) {
            Schema::table('work_shifts', function (Blueprint $table) {
                $table->foreignId('location_id')->nullable()->constrained('locations')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        $tables = ['orders', 'products', 'ingredients', 'delivery_zones', 'users', 'work_shifts'];
        
        foreach ($tables as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'location_id')) {
                Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                    $table->dropForeign([ 'location_id' ]);
                    $table->dropColumn('location_id');
                });
            }
        }
    }
};