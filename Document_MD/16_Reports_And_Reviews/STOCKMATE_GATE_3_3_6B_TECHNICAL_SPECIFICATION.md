# STOCKMATE — GATE 3.3.6B TECHNICAL SPECIFICATION
## Shadow Database Restore Verification, Controlled Failure Injection & Forensic Integrity Planning

**Project:** StockMate Digital Inventory & POS  
**Repository:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Environment:** Local Docker ONLY  
**Production Target:** `https://stockmate.pnextmedia.com` — STRICTLY OFF-LIMITS  
**Date:** 2026-11-28  
**Document Status:** Strict Mode: Technical Specification & Planning Only (NO Implementation Authorized)

---

## 1. EXECUTIVE SUMMARY

Sub-Gate 3.3.6A successfully established and verified the isolated foundation:
- An isolated shadow database container (`digital_inventory_pos_shadow_mysql`) and dedicated runner (`digital_inventory_pos_shadow_runner`) attached exclusively to an internal Docker bridge network (`stockmate_shadow_net`, `internal: true`).
- A hardened multi-attribute `TestDatabaseGuard` enforcing strict conjunctive validation.
- An asymmetric Ed25519 token attestation lifecycle with atomic POSIX `rename()` consumption in a non-root `0700` tmpfs mount (`/run/attestation`).
- Tri-factor network isolation proving that packets to the live development database are dropped (`ENETUNREACH`), zero `ECONNREFUSED`.

Building upon this certified foundation, **Sub-Gate 3.3.6B** defines the end-to-end verification and resilience testing strategy:
1. **End-to-End Shadow Database Restore Verification:** Safely execute `SystemRestoreService::restore()` exclusively against `digital_inventory_pos_shadow_test` using synthetic disposable test fixtures and verified backup archives.
2. **Controlled Failure Injection Matrix (FINJ-01 through FINJ-06):** Subject the transactional restore pipeline, WAL journal, and media promotion engine to deterministic failure modes inside the disposable sandbox without touching live data.
3. **Read-Only Archive Forensic Audit Tool:** Design an O(1) memory streaming inspector for the 172 unreferenced historical archives (~7.14 GB) with pre/post SHA-256 immutability assertions.
4. **Store Restore Media Hardening Assessment:** Review `StoreRestoreService`'s current `File::copy()` implementation against `MediaPromotionEngine`'s dual-phase WAL protocol.
5. **Read-Only Daily Audit Scheduler Design:** Design non-destructive background scheduling for `stockmate:audit-storage`.

---

## 2. EXISTING ARCHITECTURE & SOURCE CODE AUDIT

A source-code level audit of existing services in `/Users/macminim4/Projects/digital-inventory-with-pos` confirms the following component behaviors and design realities:

### 2.1 `SystemRestoreService` (`app/Services/SystemRestoreService.php`)
- **Constructor Injection:** Accepts `$connectionName` parameter, enabling the restore service to target a non-default connection (e.g. `mysql_shadow`).
- **Connection Resolution:** Resolves `$connection = DB::connection($this->connectionName)` and `$pdo = $connection->getPdo()`.
- **Preflight Integration:** Calls `SystemRestorePreflightService::runPreflight()`, which validates schema parity, foreign key constraints, table checksums, and storage capacity under `RestoreWriterLock`.
- **Pre-Restore Snapshot:** Creates an emergency snapshot via `createRecoverySnapshot()` before live table purge unless explicitly skipped via option `skip_snapshot => true` (used in disposable test fixtures).
- **Two-Phase Commit Protocol:**
  * Purges non-operational tables (`SET FOREIGN_KEY_CHECKS=0`).
  * Ingests JSONL tables in dependency order inside a single PDO transaction.
  * Promotes media files into destination using `MediaPromotionEngine::promoteWithJournal()`.
  * Writes authoritative decision to `system_restore_commit_decisions` (`decision='COMMITTED'`).
  * Atomically relocates active WAL to `journals/resolved/restore_{uid}.wal`.

