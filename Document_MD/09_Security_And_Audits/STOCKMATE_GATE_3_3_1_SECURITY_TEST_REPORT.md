# STOCKMATE — GATE 3.3.1 SECURITY TEST REPORT
## Recovery CLI & Unresolved Restore Detection

**Test Execution Date:** 2026-11-27  
**Project:** `digital-inventory-with-pos`  
**Execution Environment:** Local Docker Container (`digital_inventory_pos_app`, MariaDB container `digital_inventory_pos_mysql`)  
**Overall Test Verdict:** **100% PASS (ALL 26 FOCUSED TESTS + REGRESSION SUITES PASSED)**  
**Protected Invariant Status:** `stock_movements.id = 3234` is **100% UNTOUCHED AND VERIFIED**

---

## 1. Executive Summary

This security test report certifies the complete test coverage and verification of **Gate 3.3.1**.

A dedicated automated test suite (`tests/Feature/SystemRestoreRecoveryCliAndPreflightTest.php`) was authored and executed. All twenty-six (26) focused security and functional tests passed with **zero failures and zero errors**. 

In addition, all existing backup, restore, process isolation, and locking regression test suites were re-executed against the local Docker container to verify zero regressions.

---

## 2. Gate 3.3.1 Focused Test Matrix (`SystemRestoreRecoveryCliAndPreflightTest`)

All tests were executed within the official Docker application container (`digital_inventory_pos_app`).

```
PHPUnit 9.6.27 by Sebastian Bergmann and contributors.
..........................                                        26 / 26 (100%)
Time: 00:04.256, Memory: 44.50 MB
OK (26 tests, 83 assertions)
```

| # | Test Method Name | Category | Assertions | Result | Notes |
|---|---|---|:---:|:---:|---|
| **01** | `test_01_status_reports_clean_when_no_artifacts_exist` | Status CLI | 4 | **PASS** | Reports CLEAN; blocked: false; operator: false |
| **02** | `test_02_status_reports_committed_when_db_record_exists` | Status CLI | 4 | **PASS** | Valid journal + COMMITTED DB decision -> COMMITTED |
| **03** | `test_03_status_reports_not_committed_when_no_db_record` | Status CLI | 4 | **PASS** | Valid journal + zero DB decision -> NOT_COMMITTED |
| **04** | `test_04_status_reports_uncertain_commit_when_database_fails` | Status CLI | 4 | **PASS** | Database failure / timeout -> UNCERTAIN_COMMIT |
| **05** | `test_05_status_reports_journal_invalid_on_hmac_mismatch` | Status CLI | 4 | **PASS** | HMAC mismatch detected -> JOURNAL_INVALID |
| **06** | `test_06_status_reports_journal_invalid_on_truncated_wal` | Status CLI | 2 | **PASS** | Truncated JSON detected -> JOURNAL_INVALID |
| **07** | `test_07_status_reports_journal_invalid_on_sequence_gap` | Status CLI | 2 | **PASS** | Sequence gap (seq 1 to 3) detected -> JOURNAL_INVALID |
| **08** | `test_08_status_reports_incomplete_when_wal_missing_and_quarantine_present` | Status CLI | 2 | **PASS** | Orphan quarantine without journal -> INCOMPLETE |
| **09** | `test_09_status_detects_orphan_private_staging_directory` | Status CLI | 2 | **PASS** | Orphan private staging directory detected -> INCOMPLETE |
| **10** | `test_10_status_detects_orphan_public_quarantine_directory` | Status CLI | 2 | **PASS** | Orphan public quarantine directory detected -> INCOMPLETE |
| **11** | `test_11_status_reports_multiple_restore_uids` | Status CLI | 3 | **PASS** | Discovers and groups multiple active restore UIDs |
| **12** | `test_12_status_command_performs_zero_mutations` | Status CLI | 3 | **PASS** | SHA-256 hashes of files identical before & after status |
| **13** | `test_13_recover_rolls_forward_committed_restore_and_purges_quarantine` | Recovery CLI | 5 | **PASS** | Roll forward: retains media, purges quarantine, archives WAL |
| **14** | `test_14_recover_rolls_back_not_committed_restore_and_restores_media` | Recovery CLI | 5 | **PASS** | Roll back: restores original files, purges quarantine, archives WAL |
| **15** | `test_15_recover_uncertain_commit_fails_closed_and_preserves_all_artifacts` | Recovery CLI | 4 | **PASS** | Ambiguous DB: throws ambiguity error, preserves all files |
| **16** | `test_16_recover_invalid_journal_fails_closed_and_preserves_all_artifacts` | Recovery CLI | 3 | **PASS** | Corrupt journal: throws error, preserves all files |
| **17** | `test_17_recovery_is_idempotent_on_repeated_invocations` | Recovery CLI | 3 | **PASS** | Repeated run returns ALREADY_RESOLVED without errors |
| **18** | `test_18_recovery_fails_fast_when_lock_is_held_by_another_process` | Locking | 2 | **PASS** | Rejects recovery if lock is held by another process |
| **19** | `test_19_recovery_cannot_be_triggered_over_http` | Security | 7 | **PASS** | Verifies all forbidden HTTP URIs return 404/405 |
| **20** | `test_20_recovery_is_not_invoked_during_application_boot` | Security | 2 | **PASS** | Confirms recovery is not booted or locked on application startup |
| **21** | `test_21_recovery_preserves_unrelated_media_files` | Data Safety | 2 | **PASS** | Unrelated media files in destination remain 100% untouched |
| **22** | `test_22_preflight_blocks_when_unresolved_recovery_exists` | Preflight | 1 | **PASS** | Preflight throws RuntimeException when unresolved restore exists |
| **23** | `test_23_preflight_permits_clean_state` | Preflight | 1 | **PASS** | Preflight check passes cleanly when zero unresolved restores exist |
| **24** | `test_24_missing_authoritative_decision_fails_closed` | Authority | 1 | **PASS** | Missing/unreachable database returns null and fails closed |
| **25** | `test_25_artisan_status_command_executes_cleanly` | Artisan CLI | 4 | **PASS** | Executes `stockmate:restore-status --json` and validates output |
| **26** | `test_26_artisan_recover_command_fails_fast_on_invalid_uid` | Artisan CLI | 2 | **PASS** | Executes `stockmate:restore-recover` cleanly on clean UID |

