# STOCKMATE — PHASE 2B-2C-3 ARCHITECTURE AND SECURITY REVIEW

**Document Date:** 2026-11-27  
**Review Target:** Phase 2B-2C-3 (Operational Safety, Recovery Lifecycle, Administration, and Production Readiness)  
**Project:** `digital-inventory-with-pos`  
**Target Environment:** Local Docker & Hostinger Business Hosting (`https://stockmate.pnextmedia.com`)  
**Auditor Mode:** Strictly READ-ONLY Architecture Review  
**Final Verdict:** **APPROVED WITH CONDITIONS**

---

## Executive Summary

Phases 1 through 2B-2C-2 established a verified, transactionally safe, and durable foundation for system backup and restore in StockMate:
- **Phase 2B-2A:** Non-destructive preflight validation, Kahn's algorithm topological sorting, migration/schema compatibility, and invariant assertions.
- **Phase 2B-2B:** Full transactional database restore, single-connection streaming JSONL ingestion, bounded memory streaming, and pre-restore recovery snapshotting.
- **Phase 2B-2C-1:** Safe media staging, ZIP bomb/symlink/path traversal defense, and POSIX directory fsync durability handling.
- **Phase 2B-2C-2:** Media promotion transaction safety, HMAC-SHA-256 write-ahead journaling (WAL), dual-root atomic quarantine, persistent inode advisory locking (`flock`), and authoritative 3-state database commit decision tracking.

**Phase 2B-2C-3** represents the final operationalization phase. It connects the low-level recovery mechanisms to the operational lifecycle: handling orphaned WAL journals after system crashes or container restarts, administrative recovery CLI and Web API interfaces, maintenance-mode orchestration, audit trail exposure, storage quota lifecycle policies, and Hostinger environment limits.

This review systematically assesses the complete system across all 13 required operational dimensions, identifies critical operational gaps, details failure scenarios, specifies required automated test suites, and defines strict conditional approval gates before implementation may begin.

---

## 1. Protected Invariant Forensic Status

The critical safety invariant row in the operational database was verified before beginning this review:

- **Target Record:** `stock_movements.id = 3234`
- **Canonical Serialization String:**
  ```
  id=3234|tenant_id=f58e82d5-2dd0-460a-be33-2a6b8cda9ad1|warehouse_id=1|product_id=1369|type=sale|quantity_change=-1.0000|quantity_before=54.0000|quantity_after=53.0000|unit_cost=8.9900|reference_type=App\Models\Sale|reference_id=546|note=NULL|user_id=2|created_at=2026-11-24 16:07:04|updated_at=2026-11-24 16:07:04
  ```
- **Expected SHA-256:** `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`
- **Current Computed SHA-256:** `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`
- **Status:** **VALID: TRUE (100% Intact and Unmodified)**

---

## 2. Current Architecture Assessment (Phases 2B-2A through 2B-2C-2)

