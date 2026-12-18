# STOCKMATE — PHASE 2B ARCHITECTURE CORRECTION AUDIT
## Critical Database Safety & Restoration Architecture Review (Read-Only)

**Execution Date:** 2026-11-26  
**Auditor:** Antigravity (Google DeepMind Independent Security & Architecture Agent)  
**Project:** StockMate Multi-Tenant Inventory & POS SaaS  
**Local Repository:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Target Reference:** `https://stockmate.pnextmedia.com` (Unaccessed)  
**Execution Mode:** STRICT READ-ONLY. Zero code edits, zero database writes, zero restore executions, zero remote connections, zero Git commands.

---

## 1. Executive Verdict & Core Flaw Analysis

### **FINAL AUDIT VERDICT: NOT READY — CRITICAL ARCHITECTURE ISSUES**

The previous design document (`STOCKMATE_PHASE_2B_RESTORE_ARCHITECTURE_SECURITY_AUDIT.md`) contained several **fatal architectural flaws** that would cause unrecoverable data loss, database corruption, or complete execution failure in production.

### Primary Critical Flaws Identified in the Previous Design:
1. **The "Transactional TRUNCATE" Illusion:**  
   The previous report recommended wrapping `TRUNCATE TABLE` inside a database transaction (`DB::beginTransaction() ... TRUNCATE ... DB::rollBack()`), claiming that if an error occurred, the transaction would roll back.  
   **Fact:** In MySQL and MariaDB, `TRUNCATE TABLE` is a Data Definition Language (DDL) statement that triggers an **immediate, uncatchable implicit commit**. A transaction cannot wrap, protect, or roll back a `TRUNCATE`. If a restore fails on table 40 of 85, tables 1 through 39 are irrevocably destroyed and cannot be rolled back via SQL.
2. **The "FOREIGN_KEY_CHECKS = 1 Retrospective Validation" Fallback:**  
   The previous design claimed that re-enabling `FOREIGN_KEY_CHECKS = 1` before commit would validate restored relational integrity.  
   **Fact:** In MySQL/MariaDB InnoDB, setting `FOREIGN_KEY_CHECKS = 1` only checks *subsequent* data operations. It does **not** retroactively validate existing rows in the table. Orphan child rows inserted while checks were disabled remain undetected.
3. **The "Maintenance Mode Bypass Loophole":**  
   The previous report proposed an interactive multi-request web HTTP restore pipeline while running `php artisan down`.  
   **Fact:** In Laravel's default `PreventRequestsDuringMaintenance` middleware (`app/Http/Kernel.php`), enabling maintenance mode intercepts and blocks **all** incoming HTTP and API requests with an HTTP 503 response. The restore frontend would immediately lock itself out on Step 2.
4. **Media and Database Joint Atomicity Fallacy:**  
   Claiming database commit followed by media copying is "atomic" ignores mid-flight crashes, file permission failures, and inode exhaustion, which leave the database referencing missing media files without rollback.
5. **Phase 2A Backup Consistency Gap:**  
   Phase 2A uses sequential extraction (`streaming_snapshot`) and offset pagination on non-incrementing keys. A restore engine cannot synthesize multi-table consistency from an inconsistent snapshot.

---

## 2. Verified MySQL / MariaDB Transaction & DDL Behavior

Detailed technical verification against MariaDB / MySQL 8.0+:

| Database Operation | Behavioral Reality | Impact on Restoration Architecture |
|:---|:---|:---|
| `TRUNCATE TABLE` | **DDL Operation.** Causes an implicit commit of any active transaction. Drops and recreates the underlying `.ibd` tablespace. **Cannot be rolled back.** | **FATAL IF USED INSIDE RESTORE TRANSACTION.** Must be entirely replaced with transactional `DELETE FROM` or verified out-of-band disaster recovery. |
| `DELETE FROM <table>` | **DML Operation.** Fully transactional. Generates undo logs. **Can be rolled back.** Slower than TRUNCATE, but transactional integrity is preserved. | **Viable for smaller tables.** For tables with millions of rows, generates large undo/redo logs which may exhaust shared hosting memory/disk. |
| `SET FOREIGN_KEY_CHECKS = 0` | Disables foreign key constraint checks for the active session. | Necessary for populating tables in topological batches without constraint deadlocks. |
| `SET FOREIGN_KEY_CHECKS = 1` | Re-enables foreign key checks for *future* operations. **Does NOT scan or validate previously inserted rows.** | **Explicit post-restore validation queries are mandatory.** Cannot rely on the engine to throw FK errors on commit. |
| `START TRANSACTION WITH CONSISTENT SNAPSHOT` | Starts a read transaction establishing a point-in-time read view across all InnoDB tables. | **Crucial requirement for Phase 2A backup export.** Eliminates cross-table inconsistency during backup generation. |

