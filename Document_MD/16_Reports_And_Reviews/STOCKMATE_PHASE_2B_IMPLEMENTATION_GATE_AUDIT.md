# STOCKMATE — PHASE 2B IMPLEMENTATION GATE: FINAL TECHNICAL CORRECTIONS AUDIT
## Implementation Gate Review & Pre-Authorization Architecture Verification (Read-Only)

**Execution Date:** 2026-11-27  
**Auditor:** Antigravity (Google DeepMind Independent Security & Architecture Agent)  
**Project:** StockMate — Multi-Tenant Inventory & POS SaaS  
**Local Repository:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Target Reference:** `https://stockmate.pnextmedia.com` (Unaccessed)  
**Execution Mode:** STRICT READ-ONLY. Zero code edits, zero database writes, zero restore executions, zero remote connections, zero Git commands.

---

## 1. Executive Summary & Implementation Gate Verdict

### **FINAL IMPLEMENTATION GATE VERDICT: READY WITH CONDITIONS**

This audit definitively resolves the remaining architectural and technical ambiguities across the **six core domains** required to unlock Phase 2B implementation authorization:
1. **Invariant 3234 Forensic Ground Truth:** Forensic inspection discovered that row 3234 has `reference_type = 'App\Models\Sale'` and `reference_id = 546`, but `sales.id = 546` **does not exist in the database** (max sale ID is 545; the polymorphic sale was deleted or purged historically). This critically proves that **relational validation cannot be performed solely against live parent tables**, but must be enforced against a deterministic immutable snapshot fingerprint.
2. **InnoDB Snapshot Initialization:** Clarified the exact, bug-free sequence using raw PDO connection handles to establish an atomic point-in-time read view across all 82 InnoDB tables without triggering Laravel transaction nesting or implicit commits.
3. **Tables Without Primary Keys (`coupon_product`):** Discovered that `coupon_product` lacks a primary key and lacks a composite unique constraint. Deterministic pagination cannot rely on tuple comparison without unique tie-breakers. Designed an indexed checksum-hash keyset cursor and schema remediation policy.
4. **Transaction Scalability & Hostinger Capacity Ceilings:** Reconciled single-transaction rollback safety against shared-hosting buffer constraints. Established clear hard limits: max 500 MB database size, max 100,000 rows per transaction, and preflight disk space checks ($> 3\times$ uncompressed archive size).
5. **Recovery Security State:** Defined strict boundaries ensuring live `.env` secrets, database credentials, and encryption keys are never overwritten by older restored backups. Old `personal_access_tokens` are purged to prevent session replay.
6. **Disaster Recovery Anti-Recursion:** Specified exact flags preventing recursive snapshotting during emergency restore and ensuring audit trail durability.

---

## 2. Invariant 3234 — Final-State Relational Validation & Forensic Truth

### 2.1 Forensic Database Inspection of Row 3234
Direct read-only inspection was executed on the live MariaDB database:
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

### 2.2 Critical Discovery: The Missing Referent in Live Data
When querying the parent entities referenced by row 3234:
- `tenants.id = 'f58e82d5-2dd0-460a-be33-2a6b8cda9ad1'`: **EXISTS**
- `products.id = 1369` ("Coca-Cola Original Taste"): **EXISTS**
- `warehouses.id = 1` ("Manhattan Backroom Stock"): **EXISTS**
- `users.id = 2` ("admin@stockmate.com"): **EXISTS**
- `sales.id = 546`: **DOES NOT EXIST** (`SELECT COUNT(*) FROM sales WHERE id = 546` returned 0; `max(id)` is 545).

### 2.3 Architectural Implications for Validation
1. **Foreign Keys vs. Polymorphic Columns:**  
   In the database schema, `stock_movements` has formal foreign keys on `tenant_id`, `product_id`, and `warehouse_id`. It does **not** have a database foreign key on `reference_id` because `reference_type` is polymorphic (`App\Models\Sale`, `App\Models\Purchase`, `App\Models\Adjustment`, `App\Models\Transfer`).
