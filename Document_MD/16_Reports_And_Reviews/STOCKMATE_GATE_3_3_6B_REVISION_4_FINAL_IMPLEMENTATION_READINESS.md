# STOCKMATE — GATE 3.3.6B REVISION 4 FINAL IMPLEMENTATION READINESS
## Shadow Database Restore Verification, Failure Injection & Forensic Scanner Specification

**Project:** StockMate Digital Inventory & POS  
**Repository:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Environment:** Local Docker ONLY  
**Production Target:** `https://stockmate.pnextmedia.com` — STRICTLY OFF-LIMITS  
**Date:** 2026-11-28  
**Document Status:** Strict Mode: Technical Specification & Implementation Readiness (DOCUMENTATION ONLY — NO IMPLEMENTATION AUTHORIZED)

---

## 1. COMMIT DECISION SCHEMA & QUERY STATUS VERIFICATION

### 1.1 Verified Source Facts (Database Schema & Model)
- **Migration Inspection:**
  From `database/migrations/2026_11_27_000000_create_system_restore_commit_decisions_table.php`:
  ```php
  Schema::create('system_restore_commit_decisions', function (Blueprint $table) {
      $table->id();
      $table->string('restore_uid', 64)->index();
      $table->string('status', 32)->default('COMMITTED')->index();
      $table->timestamp('decided_at', 6)->nullable();
      $table->json('metadata')->nullable();
      $table->timestamps();
  });
  ```
  *Analysis:* The column `status` is a `VARCHAR(32)`, not an ENUM.
- **Active Codebase Inserts & References:**
  - `SystemRestoreService.php` (line 329):
    ```sql
    INSERT INTO system_restore_commit_decisions (restore_uid, status, decided_at, metadata, created_at, updated_at) 
    VALUES (:uid, 'COMMITTED', NOW(6), :meta, NOW(), NOW())
    ```
    *Fact:* `COMMITTED` is the **only status currently inserted by application restore code**.
  - `SystemRestoreCrashRecoveryService.php` (line 624):
    ```php
    $stmt = $pdo->prepare("SELECT status FROM system_restore_commit_decisions WHERE restore_uid = :uid LIMIT 1");
    // Checks for 'COMMITTED', 'SUCCESS', 'UNCERTAIN_COMMIT', 'AMBIGUOUS'
    ```
    *Fact:* No other codebase files insert or update `system_restore_commit_decisions`. Statuses like `'ABORTED'`, `'ROLLED_BACK'`, or `'NOT_COMMITTED'` are not currently written to this table by any service.

### 1.2 Evaluation of "Zero Rows Found" in `queryCommitAuthoritative()`
- **Question:** Under every relevant restore lifecycle, does a successful authoritative query returning zero rows safely mean `NOT_COMMITTED`?
- **Lifecycle Analysis:**
  1. *Stage 1 (Preflight to Pre-Commit):* A restore begins, purges tables, ingests JSONL rows, stages media, and promotes media into destination. **Throughout all these steps, zero rows exist in `system_restore_commit_decisions`.**
  2. *Stage 2 (Commit Insertion):* Line 329 executes the `INSERT INTO system_restore_commit_decisions ... VALUES ('COMMITTED')` **inside** the PDO transaction.
  3. *Stage 3 (Transaction Commit):* Line 340 executes `$pdo->commit()`.
  4. *Case A — Process Interruption Pre-Commit:* If the process terminates abruptly (SIGKILL, crash) at any point prior to line 340, the transaction was rolled back by the database server upon connection termination. A subsequent crash recovery query executes with isolation level `READ COMMITTED` and finds **zero rows**.
     *Conclusion for Case A:* Finding zero rows accurately and safely proves that the restore transaction never committed.
  5. *Case B — Querying After Commit Failure:* If `$pdo->commit()` failed and rolled back, the inserted row was rolled back with the transaction. Zero rows exist.
     *Conclusion for Case B:* Finding zero rows accurately proves `NOT_COMMITTED`.
  6. *Case C — Querying an Invalid or Stale UID:* If crash recovery queries an unknown UID, zero rows exist.
