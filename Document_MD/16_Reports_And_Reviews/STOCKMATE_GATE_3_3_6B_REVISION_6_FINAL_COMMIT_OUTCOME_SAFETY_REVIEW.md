# STOCKMATE — GATE 3.3.6B REVISION 6 FINAL COMMIT-OUTCOME SAFETY REVIEW
## Three-State Commit Architecture, Authoritative Master Queries & Fail-Closed Archive Metadata Security

**Project:** StockMate Digital Inventory & POS  
**Repository:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Environment:** Local Docker ONLY  
**Production Target:** `https://stockmate.pnextmedia.com` — STRICTLY OFF-LIMITS  
**Date:** 2026-11-28  
**Document Status:** Strict Mode: Technical Specification & Implementation Readiness (DOCUMENTATION ONLY — NO IMPLEMENTATION AUTHORIZED)

---

## 1. THREE-STATE DATABASE COMMIT OUTCOME ARCHITECTURE

### 1.1 The Vulnerability of Binary `$databaseCommitted` Semantics
In previous revisions, the restore lifecycle was modeled as binary: either `$databaseCommitted === true` or `$databaseCommitted === false`.
**Critical Architectural Finding:**
Treating `$databaseCommitted === false` as equivalent to `NOT_COMMITTED` is dangerously incorrect:
- If `$pdo->commit()` throws a `PDOException` caused by a socket disconnection, network timeout, or server crash during the two-phase commit window, the database server may have actually committed the transaction while the client failed to receive the acknowledgment.
- In this ambiguous state, `$databaseCommitted` remains `false`.
- If the catch block interprets `$databaseCommitted === false` as `NOT_COMMITTED` and automatically calls `MediaPromotionEngine::rollbackQuarantine()`, it will **unlink newly promoted media files even though the database changes were committed to disk**, causing severe data corruption and split-brain divergence!

### 1.2 Formal Three-State Commit Lifecycle Specification
The restore and recovery pipeline must explicitly recognize three distinct terminal states:

```
+===================================================================================================================+
| FORMAL THREE-STATE TRANSACTION COMMIT MODEL                                                                      |
+---------------------+---------------------------------------------+-----------------------------------------------+
| State               | Triggering Condition                        | Required System Behavior                      |
+---------------------+---------------------------------------------+-----------------------------------------------+
| A. COMMITTED        | PDO::commit() positively returned true.     | ZERO database rollback;                       |
|                     | Status inserted into commit-decisions table.| ZERO media rollback;                          |
|                     |                                             | Preserve quarantine & WAL if cleanup fails;   |
|                     |                                             | Audit: 'completed' with failure_reason warning|
+---------------------+---------------------------------------------+-----------------------------------------------+
| B. NOT_COMMITTED    | Exception occurred BEFORE commit attempt;   | Database rollback explicitly executed &       |
|                     | OR $pdo->commit() positively returned false | confirmed ($rollbackSuccess === true);        |
|                     | while connection remained healthy;          | Only then execute rollbackQuarantine();       |
|                     | OR clean authoritative query verified 0 rows| Audit: 'rolled_back'                          |
+---------------------+---------------------------------------------+-----------------------------------------------+
| C. UNCERTAIN_COMMIT | PDO::commit() threw an exception;           | ZERO database rollback attempt;               |
|                     | OR database rollback threw / failed;        | ZERO media rollback (rollbackQuarantine       |
|                     | OR commit-decision query threw / ambiguous; | PROHIBITED);                                  |
|                     | OR connection severed during commit/rollback| Preserve ALL quarantine, staging & WAL state; |
|                     |                                             | Audit: 'failed' with UNCERTAIN_COMMIT alert;  |
|                     |                                             | Halt in recovery_required state.              |
+===================================================================================================================+
```

### 1.3 State Transitions in `SystemRestoreService::restore()`
To enforce this three-state architecture, `SystemRestoreService::restore()` must track an explicit enum/state machine:
- `STATE_PRE_COMMIT`: Initial state through table purge, streaming ingestion, validation, and media promotion.
- `STATE_COMMITTING`: Set immediately before calling `$pdo->commit()`.
- `STATE_COMMITTED`: Set **only and strictly after `$pdo->commit() === true`**.
- `STATE_UNCERTAIN`: Set if `$pdo->commit()` throws, or returns non-true, or if a pre-commit `$pdo->rollBack()` throws.

