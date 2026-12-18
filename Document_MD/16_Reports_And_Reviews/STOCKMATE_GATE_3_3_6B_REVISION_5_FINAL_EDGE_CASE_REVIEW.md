# STOCKMATE — GATE 3.3.6B REVISION 5 FINAL EDGE-CASE REVIEW
## Critical Edge-Case Safety Analysis & Verification Standards

**Project:** StockMate Digital Inventory & POS  
**Repository:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Environment:** Local Docker ONLY  
**Production Target:** `https://stockmate.pnextmedia.com` — STRICTLY OFF-LIMITS  
**Date:** 2026-11-28  
**Document Status:** Strict Mode: Technical Specification & Implementation Readiness (DOCUMENTATION ONLY — NO IMPLEMENTATION AUTHORIZED)

---

## 1. COMMIT-DECISION UNIQUENESS & AMBIGUITY REJECTION

### 1.1 Verified Source Facts (Database Constraints & Insertion Paths)
- **Migration Inspection:**
  From `database/migrations/2026_11_27_000000_create_system_restore_commit_decisions_table.php`:
  ```php
  Schema::create('system_restore_commit_decisions', function (Blueprint $table) {
      $table->id();
      $table->string('restore_uid', 64)->index();
      $table->string('status', 32)->default('COMMITTED')->index();
      $table->timestamp('decided_at', 6)->nullable();
      $table->json('metadata')->nullable();
      $table->timestamps();
  });
  ```
  *Critical Fact:* The column `restore_uid` has a non-unique index (`$table->string('restore_uid', 64)->index();`). **There is NO database-level unique constraint (`unique()`) on `restore_uid`.**
- **Code Insertion Paths:**
  - `SystemRestoreService.php` line 329 executes an unconstrained `INSERT`:
    ```sql
    INSERT INTO system_restore_commit_decisions (restore_uid, status, decided_at, metadata, created_at, updated_at) 
    VALUES (:uid, 'COMMITTED', NOW(6), :meta, NOW(), NOW())
    ```
  - While standard application execution generates a UUID per restore (`$restoreUid = 'rest_' . (string) Str::uuid();`), in an edge case involving manual retry, test fixture replay, concurrent execution, or synthetic data injection, **multiple rows with the same `restore_uid` can physically exist in the database table**.

### 1.2 Flaw in Existing Query Implementation
In `SystemRestoreCrashRecoveryService::queryCommitAuthoritative()` lines 624–626:
```php
$stmt = $pdo->prepare("SELECT status FROM system_restore_commit_decisions WHERE restore_uid = :uid LIMIT 1");
$stmt->execute(['uid' => $restoreUid]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);
```
- **Vulnerability:** `LIMIT 1` blindly takes the first returned row!
- If row 1 is `'COMMITTED'` and row 2 is `'ROLLED_BACK'`, or if multiple divergent records exist for the same `restore_uid`, `LIMIT 1` arbitrary masks the conflict and returns `true`, completely ignoring the ambiguity!

