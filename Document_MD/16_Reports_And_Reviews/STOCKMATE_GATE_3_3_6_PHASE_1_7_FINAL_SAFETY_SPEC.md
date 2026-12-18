# STOCKMATE — GATE 3.3.6 PHASE 1.7 FINAL SAFETY SPECIFICATION
## Strict Non-Live Isolation, Dedicated Shadow Networking, Fail-Closed Multi-Attribute Guard & Safe Path Canonicalization

**Project:** StockMate Digital Inventory with POS  
**Repository:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Execution Environment:** Local Docker ONLY  
**Production Target:** `https://stockmate.pnextmedia.com` — STRICTLY OFF-LIMITS  
**Date:** 2026-11-28  
**Document Status:** Strict Mode: Documentation Only (Planning Phase — No Code, Database, Container, Network, or Filesystem Changes Authorized)

---

## 1. CORRECTION SUMMARY

This document supersedes `STOCKMATE_GATE_3_3_6_PHASE_1_6_FINAL_SAFETY_SPEC.md` and implements the five mandatory safety corrections required by the Phase 1.7 safety review:

1. **Elimination of All Live Process-List and Connection Verification:**
   - In Phase 1.6, Check 5 proposed executing `SHOW PROCESSLIST` against `digital_inventory_pos_mysql` to prove zero test connections. This has been **completely removed**.
   - Under no circumstances will test harnesses, preflight scripts, or verification suites establish any connection—read-only or otherwise—to `digital_inventory_pos_mysql` or the database `digital_inventory_pos`.
   - Proof of isolation is enforced purely through **static Docker network topology separation, container identity inspection, and fail-closed application guard assertions**.
