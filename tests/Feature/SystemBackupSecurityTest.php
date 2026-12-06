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

class SystemBackupSecurityTest extends TestCase
{
    private User $superAdmin;
    private string $testKey;

    protected function setUp(): void
    {
        parent::setUp();

        $this->testKey = 'fedcba9876543210fedcba9876543210'; // 32 bytes
        config(['backup.system_encryption_key' => $this->testKey]);

        $this->superAdmin = User::create([
            'first_name' => 'Security',
            'last_name' => 'Auditor',
            'email' => 'sec_audit_' . Str::random(8) . '@example.com',
            'password' => bcrypt('Password123!'),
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

    public function test_backup_archive_is_encrypted_and_not_plaintext_zip(): void
    {
        $service = new SystemBackupService();
        $backup = $service->createBackup($this->superAdmin, $this->testKey);

        $fullPath = storage_path('app/' . $backup->file_path);
        $this->assertTrue(File::exists($fullPath));

        // Attempt to open the encrypted file as a standard ZIP
        $zip = new \ZipArchive();
        $res = $zip->open($fullPath);
        $this->assertNotTrue($res === true, 'Encrypted archive must not be readable as a raw ZIP archive.');

        // Cleanup
        if (File::exists($fullPath)) {
            File::delete($fullPath);
        }
    }

    public function test_dynamic_table_discovery_includes_all_discovered_business_tables(): void
    {
        $service = new SystemBackupService();
        $discovery = $service->discoverTables();

        $this->assertContains('tenants', $discovery['included']);
        $this->assertContains('stores', $discovery['included']);
        $this->assertContains('users', $discovery['included']);
        $this->assertContains('products', $discovery['included']);
        $this->assertContains('sales', $discovery['included']);
        $this->assertContains('stock_movements', $discovery['included']);
        $this->assertContains('sadmin_settings', $discovery['included']);
        $this->assertContains('roles', $discovery['included']);
        $this->assertContains('permissions', $discovery['included']);

        $this->assertArrayHasKey('jobs', $discovery['excluded']);
        $this->assertArrayHasKey('failed_jobs', $discovery['excluded']);
    }

    public function test_backup_stores_files_outside_public_webroot(): void
    {
        $service = new SystemBackupService();
        $backup = $service->createBackup($this->superAdmin, $this->testKey);

        $fullPath = storage_path('app/' . $backup->file_path);
        $publicPath = public_path();

        $this->assertStringStartsNotWith($publicPath, $fullPath);
        $this->assertStringContainsString('storage/app/backups/system', $fullPath);

        // Cleanup
        if (File::exists($fullPath)) {
            File::delete($fullPath);
        }
    }

    public function test_single_table_corruption_fails_verification(): void
    {
        $service = new SystemBackupService();
        $backup = $service->createBackup($this->superAdmin, $this->testKey);

        // Decrypt, modify one table file inside zip, re-encrypt, and test verify
        $fullPath = storage_path('app/' . $backup->file_path);
        $tempPlain = storage_path('app/private/temp_plain_tamper.zip');
        $service->decryptArchiveStream($fullPath, $tempPlain, $this->testKey);

        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($tempPlain) === true);
        $zip->addFromString('data/users.jsonl', '{"tampered":true}' . "\n");
        $zip->close();

        // Re-encrypt to the destination
        $service->encryptArchiveStream($tempPlain, $fullPath, $this->testKey);
        File::delete($tempPlain);

        // Update checksum so archive-level matches, but internal table checksum fails
        $newChecksum = hash_file('sha256', $fullPath);
        $backup->update(['checksum' => $newChecksum]);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Checksum mismatch for table: users');

        try {
            $service->verifyBackup($backup, $this->testKey);
        } finally {
            if (File::exists($fullPath)) {
                File::delete($fullPath);
            }
        }
    }
}
