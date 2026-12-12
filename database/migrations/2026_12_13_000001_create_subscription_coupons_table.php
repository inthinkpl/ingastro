<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Połączenie centralne przechowujące kody rabatowe SaaS
     */
    protected $connection = 'mysql';

    public function up(): void
    {
        Schema::connection('mysql')->create('subscription_coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name', 150);
            $table->enum('discount_type', ['percent', 'fixed'])->default('percent');
            $table->decimal('discount_value', 10, 2);
            $table->unsignedInteger('duration_months')->nullable()->comment('Liczba miesięcy obowiązywania rabatu (null = bezterminowo)');
            $table->unsignedInteger('max_uses')->nullable()->comment('Maksymalna liczba użyć (null = bez limitu)');
            $table->unsignedInteger('used_count')->default(0);
            $table->json('applicable_modules')->nullable()->comment('Lista kluczy modułów lub null dla wszystkich');
            $table->date('valid_from')->nullable();
            $table->date('valid_until')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('mysql')->dropIfExists('subscription_coupons');
    }
};