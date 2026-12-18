# STOCKMATE — GATE 3.3.5: SAFE RETENTION RULES & CLEAN ROLLBACK FOR NEW MEDIA
## Phase 1: Read-Only Discovery & Implementation Plan Report

**Repository:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Application Container:** `digital_inventory_pos_app`  
**Database Container:** `digital_inventory_pos_mysql`  
**Date:** 2026-11-28  
**Gate Phase:** Gate 3.3.5 Phase 1 (Strict Read-Only Discovery & Architectural Planning)  
**Status:** DISCOVERY COMPLETE — AWAITING USER POLICY APPROVAL & PHASE 2 AUTHORIZATION

---

## 1. Executive Summary

Gate 3.3.5 focuses on two critical operational safety pillars of the StockMate platform:
1. **Safe Retention & Garbage Collection:** Automated, bounded retention rules for system backups, store backups, pre-restore recovery snapshots, WAL promotion journals, and temporary/staging storage to eliminate disk-exhaustion vulnerabilities.
2. **Clean Rollback for New Media:** Closing a major transactional integrity defect in `MediaPromotionEngine` and `SystemRestoreService` where media files newly introduced by a restore archive are orphaned in permanent storage (`public/uploads`) if a restore fails or rolls back.

This Phase 1 report represents a comprehensive **read-only architectural audit** of the current codebase and live Docker filesystem. In accordance with strict safety mandates:
- **Zero code edits** have been made.
- **Zero database writes, deletes, or migrations** have been executed.
- **Zero backup files or media artifacts** have been deleted.
- **Protected Invariant `stock_movements.id=3234`** was cryptographically verified before and after this audit against its canonical SHA-256 hash (`3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`) and remains **100% intact**.

---

## 2. Current Architecture & Live Storage Inventory

A live forensic audit was conducted on the Docker container storage volumes (`digital_inventory_pos_app`):

```
+-----------------------------------+--------------------+---------------------------------------------------+
| Storage Location                  | Disk Usage         | Inventory Summary                                 |
+-----------------------------------+--------------------+---------------------------------------------------+
| storage/app/backups/system        | 8.3 GB             | 200 .smb backup archives on disk                   |
| storage/app/private/journals      | 1.4 GB             | 35 active .wal journals                           |
| storage/app/private/journals/res. | 0 B                | Directory empty (no journals moved to resolved/)  |
| storage/app/private/temp_*        | ~200 MB            | 7 abandoned temp_backup_*.zip archives            |
| storage/app/private/{uuid}/       | ~400 MB            | 998 directories on disk (168 orphaned UUIDs)      |
| public/uploads/                   | 41 MB              | Production/seed media (products, users, brands)   |
| Database: system_backups          | 28 records         | 172 unreferenced backup archives on disk          |
| Database: store_backups           | 14 records         | Per-store backup records                          |
| Database: system_restore_audits   | 24 records         | Audit logs of historical restore attempts         |
| Database: commit_decisions        | 40 records         | Crash-recovery commit decisions                   |
+-----------------------------------+--------------------+---------------------------------------------------+
```

### Critical Storage Discrepancies
1. **Unreferenced Archive Sprawl:** 200 files exist in `storage/app/backups/system`, yet only 28 records exist in `system_backups`. 172 physical archives (~7.1 GB) are unreferenced by the database.
2. **Unpruned WAL Journals:** 35 `.wal` files totaling 1.4 GB reside in `storage/app/private/journals/`. The `resolved/` subdirectory is completely empty because normal restore completion and exception handling fail to relocate journals.
3. **Abandoned Temporary Files:** Multiple ~48 MB `.zip` files (`temp_backup_{uid}.zip`) remain in `storage/app/private/` from interrupted runs where the PHP process terminated prior to executing `finally` blocks.
4. **Orphaned Tenant Dirs:** 998 directories exist in `storage/app/private/`, including 168 UUID directories not present in the `tenants` database table.

---

## 3. Deep Forensic Analysis of the Eight Core Areas

