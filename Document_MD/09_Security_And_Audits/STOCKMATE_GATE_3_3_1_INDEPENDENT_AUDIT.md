# STOCKMATE — GATE 3.3.1 INDEPENDENT SECURITY AUDIT REPORT
## Recovery CLI & Unresolved Restore Detection

**Audit Date:** 2026-11-27  
**Project:** `digital-inventory-with-pos`  
**Auditor Mode:** Strictly Independent Source Code, Test Execution, and Concurrency Audit  
**Target Environment:** Local Docker Container (`digital_inventory_pos_app`, MariaDB `digital_inventory_pos_mysql`)  
**Production Access:** None (Hostinger untouched)  
**Overall Verdict:** **PASS — APPROVED FOR GATE 3.3.2**  
**Protected Invariant Status:** `stock_movements.id = 3234` is **100% INTACT AND PRESERVED**

---

## 1. Executive Summary & Verdict

This independent audit conducted a strictly read-only inspection and verification of the **Gate 3.3.1 (Recovery CLI & Unresolved Restore Detection)** implementation.

All source code files, tests, and execution logs were independently analyzed against the fourteen (14) mandatory audit requirements specified in the Gate 3.3.1 authorization. 

### Final Verdict: **PASS — APPROVED FOR GATE 3.3.2**
The implementation authentically fulfills all recovery, locking, journal integrity, and preflight blocking safety requirements. The recovery status CLI is strictly read-only, recovery execution is strictly restricted to CLI with exclusive locking, journal verification uses streaming O(1) memory validation, preflight blocking functions deterministically on real artifacts, and row `stock_movements.id = 3234` remains completely untouched.

---

## 2. Item-by-Item Verification of Audit Scope

---

### Item 1: `stockmate:restore-status` is Strictly Read-Only
- **Source Files & Methods:** `app/Console/Commands/SystemRestoreStatusCommand.php`, `app/Services/SystemRestoreCrashRecoveryService.php::getRecoveryStatus()`, `MediaPromotionJournal::inspectJournal()`.
- **Evidence:**
  1. `SystemRestoreStatusCommand::handle()` invokes only `getRecoveryStatus()` and formats output (or emits JSON). It contains zero calls to `File::delete`, `unlink`, `rmdir`, `DB::update`, `DB::delete`, or write streams.
  2. `MediaPromotionJournal::inspectJournal()` opens files with mode `'rb'` (read-only binary) and performs no writes.
  3. `RestoreWriterLock` check in `getRecoveryStatus()` inspects metadata via `file_get_contents()` and tests non-blocking lock availability by temporarily testing `flock(LOCK_EX | LOCK_NB)` and immediately releasing with `flock(LOCK_UN)`.
  4. **Test 12 Evidence:** In `SystemRestoreRecoveryCliAndPreflightTest::test_12_status_command_performs_zero_mutations`, SHA-256 hashes of the WAL journal and all quarantine files were computed before and after running the status command. Computed hashes were identical (`$journalHashBefore === $journalHashAfter`, `$fileHashBefore === $fileHashAfter`).
- **Severity:** Informational / Verified.
- **Conclusion:** **PASS**. Command is guaranteed non-mutating.

---

### Item 2: `stockmate:restore-recover` is CLI-Only
- **Source Files & Methods:** `app/Console/Commands/SystemRestoreRecoverCommand.php::handle()`, `routes/api.php`, `routes/sadmin.php`, `routes/web.php`.
- **Evidence:**
  1. Line 40 of `SystemRestoreRecoverCommand.php` explicitly checks:
     ```php
     if (php_sapi_name() !== 'cli' && !app()->runningInConsole()) {
         $this->error("Restore recovery can only be executed via the Artisan command-line interface.");
         return Command::FAILURE;
     }
     ```
  2. **Test 19 Evidence:** In `test_19_recovery_cannot_be_triggered_over_http`, HTTP POST requests were sent to `/stockmate/restore-recover`, `/api/restore-recover`, `/sadmin/restore-recover`, `/restore-recover`, `/stockmate/restore-status`, `/api/restore-status`, and `/sadmin/restore-status`. All returned HTTP 404 (Not Found).
  3. Inspection of `app/Console/Kernel.php` confirms no scheduled cron triggers recovery.
  4. Inspection of service providers confirms no boot hooks invoke recovery.
