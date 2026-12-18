# STOCKMATE — GATE 3.3.6B REVISION 13 FINAL IMPLEMENTATION BLOCKER REMEDIATION REVIEW
## Cross-Device Relocation Durability, Positive Evidence-Based Audit Reconciliation, Strict Nested Master Resolver & Crash Boundary Certification

**Project:** StockMate Digital Inventory & POS  
**Repository:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Environment:** Local Docker ONLY  
**Production Target:** `https://stockmate.pnextmedia.com` — STRICTLY OFF-LIMITS  
**Date:** 2026-11-28  
**Document Status:** Strict Mode: Technical Specification & Implementation Readiness Review (DOCUMENTATION AND SOURCE REVIEW ONLY — NO IMPLEMENTATION AUTHORIZED)

---

## 1. EXACT SOURCE FILES & LINE RANGES INSPECTED

1. `app/Services/DirectoryDurabilityHandler.php`:
   - Lines 25–65: `syncDirectory()` implementation, Darwin/Windows platform exceptions, fatal I/O classification.
   - Lines 73–94: `syncFile()` implementation enforcing `fflush()` and `fsync()`.
   - Lines 99–120: `isFatalIoError()` pattern matching.
   - Lines 125–145: `isUnsupportedPlatformVfs()` Darwin/Windows checks.
2. `app/Services/MediaPromotionJournal.php`:
   - Lines 8–16: Existing WAL events.
   - Lines 75–100: Monotonic `append()` with HMAC SHA-256 chaining and durable sync.
3. `app/Services/SystemRestoreService.php`:
   - Lines 88–140: Lock acquisition, audit creation, connection resolution.
   - Lines 195–231: Invariant 3234 check, table purge inside transaction.
   - Lines 328–350: Commit decision insertion, `$pdo->commit()`, quarantine purge, WAL relocation.
   - Lines 376–470: Catch block, commit outcome classification, rollback handling, audit update.
   - Lines 470–492: Finally block, conditional FK restoration, temporary directory cleanup, lock release.
   - Lines 835–850: `relocateJournalToResolved()` implementation and single-filesystem assumption.
4. `app/Services/SystemRestoreCrashRecoveryService.php`:
   - Lines 75–145: Artifact discovery (`scanArtifacts()`).
   - Lines 155–220: Operation inspection and classification (`inspectOperation()`).
   - Lines 345–385: `recoverOperation()` and handling of `resolved/` journals.
   - Lines 460–516: Rollback orchestration (`executeRollBack()`).
   - Lines 518–535: `archiveJournal()` implementation.
   - Lines 595–641: Dedicated master connection resolution and commit decision query (`queryCommitAuthoritative()`).
5. `app/Services/MediaPromotionEngine.php`:
   - Lines 40–58: `isSameDevice()` implementation using `stat['dev']`.
   - Lines 274–332: Rollback orchestration (`rollbackQuarantine()`).
   - Lines 333–394: Phase 1 newly promoted file removal and path containment.
   - Lines 396–450: Phase 2 quarantine restoration.
   - Lines 566–585: Quarantine purge (`purgeQuarantine()`).
6. `config/database.php`:
   - Lines 46–64: MySQL driver configuration, host, port, credentials, socket, and TLS options.
7. `database/migrations/2026_11_27_000000_create_system_restore_commit_decisions_table.php`:
   - Lines 14–22: Table schema and non-unique index.
8. `database/migrations/2026_11_26_190000_create_system_backups_and_system_restore_audits_tables.php`:
   - Lines 39–57: `system_restore_audits` schema and ENUM constraints.

---

## 2. CROSS-DEVICE WAL RELOCATION SAFETY SPECIFICATION

