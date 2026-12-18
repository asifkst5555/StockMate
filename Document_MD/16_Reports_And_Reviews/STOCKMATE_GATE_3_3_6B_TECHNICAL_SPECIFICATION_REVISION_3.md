# STOCKMATE — GATE 3.3.6B TECHNICAL SPECIFICATION (REVISION 3)
## Shadow Database Restore Verification, Controlled Failure Injection & Forensic Integrity Planning

**Project:** StockMate Digital Inventory & POS  
**Repository:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Environment:** Local Docker ONLY  
**Production Target:** `https://stockmate.pnextmedia.com` — STRICTLY OFF-LIMITS  
**Date:** 2026-11-28  
**Document Status:** Strict Mode: Technical Specification & Implementation Readiness Planning (DOCUMENTATION ONLY — NO IMPLEMENTATION AUTHORIZED)

---

## 1. EXECUTIVE SUMMARY & REVISION 3 CONTEXT

Following the safety and architecture reviews in Revisions 1 and 2, this **Revision 3** document establishes exact technical correctness across five critical dimensions:

1. **Exhaustive Commit Authority Status Classification:** Audits the exact implementation of `SystemRestoreCrashRecoveryService::queryCommitAuthoritative()`. Corrects the flawed assumption that any non-committed row returns `false` safely. Establishes the requirement that unknown, unexpected, malformed, or missing rows must evaluate to fail-closed classifications (`UNCERTAIN_COMMIT`), and identifies required source hardening in `queryCommitAuthoritative()`.
2. **Explicit Database Commit Guard (`$databaseCommitted`):** Replaces reliance on `!$inTransaction` with an explicit, positive boolean flag `$databaseCommitted = false` that is set to `true` strictly after `$pdo->commit()` returns without throwing. Details the exact failure paths (pre-commit, commit failure, post-commit cleanup failure), guaranteeing that media rollback is permanently prohibited once the database transaction has committed.
3. **Multi-Stage Cryptographic Archive Verification:** Deconstructs archive inspection into five discrete cryptographic layers (length/magic, header parsing/state initialization, authenticated chunk streaming, final-tag verification, and inner ZIP/manifest validation). Prohibits treating outer header presence as cryptographic validity.
4. **Shadow Invariant Grounding:** Formally separates the real canonical record `stock_movements.id=3234` in the live development database from an isolated synthetic replica seeded exclusively within the shadow database `digital_inventory_pos_shadow_test`. Reaffirms zero live database access.
5. **Final Implementation Readiness & Classification:** Evaluates each test scenario and establishes a separate proposed source modification allowlist for the necessary service hardening prior to test execution.

---

## 2. CRITICAL AUDIT: COMMIT AUTHORITY STATUS CLASSIFICATION

### 2.1 Actual Source Implementation of `queryCommitAuthoritative()`
In `app/Services/SystemRestoreCrashRecoveryService.php` lines 624–640:
```php
624: $stmt = $pdo->prepare("SELECT status FROM system_restore_commit_decisions WHERE restore_uid = :uid LIMIT 1");
625: $stmt->execute(['uid' => $restoreUid]);
626: $row = $stmt->fetch(PDO::FETCH_ASSOC);
627: 
628: if ($row && ($row['status'] === 'COMMITTED' || $row['status'] === 'SUCCESS')) {
629:     return true;
630: }
631: 
632: if ($row && ($row['status'] === 'UNCERTAIN_COMMIT' || $row['status'] === 'AMBIGUOUS')) {
633:     return null;
634: }
635: 
636: return false;
637: } catch (\Throwable $e) {
638:     Log::error("Failed to authoritatively query system_restore_commit_decisions: " . $e->getMessage());
639:     return null;
640: }
```

### 2.2 Critical Vulnerability Identified in Existing Logic
The existing code returns `false` at line 636 for **two distinct cases**:
1. When `$row` is `false` (no matching row exists for `$restoreUid`).
2. When `$row` exists, but its `status` is **any unexpected, unknown, or corrupted string** (e.g. `'PENDING'`, `'IN_PROGRESS'`, `'FAILED'`, `''`, `'CRASHED'`, or garbage text) that is neither `COMMITTED`/`SUCCESS` nor `UNCERTAIN_COMMIT`/`AMBIGUOUS`!

