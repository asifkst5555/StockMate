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
        if (Schema::hasTable('recurring_expenses')) {
            return;
        }

        Schema::create('recurring_expenses', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id', 191)->index();
            $table->unsignedBigInteger('store_id')->nullable()->index();
            $table->unsignedBigInteger('warehouse_id')->nullable()->index();
            $table->unsignedBigInteger('expense_category_id')->index();
            $table->unsignedBigInteger('assigned_user_id')->nullable()->index();
            $table->unsignedBigInteger('created_by_user_id')->nullable()->index();
            $table->unsignedBigInteger('updated_by_user_id')->nullable();

            $table->string('title', 191);
            $table->decimal('amount', 15, 2);
            $table->string('frequency', 20)->index(); // daily, weekly, monthly, yearly
            $table->unsignedTinyInteger('day_of_week')->nullable(); // 0 (Sun) - 6 (Sat)
            $table->unsignedTinyInteger('day_of_month')->nullable(); // 1 - 31
            $table->unsignedTinyInteger('month_of_year')->nullable(); // 1 - 12
            $table->string('timezone', 64)->default('UTC');

            $table->date('start_date')->index();
            $table->date('end_date')->nullable()->index();
            $table->date('next_occurrence_date')->nullable()->index();
            $table->date('last_generated_date')->nullable();

            $table->string('status', 24)->default('active')->index(); // active, paused, cancelled, completed
            $table->text('description')->nullable();
            $table->text('notes')->nullable();

            $table->timestamp('paused_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('last_error_at')->nullable();
            $table->text('last_error_message')->nullable();
            $table->timestamps();

            $table->foreign('store_id')
                ->references('id')->on('stores')
                ->onDelete('cascade');
            $table->foreign('warehouse_id')
                ->references('id')->on('warehouses')
                ->onDelete('set null');
            $table->foreign('expense_category_id')
                ->references('id')->on('expense_categories')
                ->onDelete('restrict');
            $table->foreign('assigned_user_id')
                ->references('id')->on('users')
                ->onDelete('set null');
            $table->foreign('created_by_user_id')
                ->references('id')->on('users')
                ->onDelete('set null');
            $table->foreign('updated_by_user_id')
                ->references('id')->on('users')
                ->onDelete('set null');

            $table->index(['tenant_id', 'status', 'next_occurrence_date'], 'idx_rec_exp_tenant_status_next');
            $table->index(['tenant_id', 'store_id', 'status'], 'idx_rec_exp_tenant_store_status');
            $table->index(['status', 'next_occurrence_date'], 'idx_rec_exp_due');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('recurring_expenses');
    }
};
