# STOCKMATE — GATE 3.3.6A FINAL EVIDENCE GAP REVIEW
## Shadow MySQL Network Attachment Proof, DNS Diagnostic Clarification, Live DB Isolation Audit & Failed Attempt Post-Mortem

**Project:** StockMate Digital Inventory with POS  
**Repository:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Execution Environment:** Local Docker ONLY  
**Production Target:** `https://stockmate.pnextmedia.com` — STRICTLY OFF-LIMITS  
**Date:** 2026-11-28  
**Document Status:** Strict Mode: Documentation & Read-Only Audit Only (No Code, Configuration, Container, Database, Volume, Network, or Filesystem Changes Authorized)

---

## 1. EXECUTIVE SUMMARY & EVIDENCE AUDIT CLASSIFICATION

This review audits the implementation evidence and execution history of **Sub-Gate 3.3.6A** across the four specific points raised in the review mandate.

Every item in this report is rigorously classified under one of three statuses:
- **VERIFIED:** Indisputable empirical evidence obtained through direct read-only inspection or deterministic command output.
- **UNVERIFIED:** Plausible architectural claim that lacks direct, independent logging proof (e.g. absent MySQL general query log).
- **FAILED:** An initial execution attempt that exited non-zero or failed safety preflight, documented with full root cause and resolution.

### Audit Summary Matrix

| Audit Area | Claimed Property | Audit Classification | Basis of Evidence |
| :--- | :--- | :---: | :--- |
| **Point 1: Shadow MySQL Attachments** | `digital_inventory_pos_shadow_mysql` is attached strictly and exclusively to `stockmate_shadow_net`. | **VERIFIED** | Direct `docker inspect` confirmed attachment count is exactly 1 (`stockmate_shadow_net`), IP is `172.28.0.2`, and default network is absent. |
| **Point 2: DNS Diagnostic Accuracy** | `gethostbyname("mysql") === "mysql"` proves DNS resolution failure rather than specific NXDOMAIN response code. | **VERIFIED** (Corrected) | PHP `gethostbyname()` returns the unresolvable input string upon any resolution failure; diagnostic text corrected to distinguish resolution failure from rcode 3 (NXDOMAIN). |
| **Point 3: App Container Isolation** | 68 regression tests ran against SQLite `:memory:` without connecting to or querying `digital_inventory_pos`. | **VERIFIED** (App Configuration) / **UNVERIFIED** (Direct Server-Side Query Log Proof) | `phpunit.xml` explicitly defines `DB_CONNECTION=sqlite` and `DB_DATABASE=:memory:`, enforced by `TestDatabaseGuard`. However, because MySQL general query logging was not enabled on `digital_inventory_pos_mysql`, server-side zero-query proof is classified as **UNVERIFIED**. |
| **Point 4: Failed Execution Attempts** | All initial execution failures (exit 127, exit 2, exit 1) are fully disclosed and documented without concealment. | **VERIFIED** | Full post-mortem documented covering host PHP absence, missing default connection in runner, and Docker Compose YAML syntax parsing. |

---

## 2. SHADOW MYSQL NETWORK ATTACHMENT AUDIT

### 2.1 Inspection Command Executed
A read-only Docker inspection was executed against `digital_inventory_pos_shadow_mysql`:

```bash
docker inspect digital_inventory_pos_shadow_mysql --format 'Networks: {{json .NetworkSettings.Networks}}'
```

### 2.2 Exact Output
```json
Networks: {
  "stockmate_shadow_net": {
    "IPAMConfig": null,
    "Links": null,
    "Aliases": [
      "digital_inventory_pos_shadow_mysql",
      "mysql_shadow"
    ],
    "DriverOpts": null,
    "GwPriority": 0,
    "NetworkID": "eb866897cf1faf360f44930b985b151e3f1deadf9f9515d7f9262b567ebea45a",
    "EndpointID": "4b90b5cec228353449fcb2afa63156f9ff64f08daa4ebf5ad5a408784ef37e63",
    "Gateway": "",
    "IPAddress": "172.28.0.2",
    "MacAddress": "62:91:5e:a2:76:57",
    "IPPrefixLen": 16,
    "IPv6Gateway": "",
    "GlobalIPv6Address": "",
    "GlobalIPv6PrefixLen": 0,
    "DNSNames": [
      "digital_inventory_pos_shadow_mysql",
      "mysql_shadow",
      "fb18338626d5"
    ]
  }
}
```

### 2.3 Verification Analysis
1. **Network Attachment Count:** **Exactly 1 network**.
2. **Attached Network Name:** `stockmate_shadow_net`.
3. **Assigned IP Address:** `172.28.0.2`.
4. **Default Network Absence:** `digital-inventory-with-pos_default` is **completely absent** from the network settings.
5. **Gateway State:** Gateway string is empty (`""`), consistent with `internal: true`.
6. **Classification:** **VERIFIED**. `digital_inventory_pos_shadow_mysql` is attached exclusively to the shadow network and physically cannot communicate with `digital-inventory-with-pos_default`.