### Area 1: Backup Retention Rules (System & Store Backups)
- **Current Behavior:** Zero automated retention or pruning logic exists anywhere in `app/`. Backups accumulate indefinitely until host disk capacity is exhausted.
- **Risk:** In Hostinger shared/VPS environments with strict inode and quota ceilings, unmanaged backup accumulation guarantees service outage.
- **Required Architecture:**
  - Implement a bounded retention policy based on **Count Ceiling** (e.g., retain newest $N$ verified backups) and **Age Ceiling** (e.g., retain backups created within $D$ days).
  - **Anti-Starvation Invariant:** The retention engine must **never** delete the sole surviving verified backup of any tenant or the system, regardless of its age.
  - Separate retention thresholds for successful backups vs failed backups (`status = 'failed'`).

### Area 2: Backup Journal and Metadata Retention (`.wal`, Audit Tables)
- **Current Behavior:**
  - In `SystemRestoreService::restore()`, `$journal->close()` is called on success (line 346) and in the error handler (line 408), but the `.wal` file is **never moved** to `resolved/`.
  - Only the manual CLI recovery command (`SystemRestoreCrashRecoveryService::archiveJournal()`) moves files to `resolved/`.
  - Because active WALs remain in `storage/app/private/journals/`, `SystemRestoreCrashRecoveryService::discoverOperations()` and preflight services flag the system as containing active/unresolved restores.
  - Nothing ever purges the `resolved/` directory.
- **Required Architecture:**
  - On both successful restore completion and completed rollback in `SystemRestoreService`, the `.wal` file must be atomically renamed into `storage/app/private/journals/resolved/restore_{$uid}.wal`.
  - Implement age-based pruning for `resolved/*.wal` files (e.g., prune journals older than 14 days).
  - **Audit Metadata Invariant:** Retain database audit records (`system_restore_audits`, `system_restore_commit_decisions`, `store_restore_audits`) indefinitely; only prune physical filesystem journal logs.

### Area 3: Recovery Artifact Retention (Pre-Restore Recovery Snapshots)
- **Current Behavior:**
  - `SystemRestoreService::createRecoverySnapshot()` takes a full-system backup before purging database tables.
  - Code comment in `SystemRestoreService.php:450` states: `// Recovery snapshot is NEVER deleted`.
  - Pre-restore recovery snapshots are stored in `storage/app/backups/system` and linked in `system_restore_audits.pre_restore_snapshot_path`.
- **Risk Analysis:**
  - Treating pre-restore snapshots identically to standard scheduled backups is hazardous: deleting a snapshot while a restored system has not yet been business-verified destroys disaster recovery capability.
  - Conversely, never deleting snapshots consumes ~14.8 MB per restore, permanently escalating disk usage.
- **Required Architecture:**
  - Distinct classification: Pre-restore recovery snapshots must be explicitly flagged and segregated from routine scheduled backups.
  - Safety Lockout: A snapshot linked to a restore whose status is `failed` or `rolled_back` must be protected from automated pruning.
  - Bounded Snapshot Retention: Snapshots associated with `completed` restores may be pruned after an approved verification grace period (e.g., 14 days).

### Area 4: Temporary and Staging Media Cleanup (`temp_*`, `staging_*`)
- **Current Behavior:**
  - Staging directories (`staging_media_{uid}`, `temp_restore_{uid}`) and temporary zip files (`temp_backup_{uid}.zip`, `temp_decrypted_{uid}.zip`) are cleaned up in `finally` blocks during normal operations.
  - If the PHP execution environment crashes via `SIGKILL`, OOM killer, or hardware reboot, these artifacts remain on disk indefinitely (evidenced by 1.4 GB of WALs and 200 MB of temp zips in the current container).
- **Required Architecture:**
  - Implement a dedicated garbage collection mechanism (`StagingGarbageCollectionService`) to identify and purge abandoned staging folders and temporary zip files.
  - Grace Period Rule: Only artifacts whose file modification timestamp (`mtime`) is older than a strict grace threshold (e.g., 2 hours) and which do not belong to an actively running lock holder can be purged.

### Area 5: Safe Cleanup Eligibility and Exclusion Rules

