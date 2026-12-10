<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('global_announcements', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('message');
            $table->string('type', 20)->default('info'); // info | success | warning | danger
            $table->string('link_text')->nullable();
            $table->string('link_url')->nullable();
            $table->boolean('is_active')->default(false);
            $table->boolean('is_dismissible')->default(true);
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('global_announcements');
    }
};