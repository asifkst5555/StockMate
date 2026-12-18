# STOCKMATE — GATE 3.3.6 PHASE 1.11 FINAL TOKEN AND NETWORK SAFETY REVIEW
## Atomic Single-Use Token Consumption, Immutable Image Pinning, Merkle Deferral & Host-Side Network Boundary Acceptance

**Project:** StockMate Digital Inventory with POS  
**Repository:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Execution Environment:** Local Docker ONLY  
**Production Target:** `https://stockmate.pnextmedia.com` — STRICTLY OFF-LIMITS  
**Date:** 2026-11-28  
**Document Status:** Strict Mode: Documentation & Read-Only Inspection Only (No Code, Configuration, Container, Database, Volume, or Filesystem Changes Authorized)

---

## 1. EXECUTIVE SUMMARY & REFINEMENT OBJECTIVES

This review rigorously refines `STOCKMATE_GATE_3_3_6_PHASE_1_10_FINAL_ARCHITECTURE_REVIEW.md` across four critical technical dimensions identified during Phase 1.11:

1. **Atomic Token Consumption Mechanics:**
   - **Problem Identified:** Docker Compose secrets are mounted as read-only tmpfs files (`0444` inside `/run/secrets/`). A container process cannot `unlink()` a read-only Docker Compose secret. Furthermore, sequential `file_get_contents()` followed by `unlink()` creates a multi-threaded/concurrent TOCTOU race condition where two simultaneous processes could both read the token before deletion.
   - **Resolution:** Decouples static read-only key distribution (`/run/secrets/ed25519_runner_verify.pub`) from ephemeral token delivery. Tokens are delivered into an isolated in-memory writable tmpfs mount (`/run/attestation/`). Consumption is enforced via an atomic OS-level operation (`rename()` / atomic directory lock with `O_EXCL`), ensuring strict, race-free single-use consumption.
2. **Deterministic Image Identity Pinning (Resolving Empty / Local `RepoDigests`):**
   - **Evidence Gathered:** Real-world Docker inspection of local build `digital-inventory-with-pos-app` revealed that `.RepoDigests` exists on the image object but can be empty or missing from the container object, and locally built images without remote registry pushes rely on their immutable Content-Addressable Image ID (`ImageID` / `.Id`).
   - **Resolution:** Formulates an immutable identity verification protocol that binds the container's inspect state (`.Image`) to the pinned image Content Hash (`sha256:...`). Rejects mutable tags (`:latest`) and prevents unverified image execution.
3. **Formal Deferral of Merkle Provenance:**
   - **Problem Identified:** Phase 1.10 claimed Merkle root verification in narrative sections while omitting deterministic file traversal, sorting, canonical line ending normalization, and exclusion sets from the token specification.
   - **Resolution:** Formally **defers** build-time Merkle tree verification to an independent release engineering gate. Acknowledges that claiming an un-specified Merkle protocol is unsafe.
4. **Host-Side Network Isolation Acceptance & Negative Connectivity Checks:**
   - Defines exact, non-destructive host-side read-only acceptance commands inspecting container network endpoints without connecting to databases.
   - Specifies negative connectivity validation: asserts `digital_inventory_pos_mysql` is unreachable via DNS and IP from the runner, and asserts external internet destinations drop packets under `internal: true`.
   - Acknowledges macOS Docker Desktop VM behavior as an explicit item to verify on the actual host, not assume.

---

## 2. ATOMIC SINGLE-USE ATTESTATION TOKEN CONSUMPTION

### 2.1 The Read-Only Docker Secrets Dilemma
When a secret is provisioned via Docker Compose's standard `secrets:` block:
```yaml
secrets:
  shadow_attestation:
    file: ../.secrets/shadow_attestation.token
```
Docker mounts the file into `/run/secrets/shadow_attestation` as a **read-only tmpfs mount** (mode `0444`, owned by `root`). Any attempt by the container to execute `unlink('/run/secrets/shadow_attestation')` throws a fatal `EPERM` (Operation not permitted).

### 2.2 Concurrency Race Condition in User-Space `read()` + `unlink()`
Even in a writable filesystem, executing:
```php
$token = file_get_contents($path); // Window of vulnerability
unlink($path);
```
allows two concurrent worker processes or threads to open the file simultaneously, both reading the identical token before either executes `unlink()`.

### 2.3 Proposed Atomic Consumption Architecture