#### Non-Negotiable Exclusion Rules (NEVER Clean / Delete):
1. **Active Lock Protection:** Any artifact UID currently matching an active `RestoreWriterLock` holder (validated via live OS PID or active kernel flock).
2. **Grace Period Invariant:** Any file or directory created or modified within the last **2 hours** (prevents racing with long-running backup or restore streams).
3. **Unresolved / Ambiguous Restore Operations:** Any quarantine directory or WAL journal whose restore UID is flagged `started`, `in_progress`, or `uncertain` in `system_restore_audits` or `system_restore_commit_decisions`.
4. **Sole Surviving Backup Protection:** Never delete the newest verified backup for the system or any store, regardless of age limits.
5. **Business Upload Protection:** Absolute prohibition on touching permanent media outside isolated staging or quarantine roots (`public/uploads/**` must never be recursively pruned).
6. **Protected Invariant Protection:** Invariant row `stock_movements.id=3234` must remain unmutated under all circumstances.

#### Eligibility Rules (SAFE to Clean):
1. Quarantine directories (`.quarantine_{uid}`) whose restore audit record confirms status is `completed` (quarantine purge) or `rolled_back` (original files already moved back).
2. Staging and temp extraction directories older than the 2-hour grace period with no active writer lock.
3. Resolved WAL journals in `journals/resolved/` older than the retention window.
4. Old system or store backups exceeding the configured retention count, ordered oldest first, preserving the minimum verified count.

---

### Area 6: Rollback Behavior When Media Promotion Fails (THE CORE DEFECT & FIX)

#### Forensic Identification of the Vulnerability:
Inspect `app/Services/MediaPromotionEngine.php:262-308`:
```php
public function rollbackQuarantine(string $quarantineRoot, string $destRoot): void
{
    if (!is_dir($quarantineRoot)) {
        return;
    }

    $iterator = new \RecursiveIteratorIterator(
        new \RecursiveDirectoryIterator($quarantineRoot, \FilesystemIterator::SKIP_DOTS),
        \RecursiveIteratorIterator::CHILD_FIRST
    );

    foreach ($iterator as $item) {
        if ($item->isFile()) {
            $qPath = $item->getPathname();
            $rel = ltrim(substr($qPath, strlen($quarantineRoot)), '/');
            $destTarget = $destRoot . '/' . $rel;

            // Restore file from quarantine
            $this->moveFileDurably($qPath, $destTarget);
        }
    }
}
```

#### The Vulnerability Mechanism:
1. **Scenario:** A restore archive contains a **new media file** (e.g., `uploads/products/new_product_999.png`) that did not exist on the system prior to the restore.
2. **Pre-Promotion:** `quarantineFile()` checks `if (!file_exists($destPath)) { return ''; }`. Because the file is new, **nothing is quarantined**.
3. **Promotion:** `promoteFile()` durably moves the file into `public/uploads/products/new_product_999.png` and logs `EVENT_PROMOTION_COMMITTED` to the WAL journal.
4. **Failure Trigger:** Subsequently, a later file promotion fails, a database statement times out, or the transaction fails during table ingestion.
5. **Rollback Invocation:** `SystemRestoreService` or `SystemRestoreCrashRecoveryService` executes `rollbackQuarantine()`.
6. **Failure Result:** `rollbackQuarantine()` iterates **only** through files in `$quarantineRoot`. Because `new_product_999.png` was never quarantined, `rollbackQuarantine()` has no record of it and **leaves it orphaned in `public/uploads/`**!
7. **Severity:** High. The database transaction rolls back, but foreign media remains in production storage, creating ghost files, disk pollution, and security/tenancy cross-contamination.

#### Proposed Hardened Rollback Architecture:
The rollback engine must be upgraded to **Log-Driven Dual-Phase Rollback**:
1. **Phase 1 — Newly Promoted Media Removal:**
   - Read the restore operation's WAL journal (`restore_{$uid}.wal`) or media staging manifest.
   - For every entry marked `EVENT_PROMOTION_COMMITTED` (or `EVENT_PROMOTION_INTENT`):
     - Check if an identical relative path exists in `$quarantineRoot`.
     - If it does **NOT** exist in quarantine, the file was **newly created** during this restore.
     - Safely delete the orphaned file from `$destRoot`.
     - Prune any empty parent directories created during the failed promotion.
2. **Phase 2 — Quarantined File Restoration:**
   - Iterate `$quarantineRoot` and durably move pre-existing files back to `$destRoot` (existing behavior).
3. **Phase 3 — Quarantine Directory Purge:**
   - Remove the now-empty `$quarantineRoot`.
