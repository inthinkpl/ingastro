<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pyszne_integrations', function (Blueprint $table) {
            $table->string('last_sync_status')->nullable()->after('last_menu_synced_at');
        });
    }

    public function down(): void
    {
        Schema::table('pyszne_integrations', function (Blueprint $table) {
            $table->dropColumn('last_sync_status');
        });
    }
};