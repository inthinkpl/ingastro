<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_usage_stats', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id')->unique();

            // Aktywność i żywotność lokalu
            $table->unsignedInteger('orders_total')->default(0);
            $table->unsignedInteger('orders_last_7d')->default(0);
            $table->unsignedInteger('orders_last_30d')->default(0);
            $table->decimal('gmv_last_30d', 12, 2)->default(0); // Obrót lokalu (GMV) z 30 dni

            // Podział kanałów sprzedaży (30 dni)
            $table->unsignedInteger('orders_pos_30d')->default(0);
            $table->unsignedInteger('orders_shop_30d')->default(0);
            $table->unsignedInteger('orders_pyszne_30d')->default(0);

            // Ostatnia aktywność
            $table->timestamp('last_order_at')->nullable();
            $table->timestamp('last_login_at')->nullable();

            // Lejek onboardingu (Trial)
            $table->unsignedInteger('products_count')->default(0);
            $table->unsignedInteger('users_count')->default(0);
            $table->boolean('has_delivery_zones')->default(false);
            $table->boolean('has_online_payments')->default(false);
            $table->unsignedTinyInteger('onboarding_progress')->default(0); // 0 - 100%

            // Zużycie zasobów i błędy (24h / miesiąc)
            $table->unsignedInteger('sms_sent_month')->default(0);
            $table->unsignedInteger('fiscal_errors_24h')->default(0);
            $table->unsignedInteger('storage_mb')->default(0);

            // Wskaźnik kondycji lokalu (0 - 100) i sugerowany upsell
            $table->unsignedTinyInteger('health_score')->default(50);
            $table->string('upsell_suggestion')->nullable();

            $table->timestamp('aggregated_at')->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')
                ->references('id')
                ->on('tenants')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_usage_stats');
    }
};