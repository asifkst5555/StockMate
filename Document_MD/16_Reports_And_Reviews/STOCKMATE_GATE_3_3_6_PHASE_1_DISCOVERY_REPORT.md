# STOCKMATE — GATE 3.3.6 PHASE 1 DISCOVERY REPORT
## Production Dry-Run Verification, Failure Injection & Safe In-Memory Staging Harness

**Project:** StockMate Inventory & POS  
**Repository:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Environment:** Local Docker ONLY (`digital_inventory_pos_app`, `digital_inventory_pos_mysql`)  
**Production Target:** `https://stockmate.pnextmedia.com` — STRICTLY OFF-LIMITS  
**Date:** 2026-11-28  
**Document Status:** Strictly Read-Only Discovery & Proposal (No implementation authorized)

---

## 1. EXECUTIVE SUMMARY

Between Gate 3.3.1 and Gate 3.3.5, StockMate achieved significant milestone defenses across backup, restore, media staging, transactional rollbacks, database isolation, capacity preflights, and retention policy modeling:
- **Gate 3.3.1:** Mutual exclusion between backups and restores via `RestoreWriterLock` with process-level PID tracking.
- **Gate 3.3.2:** System-wide operational quiescence (`RestoreOperationalGuard`) blocking inbound HTTP/API traffic during active restore windows.
- **Gate 3.3.3:** Transactional preflight validation (`SystemRestorePreflightService`) verifying database schema parity, foreign key relational integrity, and parent dependencies before restore.
- **Gate 3.3.4:** Test database isolation guard (`TestDatabaseGuard`) preventing PHPUnit from running against the shared local development database (`digital_inventory_pos`), coupled with unified preflight capacity checks.
- **Gate 3.3.5:** Safe retention evaluation policies, conservative dual-phase log-driven rollback for promoted media (`MediaPromotionEngine`), 2-hour minimum grace period GC (`StagingGarbageCollectionService`), storage reconciliation audits (`StorageReconciliationService`), and strict dry-run CLI guarantees (`--force` permanently non-executing).

### The Critical Gap After Gate 3.3.5
While the transactional restore engine (`SystemRestoreService`) and media promotion engine (`MediaPromotionEngine`) are mathematically designed and feature unit-tested in isolation, **destructive full-system restoration against a real MySQL instance remains intentionally disabled** across CLI and controllers. 

Specifically:
1. `stockmate:system-restore` stops immediately after preflight validation, explicitly noting that live database restoration remains disabled.
2. The core transactional restoration pipeline (`purgeLiveTables()`, `restoreDataStreaming()`, `restoreMediaStreaming()`, `commitDecision()`) has **never been subjected to controlled end-to-end failure injection against a real database instance** without risking production or the local development database.
3. The 172 unreferenced system backup archives (~7.14 GB) residing in `storage/app/backups/system` have not undergone automated forensic header and manifest validation.
4. Scheduled automation (Laravel Console scheduler) currently lacks periodic invocation of backup verification, storage reconciliation, and stale artifact audits.

### Proposed Gate 3.3.6 Focus:
**Gate 3.3.6: Production Dry-Run Verification, Controlled Failure Injection & Safe In-Memory/Shadow Staging Harness.**
Before any consideration of live execution or deployment, StockMate requires an isolated, non-destructive simulation harness that can test:
1. Complete transactional commit decisions and automated rollback under simulated crashes (SIGKILL, mid-table network timeout, corrupt JSONL line mid-stream, disk exhaustion mid-promotion) inside a dedicated disposable shadow database fixture.
2. Read-only forensic verification of the 172 historical archives on disk.
3. Automated integration of non-executing dry-run audits into the Laravel scheduler.

---

## 2. CURRENT VERIFIED BASELINE