2. **Dedicated Docker Shadow Network Architecture:**
   - Corrected container vs host endpoint distinction:
     * **Inside the application test runner (`digital_inventory_pos_app`):** The shadow database endpoint is **strictly `mysql_shadow:3306`**.
     * **On the developer host (outside Docker):** The optional external mapped port is `127.0.0.1:3307`.
     * The application container must **never** attempt to connect to `127.0.0.1:3307` (which routes to the container's own loopback interface and fails).
   - Designed a dedicated Docker bridge network (`stockmate_shadow_net`) that connects `digital_inventory_pos_shadow_mysql` exclusively to `digital_inventory_pos_app`. The live MySQL container (`digital_inventory_pos_mysql`) remains isolated on `digital-inventory-with-pos_default` and does **not** join `stockmate_shadow_net`.
3. **Hardened Multi-Attribute `TestDatabaseGuard` Allowlisting:**
   - Rather than validating only database names and generic hostnames, an approved shadow connection is valid **only when every single connection attribute matches simultaneously**:
     * `driver === 'mysql'`
     * `host === 'mysql_shadow'`
     * `port === 3306` (or unset, defaulting to 3306)
     * `database === 'digital_inventory_pos_shadow_test'`
     * `username === 'shadow_tester'`
   - Any deviation, unknown configuration, nested read/write override, or `DATABASE_URL` discrepancy fails closed immediately with a fatal `RuntimeException`.
4. **Safe Canonicalization for Non-Existent Destination Paths:**
   - Eliminated reliance on naive `realpath($dest) ?: $dest`.
   - Implemented a rigorous 6-step path canonicalization algorithm that resolves the nearest existing parent directory, validates that no existing component is a symlink, canonicalizes the parent, reconstructs the planned subpaths, and verifies strict containment within the canonical sandbox root prior to every file write, copy, or unlink.
5. **Preservation of All Immutable Safety Constraints:**
   - Zero live database connections.
   - Zero automatic `DROP DATABASE` or Docker volume destruction in PHPUnit.
   - Zero modifications, renames, moves, or deletions of historical backup archives.
   - Decoupled store restore media refactoring and scheduler modifications into separate future gates.
   - Invariant `stock_movements.id=3234` remains completely untouched with canonical SHA-256 `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`.

---

## 2. DEDICATED DOCKER NETWORK ARCHITECTURE

### 2.1 Topology & Network Separation Model

```
+-----------------------------------------------------------------------------------------------------------------------+
|                                                   LOCAL DOCKER HOST                                                   |
|                                                                                                                       |
|   +-------------------------------------------------------------+                                                     |
|   | DEFAULT NETWORK: digital-inventory-with-pos_default         |                                                     |
|   |                                                             |                                                     |
|   |  Container: digital_inventory_pos_mysql                     |                                                     |
|   |  Image: mysql:8.0                                           |                                                     |
|   |  Aliases: mysql, digital_inventory_pos_mysql                |                                                     |
|   |  IP Range: 172.18.0.0/16                                    |                                                     |
|   |  Database: digital_inventory_pos (LIVE DEV - UNTOUCHED)     |                                                     |
|   |  Host Port Forwarding: 127.0.0.1:3306 -> 3306               |                                                     |
|   +-------------------------------------------------------------+                                                     |
|                                  ▲                                                                                    |
|                                  │ (Normal Dev Traffic)                                                               |
|   +---------------------------------------------------------------------------------------------------------------+   |
|   | APPLICATION CONTAINER: digital_inventory_pos_app                                                              |   |
|   |                                                                                                               |   |
|   |  Interfaces:                                                                                                  |   |
|   |    eth0 -> digital-inventory-with-pos_default (Normal app serving)                                            |   |
|   |    eth1 -> stockmate_shadow_net (Dedicated Test Runner interface)                                             |   |
|   |                                                                                                               |   |
|   |  Test Connection Endpoint: mysql_shadow:3306                                                                  |   |
|   |  (Resolves strictly via stockmate_shadow_net DNS; CANNOT resolve or route to live mysql via shadow endpoint) |   |
|   +---------------------------------------------------------------------------------------------------------------+   |
|                                  │                                                                                    |
|                                  │ (Shadow Restore Test Traffic ONLY)                                                 |
|                                  ▼                                                                                    |
|   +-------------------------------------------------------------+                                                     |
|   | ISOLATED SHADOW NETWORK: stockmate_shadow_net               |                                                     |
|   |                                                             |                                                     |
|   |  Container: digital_inventory_pos_shadow_mysql             |                                                     |
|   |  Image: mysql:8.0                                           |                                                     |
|   |  Aliases: mysql_shadow                                      |                                                     |
|   |  IP Range: 172.28.0.0/16 (Isolated subnet)                  |                                                     |
|   |  Database: digital_inventory_pos_shadow_test (DISPOSABLE)   |                                                     |
|   |  User: shadow_tester                                        |                                                     |
|   |  Host Port Forwarding (Host-side only): 127.0.0.1:3307      |                                                     |
|   |                                                             |                                                     |
|   |  ISOLATION GUARANTEE: digital_inventory_pos_mysql is NOT    |                                                     |
|   |  a member of stockmate_shadow_net. No direct packet routing |                                                     |
|   |  between containers is physically possible.                 |                                                     |
|   +-------------------------------------------------------------+                                                     |
+-----------------------------------------------------------------------------------------------------------------------+
```

### 2.2 Endpoint & DNS Resolution Rules
1. **Application-Container Context (`digital_inventory_pos_app`):**
   - The test runner inside the application container accesses the shadow database via **`mysql_shadow:3306`**.
   - Docker's embedded DNS server (`127.0.0.11`) on `stockmate_shadow_net` resolves `mysql_shadow` strictly to the private IP of `digital_inventory_pos_shadow_mysql`.
   - **Prohibited:** `digital_inventory_pos_app` must **never** configure `127.0.0.1:3307` or `localhost:3307` as the database host. Within container network namespaces, `127.0.0.1` refers to `digital_inventory_pos_app` itself, resulting in instant connection refusal.
2. **Host-Side Context (Developer Workstation):**
   - Direct host inspection (e.g. GUI tools like TablePlus or host CLI `mysql -h 127.0.0.1 -P 3307`) uses `127.0.0.1:3307`.
3. **Network Attachment Specification (Design Only):**
   - When Sub-Gate 3.3.6A is eventually authorized, `docker/docker-compose.shadow.yml` will define the custom network:
     ```yaml
     networks:
       stockmate_shadow_net:
         name: stockmate_shadow_net
         driver: bridge
     ```
   - The application container will attach to `stockmate_shadow_net` without altering `digital_inventory_pos_mysql`. The live database container remains strictly isolated from `stockmate_shadow_net`.

---

## 3. EXACT APPROVED SHADOW CONNECTION CONFIGURATION

To eliminate ambiguity, a shadow database connection configured in Laravel (`config/database.php` or dynamic runtime config) is approved by `TestDatabaseGuard` **if and only if** it satisfies the exact, narrow specification below:

```php
[
    'driver'    => 'mysql',
    'host'      => 'mysql_shadow',
    'port'      => 3306,
    'database'  => 'digital_inventory_pos_shadow_test',
    'username'  => 'shadow_tester',
    'password'  => env('SHADOW_DB_PASSWORD', 'shadow_test_secret'),
    'charset'   => 'utf8mb4',
    'collation' => 'utf8mb4_unicode_ci',
    'prefix'    => '',
    'strict'    => true,
    'engine'    => null,
]
```

### Prohibited Configuration Variants
Any of the following configurations will immediately trigger a fatal `RuntimeException` in `TestDatabaseGuard`:
- `host` set to `mysql`, `127.0.0.1`, `localhost`, or any IP address.
- `port` set to `3307` (when running inside `digital_inventory_pos_app`) or any port other than `3306`.
- `database` set to `digital_inventory_pos`, `digital_inventory_pos_restore_test`, or any name other than `digital_inventory_pos_shadow_test`.
- `username` set to `root`, `digital_inventory_pos`, or anything other than `shadow_tester`.
- Any nested `read` or `write` array defining unapproved hosts.
- Any `url` string resolving to an unapproved host or database name.

---

## 4. TESTDATABASEGUARD MULTI-ATTRIBUTE SECURITY MATRIX

### 4.1 Multi-Attribute Validation Rules

`TestDatabaseGuard::validateSingleConnection()` will be hardened from single-attribute allowlisting to a strict **Multi-Attribute Conjunctive Validator**.

```
                CONNECTION CONFIGURATION EVALUATION
                               │
                               ▼
        ┌─────────────────────────────────────────────┐
        │ Is driver === 'sqlite'?                     │
        └─────────────────────────────────────────────┘
                 │                           │
          YES    │                           │ NO
                 ▼                           ▼
        ┌───────────────────┐       ┌─────────────────────────────────┐
        │ Is database       │       │ Is driver === 'mysql'?          │
        │ strictly :memory:?│       └─────────────────────────────────┘
        └───────────────────┘                │               │
            │           │             YES    │               │ NO
        YES │           │ NO                 ▼               ▼
            ▼           ▼           ┌─────────────────┐  ┌────────────┐
          ALLOW     FATAL THROW     │ Multi-Attribute │  │ FATAL      │
                                    │ Matrix Match    │  │ THROW      │
                                    └─────────────────┘  └────────────┘
```

### 4.2 Security Decision Matrix

| Test Connection Name | Driver | Host | Port | Database | Username | Nested Read/Write | Guard Verdict | Guard Action |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- | :---: | :--- |
| `mysql_shadow` | `mysql` | `mysql_shadow` | `3306` | `digital_inventory_pos_shadow_test` | `shadow_tester` | None (or matches) | **APPROVED** | Permitted for shadow restore tests. |
| `mysql` (Default Dev) | `mysql` | `mysql` | `3306` | `digital_inventory_pos` | `root` | N/A | **PROHIBITED** | **FATAL THROW**: Development DB forbidden. |
| `mysql_shadow` (Wrong Host) | `mysql` | `127.0.0.1` | `3306` | `digital_inventory_pos_shadow_test` | `shadow_tester` | None | **PROHIBITED** | **FATAL THROW**: Host must be `mysql_shadow`. |
| `mysql_shadow` (Wrong Port) | `mysql` | `mysql_shadow` | `3307` | `digital_inventory_pos_shadow_test` | `shadow_tester` | None | **PROHIBITED** | **FATAL THROW**: Container port must be `3306`. |
| `mysql_shadow` (Wrong User) | `mysql` | `mysql_shadow` | `3306` | `digital_inventory_pos_shadow_test` | `root` | None | **PROHIBITED** | **FATAL THROW**: User must be `shadow_tester`. |
| `mysql_shadow` (Wrong DB) | `mysql` | `mysql_shadow` | `3306` | `digital_inventory_pos_test` | `shadow_tester` | None | **PROHIBITED** | **FATAL THROW**: Database name mismatch. |
| `mysql_shadow` (Nested Read Leak) | `mysql` | `mysql_shadow` | `3306` | `digital_inventory_pos_shadow_test` | `shadow_tester` | `read.host = 'mysql'` | **PROHIBITED** | **FATAL THROW**: Nested host leak to live DB. |
| `mysql_shadow` (URL Override) | `mysql` | `mysql_shadow` | `3306` | `digital_inventory_pos_shadow_test` | `shadow_tester` | `url = 'mysql://...'` | **PROHIBITED** | **FATAL THROW**: URL host/DB mismatch. |

### 4.3 Dedicated Guard Isolation Unit Test Suite
When Sub-Gate 3.3.6A is implemented, `tests/Unit/DatabaseIsolationGuardTest.php` will be augmented with dedicated tests covering:
1. `test_guard_approves_valid_shadow_connection()`
2. `test_guard_rejects_shadow_connection_with_wrong_host()`
3. `test_guard_rejects_shadow_connection_with_wrong_port()`
4. `test_guard_rejects_shadow_connection_with_wrong_username()`
5. `test_guard_rejects_shadow_connection_with_wrong_database()`
6. `test_guard_rejects_shadow_connection_with_nested_read_write_tampering()`
7. `test_guard_rejects_shadow_connection_with_malicious_database_url_override()`

---

## 5. SAFE PATH CANONICALIZATION ALGORITHM (FOR NON-EXISTENT DESTINATIONS)

### 5.1 The Danger of `realpath($destination) ?: $destination`
When a file or nested directory has not yet been created, `realpath($destination)` returns `false`. A naive fallback to raw `$destination` allows unvalidated strings containing path traversal (`../`) or nested symlinks in existing parents to bypass containment checks.

### 5.2 Six-Step Canonicalization & Containment Algorithm
Every service handling media staging, promotion, quarantine, or rollback must execute the following deterministic algorithm:

```php
/**
 * Assert that a proposed destination path (which may or may not exist)
 * resolves strictly within the approved canonical sandbox root.
 *
 * @param string $destination Proposed destination path
 * @param string $sandboxRoot Approved sandbox root directory
 * @return string Reconstructed, canonicalized absolute path
 * @throws PathSecurityException
 */
function assertSafeCanonicalPath(string $destination, string $sandboxRoot): string
{
    // 1. Resolve and verify canonical sandbox root
    $canonicalRoot = realpath($sandboxRoot);
    if ($canonicalRoot === false || !is_dir($canonicalRoot)) {
        throw new PathSecurityException("CRITICAL: Sandbox root directory does not exist or is invalid: {$sandboxRoot}");
    }

    // 2. Reject null bytes and raw path traversal sequences immediately
    if (str_contains($destination, "\0") || str_contains($destination, '..')) {
        throw new PathSecurityException("CRITICAL: Path traversal or null-byte detected in destination: {$destination}");
    }

    // 3. Normalize directory separators and split into components
    $normalized = str_replace(['\\', '/'], DIRECTORY_SEPARATOR, $destination);
    
    // 4. Walk upward to locate the nearest existing ancestor directory
    $current = $normalized;
    $missingSegments = [];

    while (!file_exists($current)) {
        $parent = dirname($current);
        if ($parent === $current) {
            // Reached filesystem root without finding existing parent
            throw new PathSecurityException("CRITICAL: Destination has no existing ancestor directory: {$destination}");
        }
        $missingSegments[] = basename($current);
        $current = $parent;
    }

    // 5. Inspect existing ancestor chain: reject symlinks at every component
    $existingAncestor = $current;
    $checkPath = $existingAncestor;
    while ($checkPath !== dirname($checkPath)) {
        if (is_link($checkPath)) {
            throw new PathSecurityException("CRITICAL: Symlink detected in existing path component: {$checkPath}");
        }
        $checkPath = dirname($checkPath);
    }

    $canonicalAncestor = realpath($existingAncestor);
    if ($canonicalAncestor === false) {
        throw new PathSecurityException("CRITICAL: Unable to resolve canonical ancestor: {$existingAncestor}");
    }

    // 6. Reconstruct proposed path from canonical ancestor + missing segments
    $reconstructed = $canonicalAncestor;
    while (!empty($missingSegments)) {
        $reconstructed .= DIRECTORY_SEPARATOR . array_pop($missingSegments);
    }

    // 7. Strict containment assertion
    if (!str_starts_with($reconstructed, $canonicalRoot . DIRECTORY_SEPARATOR)) {
        throw new PathSecurityException(
            "CRITICAL BOUNDARY ESCAPE: Destination path '{$reconstructed}' escapes sandbox root '{$canonicalRoot}'"
        );
    }

    return $reconstructed;
}
```

### 5.3 Double-Check Rule
Before executing `file_put_contents()`, `copy()`, `rename()`, or `unlink()`, the target path must be validated via `assertSafeCanonicalPath()`:
1. **At Preflight / Planning Time:** When calculating staging directories and manifests.
2. **Immediately at Execution Time:** Inside `MediaPromotionEngine` right before the filesystem operation is invoked.

---

## 6. REVISED FAIL-CLOSED PREFLIGHT SEQUENCE (ZERO LIVE DB QUERIES)

The revised preflight sequence executes entirely without opening a connection to `digital_inventory_pos_mysql` or the database `digital_inventory_pos`:

```
 [TEST EXECUTION INITIATION]
              │
              ▼
 [STAGE 1: TestDatabaseGuard Enforce]
              │ - Global inspection of config('database.connections')
              │ - Verify default connection is SQLite :memory: or approved test DB
              │ - Assert digital_inventory_pos is NEVER present in connections
              ▼
 [STAGE 2: Multi-Attribute Shadow Connection Audit]
              │ - Inspect 'mysql_shadow' connection parameters:
              │     * driver === 'mysql'
              │     * host === 'mysql_shadow' (Port 3306)
              │     * database === 'digital_inventory_pos_shadow_test'
              │     * username === 'shadow_tester'
              │ - Assert zero nested read/write host overrides
              │ - Assert zero DATABASE_URL environment discrepancies
              ▼
 [STAGE 3: Docker Container Identity & Network Topology Inspection]
              │ - Verify running container identity via Docker API / environment:
              │     * Target container name == 'digital_inventory_pos_shadow_mysql'
              │     * Assigned network == 'stockmate_shadow_net'
              │ - Assert digital_inventory_pos_mysql is NOT on stockmate_shadow_net
              │ - (ZERO database queries executed against live container)
              ▼
 [STAGE 4: Filesystem Sandbox Path Containment]
              │ - Generate randomized sandbox root: sys_get_temp_dir() . '/stockmate_shadow_restore_*'
              │ - Assert canonicalRoot starts with sys_get_temp_dir()
              │ - Assert canonicalRoot does NOT intersect /var/www/html/public/uploads
              │ - Assert canonicalRoot does NOT intersect /var/www/html/storage
              ▼
 [STAGE 5: RestoreWriterLock Exclusive Acquisition]
              │ - Assert RestoreWriterLock is unheld
              │ - Acquire exclusive lock for shadow restore test UID
              ▼
 [PROCEED TO SHADOW RESTORE TEST FIXTURE]
```

---

## 7. EXACT SUB-GATE 3.3.6A SCOPE & ACCEPTANCE CRITERIA

Sub-Gate 3.3.6A is strictly restricted to establishing the isolated shadow testing infrastructure and security guard verification. It contains **zero restore execution**.

### 7.1 Scope of Work for Sub-Gate 3.3.6A
1. **Docker Compose Shadow Specification:**
   Author `docker/docker-compose.shadow.yml` defining:
   - Service `mysql_shadow` (`digital_inventory_pos_shadow_mysql`) using image `mysql:8.0`.
   - Dedicated network `stockmate_shadow_net` (driver: bridge).
   - Dedicated user `shadow_tester` with privileges restricted to `digital_inventory_pos_shadow_test.*`.
   - Host port mapping `127.0.0.1:3307:3306` (host-side only).
2. **`TestDatabaseGuard` Multi-Attribute Hardening:**
   Implement conjunctive validation in `tests/TestDatabaseGuard.php` enforcing exact attribute matches for `mysql_shadow`.
3. **Database Guard Unit Test Suite:**
   Add comprehensive test coverage in `tests/Unit/DatabaseIsolationGuardTest.php` exercising the complete multi-attribute decision matrix.
4. **Filesystem Sandbox Safety Helper:**
   Implement `assertSafeCanonicalPath()` in `tests/Support/ShadowPathSecurity.php` and verify it with unit tests covering non-existent paths, parent symlinks, and path traversal attempts.
5. **Dedicated Container Lifecycle Scripts:**
   Provide manual host-side scripts (`scripts/shadow_container_up.sh`, `scripts/shadow_container_down.sh`) requiring explicit container name checks before stopping or removing volumes.

### 7.2 Acceptance Criteria for Sub-Gate 3.3.6A
- [ ] `TestDatabaseGuard` approves valid `mysql_shadow` configuration matching all 5 attributes.
- [ ] `TestDatabaseGuard` rejects every deviation (wrong host, port 3307 inside container, wrong user, wrong DB, nested read/write, URL override) with fatal exceptions.
- [ ] `TestDatabaseGuard` continues to block `digital_inventory_pos` unconditionally.
- [ ] `assertSafeCanonicalPath()` correctly resolves non-existent subpaths within sandbox and rejects parent symlinks / `../` escapes.
- [ ] Live development database `digital_inventory_pos` and container `digital_inventory_pos_mysql` remain 100% uncontacted.
- [ ] Invariant `stock_movements.id=3234` canonical SHA-256 remains verified.
- [ ] All unit tests pass with exit code `0`.

---

## 8. EXPLICIT STATEMENT: IMPLEMENTATION HAS NOT STARTED

**This document represents Phase 1.7 planning and technical specification only.**
- **No application source code has been modified.**
- **No test files have been altered.**
- **No Docker containers, networks, or volumes have been created, modified, or started.**
- **No database connections have been opened to any database.**
- **Sub-Gate 3.3.6A has NOT been started, authorized, or executed.**
- Execution has stopped. Awaiting explicit user review and formal authorization.
