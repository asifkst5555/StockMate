<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ai_usage_logs')) {
            Schema::create('ai_usage_logs', function (Blueprint $table) {
                $table->id();
                $table->string('tenant_id', 191)->nullable()->index();
                $table->unsignedBigInteger('store_id')->nullable()->index();
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->unsignedBigInteger('ai_conversation_id')->nullable()->index();
                $table->string('feature_key', 64)->index();
                $table->string('agent_key', 64)->nullable()->index();
                $table->string('provider', 64)->index();
                $table->string('model', 120);
                $table->unsignedInteger('tokens_in')->default(0);
                $table->unsignedInteger('tokens_out')->default(0);
                $table->decimal('audio_seconds', 10, 2)->default(0);
                $table->unsignedInteger('tts_chars')->default(0);
                $table->unsignedInteger('duration_ms')->default(0);
                $table->decimal('estimated_cost_usd', 12, 6)->default(0);
                $table->string('status', 32)->default('success')->index(); // success, fallback, error, budget_blocked
                $table->boolean('fallback_used')->default(false);
                $table->string('error_code', 64)->nullable();
                $table->timestamp('created_at')->useCurrent()->index();

                $table->index(['tenant_id', 'created_at'], 'ai_usage_tenant_created_idx');
                $table->index(['user_id', 'created_at'], 'ai_usage_user_created_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_usage_logs');
    }
};