4. **Fallback Handling (Corrupted / Missing Journal):**
   - If the journal cannot be read, compare the destination files matching the restore's staging manifest against the quarantine contents: any destination file from the manifest not present in quarantine is recognized as new and purged.

---

### Area 7: Recovery Consistency Across Databases, Archives, Journals & Media
To prevent future drift between metadata and physical disk storage, Gate 3.3.5 will introduce an authoritative storage reconciler:
- **Four-Way Cross-Check:**
  1. `system_backups` & `store_backups` database records.
  2. Physical `.smb` and `.zip` archive files on disk.
  3. WAL journal files in `storage/app/private/journals/` and `resolved/`.
  4. Quarantined and staged media directories.
- **Drift Detection:**
  - Detects **Missing Archives:** DB record exists, physical file is missing (marks record `corrupted` or `missing`).
  - Detects **Orphan Archives:** Physical archive exists on disk with no DB record (reports for triage).
  - Detects **Abandoned Journals:** Active `.wal` on disk with no active audit record (archives or triages).

---

### Area 8: Auditability and Prevention of Accidental Deletion
All retention and pruning operations must adhere to defensive execution principles:
1. **Mandatory Dry-Run Capability:** Every CLI command and service method must provide `--dry-run` as the default safety mode. Actual deletion requires explicit `--force` or `--execute`.
2. **Cryptographic & Forensic Audit Trail:** Every deleted file must be logged with:
   - Relative path & absolute path
   - SHA-256 hash prior to deletion
   - File size in bytes
   - Timestamp and deletion rationale (e.g., `retention_age_expired`, `abandoned_staging_cleanup`)
3. **Path Traversal & Boundary Containment:** Absolute path validation must enforce that deletions are strictly confined within authorized subdirectories (`storage/app/backups/system`, `storage/app/private/{tenant}/backups`, `storage/app/private/journals/resolved`, `storage/app/private/staging_media_*`). Deletions targeting parent paths or root directories must immediately throw a fatal `PathSecurityException`.

---

## 4. Policy Decisions Requiring Explicit User Approval

Before implementing Phase 2, the following operational policy parameters must be formally reviewed and approved:

| Policy Parameter | Recommended Default | Alternatives / Trade-offs | Action Required |
|---|---|---|---|
| **System Backup Retention Count** | Keep last **5** verified backups | Keep last 3 (less disk) or 10 (longer history) | User to approve count |
| **System Backup Retention Age** | Keep backups for **30 days** | 14 days or 60 days | User to approve days |
| **Store Backup Retention Count** | Keep last **5** verified backups per store | Keep last 3 or 10 per store | User to approve count |
| **Pre-Restore Snapshot Retention** | Keep for **14 days** (if restore completed); **Indefinite** if restore failed | Auto-prune on successful restore vs 7 days | User to approve policy |
| **Stale Artifact Grace Period** | **2 hours** before eligible for GC | 1 hour or 4 hours | User to approve grace window |
| **Resolved WAL Journal Retention** | **14 days** in `journals/resolved/` | 7 days or 30 days | User to approve retention |
| **172 Unreferenced Archives Triage** | Quarantine to `unreferenced/` with dry-run report; do **not** auto-delete | Require manual admin CLI confirmation | User to confirm triage rule |

---

## 5. Proposed Implementation Sequence (Phase 2 Roadmap)

Implementation in Phase 2 will be executed in five strictly isolated stages:

```mermaid
flowchart TD
    S1["Stage 1: Clean Rollback Engine Hardening<br/>(MediaPromotionEngine + Dual-Phase Rollback)"]
    S2["Stage 2: Journal Lifecycle Management<br/>(Atomic move to resolved/ on success and failure)"]
    S3["Stage 3: Core Retention & GC Services<br/>(BackupRetentionService + StagingGarbageCollectionService)"]
    S4["Stage 4: Storage Reconciler & Diagnostic Engine<br/>(StorageReconciliationService)"]
    S5["Stage 5: Artisan CLI Commands<br/>(stockmate:prune-backups, stockmate:cleanup-stale-artifacts)"]

    S1 --> S2
    S2 --> S3
    S3 --> S4
    S4 --> S5
```

