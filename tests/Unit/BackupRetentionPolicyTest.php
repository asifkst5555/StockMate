<?php

namespace Tests\Unit;

use App\Models\StoreBackup;
use App\Models\SystemBackup;
use App\Models\SystemRestoreAudit;
use App\Services\BackupRetentionService;
use App\Services\RestoreOperationalGuard;
use App\Services\RestoreWriterLock;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BackupRetentionPolicyTest extends TestCase
{
    protected string $tempTestDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tempTestDir = sys_get_temp_dir() . '/stockmate_retention_test_' . bin2hex(random_bytes(6));
        File::ensureDirectoryExists($this->tempTestDir);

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

        if (File::isDirectory($this->tempTestDir)) {
            File::deleteDirectory($this->tempTestDir);
        }
        parent::tearDown();
    }

    /**
     * TEST-01: System backups retain newest 5 verified backups minimum.
     */
    public function test_system_backups_retain_newest_five_verified_minimum(): void
    {
        Carbon::setTestNow('2026-11-28 12:00:00');

        // Create 8 verified backups, all older than 30 days
        for ($i = 1; $i <= 8; $i++) {
            \Illuminate\Support\Facades\DB::table('system_backups')->insert([
                'backup_uid' => "sys-backup-{$i}",
                'user_id' => 1,
                'filename' => "backup_{$i}.smb",
                'disk' => 'local',
                'file_path' => "backups/system/backup_{$i}.smb",
                'file_size' => 1000,
                'checksum' => 'fake_hash',
                'status' => SystemBackup::STATUS_VERIFIED,
                'created_at' => Carbon::now()->subDays(40 + $i)->toDateTimeString(),
                'updated_at' => Carbon::now()->subDays(40 + $i)->toDateTimeString(),
            ]);
        }

        $service = new BackupRetentionService();
        $evaluation = $service->evaluateSystemBackups();

        $this->assertCount(8, $evaluation);

        // Newest 5 (ranks 1 to 5) must be RETAIN_MINIMUM_COUNT
        $retainedMinCount = array_filter($evaluation, fn($b) => $b['classification'] === 'RETAIN_MINIMUM_COUNT');
        $this->assertCount(5, $retainedMinCount);

        // Remaining 3 must be PRUNE_CANDIDATE
        $pruneCandidates = array_filter($evaluation, fn($b) => $b['classification'] === 'PRUNE_CANDIDATE');
        $this->assertCount(3, $pruneCandidates);

        Carbon::setTestNow();
    }

    /**
     * TEST-02: System backups retain all verified backups within 30 days even if > 5.
     */
    public function test_system_backups_retain_all_within_30_days(): void
    {
        Carbon::setTestNow('2026-11-28 12:00:00');

        // Create 7 verified backups within last 20 days
        for ($i = 1; $i <= 7; $i++) {
            SystemBackup::create([
                'backup_uid' => "recent-sys-{$i}",
                'user_id' => 1,
                'filename' => "recent_backup_{$i}.smb",
                'disk' => 'local',
                'file_path' => "backups/system/recent_{$i}.smb",
                'file_size' => 1000,
                'checksum' => 'fake_hash',
                'status' => SystemBackup::STATUS_VERIFIED,
                'created_at' => Carbon::now()->subDays($i),
                'updated_at' => Carbon::now()->subDays($i),
            ]);
        }

        $service = new BackupRetentionService();
        $evaluation = $service->evaluateSystemBackups();

        // Zero prune candidates: all 7 must be retained (5 by count, 2 by age window)
        $pruneCandidates = array_filter($evaluation, fn($b) => $b['classification'] === 'PRUNE_CANDIDATE');
        $this->assertCount(0, $pruneCandidates);

        $ageWindow = array_filter($evaluation, fn($b) => $b['classification'] === 'RETAIN_AGE_WINDOW');
        $this->assertCount(2, $ageWindow);

        Carbon::setTestNow();
    }

    /**
     * TEST-03: Anti-starvation prevents pruning the sole surviving verified backup.
     */
    public function test_anti_starvation_protects_sole_surviving_system_backup(): void
    {
        Carbon::setTestNow('2026-11-28 12:00:00');

        // Only 1 verified backup, created 100 days ago
        SystemBackup::create([
            'backup_uid' => "sole-verified-1",
            'user_id' => 1,
            'filename' => "sole_backup.smb",
            'disk' => 'local',
            'file_path' => "backups/system/sole.smb",
            'file_size' => 1000,
            'checksum' => 'fake_hash',
            'status' => SystemBackup::STATUS_VERIFIED,
            'created_at' => Carbon::now()->subDays(100),
            'updated_at' => Carbon::now()->subDays(100),
        ]);

        $service = new BackupRetentionService();
        $evaluation = $service->evaluateSystemBackups();

        $this->assertCount(1, $evaluation);
        $this->assertSame('RETAIN_SOLE_SURVIVING', $evaluation[0]['classification']);
        $this->assertFalse($evaluation[0]['eligible_for_prune']);

        Carbon::setTestNow();
    }

    /**
     * TEST-04: Unverified backups are never classified as safe to remove.
     */
    public function test_unverified_backups_never_classified_as_safe_to_remove(): void
    {
        Carbon::setTestNow('2026-11-28 12:00:00');

        SystemBackup::create([
            'backup_uid' => "failed-backup-1",
            'user_id' => 1,
            'filename' => "failed.smb",
            'disk' => 'local',
            'file_path' => "backups/system/failed.smb",
            'file_size' => 0,
            'checksum' => '',
            'status' => SystemBackup::STATUS_FAILED,
            'created_at' => Carbon::now()->subDays(50),
            'updated_at' => Carbon::now()->subDays(50),
        ]);

        $service = new BackupRetentionService();
        $evaluation = $service->evaluateSystemBackups();

        $this->assertCount(1, $evaluation);
        $this->assertSame('RETAIN_UNVERIFIED', $evaluation[0]['classification']);
        $this->assertFalse($evaluation[0]['eligible_for_prune']);

        Carbon::setTestNow();
    }

    /**
     * TEST-05: Store backups retain newest 5 per store and enforce per-store isolation.
     */
    public function test_store_backups_isolated_per_store(): void
    {
        // Store 1: 7 backups (newest 5 retained, 2 candidates)
        for ($i = 1; $i <= 7; $i++) {
            StoreBackup::create([
                'store_id' => 1,
                'backup_uid' => "store1-bkp-{$i}",
                'filename' => "store1_{$i}.zip",
                'file_path' => "store1_{$i}.zip",
                'file_size' => 500,
                'status' => 'verified',
            ]);
        }

        // Store 2: 2 backups (both retained, 1 sole surviving protection check if 1)
        for ($j = 1; $j <= 2; $j++) {
            StoreBackup::create([
                'store_id' => 2,
                'backup_uid' => "store2-bkp-{$j}",
                'filename' => "store2_{$j}.zip",
                'file_path' => "store2_{$j}.zip",
                'file_size' => 500,
                'status' => 'verified',
            ]);
        }

        $service = new BackupRetentionService();
        $evaluation = $service->evaluateStoreBackups();

        $this->assertCount(9, $evaluation);

        // Store 1 prune candidates: exactly 2
        $store1Candidates = array_filter($evaluation, fn($b) => $b['store_id'] === 1 && $b['eligible_for_prune']);
        $this->assertCount(2, $store1Candidates);

        // Store 2 prune candidates: 0
        $store2Candidates = array_filter($evaluation, fn($b) => $b['store_id'] === 2 && $b['eligible_for_prune']);
        $this->assertCount(0, $store2Candidates);
    }

    /**
     * TEST-06: Pre-restore snapshot retention rules.
     */
    public function test_pre_restore_snapshots_retention_rules(): void
    {
        Carbon::setTestNow('2026-11-28 12:00:00');

        // Snapshot 1: Associated with failed restore -> Retained indefinitely
        \Illuminate\Support\Facades\DB::table('system_restore_audits')->insert([
            'restore_uid' => 'failed-restore-1',
            'backup_uid' => 'backup-1',
            'user_id' => 1,
            'source_filename' => 'backup.smb',
            'pre_restore_snapshot_path' => 'backups/system/snapshot_1.smb',
            'status' => 'failed',
            'created_at' => Carbon::now()->subDays(60)->toDateTimeString(),
            'updated_at' => Carbon::now()->subDays(60)->toDateTimeString(),
        ]);

        // Snapshot 2: Completed restore, but < 14 days old -> Retained in verification grace period
        \Illuminate\Support\Facades\DB::table('system_restore_audits')->insert([
            'restore_uid' => 'completed-restore-recent',
            'backup_uid' => 'backup-2',
            'user_id' => 1,
            'source_filename' => 'backup.smb',
            'pre_restore_snapshot_path' => 'backups/system/snapshot_2.smb',
            'status' => 'completed',
            'created_at' => Carbon::now()->subDays(5)->toDateTimeString(),
            'updated_at' => Carbon::now()->subDays(5)->toDateTimeString(),
        ]);

        // Snapshot 3: Completed restore, > 14 days old -> Prune candidate
        \Illuminate\Support\Facades\DB::table('system_restore_audits')->insert([
            'restore_uid' => 'completed-restore-old',
            'backup_uid' => 'backup-3',
            'user_id' => 1,
            'source_filename' => 'backup.smb',
            'pre_restore_snapshot_path' => 'backups/system/snapshot_3.smb',
            'status' => 'completed',
            'created_at' => Carbon::now()->subDays(20)->toDateTimeString(),
            'updated_at' => Carbon::now()->subDays(20)->toDateTimeString(),
        ]);

        $service = new BackupRetentionService();
        $evaluation = $service->evaluatePreRestoreSnapshots();

        $this->assertCount(3, $evaluation);

        $s1 = collect($evaluation)->firstWhere('restore_uid', 'failed-restore-1');
        $this->assertSame('RETAIN_INDEFINITE_FAILED_OR_UNRESOLVED', $s1['classification']);
        $this->assertFalse($s1['eligible_for_prune']);

        $s2 = collect($evaluation)->firstWhere('restore_uid', 'completed-restore-recent');
        $this->assertSame('RETAIN_SNAPSHOT_GRACE_PERIOD', $s2['classification']);
        $this->assertFalse($s2['eligible_for_prune']);

        $s3 = collect($evaluation)->firstWhere('restore_uid', 'completed-restore-old');
        $this->assertSame('PRUNE_CANDIDATE_SNAPSHOT', $s3['classification']);
        $this->assertTrue($s3['eligible_for_prune']);

        Carbon::setTestNow();
    }

    /**
     * TEST-07: Evaluation is rejected if writer lock is held.
     */
    public function test_evaluation_rejected_when_writer_lock_held(): void
    {
        $mockLock = $this->getMockBuilder(RestoreWriterLock::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['isAcquired', 'getOwnerUid'])
            ->getMock();
        $mockLock->method('isAcquired')->willReturn(true);
        $mockLock->method('getOwnerUid')->willReturn('test-owner-uid');

        $service = new BackupRetentionService($mockLock);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Active backup or restore lock is held');

        $service->evaluateRetention();
    }

    /**
     * TEST-08: Exactly five verified backups preserves all 5 and prunes 0.
     */
    public function test_system_backups_exactly_five_verified_preserves_all_with_zero_pruned(): void
    {
        Carbon::setTestNow('2026-11-28 12:00:00');

        for ($i = 1; $i <= 5; $i++) {
            SystemBackup::create([
                'backup_uid' => "exact-5-{$i}",
                'user_id' => 1,
                'filename' => "backup_exact_{$i}.smb",
                'disk' => 'local',
                'file_path' => "backups/system/backup_exact_{$i}.smb",
                'file_size' => 1000,
                'checksum' => 'fake_hash',
                'status' => SystemBackup::STATUS_VERIFIED,
                'created_at' => Carbon::now()->subDays(60 + $i),
                'updated_at' => Carbon::now()->subDays(60 + $i),
            ]);
        }

        $service = new BackupRetentionService();
        $evaluation = $service->evaluateSystemBackups();

        $this->assertCount(5, $evaluation);
        $pruneCandidates = array_filter($evaluation, fn($b) => $b['eligible_for_prune']);
        $this->assertCount(0, $pruneCandidates);

        $retainedMinCount = array_filter($evaluation, fn($b) => $b['classification'] === 'RETAIN_MINIMUM_COUNT');
        $this->assertCount(5, $retainedMinCount);

        Carbon::setTestNow();
    }

    /**
     * TEST-09: Incomplete or in-progress restore snapshots retained indefinitely.
     */
    public function test_incomplete_or_in_progress_restore_snapshots_retained_indefinitely(): void
    {
        Carbon::setTestNow('2026-11-28 12:00:00');

        $statuses = ['started', 'in_progress', 'quarantine_staged', 'failed', 'rolled_back'];
        foreach ($statuses as $idx => $st) {
            \Illuminate\Support\Facades\DB::table('system_restore_audits')->insert([
                'restore_uid' => "restore-status-{$st}-{$idx}",
                'backup_uid' => "backup-{$idx}",
                'user_id' => 1,
                'source_filename' => "backup_{$idx}.smb",
                'pre_restore_snapshot_path' => "backups/system/snapshot_{$idx}.smb",
                'status' => $st,
                'created_at' => Carbon::now()->subDays(100 + $idx)->toDateTimeString(),
                'updated_at' => Carbon::now()->subDays(100 + $idx)->toDateTimeString(),
            ]);
        }

        $service = new BackupRetentionService();
        $evaluation = $service->evaluatePreRestoreSnapshots();

        $this->assertCount(count($statuses), $evaluation);
        foreach ($evaluation as $entry) {
            $this->assertSame(
                'RETAIN_INDEFINITE_FAILED_OR_UNRESOLVED',
                $entry['classification'],
                "Snapshot with status {$entry['restore_status']} should be retained indefinitely"
            );
            $this->assertFalse($entry['eligible_for_prune']);
        }

        Carbon::setTestNow();
    }

    /**
     * TEST-10: Retention rejects evaluation when crash recovery unresolved WAL is present.
     */
    public function test_evaluation_rejected_when_unresolved_recovery_present(): void
    {
        $journalsDir = $this->tempTestDir . '/journals';
        File::ensureDirectoryExists($journalsDir);
        File::put($journalsDir . '/restore_unresolved_test.wal', json_encode(['event' => 'START']));

        $service = new BackupRetentionService(null, null, $journalsDir);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Unresolved restore or crash recovery operations detected');

        $service->evaluateRetention();
    }
}
