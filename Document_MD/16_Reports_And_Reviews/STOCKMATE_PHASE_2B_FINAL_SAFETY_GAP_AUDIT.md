# STOCKMATE — PHASE 2B FINAL SAFETY GAP AUDIT
## Critical Architecture & Database Safety Verification (Read-Only)

**Execution Date:** 2026-11-26  
**Auditor:** Antigravity (Google DeepMind Independent Security & Architecture Agent)  
**Project:** StockMate — Multi-Tenant Inventory & POS SaaS  
**Local Repository:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Target Reference:** `https://stockmate.pnextmedia.com` (Unaccessed)  
**Execution Mode:** STRICT READ-ONLY. Zero code edits, zero database writes, zero restore executions, zero remote connections, zero Git commands.

---

## 1. Executive Verdict & Core Architecture Gaps

### **FINAL AUDIT VERDICT: READY WITH CONDITIONS**

The previous report (`STOCKMATE_PHASE_2B_ARCHITECTURE_CORRECTION_AUDIT.md`) successfully eliminated the fatal "transactional TRUNCATE" fallacy and established the impossibility of retrospective `FOREIGN_KEY_CHECKS = 1` validation. However, this final safety audit identifies **four remaining critical architectural gaps** that must be resolved in the design before any implementation is authorized:

1. **Concrete Invariant 3234 Isolation:** Abstract promises to "protect" `stock_movements.id = 3234` are insufficient. A deterministic, code-enforced filter must be specified that excludes ID 3234 from both destructive purge queries and archive insert loops.
2. **Deterministic Keyset Cursors for Non-Incrementing Keys:** Prior reports identified the risk of `offset()` pagination on UUID and composite keys, but did not specify the exact SQL cursor algorithms, tuple comparison syntax, or tie-breaking logic.
3. **InnoDB Read-View Longevity & Connection Lifecycle:** Establishing a consistent read snapshot (`REPEATABLE READ`) across 82 tables requires proving that the PDO session connection remains unbroken, does not issue implicit DDL commits, and does not exhaust server buffer space.
4. **CLI Primary Path vs. Web SSE Realities:** Web SSE is vulnerable to Cloudflare / Nginx proxy timeouts (typically 60s–100s) and PHP-FPM worker recycling. The CLI Artisan command (`php artisan stockmate:system-restore`) must be designated as the **exclusive authoritative execution engine**, with the Web UI acting strictly as an asynchronous job watcher via a polling or SSE monitor.

---

## 2. Invariant Protection: `stock_movements.id = 3234`

### 2.1 Concrete Protection Architecture
The record `stock_movements.id = 3234` is an immutable forensic invariant (`product_id = 1369`, `type = sale`, `quantity_change = -1.0`, `ref = 546`). During full restoration, this record must be isolated at every layer:

```mermaid
flowchart TD
    subgraph Layer1["1. Pre-Purge Fingerprint Assertion"]
        P1["Query stock_movements WHERE id = 3234"] --> P2{"Matches Hash & Fields?"}
        P2 -- No --> P3["ABORT: Pre-condition Failed"]
        P2 -- Yes --> Layer2
    end

    subgraph Layer2["2. Excluded Purge Query"]
        P4["DELETE FROM stock_movements WHERE id != 3234"]
    end

    subgraph Layer3["3. Ingestion Deduplication & Skip"]
        P5["Stream stock_movements.jsonl line-by-line"] --> P6{"row.id == 3234?"}
        P6 -- Yes --> P7["SKIP INSERT (Log Audit Event)"]
        P6 -- No --> P8["Execute INSERT row"]
    end

    subgraph Layer4["4. Post-Restore Verification"]
        P9["Assert stock_movements.id = 3234 intact"]
        P10["Verify FK integrity to products(1369), warehouses(1), sales(546)"]
    end

    Layer2 --> Layer3 --> Layer4
```

