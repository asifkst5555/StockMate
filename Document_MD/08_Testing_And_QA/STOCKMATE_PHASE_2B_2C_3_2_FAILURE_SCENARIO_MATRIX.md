# STOCKMATE — PHASE 2B-2C-3.2
# COMPREHENSIVE FAILURE-SCENARIO MATRIX & RECOVERY ASSESSMENT

**Document Version:** 1.0  
**Audit Date:** 2026-11-27  
**Project:** `digital-inventory-with-pos`  
**Target Environment:** Local Docker (`digital_inventory_pos_app`, `digital_inventory_pos_mysql`) & Hostinger Production Analysis  
**Mode:** Strictly Read-Only Architecture Review & Production Safety Assessment  
**Protected Invariant:** `stock_movements.id = 3234` (`3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`)

---

## Executive Summary

This failure-scenario matrix provides an exhaustive, code-grounded analysis of eighteen (18) critical failure modes across the StockMate System Backup, Transactional Restore, Media Staging, Media Promotion, Locking, and Crash Recovery subsystems.

Every scenario evaluates the **exact current codebase** (`SystemRestoreService.php`, `SystemRestoreCrashRecoveryService.php`, `MediaPromotionEngine.php`, `MediaPromotionJournal.php`, `RestoreWriterLock.php`, `SystemBackupService.php`, `SystemRestorePreflightService.php`, and `SystemRestoreCommand.php`). 

No scenario is marked tested unless an authentic automated test exists in the test suite; theoretical evaluations are explicitly distinguished as analyzed.

---

## 1. Summary Matrix

| ID | Failure Scenario | Deterministic Recovery? | Operator Needed? | Risk Level | Current Code Status |
|---|---|:---:|:---:|:---:|---|
| **01** | Process killed before restore transaction starts | **YES** | **NO** | **LOW** | Handled; temp files remain on disk |
| **02** | Process killed during database restore | **YES** | **NO** | **LOW** | MariaDB automatically rolls back uncommitted transaction |
| **03** | Process killed immediately before DB commit | **YES** | **NO** | **LOW** | MariaDB rolls back commit-decision row; recovery sees NOT_COMMITTED |
| **04** | Process killed immediately after DB commit | **YES** | **CONDITIONAL** | **MEDIUM** | DB committed; recovery rolls forward, but requires manual recovery trigger |
| **05** | MariaDB unavailable during commit resolution | **YES** (Fails Closed) | **YES** | **HIGH** | Throws `CRITICAL_RESTORE_COMMIT_AMBIGUITY`; preserves quarantine |
| **06** | Process killed during media quarantine | **YES** | **CONDITIONAL** | **MEDIUM** | WAL journal intact; recovery rolls back quarantine if triggered |
| **07** | Process killed during media promotion | **PARTIAL** | **YES** | **HIGH** | Existing files restored, but new un-quarantined files remain orphaned |
| **08** | Disk full during media staging | **YES** | **NO** | **LOW** | Fails closed; partial files unlinked; DB transaction not started |
| **09** | Disk full during quarantine | **CONDITIONAL** | **YES** | **HIGH** | Same-device rename may succeed; cross-device copy fails; rollback may fail |
| **10** | Filesystem sync failure (`fsync` / directory sync) | **YES** | **NO** | **LOW** | Throws `FilesystemDurabilityException`; triggers immediate rollback |
| **11** | Lock owner killed with SIGKILL | **YES** | **NO** | **LOW** | OS kernel releases `flock` descriptor; subsequent acquire succeeds |
| **12** | Container restart while restore is unresolved | **NO** | **YES** | **CRITICAL** | No startup recovery hook; unresolved WAL & quarantine sit idle |
| **13** | New backup attempted during restore | **YES** | **NO** | **LOW** | Blocked immediately by `RestoreWriterLock` |
| **14** | New restore attempted while recovery unresolved | **NO** | **YES** | **CRITICAL** | Lock is free; preflight does not check unresolved WAL; old media lost |
| **15** | Queue worker writes data during maintenance/restore | **NO** | **YES** | **CRITICAL** | Maintenance mode not enabled; worker mutates tables during purge |
| **16** | External upload modifies a file during restore | **NO** | **YES** | **HIGH** | Web traffic not suspended; concurrent upload overwritten or corrupted |
| **17** | Public and private directories on different devices | **YES** | **NO** | **MEDIUM** | Handled by `.part` stream copying; capacity check omits public root |
| **18** | Recovery journal has truncated/invalid HMAC record | **YES** (Fails Closed) | **YES** | **HIGH** | Fails closed on HMAC check; refuses blind rollback or purge |

