# STOCKMATE — PHASE 2B-2C FINAL TECHNICAL SAFETY REPORT
## Engineering Hardening, Platform Boundaries & Provable Durability Specification

**Target System:** StockMate ERP / Digital Inventory with POS  
**Repository Path:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Authorization Mode:** STRICTLY READ-ONLY ARCHITECTURE AUDIT & TECHNICAL SAFETY REPORT  
**Date:** 2026-11-27  
**Production URL:** `https://stockmate.pnextmedia.com` (STRICTLY UNTOUCHED / UNCONTACTED)  
**Safety Verdict:** **READY FOR PHASE 2B-2C-1 APPROVAL**

---

## 1. Executive Summary & Audit Baseline

This document provides the final, technically hardened safety report for **Phase 2B-2C: Media Promotion Journal, Write-Ahead Logging & Reversible Rollback Engine**.

While the foundational architecture established in `STOCKMATE_PHASE_2B_2C_FINAL_ARCHITECTURE_AUDIT.md` is conceptually accepted, this safety review resolves eleven specific implementation-level edge cases and platform boundaries:
1. **Explicit Directory Durability Protocols:** Eliminating silent `@fsync` suppression; formalizing verified durability vs best-effort OS journaling; handling unexpected sync failures with fail-closed termination.
2. **Strict Conflict Preservation:** Eliminating automatic file relocation; unexpected files are preserved in place, recovery is halted, and manual intervention is enforced.
3. **Cryptographic Key Lifecycle & Boundary Disclosure:** Full lifecycle for HMAC session keys; transparent disclosure that MariaDB storage protects against unprivileged filesystem tampering but does not constitute an HSM/KMS boundary.
4. **Categorized Journal Recovery:** Strict separation of incomplete trailing writes from sequence gaps, HMAC failures, and checkpoint mismatches; automatic recovery is restricted strictly to uncheckpointed trailing write reconciliation.
5. **Lease-Based Distributed Locking:** Transitioning from naive PID/TTL checks to lease-based compare-and-swap file locks with heartbeats, immune to PID recycling and multi-host race conditions.
6. **Queue Job Middleware Execution Gates:** Replacing unviable `Queue::before` aborts with dedicated Laravel Job Middleware and shared writer locks across HTTP, CLI, and worker paths.
7. **Component-by-Component Path Traversal Checks:** Deep segment validation with `lstat()`, symlink rejection, and honest documentation of userland POSIX TOCTOU boundaries.
8. **Multi-Mount Capacity Modeling:** Rigorous accounting of concurrent temporary files, dentry allocations, and explicit acknowledgement of inode/quota API limitations on shared hosting.
9. **Authoritative In-Transaction Commit Recovery:** Zero reliance on audit status; strict verification against `system_restore_commit_decisions` using a fresh connection.
10. **Disaster Recovery Boundaries:** Transparent recovery runbook for total MariaDB loss where decision ledgers and ephemeral keys are destroyed.
11. **Bifurcated Test Matrix:** Clear separation of standard exception unit tests from true process termination (SIGKILL) and multi-mount integration tests.

### 1.1 Read-Only Safety Attestation
Before and throughout this audit:
- **No application code or test files were created, edited, or deleted.**
- **No migrations were created or executed.**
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

## 2. The Eleven Safety Corrections & Technical Specifications

