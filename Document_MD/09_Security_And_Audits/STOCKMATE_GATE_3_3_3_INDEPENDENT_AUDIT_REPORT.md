# STOCKMATE — GATE 3.3.3 INDEPENDENT SECURITY AUDIT REPORT
## UNIFIED LOCKING ACROSS ALL BACKUP & RESTORE ENTRY POINTS

**Project:** StockMate Inventory & POS (`digital-inventory-with-pos`)  
**Repository:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Target:** Gate 3.3.3 Unified Locking Implementation & Verification  
**Audit Mode:** STRICT READ-ONLY INDEPENDENT AUDIT  
**Audit Timestamp:** 2026-11-27T17:31:00Z  
**Auditor Verdict:** **PASS WITH CONDITIONS**  

---

## 1. Executive Summary & Verdict

An exhaustive, read-only forensic audit of Gate 3.3.3 ("Unified Locking Across All Backup & Restore Entry Points") was performed against the actual implementation source code, controllers, service layers, test suites, and Docker execution environment.

### Verdict: PASS WITH CONDITIONS
- **Core Security Mechanism:** **PASSED**. All four operations (`System Backup`, `System Restore`, `Store Backup`, `Store Restore`) now share the exact same physical advisory lock file (`/var/www/html/storage/app/private/locks/system_restore.lock`) and enforce kernel-level non-blocking exclusive flock (`LOCK_EX | LOCK_NB`). No backup or restore operation can bypass another.
- **Controller Error Handling:** **PASSED**. Lock conflicts and operational quiescence collisions map cleanly to `HTTP 423 Locked` without leaking filesystem paths, stack traces, or process identifiers.
- **Nested Pre-Restore Execution:** **PASSED**. Both system and store restores execute automated pre-restore snapshots without deadlocks or premature lock release.
- **Protected Invariant:** **PASSED**. Ledger entry `stock_movements.id = 3234` is validated intact with the canonical SHA-256 hash `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`.
- **Conditions / Required Remediation:**
  1. **Condition 1 (Audit 3 — Missing Test Coverage):** While exception-safe lock release is explicitly tested for `StoreBackupService`, there is currently no dedicated test asserting that `StoreRestoreService::executeRestore()` releases `RestoreWriterLock` when an exception occurs during the database restoration loop or media promotion.
  2. **Condition 2 (Audit 4 — Quiescence Race Window):** A minute time-of-check to time-of-use (TOCTOU) window exists between evaluating the operational quiescence state and acquiring the lock. Although this window is safely bounded by the shared lock, registering store operations as active writers or acquiring the lock before checking quiescence would provide mathematical closure.

---

## 2. Audit 1 — Actual Shared Lock Verification

### Source Code Inspection:
1. **Lock Inode Consistency:**
   - In container execution:
     ```php
     [
       'SystemBackupService'  => '/var/www/html/storage/app/private/locks/system_restore.lock',
       'SystemRestoreService' => '/var/www/html/storage/app/private/locks/system_restore.lock',
       'StoreBackupService'   => '/var/www/html/storage/app/private/locks/system_restore.lock',
       'StoreRestoreService'  => '/var/www/html/storage/app/private/locks/system_restore.lock',
     ]
     ```
   - All four services default to `app(RestoreWriterLock::class)`, which resolves to the identical persistent lock path:
     `storage_path('app/private/locks/system_restore.lock')`.
2. **Flock Exclusion Semantics:**
   - In `app/Services/RestoreWriterLock.php` (line 53):
     `if (!flock($handle, LOCK_EX | LOCK_NB)) { fclose($handle); return false; }`
   - Linux kernel `flock` treats `LOCK_EX` as mutually exclusive regardless of the userland `$type` parameter (`TYPE_BACKUP` vs `TYPE_RESTORE`). A process requesting `TYPE_BACKUP` is physically blocked at the kernel VFS layer if another process holds `TYPE_RESTORE`, and vice versa.
3. **Non-Blocking Guarantee:**
   - The bitwise mask `LOCK_EX | LOCK_NB` ensures zero process blocking or HTTP request hangs; conflicting calls return `false` immediately within microseconds.
4. **Inode Preservation:**
   - In `RestoreWriterLock.php` (lines 80-105), `release()` uses `ftruncate($handle, 0)` and `flock($handle, LOCK_UN)` followed by `fclose()`. The file is **never unlinked**, preventing inode race conditions.

---

## 3. Audit 2 — Nested Lock Reuse Verification

