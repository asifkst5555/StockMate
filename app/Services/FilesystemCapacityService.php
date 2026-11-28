<?php

namespace App\Services;

use App\Exceptions\FilesystemCapacityException;
use App\Exceptions\PathSecurityException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

class FilesystemCapacityService
{
    /**
     * Default safety reserve: 50 MB in bytes.
     */
    public const DEFAULT_SAFETY_RESERVE_BYTES = 52428800; // 50 * 1024 * 1024

    /**
     * Default safety reserve for inodes.
     */
    public const DEFAULT_SAFETY_RESERVE_INODES = 100;

    /**
     * Injectable test inspector driver for controlled deterministic testing.
     * When set, called as fn(string $canonicalPath, string $rawPath): array
     *
     * @var callable|null
     */
    protected $inspectorDriver = null;

    /**
     * Set a custom inspector driver (test seam).
     */
    public function setInspectorDriver(?callable $driver): self
    {
        $this->inspectorDriver = $driver;
        return $this;
    }

    /**
     * Get the active inspector driver, if any.
     */
    public function getInspectorDriver(): ?callable
    {
        return $this->inspectorDriver;
    }

    /**
     * Inspect a specific filesystem path.
     * Returns canonical path, device ID, total bytes, available bytes,
     * inode metrics, and accessibility information.
     *
     * @param string $path
     * @return array
     * @throws FilesystemCapacityException|PathSecurityException
     */
    public function inspectPath(string $path): array
    {
        $rawPath = trim($path);
        if ($rawPath === '') {
            throw new FilesystemCapacityException("Filesystem inspection failed: path cannot be empty.");
        }

        // 1. Resolve canonical path safely without trusting raw user input
        $canonicalInfo = $this->resolveCanonicalDirectory($rawPath);
        $canonicalPath = $canonicalInfo['canonical_path'];
        $nearestExisting = $canonicalInfo['nearest_existing'];

        // If custom test seam driver is registered, use it
        if ($this->inspectorDriver !== null) {
            $customResult = ($this->inspectorDriver)($canonicalPath, $rawPath);
            if (is_array($customResult)) {
                return array_merge([
                    'path' => $rawPath,
                    'canonical_path' => $canonicalPath,
                    'nearest_existing' => $nearestExisting,
                    'device_id' => 'custom',
                    'total_bytes' => 0,
                    'available_bytes' => 0,
                    'inodes_supported' => false,
                    'total_inodes' => null,
                    'available_inodes' => null,
                    'available_inodes_percentage' => null,
                    'readable' => true,
                    'accessible' => true,
                ], $customResult);
            }
        }

        // 2. Determine OS device identifier via stat()
        $stat = @stat($nearestExisting);
        if ($stat === false || !isset($stat['dev'])) {
            throw new FilesystemCapacityException("Filesystem inspection failed: stat() failed for path '{$nearestExisting}'.");
        }
        $deviceId = (string) $stat['dev'];

        // 3. Inspect byte capacity via PHP native disk functions
        $totalBytes = @disk_total_space($nearestExisting);
        $availableBytes = @disk_free_space($nearestExisting);

        if ($totalBytes === false || $availableBytes === false) {
            throw new FilesystemCapacityException("Filesystem inspection failed: Unable to determine disk space for path '{$nearestExisting}'.");
        }

        // 4. Inode inspection via POSIX df -i -P
        $inodeInfo = $this->inspectInodes($nearestExisting);

        // 5. Check permissions and accessibility
        $isReadable = is_readable($nearestExisting);
        $isAccessible = $isReadable && (is_writable($nearestExisting) || is_writable(dirname($nearestExisting)));

        return [
            'path' => $rawPath,
            'canonical_path' => $canonicalPath,
            'nearest_existing' => $nearestExisting,
            'device_id' => $deviceId,
            'total_bytes' => (int) $totalBytes,
            'available_bytes' => (int) $availableBytes,
            'inodes_supported' => $inodeInfo['supported'],
            'total_inodes' => $inodeInfo['total_inodes'],
            'available_inodes' => $inodeInfo['available_inodes'],
            'available_inodes_percentage' => $inodeInfo['available_percentage'],
            'readable' => $isReadable,
            'accessible' => $isAccessible,
        ];
    }

