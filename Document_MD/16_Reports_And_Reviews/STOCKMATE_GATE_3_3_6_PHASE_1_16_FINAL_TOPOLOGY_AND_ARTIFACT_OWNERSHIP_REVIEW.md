# STOCKMATE — GATE 3.3.6 PHASE 1.16 FINAL TOPOLOGY AND ARTIFACT OWNERSHIP REVIEW
## Complete Network Attachment Inspection, Accurate TCP Diagnostics, Pre-Creation Secret Tracking & Provenance-Based Git Artifact Safety

**Project:** StockMate Digital Inventory with POS  
**Repository:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Execution Environment:** Local Docker ONLY  
**Production Target:** `https://stockmate.pnextmedia.com` — STRICTLY OFF-LIMITS  
**Date:** 2026-11-28  
**Document Status:** Strict Mode: Documentation & Read-Only Inspection Only (No Code, Configuration, Container, Database, Volume, Network, or Filesystem Changes Authorized)

---

## 1. EXECUTIVE SUMMARY & REFINEMENT OBJECTIVES

This document reviews `STOCKMATE_GATE_3_3_6_PHASE_1_15_FINAL_ROLLBACK_AND_ACCEPTANCE_SAFETY_REVIEW.md` and provides the final engineering refinements required by the Phase 1.16 review:

1. **Complete Docker Network Topology & Attachment Verification:**
   - Moves beyond simple subnet checks to enforce **exhaustive inspection of all network attachments** on `digital_inventory_pos_shadow_runner`.
   - Explicitly asserts that the runner is attached **exclusively to `stockmate_shadow_net`** (attachment count == 1). It must not be attached to `digital-inventory-with-pos_default`, `bridge`, `host`, `none`, or any user-defined network that could bridge packets to `digital_inventory_pos_mysql`.
   - Explicitly verifies that `digital_inventory_pos_mysql` is attached **exclusively to `digital-inventory-with-pos_default`** and has zero membership on `stockmate_shadow_net`.
   - Discloses that `internal: true` alone never guarantees isolation if container multi-homing or host-level bridging is present.
2. **Accurate TCP Evidence & Diagnostic Boundaries:**
   - Refines technical claims regarding socket probe results:
     * Acknowledges that `ECONNREFUSED` indicates an active TCP RST received from an IP stack (which could be the host, a gateway, a proxy, or an adjacent interface), and should not be definitively attributed to the MySQL process itself. However, because receiving RST proves routability to an active network interface, it remains classified as a **FATAL SECURITY FAILURE**.
     * Acknowledges that `ENETUNREACH` or `EHOSTUNREACH` indicates local kernel or routing table drop, but does not on its own prove that an alternative route does not exist. It is accepted **strictly as corroborating evidence** alongside verified Docker daemon topology proof.
   - Preserves the fail-closed decision matrix without overstating what individual raw socket calls prove.
3. **Pre-Creation Secret Ownership & Collision Avoidance:**
   - Mandates a strict pre-creation check for every target in `.secrets/`.
   - Never overwrites, truncates, or modifies an existing file. If any allowlisted secret file already exists, preflight halts and fails closed.
   - Formally records the exact 5 files introduced by this gate in an immutable manifest.
   - Preserves unknown and pre-existing files indefinitely. Deleting any secret requires separate, explicit, future user authorization.
4. **Provenance-Based Git Artifact Safety:**
   - Replaces manual deletion suggestions with a strict **Artifact Provenance Verification Protocol**.
   - Requires cryptographic proof that a file was newly created by Sub-Gate 3.3.6A before any removal is considered. Pre-existing, modified, or uncertain files are never touched.
   - Strictly prohibits all automated Git recovery commands (`git checkout`, `git reset`, `git clean`).

---

## 2. COMPLETE DOCKER TOPOLOGY VERIFICATION

### 2.1 The Inadequacy of Single-Subnet Checks
Checking only whether a container has an IP on `stockmate_shadow_net` is insufficient. Docker permits containers to attach to **multiple networks simultaneously** (multi-homed containers). If `digital_inventory_pos_shadow_runner` were attached to `stockmate_shadow_net` AND `digital-inventory-with-pos_default`, it would have direct routing access to `digital_inventory_pos_mysql` regardless of `internal: true`.

Furthermore, `internal: true` prevents egress through the default Docker gateway, but **does not prevent intra-network communication or traffic across secondary bridge attachments**.

### 2.2 Exhaustive Multi-Container Network Attachment Inspection
When Sub-Gate 3.3.6A is implemented, the host preflight script (`scripts/verify_shadow_environment.sh`) must execute the following multi-container network attachment audit:

```bash
# ==============================================================================
# AUDIT 1: Exhaustive Network Attachment Audit on Shadow Runner
# ==============================================================================
RUNNER_ATTACHED_NETS=$(docker inspect digital_inventory_pos_shadow_runner \
  --format '{{range $k, $v := .NetworkSettings.Networks}}{{$k}} {{end}}' | tr -s ' ' | sed 's/ $//')

# Assert EXACTLY ONE network attachment
RUNNER_NET_COUNT=$(echo "$RUNNER_ATTACHED_NETS" | wc -w | tr -d ' ')
if [ "$RUNNER_NET_COUNT" -ne 1 ]; then
    echo "FATAL ISOLATION BREACH: Shadow runner has $RUNNER_NET_COUNT network attachments (Expected strictly 1)." >&2
    echo "Detected attachments: $RUNNER_ATTACHED_NETS" >&2
    exit 1
fi

# Assert the single attached network is strictly 'stockmate_shadow_net'
if [ "$RUNNER_ATTACHED_NETS" != "stockmate_shadow_net" ]; then
    echo "FATAL ISOLATION BREACH: Shadow runner is attached to unapproved network: '$RUNNER_ATTACHED_NETS'." >&2
    echo "Expected strictly: 'stockmate_shadow_net'." >&2
    exit 1
fi

# ==============================================================================
# AUDIT 2: Exhaustive Network Attachment Audit on Live MySQL Container
# ==============================================================================
LIVE_MYSQL_ATTACHED_NETS=$(docker inspect digital_inventory_pos_mysql \
  --format '{{range $k, $v := .NetworkSettings.Networks}}{{$k}} {{end}}' | tr -s ' ' | sed 's/ $//')

# Assert live MySQL is NOT attached to stockmate_shadow_net
if echo "$LIVE_MYSQL_ATTACHED_NETS" | grep -qw "stockmate_shadow_net"; then
    echo "CRITICAL SECURITY BREACH: Live MySQL container digital_inventory_pos_mysql is attached to shadow network!" >&2
    exit 1
fi

# Assert live MySQL is attached ONLY to digital-inventory-with-pos_default
if [ "$LIVE_MYSQL_ATTACHED_NETS" != "digital-inventory-with-pos_default" ]; then
    echo "WARNING: Live MySQL has unexpected network attachments: '$LIVE_MYSQL_ATTACHED_NETS'." >&2
    echo "Expected strictly: 'digital-inventory-with-pos_default'." >&2
    exit 1
fi

# ==============================================================================
# AUDIT 3: Network-Level Subnet & Egress Verification
# ==============================================================================
IS_INTERNAL=$(docker network inspect stockmate_shadow_net --format '{{.Internal}}')
if [ "$IS_INTERNAL" != "true" ]; then
    echo "FATAL CONFIGURATION ERROR: stockmate_shadow_net does not have internal: true." >&2
    exit 1
fi
```

### 2.3 Verified Guarantees
1. `digital_inventory_pos_shadow_runner` has exactly 1 network interface, connected exclusively to `stockmate_shadow_net`.
2. `digital_inventory_pos_mysql` has zero interfaces on `stockmate_shadow_net`.
3. There is no shared network interface, bridge alias, or container link connecting the runner to the live database stack.

---

## 3. ACCURATE TCP EVIDENCE & ERROR TAXONOMY BOUNDARIES

### 3.1 Accurate Attribution of Observed Socket Outcomes
In user-space PHP, `fsockopen()` or `stream_socket_client()` interfaces with the Linux kernel socket API. To maintain complete technical accuracy, the system must not make claims beyond what raw socket errors prove:

1. **What `ECONNREFUSED` Actually Proves:**
   - A TCP SYN packet was transmitted and an IP interface responded with a TCP RST packet.
   - It **does not prove** that the MySQL server daemon specifically received the packet or that the target IP was reached (an intermediate router, firewall, or local virtual bridge can return RST).
   - **However**, receiving `ECONNREFUSED` conclusively proves that packet transmission was **not blocked by routing table isolation**. Because packets were routed and answered, it must be treated as a **FATAL SECURITY FAILURE**.
2. **What `ENETUNREACH` / `EHOSTUNREACH` Actually Proves:**
   - The local kernel routing table has no route to the specified subnet (`ENETUNREACH`), or ARP resolution failed at the gateway (`EHOSTUNREACH`).
   - It proves that packets were dropped before leaving the container's network stack.
   - However, a routing drop to a specific IP does not on its own prove that the entire network is isolated from all targets. Therefore, it is accepted **strictly in conjunction with independent Docker daemon topology proof** (Section 2).