- **Severity:** High / Verified.
- **Conclusion:** **PASS**. Recovery cannot be triggered by external web traffic, scheduled jobs, queue workers, or boot hooks.

---

### Item 3: Verification of All Six Classifications
- **Source Files & Methods:** `app/Services/SystemRestoreCrashRecoveryService.php::inspectOperation()`.
- **Evidence:** All six required states are modeled as class constants and tested:
  1. `CLEAN`: Zero unresolved restore artifacts on disk. Verified in Test 1.
  2. `COMMITTED`: Valid WAL + authoritative MariaDB decision confirms `COMMITTED`. Verified in Test 2.
  3. `NOT_COMMITTED`: Valid WAL + authoritative MariaDB decision confirms absence of commit. Verified in Test 3.
  4. `UNCERTAIN_COMMIT`: MariaDB connection failure or timeout returns `null`. Verified in Test 4.
  5. `JOURNAL_INVALID`: Journal contains sequence gaps, truncated JSON, or HMAC signature mismatch. Verified in Tests 5, 6, and 7.
  6. `INCOMPLETE`: Orphan quarantine or staging directory exists without a valid WAL. Verified in Tests 8, 9, and 10.
- **Severity:** High / Verified.
- **Conclusion:** **PASS**. State machine covers all operational conditions.

---

### Item 4: Full WAL Sequence and HMAC Validation
- **Source Files & Methods:** `app/Services/MediaPromotionJournal.php::inspectJournal()`.
- **Evidence:**
  1. Validates `seq` begins at 1 and increments monotonically without gaps (`$record['seq'] !== $expectedSeq`).
  2. Validates previous hash chain: first entry must have `prev_hash` equal to 64 zeros (`0000...0000`), subsequent entries must match the HMAC of the preceding entry (`$record['prev_hash'] !== $expectedPrevHash`).
  3. Validates cryptographic signature: computes `hash_hmac('sha256', $canonicalJson, $hmacSecret)` on canonical JSON (excluding the `hmac` property) and compares using timing-safe `hash_equals()`.
  4. Streaming O(1) memory: reads line-by-line via `fgets($handle, 65536)` without accumulating array elements in memory, safely processing multi-hundred-megabyte journals.
- **Severity:** Critical / Verified.
- **Conclusion:** **PASS**. Cryptographic HMAC and sequence verification is sound.

---

### Item 5: Missing WAL with Existing Quarantine/Staging Classified as Unresolved
- **Source Files & Methods:** `app/Services/SystemRestoreCrashRecoveryService.php::inspectOperation()`.
- **Evidence:**
  ```php
  elseif (!$hasJournal && ($hasPublicQuarantine || $hasPrivateQuarantine || $hasStaging)) {
      $classification = self::CLASSIFICATION_INCOMPLETE;
      $reason = "Orphaned quarantine or staging artifacts exist without a valid WAL journal.";
      $operatorRequired = true;
      $restoreBlocked = true;
  }
  ```
  Verified in Tests 8, 9, and 10. The system refuses to assume a clean state when directories linger on disk without a journal.
- **Severity:** High / Verified.
- **Conclusion:** **PASS**.

---

### Item 6: Multiple Restore UIDs Independently Classified
- **Source Files & Methods:** `app/Services/SystemRestoreCrashRecoveryService.php::scanArtifacts()`, `getRecoveryStatus()`.
- **Evidence:**
  `scanArtifacts()` uses regex matching on directory entries (`/restore_(.+)\.wal/`, `/\.quarantine_(.+)/`, `/staging_media_(.+)/`, `/temp_restore_(.+)/`) to collect all unique UIDs and construct independent diagnostic entries.
  - Verified in Test 11 with multiple mock UIDs.
  - Verified in live environment: `stockmate:restore-status` successfully discovered and individually classified 35 existing test WAL files in `storage/app/private/journals/`.
- **Severity:** Medium / Verified.
- **Conclusion:** **PASS**.

---

