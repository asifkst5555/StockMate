# STOCKMATE — GATE 3.3.3 FINAL DEEP VERIFICATION TEST REPORT

**Document ID:** `SM-GATE-333-FINAL-DEEP-TEST-01`  
**Execution Timestamp:** `2026-11-27T23:57:30+06:00`  
**Test Harness:** PHPUnit 9.6.27 (PHP 8.2.27, Darwin / Linux x86_64 Docker container)  
**Container:** `digital_inventory_pos_app`  
**MySQL Container:** `digital_inventory_pos_mysql`  
**Status:** **ALL 12 SUITES PASSED (217 TESTS, 1,181 ASSERTIONS)**

---

## 1. PURPOSE & SCOPE

This report documents the exhaustive test results for Gate 3.3.3 deep failure-path verification and cross-process isolation.

Two focused test areas were verified:
1. Lock release in `StoreRestoreService::executeRestore()` during catastrophic failures in the database transaction and media promotion phases.
2. Cross-process mutual exclusion between active Quiescence and Store operations utilizing separate OS processes.

---

## 2. FOCUSED DEEP FAILURE & PROCESS ISOLATION SUITES

### Suite 1: `tests/Feature/UnifiedBackupRestoreLockMutualExclusionTest.php`

```text
PHPUnit 9.6.27 by Sebastian Bergmann and contributors.

...................                                               19 / 19 (100%)

Time: 00:00.581, Memory: 42.50 MB

OK (19 tests, 73 assertions)
```

#### Detailed Test Case Execution Breakdown:
1. `test_system_backup_service_acquires_and_releases_shared_lock`: **PASS** (Asserts proper acquisition, lock type `TYPE_BACKUP`, clean release, inode constancy)
2. `test_system_restore_service_acquires_and_releases_shared_lock`: **PASS** (Asserts acquisition, lock type `TYPE_RESTORE`, clean release)
3. `test_store_backup_service_acquires_and_releases_shared_lock`: **PASS** (Asserts StoreBackup acquisition, lock type `TYPE_BACKUP`, release)
4. `test_store_restore_service_acquires_and_releases_shared_lock`: **PASS** (Asserts StoreRestore acquisition, lock type `TYPE_RESTORE`, release)
5. `test_system_backup_blocks_store_backup`: **PASS** (Mutual exclusion between System Backup and Store Backup)
6. `test_system_backup_blocks_store_restore`: **PASS** (Mutual exclusion between System Backup and Store Restore)
7. `test_system_restore_blocks_store_backup`: **PASS** (Mutual exclusion between System Restore and Store Backup)
8. `test_system_restore_blocks_store_restore`: **PASS** (Mutual exclusion between System Restore and Store Restore)
9. `test_store_backup_blocks_system_backup`: **PASS** (Mutual exclusion between Store Backup and System Backup)
10. `test_store_backup_blocks_system_restore`: **PASS** (Mutual exclusion between Store Backup and System Restore)
11. `test_store_restore_blocks_system_backup`: **PASS** (Mutual exclusion between Store Restore and System Backup)
12. `test_store_restore_blocks_system_restore`: **PASS** (Mutual exclusion between Store Restore and System Restore)
13. `test_store_backup_and_restore_mutually_exclusive`: **PASS** (Store Backup blocks Store Restore and vice versa)
14. `test_shared_lock_uses_same_physical_path_and_inode`: **PASS** (All 4 services resolve identical canonical lock path and filesystem inode)
15. `test_store_restore_releases_lock_on_exception`: **PASS** (Lock released in `finally` after preflight/inspection exception)
16. `test_store_restore_releases_lock_after_database_or_media_failure`: **PASS** (Lock released in `finally` after mid-database catastrophic `PDOException`; transaction rolled back; inode preserved)
17. `test_store_restore_releases_lock_after_media_promotion_failure`: **PASS** (Lock released in `finally` after post-commit media promotion symlink escape detection; inode preserved)
18. `test_quiescence_race_condition_prevented_by_shared_lock`: **PASS** (Lock acquisition blocks store operation if quiescence acquired first)
19. `test_controller_returns_423_locked_on_conflict`: **PASS** (StoreBackupController returns HTTP 423 Locked with structured JSON error)

