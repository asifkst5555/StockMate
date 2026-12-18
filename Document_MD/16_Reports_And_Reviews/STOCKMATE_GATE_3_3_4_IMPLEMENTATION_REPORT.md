# STOCKMATE — GATE 3.3.4 IMPLEMENTATION REPORT
## Dual-Device Storage Capacity (`storage/` & `public/uploads`) & Inode Preflight Hardening

**Document ID:** `SM-GATE-334-IMPL-01`  
**Execution Timestamp:** `2026-11-28T00:25:00+06:00`  
**Target Environment:** Local Docker (`digital_inventory_pos_app`, `digital_inventory_pos_mysql`)  
**Production URL:** `https://stockmate.pnextmedia.com` (Preserved & Untouched)  
**Status:** **IMPLEMENTATION COMPLETED / LOCAL TESTS PASSED**

---

## 1. EXECUTIVE SUMMARY

Gate 3.3.4 has been implemented to resolve critical architectural vulnerabilities in storage capacity and inode availability preflight validation across StockMate's backup and restore systems.

Prior to Gate 3.3.4:
- System restore preflight only inspected `disk_free_space(storage_path('app'))`, completely ignoring `public/uploads/`.
- Inode availability was never inspected, exposing operations to silent out-of-inode failures on high-density media environments.
- Single-device topology was implicitly assumed; if `storage/` and `public/uploads/` reside on separate physical mount points or block volumes (e.g. AWS EBS, Cloud Volumes, or NFS in production), space on one device was erroneously assumed available on the other.
- When destinations shared a device, capacity checks risked double-counting available capacity across concurrent destination requirements.
- Backup creation services (System & Store) lacked preflight capacity checks entirely, attempting database streaming and archive creation without verifying target storage capacity.

Gate 3.3.4 introduces `FilesystemCapacityService`, provides independent destination validation, groups requirements by OS device identifier (`stat()['dev']`) to prevent double-counting, introspects POSIX inode metrics via `df -i -P` without fabricating values on unsupported platforms, and integrates seamless preflight validation across all four entry points (`SystemBackupService`, `SystemRestorePreflightService`, `StoreBackupService`, and `StoreRestoreService`).

---

## 2. INITIAL ARCHITECTURE FINDINGS & OBSERVATIONS

### 2.1 Filesystem Topology Analysis

Investigation of the local Docker container (`digital_inventory_pos_app`) and production architecture revealed:
1. **Local Container Topology:**
   - Both `/var/www/html/storage` and `/var/www/html/public/uploads` reside on `stat()['dev'] = 44` (virtiofs root volume).
   - In standard single-container environments, both directories share storage and inodes.
2. **Production Topology Risks:**
   - On production hosts (such as Hostinger VPS, cloud servers, or distributed setups), `public/uploads/` is commonly placed on a dedicated storage volume or separate disk partition to isolate volatile user uploads from system code and application logs.
   - Assuming that free space in `storage/` translates to available space in `public/uploads/` risks catastrophic failures during post-commit media promotion.
3. **Double-Counting Hazard:**
   - When `storage/` and `public/uploads/` *do* share a device, simply validating that each destination individually has enough space can lead to out-of-space failures if their combined requirements exceed available storage.
   - For example: if 40 GB is available, and Destination A requires 30 GB while Destination B requires 25 GB, checking each against 40 GB would pass both, yet their combined 55 GB requirement would exhaust the disk.

### 2.2 Inode Introspection Findings

- PHP standard library provides `disk_free_space()` and `disk_total_space()` for bytes, but `posix_statvfs()` is not built into standard PHP CLI binaries.
- POSIX standard `df -i -P <escaped_path>` executes reliably on Linux/Unix systems, reporting:
  `Filesystem Inodes IUsed IFree IUse% Mounted on`
- On filesystems without inode tables (e.g. FAT32, non-POSIX cloud mounts, or restricted platforms where `df -i` returns `-` or `0`), fabricating inode numbers violates reliability rules.
- Gate 3.3.4 specifies that on unsupported platforms, inode metrics must report `inodes_supported => false` with `null` counts, while byte capacity checks remain fully enforced.

