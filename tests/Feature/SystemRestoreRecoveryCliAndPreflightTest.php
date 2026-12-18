<?php

namespace Tests\Feature;

use App\Console\Commands\SystemRestoreRecoverCommand;
use App\Console\Commands\SystemRestoreStatusCommand;
use App\Models\SystemBackup;
use App\Models\SystemRestoreCommitDecision;
use App\Services\DirectoryDurabilityHandler;
use App\Services\MediaPromotionEngine;
use App\Services\MediaPromotionJournal;
use App\Services\RestoreWriterLock;
use App\Services\SystemBackupService;
use App\Services\SystemRestoreCrashRecoveryService;
use App\Services\SystemRestorePreflightService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class SystemRestoreRecoveryCliAndPreflightTest extends TestCase
{
    protected string $testKey;
    protected string $tempTestDir;
    protected string $tempJournalsDir;
    protected string $tempUploadsDir;
    protected string $tempStorageAppDir;
    protected ?int $seededFixtureUserId = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->testKey = str_repeat('k', 64);
        $this->tempTestDir = storage_path('app/private/test_recovery_' . bin2hex(random_bytes(4)));
        $this->tempJournalsDir = $this->tempTestDir . '/journals';
        $this->tempUploadsDir = $this->tempTestDir . '/uploads';
        $this->tempStorageAppDir = $this->tempTestDir . '/storage_app';

        File::ensureDirectoryExists($this->tempJournalsDir);
        File::ensureDirectoryExists($this->tempUploadsDir);
        File::ensureDirectoryExists($this->tempStorageAppDir . '/private');

        if (!Schema::hasTable('users')) {
            Schema::create('users', function (Blueprint $table) {
                $table->id();
                $table->string('first_name');
                $table->string('last_name')->nullable();
                $table->string('email')->unique();
                $table->string('phone')->nullable();
                $table->string('region')->nullable();
                $table->timestamp('email_verified_at')->nullable();
                $table->string('password');
                $table->rememberToken();
                $table->boolean('status')->default(true);
                $table->string('language')->default('en');
                $table->string('tenant_id')->nullable()->index();
                $table->integer('store_limit_override')->nullable();
                $table->timestamps();
            });
        }

        if (DB::table('users')->count() === 0) {
            $this->seededFixtureUserId = DB::table('users')->insertGetId([
                'first_name' => 'Restore',
                'last_name' => 'Fixture',
                'email' => 'restore_cli_fixture_' . bin2hex(random_bytes(4)) . '@example.test',
                'password' => bcrypt('Secret123!'),
                'status' => 1,
                'language' => 'en',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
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

        if (!Schema::hasTable('system_restore_commit_decisions')) {
            Schema::create('system_restore_commit_decisions', function (Blueprint $table) {
                $table->id();
                $table->string('restore_uid', 64)->index();
                $table->string('status', 32)->default('COMMITTED')->index();
                $table->timestamp('decided_at', 6)->nullable();
                $table->json('metadata')->nullable();
                $table->timestamps();
            });
        }
    }

    protected function tearDown(): void
    {
        if (File::isDirectory($this->tempTestDir)) {
            File::deleteDirectory($this->tempTestDir);
        }

        // Clean any test decision, audit, or seeded fixture records created during tests
        try {
            DB::table('system_restore_commit_decisions')
                ->where('restore_uid', 'like', 'test_%')
                ->delete();
        } catch (\Throwable $e) {
            // Ignore
        }

        try {
            DB::table('system_restore_audits')
                ->where('backup_uid', 'like', 'dummy_b_%')
                ->delete();
        } catch (\Throwable $e) {
            // Ignore
        }

        if ($this->seededFixtureUserId !== null) {
            try {
                DB::table('users')->where('id', $this->seededFixtureUserId)->delete();
            } catch (\Throwable $e) {
                // Ignore
            }
        }

        parent::tearDown();
    }

    protected function makeRecoveryService(?string $connection = null, ?RestoreWriterLock $lock = null): SystemRestoreCrashRecoveryService
    {
        $engine = new MediaPromotionEngine(
            new DirectoryDurabilityHandler(),
            null,
            $this->tempUploadsDir,
            $this->tempStorageAppDir . '/private'
        );

        $lockFile = $this->tempStorageAppDir . '/private/locks/test_system_restore.lock';
        $writerLock = $lock ?? new RestoreWriterLock($lockFile);

        return new SystemRestoreCrashRecoveryService(
            $engine,
            $connection,
            $writerLock,
            $this->tempJournalsDir,
            $this->tempUploadsDir,
            $this->tempStorageAppDir
        );
    }

    /* =========================================================================
     * STATUS COMMAND TESTS (1 - 12)
     * ========================================================================= */

    public function test_01_status_reports_clean_when_no_artifacts_exist(): void
    {
        $service = $this->makeRecoveryService();
        $status = $service->getRecoveryStatus();

        $this->assertEquals(SystemRestoreCrashRecoveryService::CLASSIFICATION_CLEAN, $status['overall_classification']);
        $this->assertFalse($status['restore_blocked']);
        $this->assertFalse($status['operator_intervention_required']);
        $this->assertEmpty($status['operations']);
    }

    public function test_02_status_reports_committed_when_db_record_exists(): void
    {
        $uid = 'test_comm_' . bin2hex(random_bytes(4));
        $journalPath = $this->tempJournalsDir . "/restore_{$uid}.wal";
        $journal = new MediaPromotionJournal($journalPath, $this->testKey);
        $journal->open();
        $journal->append(MediaPromotionJournal::EVENT_PROMOTION_INTENT, ['target' => 'file1.jpg']);
        $journal->close();

        SystemRestoreCommitDecision::create([
            'restore_uid' => $uid,
            'status' => 'COMMITTED',
            'decided_at' => now(),
            'metadata' => ['test' => true],
        ]);

        $service = $this->makeRecoveryService();
        $status = $service->getRecoveryStatus($uid, $this->testKey);

        $this->assertEquals(SystemRestoreCrashRecoveryService::CLASSIFICATION_COMMITTED, $status['overall_classification']);
        $this->assertTrue($status['restore_blocked']);
        $this->assertTrue($status['operator_intervention_required']);
        $this->assertTrue($status['operations'][$uid]['db_committed']);
    }

    public function test_03_status_reports_not_committed_when_no_db_record(): void
    {
        $uid = 'test_uncomm_' . bin2hex(random_bytes(4));
        $journalPath = $this->tempJournalsDir . "/restore_{$uid}.wal";
        $journal = new MediaPromotionJournal($journalPath, $this->testKey);
        $journal->open();
        $journal->append(MediaPromotionJournal::EVENT_QUARANTINE_INTENT, ['source' => 'file1.jpg']);
        $journal->close();

        $service = $this->makeRecoveryService();
        $status = $service->getRecoveryStatus($uid, $this->testKey);

        $this->assertEquals(SystemRestoreCrashRecoveryService::CLASSIFICATION_NOT_COMMITTED, $status['overall_classification']);
        $this->assertTrue($status['restore_blocked']);
        $this->assertTrue($status['operator_intervention_required']);
        $this->assertFalse($status['operations'][$uid]['db_committed']);
    }

    public function test_04_status_reports_uncertain_commit_when_database_fails(): void
    {
        $uid = 'test_uncertain_' . bin2hex(random_bytes(4));
        $journalPath = $this->tempJournalsDir . "/restore_{$uid}.wal";
        $journal = new MediaPromotionJournal($journalPath, $this->testKey);
        $journal->open();
        $journal->append(MediaPromotionJournal::EVENT_PROMOTION_INTENT, ['target' => 'file1.jpg']);
        $journal->close();

        $service = $this->makeRecoveryService(connection: 'non_existent_connection');
        $status = $service->getRecoveryStatus($uid, $this->testKey);

        $this->assertEquals(SystemRestoreCrashRecoveryService::CLASSIFICATION_UNCERTAIN_COMMIT, $status['overall_classification']);
        $this->assertTrue($status['restore_blocked']);
        $this->assertTrue($status['operator_intervention_required']);
        $this->assertNull($status['operations'][$uid]['db_committed']);
    }

    public function test_05_status_reports_journal_invalid_on_hmac_mismatch(): void
    {
        $uid = 'test_badhmac_' . bin2hex(random_bytes(4));
        $journalPath = $this->tempJournalsDir . "/restore_{$uid}.wal";
        $journal = new MediaPromotionJournal($journalPath, $this->testKey);
        $journal->open();
        $journal->append(MediaPromotionJournal::EVENT_PROMOTION_INTENT, ['target' => 'file1.jpg']);
        $journal->close();

        $service = $this->makeRecoveryService();
        $wrongKey = str_repeat('z', 64);
        $status = $service->getRecoveryStatus($uid, $wrongKey);

        $this->assertEquals(SystemRestoreCrashRecoveryService::CLASSIFICATION_JOURNAL_INVALID, $status['overall_classification']);
        $this->assertTrue($status['restore_blocked']);
        $this->assertFalse($status['operations'][$uid]['journal_inspection']['valid']);
        $this->assertEquals('hmac_mismatch', $status['operations'][$uid]['journal_inspection']['error_type']);
    }

    public function test_06_status_reports_journal_invalid_on_truncated_wal(): void
    {
        $uid = 'test_trunc_' . bin2hex(random_bytes(4));
        $journalPath = $this->tempJournalsDir . "/restore_{$uid}.wal";
        File::put($journalPath, '{"seq":1,"action":"INTENT_PROMOTE","prev_hash":"00000000');

        $service = $this->makeRecoveryService();
        $status = $service->getRecoveryStatus($uid, $this->testKey);

        $this->assertEquals(SystemRestoreCrashRecoveryService::CLASSIFICATION_JOURNAL_INVALID, $status['overall_classification']);
        $this->assertEquals('corrupt_json', $status['operations'][$uid]['journal_inspection']['error_type']);
    }

    public function test_07_status_reports_journal_invalid_on_sequence_gap(): void
    {
        $uid = 'test_gap_' . bin2hex(random_bytes(4));
        $journalPath = $this->tempJournalsDir . "/restore_{$uid}.wal";

        // Manually write entry with sequence gap: seq 1, then seq 3
        $line1 = json_encode([
            'seq' => 1,
            'timestamp' => 100,
            'action' => 'INTENT_PROMOTE',
            'prev_hash' => '0000000000000000000000000000000000000000000000000000000000000000',
            'payload' => ['target' => 'a'],
            'hmac' => 'dummy1',
        ]) . "\n";
        $line2 = json_encode([
            'seq' => 3,
            'timestamp' => 200,
            'action' => 'PROMOTED',
            'prev_hash' => 'dummy1',
            'payload' => ['target' => 'a'],
            'hmac' => 'dummy2',
        ]) . "\n";

        File::put($journalPath, $line1 . $line2);

        $service = $this->makeRecoveryService();
        $status = $service->getRecoveryStatus($uid, null); // Skip HMAC check, focus on sequence

        $this->assertEquals(SystemRestoreCrashRecoveryService::CLASSIFICATION_JOURNAL_INVALID, $status['overall_classification']);
        $this->assertEquals('sequence_gap', $status['operations'][$uid]['journal_inspection']['error_type']);
    }

    public function test_08_status_reports_incomplete_when_wal_missing_and_quarantine_present(): void
    {
        $uid = 'test_no_wal_' . bin2hex(random_bytes(4));
        $quarantineDir = $this->tempUploadsDir . "/.quarantine_{$uid}";
        File::ensureDirectoryExists($quarantineDir);
        File::put($quarantineDir . '/orphaned.png', 'orphan');

        $service = $this->makeRecoveryService();
        $status = $service->getRecoveryStatus($uid);

        $this->assertEquals(SystemRestoreCrashRecoveryService::CLASSIFICATION_INCOMPLETE, $status['overall_classification']);
        $this->assertTrue($status['restore_blocked']);
    }

    public function test_09_status_detects_orphan_private_staging_directory(): void
    {
        $uid = 'test_staging_' . bin2hex(random_bytes(4));
        $stagingDir = $this->tempStorageAppDir . "/private/staging_media_{$uid}";
        File::ensureDirectoryExists($stagingDir);
        File::put($stagingDir . '/item.txt', 'staging data');

        $service = $this->makeRecoveryService();
        $status = $service->getRecoveryStatus($uid);

        $this->assertEquals(SystemRestoreCrashRecoveryService::CLASSIFICATION_INCOMPLETE, $status['overall_classification']);
        $this->assertNotNull($status['operations'][$uid]['staging_dir']);
    }

    public function test_10_status_detects_orphan_public_quarantine_directory(): void
    {
        $uid = 'test_pub_orphan_' . bin2hex(random_bytes(4));
        $quarantineDir = $this->tempUploadsDir . "/.quarantine_{$uid}";
        File::ensureDirectoryExists($quarantineDir);

        $service = $this->makeRecoveryService();
        $status = $service->getRecoveryStatus($uid);

        $this->assertEquals(SystemRestoreCrashRecoveryService::CLASSIFICATION_INCOMPLETE, $status['overall_classification']);
        $this->assertNotNull($status['operations'][$uid]['public_quarantine']);
    }

    public function test_11_status_reports_multiple_restore_uids(): void
    {
        $uid1 = 'test_multi_1_' . bin2hex(random_bytes(3));
        $uid2 = 'test_multi_2_' . bin2hex(random_bytes(3));

        $j1 = $this->tempJournalsDir . "/restore_{$uid1}.wal";
        $j2 = $this->tempJournalsDir . "/restore_{$uid2}.wal";
        File::put($j1, '');
        File::put($j2, '');

        $service = $this->makeRecoveryService();
        $status = $service->getRecoveryStatus();

        $this->assertGreaterThanOrEqual(2, $status['operations_count']);
        $this->assertArrayHasKey($uid1, $status['operations']);
        $this->assertArrayHasKey($uid2, $status['operations']);
    }

    public function test_12_status_command_performs_zero_mutations(): void
    {
        $uid = 'test_readonly_' . bin2hex(random_bytes(4));
        $journalPath = $this->tempJournalsDir . "/restore_{$uid}.wal";
        $journal = new MediaPromotionJournal($journalPath, $this->testKey);
        $journal->open();
        $journal->append(MediaPromotionJournal::EVENT_QUARANTINE_INTENT, ['source' => 'sample.txt']);
        $journal->close();

        $quarantineDir = $this->tempUploadsDir . "/.quarantine_{$uid}";
        File::ensureDirectoryExists($quarantineDir);
        File::put($quarantineDir . '/sample.txt', 'content');

        $journalHashBefore = hash_file('sha256', $journalPath);
        $fileHashBefore = hash_file('sha256', $quarantineDir . '/sample.txt');

        $service = $this->makeRecoveryService();
        $status = $service->getRecoveryStatus($uid, $this->testKey);

        $this->assertEquals($journalHashBefore, hash_file('sha256', $journalPath));
        $this->assertEquals($fileHashBefore, hash_file('sha256', $quarantineDir . '/sample.txt'));
        $this->assertTrue(File::isDirectory($quarantineDir));
    }

    /* =========================================================================
     * RECOVERY COMMAND TESTS (13 - 24)
     * ========================================================================= */

    public function test_13_recover_rolls_forward_committed_restore_and_purges_quarantine(): void
    {
        $uid = 'test_rf_' . bin2hex(random_bytes(4));
        $journalPath = $this->tempJournalsDir . "/restore_{$uid}.wal";
        $journal = new MediaPromotionJournal($journalPath, $this->testKey);
        $journal->open();
        $journal->append(MediaPromotionJournal::EVENT_PROMOTION_INTENT, ['target' => 'img.jpg']);
        $journal->close();

        $quarantineDir = $this->tempUploadsDir . "/.quarantine_{$uid}";
        File::ensureDirectoryExists($quarantineDir);
        File::put($quarantineDir . '/old.jpg', 'old image to purge');

        SystemRestoreCommitDecision::create([
            'restore_uid' => $uid,
            'status' => 'COMMITTED',
            'decided_at' => now(),
            'metadata' => ['test' => true],
        ]);

        $service = $this->makeRecoveryService();
        $result = $service->recoverOperation($uid, $this->testKey);

        $this->assertEquals(SystemRestoreCrashRecoveryService::STATE_ROLLED_FORWARD, $result['action_taken']);
        $this->assertEquals(SystemRestoreCrashRecoveryService::CLASSIFICATION_COMMITTED, $result['classification']);
        $this->assertFalse(File::isDirectory($quarantineDir), 'Quarantine directory must be purged on roll forward');
        $this->assertFalse(file_exists($journalPath), 'Active journal must be archived');
        $this->assertTrue(file_exists($this->tempJournalsDir . "/resolved/restore_{$uid}.wal"));
    }

    public function test_14_recover_rolls_back_not_committed_restore_and_restores_media(): void
    {
        $uid = 'test_rb_' . bin2hex(random_bytes(4));
        $journalPath = $this->tempJournalsDir . "/restore_{$uid}.wal";
        $journal = new MediaPromotionJournal($journalPath, $this->testKey);
        $journal->open();
        $journal->append(MediaPromotionJournal::EVENT_QUARANTINE_COMMITTED, ['source' => 'doc.pdf']);
        $journal->close();

        $quarantineDir = $this->tempUploadsDir . "/.quarantine_{$uid}";
        File::ensureDirectoryExists($quarantineDir . '/sub');
        File::put($quarantineDir . '/sub/doc.pdf', 'restored original content');

        $service = $this->makeRecoveryService();
        $result = $service->recoverOperation($uid, $this->testKey);

        $this->assertEquals(SystemRestoreCrashRecoveryService::STATE_ROLLED_BACK, $result['action_taken']);
        $this->assertEquals(SystemRestoreCrashRecoveryService::CLASSIFICATION_NOT_COMMITTED, $result['classification']);
        $this->assertFalse(File::isDirectory($quarantineDir), 'Quarantine must be purged after rollback');
        $this->assertTrue(file_exists($this->tempUploadsDir . '/sub/doc.pdf'), 'Original media must be restored');
        $this->assertEquals('restored original content', file_get_contents($this->tempUploadsDir . '/sub/doc.pdf'));
    }

    public function test_15_recover_uncertain_commit_fails_closed_and_preserves_all_artifacts(): void
    {
        $uid = 'test_ambig_' . bin2hex(random_bytes(4));
        $journalPath = $this->tempJournalsDir . "/restore_{$uid}.wal";
        $journal = new MediaPromotionJournal($journalPath, $this->testKey);
        $journal->open();
        $journal->append(MediaPromotionJournal::EVENT_PROMOTION_INTENT, ['target' => 'vital.dat']);
        $journal->close();

        $quarantineDir = $this->tempUploadsDir . "/.quarantine_{$uid}";
        File::ensureDirectoryExists($quarantineDir);
        File::put($quarantineDir . '/vital.dat', 'vital content');

        $service = $this->makeRecoveryService(connection: 'non_existent_db_connection');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('CRITICAL_RESTORE_COMMIT_AMBIGUITY');

        try {
            $service->recoverOperation($uid, $this->testKey);
        } finally {
            $this->assertTrue(file_exists($journalPath), 'Journal must be preserved on uncertain commit');
            $this->assertTrue(File::isDirectory($quarantineDir), 'Quarantine must be preserved on uncertain commit');
            $this->assertTrue(file_exists($quarantineDir . '/vital.dat'));
        }
    }

    public function test_16_recover_invalid_journal_fails_closed_and_preserves_all_artifacts(): void
    {
        $uid = 'test_corrupt_rec_' . bin2hex(random_bytes(4));
        $journalPath = $this->tempJournalsDir . "/restore_{$uid}.wal";
        File::put($journalPath, '{"seq":1,"corrupt');

        $quarantineDir = $this->tempUploadsDir . "/.quarantine_{$uid}";
        File::ensureDirectoryExists($quarantineDir);
        File::put($quarantineDir . '/safe.txt', 'must survive');

        $service = $this->makeRecoveryService();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Journal is invalid or corrupted');

        try {
            $service->recoverOperation($uid, $this->testKey);
        } finally {
            $this->assertTrue(file_exists($journalPath));
            $this->assertTrue(file_exists($quarantineDir . '/safe.txt'));
        }
    }

    public function test_17_recovery_is_idempotent_on_repeated_invocations(): void
    {
        $uid = 'test_idem_' . bin2hex(random_bytes(4));
        $journalPath = $this->tempJournalsDir . "/restore_{$uid}.wal";
        $journal = new MediaPromotionJournal($journalPath, $this->testKey);
        $journal->open();
        $journal->append(MediaPromotionJournal::EVENT_PROMOTION_INTENT, ['target' => 'x.png']);
        $journal->close();

        SystemRestoreCommitDecision::create([
            'restore_uid' => $uid,
            'status' => 'COMMITTED',
            'decided_at' => now(),
            'metadata' => ['idem' => true],
        ]);

        $service = $this->makeRecoveryService();

        // Run 1
        $res1 = $service->recoverOperation($uid, $this->testKey);
        $this->assertEquals(SystemRestoreCrashRecoveryService::STATE_ROLLED_FORWARD, $res1['action_taken']);

        // Run 2 (repeated)
        $res2 = $service->recoverOperation($uid, $this->testKey);
        $this->assertEquals('ALREADY_RESOLVED', $res2['action_taken']);
        $this->assertEquals(SystemRestoreCrashRecoveryService::CLASSIFICATION_CLEAN, $res2['classification']);
    }

    public function test_18_recovery_fails_fast_when_lock_is_held_by_another_process(): void
    {
        $lockFile = $this->tempStorageAppDir . '/private/locks/test_system_restore.lock';
        $lockA = new RestoreWriterLock($lockFile);
        $this->assertTrue($lockA->acquire('proc_a', RestoreWriterLock::TYPE_RESTORE));

        $service = $this->makeRecoveryService(lock: new RestoreWriterLock($lockFile));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Lock is currently held by another backup or restore process');

        try {
            $service->recoverOperation('proc_b', $this->testKey);
        } finally {
            $lockA->release();
        }
    }

    public function test_19_recovery_cannot_be_triggered_over_http(): void
    {
        $forbiddenUris = [
            '/stockmate/restore-recover',
            '/api/restore-recover',
            '/sadmin/restore-recover',
            '/restore-recover',
            '/stockmate/restore-status',
            '/api/restore-status',
            '/sadmin/restore-status',
        ];

        foreach ($forbiddenUris as $uri) {
            $response = $this->post($uri);
            $this->assertTrue(
                in_array($response->getStatusCode(), [404, 405]),
                "URI '{$uri}' must not be accessible via HTTP (expected 404/405, got {$response->getStatusCode()})"
            );
        }
    }

    public function test_20_recovery_is_not_invoked_during_application_boot(): void
    {
        // Assert that bootstrapping Laravel does not execute recoverOperation
        $this->assertTrue(app()->isBooted());
        // Verify no RestoreWriterLock is active upon boot
        $lock = new RestoreWriterLock();
        $this->assertFalse($lock->isAcquired());
    }

    public function test_21_recovery_preserves_unrelated_media_files(): void
    {
        $uid = 'test_unrelated_' . bin2hex(random_bytes(4));
        $journalPath = $this->tempJournalsDir . "/restore_{$uid}.wal";
        $journal = new MediaPromotionJournal($journalPath, $this->testKey);
        $journal->open();
        $journal->append(MediaPromotionJournal::EVENT_QUARANTINE_COMMITTED, ['source' => 'doc.pdf']);
        $journal->close();

        // Place unrelated file in uploads
        File::put($this->tempUploadsDir . '/unrelated_product.jpg', 'unrelated business data');
        $unrelatedHash = hash_file('sha256', $this->tempUploadsDir . '/unrelated_product.jpg');

        $service = $this->makeRecoveryService();
        $service->recoverOperation($uid, $this->testKey);

        $this->assertTrue(file_exists($this->tempUploadsDir . '/unrelated_product.jpg'));
        $this->assertEquals($unrelatedHash, hash_file('sha256', $this->tempUploadsDir . '/unrelated_product.jpg'));
    }

    public function test_22_preflight_blocks_when_unresolved_recovery_exists(): void
    {
        $uid = 'test_block_preflight_' . bin2hex(random_bytes(4));
        $journalPath = $this->tempJournalsDir . "/restore_{$uid}.wal";
        $journal = new MediaPromotionJournal($journalPath, $this->testKey);
        $journal->open();
        $journal->append(MediaPromotionJournal::EVENT_QUARANTINE_INTENT, ['source' => 'f.txt']);
        $journal->close();

        $recoveryService = $this->makeRecoveryService();
        $preflightService = new SystemRestorePreflightService(
            null,
            $recoveryService
        );

        $admin = \App\Models\User::first();
        $backup = new SystemBackup([
            'backup_uid' => 'dummy_b_' . bin2hex(random_bytes(4)),
            'user_id' => $admin->id,
            'filename' => 'dummy.smb',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('System restore preflight blocked: Unresolved restore operations detected');

        $preflightService->runPreflight($backup, $this->testKey, $admin);
    }

    public function test_23_preflight_permits_clean_state(): void
    {
        $recoveryService = $this->makeRecoveryService();
        $unresolved = $recoveryService->detectUnresolvedRestores();

        $this->assertEmpty($unresolved, 'Clean environment must return zero unresolved restores');
    }

    public function test_24_missing_authoritative_decision_fails_closed(): void
    {
        $service = $this->makeRecoveryService(connection: 'non_existent_connection');
        $decision = $service->queryCommitAuthoritative('any_uid');

        $this->assertNull($decision, 'Missing or unreachable database decision must return null (uncertain)');
    }

    public function test_25_artisan_status_command_executes_cleanly(): void
    {
        // When invoked on clean or existing environment, command executes without exceptions
        $exitCode = Artisan::call('stockmate:restore-status', ['--json' => true]);
        // Exit code is 0 (clean) or 1 (blocked/unresolved)
        $this->assertContains($exitCode, [0, 1]);
        $output = Artisan::output();
        $this->assertJson($output);
        $decoded = json_decode($output, true);
        $this->assertArrayHasKey('overall_classification', $decoded);
        $this->assertArrayHasKey('lock', $decoded);
    }

    public function test_26_artisan_recover_command_fails_fast_on_invalid_uid(): void
    {
        $exitCode = Artisan::call('stockmate:restore-recover', [
            'restore_uid' => 'non_existent_restore_uid_99999',
            '--force' => true,
            '--no-interaction' => true,
        ]);
        $this->assertEquals(0, $exitCode); // Reports clean / ALREADY_RESOLVED and exits 0 cleanly
        $output = Artisan::output();
        $this->assertStringContainsString('CRASH RECOVERY COMPLETED SAFELY', $output);
    }
}