---

### Suite 2: `tests/Feature/RestoreWriterLockProcessIsolationTest.php`

```text
PHPUnit 9.6.27 by Sebastian Bergmann and contributors.

...                                                                 3 / 3 (100%)

Time: 00:00.408, Memory: 28.00 MB

OK (3 tests, 16 assertions)
```

#### Detailed Test Case Execution Breakdown:
1. `test_true_cross_process_mutual_exclusion`: **PASS** (Process A holding lock causes Process B in separate OS process to fail immediately with `B_CONFLICT`; once A releases, B acquires `B_ACQUIRED`)
2. `test_process_termination_automatically_releases_kernel_flock`: **PASS** (Process A holding lock is abruptly terminated via `SIGKILL`; kernel releases flock automatically; Process B immediately acquires without hang or corruption)
3. `test_cross_process_quiescence_blocks_store_operation`: **PASS** (Process A holding Quiescence `TYPE_RESTORE` lock in an isolated OS process blocks Process B Store operation fast (`STORE_BLOCKED`); Process A releases; Process C successfully acquires `STORE_ACQUIRED`; inode is constant throughout)

---

## 3. FULL 12-SUITE REGRESSION MATRIX RESULTS

```text
========================================================================================
Test Suite Execution Log (Sequentially Executed Inside Docker Container)
========================================================================================

Suite 1: tests/Feature/UnifiedBackupRestoreLockMutualExclusionTest.php
OK (19 tests, 73 assertions) - 0.58s

Suite 2: tests/Feature/RestoreWriterLockProcessIsolationTest.php
OK (3 tests, 16 assertions) - 0.41s

Suite 3: tests/Feature/StoreBackupAndRestoreTest.php
OK (15 tests, 41 assertions) - 0.75s

Suite 4: tests/Feature/StoreBackupSecurityHardeningTest.php
OK (9 tests, 35 assertions) - 0.51s

Suite 5: tests/Feature/SystemRestoreOperationalQuiescenceTest.php
OK (62 tests, 360 assertions) - 5.02s

Suite 6: tests/Feature/SystemRestoreRecoveryCliAndPreflightTest.php
OK (26 tests, 83 assertions) - 4.15s

Suite 7: tests/Feature/SystemBackupRestoreLockMutualExclusionTest.php
OK (10 tests, 34 assertions) - 0.30s

Suite 8: tests/Feature/SystemRestoreMediaPromotionTest.php
OK (14 tests, 56 assertions) - 0.33s

Suite 9: tests/Feature/MediaStagingServiceTest.php
OK (28 tests, 66 assertions) - 0.50s

Suite 10: tests/Feature/SystemBackupFeatureTest.php
OK (12 tests, 32 assertions) - 118.58s

Suite 11: tests/Feature/SystemBackupSecurityTest.php
OK (4 tests, 18 assertions) - 60.05s

Suite 12: tests/Feature/SystemBackupHardeningTest.php
OK (15 tests, 367 assertions) - 60.08s

========================================================================================
REGRESSION TOTALS: 12 Suites | 217 Tests | 1,181 Assertions | 0 Failures | 0 Errors
========================================================================================
```

---

## 4. INVARIANT AUDIT LOG

```text
php artisan tinker --execute="dump(app(\App\Services\SystemRestorePreflightService::class)->validateProtectedInvariant());"

array:5 [
  "valid" => true
  "id" => 3234
  "canonical_hash" => "3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58"
  "product_verified" => true
  "warehouse_verified" => true
]
```

- Invariant validation status: **PASSED**
- Ledger entry `stock_movements.id=3234` remains strictly immutable and verified.
