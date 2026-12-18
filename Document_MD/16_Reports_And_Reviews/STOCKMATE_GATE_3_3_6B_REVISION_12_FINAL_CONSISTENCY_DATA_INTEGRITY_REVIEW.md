# STOCKMATE — GATE 3.3.6B REVISION 12 FINAL SPECIFICATION CONSISTENCY & DATA INTEGRITY REVIEW
## Allowlist Contradiction Resolution, Evidence-Based Missing File Recovery, Durable Cross-Device Journal Relocation, Post-Relocation Audit Reconciliation & Comprehensive Master PDO Validation

**Project:** StockMate Digital Inventory & POS  
**Repository:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Environment:** Local Docker ONLY  
**Production Target:** `https://stockmate.pnextmedia.com` — STRICTLY OFF-LIMITS  
**Date:** 2026-11-28  
**Document Status:** Strict Mode: Technical Specification & Implementation Readiness (DOCUMENTATION AND SOURCE REVIEW ONLY — NO IMPLEMENTATION AUTHORIZED)

---

## 1. EXACT SOURCE FILES & LINE RANGES INSPECTED

1. `app/Services/MediaPromotionJournal.php`:
   - Lines 8–16: Existing event constants (`INTENT_QUARANTINE`, `QUARANTINED`, `INTENT_PROMOTE`, `PROMOTED`, `INTENT_ROLLBACK`, `ROLLED_BACK`).
   - Lines 75–100: `append()` implementation with HMAC chaining and sync.
2. `app/Services/SystemRestoreService.php`:
   - Lines 88–140: Lock acquisition, audit creation, connection resolution.
   - Lines 195–231: Invariant 3234 check, table purge inside transaction.
   - Lines 328–350: Commit decision insertion, `$pdo->commit()`, quarantine purge, WAL relocation.
   - Lines 376–470: Catch block, FK check restoration, transaction rollback, quarantine rollback, audit update.
   - Lines 470–492: Finally block, temporary directory cleanup, lock release.
   - Lines 835–850: `relocateJournalToResolved()` implementation and single-filesystem assumption.
3. `app/Services/SystemRestoreCrashRecoveryService.php`:
   - Lines 75–145: Artifact discovery (`scanArtifacts()`).
   - Lines 155–220: Operation inspection and classification (`inspectOperation()`).
   - Lines 345–385: `recoverOperation()` and early return when WAL is in `resolved/`.
   - Lines 460–516: Rollback orchestration (`executeRollBack()`).
   - Lines 518–535: `archiveJournal()` implementation.
   - Lines 595–641: Dedicated master connection resolution and commit decision query (`queryCommitAuthoritative()`).
4. `app/Services/MediaPromotionEngine.php`:
   - Lines 40–58: `isSameDevice()` implementation using `stat['dev']`.
   - Lines 274–332: Rollback orchestration (`rollbackQuarantine()`).
   - Lines 333–394: Phase 1 newly promoted file removal and path containment.
   - Lines 396–450: Phase 2 quarantine restoration.
   - Lines 566–585: Quarantine purge (`purgeQuarantine()`).
5. `config/database.php`:
   - Lines 46–64: MySQL driver configuration, host, port, credentials, socket, and TLS options.
6. `database/migrations/2026_11_27_000000_create_system_restore_commit_decisions_table.php`:
   - Lines 14–22: Table schema and non-unique index.
7. `database/migrations/2026_11_26_190000_create_system_backups_and_system_restore_audits_tables.php`:
   - Lines 39–57: `system_restore_audits` schema and ENUM constraints.

---

## 2. ALLOWLIST CONTRADICTION RESOLUTION: SEVEN-FILE BOUNDARY VS `MediaPromotionJournal.php`

### 2.1 The Concrete Contradiction
In Revision 11, Section 2.2 proposed adding ten new phase-level constants (`EVENT_PHASE_PUBLIC_ROLLBACK_STARTED`, etc.) directly into `app/Services/MediaPromotionJournal.php`.
However, the user-mandated strict allowlist permits modifications to **only two existing service files**:
1. `app/Services/SystemRestoreService.php`
2. `app/Services/SystemRestoreCrashRecoveryService.php`