### Item 7: Preflight Blocks Unresolved Artifacts & Permits Clean State
- **Source Files & Methods:** `app/Services/SystemRestorePreflightService.php::runPreflight()`.
- **Evidence:**
  1. Preflight Step 0:
     ```php
     $unresolved = $this->crashRecoveryService->detectUnresolvedRestores($encryptionKey);
     if (!empty($unresolved)) {
         throw new RuntimeException("System restore preflight blocked: Unresolved restore operations detected in system...");
     }
     ```
  2. Verified in Test 22: Preflight throws `RuntimeException` containing the unresolved restore UID and classification.
  3. Verified in Test 23: Preflight check returns empty array when the environment is clean.
  4. **Live Verification in Local Container:** When tested against real storage containing orphaned test journals, preflight threw:
     `System restore preflight blocked: Unresolved restore operations detected in system (UID: 'rest_07ab62c4-ebe2-425c-b6b8-83c095c313a7', Classification: NOT_COMMITTED). Authoritative database decision confirms no commit. Run 'php artisan stockmate:restore-status' and 'php artisan stockmate:restore-recover' before attempting a new restore.`
- **Severity:** Critical / Verified.
- **Conclusion:** **PASS**. Fully blocks unsafe overwrites.

---

### Item 8: UNCERTAIN_COMMIT Never Triggers Rollback, Roll-Forward, or Purge
- **Source Files & Methods:** `app/Services/SystemRestoreCrashRecoveryService.php::recoverOperation()`.
- **Evidence:**
  ```php
  case self::CLASSIFICATION_UNCERTAIN_COMMIT:
      Log::critical("Manual recovery rejected for {$restoreUid}: Database decision uncertain.");
      throw new RuntimeException("CRITICAL_RESTORE_COMMIT_AMBIGUITY: Authoritative database commit outcome could not be established for {$restoreUid}. All artifacts preserved.");
  ```
  Verified in Test 15: When a database connection error occurs, `recoverOperation()` throws `CRITICAL_RESTORE_COMMIT_AMBIGUITY`. Post-exception assertions confirm the quarantine directory, quarantined files, and WAL journal are 100% preserved.
- **Severity:** Critical / Verified.
- **Conclusion:** **PASS**. Strictly fails closed.

---

### Item 9: Invalid/Truncated Journals Preserve All Forensic Artifacts
- **Source Files & Methods:** `app/Services/SystemRestoreCrashRecoveryService.php::recoverOperation()`.
- **Evidence:**
  ```php
  case self::CLASSIFICATION_JOURNAL_INVALID:
      Log::critical("Manual recovery rejected for {$restoreUid}: Journal is invalid or corrupted.");
      throw new RuntimeException("Cannot recover restore '{$restoreUid}': Journal is invalid or corrupted ({$inspection['reason']}). Artifacts preserved for forensic analysis.");
  ```
  Verified in Test 16: Throws `RuntimeException` without modifying or deleting any files or journals.
- **Severity:** Critical / Verified.
- **Conclusion:** **PASS**. Preserves evidence.

---

### Item 10: COMMITTED and NOT_COMMITTED Recovery Are Genuinely Idempotent
- **Source Files & Methods:** `app/Services/SystemRestoreCrashRecoveryService.php::recoverOperation()`.
- **Evidence:**
  1. On initial run for `COMMITTED`: purges quarantine, removes staging/temp directories, and archives active journal to `journals/resolved/restore_{uid}.wal`. Status: `STATE_ROLLED_FORWARD`. Verified in Test 13.
  2. On initial run for `NOT_COMMITTED`: moves files from quarantine back to original destination using `engine->rollbackQuarantine()`, purges quarantine, and archives journal. Status: `STATE_ROLLED_BACK`. Verified in Test 14.
  3. On repeated run (Test 17): detects that active journal and quarantine no longer exist, and returns `action_taken => 'ALREADY_RESOLVED'` with `classification => 'CLEAN'`, performing zero mutations and throwing no errors.
- **Severity:** High / Verified.
- **Conclusion:** **PASS**. Perfectly idempotent.

---

### Item 11: Recovery Acquires Shared Persistent RestoreWriterLock
- **Source Files & Methods:** `app/Services/SystemRestoreCrashRecoveryService.php::recoverOperation()`.
- **Evidence:**
  1. Line 255: `$this->writerLock->acquire($restoreUid, RestoreWriterLock::TYPE_RESTORE)`.
  2. If another process holds the lock, it immediately throws `RuntimeException: Cannot perform recovery: Lock is currently held by another backup or restore process.` Verified in Test 18.
  3. Releases lock in `finally` block via `$this->writerLock->release()`.