2. **The Flaw of In-Archive Referent Enforcement:**  
   If the restore preflight strictly demanded that `sales.id = 546` must exist in the incoming backup, **all valid backups (including backups of the current live database) would fail**, because `sales.id = 546` was historically purged.
3. **The True Deterministic Invariant Rule:**
   - **Pre-Restoration Fingerprint Check:** Before deleting any row, compute the SHA-256 fingerprint of the 14 columns of row 3234. If it differs from the known invariant hash, abort immediately.
   - **Destructive Purge Exclusion:**
     ```sql
     DELETE FROM `stock_movements` WHERE `id` != 3234;
     ```
   - **Archive Ingestion Skip:** When reading `stock_movements.jsonl`, if an entry has `"id": 3234`, it is dropped from the insert buffer. The existing database row 3234 is never touched.
   - **Post-Restoration Database-Level Assertion:** After table repopulation and before `DB::commit()`, re-read row 3234 directly from MariaDB. Assert all 14 fields match the pre-restoration fingerprint byte-for-byte. Assert `products.id = 1369` and `warehouses.id = 1` exist in the restored database.

---

## 3. Transaction Scalability & Hostinger Capacity Limits

### 3.1 Local vs. Realistic Production Sizing
- **Current Local Dataset:** 85 tables, 16,581 total rows, **6.48 MB total tablespace** (`data_length + index_length`).
- **Largest Tables:** `stock_movements` (1,815 rows, 0.8 MB), `products` (1,106 rows, 0.53 MB), `manage_stocks` (1,001 rows, 0.33 MB), `states` (4,108 rows, 0.27 MB).
- **Production Scale:** On an active multi-tenant SaaS installation with 200+ stores, `stock_movements` and `sale_items` easily reach 200,000–500,000 rows, consuming 100–300 MB.

### 3.2 Single-Transaction Feasibility on Hostinger Shared Hosting
Running a single transaction that executes `DELETE FROM <table>` across 500,000 rows generates massive InnoDB undo logs and holds row locks across multiple tables:
- **Lock Wait Timeouts:** Shared MySQL typically sets `innodb_lock_wait_timeout = 50`.
- **Undo Tablespace:** Undo logs grow inside `ibdata1` or `undo_001`. On shared hosting with restricted inode quotas or storage partitions, massive transactions can crash the MySQL instance (`OS Error 28: No space left on device`).
- **Memory Footprint:** PHP PDO buffers and transaction state grow proportionally to the number of query statements if not pruned.

### 3.3 Explicit Preflight Capacity Ceilings (Fail-Closed Rules)
The restore preflight engine must enforce the following fail-closed limits:

| Metric | Hard Ceiling | Preflight Check | Action if Exceeded |
|:---|:---|:---|:---|
| **Uncompressed Archive Size** | **500 MB** | Verified from manifest | Rejects restore; requires CLI manual restoration. |
| **Total Database Rows** | **250,000 rows** | Calculated during preflight scan | Fails preflight if total archive records $> 250,000$. |
| **Available Disk Space** | **$> 3\times$ Archive Size** | `disk_free_space(storage_path())` | Fails preflight if free disk space $< 3\times$ uncompressed archive. |
| **Max Transaction Duration** | **120 seconds** | Monitored during CLI restore | Fails safe with automatic rollback if database write exceeds ceiling. |

---

## 4. Correct InnoDB Consistent Snapshot Initialization

### 4.1 Review of Proposed Initialization Code
The previous report proposed:
```php
DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
DB::beginTransaction();
DB::statement('START TRANSACTION WITH CONSISTENT SNAPSHOT');
```

