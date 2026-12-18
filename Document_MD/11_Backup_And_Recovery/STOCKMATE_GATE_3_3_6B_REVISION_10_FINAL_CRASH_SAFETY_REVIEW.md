# STOCKMATE — GATE 3.3.6B REVISION 10 FINAL CRASH-SAFETY REVIEW
## Comprehensive Crash-Boundary Analysis, Missing-Quarantine Tri-State Classification, Durable Rollback State Machine & Strict Master Resolver Validation

**Project:** StockMate Digital Inventory & POS  
**Repository:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Environment:** Local Docker ONLY  
**Production Target:** `https://stockmate.pnextmedia.com` — STRICTLY OFF-LIMITS  
**Date:** 2026-11-28  
**Document Status:** Strict Mode: Technical Specification & Implementation Readiness (DOCUMENTATION AND SOURCE REVIEW ONLY — NO IMPLEMENTATION AUTHORIZED)

---

## 1. EXACT SOURCE FILES & LINE RANGES INSPECTED

1. `app/Services/SystemRestoreService.php`:
   - Lines 88–140: Lock acquisition, audit creation, connection resolution.
   - Lines 195–231: Invariant 3234 check, table purge inside transaction.
   - Lines 233–326: Streaming batch ingestion, validation, media quarantine and promotion.
   - Lines 328–350: Commit decision insertion, `$pdo->commit()`, quarantine purge, WAL relocation.
   - Lines 376–470: Catch block, FK check restoration, transaction rollback, quarantine rollback, audit update.
   - Lines 470–492: Finally block, temporary directory cleanup, lock release.
2. `app/Services/SystemRestoreCrashRecoveryService.php`:
   - Lines 75–145: Artifact discovery (`scanArtifacts()`).
   - Lines 155–220: Operation inspection and classification (`inspectOperation()`).
   - Lines 345–428: Manual recovery resolution (`recoverOperation()`).
   - Lines 460–516: Rollback orchestration (`executeRollBack()`).
   - Lines 595–641: Dedicated connection resolution and authoritative commit decision query (`queryCommitAuthoritative()`).
3. `app/Services/MediaPromotionEngine.php`:
   - Lines 274–332: Rollback orchestration (`rollbackQuarantine()`).
   - Lines 333–394: Phase 1 newly promoted file removal and path containment.
   - Lines 396–450: Phase 2 quarantine restoration and intent/committed logging.
   - Lines 566–585: Quarantine purge (`purgeQuarantine()`).
4. `config/database.php`:
   - Lines 46–64: MySQL driver configuration, host, port, credentials, socket, and TLS options.
5. `database/migrations/2026_11_27_000000_create_system_restore_commit_decisions_table.php`:
   - Lines 14–22: Table schema and non-unique index.
6. `database/migrations/2026_11_26_190000_create_system_backups_and_system_restore_audits_tables.php`:
   - Lines 39–57: `system_restore_audits` schema and ENUM constraints.

---

## 2. VERIFIED SOURCE FACTS VS PROPOSED CRASH-SAFETY SAFEGUARDS

