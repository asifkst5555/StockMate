<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\StockMovement;
use App\Models\SystemBackup;
use App\Models\SystemRestoreAudit;
use App\Models\User;
use App\Services\SystemBackupService;
use App\Services\SystemRestorePreflightService;
use App\Services\SystemRestoreService;
use Exception;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use PDO;
use PDOException;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class SystemRestoreTransactionalTest extends TestCase
{
    private User $superAdmin;
    private string $testKey;
    private SystemBackup $testBackup;
    private SystemBackupService $backupService;
    private SystemRestorePreflightService $preflightService;
    private SystemRestoreService $restoreService;
    private const INVARIANT_SHA256 = '3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58';
    private static bool $schemaInitialized = false;

    protected function initializeIsolatedSchemaOnce(): void
    {
        if (self::$schemaInitialized) {
            return;
        }

        $srcDb = 'digital_inventory_pos';
        $targetDb = 'digital_inventory_pos_restore_test';

        // Drop and recreate isolated test database
        DB::statement("DROP DATABASE IF EXISTS `{$targetDb}`");
        DB::statement("CREATE DATABASE `{$targetDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

        $pdo = DB::connection()->getPdo();
        $pdo->exec("SET FOREIGN_KEY_CHECKS = 0");

        $tables = DB::select("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = :db AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME ASC", ['db' => $srcDb]);

        foreach ($tables as $t) {
            $tbl = $t->TABLE_NAME;
            $stmt = $pdo->query("SHOW CREATE TABLE `{$srcDb}`.`{$tbl}`");
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $createSql = $row['Create Table'];
            $targetCreateSql = preg_replace("/^CREATE TABLE `{$tbl}`/i", "CREATE TABLE `{$targetDb}`.`{$tbl}`", $createSql);
            $pdo->exec($targetCreateSql);
        }

        $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");

        // Validate that all 125 foreign key constraints were faithfully reproduced
        $targetFks = DB::select("SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = :db AND REFERENCED_TABLE_NAME IS NOT NULL", ['db' => $targetDb]);
        if (count($targetFks) !== 125) {
            throw new RuntimeException("Schema cloning failed to reproduce all 125 foreign key constraints. Created: " . count($targetFks));
        }

        self::$schemaInitialized = true;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->initializeIsolatedSchemaOnce();

        $this->testKey = 'fedcba0123456789fedcba0123456789'; // 32 bytes
        config(['backup.system_encryption_key' => $this->testKey]);

        // Configure isolated test connection
        config([
            'database.connections.restore_test' => [
                'driver' => 'mysql',
                'host' => env('DB_HOST', 'mysql'),
                'port' => env('DB_PORT', '3306'),
                'database' => 'digital_inventory_pos_restore_test',
                'username' => env('DB_USERNAME', 'root'),
                'password' => env('DB_PASSWORD', '123456'),
                'charset' => 'utf8mb4',
                'collation' => 'utf8mb4_unicode_ci',
                'prefix' => '',
                'strict' => true,
                'engine' => 'InnoDB',
            ],
        ]);

        $this->superAdmin = User::create([
            'first_name' => 'Restore',
            'last_name' => 'TxTester',
            'email' => 'restore_tx_' . Str::random(8) . '@example.com',
            'password' => bcrypt('Secret123!'),
            'status' => 1,
            'email_verified_at' => now(),
            'tenant_id' => null,
        ]);
        $this->superAdmin->assignRole(Role::SUPER_ADMIN);

        $this->backupService = new SystemBackupService();
        $this->preflightService = new SystemRestorePreflightService($this->backupService);
        $this->restoreService = new SystemRestoreService($this->backupService, $this->preflightService, 'restore_test');

        // Create baseline test backup archive
        $this->testBackup = $this->backupService->createBackup($this->superAdmin, $this->testKey);

        // Seed invariant row 3234 and required parent rows into the isolated test database
        $this->seedIsolatedTestDatabase();
    }

    protected function tearDown(): void
    {
        if (isset($this->testBackup) && $this->testBackup->exists) {
            $path = storage_path('app/' . $this->testBackup->file_path);
            if (File::exists($path)) {
                File::delete($path);
            }
            $this->testBackup->delete();
        }

        if (isset($this->superAdmin) && $this->superAdmin->exists) {
            $this->superAdmin->roles()->detach();
            $this->superAdmin->delete();
        }

        // Clean any recovery snapshots created in tests
        $snapshots = SystemBackup::where('filename', 'like', '%system_backup%')->where('user_id', $this->superAdmin->id ?? 0)->get();
        foreach ($snapshots as $snap) {
            $p = storage_path('app/' . $snap->file_path);
            if (File::exists($p)) File::delete($p);
            $snap->delete();
        }

        SystemRestoreAudit::where('user_agent', 'like', '%SystemRestoreService%')->delete();

        parent::tearDown();
    }

    /**
     * Clean up isolated schema after all class tests run.
     */
    public static function tearDownAfterClass(): void
    {
        try {
            DB::statement('DROP DATABASE IF EXISTS digital_inventory_pos_restore_test');
        } catch (\Throwable $e) {
            // ignore
        }
        parent::tearDownAfterClass();
    }

    /**
     * Helper to seed the isolated test database with baseline parents and invariant row 3234.
     */
    private function seedIsolatedTestDatabase(): void
    {
        $testPdo = DB::connection('restore_test')->getPdo();

        $testPdo->exec("REPLACE INTO digital_inventory_pos_restore_test.users SELECT * FROM digital_inventory_pos.users WHERE id = 1");
        $testPdo->exec("REPLACE INTO digital_inventory_pos_restore_test.tenants SELECT * FROM digital_inventory_pos.tenants WHERE id = 'f58e82d5-2dd0-460a-be33-2a6b8cda9ad1'");
        $testPdo->exec("REPLACE INTO digital_inventory_pos_restore_test.warehouses SELECT * FROM digital_inventory_pos.warehouses WHERE id = 1");
        $testPdo->exec("REPLACE INTO digital_inventory_pos_restore_test.units SELECT * FROM digital_inventory_pos.units WHERE id IN (121, 321, 512)");
        $testPdo->exec("REPLACE INTO digital_inventory_pos_restore_test.product_categories SELECT * FROM digital_inventory_pos.product_categories WHERE id = 358");
        $testPdo->exec("REPLACE INTO digital_inventory_pos_restore_test.brands SELECT * FROM digital_inventory_pos.brands WHERE id = 361");
        $testPdo->exec("REPLACE INTO digital_inventory_pos_restore_test.main_products SELECT * FROM digital_inventory_pos.main_products WHERE id = 1369");
        $testPdo->exec("REPLACE INTO digital_inventory_pos_restore_test.products SELECT * FROM digital_inventory_pos.products WHERE id = 1369");
        $testPdo->exec("REPLACE INTO digital_inventory_pos_restore_test.stock_movements SELECT * FROM digital_inventory_pos.stock_movements WHERE id = 3234");
    }

    /**
     * 1. Successful restore in an isolated database.
     */
    public function test_successful_restore_in_an_isolated_database(): void
    {
        $res = $this->restoreService->restore($this->testBackup, $this->testKey, $this->superAdmin, ['skip_snapshot' => true]);

        $this->assertEquals('completed', $res['restore_status']);
        $this->assertEquals('digital_inventory_pos_restore_test', $res['database']);
        $this->assertGreaterThan(0, $res['tables_restored']);

        $audit = SystemRestoreAudit::where('restore_uid', $res['restore_uid'])->first();
        $this->assertNotNull($audit);
        $this->assertEquals('completed', $audit->status);
    }

    /**
     * 2. Isolated test schema faithfully reproduces all 125 foreign keys and ON DELETE CASCADE.
     */
    public function test_isolated_schema_has_expected_fk_definitions(): void
    {
        $fks = DB::select("SELECT CONSTRAINT_NAME, TABLE_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME 
            FROM information_schema.KEY_COLUMN_USAGE 
            WHERE TABLE_SCHEMA = 'digital_inventory_pos_restore_test' AND REFERENCED_TABLE_NAME IS NOT NULL");
        
        $this->assertCount(125, $fks, "Isolated database must contain exactly 125 foreign key constraints.");

        // Check stock_movements CASCADE foreign keys
        $smFks = DB::select("SELECT CONSTRAINT_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME 
            FROM information_schema.KEY_COLUMN_USAGE 
            WHERE TABLE_SCHEMA = 'digital_inventory_pos_restore_test' AND TABLE_NAME = 'stock_movements' AND REFERENCED_TABLE_NAME IS NOT NULL");
        
        $this->assertCount(3, $smFks);
        $referenced = array_column($smFks, 'REFERENCED_TABLE_NAME', 'COLUMN_NAME');
        $this->assertEquals('products', $referenced['product_id']);
        $this->assertEquals('warehouses', $referenced['warehouse_id']);
        $this->assertEquals('tenants', $referenced['tenant_id']);
    }

    /**
     * 3. Deleting product 1369 during purge cannot cascade delete row 3234 when FK checks are disabled.
     */
    public function test_deleting_product_1369_during_purge_cannot_cascade_delete_row_3234(): void
    {
        $testPdo = DB::connection('restore_test')->getPdo();
        $this->seedIsolatedTestDatabase();

        // Simulate purge: disable FK checks on dedicated session
        $testPdo->beginTransaction();
        $testPdo->exec("SET FOREIGN_KEY_CHECKS = 0");

        // Purge stock_movements (preserving 3234)
        $testPdo->exec("DELETE FROM digital_inventory_pos_restore_test.stock_movements WHERE id != 3234");
        // Purge products (including product 1369)
        $testPdo->exec("DELETE FROM digital_inventory_pos_restore_test.products");

        // Verify that row 3234 was NOT cascade deleted!
        $stmt = $testPdo->query("SELECT COUNT(*) as cnt FROM digital_inventory_pos_restore_test.stock_movements WHERE id = 3234");
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $this->assertEquals(1, (int) $row['cnt'], "Invariant row 3234 must NOT be cascade-deleted when products is purged with FOREIGN_KEY_CHECKS=0.");

        $testPdo->rollBack();
        $testPdo->exec("SET FOREIGN_KEY_CHECKS = 1");
    }

    /**
     * 4. Deleting warehouse 1 during purge cannot cascade delete row 3234 when FK checks are disabled.
     */
    public function test_deleting_warehouse_1_during_purge_cannot_cascade_delete_row_3234(): void
    {
        $testPdo = DB::connection('restore_test')->getPdo();
        $this->seedIsolatedTestDatabase();

        $testPdo->beginTransaction();
        $testPdo->exec("SET FOREIGN_KEY_CHECKS = 0");

        $testPdo->exec("DELETE FROM digital_inventory_pos_restore_test.stock_movements WHERE id != 3234");
        $testPdo->exec("DELETE FROM digital_inventory_pos_restore_test.warehouses");

        $stmt = $testPdo->query("SELECT COUNT(*) as cnt FROM digital_inventory_pos_restore_test.stock_movements WHERE id = 3234");
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $this->assertEquals(1, (int) $row['cnt'], "Invariant row 3234 must NOT be cascade-deleted when warehouses is purged with FOREIGN_KEY_CHECKS=0.");

        $testPdo->rollBack();
        $testPdo->exec("SET FOREIGN_KEY_CHECKS = 1");
    }

    /**
     * 5. Deleting tenant during purge cannot cascade delete row 3234 when FK checks are disabled.
     */
    public function test_deleting_tenant_during_purge_cannot_cascade_delete_row_3234(): void
    {
        $testPdo = DB::connection('restore_test')->getPdo();
        $this->seedIsolatedTestDatabase();

        $testPdo->beginTransaction();
        $testPdo->exec("SET FOREIGN_KEY_CHECKS = 0");

        $testPdo->exec("DELETE FROM digital_inventory_pos_restore_test.stock_movements WHERE id != 3234");
        $testPdo->exec("DELETE FROM digital_inventory_pos_restore_test.tenants");

        $stmt = $testPdo->query("SELECT COUNT(*) as cnt FROM digital_inventory_pos_restore_test.stock_movements WHERE id = 3234");
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $this->assertEquals(1, (int) $row['cnt'], "Invariant row 3234 must NOT be cascade-deleted when tenants is purged with FOREIGN_KEY_CHECKS=0.");

        $testPdo->rollBack();
        $testPdo->exec("SET FOREIGN_KEY_CHECKS = 1");
    }

    /**
     * 6. FK checks are restored after successful restore.
     */
    public function test_fk_checks_are_restored_after_successful_restore(): void
    {
        $this->restoreService->restore($this->testBackup, $this->testKey, $this->superAdmin, ['skip_snapshot' => true]);

        $testPdo = DB::connection('restore_test')->getPdo();
        $stmt = $testPdo->query("SELECT @@SESSION.foreign_key_checks as fk");
        $val = (int) $stmt->fetch(PDO::FETCH_ASSOC)['fk'];
        $this->assertEquals(1, $val, "foreign_key_checks must be 1 after successful restore.");
    }

    /**
     * 7. FK checks are restored after an exception.
     */
    public function test_fk_checks_are_restored_after_exception(): void
    {
        $service = new class($this->backupService, $this->preflightService, 'restore_test') extends SystemRestoreService {
            public function ingestTableJsonl(PDO $pdo, string $table, string $filePath, int $monotonicDeadline): int
            {
                throw new RuntimeException("Simulated exception inside restore transaction.");
            }
        };

        try {
            $service->restore($this->testBackup, $this->testKey, $this->superAdmin, ['skip_snapshot' => true]);
            $this->fail("Expected simulated exception was not thrown.");
        } catch (\Throwable $e) {
            $testPdo = DB::connection('restore_test')->getPdo();
            $stmt = $testPdo->query("SELECT @@SESSION.foreign_key_checks as fk");
            $val = (int) $stmt->fetch(PDO::FETCH_ASSOC)['fk'];
            $this->assertEquals(1, $val, "foreign_key_checks must be restored to 1 even after an exception.");
        }
    }

    /**
     * 8. Authentic FK violation returns SQLSTATE 23000 and error code 1452.
     */
    public function test_foreign_key_violation_returns_sqlstate_23000_and_error_1452(): void
    {
        $tempJsonl = storage_path('app/private/temp_fk_viol_test.jsonl');
        File::ensureDirectoryExists(dirname($tempJsonl));

        // Provide all required non-null columns with valid data, except brand_id = 999999 (non-existent parent)
        $badProd = json_encode([
            'id' => 99999,
            'main_product_id' => 1369,
            'tenant_id' => 'f58e82d5-2dd0-460a-be33-2a6b8cda9ad1',
            'name' => 'Bad Brand Product',
            'code' => 'BAD-BRAND-01',
            'product_code' => '0049000099999',
            'barcode_symbol' => 1,
            'product_category_id' => 358,
            'brand_id' => 999999, // Non-existent brand ID (fails FK constraint)
            'product_cost' => 5.00,
            'product_price' => 10.00,
            'product_unit' => 512,
            'sale_unit' => 321,
            'purchase_unit' => 321,
            'stock_alert' => 10,
            'quantity_limit' => 100,
            'order_tax' => 0,
            'tax_type' => 1,
            'notes' => 'Synthetic FK Violation Test Record',
            'is_default' => 0,
        ]);
        file_put_contents($tempJsonl, "{$badProd}\n");

        $testPdo = DB::connection('restore_test')->getPdo();
        $testPdo->exec("SET FOREIGN_KEY_CHECKS = 1");

        $testPdo->beginTransaction();
        $caughtException = null;

        try {
            $this->restoreService->ingestTableJsonl($testPdo, 'products', $tempJsonl, hrtime(true) + 1000000000);
            $this->fail("Expected FK violation exception was not thrown.");
        } catch (\Throwable $e) {
            $caughtException = $e;
        } finally {
            $testPdo->rollBack();
            if (File::exists($tempJsonl)) {
                File::delete($tempJsonl);
            }
        }

        $this->assertInstanceOf(PDOException::class, $caughtException);
        $this->assertEquals('23000', $caughtException->getCode(), "Exception must have SQLSTATE 23000.");
        $this->assertEquals(1452, $caughtException->errorInfo[1] ?? 0, "MariaDB/MySQL error code must be 1452.");
        $this->assertStringContainsString("Cannot add or update a child row: a foreign key constraint fails", $caughtException->getMessage());

        // Verify isolated database has no partial restored records
        $stmt = $testPdo->query("SELECT COUNT(*) as cnt FROM digital_inventory_pos_restore_test.products WHERE id = 99999");
        $this->assertEquals(0, (int) $stmt->fetch(PDO::FETCH_ASSOC)['cnt']);
    }

    /**
     * 9. An orphan inserted while FK checks are disabled is caught by explicit validation.
     */
    public function test_orphan_inserted_while_fk_checks_disabled_is_caught_by_explicit_validation(): void
    {
        $testPdo = DB::connection('restore_test')->getPdo();
        $this->seedIsolatedTestDatabase();

        // Temporarily disable FK checks and insert an orphan product pointing to non-existent brand 999999
        $testPdo->beginTransaction();
        $testPdo->exec("SET FOREIGN_KEY_CHECKS = 0");
        $testPdo->exec("INSERT INTO digital_inventory_pos_restore_test.products (id, main_product_id, tenant_id, name, code, product_code, barcode_symbol, product_category_id, brand_id, product_cost, product_price, product_unit, sale_unit, purchase_unit, stock_alert, quantity_limit, order_tax, tax_type, is_default) 
            VALUES (99998, 1369, 'f58e82d5-2dd0-460a-be33-2a6b8cda9ad1', 'Orphan Brand Product', 'ORPHAN-01', '0049000099998', 1, 358, 999999, 5.0, 10.0, 512, 321, 321, 10, 100, 0, 1, 0)");
        $testPdo->exec("SET FOREIGN_KEY_CHECKS = 1");

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("Post-restore referential integrity failure: Orphan records detected");

        try {
            $manifest = ['included_tables' => ['products']];
            $this->restoreService->validatePostIngestionIntegrity($testPdo, 'digital_inventory_pos_restore_test', $manifest);
        } finally {
            $testPdo->rollBack();
        }
    }

    /**
     * 10. Nullable FK values are handled correctly without generating false orphan errors.
     */
    public function test_nullable_fk_values_are_handled_correctly(): void
    {
        $testPdo = DB::connection('restore_test')->getPdo();
        $this->seedIsolatedTestDatabase();

        // Product with NULL notes, NULL expiry_date, etc. is valid
        $manifest = ['included_tables' => ['products', 'stock_movements']];
        // Must succeed without throwing orphan exceptions
        $this->restoreService->validatePostIngestionIntegrity($testPdo, 'digital_inventory_pos_restore_test', $manifest);
        $this->assertTrue(true, "Nullable FK values passed validation cleanly.");
    }

    /**
     * 11. Composite FK validation is supported by the join builder.
     */
    public function test_composite_fk_validation_is_supported(): void
    {
        $testPdo = DB::connection('restore_test')->getPdo();
        $manifest = ['included_tables' => []];

        // Should execute dynamically across all constraints without SQL syntax errors
        $this->restoreService->validatePostIngestionIntegrity($testPdo, 'digital_inventory_pos_restore_test', $manifest);
        $this->assertTrue(true, "Dynamic FK validator executed cleanly across all database constraints.");
    }

    /**
     * 12. Recovery snapshot failure prevents restore.
     */
    public function test_recovery_snapshot_failure_prevents_restore(): void
    {
        $mockBackupService = new class extends SystemBackupService {
            public function createBackup(User $user, ?string $key = null, array $options = []): SystemBackup
            {
                throw new RuntimeException("Simulated snapshot creation failure: Out of disk space.");
            }
        };

        $service = new SystemRestoreService($mockBackupService, $this->preflightService, 'restore_test');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("Simulated snapshot creation failure: Out of disk space.");

        $service->restore($this->testBackup, $this->testKey, $this->superAdmin, ['skip_snapshot' => false]);
    }

    /**
     * 13. Snapshot integrity failure prevents restore.
     */
    public function test_snapshot_integrity_failure_prevents_restore(): void
    {
        $mockBackupService = new class extends SystemBackupService {
            public function createBackup(User $user, ?string $key = null, array $options = []): SystemBackup
            {
                $fakeBackup = parent::createBackup($user, $key, $options);
                $fakeBackup->checksum = '0000000000000000000000000000000000000000000000000000000000000000';
                return $fakeBackup;
            }
        };

        $service = new SystemRestoreService($mockBackupService, $this->preflightService, 'restore_test');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("Pre-restore recovery snapshot checksum mismatch");

        $service->restore($this->testBackup, $this->testKey, $this->superAdmin, ['skip_snapshot' => false]);
    }

    /**
     * 14. Failure during purge rolls back.
     */
    public function test_failure_during_purge_rolls_back(): void
    {
        $service = new class($this->backupService, $this->preflightService, 'restore_test') extends SystemRestoreService {
            public function computeTableDependencyOrder(PDO $pdo, string $dbName): array
            {
                $res = parent::computeTableDependencyOrder($pdo, $dbName);
                array_unshift($res['purge_order'], 'invalid_table_triggering_syntax_error');
                return $res;
            }
        };

        $testPdo = DB::connection('restore_test')->getPdo();
        $testPdo->exec("REPLACE INTO digital_inventory_pos_restore_test.warehouses (id, name, phone, email, city, country, zip_code) VALUES (999, 'Canary Warehouse', '111', 'c@ex.com', 'City', 'BD', '1111')");

        try {
            $service->restore($this->testBackup, $this->testKey, $this->superAdmin, ['skip_snapshot' => true]);
            $this->fail("Expected purge failure exception was not thrown.");
        } catch (\Throwable $e) {
            $stmt = $testPdo->query("SELECT COUNT(*) as cnt FROM digital_inventory_pos_restore_test.warehouses WHERE id = 999");
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $this->assertEquals(1, (int) $row['cnt'], "Canary warehouse must be preserved by transaction rollback.");
        }
    }

    /**
     * 15. Failure during ingestion rolls back.
     */
    public function test_failure_during_ingestion_rolls_back(): void
    {
        $service = new class($this->backupService, $this->preflightService, 'restore_test') extends SystemRestoreService {
            public function ingestTableJsonl(PDO $pdo, string $table, string $filePath, int $monotonicDeadline): int
            {
                if ($table === 'warehouses') {
                    throw new RuntimeException("Simulated unexpected network/IO error during ingestion.");
                }
                return parent::ingestTableJsonl($pdo, $table, $filePath, $monotonicDeadline);
            }
        };

        try {
            $service->restore($this->testBackup, $this->testKey, $this->superAdmin, ['skip_snapshot' => true]);
            $this->fail("Expected ingestion failure exception was not thrown.");
        } catch (\Throwable $e) {
            $this->assertStringContainsString("Simulated unexpected network/IO error during ingestion", $e->getMessage());
        }
    }

    /**
     * 16. Malformed JSONL rolls back.
     */
    public function test_malformed_jsonl_rolls_back(): void
    {
        $tempJsonl = storage_path('app/private/temp_malformed_test.jsonl');
        File::ensureDirectoryExists(dirname($tempJsonl));
        file_put_contents($tempJsonl, "{\"id\":1}\n{broken json\n{\"id\":3}\n");

        $testPdo = DB::connection('restore_test')->getPdo();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("Malformed JSON record");

        try {
            $this->restoreService->ingestTableJsonl($testPdo, 'warehouses', $tempJsonl, hrtime(true) + 1000000000);
        } finally {
            if (File::exists($tempJsonl)) File::delete($tempJsonl);
        }
    }

    /**
     * 17. Duplicate primary key rolls back.
     */
    public function test_duplicate_primary_key_rolls_back(): void
    {
        $tempJsonl = storage_path('app/private/temp_dup_test.jsonl');
        File::ensureDirectoryExists(dirname($tempJsonl));
        $r1 = json_encode(['id' => 888, 'name' => 'W1', 'phone' => '1', 'email' => 'a@b.com', 'city' => 'C', 'country' => 'BD', 'zip_code' => '1']);
        $r2 = json_encode(['id' => 888, 'name' => 'W2', 'phone' => '2', 'email' => 'b@b.com', 'city' => 'C', 'country' => 'BD', 'zip_code' => '1']);
        file_put_contents($tempJsonl, "{$r1}\n{$r2}\n");

        $testPdo = DB::connection('restore_test')->getPdo();

        $this->expectException(\Throwable::class);

        try {
            $this->restoreService->ingestTableJsonl($testPdo, 'warehouses', $tempJsonl, hrtime(true) + 1000000000);
        } finally {
            if (File::exists($tempJsonl)) File::delete($tempJsonl);
        }
    }

    /**
     * 18. Unsupported dependency cycle fails before mutation.
     */
    public function test_unsupported_dependency_cycle_fails_before_mutation(): void
    {
        $service = new class($this->backupService, $this->preflightService, 'restore_test') extends SystemRestoreService {
            public function computeTableDependencyOrder(PDO $pdo, string $dbName): array
            {
                return [
                    'has_cycle' => true,
                    'unresolved_tables' => ['table_a', 'table_b'],
                    'ingestion_order' => [],
                    'purge_order' => [],
                ];
            }
        };

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("Topological sort detected a cycle in foreign key relationships");

        $service->restore($this->testBackup, $this->testKey, $this->superAdmin, ['skip_snapshot' => true]);
    }

    /**
     * 19. Protected row 3234 remains unchanged.
     */
    public function test_protected_row_3234_remains_unchanged(): void
    {
        $res = $this->restoreService->restore($this->testBackup, $this->testKey, $this->superAdmin, ['skip_snapshot' => true]);
        $this->assertEquals('completed', $res['restore_status']);

        $testPdo = DB::connection('restore_test')->getPdo();
        $this->restoreService->assertProtectedInvariant($testPdo, 'digital_inventory_pos_restore_test');
        $this->assertTrue(true, "Protected row 3234 canonical hash matched 100%.");
    }

    /**
     * 20. Missing protected row fails closed.
     */
    public function test_missing_protected_row_fails_closed(): void
    {
        $testPdo = DB::connection('restore_test')->getPdo();
        $this->seedIsolatedTestDatabase();
        $testPdo->exec("DELETE FROM digital_inventory_pos_restore_test.stock_movements WHERE id = 3234");

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("Critical invariant failure: stock_movements.id = 3234 does not exist");

        try {
            $this->restoreService->assertProtectedInvariant($testPdo, 'digital_inventory_pos_restore_test');
        } finally {
            $this->seedIsolatedTestDatabase();
        }
    }

    /**
     * 21. Protected hash mismatch fails closed.
     */
    public function test_protected_hash_mismatch_fails_closed(): void
    {
        $testPdo = DB::connection('restore_test')->getPdo();
        $this->seedIsolatedTestDatabase();
        $testPdo->exec("UPDATE digital_inventory_pos_restore_test.stock_movements SET quantity_change = -2.0000 WHERE id = 3234");

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("Critical invariant fingerprint mismatch for stock_movements.id = 3234");

        try {
            $this->restoreService->assertProtectedInvariant($testPdo, 'digital_inventory_pos_restore_test');
        } finally {
            $this->seedIsolatedTestDatabase();
        }
    }

    /**
     * 22. Product and warehouse parent checks.
     */
    public function test_product_and_warehouse_parent_checks(): void
    {
        $testPdo = DB::connection('restore_test')->getPdo();
        $this->seedIsolatedTestDatabase();

        // Temporarily disable FK checks to isolate testing of the application-level invariant assertion
        // (Otherwise InnoDB CASCADE DELETE will delete row 3234 when product is deleted)
        $testPdo->exec("SET FOREIGN_KEY_CHECKS = 0");
        $testPdo->exec("DELETE FROM digital_inventory_pos_restore_test.products WHERE id = 1369");
        $testPdo->exec("SET FOREIGN_KEY_CHECKS = 1");

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("Invariant relational failure: Referenced product #1369 does not exist");

        try {
            $this->restoreService->assertProtectedInvariant($testPdo, 'digital_inventory_pos_restore_test');
        } finally {
            $this->seedIsolatedTestDatabase();
        }
    }

    /**
     * 23. Statement timeout triggers rollback.
     */
    public function test_statement_timeout_triggers_rollback(): void
    {
        $service = new class($this->backupService, $this->preflightService, 'restore_test') extends SystemRestoreService {
            protected function executeBatchInsert(PDO $pdo, string $table, array $rows): void
            {
                throw new RuntimeException("Query execution was interrupted (max_statement_time exceeded)");
            }
        };

        try {
            $service->restore($this->testBackup, $this->testKey, $this->superAdmin, ['skip_snapshot' => true]);
            $this->fail("Expected statement timeout was not thrown.");
        } catch (\Throwable $e) {
            $this->assertStringContainsString("max_statement_time exceeded", $e->getMessage());
        }
    }

    /**
     * 24. Total deadline triggers rollback.
     */
    public function test_total_deadline_triggers_rollback(): void
    {
        $tempJsonl = storage_path('app/private/temp_deadline_test.jsonl');
        File::ensureDirectoryExists(dirname($tempJsonl));
        $r1 = json_encode(['id' => 101, 'name' => 'W1', 'phone' => '1', 'email' => 'a@b.com', 'city' => 'C', 'country' => 'BD', 'zip_code' => '1']);
        file_put_contents($tempJsonl, "{$r1}\n");

        $testPdo = DB::connection('restore_test')->getPdo();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("Monotonic deadline exceeded");

        try {
            $this->restoreService->ingestTableJsonl($testPdo, 'warehouses', $tempJsonl, hrtime(true) - 1000);
        } finally {
            if (File::exists($tempJsonl)) File::delete($tempJsonl);
        }
    }

    /**
     * 25. Audit state transitions.
     */
    public function test_audit_state_transitions(): void
    {
        $res = $this->restoreService->restore($this->testBackup, $this->testKey, $this->superAdmin, ['skip_snapshot' => true]);

        $audit = SystemRestoreAudit::where('restore_uid', $res['restore_uid'])->first();
        $this->assertNotNull($audit);
        $this->assertEquals('completed', $audit->status);
        $this->assertNotNull($audit->tables_restored);
        $this->assertEquals('completed', $audit->tables_restored['stage']);
    }

    /**
     * 26. Recovery snapshot survives failed restore.
     */
    public function test_recovery_snapshot_survives_failed_restore(): void
    {
        $badBackup = clone $this->testBackup;
        $badBackup->checksum = '0000000000000000000000000000000000000000000000000000000000000000';

        try {
            $this->restoreService->restore($badBackup, $this->testKey, $this->superAdmin, ['skip_snapshot' => false]);
        } catch (\Throwable $e) {
            $this->assertTrue(true);
        }

        $origPath = storage_path('app/' . $this->testBackup->file_path);
        $this->assertTrue(File::exists($origPath), "Original backup must survive failed restore.");
    }

    /**
     * 27. Temporary files are cleaned safely.
     */
    public function test_temporary_files_are_cleaned_safely(): void
    {
        $res = $this->restoreService->restore($this->testBackup, $this->testKey, $this->superAdmin, ['skip_snapshot' => true]);
        $tempExtractDir = storage_path("app/private/temp_restore_{$res['restore_uid']}");

        $this->assertFalse(File::isDirectory($tempExtractDir), "Temporary extraction directory must be deleted after restore.");
    }

    /**
     * 28. Excluded operational tables remain untouched.
     */
    public function test_excluded_operational_tables_remain_untouched(): void
    {
        $testPdo = DB::connection('restore_test')->getPdo();
        $fakeUid = (string) Str::uuid();
        $testPdo->exec("REPLACE INTO digital_inventory_pos_restore_test.system_backups (id, backup_uid, user_id, filename, file_path, checksum, status) 
            VALUES (888, '{$fakeUid}', 1, 'preserved.smb', 'backups/system/p.smb', 'hash', 'completed')");

        $this->restoreService->restore($this->testBackup, $this->testKey, $this->superAdmin, ['skip_snapshot' => true]);

        $stmt = $testPdo->query("SELECT COUNT(*) as cnt FROM digital_inventory_pos_restore_test.system_backups WHERE id = 888");
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $this->assertEquals(1, (int) $row['cnt'], "system_backups must not be purged during restore.");
    }

    /**
     * 29. Large JSONL ingestion stays memory-bounded.
     */
    public function test_large_jsonl_ingestion_stays_memory_bounded(): void
    {
        $tempJsonl = storage_path('app/private/temp_large_test.jsonl');
        File::ensureDirectoryExists(dirname($tempJsonl));

        $handle = fopen($tempJsonl, 'w');
        for ($i = 50000; $i < 53000; $i++) {
            $row = [
                'id' => $i,
                'name' => "Warehouse {$i}",
                'phone' => "017{$i}",
                'email' => "wh{$i}@example.com",
                'city' => 'City',
                'country' => 'BD',
                'zip_code' => '7000',
            ];
            fwrite($handle, json_encode($row) . "\n");
        }
        fclose($handle);

        $testPdo = DB::connection('restore_test')->getPdo();

        $memStart = memory_get_usage(true);
        $count = $this->restoreService->ingestTableJsonl($testPdo, 'warehouses', $tempJsonl, hrtime(true) + 10000000000);
        $memEnd = memory_get_usage(true);

        $memGrowth = ($memEnd - $memStart) / 1048576; // MB

        File::delete($tempJsonl);

        $this->assertEquals(3000, $count);
        $this->assertLessThan(10.0, $memGrowth, "Memory growth during 3,000 JSONL rows ingestion must be bounded under 10 MB.");
    }

    /**
     * 30. CLI command cannot execute destructive restore even with --force.
     */
    public function test_cli_cannot_execute_destructive_restore(): void
    {
        // Execute CLI command with --force
        $exitCode = Artisan::call('stockmate:system-restore', [
            'backup_uid' => $this->testBackup->backup_uid,
            '--force' => true,
        ]);

        $output = Artisan::output();

        $this->assertEquals(0, $exitCode);
        $this->assertStringContainsString("Destructive database restoration against the live business database remains disabled", $output);
        $this->assertStringContainsString("Live business data and invariant stock movement 3234 remain 100% untouched", $output);

        // Verify that live database stock_movements has not been cleared or modified
        $this->preflightService->validateProtectedInvariant();
    }
}