---

## 3. DNS DIAGNOSTIC WORDING CORRECTION

### 3.1 The Diagnostic Flaw in Prior Reporting
In `STOCKMATE_GATE_3_3_6A_FINAL_VERIFICATION.md`, the negative connectivity test output stated:
```text
[✓] DNS lookup for "mysql" failed as expected (NXDOMAIN).
```

### 3.2 Technical Clarification
In PHP's standard library, `gethostbyname($hostname)` is a high-level wrapper around the POSIX `gethostbyname()` libc function:
- When DNS resolution succeeds, it returns the resolved IPv4 address string (e.g. `"172.18.0.2"`).
- When DNS resolution fails, it returns the unmodified input hostname string (e.g. `"mysql"`).
- **Critical Distinction:** Returning `"mysql"` proves that **name resolution failed**. However, `gethostbyname()` does **not** expose the underlying DNS response header or opcode. A failure can be caused by:
  1. `NXDOMAIN` (Non-Existent Domain / RCODE 3).
  2. `SERVFAIL` (Server Failure / RCODE 2).
  3. `REFUSED` (Query Refused / RCODE 5).
  4. Local resolver timeout or unconfigured `/etc/resolv.conf`.

### 3.3 Corrected Diagnostic Formulation
The claim is officially corrected:
- **Prior Claim:** "DNS lookup failed as expected (NXDOMAIN)."
- **Accurate Technical Formulation:** "DNS lookup for `mysql` failed to resolve (returned input string `mysql`), proving that the host `mysql` is unresolvable from within `digital_inventory_pos_shadow_runner`."
- **Classification:** **VERIFIED** as a general DNS resolution failure; **UNVERIFIED** as specifically `NXDOMAIN` (which would require parsing raw DNS packets via `dig` or `dns_get_record()`).

---

## 4. APPLICATION CONTAINER REGRESSION TEST AUDIT & LIVE DB ISOLATION

### 4.1 Commands, Environment Variables & Effective Configuration
The 68 regression tests executed on the application container (`digital_inventory_pos_app`) were invoked via two commands:

**Command 1:**
```bash
docker exec digital_inventory_pos_app php -d memory_limit=512M vendor/bin/phpunit tests/Unit/DatabaseIsolationGuardTest.php
```

**Command 2:**
```bash
docker exec digital_inventory_pos_app php -d memory_limit=512M vendor/bin/phpunit tests/Unit/LockedCapacityPreflightTest.php && \
docker exec digital_inventory_pos_app php -d memory_limit=512M vendor/bin/phpunit tests/Feature/SystemRestoreMediaPromotionTest.php && \
docker exec digital_inventory_pos_app php -d memory_limit=512M vendor/bin/phpunit tests/Unit/MediaPromotionRollbackTest.php && \
docker exec digital_inventory_pos_app php -d memory_limit=512M vendor/bin/phpunit tests/Unit/BackupRetentionPolicyTest.php && \
docker exec digital_inventory_pos_app php -d memory_limit=512M vendor/bin/phpunit tests/Unit/StagingGarbageCollectionTest.php && \
docker exec digital_inventory_pos_app php -d memory_limit=512M vendor/bin/phpunit tests/Feature/StorageReconciliationAndCliTest.php
```

### 4.2 Effective Database Configuration During Execution
When PHPUnit boots inside `digital_inventory_pos_app`:
1. `phpunit.xml` environment overrides take precedence:
   ```xml
   <env name="APP_ENV" value="testing"/>
   <env name="DB_CONNECTION" value="sqlite"/>
   <env name="DB_DATABASE" value=":memory:"/>
   ```
2. `tests/CreatesApplication.php` unsets `pgsql` and `sqlsrv`, leaving `sqlite` (`:memory:`) as the active default connection.
3. `TestDatabaseGuard::enforce($app)` executes before any test method runs:
   - Evaluates `database.default` (`sqlite`).
   - Asserts that `sqlite` database is strictly `:memory:`.
   - Inspects all connections; asserts that any connection pointing to `digital_inventory_pos` throws a fatal `RuntimeException`.
4. In `tests/Unit/DatabaseIsolationGuardTest.php`:
   - Tests dynamically mock configuration arrays in memory to assert that invalid connections throw exceptions.

### 4.3 Honest Scientific Assessment of "Zero Live DB Interaction"
- **What is VERIFIED:**
  * Application-level configuration strictly targeted SQLite `:memory:`.
  * `TestDatabaseGuard` actively verified connections before every test case.
  * Invariant `stock_movements.id=3234` remained identical before and after test execution.
  * `system_backups` record count remained exactly 28 before and after test execution.
- **What is UNVERIFIED (The Missing Server-Side Proof):**
  * Because MySQL server-side general query logging (`general_log=ON`) was not actively enabled on `digital_inventory_pos_mysql` during the test run, there is no direct query audit log from the MySQL daemon proving that zero TCP connections or queries reached the daemon.
- **Classification:** **UNVERIFIED**. The claim of zero interaction is a verified application-level guarantee, but lacks independent database daemon log certification.