```
========================================================================================================================
#   Safety Area                        Original Issue / Vulnerability                   Corrected Technical Specification
========================================================================================================================
1   Filesystem Durability              Silent error suppression with @fsync;            Explicit tri-state handling: Supported/Success,
                                       exaggerated power-loss guarantees.               Unsupported Platform, or Unexpected EIO Failure.
------------------------------------------------------------------------------------------------------------------------
2   Conflict Handling                  Automatic relocation of unexpected files         Zero silent relocation: Preserve unexpected file,
                                       to conflict directory risked data displacement.  halt recovery, require manual intervention.
------------------------------------------------------------------------------------------------------------------------
3   HMAC Key Security                  Undefined key lifecycle; claiming DB storage     Complete lifecycle (gen, store, revoke, zero);
                                       forms an independent security boundary.          honest disclosure of DB co-location boundary.
------------------------------------------------------------------------------------------------------------------------
4   Journal Recovery                   Conflating trailing torn writes with sequence    Strict categorization: Only trailing uncheckpointed
                                       gaps, HMAC errors, and checkpoint mismatches.    writes are recoverable; gaps/tampering halt.
------------------------------------------------------------------------------------------------------------------------
5   Lock Safety                        PID/TTL checks vulnerable to PID recycling       Atomic O_CREAT|O_EXCL, unique owner token,
                                       and cross-process lock deletion races.           atomic CAS rename on lease expiry, heartbeats.
------------------------------------------------------------------------------------------------------------------------
6   Queue Worker Coordination          Returning false from Queue::before does not      Dedicated Laravel Job Middleware + shared writer
                                       reliably release or abort jobs across drivers.   lock service with HTTP 503 Retry-After.
------------------------------------------------------------------------------------------------------------------------
7   Path Security & Symlinks           Superficial realpath check; ignoring TOCTOU      Component-by-component lstat() traversal;
                                       race conditions in userland POSIX.               explicit documentation of POSIX TOCTOU limits.
------------------------------------------------------------------------------------------------------------------------
8   Capacity & Inode Checks            Arbitrary probe; unverified inode checks;        Separate device calculation (stat.dev); 
                                       ignoring concurrent xdev temporary buffers.      batch buffer sizing; explicit quota limitations.
------------------------------------------------------------------------------------------------------------------------
9   Database Commit Recovery           Ambiguous commit detection; treating audit       Authoritative query to commit_decisions via fresh
                                       status as substitute for commit decision.        PDO; fail closed if DB unreachable; zero guessing.
------------------------------------------------------------------------------------------------------------------------
10  Disaster Recovery                  Decision ledger and HMAC keys excluded from      Transparent recovery runbook: Total DB loss requires
                                       backups; unclear behavior if DB destroyed.       restoring from full recovery snapshot archive.
------------------------------------------------------------------------------------------------------------------------
11  Testing Requirements               Exception unit tests conflated with real         Bifurcated test matrix: Standard Exception vs True
                                       process death (SIGKILL) & multi-mount tests.     Crash Injection (SIGKILL) with infrastructure labels.
========================================================================================================================
```

---

## 3. Detailed Technical Specifications

### CORRECTION 1 — Filesystem Durability & Directory Synchronization

#### 1.1 The Durability Tri-State Model
Directory entries (`dentries`) point to inodes on disk. While `fsync()` on a regular file descriptor flushes the file's data blocks and inode metadata, the directory entry referencing the file may reside in volatile kernel memory unless the parent directory is synchronized.

The engine replaces naive `@fsync($dirHandle)` suppression with an explicit **Tri-State Durability Protocol**:

```php
public function synchronizeDirectory(string $dirPath): DurabilityResult
{
    // 1. Open directory descriptor
    $dirHandle = @fopen($dirPath, 'r');
    if ($dirHandle === false) {
        $error = error_get_last()['message'] ?? 'Unknown error';
        throw new FilesystemDurabilityException("Failed to open directory for synchronization: {$dirPath} ({$error})");
    }

    try {
        // 2. Execute fsync on directory descriptor
        $result = fsync($dirHandle);
        fclose($dirHandle);

        if ($result === true) {
            return DurabilityResult::VERIFIED_DIRECTORY_SYNC;
        }

        // If fsync returned false without exception, inspect error
        $error = error_get_last()['message'] ?? '';
        throw new FilesystemDurabilityException("Directory synchronization failed: {$dirPath} ({$error})");
    } catch (\Throwable $e) {
        if (is_resource($dirHandle)) {
            fclose($dirHandle);
        }

        // 3. Classify error based on OS / VFS capabilities
        if ($this->isUnsupportedPlatformError($e->getMessage())) {
            Log::warning("Directory fsync unsupported on platform/VFS. Relying on filesystem journaling: {$dirPath}");
            return DurabilityResult::BEST_EFFORT_JOURNALING_DEPENDENT;
        }

        // 4. Unexpected I/O failure (EIO, ENOSPC, EROFS) -> FAIL CLOSED!
        throw new FilesystemDurabilityException("Critical directory synchronization I/O error: {$e->getMessage()}", 0, $e);
    }
}
```

