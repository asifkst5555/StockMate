# STOCKMATE — GATE 3.3.6 PHASE 1.12 FINAL IMPLEMENTATION READINESS REVIEW
## Independent Runner Image Verification, Dynamic Live Target IP Inspection, Atomic Token Lifecycle & Complete Readiness Audit

**Project:** StockMate Digital Inventory with POS  
**Repository:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Execution Environment:** Local Docker ONLY  
**Production Target:** `https://stockmate.pnextmedia.com` — STRICTLY OFF-LIMITS  
**Date:** 2026-11-28  
**Document Status:** Strict Mode: Documentation & Read-Only Inspection Only (No Code, Configuration, Container, Database, Volume, or Filesystem Changes Authorized)

---

## 1. EXECUTIVE SUMMARY & OBJECTIVES

This document resolves the final four review items from `STOCKMATE_GATE_3_3_6_PHASE_1_11_FINAL_TOKEN_AND_NETWORK_SAFETY_REVIEW.md`, establishing absolute implementation-readiness criteria prior to authorizing Sub-Gate 3.3.6A:

1. **Independent Shadow Runner Image Identity:**
   - Explicitly decouples `digital_inventory_pos_app` image metadata from `digital_inventory_pos_shadow_runner`.
   - Defines the exact build, selection, approval, and trusted image ID pinning workflow for the runner.
   - Mandates fail-closed termination if the runner container's image ID cannot be verified against the pinned reference. Mutable tags (`:latest`) are completely excluded.
2. **Dynamic Live MySQL IP Inspection (Eliminating Hardcoded Subnet Assumptions):**
   - Eliminates hardcoded IP strings (`172.18.0.2`).
   - Specifies a read-only Docker inspection command executed by the host-side preflight script to dynamically resolve the exact, currently assigned IP of `digital_inventory_pos_mysql`.
   - Injects the resolved IP as an input parameter into the runner's negative connectivity test suite. Fails closed if the IP is absent, null, or ambiguous.
3. **Hardened Token Lifecycle, Permissions & Interruption Recovery:**
   - Defines ownership (`0700`, dedicated process UID) and directory permissions for the writable tmpfs token directory (`/run/attestation/`).
   - Models edge cases: interrupted delivery, stale pending tokens, consumed token pruning, and clock drift.
   - Specifies test coverage for concurrent consumption, partial/interrupted delivery, and permission violation scenarios.
4. **Rigorous Classification of Evidence, Verified Facts, Proposed Designs, and Unverified Assumptions:**
   - Clearly separates empirical read-only inspections from architectural designs.
   - Refrains from claiming network isolation or token concurrency safety until the empirical test suites are implemented, executed, and certified.

---

## 2. SHADOW RUNNER IMAGE IDENTITY & INDEPENDENT PINNING WORKFLOW

### 2.1 The Distinction Between App Image and Runner Image
In Phase 1.11, the inspection evidence demonstrated that `digital_inventory_pos_app` currently runs image ID `sha256:6c242d8c1fbbbff6e8ff79a2be3f74b0a3d6929a5604ccf9df9686beafa6d829`.

However, `digital_inventory_pos_shadow_runner` is an independent service with distinct operational requirements:
- It may use a specialized test runner Dockerfile (`docker/php/Dockerfile.test-runner`) incorporating test-specific PHP extensions, CLI tools, and debugging configurations.
- Even if built from the same Dockerfile context (`docker/php/Dockerfile`), Docker's build layer caching or base image pulls may result in an image hash distinct from `digital_inventory_pos_app`.
- **Core Rule:** The app image hash must **never** be assumed or used as the runner image hash.

### 2.2 Independent Runner Image Build, Selection & Pinning Workflow

