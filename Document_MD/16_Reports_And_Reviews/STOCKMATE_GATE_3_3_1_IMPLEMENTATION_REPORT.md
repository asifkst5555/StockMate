# STOCKMATE — GATE 3.3.1 IMPLEMENTATION REPORT
## Recovery CLI & Unresolved Restore Detection

**Implementation Date:** 2026-11-27  
**Project:** `digital-inventory-with-pos`  
**Target Environment:** Local Docker (`digital_inventory_pos_app`, `digital_inventory_pos_mysql`)  
**Production Access:** None (Hostinger untouched)  
**Gate Status:** **GATE 3.3.1 COMPLETED AND CERTIFIED**  
**Mandatory Stop Gate:** **HALTED AT GATE 3.3.1 — GATE 3.3.2 NOT STARTED**

---

## 1. Executive Summary

This report documents the successful implementation and verification of **Gate 3.3.1 (Recovery CLI & Unresolved Restore Detection)**.

All objectives authorized for Gate 3.3.1 have been implemented, tested, and verified:
1. **Read-Only Recovery Status CLI:** Implemented `php artisan stockmate:restore-status` to inspect restore locks, WAL journals, quarantine directories, staging directories, and database commit decisions without performing any file or database mutations.
2. **Safe Manual Recovery CLI:** Implemented `php artisan stockmate:restore-recover` to reconcile crashed or interrupted restores under an exclusive `RestoreWriterLock`, supporting safe roll-forward for committed restores and rollback for uncommitted restores.
3. **Artifact Scanning & Classification Engine:** Extended `SystemRestoreCrashRecoveryService` with comprehensive artifact discovery across public and private quarantine folders, staging directories, temporary folders, and WAL journals.
4. **O(1) Streaming Journal Verification:** Added `MediaPromotionJournal::inspectJournal()`, an O(1) memory streaming validator capable of verifying multi-hundred-megabyte WAL journals against sequence gaps, truncated JSON, hash chain violations, and HMAC mismatches without memory exhaustion.
5. **Restore Preflight Blocking:** Upgraded `SystemRestorePreflightService::runPreflight()` to detect unresolved restores and fail closed with actionable error messages, preventing new restores from overwriting or orphaning historical media.
6. **Deterministic Failure Handling:** Enforced fail-closed behavior on `UNCERTAIN_COMMIT` (database unavailable or ambiguous) and `JOURNAL_INVALID` (corrupted WAL), strictly preserving all forensic evidence and quarantine folders.
7. **Protected Invariant Preserved:** The critical protected row `stock_movements.id = 3234` remains 100% untouched and matches canonical SHA-256 `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`.

---

## 2. Files Created and Modified

| Action | File Path | Description |
|---|---|---|
| **Created** | `app/Console/Commands/SystemRestoreStatusCommand.php` | Strictly read-only CLI command (`stockmate:restore-status`) reporting lock state, journal health, directory artifacts, commit decisions, and recovery classifications. Supports `--json` and `--restore-uid`. |
| **Created** | `app/Console/Commands/SystemRestoreRecoverCommand.php` | Manual crash recovery command (`stockmate:restore-recover`) enforcing exclusive lock acquisition, interactive confirmation, journal verification, and idempotent roll-forward/rollback. |
| **Created** | `tests/Feature/SystemRestoreRecoveryCliAndPreflightTest.php` | Comprehensive automated test suite containing 26 focused tests covering all 24 required scenarios plus Artisan execution tests. |
| **Modified** | `app/Services/MediaPromotionJournal.php` | Added `inspectJournal()` static method providing streaming O(1) memory journal validation, error categorization, and sequence/HMAC verification. |
| **Modified** | `app/Services/SystemRestoreCrashRecoveryService.php` | Added `scanArtifacts()`, `inspectOperation()`, `getRecoveryStatus()`, `detectUnresolvedRestores()`, and `recoverOperation()`. Enforced idempotent resolution and lock acquisition. |
| **Modified** | `app/Services/SystemRestorePreflightService.php` | Integrated unresolved restore detection into `runPreflight()`, blocking new restores when unresolved recovery artifacts exist. |

---

## 3. Exact Commands Implemented

### 1. `php artisan stockmate:restore-status`
- **Signature:** `stockmate:restore-status {--json : Output report in structured JSON format} {--key-file= : Path to secure encryption key file (permissions 0400/0600)} {--restore-uid= : Specific restore UID to inspect}`
- **Permissions / Execution:** Strictly restricted to CLI execution (`php_sapi_name() === 'cli' || app()->runningInConsole()`).
- **Mutation Guarantee:** **Zero mutations**. Does not alter locks, files, directories, or database records.
- **Exit Codes:**
  - `0 (Command::SUCCESS)`: System is `CLEAN` (no unresolved restore operations).
  - `1 (Command::FAILURE)`: System has unresolved restores, invalid journals, uncertain commits, or active locks blocking new restores.