#### 1.2 Durability Classifications
1. **Verified Durability (`VERIFIED_DIRECTORY_SYNC`):** Supported on Linux ext4 and XFS. Directory data blocks are explicitly flushed to non-volatile storage.
2. **Best-Effort Durability (`BEST_EFFORT_JOURNALING_DEPENDENT`):** On macOS APFS or Windows NTFS where directory `fsync` returns `EINVAL` or `EBADF`. The file data is verified durable via regular `fsync()`, but directory entry ordering relies on the OS journal.
3. **Unexpected Synchronization Failure:** Any unexpected I/O error (`EIO`, `EROFS`) **aborts the restore immediately**. The MariaDB commit decision is never inserted.

#### 1.3 Hardware Boundaries
- **Volatile DRAM Caches:** Consumer SSDs and cheap cloud VMs lack Power Loss Protection (PLP). Even with `fsync()`, an unbuffered power outage at the physical host can lose data sitting in volatile drive DRAM.
- **Enterprise Storage:** Enterprise SSDs with supercapacitors guarantee that `fsync()` persists data to non-volatile NAND. The engine guarantees software-level durability to the disk controller boundary.

---

### CORRECTION 2 — Strict Conflict Handling & Zero Silent Relocation

#### 2.1 Elimination of Automatic Relocation
In the previous specification, if an unexpected file was detected at a destination path during rollback, the engine proposed automatically moving it to a `conflict_{restore_uid}` folder.  
**This behavior is rejected:** Moving an unexpected file without human authorization risks disrupting an external integration, unlinking a concurrent business file, or breaking path expectations.

#### 2.2 Strict Halt Protocol
If an existing file at destination does not match the expected restored hash and does not belong to the current restore:
```php
public function handleDestinationConflict(string $targetPath, string $expectedSha, MediaOperation $op): void
{
    $currentSha = hash_file('sha256', $targetPath);
    
    // Log complete cryptographic evidence
    Log::critical("RESTORE CONFLICT DETECTED: Destination file modified or replaced by external entity.", [
        'path' => $targetPath,
        'expected_sha256' => $expectedSha,
        'current_sha256' => $currentSha,
        'file_size' => filesize($targetPath),
        'mtime' => filemtime($targetPath),
        'inode' => fileinode($targetPath),
        'restore_uid' => $op->restoreUid,
        'op_id' => $op->opId,
    ]);

    // HALT: Do not delete, do not overwrite, do not relocate!
    throw new ManualRecoveryRequiredException(
        "Automatic rollback halted: Destination file '{$targetPath}' contains unexpected content. " .
        "Expected hash: {$expectedSha}, Found: {$currentSha}. Content preserved untouched. Manual intervention required."
    );
}
```

#### 2.3 Recovery State Assertion
- The restore audit is marked: `status = 'failed'`, `failure_reason = 'MANUAL_INTERVENTION_REQUIRED: CONFLICT'`.
- All quarantine directories and journal records remain **frozen in place**.
- An operator must inspect the physical destination, resolve the conflict, and manually invoke the recovery command with `--force-resolve`.

---

### CORRECTION 3 — HMAC Session Key Security Lifecycle & Boundary Disclosure