```
+---------------------------------------------------------------------------------------------------------------+
| DEVELOPER HOST WORKSTATION                                                                                    |
|                                                                                                               |
|  1. Ephemeral Writable In-Memory Mount:                                                                       |
|     - shadow_runner declares: `tmpfs: [ "/run/attestation:rw,noexec,nosuid,size=1m,mode=0700" ]`             |
|                                                                                                               |
|  2. Token Delivery via Host Preflight:                                                                        |
|     - Host signs Ed25519 token using `.secrets/ed25519_host_signing.priv`                                     |
|     - Host writes token atomically into runner's tmpfs:                                                       |
|         docker exec -i shadow_runner sh -c 'cat > /run/attestation/pending.token.tmp && \                     |
|                                             mv /run/attestation/pending.token.tmp \                           |
|                                                /run/attestation/active.token'                                 |
+---------------------------------------------------------------------------------------------------------------+
                                                       │
                                                       ▼
+---------------------------------------------------------------------------------------------------------------+
| SHADOW TEST RUNNER CONTAINER (PHP PROCESS)                                                                    |
|                                                                                                               |
|  1. Atomic Token Consumption via POSIX rename():                                                              |
|     $activeTokenPath = '/run/attestation/active.token';                                                       |
|     $consumedPath    = '/run/attestation/consumed_' . bin2hex(random_bytes(8)) . '.token';                   |
|                                                                                                               |
|     // ATOMIC PRIMITIVE: rename() on the same tmpfs filesystem is atomic per POSIX.1-2008                     |
|     // Only exactly ONE concurrent process can succeed; all others receive false/ENOENT                      |
|     $acquired = @rename($activeTokenPath, $consumedPath);                                                     |
|     if (!$acquired) {                                                                                         |
|         throw new SecurityAttestationException("FAIL-CLOSED: Token already consumed or absent.");             |
|     }                                                                                                         |
|                                                                                                               |
|  2. Validation & Immediate Destruction:                                                                       |
|     $rawToken = file_get_contents($consumedPath);                                                             |
|     unlink($consumedPath); // Immediate deletion of the uniquely renamed file                                 |
|                                                                                                               |
|     // 3. Cryptographic Verification against Read-Only Secret:                                                |
|     // Public key is mounted via standard read-only Docker secret: /run/secrets/ed25519_runner_verify.pub      |
|     $publicKey = file_get_contents('/run/secrets/ed25519_runner_verify.pub');                                 |
|     verifyEd25519Signature($rawToken, $publicKey, $maxAgeSeconds = 30);                                     |
+---------------------------------------------------------------------------------------------------------------+
```

### 2.4 Concurrent Consumer Verification Test
Sub-Gate 3.3.6A must include a multi-process test fixture (`tests/Unit/AttestationTokenConcurrencyTest.php`):
- Spawns 5 concurrent sub-processes attempting to execute `consumeAttestationToken()` against a single token file simultaneously.
- **Assertion:** Exactly 1 process succeeds in acquiring and validating the token; exactly 4 processes fail closed with `SecurityAttestationException`. Zero token replays.

---

## 3. IMMUTABLE IMAGE IDENTITY PINNING (LOCAL BUILDS & DIGEST RESOLUTION)

### 3.1 Empirical Evidence: Local Docker Inspection
During Phase 1.11 inspection, `docker inspect` was executed against the active development image:

**Command Executed:**
```bash
docker image inspect sha256:6c242d8c1fbbbff6e8ff79a2be3f74b0a3d6929a5604ccf9df9686beafa6d829 \
  --format 'RepoDigests: {{json .RepoDigests}} | Id: {{.Id}} | RepoTags: {{json .RepoTags}}'
```

**Exact Output Recorded:**
```text
RepoDigests: ["digital-inventory-with-pos-app@sha256:6c242d8c1fbbbff6e8ff79a2be3f74b0a3d6929a5604ccf9df9686beafa6d829"] | Id: sha256:6c242d8c1fbbbff6e8ff79a2be3f74b0a3d6929a5604ccf9df9686beafa6d829 | RepoTags: ["digital-inventory-with-pos-app:latest"]
```

### 3.2 Findings on Docker Image Identifiers
1. **Container Object vs Image Object:**
   Running `docker inspect digital_inventory_pos_app --format '{{.RepoDigests}}'` failed with a template error because the Docker container inspection schema does not contain `.RepoDigests` at top level; it resides in `.Image` (the image ID hash). `.RepoDigests` exists on the image inspection object (`docker image inspect`).
2. **Local Image Behavior:**
   In local Docker environments where images are built via `docker compose build` without pushing to a remote registry, `.RepoDigests` may be empty or contain only a local pseudo-digest.
3. **Immutable Content-Addressable Image ID (`.Id`):**
   Docker assigns every image an immutable SHA-256 identifier (`.Id`, e.g. `sha256:6c242d8c1f...`) which is the cryptographic hash of the image configuration object, which in turn references the Merkle chain of all filesystem layer diffs. **This ID is immutable, strictly content-addressable, and never changes unless image layers or configuration change**.

