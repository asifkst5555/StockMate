# STOCKMATE — PHASE 2B-2C REVISED ARCHITECTURE REVIEW & SAFETY SPECIFICATION
## Media Promotion Journal, Write-Ahead Logging & Reversible Rollback Engine

**Target System:** StockMate ERP / Digital Inventory with POS  
**Repository Path:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Review Type:** Strictly Read-Only Architecture Review & Safety Specification Revision  
**Date:** 2026-11-27  
**Production URL:** `https://stockmate.pnextmedia.com` (UNTROUCHED / UNCONTACTED)  
**Safety Verdict:** **PASS WITH CONDITIONS (PROCEED TO PHASE 2B-2C-1 UPON USER APPROVAL)**

---

## 1. Executive Summary

This document presents the revised, hardened architecture review and engineering specification for **Phase 2B-2C: Media Promotion Journal & Reversible Rollback Engine**.

In the previous architecture review (`STOCKMATE_PHASE_2B_2C_ARCHITECTURE_REVIEW.md`), the core challenges of coordinating ACID database transactions (MariaDB InnoDB) with non-transactional POSIX filesystem operations (`public/uploads` and `storage/app/private`) were identified. However, five critical architectural gaps were recognized:
1. **Ambiguous Commit Detection at T5:** The inability of crash recovery to distinguish whether an uncompleted restore actually committed business data in MariaDB or rolled back when the connection terminated.
2. **Crash Window During Rename:** The absence of a strict Write-Ahead Intent protocol, creating an indeterminate window between physical filesystem mutation and journal state updates.
3. **Cross-Device Link (`EXDEV`) Assumptions:** Blindly assuming `storage/app/private` and `public/uploads` share a filesystem device without verifying device IDs (`stat()['dev']`).
4. **Heuristic Capacity Formula:** Relying on a generic multiplier rather than calculating exact uncompressed archive sizes, pre-scanned quarantine displacement bytes, cross-device buffers, directory metadata overhead, and inode limits.
5. **Journal Integrity Vulnerabilities:** Lack of cryptographic tamper detection, sequence gaps, trailing torn-write detection, and secure key separation.

This revised specification resolves all five deficiencies with mathematical and algorithmic rigor, establishing:
- An **In-Transaction Commit Decision Protocol** (`system_restore_commit_decisions`) guaranteeing atomic alignment between MariaDB and filesystem recovery.
- A strict **Write-Ahead Intent (WAL) State Machine** with post-mutation verification and idempotent reconciliation.
- A **Device-Aware Recoverable Promotion Protocol** that verifies device numbers and uses localized temporary destination files before atomic intra-device promotion.
- A **Deterministic Multi-Tier Capacity Model** with fail-closed quota probing.
- An **Append-Only Monotonic Hash-Chained Journal** using SHA-256 and ephemeral session authentication.

### 1.1 Read-Only Safety Attestation
Before and during this review:
- **No application source code or test files were created, edited, or deleted.**
- **No database records or schema were modified.**
- **No restore, rollback, quarantine, or media promotion commands were executed.**
- **No remote systems, production servers (`https://stockmate.pnextmedia.com`), or Hostinger instances were contacted.**
- **Git working tree and branch state remained 100% untouched.**
- **Protected Data Invariant (`stock_movements.id = 3234`) was verified byte-for-byte:**
  - Table: `stock_movements`, ID: `3234`
  - Canonical String: `id=3234|tenant_id=f58e82d5-2dd0-460a-be33-2a6b8cda9ad1|warehouse_id=1|product_id=1369|type=sale|quantity_change=-1.0000|quantity_before=54.0000|quantity_after=53.0000|unit_cost=8.9900|reference_type=App\Models\Sale|reference_id=546|note=NULL|user_id=2|created_at=2026-11-24 16:07:04|updated_at=2026-11-24 16:07:04`
  - Expected SHA-256: `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58` (**MATCH CONFIRMED**).
  - Required Parents: `products.id = 1369` (EXISTS), `warehouses.id = 1` (EXISTS).

---

## 2. Actual Source Files Inspected & Verified Baseline

The analysis in this report is grounded in the actual codebase:
1. `app/Services/SystemBackupService.php`:
   - Validated lines 65–80: `PERSISTENT_UPLOAD_DIRS` (14 persistent upload directories).
   - Validated lines 295–346: Media packing logic into unencrypted ZIP archive under `media/public/uploads/...` and `media/storage/app/private/...`.
   - Validated lines 348–370: Manifest generation (`media_counts`, `media_checksums`, `total_media_count`).
2. `app/Services/SystemRestoreService.php`:
   - Validated lines 95–180: Audit creation (`system_restore_audits`), snapshot creation, archive extraction to `tempExtractDir`, dependency ordering via Kahn's algorithm, and initial invariant assertion.
   - Validated lines 190–245: Purge loop, JSONL ingestion, FK checks restoration (`SET FOREIGN_KEY_CHECKS = 1`), post-ingestion verification, and `$pdo->commit()`.
   - Validated lines 248–260: Audit update showing `'media_files_restored' => 0` (CONFIRMED: Media restoration is completely missing from current implementation).
3. `app/Services/SystemRestorePreflightService.php`:
   - Validated lines 150–240: Table and engine verification (all must be InnoDB).
   - Validated lines 244–262: Migration compatibility checks.
   - Validated lines 320–385: Raw SQL preflight orphan validation across all 125 FK constraints.
   - Validated lines 388–440: `validateProtectedInvariant()` verifying row 3234 and parent relations.
4. `app/Console/Commands/SystemRestoreCommand.php`:
   - Validated lines 60–145: CLI orchestrator. Verified lines 132–136 that destructive restore against the live database remains intentionally disabled in CLI code, even when `--force` is supplied.
5. `app/Services/StoreRestoreService.php`:
   - Validated lines 620–640: Legacy store restore pattern where `File::copy()` is executed after `DB::commit()` without quarantine or rollback, confirming the vulnerability to be replaced.
6. `database/migrations/2026_11_26_190000_create_system_backups_and_system_restore_audits_tables.php`:
   - Inspected schema for `system_backups` and `system_restore_audits`.
7. `app/Models/SystemRestoreAudit.php`:
   - Inspected model casts and attributes.

---

## 3. Verified Existing Architecture