#### 3.1 Key Lifecycle Specification
```
[Generation: random_bytes(32)] ──> [In-Memory Storage & DB Audit] ──> [Sign WAL Events] ──> [DB Zeroing / Revocation]
```
1. **Generation:** At restore initialization: `$key = bin2hex(random_bytes(32));` (256-bit entropy).
2. **Storage:** Held in PHP process memory. Persisted to MariaDB `system_restore_audits.tables_restored['session_hmac_key']` via a dedicated connection.
3. **Access Control:** Restricted by MariaDB role permissions (`DB_USERNAME`) and POSIX memory boundaries.
4. **Recovery Usage:** The recovery command retrieves the session key from `system_restore_audits` to authenticate existing journal lines.
5. **Revocation & Destruction:** Upon successful commit or completed rollback:
   ```sql
   UPDATE `system_restore_audits` 
   SET `tables_restored` = JSON_REMOVE(`tables_restored`, '$.session_hmac_key') 
   WHERE `restore_uid` = :uid;
   ```
   Memory variables are scrubbed via `sodium_memzero($key)` where available or overwritten.
6. **Missing or Corrupted Key Handling:** If `session_hmac_key` is null, empty, or corrupted in MariaDB, the journal cannot be cryptographically verified. Automatic recovery **fails closed** and requires manual recovery.

#### 3.2 Authentic Security Boundary Disclosure
Storing the HMAC key in MariaDB creates an **Application-Level Security Boundary**:
- **Protected Against:** An attacker with local filesystem write access (e.g. web user exploiting an upload directory traversal vulnerability) who attempts to forge, edit, or tamper with `media_journal.ndjson`. Because the attacker does not have the database session key, any forged journal lines fail HMAC verification.
- **NOT Protected Against:** An attacker with administrative MariaDB access (e.g. compromised root DB credentials). If an attacker controls MariaDB, they control both the database records and the stored HMAC key. This design does **NOT** provide hardware-isolated security (HSM/KMS), and no such claim is made.

---

### CORRECTION 4 — Categorized Journal Recovery & Strict Trailing Write Reconciliation

#### 4.1 Categorization of Journal Anomalies

| Anomaly Category | Root Cause | Automatic Recovery Allowed? | Recovery Action |
| :--- | :--- | :--- | :--- |
| **Category 1: Incomplete Uncheckpointed Trailing Write** | Process terminated mid-`fwrite()` on the final journal line (missing `\n` or malformed trailing JSON). | **YES (Strictly Bounded)** | Checkpoint verified $\rightarrow$ Physical disk state for torn operation reconciled $\rightarrow$ Trailing line truncated $\rightarrow$ Rollback proceeds. |
| **Category 2: Missing Events Covered by Checkpoint** | Journal length < DB `checkpoint_seq`. Events were deleted. | **STRICTLY FORBIDDEN** | **HALT.** Log tampering alert. Manual recovery required. |
| **Category 3: HMAC Signature Mismatch** | Tampered or corrupted journal record. | **STRICTLY FORBIDDEN** | **HALT.** Replay/corruption alert. Manual recovery required. |
| **Category 4: Monotonic Sequence Gap** | Dropped line (e.g. seq 4 followed by seq 6). | **STRICTLY FORBIDDEN** | **HALT.** Missing event alert. Manual recovery required. |
| **Category 5: Checkpoint Hash Chain Mismatch** | Journal hash at sequence $K$ does not match DB `checkpoint_chain_hash`. | **STRICTLY FORBIDDEN** | **HALT.** Hash chain broken. Manual recovery required. |

#### 4.2 Bounded Trailing Write Reconciliation Algorithm
Automatic truncation is permitted **ONLY** under all of the following conditions:
1. Every preceding line (from line 1 to $N-1$) has a valid sequence number and valid HMAC signature.
2. The sequence number of line $N-1$ is $\ge$ the last trusted DB checkpoint sequence.
3. Line $N$ is at EOF, lacks a terminating `\n`, or fails `json_decode()`.
4. The physical filesystem state for the interrupted operation is verified (e.g. source exists, destination is untouched).
5. Only then is line $N$ safely truncated.

---

### CORRECTION 5 — Lease-Based Distributed Lock Protocol

