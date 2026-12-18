# STOCKMATE — PRE-PUSH DEPLOYMENT READINESS AUDIT (REVISION 8)
## Final Consistency, Tracked-Count Reconciliation & Hardened Recovery Audit

**Project:** StockMate Inventory & POS Multi-Tenant SaaS  
**Repository Path:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Production URL:** `https://stockmate.pnextmedia.com`  
**Active Branch:** `main`  
**Expected HEAD Commit:** `858ca048dd6cd505d950d652541e9005bcd35481` (*"feat: harden StockMate POS, inventory, payments and security"*)  
**Remote:** `origin` (`git@github.com:asifkst5555/StockMate.git`)  
**Audit Document:** Revision 8 (Tracked-File Reconciliation, Preconditioned Git Rollback & Option-File Hardening)  
**Date:** November 28, 2026  
**Auditor:** Independent Systems & Security Auditor (Google DeepMind Antigravity)  
**Execution Mode:** STRICT READ-ONLY MODE (Zero Git mutations, Zero database queries/writes, Zero Docker operations)  

---

## 1. Executive Verdict & Core Reconciliations

```
========================================================================================
FINAL AUDIT VERDICT: READY WITH CONDITIONS
(Awaiting Explicit User Authorization for Selective Staging & Operator Preflight)
========================================================================================
1. Tracked Modifications Reconciled:
   - Current local working tree: 21 tracked modified files (from 'git diff --name-only').
   - Destined for 62-file allowlist: 20 application/config/test files.
   - Excluded from allowlist & preserved: 1 file ('.phpunit.result.cache').
   - Post-authorization staging state: 22 tracked modified files (after updating .gitignore).
2. Production Git Recovery Hardened: Prohibits unverified rollbacks; defines 6 mandatory
   preconditions before 'git reset --keep' can run; halts in maintenance mode if violated.
3. Complete MySQL Option-File Safety: Validates port (1-65535), escapes quotes/slashes,
   rejects CR/LF, checks file_put_contents status, sets 0600 permissions, and corrects
   signal traps to prevent continuation on INT/TERM/HUP.
4. Protected Invariant 3234 Language: Confirms canonical 'type=sale' (VARCHAR(50)).
   Explicitly distinguishes historical development evidence from unverified production state.
5. Mathematical Disjointness: 62-file allowlist and 26-file quarantine are 100% disjoint.
========================================================================================
```

---

## 2. Tracked-File Counts Reconciliation

A precise distinction must be maintained between current working-tree state, post-authorization staging state, and excluded local artifacts.

### 2.1 Three Distinct Tracked-File Subsets

```
+---------------------------------------------------------------------------------------------------+
|                                  TRACKED-FILE RECONCILIATION MATRIX                              |
+-----------------------------------+-----------------------------------+---------------------------+
| Subset Classification             | File Count & Status               | Detailed Itemization      |
+-----------------------------------+-----------------------------------+---------------------------+
| Subset A:                         | 21 Files                          | The 21 files currently    |
| Current Tracked Working-Tree      | (Confirmed via                    | returned by               |
| Modifications                     |  'git diff --name-only')          | 'git diff --name-only'    |
+-----------------------------------+-----------------------------------+---------------------------+
| Subset B:                         | Current: 20 Files                 | 20 application files.     |
| Tracked Files Included in the     | Post-Authorization: 21 Files      | Expands to 21 when        |
| 62-File Release Allowlist         | (After .gitignore is modified)    | .gitignore is modified    |
|                                   |                                   | upon authorized staging.  |
+-----------------------------------+-----------------------------------+---------------------------+
| Subset C:                         | 1 File                            | '.phpunit.result.cache'   |
| Tracked Files Strictly Excluded   | (Preserved untouched on disk;     | Remains in working tree,  |
| from Staging & Release            |  never staged in Git index)       | unstaged, uncommitted.    |
+-----------------------------------+-----------------------------------+---------------------------+
```

### 2.2 Reconciled Breakdown Across Local Lifecycle States

