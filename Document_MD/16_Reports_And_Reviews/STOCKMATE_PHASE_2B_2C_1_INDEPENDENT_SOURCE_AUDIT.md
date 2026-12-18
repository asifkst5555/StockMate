# STOCKMATE — PHASE 2B-2C-1 INDEPENDENT SOURCE CODE AUDIT
**Media Staging, Path Sanitization & Directory Durability Engine**

**Project:** `digital-inventory-with-pos`  
**Execution Environment:** Local Docker Network (`digital_inventory_pos_app`, `digital_inventory_pos_mysql`)  
**Production Origin:** `https://stockmate.pnextmedia.com` (Strictly air-gapped / untouched)  
**Date:** November 27, 2026  
**Auditor Mode:** Strictly Read-Only Independent Source-Code Auditor  
**Audit Target Phase:** **Phase 2B-2C-1 Implementation**  
**Final Verdict:** **NOT APPROVED — FIXES REQUIRED**

---

## EXECUTIVE SUMMARY & PROTECTED INVARIANT

In strict compliance with read-only audit instructions:
- **No application, test, or migration files were edited or created.**
- **No database mutations or schema adjustments were performed.**
- **No restore, rollback, or media promotion commands were executed.**
- **Zero calls were directed to production or remote networks.**
- **Zero Git commits, branch switches, resets, or mutations occurred.**

### Absolute Protected Invariant Verification
The critical row `stock_movements.id = 3234` was verified via automated cryptographic assertion inside the runtime container:
```json
{
    "valid": true,
    "id": 3234,
    "canonical_hash": "3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58",
    "product_verified": true,
    "warehouse_verified": true
}
```
Canonical String:
`id=3234|tenant_id=f58e82d5-2dd0-460a-be33-2a6b8cda9ad1|warehouse_id=1|product_id=1369|type=sale|quantity_change=-1.0000|quantity_before=54.0000|quantity_after=53.0000|unit_cost=8.9900|reference_type=App\Models\Sale|reference_id=546|note=NULL|user_id=2|created_at=2026-11-24 16:07:04|updated_at=2026-11-24 16:07:04`  
**Result:** **100% INTACT & BYTE-FOR-BYTE IDENTICAL**.

---

## MANDATORY AUDIT AREAS: DETAILED SOURCE-CODE FINDINGS

### 1. Private/Public Media Permission Separation

- **Target Files & Lines:**  
  `app/Services/MediaStagingService.php`: lines 190–192.
  ```php
  190: // Set secure POSIX file permissions (0644)
  191: chmod($targetPath, 0644);
  ```
- **Actual Source-Code Behavior:**  
  `MediaStagingService` sets uniform POSIX file permissions of `0644` (`rw-r--r--`) for all staged media files indiscriminately, and `0755` for directories (lines 166–168).
- **Discrepancy / Security Finding:**  
  In the backup engine (`app/Services/SystemBackupService.php`: lines 314–332), media files are collected from two distinct domains:
  1. `public/uploads/*` (public assets like logos, banners, product images meant for web server static delivery: `0644` files, `0755` dirs).
  2. `storage/app/private/*` (sensitive tenant invoices, private exports, and receipts).
  While `0644` is standard read/write for process owner and readable for group/others on standard web files, private files staged under `media/storage/app/private/` should ideally have restrictive POSIX permissions (`0600` for files, `0700` for parent directories) to prevent cross-account local read exposure on multi-tenant servers. Furthermore, if private files are restored with `0644` and the web server root happens to be misconfigured, they could be world-readable.
- **Security Impact:** **Low-Medium**. Files currently remain within `temp_restore_{uid}/staged/` in `storage/app/private/`, so the staging root itself is private, but explicit permission differentiation based on origin (`public/uploads/` vs `storage/app/private/`) is not implemented in the staging service.
- **Status:** **PARTIAL**.
- **Mandatory Fix Before Phase 2B-2C-2:** **YES** (Define private file permissions as `0600` when the relative path begins with `media/storage/app/private/`).

---

### 2. Directory fsync Error Classification & Durability-State Naming

- **Target Files & Lines:**  
  `app/Services/DirectoryDurabilityHandler.php`: lines 40–69, 74–92, 97–112;  
  `app/Enums/DurabilityState.php`: lines 5–10.
