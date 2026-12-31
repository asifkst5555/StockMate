<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ai_action_proposals')) {
            Schema::create('ai_action_proposals', function (Blueprint $table) {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->string('tenant_id')->index();
                $table->unsignedBigInteger('store_id')->nullable()->index();
                $table->unsignedBigInteger('user_id')->index();
                $table->unsignedBigInteger('ai_conversation_id')->nullable()->index();
                $table->unsignedBigInteger('ai_message_id')->nullable();
                $table->string('agent_key', 64)->default('general_assistant');
                $table->string('action_type', 64)->index();
                $table->string('title', 200);
                $table->text('summary')->nullable();
                $table->json('payload_json');
                $table->string('status', 32)->default('pending')->index();
                $table->timestamp('expires_at')->index();
                $table->timestamp('confirmed_at')->nullable();
                $table->unsignedBigInteger('confirmed_by')->nullable();
                $table->timestamp('executed_at')->nullable();
                $table->json('result_json')->nullable();
                $table->text('error_message')->nullable();
                $table->timestamps();

                $table->index(['tenant_id', 'user_id', 'status']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_action_proposals');
    }
};
