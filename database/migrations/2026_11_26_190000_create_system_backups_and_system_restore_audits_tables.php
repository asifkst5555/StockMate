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
        if (!Schema::hasTable('system_backups')) {
            Schema::create('system_backups', function (Blueprint $table) {
                $table->id();
                $table->string('backup_uid', 64)->unique();
                $table->unsignedBigInteger('user_id');
                $table->string('filename', 255);
                $table->string('disk', 50)->default('local');
                $table->string('file_path', 255);
                $table->unsignedBigInteger('file_size')->default(0);
                $table->json('table_counts')->nullable();
                $table->json('media_counts')->nullable();
                $table->string('checksum', 64)->default('');
                $table->json('manifest')->nullable();
                $table->boolean('is_encrypted')->default(true);
                $table->enum('status', ['pending', 'in_progress', 'completed', 'failed', 'verified'])->default('pending');
                $table->text('error_message')->nullable();
                $table->timestamps();

                $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
                $table->index(['status', 'created_at']);
                $table->index('id');
            });
        }

        if (!Schema::hasTable('system_restore_audits')) {
            Schema::create('system_restore_audits', function (Blueprint $table) {
                $table->id();
                $table->string('restore_uid', 64)->unique();
                $table->string('backup_uid', 64)->nullable();
                $table->unsignedBigInteger('user_id');
                $table->string('source_filename', 255);
                $table->json('tables_restored')->nullable();
                $table->unsignedInteger('media_files_restored')->default(0);
                $table->string('pre_restore_snapshot_path', 255)->nullable();
                $table->enum('status', ['started', 'completed', 'failed', 'rolled_back'])->default('started');
                $table->text('failure_reason')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->text('user_agent')->nullable();
                $table->timestamps();

                $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
                $table->index(['backup_uid', 'status']);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('system_restore_audits');
        Schema::dropIfExists('system_backups');
    }
};
