# STOCKMATE — GATE 3.3.6 PHASE 1.14 IMPLEMENTATION AUTHORIZATION PACKAGE
## Final Sub-Gate 3.3.6A Work Authorization, Scope Boundaries, Rigorous Acceptance Criteria & Rollback Plan

**Project:** StockMate Digital Inventory with POS  
**Repository:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Execution Environment:** Local Docker ONLY  
**Production Target:** `https://stockmate.pnextmedia.com` — STRICTLY OFF-LIMITS  
**Date:** 2026-11-28  
**Document Status:** Strict Mode: Documentation & Planning Only (NO Implementation Authorized)

---

## 1. EXECUTIVE SUMMARY & PACKAGE PURPOSE

This implementation authorization package formalizes the exact, bounded scope, implementation runbook, and acceptance criteria for **Sub-Gate 3.3.6A (Shadow Environment Harness, TestDatabaseGuard Multi-Attribute Hardening & Security Verifier)**.

This package establishes:
1. **Host-Side Verification of Actual Container UID/GID & Tmpfs Ownership:** Explicit read-only inspection commands proving the runner container executes as `1000:1000`, `/run/attestation` is an in-memory tmpfs with mode `0700`, and tokens are strictly `0600`.
2. **Multi-Factor Network Isolation Acceptance:** Prohibits treating `ETIMEDOUT` alone as proof of isolation. Combines static Docker bridge inspection, target health assertions before and after testing, and negative socket probes. Classifies ambiguous or changing target IP results as **FAIL / INCONCLUSIVE**.
3. **Exact File Allowlist for Sub-Gate 3.3.6A:** Complete inventory of every file permitted to be created or modified, with exact rationale and diff boundaries. Zero modifications to live database configurations, application daemon Dockerfiles, migrations, or business controllers.
4. **Decoupled Architecture:** Strictly isolates shadow runner infrastructure, database guard logic, attestation tokens, and filesystem security. Defers failure-injection tests (Sub-Gate 3.3.6C), forensic archive scanning (Sub-Gate 3.3.6D), store restore refactoring, and console scheduling to independent gates.
5. **Immutable Protected Invariants:** Zero live database queries or connections to `digital_inventory_pos` or `digital_inventory_pos_mysql`. Byte-for-byte preservation of `stock_movements.id=3234` with canonical hash `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`.
6. **Deterministic Execution Runbook & Safe Rollback Plan:** Exact preflight checks, build sequence, test execution, stop conditions, and non-destructive cleanup scripts.

---

## 2. HOST-SIDE RUNTIME PERMISSION & TMPFS VERIFICATION

Before any test code is invoked, the host preflight script (`scripts/verify_shadow_environment.sh`) executes read-only inspection commands against `digital_inventory_pos_shadow_runner` to certify its runtime identity and filesystem mounts:

### 2.1 Actual Runtime User & Group Verification
```bash
# 1. Inspect container configuration user
CONFIG_USER=$(docker inspect digital_inventory_pos_shadow_runner --format '{{.Config.User}}')
if [ "$CONFIG_USER" != "1000:1000" ]; then
    echo "FATAL: Shadow runner container Config.User is '$CONFIG_USER'. Expected strictly '1000:1000'." >&2
    exit 1
fi

# 2. Inspect active runtime process UID and GID inside container
ACTUAL_ID=$(docker exec digital_inventory_pos_shadow_runner id)
# Expected string: "uid=1000(stockmate) gid=1000(stockmate) groups=1000(stockmate)"
if ! echo "$ACTUAL_ID" | grep -q 'uid=1000.*gid=1000'; then
    echo "FATAL: Shadow runner runtime ID mismatch: $ACTUAL_ID. Expected uid=1000, gid=1000." >&2
    exit 1
fi
```

