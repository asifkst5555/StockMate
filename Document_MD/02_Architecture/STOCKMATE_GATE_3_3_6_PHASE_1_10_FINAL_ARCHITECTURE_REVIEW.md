# STOCKMATE — GATE 3.3.6 PHASE 1.10 FINAL ARCHITECTURE REVIEW
## Asymmetric Ed25519 Attestation, Trusted Digest Pinning, Closed Internal Networking & Accurate Connection History

**Project:** StockMate Digital Inventory with POS  
**Repository:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Execution Environment:** Local Docker ONLY  
**Production Target:** `https://stockmate.pnextmedia.com` — STRICTLY OFF-LIMITS  
**Date:** 2026-11-28  
**Document Status:** Strict Mode: Documentation & Read-Only Inspection Only (No Code, Configuration, Container, Database, Volume, or Filesystem Changes Authorized)

---

## 1. CORRECTION SUMMARY & OBJECTIVES

This document reviews `STOCKMATE_GATE_3_3_6_PHASE_1_9_FINAL_SECURITY_REVIEW.md` and establishes the final architectural revisions required by the Phase 1.10 review:

1. **Replacement of Symmetric HMAC with Asymmetric Ed25519 Signatures:**
   - Corrects the cryptographic flaw in Phase 1.9 where HMAC was paired with a "public verification key" concept. HMAC is a symmetric MAC requiring the identical shared secret to verify as to sign.
   - Formally specifies a true asymmetric public-key signature scheme (**Ed25519**).
   - The private signing key (`ed25519_host_signing.priv`) remains exclusively on the host workstation with strict permissions (`chmod 0400`).
   - The public verification key (`ed25519_runner_verify.pub`) is delivered read-only to the container (`/run/secrets/ed25519_runner_verify.pub`). The runner can verify tokens but is mathematically incapable of forging them.
2. **Corrected Trusted Runner Image Identity Verification:**
   - Eliminates direct comparison between the live app container image and the shadow runner container image, acknowledging they may be built independently or carry different build contexts.
   - Specifies trusted expected runner image digest pinning (`EXPECTED_SHADOW_RUNNER_DIGEST`) recorded, approved, and maintained by the host-side verifier.
   - Outlines an orthogonal source/build provenance verification protocol without executing Git operations.
3. **Removal of Unnecessary Host Port Publication (`127.0.0.1:3307`):**
   - Excises all host port forwarding (`ports: - "127.0.0.1:3307:3306"`) from the proposed shadow MySQL container.
   - The shadow MySQL service exposes TCP 3306 **strictly within `stockmate_shadow_net`**.
   - Zero host-side listening sockets are created for the shadow database.
   - Clarifies that while `TestDatabaseGuard` is an application-level guard, network-level isolation is enforced by the absence of published ports and the `internal: true` bridge network policy.
4. **Accurate Reconciliation of Database Connection History:**
   - Harmonizes historical statements: clearly documents that while interactive read-only queries against `digital_inventory_pos_mysql` were executed during earlier exploratory turns, **zero database connections were opened during Phase 1.9, and zero database connections are opened during Phase 1.10**.
5. **Formal Recording of Container `NetworkMode` Inspection:**
   - Documents the exact output of the read-only `docker inspect` executed against `digital_inventory_pos_app`, noting its observed `NetworkMode` of `digital-inventory-with-pos_default`.

---

## 2. ASYMMETRIC Ed25519 ATTESTATION ARCHITECTURE

### 2.1 Cryptographic Model
In Phase 1.9, the specification incorrectly referred to a "read-only public verification key" for HMAC. Because HMAC is symmetric, anyone possessing the verification key can also sign arbitrary tokens. 

To solve this, Phase 1.10 specifies standard **Ed25519 (RFC 8032)** asymmetric public-key digital signatures:

