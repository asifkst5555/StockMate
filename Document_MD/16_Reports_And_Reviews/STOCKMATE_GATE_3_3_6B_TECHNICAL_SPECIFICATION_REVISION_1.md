# STOCKMATE — GATE 3.3.6B TECHNICAL SPECIFICATION (REVISION 1)
## Shadow Database Restore Verification, Controlled Failure Injection & Forensic Integrity Planning

**Project:** StockMate Digital Inventory & POS  
**Repository:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Environment:** Local Docker ONLY  
**Production Target:** `https://stockmate.pnextmedia.com` — STRICTLY OFF-LIMITS  
**Date:** 2026-11-28  
**Document Status:** Strict Mode: Technical Specification & Implementation Readiness Planning (DOCUMENTATION ONLY — NO IMPLEMENTATION AUTHORIZED)

---

## 1. EXECUTIVE SUMMARY & REVISION CONTEXT

Following the completion of the initial Sub-Gate 3.3.6B specification, this **Revision 1** document resolves six fundamental architectural and technical items identified during critical review:

1. **Resolution of Transaction and Media Promotion Commit Boundaries (FINJ-02):** Reconciles the contradiction in FINJ-02 regarding database transaction rollback vs media promotion failures. Clarifies exact source-code ordering: media promotion occurs **inside** the active PDO transaction prior to commit. A promotion exception triggers a catch block that executes `$pdo->rollBack()` and dual-phase quarantine rollback.
2. **Accurate Lock Semantics and Process Interruption (FINJ-03):** Clarifies that process termination (such as SIGKILL) immediately releases the kernel-level OS `flock` on the persistent lock file inode, leaving the JSON payload on disk as metadata. Crash recovery detects the absence of an OS lock, re-acquires exclusive `flock`, and resolves state.
3. **Forensic Preservation of Corrupted WAL Journals and Manifest Fallback (FINJ-04):** Replaces any ambiguity around WAL handling. A corrupted or truncated WAL is permanently preserved for forensic inspection; fallback to `manifest.json` is strictly restricted to independent verification of authentic manifests and fails closed if ambiguous.
4. **Lock Lifecycle and Crash Recovery Semantics (FINJ-06):** Formally documents how `RestoreWriterLock` is released during exceptions via `finally` blocks, while uncommitted/uncertain operations transition to `recovery_required` state blocking subsequent restores.
5. **Absolute Invariant Protection for Canonical Record `stock_movements.id=3234`:** Prohibits using canonical ID 3234 in synthetic test fixtures; all synthetic tests must use isolated synthetic IDs.
6. **Strict Scope Decoupling:** Formally decouples read-only archive scanning from daily console scheduler registration and `StoreRestoreService` tenant media refactoring.

---

## 2. SOURCE CODE AUDIT & ACTUAL SYSTEM BEHAVIORS

A rigorous source-code audit of `/Users/macminim4/Projects/digital-inventory-with-pos` establishes the following verified facts:

### 2.1 `SystemRestoreService` (`app/Services/SystemRestoreService.php`)
- **Constructor Signature:**
  ```php
  public function __construct(
      ?SystemBackupService $backupService = null,
      ?SystemRestorePreflightService $preflightService = null,
      $stagingServiceOrConnection = null,
      ?MediaPromotionEngine $promotionEngine = null,
      ?RestoreWriterLock $writerLock = null,
      ?string $connectionName = null
  )
  ```
  *Analysis:* If parameter 3 (`$stagingServiceOrConnection`) is passed as a string, it is treated as `$connectionName` and a new `MediaStagingService` is instantiated. Alternatively, passing parameter 6 as `$connectionName` explicitly sets `$this->connectionName`.
  *Status:* **VERIFIED**.