**Consequence of Existing Flaw:**
If an unknown or corrupted status string exists in `system_restore_commit_decisions`, `queryCommitAuthoritative()` returns `false`. In `inspectOperation()`, a return value of `false` causes the operation to be classified as `CLASSIFICATION_NOT_COMMITTED`. Then, `recoverOperation()` executes `executeRollBack()`, unlinking promoted files and restoring quarantine.
**This violates fail-closed security:** An unrecognized or corrupt status string must **never** be assumed to mean `NOT_COMMITTED`!

### 2.3 Required Exhaustive Status Classification Specification
To guarantee fail-closed security, `queryCommitAuthoritative()` must adhere to an exhaustive decision matrix:

| Query / Database Result | Exact Row `status` Value | Tri-State Return | Crash Recovery Classification | Recovery Action |
| :--- | :--- | :---: | :--- | :--- |
| **Exception Thrown** (disconnect, timeout, table missing) | N/A | `null` | `CLASSIFICATION_UNCERTAIN_COMMIT` | **FAIL-CLOSED HALT** (zero deletion) |
| **Query Succeeds** | `'COMMITTED'` or `'SUCCESS'` | `true` | `CLASSIFICATION_COMMITTED` | Execute Roll-Forward |
| **Query Succeeds** | `'ABORTED'`, `'ROLLED_BACK'`, `'NOT_COMMITTED'` | `false` | `CLASSIFICATION_NOT_COMMITTED` | Execute Rollback |
| **Query Succeeds (Zero Rows Found)** | `false` (no record exists) | `false` | `CLASSIFICATION_NOT_COMMITTED` | Execute Rollback (no decision recorded) |
| **Query Succeeds** | `'UNCERTAIN_COMMIT'` or `'AMBIGUOUS'` | `null` | `CLASSIFICATION_UNCERTAIN_COMMIT` | **FAIL-CLOSED HALT** (zero deletion) |
| **Query Succeeds** | *Any other value* (e.g. `NULL`, `''`, `'PENDING'`, unknown) | `null` | `CLASSIFICATION_UNCERTAIN_COMMIT` | **FAIL-CLOSED HALT** (zero deletion) |

### 2.4 Proposed Source Hardening for `SystemRestoreCrashRecoveryService.php`
Before FINJ-03 and FINJ-06 can be certified as fully resilient, `queryCommitAuthoritative()` must be hardened:
```php
// PROPOSED HARDENING in SystemRestoreCrashRecoveryService::queryCommitAuthoritative()
if ($row === false) {
    // Verified authoritative query executed; no commit decision record was ever inserted
    return false;
}

$status = (string) ($row['status'] ?? '');

if (in_array($status, ['COMMITTED', 'SUCCESS'], true)) {
    return true;
}

if (in_array($status, ['ABORTED', 'ROLLED_BACK', 'NOT_COMMITTED'], true)) {
    return false;
}

// Any other status (including UNCERTAIN_COMMIT, AMBIGUOUS, PENDING, or unknown) fails closed
return null;
```
- **Status:** **PROPOSED** (Source modification required prior to full FINJ authorization).

---

## 3. CRITICAL AUDIT: POST-COMMIT GUARD & EXPLICIT DATABASE COMMIT STATE

### 3.1 Why Relying on `!$inTransaction` Is Insufficient
In `SystemRestoreService::restore()`:
```php
$inTransaction = true;
// ...
$pdo->commit();
$inTransaction = false;
```
Relying solely on `!$inTransaction` in the catch block to infer a successful commit is fragile:
1. If an exception occurs *before* `$pdo->beginTransaction()` (e.g., during preflight, decryption, extraction, or topological sort), `$inTransaction` is still `false`.
2. In that case, `!$inTransaction` evaluates to `true`, even though **no commit ever happened**.
3. If the catch block checks `if (!$inTransaction) { /* assume committed */ }`, it would mistakenly believe a pre-transaction preflight failure was a committed restore!

### 3.2 Explicit Positive State: `$databaseCommitted`
The restore lifecycle must track an explicit, dedicated boolean flag:
```php
$databaseCommitted = false;
```
- **Initialization:** `$databaseCommitted = false` at method entry.
- **Set Point:** Set to `true` **immediately and strictly after `$pdo->commit()` returns without throwing**:
  ```php
  $pdo->commit();
  $databaseCommitted = true;
  $inTransaction = false;
  ```
- **Guaranteed Invariant:** If `$pdo->commit()` throws a `PDOException` (e.g., deadlock, disk full, connection severed during commit), `$databaseCommitted` remains `false`.

### 3.3 Complete Matrix of Failure Paths & Unwinding Behaviors

