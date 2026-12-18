# STOCKMATE — PRE-PUSH DEPLOYMENT READINESS AUDIT (REVISION 21)
## Master Closure: Full 62-Path Git Reconciliation, Atomic Output Complete-Write Verification & 39-Test Empirical Suite

**Project:** StockMate Inventory & POS Multi-Tenant SaaS  
**Repository Path:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Production URL:** `https://stockmate.pnextmedia.com`  
**Active Branch:** `main`  
**Expected HEAD Commit:** `858ca048dd6cd505d950d652541e9005bcd35481` (*"feat: harden StockMate POS, inventory, payments and security"*)  
**Remote:** `origin` (`git@github.com:asifkst5555/StockMate.git`)  
**Audit Document:** Revision 21 (Complete 62-Path Reconciliation, Atomic Complete-Write Verification, 26 Quarantined Paths & 39/39 Test Suite)  
**Date:** November 28, 2026  
**Auditor:** Independent Systems & Security Auditor (Google DeepMind Antigravity)  
**Execution Mode:** STRICT READ-ONLY MODE (Zero Git mutations, Zero source file edits, Zero database queries/writes, Zero Docker operations)  

---

## 1. Executive Summary & Verdict

```
========================================================================================
                      FINAL AUDIT VERDICT: READY FOR FINAL REVIEW
                (Awaiting Explicit User Authorization for Staging & Preflight)
========================================================================================
  1. EXACT RELEASE ALLOWLIST (62):     20 Tracked Modified + 1 Tracked Clean (.gitignore)
                                       + 41 Untracked New Files (Fully Enumerated & Reconciled).
  2. 62-PATH RECONCILIATION TABLE:     100% of allowlist paths physically exist (62/62), 0% are
                                       ignored (0/62), and 0% are currently staged (0/62).
  3. COMPLETE QUARANTINE SCOPE:        26 Unique Files Categorized (Categories A, B, C, D).
  4. DISJOINTNESS CERTIFICATION:       Exact-set comparison confirms that the 62-file release
                                       allowlist and 26-file quarantine inventory have no
                                       overlapping paths (A ∩ Q = ∅).
  5. EXCLUDED TRACKED CACHE:           .phpunit.result.cache (Preserved on disk, strictly excluded).
  6. ATOMIC WRITE COMPLETION CHECK:    `f.write(expected_bytes)` return value is explicitly verified
                                       against `len(expected_bytes)`; short write or I/O exception
                                       fails closed (Exit 1), preserves destination, and unlinks tmp.
  7. UNAMBIGUOUS SIGTERM EVIDENCE:     ChildExitStatus: 143 (confirmed);
                                       TempDirExistsAfterExit: False (confirmed);
                                       TempDirRemoved: True (confirmed unlinked by EXIT trap);
                                       SiblingPreserved: True (confirmed untouched).
  8. EXPLICIT PRINTF STATUS CAPTURE:   Explicit `PRINTF_STATUS=$?`; non-zero exit fails closed with
                                       Exit 2; non-empty file asserted; validation never runs on failure.
  9. EXPECTED-STREAM EXIT MAPPING:     Expected allowlist stream validation failure (EXP_STATUS=1)
                                       maps strictly to Exit 1; Exit 2 reserved for execution errors.
 10. DIRECTORY PERMISSION SECURITY:    Both staging verifier and pre-rollback guard independently verify
                                       resulting mode via stat after chmod 0700; fails closed if not 700.
 11. PRE-ROLLBACK GUARD VS PRECONDITIONS: Working-tree cleanliness check (pre-rollback guard) is
                                       formally distinguished from complete rollback preconditions.
 12. REPRODUCIBLE TEST SUITE (39/39):  All 39 test scenarios executed and verified in isolated macOS
                                       environment (9 exit-code + 2 write + 6 permission + 17 guard + 5 write-check).
                                       Test harness preserved under /tmp/run_all_rev21_tests.sh.
 13. HARD-LINK INODE PRESERVATION:     POSIX link(2) with non-empty inode equality checks; independent
                                       post-chmod inspection of 0600 mode on shared inode; zero mv fallback.
 14. MAINTENANCE SENTINEL BOUNDARIES:  'storage/framework/down' physical sentinel check defined;
                                       explicitly notes it does NOT block static assets, bypass
                                       tokens, proxy caches, or background queue workers.
 15. PROTECTED INVARIANT 3234:         Canonical 'type=sale' (VARCHAR(50)); production status
                                       declared strictly UNVERIFIED (zero database connections).
========================================================================================
```

---

## 2. Revision 20 Review Findings & Exact Corrections

### 2.1 Resolution of Revision 20 Section 10 Discrepancy (41 Untracked Release Files)
In Revision 20, Section 1 boasted 41 untracked release files, but Section 10 ("Read-Only Git Status Verification") displayed `git status --porcelain` output that only enumerated the 21 tracked modified files and collapsed untracked directories (`app/Enums/`, `app/Exceptions/`, `app/Services/`, etc.). This left the 41 untracked release files unenumerated in Section 10.
- **Correction Implemented (Revision 21):**
  - Section 6 provides a machine-readable, comprehensive 62-path reconciliation table independently evaluating every single file across physical existence, tracked status, staged status, ignored status, and release match.
  - Section 10 now explicitly lists all 41 untracked release files individually alongside the 20 tracked modified files and the 1 tracked clean configuration file (`.gitignore`).

### 2.2 Atomic Complete-Write Verification in `validate_and_sort_atomic`
In Revision 20, `validate_and_sort_atomic` invoked `f.write(expected_bytes)` but did not inspect the integer byte count returned by `write()`. On a filesystem experiencing quota exhaustion or partial write truncation, a partial stream could have been written, flushed, and replaced without detecting the incomplete write.
- **Correction Implemented (Revision 21):**
  - In Python 3, `io.BufferedWriter.write()` returns the number of bytes written.
  - We explicitly capture `bytes_written = f.write(expected_bytes)` and assert `bytes_written == len(expected_bytes)`.
  - If `bytes_written != len(expected_bytes)` or any write exception is raised:
    1. Execution fails closed immediately with exit status `1` (`EXIT_PRE_REPLACEMENT_FAILURE`).
    2. `os.replace()` is bypassed completely.
    3. If the destination file already existed, it is preserved completely intact and unmodified.
    4. The `finally` block unlinks only the newly created temporary file (`tmp_path`), leaving zero orphan files.
  - Five isolated empirical tests (Tests 35 through 39) verify full write, simulated short write, write exception, existing destination preservation, and temporary file cleanup.

---

## 3. Complete Staging Verifier Script with Write Completion Verification (Revision 21)

