<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Stawki VAT i oznaczenie PTU na produktach
        Schema::table('products', function (Blueprint $table) {
            if (!Schema::hasColumn('products', 'vat_rate')) {
                $table->decimal('vat_rate', 4, 2)->default(8.00)->after('category'); // np. 8.00, 23.00, 5.00
            }
            if (!Schema::hasColumn('products', 'fiscal_ptu')) {
                $table->char('fiscal_ptu', 1)->default('B')->after('vat_rate'); // A=23%, B=8%, C=5%, D=0%, E=zw
            }
        });

        // 2. Snapshot stawki VAT w chwili sprzedaży (zabezpieczenie historyczne pozycji)
        Schema::table('order_items', function (Blueprint $table) {
            if (!Schema::hasColumn('order_items', 'vat_rate')) {
                $table->decimal('vat_rate', 4, 2)->default(8.00)->after('quantity');
            }
            if (!Schema::hasColumn('order_items', 'fiscal_ptu')) {
                $table->char('fiscal_ptu', 1)->default('B')->after('vat_rate');
            }
        });

        // 3. Status fiskalizacji, numer paragonu i link do e-Paragonu na zamówieniu
        Schema::table('orders', function (Blueprint $table) {
            if (!Schema::hasColumn('orders', 'is_fiscalized')) {
                $table->boolean('is_fiscalized')->default(false)->after('payment_status');
            }
            if (!Schema::hasColumn('orders', 'fiscal_status')) {
                // pending | printed | failed | manual | skipped
                $table->string('fiscal_status', 20)->default('pending')->after('is_fiscalized');
            }
            if (!Schema::hasColumn('orders', 'fiscal_driver')) {
                // manual | bridge_posnet | bridge_novitus | bridge_elzab | virtual_pos
                $table->string('fiscal_driver', 40)->nullable()->after('fiscal_status');
            }
            if (!Schema::hasColumn('orders', 'fiscal_receipt_number')) {
                $table->string('fiscal_receipt_number', 64)->nullable()->after('fiscal_driver');
            }
            if (!Schema::hasColumn('orders', 'e_receipt_url')) {
                $table->string('e_receipt_url', 500)->nullable()->after('fiscal_receipt_number');
            }
            if (!Schema::hasColumn('orders', 'fiscal_error')) {
                $table->text('fiscal_error')->nullable()->after('e_receipt_url');
            }
            if (!Schema::hasColumn('orders', 'fiscalized_at')) {
                $table->timestamp('fiscalized_at')->nullable()->after('fiscal_error');
            }
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn([
                'is_fiscalized',
                'fiscal_status',
                'fiscal_driver',
                'fiscal_receipt_number',
                'e_receipt_url',
                'fiscal_error',
                'fiscalized_at',
            ]);
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn(['vat_rate', 'fiscal_ptu']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['vat_rate', 'fiscal_ptu']);
        });
    }
};