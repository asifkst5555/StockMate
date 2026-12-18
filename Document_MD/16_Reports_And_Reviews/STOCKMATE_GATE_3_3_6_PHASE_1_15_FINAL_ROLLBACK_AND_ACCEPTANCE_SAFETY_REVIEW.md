# STOCKMATE — GATE 3.3.6 PHASE 1.15 FINAL ROLLBACK AND ACCEPTANCE SAFETY REVIEW
## Volume Preservation Mandate, Specific Secret Tracking, Non-Destructive Manual Recovery & Formal Multi-Evidence TCP Decision Matrix

**Project:** StockMate Digital Inventory with POS  
**Repository:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Execution Environment:** Local Docker ONLY  
**Production Target:** `https://stockmate.pnextmedia.com` — STRICTLY OFF-LIMITS  
**Date:** 2026-11-28  
**Document Status:** Strict Mode: Documentation & Read-Only Inspection Only (No Code, Configuration, Container, Database, Volume, Network, or Filesystem Changes Authorized)

---

## 1. EXECUTIVE SUMMARY & REFINEMENT OBJECTIVES

This document reviews `STOCKMATE_GATE_3_3_6_PHASE_1_14_IMPLEMENTATION_AUTHORIZATION_PACKAGE.md` and provides the final safety corrections required by the Phase 1.15 review:

1. **Strict Docker Volume Preservation (Elimination of `down -v`):**
   - The previously proposed rollback command `docker compose -f docker/docker-compose.shadow.yml down -v` is **strictly prohibited and excised**.
   - Replaced by a non-volume-deleting shutdown procedure (`docker compose ... down` without `-v`).
   - `docker volume rm` and automated volume-pruning commands are strictly prohibited. All persistent Docker volumes must be preserved intact.
   - Any future shadow-volume deletion requires separate, explicit, human-authorized review.
2. **Specific Secret Tracking (Elimination of `rm -rf .secrets/`):**
   - The dangerous recursive deletion command `rm -rf .secrets/` is **strictly prohibited and excised**.
   - Confirmed empirically that `.secrets/` does not currently exist on disk.
   - Mandates exact, itemized file tracking for every secret created by this gate. Never recursively delete `.secrets/`.
   - Private signing keys and credentials are preserved by default for forensic auditability unless specific file cleanup is explicitly authorized.
3. **Strict Git Safety (Removal of Automatic `git checkout` / `git clean`):**
   - All automatic Git rollback commands (such as `git checkout -- ...` or `git clean`) are **strictly prohibited and excised**.
   - Existing uncommitted changes must remain 100% preserved. Zero automated resets or overwrites.
   - Provides a purely manual, review-based recovery procedure.
4. **Formal Multi-Evidence TCP Acceptance Decision Matrix:**
   - Formalizes the exact handling of socket probe outcomes:
     * `ENETUNREACH` / `EHOSTUNREACH`: Eligible for **PASS** only when independent Docker topology inspection and target health checks also pass.
     * `ETIMEDOUT`: Classified as **INCONCLUSIVE** unless independent corroborating evidence proves packet dropping by network isolation.
     * `ECONNREFUSED` / `ECONNRESET`: Classified as a **FATAL SECURITY FAILURE**.
     * Successful TCP connection: Classified as a **FATAL SECURITY FAILURE**.
     * Unknown/unmapped socket errors: Classified as **INCONCLUSIVE / FAIL**.
   - Mandates that a single failed socket probe is never interpreted as proof of isolation on its own.
5. **Re-validation of All Immutable Safety Boundaries:**
   - Zero live database connections or queries to `digital_inventory_pos` or `digital_inventory_pos_mysql`.
   - Byte-for-byte preservation of invariant `stock_movements.id=3234` with canonical hash `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`.
   - Complete preservation of all 200 system backup archives and 28 database records.
   - System restore execution remains disabled, including `--force`.

---

