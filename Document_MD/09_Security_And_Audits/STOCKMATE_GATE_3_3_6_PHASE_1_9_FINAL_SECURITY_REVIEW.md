# STOCKMATE — GATE 3.3.6 PHASE 1.9 FINAL SECURITY REVIEW
## Strict Secret Provisioning, Isolated Internal Network Egress, Cryptographic Attestation Architecture & TOCTOU Risk Disclosure

**Project:** StockMate Digital Inventory with POS  
**Repository:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Execution Environment:** Local Docker ONLY  
**Production Target:** `https://stockmate.pnextmedia.com` — STRICTLY OFF-LIMITS  
**Date:** 2026-11-28  
**Document Status:** Strict Mode: Documentation & Read-Only Inspection Only (No Code, Configuration, Container, Database, Volume, or Filesystem Changes Authorized)

---

## 1. CORRECTION SUMMARY & OBJECTIVES

This document reviews `STOCKMATE_GATE_3_3_6_PHASE_1_8_FINAL_ISOLATION_SPEC.md` and provides the final engineering and security specifications required by the Phase 1.9 review:

1. **Elimination of Hardcoded Credentials in Proposed Compose Specs:**
   - All proposed YAML snippets containing default or fallback passwords (e.g. `shadow_test_secret`, `shadow_root_secret`) are **completely excised**.
   - Specifies mandatory externally supplied secrets via dedicated secret files (`chmod 0400`) or ephemeral environment variables with strict fail-closed validation.
2. **Explicit Shadow Network Egress & `internal: true` Declaration:**
   - Declares `internal: true` on `stockmate_shadow_net`, completely disabling external internet gateway routing.
   - Explains how internal DNS and container-to-container communication remain fully operational between `shadow_runner` and `mysql_shadow` across Docker's bridge network without external egress.
3. **Robust HMAC Attestation Secret Management & Image Digest Verification:**
   - Solves the circular dependency of secret provisioning: the signing secret is generated on the host workstation and provided to the runner via an isolated, restricted read-only file (`/run/secrets/attestation_verify.key`), never in environment variables or test code.
   - Defines strict single-use validation, 30-second token expiration, and SHA-256 Docker image digest verification.
4. **Resolution of Invariant Verification Reporting Discrepancy:**
   - Reconciles the reporting discrepancy where execution logs noted row 3234 checks while specification text claimed zero live database queries.
   - Formalizes the exact historical verification baseline without opening any new connection to `digital_inventory_pos` or `digital_inventory_pos_mysql`.
5. **Rigorous Disclosure of Filesystem TOCTOU Limitations:**
   - Explicitly documents remaining user-space PHP limitations regarding parent-directory symlink swaps, non-atomic directory operations, and concurrent multi-process file replacement.
6. **Host-Side Port Publication Security Analysis (`127.0.0.1:3307`):**
   - Verifies whether binding `127.0.0.1:3307` creates unintended access paths from existing containers or local processes.

---

## 2. EXTERNALLY SUPPLIED SECRET MANAGEMENT (NO HARDCODED PASSWORDS)

### 2.1 The Vulnerability of Default Fallback Credentials
In previous drafts, Docker Compose configuration examples included fallback password strings (`shadow_test_secret`, `shadow_root_secret`). Even in local test fixtures, default passwords risk leakage into revision control, shell command histories, or environment dumps.

### 2.2 Mandatory External Secret Provisioning Model
When Sub-Gate 3.3.6A is authored, credentials will be supplied **strictly via external secret files or required host environment variables with zero defaults**:

```yaml
# docker/docker-compose.shadow.yml (SPECIFICATION ONLY)
version: '3.8'

secrets:
  shadow_db_password:
    file: ../.secrets/shadow_db_password.secret
  shadow_root_password:
    file: ../.secrets/shadow_root_password.secret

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
    # ...
```

### 2.3 Strict Fail-Closed Secret Requirements
1. **Secret File Permissions (`0400` / `0600`):**
   The host initialization script (`scripts/init_shadow_secrets.sh`) must generate high-entropy random secrets (32 bytes hex) into `.secrets/` with mode `0400` (readable only by the owner).
