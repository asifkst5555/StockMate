# STOCKMATE — GATE 3.3.2 EXEMPTION BYPASS TEST REPORT

**Execution Timestamp:** 2026-11-27T17:00:02Z  
**Environment:** Local Docker Container `digital_inventory_pos_app`  
**Database:** Local Docker MariaDB `digital_inventory_pos_mysql`  
**Status:** ALL TESTS PASSING (0 FAILURES, 0 ERRORS)  

---

## 1. Targeted Quiescence Security Suite Execution

```
PHPUnit 9.6.27 by Sebastian Bergmann and contributors.

..............................................................    62 / 62 (100%)

Time: 00:05.200, Memory: 50.50 MB

OK (62 tests, 360 assertions)
```

### Highlights of Targeted Test Additions:
- **Test 24 (`test_24_http_health_check_paths_pass_through_during_quiesced`):**
  - Confirmed `GET /health` returns 200 OK with `{"status":"healthy"}`.
  - Confirmed `HEAD /health` returns 200 OK.
  - Confirmed `POST /health/ping` returns 503 with headers `X-Restore-Quiesced: 1` and `Retry-After: 30`.
  - Confirmed `PUT /health/ping`, `PATCH /health/ping`, and `DELETE /health/ping` return 503.
- **Test 62 (`test_62_mutating_requests_to_all_exempt_paths_are_strictly_blocked_with_503`):**
  - Tested across all 4 active quiescence states:
    1. `QUIESCING`
    2. `QUIESCED`
    3. `RESUMING`
    4. `RECOVERY_REQUIRED`
  - Validated that `GET /health` and `HEAD /health` return 200 in all active quiescence states.
  - Validated that the following mutating requests return 503 Service Unavailable with `X-Restore-Quiesced: 1` and `Retry-After: 30`:
    - `POST /health`
    - `POST /health/ping`
    - `PUT /up`
    - `PATCH /api/health`
    - `DELETE /stockmate/status`
    - `POST /stockmate/quiescence-status`
    - `POST /_ignition/health-check`
  - Validated that in `IDLE` state, mutating requests return 200 OK.

---

## 2. Full Regression Test Matrix (11 Suites)

| Suite | Tests | Assertions | Status | Duration |
| :--- | :---: | :---: | :---: | :---: |
| `tests/Feature/SystemRestoreOperationalQuiescenceTest.php` | 62 | 360 | PASS | 00:04.946 |
| `tests/Feature/SystemRestoreRecoveryCliAndPreflightTest.php` | 26 | 83 | PASS | 00:04.176 |
| `tests/Feature/SystemBackupRestoreLockMutualExclusionTest.php` | 10 | 34 | PASS | 00:00.313 |
| `tests/Feature/RestoreWriterLockProcessIsolationTest.php` | 2 | 9 | PASS | 00:00.380 |
| `tests/Feature/SystemRestoreMediaPromotionTest.php` | 14 | 56 | PASS | 00:00.355 |
| `tests/Feature/MediaStagingServiceTest.php` | 28 | 66 | PASS | 00:00.514 |
| `tests/Feature/StoreBackupAndRestoreTest.php` | 15 | 41 | PASS | 00:00.787 |
| `tests/Feature/StoreBackupSecurityHardeningTest.php` | 9 | 35 | PASS | 00:00.518 |
| `tests/Feature/SystemBackupFeatureTest.php` | 12 | 32 | PASS | 01:59.994 |
| `tests/Feature/SystemBackupSecurityTest.php` | 4 | 18 | PASS | 01:03.250 |
| `tests/Feature/SystemBackupHardeningTest.php` | 15 | 367 | PASS | 01:02.782 |
| **TOTAL** | **197** | **1,071** | **PASS** | **04:18.015** |

---

## 3. Protected Invariant Validation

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

- Target ID: `3234`
- Valid: `true`
- Canonical Hash: `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`
- Result: **STRICTLY IMMUTABLE & VERIFIED**