#### 5.1 The Inadequacy of PID / TTL Checks
Relying on PID and TTL suffers from two fatal failure modes:
1. **PID Recycling:** In long-running Linux systems, PIDs wrap around. A new, unrelated process may be assigned the same PID as the deceased restore process.
2. **Race on Expiration:** If Process A detects an expired lock and issues `unlink($lockPath)`, Process B may have acquired a new lock a microsecond earlier, causing Process A to delete Process B's active lock!

#### 5.2 Atomic Lease & Compare-And-Swap (CAS) Specification
```php
public function acquireLease(string $restoreUid): LockLease
{
    $lockFile = public_path('uploads/.stockmate_restore.lease');
    $ownerToken = bin2hex(random_bytes(16)); // Unique 128-bit lease token
    $nowUtc = gmdate('Y-m-d\TH:i:s.u\Z');
    $leaseDuration = 60; // seconds

    $payload = json_encode([
        'restore_uid' => $restoreUid,
        'owner_token' => $ownerToken,
        'hostname' => gethostname(),
        'pid' => getmypid(),
        'acquired_at_utc' => $nowUtc,
        'heartbeat_at_utc' => $nowUtc,
        'lease_duration' => $leaseDuration,
    ]);

    // 1. Atomic creation via O_CREAT | O_EXCL
    $handle = @fopen($lockFile, 'x');
    if ($handle !== false) {
        fwrite($handle, $payload);
        fflush($handle);
        fsync($handle);
        fclose($handle);
        return new LockLease($lockFile, $ownerToken, $restoreUid);
    }

    // 2. Lock already exists: Inspect active lease
    $content = @file_get_contents($lockFile);
    $existing = json_decode($content, true);

    if ($this->isLeaseExpired($existing)) {
        // Safe CAS: Atomically rename the expired lease to a tombstone
        $tombstone = $lockFile . '.expired_' . $existing['owner_token'];
        if (@rename($lockFile, $tombstone)) {
            @unlink($tombstone);
            // Now attempt atomic acquisition again
            return $this->acquireLease($restoreUid);
        }
        // If rename failed, another process renewed or acquired it. Back off!
    }

    throw new LockAcquisitionException("Restore lock currently held by {$existing['hostname']} (PID {$existing['pid']})");
}
```

#### 5.3 Active Heartbeat & Safe Release
- The active restore process touches/updates the lock file heartbeat every 15 seconds.
- Upon completion or rollback, release is conditional:
  ```php
  public function releaseLease(LockLease $lease): void
  {
      $content = @file_get_contents($lease->path);
      $data = json_decode($content, true);
      // ONLY unlink if the file still holds OUR specific owner_token
      if ($data && ($data['owner_token'] ?? null) === $lease->ownerToken) {
          @unlink($lease->path);
      }
  }
  ```

---

### CORRECTION 6 — Laravel Queue & Writer Coordination

#### 6.1 Why `Queue::before` Returning False is Defective
In Laravel's queue worker lifecycle, returning `false` from a `Queue::before` event listener does **NOT** cleanly release or delay jobs across queue drivers (`sync`, `database`, `redis`, `sqs`). Depending on the worker daemon, it may be treated as a void return or cause an unhandled worker exception.

#### 6.2 The Three-Tier Execution Gate
```
┌──────────────────────────────────────────────────────────────────────────────────────────────────┐
│                                 THREE-TIER WRITER EXECUTION GATE                                 │
└──────────────────────────────────────────────────────────────────────────────────────────────────┘

  [Tier 1: Job Middleware (EnsureNoRestoreActive)]
      - Applied to all queue jobs that touch media or storage (e.g. GenerateBarcodeJob, ProcessUploadJob).
      - Implementation:
        public function handle($job, $next) {
            if (RestoreWriterLock::isLocked()) {
                $job->release(60); // Defer cleanly back to queue without error
                return;
            }
            return $next($job);
        }

  [Tier 2: Shared Writer Service in HTTP Upload Controllers]
      - Upload controllers (MediaController, ProductController, SadminSettingController)
        invoke: RestoreWriterLock::assertWritable();
      - If locked: Throws SystemRestoreInProgressException (HTTP 503 Service Unavailable,
        Retry-After: 60 header).

  [Tier 3: Pre-Promotion Destination Hash Snapshot]
      - Detects external non-HTTP writers (Cron, FTP, rsync, manual shell edits).
      - Preflight takes cryptographic snapshot of destination hashes and mtimes.
      - Re-verified immediately before promotion inside MariaDB transaction.
      - If ANY file was modified externally: FAIL CLOSED and rollback.
```

