# STOCKMATE — PHASE 2B-2C-3.2
# READ-ONLY ARCHITECTURE REVIEW & PRODUCTION SAFETY ASSESSMENT

**Document Version:** 1.0  
**Audit Date:** 2026-11-27  
**Project:** `digital-inventory-with-pos`  
**Target Environment:** Local Docker (`digital_inventory_pos_app`, `digital_inventory_pos_mysql`) & Hostinger Production Analysis  
**Mode:** Strictly Read-Only Architecture Review & Production Safety Assessment  
**Production URL:** `https://stockmate.pnextmedia.com` (Zero modifications, zero live access)  
**Protected Invariant:** `stock_movements.id = 3234` (`3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`)

---

## 1. Executive Summary

This report delivers the comprehensive, strictly read-only architecture review and production safety assessment for **StockMate Phase 2B-2C-3.2**.

Building upon the successful closure of Phase 2B-2C-3.1 (Lock Unification), this audit inspected the entire end-to-end backup, restore, media promotion, crash recovery, concurrency, locking, maintenance, and audit infrastructure. 

### Key Findings Summary
1. **Proven Robustness:** The foundational transactional core of the restore engine is exceptionally strong. The combination of dedicated MariaDB transactional isolation, foreign key topological sorting via Kahn's algorithm, strict hardcoded SQL protection for invariant `stock_movements.id = 3234`, write-ahead journaling (WAL) with HMAC chaining and `fsync` durability, and advisory kernel `flock` locking provides high integrity and zero corruption under normal and interrupted process execution.
2. **Critical Architectural Gaps Discovered:**
   - **Absence of Crash Recovery Invocation & CLI Tooling:** `SystemRestoreCrashRecoveryService` is implemented and thoroughly tested in unit tests, but it is **never invoked anywhere** in the application codebase, console commands, or boot providers. If a container or process crashes mid-restore, recovery does not run automatically, and no CLI command exists for an administrator to trigger it.
   - **Unresolved Restore Permitted to be Overwritten:** A newly initiated restore does not verify whether an older restore was left unresolved. If a crash occurs and an operator starts a new restore, the old quarantine folder and un-restored media may be permanently orphaned.
   - **Lack of Maintenance Mode & Queue Worker Quiescence:** `SystemRestoreService` does not put Laravel into maintenance mode (`php artisan down`) and does not pause/restart queue workers. Background workers executing via Hostinger's 1-minute cron (`queue:work database`) will continue reading and writing to tables while the restore engine has disabled foreign keys (`FOREIGN_KEY_CHECKS = 0`) and is purging data.
   - **Store Backup & Restore Lock Bypass:** `StoreBackupService` and `StoreRestoreService` do not check `RestoreWriterLock`, creating an unprotected concurrency window where a tenant can trigger store backups/restores during a global system restore.
   - **Asymmetric Storage Capacity Validation:** Preflight checks `disk_free_space()` exclusively on `storage_path('app')`, completely omitting `public_path('uploads')`. If public uploads reside on a separate mount or partition, media promotion can hit `ENOSPC` even if preflight passed.
   - **Absence of Retention Policies:** Completed backups, failed backups, WAL journals, quarantine folders, and snapshots accumulate indefinitely without pruning or size ceilings.
   - **Zero Super Admin Visibility:** While restore audits and commit decisions are recorded durably in the database, no API endpoints, UI screens, or CLI inspection tools exist for Super Admins to view restore history or audit logs.

### Approval Verdict
**CONDITIONAL APPROVAL — GATED ARCHITECTURAL REMEDIATION REQUIRED BEFORE PHASE 3.3 PRODUCTION RESTORE AUTHORIZATION.**  
Actual restore execution (`SystemRestoreCommand::handle()` executing `restoreService->restore()`) must remain **strictly disabled** until the critical operational gaps (Crash Recovery CLI, Unresolved Restore Preflight Check, Maintenance Mode/Queue Drain, and Store Lock Unification) are remediated under gated subphases.

---

## 2. Source Files and Methods Inspected

The following concrete source code files were inspected in their entirety:

| Component | File Path | Primary Responsibilities & Methods Audited |
|---|---|---|
| **System Restore Engine** | `app/Services/SystemRestoreService.php` | `restore()`, `computeTableDependencyOrder()`, `ingestTableJsonl()`, `validatePostIngestionIntegrity()`, `assertProtectedInvariant()`, error handling and rollback. |
| **Crash Recovery** | `app/Services/SystemRestoreCrashRecoveryService.php` | `recover()`, `queryCommitAuthoritative()`, status resolution (`STATE_CLEAN`, `STATE_ROLLED_FORWARD`, `STATE_ROLLED_BACK`, `STATE_UNCERTAIN_AMBIGUITY`). |
| **Preflight Validation** | `app/Services/SystemRestorePreflightService.php` | `runPreflight()`, `validateArchive()`, `validateSchemaCompatibility()`, `validateForeignKeysAndOrphans()`, `validateProtectedInvariant()`, capacity check. |
| **Restore CLI Command** | `app/Console/Commands/SystemRestoreCommand.php` | `handle()`, `resolveEncryptionKeySafely()`, dry-run / force flags, preflight execution, scope boundaries. |
| **Writer Lock** | `app/Services/RestoreWriterLock.php` | `acquire()`, `release()`, `getActiveLockMetadata()`, advisory `flock`, non-blocking, inode persistence. |
| **System Backup Engine** | `app/Services/SystemBackupService.php` | `createBackup()`, `discoverTables()`, `configureStatementTimeout()`, consistent snapshot, pre-restore snapshot authorization. |
| **Media Staging** | `app/Services/MediaStagingService.php` | `stageAndVerifyMedia()`, ZIP traversal prevention, symlink rejection, SHA-256 verification, resource limits. |
| **Media Promotion Engine** | `app/Services/MediaPromotionEngine.php` | `promoteFile()`, `quarantineFile()`, `rollbackQuarantine()`, `purgeQuarantine()`, `isSameDevice()`, `moveFileDurably()`. |
| **Promotion Journal (WAL)** | `app/Services/MediaPromotionJournal.php` | `open()`, `append()`, `readAll()`, HMAC-SHA256 integrity chaining, monotonic sequence validation, `fsync`. |
| **Durability Handler** | `app/Services/DirectoryDurabilityHandler.php` | `syncFile()`, `syncDirectory()`, `fflush()`, `fsync()`, Darwin/Linux VFS handling. |
| **Commit Decision Model** | `app/Models/SystemRestoreCommitDecision.php` | Migration and model for transactional commit audit records. |
| **Restore Audit Model** | `app/Models/SystemRestoreAudit.php` | Migration and model for lifecycle audit tracking. |
| **Backup Controller** | `app/Http/Controllers/Sadmin/SystemBackupController.php` | `index()`, `store()`, `show()`, `download()`, `verify()`, `destroy()`, Super Admin RBAC. |
| **Store Backup/Restore** | `app/Services/StoreBackupService.php`<br>`app/Services/StoreRestoreService.php` | Tenant-level backup and restore flows; concurrency and locking review. |
| **Console Schedule & Queues**| `app/Console/Kernel.php` | Scheduled commands, 1-minute `queue:work database` cron, prune commands. |

---

## 3. Actual Architecture and Execution Paths

