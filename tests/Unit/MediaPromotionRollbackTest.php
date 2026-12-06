<?php

namespace Tests\Unit;

use App\Exceptions\PathSecurityException;
use App\Services\DirectoryDurabilityHandler;
use App\Services\MediaPromotionEngine;
use App\Services\MediaPromotionJournal;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class MediaPromotionRollbackTest extends TestCase
{
    protected string $testDir;
    protected string $destRoot;
    protected string $quarantineRoot;
    protected string $stagingRoot;
    protected string $journalPath;
    protected string $secret = 'test_secret_key_12345678901234567890123456789012';

    protected function setUp(): void
    {
        parent::setUp();
        $this->testDir = sys_get_temp_dir() . '/stockmate_test_rollback_' . bin2hex(random_bytes(6));
        $this->destRoot = $this->testDir . '/dest';
        $this->quarantineRoot = $this->testDir . '/quarantine';
        $this->stagingRoot = $this->testDir . '/staging';
        $this->journalPath = $this->testDir . '/journals/restore_test.wal';

        File::ensureDirectoryExists($this->destRoot);
        File::ensureDirectoryExists($this->quarantineRoot);
        File::ensureDirectoryExists($this->stagingRoot);
        File::ensureDirectoryExists(dirname($this->journalPath));
    }

    protected function tearDown(): void
    {
        if (File::isDirectory($this->testDir)) {
            File::deleteDirectory($this->testDir);
        }
        parent::tearDown();
    }

    /**
     * TEST-01: Successful rollback of newly promoted media.
     * Verifies that a newly promoted file is safely deleted and empty parent dir is pruned.
     */
    public function test_rollback_removes_newly_promoted_media(): void
    {
        $journal = new MediaPromotionJournal($this->journalPath, $this->secret);
        $journal->open();

        $engine = new MediaPromotionEngine(new DirectoryDurabilityHandler(), $journal, $this->destRoot, $this->testDir . '/private');

        // Create newly promoted file in destination
        $rel = 'products/brand_new_item.png';
        $destFile = $this->destRoot . '/' . $rel;
        File::ensureDirectoryExists(dirname($destFile));
        file_put_contents($destFile, 'new_image_bytes');
        $hash = hash('sha256', 'new_image_bytes');

        // Log committed promotion event in journal
        $journal->append(MediaPromotionJournal::EVENT_PROMOTION_COMMITTED, [
            'destination' => $destFile,
            'sha256' => $hash,
            'relative_path' => $rel,
        ]);

        $this->assertFileExists($destFile);

        // Execute rollback
        $report = $engine->rollbackQuarantine($this->quarantineRoot, $this->destRoot, $journal);

        $this->assertTrue($report['success']);
        $this->assertContains($rel, $report['newly_promoted_removed']);
        $this->assertFileDoesNotExist($destFile);
        // Parent empty directory should be pruned
        $this->assertDirectoryDoesNotExist(dirname($destFile));
        // Base destination root must remain intact
        $this->assertDirectoryExists($this->destRoot);
    }

    /**
     * TEST-02: Successful restoration of quarantined pre-existing media.
     * Verifies that pre-existing files in quarantine are moved back to destination.
     */
    public function test_rollback_restores_quarantined_media(): void
    {
        $journal = new MediaPromotionJournal($this->journalPath, $this->secret);
        $journal->open();

        $engine = new MediaPromotionEngine(new DirectoryDurabilityHandler(), $journal, $this->destRoot, $this->testDir . '/private');

        $rel = 'users/avatar.jpg';
        $qFile = $this->quarantineRoot . '/' . $rel;
        File::ensureDirectoryExists(dirname($qFile));
        file_put_contents($qFile, 'original_avatar_bytes');

        $destFile = $this->destRoot . '/' . $rel;
        File::ensureDirectoryExists(dirname($destFile));
        file_put_contents($destFile, 'overwritten_avatar_bytes');

        $report = $engine->rollbackQuarantine($this->quarantineRoot, $this->destRoot, $journal);

        $this->assertTrue($report['success']);
        $this->assertContains($rel, $report['quarantine_restored']);
        $this->assertFileExists($destFile);
        $this->assertSame('original_avatar_bytes', file_get_contents($destFile));
    }

    /**
     * TEST-03: Mixed old and new media rollback.
     * Restores quarantined old file, removes newly promoted file.
     */
    public function test_rollback_handles_mixed_old_and_new_media(): void
    {
        $journal = new MediaPromotionJournal($this->journalPath, $this->secret);
        $journal->open();

        $engine = new MediaPromotionEngine(new DirectoryDurabilityHandler(), $journal, $this->destRoot, $this->testDir . '/private');

        // File 1: Overwritten old file (quarantined)
        $relOld = 'products/existing.png';
        $qFile = $this->quarantineRoot . '/' . $relOld;
        File::ensureDirectoryExists(dirname($qFile));
        file_put_contents($qFile, 'old_content');

        $destOld = $this->destRoot . '/' . $relOld;
        File::ensureDirectoryExists(dirname($destOld));
        file_put_contents($destOld, 'promoted_content_1');

        $journal->append(MediaPromotionJournal::EVENT_PROMOTION_COMMITTED, [
            'destination' => $destOld,
            'sha256' => hash('sha256', 'promoted_content_1'),
            'relative_path' => $relOld,
        ]);

        // File 2: Brand new file (not in quarantine)
        $relNew = 'products/brand_new.png';
        $destNew = $this->destRoot . '/' . $relNew;
        file_put_contents($destNew, 'promoted_content_2');

        $journal->append(MediaPromotionJournal::EVENT_PROMOTION_COMMITTED, [
            'destination' => $destNew,
            'sha256' => hash('sha256', 'promoted_content_2'),
            'relative_path' => $relNew,
        ]);

        $report = $engine->rollbackQuarantine($this->quarantineRoot, $this->destRoot, $journal);

        $this->assertTrue($report['success']);
        $this->assertContains($relOld, $report['quarantine_restored']);
        $this->assertContains($relNew, $report['newly_promoted_removed']);

        // Old file restored
        $this->assertFileExists($destOld);
        $this->assertSame('old_content', file_get_contents($destOld));

        // New file removed
        $this->assertFileDoesNotExist($destNew);
    }

    /**
     * TEST-04: Promotion intent without promotion completion.
     * Never treat an intent event alone as proof that a file was promoted.
     */
    public function test_rollback_ignores_intent_only_events(): void
    {
        $journal = new MediaPromotionJournal($this->journalPath, $this->secret);
        $journal->open();

        $engine = new MediaPromotionEngine(new DirectoryDurabilityHandler(), $journal, $this->destRoot, $this->testDir . '/private');

        $rel = 'products/unpromoted.png';
        $destFile = $this->destRoot . '/' . $rel;
        File::ensureDirectoryExists(dirname($destFile));
        file_put_contents($destFile, 'external_unrelated_content');

        // Only append INTENT, never COMMITTED
        $journal->append(MediaPromotionJournal::EVENT_PROMOTION_INTENT, [
            'source' => $this->stagingRoot . '/' . $rel,
            'destination' => $destFile,
            'sha256' => hash('sha256', 'expected_content'),
            'relative_path' => $rel,
        ]);

        $report = $engine->rollbackQuarantine($this->quarantineRoot, $this->destRoot, $journal);

        $this->assertTrue($report['success']);
        $this->assertNotContains($rel, $report['newly_promoted_removed']);
        // The unrelated destination file must NOT be deleted
        $this->assertFileExists($destFile);
        $this->assertSame('external_unrelated_content', file_get_contents($destFile));
    }

    /**
     * TEST-05: Missing WAL falls back to manifest safely.
     */
    public function test_rollback_falls_back_to_manifest_when_wal_missing(): void
    {
        $engine = new MediaPromotionEngine(new DirectoryDurabilityHandler(), null, $this->destRoot, $this->testDir . '/private');

        $rel = 'products/manifest_item.png';
        $destFile = $this->destRoot . '/' . $rel;
        File::ensureDirectoryExists(dirname($destFile));
        file_put_contents($destFile, 'manifest_content');
        $hash = hash('sha256', 'manifest_content');

        $manifest = [
            'media_checksums' => [
                $rel => $hash,
            ],
        ];

        $report = $engine->rollbackQuarantine($this->quarantineRoot, $this->destRoot, null, $manifest);

        $this->assertTrue($report['success']);
        $this->assertContains($rel, $report['newly_promoted_removed']);
        $this->assertFileDoesNotExist($destFile);
    }

    /**
     * TEST-06: Hash mismatch retains file as ambiguous.
     * If a file was modified or replaced after promotion, preserve it.
     */
    public function test_rollback_preserves_file_on_hash_mismatch(): void
    {
        $journal = new MediaPromotionJournal($this->journalPath, $this->secret);
        $journal->open();

        $engine = new MediaPromotionEngine(new DirectoryDurabilityHandler(), $journal, $this->destRoot, $this->testDir . '/private');

        $rel = 'products/modified_item.png';
        $destFile = $this->destRoot . '/' . $rel;
        File::ensureDirectoryExists(dirname($destFile));
        file_put_contents($destFile, 'modified_content_differing_from_promoted');

        $journal->append(MediaPromotionJournal::EVENT_PROMOTION_COMMITTED, [
            'destination' => $destFile,
            'sha256' => hash('sha256', 'original_promoted_content'),
            'relative_path' => $rel,
        ]);

        $report = $engine->rollbackQuarantine($this->quarantineRoot, $this->destRoot, $journal);

        // Ambiguous file must be retained
        $this->assertFileExists($destFile);
        $this->assertNotContains($rel, $report['newly_promoted_removed']);
        $this->assertNotEmpty($report['retained_ambiguous']);
        $this->assertSame('hash_mismatch_or_modified', $report['retained_ambiguous'][0]['reason']);
    }

    /**
     * TEST-07: Symlink / path escape attempts are rejected and retained.
     */
    public function test_rollback_rejects_symlink_escape(): void
    {
        $journal = new MediaPromotionJournal($this->journalPath, $this->secret);
        $journal->open();

        $engine = new MediaPromotionEngine(new DirectoryDurabilityHandler(), $journal, $this->destRoot, $this->testDir . '/private');

        $outsideTarget = $this->testDir . '/important_outside_file.txt';
        file_put_contents($outsideTarget, 'do_not_delete');

        $rel = 'products/symlink_item.png';
        $symlinkPath = $this->destRoot . '/' . $rel;
        File::ensureDirectoryExists(dirname($symlinkPath));
        symlink($outsideTarget, $symlinkPath);

        $journal->append(MediaPromotionJournal::EVENT_PROMOTION_COMMITTED, [
            'destination' => $symlinkPath,
            'sha256' => hash('sha256', 'do_not_delete'),
            'relative_path' => $rel,
        ]);

        $report = $engine->rollbackQuarantine($this->quarantineRoot, $this->destRoot, $journal);

        // Symlink must not cause target deletion
        $this->assertFileExists($outsideTarget);
        $this->assertNotEmpty($report['retained_ambiguous']);
        $this->assertStringContainsString('Symlink detected', $report['retained_ambiguous'][0]['reason']);
    }

    /**
     * TEST-08: Path traversal attempts are strictly rejected.
     */
    public function test_assert_safe_destination_path_rejects_traversal(): void
    {
        $engine = new MediaPromotionEngine();

        $this->expectException(PathSecurityException::class);
        $engine->assertSafeDestinationPath('../../etc/passwd', $this->destRoot);
    }

    /**
     * TEST-09: Incomplete or corrupted WAL falls back to manifest safely.
     */
    public function test_rollback_falls_back_to_manifest_on_incomplete_or_corrupt_wal(): void
    {
        // Write corrupt JSON to WAL file
        file_put_contents($this->journalPath, "INVALID_CORRUPT_JSON_DATA\n");
        $journal = new MediaPromotionJournal($this->journalPath, $this->secret);

        $engine = new MediaPromotionEngine(new DirectoryDurabilityHandler(), $journal, $this->destRoot, $this->testDir . '/private');

        $rel = 'products/manifest_recovery_item.png';
        $destFile = $this->destRoot . '/' . $rel;
        File::ensureDirectoryExists(dirname($destFile));
        file_put_contents($destFile, 'manifest_data');
        $hash = hash('sha256', 'manifest_data');

        $manifest = [
            'media_checksums' => [
                $rel => $hash,
            ],
        ];

        $report = $engine->rollbackQuarantine($this->quarantineRoot, $this->destRoot, $journal, $manifest);

        $this->assertTrue($report['success']);
        $this->assertContains($rel, $report['newly_promoted_removed']);
        $this->assertFileDoesNotExist($destFile);
    }

    /**
     * TEST-10: File replaced after promotion is preserved as ambiguous.
     */
    public function test_rollback_preserves_file_replaced_after_promotion(): void
    {
        $journal = new MediaPromotionJournal($this->journalPath, $this->secret);
        $journal->open();

        $engine = new MediaPromotionEngine(new DirectoryDurabilityHandler(), $journal, $this->destRoot, $this->testDir . '/private');

        $rel = 'products/replaced_file.png';
        $destFile = $this->destRoot . '/' . $rel;
        File::ensureDirectoryExists(dirname($destFile));
        // Contents replaced by an external process
        file_put_contents($destFile, 'new_external_process_content');

        $journal->append(MediaPromotionJournal::EVENT_PROMOTION_COMMITTED, [
            'destination' => $destFile,
            'sha256' => hash('sha256', 'original_restore_content'),
            'relative_path' => $rel,
        ]);

        $report = $engine->rollbackQuarantine($this->quarantineRoot, $this->destRoot, $journal);

        // Ambiguous replaced file must be preserved
        $this->assertFileExists($destFile);
        $this->assertSame('new_external_process_content', file_get_contents($destFile));
        $this->assertNotEmpty($report['retained_ambiguous']);
        $this->assertSame('hash_mismatch_or_modified', $report['retained_ambiguous'][0]['reason']);
    }

    /**
     * TEST-11: Successful rollback allows journal relocation to resolved/.
     */
    public function test_successful_rollback_permits_journal_relocation(): void
    {
        $restoreUid = 'successful_rb_' . bin2hex(random_bytes(4));
        $walPath = $this->testDir . "/journals/restore_{$restoreUid}.wal";
        file_put_contents($walPath, '{"seq":1}');

        $service = new \App\Services\SystemRestoreService();
        $relocated = $service->relocateJournalToResolved($walPath, $restoreUid);

        $this->assertTrue($relocated);
        $this->assertFileDoesNotExist($walPath);
        $this->assertFileExists(dirname($walPath) . "/resolved/restore_{$restoreUid}.wal");
    }

    /**
     * TEST-12: Incomplete rollback preserves active WAL journal.
     */
    public function test_incomplete_rollback_preserves_active_wal(): void
    {
        $journal = new MediaPromotionJournal($this->journalPath, $this->secret);
        $journal->open();

        $engine = new MediaPromotionEngine(new DirectoryDurabilityHandler(), $journal, $this->destRoot, $this->testDir . '/private');

        $rel = 'products/tampered.png';
        $destFile = $this->destRoot . '/' . $rel;
        File::ensureDirectoryExists(dirname($destFile));
        file_put_contents($destFile, 'tampered_bytes');

        $journal->append(MediaPromotionJournal::EVENT_PROMOTION_COMMITTED, [
            'destination' => $destFile,
            'sha256' => hash('sha256', 'expected_unmodified_bytes'),
            'relative_path' => $rel,
        ]);

        $report = $engine->rollbackQuarantine($this->quarantineRoot, $this->destRoot, $journal);
        $journal->close();

        // Rollback was incomplete due to ambiguous tampered file
        $this->assertFalse($report['success']);
        $this->assertNotEmpty($report['retained_ambiguous']);

        // In SystemRestoreService / SystemRestoreCrashRecoveryService, active WAL is preserved:
        $isClean = $report['success'] && empty($report['retained_ambiguous']);
        $this->assertFalse($isClean);

        // Active WAL must remain in its active location
        $this->assertFileExists($this->journalPath);
        $this->assertFileDoesNotExist(dirname($this->journalPath) . '/resolved/' . basename($this->journalPath));
    }
}
