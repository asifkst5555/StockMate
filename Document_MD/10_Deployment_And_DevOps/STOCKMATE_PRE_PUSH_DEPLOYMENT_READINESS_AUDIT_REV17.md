# STOCKMATE — PRE-PUSH DEPLOYMENT READINESS AUDIT (REVISION 17)
## Master Closure: Exit-Code Warning Preservation, Executable Pre-Rollback Guard & Disjointness Certification

**Project:** StockMate Inventory & POS Multi-Tenant SaaS  
**Repository Path:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Production URL:** `https://stockmate.pnextmedia.com`  
**Active Branch:** `main`  
**Expected HEAD Commit:** `858ca048dd6cd505d950d652541e9005bcd35481` (*"feat: harden StockMate POS, inventory, payments and security"*)  
**Remote:** `origin` (`git@github.com:asifkst5555/StockMate.git`)  
**Audit Document:** Revision 17 (Exit-Code Warning Preservation, Pre-Rollback Guard Script, Test Proof & Precise Scope Verification)  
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
  1. EXACT RELEASE ALLOWLIST:          62 Files (20 Tracked Modified + 1 .gitignore + 41 Untracked)
  2. QUARANTINE SCOPE RECONFIRMED:     26 Unique Files
  3. DISJOINTNESS CERTIFICATION:       Exact-set comparison confirms that the 62-file release
                                       allowlist and 26-file quarantine inventory have no
                                       overlapping paths (A ∩ Q = ∅).
  4. EXCLUDED TRACKED CACHE:           .phpunit.result.cache (Preserved on disk, strictly excluded)
  5. EXIT-CODE WARNING PRESERVATION:   Staging verifier now implements persistent 'DURABILITY_WARNING'
                                       flag; if any validator returns exit 3, the final verifier
                                       returns exit 3 (does not convert warning to 0); caller can
                                       reliably distinguish full sync (0) from durability warning (3).
  6. EXECUTABLE PRE-ROLLBACK GUARD:    Complete, fully executable triple-state working-tree guard
                                       included; independently inspects staged, unstaged, and untracked
                                       states with separate stdout, stderr, and exit code capture;
                                       validates NUL stream integrity; fails closed on any Git failure.
  7. EMPIRICAL TEST SUITE (26 TESTS):  All 8 staging exit-code combinations and all 18 pre-rollback
                                       guard test scenarios executed and verified on macOS.
  8. HARD-LINK INODE PRESERVATION:     POSIX link(2) with non-empty inode equality checks; independent
                                       post-chmod inspection of 0600 mode on shared inode; zero mv fallback.
  9. MAINTENANCE SENTINEL BOUNDARIES:  'storage/framework/down' physical sentinel check defined;
                                       explicitly notes it does NOT block static assets, bypass
                                       tokens, proxy caches, or background queue workers.
 10. PROTECTED INVARIANT 3234:         Canonical 'type=sale' (VARCHAR(50)); production status
                                       declared strictly UNVERIFIED (zero database connections).
========================================================================================
```

---

## 2. Revision 16 Review Findings & Exact Corrections

### 2.1 Preserving Durability Warnings Through Final Exit Code
In Revision 16, when the Python validator encountered a parent-directory `fsync` error after atomic `os.replace()`, it exited with status code `3` (`REPLACED_WITH_DURABILITY_WARNING`). However, the shell verifier printed a warning but subsequently returned exit code `0` when `cmp -s` succeeded.
- **Correction Implemented:** The staging verifier initializes `DURABILITY_WARNING=0`. If either the expected stream or actual stream validator returns exit `3`, `DURABILITY_WARNING=1` is latched. When `cmp -s` succeeds:
  - If `DURABILITY_WARNING=1`, the verifier exits with status `3`.
  - If `DURABILITY_WARNING=0`, the verifier exits with status `0`.
- **Calling Contract Defined:**
  - `Exit 0`: Complete success (staged set matches 62 files 100%, and all directory entries physically synced).
  - `Exit 1`: Staging-set mismatch (staged index does not match 62-file allowlist) or pre-replacement validation failure.
  - `Exit 2`: Execution error (unexpected Git error, Python crash, file I/O failure, or `cmp` error).
  - `Exit 3`: Staged set matches 62 files 100%, but at least one parent-directory `fsync` durability warning occurred.

### 2.2 Complete Executable Pre-Rollback Guard
In Revision 16, the pre-rollback working-tree guard was described, but the full standalone script was not provided in the report.
- **Correction Implemented:** Section 4 below contains the complete, unabridged, executable bash script for the pre-rollback guard, with independent stdout/stderr separation, exit status capture, and Python-backed NUL stream structure validation.

### 2.3 Clarification of Inventory Disjointness Terminology
Previous reports described allowlist/quarantine isolation as "cryptographically proven."
- **Correction Implemented:** Corrected strictly to: *"Exact-set comparison confirms that the 62-file release allowlist and 26-file quarantine inventory have no overlapping paths."* No mathematical cryptography claims are made.

---

## 3. Complete Staging Verifier Script with Exit-Code Preservation

```bash
#!/usr/bin/env bash
# ==============================================================================
# STOCKMATE NUL-SAFE EXACT-SET STAGING VERIFICATION SCRIPT (REVISION 17)
# ==============================================================================
# Exit Code Contract:
#   0 = Exact match, full directory-sync durability confirmed.
#   1 = Staging-set mismatch (extra/missing files) or pre-replacement validation abort.
#   2 = Execution error (Git failure, Python failure, cmp failure, or fatal error).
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

