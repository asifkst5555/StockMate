# STOCKMATE — GATE 3.3.6 PHASE 1.5 TECHNICAL SPECIFICATION
## Isolated Shadow MySQL Verification, Controlled Failure Injection & Forensic Archive Audit

**Project:** StockMate Inventory & POS  
**Repository:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Environment:** Local Docker ONLY  
**Production Target:** `https://stockmate.pnextmedia.com` — STRICTLY OFF-LIMITS  
**Date:** 2026-11-28  
**Document Status:** Technical Specification & Implementation Plan ONLY (Planning Phase — No Code Changes Authorized)

---

## 1. HISTORICAL GATE 3.3.1 – 3.3.5 CORRECTED BASELINE

To ensure complete accuracy, this technical specification corrects and aligns with the verified gate audit reports across the entire Gate 3.3 series:

```
[Gate 3.3.1: Recovery CLI & WAL Scanner]
  │  ├── stockmate:restore-status (Read-Only State & Journal Diagnostics)
  │  ├── stockmate:restore-recover (Exclusive Lock Crash Recovery: Roll-Forward/Rollback)
  │  └── O(1) Memory Streaming WAL Inspection (MediaPromotionJournal)
  ▼
[Gate 3.3.2: Operational Quiescence & Middleware Hardening]
  │  ├── RestoreOperationalGuard (Quiescence State Machine: QUIESCING -> QUIESCED -> RESUMING)
  │  ├── RestoreQuiescenceGuardMiddleware (HTTP 503 X-Restore-Quiescent Protection)
  │  └── Static Asset Prefix Hardening (Mutating HTTP methods blocked before file serving)
  ▼
[Gate 3.3.3: Preflight Relational Verification & Multi-Process Concurrency]
  │  ├── SystemRestorePreflightService (Foreign keys, schema parity, relational dependencies)
  │  ├── RestoreWriterLock OS-level flock Process Isolation (TYPE_BACKUP vs TYPE_RESTORE)
  │  └── Byte-for-byte invariant check on stock_movements.id = 3234
  ▼
[Gate 3.3.4: Test Database Isolation Guard & Locked Capacity Preflight]
  │  ├── TestDatabaseGuard (Recursive inspection; fail-closed allowlist for SQLite/MySQL)
  │  ├── CreatesApplication & TestCase Guard Hooking (Strict isolation before DB connection)
  │  └── Locked Capacity Preflight (Dual-device space & inode validation under writer lock)
  ▼
[Gate 3.3.5: Safe Retention, Log-Driven Dual-Phase Media Rollback & Storage Audit]
  │  ├── BackupRetentionService (5 newest verified min, 30-day window, anti-starvation sole-survivor)
  │  ├── MediaPromotionEngine Dual-Phase Rollback (Phase 1: Unlink verified new; Phase 2: Restore quarantine)
  │  ├── StagingGarbageCollectionService (2-hour minimum grace period, lock/WAL guards)
  │  ├── StorageReconciliationService (7 areas, 8 conservative classifications)
  │  └── CLI Dry-Run Guarantees (stockmate:prune-backups, cleanup-stale-artifacts, --force non-executing)
```

### Verified Baseline Invariants (Immutable State)
1. **Protected Invariant `stock_movements.id=3234`:** Canonical SHA-256 remains strictly `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`.
2. **Database Invariant:** Real development database `digital_inventory_pos` contains exactly 28 records in `system_backups`.
3. **Filesystem Invariant:** `storage/app/backups/system` contains exactly 200 files (28 referenced, 172 unreferenced historical archives = ~7.14 GB) completely untouched.
4. **Guard Invariant:** `TestDatabaseGuard` actively blocks any PHPUnit test connection to `digital_inventory_pos`.
5. **Execution Invariant:** All destructive restore execution against `digital_inventory_pos` remains permanently disabled, including `--force`.

---

## 2. ARCHITECTURE & ISOLATION DIAGRAM

The Gate 3.3.6 testing architecture establishes absolute physical and logical separation between the live development stack and the shadow restore testing environment.

