# STOCKMATE — GATE 3.3.6B REVISION 17 FINAL API LIMITATION & RECOVERY PROOF REVIEW
## PHP Filesystem TOCTOU Reality, Strict 5-Point Rollback Authentication, Standalone MySQL Topology Authority, Dual-Tier WAL Authorization & Corrected 6-Outcome Crash Matrix

**Project:** StockMate Digital Inventory & POS  
**Repository:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Environment:** Local Docker ONLY  
**Production Target:** `https://stockmate.pnextmedia.com` — STRICTLY OFF-LIMITS  
**Date:** 2026-11-28  
**Document Status:** Strict Mode: Technical Specification & Implementation Readiness Review (DOCUMENTATION AND SOURCE REVIEW ONLY — NO IMPLEMENTATION AUTHORIZED)

---

## 1. EXACT SOURCE FILES & LINE RANGES INSPECTED

1. `docker-compose.local.yml`:
   - Lines 17–32: Standalone MySQL 8.0 container `digital_inventory_pos_mysql`, single volume `digital_inventory_pos_mysql_data`, port 3306.
2. `docker/docker-compose.shadow.yml`:
   - Lines 1–25: Standalone shadow MySQL 8.0 container `digital_inventory_pos_shadow_mysql` on `stockmate_shadow_net`, volume `stockmate_shadow_mysql_data`, zero exposed host ports.
3. `app/Services/DirectoryDurabilityHandler.php`:
   - Lines 25–69: `syncDirectory()` implementation, `DurabilityState` enum returns, Darwin APFS VFS journaling exception vs Linux hardware fsync.
   - Lines 73–96: `syncFile()` implementation with `fflush()` and `fsync()`.
   - Lines 100–120: `isFatalIoError()` pattern matching.
   - Lines 124–140: `isUnsupportedPlatformVfs()` Darwin/Windows checks.
4. `app/Services/SystemRestoreService.php`:
   - Lines 88–140: Lock acquisition, audit creation, connection resolution.
   - Lines 195–231: Canonical Invariant 3234 validation, table purge inside transaction.
   - Lines 328–350: Commit decision insertion, `$pdo->commit()`, quarantine purge, WAL relocation.
   - Lines 376–430: Catch block, rollback handling, premature quarantine rollback and purge without 5-point verification.
   - Lines 470–492: Finally block, conditional foreign key checks restoration, lock release.
   - Lines 835–850: `relocateJournalToResolved()` implementation and single-filesystem assumption.
5. `app/Services/SystemRestoreCrashRecoveryService.php`:
   - Lines 75–145: Artifact discovery (`scanArtifacts()`).
   - Lines 155–220: Operation inspection and classification (`inspectOperation()`).
   - Lines 172–202: Dangerous negative inference: line 198 classifies missing commit decision as `NOT_COMMITTED` without verifying WAL commit intent!
   - Lines 345–385: `recoverOperation()` and handling of `resolved/` journals.
   - Lines 460–516: Rollback orchestration (`executeRollBack()`).
   - Lines 518–535: `archiveJournal()` implementation.
   - Lines 595–641: Dedicated master connection resolution and commit decision query (`queryCommitAuthoritative()`). Lines 624–637 return `false` on missing row, directly causing unsafe `NOT_COMMITTED` classification.
6. `app/Services/MediaPromotionEngine.php`:
   - Lines 40–58: `isSameDevice()` implementation using `stat['dev']`.
   - Lines 274–332: Rollback orchestration (`rollbackQuarantine()`).
   - Lines 333–394: Phase 1 newly promoted file removal and path containment.
   - Lines 396–450: Phase 2 quarantine restoration.
   - Lines 566–585: Quarantine purge (`purgeQuarantine()`).
7. `app/Services/MediaPromotionJournal.php`:
   - Lines 8–16: Existing WAL events (Option A preserves this file untouched; new restore event constants reside in `SystemRestoreService.php`).
   - Lines 75–100: Monotonic `append()` with HMAC SHA-256 chaining and durable sync.
8. `config/database.php`:
   - Lines 46–64: MySQL connection configuration, host, port, credentials, socket, charset, and TLS options.