- **Verified Lifecycle Invariant:** Because the `system_restore_commit_decisions` row is inserted strictly inside the uncommitted transaction, finding zero rows on a verified healthy database connection **guarantees that no commit ever occurred**.
- **Crucial Safety Condition:** Zero rows = `NOT_COMMITTED` is safe **only if the query itself succeeded cleanly without errors, timeouts, or disconnection**. If the query threw any exception, the outcome is `UNCERTAIN_COMMIT`.

### 1.3 Proposed Source Hardening for `SystemRestoreCrashRecoveryService.php`
To prevent unknown or malformed status strings from evaluating to `false`, the status check must be hardened:
```php
// PROPOSED HARDENING in SystemRestoreCrashRecoveryService::queryCommitAuthoritative()
public function queryCommitAuthoritative(string $restoreUid): ?bool
{
    try {
        // [Connection setup with READ COMMITTED...]
        $stmt = $pdo->prepare("SELECT status FROM system_restore_commit_decisions WHERE restore_uid = :uid LIMIT 1");
        $stmt->execute(['uid' => $restoreUid]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        // 1. Authoritative query succeeded; zero rows exist -> conclusively NOT_COMMITTED
        if ($row === false) {
            return false;
        }

        $status = (string) ($row['status'] ?? '');

        // 2. Conclusively COMMITTED
        if ($status === 'COMMITTED' || $status === 'SUCCESS') {
            return true;
        }

        // 3. Conclusively NOT_COMMITTED (explicit terminal abort)
        if ($status === 'NOT_COMMITTED' || $status === 'ROLLED_BACK' || $status === 'ABORTED') {
            return false;
        }

        // 4. Any unexpected, malformed, empty, or ambiguous status fails closed
        Log::warning("queryCommitAuthoritative encountered unexpected status '{$status}' for UID {$restoreUid}. Failing closed to UNCERTAIN_COMMIT.");
        return null;
    } catch (\Throwable $e) {
        Log::error("Failed to authoritatively query system_restore_commit_decisions: " . $e->getMessage());
        return null; // Database error fails closed
    }
}
```
- **Status:** **PROPOSED** (Classified under Proposed Modifications Allowlist).

---

## 2. POST-COMMIT FAILURE SAFETY & AUDIT SCHEMA COMPATIBILITY

### 2.1 Verified Source Facts (`SystemRestoreService::restore()`)
- In existing source code lines 339–353:
  ```php
  339: // 18. Transaction Commit
  340: $pdo->commit();
  341: $inTransaction = false;
  342: 
  343: // 18b. Purge Quarantine on Successful Commit
  344: $this->promotionEngine->purgeQuarantine($publicQuarantine);
  345: $this->promotionEngine->purgeQuarantine($privateQuarantine);
  346: $journal->close();
  347: $this->relocateJournalToResolved($journalPath, $restoreUid);
  ...
  352: $audit->update([ 'status' => 'completed', ... ]);
  ```
- **Catch Block Behavior (Lines 376–470):**
  - If line 344 (`purgeQuarantine`), line 347 (`relocateJournalToResolved`), or line 352 (`audit->update`) throws an exception, execution jumps to line 376 (`catch (\Throwable $e)`).
  - Lines 405 & 415 in the catch block currently call `MediaPromotionEngine::rollbackQuarantine()`.
  - **Defect Confirmed:** The existing code attempts media rollback even after `$pdo->commit()` succeeded.

### 2.2 Audit Table Schema Reality (`completed_with_warnings` is INVALID)
- In `database/migrations/2026_11_26_190000_create_system_backups_and_system_restore_audits_tables.php` line 48:
  ```php
  $table->enum('status', ['started', 'completed', 'failed', 'rolled_back'])->default('started');
  ```
- **Critical Schema Fact:**
  - The column `system_restore_audits.status` is a strict MySQL `ENUM('started', 'completed', 'failed', 'rolled_back')`.
  - Status `'completed_with_warnings'` is **NOT a valid enum value**! Attempting to update `status` to `'completed_with_warnings'` will trigger a MySQL error (`Data truncated for column 'status'`).
- **Correction:**
  - For post-commit cleanup failures, `status` must be set to `'completed'`.
  - The warning/failure details must be recorded in `failure_reason`:
    ```php
    'status' => 'completed',
    'failure_reason' => 'POST_COMMIT_WARNING: Post-commit cleanup failed: ' . $e->getMessage() . '. Database committed; quarantine preserved for manual triage.',
    ```
  - This strictly complies with the existing database schema without requiring new migrations.