```
+---------------------------------------------------------------------------------------------------------+
|                                        LOCAL DOCKER ENVIRONMENT                                         |
|                                                                                                         |
|   +----------------------------------------------------+    +---------------------------------------+   |
|   |         LIVE LOCAL STACK (STRICTLY ISOLATED)       |    |     SHADOW TEST HARNESS (DISPOSABLE)  |   |
|   |                                                    |    |                                       |   |
|   |  Container: digital_inventory_pos_mysql            |    |  Container: digital_inventory_pos_    |   |
|   |  Host Port: 127.0.0.1:3306                         |    |             shadow_mysql (or isolated |   |
|   |  Database: digital_inventory_pos                   |    |             dedicated shadow service) |   |
|   |  Protected Invariant: stock_movements.id=3234      |    |  Database:                            |   |
|   |  System Backups Table: 28 records                  |    |    digital_inventory_pos_shadow_test  |   |
|   |  Live Uploads: /var/www/html/public/uploads        |    |  User: shadow_test_user               |   |
|   |  Live Backups: /var/www/html/storage/app/backups   |    |  Password: shadow_test_secret         |   |
|   +----------------------------------------------------+    +---------------------------------------+   |
|                             ▲                                                   ▲                       |
|                             │ BLOCKED (Fail-Closed)                             │ ALLOWED               |
|                             │                                                   │                       |
|   +-------------------------------------------------------------------------------------------------+   |
|   |                    PHPUNIT / CI TEST EXECUTION HARNESS (digital_inventory_pos_app)              |   |
|   |                                                                                                 |   |
|   |   +-----------------------------------------------------------------------------------------+   |   |
|   |   | TestDatabaseGuard (Hardened)                                                            |   |   |
|   |   |  - Approved Drivers: sqlite (:memory: only)                                             |   |   |
|   |   |  - Approved Hosts: mysql_shadow, 127.0.0.1, localhost (Only when targeting approved DB) |   |   |
|   |   |  - Explicit Allowlist: [digital_inventory_pos_shadow_test]                              |   |   |
|   |   |  - Explicit Proscription: digital_inventory_pos (ANY ATTEMPT THROWS RUNTIME EXCEPTION)  |   |   |
|   |   +-----------------------------------------------------------------------------------------+   |   |
|   |                                                                                                 |   |
|   |   +-----------------------------------------------------------------------------------------+   |   |
|   |   | Disposable Filesystem Sandbox Root (sys_get_temp_dir() . '/stockmate_shadow_fs_*')     |   |   |
|   |   |  - Shadow Uploads: {sandbox}/uploads                                                    |   |   |
|   |   |  - Shadow Backups: {sandbox}/backups/system                                             |   |   |
|   |   |  - Shadow Staging: {sandbox}/private/staging_restore_*                                  |   |   |
|   |   |  - Shadow Quarantine: {sandbox}/uploads/.quarantine_*                                   |   |   |
|   |   |  - Shadow Journals: {sandbox}/private/journals                                          |   |   |
|   |   +-----------------------------------------------------------------------------------------+   |   |
|   +-------------------------------------------------------------------------------------------------+   |
+---------------------------------------------------------------------------------------------------------+
```

---

## 3. DATABASE & FILESYSTEM ISOLATION DESIGN

### 3.1 Dedicated Shadow Database: `digital_inventory_pos_shadow_test`
1. **Container & Credential Isolation:**
   - Restore testing will target a distinct database: `digital_inventory_pos_shadow_test`.
   - Preferred topology: A dedicated auxiliary MySQL service in `docker-compose.local.yml` (e.g. `mysql_shadow` on internal port 3306) or an explicitly isolated user and schema on MySQL.
   - Dedicated credentials: `shadow_tester` / `shadow_secret_pass` with `ALL PRIVILEGES` scoped **exclusively** to `digital_inventory_pos_shadow_test` (`GRANT ALL ON digital_inventory_pos_shadow_test.* TO 'shadow_tester'@'%'`). Zero grant or access permissions to `digital_inventory_pos`.
2. **`TestDatabaseGuard` Allowlist Extension (Without Weakening):**
   - The current `TestDatabaseGuard::APPROVED_MYSQL_DATABASES` will be updated to include `digital_inventory_pos_shadow_test`:
     ```php
     public const APPROVED_MYSQL_DATABASES = [
         'digital_inventory_pos_restore_test',
         'digital_inventory_pos_test',
         'digital_inventory_pos_testing',
         'digital_inventory_pos_shadow_test',
     ];
     ```
   - `TestDatabaseGuard` continues to inspect default and all configured connections under `database.connections`.
   - The prohibition against `digital_inventory_pos` remains hardcoded, unconditional, and absolute.
3. **Connection Hooking for Shadow Restore Service:**
   - `SystemRestoreService` will accept an explicit target database connection name (e.g. `mysql_shadow`).
   - If not set, it defaults to a connection verified through `TestDatabaseGuard`.