- **Severity:** High / Verified.
- **Conclusion:** **PASS**. Respects global concurrency locking.

---

### Item 12: `SystemRestoreCommand --force` Still Cannot Execute Actual Restore
- **Source Files & Methods:** `app/Console/Commands/SystemRestoreCommand.php::handle()`.
- **Evidence:**
  Lines 96-101 check `--force` only to bypass interactive confirmation for preflight (`if (!$isDryRun && !$isForce) { $this->confirm(...) }`). Lines 133-136 explicitly print:
  `NOTICE: PHASE 2B-2B RESTORATION ENGINE COMPLETE — PREFLIGHT PASSED SAFELY`
  `Destructive database restoration against the live business database remains disabled.`
  The command returns `Command::SUCCESS` without ever calling `$this->restoreService->restore()`.
- **Severity:** Critical / Verified.
- **Conclusion:** **PASS**. Restore execution remains strictly disabled.

---

### Item 13: Container Dependency Injection Shares Exact Same Lock Instance
- **Source Files & Methods:** `app/Services/SystemRestoreService.php::__construct()`.
- **Evidence:**
  Line 64: `$this->backupService->setLock($this->writerLock)`.
  Verified via Reflection in Tinker:
  - `Restore lock ID: 7305`
  - `Backup lock ID: 7305`
  - `Same lock instance? YES (CONFIRMED)`
- **Severity:** High / Verified.
- **Conclusion:** **PASS**. Guaranteed object identity.

---

### Item 14: Protected Invariant Verification (`stock_movements.id = 3234`)
- **Source Files & Methods:** `app/Services/SystemRestorePreflightService.php::validateProtectedInvariant()`.
- **Evidence:**
  Verified against live MariaDB database:
  - Row ID: `3234`
  - Canonical Serialization:
    `id=3234|tenant_id=f58e82d5-2dd0-460a-be33-2a6b8cda9ad1|warehouse_id=1|product_id=1369|type=sale|quantity_change=-1.0000|quantity_before=54.0000|quantity_after=53.0000|unit_cost=8.9900|reference_type=App\Models\Sale|reference_id=546|note=NULL|user_id=2|created_at=2026-11-24 16:07:04|updated_at=2026-11-24 16:07:04`
  - Expected SHA-256: `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`
  - Computed SHA-256: `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`
  - Result: `valid: true, product_verified: true, warehouse_verified: true`.
- **Severity:** Critical / Verified.
- **Conclusion:** **PASS**. 100% intact.

---

## 3. Audit Findings Summary

| Check ID | Description | Severity | Result |
|:---:|---|:---:|:---:|
| **AUD-01** | Read-only behavior of status command | Low | **PASS** |
| **AUD-02** | CLI-only enforcement for recovery command | High | **PASS** |
| **AUD-03** | Six recovery classification states | High | **PASS** |
| **AUD-04** | WAL sequence and HMAC verification | Critical | **PASS** |
| **AUD-05** | Missing WAL with quarantine/staging detection | High | **PASS** |
| **AUD-06** | Multi-operation independent classification | Medium | **PASS** |
| **AUD-07** | Preflight blocking on unresolved restore | Critical | **PASS** |
| **AUD-08** | Fail-closed on uncertain commit decision | Critical | **PASS** |
| **AUD-09** | Artifact preservation on invalid journal | High | **PASS** |
| **AUD-10** | Idempotency of roll-forward & roll-back | High | **PASS** |
| **AUD-11** | RestoreWriterLock acquisition & mutual exclusion | High | **PASS** |
| **AUD-12** | Restore execution remains disabled in CLI | Critical | **PASS** |
| **AUD-13** | Container dependency injection lock parity | High | **PASS** |
| **AUD-14** | Protected row 3234 invariant preservation | Critical | **PASS** |

---

## 4. Final Recommendation

**PHASE GATE 3.3.1 IS CERTIFIED COMPLETE AND APPROVED.**

Gate 3.3.1 has resolved the primary recovery CLI, crash detection, and preflight blocking vulnerabilities identified in the Phase 2B-2C-3.2 architecture review.

Proceed to **Gate 3.3.2 (Operational Traffic Quiescence & Queue Worker Safety)** upon separate explicit user authorization.