    /**
     * Validate an array of destination requirements.
     * Groups destinations by device_id to prevent capacity double-counting when destinations
     * share the same filesystem device, and evaluates them independently when on distinct devices.
     *
     * @param array $requirements Array of destination definitions:
     *                            [
     *                              ['id' => 'private_storage', 'path' => '...', 'required_bytes' => 1048576, 'required_inodes' => 20, 'label' => '...'],
     *                              ...
     *                            ]
     * @param int $safetyReserveBytes Additional safety margin bytes per device (default 50MB)
     * @param int $safetyReserveInodes Additional safety margin inodes per device (default 100)
     * @return array Structured diagnostic results
     */
    public function validateDestinations(
        array $requirements,
        int $safetyReserveBytes = self::DEFAULT_SAFETY_RESERVE_BYTES,
        int $safetyReserveInodes = self::DEFAULT_SAFETY_RESERVE_INODES
    ): array {
        $destinationResults = [];
        $devices = [];
        $failures = [];

        // 1. Inspect each destination path
        foreach ($requirements as $req) {
            $destId = $req['id'] ?? ('dest_' . bin2hex(random_bytes(3)));
            $path = $req['path'] ?? '';
            $requiredBytes = (int) ($req['required_bytes'] ?? 0);
            $requiredInodes = (int) ($req['required_inodes'] ?? 0);
            $label = $req['label'] ?? $destId;

            try {
                $inspection = $this->inspectPath($path);
            } catch (\Throwable $e) {
                $inspection = [
                    'path' => $path,
                    'canonical_path' => $path,
                    'nearest_existing' => $path,
                    'device_id' => 'unknown',
                    'total_bytes' => 0,
                    'available_bytes' => 0,
                    'inodes_supported' => false,
                    'total_inodes' => null,
                    'available_inodes' => null,
                    'available_inodes_percentage' => null,
                    'readable' => false,
                    'accessible' => false,
                    'inspection_error' => $e->getMessage(),
                ];
                $failures[] = "Destination '{$label}' inspection failed: " . $e->getMessage();
            }

            $devId = $inspection['device_id'];

            if (!isset($devices[$devId])) {
                $devices[$devId] = [
                    'device_id' => $devId,
                    'canonical_root' => $inspection['nearest_existing'],
                    'available_bytes' => $inspection['available_bytes'],
                    'total_bytes' => $inspection['total_bytes'],
                    'inodes_supported' => $inspection['inodes_supported'],
                    'available_inodes' => $inspection['available_inodes'],
                    'total_inodes' => $inspection['total_inodes'],
                    'accessible' => $inspection['accessible'],
                    'destinations' => [],
                    'aggregated_required_bytes' => 0,
                    'aggregated_required_inodes' => 0,
                    'safety_reserve_bytes' => $safetyReserveBytes,
                    'safety_reserve_inodes' => $safetyReserveInodes,
                ];
            }

            $devices[$devId]['destinations'][] = $destId;
            $devices[$devId]['aggregated_required_bytes'] += $requiredBytes;
            $devices[$devId]['aggregated_required_inodes'] += $requiredInodes;

            $destinationResults[$destId] = [
                'id' => $destId,
                'label' => $label,
                'path' => $path,
                'canonical_path' => $inspection['canonical_path'],
                'device_id' => $devId,
                'required_bytes' => $requiredBytes,
                'required_inodes' => $requiredInodes,
                'available_bytes' => $inspection['available_bytes'],
                'total_bytes' => $inspection['total_bytes'],
                'inodes_supported' => $inspection['inodes_supported'],
                'available_inodes' => $inspection['available_inodes'],
                'total_inodes' => $inspection['total_inodes'],
                'available_inodes_percentage' => $inspection['available_inodes_percentage'],
                'accessible' => $inspection['accessible'],
                'valid' => true,
                'failure_reason' => null,
            ];
        }

        // 2. Evaluate device-level aggregated capacity
        foreach ($devices as $devId => &$device) {
            $totalRequiredWithReserve = $device['aggregated_required_bytes'] + $safetyReserveBytes;
            $totalInodesWithReserve = $device['aggregated_required_inodes'] + $safetyReserveInodes;

            $device['total_required_bytes_with_reserve'] = $totalRequiredWithReserve;
            $device['total_required_inodes_with_reserve'] = $totalInodesWithReserve;
            $device['has_sufficient_bytes'] = true;
            $device['has_sufficient_inodes'] = true;
            $device['valid'] = true;

            // Accessibility check
            if (!$device['accessible']) {
                $device['valid'] = false;
                $msg = "Filesystem device '{$devId}' (root: {$device['canonical_root']}) is inaccessible or permission denied.";
                $failures[] = $msg;
                foreach ($device['destinations'] as $destId) {
                    $destinationResults[$destId]['valid'] = false;
                    $destinationResults[$destId]['failure_reason'] = $msg;
                }
                continue;
            }

            // Byte capacity check
            if ($device['available_bytes'] < $totalRequiredWithReserve) {
                $device['has_sufficient_bytes'] = false;
                $device['valid'] = false;
                $deficiency = $totalRequiredWithReserve - $device['available_bytes'];
                $msg = sprintf(
                    "Insufficient storage capacity on device '%s'. Required: %s bytes (incl. %s safety reserve), Available: %s bytes (Deficit: %s bytes).",
                    $devId,
                    number_format($totalRequiredWithReserve),
                    number_format($safetyReserveBytes),
                    number_format($device['available_bytes']),
                    number_format($deficiency)
                );
                $failures[] = $msg;
                foreach ($device['destinations'] as $destId) {
                    $destinationResults[$destId]['valid'] = false;
                    $destinationResults[$destId]['failure_reason'] = $msg;
                }
            }

            // Inode capacity check (if supported)
            if ($device['inodes_supported'] && $device['available_inodes'] !== null) {
                if ($device['available_inodes'] < $totalInodesWithReserve) {
                    $device['has_sufficient_inodes'] = false;
                    $device['valid'] = false;
                    $inodeDeficiency = $totalInodesWithReserve - $device['available_inodes'];
                    $msg = sprintf(
                        "Insufficient inode availability on device '%s'. Required: %s inodes (incl. %s safety reserve), Available: %s inodes (Deficit: %s inodes).",
                        $devId,
                        number_format($totalInodesWithReserve),
                        number_format($safetyReserveInodes),
                        number_format($device['available_inodes']),
                        number_format($inodeDeficiency)
                    );
                    $failures[] = $msg;
                    foreach ($device['destinations'] as $destId) {
                        $destinationResults[$destId]['valid'] = false;
                        $destinationResults[$destId]['failure_reason'] = $msg;
                    }
                }
            }
        }
        unset($device);

        $isValid = empty($failures);

        return [
            'valid' => $isValid,
            'status' => $isValid ? 'passed' : 'failed',
            'device_count' => count($devices),
            'same_device' => (count($devices) === 1),
            'safety_reserve_bytes' => $safetyReserveBytes,
            'safety_reserve_inodes' => $safetyReserveInodes,
            'destinations' => $destinationResults,
            'devices' => $devices,
            'failures' => $failures,
        ];
    }

