# STOCKMATE — GATE 3.3.6 PHASE 1.6 FINAL SAFETY SPECIFICATION
## Isolated Dedicated Shadow Container, Fail-Closed Preflights & Forensic Integrity Specification

**Project:** StockMate Digital Inventory with POS  
**Repository:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Execution Environment:** Local Docker ONLY  
**Production Target:** `https://stockmate.pnextmedia.com` — STRICTLY OFF-LIMITS  
**Date:** 2026-11-28  
**Document Status:** Final Safety Specification & Architecture Plan (Strictly Documentation Only — No Code, Database, or Container Changes Authorized)

---

## 1. EXECUTIVE SUMMARY & SAFETY REVIEW CORRECTIONS

This specification supersedes `STOCKMATE_GATE_3_3_6_PHASE_1_5_TECHNICAL_SPEC.md` by directly incorporating all seven mandatory safety corrections identified during the Phase 1.6 safety review:

1. **Elimination of All Live Database Connections:**
   - Preflight checks in the previous draft erroneously proposed opening a read-only connection to `digital_inventory_pos` to inspect `stock_movements.id=3234`. This has been **completely eliminated**.
   - Shadow test harnesses must **NEVER** connect, bind, probe, or query `digital_inventory_pos` at any point during preflight, execution, or teardown.
   - The protected business invariant SHA-256 (`3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`) is treated exclusively as a **static, hardcoded constant reference** within test assertions against restored data.
2. **Dedicated Disposable MySQL Container:**
   - Rather than co-hosting the shadow database inside the existing development container (`digital_inventory_pos_mysql`), shadow restore operations are restricted to a **completely separate disposable Docker container** (`digital_inventory_pos_shadow_mysql`).
   - The shadow container runs on a distinct isolated network or dedicated host port, with dedicated user credentials (`shadow_tester`) that possess **zero grants, access, or visibility** to `digital_inventory_pos`.
3. **Prohibition of Automatic Database / Volume Destruction:**
   - The dangerous proposal of running automatic `DROP DATABASE` or deleting persistent Docker volumes in PHPUnit's `tearDown()` is **strictly removed**.
   - An explicit container lifecycle policy is defined: shadow database containers are ephemeral, isolated fixtures whose cleanup requires explicit, human-authorized lifecycle scripting rather than automatic runtime hooks that could misfire against wrong targets.
   - Failed or ambiguous tests must preserve database state and filesystem artifacts for forensic analysis.
4. **Hardened Filesystem Isolation:**
   - Restores operate inside a randomized, non-overlapping sandbox (`sys_get_temp_dir() . '/stockmate_shadow_restore_*'`).
   - Symlinks and path traversals (`../`) are strictly rejected. Canonical path containment (`realpath()`) is verified before any filesystem write or prune.
   - Real business uploads (`/var/www/html/public/uploads`) and backup archives (`/var/www/html/storage/app/backups`) are strictly inaccessible to the restore harness.
5. **Realistic Failure Injection Outcomes:**
   - Replaced naive "always clean rollback" assumptions with a rigorous taxonomy distinguishing **clean rollback**, **successful roll-forward**, and **unresolved / ambiguous recovery**.
   - Ambiguous commit decisions (missing commit record, unreadable WAL) trigger `CRITICAL_RESTORE_COMMIT_AMBIGUITY`: all forensic evidence, quarantine folders, and WAL files are strictly preserved with **zero automated destruction**.
6. **Strictly Non-Destructive Archive Forensic Audits:**
   - Original historical backup archives (172 unreferenced files, ~7.14 GB) are accessed via **read-only binary handles (`'rb'`) only**.
   - Original SHA-256 checksums, byte sizes, and `mtime` timestamps are recorded before audit and re-verified immediately after. Any discrepancy triggers a critical safety alarm.
   - Decryption and inspection occur strictly in isolated temporary streams, never in the backup directory. No files are extracted, moved, renamed, or modified.