---

## 2. Exhaustive Scenario Analysis

---

### Scenario 01: Process Killed Before Restore Transaction Starts
- **Trigger:** Process terminates (OOM, `kill -9`, power loss) during preflight validation, pre-restore snapshot creation, or archive decompression (`temp_decrypted_*.zip`).
- **Initial System State:**
  - `RestoreWriterLock` acquired (`system_restore.lock`).
  - `SystemRestoreAudit` recorded with `status = 'started'`.
  - Database connection is clean; no database transaction has begun (`inTransaction = false`).
  - Operational tables and invariant row 3234 are 100% untouched.
  - Temporary files may exist in `storage/app/private/temp_restore_{restoreUid}`.
- **Expected System State:**
  - Zero database mutations.
  - Lock released.
  - Temporary files cleaned up or marked for reclamation.
  - Audit marked failed.
- **Current Actual Behavior:**
  - OS kernel automatically releases advisory `flock` on `system_restore.lock`.
  - Database is completely untouched.
  - `temp_restore_{restoreUid}` and `temp_decrypted_{restoreUid}.zip` remain abandoned on disk until manually removed.
  - `system_restore_audits` remains indefinitely in `status = 'started'`.
- **Determinism:** **Deterministic**. Database integrity is 100% intact.
- **Operator Intervention:** **None required** for data integrity. Manual directory cleanup recommended for abandoned temporary files.
- **Risk Level:** **LOW**.
- **Recommended Remediation:** Implement an automatic garbage collection task or preflight scan that detects orphaned `temp_restore_*` directories older than 2 hours.

---

### Scenario 02: Process Killed During Database Restore
- **Trigger:** Process killed while `SystemRestoreService` is in the middle of executing table purges (`DELETE FROM ...`) or streaming JSONL data (`ingestTableJsonl()`).
- **Initial System State:**
  - MariaDB transaction is active (`inTransaction = true`).
  - Session has executed `SET FOREIGN_KEY_CHECKS = 0`.
  - Some tables have been purged or partially populated.
  - Media staging may have completed, but promotion has NOT occurred.
  - Commit decision has NOT been written.
- **Expected System State:**
  - MariaDB rolls back entire transaction to initial state.
  - All original records, tables, foreign keys, and row 3234 remain completely intact.
  - Staging artifacts removed.
- **Current Actual Behavior:**
  - When the PHP CLI process terminates, the socket/connection to MariaDB closes abruptly.
  - MariaDB engine detects connection closure with an uncommitted transaction and executes an automatic internal `ROLLBACK`.
  - Foreign key checks revert to default upon connection close.
  - Row 3234 and all original tables remain identical to their pre-restore state.
  - Lock descriptor is closed and freed by the OS kernel.
  - Extracted JSONL data files remain on disk.
- **Determinism:** **Deterministic**. MariaDB ACID engine guarantees complete rollback.
- **Operator Intervention:** **None required** for database state.
- **Risk Level:** **LOW**.
- **Recommended Remediation:** Ensure recovery CLI marks the audit record as `rolled_back` upon detecting an orphaned restore record whose database connection dropped.

---

### Scenario 03: Process Killed Immediately Before DB Commit
- **Trigger:** Process killed at line 337 in `SystemRestoreService.php`—after the authoritative commit decision record (`INSERT INTO system_restore_commit_decisions ... 'COMMITTED'`) was executed within the transaction, but before `$pdo->commit()` is executed.
- **Initial System State:**
  - All tables purged and repopulated.
  - Media files staged, quarantined, and promoted.
  - Commit decision record inserted *inside* the uncommitted database transaction.
  - Journal contains `PROMOTED` and `QUARANTINED` events.
  - `$pdo->commit()` has not yet executed.
