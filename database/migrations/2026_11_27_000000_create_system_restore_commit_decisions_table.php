<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('system_restore_commit_decisions', function (Blueprint $table) {
            $table->id();
            $table->string('restore_uid', 64)->index();
            $table->string('status', 32)->default('COMMITTED')->index();
            $table->timestamp('decided_at', 6)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('system_restore_commit_decisions');
    }
};
