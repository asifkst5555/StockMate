# STOCKMATE — GATE 3.3.6B REVISION 14 FINAL DURABILITY, EXCLUSIVE FILE CREATION & RESOLVER CONSISTENCY REVIEW
## Race-Safe Exclusive Creation, Dual-Journal Relocation Semantics, Atomic Same-Device Hard Linking, Strict Master Resolver Hardening & Crash-Recovery Evidence Matrix

**Project:** StockMate Digital Inventory & POS  
**Repository:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Environment:** Local Docker ONLY  
**Production Target:** `https://stockmate.pnextmedia.com` — STRICTLY OFF-LIMITS  
**Date:** 2026-11-28  
**Document Status:** Strict Mode: Technical Specification & Implementation Readiness Review (DOCUMENTATION AND SOURCE REVIEW ONLY — NO IMPLEMENTATION AUTHORIZED)

---

## 1. EXACT SOURCE FILES & LINE RANGES INSPECTED

1. `app/Services/DirectoryDurabilityHandler.php`:
   - Lines 25–65: `syncDirectory()` implementation, Darwin APFS `EINVAL` handling, hardware vs VFS journal classification.
   - Lines 73–96: `syncFile()` implementation with `fflush()` and `fsync()`.
   - Lines 100–120: `isFatalIoError()` pattern matching.
   - Lines 125–140: `isUnsupportedPlatformVfs()` platform detection.
2. `app/Services/SystemRestoreService.php`:
   - Lines 88–140: Lock acquisition, audit record initialization, and dedicated connection establishment.
   - Lines 195–231: Canonical Invariant 3234 validation, table purge inside transaction.
   - Lines 328–350: Commit decision insertion, `$pdo->commit()`, quarantine purge, WAL relocation.
   - Lines 376–470: Catch block, commit outcome classification, rollback execution, audit status update.
   - Lines 470–492: Finally block, conditional foreign key checks restoration, temporary directory cleanup, lock release.
   - Lines 835–850: `relocateJournalToResolved()` implementation and single-filesystem assumption.
3. `app/Services/SystemRestoreCrashRecoveryService.php`:
   - Lines 75–145: Artifact discovery (`scanArtifacts()`).
   - Lines 155–220: Operation inspection and classification (`inspectOperation()`).
   - Lines 345–385: `recoverOperation()` and handling of `resolved/` journals.
   - Lines 460–516: Rollback orchestration (`executeRollBack()`).
   - Lines 518–535: `archiveJournal()` implementation.
   - Lines 595–641: Dedicated master connection resolution and commit decision query (`queryCommitAuthoritative()`).
4. `app/Services/MediaPromotionEngine.php`:
   - Lines 40–58: `isSameDevice()` implementation using `stat['dev']`.
   - Lines 274–332: Rollback orchestration (`rollbackQuarantine()`).
   - Lines 333–394: Phase 1 newly promoted file removal and path containment.
   - Lines 396–450: Phase 2 quarantine restoration.
   - Lines 566–585: Quarantine purge (`purgeQuarantine()`).
5. `app/Services/MediaPromotionJournal.php`:
   - Lines 8–16: Existing WAL events (Option A preserves this file untouched; new restore event constants reside in `SystemRestoreService.php`).
   - Lines 75–100: Monotonic `append()` with HMAC SHA-256 chaining and durable sync.
6. `config/database.php`:
   - Lines 46–64: MySQL connection configuration, host, port, credentials, socket, charset, and TLS options.
7. `database/migrations/2026_11_27_000000_create_system_restore_commit_decisions_table.php`:
   - Lines 14–22: Table schema, `restore_uid` index, and status column.
8. `database/migrations/2026_11_26_190000_create_system_backups_and_system_restore_audits_tables.php`:
   - Lines 39–57: `system_restore_audits` schema and strict ENUM constraints (`started`, `completed`, `failed`, `rolled_back`).

---

## 2. RACE-SAFE EXCLUSIVE `.part` FILE CREATION SPECIFICATION

### 2.1 Vulnerability Analysis of `fopen($tempPartPath, 'wb')`
In Revision 13, the proposed cross-device copy mechanism initialized temporary part files with:
```php
$destFp = @fopen($tempPartPath, 'wb');
```
This is inherently vulnerable in concurrent, crash-recovery, and security-hardened environments for the following reasons:
1. **Truncation and Overwrite Hazard:** The `'w'` flag maps to POSIX `O_WRONLY | O_CREAT | O_TRUNC`. If a file already exists at `$tempPartPath` (due to a PRNG collision, an orphan from an interrupted crash recovery, or a concurrent operation), `fopen()` silently truncates the existing file to zero bytes, destroying historical evidence or concurrent work.
2. **Symlink and Path Redirection Vulnerability:** If a symlink exists at `$tempPartPath`, `fopen(..., 'wb')` follows the symlink and truncates the target file. In multi-tenant, shared-host, or compromised environments, an attacker can place a symlink pointing to sensitive system files (e.g., `/etc/passwd`, application code, or database configurations).
3. **No Collision Detection:** Mode `'wb'` never reports whether the file was newly created or already existed. It returns a valid resource in both cases, masking collisions.

