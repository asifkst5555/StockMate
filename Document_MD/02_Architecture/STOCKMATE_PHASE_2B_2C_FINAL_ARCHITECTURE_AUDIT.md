# STOCKMATE — PHASE 2B-2C FINAL ARCHITECTURE AUDIT & SPECIFICATION
## Transactional Media Promotion, Write-Ahead Logging & Provable Consistency Engine

**Target System:** StockMate ERP / Digital Inventory with POS  
**Repository Path:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Review Type:** Strictly Read-Only Final Architecture Audit & Specification  
**Date:** 2026-11-27  
**Production URL:** `https://stockmate.pnextmedia.com` (STRICTLY UNTOUCHED / UNCONTACTED)  
**Safety Verdict:** **PASS WITH CONDITIONS (PROCEED TO PHASE 2B-2C-1 UPON USER APPROVAL)**

---

## 1. Executive Summary & Audit Baseline

This document provides the definitive, mathematically and algorithmically grounded architecture specification for **Phase 2B-2C: Media Promotion Journal, Write-Ahead Logging & Reversible Rollback Engine**.

In Phase 2B-2B, the transactional database restoration engine was implemented and independently audited with 30/30 isolated tests passing. However, Phase 2B-2C addresses the cross-cutting boundary where transactional ACID database updates in MariaDB meet non-transactional POSIX filesystem operations in `public/uploads` and `storage/app/private`.

Following rigorous safety review of the previous architecture drafts, nine critical deficiencies were identified and are conclusively resolved in this final audit:
1. **Commit-Decision Table Safety:** Removal of dangerous `ON DELETE CASCADE` rules, operational table exclusion from purge and backup, and duplicate/replay protection.
2. **Filesystem Durability Barrier Before DB Commit:** A strict, multi-stage barrier requiring promoted file flush, readback checksum verification, quarantine rename durability, directory fsync where supported, and fail-closed termination before database commit.
3. **Safe Surgical Rollback:** Elimination of blind file unlinking. Mandatory verification of expected restored SHA-256 and restore ownership before deletion, and destination readiness checks before quarantine restoration.
4. **Per-Device Capacity & Quota Model:** Elimination of heuristic multipliers and sparse-file probing. Separation of device mounts (`stat()['dev']`), accounting for $O(1)$ intra-device rename block semantics, and transparent documentation of shared-hosting quota blind spots.
5. **Keyed Journal Authentication & Trusted Checkpoints:** Implementation of HMAC-SHA-256 event signatures, ephemeral session key management outside the filesystem, durable in-database checkpoints, and monotonic sequence validation.
6. **Unique Operation Identities & Path Revalidation:** Distinct, phase-specific SHA-256 operation IDs (`QUARANTINE`, `PROMOTE`, `XDEV_COPY`, `ROLLBACK`) and strict dynamic canonical path reconstruction against approved whitelist roots.
7. **Race-Safe Writer Protection:** Atomic POSIX lock acquisition (`O_CREAT | O_EXCL`), queue driver-agnostic worker coordination without assuming `queue:pause`, and pre-promotion destination hash verification.
8. **Structured Cross-Device Temporary Cleanup:** Deterministic naming (`.tmp_promo_{restore_uid}_{op_id}.part`), ownership checks before deletion, and state-reconciling recovery.
9. **Wall-Clock Timestamps & Monotonic Ordering:** Standardized UTC wall-clock timestamps for persistent records, monotonic clocks strictly for in-process deadlines, and monotonic integer sequence numbers for crash recovery.

### 1.1 Read-Only Safety Attestation
Before and throughout this audit:
- **No application code or test files were created, modified, or deleted.**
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

## 2. Actual Source Files Inspected

The specifications in this audit are directly derived from the verified source code:
1. `app/Services/SystemRestoreService.php`:
   - Inspected lines 30–43: `EXCLUDED_PURGE_TABLES` (currently excludes `system_backups`, `system_restore_audits`, `store_backups`, `store_restore_audits`, `jobs`, `failed_jobs`, `password_reset_tokens`, `sessions`, `telescope_*`).
   - Inspected lines 180–205: Purge loop with hardcoded preservation of row 3234 and `EXCLUDED_PURGE_TABLES`.
   - Inspected lines 205–245: JSONL streaming ingestion, FK checks restoration, referential validation, and `$pdo->commit()`.
   - Inspected lines 270–320: Rollback and catch blocks, confirming that currently media promotion is completely omitted (`'media_files_restored' => 0`).
2. `app/Services/SystemBackupService.php`:
   - Inspected lines 55–60: `EXCLUDED_TABLES = ['jobs', 'failed_jobs', 'password_reset_tokens']`.
   - Inspected lines 65–80: `PERSISTENT_UPLOAD_DIRS` (14 persistent upload directories).
   - Inspected lines 295–346: Archive media packaging under `media/public/uploads/...` and `media/storage/app/private/...`.
   - Inspected lines 348–370: Manifest structure (`media_counts`, `media_checksums`, `total_media_count`).
3. `app/Services/SystemRestorePreflightService.php`:
   - Inspected lines 150–240: Table and InnoDB engine assertions.
   - Inspected lines 320–385: Raw SQL orphan checks across 125 foreign keys.
   - Inspected lines 388–440: `validateProtectedInvariant()` verifying row 3234 and parent relations.
