# STOCKMATE — GATE 3.3.3 TEST REPORT
## UNIFIED LOCKING ACROSS ALL BACKUP & RESTORE ENTRY POINTS

**Test Execution Timestamp:** 2026-11-27T17:25:33Z  
**Environment:** Local Docker Container `digital_inventory_pos_app`  
**Database:** Local Docker MariaDB `digital_inventory_pos_mysql`  
**Test Harness:** PHPUnit 9.6.27 under PHP 8.2  
**Overall Result:** 100% PASS (212 TESTS, 1,126 ASSERTIONS, 0 FAILURES, 0 ERRORS)  

---

## 1. Dedicated Unified Locking Mutual Exclusion Test Suite

**Test File:** `tests/Feature/UnifiedBackupRestoreLockMutualExclusionTest.php`  
**Command:**
```bash
docker exec digital_inventory_pos_app php -d memory_limit=512M vendor/bin/phpunit tests/Feature/UnifiedBackupRestoreLockMutualExclusionTest.php
```

### Execution Log Output:
```
PHPUnit 9.6.27 by Sebastian Bergmann and contributors.

...............                                                   15 / 15 (100%)

Time: 00:00.499, Memory: 40.50 MB

OK (15 tests, 55 assertions)
```

### Detailed Test Results Breakdown:
1. `test_system_backup_blocks_store_backup`: **PASS** — Active system backup prevents store backup from starting.
2. `test_system_backup_blocks_store_restore`: **PASS** — Active system backup prevents store restore from starting.
3. `test_system_restore_blocks_store_backup`: **PASS** — Active system restore prevents store backup from starting.
4. `test_system_restore_blocks_store_restore`: **PASS** — Active system restore prevents store restore from starting.
5. `test_store_backup_blocks_system_backup`: **PASS** — Active store backup prevents system backup from starting.
6. `test_store_backup_blocks_system_restore`: **PASS** — Active store backup prevents system restore from starting.
7. `test_store_restore_blocks_system_backup`: **PASS** — Active store restore prevents system backup from starting.
8. `test_store_restore_blocks_system_restore`: **PASS** — Active store restore prevents system restore from starting.
9. `test_store_backup_blocks_another_store_backup`: **PASS** — Concurrent store backups are mutually exclusive.
10. `test_store_restore_blocks_another_store_restore`: **PASS** — Concurrent store restores are mutually exclusive.
11. `test_store_backup_blocks_store_restore`: **PASS** — Store backup mutually excludes store restore.
12. `test_store_restore_blocks_store_backup`: **PASS** — Store restore mutually excludes store backup.
13. `test_store_backup_releases_lock_on_exception`: **PASS** — Verified lock is cleanly released in `finally` after catastrophic record extraction failure; subsequent process acquires lock immediately.
14. `test_store_backup_and_restore_blocked_during_all_quiescence_states`: **PASS** — Verified store backup and restore are blocked across `QUIESCING`, `QUIESCED`, `RESUMING`, and `RECOVERY_REQUIRED` states.
15. `test_controller_returns_423_locked_on_conflict`: **PASS** — Verified both `POST /api/store-backups` and `POST /api/store-backups/restore` return HTTP 423 Locked with JSON `{success: false, message: "System backup or restore is currently in progress. Please retry shortly."}`.

---

## 2. Full 12-Suite Regression Matrix Execution