- **Expected System State:**
  - Because `$pdo->commit()` was not reached, MariaDB rolls back the entire transaction.
  - The `system_restore_commit_decisions` row is also rolled back and does not exist in the database.
  - Media promotions must be rolled back, and quarantined files restored to operational directories.
- **Current Actual Behavior:**
  - MariaDB rolls back the uncommitted transaction.
  - `system_restore_commit_decisions` contains zero rows for `restore_uid`.
  - When `SystemRestoreCrashRecoveryService::recover()` runs, `queryCommitAuthoritative()` opens an independent PDO connection with `READ COMMITTED` isolation.
  - The query finds no committed record and returns `false` (`NOT_COMMITTED`).
  - Recovery triggers `engine->rollbackQuarantine()`, restoring all original media from quarantine.
  - Quarantines are purged after restoration. Recovery reports `STATE_ROLLED_BACK`.
- **Determinism:** **Deterministic**. Tested and confirmed in `SystemRestoreMediaPromotionTest::test_crash_recovery_rolls_back_when_uncommitted`.
- **Operator Intervention:** **Conditional** (operator must trigger recovery command or script, since no automatic boot recovery currently runs).
- **Risk Level:** **LOW** (algorithmically sound; requires trigger integration).
- **Recommended Remediation:** Connect `SystemRestoreCrashRecoveryService` to startup/preflight hooks so recovery runs automatically.

---

### Scenario 04: Process Killed Immediately After DB Commit
- **Trigger:** Process killed at line 340 in `SystemRestoreService.php`—immediately after `$pdo->commit()` successfully commits the database transaction, but before quarantine directories are purged or `$audit->update(['status' => 'completed'])` runs.
- **Initial System State:**
  - MariaDB transaction is committed.
  - `system_restore_commit_decisions` record is permanently committed (`status = 'COMMITTED'`).
  - Media files are promoted and active.
  - Quarantine directories still exist on disk (`public/uploads/.quarantine_{restoreUid}`).
  - Journal file still exists.
  - Audit record remains in `status = 'validating'` or `'restoring'`.
- **Expected System State:**
  - System recognizes database commit was authoritative.
  - Quarantined files are safely purged to reclaim disk space.
  - Promoted media remains in place.
  - System rolls forward to `STATE_ROLLED_FORWARD`.
- **Current Actual Behavior:**
  - `SystemRestoreCrashRecoveryService::recover()` queries `system_restore_commit_decisions` using a dedicated READ COMMITTED connection.
  - It finds `status = 'COMMITTED'` and returns `true`.
  - It triggers `engine->purgeQuarantine()`, deleting both public and private quarantine folders.
  - Journal is closed. Recovery returns `STATE_ROLLED_FORWARD`.
- **Determinism:** **Deterministic**. Tested and confirmed in `SystemRestoreMediaPromotionTest::test_crash_recovery_rolls_forward_when_committed`.
- **Operator Intervention:** **Conditional** (must invoke recovery to delete lingering quarantine directories).
- **Risk Level:** **MEDIUM** (data is safe, but quarantine files linger until recovery runs).
- **Recommended Remediation:** Automate recovery execution on startup and provide CLI inspection.

---

### Scenario 05: MariaDB Unavailable During Commit Resolution
- **Trigger:** Recovery process attempts to reconcile a crashed restore, but MariaDB is offline, crashing, unreachable, or rejecting connections.
- **Initial System State:**
  - Crash recovery is invoked.
  - Journal exists with media events.
  - Quarantine directory exists with original media.
  - Database status cannot be established.
- **Expected System State:**
  - System MUST NOT assume database was committed (which would purge quarantine and destroy original media).
  - System MUST NOT assume database rolled back (which would overwrite restored media if DB actually committed).
  - Must FAIL CLOSED with explicit ambiguity error.
- **Current Actual Behavior:**
  - `queryCommitAuthoritative()` catches PDO connection failure and returns `null`.
  - Line 62 of `SystemRestoreCrashRecoveryService.php`:
    ```php
    if ($isCommitted === null) {
        Log::critical("CRITICAL: Ambiguous restore commit outcome for {$restoreUid}...");
        throw new RuntimeException("CRITICAL_RESTORE_COMMIT_AMBIGUITY: Authoritative database commit outcome could not be established...");
    }
    ```
  - Operation halts immediately. No files are moved, deleted, or purged.