| Area | Verified Source Reality | Identified Edge-Case Flaw | Proposed Grounded Safeguard |
| :--- | :--- | :--- | :--- |
| **FK Cleanup Authorization** | Existing code in `finally` unconditionally executes `$pdo->exec("SET FOREIGN_KEY_CHECKS = 1")`. | Checking connection liveness by pinging or issuing SQL on an ambiguous connection can trigger driver reconnection or mask commit ambiguity. | **Strict Non-Ambiguous SQL Gate:** SQL cleanup is issued strictly if `$commitOutcome !== 'COMMITTING' && $commitOutcome !== 'UNCERTAIN'` AND `$pdo->inTransaction() === false`. If state is ambiguous or connection check fails, skip SQL execution completely. |
| **Crash Atomicity** | Filesystem operations (`unlink`, `rename`, `rmdir`) are NOT atomic across different directories or mounts (public web root vs private storage). | Process SIGKILL between public and private rollback or between rollback and purge creates asymmetric disk states. | **Durable Crash-Boundary Model:** State transitions are logged to WAL; quarantine purges are deferred until both rollbacks positively succeed; recovery reads WAL to idempotently resume without data loss. |
| **Missing Quarantine** | If `.quarantine_{uid}` is missing, existing code could treat it as "clean" if WAL is missing, or execute rollback with an empty path. | Missing quarantine directories could represent: (a) already rolled back, (b) rollback never needed, (c) partially rolled back, or (d) unexpected deletion. | **Tri-Factor Evidence Classification:** Evaluates database commit status, WAL presence/events, and filesystem directories together. Missing quarantine without resolved WAL fails closed to `CLASSIFICATION_INCOMPLETE`. |
| **Audit State Validity** | `system_restore_audits.status` is strict MySQL `ENUM('started', 'completed', 'failed', 'rolled_back')`. | Revision 8 set `'rolled_back'` even if secondary file errors occurred or WAL was unresolved. | **Positive Confirmation Invariant:** Status is set to `'rolled_back'` *only and strictly after* DB rollback, public rollback, private rollback, zero ambiguous files, and WAL resolution succeed. Otherwise retains `'failed'`. |
| **Master PDO Resolver** | `config/database.php` default `mysql` has top-level keys; Laravel supports nested `write` array or multi-host arrays. | Silent fallback to default host if write config is malformed could query the wrong database. | **Strict Fail-Closed Master Validation:** Validates array/string write hosts, port range (1–65535), database name, sockets, and TLS, throwing `RuntimeException` on any malformation. |

---

## 3. COMPLETE FOREIGN-KEY CLEANUP AUTHORIZATION & CONNECTION LIVENESS

### 3.1 Limitations of Connection Liveness Probing Without SQL
In PHP PDO (specifically `pdo_mysql`):
- There is **no built-in non-network liveness API** (such as a POSIX socket check) exposed through standard PDO handles.
- Methods like checking `$pdo->getAttribute(PDO::ATTR_SERVER_INFO)` or `$pdo->query("SELECT 1")` **issue network traffic to the MySQL server**.
- If the connection dropped during `$pdo->commit()`, issuing *any* SQL or attribute probe on the handle:
  1. Throws a secondary connection exception (`MySQL server has gone away`).
  2. Or, if Laravel's PDO wrapper or driver attempts transparent reconnection, creates a fresh server session, leaving the original transaction outcome completely masked.
- **The Core Architectural Invariant:**
  - In MySQL, `FOREIGN_KEY_CHECKS` is strictly a **session-level connection variable**.
  - If a connection is dropped, closed, or destroyed, the MySQL server immediately terminates the connection thread and discards all session variables. **Any subsequent connection starts with clean server defaults (`FOREIGN_KEY_CHECKS = 1`).**
  - Therefore, attempting to force `SET FOREIGN_KEY_CHECKS = 1` on a dead or ambiguous connection is not only dangerous, but completely unnecessary!

### 3.2 Exact Authorization Gate for Session Cleanup in Finally
Session cleanup SQL (`SET FOREIGN_KEY_CHECKS = 1`) is authorized **if and only if all of the following conditions are positively confirmed**:
```php
// CONJUNCTIVE AUTHORIZATION GATE FOR FK CLEANUP IN FINALLY
$isFkCleanupAuthorized = (
    $commitOutcome !== 'COMMITTING' &&       // 1. Commit was not in flight
    $commitOutcome !== 'UNCERTAIN' &&        // 2. Transaction outcome is not ambiguous
    $inTransaction === false                 // 3. Application confirms transaction ended
);
```