- **Restore Method Signature & Arguments:**
  ```php
  public function restore(
      SystemBackup $backup,
      ?string $encryptionKey = null,
      ?User $operator = null,
      array $options = []
  ): array
  ```
  *Analysis:* `$options['skip_snapshot']` is explicitly evaluated at line 147 (`$skipSnapshot = (bool) ($options['skip_snapshot'] ?? false);`). If true, pre-restore snapshot generation (`createRecoverySnapshot()`) is bypassed.
  *Status:* **VERIFIED**.
- **Execution Order & Commit Boundaries:**
  1. *Acquire Lock:* Line 109 acquires `RestoreWriterLock`.
  2. *Preflight:* Line 144 runs `SystemRestorePreflightService::runPreflight()`.
  3. *Snapshot:* Lines 147-154 create snapshot (skipped if `$options['skip_snapshot'] === true`).
  4. *Extract Archive:* Lines 157-175 decrypt and unzip backup into temporary staging directory.
  5. *Topological Sort:* Line 187 computes table dependency order.
  6. *Pre-Purge Invariant Check:* Line 196 asserts `stock_movements.id=3234` hash.
  7. *Begin Transaction:* Line 206 calls `$pdo->beginTransaction()`.
  8. *Purge Tables:* Lines 214-231 purge tables (`WHERE id != 3234` for `stock_movements`).
  9. *Streaming Ingest:* Lines 234-260 ingest JSONL records in batches of 250.
  10. *Re-enable FK Checks:* Line 263 sets `SET FOREIGN_KEY_CHECKS = 1`.
  11. *Validation:* Line 271 executes post-ingestion referential integrity checks.
  12. *Media Promotion:* Lines 274-326 quarantine existing target media and promote staged media files. **This occurs while `$pdo` is STILL in transaction!**
  13. *Commit Decision Record:* Line 329 prepares and executes `INSERT INTO system_restore_commit_decisions ... VALUES (:uid, 'COMMITTED', ...)`.
  14. *Database Commit:* Line 340 calls `$pdo->commit()`.
  15. *Purge Quarantine:* Line 344 purges quarantine files.
  16. *Catch Block:* Lines 376-470 catch any `Throwable`. If `$inTransaction && $pdo->inTransaction()`, calls `$pdo->rollBack()`. Calls `MediaPromotionEngine::rollbackQuarantine()`. If rollback succeeds, updates audit status to `rolled_back` (or `failed`).
  17. *Finally Block:* Lines 470-492 reset `FOREIGN_KEY_CHECKS = 1`, clean temporary extraction directory, and call `$this->writerLock->release()`.
  *Status:* **VERIFIED**.

### 2.2 `SystemRestorePreflightService` (`app/Services/SystemRestorePreflightService.php`)
- **Connection Scope Caveat:** In `SystemRestorePreflightService`, queries use `DB::connection()` (default connection) rather than an injected `$connectionName`.
  *Impact for Testing:* Inside the shadow test runner, the default connection is configured as `mysql_shadow` (`digital_inventory_pos_shadow_test`), ensuring that preflight checks query the shadow database and never attempt to contact live MySQL.
  *Status:* **VERIFIED**.
- **Filesystem Capacity Seam:**
  `SystemRestorePreflightService` exposes:
  ```php
  public function setCapacityService(FilesystemCapacityService $service): self
  ```
  `FilesystemCapacityService` exposes:
  ```php
  public function setInspectorDriver(?callable $driver): self
  ```
  *Analysis:* This existing injection seam enables deterministic failure injection for storage capacity without mutating host disk metrics.
  *Status:* **VERIFIED**.

### 2.3 `RestoreWriterLock` (`app/Services/RestoreWriterLock.php`)
- **OS Advisory Flocking:**
  Uses persistent-descriptor `flock($this->handle, LOCK_EX | LOCK_NB)` on file `storage/app/private/locks/system_restore.lock`.
- **Inode Persistence:** Never unlinks or renames the lock file. On release, truncates file and writes release metadata.
- **Kernel Semantics on Termination:** When a process crashes or is killed by `SIGKILL`, the operating system kernel closes all open file descriptors belonging to that process. Closing the file descriptor **automatically and immediately releases the OS `flock`**, even though the lock file itself and its stale JSON content remain on disk.
  *Status:* **VERIFIED**.

