<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('show_bom_ingredients')->default(false)->after('is_active');
        });

        // Opcjonalnie: automatycznie włącz dla istniejących pizz, aby nie zmieniać obecnego zachowania
        DB::table('products')
            ->whereRaw('LOWER(category) = ?', ['pizza'])
            ->update(['show_bom_ingredients' => true]);
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('show_bom_ingredients');
        });
    }
};