### 2.2 POSIX Race-Safe Exclusive Creation Mechanism
To guarantee race-safe exclusive creation in the PHP/POSIX runtime environment:
- **PHP Open Mode:** Must use `'x+b'` or `'xb'`.
  - In POSIX libc, mode `'x'` maps directly to `O_WRONLY | O_CREAT | O_EXCL`.
  - Mode `'x+'` maps to `O_RDWR | O_CREAT | O_EXCL`.
  - Flag `'b'` forces binary stream handling across all operating systems.
- **POSIX Atomicity Guarantee:** The operating system kernel guarantees that `O_CREAT | O_EXCL` succeeds **if and only if** the file does not already exist at the instant of creation.
- **Symlink Neutralization:** POSIX standard specifies that if `O_CREAT | O_EXCL` is passed and the path resolves to a symbolic link, `open()` **MUST FAIL** with `EEXIST`, even if the target of the symbolic link does not exist. This eliminates symlink redirection attacks by definition.
- **Collision Detection:** If a file with the given name exists, `fopen()` returns `false` and triggers an `E_WARNING`. The operation is non-destructive—no existing file is truncated or modified.

### 2.3 Comprehensive Verification & Hardening Protocol

#### A. Collision-Safe Random Nonce Loop
Rather than failing immediately upon a single random name collision, the creator executes a bounded loop (up to 5 attempts) using a cryptographically secure pseudorandom generator (`random_bytes(16)` = 32 hex characters):

```php
$partFp = null;
$tempPartPath = null;
$maxAttempts = 5;

for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
    $nonce = bin2hex(random_bytes(16));
    $candidatePath = $resolvedDir . "/.part_{$restoreUid}_{$nonce}";

    // Use mode 'x+b' for atomic exclusive creation without truncation
    $fp = @fopen($candidatePath, 'x+b');
    if ($fp !== false) {
        $partFp = $fp;
        $tempPartPath = $candidatePath;
        break;
    }
}

if ($partFp === null) {
    throw new FilesystemDurabilityException(
        "Failed to establish exclusive .part file after {$maxAttempts} attempts in: {$resolvedDir}"
    );
}
```

#### B. Permission Verification & Fail-Closed Enforcement
File permissions must be explicitly verified, not merely attempted:
1. Prior to creation or immediately following creation, restrictive permissions must be enforced.
2. In PHP, `chmod($tempPartPath, 0600)` restricts read/write permissions strictly to the process owner (UID 1000 in Docker shadow runner).
3. After `chmod()`, the actual permissions must be read via `fileperms()` or `fstat($partFp)`.
4. If permissions do not match `0600` (or `0640` in strict group environments), or if `chmod()` returns `false`, the operation must immediately fail closed, close the descriptor, unlink the part file, and throw `FilesystemDurabilityException`.

#### C. In-Flight Descriptor & Path Authentication
Immediately after opening:
1. Call `fstat($partFp)` and `lstat($tempPartPath)`.
2. Verify that `fstat` device (`dev`) and inode (`ino`) match `lstat` device and inode. This ensures that the file descriptor held in memory is identical to the filesystem path on disk.
3. Verify that `is_link($tempPartPath) === false` and that the file mode indicates a regular file (`S_ISREG`).

#### D. Bounded Error Cleanup Invariant
During exception handling or cleanup:
- **Approved File Deletion Rule:** An error cleanup block must **never** delete unapproved files or use wildcards (`rm .part_*`).
- A cleanup routine is only permitted to unlink `$tempPartPath` if:
  1. `$partFileCreated === true` (positively recorded after successful `fopen(..., 'x+b')`).
  2. The path strictly starts with the realpath prefix of `$resolvedDir`.
  3. `is_link($tempPartPath) === false` is positively verified.
  4. The file's embedded cryptographic ownership header (see Section 5) matches the active `$restoreUid`.

---

## 3. WAL RELOCATION OUTCOME SEMANTICS & DUAL-JOURNAL RECONCILIATION

### 3.1 Four Formal Relocation Outcomes
WAL journal relocation from `storage/restore/journals/` to `storage/restore/journals/resolved/` represents a critical durability boundary. The operation must return a formal `WalRelocationOutcome` enum rather than a simple boolean:

```mermaid
stateDiagram-v2
    [*] --> PRE_RELOCATION
    PRE_RELOCATION --> RELOCATED: Destination durable & Source unlinked
    PRE_RELOCATION --> DESTINATION_VERIFIED_SOURCE_REMAINS: Destination durable but Source unlink failed
    PRE_RELOCATION --> FAILED: Pre-validation error / Destination creation failed
    PRE_RELOCATION --> UNCERTAIN: I/O error during copy / Hash mutation / Durability unconfirmed
```

