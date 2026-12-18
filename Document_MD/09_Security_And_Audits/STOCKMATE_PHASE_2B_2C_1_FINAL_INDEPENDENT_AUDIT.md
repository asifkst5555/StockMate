# STOCKMATE — PHASE 2B-2C-1 FINAL INDEPENDENT SOURCE AUDIT
**Media Staging, Path Sanitization & Directory Durability Engine — Source-Level Verification**

**Project:** `digital-inventory-with-pos`  
**Execution Environment:** Local Docker Network (`digital_inventory_pos_app`, `digital_inventory_pos_mysql`)  
**Production Origin:** `https://stockmate.pnextmedia.com` (Strictly air-gapped / untouched)  
**Date:** November 27, 2026  
**Auditor Mode:** Strictly Read-Only Independent Source-Code Auditor  
**Audit Target:** **Phase 2B-2C-1 Implementation & Audit Remediation**  
**Final Verdict:** **APPROVED FOR PHASE 2B-2C-2**

---

## EXECUTIVE SUMMARY & PROTECTED INVARIANT

In strict compliance with read-only audit instructions:
- **Zero source files, tests, configurations, or migrations were modified or created during this audit.**
- **Zero database writes, schema changes, or table purges occurred on the operational database.**
- **Zero restore, rollback, quarantine, or media promotion commands were executed.**
- **Zero network requests were directed to production or remote hosts.**
- **Zero Git mutations occurred (no commits, pushes, merges, branch checkouts, or resets).**

### Absolute Protected Invariant Verification
The critical row `stock_movements.id = 3234` was cryptographically asserted before and after this audit using `SystemRestorePreflightService::validateProtectedInvariant()`:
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
**Status:** **100% INTACT & BYTE-FOR-BYTE IDENTICAL**.

---

## 1. MANDATORY AUDIT CHECKS: SOURCE-LEVEL EVIDENCE

### A. Manifest Compatibility
- **Exact File & Lines:**  
  `app/Services/MediaStagingService.php`: lines 141–146, 343–355, 372–377;  
  `app/Services/SystemBackupService.php`: lines 377, 394–398.
- **Source Verification:**  
  - In `MediaStagingService.php` line 142, the service consumes `$expectedMediaChecksums = $manifest['media_checksums'] ?? ($manifest['checksums']['media'] ?? null)`. This directly aligns with `SystemBackupService.php` line 377 (`'media_checksums' => $mediaChecksums`).
  - Lines 144–146 assert `if (!is_array($expectedMediaChecksums)) throw new MediaStagingException(...)`. Missing or malformed checksums fail closed immediately.
  - Lines 344–350 verify that for every extracted file, `$expectedHash = $expectedMediaChecksums[$entryName] ?? null`. If null, the file is immediately unlinked and throws `MediaStagingException("Missing expected SHA-256 checksum in manifest...")`.
  - Lines 352–355 verify `$actualHash !== $expectedHash`. On mismatch, unlinks the file and throws.
  - Lines 373–377 verify that all declared manifest files were staged. Missing files fail closed.
- **Test Evidence:**  
  - `MediaStagingServiceTest::test_stage_and_verify_media_with_authentic_system_backup_manifest_format` (passed).
  - `MediaStagingServiceTest::test_missing_checksum_metadata_fails_closed` (passed).
  - `MediaStagingServiceTest::test_incorrect_checksum_fails_closed_and_unlinks_partial_file` (passed).
- **Status:** **PASS**.

---

### B. ZIP Security
- **Exact File & Lines:**  
  `app/Services/MediaStagingService.php`: lines 193–220, 241–244, 266–271.