```bash
#!/usr/bin/env bash
# ==============================================================================
# STOCKMATE NUL-SAFE EXACT-SET STAGING VERIFICATION SCRIPT (REVISION 21)
# ==============================================================================
# Calling Contract:
#   0 = Exact match, full directory-sync durability confirmed.
#   1 = Staging-set mismatch (extra/missing files) or pre-replacement validation abort.
#   2 = Execution error (Git failure, Python failure, cmp failure, write/permission failure).
#   3 = Exact match, but parent-directory fsync durability warning occurred.
# ==============================================================================
set -u

EXPECTED_FILES=(
  ".gitignore"
  "app/Console/Commands/SystemAuditStorageCommand.php"
  "app/Console/Commands/SystemBackupPruneCommand.php"
  "app/Console/Commands/SystemCleanupStaleArtifactsCommand.php"
  "app/Console/Commands/SystemRestoreQuiescenceStatusCommand.php"
  "app/Console/Kernel.php"
  "app/Enums/DurabilityState.php"
  "app/Exceptions/FilesystemCapacityException.php"
  "app/Exceptions/FilesystemDurabilityException.php"
  "app/Exceptions/MediaStagingException.php"
  "app/Exceptions/PathSecurityException.php"
  "app/Http/Controllers/API/AuthController.php"
  "app/Http/Controllers/API/StoreBackupController.php"
  "app/Http/Controllers/Sadmin/SadminSettingAPIController.php"
  "app/Http/Controllers/Sadmin/SystemBackupController.php"
  "app/Http/Kernel.php"
  "app/Http/Middleware/EnsureEmailIsVerified.php"
  "app/Http/Middleware/PreventRequestsDuringMaintenance.php"
  "app/Http/Middleware/RestoreQuiescenceGuardMiddleware.php"
  "app/Http/Resources/SystemBackupCollection.php"
  "app/Http/Resources/SystemBackupResource.php"
  "app/Jobs/Middleware/RestoreQuiescenceQueueMiddleware.php"
  "app/Models/StoreBackup.php"
  "app/Models/StoreRestoreAudit.php"
  "app/Models/SystemBackup.php"
  "app/Models/SystemRestoreAudit.php"
  "app/Policies/StoreBackupPolicy.php"
  "app/Policies/SystemBackupPolicy.php"
  "app/Providers/AppServiceProvider.php"
  "app/Repositories/SadminSettingRepository.php"
  "app/Services/BackupRetentionService.php"
  "app/Services/DirectoryDurabilityHandler.php"
  "app/Services/FilesystemCapacityService.php"
  "app/Services/MediaStagingService.php"
  "app/Services/RestoreOperationalGuard.php"
  "app/Services/RestoreWriterLock.php"
  "app/Services/StagingGarbageCollectionService.php"
  "app/Services/StorageReconciliationService.php"
  "app/Services/StoreBackupService.php"
  "app/Services/StoreRestoreService.php"
  "app/Services/SystemBackupService.php"
  "app/helpers.php"
  "database/migrations/2026_11_26_150000_add_email_verification_to_sadmin_settings.php"
  "database/migrations/2026_11_26_180000_create_store_backups_and_restore_audits_tables.php"
  "database/migrations/2026_11_26_190000_create_system_backups_and_system_restore_audits_tables.php"
  "phpunit.xml"
  "public/js/app.js"
  "public/mix-manifest.json"
  "resources/pos/src/components/admin/AdminSettings/AuthSecuritySettings.jsx"
  "resources/pos/src/components/admin/AdminSettings/AuthSettings.jsx"
  "resources/pos/src/components/admin/AdminSettings/SettingSidebar.jsx"
  "resources/pos/src/components/admin/AdminSettings/SystemSettings.jsx"
  "resources/pos/src/components/store_backup/StoreBackup.jsx"
  "resources/pos/src/config/asideConfig.js"
  "resources/pos/src/locales/en.json"
  "resources/pos/src/routes.js"
  "routes/api.php"
  "routes/sadmin.php"
  "tests/CreatesApplication.php"
  "tests/TestCase.php"
  "tests/TestDatabaseGuard.php"
  "tests/Unit/DatabaseIsolationGuardTest.php"
)

echo "=== STOCKMATE NUL-SAFE STAGING VERIFICATION ==="

EXPECTED_COUNT="${#EXPECTED_FILES[@]}"
if [ "$EXPECTED_COUNT" -ne 62 ]; then
  echo "INTERNAL ERROR: Expected allowlist count is ${EXPECTED_COUNT}, must be 62!" >&2
  exit 2
fi

# 1. Allocate temporary directory
TMP_DIR=$(mktemp -d "${TMPDIR:-/tmp}/stockmate_staging_verify.XXXXXX") || {
  echo "CRITICAL ERROR: Failed to allocate temporary directory!" >&2
  exit 2
}

# 2. Install EXIT cleanup trap IMMEDIATELY after successful mktemp
cleanup() {
  if [ -n "${TMP_DIR:-}" ] && [ -d "${TMP_DIR}" ]; then
    rm -rf "${TMP_DIR}"
  fi
}
trap cleanup EXIT
trap 'echo "Caught SIGINT. Terminating..." >&2; exit 130' INT
trap 'echo "Caught SIGTERM. Terminating..." >&2; exit 143' TERM
trap 'echo "Caught SIGHUP. Terminating..." >&2; exit 129' HUP

# 3. Apply and independently verify restrictive 0700 permissions
if ! chmod 0700 "${TMP_DIR}"; then
  echo "CRITICAL ERROR: Failed to set 0700 permissions on temporary directory!" >&2
  exit 2
fi

get_dir_mode() {
  stat -c %a "$1" 2>/dev/null || stat -f %Lp "$1" 2>/dev/null
}

ACTUAL_DIR_MODE=$(get_dir_mode "${TMP_DIR}")
if [ -z "${ACTUAL_DIR_MODE}" ] || [ "${ACTUAL_DIR_MODE}" != "700" ]; then
  echo "CRITICAL ERROR: Insecure temporary directory permissions (${ACTUAL_DIR_MODE})! Expected 700." >&2
  exit 2
fi

validate_and_sort_atomic() {
  local src="$1"
  local dst="$2"
  local count="${3:-}"

  /usr/bin/python3 -c '
import sys, os, tempfile, stat

EXIT_SUCCESS = 0
EXIT_PRE_REPLACEMENT_FAILURE = 1
EXIT_POST_REPLACEMENT_DURABILITY_WARNING = 3

src_path = sys.argv[1]
dst_path = sys.argv[2]
expected_count = int(sys.argv[3]) if len(sys.argv) > 3 and sys.argv[3] != "" else None

try:
    with open(src_path, "rb") as f:
        raw = f.read()
except Exception as e:
    sys.stderr.write(f"CRITICAL: Failed to read {src_path}: {e}\n")
    sys.exit(EXIT_PRE_REPLACEMENT_FAILURE)

if not raw:
    sys.stderr.write(f"CRITICAL: Input {src_path} is empty!\n")
    sys.exit(EXIT_PRE_REPLACEMENT_FAILURE)

if not raw.endswith(b"\x00"):
    sys.stderr.write(f"CRITICAL: Stream {src_path} is not correctly NUL-terminated!\n")
    sys.exit(EXIT_PRE_REPLACEMENT_FAILURE)

records = raw.split(b"\x00")
records.pop()

for idx, rec in enumerate(records):
    if len(rec) == 0:
        sys.stderr.write(f"CRITICAL: Empty filename record at index {idx} in {src_path}!\n")
        sys.exit(EXIT_PRE_REPLACEMENT_FAILURE)

if expected_count is not None and len(records) != expected_count:
    sys.stderr.write(f"CRITICAL: Count mismatch in {src_path}! Found {len(records)}, expected {expected_count}\n")
    sys.exit(EXIT_PRE_REPLACEMENT_FAILURE)

if len(records) != len(set(records)):
    sys.stderr.write(f"CRITICAL: Duplicate filename in stream {src_path}!\n")
    sys.exit(EXIT_PRE_REPLACEMENT_FAILURE)

records.sort()

dst_dir = os.path.dirname(os.path.abspath(dst_path))
tmp_fd = None
tmp_path = None
try:
    tmp_fd, tmp_path = tempfile.mkstemp(dir=dst_dir, prefix=".tmp_sorted_", suffix=".nul")
except Exception as e:
    sys.stderr.write(f"CRITICAL: Failed to allocate tempfile in {dst_dir}: {e}\n")
    sys.exit(EXIT_PRE_REPLACEMENT_FAILURE)

cleanup_tmp = True
try:
    os.fchmod(tmp_fd, 0o600)
    st = os.fstat(tmp_fd)
    if stat.S_IMODE(st.st_mode) != 0o600:
        sys.stderr.write(f"CRITICAL: Insecure temporary file permissions {oct(stat.S_IMODE(st.st_mode))}! Expected 0o600.\n")
        sys.exit(EXIT_PRE_REPLACEMENT_FAILURE)

    expected_bytes = b"".join(r + b"\x00" for r in records)

    with os.fdopen(tmp_fd, "wb") as f:
        tmp_fd = None
        bytes_written = f.write(expected_bytes)
        if bytes_written != len(expected_bytes):
            sys.stderr.write(f"CRITICAL: Incomplete write! Written {bytes_written} of {len(expected_bytes)} bytes.\n")
            sys.exit(EXIT_PRE_REPLACEMENT_FAILURE)
        f.flush()
        os.fsync(f.fileno())

    with open(tmp_path, "rb") as vf:
        verified_raw = vf.read()

    if verified_raw != expected_bytes:
        sys.stderr.write("CRITICAL: Verification failure! Mismatched bytes.\n")
        sys.exit(EXIT_PRE_REPLACEMENT_FAILURE)

    os.replace(tmp_path, dst_path)
    cleanup_tmp = False

    try:
        pfd = os.open(dst_dir, os.O_RDONLY)
        try:
            os.fsync(pfd)
        finally:
            os.close(pfd)
    except Exception as e:
        sys.stderr.write(f"WARNING: os.replace() succeeded but parent directory fsync failed: {e}\n")
        sys.exit(EXIT_POST_REPLACEMENT_DURABILITY_WARNING)

    sys.exit(EXIT_SUCCESS)

except Exception as e:
    sys.stderr.write(f"CRITICAL: Pre-replacement failure: {e}\n")
    sys.exit(EXIT_PRE_REPLACEMENT_FAILURE)

finally:
    if tmp_fd is not None:
        try: os.close(tmp_fd)
        except Exception: pass
    if cleanup_tmp and tmp_path and os.path.exists(tmp_path):
        try: os.unlink(tmp_path)
        except Exception: pass
' "$src" "$dst" "${count}"
}

DURABILITY_WARNING=0

# 4. Process Expected Stream with Explicit Command Status Capture
printf '%s\0' "${EXPECTED_FILES[@]}" \
  > "${TMP_DIR}/expected_raw.nul" \
  2> "${TMP_DIR}/printf_err.log"

PRINTF_STATUS=$?

if [ "$PRINTF_STATUS" -ne 0 ]; then
  echo "CRITICAL: printf failed with status ${PRINTF_STATUS}" >&2
  [ -f "${TMP_DIR}/printf_err.log" ] && cat "${TMP_DIR}/printf_err.log" >&2
  exit 2
fi

if [ ! -s "${TMP_DIR}/expected_raw.nul" ]; then
  echo "CRITICAL: Expected allowlist stream is empty after writing" >&2
  exit 2
fi

validate_and_sort_atomic "${TMP_DIR}/expected_raw.nul" "${TMP_DIR}/expected_sorted.nul" "${EXPECTED_COUNT}"
EXP_STATUS=$?

if [ $EXP_STATUS -eq 3 ]; then
  echo "WARNING: Expected allowlist replaced with durability warning." >&2
  DURABILITY_WARNING=1
elif [ $EXP_STATUS -eq 1 ]; then
  echo "CRITICAL ERROR: Expected allowlist stream validation failed (Code 1)!" >&2
  exit 1
elif [ $EXP_STATUS -ne 0 ]; then
  echo "CRITICAL ERROR: Unexpected validator exit status ${EXP_STATUS}!" >&2
  exit 2
fi

# 5. Capture Git Staged Index
git -c core.quotePath=false diff --cached --name-only -z > "${TMP_DIR}/actual_raw.nul" 2> "${TMP_DIR}/git_err.log"
GIT_EXIT=$?

if [ $GIT_EXIT -ne 0 ]; then
  echo "CRITICAL ERROR: 'git diff --cached' failed with exit status ${GIT_EXIT}!" >&2
  cat "${TMP_DIR}/git_err.log" >&2
  exit 2
fi

if [ ! -s "${TMP_DIR}/actual_raw.nul" ]; then
  echo "STAGING ERROR: Git staging index is completely empty! Zero files staged." >&2
  exit 1
fi

# 6. Process Actual Staged Stream
validate_and_sort_atomic "${TMP_DIR}/actual_raw.nul" "${TMP_DIR}/actual_sorted.nul" "${EXPECTED_COUNT}"
ACT_STATUS=$?

if [ $ACT_STATUS -eq 3 ]; then
  echo "WARNING: Staged index stream replaced with durability warning." >&2
  DURABILITY_WARNING=1
elif [ $ACT_STATUS -eq 1 ]; then
  echo "STAGING ERROR: Staged index stream validation failed (Code 1)!" >&2
  exit 1
elif [ $ACT_STATUS -ne 0 ]; then
  echo "CRITICAL ERROR: Staged index stream validation failed with unexpected code ${ACT_STATUS}!" >&2
  exit 2
fi

# 7. Binary Comparison
cmp -s "${TMP_DIR}/expected_sorted.nul" "${TMP_DIR}/actual_sorted.nul"
CMP_STATUS=$?

if [ $CMP_STATUS -eq 0 ]; then
  if [ $DURABILITY_WARNING -eq 1 ]; then
    echo "⚠ Exact-Set Staging Verification PASSED with durability warning (Exit 3)."
    exit 3
  else
    echo "✓ Exact-Set Staging Verification PASSED: Exactly 62 files staged with zero deviations."
    exit 0
  fi
elif [ $CMP_STATUS -eq 1 ]; then
  echo "CRITICAL ERROR: STAGING SET MISMATCH DETECTED (Exit Status 1)" >&2
  while IFS= read -r -d '' item; do printf '%q\n' "$item"; done < "${TMP_DIR}/expected_sorted.nul" > "${TMP_DIR}/exp.txt"
  while IFS= read -r -d '' item; do printf '%q\n' "$item"; done < "${TMP_DIR}/actual_sorted.nul" > "${TMP_DIR}/act.txt"
  diff -u "${TMP_DIR}/exp.txt" "${TMP_DIR}/act.txt" >&2
  exit 1
else
  echo "CRITICAL ERROR: Binary 'cmp' failed with unexpected status ${CMP_STATUS}!" >&2
  exit 2
fi
```