```
+---------------------------------------------------------------------------------------------------------------+
| DEVELOPER HOST WORKSTATION (PROVENANCE ISSUER)                                                                |
|                                                                                                               |
|  1. Private Signing Key: .secrets/ed25519_host_signing.priv (chmod 0400, owned by host user)                 |
|     - Kept strictly on the host. NEVER mounted into Docker containers, volumes, or environment variables.    |
|                                                                                                               |
|  2. Token Generation (scripts/verify_shadow_environment.sh):                                                 |
|     $claims = {                                                                                               |
|         "version": 1,                                                                                         |
|         "iss": "stockmate-host-verifier",                                                                     |
|         "shadow_mysql_container_id": "c1a2b3...",                                                             |
|         "shadow_runner_container_id": "d4e5f6...",                                                            |
|         "expected_runner_digest": "sha256:7f8a9b...",                                                         |
|         "iat": 1772195000,                                                                                    |
|         "exp": 1772195030,           # Strictly 30 seconds lifetime                                           |
|         "nonce": "hex_32_bytes..."   # Single-use replay protection                                           |
|     };                                                                                                        |
|     $signature = sodium_crypto_sign_detached(json_encode($claims), $hostPrivateKey);                          |
|     $token = base64url_encode(json_encode($claims)) . "." . base64url_encode($signature);                    |
|                                                                                                               |
|  3. Attestation Delivery:                                                                                     |
|     - Writes token to container memory: /run/secrets/shadow_attestation.token                                 |
|     - Mounts public key only: /run/secrets/ed25519_runner_verify.pub (Read-only)                              |
+---------------------------------------------------------------------------------------------------------------+
                                                       │
                                                       │ Token & Public Key Delivery
                                                       ▼
+---------------------------------------------------------------------------------------------------------------+
| SHADOW TEST RUNNER CONTAINER (VERIFICATION CONSUMER)                                                          |
|                                                                                                               |
|  1. Public Verification Key: /run/secrets/ed25519_runner_verify.pub (32 bytes public key)                     |
|     - Possesses ZERO signing capability. Cannot forge attestation tokens.                                     |
|                                                                                                               |
|  2. Preflight Assertion (tests/Support/ShadowAttestationValidator.php):                                       |
|     - Reads /run/secrets/shadow_attestation.token                                                             |
|     - Verifies Ed25519 detached signature using sodium_crypto_sign_verify_detached()                          |
|     - Asserts current_time <= $claims['exp'] (Rejects expired tokens > 30s)                                   |
|     - Asserts $claims['expected_runner_digest'] matches active container image digest                         |
|     - Atomically deletes /run/secrets/shadow_attestation.token (Single-use enforcement)                        |
|     - Any validation failure triggers immediate fatal RuntimeException and test execution halt.               |
+---------------------------------------------------------------------------------------------------------------+
```

### 2.2 Replay Protection & Failure Mechanics
1. **Single-Use Enforcement:** The runner atomically unlinks `/run/secrets/shadow_attestation.token` immediately upon reading. A secondary execution within the same container instance fails closed because the token is absent.
2. **Strict Time Skew Threshold:** The token lifetime is capped at exactly 30 seconds. Host and container clocks are identical because Docker containers share the host Linux kernel/VM clock.
3. **Cryptographic Failure Action:** If the signature is invalid, the timestamp is expired, or the verification key file is missing, the test runner terminates with exit code `1` before booting the Laravel test application or attempting any database connection.

---

## 3. TRUSTED RUNNER IMAGE IDENTITY & PROVENANCE VERIFICATION

### 3.1 Eliminating Image Comparison Across Different Container Roles
In Phase 1.9, the host verifier compared `digital_inventory_pos_app`'s repo digest against `digital_inventory_pos_shadow_runner`'s repo digest. This was an invalid assumption: `digital_inventory_pos_app` is built as an ongoing application daemon, whereas `shadow_runner` may be built from a specialized testing Dockerfile context or have different labels. Comparing their digests directly would result in false positives or invalid build blocks.

### 3.2 Trusted Runner Digest Pinning Specification
When Sub-Gate 3.3.6A is implemented, image verification will use **Trusted Digest Pinning**:

1. **Digest Manifest:**
   A trusted digest file `.secrets/trusted_shadow_runner.digest` is maintained on the host. When the shadow runner image is legitimately built and approved by the operator, its cryptographic SHA-256 repo digest is pinned:
   ```text
   sha256:7f8a9b1c2d3e4f5a6b7c8d9e0f1a2b3c4d5e6f7a8b9c0d1e2f3a4b5c6d7e8f9a
   ```
