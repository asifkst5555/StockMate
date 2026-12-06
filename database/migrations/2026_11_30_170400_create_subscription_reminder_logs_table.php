<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Deduplication ledger for subscription reminder dispatches.
     */
    public function up(): void
    {
        Schema::create('subscription_reminder_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('subscription_id');
            $table->string('reminder_stage', 32)->index()->comment('7_days_before, 3_days_before, 1_day_before, on_expiry, grace_period_ending');
            $table->string('channel', 32)->default('email')->index()->comment('email, in_app, sms');
            $table->string('sent_to', 255)->nullable()->comment('Recipient email or identifier');
            $table->string('status', 32)->default('sent')->index()->comment('sent, failed, pending_retry');
            $table->unsignedSmallInteger('attempts')->default(1);
            $table->text('last_error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->unique(
                ['subscription_id', 'reminder_stage', 'channel'],
                'sub_reminder_dedup_unique'
            );

            $table->foreign('subscription_id')
                ->references('id')
                ->on('subscriptions')
                ->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('subscription_reminder_logs');
    }
};