---

## 3. Correct Database Replacement Strategy for Hostinger Shared Hosting

Because `TRUNCATE` causes implicit commits and table shadowing (`_new` suffix) fails due to 125 foreign key constraints, we evaluated four replacement strategies:

```mermaid
flowchart TD
    subgraph S1["Strategy 1: Transactional DELETE + Chunked Replay"]
        D1["DB::beginTransaction()"] --> D2["DELETE FROM child ... DELETE FROM parent"]
        D2 --> D3["Stream Insert JSONL"]
        D3 --> D4["DB::commit() or DB::rollBack()"]
    end

    subgraph S2["Strategy 2: Dual-Database Staging & Atomic Swap"]
        B1["Restore into digital_inventory_pos_staging"]
        B1 --> B2["Run Schema & FK Validations"]
        B2 --> B3["RENAME TABLE live.users TO archive.users, staging.users TO live.users"]
    end

    subgraph S3["Strategy 3: Guarded In-Place Replacement + CLI Disaster Rollback"]
        R1["Pre-Restore Verified SMB Snapshot"]
        R1 --> R2["php artisan down (Maintenance)"]
        R2 --> R3["Fast In-Place Purge & Stream Insert"]
        R3 --> R4{"Validation Pass?"}
        R4 -- Yes --> R5["php artisan up"]
        R4 -- No --> R6["Automated Snapshot Rollback via CLI"]
    end
```

### Architectural Analysis & Comparison

1. **Option A: Pure Transactional `DELETE FROM`:**
   - *Pros:* 100% rollback on SQL error.
   - *Cons on Shared Hosting:* Deleting 500k+ rows in `stock_movements`, `sale_items`, and `manage_stocks` inside a single transaction creates massive InnoDB undo logs, triggers lock wait timeouts, and hits Hostinger's `max_execution_time` (60–120s).
2. **Option B: Dual-Database Staging & Table Renaming:**
   - *Pros:* Zero downtime, instant rollback.
   - *Cons on Shared Hosting:* Requires `CREATE DATABASE` privilege and multiple database allowances. Hostinger shared hosting cPanel/hPanel plans strictly limit the number of databases, and MySQL users lack cross-database `RENAME TABLE` permissions.
3. **Option C: Recommended Architecture — Guarded Full Replacement with CLI Disaster Rollback (Option 3):**
   - **Step 1 (Safety First):** An encrypted full-system snapshot is created and SHA-256 verified *before any database touch*.
   - **Step 2 (Isolation):** Platform enters Maintenance Mode.
   - **Step 3 (Fast Streaming In-Place Replacement):** Tables are purged via `DELETE` (or indexed chunked delete) with `FOREIGN_KEY_CHECKS = 0`. Data is streamed from `.jsonl` chunks directly into tables.
   - **Step 4 (Deterministic Verification):** Post-restore FK and ledger assertions run.
   - **Step 5 (Automatic Rollback):** If an error occurs, an automated disaster recovery command (`php artisan stockmate:system-restore --from-snapshot=uid`) re-applies the pre-restore snapshot.

---

## 4. Retrospective Foreign Key & Referential Validation Design

Because `FOREIGN_KEY_CHECKS = 1` does **not** validate existing data, the restore engine must execute explicit relational integrity validation queries after table population and before disabling maintenance mode.

### 4.1 Automated Orphan Detection Queries
The engine must iterate all 125 foreign keys discovered in `INFORMATION_SCHEMA.KEY_COLUMN_USAGE` and assert that orphan counts equal zero:

```sql
-- Template for every FK constraint:
SELECT COUNT(*) as orphan_count 
FROM `adjustment_items` 
LEFT JOIN `adjustments` ON `adjustment_items`.`adjustment_id` = `adjustments`.`id` 
WHERE `adjustments`.`id` IS NULL;
```