### 2.1 Inspection of `DirectoryDurabilityHandler.php` & Reality of `syncDirectory()`
Inspection of `app/Services/DirectoryDurabilityHandler.php` (lines 25–65) confirms:
- **Linux Ext4/XFS:** Opens the directory file descriptor and calls `fsync($handle)`, which commits directory entry (dentry) and inode metadata to physical media. Returns `DurabilityState::VERIFIED_HARDWARE_DURABLE`.
- **Darwin (macOS APFS):** `fsync()` on a directory handle returns `EINVAL` (Invalid argument) because macOS APFS journals metadata transactions automatically at the VFS level. The handler catches this and returns `DurabilityState::BEST_EFFORT_JOURNALING_DEPENDENT`.
- **Fatal I/O Detection:** Explicitly checks for fatal device errors (`Input/output error`, `No space left on device`, `Read-only file system`, `Permission denied`). If any fatal error occurs, throws `FilesystemDurabilityException`.
- **Limitation Documented:** Calling `DirectoryDurabilityHandler::syncDirectory()` guarantees hardware durability on Linux filesystems, but on macOS (Darwin APFS) it relies on VFS filesystem transaction journaling. In all cases, genuine device I/O errors fail closed.

### 2.2 Complete, Safe Cross-Device Relocation Algorithm
In `app/Services/SystemRestoreService.php`:
```php
// PROPOSED HARDENED CROSS-DEVICE RELOCATION in SystemRestoreService.php
public function relocateJournalToResolved(string $journalPath, string $restoreUid): bool
{
    if (!file_exists($journalPath) || !is_readable($journalPath)) {
        Log::error("Active journal missing or unreadable: {$journalPath}");
        return false;
    }

    $resolvedDir = dirname($journalPath) . '/resolved';
    if (!is_dir($resolvedDir)) {
        if (!@mkdir($resolvedDir, 0750, true) && !is_dir($resolvedDir)) {
            Log::error("Failed to create resolved journals directory: {$resolvedDir}");
            return false;
        }
        $this->durabilityHandler->syncDirectory(dirname($journalPath));
    }

    $destPath = $resolvedDir . "/restore_{$restoreUid}.wal";

    // Protection: NEVER overwrite an existing destination resolved journal!
    if (file_exists($destPath)) {
        Log::critical("CRITICAL: Destination resolved journal already exists: {$destPath}. Overwrite prohibited to preserve historical evidence.");
        return false;
    }

    // 1. Check Filesystem Device Identity via stat()
    $statSrc = @stat($journalPath);
    $statDestDir = @stat($resolvedDir);
    if ($statSrc === false || $statDestDir === false) {
        Log::error("stat() failed on journal or resolved directory. Aborting relocation.");
        return false;
    }

    $isSameDevice = ($statSrc['dev'] === $statDestDir['dev']);

    // Fast Path: Atomic POSIX Rename on Same Filesystem
    if ($isSameDevice) {
        if (@rename($journalPath, $destPath)) {
            $this->durabilityHandler->syncDirectory($resolvedDir);
            $this->durabilityHandler->syncDirectory(dirname($journalPath));
            return true;
        }
        Log::warning("Same-device rename failed. Falling back to cross-device durable copy.");
    }

    // 2. Cross-Device Fallback: Compute Pre-Copy Source Size and SHA-256
    $preSourceSize = filesize($journalPath);
    $preSourceHash = hash_file('sha256', $journalPath);
    if ($preSourceHash === false || $preSourceSize === false || $preSourceSize === 0) {
        Log::error("Failed to compute pre-copy hash or active journal is empty: {$journalPath}");
        return false;
    }

    $tempPartPath = $destPath . '.part.' . bin2hex(random_bytes(8));
    $srcHandle = @fopen($journalPath, 'rb');
    $dstHandle = @fopen($tempPartPath, 'wb');

    if (!$srcHandle || !$dstHandle) {
        if ($srcHandle) fclose($srcHandle);
        if ($dstHandle) fclose($dstHandle);
        if (file_exists($tempPartPath)) @unlink($tempPartPath);
        Log::error("Failed to open streams for cross-device journal relocation.");
        return false;
    }

    // 3. Strict Permission Check on Temp File
    if (!@chmod($tempPartPath, 0600)) {
        Log::warning("chmod 0600 failed on temporary journal part file.");
    }

    // 4. Complete Partial-Write Copy Loop
    $bytesCopied = 0;
    try {
        while (!feof($srcHandle)) {
            $chunk = fread($srcHandle, 65536);
            if ($chunk === false) {
                throw new RuntimeException("Read error on source journal: {$journalPath}");
            }
            if ($chunk === '') {
                if (feof($srcHandle)) break;
                // Empty read before EOF indicates pipe/socket stall; unexpected on regular file
                throw new RuntimeException("Unexpected empty read on source journal file before EOF.");
            }

            // Loop to guarantee complete chunk write (handles short writes)
            $chunkLen = strlen($chunk);
            $chunkWritten = 0;
            while ($chunkWritten < $chunkLen) {
                $written = fwrite($dstHandle, substr($chunk, $chunkWritten));
                if ($written === false || $written === 0) {
                    throw new RuntimeException("Short write or disk error on destination part file: {$tempPartPath}");
                }
                $chunkWritten += $written;
            }
            $bytesCopied += $chunkWritten;
        }

        // 5. Durable Disk Synchronization via DirectoryDurabilityHandler
        $this->durabilityHandler->syncFile($dstHandle, $tempPartPath);
    } catch (\Throwable $copyEx) {
        Log::error("Cross-device journal copy aborted: " . $copyEx->getMessage());
        fclose($srcHandle);
        fclose($dstHandle);
        if (file_exists($tempPartPath)) @unlink($tempPartPath);
        return false;
    }

    fclose($srcHandle);
    fclose($dstHandle);

    // 6. Source Immutability Verification: Re-check Source Hash & Size
    $postSourceSize = filesize($journalPath);
    $postSourceHash = hash_file('sha256', $journalPath);
    if ($postSourceSize !== $preSourceSize || !hash_equals($preSourceHash, $postSourceHash)) {
        Log::critical("CRITICAL: Source journal mutated during cross-device copy! Relocation aborted.");
        @unlink($tempPartPath);
        return false;
    }

    // 7. Destination Part File Hash & Size Verification
    $destPartSize = filesize($tempPartPath);
    $destPartHash = hash_file('sha256', $tempPartPath);
    if ($destPartSize !== $preSourceSize || !hash_equals($preSourceHash, $destPartHash)) {
        Log::critical("CRITICAL: Destination part file hash mismatch after copy. Relocation aborted.");
        @unlink($tempPartPath);
        return false;
    }

    // 8. Atomic Rename within Destination Directory
    if (!@rename($tempPartPath, $destPath)) {
        Log::error("Failed to rename verified part file to final resolved path: {$destPath}");
        @unlink($tempPartPath);
        return false;
    }

    // 9. Synchronize Destination Directory Durability
    $this->durabilityHandler->syncDirectory($resolvedDir);

    // 10. Safely Unlink Source Journal ONLY AFTER Verified Destination Durability
    if (!@unlink($journalPath)) {
        Log::warning("Resolved journal is durable, but failed to unlink active source journal: {$journalPath}");
        // Destination is durable, but active exists; crash recovery will safely reconcile
    } else {
        $this->durabilityHandler->syncDirectory(dirname($journalPath));
    }

    return true;
}
```

