<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::connection('mysql')->hasTable('system_modules')) {
            DB::connection('mysql')->table('system_modules')->updateOrInsert(
                ['key' => 'qr_ordering'],
                [
                    'name'          => 'Zamawianie przy stoliku (QR Menu)',
                    'description'   => 'Generator kodów QR na stoliki oraz samoobsługowe zamawianie i płatność telefonem bezpośrednio przy stoliku.',
                    'price_monthly' => 49.00,
                    'is_active'     => true,
                    'updated_at'    => now(),
                    'created_at'    => now(),
                ]
            );
        }
    }

    public function down(): void
    {
        if (Schema::connection('mysql')->hasTable('system_modules')) {
            DB::connection('mysql')->table('system_modules')
                ->where('key', 'qr_ordering')
                ->delete();
        }
    }
};