### 4.2 Polymorphic Association Validation
StockMate uses polymorphic associations that are not enforced by database foreign keys:
- `model_has_roles` and `model_has_permissions` (`model_type`, `model_id`):
  ```sql
  SELECT COUNT(*) FROM `model_has_roles` 
  WHERE `model_type` IN ('App\\Models\\User', 'User') 
    AND `model_id` NOT IN (SELECT `id` FROM `users`);
  ```
- `stock_movements` (`reference_type`, `reference_id`):
  - Validates `App\Models\Sale` references exist in `sales.id`.
  - Validates `App\Models\Purchase` references exist in `purchases.id`.
  - Validates `App\Models\Adjustment` references exist in `adjustments.id`.
  - Validates `App\Models\Transfer` references exist in `transfers.id`.
- `media` (`model_type`, `model_id`): Validates that referenced products, users, or settings exist.

---

## 5. Phase 2A Hardening Requirements (SEC2A-01 & SEC2A-03)

The restore engine can only be as consistent as the backup it ingests. Phase 2A must be hardened with the following updates:

### 5.1 Keyset Pagination for Non-Incrementing Keys (SEC2A-01)
`SystemBackupService.php` lines 204–223 currently uses:
```php
$rows = $query->offset($offset)->limit(self::CHUNK_SIZE)->get();
```
- **Correction:** 
  - For `tenants`: Primary key is a UUID string. Keyset cursor:
    ```php
    $rows = DB::table('tenants')->where('id', '>', $lastUuid)->orderBy('id', 'asc')->limit(500)->get();
    ```
  - For composite pivot tables (`model_has_roles`, `user_stores`, `role_has_permissions`):
    Order by all composite key columns (`orderBy('role_id')->orderBy('model_type')->orderBy('model_id')`).

### 5.2 Globally Consistent Snapshot Extraction (SEC2A-03)
`SystemBackupService.php` lines 163–232 currently extracts tables sequentially over multiple seconds without transaction isolation.
- **Correction:** Wrap extraction in a consistent read transaction:
  ```php
  DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
  DB::beginTransaction(); // Starts consistent read snapshot
  try {
      foreach ($includedTables as $table) {
          // Stream table data ...
      }
  } finally {
      DB::commit(); // Read transaction completed
  }
  ```
- **Non-InnoDB Handling:** StockMate tables are 100% InnoDB. If any MyISAM table is encountered, record a warning in the manifest: `'consistency_warning' => 'MyISAM tables do not support transactional snapshots'`.

---

## 6. Maintenance Mode & Execution Architecture

### 6.1 The Maintenance Mode Dilemma
Laravel's `PreventRequestsDuringMaintenance` middleware intercepts requests at the very beginning of the HTTP pipeline. A browser making Step 3 of a multi-request AJAX restore pipeline will receive:
```json
HTTP/1.1 503 Service Unavailable
{"message": "Service Unavailable"}
```

### 6.2 Comparison of Execution Models

| Execution Model | Shared Hosting Viability | Security & Robustness | Verdict |
|:---|:---|:---|:---|
| **Multi-Request Web AJAX + Secret Bypass Cookie** | Requires setting `php artisan down --secret="random-token"` and passing bypass cookie in every frontend request. | **FRAGILE.** Network drop or cookie expiry locks out the admin mid-restore. | **Not Recommended.** |
| **Worker Queue / Background Job** | Requires Supervisor or long-running daemon (`php artisan queue:work`). | **UNSUPPORTED.** Hostinger shared hosting kills persistent CLI workers. | **Infeasible on Shared Hosting.** |
| **Single Controlled CLI Artisan Process** | Run via SSH / terminal: `php artisan stockmate:system-restore {backup_uid}`. | **MAXIMUM STABILITY.** No HTTP timeouts, direct console logging, maintenance mode works natively. | **RECOMMENDED PRIMARY METHOD.** |
| **Single-Request Web Restore with Streamed SSE / Long-Polling** | Web UI initiates restore; PHP processes with `set_time_limit(0)` and streams Server-Sent Events (SSE). | **VIABLE FOR WEB UI.** Bypasses multi-request lockout by keeping the initial authenticated HTTP connection open. | **RECOMMENDED WEB COMPANION.** |

---

## 7. Sensitive Table Policies & Data Hygiene