- **Determinism:** **Deterministic (Fail-Closed)**. Tested and confirmed in `SystemRestoreMediaPromotionTest::test_crash_recovery_fails_closed_when_database_uncertain`.
- **Operator Intervention:** **Required**. Administrator must restore MariaDB availability before recovery can proceed.
- **Risk Level:** **HIGH** (system is stalled until database connectivity is restored).
- **Recommended Remediation:** Provide a clear CLI recovery diagnostic that reports the exact database connection failure and instructions for administrator intervention.

---

### Scenario 06: Process Killed During Media Quarantine
- **Trigger:** Process killed while iterating through operational media and moving existing files into quarantine (lines 311–313 of `SystemRestoreService.php`).
- **Initial System State:**
  - Some files have been moved to quarantine; others remain in operational directory.
  - Database transaction is still open and uncommitted.
  - WAL journal contains `INTENT_QUARANTINE` and `QUARANTINED` events for moved files.
- **Expected System State:**
  - Uncommitted database transaction rolls back.
  - Quarantined files are moved back to their original locations.
  - Operational media directory restored to pre-restore state.
- **Current Actual Behavior:**
  - Process termination causes MariaDB to roll back the open transaction.
  - `queryCommitAuthoritative()` returns `false` (NOT_COMMITTED).
  - `rollbackQuarantine()` iterates through `public/uploads/.quarantine_{restoreUid}` and moves all quarantined files back to their exact relative paths under `public/uploads`.
  - Quarantine directory is purged. Recovery reports `STATE_ROLLED_BACK`.
- **Determinism:** **Deterministic**.
- **Operator Intervention:** **Conditional** (requires triggering recovery).
- **Risk Level:** **MEDIUM**.
- **Recommended Remediation:** Add verification step during rollback to ensure destination permissions and checksums match the pre-quarantine state.

---

### Scenario 07: Process Killed During Media Promotion
- **Trigger:** Process killed while promoting staged files into the operational directory (lines 315–317 of `SystemRestoreService.php`).
- **Initial System State:**
  - Staged files have been partially copied/renamed into `public/uploads`.
  - Quarantined files reside in `.quarantine_{restoreUid}`.
  - Database transaction is still uncommitted.
  - WAL journal contains `INTENT_PROMOTE` and `PROMOTED` records for files that finished promotion.
- **Expected System State:**
  - Database transaction rolls back.
  - Original media restored from quarantine.
  - Any newly introduced files (which had no pre-existing file in quarantine) are removed from the operational directory.
- **Current Actual Behavior:**
  - MariaDB rolls back the transaction.
  - `rollbackQuarantine()` moves all files from quarantine back to the operational directory, correctly overwriting any newly promoted files that had replaced an existing file.
  - **Gaps Identified:** If the backup contained a brand new file (which did not previously exist in the operational directory, and therefore had no entry in quarantine), that file remains in `public/uploads` because `rollbackQuarantine()` only iterates over files in quarantine!
  - It does NOT consult the WAL journal's `PROMOTED` records to unlink newly created files that have no quarantine source.
- **Determinism:** **PARTIAL**. Pre-existing files are restored safely, but orphaned new files linger in operational storage.
- **Operator Intervention:** **Required** if clean-slate media rollback is required.
- **Risk Level:** **HIGH**.
- **Recommended Remediation:** Enhance `SystemRestoreCrashRecoveryService` to read the WAL journal and explicitly unlink any destination file recorded in a `PROMOTED` event that does NOT exist in quarantine during a rollback.

---

### Scenario 08: Disk Full During Media Staging
- **Trigger:** Disk space is exhausted (`ENOSPC`) while `MediaStagingService` is extracting media files from `temp_decrypted_*.zip` to `storage/app/private/staging_media_{restoreUid}`.
- **Initial System State:**
  - Database transaction has NOT started.
  - Staging service is unzipping media files one by one.
- **Expected System State:**
  - Extraction aborts immediately.
  - Any partially extracted files are cleaned up.
  - Restore operation fails closed.
  - Database and operational media remain 100% untouched.