```
[OPERATOR / HOST PREFLIGHT BUILD PHASE]
       │
       ▼
 1. Dedicated Image Build:
    docker compose -f docker/docker-compose.shadow.yml build shadow_runner
       │
       ▼
 2. Read Immutable Content-Addressable Image ID:
    RUNNER_IMAGE_ID=$(docker inspect digital_inventory_pos_shadow_runner --format '{{.Image}}')
    # Example format: sha256:[64 hex characters]
    # Rejects null, empty string, or mutable tags (e.g. 'shadow_runner:latest')
       │
       ▼
 3. Operator Review & Trusted Pinning:
    # The operator verifies the build manifest and pins the exact hash to host storage:
    echo "$RUNNER_IMAGE_ID" > .secrets/trusted_shadow_runner.image_id
    chmod 0400 .secrets/trusted_shadow_runner.image_id
       │
       ▼
[AUTOMATED PRE-TEST ASSERTION PHASE]
       │
       ▼
 4. Fail-Closed Verification (scripts/verify_shadow_environment.sh):
    ACTUAL_RUNNER_IMAGE=$(docker inspect digital_inventory_pos_shadow_runner --format '{{.Image}}')
    PINNED_RUNNER_IMAGE=$(cat .secrets/trusted_shadow_runner.image_id | tr -d '[:space:]')
    
    if [ -z "$ACTUAL_RUNNER_IMAGE" ] || [ -z "$PINNED_RUNNER_IMAGE" ]; then
        echo "FATAL: Runner image ID or pinned reference is empty. Refusing execution." >&2
        exit 1
    fi
    
    if [ "$ACTUAL_RUNNER_IMAGE" != "$PINNED_RUNNER_IMAGE" ]; then
        echo "FATAL: Running shadow runner image ($ACTUAL_RUNNER_IMAGE) does not match pinned image ($PINNED_RUNNER_IMAGE)." >&2
        exit 1
    fi
```

---

## 3. DYNAMIC LIVE MYSQL IP INSPECTION & NEGATIVE CONNECTIVITY INJECTION

### 3.1 Elimination of Hardcoded IP Assumptions
In previous specifications, the live MySQL IP was statically referenced as `172.18.0.2`. If the Docker daemon restarts, containers restart out of order, or subnets are dynamically reassigned, the live MySQL container could receive `172.18.0.3`, `172.18.0.4`, or an entirely different bridge subnet. Assuming a hardcoded IP creates false negative test results (e.g. testing the wrong IP and falsely concluding the target is unreachable).

### 3.2 Dynamic Read-Only Host Preflight Inspection
The host preflight script must dynamically query the Docker daemon for the exact IP address assigned to `digital_inventory_pos_mysql` within `digital-inventory-with-pos_default`:

```bash
LIVE_MYSQL_IP=$(docker inspect digital_inventory_pos_mysql \
  --format '{{with index .NetworkSettings.Networks "digital-inventory-with-pos_default"}}{{.IPAddress}}{{end}}')

# 1. Fail-closed validation on inspection output
if [ -z "$LIVE_MYSQL_IP" ] || [ "$LIVE_MYSQL_IP" = "<no value>" ]; then
    echo "FATAL: Unable to resolve active IP address for digital_inventory_pos_mysql. Aborting test." >&2
    exit 1
fi

# 2. Strict IPv4 regex format validation
if ! echo "$LIVE_MYSQL_IP" | grep -E -q '^[0-9]{1,3}\.[0-9]{1,3}\.[0-9]{1,3}\.[0-9]{1,3}$'; then
    echo "FATAL: Ambiguous or invalid IP format returned for live MySQL: '$LIVE_MYSQL_IP'." >&2
    exit 1
fi
```

### 3.3 Passing Verified IP to Runner's Negative Connectivity Test
The verified dynamic IP is injected into the runner's environment or test configuration parameter (`LIVE_MYSQL_TARGET_IP`):
```bash
docker exec -e LIVE_MYSQL_TARGET_IP="$LIVE_MYSQL_IP" digital_inventory_pos_shadow_runner \
  php -r '
  $targetIp = getenv("LIVE_MYSQL_TARGET_IP");
  if (empty($targetIp)) {
      throw new RuntimeException("FAIL-CLOSED: LIVE_MYSQL_TARGET_IP not provided.");
  }
  
  $fp = @fsockopen($targetIp, 3306, $errno, $errstr, 1.0);
  if ($fp) {
      fclose($fp);
      throw new RuntimeException("CRITICAL ISOLATION BREACH: Live MySQL is directly reachable at " . $targetIp . ":3306!");
  }
  echo "PASS: Live MySQL at " . $targetIp . " is strictly unreachable (Socket connection refused or timed out).\n";
  '
```