---

## 4. Complete Executable Pre-Rollback Guard Script (Revision 21)

```bash
#!/usr/bin/env bash
# ==============================================================================
# STOCKMATE COMPLETE PRE-ROLLBACK TRIPLE-STATE WORKING-TREE GUARD (REVISION 21)
# ==============================================================================
# Strict read-only inspection: Validates that all three working-tree states
# (staged, unstaged tracked, and untracked) are 100% clean before rollback.
#
# Exit Codes:
#   0 = Working tree is 100% clean (zero staged, unstaged, or untracked changes).
#   1 = Preconditions failed: working tree is dirty (files detected).
#   2 = Execution error (Git inspection failed, malformed stream, permission failure, or trap abort).
# ==============================================================================
set -u

TMP_RB_DIR=$(mktemp -d "${TMPDIR:-/tmp}/stockmate_rollback_guard.XXXXXX") || {
  echo "CRITICAL ERROR: Failed to allocate temporary directory for rollback guard!" >&2
  exit 2
}

cleanup() {
  if [ -n "${TMP_RB_DIR:-}" ] && [ -d "${TMP_RB_DIR}" ]; then
    rm -rf "${TMP_RB_DIR}"
  fi
}
trap cleanup EXIT
trap 'echo "Caught SIGINT. Aborting guard..." >&2; exit 130' INT
trap 'echo "Caught SIGTERM. Aborting guard..." >&2; exit 143' TERM
trap 'echo "Caught SIGHUP. Aborting guard..." >&2; exit 129' HUP

if ! chmod 0700 "${TMP_RB_DIR}"; then
  echo "CRITICAL ERROR: Failed to set 0700 permissions on rollback guard directory!" >&2
  exit 2
fi

get_dir_mode() {
  stat -c %a "$1" 2>/dev/null || stat -f %Lp "$1" 2>/dev/null
}

ACTUAL_DIR_MODE=$(get_dir_mode "${TMP_RB_DIR}")
if [ -z "${ACTUAL_DIR_MODE}" ] || [ "${ACTUAL_DIR_MODE}" != "700" ]; then
  echo "CRITICAL ERROR: Insecure temporary directory permissions (${ACTUAL_DIR_MODE})! Expected 700." >&2
  exit 2
fi

validate_nul_stream() {
  local p="$1"
  /usr/bin/python3 -c '
import sys
with open(sys.argv[1], "rb") as f:
    raw = f.read()
if not raw:
    sys.exit(0)
if not raw.endswith(b"\x00"):
    sys.stderr.write("CRITICAL: Stream not NUL-terminated!\n")
    sys.exit(2)
parts = raw.split(b"\x00")
parts.pop()
for p in parts:
    if len(p) == 0:
        sys.stderr.write("CRITICAL: Empty record in stream!\n")
        sys.exit(2)
sys.exit(0)
' "$p"
}

# 1. Staged Changes Check
git -c core.quotePath=false diff --cached --name-only -z > "${TMP_RB_DIR}/staged.nul" 2> "${TMP_RB_DIR}/staged_err.log"
STAGED_STATUS=$?
if [ $STAGED_STATUS -ne 0 ]; then
  echo "CRITICAL ERROR: Staged inspection failed with exit code ${STAGED_STATUS}!" >&2
  cat "${TMP_RB_DIR}/staged_err.log" >&2
  exit 2
fi

if ! validate_nul_stream "${TMP_RB_DIR}/staged.nul"; then
  echo "CRITICAL ERROR: Staged output stream is malformed!" >&2
  exit 2
fi

# 2. Unstaged Tracked Changes Check
git -c core.quotePath=false diff --name-only -z > "${TMP_RB_DIR}/unstaged.nul" 2> "${TMP_RB_DIR}/unstaged_err.log"
UNSTAGED_STATUS=$?
if [ $UNSTAGED_STATUS -ne 0 ]; then
  echo "CRITICAL ERROR: Unstaged tracked changes inspection failed with exit code ${UNSTAGED_STATUS}!" >&2
  cat "${TMP_RB_DIR}/unstaged_err.log" >&2
  exit 2
fi

if ! validate_nul_stream "${TMP_RB_DIR}/unstaged.nul"; then
  echo "CRITICAL ERROR: Unstaged output stream is malformed!" >&2
  exit 2
fi

# 3. Untracked Files Check
git -c core.quotePath=false ls-files --others --exclude-standard -z > "${TMP_RB_DIR}/untracked.nul" 2> "${TMP_RB_DIR}/untracked_err.log"
UNTRACKED_STATUS=$?
if [ $UNTRACKED_STATUS -ne 0 ]; then
  echo "CRITICAL ERROR: Untracked files inspection failed with exit code ${UNTRACKED_STATUS}!" >&2
  cat "${TMP_RB_DIR}/untracked_err.log" >&2
  exit 2
fi

if ! validate_nul_stream "${TMP_RB_DIR}/untracked.nul"; then
  echo "CRITICAL ERROR: Untracked output stream is malformed!" >&2
  exit 2
fi

# 4. Integrity Assertion
DIRTY_DETECTED=0

if [ -s "${TMP_RB_DIR}/staged.nul" ]; then
  echo "DIRTY: Staged changes detected:" >&2
  while IFS= read -r -d '' item; do
    printf '  [STAGED] %q\n' "$item"
  done < "${TMP_RB_DIR}/staged.nul" >&2
  DIRTY_DETECTED=1
fi

if [ -s "${TMP_RB_DIR}/unstaged.nul" ]; then
  echo "DIRTY: Unstaged tracked changes detected:" >&2
  while IFS= read -r -d '' item; do
    printf '  [UNSTAGED] %q\n' "$item"
  done < "${TMP_RB_DIR}/unstaged.nul" >&2
  DIRTY_DETECTED=1
fi

if [ -s "${TMP_RB_DIR}/untracked.nul" ]; then
  echo "DIRTY: Untracked files detected:" >&2
  while IFS= read -r -d '' item; do
    printf '  [UNTRACKED] %q\n' "$item"
  done < "${TMP_RB_DIR}/untracked.nul" >&2
  DIRTY_DETECTED=1
fi

if [ $DIRTY_DETECTED -ne 0 ]; then
  echo "ROLLBACK PRECONDITIONS FAILED: Working tree is dirty. Rollback prohibited." >&2
  exit 1
fi

echo "✓ Pre-rollback guard PASSED: Working tree is 100% clean."
exit 0
```

