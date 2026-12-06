<?php

namespace Tests\Feature;

use App\Models\MultiTenant;
use App\Models\Role;
use App\Models\SystemBackup;
use App\Models\User;
use App\Services\SystemBackupService;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

class SystemBackupFeatureTest extends TestCase
{
    private User $superAdmin;
    private User $storeAdmin;
    private User $staffUser;
    private string $testKey;
    private ?string $tenantId = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->testKey = '01234567890123456789012345678901'; // 32 bytes
        config(['backup.system_encryption_key' => $this->testKey]);

        // 1. Super Admin
        $this->superAdmin = User::create([
            'first_name' => 'Super',
            'last_name' => 'Tester',
            'email' => 'sadmin_' . Str::random(8) . '@example.com',
            'password' => bcrypt('Password123!'),
            'status' => 1,
            'email_verified_at' => now(),
            'tenant_id' => null,
        ]);
        $this->superAdmin->assignRole(Role::SUPER_ADMIN);

        // 2. Store Admin
        $this->tenantId = (string) Str::uuid();
        MultiTenant::create(['id' => $this->tenantId, 'store_id' => 'sb_' . uniqid()]);

        $this->storeAdmin = User::create([
            'first_name' => 'Store',
            'last_name' => 'Admin',
            'email' => 'storeadmin_' . Str::random(8) . '@example.com',
            'password' => bcrypt('Password123!'),
            'status' => 1,
            'email_verified_at' => now(),
            'tenant_id' => $this->tenantId,
        ]);
        $this->storeAdmin->assignRole(Role::ADMIN);