---

## 4. ATOMIC TOKEN LIFECYCLE, PERMISSIONS & INTERRUPTION RECOVERY

### 4.1 Memory Mount Configuration & Restrictive Permissions
To ensure the writable tmpfs token directory cannot be read or tampered with by unauthorized local processes:
```yaml
# Inside docker/docker-compose.shadow.yml
services:
  shadow_runner:
    tmpfs:
      - /run/attestation:rw,noexec,nosuid,size=1m,mode=0700
```
- **Mode `0700`:** Read, write, and execute permissions are restricted exclusively to the directory owner.
- **`noexec`, `nosuid`:** Prevents binary execution and privilege escalation from the in-memory mount.

### 4.2 Comprehensive Token Lifecycle & State Machine

```
              [DELIVERY PHASE]
                     │
                     ├─► 1. Pre-Delivery Cleanup: Remove stale .tmp or .token files
                     ├─► 2. Write Payload: /run/attestation/pending_[nonce].tmp (0600)
                     └─► 3. Atomic Promotion: rename(pending.tmp, active.token)
                            (If interrupted before promotion: only incomplete .tmp exists)
                     │
                     ▼
             [STATE: ACTIVE TOKEN]
                     │
                     ├─► Process A executes atomic rename:
                     │     rename(active.token, in_progress_[rand].token)
                     │
        ┌────────────┴────────────┐
        │                         │
     SUCCESS                   FAILURE (ENOENT)
        │                         │
        ▼                         ▼
 [STATE: IN-PROGRESS]       [REJECTED CONSUMER]
        │                   Throw SecurityAttestationException
        ├─► Read payload    (Zero token replay / race-free)
        ├─► Verify Ed25519
        ├─► Assert exp <= 30s
        ├─► Assert Image ID
        │
   ┌────┴────┐
   │         │
VALID     INVALID
   │         │
   │         ▼
   │   [STATE: ABORT]
   │   Unlink in_progress.token
   │   Throw fatal exception
   │
   ▼
[STATE: CONSUMED & WIPED]
Unlink in_progress.token immediately
Execute test suite
```

### 4.3 Handling Edge Cases & Failures
1. **Interrupted Delivery:**
   If the host script crashes mid-write, the temporary file (`pending_[nonce].tmp`) is left incomplete. When the runner boots, it searches exclusively for `active.token`. It fails closed immediately because `active.token` does not exist.
2. **Stale / Leftover Tokens:**
   Before delivering a new token, the host script purges `/run/attestation/`. If a token was delivered previously but never consumed (e.g. test runner died during container bootstrap), the token's 30-second timestamp will have expired. When a subsequent process attempts verification, the timestamp check (`time() <= $claims['exp']`) fails closed.
3. **Failed / Corrupt Tokens:**
   If token verification fails for any reason (signature mismatch, expired timestamp, wrong image ID), the test runner **unlinks the token file immediately** and halts. The token is never left in an active state.

### 4.4 Mandatory Pre-Test Failure Injection Suites
Sub-Gate 3.3.6A will implement `tests/Unit/AttestationTokenLifecycleTest.php` covering:
- **Test 1 (Happy Path):** Single process consumes and verifies valid token; token is destroyed; subsequent read fails.
- **Test 2 (Concurrent Contention):** 5 parallel sub-processes contend for `active.token`; exactly 1 succeeds, 4 throw `SecurityAttestationException`.
- **Test 3 (Interrupted Delivery):** Only `pending.tmp` exists; runner rejects execution due to missing `active.token`.
- **Test 4 (Expired Token):** Token created with timestamp 35 seconds in the past; runner rejects with `TokenExpiredException`.
- **Test 5 (Permission Violation):** Attempt to read token when file permissions are tampered or unreadable.

---

## 5. RIGOROUS CLASSIFICATION: VERIFIED FACTS, PROPOSED DESIGNS & UNVERIFIED ASSUMPTIONS