```
+---------------------------------------------------------------------------------------------------+
|                                  CURRENT BACKUP & RESTORE STACK                                   |
+---------------------------------------------------------------------------------------------------+
|  1. Preflight Validation        | SystemRestorePreflightService                                   |
|                                 | - Schema, migration hash, FK orphans, Invariant 3234, free space|
|---------------------------------+-----------------------------------------------------------------|
|  2. Locking & Concurrency       | RestoreWriterLock                                               |
|                                 | - Persistent file inode: storage/app/private/locks/restore.lock |
|                                 | - POSIX advisory flock(LOCK_EX | LOCK_NB)                        |
|---------------------------------+-----------------------------------------------------------------|
|  3. Pre-Restore Snapshot        | SystemBackupService::createBackup()                             |
|                                 | - Full encrypted database JSONL + media snapshot                |
|---------------------------------+-----------------------------------------------------------------|
|  4. Ingestion & Transaction     | SystemRestoreService::restore()                                 |
|                                 | - Kahn's topological sort, bounded batch INSERT (250)           |
|                                 | - Single PDO connection, strict 90s deadline                    |
|---------------------------------+-----------------------------------------------------------------|
|  5. Media Staging & Security    | MediaStagingService                                             |
|                                 | - Path canonicalization, symlink block, ZIP entry quota (100k)  |
|---------------------------------+-----------------------------------------------------------------|
|  6. Media Promotion Engine      | MediaPromotionEngine                                            |
|                                 | - Pre-promotion SHA-256 check, same/cross-device atomic rename   |
|                                 | - Dual quarantine roots (.quarantine_rest_{uid})                |
|---------------------------------+-----------------------------------------------------------------|
|  7. Write-Ahead Journaling      | MediaPromotionJournal                                           |
|                                 | - Monotonic seq, HMAC-SHA-256 chaining, intent-before-move fsync |
|---------------------------------+-----------------------------------------------------------------|
|  8. Crash Recovery Foundation   | SystemRestoreCrashRecoveryService                               |
|                                 | - Dedicated PDO READ COMMITTED query on commit decisions table  |
|                                 | - Roll forward (purge quarantine) vs Roll back (revert media)   |
+---------------------------------------------------------------------------------------------------+
```

### What Has Been Achieved
1. **Durable, Intent-Before-Operation WAL:** Filesystem mutations cannot occur without prior fsynced logging into the cryptographic journal.
2. **Deterministic DB Purge & Ingestion:** Invariant row 3234 is preserved via hardcoded SQL predicate exclusions during table purges and ingestion iterations.
3. **Fail-Closed Isolation:** If a media checksum fails or a database deadlock trips, the database transaction rolls back and media quarantine is reversed.
4. **Advisory Concurrency Protection:** Simultaneous restore requests fail fast without corrupting existing runs.

---

## 3. Detailed Architecture Review of the 13 Operational Dimensions

### 1. End-to-End Backup and Restore Workflow
- **Current State:**
  - `SystemRestoreService::restore()` implements the backend restoration pipeline.
  - `SystemRestoreCommand` (`stockmate:system-restore`) currently **stops** after executing preflight (`SystemRestorePreflightService::runPreflight`). It contains an explicit notice stating live restoration remains disabled.
  - There is currently **no Web API or Super Admin UI endpoint** to execute or monitor system restores; `SystemBackupController` only provides `index`, `store`, `show`, `download`, `verify`, and `destroy`.
- **Architectural Requirement:**
  - `SystemRestoreCommand` must be updated to invoke `SystemRestoreService::restore()` when `--force` or interactive confirmation is provided.
  - An asynchronous queued job architecture or dedicated artisan daemon must be evaluated for long-running restores vs. interactive CLI.
  - System health checks and pre/post maintenance mode flags must wrap the workflow.

### 2. Crash Recovery and Incomplete Restore Handling
- **Current State:**
  - `SystemRestoreCrashRecoveryService::recover()` exists and is fully unit-tested with mocked scenarios.
  - However, **it is never called automatically anywhere in the application lifecycle**.
  - If a process dies mid-restore, the system remains in whatever partial state occurred (quarantine directories exist, lock file contains stale PID, journal file sits on disk).
- **Architectural Requirement:**
  - An automatic or administrative recovery reconciliation command (`stockmate:restore-recovery`) must be introduced.
  - The application boot or preflight sequence must scan for incomplete restores (`system_restore_audits.status = 'started'`) and pending journals (`storage/app/private/journals/*.wal`).
  - If an incomplete restore is detected, all user traffic must be blocked (Maintenance Mode) until authoritative crash recovery executes.

### 3. Journal and Quarantine Lifecycle
- **Current State:**
  - Journals are stored at `storage/app/private/journals/restore_{restoreUid}.wal`.
  - Quarantines reside in `public/uploads/.quarantine_{restoreUid}` and `storage/app/private/.quarantine_{restoreUid}`.
  - Normal restore completion calls `$this->promotionEngine->purgeQuarantine()`.
  - However, journals are **never pruned or deleted**, even after successful commits.