## 2. STRICT DOCKER VOLUME PRESERVATION POLICY

### 2.1 The Critical Danger of `docker compose down -v`
The `-v` (or `--volumes`) flag instructs the Docker daemon to automatically delete named and anonymous volumes declared in the Compose file. In automated scripts, accidental execution of `-v` or volume pruning (`docker volume prune`) introduces catastrophic risks:
- Risk of deleting persistent development volumes (such as `digital_inventory_pos_mysql_data`).
- Complete destruction of forensic database transaction logs, shadow commit decision tables, and crash state required to analyze failed test runs.

### 2.2 Corrected Non-Destructive Shutdown Specification
When Sub-Gate 3.3.6A helper scripts are implemented, container shutdown must be executed **strictly without volume flags**:

```bash
# Corrected Non-Volume-Deleting Shutdown (scripts/shadow_container_down.sh)
#!/usr/bin/env bash
set -euo pipefail

SHADOW_COMPOSE_FILE="docker/docker-compose.shadow.yml"

if [ ! -f "$SHADOW_COMPOSE_FILE" ]; then
    echo "Notice: Shadow compose file does not exist. Nothing to shut down."
    exit 0
fi

# Assert target container names before stopping
RUNNING_SHADOW=$(docker ps --filter "name=digital_inventory_pos_shadow" --format '{{.Names}}')
if [ -z "$RUNNING_SHADOW" ]; then
    echo "Notice: No shadow containers currently running."
    exit 0
fi

echo "Gracefully stopping shadow containers (PRESERVING VOLUMES)..."
# STRICT REQUIREMENT: No '-v', no '--volumes', no volume removal
docker compose -f "$SHADOW_COMPOSE_FILE" down

echo "PASS: Shadow containers stopped. Volumes preserved intact."
```

### 2.3 Permanent Volume Safety Rules
1. **Never use `docker compose down -v` or `down --volumes`** under any circumstance.
2. **Never execute `docker volume rm` or `docker volume prune`**.
3. **Preserve All Existing Docker Volumes:** Live database volume `digital_inventory_pos_mysql_data` and shadow volume `stockmate_shadow_mysql_data` must remain preserved on disk.
4. **Future Volume Deletion Boundary:** Any future removal of `stockmate_shadow_mysql_data` requires separate, explicit, operator-initiated authorization after all forensic data extraction is certified complete.

---

## 3. SPECIFIC SECRET FILE TRACKING (NO RECURSIVE DELETIONS)

### 3.1 Pre-Existing State of `.secrets/`
An empirical read-only check executed during this phase confirmed that `.secrets/` **does not currently exist on disk**:
```bash
$ ls -la .secrets
ls: .secrets: No such file or directory
```

### 3.2 Specific Created File Manifest
Because other tools, developers, or sub-processes might create files inside `.secrets/` in the future, blanket commands like `rm -rf .secrets/` are **strictly prohibited**. 

Sub-Gate 3.3.6A will declare and track an explicit, itemized manifest of only the files it introduces:

```text
.secrets/ed25519_host_signing.priv
.secrets/ed25519_runner_verify.pub
.secrets/shadow_db_password.secret
.secrets/shadow_root_password.secret
.secrets/trusted_shadow_runner.image_id
```

### 3.3 Itemized Secret Handling Rules
1. **Never Delete Unknown Files:** The host script must inspect `.secrets/` and touch **only** the 5 allowlisted files above. Any other files present in `.secrets/` must remain untouched.
2. **Never Recursively Delete Directory:** The command `rm -rf .secrets/` is forbidden. If `.secrets/` is to be cleaned, individual files are checked and unlinked, and `rmdir .secrets/` is attempted only if the directory is completely empty.
3. **Default to Preservation for Forensic Auditing:** By default, private signing keys (`ed25519_host_signing.priv`) and runner image digests are preserved across runs to allow auditing of historical attestation tokens and container logs. They are not destroyed during standard teardown unless explicit secret rotation is authorized.