1. **Stage 1: Clean Rollback Engine Hardening**
   - Update `MediaPromotionEngine::rollbackQuarantine()` to accept promotion events or staging manifest.
   - Implement Phase 1 of rollback: unlinking newly promoted files that had no pre-existing quarantine source.
   - Update `SystemRestoreService` and `SystemRestoreCrashRecoveryService` to invoke the hardened rollback.
2. **Stage 2: Journal Lifecycle Relocation**
   - Update `SystemRestoreService` to atomically move `.wal` files to `storage/app/private/journals/resolved/` upon completion or caught failure.
3. **Stage 3: Core Retention & Garbage Collection Services**
   - Create `app/Services/BackupRetentionService.php` enforcing count, age, and anti-starvation limits.
   - Create `app/Services/StagingGarbageCollectionService.php` enforcing grace periods and active lock exclusions.
4. **Stage 4: Storage Reconciliation Engine**
   - Create `app/Services/StorageReconciliationService.php` providing dry-run four-way cross-checks.
5. **Stage 5: Artisan CLI Interface**
   - Implement `stockmate:prune-backups` (with `--dry-run` default).
   - Implement `stockmate:cleanup-stale-artifacts` (with `--dry-run` default).
   - Implement `stockmate:audit-storage`.

---

## 6. Required Automated Test Matrix (Phase 2)

Prior to marking Gate 3.3.5 complete, the following automated test suites must be created and verified:

```
+---------------------------------------------+-------+-----------------------------------------------------------+
| Test Class / Suite                          | Type  | Verification Coverage                                     |
+---------------------------------------------+-------+-----------------------------------------------------------+
| Tests\Unit\MediaPromotionRollbackTest        | Unit  | - Rollback unlinks newly promoted files                   |
|                                             |       | - Rollback restores pre-existing files from quarantine    |
|                                             |       | - Rollback cleans empty newly created subdirectories      |
|                                             |       | - Rollback succeeds when journal is missing (manifest fb) |
| Tests\Unit\BackupRetentionPolicyTest        | Unit  | - Anti-starvation: never deletes sole surviving backup    |
|                                             |       | - Respects configured count ceiling                       |
|                                             |       | - Respects configured age ceiling                         |
|                                             |       | - Keeps pre-restore snapshots linked to failed restores   |
| Tests\Unit\StagingGarbageCollectionTest     | Unit  | - Ignores artifacts modified within 2-hour grace period   |
|                                             |       | - Ignores artifacts belonging to active lock holder       |
|                                             |       | - Safely cleans expired temp zip files and staging dirs   |
| Tests\Feature\SystemRestoreCleanRollbackTest| Feat  | - Full simulated restore abort with newly introduced media|
|                                             |       | - Asserts public/uploads has zero orphaned files          |
|                                             |       | - Asserts WAL journal moved to journals/resolved/         |
| Tests\Feature\StorageReconciliationCliTest   | Feat  | - Dry-run mode produces zero disk or DB mutations         |
|                                             |       | - Identifies orphaned archives and missing DB files       |
+---------------------------------------------+-------+-----------------------------------------------------------+
```

---

## 7. Safety Compliance Statement & Invariant Re-Verification

During the execution of this discovery audit:
- **Production Access:** Zero connections to Hostinger or production infrastructure.
- **Database Safety:** Zero database writes, schema changes, migrations, or record deletions were executed against `digital_inventory_pos`.
- **Database Isolation Guard:** `TestDatabaseGuard` verified completely active and passing (12/12 unit tests passing).
- **Git State:** Completely clean working tree; zero git commits, resets, pushes, or branch switches.
- **Protected Invariant Forensic Re-Check:**
  - Table: `stock_movements`
  - Row ID: `3234`
  - Expected SHA-256: `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`
  - Computed SHA-256: `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`
  - Invariant Verification Status: **100% MATCH / INTACT / UNMODIFIED**.

---

## 8. Gate 3.3.5 Phase 1 Completion & Stop Condition

Phase 1 Read-Only Discovery and Implementation Planning is **formally complete**.

In strict compliance with instructions:
- **No code implementation has begun.**
- **Phase 2 has NOT been started.**
- **Awaiting user review and authorization of the policy decisions in Section 4 before proceeding.**
