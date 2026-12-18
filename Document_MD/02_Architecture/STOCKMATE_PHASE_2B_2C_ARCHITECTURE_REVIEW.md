# STOCKMATE — PHASE 2B-2C ARCHITECTURE REVIEW & IMPLEMENTATION PLAN
## Media Promotion Journal & Reversible Rollback Engine

**Target System:** StockMate ERP / Digital Inventory with POS  
**Repository Path:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Review Mode:** Strictly Read-Only Architecture Review & Implementation Plan  
**Review Date:** 2026-11-27  
**Verdict:** **PASS WITH CONDITIONS (PROCEED TO PHASE 2B-2C-1)**

---

## 1. Executive Summary & Review Scope

In accordance with user authorization instructions for **Phase 2B-2C**, this document provides a comprehensive, strictly read-only architecture review, risk analysis, formal component design, and multi-stage implementation plan for the **StockMate Media Promotion Journal & Rollback Engine**.

### 1.1 The Fundamental Challenge: 2-Phase Commit Across DB & POSIX Filesystem
In Phase 2B-2B, the transactional database restoration engine was implemented and audited. In MariaDB/InnoDB, database modifications can be rolled back atomically via standard ACID transaction semantics (`START TRANSACTION` ... `ROLLBACK`).

However, filesystem modifications (media assets in `public/uploads` and `storage/app/private`) are **non-transactional** and cannot be rolled back by the database engine:
1. If media files are overwritten in-place before database commit, and the database transaction subsequently fails (due to a foreign key violation, invariant mismatch, or timeout), the filesystem is left with new media while the database retains old records.
2. If the database transaction commits first, and media promotion subsequently fails (due to disk quota exhaustion, permission errors, or process termination), the database references media that does not exist or is outdated.
3. If an existing media file is overwritten without a preserved copy, rolling back is physically impossible without restoring from an external backup snapshot.

Phase 2B-2C bridges this transactional gap by introducing a **Durable Media Promotion Journal**, a **Reversible Quarantine Engine**, and an **Atomic Two-Phase Coordination Protocol** between MariaDB and the local filesystem.

### 1.2 Read-Only Safety Verification
Before beginning this architectural review, the local environment was verified:
- **Git Branch:** `main` (clean working tree for production code; uncommitted files are prior phase artifacts and test suites).
- **Protected Invariant:** Verified via `SystemRestorePreflightService::validateProtectedInvariant()`:
  - Table: `stock_movements`, ID: `3234`
  - Canonical String: `id=3234|tenant_id=f58e82d5-2dd0-460a-be33-2a6b8cda9ad1|warehouse_id=1|product_id=1369|type=sale|quantity_change=-1.0000|quantity_before=54.0000|quantity_after=53.0000|unit_cost=8.9900|reference_type=App\Models\Sale|reference_id=546|note=NULL|user_id=2|created_at=2026-11-24 16:07:04|updated_at=2026-11-24 16:07:04`
  - SHA-256: `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58` (**MATCH CONFIRMED**).
- **Zero Destructive Actions:** No application code was altered; no restore operations were executed; no production or remote systems were contacted.

---

## 2. Current Architecture & Media Inventory

### 2.1 Existing Media Handling Analysis
Source inspection was conducted across `SystemBackupService.php`, `SystemRestoreService.php`, and `StoreRestoreService.php`.

```
=================================================================================================
Component                  Media Handling Behavior                              Status
=================================================================================================
SystemBackupService.php    Archives 14 persistent upload dirs + private storage. Active / Validated
                           Generates SHA-256 per file in manifest.              
SystemRestoreService.php   Extracts archive to temp directory. Ingests DB.     GAP: Media promotion
                           Sets 'media_files_restored' => 0. Does NOT restore   is completely missing.
                           any media files to public/uploads or storage.
StoreRestoreService.php    Stages media, then copies directly to destination    CRITICAL GAP: No
                           via File::copy() AFTER DB::commit().                 quarantine, no rollback,
                                                                                non-resumable.
=================================================================================================
```