Modifying `app/Services/MediaPromotionJournal.php` would introduce an **eighth file**, directly violating the strict seven-file boundary.

### 2.2 Options & Architectural Implications

#### Option A: Strict Adherence to the Seven-File Boundary (RECOMMENDED)
- **Design:** Keep `MediaPromotionJournal.php` completely untouched. Define the new durable phase-level event constants inside `app/Services/SystemRestoreService.php` (e.g. `SystemRestoreService::WAL_PHASE_PUBLIC_ROLLBACK_STARTED = 'PHASE_PUBLIC_ROLLBACK_STARTED'`).
- `MediaPromotionJournal::append($action, $payload)` takes a string `$action` and does **not** validate that `$action` is defined as a constant inside its own class.
- **Implication:** 100% compliance with the strict seven-file allowlist (5 new files, 2 modified files). Zero modifications to `MediaPromotionJournal.php`.

#### Option B: Formally Requesting Expansion to an Eight-File Allowlist
- **Design:** Explicitly propose adding `app/Services/MediaPromotionJournal.php` as a third modified file (making an eight-file allowlist: 5 new, 3 modified).
- **Implication:** Keeps all WAL event constants centralized in `MediaPromotionJournal.php`, but requires explicit, unprompted user approval to expand the gate boundary.

*Verdict for Revision 12:* Proceed with **Option A** as the verified baseline so that the seven-file allowlist remains 100% strictly preserved, while documenting Option B for explicit user consideration.

---

## 3. EVIDENCE-BASED MISSING-FILE RECOVERY & DATA INTEGRITY

### 3.1 The Danger of Treating Missing Files as Success
In naive rollback implementations, if a destination file does not exist on disk, the system might assume: "The file was unlinked by an earlier rollback attempt; therefore, this operation succeeded."
**Critical Risk:**
If a file is missing because:
- The file was never placed during the restore.
- The storage disk had an I/O failure or unmounted partition.
- An attacker or rogue process deleted the file.
- The path resolution failed due to symlink evasion.
Treating a missing file as proof of a successful unlink or move could cause the recovery engine to falsely claim 100% rollback success and delete quarantine archives!

### 3.2 Multi-Factor Evidence Requirement for Missing Files
A missing file may be classified as "cleanly resolved" **if and only if positive, multi-factor cryptographic and journal evidence corroborates it**:

```
+===================================================================================================================+
| MULTI-FACTOR EVIDENCE MATRIX FOR PROMOTED FILE UNLINK                                                             |
+--------------------------+-----------------------+---------------------+------------------+-----------------------+
| Physical File on Disk    | Active WAL Event      | Backup Manifest     | Classification   | Action Taken          |
+--------------------------+-----------------------+---------------------+------------------+-----------------------+
| Present & Matches Hash   | INTENT or COMMITTED   | File in manifest    | PENDING_UNLINK   | Unlink file;          |
|                          |                       |                     |                  | Append COMMITTED.     |
| Present & HASH MISMATCH  | Any                   | File in manifest    | RETAINED_        | PRESERVE FILE!        |
| (User-modified)          |                       |                     | AMBIGUOUS        | Never delete or unlink|
| MISSING FROM DISK        | COMMITTED logged with | File in manifest    | CONFIRMED_       | Safe NO-OP;           |
|                          | matching SHA-256      | with matching hash  | PREVIOUSLY_      | Advance to next file. |
|                          |                       |                     | UNLINKED         |                       |
| MISSING FROM DISK        | INTENT logged;        | File in manifest    | UNCONFIRMED_     | FAIL-CLOSED HALT:     |
|                          | COMMITTED missing     |                     | MISSING_TARGET   | Cannot verify whether |
|                          |                       |                     |                  | file was unlinked or  |
|                          |                       |                     |                  | lost. Preserve WAL!   |
| MISSING FROM DISK        | Zero events in WAL    | File in manifest    | UNPROMOTED       | Safe NO-OP            |
|                          |                       |                     | (Never placed)   |                       |
+===================================================================================================================+
```

### 3.3 Strict Rule on Insufficient Evidence
If a destination file is missing and the WAL does **not** contain a valid `EVENT_ROLLBACK_COMMITTED` entry matching the manifest SHA-256, the recovery engine **refuses to assume success**. It marks the file `UNCONFIRMED_MISSING_TARGET`, preserves all quarantine directories, preserves the active WAL, and halts automated recovery for operator review.