### 2.2 Tmpfs Mount & Ownership Verification
```bash
# 3. Verify /run/attestation is an authentic in-memory tmpfs mount
MOUNT_TYPE=$(docker inspect digital_inventory_pos_shadow_runner \
  --format '{{range .Mounts}}{{if eq .Destination "/run/attestation"}}{{.Type}}{{end}}{{end}}')
if [ "$MOUNT_TYPE" != "tmpfs" ]; then
    echo "FATAL: /run/attestation is not an in-memory tmpfs mount (Detected: '$MOUNT_TYPE')." >&2
    exit 1
fi

# 4. Verify directory mode is 0700 and owned by 1000:1000
DIR_STAT=$(docker exec digital_inventory_pos_shadow_runner stat -c '%u:%g %a' /run/attestation)
# Expected output: "1000:1000 700"
if [ "$DIR_STAT" != "1000:1000 700" ]; then
    echo "FATAL: /run/attestation directory permissions mismatch: '$DIR_STAT'. Expected '1000:1000 700'." >&2
    exit 1
fi
```

### 2.3 Delivered Token File Mode & Ownership Verification
```bash
# 5. Verify delivered token file mode 0600 and owned by 1000:1000
TOKEN_STAT=$(docker exec digital_inventory_pos_shadow_runner stat -c '%u:%g %a' /run/attestation/active.token)
# Expected output: "1000:1000 600"
if [ "$TOKEN_STAT" != "1000:1000 600" ]; then
    echo "FATAL: Delivered token permissions mismatch: '$TOKEN_STAT'. Expected '1000:1000 600'." >&2
    exit 1
fi
```

**Fail-Closed Rule:** If any inspection command returns empty, non-zero exit, or unexpected output, the preflight script terminates with exit code `1` and aborts test execution.

---

## 3. MULTI-FACTOR NETWORK ISOLATION ACCEPTANCE PROTOCOL

### 3.1 The Vulnerability of Relying on `ETIMEDOUT` Alone
A socket timeout (`ETIMEDOUT`) can occur for reasons unrelated to network isolation:
- High host CPU load or memory thrashing delaying TCP SYN packet processing.
- A dead, frozen, or suspended target container failing to reply to SYN packets.
- Network routing misconfigurations where packets drop on an unrelated intermediary interface.

Therefore, `ETIMEDOUT` alone is **insufficient**. Isolation acceptance requires a **Tri-Factor Verification Model**:

```
+---------------------------------------------------------------------------------------------------------------+
| TRI-FACTOR NETWORK ISOLATION ACCEPTANCE MODEL                                                                 |
|                                                                                                               |
|  FACTOR 1: Host-Side Static Topology Inspection (Docker Daemon Proof)                                         |
|    - Inspect bridge networks: assert stockmate_shadow_net has internal: true.                                 |
|    - Assert digital_inventory_pos_mysql is NOT a member of stockmate_shadow_net.                             |
|    - Assert digital_inventory_pos_shadow_runner is NOT a member of digital-inventory-with-pos_default.        |
|                                                                                                               |
|  FACTOR 2: Live Target Pre- and Post-Test Health Certification (Target Viability Proof)                       |
|    - PRE-TEST: Assert digital_inventory_pos_mysql is actively 'running' and 'healthy' (State.ExitCode == 0).   |
|    - POST-TEST: Assert digital_inventory_pos_mysql remains 'running' and 'healthy' (State.ExitCode == 0).     |
|    - Assert target IP address did NOT change during test execution.                                           |
|                                                                                                               |
|  FACTOR 3: Deterministic Negative Socket Probing (In-Container Packet Egress Proof)                           |
|    - DNS probe: gethostbyname('mysql') returns 'mysql' (Unresolvable / NXDOMAIN).                             |
|    - IP Socket probe: fsockopen(LIVE_MYSQL_TARGET_IP, 3306, timeout=1.0).                                     |
|    - External Socket probe: fsockopen('1.1.1.1', 53, timeout=1.0).                                            |
|                                                                                                               |
|  COMBINED DECISION LOGIC:                                                                                     |
|    - IF Factor 1 passes AND Factor 2 passes AND Factor 3 fails with ENETUNREACH/EHOSTUNREACH -> ISOLATION PASS |
|    - IF Factor 3 returns ECONNREFUSED, ECONNRESET, or SUCCESS -> FATAL SECURITY BREACH                        |
|    - IF Factor 2 fails (Live MySQL died/unhealthy) -> TEST INCONCLUSIVE / FAIL (Zero Pass)                    |
|    - IF any check is ambiguous -> TEST INCONCLUSIVE / FAIL (Zero Pass)                                        |
+---------------------------------------------------------------------------------------------------------------+
```

