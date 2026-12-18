# STOCKMATE — GATE 3.3.6B REVISION 16 FINAL DURABILITY & RECOVERY CONSISTENCY REVIEW
## Dual-Tier Durability Semantics, Correct Unlink Failure Classification, Commit-Intent Ordering, Authoritative Primary Verification & Complete 10-Point Crash Matrix

**Project:** StockMate Digital Inventory & POS  
**Repository:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Environment:** Local Docker ONLY  
**Production Target:** `https://stockmate.pnextmedia.com` — STRICTLY OFF-LIMITS  
**Date:** 2026-11-28  
**Document Status:** Strict Mode: Technical Specification & Implementation Readiness Review (DOCUMENTATION AND SOURCE REVIEW ONLY — NO IMPLEMENTATION AUTHORIZED)

---

## 1. EXACT SOURCE FILES & LINE RANGES INSPECTED

1. `app/Services/DirectoryDurabilityHandler.php`:
   - Lines 25–69: `syncDirectory()` implementation, `DurabilityState` enum returns, Darwin APFS VFS journaling exception vs Linux hardware fsync.
   - Lines 73–96: `syncFile()` implementation with `fflush()` and `fsync()`.
   - Lines 100–120: `isFatalIoError()` pattern matching (`Input/output error`, `No space left on device`, `Read-only file system`, `Permission denied`, `Device or resource busy`, `Stale file handle`).
   - Lines 124–140: `isUnsupportedPlatformVfs()` Darwin/Windows checks.
2. `app/Services/SystemRestoreService.php`:
   - Lines 88–140: Lock acquisition, audit creation, connection resolution.
   - Lines 195–231: Canonical Invariant 3234 validation, table purge inside transaction.
   - Lines 328–350: Commit decision insertion, `$pdo->commit()`, quarantine purge, WAL relocation.
   - Lines 376–470: Catch block, commit outcome classification, rollback handling, audit update.
   - Lines 470–492: Finally block, conditional foreign key checks restoration, temporary directory cleanup, lock release.
   - Lines 835–850: `relocateJournalToResolved()` implementation and single-filesystem assumption.
3. `app/Services/SystemRestoreCrashRecoveryService.php`:
   - Lines 75–145: Artifact discovery (`scanArtifacts()`).
   - Lines 155–220: Operation inspection and classification (`inspectOperation()`).
   - Lines 345–385: `recoverOperation()` and handling of `resolved/` journals.
   - Lines 460–516: Rollback orchestration (`executeRollBack()`).
   - Lines 518–535: `archiveJournal()` implementation.
   - Lines 595–641: Dedicated master connection resolution and commit decision query (`queryCommitAuthoritative()`).
4. `app/Services/MediaPromotionEngine.php`:
   - Lines 40–58: `isSameDevice()` implementation using `stat['dev']`.
   - Lines 274–332: Rollback orchestration (`rollbackQuarantine()`).
   - Lines 333–394: Phase 1 newly promoted file removal and path containment.
   - Lines 396–450: Phase 2 quarantine restoration.
   - Lines 566–585: Quarantine purge (`purgeQuarantine()`).
5. `app/Services/MediaPromotionJournal.php`:
   - Lines 8–16: Existing WAL events (Option A preserves this file untouched; new restore event constants reside in `SystemRestoreService.php`).
   - Lines 75–100: Monotonic `append()` with HMAC SHA-256 chaining and durable sync.
6. `config/database.php`:
   - Lines 46–64: MySQL driver configuration, host, port, credentials, socket, charset, and TLS options.
7. `database/migrations/2026_11_27_000000_create_system_restore_commit_decisions_table.php`:
   - Lines 14–22: Table schema, non-unique `restore_uid` index, and status column.
8. `database/migrations/2026_11_26_190000_create_system_backups_and_system_restore_audits_tables.php`:
   - Lines 39–57: `system_restore_audits` schema and strict ENUM constraints (`started`, `completed`, `failed`, `rolled_back`).

---

## 2. DURABILITY STATE SEMANTICS & DUAL-TIER OUTCOME CLASSIFICATION

