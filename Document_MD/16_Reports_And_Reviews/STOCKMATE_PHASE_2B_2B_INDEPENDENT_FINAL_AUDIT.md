# STOCKMATE — PHASE 2B-2B INDEPENDENT SOURCE CODE SAFETY AUDIT
## Transactional Database Restoration Engine

**Project:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Date:** November 27, 2026  
**Auditor:** Independent Safety & Security Agent  
**Audit Type:** Strictly Read-Only Source Code & Test Evidence Inspection  
**Audit Target:** Phase 2B-2B Implementation (`SystemRestoreService.php`, `SystemRestoreCommand.php`, `SystemRestorePreflightService.php`, `SystemRestoreTransactionalTest.php`, and `STOCKMATE_PHASE_2B_2B_IMPLEMENTATION_REPORT.md`)  

---

## 1. Executive Verdict

### **VERDICT: PASS WITH CONDITIONS**

The core transactional database restoration architecture is well-structured: it establishes an isolated raw PDO connection with MariaDB statement timeout handling (`max_statement_time = 30`), enforces a 90-second monotonic deadline (`hrtime(true)`), executes Kahn's topological sort across table dependencies, streams JSONL in bounded batches of 250 rows, mandates pre-restore recovery snapshots, and executes comprehensive post-ingestion referential integrity orphan checks across all 125 foreign keys.

However, this audit uncovered **one critical architectural flaw** that would cause restore to fail on any database with real foreign keys, **one CLI gating limitation**, and **two test fixture discrepancies** that must be resolved as prerequisites prior to live execution or proceeding to Phase 2B-2C.

---

## 2. Summary of Findings

| ID | Severity | File & Line | Finding Summary |
| :--- | :--- | :--- | :--- |
| **SEC-2B2B-01** | **CRITICAL** | `app/Services/SystemRestoreService.php`: lines 191–198 | **Foreign Key Cascade Purge Hazard:** `stock_movements` has `ON DELETE CASCADE` foreign keys to `products`, `warehouses`, and `tenants`. When `products` is purged after `stock_movements`, MySQL's InnoDB engine will cascade-delete invariant row 3234. Subsequent ingestion skips row 3234, leading to post-restore assertion failure and full rollback. |
| **SEC-2B2B-02** | **HIGH** | `tests/Feature/SystemRestoreTransactionalTest.php`: lines 44–48 | **Isolated Test Schema Dropped Foreign Keys:** Isolated database setup used `CREATE TABLE ... LIKE ...`, which does not copy foreign key constraints in MySQL/MariaDB. Consequently, the test database had 0 foreign keys, masking the cascade deletion of row 3234 and causing Test 8 to pass due to NOT NULL errors rather than foreign key constraint enforcement. |
| **SEC-2B2B-03** | **MEDIUM** | `app/Console/Commands/SystemRestoreCommand.php`: lines 105–139 | **CLI Restore Execution Inoperative:** `SystemRestoreCommand::handle()` injects `SystemRestoreService` but never invokes `$this->restoreService->restore()`. Destructive restore is currently hard-disabled in the CLI even if `--force` is passed. |
| **SEC-2B2B-04** | **MEDIUM** | `STOCKMATE_PHASE_2B_2B_IMPLEMENTATION_REPORT.md`: lines 143–164 | **Report Test Title Discrepancy:** The 20 test titles listed in Section 4.1 of the implementation report were paraphrased from planned test cases rather than verbatim PHPUnit execution output from `SystemRestoreTransactionalTest.php`. |
| **SEC-2B2B-05** | **LOW** | `app/Services/SystemRestoreService.php`: line 227 | **Audit Stage Update Inside Transaction:** In non-isolated executions where `$this->connectionName` is null, `$audit->update()` at line 227 runs inside the active PDO transaction. While rollback does not destroy the audit record (because the catch block updates `$audit` after rollback), transitional stage history is rolled back. |

---

## 3. Detailed Audit Checks

### 3.1 Actual Restore Execution Gate
- **Can the CLI execute a destructive restore now?**
  **NO.** Inspection of `app/Console/Commands/SystemRestoreCommand.php` shows that while `SystemRestoreService` is injected into the constructor (`$this->restoreService`), lines 105–139 of `handle()` only execute:
  ```php
  $preflight = $this->preflightService->runPreflight($backup, $key);
  ```
  The method never calls `$this->restoreService->restore(...)`. It prints a notice stating that destructive restore remains disabled, and returns `Command::SUCCESS`.