7. **Complete Decoupling of Other Workstreams:**
   - Store restore refactoring (`StoreRestoreService`) is explicitly deferred to an independent tenant-level gate.
   - Scheduler changes (`Kernel.php`) are deferred to an independent release configuration gate.
   - No retention pruning or cleanup changes are included.

---

## 2. CORRECTED ARCHITECTURE & CONTAINER ISOLATION

### 2.1 Dual-Container Physical Separation Model

```
+-------------------------------------------------------------------------------------------------------------------+
|                                                 LOCAL DOCKER HOST                                                 |
|                                                                                                                   |
|  +---------------------------------------------------------+   +-----------------------------------------------+  |
|  |       LIVE DEVELOPMENT CONTAINER (UNTOUCHED)            |   |     SHADOW RESTORE CONTAINER (DISPOSABLE)     |  |
|  |                                                         |   |                                               |  |
|  |  Container: digital_inventory_pos_mysql                 |   |  Container: digital_inventory_pos_shadow_mysql|  |
|  |  Image: mysql:8.0                                       |   |  Image: mysql:8.0                             |  |
|  |  Internal Port: 3306                                    |   |  Internal Port: 3306 (or isolated network)    |  |
|  |  Host Binding: 127.0.0.1:3306                           |   |  Host Binding: 127.0.0.1:3307                 |  |
|  |  Database: digital_inventory_pos                        |   |  Database: digital_inventory_pos_shadow_test  |  |
|  |  Protected Invariant: stock_movements.id=3234           |   |  User: shadow_tester                          |  |
|  |  Live Storage: /var/www/html/public/uploads             |   |  Password: shadow_test_password               |  |
|  |  Live Backups: /var/www/html/storage/app/backups        |   |  Grants: GRANT ALL ON                         |  |
|  |  System Backups Table Count: 28 records                 |   |          digital_inventory_pos_shadow_test.*   |  |
|  |                                                         |   |  Accessibility to live DB: ZERO (Physically   |  |
|  |  STATUS: COMPLETELY INACCESSIBLE TO RESTORE TESTS       |   |                            separate container)|  |
|  +---------------------------------------------------------+   +-----------------------------------------------+  |
|                             ▲                                                          ▲                          |
|                             │ PHYSICAL & LOGICAL BLOCK                                 │ AUTHORIZED               |
|                             │ (Zero network routing,                                   │ (Narrowly scoped         |
|                             │  Zero credentials,                                       │  test connection)        |
|                             │  TestDatabaseGuard block)                                │                          |
|  +-------------------------------------------------------------------------------------------------------------+  |
|  |                                APPLICATION CONTAINER (digital_inventory_pos_app)                            |  |
|  |                                                                                                             |  |
|  |   +-----------------------------------------------------------------------------------------------------+   |  |
|  |   | TestDatabaseGuard (Zero Regression / Hardened)                                                      |   |  |
|  |   |  - Approved Drivers: sqlite (:memory: only)                                                         |   |  |
|  |   |  - Approved Hosts: mysql_shadow, 127.0.0.1:3307 (When targeting shadow container)                   |   |  |
|  |   |  - Approved MySQL Databases:                                                                         |   |  |
|  |   |      * digital_inventory_pos_restore_test                                                           |   |  |
|  |   |      * digital_inventory_pos_test                                                                   |   |  |
|  |   |      * digital_inventory_pos_testing                                                                |   |  |
|  |   |      * digital_inventory_pos_shadow_test                                                            |   |  |
|  |   |  - Proscribed Target: digital_inventory_pos (ANY ACCESS THROWS FATAL RUNTIME EXCEPTION)              |   |  |
|  |   +-----------------------------------------------------------------------------------------------------+   |  |
|  |                                                                                                             |  |
|  |   +-----------------------------------------------------------------------------------------------------+   |  |
|  |   | Disposable Filesystem Root: sys_get_temp_dir() . '/stockmate_shadow_restore_{random}/'              |   |  |
|  |   |  - Sub-roots: uploads/, private/staging/, private/quarantine/, private/journals/                    |   |  |
|  |   |  - Boundary Check: realpath($path) must strictly reside within sandbox parent                       |   |  |
|  |   |  - Symlinks / Path Traversals (../): Instantly rejected by PathSecurityException                    |   |  |
|  |   +-----------------------------------------------------------------------------------------------------+   |  |
|  +-------------------------------------------------------------------------------------------------------------+  |
+-------------------------------------------------------------------------------------------------------------------+
```