| Component / Layer | Implementation File | Verified Capability | Invariant / Boundary Status |
| :--- | :--- | :--- | :--- |
| **Database Isolation Guard** | `tests/TestDatabaseGuard.php` | Enforces PHPUnit to run exclusively in SQLite `:memory:` or approved `*_test` databases. Inspects all connections recursively. | Active. `digital_inventory_pos` is 100% protected from test writes. |
| **Capacity Preflight Lock** | `app/Services/SystemRestorePreflightService.php` | Holds `RestoreWriterLock` while validating dual-device filesystem free space, inodes, and transactional safety margins. | Active. Verified by `LockedCapacityPreflightTest`. |
| **Media Promotion & Rollback** | `app/Services/MediaPromotionEngine.php` | Dual-Phase Log-Driven Rollback. Preserves ambiguous/modified files (`retained_ambiguous`); restores quarantine; atomic journal relocation. | Active. Verified by `MediaPromotionRollbackTest`. |
| **Retention Policy Engine** | `app/Services/BackupRetentionService.php` | Retains newest 5 verified minimum, all verified within 30 days, anti-starvation sole surviving protector, unverified protection. | Active. Verified by `BackupRetentionPolicyTest`. |
| **Staging Garbage Collection** | `app/Services/StagingGarbageCollectionService.php` | 2-hour minimum grace period (7200s). Rejects evaluation if lock held or unresolved recovery present. | Active. Verified by `StagingGarbageCollectionTest`. |
| **Storage Reconciliation** | `app/Services/StorageReconciliationService.php` | Reconciles 7 storage areas across 8 conservative classifications. Read-only. | Active. Verified by `StorageReconciliationAndCliTest`. |
| **CLI Dry-Run Enforcement** | `app/Console/Commands/SystemBackupPruneCommand.php`, `SystemCleanupStaleArtifactsCommand.php` | All prune and cleanup CLI commands are permanently dry-run only; `--force` is non-executing. | Active. Verified in CLI test suite. |
| **Protected Invariant** | `stock_movements.id=3234` | Canonical row representation verified with SHA-256 `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`. | **100% UNTOUCHED & VERIFIED**. |
| **Database Backups Count** | `system_backups` table | Exactly 28 verified records in database. | Untouched. |
| **Physical Files Count** | `storage/app/backups/system` | Exactly 200 files (28 referenced + 172 unreferenced archives = ~7.14 GB). | Untouched. |

---

## 3. FINDINGS & RISK IDENTIFICATION

### Finding 1: Full System Restore CLI Remains Intentionally Non-Executing
- **Location:** `app/Console/Commands/SystemRestoreCommand.php:143-150`
- **Evidence:**
  ```php
  // 5. Phase 2B-2B Scope Boundary Assertion
  $this->info("================================================================================");
  $this->info(" NOTICE: PHASE 2B-2B RESTORATION ENGINE COMPLETE — PREFLIGHT PASSED SAFELY");
  $this->info(" Destructive database restoration against the live business database remains disabled.");
  $this->info(" Live business data and invariant stock movement 3234 remain 100% untouched.");
  $this->info("================================================================================");
  return Command::SUCCESS;
  ```
- **Risk:** The engine has extensive code in `app/Services/SystemRestoreService.php` (`restore()`, `purgeLiveTables()`, `restoreDataStreaming()`, `restoreMediaStreaming()`), but end-to-end execution cannot be evaluated on MySQL without either unlocking live restoration (unsafe) or establishing a sandboxed shadow target database.

### Finding 2: Lack of Live Shadow-Database Failure Injection Testing
- **Location:** `app/Services/SystemRestoreService.php:280-360`
- **Evidence:** `SystemRestoreService` features a two-phase commit protocol recorded in table `system_restore_commit_decisions`. The recovery path is handled by `SystemRestoreCrashRecoveryService`. While SQLite `:memory:` tests verify unit logic, **real MySQL behavior** (table lock escalation, foreign key constraint check disablement `SET FOREIGN_KEY_CHECKS=0`, buffer pool eviction, connection dropouts during multi-megabyte JSONL parsing) has not been verified under failure injection.
- **Risk:** In an actual disaster recovery scenario, unexpected MySQL-specific behaviors (e.g. strict SQL modes, packet size limits `max_allowed_packet`, collation mismatches) could trigger unanticipated rollbacks or unhandled crashes.