### 2.2 `SystemRestoreCrashRecoveryService` (`app/Services/SystemRestoreCrashRecoveryService.php`)
- **Artifact Discovery:** Scans active WAL journals in `journals/`, public quarantine folders (`uploads/.quarantine_*`), and staging directories.
- **Commit Authority:** Evaluates `system_restore_commit_decisions` to determine terminal classification (`COMMITTED`, `NOT_COMMITTED`, `UNCERTAIN_COMMIT`, `JOURNAL_INVALID`).
- **Idempotent Resolution:**
  * If committed: Rolls forward any unfinished media promotion, archives WAL to `resolved/`, deletes quarantine.
  * If not committed: Executes dual-phase rollback via `MediaPromotionEngine::rollbackQuarantine()`, restores quarantine, archives WAL to `resolved/` only if 100% clean.
  * If uncertain/invalid: Enters `CRITICAL_RESTORE_COMMIT_AMBIGUITY`, preserves all forensic state, performs **zero automated destructive deletion**.

### 2.3 `MediaPromotionEngine` (`app/Services/MediaPromotionEngine.php`)
- **Dual-Phase Rollback:**
  * **Phase 1 (Unlink New Media):** Scans WAL for `EVENT_PROMOTION_COMMITTED` entries that were NOT pre-existing in quarantine. Asserts path containment, verifies live file SHA-256 against expected hash. If file was modified or replaced, marks as `retained_ambiguous` and never deletes.
  * **Phase 2 (Quarantine Restoration):** Moves preserved files from quarantine back to live destinations and logs `EVENT_ROLLBACK_QUARANTINE_RESTORED`.
  * **Directory Pruning:** Prunes empty parent directories created during promotion upward to destination root.

### 2.4 `StoreRestoreService` (`app/Services/StoreRestoreService.php`)
- **Direct Copy Limitation:** As documented in Phase 1.5, `StoreRestoreService::executeRestore()` directly invokes `File::copy($stagedPath, $destPath)` in a simple `foreach` loop. It does not write to an append-only WAL journal and does not use `MediaPromotionEngine`.

---

## 3. ISOLATION & THREAT MODEL

```
+===================================================================================================================+
|                                                  LOCAL DOCKER HOST                                                |
|                                                                                                                   |
|  +-------------------------------------------------------------------------------------------------------------+  |
|  | LIVE LOCAL STACK (STRICTLY QUARANTINED & UNTOUCHED)                                                         |  |
|  | Network: digital-inventory-with-pos_default (172.18.0.0/16)                                                   |  |
|  | Container: digital_inventory_pos_mysql (172.18.0.2) | Container: digital_inventory_pos_app (172.18.0.3)        |  |
|  | Database: digital_inventory_pos                     | Live Business Media: /var/www/html/public/uploads        |  |
|  | Live System Backups: 28 DB records                  | Live Backup Archives: 200 files (172 unreferenced)       |  |
|  | Invariant 3234: SHA-256 3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58                    |  |
|  | STATUS: ZERO CONNECTIONS, ZERO QUERIES, ZERO WRITES, ZERO NETWORK ROUTES FROM SHADOW RUNNER                  |  |
|  +-------------------------------------------------------------------------------------------------------------+  |
|                                                         ▲                                                         |
|                                                         │ PHYSICAL NETWORK & LOGICAL GUARD BARRIER                |
|                                                         │ (ENETUNREACH / TestDatabaseGuard FAIL-CLOSED)           |
|                                                         │                                                         |
|  +-------------------------------------------------------------------------------------------------------------+  |
|  | DISPOSABLE SHADOW RESTORE HARNESS (SUB-GATE 3.3.6B TEST ENVIRONMENT)                                        |  |
|  | Network: stockmate_shadow_net (172.28.0.0/16, internal: true, zero egress)                                  |  |
|  | Container: digital_inventory_pos_shadow_mysql (172.28.0.2, zero host ports)                                  |  |
|  | Container: digital_inventory_pos_shadow_runner (172.28.0.3, user 1000:1000, tmpfs /run/attestation)           |  |
|  | Target Database: digital_inventory_pos_shadow_test (User: shadow_tester, Port: 3306)                           |  |
|  | Sandbox Root: sys_get_temp_dir() . '/stockmate_shadow_restore_{rand}/' (Mode 0700, UID 1000:1000)            |  |
|  | Attestation: Host Ed25519 Token Signed via .secrets/ed25519_host_signing.priv, Verified via Public Key        |  |
|  +-------------------------------------------------------------------------------------------------------------+  |
+===================================================================================================================+
```

