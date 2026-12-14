<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Dodaje moduł Własna Domena (custom_domain) do centralnego katalogu modułów SaaS.
     */
    public function up(): void
    {
        $connection = Schema::connection('mysql')->hasTable('system_modules') ? 'mysql' : config('database.default');

        if (!Schema::connection($connection)->hasTable('system_modules')) {
            return;
        }

        $maxSort = (int) DB::connection($connection)->table('system_modules')->max('sort_order');

        $payload = [
            'name'          => 'Własna Domena (White-Label URL)',
            'description'   => 'Podłącz do 3 własnych domen lub subdomen (np. zamow.mojarestauracja.pl) z weryfikacją rekordów DNS, monitorem SSL i pełnym brandingiem lokalu.',
            'price_monthly' => 29.00,
            'is_active'     => true,
            'sort_order'    => $maxSort + 1,
            'updated_at'    => now(),
        ];

        $exists = DB::connection($connection)
            ->table('system_modules')
            ->where('key', 'custom_domain')
            ->exists();

        if ($exists) {
            DB::connection($connection)
                ->table('system_modules')
                ->where('key', 'custom_domain')
                ->update($payload);
        } else {
            DB::connection($connection)
                ->table('system_modules')
                ->insert(array_merge($payload, [
                    'key'        => 'custom_domain',
                    'created_at' => now(),
                ]));
        }
    }

    public function down(): void
    {
        $connection = Schema::connection('mysql')->hasTable('system_modules') ? 'mysql' : config('database.default');

        if (Schema::connection($connection)->hasTable('system_modules')) {
            DB::connection($connection)
                ->table('system_modules')
                ->where('key', 'custom_domain')
                ->delete();
        }
    }
};