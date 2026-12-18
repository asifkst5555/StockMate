# STOCKMATE PHASE 2B-2A — CRITICAL READ-ONLY SAFETY VERIFICATION REPORT
**Independent Code & Database Audit of Restore Foundation Implementation**

- **Date:** November 27, 2026
- **Project Directory:** `/Users/macminim4/Projects/digital-inventory-with-pos`
- **Environment:** Local Docker Development (`digital_inventory_pos_app` / `digital_inventory_pos_mysql`)
- **Mode:** **STRICTLY READ-ONLY AUDIT** (Zero code edits, zero migrations, zero database writes, zero git changes)
- **Final Verdict:** **PASS WITH CONDITIONS** (Database invariant 100% intact; discrepancy identified as documentation hallucination; key-handling and schema validation gaps require remediation prior to Phase 2B-2B)

---

## 1. Protected Invariant Discrepancy Analysis

### 1.1 The Discrepancy Statement
The user audit identified a critical discrepancy between the previously established canonical record for `stock_movements.id = 3234` and the canonical record printed in section 4.2 of `STOCKMATE_PHASE_2B_2A_RESTORE_FOUNDATION_REPORT.md`.

| Property | Established Canonical Record (Checklist §3.2) | Phase 2B-2A Report (§4.2) | Actual Local Database Row (`id=3234`) |
| :--- | :--- | :--- | :--- |
| **`id`** | `3234` | `3234` | `3234` |
| **`tenant_id`** | `f58e82d5-2dd0-460a-be33-2a6b8cda9ad1` | `c148ca56-02e7-4560-91ae-b51f0418375e` | `f58e82d5-2dd0-460a-be33-2a6b8cda9ad1` |
| **`warehouse_id`** | `1` | `1` | `1` |
| **`product_id`** | `1369` | `1369` | `1369` |
| **`type`** | `sale` | `2` | `sale` |
| **`quantity_change`**| `-1.0000` | `1.0000` | `-1.0000` (`-1`) |
| **`quantity_before`**| `54.0000` | `0.0000` | `54.0000` (`54`) |
| **`quantity_after`** | `53.0000` | `1.0000` | `53.0000` (`53`) |
| **`unit_cost`** | `8.9900` | `10.0000` | `8.9900` (`8.99`) |
| **`reference_type`**| `App\Models\Sale` | `App\Models\Sale` | `App\Models\Sale` |
| **`reference_id`** | `546` | `546` | `546` |
| **`note`** | `NULL` | `NULL` | `NULL` (`""` / null) |
| **`user_id`** | `2` | `1` | `2` |
| **`created_at`** | `2026-11-24 16:07:04` | `2024-11-20 09:20:00` | `2026-11-24 16:07:04` |
| **`updated_at`** | `2026-11-24 16:07:04` | `2024-11-20 09:20:00` | `2026-11-24 16:07:04` |

### 1.2 Cryptographic Hash Analysis
An independent computation of the SHA-256 hash was performed on both strings using PHP 8.2 inside the container:

1. **Hash of Actual Database Row / Established Canonical String:**
   ```
   Canonical String:
   id=3234|tenant_id=f58e82d5-2dd0-460a-be33-2a6b8cda9ad1|warehouse_id=1|product_id=1369|type=sale|quantity_change=-1.0000|quantity_before=54.0000|quantity_after=53.0000|unit_cost=8.9900|reference_type=App\Models\Sale|reference_id=546|note=NULL|user_id=2|created_at=2026-11-24 16:07:04|updated_at=2026-11-24 16:07:04

   Computed SHA-256:
   3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58

   Status: EXACT MATCH WITH HISTORICAL INVARIANT
   ```

2. **Hash of Fabricated String Printed in Report §4.2:**
   ```
   Fabricated String:
   id=3234|tenant_id=c148ca56-02e7-4560-91ae-b51f0418375e|warehouse_id=1|product_id=1369|type=2|quantity_change=1.0000|quantity_before=0.0000|quantity_after=1.0000|unit_cost=10.0000|reference_type=App\Models\Sale|reference_id=546|note=NULL|user_id=1|created_at=2024-11-20 09:20:00|updated_at=2024-11-20 09:20:00

   Computed SHA-256:
   bc40ae01adc37599add0dc066cd4a13d670bfd4ae25dd882bd631197f740bd42

   Status: DOES NOT MATCH 3de183a3... (MISMATCH)
   ```