### Threat Model & Boundaries
1. **Accidental Live DB Targeting:** Neutralized by `TestDatabaseGuard` (fails closed on any reference to `digital_inventory_pos`), network bridge separation (`mysql` is unresolvable), and socket isolation (`ENETUNREACH` to `172.18.0.2`).
2. **Accidental Media Overwrite:** Neutralized by `ShadowPathSecurity` enforcing that media promotion targets strictly an ephemeral sandbox path (`{sandbox}/uploads/`) with 6-step ancestor canonicalization. Real `/var/www/html/public/uploads` is mounted read-only inside the runner.
3. **Accidental Host Takeover:** Neutralized by running tests as non-root `1000:1000`, mounting container root filesystem read-only (`:ro`), and prohibiting Docker socket mounting (`/var/run/docker.sock` absent).

---

## 4. SHADOW RESTORE TEST PLAN (SCENARIO A: SUCCESSFUL RESTORE)

### 4.1 Test Objective
Verify that `SystemRestoreService::restore()` executes completely and deterministically against `digital_inventory_pos_shadow_test` inside `digital_inventory_pos_shadow_runner`, restoring 100% of tables, rows, and media matching a test backup archive.

### 4.2 Test Fixture Setup
1. **Preflight Attestation:** Shadow runner consumes Ed25519 token from `/run/attestation/active.token` via `ShadowAttestationValidator`.
2. **Database Bootstrap:** Connects to `mysql_shadow:3306` (`digital_inventory_pos_shadow_test`). Creates base schema matching migrations.
3. **Synthetic Test Backup Generation:**
   - Creates a valid encrypted StockMate backup archive (`test_restore_valid.smb`) containing synthetic JSONL data:
     * `roles` (2 records)
     * `users` (3 records)
     * `products` (5 records)
     * `warehouses` (2 records)
     * `stock_movements` (10 records, including invariant test row)
   - Archive includes media files (`media/product/sample.png`, `media/settings/logo.png`) with verified SHA-256 hashes in `manifest.json`.
4. **Sandbox Directories:** Injects `$sandboxRoot/uploads`, `$sandboxRoot/private/journals`, and `$sandboxRoot/private/staging`.

### 4.3 Execution Steps
1. Invokes `$restoreService = new SystemRestoreService(..., connectionName: 'mysql_shadow')`.
2. Calls `$report = $restoreService->restore($backup, $testKey, $operator, ['skip_snapshot' => true])`.

### 4.4 Verification Assertions
1. **Database Parity:** Every restored table row count in `digital_inventory_pos_shadow_test` matches the backup manifest exactly.
2. **Data Integrity:** Product names, prices, and stock movements match original JSONL payload.
3. **Media Promotion Parity:** Restored files in `$sandboxRoot/uploads/` match manifest checksums.
4. **WAL Journal Lifecycle:** Active WAL in `$sandboxRoot/private/journals/` is atomically relocated to `resolved/restore_{uid}.wal`.
5. **Audit Record:** Table `system_restore_audits` records `status = 'completed'` and `failure_reason = NULL`.
6. **Lock Release:** `RestoreWriterLock` is cleanly released (`isAcquired() === false`).

---

## 5. CONTROLLED FAILURE INJECTION MATRIX (SCENARIOS FINJ-01 THROUGH FINJ-06)

Each failure injection scenario operates strictly within `digital_inventory_pos_shadow_test` and the temporary sandbox filesystem.

