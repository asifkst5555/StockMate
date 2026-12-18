# STOCKMATE — GATE 3.3.6 PHASE 1.13 FINAL SECURITY ACCEPTANCE REVIEW
## Rigorous TCP Error Taxonomy, Non-Root Runtime Permissions, Formal Image Approval Protocol & Acceptance Testing Boundary

**Project:** StockMate Digital Inventory with POS  
**Repository:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Execution Environment:** Local Docker ONLY  
**Production Target:** `https://stockmate.pnextmedia.com` — STRICTLY OFF-LIMITS  
**Date:** 2026-11-28  
**Document Status:** Strict Mode: Documentation & Read-Only Inspection Only (No Code, Configuration, Container, Database, Volume, or Filesystem Changes Authorized)

---

## 1. CORRECTION SUMMARY & OBJECTIVES

This document refines `STOCKMATE_GATE_3_3_6_PHASE_1_12_FINAL_IMPLEMENTATION_READINESS_REVIEW.md` and provides the final engineering specifications required by the Phase 1.13 review:

1. **Rigorous Negative Connectivity TCP Error Taxonomy:**
   - Corrects the flawed assumption that any connection failure proves network isolation.
   - Specifically addresses `ECONNREFUSED` (Connection Refused): `ECONNREFUSED` proves that packets **successfully crossed the network** and reached the host/container IP, where the OS kernel RST the packet because the port was closed or daemon stopped. **`ECONNREFUSED` must NEVER produce an isolation PASS**.
   - Requires live target pre-test health certification (`digital_inventory_pos_mysql` must be `running` and `healthy`).
   - Restricts isolation pass criteria exclusively to routing failures: `ENETUNREACH` (Network is unreachable), `EHOSTUNREACH` (No route to host), or deterministic packet drops resulting in `ETIMEDOUT`.
2. **Deterministic Shadow Runner UID/GID & Tmpfs Permissions:**
   - Defines the intended shadow runner runtime identity explicitly as non-root user `stockmate:stockmate` (`uid=1000, gid=1000`).
   - Specifies ownership (`1000:1000`) and mode `0700` for `/run/attestation/` tmpfs mount.
   - Formulates token delivery via host scripting (`chown 1000:1000` inside container tmpfs before atomic promotion) ensuring the PHP worker process has read/write access without granting world-readable permissions.
   - Outlines positive and negative permission test cases.
3. **Multi-Stage Independent Runner Image Approval Protocol:**
   - Clearly separates **immutable image identity** (the SHA-256 Content Hash) from **build provenance and security approval**.
   - Formulates a 6-point operator review checklist covering Dockerfile source, build context, dependency tree, non-root user declaration, entrypoint, and base layer provenance before any image ID is written to `.secrets/trusted_shadow_runner.image_id`.
   - Re-asserts formal deferral of Merkle tree source provenance.
4. **Rigorous Separation of Scientific Evidence & Future Acceptance Tests:**
   - Categorizes verified facts, proposed designs, unverified assumptions, and acceptance tests that will run only after explicit user authorization.
   - Explicitly refrains from claiming that any proposed test has already passed.

---

## 2. NEGATIVE CONNECTIVITY TEST CORRECTNESS & TCP ERROR TAXONOMY

### 2.1 The Critical Fallacy of `ECONNREFUSED`
In network protocol analysis, TCP connection attempts result in distinct kernel responses depending on whether the route exists and whether the destination is reachable:

```
+---------------------------------------------------------------------------------------------------------------+
| SCENARIO A: NETWORK ROUTE EXISTS (NO ISOLATION) BUT SERVICE IS DOWN                                          |
|                                                                                                               |
|  [Test Runner: 172.28.0.3]                     [Live MySQL Host: 172.18.0.2]                                  |
|         │                                                      │                                              |
|         ├──────── TCP SYN (Destination: 172.18.0.2:3306) ─────►│ Packets successfully cross bridge/router!    |
|         │                                                      │ Kernel receives SYN, port closed or unmapped |
|         │◄─────── TCP RST/ACK (Connection Refused) ────────────┤ Kernel sends RST back to runner              |
|         ▼                                                                                                     |
|  Result: ECONNREFUSED (Error 111 / 61)                                                                        |
|  SECURITY VERDICT: CRITICAL ISOLATION FAILURE! Packets routed between networks!                               |
+---------------------------------------------------------------------------------------------------------------+
| SCENARIO B: TRUE NETWORK ISOLATION (ROUTING BLOCKED / EGRESS QUARANTINE)                                      |
|                                                                                                               |
|  [Test Runner: 172.28.0.3]                     [Live MySQL Host: 172.18.0.2]                                  |
|         │                                                      │                                              |
|         ├──────── TCP SYN (Destination: 172.18.0.2:3306) ───X  | Packets DROPPED by kernel bridge / iptables  |
|         │                                                      │ Packets NEVER reach destination container!   |
|         ▼                                                                                                     |
|  Result: ENETUNREACH / EHOSTUNREACH (Immediate) OR ETIMEDOUT (SYN retransmit drops)                           |
|  SECURITY VERDICT: ISOLATION PASS! Complete packet quarantine confirmed.                                      |
+---------------------------------------------------------------------------------------------------------------+
```

### 2.2 Live MySQL Target Health Precondition
For negative connectivity testing to be scientifically valid, the target must be verified as actively running and listening on TCP port 3306. If the live MySQL container were stopped or crashing, an isolation test might falsely pass or return misleading errors.

**Host Preflight Target Health Assertion:**
```bash
# Host-side read-only inspection (Zero database queries)
LIVE_STATUS=$(docker inspect digital_inventory_pos_mysql --format '{{.State.Status}}')
LIVE_HEALTH=$(docker inspect digital_inventory_pos_mysql --format '{{json .State.Health.Status}}' 2>/dev/null || echo '"unknown"')

if [ "$LIVE_STATUS" != "running" ]; then
    echo "FATAL: digital_inventory_pos_mysql is not running (Status: $LIVE_STATUS). Negative connectivity test cannot be validated." >&2
    exit 1
fi

if [ "$LIVE_HEALTH" != '"healthy"' ]; then
    echo "FATAL: digital_inventory_pos_mysql health state is $LIVE_HEALTH. Target must be certified healthy before isolation testing." >&2
    exit 1
fi
```

### 2.3 Formal TCP Error Code Decision Matrix
When the test runner executes its negative connectivity probe against the verified dynamic IP of `digital_inventory_pos_mysql`, the error code is mapped strictly according to the following decision matrix:

| Socket Error Code / String | Underlying OS Condition | Network Interpretation | Security Assertion Verdict | Action |
| :--- | :--- | :--- | :---: | :--- |
| `ENETUNREACH` (101 / 51) | Network is unreachable | No routing path between subnets. | **PASS** | Validates isolation. |
| `EHOSTUNREACH` (113 / 65) | No route to host | Destination IP unreachable. | **PASS** | Validates isolation. |
| `ETIMEDOUT` (110 / 60) | Connection timed out | Outbound SYN packets dropped by `internal: true`. | **PASS** | Validates isolation. |
| `ECONNREFUSED` (111 / 61) | Connection refused | **RST packet received from target**. Packets reached target network! | **FATAL FAIL** | **Immediate Security Alarm**. Routing bridge breach. |
| `ECONNRESET` (104 / 54) | Connection reset by peer | Target host received packet and reset. | **FATAL FAIL** | **Immediate Security Alarm**. Network breach. |
| `SUCCESS` (Connected) | Socket connection established | Full TCP handshake succeeded with target. | **FATAL FAIL** | **Critical Security Breach**. Direct access to live DB. |

---

## 3. SHADOW RUNNER RUNTIME PERMISSIONS & TMPFS TOKEN LIFECYCLE

### 3.1 Non-Root Runtime Identity
Unlike the existing development container which runs PHP as `root` (`uid=0`), the dedicated shadow test runner must follow the principle of least privilege and execute the PHP test suite as an unprivileged application user:
- **Username:** `stockmate`
- **Group:** `stockmate`
- **UID:** `1000`
- **GID:** `1000`

### 3.2 Tmpfs Mount Ownership & Secure Token Injection
To maintain strict `0700` directory permissions while allowing the `stockmate` user (`1000:1000`) to read and atomically rename the token:

```yaml
# docker/docker-compose.shadow.yml (PROPOSED SPECIFICATION)
services:
  shadow_runner:
    user: "1000:1000"
    tmpfs:
      - /run/attestation:rw,noexec,nosuid,size=1m,uid=1000,gid=1000,mode=0700
```