    /**
     * Validate destinations and assert capacity. Throws FilesystemCapacityException on failure.
     *
     * @param array $requirements
     * @param int $safetyReserveBytes
     * @param int $safetyReserveInodes
     * @return array Structured diagnostics on success
     * @throws FilesystemCapacityException
     */
    public function assertCapacity(
        array $requirements,
        int $safetyReserveBytes = self::DEFAULT_SAFETY_RESERVE_BYTES,
        int $safetyReserveInodes = self::DEFAULT_SAFETY_RESERVE_INODES
    ): array {
        $result = $this->validateDestinations($requirements, $safetyReserveBytes, $safetyReserveInodes);

        if (!$result['valid']) {
            $errorMessage = implode(' | ', $result['failures']);
            throw new FilesystemCapacityException(
                "Filesystem capacity preflight check failed: {$errorMessage}",
                $result
            );
        }

        return $result;
    }

    /**
     * Safely resolves canonical path and nearest existing ancestor directory,
     * protecting against path traversal and symlink escapes.
     *
     * @param string $path
     * @return array
     * @throws PathSecurityException
     */
    protected function resolveCanonicalDirectory(string $path): array
    {
        // Reject path traversal tokens
        if (str_contains($path, '../') || str_contains($path, '..\\')) {
            throw new PathSecurityException("Insecure path traversal detected in filesystem path: {$path}");
        }

        $checkPath = $path;
        $segmentsToReconstruct = [];

        while (!file_exists($checkPath)) {
            $parent = dirname($checkPath);
            if ($parent === $checkPath || $parent === '.' || $parent === '/' || $parent === '') {
                break;
            }
            $segmentsToReconstruct[] = basename($checkPath);
            $checkPath = $parent;
        }

        if (!file_exists($checkPath)) {
            throw new FilesystemCapacityException("Unable to locate any existing directory ancestor for path: {$path}");
        }

        $realNearest = realpath($checkPath);
        if ($realNearest === false) {
            throw new FilesystemCapacityException("Failed to resolve realpath for directory: {$checkPath}");
        }

        // Detect if the target or its ancestor is a symbolic link escaping intended root
        if (is_link($checkPath)) {
            $target = readlink($checkPath);
            // Verify link points to valid realpath
            if (!realpath($checkPath)) {
                throw new PathSecurityException("Broken or escaping symbolic link detected: {$checkPath}");
            }
        }

        $reconstructed = $realNearest;
        if (!empty($segmentsToReconstruct)) {
            $reconstructed .= '/' . implode('/', array_reverse($segmentsToReconstruct));
        }

        return [
            'canonical_path' => $reconstructed,
            'nearest_existing' => $realNearest,
        ];
    }