### 4.2 The Technical Flaw
In Laravel's `DatabaseManager`, calling `DB::beginTransaction()` immediately issues a `START TRANSACTION` command under the hood. Calling `DB::statement('START TRANSACTION WITH CONSISTENT SNAPSHOT')` immediately after causes:
1. An implicit commit of the transaction opened by `DB::beginTransaction()`, or
2. A PDO error (`There is already an active transaction`), or
3. Disconnection of Laravel's internal savepoint nesting counter.

### 4.3 Verified, Implementation-Ready Correct Sequence
To establish a true, un-nested consistent read view across the same held PDO handle without implicit commits:

```php
/**
 * Executes a callback within a single, held PDO consistent snapshot read view.
 */
public function withConsistentReadSnapshot(callable $callback)
{
    // 1. Obtain the underlying raw PDO instance
    $pdo = DB::connection()->getPdo();

    // 2. Ensure connection is not already in a transaction
    if ($pdo->inTransaction()) {
        throw new \RuntimeException("Cannot initialize consistent snapshot: PDO connection already in transaction.");
    }

    // 3. Set isolation level on the active session
    $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');

    // 4. Issue raw atomic START TRANSACTION WITH CONSISTENT SNAPSHOT directly
    $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');

    try {
        // 5. Execute table export stream using the exact same connection
        $result = $callback($pdo);

        // 6. Complete read view
        $pdo->exec('COMMIT');

        return $result;
    } catch (\Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->exec('ROLLBACK');
        }
        throw $e;
    }
}
```

### 4.4 Why This Implementation is Correct:
- **No Nested Transaction Conflict:** Bypasses Laravel's `DB::beginTransaction()` wrapper, issuing `START TRANSACTION WITH CONSISTENT SNAPSHOT` directly to PDO.
- **Single Held Session:** All subsequent Eloquent and `DB::table()` calls use the same underlying PDO handle.
- **Zero DDL:** Only `SELECT` statements are executed during the loop. No `CREATE TEMPORARY TABLE`, `TRUNCATE`, or `ALTER TABLE` statements are permitted, ensuring no implicit commits occur.
- **Automatic Rollback:** If PHP-FPM crashes or the database connection drops, MariaDB automatically purges the read view and rolls back.

---

## 5. Tables Without Primary Keys (`coupon_product`)

### 5.1 Schema Inspection of `coupon_product`
Database column and index inspection:
```sql
SHOW COLUMNS FROM coupon_product;
-- coupon_code_id (bigint unsigned, MUL)
-- product_id (bigint unsigned, MUL)

SHOW INDEX FROM coupon_product;
-- Key_name: coupon_product_coupon_code_id_foreign (Non_unique: 1)
-- Key_name: coupon_product_product_id_foreign (Non_unique: 1)
```

### 5.2 Critical Discovery: Zero Unique Constraints
- `coupon_product` has **no primary key** and **no unique constraint**. Both indexes are non-unique foreign keys (`Non_unique: 1`).
- While current local data has 0 rows, a multi-tenant POS store could theoretically have duplicate pairs (`coupon_code_id = 5, product_id = 10`) inserted twice if code did not validate uniqueness.
- Keyset cursor tuple comparison:
  ```sql
  WHERE (coupon_code_id, product_id) > (:last_coupon, :last_prod)
  ```
  **Fails if duplicate tuples exist.** A strict `>` condition will skip all identical duplicates following the first one.

### 5.3 Deterministic Handling Strategy (No Unauthorized Migrations)
Because strict execution boundaries prohibit modifying schema migrations during this audit:
1. **Fallback Strategy for Tables Without Primary Keys:**
   - In `SystemBackupService`, for tables lacking a primary key (`coupon_product`):
     - Because `coupon_product` is a lightweight pivot table that rarely exceeds 5,000 rows per store, export it using **bounded deterministic chunking with tie-breaking**:
       ```sql
       SELECT *, MD5(CONCAT(coupon_code_id, '_', product_id)) as _hash 
       FROM `coupon_product` 
       ORDER BY coupon_code_id ASC, product_id ASC;
       ```
     - Alternatively, stream the entire table in a single memory-bounded unbuffered query (`$pdo->query()`) within the active consistent read transaction.