- **Architectural Requirement:**
  - Complete journal lifecycle: `ACTIVE` -> `COMMITTED / ROLLED_BACK` -> `ARCHIVED` (retained for audit, e.g., 30 days) -> `PURGED`.
  - Quarantine retention policy: On failure or crash ambiguity, quarantine directories must never be purged automatically; on definitive recovery, quarantine is safely purged.

### 4. Recovery After Application or Docker Container Restart
- **Current State:**
  - When the Docker container or host reboots, OS processes die (`SIGKILL`).
  - Kernel advisory `flock` on `system_restore.lock` is automatically released by the OS.
  - If a restore was running when the machine died, the lock file still contains stale JSON (`{"owner_uid": "rest_...", "pid": 123}`), and an active audit row remains in status `'started'`.
  - New restore attempts would succeed in acquiring the lock without resolving the uncommitted filesystem state!
- **Architectural Requirement:**
  - Startup Hook / Preflight Invariant: Before any new restore or normal application operation begins, the system must inspect the database for incomplete restores (`status = 'started'`).
  - If found, new restore operations must be rejected until the incomplete operation is reconciled via crash recovery.

### 5. Operational Recovery and Administrator Intervention
- **Current State:**
  - When `SystemRestoreCrashRecoveryService` encounters a commit ambiguity (`queryCommitAuthoritative` returns `null` due to DB unreachable or timeout), it throws `RuntimeException("CRITICAL_RESTORE_COMMIT_AMBIGUITY")`.
  - There is currently no administrative tooling for an engineer or super admin to inspect the journal, inspect quarantine contents, and manually force a roll-forward or roll-back once the database is stabilized.
- **Architectural Requirement:**
  - Create CLI subcommands:
    - `stockmate:restore-status`: Displays current restore lock holder, recent audit records, active journals, and quarantine sizes.
    - `stockmate:restore-recover {restore_uid} [--force-rollback | --force-rollforward]`: Allows explicit manual administrator intervention with dual-confirmation.

### 6. Restore Authorization and Access Control
- **Current State:**
  - `SystemBackupPolicy` restricts system backup operations to `User::hasRole(Role::SUPER_ADMIN)` with `status == 1`.
  - The CLI `SystemRestoreCommand` requires safe key input (key-file, env, or interactive prompt).
  - However, there is no `SystemRestorePolicy` model policy, and no web-based initiation endpoints exist.
- **Architectural Requirement:**
  - Restores must remain strictly restricted to CLI execution or require Super Admin multi-factor authentication (MFA/Sudo session) if exposed over API.
  - Web UI should only permit *initiating preflight dry-runs* and *viewing audit logs*. Full destructive system restore execution should remain CLI-only or require dual-admin authorization keys.

### 7. Audit Logging and Restore History
- **Current State:**
  - `SystemRestoreAudit` model records `restore_uid`, `backup_uid`, `user_id`, `source_filename`, `tables_restored`, `media_files_restored`, `pre_restore_snapshot_path`, `status`, `failure_reason`, `ip_address`, and `user_agent`.
  - Table exists and is spared from purge during restore (`EXCLUDED_PURGE_TABLES`).
  - No Super Admin API endpoint or UI exists to view system restore history (unlike store backups, which have `store-backups/audits`).
- **Architectural Requirement:**
  - Add `GET /api/sadmin/system-restore-audits` endpoint with pagination, filtering, and detailed stage/error inspection.
  - Ensure all failure details, duration benchmarks, and snapshot UIDs are surfaced in the Super Admin dashboard.

### 8. Storage Capacity and Cleanup Policies
- **Current State:**
  - `SystemRestorePreflightService` enforces:
    `free_disk_space >= uncompressed_size * 3` on `storage_path('app')`.
  - However, media files are restored to two distinct locations:
    - Public uploads: `public/uploads/`
    - Private media: `storage/app/private/`
  - In production and container environments, `public/` and `storage/app/` can reside on separate mount points or volume bounds.
  - Quarantining existing operational files consumes temporary disk space equal to the size of all existing files being replaced!