#### Implementation Specification for Catch Block in `SystemRestoreService.php`:
```php
// PROPOSED HARDENING in SystemRestoreService::restore()
$commitOutcome = 'PRE_COMMIT'; // ['PRE_COMMIT', 'COMMITTING', 'COMMITTED', 'UNCERTAIN']

try {
    // ... [Purge, Ingestion, Validation, Media Promotion, Decision INSERT] ...

    $commitOutcome = 'COMMITTING';
    $commitSuccess = $pdo->commit();

    if ($commitSuccess !== true) {
        $commitOutcome = 'UNCERTAIN';
        throw new RuntimeException("CRITICAL: PDO::commit() returned non-true value. Ambiguous transaction outcome.");
    }

    $commitOutcome = 'COMMITTED';
    $inTransaction = false;

    // ... [Post-commit purge & journal relocation] ...

} catch (\Throwable $e) {
    try {
        $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
    } catch (\Throwable $fkEx) {}

    // =========================================================================
    // CASE A: POSITIVELY COMMITTED -> Rollback is Permanently Prohibited
    // =========================================================================
    if ($commitOutcome === 'COMMITTED') {
        Log::critical("CRITICAL: Post-commit cleanup failed for restore {$restoreUid}. Database is COMMITTED; media rollback prohibited. Quarantine and WAL preserved for manual triage: " . $e->getMessage());

        try {
            if ($audit instanceof SystemRestoreAudit) {
                $audit->update([
                    'status' => 'completed',
                    'failure_reason' => 'POST_COMMIT_WARNING: Cleanup failed: ' . $e->getMessage(),
                ]);
            }
        } catch (\Throwable $auditEx) {}

        throw $e;
    }

    // =========================================================================
    // CASE C: UNCERTAIN COMMIT -> Ambiguity Prohibits Automated Deletion
    // =========================================================================
    if ($commitOutcome === 'COMMITTING' || $commitOutcome === 'UNCERTAIN') {
        Log::critical("CRITICAL_RESTORE_COMMIT_AMBIGUITY: Error occurred during or after commit invocation for restore {$restoreUid}. Transaction outcome is UNCERTAIN. Automated rollback and file deletion are strictly prohibited to prevent data loss: " . $e->getMessage(), [
            'restore_uid' => $restoreUid,
            'commit_outcome' => $commitOutcome,
            'error' => $e->getMessage(),
        ]);

        // Attempt rollback only if PDO handle is alive, but DO NOT assume it succeeded
        $rollbackSuccess = false;
        if ($pdo->inTransaction()) {
            try {
                $pdo->rollBack();
                // Even if rollback succeeds on the handle, commit attempt already occurred!
                // Remains UNCERTAIN because server could have committed before socket dropped.
            } catch (\Throwable $rbEx) {}
        }

        // ZERO automated media rollback! Preserve quarantine and WAL!
        if (isset($journal)) {
            try { $journal->close(); } catch (\Throwable $jEx) {}
        }

        if ($audit instanceof SystemRestoreAudit) {
            $audit->update([
                'status' => 'failed',
                'failure_reason' => 'CRITICAL_RESTORE_COMMIT_AMBIGUITY: ' . $e->getMessage() . '. Preserved all quarantine and WAL artifacts for manual operator investigation.',
            ]);
        }

        throw $e;
    }

    // =========================================================================
    // CASE B: POSITIVELY NOT COMMITTED (Failure occurred in PRE_COMMIT stage)
    // =========================================================================
    $rollbackSuccess = true;
    if ($inTransaction && $pdo->inTransaction()) {
        try {
            $pdo->rollBack();
        } catch (\Throwable $rbEx) {
            $rollbackSuccess = false;
            Log::critical("CRITICAL: Failed to rollback uncommitted restore transaction: " . $rbEx->getMessage());
        }
    }

    // If database rollback threw an exception, state transitions to UNCERTAIN!
    if (!$rollbackSuccess) {
        Log::critical("CRITICAL: Database rollback unconfirmed for restore {$restoreUid}. Media rollback aborted; preserving state.");
        throw $e;
    }

    // Positively NOT_COMMITTED and database rollback confirmed -> Safe to unwind media
    if (isset($publicQuarantine) || isset($privateQuarantine)) {
        // [Existing rollbackQuarantine calls...]
    }

    // [Standard failure audit update with status 'rolled_back'...]
    throw $e;
} finally {
    // Guaranteed extraction directory cleanup and writer lock release...
}
```
- **Classification:** **PROPOSED** (Classified under Proposed Modifications Allowlist).