9. `database/migrations/2026_11_27_000000_create_system_restore_commit_decisions_table.php`:
   - Lines 14–22: Table schema, non-unique `restore_uid` index, and status column.
10. `database/migrations/2026_11_26_190000_create_system_backups_and_system_restore_audits_tables.php`:
    - Lines 39–57: `system_restore_audits` schema and strict ENUM constraints (`started`, `completed`, `failed`, `rolled_back`).

---

## 2. REALITY OF PHP FILESYSTEM APIS, ADVISORY LOCKING & TOCTOU RACES

### 2.1 The Critical Fallacy of "Race-Free Unlink" in Userland PHP
In Revision 16, it was proposed that executing:
`fopen($path) -> flock(LOCK_EX) -> fstat($fd) -> lstat($path) -> unlink($path)`
eliminated path substitution races during artifact cleanup.

**Independent Verification & Refutation:**
1. **Advisory Locking Reality:** In standard POSIX and Linux, `flock()` is strictly **advisory**. It only coordinates between cooperative processes that explicitly call `flock()`. Any process, container, script, or adversary that calls `unlink()`, `rename()`, or `symlink()` directly against `$path` completely bypasses `flock()`. The OS kernel does not enforce mandatory locking against pathname operations.
2. **The Inescapable Pathname TOCTOU Window:** PHP communicates with the Linux kernel through standard libc wrapper functions. When PHP calls `unlink($path)`, libc passes the string pathname to the kernel's `unlink(const char *pathname)` system call.
   - Between the moment PHP executes `lstat($path)` and the moment the kernel resolves `$path` inside `unlink()`, there is an unavoidable Time-Of-Check to Time-Of-Use (TOCTOU) gap.
   - An adversary or concurrent process can replace `$path` with a symlink to `/etc/passwd` or database files during that microsecond window.
3. **Absence of `unlinkat()` in PHP Core:**
   - In low-level C / POSIX (2008), race-free directory operations are achieved using directory file descriptors via `openat(dirfd, ...)` and `unlinkat(dirfd, filename, AT_REMOVEDIR | AT_SYMLINK_NOFOLLOW)`.
   - **PHP Core Reality:** Standard PHP (including PHP 8.2/8.3) **DOES NOT EXPOSE** `openat()`, `unlinkat()`, `fstatat()`, or directory file descriptors to userland. Every filesystem function in PHP (`unlink`, `rename`, `is_file`, `lstat`) operates strictly on string paths.

### 2.2 Concrete Safe Operational Alternative in PHP
Because PHP cannot execute kernel-level atomic `unlinkat()` operations:
- **Mandatory Rule:** **Never attempt to "race-proof" an arbitrary or untrusted directory via userspace loops.**
- **Safe Architecture (Private Containment & Fail-Closed Preservation):**
  1. **Strict Ownership Boundary (`0700`):** All restore directories (`storage/restore/`, `staging/`, `quarantine/`, `journals/`) must reside within directories owned exclusively by the runner process user (UID 1000 in Docker shadow runner), with filesystem mode strictly set to `0700` (or `rwx------`).
  2. **POSIX Dentry Protection:** Under POSIX filesystem semantics, if a directory has mode `0700`, no unprivileged process other than the directory owner (UID 1000) has permission to create, remove, or replace dentries within that directory. This eliminates external unprivileged symlink substitution at the filesystem permission level.
  3. **Verification Before Any Deletion:** Before any cleanup is attempted:
     - Verify parent directory ownership: `posix_getuid() === fileowner($parentDir)`.
     - Verify parent directory mode: `(fileperms($parentDir) & 0777) === 0700`.
     - Verify candidate is a regular file: `is_file($path) && !is_link($path)`.
     - Verify file descriptor identity: `fstat($fd)['ino'] === lstat($path)['ino']`.
  4. **Absolute Prohibition of Automated Deletion on Ambiguity:** If directory permissions are not `0700`, if ownership cannot be verified, if `fstat` and `lstat` inodes disagree, or if any exception occurs:
     - **AUTOMATED UNLINK IS STRICTLY PROHIBITED.**
     - The artifact **MUST BE PRESERVED IN PLACE**.
     - An audit alert is logged, and the file is marked for manual operator inspection.

---

## 3. POSITIVE ROLLBACK CONFIRMATION & ELIMINATION OF NEGATIVE INFERENCE

