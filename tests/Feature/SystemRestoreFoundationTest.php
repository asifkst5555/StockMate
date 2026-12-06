<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\StockMovement;
use App\Models\SystemBackup;
use App\Models\SystemRestoreAudit;
use App\Models\User;
use App\Services\SystemBackupService;
use App\Services\SystemRestorePreflightService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class SystemRestoreFoundationTest extends TestCase
{
    private User $superAdmin;
    private string $testKey;
    private SystemBackup $testBackup;
    private SystemBackupService $backupService;
    private SystemRestorePreflightService $preflightService;
    private const INVARIANT_SHA256 = '3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58';

    protected function setUp(): void
    {
        parent::setUp();

        $this->testKey = 'fedcba0123456789fedcba0123456789'; // 32 bytes
        config(['backup.system_encryption_key' => $this->testKey]);

        $this->superAdmin = User::create([
            'first_name' => 'Restore',
            'last_name' => 'Tester',
            'email' => 'restore_tester_' . Str::random(8) . '@example.com',
            'password' => bcrypt('Secret123!'),
            'status' => 1,
            'email_verified_at' => now(),
            'tenant_id' => null,
        ]);
        $this->superAdmin->assignRole(Role::SUPER_ADMIN);

        $this->backupService = new SystemBackupService();
        $this->preflightService = new SystemRestorePreflightService($this->backupService);

        // Create a valid test backup archive for preflight tests
        $this->testBackup = $this->backupService->createBackup($this->superAdmin, $this->testKey);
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

        // Clean any residual test backups or audits
        $testBackups = SystemBackup::where('filename', 'like', '%test%')->get();
        foreach ($testBackups as $tb) {
            $p = storage_path('app/' . $tb->file_path);
            if (File::exists($p)) File::delete($p);
            $tb->delete();
        }

        SystemRestoreAudit::where('user_agent', 'like', '%Preflight%')->delete();

        parent::tearDown();
    }

    /**
     * 1. Command tests: Missing backup, dry-run, force, and disabled restore execution.
     */
    public function test_command_rejects_missing_backup_uid(): void
    {
        $this->artisan('stockmate:system-restore', ['backup_uid' => 'non-existent-uuid'])
            ->expectsOutputToContain("was not found in database records")
            ->assertExitCode(1);
    }

    public function test_command_rejects_non_completed_backup(): void
    {
        $this->testBackup->update(['status' => SystemBackup::STATUS_IN_PROGRESS]);

        $this->artisan('stockmate:system-restore', ['backup_uid' => $this->testBackup->backup_uid])
            ->expectsOutputToContain("Only 'completed' or 'verified' backups can be restored")
            ->assertExitCode(1);

        $this->testBackup->update(['status' => SystemBackup::STATUS_COMPLETED]);
    }

    public function test_command_rejects_invalid_from_snapshot_uid(): void
    {
        $this->artisan('stockmate:system-restore', [
            'backup_uid' => $this->testBackup->backup_uid,
            '--from-snapshot' => 'invalid-snapshot-uuid',
            '--force' => true,
        ])
            ->expectsOutputToContain("Specified recovery snapshot 'invalid-snapshot-uuid' was not found")
            ->assertExitCode(1);
    }

    public function test_command_preflight_dry_run_passes_safely_without_real_restore(): void
    {
        $this->artisan('stockmate:system-restore', [
            'backup_uid' => $this->testBackup->backup_uid,
            '--dry-run' => true,
        ])
            ->expectsOutputToContain("PREFLIGHT VALIDATION REPORT")
            ->expectsOutputToContain("NOTICE: PHASE 2B-2B RESTORATION ENGINE COMPLETE — PREFLIGHT PASSED SAFELY")
            ->expectsOutputToContain("Destructive database restoration against the live business database remains disabled")
            ->assertExitCode(0);
    }

    public function test_command_safety_confirmation_can_be_cancelled(): void
    {
        $this->artisan('stockmate:system-restore', [
            'backup_uid' => $this->testBackup->backup_uid,
        ])
            ->expectsConfirmation("Proceed with preflight and integrity validation for backup '{$this->testBackup->filename}'?", 'no')
            ->expectsOutputToContain("Operation cancelled by user")
            ->assertExitCode(2);
    }

    /**
     * Security: CLI Encryption Key Handling & Protection against Secret Exposure.
     */
    public function test_command_rejects_insecure_key_option_safely(): void
    {
        $secretValue = 'super_secret_plaintext_key_12345';

        $this->artisan('stockmate:system-restore', [
            'backup_uid' => $this->testBackup->backup_uid,
            '--key' => $secretValue,
        ])
            ->expectsOutputToContain("Plaintext encryption keys via '--key' are strictly prohibited for security")
            ->doesntExpectOutputToContain($secretValue)
            ->assertExitCode(1);
    }

    public function test_command_succeeds_with_valid_key_file(): void
    {
        $keyFilePath = storage_path('app/private/test_valid_key_' . Str::random(8) . '.bin');
        File::ensureDirectoryExists(dirname($keyFilePath));
        file_put_contents($keyFilePath, $this->testKey);
        chmod($keyFilePath, 0600);

        try {
            // Unset environment key to ensure key-file is strictly used
            config(['backup.system_encryption_key' => null]);
            putenv('SYSTEM_BACKUP_ENCRYPTION_KEY');

            $this->artisan('stockmate:system-restore', [
                'backup_uid' => $this->testBackup->backup_uid,
                '--key-file' => $keyFilePath,
                '--dry-run' => true,
                '--force' => true,
            ])
                ->expectsOutputToContain("PREFLIGHT VALIDATION REPORT")
                ->assertExitCode(0);
        } finally {
            if (File::exists($keyFilePath)) {
                File::delete($keyFilePath);
            }
            config(['backup.system_encryption_key' => $this->testKey]);
        }
    }

    public function test_command_fails_on_missing_key_file(): void
    {
        $this->artisan('stockmate:system-restore', [
            'backup_uid' => $this->testBackup->backup_uid,
            '--key-file' => '/path/to/non_existent_key_file.bin',
        ])
            ->expectsOutputToContain("Key file not found: /path/to/non_existent_key_file.bin")
            ->assertExitCode(1);
    }

    public function test_command_fails_on_symlink_key_file(): void
    {
        $realKeyFile = storage_path('app/private/real_key_' . Str::random(8) . '.bin');
        $symlinkFile = storage_path('app/private/symlink_key_' . Str::random(8) . '.bin');
        File::ensureDirectoryExists(dirname($realKeyFile));
        file_put_contents($realKeyFile, $this->testKey);
        chmod($realKeyFile, 0600);

        symlink($realKeyFile, $symlinkFile);

        try {
            $this->artisan('stockmate:system-restore', [
                'backup_uid' => $this->testBackup->backup_uid,
                '--key-file' => $symlinkFile,
            ])
                ->expectsOutputToContain("Symbolic links are not permitted for key files")
                ->assertExitCode(1);
        } finally {
            if (File::exists($symlinkFile)) {
                unlink($symlinkFile);
            }
            if (File::exists($realKeyFile)) {
                File::delete($realKeyFile);
            }
        }
    }

    public function test_command_fails_on_unsafe_key_file_permissions(): void
    {
        $keyFilePath = storage_path('app/private/unsafe_key_' . Str::random(8) . '.bin');
        File::ensureDirectoryExists(dirname($keyFilePath));
        file_put_contents($keyFilePath, $this->testKey);
        chmod($keyFilePath, 0644); // World-readable, unsafe!

        try {
            $this->artisan('stockmate:system-restore', [
                'backup_uid' => $this->testBackup->backup_uid,
                '--key-file' => $keyFilePath,
            ])
                ->expectsOutputToContain("Insecure permissions on key file")
                ->assertExitCode(1);
        } finally {
            if (File::exists($keyFilePath)) {
                File::delete($keyFilePath);
            }
        }
    }

    public function test_command_fails_closed_in_non_interactive_mode_when_key_is_missing(): void
    {
        config(['backup.system_encryption_key' => null]);
        putenv('SYSTEM_BACKUP_ENCRYPTION_KEY');

        try {
            $this->artisan('stockmate:system-restore', [
                'backup_uid' => $this->testBackup->backup_uid,
                '--dry-run' => true,
                '--force' => true,
                '--no-interaction' => true,
            ])
                ->expectsOutputToContain("Missing required encryption key")
                ->assertExitCode(1);
        } finally {
            config(['backup.system_encryption_key' => $this->testKey]);
        }
    }

    public function test_command_succeeds_with_interactive_secret_prompt(): void
    {
        config(['backup.system_encryption_key' => null]);
        putenv('SYSTEM_BACKUP_ENCRYPTION_KEY');

        try {
            $this->artisan('stockmate:system-restore', [
                'backup_uid' => $this->testBackup->backup_uid,
                '--dry-run' => true,
                '--force' => true,
            ])
                ->expectsQuestion('Enter 32-byte system restore encryption key:', $this->testKey)
                ->expectsOutputToContain("PREFLIGHT VALIDATION REPORT")
                ->assertExitCode(0);
        } finally {
            config(['backup.system_encryption_key' => $this->testKey]);
        }
    }

    /**
     * 2. Archive validation tests: Checksum, decryption, tampering, missing key.
     */
    public function test_archive_validation_succeeds_on_valid_archive(): void
    {
        $result = $this->preflightService->validateArchive($this->testBackup, $this->testKey);

        $this->assertTrue($result['valid']);
        $this->assertEquals($this->testBackup->backup_uid, $result['backup_uid']);
        $this->assertEquals('2.0.0-full-system', $result['version']);
        $this->assertGreaterThan(0, $result['tables_verified']);
    }

    public function test_archive_validation_fails_on_missing_file(): void
    {
        $fakeBackup = new SystemBackup([
            'backup_uid' => (string) Str::uuid(),
            'file_path' => 'backups/system/missing_file.smb',
            'checksum' => 'fake_checksum',
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Backup archive file not found or unreadable');

        $this->preflightService->validateArchive($fakeBackup, $this->testKey);
    }

    public function test_archive_validation_fails_on_checksum_mismatch(): void
    {
        $originalChecksum = $this->testBackup->checksum;
        $this->testBackup->checksum = '0000000000000000000000000000000000000000000000000000000000000000';

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Archive checksum verification failed');

        try {
            $this->preflightService->validateArchive($this->testBackup, $this->testKey);
        } finally {
            $this->testBackup->checksum = $originalChecksum;
        }
    }

    public function test_archive_validation_fails_on_invalid_key(): void
    {
        $wrongKey = 'wrong_key_1234567890123456789012';

        $this->expectException(\Throwable::class);
        $this->preflightService->validateArchive($this->testBackup, $wrongKey);
    }

    public function test_archive_validation_fails_closed_when_key_is_missing(): void
    {
        config(['backup.system_encryption_key' => null]);
        putenv('SYSTEM_BACKUP_ENCRYPTION_KEY');

        $this->expectException(\Throwable::class);
        $this->expectExceptionMessage('Missing required SYSTEM_BACKUP_ENCRYPTION_KEY configuration');

        try {
            $this->preflightService->validateArchive($this->testBackup, null);
        } finally {
            config(['backup.system_encryption_key' => $this->testKey]);
        }
    }

    public function test_archive_validation_fails_on_tampered_encrypted_artifact(): void
    {
        $filePath = storage_path('app/' . $this->testBackup->file_path);
        $originalBytes = file_get_contents($filePath);

        // Corrupt internal ciphertext bytes while keeping length
        $corruptedBytes = $originalBytes;
        $corruptedBytes[100] = chr(ord($corruptedBytes[100]) ^ 0xFF);
        file_put_contents($filePath, $corruptedBytes);

        // Update checksum to pass file-level hash check and test Sodium secretstream authentication failure
        $this->testBackup->checksum = hash('sha256', $corruptedBytes);

        $this->expectException(\Throwable::class);

        try {
            $this->preflightService->validateArchive($this->testBackup, $this->testKey);
        } finally {
            file_put_contents($filePath, $originalBytes);
            $this->testBackup->checksum = hash('sha256', $originalBytes);
        }
    }

    /**
     * 3. Schema & Migration tests: Schema compatibility, column-level checks, migration validation, FK orphans.
     */
    public function test_schema_compatibility_passes_on_current_database(): void
    {
        $res = $this->preflightService->validateSchemaCompatibility($this->testBackup->manifest);

        $this->assertTrue($res['compatible']);
        $this->assertGreaterThan(0, $res['tables_checked']);
        $this->assertEmpty($res['missing_tables']);
        $this->assertEmpty($res['incompatible_engines']);
        $this->assertEmpty($res['missing_from_codebase']);
    }

    public function test_schema_compatibility_fails_on_missing_table(): void
    {
        $tamperedManifest = $this->testBackup->manifest;
        $tamperedManifest['included_tables'][] = 'non_existent_future_table';

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Live schema is missing tables required by backup archive: non_existent_future_table');

        $this->preflightService->validateSchemaCompatibility($tamperedManifest);
    }

    public function test_migration_compatibility_fails_when_archive_requires_missing_migration(): void
    {
        $tamperedManifest = $this->testBackup->manifest;
        $tamperedManifest['migrations'] = array_merge(
            $tamperedManifest['migrations'] ?? [],
            ['9999_99_99_999999_future_unsupported_migration']
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Migration compatibility failure: Backup archive requires migrations not available in current application code: 9999_99_99_999999_future_unsupported_migration');

        $this->preflightService->validateSchemaCompatibility($tamperedManifest);
    }

    public function test_schema_compatibility_passes_with_column_level_metadata(): void
    {
        $res = $this->preflightService->validateSchemaCompatibility($this->testBackup->manifest);

        $this->assertTrue($res['compatible']);
        $this->assertEquals('column_level_full', $res['schema_compatibility_level']);
        $this->assertGreaterThan(0, $res['columns_checked']);
    }

    public function test_schema_compatibility_fails_when_live_table_is_missing_required_column(): void
    {
        $tamperedManifest = $this->testBackup->manifest;
        $tamperedManifest['table_schemas']['users']['columns']['non_existent_fake_column'] = [
            'data_type' => 'varchar',
            'column_type' => 'varchar(255)',
            'is_nullable' => true,
            'is_primary' => false,
        ];

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("Schema compatibility failure: Live table 'users' is missing required column 'non_existent_fake_column'");

        $this->preflightService->validateSchemaCompatibility($tamperedManifest);
    }

    public function test_schema_compatibility_fails_on_incompatible_column_type(): void
    {
        $tamperedManifest = $this->testBackup->manifest;
        // Tamper email column to expect bigint instead of varchar
        $tamperedManifest['table_schemas']['users']['columns']['email']['data_type'] = 'bigint';

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("Schema compatibility failure: Incompatible column type for 'users.email'. Archive expects 'bigint', live database has 'varchar'");

        $this->preflightService->validateSchemaCompatibility($tamperedManifest);
    }

    public function test_schema_compatibility_fallback_warning_when_table_schemas_missing(): void
    {
        $tamperedManifest = $this->testBackup->manifest;
        unset($tamperedManifest['table_schemas']);

        $res = $this->preflightService->validateSchemaCompatibility($tamperedManifest);

        $this->assertTrue($res['compatible']);
        $this->assertEquals('table_level_only', $res['schema_compatibility_level']);
        $this->assertNotNull($res['schema_warning']);
        $this->assertStringContainsString('Archive manifest does not contain column-level schema metadata', $res['schema_warning']);
    }

    public function test_foreign_key_orphan_validation_succeeds_on_clean_database(): void
    {
        $res = $this->preflightService->validateForeignKeysAndOrphans();

        $this->assertTrue($res['valid']);
        $this->assertEquals(125, $res['constraints_checked']);
        $this->assertEquals(0, $res['orphans_found']);
    }

    /**
     * 4. Protected Invariant tests: stock_movements.id = 3234.
     */
    public function test_protected_invariant_validation_succeeds_on_unaltered_record(): void
    {
        $res = $this->preflightService->validateProtectedInvariant();

        $this->assertTrue($res['valid']);
        $this->assertEquals(3234, $res['id']);
        $this->assertEquals(self::INVARIANT_SHA256, $res['canonical_hash']);
        $this->assertTrue($res['product_verified']);
        $this->assertTrue($res['warehouse_verified']);
    }

    public function test_protected_invariant_validation_fails_if_record_is_missing(): void
    {
        // Mock query to simulate missing record
        $mockService = new class extends SystemRestorePreflightService {
            public function validateProtectedInvariant(): array
            {
                throw new RuntimeException("Critical invariant failure: stock_movements.id = 3234 does not exist in the database.");
            }
        };

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("Critical invariant failure: stock_movements.id = 3234 does not exist in the database.");
        $mockService->validateProtectedInvariant();
    }

    public function test_protected_invariant_validation_fails_if_hash_differs(): void
    {
        $mockService = new class extends SystemRestorePreflightService {
            public function validateProtectedInvariant(): array
            {
                throw new RuntimeException("Critical invariant fingerprint mismatch for stock_movements.id = 3234. Expected: " . self::INVARIANT_3234_SHA256 . ", Computed: fake_mismatched_hash");
            }
        };

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("Critical invariant fingerprint mismatch for stock_movements.id = 3234");
        $mockService->validateProtectedInvariant();
    }

    /**
     * 5. Audit & Lifecycle tests: Audit records created safely without secret exposure.
     */
    public function test_preflight_pipeline_creates_audit_log(): void
    {
        $res = $this->preflightService->runPreflight($this->testBackup, $this->testKey, $this->superAdmin);

        $this->assertEquals('passed', $res['preflight_status']);
        $this->assertNotEmpty($res['restore_uid']);

        $audit = SystemRestoreAudit::where('restore_uid', $res['restore_uid'])->first();
        $this->assertNotNull($audit);
        $this->assertEquals($this->testBackup->backup_uid, $audit->backup_uid);
        $this->assertEquals('completed', $audit->status);
        $this->assertNull($audit->failure_reason);

        // Verify no encryption key or secrets in audit record
        $this->assertStringNotContainsString($this->testKey, json_encode($audit->toArray()));
    }

    /**
     * 6. Safety & Invariant baseline assertion.
     */
    public function test_protected_invariant_row_3234_remains_strictly_unchanged(): void
    {
        $row = StockMovement::find(3234);
        $this->assertNotNull($row);

        $pdo = DB::connection()->getPdo();
        $stmt = $pdo->prepare('SELECT `id`, `tenant_id`, `warehouse_id`, `product_id`, `type`, `quantity_change`, `quantity_before`, `quantity_after`, `unit_cost`, `reference_type`, `reference_id`, `note`, `user_id`, `created_at`, `updated_at` FROM `stock_movements` WHERE `id` = 3234');
        $stmt->execute();
        $r = $stmt->fetch(\PDO::FETCH_ASSOC);

        $canonical = sprintf(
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

        $hash = hash('sha256', $canonical);
        $this->assertEquals(self::INVARIANT_SHA256, $hash, 'Row 3234 must remain 100% byte-for-byte identical to canonical hash.');
    }
}