#### State 1: Current Read-Only Audit State (Pre-Authorization)
- **Tracked modified files in working tree:** **21 files** (20 application files + 1 `.phpunit.result.cache`).
- **`.gitignore` status:** Clean, unmodified, tracked in Git (0 modifications).
- **Tracked modified files destined for allowlist:** **20 files**.
- **Tracked modified files excluded from allowlist:** **1 file** (`.phpunit.result.cache`).
- **Untracked files destined for allowlist:** **41 files**.
- **Pending allowlist addition:** `.gitignore` (becomes file #42 untracked-change / #21 tracked-modified upon operator edit).

#### State 2: Post-Authorization Staging State (Following Idempotent `.gitignore` Update)
- **Tracked modified files in working tree:** **22 files** (21 approved files + 1 excluded `.phpunit.result.cache`).
- **Tracked modified files staged for release:** **21 files** (20 application files + 1 `.gitignore`).
- **Untracked new files staged for release:** **41 files**.
- **Total staged files in release commit:** **Exactly 62 files** ($21 \text{ tracked} + 41 \text{ untracked} = 62$).
- **Tracked modified files unstaged in working tree:** **1 file** (`.phpunit.result.cache`).

> [!IMPORTANT]
> **Preservation Guarantee:** `.phpunit.result.cache` is never discarded via `git checkout --`, never deleted, and never altered. It remains in the working tree, unstaged, preserving local development test history.

---

## 3. Hardened Production `git reset --keep` Recovery

### 3.1 Why `git reset --keep` Is Not Unconditionally Safe
`git reset --keep <commit>` resets the current branch head to `<commit>` and updates files in the working tree that differ between `<commit>` and `HEAD`. If any file that differs between `<commit>` and `HEAD` has local uncommitted changes, Git **aborts the reset** to avoid overwriting them.

However, `git reset --keep` is **not** unconditionally non-destructive:
- If uncommitted changes exist in files that are *identical* between `<commit>` and `HEAD`, Git leaves those changes untouched in the working tree, which could leave untracked artifacts or modified configs active.
- If an unexpected file was created during a failed deployment step, `git reset --keep` will not touch it, potentially leaving broken autoloader files or stale cache artifacts.
- If the repository was left in a detached HEAD or non-fast-forward state, running `git reset --keep` without verifying preconditions can compound repository corruption.

### 3.2 The Six Mandatory Preconditions Before Rollback Execution
Before any code rollback command is executed on the production server, the operator/script must verify all six preconditions:

1. **Precondition 1 (Active Branch):** The active branch must be verified as `main`:
   ```bash
   [ "$(git branch --show-current)" = "main" ] || exit 1
   ```
2. **Precondition 2 (Current Deployment HEAD):** The current `HEAD` must match the freshly merged release commit `${FETCHED_HASH}`:
   ```bash
   [ "$(git rev-parse HEAD)" = "${FETCHED_HASH}" ] || exit 1
   ```
3. **Precondition 3 (Verified Previous Release Commit):** The `${PREV_COMMIT}` reference must be non-empty, a valid 40-character SHA, and verified to exist in Git object storage:
   ```bash
   [ -n "${PREV_COMMIT}" ] && git cat-file -e "${PREV_COMMIT}^{commit}" || exit 1
   ```
4. **Precondition 4 (Clean Baseline Working Tree):** The working tree was verified clean before deployment was initiated (`git status --porcelain` was completely empty).
5. **Precondition 5 (No Unexpected Working-Tree Changes):** Running `git status --porcelain` currently reports zero staged or unstaged modifications outside expected ignored vendor/storage directories.
6. **Precondition 6 (Confirmed Fast-Forward Ancestry):** Git confirms that `${PREV_COMMIT}` is a direct cryptographic ancestor of `${FETCHED_HASH}`:
   ```bash
   git merge-base --is-ancestor "${PREV_COMMIT}" "${FETCHED_HASH}" || exit 1
   ```

### 3.3 Fail-Closed Maintenance Protocol
If **ANY** of the six preconditions fails:
- **DO NOT execute `git reset --keep`.**
- **DO NOT execute destructive commands (`git reset --hard`, `git checkout -f`, `git clean -fd`).**
- **KEEP MAINTENANCE MODE ACTIVE (`php artisan down`).**
- Preserve the exact working-tree state, vendor directory, logs, and Git index for immediate human engineering triage.

---

## 4. Complete MySQL Option-File Safety & Credential Lifecycle

### 4.1 Strict Escaping, Validation & INI Injection Defense
MySQL client option files (read via `mysqldump --defaults-extra-file=...`) parse key-value pairs line by line. To prevent option injection, syntax errors, or password leakage:

1. **Consistent Escaping:** In MySQL option files, double quotes enclose values. Within double quotes:
   - Every backslash (`\`) must be escaped as `\\`.
   - Every double quote (`"`) must be escaped as `\"`.
   - Both username, password, and host must undergo identical escaping.
2. **TCP Port Validation:** The port must be strictly validated as a numeric integer between `1` and `65535`. Non-numeric or out-of-bounds values trigger an immediate fatal exit.
3. **CR/LF Rejection:** Carriage returns (`\r`) and line feeds (`\n`) in credentials could break the option file format or inject arbitrary client flags (e.g. `plugin-dir` or `init-command`). Any occurrence of `\r` or `\n` in username, password, host, or port triggers an immediate abort.
4. **Write Status Verification:** The return status of `file_put_contents()` must be checked. If it returns `false` or `0` bytes written, configuration creation fails closed.
5. **Permissions & Umask:** Restrictive `umask 077` is enforced. Directory `~/backups/` is set to mode `0700`. The temporary configuration file is set to mode `0600`.

### 4.2 Robust Signal Trap & Lifecycle Script
In Bash, trapping signals (`INT`, `TERM`, `HUP`) must clean up credentials and **immediately exit** with the appropriate signal exit code ($128 + \text{signal}$), preventing execution from continuing into subsequent commands:

```bash
# ------------------------------------------------------------------------------
# HARDENED BACKUP CREDENTIAL LIFECYCLE
# ------------------------------------------------------------------------------
umask 077
BACKUP_DIR="${HOME}/backups"
mkdir -p "${BACKUP_DIR}"
chmod 0700 "${BACKUP_DIR}"

TEMP_CNF=$(mktemp "${BACKUP_DIR}/.my.cnf.XXXXXX")
chmod 0600 "${TEMP_CNF}"

# Signal-safe cleanup handlers: ensure execution terminates immediately upon signal
cleanup_and_exit() {
    local sig="$1"
    local code="$2"
    rm -f "${TEMP_CNF:-}"
    trap - "${sig}"
    kill -s "${sig}" $$ 2>/dev/null || exit "${code}"
}

trap 'rm -f "${TEMP_CNF:-}"' EXIT
trap 'cleanup_and_exit INT 130' INT
trap 'cleanup_and_exit TERM 143' TERM
trap 'cleanup_and_exit HUP 129' HUP

# Extract and validate credentials safely via PHP Dotenv
php -r '
    require __DIR__."/vendor/autoload.php";
    $dotenv = Dotenv\Dotenv::createImmutable(__DIR__);
    $dotenv->safeLoad();

    $user = $_ENV["DB_USERNAME"] ?? "root";
    $pass = $_ENV["DB_PASSWORD"] ?? "";
    $host = $_ENV["DB_HOST"] ?? "127.0.0.1";
    $portRaw = $_ENV["DB_PORT"] ?? "3306";

    // 1. Port Validation (1 - 65535)
    if (!ctype_digit((string)$portRaw)) {
        fwrite(STDERR, "CRITICAL: Non-numeric database port: {$portRaw}\n");
        exit(1);
    }
    $port = (int)$portRaw;
    if ($port < 1 || $port > 65535) {
        fwrite(STDERR, "CRITICAL: Database port out of range: {$port}\n");
        exit(1);
    }

    // 2. Reject CR/LF in ALL fields
    foreach (["DB_USERNAME" => $user, "DB_PASSWORD" => $pass, "DB_HOST" => $host] as $name => $val) {
        if (str_contains($val, "\r") || str_contains($val, "\n")) {
            fwrite(STDERR, "CRITICAL: Illegal CR/LF newline character in {$name}\n");
            exit(1);
        }
    }

    // 3. Consistent Escaping (Backslashes first, then double quotes)
    $escUser = str_replace(["\\", "\""], ["\\\\", "\\\""], $user);
    $escPass = str_replace(["\\", "\""], ["\\\\", "\\\""], $pass);
    $escHost = str_replace(["\\", "\""], ["\\\\", "\\\""], $host);

    $cnf = "[client]\nuser = \"{$escUser}\"\npassword = \"{$escPass}\"\nhost = \"{$escHost}\"\nport = {$port}\n";

    // 4. Verify file_put_contents status
    $bytes = file_put_contents($argv[1], $cnf);
    if ($bytes === false || $bytes === 0) {
        fwrite(STDERR, "CRITICAL: Failed writing option file or wrote 0 bytes.\n");
        exit(1);
    }
' "${TEMP_CNF}"
PHP_EXIT=$?

if [ $PHP_EXIT -ne 0 ]; then
    echo "ABORTING DEPLOYMENT: Database option file creation failed."
    rm -f "${TEMP_CNF}"
    exit 1
fi
```

### 4.3 Forensic Preservation of Incomplete Artifacts
If `mysqldump` fails, produces an empty file, or fails the `Dump completed` trailer check:
- **Never delete the dump file.**
- Rename the file atomically:
  ```bash
  mv "${DB_DUMP_FILE}" "${DB_DUMP_FILE}.failed_${TIMESTAMP}"
  ```
- This guarantees the file cannot be utilized by any restore tool while preserving forensic evidence for disk space, network, or table corruption investigations.

---

## 5. Protected Invariant 3234 Language & Verification Boundaries

### 5.1 Canonical Record Definition
- **Table:** `stock_movements`
- **Primary Key:** `id = 3234`
- **Canonical Representation:**
  ```text
  id = 3234
  tenant_id = f58e82d5-2dd0-460a-be33-2a6b8cda9ad1
  warehouse_id = 1
  product_id = 1369
  type = sale
  quantity_change = -1.0000
  quantity_before = 54.0000
  quantity_after = 53.0000
  unit_cost = 8.9900
  reference_type = App\Models\Sale
  reference_id = 546
  user_id = 2
  ```
- **Canonical SHA-256 Checksum:**
  `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`

### 5.2 Strict Distinction Between Historical and Production Status
> [!WARNING]
> **Production Status:** The production database row for `stock_movements.id = 3234` is **CURRENTLY UNVERIFIED**.
> Antigravity has not connected to the Hostinger MySQL instance, executed queries, or inspected production records.
> The canonical SHA-256 checksum is an immutable historical baseline for comparison. It must be independently verified by the authorized human operator during production preflight.

---

## 6. Exact 62-File Allowlist & 26-File Quarantine Reconfirmation

### 6.1 Mathematical Disjointness Proof
- **Release Allowlist ($\mathcal{A}$):** Exactly **62 unique files**.
- **Quarantine Scope ($\mathcal{Q}$):** Exactly **26 unique files**.
- **Intersection Check:** $\mathcal{A} \cap \mathcal{Q} = \emptyset$. Zero files overlap.

### 6.2 The Exact 62-File Release Allowlist
```
# Repository Configuration (1 File)
.gitignore

# Database Migrations (3 Files - Additive Only)
database/migrations/2026_11_26_150000_add_email_verification_to_sadmin_settings.php
database/migrations/2026_11_26_180000_create_store_backups_and_restore_audits_tables.php
database/migrations/2026_11_26_190000_create_system_backups_and_system_restore_audits_tables.php

# Gate 3.3.1 Global Email Verification (9 Files)
app/Http/Controllers/API/AuthController.php
app/Http/Controllers/Sadmin/SadminSettingAPIController.php
app/Repositories/SadminSettingRepository.php
app/helpers.php
app/Http/Middleware/EnsureEmailIsVerified.php
resources/pos/src/components/admin/AdminSettings/SettingSidebar.jsx
resources/pos/src/components/admin/AdminSettings/SystemSettings.jsx
resources/pos/src/components/admin/AdminSettings/AuthSecuritySettings.jsx
resources/pos/src/components/admin/AdminSettings/AuthSettings.jsx

# Gate 3.3.2 Store Backup & Restore (11 Files)
routes/api.php
app/Models/StoreBackup.php
app/Models/StoreRestoreAudit.php
app/Policies/StoreBackupPolicy.php
app/Http/Controllers/API/StoreBackupController.php
app/Services/StoreBackupService.php
app/Services/StoreRestoreService.php
resources/pos/src/components/store_backup/StoreBackup.jsx
resources/pos/src/config/asideConfig.js
resources/pos/src/routes.js
resources/pos/src/locales/en.json

# Gate 3.3.3 System Backup & Pruning (9 Files)
routes/sadmin.php
app/Models/SystemBackup.php
app/Models/SystemRestoreAudit.php
app/Policies/SystemBackupPolicy.php
app/Http/Controllers/Sadmin/SystemBackupController.php
app/Http/Resources/SystemBackupResource.php
app/Http/Resources/SystemBackupCollection.php
app/Services/SystemBackupService.php
app/Console/Commands/SystemBackupPruneCommand.php

# Gate 3.3.4 Test Database Isolation Guard (5 Files)
phpunit.xml
tests/CreatesApplication.php
tests/TestCase.php
tests/TestDatabaseGuard.php
tests/Unit/DatabaseIsolationGuardTest.php

# Gate 3.3.5 Core Durability, Capacity, Staging & Quiescence (19 Files)
app/Console/Kernel.php
app/Http/Kernel.php
app/Http/Middleware/PreventRequestsDuringMaintenance.php
app/Providers/AppServiceProvider.php
app/Enums/DurabilityState.php
app/Exceptions/FilesystemDurabilityException.php
app/Exceptions/FilesystemCapacityException.php
app/Exceptions/MediaStagingException.php
app/Exceptions/PathSecurityException.php
app/Services/DirectoryDurabilityHandler.php
app/Services/RestoreOperationalGuard.php
app/Services/RestoreWriterLock.php
app/Services/FilesystemCapacityService.php
app/Services/BackupRetentionService.php
app/Services/MediaStagingService.php
app/Services/StagingGarbageCollectionService.php
app/Services/StorageReconciliationService.php
app/Http/Middleware/RestoreQuiescenceGuardMiddleware.php
app/Jobs/Middleware/RestoreQuiescenceQueueMiddleware.php

# Gate 3.3.5 Safe Diagnostic Commands (3 Files)
app/Console/Commands/SystemCleanupStaleArtifactsCommand.php
app/Console/Commands/SystemAuditStorageCommand.php
app/Console/Commands/SystemRestoreQuiescenceStatusCommand.php

# Frontend Compiled Production Assets (2 Files)
public/js/app.js
public/mix-manifest.json
```

---

## 7. Explicit List of Actions NOT Performed (Strict Mode Compliance)

- **Zero** files staged (`git diff --cached` remains completely empty).
- **Zero** commits created.
- **Zero** git checkouts, resets, cleans, stashes, or index manipulations were run.
- **Zero** project source files modified (including `.gitignore`).
- **Zero** database queries, migrations, or connections executed (local DB and production DB untouched).
- **Zero** Docker containers started, stopped, or modified.
- **Zero** production network requests or deployments initiated.

---

## 8. Recommended Next Authorized Action

Upon review and formal acceptance of Revision 8:
1. Provide explicit user authorization to execute the idempotent `.gitignore` append and selective staging of the exact 62 allowlisted files on the local machine.
2. Run the process-substitution exact-set comparison script to assert exit status 0 (exact match).
3. Commit and push to GitHub `origin main`.
4. Authorize the production DevOps engineer to begin the Hostinger Preflight & Non-Destructive Deployment Runbook.

---

## 9. Final Audit Verdict & Stopping Statement

```
========================================================================================
                      FINAL AUDIT VERDICT (REVISION 8)
========================================================================================

  VERDICT:                     READY WITH CONDITIONS
                               (READY FOR SELECTIVE STAGING UPON USER AUTHORIZATION)

  ALLOWLIST COUNT:             EXACTLY 62 FILES (21 tracked modified + 41 untracked)
  QUARANTINED FILES:           EXACTLY 26 FILES (Gate 3.3.6A/B, shadow scripts, draft models)
  TRACKED-COUNT AUDIT:         RECONCILED (21 working tree; 20 allowlist + 1 cache excluded)
  STAGING VERIFICATION:        PROCESS SUBSTITUTION WITH EXPLICIT EXIT STATUS (Zero disk)
  MIGRATION SCOPE:             EXACT SET EQUALITY (Across all registered paths)
  COMPOSER RECOVERY:           NON-DESTRUCTIVE (Subject to 6 verified preconditions)
  CREDENTIAL SECURITY:         0600 EPHEMERAL CONFIG (Escaped quotes/slashes, port 1-65535,
                               no CR/LF, signal-safe cleanup traps)
  DATA INVARIANT 3234:         CANONICAL SPECIFICATION (type=sale, SHA-256 reference;
                               production status declared UNVERIFIED)

========================================================================================
```

> [!IMPORTANT]
> **STRICT AUDIT STOPPING STATEMENT:**
> Antigravity execution is now halted. All verification protocols, failure recovery architectures, and safety matrices are fully reconciled and documented. No further actions will be taken without explicit operator authorization.