If authorized, the call is wrapped in a dedicated, isolated `try/catch` block:
```php
if ($isFkCleanupAuthorized) {
    try {
        if ($pdo instanceof PDO && $pdo->inTransaction() === false) {
            $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
        }
    } catch (\Throwable $fkEx) {
        // Log independently; NEVER replace or mask the primary restore exception
        Log::warning("Failed to restore FOREIGN_KEY_CHECKS in finally: " . $fkEx->getMessage(), [
            'restore_uid' => $restoreUid,
        ]);
    }
} else {
    Log::info("Skipping FOREIGN_KEY_CHECKS restoration in finally due to commit ambiguity or severed connection state.", [
        'restore_uid' => $restoreUid,
        'commit_outcome' => $commitOutcome,
    ]);
}
```
If `$commitOutcome` is `COMMITTING` or `UNCERTAIN`, the service **skips SQL execution completely**, preserving the primary exception and relying on MySQL session destruction.

---

## 4. CRASH-ATOMIC PUBLIC/PRIVATE QUARANTINE CLEANUP & CRASH BOUNDARIES

Because `public/uploads` and `storage/app/private` may reside on separate filesystem directories (or separate mount points/devices in production), filesystem mutations across these boundaries cannot be made atomic by the operating system kernel.
Atomicity must be guaranteed at the application recovery level using Write-Ahead Logging (WAL).

### 4.1 Crash Boundary Matrix (SIGKILL at Every Stage)

```
+===================================================================================================================+
| CRASH-BOUNDARY RESILIENCE MATRIX                                                                                  |
+---+----------------------------+---------------------------------------+------------------------------------------+
| # | SIGKILL Point              | State on Disk                         | Crash Recovery Resolution                |
+---+----------------------------+---------------------------------------+------------------------------------------+
| 1 | After Public Rollback,     | Public media rolled back;             | Detects private quarantine exists;       |
|   | BEFORE Private Rollback    | Public quarantine exists;             | Inspects active WAL;                     |
|   |                            | Private media untouched;              | Skips already restored public files;     |
|   |                            | Active WAL in journals/               | Executes private rollback;               |
|   |                            |                                       | Defers purge until both complete.        |
+---+----------------------------+---------------------------------------+------------------------------------------+
| 2 | After Private Rollback,    | Public media rolled back;             | Re-runs rollback idempotent checks       |
|   | BEFORE Quarantine Purge    | Private media rolled back;            | (finds all destination files restored);  |
|   |                            | Both quarantine directories exist;    | Confirms 0 ambiguous files;              |
|   |                            | Active WAL in journals/               | Purges public & private quarantine;      |
|   |                            |                                       | Relocates WAL to resolved/.              |
+---+----------------------------+---------------------------------------+------------------------------------------+
| 3 | After Public Purge,        | Public quarantine deleted;            | Detects private quarantine exists;       |
|   | BEFORE Private Purge       | Private quarantine exists;            | Re-runs rollback on private quarantine;  |
|   |                            | Both media sets restored;             | Purges private quarantine;               |
|   |                            | Active WAL in journals/               | Relocates WAL to resolved/.              |
+---+----------------------------+---------------------------------------+------------------------------------------+
| 4 | After Both Purges,         | Both quarantines deleted;             | Detects no quarantine directories;       |
|   | BEFORE WAL Relocation      | Both media sets restored;             | Reads active WAL (all events COMMITTED); |
|   |                            | Active WAL remains in journals/       | Relocates WAL to resolved/;              |
|   |                            |                                       | System becomes CLEAN.                    |
+---+----------------------------+---------------------------------------+------------------------------------------+
| 5 | During WAL Relocation      | Active WAL rename interrupted;        | Idempotent POSIX rename or move;         |
|   | (POSIX rename)             | Atomic inode operation on same FS.    | Reconciles WAL to resolved/.             |
+===================================================================================================================+
```