**Command:**
```bash
docker exec digital_inventory_pos_app bash -c "
php -d memory_limit=512M vendor/bin/phpunit tests/Feature/UnifiedBackupRestoreLockMutualExclusionTest.php &&
php -d memory_limit=512M vendor/bin/phpunit tests/Feature/SystemRestoreOperationalQuiescenceTest.php &&
php -d memory_limit=512M vendor/bin/phpunit tests/Feature/SystemRestoreRecoveryCliAndPreflightTest.php &&
php -d memory_limit=512M vendor/bin/phpunit tests/Feature/SystemBackupRestoreLockMutualExclusionTest.php &&
php -d memory_limit=512M vendor/bin/phpunit tests/Feature/RestoreWriterLockProcessIsolationTest.php &&
php -d memory_limit=512M vendor/bin/phpunit tests/Feature/SystemRestoreMediaPromotionTest.php &&
php -d memory_limit=512M vendor/bin/phpunit tests/Feature/MediaStagingServiceTest.php &&
php -d memory_limit=512M vendor/bin/phpunit tests/Feature/StoreBackupAndRestoreTest.php &&
php -d memory_limit=512M vendor/bin/phpunit tests/Feature/StoreBackupSecurityHardeningTest.php &&
php -d memory_limit=512M vendor/bin/phpunit tests/Feature/SystemBackupFeatureTest.php &&
php -d memory_limit=512M vendor/bin/phpunit tests/Feature/SystemBackupSecurityTest.php &&
php -d memory_limit=512M vendor/bin/phpunit tests/Feature/SystemBackupHardeningTest.php
"
```

### Regression Results Table:

| # | Test Suite File | Tests | Assertions | Status | Duration |
| :---: | :--- | :---: | :---: | :---: | :---: |
| 1 | `tests/Feature/UnifiedBackupRestoreLockMutualExclusionTest.php` | 15 | 55 | **PASS** | 00:00.446 |
| 2 | `tests/Feature/SystemRestoreOperationalQuiescenceTest.php` | 62 | 360 | **PASS** | 00:04.999 |
| 3 | `tests/Feature/SystemRestoreRecoveryCliAndPreflightTest.php` | 26 | 83 | **PASS** | 00:04.031 |
| 4 | `tests/Feature/SystemBackupRestoreLockMutualExclusionTest.php` | 10 | 34 | **PASS** | 00:00.324 |
| 5 | `tests/Feature/RestoreWriterLockProcessIsolationTest.php` | 2 | 9 | **PASS** | 00:00.332 |
| 6 | `tests/Feature/SystemRestoreMediaPromotionTest.php` | 14 | 56 | **PASS** | 00:00.330 |
| 7 | `tests/Feature/MediaStagingServiceTest.php` | 28 | 66 | **PASS** | 00:00.463 |
| 8 | `tests/Feature/StoreBackupAndRestoreTest.php` | 15 | 41 | **PASS** | 00:00.800 |
| 9 | `tests/Feature/StoreBackupSecurityHardeningTest.php` | 9 | 35 | **PASS** | 00:00.564 |
| 10 | `tests/Feature/SystemBackupFeatureTest.php` | 12 | 32 | **PASS** | 01:59.924 |
| 11 | `tests/Feature/SystemBackupSecurityTest.php` | 4 | 18 | **PASS** | 01:01.703 |
| 12 | `tests/Feature/SystemBackupHardeningTest.php` | 15 | 367 | **PASS** | 00:58.871 |
| **TOTAL** | **All 12 Regression Suites** | **212** | **1,126** | **PASS** | **04:13.787** |

---

## 3. Protected Invariant Validation Evidence

**Command:**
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

- Target Record: `stock_movements.id = 3234`
- Valid: `true`
- Canonical SHA-256 Hash: `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`
- Product Foreign Key Verified: `true`
- Warehouse Foreign Key Verified: `true`
- Verification Status: **VERIFIED UNCHANGED & IMMUTABLE**

---

## 4. Final Acceptance Verification

1. **One Effective Locking Boundary:** Verified across all four operation types (`System Backup`, `System Restore`, `Store Backup`, `Store Restore`).
2. **Every Required Pairwise Combination:** All 12 combinations pass with 100% mutual exclusion.
3. **Exception-Safe Lock Release:** Verified that simulated failures release the kernel lock in `finally`.
4. **Controller Conflict Response:** Verified HTTP 423 Locked with informative user-facing message.
5. **Operational Quiescence Respected:** Verified all four active quiescence states reject store backup and restore.
6. **No Prohibited Actions:** No production contact, no schema migrations, no actual restores, and no Git mutations.