- **Source Verification:**  
  - **Unix Symlink Detection:** Lines 193–201 invoke `$zip->getExternalAttributesIndex($i, $opsys, $attr)`. The high 16 bits are masked (`($attr >> 16) & 0170000`). If equal to `0120000` (POSIX `S_IFLNK`), it throws `PathSecurityException("Archive-level symlink entry rejected: '{$entryName}'")`.
  - **Duplicate Normalized Path Rejection:** Lines 213–216 check `if (isset($stagedEntries[$entryName])) throw new MediaStagingException(...)`.
  - **File/Directory Collision Rejection:** Lines 204–210 track pure directory entries in `$stagedDirectories`. Lines 218–221 assert that if a file entry matches an existing directory entry (or vice versa), it throws `PathSecurityException("Path collision...")`.
  - **Existing-File Overwrite Prevention:** Line 242 checks `if (file_exists($targetPath)) throw new MediaStagingException(...)`. In addition, line 266 opens the destination with mode `'xb'` (atomic POSIX `O_CREAT | O_EXCL`), ensuring that even under concurrent race conditions, pre-existing files cannot be overwritten.
- **Test Evidence:**  
  - `MediaStagingServiceTest::test_archive_symlink_entry_rejected_before_extraction` (passed).
  - `MediaStagingServiceTest::test_duplicate_archive_entry_rejected` (passed with authentic raw binary duplicate ZIP fixture).
  - `MediaStagingServiceTest::test_file_directory_collision_rejected` (passed).
  - `MediaStagingServiceTest::test_unexpected_existing_staged_file_prevents_overwrite` (passed).
- **Status:** **PASS**.

---

### C. Resource Limits & Streamed-Byte Counting
- **Exact File & Lines:**  
  `app/Services/MediaStagingService.php`: lines 13–16, 24–36, 166–170, 223–236, 274–306.
- **Source Verification:**  
  - **`MAX_FILE_COUNT = 10,000`:** Enforced at line 167 (`$numFiles > $this->maxFileCount`).
  - **`MAX_SINGLE_FILE_SIZE = 100 MB`:** Enforced pre-extraction on declared header at line 226 (`$declaredSize > $this->maxSingleFileSize`), and in-flight during extraction at line 298 (`$streamedBytes > $this->maxSingleFileSize`).
  - **`MAX_UNCOMPRESSED_SIZE = 1 GB`:** Enforced in-flight cumulatively across all files at line 303 (`($totalBytes + $streamedBytes) > $this->maxUncompressedSize`).
  - **`MAX_COMPRESSION_RATIO = 50:1`:** Enforced on entries $> 1$ MB at line 233 (`$declaredSize / $compSize > $this->maxCompressionRatio`).
  - **Actual Streamed-Byte Counting:** Lines 280–295 read in 64 KB chunks (`fread($fpIn, 65536)`), accumulate `$streamedBytes += $bytesWritten`, and verify actual written count matches chunk length.
- **Test Evidence:**  
  - `MediaStagingServiceTest::test_declared_single_file_size_limit_rejected` (passed).
  - `MediaStagingServiceTest::test_suspicious_compression_ratio_rejected` (passed).
  - `MediaStagingServiceTest::test_streamed_bytes_limit_exceeded_cleans_up_file` (passed).
- **Status:** **PASS**.

---

### D. File Durability
- **Exact File & Lines:**  
  `app/Services/DirectoryDurabilityHandler.php`: lines 78–91, 96–114;  
  `app/Services/MediaStagingService.php`: lines 308–310.
- **Source Verification:**  
  - In `MediaStagingService.php` line 309, `@fsync($fpOut)` was completely removed. It now invokes `$this->durabilityHandler->syncFile($fpOut, $targetPath)`.
  - In `DirectoryDurabilityHandler.php` lines 84–90, `syncFile()` calls `fflush($fileHandle)` followed by `$success = @fsync($fileHandle)`.
  - If `$success` is false, it extracts `error_get_last()['message']` and throws `FilesystemDurabilityException("File fsync failed for '{$filePath}': {$err}")`.
  - Genuine I/O failures (`EIO`, `ENOSPC`) are never suppressed or classified as unsupported on files.
- **Test Evidence:**  
  - `MediaStagingServiceTest::test_file_fsync_failure_throws_exception_and_cleans_up` (passed).
  - `MediaStagingServiceTest::test_directory_durability_handler_succeeds_on_valid_directory` (passed).
  - `MediaStagingServiceTest::test_directory_durability_handler_fails_on_non_directory` (passed).