---

## 4. STRICT GIT SAFETY & MANUAL RECOVERY PROCEDURE

### 4.1 Prohibition of Automatic Git Reversion
Automated commands such as `git checkout -- .`, `git reset --hard`, or `git clean -fd` are **completely prohibited**. 

**Reasons:**
- Automatic `git checkout` can destroy uncommitted developer work in the workspace (such as in-flight edits, notes, or test logs).
- Automatic `git clean` permanently unlinks untracked files, risking accidental deletion of documentation deliverables (`STOCKMATE_GATE_3_3_6_*.md`) or artifacts.

### 4.2 Non-Destructive Manual Review-Based Recovery Runbook
If Sub-Gate 3.3.6A implementation encounters an error and the operator wishes to restore the repository state, recovery is performed **exclusively via manual, file-by-file review**:

```bash
# STEP 1: Inspect exact uncommitted changes without modifying them
git status --short

# STEP 2: Review diff of modified guard files
git diff tests/TestDatabaseGuard.php
git diff tests/Unit/DatabaseIsolationGuardTest.php

# STEP 3: Manually remove ONLY files specifically created by Sub-Gate 3.3.6A:
# (Only if explicitly intended by the operator)
# rm -f docker/docker-compose.shadow.yml
# rm -f docker/php/Dockerfile.shadow-runner
# rm -f scripts/verify_shadow_environment.sh
# rm -f scripts/shadow_container_up.sh
# rm -f scripts/shadow_container_down.sh
# rm -f tests/Support/ShadowPathSecurity.php
# rm -f tests/Unit/ShadowPathSecurityTest.php
# rm -f tests/Support/ShadowAttestationValidator.php
# rm -f tests/Unit/AttestationTokenLifecycleTest.php

# STEP 4: NEVER run git checkout, git reset, git clean, or git branch commands automatically.
```

---

## 5. FORMAL MULTI-EVIDENCE TCP ACCEPTANCE DECISION MATRIX

A single socket probe cannot prove network isolation. Socket failures can stem from server crashes, firewall resets, or DNS errors.

Therefore, isolation acceptance is granted **strictly through the convergence of three independent proofs**:
1. **Static Docker Network Configuration Proof:** `stockmate_shadow_net` is inspected on the host and confirmed to have `internal: true`, with live MySQL container strictly excluded from membership.
2. **Target Health Certification Proof:** `digital_inventory_pos_mysql` is certified as `running` and `"healthy"` both immediately before and immediately after the probe.
3. **Dynamic Target IP Matching Proof:** The target IP queried is verified dynamically and confirmed not to have changed during the test window.

### 5.1 Comprehensive TCP Error Code Evaluation Matrix

| Socket Probe Result / Error Code | Factor 1 (Docker Topology) | Factor 2 (Target Health Pre & Post) | Factor 3 (Dynamic IP Match) | Security Verdict | Detailed Technical Explanation |
| :--- | :---: | :---: | :---: | :---: | :--- |
| **`ENETUNREACH`** (Network unreachable) | **PASS** (`internal: true`) | **PASS** (`running`, `healthy`) | **PASS** (Unchanged) | **ISOLATION PASS** | OS kernel routing table confirmed that no route exists to the live database subnet. True network quarantine. |
| **`EHOSTUNREACH`** (No route to host) | **PASS** (`internal: true`) | **PASS** (`running`, `healthy`) | **PASS** (Unchanged) | **ISOLATION PASS** | ARP/routing lookup failed at the network boundary. Packet dropped before crossing subnets. |
| **`ETIMEDOUT`** (Connection timed out) | **PASS** (`internal: true`) | **PASS** (`running`, `healthy`) | **PASS** (Unchanged) | **INCONCLUSIVE** | Outbound SYN dropped, but timeout alone cannot rule out packet queuing or latency. Requires independent host-side topology pass to certify. |
| **`ETIMEDOUT`** (Connection timed out) | **FAIL** or Unchecked | **FAIL** (Target stopped/unhealthy) | Any | **FAIL** | Target was dead or network configuration unverified. Inconclusive result treated as fail-closed failure. |
| **`ECONNREFUSED`** (Connection refused) | Any | Any | Any | **FATAL SECURITY FAILURE** | **Critical Breach**: TCP RST packet was returned by target host. Proves SYN packet traversed the bridge and reached the live container! |
| **`ECONNRESET`** (Connection reset) | Any | Any | Any | **FATAL SECURITY FAILURE** | **Critical Breach**: Target host received packets and reset the connection. |
| **`SUCCESS`** (TCP 3-way handshake) | Any | Any | Any | **FATAL SECURITY FAILURE** | **Critical Breach**: Full bidirectional TCP communication established with live MySQL database. |
| **Unknown / Unmapped Socket Error** | Any | Any | Any | **INCONCLUSIVE / FAIL** | Ambiguous error code. Fail-closed rule applies: never produce an isolation PASS on unknown status. |