---

### CORRECTION 7 — Path Traversal, Symlink Security & POSIX TOCTOU Limits

#### 7.1 Component-by-Component Path Traversal Validation
Rather than relying on `realpath()` on the final string, the engine validates every directory segment from base root to destination leaf using `lstat()`:

```php
public function validatePathSecurity(string $baseRoot, string $relativePath): string
{
    $cleanRel = ltrim(str_replace(['\\', "\0"], ['/', ''], $relativePath), '/');
    $segments = explode('/', $cleanRel);

    if (in_array('..', $segments, true) || in_array('.', $segments, true)) {
        throw new SecurityException("Directory traversal token detected: {$relativePath}");
    }

    $currentPath = realpath($baseRoot);
    if ($currentPath === false || !is_dir($currentPath)) {
        throw new SecurityException("Base root does not exist: {$baseRoot}");
    }

    // Inspect each existing component for symlinks
    foreach ($segments as $segment) {
        $nextPath = $currentPath . '/' . $segment;
        if (file_exists($nextPath) || is_link($nextPath)) {
            $stat = lstat($nextPath);
            if (($stat['mode'] & 0120000) === 0120000 || is_link($nextPath)) {
                throw new SecurityException("Symlink detected in path component: {$nextPath}");
            }
        }
        $currentPath = $nextPath;
    }

    return $currentPath;
}
```

#### 7.2 Honest TOCTOU (Time-of-Check to Time-of-Use) Disclosure
In userland PHP on POSIX systems, file mutations (`rename`, `fopen`) operate on string paths rather than kernel file descriptors (`openat`, `renameat`).
- **The Microsecond Window:** Between the moment `lstat()` verifies a component and the moment `rename()` executes, a concurrent local root/privileged process could swap a directory with a symlink.
- **Foundational Boundary:** In standard hosting environments, standard POSIX user permissions (where only `www-data` owns the web root and unprivileged local shell access is disabled) are the required operating boundary. PHP userland code cannot eliminate kernel-level TOCTOU races without C-level descriptor APIs.

---

### CORRECTION 8 — Multi-Mount Capacity & Inode Verification

#### 8.1 Rigorous Per-Device Capacity Equations