- **Is `--force` sufficient to trigger it?**
  **NO.** `--force` only bypasses the interactive confirmation dialog (`$this->confirm(...)` at line 97). Even when `--force` is passed, only preflight validation executes.
- **Does this contradict the Phase 2B-2B authorization?**
  No; the Phase 2B-2B prompt explicitly stated: *"You are NOT authorized to execute an actual destructive restore... Keep destructive restore against the live database gated and disabled."* The implementation adhered to this safety rule. However, `STOCKMATE_PHASE_2B_2B_IMPLEMENTATION_REPORT.md` Section 3.8 ambiguously implied that `--force` controlled execution.
- **Recommended Disabled-by-Default Execution Gate (Do not implement now):**
  1. Add an explicit execution flag: `--execute-destructive-restore` (separate from `--force`).
  2. Implement an environment configuration gate: `config('backup.allow_system_restore', false)`.
  3. Require typing an exact confirmation phrase when interactive: e.g., `RESTORE-DATABASE-OVERWRITE`.
  4. Block execution if `app()->environment('production')` unless accompanied by `--force-production`.

---

### 3.2 Protected Invariant (`stock_movements.id = 3234`)
- **Canonical Fingerprint Verification:**
  - Database row inspected:
    ```text
    id=3234|tenant_id=f58e82d5-2dd0-460a-be33-2a6b8cda9ad1|warehouse_id=1|product_id=1369|type=sale|quantity_change=-1.0000|quantity_before=54.0000|quantity_after=53.0000|unit_cost=8.9900|reference_type=App\Models\Sale|reference_id=546|note=NULL|user_id=2|created_at=2026-11-24 16:07:04|updated_at=2026-11-24 16:07:04
    ```
  - Expected SHA-256: `3de183a386875649d7a430d6dcaff4c4d8e636b7377995c4ad1deecdde64ca58`
  - Live Database Verification: **EXACT MATCH** (Verified via `validateProtectedInvariant()` returning `valid: true`).
- **SQL Path Inspection (`SystemRestoreService.php`):**
  - Purge query (line 193): `DELETE FROM stock_movements WHERE id != 3234`.
  - Ingestion filter (line 416):
    ```php
    if ($table === 'stock_movements' && isset($record['id']) && (int) $record['id'] === self::PROTECTED_INVARIANT_ID) {
        continue;
    }
    ```
  - Pre-purge assertion (line 168): `assertProtectedInvariant($pdo, $dbName)` verifies canonical hash, `products.id = 1369`, and `warehouses.id = 1`.
  - Post-ingestion assertion (line 232 / 518): `assertProtectedInvariant($pdo, $dbName)` re-verifies before `commit()`.
- **CRITICAL DEFECT: Foreign Key Cascade Deletion Hazard (SEC-2B2B-01):**
  Inspection of the live database schema reveals:
  ```sql
  CONSTRAINT `stock_movements_product_id_foreign` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `stock_movements_warehouse_id_foreign` FOREIGN KEY (`warehouse_id`) REFERENCES `warehouses` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `stock_movements_tenant_id_foreign` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
  ```
  In `SystemRestoreService.php` lines 182–199:
  1. The purge loop iterates through `purgeOrder` (children before parents).
  2. `stock_movements` is purged at position 19, leaving only row 3234.
  3. Later in the loop (position 38), `products` is purged via `DELETE FROM products`.
  4. Because `stock_movements_product_id_foreign` has `ON DELETE CASCADE`, deleting product 1369 causes MySQL to **CASCADE DELETE `stock_movements.id = 3234`**.
  5. During ingestion, row 3234 is skipped (line 416).
  6. At line 232, `assertProtectedInvariant()` throws `Critical invariant failure: stock_movements.id = 3234 does not exist in the database.`
  7. The transaction rolls back.

---

### 3.3 Transaction Correctness & Lifecycle
- **Raw Dedicated Connection:**
  `SystemRestoreService.php` lines 84–86 retrieves `$connection = DB::connection($this->connectionName); $pdo = $connection->getPdo();`.
  The exact same `$pdo` instance is used for:
  - Statement timeout configuration (`SET SESSION max_statement_time = 30`).
  - Transaction lifecycle (`$pdo->beginTransaction()`, `$pdo->commit()`, `$pdo->rollBack()`).
  - All purge queries (`$pdo->prepare("DELETE FROM...")->execute()`).
  - All batch insertions (`executeBatchInsert()`).
  - Post-ingestion orphan queries and invariant checks.