### Code Inspection:
1. **Store Restore → Store Backup (`StoreRestoreService.php` lines 453-475):**
   ```php
   // Outer restore acquires TYPE_RESTORE
   if (!$this->lock->acquire($restoreUid, RestoreWriterLock::TYPE_RESTORE)) {
       throw new RuntimeException("Store restore conflict...");
   }
   $acquiredLock = true;
   ...
   // Inner backup service called
   $snapshotBackup = $this->backupService->createBackup(...);
   ```
2. **Same-Process Nested Lock Re-Use (`StoreBackupService.php` lines 124-133):**
   ```php
   $acquiredLock = false;
   if ($this->lock->isAcquired()) {
       // Already held by this process/instance (e.g., pre-restore snapshot inside executeRestore)
   } else {
       if (!$this->lock->acquire($backupUid, RestoreWriterLock::TYPE_BACKUP)) {
           throw new RuntimeException("Store backup conflict...");
       }
       $acquiredLock = true;
   }
   ```
3. **Premature Release Immunity:**
   - In `StoreBackupService::createBackup()`, line 249:
     ```php
     finally {
         if ($acquiredLock) {
             $this->lock->release();
         }
     }
     ```
   - Because `$acquiredLock` is `false` during nested execution, an exception inside `createBackup()` **does not release** the outer lock held by `StoreRestoreService`.
   - The outer lock remains held until `StoreRestoreService::executeRestore()` reaches its own outer `finally` block (line 777).
4. **Cross-Process Exploitation:**
   - `RestoreWriterLock::isAcquired()` is an in-memory boolean property tied to the specific PHP object instance in the current process memory. An external process or HTTP thread possesses a distinct memory space where `isAcquired()` is `false`, forcing it into the kernel `flock` check which rejects it.

---

## 4. Audit 3 — Exception-Safe Release Verification

### Code Inspection:
1. **Store Backup Exception Safety (`StoreBackupService.php` line 249):**
   - Verified. The `finally` block guards `this->lock->release()`.
   - Tested in `UnifiedBackupRestoreLockMutualExclusionTest::test_store_backup_releases_lock_on_exception()`: A catastrophic extraction failure cleanly unholds the lock and allows subsequent acquisitions.
2. **Store Restore Exception Safety (`StoreRestoreService.php` lines 768-784):**
   - Verified in code. The outer `try ... catch ... finally` block wraps the entire lifecycle and guarantees:
     ```php
     finally {
         if (isset($zip) && $zip instanceof ZipArchive) { @$zip->close(); }
         if (isset($acquiredLock) && $acquiredLock) {
             try { $this->lock->release(); } catch (\Throwable $lockEx) {}
         }
     }
     ```
3. **Missing Test Finding (Condition 1):**
   - While `StoreBackupService` has an explicit test for exception-safe lock release, `StoreRestoreService` does not have a dedicated test in `UnifiedBackupRestoreLockMutualExclusionTest` specifically verifying that an exception midway through database insertion or media promotion releases `RestoreWriterLock`.

---

## 5. Audit 4 — Quiescence Race Condition Analysis

### Sequence Inspection:
```
Step 1: Check operational quiescence (RestoreOperationalGuard::isQuiescingOrQuiesced())
Step 2: Acquire kernel flock (RestoreWriterLock::acquire())
Step 3: Execute operation
```

### Race Analysis:
- **Scenario:** Can a system restore initiate quiescence between Step 1 and Step 2?
  - `RestoreOperationalGuard::quiesce()` begins by acquiring `RestoreWriterLock` (`TYPE_RESTORE`) at line 568 of `RestoreOperationalGuard.php`.
  - If a Store operation is between Step 1 and Step 2 when `quiesce()` runs:
    - `quiesce()` acquires the lock first.
    - The Store operation reaches Step 2 and calls `acquire()`.
    - `flock()` immediately fails (`false`).
    - The Store operation throws a conflict `RuntimeException` and aborts before performing any file or database mutations.
- **Scenario:** Can a Store operation start while a system restore is already active?
  - If the system is in `QUIESCING`, `QUIESCED`, `RESUMING`, or `RECOVERY_REQUIRED`, Step 1 catches it immediately and rejects the store operation.
- **Minor Architectural Observation (Condition 2):**
  - In `StoreBackupService` and `StoreRestoreService`, if Step 2 (acquiring `RestoreWriterLock`) were performed before or atomically with Step 1, the check-then-lock gap would be completely eliminated. However, because both quiescence and restore require `RestoreWriterLock`, the kernel lock acts as an absolute barrier preventing concurrent writes.

---

## 6. Audit 5 — Controller Error Mapping Verification