---

## 3. Regression Test Matrix

All existing backup, restore, media, and locking suites were executed to verify zero regression across the system.

| Test Suite | Command | Tests | Assertions | Status | Duration |
|---|---|:---:|:---:|:---:|:---:|
| **Gate 3.3.1 Recovery CLI & Preflight** | `tests/Feature/SystemRestoreRecoveryCliAndPreflightTest.php` | 26 | 83 | **PASS** | 4.25s |
| **Backup/Restore Lock Mutual Exclusion** | `tests/Feature/SystemBackupRestoreLockMutualExclusionTest.php` | 10 | 34 | **PASS** | 0.44s |
| **Process Isolation Multi-Process Locking** | `tests/Feature/RestoreWriterLockProcessIsolationTest.php` | 2 | 9 | **PASS** | 0.37s |
| **System Restore Media Promotion** | `tests/Feature/SystemRestoreMediaPromotionTest.php` | 14 | 56 | **PASS** | 0.33s |
| **Media Staging & Extraction** | `tests/Feature/MediaStagingServiceTest.php` | 28 | 66 | **PASS** | 0.52s |
| **Store Backup & Restore** | `tests/Feature/StoreBackupAndRestoreTest.php` | 15 | 41 | **PASS** | 1.07s |
| **Store Backup Security Hardening** | `tests/Feature/StoreBackupSecurityHardeningTest.php` | 9 | 35 | **PASS** | 0.55s |
| **TOTAL** | **7 Suites** | **104** | **324** | **100% PASS** | **~7.5s** |

---

## 4. Protected Database Invariant Verification (`stock_movements.id = 3234`)

Verified via `SystemRestorePreflightService::validateProtectedInvariant()` against the live MariaDB container:

```json
{
    "valid": true,
    "id": 3234,
    "canonical_hash": "3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58",
    "product_verified": true,
    "warehouse_verified": true
}
```

- **Computed SHA-256:** `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`
- **Expected SHA-256:** `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`
- **Verification Verdict:** **MATCH CONFIRMED / 100% PRESERVED**.

---

## 5. Security & Boundary Compliance Checklist

| Rule / Invariant | Status | Evidence / Justification |
|---|:---:|---|
| **Zero Production Access** | **COMPLIANT** | Zero network calls to Hostinger or live domains |
| **Actual Restore Execution Remains Disabled** | **COMPLIANT** | `SystemRestoreCommand` executes preflight only |
| `--force` Does Not Bypass Restore Restriction | **COMPLIANT** | Verified; `--force` only bypasses interactive preflight confirmation |
| **Zero HTTP Exposure for Recovery** | **COMPLIANT** | Verified in Test 19; no routes exist for status or recovery |
| **No Boot-Time Recovery Execution** | **COMPLIANT** | Verified in Test 20; recovery is strictly manual CLI |
| **Zero Business Data Mutation** | **COMPLIANT** | All tests used isolated temporary directories under `storage/app/private/test_*` |
| **Zero Git Mutations** | **COMPLIANT** | No `git commit`, `git push`, `git reset`, or branch switches performed |
| **Stop Gate Respected** | **COMPLIANT** | Halted at Gate 3.3.1; Gate 3.3.2 not commenced |
