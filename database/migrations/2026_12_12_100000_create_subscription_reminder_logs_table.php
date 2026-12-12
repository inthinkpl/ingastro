<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_reminder_logs', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id', 100)->index();
            $table->string('reminder_type', 30); // 7_days | 3_days | 1_day | expired
            $table->date('target_end_date');
            $table->string('sent_to_email')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'reminder_type', 'target_end_date'], 'tenant_reminder_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_reminder_logs');
    }
};