---

## 3. DATABASE ISOLATION PROOF REQUIREMENTS

To prove beyond doubt that the shadow restore testing cannot impact `digital_inventory_pos`:

### 3.1 Five-Point Isolation Verification
1. **Container Boundary Proof:**
   The shadow database host string must resolve to `mysql_shadow` or `127.0.0.1:3307`. It must never point to `mysql` or `127.0.0.1:3306`.
2. **Credential Scoping Proof:**
   The connection user must be `shadow_tester`. Running `SHOW GRANTS FOR CURRENT_USER()` within the shadow session must confirm that privileges exist **exclusively** on `digital_inventory_pos_shadow_test.*`.
3. **Database Name Exact Match:**
   The active database returned by `SELECT DATABASE()` must string-match `digital_inventory_pos_shadow_test` exactly. If it returns `digital_inventory_pos`, the test framework terminates immediately.
4. **Absence of Live Schema Proof:**
   Executing `SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = 'digital_inventory_pos'` within the shadow container must return `0` rows.
5. **Zero Live Connection Proof:**
   During shadow test suite execution, the live MySQL container process list (`SHOW PROCESSLIST` on `digital_inventory_pos_mysql`) must show zero connections originating from the restore test runner.

---

## 4. FILESYSTEM ISOLATION PROOF REQUIREMENTS

To guarantee that no live business files, avatars, brand images, or historical backups are touched:

### 4.1 Strict Path Containment Rules
1. **Sandboxed Root Generation:**
   Every test run generates a cryptographically random sandbox directory:
   ```php
   $sandboxRoot = sys_get_temp_dir() . '/stockmate_shadow_restore_' . bin2hex(random_bytes(8));
   ```
2. **Canonical Realpath Assertion:**
   Before any file read, write, copy, or unlink, the destination path is resolved via `realpath()` or canonical path normalization:
   ```php
   $canonicalDest = realpath($destination) ?: $destination;
   $canonicalRoot = realpath($sandboxRoot);
   if (!str_starts_with($canonicalDest, $canonicalRoot . DIRECTORY_SEPARATOR)) {
       throw new PathSecurityException("CRITICAL: Filesystem operation outside sandbox root attempted: {$destination}");
   }
   ```
3. **Absolute Blacklist Validation:**
   The path must be checked against known forbidden application directories:
   - Prohibited prefixes: `/var/www/html/public/uploads`, `/var/www/html/storage/app/backups`, `/var/www/html/storage/app/private`.
4. **Symlink Rejection:**
   If `is_link($destination)` or `is_link(dirname($destination))` evaluates to `true`, the operation immediately aborts with `PathSecurityException`.

---

## 5. REVISED FAIL-CLOSED PREFLIGHT SEQUENCE (ZERO LIVE QUERIES)

Before any restore test or failure injection fixture initializes, the test runner executes the following sequential **Fail-Closed Preflight Pipeline**. Notice that **no connection to `digital_inventory_pos` is ever made**:

```
 [TEST INITIATION]
       │
       ▼
 [STEP 1: TestDatabaseGuard Global Enforce]
       │ TestDatabaseGuard::enforce() inspects all configured connections
       │ Confirms default connection is SQLite :memory: or approved MySQL test DB
       │ Throws RuntimeException if digital_inventory_pos is configured
       ▼
 [STEP 2: Shadow Connection Credential Audit]
       │ Inspects 'mysql_shadow' configuration:
       │  - Driver == 'mysql'
       │  - Host in ('mysql_shadow', '127.0.0.1') && Port == 3307
       │  - Database == 'digital_inventory_pos_shadow_test'
       │  - Username == 'shadow_tester'
       │ Any mismatch -> THROW RUNTIME EXCEPTION & ABORT
       ▼
 [STEP 3: Network & Origin Boundary Check]
       │ Host must NOT resolve to Hostinger / production IP or domain
       │ Outbound external networking verified blocked
       ▼
 [STEP 4: Filesystem Sandbox Path Containment]
       │ Assert $sandboxRoot starts with sys_get_temp_dir()
       │ Assert realpath($sandboxRoot) does NOT intersect /var/www/html/public/uploads
       │ Assert realpath($sandboxRoot) does NOT intersect /var/www/html/storage
       ▼
 [STEP 5: RestoreWriterLock Status]
       │ Assert RestoreWriterLock is unacquired
       │ Acquire lock scoped to $testRestoreUid
       ▼
 [INITIALIZE SHADOW RESTORE FIXTURE]
```

---

## 6. REVISED FAILURE INJECTION MATRIX & DETERMINISTIC OUTCOMES

The revised matrix explicitly differentiates between clean rollbacks, legitimate roll-forwards, and unresolved ambiguous recovery states.

| Scenario ID | Injection Point & Fault Mechanism | Immediate System Response | Durable Terminal Outcome | Forensic Artifact State |
| :--- | :--- | :--- | :--- | :--- |
| **FINJ-01** | **Phase 4: Data Streaming at 50% row progress.**<br>Injected PDO connection termination (`KILL CONNECTION_ID()`). | MySQL transaction terminates; uncommitted rows discarded; emergency pre-restore snapshot remains staged. | **CLEAN ROLLBACK**<br>Shadow database restored to clean pre-restore state via snapshot; audit status set to `failed`. | Staging directory unlinked; pre-restore snapshot preserved; audit log recorded with connection loss exception. |
| **FINJ-02** | **Phase 4: Streaming Ingestion Mid-Table.**<br>Malformed JSON line syntax on line 1,200 of `stock_movements.jsonl`. | JSON stream parser catches syntax error; aborts ingestion loop; rolls back active transaction. | **CLEAN ROLLBACK**<br>Zero records committed; shadow DB schema unchanged; audit status set to `failed`. | Staging directory unlinked; corrupt line number captured in audit log; zero partial tables. |
| **FINJ-03** | **Phase 5: Media Promotion Pre-Commit.**<br>Worker process terminated after `EVENT_PROMOTION_INTENT` but before `EVENT_PROMOTION_COMMITTED`. | WAL records intent without commit. Crash recovery service inspects state upon wake. | **CLEAN ROLLBACK**<br>Uncommitted newly staged files unlinked; quarantined files restored; status resolves to `ROLLED_BACK`. | Active WAL relocated to `resolved/restore_{uid}.wal`; quarantine emptied cleanly; shadow uploads pristine. |
| **FINJ-04** | **Phase 5: Media Promotion Disk Exhaustion.**<br>Simulated disk write failure (`ENOSPC`) on file 8 of 20. | Promotion engine catches I/O exception; triggers Phase 1 unlinking of files 1–7; triggers Phase 2 quarantine restoration. | **CLEAN ROLLBACK**<br>Files 1–7 unlinked; original quarantined files restored; recovery status `ROLLED_BACK`. | WAL records rollback events; zero orphan media in destination; active WAL relocated to `resolved/`. |
| **FINJ-05** | **Phase 6: Commit Decision Crash (Committed).**<br>Power cut / crash simulated immediately after `system_restore_commit_decisions` writes `decision='COMMITTED'`, before post-commit cleanup. | Crash recovery service detects authoritative `COMMITTED` record in database. | **SUCCESSFUL ROLL-FORWARD**<br>Media promotion finalized; pre-restore snapshot marked superseded; status `ROLLED_FORWARD`. | Quarantine deleted (no longer needed); active WAL relocated to `resolved/`; audit marked `completed`. |
| **FINJ-06** | **Phase 6: Ambiguous Commit Decision.**<br>Crash occurs when database connection drops during commit write, leaving zero or unreadable decision record. | Crash recovery queries authoritative decision and receives connection timeout / null. Classifies as `UNCERTAIN_COMMIT`. | **UNRESOLVED / AMBIGUOUS RECOVERY**<br>System enters `CRITICAL_RESTORE_COMMIT_AMBIGUITY`. **ZERO automated deletion**. | **ALL FORENSIC EVIDENCE PRESERVED**: WAL kept in `journals/`, quarantine untouched, staging untouched, operator alerted. |