### 2.2 Complete Storage Locations & Disk Layout
Media assets in StockMate are split into two distinct tiers:

#### Tier 1: Public Web Media (`public/uploads/`)
Directly served by Nginx / Apache. Defined by `SystemBackupService::PERSISTENT_UPLOAD_DIRS`:
1. `brand_image/`: Brand logos and icons
2. `feature_image/`: Marketing and promotional banners
3. `freshmart/`: Storefront theme media
4. `main_product/`: Master catalog product imagery
5. `northstar/`: Theme-specific visual assets
6. `partner_img/`: Vendor and partner logos
7. `product_barcode/`: Auto-generated barcode PNG/SVG files (~1,090 files locally)
8. `sales/`: POS receipts, transaction attachments (~740 files locally)
9. `service_icon/`: System service indicators
10. `settings/`: Company logo, favicon, signature stamps
11. `step_image/`: Onboarding walkthrough diagrams
12. `testimonial_image/`: Customer review avatars
13. `user_image/`: Staff and customer profile pictures
14. `why_choose_image/`: Landing page iconography

#### Tier 2: Tenant-Isolated Private Media (`storage/app/private/`)
Protected files access-controlled by Laravel middleware:
- File paths: `storage/app/private/{tenant_uuid}/...`
- Contains: Invoices, tax receipts, signed delivery notes, private accounting exports.
- Excluded during backup: `temp_backup_*`, `temp_tables_*`, `temp_restore*`, `.gitignore`.

### 2.3 Archive Packaging Format
In `SystemBackupService.php` (lines 295–346), media is packed into the unencrypted ZIP archive under two distinct prefixes:
- `media/public/uploads/{dirName}/{subpath}`
- `media/storage/app/private/{subpath}`

The `manifest.json` stores cryptographic metadata:
```json
{
  "total_media_count": 1845,
  "media_counts": {
    "brand_image": 12,
    "product_barcode": 1090,
    "sales": 741,
    "storage_private": 2
  },
  "media_checksums": {
    "media/public/uploads/brand_image/logo.png": "e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855",
    "media/public/uploads/product_barcode/BAR-1001.png": "7450327bdf2215257ff32ee68e14c6cfd0f18889f38ad1f7155445160d129318",
    "media/storage/app/private/f58e82d5/documents/doc1.pdf": "a1b2c3d4..."
  }
}
```

### 2.4 Critical Gaps in Existing Implementation
1. **Zero Media Restoration in SystemRestoreService**: Currently, `SystemRestoreService.php` finishes after JSONL ingestion and simply records `'media_files_restored' => 0`. No media is ever copied to live paths.
2. **Fatal Flaw in StoreRestoreService Pattern**: Lines 621–640 of `StoreRestoreService.php` execute `DB::commit()` first, followed by a raw loop over `File::copy($stagedPath, $destPath)`.
   - If `File::copy()` fails on file 50 of 500 (e.g. disk quota full or permission denied), the database transaction is ALREADY COMMITTED.
   - The database cannot be rolled back.
   - Existing files overwritten prior to the failure are destroyed forever (no quarantine).
   - Subsequent files are never copied.
   - The system is left in a corrupted split-brain state.
3. **No Resumability or Crash State**: If PHP terminates unexpectedly (SIGKILL, segfault, execution timeout), there is no record of which files were copied, which remain in staging, and which pre-existing files were lost.

---

## 3. Media Promotion Journal Architecture

To provide ACID-like atomicity and crash resilience for non-transactional filesystem operations, all media operations must be mediated by a durable, write-ahead **Media Promotion Journal**.

### 3.1 Journal Storage Strategy: Dual Durability
Filesystem journal state cannot be stored solely inside MariaDB because if the MariaDB transaction aborts or rolls back, uncommitted database rows disappear, erasing the journal needed to clean up or rollback filesystem changes.

Therefore, the journal employs a **Dual Durability Model**:
1. **Filesystem Journal File (Authoritative Ground Truth):**  
   `storage/app/private/temp_restore_{restore_uid}/media_journal.json`  
   - Written with atomic sync: written to temp file, flushed with `fflush()` and `fsync()`, then atomically renamed.
   - Survives database rollback, connection loss, and process crashes.
