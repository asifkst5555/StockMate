# STOCKMATE — GATE 3.3.3 IMPLEMENTATION REPORT
## UNIFIED LOCKING ACROSS ALL BACKUP & RESTORE ENTRY POINTS

**Project:** StockMate Inventory & POS  
**Repository Path:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Execution Environment:** Local Docker (`digital_inventory_pos_app`, `digital_inventory_pos_mysql`)  
**Production URL:** `https://stockmate.pnextmedia.com` (UNTOUCHED)  
**Implementation Date:** 2026-11-27  
**Gate Status:** IMPLEMENTED, TESTED & VERIFIED  

---

## 1. Executive Summary

Gate 3.3.3 establishes **one unified mutual-exclusion boundary** across all four backup and restore operations in StockMate:
1. **System Backup** (`SystemBackupService`)
2. **System Restore** (`SystemRestoreService`)
3. **Store Backup** (`StoreBackupService`)
4. **Store Restore** (`StoreRestoreService`)

Prior to Gate 3.3.3, `RestoreWriterLock` was integrated solely into `SystemBackupService` and `SystemRestoreService`. Store Admins triggering store-scoped backups (`StoreBackupService::createBackup()`) or store-scoped restores (`StoreRestoreService::executeRestore()`) bypassed `RestoreWriterLock`, creating a concurrency hazard where tenant operations could collide with ongoing system backups or restores.

With Gate 3.3.3:
- Every operation (system-level and store-level) must acquire the shared exclusive advisory kernel lock (`RestoreWriterLock`) before beginning work.
- Every operation holds the lock continuously throughout extraction, database transactions, and archive finalization.
- Every operation releases the lock reliably in `finally` blocks, ensuring exception-safety.
- Nested pre-restore recovery snapshots within both system restores and store restores seamlessly execute under the parent operation's lock without deadlocks.
- Operational quiescence (`RestoreOperationalGuard`) is strictly coordinated: store operations fail closed if the system is in `QUIESCING`, `QUIESCED`, `RESUMING`, or `RECOVERY_REQUIRED`.
- Controller conflicts in `StoreBackupController` map to HTTP 423 Locked with structured JSON error messages.

---

## 2. Files Inspected & Modified

### 2.1 Files Inspected
- `app/Services/RestoreWriterLock.php`
- `app/Services/RestoreOperationalGuard.php`
- `app/Services/SystemBackupService.php`
- `app/Services/SystemRestoreService.php`
- `app/Services/StoreBackupService.php`
- `app/Services/StoreRestoreService.php`
- `app/Http/Controllers/API/StoreBackupController.php`
- `routes/api.php`
- `tests/Feature/SystemBackupRestoreLockMutualExclusionTest.php`
- `tests/Feature/RestoreWriterLockProcessIsolationTest.php`
- `tests/Feature/StoreBackupAndRestoreTest.php`
- `tests/Feature/StoreBackupSecurityHardeningTest.php`

### 2.2 Files Modified
1. `app/Services/StoreBackupService.php`:
   - Injected `RestoreWriterLock` and optional `RestoreOperationalGuard`.
   - Added quiescence check (`isQuiescingOrQuiesced()` and `isResuming()`).
   - Integrated `lock->acquire($backupUid, RestoreWriterLock::TYPE_BACKUP)` with nested lock detection.
   - Guaranteed exception-safe lock release in `finally`.
2. `app/Services/StoreRestoreService.php`:
   - Injected `RestoreWriterLock` and optional `RestoreOperationalGuard`.
   - Synchronized lock and guard instances with inner `StoreBackupService`.
   - Added quiescence check (`isQuiescingOrQuiesced()` and `isResuming()`).
   - Integrated `lock->acquire($restoreUid, RestoreWriterLock::TYPE_RESTORE)` before archive staging and pre-restore snapshot generation.
   - Guaranteed exception-safe lock release in `finally`.
3. `app/Http/Controllers/API/StoreBackupController.php`:
   - Updated `store()` and `restore()` exception handling: caught `RuntimeException` with message matching `'conflict'` or `'quiescence'` and mapped to `HTTP 423 Locked`.
   - Preserved structured error response: `{"success": false, "message": "System backup or restore is currently in progress. Please retry shortly."}`.
4. `tests/Feature/UnifiedBackupRestoreLockMutualExclusionTest.php`:
   - Created dedicated, exhaustive 15-test suite validating all 12 pairwise mutual-exclusion combinations, exception-safe lock release, operational quiescence blocking across all 4 active states, and controller HTTP 423 mapping.

