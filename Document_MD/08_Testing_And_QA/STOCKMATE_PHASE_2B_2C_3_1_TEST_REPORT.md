# STOCKMATE — PHASE 2B-2C-3.1 TEST REPORT
## Mutual Exclusion Test Execution Evidence

**Date:** 2026-11-27  
**Project:** `digital-inventory-with-pos`  
**Phase:** Phase 2B-2C-3.1 (Lock Unification)  
**Environment:** Local Docker Container `digital_inventory_pos_app`  
**PHP Version:** PHP 8.2 (CLI)  
**PHPUnit Version:** 9.6.27  

---

## 1. Test Suite Results Summary

| Suite Name | Test File | Tests | Assertions | Time | Exit Code | Result |
|---|---|---|---|---|---|---|
| **Mutual Exclusion Suite** | `tests/Feature/SystemBackupRestoreLockMutualExclusionTest.php` | 6 | 20 | 0.25s | 0 | **PASS** |
| **Media Promotion & WAL** | `tests/Feature/SystemRestoreMediaPromotionTest.php` | 14 | 56 | 0.30s | 0 | **PASS** |
| **Media Staging & Durability** | `tests/Feature/MediaStagingServiceTest.php` | 28 | 66 | 0.45s | 0 | **PASS** |
| **Store Backup & Restore** | `tests/Feature/StoreBackupAndRestoreTest.php` | 15 | 41 | 0.70s | 0 | **PASS** |
| **Store Backup Hardening** | `tests/Feature/StoreBackupSecurityHardeningTest.php` | 9 | 35 | 0.46s | 0 | **PASS** |
| **System Backup Security** | `tests/Feature/SystemBackupSecurityTest.php` | 4 | 18 | 43.27s | 0 | **PASS** |
| **System Backup Hardening** | `tests/Feature/SystemBackupHardeningTest.php` | 15 | 366 | 47.02s | 0 | **PASS** |
| **TOTAL** | — | **91** | **602** | — | **0** | **100% PASS** |

---

## 2. Detailed Execution Logs

### A. Dedicated Mutual Exclusion Test Suite
**Command:**
```bash
docker exec digital_inventory_pos_app php -d memory_limit=512M vendor/bin/phpunit tests/Feature/SystemBackupRestoreLockMutualExclusionTest.php
```

**Output:**
```
PHPUnit 9.6.27 by Sebastian Bergmann and contributors.

......                                                              6 / 6 (100%)

Time: 00:00.247, Memory: 34.00 MB

OK (6 tests, 20 assertions)
```

**Test Case Breakdown:**
1. `test_system_backup_fails_fast_when_restore_lock_is_active`: Asserts that when a restore lock is active (`owner_uid = rest_...`, `type = restore`), `SystemBackupService::createBackup` immediately throws `RuntimeException` with message *"System backup conflict: Another backup or restore operation is currently active."*
2. `test_system_restore_fails_fast_when_backup_lock_is_active`: Asserts that when a backup lock is active (`owner_uid = bkp_...`, `type = backup`), `SystemRestoreService::restore` immediately throws `RuntimeException` with message *"Restore conflict: Another restore operation is currently holding the system restore lock."*
3. `test_concurrent_system_backups_mutually_exclusive`: Asserts that two concurrent backup operations attempt `acquire()` on the persistent inode; the second fails fast with `false`, and only succeeds once the first releases.
4. `test_pre_restore_snapshot_bypasses_secondary_lock_acquisition`: Asserts that `is_pre_restore_snapshot => true` passes through without triggering self-deadlock.
5. `test_backup_lock_released_reliably_on_failure`: Verifies that an unexpected exception during backup execution (e.g. simulated table discovery error) cleanly triggers lock release in the `finally` block, leaving the persistent lock file immediately available for subsequent operations.
6. `test_lock_file_inode_persists_across_acquire_and_release`: Validates that `fileinode()` of `storage/app/private/locks/system_restore.lock` remains identical before, during, and after release, proving the inode is never unlinked or replaced.

---

### B. Media Promotion & Journal Regression Suite
**Command:**
```bash
docker exec digital_inventory_pos_app vendor/bin/phpunit tests/Feature/SystemRestoreMediaPromotionTest.php
```