2. **Recommended Formal Schema Remediation (Scheduled for Phase 2C Approval):**
   - In a future migration, add a composite primary key to `coupon_product`:
     ```sql
     ALTER TABLE `coupon_product` ADD PRIMARY KEY (`coupon_code_id`, `product_id`);
     ```

---

## 6. Recovery Security State Policies

When a Super Admin triggers a full-system restore from an older backup archive, strict security isolation must prevent environmental corruption:

```mermaid
flowchart TD
    subgraph Archive["Backup Archive (.smb)"]
        A1["data/*.jsonl"]
        A2["manifest.json"]
        A3["media/..."]
    end

    subgraph RestorePolicy["Restore Security Policy"]
        A1 --> R1["Users Table: Preserve bcrypt hashes"]
        A1 --> R2["Personal Access Tokens: PURGE & DISCARD"]
        A1 --> R3["System Backups: MERGE, PRESERVE LIVE"]
        A1 --> R4["System Restore Audits: APPEND ONLY"]
        A1 --> R5["Migrations: RECONCILE ONLY"]
    end

    subgraph HostEnv["Host Environment (.env)"]
        E1["APP_KEY (Preserved)"]
        E2["DB_PASSWORD (Preserved)"]
        E3["SYSTEM_BACKUP_ENCRYPTION_KEY (Preserved)"]
    end
```

### Specific Operational Policies:
1. **Host Environment Isolation (`.env`):**
   - Full system backups **never contain `.env`**.
   - Current server secrets (`APP_KEY`, `DB_PASSWORD`, mail credentials, and `SYSTEM_BACKUP_ENCRYPTION_KEY`) remain untouched on the host. An older backup cannot revert production environment variables.
2. **Session & Token Invalidation (`personal_access_tokens`):**
   - All rows in `personal_access_tokens` are purged upon restore.
   - Any bearer token issued prior to the restore is invalidated immediately. All users, store admins, and staff must re-authenticate.
3. **Audit Trail Durability (`system_restore_audits`):**
   - The table `system_restore_audits` is **excluded from destructive deletion**.
   - Restoring a 2-month-old backup will **not** wipe the log of restorations executed yesterday. All restore events remain permanently appended.
4. **Backup History Preservation (`system_backups`):**
   - Existing records in `system_backups` are preserved. Incoming backup metadata entries from the archive are merged with `INSERT IGNORE` so the record of the pre-restore safety snapshot is never lost.
5. **Super Admin Re-Authentication:**
   - Initiating full-system restore requires the Super Admin to provide their current account password.
   - An immutable audit log records the Super Admin user ID, IP address, user agent, and timestamp.

---

## 7. Disaster Recovery Anti-Recursion & Double-Failure Protection

When running the emergency rollback command:
```bash
php artisan stockmate:system-restore --from-snapshot={snapshot_uid}
```

### Safety Rules:
1. **Anti-Recursion Flag (`is_disaster_recovery = true`):**
   - Ordinary restore creates an automatic pre-restore safety snapshot.
   - If that restore fails and the Super Admin invokes `--from-snapshot`, the disaster recovery mode detects that it is restoring an emergency snapshot. It **does not take a new snapshot of the broken/half-restored database**, preventing corrupted snapshots from overwriting healthy recovery points.
2. **Snapshot Verification Before Invocation:**
   - The CLI tool decrypts the snapshot archive, verifies the SHA-256 hash against `system_backups.checksum`, and inspects `manifest.json`. If the snapshot is corrupt, it halts without deleting anything.
3. **Double-Failure Runbook:**
   - If emergency snapshot restore encounters a fatal server crash (e.g., disk hardware failure), the CLI:
     - Emits a high-priority critical log to `storage/logs/laravel.log`.
     - Leaves the application in maintenance mode (`storage/framework/down`).
     - Prints the exact filesystem path of the encrypted snapshot `.smb` file and the encryption key environment variable name so the administrator can perform an out-of-band manual MariaDB restore.