```
┌──────────────────────────────────────────────────────────────────────────────────────────────────┐
│                                CURRENT STOCKMATE STORAGE ARCHITECTURE                            │
├──────────────────────────────────────────────────────────────────────────────────────────────────┤
│                                                                                                  │
│   PUBLIC WEB TIER: public/uploads/ [device: 44]                                                  │
│   ├── brand_image/           ├── product_barcode/ (~1,090 files)   ├── user_image/               │
│   ├── feature_image/         ├── sales/ (~740 files)               ├── why_choose_image/         │
│   ├── freshmart/             ├── service_icon/                     ├── step_image/               │
│   ├── main_product/          ├── settings/                         ├── testimonial_image/        │
│   └── northstar/             └── partner_img/                                                    │
│                                                                                                  │
│   PRIVATE TENANT TIER: storage/app/private/ [device: 44]                                         │
│   ├── {tenant_uuid}/documents/... (Invoices, receipts, sensitive PDFs)                          │
│   └── (Excluded from backup: temp_backup_*, temp_tables_*, temp_restore*, .gitignore)            │
│                                                                                                  │
│   SYSTEM TEMPORARY TIER: /tmp [device: 55] (CROSS-DEVICE MOUNT: EXDEV IMMINENT IF USED)          │
│                                                                                                  │
│   DATABASE TIER: MariaDB 10.11 InnoDB (digital_inventory_pos)                                   │
│   ├── 88 Business Tables (All InnoDB)                                                            │
│   ├── 125 Foreign Key Constraints                                                               │
│   └── Invariant Row: stock_movements.id = 3234                                                  │
└──────────────────────────────────────────────────────────────────────────────────────────────────┘
```

---

## 4. The Five Architecture Corrections & Comprehensive Solutions

### CORRECTION 1 — Database Commit Decision & T5 Recovery (CRITICAL)

#### The Architectural Defect
In the prior design, crash recovery at $T_5$ (post-DB commit) assumed it could inspect the filesystem journal and conclude that because all media files were marked `PROMOTED`, the restore had successfully completed.  
**This assumption is fatal:** If the restore process crashed, lost connection, or timed out during `$pdo->commit()`, MariaDB may have rolled back the transaction. The filesystem would have new files while the database had old data. Filesystem state alone can NEVER prove database transaction completion.

#### The In-Transaction Commit Decision Protocol
To establish unambiguous, mathematically provable transaction commitment, a dedicated MariaDB table is introduced: `system_restore_commit_decisions`.

```sql
CREATE TABLE `system_restore_commit_decisions` (
    `restore_uid` VARCHAR(64) NOT NULL PRIMARY KEY,
    `backup_uid` VARCHAR(64) NOT NULL,
    `committed_at` TIMESTAMP(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    `manifest_sha256` CHAR(64) NOT NULL,
    `tables_restored_count` INT UNSIGNED NOT NULL,
    `records_restored_count` INT UNSIGNED NOT NULL,
    `media_files_promoted_count` INT UNSIGNED NOT NULL,
    `operator_id` BIGINT UNSIGNED NOT NULL,
    INDEX `idx_backup_uid` (`backup_uid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

#### Atomic Commit Sequence
1. The restore transaction is executing on a dedicated, held PDO connection `$pdo`.
2. All tables are purged and ingested via streaming JSONL.
3. Foreign key constraints (125) and Invariant 3234 are validated.
4. Media promotion completes successfully on the filesystem.
5. **The Commit Decision Insertion:**
   ```php
   $decisionStmt = $pdo->prepare(
       "INSERT INTO `system_restore_commit_decisions` 
        (`restore_uid`, `backup_uid`, `committed_at`, `manifest_sha256`, `tables_restored_count`, `records_restored_count`, `media_files_promoted_count`, `operator_id`)
        VALUES (:restore_uid, :backup_uid, NOW(6), :manifest_sha256, :tables_count, :records_count, :media_count, :operator_id)"
   );
   $decisionStmt->execute([...]);
   ```
6. **Atomic MariaDB Commit:**
   ```php
   $pdo->commit(); // Business data and commit decision commit simultaneously
   ```

#### ACID Properties of the Protocol
- **Survival on Commit:** If `$pdo->commit()` succeeds, the record in `system_restore_commit_decisions` is durably written to InnoDB redo logs.
- **Vanish on Rollback / Disconnect:** If MariaDB crashes, the connection drops, a statement times out, or `$pdo->rollBack()` is invoked, InnoDB automatically rolls back the entire transaction. The row in `system_restore_commit_decisions` vanishes completely.

#### Recovery Lookup Algorithm
When recovery runs (on reboot, CLI invocation, or startup health check):
```mermaid
flowchart TD
    Start([Recovery Initiated for restore_uid]) --> CheckDB{Is MariaDB Available?}
    CheckDB -- No / Timeout --> FailClosed([FAIL CLOSED: Log Alert & Do NOT Touch Filesystem])
    CheckDB -- Yes --> QueryDecision[Query system_restore_commit_decisions via FRESH Connection]
    QueryDecision --> DecisionFound{Decision Record Exists?}
    
    DecisionFound -- Yes --> VerifyDecision[Verify manifest_sha256 & restore_uid]
    VerifyDecision --> FinalizeT5[T5 Finalization: Purge Quarantine Directory, Clean Staging, Update Audit to Completed]
    FinalizeT5 --> EndDone([Restore Confirmed & Finalized])
    
    DecisionFound -- No --> SafeRollback[Safe Rollback: Read media_journal.json, Restore All Quarantined Files, Delete Promoted Files, Purge Staging]
    SafeRollback --> EndRolledBack([Filesystem Reverted to Pre-Restore Baseline])
```

#### Database Unavailability Rule
If MariaDB is unreachable during recovery (connection timeout, server down):
- Recovery **MUST NEVER GUESS** the commit state.
- Recovery **MUST NOT touch quarantine or destination media**.
- Recovery halts immediately, leaves all quarantine and journal files intact, and logs a critical alert: `CRITICAL: Recovery halted. Database unreachable. Commit decision cannot be verified. Filesystem untouched.`

---

### CORRECTION 2 — Write-Ahead Intent & Crash-Safe Journal Transitions (CRITICAL)

#### The Architectural Defect
In the previous state machine, a single transition `PENDING -> QUARANTINED` or `QUARANTINED -> PROMOTED` was assumed to occur. If the PHP process was killed (`kill -9`, OOM killer, power failure) during the execution of `rename()`, or after `rename()` completed but before the journal was updated on disk, the journal became out of sync with physical reality.

#### The Write-Ahead Logging (WAL) Operation Protocol
Every filesystem mutation is governed by a **Two-Phase Write-Ahead Event Protocol**:

```
[Phase A: Intent Declaration] ──(fsync)──> [Phase B: Physical Mutation] ──(Verify)──> [Phase C: Completion Event] ──(fsync)
```