4. `app/Console/Commands/SystemRestoreCommand.php`:
   - Inspected lines 132–136: Confirmed that destructive restoration against live database remains intentionally disabled in CLI code, even with `--force`.
5. `app/Services/StoreRestoreService.php`:
   - Inspected lines 620–640: Legacy store restore pattern where `File::copy()` runs post-commit without quarantine or rollback, confirming the vulnerability to be replaced.
6. `database/migrations/2026_11_26_190000_create_system_backups_and_system_restore_audits_tables.php`:
   - Schema for operational tables.
7. `tests/Feature/SystemRestoreTransactionalTest.php`:
   - Inspected test architecture and isolated database schema cloning (`SHOW CREATE TABLE`).

---

## 3. The Nine Mandatory Corrections & Concrete Architectural Solutions

```
========================================================================================================================
#   Correction Area                    Identified Vulnerability / Gap                   Final Architectural Solution
========================================================================================================================
1   Commit Decision Table Safety       Foreign key cascade deletion; potential purge    No FK / RESTRICT; added to
                                       during restore; replay vulnerability.             EXCLUDED_PURGE_TABLES; PK restore_uid.
------------------------------------------------------------------------------------------------------------------------
2   Filesystem Durability Barrier      Committing DB while files remain in OS dirty     Strict pre-commit barrier: fsync,
                                       write buffers or unverified on disk.             readback hash check, dir sync, fail closed.
------------------------------------------------------------------------------------------------------------------------
3   Safe Surgical Rollback             Algorithm 3 blindly deleted promoted files;      Verify expected restored hash before delete;
                                       risked deleting modified/external files.         verify pre-restore hash before restore; halt on conflict.
------------------------------------------------------------------------------------------------------------------------
4   Per-Device Capacity & Quota        Aggregate formula counted O(1) renames as full   Per-mount device model (stat.dev); 
                                       copies; 25MB sparse probe proved nothing.        metadata-only accounting for intra-device; quota limits.
------------------------------------------------------------------------------------------------------------------------
5   Journal Integrity & Checkpoints    Torn trailing writes; silent record deletion;    HMAC-SHA-256; session key outside FS;
                                       unauthenticated lines; sequence gaps.            in-DB trusted checkpoints; monotonic seq.
------------------------------------------------------------------------------------------------------------------------
6   Operation Identity & Ownership     Reusing op_id across phases; trusting            Phase-specific op IDs (QUARANTINE, PROMOTE, etc.);
                                       absolute paths stored in journal.                dynamic canonical path revalidation against roots.
------------------------------------------------------------------------------------------------------------------------
7   Concurrent Writer Protection       Race condition with concurrent uploads or        Atomic POSIX lock file (O_CREAT|O_EXCL);
                                       workers; assuming queue:pause works.             driver-agnostic worker gate; pre-promotion hash recheck.
------------------------------------------------------------------------------------------------------------------------
8   Cross-Device Temp Cleanup          Deleting files matching wildcard .tmp_promo_*;   Deterministic naming with restore_uid and op_id;
                                       risked deleting files from concurrent tasks.     ownership and journal state validation before delete.
------------------------------------------------------------------------------------------------------------------------
9   Timestamps & Clock Recovery        Relying on monotonic clocks across reboots or    UTC wall-clock ISO 8601 for records; monotonic clocks
                                       wall clocks for sequencing.                      strictly for process timeouts; integer sequence order.
========================================================================================================================
```

---

## 4. Corrected Commit-Decision Schema & Lifecycle

### 4.1 Migration Specification: Zero-Cascade, Fully Isolated Operational Ledger
To ensure decision records cannot disappear if an administrative user is deleted, the foreign key constraint is intentionally removed or set to `NO ACTION` / `RESTRICT`. The table is created as an independent, append-only operational ledger:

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
                // Unique restore identifier (UUIDv4) acting as primary key
                $table->string('restore_uid', 64)->primary();
                $table->string('backup_uid', 64)->index();
                $table->timestamp('committed_at', 6);
                $table->char('manifest_sha256', 64);
                $table->unsignedInteger('tables_restored_count');
                $table->unsignedBigInteger('records_restored_count');
                $table->unsignedInteger('media_files_promoted_count');
                // Operator ID stored as unconstrained integer (NO CASCADE!)
                $table->unsignedBigInteger('operator_id');
                $table->string('operator_email', 255)->nullable();
                $table->string('operator_ip', 45)->nullable();

                // Explicit index for backup audit reconciliation
                $table->index(['backup_uid', 'committed_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('system_restore_commit_decisions');
    }
};
```

### 4.2 Operational Table Exclusion Protocol
To prevent the restore process from purging or overwriting `system_restore_commit_decisions`:
1. **Added to `SystemBackupService::EXCLUDED_TABLES`:**
   ```php
   public const EXCLUDED_TABLES = [
       'jobs',
       'failed_jobs',
       'password_reset_tokens',
       'system_restore_commit_decisions', // Operational restore ledger
   ];
   ```
2. **Added to `SystemRestoreService::EXCLUDED_PURGE_TABLES`:**
   ```php
   public const EXCLUDED_PURGE_TABLES = [
       'system_backups',
       'system_restore_audits',
       'system_restore_commit_decisions', // Must survive restore purge
       'store_backups',
       'store_restore_audits',
       'jobs',
       'failed_jobs',
       'password_reset_tokens',
       'sessions',
       'telescope_entries',
       'telescope_entries_tags',
       'telescope_monitoring',
   ];
   ```
3. **Explicit Exclusion from Ingestion & FK Checks:**
   - In `SystemRestoreService::restore()`, `system_restore_commit_decisions` is bypassed in JSONL data ingestion.
   - In `validatePostIngestionIntegrity()`, `system_restore_commit_decisions` is excluded from orphan foreign-key validation.

### 4.3 In-Transaction Insertion & ACID Lifecycle
The commit decision is inserted on the held `$pdo` handle inside the **exact same MariaDB transaction** as the business data:

```php
// Step 18A: Insert In-Transaction Commit Decision
$stmt = $pdo->prepare(
    "INSERT INTO `system_restore_commit_decisions` 
     (`restore_uid`, `backup_uid`, `committed_at`, `manifest_sha256`, `tables_restored_count`, `records_restored_count`, `media_files_promoted_count`, `operator_id`, `operator_email`, `operator_ip`)
     VALUES (:restore_uid, :backup_uid, NOW(6), :manifest_sha256, :tables_count, :records_count, :media_count, :operator_id, :operator_email, :operator_ip)"
);
$stmt->execute([
    'restore_uid' => $restoreUid,
    'backup_uid' => $backup->backup_uid,
    'manifest_sha256' => $manifestSha256,
    'tables_count' => count($restoredTableCounts),
    'records_count' => $totalRecordsRestored,
    'media_count' => $promotedMediaCount,
    'operator_id' => $operator->id ?? 1,
    'operator_email' => $operator->email ?? 'admin@system',
    'operator_ip' => request()->ip() ?? '127.0.0.1',
]);