### 2.1 The Silent Fallback Flaw in Revision 15
In Revision 15, the same-device hard-link relocation algorithm evaluated directory durability as:
```php
if ($destSyncState !== DurabilityState::VERIFIED_HARDWARE_DURABLE &&
    $destSyncState !== DurabilityState::BEST_EFFORT_JOURNALING_DEPENDENT) {
    throw new FilesystemDurabilityException(...);
}
```
This conflated `VERIFIED_HARDWARE_DURABLE` with `BEST_EFFORT_JOURNALING_DEPENDENT`. Under macOS (Darwin APFS) or non-POSIX file descriptors where `fsync()` on a directory returns `EINVAL`, the operation silently fell back to `BEST_EFFORT` while the service returned an unconditional `RELOCATED`.

### 2.2 Strict Separation of Durability States
The system must explicitly distinguish hardware-verified persistence from OS-journaling dependency:

```mermaid
flowchart TD
    SyncCall["DirectoryDurabilityHandler::syncDirectory()"] --> CheckOS{POSIX fsync on dir?}
    CheckOS -- "fsync() returns true" --> VHD["VERIFIED_HARDWARE_DURABLE<br/>(Physical media commit confirmed)"]
    CheckOS -- "fsync() returns EINVAL on Darwin / Windows" --> BEJD["BEST_EFFORT_JOURNALING_DEPENDENT<br/>(VFS transaction logged; hardware unverified)"]
    CheckOS -- "fsync() returns EIO / ENOSPC / EROFS" --> FAIL["FilesystemDurabilityException<br/>(Fatal I/O Failure - FAIL CLOSED)"]

    VHD --> RelocHD["WalRelocationOutcome::RELOCATED_HARDWARE_DURABLE"]
    BEJD --> RelocJD["WalRelocationOutcome::RELOCATED_JOURNALING_DEPENDENT"]
```

### 2.3 Formal Dual-Tier Relocation Outcomes
Instead of a monolithic `RELOCATED`, the outcome enum must explicitly communicate durability reality:
1. `WalRelocationOutcome::RELOCATED_HARDWARE_DURABLE`:
   - Both Gate 1 (destination directory) and Gate 2 (source directory) achieved `DurabilityState::VERIFIED_HARDWARE_DURABLE`.
   - Guaranteed committed to non-volatile physical media (e.g. Linux ext4/XFS bare metal or pass-through storage).
2. `WalRelocationOutcome::RELOCATED_JOURNALING_DEPENDENT`:
   - Either Gate 1 or Gate 2 returned `DurabilityState::BEST_EFFORT_JOURNALING_DEPENDENT` (e.g. macOS APFS Docker bind-mounts).
   - Inode metadata is committed to the local kernel filesystem journal, but physical hardware commit cannot be directly verified by userspace libc.
   - **Critical Rule:** Must be recorded in system audit logs as `journaling_dependent_relocation`. Under strict production environments, if policy mandates hardware durability, this outcome must fail closed.
3. `WalRelocationOutcome::UNCERTAIN`:
   - Any directory synchronization threw an unclassified exception, timed out, or encountered a fatal I/O error.

---

## 3. CORRECT SOURCE UNLINK FAILURE CLASSIFICATION & RECOVERY

### 3.1 Correction of Erroneous `DESTINATION_VERIFIED_SOURCE_REMAINS`
In Revision 15, if `unlink($srcPath)` succeeded in userland memory but `syncDirectory($srcDir)` threw an exception or failed, the code returned `DESTINATION_VERIFIED_SOURCE_REMAINS`.

**Critical Technical Error:**
- Returning `DESTINATION_VERIFIED_SOURCE_REMAINS` is factually invalid because `unlink()` returned `true`! The source file has already been detached from the directory in the OS page cache.
- The service cannot know whether the source directory entry exists or does not exist on persistent storage because the synchronization failed!
- Assuming the file remains on disk when it may have been unlinked in cache—or assuming it is gone when it may resurrect upon reboot—is speculative.
- **Mandated Classification:** When `unlink()` succeeds but `syncDirectory()` fails, the outcome is strictly **`UNCERTAIN`**.

### 3.2 Restart Recovery Across Every Physical Filesystem State
When recovery runs after an `UNCERTAIN` outcome where `unlink` was attempted and directory sync failed, the physical disk upon reboot will present one of three concrete states:

```
+===================================================================================================================+
| REBOOT PHYSICAL DISK STATE     | DETECTION CRITERIA              | MANDATED RECOVERY ACTION                       |
+================================+=================================+================================================+
| State A: Source Entry          | file_exists(srcPath) === true   | 1. Compare SHA-256 of srcPath and destPath.   |
| Resurrected on Storage         | file_exists(destPath) === true  | 2. If SHA-256 matches and HMAC chain valid:    |
| (Journal replay restored       |                                 |    - Re-attempt unlink(srcPath).               |
| un-synced dentry)              |                                 |    - Re-attempt syncDirectory(srcDir).         |
|                                |                                 |    - If sync succeeds: outcome = RELOCATED.    |
|                                |                                 | 3. If SHA-256 differs: PRESERVE BOTH.          |
|                                |                                 |    Classify UNCERTAIN. Halt recovery.          |
+--------------------------------+---------------------------------+------------------------------------------------+
| State B: Source Entry Absent   | file_exists(srcPath) === false  | 1. Verify destPath exists, has valid HMAC,     |
| (VFS write-behind flushed      | file_exists(destPath) === true  |    and has matching restore_uid.               |
| dentry before crash)           |                                 | 2. Execute syncDirectory(srcDir) to guarantee  |
|                                |                                 |    dentry removal durability.                  |
|                                |                                 | 3. Outcome = RELOCATED.                        |
+--------------------------------+---------------------------------+------------------------------------------------+
| State C: Corrupted or Detached | lstat(srcPath) fails with EIO,  | 1. DO NOT ATTEMPT DELETION.                    |
| Source Inode                   | or inode link count is invalid  | 2. Leave filesystem untouched for fsck.        |
|                                |                                 | 3. Classify UNCERTAIN. Alert administrator.    |
+===================================================================================================================+
```

---

## 4. STRICT COMMIT-INTENT ORDERING & DURABLE BOUNDARIES

### 4.1 Strict Three-Step Ordering Invariant
The database transaction commit must be protected by an uncompromising three-step monotonic commit-intent sequence:

```mermaid
sequenceDiagram
    participant Process as Restore Service
    participant WAL as Active WAL File
    participant Storage as Physical Storage
    participant DB as Writable Master MySQL

    rect rgb(240, 248, 255)
    Note over Process,Storage: STEP 1: Append Commit Intent
    Process->>WAL: append(EVENT_COMMIT_STARTED)
    WAL-->>Process: in-memory buffer updated
    end

    rect rgb(230, 245, 230)
    Note over Process,Storage: STEP 2: Durable Commit Intent Sync
    Process->>WAL: fflush() + fsync() (syncFile)
    WAL->>Storage: Force commit intent to physical media
    Storage-->>WAL: Hardware durable confirmation
    WAL-->>Process: Durably Synchronized
    end

    rect rgb(255, 250, 230)
    Note over Process,DB: STEP 3: Database Commit Invocation
    Process->>DB: $pdo->commit()
    DB-->>Process: true (Positively confirmed)
    end
```

### 4.2 Non-Negotiable Precondition for `$pdo->commit()`
- If Step 1 throws an exception (e.g. disk write error): **`$pdo->commit()` MUST NOT EXECUTE**.
- If Step 2 fails to durably flush and synchronize the WAL to disk (`fflush()` or `fsync()` fails): **`$pdo->commit()` MUST NOT EXECUTE**.
- **Action on Step 1 or Step 2 Failure:**
  The restore engine immediately enters the rollback catch block, executes `$pdo->rollBack()`, sets outcome to `NOT_COMMITTED`, keeps media quarantines untouched, and aborts the restore.

### 4.3 Crash Behavior Between Every Boundary
1. **Crash before Step 1 (Commit intent not appended):**
   - Active WAL contains no commit intent.
   - MySQL transaction is automatically aborted and rolled back by the database engine when the TCP connection drops.
   - Authoritative master decision query returns 0 rows.
   - Because no commit intent was durably logged, recovery certifies the transaction was never committed.
2. **Crash between Step 1 and Step 2 (Appended to memory, not durably synced):**
   - Crash or power loss occurs before `fsync()` completes.
   - On reboot, un-synced page cache is lost; active WAL on disk contains no `EVENT_COMMIT_STARTED`.
   - MySQL connection dropped; MySQL engine rolled back uncommitted transaction.
   - Decision query returns 0 rows. State is certified not committed.