2. **Database Audit Snapshot (Observability & Reporting):**  
   Recorded in `system_restore_audits.tables_restored['media_journal']` via a dedicated, unbuffered PDO connection outside the main restore transaction.

### 3.2 Journal Record Schema
Each media entry in the journal contains:

```typescript
interface MediaJournalEntry {
  id: string;                     // Deterministic hash of target_path (md5/sha1)
  relative_archive_path: string;  // e.g. "media/public/uploads/brand_image/logo.png"
  storage_tier: 'public' | 'private';
  destination_path: string;       // Absolute path: "/var/www/html/public/uploads/brand_image/logo.png"
  staged_path: string;            // Absolute path in staging: "storage/app/private/temp_restore_.../staged/..."
  quarantine_path: string | null; // Absolute path if pre-existing file was backed up: ".../quarantine/..."
  operation: 'CREATE' | 'OVERWRITE';
  expected_sha256: string;        // Expected checksum from backup manifest
  pre_existing_sha256: string|null; // Checksum of destination file before replacement
  file_size_bytes: number;
  status: JournalEntryStatus;
  attempts: number;
  error_message: string | null;
  created_at: string;
  updated_at: string;
}

type JournalEntryStatus = 
  | 'PENDING'               // Entry created from manifest, not yet validated in staging
  | 'STAGED_AND_VERIFIED'   // Extracted, size and SHA-256 match manifest
  | 'QUARANTINED'           // Pre-existing destination file safely moved to quarantine
  | 'PROMOTED'              // Staged file successfully moved to destination
  | 'ROLLED_BACK'           // Reverted: quarantine restored or created file deleted
  | 'FAILED';               // Operation failed
```

### 3.3 Mermaid State-Transition Machine

```mermaid
stateDiagram-v2
    [*] --> PENDING: Manifest Parsed
    PENDING --> STAGED_AND_VERIFIED: Extraction & SHA-256 Check OK
    PENDING --> FAILED: Checksum / Size Mismatch or ZipSlip

    STAGED_AND_VERIFIED --> QUARANTINED: Existing File Moved to Quarantine
    STAGED_AND_VERIFIED --> PROMOTED: File Created (No Existing File)

    QUARANTINED --> PROMOTED: Staged File Promoted to Destination
    QUARANTINED --> ROLLED_BACK: Restore Aborted / DB Rollback (Quarantine Restored)

    PROMOTED --> ROLLED_BACK: Restore Aborted / DB Rollback (File Removed & Quarantine Restored)
    PROMOTED --> [*]: Restore Committed & Quarantine Purged

    ROLLED_BACK --> [*]: Cleanup Finished
    FAILED --> ROLLED_BACK: Trigger Rollback of Preceding Entries
```

---

## 4. Reversible Quarantine Engine

### 4.1 Zero In-Place Overwriting Principle
Under no circumstances may a destination file be overwritten directly.
Before a staged file is moved into `public/uploads/` or `storage/app/private/`:
1. If the destination file already exists:
   - Compute and log its current `pre_existing_sha256`.
   - Calculate relative path within destination root.
   - Replicate directory structure inside `storage/app/private/temp_restore_{restore_uid}/quarantine/`.
   - Move existing file into quarantine (`rename()` or `copy() + unlink()`).
   - Update journal entry: `status = QUARANTINED`, `quarantine_path = <quarantine_file_path>`.
2. If the destination file does not exist:
   - Mark entry as `operation = CREATE`, `quarantine_path = null`.

### 4.2 Quarantine Storage Location & Same-Filesystem Invariant
- **Location:** `storage/app/private/temp_restore_{restore_uid}/quarantine/`
- **Crucial POSIX Requirement:**  
  In Linux and shared hosting (Hostinger), `rename()` is an atomic, \(O(1)\) directory-entry pointer update **ONLY if the source and destination are on the same filesystem/mount point**.  
  If files are moved across different mount points (e.g. `/tmp` to `/home/u123/domains/...`), `rename()` fails with errno 18 (`EXDEV: Invalid cross-device link`).