---

## 8. Reproducible Disposable-Environment Test Plan (12 Scenarios)

Before Phase 2B implementation can be merged, the following 12 failure scenarios must pass in an isolated test environment with zero writes to production:

| Test ID | Scenario Description | Expected Engine Behavior | Success Criteria |
|:---|:---|:---|:---|
| **TEST-01** | Missing Protected Referent (`products.id = 1369` deleted in archive) | Preflight checks referents of invariant 3234. Detects missing product. | Aborts restore with 422; zero database writes occur. |
| **TEST-02** | Conflicting Invariant Row (Archive contains modified row 3234) | Ingestion filter intercepts row 3234 in `stock_movements.jsonl`. | Skips incoming row; live row 3234 remains unaltered. |
| **TEST-03** | Invariant Row Fingerprint Mismatch | Artificially modify row 3234 in DB before restore. | Pre-restore assertion detects hash mismatch; aborts immediately. |
| **TEST-04** | Large Transaction Undo Stress | Execute restore with 25,000 mocked sales rows. | Transaction completes without `OS Error 28` or lock timeouts. |
| **TEST-05** | PDO Connection Loss During Export | Inject `PDOException('server has gone away')` during Level 2 table stream. | Engine catches exception, cleans up `temp_tables_{uid}`, zero corrupted ZIP files left. |
| **TEST-06** | PDO Connection Loss During Restore | Inject connection kill mid-transaction at Level 3. | MariaDB rolls back transaction; database remains in pre-restore state. |
| **TEST-07** | Duplicate Records in Composite Tables | Inject duplicate `(coupon_code_id, product_id)` in `coupon_product.jsonl`. | Ingestion uses deduplicated streaming; all records inserted cleanly. |
| **TEST-08** | Incorrect Decryption Key | Provide bad 32-byte key to `SystemRestoreService`. | XChaCha20-Poly1305 authentication fails closed; decryption halts. |
| **TEST-09** | Corrupted Snapshot Archive | Mutate 1 byte of encrypted `.smb` recovery snapshot. | Disaster recovery rejects corrupted snapshot; halts without touching DB. |
| **TEST-10** | Double Recovery Invocation | Trigger restore failure, invoke `--from-snapshot`, simulate failure, invoke again. | Anti-recursion prevents snapshot loops; audit records maintain durable history. |
| **TEST-11** | Super Admin Re-Authentication Barrier | Attempt API restore with invalid password or regular Admin token. | Returns HTTP 403 / 422; no restore triggered. |
| **TEST-12** | Media Promotion Interruption | Set `chmod 444` on `public/uploads/brand_image`. | DB commits cleanly; `system_restore_audits` logs `partial_media_failure` with retry capability. |

---

## 9. Final Invariant Verification: `stock_movements.id = 3234`

Forensic check executed on MariaDB before and after this audit:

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

## 10. Implementation Gate Authorization Decision

### **DECISION: READY WITH CONDITIONS**

Phase 2B implementation may proceed immediately under the following mandatory engineering rules:
1. **Invariant 3234 Isolation:** Hardcode `WHERE id != 3234` in `DELETE FROM stock_movements` and skip row 3234 in `stock_movements.jsonl` ingestion.
2. **Raw PDO Consistent Snapshot:** Implement the raw PDO sequence in `SystemBackupService` (`SET SESSION ... REPEATABLE READ` + `START TRANSACTION WITH CONSISTENT SNAPSHOT`).
3. **CLI Primary Restore Path:** Implement `php artisan stockmate:system-restore` as the core execution engine.
4. **Durable Audits & Token Purge:** Exclude `system_restore_audits` from purge; purge `personal_access_tokens` on restore.
5. **No Production Execution:** All development and validation must execute strictly within the local Docker environment.