### 1.3 Proposed Safeguard: Fail-Closed Ambiguity Handling on Non-Unique Rows
Without modifying migrations or creating a database unique index, `queryCommitAuthoritative()` must be hardened at the application query level to detect duplicate or conflicting rows and fail closed:
```php
// PROPOSED SAFEGUARD in SystemRestoreCrashRecoveryService::queryCommitAuthoritative()
public function queryCommitAuthoritative(string $restoreUid): ?bool
{
    try {
        // [PDO setup with READ COMMITTED...]
        // Query ALL rows matching restore_uid (do NOT use LIMIT 1)
        $stmt = $pdo->prepare("SELECT status FROM system_restore_commit_decisions WHERE restore_uid = :uid LIMIT 2");
        $stmt->execute(['uid' => $restoreUid]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Case 1: Zero matching rows -> Cleanly proven NOT_COMMITTED
        if (empty($rows)) {
            return false;
        }

        // Case 2: Multiple matching rows -> Ambiguous state! Must FAIL CLOSED
        if (count($rows) > 1) {
            Log::critical("CRITICAL: Multiple commit decision records detected for restore UID {$restoreUid}. Ambiguous authority; failing closed to UNCERTAIN_COMMIT.", [
                'restore_uid' => $restoreUid,
                'detected_count' => count($rows),
                'rows' => $rows,
            ]);
            return null; // Triggers CLASSIFICATION_UNCERTAIN_COMMIT -> Zero automated deletion
        }

        // Exactly one row exists
        $status = (string) ($rows[0]['status'] ?? '');

        if ($status === 'COMMITTED' || $status === 'SUCCESS') {
            return true;
        }

        if ($status === 'NOT_COMMITTED' || $status === 'ROLLED_BACK' || $status === 'ABORTED') {
            return false;
        }

        // Unexpected or malformed status string -> Fail closed
        Log::warning("queryCommitAuthoritative encountered unexpected status '{$status}' for UID {$restoreUid}. Failing closed.");
        return null;
    } catch (\Throwable $e) {
        Log::error("Failed to authoritatively query system_restore_commit_decisions: " . $e->getMessage());
        return null;
    }
}
```
- **Classification:** **PROPOSED** (Resolves uniqueness without schema migrations).

---

## 2. POSITIVE PDO COMMIT CONFIRMATION & POST-COMMIT NO-ROLLBACK INVARIANT

### 2.1 Verified Source Facts (PDO Error Mode Configuration)
- In Laravel database connections, `PDO::ATTR_ERRMODE` is set to `PDO::ERRMODE_EXCEPTION` by default via Laravel's `MySqlConnection` connector.
- In `SystemRestoreCrashRecoveryService.php` (line 617), dedicated connections explicitly configure `PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION`.
- In `SystemRestoreService.php` (lines 104–105), the PDO handle is resolved via `$pdo = DB::connection($this->connectionName)->getPdo();`.
- **PHP PDO Specification for `commit()`:**
  - Method signature: `public PDO::commit(): bool`.
  - Under `ERRMODE_EXCEPTION`, if a commit fails at the database engine level (e.g., deadlock, disk full, connection loss during commit phase), PDO throws a `PDOException`.
  - However, in certain edge cases (such as when transactions are silently inactive or under custom driver configurations), `PDO::commit()` can return `false` without throwing an exception.

### 2.2 Strict Positive Confirmation Requirement
To eliminate any possibility that a false return or swallowed error activates the post-commit branch:
- Setting `$databaseCommitted = true` must require **BOTH**:
  1. No exception was thrown during `$pdo->commit()`.
  2. The boolean return value of `$pdo->commit()` was **strictly and identically `true`** (`=== true`).

### 2.3 Proposed Safeguard: Explicit Positive Return Assertion
In `app/Services/SystemRestoreService.php`:
```php
// PROPOSED SAFEGUARD in SystemRestoreService::restore()
$databaseCommitted = false;

// ... [Purge, Ingest, Validation, Media Promotion, Commit Decision INSERT] ...

// Step 18: Execute Transaction Commit with Positive Boolean Return Check
$commitResult = $pdo->commit();

if ($commitResult !== true) {
    throw new RuntimeException("CRITICAL: PDO::commit() returned non-true value. Database commit unconfirmed.");
}

// Strictly set ONLY after commit() positively returns true
$databaseCommitted = true;
$inTransaction = false;

// Step 18b: Post-Commit Quarantine Purge & Resolved Journal Relocation
$this->promotionEngine->purgeQuarantine($publicQuarantine);
$this->promotionEngine->purgeQuarantine($privateQuarantine);
$journal->close();
$this->relocateJournalToResolved($journalPath, $restoreUid);

// Step 18c: Final Audit Update
$audit->update([
    'status' => 'completed',
    'media_files_restored' => $mediaRestoredCount,
    'tables_restored' => [
        'stage' => 'completed',
        'database' => $dbName,
        'table_counts' => $restoredTableCounts,
        'total_records' => $totalRecordsRestored,
        'elapsed_ms' => $elapsedMs,
        'recovery_snapshot_uid' => $recoverySnapshot->backup_uid ?? null,
    ],
    'failure_reason' => null,
]);

return [
    'restore_status' => 'completed',
    'restore_uid' => $restoreUid,
    // ...
];
```

