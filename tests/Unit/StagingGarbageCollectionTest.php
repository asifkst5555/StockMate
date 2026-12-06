<?php

namespace Tests\Unit;

use App\Models\SystemRestoreAudit;
use App\Services\RestoreOperationalGuard;
use App\Services\RestoreWriterLock;
use App\Services\StagingGarbageCollectionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class StagingGarbageCollectionTest extends TestCase
{
    protected string $testDir;
    protected string $privateDir;
    protected string $uploadsDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->testDir = sys_get_temp_dir() . '/stockmate_gc_test_' . bin2hex(random_bytes(6));
        $this->privateDir = $this->testDir . '/private';
        $this->uploadsDir = $this->testDir . '/uploads';

        File::ensureDirectoryExists($this->privateDir);
        File::ensureDirectoryExists($this->uploadsDir);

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
            Schema::dropIfExists('system_restore_audits');
        }

        if (File::isDirectory($this->testDir)) {
            File::deleteDirectory($this->testDir);
        }
        parent::tearDown();
    }

    /**
     * TEST-01: Artifacts modified within 2-hour grace period are protected.
     */
    public function test_artifacts_within_two_hour_grace_period_are_protected(): void
    {
        // Staging directory created 30 minutes ago
        $stagingDir = $this->privateDir . '/staging_media_recent_123';
        File::ensureDirectoryExists($stagingDir);
        touch($stagingDir, time() - 1800);

        $service = new StagingGarbageCollectionService(null, null, $this->privateDir, $this->uploadsDir);
        $evaluation = $service->evaluateStaleArtifacts();

        $this->assertSame(1, $evaluation['summary']['total_scanned']);
        $this->assertSame(1, $evaluation['summary']['total_protected_grace_period']);
        $this->assertSame(0, $evaluation['summary']['total_stale_candidates']);

        $artifact = $evaluation['artifacts'][0];
        $this->assertSame('PROTECTED_WITHIN_GRACE_PERIOD', $artifact['classification']);
        $this->assertFalse($artifact['eligible_for_prune']);

        // File must not be deleted
        $this->assertDirectoryExists($stagingDir);
    }

    /**
     * TEST-02: Stale artifacts older than 2 hours without active lock/audit/journal are flagged as candidates.
     */
    public function test_stale_artifacts_older_than_two_hours_flagged_as_candidates(): void
    {
        // Abandoned temp zip created 3 hours ago
        $tempZip = $this->privateDir . '/temp_backup_old_uid_999.zip';
        file_put_contents($tempZip, 'zip_bytes_data');
        touch($tempZip, time() - 10800);

        $service = new StagingGarbageCollectionService(null, null, $this->privateDir, $this->uploadsDir);
        $evaluation = $service->evaluateStaleArtifacts();

        $this->assertSame(1, $evaluation['summary']['total_scanned']);
        $this->assertSame(1, $evaluation['summary']['total_stale_candidates']);

        $artifact = $evaluation['artifacts'][0];
        $this->assertSame('STALE_CANDIDATE_REQUIRING_FUTURE_AUTHORIZATION', $artifact['classification']);
        $this->assertTrue($artifact['eligible_for_prune']);

        // Non-destructive: file must remain on disk
        $this->assertFileExists($tempZip);
    }

    /**
     * TEST-03: Artifacts associated with an active restore audit are protected even if older than 2 hours.
     */
    public function test_artifacts_with_active_audit_are_protected(): void
    {
        $restoreUid = 'active_audit_restore_123';

        SystemRestoreAudit::create([
            'restore_uid' => $restoreUid,
            'backup_uid' => 'backup_1',
            'user_id' => 1,
            'source_filename' => 'backup.smb',
            'status' => 'in_progress',
        ]);

        $stagingDir = $this->privateDir . "/staging_media_{$restoreUid}";
        File::ensureDirectoryExists($stagingDir);
        touch($stagingDir, time() - 15000); // 4+ hours old

        $service = new StagingGarbageCollectionService(null, null, $this->privateDir, $this->uploadsDir);
        $evaluation = $service->evaluateStaleArtifacts();

        $this->assertSame(1, $evaluation['summary']['total_protected_active_operation']);
        $this->assertSame(0, $evaluation['summary']['total_stale_candidates']);

        $artifact = $evaluation['artifacts'][0];
        $this->assertSame('PROTECTED_ACTIVE_OPERATION', $artifact['classification']);
        $this->assertFalse($artifact['eligible_for_prune']);
    }

    /**
     * TEST-04: GC evaluation refused when writer lock is active.
     */
    public function test_gc_refused_when_writer_lock_is_active(): void
    {
        $mockLock = $this->getMockBuilder(RestoreWriterLock::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['isAcquired', 'getOwnerUid'])
            ->getMock();
        $mockLock->method('isAcquired')->willReturn(true);
        $mockLock->method('getOwnerUid')->willReturn('test-lock-owner');

        $service = new StagingGarbageCollectionService($mockLock, null, $this->privateDir, $this->uploadsDir);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Active writer lock is held');

        $service->evaluateStaleArtifacts();
    }
}