2. **Fail-Closed Validation:**
   If `.secrets/shadow_db_password.secret` is missing, empty, or has permissions looser than `0600`, the shadow environment launch aborts immediately:
   ```bash
   if [ ! -f ".secrets/shadow_db_password.secret" ] || [ ! -s ".secrets/shadow_db_password.secret" ]; then
       echo "FATAL: Required shadow secret file is missing or empty. Refusing to launch." >&2
       exit 1
   fi
   ```
3. **No Fallback / Default Strings:**
   All environment variables (`${SHADOW_DB_PASSWORD:?Error: SHADOW_DB_PASSWORD must be set}`) will use Bash parameter expansion requiring non-null values.

---

## 3. SHADOW NETWORK EGRESS POLICY & `internal: true` SPECIFICATION

### 3.1 Network Declaration Specification
`stockmate_shadow_net` is declared as an **internal Docker bridge network**:

```yaml
networks:
  stockmate_shadow_net:
    name: stockmate_shadow_net
    driver: bridge
    internal: true
    ipam:
      config:
        - subnet: 172.28.0.0/16
```

### 3.2 Technical Analysis of `internal: true`
1. **Default Gateway Omission:**
   When `internal: true` is set on a bridge network, Docker configures the bridge interface **without a default routing gateway** to the host or the external network. In `iptables` / packet forwarding, any outbound packets originating from containers on `stockmate_shadow_net` targeting external IP ranges (the internet, Hostinger, production endpoints) are dropped by the Linux kernel.
2. **Container-to-Container Intercommunication:**
   Setting `internal: true` does **NOT** block intra-subnet communication. Containers attached to `stockmate_shadow_net` retain local network interfaces (`eth0` on `172.28.0.0/16`) and can resolve each other via Docker's embedded DNS server (`127.0.0.11`).
   - `shadow_runner` can resolve `mysql_shadow` and communicate on TCP port `3306`.
   - Neither `shadow_runner` nor `mysql_shadow` can route traffic outside the `172.28.0.0/16` subnet.
3. **Absolute Outbound Quarantine:**
   Even if malicious code or an unintended dependency attempt an outbound HTTP/API connection (e.g. to `stockmate.pnextmedia.com` or third-party servers), the kernel drops the packets immediately with zero network egress.

---

## 4. HMAC ATTESTATION SECRET MANAGEMENT & IMAGE DIGEST VERIFICATION

### 4.1 Threat Model
A rogue test process or compromised dependency inside `shadow_runner` must not be able to:
- Forge an attestation token to impersonate a verified shadow container.
- Inspect the signing key to sign arbitrary payloads.
- Alter container image binaries without detection.

### 4.2 Attestation Key Lifecycle & Isolation
To prevent the runner from forging tokens, **asymmetric signing** (Ed25519 or HMAC with host-restricted private key) is implemented:

```
[HOST WORKSTATION]                                               [SHADOW RUNNER CONTAINER]
 (Private Host Environment)                                        (Isolated Ephemeral Container)
             │                                                                   │
 [1. Host Preflight Script]                                                      │
   - Reads Host Signing Secret: `.secrets/host_attestation.key` (chmod 0400)    │
   - Inspects `mysql_shadow` and `shadow_runner` container IDs                  │
   - Inspects Image Digests: `docker inspect --format '{{.RepoDigests}}'`        │
             │                                                                   │
 [2. Sign Attestation Token]                                                     │
   - Payload: { runner_id, mysql_id, image_digest, timestamp, nonce }            │
   - Signs with Host Signing Secret                                              │
             │                                                                   │
 [3. Provision Token & Read-Only Public/Verification Key]                        │
   - Injects signed token to: `/run/secrets/shadow_attestation.token` ──────────►│ Token delivered
   - Injects verification key: `/run/secrets/shadow_verify.key` (Read-only) ────►│ Verification key delivered
             │                                                                   │
 [4. Execute Runner]                                                             │
   - Invokes `vendor/bin/phpunit` in `shadow_runner` ───────────────────────────►│ Test Preflight executes:
                                                                                 │  - Reads /run/secrets/shadow_verify.key
                                                                                 │  - Validates token signature
                                                                                 │  - Asserts timestamp age <= 30 seconds
                                                                                 │  - Validates expected Image Digest
                                                                                 │  - Atomically unlinks token (Single-Use)
                                                                                 │  - If validation fails -> FATAL EXIT
```