---

## 3. Unified Locking Architecture

### 3.1 Kernel Inode Advisory Locking
All four services utilize the persistent lock file located at:
`/var/www/html/storage/app/private/locks/system_restore.lock` (or test-configured paths).

- The kernel lock is acquired via non-blocking exclusive flock (`LOCK_EX | LOCK_NB`).
- The lock file inode is preserved across cycles (never deleted or unlinked).
- Stored payload includes `owner_uid`, `type`, `pid`, and `acquired_at`.
- Release clears payload and executes `LOCK_UN` and `fclose()`.

### 3.2 Mutual Exclusion Matrix

| Active Operation | Attempted Operation | Result | Mechanism |
| :--- | :--- | :---: | :--- |
| **System Backup** | Store Backup | **BLOCKED** | Kernel flock rejection -> RuntimeException |
| **System Backup** | Store Restore | **BLOCKED** | Kernel flock rejection -> RuntimeException |
| **System Restore** | Store Backup | **BLOCKED** | Kernel flock rejection -> RuntimeException |
| **System Restore** | Store Restore | **BLOCKED** | Kernel flock rejection -> RuntimeException |
| **Store Backup** | System Backup | **BLOCKED** | Kernel flock rejection -> RuntimeException |
| **Store Backup** | System Restore | **BLOCKED** | Kernel flock rejection -> RuntimeException |
| **Store Restore** | System Backup | **BLOCKED** | Kernel flock rejection -> RuntimeException |
| **Store Restore** | System Restore | **BLOCKED** | Kernel flock rejection -> RuntimeException |
| **Store Backup** | Store Backup | **BLOCKED** | Kernel flock rejection -> RuntimeException |
| **Store Restore** | Store Restore | **BLOCKED** | Kernel flock rejection -> RuntimeException |
| **Store Backup** | Store Restore | **BLOCKED** | Kernel flock rejection -> RuntimeException |
| **Store Restore** | Store Backup | **BLOCKED** | Kernel flock rejection -> RuntimeException |

### 3.3 Nested Pre-Restore Snapshot Lock Re-Use
Both `SystemRestoreService` and `StoreRestoreService` automatically create pre-restore safety snapshots prior to making any database mutations.
- The restore service acquires the exclusive lock first (`RestoreWriterLock::TYPE_RESTORE`).
- When the inner backup service runs (`SystemBackupService` or `StoreBackupService`), it detects that the injected lock instance is already held within the same process context.
- The snapshot executes safely without attempting duplicate lock acquisition or triggering deadlock.

### 3.4 Operational Quiescence Ordering
Store backup and restore operations enforce strict ordering:
1. **Quiescence Assessment:** Check `$this->operationalGuard->isQuiescingOrQuiesced()` and `isResuming()`. If active, fail closed immediately before touching the filesystem or locking.
2. **Unified Lock Acquisition:** Call `$this->lock->acquire($uid, $type)`. If held by another process or operation, fail closed with conflict `RuntimeException`.
3. **Execution:** Execute backup or restore.
4. **Cleanup & Release:** In `finally`, release lock and clean up temporary staging directories.

---

## 4. Protected Invariant Validation

The protected inventory record `stock_movements.id = 3234` was validated before and after all modifications and test runs using `SystemRestorePreflightService::validateProtectedInvariant()`:

- **Row ID:** `3234`
- **Canonical Hash:** `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`
- **Result:**
  ```json
  {
      "valid": true,
      "id": 3234,
      "canonical_hash": "3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58",
      "product_verified": true,
      "warehouse_verified": true
  }
  ```
- **Integrity Status:** 100% UNTOUCHED & VALID.

---

## 5. Strict Safety Compliance Confirmation

- **Local Docker Only:** All testing occurred within local Docker containers (`digital_inventory_pos_app`, `digital_inventory_pos_mysql`).
- **No Production Access:** Zero connections or calls to `https://stockmate.pnextmedia.com` or Hostinger.
- **No Actual Restore Execution:** CLI `--force` flag remains non-executing and fails closed.
- **No Database Migrations or Schema Changes:** Zero schema modifications executed.
- **No Git Mutations:** Zero commits, pushes, resets, or branch changes.
- **Halt Condition:** Execution stopped cleanly upon completion. Gate 3.3.4 has not been started.