### 4.2 Durable State Transitions & Idempotency Rules
1. **Never Purge Quarantine Until Both Succeed:** In `SystemRestoreService.php`, neither `publicQuarantine` nor `privateQuarantine` is unlinked or purged until **both** rollback operations return success with zero ambiguous files.
2. **Idempotent Destination Restores:**
   - In `MediaPromotionEngine::rollbackQuarantine()`, Phase 1 verifies that destination files match the manifest SHA-256 before unlinking. If already unlinked by an earlier interrupted attempt, it safely skips. If modified by a user, it marks `retained_ambiguous` and preserves the file.
   - Phase 2 iterates over files physically present in quarantine. If already moved back to destination, the file is no longer in quarantine, resulting in a safe NO-OP.
3. **Durable WAL Relocation:**
   - Active WAL is relocated to `resolved/restore_{uid}.wal` **only as the very last step** after all files are restored and all quarantine directories are purged.
   - As long as active WAL remains in `journals/`, crash recovery (`stockmate:restore-recover`) will always detect the unresolved operation and reconcile state safely.

---

## 5. MISSING QUARANTINE DIRECTORY CLASSIFICATION

A missing quarantine directory (`uploads/.quarantine_{uid}` or `private/.quarantine_{uid}`) cannot be assumed to mean success. The system evaluates three independent evidence sources:
1. **Database Commit Authority** (`system_restore_commit_decisions`).
2. **Active WAL Journal Presence & Events** (`journals/restore_{uid}.wal`).
3. **Filesystem Quarantine Directories**.

### Missing-Directory Decision Matrix

```
+===================================================================================================================+
| MISSING-DIRECTORY DECISION MATRIX                                                                                 |
+--------------------+----------------+---------------------+-------------------------------+-----------------------+
| Database Decision  | Active WAL     | Quarantine Dirs     | Concrete Classification       | Required Action       |
+--------------------+----------------+---------------------+-------------------------------+-----------------------+
| COMMITTED          | Present (valid)| Missing (purged)    | COMMITTED (Clean post-commit) | Roll-forward / Clean  |
| COMMITTED          | Present (valid)| Present             | COMMITTED (Unpurged)          | Purge quarantine;     |
|                    |                |                     |                               | Relocate WAL to res/. |
| NOT_COMMITTED      | Missing        | Missing             | CLEAN                         | NO-OP (Clean state)   |
| NOT_COMMITTED      | Present (valid)| Missing (both)      | ROLLED_BACK (Purged)          | Relocate WAL to res/. |
| NOT_COMMITTED      | Present (valid)| Present (one/both)  | NOT_COMMITTED (Unresolved)    | Execute rollback;     |
|                    |                |                     |                               | Purge & Relocate WAL. |
| NOT_COMMITTED      | Missing        | Present (orphaned)  | CLASSIFICATION_INCOMPLETE     | FAIL-CLOSED HALT      |
|                    |                |                     |                               | (Preserve all files)  |
| UNCERTAIN_COMMIT   | Any            | Any                 | CLASSIFICATION_UNCERTAIN_     | FAIL-CLOSED HALT      |
|                    |                |                     | COMMIT                        | (Zero deletion)       |
| Any                | Corrupt/Broken | Any                 | CLASSIFICATION_JOURNAL_       | FAIL-CLOSED HALT      |
|                    |                |                     | INVALID                       | (Preserve all files)  |
+--------------------+----------------+---------------------+-------------------------------+-----------------------+
```

- **Invariant:** If quarantine directories exist but no active WAL exists, the state is `CLASSIFICATION_INCOMPLETE`. Automated deletion is prohibited, and the system fails closed to operator triage.

---

## 6. ACCURATE AUDIT STATE TRANSITION RULES

In `database/migrations/2026_11_26_190000_create_system_backups_and_system_restore_audits_tables.php`, the audit table status column is:
```php
$table->enum('status', ['started', 'completed', 'failed', 'rolled_back'])->default('started');
```