### 2.4 `SystemRestoreCrashRecoveryService` (`app/Services/SystemRestoreCrashRecoveryService.php`)
- **Recovery Acquisition:** `recoverOperation()` begins by calling `$this->writerLock->acquire($restoreUid, RestoreWriterLock::TYPE_RESTORE)`. If another process holds an active OS flock, `acquire()` returns `false` and recovery fails fast. If the process crashed, the OS flock was released by the kernel, allowing `recoverOperation()` to acquire the lock.
- **Commit Authority:** Checks table `system_restore_commit_decisions` for the restore UID. If found with status `'COMMITTED'`, executes `executeRollForward()` (purges quarantine, cleans staging, moves WAL to `resolved/`). If decision is absent or not committed, executes `executeRollBack()` (dual-phase rollback, moves quarantine back to destination, cleans uncommitted files).
- **Ambiguity & Invalid WAL:** If the WAL is corrupt or database decision is ambiguous (`UNCERTAIN_COMMIT`), throws `RuntimeException`, preserves all artifacts, and halts.
  *Status:* **VERIFIED**.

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

### 3.1 Security Boundaries
1. **Network Disjointness:** Verified in Sub-Gate 3.3.6A. `digital_inventory_pos_shadow_runner` has single network attachment to `stockmate_shadow_net` (`internal: true`). Hostname `mysql` fails resolution. Socket probes to live MySQL (`172.18.0.2:3306`) return immediate kernel `ENETUNREACH`.
2. **Database Guard Conjunctive Validation:** `TestDatabaseGuard` asserts:
   - Target database must contain substring `shadow` or `test`.
   - Host must be `127.0.0.1`, `localhost`, `mysql_shadow`, or `digital_inventory_pos_shadow_mysql`.
   - Port must not be 3306 on localhost if forwarded to live.
   - Any connection attempt to `digital_inventory_pos` aborts PHP process immediately.
3. **Filesystem Sandbox Containment:** Media promotion tests target ephemeral directory `$sandboxRoot/uploads/`. `ShadowPathSecurity` validates that destination paths reside strictly within allowed sandbox root boundaries. Real codebase and live upload directories are mounted read-only (`:ro`).

---

## 4. SHADOW RESTORE TEST PLAN (SCENARIO A: SUCCESSFUL TRANSACTIONAL RESTORE)

### 4.1 Objective
Verify that `SystemRestoreService::restore()` executes completely against `digital_inventory_pos_shadow_test`, successfully restoring tables, records, and media files from a synthetic test backup archive.

### 4.2 Synthetic Test Backup Design
To protect canonical invariant 3234 and isolate tests:
- **Synthetic Invariant Record:** Uses synthetic row ID `999999` with synthetic values. Canonical row `3234` is **never** included in synthetic test backup archives.
- **Archive Composition:**
  - `manifest.json`: Version `2.0.0-full-system`, valid SHA-256 table and media checksums.
  - `data/roles.jsonl` (2 records)
  - `data/users.jsonl` (3 records)
  - `data/warehouses.jsonl` (2 records)
  - `data/products.jsonl` (5 records)
  - `data/stock_movements.jsonl` (10 records, with synthetic ID `999999`)
  - `media/product/sample.png` (synthetic valid PNG binary)
  - `media/settings/logo.png` (synthetic valid PNG binary)
- **Encryption:** Encrypted using Sodium secretbox stream with a known disposable test encryption key.

### 4.3 Execution Sequence
1. Shadow runner validates Ed25519 host attestation token.
2. Injects custom sandbox paths:
   ```php
   $sandboxRoot = sys_get_temp_dir() . '/stockmate_shadow_' . bin2hex(random_bytes(8));
   mkdir($sandboxRoot . '/uploads', 0755, true);
   mkdir($sandboxRoot . '/private/journals', 0755, true);
   mkdir($sandboxRoot . '/private/staging', 0755, true);
   ```