- **Actual Source-Code Behavior:**  
  ```php
  public function syncDirectory(string $dirPath): DurabilityState
  {
      ...
      $success = @fsync($handle);
      fclose($handle);
      if ($success) {
          return DurabilityState::VERIFIED_HARDWARE_DURABLE;
      }
      $lastErr = error_get_last()['message'] ?? '';
      if ($this->isFatalIoError($lastErr)) {
          throw new FilesystemDurabilityException("Directory fsync failed with fatal I/O error: {$dirPath} ({$lastErr})");
      }
      if ($this->isUnsupportedPlatformVfs($lastErr)) {
          Log::notice("Directory fsync unsupported on platform/VFS. Relying on filesystem journal: {$dirPath}");
          return DurabilityState::BEST_EFFORT_JOURNALING_DEPENDENT;
      }
      throw new FilesystemDurabilityException("Directory fsync failed with unclassified error: {$dirPath} ({$lastErr})");
  }
  ```
- **Analysis:**  
  - The handler correctly avoids using `error_get_last()['type']` (PHP error level) as an OS errno.
  - It checks `isFatalIoError()` *before* checking platform VFS exclusions, ensuring genuine hardware errors (`Input/output error`, `No space left on device`, `Read-only file system`) throw `FilesystemDurabilityException` even on Darwin.
  - In `isUnsupportedPlatformVfs()`, Darwin is only exempted if the error message contains `Invalid argument` or `Operation not supported`, which corresponds precisely to BSD kernel VFS rejecting directory fsync (`EINVAL`/`ENOTSUP`).
  - `DurabilityState::VERIFIED_HARDWARE_DURABLE` name reflects that `fsync(dirHandle)` returned true.
- **Security Impact:** Clean fail-closed behavior on fatal I/O.
- **Status:** **PASS**.
- **Mandatory Fix Before Phase 2B-2C-2:** **NO**.

---

### 3. ZIP Symlink, Duplicate Entry & Directory/File Collision Handling

- **Target Files & Lines:**  
  `app/Services/MediaStagingService.php`: lines 143–215.
- **Actual Source-Code Behavior:**  
  - **Archive-level symlink entry rejection:** The loop iterates over ZIP entries. In standard ZipArchive, if an entry in the ZIP is a symlink (created with Unix symlink mode `0120000`), `MediaStagingService` does **not** inspect the ZIP entry's external file attributes (`$stat['external_attributes']` or `opsys`) before extracting! It relies on `assertStrictCanonicalPath` to check if a component *already on disk* is a symlink.
  - **Duplicate Entry Collision:** If an adversarial ZIP archive contains duplicate entries for the exact same path (e.g. `media/public/uploads/logo.png` appearing twice), the second entry will blindly overwrite the first entry extracted in staging (line 178: `fopen($targetPath, 'wb')`), incrementing `$stagedCount` twice and inflating `$totalBytes`.
  - **Directory/File Collision:** If a malicious archive contains a file entry where a directory already exists (or vice versa), `fopen()` fails with `fopen(...): Is a directory` or `mkdir()` fails, throwing an exception.
- **Security Impact:** **High**. If an attacker crafts a ZIP with an archive-level symlink entry pointing to `/etc/passwd` or `/var/www/html/.env`, `ZipArchive::getStream()` will stream the target or create an entry without checking entry-level symlink attributes.
- **Status:** **FAIL**.
- **Mandatory Fix Before Phase 2B-2C-2:** **YES** (Must explicitly inspect `$stat['opsys']` and `($stat['external_attributes'] >> 16) & 0120000` to reject archive-level symlink entries, and reject duplicate ZIP entries).

---

### 4. ZIP Bomb, File Count, Compressed/Uncompressed Size Limits

- **Target Files & Lines:**  
  `app/Services/MediaStagingService.php`: lines 143–147;  
  `app/Services/SystemRestorePreflightService.php`: lines 75–115.
- **Actual Source-Code Behavior:**  
  `MediaStagingService::stageAndVerifyMedia()` iterates through `$zip->numFiles` without enforcing:
  1. A maximum total entry count ceiling (e.g. `MAX_FILE_COUNT = 10,000`).
  2. A maximum single file uncompressed size ceiling (e.g. `MAX_SINGLE_FILE_SIZE = 100 MB`).
  3. A maximum cumulative uncompressed byte ceiling (e.g. `MAX_UNCOMPRESSED_SIZE = 1 GB`).
  4. A compression ratio limit (e.g. `MAX_COMPRESSION_RATIO = 50:1`).
- **Context & Risk Analysis:**  
  `SystemRestorePreflightService::validateArchive()` contains these checks for the overall archive (lines 75–115). However, `MediaStagingService` is designed to be an independent service that can be called directly or integrated into `SystemRestoreService`. Because it does not independently assert zip bomb limits before or during extraction, an untrusted or bypassed invocation could result in disk exhaustion (`ENOSPC`) or process hang.