---

## 5. Distinction: Pre-Rollback Guard vs. Complete Rollback Preconditions

```
+---------------------------------------------------------------------------------------+
|                       COMPLETE PRODUCTION ROLLBACK PRECONDITIONS                      |
+---------------------------------------------------------------------------------------+
|  1. TARGET BRANCH ASSERTION:                                                          |
|     Active branch must be strictly verified as 'main':                                |
|     test "$(git rev-parse --abbrev-ref HEAD)" = "main"                                |
|                                                                                       |
|  2. TARGET COMMIT VERIFICATION:                                                       |
|     Current HEAD must match the exact expected release commit:                        |
|     test "$(git rev-parse HEAD)" = "858ca048dd6cd505d950d652541e9005bcd35481"         |
|                                                                                       |
|  3. PREVIOUS COMMIT VALIDITY:                                                         |
|     The rollback target commit (PREV_COMMIT) must exist and be a valid commit object: |
|     git cat-file -e "${PREV_COMMIT}^{commit}"                                         |
|                                                                                       |
|  4. LINEAGE / ANCESTRY VERIFICATION:                                                 |
|     PREV_COMMIT must be verified as a direct parent or verified ancestor of HEAD:     |
|     git merge-base --is-ancestor "${PREV_COMMIT}" HEAD                                |
|                                                                                       |
|  5. WORKING-TREE CLEANLINESS (PRE-ROLLBACK GUARD):                                    |
|     The triple-state guard must exit with status 0, certifying zero staged, unstaged, |
|     or untracked modifications in the local working directory.                        |
|                                                                                       |
|  6. PHYSICAL MAINTENANCE SENTINEL VERIFICATION:                                      |
|     The production environment must physically exhibit 'storage/framework/down':      |
|     test -f "storage/framework/down"                                                  |
|                                                                                       |
|  7. APPLICATION ROOT & OPERATOR CONFIRMATION:                                         |
|     The physical filesystem path must be independently confirmed as the authorized    |
|     production root, and explicit authorization must be provided by the operator.     |
+---------------------------------------------------------------------------------------+
```

---

## 6. Full 62-Path Git Status Reconciliation Table

