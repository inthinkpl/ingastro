<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Wymuszenie połączenia z bazą centralną SaaS.
     */
    protected $connection = 'mysql';

    public function up(): void
    {
        if (!Schema::connection('mysql')->hasTable('central_settings')) {
            Schema::connection('mysql')->create('central_settings', function (Blueprint $table) {
                $table->id();
                $table->string('key', 120)->unique();
                $table->text('value')->nullable();
                $table->boolean('is_encrypted')->default(false);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::connection('mysql')->dropIfExists('central_settings');
    }
};