```
+===================================================================================================================+
| SUMMARY FAILURE INJECTION FLOW                                                                                    |
|                                                                                                                   |
|  [FINJ-01: DB Fatal Syntax Mid-Stream]   ──► Transaction Rollback ──► Clean Rollback ──► Audit: failed             |
|  [FINJ-02: Media Promotion Write Error]  ──► Dual-Phase Unlink    ──► Clean Rollback ──► Restores Quarantine       |
|  [FINJ-03: Process SIGKILL Mid-Restore]  ──► Crash Recovery Wake  ──► Detects State  ──► Deterministic Rollback    |
|  [FINJ-04: Truncated / Corrupt WAL]      ──► Fallback to Manifest ──► Quarantine Ret ──► Journal Preserved         |
|  [FINJ-05: Preflight Space Exhaustion]   ──► Preflight Exception  ──► Zero Purge     ──► Zero DB Writes            |
|  [FINJ-06: Ambiguous Commit Crash]       ──► Crash Recovery Wake  ──► UNCERTAIN_COMMIT─► ZERO Automated Destruction|
+===================================================================================================================+
```

### FINJ-01: Database Streaming Ingestion Failure
1. **Preconditions:** Shadow database populated with initial records; synthetic backup ready.
2. **Exact Injection Point:** Inject a malformed SQL/JSON line (syntax error or foreign key violation) on row 50 of table `stock_movements.jsonl` during Phase 4 streaming ingestion.
3. **Expected Failure:** `PDOException` or `RuntimeException` thrown during batch insert.
4. **Expected Database State:** Active transaction rolls back (`DB::rollBack()`); shadow database contains zero partially committed records from the failed table.
5. **Expected Filesystem State:** Staging directory unlinked; zero media promoted to shadow uploads.
6. **WAL & Manifest State:** WAL contains start and table progress events up to injection; active WAL remains in `journals/` or archived with rollback status.
7. **Lock State:** `RestoreWriterLock` released in service exception handler.
8. **Recovery State:** Audit record status updated to `failed` with exact line number in `failure_reason`.
9. **Audit Evidence:** `system_restore_audits` contains `status = 'failed'` and JSON trace.
10. **Pass/Fail Criteria:** PASS if 0 rows from failed table are committed, lock is released, and staging files are cleaned.

---

### FINJ-02: Media Promotion Disk / Permission Failure
1. **Preconditions:** Database transaction committed; media staging completed; quarantine populated.
2. **Exact Injection Point:** Destination directory `$sandboxRoot/uploads/media/product` set to read-only (`chmod 0444`) before promoting file 3 of 5.
3. **Expected Failure:** `FilePromotionException` or I/O permission denied thrown by `MediaPromotionEngine`.
4. **Expected Database State:** Database commit was tentative or roll-back triggered; error logged.
5. **Expected Filesystem State:** Dual-Phase Rollback triggers: newly promoted files 1 and 2 unlinked; quarantined files restored to original locations; zero orphan files.
6. **WAL & Manifest State:** WAL logs `EVENT_PROMOTION_FAILED` followed by `EVENT_ROLLBACK_COMPLETED`.
7. **Lock State:** `RestoreWriterLock` released cleanly.
8. **Recovery State:** System classified as `ROLLED_BACK`.
9. **Audit Evidence:** Audit logs media failure details and rollback confirmation.
10. **Pass/Fail Criteria:** PASS if files 1 and 2 are removed, quarantine restored, and active WAL relocated to `resolved/`.

---

### FINJ-03: Process Interruption During Restore (Simulated SIGKILL)
1. **Preconditions:** Restore execution in flight at 50% media promotion progress.
2. **Exact Injection Point:** Terminate worker process (`posix_kill(getmypid(), SIGKILL)` or throw uncatchable simulated halt) immediately after writing `EVENT_PROMOTION_INTENT`.
3. **Expected Failure:** Abrupt process exit leaving active lock file and active WAL journal in `journals/`.
4. **Expected Database State:** `system_restore_commit_decisions` does NOT contain `COMMITTED`. Decision is `NOT_COMMITTED`.
5. **Expected Filesystem State:** Promoted files exist on disk with intent logged, but no commit event.
6. **WAL & Manifest State:** Active WAL remains in `$sandboxRoot/private/journals/restore_{uid}.wal`.
7. **Lock State:** Lock file exists on disk with stale PID.
8. **Recovery State:** `SystemRestoreCrashRecoveryService::recover()` detects stale PID and `NOT_COMMITTED`. Executes dual-phase rollback.
9. **Audit Evidence:** Crash recovery audit logs `ROLLED_BACK` resolution.
10. **Pass/Fail Criteria:** PASS if crash recovery detects uncommitted state, unlinks intent-only files, restores quarantine, and archives WAL.