Using read-only Git commands (`git ls-files -z`, `git diff --cached --name-only -z`, `git diff --name-only -z`, `git ls-files --others --exclude-standard -z`, and `git check-ignore -z --stdin`), each path in the 62-file allowlist was inspected independently.

- **Total Allowlist Paths Inspected:** Exactly 62
- **Physically Present on Disk:** 62 / 62 (`YES`)
- **Ignored by Git (`.gitignore`):** 0 / 62 (`NO`)
- **Staged in Index (`git diff --cached`):** 0 / 62 (`Unstaged`)
- **Tracked Modified in Working Tree:** Exactly 20 files
- **Tracked Clean in Working Tree:** Exactly 1 file (`.gitignore`)
- **Untracked New in Working Tree:** Exactly 41 files
- **Status Match with Intended Release:** 62 / 62 (`MATCH`)

| # | Path | Exists | Tracked? | Staged? | Ignored? | Classification | Match? |
| :---: | :--- | :---: | :---: | :---: | :---: | :---: | :---: |
| 1 | `.gitignore` | YES | Tracked | Unstaged | NO | Tracked Clean | **MATCH** |
| 2 | `app/Console/Commands/SystemAuditStorageCommand.php` | YES | Untracked | Unstaged | NO | Untracked New | **MATCH** |
| 3 | `app/Console/Commands/SystemBackupPruneCommand.php` | YES | Untracked | Unstaged | NO | Untracked New | **MATCH** |
| 4 | `app/Console/Commands/SystemCleanupStaleArtifactsCommand.php` | YES | Untracked | Unstaged | NO | Untracked New | **MATCH** |
| 5 | `app/Console/Commands/SystemRestoreQuiescenceStatusCommand.php` | YES | Untracked | Unstaged | NO | Untracked New | **MATCH** |
| 6 | `app/Console/Kernel.php` | YES | Tracked | Unstaged | NO | Tracked Modified | **MATCH** |
| 7 | `app/Enums/DurabilityState.php` | YES | Untracked | Unstaged | NO | Untracked New | **MATCH** |
| 8 | `app/Exceptions/FilesystemCapacityException.php` | YES | Untracked | Unstaged | NO | Untracked New | **MATCH** |
| 9 | `app/Exceptions/FilesystemDurabilityException.php` | YES | Untracked | Unstaged | NO | Untracked New | **MATCH** |
| 10 | `app/Exceptions/MediaStagingException.php` | YES | Untracked | Unstaged | NO | Untracked New | **MATCH** |
| 11 | `app/Exceptions/PathSecurityException.php` | YES | Untracked | Unstaged | NO | Untracked New | **MATCH** |
| 12 | `app/Http/Controllers/API/AuthController.php` | YES | Tracked | Unstaged | NO | Tracked Modified | **MATCH** |
| 13 | `app/Http/Controllers/API/StoreBackupController.php` | YES | Untracked | Unstaged | NO | Untracked New | **MATCH** |
| 14 | `app/Http/Controllers/Sadmin/SadminSettingAPIController.php` | YES | Tracked | Unstaged | NO | Tracked Modified | **MATCH** |
| 15 | `app/Http/Controllers/Sadmin/SystemBackupController.php` | YES | Untracked | Unstaged | NO | Untracked New | **MATCH** |
| 16 | `app/Http/Kernel.php` | YES | Tracked | Unstaged | NO | Tracked Modified | **MATCH** |
| 17 | `app/Http/Middleware/EnsureEmailIsVerified.php` | YES | Untracked | Unstaged | NO | Untracked New | **MATCH** |
| 18 | `app/Http/Middleware/PreventRequestsDuringMaintenance.php` | YES | Tracked | Unstaged | NO | Tracked Modified | **MATCH** |
| 19 | `app/Http/Middleware/RestoreQuiescenceGuardMiddleware.php` | YES | Untracked | Unstaged | NO | Untracked New | **MATCH** |
| 20 | `app/Http/Resources/SystemBackupCollection.php` | YES | Untracked | Unstaged | NO | Untracked New | **MATCH** |
| 21 | `app/Http/Resources/SystemBackupResource.php` | YES | Untracked | Unstaged | NO | Untracked New | **MATCH** |
| 22 | `app/Jobs/Middleware/RestoreQuiescenceQueueMiddleware.php` | YES | Untracked | Unstaged | NO | Untracked New | **MATCH** |
| 23 | `app/Models/StoreBackup.php` | YES | Untracked | Unstaged | NO | Untracked New | **MATCH** |
| 24 | `app/Models/StoreRestoreAudit.php` | YES | Untracked | Unstaged | NO | Untracked New | **MATCH** |
| 25 | `app/Models/SystemBackup.php` | YES | Untracked | Unstaged | NO | Untracked New | **MATCH** |
| 26 | `app/Models/SystemRestoreAudit.php` | YES | Untracked | Unstaged | NO | Untracked New | **MATCH** |
| 27 | `app/Policies/StoreBackupPolicy.php` | YES | Untracked | Unstaged | NO | Untracked New | **MATCH** |
| 28 | `app/Policies/SystemBackupPolicy.php` | YES | Untracked | Unstaged | NO | Untracked New | **MATCH** |
| 29 | `app/Providers/AppServiceProvider.php` | YES | Tracked | Unstaged | NO | Tracked Modified | **MATCH** |
| 30 | `app/Repositories/SadminSettingRepository.php` | YES | Tracked | Unstaged | NO | Tracked Modified | **MATCH** |
| 31 | `app/Services/BackupRetentionService.php` | YES | Untracked | Unstaged | NO | Untracked New | **MATCH** |
| 32 | `app/Services/DirectoryDurabilityHandler.php` | YES | Untracked | Unstaged | NO | Untracked New | **MATCH** |
| 33 | `app/Services/FilesystemCapacityService.php` | YES | Untracked | Unstaged | NO | Untracked New | **MATCH** |
| 34 | `app/Services/MediaStagingService.php` | YES | Untracked | Unstaged | NO | Untracked New | **MATCH** |
| 35 | `app/Services/RestoreOperationalGuard.php` | YES | Untracked | Unstaged | NO | Untracked New | **MATCH** |
| 36 | `app/Services/RestoreWriterLock.php` | YES | Untracked | Unstaged | NO | Untracked New | **MATCH** |
| 37 | `app/Services/StagingGarbageCollectionService.php` | YES | Untracked | Unstaged | NO | Untracked New | **MATCH** |
| 38 | `app/Services/StorageReconciliationService.php` | YES | Untracked | Unstaged | NO | Untracked New | **MATCH** |
| 39 | `app/Services/StoreBackupService.php` | YES | Untracked | Unstaged | NO | Untracked New | **MATCH** |
| 40 | `app/Services/StoreRestoreService.php` | YES | Untracked | Unstaged | NO | Untracked New | **MATCH** |
| 41 | `app/Services/SystemBackupService.php` | YES | Untracked | Unstaged | NO | Untracked New | **MATCH** |
| 42 | `app/helpers.php` | YES | Tracked | Unstaged | NO | Tracked Modified | **MATCH** |
| 43 | `database/migrations/2026_11_26_150000_add_email_verification_to_sadmin_settings.php` | YES | Untracked | Unstaged | NO | Untracked New | **MATCH** |
| 44 | `database/migrations/2026_11_26_180000_create_store_backups_and_restore_audits_tables.php` | YES | Untracked | Unstaged | NO | Untracked New | **MATCH** |
| 45 | `database/migrations/2026_11_26_190000_create_system_backups_and_system_restore_audits_tables.php` | YES | Untracked | Unstaged | NO | Untracked New | **MATCH** |
| 46 | `phpunit.xml` | YES | Tracked | Unstaged | NO | Tracked Modified | **MATCH** |
| 47 | `public/js/app.js` | YES | Tracked | Unstaged | NO | Tracked Modified | **MATCH** |
| 48 | `public/mix-manifest.json` | YES | Tracked | Unstaged | NO | Tracked Modified | **MATCH** |
| 49 | `resources/pos/src/components/admin/AdminSettings/AuthSecuritySettings.jsx` | YES | Untracked | Unstaged | NO | Untracked New | **MATCH** |
| 50 | `resources/pos/src/components/admin/AdminSettings/AuthSettings.jsx` | YES | Untracked | Unstaged | NO | Untracked New | **MATCH** |
| 51 | `resources/pos/src/components/admin/AdminSettings/SettingSidebar.jsx` | YES | Tracked | Unstaged | NO | Tracked Modified | **MATCH** |
| 52 | `resources/pos/src/components/admin/AdminSettings/SystemSettings.jsx` | YES | Tracked | Unstaged | NO | Tracked Modified | **MATCH** |
| 53 | `resources/pos/src/components/store_backup/StoreBackup.jsx` | YES | Untracked | Unstaged | NO | Untracked New | **MATCH** |
| 54 | `resources/pos/src/config/asideConfig.js` | YES | Tracked | Unstaged | NO | Tracked Modified | **MATCH** |
| 55 | `resources/pos/src/locales/en.json` | YES | Tracked | Unstaged | NO | Tracked Modified | **MATCH** |
| 56 | `resources/pos/src/routes.js` | YES | Tracked | Unstaged | NO | Tracked Modified | **MATCH** |
| 57 | `routes/api.php` | YES | Tracked | Unstaged | NO | Tracked Modified | **MATCH** |
| 58 | `routes/sadmin.php` | YES | Tracked | Unstaged | NO | Tracked Modified | **MATCH** |
| 59 | `tests/CreatesApplication.php` | YES | Tracked | Unstaged | NO | Tracked Modified | **MATCH** |
| 60 | `tests/TestCase.php` | YES | Tracked | Unstaged | NO | Tracked Modified | **MATCH** |
| 61 | `tests/TestDatabaseGuard.php` | YES | Untracked | Unstaged | NO | Untracked New | **MATCH** |
| 62 | `tests/Unit/DatabaseIsolationGuardTest.php` | YES | Untracked | Unstaged | NO | Untracked New | **MATCH** |