- **Current Actual Behavior:**
  - `fopen`, `fwrite`, or `copy` throws `MediaStagingException`.
  - Catch block in `MediaStagingService` invokes recursive directory cleanup on the staging folder.
  - `SystemRestoreService` catches the exception before database transaction begins.
  - Temporary ZIP and extraction folders are deleted in `finally`.
  - Invariant row 3234 and live database are completely untouched.
- **Determinism:** **Deterministic**. Tested and confirmed in `MediaStagingServiceTest`.
- **Operator Intervention:** **None required**.
- **Risk Level:** **LOW**.
- **Recommended Remediation:** Preflight capacity checks should calculate staging requirements upfront to prevent reaching ENOSPC during staging.

---

### Scenario 09: Disk Full During Quarantine
- **Trigger:** Disk space runs out while moving existing operational files into the quarantine directory.
- **Initial System State:**
  - Database transaction is open.
  - Some files quarantined, some un-quarantined.
- **Expected System State:**
  - Restore aborts.
  - Database transaction rolls back.
  - Quarantined files restored.
- **Current Actual Behavior:**
  - On the same filesystem device: `rename()` only updates directory inode entries and typically requires zero additional data blocks, so quarantine often succeeds even if disk is full.
  - On separate devices (cross-device): `copyStreamDurable()` attempts to write `.part` stream, which fails with `fwrite() === false` or `ENOSPC`.
  - Exception is caught in `SystemRestoreService::restore()`.
  - Database transaction is rolled back via `$pdo->rollBack()`.
  - `catch` block invokes `rollbackQuarantine()`.
  - **Failure Mode:** If disk is 100% full, moving files back across devices in `rollbackQuarantine()` will ALSO fail because streaming copy cannot write the destination file!
- **Determinism:** **Conditional**. Fully deterministic on same device; non-deterministic on cross-device if disk is 100% full.
- **Operator Intervention:** **Required** on cross-device disk exhaustion.
- **Risk Level:** **HIGH**.
- **Recommended Remediation:** Enforce a strict disk space buffer (e.g. minimum 20% or 2x backup size free) on BOTH private and public filesystems prior to beginning restore.

---

### Scenario 10: Filesystem Sync Failure (`fsync` / Directory Sync)
- **Trigger:** Operating system or hardware storage controller fails an `fsync()` or `fflush()` call on a WAL journal, lock file, or directory.
- **Initial System State:**
  - File written, sync attempted via `DirectoryDurabilityHandler::syncFile()` or `syncDirectory()`.
- **Expected System State:**
  - Fails closed immediately.
  - Incomplete file unlinked.
  - Throws `FilesystemDurabilityException`.
  - Restore aborts and rolls back.
- **Current Actual Behavior:**
  - `DirectoryDurabilityHandler` detects `fflush === false` or `fsync === false` (using `is_resource()` and error classification).
  - Throws `FilesystemDurabilityException`.
  - `MediaPromotionEngine` and `MediaPromotionJournal` abort immediately without writing the completion event.
  - `SystemRestoreService` rolls back the database transaction and restores any quarantined files.
- **Determinism:** **Deterministic**. Tested and confirmed in `MediaStagingServiceTest` and `SystemRestoreMediaPromotionTest`.
- **Operator Intervention:** **None required**.
- **Risk Level:** **LOW**.
- **Recommended Remediation:** Current implementation is solid and verified.

---

### Scenario 11: Lock Owner Killed with SIGKILL
- **Trigger:** Process holding `RestoreWriterLock` is abruptly killed with `kill -9` or kernel OOM reaper.
- **Initial System State:**
  - Process held active kernel `flock` on `storage/app/private/locks/system_restore.lock`.
  - File contains JSON metadata with PID, owner UID, and type.
- **Expected System State:**
  - Kernel automatically releases lock descriptor.
  - Subsequent backup or restore process can acquire the lock immediately without deadlock or requiring manual file deletion.
  - Stale JSON metadata on disk must NOT permit unauthorized pre-restore bypass.
- **Current Actual Behavior:**
  - Linux kernel automatically closes all open file descriptors for the deceased process, clearing the `LOCK_EX` advisory lock on the inode.
  - A subsequent process calls `flock($handle, LOCK_EX | LOCK_NB)` and succeeds immediately.
  - In-memory lock validation (`$this->lock->isAcquired() === true`) prevents any process from exploiting the leftover on-disk JSON metadata.