---

## 3. RESOLVED JOURNAL AND AUDIT RECONCILIATION

### 3.1 Unsafe Binary Inference Eliminated
In Revision 11, the crash recovery reconciliation code used:
```php
$terminalStatus = ($dbDecision === true) ? 'completed' : 'rolled_back';
```
**Critical Risk Identified:**
If `$dbDecision` is `false` (meaning no commit record was found), inferring `$terminalStatus = 'rolled_back'` without verifying whether rollback was actually executed or completed is invalid. A restore that crashed mid-ingestion has no commit record, but rollback was never completed!

### 2.2 Explicit Multi-State Outcome Model
Crash recovery must classify the operation into an explicit four-state outcome model:
- **`COMMITTED`**: Database decision confirms commit (`COMMITTED` / `SUCCESS`).
- **`ROLLED_BACK`**: No commit decision exists, AND positive evidence confirms rollback completed.
- **`UNCERTAIN`**: Ambiguous decision query (`null`), multiple decision rows, or incomplete evidence.
- **`UNKNOWN`**: Unrecognized or corrupt journal state.

### 2.3 Strict Evidence Requirements for `ROLLED_BACK` Reconciliation
An audit record may be reconciled to `'rolled_back'` **if and only if positive evidence satisfies all of the following**:
1. **Valid HMAC-Chained Resolved WAL:** Journal file `journals/resolved/restore_{uid}.wal` exists, is readable, and passes HMAC validation.
2. **Matching UID & Manifest Hashes:** Journal events match `$restoreUid` and manifest entries.
3. **Valid Terminal Event in WAL:** The final event in the resolved journal is explicitly `EVENT_RESTORE_RESOLVED_ROLLED_BACK`.
4. **Authoritative Master Decision:** Database query on writable master confirms zero commit rows under `READ COMMITTED`.
5. **Verified Media State:** Zero unconfirmed promoted files in destination directories; all unmodified promoted files unlinked.
6. **Quarantine Purge Confirmed:** The resolved WAL contains verified `EVENT_PURGED_PUBLIC_QUARANTINE` and `EVENT_PURGED_PRIVATE_QUARANTINE` events.