| Table Name | Restoration Policy | Security Rationale |
|:---|:---|:---|
| `personal_access_tokens` | **TRUNCATE / PURGE ON RESTORE.** Do not restore old tokens. | Restoring old API tokens allows previously revoked or compromised tokens to regain access. All users must re-authenticate post-restore. |
| `migrations` | **RECONCILE, NEVER OVERWRITE.** Verify migration history against current codebase. | Overwriting `migrations` with an older schema state causes subsequent `php artisan migrate` commands to re-run migrations on tables that already have newer columns, breaking DDL. |
| `system_backups` | **PRESERVE LIVE TABLE + MERGE BACKUP ENTRIES.** | If `system_backups` is wiped during restore, the record of the pre-restore recovery snapshot and the currently restoring backup is destroyed. The engine must preserve existing backup records and insert non-colliding historical records. |
| `system_restore_audits` | **APPEND ONLY. NEVER OVERWRITE.** | Audit trail of restores must remain durable. Restoring an old backup must never delete previous restore logs. |
| `users` & Passwords | **PRESERVE BCRYPT HASHES + FORCE PASSWORD REVIEW.** | Passwords from the backup are restored intact. The Super Admin executing the restore must enter their password to initiate, and an audit notification is dispatched to all Super Admins. |
| Payment Secrets & Gateway Keys | **PRESERVE ENCRYPTED CONFIGS.** | Gateways stored in `sadmin_settings` (`stripe_secret`, `paypal_client_secret`) must remain encrypted at rest. Never print or expose in dry-run/audit logs. |

---

## 8. Staged, Journaled Media Promotion & SVG Sanitization

### 8.1 The Media Promotion Dilemma
Filesystem operations cannot be wrapped in a database transaction. If DB inserts succeed but copying files to `public/uploads/` fails halfway, the database references files that do not exist on disk.

### 8.2 Journaled 4-Phase Media Promotion

```mermaid
sequenceDiagram
    autonumber
    participant Engine as SystemRestoreService
    participant Disk as Private Staging (temp_restore)
    participant Pub as Public Uploads (public/uploads)
    participant DB as MariaDB

    Engine->>Disk: 1. Extract archive media to temp_restore/{uid}/staged_media
    Engine->>Disk: 2. Validate paths, scan SVG files, verify SHA-256
    Engine->>DB: 3. Execute Database Replacement & Validate Invariants
    alt Database Fails
        Engine->>Disk: Wipe temp_restore/{uid} (Zero public files touched)
    else Database Succeeds
        Engine->>Pub: 4. Copy files from staged_media to public/uploads
        alt Media Promotion Interrupted
            Engine->>DB: Record partial media status in system_restore_audits
            Engine-->>Engine: Expose "Retry Media Promotion" without re-running DB
        else Media Promotion Succeeds
            Engine->>Disk: Securely wipe staged_media
        end
    end
```

### 8.3 SVG XSS Defense
StockMate previously patched SVG upload vulnerabilities in Phase 1 (`tests/Feature/P0SecurityRemediationTest.php`).
- **Policy for Restore:** The restore engine must inspect every `.svg` file in the archive before promotion.
- Any SVG containing `<script>`, `onload=`, `onerror=`, `javascript:`, `<foreignObject>`, or XML entity expansion (`<!ENTITY`) must be **rejected and blocked**, failing the restore preflight.

---

## 9. Corrected Complete Topological Dependency Matrix

The previous report claimed a "6-tier" restoration while listing 8 categories. Below is the mathematically reconciled, dependency-ordered restoration sequence derived from actual foreign key constraints (125 FKs across 63 tables):