2. **Host-Side Verification Before Token Issuance:**
   The host preflight script inspects the actual image digest of the running `digital_inventory_pos_shadow_runner`:
   ```bash
   ACTUAL_RUNNER_DIGEST=$(docker inspect --format '{{index .RepoDigests 0}}' digital_inventory_pos_shadow_runner | cut -d'@' -f2)
   EXPECTED_RUNNER_DIGEST=$(cat .secrets/trusted_shadow_runner.digest | tr -d '[:space:]')

   if [ "$ACTUAL_RUNNER_DIGEST" != "$EXPECTED_RUNNER_DIGEST" ]; then
       echo "FATAL: Shadow runner container image digest ($ACTUAL_RUNNER_DIGEST) does not match trusted digest ($EXPECTED_RUNNER_DIGEST)." >&2
       exit 1
   fi
   ```
3. **Source Code Equivalence (Build Provenance Without Git Mutations):**
   If build-time source verification is required, the host verifier computes a SHA-256 Merkle root across core PHP application files (`app/`, `tests/`, `composer.lock`) and embeds that Merkle hash into the attestation claims. The runner confirms that its internal `/var/www/html` matches that Merkle root. No Git commands (`git status`, `git commit`, `git checkout`) are executed.

---

## 4. REMOVAL OF UNNECESSARY HOST PORT PUBLICATION

### 4.1 Specification Revision: Closed Shadow MySQL
The proposed Docker Compose configuration for the shadow database service is revised to **completely eliminate all host port mappings**:

```yaml
# docker/docker-compose.shadow.yml (REVISED SPECIFICATION)
version: '3.8'

services:
  mysql_shadow:
    image: mysql:8.0
    container_name: digital_inventory_pos_shadow_mysql
    networks:
      - stockmate_shadow_net
    secrets:
      - shadow_db_password
      - shadow_root_password
    environment:
      MYSQL_DATABASE: digital_inventory_pos_shadow_test
      MYSQL_USER: shadow_tester
      MYSQL_PASSWORD_FILE: /run/secrets/shadow_db_password
      MYSQL_ROOT_PASSWORD_FILE: /run/secrets/shadow_root_password
    # EXPLICITLY NO 'ports' KEY:
    # Port 3306 is reachable ONLY within stockmate_shadow_net.
    # Zero listening sockets created on the host (127.0.0.1:3307 is REMOVED).
    volumes:
      - stockmate_shadow_mysql_data:/var/lib/mysql
```

### 4.2 Security Architecture: Defense-in-Depth Layering
1. **Network-Level Layer:**
   - By omitting `ports:`, the host OS kernel does not open any listening socket for the shadow database.
   - `digital_inventory_pos_app` cannot reach `mysql_shadow` because they reside on completely disjoint Docker bridge networks with no routing between them.
   - External internet hosts cannot reach `mysql_shadow` because the network is marked `internal: true` with zero gateway and no port mappings.
2. **Application-Level Layer (`TestDatabaseGuard`):**
   - It is clarified that `TestDatabaseGuard` operates strictly at the application configuration level within the PHP process. It inspects connection attributes (`driver`, `host`, `port`, `database`, `username`).
   - `TestDatabaseGuard` is **not a packet firewall**; it serves as a fail-closed application policy validator preventing the test suite from misrouting connections.
   - The combination of Docker network isolation (preventing packet transmission to unapproved targets) and `TestDatabaseGuard` (preventing application code from configuring unapproved targets) provides true defense-in-depth.

---

## 5. RECONCILIATION OF DATABASE CONNECTION HISTORY

To ensure 100% technical transparency and reconcile statements across prior reports:

### 5.1 Historical Connection Log
- **Gate 3.3.4 & Gate 3.3.5 Remediation:** Interactive read-only CLI commands (`docker exec digital_inventory_pos_app php -r ...`) were executed to query `stock_movements.id = 3234` on `digital_inventory_pos_mysql` to certify that row 3234 had not been mutated by earlier gate test runs.
- **Phase 1.8 Summary Statement:** Section 10 of Phase 1.8 stated: *"No database connections have been opened to any database."* This was intended to describe the specific activities of that turn, but was ambiguous given earlier turns in the conversation.
- **Phase 1.9 & Phase 1.10 Explicit Status:**
  * **Zero database connections were opened during Phase 1.9.**
  * **Zero database connections are opened during Phase 1.10.**
  * Moving forward, **no connection of any kind (read-only, administrative, or test) will be opened against `digital_inventory_pos` or `digital_inventory_pos_mysql`**.
  * The canonical invariant hash `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58` is established as an immutable, static reference baseline.

---

## 6. RECORDING OF `NetworkMode` INSPECTION

### 6.1 Exact Output of Read-Only Docker Inspection
During the preliminary research for this specification, the following read-only Docker inspection was executed against the running application container:

**Command Executed:**
```bash
docker inspect digital_inventory_pos_app --format '{{.HostConfig.NetworkMode}}'
```

**Exact Output Recorded:**
```text
digital-inventory-with-pos_default
```

### 6.2 Scope of Deduction
- **Inspected Container:** `digital_inventory_pos_app`.
- **Observed NetworkMode:** `digital-inventory-with-pos_default` (the standard Docker Compose bridge network created for the primary workspace stack).
- **Explicit Boundary:** No additional network properties, subnet routings, or bridge behaviors are inferred from this inspection alone.
- **Immutability Guarantee:** No existing containers were modified, restarted, reconnected, or disconnected during or after this inspection.

---

## 7. REVISED SUB-GATE 3.3.6A SCOPE & DELIVERABLES

Sub-Gate 3.3.6A remains strictly limited to infrastructure and security guard verification. It contains **zero restore execution**.

```
+---------------------------------------------------------------------------------------------------+
| SUB-GATE 3.3.6A SPECIFICATION (PREREQUISITE FOR ALL SUBSEQUENT GATES)                             |
|                                                                                                   |
|  1. Author `docker/docker-compose.shadow.yml`:                                                    |
|     - Declares `stockmate_shadow_net` (internal: true, zero egress).                              |
|     - Declares `mysql_shadow` with zero host port mappings.                                       |
|     - Declares `shadow_runner` with zero Docker socket mounts.                                    |
|     - Secret file references for database passwords (no defaults).                                |
|                                                                                                   |
|  2. Author `scripts/verify_shadow_environment.sh`:                                                 |
|     - Host-side Ed25519 signing using `.secrets/ed25519_host_signing.priv`.                       |
|     - Container ID and trusted image digest verification against `.secrets/*.digest`.             |
|     - Single-use token injection into `/run/secrets/shadow_attestation.token`.                   |
|                                                                                                   |
|  3. Harden `TestDatabaseGuard` in `tests/TestDatabaseGuard.php`:                                  |
|     - Multi-attribute conjunctive validation (mysql, mysql_shadow, 3306, DB, user).               |
|                                                                                                   |
|  4. Author Guard & Path Security Unit Tests:                                                      |
|     - Unit tests in `tests/Unit/DatabaseIsolationGuardTest.php`.                                  |
|     - Unit tests in `tests/Unit/ShadowPathSecurityTest.php` (6-step path canonicalization).       |
|                                                                                                   |
|  5. ZERO RESTORE EXECUTION:                                                                       |
|     - No database restorations or failure injections are performed in Sub-Gate 3.3.6A.            |
+---------------------------------------------------------------------------------------------------+
```

---

## 8. EXPLICIT STATEMENT: IMPLEMENTATION HAS NOT STARTED

**This document represents Phase 1.10 planning and final architectural specification only.**
- **No application source code or configuration files have been created or modified.**
- **No Docker Compose files have been executed or added.**
- **No Docker containers, networks, or volumes have been created, modified, started, or stopped.**
- **No database connections or queries have been executed against any database during this phase.**
- **Sub-Gate 3.3.6A has NOT been authorized, started, or executed.**
- Execution has stopped. A separate, explicit authorization from the user is strictly required before any implementation work may begin.