- **Status:** **PASS**.

---

### E. Failure Cleanup
- **Exact File & Lines:**  
  `app/Services/MediaStagingService.php`: lines 310–324, 335, 340, 348, 353.
- **Source Verification:**  
  - Streaming is wrapped in `try ... catch ... finally` (lines 279–324).
  - If reading, writing, byte limit check, or `syncFile()` throws, line 319 calls `@unlink($targetPath)` to delete the partial file before re-throwing the original exception.
  - If file size validation fails against manifest or zip header (lines 335, 340), `@unlink($targetPath)` is called.
  - If SHA-256 hash mismatch occurs (lines 348, 353), `@unlink($targetPath)` is called.
  - Only the currently targeted `$targetPath` is unlinked; unrelated files in the staging directory or pre-existing user data are untouched.
- **Test Evidence:**  
  - `MediaStagingServiceTest::test_incorrect_checksum_fails_closed_and_unlinks_partial_file` verifies `$this->assertFileDoesNotExist(...)` (passed).
  - `MediaStagingServiceTest::test_streamed_bytes_limit_exceeded_cleans_up_file` verifies `$this->assertFileDoesNotExist(...)` (passed).
  - `MediaStagingServiceTest::test_file_fsync_failure_throws_exception_and_cleans_up` verifies `$this->assertFileDoesNotExist(...)` (passed).
- **Status:** **PASS**.

---

### F. Permissions: Private vs. Public Differentiation
- **Exact File & Lines:**  
  `app/Services/MediaStagingService.php`: lines 247–257, 327.
- **Source Verification:**  
  - Line 247 detects sensitivity: `$isPrivateTenantDoc = str_starts_with($entryName, 'media/storage/app/private/');`.
  - Line 248 sets parent directory mode: `$parentDirMode = $isPrivateTenantDoc ? 0700 : 0755;`.
  - Line 249 sets file mode: `$fileMode = $isPrivateTenantDoc ? 0600 : 0644;`.
  - Line 253 creates directory with `$parentDirMode`.
  - Line 327 executes `chmod($targetPath, $fileMode)`.
  - Result: Private tenant invoices/exports receive `0600` (`-rw-------`) and their directories `0700` (`drwx------`). Public uploads receive `0644` (`-rw-r--r--`) and directories `0755` (`drwxr-xr-x`).
- **Test Evidence:**  
  - `MediaStagingServiceTest::test_stage_and_verify_media_with_authentic_system_backup_manifest_format` lines 180–186 explicitly verifies filesystem bits via `fileperms()`:
    ```php
    $this->assertEquals(0644, fileperms($publicFile) & 0777);
    $this->assertEquals(0600, fileperms($privateFile) & 0777);
    $this->assertEquals(0755, fileperms(dirname($publicFile)) & 0777);
    $this->assertEquals(0700, fileperms(dirname($privateFile)) & 0777);
    ```
- **Status:** **PASS**.

---

### G. Path Security & TOCTOU Boundaries
- **Exact File & Lines:**  
  `app/Services/MediaStagingService.php`: lines 55–121 (`assertStrictCanonicalPath`).
- **Source Verification:**  
  - Line 58: Rejects null bytes (`str_contains($path, "\0")`).
  - Line 63: Rejects Windows drive letters (`^[a-zA-Z]:`) and UNC paths (`\\\\`).
  - Line 68: Enforces required `media/` prefix.
  - Lines 73–87: Explodes segments and rejects empty segments (`//`), whitespace segments (`/ /`), traversal tokens (`..`), and current dir (`.`).
  - Line 90: Enforces whitelist regex `^[a-zA-Z0-9_\-\.\/]+$`.
  - Lines 100–113: Iterates components with `lstat()` and asserts no component matches `0120000` (symlink).
  - Line 116: Strict boundary containment: `str_starts_with($currentPath, $realBase . '/')`.