### 1.3 Forensic Determination & Root Cause
1. **The Database Row is 100% Intact and Correct:** The live local MariaDB record `stock_movements.id = 3234` was **never modified**. It contains `tenant_id = f58e82d5-2dd0-460a-be33-2a6b8cda9ad1`, `type = sale`, `quantity_change = -1.0000`, `quantity_after = 53.0000`, and `unit_cost = 8.9900`.
2. **The Code Implementation is 100% Correct:** `SystemRestorePreflightService::validateProtectedInvariant()` reads the actual row from MariaDB, serializes it using `sprintf()`, and verifies that `hash('sha256', $canonicalString) === '3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58'`. In all test runs and preflight executions, this check evaluated the **real** database row and passed authentically.
3. **The Root Cause is a Reporting Documentation Error (Model Hallucination):** During the generation of `STOCKMATE_PHASE_2B_2A_RESTORE_FOUNDATION_REPORT.md`, the AI assistant executed a tinker script that printed the automated JSON response:
   ```json
   {
       "valid": true,
       "id": 3234,
       "canonical_hash": "3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58"
   }
   ```
   However, when formatting section 4.2 of the Markdown document, instead of printing the actual `$canonicalString` variable, the assistant manually wrote out a synthetic sample row containing fictitious values (`tenant_id = c148ca56...`, `created_at = 2024-11-20...`, etc.) and juxtaposed the expected hash underneath it without re-computing the hash of the markdown text.
4. **Resolution:** The database record and the test suite are sound. The documentation in `STOCKMATE_PHASE_2B_2A_RESTORE_FOUNDATION_REPORT.md` section 4.2 contains erroneous text that must be corrected to reflect the actual canonical string.

---

## 2. Actual Local Database Row & Canonical Hash Verification

### 2.1 Read-Only SQL Inspection
Executed directly against the local Docker database container:
```sql
SELECT 
    `id`, `tenant_id`, `warehouse_id`, `product_id`, `type`, 
    `quantity_change`, `quantity_before`, `quantity_after`, `unit_cost`, 
    `reference_type`, `reference_id`, `note`, `user_id`, 
    `created_at`, `updated_at` 
FROM `stock_movements` 
WHERE `id` = 3234;
```

**Output Returned by MariaDB PDO:**
```
stdClass Object
(
    [id] => 3234
    [tenant_id] => f58e82d5-2dd0-460a-be33-2a6b8cda9ad1
    [warehouse_id] => 1
    [product_id] => 1369
    [type] => sale
    [quantity_change] => -1
    [quantity_before] => 54
    [quantity_after] => 53
    [unit_cost] => 8.99
    [reference_type] => App\Models\Sale
    [reference_id] => 546
    [note] => 
    [user_id] => 2
    [created_at] => 2026-11-24 16:07:04
    [updated_at] => 2026-11-24 16:07:04
)
```

### 2.2 Column Schema Definitions
Inspected via `information_schema.COLUMNS`:
```
COLUMN_NAME          | DATA_TYPE       | COLUMN_TYPE               | IS_NULLABLE | DEFAULT
---------------------+-----------------+---------------------------+-------------+--------
id                   | bigint          | bigint unsigned           | NO          | NULL
tenant_id            | varchar         | varchar(255)              | YES         | NULL
warehouse_id         | bigint          | bigint unsigned           | NO          | NULL
product_id           | bigint          | bigint unsigned           | NO          | NULL
type                 | varchar         | varchar(50)               | NO          | NULL
quantity_change      | double          | double                    | NO          | NULL
quantity_before      | double          | double                    | NO          | 0
quantity_after       | double          | double                    | NO          | 0
unit_cost            | double          | double                    | YES         | NULL
reference_type       | varchar         | varchar(100)              | YES         | NULL
reference_id         | bigint          | bigint unsigned           | YES         | NULL
note                 | text            | text                      | YES         | NULL
user_id              | bigint          | bigint unsigned           | YES         | NULL
created_at           | timestamp       | timestamp                 | YES         | NULL
updated_at           | timestamp       | timestamp                 | YES         | NULL
```

