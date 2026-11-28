<?php

namespace Tests\Unit;

use App\Models\SystemBackup;
use App\Services\BackupRetentionService;
use App\Services\RestoreOperationalGuard;
use App\Services\RestoreWriterLock;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use ReflectionClass;
use RuntimeException;
use Tests\TestCase;

class BackupRetentionServiceDecouplingTest extends TestCase
{
    protected string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tempDir = sys_get_temp_dir() . '/stockmate_decoupling_test_' . bin2hex(random_bytes(6));
        File::ensureDirectoryExists($this->tempDir);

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

        if (!Schema::hasTable('system_restore_audits')) {
            Schema::create('system_restore_audits', function ($table) {
                $table->id();
                $table->string('restore_uid', 64)->nullable();
                $table->string('backup_uid', 64)->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('source_filename', 255)->nullable();
                $table->json('tables_restored')->nullable();
                $table->json('media_restored')->nullable();
                $table->string('status', 32)->default('in_progress');
                $table->text('failure_reason')->nullable();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();
            });
        }
    }

    protected function tearDown(): void
    {
        if (File::exists($this->tempDir)) {
            File::deleteDirectory($this->tempDir);
        }
        parent::tearDown();
    }

    /**
     * TEST-1: Service instantiates with zero arguments without dependency on quarantined class.
     */
    public function test_service_instantiates_with_default_constructor(): void
    {
        $service = new BackupRetentionService();
        $this->assertInstanceOf(BackupRetentionService::class, $service);
    }

    /**
     * TEST-2: Container resolves BackupRetentionService cleanly.
     */
    public function test_service_resolves_cleanly_via_ioc_container(): void
    {
        $service = app(BackupRetentionService::class);
        $this->assertInstanceOf(BackupRetentionService::class, $service);
    }

    /**
     * TEST-3: Reflection confirms zero parameter or property dependencies on SystemRestoreCrashRecoveryService.
     */
    public function test_reflection_verifies_no_dependency_on_crash_recovery_service(): void
    {
        $reflector = new ReflectionClass(BackupRetentionService::class);

        // Check constructor parameters
        $constructor = $reflector->getConstructor();
        $this->assertNotNull($constructor);
        foreach ($constructor->getParameters() as $param) {
            $type = $param->getType();
            if ($type) {
                $typeName = method_exists($type, 'getName') ? $type->getName() : (string) $type;
                $this->assertStringNotContainsString(
                    'SystemRestoreCrashRecoveryService',
                    $typeName,
                    "Constructor parameter \${$param->getName()} must not reference quarantined SystemRestoreCrashRecoveryService"
                );
            }
        }

        // Check properties
        foreach ($reflector->getProperties() as $property) {
            $type = $property->getType();
            if ($type) {
                $typeName = method_exists($type, 'getName') ? $type->getName() : (string) $type;
                $this->assertStringNotContainsString(
                    'SystemRestoreCrashRecoveryService',
                    $typeName,
                    "Property \${$property->getName()} must not reference quarantined SystemRestoreCrashRecoveryService"
                );
            }
        }
    }

    /**
     * TEST-4: Unresolved WAL detection operates safely via direct filesystem sentinel.
     */
    public function test_unresolved_wal_aborts_retention_without_recovery_service(): void
    {
        $cleanJournalsDir = $this->tempDir . '/journals_clean';
        File::ensureDirectoryExists($cleanJournalsDir);

        $cleanService = new BackupRetentionService(null, null, $cleanJournalsDir);
        $this->assertFalse($cleanService->hasUnresolvedRestoreOrRecovery());

        $dirtyJournalsDir = $this->tempDir . '/journals_dirty';
        File::ensureDirectoryExists($dirtyJournalsDir);
        File::put($dirtyJournalsDir . '/restore_unresolved.wal', '{"wal":true}');

        $dirtyService = new BackupRetentionService(null, null, $dirtyJournalsDir);
        $this->assertTrue($dirtyService->hasUnresolvedRestoreOrRecovery());

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Unresolved restore or crash recovery operations detected');
        $dirtyService->evaluateRetention();
    }
}
