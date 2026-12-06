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
        if (! Schema::hasTable('report_templates')) {
            Schema::create('report_templates', function (Blueprint $table) {
                $table->id();
                $table->string('tenant_id')->index();
                $table->unsignedBigInteger('store_id')->index();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('name', 191);
                $table->string('module', 64)->index();
                $table->json('config_json');
                $table->enum('visibility', ['private', 'store_shared'])->default('private')->index();
                $table->timestamps();

                $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
                $table->foreign('store_id')->references('id')->on('stores')->onDelete('cascade');
                $table->index(['tenant_id', 'store_id', 'visibility']);
            });
        }

        if (! Schema::hasTable('report_schedules')) {
            Schema::create('report_schedules', function (Blueprint $table) {
                $table->id();
                $table->string('tenant_id')->index();
                $table->unsignedBigInteger('store_id')->index();
                $table->unsignedBigInteger('user_id')->index();
                $table->unsignedBigInteger('report_template_id')->index();
                $table->enum('frequency', ['daily', 'weekly', 'monthly'])->default('daily');
                $table->string('run_at', 8)->default('08:00');
                $table->unsignedTinyInteger('day_of_week')->nullable();
                $table->unsignedTinyInteger('day_of_month')->nullable();
                $table->enum('format', ['xlsx', 'csv', 'pdf'])->default('xlsx');
                $table->json('recipients_json')->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->timestamp('last_run_at')->nullable();
                $table->timestamp('next_run_at')->nullable()->index();
                $table->string('last_run_window', 64)->nullable();
                $table->timestamps();

                $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
                $table->foreign('store_id')->references('id')->on('stores')->onDelete('cascade');
                $table->foreign('report_template_id')->references('id')->on('report_templates')->onDelete('cascade');
                $table->unique(['id', 'last_run_window']);
            });
        }

        if (! Schema::hasTable('export_jobs')) {
            Schema::create('export_jobs', function (Blueprint $table) {
                $table->id();
                $table->string('tenant_id')->index();
                $table->unsignedBigInteger('store_id')->index();
                $table->unsignedBigInteger('user_id')->index();
                $table->unsignedBigInteger('report_template_id')->nullable()->index();
                $table->string('module', 64)->index();
                $table->enum('format', ['xlsx', 'csv', 'pdf'])->default('xlsx');
                $table->enum('status', ['pending', 'processing', 'completed', 'failed', 'expired'])->default('pending')->index();
                $table->json('config_json')->nullable();
                $table->string('idempotency_key', 128)->nullable();
                $table->string('file_path')->nullable();
                $table->string('disk', 64)->default('local_protected');
                $table->unsignedInteger('row_count')->default(0);
                $table->timestamp('expires_at')->nullable()->index();
                $table->text('error_message')->nullable();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();

                $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
                $table->foreign('store_id')->references('id')->on('stores')->onDelete('cascade');
                $table->foreign('report_template_id')->references('id')->on('report_templates')->onDelete('set null');
                $table->index(['tenant_id', 'store_id', 'idempotency_key']);
            });
        }

        if (! Schema::hasTable('import_jobs')) {
            Schema::create('import_jobs', function (Blueprint $table) {
                $table->id();
                $table->string('tenant_id')->index();
                $table->unsignedBigInteger('store_id')->index();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('module', 64)->index();
                $table->enum('mode', ['operational', 'opening_balance', 'historical_migration'])->default('operational');
                $table->enum('duplicate_strategy', ['skip', 'update_existing', 'upsert', 'reject'])->default('skip');
                $table->string('file_path');
                $table->string('file_name');
                $table->string('file_hash', 64)->nullable()->index();
                $table->string('idempotency_key', 128)->nullable();
                $table->string('disk', 64)->default('local_protected');
                $table->enum('status', ['pending', 'previewed', 'processing', 'completed', 'completed_with_errors', 'failed', 'cancelled', 'rolled_back'])->default('pending')->index();
                $table->json('mapping_json')->nullable();
                $table->json('options_json')->nullable();
                $table->unsignedInteger('total_rows')->default(0);
                $table->unsignedInteger('processed_rows')->default(0);
                $table->unsignedInteger('successful_rows')->default(0);
                $table->unsignedInteger('failed_rows')->default(0);
                $table->unsignedInteger('current_chunk')->default(0);
                $table->unsignedInteger('total_chunks')->default(0);
                $table->text('error_summary')->nullable();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamp('rolled_back_at')->nullable();
                $table->unsignedBigInteger('rolled_back_by')->nullable();
                $table->timestamps();

                $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
                $table->foreign('store_id')->references('id')->on('stores')->onDelete('cascade');
                $table->index(['tenant_id', 'store_id', 'idempotency_key']);
            });
        }

        if (! Schema::hasTable('import_job_errors')) {
            Schema::create('import_job_errors', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('import_job_id')->index();
                $table->string('tenant_id')->index();
                $table->unsignedInteger('row_number');
                $table->text('error_message');
                $table->json('raw_data_json')->nullable();
                $table->timestamps();

                $table->foreign('import_job_id')->references('id')->on('import_jobs')->onDelete('cascade');
            });
        }

        if (! Schema::hasTable('import_job_records')) {
            Schema::create('import_job_records', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('import_job_id')->index();
                $table->string('tenant_id')->index();
                $table->unsignedBigInteger('store_id')->index();
                $table->string('entity_type', 128)->index();
                $table->unsignedBigInteger('entity_id')->index();
                $table->enum('action', ['created', 'updated']);
                $table->json('before_snapshot_json')->nullable();
                $table->json('after_snapshot_json')->nullable();
                $table->string('before_hash', 64)->nullable();
                $table->string('after_hash', 64)->nullable();
                $table->boolean('is_rolled_back')->default(false)->index();
                $table->timestamp('rolled_back_at')->nullable();
                $table->string('reversal_reference', 128)->nullable();
                $table->timestamps();

                $table->foreign('import_job_id')->references('id')->on('import_jobs')->onDelete('cascade');
                $table->index(['tenant_id', 'store_id', 'entity_type', 'entity_id'], 'idx_import_lineage_entity');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('import_job_records');
        Schema::dropIfExists('import_job_errors');
        Schema::dropIfExists('import_jobs');
        Schema::dropIfExists('export_jobs');
        Schema::dropIfExists('report_schedules');
        Schema::dropIfExists('report_templates');
    }
};
