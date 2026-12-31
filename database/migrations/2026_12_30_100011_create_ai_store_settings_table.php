<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ai_store_settings')) {
            Schema::create('ai_store_settings', function (Blueprint $table) {
                $table->id();
                $table->string('tenant_id', 191)->unique();
                $table->unsignedBigInteger('store_id')->nullable()->index();
                $table->text('custom_instructions')->nullable();
                $table->string('preferred_language', 12)->default('auto'); // auto, en, bn
                $table->boolean('voice_auto_play')->default(false);
                $table->string('tone', 32)->default('professional');
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_store_settings');
    }
};