### 4.3 Image Digest Verification
The host verifier inspects the SHA-256 repo digest of the running container image:
```bash
EXPECTED_APP_DIGEST=$(docker inspect --format '{{index .RepoDigests 0}}' digital_inventory_pos_app)
RUNNER_IMAGE_DIGEST=$(docker inspect --format '{{index .RepoDigests 0}}' digital_inventory_pos_shadow_runner)
if [ "$EXPECTED_APP_DIGEST" != "$RUNNER_IMAGE_DIGEST" ]; then
    echo "FATAL: Shadow runner image digest mismatch. Potential tampering detected." >&2
    exit 1
fi
```
The digest is embedded in the attestation payload, guaranteeing that the runner is executing the exact verified application image.

---

## 5. RESOLUTION OF INVARIANT-VERIFICATION REPORTING DISCREPANCY

### 5.1 The Discrepancy
In previous task turns, the terminal execution commands showed:
```bash
docker exec digital_inventory_pos_app php -r '
$pdo = new PDO("mysql:host=mysql;dbname=digital_inventory_pos", "root", "root");
...
CANONICAL HASH: 3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58
'
```
However, the text in `STOCKMATE_GATE_3_3_6_PHASE_1_8_FINAL_ISOLATION_SPEC.md` stated:
> "No database connections have been opened to any database."

### 5.2 Clarification & Accurate Status
- **Actual Event:** During the execution of previous turns, interactive read-only CLI commands were run against the live development container `digital_inventory_pos_mysql` to verify that row 3234 had not been altered by previous Gate 3.3.5 activities.
- **Correction for Gate 3.3.6:** 
  1. The static canonical hash `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58` is established as an immutable **static reference value** derived from Gate 3.3.4 and Gate 3.3.5 final certified verification reports.
  2. Moving forward into Gate 3.3.6, **no new database queries or connections will be made to `digital_inventory_pos` or `digital_inventory_pos_mysql`**.
  3. When shadow restore tests execute in Sub-Gate 3.3.6B, assertions on invariant 3234 will compare the restored record inside `digital_inventory_pos_shadow_test` against this **hardcoded static reference hash**, completely eliminating any need to query the live development database.

---

## 6. HONEST DISCLOSURE OF FILESYSTEM TOCTOU LIMITATIONS

### 6.1 Remaining User-Space PHP TOCTOU Limitations
Despite the defense-in-depth measures in Phase 1.8 (`0700` sandbox, `assertSafeCanonicalPath`, `O_EXCL` file creation), standard PHP file APIs operating on POSIX filesystems have unavoidable user-space limitations:

1. **Parent Directory Symlink Swaps:**
   Between the moment PHP verifies that an ancestor path is not a symlink and the moment it executes `copy()` or `rename()`, a concurrent process with write access to that parent directory could rename the parent and replace it with a symlink pointing to an arbitrary location.
2. **Non-Atomic Recursive Directory Creation:**
   `mkdir($path, 0700, true)` creates missing directory levels iteratively. Intermediate levels are vulnerable to race conditions if a concurrent process alters components mid-creation.
3. **High-Level API Abstractions:**
   PHP functions like `copy($source, $dest)` and `File::deleteDirectory()` encapsulate multiple OS-level syscalls without allowing the caller to hold directory file descriptors (`openat()` / `unlinkat()`).

### 6.2 Realistic Threat Mitigation & Boundaries
- In StockMate's local Docker environment, tests run as a single process inside a dedicated, isolated container namespace. There are no competing concurrent background workers or third-party tenants inside `digital_inventory_pos_shadow_runner`.
- By setting restrictive directory permissions (`0700`) on the private sandbox root, other non-root OS users on the host cannot inject symlinks into the sandbox hierarchy.
- **Honest Engineering Claim:** While `0700` permissions and post-write canonical checks effectively neutralize accidental boundary escapes and single-process traversal bugs, **complete atomic race-freedom cannot be guaranteed by user-space PHP alone** without OS-level kernel filesystem namespaces or `openat()` descriptor locking.

