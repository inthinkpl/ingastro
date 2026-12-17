<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('mysql')->create('stripe_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('stripe_event_id', 120)->unique();
            $table->string('event_type', 100)->index();
            $table->string('tenant_id', 100)->nullable()->index();
            $table->string('status', 30)->default('processed'); // processed | ignored | failed
            $table->text('error_message')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });

        Schema::connection('mysql')->table('tenants', function (Blueprint $table) {
            if (! Schema::connection('mysql')->hasColumn('tenants', 'stripe_customer_id')) {
                $table->string('stripe_customer_id', 120)->nullable()->index();
            }
            if (! Schema::connection('mysql')->hasColumn('tenants', 'stripe_subscription_id')) {
                $table->string('stripe_subscription_id', 120)->nullable()->index();
            }
            if (! Schema::connection('mysql')->hasColumn('tenants', 'subscription_status')) {
                $table->string('subscription_status', 40)->default('trial')->index(); // trial | active | past_due | suspended | canceled
            }
            if (! Schema::connection('mysql')->hasColumn('tenants', 'payment_failed_at')) {
                $table->timestamp('payment_failed_at')->nullable();
            }
            if (! Schema::connection('mysql')->hasColumn('tenants', 'grace_period_ends_at')) {
                $table->timestamp('grace_period_ends_at')->nullable()->index();
            }
            if (! Schema::connection('mysql')->hasColumn('tenants', 'dunning_attempts')) {
                $table->unsignedTinyInteger('dunning_attempts')->default(0);
            }
            if (! Schema::connection('mysql')->hasColumn('tenants', 'last_payment_error')) {
                $table->string('last_payment_error', 255)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::connection('mysql')->dropIfExists('stripe_webhook_events');

        Schema::connection('mysql')->table('tenants', function (Blueprint $table) {
            $cols = [
                'stripe_customer_id',
                'stripe_subscription_id',
                'subscription_status',
                'payment_failed_at',
                'grace_period_ends_at',
                'dunning_attempts',
                'last_payment_error',
            ];
            foreach ($cols as $col) {
                if (Schema::connection('mysql')->hasColumn('tenants', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};