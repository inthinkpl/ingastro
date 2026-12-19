<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('pyszne_integrations')) {
            Schema::create('pyszne_integrations', function (Blueprint $table) {
                $table->id();
                $table->string('restaurant_id')->nullable();
                $table->string('api_key')->nullable();
                $table->string('api_secret')->nullable();
                $table->boolean('is_active')->default(false);
                $table->boolean('auto_accept_orders')->default(false);
                $table->timestamp('last_menu_synced_at')->nullable();
                $table->string('last_sync_status')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pyszne_integrations');
    }
};