### Finding 3: 172 Unreferenced Archives Require Automated Deep Forensic Validation
- **Location:** `storage/app/backups/system/`
- **Evidence:** `StorageReconciliationService` inventories 172 unreferenced archives (~7.14 GB) on disk. These files are correctly excluded from deletion and marked as `UNREFERENCED_POTENTIALLY_VALUABLE`. However, their internal integrity (whether they are valid encrypted `.smb` archives, corrupted fragments, or legacy `.zip` files) has never been verified in batch.
- **Risk:** Administrators cannot know whether any of these 172 historical files represent recoverable snapshots or corrupted junk without manual, ad-hoc inspection.

### Finding 4: Operational Schedule Lacks Non-Destructive Periodic Health Checks
- **Location:** `app/Console/Kernel.php:25-35`
- **Evidence:**
  The current Laravel Console schedule contains only:
  - `queue:work database --stop-when-empty` (every minute)
  - `queue:prune-failed --hours=168` (daily at 02:30)
  - `sanctum:prune-expired --hours=24` (daily at 03:00)
- **Risk:** Neither `stockmate:audit-storage` nor `stockmate:prune-backups` is scheduled. Storage anomalies, orphan temporary files, and unreferenced archive accumulations will only be discovered when an operator manually runs CLI commands.

### Finding 5: Store Restore Media Promotion Does Not Use the Hardened `MediaPromotionEngine`
- **Location:** `app/Services/StoreRestoreService.php:740-765`
- **Evidence:**
  `StoreRestoreService::executeRestore()` directly executes `File::copy($stagedPath, $destPath)` in a simple `foreach` loop without writing to an append-only WAL journal (`MediaPromotionJournal`) and without using `MediaPromotionEngine::promoteWithJournal()`.
- **Risk:** If a Store Restore crashes during media file copy, new media files cannot be systematically rolled back using a WAL journal, and pre-existing files overwritten or quarantined cannot be atomically restored.

---

## 4. RISK ASSESSMENT MATRIX

| Risk ID | Description | Severity | Likelihood | Mitigation Strategy |
| :--- | :--- | :---: | :---: | :--- |
| **RSK-01** | Unexpected MySQL behavior during full system restore (packet size, collation, constraint locks) | **HIGH** | Medium | Implement an isolated shadow database test fixture (`stockmate_shadow_test`) in Docker for end-to-end restore execution. |
| **RSK-02** | Crash recovery protocol failure under live MySQL crash | **HIGH** | Low | Controlled failure injection tests (killing worker process at promotion intent vs committed). |
| **RSK-03** | Historical archive degradation or corruption going unnoticed | **MEDIUM** | Medium | Automated read-only batch forensic scanner verifying header magic and integrity of the 172 disk archives. |
| **RSK-04** | Discrepancy between System Restore and Store Restore media safety | **MEDIUM** | High | Refactor `StoreRestoreService` to utilize `MediaPromotionEngine` and WAL journaling. |
| **RSK-05** | Storage drift and unobserved stale artifact accumulation | **LOW** | High | Integrate read-only storage audit (`stockmate:audit-storage`) into daily console schedule. |

---

## 5. PROPOSED GATE 3.3.6: OBJECTIVES & SCOPE

### Title
**StockMate Gate 3.3.6: Production Shadow-Database Restore Verification, Controlled Failure Injection & Forensic Archive Audit**

### Primary Objectives
1. **Shadow Database Fixture:** Construct an automated, disposable test harness in Docker (`stockmate_shadow_test`) that mirrors production MySQL schema and constraints without touching `digital_inventory_pos`.
2. **End-to-End Restore Simulation:** Execute full transactional system restoration against the shadow database using real system backup archives.
3. **Controlled Failure Injection Matrix:** Subject the restore and crash recovery pipeline to simulated failures:
   - Mid-stream database connection termination.
   - Corrupt JSONL record mid-table.
   - File promotion crash before `EVENT_PROMOTION_COMMITTED`.
   - File promotion crash after `EVENT_PROMOTION_COMMITTED` but before final database commit.
4. **Forensic Scanner for Historical Archives:** Build a non-destructive read-only CLI tool (`stockmate:audit-archives`) that streams headers and tests decryption/readability of the 172 unreferenced backup files.
5. **Unified Media Engine for Store Restores:** Align `StoreRestoreService` with `MediaPromotionEngine` dual-phase WAL journaling.
6. **Scheduled Read-Only Storage Audits:** Safely configure read-only storage audit diagnostics in `app/Console/Kernel.php`.