---

## 7. READ-ONLY ARCHIVE INTEGRITY VERIFICATION DESIGN

### 7.1 Immutability Verification Protocol
To prove that inspecting historical archives does not alter them in any way:

```
 [START ARCHIVE AUDIT: file.smb]
        │
        ▼
 [1. Pre-Audit Telemetry Recording]
        │ - Compute SHA-256 (pre_hash) via streaming hash_file()
        │ - Record filesize (pre_size) in bytes
        │ - Record filemtime (pre_mtime) timestamp
        ▼
 [2. Strictly Read-Only Handle Opening]
        │ - $handle = fopen($archivePath, 'rb')
        │ - If 'w', 'a', or '+' mode attempted -> FATAL SECURITY EXCEPTION
        ▼
 [3. Streaming In-Memory Inspection]
        │ - Read 64 KB chunks to inspect magic bytes ('SMB1')
        │ - Stream decryption payload into isolated temporary buffer in /tmp/
        │ - Inspect inner ZIP directory structure in memory/tmp
        │ - Never extract contents to disk
        ▼
 [4. Close Handle & Temporary Buffer Cleanup]
        │ - fclose($handle)
        │ - Unlink temporary buffer in /tmp/
        ▼
 [5. Post-Audit Telemetry Re-Calculation]
        │ - Compute SHA-256 (post_hash)
        │ - Record filesize (post_size)
        │ - Record filemtime (post_mtime)
        ▼
 [6. Mathematical Immutability Assertion]
        │ - Assert: pre_hash === post_hash
        │ - Assert: pre_size === post_size
        │ - Assert: pre_mtime === post_mtime
        │ If ANY mismatch -> RAISE CRITICAL SECURITY VIOLATION
```

### 7.2 Forensic Classification Output
Archives are classified deterministically without file alterations:
- `VALID_ENCRYPTED_ARCHIVE`: Verified magic bytes, header, encryption tag, and ZIP structure.
- `VALID_LEGACY_ARCHIVE`: Verified standard ZIP containing valid table manifests.
- `CORRUPTED_ARCHIVE`: Truncated, invalid checksum, or unparseable ZIP structure.
- `UNRECOGNIZED_FILE`: Non-archive file.

---

## 8. CONTAINER LIFECYCLE & CLEANUP POLICY

### 8.1 No Automatic In-Test Database Destruction
- **Policy:** PHPUnit `tearDown()` will **NOT** execute `DROP DATABASE digital_inventory_pos_shadow_test` and will **NOT** remove Docker volumes.
- **Reasoning:** In-test database drops risk accidental target misconfiguration and destroy forensic evidence needed to inspect failed test runs.

### 8.2 Dedicated Shadow Container Lifecycle
1. **Creation (External Scripting):**
   The shadow container `digital_inventory_pos_shadow_mysql` is spawned via dedicated docker-compose service (`docker-compose.shadow.yml`) with its own isolated volume:
   ```yaml
   services:
     mysql_shadow:
       image: mysql:8.0
       container_name: digital_inventory_pos_shadow_mysql
       environment:
         MYSQL_DATABASE: digital_inventory_pos_shadow_test
         MYSQL_USER: shadow_tester
         MYSQL_PASSWORD: shadow_test_password
         MYSQL_ROOT_PASSWORD: shadow_root_secret
       ports:
         - "127.0.0.1:3307:3306"
       volumes:
         - shadow_mysql_data:/var/lib/mysql
   ```
2. **Pre-Run Verification:**
   Before running shadow tests, an environment check verifies that the running container on port 3307 is indeed `digital_inventory_pos_shadow_mysql`.