3. Instantiates `SystemRestoreService`:
   ```php
   $engine = new MediaPromotionEngine(
       publicRoot: $sandboxRoot . '/uploads',
       privateRoot: $sandboxRoot . '/private'
   );
   $restoreService = new SystemRestoreService(
       promotionEngine: $engine,
       connectionName: 'mysql_shadow'
   );
   ```
4. Invokes `$restoreService->restore($syntheticBackup, $testKey, $operator, ['skip_snapshot' => true])`.

### 4.4 Verification Assertions
- `digital_inventory_pos_shadow_test` row counts match manifest exactly.
- Promoted media files exist in `$sandboxRoot/uploads/` with matching SHA-256 hashes.
- Active WAL in `$sandboxRoot/private/journals/` is relocated to `resolved/restore_{uid}.wal`.
- `system_restore_commit_decisions` contains status `COMMITTED`.
- `system_restore_audits` contains status `completed` and `failure_reason = NULL`.
- `RestoreWriterLock::isAcquired()` is `false`.

---

## 5. DETAILED CONTROLLED FAILURE INJECTION MATRIX (FINJ-01 THROUGH FINJ-06)

### 5.1 FINJ-01: Database Streaming Ingestion Failure
- **Classification:** **PROPOSED**
- **Exact Injection Mechanism:** Injects a malformed JSON line (or SQL constraint violation) into `data/stock_movements.jsonl` at row 5.
- **Distinction (JSON Parsing vs SQL Execution):**
  - *JSON Syntax Error:* Triggers `RuntimeException("Malformed JSON record on line 5...")` in `SystemRestoreService::ingestTableJsonl()`.
  - *SQL Constraint Error:* Triggers `PDOException` in `executeBatchInsert()`.
- **Commit Boundary & Rollback Behavior:**
  - Error occurs during Phase 15 streaming ingestion.
  - `$pdo->inTransaction()` is `true`.
  - Service catch block catches `Throwable`, invokes `$pdo->rollBack()`.
  - Active transaction is rolled back; **zero** records from the current restore remain committed.
  - Staging directory is deleted. Zero media files are promoted (media promotion was not reached).
- **Lock & Audit State:**
  - `RestoreWriterLock` released in `finally` block.
  - Audit record updated to `status = 'rolled_back'` (or `'failed'`) with sanitized exception message.
- **Pass/Fail Criteria:** PASS if shadow database has 0 restored records, lock is released, and staging directory is unlinked.

---

### 5.2 FINJ-02: Media Promotion Disk / Permission Failure (Corrected Rollback Semantics)
- **Classification:** **PROPOSED**
- **Source-Code Reality:** Media promotion (lines 274–326) occurs **BEFORE** `$pdo->commit()` (line 340).
- **Contradiction Resolved:** The previous specification claimed the database transaction was already committed when media promotion failed. In actual source code, the database transaction is **still active** during media promotion.
- **Exact Injection Mechanism:** Sets destination directory `$sandboxRoot/uploads/media/product` to `chmod 0444` (read-only) before promotion begins.
- **Exact Failure Sequence:**
  1. `MediaPromotionEngine::promoteFile()` fails on rename or directory sync, throwing `RuntimeException`.
  2. Execution jumps to catch block (line 376).
  3. Catch block verifies `$inTransaction && $pdo->inTransaction()` -> calls `$pdo->rollBack()`. **Database changes are rolled back.**
  4. Catch block invokes `MediaPromotionEngine::rollbackQuarantine()`.
  5. Any media files promoted prior to the error are unlinked (Phase 1 of rollback).
  6. Any pre-existing files moved to quarantine are restored to their original destinations (Phase 2 of rollback).
  7. Quarantine directory is purged.
  8. Active WAL journal is closed and moved to `resolved/` (if rollback completed cleanly).
  9. `finally` block releases `RestoreWriterLock`.
