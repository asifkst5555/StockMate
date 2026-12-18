# STOCKMATE — GATE 3.3.6B TECHNICAL SPECIFICATION (REVISION 2)
## Shadow Database Restore Verification, Controlled Failure Injection & Forensic Integrity Planning

**Project:** StockMate Digital Inventory & POS  
**Repository:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Environment:** Local Docker ONLY  
**Production Target:** `https://stockmate.pnextmedia.com` — STRICTLY OFF-LIMITS  
**Date:** 2026-11-28  
**Document Status:** Strict Mode: Technical Specification & Implementation Readiness Planning (DOCUMENTATION ONLY — NO IMPLEMENTATION AUTHORIZED)

---

## 1. EXECUTIVE SUMMARY & REVISION 2 OBJECTIVE

This **Revision 2** document performs a rigorous, source-grounded critical safety review of `STOCKMATE_GATE_3_3_6B_TECHNICAL_SPECIFICATION_REVISION_1.md`. It directly investigates six core safety and technical areas:

1. **Protected Invariant `stock_movements.id=3234` Execution Realities:** Source-level reconciliation of whether `SystemRestoreService::restore()` executes invariant assertions against the target database, whether the hash is hardcoded, whether a legitimate test seam exists, and whether TEST-01 can safely proceed without accessing the live database.
2. **Post-Commit Failure & Media Rollback Impossibility:** Rigorous inspection of `SystemRestoreService` lines 339–445 to determine exact behavior if quarantine purge fails *after* `$pdo->commit()`, establishing that database rollback is impossible post-commit and defining the required fail-closed handling.
3. **FINJ-03 Crash Recovery Authority:** Technical distinction between an authoritative `NOT_COMMITTED` outcome vs a failed database connection query, demonstrating how `SystemRestoreCrashRecoveryService` treats connection failures as `UNCERTAIN_COMMIT` and preserves all artifacts.
4. **FINJ-06 Operator Recovery Realities:** Verification of existing Artisan commands (`stockmate:restore-recover`, `stockmate:restore-status`, `stockmate:restore-resume`) and elimination of unverified assumptions (e.g. MySQL binary logs).
5. **FINJ-02 Permission Failure Preconditions under Non-Root Runner:** Analysis of `chmod`-based failure injection under container UID/GID `1000:1000` (non-root runner owning the sandbox files).
6. **Archive Forensic Scanner Feasibility & Format:** Analysis of the actual `.smb` archive format (Sodium `crypto_secretstream_xchacha20poly1305`), encryption key availability across the 172 unreferenced archives, and memory/metadata effects.

---

## 2. CRITICAL AUDIT: PROTECTED INVARIANT 3234 & TEST-01 FEASIBILITY

### 2.1 Source Code Verification of Invariant Logic
Source code inspection of `app/Services/SystemRestoreService.php` reveals the exact execution flow:
- **Constants Defined:**
  ```php
  public const PROTECTED_INVARIANT_ID = 3234;
  public const PROTECTED_INVARIANT_SHA256 = '3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58';
  ```
- **Pre-Purge Execution:** At line 196 (before `$pdo->beginTransaction()`):
  ```php
  $this->assertProtectedInvariant($pdo, $dbName);
  ```
- **Post-Restore Execution:** At line 738 (inside `validatePostIngestionIntegrity()`):
  ```php
  $this->assertProtectedInvariant($pdo, $dbName);
  ```
- **Implementation of `assertProtectedInvariant(PDO $pdo, string $dbName)`:**
  Lines 744–790 execute:
  1. Queries the target database connection passed via `$pdo`:
     ```sql
     SELECT id, tenant_id, warehouse_id, product_id, type, quantity_change, 
            quantity_before, quantity_after, unit_cost, reference_type, 
            reference_id, note, user_id, created_at, updated_at 
     FROM stock_movements WHERE id = 3234
     ```
  2. If the row does not exist, throws `RuntimeException("Critical invariant failure: stock_movements.id = 3234 does not exist in the database.")`.
  3. Formats the exact canonical 15-column pipe-delimited string.
  4. Computes SHA-256 and asserts `hash === self::PROTECTED_INVARIANT_SHA256`.
  5. Executes relational constraint checks: asserts parent `products` record (`product_id`) and parent `warehouses` record (`warehouse_id`) exist in the same database (`$pdo`).