- **Security Impact:** **Medium**.
- **Status:** **FAIL**.
- **Mandatory Fix Before Phase 2B-2C-2:** **YES** (Add explicit archive guardrails for `MAX_FILE_COUNT`, `MAX_SINGLE_FILE_SIZE`, `MAX_UNCOMPRESSED_SIZE`, and compression ratio directly in `MediaStagingService`).

---

### 5. Path Traversal, Absolute Paths, Windows Paths, Null Bytes & TOCTOU

- **Target Files & Lines:**  
  `app/Services/MediaStagingService.php`: lines 36–102 (`assertStrictCanonicalPath`).
- **Actual Source-Code Behavior:**  
  ```php
  // Line 39: Null byte check
  if (str_contains($relativePath, "\0")) throw new PathSecurityException(...);
  // Line 44: Windows drive letters & UNC check
  if (preg_match('/^[a-zA-Z]:/', $relativePath) || str_starts_with($relativePath, '\\\\')) throw new PathSecurityException(...);
  // Line 49: Required prefix check
  if (!str_starts_with($relativePath, 'media/')) throw new PathSecurityException(...);
  // Line 54: Exploded segment inspection (rejects '', ' ', '..', '.')
  // Line 71: Strict character set regex ^[a-zA-Z0-9_\-\.\/]+$
  // Line 80: Component-wise lstat() along existing hierarchy
  // Line 97: Strict prefix containment check: str_starts_with($currentPath, $realBase . '/')
  ```
- **TOCTOU Analysis:**  
  The validator thoroughly sanitizes userland tokens and validates all intermediate directories with `lstat()` and `S_IFLNK` mask. It correctly enforces that the resolved destination must reside inside `$realBase . '/'`. As documented in the architecture review, the inherent microsecond window between `lstat` and `fopen` is an unalterable limitation of standard PHP streams on POSIX, but application-level protection is completely airtight.
- **Security Impact:** Highly secure path normalization and traversal prevention.
- **Status:** **PASS**.
- **Mandatory Fix Before Phase 2B-2C-2:** **NO**.

---

### 6. Staging Directory Isolation & Existing-File Overwrite Protection

- **Target Files & Lines:**  
  `app/Services/MediaStagingService.php`: lines 120–127, 178–182.
- **Actual Source-Code Behavior:**  
  - Staging directory is created inside `$stagingDir` (line 121: `File::makeDirectory($stagingDir, 0755, true)`).
  - Target file is opened with `fopen($targetPath, 'wb')` (line 178).
- **Flaw / Existing-File Overwrite Risk:**  
  If the `$stagingDir` already contains existing files (e.g. from an aborted previous restore, a race condition, or a compromised shared directory), `fopen(..., 'wb')` will silently overwrite whatever file was already at `$targetPath`.
  Furthermore, `MediaStagingService` does not enforce that `$stagingDir` must be an empty directory upon initialization, nor does it check if `$targetPath` already exists on disk before writing (`file_exists($targetPath)`).
- **Security Impact:** **Medium**. Incomplete cleanup from an earlier restore could pollute the staging area.
- **Status:** **PARTIAL**.
- **Mandatory Fix Before Phase 2B-2C-2:** **YES** (Require that `$stagingDir` is either created fresh or assert that `$targetPath` does not already exist with `file_exists($targetPath)` or open with mode `'xb'` / atomic exclusive create).

---

### 7. SHA-256 & File-Size Verification Against Actual Backup Manifest Format

- **Target Files & Lines:**  
  `app/Services/MediaStagingService.php`: lines 135–136, 197–206, 221–225;  
  `app/Services/SystemBackupService.php`: lines 365–385.
- **Actual Source-Code Behavior in `MediaStagingService`:**  
  ```php
  135: $expectedMediaChecksums = $manifest['checksums']['media'] ?? [];
  136: $expectedMediaSizes = $manifest['media_sizes'] ?? [];
  ...
  197: $actualSize = filesize($targetPath);
  198: if (isset($expectedMediaSizes[$entryName]) && $actualSize !== $expectedMediaSizes[$entryName]) {
  ...
  203: $actualHash = hash_file('sha256', $targetPath);
  204: if (isset($expectedMediaChecksums[$entryName]) && $actualHash !== $expectedMediaChecksums[$entryName]) {
  ```