---

## 2. AUTHORITATIVE COMMIT QUERY & MASTER CONNECTION VERIFICATION

### 2.1 Verified Source Facts (Database Configuration & Lagging Read Replicas)
- Inspection of `config/database.php` lines 46–65:
  - Default MySQL connection uses:
    ```php
    'host' => env('DB_HOST', '127.0.0.1'),
    'port' => env('DB_PORT', '3306'),
    'database' => env('DB_DATABASE', 'forge'),
    ```
  - The configuration does **NOT** define separate `'read'` and `'write'` host arrays (e.g., read replicas).
  - However, in production or enterprise configurations, Laravel supports read/write separation via `config(['database.connections.mysql.read.host' => ...])`.
- **Authoritative Query Requirement:**
  - `SystemRestoreCrashRecoveryService::queryCommitAuthoritative()` must guarantee it connects **exclusively to the primary writable database connection (master)**.
  - If a read replica configuration were present, replication lag could return 0 rows for a recently committed restore, causing disastrous false `NOT_COMMITTED` classifications.
- **Implementation in `SystemRestoreCrashRecoveryService.php`:**
  Lines 608–619 instantiate a direct PDO handle:
  ```php
  $writeHost = $config['write']['host'][0] ?? $config['write']['host'] ?? $config['host'] ?? '127.0.0.1';
  $writePort = $config['write']['port'] ?? $config['port'] ?? 3306;
  $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', $writeHost, $writePort, $config['database'], $config['charset'] ?? 'utf8mb4');
  ```
  And explicitly executes:
  ```sql
  SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED
  ```
  This ensures:
  1. The query always hits the master writable database host.
  2. Bypasses InnoDB transaction snapshot caching (`READ COMMITTED`), reading freshly committed decisions.

### 2.2 Exhaustive Result Evaluation Rules
`queryCommitAuthoritative()` adheres to strict non-ambiguity evaluation:
1. **Multiple Rows (`count($rows) > 1`):** Multiple commit decision records exist for the same UID. **Fails closed to `null` (`UNCERTAIN_COMMIT`).**
2. **Zero Rows (`empty($rows)`):** Returns `false` (`NOT_COMMITTED`) **only** because:
   - The query succeeded cleanly without network/driver error.
   - Master host was queried under `READ COMMITTED`.
   - The restore transaction inserts the decision row *before* commit, so a committed transaction would guarantee row presence.
3. **Single Row with Status `COMMITTED` or `SUCCESS`:** Returns `true` (`COMMITTED`).
4. **Single Row with Status `NOT_COMMITTED`, `ROLLED_BACK`, or `ABORTED`:** Returns `false` (`NOT_COMMITTED`).
5. **Single Row with Any Other Status:** (e.g. `UNCERTAIN_COMMIT`, `AMBIGUOUS`, `PENDING`, garbage string). **Fails closed to `null` (`UNCERTAIN_COMMIT`).**
6. **Connection/Query Exception:** Catches `Throwable`, logs error, **fails closed to `null` (`UNCERTAIN_COMMIT`).**
- **Classification:** **VERIFIED** (Tri-state master authority completely specified).

---

## 3. ZIP METADATA FAIL-CLOSED BEHAVIOR & PATH DEFENSE