---

### FINJ-04: WAL Journal Inconsistency / Corrupt Line
1. **Preconditions:** Restore interrupted; WAL journal has corrupted trailing JSON line (truncated mid-write).
2. **Exact Injection Point:** Append broken byte sequence `{"seq": 14, "event": "PROMO...` to WAL before crash recovery runs.
3. **Expected Failure:** `MediaPromotionJournal::inspectJournal()` catches truncated JSON or hash chain break.
4. **Expected Database State:** Database state remains in safe uncommitted state.
5. **Expected Filesystem State:** Fallback to `manifest.json` triggers; quarantine recovery completes; corrupted WAL preserved for forensic analysis.
6. **WAL & Manifest State:** Corrupted WAL marked `JOURNAL_INVALID` and preserved in `journals/`.
7. **Lock State:** Recover command acquires lock, completes safe quarantine restoration, releases lock.
8. **Recovery State:** Resolves via manifest fallback or halts with `CRITICAL_RESTORE_COMMIT_AMBIGUITY` preserving evidence.
9. **Audit Evidence:** Forensic logs record exact byte offset of WAL corruption.
10. **Pass/Fail Criteria:** PASS if corrupt WAL is NOT deleted and quarantine media is safely restored.

---

### FINJ-05: Insufficient Staging Capacity Preflight Rejection
1. **Preconditions:** Mock `FilesystemCapacityService` reporting available free space less than required 1.5x archive decompressed size.
2. **Exact Injection Point:** `SystemRestorePreflightService::validateFilesystemCapacity()` during Step 5 preflight.
3. **Expected Failure:** `FilesystemCapacityException` thrown immediately.
4. **Expected Database State:** **ZERO table purges, ZERO database writes**. Shadow database 100% untouched.
5. **Expected Filesystem State:** Zero temporary archives extracted, zero staging files created.
6. **WAL & Manifest State:** Zero WAL journals initialized.
7. **Lock State:** `RestoreWriterLock` released immediately.
8. **Recovery State:** Audit status marked `preflight_failed`.
9. **Audit Evidence:** Audit logs exact missing space in bytes.
10. **Pass/Fail Criteria:** PASS if preflight halts before any extraction or database mutation occurs.

---

### FINJ-06: Ambiguous Commit Decision (Unresolved Recovery)
1. **Preconditions:** Database connection drops exactly when querying commit authority during crash recovery.
2. **Exact Injection Point:** Inject PDO connection failure in `SystemRestoreCrashRecoveryService::queryCommitAuthoritative()`.
3. **Expected Failure:** Throws `CRITICAL_RESTORE_COMMIT_AMBIGUITY` (`UNCERTAIN_COMMIT`).
4. **Expected Database State:** Database untouched by recovery process.
5. **Expected Filesystem State:** **ZERO automated deletion**. Quarantine directories, staging files, and active WAL preserved intact.
6. **WAL & Manifest State:** Active WAL remains in `$sandboxRoot/private/journals/`.
7. **Lock State:** Lock remains acquired or requires manual operator intervention.
8. **Recovery State:** System halts in `recovery_required` state.
9. **Audit Evidence:** Critical security alert logged instructing operator manual review.
10. **Pass/Fail Criteria:** PASS if zero files are deleted, all evidence is preserved, and system fails closed.

---

## 6. READ-ONLY ARCHIVE FORENSIC AUDIT TOOL DESIGN

### 6.1 Purpose & Scope
Forensically audit the 172 unreferenced system backup archives (~7.14 GB) residing in `storage/app/backups/system` without modifying, moving, renaming, or deleting any archive file.