        // 3. Staff user
        $this->staffUser = User::create([
            'first_name' => 'Staff',
            'last_name' => 'Member',
            'email' => 'staff_' . Str::random(8) . '@example.com',
            'password' => bcrypt('Password123!'),
            'status' => 1,
            'email_verified_at' => now(),
            'tenant_id' => $this->tenantId,
        ]);
    }

    protected function tearDown(): void
    {
        if (isset($this->superAdmin) && $this->superAdmin->exists) {
            $this->superAdmin->roles()->detach();
            $this->superAdmin->delete();
        }
        if (isset($this->storeAdmin) && $this->storeAdmin->exists) {
            $this->storeAdmin->roles()->detach();
            $this->storeAdmin->delete();
        }
        if (isset($this->staffUser) && $this->staffUser->exists) {
            $this->staffUser->delete();
        }
        if ($this->tenantId) {
            MultiTenant::where('id', $this->tenantId)->delete();
        }

        // Clean any system backups created in tests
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

    public function test_unauthenticated_user_cannot_access_system_backups(): void
    {
        $response = $this->getJson('/api/sadmin/system-backups');
        $response->assertStatus(401);
    }

    public function test_store_admin_cannot_access_system_backups(): void
    {
        $response = $this->actingAs($this->storeAdmin, 'sanctum')
            ->getJson('/api/sadmin/system-backups');
        $response->assertStatus(403);
    }

    public function test_staff_cannot_download_system_backups(): void
    {
        $response = $this->actingAs($this->staffUser, 'sanctum')
            ->getJson('/api/sadmin/system-backups/1/download');
        $response->assertStatus(403);
    }

    public function test_inactive_super_admin_is_denied(): void
    {
        $this->superAdmin->update(['status' => 0]);

        $response = $this->actingAs($this->superAdmin, 'sanctum')
            ->getJson('/api/sadmin/system-backups');
        $this->assertTrue(in_array($response->status(), [401, 403]));
    }

    public function test_missing_encryption_key_fails_closed(): void
    {
        config(['backup.system_encryption_key' => null]);
        putenv('SYSTEM_BACKUP_ENCRYPTION_KEY');

        $service = new SystemBackupService();
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Missing required SYSTEM_BACKUP_ENCRYPTION_KEY configuration');

        $service->createBackup($this->superAdmin);
    }

    public function test_super_admin_can_create_and_list_full_system_backup(): void
    {
        $service = new SystemBackupService();
        $backup = $service->createBackup($this->superAdmin, $this->testKey);

        $this->assertInstanceOf(SystemBackup::class, $backup);
        $this->assertEquals(SystemBackup::STATUS_COMPLETED, $backup->status);
        $this->assertTrue($backup->is_encrypted);
        $this->assertNotEmpty($backup->checksum);

        $fullPath = storage_path('app/' . $backup->file_path);
        $this->assertTrue(File::exists($fullPath));

        // API List
        $response = $this->actingAs($this->superAdmin, 'sanctum')
            ->getJson('/api/sadmin/system-backups');

        $response->assertStatus(200);
        $response->assertJsonFragment(['backup_uid' => $backup->backup_uid]);

        // Cleanup
        if (File::exists($fullPath)) {
            File::delete($fullPath);
        }
    }

    public function test_backup_verification_succeeds_on_valid_archive(): void
    {
        $service = new SystemBackupService();
        $backup = $service->createBackup($this->superAdmin, $this->testKey);

        $verification = $service->verifyBackup($backup, $this->testKey);

        $this->assertTrue($verification['verified']);
        $this->assertEquals($backup->backup_uid, $verification['backup_uid']);
        $this->assertGreaterThan(0, $verification['tables_verified']);

        // Verify API endpoint
        $response = $this->actingAs($this->superAdmin, 'sanctum')
            ->postJson("/api/sadmin/system-backups/{$backup->id}/verify", [
                'encryption_key' => $this->testKey,
            ]);

        $response->assertStatus(200);
        $response->assertJsonPath('data.verified', true);

        // Cleanup
        $fullPath = storage_path('app/' . $backup->file_path);
        if (File::exists($fullPath)) {
            File::delete($fullPath);
        }
    }

    public function test_tampered_archive_fails_verification(): void
    {
        $service = new SystemBackupService();
        $backup = $service->createBackup($this->superAdmin, $this->testKey);

        $fullPath = storage_path('app/' . $backup->file_path);
        // Tamper with encrypted file
        file_put_contents($fullPath, 'corrupted_payload_appended', FILE_APPEND);

        $this->expectException(\Exception::class);
        $service->verifyBackup($backup, $this->testKey);

        if (File::exists($fullPath)) {
            File::delete($fullPath);
        }
    }

    public function test_incorrect_key_fails_decryption(): void
    {
        $service = new SystemBackupService();
        $backup = $service->createBackup($this->superAdmin, $this->testKey);

        $wrongKey = 'wrong_key_1234567890123456789012'; // 32 bytes wrong key

        $this->expectException(\Exception::class);
        $service->verifyBackup($backup, $wrongKey);

        $fullPath = storage_path('app/' . $backup->file_path);
        if (File::exists($fullPath)) {
            File::delete($fullPath);
        }
    }

    public function test_super_admin_can_download_completed_backup(): void
    {
        $service = new SystemBackupService();
        $backup = $service->createBackup($this->superAdmin, $this->testKey);

        $response = $this->actingAs($this->superAdmin, 'sanctum')
            ->getJson("/api/sadmin/system-backups/{$backup->id}/download");

        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/octet-stream');

        $fullPath = storage_path('app/' . $backup->file_path);
        if (File::exists($fullPath)) {
            File::delete($fullPath);
        }
    }

    public function test_super_admin_can_safely_delete_backup(): void
    {
        $service = new SystemBackupService();
        $backup = $service->createBackup($this->superAdmin, $this->testKey);
        $fullPath = storage_path('app/' . $backup->file_path);
        $this->assertTrue(File::exists($fullPath));

        $response = $this->actingAs($this->superAdmin, 'sanctum')
            ->deleteJson("/api/sadmin/system-backups/{$backup->id}");

        $response->assertStatus(200);
        $this->assertFalse(File::exists($fullPath));
        $this->assertNull(SystemBackup::find($backup->id));
    }

    public function test_critical_invariant_stock_movement_3234_preserved(): void
    {
        $row = \App\Models\StockMovement::find(3234);
        $this->assertNotNull($row, 'Row 3234 must exist.');
        $this->assertEquals(1369, $row->product_id);
        $this->assertEquals('sale', $row->type);
        $this->assertEquals(-1.0, (float) $row->quantity_change);
        $this->assertEquals(546, $row->reference_id);
    }
}
