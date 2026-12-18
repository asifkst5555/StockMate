# STOCKMATE — GATE 3.3.6B REVISION 7 FINAL CONTRADICTION RESOLUTION
## Formal Commit Lifecycle, Positive Rollback Authentication, Writable-Host Invariant & Fail-Closed Forensic Architecture

**Project:** StockMate Digital Inventory & POS  
**Repository:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Environment:** Local Docker ONLY  
**Production Target:** `https://stockmate.pnextmedia.com` — STRICTLY OFF-LIMITS  
**Date:** 2026-11-28  
**Document Status:** Strict Mode: Technical Specification & Implementation Readiness (DOCUMENTATION AND SOURCE REVIEW ONLY — NO IMPLEMENTATION AUTHORIZED)

---

## 1. EXACT SOURCE FILES & LINE RANGES INSPECTED

To establish 100% ground-truth traceability, the following exact repository files and line ranges were inspected:
1. `app/Services/SystemRestoreService.php`:
   - Lines 53–76: Constructor dependencies and connection name initialization.
   - Lines 88–140: Method signature, lock acquisition, audit initialization, connection resolution.
   - Lines 195–231: Invariant 3234 assertion, deadline calculation, transaction begin, table purge.
   - Lines 233–326: Streaming JSONL ingestion, validation, media quarantine, and promotion.
   - Lines 328–350: Commit decision insertion, `$pdo->commit()`, quarantine purge, WAL relocation.
   - Lines 351–375: Audit update completion and execution report return.
   - Lines 376–470: Catch block, FK check restoration, transaction rollback, quarantine rollback, audit update.
   - Lines 470–492: Finally block, temporary directory cleanup, lock release.
   - Lines 744–790: Hardcoded canonical invariant 3234 checks.
2. `app/Services/SystemRestoreCrashRecoveryService.php`:
   - Lines 75–145: Artifact discovery (`scanArtifacts()`).
   - Lines 155–220: Operation classification logic (`inspectOperation()`).
   - Lines 345–428: Recovery resolution execution (`recoverOperation()`).
   - Lines 460–516: Rollback orchestration (`executeRollBack()`).
   - Lines 598–641: Authoritative commit decision query (`queryCommitAuthoritative()`).
3. `app/Services/MediaPromotionEngine.php`:
   - Lines 274–332: Rollback orchestration (`rollbackQuarantine()`).
   - Lines 333–394: Phase 1 promoted file removal.
   - Lines 396–450: Phase 2 quarantine restoration.
   - Lines 566–585: Post-commit quarantine purge (`purgeQuarantine()`).
4. `config/database.php`:
   - Lines 46–64: MySQL driver configuration, default host, port, credentials, and TLS options.
5. `database/migrations/2026_11_27_000000_create_system_restore_commit_decisions_table.php`:
   - Lines 14–22: Table definition, non-unique `restore_uid` index, default status.
6. `database/migrations/2026_11_26_190000_create_system_backups_and_system_restore_audits_tables.php`:
   - Lines 39–57: Table definition, `ENUM('started', 'completed', 'failed', 'rolled_back')` constraint.

---

## 2. REVISION 6 CONTRADICTIONS & FINAL RESOLUTIONS

### 2.1 Contradiction 1: Ambiguous Post-Commit Rollback vs Attempted Client Rollback
- **Revision 6 Flaw:** In Revision 6 Section 1.3 (Case C), the proposed catch block for `UNCERTAIN` state contained:
  ```php
  if ($pdo->inTransaction()) {
      try { $pdo->rollBack(); } catch (\Throwable $rbEx) {}
  }
  ```
  And then suggested: "Even if rollback succeeds on the handle... Remains UNCERTAIN".
- **Contradiction Identified:** If commit has been invoked and throws or times out, attempting a client-side `$pdo->rollBack()` is dangerous and misleading. A successful client-side `rollBack()` on a severed or reconnected PDO handle **does NOT prove the transaction was not committed on the server**. Furthermore, invoking rollback after commit invocation creates ambiguity.
- **Final Resolution:**
  - **Single Consistent Rule:** Once `COMMITTING` has started, **no database rollback and no media rollback may ever be automatically invoked**.
  - If `$pdo->commit()` throws or fails, the state transitions irreversibly to `UNCERTAIN`.
  - The catch block executes **zero automated rollback actions**. It preserves quarantine, staging, and WAL on disk. System halts in `recovery_required` state.