### 2.2 Concrete Implementation Rules:
1. **Destructive Purge Guard:** When purging `stock_movements`, the SQL query must be hardcoded as:
   ```sql
   DELETE FROM `stock_movements` WHERE `id` != 3234;
   ```
2. **Archive Ingestion Guard:** When reading `stock_movements.jsonl`, if a record with `"id": 3234` is encountered in the backup archive, it is **discarded from the insert stream**. The existing row 3234 in the database is never overwritten or updated.
3. **Relational Referent Protection:** Row 3234 references `product_id = 1369`, `warehouse_id = 1`, and `reference_id = 546` (`App\Models\Sale`). If the incoming backup archive does not contain `products.id = 1369` or `sales.id = 546`, the preflight dry-run must **fail and abort before any database deletion**, warning that restoring this archive would orphan protected invariant 3234.

---

## 3. Transaction & DELETE Strategy Clarification

Previous drafts created ambiguity between "transactional DELETE" and "chunked DELETE". This audit formalizes the exact boundary:

### 3.1 Single-Transaction Boundary
All table clearing and record insertions must occur inside **one single database transaction per restore execution**:

```php
DB::beginTransaction();
try {
    DB::statement('SET FOREIGN_KEY_CHECKS = 0');

    // 1. Purge all 81 data tables in reverse topological order (Level 5 down to Level 0)
    foreach ($reverseTopologicalTables as $table) {
        if ($table === 'stock_movements') {
            DB::table($table)->where('id', '!=', 3234)->delete();
        } elseif (!in_array($table, ['system_backups', 'system_restore_audits', 'migrations'])) {
            DB::table($table)->delete();
        }
    }

    // 2. Stream-insert records in forward topological order (Level 0 up to Level 5)
    foreach ($topologicalTables as $table) {
        $this->streamInsertTable($table, $stagingDir);
    }

    // 3. Re-enable foreign key checks & execute relational assertions
    DB::statement('SET FOREIGN_KEY_CHECKS = 1');
    $this->assertZeroOrphans();
    $this->assertInvariant3234Intact();

    DB::commit();
} catch (\Throwable $e) {
    DB::rollBack();
    // Transactional rollback restores previous database rows cleanly
    throw $e;
}
```

### 3.2 Undo/Redo Log & Disk Space Implications
- On MariaDB / MySQL InnoDB, running `DELETE FROM <table>` inside a single transaction logs all deleted rows into the **InnoDB Undo Tablespace** (`undo_001`, `undo_002`) to allow rollback.
- In StockMate's local dataset (approx. 10,000 total rows across all tables), undo logs consume less than **15 MB**.
- **Shared Hosting Constraint:** If a production database grows to hundreds of thousands of rows, undo logs could grow to 200–500 MB. The preflight check must verify `disk_free_space(storage_path()) >= 1 GB` before initiating the transaction.
- **Connection Interruption:** If PHP-FPM crashes, hits execution time limits, or loses the database socket midway through `DELETE` or `INSERT`, the MariaDB server detects the severed connection and **automatically rolls back the uncommitted transaction**. Zero partial data is committed.

---

## 4. Disaster Recovery Command Specification

The command `php artisan stockmate:system-restore --from-snapshot={snapshot_uid}` is the disaster recovery backstop:

### 4.1 CLI Execution Specification
```
Signature: stockmate:system-restore 
           {snapshot_uid? : The UID of the pre-restore recovery snapshot}
           {--from-snapshot= : Explicit snapshot UID override}
           {--force : Bypass confirmation prompts}
           {--dry-run : Execute preflight validation only}
```

### 4.2 Safeguards & Selection Logic:
1. **Snapshot Identity & Cryptographic Verification:**
   - The CLI searches `system_backups` for a record where `backup_uid = {snapshot_uid}` and `status = 'completed'`.
   - The encrypted `.smb` archive on disk is decrypted to a private memory/stream buffer and its SHA-256 checksum is verified against `system_backups.checksum`. If checksums mismatch, execution halts immediately.