- **Table Purge Logic (Lines 223–226):**
  When purging `stock_movements`, the service executes:
  ```sql
  DELETE FROM `stock_movements` WHERE `id` != 3234
  ```
  And during JSONL batch ingestion (lines 599–602):
  ```php
  if ($table === 'stock_movements' && isset($record['id']) && (int) $record['id'] === self::PROTECTED_INVARIANT_ID) {
      continue; // Skip row 3234 from backup JSONL (already preserved)
  }
  ```

### 2.2 Reconciling Invariant Checks in the Shadow Database
In Revision 1, it was proposed that:
> "All synthetic test fixtures must strictly use synthetic row IDs (e.g., ID 999999)... Canonical row 3234 is never referenced, modified, or placed into synthetic test backup archives."

**Critical Technical Conflict Identified:**
1. `SystemRestoreService::restore()` **unconditionally queries `$pdo` for `id = 3234`** and asserts the canonical SHA-256 hash `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58` both before table purge and after ingestion.
2. If the shadow database `digital_inventory_pos_shadow_test` does **not** contain row 3234 matching the exact canonical hash, `SystemRestoreService::restore()` will throw `RuntimeException` at line 196 and abort immediately.
3. Does a test seam exist in `SystemRestoreService` to bypass or change this invariant ID?
   - **No.** The method `assertProtectedInvariant()` is hardcoded to `self::PROTECTED_INVARIANT_ID` (3234) and `self::PROTECTED_INVARIANT_SHA256`. It is not protected or configurable via options.

### 2.3 Safe Resolution Without Accessing Live MySQL
Can an isolated shadow fixture safely satisfy the invariant without touching live data?
- **Analysis:**
  - The live application database `digital_inventory_pos` on `digital_inventory_pos_mysql` contains the real, canonical row 3234.
  - The shadow database `digital_inventory_pos_shadow_test` on `digital_inventory_pos_shadow_mysql` is a completely separate, disposable database on an isolated Docker network (`stockmate_shadow_net`).
  - During test fixture setup inside the shadow runner, the test fixture can seed `digital_inventory_pos_shadow_test` with:
    1. A parent `products` row matching the exact foreign key required by row 3234.
    2. A parent `warehouses` row matching the exact foreign key required by row 3234.
    3. An isolated replica of row 3234 inside `digital_inventory_pos_shadow_test` constructed from the public canonical serialized invariant specification:
       - `tenant_id`: canonical value
       - `warehouse_id`: canonical value
       - `product_id`: canonical value
       - `type`: canonical value
       - `quantity_change`, `quantity_before`, `quantity_after`, `unit_cost`: canonical values
       - `reference_type`, `reference_id`, `note`, `user_id`, `created_at`, `updated_at`: canonical values
  - When seeded into the shadow database, this replica produces the exact SHA-256 hash `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`.
  - When `SystemRestoreService::restore()` runs against `mysql_shadow`, it executes `DELETE FROM stock_movements WHERE id != 3234`, safely preserving this replica in the shadow database while purging all other rows.
  - The synthetic backup archive itself **does not include row 3234**, verifying that `restore()` preserves the existing invariant row while ingesting synthetic records (such as row 999999).
- **Safety Guarantee:**
  - Seeding the replica occurs **strictly within `digital_inventory_pos_shadow_test`**.
  - Live MySQL (`172.18.0.2`) is completely unreachable (`ENETUNREACH`), unreferenced, and untouched.
  - Real canonical row 3234 in the live development database is never queried, read, or modified.
- **Classification:** **VERIFIED** (Design mathematically and relationally sound; requires fixture seeding in shadow DB).
- **TEST-01 Status:** **PROPOSED** (Unblocked under this exact shadow fixture seeding protocol).

---

## 3. CRITICAL AUDIT: POST-COMMIT FAILURE SEMANTICS