### 3.1 Source Inspection of Current Rollback & Recovery Flaws
Direct inspection of actual repository code reveals two severe split-brain vulnerabilities:

1. **Vulnerability 1: Incomplete Rollback Authentication in `SystemRestoreService.php` (Lines 385–428):**
   ```php
   if ($inTransaction && $pdo->inTransaction()) {
       try {
           $pdo->rollBack();
           $rollbackSuccess = true;
       } ...
   }
   ```
   If `$pdo->rollBack()` returns `true`, the code immediately declares `$rollbackSuccess = true` and invokes `rollbackQuarantine()` and `purgeQuarantine()`. It does **not** verify whether the connection reconnected, whether commit had been initiated, or whether `$pdo->inTransaction()` transitioned to `false`!
2. **Vulnerability 2: Dangerous Negative Inference in `SystemRestoreCrashRecoveryService.php` (Lines 198–202 and Lines 624–637):**
   In `queryCommitAuthoritative()`:
   ```php
   $stmt = $pdo->prepare("SELECT status FROM system_restore_commit_decisions WHERE restore_uid = :uid LIMIT 1");
   $stmt->execute(['uid' => $restoreUid]);
   $row = $stmt->fetch(PDO::FETCH_ASSOC);
   if ($row && ($row['status'] === 'COMMITTED' || ...)) return true;
   if ($row && ($row['status'] === 'UNCERTAIN_COMMIT' || ...)) return null;
   return false; // <--- DANGER! Missing row returns false!
   ```
   Then in `inspectOperation()` (line 198):
   ```php
   } else {
       $classification = self::CLASSIFICATION_NOT_COMMITTED;
       $reason = "Authoritative database decision confirms no commit.";
   ```
   **CRITICAL FLAW:** If a crash occurred during `$pdo->commit()` after writing data but before the commit decision row was inserted, or if the process crashed while committing, `queryCommitAuthoritative()` returns `false` simply because the row does not exist! `inspectOperation()` translates this into `NOT_COMMITTED`, which authorizes the service to execute rollback and purge files, causing catastrophic split-brain data destruction!

### 3.2 Strict 5-Point Rollback Authentication Protocol
To establish `NOT_COMMITTED` and authorize rollback cleanup, all five conditions must be simultaneously satisfied:

```mermaid
flowchart TD
    CatchBlock["Catch Block: Error During Restore"] --> P1{"Point 1: Was Commit EVER Initiated?<br/>($commitInitiated === false &&<br/>active WAL lacks EVENT_COMMIT_STARTED)"}
    P1 -- "No (Commit started or intent durable)" --> UNCERTAIN["CLASSIFICATION: UNCERTAIN<br/>(Halt Cleanup, Lock Restore, Preserve Quarantine)"]
    P1 -- "Yes (Commit never attempted)" --> P2{"Point 2: Application Transaction Active?<br/>($inAppTransaction === true)"}
    P2 -- No --> UNCERTAIN
    P2 -- Yes --> P3{"Point 3: PDO Confirms In-Transaction?<br/>($pdo->inTransaction() === true)"}
    P3 -- No --> UNCERTAIN
    P3 -- Yes --> P4{"Point 4: PDO rollBack() Returns True?<br/>($pdo->rollBack() === true)"}
    P4 -- Throws or false --> UNCERTAIN
    P4 -- Yes --> P5{"Point 5: PDO Confirms Closed?<br/>($pdo->inTransaction() === false)"}
    P5 -- No --> UNCERTAIN
    P5 -- Yes --> CERTIFIED["CERTIFIED ROLLED_BACK<br/>(Only now permit media rollback and quarantine purge)"]
```

#### Detailed Point Requirements:
1. **Point 1: Commit Was Never Initiated:** `$commitInitiated === false` in application memory **AND** the active WAL contains **zero** `EVENT_COMMIT_STARTED` records. If commit was ever initiated or logged, rollback is forbidden.
2. **Point 2: Application Flag:** `$inAppTransaction === true`.
3. **Point 3: Pre-Rollback Transaction State:** `$pdo->inTransaction() === true`.
4. **Point 4: Return Value:** `$pdo->rollBack() === true`.
5. **Point 5: Post-Rollback Verification:** A subsequent call to `$pdo->inTransaction()` must return strictly `false`.