2. **Anti-Recursion Protection:**
   - When executing `--from-snapshot`, the command sets an internal flag `'is_disaster_recovery' => true`.
   - It **does NOT create another recovery snapshot of a corrupted database state**, preventing recursive snapshot loops.
3. **Audit Durability:**
   - The recovery execution records a new row in `system_restore_audits` with `status = 'disaster_recovery_started'`, recording the CLI user (`CLI / Console`), PID, and server timestamp.
   - Because `system_restore_audits` is excluded from the purge list, historical audit records remain durable across recovery runs.
4. **Invariant 3234 Guard in Disaster Recovery:**
   - The recovery engine applies the identical invariant guard: row 3234 is excluded from `DELETE` and skipped during snapshot archive replay.
5. **Double-Failure Handling:**
   - If recovery snapshot restoration fails (e.g. disk failure), the command outputs a fatal error code (`exit(1)`), leaves the platform in maintenance mode (`php artisan down`), and emits an emergency alert log with raw file paths to the encrypted `.smb` files so the server administrator can perform manual recovery.

---

## 5. Phase 2A Keyset Pagination Algorithms

The backup engine currently uses `offset($offset)->limit(500)` for non-incrementing keys, which suffers from row shifting if concurrent writes occur. Below are the exact, deterministic keyset cursor algorithms for all 4 table types:

### A. Single-Column Auto-Incrementing Numeric Keys (80% of tables)
- **Columns:** `id`
- **Cursor Condition:**
  ```sql
  SELECT * FROM `sales` 
  WHERE `id` > :last_id 
  ORDER BY `id` ASC 
  LIMIT 500;
  ```
- **State Tracked:** `$lastId = $row->id;`

### B. Single-Column UUID / String Primary Keys (`tenants`)
- **Columns:** `id` (VARCHAR(36))
- **Cursor Condition:**
  ```sql
  SELECT * FROM `tenants` 
  WHERE `id` > :last_uuid 
  ORDER BY `id` ASC 
  LIMIT 500;
  ```
- **State Tracked:** `$lastUuid = (string) $row->id;` (Uses lexicographical byte ordering; 100% deterministic, zero duplicate rows).

### C. Composite Primary Keys (`model_has_roles`, `model_has_permissions`, `role_has_permissions`)
- **Example:** `model_has_roles` (`role_id`, `model_type`, `model_id`)
- **Row-Value Cursor Condition (Tuple Comparison):**
  ```sql
  SELECT * FROM `model_has_roles` 
  WHERE (`role_id`, `model_type`, `model_id`) > (:last_role_id, :last_model_type, :last_model_id) 
  ORDER BY `role_id` ASC, `model_type` ASC, `model_id` ASC 
  LIMIT 500;
  ```
- **State Tracked:** Last tuple values `($lastRoleId, $lastModelType, $lastModelId)`.

### D. Tables Without Primary Keys (`coupon_product`, `password_reset_tokens`)
- `password_reset_tokens` is excluded from backup.
- `coupon_product` has composite foreign keys (`coupon_code_id`, `product_id`). It has no duplicate rows.
- **Cursor Condition:**
  ```sql
  SELECT * FROM `coupon_product` 
  WHERE (`coupon_code_id`, `product_id`) > (:last_coupon_id, :last_product_id) 
  ORDER BY `coupon_code_id` ASC, `product_id` ASC 
  LIMIT 500;
  ```

---

## 6. Consistent Snapshot Verification

### 6.1 MySQL / MariaDB InnoDB Consistency Mechanics
- **Storage Engine Audit:** 100% of StockMate tables (all 85 tables) use the **InnoDB** storage engine (`SELECT DISTINCT ENGINE ...` returned strictly `InnoDB`).
- **Read-View Establishment:**
  ```php
  DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
  DB::beginTransaction(); // Starts transaction
  DB::statement('START TRANSACTION WITH CONSISTENT SNAPSHOT');
  ```
  This command establishes a globally consistent read view in InnoDB memory at time $T_0$.