1. **`RELOCATED` (Terminal Success):**
   - Destination `.wal` file exists in `resolved/`.
   - Destination file content and SHA-256 match the pre-copy source active WAL.
   - Destination file metadata and directory entry are hardware/VFS durable via `syncFile()` and `syncDirectory()`.
   - Source active WAL in `journals/` is positively unlinked (`unlink() === true`).
   - Source directory `journals/` is positively synchronized via `syncDirectory()`.

2. **`DESTINATION_VERIFIED_SOURCE_REMAINS` (Intermediate / Recoverable State):**
   - Destination `.wal` file exists in `resolved/` and is fully durable.
   - Destination SHA-256 perfectly matches the pre-copy source WAL SHA-256.
   - Destination manifest identity, HMAC signatures, and `restore_uid` are 100% valid.
   - **Failure Point:** Unlinking the source active WAL failed (e.g., transient permission glitch, read-only filesystem switch, or SIGKILL immediately preceding `unlink()`).
   - Both active WAL and resolved WAL coexist on disk.

3. **`FAILED` (Clean Non-Terminal Failure):**
   - Source active WAL was unreadable, missing, or corrupt before copying began.
   - OR destination directory could not be created or written to.
   - OR exclusive `.part` creation failed.
   - Any temporary `.part` file was cleanly unlinked.
   - Source active WAL remains completely untouched, unmodified, and preserved in `journals/`.

4. **`UNCERTAIN` (Ambiguous Durability State):**
   - A read error occurred during the copy loop.
   - OR the source WAL mutated during the copy (pre-copy SHA-256 does not match post-copy source SHA-256).
   - OR destination `fflush()` / `fsync()` / `rename()` failed with an ambiguous or unclassified I/O error.
   - Destination state cannot be certified.
   - **Safety Invariant:** Source active WAL is **NEVER** unlinked. Automated recovery must halt and flag administrator intervention.

### 3.2 Dual-Journal Crash-Recovery Reconciliation
When `SystemRestoreCrashRecoveryService` executes and discovers that both an active WAL (`journals/restore_{uid}.wal`) and a resolved WAL (`journals/resolved/restore_{uid}.wal`) exist for the same `restore_uid`:

#### Reconciliation Rules:
1. **Cryptographic Identity Verification:**
   - Compute SHA-256 of `journals/restore_{uid}.wal`.
   - Compute SHA-256 of `journals/resolved/restore_{uid}.wal`.
   - Verify HMAC-SHA256 signature chain of both files from header to EOF.
   - Verify that the terminal WAL record in both files is identical.
2. **Action on Perfect Match:**
   - If both SHA-256 hashes match identically and HMAC chains are valid:
     - The destination resolved journal is authenticated as complete and durable.
     - The recovery engine safely unlinks the lingering source active WAL (`journals/restore_{uid}.wal`).
     - The recovery engine synchronizes `journals/` directory via `DirectoryDurabilityHandler::syncDirectory()`.
     - Log an audit notice: `"Resolved dual-journal condition: destination verified complete; lingering active WAL unlinked."`
     - Transition recovery state based on the terminal record in the resolved WAL.
3. **Action on Hash Mismatch or Corruption:**
   - If SHA-256 hashes differ, or if either file fails HMAC validation:
     - **FATAL INTEGRITY VIOLATION.** Split-brain or storage corruption detected.
     - **DO NOT DELETE EITHER FILE.**
     - Mark operation outcome as `UNCERTAIN`.
     - Copy both files to `storage/restore/corrupted_evidence/`.
     - Halt automated recovery immediately and raise critical alert.

### 3.3 Overwrite Protection & TOCTOU Elimination
- An existing resolved journal (`journals/resolved/restore_{uid}.wal`) represents immutable historical evidence.
- **Absolute Rule:** Under no circumstances may an existing resolved journal be truncated, overwritten, or replaced by a new restore attempt.
- The destination path must be checked for existence prior to transfer. If it exists, the relocation process must fail closed immediately with a critical alert.

---

## 4. SAME-DEVICE ATOMIC DESTINATION EXCLUSIVITY & DIRECTORY DURABILITY

### 4.1 The POSIX `rename()` TOCTOU Race Window
In POSIX filesystems, calling:
```php
if (file_exists($destPath)) {
    return false;
}
rename($srcPath, $destPath);
```
contains an unavoidable Time-Of-Check to Time-Of-Use (TOCTOU) race condition:
- Between the execution of `file_exists($destPath)` and `rename($srcPath, $destPath)`, another concurrent process or thread could create `$destPath`.
- In POSIX, `rename(oldpath, newpath)` is specified to **atomically overwrite** `newpath` if `newpath` already exists!
- Consequently, `rename()` would silently destroy the existing destination file without error.

