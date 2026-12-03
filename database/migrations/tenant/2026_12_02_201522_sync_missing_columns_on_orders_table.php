<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (!Schema::hasColumn('orders', 'tracking_token')) {
                $table->string('tracking_token', 64)->nullable()->unique()->after('id');
            }
            if (!Schema::hasColumn('orders', 'phone')) {
                $table->string('phone', 30)->nullable();
            }
            if (!Schema::hasColumn('orders', 'location_id')) {
                $table->unsignedBigInteger('location_id')->nullable();
            }
            if (!Schema::hasColumn('orders', 'table_number')) {
                $table->integer('table_number')->nullable();
            }
            if (!Schema::hasColumn('orders', 'payment_method')) {
                $table->string('payment_method', 50)->nullable();
            }
            if (!Schema::hasColumn('orders', 'payment_status')) {
                $table->string('payment_status', 50)->default('nieopłacone');
            }
            if (!Schema::hasColumn('orders', 'is_fiscalized')) {
                $table->boolean('is_fiscalized')->default(false);
            }
            if (!Schema::hasColumn('orders', 'fiscal_status')) {
                $table->string('fiscal_status', 50)->default('pending');
            }
            if (!Schema::hasColumn('orders', 'delivery_address')) {
                $table->string('delivery_address', 500)->nullable();
            }
            if (!Schema::hasColumn('orders', 'delivery_zone_id')) {
                $table->unsignedBigInteger('delivery_zone_id')->nullable();
            }
            if (!Schema::hasColumn('orders', 'source')) {
                $table->string('source', 50)->nullable();
            }
            if (!Schema::hasColumn('orders', 'notes')) {
                $table->text('notes')->nullable();
            }
            if (!Schema::hasColumn('orders', 'nip')) {
                $table->string('nip', 20)->nullable();
            }
            if (!Schema::hasColumn('orders', 'discount_amount')) {
                $table->decimal('discount_amount', 10, 2)->default(0);
            }
            if (!Schema::hasColumn('orders', 'loyalty_discount')) {
                $table->decimal('loyalty_discount', 10, 2)->default(0);
            }
        });
    }

    public function down(): void
    {
        // Celowo puste dla bezpieczeństwa istniejących danych
    }
};