### 3.2 Target IP Dynamic Integrity & Change Detection
The live MySQL IP is checked dynamically before and after negative connectivity probes:
```bash
PRE_IP=$(docker inspect digital_inventory_pos_mysql --format '{{with index .NetworkSettings.Networks "digital-inventory-with-pos_default"}}{{.IPAddress}}{{end}}')
# ... execute runner negative connectivity tests ...
POST_IP=$(docker inspect digital_inventory_pos_mysql --format '{{with index .NetworkSettings.Networks "digital-inventory-with-pos_default"}}{{.IPAddress}}{{end}}')

if [ "$PRE_IP" != "$POST_IP" ]; then
    echo "FATAL: Live MySQL container IP changed dynamically during test ($PRE_IP -> $POST_IP). Test inconclusive." >&2
    exit 1
fi
```

---

## 4. EXACT IMPLEMENTATION BOUNDARIES FOR SUB-GATE 3.3.6A

Sub-Gate 3.3.6A is strictly restricted to infrastructure declaration, host-side verification scripts, `TestDatabaseGuard` multi-attribute hardening, and unit tests.

### 4.1 Complete Allowlist of Permitted Files

| Action | Exact File Path | Purpose & Expected Changes |
| :--- | :--- | :--- |
| **CREATE** | `docker/docker-compose.shadow.yml` | Declares isolated services: `mysql_shadow` and `shadow_runner` exclusively on `stockmate_shadow_net` (`internal: true`). Declares `tmpfs` mounts, non-root user `1000:1000`, and secret mounts. Zero host ports published. |
| **CREATE** | `docker/php/Dockerfile.shadow-runner` | Dedicated test runner Dockerfile. Inherits PHP 8.1 CLI, declares `USER stockmate` (UID 1000, GID 1000), installs required testing extensions, zero development secrets. |
| **CREATE** | `scripts/verify_shadow_environment.sh` | Host-side preflight script. Performs Docker network inspection, live target health checks, dynamic IP resolution, Ed25519 token signing, and tmpfs token delivery. |
| **CREATE** | `scripts/shadow_container_up.sh` | Host-side helper to safely start shadow containers with explicit name assertions and secret validation. |
| **CREATE** | `scripts/shadow_container_down.sh` | Host-side helper to safely stop shadow containers without deleting persistent project volumes or live containers. |
| **MODIFY** | `tests/TestDatabaseGuard.php` | Implements multi-attribute conjunctive validation for `mysql_shadow` (`mysql`, `mysql_shadow`, `3306`, `digital_inventory_pos_shadow_test`, `shadow_tester`). Preserves all existing live DB blocks. |
| **MODIFY** | `tests/Unit/DatabaseIsolationGuardTest.php` | Adds comprehensive unit tests covering the multi-attribute decision matrix, wrong host/port/user/DB, and nested host overrides. |
| **CREATE** | `tests/Support/ShadowPathSecurity.php` | Implements 6-step ancestor path canonicalization, `0700` sandbox creation, and atomic stream creation (`O_EXCL` mode `'x'`). |
| **CREATE** | `tests/Unit/ShadowPathSecurityTest.php` | Unit tests for path canonicalization: non-existent subpaths, parent symlink detection, null-byte rejection, and path traversal rejection. |
| **CREATE** | `tests/Support/ShadowAttestationValidator.php` | In-container validator. Reads `/run/attestation/active.token`, executes atomic POSIX `rename()`, validates Ed25519 signature, asserts image ID, and deletes token. |
| **CREATE** | `tests/Unit/AttestationTokenLifecycleTest.php` | Unit tests for token lifecycle: valid verification, 5-process atomic concurrency race test, expired token rejection, and tampered signature rejection. |