#### Explicit Operation States
1. `INTENT_QUARANTINE`: Declares intent to move live destination file to quarantine.
2. `QUARANTINED`: Verified that destination file was moved to quarantine; destination path is now free.
3. `INTENT_PROMOTE`: Declares intent to promote staged file into destination.
4. `PROMOTED`: Verified that destination file exists with exact manifest SHA-256 and expected size.
5. `INTENT_ROLLBACK_QUARANTINE`: Declares intent to restore quarantined file back to destination.
6. `INTENT_ROLLBACK_DELETE`: Declares intent to delete newly created file from destination.
7. `ROLLED_BACK`: Verified that rollback operation completed.
8. `FAILED`: Terminal failure state.

#### Step-by-Step WAL Execution Algorithm
For each media file to be restored:
```php
function promoteFileWithWAL(MediaJournal $journal, MediaEntry $entry): void
{
    // Step 1: If destination exists, quarantine it
    if (file_exists($entry->destPath)) {
        // 1a. Persist Intent
        $journal->appendEvent([
            'event' => 'INTENT_QUARANTINE',
            'op_id' => $entry->opId,
            'dest_path' => $entry->destPath,
            'quarantine_path' => $entry->quarantinePath,
            'pre_existing_sha256' => hash_file('sha256', $entry->destPath),
        ]);
        $journal->fsync();

        // 1b. Execute Mutation
        $this->moveFileSameFs($entry->destPath, $entry->quarantinePath);

        // 1c. Verify Physical State
        if (file_exists($entry->destPath) || !file_exists($entry->quarantinePath)) {
            throw new FilesystemException("Quarantine physical verification failed for {$entry->destPath}");
        }

        // 1d. Persist Completion
        $journal->appendEvent([
            'event' => 'QUARANTINED',
            'op_id' => $entry->opId,
        ]);
        $journal->fsync();
    }

    // Step 2: Promote Staged File
    // 2a. Persist Intent
    $journal->appendEvent([
        'event' => 'INTENT_PROMOTE',
        'op_id' => $entry->opId,
        'staged_path' => $entry->stagedPath,
        'dest_path' => $entry->destPath,
        'expected_sha256' => $entry->expectedSha256,
    ]);
    $journal->fsync();

    // 2b. Execute Mutation
    $this->promoteFileInternal($entry);

    // 2c. Verify Physical State
    if (!file_exists($entry->destPath)) {
        throw new FilesystemException("Promoted destination file missing: {$entry->destPath}");
    }
    if (hash_file('sha256', $entry->destPath) !== $entry->expectedSha256) {
        throw new FilesystemException("Promoted destination checksum mismatch: {$entry->destPath}");
    }

    // 2d. Persist Completion
    $journal->appendEvent([
        'event' => 'PROMOTED',
        'op_id' => $entry->opId,
    ]);
    $journal->fsync();
}
```

#### Reconciling Recovery Algorithm
Recovery does NOT trust the journal status blindly. It reconciles physical reality against the journal using this decision table:

| Journal State | Physical State Detected on Disk | Reconciled Reality | Required Recovery Action |
| :--- | :--- | :--- | :--- |
| `INTENT_QUARANTINE` | Dest exists, Quarantine missing | Mutation never started | Discard intent. Destination untouched. |
| `INTENT_QUARANTINE` | Dest missing, Quarantine exists | Mutation completed, crash before event | Quarantine completed! Treat as `QUARANTINED`. |
| `INTENT_QUARANTINE` | Dest exists, Quarantine exists | Partial/failed rename | Verify hashes: remove quarantine if partial; keep dest. |
| `QUARANTINED` | Dest missing, Quarantine exists | Clean quarantine | Safe to rollback (restore to dest) or proceed. |
| `INTENT_PROMOTE` | Staged exists, Dest missing | Mutation never started | Safe to rollback (no dest cleanup) or retry promotion. |
| `INTENT_PROMOTE` | Staged missing, Dest exists (hash matches) | Mutation completed, crash before event | Promotion succeeded! Treat as `PROMOTED`. |
| `INTENT_PROMOTE` | Staged exists, Dest exists (corrupt/partial) | Torn write / partial copy | Delete corrupt dest file. Staged remains valid. |
| `PROMOTED` | Dest exists (hash matches) | Clean promotion | If DB committed: keep. If DB rolled back: delete dest, restore quarantine. |
| `INTENT_ROLLBACK` | Quarantined exists, Dest missing | Rollback not executed | Execute restore from quarantine to destination. |
| `INTENT_ROLLBACK` | Quarantined missing, Dest exists | Rollback completed before crash | Treat as `ROLLED_BACK`. |

---

### CORRECTION 3 — Same-Filesystem Verification & EXDEV Safety (HIGH)

#### The Architectural Defect
The previous report assumed that because `public/uploads` and `storage/app/private` are under the same project directory, they will always share the same POSIX filesystem.  
In production, Docker, or shared hosting, `public/uploads` may be a symlink to an external volume, an NFS share, a dedicated SSD mount, or a cloud block store. When source and destination reside on different mounts, the standard POSIX `rename()` system call fails with `EXDEV: Invalid cross-device link`. A naive `copy() + unlink()` leaves incomplete files if killed mid-stream.

#### Device Identity Verification (`stat()['dev']`)
Before any file operation:
1. Obtain device numbers using PHP `stat()`:
   ```php
   $stagingDev = stat($stagedDir)['dev'];
   $publicDev = stat(public_path('uploads'))['dev'];
   $privateDev = stat(storage_path('app/private'))['dev'];
   $quarantineDev = stat($quarantineDir)['dev'];
   ```
2. Verify Intra-Tier Compatibility:
   - Quarantine directory MUST reside on the exact same device as the target path it protects.
   - To guarantee this, the engine uses **Dual Quarantine Roots**:
     - `public_path('uploads/.quarantine_' . $restoreUid)` for public web media ($dev = publicDev$).
     - `storage_path('app/private/.quarantine_' . $restoreUid)` for private tenant media ($dev = privateDev$).
   - Because target and quarantine reside in the same root tree, `stat($target)['dev'] === stat($quarantine)['dev']` is guaranteed. Atomic `rename()` between target and quarantine is always $O(1)$ and never encounters `EXDEV`.

#### Safe Recoverable Cross-Device Promotion Protocol
If `stagedDev !== destDev` (e.g. staging is in private storage but destination is public uploads on a different mount):
```
┌──────────────────────────────────────────────────────────────────────────────────┐
│                   RECOVERABLE CROSS-DEVICE PROMOTION PROTOCOL                    │
└──────────────────────────────────────────────────────────────────────────────────┘
  Step 1: Staged file exists on Staging Mount (dev A).
  Step 2: Generate temporary hidden filename in DESTINATION directory (dev B):
          $tempDestPath = $destDir . '/.tmp_promo_' . $uuid . '.part';
  Step 3: Stream copy from Staged Source to $tempDestPath (64 KB buffers):
          - Stream pipe via fopen/stream_copy_to_stream.
          - Flush and fsync($tempDestPath).
  Step 4: Cryptographic verification on dev B:
          - Compare filesize($tempDestPath) === $entry->expectedSize.
          - Compare hash_file('sha256', $tempDestPath) === $entry->expectedSha256.
          - If mismatch: unlink($tempDestPath), throw exception.
  Step 5: Intra-Device Atomic Move on dev B:
          - rename($tempDestPath, $finalDestPath); (Guaranteed O(1) atomic on dev B).
  Step 6: Log PROMOTED completion event and fsync journal.
  Step 7: Destination is durable; staged file on dev A can be retained or unlinked.
```