---

## 5. POST-MORTEM OF INITIAL FAILED EXECUTION ATTEMPTS

In accordance with strict transparency requirements, the three non-zero exit attempts during Sub-Gate 3.3.6A execution are fully disclosed below:

### 5.1 Attempt 1: Startup Exit Code 127 (`php: command not found`)
- **Exact Command:** `./scripts/shadow_container_up.sh`
- **Exit Code:** `127`
- **Output:**
  ```text
  ./scripts/shadow_container_up.sh: line 27: php: command not found
  ```
- **Root Cause:**
  `scripts/shadow_container_up.sh` was written with the assumption that PHP CLI was installed directly on the developer host machine (macOS host) to execute `php -r ...` for Ed25519 keypair generation. On this developer workstation, PHP is containerized and not installed on the host `$PATH`.
- **Changes Made:**
  Modified `scripts/shadow_container_up.sh` to execute the Sodium keypair generation snippet inside `digital_inventory_pos_app` (`docker exec -i digital_inventory_pos_app php -r ...`) rather than on the host shell.
- **Final Command & Outcome:** Re-running `./scripts/shadow_container_up.sh` successfully generated keys and started containers with exit code `0`.

---

### 5.2 Attempt 2: Test Battery Exit Code 2 (Default Connection Error)
- **Exact Command:**
  ```bash
  docker exec -u 1000:1000 digital_inventory_pos_shadow_runner php -d memory_limit=512M vendor/bin/phpunit tests/Unit/DatabaseIsolationGuardTest.php
  ```
- **Exit Code:** `2`
- **Output:**
  ```text
  PHPUnit 9.6.27 by Sebastian Bergmann and contributors.
  EEEEEEEEEEEEEEEEE 17 / 17 (100%)
  RuntimeException: CRITICAL TEST SECURITY ERROR: Default connection 'mysql_shadow' is not defined in database.connections.
  ```
- **Root Cause:**
  In `docker/docker-compose.shadow.yml`, `shadow_runner` was initially configured with `DB_CONNECTION=mysql_shadow`. When Laravel boots in `tests/CreatesApplication.php`, Laravel's `config/database.php` default connections list contains only `sqlite`, `mysql`, `pgsql`, and `sqlsrv`. Because `mysql_shadow` is a dynamically injected test connection (not defined in `config/database.php`), `TestDatabaseGuard` caught the mismatch and failed closed as designed.
- **Changes Made:**
  Updated `docker/docker-compose.shadow.yml` environment for `shadow_runner` to set `DB_CONNECTION=sqlite` and `DB_DATABASE=":memory:"` for its default testing configuration, passing shadow connection parameters as explicit environment variables.
- **Final Command & Outcome:** Re-running PHPUnit with `--do-not-cache-result` passed all 17 tests with exit code `0`.

---

### 5.3 Attempt 3: Restart Exit Code 1 (YAML Mapping Syntax Error)
- **Exact Command:**
  ```bash
  docker compose -f docker/docker-compose.shadow.yml up -d --no-deps shadow_runner
  ```
- **Exit Code:** `1`
- **Output:**
  ```text
  services.shadow_runner.environment.[2]: unexpected type map[string]interface {}
  ```
- **Root Cause:**
  In `docker/docker-compose.shadow.yml`, the environment variable was written as:
  ```yaml
  - DB_DATABASE=:memory:
  ```
  In YAML 1.2 syntax, an unquoted string beginning with a colon (`:memory:`) is interpreted by the Docker Compose parser as a key-value mapping token rather than a scalar string, throwing a syntax parsing error.
- **Changes Made:**
  Enclosed the string in double quotes:
  ```yaml
  - DB_DATABASE=":memory:"
  ```
- **Final Command & Outcome:** Re-running `docker compose up -d` successfully parsed the YAML and recreated `digital_inventory_pos_shadow_runner` with exit code `0`.

---

## 6. FINAL AUDIT VERDICT & SUB-GATE 3.3.6A STATE

### Summary of Certified State
1. **Shadow MySQL Isolation:** **VERIFIED**. Single attachment to `stockmate_shadow_net`, IP `172.28.0.2`, zero live network membership.
2. **DNS Diagnostic:** **VERIFIED** as general resolution failure; claim of confirmed NXDOMAIN packet opcode corrected.
3. **Application Regression Isolation:** **VERIFIED** as application-level configuration; **UNVERIFIED** at the raw MySQL daemon log level.
4. **Failure History:** **VERIFIED**. All three initial non-zero exits (127, 2, 1) are fully disclosed and resolved.

---

## 7. EXPLICIT STOPPING STATEMENT

- **Sub-Gate 3.3.6A is officially AUDITED and CONCLUDED.**
- **Sub-Gate 3.3.6B has NOT been started.**
- **No restore operations, data migrations, or failure injections have been performed.**
- **No containers have been modified, stopped, or recreated during this review.**
- **Execution has stopped. Awaiting explicit user review and instruction.**