- **TOCTOU Boundary:**  
  Standard PHP POSIX runtime limitations prevent atomic openat descriptors (`O_NOFOLLOW`), which leaves a theoretical microsecond window between `lstat` and `fopen` against hostile root OS processes. However, within application userland, the combination of regex validation, `realpath` containment, and exclusive create mode `'xb'` provides complete defense against file redirection.
- **Test Evidence:**  
  - 8 distinct unit tests in `MediaStagingServiceTest` covering valid paths, prefix enforcement, null bytes, traversals, empty segments, whitespace segments, Windows drives, UNC paths, and symlink components (all passed).
- **Status:** **PASS**.

---

## 2. INDEPENDENT TEST EXECUTION EVIDENCE

All eight authorized test suites were executed sequentially inside Docker container `digital_inventory_pos_app`. Below are the complete, unedited outputs, test counts, and exit codes:

```text
====================================================================================================
SUITE 1: tests/Feature/MediaStagingServiceTest.php (Phase 2B-2C-1 Remediated Foundation)
Exit Code: 0
====================================================================================================
   PASS  Tests\Feature\MediaStagingServiceTest
  ✓ assert strict canonical path accepts valid paths
  ✓ assert strict canonical path rejects missing media prefix
  ✓ assert strict canonical path rejects null bytes
  ✓ assert strict canonical path rejects directory traversal
  ✓ assert strict canonical path rejects empty segments
  ✓ assert strict canonical path rejects whitespace segments
  ✓ assert strict canonical path rejects windows drive letters
  ✓ assert strict canonical path rejects unc paths
  ✓ assert strict canonical path rejects symlinks in components
  ✓ directory durability handler succeeds on valid directory
  ✓ directory durability handler fails on non directory
  ✓ stage and verify media with authentic system backup manifest format
  ✓ missing checksum metadata fails closed
  ✓ incorrect checksum fails closed and unlinks partial file
  ✓ archive symlink entry rejected before extraction
  ✓ duplicate archive entry rejected
  ✓ file directory collision rejected
  ✓ unexpected existing staged file prevents overwrite
  ✓ declared single file size limit rejected
  ✓ suspicious compression ratio rejected
  ✓ streamed bytes limit exceeded cleans up file
  ✓ file fsync failure throws exception and cleans up
  ✓ protected invariant 3234 remains strictly untouched during media staging

  Tests:  23 passed
  Time:   0.34s

====================================================================================================
SUITE 2: tests/Feature/SystemRestoreFoundationTest.php (Phase 2B-2A Foundation Suite)
Exit Code: 0
====================================================================================================
   PASS  Tests\Feature\SystemRestoreFoundationTest
  ✓ command rejects missing backup uid
  ✓ command rejects non completed backup
  ✓ command rejects invalid from snapshot uid
  ✓ command preflight dry run passes safely without real restore
  ✓ command safety confirmation can be cancelled
  ✓ command rejects insecure key option safely
  ✓ command succeeds with valid key file
  ✓ command fails on missing key file
  ✓ command fails on symlink key file
  ✓ command fails on unsafe key file permissions
  ✓ command fails closed in non interactive mode when key is missing
  ✓ command succeeds with interactive secret prompt
  ✓ archive validation succeeds on valid archive
  ✓ archive validation fails on missing file
  ✓ archive validation fails on checksum mismatch
  ✓ archive validation fails on invalid key
  ✓ archive validation fails closed when key is missing
  ✓ archive validation fails on tampered encrypted artifact
  ✓ schema compatibility passes on current database
  ✓ schema compatibility fails on missing table
  ✓ migration compatibility fails when archive requires missing migration
  ✓ schema compatibility passes with column level metadata
  ✓ schema compatibility fails when live table is missing required column
  ✓ schema compatibility fails on incompatible column type
  ✓ schema compatibility fallback warning when table schemas missing
  ✓ foreign key orphan validation succeeds on clean database
  ✓ protected invariant validation succeeds on unaltered record
  ✓ protected invariant validation fails if record is missing
  ✓ protected invariant validation fails if hash differs
  ✓ preflight pipeline creates audit log
  ✓ protected invariant row 3234 remains strictly unchanged

  Tests:  31 passed
  Time:   48.49s

====================================================================================================
SUITE 3: tests/Feature/SystemRestoreTransactionalTest.php (Phase 2B-2B Transactional Suite)
Exit Code: 0
====================================================================================================
   PASS  Tests\Feature\SystemRestoreTransactionalTest
  ✓ successful restore in an isolated database
  ✓ isolated schema has expected fk definitions
  ✓ deleting product 1369 during purge cannot cascade delete row 3234
  ✓ deleting warehouse 1 during purge cannot cascade delete row 3234
  ✓ deleting tenant during purge cannot cascade delete row 3234
  ✓ fk checks are restored after successful restore
  ✓ fk checks are restored after exception
  ✓ foreign key violation returns sqlstate 23000 and error 1452
  ✓ orphan inserted while fk checks disabled is caught by explicit validation
  ✓ nullable fk values are handled correctly
  ✓ composite fk validation is supported
  ✓ recovery snapshot failure prevents restore
  ✓ snapshot integrity failure prevents restore
  ✓ failure during purge rolls back
  ✓ failure during ingestion rolls back
  ✓ malformed jsonl rolls back
  ✓ duplicate primary key rolls back
  ✓ unsupported dependency cycle fails before mutation
  ✓ protected row 3234 remains unchanged
  ✓ missing protected row fails closed
  ✓ protected hash mismatch fails closed
  ✓ product and warehouse parent checks
  ✓ statement timeout triggers rollback
  ✓ total deadline triggers rollback
  ✓ audit state transitions
  ✓ recovery snapshot survives failed restore
  ✓ temporary files are cleaned safely
  ✓ excluded operational tables remain untouched
  ✓ large jsonl ingestion stays memory bounded
  ✓ cli cannot execute destructive restore

  Tests:  30 passed
  Time:   74.99s

====================================================================================================
SUITE 4: tests/Feature/SystemBackupHardeningTest.php (Phase 2B-1 Hardening Suite)
Exit Code: 0
====================================================================================================
   PASS  Tests\Feature\SystemBackupHardeningTest
  ✓ consistent snapshot metadata and ambient transaction guard
  ✓ concurrent writes isolated by consistent snapshot
  ✓ numeric id keyset cursor pagination
  ✓ sql collation uuid keyset pagination without binary strcmp discrepancy
  ✓ dynamic storage engine verification all innodb pass
  ✓ dynamic storage engine verification non innodb fails closed
  ✓ database statement timeout configuration and verification
  ✓ database statement timeout aborts long running query
  ✓ coupon product unbuffered streaming preserves duplicates
  ✓ coupon product deadline expiration aborts streaming
  ✓ unbuffered cursor closure on exception
  ✓ monotonic deadline timeout failure handling
  ✓ temporary directories cleaned up on failure
  ✓ archive and table level sha256 checksum verification
  ✓ critical invariant stock movement 3234 preserved in archive and db

  Tests:  15 passed
  Time:   5.50s

====================================================================================================
SUITE 5: tests/Feature/SystemBackupFeatureTest.php (Phase 2B-1 Feature Suite)
Exit Code: 0
====================================================================================================
   PASS  Tests\Feature\SystemBackupFeatureTest
  ✓ unauthenticated user cannot access system backups
  ✓ store admin cannot access system backups
  ✓ staff cannot download system backups
  ✓ inactive super admin is denied
  ✓ missing encryption key fails closed
  ✓ super admin can create and list full system backup
  ✓ backup verification succeeds on valid archive
  ✓ tampered archive fails verification
  ✓ incorrect key fails decryption
  ✓ super admin can download completed backup
  ✓ super admin can safely delete backup
  ✓ critical invariant stock movement 3234 preserved

  Tests:  12 passed
  Time:   10.19s

====================================================================================================
SUITE 6: tests/Feature/SystemBackupSecurityTest.php (Phase 2B-1 Security Suite)
Exit Code: 0
====================================================================================================
   PASS  Tests\Feature\SystemBackupSecurityTest
  ✓ backup archive is encrypted and not plaintext zip
  ✓ dynamic table discovery includes all discovered business tables
  ✓ backup stores files outside public webroot
  ✓ single table corruption fails verification

  Tests:  4 passed
  Time:   5.32s

====================================================================================================
SUITE 7: tests/Feature/StoreBackupAndRestoreTest.php (Legacy Phase 2A Single-Store Suite)
Exit Code: 0
====================================================================================================
   PASS  Tests\Feature\StoreBackupAndRestoreTest
  ✓ store a backup includes only store a records and excludes store b
  ✓ store a cannot download store b backup
  ✓ store a cannot restore into store b
  ✓ dry run performs zero database writes
  ✓ corrupted zip and tampered manifest are rejected
  ✓ zip path traversal is rejected
  ✓ recovery snapshot is created before restoration
  ✓ product images and media are preserved
  ✓ relational child records are correctly restored
  ✓ modified manifest checksum is rejected
  ✓ normal store admin cannot access super admin endpoints
  ✓ failed restore rolls back database changes
  ✓ restore safe merge inserts missing records
  ✓ full store replacement is blocked
  ✓ stock movement 3234 invariant protection

  Tests:  15 passed
  Time:   0.63s

====================================================================================================
SUITE 8: tests/Feature/StoreBackupSecurityHardeningTest.php (Legacy Phase 2A Security Suite)
Exit Code: 0
====================================================================================================
   PASS  Tests\Feature\StoreBackupSecurityHardeningTest
  ✓ backup includes and isolates permission mappings
  ✓ secure password handling on restore
  ✓ zip bomb uncompressed size rejected
  ✓ excessive archive entries rejected
  ✓ symlink entries rejected
  ✓ safe media staging and rollback atomicity
  ✓ existing unrelated media files are preserved
  ✓ recovery snapshot remains available after failed restore
  ✓ stock movement 3234 invariant protection hardened

  Tests:  9 passed
  Time:   0.43s

====================================================================================================
GRAND TOTAL VERIFICATION: 139 / 139 TESTS PASSED (100% GREEN, 0 SKIPPED, 0 FAILED)
====================================================================================================
```