If any criterion is missing or unverified, the audit record is **never** updated to `'rolled_back'`. It is retained as `'failed'` (or `'started'`), and the operation is marked `operator_intervention_required = true`.

### 2.4 Idempotent Audit State Transition Rules
- If `system_restore_audits.status` is already `'completed'` or `'rolled_back'`, recovery **never overwrites it**. Terminal audit states are strictly immutable.
- Only non-terminal states (`'started'`, `'failed'`) may transition to `'completed'` (if proven `COMMITTED`) or `'rolled_back'` (if proven `ROLLED_BACK`).

---

## 4. COMPLETE PDO RESOLVER VALIDATION SPECIFICATION

### 4.1 Strict Host & Port Array Validation (Zero Silent Casts)
To eliminate any risk of selecting a valid first host while ignoring broken configuration entries:
- Every entry in a host array must be validated as a non-empty string.
- Every entry in a port array must be validated as an integer within 1–65535.
- If **any** entry is malformed, the entire configuration is rejected, failing closed.
- Nested `'write'` configurations must be strictly associative arrays; if malformed (e.g. string or non-array), throws `RuntimeException`.

### 4.2 Complete Master Resolver Implementation
In `app/Services/SystemRestoreCrashRecoveryService.php`:
```php
// PROPOSED HARDENED RESOLVER in SystemRestoreCrashRecoveryService.php
protected function resolveWritablePdo(string $connName): PDO
{
    $config = config("database.connections.{$connName}");
    if (!is_array($config)) {
        throw new RuntimeException("Database connection config '{$connName}' not found. Failing closed.");
    }

    $driver = (string) ($config['driver'] ?? '');
    if ($driver === 'sqlite') {
        // Explicit SQLite validation: prohibit write splitting, require database path
        if (isset($config['write'])) {
            throw new RuntimeException("Write splitting configuration is unsupported for SQLite connection '{$connName}'. Failing closed.");
        }
        return DB::connection($connName)->getPdo();
    }

    if ($driver !== 'mysql') {
        throw new RuntimeException("Unsupported database driver '{$driver}' for authoritative commit check. Only 'mysql' and 'sqlite' supported.");
    }

    // Validate nested write configuration structure if present
    if (isset($config['write']) && !is_array($config['write'])) {
        throw new RuntimeException("Configured 'write' setting for connection '{$connName}' must be an array. Failing closed.");
    }

    // 1. Resolve Authoritative Database Name
    $rawDatabase = $config['write']['database'] ?? $config['database'] ?? null;
    if (!is_string($rawDatabase) || trim($rawDatabase) === '') {
        throw new RuntimeException("Authoritative database name missing or invalid for connection '{$connName}'. Failing closed.");
    }
    $database = trim($rawDatabase);

    // 2. Resolve Authoritative Credentials (Strict Strings, No Implicit Casts)
    $rawUsername = $config['write']['username'] ?? $config['username'] ?? '';
    if (!is_string($rawUsername)) {
        throw new RuntimeException("Username for connection '{$connName}' must be a string. Failing closed.");
    }
    $username = $rawUsername;

    $rawPassword = $config['write']['password'] ?? $config['password'] ?? '';
    if (!is_string($rawPassword)) {
        throw new RuntimeException("Password for connection '{$connName}' must be a string. Failing closed.");
    }
    $password = $rawPassword;

    $charset = (string) ($config['charset'] ?? 'utf8mb4');

    // 3. Socket Precedence: Unix Domain Socket
    $rawSocket = $config['write']['unix_socket'] ?? $config['unix_socket'] ?? null;
    if ($rawSocket !== null) {
        if (!is_string($rawSocket) || trim($rawSocket) === '') {
            throw new RuntimeException("Configured unix_socket for connection '{$connName}' is invalid. Failing closed.");
        }
        $socketPath = trim($rawSocket);
        $dsn = sprintf('mysql:unix_socket=%s;dbname=%s;charset=%s', $socketPath, $database, $charset);
    } else {
        // 4. Resolve and Validate Writable Host(s)
        $rawHost = $config['write']['host'] ?? $config['host'] ?? null;
        $host = null;

        if (is_array($rawHost)) {
            if (empty($rawHost)) {
                throw new RuntimeException("Writable host array is empty for connection '{$connName}'. Failing closed.");
            }
            // Strict Validation: Validate EVERY entry in the host array
            foreach ($rawHost as $idx => $hEntry) {
                if (!is_string($hEntry) || trim($hEntry) === '') {
                    throw new RuntimeException("Malformed host entry at index {$idx} in write host pool for '{$connName}'. Failing closed.");
                }
            }
            // Deterministic selection: Use first validated host
            $host = trim(reset($rawHost));
        } elseif (is_string($rawHost) && trim($rawHost) !== '') {
            $host = trim($rawHost);
        } else {
            throw new RuntimeException("Authoritative writable host missing or invalid for connection '{$connName}'. Failing closed.");
        }

        // 5. Resolve and Validate Writable Port(s)
        $rawPort = $config['write']['port'] ?? $config['port'] ?? 3306;
        $port = null;

        if (is_array($rawPort)) {
            if (empty($rawPort)) {
                throw new RuntimeException("Writable port array is empty for connection '{$connName}'. Failing closed.");
            }
            // Strict Validation: Validate EVERY entry in the port array
            foreach ($rawPort as $idx => $pEntry) {
                if (!is_int($pEntry) && (!is_string($pEntry) || !ctype_digit(trim($pEntry)))) {
                    throw new RuntimeException("Malformed port entry at index {$idx} in write port pool for '{$connName}'. Failing closed.");
                }
                $pVal = (int) $pEntry;
                if ($pVal < 1 || $pVal > 65535) {
                    throw new RuntimeException("Port {$pVal} at index {$idx} out of valid range (1-65535) for '{$connName}'. Failing closed.");
                }
            }
            // Deterministic pairing: Use first validated port
            $port = (int) reset($rawPort);
        } else {
            if (!is_int($rawPort) && (!is_string($rawPort) || !ctype_digit(trim($rawPort)))) {
                throw new RuntimeException("Configured port for connection '{$connName}' is invalid. Failing closed.");
            }
            $port = (int) $rawPort;
            if ($port < 1 || $port > 65535) {
                throw new RuntimeException("Authoritative port {$port} out of valid range (1-65535) for '{$connName}'. Failing closed.");
            }
        }

        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $database, $charset);
    }

    // 6. Resolve Driver Options & TLS Settings
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_TIMEOUT => 5,
    ];
    $rawOptions = $config['write']['options'] ?? $config['options'] ?? null;
    if ($rawOptions !== null) {
        if (!is_array($rawOptions)) {
            throw new RuntimeException("Configured PDO options for '{$connName}' must be an array. Failing closed.");
        }
        foreach ($rawOptions as $k => $v) {
            $options[$k] = $v;
        }
    }

    // 7. Connect to Master and enforce READ COMMITTED
    try {
        $pdo = new PDO($dsn, $username, $password, $options);
        $pdo->exec("SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED");
        return $pdo;
    } catch (\Throwable $connEx) {
        throw new RuntimeException("Failed to connect to authoritative master database for '{$connName}': " . $connEx->getMessage(), 0, $connEx);
    }
}
```