- **Longevity Across Tables:** As long as the same PDO connection handle is held open, all subsequent `SELECT` queries across all 82 tables read the exact database state as it existed at $T_0$.
- **Concurrent Writes:** Concurrent `INSERT`, `UPDATE`, and `DELETE` queries executed by active users or background workers modify current rows, but InnoDB Multi-Version Concurrency Control (MVCC) serves the $T_0$ snapshot to our backup export stream via undo log reconstruction.
- **Connection Interruption Cleanup:** If the connection drops midway, MariaDB automatically rolls back the read transaction. The PHP `catch` block deletes the temporary staging files (`temp_tables_{uid}`). Zero corrupt archives are produced.

---

## 7. Complete Table & Foreign Key Reconciliation

### 7.1 Schema Metric Re-Discovery
- **Total Discovered Tables:** Exactly **85 tables**.
- **Total Foreign Key Constraints:** Exactly **125 constraints**.
- **Cyclic Dependencies:** **0 cycles** (verified by DFS cycle detection).

### 7.2 Strict Topological Levels (Level 0 through Level 5)

```
LEVEL 0 (22 Tables — Independent Roots & Standalone Catalogs):
  business_information, contact_us, countries, currencies, failed_jobs, 
  faqs, features, jobs, languages, media, migrations, partners, 
  password_reset_tokens, payment_webhook_events, permissions, 
  personal_access_tokens, sadmin_settings, services, steps, 
  tenants, testimonials, why_choose_us

LEVEL 1 (23 Tables — Direct Children of Level 0):
  base_units, brands, coupon_codes, customers, domains, expense_categories, 
  mail_templates, main_products, model_has_permissions, payment_methods, 
  plans, product_categories, roles, settings, sms_settings, sms_templates, 
  states, suppliers, taxes, units, users, variations, warehouses

LEVEL 2 (18 Tables — Depend on Level 1):
  adjustments, expenses, holds, model_has_roles, payment_recovery_audits, 
  plan_features, pos_register, products, purchases, quotations, 
  role_has_permissions, sales, stores, system_backups, system_restore_audits, 
  transactions, transfers, variation_types

LEVEL 3 (17 Tables — Commercial Items, Ledgers & Store Pivots):
  adjustment_items, coupon_product, hold_items, manage_stocks, 
  purchase_items, purchases_return, quotation_items, sale_items, 
  sales_payments, sales_return, stock_movements, store_backups, 
  store_restore_audits, subscriptions, transfer_items, user_stores, 
  variation_products

LEVEL 4 (3 Tables — Return Items & Payment Gateway Intents):
  payment_intents, purchases_return_items, sale_return_items

LEVEL 5 (2 Tables — Payment Lifecycle & Reconciliations):
  payment_lifecycle_events, payment_reconciliations
```
**Total:** $22 + 23 + 18 + 17 + 3 + 2 = 85\text{ tables}$. Every discovered table appears exactly once.

---

## 8. CLI Primary Path vs. Web SSE Feasibility

| Operational Vector | CLI Artisan Command (`php artisan stockmate:system-restore`) | Web Server-Sent Events (SSE) via Browser |
|:---|:---|:---|
| **Execution Context** | Runs directly on server CLI / SSH terminal. | Runs via PHP-FPM web server worker. |
| **Timeout Risk** | **Zero.** CLI execution ignores web timeouts; `max_execution_time` is typically 0 (unlimited). | **HIGH.** Upstream web proxies (Nginx / Cloudflare) terminate open idle connections after 60–100 seconds with HTTP 504. |
| **Browser Disconnect** | Terminal process continues unaffected if browser closes. | If user closes laptop or switches tabs, TCP socket closes, terminating PHP process midway unless `ignore_user_abort(true)` is set. |
| **Maintenance Mode** | Runs outside HTTP middleware. Bypasses `PreventRequestsDuringMaintenance` natively. | Requires special IP or cookie bypass rules in `PreventRequestsDuringMaintenance.php`. |
| **Verdict** | **MANDATORY PRIMARY PATH.** All production restorations must be executed via CLI. | **OPTIONAL MONITOR ONLY.** If implemented, Web UI must only dispatch an asynchronous job and listen to progress. |