```
+===================================================================================================================+
| RESTORE PIPELINE STAGES & EXCEPTION UNWINDING MATRIX                                                               |
+-----------------------+--------------------+---------------------+------------------------------------------------+
| Failure Stage         | $inTransaction     | $databaseCommitted  | Catch Unwinding Action                         |
+-----------------------+--------------------+---------------------+------------------------------------------------+
| Preflight / Extract   | false              | false               | Staging clean; Lock released in finally.       |
| Ingestion / Validation| true               | false               | $pdo->rollBack(); Media rollback prohibited    |
|                       |                    |                     | (promotion not yet reached).                   |
| Media Promotion Error | true               | false               | $pdo->rollBack(); rollbackQuarantine();        |
|                       |                    |                     | Unlinks promoted media; restores quarantine.   |
| $pdo->commit() Throws | true (or dropped)  | false               | Attempt $pdo->rollBack(); rollbackQuarantine();|
|                       |                    |                     | Preserves WAL; marks rolled_back / failed.     |
| Post-Commit Purge     | false              | true                | ROLLBACK PROHIBITED! Preserves quarantine;     |
| (Quarantine / WAL)    |                    |                     | Preserves WAL; Audit: warning / operator req.  |
+-----------------------+--------------------+---------------------+------------------------------------------------+
```

### 3.4 Post-Commit Catch Block Behavior Specification
When an exception is caught in `SystemRestoreService::restore()`:
```php
} catch (\Throwable $e) {
    try {
        $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
    } catch (\Throwable $fkEx) {}

    // PATH A: Database was already committed successfully
    if ($databaseCommitted) {
        Log::critical("CRITICAL: Post-commit failure in restore {$restoreUid}. Database is committed; media rollback is strictly prohibited to prevent split-brain state. Manual operator cleanup required: " . $e->getMessage(), [
            'restore_uid' => $restoreUid,
            'db' => $dbName,
        ]);

        // Do NOT call $pdo->rollBack() (already committed)
        // Do NOT call $this->promotionEngine->rollbackQuarantine() (media must remain promoted!)
        // Preserve active quarantine and WAL on disk for manual operator inspection

        if ($audit instanceof SystemRestoreAudit) {
            $audit->update([
                'status' => 'completed_with_warnings',
                'failure_reason' => 'Post-commit cleanup failed: ' . $e->getMessage() . '. Database committed; quarantine preserved.',
            ]);
        }
    } 
    // PATH B: Pre-commit failure (database not committed)
    else {
        if ($inTransaction && $pdo->inTransaction()) {
            try {
                $pdo->rollBack();
                $rollbackSuccess = true;
            } catch (\Throwable $rbEx) {
                $rollbackSuccess = false;
            }
        }

        // Execute reversible media rollback only if media promotion was attempted
        if (isset($publicQuarantine) || isset($privateQuarantine)) {
            $this->promotionEngine->rollbackQuarantine($publicQuarantine, $publicRoot, $journal ?? null, $manifest ?? null);
            $this->promotionEngine->rollbackQuarantine($privateQuarantine, $privateRoot, $journal ?? null, $manifest ?? null);
        }

        // Normal failure audit update...
    }
} finally {
    // Guaranteed cleanup and lock release...
}
```
- **Classification:** **PROPOSED** (Source hardening required for `SystemRestoreService.php`).

---

## 4. ARCHIVE FORENSIC SCANNER: MULTI-STAGE CRYPTOGRAPHIC VERIFICATION

### 4.1 Cryptographic Anatomy of StockMate `.smb` Archives
The `.smb` file is an authenticated cryptographic stream produced by `sodium_crypto_secretstream_xchacha20poly1305`. A rigorous scanner must distinguish five distinct validation stages:

```
+===================================================================================================================+
| ARCHIVE CRYPTOGRAPHIC VERIFICATION TIERS                                                                          |
+-------------------------------------------------------------------------------------------------------------------+
| Stage 1: File Size & Header Presence (>= 24 bytes)                                                                |
|          -> Verifies physical file exists, is readable, and meets minimum 24-byte header length.                 |
|          -> STATUS: Non-cryptographic structural check only. (Does NOT prove validity).                         |
+-------------------------------------------------------------------------------------------------------------------+
| Stage 2: Secretstream Initialization                                                                             |
|          -> Calls sodium_crypto_secretstream_xchacha20poly1305_init_pull($header, $key).                          |
|          -> Requires the 32-byte raw key. Header derivation initializes internal state cipher.                  |
|          -> STATUS: Cryptographic setup. (Does NOT verify ciphertext integrity).                                 |
+-------------------------------------------------------------------------------------------------------------------+
| Stage 3: Authenticated Chunk Streaming & Poly1305 Tag Verification                                               |
|          -> Loops over 64 KB + 17 byte ciphertext chunks.                                                         |
|          -> sodium_crypto_secretstream_xchacha20poly1305_pull($state, $chunk) validates Poly1305 MAC.            |
|          -> If MAC fails: Throws authentication error. (Indistinguishable: wrong key vs corrupted ciphertext).   |
+-------------------------------------------------------------------------------------------------------------------+
| Stage 4: Secretstream Final-Tag Verification                                                                     |
|          -> Asserts that the final chunk carried tag SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL.     |
|          -> Detects truncation: an archive cut short mid-stream will fail this final-tag check!                  |
+-------------------------------------------------------------------------------------------------------------------+
| Stage 5: Inner ZIP Central Directory & Manifest Validation                                                       |
|          -> Plaintext parsed in memory / bounded temp stream.                                                     |
|          -> Validates ZIP headers, checks every file path for traversal (../), verifies manifest.json structure. |
+===================================================================================================================+
```

### 4.2 Key Mismatch vs Ciphertext Tampering
In authenticated symmetric stream ciphers (Poly1305 AEAD):
- Decrypting with an **incorrect key** produces a MAC authentication failure on chunk 1.
- Decrypting a **tampered/corrupted ciphertext chunk** with the correct key also produces a MAC authentication failure on that chunk.
- **Mathematical Fact:** Without an external cryptographic identity assertion, a MAC failure cannot distinguish an invalid decryption key from tampered ciphertext.
- **Scanner Classification:** The scanner must classify this outcome as `AUTHENTICATION_FAILED (KEY_MISMATCH_OR_CORRUPTION)`.

### 4.3 Isolated Temporary Storage for Central-Directory Parsing
- To avoid unbounded memory usage while inspecting multi-gigabyte historical archives:
  - The scanner must **never** decompress entire archives into RAM or persistent project folders.
  - Plaintext stream is directed to an ephemeral, isolated temp file in `/tmp/stockmate_audit_{uuid}.tmp`.
  - PHP `ZipArchive::open()` parses central directory headers directly from this temp file.
  - Once headers and `manifest.json` are inspected, `/tmp/stockmate_audit_{uuid}.tmp` is immediately unlinked.
- **Classification:** **PROPOSED** (Technical specification complete and verified).

---

## 5. SHADOW INVARIANT CLARIFICATION: REAL CANONICAL VS SHADOW REPLICA

To eliminate any potential misunderstanding regarding database records:
1. **The Real Canonical Record:**
   - Resides exclusively in the live development database `digital_inventory_pos` on container `digital_inventory_pos_mysql`.
   - Identified by `stock_movements.id = 3234`.
   - Certified SHA-256: `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`.
   - **Boundary:** STRICTLY OFF-LIMITS. Zero connections, zero queries, zero exports, zero reads, zero writes.
2. **The Shadow Test Replica:**
   - Seeded exclusively within `digital_inventory_pos_shadow_test` on `digital_inventory_pos_shadow_mysql` via the isolated test fixture runner on `stockmate_shadow_net`.
   - Constructed using the published canonical column values from the invariant specification.
   - It is an **isolated synthetic replica** created solely to allow `SystemRestoreService::restore()`'s hardcoded pre/post invariant assertions to pass inside the shadow database.
   - It is **never** copied from the live database. Live MySQL is never queried to generate it.
- **Classification:** **VERIFIED**.

---

## 6. FINAL IMPLEMENTATION READINESS & TEST CLASSIFICATION

Each planned test and verification scenario is classified based on current codebase dependencies:

| Test ID | Category | Target / Component | Implementation Readiness Classification | Required Prerequisites |
| :--- | :--- | :--- | :--- | :--- |
| **TEST-01** | Successful Restore | `SystemRestoreService` on `mysql_shadow` | **READY FOR FUTURE IMPLEMENTATION** | Shadow database schema migration and fixture seeding of invariant replica. |
| **FINJ-01** | Failure Injection | Mid-stream JSON/SQL error | **READY FOR FUTURE IMPLEMENTATION** | Synthetic fixture with malformed row 5. |
| **FINJ-02** | Failure Injection | Media promotion permission error | **READY FOR FUTURE IMPLEMENTATION** | Sandbox `chmod 0444` under non-root runner UID 1000. |
| **FINJ-03** | Failure Injection | Abrupt process SIGKILL | **BLOCKED BY SOURCE HARDENING** | Requires proposed hardening in `SystemRestoreCrashRecoveryService::queryCommitAuthoritative()`. |
| **FINJ-04** | Failure Injection | Corrupt / truncated WAL line | **READY FOR FUTURE IMPLEMENTATION** | Injected corrupt trailing byte sequence in WAL. |
| **FINJ-05** | Failure Injection | Storage capacity preflight rejection | **READY FOR FUTURE IMPLEMENTATION** | Injected driver on `FilesystemCapacityService`. |
| **FINJ-06** | Failure Injection | Ambiguous commit connection drop | **BLOCKED BY SOURCE HARDENING** | Requires proposed hardening in `SystemRestoreCrashRecoveryService::queryCommitAuthoritative()`. |
| **FINJ-07** | Failure Injection | Post-commit quarantine purge failure | **BLOCKED BY SOURCE HARDENING** | Requires proposed `$databaseCommitted` guard in `SystemRestoreService::restore()`. |
| **AUDIT-01**| Archive Audit | 172 unreferenced archives | **READY FOR FUTURE IMPLEMENTATION** | Multi-stage streaming scanner CLI command. |
| **REG-01** | Regression Battery | App container 68 tests | **VERIFIED** | Gate 3.3.6A certified baseline. |
| **INVAR-01** | Protected Invariant | Canonical `stock_movements.id=3234` | **VERIFIED** | Live DB completely untouched. |

---

## 7. PROPOSED IMPLEMENTATION & MODIFICATION ALLOWLIST

*Notice: This list represents the proposed scope for future implementation once explicit authorization is granted. Zero files will be created or modified during this documentation phase.*

### 7.1 Proposed New Files (Sub-Gate 3.3.6B Scope Only)
1. `tests/Feature/ShadowDatabaseRestoreTest.php` (Scenario A: successful restore against `digital_inventory_pos_shadow_test`).
2. `tests/Feature/RestoreFailureInjectionTest.php` (Scenarios FINJ-01, FINJ-02, FINJ-04, FINJ-05).
3. `tests/Feature/RestoreCrashRecoveryFailureInjectionTest.php` (Scenarios FINJ-03, FINJ-06, FINJ-07).
4. `app/Console/Commands/SystemAuditArchivesCommand.php` (Multi-stage read-only archive scanner).
5. `tests/Feature/SystemArchiveForensicAuditTest.php` (Unit tests for archive scanner).

### 7.2 Proposed Modifications to Existing Core Services (Separate Modification Allowlist)
1. `app/Services/SystemRestoreService.php` (Add explicit `$databaseCommitted` flag and post-commit catch guard to prevent split-brain media rollback).
2. `app/Services/SystemRestoreCrashRecoveryService.php` (Harden `queryCommitAuthoritative()` with exhaustive status classification so unknown status fails closed to `UNCERTAIN_COMMIT`).

---

## 8. REMAINING BLOCKERS & AUTHORIZATION CHECKLIST

### Remaining Blockers:
1. **User Implementation Authorization:** Sub-Gate 3.3.6B remains strictly in documentation-only mode. No implementation work is authorized.
2. **Review of Proposed Source Hardening:** The user must explicitly approve the two proposed service modifications in `SystemRestoreService.php` and `SystemRestoreCrashRecoveryService.php` before FINJ-03, FINJ-06, and FINJ-07 can be executed.

### Pre-Implementation Authorization Checklist:
- [ ] Sub-Gate 3.3.6A foundation certified and active (`stockmate_shadow_net`).
- [ ] User provides explicit, unprompted instruction to implement Sub-Gate 3.3.6B.
- [ ] Proposed source modifications in Section 7.2 reviewed and explicitly approved.
- [ ] Zero live database interactions permitted.
- [ ] All 200 system backup archive files and 28 backup database records remain untouched.

---

## 9. EXPLICIT STOPPING STATEMENT

**This document represents Sub-Gate 3.3.6B Technical Specification Revision 3.**
- **No implementation code has been written.**
- **No existing source files have been modified.**
- **No restore operations or failure injections have been executed.**
- **No Docker containers, networks, or volumes have been started, altered, or deleted.**
- **Zero database connections or SQL queries were executed against any database during this phase.**
- Execution has stopped. A separate, explicit authorization from the user is strictly required before any implementation work may begin.