- **Architectural Requirement:**
  - Preflight capacity formula must be upgraded:
    `Free_Space_Storage >= (DB_Uncompressed + Private_Staging + Private_Quarantine + Snapshot_Size) * Safety_Factor(1.5)`
    `Free_Space_Public >= (Public_Staging + Public_Quarantine) * Safety_Factor(1.5)`
  - Automatic scheduled cleanup command (`stockmate:prune-backups`) must enforce retention windows (e.g., keep last 5 recovery snapshots, purge older than 14 days) to prevent disk exhaustion.

### 9. Concurrent Operations and Locking
- **Current State:**
  - `RestoreWriterLock` protects system restores with `system_restore.lock`.
  - However, `SystemBackupService::createBackup()` does **not** acquire `RestoreWriterLock`!
  - If a scheduled or manual system backup triggers while a system restore is in progress, the backup will dump half-purged, inconsistent tables!
- **Architectural Requirement:**
  - Unify mutual exclusion: `RestoreWriterLock` must support shared locks for backups (`LOCK_SH`) and exclusive locks for restores (`LOCK_EX`), or backups must also acquire an exclusive lock preventing concurrent restore execution.
  - Background queue workers (`queue:work`) must be paused or drained prior to restore execution to prevent operational jobs (e.g. sales, inventory sync) from committing mid-restore.

### 10. Large Backup Handling and Performance
- **Current State:**
  - Database ingestion uses streaming JSONL with `BATCH_SIZE = 250` and unbounded `fgets()`.
  - Monotonic transaction deadline is set to 90 seconds (`MAX_RESTORE_DEADLINE_SECONDS = 90`).
  - Statement timeout is set to 30 seconds (`STATEMENT_TIMEOUT_SECONDS = 30`).
- **Architectural Requirement:**
  - In large databases (>500MB JSONL, >50,000 records), 90 seconds will be exceeded.
  - The deadline must be configurable based on backup size (e.g. base 90s + 10s per 10,000 records), or configurable via CLI option (`--timeout=300`).
  - The memory footprint during decompression must be monitored; ZIP decompression should stream individual tables to disk on demand rather than extracting 100,000 files into a single temporary folder.

### 11. Database and Media Consistency
- **Current State:**
  - Database commit and media promotion are distinct operations.
  - Phase 2B-2C-2 order:
    1. Database tables purged & ingested.
    2. Media staged and promoted (with existing files quarantined).
    3. Authoritative commit record written in DB transaction.
    4. Database transaction committed.
    5. Quarantine purged.
- **Architectural Requirement:**
  - In Phase 2B-2C-2, media promotion occurs *before* `$pdo->commit()`. If promotion succeeds, but `$pdo->commit()` fails, the catch block calls `rollbackQuarantine()` to restore old files.
  - If `$pdo->commit()` succeeds, the media is already in place.
  - What if the PHP process dies *during* `$pdo->commit()`? The WAL journal has recorded all promotions, and the crash recovery engine queries `system_restore_commit_decisions`.
  - This design is mathematically sound, but requires that the crash recovery engine be executed upon restart to finalize quarantine purges.

### 12. Security Risks and Failure Scenarios
- **Key Vulnerabilities Evaluated:**
  - **Incomplete Restore Tampering:** An attacker modifies a WAL journal file. *Mitigation:* HMAC-SHA-256 with key derived from encryption secret; tampered records throw `RuntimeException`.
  - **Arbitrary File Overwrite:** A corrupted archive contains paths outside upload roots. *Mitigation:* `PathSecurityException` and canonical realpath jail in `MediaStagingService`.
  - **Denial of Service via Disk Exhaustion:** Unchecked backup uploads fill host disk. *Mitigation:* Strict preflight disk headroom checks and daily retention pruning.
  - **Process Killing (SIGKILL / Out-Of-Memory):** Kernel kills PHP process during restore. *Mitigation:* POSIX advisory locks release automatically; persistent audit row marks operation incomplete.

