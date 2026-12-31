<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ai_providers')) {
            Schema::create('ai_providers', function (Blueprint $table) {
                $table->id();
                $table->string('slug', 64)->unique();
                $table->string('name', 120);
                $table->string('driver', 40)->index(); // openai, gemini, anthropic, openai_compatible, custom, stub
                $table->string('base_url', 500)->nullable();
                $table->text('api_key_encrypted')->nullable();
                $table->text('custom_headers_encrypted')->nullable();
                $table->unsignedSmallInteger('timeout_seconds')->default(30);
                $table->unsignedTinyInteger('max_retries')->default(1);
                $table->boolean('is_active')->default(false)->index();
                $table->boolean('is_default')->default(false)->index();
                $table->string('health_status', 32)->default('untested'); // untested, healthy, degraded, disabled
                $table->timestamp('last_tested_at')->nullable();
                $table->text('last_error')->nullable();
                $table->json('metadata')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_providers');
    }
};