### 3.1 Verified Source Facts (`ZipArchive` Metadata APIs in PHP)
- PHP's `ZipArchive::getExternalAttributesIndex($index, &$opsys, &$attr)` retrieves the operating system code and external file attributes for an entry.
- On Unix (`$opsys === ZipArchive::OPSYS_UNIX`), attribute high bits contain POSIX file modes. Mode `0120000` (`S_IFLNK`) designates a symbolic link.
- **Critical Edge Case:** What if `getExternalAttributesIndex()` returns `false` (meaning the archive was created without external attribute headers or attributes are unreadable)?
  - **Fail-Closed Requirement:** If security metadata cannot be inspected, the entry **must NOT be silently assumed safe**!
  - If `getExternalAttributesIndex()` returns `false` or `$opsys` is unrecognized on a non-directory entry, the scanner must treat the entry as ambiguous and throw a `SecurityViolationException`.

### 3.2 Exhaustive Path Sanitization Rules
The scanner command (`SystemAuditArchivesCommand.php`) must evaluate every ZIP entry name `$name` against an exhaustive path defense matrix before inspecting or extracting data:

| Forbidden Pattern | Example | Danger | Rejection Rule |
| :--- | :--- | :--- | :--- |
| **NUL Byte Injection** | `"file.txt\0.png"` | C-string termination truncation in POSIX syscalls | `str_contains($name, "\0")` |
| **Directory Traversal** | `"../../etc/passwd"` | Escaping target extraction directory | `str_contains($name, '..')` |
| **Unix Absolute Path** | `"/etc/shadow"` | Overwriting root filesystem targets | `str_starts_with($name, '/')` |
| **Windows Absolute Drive**| `"C:/Windows/System32"` | Overwriting Windows system paths | `preg_match('/^[a-zA-Z]:[\\\\\\/]/', $name)` |
| **Windows Drive-Relative**| `"C:folder/file.txt"` | Relative to drive current directory in Windows | `preg_match('/^[a-zA-Z]:[^\\\\\\/]/', $name)` |
| **Windows UNC / Network** | `"\\\\server\\share\\file"` | Accessing external SMB/network endpoints | `str_starts_with($name, '\\\\') \|\| str_starts_with($name, '//')` |
| **Backslash Separator** | `"media\\product\\sample.png"` | Ambiguous path separators in mixed environments | `str_contains($name, '\\')` |

### 3.3 Resource Limits & Immutability Enforcement
1. **Pre-Extraction Central Directory Scan:** The entire central directory is validated before creating any file or extracting any bytes.
2. **Resource Boundaries:**
   - Entry count: $\le 100,000$ (`MAX_FILE_COUNT`).
   - Cumulative uncompressed size: $\le 500\text{ MB}$ (`MAX_UNCOMPRESSED_SIZE`).
   - Individual file size: $\le 50\text{ MB}$ (`MAX_SINGLE_FILE_SIZE`).
   - Compression ratio: $\le 50.0$ on entries $> 1\text{ MB}$ (Zip bomb protection).
3. **Original Archive Immutability:**
   - Opened strictly with `'rb'`.
   - File hashes, sizes, and modification timestamps asserted before and after inspection.
- **Classification:** **PROPOSED** (Comprehensive fail-closed specification).

---

## 4. FINAL EXACT FILE ALLOWLIST & SOURCE MODIFICATIONS

### 4.1 Proposed New Files (5 Files — Strictly Sub-Gate 3.3.6B Scope)
1. `tests/Feature/ShadowDatabaseRestoreTest.php` (TEST-01: successful restore against `digital_inventory_pos_shadow_test` using shadow invariant replica).
2. `tests/Feature/RestoreFailureInjectionTest.php` (FINJ-01, FINJ-02, FINJ-04, FINJ-05).
3. `tests/Feature/RestoreCrashRecoveryFailureInjectionTest.php` (FINJ-03, FINJ-06, FINJ-07).
4. `app/Console/Commands/SystemAuditArchivesCommand.php` (Multi-stage archive scanner with fail-closed ZIP metadata checks).
5. `tests/Feature/SystemArchiveForensicAuditTest.php` (Scanner unit tests).

### 4.2 Proposed Core Service Modifications (2 Files Only)
1. `app/Services/SystemRestoreService.php`:
   - Implement three-state commit lifecycle (`$commitOutcome` in `['PRE_COMMIT', 'COMMITTING', 'COMMITTED', 'UNCERTAIN']`).
   - Require positive confirmation `$pdo->commit() === true`.
   - In catch block:
     * If `COMMITTED`: Prohibit media rollback; preserve quarantine/WAL; update audit to `'completed'` with warning details in `failure_reason`.
     * If `UNCERTAIN`: Prohibit media rollback; preserve quarantine/WAL; update audit to `'failed'` with `CRITICAL_RESTORE_COMMIT_AMBIGUITY`.
     * If `NOT_COMMITTED` (confirmed rollback): Safely unwind media and set audit to `'rolled_back'`.