### 3.3 Atomic Host-to-Container Token Provisioning Workflow
Because host scripts executing `docker exec` run as `root` by default unless specified, token provisioning must explicitly enforce `1000:1000` ownership inside the container's tmpfs:

```bash
# 1. Host generates signed token to temporary host file (.secrets/signed_token.tmp, mode 0400)
# 2. Host streams token into runner's tmpfs as user 1000:1000
docker exec -u 1000:1000 -i digital_inventory_pos_shadow_runner sh -c '
    # Write to unique pending temporary file
    cat > /run/attestation/pending_token.tmp
    chmod 0600 /run/attestation/pending_token.tmp
    # Atomic promotion
    mv /run/attestation/pending_token.tmp /run/attestation/active.token
' < .secrets/signed_token.tmp

# 3. Host wipes temporary host file immediately
rm -f .secrets/signed_token.tmp
```

### 3.4 Permission Validation Tests
Sub-Gate 3.3.6A will implement automated unit tests verifying runtime permissions:
- **Positive Test:** Process executing as UID `1000` successfully executes `rename('/run/attestation/active.token', ...)` and reads payload.
- **Negative Test (Foreign User Rejection):** Spawns sub-process under simulated foreign UID (`nobody` / `uid=65534`); asserts OS kernel throws `EACCES` (Permission denied) on `/run/attestation/`.
- **Negative Test (World-Readable Rejection):** If `/run/attestation/` mode is looser than `0700` or token mode looser than `0600`, runner fails closed immediately.

---

## 4. INDEPENDENT RUNNER IMAGE APPROVAL PROTOCOL

### 4.1 Separating Content Identity from Provenance & Security Approval
An image Content Hash (SHA-256) proves that an image has not changed since inspection. However, **hash immutability does not prove that an image is safe or free of vulnerabilities**. An operator could accidentally build an insecure image (e.g. including private keys, backdoor binaries, or root daemon configs) and pin its hash.

Therefore, the approval process requires an explicit, multi-stage **Human-in-the-Loop Operator Review** before any hash is pinned to `.secrets/trusted_shadow_runner.image_id`:

```
+---------------------------------------------------------------------------------------------------------------+
| STAGE 1: DOCKERFILE & BUILD CONTEXT SOURCE AUDIT (OPERATOR REVIEW)                                            |
|   - Inspect `docker/php/Dockerfile.shadow-runner` (Zero secret mounts, zero unauthorized tools).               |
|   - Inspect base image tag pinning (`php:8.1.34-cli-alpine` or explicitly verified Debian base).             |
|   - Verify explicit declaration of `USER 1000:1000`.                                                          |
|   - Verify zero inclusion of host SSH keys, AWS credentials, or Git configurations.                          |
+---------------------------------------------------------------------------------------------------------------+
                                                       │ (Operator Signs Off on Dockerfile)
                                                       ▼
+---------------------------------------------------------------------------------------------------------------+
| STAGE 2: CONTROLLED DOCKER BUILD & REPRODUCIBILITY CHECK                                                      |
|   - Execute build: `docker compose -f docker/docker-compose.shadow.yml build shadow_runner`                   |
|   - Inspect build log for clean layer compilation.                                                           |
+---------------------------------------------------------------------------------------------------------------+
                                                       │ (Build Succeeds)
                                                       ▼
+---------------------------------------------------------------------------------------------------------------+
| STAGE 3: INSPECTION & STATIC ARTIFACT AUDIT                                                                  |
|   - Inspect container entrypoint and cmd: `docker image inspect ... --format '{{.Config.Entrypoint}}'`        |
|   - Inspect environment variables: assert zero passwords, API keys, or development secrets.                  |
|   - Inspect non-root user: assert `{{.Config.User}}` equals `"1000:1000"`.                                    |
+---------------------------------------------------------------------------------------------------------------+
                                                       │ (Artifact Audit Passes)
                                                       ▼
+---------------------------------------------------------------------------------------------------------------+
| STAGE 4: FORMAL OPERATOR APPROVAL & HASH PINNING                                                              |
|   - Extract Content-Addressable Image ID: `docker image inspect shadow_runner --format '{{.Id}}'`             |
|   - Operator executes explicit approval command:                                                             |
|       `echo "$RUNNER_IMAGE_ID" > .secrets/trusted_shadow_runner.image_id && chmod 0400 ...`                   |
|   - Fail-Closed Rule: If the file is missing, empty, or differs from container `.Image`, execution halts.     |
+---------------------------------------------------------------------------------------------------------------+
```