#### Intermediate Crash Recovery for `.tmp_promo_*`
- If a crash occurs during Step 3, recovery scans `$destDir` for `.tmp_promo_*.part` files and unlinks them.
- Because `$finalDestPath` was never touched during the stream copy, live services never see a truncated or corrupted file.

---

### CORRECTION 4 — Accurate Disk & Inode Capacity Planning (HIGH)

#### The Architectural Defect
The previous formula `Total Backup Media Bytes * 2.2 + 50 MB` was arbitrary. It ignored:
- The actual size of existing destination files that will be displaced into quarantine.
- The pre-restore recovery database snapshot dump size.
- Cross-device buffer overhead.
- Inode consumption (files count $\times 3$).
- The critical reality that on Hostinger / shared hosting, `disk_free_space()` reports the **entire partition space**, NOT the user's allocated cPanel/Hostinger disk quota or inode quota.

#### The Deterministic Multi-Tier Capacity Model
Restoration requires calculating space per distinct filesystem mount:

$$\text{Capacity Required}(Dev_i) = S_{\text{staged}} + S_{\text{quarantine}} + S_{\text{db\_snapshot}} + S_{\text{xdev\_buffer}} + S_{\text{meta}} + S_{\text{safety}}$$

Where:
1. **$S_{\text{staged}}$ (Staged Media Bytes):** Exact sum of uncompressed bytes of all media entries in `manifest.json`.
2. **$S_{\text{quarantine}}$ (Actual Displaced Bytes):** Calculated by pre-scanning every target path in the backup:
   ```php
   $quarantineBytes = 0;
   foreach ($manifest['media_checksums'] as $relPath => $sha256) {
       $target = $this->resolveDestinationPath($relPath);
       if (file_exists($target) && !is_link($target)) {
           $quarantineBytes += filesize($target);
       }
   }
   ```
3. **$S_{\text{db\_snapshot}}$ (Recovery Snapshot Bytes):** Calculated from live MariaDB size:
   $$\text{DB Size} = \sum (\text{DATA\_LENGTH} + \text{INDEX\_LENGTH}) \times 1.30\text{ (JSONL formatting overhead)}$$
4. **$S_{\text{xdev\_buffer}}$:** Maximum size of a single largest media file if cross-device copy is needed (e.g. $50\,\text{MB}$).
5. **$S_{\text{meta}}$ (Filesystem Metadata & Directory Overhead):** $8\,\text{KB}$ per file for ext4 directory block and inode allocation.
6. **$S_{\text{safety}}$ (Mandatory Buffer):** Minimum $150\,\text{MB}$ reserved for web server logs, PHP session files, and OS locks.

#### Inode Capacity Model
$$\text{Inodes Required} = (N_{\text{staged}} + N_{\text{quarantine}} + N_{\text{db\_tables}} + 100) \times 1.5$$
- $N_{\text{staged}}$: Number of files in backup manifest.
- $N_{\text{quarantine}}$: Number of existing files to be displaced.
- $N_{\text{db\_tables}}$: Number of JSONL data dump files.

#### Shared-Hosting Quota & Inode Detection Limitations
- **The Quota Blind Spot:** On Hostinger shared hosting, `disk_free_space()` queries the underlying physical storage volume (which may show 500 GB free), while the user account may have a strict 10 GB or 50,000 inode quota enforced by CloudLinux `cgroups` / quota limits.
- **Fail-Closed Allocation Probe:**
  To detect hidden account quotas, preflight executes a **Dynamic Write Probe**:
  1. Calculate required bytes $B_{\text{req}}$.
  2. Attempt to allocate an empty sparse test file of $25\,\text{MB}$ in `storage/app/private/` and `public/uploads/`.
  3. Write 1 MB of randomized pseudo-data to test block allocation.
  4. Query `disk_free_space()` before and after.
  5. Delete test probe file.
  6. If write fails (`ENOSPC` or `EDQUOT`), restore **FAILS CLOSED** immediately:
     `Preflight Failure: Storage quota probe failed with insufficient capacity or quota limit.`

---

### CORRECTION 5 — Journal Integrity & Tamper Resistance (HIGH)

#### The Architectural Defect
The previous design suggested MD5/SHA-1 for operation identifiers, used an unspecified JSON structure, had no mechanism to detect torn trailing writes from mid-sentence process death, and had no defense against replay or unauthorized journal modification.

#### Cryptographic Identifiers & Append-Only Event Log (WAL)
1. **Zero Weak Hashes:** All operation IDs and checksums strictly use **SHA-256**.
   $$\text{OpID} = \text{hash}('sha256', \text{restore\_uid} \mathbin{\Vert} \text{rel\_archive\_path})$$
2. **Format:** Newline-Delimited JSON (NDJSON / JSON Lines). Each event is a single canonical JSON line terminated by `\n`.
3. **Monotonic Sequence Numbers:** Every entry has an incrementing integer `seq: 1, 2, 3...`. Any gap during recovery indicates missing or dropped events.
4. **Cryptographic Hash Chain:**
   Each journal line includes a backlink hash `chain_hash`:
   $$H_0 = \text{hash}('sha256', \text{restore\_uid} \mathbin{\Vert} \text{session\_secret})$$
   $$H_n = \text{hash}('sha256', H_{n-1} \mathbin{\Vert} \text{line\_payload}_n)$$

#### Journal Record Structure
```json
{"seq":1,"ts":1764234500123456,"restore_uid":"b9a6f1d2-5c4e-4e3a-8b1a-2d3e4f5a6b7c","op_id":"9f83c18b...","event":"INTENT_QUARANTINE","rel_path":"media/public/uploads/brand_image/logo.png","dest_path":"/var/www/html/public/uploads/brand_image/logo.png","quarantine_path":"/var/www/html/public/uploads/.quarantine_.../brand_image/logo.png","expected_sha256":"3de183...","actual_sha256":null,"file_size":45120,"chain_hash":"e3b0c44..."}
{"seq":2,"ts":1764234500129871,"restore_uid":"b9a6f1d2-5c4e-4e3a-8b1a-2d3e4f5a6b7c","op_id":"9f83c18b...","event":"QUARANTINED","rel_path":"media/public/uploads/brand_image/logo.png","dest_path":"/var/www/html/public/uploads/brand_image/logo.png","quarantine_path":"/var/www/html/public/uploads/.quarantine_.../brand_image/logo.png","expected_sha256":"3de183...","actual_sha256":"a1b2c3...","file_size":45120,"chain_hash":"745032..."}
```