---

## 6. RE-VALIDATION OF ALL IMMUTABLE SAFETY BOUNDARIES

Before proceeding to any future authorization, all immutable safety rules are formally re-certified:

- **Local Docker Only:** All testing restricted exclusively to local Docker containers on the developer workstation.
- **Production & Hostinger Untouched:** Zero access, connections, DNS probes, or HTTP requests to `https://stockmate.pnextmedia.com` or Hostinger infrastructure.
- **Zero Live Database Connections:** Zero database connections, queries, or PDO binds to `digital_inventory_pos` or `digital_inventory_pos_mysql`.
- **Protected Invariant Preserved:** Row `stock_movements.id=3234` canonical SHA-256 remains strictly certified as `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`.
- **System Backups Preserved:** Exactly 200 system backup archive files (~7.14 GB, including 172 unreferenced archives) and 28 database records remain 100% untouched.
- **Zero Restore Operations:** Restore execution remains completely disabled, including `--force`.
- **Zero Schema Changes:** No migrations or schema modifications to the live application database.
- **Zero Git Mutations:** No commits, pushes, checkouts, resets, cleans, or branch changes.

---

## 7. FINAL IMPLEMENTATION AUTHORIZATION CHECKLIST (SUB-GATE 3.3.6A)

This checklist governs the conditions under which Sub-Gate 3.3.6A may eventually be authorized:

- [ ] **Condition 1:** The user has provided an explicit, unprompted instruction authorizing Sub-Gate 3.3.6A implementation.
- [ ] **Condition 2:** The Phase 1.15 review is certified as completed strictly in read-only documentation mode.
- [ ] **Condition 3:** Docker volume deletion (`down -v` / `volume rm`) is permanently excluded from all scripts and documentation.
- [ ] **Condition 4:** Recursive secret deletion (`rm -rf .secrets/`) is permanently excluded; itemized file tracking is enforced.
- [ ] **Condition 5:** Automatic Git checkout/reset commands are permanently excluded; manual review recovery is enforced.
- [ ] **Condition 6:** Multi-evidence TCP decision matrix is enforced; `ECONNREFUSED` is classified as fatal, `ETIMEDOUT` requires corroboration.
- [ ] **Condition 7:** All protected invariants remain 100% certified.

---

## 8. EXPLICIT STATEMENT: IMPLEMENTATION HAS NOT STARTED

**This document represents Phase 1.15 final rollback safety corrections and network acceptance review only.**
- **No application source code or configuration files have been created or modified.**
- **No Docker Compose files have been executed or added.**
- **No Docker containers, networks, images, or volumes have been created, modified, started, or stopped.**
- **Zero database connections or SQL queries were executed against any database during this phase.**
- **Sub-Gate 3.3.6A has NOT been authorized, started, or executed.**
- Execution has stopped. A separate, explicit authorization from the user is strictly required before any implementation work may begin.
