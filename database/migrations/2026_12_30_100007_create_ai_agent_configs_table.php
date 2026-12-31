<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ai_agent_configs')) {
            Schema::create('ai_agent_configs', function (Blueprint $table) {
                $table->id();
                $table->string('agent_key', 64)->unique();
                $table->string('name', 120);
                $table->text('description')->nullable();
                $table->json('allowed_tools')->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_agent_configs');
    }
};