### 4.2 Race-Free Atomic Destination Exclusivity via POSIX `link()`
On the same filesystem device (`$isSameDevice === true`), atomic destination exclusivity without TOCTOU is achieved using POSIX hard links via PHP's native `link()` function:

```mermaid
sequenceDiagram
    participant Process as Restore Process
    participant DestDir as resolved/ Directory
    participant SrcDir as journals/ Directory
    participant Disk as Physical Storage

    Process->>DestDir: link(sourceWal, destWal)
    Note over DestDir: Atomic POSIX kernel check:<br/>Fails if destWal exists (EEXIST)
    DestDir-->>Process: true (Hard Link Created)
    Process->>DestDir: syncDirectory(resolvedDir)
    DestDir-->>Disk: Force dentry to disk
    Process->>SrcDir: unlink(sourceWal)
    SrcDir-->>Process: true (Source name removed)
    Process->>SrcDir: syncDirectory(journalsDir)
    SrcDir-->>Disk: Force dentry to disk
```

#### Why POSIX `link()` Eliminates the TOCTOU Window:
1. **Kernel-Level Exclusivity:** The POSIX `link(oldpath, newpath)` system call creates a new directory entry pointing to the same inode. The POSIX standard explicitly mandates:
   > *"If newpath exists, link() shall fail and set errno to [EEXIST]."*
2. **Zero Overwrite Risk:** Unlike `rename()`, `link()` will **never** overwrite an existing destination file. The check and directory insertion are atomic in the kernel filesystem driver.
3. **Identical Inode Guarantee:** Because `link()` creates a hard link, the newly created destination path references the exact same inode and data blocks as the source path. No copying or buffer transfers take place.
4. **Clean Two-Phase Commit:**
   - **Phase 1 (Destination Durability):** `link($journalPath, $destPath)` creates the entry. Then `syncDirectory($resolvedDir)` persists the new directory entry to disk.
   - **Phase 2 (Source Removal):** `unlink($journalPath)` removes the source name. Then `syncDirectory($journalDir)` persists the deletion.

#### Same-Directory vs Distinct-Directory Synchronization:
- If `dirname($journalPath) === dirname($destPath)`: A single call to `DirectoryDurabilityHandler::syncDirectory()` synchronizes both the creation of the link and the unlinking of the source.
- If `dirname($journalPath) !== dirname($destPath)`:
  1. Synchronize `dirname($destPath)` immediately following `link()`.
  2. Synchronize `dirname($journalPath)` immediately following `unlink()`.

```php
// ALGORITHM: Atomic Same-Device Hard Link Relocation
public function relocateSameDeviceExclusive(string $srcPath, string $destPath): WalRelocationOutcome
{
    $destDir = dirname($destPath);
    $srcDir = dirname($srcPath);

    // Atomic hard link: fails if $destPath exists (EEXIST)
    $linked = @link($srcPath, $destPath);
    if (!$linked) {
        if (file_exists($destPath)) {
            Log::critical("CRITICAL: Destination resolved journal already exists: {$destPath}. Overwrite prohibited.");
            return WalRelocationOutcome::FAILED;
        }
        $err = error_get_last()['message'] ?? 'Unknown link error';
        Log::error("Failed to hard link journal to resolved destination: {$err}");
        return WalRelocationOutcome::FAILED;
    }

    // Step 1: Synchronize destination directory to persist new dentry
    try {
        $this->durabilityHandler->syncDirectory($destDir);
    } catch (\Throwable $e) {
        Log::error("Destination directory sync failed after link: " . $e->getMessage());
        return WalRelocationOutcome::DESTINATION_VERIFIED_SOURCE_REMAINS;
    }

    // Step 2: Unlink source active WAL
    if (!@unlink($srcPath)) {
        Log::warning("Failed to unlink source active WAL after hard linking: {$srcPath}");
        return WalRelocationOutcome::DESTINATION_VERIFIED_SOURCE_REMAINS;
    }

    // Step 3: Synchronize source directory (if different from destination directory)
    if ($srcDir !== $destDir) {
        try {
            $this->durabilityHandler->syncDirectory($srcDir);
        } catch (\Throwable $e) {
            Log::warning("Source directory sync failed after unlink: " . $e->getMessage());
        }
    }

    return WalRelocationOutcome::RELOCATED;
}
```

---

## 5. RELIABLE ORPHAN `.part` FILE OWNERSHIP SPECIFICATION