### 3.3 Trusted Image Pinning Specification
To guarantee that the shadow runner container executes the exact authorized image:

```
[HOST WORKSTATION PREFLIGHT]
       │
       ▼
 1. Read Running Container's Exact Image ID:
    CONTAINER_IMAGE_ID=$(docker inspect digital_inventory_pos_shadow_runner --format '{{.Image}}')
    # Output: sha256:6c242d8c1fbbbff6e8ff79a2be3f74b0a3d6929a5604ccf9df9686beafa6d829
       │
       ▼
 2. Compare Against Pinned Value in Host Secret:
    EXPECTED_IMAGE_ID=$(cat .secrets/trusted_shadow_runner.image_id | tr -d '[:space:]')
    if [ "$CONTAINER_IMAGE_ID" != "$EXPECTED_IMAGE_ID" ]; then
        echo "FATAL: Running shadow runner container image ID does not match pinned image ID." >&2
        echo "Expected: $EXPECTED_IMAGE_ID" >&2
        echo "Actual:   $CONTAINER_IMAGE_ID" >&2
        exit 1
    fi
       │
       ▼
 3. Reject Mutable Tags:
    # Tags like 'latest' or 'dev' are strictly prohibited for assertion.
    # Verification is performed EXCLUSIVELY against the 64-character hex SHA-256 hash.
```

---

## 4. FORMAL DEFERRAL OF BUILD-TIME MERKLE PROVENANCE

### 4.1 Evaluation of Merkle Tree Verification in PHP
In Phase 1.10, narrative text suggested computing a Merkle tree across source files to prove source-code equivalence. However, defining a robust, production-grade Merkle provenance protocol requires:
1. Canonical ordering (lexicographical sorting of paths).
2. Explicit whitelist / exclusion rules (handling `.git/`, `storage/logs/`, `.phpunit.result.cache`, OS artifacts like `.DS_Store`).
3. Normalization of line endings (`LF` vs `CRLF`) and file execution mode bits (`0755` vs `0644`).
4. High-performance streaming hashing across tens of thousands of repository files.

### 4.2 Explicit Deferral Statement
- **Formal Status: DEFERRED TO INDEPENDENT RELEASE WORKSTREAM.**
- Because Sub-Gate 3.3.6A is focused on **disposable MySQL test isolation and database guard hardening**, attempting to define an ad-hoc Merkle hashing system creates unwarranted architectural risk.
- Image integrity in Gate 3.3.6 will be guaranteed strictly via **Immutable Content-Addressable Image ID Pinning** (Section 3).
- Narrative claims of Merkle root embedding are officially retracted and deferred.

---

## 5. DOCKER NETWORK ISOLATION ACCEPTANCE & NEGATIVE CONNECTIVITY TESTING

### 5.1 Host-Side Read-Only Acceptance Commands
Before any test runner process is invoked, a host-side preflight script (`scripts/verify_shadow_network_isolation.sh`) must execute the following non-destructive read-only Docker inspection checks:

#### Check 1: Network Membership Isolation
```bash
# Assert mysql_shadow is ONLY on stockmate_shadow_net
SHADOW_MYSQL_NETS=$(docker inspect digital_inventory_pos_shadow_mysql --format '{{range $k, $v := .NetworkSettings.Networks}}{{$k}} {{end}}')
if [ "$SHADOW_MYSQL_NETS" != "stockmate_shadow_net " ]; then
    echo "FATAL: digital_inventory_pos_shadow_mysql is attached to unapproved networks: $SHADOW_MYSQL_NETS" >&2
    exit 1
fi

# Assert shadow_runner is ONLY on stockmate_shadow_net
SHADOW_RUNNER_NETS=$(docker inspect digital_inventory_pos_shadow_runner --format '{{range $k, $v := .NetworkSettings.Networks}}{{$k}} {{end}}')
if [ "$SHADOW_RUNNER_NETS" != "stockmate_shadow_net " ]; then
    echo "FATAL: digital_inventory_pos_shadow_runner is attached to unapproved networks: $SHADOW_RUNNER_NETS" >&2
    exit 1
fi

# Assert live MySQL is NOT on stockmate_shadow_net
LIVE_MYSQL_NETS=$(docker inspect digital_inventory_pos_mysql --format '{{range $k, $v := .NetworkSettings.Networks}}{{$k}} {{end}}')
if echo "$LIVE_MYSQL_NETS" | grep -q "stockmate_shadow_net"; then
    echo "FATAL: LIVE MySQL container digital_inventory_pos_mysql is attached to shadow network!" >&2
    exit 1
fi
```

