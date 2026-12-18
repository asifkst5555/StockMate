# STOCKMATE — GATE 3.3.3 FINAL DEEP FAILURE-PATH VERIFICATION REPORT

**Document ID:** `SM-GATE-333-FINAL-DEEP-VERIFY-01`  
**Execution Timestamp:** `2026-11-27T23:57:00+06:00`  
**Target Environment:** Local Docker (`digital_inventory_pos_app`, `digital_inventory_pos_mysql`)  
**Production URL:** `https://stockmate.pnextmedia.com` (Preserved & Untouched)  
**Status:** **PASSED / COMPLETE**

---

## 1. EXECUTIVE SUMMARY

Gate 3.3.3 unified locking across all backup and restore entry points has undergone **deep failure-path verification** and **true multi-process cross-isolation testing**.

The verification specifically targeted two operational dimensions identified in the previous security audit:
1. **Mid-Restoration Lifecycle Failure Safety**: Verifying that `StoreRestoreService::executeRestore()` releases the system-wide shared lock (`RestoreWriterLock`) under failure modes occurring deep within the restore execution pipeline—specifically during active database transaction execution (Phase 4) and during post-commit media promotion (Phase 6), rather than merely during pre-execution archive inspection.
2. **True Multi-Process Quiescence Blocking**: Verifying via separate Operating System processes (invoking real PHP CLI sub-processes utilizing OS kernel `flock`) that active system quiescence (`TYPE_RESTORE`) immediately and non-blockingly rejects incoming store operations (`TYPE_BACKUP`), and that upon quiescence release, store operations immediately regain lock access without lock file recreation, stale file descriptors, or inode corruption.

All verifications passed with 100% compliance. The complete 12-suite regression test suite executed cleanly with **217 tests** and **1,181 assertions** passing with zero failures. The protected invariant `stock_movements.id = 3234` was confirmed completely untampered and mathematically valid.

---

## 2. DEEP FAILURE-PATH ANALYSIS & VERIFICATION

### 2.1 Restore Lifecycle Phasing in `StoreRestoreService`

The `StoreRestoreService::executeRestore()` lifecycle executes through seven sequential phases:
- **Phase 1: Preflight & Acquisition**:
  - `validatePreflight()`
  - `$this->lock->acquire($restoreUid, RestoreWriterLock::TYPE_RESTORE)`
- **Phase 2: Archive Inspection & Integrity Verification**:
  - `$manifest = $this->inspectArchive($zipFilePath, $targetStore)`
- **Phase 3: Pre-Restore Safety Snapshot & Media Staging**:
  - `$snapshotBackup = $this->backupService->createBackup($targetStore, $user, "Pre-restore snapshot...")`
  - Media extraction to isolated `$stagingDir`
- **Phase 4: Database Transaction Loop**:
  - `DB::beginTransaction(); $inRestoreTransaction = true;`
  - Iteration through `self::RESTORE_ORDER` (`base_units`, `units`, `brands`, ...) with safe merge duplicate skipping and `DB::table($tableName)->insert($cleanRecord)`
- **Phase 5: Database Commit**:
  - `DB::commit();`
- **Phase 6: Media Promotion**:
  - Loop over `$stagedFiles` promoting into `public/uploads/{subPath}` with symlink escape detection (`SEC-05`)
- **Phase 7: Finalization & Audit**:
  - Clean up staging directory and record `StoreRestoreAudit`

### 2.2 In-Transaction Database Failure Testing

In `tests/Feature/UnifiedBackupRestoreLockMutualExclusionTest.php`:
- **Test:** `test_store_restore_releases_lock_after_database_or_media_failure`
- **Mechanism:**
  - A real backup ZIP archive is generated for Store A.
  - A dynamic query listener (`DB::listen`) is registered to detect queries targeting `base_units` while inside an active database transaction (`DB::transactionLevel() > 0`).
  - While inside the transaction, the test verifies that `$lock->isAcquired()` is `true` and lock type is `RestoreWriterLock::TYPE_RESTORE`.
  - The listener injects a catastrophic `\PDOException("Simulated catastrophic SQL error during table restoration")`.
  - The exception triggers the outer `catch (Exception $e)` block in `StoreRestoreService`:
    - Database transaction is rolled back via `DB::rollBack()`.
    - Temporary staging media directory is destroyed.
    - Error is logged and failure audit record is created.
  - The outer `finally` block executes:
    - `$this->lock->release();`
- **Verification Assertions:**
  - `PDOException` is caught by caller.
  - `$lock->isAcquired()` on service instance is confirmed `false`.
  - A completely independent `RestoreWriterLock` instance immediately and successfully acquires `TYPE_RESTORE` on `$this->testLockPath`.
  - The lock file inode before and after the failure is strictly identical (`$inodeBefore === $inodeAfter`), proving the lock file was neither unlinked nor replaced.

### 2.3 Post-Commit Media Promotion Failure Testing

In `tests/Feature/UnifiedBackupRestoreLockMutualExclusionTest.php`:
- **Test:** `test_store_restore_releases_lock_after_media_promotion_failure`
- **Mechanism:**
  - A valid store backup archive is created.
  - A media file `media/brand_image/symlink_test.png` is injected into the ZIP archive and registered in `manifest.json` with valid SHA-256 hash.
  - A malicious symlink pointing to `/etc/passwd` is created at destination `public/uploads/brand_image/symlink_test.png`.
  - Database restoration executes and commits (`DB::commit()`).
  - Media promotion phase commences: `StoreRestoreService` line 683 detects the symlink destination escape and throws `AccessDeniedHttpException("Destination path escape detected: symlink at ...")`.
  - The outer `finally` block executes:
    - `$this->lock->release();`