- **Lock & Audit State:**
  - Audit record updated to `status = 'rolled_back'`.
  - `RestoreWriterLock` is released.
- **Pass/Fail Criteria:** PASS if database transaction is rolled back, promoted files are removed, quarantine is restored, and lock is released.

---

### 5.3 FINJ-03: Process Interruption During Restore (Corrected Lock Semantics)
- **Classification:** **PROPOSED**
- **Failure Model:** Simulation of abrupt process termination (`kill -9` / uncatchable fatal halt) during media promotion.
- **Lock Semantics Resolution:**
  - During normal execution, `RestoreWriterLock` holds an open file handle and an OS `flock(LOCK_EX | LOCK_NB)`.
  - When the process terminates abruptly, the **OS kernel closes the open file descriptor**, immediately releasing the OS advisory `flock`.
  - The lock file `system_restore.lock` remains on disk containing stale JSON payload (`owner_uid`, `pid`, `acquired_at`).
  - Stale JSON on disk does **not** equal an active lock.
- **Crash Recovery & Reacquisition:**
  1. When operator or cron runs `SystemRestoreCrashRecoveryService::recoverOperation($restoreUid)`:
  2. `recoverOperation()` calls `$this->writerLock->acquire($restoreUid)`.
  3. Because the terminated process's OS flock was released by the kernel, `flock()` succeeds immediately.
  4. Recovery service overwrites the lock file payload with recovery metadata.
  5. Evaluates `system_restore_commit_decisions`: finds no entry for `$restoreUid` (classified as `NOT_COMMITTED`).
  6. Evaluates active WAL in `journals/restore_{uid}.wal`: finds `INTENT_PROMOTE` without corresponding `PROMOTED`.
  7. Executes `executeRollBack()`: unlinks any uncommitted promoted files, restores quarantined files.
  8. Relocates WAL to `resolved/restore_{uid}.wal`.
  9. Releases `RestoreWriterLock`.
- **Pass/Fail Criteria:** PASS if crash recovery successfully acquires lock on persistent inode, detects `NOT_COMMITTED`, rolls back filesystem changes, and archives WAL.

---

### 5.4 FINJ-04: WAL Journal Inconsistency / Corrupt Line (Fail-Closed Protocol)
- **Classification:** **PROPOSED**
- **Exact Injection Mechanism:** Appends an invalid byte sequence / broken JSON string to `restore_{uid}.wal`.
- **Journal Integrity Check:**
  - `MediaPromotionJournal::inspectJournal()` reads the WAL line by line.
  - JSON decoding fails or HMAC hash chaining breaks (`$event['prev_hash'] !== $lastHash`).
  - Classification: `CLASSIFICATION_JOURNAL_INVALID`.
- **Fail-Closed & Preservation Rules:**
  - In `SystemRestoreCrashRecoveryService::recoverOperation()`:
    ```php
    case self::CLASSIFICATION_JOURNAL_INVALID:
        Log::critical("Manual recovery rejected for {$restoreUid}: Journal is invalid or corrupted.");
        throw new RuntimeException("Cannot recover restore '{$restoreUid}': Journal is invalid or corrupted... Artifacts preserved for forensic analysis.");
    ```
  - **Zero Automated Deletion:** When a WAL is corrupted, automated recovery **refuses to act**. It does NOT delete or prune the corrupt WAL.
  - **Manifest Fallback Boundaries:** `MediaPromotionEngine::rollbackQuarantine()` allows fallback to `manifest.json` *only* for identifying promoted candidates during an in-flight catch block if the manifest is structurally valid and independently verified. During crash recovery, an invalid WAL triggers a hard fail-closed stop requiring operator forensic review.
- **Pass/Fail Criteria:** PASS if corrupted WAL is preserved untouched on disk, recovery aborts, and system enters `recovery_required` state.

