<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pyszne_integrations', function (Blueprint $table) {
            $table->id();
            // Zmieniliśmy constrained() na zwykłe pole unsignedBigInteger, aby uniknąć błędów klucza obcego
            $table->unsignedBigInteger('location_id')->nullable();
            $table->string('restaurant_id')->nullable(); // ID lokalu w Pyszne.pl
            $table->string('api_key')->nullable();
            $table->string('api_secret')->nullable();
            $table->boolean('is_active')->default(false);
            $table->boolean('auto_accept_orders')->default(true);
            $table->timestamp('last_menu_synced_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pyszne_integrations');
    }
};