---

## 7. The Complete Exact 26-File Quarantine Inventory ($\mathcal{Q}$)

All 26 files below belong exclusively to the Gate 3.3.6B Shadow Testing & Crash Recovery subsystem. They exist physically in the workspace and are strictly quarantined:

### Category A: Schema, Models & Core Recovery Services (7 Files)
1. `database/migrations/2026_11_27_000000_create_system_restore_commit_decisions_table.php`
2. `app/Models/SystemRestoreCommitDecision.php`
3. `app/Services/SystemRestoreService.php`
4. `app/Services/SystemRestoreCrashRecoveryService.php`
5. `app/Services/SystemRestorePreflightService.php`
6. `app/Services/MediaPromotionEngine.php`
7. `app/Services/MediaPromotionJournal.php`

### Category B: Gate 3.3.6B Artisan CLI Commands (5 Files)
8. `app/Console/Commands/SystemRestoreCommand.php`
9. `app/Console/Commands/SystemRestoreRecoverCommand.php`
10. `app/Console/Commands/SystemRestoreStatusCommand.php`
11. `app/Console/Commands/SystemRestoreQuiesceCommand.php`
12. `app/Console/Commands/SystemRestoreResumeCommand.php`

### Category C: Docker Environment & Shadow Automation Scripts (5 Files)
13. `docker/docker-compose.shadow.yml`
14. `docker/php/Dockerfile.shadow-runner`
15. `scripts/shadow_container_up.sh`
16. `scripts/shadow_container_down.sh`
17. `scripts/verify_shadow_environment.sh`

### Category D: Tests & Test Support Helpers (9 Files)
18. `tests/Support/ShadowAttestationValidator.php`
19. `tests/Support/ShadowPathSecurity.php`
20. `tests/Feature/SystemRestoreFoundationTest.php`
21. `tests/Feature/SystemRestoreMediaPromotionTest.php`
22. `tests/Feature/SystemRestoreRecoveryCliAndPreflightTest.php`
23. `tests/Feature/SystemRestoreTransactionalTest.php`
24. `tests/Unit/AttestationTokenLifecycleTest.php`
25. `tests/Unit/MediaPromotionRollbackTest.php`
26. `tests/Unit/ShadowPathSecurityTest.php`

### Certified Scope Disjointness
**Exact-set comparison confirms that the 62-file release allowlist and 26-file quarantine inventory have no overlapping paths ($\mathcal{A} \cap \mathcal{Q} = \emptyset$).**

---

## 8. Empirical Test Suite: Complete 39-Test Evidence

The complete suite of 39 tests was executed on the macOS host via `/tmp/run_all_rev21_tests.sh`. All 39 tests passed with zero failures.

