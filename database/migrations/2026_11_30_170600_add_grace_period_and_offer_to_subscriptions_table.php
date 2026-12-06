<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Additive lifecycle fields for subscriptions table.
     */
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->unsignedBigInteger('offer_id')->nullable()->after('plan_id')->index();
            $table->dateTime('grace_period_ends_at')->nullable()->after('trial_ends_at')->index();

            $table->foreign('offer_id')
                ->references('id')
                ->on('private_plan_offers')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropForeign(['offer_id']);
            $table->dropIndex(['offer_id']);
            $table->dropIndex(['grace_period_ends_at']);
            $table->dropColumn(['offer_id', 'grace_period_ends_at']);
        });
    }
};