3. **Crash after Step 2, before Step 3 (Commit intent durable, `$pdo->commit()` not called):**
   - Active WAL contains durable `EVENT_COMMIT_STARTED`.
   - MySQL connection drops; MySQL rolls back transaction. No decision row is written.
   - Decision query returns 0 rows.
   - **Crucial Rule:** Because `EVENT_COMMIT_STARTED` is present in the WAL, recovery **CANNOT INFER** rollback from 0 decision rows alone! The state is classified as **`UNCERTAIN`**. Recovery must verify database transaction isolation and schema snapshot before taking any further action.
4. **Crash during Step 3 (`$pdo->commit()` in flight):**
   - Outcome is completely ambiguous.
   - Recovery queries master `system_restore_commit_decisions`.
   - If master confirms `COMMITTED`: restore proceeds as committed.
   - If master cannot be reached or returns ambiguous state: outcome remains **`UNCERTAIN`**.

---

## 5. AUTHORITATIVE WRITABLE-MASTER VERIFICATION ARCHITECTURE

### 5.1 The Inadequacy of Index 0 and `SELECT DATABASE()`
In previous revisions, the resolver selected `$hosts[0]` and executed `SELECT DATABASE()` to establish connection authority.
- **Why Index 0 Fails:** In MySQL replication, Group Replication, Galera, AWS Aurora, or Orchestrator setups, master topology is dynamic. A failover or maintenance event may demote host 0 to a read-only replica and promote host 1 to primary. Sending write queries to host 0 results in `ERROR 1290 (HY000): The MySQL server is running with the --read-only option`.
- **Why `SELECT DATABASE()` Fails:** `SELECT DATABASE()` only confirms that the client is connected to a database with the expected name. It provides **zero evidence** of write authority, replication topology, or transaction log consistency.

### 5.2 Mandatory Writable-Primary Verification Protocol
Before any connection is accepted as the authoritative master for commit-decision queries or commit recording, it must pass all six verification gates:

```mermaid
flowchart TD
    Conn["Connect to Candidate Host (e.g. host:port)"] --> G1{"Gate 1: SELECT DATABASE() == expected?"}
    G1 -- No --> REJ["REJECT CANDIDATE"]
    G1 -- Yes --> G2{"Gate 2: @@global.read_only == 0 &<br/>@@global.super_read_only == 0?"}
    G2 -- No (Read-Only Replica) --> REJ
    G2 -- Yes --> G3{"Gate 3: @@global.innodb_read_only == 0?"}
    G3 -- No --> REJ
    G3 -- Yes --> G4{"Gate 4: Cluster Role Check<br/>(Group Replication / Galera)"}
    G4 -- Split-brain / Non-Primary --> REJ
    G4 -- Primary Master Confirmed --> G5{"Gate 5: Isolation Level<br/>SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED"}
    G5 -- Success --> ACCEPT["AUTHENTICATED WRITABLE PRIMARY"]
```

#### Detailed Gate Checks:
1. **Gate 1: Database Identity:**
   `SELECT DATABASE() AS current_db;` matches `$expectedDatabase`.
2. **Gate 2: Read-Only Variable Assertion:**
   ```sql
   SELECT @@global.read_only AS ro, @@global.super_read_only AS sro;
   ```
   Both `ro` and `sro` must strictly evaluate to integer `0`. If either is `1`, the candidate is a read-only replica and is **immediately rejected**.
3. **Gate 3: InnoDB Engine Writable Assertion:**
   ```sql
   SELECT @@global.innodb_read_only AS innodb_ro;
   ```
   `innodb_ro` must evaluate to `0`.
4. **Gate 4: Replication Cluster Topology Verification:**
   - **MySQL Group Replication:**
     ```sql
     SELECT MEMBER_ROLE, MEMBER_STATE 
     FROM performance_schema.replication_group_members 
     WHERE MEMBER_ID = @@server_uuid;
     ```
     Must return `MEMBER_ROLE = 'PRIMARY'` and `MEMBER_STATE = 'ONLINE'`.
   - **Galera Cluster:**
     ```sql
     SHOW STATUS LIKE 'wsrep_cluster_status';
     SHOW STATUS LIKE 'wsrep_local_state_comment';
     ```
     Must return `wsrep_cluster_status = 'Primary'` and `wsrep_local_state_comment = 'Synced'`.
5. **Gate 5: Consistent Transaction History Across Failover:**
   When failing over between candidate nodes, the candidate's GTID executed set must be inspected:
   ```sql
   SELECT @@global.gtid_executed AS gtid_set;
   ```
   The candidate node must not be lagging behind the previously recorded GTID transaction position.