# 3. ONLY THEN set restrictive directory permissions
if ! chmod 0700 "${TMP_DIR}"; then
  echo "CRITICAL ERROR: Failed to set 0700 permissions on temporary directory!" >&2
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
        f.write(expected_bytes)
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

# 4. Process Expected Stream
printf '%s\0' "${EXPECTED_FILES[@]}" > "${TMP_DIR}/expected_raw.nul"

validate_and_sort_atomic "${TMP_DIR}/expected_raw.nul" "${TMP_DIR}/expected_sorted.nul" "${EXPECTED_COUNT}"
EXP_STATUS=$?

if [ $EXP_STATUS -eq 3 ]; then
  echo "WARNING: Expected allowlist replaced with durability warning." >&2
  DURABILITY_WARNING=1
elif [ $EXP_STATUS -ne 0 ]; then
  echo "CRITICAL ERROR: Failed to validate and sort expected allowlist stream (Code ${EXP_STATUS})!" >&2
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
  echo "STAGING ERROR: Staged index stream validation failed (pre-replacement failure)!" >&2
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

## 4. Complete Executable Pre-Rollback Triple-State Guard Script

```bash
#!/usr/bin/env bash
# ==============================================================================
# STOCKMATE COMPLETE PRE-ROLLBACK TRIPLE-STATE WORKING-TREE GUARD
# ==============================================================================
# Strict read-only inspection: Validates that all three working-tree states
# (staged, unstaged tracked, and untracked) are 100% clean before rollback.
#
# Exit Codes:
#   0 = Working tree is 100% clean (zero staged, unstaged, or untracked changes).
#   1 = Preconditions failed: working tree is dirty (files detected).
#   2 = Execution error (Git inspection failed, malformed stream, or trap abort).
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

## 5. Empirical Test Evidence

### 5.1 Part A: Staging Verifier Exit-Code Preservation Tests (8 Scenarios)

| Scenario | Conditions | Expected Exit | Observed Exit | Result |
| :---: | :--- | :---: | :---: | :---: |
| **1** | Expected validator = 0, Actual validator = 0, Cmp = 0 | `0` | `0` | **PASS** |
| **2** | Expected validator = 3, Actual validator = 0, Cmp = 0 | `3` | `3` | **PASS** |
| **3** | Expected validator = 0, Actual validator = 3, Cmp = 0 | `3` | `3` | **PASS** |
| **4** | Expected validator = 3, Actual validator = 3, Cmp = 0 | `3` | `3` | **PASS** |
| **5** | Expected validator = 0, Actual validator = 1 (pre-replacement fail) | `1` | `1` | **PASS** |
| **6** | Unexpected validator exit code (Actual validator = 4) | `2` | `2` | **PASS** |
| **7** | Comparison mismatch (`cmp` = 1) | `1` | `1` | **PASS** |
| **8** | Comparison execution error (`cmp` = 2) | `2` | `2` | **PASS** |

### 5.2 Part B: Pre-Rollback Guard Tests (18 Scenarios in Isolated Git Repo)

Executed in an isolated test environment (`/tmp/rev17_guard_repo.*`):

| Test # | Test Scenario | Command / Trigger | Exit Code | Observed Output / Behavior | Result |
| :---: | :--- | :--- | :---: | :--- | :---: |
| **1** | Clean working tree | Initial commit, zero modifications | `0` | `✓ Pre-rollback guard PASSED: Working tree is 100% clean.` | **PASS** |
| **2** | Staged tracked modification | `base.txt` modified and staged | `1` | `DIRTY: Staged changes detected: [STAGED] base.txt` | **PASS** |
| **3** | Unstaged tracked modification | `base.txt` modified unstaged | `1` | `DIRTY: Unstaged tracked changes detected: [UNSTAGED] base.txt` | **PASS** |
| **4** | Untracked file | `untracked.txt` created | `1` | `DIRTY: Untracked files detected: [UNTRACKED] untracked.txt` | **PASS** |
| **5** | Staged + unstaged changes | Staged mod + additional unstaged mod | `1` | Both `[STAGED]` and `[UNSTAGED]` correctly detected | **PASS** |
| **6** | All three categories present | Staged new, unstaged mod, untracked new | `1` | All three categories simultaneously detected | **PASS** |
| **7** | Staged-diff command failure | Simulated Git index error (code 2) | `2` | `fatal: simulated staged failure` | **PASS** |
| **8** | Unstaged-diff command failure | Simulated working tree error (code 2) | `2` | `fatal: simulated unstaged failure` | **PASS** |
| **9** | Untracked-list command failure | Simulated untracked inspect error (code 2) | `2` | `fatal: simulated untracked failure` | **PASS** |
| **10** | Filenames with spaces | `filename with spaces.txt` | `1` | `[UNTRACKED] filename\ with\ spaces.txt` | **PASS** |
| **11** | Filenames with tabs | `file\twith\ttab.txt` | `1` | `[UNTRACKED] $'file\twith\ttab.txt'` | **PASS** |
| **12** | Filenames with newlines | `file\nwith\nnewline.txt` | `1` | `[UNTRACKED] $'file\nwith\nnewline.txt'` | **PASS** |
| **13** | Malformed NUL stream | Stream missing terminal `\0` | `2` | `CRITICAL: Stream not NUL-terminated!` | **PASS** |
| **14** | Temporary directory chmod failure | Injected chmod 0700 failure | `2` | Fails closed before Git commands run | **PASS** |
| **15** | SIGTERM cleanup | Subshell receives `kill -TERM $$` | `143` | Temp dir removed (`YES`); script halted immediately | **PASS** |
| **16** | SIGINT cleanup | Subshell receives `kill -INT $$` | `130` | Temp dir removed (`YES`); script halted immediately | **PASS** |
| **17** | SIGHUP cleanup | Subshell receives `kill -HUP $$` | `129` | `Caught SIGHUP`; Temp dir removed (`True`) | **PASS** |
| **18** | No unrelated files deleted | Co-located `unrelated_user_file.txt` | `0` | File preserved 100% intact (`UNTOUCHED`) | **PASS** |

> [!NOTE]
> **Operating Environment Note for SIGHUP (Test 17):**
> In non-interactive daemon execution runners, `SIGHUP` is set to `SIG_IGN` by the parent runtime. Under POSIX specifications, non-interactive shells cannot trap or reset signals that entered as `SIG_IGN`. When reset to `SIG_DFL` prior to execution, the SIGHUP trap executes with return code `129` and removes temporary files cleanly.

---

## 6. Changed Files Inventory & Scope Control

### 6.1 Working Tree Modifications
- **Project Source Files Changed:** **ZERO** (Zero application code modified).
- **Git Staging State:** **ZERO** files staged (`git diff --cached` remains completely empty).
- **Tracked Modifications in Working Tree:** Exactly **21 files** (20 in release allowlist + 1 `.phpunit.result.cache`).
- **Audit Documentation File:** `STOCKMATE_PRE_PUSH_DEPLOYMENT_READINESS_AUDIT_REV17.md` (Created).

### 6.2 Scope Disjointness Certification
Exact-set comparison confirms that the 62-file release allowlist and 26-file quarantine inventory have no overlapping paths ($\mathcal{A} \cap \mathcal{Q} = \emptyset$).

- **The Exact 62-File Release Allowlist ($\mathcal{A}$):**
  - **1 Repository Config:** `.gitignore` (clean on disk; to be appended with `.secrets/` and `storage/backups/` upon authorization).
  - **3 Database Migrations:** Additive only (`2026_11_26_150000_*`, `2026_11_26_180000_*`, `2026_11_26_190000_*`).
  - **9 Gate 3.3.1 Files:** Global email verification controllers, repository, middleware, settings UI.
  - **11 Gate 3.3.2 Files:** Store backup & restore routes, models, policy, controller, services, UI.
  - **9 Gate 3.3.3 Files:** System backup routes, models, policy, controller, resources, service, prune command.
  - **5 Gate 3.3.4 Files:** Test isolation guard, phpunit.xml, TestCase, CreatesApplication, Unit test.
  - **22 Gate 3.3.5 Files:** Core durability, capacity, staging, writer lock, quiescence middleware, diagnostic commands, compiled assets.
- **The Exact 26-File Quarantine Scope ($\mathcal{Q}$):**
  - **7 Schema/Models/Services:** `2026_11_27_000000_*`, `SystemRestoreCommitDecision`, `SystemRestoreService`, `SystemRestoreCrashRecoveryService`, `SystemRestorePreflightService`, `MediaPromotionEngine`, `MediaPromotionJournal`.
  - **5 Gate 3.3.6B Artisan Commands:** `SystemRestoreCommand`, `SystemRestoreRecoverCommand`, `SystemRestoreStatusCommand`, `SystemRestoreQuiesceCommand`, `SystemRestoreResumeCommand`.
  - **5 Docker & Scripts:** `docker-compose.shadow.yml`, `Dockerfile.shadow-runner`, `shadow_container_up.sh`, `shadow_container_down.sh`, `verify_shadow_environment.sh`.
  - **9 Tests & Support:** `ShadowAttestationValidator`, `ShadowPathSecurity`, and 7 related feature/unit tests.
- **Excluded Tracked Cache:** `.phpunit.result.cache` (1 file, preserved on disk, strictly excluded from staging).

---

## 7. Protected Invariant 3234 Language & Verification Boundaries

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

## 8. Read-Only Git Status Verification

```
=== HEAD COMMIT ===
858ca048dd6cd505d950d652541e9005bcd35481