- **Verification Assertions:**
  - `AccessDeniedHttpException` is caught by caller.
  - `$lock->isAcquired()` is confirmed `false`.
  - An independent `RestoreWriterLock` instance immediately acquires `TYPE_RESTORE`.
  - The lock file inode is preserved identically.

---

## 3. TRUE MULTI-PROCESS ISOLATION VERIFICATION

In `tests/Feature/RestoreWriterLockProcessIsolationTest.php`:
- **Test:** `test_cross_process_quiescence_blocks_store_operation`
- **Mechanism:**
  - **Process A (Simulated System Quiescence / Restore)**:
    - Spawned via Symfony `Process(['php', '-r', ...])`.
    - Bootstraps `vendor/autoload.php` in a distinct OS process.
    - Successfully acquires `RestoreWriterLock` on `$testLockPath` with `TYPE_RESTORE`.
    - Signals readiness by creating `signal_ready.txt` and enters a waiting loop.
  - **Process B (Simulated Store Operation)**:
    - Spawned in another distinct OS process while Process A is actively holding the lock.
    - Attempts non-blocking acquisition of `$testLockPath` with `TYPE_BACKUP`.
    - The OS kernel flock returns `EAGAIN / EWOULDBLOCK`.
    - Process B immediately detects lock contention and outputs `STORE_BLOCKED`.
  - **Parent Process Verification**:
    - Confirms Process B exited with `STORE_BLOCKED`.
    - Removes `signal_ready.txt`, allowing Process A to release the lock and exit cleanly (code 0).
  - **Process C (Post-Quiescence Store Operation)**:
    - Spawned in a new process after Process A has terminated.
    - Attempts acquisition with `TYPE_BACKUP`.
    - Successfully acquires lock and outputs `STORE_ACQUIRED`.
  - **Filesystem Integrity Check**:
    - The filesystem inode of `$testLockPath` is compared before, during, and after cross-process contention.
    - Inode remains strictly constant across all OS processes.

---

## 4. REGRESSION SUITE VERIFICATION

All 12 feature test suites were executed sequentially inside the local Docker container (`digital_inventory_pos_app`):

| # | Test Suite | Tests | Assertions | Status | Execution Time |
|---|---|:---:|:---:|:---:|:---:|
| 1 | `UnifiedBackupRestoreLockMutualExclusionTest` | 19 | 73 | **PASS** | 0.58s |
| 2 | `RestoreWriterLockProcessIsolationTest` | 3 | 16 | **PASS** | 0.41s |
| 3 | `StoreBackupAndRestoreTest` | 15 | 41 | **PASS** | 0.75s |
| 4 | `StoreBackupSecurityHardeningTest` | 9 | 35 | **PASS** | 0.51s |
| 5 | `SystemRestoreOperationalQuiescenceTest` | 62 | 360 | **PASS** | 5.02s |
| 6 | `SystemRestoreRecoveryCliAndPreflightTest` | 26 | 83 | **PASS** | 4.15s |
| 7 | `SystemBackupRestoreLockMutualExclusionTest` | 10 | 34 | **PASS** | 0.30s |
| 8 | `SystemRestoreMediaPromotionTest` | 14 | 56 | **PASS** | 0.33s |
| 9 | `MediaStagingServiceTest` | 28 | 66 | **PASS** | 0.50s |
| 10 | `SystemBackupFeatureTest` | 12 | 32 | **PASS** | 118.58s |
| 11 | `SystemBackupSecurityTest` | 4 | 18 | **PASS** | 60.05s |
| 12 | `SystemBackupHardeningTest` | 15 | 367 | **PASS** | 60.08s |
| **TOTAL** | **12 Suites** | **217** | **1,181** | **PASS** | **~251s** |

---

## 5. PROTECTED INVARIANT INTEGRITY

Verification was performed via Laravel Tinker:
```php
app(\App\Services\SystemRestorePreflightService::class)->validateProtectedInvariant();
```

Result:
```php
[
  "valid" => true,
  "id" => 3234,
  "canonical_hash" => "3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58",
  "product_verified" => true,
  "warehouse_verified" => true
]
```

- **Invariant Record:** `stock_movements.id = 3234`
- **Status:** Valid, untampered, and fully preserved.
- **Canonical Hash:** Matches expected canonical hash exactly.

---

## 6. STRICT BOUNDARY ADHERENCE CHECKLIST

- [x] Local Docker environment only (`digital_inventory_pos_app`, `digital_inventory_pos_mysql`).
- [x] Absolutely NO production access or Hostinger interactions (`https://stockmate.pnextmedia.com`).
- [x] NO actual restore executions; `--force` remains non-executing.
- [x] NO destructive database operations, migrations, or schema modifications.
- [x] Zero Git commits, pushes, resets, or branch checkouts.
- [x] Preserved `.env`, uploads, backups, and business records.
- [x] Invariant `stock_movements.id = 3234` intact.
- [x] Gate 3.3.4 was NOT started. Execution halted for user review.