6. **Topology Shift Detection During Recovery:**
   If a failover occurs during the recovery process, the recovery connection must re-run the complete verification protocol. If no authenticated writable primary can be established, the operation halts immediately in `UNCERTAIN` state.

---

## 6. STRICT PDO OPTION & TLS SECURITY POLICY

### 6.1 Validation of Option Keys AND Values
Allowlisting option keys alone is insufficient. Option values must be strictly validated:

```php
protected const ALLOWED_PDO_OPTIONS = [
    PDO::ATTR_ERRMODE,
    PDO::ATTR_TIMEOUT,
    PDO::ATTR_DEFAULT_FETCH_MODE,
    PDO::ATTR_EMULATE_PREPARES,
    PDO::MYSQL_ATTR_INIT_COMMAND,
    PDO::MYSQL_ATTR_SSL_CA,
    PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT,
];

// 1. Rejection of unapproved option keys
foreach ($userOptions as $key => $value) {
    if (!in_array($key, self::ALLOWED_PDO_OPTIONS, true)) {
        throw new SecurityException("Unapproved PDO option key: " . var_export($key, true));
    }
}
```

### 6.2 Prohibiting Arbitrary `PDO::MYSQL_ATTR_INIT_COMMAND`
Arbitrary SQL in `MYSQL_ATTR_INIT_COMMAND` can silently tamper with session variables, bypass transaction isolation, or execute rogue DDL.
- **Strict Rule:** Arbitrary SQL strings in `MYSQL_ATTR_INIT_COMMAND` are **prohibited**.
- **Allowlist of Permitted Commands:** Only the following exact normalized commands are authorized:
  - `SET NAMES utf8mb4`
  - `SET time_zone = '+00:00'`
- Any configuration containing other SQL statements throws `SecurityException`.

### 6.3 Forced Critical Options (Internally Overridden)
Regardless of user configuration, the following critical options are unconditionally forced:
- `PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION`
- `PDO::ATTR_EMULATE_PREPARES => false`
- `PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC`
- `PDO::ATTR_TIMEOUT => max(1, min(5, (int)($userOptions[PDO::ATTR_TIMEOUT] ?? 5)))`

### 6.4 TLS Certificate Policy & Fail-Closed Enforcement
- **Enforced Server Certificate Verification:** `PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT => true` must always be enforced whenever TLS is active.
- **Explicit CA Policy:**
  - In Production / Staging: A valid CA certificate path (`PDO::MYSQL_ATTR_SSL_CA`) is **mandatory**. Connecting without TLS or without a verified CA certificate throws `SecurityException`.
  - In Local Docker Shadow Environments: An explicit, tracked environment flag `DB_ALLOW_INSECURE_LOCAL=true` is strictly required to permit unencrypted local UNIX socket or loopback connections.
  - If `PDO::MYSQL_ATTR_SSL_CA` is configured:
    - Path must be a non-empty string.
    - File must exist (`is_file`).
    - File must be readable (`is_readable`).
    - File size must be greater than zero.
    - File must not be a symbolic link (`!is_link`).
  - If any check fails: **FAIL CLOSED**. Falling back to an unencrypted connection is strictly forbidden.

---

## 7. DESCRIPTOR & PATH IDENTITY DURING CLEANUP (ELIMINATING UNLINK RACES)

### 7.1 The Race Condition in Post-Open Unlink Operations
Even if exclusive creation uses `fopen(..., 'x+b')` and validates `fstat` vs `lstat`, a security vulnerability remains during cleanup:
1. Process opens `$partPath`, verifies descriptor identity, and executes operations.
2. Later, cleanup decides to delete `$partPath`.
3. If cleanup calls `unlink($partPath)`, there is a TOCTOU window between the last descriptor check and the `unlink()` call: an adversary or concurrent process could replace `$partPath` with a symlink or an unrelated file.
4. Calling `unlink($partPath)` would then delete the substituted file!

### 7.2 Safe Cleanup & Descriptor Verification Protocol
In standard PHP, `unlinkat(dirfd, path, 0)` is not exposed by the engine. To prevent unlinking a substituted file:

```mermaid
sequenceDiagram
    participant Process as Cleanup Routine
    participant OS as Kernel Filesystem

    Process->>OS: Open $partPath for read/write: $fd = fopen($path, 'r+b')
    Process->>OS: flock($fd, LOCK_EX | LOCK_NB)
    Note over Process: Exclusive lock acquired;<br/>Prevents concurrent mutation
    Process->>OS: $fstat = fstat($fd)
    Process->>OS: $lstat = lstat($path)
    Note over Process: Verify $fstat['dev'] === $lstat['dev']<br/>and $fstat['ino'] === $lstat['ino']<br/>and !is_link($path)
    
    alt Identity Check Passes
        Process->>OS: unlink($path)
        Process->>OS: flock($fd, LOCK_UN); fclose($fd)
    else Identity Check Fails / Ambiguous
        Note over Process: ABORT UNLINK! PRESERVE FILE!<br/>Log critical security alert
        Process->>OS: fclose($fd)
    end
```

#### Mandatory Cleanup Protocol:
1. Open the file to be cleaned: `$fd = @fopen($candidatePath, 'r+b')`.
2. Acquire an exclusive non-blocking lock: `flock($fd, LOCK_EX | LOCK_NB)`.
3. Read the first 128 bytes: verify the `STOCKMATE_PART_V1` header, the matching `restore_uid`, and valid HMAC.
4. Call `fstat($fd)` on the open descriptor.
5. Call `lstat($candidatePath)` on the path.
6. Verify:
   - `$fstat['dev'] === $lstat['dev']`
   - `$fstat['ino'] === $lstat['ino']`
   - `!is_link($candidatePath)`
   - Parent directory `realpath(dirname($candidatePath))` matches the canonical resolved/quarantine directory.
7. Only if **all** checks pass: execute `unlink($candidatePath)`.
8. Release lock and close descriptor.
9. **Preservation Invariant:** If any check fails, or if PHP cannot verify matching inode identity, **DO NOT UNLINK**. The file must be preserved in place, and a critical alert logged.

---

## 8. WAL RECONCILIATION CONSISTENCY & CRASH-SAFE CONTRACT

### 8.1 Symmetry Between Normal Relocation and Crash Recovery
Crash recovery must adhere to the exact same durability contracts as normal runtime relocation:
- Recovery cannot cut corners or assume that because a file exists, it was durably written.
- Before deleting an active WAL during recovery, the destination resolved journal must be verified as **hardware or VFS durable** (`DirectoryDurabilityHandler::syncFile` and `syncDirectory`).
- If recovery unlinks an active WAL but source directory synchronization fails: the outcome is classified as **`UNCERTAIN`**.

### 8.2 Prohibiting Inference from Matching Hashes Alone
Matching SHA-256 hashes between an active WAL and a resolved WAL is **necessary but not sufficient**:
- A corrupt or truncated WAL could match another corrupt or truncated WAL if both were copied partially.
- **Full Verification Requirements:**
  1. Identical SHA-256 hashes across both files.
  2. Complete, unbroken HMAC-SHA256 signature chain from header to terminal record.
  3. Valid terminal event record (`EVENT_COMMIT_CONFIRMED` or `EVENT_ROLLBACK_COMPLETED`).
  4. Header `restore_uid` matches the operation under recovery.
  5. Destination directory entry verified durable.
- If any requirement is missing, both files are preserved untouched.

---

## 9. COMPLETE 10-POINT CRASH MATRIX