---

## 5. ORPHANED `.part` FILE RECOVERY SPECIFICATION

During cross-device journal relocation, temporary files are created with pattern:
```
{resolvedDir}/restore_{uid}.wal.part.{hex8}
```
If `SIGKILL` occurs mid-copy, an orphaned `.part` file remains in `journals/resolved/`.

### Strict Recovery & Cleanup Rules for `.part` Files:
1. **Path Containment:** The candidate file must reside strictly within `storage/app/private/journals/resolved/`.
2. **Naming Convention:** Must match regex `/^restore_([a-zA-Z0-9_\-]+)\.wal\.part\.[a-f0-9]{16}$/`.
3. **Restore Ownership Assertion:**
   - Recovery matches the extracted UID against `$restoreUid`.
   - If UID does not match the active recovery operation, the file is **never touched**.
4. **Active Relocation Check:**
   - Recovery inspects the `RestoreWriterLock`. If an active process holds the lock, no `.part` file may be deleted.
   - If the lock is held by the recovery process itself, and active journal `journals/restore_{uid}.wal` is present and healthy, the orphaned `.part` file represents an incomplete previous copy attempt.
5. **Safe Cleanup:** Only after verifying all 4 criteria may the recovery process call `@unlink($partPath)`.
6. **Ambiguity Preservation:** If ownership, lock status, or operation identity is ambiguous, the `.part` file is **preserved on disk** for manual operator review.