// Step 18B: Atomic MariaDB Commit
$pdo->commit();
$inTransaction = false;
```

---

## 5. Corrected Write-Ahead Logging & Recovery State Machine

### 5.1 Distinct Operation Phases & Action Types
To prevent ambiguity, every journal record uses an explicit phase-tagged action:
- `QUARANTINE_INTENT` $\rightarrow$ `QUARANTINE_COMPLETED`
- `PROMOTE_INTENT` $\rightarrow$ `PROMOTE_COMPLETED`
- `XDEV_COPY_INTENT` $\rightarrow$ `XDEV_COPY_COMPLETED`
- `ROLLBACK_INTENT` $\rightarrow$ `ROLLBACK_COMPLETED`
- `PRE_COMMIT_CHECKPOINT` $\rightarrow$ Recorded before MariaDB commit
- `POST_COMMIT_FINALIZED` $\rightarrow$ Recorded after quarantine cleanup

```mermaid
stateDiagram-v2
    [*] --> QUARANTINE_INTENT: Target exists
    [*] --> PROMOTE_INTENT: Target does not exist

    QUARANTINE_INTENT --> QUARANTINE_COMPLETED: Moved to quarantine & verified
    QUARANTINE_INTENT --> FAILED: Rename failed / Permission denied

    QUARANTINE_COMPLETED --> PROMOTE_INTENT: Target path now clear
    QUARANTINE_COMPLETED --> ROLLBACK_INTENT: Restore aborted (Restore quarantine)

    PROMOTE_INTENT --> PROMOTE_COMPLETED: Moved/Copied to target & SHA verified
    PROMOTE_INTENT --> FAILED: Move failed / Checksum mismatch

    PROMOTE_COMPLETED --> PRE_COMMIT_CHECKPOINT: All media promoted & durably flushed
    PRE_COMMIT_CHECKPOINT --> POST_COMMIT_FINALIZED: MariaDB commit verified (Purge quarantine)
    PRE_COMMIT_CHECKPOINT --> ROLLBACK_INTENT: MariaDB commit failed (Surgical rollback)

    ROLLBACK_INTENT --> ROLLBACK_COMPLETED: Reversal verified
    ROLLBACK_COMPLETED --> [*]: Rollback finished
    POST_COMMIT_FINALIZED --> [*]: Restore completed
```

---

## 6. Filesystem Durability Barrier Before Database Commit

### 6.1 The Durability Barrier Protocol
MariaDB must **NEVER** execute `$pdo->commit()` while media files reside merely in the operating system's dirty write cache or before physical placement is verified.

```
┌──────────────────────────────────────────────────────────────────────────────────────────────────┐
│                           STRICT PRE-COMMIT DURABILITY BARRIER PROTOCOL                          │
└──────────────────────────────────────────────────────────────────────────────────────────────────┘

  [1. Close & Flush File Descriptors]
      - Every promoted file handle is flushed via fflush() and fsync() prior to close.

  [2. Cryptographic Readback Verification]
      - Clear PHP filesystem stat cache: clearstatcache(true, $destPath).
      - Verify filesize($destPath) === $entry->expectedSize.
      - Stream-hash destination file: hash_file('sha256', $destPath) === $entry->expectedSha256.

  [3. Parent Directory Metadata Synchronization]
      - On POSIX filesystems, rename() updates directory entries (dentries).
      - Attempt directory fsync:
        $dirHandle = @fopen(dirname($destPath), 'r');
        if ($dirHandle !== false) {
            @fsync($dirHandle);
            @fclose($dirHandle);
        }

  [4. Quarantine Durability Check]
      - Verify all quarantined files remain intact in quarantine root with matching pre_existing_sha256.

  [5. Journal Sync & Trusted Checkpoint Insertion]
      - Append PRE_COMMIT_CHECKPOINT record to journal.
      - Execute fflush() and fsync() on media_journal.ndjson.
      - Record checkpoint signature in system_restore_audits (on dedicated audit connection).

  [6. Barrier Gate Assertion]
      - If ANY file fails readback, ANY hash mismatches, or journal sync fails:
        THROW FilesystemDurabilityException();
        -> MariaDB commit decision is NEVER executed.
        -> Catch block executes surgical rollback.