### 13. Production Deployment Prerequisites & Limitations (Hostinger Business Hosting)
- **Hostinger Constraints:**
  - PHP process memory limits (typically 256M to 512M).
  - Cron executed every minute with short run window (`--max-time=50`).
  - Shared storage: POSIX `flock` functions correctly on local ext4/APFS storage, but multi-node network mounts (if ever used) do not support advisory locking reliably.
  - Web timeout: Hostinger Nginx / Cloudflare enforces 60-100s HTTP timeouts. Therefore, **full system restore must NEVER run synchronously in a web request**. It must be executed via SSH CLI or background artisan command.

---

## 4. Gap Analysis & Findings Matrix

| Finding ID | Classification | Component | Description | Remediation Plan |
|------------|----------------|-----------|-------------|------------------|
| **F-01** | **CRITICAL** | Recovery Lifecycle | `SystemRestoreCrashRecoveryService` is not hooked into application boot or pre-restore checks. Orphaned incomplete restores do not automatically recover. | Implement `stockmate:restore-recover` artisan command and add an preflight check in `SystemRestoreService` that aborts if an unrecovered restore exists. |
| **F-02** | **CRITICAL** | Concurrency / Mutual Exclusion | `SystemBackupService::createBackup` does not respect or acquire `RestoreWriterLock`. A concurrent backup can capture partially purged restore state. | Enforce `RestoreWriterLock` acquisition in `SystemBackupService` during snapshot/backup creation. |
| **F-03** | **HIGH** | CLI Operationalization | `SystemRestoreCommand` terminates after preflight and cannot execute full restore. | Complete `SystemRestoreCommand` execution block to invoke `SystemRestoreService::restore()` when confirmed. |
| **F-04** | **HIGH** | Application Availability | Application does not enter maintenance mode during restore. Concurrent web traffic may query half-restored tables. | Automatically trigger `Artisan::call('down')` at start of restore transaction and `Artisan::call('up')` in `finally`. |
| **F-05** | **MEDIUM** | Storage / Disk Headroom | Preflight disk headroom calculation checks `storage_path('app')` but ignores separate mount points for `public_path('uploads')`. | Calculate free space independently for `public` and `storage` disks using updated formula. |
| **F-06** | **MEDIUM** | Retention Policy | No automated pruning mechanism for old journals (`.wal`) or recovery snapshots (`app/backups/system/`). | Introduce scheduled pruning task in `Console/Kernel.php` retaining last N snapshots / X days of audit logs. |
| **F-07** | **MEDIUM** | Audit Visibility | Super Admin API lacks endpoints to view `SystemRestoreAudit` history. | Create `SystemRestoreAuditController` and register route in `routes/sadmin.php`. |
| **F-08** | **LOW** | Timeout Flexibility | 90-second monotonic restore deadline is hardcoded. Large enterprise datasets will trip deadline. | Allow `--timeout` option on CLI command with sane bounds (60s - 600s). |

---

## 5. Failure Scenario Analysis

### Scenario A: Unhandled Process Termination (SIGKILL / OOM)
```mermaid
sequenceDiagram
    autonumber
    actor Admin as Operator / CLI
    participant Lock as RestoreWriterLock
    participant DB as MariaDB / MySQL
    participant FS as Media Filesystem
    participant WAL as MediaPromotionJournal

    Admin->>Lock: acquire() [Locks inode]
    Admin->>DB: Ingest tables (in transaction)
    Admin->>WAL: Append INTENT_PROMOTE
    Admin->>FS: Promote files (quarantine old)
    Note over Admin,FS: KERNEL SENDS SIGKILL (OOM or Power Loss)
    Note right of Lock: Kernel automatically closes fd, unlocking flock
    Note over DB: MySQL rolls back uncommitted transaction
    Note over FS: Destination has new files; Quarantine has old files
    
    actor Recovery as Boot / Recovery CLI
    Recovery->>DB: Query system_restore_commit_decisions
    DB-->>Recovery: Row absent (Rollback confirmed)
    Recovery->>WAL: Read journal & verify HMAC
    Recovery->>FS: Rollback quarantined media to destination
    Recovery->>FS: Purge quarantine & mark audit rolled_back
```