### 3.2 Disposable Filesystem Root
1. **Physical Isolation from Real Storage:**
   - Under no circumstances will shadow restore operations read from or write to:
     - `/var/www/html/public/uploads` (Real business media)
     - `/var/www/html/storage/app/backups` (Real system backup archives)
     - `/var/www/html/storage/app/private/journals` (Real system journals)
2. **Sandbox Directory Construction:**
   - Every test execution instantiates a unique sandbox path in `sys_get_temp_dir()`:
     ```php
     $sandboxRoot = sys_get_temp_dir() . '/stockmate_shadow_restore_' . bin2hex(random_bytes(6));
     ```
   - Structure within `$sandboxRoot`:
     - `$sandboxRoot/uploads`: Destination root for restored media.
     - `$sandboxRoot/private/staging`: Staging directory for extraction.
     - `$sandboxRoot/private/journals`: WAL directory for `MediaPromotionJournal`.
     - `$sandboxRoot/private/quarantine`: Quarantine directory for displaced files.
   - All services (`SystemRestoreService`, `MediaPromotionEngine`, `FilesystemCapacityService`) receive these injected paths via constructor overrides.
   - `tearDown()` in PHPUnit recursively cleans the `$sandboxRoot` unless a test explicitly requests forensic retention on failure.

---

## 4. FAIL-CLOSED SAFETY CHECKS (PRE-RESTORE TEST GATES)

Before any restore test or failure injection test is permitted to initialize its test fixture, it must execute a mandatory, sequential **Fail-Closed Pre-Test Verification Pipeline**. If any check fails, the test aborts with a fatal `RuntimeException`:

```
 [START TEST]
      │
      ▼
 [CHECK 1: Database Name & Connection Audit]
      │ Does target database match 'digital_inventory_pos_shadow_test'?
      │ Is target connection host distinct from production / Hostinger?
      │ Is 'digital_inventory_pos' detected anywhere in active connection?
      │   └── YES to dev DB -> ABORT IMMEDIATELY (Safety Violation)
      ▼
 [CHECK 2: Live Invariant Integrity Verification]
      │ Connect to digital_inventory_pos (Read-Only)
      │ Compute SHA-256 on stock_movements.id=3234
      │ Does hash == 3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58?
      │   └── NO -> ABORT IMMEDIATELY (Pre-existing Invariant Tampered)
      ▼
 [CHECK 3: Filesystem Boundary Verification]
      │ Verify $sandboxRoot is strictly inside sys_get_temp_dir()
      │ Verify $sandboxRoot does NOT resolve to /var/www/html/public/uploads
      │ Verify $sandboxRoot does NOT resolve to /var/www/html/storage
      │   └── Real path overlap -> ABORT IMMEDIATELY (Filesystem Leakage)
      ▼
 [CHECK 4: Exclusive Lock Pre-Acquisition]
      │ Verify RestoreWriterLock is unheld or acquired under test UID
      │   └── Held by active PID -> ABORT (Concurrency Conflict)
      ▼
 [CHECK 5: Production & Hostinger Host Block]
      │ Inspect DB_HOST, APP_URL, and remote endpoints
      │ Ensure zero external network connectivity
      │   └── Remote endpoint found -> ABORT IMMEDIATELY
      ▼
 [EXECUTE TEST FIXTURE]
```

---

## 5. CONTROLLED FAILURE INJECTION MATRIX

The core deliverable of Gate 3.3.6 is testing the resilience of `SystemRestoreService` and `SystemRestoreCrashRecoveryService` against simulated real-world failures during live MySQL operations.