- **Determinism:** **Deterministic**. Tested and confirmed in `RestoreWriterLockProcessIsolationTest::test_lock_released_when_process_is_killed_with_sigkill`.
- **Operator Intervention:** **None required**.
- **Risk Level:** **LOW**.
- **Recommended Remediation:** Current implementation is fully hardened and tested.

---

### Scenario 12: Container Restart While Restore is Unresolved
- **Trigger:** Docker container, VM, or host reboots while a restore operation was in progress (e.g. mid-promotion).
- **Initial System State:**
  - MariaDB restarts.
  - Application container restarts.
  - Storage volume contains `.wal` journal in `storage/app/private/journals/`.
  - Quarantine folder contains quarantined operational files.
  - Staging folder may contain uncompressed files.
  - Audit record in database is `status = 'started'`.
- **Expected System State:**
  - System detects unresolved restore on boot.
  - Prevents normal application operations from corrupting state.
  - Resolves WAL journal against database commit decisions.
  - Restores or purges quarantine.
- **Current Actual Behavior:**
  - MariaDB rolls back uncommitted transaction during crash recovery.
  - Application container starts normally.
  - **Critical Gap:** No boot provider, console command, or background daemon inspects `storage/app/private/journals/` or `system_restore_audits`.
  - Unresolved restore state sits completely idle. Quarantined files remain trapped in `.quarantine_{restoreUid}`.
  - Operational media directory has missing or partial files.
  - Application traffic serves broken image links to users.
- **Determinism:** **Non-Deterministic without manual intervention**.
- **Operator Intervention:** **Required**. Administrator must manually inspect journals and run recovery.
- **Risk Level:** **CRITICAL**.
- **Recommended Remediation:** Create a mandatory boot check (or preflight middleware/command) that scans for unresolved journals and refuses normal application traffic until crash recovery is resolved.

---

### Scenario 13: New Backup Attempted During Restore
- **Trigger:** A scheduled backup cron, Super Admin web request, or CLI invocation attempts to create a system backup while a system restore is actively running.
- **Initial System State:**
  - Restore operation holds `RestoreWriterLock` with `TYPE_RESTORE`.
- **Expected System State:**
  - Backup attempt fails fast with an immediate error.
  - Restore operation continues unaffected without deadlock.
- **Current Actual Behavior:**
  - `SystemBackupService::createBackup()` calls `$this->lock->acquire($backupUid, RestoreWriterLock::TYPE_BACKUP)`.
  - Because `system_restore.lock` is held with `flock(LOCK_EX)` by the restore process, `flock(LOCK_EX | LOCK_NB)` returns `false`.
  - Backup throws `RuntimeException("System backup conflict: Another backup or restore operation is currently active.")`.
  - Restore operation proceeds uninterrupted.
- **Determinism:** **Deterministic**. Tested and confirmed in `SystemBackupRestoreLockMutualExclusionTest::test_backup_cannot_run_when_restore_lock_is_active`.
- **Operator Intervention:** **None required**.
- **Risk Level:** **LOW**.
- **Recommended Remediation:** Current locking mechanism is robust.

---

### Scenario 14: New Restore Attempted While Recovery is Unresolved
- **Trigger:** A restore crashes, leaving behind a `.wal` journal and quarantine folder. After the crash, an operator invokes a new restore for a different backup archive.
- **Initial System State:**
  - Old restore crashed. Lock descriptor was released by kernel.
  - Old journal `restore_{oldUid}.wal` sits in `journals/`.
  - Old quarantine `uploads/.quarantine_{oldUid}` sits in uploads.
- **Expected System State:**
  - New restore MUST detect unresolved prior restore and REFUSE to execute until the prior restore is formally resolved (rolled back or rolled forward).