### Scenario B: Database Commit Ambiguity
```mermaid
sequenceDiagram
    autonumber
    actor CLI as Restore Engine
    participant DB as Database
    participant Recovery as Crash Recovery

    CLI->>DB: INSERT into system_restore_commit_decisions (COMMITTED)
    CLI->>DB: Execute $pdo->commit()
    Note over DB: Connection drops / DB halts during flush
    DB--xCLI: PDOException (Timeout / Connection Lost)
    CLI->>Recovery: recover(restoreUid)
    Recovery->>DB: Connect fresh dedicated PDO (READ COMMITTED)
    DB--xRecovery: PDOException: Can't connect to MySQL server
    Note over Recovery: queryCommitAuthoritative returns NULL
    Recovery-->>CLI: Throws CRITICAL_RESTORE_COMMIT_AMBIGUITY
    Note over CLI: FAILS CLOSED: Quarantine preserved, zero files deleted!
```

---

## 6. Implementation Architecture Plan for Phase 2B-2C-3

To resolve all findings safely and achieve production readiness, Phase 2B-2C-3 must be broken into structured sub-phases:

```
+---------------------------------------------------------------------------------------------------+
|                               PHASE 2B-2C-3 IMPLEMENTATION WORKFLOW                               |
+---------------------------------------------------------------------------------------------------+
|  Sub-Phase 1: Mutual Exclusion & Maintenance Mode Integration                                     |
|  - Add RestoreWriterLock to SystemBackupService.                                                  |
|  - Integrate automatic maintenance mode (down/up) in SystemRestoreService.                        |
|---------------------------------------------------------------------------------------------------|
|  Sub-Phase 2: Administrative CLI & Crash Recovery Command                                         |
|  - Update SystemRestoreCommand to support full execution with safety prompts.                     |
|  - Implement 'stockmate:restore-recover' command for automatic and manual crash reconciliation.    |
|  - Add unrecovered restore preflight check.                                                       |
|---------------------------------------------------------------------------------------------------|
|  Sub-Phase 3: Storage Headroom, Journal Lifecycle & Pruning                                       |
|  - Upgrade disk headroom calculation to split public/storage disks.                              |
|  - Add journal archival and retention pruning in Console Kernel.                                  |
|---------------------------------------------------------------------------------------------------|
|  Sub-Phase 4: Super Admin Restore Audit API & Integration Tests                                   |
|  - Add GET /api/sadmin/system-restore-audits.                                                     |
|  - End-to-end integration test suite exercising CLI, maintenance mode, and crash reconciliation. |
+---------------------------------------------------------------------------------------------------+
```

---

## 7. Required Automated Tests & Verification Plan

Before Phase 2B-2C-3 can be certified as production-ready, the following automated test suites must be created and verified:

1. **`SystemRestoreCliTest`**:
   - Verify `stockmate:system-restore` runs in dry-run mode without modifying DB.
   - Verify `--force` mode executes full restore and passes all invariants.
   - Verify invalid key-file permissions (e.g. 0777) abort immediately.
   - Verify deprecated `--key` parameter is rejected fail-closed.
2. **`SystemRestoreRecoveryCliTest`**:
   - Test reconciliation of simulated uncommitted restore (roll back media).
   - Test reconciliation of simulated committed restore (roll forward & purge quarantine).
   - Test handling of ambiguous database connection failure (fails closed, preserves quarantine).
3. **`RestoreMaintenanceModeTest`**:
   - Verify `down` mode is activated when restore starts.
   - Verify `up` mode is restored in `finally` block on both success and failure.