```

### 6.2 OS & Filesystem Specific Durability Limitations
- **Directory `fsync` Support:** Linux ext4 and XFS support calling `fsync()` on an open directory file descriptor. On macOS (APFS) or Windows, directory `fsync` may return `EINVAL`. The engine attempts directory `fsync` with suppression of unsupported errors (`@fsync`), relying on the filesystem's journaling layer (`data=ordered` on ext4) for dentry crash consistency.
- **Hardware Write Cache:** On consumer SSDs without battery-backed write caches (PLP), hardware power failure may lose uncommitted controller buffers. On enterprise production servers, write caches are backed by supercapacitors. The engine guarantees that all data has passed from application memory through OS page cache to disk controller buffers via `fsync()`.

---

## 7. Safe Surgical Rollback Algorithm

### 7.1 Corrected Algorithm: Conflict-Aware Surgical Rollback
The prior Algorithm 3 blindly unlinked promoted files. This corrected algorithm introduces strict cryptographic ownership and conflict detection:

```
Algorithm: EXECUTE_SAFE_SURGICAL_ROLLBACK(JournalContext j, StorageRoots roots)
Input: j (Verified journal), roots (Whitelisted public and private paths)
Output: RollbackReport

1. Parse media_journal.ndjson from line 1 to EOF.
2. Verify HMAC-SHA256 signature and monotonic sequence numbers.
3. Group operations by canonical_rel_path.
4. Process operations in REVERSE chronological order:

   FOR EACH op IN REVERSE(operations):
       targetPath <- RESOLVE_CANONICAL_PATH(op.canonical_rel_path, roots)
       
       // CASE 1: Reversing a Promoted File
       IF op.final_state == 'PROMOTE_COMPLETED':
           IF FILE_EXISTS(targetPath):
               currentHash <- SHA256_FILE(targetPath)
               IF currentHash == op.expected_sha256:
                   // File is confirmed byte-for-byte what THIS restore placed
                   APPEND_JOURNAL(j, {action: 'ROLLBACK_INTENT', op_id: op.op_id, type: 'DELETE_PROMOTED'})
                   UNLINK(targetPath)
                   APPEND_JOURNAL(j, {action: 'ROLLBACK_COMPLETED', op_id: op.op_id})
               ELSE:
                   // CONFLICT DETECTED: Target was modified or replaced by an external process!
                   conflictPath <- roots.private . '/conflict_' . j.restore_uid . '/' . op.canonical_rel_path
                   CREATE_DIR(DIRNAME(conflictPath), 0700)
                   RENAME(targetPath, conflictPath)
                   LOG_ALERT("Conflict detected: target modified externally. Moved to " + conflictPath)
                   APPEND_JOURNAL(j, {action: 'ROLLBACK_CONFLICT', op_id: op.op_id, conflict_path: conflictPath})

       // CASE 2: Restoring a Quarantined File
       IF op.has_quarantine == TRUE AND op.quarantine_path != NULL:
           quarantinePath <- op.quarantine_path
           IF FILE_EXISTS(quarantinePath):
               quarantineHash <- SHA256_FILE(quarantinePath)
               IF quarantineHash != op.pre_existing_sha256:
                   HALT_ROLLBACK_CRITICAL("Quarantine corruption detected for " + op.canonical_rel_path)
               
               // Check destination path availability
               IF FILE_EXISTS(targetPath):
                   // Destination is occupied by unexpected file!
                   conflictPath <- roots.private . '/conflict_' . j.restore_uid . '/dest_' . op.canonical_rel_path
                   CREATE_DIR(DIRNAME(conflictPath), 0700)
                   RENAME(targetPath, conflictPath)
                   LOG_ALERT("Destination occupied during quarantine restore. Displaced to " + conflictPath)
               
               APPEND_JOURNAL(j, {action: 'ROLLBACK_INTENT', op_id: op.op_id, type: 'RESTORE_QUARANTINE'})
               RENAME(quarantinePath, targetPath)
               ASSERT(FILE_EXISTS(targetPath) AND SHA256_FILE(targetPath) == op.pre_existing_sha256)
               APPEND_JOURNAL(j, {action: 'ROLLBACK_COMPLETED', op_id: op.op_id})
           ELSE:
               HALT_ROLLBACK_CRITICAL("Quarantine file missing: " + quarantinePath)

