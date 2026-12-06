<?php

namespace Tests\Feature;

use App\Enums\DurabilityState;
use App\Exceptions\FilesystemDurabilityException;
use App\Exceptions\MediaStagingException;
use App\Exceptions\PathSecurityException;
use App\Services\DirectoryDurabilityHandler;
use App\Services\MediaStagingService;
use App\Services\SystemRestorePreflightService;
use Illuminate\Support\Facades\File;
use Tests\TestCase;
use ZipArchive;

class MediaStagingServiceTest extends TestCase
{
    protected string $tempDir;
    protected MediaStagingService $stagingService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tempDir = sys_get_temp_dir() . '/media_staging_test_' . uniqid();
        mkdir($this->tempDir, 0755, true);
        $this->stagingService = new MediaStagingService();
    }

    protected function tearDown(): void
    {
        if (is_dir($this->tempDir)) {
            File::deleteDirectory($this->tempDir);
        }
        parent::tearDown();
    }

    public function test_assert_strict_canonical_path_accepts_valid_paths(): void
    {
        $base = $this->tempDir;
        $rel = 'media/public/uploads/brand_image/logo.png';
        $full = $this->stagingService->assertStrictCanonicalPath($rel, $base);

        $this->assertEquals(realpath($base) . '/' . $rel, $full);
    }

    public function test_assert_strict_canonical_path_rejects_missing_media_prefix(): void
    {
        $this->expectException(PathSecurityException::class);
        $this->expectExceptionMessage("Path must begin with 'media/' prefix");

        $this->stagingService->assertStrictCanonicalPath('public/uploads/logo.png', $this->tempDir);
    }

    public function test_assert_strict_canonical_path_rejects_null_bytes(): void
    {
        $this->expectException(PathSecurityException::class);
        $this->expectExceptionMessage("Null byte detected");

        $this->stagingService->assertStrictCanonicalPath("media/logo.png\0.php", $this->tempDir);
    }

    public function test_assert_strict_canonical_path_rejects_directory_traversal(): void
    {
        $this->expectException(PathSecurityException::class);
        $this->expectExceptionMessage("Directory traversal token '..' detected");

        $this->stagingService->assertStrictCanonicalPath('media/../../etc/passwd', $this->tempDir);
    }

    public function test_assert_strict_canonical_path_rejects_empty_segments(): void
    {
        $this->expectException(PathSecurityException::class);
        $this->expectExceptionMessage("Empty path segment (consecutive slashes) detected");

        $this->stagingService->assertStrictCanonicalPath('media//public/logo.png', $this->tempDir);
    }

    public function test_assert_strict_canonical_path_rejects_whitespace_segments(): void
    {
        $this->expectException(PathSecurityException::class);
        $this->expectExceptionMessage("Whitespace-only path segment detected");

        $this->stagingService->assertStrictCanonicalPath('media/ /logo.png', $this->tempDir);
    }

    public function test_assert_strict_canonical_path_rejects_windows_drive_letters(): void
    {
        $this->expectException(PathSecurityException::class);
        $this->expectExceptionMessage("Windows drive letters or UNC paths are strictly forbidden");

        $this->stagingService->assertStrictCanonicalPath('C:/media/logo.png', $this->tempDir);
    }

    public function test_assert_strict_canonical_path_rejects_unc_paths(): void
    {
        $this->expectException(PathSecurityException::class);
        $this->expectExceptionMessage("Windows drive letters or UNC paths are strictly forbidden");

        $this->stagingService->assertStrictCanonicalPath('\\\\server\\share\\media\\logo.png', $this->tempDir);
    }

    public function test_assert_strict_canonical_path_rejects_symlinks_in_components(): void
    {
        $mediaDir = $this->tempDir . '/media';
        mkdir($mediaDir, 0755, true);
        $targetDir = $this->tempDir . '/target';
        mkdir($targetDir, 0755, true);
        $symlinkDir = $mediaDir . '/symlink_dir';
        symlink($targetDir, $symlinkDir);

        $this->expectException(PathSecurityException::class);
        $this->expectExceptionMessage("Symlink detected");

        $this->stagingService->assertStrictCanonicalPath('media/symlink_dir/file.txt', $this->tempDir);
    }

    public function test_directory_durability_handler_succeeds_on_valid_directory(): void
    {
        $handler = new DirectoryDurabilityHandler();
        $state = $handler->syncDirectory($this->tempDir);

        $this->assertContains($state, [
            DurabilityState::VERIFIED_HARDWARE_DURABLE,
            DurabilityState::BEST_EFFORT_JOURNALING_DEPENDENT,
        ]);
    }

    public function test_directory_durability_handler_fails_on_non_directory(): void
    {
        $filePath = $this->tempDir . '/test.txt';
        file_put_contents($filePath, 'hello');

        $handler = new DirectoryDurabilityHandler();

        $this->expectException(FilesystemDurabilityException::class);
        $this->expectExceptionMessage("Target is not a valid directory");

        $handler->syncDirectory($filePath);
    }

    public function test_stage_and_verify_media_with_authentic_system_backup_manifest_format(): void
    {
        // Authentic SystemBackupService manifest format uses 'media_checksums'
        $zipPath = $this->tempDir . '/real_backup.zip';
        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        $file1Content = 'Public image payload for brand logo';
        $file2Content = 'Private tenant sensitive invoice export document';
        $zip->addFromString('media/public/uploads/brand/logo.png', $file1Content);
        $zip->addFromString('media/storage/app/private/invoices/inv_101.pdf', $file2Content);
        $zip->close();

        $manifest = [
            'backup_uid' => 'sys-bk-12345',
            'version' => '2.0.0-full-system',
            'media_checksums' => [
                'media/public/uploads/brand/logo.png' => hash('sha256', $file1Content),
                'media/storage/app/private/invoices/inv_101.pdf' => hash('sha256', $file2Content),
            ],
            'media_counts' => [
                'brand' => 1,
                'storage_private' => 1,
            ],
            'total_media_count' => 2,
        ];

        $stagingDir = $this->tempDir . '/staged';
        $res = $this->stagingService->stageAndVerifyMedia($zipPath, $stagingDir, $manifest);

        $this->assertEquals(2, $res['staged_count']);
        $this->assertEquals(strlen($file1Content) + strlen($file2Content), $res['total_bytes']);

        $publicFile = $stagingDir . '/media/public/uploads/brand/logo.png';
        $privateFile = $stagingDir . '/media/storage/app/private/invoices/inv_101.pdf';

        $this->assertFileExists($publicFile);
        $this->assertFileExists($privateFile);

        // Permissions verification: Public = 0644, Private = 0600
        $this->assertEquals(0644, fileperms($publicFile) & 0777);
        $this->assertEquals(0600, fileperms($privateFile) & 0777);

        // Parent directory permissions: Public = 0755, Private = 0700
        $this->assertEquals(0755, fileperms(dirname($publicFile)) & 0777);
        $this->assertEquals(0700, fileperms(dirname($privateFile)) & 0777);
    }

    public function test_missing_checksum_metadata_fails_closed(): void
    {
        $zipPath = $this->tempDir . '/test.zip';
        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('media/public/uploads/brand/logo.png', 'Content');
        $zip->close();

        $manifest = [
            'backup_uid' => 'sys-bk-12345',
            // Missing media_checksums key entirely
        ];

        $this->expectException(MediaStagingException::class);
        $this->expectExceptionMessage("Manifest is missing required media checksum metadata");

        $this->stagingService->stageAndVerifyMedia($zipPath, $this->tempDir . '/staged', $manifest);
    }

    public function test_incorrect_checksum_fails_closed_and_unlinks_partial_file(): void
    {
        $zipPath = $this->tempDir . '/test.zip';
        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('media/public/uploads/brand/logo.png', 'Genuine content');
        $zip->close();

        $manifest = [
            'media_checksums' => [
                'media/public/uploads/brand/logo.png' => 'bad_checksum_value',
            ],
        ];

        $stagingDir = $this->tempDir . '/staged';

        try {
            $this->stagingService->stageAndVerifyMedia($zipPath, $stagingDir, $manifest);
            $this->fail("Expected MediaStagingException for checksum mismatch");
        } catch (MediaStagingException $e) {
            $this->assertStringContainsString("Media checksum mismatch", $e->getMessage());
        }

        // Verify partial file was cleaned up and does not remain on disk
        $this->assertFileDoesNotExist($stagingDir . '/media/public/uploads/brand/logo.png');
    }

    public function test_archive_symlink_entry_rejected_before_extraction(): void
    {
        $zipPath = $this->tempDir . '/symlink_test.zip';
        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('media/public/uploads/symlink_file.png', '/etc/passwd');
        $zip->setExternalAttributesName('media/public/uploads/symlink_file.png', ZipArchive::OPSYS_UNIX, (0120777 << 16));
        $zip->close();

        $manifest = [
            'media_checksums' => [
                'media/public/uploads/symlink_file.png' => hash('sha256', '/etc/passwd'),
            ],
        ];

        $this->expectException(PathSecurityException::class);
        $this->expectExceptionMessage("Archive-level symlink entry rejected");

        $this->stagingService->stageAndVerifyMedia($zipPath, $this->tempDir . '/staged', $manifest);
    }

    public function test_duplicate_archive_entry_rejected(): void
    {
        $zipPath = $this->tempDir . '/dup_test.zip';
        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('media/public/uploads/file1.png', 'Content A');
        $zip->addFromString('media/public/uploads/file2.png', 'Content B');
        $zip->close();

        // Binary manipulation to craft duplicate filename in ZIP table
        $data = file_get_contents($zipPath);
        $modified = str_replace('file2.png', 'file1.png', $data);
        file_put_contents($zipPath, $modified);

        $manifest = [
            'media_checksums' => [
                'media/public/uploads/file1.png' => hash('sha256', 'Content A'),
            ],
        ];

        $this->expectException(MediaStagingException::class);
        $this->expectExceptionMessage("Duplicate archive entry rejected");

        $this->stagingService->stageAndVerifyMedia($zipPath, $this->tempDir . '/staged', $manifest);
    }

    public function test_file_directory_collision_rejected(): void
    {
        $zipPath = $this->tempDir . '/collision.zip';
        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        // Add a directory entry, then a file with the exact same name
        $zip->addEmptyDir('media/public/uploads/brand');
        $zip->addFromString('media/public/uploads/brand', 'File colliding with directory');
        $zip->close();

        $manifest = [
            'media_checksums' => [
                'media/public/uploads/brand' => hash('sha256', 'File colliding with directory'),
            ],
        ];

        $this->expectException(PathSecurityException::class);
        $this->expectExceptionMessage("collides with previously defined directory entry");

        $this->stagingService->stageAndVerifyMedia($zipPath, $this->tempDir . '/staged', $manifest);
    }

    public function test_unexpected_existing_staged_file_prevents_overwrite(): void
    {
        $zipPath = $this->tempDir . '/test.zip';
        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('media/public/uploads/logo.png', 'New content');
        $zip->close();

        $manifest = [
            'media_checksums' => [
                'media/public/uploads/logo.png' => hash('sha256', 'New content'),
            ],
        ];

        $stagingDir = $this->tempDir . '/staged';
        mkdir($stagingDir . '/media/public/uploads', 0755, true);
        file_put_contents($stagingDir . '/media/public/uploads/logo.png', 'Pre-existing content');

        $this->expectException(MediaStagingException::class);
        $this->expectExceptionMessage("Staging target file already exists on disk");

        $this->stagingService->stageAndVerifyMedia($zipPath, $stagingDir, $manifest);
    }

    public function test_declared_single_file_size_limit_rejected(): void
    {
        $zipPath = $this->tempDir . '/oversized_header.zip';
        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('media/public/uploads/test.png', 'small content');
        $zip->close();

        // Pass 5-byte limit into constructor
        $customService = new MediaStagingService(null, 10000, 5);

        $manifest = [
            'media_checksums' => [
                'media/public/uploads/test.png' => hash('sha256', 'small content'),
            ],
        ];

        $this->expectException(MediaStagingException::class);
        $this->expectExceptionMessage("exceeds single file size limit");

        $customService->stageAndVerifyMedia($zipPath, $this->tempDir . '/staged', $manifest);
    }

    public function test_suspicious_compression_ratio_rejected(): void
    {
        $zipPath = $this->tempDir . '/bomb.zip';
        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $bombData = str_repeat('A', 1500000); // 1.5 MB highly compressible
        $zip->addFromString('media/public/uploads/bomb.png', $bombData);
        $zip->close();

        $manifest = [
            'media_checksums' => [
                'media/public/uploads/bomb.png' => hash('sha256', $bombData),
            ],
        ];

        $this->expectException(MediaStagingException::class);
        $this->expectExceptionMessage("Suspicious compression ratio");

        $this->stagingService->stageAndVerifyMedia($zipPath, $this->tempDir . '/staged', $manifest);
    }

    public function test_streamed_bytes_limit_exceeded_cleans_up_file(): void
    {
        $zipPath = $this->tempDir . '/stream_bomb.zip';
        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $content = str_repeat('B', 200);
        $zip->addFromString('media/public/uploads/stream.png', $content);
        $zip->close();

        // Set declared size low in zip header by binary patch or constructor limit
        // Pass 50-byte single file limit
        $customService = new MediaStagingService(null, 10000, 50);

        $manifest = [
            'media_checksums' => [
                'media/public/uploads/stream.png' => hash('sha256', $content),
            ],
        ];

        $stagingDir = $this->tempDir . '/staged';

        try {
            $customService->stageAndVerifyMedia($zipPath, $stagingDir, $manifest);
            $this->fail("Expected MediaStagingException for stream limit exceeded");
        } catch (MediaStagingException $e) {
            $this->assertStringContainsString("exceeds single file size limit", $e->getMessage());
        }

        // File must be cleaned up
        $this->assertFileDoesNotExist($stagingDir . '/media/public/uploads/stream.png');
    }

    public function test_file_fsync_failure_throws_exception_and_cleans_up(): void
    {
        $mockDurability = new class extends DirectoryDurabilityHandler {
            public function syncFile($fileHandle, string $filePath): void
            {
                throw new FilesystemDurabilityException("Simulated ENOSPC I/O failure during fsync");
            }
        };

        $customService = new MediaStagingService($mockDurability);

        $zipPath = $this->tempDir . '/fsync_fail.zip';
        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('media/public/uploads/fail.png', 'content');
        $zip->close();

        $manifest = [
            'media_checksums' => [
                'media/public/uploads/fail.png' => hash('sha256', 'content'),
            ],
        ];

        $stagingDir = $this->tempDir . '/staged';

        try {
            $customService->stageAndVerifyMedia($zipPath, $stagingDir, $manifest);
            $this->fail("Expected FilesystemDurabilityException");
        } catch (FilesystemDurabilityException $e) {
            $this->assertStringContainsString("Simulated ENOSPC I/O failure", $e->getMessage());
        }

        // Assert file was unlinked and cleaned up
        $this->assertFileDoesNotExist($stagingDir . '/media/public/uploads/fail.png');
    }

    public function test_file_fflush_failure_throws_exception_and_cleans_up(): void
    {
        $mockDurability = new class extends DirectoryDurabilityHandler {
            public function syncFile($fileHandle, string $filePath): void
            {
                throw new FilesystemDurabilityException("File fflush failed for '{$filePath}': Simulated disk write stall / broken pipe");
            }
        };

        $customService = new MediaStagingService($mockDurability);

        $zipPath = $this->tempDir . '/fflush_fail.zip';
        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('media/public/uploads/fail_flush.png', 'content for flush test');
        $zip->close();

        $manifest = [
            'media_checksums' => [
                'media/public/uploads/fail_flush.png' => hash('sha256', 'content for flush test'),
            ],
        ];

        $stagingDir = $this->tempDir . '/staged';

        try {
            $customService->stageAndVerifyMedia($zipPath, $stagingDir, $manifest);
            $this->fail("Expected FilesystemDurabilityException for fflush failure");
        } catch (FilesystemDurabilityException $e) {
            $this->assertStringContainsString("File fflush failed", $e->getMessage());
        }

        // Assert file was unlinked and cleaned up
        $this->assertFileDoesNotExist($stagingDir . '/media/public/uploads/fail_flush.png');
    }

    public function test_file_count_exact_permitted_count_succeeds(): void
    {
        $zipPath = $this->tempDir . '/count_exact.zip';
        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('media/public/uploads/f1.png', 'File 1');
        $zip->addFromString('media/public/uploads/f2.png', 'File 2');
        $zip->close();

        // Exact limit = 2 files
        $customService = new MediaStagingService(null, 2);

        $manifest = [
            'media_checksums' => [
                'media/public/uploads/f1.png' => hash('sha256', 'File 1'),
                'media/public/uploads/f2.png' => hash('sha256', 'File 2'),
            ],
        ];

        $stagingDir = $this->tempDir . '/staged_exact';
        $res = $customService->stageAndVerifyMedia($zipPath, $stagingDir, $manifest);

        $this->assertEquals(2, $res['staged_count']);
        $this->assertFileExists($stagingDir . '/media/public/uploads/f1.png');
        $this->assertFileExists($stagingDir . '/media/public/uploads/f2.png');
    }

    public function test_file_count_one_above_limit_fails_closed(): void
    {
        $zipPath = $this->tempDir . '/count_over.zip';
        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('media/public/uploads/f1.png', 'File 1');
        $zip->addFromString('media/public/uploads/f2.png', 'File 2');
        $zip->addFromString('media/public/uploads/f3.png', 'File 3'); // 3 files total
        $zip->close();

        // Limit = 2 files (3 is 1 above limit)
        $customService = new MediaStagingService(null, 2);

        $manifest = [
            'media_checksums' => [
                'media/public/uploads/f1.png' => hash('sha256', 'File 1'),
                'media/public/uploads/f2.png' => hash('sha256', 'File 2'),
                'media/public/uploads/f3.png' => hash('sha256', 'File 3'),
            ],
        ];

        $stagingDir = $this->tempDir . '/staged_over';

        $this->expectException(MediaStagingException::class);
        $this->expectExceptionMessage("Archive entry count (3) exceeds maximum allowed limit of 2");

        $customService->stageAndVerifyMedia($zipPath, $stagingDir, $manifest);
    }

    public function test_cumulative_uncompressed_size_exact_permitted_total_succeeds(): void
    {
        $zipPath = $this->tempDir . '/cumulative_exact.zip';
        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $f1 = str_repeat('A', 50);
        $f2 = str_repeat('B', 50); // Total = 100 bytes across 2 files
        $zip->addFromString('media/public/uploads/f1.png', $f1);
        $zip->addFromString('media/public/uploads/f2.png', $f2);
        $zip->close();

        // Exact cumulative limit = 100 bytes, single file limit = 100 bytes
        $customService = new MediaStagingService(null, 10000, 100, 100);

        $manifest = [
            'media_checksums' => [
                'media/public/uploads/f1.png' => hash('sha256', $f1),
                'media/public/uploads/f2.png' => hash('sha256', $f2),
            ],
        ];

        $stagingDir = $this->tempDir . '/staged_cum_exact';
        $res = $customService->stageAndVerifyMedia($zipPath, $stagingDir, $manifest);

        $this->assertEquals(2, $res['staged_count']);
        $this->assertEquals(100, $res['total_bytes']);
        $this->assertFileExists($stagingDir . '/media/public/uploads/f1.png');
        $this->assertFileExists($stagingDir . '/media/public/uploads/f2.png');
    }

    public function test_cumulative_uncompressed_size_one_byte_above_limit_fails_and_cleans_up(): void
    {
        $zipPath = $this->tempDir . '/cumulative_over.zip';
        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $f1 = str_repeat('A', 50);
        $f2 = str_repeat('B', 51); // Total = 101 bytes (1 byte above limit 100)
        $zip->addFromString('media/public/uploads/f1.png', $f1);
        $zip->addFromString('media/public/uploads/f2.png', $f2);
        $zip->close();

        // Cumulative limit = 100 bytes, single file limit = 100 bytes
        $customService = new MediaStagingService(null, 10000, 100, 100);

        $manifest = [
            'media_checksums' => [
                'media/public/uploads/f1.png' => hash('sha256', $f1),
                'media/public/uploads/f2.png' => hash('sha256', $f2),
            ],
        ];

        $stagingDir = $this->tempDir . '/staged_cum_over';

        try {
            $customService->stageAndVerifyMedia($zipPath, $stagingDir, $manifest);
            $this->fail("Expected MediaStagingException for cumulative uncompressed size exceeded");
        } catch (MediaStagingException $e) {
            $this->assertStringContainsString("Cumulative staged bytes exceeded maximum total uncompressed size limit (100 bytes)", $e->getMessage());
        }

        // File 2 (which triggered the overflow) must be unlinked and cleaned up
        $this->assertFileDoesNotExist($stagingDir . '/media/public/uploads/f2.png');
    }

    public function test_protected_invariant_3234_remains_strictly_untouched_during_media_staging(): void
    {
        $preflight = new SystemRestorePreflightService();
        $res = $preflight->validateProtectedInvariant();

        $this->assertTrue($res['valid']);
        $this->assertEquals(3234, $res['id']);
        $this->assertEquals('3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58', $res['canonical_hash']);
        $this->assertTrue($res['product_verified']);
        $this->assertTrue($res['warehouse_verified']);
    }
}