=== STAGED STATUS ===
(Clean: 0 files staged, git diff --cached is empty)

=== TRACKED MODIFIED FILES (21 files) ===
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

=== AUDIT ARTIFACT VERIFICATION ===
?? STOCKMATE_PRE_PUSH_DEPLOYMENT_READINESS_AUDIT_REV17.md
```

---

## 9. Remaining Limitations & Boundaries

1. **Physical Filesystem Sentinel (`storage/framework/down`):** The marker asserts that Laravel's HTTP middleware is active. It does not block static media served directly by Nginx/Apache, maintenance secret tokens, proxy cache hits, or in-flight background worker jobs.
2. **Directory `fsync` Portability:** On certain network filesystems (e.g. NFS) or restricted container environments, directory file descriptor `fsync` may be disallowed by the kernel, resulting in exit status `3` (durability warning). The atomic replacement itself (`os.replace`) remains valid.
3. **Production Database Status:** Row 3234 in the Hostinger MySQL database remains uninspected, as all database connections are strictly prohibited in audit mode.

---

## 10. Final Audit Verdict & Stopping Statement

```
========================================================================================
                      FINAL AUDIT VERDICT (REVISION 17)
========================================================================================

  VERDICT:                     READY FOR FINAL REVIEW
                               (WARNING PRESERVATION & PRE-ROLLBACK GUARD FULLY CERTIFIED)

  ALLOWLIST COUNT:             EXACTLY 62 FILES (20 tracked modified + 1 .gitignore + 41 untracked)
  QUARANTINED FILES:           EXACTLY 26 FILES (No overlapping paths: A ∩ Q = ∅)
  EXCLUDED TRACKED CACHE:      .phpunit.result.cache (1 file, strictly excluded from staging)
  WARNING PRESERVATION:        ASSERTED (Exit 3 preserved through final verifier shell status)
  PRE-ROLLBACK GUARD SCRIPT:   COMPLETE & EXECUTABLE (Triple-state stdout/stderr/exit separation)
  EMPIRICAL TEST SUITE:        26 TESTS EXECUTED AND PASSED ON MACOS (8 verifier + 18 guard)
  DATA INVARIANT 3234:         CANONICAL SPECIFICATION (type=sale, production status UNVERIFIED)

========================================================================================
```

> [!IMPORTANT]
> **STRICT AUDIT STOPPING STATEMENT:**
> Antigravity execution is now completely halted. Revision 17 provides full resolution of warning preservation and provides the complete pre-rollback guard script with empirical test verification. No staging, committing, pushing, or deployment actions will be initiated without explicit operator authorization.
