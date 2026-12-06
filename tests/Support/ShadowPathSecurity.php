<?php

namespace Tests\Support;

use App\Exceptions\PathSecurityException;

class ShadowPathSecurity
{
    /**
     * Create a private sandbox directory with mode 0700.
     *
     * @param string|null $prefix
     * @return string Canonical sandbox root directory
     * @throws PathSecurityException
     */
    public static function createSandbox(?string $prefix = null): string
    {
        $dir = sys_get_temp_dir() . '/' . ($prefix ?? 'stockmate_shadow_sandbox_') . bin2hex(random_bytes(8));
        if (!mkdir($dir, 0700, true)) {
            throw new PathSecurityException("Failed to create sandbox directory: {$dir}");
        }
        chmod($dir, 0700);

        $canonical = realpath($dir);
        if ($canonical === false) {
            throw new PathSecurityException("Unable to resolve canonical sandbox root: {$dir}");
        }

        return $canonical;
    }

    /**
     * Assert that a proposed destination path (which may or may not exist)
     * resolves strictly within the approved canonical sandbox root.
     *
     * @param string $destination Proposed destination path
     * @param string $sandboxRoot Approved canonical sandbox root directory
     * @return string Reconstructed, canonicalized absolute path
     * @throws PathSecurityException
     */
    public static function assertSafeCanonicalPath(string $destination, string $sandboxRoot): string
    {
        $canonicalRoot = realpath($sandboxRoot);
        if ($canonicalRoot === false || !is_dir($canonicalRoot)) {
            throw new PathSecurityException("CRITICAL: Sandbox root directory does not exist or is invalid: {$sandboxRoot}");
        }

        // Reject null bytes and path traversal patterns
        if (str_contains($destination, "\0") || str_contains($destination, '..')) {
            throw new PathSecurityException("CRITICAL: Path traversal or null-byte detected in destination: {$destination}");
        }

        $normalized = str_replace(['\\', '/'], DIRECTORY_SEPARATOR, $destination);

        // Walk upward to locate the nearest existing ancestor directory
        $current = $normalized;
        $missingSegments = [];

        while (!file_exists($current)) {
            $parent = dirname($current);
            if ($parent === $current) {
                throw new PathSecurityException("CRITICAL: Destination has no existing ancestor directory: {$destination}");
            }
            $missingSegments[] = basename($current);
            $current = $parent;
        }

        // Inspect existing ancestor chain: reject symlinks at every component
        $existingAncestor = $current;
        $checkPath = $existingAncestor;
        while ($checkPath !== dirname($checkPath)) {
            if (is_link($checkPath)) {
                throw new PathSecurityException("CRITICAL: Symlink detected in existing path component: {$checkPath}");
            }
            $checkPath = dirname($checkPath);
        }

        $canonicalAncestor = realpath($existingAncestor);
        if ($canonicalAncestor === false) {
            throw new PathSecurityException("CRITICAL: Unable to resolve canonical ancestor: {$existingAncestor}");
        }

        // Reconstruct proposed path from canonical ancestor + missing segments
        $reconstructed = $canonicalAncestor;
        while (!empty($missingSegments)) {
            $reconstructed .= DIRECTORY_SEPARATOR . array_pop($missingSegments);
        }

        // Strict containment assertion
        if (!str_starts_with($reconstructed, $canonicalRoot . DIRECTORY_SEPARATOR) && $reconstructed !== $canonicalRoot) {
            throw new PathSecurityException(
                "CRITICAL BOUNDARY ESCAPE: Destination path '{$reconstructed}' escapes sandbox root '{$canonicalRoot}'"
            );
        }

        return $reconstructed;
    }

    /**
     * Create an empty file atomically ensuring it does not follow symlinks.
     * Mode 'x' specifies O_CREAT | O_EXCL.
     *
     * @param string $path
     * @param string $sandboxRoot
     * @return resource
     * @throws PathSecurityException
     */
    public static function createExclusiveFile(string $path, string $sandboxRoot)
    {
        $validatedPath = self::assertSafeCanonicalPath($path, $sandboxRoot);
        $fp = @fopen($validatedPath, 'xb');
        if ($fp === false) {
            throw new PathSecurityException("Exclusive file creation failed or file already exists at: {$path}");
        }

        // Immediate post-creation verification
        if (is_link($validatedPath)) {
            fclose($fp);
            @unlink($validatedPath);
            throw new PathSecurityException("CRITICAL: Newly created file is a symlink: {$validatedPath}");
        }

        return $fp;
    }
}