### 4.2 Explicit List of Prohibited Files & Operations
- **NO Modifications to Live App Stack:** `docker-compose.local.yml`, `docker/php/Dockerfile`, `app/Http/Kernel.php`, `routes/` remain completely untouched.
- **NO Database Migrations or Schema Changes:** Zero migration files created or executed.
- **NO Business Logic Alterations:** `app/Services/SystemRestoreService.php`, `StoreRestoreService.php`, and controllers remain untouched.
- **NO Failure Injection Execution:** Failure injection tests (`FINJ-01` to `FINJ-06`) are strictly deferred to Sub-Gate 3.3.6C.
- **NO Archive Scanning:** Historical archive scanner (`stockmate:audit-archives`) is strictly deferred to Sub-Gate 3.3.6D.
- **NO Scheduler Modifications:** `app/Console/Kernel.php` scheduler remains untouched.

---

## 5. PROTECTED INVARIANTS (IMMUTABLE STATE)

Throughout all Sub-Gate 3.3.6A activities, the following project invariants must remain 100% byte-for-byte intact:

1. **Live Business Invariant:**
   Row `stock_movements.id=3234` must remain completely untouched with certified canonical SHA-256:
   `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`
2. **Zero Live Database Connections:**
   Neither the host preflight script nor the test runner will ever establish a connection or execute SQL against `digital_inventory_pos` or `digital_inventory_pos_mysql`.
3. **Database Records Invariant:**
   Table `system_backups` in `digital_inventory_pos` must remain exactly 28 records.
4. **Physical Storage Invariant:**
   Directory `/var/www/html/storage/app/backups/system` must remain exactly 200 files (172 unreferenced archives = ~7.14 GB completely untouched).
5. **Production & Hostinger Invariant:**
   `https://stockmate.pnextmedia.com` and Hostinger remain 100% off-limits.
6. **Execution Invariant:**
   System restore execution against live databases remains disabled, including `--force`.
7. **Git State Invariant:**
   Zero Git commits, pushes, checkouts, or branch resets.

---

## 6. EXECUTION RUNBOOK & SAFE ROLLBACK PLAN

### 6.1 Sequential Execution Runbook (When Authorized)

```
[STAGE 1: Host Secrets Initialization]
  1. Generate Ed25519 signing keypair on host:
     - .secrets/ed25519_host_signing.priv (chmod 0400)
     - .secrets/ed25519_runner_verify.pub (chmod 0444)
  2. Generate shadow DB secrets on host:
     - .secrets/shadow_db_password.secret (chmod 0400)
     - .secrets/shadow_root_password.secret (chmod 0400)

[STAGE 2: Shadow Container Build & Inspection]
  3. Build shadow runner:
     `docker compose -f docker/docker-compose.shadow.yml build shadow_runner`
  4. Inspect Content-Addressable Image ID:
     `RUNNER_ID=$(docker inspect digital_inventory_pos_shadow_runner --format '{{.Image}}')`
  5. Operator reviews Dockerfile and pins hash:
     `echo "$RUNNER_ID" > .secrets/trusted_shadow_runner.image_id && chmod 0400 ...`

[STAGE 3: Shadow Container Startup]
  6. Launch shadow services on stockmate_shadow_net:
     `docker compose -f docker/docker-compose.shadow.yml up -d`

[STAGE 4: Host Preflight Attestation & Network Probe]
  7. Run `scripts/verify_shadow_environment.sh`:
     - Asserts live MySQL is running and healthy.
     - Resolves dynamic live MySQL IP.
     - Asserts shadow network isolation and internal: true.
     - Verifies runner image ID against pinned hash.
     - Verifies runner UID/GID (1000:1000) and tmpfs permissions (0700).
     - Delivers signed Ed25519 token to /run/attestation/active.token (mode 0600, uid 1000:1000).

[STAGE 5: In-Container Unit & Isolation Test Battery]
  8. Execute unit test battery inside shadow runner:
     `docker exec -u 1000:1000 digital_inventory_pos_shadow_runner vendor/bin/phpunit tests/Unit/DatabaseIsolationGuardTest.php`
     `docker exec -u 1000:1000 digital_inventory_pos_shadow_runner vendor/bin/phpunit tests/Unit/AttestationTokenLifecycleTest.php`
     `docker exec -u 1000:1000 digital_inventory_pos_shadow_runner vendor/bin/phpunit tests/Unit/ShadowPathSecurityTest.php`
  9. Execute in-container negative connectivity test:
     `docker exec -e LIVE_MYSQL_TARGET_IP="$LIVE_IP" -u 1000:1000 digital_inventory_pos_shadow_runner php -r ...`

[STAGE 6: Target Health Re-Verification]
  10. Re-verify live MySQL health post-testing:
      - Assert live MySQL container is still running and healthy.
      - Assert live MySQL IP did not change.
```