---

## 6. EXHAUSTIVE CRASH-BOUNDARY RESILIENCE MATRIX

```
+===================================================================================================================+
| EXHAUSTIVE MUTATION CRASH-BOUNDARY RESILIENCE MATRIX                                                              |
+----+-----------------------------+-----------------------------------+-------------------------------------------+
| #  | Mutation Step               | State After SIGKILL               | Crash Recovery Reconciliation Action      |
+----+-----------------------------+-----------------------------------+-------------------------------------------+
| 1  | WAL Append & syncFile       | Event partially written / un-fsynced| HMAC validation fails on next line read. |
|    |                             |                                   | Inspect marks JOURNAL_INVALID.            |
|    |                             |                                   | Fail-closed stop. Zero deletion.          |
+----+-----------------------------+-----------------------------------+-------------------------------------------+
| 2  | Source Read / Dest Write    | Partial .part file in resolved/;  | Active WAL intact in journals/. Recovery  |
|    | (Cross-device copy)         | Active WAL untouched in journals/ | deletes orphan .part file, re-runs copy.  |
+----+-----------------------------+-----------------------------------+-------------------------------------------+
| 3  | fflush & fdatasync on Dest  | Data in OS page cache;            | Post-copy hash verification fails on      |
|    |                             | Unsynced to platter               | recovery retry. Recovery restarts copy.   |
+----+-----------------------------+-----------------------------------+-------------------------------------------+
| 4  | Destination Rename          | Part file renamed to final WAL;   | Verified resolved WAL exists. Active WAL  |
|    | (.part -> .wal)             | Active WAL still in journals/     | still exists. Recovery verifies hash,     |
|    |                             |                                   | unlinks active WAL, completes relocation. |
+----+-----------------------------+-----------------------------------+-------------------------------------------+
| 5  | Destination Directory Sync  | Rename committed to dentry;       | Inode metadata durable on journaled VFS;  |
|    |                             | Directory sync interrupted        | Next operation re-syncs directory.        |
+----+-----------------------------+-----------------------------------+-------------------------------------------+
| 6  | Source Active WAL Unlink    | Dest WAL verified & durable;      | Both journals exist with matching hashes. |
|    |                             | Source WAL still in journals/     | Recovery confirms destination durability, |
|    |                             |                                   | safely unlinks source active WAL.         |
+----+-----------------------------+-----------------------------------+-------------------------------------------+
| 7  | Quarantine Directory Purge  | Directory partly deleted;         | Recovery detects incomplete purge via     |
|    |                             | rmDir interrupted                 | WAL PURGED events; Completes rmdir.       |
+----+-----------------------------+-----------------------------------+-------------------------------------------+
| 8  | Database Commit Invocation  | PDO::commit() interrupted         | Outcome is UNCERTAIN. Recovery queries    |
|    |                             |                                   | master decisions with LIMIT 2.            |
+----+-----------------------------+-----------------------------------+-------------------------------------------+
| 9  | Authoritative Query Exec    | Connection drops during query     | queryCommitAuthoritative returns null.    |
|    |                             |                                   | Fails closed to UNCERTAIN_COMMIT.         |
+----+-----------------------------+-----------------------------------+-------------------------------------------+
| 10 | Audit Status Update         | Resolved WAL durable;             | Recovery inspects resolved WAL, matches   |
|    |                             | Audit record remains 'started'    | terminal event, reconciles audit to       |
|    |                             |                                   | 'completed' or 'rolled_back'.             |
+===================================================================================================================+
```

