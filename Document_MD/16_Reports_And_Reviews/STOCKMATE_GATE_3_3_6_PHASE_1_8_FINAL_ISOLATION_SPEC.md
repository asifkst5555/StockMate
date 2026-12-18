# STOCKMATE — GATE 3.3.6 PHASE 1.8 FINAL ISOLATION SPECIFICATION
## Dual-Container Dedicated Shadow Isolation, No-Docker-Socket Host Verification & Filesystem Race-Condition Protection

**Project:** StockMate Digital Inventory with POS  
**Repository:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Execution Environment:** Local Docker ONLY  
**Production Target:** `https://stockmate.pnextmedia.com` — STRICTLY OFF-LIMITS  
**Date:** 2026-11-28  
**Document Status:** Strict Mode: Documentation Only (Planning Phase — No Code, Database, Container, Network, or Filesystem Changes Authorized)

---

## 1. CORRECTION SUMMARY & ARCHITECTURAL EVOLUTION

This document supersedes `STOCKMATE_GATE_3_3_6_PHASE_1_7_FINAL_SAFETY_SPEC.md` and incorporates the four critical architectural corrections mandated by the Phase 1.8 review:

1. **Complete Separation of the Test Runner (Physical Network Disjointness):**
   - In Phase 1.7, running shadow tests from `digital_inventory_pos_app` meant the runner container remained attached to `digital-inventory-with-pos_default`, co-existing on the same subnet as `digital_inventory_pos_mysql`.
   - **Phase 1.8 Correction:** Shadow restore tests will **NEVER execute from `digital_inventory_pos_app`**.
   - A dedicated, disposable shadow test-runner container (`digital_inventory_pos_shadow_runner`) is introduced.
   - The shadow test-runner joins **ONLY `stockmate_shadow_net`**.
   - The shadow MySQL container (`digital_inventory_pos_shadow_mysql`) joins **ONLY `stockmate_shadow_net`**.
   - Neither shadow container joins the default network. The existing application and live MySQL containers remain completely untouched on their existing network, establishing **absolute physical network disjointness**.
2. **Strict Elimination of Docker Socket Mounts:**
   - Under no circumstances will `/var/run/docker.sock` be mounted inside `digital_inventory_pos_shadow_runner`.
   - Granting Docker socket access inside a test runner introduces host-takeover capabilities and breaks least-privilege security boundaries.
   - Container identity, network topology, and image authenticity are verified by a **restricted host-side preflight script** executed on the developer workstation prior to test invocation.
   - The host-side verifier cryptographically signs a short-lived, single-use assertion token and injects it into the test-runner environment, proving container identity without exposing Docker socket privileges.
3. **Defense-in-Depth Filesystem Race-Condition (TOCTOU) Mitigation:**
   - Acknowledges the inherent limitations of standard PHP filesystem APIs (`copy`, `rename`, `unlink`) regarding Time-of-Check to Time-of-Use (TOCTOU) races.
   - Enforces restrictive single-user directory permissions (`0700`), randomized private sandbox ownership, immediate post-operation symlink revalidation, and open file descriptor verification (`O_NOFOLLOW` via PHP POSIX/stream handles where supported).
   - Honestly documents residual race-condition boundaries in user-space PHP and provides concurrent path-tampering test cases.
4. **Preservation of All Immutable Safety Constraints:**
   - Zero connections to `digital_inventory_pos_mysql` or the database `digital_inventory_pos`.
   - Zero automatic `DROP DATABASE` or Docker volume deletions in PHPUnit `tearDown()`.
   - Zero file extractions, modifications, renames, or deletions across historical backup archives (172 unreferenced files, ~7.14 GB remain untouched).
   - Invariant `stock_movements.id=3234` remains verified with canonical SHA-256 `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`.

---

## 2. CORRECTED DOCKER NETWORK TOPOLOGY

The architecture strictly establishes two completely disjoint network partitions:

```
+===================================================================================================================+
|                                                  LOCAL DOCKER HOST                                                |
|                                                                                                                   |
|  +-------------------------------------------------------------------------------------------------------------+  |
|  | NETWORK 1: digital-inventory-with-pos_default (LIVE LOCAL STACK - UNTOUCHED)                                 |  |
|  | Subnet: 172.18.0.0/16                                                                                       |  |
|  |                                                                                                             |  |
|  |   +-------------------------------------------------+     +---------------------------------------------+   |  |
|  |   | Container: digital_inventory_pos_app            |     | Container: digital_inventory_pos_mysql     |   |  |
|  |   | IP: 172.18.0.3                                  |     | IP: 172.18.0.2                              |   |  |
|  |   | Aliases: app, digital_inventory_pos_app         |     | Aliases: mysql, digital_inventory_pos_mysql |   |  |
|  |   | Role: Live POS Web/API Server                   |     | Role: Live POS Database                     |   |  |
|  |   | Mapped Port: 127.0.0.1:8000 -> 8000             |     | Database: digital_inventory_pos             |   |  |
|  |   |                                                 |     | Mapped Port: 127.0.0.1:3306 -> 3306         |   |  |
|  |   | STATUS: COMPLETELY EXCLUDED FROM RESTORE TESTS  |     | STATUS: COMPLETELY ISOLATED & UNTOUCHED     |   |  |
|  |   +-------------------------------------------------+     +---------------------------------------------+   |  |
|  +-------------------------------------------------------------------------------------------------------------+  |
|                                                                                                                   |
|  ================================== ZERO ROUTING / COMPLETE NETWORK PARTITION ==================================  |
|                                                                                                                   |
|  +-------------------------------------------------------------------------------------------------------------+  |
|  | NETWORK 2: stockmate_shadow_net (DISPOSABLE SHADOW TEST STACK - ISOLATED)                                   |  |
|  | Subnet: 172.28.0.0/16 (Explicitly disjoint, internal bridge, icc=true)                                      |  |
|  |                                                                                                             |  |
|  |   +-------------------------------------------------+     +---------------------------------------------+   |  |
|  |   | Container: digital_inventory_pos_shadow_runner   |     | Container:                                  |   |  |
|  |   | IP: 172.28.0.3                                  |     |   digital_inventory_pos_shadow_mysql       |   |  |
|  |   | Aliases: shadow_runner                          |     | IP: 172.28.0.2                              |   |  |
|  |   | Role: Dedicated Disposable Test Runner          |     | Aliases: mysql_shadow                       |   |  |
|  |   | Docker Socket Mount: STRICTLY FORBIDDEN (NONE)  |     | Role: Disposable Shadow MySQL Database      |   |  |
|  |   | Connection Target: mysql_shadow:3306            |     | Database: digital_inventory_pos_shadow_test |   |  |
|  |   | Network Membership: stockmate_shadow_net ONLY   |     | User: shadow_tester                         |   |  |
|  |   |                                                 |     | Network Membership:                         |   |  |
|  |   | STATUS: ISOLATED TEST RUNNER                    |     |   stockmate_shadow_net ONLY                 |   |  |
|  |   |                                                 |     | Host Mapped Port: 127.0.0.1:3307 -> 3306    |   |  |
|  |   +-------------------------------------------------+     +---------------------------------------------+   |  |
|  +-------------------------------------------------------------------------------------------------------------+  |
+===================================================================================================================+
```

### Physical Isolation Guarantees
- `digital_inventory_pos_shadow_runner` has **zero network interfaces** on `digital-inventory-with-pos_default`.
- IP packets from `shadow_runner` cannot address `172.18.0.2` or DNS name `mysql`.
- The live database `digital_inventory_pos_mysql` has **zero network interfaces** on `stockmate_shadow_net`.
- Even if application code attempted to connect to `mysql` or `digital_inventory_pos`, DNS resolution inside `shadow_runner` fails immediately (`NXDOMAIN`).

---

## 3. DEDICATED SHADOW TEST-RUNNER ARCHITECTURE

### 3.1 Service Definition Specification (Planning Only)
When Sub-Gate 3.3.6A is authorized, the shadow environment will be declared in `docker/docker-compose.shadow.yml`:

```yaml
version: '3.8'

networks:
  stockmate_shadow_net:
    name: stockmate_shadow_net
    driver: bridge
    ipam:
      config:
        - subnet: 172.28.0.0/16

volumes:
  stockmate_shadow_mysql_data:

services:
  mysql_shadow:
    image: mysql:8.0
    container_name: digital_inventory_pos_shadow_mysql
    networks:
      - stockmate_shadow_net
    environment:
      MYSQL_DATABASE: digital_inventory_pos_shadow_test
      MYSQL_USER: shadow_tester
      MYSQL_PASSWORD: shadow_test_secret
      MYSQL_ROOT_PASSWORD: shadow_root_secret
    ports:
      - "127.0.0.1:3307:3306"
    volumes:
      - stockmate_shadow_mysql_data:/var/lib/mysql

  shadow_runner:
    build:
      context: ..
      dockerfile: docker/php/Dockerfile
    container_name: digital_inventory_pos_shadow_runner
    working_dir: /var/www/html
    networks:
      - stockmate_shadow_net
    volumes:
      # Mount application code read-only where feasible; temp sandbox mounted in memory/tmp
      - ../:/var/www/html:ro
      - /tmp/stockmate_shadow_run:/var/www/html/storage/framework/cache
      - /tmp/stockmate_shadow_sessions:/var/www/html/storage/framework/sessions
    depends_on:
      - mysql_shadow
    # NO DOCKER SOCKET MOUNT
    environment:
      - APP_ENV=testing
      - DB_CONNECTION=mysql_shadow
      - DB_HOST=mysql_shadow
      - DB_PORT=3306
      - DB_DATABASE=digital_inventory_pos_shadow_test
      - DB_USERNAME=shadow_tester
      - DB_PASSWORD=shadow_test_secret
```