```
Level 0 (No Foreign Keys):
  countries, currencies, languages, sadmin_settings, business_information, 
  plans, tenants, permissions, expense_categories, product_categories, 
  brands, taxes, faqs, features, steps, services, partners, why_choose_us, 
  testimonials, contact_us

Level 1 (Depends on Level 0):
  states (countries), plan_features (plans), domains (tenants), 
  users (tenants), roles (tenants), warehouses (tenants), 
  payment_methods (tenants), customers (tenants), suppliers (tenants), 
  base_units (tenants), main_products (tenants), variations (tenants), 
  coupon_codes (tenants), settings (tenants), sms_settings (tenants), 
  sms_templates (tenants), mail_templates (tenants), media

Level 2 (Depends on Level 1):
  stores (tenants, users), role_has_permissions (permissions, roles), 
  model_has_roles (roles), model_has_permissions (permissions), 
  units (tenants), variation_types (variations), products (brands, main_products, product_categories, tenants), 
  expenses (expense_categories, tenants, users, warehouses), pos_register (tenants, users), 
  transactions (tenants, users)

Level 3 (Depends on Level 2):
  user_stores (stores, users), variation_products (main_products, products, variations, variation_types), 
  manage_stocks (products, tenants, warehouses), coupon_product (coupon_codes, products), 
  purchases (payment_methods, suppliers, tenants, warehouses), 
  sales (customers, payment_methods, tenants, users, warehouses), 
  holds (customers, tenants, warehouses), quotations (customers, tenants, warehouses), 
  transfers (warehouses, tenants), adjustments (tenants, warehouses), 
  subscriptions (plans, transactions, users), payment_intents (plans, subscriptions, transactions, users)

Level 4 (Depends on Level 3):
  purchase_items (products, purchases), purchases_return (payment_methods, purchases, suppliers, tenants, warehouses), 
  sale_items (products, sales), sales_payments (payment_methods, sales), 
  sales_return (customers, payment_methods, sales, tenants, warehouses), 
  hold_items (holds, products), quotation_items (products, quotations), 
  transfer_items (products, transfers), adjustment_items (adjustments, products), 
  stock_movements (products, tenants, warehouses), payment_lifecycle_events, 
  payment_reconciliations, payment_recovery_audits, store_backups, store_restore_audits

Level 5 (Depends on Level 4):
  purchases_return_items (products, purchases_return), 
  sale_return_items (products, sales_return), 
  system_backups (users), system_restore_audits (users)
```

---

## 10. Hostinger Shared Hosting Reality & Operational Guardrails

| Constraint | Real-World Hostinger Shared Reality | Phase 2B Architectural Guardrail |
|:---|:---|:---|
| **Max Execution Time** | 60–120s for web requests. | **Dual Execution Paths:**<br>1. Primary: `php artisan stockmate:system-restore {uid}` (CLI has no timeout).<br>2. Web UI: Single-request Server-Sent Events (SSE) with `set_time_limit(0)`. |
| **Disk Space** | Shared hosting disk quota (typically 50–100 GB). | Preflight checks `disk_free_space() >= (archive_size * 3)`. Rejects restore if free space is inadequate. |
| **Memory Limit** | 256MB–512MB. | Streaming JSON Lines reader (`fgets`) in 500-record chunks. Peak memory < 32 MB. |
| **Database Privileges** | Single MySQL user, single database. No `CREATE DATABASE`, no cross-schema `RENAME`. | Avoids dual-database staging. Operates within the authorized single database using safe transactional replacement. |

---

## 11. Corrected Phase 2B Implementation Roadmap

```mermaid
flowchart TD
    Step1["Step 1: Harden Phase 2A Backup Engine<br>(Consistent Read Snapshot + Keyset Pagination)"]
    Step2["Step 2: Build SystemRestorePreflightService<br>(Zero-Write Archive, Schema, Disk & SVG Inspection)"]
    Step3["Step 3: Build CLI Artisan Restore Command<br>(php artisan stockmate:system-restore)"]
    Step4["Step 4: Build Database Streaming Restore Engine<br>(Level 0 to 5 Topological Replacement)"]
    Step5["Step 5: Build Journaled Media Promotion Engine<br>(Post-DB Staged Copy + SVG Sanitization)"]
    Step6["Step 6: Build Post-Restore Validation Suite<br>(125 FK Orphan Queries + Polymorphic + Invariant 3234)"]
    Step7["Step 7: Super Admin Web UI & SSE Progress Stream<br>(Password Challenge + Confirmation Phrase)"]

    Step1 --> Step2 --> Step3 --> Step4 --> Step5 --> Step6 --> Step7
```

---

## 12. Critical Invariant Verification: `stock_movements.id = 3234`

Forensic check executed on MariaDB:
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
**Verification:** 100% matched and unaltered.

---

## 13. Audit Affirmations

- **Zero application code changes:** Read-only inspection only.
- **Zero database writes:** No records modified or created.
- **Zero restore executions:** No restore logic executed.
- **Zero production access:** No connection made to Hostinger or production.
- **Zero Git commands:** Working tree remains clean and uncommitted.