```
                                    +-----------------------------------------+
                                    |       Super Admin Artisan CLI           |
                                    |   stockmate:system-restore {backup_uid} |
                                    +-----------------------------------------+
                                                         |
                                                         v
                                    +-----------------------------------------+
                                    |     SystemRestorePreflightService       |
                                    |   - Decrypt & verify ZIP archive        |
                                    |   - Verify manifest structure & HMAC    |
                                    |   - Check DB schema compatibility       |
                                    |   - Verify FK integrity (0 orphans)     |
                                    |   - Assert Invariant 3234 intact        |
                                    |   - Check storage/app disk capacity     |
                                    +-----------------------------------------+
                                                         |
                         [CURRENT CLI STOPS HERE -- RESTORE EXECUTION DISABLED]
                                                         |
                                                         v (When Authorized)
+--------------------------------------------------------------------------------------------------------+
|                                    SystemRestoreService::restore()                                      |
|                                                                                                        |
|  1. Acquire Exclusive Lock: RestoreWriterLock::acquire($restoreUid, TYPE_RESTORE)                      |
|  2. Create Audit Record: SystemRestoreAudit::create(['status' => 'started'])                           |
|  3. Run Pre-Restore Snapshot: SystemBackupService::createBackup(['is_pre_restore_snapshot' => true])   |
|  4. Decrypt Archive: Decrypt AES-256-CBC stream to storage/app/private/temp_decrypted_*.zip            |
|  5. Topological Sorting: Compute Kahn's algorithm ordering (ingestion: parents first; purge: leaves)    |
|  6. Assert Invariant: Pre-purge assertion that stock_movements.id=3234 matches canonical SHA-256      |
|  7. Configure Statement Timeout: SET SESSION max_statement_time = 30 (MariaDB)                         |
|  8. BEGIN TRANSACTION: $pdo->beginTransaction()                                                        |
|  9. Disable FKs: SET FOREIGN_KEY_CHECKS = 0                                                            |
| 10. Table Purge: DELETE FROM {table} in reverse FK order (WHERE id != 3234 on stock_movements)         |
| 11. Data Ingestion: Stream JSONL in dependency order (batch size: 250, monotonic deadline: 90s)        |
| 12. Re-enable FKs: SET FOREIGN_KEY_CHECKS = 1                                                          |
| 13. Validate Post-Ingestion: Invariant 3234 assertion, FK constraint assertions                       |
| 14. Media Staging: MediaStagingService::stageAndVerifyMedia() to storage/app/private/staging_media_*   |
| 15. Media Promotion & Quarantine:                                                                      |
|     - Open WAL Journal (restore_{restoreUid}.wal)                                                      |
|     - For each staged file:                                                                            |
|         * If destination exists: quarantineFile() -> INTENT_QUARANTINE -> rename/copy -> QUARANTINED   |
|         * promoteFile() -> Check pre-promotion SHA-256 -> INTENT_PROMOTE -> move/fsync -> PROMOTED     |
| 16. Record Commit Decision: INSERT INTO system_restore_commit_decisions (status: 'COMMITTED')          |
| 17. COMMIT TRANSACTION: $pdo->commit()                                                                 |
| 18. Purge Quarantine: Delete public and private quarantine directories                                 |
| 19. Close Journal & Update Audit: SystemRestoreAudit status = 'completed'                              |
| 20. FINALLY Block:                                                                                     |
|     - SET FOREIGN_KEY_CHECKS = 1                                                                       |
|     - Delete temporary ZIP and extracted JSONL directories                                             |
|     - Release lock: RestoreWriterLock::release()                                                       |
+--------------------------------------------------------------------------------------------------------+
```

---

## 4. In-Depth Analysis of the Eight Required Architecture Areas

### Area A: Crash Recovery Lifecycle
- **Interrupted Restore Detection:** Currently, the system uses two durable records: the `system_restore_commit_decisions` table in MariaDB and the `.wal` journal on the filesystem. When a crash occurs, `SystemRestoreCrashRecoveryService::recover()` determines whether the transaction committed (`COMMITTED`), never committed (`NOT_COMMITTED`), or whether the state is ambiguous due to database failure (`CRITICAL_RESTORE_COMMIT_AMBIGUITY`).
- **Gaps Identified:**
  1. `SystemRestoreCrashRecoveryService` is **completely orphaned from execution paths**. It is only instantiated inside `tests/Feature/SystemRestoreMediaPromotionTest.php`. It is never called by any console command, HTTP controller, event listener, or service provider.
  2. If the application or Docker container crashes mid-restore, **no automatic recovery occurs on reboot**. The application boots normally, serving requests while quarantined files sit in `.quarantine_*` and incomplete staged media sits in `staging_media_*`.
  3. A new restore can be initiated while an old restore remains unresolved, permanently orphaning the crashed restore's quarantine files.
  4. If a restore crashes during media promotion and rolls back, any **brand-new files** introduced by the backup (which had no prior file in quarantine) are not cleaned up, as `rollbackQuarantine()` only iterates over files present in quarantine.