---

## 4. HOST-SIDE IDENTITY VERIFICATION DESIGN (NO DOCKER SOCKET IN RUNNER)

### 4.1 The Security Vulnerability of Container Docker Socket Access
Mounting `/var/run/docker.sock` into any testing container grants effective root privileges over the host machine. A compromised test script or rogue dependency could inspect, stop, or delete arbitrary host containers (including `digital_inventory_pos_mysql`). Therefore, **socket passthrough is strictly rejected**.

### 4.2 Two-Stage Attestation & Token Exchange Protocol
Verification of Docker container identity and network membership is performed entirely on the **host side** before tests begin:

```
[DEVELOPER HOST WORKSTATION]                                    [SHADOW RUNNER CONTAINER]
 (Has Docker CLI & Socket)                                        (NO Docker Socket / Isolated)
            │                                                                   │
            ▼                                                                   │
 [1. Host Preflight Script Executes]                                            │
   `scripts/verify_shadow_environment.sh`                                       │
            │                                                                   │
            ├─► Inspects running containers:                                    │
            │     - Asserts 'digital_inventory_pos_shadow_mysql' is UP          │
            │     - Asserts 'digital_inventory_pos_shadow_runner' is UP         │
            │                                                                   │
            ├─► Inspects Docker Networks:                                       │
            │     - Asserts 'stockmate_shadow_net' exists                       │
            │     - Asserts ONLY shadow_mysql and shadow_runner are members      │
            │     - Asserts digital_inventory_pos_mysql is NOT a member         │
            │     - Asserts digital_inventory_pos_app is NOT a member           │
            │                                                                   │
            ├─► Generates HMAC-SHA256 Attestation Token:                        │
            │     $payload = {                                                  │
            │       "shadow_mysql_container_id": "c1a2...",                     │
            │       "shadow_runner_container_id": "d3e4...",                    │
            │       "network": "stockmate_shadow_net",                          │
            │       "timestamp": 1772195000,                                    │
            │       "nonce": "random_hex_32"                                    │
            │     };                                                            │
            │     $token = base64_encode(payload) + "." + hmac(secret, payload) │
            │                                                                   │
            ├─► Securely writes token to container:                             │
            │     docker exec -i shadow_runner sh -c \                          │
            │       "cat > /tmp/shadow_attestation.token" ─────────────────────►│ Writes /tmp/shadow_attestation.token
            │                                                                   │
            ▼                                                                   ▼
 [2. Host Triggers Test Runner]                                        [3. TestRunner Preflight Verifies Token]
   docker exec shadow_runner vendor/bin/phpunit ... ───────────────────► Reads /tmp/shadow_attestation.token
                                                                        Verifies HMAC using shared secret
                                                                        Verifies timestamp (< 60s old)
                                                                        Unlinks token immediately (Single-use)
                                                                        If missing or invalid: FATAL ABORT
```

### 4.3 Guarantee
The shadow test runner cannot inspect or manipulate Docker containers on the host, yet it receives cryptographic proof that it is executing in the verified, isolated shadow container.

---

## 5. SHADOW DATABASE CONNECTION SECURITY MATRIX

`TestDatabaseGuard` evaluates the shadow connection against the multi-attribute conjunctive matrix. All 5 attributes must match exactly:

| Attribute | Required Approved Value | Rejected Values & Failure Consequence |
| :--- | :--- | :--- |
| **Driver** | `mysql` | Any other driver (`sqlite` unless `:memory:`, `pgsql`, `sqlsrv`) -> `RuntimeException`. |
| **Host** | `mysql_shadow` | `mysql`, `127.0.0.1`, `localhost`, IP address -> `RuntimeException`. Live MySQL connection blocked. |
| **Port** | `3306` (or omitted, defaulting to 3306) | `3307` (host-side only), `3308`, or non-standard port -> `RuntimeException`. |
| **Database** | `digital_inventory_pos_shadow_test` | `digital_inventory_pos` (prohibited), `digital_inventory_pos_test` -> `RuntimeException`. |
| **Username** | `shadow_tester` | `root`, `digital_inventory_pos`, or other user -> `RuntimeException`. |
| **Nested Hosts** | No `read` or `write` array overrides | Any nested array with unapproved host -> `RuntimeException`. |
| **URL Overrides**| Must parse to exact attributes above | Mismatched URL scheme/host/DB -> `RuntimeException`. |

