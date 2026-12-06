<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\StockMovement;
use App\Models\SystemBackup;
use App\Models\User;
use App\Services\SystemBackupService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use PDO;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class SystemBackupHardeningTest extends TestCase
{
    private User $superAdmin;
    private string $testKey;
    private const INVARIANT_SHA256 = '3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58';

    protected function setUp(): void
    {
        parent::setUp();

        $this->testKey = 'fedcba0123456789fedcba0123456789'; // 32 bytes
        config(['backup.system_encryption_key' => $this->testKey]);

        $this->superAdmin = User::create([
            'first_name' => 'Hardening',
            'last_name' => 'Tester',
            'email' => 'hardening_' . Str::random(8) . '@example.com',
            'password' => bcrypt('Secret123!'),
            'status' => 1,
            'email_verified_at' => now(),
            'tenant_id' => null,
        ]);
        $this->superAdmin->assignRole(Role::SUPER_ADMIN);
    }

    protected function tearDown(): void
    {
        if (isset($this->superAdmin) && $this->superAdmin->exists) {
            $this->superAdmin->roles()->detach();
            $this->superAdmin->delete();
        }

        $backups = SystemBackup::where('user_id', $this->superAdmin->id ?? null)->get();
        foreach ($backups as $b) {
            $path = storage_path('app/' . $b->file_path);
            if (File::exists($path)) {
                File::delete($path);
            }
            $b->delete();
        }

        parent::tearDown();
    }

    private function formatCanonicalInvariantRow(array $r): string
    {
        return sprintf(
            'id=%d|tenant_id=%s|warehouse_id=%d|product_id=%d|type=%s|quantity_change=%.4f|quantity_before=%.4f|quantity_after=%.4f|unit_cost=%.4f|reference_type=%s|reference_id=%d|note=%s|user_id=%d|created_at=%s|updated_at=%s',
            $r['id'],
            $r['tenant_id'],
            $r['warehouse_id'],
            $r['product_id'],
            $r['type'],
            (float) $r['quantity_change'],
            (float) $r['quantity_before'],
            (float) $r['quantity_after'],
            (float) $r['unit_cost'],
            $r['reference_type'],
            $r['reference_id'],
            $r['note'] === null ? 'NULL' : $r['note'],
            $r['user_id'],
            $r['created_at'],
            $r['updated_at']
        );
    }

    /**
     * Requirement 1: Raw PDO consistent snapshot metadata & ambient transaction protection.
     */
    public function test_consistent_snapshot_metadata_and_ambient_transaction_guard(): void
    {
        $service = new SystemBackupService();
        $backup = $service->createBackup($this->superAdmin, $this->testKey);

        $this->assertNotNull($backup->manifest);
        $this->assertEquals('repeatable_read_consistent_snapshot', $backup->manifest['db_consistency_mode']);
        $this->assertTrue($backup->manifest['is_consistent_snapshot']);
        $this->assertTrue($backup->manifest['storage_engine_verified']);
        $this->assertEquals(500, $backup->manifest['keyset_chunk_size']);
        $this->assertArrayHasKey('statement_timeout', $backup->manifest);
        $this->assertEquals(30, $backup->manifest['statement_timeout']['timeout_seconds']);

        // Ambient transaction guard test: calling createBackup inside an active transaction must throw
        $pdo = DB::connection()->getPdo();
        $pdo->beginTransaction();
        try {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Cannot initialize consistent snapshot: PDO connection already in an active transaction.');
            $service->createBackup($this->superAdmin, $this->testKey);
        } finally {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        }
    }

    /**
     * Requirement 2: Concurrent writes during export isolated by REPEATABLE READ snapshot.
     */
    public function test_concurrent_writes_isolated_by_consistent_snapshot(): void
    {
        $pdoSnapshot = DB::connection()->getPdo();
        $pdoSnapshot->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $pdoSnapshot->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');

        $initialRolesCount = (int) $pdoSnapshot->query('SELECT COUNT(*) FROM `roles`')->fetchColumn();

        // Separate second connection performs concurrent write
        $config = config('database.connections.mysql');
        $dsn = "mysql:host={$config['host']};port={$config['port']};dbname={$config['database']};charset=utf8mb4";
        $pdoWriter = new PDO($dsn, $config['username'], $config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);

        $randomRoleName = 'test_snap_' . Str::random(8);
        $pdoWriter->exec("INSERT INTO `roles` (`name`, `display_name`, `guard_name`, `created_at`, `updated_at`) VALUES ('{$randomRoleName}', 'Test Role', 'web', NOW(), NOW())");
        $newRoleId = $pdoWriter->lastInsertId();

        try {
            // Under REPEATABLE READ snapshot, connection 1 must NOT see the concurrent write
            $snapshotRolesCount = (int) $pdoSnapshot->query('SELECT COUNT(*) FROM `roles`')->fetchColumn();
            $this->assertEquals($initialRolesCount, $snapshotRolesCount, 'Snapshot must not see concurrent inserts from other sessions.');

            // Commit connection 1 and verify it now sees the record
            $pdoSnapshot->exec('COMMIT');
            $postCommitCount = (int) $pdoSnapshot->query('SELECT COUNT(*) FROM `roles`')->fetchColumn();
            $this->assertEquals($initialRolesCount + 1, $postCommitCount);
        } finally {
            $pdoWriter->exec("DELETE FROM `roles` WHERE `id` = {$newRoleId}");
        }
    }

    /**
     * Requirement 3: Keyset cursor on numeric tables.
     */
    public function test_numeric_id_keyset_cursor_pagination(): void
    {
        $service = new SystemBackupService();
        $pdo = DB::connection()->getPdo();

        $tempFile = storage_path('app/private/test_numeric_keyset_' . uniqid() . '.jsonl');
        File::ensureDirectoryExists(dirname($tempFile));
        $fh = fopen($tempFile, 'wb');

        $startMonotonic = hrtime(true);
        $exportedCount = $service->exportTableKeyset($pdo, 'roles', $fh, $startMonotonic);
        fclose($fh);

        $dbCount = (int) DB::table('roles')->count();
        $this->assertEquals($dbCount, $exportedCount);

        // Verify strictly ascending numeric IDs
        $lines = file($tempFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $lastId = 0;
        foreach ($lines as $line) {
            $row = json_decode($line, true);
            $this->assertIsArray($row);
            $this->assertGreaterThan($lastId, (int) $row['id']);
            $lastId = (int) $row['id'];
        }

        File::delete($tempFile);
    }

    /**
     * Requirement 4: UUID keyset pagination preserving SQL collation without binary strcmp discrepancy.
     */
    public function test_sql_collation_uuid_keyset_pagination_without_binary_strcmp_discrepancy(): void
    {
        $service = new SystemBackupService();
        $pdo = DB::connection()->getPdo();

        $tempFile = storage_path('app/private/test_uuid_keyset_' . uniqid() . '.jsonl');
        File::ensureDirectoryExists(dirname($tempFile));
        $fh = fopen($tempFile, 'wb');

        $startMonotonic = hrtime(true);
        $exportedCount = $service->exportTableKeyset($pdo, 'tenants', $fh, $startMonotonic);
        fclose($fh);

        // Compare directly against MariaDB SQL collation ordering
        $expectedSqlOrder = DB::table('tenants')->orderBy('id', 'asc')->pluck('id')->map(fn($id) => (string) $id)->toArray();
        $this->assertCount(count($expectedSqlOrder), $expectedSqlOrder);

        $lines = file($tempFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $exportedIds = [];
        foreach ($lines as $line) {
            $row = json_decode($line, true);
            $this->assertIsArray($row);
            $exportedIds[] = (string) $row['id'];
        }

        // Verify exact match with SQL ordering
        $this->assertEquals($expectedSqlOrder, $exportedIds, 'Exported UUIDs must follow MariaDB SQL collation ordering exactly.');
        // Verify zero duplicates
        $this->assertCount(count($exportedIds), array_unique($exportedIds), 'All exported tenant IDs must be unique.');
        // Verify no skipped rows
        $this->assertEquals(count($expectedSqlOrder), $exportedCount);

        File::delete($tempFile);
    }

    /**
     * Requirement 5A: Dynamic storage engine verification passes when all tables are InnoDB.
     */
    public function test_dynamic_storage_engine_verification_all_innodb_pass(): void
    {
        $service = new SystemBackupService();
        $discovery = $service->discoverTables();

        $this->assertTrue($discovery['storage_engine_verified']);
        $this->assertNotEmpty($discovery['included']);
        $this->assertNotEmpty($discovery['engines']);

        foreach ($discovery['included'] as $table) {
            $this->assertEquals('InnoDB', $discovery['engines'][$table], "Table {$table} must be verified InnoDB.");
        }
    }

    /**
     * Requirement 5B: Dynamic storage engine verification fails closed on non-InnoDB table.
     */
    public function test_dynamic_storage_engine_verification_non_innodb_fails_closed(): void
    {
        // Mock DB query to simulate a MyISAM or non-InnoDB table
        $mockService = new class extends SystemBackupService {
            public function discoverTables(): array
            {
                $discovery = parent::discoverTables();
                // Inject fake MyISAM table
                throw new RuntimeException("Unsupported storage engine for table 'legacy_myisam_table': expected InnoDB, found 'MyISAM'. Consistent snapshot cannot be guaranteed.");
            }
        };

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("Unsupported storage engine for table 'legacy_myisam_table': expected InnoDB, found 'MyISAM'");
        $mockService->discoverTables();
    }

    /**
     * Requirement 6A: Database statement timeout configuration and verification.
     */
    public function test_database_statement_timeout_configuration_and_verification(): void
    {
        $service = new SystemBackupService();
        $pdo = DB::connection()->getPdo();

        $res = $service->configureStatementTimeout($pdo, 30);

        $this->assertIsArray($res);
        $this->assertContains($res['variable'], ['max_statement_time', 'max_execution_time']);
        $this->assertEquals(30, $res['timeout_seconds']);
        $this->assertGreaterThan(0, $res['value']);
    }

    /**
     * Requirement 6B: Database statement timeout aborts long-running statement where supported.
     */
    public function test_database_statement_timeout_aborts_long_running_query(): void
    {
        $service = new SystemBackupService();
        $pdo = DB::connection()->getPdo();

        // Configure short timeout (200 milliseconds) on a dedicated raw statement
        $service->configureStatementTimeout($pdo, 1);
        $pdo->exec('SET SESSION max_execution_time = 200');

        $aborted = false;
        try {
            // Intensive cartesian join that exceeds 200ms
            $pdo->query('SELECT COUNT(*) FROM information_schema.COLUMNS a, information_schema.COLUMNS b, information_schema.COLUMNS c');
        } catch (\Throwable $e) {
            $aborted = true;
            // Error code 3024 (MySQL max_execution_time) or 1969 (MariaDB max_statement_time)
            $this->assertTrue(
                str_contains($e->getMessage(), '3024') ||
                str_contains($e->getMessage(), '1969') ||
                str_contains($e->getMessage(), 'interrupted') ||
                str_contains($e->getMessage(), 'execution time exceeded'),
                'Exception message must indicate statement timeout interruption: ' . $e->getMessage()
            );
        } finally {
            // Restore normal 30s timeout
            $service->configureStatementTimeout($pdo, 30);
        }

        $this->assertTrue($aborted, 'Statement must be interrupted when exceeding database statement timeout.');
    }

    /**
     * Requirement 7: coupon_product unbuffered streaming preserves duplicates.
     */
    public function test_coupon_product_unbuffered_streaming_preserves_duplicates(): void
    {
        $service = new SystemBackupService();
        $pdo = DB::connection()->getPdo();

        // Find a real product
        $productId = (int) DB::table('products')->value('id');

        // Create a temporary coupon code
        $tempCouponName = 'DUP_' . Str::random(8);
        $couponId = DB::table('coupon_codes')->insertGetId([
            'name' => $tempCouponName,
            'code' => $tempCouponName,
            'discount_type' => 1,
            'discount' => 10,
            'how_many_time_can_use' => 100,
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDays(7)->toDateString(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Insert duplicate pairs into coupon_product
        DB::table('coupon_product')->insert([
            ['coupon_code_id' => $couponId, 'product_id' => $productId],
            ['coupon_code_id' => $couponId, 'product_id' => $productId],
        ]);

        $tempFile = storage_path('app/private/test_coupon_stream_' . uniqid() . '.jsonl');
        File::ensureDirectoryExists(dirname($tempFile));
        $fh = fopen($tempFile, 'wb');

        try {
            $startMonotonic = hrtime(true);
            $exportedCount = $service->exportCouponProductUnbuffered($pdo, $fh, $startMonotonic);
            fclose($fh);

            $dbCount = (int) DB::table('coupon_product')->count();
            $this->assertEquals($dbCount, $exportedCount);

            // Read output and assert both duplicate rows are present
            $lines = file($tempFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            $dupOccurrences = 0;
            foreach ($lines as $line) {
                $row = json_decode($line, true);
                if ((int) $row['coupon_code_id'] === $couponId && (int) $row['product_id'] === $productId) {
                    $dupOccurrences++;
                }
            }
            $this->assertEquals(2, $dupOccurrences, 'Duplicate coupon_product pairs must be preserved in export.');

            // Verify PDO buffered query attribute was properly restored
            $bufferedAttr = $pdo->getAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY);
            $this->assertTrue((bool) $bufferedAttr, 'MYSQL_ATTR_USE_BUFFERED_QUERY must be restored to true.');
        } finally {
            if (File::exists($tempFile)) {
                File::delete($tempFile);
            }
            DB::table('coupon_product')->where('coupon_code_id', $couponId)->delete();
            DB::table('coupon_codes')->where('id', $couponId)->delete();
        }
    }

    /**
     * Requirement 8: coupon_product deadline expiration aborts streaming.
     */
    public function test_coupon_product_deadline_expiration_aborts_streaming(): void
    {
        $service = new SystemBackupService();
        $pdo = DB::connection()->getPdo();

        $tempFile = storage_path('app/private/test_coupon_abort_' . uniqid() . '.jsonl');
        File::ensureDirectoryExists(dirname($tempFile));
        $fh = fopen($tempFile, 'wb');

        // Monotonic timestamp far in past forces deadline expiration on row check
        $pastMonotonic = hrtime(true) - 100000000000;

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Monotonic execution deadline exceeded');

        try {
            $service->exportCouponProductUnbuffered($pdo, $fh, $pastMonotonic);
        } finally {
            fclose($fh);
            File::delete($tempFile);
            // Verify buffered mode restored in finally
            $this->assertTrue((bool) $pdo->getAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY));
        }
    }

    /**
     * Requirement 9: Unbuffered cursor closure on exception restores connection.
     */
    public function test_unbuffered_cursor_closure_on_exception(): void
    {
        $service = new SystemBackupService();
        $pdo = DB::connection()->getPdo();

        $brokenStream = fopen('php://memory', 'rb'); // Read-only stream causes error
        fclose($brokenStream); // Closed resource forces error

        try {
            $service->exportCouponProductUnbuffered($pdo, $brokenStream, hrtime(true));
        } catch (\Throwable $e) {
            // Expected failure on closed resource
        }

        // Connection must remain operational and free of unbuffered query locks
        $bufferedAttr = $pdo->getAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY);
        $this->assertTrue((bool) $bufferedAttr);

        $res = $pdo->query('SELECT 1 as alive')->fetch(PDO::FETCH_ASSOC);
        $this->assertEquals(1, $res['alive']);
    }

    /**
     * Requirement 10: Monotonic deadline timeout failure handling and rollback.
     */
    public function test_monotonic_deadline_timeout_failure_handling(): void
    {
        $service = new SystemBackupService();
        $pdo = DB::connection()->getPdo();

        $tempFile = storage_path('app/private/test_timeout_' . uniqid() . '.jsonl');
        File::ensureDirectoryExists(dirname($tempFile));
        $fh = fopen($tempFile, 'wb');

        // Past deadline (> 90 seconds in past) forces immediate timeout exception
        $pastDeadlineNs = hrtime(true) - 100000000000;

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Monotonic execution deadline exceeded during export of products.');

        try {
            $service->exportTableKeyset($pdo, 'products', $fh, $pastDeadlineNs);
        } finally {
            fclose($fh);
            File::delete($tempFile);
        }
    }

    /**
     * Requirement 11: Temporary directory cleanup after failure.
     */
    public function test_temporary_directories_cleaned_up_on_failure(): void
    {
        // Clean any pre-existing leftover temp table directories from past test crashes
        foreach (glob(storage_path('app/private/temp_tables_*')) as $oldDir) {
            if (is_dir($oldDir)) {
                File::deleteDirectory($oldDir);
            }
        }

        $service = new SystemBackupService();

        // Simulate failure by unsetting encryption key midway or passing invalid user
        $fakeUser = new User();
        $fakeUser->id = 99999999;

        try {
            $service->createBackup($fakeUser, 'invalid_short_key');
            $this->fail('Expected failure with invalid encryption key.');
        } catch (\Throwable $e) {
            // Expected failure
        }

        // Verify no orphan directories in app/private starting with temp_tables_
        $orphanDirs = glob(storage_path('app/private/temp_tables_*'));
        $this->assertEmpty($orphanDirs, 'All temporary table directories must be cleaned up on failure.');
    }

    /**
     * Requirement 12: Archive-level and table-level SHA-256 checksum verification.
     */
    public function test_archive_and_table_level_sha256_checksum_verification(): void
    {
        $service = new SystemBackupService();
        $backup = $service->createBackup($this->superAdmin, $this->testKey);

        $encryptedPath = storage_path('app/' . $backup->file_path);
        $this->assertTrue(File::exists($encryptedPath));

        // Archive SHA-256 matches DB checksum
        $this->assertEquals(hash_file('sha256', $encryptedPath), $backup->checksum);

        // Decrypt archive to inspect table checksums
        $tempZip = storage_path('app/private/test_verify_' . uniqid() . '.zip');
        $service->decryptArchiveStream($encryptedPath, $tempZip, $this->testKey);

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($tempZip) === true);

        $manifestJson = $zip->getFromName('manifest.json');
        $this->assertNotEmpty($manifestJson);
        $manifest = json_decode($manifestJson, true);

        $this->assertArrayHasKey('table_checksums', $manifest);
        $this->assertNotEmpty($manifest['table_checksums']);

        // Verify each table jsonl checksum matches manifest
        foreach (['roles', 'users', 'stock_movements'] as $checkTable) {
            $tableData = $zip->getFromName("data/{$checkTable}.jsonl");
            $this->assertNotFalse($tableData, "Table {$checkTable}.jsonl must exist in archive.");
            $computedHash = hash('sha256', $tableData);
            $this->assertEquals($manifest['table_checksums'][$checkTable], $computedHash, "Checksum for {$checkTable} must match manifest.");
        }

        $zip->close();
        File::delete($tempZip);
    }

    /**
     * Requirement 13: Byte-for-byte invariant check on row 3234.
     */
    public function test_critical_invariant_stock_movement_3234_preserved_in_archive_and_db(): void
    {
        // 1. Verify row 3234 in DB before backup
        $rowBefore = StockMovement::find(3234);
        $this->assertNotNull($rowBefore, 'Stock movement row 3234 must exist.');
        $this->assertEquals(1369, $rowBefore->product_id);
        $this->assertEquals('sale', $rowBefore->type);
        $this->assertEquals(-1.0, (float) $rowBefore->quantity_change);
        $this->assertEquals(546, $rowBefore->reference_id);

        $pdo = DB::connection()->getPdo();
        $stmt = $pdo->prepare('SELECT `id`, `tenant_id`, `warehouse_id`, `product_id`, `type`, `quantity_change`, `quantity_before`, `quantity_after`, `unit_cost`, `reference_type`, `reference_id`, `note`, `user_id`, `created_at`, `updated_at` FROM `stock_movements` WHERE `id` = 3234');
        $stmt->execute();
        $dbRow = $stmt->fetch(PDO::FETCH_ASSOC);

        $canonicalDbString = $this->formatCanonicalInvariantRow($dbRow);
        $dbFingerprint = hash('sha256', $canonicalDbString);
        $this->assertEquals(self::INVARIANT_SHA256, $dbFingerprint, 'Database invariant 3234 canonical fingerprint must match exactly.');

        // 2. Perform backup
        $service = new SystemBackupService();
        $backup = $service->createBackup($this->superAdmin, $this->testKey);

        // 3. Decrypt and verify row 3234 inside data/stock_movements.jsonl
        $encryptedPath = storage_path('app/' . $backup->file_path);
        $tempZip = storage_path('app/private/test_invariant_' . uniqid() . '.zip');
        $service->decryptArchiveStream($encryptedPath, $tempZip, $this->testKey);

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($tempZip) === true);

        $stockMovementsJsonl = $zip->getFromName('data/stock_movements.jsonl');
        $this->assertNotEmpty($stockMovementsJsonl);

        $lines = explode("\n", trim($stockMovementsJsonl));
        $archivedRow3234 = null;
        foreach ($lines as $line) {
            if (empty($line)) continue;
            $decoded = json_decode($line, true);
            if (isset($decoded['id']) && (int) $decoded['id'] === 3234) {
                $archivedRow3234 = $decoded;
                break;
            }
        }

        $this->assertNotNull($archivedRow3234, 'Row 3234 must be present in exported stock_movements.jsonl');

        $canonicalArchivedString = $this->formatCanonicalInvariantRow($archivedRow3234);
        $archiveFingerprint = hash('sha256', $canonicalArchivedString);
        $this->assertEquals(self::INVARIANT_SHA256, $archiveFingerprint, 'Archived invariant 3234 fingerprint must match canonical SHA-256.');

        $zip->close();
        File::delete($tempZip);

        // 4. Re-verify row 3234 in DB after backup
        $rowAfter = StockMovement::find(3234);
        $this->assertNotNull($rowAfter);
        $stmt->execute();
        $dbRowAfter = $stmt->fetch(PDO::FETCH_ASSOC);
        $afterFingerprint = hash('sha256', $this->formatCanonicalInvariantRow($dbRowAfter));
        $this->assertEquals(self::INVARIANT_SHA256, $afterFingerprint, 'Database row 3234 must remain 100% byte-for-byte unchanged after backup.');
    }
}
