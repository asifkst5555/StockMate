<?php

namespace Tests\Feature;

use App\Models\BaseUnit;
use App\Models\Brand;
use App\Models\MainProduct;
use App\Models\MultiTenant;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\SystemBackup;
use App\Models\SystemRestoreAudit;
use App\Models\SystemRestoreCommitDecision;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\DirectoryDurabilityHandler;
use App\Services\MediaPromotionEngine;
use App\Services\MediaPromotionJournal;
use App\Services\MediaStagingService;
use App\Services\RestoreWriterLock;
use App\Services\SystemBackupService;
use App\Services\SystemRestoreCrashRecoveryService;
use App\Services\SystemRestoreService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use PDO;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class SystemRestoreMediaPromotionTest extends TestCase
{
    use DatabaseTransactions;

    protected string $testKey;
    protected string $tempTestDir;
    protected int $invariantMovementId = 3234;
    protected string $expectedInvariantHash = '3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58';

    protected function setUp(): void
    {
        parent::setUp();
        $this->testKey = str_repeat('b', 64);
        $this->tempTestDir = storage_path('app/private/test_media_promotion_' . bin2hex(random_bytes(4)));
        File::ensureDirectoryExists($this->tempTestDir);

        if (!\Illuminate\Support\Facades\Schema::hasTable('system_restore_commit_decisions')) {
            \Illuminate\Support\Facades\Schema::create('system_restore_commit_decisions', function ($table) {
                $table->id();
                $table->string('restore_uid', 64)->unique();
                $table->string('status', 32);
                $table->timestamp('decided_at')->nullable();
                $table->json('metadata')->nullable();
                $table->timestamps();
            });
        }

        if (!\Illuminate\Support\Facades\Schema::hasTable('system_restore_audits')) {
            \Illuminate\Support\Facades\Schema::create('system_restore_audits', function ($table) {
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

        if (!\Illuminate\Support\Facades\Schema::hasTable('stock_movements')) {
            \Illuminate\Support\Facades\Schema::create('stock_movements', function ($table) {
                $table->id();
                $table->string('tenant_id', 64);
                $table->unsignedBigInteger('warehouse_id');
                $table->unsignedBigInteger('product_id');
                $table->string('type', 32);
                $table->decimal('quantity_change', 12, 4);
                $table->decimal('quantity_before', 12, 4);
                $table->decimal('quantity_after', 12, 4);
                $table->decimal('unit_cost', 12, 4);
                $table->string('reference_type', 100);
                $table->unsignedBigInteger('reference_id');
                $table->text('note')->nullable();
                $table->unsignedBigInteger('user_id');
                $table->timestamps();
            });

            DB::table('stock_movements')->insert([
                'id' => 3234,
                'tenant_id' => 'f58e82d5-2dd0-460a-be33-2a6b8cda9ad1',
                'warehouse_id' => 1,
                'product_id' => 1369,
                'type' => 'sale',
                'quantity_change' => -1.0000,
                'quantity_before' => 54.0000,
                'quantity_after' => 53.0000,
                'unit_cost' => 8.9900,
                'reference_type' => 'App\Models\Sale',
                'reference_id' => 546,
                'note' => null,
                'user_id' => 2,
                'created_at' => '2026-11-24 16:07:04',
                'updated_at' => '2026-11-24 16:07:04',
            ]);
        } elseif (DB::getDriverName() !== 'sqlite') {
            $tenantId = 'media-promo-' . Str::lower(Str::random(8));
            MultiTenant::create(['id' => $tenantId, 'store_id' => 'mp_' . Str::lower(Str::random(6))]);
            $user = User::factory()->create(['tenant_id' => $tenantId]);
            $warehouse = Warehouse::create([
                'name' => 'Promo Warehouse',
                'phone' => '01700000000',
                'country' => 'BD',
                'city' => 'Dhaka',
                'email' => 'wh-' . Str::random(5) . '@stockmate.test',
                'zip_code' => '1200',
                'tenant_id' => $tenantId,
            ]);
            $baseUnit = BaseUnit::create(['name' => 'piece', 'is_default' => 1, 'tenant_id' => $tenantId]);
            $unit = Unit::create(['name' => 'Piece', 'short_name' => 'pc', 'base_unit' => $baseUnit->id, 'tenant_id' => $tenantId]);
            $category = ProductCategory::create(['name' => 'Promo Cat', 'tenant_id' => $tenantId]);
            $brand = Brand::create(['name' => 'Promo Brand', 'tenant_id' => $tenantId]);
            $code = 'MP-' . Str::upper(Str::random(6));
            $mainProduct = MainProduct::create([
                'name' => 'Promo Main Product',
                'code' => $code,
                'product_unit' => $unit->id,
                'product_type' => MainProduct::SINGLE_PRODUCT,
                'tenant_id' => $tenantId,
            ]);
            $product = Product::create([
                'main_product_id' => $mainProduct->id,
                'name' => 'Promo Product',
                'code' => $code,
                'product_code' => $code,
                'product_category_id' => $category->id,
                'brand_id' => $brand->id,
                'product_cost' => 8.99,
                'product_price' => 12.00,
                'product_unit' => $unit->id,
                'sale_unit' => $unit->id,
                'purchase_unit' => $unit->id,
                'tenant_id' => $tenantId,
            ]);

            $timestamp = '2026-11-24 16:07:04';
            $this->invariantMovementId = DB::table('stock_movements')->insertGetId([
                'tenant_id' => $tenantId,
                'warehouse_id' => $warehouse->id,
                'product_id' => $product->id,
                'type' => 'sale',
                'quantity_change' => -1.0000,
                'quantity_before' => 54.0000,
                'quantity_after' => 53.0000,
                'unit_cost' => 8.9900,
                'reference_type' => 'App\Models\Sale',
                'reference_id' => 546,
                'note' => null,
                'user_id' => $user->id,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ]);

            $canonical = sprintf(
                'id=%d|tenant_id=%s|warehouse_id=%d|product_id=%d|type=%s|quantity_change=%.4f|quantity_before=%.4f|quantity_after=%.4f|unit_cost=%.4f|reference_type=%s|reference_id=%s|note=%s|user_id=%d|created_at=%s|updated_at=%s',
                $this->invariantMovementId,
                $tenantId,
                $warehouse->id,
                $product->id,
                'sale',
                -1.0000,
                54.0000,
                53.0000,
                8.9900,
                'App\Models\Sale',
                546,
                'NULL',
                $user->id,
                $timestamp,
                $timestamp
            );
            $this->expectedInvariantHash = hash('sha256', $canonical);
        }
    }

    protected function tearDown(): void
    {
        if (\Illuminate\Support\Facades\DB::getDriverName() === 'sqlite') {
            \Illuminate\Support\Facades\Schema::dropIfExists('system_restore_commit_decisions');
            \Illuminate\Support\Facades\Schema::dropIfExists('system_restore_audits');
            \Illuminate\Support\Facades\Schema::dropIfExists('stock_movements');
        }

        if (File::isDirectory($this->tempTestDir)) {
            File::deleteDirectory($this->tempTestDir);
        }
        parent::tearDown();
    }

    /**
     * TEST-01: RestoreWriterLock single acquisition and mutual exclusion (LOCK_EX | LOCK_NB).
     */
    public function test_lock_mutual_exclusion(): void
    {
        $lockFile = $this->tempTestDir . '/test.lock';
        $lock1 = new RestoreWriterLock($lockFile);
        $lock2 = new RestoreWriterLock($lockFile);

        $this->assertTrue($lock1->acquire('owner_1'));
        $this->assertTrue($lock1->isAcquired());

        // Lock 2 must fail to acquire while held by lock 1
        $this->assertFalse($lock2->acquire('owner_2'));
        $this->assertFalse($lock2->isAcquired());

        // Release lock 1
        $lock1->release();
        $this->assertFalse($lock1->isAcquired());

        // Now lock 2 can acquire
        $this->assertTrue($lock2->acquire('owner_2'));
        $this->assertTrue($lock2->isAcquired());
        $lock2->release();

        // Inode must NEVER be unlinked
        $this->assertFileExists($lockFile);
    }

    /**
     * TEST-02: MediaPromotionJournal monotonic sequencing and HMAC chaining.
     */
    public function test_journal_monotonic_and_hmac_chaining(): void
    {
        $journalPath = $this->tempTestDir . '/journal.wal';
        $secret = 'test-secret-key-12345';
        $journal = new MediaPromotionJournal($journalPath, $secret);
        $journal->open();

        $e1 = $journal->append(MediaPromotionJournal::EVENT_QUARANTINE_INTENT, ['file' => 'test1.png']);
        $e2 = $journal->append(MediaPromotionJournal::EVENT_QUARANTINE_COMMITTED, ['file' => 'test1.png']);
        $e3 = $journal->append(MediaPromotionJournal::EVENT_PROMOTION_INTENT, ['file' => 'test1.png']);
        $e4 = $journal->append(MediaPromotionJournal::EVENT_PROMOTION_COMMITTED, ['file' => 'test1.png']);

        $this->assertEquals(1, $e1['seq']);
        $this->assertEquals(2, $e2['seq']);
        $this->assertEquals(3, $e3['seq']);
        $this->assertEquals(4, $e4['seq']);

        $this->assertEquals($e1['hmac'], $e2['prev_hash']);
        $this->assertEquals($e2['hmac'], $e3['prev_hash']);
        $this->assertEquals($e3['hmac'], $e4['prev_hash']);

        $journal->close();

        // Read all and verify validation succeeds
        $reader = new MediaPromotionJournal($journalPath, $secret);
        $all = $reader->readAll();
        $this->assertCount(4, $all);
        $this->assertEquals(4, $reader->getLastSeq());
    }

    /**
     * TEST-03: MediaPromotionJournal rejects corrupted or torn line / invalid HMAC.
     */
    public function test_journal_rejects_corrupted_hmac_or_torn_write(): void
    {
        $journalPath = $this->tempTestDir . '/journal_corrupt.wal';
        $secret = 'test-secret-key-12345';
        $journal = new MediaPromotionJournal($journalPath, $secret);
        $journal->open();

        $journal->append(MediaPromotionJournal::EVENT_QUARANTINE_INTENT, ['file' => 'test1.png']);
        $journal->append(MediaPromotionJournal::EVENT_QUARANTINE_COMMITTED, ['file' => 'test1.png']);
        $journal->close();

        // Tamper with second line in the journal
        $lines = file($journalPath);
        $record = json_decode($lines[1], true);
        $record['payload']['file'] = 'tampered.png'; // Alter payload without updating HMAC
        $lines[1] = json_encode($record) . "\n";
        file_put_contents($journalPath, implode('', $lines));

        $reader = new MediaPromotionJournal($journalPath, $secret);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches('/Journal HMAC integrity mismatch/');
        $reader->readAll();
    }

    /**
     * TEST-04: MediaPromotionJournal rejects sequence gaps.
     */
    public function test_journal_rejects_sequence_gaps(): void
    {
        $journalPath = $this->tempTestDir . '/journal_gap.wal';
        $secret = 'test-secret-key-12345';
        $journal = new MediaPromotionJournal($journalPath, $secret);
        $journal->open();

        $journal->append(MediaPromotionJournal::EVENT_QUARANTINE_INTENT, ['file' => 'test1.png']);
        $journal->close();

        // Append a line with sequence 3 instead of 2
        $event = [
            'seq' => 3,
            'timestamp' => hrtime(true),
            'action' => MediaPromotionJournal::EVENT_QUARANTINE_COMMITTED,
            'prev_hash' => $journal->getLastHash(),
            'payload' => ['file' => 'test1.png'],
        ];
        $canonicalJson = json_encode($event, JSON_UNESCAPED_SLASHES);
        $event['hmac'] = hash_hmac('sha256', $canonicalJson, $secret);
        file_put_contents($journalPath, json_encode($event) . "\n", FILE_APPEND);

        $reader = new MediaPromotionJournal($journalPath, $secret);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches('/Journal sequence gap/');
        $reader->readAll();
    }

    /**
     * TEST-05: MediaPromotionEngine same-device atomic promotion and pre-promotion hash verification.
     */
    public function test_promotion_engine_promotes_with_checksum_verification(): void
    {
        $sourceDir = $this->tempTestDir . '/staging';
        $destDir = $this->tempTestDir . '/dest';
        File::ensureDirectoryExists($sourceDir);
        File::ensureDirectoryExists($destDir);

        $sourceFile = $sourceDir . '/avatar.png';
        $content = 'valid-png-image-content-bytes';
        file_put_contents($sourceFile, $content);
        $expectedHash = hash('sha256', $content);

        $destFile = $destDir . '/avatar.png';

        $engine = new MediaPromotionEngine();
        $engine->promoteFile($sourceFile, $destFile, $expectedHash, 0644, 0755, 'avatar.png');

        $this->assertFileExists($destFile);
        $this->assertFileDoesNotExist($sourceFile);
        $this->assertEquals($content, file_get_contents($destFile));
    }

    /**
     * TEST-06: MediaPromotionEngine rejects promotion if staged file hash does not match expected hash.
     */
    public function test_promotion_engine_fails_closed_on_checksum_mismatch(): void
    {
        $sourceDir = $this->tempTestDir . '/staging';
        $destDir = $this->tempTestDir . '/dest';
        File::ensureDirectoryExists($sourceDir);
        File::ensureDirectoryExists($destDir);

        $sourceFile = $sourceDir . '/avatar.png';
        file_put_contents($sourceFile, 'tampered-content');
        $expectedHash = hash('sha256', 'original-content');

        $destFile = $destDir . '/avatar.png';

        $engine = new MediaPromotionEngine();
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches('/Pre-promotion checksum mismatch/');
        $engine->promoteFile($sourceFile, $destFile, $expectedHash, 0644, 0755, 'avatar.png');
    }

    /**
     * TEST-07: MediaPromotionEngine quarantine and reversible rollback.
     */
    public function test_promotion_engine_quarantine_and_rollback(): void
    {
        $destDir = $this->tempTestDir . '/dest';
        $quarantineDir = $this->tempTestDir . '/quarantine';
        File::ensureDirectoryExists($destDir);
        File::ensureDirectoryExists($quarantineDir);

        $existingFile = $destDir . '/existing.png';
        $originalContent = 'original-existing-file-content';
        file_put_contents($existingFile, $originalContent);

        $engine = new MediaPromotionEngine();
        // Quarantine existing
        $qTarget = $engine->quarantineFile($existingFile, $quarantineDir, 'existing.png');
        $this->assertFileDoesNotExist($existingFile);
        $this->assertFileExists($qTarget);

        // Simulate new promoted file
        file_put_contents($existingFile, 'newly-promoted-content');

        // Roll back quarantine
        $engine->rollbackQuarantine($quarantineDir, $destDir);

        // Existing destination must be restored to original content
        $this->assertFileExists($existingFile);
        $this->assertEquals($originalContent, file_get_contents($existingFile));
    }

    /**
     * TEST-08: CrashRecovery resolves COMMITTED state by rolling forward and purging quarantine.
     */
    public function test_crash_recovery_resolves_committed(): void
    {
        $restoreUid = 'rest_' . (string) Str::uuid();
        $journalPath = $this->tempTestDir . '/wal.log';
        $secret = 'secret';
        $journal = new MediaPromotionJournal($journalPath, $secret);
        $journal->open();
        $journal->append(MediaPromotionJournal::EVENT_QUARANTINE_COMMITTED, ['item' => 1]);
        $journal->close();

        $pubQ = $this->tempTestDir . '/pub_q';
        $privQ = $this->tempTestDir . '/priv_q';
        File::ensureDirectoryExists($pubQ);
        File::ensureDirectoryExists($privQ);
        file_put_contents($pubQ . '/file.png', 'pub');
        file_put_contents($privQ . '/file.png', 'priv');

        $externalPdo = null;
        if (DB::getDriverName() === 'sqlite') {
            SystemRestoreCommitDecision::create([
                'restore_uid' => $restoreUid,
                'status' => 'COMMITTED',
                'decided_at' => now(),
            ]);
        } else {
            // SystemRestoreCrashRecoveryService::queryCommitAuthoritative() opens a fresh READ COMMITTED PDO connection,
            // so commit the decision record on a separate connection and clean it up in finally.
            $connName = config('database.default');
            $cfg = config("database.connections.{$connName}");
            $dsn = sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=%s',
                $cfg['host'] ?? '127.0.0.1',
                $cfg['port'] ?? 3306,
                $cfg['database'] ?? '',
                $cfg['charset'] ?? 'utf8mb4'
            );
            $externalPdo = new PDO($dsn, $cfg['username'] ?? '', $cfg['password'] ?? '', [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ]);
            $now = now()->format('Y-m-d H:i:s');
            $stmt = $externalPdo->prepare(
                'INSERT INTO system_restore_commit_decisions (restore_uid, status, decided_at, created_at, updated_at) VALUES (:uid, :status, :decided_at, :created_at, :updated_at)'
            );
            $stmt->execute([
                'uid' => $restoreUid,
                'status' => 'COMMITTED',
                'decided_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        try {
            $recovery = new SystemRestoreCrashRecoveryService();
            $state = $recovery->recover($restoreUid, $journalPath, $secret, $pubQ, $privQ, $this->tempTestDir . '/pub', $this->tempTestDir . '/priv');

            $this->assertEquals(SystemRestoreCrashRecoveryService::STATE_ROLLED_FORWARD, $state);
            // Quarantine must be purged
            $this->assertDirectoryDoesNotExist($pubQ);
            $this->assertDirectoryDoesNotExist($privQ);
        } finally {
            if ($externalPdo !== null) {
                $del = $externalPdo->prepare('DELETE FROM system_restore_commit_decisions WHERE restore_uid = :uid');
                $del->execute(['uid' => $restoreUid]);
            }
        }
    }

    /**
     * TEST-09: CrashRecovery resolves uncommitted state by rolling back quarantine.
     */
    public function test_crash_recovery_resolves_uncommitted_by_rolling_back(): void
    {
        $restoreUid = 'rest_' . (string) Str::uuid();
        $journalPath = $this->tempTestDir . '/wal2.log';
        $secret = 'secret';
        $journal = new MediaPromotionJournal($journalPath, $secret);
        $journal->open();
        $journal->append(MediaPromotionJournal::EVENT_QUARANTINE_COMMITTED, ['item' => 1]);
        $journal->close();

        // Do NOT create commit decision record (simulates abort before commit)

        $pubRoot = $this->tempTestDir . '/pub';
        $privRoot = $this->tempTestDir . '/priv';
        $pubQ = $this->tempTestDir . '/pub_q';
        $privQ = $this->tempTestDir . '/priv_q';
        File::ensureDirectoryExists($pubRoot);
        File::ensureDirectoryExists($privRoot);
        File::ensureDirectoryExists($pubQ);
        File::ensureDirectoryExists($privQ);

        file_put_contents($pubQ . '/avatar.png', 'original-pub-avatar');
        file_put_contents($privQ . '/secret.key', 'original-priv-secret');

        $recovery = new SystemRestoreCrashRecoveryService();
        $state = $recovery->recover($restoreUid, $journalPath, $secret, $pubQ, $privQ, $pubRoot, $privRoot);

        $this->assertEquals(SystemRestoreCrashRecoveryService::STATE_ROLLED_BACK, $state);
        // Original files must be restored into pubRoot and privRoot
        $this->assertFileExists($pubRoot . '/avatar.png');
        $this->assertEquals('original-pub-avatar', file_get_contents($pubRoot . '/avatar.png'));
        $this->assertFileExists($privRoot . '/secret.key');
        $this->assertEquals('original-priv-secret', file_get_contents($privRoot . '/secret.key'));

        // Quarantine must be purged after rollback
        $this->assertDirectoryDoesNotExist($pubQ);
        $this->assertDirectoryDoesNotExist($privQ);
    }

    /**
     * TEST-10: Invariant row 3234 remains intact throughout test execution.
     */
    public function test_invariant_row_3234_preserved(): void
    {
        $row = DB::table('stock_movements')->where('id', $this->invariantMovementId)->first();
        $this->assertNotNull($row, 'Protected invariant stock_movements row must exist.');

        $canonical = sprintf(
            'id=%d|tenant_id=%s|warehouse_id=%d|product_id=%d|type=%s|quantity_change=%.4f|quantity_before=%.4f|quantity_after=%.4f|unit_cost=%.4f|reference_type=%s|reference_id=%s|note=%s|user_id=%d|created_at=%s|updated_at=%s',
            $row->id,
            $row->tenant_id,
            $row->warehouse_id,
            $row->product_id,
            $row->type,
            $row->quantity_change,
            $row->quantity_before,
            $row->quantity_after,
            $row->unit_cost,
            $row->reference_type,
            $row->reference_id,
            $row->note ?? 'NULL',
            $row->user_id,
            $row->created_at,
            $row->updated_at
        );

        $this->assertEquals(
            $this->expectedInvariantHash,
            hash('sha256', $canonical)
        );
    }

    /**
     * TEST-11: Cross-device media copy and durable promotion.
     */
    public function test_cross_device_media_copy_and_promotion(): void
    {
        $stagingDir = $this->tempTestDir . '/staging_cross';
        $destDir = $this->tempTestDir . '/dest_cross';
        File::ensureDirectoryExists($stagingDir);
        File::ensureDirectoryExists($destDir);

        $stagedPath = $stagingDir . '/doc.pdf';
        $content = 'binary-pdf-content-for-cross-device-promotion';
        file_put_contents($stagedPath, $content);
        $expectedHash = hash('sha256', $content);

        $destPath = $destDir . '/doc.pdf';

        // Use custom subclass or mock to force isSameDevice = false
        $engine = new class extends MediaPromotionEngine {
            public function isSameDevice(string $pathA, string $pathB): bool {
                return false; // Force cross-device pathway
            }
        };

        $engine->promoteFile($stagedPath, $destPath, $expectedHash, 0600, 0700, 'doc.pdf');

        $this->assertFileExists($destPath);
        $this->assertFileDoesNotExist($stagedPath);
        $this->assertEquals($content, file_get_contents($destPath));
    }

    /**
     * TEST-12: Ambiguous commit decision outcome triggers fail-closed exception.
     */
    public function test_crash_recovery_fails_closed_on_ambiguity(): void
    {
        $restoreUid = 'rest_' . (string) Str::uuid();
        $journalPath = $this->tempTestDir . '/wal_ambig.log';
        $secret = 'secret';
        $journal = new MediaPromotionJournal($journalPath, $secret);
        $journal->open();
        $journal->append(MediaPromotionJournal::EVENT_QUARANTINE_COMMITTED, ['item' => 1]);
        $journal->close();

        // Create crash recovery service with an invalid connection name to simulate unreachable database / error
        $recovery = new SystemRestoreCrashRecoveryService(null, 'non_existent_connection_triggering_ambiguity');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches('/CRITICAL_RESTORE_COMMIT_AMBIGUITY/');
        $recovery->recover(
            $restoreUid,
            $journalPath,
            $secret,
            $this->tempTestDir . '/pub_q',
            $this->tempTestDir . '/priv_q',
            $this->tempTestDir . '/pub',
            $this->tempTestDir . '/priv'
        );
    }

    /**
     * TEST-13: RestoreWriterLock cannot be hijacked by another owner.
     */
    public function test_lock_cannot_be_hijacked(): void
    {
        $lockFile = $this->tempTestDir . '/exclusive.lock';
        $lock1 = new RestoreWriterLock($lockFile);
        $this->assertTrue($lock1->acquire('owner_alice'));

        $lock2 = new RestoreWriterLock($lockFile);
        $this->assertFalse($lock2->acquire('owner_bob'));

        $lock1->release();
        $this->assertTrue($lock2->acquire('owner_bob'));
        $lock2->release();
    }

    /**
     * TEST-14: MediaPromotionEngine dual quarantine creates isolated directory structures.
     */
    public function test_dual_quarantine_directory_isolation(): void
    {
        $publicDest = $this->tempTestDir . '/public/avatar.jpg';
        $privateDest = $this->tempTestDir . '/private/tenant_doc.pdf';
        File::ensureDirectoryExists(dirname($publicDest));
        File::ensureDirectoryExists(dirname($privateDest));

        file_put_contents($publicDest, 'public-data');
        file_put_contents($privateDest, 'private-data');

        $engine = new MediaPromotionEngine();
        $pubQ = $this->tempTestDir . '/quarantine_pub';
        $privQ = $this->tempTestDir . '/quarantine_priv';

        $qPub = $engine->quarantineFile($publicDest, $pubQ, 'avatar.jpg');
        $qPriv = $engine->quarantineFile($privateDest, $privQ, 'tenant_doc.pdf');

        $this->assertFileExists($qPub);
        $this->assertFileExists($qPriv);
        $this->assertFileDoesNotExist($publicDest);
        $this->assertFileDoesNotExist($privateDest);

        $engine->purgeQuarantine($pubQ);
        $engine->purgeQuarantine($privQ);
        $this->assertDirectoryDoesNotExist($pubQ);
        $this->assertDirectoryDoesNotExist($privQ);
    }
}