### Area B: Recovery CLI Architecture
- **Current CLI State:** `SystemRestoreCommand.php` (`php artisan stockmate:system-restore {backup_uid}`) currently executes **only preflight validation**. Line 133 explicitly notes: `"Destructive database restoration against the live business database remains disabled."` Even if `--force` is supplied, `--force` only bypasses interactive `confirm()` dialogs; it does not bypass the execution restriction.
- **Gaps Identified:**
  1. No CLI recovery command exists (e.g. `php artisan stockmate:restore-recover {restore_uid}`).
  2. No CLI diagnostic or status command exists (e.g. `php artisan stockmate:restore-status`) to allow an operator to inspect lingering journals, quarantine directories, or unfinished audit records in a read-only manner.
  3. Preflight does not check whether any unresolved restore or dangling WAL journal exists before declaring preflight "passed".

### Area C: Backup and Restore Locking
- **Verified Capabilities:**
  1. Advisory kernel `flock(LOCK_EX | LOCK_NB)` on persistent inode `storage/app/private/locks/system_restore.lock`.
  2. Multi-process mutual exclusion verified: backups cannot run during restores, restores cannot run during backups, and two backups cannot run concurrently.
  3. Abrupt termination (`SIGKILL`) releases the file descriptor automatically via OS kernel file table cleanup.
  4. Pre-restore snapshot bypass is strictly tied to in-memory instance ownership (`$this->lock->isAcquired() === true` under `TYPE_RESTORE` with matching `owner_uid`).
- **Gaps Identified:**
  1. **Tenant Store Backup Lock Exemption:** Neither `StoreBackupService` nor `StoreRestoreService` references `RestoreWriterLock`. A tenant admin can invoke `POST /api/store-backups` or `POST /api/store-backups/restore` during a full system restore, causing concurrent queries while `FOREIGN_KEY_CHECKS = 0` and tables are being truncated.

### Area D: Maintenance Mode and Application Traffic
- **Current State:** `SystemRestoreService::restore()` does not interact with Laravel's maintenance mode (`php artisan down` / `PreventRequestsDuringMaintenance`).
- **Gaps Identified:**
  1. **Active HTTP Traffic:** Web users, cashier terminals, and external API integrations can submit transactions while restore is purging tables.
  2. **Background Queue Workers:** `app/Console/Kernel.php` schedules `queue:work database --stop-when-empty` every minute. Standard Laravel maintenance mode does **not** stop running CLI queue workers. A worker processing a queued job during table purge will encounter missing tables or write corrupted records.
  3. **No Drain Period:** Even if `down` were invoked, in-flight HTTP requests already past middleware will execute queries concurrently unless a drain period (e.g. 5–10s) is enforced before beginning table purge.

### Area E: Storage Capacity and Filesystem Safety
- **Verified Capabilities:**
  1. `MediaPromotionEngine::isSameDevice()` accurately inspects filesystem device boundaries (`stat()['dev']`). Same-device operations use atomic `rename()`, while cross-device operations fall back to `.part` streaming with fsync.
  2. Path traversal attacks (`../`, `%2e%2e/`, absolute paths) are comprehensively blocked by `MediaStagingService`.
- **Gaps Identified:**
  1. **Asymmetric Disk Check:** `SystemRestorePreflightService` calls `disk_free_space(storage_path('app'))` but **never checks `public_path('uploads')`**. On installations where `public/uploads` is a separate mount, partition, or symlink, preflight is blind to public storage capacity.
  2. **Underestimated Space Multiplier:** Preflight calculates required space as `$archiveValidation['uncompressed_size'] * 3`. This accounts only for database JSONL uncompressed size and the pre-restore DB snapshot. It completely omits media staging, media quarantine, and promoted media files. Total peak space can exceed 5x–6x archive size.
  3. **Inode Exhaustion:** Filesystems with millions of small files can run out of inodes even when gigabytes of disk space remain. Inodes are currently unmonitored.