### 2.2 Contradiction 2: Rollback Authorization & Unverified Success Flags
- **Revision 6 Flaw:** The code initialized `$rollbackSuccess = true;` prior to checking transaction status, risking an unverified rollback being treated as successful.
- **Final Resolution:**
  - Positive confirmation is strictly required before `rollbackQuarantine()` can be authorized:
    1. Prove commit was **never invoked** (`$commitOutcome === 'PRE_COMMIT'`).
    2. Prove transaction is **actively held** (`$inTransaction && $pdo->inTransaction()`).
    3. Initialize `$rollbackConfirmed = false`.
    4. Execute `$pdo->rollBack()`.
    5. Positively confirm rollback success (`$rollbackConfirmed = true`).
    6. If connection state, transaction state, or rollback throws, state transitions to `UNCERTAIN`. Media rollback is aborted.

### 2.3 Contradiction 3: Unsafe String Offset in Writable-Host Resolution
- **Revision 6 Flaw:** Revision 6 Section 2.1 proposed:
  ```php
  $writeHost = $config['write']['host'][0] ?? $config['write']['host'] ?? $config['host'] ?? '127.0.0.1';
  ```
  *Severe Bug:* If `$config['write']['host']` is a string (e.g. `'127.0.0.1'`), accessing `$config['write']['host'][0]` evaluates to the character `'1'` via string offset! This would corrupt the hostname to `'1'`.
- **Final Resolution:**
  - Robust type inspection must distinguish an array of hosts from a single string host.
  - No string offset shortcuts.
  - Fail closed if authoritative writable host cannot be resolved.

---

## 3. VERIFIED SOURCE FACTS VS PROPOSED SAFEGUARDS

| Component | Verified Source Fact | Proposed Hardening / Safeguard | Status |
| :--- | :--- | :--- | :---: |
| **Commit Decisions Schema** | `status` is `VARCHAR(32)` defaulting to `'COMMITTED'`. No database-level unique constraint on `restore_uid`. | `queryCommitAuthoritative()` uses `LIMIT 2` to detect duplicates; duplicate rows fail closed to `null` (`UNCERTAIN_COMMIT`). | **PROPOSED** |
| **Restore Audits Schema** | `status` is `ENUM('started', 'completed', 'failed', 'rolled_back')`. `'completed_with_warnings'` is invalid. | Post-commit cleanup warnings update status to `'completed'` and record details in `failure_reason`. | **PROPOSED** |
| **Commit Outcome** | Existing code has binary `$inTransaction`, causing pre-commit errors to look like non-transactions and post-commit errors to trigger media rollback. | Formal 4-state lifecycle (`PRE_COMMIT`, `COMMITTING`, `COMMITTED`, `UNCERTAIN`). Zero media rollback under `COMMITTED` or `UNCERTAIN`. | **PROPOSED** |
| **Rollback Execution** | Existing code attempts `rollbackQuarantine()` even if transaction commit threw or rollback failed. | Positive rollback verification: media rollback authorized ONLY if `PRE_COMMIT` and `$rollbackConfirmed === true`. | **PROPOSED** |
| **Database Connection** | `config/database.php` default `mysql` has single host/port; supports optional array/string read/write separation. | Authoritative connection resolver extracts master writable host/port/credentials/TLS safely without string offset bugs. | **PROPOSED** |
| **ZipArchive Metadata** | Unix symlink mode is `0120000` in high 16 bits of external attributes. | Scanner fails closed if `getExternalAttributesIndex()` returns `false` on non-directory entries. Rejects traversal, NUL, drive-relative paths. | **PROPOSED** |

---

## 4. FINAL COMMIT-STATE TRANSITION TABLE

The restore execution lifecycle is strictly governed by the following deterministic state machine:

```
                  +---------------------------------------+
                  |              PRE_COMMIT               |
                  |  (Ingestion, Validation, Promotion)   |
                  +-------------------+-------------------+
                                      |
                     Exception Before | Commit Invocation
                     Commit Invocation| Started
                                      v
       +------------------------------+------------------------------+
       |                                                             |
       v                                                             v
+--------------+                                             +---------------+
| NOT_COMMITTED|                                             |  COMMITTING   |
+--------------+                                             +-------+-------+
       |                                                             |
       | Positively Confirmed                                        |
       | $pdo->rollBack()                                            +---------------+
       v                                                             |               |
+----------------------+                                     $pdo->commit()  Exception /
| Media Rollback Safe: |                                     Positively      Non-True Return
| rollbackQuarantine() |                                     Returns true    |
+----------------------+                                             |               |
                                                                     v               v
                                                              +-------------+ +-------------+
                                                              |  COMMITTED  | |  UNCERTAIN  |
                                                              +------+------+ +------+------+
                                                                     |               |
                                                              Post-  |               | Fail-Closed Halt:
                                                              Commit |               | ZERO DB Rollback;
                                                              Purge  |               | ZERO Media Rollback;
                                                              Throws |               | Preserve All State.
                                                                     v               v
                                                              +-------------+ +-------------+
                                                              | Preserves   | | Operator    |
                                                              | Quarantine/ | | Triage      |
                                                              | WAL; Warning| | Required    |
                                                              +-------------+ +-------------+
```

### State Definitions & Invariants:
1. **`PRE_COMMIT`**:
   - Initial state. Tables are purged, JSONL streamed, referential integrity validated, media staged and promoted.
   - `$pdo->commit()` has **not** been called.
   - If an error occurs: transitions to `NOT_COMMITTED` candidate.
2. **`COMMITTING`**:
   - Set immediately before invoking `$pdo->commit()`.
   - **Point of No Automated Return:** Once set, automated database rollback and automated media rollback are **permanently disabled**.
3. **`COMMITTED`**:
   - Set **only and strictly after `$pdo->commit() === true`**.
   - Database commit is confirmed.
   - Zero database rollback. Zero media rollback.
   - If post-commit quarantine purge or WAL relocation fails, quarantine and WAL are preserved on disk for operator inspection. Audit status set to `'completed'`, `failure_reason` records warning.
4. **`UNCERTAIN`**:
   - Set if `$pdo->commit()` throws any exception, returns non-true, or if connection drops during commit.
   - Also set if a pre-commit `$pdo->rollBack()` throws or fails.
   - **Automated deletion strictly prohibited:** Zero database rollback, zero `rollbackQuarantine()`.
   - All quarantine directories, staging files, and active WAL journals are preserved intact.
   - Audit status set to `'failed'`, `failure_reason` records `CRITICAL_RESTORE_COMMIT_AMBIGUITY`.

---

## 5. FINAL ROLLBACK AUTHORIZATION CONDITIONS

Automated media rollback via `MediaPromotionEngine::rollbackQuarantine()` is permitted **if and only if all of the following conjunctive conditions are positively confirmed**:

```php
// CONJUNCTIVE AUTHORIZATION GATE FOR MEDIA ROLLBACK
$isRollbackAuthorized = (
    $commitOutcome === 'PRE_COMMIT' &&       // 1. Commit was NEVER invoked
    $inTransaction === true &&               // 2. Transaction flag was active
    $pdo->inTransaction() === true &&        // 3. PDO handle confirms active transaction
    $rollbackConfirmed === true              // 4. $pdo->rollBack() positively completed without throwing
);
```