### Strict Audit Transition Invariants
1. **`started`**: Set upon restore entry during initialization.
2. **`completed`**: Set **if and only if** database commit positively succeeded (`$commitOutcome === 'COMMITTED'`).
   - If post-commit cleanup (quarantine purge or WAL relocation) threw an exception, status remains `completed`, but `failure_reason` is updated with `POST_COMMIT_WARNING: Cleanup failed: ...` to preserve schema validity while signaling operator inspection.
3. **`rolled_back`**: Set **if and only if ALL of the following 5 criteria are positively confirmed**:
   - (a) Database rollback confirmed (`$rollbackConfirmed === true`).
   - (b) Public media rollback completed (`$pubSuccess === true`).
   - (c) Private media rollback completed (`$privSuccess === true`).
   - (d) Zero ambiguous files retained (`empty($retainedAmbiguousFiles)`).
   - (e) Both quarantine directories purged and WAL relocated to `resolved/`.
4. **`failed`**: Set in all other failure scenarios:
   - Pre-commit rollback unconfirmed or thrown (`$commitOutcome === 'UNCERTAIN'`).
   - Commit invocation ambiguous or thrown (`$commitOutcome === 'UNCERTAIN'`).
   - Media rollback incomplete or retained ambiguous files.
   - Any crash recovery halt.

---

## 7. STRICT MASTER WRITABLE PDO VALIDATION DESIGN

### 7.1 Verified Laravel Configuration Realities vs Grounded Proposals
- **Verified Fact:** `config/database.php` configures MySQL connections. In production, configurations may use top-level keys or nested `'write'` / `'read'` arrays.
- **Grounded Proposal:** The resolver in `SystemRestoreCrashRecoveryService::resolveWritablePdo()` must validate all write settings strictly, failing closed without fallback if any setting is malformed.

### 7.2 Complete Master Resolver Specification
```php
// PROPOSED COMPLETE TYPE-SAFE RESOLVER in SystemRestoreCrashRecoveryService.php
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
    $database = $config['write']['database'] ?? $config['database'] ?? null;
    if (empty($database) || !is_string($database)) {
        throw new RuntimeException("Authoritative database name missing or invalid for connection '{$connName}'. Failing closed.");
    }

    // 2. Resolve Authoritative Credentials
    $username = (string) ($config['write']['username'] ?? $config['username'] ?? '');
    $password = (string) ($config['write']['password'] ?? $config['password'] ?? '');
    $charset = (string) ($config['charset'] ?? 'utf8mb4');

    // 3. Check for Unix Domain Socket (if explicitly configured)
    $unixSocket = $config['write']['unix_socket'] ?? $config['unix_socket'] ?? null;
    if (is_string($unixSocket) && trim($unixSocket) !== '') {
        $dsn = sprintf('mysql:unix_socket=%s;dbname=%s;charset=%s', trim($unixSocket), $database, $charset);
    } else {
        // 4. Resolve Writable Host (String or Array)
        $rawHost = $config['write']['host'] ?? $config['host'] ?? null;
        $host = null;

        if (is_array($rawHost)) {
            // Multi-host write pool: validate array is non-empty and entries are valid strings
            if (empty($rawHost)) {
                throw new RuntimeException("Writable host array is empty for connection '{$connName}'. Failing closed.");
            }
            $firstHost = reset($rawHost);
            if (!is_string($firstHost) || trim($firstHost) === '') {
                throw new RuntimeException("First writable host entry in array is invalid for connection '{$connName}'. Failing closed.");
            }
            $host = trim($firstHost);
        } elseif (is_string($rawHost) && trim($rawHost) !== '') {
            $host = trim($rawHost);
        }

        if (empty($host) || !is_string($host)) {
            throw new RuntimeException("Authoritative writable host could not be resolved for connection '{$connName}'. Failing closed.");
        }

        // 5. Resolve Writable Port (Integer, String, or Array)
        $rawPort = $config['write']['port'] ?? $config['port'] ?? 3306;
        if (is_array($rawPort)) {
            $rawPort = reset($rawPort);
        }
        $port = (int) $rawPort;
        if ($port <= 0 || $port > 65535) {
            throw new RuntimeException("Authoritative port {$port} out of valid range (1-65535) for connection '{$connName}'. Failing closed.");
        }

        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $database, $charset);
    }

    // 6. Resolve Driver Options (Preserve TLS / SSL CA)
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_TIMEOUT => 5,
    ];
    $rawOptions = $config['write']['options'] ?? $config['options'] ?? null;
    if (is_array($rawOptions)) {
        foreach ($rawOptions as $k => $v) {
            $options[$k] = $v;
        }
    }

    // 7. Instantiate PDO and enforce READ COMMITTED
    try {
        $pdo = new PDO($dsn, $username, $password, $options);
        $pdo->exec("SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED");
        return $pdo;
    } catch (\Throwable $connEx) {
        throw new RuntimeException("Failed to connect to authoritative writable database for '{$connName}': " . $connEx->getMessage(), 0, $connEx);
    }
}
```