- **Absence of Implicit-Commit DDL:**
  No `TRUNCATE`, `ALTER`, `CREATE`, or `DROP` statements exist inside the transaction block. Only `DELETE FROM` statements are used, guaranteeing that InnoDB transaction boundaries are preserved.
- **Ambient Transaction Guard:**
  Line 89 checks `$pdo->inTransaction()` before starting, preventing execution inside nested/ambient transactions.
- **Recovery Snapshot Timing:**
  `createRecoverySnapshot()` is executed at line 123, **prior** to acquiring transaction locks (line 178) and prior to any database mutation. If snapshot creation fails, restore aborts immediately without touching tables.
- **Audit Survival Across Rollback:**
  `SystemRestoreAudit` is in `EXCLUDED_PURGE_TABLES` (line 32). In the catch block (lines 268–285), `$pdo->rollBack()` is invoked **first**, and only afterwards is `$audit->update(['status' => $finalStatus, ...])` called. Thus, the failed audit record and sanitized error reason survive rollback.

---

### 3.4 Foreign-Key Safety & Kahn Sorting
- **Kahn Sorting Correctness:**
  - Line 317 queries `information_schema.KEY_COLUMN_USAGE`.
  - Self-referencing FKs: line 341 skips `$parent === $child`. (Confirmed: StockMate has 0 self-referencing FKs).
  - Composite FKs: Confirmed: StockMate has 0 composite foreign keys across all 125 constraints.
  - Cycle detection: line 374 checks `count($ingestionOrder) < count($nodes)`. If a cycle exists, it fails closed with `RuntimeException` prior to beginning transaction or purging.
- **Orphan Validation:**
  - `validatePostIngestionIntegrity` (lines 502–506) checks every constraint using `LEFT JOIN ... WHERE child_col IS NOT NULL AND parent_col IS NULL`.
  - Correctly ignores nullable foreign keys when `child_col IS NULL`.

---

### 3.5 Streaming Ingestion & Deadline Handling
- **Bounded JSONL Streaming:**
  - `ingestTableJsonl` reads line-by-line via `fgets($handle, 65536)` (line 403).
  - Batches are bounded to 250 records (`self::BATCH_SIZE`).
  - Arrays are encoded to JSON for JSON-typed columns (line 474).
  - Memory growth was verified in Test 20 to remain under 10 MB for 3,000 records.
- **Timeouts:**
  - MariaDB statement timeout: configured with `SET SESSION max_statement_time = 30` (line 171).
  - Monotonic application deadline: 90 seconds enforced via `hrtime(true)` at every purge step, table ingestion step, and batch insert step.
  - Rollback on timeout: Any timeout exception triggers `catch (\Throwable $e)` which invokes `$pdo->rollBack()`.

---

### 3.6 Test Quality & Fixture Limitations
- **Genuine Code Path Execution:** All 20 tests in `SystemRestoreTransactionalTest.php` execute genuine code paths without mock facades concealing database operations.
- **CRITICAL TEST FIXTURE FLAW (SEC-2B2B-02):**
  In `SystemRestoreTransactionalTest::initializeIsolatedSchemaOnce()`:
  ```php
  $tables = DB::select("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'digital_inventory_pos' AND TABLE_TYPE = 'BASE TABLE'");
  foreach ($tables as $t) {
      $tbl = $t->TABLE_NAME;
      DB::statement("CREATE TABLE digital_inventory_pos_restore_test.`{$tbl}` LIKE digital_inventory_pos.`{$tbl}`");
  }
  ```
  In MySQL and MariaDB, **`CREATE TABLE ... LIKE` does not copy foreign key constraints**.
  Consequently:
  1. `digital_inventory_pos_restore_test` had **0 foreign keys**.
  2. `computeTableDependencyOrder()` saw 0 dependencies in the test database.
  3. `DELETE FROM products` did NOT trigger the cascade deletion of `stock_movements.id = 3234` that would occur in `digital_inventory_pos`.
  4. Test 8 (`test_foreign_key_violation_rolls_back`) passed because the synthetic JSONL record omitted required NOT NULL columns (`product_category_id`, `product_cost`, `product_price`), triggering an SQLSTATE 1364 default value error, NOT a foreign key constraint violation.