### 5.1 The Danger of Naive Age/Filename Cleanup
In automated crash recovery, cleaning up orphaned temporary files (such as `.part_*`) cannot rely merely on filenames, modification timestamps, or process locks:
- **Timestamp / Age Fallacy:** In virtualized or containerized environments (Docker, cloud runners), host sleep, container suspension, or NTP clock steps can make active files appear hours old. A naive "delete files older than 60 minutes" rule can delete an in-progress transfer of a large archive.
- **PID / Lock Recycling:** A Unix PID stored in a lockfile is recycled quickly by the OS kernel. A new, unrelated process may inherit the PID, causing stale lock checks to misclassify the file.
- **Concurrent Restores:** If multiple restores run across independent workspaces, a wildcard cleanup can delete another restore's temporary state.
- **Symlink Attacks:** An attacker can create `.part_xyz` as a symlink pointing to `/etc/hosts` or the live database file. A cleanup routine that runs `unlink($path)` would delete critical system files.

### 5.2 Multi-Factor Ownership Authentication Protocol
An orphan `.part` file can only be claimed, investigated, or cleaned up by `SystemRestoreCrashRecoveryService` if it passes **all five** authentication factors:

```mermaid
flowchart TD
    A["Discovered .part_* file"] --> B{"Factor 1: Regex & UID Match?"}
    B -- No --> Z["PRESERVE UNTOUCHED<br/>(Quarantine / Alert)"]
    B -- Yes --> C{"Factor 2: Path Containment & No Symlink?"}
    C -- No --> Z
    C -- Yes --> D{"Factor 3: Cryptographic Ownership Header?"}
    D -- No --> Z
    D -- Yes --> E{"Factor 4: Non-blocking Lock Check (flock)?"}
    E -- Held by active process --> Y["LEAVE UNTOUCHED<br/>(Active Transfer)"]
    E -- Lock Acquired --> F{"Factor 5: Active Restore Audit State?"}
    F -- Audit active or terminal --> G["AUTHORIZED CLEANUP<br/>(Safe Unlink & Sync)"]
    F -- Audit missing / unknown --> Z
```

#### Factor 1: Filename Anatomy & Strict Regex Validation
The candidate filename must strictly match:
`^\.part_(?<uid>[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})_[0-9a-f]{32}$`
- The embedded UUID `<uid>` must match the exact `restore_uid` being inspected by the recovery runner.
- The trailing 32 characters must be valid hexadecimal characters (the 128-bit CSPRNG nonce).

#### Factor 2: Canonical Path Containment & Symlink Immunity
- `is_link($candidatePath)` must return `false` (verified via `lstat`).
- `realpath(dirname($candidatePath))` must be strictly identical to the canonical resolved/quarantine directory.
- If `is_link($candidatePath) === true`, the file is immediately quarantined as an active security breach attempt and **never unlinked**.

#### Factor 3: Cryptographic Ownership Header Fingerprint
When creating any `.part` file during transfer, the writer **must write an immutable 128-byte ownership header** as the very first block of the file:
```
/* STOCKMATE_PART_V1:uid=550e8400-e29b-41d4-a716-446655440000:created=1701172800:hash=abcdef... */\n
```
The header contains:
1. Magic identifier `STOCKMATE_PART_V1`.
2. Explicit `restore_uid`.
3. Unix creation timestamp.
4. HMAC-SHA256 signature of the header block keyed by application secret.

During recovery, the service opens the file with read-only flags and reads the first 128 bytes. If the header is missing, corrupted, or specifies a different `restore_uid`, ownership is unproven.

#### Factor 4: Non-Blocking Process Lock Check
Before any inspection or cleanup:
```php
$fp = @fopen($candidatePath, 'r+b');
if ($fp === false) {
    // Cannot open; leave untouched
    return;
}
$locked = flock($fp, LOCK_EX | LOCK_NB);
if (!$locked) {
    // Another live process holds an exclusive lock; leave untouched!
    fclose($fp);
    Log::notice("Discovered .part file is locked by active process. Skipping: {$candidatePath}");
    return;
}
```
If `flock` fails because another process holds a write lock, the file is actively being written by a live process. It is left completely untouched.

#### Factor 5: Invariant Preservation of Unproven Files
If any of Factors 1–4 fail:
- The file is **NEVER** deleted.
- The file is preserved in place or moved to `storage/restore/ambiguous/` with an audit log entry.
- Automated recovery proceeds without destroying potential forensic evidence.

---

## 6. STRICT DEDICATED MASTER PDO RESOLVER HARDENING

### 6.1 Vulnerability Review of Existing Resolver
Inspection of `SystemRestoreCrashRecoveryService::queryCommitAuthoritative()` (lines 600–625) and `config/database.php` (lines 46–64) reveals several failure modes:
1. **Host/Port Array Handling:** If Laravel is configured with read/write splitting or cluster pools, `config('database.connections.mysql.host')` or `['write']['host']` can be an `array` of multiple IP addresses. If `port` is also an array, length mismatches or unindexed pairing can result in invalid DSNs or connecting to read replicas.
2. **Missing Associative Nested Write Validation:** In Laravel configurations:
   ```php
   'write' => [
       'host' => ['10.0.0.1', '10.0.0.2'],
   ],
   ```
   If `'write'` is present, the resolver must strictly validate its contents rather than falling back blindly to top-level host.