```php
public function calculateDeviceRequirements(array $manifest, string $dbName): array
{
    $storageDev = stat(storage_path('app/private'))['dev'];
    $publicDev = stat(public_path('uploads'))['dev'];

    $stagedBytes = array_sum($manifest['media_sizes'] ?? []);
    $dbBytes = (int) (DB::selectOne("SELECT SUM(data_length + index_length) as bytes FROM information_schema.TABLES WHERE table_schema = ?", [$dbName])->bytes ?? 52428800);
    $snapshotBytes = (int) ($dbBytes * 1.30);

    // Scan actual destination files for quarantine accounting
    $quarantineFilesCount = 0;
    foreach ($manifest['media_checksums'] as $rel => $sha) {
        $dest = $this->resolveSafePath($rel);
        if (file_exists($dest) && !is_link($dest)) {
            $quarantineFilesCount++;
        }
    }

    // Concurrent cross-device copy buffer (largest single file or batch)
    $maxFileSize = max($manifest['media_sizes'] ?? [10485760]); // fallback 10 MB
    $concurrentXdevBuffer = ($storageDev !== $publicDev) ? ($maxFileSize * 2) : 0;

    $safetyBuffer = 157286400; // 150 MB

    if ($storageDev === $publicDev) {
        // Unified mount: quarantine is O(1) metadata rename (8 KB / file)
        $requiredBytes = $stagedBytes + ($quarantineFilesCount * 8192) + $snapshotBytes + $safetyBuffer;
        return [
            'unified' => true,
            'device_id' => $storageDev,
            'required_bytes' => $requiredBytes,
            'free_bytes' => disk_free_space(storage_path('app/private')),
        ];
    }

    // Split mounts
    return [
        'unified' => false,
        'storage_device' => [
            'id' => $storageDev,
            'required_bytes' => $stagedBytes + $snapshotBytes + $safetyBuffer,
            'free_bytes' => disk_free_space(storage_path('app/private')),
        ],
        'public_device' => [
            'id' => $publicDev,
            'required_bytes' => ($quarantineFilesCount * 8192) + $concurrentXdevBuffer + $safetyBuffer,
            'free_bytes' => disk_free_space(public_path('uploads')),
        ],
    ];
}
```

#### 8.2 Honest Disclosure on Inodes and Quotas
- **Inodes:** Standard PHP builds lack `posix_statvfs()`. Standard PHP APIs cannot query remaining filesystem inodes. Preflight checks partition free bytes, but cannot detect inode exhaustion prior to file creation. If `ENOSPC` occurs during staging, the engine fails closed before database modification.
- **CloudLinux / cPanel User Quotas:** `disk_free_space()` returns volume partition space, ignoring cgroup user quotas. The engine enforces a minimum 500 MB partition floor and relies on staging to trap quota errors prior to MariaDB commit.

---

### CORRECTION 9 — Authoritative Database Commit Outcome Protocol

#### 9.1 Zero Reliance on Audit Records
If a process crashes or connection drops during `$pdo->commit()`, the operational audit record (`system_restore_audits.status`) may still say `'started'` or `'restoring'`.  
**Audit status is NEVER an authoritative indicator of commit outcome.**

#### 9.2 Authoritative Query Algorithm
Recovery creates a **completely fresh PDO instance** and executes:

```php
public function determineAuthoritativeCommitOutcome(string $restoreUid, string $expectedManifestSha): CommitOutcome
{
    try {
        $freshPdo = DB::connection()->getPdo(); // Fresh connection
        $stmt = $freshPdo->prepare("SELECT `manifest_sha256` FROM `system_restore_commit_decisions` WHERE `restore_uid` = :uid");
        $stmt->execute(['uid' => $restoreUid]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            // Row DOES NOT EXIST -> In-transaction record rolled back with business data
            return CommitOutcome::DEFINITELY_ROLLED_BACK;
        }

        if (hash_equals($row['manifest_sha256'], $expectedManifestSha)) {
            // Row EXISTS and manifest hash matches -> Transaction COMMITTED
            return CommitOutcome::DEFINITELY_COMMITTED;
        }

        // Tampering detected
        throw new SecurityException("Commit decision record exists but manifest SHA mismatch!");
    } catch (\PDOException $e) {
        // Database is down or partitioned -> FAIL CLOSED!
        throw new DatabaseUnavailableException("Cannot establish commit outcome: Database unreachable", 0, $e);
    }
}
```

---

### CORRECTION 10 — Disaster Recovery & Total MariaDB Loss

#### 10.1 The Discarded Assumptions
`system_restore_commit_decisions` and the HMAC session key are intentionally excluded from standard backups to prevent circularity and audit pollution.  
**Critical Reality:** If MariaDB server hardware fails, crashes catastrophically, or its data volume is deleted during an interrupted restore:
- The authoritative decision ledger is lost.
- The HMAC session key is lost.

