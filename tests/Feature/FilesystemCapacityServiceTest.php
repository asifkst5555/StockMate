<?php

namespace Tests\Feature;

use App\Exceptions\FilesystemCapacityException;
use App\Exceptions\PathSecurityException;
use App\Models\Role;
use App\Models\Store;
use App\Models\StoreBackup;
use App\Models\SystemBackup;
use App\Models\User;
use App\Services\FilesystemCapacityService;
use App\Services\RestoreOperationalGuard;
use App\Services\RestoreWriterLock;
use App\Services\StoreBackupService;
use App\Services\StoreRestoreService;
use App\Services\SystemBackupService;
use App\Services\SystemRestorePreflightService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Spatie\Permission\Models\Role as SpatieRole;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class FilesystemCapacityServiceTest extends TestCase
{
    protected FilesystemCapacityService $service;
    protected User $superAdmin;
    protected User $storeAdmin;
    protected Store $store;
    /** @var array<int, array{table: string, conditions: array<string, mixed>}> */
    protected array $createdFixtureRows = [];
    protected bool $capturingStoreBackups = false;
    protected bool $storeBackupListenerRegistered = false;
    /** @var array<int|string, bool> */
    protected array $trackedStoreBackupIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new FilesystemCapacityService();
        $this->createdFixtureRows = [];
        $this->capturingStoreBackups = false;
        $this->storeBackupListenerRegistered = false;
        $this->trackedStoreBackupIds = [];

        SpatieRole::findOrCreate(Role::SUPER_ADMIN, 'web');
        SpatieRole::findOrCreate(Role::ADMIN, 'web');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // Resolve or create test users and store
        $existingSuperAdmin = User::whereHas('roles', fn($q) => $q->where('name', Role::SUPER_ADMIN))->first();
        if ($existingSuperAdmin) {
            $this->superAdmin = $existingSuperAdmin;
        } else {
            $this->superAdmin = User::factory()->create();
            $this->createdFixtureRows[] = ['table' => 'users', 'conditions' => ['id' => $this->superAdmin->id]];
        }
        if (!$this->superAdmin->hasRole(Role::SUPER_ADMIN)) {
            $this->superAdmin->assignRole(Role::SUPER_ADMIN);
            $this->createdFixtureRows[] = ['table' => 'model_has_roles', 'conditions' => ['model_id' => $this->superAdmin->id, 'model_type' => User::class]];
        }

        $existingStoreAdmin = User::whereHas('roles', fn($q) => $q->where('name', Role::ADMIN))->first();
        if ($existingStoreAdmin) {
            $this->storeAdmin = $existingStoreAdmin;
        } else {
            $this->storeAdmin = User::factory()->create();
            $this->createdFixtureRows[] = ['table' => 'users', 'conditions' => ['id' => $this->storeAdmin->id]];
        }
        if (!$this->storeAdmin->hasRole(Role::ADMIN)) {
            $this->storeAdmin->assignRole(Role::ADMIN);
            $this->createdFixtureRows[] = ['table' => 'model_has_roles', 'conditions' => ['model_id' => $this->storeAdmin->id, 'model_type' => User::class]];
        }

        $existingStore = Store::first();
        if ($existingStore) {
            $this->store = $existingStore;
        } else {
            $this->store = Store::create([
                'name' => 'Capacity Test Store',
                'tenant_id' => $this->storeAdmin->tenant_id ?? 'tenant_test_' . bin2hex(random_bytes(4)),
                'user_id' => $this->storeAdmin->id,
                'is_default' => 0,
            ]);
            $this->createdFixtureRows[] = ['table' => 'stores', 'conditions' => ['id' => $this->store->id]];
        }

        $this->ensureCanonicalInvariantRow3234();
    }

    private function ensureCanonicalInvariantRow3234(): void
    {
        if (DB::table('stock_movements')->where('id', 3234)->exists()) {
            app(SystemRestorePreflightService::class)->validateProtectedInvariant();
            return;
        }

        $tenantId = 'f58e82d5-2dd0-460a-be33-2a6b8cda9ad1';
        $now = '2026-11-24 16:07:04';

        if (!DB::table('tenants')->where('id', $tenantId)->exists()) {
            DB::table('tenants')->insert([
                'id' => $tenantId,
                'store_id' => 'inv_3234_' . Str::lower(Str::random(4)),
                'data' => '{}',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $this->createdFixtureRows[] = ['table' => 'tenants', 'conditions' => ['id' => $tenantId]];
        }

        if (!DB::table('users')->where('id', 2)->exists()) {
            DB::table('users')->insert([
                'id' => 2,
                'first_name' => 'Invariant',
                'last_name' => 'User',
                'email' => 'invariant-2@stockmate.test',
                'password' => '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
                'tenant_id' => $tenantId,
                'status' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $this->createdFixtureRows[] = ['table' => 'users', 'conditions' => ['id' => 2]];
        }

        if (!DB::table('warehouses')->where('id', 1)->exists()) {
            DB::table('warehouses')->insert([
                'id' => 1,
                'tenant_id' => $tenantId,
                'name' => 'Invariant Warehouse',
                'phone' => '01700000000',
                'country' => 'BD',
                'city' => 'Dhaka',
                'email' => 'inv-wh@stockmate.test',
                'zip_code' => '1200',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $this->createdFixtureRows[] = ['table' => 'warehouses', 'conditions' => ['id' => 1]];
        }

        $baseUnitId = DB::table('base_units')->insertGetId([
            'name' => 'piece_' . Str::random(4),
            'is_default' => 1,
            'tenant_id' => $tenantId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->createdFixtureRows[] = ['table' => 'base_units', 'conditions' => ['id' => $baseUnitId]];

        $unitId = DB::table('units')->insertGetId([
            'name' => 'Piece ' . Str::random(4),
            'short_name' => 'pc',
            'base_unit' => $baseUnitId,
            'tenant_id' => $tenantId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->createdFixtureRows[] = ['table' => 'units', 'conditions' => ['id' => $unitId]];

        $categoryId = DB::table('product_categories')->insertGetId([
            'name' => 'Invariant Cat ' . Str::random(4),
            'tenant_id' => $tenantId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->createdFixtureRows[] = ['table' => 'product_categories', 'conditions' => ['id' => $categoryId]];

        $brandId = DB::table('brands')->insertGetId([
            'name' => 'Invariant Brand ' . Str::random(4),
            'tenant_id' => $tenantId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->createdFixtureRows[] = ['table' => 'brands', 'conditions' => ['id' => $brandId]];

        $code = 'INV-1369-' . Str::upper(Str::random(4));
        $mainProductId = DB::table('main_products')->insertGetId([
            'name' => 'Invariant Main Product',
            'code' => $code,
            'product_unit' => $unitId,
            'product_type' => 1,
            'tenant_id' => $tenantId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->createdFixtureRows[] = ['table' => 'main_products', 'conditions' => ['id' => $mainProductId]];

        if (!DB::table('products')->where('id', 1369)->exists()) {
            DB::table('products')->insert([
                'id' => 1369,
                'main_product_id' => $mainProductId,
                'tenant_id' => $tenantId,
                'name' => 'Invariant Product',
                'code' => $code,
                'product_code' => $code,
                'barcode_symbol' => 1,
                'product_category_id' => $categoryId,
                'brand_id' => $brandId,
                'product_cost' => 8.99,
                'product_price' => 12.00,
                'product_unit' => $unitId,
                'sale_unit' => $unitId,
                'purchase_unit' => $unitId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $this->createdFixtureRows[] = ['table' => 'products', 'conditions' => ['id' => 1369]];
        }

        DB::table('stock_movements')->insert([
            'id' => 3234,
            'tenant_id' => $tenantId,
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
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->createdFixtureRows[] = ['table' => 'stock_movements', 'conditions' => ['id' => 3234]];
    }

    private function registerStoreBackupListener(): void
    {
        if ($this->storeBackupListenerRegistered) {
            return;
        }

        Event::listen('eloquent.created: ' . StoreBackup::class, function (StoreBackup $backup): void {
            if (! $this->capturingStoreBackups || ! $backup->exists || $backup->id === null) {
                return;
            }

            if (isset($this->trackedStoreBackupIds[$backup->id])) {
                return;
            }

            $this->trackedStoreBackupIds[$backup->id] = true;
            $this->createdFixtureRows[] = [
                'table' => 'store_backups',
                'conditions' => ['id' => $backup->id],
            ];
        });

        $this->storeBackupListenerRegistered = true;
    }

    private function trackCreatedStoreBackups(callable $callback): mixed
    {
        $this->registerStoreBackupListener();
        $previousCaptureState = $this->capturingStoreBackups;
        $this->capturingStoreBackups = true;

        try {
            return $callback();
        } finally {
            $this->capturingStoreBackups = $previousCaptureState;
        }
    }

    protected function tearDown(): void
    {
        try {
            $this->capturingStoreBackups = false;
            $this->service->setInspectorDriver(null);
            foreach (array_reverse($this->createdFixtureRows) as $entry) {
                DB::table($entry['table'])->where($entry['conditions'])->delete();
            }
        } finally {
            $this->createdFixtureRows = [];
            $this->trackedStoreBackupIds = [];
            $this->storeBackupListenerRegistered = false;
            parent::tearDown();
        }
    }

    // ==========================================
    // 1. Same Filesystem Inspection
    // ==========================================
    public function test_storage_and_public_uploads_on_same_filesystem(): void
    {
        $storagePath = storage_path('app');
        $uploadsPath = public_path('uploads');

        File::ensureDirectoryExists($storagePath);
        File::ensureDirectoryExists($uploadsPath);

        $inspectionS = $this->service->inspectPath($storagePath);
        $inspectionU = $this->service->inspectPath($uploadsPath);

        $this->assertNotEmpty($inspectionS['device_id']);
        $this->assertNotEmpty($inspectionU['device_id']);
        $this->assertGreaterThan(0, $inspectionS['total_bytes']);
        $this->assertGreaterThan(0, $inspectionU['total_bytes']);

        // In standard local Docker container, both paths reside on the same filesystem volume
        $res = $this->service->validateDestinations([
            ['id' => 'storage', 'path' => $storagePath, 'required_bytes' => 1048576, 'required_inodes' => 10],
            ['id' => 'uploads', 'path' => $uploadsPath, 'required_bytes' => 1048576, 'required_inodes' => 10],
        ]);

        $this->assertTrue($res['valid']);
        $this->assertEquals(1, $res['device_count']);
        $this->assertTrue($res['same_device']);
    }

    // ==========================================
    // 2. Dual-Device Independent Validation (Test Seam)
    // ==========================================
    public function test_two_destinations_on_different_filesystem_devices(): void
    {
        // Simulate storage/ on dev_101 and public/uploads on dev_102 via injectable test seam
        $this->service->setInspectorDriver(function (string $canonicalPath) {
            if (str_contains($canonicalPath, 'public/uploads')) {
                return [
                    'device_id' => 'dev_102_uploads',
                    'total_bytes' => 107374182400, // 100 GB
                    'available_bytes' => 53687091200, // 50 GB
                    'inodes_supported' => true,
                    'total_inodes' => 5000000,
                    'available_inodes' => 4500000,
                    'available_inodes_percentage' => 90.0,
                    'readable' => true,
                    'accessible' => true,
                ];
            }
            return [
                'device_id' => 'dev_101_storage',
                'total_bytes' => 214748364800, // 200 GB
                'available_bytes' => 107374182400, // 100 GB
                'inodes_supported' => true,
                'total_inodes' => 10000000,
                'available_inodes' => 9000000,
                'available_inodes_percentage' => 90.0,
                'readable' => true,
                'accessible' => true,
            ];
        });

        $res = $this->service->validateDestinations([
            ['id' => 'private_storage', 'path' => storage_path('app/backups'), 'required_bytes' => 10485760, 'required_inodes' => 50],
            ['id' => 'public_uploads', 'path' => public_path('uploads'), 'required_bytes' => 20971520, 'required_inodes' => 100],
        ]);

        $this->assertTrue($res['valid']);
        $this->assertEquals(2, $res['device_count']);
        $this->assertFalse($res['same_device']);
        $this->assertArrayHasKey('dev_101_storage', $res['devices']);
        $this->assertArrayHasKey('dev_102_uploads', $res['devices']);
    }

    // ==========================================
    // 3. Insufficient Private Storage Capacity Rejection
    // ==========================================
    public function test_insufficient_private_storage_capacity(): void
    {
        $this->service->setInspectorDriver(function (string $canonicalPath) {
            if (str_contains($canonicalPath, 'public/uploads')) {
                return [
                    'device_id' => 'dev_102_uploads',
                    'available_bytes' => 53687091200, // 50 GB available
                    'accessible' => true,
                    'inodes_supported' => true,
                    'available_inodes' => 500000,
                ];
            }
            return [
                'device_id' => 'dev_101_storage',
                'available_bytes' => 1048576, // Only 1 MB available!
                'accessible' => true,
                'inodes_supported' => true,
                'available_inodes' => 500000,
            ];
        });

        $res = $this->service->validateDestinations([
            ['id' => 'private_storage', 'path' => storage_path('app/backups'), 'required_bytes' => 104857600], // 100 MB required
            ['id' => 'public_uploads', 'path' => public_path('uploads'), 'required_bytes' => 1048576],
        ]);

        $this->assertFalse($res['valid']);
        $this->assertNotEmpty($res['failures']);
        $this->assertStringContainsString("Insufficient storage capacity on device 'dev_101_storage'", $res['failures'][0]);
    }

    // ==========================================
    // 4. Insufficient Public Upload Capacity Rejection
    // ==========================================
    public function test_insufficient_public_upload_capacity(): void
    {
        $this->service->setInspectorDriver(function (string $canonicalPath) {
            if (str_contains($canonicalPath, 'public/uploads')) {
                return [
                    'device_id' => 'dev_102_uploads',
                    'available_bytes' => 2097152, // Only 2 MB available
                    'accessible' => true,
                    'inodes_supported' => true,
                    'available_inodes' => 500000,
                ];
            }
            return [
                'device_id' => 'dev_101_storage',
                'available_bytes' => 107374182400, // 100 GB available
                'accessible' => true,
                'inodes_supported' => true,
                'available_inodes' => 500000,
            ];
        });

        $res = $this->service->validateDestinations([
            ['id' => 'private_storage', 'path' => storage_path('app/backups'), 'required_bytes' => 10485760],
            ['id' => 'public_uploads', 'path' => public_path('uploads'), 'required_bytes' => 524288000], // 500 MB required
        ]);

        $this->assertFalse($res['valid']);
        $this->assertStringContainsString("Insufficient storage capacity on device 'dev_102_uploads'", $res['failures'][0]);
    }

    // ==========================================
    // 5. Insufficient Inode Availability Rejection
    // ==========================================
    public function test_insufficient_inode_availability(): void
    {
        $this->service->setInspectorDriver(function () {
            return [
                'device_id' => 'dev_low_inodes',
                'available_bytes' => 107374182400, // 100 GB free (plenty)
                'inodes_supported' => true,
                'available_inodes' => 10, // Only 10 free inodes!
                'total_inodes' => 1000000,
                'accessible' => true,
            ];
        });

        $res = $this->service->validateDestinations([
            ['id' => 'private_storage', 'path' => storage_path('app'), 'required_bytes' => 1024, 'required_inodes' => 50],
        ], 1024, 100); // 100 reserve -> requires 150 inodes total

        $this->assertFalse($res['valid']);
        $this->assertStringContainsString("Insufficient inode availability on device 'dev_low_inodes'", $res['failures'][0]);
    }

    // ==========================================
    // 6. Unsupported Inode Reporting (Graceful Fallback)
    // ==========================================
    public function test_unsupported_inode_reporting(): void
    {
        $this->service->setInspectorDriver(function () {
            return [
                'device_id' => 'dev_non_inode_fs',
                'available_bytes' => 107374182400,
                'total_bytes' => 214748364800,
                'inodes_supported' => false, // Non-inode filesystem (e.g. FAT, cloud mount)
                'total_inodes' => null,
                'available_inodes' => null,
                'available_inodes_percentage' => null,
                'accessible' => true,
            ];
        });

        $res = $this->service->validateDestinations([
            ['id' => 'private_storage', 'path' => storage_path('app'), 'required_bytes' => 1048576, 'required_inodes' => 500],
        ]);

        // Must succeed without fabricating inode values
        $this->assertTrue($res['valid']);
        $this->assertFalse($res['devices']['dev_non_inode_fs']['inodes_supported']);
        $this->assertNull($res['devices']['dev_non_inode_fs']['available_inodes']);
    }

    // ==========================================
    // 7. Missing Destination Directory Safely Resolves Ancestor
    // ==========================================
    public function test_missing_destination_directory(): void
    {
        $missingPath = storage_path('app/private/non_existent_capacity_test_' . bin2hex(random_bytes(4)) . '/nested/dir');
        $this->assertFalse(file_exists($missingPath));

        $inspection = $this->service->inspectPath($missingPath);

        $this->assertNotEmpty($inspection['nearest_existing']);
        $this->assertTrue(file_exists($inspection['nearest_existing']));
        $this->assertGreaterThan(0, $inspection['available_bytes']);
    }

    // ==========================================
    // 8. Unreadable or Inaccessible Destination Rejection
    // ==========================================
    public function test_unreadable_or_inaccessible_destination(): void
    {
        $this->service->setInspectorDriver(function () {
            return [
                'device_id' => 'dev_locked',
                'available_bytes' => 107374182400,
                'accessible' => false, // Permission denied
            ];
        });

        $res = $this->service->validateDestinations([
            ['id' => 'locked_dir', 'path' => '/root/secret', 'required_bytes' => 1024, 'required_inodes' => 1],
        ]);

        $this->assertFalse($res['valid']);
        $this->assertStringContainsString("is inaccessible or permission denied", $res['failures'][0]);
    }

    // ==========================================
    // 9. Filesystem Inspection Failure Handling (Fail Closed)
    // ==========================================
    public function test_filesystem_inspection_failure(): void
    {
        $this->service->setInspectorDriver(function () {
            throw new RuntimeException("Hardware storage controller offline (I/O error).");
        });

        $res = $this->service->validateDestinations([
            ['id' => 'bad_fs', 'path' => storage_path('app'), 'required_bytes' => 1024, 'required_inodes' => 1],
        ]);

        $this->assertFalse($res['valid']);
        $this->assertStringContainsString("Hardware storage controller offline", $res['failures'][0]);
    }

    // ==========================================
    // 10. Symlink Escape Attempts Protection
    // ==========================================
    public function test_symlink_escape_attempts(): void
    {
        $this->expectException(PathSecurityException::class);
        $this->expectExceptionMessage("Insecure path traversal detected");

        $this->service->inspectPath(storage_path('app/../../etc/passwd'));
    }

    // ==========================================
    // 11. Duplicate Device Detection and Capacity Accounting
    // ==========================================
    public function test_duplicate_device_detection_and_capacity_accounting(): void
    {
        $this->service->setInspectorDriver(function () {
            return [
                'device_id' => 'dev_shared_partition',
                'available_bytes' => 70000000, // ~70 MB available
                'inodes_supported' => true,
                'available_inodes' => 1000,
                'accessible' => true,
            ];
        });

        // 3 destinations sharing dev_shared_partition:
        // Dest A: 20MB, Dest B: 25MB, Dest C: 20MB -> Sum = 65MB.
        // With 50MB reserve -> 115MB required total.
        // 70MB available < 115MB required -> MUST fail due to proper aggregation (preventing double-counting).
        $res = $this->service->validateDestinations([
            ['id' => 'dest_a', 'path' => storage_path('app/a'), 'required_bytes' => 20971520],
            ['id' => 'dest_b', 'path' => storage_path('app/b'), 'required_bytes' => 26214400],
            ['id' => 'dest_c', 'path' => storage_path('app/c'), 'required_bytes' => 20971520],
        ], 52428800, 100);

        $this->assertFalse($res['valid']);
        $this->assertEquals(1, $res['device_count']);
        $this->assertStringContainsString("Insufficient storage capacity on device 'dev_shared_partition'", $res['failures'][0]);
    }

    // ==========================================
    // 12. Backup Preflight Rejection on Insufficient Capacity
    // ==========================================
    public function test_backup_preflight_rejection(): void
    {
        $failingCapacityService = new FilesystemCapacityService();
        $failingCapacityService->setInspectorDriver(function () {
            return [
                'device_id' => 'dev_backup_full',
                'available_bytes' => 1024, // 1 KB
                'accessible' => true,
                'inodes_supported' => true,
                'available_inodes' => 1000,
            ];
        });

        $backupService = new SystemBackupService(null, $failingCapacityService);

        $this->expectException(FilesystemCapacityException::class);
        $this->expectExceptionMessage("Filesystem capacity preflight check failed");

        $backupService->createBackup($this->superAdmin);
    }

    // ==========================================
    // 13. Restore Preflight Rejection on Insufficient Capacity
    // ==========================================
    public function test_restore_preflight_rejection(): void
    {
        // First create a real test backup using valid service
        $encryptionKey = str_repeat('k', 32);
        $backupService = new SystemBackupService();
        $backup = $backupService->createBackup($this->superAdmin, $encryptionKey);
        $this->createdFixtureRows[] = ['table' => 'system_backups', 'conditions' => ['id' => $backup->id]];

        // Preflight service injected with out-of-capacity inspector and clean recovery double
        $cleanRecoveryService = new class extends \App\Services\SystemRestoreCrashRecoveryService {
            public function detectUnresolvedRestores(?string $hmacSecret = null): array {
                return [];
            }
        };

        $failingCapacityService = new FilesystemCapacityService();
        $failingCapacityService->setInspectorDriver(function () {
            return [
                'device_id' => 'dev_restore_full',
                'available_bytes' => 1048576, // 1 MB
                'accessible' => true,
                'inodes_supported' => true,
                'available_inodes' => 10, // 10 inodes
            ];
        });

        $preflightService = new SystemRestorePreflightService($backupService, $cleanRecoveryService, $failingCapacityService);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("Insufficient free disk space for recovery snapshot");

        try {
            $preflightService->runPreflight($backup, $encryptionKey);
        } finally {
            // Cleanup backup file and test record
            $filePath = storage_path('app/' . $backup->file_path);
            if (File::exists($filePath)) {
                File::delete($filePath);
            }
            $backup->delete();
        }
    }

    // ==========================================
    // 14. Store Backup Preflight Rejection on Insufficient Capacity
    // ==========================================
    public function test_store_backup_preflight_rejection(): void
    {
        $failingCapacityService = new FilesystemCapacityService();
        $failingCapacityService->setInspectorDriver(function () {
            return [
                'device_id' => 'dev_store_full',
                'available_bytes' => 2048, // 2 KB
                'accessible' => true,
                'inodes_supported' => true,
                'available_inodes' => 100,
            ];
        });

        $storeBackupService = new StoreBackupService(null, null, $failingCapacityService);

        $this->expectException(FilesystemCapacityException::class);
        $this->expectExceptionMessage("Filesystem capacity preflight check failed");

        $this->trackCreatedStoreBackups(
            fn () => $storeBackupService->createBackup($this->store, $this->storeAdmin)
        );
    }

    // ==========================================
    // 15. Store Restore Preflight Rejection on Insufficient Capacity
    // ==========================================
    public function test_store_restore_preflight_rejection(): void
    {
        // 1. Generate valid store backup archive
        $storeBackupService = new StoreBackupService();
        $backup = $this->trackCreatedStoreBackups(
            fn () => $storeBackupService->createBackup($this->store, $this->storeAdmin)
        );
        $disk = Storage::disk(config('filesystems.protected', 'local_protected'));
        $zipPath = $disk->path($backup->file_path);

        // 2. Prepare store restore service with failing capacity inspector
        $failingCapacityService = new FilesystemCapacityService();
        $failingCapacityService->setInspectorDriver(function () {
            return [
                'device_id' => 'dev_store_restore_full',
                'available_bytes' => 512, // 512 bytes
                'accessible' => true,
                'inodes_supported' => true,
                'available_inodes' => 5,
            ];
        });

        $storeRestoreService = new StoreRestoreService($storeBackupService, null, null, $failingCapacityService);

        $this->expectException(FilesystemCapacityException::class);
        $this->expectExceptionMessage("Filesystem capacity preflight check failed");

        try {
            $storeRestoreService->dryRun($zipPath, $this->store, $this->storeAdmin);
        } finally {
            if (File::exists($zipPath)) {
                File::delete($zipPath);
            }
        }
    }

    // ==========================================
    // 16. Existing Workflows Remain Fully Functional
    // ==========================================
    public function test_existing_backup_and_restore_workflows_remain_functional(): void
    {
        // Test genuine store backup creation with real native capacity service
        $storeBackupService = new StoreBackupService();
        $backup = $this->trackCreatedStoreBackups(
            fn () => $storeBackupService->createBackup($this->store, $this->storeAdmin, 'Native capacity verification backup')
        );

        $this->assertNotNull($backup);
        $this->assertContains($backup->status, [StoreBackup::STATUS_COMPLETED, StoreBackup::STATUS_VERIFIED]);

        $disk = Storage::disk(config('filesystems.protected', 'local_protected'));
        $zipPath = $disk->path($backup->file_path);
        $this->assertTrue(File::exists($zipPath));

        // Test genuine dry-run restore with structured filesystem_capacity included in result
        $storeRestoreService = new StoreRestoreService($storeBackupService);
        $dryRun = $storeRestoreService->dryRun($zipPath, $this->store, $this->storeAdmin);

        $this->assertTrue($dryRun['can_restore']);
        $this->assertArrayHasKey('filesystem_capacity', $dryRun);
        $this->assertTrue($dryRun['filesystem_capacity']['valid']);
        $this->assertNotEmpty($dryRun['filesystem_capacity']['destinations']);

        // Clean up
        if (File::exists($zipPath)) {
            File::delete($zipPath);
        }
    }

    // ==========================================
    // 17. Operational Quiescence and Shared Locking Intact
    // ==========================================
    public function test_operational_quiescence_and_shared_locking_remain_intact(): void
    {
        $lockPath = storage_path('app/private/locks/test_capacity_quiescence.lock');
        $lock = new RestoreWriterLock($lockPath);

        $guard = new RestoreOperationalGuard(
            $lock,
            storage_path('app/private/test_capacity_state'),
            storage_path('app/private/test_capacity_down')
        );

        $storeBackupService = new StoreBackupService($lock, $guard);

        // Put guard into active quiescing
        $guard->transitionTo(RestoreOperationalGuard::STATE_ACTIVE, 'uid_test');
        $guard->transitionTo(RestoreOperationalGuard::STATE_QUIESCING, 'uid_test');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("Operational quiescence active");

        try {
            $this->trackCreatedStoreBackups(
                fn () => $storeBackupService->createBackup($this->store, $this->storeAdmin)
            );
        } finally {
            $guard->resetToIdleForce();
            if (File::exists($lockPath)) {
                File::delete($lockPath);
            }
            File::deleteDirectory(storage_path('app/private/test_capacity_state'));
        }
    }

    // ==========================================
    // 18. No Mutation of Business Data During Preflight
    // ==========================================
    public function test_no_mutation_of_business_data_during_preflight(): void
    {
        $preflightService = app(SystemRestorePreflightService::class);
        $invariantBefore = $preflightService->validateProtectedInvariant();

        $this->assertTrue($invariantBefore['valid']);
        $this->assertSame(SystemRestorePreflightService::INVARIANT_3234_SHA256, $invariantBefore['canonical_hash']);

        // Run filesystem capacity inspections
        $this->service->validateDestinations([
            ['id' => 'storage', 'path' => storage_path('app'), 'required_bytes' => 1048576, 'required_inodes' => 10],
            ['id' => 'uploads', 'path' => public_path('uploads'), 'required_bytes' => 1048576, 'required_inodes' => 10],
        ]);

        $invariantAfter = $preflightService->validateProtectedInvariant();
        $this->assertTrue($invariantAfter['valid']);
        $this->assertSame($invariantBefore['canonical_hash'], $invariantAfter['canonical_hash']);
    }
}
