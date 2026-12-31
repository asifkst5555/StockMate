<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ai_messages')) {
            Schema::create('ai_messages', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('ai_conversation_id')->index();
                $table->string('role', 24); // user, assistant, tool, system
                $table->longText('content');
                $table->json('tool_calls')->nullable();
                $table->string('tool_name', 80)->nullable();
                $table->json('metadata')->nullable();
                $table->string('provider', 64)->nullable();
                $table->string('model', 120)->nullable();
                $table->unsignedInteger('tokens_in')->default(0);
                $table->unsignedInteger('tokens_out')->default(0);
                $table->unsignedInteger('latency_ms')->default(0);
                $table->string('feedback', 16)->nullable(); // up, down
                $table->string('feedback_note', 500)->nullable();
                $table->timestamps();

                $table->foreign('ai_conversation_id')
                    ->references('id')
                    ->on('ai_conversations')
                    ->onDelete('cascade');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_messages');
    }
};