### 2.3 Proposed Post-Commit Guard Implementation
In `app/Services/SystemRestoreService.php`:
```php
// PROPOSED HARDENING in SystemRestoreService::restore()
$databaseCommitted = false;

// ... [Inside try block] ...
$pdo->commit();
$databaseCommitted = true;
$inTransaction = false;

// ... [Post-commit purge, journal relocate, audit update] ...

} catch (\Throwable $e) {
    try {
        $pdo->exec("SET FOREIGN_KEY_CHECKS = 1");
    } catch (\Throwable $fkEx) {}

    // PATH A: Database committed successfully -> MEDIA ROLLBACK IS PROHIBITED
    if ($databaseCommitted) {
        Log::critical("CRITICAL: Post-commit failure in restore {$restoreUid}. Database is committed; media rollback aborted to prevent split-brain state: " . $e->getMessage(), [
            'restore_uid' => $restoreUid,
            'db' => $dbName,
        ]);

        // Quarantine and active WAL remain preserved on disk for manual operator triage.
        // Audit update failure wrapped in nested try/catch so it cannot mask the original exception:
        try {
            if ($audit instanceof SystemRestoreAudit) {
                $audit->update([
                    'status' => 'completed',
                    'failure_reason' => 'POST_COMMIT_WARNING: Cleanup failed: ' . $e->getMessage(),
                ]);
            }
        } catch (\Throwable $auditEx) {
            Log::error("Failed to update restore audit post-commit: " . $auditEx->getMessage());
        }

        throw $e;
    }

    // PATH B: Pre-commit failure -> Safe Transaction & Media Rollback
    if ($inTransaction && $pdo->inTransaction()) {
        try {
            $pdo->rollBack();
            $rollbackSuccess = true;
        } catch (\Throwable $rbEx) {
            $rollbackSuccess = false;
        }
    }

    // Unwind quarantine only if pre-commit media promotion was attempted
    if (isset($publicQuarantine) || isset($privateQuarantine)) {
        // [Existing rollbackQuarantine calls...]
    }

    // [Standard failure audit update...]
    throw $e;
} finally {
    // [Guaranteed temporary extraction directory cleanup...]
    // Guaranteed release of RestoreWriterLock persistent flock:
    try {
        $this->writerLock->release();
    } catch (\Throwable $lockEx) {}
}
```
- **Status:** **PROPOSED** (Classified under Proposed Modifications Allowlist).

---

## 3. ARCHIVE FORENSIC SCANNER SAFETY & SPECIFICATION

### 3.1 Verified Source Facts (Backup Writer & Sodium Stream Framing)
Inspection of `SystemBackupService::encryptArchiveStream()` (lines 923–955) confirms:
- **Header Generation:**
  ```php
  [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($key);
  fwrite($outHandle, $header);
  ```
  *Length:* Exactly 24 bytes (`SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES`).
- **Chunk Framing:**
  Reads plaintext chunks of 65,536 bytes (`self::ENCRYPTION_CHUNK_SIZE`).
  Pushes chunk into Sodium stream. Output chunk length is plaintext size + 17 bytes (`SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES`).
- **Tag Framing:**
  Intermediate chunks use `SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE`.
  Terminal chunk uses `SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL`.
- **Decryption Pull:**
  `sodium_crypto_secretstream_xchacha20poly1305_pull($state, $chunk)` returns `[$plainChunk, $tag]` or `false` on authentication failure.

### 3.2 Secure Scanner Design & Safeguards
The proposed scanner command `app/Console/Commands/SystemAuditArchivesCommand.php` must implement the following non-negotiable safety rules:

1. **Read-Only Handle on Original Files:**
   - Opens original archives strictly with `fopen($archivePath, 'rb')`.
   - Never writes to, renames, unlinks, or touches the original files.
   - Asserts pre/post `hash_file('sha256')`, `filesize()`, and `filemtime()` parity.
2. **Preflight Disk Space Assertion:**
   - Before decrypting any archive into temporary inspection storage, queries `FilesystemCapacityService` to assert that available space on `/tmp` exceeds $2.0 \times$ archive file size.
   - If capacity is insufficient, skips extraction and classifies as `SKIPPED_CAPACITY_LIMIT`.