3. **Post-Run Cleanup (Explicit & Manual):**
   Disposing of the shadow container and volume requires an explicit, separate CLI script:
   ```bash
   docker compose -f docker-compose.shadow.yml down -v
   ```
   This script must assert container name before stopping or removing volumes.

---

## 9. EXACT SUB-GATE 3.3.6A SCOPE & BOUNDARIES

To ensure safe, incremental progress, **Sub-Gate 3.3.6A** is strictly scoped as follows:

### Sub-Gate 3.3.6A Deliverables
1. **Docker Shadow Container Definition:**
   Create `docker/docker-compose.shadow.yml` defining `digital_inventory_pos_shadow_mysql` on port 3307 with user `shadow_tester`.
2. **Narrowly Scoped `TestDatabaseGuard` Allowlist Addition:**
   Add `'digital_inventory_pos_shadow_test'` to `TestDatabaseGuard::APPROVED_MYSQL_DATABASES` and `'mysql_shadow'` / `127.0.0.1:3307` to approved hosts.
3. **Guard Isolation Unit Tests:**
   Add unit tests in `tests/Unit/DatabaseIsolationGuardTest.php` proving that:
   - `digital_inventory_pos_shadow_test` on `mysql_shadow` is permitted.
   - Any attempt to target `digital_inventory_pos` continues to fail closed with a fatal exception.
   - Any attempt to target an unapproved database continues to fail closed.
4. **Preflight Safety Verifier Class:**
   Implement `tests/Support/ShadowRestoreSafetyVerifier.php` providing the 5-point fail-closed preflight checks.

---

## 10. EXPLICIT APPROVAL REQUIREMENTS FOR SUBSEQUENT SUB-GATES

No subsequent sub-gate may begin without formal verification and explicit approval of the preceding sub-gate:

```
+------------------------------------------------------------------------------------------------+
| SUB-GATE 3.3.6A: Shadow Environment Harness & Guard Allowlist                                  |
|   - Scope: Shadow docker compose, TestDatabaseGuard narrow allowlist, isolation unit tests.     |
|   - Prerequisite: Approval of this Phase 1.6 Safety Specification.                             |
|   - Status: AWAITING FORMAL AUTHORIZATION                                                      |
+------------------------------------------------------------------------------------------------+
                                                │
                                                ▼ (Requires Sub-Gate 3.3.6A Verification Report)
+------------------------------------------------------------------------------------------------+
| SUB-GATE 3.3.6B: Full System Restore Execution in Shadow Container                             |
|   - Scope: Execute complete transactional restore against digital_inventory_pos_shadow_test.   |
|   - Verification: 100% table and row parity against backup manifest. Zero live database writes.|
|   - Status: STRICTLY BLOCKED until 3.3.6A Approved                                            |
+------------------------------------------------------------------------------------------------+
                                                │
                                                ▼ (Requires Sub-Gate 3.3.6B Verification Report)
+------------------------------------------------------------------------------------------------+
| SUB-GATE 3.3.6C: Controlled Failure Injection Testing (FINJ-01 to FINJ-06)                     |
|   - Scope: Execute connection drop, corrupt JSON, pre-commit crash, and ambiguous commit tests.|
|   - Verification: Clean rollbacks, correct roll-forwards, and forensic preservation.           |
|   - Status: STRICTLY BLOCKED until 3.3.6B Approved                                            |
+------------------------------------------------------------------------------------------------+
                                                │
                                                ▼ (Requires Sub-Gate 3.3.6C Verification Report)
+------------------------------------------------------------------------------------------------+
| SUB-GATE 3.3.6D: Read-Only Archive Forensic Audit Tool                                         |
|   - Scope: Implement stockmate:audit-archives streaming inspector. Pre/post hash verification. |
|   - Verification: All 172 unreferenced archives classified with zero file modifications.       |
|   - Status: STRICTLY BLOCKED until 3.3.6C Approved                                            |
+------------------------------------------------------------------------------------------------+
```

---

*Phase 1.6 Safety Specification completed and submitted for user review. No implementation, database changes, or container actions have been taken.*
