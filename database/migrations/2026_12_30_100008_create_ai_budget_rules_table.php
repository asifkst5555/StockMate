<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ai_budget_rules')) {
            Schema::create('ai_budget_rules', function (Blueprint $table) {
                $table->id();
                $table->string('scope_type', 24)->index(); // global, plan, tenant, user
                $table->string('scope_id', 191)->nullable()->index();
                $table->decimal('monthly_budget_usd', 12, 2)->nullable();
                $table->unsignedBigInteger('monthly_token_limit')->nullable();
                $table->unsignedInteger('daily_request_limit')->nullable();
                $table->unsignedInteger('daily_voice_minutes_limit')->nullable();
                $table->unsignedTinyInteger('alert_threshold_pct')->default(80);
                $table->boolean('hard_stop')->default(true);
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();

                $table->unique(['scope_type', 'scope_id'], 'ai_budget_scope_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_budget_rules');
    }
};