### Failure Unwinding Logic in `SystemRestoreService.php`:
```php
// PROPOSED HARDENING in SystemRestoreService::restore()
$commitOutcome = 'PRE_COMMIT';
$rollbackConfirmed = false;

try {
    // ... [Purge, Ingest, Validate, Promote, Commit Decision INSERT] ...

    $commitOutcome = 'COMMITTING';
    $commitResult = $pdo->commit();

    if ($commitResult !== true) {
        $commitOutcome = 'UNCERTAIN';
        throw new RuntimeException("CRITICAL: PDO::commit() returned non-true value. Ambiguous transaction outcome.");
    }

    $commitOutcome = 'COMMITTED';
    $inTransaction = false;

    // ... [Post-commit purge, journal relocate, audit update] ...

} catch (\Throwable $e) {
    try {
        $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
    } catch (\Throwable $fkEx) {}

    // PATH A: Positively COMMITTED -> Media Rollback Prohibited
    if ($commitOutcome === 'COMMITTED') {
        Log::critical("CRITICAL: Post-commit cleanup failed for restore {$restoreUid}. Database is COMMITTED; media rollback prohibited: " . $e->getMessage());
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

    // PATH B: UNCERTAIN (Commit was attempted or rollback failed) -> Automated Rollback Prohibited
    if ($commitOutcome === 'COMMITTING' || $commitOutcome === 'UNCERTAIN') {
        $commitOutcome = 'UNCERTAIN';
        Log::critical("CRITICAL_RESTORE_COMMIT_AMBIGUITY: Error occurred during or after commit invocation for restore {$restoreUid}. Zero automated rollback allowed; preserving all state: " . $e->getMessage());

        if (isset($journal)) {
            try { $journal->close(); } catch (\Throwable $jEx) {}
        }

        try {
            if ($audit instanceof SystemRestoreAudit) {
                $audit->update([
                    'status' => 'failed',
                    'failure_reason' => 'CRITICAL_RESTORE_COMMIT_AMBIGUITY: ' . $e->getMessage(),
                ]);
            }
        } catch (\Throwable $auditEx) {}
        throw $e;
    }

    // PATH C: Pre-Commit Failure -> Execute & Confirm Database Rollback
    if ($inTransaction && $pdo->inTransaction()) {
        try {
            $pdo->rollBack();
            $rollbackConfirmed = true;
        } catch (\Throwable $rbEx) {
            $rollbackConfirmed = false;
            $commitOutcome = 'UNCERTAIN';
            Log::critical("CRITICAL: Database rollback failed for restore {$restoreUid}: " . $rbEx->getMessage());
        }
    }

    // Only if rollback was positively confirmed may media rollback proceed
    if ($rollbackConfirmed) {
        if (isset($publicQuarantine) || isset($privateQuarantine)) {
            $this->promotionEngine->rollbackQuarantine($publicQuarantine, $publicRoot, $journal ?? null, $manifest ?? null);
            $this->promotionEngine->rollbackQuarantine($privateQuarantine, $privateRoot, $journal ?? null, $manifest ?? null);
        }
        try {
            if ($audit instanceof SystemRestoreAudit) {
                $audit->update([
                    'status' => 'rolled_back',
                    'failure_reason' => $this->sanitizeErrorMessage($e->getMessage()),
                ]);
            }
        } catch (\Throwable $auditEx) {}
    } else {
        // Rollback unconfirmed -> State is UNCERTAIN, preserve files
        Log::critical("CRITICAL: Rollback unconfirmed for restore {$restoreUid}. Preserving quarantine and WAL.");
    }

    throw $e;
} finally {
    // Guaranteed extraction directory cleanup and writer lock release...
}
```

---

## 6. AUTHORITATIVE WRITABLE-HOST RESOLUTION & DIRECT PDO SETUP

### 6.1 Robust Laravel Writable-Host Resolution Logic
In Laravel database configurations, `write` can be:
- An array containing a single string: `['host' => '127.0.0.1']`.
- An array containing a list of strings: `['host' => ['10.0.0.1', '10.0.0.2']]`.
- Absent entirely, with the host at top-level: `['host' => '127.0.0.1']`.