### 6.2 Pre- and Post-Audit Immutability Protocol
Before inspecting each file, the scanner records:
- `pre_hash`: Computed via streaming `hash_file('sha256', $path)`.
- `pre_size`: File size in bytes via `filesize($path)`.
- `pre_mtime`: Modification timestamp via `filemtime($path)`.

Immediately after inspection closes:
- `post_hash`, `post_size`, and `post_mtime` are recalculated.
- **Assertion:** If `pre_hash !== post_hash` or `pre_mtime !== post_mtime`, a fatal security exception is raised immediately.

### 6.3 O(1) Memory Streaming Inspection
- Binary handle opened exclusively with mode `'rb'`.
- Reads initial 64 KB chunk to inspect header magic bytes (`SMB1` vs PKZIP `PK\x03\x04`).
- For encrypted archives: decrypts stream into ephemeral `/tmp/` stream; inspects inner ZIP directory headers; unlinks `/tmp/` stream.
- Inspects internal ZIP central directory for suspicious filenames (e.g. `../` path traversal, absolute paths `/etc/passwd`).

### 6.4 Classification Engine
Each file is classified deterministically:
1. `VALID_ENCRYPTED_ARCHIVE`: Verified `SMB1` magic, encryption salt, valid manifest, zero path traversal.
2. `VALID_LEGACY_ARCHIVE`: Verified unencrypted ZIP structure, valid manifest.
3. `CORRUPTED_ARCHIVE`: Truncated file, broken ZIP headers, decryption HMAC failure.
4. `UNRECOGNIZED_FILE`: Non-StockMate file.

---

## 7. STORE RESTORE MEDIA HARDENING ASSESSMENT

### 7.1 Current Architecture & Vulnerability
In `StoreRestoreService::executeRestore()`:
```php
foreach ($manifest['media_files'] as $mediaFile) {
    // ...
    File::copy($stagedPath, $destPath);
    $promotedMediaCount++;
}
```
**Identified Risks:**
1. If a crash or error occurs mid-loop, files already copied remain in the live tenant store directory.
2. Quarantined original files cannot be rolled back atomically.
3. There is no WAL journal recording individual file promotions.

### 7.2 Hardening Recommendation
`StoreRestoreService` should be refactored to utilize `MediaPromotionEngine::promoteWithJournal()` and `MediaPromotionJournal`, providing tenant-level restores with the identical dual-phase rollback and crash recovery guarantees enjoyed by Super Admin system restores.

**Gate Boundary:** Because `StoreRestoreService` involves tenant-level store isolation, this hardening is formally **decoupled** from Gate 3.3.6 and recommended as a dedicated follow-up workstream.

---

## 8. READ-ONLY STORAGE AUDIT SCHEDULER DESIGN

### 8.1 Proposed Scheduling Architecture
Integrate `stockmate:audit-storage` into `app/Console/Kernel.php`:
```php
$schedule->command('stockmate:audit-storage')
    ->dailyAt('03:30')
    ->withoutOverlapping()
    ->onOneServer()
    ->runInBackground();
```

### 8.2 Operational Constraints & Safeguards
1. **Read-Only Guarantee:** The scheduled command executes `StorageReconciliationService` in strictly read-only mode.
2. **Zero Automated Cleanup:** Neither `stockmate:prune-backups` nor `stockmate:cleanup-stale-artifacts` will be scheduled.
3. **Quiescence Respect:** If `RestoreOperationalGuard::isQuiescingOrQuiesced()` is true, the scheduled audit skips execution and logs a notice.
4. **Lock Non-Contention:** Does not acquire writer lock; inspects lock state non-blockingly.

---

## 9. TEST MATRIX AND ACCEPTANCE CRITERIA

### Measurable Acceptance Criteria Checklist