---

## 6. OUT-OF-SCOPE ITEMS (STRICTLY PROHIBITED)

- **NO Live Restoration Against `digital_inventory_pos`:** The live application database must remain completely excluded from destructive restore operations.
- **NO Deletion of Existing Backups:** The 172 unreferenced archives (~7.14 GB) must remain on disk.
- **NO Production Access:** `https://stockmate.pnextmedia.com` and Hostinger remain 100% off-limits.
- **NO Git Mutations:** Zero commits, pushes, checkouts, or branch resets.
- **NO Modification of Invariant `stock_movements.id=3234`:** Canonical hash must remain immutable.
- **NO Disabling of Test Database Isolation:** `TestDatabaseGuard` must remain fully enforced.

---

## 7. TEST STRATEGY & ACCEPTANCE CRITERIA

### Proposed Test Suites

1. **`tests/Feature/ShadowDatabaseRestoreTest.php`:**
   - Bootstraps temporary database `digital_inventory_pos_shadow`.
   - Executes full preflight, live table purge, streaming JSONL ingestion, media promotion, and commit decision.
   - Asserts 100% data fidelity between backup archive manifest and shadow database tables.
   - Tears down and drops `digital_inventory_pos_shadow`.
2. **`tests/Feature/RestoreFailureInjectionTest.php`:**
   - Injects mid-restore exception at 50% JSONL row progress: asserts automatic rollback, emergency snapshot restoration, and zero orphaned staging files.
   - Injects disk error during media promotion: asserts Dual-Phase Log-Driven Rollback cleans newly created files, restores quarantine, and logs audit failure.
   - Injects process termination before commit decision: asserts crash recovery detects `NOT_COMMITTED` or `UNCERTAIN_COMMIT` and successfully resolves state.
3. **`tests/Feature/ArchiveForensicAuditTest.php`:**
   - Verifies batch inspection of archives without modifying file contents or timestamps.
4. **`tests/Feature/StoreRestoreMediaPromotionHardeningTest.php`:**
   - Verifies that `StoreRestoreService` utilizes `MediaPromotionJournal` and handles media rollback cleanly on failure.

### Acceptance Criteria
- [ ] Complete transactional restore executes successfully against shadow MySQL database with 100% table and row parity.
- [ ] All 4 failure injection test scenarios pass with zero data corruption and clean rollback.
- [ ] Forensic audit utility classifies all 172 historical archives without modifying file timestamps or contents.
- [ ] `StoreRestoreService` adopts `MediaPromotionEngine` with full WAL audit trails.
- [ ] Invariant `stock_movements.id=3234` in `digital_inventory_pos` remains verified with SHA-256 `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`.
- [ ] All existing and new test suites pass with exit code `0`.

---

## 8. SAFETY CONTROLS & ROLLBACK STRATEGY

1. **Database Safety Boundary:** Shadow testing must occur on a distinctly named, dynamically created database (e.g. `digital_inventory_pos_shadow`). `TestDatabaseGuard` will be updated to explicitly allow `digital_inventory_pos_shadow` as an authorized test database while strictly blocking `digital_inventory_pos`.
2. **Rollback Strategy:** All changes will be strictly encapsulated in new services and isolated tests. If any failure or regression occurs, deleting the temporary test database and reverting the newly created test classes leaves the repository in its exact current state.
3. **Zero Destruction Guarantee:** All CLI tools introduced remain dry-run by default. Actual physical deletion of unreferenced archives remains disabled.

---

## 9. RECOMMENDATION: GO / NO-GO

### Recommendation: **GO FOR GATE 3.3.6 PLANNING & SPECIFICATION**

**Justification:**
StockMate has successfully established mathematical rigor and unit-level coverage for its backup, restore, quiescence, and retention engines across Gates 3.3.1 through 3.3.5. However, before considering production release or actual disaster recovery deployment, the gap between isolated unit tests and real MySQL transactional execution must be bridged safely. 

Gate 3.3.6 provides the exact bridge required: safe, sandboxed end-to-end verification and failure injection against a disposable shadow database in Docker, ensuring zero risk to live business data.

---

*Report prepared and submitted for user review. No implementation has been started.*
