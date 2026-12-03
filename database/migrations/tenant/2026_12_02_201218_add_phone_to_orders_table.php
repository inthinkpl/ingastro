<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (!Schema::hasColumn('orders', 'phone')) {
                $table->string('phone', 30)->nullable()->after('user_id');
            }

            if (!Schema::hasColumn('orders', 'location_id')) {
                $table->unsignedBigInteger('location_id')->nullable()->after('type');
            }
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (Schema::hasColumn('orders', 'phone')) {
                $table->dropColumn('phone');
            }

            if (Schema::hasColumn('orders', 'location_id')) {
                $table->dropColumn('location_id');
            }
        });
    }
};