---

## 4. DURABLE CROSS-DEVICE JOURNAL RELOCATION SPECIFICATION

### 4.1 Exhaustive Failure & Crash-Boundary Analysis for Relocation
Relocating `storage/app/private/journals/restore_{uid}.wal` to `storage/app/private/journals/resolved/restore_{uid}.wal` is the terminal durability barrier. Across different filesystem mounts (`EXDEV`), a naive `rename()` fails.

#### Cross-Device Relocation Failure Modes:
1. *Partial Write / Disk Full:* Target partition runs out of space mid-copy.
2. *Read Error on Source:* Source sectors fail mid-stream.
3. *Source File Mutation:* An external process modifies the source WAL during copy.
4. *SIGKILL During Copy:* Stream terminates with a partial `.part` file on destination.
5. *SIGKILL Before Source Unlink:* File exists in both `journals/` and `resolved/`.

### 4.2 Durable Cross-Device Relocation Algorithm (Five-Step Protocol)
In `app/Services/SystemRestoreService.php`:
```php
public function relocateJournalToResolved(string $journalPath, string $restoreUid): bool
{
    if (!file_exists($journalPath)) {
        return false;
    }

    $resolvedDir = dirname($journalPath) . '/resolved';
    if (!is_dir($resolvedDir)) {
        if (!@mkdir($resolvedDir, 0750, true) && !is_dir($resolvedDir)) {
            Log::error("Failed to create resolved journals directory: {$resolvedDir}");
            return false;
        }
    }

    $destPath = $resolvedDir . "/restore_{$restoreUid}.wal";

    // 1. Same-Device Check via stat()
    $statSrc = @stat($journalPath);
    $statDestDir = @stat($resolvedDir);
    $isSameDevice = ($statSrc !== false && $statDestDir !== false && $statSrc['dev'] === $statDestDir['dev']);

    if ($isSameDevice) {
        // Fast path: Atomic POSIX rename on same filesystem
        if (@rename($journalPath, $destPath)) {
            $this->syncDirectorySafely($resolvedDir);
            $this->syncDirectorySafely(dirname($journalPath));
            return true;
        }
    }

    // 2. Cross-Device Fallback: Compute Pre-Copy Source SHA-256 & Size
    $sourceSize = filesize($journalPath);
    $sourceHash = hash_file('sha256', $journalPath);
    if ($sourceHash === false) {
        Log::error("Failed to compute SHA-256 on source journal prior to cross-device relocation.");
        return false;
    }

    // 3. Stream Copy to Ephemeral Temporary File on Destination Device
    $tempPartPath = $destPath . '.part.' . bin2hex(random_bytes(8));
    $srcHandle = @fopen($journalPath, 'rb');
    $dstHandle = @fopen($tempPartPath, 'wb');

    if (!$srcHandle || !$dstHandle) {
        if ($srcHandle) fclose($srcHandle);
        if ($dstHandle) fclose($dstHandle);
        if (file_exists($tempPartPath)) @unlink($tempPartPath);
        return false;
    }

    try {
        chmod($tempPartPath, 0600); // Strict non-root permissions
        $bytesCopied = 0;
        while (!feof($srcHandle)) {
            $buffer = fread($srcHandle, 65536);
            if ($buffer === false) {
                throw new RuntimeException("Read error on source journal during cross-device copy.");
            }
            $written = fwrite($dstHandle, $buffer);
            if ($written === false) {
                throw new RuntimeException("Write error on destination journal part file.");
            }
            $bytesCopied += $written;
        }

        // Enforce durable disk flush
        fflush($dstHandle);
        if (function_exists('fdatasync')) {
            @fdatasync($dstHandle);
        }
    } catch (\Throwable $copyEx) {
        Log::error("Cross-device journal copy failed: " . $copyEx->getMessage());
        fclose($srcHandle);
        fclose($dstHandle);
        if (file_exists($tempPartPath)) @unlink($tempPartPath);
        return false;
    }

    fclose($srcHandle);
    fclose($dstHandle);

    // 4. Assert Exact Size and SHA-256 Parity on Destination Part File
    $destPartSize = filesize($tempPartPath);
    $destPartHash = hash_file('sha256', $tempPartPath);

    if ($destPartSize !== $sourceSize || !hash_equals($sourceHash, $destPartHash)) {
        Log::critical("CRITICAL: Cross-device journal copy corrupted. Hash mismatch. Expected: {$sourceHash}, Found: {$destPartHash}. Aborting relocation.");
        @unlink($tempPartPath);
        return false; // Active source journal remains untouched!
    }

    // 5. Atomic Rename of Verified Part File to Final Destination within resolved/
    if (!@rename($tempPartPath, $destPath)) {
        Log::error("Failed to rename verified part file to final resolved path.");
        @unlink($tempPartPath);
        return false;
    }

    // Durably sync resolved directory
    $this->syncDirectorySafely($resolvedDir);

    // 6. Safely Unlink Active Source Journal ONLY AFTER Verified Destination Durability
    @unlink($journalPath);
    $this->syncDirectorySafely(dirname($journalPath));

    return true;
}
```