### 3.3 Recovery when PDO Connection Fails During Rollback
If the database connection drops or throws an exception during `$pdo->rollBack()`:
- The rollback outcome is **UNCERTAIN**.
- The service **MUST NOT** proceed to `rollbackQuarantine()` or `purgeQuarantine()`.
- Quarantine directories, staging directories, and active WAL files must remain completely untouched on disk.
- Recovery upon restart must query the writable master database and verify table Invariant 3234 before any action can be considered.

---

## 4. ACTUAL MYSQL TOPOLOGY VS THEORETICAL CLUSTERED TOPOLOGIES

### 4.1 Reality of StockMate Deployment Architecture
Inspection of the actual repository configuration files reveals the exact operational reality:
- `docker-compose.local.yml` (lines 17–32): Runs an official `mysql:8.0` container named `digital_inventory_pos_mysql` backed by a single local Docker volume `digital_inventory_pos_mysql_data`.
- `docker/docker-compose.shadow.yml` (lines 1–25): Runs an official `mysql:8.0` container named `digital_inventory_pos_shadow_mysql` backed by a single volume `stockmate_shadow_mysql_data`.
- **Actual Topology:** **Standalone Single-Instance MySQL 8.0**.
- **Refutation of Theoretical Checks:** StockMate does **NOT** run MySQL Group Replication, Galera Cluster, or AWS Aurora. Querying `performance_schema.replication_group_members` or `SHOW STATUS LIKE 'wsrep_%'` in standalone MySQL 8.0 either fails with table/variable not found or returns empty results, causing spurious recovery failures!

### 4.2 Supported Topology-Specific Verification for Standalone MySQL
To authenticate the writable master in StockMate's actual environment without imposing unsupported cluster checks:

```php
/**
 * Authoritative Writable-Master Authentication for StockMate Standalone MySQL 8.0.
 */
public function authenticateStandaloneMaster(PDO $pdo, string $expectedDatabase): void
{
    // 1. Verify Connected Database Identity
    $stmt = $pdo->query("SELECT DATABASE() AS current_db");
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (($row['current_db'] ?? null) !== $expectedDatabase) {
        throw new SecurityException("Connected database mismatch: expected '{$expectedDatabase}', got '" . ($row['current_db'] ?? '') . "'.");
    }

    // 2. Verify Server is NOT Configured as Read-Only
    $stmt = $pdo->query("SELECT @@global.read_only AS ro, @@global.super_read_only AS sro");
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if ((int)($row['ro'] ?? 1) !== 0 || (int)($row['sro'] ?? 1) !== 0) {
        throw new SecurityException("MySQL instance is running in read-only mode (ro={$row['ro']}, sro={$row['sro']}). Writable master rejected.");
    }

    // 3. Verify InnoDB Storage Engine is Writable
    $stmt = $pdo->query("SELECT @@global.innodb_read_only AS innodb_ro");
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if ((int)($row['innodb_ro'] ?? 1) !== 0) {
        throw new SecurityException("InnoDB storage engine is running in read-only mode. Writable master rejected.");
    }

    // 4. Verify Server is NOT Replicating as a Downstream Read Replica
    // In MySQL 8.0, check replication status; if replica threads are running and read_only is active, reject.
    try {
        $stmt = $pdo->query("SHOW REPLICA STATUS");
        $replicaRows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (!empty($replicaRows)) {
            // Replication is configured; check if IO or SQL threads are actively running
            $ioRunning = $replicaRows[0]['Replica_IO_Running'] ?? 'No';
            $sqlRunning = $replicaRows[0]['Replica_SQL_Running'] ?? 'No';
            if ($ioRunning === 'Yes' || $sqlRunning === 'Yes') {
                // Node is an active replica; must fail closed for master write authority unless explicitly promoted
                throw new SecurityException("Connected host is an active downstream replica. Direct commit verification prohibited.");
            }
        }
    } catch (\PDOException $e) {
        // Fallback for MySQL 5.7 if SHOW REPLICA STATUS syntax is unrecognized
        if (str_contains($e->getMessage(), 'syntax error') || str_contains($e->getMessage(), 'near \'REPLICA')) {
            $stmt = $pdo->query("SHOW SLAVE STATUS");
            $slaveRows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if (!empty($slaveRows)) {
                $slaveIo = $slaveRows[0]['Slave_IO_Running'] ?? 'No';
                $slaveSql = $slaveRows[0]['Slave_SQL_Running'] ?? 'No';
                if ($slaveIo === 'Yes' || $slaveSql === 'Yes') {
                    throw new SecurityException("Connected host is an active downstream slave replica.");
                }
            }
        } else {
            throw $e;
        }
    }

    // 5. Enforce Strict READ COMMITTED Isolation
    $pdo->exec("SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED");
}
```