4. **`SystemBackupLockMutualExclusionTest`**:
   - Verify `SystemBackupService::createBackup` fails fast if `RestoreWriterLock` is held.
   - Verify `SystemRestoreService::restore` fails fast if backup lock is held.
5. **`SystemRestoreAuditApiTest`**:
   - Verify Super Admin can view paginated restore audit records.
   - Verify non-admin and tenant users receive 403 Forbidden.

---

## 8. Dependencies and Implementation Order

1. **Phase 2B-2C-3.1: Concurrency & Lock Unification**
   - Must be implemented first to prevent test runners and background workers from conflicting.
2. **Phase 2B-2C-3.2: Maintenance Mode & CLI Execution**
   - Connects `SystemRestoreCommand` to `SystemRestoreService`.
3. **Phase 2B-2C-3.3: Crash Recovery CLI & Startup Reconciler**
   - Implements `stockmate:restore-recover` and integrates orphan checks.
4. **Phase 2B-2C-3.4: Dual-Disk Headroom & Retention Pruning**
   - Refines preflight checks and adds daily cleanup cron.
5. **Phase 2B-2C-3.5: Audit API & E2E Verification**
   - Exposes audit endpoints and executes comprehensive verification suites.

---

## 9. Production-Readiness Checklist (Hostinger Business Hosting)

- [ ] **CLI Execution Sole Channel:** Restore must execute via CLI or queued artisan worker, never synchronous HTTP request.
- [ ] **Memory Limit:** PHP CLI memory configured to 512M (`php -d memory_limit=512M`).
- [ ] **Encryption Key Security:** `SYSTEM_BACKUP_ENCRYPTION_KEY` configured in production `.env` or passed via `0400` key file; never plaintext in shell arguments.
- [ ] **Advisory Lock Durability:** Lock file directory `storage/app/private/locks/` writable by web/cron user (`www-data`).
- [ ] **Dual Quarantine Cleanup:** Daily cron configured to report orphan quarantine folders.
- [ ] **Queue Draining:** Queue worker stopped or paused during restore to avoid concurrent transactions.
- [ ] **Protected Invariant:** Invariant check hardcoded to verify row 3234 canonical hash.

---

## 10. Explicit Approval Gates

| Gate # | Milestone | Mandatory Criteria | Status |
|--------|-----------|--------------------|--------|
| **Gate 1** | **Architecture Approval** | Review of `STOCKMATE_PHASE_2B_2C_3_ARCHITECTURE_REVIEW.md` by User / Tech Lead. | **PENDING USER AUTHORIZATION** |
| **Gate 2** | **Pre-Implementation Verification** | Row 3234 canonical SHA-256 verified unaltered before any edits. | **PASSED (Verified)** |
| **Gate 3** | **Implementation Authorization** | User explicitly issues command to implement Phase 2B-2C-3. | **PENDING** |
| **Gate 4** | **Sub-Phase Execution** | Execute Sub-Phases 1 through 4 in strict order with unit/feature tests. | **PENDING** |
| **Gate 5** | **Independent Audit Gate** | Strictly read-only independent audit of Phase 2B-2C-3 code & tests. | **PENDING** |

---

## 11. Final Architecture Verdict

### Verdict: **APPROVED WITH CONDITIONS**

**Conditions for Implementation Authorization:**
1. **Condition 1 (Strict Read-Only Enforcement):** Do not write or modify application code until explicit user authorization is granted.
2. **Condition 2 (Scope Strictness):** Implement only the identified gaps (CLI restore execution, maintenance mode, crash recovery CLI, lock unification, dual-disk capacity, and audit API). Do not alter existing tested core algorithms (Kahn's topological sort, HMAC journal format, or staging validation).
3. **Condition 3 (Protected Invariant Preservation):** Maintain absolute byte-for-byte immutability of `stock_movements.id = 3234` (`3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`).
4. **Condition 4 (CLI Only for Destructive Restores):** Destructive live database restoration must remain restricted to CLI invocation (`stockmate:system-restore`) and must require explicit interactive or `--force` confirmation.