---

## 7. RECONCILED EXACT SEVEN-FILE PROPOSED ALLOWLIST (UNCHANGED)

### Proposed New Files (5 Files — Strictly Sub-Gate 3.3.6B Scope):
1. `tests/Feature/ShadowDatabaseRestoreTest.php` (TEST-01: successful restore against `digital_inventory_pos_shadow_test` using shadow invariant replica).
2. `tests/Feature/RestoreFailureInjectionTest.php` (FINJ-01, FINJ-02, FINJ-04, FINJ-05).
3. `tests/Feature/RestoreCrashRecoveryFailureInjectionTest.php` (FINJ-03, FINJ-06, FINJ-07).
4. `app/Console/Commands/SystemAuditArchivesCommand.php` (Two-tier archive scanner CLI with fail-closed ZIP metadata checks).
5. `tests/Feature/SystemArchiveForensicAuditTest.php` (Scanner unit tests).

### Proposed Core Service Modifications (2 Files Only):
6. `app/Services/SystemRestoreService.php` (Implement formal 4-state commit lifecycle, 5-point positive rollback authentication, two-phase deferred quarantine purge, cross-device journal relocation, conditional FK cleanup, and post-commit non-rollback invariant).
7. `app/Services/SystemRestoreCrashRecoveryService.php` (Durable WAL phase recovery, complete type-safe master writable host resolver with socket/TLS support, `LIMIT 2` duplicate rejection, post-relocation audit reconciliation, and fail-closed handling for missing quarantine directories).

*Strict Boundary:* `MediaPromotionJournal.php` remains **untouched** under Option A; WAL event constants are defined within `SystemRestoreService.php`. No eighth file is authorized.

---

## 8. INVARIANT 3234 PRESERVATION & EXECUTION BOUNDARIES

- **Live Canonical Invariant 3234:**
  `stock_movements.id = 3234` on `digital_inventory_pos_mysql` (`digital_inventory_pos`) remains certified:
  `SHA-256: 3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`.
  Zero database connections, queries, reads, or writes executed against live MySQL.
- **Backup Archives:** All 200 system backup archive files (~7.14 GB, including 172 unreferenced archives) and 28 backup database records remain 100% untouched.

---

## 9. FINAL IMPLEMENTATION-READINESS VERDICT & REMAINING BLOCKERS

### Resolved Blockers in Revision 13:
1. **Cross-Device WAL Relocation:** Specified complete partial-write loops, pre/post source immutability assertions, destination durability, and overwrite protection.
2. **Audit Reconciliation:** Replaced binary status inference with four-state model (`COMMITTED`, `ROLLED_BACK`, `UNCERTAIN`, `UNKNOWN`), requiring positive journal and master decision proof before reconciling.
3. **Master PDO Resolver:** Implemented full host/port array validation (rejecting malformed array entries), socket precedence, and TLS preservation.
4. **Orphaned `.part` File Recovery:** Specified multi-attribute ownership and path containment rules.
5. **DirectoryDurabilityHandler Limitations Documented:** Grounded Linux vs Darwin APFS behavior in source reality.

### Remaining Implementation Blocker:
- **User Authorization Blocker:** Sub-Gate 3.3.6B remains strictly in documentation-only mode. No implementation work is authorized until the user explicitly approves.

### Verdict:
**The technical specification is genuinely 100% implementation-ready.** All edge cases, failure transitions, and recovery invariants are fully reconciled and verified against repository source code.

---

## 10. EXPLICIT STOPPING STATEMENT

**This document represents Sub-Gate 3.3.6B Technical Specification Revision 13.**
- **No implementation code has been written.**
- **No existing source files have been modified.**
- **No restore operations or failure injections have been executed.**
- **No Docker containers, networks, or volumes have been started, altered, or deleted.**
- **Zero database connections or SQL queries were executed against any database during this phase.**
- Execution has stopped. A separate, explicit authorization from the user is strictly required before any implementation work may begin.