---

## 3. DESIGN DECISIONS & ARCHITECTURAL HIGHLIGHTS

### 3.1 `FilesystemCapacityService` Architecture

Created `app/Services/FilesystemCapacityService.php` and `app/Exceptions/FilesystemCapacityException.php`:
- **Canonical Path Resolution:**
  - `resolveCanonicalDirectory($path)` walks up parents until an existing directory is found, calls `realpath()`, and verifies that no symlink escapes or directory traversal sequences (`../`) are present.
  - Safely inspects destinations before directories are physically created on disk.
- **OS Device Identity:**
  - Queries `stat($nearestExisting)['dev']` to determine the underlying filesystem device identifier.
- **Byte Capacity Evaluation:**
  - Queries `disk_free_space()` and `disk_total_space()` on the canonical root.
- **Inode Availability Evaluation:**
  - Invokes `df -i -P` safely; parses total inodes and available inodes. Fails gracefully to `inodes_supported => false` without fabricating numbers when unsupported.
- **Multi-Destination Device Aggregation & Deduplication:**
  - `validateDestinations(array $requirements, int $safetyReserveBytes, int $safetyReserveInodes)` groups requirements by `device_id`.
  - For each distinct device, required bytes are aggregated across all destinations sharing that device, plus an explicit safety reserve (default: 50 MB for system operations, 25 MB for store operations).
  - Inodes are similarly aggregated plus reserve.
- **Test Seam / Injectable Stat Driver:**
  - Implements `setInspectorDriver(?callable $driver)` to allow deterministic unit and feature testing of dual-device topologies, disk exhaustion, inode exhaustion, and permission errors without requiring privileged loopback mounts.

---

## 4. SERVICES AND ENTRY POINTS UPDATED

### 4.1 `SystemRestorePreflightService`
- Injected `FilesystemCapacityService` dependency with constructor fallback.
- In `runPreflight()`:
  - Validates dual destinations:
    1. `private_snapshot`: `storage/app/backups/system` (`required_bytes` = 1.5x uncompressed size, 100 inodes).
    2. `private_staging`: `storage/app/private` (`required_bytes` = 1.5x uncompressed size, 100 inodes).
    3. `public_uploads`: `public/uploads` (`required_bytes` = 0.3x uncompressed size, min 50 inodes).
  - Enforces 50 MB safety reserve.
  - Exposes structured `filesystem_capacity` diagnostics in the preflight result array.
  - Fails fast with clear descriptive error if space or inodes are insufficient.

### 4.2 `SystemRestoreCommand` (`php artisan stockmate:system-restore`)
- Added dual-device capacity reporting to CLI preflight output:
  `[✓] Dual-Device Filesystem Capacity: Verified (N device(s) evaluated, Inodes: Supported/Unsupported)`
- Preserved strict preflight-only boundary: `--force` remains non-executing.

### 4.3 `SystemBackupService`
- Injected `FilesystemCapacityService` dependency with constructor fallback.
- Added `validateBackupCapacityPreflight()`:
  - Queries `information_schema.TABLES` to estimate live database storage size.
  - Evaluates private backup destination (`storage/app/backups/system`) and private staging destination (`storage/app/private`).
  - Enforces 50 MB safety reserve.
  - Invoked at the very beginning of `createBackup()`, failing fast before acquiring locks or initiating database transactions.

### 4.4 `StoreBackupService`
- Injected `FilesystemCapacityService` dependency with constructor fallback.
- Added `validateStoreBackupCapacityPreflight(Store $store)`:
  - Evaluates store backup destination (`storage/app/private/store_backups/{id}`) and temp staging (`storage/app/private/temp_backups`).
  - Enforces 25 MB safety reserve and 50 inodes reserve.
  - Invoked in `createBackup()` prior to acquiring locks or creating staging files.