- **Current Actual Behavior:**
  - New restore calls `$this->writerLock->acquire($newUid, TYPE_RESTORE)`.
  - Because the previous process is dead, the kernel lock is free, and the new lock is acquired successfully!
  - `SystemRestorePreflightService::runPreflight()` runs. It validates archive and database schema, but does NOT check for existing `.wal` journals or quarantine folders!
  - New restore begins: it purges tables and overwrites media.
  - The old quarantine folder remains abandoned on disk. If the old restore was uncommitted, the media trapped in the old quarantine is now permanently decoupled from the database!
- **Determinism:** **Non-Deterministic / Silent Corruption of Historical Media**.
- **Operator Intervention:** **Required**.
- **Risk Level:** **CRITICAL**.
- **Recommended Remediation:** Add a mandatory preflight check in `SystemRestorePreflightService` that scans `storage/app/private/journals/` and `system_restore_commit_decisions`. If ANY unresolved journal exists, preflight must fail with `UnresolvedRestoreException: A prior restore (UID ...) remains unresolved. You must run crash recovery before initiating a new restore.`

---

### Scenario 15: Queue Worker Writes Data During Maintenance / Restore
- **Trigger:** While `SystemRestoreService` is running (purging tables, streaming JSONL with `FOREIGN_KEY_CHECKS = 0`), a background queue worker processes an in-flight job (e.g. sale completion, inventory adjustment, stock movement).
- **Initial System State:**
  - Hostinger/Docker cron runs `queue:work database --stop-when-empty` every minute.
  - Queue worker reads from `jobs` table and begins executing job logic.
- **Expected System State:**
  - Queue worker is paused, suspended, or drained before restore begins.
  - Zero database writes occur from external workers during restore.
- **Current Actual Behavior:**
  - `SystemRestoreService` does NOT put the application into maintenance mode.
  - `SystemRestoreService` does NOT invoke `queue:restart` or pause queue workers.
  - If a queue worker runs during table purge or JSONL streaming:
    - Worker may insert rows with `tenant_id` or `user_id` that are subsequently wiped by the restore.
    - Worker may insert records while foreign key checks are disabled, creating orphan relationships.
    - Worker may deadlock with the restore transaction, causing query timeout or 90s deadline abort.
- **Determinism:** **Non-Deterministic Concurrency Race**.
- **Operator Intervention:** **Required**.
- **Risk Level:** **CRITICAL**.
- **Recommended Remediation:** Before beginning restore:
  1. Call `Artisan::call('down')` to block incoming web traffic.
  2. Call `Artisan::call('queue:pause')` or `queue:restart`.
  3. Wait/poll for running queue jobs to drain (timeout after 10s).
  4. Ensure `SystemRestoreService` restores application traffic and queue processing in its `finally` block.

---

### Scenario 16: External Upload Modifies a File During Restore
- **Trigger:** A user uploads a profile avatar, product photo, or brand logo via HTTP API while a system restore is in progress.
- **Initial System State:**
  - Application is accepting HTTP requests.
  - User submits `POST /api/products` or `POST /api/user-profile` with multipart image upload.
- **Expected System State:**
  - HTTP requests are blocked with HTTP 503 Service Unavailable during restore.
  - Filesystem is quiescent during media staging and promotion.
- **Current Actual Behavior:**
  - Because maintenance mode is not enabled, the HTTP upload controller accepts the file and writes it into `public/uploads/...`.
  - Meanwhile, `MediaPromotionEngine` is purging old files, quarantining files, or promoting backup files.
  - The uploaded file may be overwritten by promoted backup media, or moved into quarantine, or the database transaction may fail while the file remains on disk.
- **Determinism:** **Non-Deterministic Filesystem Race**.
- **Operator Intervention:** **Required**.
- **Risk Level:** **HIGH**.
- **Recommended Remediation:** Enforce maintenance mode (`PreventRequestsDuringMaintenance`) before restore execution starts.

---

### Scenario 17: Public and Private Directories on Different Devices
- **Trigger:** `public/uploads` is mounted on an external persistent volume or separate disk partition from `storage/app/private`.
- **Initial System State:**
  - `stat(public/uploads)['dev'] !== stat(storage/app/private)['dev']`.
- **Expected System State:**
  - System detects cross-device boundary.
  - Avoids atomic `rename()` across filesystem boundaries (which would fail with `EXDEV`).
  - Uses safe chunked copy with temporary `.part` file, fsync, and atomic local rename.
  - Checks free disk space on BOTH devices.