---

### 5.5 FINJ-05: Insufficient Staging Capacity Preflight Rejection
- **Classification:** **PROPOSED**
- **Existing Source Seam:** Utilizes `FilesystemCapacityService::setInspectorDriver()`:
  ```php
  $capacityService = new FilesystemCapacityService();
  $capacityService->setInspectorDriver(function ($canonicalPath, $rawPath) {
      return [
          'available_bytes' => 1024, // 1 KB available
          'total_bytes' => 100000000,
          'available_inodes' => 10,
          'total_inodes' => 10000,
      ];
  });
  $preflightService->setCapacityService($capacityService);
  ```
- **Execution & Abort Point:**
  - `SystemRestorePreflightService::runPreflight()` executes Step 5 filesystem capacity verification.
  - `validateDestinations()` determines that available space (1024 bytes) is less than required staging capacity (`$uncompressedSize * 1.5`).
  - Throws `RuntimeException("Insufficient free disk space for recovery snapshot...")`.
- **Integrity Assertions:**
  - **Zero Database Mutations:** Preflight fails before `$pdo->beginTransaction()`. Zero tables purged.
  - **Zero Filesystem Extraction:** Temporary ZIP is unlinked; zero staging directories created.
  - **Lock Release:** Lock is released in service exception handler.
- **Pass/Fail Criteria:** PASS if preflight throws capacity exception, shadow database is completely untouched, and no staging artifacts remain.

---

### 5.6 FINJ-06: Ambiguous Commit Decision & Lock Lifecycle
- **Classification:** **PROPOSED**
- **Exact Injection Mechanism:** Simulates database connection failure or timeout when `SystemRestoreCrashRecoveryService::queryCommitAuthoritative()` executes:
  ```php
  // Query to system_restore_commit_decisions throws PDOException
  ```
- **Classification & State:**
  - Classification: `CLASSIFICATION_UNCERTAIN_COMMIT` (`CRITICAL_RESTORE_COMMIT_AMBIGUITY`).
  - Reason: Authoritative commit outcome could not be established.
- **Lock Lifecycle & Safe Operator Recovery:**
  1. Exception is thrown inside `recoverOperation()`.
  2. `recoverOperation()` catches nothing; execution passes to `finally` block:
     ```php
     } finally {
         $this->writerLock->release();
     }
     ```
  3. The kernel OS `flock` is released, preventing permanent process deadlock.
  4. System enters `operator_intervention_required = true` and `restore_blocked = true`.
  5. Subsequent preflight calls fail immediately (`SystemRestorePreflightService::detectUnresolvedRestores()`).
  6. Operator intervention procedure:
     - Operator manually inspects `system_restore_commit_decisions` and binary logs.
     - Once database state is confirmed, operator runs targeted artisan command (`stockmate:restore-resume` or manual reconciliation).
- **Pass/Fail Criteria:** PASS if exception is thrown, lock is cleanly released, zero files are deleted, and system blocks new restores until resolved.

---

## 6. READ-ONLY ARCHIVE FORENSIC AUDIT TOOL DESIGN

### 6.1 Purpose & Formal Decoupling
- **Scope:** Provide a strictly read-only forensic inspection tool to verify the cryptographic and structural integrity of the 172 unreferenced historical archives (~7.14 GB) in `storage/app/backups/system`.
- **Decoupling:** This tool is an on-demand administrative CLI command (`stockmate:audit-archives`). It is **formally decoupled** from scheduled cron tasks (`Kernel.php`) and from live backup rotation.

### 6.2 Pre- and Post-Audit Immutability Assertions
To guarantee that the audit scanner never alters existing files:
1. Prior to opening any archive file:
   - Compute `pre_hash = hash_file('sha256', $filePath)`.
   - Record `pre_size = filesize($filePath)`.
   - Record `pre_mtime = filemtime($filePath)`.
