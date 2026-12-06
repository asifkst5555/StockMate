<?php

namespace Tests\Unit;

use App\Exceptions\PathSecurityException;
use Illuminate\Support\Facades\File;
use Tests\Support\ShadowPathSecurity;
use Tests\TestCase;

class ShadowPathSecurityTest extends TestCase
{
    protected string $sandboxRoot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sandboxRoot = ShadowPathSecurity::createSandbox('test_path_sec_');
    }

    protected function tearDown(): void
    {
        if (is_dir($this->sandboxRoot)) {
            File::deleteDirectory($this->sandboxRoot);
        }
        parent::tearDown();
    }

    public function test_sandbox_created_with_restrictive_permissions(): void
    {
        $this->assertTrue(is_dir($this->sandboxRoot));
        $perms = fileperms($this->sandboxRoot) & 0777;
        $this->assertSame(0700, $perms);
    }

    public function test_valid_subpath_canonicalizes_correctly(): void
    {
        $sub = $this->sandboxRoot . '/sub1/sub2/file.txt';
        $canonical = ShadowPathSecurity::assertSafeCanonicalPath($sub, $this->sandboxRoot);
        $this->assertSame($sub, $canonical);
    }

    public function test_path_traversal_is_rejected_immediately(): void
    {
        $this->expectException(PathSecurityException::class);
        $this->expectExceptionMessage('Path traversal or null-byte detected');

        $traversal = $this->sandboxRoot . '/sub1/../../etc/passwd';
        ShadowPathSecurity::assertSafeCanonicalPath($traversal, $this->sandboxRoot);
    }

    public function test_null_byte_injection_is_rejected(): void
    {
        $this->expectException(PathSecurityException::class);
        $this->expectExceptionMessage('Path traversal or null-byte detected');

        $nullByte = $this->sandboxRoot . "/file.txt\0.jpg";
        ShadowPathSecurity::assertSafeCanonicalPath($nullByte, $this->sandboxRoot);
    }

    public function test_path_outside_sandbox_is_rejected(): void
    {
        $this->expectException(PathSecurityException::class);
        $this->expectExceptionMessage('escapes sandbox root');

        ShadowPathSecurity::assertSafeCanonicalPath('/var/www/html/public/uploads/test.jpg', $this->sandboxRoot);
    }

    public function test_symlink_in_ancestor_path_is_rejected(): void
    {
        // Create external directory and symlink inside sandbox pointing out
        $externalDir = sys_get_temp_dir() . '/stockmate_external_' . bin2hex(random_bytes(4));
        mkdir($externalDir, 0700, true);

        $symlinkTarget = $this->sandboxRoot . '/linked_dir';
        symlink($externalDir, $symlinkTarget);

        $this->expectException(PathSecurityException::class);
        $this->expectExceptionMessage('Symlink detected in existing path component');

        try {
            ShadowPathSecurity::assertSafeCanonicalPath($symlinkTarget . '/sub/file.txt', $this->sandboxRoot);
        } finally {
            @unlink($symlinkTarget);
            @rmdir($externalDir);
        }
    }

    public function test_exclusive_file_creation_succeeds_and_prevents_overwrite(): void
    {
        $filePath = $this->sandboxRoot . '/exclusive.txt';
        $fp = ShadowPathSecurity::createExclusiveFile($filePath, $this->sandboxRoot);
        $this->assertIsResource($fp);
        fclose($fp);

        $this->expectException(PathSecurityException::class);
        $this->expectExceptionMessage('Exclusive file creation failed or file already exists');

        // Second attempt must fail closed
        ShadowPathSecurity::createExclusiveFile($filePath, $this->sandboxRoot);
    }
}