### 2. `php artisan stockmate:restore-recover`
- **Signature:** `stockmate:restore-recover {restore_uid? : The UUID/UID of the unresolved restore operation to recover} {--key-file= : Path to secure encryption key file (permissions 0400/0600)} {--force : Force execution without interactive confirmation}`
- **Permissions / Execution:** Strictly restricted to CLI execution. Not exposed via HTTP routes, queues, or boot providers.
- **Locking:** Acquires persistent advisory `RestoreWriterLock::acquire($restoreUid, TYPE_RESTORE)`. Fails fast if another backup or restore operation holds the lock.
- **Exit Codes:**
  - `0 (Command::SUCCESS)`: Recovery completed cleanly (rolled forward, rolled back, or already resolved).
  - `1 (Command::FAILURE)`: Recovery failed, ambiguous commit status encountered, invalid journal, or cancelled by user.

---

## 4. Recovery State Machine & Classification Rules

The recovery engine classifies restore operations into six deterministic states:

```
                                  +-----------------------------+
                                  |    Artifact & Journal Scan  |
                                  +-----------------------------+
                                                 |
                     +---------------------------+---------------------------+
                     |                                                       |
            [Journal Exists]                                         [Journal Missing]
                     |                                                       |
                     v                                                       v
         +-----------------------+                               +-----------------------+
         |  Validate WAL & HMAC  |                               | Any Quarantine/Stage? |
         +-----------------------+                               +-----------------------+
           |                   |                                   |                   |
        [Valid]             [Invalid]                            [Yes]                [No]
           |                   |                                   |                   |
           v                   v                                   v                   v
+----------------------+ JOURNAL_INVALID                      INCOMPLETE             CLEAN
| Query MariaDB Commit | (Fail Closed / Preserve)              (Fail Closed)       (Preflight OK)
+----------------------+
  |         |        |
[True]   [False]   [Null]
  |         |        |
  v         v        v
COMMITTED  NOT_     UNCERTAIN_COMMIT
(Roll      COMMITTED(Ambiguity / Fail Closed)
Forward)  (Rollback)
```

### Classification Details
| Classification | Preflight Behavior | Recovery Action | File Disposition |
|---|:---:|---|---|
| **CLEAN** | **Permitted** | None (No-op) | Normal operating state |
| **COMMITTED** | **BLOCKED** | Roll forward | Promoted media retained; quarantine purged; journal archived |
| **NOT_COMMITTED** | **BLOCKED** | Roll back | Quarantined files restored to destination; quarantine purged; staging deleted; journal archived |
| **UNCERTAIN_COMMIT** | **BLOCKED** | **Preserve & Fail Closed** | Zero files touched; halts with `CRITICAL_RESTORE_COMMIT_AMBIGUITY` |
| **JOURNAL_INVALID** | **BLOCKED** | **Preserve & Fail Closed** | Zero files touched; halts with `Journal is invalid or corrupted` |
| **INCOMPLETE** | **BLOCKED** | **Preserve & Fail Closed** | Zero files touched; requires operator investigation |

---

## 5. Lock Behavior & Concurrency Safety

1. **Persistent Advisory `flock`:** All manual recovery operations acquire `RestoreWriterLock` with `TYPE_RESTORE`.
2. **Mutual Exclusion:**
   - A concurrent backup attempting to run during recovery is rejected immediately (`LOCK_EX | LOCK_NB` fails fast).
   - Recovery attempting to run during an active restore is rejected immediately.
3. **Container Dependency Injection Parity:** Tested via Reflection that container-resolved services share the exact in-memory lock instance (`spl_object_id` identical).
4. **Process Termination:** If a recovery process is killed (`SIGKILL`), the OS kernel automatically releases the advisory file lock without corrupting the inode.

---

## 6. WAL & HMAC Validation Details

- Reuses `MediaPromotionJournal` HMAC-SHA256 signature chaining.
- Monotonic sequence verification: sequence numbers must begin at 1 and increment by exactly 1 per line without gaps.
- Hash chaining: each entry verifies `prev_hash` against the HMAC of the preceding entry.
- Streaming evaluation: reads lines using a 64KB line buffer without accumulating memory arrays, ensuring safe execution even on multi-hundred-megabyte journals.

---

## 7. Preflight Blocking Behavior

`SystemRestorePreflightService::runPreflight()` now executes `detectUnresolvedRestores()` as its very first step:
```php
$unresolved = $this->crashRecoveryService->detectUnresolvedRestores($encryptionKey);
if (!empty($unresolved)) {
    throw new RuntimeException("System restore preflight blocked: Unresolved restore operations detected in system...");
}
```
If ANY journal, quarantine directory, or staging directory remains from a prior interrupted operation:
- Preflight aborts immediately with zero database or archive extraction operations.
- The administrator is directed to `php artisan stockmate:restore-status` and `php artisan stockmate:restore-recover`.

---

## 8. Verified Invariants & Safety Confirmation

- **Actual Restore Execution Remains Disabled:** `SystemRestoreCommand` executes preflight only. `--force` does not execute actual restore.
- **Zero HTTP Exposure:** No route, controller, or webhook exposes restore or recovery commands over HTTP.
- **No Boot-Time Recovery:** Recovery is strictly manual CLI; no boot provider executes recovery automatically.
- **Protected Database Invariant:**
  - Table: `stock_movements`
  - ID: `3234`
  - Canonical SHA-256: `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58` (**100% MATCH / UNTOUCHED**).
- **Git State:** Zero commits, pushes, resets, or branch changes.
- **Environment:** Local Docker only (`digital_inventory_pos_app`, `digital_inventory_pos_mysql`). Zero Hostinger or production interaction.