---

## 6. FILESYSTEM TOCTOU RACE-CONDITION MITIGATION DESIGN

### 6.1 Honest Evaluation of PHP Filesystem API Limitations
In user-space PHP on POSIX systems, operations like `file_exists()`, `is_link()`, followed by `file_put_contents()` or `copy()` are **not atomic**. A window exists between checking a path and operating on it (Time-of-Check to Time-of-Use, or TOCTOU). Standard PHP functions (`copy`, `rename`, `unlink`) follow symlinks by default and do not accept `O_NOFOLLOW` flags directly in high-level APIs.

### 6.2 Multi-Layer Defense-in-Depth Mitigations
To minimize TOCTOU exploitability during shadow restore media testing:

1. **Private Sandbox Ownership & Restrictive Permissions (`0700`):**
   - The test sandbox is created under a dedicated private directory:
     ```php
     $sandboxRoot = sys_get_temp_dir() . '/stockmate_shadow_restore_' . bin2hex(random_bytes(8));
     mkdir($sandboxRoot, 0700, true);
     chmod($sandboxRoot, 0700);
     ```
   - On a multi-user OS, mode `0700` prevents other local unprivileged processes from reading, creating, or replacing directory entries inside the sandbox root, eliminating concurrent symlink swaps by third parties.
2. **Safe Atomic File Creation via `O_NOFOLLOW` / `O_EXCL` Streams:**
   - Where individual files are created, low-level stream contexts or POSIX file descriptors are preferred over blind `file_put_contents()`:
     ```php
     // Mode 'x' specifies O_CREAT | O_EXCL: fails if file or symlink already exists
     $fp = @fopen($targetFile, 'xb');
     if ($fp === false) {
         throw new PathSecurityException("File already exists or symlink race detected at: {$targetFile}");
     }
     ```
3. **Post-Write Canonical Verification (Immediate Path Revalidation):**
   - Immediately after writing or copying a file, the real path of the created file is inspected:
     ```php
     $realCreated = realpath($targetFile);
     if ($realCreated === false || is_link($targetFile) || !str_starts_with($realCreated, $canonicalRoot . DIRECTORY_SEPARATOR)) {
         @unlink($targetFile);
         throw new PathSecurityException("CRITICAL POST-WRITE BREACH: File resolved outside sandbox: {$targetFile}");
     }
     ```
4. **Concurrent Path-Tampering Test Fixtures:**
   - Sub-Gate 3.3.6A will include a dedicated test fixture that simulates concurrent symlink creation in a race condition, verifying that the combination of `0700` permissions, `O_EXCL` flags, and post-write revalidation detects and aborts the attack cleanly.

---

## 7. UPDATED SUB-GATE 3.3.6A SCOPE & DELIVERABLES

Sub-Gate 3.3.6A is strictly restricted to establishing the isolated shadow testing infrastructure and security guard verification. It contains **zero restore execution**.

### Sub-Gate 3.3.6A Scope of Work
1. **Docker Compose Shadow Specification:**
   Author `docker/docker-compose.shadow.yml` defining `digital_inventory_pos_shadow_mysql` and `digital_inventory_pos_shadow_runner` exclusively on `stockmate_shadow_net`.
2. **Host-Side Verification Script:**
   Author `scripts/verify_shadow_environment.sh` to inspect container and network boundaries from the host without granting Docker socket access to the container.
3. **`TestDatabaseGuard` Multi-Attribute Hardening:**
   Implement multi-attribute conjunctive validation in `tests/TestDatabaseGuard.php`.
4. **Guard Isolation Unit Tests:**
   Add unit tests in `tests/Unit/DatabaseIsolationGuardTest.php` covering the complete multi-attribute decision matrix.
5. **Path Security Helper & TOCTOU Mitigations:**
   Implement `tests/Support/ShadowPathSecurity.php` with 6-step path canonicalization, `0700` sandbox generation, and `O_EXCL` stream checks.
6. **Zero Restore Execution:**
   No data restore, media extraction, or failure injection will take place in Sub-Gate 3.3.6A.

---

## 8. EXPLICIT STATEMENT: IMPLEMENTATION HAS NOT STARTED

**This document represents Phase 1.8 planning and technical specification only.**
- **No application source code has been modified.**
- **No test files have been altered.**
- **No Docker containers, networks, or volumes have been created, modified, or started.**
- **No database connections have been opened to any database.**
- **Sub-Gate 3.3.6A has NOT been started, authorized, or executed.**
- Execution has stopped. Awaiting explicit user review and formal authorization.