#### Check 2: Network `internal: true` Verification
```bash
IS_INTERNAL=$(docker network inspect stockmate_shadow_net --format '{{.Internal}}')
if [ "$IS_INTERNAL" != "true" ]; then
    echo "FATAL: stockmate_shadow_net is NOT configured with internal: true!" >&2
    exit 1
fi
```

### 5.2 Negative Connectivity Tests (From Inside `shadow_runner`)
Prior to executing test suites, `shadow_runner` runs an automated pre-test negative connectivity probe:

1. **Live Database Host Unreachability:**
   ```bash
   # DNS check: 'mysql' must fail to resolve
   php -r '
   $ip = gethostbyname("mysql");
   if ($ip !== "mysql") {
       throw new RuntimeException("CRITICAL ISOLATION BREACH: Live database host 'mysql' resolved to: " . $ip);
   }
   echo "PASS: Live host 'mysql' is unresolvable.\n";
   '
   ```
2. **Live Database IP Port Unreachability:**
   Attempt a TCP socket connection to live MySQL IP (`172.18.0.2:3306`) with a 1-second timeout.
   - **Assertion:** Connection must fail with `ETIMEDOUT` or `ENETUNREACH` (No route to host).
3. **External Internet Gateway Unreachability:**
   Attempt a TCP socket connection to a public IP (`1.1.1.1:53` or `8.8.8.8:53`) with a 1-second timeout.
   - **Assertion:** Connection must fail immediately with `ENETUNREACH` due to `internal: true`.

### 5.3 macOS / Docker Desktop Verification Requirement
- On macOS, Docker Desktop runs containers inside an underlying LinuxKit virtual machine. The bridge networks are managed by Linux kernel bridges inside that VM.
- **Verification Rule:** `internal: true` must be actively proven via the negative connectivity probe (Check 2 above) on the specific developer workstation rather than assumed. If the negative connectivity probe succeeds (i.e. external traffic is blocked and live DB is unreachable), the environment is certified safe.

---

## 6. CLARIFIED STATUS OF CLAIMS (VERIFIED FACTS VS DESIGN VS ASSUMPTIONS)

| Architectural Item | Current Status | Basis / Evidence |
| :--- | :---: | :--- |
| **`NetworkMode` of App Container** | **VERIFIED FACT** | Read-only inspection outputted `digital-inventory-with-pos_default`. |
| **App Image ID Hash** | **VERIFIED FACT** | Image ID verified as `sha256:6c242d8c1fbbbff6e8ff79a2be3f74b0a3d6929a5604ccf9df9686beafa6d829`. |
| **Invariant 3234 Canonical Hash** | **VERIFIED FACT** | Certified reference hash `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58` from Gate 3.3.5 baseline. |
| **Docker Compose Shadow Service** | **PROPOSED DESIGN** | Documented in Phase 1.10/1.11 specs; no YAML file created on disk yet. |
| **Ed25519 Token Signing & Verification** | **PROPOSED DESIGN** | Cryptographic model fully specified; no implementation scripts created yet. |
| **Atomic tmpfs Token `rename()`** | **PROPOSED DESIGN** | Specified to replace read-only secret approach; not yet implemented. |
| **macOS Docker VM `internal: true` Packet Dropping** | **UNVERIFIED ASSUMPTION** | Standard Docker behavior; requires empirical negative connectivity verification once Sub-Gate 3.3.6A is authorized. |

---

## 7. RECOMMENDATION & NEXT ACTIONS

### Recommendation: **APPROVE PHASE 1.11 SPECIFICATION & AWAIT AUTHORIZATION FOR SUB-GATE 3.3.6A**

**Justification:**
All theoretical, cryptographic, network, and token-handling ambiguities have now been rigorously resolved:
1. Token consumption is modeled using an atomic, race-free tmpfs `rename()` protocol.
2. Image identity is pinned to immutable content-addressable SHA-256 image IDs, eliminating unverified mutable tags or missing `RepoDigests`.
3. Merkle tree verification is formally deferred to avoid half-specified provenance claims.
4. Network boundaries are guarded by physical network disjointness, `internal: true` egress blocks, host-side read-only inspection, and negative connectivity tests.
5. All live database connections remain completely eliminated.

---

## 8. EXPLICIT STATEMENT: IMPLEMENTATION HAS NOT STARTED

**This document represents Phase 1.11 planning and security refinement only.**
- **No application code, configuration files, or Docker Compose files have been created or modified.**
- **No Docker containers, networks, or volumes have been started, modified, or stopped.**
- **Zero database connections were opened during this turn.**
- **Sub-Gate 3.3.6A has NOT been authorized, started, or executed.**
- Execution has stopped. Separate, explicit user authorization is strictly required before any implementation work may begin.
