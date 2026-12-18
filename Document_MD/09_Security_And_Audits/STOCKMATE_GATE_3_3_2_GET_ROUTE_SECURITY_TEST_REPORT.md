# STOCKMATE — GATE 3.3.2 GET ROUTE SECURITY TEST REPORT
## Automated Test Coverage & Full Regression Verification

**Project:** StockMate Digital Inventory with POS  
**Repository:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Execution Environment:** Local Docker (`digital_inventory_pos_app`, MariaDB `digital_inventory_pos_mysql`)  
**PHPUnit Version:** 9.6.27  
**Status:** 100% PASS (190/190 Tests Passed, 918 Assertions)  
**Date:** November 27, 2026

---

## 1. Test Scope & Coverage Matrix

This test report details the verification of the Default-Deny Dynamic GET policy and full regression suite across all 11 backup, restore, recovery, media promotion, and quiescence test suites.

### Ten Specific Security Requirements Coverage

| # | Requirement | Test Name / Location | Result | Assertions |
| :--- | :--- | :--- | :--- | :--- |
| 1 | **Approved Read-Only GET During Quiescence** | `test_51_approved_read_only_get_during_quiescence_returns_200` | **PASS** | Asserts 200 for `/test-quiesce-approved-get`, `/terms-and-conditions`, and 204 for `/sanctum/csrf-cookie` |
| 2 | **Unclassified Dynamic GET During Quiescence** | `test_52_unclassified_dynamic_get_during_quiescence_is_blocked_with_503` | **PASS** | Asserts 503, `Retry-After: 30`, `X-Restore-Quiesced: 1` for `/test-quiesce-read` |
| 3 | **Newly Registered GET Route Without Allowlist Entry** | `test_53_newly_registered_get_route_without_allowlist_entry_is_blocked_with_503` | **PASS** | Asserts 503, `Retry-After: 30` for unclassified `/newly-registered-unclassified-get` |
| 4 | **Known Mutating GET Route** | `test_36` – `test_41` in `SystemRestoreOperationalQuiescenceTest.php` | **PASS** | Asserts 503 for `paypal/paypal-success`, `stripe/payment-success`, `razorpay/success`, `paystack/payment-success`, `email/verify/1`, `admin/env/createbackup` |
| 5 | **Static Asset Access** | `test_54_static_assets_remain_accessible_during_quiescence` | **PASS** | Asserts 200 for `/assets/app-bundle.js` and `/images/logo.png` |
| 6 | **Health-Check Access** | `test_22_health_check_routes_remain_accessible_during_quiesced` & `test_42` | **PASS** | Asserts 200 for `/health`, `/up`, `stockmate/quiescence-status` |
| 7 | **POST/PUT/PATCH/DELETE Protection** | `test_20_http_post_request_during_quiesced_is_rejected` & `test_21` | **PASS** | Asserts 503 with headers for POST, PUT, PATCH, DELETE |
| 8 | **Guest & Ordinary User 503 Metadata Redaction** | `test_49_unauthenticated_503_response_omits_restore_uid` & `test_50` | **PASS** | Asserts `restore_uid` is absent from 503 response JSON for unauthenticated & ordinary users |
| 9 | **Super Admin Response Behavior** | `test_50_remediation4_information_disclosure_restricts_restore_uid_to_super_admin` | **PASS** | Asserts `restore_uid` and `state` are included for authenticated `Role::SUPER_ADMIN` |
| 10 | **Normal Application Behavior While IDLE** | `test_55_normal_application_behavior_passes_through_while_system_is_idle` | **PASS** | Asserts unclassified GET, newly registered GET, and POST writes pass through with 200 when IDLE |

---

## 2. Full Regression Suite Results (11 Suites)

Executed sequentially in Docker container `digital_inventory_pos_app`:

```
1. tests/Feature/SystemRestoreOperationalQuiescenceTest.php
   OK (55 tests, 177 assertions) - Time: 00:04.489

2. tests/Feature/SystemRestoreRecoveryCliAndPreflightTest.php
   OK (26 tests, 83 assertions) - Time: 00:04.245

3. tests/Feature/SystemBackupRestoreLockMutualExclusionTest.php
   OK (10 tests, 34 assertions) - Time: 00:00.382

4. tests/Feature/RestoreWriterLockProcessIsolationTest.php
   OK (2 tests, 9 assertions) - Time: 00:00.322

5. tests/Feature/SystemRestoreMediaPromotionTest.php
   OK (14 tests, 56 assertions) - Time: 00:00.340

6. tests/Feature/MediaStagingServiceTest.php
   OK (28 tests, 66 assertions) - Time: 00:00.513

7. tests/Feature/StoreBackupAndRestoreTest.php
   OK (15 tests, 41 assertions) - Time: 00:00.793

8. tests/Feature/StoreBackupSecurityHardeningTest.php
   OK (9 tests, 35 assertions) - Time: 00:00.520

9. tests/Feature/SystemBackupFeatureTest.php
   OK (12 tests, 32 assertions) - Time: 02:09.465

10. tests/Feature/SystemBackupSecurityTest.php
    OK (4 tests, 18 assertions) - Time: 01:00.432

11. tests/Feature/SystemBackupHardeningTest.php
    OK (15 tests, 367 assertions) - Time: 01:00.533
```

**Total Execution Summary:**
- **Total Test Suites:** 11
- **Total Tests Passed:** 190
- **Total Assertions:** 918
- **Failures:** 0
- **Errors:** 0
- **Success Rate:** 100.0%

---

## 3. MariaDB Session Read-Only Empirical Test Log

Executed in Docker container against MariaDB:
- **Command:**
  ```php
  DB::statement("SET SESSION TRANSACTION READ ONLY;");
  DB::statement("UPDATE users SET updated_at = NOW() WHERE id = 99999999;");
  ```
- **Output:**
  `SQLSTATE[25006]: Read only sql transaction: 1792 Cannot execute statement in a READ ONLY transaction.`
- **DDL Test Command:**
  ```php
  DB::statement("CREATE TABLE IF NOT EXISTS _test_ro_ddl (id INT);");
  ```
- **Output:**
  `SQLSTATE[25006]: Read only sql transaction: 1792 Cannot execute statement in a READ ONLY transaction.`

---

## 4. Protected Invariant Audit

Executed live in Docker MariaDB:
- **Command:**
  ```bash
  docker exec digital_inventory_pos_app php artisan tinker --execute="dump(app(\App\Services\SystemRestorePreflightService::class)->validateProtectedInvariant());"
  ```
- **Output:**
  ```php
  array:5 [
    "valid" => true,
    "id" => 3234,
    "canonical_hash" => "3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58",
    "product_verified" => true,
    "warehouse_verified" => true
  ]
  ```
- **Audit Result:** Row 3234 is 100% valid and verified. Zero modifications occurred.
