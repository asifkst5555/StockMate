<?php

namespace Tests\Feature;

use App\Models\SystemBackup;
use App\Services\StorageReconciliationService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class StorageReconciliationAndCliTest extends TestCase
{
    protected string $testDir;
    protected string $backupDir;
    protected string $privateDir;
    protected string $uploadsDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->testDir = sys_get_temp_dir() . '/stockmate_reconcile_test_' . bin2hex(random_bytes(6));
        $this->backupDir = $this->testDir . '/backups/system';
        $this->privateDir = $this->testDir . '/private';
        $this->uploadsDir = $this->testDir . '/uploads';

        File::ensureDirectoryExists($this->backupDir);
        File::ensureDirectoryExists($this->privateDir);
        File::ensureDirectoryExists($this->uploadsDir);

        // Bind isolated services into Laravel container for CLI command tests
        $isolatedRetention = new \App\Services\BackupRetentionService(
            null,
            null,
            $this->privateDir . '/journals',
            $this->backupDir
        );
        $this->app->instance(\App\Services\BackupRetentionService::class, $isolatedRetention);

        $isolatedGc = new \App\Services\StagingGarbageCollectionService(
            null,
            null,
            $this->privateDir,
            $this->uploadsDir
        );
        $this->app->instance(\App\Services\StagingGarbageCollectionService::class, $isolatedGc);

        $isolatedReconciler = new \App\Services\StorageReconciliationService(
            $this->backupDir,
            $this->privateDir,
            $this->uploadsDir
        );
        $this->app->instance(\App\Services\StorageReconciliationService::class, $isolatedReconciler);

        if (!Schema::hasTable('system_backups')) {
            Schema::create('system_backups', function ($table) {
                $table->id();
                $table->string('backup_uid', 64)->unique();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('filename', 255);
                $table->string('disk', 32)->default('local');
                $table->string('file_path', 500);
                $table->unsignedBigInteger('file_size')->default(0);
                $table->json('table_counts')->nullable();
                $table->json('media_counts')->nullable();
                $table->string('checksum', 64)->default('');
                $table->json('manifest')->nullable();
                $table->boolean('is_encrypted')->default(true);
                $table->string('status', 32)->default('in_progress');
                $table->text('error_message')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('store_backups')) {
            Schema::create('store_backups', function ($table) {
                $table->id();
                $table->unsignedBigInteger('store_id');
                $table->string('backup_uid', 64)->unique();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('filename', 255);
                $table->string('disk', 32)->default('local');
                $table->string('file_path', 500);
                $table->unsignedBigInteger('file_size')->default(0);
                $table->string('checksum', 64)->default('');
                $table->string('status', 32)->default('in_progress');
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('system_restore_audits')) {
            Schema::create('system_restore_audits', function ($table) {
                $table->id();
                $table->string('restore_uid', 64)->nullable();
                $table->string('backup_uid', 64)->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('source_filename', 255)->nullable();
                $table->json('tables_restored')->nullable();
                $table->unsignedInteger('media_files_restored')->default(0);
                $table->string('pre_restore_snapshot_path', 255)->nullable();
                $table->string('status', 32)->default('started');
                $table->text('failure_reason')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->text('user_agent')->nullable();
                $table->timestamps();
            });
        }
    }

    protected function tearDown(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            Schema::dropIfExists('system_backups');
            Schema::dropIfExists('store_backups');
            Schema::dropIfExists('system_restore_audits');
        }

        if (File::isDirectory($this->testDir)) {
            File::deleteDirectory($this->testDir);
        }
        parent::tearDown();
    }

    /**
     * TEST-01: Reconciler classifies missing physical archives correctly.
     */
    public function test_reconciler_detects_missing_physical_archive(): void
    {
        SystemBackup::create([
            'backup_uid' => 'missing-archive-uid',
            'user_id' => 1,
            'filename' => 'missing_file.smb',
            'disk' => 'local',
            'file_path' => 'backups/system/missing_file.smb',
            'file_size' => 5000,
            'status' => SystemBackup::STATUS_VERIFIED,
        ]);

        $reconciler = new StorageReconciliationService($this->backupDir, $this->privateDir, $this->uploadsDir);
        $report = $reconciler->reconcile();

        $missingItems = array_filter(
            $report['system_backups'],
            fn($b) => $b['classification'] === StorageReconciliationService::CLASSIFICATION_MISSING_PHYSICAL_ARTIFACT
        );

        $this->assertCount(1, $missingItems);
        $item = array_values($missingItems)[0];
        $this->assertSame('missing-archive-uid', $item['backup_uid']);
    }

    /**
     * TEST-02: Reconciler classifies unreferenced physical files as UNREFERENCED_POTENTIALLY_VALUABLE.
     */
    public function test_reconciler_identifies_unreferenced_archives_as_potentially_valuable(): void
    {
        // Place unreferenced archive on disk
        $unrefPath = $this->backupDir . '/unreferenced_backup_20261128.smb';
        file_put_contents($unrefPath, 'smb_archive_data');

        $reconciler = new StorageReconciliationService($this->backupDir, $this->privateDir, $this->uploadsDir);
        $report = $reconciler->reconcile();

        $unrefItems = array_filter(
            $report['system_backups'],
            fn($b) => $b['classification'] === StorageReconciliationService::CLASSIFICATION_UNREFERENCED_POTENTIALLY_VALUABLE
        );

        $this->assertCount(1, $unrefItems);
        $item = array_values($unrefItems)[0];
        $this->assertSame('unreferenced_backup_20261128.smb', $item['filename']);
    }

    /**
     * TEST-03: CLI stockmate:prune-backups defaults to dry-run and --force is non-executing.
     */
    public function test_cli_prune_backups_runs_dry_run_and_force_is_non_executing(): void
    {
        $this->artisan('stockmate:prune-backups')
            ->expectsOutputToContain('STOCKMATE BACKUP RETENTION & PRUNE EVALUATION (DRY-RUN DIAGNOSTIC)')
            ->expectsOutputToContain('DRY-RUN ONLY')
            ->assertExitCode(0);

        // With --force
        $this->artisan('stockmate:prune-backups', ['--force' => true])
            ->expectsOutputToContain('The --force flag is strictly non-executing in Gate 3.3.5')
            ->assertExitCode(0);
    }

    /**
     * TEST-04: CLI stockmate:cleanup-stale-artifacts defaults to dry-run and --force is non-executing.
     */
    public function test_cli_cleanup_stale_artifacts_runs_dry_run(): void
    {
        $this->artisan('stockmate:cleanup-stale-artifacts')
            ->expectsOutputToContain('STOCKMATE STALE ARTIFACT GARBAGE COLLECTION (DRY-RUN DIAGNOSTIC)')
            ->expectsOutputToContain('DRY-RUN ONLY')
            ->assertExitCode(0);

        $this->artisan('stockmate:cleanup-stale-artifacts', ['--force' => true])
            ->expectsOutputToContain('The --force flag is strictly non-executing in Gate 3.3.5')
            ->assertExitCode(0);
    }

    /**
     * TEST-05: CLI stockmate:audit-storage executes read-only reconciliation.
     */
    public function test_cli_audit_storage_runs_read_only(): void
    {
        $this->artisan('stockmate:audit-storage')
            ->expectsOutputToContain('STOCKMATE STORAGE RECONCILIATION & AUDIT REPORT (READ-ONLY)')
            ->expectsOutputToContain('READ-ONLY')
            ->assertExitCode(0);
    }

    /**
     * TEST-06: Commands refuse execution when active unresolved WAL journal exists.
     */
    public function test_commands_refuse_when_unresolved_wal_present(): void
    {
        // Place an active unresolved WAL in test directory
        $journalDir = $this->privateDir . '/journals';
        File::ensureDirectoryExists($journalDir);
        file_put_contents($journalDir . '/restore_unresolved_test_uid.wal', '{"seq":1}');

        $this->artisan('stockmate:prune-backups')
            ->expectsOutputToContain('Unresolved restore or crash recovery operations detected')
            ->assertExitCode(1);

        $this->artisan('stockmate:cleanup-stale-artifacts')
            ->expectsOutputToContain('Unresolved restore or crash recovery operations detected')
            ->assertExitCode(1);
    }
}