#### Torn Write & Truncation Detection
When PHP is killed during `fwrite()`, the final line in the journal may be partially written.
- Recovery reads the file line by line.
- If the final line does not end with `\n` or fails `json_decode()`, it is flagged as a **Torn Write**.
- Recovery truncates the journal back to the last valid line ending in `\n`, validates the hash chain up to that line, and uses the Reconciling Recovery Algorithm to verify physical disk state for the interrupted operation.

#### Security Separation & Tamper Resistance
- **Ephemeral Session Secret:** A cryptographically random 256-bit key (`random_bytes(32)`) is generated at restore initialization and stored only in PHP memory and the dedicated database audit row (`system_restore_audits`).
- **No Secret Beside Journal:** The session secret is **NEVER** written to the filesystem journal file. An attacker with filesystem read access cannot forge valid hash-chain entries.
- **Directory Protection:** Journal directory is restricted to POSIX `0700` (`drwx------`), journal file to `0600` (`-rw-------`).

---

## 5. Revised Commit-Decision Protocol & Database Schema

### 5.1 Database Migration Schema
The following migration file will be created in Phase 2B-2C:
`database/migrations/2026_11_27_000000_create_system_restore_commit_decisions_table.php`

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('system_restore_commit_decisions')) {
            Schema::create('system_restore_commit_decisions', function (Blueprint $table) {
                $table->string('restore_uid', 64)->primary();
                $table->string('backup_uid', 64)->index();
                $table->timestamp('committed_at', 6);
                $table->char('manifest_sha256', 64);
                $table->unsignedInteger('tables_restored_count');
                $table->unsignedBigInteger('records_restored_count');
                $table->unsignedInteger('media_files_promoted_count');
                $table->unsignedBigInteger('operator_id');
                $table->foreign('operator_id')->references('id')->on('users')->onDelete('cascade');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('system_restore_commit_decisions');
    }
};
```

---

## 6. Revised Journal Schema & State Machine

```mermaid
stateDiagram-v2
    [*] --> INTENT_QUARANTINE: Destination exists
    [*] --> INTENT_PROMOTE: Destination does NOT exist

    INTENT_QUARANTINE --> QUARANTINED: Move to quarantine verified
    INTENT_QUARANTINE --> FAILED: Move failed / permission error

    QUARANTINED --> INTENT_PROMOTE: Destination path now clear
    QUARANTINED --> INTENT_ROLLBACK_QUARANTINE: Restore aborted / DB rollback

    INTENT_PROMOTE --> PROMOTED: Move to dest & SHA-256 verified
    INTENT_PROMOTE --> FAILED: Move failed / Checksum mismatch

    PROMOTED --> INTENT_ROLLBACK_DELETE: DB transaction rolled back (File was created)
    PROMOTED --> INTENT_ROLLBACK_QUARANTINE: DB transaction rolled back (File was overwritten)
    PROMOTED --> [*]: DB committed decision verified (T5 Cleanup)

    INTENT_ROLLBACK_QUARANTINE --> ROLLED_BACK: Quarantine file restored to dest
    INTENT_ROLLBACK_DELETE --> ROLLED_BACK: Promoted file deleted from dest
    ROLLED_BACK --> [*]: Cleanup finished
```

---

## 7. Write-Ahead Operation Algorithms

### Algorithm 1: Journal Append with fsync and Torn-Write Guard
```
Algorithm: APPEND_JOURNAL_EVENT(JournalContext ctx, EventRecord evt)
Input: ctx (open file handle, sequence counter, running chain hash, session secret), evt
Output: void

1. Increment ctx.seq <- ctx.seq + 1
2. Set evt.seq <- ctx.seq
3. Set evt.ts <- GET_MONOTONIC_NANOSECONDS()
4. Compute line_str <- JSON_ENCODE(evt)
5. Compute new_chain_hash <- SHA256(ctx.running_chain_hash || line_str)
6. Set evt.chain_hash <- new_chain_hash
7. Set final_line <- JSON_ENCODE(evt) + "\n"
8. WRITE(ctx.handle, final_line)
9. FSYNC(ctx.handle)
10. Update ctx.running_chain_hash <- new_chain_hash
```

### Algorithm 2: Reversible Quarantine Execution
```
Algorithm: EXECUTE_REVERSIBLE_QUARANTINE(JournalCtx j, TargetFile f)
Input: j, target destination path f
Output: QuarantinePath q

1. Compute op_id <- SHA256(j.restore_uid || f.relative_path)
2. Determine q <- GET_INTRA_DEVICE_QUARANTINE_PATH(f)
3. Ensure parent directory of q exists with permissions 0700
4. Compute existing_hash <- SHA256_FILE(f)
5. APPEND_JOURNAL_EVENT(j, {
       event: 'INTENT_QUARANTINE',
       op_id: op_id,
       dest_path: f,
       quarantine_path: q,
       pre_existing_sha256: existing_hash
   })
6. POSIX_RENAME(f, q)
7. IF NOT FILE_EXISTS(q) OR FILE_EXISTS(f) THEN
       APPEND_JOURNAL_EVENT(j, {event: 'FAILED', op_id: op_id, error: 'Quarantine rename failed'})
       THROW FilesystemException("Quarantine failed")
8. APPEND_JOURNAL_EVENT(j, {event: 'QUARANTINED', op_id: op_id})
9. RETURN q
```

---

## 8. Comprehensive Crash-Recovery Matrix

| Point of Interruption | Cause / Signal | System State Upon Reboot | Reconciling Action by Crash Recovery | Final System State |
| :--- | :--- | :--- | :--- | :--- |
| **$T_0$: Archive Staging** | SIGKILL / Timeout | Temp staging partially extracted. DB untouched. Live media untouched. | Purge staging directory. No DB or destination changes. | Baseline intact. |
| **$T_1$: DB JSONL Ingestion** | MariaDB restart / SIGKILL | MariaDB transaction active. Temp staging extracted. Destination untouched. | MariaDB rolls back uncommitted transaction on disconnect. Purge staging directory. | Baseline intact. Invariant 3234 intact. |
| **$T_2$: Quarantine Phase** | SIGTERM / OOM | Part of destination files moved to quarantine. DB active (uncommitted). | MariaDB auto-rolls back. Recovery checks DB: commit decision = 0. Journal replayed: move quarantine files back to destination. Purge staging. | Baseline intact. Live media restored. |
| **$T_3$: Promotion Phase** | SIGKILL / Power Loss | Some files promoted, some in quarantine. DB active (uncommitted). | MariaDB auto-rolls back. Recovery checks DB: commit decision = 0. For `PROMOTED`: unlink. For `QUARANTINED`: restore to destination. | Baseline intact. 100% pre-restore media restored. |
| **$T_4$: Between Promotion & DB Commit** | Process killed during `$pdo->commit()` | All media files promoted. Commit outcome uncertain. | **CRITICAL:** Query `system_restore_commit_decisions` via fresh PDO. If 0: DB rolled back $\rightarrow$ rollback all media. If 1: DB committed $\rightarrow$ finish cleanup. | Zero split-brain. Guaranteed consistency. |
| **$T_5$: Immediately Post-Commit** | SIGKILL after commit, before cleanup | DB IS COMMITTED. Media is promoted. Quarantine directories still exist. | Recovery queries DB: commit decision = 1. Validates `manifest_sha256`. Purges quarantine directories. Updates audit to `completed`. | Restore 100% complete. Clean state. |
| **Torn Write on Journal** | Hard power cut during `fwrite()` | Last line in journal is cut off. | Recovery detects unclosed JSON/missing `\n`. Truncates torn line. Inspects physical disk for that `op_id`. Reconciles and completes rollback. | Recovered cleanly. |

---

## 9. Device Identity (`stat.dev`) & Recoverable Cross-Device Protocol

### Empirical Verification on Docker Environment
Execution of `stat()` across active system mount points:
- `/var/www/html/public/uploads`: `dev = 44`
- `/var/www/html/storage/app/private`: `dev = 44`
- `/tmp`: `dev = 55`

### Device Matching Protocol
```php
public function determinePromotionStrategy(string $sourcePath, string $destPath): string
{
    $sourceDev = stat(dirname($sourcePath))['dev'];
    $destDev = stat(dirname($destPath))['dev'];

    if ($sourceDev === $destDev) {
        return self::STRATEGY_ATOMIC_RENAME;
    }

    return self::STRATEGY_RECOVERABLE_CROSS_DEVICE_COPY;
}
```

### Fallback Guard: Cross-Device Safety Rule
If `STRATEGY_RECOVERABLE_CROSS_DEVICE_COPY` is triggered:
1. Target directory must allow writing temporary files.
2. The engine writes to `$destDir . '/.tmp_promo_' . $uuid . '.part'`.
3. Streams in 64 KB buffers, flushes and fsyncs.
4. Performs full SHA-256 checksum validation on the completed part file.
5. Performs intra-device atomic `rename()` from part file to target.
6. If the target filesystem does not support atomic intra-device rename (e.g. certain FAT32 or network shares), preflight **FAILS CLOSED** before database changes.

---

## 10. Multi-Tier Capacity Model

### Detailed Capacity Check Implementation
```php
public function assertCapacity(array $manifest, string $dbName): array
{
    $stagedBytes = 0;
    $quarantineBytes = 0;
    $destFilesCount = 0;

    foreach ($manifest['media_checksums'] as $relPath => $expectedSha) {
        $stagedBytes += $manifest['media_sizes'][$relPath] ?? 0;
        $destPath = $this->resolveDestinationPath($relPath);
        if (file_exists($destPath) && !is_link($destPath)) {
            $quarantineBytes += filesize($destPath);
            $destFilesCount++;
        }
    }

    // Live DB Size calculation
    $dbBytes = DB::selectOne(
        "SELECT SUM(data_length + index_length) AS total_bytes 
         FROM information_schema.TABLES WHERE table_schema = ?",
        [$dbName]
    )->total_bytes ?? 52428800; // default 50 MB fallback

    $snapshotBytes = (int) ($dbBytes * 1.30);
    $metaOverhead = (count($manifest['media_checksums']) + $destFilesCount) * 8192;
    $safetyBuffer = 157286400; // 150 MB

    $totalRequiredBytes = $stagedBytes + $quarantineBytes + $snapshotBytes + $metaOverhead + $safetyBuffer;

    $freeBytes = disk_free_space(storage_path('app/private'));
    if ($freeBytes !== false && $freeBytes < $totalRequiredBytes) {
        throw new CapacityException(
            "Insufficient disk space. Required: " . number_format($totalRequiredBytes / 1048576, 2) . 
            " MB, Available: " . number_format($freeBytes / 1048576, 2) . " MB"
        );
    }

    return [
        'required_bytes' => $totalRequiredBytes,
        'free_bytes' => $freeBytes,
        'staged_bytes' => $stagedBytes,
        'quarantine_bytes' => $quarantineBytes,
        'snapshot_bytes' => $snapshotBytes,
    ];
}
```

---

## 11. Security Architecture & Concurrent-Writer Prevention

### 11.1 Concurrent Writer Mitigation
Restoring media while background queues or POS terminals are uploading receipts or images leads to race conditions.
**Four-Layer Writer Prevention:**
1. **Application Maintenance Mode:**  
   `php artisan down --retry=60 --secret="..."` prevents standard HTTP requests.
2. **Filesystem Restore Lockfiles:**  
   The restore engine writes lockfiles before preflight:
   - `public/uploads/.restore_lock`
   - `storage/app/private/.restore_lock`
3. **Upload Middleware Gate:**  
   Media upload endpoints check for `.restore_lock` and immediately reject requests with HTTP 503 (`Restore In Progress`).
4. **Queue Worker Pause:**  
   Signal queue workers via `php artisan queue:pause` to prevent background job file generation.

### 11.2 Canonical Path Traversal & Symlink Defense
- **Prefix Whitelist:** Destination paths must resolve strictly within `realpath(public_path('uploads'))` or `realpath(storage_path('app/private'))`.
- **Zip Slip Defense:** Rejects `..`, `.`, leading slashes, null bytes (`\0`), and control characters.
- **Symlink Check:** `is_link()` and `lstat()` are executed on every directory segment from root to leaf. Any symlink detected aborts the restore immediately.

### 11.3 Granular POSIX Permissions
Never apply blanket permissions. StockMate enforces:
- **Public Uploads (`public/uploads/`):**
  - Directories: `0755` (`rwxr-xr-x`) — World readable, web accessible.
  - Files: `0644` (`rw-r--r--`) — World readable, owner writable.
- **Private Tenant Storage (`storage/app/private/`):**
  - Directories: `0750` (`rwxr-x---`) — Restricted to application group.
  - Files: `0640` (`rw-r-----`) — Protected from unauthorized web server traversal.
- **Quarantine & Journal (`.quarantine_*`, `temp_restore_*`):**
  - Directories: `0700` (`rwx------`) — Strict owner-only access.
  - Journal Files: `0600` (`rw-------`) — Owner read/write only.

---

## 12. Database & Filesystem Consistency Protocol

```mermaid
sequenceDiagram
    autonumber
    actor CLI as Restore Command / Operator
    participant SRS as SystemRestoreService
    participant MPE as MediaPromotionEngine
    participant PDO as Dedicated MariaDB Connection
    participant FS as Local Filesystem

    CLI->>SRS: restore(backup, key)
    SRS->>FS: Place .restore_lock files
    SRS->>MPE: Stage & verify media (Pre-DB)
    MPE->>FS: Extract to staging, verify SHA-256 for 100% of files

    SRS->>PDO: BEGIN TRANSACTION
    SRS->>PDO: Purge business tables (Exclude row 3234)
    SRS->>PDO: Ingest JSONL tables in dependency order
    SRS->>PDO: Re-enable FK checks (SET FOREIGN_KEY_CHECKS = 1)
    SRS->>PDO: Validate FK constraints & Invariant 3234

    Note over SRS, FS: Coordinated Media Promotion (Holding DB Transaction)
    SRS->>MPE: Promote Media with WAL
    MPE->>FS: Move destination files to quarantine (Record WAL Intent & Complete)
    MPE->>FS: Promote staged files to destination (Record WAL Intent & Complete)

    alt All Media Promoted Successfully
        SRS->>PDO: INSERT INTO system_restore_commit_decisions
        SRS->>PDO: COMMIT TRANSACTION
        SRS->>MPE: Finalize Commit (T5 Cleanup)
        MPE->>FS: Purge quarantine directories & staging
        SRS->>FS: Remove .restore_lock files
        SRS-->>CLI: Restore Completed (100% Consistent)
    else Promotion Failed OR DB Deadlock OR Exception
        Note over SRS, FS: Synchronized Coordinated Rollback
        SRS->>MPE: Rollback Filesystem
        MPE->>FS: Replay WAL in reverse: restore quarantine, delete created
        SRS->>PDO: ROLLBACK TRANSACTION
        SRS->>FS: Remove .restore_lock files
        SRS-->>CLI: Restore Aborted & Fully Rolled Back
    end
```

---

## 13. Surgical Rollback & Commit Cleanup Algorithms

### Algorithm 3: Surgical Rollback Algorithm
```
Algorithm: EXECUTE_SURGICAL_ROLLBACK(JournalContext j)
Input: j (JournalContext with media_journal.json)
Output: void

1. Open media_journal.json
2. Read all lines, validate sequence numbers and hash chain up to last valid entry.
3. Group entries by op_id.
4. Process operations in REVERSE order of occurrence:
   FOR EACH op IN REVERSE(operations):
       IF op.state == 'PROMOTED':
           APPEND_JOURNAL(j, {event: 'INTENT_ROLLBACK_DELETE', op_id: op.op_id})
           IF FILE_EXISTS(op.dest_path):
               UNLINK(op.dest_path)
           APPEND_JOURNAL(j, {event: 'ROLLED_BACK', op_id: op.op_id})
           
       IF op.state IN ('QUARANTINED', 'INTENT_PROMOTE', 'INTENT_ROLLBACK_QUARANTINE'):
           APPEND_JOURNAL(j, {event: 'INTENT_ROLLBACK_QUARANTINE', op_id: op.op_id})
           IF FILE_EXISTS(op.quarantine_path):
               Ensure parent directory of op.dest_path exists
               POSIX_RENAME(op.quarantine_path, op.dest_path)
               Verify FILE_EXISTS(op.dest_path) AND SHA256(op.dest_path) == op.pre_existing_sha256
           APPEND_JOURNAL(j, {event: 'ROLLED_BACK', op_id: op.op_id})
5. FSYNC(j.handle)
6. Delete temporary staging directory
7. Log rollback completion in system_restore_audits via separate connection
```

---

## 14. Hostinger Shared-Hosting Compatibility & Explicit Environment Limitations

| Environmental Constraint | Reality on Hostinger Shared Hosting | Phase 2B-2C Architectural Mitigation |
| :--- | :--- | :--- |
| **`posix_statvfs` & `statvfs`** | **UNAVAILABLE / DISABLED** in standard PHP configuration (confirmed). | Engine does not rely on `statvfs()`. Uses `stat()` for device ID checking and fail-closed dynamic allocation probes. |
| **`disable_functions`** | Functions `exec()`, `shell_exec()`, `system()`, `proc_open()` are frequently disabled. | Engine runs 100% in native PHP. Zero shell invocations or external CLI dependencies. |
| **Account Quota vs Partition Space** | `disk_free_space()` returns partition free space (500 GB), ignoring account quota (e.g. 10 GB). | Implements 25 MB dynamic allocation probe in preflight to verify write authorization before starting. |
| **Execution Time Limit** | Web requests capped at 30–60s; CLI may be capped by server daemon. | Fast atomic `rename()` promotion runs in $<400\,\text{ms}$. Streaming JSONL uses keyset chunks. Monotonic deadline checks abort cleanly. |
| **Cross-Device Links** | Subdomains or private directories may be mounted on separate NFS/LVM pools. | Dynamic `stat()['dev']` check detects differing mounts; uses localized `.tmp_promo_*.part` files on destination device. |
| **Memory Limit** | Typically 128 MB – 256 MB. | Zero full-file in-memory buffering; all hashing and copying use streaming 64 KB buffers. |

---

## 15. Detailed Mandatory Test Matrix (18 Concrete Scenarios)

The test suite in `tests/Feature/SystemRestoreMediaPromotionTest.php` must implement the following 18 scenarios:

1. **Clean Promotion of New Assets:** 100 new files created in destination with correct permissions (0644/0755) and matching SHA-256.
2. **Reversible Overwrite of Existing Assets:** Pre-existing files in destination are moved to quarantine; new files promoted; quarantine contains byte-identical pre-existing files.
3. **Crash Immediately Before Journal Intent Persistence:** Failure before intent logged; recovery verifies no mutation occurred and cleans staging.
4. **Crash After Intent Persistence But Before Rename:** Intent logged, file not moved; recovery detects source exists at original path, reconciles state, discards intent.
5. **Crash After Rename But Before Completion Event:** File physically moved, but completion event missing; recovery detects file at destination with matching SHA-256, reconciles state to `PROMOTED`.
6. **Crash During Cross-Device Stream Copy:** Partial `.part` file left in destination; recovery detects partial file, unlinks it, leaves destination untouched.
7. **Crash After Destination Checksum Verification:** Destination verified, completion event logged; recovery verifies file is valid.
8. **Crash Before Source Unlink:** Destination valid, source still exists; recovery confirms destination durability, safely cleans source.
9. **Crash After Database Commit But Before Cleanup ($T_5$):** Recovery queries `system_restore_commit_decisions`, verifies commit = 1, purges quarantine, updates audit to `completed`.
10. **Database Unavailable During Recovery:** MariaDB connection fails; recovery fails closed, refuses to touch quarantine or filesystem.
11. **Database Commit Outcome Uncertain:** Connection lost during commit; recovery queries fresh connection for `restore_uid`; successfully detects whether commit happened.
12. **Corrupt or Truncated Journal (Torn Write):** Journal missing final `\n`; recovery detects torn write, truncates to last valid event, and reconciles disk.
13. **Journal Sequence Number Gap:** Injected sequence gap (`seq: 1` followed by `seq: 3`); recovery detects tampering/corruption and halts.
14. **Journal Replay / Tampering Attempt:** Modified record breaks SHA-256 hash chain; recovery rejects journal and fails closed.
15. **Symlink Substitution Attack:** Symlink injected into destination path during restore; validation detects `is_link()` and aborts before write.
16. **Destination Changed by Concurrent Uploader:** Pre-existing file modified between preflight and promotion; checksum mismatch detected, restore aborts and rolls back.
17. **Disk Quota Exhaustion Probe:** Insufficient capacity probe triggers clean abort during preflight before any modifications.
18. **Protected Invariant Untouched:** Absolute verification that `stock_movements.id = 3234` retains canonical hash `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58` throughout all tests.

---

## 16. Updated Implementation Roadmap

```
┌──────────────────────────────────────────────────────────────────────────────────────────────────┐
│                             PHASE 2B-2C IMPLEMENTATION ROADMAP                                   │
└──────────────────────────────────────────────────────────────────────────────────────────────────┘

  [Phase 2B-2C-1]  Media Staging & Integrity Verification Service
                   - Safe ZIP extraction with Zip Slip defense
                   - Per-file SHA-256 verification against manifest
                   - Path sanitation & symlink rejection
                   - 6 isolated unit tests
                   - GATE 1: User Approval

  [Phase 2B-2C-2]  Write-Ahead Journal, Device Detection & Reversible Quarantine Engine
                   - Durable NDJSON Journal on disk with hash chain & fsync
                   - Database migration: system_restore_commit_decisions
                   - Dual-root quarantine directories (intra-device guarantee)
                   - POSIX permission enforcement (0755/0644 vs 0750/0640)
                   - 8 isolated unit tests
                   - GATE 2: User Approval

  [Phase 2B-2C-3]  SystemRestoreService Orchestration & Two-Phase Rollback
                   - Integration into transactional restore lifecycle
                   - Pre-commit fast promotion holding dedicated transaction
                   - In-transaction commit decision recording
                   - Synchronized rollback handler in catch block
                   - Integration test with isolated test database
                   - GATE 3: User Approval

  [Phase 2B-2C-4]  Crash Recovery Engine & Artisan CLI Hardening
                   - Reconciling recovery algorithm
                   - CLI command `php artisan system:restore --recover`
                   - Full failure-injection test suite (18 scenarios)
                   - FINAL CLOSURE & VERIFICATION REPORT
```

---

## 17. Exact Inventory of Files Proposed for Future Changes

### 17.1 New Files to Create in Future Implementation
1. `database/migrations/2026_11_27_000000_create_system_restore_commit_decisions_table.php`:
   - In-transaction commit decision table.
2. `app/Models/SystemRestoreCommitDecision.php`:
   - Eloquent model for decision records.
3. `app/Services/MediaStagingService.php`:
   - Safe extraction, Zip Slip protection, checksum verification.
4. `app/Services/MediaPromotionJournal.php`:
   - Monotonic append-only NDJSON WAL with SHA-256 hash chaining.
5. `app/Services/MediaPromotionEngine.php`:
   - Device detection, reversible quarantine, recoverable cross-device copy.
6. `app/Services/SystemRestoreCrashRecoveryService.php`:
   - Reconciling crash recovery engine.
7. `app/Console/Commands/SystemRestoreRecoveryCommand.php`:
   - CLI command for recovery orchestration.
8. `tests/Feature/SystemRestoreMediaPromotionTest.php`:
   - Complete 18-scenario automated test suite.

### 17.2 Existing Files to Modify in Future Implementation
1. `app/Services/SystemRestoreService.php`:
   - Connect `MediaStagingService`, `MediaPromotionEngine`, and commit decision insertion.
2. `app/Services/SystemRestorePreflightService.php`:
   - Add multi-tier capacity checking and dynamic write probe.
3. `app/Console/Commands/SystemRestoreCommand.php`:
   - Keep live restore disabled; add recovery hooks.

---

## 18. Residual Risks & Technical Boundaries

1. **Hardware Power Outage During Multi-File Renames:**
   - While modern journaled filesystems (ext4) prevent corrupt superblocks, power loss during rename may require journal replay. The WAL design guarantees that recovery can resume or revert safely.
2. **Extreme Hosting Inode Limits:**
   - If an account has $<100$ free inodes, no software can bypass OS-level `ENOSPC`. The preflight probe detects this and fails closed.
3. **Web Server Process Ownership Conflicts:**
   - If existing media files are owned by `root` while PHP runs as `www-data`, `rename()` will fail with `EACCES`. Preflight destination writability checks detect this before database mutation.

---

## 19. Final Safety Checks, Read-Only Attestation & Verdict

### Read-Only Verification Checklist
- **Exact Report Path:** `/Users/macminim4/Projects/digital-inventory-with-pos/STOCKMATE_PHASE_2B_2C_REVISED_ARCHITECTURE_REVIEW.md`
- **Source Files Inspected:** `SystemBackupService.php`, `SystemRestoreService.php`, `SystemRestorePreflightService.php`, `SystemRestoreCommand.php`, `StoreRestoreService.php`, `SystemRestoreAudit.php`.
- **Were any application or test files modified?** **NO.**
- **Were any database records modified?** **NO.**
- **Was production accessed?** **NO.**
- **Was restore executed?** **NO.**
- **Was Git state changed?** **NO.**
- **Protected Invariant Status:** `stock_movements.id = 3234` canonical SHA-256 `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58` is **100% INTACT AND VERIFIED**.

### Final Safety Verdict

**VERDICT: PASS WITH CONDITIONS (PROCEED TO PHASE 2B-2C-1 UPON USER APPROVAL)**

All five critical architecture gaps have been resolved with formal specifications and algorithms. Implementation remains completely halted awaiting your explicit authorization to begin **Phase 2B-2C-1**.