**Output:**
```
PHPUnit 9.6.27 by Sebastian Bergmann and contributors.

..............                                                    14 / 14 (100%)

Time: 00:00.304, Memory: 34.00 MB

OK (14 tests, 56 assertions)
```

---

### C. Media Staging Regression Suite
**Command:**
```bash
docker exec digital_inventory_pos_app vendor/bin/phpunit tests/Feature/MediaStagingServiceTest.php
```

**Output:**
```
PHPUnit 9.6.27 by Sebastian Bergmann and contributors.

............................                                      28 / 28 (100%)

Time: 00:00.453, Memory: 36.00 MB

OK (28 tests, 66 assertions)
```

---

### D. Store Backup & Hardening Regression Suites
**Command:**
```bash
docker exec digital_inventory_pos_app vendor/bin/phpunit tests/Feature/StoreBackupAndRestoreTest.php && \
docker exec digital_inventory_pos_app vendor/bin/phpunit tests/Feature/StoreBackupSecurityHardeningTest.php
```

**Output:**
```
PHPUnit 9.6.27 by Sebastian Bergmann and contributors.

...............                                                   15 / 15 (100%)

Time: 00:00.704, Memory: 42.50 MB

OK (15 tests, 41 assertions)

PHPUnit 9.6.27 by Sebastian Bergmann and contributors.

.........                                                           9 / 9 (100%)

Time: 00:00.459, Memory: 38.00 MB

OK (9 tests, 35 assertions)
```

---

### E. System Backup Security & Hardening Regression Suites
**Commands:**
```bash
docker exec digital_inventory_pos_app php -d memory_limit=512M vendor/bin/phpunit tests/Feature/SystemBackupSecurityTest.php
docker exec digital_inventory_pos_app php -d memory_limit=512M vendor/bin/phpunit tests/Feature/SystemBackupHardeningTest.php
```

**Output:**
```
PHPUnit 9.6.27 by Sebastian Bergmann and contributors.

....                                                                4 / 4 (100%)

Time: 00:43.272, Memory: 223.74 MB

OK (4 tests, 18 assertions)

PHPUnit 9.6.27 by Sebastian Bergmann and contributors.

...............                                                   15 / 15 (100%)

Time: 00:47.023, Memory: 216.89 MB

OK (15 tests, 366 assertions)
```

---

## 3. Protected Invariant Verification

**Target Record:** `stock_movements.id = 3234`  
**Command:**
```bash
docker exec digital_inventory_pos_app php -r "
require 'vendor/autoload.php';
\$app = require_once 'bootstrap/app.php';
\$kernel = \$app->make(Illuminate\Contracts\Console\Kernel::class);
\$kernel->bootstrap();
\$row = DB::table('stock_movements')->where('id', 3234)->first();
\$canonical = sprintf(
    'id=%s|tenant_id=%s|warehouse_id=%s|product_id=%s|type=%s|quantity_change=%.4f|quantity_before=%.4f|quantity_after=%.4f|unit_cost=%.4f|reference_type=%s|reference_id=%s|note=%s|user_id=%s|created_at=%s|updated_at=%s',
    \$row->id,
    \$row->tenant_id,
    \$row->warehouse_id,
    \$row->product_id,
    \$row->type,
    \$row->quantity_change,
    \$row->quantity_before,
    \$row->quantity_after,
    \$row->unit_cost,
    \$row->reference_type,
    \$row->reference_id,
    \$row->note ?? 'NULL',
    \$row->user_id,
    \$row->created_at,
    \$row->updated_at
);
\$hash = hash('sha256', \$canonical);
\$expected = '3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58';
echo json_encode(['valid' => (\$hash === \$expected), 'hash' => \$hash], JSON_PRETTY_PRINT);
"
```

**Output:**
```json
{
    "valid": true,
    "hash": "3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58"
}
```

---

## 4. Conclusion
Phase 2B-2C-3.1 implementation has achieved 100% test pass status across all unit, security, and mutual exclusion test suites with zero failures. The protected invariant row remains completely intact.