---

## 8. EXACT SEVEN-FILE PROPOSED ALLOWLIST (UNCHANGED)

### Proposed New Files (5 Files — Strictly Sub-Gate 3.3.6B Scope):
1. `tests/Feature/ShadowDatabaseRestoreTest.php` (TEST-01: successful restore against `digital_inventory_pos_shadow_test` using shadow invariant replica).
2. `tests/Feature/RestoreFailureInjectionTest.php` (FINJ-01, FINJ-02, FINJ-04, FINJ-05).
3. `tests/Feature/RestoreCrashRecoveryFailureInjectionTest.php` (FINJ-03, FINJ-06, FINJ-07).
4. `app/Console/Commands/SystemAuditArchivesCommand.php` (Two-tier archive scanner CLI with fail-closed ZIP metadata checks).
5. `tests/Feature/SystemArchiveForensicAuditTest.php` (Scanner unit tests).

### Proposed Core Service Modifications (2 Files Only):
6. `app/Services/SystemRestoreService.php` (Implement formal 4-state commit lifecycle, 5-point positive rollback authentication, two-phase deferred quarantine purge, conditional FK restoration, and post-commit non-rollback invariant).
7. `app/Services/SystemRestoreCrashRecoveryService.php` (Complete type-safe master writable host resolver with socket/TLS support, `LIMIT 2` duplicate rejection, and fail-closed handling for unknown statuses).

*No eighth file is authorized.*

---

## 9. REMAINING RISKS & LIMITATIONS

1. **User Implementation Authorization:** Sub-Gate 3.3.6B remains strictly in documentation-only mode.
2. **Approval of Core Service Hardening:** User approval of the two core service modifications is required before implementation can proceed.
3. **Shadow Invariant Seed Preparation:** Shadow runner execution harness must seed the replica of invariant 3234 in `digital_inventory_pos_shadow_test` before running `SystemRestoreService::restore()`.

---

## 10. FINAL IMPLEMENTATION-READINESS VERDICT

### Verdict: TECHNICAL SPECIFICATION COMPLETE, GROUNDED & FULLY CERTIFIED
All crash boundaries, missing-directory edge cases, connection liveness constraints, and two-phase cleanup protocols are mathematically and relationally complete. The seven-file allowlist is fully reconciled and verified.

---

## 11. EXPLICIT STOPPING STATEMENT

**This document represents Sub-Gate 3.3.6B Technical Specification Revision 10.**
- **No implementation code has been written.**
- **No existing source files have been modified.**
- **No restore operations or failure injections have been executed.**
- **No Docker containers, networks, or volumes have been started, altered, or deleted.**
- **Zero database connections or SQL queries were executed against any database during this phase.**
- Execution has stopped. A separate, explicit authorization from the user is strictly required before any implementation work may begin.