| Scenario ID | Injection Stage | Injected Failure Type | Expected System Behavior | Verification Assertion |
| :--- | :--- | :--- | :--- | :--- |
| **FINJ-01** | **Phase 4: Streaming JSONL Ingestion (at 50% row progress)** | Immediate PDO connection kill (`KILL CONNECTION_ID()`) or simulated network drop | Transaction rolls back; schema remains in clean pre-restore state or emergency snapshot restore triggers; audit marked `failed` | Database tables do not contain orphaned/half-loaded records; `stockmate:restore-status` reports clean or recoverable state. |
| **FINJ-02** | **Phase 4: Data Streaming (Mid-Table)** | Syntax error or malformed JSON syntax injected on line 1,500 of a 5,000-line table | Ingestion halts immediately; database transaction rolls back; staging files pruned; error logged with line number | 0 rows committed to shadow DB; audit status set to `failed`; error details captured in audit record. |
| **FINJ-03** | **Phase 5: Media Promotion (Pre-Commit)** | Process termination / simulated crash after `EVENT_PROMOTION_INTENT` but before `EVENT_PROMOTION_COMMITTED` | WAL records intent but no commit; promotion unlinks uncommitted files; restores quarantine; crash recovery resolves to `ROLLED_BACK` | No partial/corrupt files left in shadow uploads; quarantine restored; active WAL relocated to `resolved/`. |
| **FINJ-04** | **Phase 5: Media Promotion (Mid-Promotion Disk Error)** | Destination directory made read-only (`chmod 0444`) on 5th file out of 20 files | Promotion throws exception; Dual-Phase Rollback unlinks files 1–4; restores quarantine files; active WAL records rollback | Shadow uploads pristine; 0 orphan media files; crash recovery status `ROLLED_BACK`. |
| **FINJ-05** | **Phase 6: Commit Decision Race** | Server power loss simulation between `commitDecision()` database insert and final lock release | `system_restore_commit_decisions` contains authoritative record; `SystemRestoreCrashRecoveryService::recover()` detects commit decision | Crash recovery reads decision; rolls forward remaining post-commit tasks; relocates WAL; releases lock cleanly. |
| **FINJ-06** | **Phase 6: Ambiguous Commit Decision** | Commit decision record missing, corrupted, or query times out during crash recovery check | Recovery service detects `CRITICAL_RESTORE_COMMIT_AMBIGUITY` / `UNCERTAIN_COMMIT`; refuses automated destruction | Preserves all forensic evidence, quarantine, and WAL; issues alert; requires manual operator intervention. |

---

## 6. READ-ONLY ARCHIVE FORENSIC AUDIT SPECIFICATION

### 6.1 Purpose
Forensically audit the 172 unreferenced system backup archives (~7.14 GB) residing in `storage/app/backups/system` without modifying, renaming, moving, or deleting any file.

### 6.2 Architectural Constraints
- **Strictly Read-Only File Handles:** Opened exclusively with `'rb'` mode.
- **Zero In-Place Decryption:** Decryption streams directly into temporary memory buffers or `/tmp/` temporary streams that are wiped upon completion.
- **Streaming O(1) Memory Verification:** Files range from 5 MB to 300+ MB. Audits must use streaming chunks (64 KB) to avoid PHP memory exhaustion (`memory_limit`).

### 6.3 Audit Classification Engine (`stockmate:audit-archives`)
The command will classify each archive into one of four deterministic forensic categories:
1. `VALID_ENCRYPTED_ARCHIVE`: Valid StockMate encrypted header (`SMB1` magic bytes, valid salt, valid initialization vector, decodes with system key, valid ZIP manifest).
2. `VALID_LEGACY_ARCHIVE`: Valid unencrypted ZIP format containing expected table JSONL files (`manifest.json`, `metadata.json`).
3. `CORRUPTED_ARCHIVE`: Archive header truncated, ZIP directory broken, or decryption authentication tag/checksum mismatch.
4. `UNRECOGNIZED_FILE`: File is not a StockMate backup archive (e.g. temporary text file, incomplete download).

### 6.4 Reporting Output
The audit produces a structured JSON and CLI table summarizing:
- Total archives inspected: 200 (28 referenced + 172 unreferenced).
- Total disk space accounted for.
- Breakdown by classification.
- Full integrity report saved to a read-only audit log file or stdout.

---

## 7. SEPARATE WORKSTREAMS (NOT IN CORE GATE 3.3.6)

To maintain disciplined focus and prevent scope creep, the following two initiatives are decoupled into independent workstream proposals:

### Workstream A: Store Restore Media Hardening (`StoreRestoreService`)
- **Objective:** Refactor `StoreRestoreService::executeRestore()` to replace its raw `File::copy()` loop with `MediaPromotionEngine::promoteWithJournal()`.
- **Justification for Separation:** `StoreRestoreService` handles tenant-level store backups, whereas Gate 3.3.6 addresses Super Admin full-system disaster recovery. Conflating store tenant restore with system shadow verification increases test surface and risk.
- **Prerequisite:** Gate 3.3.6 shadow failure injection verification must be completed first to validate the media promotion engine under MySQL failure modes.

### Workstream B: Laravel Console Scheduler Integration
- **Objective:** Schedule non-destructive periodic audits in `app/Console/Kernel.php`:
  ```php
  // Safe read-only daily audit
  $schedule->command('stockmate:audit-storage')->dailyAt('03:30');
  ```
- **Strict Boundary:** No automatic pruning (`stockmate:prune-backups`) or cleanup (`stockmate:cleanup-stale-artifacts`) will be added to the scheduler. All destructive or pruning actions must remain exclusively manual, human-authorized operations.
- **Justification for Separation:** Modifying `Kernel.php` alters ongoing background daemon behavior and should be verified in a dedicated deployment configuration gate.