#### Specification:
```php
// PROPOSED HARDENING in SystemRestoreCrashRecoveryService::resolveWritablePdo()
protected function resolveWritablePdo(string $connName): PDO
{
    $config = config("database.connections.{$connName}");
    if (!is_array($config)) {
        throw new RuntimeException("Database connection config '{$connName}' not found.");
    }

    if (($config['driver'] ?? '') === 'sqlite') {
        return DB::connection($connName)->getPdo();
    }

    // 1. Resolve Writable Host Safely
    $rawHost = $config['write']['host'] ?? $config['host'] ?? null;
    $host = null;

    if (is_array($rawHost)) {
        // Multi-host write pool: select first entry safely
        $host = reset($rawHost);
    } elseif (is_string($rawHost) && trim($rawHost) !== '') {
        $host = trim($rawHost);
    }

    if (empty($host) || !is_string($host)) {
        throw new RuntimeException("Failed to resolve authoritative writable host for connection '{$connName}'. Failing closed.");
    }

    // 2. Resolve Writable Port
    $rawPort = $config['write']['port'] ?? $config['port'] ?? 3306;
    $port = is_array($rawPort) ? (int) reset($rawPort) : (int) $rawPort;

    // 3. Resolve Database, Credentials, Charset
    $database = $config['database'] ?? '';
    if (empty($database)) {
        throw new RuntimeException("Database name missing in config for connection '{$connName}'. Failing closed.");
    }
    $username = $config['username'] ?? '';
    $password = $config['password'] ?? '';
    $charset = $config['charset'] ?? 'utf8mb4';

    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $database, $charset);

    // 4. Resolve Driver Options (including TLS / SSL CA)
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_TIMEOUT => 5,
    ];
    if (isset($config['options']) && is_array($config['options'])) {
        foreach ($config['options'] as $optKey => $optVal) {
            $options[$optKey] = $optVal;
        }
    }

    // 5. Connect and enforce READ COMMITTED
    $pdo = new PDO($dsn, $username, $password, $options);
    $pdo->exec("SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED");

    return $pdo;
}
```

### 6.2 Query Recovery Authority & `LIMIT 2` Execution
In `SystemRestoreCrashRecoveryService::queryCommitAuthoritative()`:
1. Obtains PDO via `$pdo = $this->resolveWritablePdo($connName);`.
2. Prepares `$stmt = $pdo->prepare("SELECT status FROM system_restore_commit_decisions WHERE restore_uid = :uid LIMIT 2");`.
3. Executes `$stmt->execute(['uid' => $restoreUid]);`.
4. Fetches `$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);`.
5. **Decisions:**
   - `empty($rows)`: Returns `false` (`NOT_COMMITTED`) strictly because the master was queried under `READ COMMITTED` and the transaction lifecycle guarantees the decision row is inserted prior to commit.
   - `count($rows) > 1`: Ambiguity detected. Logs critical error, returns `null` (`UNCERTAIN_COMMIT`).
   - Single row with `'COMMITTED'` or `'SUCCESS'`: Returns `true` (`COMMITTED`).
   - Single row with `'NOT_COMMITTED'`, `'ROLLED_BACK'`, or `'ABORTED'`: Returns `false` (`NOT_COMMITTED`).
   - Single row with any unexpected or malformed status: Returns `null` (`UNCERTAIN_COMMIT`).
   - Any query exception: Returns `null` (`UNCERTAIN_COMMIT`).

---

## 7. ZIP SCANNER FAIL-CLOSED SECURITY & UNVERIFIED ASSUMPTIONS

### 7.1 Fail-Closed Security Metadata Inspection
In `app/Console/Commands/SystemAuditArchivesCommand.php`:
```php
$opsys = null;
$attr = null;
$hasAttr = $zip->getExternalAttributesIndex($i, $opsys, $attr);

// Non-directory entries MUST have verifiable external attributes
if (!str_ends_with($entryName, '/')) {
    if (!$hasAttr || $opsys === null) {
        throw new SecurityViolationException("Security violation: Archive entry '{$entryName}' lacks verifiable external attribute metadata. Failing closed.");
    }

    if ($opsys === ZipArchive::OPSYS_UNIX) {
        $unixMode = ($attr >> 16) & 0170000;
        if ($unixMode === 0120000) { // S_IFLNK
            throw new SecurityViolationException("Security violation: Archive entry '{$entryName}' is a symbolic link. Rejection enforced.");
        }
    }
}
```