- **Guarantee:**  
  By placing staging and quarantine strictly within `storage_path('app/private/temp_restore_{uid}')`, both staging, quarantine, and the live destination paths (`storage/app/private` and `public/uploads`) reside on the same project root filesystem.

### 4.3 Disk Space Budgeting & Preflight Guard
Restoration involves three concurrent copies of media:
1. Live destination files (current production assets).
2. Staged archive files (extracted from the backup).
3. Quarantined files (displaced live assets awaiting commit).

**Disk Space Formula:**
\[
\text{Required Free Bytes} = \text{Total Backup Media Bytes} \times 2.2 + 50\,\text{MB Buffer}
\]
The preflight service must execute `disk_free_space(storage_path())` and verify that available disk space strictly exceeds this threshold. If insufficient space is detected, the restore **fails closed** before modifying any database tables or moving any files.

### 4.4 Quarantine Lifecycle & Cleanup
```
┌────────────────────────────────────────────────────────────────────────┐
│                        Quarantine Lifecycle                            │
└────────────────────────────────────────────────────────────────────────┘
  1. Initialization: Directory created with 0750 permissions.
  2. Population: Destination files moved here before promotion.
  3A. Success Path:
      - DB transaction commits.
      - Post-restore invariant assertions pass.
      - Quarantine directory is recursively purged (`File::deleteDirectory`).
  3B. Failure Path:
      - Triggered by DB rollback, timeout, or promotion failure.
      - Journal processed in reverse.
      - Quarantined files moved back to original destination paths.
      - Promoted 'CREATE' files deleted from destination.
      - Quarantine directory purged.
```

---

## 5. Two-Phase Commit Coordination (Database + Media)

### 5.1 Analysis of Coordination Sequences

| Option | Sequence | Failure at Final Step | Recovery Feasibility | Evaluation |
| :--- | :--- | :--- | :--- | :--- |
| **Option A** | 1. Promote media<br>2. Commit DB | DB commit fails (lock timeout, invariant mismatch) | Must rollback media via quarantine. If rollback works, OK. If rollback fails, split-brain. | High risk to filesystem. |
| **Option B** | 1. Commit DB<br>2. Promote media | Media promotion fails (disk full, permission denied) | **IMPOSSIBLE TO ROLLBACK DB.** InnoDB commit is permanent. DB references missing files. | **FATAL RECOVERY GAP.** Unacceptable. |
| **Option C** | 1. Ingest DB<br>2. Validate DB<br>3. Quarantine existing<br>4. Fast-promote media<br>5. Assert invariant<br>6. Commit DB | DB commit fails | Catch block replays journal in reverse to restore quarantine and delete promoted files, then rolls back DB. | **SAFEST FOR PRODUCTION.** |

### 5.2 Recommended Architecture: Option C (Pre-Commit Staged Fast Promotion with Synchronized Rollback)

To eliminate the catastrophic unrecoverable state of Option B (committed DB with failed media), Option C is selected and hardened:

```mermaid
sequenceDiagram
    autonumber
    actor CLI as Restore Command / Operator
    participant SRS as SystemRestoreService
    participant MPE as MediaPromotionEngine
    participant PDO as Dedicated MariaDB PDO
    participant FS as Local Filesystem

    Note over CLI, FS: Phase 1: Preflight & Staging (Non-destructive)
    SRS->>MPE: Stage & verify all media from archive
    MPE->>FS: Extract media to storage/app/private/temp_restore/staged
    MPE->>MPE: Verify SHA-256 for 100% of staged files
    MPE->>MPE: Initialize durable media_journal.json

    Note over CLI, FS: Phase 2: Database Purge & Ingest (InnoDB Transaction)
    SRS->>PDO: START TRANSACTION
    SRS->>PDO: Ingest JSONL tables (excluding row 3234)
    SRS->>PDO: Validate FK constraints & Invariant 3234

    Note over CLI, FS: Phase 3: Coordinated Media Promotion
    SRS->>MPE: Execute Promotion (holding DB transaction)
    MPE->>FS: Move pre-existing files to quarantine (Record in Journal)
    MPE->>FS: Move staged files to destination (Record in Journal)
    MPE->>FS: Verify promoted file integrity & permissions (0644/0755)

    alt Media Promotion Succeeded
        SRS->>PDO: Final Protected Invariant 3234 Assertion
        SRS->>PDO: COMMIT Transaction
        SRS->>MPE: Commit Journal & Purge Quarantine
        MPE->>FS: Delete quarantine & temp staging
        SRS-->>CLI: Restore Completed Successfully
    else Media Promotion Failed OR Timeout
        Note over SRS, FS: Coordinated Rollback Triggered
        SRS->>MPE: Abort & Rollback Filesystem
        MPE->>FS: Replay journal in reverse: Restore quarantine, delete created
        SRS->>PDO: ROLLBACK Transaction
        SRS-->>CLI: Restore Failed & Rolled Back Cleanly
    end
```

### 5.3 Speed Bounds for Media Promotion Holding Transaction
A potential concern with holding the database transaction while promoting media is lock contention and transaction timeout (`innodb_lock_wait_timeout`).

**Empirical Speed Benchmark Analysis:**
- In the StockMate repository, there are ~1,850 media files (mostly barcode PNGs and product images).
- In POSIX filesystems (ext4 on Linux / APFS on macOS), `rename()` is a directory entry mutation taking \(\approx 0.05\,\text{ms}\) per file.
- Total time to rename 1,850 files: \(\approx 90\text{--}150\,\text{ms}\).
- Even with per-file SHA-256 verification of newly placed files, streaming SHA-256 at 300 MB/s for 50 MB of images takes \(< 200\,\text{ms}\).
- Total media promotion phase duration: **\(< 400\,\text{ms}\)**.
- This is well within the 30-second statement timeout and 90-second overall restore deadline.

---

## 6. Crash Recovery & Resumability

### 6.1 Crash State Matrix (SIGKILL, Power Loss, Timeout)

| Interruption Point | System State Upon Interruption | Ground Truth State | Recovery Action on Subsequent Execution |
| :--- | :--- | :--- | :--- |
| **T0: Extraction & Staging** | Staging directory partially created. DB untouched. Live media untouched. | No audit record or audit `status = started`. Journal `PENDING`. | Purge `temp_restore_{uid}`. No DB or live filesystem changes needed. |
| **T1: DB Ingestion** | DB transaction open. MySQL will abort on disconnect. Live media untouched. | InnoDB rolls back on disconnect. Live DB untouched. | Purge `temp_restore_{uid}`. Live database and media remain 100% intact. |
| **T2: Quarantine in Progress** | Some destination files moved to quarantine. DB uncommitted. | DB rolled back by MySQL on disconnect. Filesystem partially quarantined. | Read `media_journal.json`. Find entries with status `QUARANTINED`. Move quarantined files back to destination. Purge staging. |
| **T3: Promotion in Progress** | Some files promoted, some in quarantine. DB uncommitted. | DB rolled back by MySQL on disconnect. Filesystem in mixed state. | Read `media_journal.json`. Find `PROMOTED` entries: remove from destination. Find `QUARANTINED` entries: move back to destination. Purge staging. |
| **T4: Between Promotion & DB Commit** | All media promoted. DB uncommitted. | DB rolled back by MySQL on disconnect. Filesystem has new media. | Read `media_journal.json`. Roll back all promoted files, restore all quarantined files. System restored to pre-restore baseline. |
| **T5: After DB Commit, before Cleanup** | DB is committed! Media is promoted! Quarantine directory still exists. | DB is committed. System restore is logically complete. | Read `media_journal.json`. Verify DB is committed. Complete the cleanup: delete quarantine directory and temp files. Set audit `status = completed`. |