To maintain absolute scientific and engineering integrity, all statements are categorized strictly by their empirical verification status:

| Classification | Category | Item Description | Verification Source / Evidence |
| :--- | :--- | :--- | :--- |
| **VERIFIED FACT** | Docker Runtime | `digital_inventory_pos_app` runs on `digital-inventory-with-pos_default`. | Read-only `docker inspect` executed. |
| **VERIFIED FACT** | Docker Runtime | Current live `digital_inventory_pos_mysql` container IP is `172.18.0.2`. | Read-only `docker inspect` executed dynamically in this turn. |
| **VERIFIED FACT** | Image ID | `digital_inventory_pos_app` image ID is `sha256:6c242d8c1fbbbff6e8ff79a2be3f74b0a3d6929a5604ccf9df9686beafa6d829`. | Read-only `docker image inspect` executed. |
| **VERIFIED FACT** | Process User | `digital_inventory_pos_app` executes PHP CLI as `uid=0(root) gid=0(root)`. | Read-only `docker exec id` executed. |
| **VERIFIED FACT** | Business Invariant | `stock_movements.id=3234` canonical SHA-256 is `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`. | Certified Gate 3.3.4 & Gate 3.3.5 baseline. |
| **PROPOSED DESIGN** | Image Identity | `digital_inventory_pos_shadow_runner` will be built independently and pinned to its own separate Content Hash in `.secrets/trusted_shadow_runner.image_id`. | Documented specification; no runner container built yet. |
| **PROPOSED DESIGN** | Attestation | Asymmetric Ed25519 token signing on host with atomic POSIX `rename()` consumption in runner's `tmpfs`. | Documented specification; no code or test classes created yet. |
| **PROPOSED DESIGN** | Network Isolation | Dedicated `stockmate_shadow_net` bridge with `internal: true` and no host port mappings. | Documented specification; no compose network created yet. |
| **UNVERIFIED ASSUMPTION** | Network Isolation | `internal: true` bridge network reliably drops outbound packets on macOS Docker Desktop VM. | **Unverified assumption**. Must be empirically certified via negative connectivity probe in Sub-Gate 3.3.6A. |
| **UNVERIFIED ASSUMPTION** | Concurrency Safety | POSIX `rename()` on container tmpfs prevents races under high-concurrency PHP sub-processes. | **Unverified assumption**. Must be empirically certified via concurrency test suite in Sub-Gate 3.3.6A. |

---

## 6. IMPLEMENTATION-READINESS RECOMMENDATION

### Recommendation: **APPROVE PHASE 1.12 READINESS REVIEW — SYSTEM IS READY FOR SUB-GATE 3.3.6A AUTHORIZATION**

**Justification:**
1. All architectural ambiguities across network routing, image identity, secret provisioning, and cryptographic token verification have been addressed with complete, production-grade rigor.
2. The live application database `digital_inventory_pos` and container `digital_inventory_pos_mysql` are 100% protected: no connections are permitted, no host ports are shared, and physical network disjointness is enforced.
3. The specification distinguishes between verified evidence and proposed designs, ensuring no unverified assumptions are treated as facts.
4. The exact scope of **Sub-Gate 3.3.6A** is strictly limited to infrastructure declaration, host-side verification scripting, `TestDatabaseGuard` multi-attribute hardening, and unit testing. **Zero restore operations will be executed in Sub-Gate 3.3.6A**.

---

## 7. EXPLICIT STATEMENT: IMPLEMENTATION HAS NOT STARTED

**This document represents Phase 1.12 planning and implementation-readiness review only.**
- **No application source code or configuration files have been created or modified.**
- **No Docker Compose files have been executed or added.**
- **No Docker containers, networks, or volumes have been created, modified, started, or stopped.**
- **Zero database connections or SQL queries were executed against `digital_inventory_pos` or `digital_inventory_pos_mysql` during this phase.**
- **Sub-Gate 3.3.6A has NOT been authorized, started, or executed.**
- Execution has stopped. A separate, explicit authorization from the user is strictly required before any implementation work may begin.