### Raw Execution Log
```text
======================================================================
RUNNING ALL 39 REVISION 21 REPRODUCIBLE TESTS
======================================================================
--- PART A: Staging Verifier Exit-Code Mapping Tests (9 Tests) ---
TEST 1: PASS - Full staging match & durability sync (Exp=0, Act=0, Cmp=0) (Expected 0, Got 0) 
TEST 2: PASS - Expected allowlist replaced with durability warning (Exp=3, Act=0, Cmp=0) (Expected 3, Got 3) 
TEST 3: PASS - Actual staged index replaced with durability warning (Exp=0, Act=3, Cmp=0) (Expected 3, Got 3) 
TEST 4: PASS - Both streams replaced with durability warning (Exp=3, Act=3, Cmp=0) (Expected 3, Got 3) 
TEST 5: PASS - Expected validator failure returns Exit 1 (Exp=1, Act=0, Cmp=0) (Expected 1, Got 1) 
TEST 6: PASS - Actual validator failure returns Exit 1 (Exp=0, Act=1, Cmp=0) (Expected 1, Got 1) 
TEST 7: PASS - Unexpected validator code returns Exit 2 (Exp=4) (Expected 2, Got 2) 
TEST 8: PASS - Binary cmp mismatch returns Exit 1 (Cmp=1) (Expected 1, Got 1) 
TEST 9: PASS - Binary cmp execution error returns Exit 2 (Cmp=2) (Expected 2, Got 2) 
--- PART B: Expected-Stream Generation Tests with Explicit Status Capture (2 Tests) ---
TEST 10: PASS - Successful expected stream printf write returns Exit 0 (Expected 0, Got 0) [PRINTF_STATUS=0]
TEST 11: PASS - Failed expected stream printf write fails closed with Exit 2 (Expected 2, Got 2) [PRINTF_STATUS!=0 -> Exit 2]
--- PART C: Temporary-Directory Permission Verification Tests (6 Tests) ---
TEST 12: PASS - Normal 0700 directory permission verification (Expected 0, Got 0) 
TEST 13: PASS - chmod command failure fails closed with Exit 2 (Expected 2, Got 2) 
TEST 14: PASS - Insecure directory permissions (755) fail closed with Exit 2 (Expected 2, Got 2) 
TEST 15: PASS - Empty stat inspection output fails closed with Exit 2 (Expected 2, Got 2) 
TEST 16: PASS - Portable stat inspection returns exact '700' on host (Expected 0, Got 0) [Mode: 700]
TEST 17: PASS - Directory (700) and inner file (600) permission hierarchy (Expected 0, Got 0) [Dir: 700, File: 600]
--- PART D: Pre-Rollback Guard Test Suite in Isolated Git Repo (17 Tests) ---
TEST 18: PASS - Clean working tree returns Exit 0 (Expected 0, Got 0) 
TEST 19: PASS - Staged modification detected (Exit 1) (Expected 1, Got 1) 
TEST 20: PASS - Unstaged modification detected (Exit 1) (Expected 1, Got 1) 
TEST 21: PASS - Untracked file detected (Exit 1) (Expected 1, Got 1) 
TEST 22: PASS - Combined staged and unstaged detected (Exit 1) (Expected 1, Got 1) 
TEST 23: PASS - All three dirty categories detected (Exit 1) (Expected 1, Got 1) 
TEST 24: PASS - Git staged diff failure fails closed (Exit 2) (Expected 2, Got 2) 
TEST 25: PASS - Git unstaged diff failure fails closed (Exit 2) (Expected 2, Got 2) 
TEST 26: PASS - Git untracked list failure fails closed (Exit 2) (Expected 2, Got 2) 
TEST 27: PASS - Filename with spaces detected correctly (Exit 1) (Expected 1, Got 1) 
TEST 28: PASS - Filename with tabs detected correctly (Exit 1) (Expected 1, Got 1) 
TEST 29: PASS - Filename with newlines detected correctly (Exit 1) (Expected 1, Got 1) 
TEST 30: PASS - Malformed NUL stream rejected by Python validator (Exit 2) (Expected 2, Got 2) 
TEST 31: PASS - chmod 0700 failure fails closed (Exit 2) (Expected 2, Got 2) 
TEST 32: PASS - Directory mode mismatch fails closed (Exit 2) (Expected 2, Got 2) 
TEST 33: PASS - SIGTERM exit 143, unambiguous cleanup, siblings untouched (Expected 143, Got 143) [ChildExitStatus: 143, TempDirExistsAfterExit: False, TempDirRemoved: True, SiblingPreserved: True]
TEST 34: PASS - Unrelated co-located files preserved intact (Expected 0, Got 0) 
--- PART E: Atomic Output Complete-Write Verification Tests (5 Tests) ---
TEST 35: PASS - Full write verification succeeds and replaces destination (Expected 0, Got 0) [Exit: 0, TmpExists: False]
TEST 36: PASS - Simulated short write fails closed with Exit 1 (Expected 1, Got 1) [Exit: 1]
TEST 37: PASS - Write exception fails closed with Exit 1 (Expected 1, Got 1) [Exit: 1]
TEST 38: PASS - Failed write preserves existing destination intact (Expected 0, Got 0) [DstPreserved: True]
TEST 39: PASS - Failed write cleans up temporary file (zero leaks) (Expected 0, Got 0) [TmpFileExistsAfterFail: False]
======================================================================
TEST RESULTS SUMMARY: 39 PASSED, 0 FAILED (TOTAL 39)
======================================================================
```
**Harness Exit Status:** `0`

### Test Evidence Table

| Test # | Subsystem / Condition | Expected Code | Observed Code | Result | Details |
| :---: | :--- | :---: | :---: | :---: | :--- |
| **1** | Full staging match & sync | `0` | `0` | **PASS** | `Exp=0, Act=0, Cmp=0` |
| **2** | Expected durability warning | `3` | `3` | **PASS** | `Exp=3, Act=0, Cmp=0` |
| **3** | Actual durability warning | `3` | `3` | **PASS** | `Exp=0, Act=3, Cmp=0` |
| **4** | Both durability warning | `3` | `3` | **PASS** | `Exp=3, Act=3, Cmp=0` |
| **5** | Expected validator Code 1 | `1` | `1` | **PASS** | Pre-replacement failure maps to Exit 1 |
| **6** | Actual validator Code 1 | `1` | `1` | **PASS** | Staged stream validation failure maps to Exit 1 |
| **7** | Unexpected validator Code 4 | `2` | `2` | **PASS** | Unexpected validator exit code maps to Exit 2 |
| **8** | Staged set content mismatch | `1` | `1` | **PASS** | Binary `cmp` mismatch returns Exit 1 |
| **9** | Binary `cmp` error | `2` | `2` | **PASS** | Comparison command failure returns Exit 2 |
| **10** | Expected stream printf write | `0` | `0` | **PASS** | Explicit `PRINTF_STATUS=0`, non-empty file confirmed |
| **11** | Expected stream write failure | `2` | `2` | **PASS** | `PRINTF_STATUS!=0` fails closed with Exit 2 |
| **12** | Directory chmod 0700 | `0` | `0` | **PASS** | Mode 700 confirmed |
| **13** | Directory chmod failure | `2` | `2` | **PASS** | Invalid chmod command fails closed |
| **14** | Directory mode 755 | `2` | `2` | **PASS** | Insecure mode rejected |
| **15** | Empty stat output | `2` | `2` | **PASS** | Inspection failure fails closed |
| **16** | Portable stat inspection | `0` | `0` | **PASS** | Evaluated mode `700` |
| **17** | Dir 700 / File 600 hierarchy | `0` | `0` | **PASS** | Outer dir 700, inner file 600 |
| **18** | Clean working tree | `0` | `0` | **PASS** | Guard reports tree 100% clean |
| **19** | Staged modification | `1` | `1` | **PASS** | `[STAGED] base.txt` detected |
| **20** | Unstaged modification | `1` | `1` | **PASS** | `[UNSTAGED] base.txt` detected |
| **21** | Untracked file | `1` | `1` | **PASS** | `[UNTRACKED] untracked.txt` detected |
| **22** | Staged + unstaged | `1` | `1` | **PASS** | Both states detected simultaneously |
| **23** | All three categories dirty | `1` | `1` | **PASS** | Staged, unstaged, and untracked detected |
| **24** | Git staged diff failure | `2` | `2` | **PASS** | Simulated Git failure fails closed |
| **25** | Git unstaged diff failure | `2` | `2` | **PASS** | Simulated Git failure fails closed |
| **26** | Git untracked list failure | `2` | `2` | **PASS** | Simulated Git failure fails closed |
| **27** | Filename with spaces | `1` | `1` | **PASS** | Handled in NUL stream without splitting |
| **28** | Filename with tabs | `1` | `1` | **PASS** | Preserved byte-exact |
| **29** | Filename with newlines | `1` | `1` | **PASS** | Preserved byte-exact across record boundary |
| **30** | Malformed NUL stream | `2` | `2` | **PASS** | Python stream validator rejects missing `\0` |
| **31** | Guard chmod failure | `2` | `2` | **PASS** | Fails closed before Git commands run |
| **32** | Guard mode mismatch | `2` | `2` | **PASS** | Mode 755 rejected |
| **33** | SIGTERM exit & cleanup | `143` | `143` | **PASS** | ChildExitStatus: 143, TempDirExistsAfterExit: False, TempDirRemoved: True, SiblingPreserved: True |
| **34** | Unrelated files preserved | `0` | `0` | **PASS** | Co-located files untouched across execution |
| **35** | Full write verification | `0` | `0` | **PASS** | `bytes_written == len(bytes)` replaces dst; exits 0 |
| **36** | Simulated short write | `1` | `1` | **PASS** | Incomplete write fails closed with Exit 1 |
| **37** | Write exception handling | `1` | `1` | **PASS** | Disk error during write fails closed with Exit 1 |
| **38** | Destination preservation | `0` | `0` | **PASS** | Pre-existing destination content retained 100% |
| **39** | Temp file cleanup on failure | `0` | `0` | **PASS** | Incomplete write unlinks temporary file; zero leaks |