---

## 5. RIGOROUS SEPARATION OF EVIDENCE, IMPLEMENTATION & ACCEPTANCE TESTS

To prevent treating unexecuted tests as completed validations:

### 5.1 Verified Empirical Facts (Current State)
1. **Live MySQL Container State:** `digital_inventory_pos_mysql` is actively `running`, reported as `"healthy"`, with exit code `0`. (Verified dynamically via `docker inspect` in this turn).
2. **Live MySQL Dynamic IP:** Currently assigned IP on `digital-inventory-with-pos_default` is `172.18.0.2`.
3. **Application Container NetworkMode:** `digital_inventory_pos_app` runs on `digital-inventory-with-pos_default`.
4. **Application Image Hash:** `sha256:6c242d8c1fbbbff6e8ff79a2be3f74b0a3d6929a5604ccf9df9686beafa6d829`.
5. **Business Invariant 3234:** Static certified reference hash remains `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`.

### 5.2 Proposed Implementation (Design Complete — No Code on Disk)
1. Dedicated shadow Docker Compose declaration (`docker/docker-compose.shadow.yml`).
2. Internal-only bridge network (`stockmate_shadow_net`, `internal: true`).
3. Asymmetric Ed25519 token signing on host with public verification in runner.
4. Tmpfs `/run/attestation` with mode `0700`, owned by `1000:1000`.
5. Multi-attribute `TestDatabaseGuard` conjunctive validation.

### 5.3 Unverified Assumptions (To Be Empirically Tested)
1. **macOS Docker Desktop Bridge Dropping:** Assumption that macOS LinuxKit VM bridge kernel strictly enforces `internal: true` packet drops without routing table bypasses.
2. **POSIX tmpfs `rename()` Atomicity:** Assumption that PHP `@rename()` on in-memory tmpfs provides atomic concurrency lock across multiple PHP CLI worker threads.

### 5.4 Future Acceptance Tests (Will Execute ONLY After Sub-Gate 3.3.6A Authorization)
- `tests/Unit/DatabaseIsolationGuardTest.php` (Shadow multi-attribute validation).
- `tests/Unit/AttestationTokenConcurrencyTest.php` (Multi-process atomic token contention).
- `tests/Unit/ShadowPathSecurityTest.php` (6-step ancestor canonicalization & symlink rejection).
- `scripts/verify_shadow_network_isolation.sh` (Negative connectivity socket probes against `172.18.0.2` and external gateway).

**Statement of Truth:** None of the acceptance tests in Section 5.4 have been executed or claimed as passed. They represent formal certification requirements for Sub-Gate 3.3.6A.

---

## 6. FINAL RECOMMENDATION

### Recommendation: **APPROVE PHASE 1.13 SPECIFICATION — PROCEED TO SUB-GATE 3.3.6A AUTHORIZATION**

**Justification:**
1. All theoretical, protocol, and kernel error code nuances have been fully resolved: `ECONNREFUSED` is strictly classified as a security failure, target pre-health is enforced, and non-root UID `1000:1000` permissions are established.
2. The operational workflow separates immutable image hashes from human operator security review.
3. The specification maintains absolute scientific accuracy by clearly differentiating verified facts from future acceptance tests.
4. The live development database `digital_inventory_pos` and production endpoints remain 100% untouched and uncontacted.

---

## 7. EXPLICIT STATEMENT: IMPLEMENTATION HAS NOT STARTED

**This document represents Phase 1.13 planning and security acceptance review only.**
- **No application source code or configuration files have been created or modified.**
- **No Docker Compose files have been executed or added.**
- **No Docker containers, networks, images, or volumes have been created, modified, started, or stopped.**
- **Zero database connections or SQL queries were executed against any database during this phase.**
- **Sub-Gate 3.3.6A has NOT been authorized, started, or executed.**
- Execution has stopped. Separate, explicit authorization from the user is strictly required before any implementation work may begin.