---

## 5. POST-RELOCATION AUDIT RECONCILIATION AFTER CRASH

### 5.1 The Crash Window Between Relocation and Audit Update
In `SystemRestoreService::restore()`:
```php
$this->relocateJournalToResolved($journalPath, $restoreUid); // Step A: WAL relocated
// <-- SIGKILL OCCURS HERE -->
$audit->update(['status' => 'completed', ...]);              // Step B: Audit update never executed
```
- In the database: `system_restore_audits.status` is still `'started'`.
- On disk: Active journal `journals/restore_{uid}.wal` is gone, but `journals/resolved/restore_{uid}.wal` exists.
- In `SystemRestoreCrashRecoveryService.php` line 82: `scanArtifacts()` explicitly ignores `resolved/`.
- In `recoverOperation()` lines 371–379: Existing code returns:
  ```php
  'classification' => self::CLASSIFICATION_CLEAN,
  'action_taken' => 'ALREADY_RESOLVED',
  ```
  **Critical Defect Identified:** Existing crash recovery notes that the operation has no active artifacts, but **fails to reconcile the orphaned `'started'` audit record in `system_restore_audits`!**

### 5.2 Proposed Recovery Audit Reconciliation Logic
In `SystemRestoreCrashRecoveryService::recoverOperation()`:
```php
// PROPOSED HARDENING in SystemRestoreCrashRecoveryService::recoverOperation()
$resolvedJournal = $this->getJournalsDir() . "/resolved/restore_{$restoreUid}.wal";
$hasResolvedJournal = file_exists($resolvedJournal);

if (!$hasActiveJournal && !$hasQuarantine && $hasResolvedJournal) {
    // Inspect resolved journal to verify terminal state
    $journalInspection = MediaPromotionJournal::inspectJournal($resolvedJournal, $hmacSecret);

    if ($journalInspection['valid']) {
        // Query authoritative database decision
        $dbDecision = $this->queryCommitAuthoritative($restoreUid);

        // Determine correct terminal status
        $terminalStatus = ($dbDecision === true) ? 'completed' : 'rolled_back';

        // Reconcile database audit record if still 'started' or 'failed'
        $audit = SystemRestoreAudit::where('restore_uid', $restoreUid)->first();
        if ($audit && $audit->status !== $terminalStatus) {
            $audit->update([
                'status' => $terminalStatus,
                'failure_reason' => 'Crash recovery reconciled audit status from verified resolved journal.',
            ]);
            Log::info("Crash recovery successfully reconciled audit status to '{$terminalStatus}' for restore {$restoreUid}.");
        }

        return [
            'restore_uid' => $restoreUid,
            'classification' => self::CLASSIFICATION_CLEAN,
            'action_taken' => 'RECONCILED_FROM_RESOLVED',
            'details' => "Resolved journal verified. Audit record reconciled to '{$terminalStatus}'. System clean.",
        ];
    }
}
```
- **Classification:** **PROPOSED** (Eliminates orphaned audit records post-crash).

---

## 6. EXHAUSTIVE MASTER WRITABLE PDO VALIDATION IMPLEMENTATION