### Code Inspection in `app/Http/Controllers/API/StoreBackupController.php`:
1. **Lines 163-170 (`store` method):**
   ```php
   } catch (\RuntimeException $e) {
       if (str_contains($e->getMessage(), 'conflict') || str_contains($e->getMessage(), 'quiescence')) {
           return $this->sendError('System backup or restore is currently in progress. Please retry shortly.', 423);
       }
       return $this->sendError('Failed to create store backup: ' . $e->getMessage(), 500);
   }
   ```
2. **Lines 264-271 (`restore` method):**
   ```php
   } catch (\RuntimeException $e) {
       if (str_contains($e->getMessage(), 'conflict') || str_contains($e->getMessage(), 'quiescence')) {
           return $this->sendError('System backup or restore is currently in progress. Please retry shortly.', 423);
       }
       return $this->sendError('Restore execution failed: ' . $e->getMessage(), 500);
   }
   ```
3. **Assessment:**
   - **Correct Status Code:** 423 (Locked) is returned when conflict or quiescence is detected.
   - **No Information Disclosure:** The internal lock paths (`/var/www/html/...`), process IDs, and UUIDs are not leaked; a clean user-facing string is returned.
   - **Unrelated Exceptions:** An unrelated `RuntimeException` (e.g., zip corrupt, disk read error) falls through to the HTTP 500 handler and is not falsely masked as HTTP 423.
   - **Authorization & Validation:** Authorization checks (`Role::ADMIN`, tenant ownership) and request validation execute prior to service invocation.

---

## 7. Audit 6 — Test Evidence Breakdown

The 15 dedicated tests in `UnifiedBackupRestoreLockMutualExclusionTest` and supporting suites were analyzed:

1. **True Cross-Process Tests:**
   - Verified in `tests/Feature/RestoreWriterLockProcessIsolationTest.php`:
     - `test_true_cross_process_mutual_exclusion`: Uses Symfony `Process` to spawn separate OS PHP processes verifying that Process B is rejected via kernel flock while Process A holds the lock.
     - `test_process_termination_automatically_releases_kernel_flock`: Spawns an external PHP process, forcibly kills it (`SIGKILL`), and verifies the kernel releases the flock descriptor.
2. **Service Integration & Inode Tests:**
   - Tests 1 through 12 in `UnifiedBackupRestoreLockMutualExclusionTest` instantiate independent `RestoreWriterLock` instances operating on the physical lock file, verifying that kernel flock rejections trigger the expected service-level domain exceptions.
3. **Mocked / Unit Tests:**
   - Test 13 in `UnifiedBackupRestoreLockMutualExclusionTest` utilizes an anonymous class extending `StoreBackupService` to simulate mid-extraction failure, verifying `finally` release semantics.
4. **End-to-End Regression Tests:**
   - All 12 regression suites (212 tests, 1,126 assertions) passed with 0 failures and 0 errors.

---

## 8. Audit 7 — Protected Invariant Validation

**Target:** `stock_movements.id = 3234`  
**Expected SHA-256:** `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`  

**Command Executed:**
```bash
docker exec digital_inventory_pos_app php artisan tinker --execute="dump(app(\App\Services\SystemRestorePreflightService::class)->validateProtectedInvariant());"
```

**Output:**
```
array:5 [
  "valid" => true
  "id" => 3234
  "canonical_hash" => "3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58"
  "product_verified" => true
  "warehouse_verified" => true
]
```
- **Integrity Status:** **100% VALID & MATCHED**. The protected business record has suffered zero modifications.

---

## 9. Findings & Required Conditions

| Finding ID | Severity | Description | Line Reference |
| :--- | :---: | :--- | :--- |
| **FINDING-333-01** | Low | Missing dedicated test in `UnifiedBackupRestoreLockMutualExclusionTest` specifically validating that `StoreRestoreService::executeRestore()` releases `RestoreWriterLock` when an exception is thrown during restore execution. | `tests/Feature/UnifiedBackupRestoreLockMutualExclusionTest.php` |
| **FINDING-333-02** | Low | In `StoreBackupService` and `StoreRestoreService`, operational quiescence check occurs immediately before lock acquisition. While kernel flock prevents concurrent restore writes, inverting the order or making it atomic would be mathematically cleaner. | `app/Services/StoreBackupService.php#L108-L133`, `app/Services/StoreRestoreService.php#L448-L460` |

---

## 10. Audit Closure Confirmation

- **No Code Modifications:** This audit was strictly read-only. Zero files were edited or created other than this report.
- **No Git State Changes:** Zero commits, pushes, resets, or branch changes.
- **No Database Schema Changes:** Zero migrations were executed.
- **No Production Operations:** Hostinger production was completely untouched.
- **No Actual Restore Executions:** `--force` remains strictly non-executing.
- **Next Phase:** Gate 3.3.4 has not been started.
