<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ai_feature_routes')) {
            Schema::create('ai_feature_routes', function (Blueprint $table) {
                $table->id();
                $table->string('feature_key', 64)->unique();
                $table->unsignedBigInteger('primary_model_id')->nullable()->index();
                $table->json('fallback_model_ids')->nullable();
                $table->decimal('temperature', 3, 2)->default(0.30);
                $table->unsignedInteger('max_tokens')->default(1200);
                $table->boolean('streaming_enabled')->default(true);
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();

                $table->foreign('primary_model_id')
                    ->references('id')
                    ->on('ai_models')
                    ->onDelete('set null');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_feature_routes');
    }
};