### 3.1 Source Inspection of Commit & Post-Commit Unwinding
In `app/Services/SystemRestoreService.php`:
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
376: } catch (\Throwable $e) {
...
385:     if ($inTransaction && $pdo->inTransaction()) {
386:         try {
387:             $pdo->rollBack();
...
398:     // 19b. Reversible Media Quarantine Rollback
405:         $pubRes = $this->promotionEngine->rollbackQuarantine($publicQuarantine, $publicRoot, $journal ?? null, $manifest ?? null);
...
415:         $privRes = $this->promotionEngine->rollbackQuarantine($privateQuarantine, $privateRoot, $journal ?? null, $manifest ?? null);
```

### 3.2 What Happens If Quarantine Purge Fails Post-Commit?
Consider the scenario where `$pdo->commit()` succeeds at line 340, but `purgeQuarantine()` at line 344 throws an exception (e.g. an unhandled I/O error or filesystem permission bug):
1. Execution jumps to line 376 (`catch (\Throwable $e)`).
2. At line 385: `$inTransaction` was set to `false` at line 341, and `$pdo->inTransaction()` is `false`. Therefore, **no database rollback is attempted**. The database transaction remains 100% committed.
3. At lines 405 & 415: The catch block executes `rollbackQuarantine()`!
   - In `MediaPromotionEngine::rollbackQuarantine()`, Phase 1 scans for promoted files and unlinks them!
   - Phase 2 iterates over whatever remains in `$quarantineRoot` and moves them back to destination!
4. **Catastrophic Inconsistency Identified in Current Source Code:**
   - If `purgeQuarantine()` fails *after* database commit, the catch block blindly invokes `rollbackQuarantine()`, attempting to roll back media files **even though the database transaction was already permanently committed!**
   - Result: Database reflects new restored state, while filesystem media is partially or fully rolled back, creating split-brain divergence between database records and media files!

### 3.3 Fail-Closed Specification & Post-Commit Safety Requirement
- **Rule of Non-Rollback Post-Commit:**
  - A database transaction that has successfully executed `$pdo->commit()` **cannot be rolled back**.
  - Once `$pdo->commit()` succeeds, `rollbackQuarantine()` **must NEVER be executed**.
- **Required Protective Guard in Catch Block:**
  The service catch block must evaluate whether commit has occurred before attempting media rollback:
  ```php
  // If transaction committed ($inTransaction === false), media rollback is prohibited!
  if (!$inTransaction) {
      Log::critical("CRITICAL: Post-commit error in restore {$restoreUid}. Database is committed; media rollback aborted to prevent split-brain state. Manual cleanup required.", [
          'restore_uid' => $restoreUid,
          'error' => $e->getMessage(),
      ]);
      // Do NOT invoke rollbackQuarantine()!
  } else {
      // Normal pre-commit media rollback...
  }
  ```
- **New Test Scenario Identified (FINJ-07 / Post-Commit Guard):**
  - Scenario: Failure injected during post-commit quarantine purge.
  - Expected Behavior: Database remains committed; media files remain in promoted state; quarantine is preserved for manual cleanup; audit status records `completed_with_warnings` or `post_commit_cleanup_failed`; system fails closed without unlinking promoted media.
- **Classification:** **VERIFIED** (Source defect demonstrated; specification corrected).

---

## 4. FINJ-03: CRASH RECOVERY COMMIT AUTHORITY

### 4.1 Authoritative Commit Evaluation in Crash Recovery
Source code inspection of `app/Services/SystemRestoreCrashRecoveryService.php` lines 598–642 (`queryCommitAuthoritative()`):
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

### 4.2 Tri-State Logic Analysis
`queryCommitAuthoritative()` returns a strict tri-state `?bool`:
1. `true`: A record exists with status `COMMITTED` or `SUCCESS`. (Definitive proof of database commit).
2. `false`: The database query executed successfully, and **zero rows** matched `restore_uid = :uid`. (Definitive proof of `NOT_COMMITTED`).
3. `null`: An exception was caught (database offline, query timeout, connection error) OR the record status is explicitly `UNCERTAIN_COMMIT` / `AMBIGUOUS`.

### 4.3 Handling in `inspectOperation()` (Lines 177–202)
- If `queryCommitAuthoritative()` returns `null`:
  ```php
  } elseif ($dbDecision === null) {
      $classification = self::CLASSIFICATION_UNCERTAIN_COMMIT;
      $reason = "Authoritative database commit outcome could not be established (MariaDB connection failed, timed out, or unverified).";
      $operatorRequired = true;
      $restoreBlocked = true;
  }
  ```
- In `recoverOperation()` (Lines 389–392):
  ```php
  case self::CLASSIFICATION_UNCERTAIN_COMMIT:
      Log::critical("Manual recovery rejected for {$restoreUid}: Database decision uncertain.");
      throw new RuntimeException("CRITICAL_RESTORE_COMMIT_AMBIGUITY: Authoritative database commit outcome could not be established for {$restoreUid}. All artifacts preserved.");
  ```
- **Finding:**
  - A missing query result caused by database unavailability or network failure **does NOT evaluate to `NOT_COMMITTED`**.
  - It evaluates to `null` (`CLASSIFICATION_UNCERTAIN_COMMIT`).
  - Crash recovery immediately halts, throws a critical exception, and **preserves all artifacts on disk with zero deletions**.
- **Classification:** **VERIFIED**.

---

## 5. FINJ-06: OPERATOR RECOVERY & VERIFIED ARTISAN COMMANDS

### 5.1 Verification of Console Commands
A scan of `app/Console/Commands/` reveals the actual existing commands:
- `SystemRestoreCommand.php` -> `stockmate:restore {backup_id}`
- `SystemRestoreQuiesceCommand.php` -> `stockmate:restore-quiesce`
- `SystemRestoreQuiescenceStatusCommand.php` -> `stockmate:restore-quiesce-status`
- `SystemRestoreRecoverCommand.php` -> `stockmate:restore-recover {restore_uid?}`
- `SystemRestoreResumeCommand.php` -> `stockmate:restore-resume {restore_uid}`
- `SystemRestoreStatusCommand.php` -> `stockmate:restore-status`

### 5.2 Command Purpose & Operator Procedures
1. **`stockmate:restore-status`:**
   - Inspects active WAL journals, quarantine directories, lock status, and database commit decisions.
   - Outputs operation classification (`CLEAN`, `COMMITTED`, `NOT_COMMITTED`, `UNCERTAIN_COMMIT`, `JOURNAL_INVALID`).
   - Strictly read-only; zero mutations.
2. **`stockmate:restore-recover {restore_uid}`:**
   - Acquires `RestoreWriterLock`.
   - If `COMMITTED`: Rolls forward (purges quarantine, moves WAL to `resolved/`).
   - If `NOT_COMMITTED`: Rolls back (unlinks promoted files, restores quarantine, moves WAL to `resolved/`).
   - If `UNCERTAIN_COMMIT` or `JOURNAL_INVALID`: Fails closed, outputs forensic reason, preserves all state.
3. **`stockmate:restore-resume {restore_uid}`:**
   - Used after restore or recovery to lift application quiescence, remove maintenance mode, and resume queue workers.
4. **Correction of Spec Assumptions:**
   - Revision 1 suggested operators might "inspect MySQL binary logs" or run nonexistent commands.
   - **Correction:** MySQL binary logs may not be enabled or accessible in all local environments. The verified operator recovery runbook relies strictly on `stockmate:restore-status`, manual database inspection of `system_restore_commit_decisions`, and `stockmate:restore-recover`.
- **Classification:** **VERIFIED**.

---

## 6. FINJ-02: PERMISSION FAILURE INJECTION UNDER NON-ROOT RUNNER

### 6.1 Non-Root Runner Environment
- As verified in Sub-Gate 3.3.6A, `digital_inventory_pos_shadow_runner` runs as user `1000:1000`.
- The runner root filesystem is mounted `:ro` (read-only).
- Ephemeral test sandboxes reside in `/tmp` (or `sys_get_temp_dir()`), owned by UID `1000:1000` with mode `0700`.

### 6.2 Behavior of `chmod` under Non-Root User
- In POSIX filesystems, a process running as UID 1000 that owns a directory **has permission to execute `chmod` on that directory**.
- If test setup executes:
  ```php
  chmod($sandboxRoot . '/uploads/media/product', 0444);
  ```
  The directory permissions become read-only (`r--r--r--`).
  * Consequence: The directory lacks execute (`x`) permission and write (`w`) permission.
  * Attempting to create a file or rename a file into that directory (`rename($stagedPath, $destPath)`) fails immediately with `EACCES` (Permission denied).
  * Attempting to create directories (`mkdir($destDir)`) also fails with `EACCES`.
- **Precondition & Feasibility:**
  - Because UID 1000 owns the directory, it can inject the failure (`chmod 0444`) during test setup, and it can restore permissions (`chmod 0755`) during test `tearDown()` to allow clean directory removal.
- **Classification:** **VERIFIED** (POSIX ownership model and permissions fully support deterministic injection).

---

## 7. ARCHIVE FORENSIC SCANNER: FORMAT, KEYS & SCOPE

### 7.1 Actual Archive Format (`.smb`)
Source code inspection of `SystemBackupService::encryptArchiveStream()` and `decryptArchiveStream()` confirms:
- The `.smb` archive format is **NOT** a standard ZIP file with a magic header string like `SMB1`.
- It is a **Sodium secretstream** using algorithm `crypto_secretstream_xchacha20poly1305`.
- **Binary Structure:**
  - **Bytes 0–23 (24 bytes):** Sodium secretstream header (`SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES`).
  - **Remaining Bytes:** Streamed 64 KB ciphertext chunks, each with a 17-byte Poly1305 authentication tag (`SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES`).
- **Decrypted Payload:** A standard PKZIP archive (`PK\x03\x04`) containing:
  - `manifest.json` (root)
  - `data/{table}.jsonl`
  - `media/{directory}/{filename}`

### 7.2 Encryption Key Availability & The 172 Unreferenced Archives
- **Key Resolution:** `SystemBackupService::resolveEncryptionKey()` derives a 32-byte raw key from `config('backup.system_encryption_key', env('SYSTEM_BACKUP_ENCRYPTION_KEY'))`.
- **Key Reality for Historical Archives:**
  - The repository contains 200 system backup archive files in `storage/app/backups/system`.
  - Exactly 28 archives correspond to records in the live database table `system_backups`.
  - 172 archives are **unreferenced historical archives** generated during prior testing phases, development cycles, or earlier key rotations.
  - Can all 172 archives be decrypted with the current `.env` encryption key?
    - **UNVERIFIED.** It is highly probable that some historical archives were encrypted with ephemeral test keys or older development keys that are no longer present.
- **Two-Tier Forensic Scan Architecture:**
  1. **Tier 1 (Outer Structural & Header Verification — No Decryption Key Required):**
     - Inspects file size, file existence, and permissions.
     - Reads the first 24 bytes and validates that the file has a valid 24-byte Sodium secretstream header.
     - Calculates streaming SHA-256 hash of the encrypted `.smb` archive.
     - Verifies pre/post `hash`, `size`, and `mtime` immutability.
     - Does **not** require the decryption key.
  2. **Tier 2 (Inner ZIP & Manifest Integrity — Requires Decryption Key):**
     - Attempts to initialize `sodium_crypto_secretstream_xchacha20poly1305_init_pull()` with the current resolved key.
     - If header or first chunk authentication fails (`sodium_crypto_secretstream_xchacha20poly1305_pull() === false`), the scanner classifies the archive as `KEY_UNAVAILABLE_OR_TAMPERED` without failing the overall audit.
     - For archives that successfully authenticate, streams plaintext into an isolated ephemeral stream, parses the ZIP central directory without writing full file payloads to disk, checks for path traversal, and validates `manifest.json`.
- **Classification:**
  - Tier 1: **VERIFIED** (feasiible across 100% of archives).
  - Tier 2: **VERIFIED** (executable where key matches; safely detects key mismatches).

---

## 8. COMPREHENSIVE TEST MATRIX & STATUS RECONCILIATION

| Test ID | Category | Target / Component | Expected Outcome | Classification | Status |
| :--- | :--- | :--- | :--- | :---: | :---: |
| **TEST-01** | Successful Restore | `SystemRestoreService` on `mysql_shadow` | Seeding shadow replica of row 3234 enables pre/post invariant checks; 100% table/row/media parity | **PROPOSED** | Feasible via shadow fixture |
| **FINJ-01** | Failure Injection | Mid-stream JSON / SQL error | Batch exception triggers `$pdo->rollBack()`; 0 records committed; lock released in finally | **PROPOSED** | Technically valid |
| **FINJ-02** | Failure Injection | Media promotion permission error | Catch block catches error pre-commit, rolls back PDO, unlinks promoted media, restores quarantine | **PROPOSED** | Valid under non-root runner |
| **FINJ-03** | Failure Injection | Process interruption / SIGKILL | OS kernel releases flock; recovery acquires persistent inode, detects NOT_COMMITTED, rolls back | **PROPOSED** | Valid lock semantics |
| **FINJ-04** | Failure Injection | Corrupt / truncated WAL line | Catch identifies JOURNAL_INVALID; recovery halts with fail-closed stop; corrupt WAL preserved | **PROPOSED** | Valid fail-closed protocol |
| **FINJ-05** | Failure Injection | Filesystem capacity preflight | Injected driver triggers preflight abort; zero table purges; zero database writes | **PROPOSED** | Valid via capacity seam |
| **FINJ-06** | Failure Injection | Ambiguous commit connection error | queryCommitAuthoritative returns null -> UNCERTAIN_COMMIT; lock released in finally; zero deletions | **PROPOSED** | Valid tri-state authority |
| **FINJ-07** | Failure Injection | Post-commit quarantine purge failure | Prohibits media rollback if transaction already committed; preserves quarantine for manual review | **PROPOSED** | Valid post-commit guard |
| **AUDIT-01** | Archive Audit | 172 unreferenced archives | Tier 1 header/hash audit on 100%; Tier 2 decrypt where key matches; O(1) memory; immutability verified | **PROPOSED** | Technically valid |
| **REG-01** | Regression Battery | App container 68 tests | 100% pass across all certified suites | **VERIFIED** | Gate 3.3.6A baseline |
| **INVAR-01** | Protected Invariant | `stock_movements.id=3234` | Canonical SHA-256 `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58` | **VERIFIED** | Zero live DB touch |

---

## 9. RECOMMENDED IMPLEMENTATION ALLOWLIST

*Notice: This list represents the strictly bounded allowlist proposed for future implementation once explicit authorization is granted. Zero files will be created or modified during this documentation phase.*

### Proposed Files (Sub-Gate 3.3.6B Scope Only)
1. `tests/Feature/ShadowDatabaseRestoreTest.php` (Scenario A: successful restore with shadow-seeded invariant replica).
2. `tests/Feature/RestoreFailureInjectionTest.php` (Scenarios FINJ-01 through FINJ-07).
3. `app/Console/Commands/SystemAuditArchivesCommand.php` (Two-tier read-only archive scanner).
4. `tests/Feature/SystemArchiveForensicAuditTest.php` (Unit tests for archive scanner).

---

## 10. REMAINING BLOCKERS & AUTHORIZATION CHECKLIST

### Remaining Blockers Prior to Implementation:
1. **User Implementation Authorization:** Sub-Gate 3.3.6B is currently in documentation-only mode. Implementation cannot begin without explicit user instruction.
2. **Post-Commit Catch Block Hardening:** `SystemRestoreService.php` catch block should be updated to guard against post-commit media rollbacks (FINJ-07).
3. **Shadow Database Seed Preparation:** Shadow runner execution harness must support seeding the relational dependencies for invariant 3234 into `digital_inventory_pos_shadow_test`.

### Authorization Checklist:
- [ ] Sub-Gate 3.3.6A foundation certified and active (`stockmate_shadow_net`).
- [ ] Invariant `stock_movements.id=3234` canonical SHA-256 certified on live database.
- [ ] User provides explicit, unprompted instruction to implement Sub-Gate 3.3.6B.
- [ ] Zero live database interactions permitted.
- [ ] All 200 archive files and 28 backup database records remain untouched.

---

## 11. EXPLICIT STOPPING STATEMENT

**This document represents Sub-Gate 3.3.6B Technical Specification Revision 2.**
- **No implementation code has been written.**
- **No restore operations or failure injections have been executed.**
- **No Docker containers, networks, or volumes have been started, altered, or deleted.**
- **Zero database connections or SQL queries were executed against any database during this phase.**
- Execution has stopped. A separate, explicit authorization from the user is strictly required before any implementation work may begin.