### 7.2 Exhaustive Path Sanitization Matrix
Every entry name `$entryName` is validated against:
1. **NUL Injection:** `str_contains($entryName, "\0")` $\rightarrow$ Reject.
2. **Path Traversal:** `str_contains($entryName, '..')` $\rightarrow$ Reject.
3. **Unix Absolute:** `str_starts_with($entryName, '/')` $\rightarrow$ Reject.
4. **Windows Absolute Drive:** `preg_match('/^[a-zA-Z]:[\\\\\\/]/', $entryName)` $\rightarrow$ Reject.
5. **Windows Drive-Relative:** `preg_match('/^[a-zA-Z]:[^\\\\\\/]/', $entryName)` $\rightarrow$ Reject (e.g. `C:folder/file`).
6. **Windows UNC / Network:** `str_starts_with($entryName, '\\\\') || str_starts_with($entryName, '//')` $\rightarrow$ Reject.
7. **Backslash Normalized:** `str_contains($entryName, '\\')` $\rightarrow$ Reject.

### 7.3 Unverified PHP/ZipArchive Assumptions & Mitigations
- **Assumption:** `ZipArchive::statIndex()` accurately reports uncompressed and compressed sizes.
  *Risk:* Broken or spoofed ZIP central directory headers could declare a small uncompressed size while containing large compressed data.
  *Mitigation:* The scanner relies on Sodium chunk count bounds and verifies stream output sizes during decrypted chunk streaming, terminating stream processing if cumulative bytes exceed 500 MB.
- **Assumption:** libzip handles UTF-8 entry names consistently across platforms.
  *Mitigation:* Rejects any non-printable ASCII or control characters in entry names.

---

## 8. REMAINING RISKS & BLOCKERS

1. **User Implementation Authorization:** Sub-Gate 3.3.6B remains strictly in documentation-only mode.
2. **Approval of Core Service Hardening:** User approval of the two core service modifications is required before implementation can proceed.
3. **Shadow Invariant Seed Preparation:** Shadow runner execution harness must seed the replica of invariant 3234 in `digital_inventory_pos_shadow_test` before running `SystemRestoreService::restore()`.

---

## 9. EXACT SEVEN-FILE PROPOSED ALLOWLIST

### Proposed New Files (5 Files — Strictly Sub-Gate 3.3.6B Scope):
1. `tests/Feature/ShadowDatabaseRestoreTest.php` (TEST-01: successful restore against `digital_inventory_pos_shadow_test` using shadow invariant replica).
2. `tests/Feature/RestoreFailureInjectionTest.php` (FINJ-01, FINJ-02, FINJ-04, FINJ-05).
3. `tests/Feature/RestoreCrashRecoveryFailureInjectionTest.php` (FINJ-03, FINJ-06, FINJ-07).
4. `app/Console/Commands/SystemAuditArchivesCommand.php` (Two-tier archive scanner with fail-closed ZIP metadata checks).
5. `tests/Feature/SystemArchiveForensicAuditTest.php` (Unit tests for archive scanner).

### Proposed Core Service Modifications (2 Files Only):
1. `app/Services/SystemRestoreService.php` (Implement formal 4-state commit lifecycle, positive rollback authentication, and post-commit non-rollback invariant).
2. `app/Services/SystemRestoreCrashRecoveryService.php` (Resolve writable master host safely without string offset bugs, enforce `LIMIT 2` duplicate rejection, and fail closed on unknown statuses).

*No other files or services are authorized for creation or modification.*

---

## 10. EXPLICIT STOPPING STATEMENT

**This document represents Sub-Gate 3.3.6B Technical Specification Revision 7.**
- **No implementation code has been written.**
- **No existing source files have been modified.**
- **No restore operations or failure injections have been executed.**
- **No Docker containers, networks, or volumes have been started, altered, or deleted.**
- **Zero database connections or SQL queries were executed against any database during this phase.**
- Execution has stopped. A separate, explicit authorization from the user is strictly required before any implementation work may begin.