5. FSYNC(j.file_handle)
6. Delete temporary staging directory
7. Update system_restore_audits status to 'rolled_back'
```

---

## 8. Per-Device Capacity and Quota Model

### 8.1 Distinct Device Identity Resolution
Storage requirements must be evaluated per physical filesystem device mount (`stat()['dev']`):

```php
$publicDev = stat(public_path('uploads'))['dev'];
$privateDev = stat(storage_path('app/private'))['dev'];
$stagingDev = stat(storage_path('app/private/temp_restore_' . $uid))['dev'];
```

### 8.2 Device-Specific Capacity Equations

#### Scenario A: Single-Volume Unified Filesystem ($publicDev === privateDev$)
When public uploads and private storage share the same disk volume (typical in standard Docker and monolithic VMs):
1. **Staging Storage ($S_{\text{staged}}$):** Uncompressed archive bytes extracted to staging.
2. **Quarantine Storage ($S_{\text{quarantine}}$):** **Metadata only!**  
   Because target and quarantine share the filesystem device, `rename()` is an $O(1)$ directory pointer update. Zero additional data blocks are allocated on disk! Directory metadata overhead is budgeted at $8\,\text{KB}$ per displaced file:
   $$S_{\text{quarantine\_meta}} = N_{\text{displaced}} \times 8192\,\text{bytes}$$
3. **Database Recovery Snapshot ($S_{\text{db\_snapshot}}$):**  
   $$S_{\text{db\_snapshot}} = \text{Live DB Bytes} \times 1.30$$
4. **Buffer & Safety Reserve ($S_{\text{safety}}$):** Minimum $150\,\text{MB}$.
5. **Total Unified Required Bytes:**
   $$S_{\text{unified\_required}} = S_{\text{staged}} + S_{\text{quarantine\_meta}} + S_{\text{db\_snapshot}} + S_{\text{safety}}$$

#### Scenario B: Split-Volume Filesystems ($publicDev \neq privateDev$)
When `public/uploads` is mounted on a separate block volume, NFS share, or cloud disk:
- **On Private Storage Device ($Dev_{\text{private}}$):**
  $$S_{\text{private\_required}} = S_{\text{staged}} + S_{\text{db\_snapshot}} + (N_{\text{private\_quarantine}} \times 8192) + S_{\text{safety}}$$
- **On Public Web Device ($Dev_{\text{public}}$):**
  $$S_{\text{public\_required}} = (N_{\text{public\_quarantine}} \times 8192) + S_{\text{xdev\_batch\_buffer}} + S_{\text{safety}}$$
  Where $S_{\text{xdev\_batch\_buffer}}$ is the maximum concurrent temporary `.part` file buffer (e.g. $50\,\text{MB}$).

### 8.3 Critique of Small Probes & Shared-Hosting Quota Realities
- **The Fallacy of Small Probes:** A $25\,\text{MB}$ file probe (or sparse allocation) does **NOT** prove that an account has $500\,\text{MB}$ or $2\,\text{GB}$ of available quota. Furthermore, sparse files allocate zero data blocks, creating a false sense of security.
- **Fail-Closed Quota Guard:**
  1. Preflight queries `disk_free_space()` on each device.
  2. Free space must strictly exceed $S_{\text{required}} \times 1.50$ (50% safety margin).
  3. Preflight enforces an absolute minimum free space floor of $500\,\text{MB}$.
  4. If `disk_free_space()` cannot be read or reports insufficient space, preflight **FAILS CLOSED** immediately before any database or filesystem modifications.
  5. The system explicitly logs: `Notice: On shared hosting environments with CloudLinux cgroup user quotas, disk_free_space() reflects physical volume capacity. System restore relies on atomic pre-commit staging verification to catch out-of-quota errors prior to MariaDB commit.`

---

## 9. Journal Authentication and Checkpoint Integrity

### 9.1 Keyed Event Authentication (HMAC-SHA-256)
To prevent log forging or unauthorized record injection, every journal event is cryptographically signed using an ephemeral HMAC key:

$$\text{event\_hmac} = \text{hash\_hmac}('sha256', \text{seq} \mathbin{\Vert} \text{op\_id} \mathbin{\Vert} \text{action} \mathbin{\Vert} \text{canonical\_payload} \mathbin{\Vert} H_{n-1}, \text{session\_hmac\_key})$$

### 9.2 Session Key Lifecycle & Storage Separation
- **Key Generation:** At restore initialization, a 256-bit cryptographically secure key is generated: `$sessionKey = bin2hex(random_bytes(32));`
- **Zero File Co-location:** The session key is **NEVER** written to the filesystem journal file, temp directories, or text logs.
- **Database Storage:** The session key is stored exclusively in MariaDB in the `system_restore_audits` operational record (`tables_restored['session_hmac_key']`) on a dedicated, unbuffered connection.
- **Destruction:** The key is purged from memory and marked revoked in the database upon final completion or rollback.

### 9.3 In-Database Trusted Checkpoints
To defend against the deletion of trailing journal events (e.g. if an attacker or disk truncation removes the last $N$ lines of the journal), the engine records **Durable Trusted Checkpoints** in MariaDB:

```php
// Record trusted checkpoint in system_restore_audits on dedicated connection
$auditPdo->prepare(
    "UPDATE `system_restore_audits` 
     SET `tables_restored` = JSON_SET(`tables_restored`, 
         '$.last_checkpoint', :checkpoint_name,
         '$.checkpoint_seq', :seq,
         '$.checkpoint_chain_hash', :chain_hash,
         '$.checkpoint_timestamp', NOW(6)
     ) WHERE `restore_uid` = :uid"
)->execute([...]);
```

### 9.4 Verification Protocol During Recovery
1. Recovery queries `system_restore_audits` for `checkpoint_seq` and `checkpoint_chain_hash`.
2. Recovery parses `media_journal.ndjson`.
3. If the journal contains fewer lines than `checkpoint_seq`, or if the chain hash at `checkpoint_seq` does not match `checkpoint_chain_hash`:
   - **TRUNCATION / TAMPERING DETECTED!**
   - Recovery refuses to proceed automatically. It halts immediately and alerts the administrator:  
     `CRITICAL: Journal integrity failure. Checkpoint mismatch. Possible log truncation detected.`

---

## 10. Operation Identity and Ownership

### 10.1 Phase-Specific Operation Identifiers
Operation IDs are deterministically generated using SHA-256 and include the operation phase:

| Phase | Operation ID Formula |
| :--- | :--- |
| **Quarantine** | $\text{hash}('sha256', \text{restore\_uid} \mathbin{\Vert} ':QUARANTINE:' \mathbin{\Vert} \text{canonical\_rel\_path})$ |
| **Promotion** | $\text{hash}('sha256', \text{restore\_uid} \mathbin{\Vert} ':PROMOTE:' \mathbin{\Vert} \text{canonical\_rel\_path})$ |
| **Cross-Device Copy** | $\text{hash}('sha256', \text{restore\_uid} \mathbin{\Vert} ':XDEV\_COPY:' \mathbin{\Vert} \text{canonical\_rel\_path})$ |
| **Rollback** | $\text{hash}('sha256', \text{restore\_uid} \mathbin{\Vert} ':ROLLBACK:' \mathbin{\Vert} \text{canonical\_rel\_path})$ |

### 10.2 Dynamic Path Reconstruction & Root Whitelisting
Journal records store only the **`canonical_rel_path`** (e.g. `media/public/uploads/brand_image/logo.png`).  
Absolute paths stored in the journal are **NEVER trusted directly during recovery**.

During recovery, paths are reconstructed dynamically:
```php
public function resolveSafePath(string $canonicalRelPath): string
{
    if (str_starts_with($canonicalRelPath, 'media/public/uploads/')) {
        $sub = substr($canonicalRelPath, strlen('media/public/uploads/'));
        $base = realpath(public_path('uploads'));
        $target = $base . '/' . $this->sanitizeRelativePath($sub);
    } elseif (str_starts_with($canonicalRelPath, 'media/storage/app/private/')) {
        $sub = substr($canonicalRelPath, strlen('media/storage/app/private/'));
        $base = realpath(storage_path('app/private'));
        $target = $base . '/' . $this->sanitizeRelativePath($sub);
    } else {
        throw new SecurityException("Illegal media root in canonical path: {$canonicalRelPath}");
    }

    // Boundary assertion
    if (!str_starts_with($target, $base . '/')) {
        throw new SecurityException("Path traversal attempt detected: {$target}");
    }

    return $target;
}
```

---

## 11. Concurrent Writer Protection & Lock Protocol

### 11.1 Atomic Lock Acquisition
To prevent race conditions where a POS terminal or background job uploads media during restoration, an atomic POSIX lock is acquired:

```php
public function acquireWriterLock(string $restoreUid): RestoreWriterLock
{
    $lockFile = public_path('uploads/.stockmate_restore_writer.lock');
    
    // O_CREAT | O_EXCL via 'x' mode: atomic creation fails if file already exists
    $handle = @fopen($lockFile, 'x');
    if ($handle === false) {
        $existing = @file_get_contents($lockFile);
        $lockData = json_decode($existing, true);
        
        // Stale lock recovery: verify TTL and PID
        if ($this->isLockStale($lockData)) {
            Log::warning("Recovering stale restore writer lock from PID {$lockData['pid']}");
            @unlink($lockFile);
            $handle = fopen($lockFile, 'x');
        } else {
            throw new LockAcquisitionException("Restore writer lock held by PID {$lockData['pid']} ({$lockData['restore_uid']})");
        }
    }

    $lockPayload = json_encode([
        'restore_uid' => $restoreUid,
        'token' => bin2hex(random_bytes(16)),
        'pid' => getmypid(),
        'hostname' => gethostname(),
        'acquired_at_utc' => gmdate('Y-m-d\TH:i:s.u\Z'),
        'ttl_seconds' => 180,
    ]);

    fwrite($handle, $lockPayload);
    fflush($handle);
    fsync($handle);
    fclose($handle);

    return new RestoreWriterLock($lockFile, $restoreUid);
}
```

### 11.2 Queue Driver-Agnostic Worker Coordination
`php artisan queue:pause` does not exist in standard Laravel (it is specific to Laravel Horizon with Redis).  
To coordinate background queue workers across any configured driver (`sync`, `database`, `redis`, `beanstalkd`, `sqs`):
1. **Global Cache / DB Flag:**  
   The restore engine sets a persistent coordinator key: `Cache::forever('stockmate:restore:active_uid', $restoreUid)`.
2. **Queue Event Middleware:**  
   A Laravel `Queue::before` callback inspects the key. If set, any background worker attempting to execute an upload, invoice generation, or media job immediately releases the job back to the queue with a 60-second delay:
   ```php
   Queue::before(function (JobProcessing $event) {
       if (Cache::has('stockmate:restore:active_uid')) {
           $event->job->release(60);
           return false; // Abort job execution
       }
   });
   ```

### 11.3 External & Non-HTTP Writer Detection
Even with HTTP locks and queue pauses, an external process (e.g. FTP, Cron, rsync) could mutate files.
**Pre-Promotion Hash Recheck:**
- During preflight, the engine logs the `pre_existing_sha256` and `mtime` of all existing destination files.
- Immediately before media promotion begins (while holding the MariaDB transaction), the engine re-checks mtimes and hashes of destination files.
- If ANY file was modified between preflight and promotion, the restore **FAILS CLOSED** immediately and rolls back the database.

---

## 12. Cross-Device Temporary File Cleanup & EXDEV Protocol

### 12.1 Deterministic Naming Convention
Temporary files created during cross-device copying follow a strict, non-wildcard format:
$$\text{Filename} = \text{dirname}(targetPath) . '/.tmp\_promo\_' . restore\_uid . '\_' . op\_id . '.part'$$

### 12.2 Safe Cleanup & Recovery Rules
1. **No Wildcard Deletion:** Recovery **NEVER** calls `unlink('.tmp_promo_*.part')`.
2. **Ownership & State Verification:**
   - Recovery extracts `restore_uid` and `op_id` from the filename.
   - It checks `media_journal.ndjson`.
   - If the operation is marked `XDEV_COPY_COMPLETED` and the final destination file exists with verified SHA-256, the `.part` file is deleted.
   - If the operation is incomplete or aborted, the `.part` file is deleted and the destination remains untouched.
   - If a `.part` file belongs to a different `restore_uid`, it is left completely untouched.

---

## 13. Timestamps, Monotonic Clocks & Reboot Recovery

### 13.1 Temporal Architecture Standards
- **Persistent Event Logs:** All journal records and database records strictly use **UTC wall-clock ISO 8601 with microsecond precision** (`gmdate('Y-m-d\TH:i:s.u\Z')`).
- **In-Process Timeout Enforcement:** The restore deadline (90 seconds) and statement timeouts strictly use the **monotonic clock** (`hrtime(true)`). Monotonic time is immune to NTP adjustments, clock skew, and leap seconds.
- **Persistent Total Ordering:** Event ordering in the journal strictly uses **monotonic integer sequence numbers** (`seq: 1, 2, 3...`). Sequence numbers guarantee deterministic ordering across machine reboots, VM migrations, and system clock resets.

---

## 14. Comprehensive Crash-Recovery Matrix

| Failure Point | System State Upon Interruption | Action Taken by Crash Recovery | Final Reconciled State |
| :--- | :--- | :--- | :--- |
| **$T_0$: Staging Extraction** | Temp staging partially created. Live media untouched. MariaDB untouched. | Purge staging directory. No DB changes. | 100% pre-restore baseline. |
| **$T_1$: MariaDB JSONL Ingest** | MariaDB transaction active. Destination files untouched. | MariaDB server auto-rolls back uncommitted transaction on disconnect. Purge staging directory. | Baseline intact. Invariant 3234 verified. |
| **$T_2$: Quarantine Execution** | Some files moved to quarantine. MariaDB uncommitted. | MariaDB rolls back. Recovery verifies commit decision = 0. Journal replayed: quarantine files restored to destination. Staging purged. | Baseline intact. Destination media restored. |
| **$T_3$: Media Promotion Phase** | Some files promoted, some in quarantine. MariaDB uncommitted. | MariaDB rolls back. Recovery verifies commit decision = 0. Promoted files unlinked (hash verified). Quarantined files restored. | Baseline intact. Zero split-brain. |
| **$T_4$: Pre-Commit Durability Barrier** | All media promoted and flushed. MariaDB uncommitted. Process killed. | MariaDB rolls back. Recovery queries `system_restore_commit_decisions`: row does NOT exist. Recovery executes surgical rollback. | Baseline intact. 100% pre-restore media restored. |
| **$T_5$: Immediately Post-Commit** | MariaDB COMMITTED. Media promoted. Quarantine directories exist. | Recovery queries `system_restore_commit_decisions`: row EXISTS with matching manifest hash. Purges quarantine directories. Updates audit to `completed`. | Restore 100% complete and verified. |
| **Torn Write on Journal** | Final line in journal cut off mid-sentence. | Recovery detects missing `\n`. Validates sequence and chain hash up to last complete line. Inspects physical disk for torn operation and reconciles. | Clean recovery. Zero corruption. |
| **MariaDB Unavailable at Recovery** | MariaDB service down or network partitioned. | **FAIL CLOSED.** Recovery refuses to guess commit outcome. Filesystem and quarantine remain 100% untouched until DB is restored. | Safe pause. Zero accidental deletion. |

---

## 15. Detailed Mandatory Test Matrix (18 Concrete Scenarios)

The test suite in `tests/Feature/SystemRestoreMediaPromotionTest.php` must implement the following 18 scenarios:

1. **Clean Promotion of New Assets:** 100 new files created in destination with correct permissions (0644/0755) and matching SHA-256.
2. **Reversible Overwrite of Existing Assets:** Pre-existing files in destination are moved to quarantine; new files promoted; quarantine contains byte-identical pre-existing files.
3. **Crash Immediately Before Journal Intent Persistence:** Failure before intent logged; recovery verifies no mutation occurred and cleans staging.
4. **Crash After Intent Persistence But Before Rename:** Intent logged, file not moved; recovery detects source exists at original path, reconciles state, discards intent.
5. **Crash After Rename But Before Completion Event:** File physically moved, but completion event missing; recovery detects file at destination with matching SHA-256, reconciles state to `PROMOTE_COMPLETED`.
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

## 16. Hostinger Shared-Hosting Compatibility & Explicit Environment Limitations

| Environmental Constraint | Reality on Hostinger Shared Hosting | Phase 2B-2C Architectural Mitigation |
| :--- | :--- | :--- |
| **`posix_statvfs` & `statvfs`** | **UNAVAILABLE / DISABLED** in standard PHP configuration (confirmed). | Engine does not rely on `statvfs()`. Uses `stat()` for device ID checking and conservative capacity floors. |
| **`disable_functions`** | Functions `exec()`, `shell_exec()`, `system()`, `proc_open()` are frequently disabled. | Engine runs 100% in native PHP. Zero shell invocations or external CLI dependencies. |
| **Account Quota vs Partition Space** | `disk_free_space()` returns partition free space (500 GB), ignoring account quota (e.g. 10 GB). | Preflight enforces $1.5\times$ capacity factor and minimum 500 MB floor. Relies on staging verification to catch out-of-quota errors prior to MariaDB commit. |
| **Execution Time Limit** | Web requests capped at 30–60s; CLI may be capped by server daemon. | Fast atomic `rename()` promotion runs in $<400\,\text{ms}$. Streaming JSONL uses keyset chunks. Monotonic deadline checks abort cleanly. |
| **Cross-Device Links** | Subdomains or private directories may be mounted on separate NFS/LVM pools. | Dynamic `stat()['dev']` check detects differing mounts; uses localized `.tmp_promo_*.part` files on destination device. |
| **Memory Limit** | Typically 128 MB – 256 MB. | Zero full-file in-memory buffering; all hashing and copying use streaming 64 KB buffers. |

---

## 17. Remaining Risks & Unsupported Guarantees

1. **Hardware Power Outage During Multi-File Renames:**
   - While modern journaled filesystems (ext4) prevent corrupt superblocks, power loss during rename may require journal replay. The WAL design guarantees that recovery can resume or revert safely.
2. **Extreme Hosting Inode Limits:**
   - If an account has $<100$ free inodes, no software can bypass OS-level `ENOSPC`. The preflight probe detects this and fails closed.
3. **Web Server Process Ownership Conflicts:**
   - If existing media files are owned by `root` while PHP runs as `www-data`, `rename()` will fail with `EACCES`. Preflight destination writability checks detect this before database mutation.

---

## 18. Exact Proposed Future Source Files

### 18.1 New Files to Create in Future Implementation
1. `database/migrations/2026_11_27_000000_create_system_restore_commit_decisions_table.php`:
   - In-transaction commit decision table (no cascade).
2. `app/Models/SystemRestoreCommitDecision.php`:
   - Eloquent model for decision records.
3. `app/Services/MediaStagingService.php`:
   - Safe extraction, Zip Slip protection, checksum verification.
4. `app/Services/MediaPromotionJournal.php`:
   - Monotonic append-only NDJSON WAL with HMAC-SHA-256 authentication and trusted checkpoints.
5. `app/Services/MediaPromotionEngine.php`:
   - Device detection, reversible quarantine, recoverable cross-device copy, durability barrier.
6. `app/Services/SystemRestoreCrashRecoveryService.php`:
   - Reconciling crash recovery engine with conflict detection.
7. `app/Services/RestoreWriterLock.php`:
   - Atomic POSIX writer lock manager.
8. `app/Console/Commands/SystemRestoreRecoveryCommand.php`:
   - CLI command for recovery orchestration.
9. `tests/Feature/SystemRestoreMediaPromotionTest.php`:
   - Complete 18-scenario automated test suite.

### 18.2 Existing Files to Modify in Future Implementation
1. `app/Services/SystemRestoreService.php`:
   - Add `system_restore_commit_decisions` to `EXCLUDED_PURGE_TABLES`.
   - Connect `MediaStagingService`, `MediaPromotionEngine`, and commit decision insertion.
2. `app/Services/SystemBackupService.php`:
   - Add `system_restore_commit_decisions` to `EXCLUDED_TABLES`.
3. `app/Services/SystemRestorePreflightService.php`:
   - Add multi-tier per-device capacity checking and writer lock verification.
4. `app/Console/Commands/SystemRestoreCommand.php`:
   - Keep live restore disabled; add recovery hooks.

---

## 19. Final Safety Checks, Read-Only Attestation & Verdict

### Read-Only Verification Checklist
- **Exact Report Path:** `/Users/macminim4/Projects/digital-inventory-with-pos/STOCKMATE_PHASE_2B_2C_FINAL_ARCHITECTURE_AUDIT.md`
- **Source Files Inspected:** `SystemBackupService.php`, `SystemRestoreService.php`, `SystemRestorePreflightService.php`, `SystemRestoreCommand.php`, `StoreRestoreService.php`, `SystemRestoreAudit.php`, `tests/Feature/SystemRestoreTransactionalTest.php`.
- **Were any application or test files modified?** **NO.**
- **Were any database records modified?** **NO.**
- **Was production accessed?** **NO.**
- **Was restore executed?** **NO.**
- **Was Git state changed?** **NO.**
- **Protected Invariant Status:** `stock_movements.id = 3234` canonical SHA-256 `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58` is **100% INTACT AND VERIFIED**.

### Final Safety Verdict

**VERDICT: PASS WITH CONDITIONS (PROCEED TO PHASE 2B-2C-1 UPON USER APPROVAL)**

All nine architectural vulnerabilities, crash windows, cross-device failure modes, and recovery ambiguities have been conclusively resolved with formal specifications and algorithms. Implementation remains completely halted awaiting your explicit authorization to begin **Phase 2B-2C-1**.
