<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ai_conversations')) {
            Schema::create('ai_conversations', function (Blueprint $table) {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->string('tenant_id', 191)->index();
                $table->unsignedBigInteger('store_id')->nullable()->index();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('title', 200)->nullable();
                $table->string('agent_key', 64)->default('general_assistant');
                $table->text('rolling_summary')->nullable();
                $table->unsignedBigInteger('summary_through_message_id')->nullable();
                $table->string('status', 24)->default('active')->index(); // active, archived
                $table->timestamp('last_message_at')->nullable()->index();
                $table->timestamp('expires_at')->nullable()->index();
                $table->timestamps();

                $table->index(['tenant_id', 'user_id', 'status'], 'ai_conv_tenant_user_status_idx');
                $table->foreign('user_id')
                    ->references('id')
                    ->on('users')
                    ->onDelete('cascade');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_conversations');
    }
};