---

## 9. Protected Invariant 3234 Language & Verification Boundaries

- **Table:** `stock_movements`
- **Primary Key:** `id = 3234`
- **Canonical Schema Definition:**
  ```text
  id = 3234
  tenant_id = f58e82d5-2dd0-460a-be33-2a6b8cda9ad1
  warehouse_id = 1
  product_id = 1369
  type = sale (VARCHAR(50))
  quantity_change = -1.0000
  quantity_before = 54.0000
  quantity_after = 53.0000
  unit_cost = 8.9900
  reference_type = App\Models\Sale
  reference_id = 546
  user_id = 2
  ```
- **Canonical Historical SHA-256 Checksum:**
  `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`
- **Production Status:** **CURRENTLY UNVERIFIED** (Zero production database queries executed).

---

## 10. Read-Only Git Status Verification

```
=== HEAD COMMIT ===
858ca048dd6cd505d950d652541e9005bcd35481

=== STAGED STATUS ===
(Clean: 0 files staged, git diff --cached is empty)

=== TRACKED MODIFIED FILES (20 files in allowlist + 1 excluded cache) ===
.phpunit.result.cache (Preserved on disk; strictly excluded from release staging)
app/Console/Kernel.php
app/Http/Controllers/API/AuthController.php
app/Http/Controllers/Sadmin/SadminSettingAPIController.php
app/Http/Kernel.php
app/Http/Middleware/PreventRequestsDuringMaintenance.php
app/Providers/AppServiceProvider.php
app/Repositories/SadminSettingRepository.php
app/helpers.php
phpunit.xml
public/js/app.js
public/mix-manifest.json
resources/pos/src/components/admin/AdminSettings/SettingSidebar.jsx
resources/pos/src/components/admin/AdminSettings/SystemSettings.jsx
resources/pos/src/config/asideConfig.js
resources/pos/src/locales/en.json
resources/pos/src/routes.js
routes/api.php
routes/sadmin.php
tests/CreatesApplication.php
tests/TestCase.php

=== TRACKED CLEAN CONFIGURATION (1 file in allowlist) ===
.gitignore (Clean on disk; to be appended with .secrets/ and storage/backups/ upon authorized release)

=== UNTRACKED RELEASE FILES (41 files in allowlist) ===
app/Console/Commands/SystemAuditStorageCommand.php
app/Console/Commands/SystemBackupPruneCommand.php
app/Console/Commands/SystemCleanupStaleArtifactsCommand.php
app/Console/Commands/SystemRestoreQuiescenceStatusCommand.php
app/Enums/DurabilityState.php
app/Exceptions/FilesystemCapacityException.php
app/Exceptions/FilesystemDurabilityException.php
app/Exceptions/MediaStagingException.php
app/Exceptions/PathSecurityException.php
app/Http/Controllers/API/StoreBackupController.php
app/Http/Controllers/Sadmin/SystemBackupController.php
app/Http/Middleware/EnsureEmailIsVerified.php
app/Http/Middleware/RestoreQuiescenceGuardMiddleware.php
app/Http/Resources/SystemBackupCollection.php
app/Http/Resources/SystemBackupResource.php
app/Jobs/Middleware/RestoreQuiescenceQueueMiddleware.php
app/Models/StoreBackup.php
app/Models/StoreRestoreAudit.php
app/Models/SystemBackup.php
app/Models/SystemRestoreAudit.php
app/Policies/StoreBackupPolicy.php
app/Policies/SystemBackupPolicy.php
app/Services/BackupRetentionService.php
app/Services/DirectoryDurabilityHandler.php
app/Services/FilesystemCapacityService.php
app/Services/MediaStagingService.php
app/Services/RestoreOperationalGuard.php
app/Services/RestoreWriterLock.php
app/Services/StagingGarbageCollectionService.php
app/Services/StorageReconciliationService.php
app/Services/StoreBackupService.php
app/Services/StoreRestoreService.php
app/Services/SystemBackupService.php
database/migrations/2026_11_26_150000_add_email_verification_to_sadmin_settings.php
database/migrations/2026_11_26_180000_create_store_backups_and_restore_audits_tables.php
database/migrations/2026_11_26_190000_create_system_backups_and_system_restore_audits_tables.php
resources/pos/src/components/admin/AdminSettings/AuthSecuritySettings.jsx
resources/pos/src/components/admin/AdminSettings/AuthSettings.jsx
resources/pos/src/components/store_backup/StoreBackup.jsx
tests/TestDatabaseGuard.php
tests/Unit/DatabaseIsolationGuardTest.php

=== AUDIT ARTIFACT VERIFICATION ===
?? STOCKMATE_PRE_PUSH_DEPLOYMENT_READINESS_AUDIT_REV21.md
```

---

## 11. Remaining Limitations & Boundaries

1. **Physical Filesystem Sentinel (`storage/framework/down`):** The marker asserts that Laravel's HTTP middleware is active. It does not block static media served directly by Nginx/Apache, maintenance secret tokens, proxy cache hits, or in-flight background worker jobs.
2. **Directory `fsync` Portability:** On certain network filesystems (e.g. NFS) or restricted container environments, directory file descriptor `fsync` may be disallowed by the kernel, resulting in exit status `3` (durability warning). The atomic replacement itself (`os.replace`) remains valid.
3. **Production Database Status:** Row 3234 in the Hostinger MySQL database remains uninspected, as all database connections are strictly prohibited in audit mode.

---

## 12. Final Audit Verdict & Stopping Statement

```
========================================================================================
                      FINAL AUDIT VERDICT (REVISION 21)
========================================================================================

  VERDICT:                     READY FOR FINAL REVIEW
                               (62-PATH RECONCILIATION FULLY ENUMERATED, ATOMIC WRITE CHECK
                                INTEGRATED & 39/39 TESTS FULLY CERTIFIED)

  ALLOWLIST COUNT:             EXACTLY 62 FILES (20 tracked modified + 1 .gitignore + 41 untracked)
  QUARANTINED FILES:           EXACTLY 26 FILES (Categories A, B, C, D: A ∩ Q = ∅)
  EXCLUDED TRACKED CACHE:      .phpunit.result.cache (1 file, strictly excluded from staging)
  RECONCILIATION AUDIT:        100% RECONCILED (All 62 paths physically exist, 0 ignored, 0 staged)
  ATOMIC WRITE COMPLETION:     VERIFIED (`f.write(bytes) == len(bytes)` enforced; short write fails closed)
  SIGTERM EVIDENCE:            UNAMBIGUOUS (ChildExit: 143, TempDirExists: False, TempDirRemoved: True, Sibling: True)
  PRINTF STATUS CAPTURE:       EXPLICIT (PRINTF_STATUS captured, exit 2 on non-zero, empty check enforced)
  PRE-ROLLBACK GUARD:          COMPLETE & EXECUTABLE (Cleanliness distinguished from full preconditions)
  EMPIRICAL TEST SUITE:        39/39 TESTS PASSED (Harness exit code: 0, preserved at /tmp/run_all_rev21_tests.sh)
  DATA INVARIANT 3234:         CANONICAL SPECIFICATION (type=sale, production status UNVERIFIED)

========================================================================================
```

> [!IMPORTANT]
> **STRICT AUDIT STOPPING STATEMENT:**
> Antigravity execution is now completely halted. Revision 21 provides full resolution of the 62-path reconciliation table, resolves the Section 10 enumeration discrepancy, implements atomic complete-write verification with 5 new tests, and confirms all 39 tests pass with zero failures. No staging, committing, pushing, or deployment actions will be initiated without explicit operator authorization.