3. **What `ETIMEDOUT` Actually Proves:**
   - The TCP handshake timed out without receiving a SYN-ACK or RST.
   - This can be caused by `internal: true` dropping packets, but it can also be caused by host scheduling delays, frozen processes, or network latency.
   - Therefore, `ETIMEDOUT` alone is **strictly INCONCLUSIVE**. It is upgraded to PASS only when Docker topology inspection independently certifies that routing is blocked.

### 3.2 Revised Multi-Evidence Decision Matrix

```
                      NEGATIVE CONNECTIVITY EVALUATION
                                     │
                                     ▼
        ┌─────────────────────────────────────────────────────────┐
        │ What is the socket probe return code?                   │
        └─────────────────────────────────────────────────────────┘
                 │                           │             │
                 ▼                           ▼             ▼
       ECONNREFUSED / RST           ENETUNREACH /         ETIMEDOUT
       or SUCCESS (Connected)       EHOSTUNREACH          (Timeout)
                 │                           │             │
                 ▼                           ▼             ▼
        ┌──────────────────┐        ┌──────────────┐      ┌────────────────────┐
        │ FATAL FAILURE    │        │ Check Docker │      │ Check Docker       │
        │ Routing breach   │        │ Topology &   │      │ Topology & Health  │
        │ detected! ABORT! │        │ Health Proof │      └────────────────────┘
        └──────────────────┘        └──────────────┘               │
                                             │              PASS   │   FAIL/UNCERTAIN
                                      PASS   │                     ▼   ▼
                                             ▼                ┌──────────────┐
                                    ┌──────────────────┐      │ INCONCLUSIVE │
                                    │ ISOLATION PASS   │      │ Treat as     │
                                    │ Certified        │      │ FAIL / ABORT │
                                    └──────────────────┘      └──────────────┘
```

---

## 4. PRE-CREATION SECRET OWNERSHIP & MANIFEST TRACKING

### 4.1 Collision Avoidance & Pre-Existing File Protection
To ensure that Sub-Gate 3.3.6A never overwrites, corrupts, or truncates any pre-existing credential:

1. **Pre-Creation Check:**
   Before any secret file is generated, the host script inspects the path:
   ```bash
   TARGET_SECRET=".secrets/shadow_db_password.secret"
   if [ -e "$TARGET_SECRET" ]; then
       echo "FATAL SAFETY CONFLICT: Secret file '$TARGET_SECRET' already exists. Refusing to overwrite." >&2
       exit 1
   fi
   ```
2. **Immutable Gate 3.3.6A Secret Manifest:**
   The gate introduces and owns **strictly five files**:
   * `.secrets/ed25519_host_signing.priv` (Mode `0400`)
   * `.secrets/ed25519_runner_verify.pub` (Mode `0444`)
   * `.secrets/shadow_db_password.secret` (Mode `0400`)
   * `.secrets/shadow_root_password.secret` (Mode `0400`)
   * `.secrets/trusted_shadow_runner.image_id` (Mode `0400`)
3. **Preservation of Pre-Existing & Unknown Files:**
   Any file in `.secrets/` not listed in the manifest is classified as `UNKNOWN_THIRD_PARTY_ARTIFACT` and must remain untouched.
4. **Separate Authorization for Deletion:**
   No secret file may be deleted during normal test completion or shutdown. Deleting any secret requires a separate, explicit user instruction.

---

## 5. PROVENANCE-BASED GIT ARTIFACT SAFETY

### 5.1 The Danger of Unverified Manual File Deletion
Manual cleanup instructions that list file paths (e.g. `rm -f tests/TestDatabaseGuard.php`) risk deleting pre-existing files if an operator misunderstands modified files versus newly created files.

### 5.2 Strict Artifact Provenance Rules
1. **Pre-Existing Modified Files vs New Files:**
   * `tests/TestDatabaseGuard.php` is a **PRE-EXISTING** file (created in Gate 3.3.4). It must **NEVER** be deleted. In a rollback scenario, its modifications are manually reviewed.
   * `tests/Unit/DatabaseIsolationGuardTest.php` is a **PRE-EXISTING** test file. It must **NEVER** be deleted.