### 6.2 Idempotency & Resumability
- If a restore is aborted and rolled back, the recovery engine guarantees that the destination filesystem matches the exact byte-for-byte state before the restore started.
- Re-running the restore from scratch is completely safe and deterministic.
- Promotion operations check destination existence and SHA-256: if an entry is already marked `PROMOTED` and its destination SHA-256 matches the manifest, it is safely skipped on resume.

---

## 7. Security, Permissions & Path Traversal Protections

### 7.1 Zip Slip & Path Traversal Mitigation
A malicious backup archive could contain filenames crafted with path traversal sequences (e.g. `media/public/uploads/../../../../etc/shadow` or `../../../app/Http/Controllers/Backdoor.php`).

**Strict 4-Point Path Boundary Verification:**
```php
public function sanitizeAndValidatePath(string $archiveEntryPath, string $targetBaseDir): string
{
    // 1. Reject null bytes and illegal control characters
    if (str_contains($archiveEntryPath, "\0") || str_contains($archiveEntryPath, "\r")) {
        throw new SecurityException("Malformed media archive entry path.");
    }

    // 2. Normalize separators and strip leading slashes
    $cleanRel = ltrim(str_replace('\\', '/', $archiveEntryPath), '/');

    // 3. Reject directory traversal tokens
    $segments = explode('/', $cleanRel);
    if (in_array('..', $segments, true) || in_array('.', $segments, true)) {
        throw new SecurityException("Path traversal attempt detected in media archive entry: {$archiveEntryPath}");
    }

    // 4. Resolve destination and enforce base directory boundary
    $realBase = realpath($targetBaseDir);
    if ($realBase === false) {
        throw new RuntimeException("Target base directory does not exist: {$targetBaseDir}");
    }

    $destPath = $realBase . '/' . $cleanRel;
    // Canonicalize prospective path
    $normalizedDest = FileHelper::normalizePath($destPath);

    if (!str_starts_with($normalizedDest, $realBase . '/')) {
        throw new SecurityException("Destination path escape detected outside boundary: {$normalizedDest}");
    }

    return $normalizedDest;
}
```

### 7.2 Symlink & Hardlink Rejection
- During extraction and promotion, every file is inspected with `is_link()`.
- If any archive entry is a symbolic link, hard link, or FIFO socket, extraction is aborted immediately.
- If any destination directory or parent directory is a symbolic link, promotion is aborted immediately.

### 7.3 Tenant Boundary Protection
- Media under `media/storage/app/private/{tenant_id}/` must strictly resolve to `storage_path("app/private/{tenant_id}/...")`.
- Promotion cannot write private tenant media into `public/uploads/`, preventing cross-tenant data exposure.

### 7.4 Hostinger Shared-Hosting Permissions & POSIX Compliance
On shared hosting environments (Hostinger / cPanel):
- Web server process (`www-data`, `nobody`, or PHP-FPM user) must have read/write access.
- Restored directories must be set to `0755` (`drwxr-xr-x`).
- Restored files must be set to `0644` (`-rw-r--r--`).
- Private directories under `storage/app/private/` must be set to `0750` (`drwxr-x---`).
- The promotion engine must explicitly invoke `chmod()` after file creation/move to prevent umask pollution.

---

## 8. Hostinger Shared-Hosting Compatibility

| Constraint | Hostinger Environment Reality | Phase 2B-2C Architectural Mitigation |
| :--- | :--- | :--- |
| **Max Execution Time** | CLI default may be overridden; web requests capped at 30–60s. | Streaming extraction; monotonic deadline checks; chunked batch hashing. |
| **Inode Quota** | Shared hosting accounts have strict inode limits (typically 250,000–500,000). | Quarantine is cleaned immediately upon commit; temporary files pruned in `finally`. |
| **Cross-Device Rename** | `/tmp` is frequently a separate `tmpfs` RAM disk; `rename()` throws `EXDEV`. | Staging and quarantine are kept strictly inside `storage/app/private/` (same mount). |
| **Memory Limit** | Typically 128 MB – 256 MB in `php.ini`. | Media is never buffered in PHP memory; files are streamed in 64 KB buffers via streams. |

