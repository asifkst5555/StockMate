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
        if (Schema::hasTable('recurring_expense_occurrences')) {
            return;
        }

        Schema::create('recurring_expense_occurrences', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id', 191)->index();
            $table->unsignedBigInteger('store_id')->nullable()->index();
            $table->unsignedBigInteger('recurring_expense_id')->index();
            $table->unsignedBigInteger('expense_id')->nullable()->unique();
            $table->date('occurrence_date')->index();
            $table->string('status', 24)->default('pending')->index(); // pending, processing, generated, failed, skipped
            $table->unsignedSmallInteger('attempt_count')->default(0);
            $table->decimal('amount_snapshot', 15, 2);
            $table->string('title_snapshot', 191);
            $table->string('correlation_id', 64)->nullable()->index();
            $table->timestamp('scheduled_for_at')->nullable();
            $table->timestamp('last_attempted_at')->nullable();
            $table->timestamp('executed_at')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->foreign('store_id')
                ->references('id')->on('stores')
                ->onDelete('cascade');
            $table->foreign('recurring_expense_id')
                ->references('id')->on('recurring_expenses')
                ->onDelete('cascade');
            $table->foreign('expense_id')
                ->references('id')->on('expenses')
                ->onDelete('set null');

            $table->unique(['recurring_expense_id', 'occurrence_date'], 'uniq_recurring_expense_occurrence');
            $table->index(['tenant_id', 'status', 'occurrence_date'], 'idx_rec_occ_tenant_status_date');
            $table->index(['recurring_expense_id', 'status'], 'idx_rec_occ_sched_status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('recurring_expense_occurrences');
    }
};