### Area F: Journal, Backup, and Snapshot Retention
- **Current State:** No automated retention or pruning logic exists for backup archives, restore journals, quarantine folders, or snapshots.
- **Gaps Identified:**
  1. `storage/app/backups/system/` stores all completed `.smb` archives indefinitely.
  2. `storage/app/private/journals/` retains every `.wal` journal forever.
  3. Pre-restore snapshots (`pre_restore_snapshot_*.smb`) are never pruned.
  4. Quarantines from aborted restores linger indefinitely unless manually found and deleted.
  5. The `system_restore_commit_decisions` table grows monotonically without archiving.

### Area G: Restore Audit and Super Admin Visibility
- **Current State:** `SystemRestoreAudit` and `SystemRestoreCommitDecision` tables exist and are explicitly protected from table purge via `EXCLUDED_PURGE_TABLES`.
- **Gaps Identified:**
  1. **Zero Super Admin API / UI:** `routes/sadmin.php` has routes for backups (`system-backups.index`, `store`, `show`, `download`, `verify`, `destroy`), but **no routes exist for system restore audits**.
  2. A Super Admin cannot view restore history, preflight history, or rollback logs in the UI.
  3. No CLI command exists to query audit tables.

### Area H: Hostinger Deployment Constraints
- **Documented Hosting Constraints:**
  1. **PHP Memory Ceiling:** Hostinger Business/Cloud plans enforce 256MB–512MB memory limits. While `SystemRestoreService` streams tables in 250-row chunks, large JSONL files or ZipArchive operations can spike memory usage.
  2. **HTTP Timeouts (60–120s):** `SystemBackupController::store` creates backups synchronously within HTTP requests. For large databases, this will trigger HTTP 504 Gateway Timeout. System restore is rightly restricted to CLI, which avoids HTTP timeouts.
  3. **Cron Frequency & Overlap:** Queue cron runs every minute. If a restore takes 90 seconds, queue workers will trigger concurrently unless paused.
  4. **SSH Disconnections:** Running `php artisan stockmate:system-restore` via SSH can abort if the network drops (SIGHUP). Commands must run under `nohup` or `tmux`.

---

## 5. Security and Correctness Assessment Scorecard

The twelve (12) required assessment dimensions scored against actual source code evidence:

| # | Dimension | Score | Code Evidence & Justification |
|---|---|:---:|---|
| **01** | Database transaction safety | **PASS** | Atomic MariaDB transaction; `computeTableDependencyOrder()` Kahn's algorithm prevents FK violations; hardcoded SQL exclusion (`WHERE id != 3234`); automatic MariaDB rollback on connection drop; dedicated `READ COMMITTED` commit decision checks. |
| **02** | Protected invariant preservation | **PASS** | Row 3234 verified before, during, and after restore via `assertProtectedInvariant()` and `validateProtectedInvariant()`. SHA-256 fingerprint `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58` remains 100% matched and intact. |
| **03** | Media transaction safety | **PASS** | `MediaPromotionEngine` enforces write-ahead logging before any file move; quarantine before overwrite; SHA-256 validation before and after staging; atomic local rename with directory sync. |
| **04** | Crash recovery lifecycle | **CONDITIONAL** | Algorithmically complete in `SystemRestoreCrashRecoveryService`, but **never invoked** automatically on application boot, container reboot, or in CLI commands. Fails to clean newly introduced files on rollback. |
| **05** | Locking and concurrency | **CONDITIONAL** | `SystemBackupService` and `SystemRestoreService` have unified kernel `flock` and mutual exclusion. However, `StoreBackupService` and `StoreRestoreService` do not check the lock, allowing tenant store backups during a system restore. |
| **06** | Filesystem durability | **PASS** | `DirectoryDurabilityHandler` enforces `fflush()`, `fsync()`, directory handle syncing, and Darwin/Linux VFS classification. Checked and tested. |
| **07** | Disk capacity safety | **CONDITIONAL** | Preflight only checks `storage_path('app')` and ignores `public_path('uploads')`. Space multiplier (3x) omits media staging and quarantine. Inodes are unmonitored. |
| **08** | CLI safety | **PASS** | `SystemRestoreCommand` is preflight-only; actual restore execution is completely disabled; `--force` does not enable restore; encryption key input is masked and supports secure key-file with `0400`/`0600` permissions. |
| **09** | Maintenance mode safety | **FAIL** | Restore engine does not enable maintenance mode (`down`), does not drain in-flight web requests, and does not pause/restart background queue workers. |
| **10** | Auditability | **CONDITIONAL** | Detailed audit logs written to `system_restore_audits` and `system_restore_commit_decisions`, surviving table purge. However, **zero UI, API, or CLI visibility** exists for Super Admins. |
| **11** | Retention and cleanup | **FAIL** | No retention policy or pruning command exists for completed backup archives, WAL journals, failed backups, pre-restore snapshots, or commit decision records. Storage growth is unbounded. |
| **12** | Hostinger readiness | **CONDITIONAL** | Restore is safely CLI-only, avoiding web timeouts. But absence of maintenance mode, queue worker overlap, and synchronous web backup creation in `SystemBackupController` represent significant production risks. |