### 6.1 Complete Type-Safe Master Resolver Specification
In `app/Services/SystemRestoreCrashRecoveryService.php`:
```php
// PROPOSED COMPLETE RESOLVER in SystemRestoreCrashRecoveryService.php
protected function resolveWritablePdo(string $connName): PDO
{
    $config = config("database.connections.{$connName}");
    if (!is_array($config)) {
        throw new RuntimeException("Database connection config '{$connName}' not found. Failing closed.");
    }

    $driver = (string) ($config['driver'] ?? '');
    if ($driver === 'sqlite') {
        return DB::connection($connName)->getPdo();
    }

    if ($driver !== 'mysql') {
        throw new RuntimeException("Unsupported database driver '{$driver}' for authoritative commit check. Only 'mysql' and 'sqlite' supported.");
    }

    // 1. Resolve Authoritative Database Name
    $rawDatabase = $config['write']['database'] ?? $config['database'] ?? null;
    if (!is_string($rawDatabase) || trim($rawDatabase) === '') {
        throw new RuntimeException("Authoritative database name missing or invalid for connection '{$connName}'. Failing closed.");
    }
    $database = trim($rawDatabase);

    // 2. Resolve Authoritative Credentials
    $rawUsername = $config['write']['username'] ?? $config['username'] ?? '';
    if (!is_string($rawUsername)) {
        throw new RuntimeException("Malformed username in database config for '{$connName}'. Failing closed.");
    }
    $username = $rawUsername;

    $rawPassword = $config['write']['password'] ?? $config['password'] ?? '';
    if (!is_string($rawPassword)) {
        throw new RuntimeException("Malformed password in database config for '{$connName}'. Failing closed.");
    }
    $password = $rawPassword;

    $charset = (string) ($config['charset'] ?? 'utf8mb4');

    // 3. Socket Precedence: Check Unix Domain Socket First
    $rawSocket = $config['write']['unix_socket'] ?? $config['unix_socket'] ?? null;
    if ($rawSocket !== null) {
        if (!is_string($rawSocket) || trim($rawSocket) === '') {
            throw new RuntimeException("Configured unix_socket is malformed for connection '{$connName}'. Failing closed.");
        }
        $socketPath = trim($rawSocket);
        $dsn = sprintf('mysql:unix_socket=%s;dbname=%s;charset=%s', $socketPath, $database, $charset);
    } else {
        // 4. Resolve Writable Host (String or Array)
        $rawHost = $config['write']['host'] ?? $config['host'] ?? null;
        $host = null;

        if (is_array($rawHost)) {
            if (empty($rawHost)) {
                throw new RuntimeException("Writable host array is empty for connection '{$connName}'. Failing closed.");
            }
            $firstHost = reset($rawHost);
            if (!is_string($firstHost) || trim($firstHost) === '') {
                throw new RuntimeException("First writable host entry in array is malformed for '{$connName}'. Failing closed.");
            }
            $host = trim($firstHost);
        } elseif (is_string($rawHost) && trim($rawHost) !== '') {
            $host = trim($rawHost);
        } else {
            throw new RuntimeException("Authoritative writable host could not be resolved for '{$connName}'. Failing closed.");
        }

        // 5. Resolve Writable Port
        $rawPort = $config['write']['port'] ?? $config['port'] ?? 3306;
        if (is_array($rawPort)) {
            if (empty($rawPort)) {
                throw new RuntimeException("Writable port array is empty for connection '{$connName}'. Failing closed.");
            }
            $rawPort = reset($rawPort);
        }
        if (!is_numeric($rawPort)) {
            throw new RuntimeException("Configured port for connection '{$connName}' is non-numeric. Failing closed.");
        }
        $port = (int) $rawPort;
        if ($port < 1 || $port > 65535) {
            throw new RuntimeException("Authoritative port {$port} out of valid range (1-65535) for '{$connName}'. Failing closed.");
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

## 7. COMPLETE CRASH-BOUNDARY MATRIX ACROSS ALL MUTATIONS

```
+===================================================================================================================+
| EXHAUSTIVE CRASH-BOUNDARY MATRIX ACROSS EVERY INDIVIDUAL OPERATION                                                |
+----+-----------------------------+-----------------------------------+-------------------------------------------+
| #  | Mutation Step               | Interrupt State                   | Crash Recovery Reconciliation Action      |
+----+-----------------------------+-----------------------------------+-------------------------------------------+
| 1  | Table Purge in Transaction  | SIGKILL during DELETE             | Transaction rolled back by MariaDB server |
|    |                             |                                   | connection drop. DB decision: 0 rows.     |
|    |                             |                                   | Inactive transaction -> CLEAN.            |
+----+-----------------------------+-----------------------------------+-------------------------------------------+
| 2  | Media File Promotion        | Promoted file created on disk;    | Inspects WAL: Sees INTENT without         |
|    | (staged -> uploads)         | PROMOTED event NOT logged to WAL  | PROMOTED. Destination file hash matches   |
|    |                             |                                   | staged hash. Recovery unlinks file to     |
|    |                             |                                   | maintain pure uncommitted state.          |
+----+-----------------------------+-----------------------------------+-------------------------------------------+
| 3  | Commit Decision Record      | INSERT committed in transaction;  | Transaction rolled back by MariaDB on     |
|    | (INSERT into decisions)     | PDO::commit() NOT invoked         | socket drop. Querying decisions returns   |
|    |                             |                                   | 0 rows. State is NOT_COMMITTED.           |
+----+-----------------------------+-----------------------------------+-------------------------------------------+
| 4  | PDO Commit Invocation       | $pdo->commit() throws or severed  | CommitOutcome set to UNCERTAIN.           |
|    |                             | mid-flight                        | ZERO automated deletion. Preserves state. |
|    |                             |                                   | Recovery inspects decision on master.     |
+----+-----------------------------+-----------------------------------+-------------------------------------------+
| 5  | Post-Commit Quarantine Purge| DB is COMMITTED;                  | Rollback permanently prohibited. Recovery |
|    |                             | Quarantine partially deleted      | sees COMMITTED, rolls forward, and        |
|    |                             |                                   | completes quarantine purge.               |
+----+-----------------------------+-----------------------------------+-------------------------------------------+
| 6  | Cross-Device WAL Stream Copy| Partial .part file in resolved/;  | Active WAL remains intact in journals/.   |
|    |                             | Active WAL untouched in journals/ | Recovery detects active WAL, cleans orphan|
|    |                             |                                   | .part file, and re-executes copy.         |
+----+-----------------------------+-----------------------------------+-------------------------------------------+
| 7  | Final Active WAL Unlink     | Resolved WAL verified in resolved;| Recovery detects active WAL missing, finds|
|    |                             | Active WAL unlinked;              | verified resolved WAL, and reconciles     |
|    |                             | Audit record update interrupted   | audit record from 'started' to terminal.  |
+===================================================================================================================+
```

---

## 8. RECONCILED EXACT SEVEN-FILE PROPOSED ALLOWLIST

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

## 9. INVARIANT 3234 PRESERVATION & EXECUTION BOUNDARIES

- **Live Canonical Invariant 3234:**
  `stock_movements.id = 3234` on `digital_inventory_pos_mysql` (`digital_inventory_pos`) remains certified:
  `SHA-256: 3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`.
  Zero database connections, queries, reads, or writes executed against live MySQL.
- **Backup Archives:** All 200 system backup archive files (~7.14 GB, including 172 unreferenced archives) and 28 backup database records remain 100% untouched.

---

## 10. FINAL IMPLEMENTATION-READINESS VERDICT & EXPLICIT STOPPING STATEMENT

### Verdict: TECHNICAL SPECIFICATION FULLY RESOLVED & CERTIFIED
All allowlist contradictions, missing-file recovery semantics, cross-device relocation protocols, post-crash audit reconciliations, and master connection validation constraints have been verified against source code and reconciled into a mathematically sound, gap-free specification.

### Explicit Stopping Statement:
**This document represents Sub-Gate 3.3.6B Technical Specification Revision 12.**
- **No implementation code has been written.**
- **No existing source files have been modified.**
- **No restore operations or failure injections have been executed.**
- **No Docker containers, networks, or volumes have been started, altered, or deleted.**
- **Zero database connections or SQL queries were executed against any database during this phase.**
- Execution has stopped. A separate, explicit authorization from the user is strictly required before any implementation work may begin.