---

## 9. Implementation Plan & Work Breakdown

To ensure zero disruption and strict code quality, Phase 2B-2C is broken down into four sequential, reviewable sub-phases:

```
┌────────────────────────────────────────────────────────────────────────┐
│                   Phase 2B-2C Execution Roadmap                        │
└────────────────────────────────────────────────────────────────────────┘

  [Phase 2B-2C-1]  Media Staging & Integrity Verification Service
                   - Safe ZIP extraction with Zip Slip defense
                   - Per-file SHA-256 verification against manifest
                   - Path sanitation & symlink rejection
                   - 6 isolated unit tests
                   - GATE 1: User Approval

  [Phase 2B-2C-2]  Media Promotion Journal & Reversible Quarantine Engine
                   - Durable JSON Journal on disk with fsync
                   - Reversible quarantine movement
                   - Same-filesystem atomic rename with EXDEV fallback
                   - POSIX permission enforcement (0755/0644)
                   - 8 isolated unit tests
                   - GATE 2: User Approval

  [Phase 2B-2C-3]  SystemRestoreService Orchestration & Two-Phase Rollback
                   - Integration into transactional restore lifecycle
                   - Pre-commit fast promotion holding dedicated transaction
                   - Synchronized rollback handler in catch block
                   - Integration test with isolated test database
                   - GATE 3: User Approval

  [Phase 2B-2C-4]  Crash Recovery Engine & Artisan CLI Hardening
                   - Detection of orphaned/interrupted restores
                   - CLI command `php artisan system:restore-recovery`
                   - Full failure-injection test suite (15 scenarios)
                   - FINAL CLOSURE & VERIFICATION REPORT
```

---

## 10. File Modification & Creation Inventory

### 10.1 New Classes to Create in Implementation
1. `app/Services/MediaStagingService.php`:
   - Extracts media files from decrypted ZIP archive to private staging directory.
   - Validates Zip Slip, symlinks, directory traversal, and tenant boundaries.
   - Verifies SHA-256 checksums against `manifest.json`.
2. `app/Services/MediaPromotionJournal.php`:
   - Manages journal entries on disk (`media_journal.json`) and coordinates with `system_restore_audits`.
   - Transitions entry states (`PENDING` -> `STAGED` -> `QUARANTINED` -> `PROMOTED` / `ROLLED_BACK`).
3. `app/Services/MediaPromotionEngine.php`:
   - Executes reversible quarantine and atomic media promotion.
   - Enforces POSIX permissions and validates destination integrity.
   - Executes reverse replay during rollback.
4. `app/Services/SystemRestoreCrashRecoveryService.php`:
   - Inspects disk and database for incomplete/aborted restore operations.
   - Automatically reclaims quarantine, rolls back interrupted promotions, and cleans temporary artifacts.
5. `app/Console/Commands/SystemRestoreRecoveryCommand.php`:
   - CLI operator command: `php artisan system:restore --recover` or `php artisan system:restore-recovery`.

### 10.2 Existing Classes to Modify
1. `app/Services/SystemRestoreService.php`:
   - Inject `MediaStagingService` and `MediaPromotionEngine`.
   - Connect staging before DB transaction.
   - Connect pre-commit promotion inside the dedicated transaction.
   - Add media rollback execution to the `catch` block alongside `$pdo->rollBack()`.
   - Update audit record with accurate `media_files_restored`.
2. `app/Services/SystemRestorePreflightService.php`:
   - Add media preflight checks: available disk space formula validation, destination write permissions check, and upload directory accessibility.
3. `app/Console/Commands/SystemRestoreCommand.php`:
   - Add media progress reporting to CLI output.
   - Add crash recovery flags.

### 10.3 Test Classes to Create
1. `tests/Feature/MediaStagingServiceTest.php`:
   - Zip Slip injection, symlink rejection, checksum mismatch failure.
2. `tests/Feature/MediaPromotionJournalTest.php`:
   - Journal durability, state transitions, reverse replay ordering.