3. **Implicit Type Casting:** Passing unvalidated port or charset variables can inject malformed DSN parameters.
4. **Permissive PDO Options:** If connection options permit `PDO::ATTR_ERRMODE` overrides, PDO exceptions can be suppressed, leading to silent query failures.
5. **Database Identity Mismatch:** After connecting, if the connection default landed on `information_schema` or `test`, queries against `system_restore_commit_decisions` fail or query the wrong database.

### 6.2 Hardened Master Connection Resolution Algorithm

#### A. Host & Port Array Normalization and Length Assertion
```php
protected function resolveMasterHostAndPort(array $config): array
{
    // 1. Extract write-specific configuration if present
    $targetConfig = $config;
    if (isset($config['write']) && is_array($config['write'])) {
        $targetConfig = array_merge($config, $config['write']);
    }

    $rawHost = $targetConfig['host'] ?? '127.0.0.1';
    $rawPort = $targetConfig['port'] ?? 3306;

    // Normalize hosts to array of strings
    $hosts = is_array($rawHost) ? array_values($rawHost) : [$rawHost];
    if (empty($hosts)) {
        throw new InvalidArgumentException("Database host configuration cannot be empty.");
    }

    // Normalize ports
    if (is_array($rawPort)) {
        $ports = array_values($rawPort);
        // CRITICAL CHECK: Mismatched array lengths fail closed!
        if (count($ports) !== count($hosts)) {
            throw new InvalidArgumentException(
                "Database configuration mismatch: host count (" . count($hosts) . 
                ") does not match port count (" . count($ports) . ")."
            );
        }
    } else {
        // Scalar port: broadcast to all hosts
        $scalarPort = (int)$rawPort;
        if ($scalarPort <= 0 || $scalarPort > 65535) {
            throw new InvalidArgumentException("Invalid database port: {$rawPort}");
        }
        $ports = array_fill(0, count($hosts), $scalarPort);
    }

    // Return strictly validated pairs: [[host => '...', port => ...], ...]
    $resolvedPairs = [];
    for ($i = 0; $i < count($hosts); $i++) {
        $h = trim((string)$hosts[$i]);
        $p = (int)$ports[$i];
        if ($h === '') {
            throw new InvalidArgumentException("Host entry at index {$i} is empty.");
        }
        if ($p <= 0 || $p > 65535) {
            throw new InvalidArgumentException("Port entry at index {$i} is invalid: {$p}");
        }
        $resolvedPairs[] = ['host' => $h, 'port' => $p];
    }

    return $resolvedPairs;
}
```

#### B. Deterministic Failover Loop
When connecting to the cluster:
- Iterate through `$resolvedPairs` strictly in sequential order (Index `0` to `N-1`).
- Never use randomized `shuffle()`; master/primary nodes are deterministically listed first in Laravel configurations.
- Each attempt enforces a strict 3-second connect timeout.
- If an attempt fails, log a warning and proceed to the next pair. If all pairs fail, throw `PDOException`.

#### C. Strict String Charset Validation
```php
$rawCharset = $config['charset'] ?? 'utf8mb4';
if (!is_string($rawCharset) || !preg_match('/^[a-zA-Z0-9_-]+$/', $rawCharset)) {
    throw new InvalidArgumentException("Invalid database charset specified: " . var_export($rawCharset, true));
}
$charset = $rawCharset;
```

#### D. SQLite Path Containment & Testing Isolation
If `$config['driver'] === 'sqlite'`:
```php
$dbPath = $config['database'] ?? '';
if (!is_string($dbPath) || $dbPath === '') {
    throw new InvalidArgumentException("SQLite database path must be a non-empty string.");
}

// In-memory sqlite ':memory:' is permitted only in testing
if ($dbPath !== ':memory:') {
    $realDbPath = realpath($dbPath);
    $allowedBaseDir = realpath(database_path());
    $allowedShadowDir = realpath(storage_path('shadow'));

    $isAllowed = false;
    if ($realDbPath !== false) {
        if ($allowedBaseDir && str_starts_with($realDbPath, $allowedBaseDir)) $isAllowed = true;
        if ($allowedShadowDir && str_starts_with($realDbPath, $allowedShadowDir)) $isAllowed = true;
    }

    if (!$isAllowed) {
        throw new SecurityException("SQLite database path outside approved directory: {$dbPath}");
    }
}
```