---

## 8. TEST STRATEGY & COMPREHENSIVE ACCEPTANCE CRITERIA

### Proposed Test Suites

```
tests/
├── Feature/
│   ├── ShadowDatabaseRestoreTest.php        # End-to-end full restore into shadow DB
│   ├── RestoreFailureInjectionTest.php       # FINJ-01 through FINJ-06 failure injection
│   └── SystemArchiveForensicAuditTest.php   # Read-only verification of archive inspector
```

### Acceptance Criteria Checklist
- [ ] **AC-1 (TestDatabaseGuard Integrity):** `TestDatabaseGuard` continues to fail closed against any unapproved database. Zero regressions in `tests/Unit/DatabaseIsolationGuardTest.php`.
- [ ] **AC-2 (Shadow Environment Isolation):** Shadow restore executes exclusively against `digital_inventory_pos_shadow_test` and disposable temporary filesystem root.
- [ ] **AC-3 (Live Dev Invariant Untouched):** `digital_inventory_pos` and `stock_movements.id=3234` remain 100% byte-for-byte untouched throughout all test executions.
- [ ] **AC-4 (Complete Restore Parity):** End-to-end restoration into shadow DB restores 100% of tables and rows matching the test backup archive manifest.
- [ ] **AC-5 (Failure Injection Resilience):** All 6 scenarios in the Failure Injection Matrix trigger automated, clean rollback or deterministic crash recovery resolution. Zero zombie transactions or orphaned lock files.
- [ ] **AC-6 (Forensic Archive Audit Safety):** `stockmate:audit-archives` inspects all 172 unreferenced archives in read-only mode with zero file mutations or timestamp changes.
- [ ] **AC-7 (Clean Exit & Zero Leaks):** All shadow tables and temporary sandbox directories are completely destroyed after test execution.

---

## 9. ROLLBACK & RECOVERY PLAN

Because Gate 3.3.6 operates entirely in an isolated shadow database and disposable temporary directories:
1. **Immediate Abort:** If any test fails, PHPUnit hooks (`tearDown()`) drop the shadow database tables and delete the temporary sandbox directories.
2. **Zero Code Rollback Risk:** The changes in Gate 3.3.6 consist of test classes and read-only CLI diagnostic commands. No existing core application business logic in `app/Services/` is destructively altered.
3. **Emergency Isolation Check:** If at any point a test detects that `digital_inventory_pos` is being referenced, the fail-closed pre-check throws an uncatchable exception and terminates the test runner immediately.

---

## 10. EXPLICIT APPROVAL BOUNDARIES FOR SUB-GATES

Gate 3.3.6 is partitioned into clear, manageable sub-gates requiring explicit authorization before starting:

```
+-------------------------------------------------------------------------------+
| SUB-GATE 3.3.6A: Shadow Environment Setup & TestDatabaseGuard Allowlist       |
|   - Add 'digital_inventory_pos_shadow_test' to TestDatabaseGuard              |
|   - Implement fail-closed Pre-Restore Test Verification Pipeline              |
|   - Status: AWAITING AUTHORIZATION                                            |
+-------------------------------------------------------------------------------+
                                      │
                                      ▼
+-------------------------------------------------------------------------------+
| SUB-GATE 3.3.6B: End-to-End Shadow Database Restore Execution Test            |
|   - Test full transactional restore pipeline in disposable shadow DB           |
|   - Assert data parity against real backup archive manifest                   |
|   - Status: AWAITING AUTHORIZATION                                            |
+-------------------------------------------------------------------------------+
                                      │
                                      ▼
+-------------------------------------------------------------------------------+
| SUB-GATE 3.3.6C: Controlled Failure Injection Testing (FINJ-01 to FINJ-06)   |
|   - Simulate connection drops, syntax errors, and media promotion crashes     |
|   - Verify automated rollback and crash recovery roll-forward                 |
|   - Status: AWAITING AUTHORIZATION                                            |
+-------------------------------------------------------------------------------+
                                      │
                                      ▼
+-------------------------------------------------------------------------------+
| SUB-GATE 3.3.6D: Read-Only Historical Archive Forensic Scanner CLI           |
|   - Implement 'stockmate:audit-archives' streaming inspector                  |
|   - Categorize 172 unreferenced archives with zero file modifications         |
|   - Status: AWAITING AUTHORIZATION                                            |
+-------------------------------------------------------------------------------+
```

---

*Specification completed and submitted for architectural review. No code implementation has been executed.*