- **Current Actual Behavior:**
  - `MediaPromotionEngine::isSameDevice()` inspects `stat()['dev']`. It correctly detects different devices and branches to `copyStreamDurable()` with `.part` streaming.
  - **Gap Identified:** `SystemRestorePreflightService` only checks `disk_free_space(storage_path('app'))`. It does NOT check `disk_free_space(public_path('uploads'))`!
  - If `public/uploads` has only 50MB free, but `storage/app` has 10GB free, preflight passes! During restore, promoting files to `public/uploads` hits `ENOSPC`.
- **Determinism:** **Deterministic copying logic, but Blind Capacity Preflight**.
- **Operator Intervention:** **Conditional** (fails if destination runs out of space).
- **Risk Level:** **MEDIUM**.
- **Recommended Remediation:** Upgrade preflight to independently check free disk space on BOTH `storage_path('app')` and `public_path('uploads')`.

---

### Scenario 18: Recovery Journal Has Truncated or Invalid HMAC Record
- **Trigger:** Storage corruption, hardware write tear, or malicious tampering alters a line in `restore_{restoreUid}.wal`.
- **Initial System State:**
  - Journal contains corrupted JSON or a mismatch between the SHA-256 HMAC and the record payload.
- **Expected System State:**
  - System detects corruption immediately.
  - Refuses to blindly execute rollback or purge based on corrupted instructions.
  - Fails closed and alerts operator.
- **Current Actual Behavior:**
  - `MediaPromotionJournal::readAll()` parses each line sequentially.
  - It validates monotonic sequence numbering, JSON structure, and re-computes `hash_hmac('sha256', $canonicalJson, $secret)`.
  - When the HMAC check fails, it throws `RuntimeException("Corrupted or incomplete journal entry at line ... in ...")`.
  - Crash recovery halts immediately without mutating the filesystem.
- **Determinism:** **Deterministic (Fail-Closed)**. Tested and confirmed in `SystemRestoreMediaPromotionTest::test_journal_detects_tampered_payload_hmac`.
- **Operator Intervention:** **Required**. Operator must inspect corrupted journal.
- **Risk Level:** **HIGH** (requires manual disaster recovery if journal is corrupt).
- **Recommended Remediation:** Current journal integrity verification is cryptographically sound. Add a diagnostic CLI tool that prints the exact corrupt line and offsets.

---

## 3. Failure-Scenario Risk Heatmap

```
+-------------------------------------------------------------------------+
| CRITICAL RISKS (Require Immediate Architecture Hardening)                |
| - Scenario 12: Container restart leaves unresolved restore idle        |
| - Scenario 14: New restore allowed while prior recovery unresolved      |
| - Scenario 15: Queue worker executes database writes during restore     |
+-------------------------------------------------------------------------+
| HIGH RISKS (Requires Targeted Remediation)                              |
| - Scenario 05: MariaDB unavailable during commit resolution             |
| - Scenario 07: Un-quarantined new media orphaned on crash rollback      |
| - Scenario 09: Cross-device disk exhaustion during quarantine           |
| - Scenario 16: Concurrent web uploads during restore                    |
| - Scenario 18: Corrupted WAL journal requires manual intervention       |
+-------------------------------------------------------------------------+
| MEDIUM RISKS (Operational Improvements Recommended)                    |
| - Scenario 04: Quarantine files linger after crash without recovery     |
| - Scenario 06: Quarantined media requires recovery trigger              |
| - Scenario 17: Preflight checks storage disk space, but omits public    |
+-------------------------------------------------------------------------+
| LOW / VERIFIED RISKS (Proven Hardened & Tested)                         |
| - Scenario 01: Pre-transaction kill leaves DB untouched                |
| - Scenario 02: Transaction-stage kill rolled back by MariaDB           |
| - Scenario 03: Pre-commit kill rolls back decision row & media          |
| - Scenario 08: Staging ENOSPC cleaned up safely                        |
| - Scenario 10: Filesystem sync failure fails closed                    |
| - Scenario 11: SIGKILL releases kernel flock cleanly                   |
| - Scenario 13: Concurrent backup blocked by writer lock                 |
+-------------------------------------------------------------------------+
```