### 2.4 Catch Block Non-Rollback Invariant
In `catch (\Throwable $e)`:
- If `$databaseCommitted === true`:
  - **No `rollbackQuarantine()` is ever called.**
  - **No `$pdo->rollBack()` is ever called.**
  - Quarantined files and active WAL are permanently preserved on disk for manual operator triage.
  - Audit update attempt is wrapped in a dedicated `try/catch` and updates `status` to `'completed'` with `failure_reason = 'POST_COMMIT_WARNING: Cleanup failed: ' . $e->getMessage()`.
- If `$databaseCommitted === false`:
  - Standard rollback occurs (`$pdo->rollBack()`, `rollbackQuarantine()`).
- **Classification:** **PROPOSED** (Guarantees zero media rollback post-commit under all error modes).

---

## 3. ARCHIVE SCANNER: ZIP SYMLINK AND PATH SECURITY SPECIFICATION

### 3.1 Verified Source Facts (ZipArchive Attribute Inspection in StockMate)
Inspection of `app/Services/MediaStagingService.php` lines 192–201 reveals existing validated patterns in the repository:
```php
// Using getExternalAttributesIndex to inspect Unix mode
$opsys = null;
$attr = null;
if ($zip->getExternalAttributesIndex($i, $opsys, $attr)) {
    $unixMode = ($attr >> 16) & 0170000;
    if ($unixMode === 0120000) {
        throw new PathSecurityException("Archive-level symlink entry rejected: '{$entryName}'");
    }
}
```
- In PKZIP format on Unix systems, the file mode is stored in the high 16 bits of the external file attributes.
- Mode `0120000` (`S_IFLNK`) designates a symbolic link.

### 3.2 Proposed Safeguards for `SystemAuditArchivesCommand`
The archive scanner must implement comprehensive pre-extraction validation of every central-directory entry before reading or decompressing any data:

#### A. Comprehensive Symlink Rejection
For every entry index `$i` in `ZipArchive`:
```php
$opsys = null;
$attr = null;
if ($zip->getExternalAttributesIndex($i, $opsys, $attr)) {
    // Check Unix symlink bit
    $unixMode = ($attr >> 16) & 0170000;
    if ($unixMode === 0120000) {
        throw new SecurityViolationException("Security violation: Archive contains forbidden symlink entry '{$entryName}'");
    }
}
```

#### B. Path Sanitization & Traversal Defense
Every entry name `$entryName` must pass strict lexical checks:
1. **NUL Byte Detection:** If `str_contains($entryName, "\0")`, reject immediately.
2. **Path Traversal Sequences:** If `str_contains($entryName, '..')`, reject immediately.
3. **Absolute Unix Paths:** If `str_starts_with($entryName, '/')`, reject immediately.
4. **Windows Absolute & Drive Paths:** If `preg_match('/^[a-zA-Z]:[\\\\\\/]/', $entryName)`, reject immediately.
5. **Windows UNC Paths:** If `str_starts_with($entryName, '\\\\')` or `str_starts_with($entryName, '//')`, reject immediately.
6. **Backslash Normalized Check:** If `str_contains($entryName, '\\')`, reject immediately.

#### C. Zip Bomb & Resource Constraints
Before processing any archive entries:
1. **Total Entry Count:** `$zip->numFiles <= 100000` (`MAX_FILE_COUNT`).
2. **Cumulative Decompressed Size:**
   ```php
   $totalUncompressedBytes = 0;
   for ($i = 0; $i < $zip->numFiles; $i++) {
       $stat = $zip->statIndex($i);
       $size = $stat['size'] ?? 0;
       $compSize = $stat['comp_size'] ?? 0;
       $totalUncompressedBytes += $size;

       // Single entry size limit (50 MB)
       if ($size > 52428800) {
           throw new SecurityViolationException("Entry '{$stat['name']}' exceeds max single file limit (50MB).");
       }

       // Compression ratio limit on files > 1MB (max 50:1)
       if ($size > 1048576 && $compSize > 0) {
           if (($size / $compSize) > 50.0) {
               throw new SecurityViolationException("Entry '{$stat['name']}' exceeds max compression ratio (50:1).");
           }
       }
   }

   // Cumulative archive limit (500 MB)
   if ($totalUncompressedBytes > 524288000) {
       throw new SecurityViolationException("Cumulative archive size exceeds 500MB limit.");
   }
   ```