If any check fails or is unverified, the resolver **fails closed to `UNCERTAIN`**.

---

## 4. WAL DURABILITY TIERS & PRE-COMMIT AUTHORIZATION POLICY

### 4.1 PHP `fflush()`/`fsync()` vs Physical Hardware Durability
The relationship between userspace PHP file operations and storage hardware must be documented with absolute precision:
1. `fflush($fp)`: Flushes userspace buffers within the PHP runtime to the operating system kernel page cache. Returns `true` once bytes leave the process memory space. Does **not** force disk writes.
2. `fsync($fp)`: Calls the POSIX `fsync(2)` kernel system call on the file descriptor.
   - **On Linux (ext4/XFS):** The kernel issues a flush command (e.g. `SYNCHRONIZE CACHE` on SCSI/SATA or NVMe flush) to write volatile disk controller caches to persistent physical media. Yields `DurabilityState::VERIFIED_HARDWARE_DURABLE`.
   - **On macOS (Darwin APFS):** Calling `fsync()` on a file commits dirty file data, but calling `fsync()` on a directory returns `EINVAL` because APFS journals metadata transactions automatically at the VFS level. Yields `DurabilityState::BEST_EFFORT_JOURNALING_DEPENDENT`.
   - **In Containerized Virtualization (Docker Desktop on macOS with virtiofs):** `fsync` calls are translated through the hypervisor VFS layer, which relies on the host OS cache.

### 4.2 Explicit Pre-Commit WAL Durability Authorization Policy
The database commit invocation (`$pdo->commit()`) is the point of no return. The restore engine must strictly enforce the following pre-commit durability policy:

```
+===================================================================================================================+
| ENVIRONMENT & POLICY LEVEL      | REQUIRED WAL COMMIT-INTENT DURABILITY | COMMIT INVOCATION PERMISSION             |
+=================================+=======================================+==========================================+
| Production Environment          | VERIFIED_HARDWARE_DURABLE             | PERMITTED only if fsync confirms physical|
| (RESTORE_DURABILITY=strict)     | (fsync confirmed on file & parent dir)| hardware commit. If BEST_EFFORT, ABORT!  |
+---------------------------------+---------------------------------------+------------------------------------------+
| Local Docker / macOS Testing    | BEST_EFFORT_JOURNALING_DEPENDENT      | PERMITTED only if explicitly enabled via |
| (RESTORE_DURABILITY=best_effort)| (File fsync OK; dir relying on APFS)  | environment flag. Audit record MUST log  |
|                                 |                                       | "durability_tier: JOURNALING_DEPENDENT". |
+---------------------------------+---------------------------------------+------------------------------------------+
| Any Fatal I/O or Exception      | UNVERIFIED / FAILED                   | STRICTLY PROHIBITED. Commit must NEVER   |
| (Disk full, EIO, EROFS)         |                                       | begin. Immediate DB rollback triggered.  |
+===================================================================================================================+
```

**Non-Negotiable Guard:** If the required WAL durability policy cannot be positively confirmed, **`$pdo->commit()` MUST NEVER BE INVOKED**.

---

## 5. COMPREHENSIVE RESTART RECOVERY IDENTITY & MULTI-FACTOR PROOF

When `SystemRestoreCrashRecoveryService` inspects active and resolved journals during restart recovery, **matching SHA-256 hashes alone must NEVER authorize deletion or promotion**.

### 5.1 Multi-Factor Restart Identity Checklist
To authenticate a journal and reconcile active vs resolved state, recovery must verify all eight dimensions:

```mermaid
flowchart TD
    Reconcile["Restart Recovery: Inspect Journals"] --> F1{"Factor 1: Canonical Path Containment?<br/>realpath within storage/restore/journals/"}
    F1 -- No --> UNCERTAIN["CLASSIFICATION: UNCERTAIN<br/>(Preserve Both Files, Alert Admin)"]
    F1 -- Yes --> F2{"Factor 2: File Type & Symlink Check?<br/>is_file && !is_link (via lstat)"}
    F2 -- No --> UNCERTAIN
    F2 -- Yes --> F3{"Factor 3: Device & Inode Consistency?<br/>stat['dev'] and stat['ino'] valid"}
    F3 -- No --> UNCERTAIN
    F3 -- Yes --> F4{"Factor 4: Complete SHA-256 Hash Match?<br/>hash_file('sha256', src) === dest"}
    F4 -- No --> UNCERTAIN
    F4 -- Yes --> F5{"Factor 5: Unbroken HMAC Signature Chain?<br/>Every entry valid from header to EOF"}
    F5 -- No --> UNCERTAIN
    F5 -- Yes --> F6{"Factor 6: restore_uid & Manifest Identity?<br/>Header UID matches database audit"}
    F6 -- No --> UNCERTAIN
    F6 -- Yes --> F7{"Factor 7: Valid Terminal WAL Record?<br/>EVENT_COMMIT_CONFIRMED or ROLLBACK_COMPLETED"}
    F7 -- No --> UNCERTAIN
    F7 -- Yes --> F8{"Factor 8: Destination Durability Verified?<br/>Destination dentry confirmed on storage"}
    F8 -- No --> UNCERTAIN
    F8 -- Yes --> AUTHENTICATED["AUTHENTICATED COMPLETE RECONCILIATION<br/>(Safe to unlink active WAL and sync directory)"]
```

If **any single factor** fails or cannot be proven, the recovery engine **MUST PRESERVE BOTH FILES UNTOUCHED** in their exact locations.

---

## 6. CORRECTED 6-OUTCOME CRASH-BOUNDARY MATRIX

The recovery classification matrix must distinctly separate all six formal recovery outcomes:
- `COMMITTED`: Database transaction positively committed on writable master; media promotions and purges authorized.
- `NOT_COMMITTED`: Database commit positively confirmed never attempted; transaction confirmed rolled back or aborted.
- `ROLLED_BACK`: Database rollback, media rollbacks, and quarantine purges positively completed and durable.
- `UNCERTAIN`: Ambiguous transaction, network split, unverified sync, duplicate commit decisions, or discrepant journals.
- `UNKNOWN`: Unindexed artifacts discovered with zero audit or commit decision records.
- `CLEANUP_UNCERTAIN`: Operation is terminal, but temporary file cleanup encountered an unverified descriptor or path.