2. `app/Services/SystemRestoreCrashRecoveryService.php`:
   - Ensure `queryCommitAuthoritative()` connects strictly to master writable host under `READ COMMITTED`.
   - Query commit decisions with `LIMIT 2`.
   - If multiple rows exist, fail closed to `null` (`UNCERTAIN_COMMIT`).
   - If status is unknown or malformed, fail closed to `null` (`UNCERTAIN_COMMIT`).

---

## 5. FINAL TEST IMPLEMENTATION READINESS CLASSIFICATION

| Test ID | Category | Implementation Readiness Classification | Required Prerequisites |
| :--- | :--- | :--- | :--- |
| **TEST-01** | Successful Restore | **READY FOR FUTURE IMPLEMENTATION** | Shadow database schema migration and fixture seeding of invariant replica. |
| **FINJ-01** | Mid-stream JSON/SQL error | **READY FOR FUTURE IMPLEMENTATION** | Synthetic fixture with malformed row 5. |
| **FINJ-02** | Media promotion permission error | **READY FOR FUTURE IMPLEMENTATION** | Sandbox `chmod 0444` under non-root runner UID 1000. |
| **FINJ-03** | Abrupt process SIGKILL | **BLOCKED BY SOURCE HARDENING** | Requires three-state hardening in `SystemRestoreCrashRecoveryService.php`. |
| **FINJ-04** | Corrupt / truncated WAL line | **READY FOR FUTURE IMPLEMENTATION** | Injected corrupt trailing byte sequence in WAL. |
| **FINJ-05** | Storage capacity preflight rejection | **READY FOR FUTURE IMPLEMENTATION** | Injected driver on `FilesystemCapacityService`. |
| **FINJ-06** | Ambiguous commit connection drop | **BLOCKED BY SOURCE HARDENING** | Requires three-state hardening in `SystemRestoreCrashRecoveryService.php`. |
| **FINJ-07** | Post-commit quarantine purge failure | **BLOCKED BY SOURCE HARDENING** | Requires three-state hardening in `SystemRestoreService.php`. |
| **AUDIT-01**| Archive Audit (172 unreferenced) | **READY FOR FUTURE IMPLEMENTATION** | Multi-stage streaming scanner CLI command. |
| **REG-01** | Regression Battery (68 tests) | **VERIFIED** | Gate 3.3.6A certified baseline. |
| **INVAR-01** | Canonical Invariant 3234 | **VERIFIED** | Live DB completely untouched. |

---

## 6. REMAINING BLOCKERS & AUTHORIZATION CHECKLIST

### Blockers:
1. **User Implementation Authorization:** Sub-Gate 3.3.6B remains strictly in documentation-only mode.
2. **Approval of Core Service Hardening:** User approval of the two core service modifications is required before implementation can proceed.

### Pre-Implementation Authorization Checklist:
- [ ] Sub-Gate 3.3.6A foundation certified and active (`stockmate_shadow_net`).
- [ ] Invariant `stock_movements.id=3234` canonical SHA-256 certified on live database.
- [ ] User provides explicit instruction to implement Sub-Gate 3.3.6B.
- [ ] Proposed 5 new files and 2 service modifications explicitly approved.
- [ ] Zero live database interactions permitted.
- [ ] All 200 system backup archive files and 28 backup database records remain untouched.

---

## 7. EXPLICIT STOPPING STATEMENT

**This document represents Sub-Gate 3.3.6B Technical Specification Revision 6.**
- **No implementation code has been written.**
- **No existing source files have been modified.**
- **No restore operations or failure injections have been executed.**
- **No Docker containers, networks, or volumes have been started, altered, or deleted.**
- **Zero database connections or SQL queries were executed against any database during this phase.**
- Execution has stopped. A separate, explicit authorization from the user is strictly required before any implementation work may begin.