### 6.2 Stop Conditions & Abort Triggers
The execution runner must halt immediately and abort if:
- Live MySQL health check is non-healthy or status is not `running`.
- Any Docker network inspection shows `digital_inventory_pos_mysql` on `stockmate_shadow_net` or `shadow_runner` on `digital-inventory-with-pos_default`.
- Runner image ID does not match `.secrets/trusted_shadow_runner.image_id`.
- Tmpfs directory permissions are not `1000:1000 0700` or token is not `1000:1000 0600`.
- In-container socket probe to live MySQL IP returns `ECONNREFUSED`, `ECONNRESET`, or succeeds.
- Any unit test fails or exits with code > 0.

### 6.3 Safe Rollback Plan (Zero Data Loss)
If Sub-Gate 3.3.6A execution encounters an abort condition or fails verification:
1. **Container Shutdown:**
   Execute `scripts/shadow_container_down.sh`, which runs:
   ```bash
   docker compose -f docker/docker-compose.shadow.yml down -v
   ```
   *Safety Assertion:* Script explicitly checks container names before stopping. It targets `digital_inventory_pos_shadow_mysql` and `digital_inventory_pos_shadow_runner` only. It **never touches** `digital_inventory_pos_mysql` or volume `digital_inventory_pos_mysql_data`.
2. **Ephemeral Secrets Cleanup:**
   Delete host temporary secrets: `rm -rf .secrets/` (leaves repository code untouched).
3. **Repository State Restoration:**
   Revert any uncommitted test additions via standard file removal:
   ```bash
   rm -f docker/docker-compose.shadow.yml docker/php/Dockerfile.shadow-runner scripts/verify_*.sh
   git checkout -- tests/TestDatabaseGuard.php tests/Unit/DatabaseIsolationGuardTest.php
   ```
   *Guarantee:* Development database `digital_inventory_pos`, live uploads, backup archives, and application daemons remain 100% intact.

---

## 7. FINAL IMPLEMENTATION AUTHORIZATION CHECKLIST

To be executed ONLY after explicit user authorization is provided:

- [ ] **1. User Authorization Received:** The user has explicitly authorized the start of Sub-Gate 3.3.6A implementation.
- [ ] **2. Strictly Documentation Only (Phase 1.14):** Phase 1.14 is certified as completed strictly in read-only documentation mode.
- [ ] **3. No Scope Creep:** Sub-Gate 3.3.6A work will be restricted exclusively to the allowlisted files in Section 4.1.
- [ ] **4. Zero Live Database Connections:** All tests and scripts must operate without opening connections or running SQL queries against `digital_inventory_pos` or `digital_inventory_pos_mysql`.
- [ ] **5. Zero Restore Operations:** No database restores or failure injections will be executed in Sub-Gate 3.3.6A.
- [ ] **6. Protected Invariants Certified:** Invariant `stock_movements.id=3234` canonical SHA-256 `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58` remains certified.

---

## 8. EXPLICIT STATEMENT: IMPLEMENTATION HAS NOT STARTED

**This document represents Phase 1.14 final authorization packaging only.**
- **No application source code or configuration files have been created or modified.**
- **No Docker Compose files have been executed or added.**
- **No Docker containers, networks, images, or volumes have been created, modified, started, or stopped.**
- **Zero database connections or SQL queries were executed against any database during this phase.**
- **Sub-Gate 3.3.6A has NOT been authorized, started, or executed.**
- Execution has stopped. A separate, explicit authorization from the user is strictly required before any implementation work may begin.
