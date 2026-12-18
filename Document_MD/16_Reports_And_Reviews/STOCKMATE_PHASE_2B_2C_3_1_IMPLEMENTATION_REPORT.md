# STOCKMATE — PHASE 2B-2C-3.1 IMPLEMENTATION REPORT
## Lock Unification Only

**Date:** 2026-11-27  
**Project:** `digital-inventory-with-pos`  
**Phase:** Phase 2B-2C-3.1 (Lock Unification)  
**Environment:** Local Docker (`digital_inventory_pos_app`, `digital_inventory_pos_mysql`)  
**Status:** IMPLEMENTED & VERIFIED  

---

## 1. Executive Summary

Phase 2B-2C-3.1 establishes safe mutual exclusion between System Backup and System Restore operations. 

Prior to this phase, `SystemRestoreService` acquired `RestoreWriterLock` using an exclusive kernel-level advisory lock (`flock(LOCK_EX | LOCK_NB)`), but `SystemBackupService::createBackup()` did not participate in this locking protocol. Consequently, a scheduled or manual backup could run while a restore was in progress, potentially dumping half-purged or inconsistent tables.

In Phase 2B-2C-3.1:
1. `RestoreWriterLock` was enhanced with type awareness (`TYPE_RESTORE`, `TYPE_BACKUP`), structured metadata inspection, and backward-compatible method signatures.
2. `SystemBackupService` now injects `RestoreWriterLock` and acquires an exclusive lock (`LOCK_EX | LOCK_NB`) on `storage/app/private/locks/system_restore.lock` prior to executing any snapshot or discovery.
3. Pre-restore recovery snapshots created by `SystemRestoreService::createRecoverySnapshot()` explicitly signal `is_pre_restore_snapshot => true` to bypass redundant lock re-acquisition and prevent reentrancy deadlocks on separate file handles.
4. Acquisition failures in both backup and restore fail fast with clear, actionable error messages.
5. All locks are guaranteed to be released in `finally` blocks upon success, failure, and unexpected exceptions.
6. The persistent lock file inode is preserved without unlinking, preventing file-descriptor race conditions.
7. Invariant record `stock_movements.id = 3234` was forensically verified unaltered before and after implementation.

---

## 2. Invariant Forensic Verification

The protected invariant row in the operational database was verified before and after implementation:

- **Target Record:** `stock_movements.id = 3234`
- **Canonical Serialization String:**
  ```
  id=3234|tenant_id=f58e82d5-2dd0-460a-be33-2a6b8cda9ad1|warehouse_id=1|product_id=1369|type=sale|quantity_change=-1.0000|quantity_before=54.0000|quantity_after=53.0000|unit_cost=8.9900|reference_type=App\Models\Sale|reference_id=546|note=NULL|user_id=2|created_at=2026-11-24 16:07:04|updated_at=2026-11-24 16:07:04
  ```
- **Expected SHA-256:** `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`
- **Pre-Implementation SHA-256:** `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58` (`VALID: TRUE`)
- **Post-Implementation SHA-256:** `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58` (`VALID: TRUE`)

---

## 3. Architecture & Code Changes

### A. [`app/Services/RestoreWriterLock.php`](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Services/RestoreWriterLock.php)
- **Lock Types:** Added `TYPE_RESTORE = 'restore'` and `TYPE_BACKUP = 'backup'`.
- **Method Signature:** Enhanced `acquire(string $ownerUid, string $type = self::TYPE_RESTORE): bool` (backward-compatible; defaults to `TYPE_RESTORE`).
- **Metadata Serialization:** Writes structured JSON payload recording `owner_uid`, `type`, `pid`, and `acquired_at`.
- **Release Metadata:** Writes `released_uid`, `released_type`, and `released_at` to the file before `LOCK_UN` without unlinking the file.
- **Inspection API:** Added `getActiveLockMetadata(): ?array` to allow administrators and monitoring tools to read lock state without modifying the inode.

### B. [`app/Services/SystemBackupService.php`](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Services/SystemBackupService.php)
- **Dependency Injection:** Added constructor injection for `RestoreWriterLock` (instantiates default persistent inode if omitted).
- **Mutual Exclusion Check:** In `createBackup(User $user, ?string $encryptionKey = null, array $options = [])`:
  - Checks if `options['is_pre_restore_snapshot']` is true.
  - If false (normal manual or scheduled backup), acquires lock with `RestoreWriterLock::TYPE_BACKUP`.
  - If lock is held by an active restore or another backup, throws:  
    `RuntimeException("System backup conflict: Another backup or restore operation is currently active.")`.
- **Guaranteed Cleanup:** Placed `this->lock->release()` inside a `finally` block to ensure locks are cleanly relinquished even if table discovery, JSONL streaming, or encryption throws.

### C. [`app/Services/SystemRestoreService.php`](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Services/SystemRestoreService.php)
- **Ordering Hardening:** Moved `RestoreWriterLock::acquire()` to step 2a, executing before ambient transaction checks.
- **Snapshot Delegation:** Updated `createRecoverySnapshot()` to pass `['is_pre_restore_snapshot' => true]` to `$this->backupService->createBackup()`, preventing deadlocks when the restore process creates its safety snapshot.

### D. [`tests/Feature/SystemBackupRestoreLockMutualExclusionTest.php`](file:///Users/macminim4/Projects/digital-inventory-with-pos/tests/Feature/SystemBackupRestoreLockMutualExclusionTest.php)
- Created dedicated test suite covering:
  - Backup fail-fast when restore lock is active.
  - Restore fail-fast when backup lock is active.
  - Mutual exclusion between concurrent backups.
  - Pre-restore recovery snapshot pass-through.
  - Guaranteed lock release in `finally` block on failure.
  - Inode persistence across acquire and release cycles.

---

## 4. Verification & Test Evidence

All 6 mutual exclusion tests and existing regression test suites passed with 100% success:

1. **`SystemBackupRestoreLockMutualExclusionTest`:** 6 tests, 20 assertions, **PASS (0)**
2. **`SystemRestoreMediaPromotionTest`:** 14 tests, 56 assertions, **PASS (0)**
3. **`MediaStagingServiceTest`:** 28 tests, 66 assertions, **PASS (0)**
4. **`StoreBackupAndRestoreTest`:** 15 tests, 41 assertions, **PASS (0)**
5. **`StoreBackupSecurityHardeningTest`:** 9 tests, 35 assertions, **PASS (0)**
6. **`SystemBackupSecurityTest`:** 4 tests, 18 assertions, **PASS (0)**
7. **`SystemBackupHardeningTest`:** 15 tests, 366 assertions, **PASS (0)**

---

## 5. Limitations & Operational Notes

1. **POSIX Advisory Lock Scope:** Kernel `flock` provides robust, race-free serialization across processes on single-node storage (local ext4, APFS, or single host volume). If multi-server architectures with shared NFS mounts are deployed in the future, distributed locking (e.g. MySQL `GET_LOCK` or Redis) will be required.
2. **Scheduled Backups:** Scheduled backups run via Laravel Console Kernel will now cleanly fail-fast with a logged conflict if a restore is currently executing, rather than corrupting or conflicting with the restore.