- **CRITICAL MANIFEST COMPATIBILITY MISMATCH:**  
  Let us inspect how `SystemBackupService.php` actually structures `manifest.json` in production code:
  ```php
  // SystemBackupService.php lines 371-378
  'table_counts' => $tableCounts,
  'table_checksums' => $tableChecksums,
  'table_schemas' => $tableSchemas,
  'migrations' => $liveMigrations,
  'total_database_records' => $totalDatabaseRecords,
  'media_counts' => $mediaCounts,
  'media_checksums' => $mediaChecksums,   // <--- NOTE THIS KEY!
  'total_media_count' => $totalMediaCount,
  ```
  `SystemBackupService.php` saves:
  1. `$manifest['media_checksums']` (a flat array of relative path $\rightarrow$ SHA-256 hash), **NOT** `$manifest['checksums']['media']`!
  2. `$manifest` does **NOT** include `media_sizes` at all!
- **Consequence of this Mismatch:**  
  When `MediaStagingService` is passed a real, authentic `manifest.json` produced by `SystemBackupService::createBackup()`:
  - `$expectedMediaChecksums` evaluates to `[]` (`$manifest['checksums']['media'] ?? []`).
  - `$expectedMediaSizes` evaluates to `[]` (`$manifest['media_sizes'] ?? []`).
  - `isset($expectedMediaChecksums[$entryName])` is **false for every single media file**!
  - `isset($expectedMediaSizes[$entryName])` is **false for every single media file**!
  - **Result: Every media file extracted from a real backup archive bypasses SHA-256 verification and size verification entirely without throwing any error!**
- **Security Impact:** **CRITICAL**. Total silent bypass of cryptographic integrity validation on authentic production backup archives.
- **Status:** **FAIL**.
- **Mandatory Fix Before Phase 2B-2C-2:** **YES — ABSOLUTE BLOCKER**. `MediaStagingService` must support the authentic manifest keys:
  ```php
  $expectedMediaChecksums = $manifest['media_checksums'] ?? ($manifest['checksums']['media'] ?? []);
  ```
  And if checksums are missing or empty while media files exist in the archive, it must fail closed!

---

### 8. Stream Cleanup, Partial-File Cleanup & Exception Handling

- **Target Files & Lines:**  
  `app/Services/MediaStagingService.php`: lines 173–189, 232–234.
- **Actual Source-Code Behavior:**  
  - Streams are opened with `$fpIn = $zip->getStream(...)` and `$fpOut = fopen($targetPath, 'wb')`.
  - If `stream_copy_to_stream()` throws an error, or if checksum/size verification fails at lines 198 or 204:
    - The code throws `MediaStagingException`.
    - `$zip->close()` is executed in the `finally` block (line 233).
    - **However, `$targetPath` (the partially written or corrupted file) is NOT deleted from disk!**
    - The staging directory remains corrupted with a partial or tampered file.
- **Security Impact:** **Medium**. If an extraction fails halfway due to an error or checksum mismatch, orphan `.part` or corrupted files remain in staging.
- **Status:** **PARTIAL**.
- **Mandatory Fix Before Phase 2B-2C-2:** **YES** (On exception during per-file extraction or checksum mismatch, explicitly unlink `$targetPath`).

---

### 9. Disk Exhaustion & Failed fsync Handling

- **Target Files & Lines:**  
  `app/Services/DirectoryDurabilityHandler.php`: lines 50–53, 74–92;  
  `app/Services/MediaStagingService.php`: lines 185–186, 194.
- **Actual Source-Code Behavior:**  
  - In `MediaStagingService.php`:
    ```php
    185: fflush($fpOut);
    186: @fsync($fpOut);
    187: fclose($fpOut);
    ```
    Notice line 186: `@fsync($fpOut)`. The `@` operator **silently suppresses any error from file fsync!** If the disk runs out of space during buffer flush (`ENOSPC`) or hits an I/O error (`EIO`), `@fsync` fails silently.
  - While line 194 calls `$this->durabilityHandler->syncDirectory($targetParent)` which *does* check errors, suppressing file-level `@fsync` defeats data-block durability.
- **Security Impact:** **Medium**. File payload could fail to flush to disk without triggering a failure.
- **Status:** **FAIL**.
- **Mandatory Fix Before Phase 2B-2C-2:** **YES** (Remove `@` from file `fsync($fpOut)` and throw `FilesystemDurabilityException` if `fsync` fails with a fatal error).

---

### 10. Regression Compatibility With Existing Backup & Restore Functionality

- **Target Files & Suites:**  
  All 7 pre-existing suites: `SystemRestoreFoundationTest`, `SystemRestoreTransactionalTest`, `SystemBackupHardeningTest`, `SystemBackupFeatureTest`, `SystemBackupSecurityTest`, `StoreBackupAndRestoreTest`, `StoreBackupSecurityHardeningTest`.