2. Inspect archive structure using read-only streaming handles (`fopen($filePath, 'rb')`).
3. Immediately upon closing the handle:
   - Compute `post_hash = hash_file('sha256', $filePath)`.
   - Record `post_size = filesize($filePath)`.
   - Record `post_mtime = filemtime($filePath)`.
4. **Hard Assertion:** If `pre_hash !== post_hash` or `pre_size !== post_size` or `pre_mtime !== post_mtime`, raise `SecurityImmutabilityViolationException` immediately.
   *(Note on filesystem access metadata: `atime` may be updated by the operating system kernel on file reads unless mounted with `noatime`; however, `mtime`, file size, and file content hashes are strictly immutable.)*

### 6.3 O(1) Memory Streaming Inspection
- Opens file handle with mode `'rb'`.
- Reads initial 64-byte header to detect archive type (`SMB1` magic vs `PK\x03\x04`).
- For encrypted archives: streams encrypted chunks through Sodium decryption stream into an ephemeral, isolated temporary stream in `/tmp/stockmate_audit_inspect_{uuid}`.
- Inspects ZIP central directory headers without extracting full file payloads.
- Asserts that all relative paths inside the archive do not contain path traversal sequences (`../`, `..\`, absolute `/`).
- Unlinks ephemeral inspection streams immediately.

---

## 7. STORE RESTORE MEDIA HARDENING ASSESSMENT

### 7.1 Identified Architectural Gap
In `StoreRestoreService::executeRestore()`:
```php
foreach ($manifest['media_files'] as $mediaFile) {
    // ...
    File::copy($stagedPath, $destPath);
    $promotedMediaCount++;
}
```
Direct `File::copy()` lacks write-ahead logging, quarantine isolation, and rollback capabilities.

### 7.2 Gate Boundary & Scope Decision
- **Scope Classification:** `StoreRestoreService` handles tenant-level store backups and operates within tenant isolation domains, whereas Gate 3.3.6 focuses on Super Admin full system backup/restore verification and disaster recovery.
- **Formal Decoupling:** Hardening `StoreRestoreService` to use `MediaPromotionEngine` is **formally excluded** from Sub-Gate 3.3.6B and deferred to a dedicated tenant-storage security gate.

---

## 8. SCHEDULER SCOPE REALIGNMENT

### 8.1 Scope Realignment
- In the initial draft, registering `stockmate:audit-storage` in `app/Console/Kernel.php` was proposed.
- **Review Finding:** Sub-Gate 3.3.6B is an isolated test and verification gate. Modifying `app/Console/Kernel.php` to add scheduled cron jobs is outside the scope of shadow environment restore verification.
- **Realignment:** Scheduler registration is **formally removed** from Sub-Gate 3.3.6B. The audit commands (`stockmate:audit-archives` and `stockmate:audit-storage`) remain standalone on-demand Artisan commands.

---

## 9. TEST MATRIX AND ACCEPTANCE CRITERIA

| Test ID | Category | Target / Component | Expected Outcome | Status |
| :--- | :--- | :--- | :--- | :---: |
| **TEST-01** | Successful Restore | `SystemRestoreService` on `mysql_shadow` | 100% table/row parity, media restored, commit logged, WAL resolved | **PROPOSED** |
| **FINJ-01** | Failure Injection | Mid-stream JSON / SQL error | Transaction rollback, zero orphan records, audit: failed/rolled_back | **PROPOSED** |
| **FINJ-02** | Failure Injection | Media promotion disk failure | Catch block triggers PDO rollback, unlinks promoted files, restores quarantine | **PROPOSED** |
| **FINJ-03** | Failure Injection | Simulated SIGKILL mid-restore | OS flock released, recovery acquires lock, detects NOT_COMMITTED, rolls back | **PROPOSED** |
| **FINJ-04** | Failure Injection | Truncated / corrupt WAL line | Hard fail-closed stop, corrupt WAL preserved untouched, zero automated prune | **PROPOSED** |
| **FINJ-05** | Failure Injection | Capacity preflight rejection | Preflight halts, zero table purges, zero DB writes, capacity seam verified | **PROPOSED** |
| **FINJ-06** | Failure Injection | Ambiguous commit decision | Crash recovery halts in UNCERTAIN_COMMIT, lock released in finally, state preserved | **PROPOSED** |
| **AUDIT-01** | Archive Audit | 172 unreferenced archives | Pre/post hash match, O(1) memory inspection, forensic inventory | **PROPOSED** |
| **REG-01** | Regression Battery | App container 68 tests | 100% pass across all certified suites | **VERIFIED** (Sub-Gate A) |
| **INVAR-01** | Protected Invariant | `stock_movements.id=3234` | Canonical SHA-256 `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58` | **VERIFIED** |

---

## 10. REVISED PROPOSED IMPLEMENTATION FILE ALLOWLIST

*Notice: This list represents the strictly bounded allowlist for future implementation upon explicit user authorization. Zero files are created or modified during this documentation phase.*

### Proposed New Files (Sub-Gate 3.3.6B Scope Only)
1. `tests/Feature/ShadowDatabaseRestoreTest.php` (Scenario A: successful restore against `digital_inventory_pos_shadow_test`).
2. `tests/Feature/RestoreFailureInjectionTest.php` (Scenarios FINJ-01 through FINJ-06).
3. `app/Console/Commands/SystemAuditArchivesCommand.php` (Standalone read-only archive scanner).
4. `tests/Feature/SystemArchiveForensicAuditTest.php` (Unit tests for archive scanner).

### Formally Excluded Files (Decoupled from Sub-Gate 3.3.6B)
- `app/Console/Kernel.php` (Scheduler modifications excluded).
- `app/Services/StoreRestoreService.php` (Tenant store restore media hardening excluded).

---

## 11. RISKS AND TECHNICAL CHECKS SUMMARY

1. **MySQL 8.0 Packet Size (`max_allowed_packet`):** Synthetic test batches must respect default packet limits; test fixtures will generate rows of realistic size (~1 KB).
2. **Preflight Connection Default:** In `digital_inventory_pos_shadow_runner`, `DB_CONNECTION=mysql_shadow` or default connection mapping ensures `SystemRestorePreflightService` points to shadow MySQL without touching live MySQL.
3. **Canonical Invariant Isolation:** Test fixtures will **never** reference canonical ID `3234`. Synthetic row `999999` will be used for all test verification.

---

## 12. ROLLBACK AND RECOVERY SAFETY

1. **Shadow Teardown:** Handled via `scripts/shadow_container_down.sh`. Volumes are strictly preserved (no `-v` flag).
2. **Temporary Directory Cleanup:** Ephemeral sandbox directories under `/tmp` or `storage/app/private/` created by test fixtures are cleaned in test `tearDown()`.
3. **Fail-Closed Abort:** If `TestDatabaseGuard` detects any query targeting `digital_inventory_pos`, execution immediately terminates with a fatal error.

---

## 13. IMPLEMENTATION AUTHORIZATION CHECKLIST

Before Sub-Gate 3.3.6B implementation may begin, the operator must verify:
- [ ] Sub-Gate 3.3.6A foundation certified and healthy.
- [ ] User has provided explicit, unprompted instruction to begin Sub-Gate 3.3.6B implementation.
- [ ] No changes are made to live databases or production endpoints.
- [ ] Invariant `stock_movements.id=3234` remains certified.

---

## 14. EXPLICIT STOPPING STATEMENT

**This document represents Sub-Gate 3.3.6B technical specification revision 1 only.**
- **No code implementation has been performed.**
- **No restore operations or failure injections have been executed.**
- **No Docker containers, networks, or volumes have been started, modified, or deleted.**
- **Zero database connections or SQL queries were executed against any database during this phase.**
- Execution has stopped. A separate, explicit authorization from the user is strictly required before any implementation work may begin.