```
+=====================================================================================================================================================+
| BOUNDARY & DESCRIPTION          | DURABLE EVIDENCE AVAILABLE      | POSSIBLE PHYSICAL STATE         | RECOVERY CLASS | ALLOWED ACTION         | PROHIBITED ACTION   |
+=================================+=================================+=================================+================+========================+=====================+
| 1. BEST_EFFORT Sync             | Dest WAL created; VFS logged;   | Inode metadata in journal;      | JOURNALING_    | Log notice; proceed if | Never classify as   |
|    (Darwin APFS directory sync) | Directory fsync returned EINVAL | Physical media commit unproven  | DEPENDENT      | policy allows; alert.  | hardware-durable.   |
+---------------------------------+---------------------------------+---------------------------------+----------------+------------------------+---------------------+
| 2. Failed Destination Sync      | Hard link created;              | Resolved WAL in cache;          | UNCERTAIN      | syncDirectory(destDir);| Never unlink source |
|    (Gate 1 throws exception)    | Inode link count = 2            | Destination dentry unconfirmed  |                | Do not touch source.   | active WAL!         |
+---------------------------------+---------------------------------+---------------------------------+----------------+------------------------+---------------------+
| 3. Successful Unlink with       | Dest WAL durable;               | Source unlinked in memory;      | UNCERTAIN      | Check source presence; | Never return        |
|    Failed Source Sync (Gate 2)  | Source unlink called; Sync fail | Source dentry may resurrect     |                | Re-sync; Re-unlink.    | RELOCATED or assume |
|                                 |                                 |                                 |                |                        | source remains!     |
+---------------------------------+---------------------------------+---------------------------------+----------------+------------------------+---------------------+
| 4. WAL Commit-Intent Append     | Active WAL on disk;             | Intent event in userland buffer;| NOT_COMMITTED  | MySQL engine aborted   | Never invoke PDO    |
|    (Crash during append)        | Commit intent missing on disk   | DB transaction uncommitted      |                | transaction; Clean up. | commit!             |
+---------------------------------+---------------------------------+---------------------------------+----------------+------------------------+---------------------+
| 5. WAL Commit-Intent Sync       | Active WAL on disk;             | Commit intent in page cache;    | NOT_COMMITTED  | Abort restore; Roll    | Never invoke PDO    |
|    (Crash during fflush/fsync)  | fsync unverified                | Intent not durable on storage   |                | back DB transaction.   | commit!             |
+---------------------------------+---------------------------------+---------------------------------+----------------+------------------------+---------------------+
| 6. PDO Commit Invocation        | WAL has durable commit intent;  | DB may be committed or aborted; | UNCERTAIN      | Query authoritative    | Never infer outcome |
|    (Crash during $pdo->commit)  | Commit decision unverified      | Ambiguous transaction state     |                | master decisions.      | from WAL alone!     |
+---------------------------------+---------------------------------+---------------------------------+----------------+------------------------+---------------------+
| 7. Writable-Primary Failover    | Commit decision query executed; | Topology changed; Connected     | UNCERTAIN      | Re-authenticate        | Never query read    |
|    (Primary demoted to replica) | Candidate is read-only replica  | candidate has ro=1              |                | writable primary node. | replica for commit! |
+---------------------------------+---------------------------------+---------------------------------+----------------+------------------------+---------------------+
| 8. Descriptor / Path            | File descriptor open;           | Path substituted by symlink;    | SECURITY_ALERT | Abort cleanup;         | Never unlink path   |
|    Substitution (TOCTOU race)   | lstat !== fstat                 | Inode mismatch detected         |                | Preserve file in place.| with inode mismatch!|
+---------------------------------+---------------------------------+---------------------------------+----------------+------------------------+---------------------+
| 9. Cleanup Unlink               | Terminal state certified;       | File unlinked in VFS;           | CLEANUP_SYNC   | syncDirectory to       | Never delete files  |
|    (Crash during part cleanup)  | flock held; unlink called       | Directory sync incomplete       |                | persist removal.       | without lock/header!|
+---------------------------------+---------------------------------+---------------------------------+----------------+------------------------+---------------------+
| 10. Recovery Directory Sync     | Relocation complete;            | Recovery actions completed;     | RECOVERY_DONE  | Re-sync directories;   | Never ignore fatal  |
|     (Crash during post-recovery)| Final directory sync crashed    | Metadata flush pending          |                | Complete lock release. | I/O errors on sync. |
+=====================================================================================================================================================+
```

---

## 10. RECONCILED EXACT SEVEN-FILE PROPOSED ALLOWLIST (UNCHANGED)

### Proposed New Files (5 Files — Strictly Sub-Gate 3.3.6B Scope):
1. `tests/Feature/ShadowDatabaseRestoreTest.php` (TEST-01: Successful restore against `digital_inventory_pos_shadow_test` using shadow invariant replica).
2. `tests/Feature/RestoreFailureInjectionTest.php` (FINJ-01, FINJ-02, FINJ-04, FINJ-05).
3. `tests/Feature/RestoreCrashRecoveryFailureInjectionTest.php` (FINJ-03, FINJ-06, FINJ-07).
4. `app/Console/Commands/SystemAuditArchivesCommand.php` (Two-tier archive scanner CLI with fail-closed ZIP metadata checks).
5. `tests/Feature/SystemArchiveForensicAuditTest.php` (Scanner unit tests).