3. **Secure Ephemeral Storage & Mode 0600:**
   - Creates temporary inspection files using:
     ```php
     $tempPlainPath = sys_get_temp_dir() . '/stockmate_inspect_' . bin2hex(random_bytes(16)) . '.tmp';
     $fh = fopen($tempPlainPath, 'x+b'); // O_EXCL creation
     chmod($tempPlainPath, 0600);
     ```
4. **Guaranteed Cleanup in Finally:**
   - Every decrypted temp file is tracked in an explicit cleanup stack and unlinked in a guaranteed `finally` block:
     ```php
     finally {
         if (file_exists($tempPlainPath)) {
             @unlink($tempPlainPath);
         }
     }
     ```
5. **Inner ZIP Zip-Bomb & Traversal Protection:**
   - Checks total entry count in ZIP central directory (`$zip->numFiles <= 100000`).
   - Asserts cumulative uncompressed size does not exceed 500 MB (`MAX_UNCOMPRESSED_SIZE`).
   - Asserts individual entry ratio does not exceed 50:1.
   - Rejects any entry containing `../`, `..\`, leading `/`, or absolute path prefixes.
   - Rejects any symlink entries (`is_link`).
6. **Rigorous Cryptographic Classification:**
   - **STRUCTURAL_VALID:** File size $\ge 24$ bytes and valid header length. (Non-cryptographic).
   - **AUTHENTICATED_COMPLETE:** All chunks successfully verified via Poly1305 MAC, terminal chunk carries `TAG_FINAL`, ZIP central directory parses cleanly, manifest checksums match.
   - **AUTHENTICATION_FAILED:** MAC validation failed on pull. Indistinguishable between incorrect decryption key and tampered ciphertext.
   - **TRUNCATED_STREAM:** Stream ended before `TAG_FINAL` was encountered.
   - **CORRUPT_ZIP:** Ciphertext authenticated, but decrypted payload is not a valid ZIP file.

---

## 4. SHADOW INVARIANT CLARIFICATION: REAL CANONICAL VS SHADOW REPLICA

| Property | Real Canonical Record | Shadow Test Replica |
| :--- | :--- | :--- |
| **Location** | Live MySQL (`digital_inventory_pos_mysql`) | Shadow MySQL (`digital_inventory_pos_shadow_mysql`) |
| **Database** | `digital_inventory_pos` | `digital_inventory_pos_shadow_test` |
| **Network** | `digital-inventory-with-pos_default` | `stockmate_shadow_net` (`internal: true`) |
| **Record Identity** | `stock_movements.id = 3234` | `stock_movements.id = 3234` |
| **Hash Fingerprint** | `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58` | `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58` |
| **Origin** | Real business transaction history | Synthetically seeded by test fixture from public specification |
| **Live Interaction** | **STRICTLY PROHIBITED (Zero queries, zero reads)** | Local disposable test data only |

- **Fact:** The synthetic replica is created solely to satisfy the hardcoded assertion in `SystemRestoreService::assertProtectedInvariant()` inside the disposable test database. The real live record is never accessed.

---

## 5. FINAL TEST IMPLEMENTATION READINESS CLASSIFICATION

| Test ID | Category | Target / Component | Readiness Classification | Dependency / Blocker |
| :--- | :--- | :--- | :--- | :--- |
| **TEST-01** | Successful Restore | `SystemRestoreService` on `mysql_shadow` | **READY FOR FUTURE IMPLEMENTATION** | Shadow database schema migration and fixture seeding of invariant replica. |
| **FINJ-01** | Ingestion Failure | Mid-stream JSON/SQL error | **READY FOR FUTURE IMPLEMENTATION** | Synthetic fixture with malformed row 5. |
| **FINJ-02** | Permission Failure | Media promotion permission error | **READY FOR FUTURE IMPLEMENTATION** | Sandbox `chmod 0444` under non-root runner UID 1000. |
| **FINJ-03** | Abrupt Interruption | Abrupt process SIGKILL | **BLOCKED BY SOURCE HARDENING** | Requires hardening in `SystemRestoreCrashRecoveryService::queryCommitAuthoritative()`. |
| **FINJ-04** | WAL Inconsistency | Corrupt / truncated WAL line | **READY FOR FUTURE IMPLEMENTATION** | Injected corrupt trailing byte sequence in WAL. |
| **FINJ-05** | Capacity Rejection | Storage capacity preflight rejection | **READY FOR FUTURE IMPLEMENTATION** | Injected driver on `FilesystemCapacityService`. |
| **FINJ-06** | Ambiguous Decision | Ambiguous commit connection drop | **BLOCKED BY SOURCE HARDENING** | Requires hardening in `SystemRestoreCrashRecoveryService::queryCommitAuthoritative()`. |
| **FINJ-07** | Post-Commit Error | Quarantine purge failure post-commit | **BLOCKED BY SOURCE HARDENING** | Requires `$databaseCommitted` guard in `SystemRestoreService::restore()`. |
| **AUDIT-01**| Archive Audit | 172 unreferenced archives | **READY FOR FUTURE IMPLEMENTATION** | Multi-stage streaming scanner CLI command. |
| **REG-01** | Regression Battery | App container 68 tests | **VERIFIED** | Gate 3.3.6A certified baseline. |
| **INVAR-01** | Canonical Invariant | Live `stock_movements.id=3234` | **VERIFIED** | Live DB completely untouched. |

---

## 6. FINAL EXACT IMPLEMENTATION & MODIFICATION ALLOWLIST

### 6.1 Proposed New Implementation Files (5 Files — Strictly Sub-Gate 3.3.6B Scope)
1. `tests/Feature/ShadowDatabaseRestoreTest.php` (TEST-01: successful restore against `digital_inventory_pos_shadow_test`).
2. `tests/Feature/RestoreFailureInjectionTest.php` (FINJ-01, FINJ-02, FINJ-04, FINJ-05).
3. `tests/Feature/RestoreCrashRecoveryFailureInjectionTest.php` (FINJ-03, FINJ-06, FINJ-07).
4. `app/Console/Commands/SystemAuditArchivesCommand.php` (Multi-stage read-only archive scanner CLI).
5. `tests/Feature/SystemArchiveForensicAuditTest.php` (Unit tests for archive scanner).

### 6.2 Proposed Modifications to Existing Core Services (2 Files Only)
1. `app/Services/SystemRestoreService.php`:
   - Introduce `$databaseCommitted = false` flag set immediately after `$pdo->commit()`.
   - Add post-commit guard in catch block to prohibit `rollbackQuarantine()` once `$databaseCommitted === true`.
   - Record post-commit warnings in `failure_reason` while setting status to `'completed'` (preserving schema ENUM validity).
2. `app/Services/SystemRestoreCrashRecoveryService.php`:
   - Harden `queryCommitAuthoritative()` with exhaustive status classification so unknown, unexpected, or malformed statuses fail closed to `null` (`UNCERTAIN_COMMIT`).

*No other files or services are authorized for creation or modification. No scheduler modifications (`Kernel.php`), no migrations, and no tenant store restore modifications.*

---

## 7. REMAINING BLOCKERS & AUTHORIZATION CHECKLIST

### Remaining Blockers Prior to Implementation:
1. **User Implementation Authorization:** Sub-Gate 3.3.6B is currently in documentation-only mode.
2. **User Approval of Core Service Hardening:** User must explicitly approve the two targeted modifications in `SystemRestoreService.php` and `SystemRestoreCrashRecoveryService.php` before FINJ-03, FINJ-06, and FINJ-07 can be executed.

### Pre-Implementation Authorization Checklist:
- [ ] Sub-Gate 3.3.6A foundation certified and active (`stockmate_shadow_net`).
- [ ] Invariant `stock_movements.id=3234` canonical SHA-256 certified on live database.
- [ ] User provides explicit instruction to implement Sub-Gate 3.3.6B.
- [ ] Proposed 5 new files and 2 service modifications explicitly approved.
- [ ] Zero live database interactions permitted.
- [ ] All 200 system backup archive files and 28 backup database records remain untouched.

---

## 8. EXPLICIT STOPPING STATEMENT

**This document represents Sub-Gate 3.3.6B Technical Specification Revision 4.**
- **No implementation code has been written.**
- **No existing source files have been modified.**
- **No restore operations or failure injections have been executed.**
- **No Docker containers, networks, or volumes have been started, altered, or deleted.**
- **Zero database connections or SQL queries were executed against any database during this phase.**
- Execution has stopped. A separate, explicit authorization from the user is strictly required before any implementation work may begin.
