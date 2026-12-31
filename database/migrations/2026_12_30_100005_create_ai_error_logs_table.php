<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ai_error_logs')) {
            Schema::create('ai_error_logs', function (Blueprint $table) {
                $table->id();
                $table->string('tenant_id', 191)->nullable()->index();
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->string('feature_key', 64)->index();
                $table->string('provider', 64)->index();
                $table->string('model', 120)->nullable();
                $table->unsignedSmallInteger('http_status')->nullable();
                $table->string('error_code', 64)->nullable();
                $table->text('message');
                $table->string('trace_id', 64)->nullable()->index();
                $table->timestamp('created_at')->useCurrent()->index();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_error_logs');
    }
};