3. `tests/Feature/SystemRestoreMediaPromotionTest.php`:
   - Full 15-scenario end-to-end integration test suite.

---

## 11. Mandatory Test Design (15 Scenarios)

The implementation must be validated by an exhaustive automated test suite in `tests/Feature/SystemRestoreMediaPromotionTest.php`:

1. **Clean Promotion of New Assets:** 100 new files created in destination with correct permissions (0644/0755) and matching SHA-256.
2. **Reversible Overwrite of Existing Assets:** Pre-existing files in destination are moved to quarantine; new files are promoted; quarantine contains byte-identical pre-existing files.
3. **Rollback on Checksum Mismatch in Staging:** Tampered file in staging fails closed before touching destination or database.
4. **Rollback on DB Failure Post-Promotion:** Simulated DB exception (e.g. FK failure) after media promotion successfully rolls back both DB and filesystem (quarantine restored, created files deleted).
5. **Rollback on Invariant 3234 Mutation:** Intentional modification of row 3234 triggers rollback of all media changes.
6. **Zip Slip Attack Injection:** Archive containing `../../uploads/evil.php` is rejected with `SecurityException`; no file written.
7. **Symlink Destination Attack:** Destination path configured as a symlink to `/etc` is rejected; restore fails closed.
8. **Tenant Isolation Verification:** Private media for Tenant A cannot be restored to Tenant B's directory or public uploads.
9. **Disk Space Preflight Failure:** Simulated low disk space triggers clean abort during preflight before any modifications.
10. **Destination Permission Failure:** Read-only destination directory aborts restore cleanly and triggers rollback.
11. **Crash Simulation at T2 (Quarantine):** Recovery command successfully restores quarantined files to live paths.
12. **Crash Simulation at T3 (Promotion):** Recovery command removes promoted files and restores quarantined files.
13. **Crash Simulation at T5 (Post-Commit):** Recovery command detects committed DB, cleans quarantine, and marks restore completed.
14. **Cross-Device EXDEV Handling:** Verification that `rename()` gracefully falls back to `copy() + unlink()` if cross-device link occurs.
15. **Protected Invariant Untouched:** Absolute verification that `stock_movements.id = 3234` retains canonical hash `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`.

---

## 12. Residual Risks & Technical Limitations

While the Phase 2B-2C architecture provides maximum safety within the capabilities of Linux/POSIX and MariaDB, the following edge cases cannot be completely eliminated by software alone:

1. **Hardware Power Loss During POSIX Inode Metadata Updates:**
   - If physical server power cuts during a `rename()` call, modern ext4 journaled filesystems protect against filesystem corruption, but an individual directory entry may require fsck.
   - *Mitigation:* `fsync()` on parent directories and write-ahead journal ensures recovery can identify the state.
2. **Concurrent User Uploads During Active Restore:**
   - If a POS user uploads a receipt image at the exact millisecond media is being restored, race conditions could occur.
   - *Mitigation:* System restore must run with application maintenance mode active (`php artisan down` / `SystemRestorePreflightService::checkMaintenanceMode()`).
3. **Hosting Account Inode Hard Limits:**
   - If the shared hosting account has 10 free inodes and the backup contains 500 files, the OS will reject file creation with `ENOSPC`.
   - *Mitigation:* Preflight quota check and fail-closed behavior before database changes.

---

## 13. Safety Review Verdict & Next Step Recommendations

### Verdict: PASS WITH CONDITIONS (PROCEED TO PHASE 2B-2C-1)

The architectural review confirms that the media promotion problem is fully solvable with a **Durable Write-Ahead Journal**, **Reversible Quarantine**, and **Pre-Commit Coordinated Rollback**.

### Next Step Instructions for User Approval
1. The architecture review document `STOCKMATE_PHASE_2B_2C_ARCHITECTURE_REVIEW.md` is complete and saved.
2. Await explicit user authorization before writing any production code.
3. Recommend proceeding to **Phase 2B-2C-1: Media Staging & Integrity Verification Service**.