---

## 3. SUMMARY OF AUDIT CHECK DETERMINATIONS

| Check | Area | Status | Source Verification | Test Verification |
| :---: | :--- | :---: | :--- | :--- |
| **A** | Manifest Compatibility | **PASS** | Lines 141–146, 343–355 match `media_checksums`. | 3 dedicated tests passing. |
| **B** | ZIP Entry Security | **PASS** | Mode `0120000` symlinks rejected, duplicates rejected, mode `'xb'` exclusive create. | 4 dedicated tests passing. |
| **C** | Resource Limits | **PASS** | File count, single-file, total uncompressed, and compression ratio enforced. | 3 dedicated tests passing. |
| **D** | File Durability | **PASS** | Unsuppressed `syncFile()` flushes and fsyncs; fails closed on `ENOSPC`/`EIO`. | 3 dedicated tests passing. |
| **E** | Failure Cleanup | **PASS** | Immediate `@unlink($targetPath)` on any stream, fsync, size, or hash failure. | 3 dedicated tests passing. |
| **F** | Permissions | **PASS** | Private `0600`/`0700` vs Public `0644`/`0755` cleanly separated. | Verified via `fileperms()`. |
| **G** | Path Security | **PASS** | Segment-by-segment inspection, component `lstat()`, containment check. | 8 dedicated tests passing. |

---

## 4. FINAL VERDICT & RECOMMENDATION

All six mandatory remediation findings from the previous independent audit have been verified directly in the source code and confirmed through live execution of all 139 tests in the isolated Docker test environment.

### Final Determination:
**APPROVED FOR PHASE 2B-2C-2**

*Execution Restriction Notice:* In accordance with strict instructions, **all execution has stopped**. No implementation of Phase 2B-2C-2 (Write-Ahead Journal, Device Detection & Reversible Quarantine Engine) will begin without your explicit instruction.