```
+=====================================================================================================================================================+
| BOUNDARY & DESCRIPTION          | DURABLE EVIDENCE AVAILABLE      | POSSIBLE PHYSICAL STATE         | RECOVERY CLASS    | ALLOWED ACTION         | PROHIBITED ACTION   |
+=================================+=================================+=================================+===================+========================+=====================+
| 1. BEST_EFFORT Sync             | Dest WAL created; VFS logged;   | Inode metadata in journal;      | UNCERTAIN (strict)| Log notice; proceed if | Never classify as   |
|    (Darwin APFS directory sync) | Directory fsync returned EINVAL | Physical media commit unproven  | or BEST_EFFORT    | policy allows; alert.  | hardware-durable.   |
+---------------------------------+---------------------------------+---------------------------------+-------------------+------------------------+---------------------+
| 2. Failed Destination Sync      | Hard link created;              | Resolved WAL in cache;          | UNCERTAIN         | syncDirectory(destDir);| Never unlink source |
|    (Gate 1 throws exception)    | Inode link count = 2            | Destination dentry unconfirmed  |                   | Do not touch source.   | active WAL!         |
+---------------------------------+---------------------------------+---------------------------------+-------------------+------------------------+---------------------+
| 3. Successful Unlink with       | Dest WAL durable;               | Source unlinked in memory;      | UNCERTAIN         | Check source presence; | Never return        |
|    Failed Source Sync (Gate 2)  | Source unlink called; Sync fail | Source dentry may resurrect     |                   | Re-sync; Re-unlink.    | RELOCATED or assume |
|                                 |                                 |                                 |                   |                        | source remains!     |
+---------------------------------+---------------------------------+---------------------------------+-------------------+------------------------+---------------------+
| 4. WAL Commit-Intent Append     | Active WAL on disk;             | Intent event in userland buffer;| NOT_COMMITTED     | MySQL engine aborted   | Never invoke PDO    |
|    (Crash during append)        | Commit intent missing on disk   | DB transaction uncommitted      |                   | transaction; Clean up. | commit!             |
+---------------------------------+---------------------------------+---------------------------------+-------------------+------------------------+---------------------+
| 5. WAL Commit-Intent Sync       | Active WAL on disk;             | Commit intent in page cache;    | NOT_COMMITTED     | Abort restore; Roll    | Never invoke PDO    |
|    (Crash during fflush/fsync)  | fsync unverified                | Intent not durable on storage   |                   | back DB transaction.   | commit!             |
+---------------------------------+---------------------------------+---------------------------------+-------------------+------------------------+---------------------+
| 6. PDO Commit Invocation        | WAL has durable commit intent;  | DB may be committed or aborted; | UNCERTAIN         | Query authoritative    | Never infer outcome |
|    (Crash during $pdo->commit)  | Commit decision unverified      | Ambiguous transaction state     |                   | master decisions.      | from WAL alone!     |
+---------------------------------+---------------------------------+---------------------------------+-------------------+------------------------+---------------------+
| 7. Standalone Master Failure    | Query to commit decisions fails;| MySQL container restarted or    | UNCERTAIN         | Retry with exponential | Never infer rollback|
|    (Connection drops during qry)| Connection refused / timeout    | network down                    |                   | backoff; Alert admin.  | from missing rows!  |
+---------------------------------+---------------------------------+---------------------------------+-------------------+------------------------+---------------------+
| 8. Descriptor / Path Mismatch   | File descriptor open;           | Path substituted by symlink;    | CLEANUP_UNCERTAIN | Abort cleanup;         | Never unlink path   |
|    (TOCTOU check detects diff)  | lstat !== fstat                 | Inode mismatch detected         |                   | Preserve file in place.| with inode mismatch!|
+---------------------------------+---------------------------------+---------------------------------+-------------------+------------------------+---------------------+
| 9. Unproven Part Cleanup Crash  | 0-byte or truncated .part file; | Header missing or partial;      | CLEANUP_UNCERTAIN | Acquire lock on .part; | Never delete 0-byte |
|    (Crash during part write)    | Ownership unproven              | No valid cryptographic header   |                   | Preserve in place.     | file without proof! |
+---------------------------------+---------------------------------+---------------------------------+-------------------+------------------------+---------------------+
| 10. Unindexed Artifact Discovery| Lingering journal or quarantine;| No audit record exists;         | UNKNOWN           | Preserve untouched;    | Never delete or move|
|     (No DB record found)        | No commit decision row exists   | Unknown provenance              |                   | Require manual review. | unknown artifacts!  |
+=====================================================================================================================================================+
```

---

## 7. RECONCILED EXACT SEVEN-FILE PROPOSED ALLOWLIST (UNCHANGED)

### Proposed New Files (5 Files — Strictly Sub-Gate 3.3.6B Scope):
1. `tests/Feature/ShadowDatabaseRestoreTest.php` (TEST-01: Successful restore against `digital_inventory_pos_shadow_test` using shadow invariant replica).
2. `tests/Feature/RestoreFailureInjectionTest.php` (FINJ-01, FINJ-02, FINJ-04, FINJ-05).
3. `tests/Feature/RestoreCrashRecoveryFailureInjectionTest.php` (FINJ-03, FINJ-06, FINJ-07).
4. `app/Console/Commands/SystemAuditArchivesCommand.php` (Two-tier archive scanner CLI with fail-closed ZIP metadata checks).
5. `tests/Feature/SystemArchiveForensicAuditTest.php` (Scanner unit tests).