### 4.5 `StoreRestoreService`
- Injected `FilesystemCapacityService` dependency with constructor fallback.
- Added `validateRestoreCapacityPreflight(string $zipFilePath, array $manifest)`:
  - Evaluates dual destinations:
    1. `store_restore_snapshot`: `storage/app/private/store_backups` (1.5x archive size, 50 inodes).
    2. `store_restore_staging`: `storage/app/private/temp_restore` (1.5x archive size, media count inodes).
    3. `store_public_uploads`: `public/uploads` (0.5x archive size, media count inodes).
  - Enforces 25 MB safety reserve.
- Invoked in `dryRun()` (attaching structured diagnostics to preview) and in `executeRestore()` (failing fast before database modifications or pre-restore snapshots).

---

## 5. FILES CHANGED & CREATED

| Path | Action | Description |
|---|---|---|
| `app/Exceptions/FilesystemCapacityException.php` | **Created** | Exception carrying structured capacity diagnostics |
| `app/Services/FilesystemCapacityService.php` | **Created** | Core dual-device and inode capacity preflight engine |
| `app/Services/SystemRestorePreflightService.php` | **Modified** | Integrated dual-device preflight in Step 5 of restore preflight |
| `app/Services/SystemBackupService.php` | **Modified** | Integrated capacity preflight before system backup execution |
| `app/Services/StoreBackupService.php` | **Modified** | Integrated capacity preflight before store backup execution |
| `app/Services/StoreRestoreService.php` | **Modified** | Integrated capacity preflight in dryRun and executeRestore |
| `app/Console/Commands/SystemRestoreCommand.php` | **Modified** | Displayed dual-device capacity diagnostics in CLI preflight output |
| `tests/Feature/FilesystemCapacityServiceTest.php` | **Created** | 18 comprehensive automated tests for Gate 3.3.4 |

---

## 6. SECURITY & RELIABILITY CONSIDERATIONS

1. **Path Traversal & Symlink Escapes:**
   - `resolveCanonicalDirectory()` rejects any path containing `../` or `..\`.
   - Symlinks are resolved to canonical targets and inspected. Broken or escaping symlinks throw `PathSecurityException`.
2. **Fail-Closed Design:**
   - If `stat()` fails, `disk_free_space()` fails, or the target directory is unreadable/inaccessible, the inspection fails closed (`valid => false`).
3. **No Automatic File Deletions:**
   - Preflight strictly verifies capacity; it never deletes files, cleans user uploads, or modifies business records to free space.
4. **Shared Lock Invariant:**
   - The shared lock file `system_restore_writer.lock` is never unlinked or replaced.
5. **Information Exposure Safeguards:**
   - Ordinary store restore API responses receive structured success/failure without exposing internal host filesystem paths. Administrative CLI and super-admin preflights receive device counts and capacity summaries.
6. **Advisory Nature (No TOCTOU Assumption):**
   - Preflight capacity verification is advisory. Runtime disk write error handling (`FilesystemDurabilityException`) remains active throughout file streaming and promotion.

---

## 7. REMAINING LIMITATIONS

1. **Single Physical Device in Docker:**
   - In the local Docker development container, all directories reside on the same virtiofs mount. Testing dual-device topologies with different device IDs relies on the injectable test seam (`setInspectorDriver`). Physical multi-disk validation will occur in production staging.
2. **Non-POSIX Filesystems:**
   - On systems where `df -i` is unavailable or returns 0/negative inodes, inode checking is gracefully bypassed (`inodes_supported => false`), relying solely on byte capacity.

---

## 8. PRODUCTION READINESS ASSESSMENT

- **Gate 3.3.4 Implementation:** **COMPLETED**
- **Test Suite Status:** **235 tests, 1,237 assertions, 0 failures across 13 suites**
- **Protected Invariant `stock_movements.id=3234`:** **VALID & UNTOUCHED**
- **Production Deployment Status:** **NOT APPROVED FOR DEPLOYMENT** (Per strict safety rules, completion of local development gates does not constitute production release authorization; production deployment requires separate formal authorization).