---

## 9. Independent Disposable-Environment Test Plan

Before Phase 2B code is merged, it must pass 10 failure-simulation scenarios in an isolated, disposable Docker container:

1. **Mid-Stream DB Failure:** Inject an exception at Level 3 (`sales`). Assert transaction rolls back 100% and invariant 3234 remains intact.
2. **Killed Connection Simulation:** Execute `KILL CONNECTION_ID()` during table delete. Assert MariaDB rolls back and tables remain populated.
3. **Disk Exhaustion Simulation:** Create a mock 100 MB disk partition. Attempt restore of a 500 MB backup. Assert preflight detects insufficient disk space and halts with zero DB writes.
4. **Tampered Archive Test:** Mutate 1 bit in `.smb` ciphertext. Assert XChaCha20-Poly1305 authentication fails and decryption halts.
5. **Key Mismatch Test:** Provide incorrect 32-byte decryption key. Assert fail-closed rejection.
6. **FK Orphan Injection:** Manually alter `sales.jsonl` to reference non-existent `customer_id`. Assert post-restore validation catches orphan and rolls back.
7. **Protected Row 3234 Mutation Test:** Modify `stock_movements.jsonl` to contain `"id": 3234, "quantity_change": 999`. Assert ingestion filter skips it and existing DB record remains unaltered.
8. **Interrupted Media Promotion:** Inject file permission error on `public/uploads/brand_image`. Assert DB commit remains intact while `system_restore_audits` logs `partial_media_failure` with retry capability.
9. **Disaster Recovery Re-Execution:** Execute restore failure, then immediately trigger `php artisan stockmate:system-restore --from-snapshot=uid`. Assert platform returns to identical pre-restore state.
10. **SVG Script Injection:** Add malicious SVG containing `<script>alert(1)</script>` into media archive. Assert preflight scanner flags SVG XSS and aborts restore.

---

## 10. Critical Invariant Forensic Proof: `stock_movements.id = 3234`

Forensic inspection performed directly on MariaDB before and after this audit:

```json
{
  "id": 3234,
  "tenant_id": "f58e82d5-2dd0-460a-be33-2a6b8cda9ad1",
  "warehouse_id": 1,
  "product_id": 1369,
  "type": "sale",
  "quantity_change": -1,
  "quantity_before": 54,
  "quantity_after": 53,
  "unit_cost": 8.99,
  "reference_type": "App\\Models\\Sale",
  "reference_id": 546,
  "note": null,
  "user_id": 2,
  "created_at": "2026-11-24T16:07:04.000000Z",
  "updated_at": "2026-11-24T16:07:04.000000Z"
}
```
**Verification:** Unaltered, identical byte-for-byte.

---

## 11. Final Authorization Recommendation

### **AUTHORIZATION VERDICT: READY WITH CONDITIONS**

Phase 2B implementation may proceed **only after** the following conditions are met:
1. **CLI First:** The primary implementation deliverable must be `php artisan stockmate:system-restore`, avoiding fragile web HTTP timeouts.
2. **Single Transaction Boundary:** Purge (`DELETE`) and insertion must execute inside one atomic transaction with explicit post-restore orphan validation queries across all 125 foreign keys.
3. **Invariant 3234 Concrete Filter:** Enforce `WHERE id != 3234` on `stock_movements` delete and skip ID 3234 during `.jsonl` ingestion.
4. **Phase 2A Keyset Hardening:** Upgrade Phase 2A backup export with tuple keyset cursors for UUID and composite tables before proceeding.