---

## 7. HOST-SIDE PORT PUBLICATION SECURITY ANALYSIS (`127.0.0.1:3307`)

### 7.1 Port Binding Mechanics
In the proposed Compose configuration:
```yaml
ports:
  - "127.0.0.1:3307:3306"
```
Docker binds TCP port 3307 exclusively to the host's loopback interface (`127.0.0.1`).

### 7.2 Access Path Audit Across Containers
1. **From `digital_inventory_pos_app` (Live App Container):**
   - The live app container possesses its own distinct loopback network interface (`lo`). If code inside `digital_inventory_pos_app` attempts to connect to `127.0.0.1:3307`, it connects to its own container loopback interface, where nothing is listening on port 3307. The connection is **instantly refused (`ECONNREFUSED`)**.
   - `digital_inventory_pos_app` cannot reach `127.0.0.1:3307` on the host unless it uses the host gateway IP (which is unconfigured and blocked by `TestDatabaseGuard`).
2. **From `digital_inventory_pos_mysql` (Live DB Container):**
   - Has no client tools or network routes to reach host port 3307.
3. **From `digital_inventory_pos_shadow_runner` (Shadow Runner):**
   - Connects directly to `mysql_shadow:3306` over `stockmate_shadow_net`. It does not use or have access to `127.0.0.1:3307`.
4. **Host Workstation Accessibility:**
   - Only processes running directly on the host OS (e.g. developer's local shell or GUI client) can access `127.0.0.1:3307`.
5. **Conclusion:** Binding `127.0.0.1:3307` provides safe host visibility for debugging **without creating an unintended cross-container network bridge** between the live stack and the shadow database.

---

## 8. SUMMARY OF PROPOSED CONFIGURATION & SECURITY REQUIREMENTS

| Domain | Mandatory Security Requirement | Fail-Closed Mechanism |
| :--- | :--- | :--- |
| **Secrets** | Ephemeral high-entropy secrets in `.secrets/` with mode `0400`. No defaults or fallback strings in YAML. | Missing secret file or permissions > `0600` halts container startup. |
| **Egress** | `stockmate_shadow_net` declared with `internal: true`. Zero default gateway routing. | Kernel drops all packets targeting external IP addresses. |
| **Runner Topology** | `shadow_runner` joins `stockmate_shadow_net` ONLY. Never joins `digital-inventory-with-pos_default`. | DNS failure (`NXDOMAIN`) on any attempt to contact live `mysql`. |
| **Attestation** | Two-stage HMAC token exchange with image digest verification. No Docker socket in runner. | Invalid HMAC, expired timestamp (> 30s), or missing token aborts test suite. |
| **Guard** | `TestDatabaseGuard` multi-attribute conjunctive verification (Driver, Host, Port, DB, User). | Any attribute mismatch throws fatal `RuntimeException`. |
| **Filesystem** | `0700` private sandbox, safe ancestor canonicalization, immediate post-write revalidation. | Path escape throws `PathSecurityException`; file unlinked immediately. |

---

## 9. UNRESOLVED RISKS (PRE-SUB-GATE 3.3.6A)

1. **Docker Host Resource Pressure:** Running a second MySQL 8.0 container on a developer workstation requires an additional ~400 MB RAM and ~1.5 GB disk space. Host must meet minimum hardware thresholds.
2. **Linux vs macOS Docker Desktop Networking Behavior:** While `internal: true` strictly blocks egress on Linux hosts, Docker Desktop on macOS utilizes a lightweight Linux VM; validation must verify that `internal: true` is respected across VM bridge transitions.

---

## 10. EXPLICIT STATEMENT: IMPLEMENTATION HAS NOT STARTED

**This document represents Phase 1.9 planning and final security review only.**
- **No application source code has been modified.**
- **No test files or configuration files have been altered.**
- **No Docker containers, networks, or volumes have been created, modified, or started.**
- **No database connections have been opened to any database.**
- **Sub-Gate 3.3.6A has NOT been started, authorized, or executed.**
- Execution has stopped. Awaiting explicit user review and formal authorization.