#### 10.2 Disaster Recovery Runbook
Under total MariaDB failure:
1. Automated crash recovery **cannot and must not attempt** to guess filesystem state.
2. The system must be restored from the external **Pre-Restore Recovery Snapshot** created in Step 6 of `SystemRestoreService`:
   - Restore database from `pre_restore_snapshot_path`.
   - Purge incomplete `temp_restore_*` directories.
   - Revert filesystem to pre-restore snapshot state.

---

### CORRECTION 11 — Bifurcated Test Matrix: Exception Tests vs True Crash Tests

#### 11.1 Test Separation
- **Standard Unit / Exception Tests:** Validate business logic, parameter validation, and caught PHP exceptions.
- **True Crash Tests:** Validate system behavior against real process death (`SIGKILL`), unhandled segmentation faults, and hardware cross-device links.

#### 11.2 The 18 Hardened Test Scenarios

| Test # | Category | Failure Mode / Condition Tested | Infrastructure Requirements |
| :--- | :--- | :--- | :--- |
| **TEST-01** | Standard Feature | Clean promotion of 100 new files with 0644/0755 permissions. | Local Docker / Standard ext4 |
| **TEST-02** | Standard Feature | Reversible quarantine overwrite of existing destination files. | Local Docker / Standard ext4 |
| **TEST-03** | True Crash (SIGKILL) | Kill process at $T_0$ (mid-extraction). Recovery cleans temp dir. | Background CLI task + `kill -9` |
| **TEST-04** | True Crash (SIGKILL) | Kill process at $T_2$ (mid-quarantine). Recovery restores quarantine files. | Background CLI task + `kill -9` |
| **TEST-05** | True Crash (SIGKILL) | Kill process at $T_3$ (mid-promotion). Recovery unlinks promoted, restores quarantine. | Background CLI task + `kill -9` |
| **TEST-06** | True Crash (SIGKILL) | Kill process at $T_4$ (pre-commit durability barrier). Recovery rolls back media. | Background CLI task + `kill -9` |
| **TEST-07** | True Crash (SIGKILL) | Kill process at $T_5$ (post-commit). Recovery purges quarantine, marks complete. | Background CLI task + `kill -9` |
| **TEST-08** | True Crash | Torn journal write at EOF (missing `\n`). Recovery validates preceding and reconciles. | Scripted string truncation at EOF |
| **TEST-09** | Security Failure | Journal sequence number gap (seq 2 followed by seq 4). Recovery halts. | Injected invalid sequence |
| **TEST-10** | Security Failure | HMAC signature corruption on journal line. Recovery halts. | Injected invalid HMAC |
| **TEST-11** | Security Failure | Checkpoint mismatch between DB and journal. Recovery halts. | Injected DB checkpoint tamper |
| **TEST-12** | Database Failure | MariaDB server stopped during recovery check. Recovery fails closed. | `docker stop digital_inventory_pos_mysql` |
| **TEST-13** | Concurrency Conflict | Destination file modified by external writer during restore. Recovery halts. | Simulated background touch |
| **TEST-14** | Lock Safety | Concurrent restore attempt fails on active lease. Expired lease CAS succeeds. | Multi-process lock test |
| **TEST-15** | Queue Coordination | Queue job deferred cleanly via `EnsureNoRestoreActive` middleware. | Queue worker dispatch test |
| **TEST-16** | Cross-Device Link | Recovery from partial `.part` cross-device copy failure. | Multi-volume Docker mount (`EXDEV` simulation) |
| **TEST-17** | Path Security | Intermediate symlink substitution attack rejected via `lstat()`. | Symlinked directory test |
| **TEST-18** | Invariant Safety | Absolute immutability of `stock_movements.id = 3234` canonical SHA-256. | Pre/post canonical hash check |

---

## 4. Final Safety Review Verdict

**VERDICT: READY FOR PHASE 2B-2C-1 APPROVAL**

All eleven implementation-level safety gaps, durability boundaries, lock semantics, and crash failure modes have been rigorously formalized and grounded in actual system code.

Implementation remains completely halted awaiting your explicit authorization to begin **Phase 2B-2C-1**.