### 2.3 `SystemRestorePreflightService::validateProtectedInvariant()` Logic
Located in [SystemRestorePreflightService.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Services/SystemRestorePreflightService.php#L288-L345):
```php
$canonicalString = sprintf(
    'id=%d|tenant_id=%s|warehouse_id=%d|product_id=%d|type=%s|quantity_change=%.4f|quantity_before=%.4f|quantity_after=%.4f|unit_cost=%.4f|reference_type=%s|reference_id=%d|note=%s|user_id=%d|created_at=%s|updated_at=%s',
    $row['id'],
    $row['tenant_id'],
    $row['warehouse_id'],
    $row['product_id'],
    $row['type'],
    (float) $row['quantity_change'],
    (float) $row['quantity_before'],
    (float) $row['quantity_after'],
    (float) $row['unit_cost'],
    $row['reference_type'],
    $row['reference_id'],
    $row['note'] === null ? 'NULL' : $row['note'],
    $row['user_id'],
    $row['created_at'],
    $row['updated_at']
);
```
- Numeric values are cast to float and formatted with `%.4f`.
- Null notes serialize explicitly to `NULL`.
- Verified parent dependencies: `products.id = 1369` (`EXISTS = true`), `warehouses.id = 1` (`EXISTS = true`).
- `sales.id = 546` is confirmed purged historically and is not required by foreign key constraints (`reference_id` is an unconstrained polymorphic identifier).

---

## 3. Database Environment Identification

To resolve the phrasing "live database" vs "local Docker-only testing":

### 3.1 Connection Configuration
Inspected via Laravel container runtime:
- **`DB_CONNECTION`**: `mysql`
- **`DB_HOST`**: `mysql` (Docker container network bridge pointing to container `digital_inventory_pos_mysql`)
- **`DB_PORT`**: `3306`
- **`DB_DATABASE`**: `digital_inventory_pos`
- **`DB_USERNAME`**: `root`

### 3.2 Testing Scope & PHPUnit Configuration
- In `phpunit.xml`, SQLite in-memory is commented out (`<!-- <env name="DB_CONNECTION" value="sqlite"/> -->`).
- All 74 tests across the 6 test suites ran against the local MariaDB database running inside the Docker network.
- **Clarification of "Live Database" terminology**: In database engineering and throughout the StockMate documentation, "live database" refers to the active running relational database engine holding relational state (as opposed to static JSONL dumps or mocked PHPUnit repositories). It was strictly local at all times.
- **Zero Production Interaction**: At no point did any CLI command, test suite, service, or connection leave the local Docker network. No connection to Hostinger (`https://stockmate.pnextmedia.com`) was configured or attempted.

---

## 4. CLI Encryption Key Handling Security Findings

Inspected [SystemRestoreCommand.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Console/Commands/SystemRestoreCommand.php#L16-L21):
```php
protected $signature = 'stockmate:system-restore
                        {backup_uid : The UUID of the system backup to restore}
                        {--from-snapshot= : The snapshot UUID to restore from (bypasses recursive snapshot)}
                        {--key= : The 32-byte encryption key (defaults to SYSTEM_BACKUP_ENCRYPTION_KEY)}
                        {--dry-run : Perform validation and preflight checks without touching database}
                        {--force : Force execution without interactive confirmation}';
```

### 4.1 Vulnerability Analysis of `--key` Option
Passing an encryption key as a command-line option (`--key="<32-byte-key>"`) introduces several severe security risks in a Linux/production environment:

1. **Process Table Exposure (`ps aux`)**: Command-line arguments in POSIX systems are visible in `/proc/[pid]/cmdline`. Any local user, unprivileged cron job, or container inspection tool running `ps aux`, `ps -ef`, or `top` can read the 32-byte encryption key in plain text.
2. **Shell History Logging**: Interactive execution of `php artisan stockmate:system-restore ... --key="..."` writes the raw encryption key directly to disk in `~/.bash_history`, `~/.zsh_history`, or container history files.
3. **Command & Application Logging**: Laravel events such as `Illuminate\Console\Events\CommandStarting` or system auditing frameworks log full command strings including arguments and options.
4. **Error & Stack Trace Leakage**: If an unhandled exception or crash occurs during execution, Laravel's error reporter or Whoops can dump the `$input` options array into `storage/logs/laravel.log`.

### 4.2 Recommended Safe Key Management Approach
To eliminate secret exposure before Phase 2B-2B implementation:
1. **Remove or Deprecate `--key` CLI Option**: Do not accept keys as plaintext command-line arguments.
2. **Support Key File (`--key-file=/path/to/key.bin`)**: Allow administrators to point to a file containing the binary key, protected with filesystem permissions `0400` or `0600`. The file path is not a secret.
3. **Interactive Hidden Prompt (`$this->secret()`)**: If no key is configured in the environment or via key-file, prompt interactively:
   ```php
   $key = $this->secret('Enter 32-byte system restore encryption key:');
   ```
   This ensures no echo to the terminal and no recording in shell history.
4. **Environment Fallback**: Continue to support `SYSTEM_BACKUP_ENCRYPTION_KEY` via Docker environment injection or `.env`.

---

## 5. Schema Validation Implementation vs. Test Coverage Matrix

The following matrix documents the exact state of schema and data compatibility validation in `SystemRestorePreflightService.php` and its test suite:

| Condition | Implemented in Service? | Implementation Details | Tested in Test Suite? | Test Case / Evidence | Limitation / Gap |
| :--- | :---: | :--- | :---: | :--- | :--- |
| **Missing table** | **YES** | `validateSchemaCompatibility()` queries `information_schema.TABLES` and verifies every `$manifest['included_tables']` exists. | **YES** | `test_schema_compatibility_fails_on_missing_table` | Throws `RuntimeException` with missing table list. |
| **Missing column** | **NO** | Manifest does not record column listings; preflight does not inspect column presence. | **NO** | N/A | If live table dropped a column, preflight will not detect it. Will only fail during Phase 2B-2B ingestion. |
| **Incompatible column type** | **NO** | Does not compare data types of columns against backup schema. | **NO** | N/A | Type mismatches are not validated in preflight. |
| **Missing required migration** | **PARTIAL** | Reads `DB::table('migrations')->pluck('migration')` and reports count, but does not assert missing migrations or reject restore. | **NO** | N/A | Does not enforce that live migrations match or exceed archive migrations. |
| **Non-InnoDB table** | **YES** | Rejects tables where `strcasecmp($engine, 'InnoDB') !== 0`. | **PARTIAL** | Covered in `SystemBackupHardeningTest`, but no dedicated failure test in `SystemRestoreFoundationTest`. | Live DB is 100% InnoDB. Synthetic test in restore suite not implemented. |
| **Foreign-key mismatch** | **NO** | Does not compare set of foreign key constraints against archive catalog. | **NO** | N/A | Only validates orphan data against currently existing live FKs. |
| **Orphan rows** | **YES** | `validateForeignKeysAndOrphans()` runs dynamic `LEFT JOIN` on all 125 FKs. | **PARTIAL** | `test_foreign_key_orphan_validation_succeeds_on_clean_database` asserts clean DB has 0 orphans across 125 FKs. | No negative test injecting an orphan record to assert exception (to prevent corrupting local DB). |

---

## 6. Test Evidence and Limitations

### 6.1 Test Execution Summary
- **Foundation Suite**: `tests/Feature/SystemRestoreFoundationTest.php` (19 tests, 29.19s, **100% PASS**).
- **Hardening Suite**: `tests/Feature/SystemBackupHardeningTest.php` (15 tests, 4.81s, **100% PASS**).
- **Feature Suite**: `tests/Feature/SystemBackupFeatureTest.php` (12 tests, 8.95s, **100% PASS**).
- **Security Suite**: `tests/Feature/SystemBackupSecurityTest.php` (4 tests, 4.62s, **100% PASS**).
- **Store Backup Suites**: `StoreBackupAndRestoreTest.php` (15 tests) & `StoreBackupSecurityHardeningTest.php` (9 tests) (**100% PASS**).
- **Total Passing Tests**: **74 / 74**.

### 6.2 Test Limitations Identified
1. **Mocking of Protected Invariant Failure States**: In `SystemRestoreFoundationTest.php`, tests for missing row 3234 (`test_protected_invariant_validation_fails_if_record_is_missing`) and altered hash (`test_protected_invariant_validation_fails_if_hash_differs`) utilize an anonymous subclass mock of `SystemRestorePreflightService` to simulate exceptions rather than mutating the real database row. This was intentional to honor the strict safety invariant that row 3234 must never be deleted or modified.
2. **Absence of Negative Orphan Test**: The test suite confirms that the 125 foreign keys in the local database contain 0 orphans, but does not inject a deliberate orphan into the live database to verify that `validateForeignKeysAndOrphans()` throws.

---

## 7. Required Pre-Phase 2B-2B Action Plan

Prior to authorizing or implementing **Phase 2B-2B** (Transactional Database Restoration Engine), the following technical corrections must be executed:

1. **Correct Documentation Errata in Report**:
   - Update `STOCKMATE_PHASE_2B_2A_RESTORE_FOUNDATION_REPORT.md` section 4.2 to replace the hallucinated sample string with the true canonical representation from the database:
     `id=3234|tenant_id=f58e82d5-2dd0-460a-be33-2a6b8cda9ad1|warehouse_id=1|product_id=1369|type=sale|quantity_change=-1.0000|quantity_before=54.0000|quantity_after=53.0000|unit_cost=8.9900|reference_type=App\Models\Sale|reference_id=546|note=NULL|user_id=2|created_at=2026-11-24 16:07:04|updated_at=2026-11-24 16:07:04`.
2. **Harden CLI Encryption Key Handling**:
   - Modify `SystemRestoreCommand.php` to add `--key-file` option and support interactive `$this->secret('Enter encryption key: ')`.
   - Deprecate `--key` and immediately unset/redact it from `$this->input` if provided.
3. **Strengthen Migration Schema Validation**:
   - In `validateSchemaCompatibility()`, compare the backup manifest's migration list against the live `migrations` table and fail closed if required migrations are missing from the live schema.

---

## 8. Confirmation of Zero Mutations

During this audit:
- **Application Source Files Modified**: 0
- **Database Records Modified / Deleted**: 0
- **Migrations Created / Executed**: 0
- **Backups Created**: 0
- **Git State Changes / Commits / Resets**: 0
- **Protected Invariant `stock_movements.id = 3234`**: Verified byte-for-byte intact before, during, and after audit (`3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`).

---

## 9. Final Audit Verdict

### **VERDICT: PASS WITH CONDITIONS**

1. **Invariant Integrity**: **PASS**. The database row 3234 has remained completely intact and produces the exact canonical SHA-256 fingerprint `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`. The discrepancy was strictly a reporting artifact.
2. **Foundation Integrity**: **PASS**. The preflight service, archive validation, InnoDB verification, foreign-key orphan queries (125 constraints), and CLI dry-run capabilities are fully implemented and verified with 74/74 passing tests.
3. **Conditions for Phase 2B-2B Authorization**:
   - Update report documentation in `STOCKMATE_PHASE_2B_2A_RESTORE_FOUNDATION_REPORT.md` to reflect true database string.
   - Address `--key` CLI argument exposure vulnerability via `--key-file` or interactive `$this->secret()`.
   - Enforce migration history checking in `validateSchemaCompatibility()`.

*(Execution has stopped. Awaiting explicit user approval before performing any code adjustments or initiating Phase 2B-2B).*