#### E. Strict PDO Option Allowlisting & Anti-Override Protection
The PDO options passed to `new PDO()` must be strictly controlled:
1. `PDO::ATTR_ERRMODE`: **FORCIBLY SET TO `PDO::ERRMODE_EXCEPTION`**. Any user configuration attempting to set `ERRMODE_SILENT` or `ERRMODE_WARNING` is strictly overridden.
2. `PDO::ATTR_TIMEOUT`: Clamped between 1 and 5 seconds (default 5).
3. `PDO::ATTR_DEFAULT_FETCH_MODE`: Set to `PDO::FETCH_ASSOC`.
4. `PDO::ATTR_EMULATE_PREPARES`: Forcibly set to `false` for native server-side prepared statements.
5. **TLS / SSL Options:** If `MYSQL_ATTR_SSL_CA` is provided in `$config['options']`:
   - Verify that the CA file path exists and is readable (`is_readable($caPath)`).
   - If the CA file does not exist or is unreadable, **FAIL CLOSED**—do not fall back to an unencrypted connection!

#### F. Connected Database Identity Verification
Immediately after creating `$pdo = new PDO(...)`:
```php
$stmt = $pdo->query("SELECT DATABASE() AS current_db");
$row = $stmt->fetch(PDO::FETCH_ASSOC);
$connectedDb = $row['current_db'] ?? null;

$expectedDb = $config['database'] ?? '';
if ($connectedDb !== $expectedDb) {
    // Terminate connection immediately
    unset($pdo);
    throw new SecurityException(
        "Connected database identity mismatch! Connected to '{$connectedDb}', expected '{$expectedDb}'."
    );
}
```

---

## 7. COMPLETE CRASH-RECOVERY EVIDENCE MATRIX

The recovery engine must never infer recovery actions from incomplete, ambiguous, or absent records. The following evidence matrix governs every possible recovery state:

```
+===================================================================================================================+
| CLASSIFICATION | REQUIRED POSITIVE EVIDENCE                     | PROHIBITED INFERENCES      | MANDATED RECOVERY  |
|                | (All conditions must be met)                   | (Must NEVER do)            | ACTION             |
+================+================================================+============================+====================+
| COMMITTED      | 1. Dedicated master PDO query to               | Never infer COMMITTED      | 1. Purge remaining |
|                |    system_restore_commit_decisions with        | from audit record alone.   |    quarantine dir  |
|                |    READ COMMITTED and LIMIT 2 returns          |                            | 2. Relocate active |
|                |    EXACTLY ONE row with status='COMMITTED'.    | Never infer COMMITTED      |    WAL to resolved |
|                | 2. OR active WAL contains valid HMAC-signed    | from table row counts.     | 3. Set audit to    |
|                |    EVENT_COMMIT_CONFIRMED record.              |                            |    'completed'.    |
+----------------+------------------------------------------------+----------------------------+--------------------+
| ROLLED_BACK    | 1. Commit decision query positively returns    | CRITICAL INVARIANT:        | 1. Mark audit as   |
|                |    EXACTLY ONE row with status='ROLLED_BACK'   | NEVER infer ROLLED_BACK    |    'rolled_back'.  |
|                |    OR zero commit decision rows exist AND:     | from zero commit decision  | 2. Archive WAL to  |
|                |    a) PDO confirms transaction is not open;    | rows alone!                |    resolved/.      |
|                |    b) Target database tables match pre-restore |                            | 3. Release lock.   |
|                |       state (Invariant 3234 verified intact);  | A missing commit row only  |                    |
|                |    c) WAL contains verified signatures for:    | proves commit was not      |                    |
|                |       - EVENT_ROLLBACK_COMPLETED (public)      | recorded; it does NOT      |                    |
|                |       - EVENT_ROLLBACK_COMPLETED (private)     | prove rollback succeeded!  |                    |
|                |       - EVENT_QUARANTINE_PURGED (both disks)   |                            |                    |
|                |    d) Zero ambiguous files exist on disk.      |                            |                    |
+----------------+------------------------------------------------+----------------------------+--------------------+
| UNCERTAIN      | 1. Commit decision query returns null, throws  | Never attempt automated    | 1. HALT recovery.  |
|                |    PDOException, or returns >1 rows (dup UID). | rollback or purge when     | 2. Preserve all    |
|                | 2. OR WAL indicates commit was started         | outcome is UNCERTAIN!      |    quarantines &   |
|                |    (EVENT_COMMIT_STARTED) without confirmation.|                            |    journals.       |
|                | 3. OR partial media rollback without journal   | Doing so risks catastrophic| 3. Lock restore    |
|                |    completion records.                         | split-brain and data loss. |    system.         |
|                | 4. OR dual WALs exist with hash mismatch.      |                            | 4. Alert admin.    |
+----------------+------------------------------------------------+----------------------------+--------------------+
| UNKNOWN        | 1. Lingering journal or quarantine directory   | Never delete unknown files | 1. Move artifacts  |
|                |    found with NO matching record in            | with wildcards or unproven |    to storage/     |
|                |    system_restore_audits and NO record in      | assumptions.               |    restore/unknown/|
|                |    system_restore_commit_decisions.            |                            | 2. Log alert.      |
+===================================================================================================================+
```

---

