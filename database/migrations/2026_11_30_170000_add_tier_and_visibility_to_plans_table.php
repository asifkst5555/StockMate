<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Additive and backward-compatible fields for plans table.
     */
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->string('tier', 32)->default('standard')->after('name');
            $table->boolean('is_active')->default(true)->after('assign_while_register')->index();
            $table->boolean('is_public')->default(true)->after('is_active')->index();
            $table->unsignedInteger('custom_duration_days')->nullable()->after('trial_days');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->dropIndex(['is_active']);
            $table->dropIndex(['is_public']);
            $table->dropColumn(['tier', 'is_active', 'is_public', 'custom_duration_days']);
        });
    }
};
