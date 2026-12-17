<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('mysql')->create('alert_recipients', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('email', 190)->unique();
            $table->json('subscribed_events'); // np. ["fiscal_errors", "ssl_expiring", "dns_issues", "failed_jobs", "low_health_score"]
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_notified_at')->nullable();
            $table->timestamps();
        });

        Schema::connection('mysql')->create('alert_logs', function (Blueprint $table) {
            $table->id();
            $table->string('incident_key', 190)->index(); // np. fiscal_errors:pizzeria-roma
            $table->string('event_type', 50)->index();
            $table->string('severity', 20)->default('warning'); // warning | critical
            $table->string('recipient_email', 190)->index();
            $table->string('subject', 255);
            $table->text('summary')->nullable();
            $table->timestamp('sent_at')->useCurrent();
            $table->timestamps();

            $table->index(['incident_key', 'recipient_email', 'sent_at'], 'alert_dedup_idx');
        });
    }

    public function down(): void
    {
        Schema::connection('mysql')->dropIfExists('alert_logs');
        Schema::connection('mysql')->dropIfExists('alert_recipients');
    }
};