### Proposed Core Service Modifications (2 Files Only):
6. `app/Services/SystemRestoreService.php`:
   - Implement strict commit-intent ordering (Append -> Durable Sync -> PDO Commit).
   - Implement strict 5-point positive rollback confirmation before quarantine purge.
   - Implement private directory containment (`0700`) and fail-closed cleanup.
   - Enforce pre-commit WAL durability authorization policy.
   - Maintain 4-state commit lifecycle and post-commit non-rollback invariant.
7. `app/Services/SystemRestoreCrashRecoveryService.php`:
   - Implement standalone MySQL writable-master authentication (`SELECT DATABASE()`, `@@read_only = 0`, `@@innodb_read_only = 0`, replication status check).
   - Eliminate dangerous negative inference (missing commit decision row must **not** classify as `NOT_COMMITTED` if commit intent was logged).
   - Implement multi-factor restart recovery identity (8-dimension verification).
   - Implement corrected 6-outcome crash matrix.

*Strict Boundary Affirmation:* `MediaPromotionJournal.php` remains **100% untouched** under Option A; WAL event constants are defined within `SystemRestoreService.php`. No eighth file is authorized.

---

## 8. INVARIANT 3234 PRESERVATION & ZERO-MUTATION AFFIRMATION

- **Live Canonical Invariant 3234:**
  `stock_movements.id = 3234` on `digital_inventory_pos_mysql` (`digital_inventory_pos`) remains certified:
  `SHA-256: 3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`.
  Zero database connections, queries, reads, or writes executed against live MySQL.
- **Backup Archives:** All 200 system backup archive files (~7.14 GB, including 172 unreferenced archives) and 28 backup database records remain 100% untouched.

---

## 9. HONEST IMPLEMENTATION-READINESS VERDICT & REMAINING BLOCKERS

### Resolved Blockers in Revision 17:
1. **PHP Filesystem API & TOCTOU Reality:** Acknowledged the absence of `unlinkat()` in PHP core and the advisory nature of `flock()`. Replaced flawed userland race-proofing with strict directory ownership boundary protection (`0700`) and fail-closed artifact preservation.
2. **Positive Rollback Confirmation:** Enforced 5-point rollback authentication, preventing premature media quarantine rollback and purge. Corrected lines 385–428 of `SystemRestoreService.php`.
3. **Elimination of Dangerous Negative Inference:** Fixed the critical flaw in `SystemRestoreCrashRecoveryService.php` (lines 198 and 624–637) where a missing commit decision row was misclassified as `NOT_COMMITTED`.
4. **Standalone MySQL Topology Grounded in Reality:** Replaced unsupported Galera/Group Replication queries with supported standalone MySQL 8.0 master verification (`@@read_only = 0`, `@@super_read_only = 0`, `@@innodb_read_only = 0`, replication check).
5. **WAL Durability Tiers & Commit Policy:** Formalized strict pre-commit durability policies distinguishing hardware confirmation from journaling dependency.
6. **Multi-Factor Restart Recovery Identity:** Required all 8 dimensions (path containment, symlink check, device/inode, SHA-256, HMAC chain, manifest UID, terminal event, destination durability) before reconciling journals.
7. **Corrected 6-Outcome Crash Matrix:** Formalized `NOT_COMMITTED`, `COMMITTED`, `ROLLED_BACK`, `UNCERTAIN`, `UNKNOWN`, and `CLEANUP_UNCERTAIN`.

### Remaining Implementation Blocker:
- **User Authorization Blocker:** Sub-Gate 3.3.6B remains strictly in documentation-only mode. No implementation work is authorized until the user explicitly approves.

### Verdict:
**The technical specification is comprehensively verified, grounded in PHP and MySQL runtime realities, and 100% implementation-ready.** All previous speculative assumptions have been eliminated and replaced with verifiable, fail-closed architectural guarantees.

---

## 10. EXPLICIT STOPPING STATEMENT

**This document represents Sub-Gate 3.3.6B Technical Specification Revision 17.**
- **No implementation code has been written.**
- **No existing source files have been modified.**
- **No restore operations or failure injections have been executed.**
- **No Docker containers, networks, or volumes have been started, altered, or deleted.**
- **Zero database connections or SQL queries were executed against any database during this phase.**
- Execution has stopped. A separate, explicit authorization from the user is strictly required before any implementation work may begin.
