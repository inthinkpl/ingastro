<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_option_groups', function (Blueprint $table) {
            $table->id();$table->string('name'); // np. "Wybór mięsa", "Wybór sosu"
            $table->enum('selection_type', ['single', 'multiple'])->default('single');
            $table->boolean('is_required')->default(true);$table->unsignedInteger('min_selections')->default(1);
            $table->unsignedInteger('max_selections')->nullable();$table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);$table->timestamps();
        });

        Schema::create('product_options', function (Blueprint $table) {
            $table->id();$table->foreignId('product_option_group_id')
                ->constrained('product_option_groups')
                ->cascadeOnDelete();
            $table->string('name'); // np. "Kurczak", "Wołowina", "Mieszane"
            $table->decimal('price_modifier', 8, 2)->default(0.00);$table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);$table->timestamps();
        });

        Schema::create('product_option_group_product', function (Blueprint $table) {
            $table->id();$table->foreignId('product_id')
                ->constrained('products')
                ->cascadeOnDelete();
            $table->foreignId('product_option_group_id')
                ->constrained('product_option_groups')
                ->cascadeOnDelete();
            $table->unsignedInteger('sort_order')->default(0);

            $table->unique(['product_id', 'product_option_group_id'], 'prod_opt_group_unique');
        });

        if (!Schema::hasColumn('order_items', 'selected_options')) {
            Schema::table('order_items', function (Blueprint $table) {$table->json('selected_options')->nullable()->after('fiscal_ptu');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('order_items', 'selected_options')) {
            Schema::table('order_items', function (Blueprint $table) {$table->dropColumn('selected_options');
            });
        }

        Schema::dropIfExists('product_option_group_product');
        Schema::dropIfExists('product_options');
        Schema::dropIfExists('product_option_groups');
    }
};