---

## 6. Comprehensive Risk Findings

### Critical Risks (Must Remediate Before Production Restore Authorization)
- **CRIT-01: Container Restart / Crash Leaves Restore Unresolved:** No startup hook or daemon exists to invoke `SystemRestoreCrashRecoveryService`. Quarantined files remain trapped and operational media remains corrupted after an unhandled container crash.
- **CRIT-02: New Restore Allowed While Old Restore Unresolved:** `SystemRestorePreflightService` does not check for existing `.wal` journals or quarantine folders. A new restore can run over a crashed restore, permanently orphaning the crashed restore's media.
- **CRIT-03: Queue Workers Active During Table Purge:** Background queue workers running via cron (`queue:work database`) mutate tables while `FOREIGN_KEY_CHECKS = 0` and data is being purged/streamed.

### High Risks (Should Remediate in Phase 3.3)
- **HIGH-01: Store Backup/Restore Bypasses Restore Writer Lock:** Tenant backup/restore endpoints (`/api/store-backups`) do not check `RestoreWriterLock`, creating data corruption risks if run concurrently with a system restore.
- **HIGH-02: Missing Recovery CLI Tooling:** Administrators have no CLI command to query restore status, check active locks, or trigger crash recovery.
- **HIGH-03: Asymmetric Storage Capacity Preflight:** Preflight ignores `public_path('uploads')` free space, creating potential `ENOSPC` failures on multi-device or split-mount configurations.
- **HIGH-04: Un-Quarantined New Files Orphaned on Crash Rollback:** If a restore crashes mid-promotion, newly added files (that had no prior file in quarantine) are not removed by `rollbackQuarantine()`.

### Medium Risks (Operational Hardening)
- **MED-01: Unbounded Storage Growth:** No retention or automated pruning for backup archives, pre-restore snapshots, or WAL journals.
- **MED-02: Zero Super Admin Audit Visibility:** No Super Admin UI or API endpoints to view system restore history or audit records.
- **MED-03: Synchronous Web Backup Creation:** `SystemBackupController::store` creates backups synchronously over HTTP, risking 504 timeouts on large databases.

---

## 7. Recommended Implementation Roadmap (Independently Gated Subphases)

To resolve the identified gaps before any production restore execution is authorized, the following modular, independently gated roadmap is recommended:

```
+---------------------------------------------------------------------------------------+
| PHASE 2B-2C-3.2: Architecture Review & Safety Assessment (Current Phase -- CLOSED)     |
+---------------------------------------------------------------------------------------+
                                           |
                                           v
+---------------------------------------------------------------------------------------+
| GATE 3.3.1: Recovery CLI, Status Diagnostics, and Unresolved Restore Detection         |
| - Implement `stockmate:restore-status` (read-only diagnostic)                         |
| - Implement `stockmate:restore-recover {restore_uid}` (idempotent crash recovery CLI)  |
| - Add preflight check: Fail closed if unresolved `.wal` or quarantine exists          |
| - Files: SystemRestoreCommand.php, SystemRestorePreflightService.php, new RecoveryCmd  |
+---------------------------------------------------------------------------------------+
                                           |
                                           v
+---------------------------------------------------------------------------------------+
| GATE 3.3.2: Operational Traffic Quiescence & Queue Worker Safety                      |
| - Enforce maintenance mode (`down`) with secret bypass token during restore           |
| - Implement queue drain & worker pause (`queue:restart` / worker drain poll)          |
| - Guarantee maintenance mode and queue resumption in `finally` block                  |
| - Files: SystemRestoreService.php, app/Console/Kernel.php                             |
+---------------------------------------------------------------------------------------+
                                           |
                                           v
+---------------------------------------------------------------------------------------+
| GATE 3.3.3: Unified Locking across All Backup & Restore Entry Points                  |
| - Integrate `RestoreWriterLock` into `StoreBackupService` and `StoreRestoreService`   |
| - Ensure tenant operations fail fast with 423 Locked during system operations         |
| - Files: StoreBackupService.php, StoreRestoreService.php                              |
+---------------------------------------------------------------------------------------+
                                           |
                                           v
+---------------------------------------------------------------------------------------+
| GATE 3.3.4: Dual-Device Storage Capacity & Inode Preflight Hardening                  |
| - Independently check free space on `storage_path('app')` AND `public_path('uploads')` |
| - Include media staging, quarantine, and promotion in required capacity formula       |
| - Verify free inode count where POSIX functions are supported                         |
| - Files: SystemRestorePreflightService.php                                            |
+---------------------------------------------------------------------------------------+
                                           |
                                           v
+---------------------------------------------------------------------------------------+
| GATE 3.3.5: Safe Retention, Pruning & Clean Rollback for New Media                    |
| - Enhance `SystemRestoreCrashRecoveryService` to unlink un-quarantined promoted files |
| - Implement safe retention rules for backup archives, snapshots, and old journals    |
| - Never delete pre-restore recovery snapshots of unresolved restores                  |
| - Files: SystemRestoreCrashRecoveryService.php, SystemBackupService.php               |
+---------------------------------------------------------------------------------------+
                                           |
                                           v
+---------------------------------------------------------------------------------------+
| GATE 3.3.6: Super Admin Restore Audit API & Live Verification Gate                    |
| - Implement read-only Super Admin audit endpoints: `GET /sadmin/system-restore-audits`|
| - Provide detailed restore lifecycle inspection in Super Admin panel                  |
| - Conduct final end-to-end rehearsal in isolated Docker test container                |
| - Authorize CLI `--force` restore execution ONLY after all gates pass                 |
| - Files: SystemBackupController.php, routes/sadmin.php, SystemRestoreCommand.php      |
+---------------------------------------------------------------------------------------+
```

---

## 8. Verification and Invariant Confirmation

### 1. Source Code & Git Immutability Verification
- Zero application source code files were edited or created.
- Zero database migrations were run.
- Zero Git commits, pushes, resets, or branch switches were executed.
- Zero actual restores were executed (`--force` was never enabled).
- Zero calls were made to Hostinger or live production (`https://stockmate.pnextmedia.com`).

### 2. Protected Invariant Verification (`stock_movements.id = 3234`)
Verified via `SystemRestorePreflightService::validateProtectedInvariant()` against the live MariaDB container:
```json
{
    "valid": true,
    "id": 3234,
    "canonical_hash": "3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58",
    "product_verified": true,
    "warehouse_verified": true
}
```
**Canonical SHA-256:** `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58` (**100% MATCH / UNTOUCHED**).

---

## 9. Official Recommendation & Next Steps

1. **Accept Phase 2B-2C-3.2 as Complete:** The architecture review and production safety assessment is officially concluded with zero code modifications and 100% preservation of all business data.
2. **Do Not Enable Restore Execution Yet:** Keep actual restore execution disabled in `SystemRestoreCommand.php`.
3. **Authorize Next Approval Gate (Phase 3.3.1):** Proceed to implement Gate 3.3.1 (Recovery CLI, Status Diagnostics, and Unresolved Restore Detection).