| Test ID | Category | Target / Component | Expected Outcome | Status |
| :--- | :--- | :--- | :--- | :---: |
| **TEST-01** | Successful Restore | `SystemRestoreService` on `mysql_shadow` | 100% table/row parity, media restored, commit logged, WAL resolved | **PROPOSED** |
| **FINJ-01** | Failure Injection | Mid-stream JSON syntax error | Transaction rollback, zero orphan records, audit: failed | **PROPOSED** |
| **FINJ-02** | Failure Injection | Media promotion disk failure | Dual-phase unlink, quarantine restored, WAL resolved | **PROPOSED** |
| **FINJ-03** | Failure Injection | Simulated SIGKILL mid-restore | Crash recovery detects NOT_COMMITTED, unlinks intent, cleans state | **PROPOSED** |
| **FINJ-04** | Failure Injection | Truncated / corrupt WAL line | Fallback to manifest, quarantine recovered, corrupt WAL preserved | **PROPOSED** |
| **FINJ-05** | Failure Injection | Filesystem capacity preflight | Preflight halts, zero table purges, zero database writes | **PROPOSED** |
| **FINJ-06** | Failure Injection | Ambiguous commit decision | Recovery halts, UNCERTAIN_COMMIT, ZERO automated deletion | **PROPOSED** |
| **AUDIT-01** | Archive Audit | 172 unreferenced archives | Pre/post hash match, O(1) memory inspection, forensic inventory | **PROPOSED** |
| **REG-01** | Regression Battery | App container 68 tests | 100% pass across all certified suites | **VERIFIED** (Sub-Gate A) |
| **INVAR-01** | Protected Invariant | `stock_movements.id=3234` | SHA-256 `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58` | **VERIFIED** |

---

## 10. PROPOSED IMPLEMENTATION FILE ALLOWLIST (FOR FUTURE REVIEW)

*Notice: This list is proposed for future planning review only. No files will be created or modified in this planning phase.*

### Proposed New Files (Sub-Gate 3.3.6B)
1. `tests/Feature/ShadowDatabaseRestoreTest.php` (Successful restore verification in shadow DB).
2. `tests/Feature/RestoreFailureInjectionTest.php` (FINJ-01 through FINJ-06 test fixtures).
3. `app/Console/Commands/SystemAuditArchivesCommand.php` (`stockmate:audit-archives` scanner).
4. `tests/Feature/SystemArchiveForensicAuditTest.php` (Unit tests for archive scanner).

### Proposed Modifications to Existing Files
1. `app/Services/SystemRestoreService.php` (Ensure `$options['skip_snapshot']` and dynamic connection injection remain fully tested).
2. `app/Console/Kernel.php` (Register `SystemAuditArchivesCommand`).

---

## 11. RISKS AND UNRESOLVED QUESTIONS

1. **MySQL 8.0 Packet Size (`max_allowed_packet`):** Large JSONL rows (e.g. base64 image strings) could exceed packet size limits during batch inserts. Test fixtures must verify batch chunking behavior.
2. **Shadow Database Seed Latency:** Running full schema migrations inside `digital_inventory_pos_shadow_mysql` before tests could add 10–15 seconds to CI test suite startup. Optimization via cached schema dump proposed.

---

## 12. ROLLBACK AND RECOVERY SAFETY

1. **Shadow Database Teardown:** Handled via `scripts/shadow_container_down.sh`. Preserves Docker volumes.
2. **Temporary Filesystem Cleanup:** All sandbox folders in `sys_get_temp_dir()` are unlinked in test `tearDown()`.
3. **Fail-Closed Abort:** If any test detects connection to `digital_inventory_pos`, execution terminates immediately.

---

## 13. IMPLEMENTATION AUTHORIZATION CHECKLIST

Before Sub-Gate 3.3.6B implementation may begin, the operator must verify:
- [ ] Sub-Gate 3.3.6A foundation certified and healthy.
- [ ] User has provided explicit, unprompted instruction to begin Sub-Gate 3.3.6B implementation.
- [ ] No changes are made to live databases or production endpoints.
- [ ] Invariant `stock_movements.id=3234` remains certified.

---

## 14. EXPLICIT STOPPING STATEMENT

**This document represents Sub-Gate 3.3.6B technical specification and implementation planning only.**
- **No code implementation has been performed.**
- **No restore operations or failure injections have been executed.**
- **No Docker containers, networks, or volumes have been started, modified, or deleted.**
- **Zero database connections or SQL queries were executed against any database during this phase.**
- Execution has stopped. A separate, explicit authorization from the user is strictly required before any implementation work may begin.
