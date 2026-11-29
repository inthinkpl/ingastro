<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('products') && !Schema::hasColumn('products', 'allergens')) {
            Schema::table('products', function (Blueprint $table) {
                $table->string('allergens', 255)->nullable()->after('description');
            });
        }

        if (Schema::hasTable('product_variants') && !Schema::hasColumn('product_variants', 'weight')) {
            Schema::table('product_variants', function (Blueprint $table) {
                $table->string('weight', 100)->nullable()->after('size_name');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('products') && Schema::hasColumn('products', 'allergens')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropColumn('allergens');
            });
        }

        if (Schema::hasTable('product_variants') && Schema::hasColumn('product_variants', 'weight')) {
            Schema::table('product_variants', function (Blueprint $table) {
                $table->dropColumn('weight');
            });
        }
    }
};