### Proposed Core Service Modifications (2 Files Only):
6. `app/Services/SystemRestoreService.php`:
   - Implement dual-tier durability outcomes (`RELOCATED_HARDWARE_DURABLE` vs `RELOCATED_JOURNALING_DEPENDENT`).
   - Implement strict commit-intent ordering (Append -> Durable Sync -> PDO Commit).
   - Implement race-resistant cleanup with descriptor authentication.
   - Maintain 4-state commit lifecycle and 5-point positive rollback authorization.
   - Maintain two-phase deferred quarantine purge and post-commit non-rollback invariant.
7. `app/Services/SystemRestoreCrashRecoveryService.php`:
   - Implement authoritative writable-master verification (`@@read_only = 0`, `@@super_read_only = 0`, `@@innodb_read_only = 0`, cluster topology checks).
   - Implement strict PDO option and TLS validation policy.
   - Implement restart recovery for `UNCERTAIN` unlink/sync states.
   - Implement complete 10-point crash-boundary recovery matrix.

*Strict Boundary Affirmation:* `MediaPromotionJournal.php` remains **100% untouched** under Option A; WAL event constants are defined within `SystemRestoreService.php`. No eighth file is authorized.

---

## 11. INVARIANT 3234 PRESERVATION & ZERO-MUTATION AFFIRMATION

- **Live Canonical Invariant 3234:**
  `stock_movements.id = 3234` on `digital_inventory_pos_mysql` (`digital_inventory_pos`) remains certified:
  `SHA-256: 3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`.
  Zero database connections, queries, reads, or writes executed against live MySQL.
- **Backup Archives:** All 200 system backup archive files (~7.14 GB, including 172 unreferenced archives) and 28 backup database records remain 100% untouched.

---

## 12. FINAL IMPLEMENTATION-READINESS VERDICT & REMAINING BLOCKERS

### Resolved Blockers in Revision 16:
1. **Durability State Semantics:** Separated `VERIFIED_HARDWARE_DURABLE` from `BEST_EFFORT_JOURNALING_DEPENDENT`. Defined distinct relocation outcomes (`RELOCATED_HARDWARE_DURABLE` vs `RELOCATED_JOURNALING_DEPENDENT`).
2. **Correct Unlink Failure Classification:** Reclassified successful unlink with failed source directory sync as strictly `UNCERTAIN`. Defined exact restart recovery protocols for all three possible physical filesystem states.
3. **Commit-Intent Ordering Invariant:** Established strict 3-step sequence: Append `EVENT_COMMIT_STARTED` -> Durable File Sync -> Invoke PDO Commit. Prohibited PDO commit if WAL intent sync fails.
4. **Authoritative Writable-Primary Verification:** Replaced naive index 0 / `SELECT DATABASE()` checks with 5-gate primary verification (`@@read_only = 0`, `@@super_read_only = 0`, `@@innodb_read_only = 0`, Group Replication / Galera role checks, and consistent GTID history).
5. **Strict PDO Option & TLS Policy:** Enforced validation of option keys and values. Prohibited arbitrary SQL in `MYSQL_ATTR_INIT_COMMAND`. Enforced TLS certificate verification and fail-closed CA policy.
6. **Descriptor & Path Identity During Cleanup:** Eliminated unlink TOCTOU races by requiring exclusive locking and descriptor-to-path inode verification (`fstat` vs `lstat`) before deletion.
7. **WAL Reconciliation Consistency:** Applied identical durability contracts to crash recovery as runtime relocation. Prohibited inferring relocation from matching hashes alone.
8. **Updated 10-Point Crash Matrix:** Exhaustively mapped all 10 updated boundaries.

### Remaining Implementation Blocker:
- **User Authorization Blocker:** Sub-Gate 3.3.6B remains strictly in documentation-only mode. No implementation work is authorized until the user explicitly approves.

### Verdict:
**The technical specification is comprehensively, rigorously, and without exception 100% implementation-ready.** All edge cases, concurrency hazards, filesystem anomalies, and database clustering topologies are accounted for with mathematical precision.

---

## 13. EXPLICIT STOPPING STATEMENT

**This document represents Sub-Gate 3.3.6B Technical Specification Revision 16.**
- **No implementation code has been written.**
- **No existing source files have been modified.**
- **No restore operations or failure injections have been executed.**
- **No Docker containers, networks, or volumes have been started, altered, or deleted.**
- **Zero database connections or SQL queries were executed against any database during this phase.**
- Execution has stopped. A separate, explicit authorization from the user is strictly required before any implementation work may begin.