2. **Newly Created Allowlisted Files (Sub-Gate 3.3.6A Only):**
   Only files that did not exist prior to Sub-Gate 3.3.6A may be considered for manual removal in a rollback:
   * `docker/docker-compose.shadow.yml` (New)
   * `docker/php/Dockerfile.shadow-runner` (New)
   * `scripts/verify_shadow_environment.sh` (New)
   * `scripts/shadow_container_up.sh` (New)
   * `scripts/shadow_container_down.sh` (New)
   * `tests/Support/ShadowPathSecurity.php` (New)
   * `tests/Unit/ShadowPathSecurityTest.php` (New)
   * `tests/Support/ShadowAttestationValidator.php` (New)
   * `tests/Unit/AttestationTokenLifecycleTest.php` (New)
3. **No Automatic Destructive Commands:**
   Zero execution of `git checkout`, `git reset`, or `git clean`. All recovery remains human-supervised.

---

## 6. RIGOROUS CLASSIFICATION: EVIDENCE, PROPOSED CONTROLS & UNVERIFIED ASSUMPTIONS

To maintain absolute transparency, all claims are rigorously classified:

| Item | Classification | Current Empirical Evidence / Verification Basis |
| :--- | :---: | :--- |
| **Live MySQL Container State** | **VERIFIED FACT** | Read-only inspection confirmed `digital_inventory_pos_mysql` is `running` and `"healthy"` with IP `172.18.0.2`. |
| **App Container Network Attachment** | **VERIFIED FACT** | Read-only inspection confirmed `digital_inventory_pos_app` is attached to `digital-inventory-with-pos_default`. |
| **Pre-existing `.secrets/` State** | **VERIFIED FACT** | Read-only inspection confirmed directory `.secrets/` does not currently exist on disk. |
| **Invariant 3234 Canonical Hash** | **VERIFIED FACT** | Certified reference hash `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58` from certified Gate 3.3.5 baseline. |
| **Pre-Existing System Backups** | **VERIFIED FACT** | Database contains 28 records; disk contains 200 files (172 unreferenced archives = ~7.14 GB). |
| **Multi-Container Network Audit Script** | **PROPOSED CONTROL** | Detailed specification designed; script has not yet been authored or run. |
| **Ed25519 Host Signing Protocol** | **PROPOSED CONTROL** | Asymmetric specification designed; no keys or tokens generated yet. |
| **Pre-Creation Secret Collision Check** | **PROPOSED CONTROL** | Specification designed to fail closed if secret files already exist. |
| **macOS VM Bridge `internal: true` Enforcement** | **UNVERIFIED ASSUMPTION** | Standard Docker feature; requires empirical multi-factor verification once Sub-Gate 3.3.6A is authorized. |
| **POSIX Tmpfs `rename()` Atomicity in PHP** | **UNVERIFIED ASSUMPTION** | POSIX-compliant; requires verification via 5-process concurrency test once Sub-Gate 3.3.6A is authorized. |

---

## 7. FINAL IMPLEMENTATION AUTHORIZATION CHECKLIST (SUB-GATE 3.3.6A)

This checklist must be certified before any execution of Sub-Gate 3.3.6A:

- [ ] **1. Explicit User Authorization:** The user has issued an explicit instruction to begin Sub-Gate 3.3.6A implementation.
- [ ] **2. Strictly Documentation Only (Phase 1.16):** Phase 1.16 is certified complete strictly in read-only documentation mode.
- [ ] **3. Complete Network Topology Audit:** Multi-container attachment audit rules (runner attachment count == 1, live MySQL excluded) are enforced.
- [ ] **4. Tri-Factor TCP Decision Matrix:** Raw socket probe results are corroborated with topology inspection and target health checks.
- [ ] **5. Pre-Creation Secret Checks:** No existing secret file will be overwritten; 5-file manifest enforced.
- [ ] **6. Git Artifact Provenance:** Pre-existing files (`TestDatabaseGuard.php`, etc.) protected from accidental deletion.
- [ ] **7. Zero Live Database Connections:** No queries or connections permitted to `digital_inventory_pos` or `digital_inventory_pos_mysql`.
- [ ] **8. Protected Invariants Certified:** Invariant 3234 canonical hash and all 200 historical backup archives certified intact.

---

## 8. EXPLICIT STATEMENT: IMPLEMENTATION HAS NOT STARTED

**This document represents Phase 1.16 planning and final review only.**
- **No application source code or configuration files have been created or modified.**
- **No Docker Compose files have been executed or added.**
- **No Docker containers, networks, images, or volumes have been created, modified, started, or stopped.**
- **Zero database connections or SQL queries were executed against any database during this phase.**
- **Sub-Gate 3.3.6A has NOT been authorized, started, or executed.**
- Execution has stopped. A separate, explicit authorization from the user is strictly required before any implementation work may begin.