    /**
     * Inspect inode availability using POSIX df -i -P.
     * Fails gracefully without fabricating numbers if unsupported.
     *
     * @param string $path
     * @return array
     */
    protected function inspectInodes(string $path): array
    {
        // Only POSIX UNIX/Linux environments support df -i -P
        if (DIRECTORY_SEPARATOR !== '/' || !function_exists('exec')) {
            return [
                'supported' => false,
                'total_inodes' => null,
                'available_inodes' => null,
                'available_percentage' => null,
            ];
        }

        $output = [];
        $exitCode = -1;
        $command = 'df -i -P ' . escapeshellarg($path) . ' 2>/dev/null';
        @exec($command, $output, $exitCode);

        if ($exitCode !== 0 || count($output) < 2) {
            return [
                'supported' => false,
                'total_inodes' => null,
                'available_inodes' => null,
                'available_percentage' => null,
            ];
        }

        // Line 1 is the header: Filesystem Inodes IUsed IFree IUse% Mounted on
        // Line 2 (or last line) is the data row
        $dataLine = trim(end($output));
        $tokens = preg_split('/\s+/', $dataLine);

        // Required columns: [0: Filesystem, 1: Inodes, 2: IUsed, 3: IFree, 4: IUse%, 5: Mounted on]
        if (count($tokens) < 5 || !is_numeric($tokens[1]) || !is_numeric($tokens[3])) {
            return [
                'supported' => false,
                'total_inodes' => null,
                'available_inodes' => null,
                'available_percentage' => null,
            ];
        }

        $totalInodes = (int) $tokens[1];
        $availableInodes = (int) $tokens[3];

        if ($totalInodes <= 0) {
            // Filesystems reporting 0 or negative inodes (e.g. some pseudo filesystems)
            return [
                'supported' => false,
                'total_inodes' => null,
                'available_inodes' => null,
                'available_percentage' => null,
            ];
        }

        $percentage = round(($availableInodes / $totalInodes) * 100, 2);

        return [
            'supported' => true,
            'total_inodes' => $totalInodes,
            'available_inodes' => $availableInodes,
            'available_percentage' => $percentage,
        ];
    }
}