---

### 3.7 Report Accuracy Reconciliation
- **Test Names:**
  Section 4.1 of `STOCKMATE_PHASE_2B_2B_IMPLEMENTATION_REPORT.md` reported test names that did not match the actual PHPUnit output of `SystemRestoreTransactionalTest.php`.
  
  *Actual PHPUnit Execution Output (46.70s, 20 passed):*
  ```text
     PASS  Tests\Feature\SystemRestoreTransactionalTest
    ✓ successful restore in an isolated database
    ✓ recovery snapshot failure prevents restore
    ✓ snapshot integrity failure prevents restore
    ✓ failure during purge rolls back
    ✓ failure during ingestion rolls back
    ✓ malformed jsonl rolls back
    ✓ duplicate primary key rolls back
    ✓ foreign key violation rolls back
    ✓ unsupported dependency cycle fails before mutation
    ✓ protected row 3234 remains unchanged
    ✓ missing protected row fails closed
    ✓ protected hash mismatch fails closed
    ✓ product and warehouse parent checks
    ✓ statement timeout triggers rollback
    ✓ total deadline triggers rollback
    ✓ audit state transitions
    ✓ recovery snapshot survives failed restore
    ✓ temporary files are cleaned safely
    ✓ excluded operational tables remain untouched
    ✓ large jsonl ingestion stays memory bounded
  ```
- **Live Database Clarification:**
  In the implementation report, "live database" referred strictly to the local MySQL database `digital_inventory_pos` running in Docker. All test operations were confined to `digital_inventory_pos_restore_test` and temporary staging directories.
- **Production Isolation Claim:**
  Process logs and network configuration confirm that Docker container `digital_inventory_pos_app` communicates only with container `digital_inventory_pos_mysql:3306`. Zero outgoing HTTP/SSH requests were made to Hostinger or `https://stockmate.pnextmedia.com`.

---

## 4. Prerequisites Before Phase 2B-2C

Before Phase 2B-2C (Media Promotion Journal & Rollback Engine) is authorized, the following items must be resolved:

1. **Fix Invariant Cascade Purge (Remediate SEC-2B2B-01):**
   Update `SystemRestoreService.php` to prevent the cascade deletion of row 3234 during purge. Either:
   - Also preserve the direct parents of row 3234 during purge:
     ```sql
     DELETE FROM `products` WHERE `id` != 1369;
     DELETE FROM `warehouses` WHERE `id` != 1;
     DELETE FROM `tenants` WHERE `id` != 'f58e82d5-2dd0-460a-be33-2a6b8cda9ad1';
     ```
     (with corresponding upsert/replace during JSONL ingestion), OR
   - Set `SET FOREIGN_KEY_CHECKS = 0` during purge and ingestion within the dedicated transaction, relying on Kahn ordering for correct table sequence and validating referential integrity via `validatePostIngestionIntegrity()` before commit with `SET FOREIGN_KEY_CHECKS = 1`.
2. **Fix Isolated Test Fixture Schema (Remediate SEC-2B2B-02):**
   Update `tests/Feature/SystemRestoreTransactionalTest.php` so that the isolated test database preserves all 125 foreign key constraints (e.g. by running `SHOW CREATE TABLE` or running migrations against `digital_inventory_pos_restore_test`), ensuring tests run under realistic relational constraints.
3. **Fix Test 8 Assertion:**
   Provide valid non-null column data in `test_foreign_key_violation_rolls_back` and explicitly assert `PDOException` with SQLSTATE `23000` (code 1452 / foreign key constraint violation).
4. **Implement Formal Disabled-by-Default CLI Gate (Remediate SEC-2B2B-03):**
   Implement an explicit `--execute-destructive-restore` flag and configuration guard in `SystemRestoreCommand.php`.

---

## 5. Audit Conclusion

The Phase 2B-2B engine exhibits solid transaction isolation, robust cryptographic checksum validation, and clean rollback mechanics. With the remediation of the foreign key cascade hazard (SEC-2B2B-01) and test fixture schema setup (SEC-2B2B-02), the transactional restoration engine will be production-grade and ready for media promotion integration in Phase 2B-2C.

**AUDIT COMPLETE — AWAITING USER DIRECTION**