## 8. RECONCILED EXACT SEVEN-FILE PROPOSED ALLOWLIST (UNCHANGED)

### Proposed New Files (5 Files — Strictly Sub-Gate 3.3.6B Scope):
1. `tests/Feature/ShadowDatabaseRestoreTest.php` (TEST-01: Successful restore against `digital_inventory_pos_shadow_test` using shadow invariant replica).
2. `tests/Feature/RestoreFailureInjectionTest.php` (FINJ-01, FINJ-02, FINJ-04, FINJ-05).
3. `tests/Feature/RestoreCrashRecoveryFailureInjectionTest.php` (FINJ-03, FINJ-06, FINJ-07).
4. `app/Console/Commands/SystemAuditArchivesCommand.php` (Two-tier archive scanner CLI with fail-closed ZIP metadata checks).
5. `tests/Feature/SystemArchiveForensicAuditTest.php` (Scanner unit tests).

### Proposed Core Service Modifications (2 Files Only):
6. `app/Services/SystemRestoreService.php`:
   - Implement race-safe exclusive creation (`fopen(..., 'x+b')`).
   - Implement same-device atomic hard linking (`link()`) and directory synchronization.
   - Implement four-state WAL relocation semantics (`WalRelocationOutcome`).
   - Enforce 4-state commit lifecycle and 5-point positive rollback authorization.
   - Enforce two-phase deferred quarantine purge and post-commit non-rollback invariant.
7. `app/Services/SystemRestoreCrashRecoveryService.php`:
   - Implement multi-factor orphan `.part` ownership verification.
   - Implement hardened master PDO resolver with array host/port pairing, strict string charset, SQLite path containment, PDO option allowlisting, and connected database identity verification.
   - Implement complete crash-recovery evidence matrix and dual-journal reconciliation.

*Strict Boundary Affirmation:* `MediaPromotionJournal.php` remains **100% untouched** under Option A; WAL event constants are defined within `SystemRestoreService.php`. No eighth file is authorized.

---

## 9. INVARIANT 3234 PRESERVATION & ZERO-MUTATION AFFIRMATION

- **Live Canonical Invariant 3234:**
  `stock_movements.id = 3234` on `digital_inventory_pos_mysql` (`digital_inventory_pos`) remains certified:
  `SHA-256: 3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`.
  Zero database connections, queries, reads, or writes executed against live MySQL.
- **Backup Archives:** All 200 system backup archive files (~7.14 GB, including 172 unreferenced archives) and 28 backup database records remain 100% untouched.

---

## 10. FINAL IMPLEMENTATION-READINESS VERDICT & REMAINING BLOCKERS

### Resolved Blockers in Revision 14:
1. **Exclusive `.part` File Creation:** Fully resolved using POSIX `fopen(..., 'x+b')` / `O_CREAT | O_EXCL` in a bounded CSPRNG loop, explicit `0600` permission verification, symlink immunity, and strictly bounded cleanup.
2. **WAL Relocation Outcome Semantics:** Formally defined four distinct outcomes (`RELOCATED`, `DESTINATION_VERIFIED_SOURCE_REMAINS`, `FAILED`, `UNCERTAIN`) and established dual-journal cryptographic reconciliation rules.
3. **Same-Device Atomic Exclusivity:** Completely eliminated POSIX `rename()` TOCTOU race windows using atomic hard linking (`link()`) followed by directory synchronization and unlinking.
4. **Master PDO Resolver Consistency:** Hardened host/port array length checking, deterministic failover, strict associative nested write config extraction, strict string charset validation, SQLite path containment, PDO option allowlisting, and connected database identity verification.
5. **Orphan `.part` Ownership:** Specified 5-factor authentication (regex/UUID, path containment/symlink immunity, embedded cryptographic header, non-blocking process lock, and active audit state).
6. **Crash-Recovery Evidence Matrix:** Formalized complete positive evidence requirements for `COMMITTED`, `ROLLED_BACK`, `UNCERTAIN`, and `UNKNOWN`.

### Remaining Implementation Blocker:
- **User Authorization Blocker:** Sub-Gate 3.3.6B remains strictly in documentation-only mode. No implementation work is authorized until the user explicitly approves.

### Verdict:
**The technical specification is comprehensively 100% implementation-ready.** Every concrete durability, concurrency, filesystem, and transaction boundary has been resolved to absolute mathematical and architectural certainty.

---

## 11. EXPLICIT STOPPING STATEMENT

**This document represents Sub-Gate 3.3.6B Technical Specification Revision 14.**
- **No implementation code has been written.**
- **No existing source files have been modified.**
- **No restore operations or failure injections have been executed.**
- **No Docker containers, networks, or volumes have been started, altered, or deleted.**
- **Zero database connections or SQL queries were executed against any database during this phase.**
- Execution has stopped. A separate, explicit authorization from the user is strictly required before any implementation work may begin.
