<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ai_models')) {
            Schema::create('ai_models', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('ai_provider_id')->index();
                $table->string('model_key', 120);
                $table->string('display_name', 150);
                $table->json('capabilities')->nullable(); // chat, streaming, tools, json_mode, vision, stt, tts
                $table->unsignedInteger('context_window')->default(128000);
                $table->unsignedInteger('max_output_tokens')->default(4096);
                $table->decimal('input_cost_per_1m', 12, 6)->default(0);
                $table->decimal('output_cost_per_1m', 12, 6)->default(0);
                $table->decimal('audio_input_cost_per_min', 12, 6)->default(0);
                $table->decimal('audio_output_cost_per_1k_chars', 12, 6)->default(0);
                $table->boolean('is_active')->default(true)->index();
                $table->boolean('is_default')->default(false);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();

                $table->unique(['ai_provider_id', 'model_key'], 'ai_models_provider_model_unique');
                $table->foreign('ai_provider_id')
                    ->references('id')
                    ->on('ai_providers')
                    ->onDelete('cascade');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_models');
    }
};