#### D. Original File Immutability Protocol
- Original `.smb` archive files in `storage/app/backups/system` are opened strictly with mode `'rb'`.
- Zero writes, zero renames, zero unlinks.
- Pre/post inspection computes:
  - `pre_hash === post_hash`
  - `pre_size === post_size`
  - `pre_mtime === post_mtime`
- If any check fails, throws `SecurityImmutabilityViolationException`.
- **Classification:** **PROPOSED** (Comprehensive edge-case security specification).

---

## 4. FINAL EXACT IMPLEMENTATION & MODIFICATION ALLOWLIST (RECONCILED)

### 4.1 Proposed New Files (5 Files — Strictly Sub-Gate 3.3.6B Scope)
1. `tests/Feature/ShadowDatabaseRestoreTest.php` (TEST-01: successful restore against `digital_inventory_pos_shadow_test` using shadow-seeded invariant replica).
2. `tests/Feature/RestoreFailureInjectionTest.php` (FINJ-01, FINJ-02, FINJ-04, FINJ-05).
3. `tests/Feature/RestoreCrashRecoveryFailureInjectionTest.php` (FINJ-03, FINJ-06, FINJ-07).
4. `app/Console/Commands/SystemAuditArchivesCommand.php` (Two-tier read-only archive scanner with symlink, path, and resource bounds).
5. `tests/Feature/SystemArchiveForensicAuditTest.php` (Unit tests for archive scanner).

### 4.2 Proposed Modifications to Existing Core Services (2 Files Only)
1. `app/Services/SystemRestoreService.php`:
   - Introduce `$databaseCommitted = false`.
   - Require `$pdo->commit() === true` before setting `$databaseCommitted = true`.
   - Post-commit catch guard permanently prohibiting `rollbackQuarantine()`.
   - Update audit status to `'completed'` with `failure_reason` warnings post-commit.
2. `app/Services/SystemRestoreCrashRecoveryService.php`:
   - Query commit decisions with `LIMIT 2` to detect duplicates.
   - If duplicates or unexpected status strings are found, fail closed to `null` (`UNCERTAIN_COMMIT`).
   - Return `false` strictly when verified 0 rows exist or status is explicitly terminal abort.

---

## 5. REMAINING BLOCKERS & AUTHORIZATION CHECKLIST

### Blockers:
1. **User Implementation Authorization:** Implementation cannot begin without explicit user instruction.
2. **Core Service Hardening Approval:** User approval of the 2 service modifications is required before FINJ-03, FINJ-06, and FINJ-07 can be executed.

### Authorization Checklist:
- [ ] Sub-Gate 3.3.6A foundation certified and active (`stockmate_shadow_net`).
- [ ] Invariant `stock_movements.id=3234` canonical SHA-256 certified on live database.
- [ ] User provides explicit, unprompted instruction to implement Sub-Gate 3.3.6B.
- [ ] Proposed 5 new files and 2 service modifications explicitly approved.
- [ ] Zero live database interactions permitted.
- [ ] All 200 system backup archive files and 28 backup database records remain untouched.

---

## 6. EXPLICIT STOPPING STATEMENT

**This document represents Sub-Gate 3.3.6B Technical Specification Revision 5.**
- **No implementation code has been written.**
- **No existing source files have been modified.**
- **No restore operations or failure injections have been executed.**
- **No Docker containers, networks, or volumes have been started, altered, or deleted.**
- **Zero database connections or SQL queries were executed against any database during this phase.**
- Execution has stopped. A separate, explicit authorization from the user is strictly required before any implementation work may begin.