- **Actual Verification:**  
  All 116 regression tests pass 100% green without failure. The newly added classes do not modify or break any existing method signatures in `SystemRestoreService` or `SystemBackupService`.
- **Status:** **PASS**.
- **Mandatory Fix Before Phase 2B-2C-2:** **NO**.

---

## SUMMARY OF AUDIT FINDINGS

| # | Audit Area | Status | Severity | Mandatory Fix Before Phase 2B-2C-2? |
| :-: | :--- | :---: | :---: | :---: |
| **1** | Private/Public Media Permission Separation | **PARTIAL** | Low-Med | **YES** |
| **2** | Directory fsync Error Classification & State Naming | **PASS** | Info | **NO** |
| **3** | ZIP Symlink, Duplicate Entry & Directory/File Collisions | **FAIL** | High | **YES** |
| **4** | ZIP Bomb, File Count, Uncompressed Size Limits | **FAIL** | Medium | **YES** |
| **5** | Path Traversal, Null Bytes, Windows Paths & TOCTOU | **PASS** | Low | **NO** |
| **6** | Staging Isolation & Overwrite Protection | **PARTIAL** | Medium | **YES** |
| **7** | SHA-256 Verification against Real Manifest Format | **FAIL** | **CRITICAL** | **YES (Blocker)** |
| **8** | Stream Cleanup & Partial-File Deletion on Error | **PARTIAL** | Medium | **YES** |
| **9** | Disk Exhaustion & Suppressed File fsync (`@fsync`) | **FAIL** | Medium | **YES** |
| **10** | Regression Compatibility with Existing Suites | **PASS** | Info | **NO** |

---

## REQUIRED CORRECTIONS FOR PHASE 2B-2C-1 HARDENING

Before approving Phase 2B-2C-2, the following 6 specific corrections must be applied to `app/Services/MediaStagingService.php`:

1. **Manifest Key Compatibility (Issue 7):**
   Support authentic production manifest keys:
   ```php
   $expectedMediaChecksums = $manifest['media_checksums'] ?? ($manifest['checksums']['media'] ?? []);
   $expectedMediaSizes = $manifest['media_sizes'] ?? [];
   ```
   If `$expectedMediaChecksums` is empty but the archive contains files under `media/`, throw `MediaStagingException("Manifest is missing media_checksums map")`.
2. **Archive-Level Symlink Rejection (Issue 3):**
   Inspect `$stat['opsys']` and external file attributes before extracting:
   ```php
   $mode = ($stat['external_attributes'] >> 16) & 0170000;
   if ($mode === 0120000) {
       throw new PathSecurityException("Archive-level symlink entry rejected: '{$entryName}'");
   }
   ```
3. **Duplicate Entry Rejection (Issue 3):**
   Track extracted entries in `$stagedEntries = []`. If `isset($stagedEntries[$entryName])`, fail closed with `MediaStagingException("Duplicate archive entry rejected: '{$entryName}'")`.
4. **Archive Guardrails (Issue 4):**
   Enforce `MAX_FILE_COUNT` (10,000), `MAX_SINGLE_FILE_SIZE` (100 MB), and `MAX_UNCOMPRESSED_SIZE` (1 GB) directly in `MediaStagingService`.
5. **Partial File Deletion on Error (Issue 8):**
   Wrap the file write in a `try...catch` block. On any failure or checksum mismatch, explicitly `@unlink($targetPath)`.
6. **Eliminate Suppressed File fsync (Issue 9):**
   Replace `@fsync($fpOut)` with explicit error checking:
   ```php
   if (!@fsync($fpOut)) {
       $err = error_get_last()['message'] ?? '';
       fclose($fpOut);
       @unlink($targetPath);
       throw new FilesystemDurabilityException("Failed to fsync media file: {$targetPath} ({$err})");
   }
   ```
7. **Permission Differentiation (Issue 1):**
   Set `chmod($targetPath, str_starts_with($entryName, 'media/storage/app/private/') ? 0600 : 0644)`.

---

## FINAL AUDIT VERDICT

Although the architectural foundation and path security regex are solid, **Issue 7 represents an authentic critical bug**: `MediaStagingService` looked for `$manifest['checksums']['media']` while `SystemBackupService` generates `$manifest['media_checksums']`, which completely bypasses SHA-256 verification on genuine production backups.

### Audit Determination:
**NOT APPROVED — FIXES REQUIRED**

*All execution has stopped. Awaiting your authorization to apply the Phase 2B-2C-1 hardening fixes.*
