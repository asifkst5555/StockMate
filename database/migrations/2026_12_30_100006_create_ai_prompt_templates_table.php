<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ai_prompt_templates')) {
            Schema::create('ai_prompt_templates', function (Blueprint $table) {
                $table->id();
                $table->string('key', 64)->index();
                $table->string('agent_key', 64)->nullable()->index();
                $table->unsignedInteger('version')->default(1);
                $table->longText('system_prompt');
                $table->json('guardrails')->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                $table->unique(['key', 'version'], 'ai_prompt_key_version_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_prompt_templates');
    }
};
