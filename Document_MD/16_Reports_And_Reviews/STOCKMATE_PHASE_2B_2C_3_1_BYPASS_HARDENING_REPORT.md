# STOCKMATE — PHASE 2B-2C-3.1 BYPASS HARDENING REPORT
## Verification of Pre-Restore Snapshot Lock Hardening

**Date:** 2026-11-27  
**Project:** `digital-inventory-with-pos`  
**Target:** Phase 2B-2C-3.1 Lock Hardening Verification  
**Environment:** Local Docker (`digital_inventory_pos_app`)  

---

## 1. Summary of Changes Applied

1. **`app/Services/SystemBackupService.php`:**
   - Eliminated fallback to passive disk metadata (`getActiveLockMetadata()`).
   - Replaced caller-controlled bypass authorization with active in-memory descriptor verification:
     ```php
     if (
         !$this->lock->isAcquired() ||
         $this->lock->getLockType() !== RestoreWriterLock::TYPE_RESTORE ||
         empty($restoreUid) ||
         !hash_equals((string) $this->lock->getOwnerUid(), (string) $restoreUid)
     ) {
         throw new RuntimeException("Unauthorized backup bypass: 'is_pre_restore_snapshot' is strictly restricted to an active restore-owned lock context.");
     }
     ```
2. **`app/Services/SystemRestoreService.php`:**
   - In the constructor, `SystemRestoreService` passes its own verified `RestoreWriterLock` instance to `SystemBackupService`:
     ```php
     $this->writerLock = $writerLock ?? new RestoreWriterLock();
     $this->backupService = $backupService ?? new SystemBackupService($this->writerLock);
     ```
   - In `createRecoverySnapshot()`, passes the current `$restoreUid` directly to `createBackup()`.
3. **`tests/Feature/SystemBackupRestoreLockMutualExclusionTest.php`:**
   - Added `test_stale_lock_metadata_cannot_authorize_bypass` (asserts that stale metadata left on disk after a simulated process crash cannot authorize an unacquired service instance).
   - Added `test_separate_process_instance_cannot_hijack_active_restore_bypass` (asserts that a separate service instance with its own unacquired handle fails closed even while another process holds an active restore lock).
   - Expanded total tests in suite from 7 to 9.

---

## 2. Test Execution Evidence

All test suites were executed inside Docker container `digital_inventory_pos_app`:

### A. Mutual Exclusion & Bypass Security Suite
**Command:**
```bash
docker exec digital_inventory_pos_app php -d memory_limit=512M vendor/bin/phpunit tests/Feature/SystemBackupRestoreLockMutualExclusionTest.php
```
**Output:**
```
PHPUnit 9.6.27 by Sebastian Bergmann and contributors.

.........                                                           9 / 9 (100%)

Time: 00:00.264, Memory: 36.00 MB

OK (9 tests, 29 assertions)
```

### B. True Cross-Process Isolation Suite
**Command:**
```bash
docker exec digital_inventory_pos_app vendor/bin/phpunit tests/Feature/RestoreWriterLockProcessIsolationTest.php
```
**Output:**
```
PHPUnit 9.6.27 by Sebastian Bergmann and contributors.

..                                                                  2 / 2 (100%)

Time: 00:00.299, Memory: 28.00 MB

OK (2 tests, 9 assertions)
```

### C. Media Promotion & Journal Regression Suite
**Command:**
```bash
docker exec digital_inventory_pos_app vendor/bin/phpunit tests/Feature/SystemRestoreMediaPromotionTest.php
```
**Output:**
```
PHPUnit 9.6.27 by Sebastian Bergmann and contributors.

..............                                                    14 / 14 (100%)

Time: 00:00.302, Memory: 34.00 MB

OK (14 tests, 56 assertions)
```

### D. Media Staging Regression Suite
**Command:**
```bash
docker exec digital_inventory_pos_app vendor/bin/phpunit tests/Feature/MediaStagingServiceTest.php
```
**Output:**
```
PHPUnit 9.6.27 by Sebastian Bergmann and contributors.

............................                                      28 / 28 (100%)

Time: 00:00.423, Memory: 36.00 MB

OK (28 tests, 66 assertions)
```

### E. Store Backup & Hardening Regression Suites
**Command:**
```bash
docker exec digital_inventory_pos_app vendor/bin/phpunit tests/Feature/StoreBackupAndRestoreTest.php && \
docker exec digital_inventory_pos_app vendor/bin/phpunit tests/Feature/StoreBackupSecurityHardeningTest.php
```
**Output:**
```
PHPUnit 9.6.27 by Sebastian Bergmann and contributors.

...............                                                   15 / 15 (100%)

Time: 00:00.657, Memory: 42.50 MB

OK (15 tests, 41 assertions)

PHPUnit 9.6.27 by Sebastian Bergmann and contributors.

.........                                                           9 / 9 (100%)

Time: 00:00.529, Memory: 38.00 MB

OK (9 tests, 35 assertions)
```

---

## 3. Protected Invariant Forensic Status

- **Row ID:** `stock_movements.id = 3234`
- **Expected SHA-256:** `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`
- **Computed Post-Hardening SHA-256:** `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`
- **Status:** **VALID: TRUE (100% Intact and Unmodified)**

---

## 4. Scope Compliance Confirmation

- **Production Access:** None (Hostinger untouched).
- **Destructive Database Ops:** None executed.
- **Git State:** Clean; zero commits, pushes, branch changes, or resets.
- **Protected Row 3234:** Verified unchanged before and after.
- **Phase 3.2 Gate:** Stopped; Phase 3.2 has **not** been started.
