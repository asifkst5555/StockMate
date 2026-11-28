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
        Schema::create('store_backups', function (Blueprint $table) {
            $table->id();
            $table->string('backup_uid', 64)->unique();
            $table->string('tenant_id', 255)->index();
            $table->unsignedBigInteger('store_id')->index();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('filename', 255);
            $table->string('disk', 50)->default('local_protected');
            $table->string('file_path', 255);
            $table->unsignedBigInteger('file_size')->default(0);
            $table->json('record_counts')->nullable();
            $table->json('media_counts')->nullable();
            $table->string('checksum', 64)->nullable();
            $table->json('manifest')->nullable();
            $table->string('status', 32)->default('pending'); // pending, completed, failed, verified
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->foreign('store_id')->references('id')->on('stores')->onDelete('cascade');
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
        });

        Schema::create('store_restore_audits', function (Blueprint $table) {
            $table->id();
            $table->string('restore_uid', 64)->unique();
            $table->string('tenant_id', 255)->index();
            $table->unsignedBigInteger('store_id')->index();
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedBigInteger('backup_id')->nullable()->index();
            $table->string('mode', 50)->default('safe_merge'); // dry_run, safe_merge
            $table->string('status', 50)->default('in_progress'); // in_progress, completed, failed, dry_run_passed, dry_run_failed
            $table->unsignedBigInteger('snapshot_backup_id')->nullable();
            $table->string('source_filename', 255)->nullable();
            $table->string('source_checksum', 64)->nullable();
            $table->json('manifest_summary')->nullable();
            $table->json('dry_run_results')->nullable();
            $table->json('execution_results')->nullable();
            $table->text('error_message')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            $table->foreign('store_id')->references('id')->on('stores')->onDelete('cascade');
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('store_restore_audits');
        Schema::dropIfExists('store_backups');
    }
};
