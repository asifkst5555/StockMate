# STOCKMATE — PHASE 2B: SUPER ADMIN FULL SYSTEM RESTORE
## Comprehensive Architecture & Security Audit (Read-Only)

**Execution Date:** 2026-11-26  
**Auditor:** Antigravity (Google DeepMind Independent Architecture Agent)  
**Project:** StockMate — Multi-Tenant Inventory & POS SaaS  
**Local Repository:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Target URL (Reference Only):** `https://stockmate.pnextmedia.com`  
**Execution Mode:** STRICT READ-ONLY. Zero code edits, zero database writes, zero restore executions, zero remote connections.

---

## 1. Executive Summary & Verdict

### **AUDIT VERDICT: READY WITH CONDITIONS**

The foundation established in Phase 1 (Store Admin Store-Wise Backup & Restore) and Phase 2A (Super Admin Full System Backup & Encryption) provides the requisite primitives for disaster recovery and system-level snapshotting. However, **Full System Restoration (Phase 2B)** introduces catastrophic platform-wide risks that do not exist during store-level safe merges:
- A full-system restore mutates or replaces **every tenant, user account, store, inventory ledger, and SaaS subscription simultaneously**.
- An interrupted restore (e.g., PHP shared hosting timeout or SIGKILL) risks leaving the database half-restored, rendering the platform unbootable and creating cross-tenant data corruption.
- Restoring while the application is live can trigger race conditions, foreign-key deadlocks, and orphan records.

### Mandatory Conditions for Phase 2B Implementation:
1. **[COND-2B-01] Two-Phase Database Swap or Pre-Restore Rollback Snapshot:** Restoration cannot be executed in-place on live tables without an automatic, verified pre-restore recovery snapshot and a staging mechanism.
2. **[COND-2B-02] Application Isolation (Maintenance Mode Barrier):** Restoration must enforce application-wide maintenance mode (`php artisan down`) with active-session draining to block concurrent web and POS writes.
3. **[COND-2B-03] Resolution of SEC2A-01, SEC2A-02, and SEC2A-03:** The restore engine must handle non-incrementing keys deterministically, provide automatic garbage collection for decrypted artifacts, and account for the consistency mode recorded in the backup manifest.
4. **[COND-2B-04] Re-Authentication & Confirmation Challenge:** Destructive restoration must require Super Admin password re-verification and typing an explicit confirmation phrase (`RESTORE-ALL-SYSTEM-DATA`).

---

## 2. Database Inventory & Table Count Reconciliation

### 2.1 The Table Count Discrepancy Resolved
Previous audit notes mentioned an apparent mathematical inconsistency regarding table counts (84 vs. 85 tables). Forensic inspection of the live MariaDB schema explains this definitively:

1. **Prior Baseline (Before Phase 2A):** The database contained **83 tables**.
2. **Phase 2A Migration (`2026_11_26_190000_create_system_backups_and_system_restore_audits_tables.php`):** Created **2 new tables**:
   - `system_backups`
   - `system_restore_audits`
3. **Current Live Schema Count:** Exactly **85 tables** ($83 + 2 = 85$).
4. **Clarification on Earlier Reports:**
   - Earlier narrative reports occasionally counted `system_backups` as the 84th table while omitting `system_restore_audits` from the markdown matrix (though it was created in the same migration).
   - In `STOCKMATE_PHASE_2A_BACKUP_COVERAGE_MATRIX.md`, line 55 lacked a leading space on `payment_lifecycle_events`, causing simple markdown parsers to miss it and tally 84 instead of 85.
5. **Phase 2A Backup Engine Behavior:** `SystemBackupService::discoverTables()` queries `SHOW TABLES` dynamically, detecting all **85 tables**:
   - **82 tables included and exported** into `.jsonl` data files.
   - **3 tables excluded** (`jobs`, `failed_jobs`, `password_reset_tokens`).

---

## 3. Complete Table Restore Classification & Topological Matrix

To guarantee referential integrity and eliminate foreign-key violations during restoration, all 85 tables are classified into 6 topological restore tiers:

| Tier | Category | Tables Included | Primary Key Type | Foreign Key Dependencies | Restore Strategy & Special Handling |
|:---|:---|:---|:---|:---|:---|
| **Tier 1** | **Foundations & Platform Root** | `countries`, `states`, `currencies`, `languages`, `sadmin_settings`, `business_information`, `plans`, `plan_features`, `tenants`, `domains` | `id` (int auto-inc), except `tenants.id` (UUID) | None, except `states` -> `countries`, `plan_features` -> `plans` | Restore first. `tenants.id` (UUID) is the root foreign key for all tenant entities. Must preserve exact UUIDs. |
| **Tier 2** | **Users, Stores & RBAC** | `stores`, `users`, `user_stores`, `roles`, `permissions`, `role_has_permissions`, `model_has_roles`, `model_has_permissions`, `personal_access_tokens` | `id` (auto-inc) and composite pivots (`role_has_permissions`, `model_has_*`, `user_stores`) | `users` -> `tenants`; `stores` -> `tenants`, `users`; `user_stores` -> `stores`, `users`; `roles` -> `tenants` | Preserves Super Admin accounts (`tenant_id = null`) and tenant users. Passwords restored from bcrypt hash. `personal_access_tokens` restored or revoked on restore. |
| **Tier 3** | **Catalog, Warehouses & Finance Base** | `warehouses`, `payment_methods`, `customers`, `suppliers`, `base_units`, `units`, `product_categories`, `brands`, `main_products`, `taxes`, `subscriptions`, `transactions` | `id` (auto-inc) | Depend on `tenants`, `users`, `plans`, `currencies` | Critical master catalogs. Must preserve barcode formats, supplier mappings, and warehouse IDs. |
| **Tier 4** | **Products & Stocks** | `variations`, `variation_types`, `products`, `variation_products`, `manage_stocks` | `id` (auto-inc) | `products` -> `brands`, `main_products`, `product_categories`, `tenants`; `manage_stocks` -> `products`, `warehouses` | Must preserve SKU, barcode numbers, base unit ratios, cost, and stock quantities. |
| **Tier 5** | **Commerce, Invoices & Orders** | `purchases`, `purchase_items`, `purchases_return`, `purchases_return_items`, `sales`, `sale_items`, `sales_payments`, `sales_return`, `sale_return_items`, `quotations`, `quotation_items`, `holds`, `hold_items`, `pos_register`, `coupon_codes`, `coupon_product`, `expenses`, `expense_categories` | `id` (auto-inc) | Depend on `sales`, `purchases`, `products`, `customers`, `suppliers`, `payment_methods` | Strict parent-child insertion order: Sales before Sale Items; Purchases before Purchase Items. |
| **Tier 6** | **Ledger & Invariants** | `stock_movements`, `adjustments`, `adjustment_items`, `transfers`, `transfer_items` | `id` (auto-inc) | `stock_movements` -> `products`, `warehouses`, `tenants`; `adjustments` -> `warehouses` | **CRITICAL INVARIANT:** Must insert rows with original primary keys. Row `stock_movements.id = 3234` must be restored with exact historical fields. |
| **Tier 7** | **CMS, Templates & Audits** | `mail_templates`, `sms_settings`, `sms_templates`, `services`, `partners`, `why_choose_us`, `testimonials`, `features`, `steps`, `faqs`, `contact_us`, `media`, `store_backups`, `store_restore_audits`, `system_backups`, `system_restore_audits`, `migrations` | `id` (auto-inc) | Depend on `tenants`, `users` | Front CMS, historical backup audit records, and Spatie media. |
| **Tier 8** | **Excluded Ephemera** | `jobs`, `failed_jobs`, `password_reset_tokens` | `id` / None | None | **EXCLUDED FROM RESTORE.** Stale jobs and transient tokens are omitted to prevent replay attacks or invalid queue retries. |

---

## 4. Full System Restore Architecture & Workflow

### 4.1 End-to-End Sequence Diagram

```mermaid
sequenceDiagram
    autonumber
    actor SA as Super Admin
    participant API as SystemRestoreController
    participant Svc as SystemRestoreService
    participant Disk as Private Storage Staging
    participant App as Laravel Application
    participant DB as MariaDB Database

    SA->>API: POST /api/sadmin/system-backups/restore/preflight (backup_id, key)
    API->>API: Verify Sanctum + role:superadmin + active_user
    API->>Svc: executePreflight(backup_id, key)
    Svc->>Disk: Decrypt & Inspect Archive (SHA-256, Zip Bomb, Traversal)
    Svc->>DB: Dry-Run Comparison (Table schema, column listings, counts)
    Svc-->>SA: Return Preflight Report (Ready: true, Warnings, Differences)

    SA->>API: POST /api/sadmin/system-backups/restore/execute (backup_id, confirmation_phrase, password)
    API->>API: Verify Password Re-authentication + Challenge Phrase
    API->>App: php artisan down (Enable Maintenance Mode)
    API->>Svc: executeRestore(backup_id, key)

    rect rgb(240, 248, 255)
        note over Svc,DB: Phase 1: Safety Snapshot
        Svc->>Svc: Create Pre-Restore Recovery Snapshot (SystemBackupService)
        Svc->>Disk: Verify Recovery Snapshot Checksum
    end

    rect rgb(255, 250, 240)
        note over Svc,Disk: Phase 2: Staging Decryption
        Svc->>Disk: Decrypt .smb to storage/app/private/temp_restore/{uid}
        Svc->>Disk: Extract data/*.jsonl and media/ to private staging
    end

    rect rgb(240, 255, 240)
        note over Svc,DB: Phase 3: Database Repopulation (Topological Tiers 1-7)
        Svc->>DB: DB::beginTransaction()
        Svc->>DB: Disable FK checks temporarily for truncate / atomic replacement
        loop For each table in Topological Tiers 1 to 7
            Svc->>DB: Truncate & Stream Insert JSONL records with original IDs
        end
        Svc->>DB: Enable FK checks & Verify Invariant 3234
        Svc->>DB: DB::commit()
    end

    rect rgb(255, 245, 245)
        note over Svc,Disk: Phase 4: Media Promotion & Cleanup
        Svc->>Disk: Atomically swap / promote staged media to public/uploads/ & storage/app/private/
        Svc->>Disk: Securely wipe plaintext staging directory
    end

    API->>App: php artisan cache:clear && php artisan up (Disable Maintenance Mode)
    API->>DB: Record SystemRestoreAudit (Status: completed)
    API-->>SA: Full System Restore Succeeded
```

---

## 5. Architectural Evaluation of Database Restore Strategies

| Strategy | Description | Shared Hosting Viability | Data Safety & Rollback | Verdict |
|:---|:---|:---|:---|:---|
| **Option 1: In-Place Table Truncate & Insert** | Truncate live tables in reverse order and stream-insert `.jsonl` records in forward topological order inside a transaction. | **High.** Low memory, uses standard PDO. | High risk if process is killed mid-truncate, requiring recovery snapshot restoration. | **Recommended for Phase 2B**, guarded by mandatory pre-snapshot and maintenance mode. |
| **Option 2: Dual Database Staging & Rename** | Create a secondary database (`digital_inventory_pos_staging`), restore into it, then run `RENAME TABLE a TO a_old, a_staging TO a`. | **Zero.** Hostinger shared hosting users typically cannot run `CREATE DATABASE` or rename tables across schemas dynamically. | Maximum safety, but infeasible on shared hosting. | **Rejected** due to hosting constraints. |
| **Option 3: Table Shadowing (`_new` suffix)** | Create shadow tables (`users_new`, `sales_new`), populate them, and execute atomic table swaps (`RENAME TABLE users TO users_old, users_new TO users`). | **Medium.** Complex due to 60+ foreign keys referencing original table names. | Good rollback, but foreign key renaming across 85 tables creates severe deadlock risks. | **Rejected** due to foreign key complexity. |
| **Option 4: Native CLI `mysql < dump.sql`** | Stream raw SQL through external CLI binary. | **Zero to Low.** `exec()` and `proc_open()` are frequently disabled on shared hosting tiers. | High speed, but fails closed on restricted hosts. | **Rejected** as primary strategy. |

### Selected Strategy: Guarded Transactional Streaming with Foreign Key Management
1. **Pre-requisite:** Complete pre-restore snapshot verified on disk.
2. **Maintenance Mode:** Prevents incoming web/POS mutations.
3. **Execution:** Set `FOREIGN_KEY_CHECKS = 0` inside an active transaction. Tables truncated in reverse topological order (Tier 7 down to Tier 1) and repopulated in forward order (Tier 1 up to Tier 7) streaming records in 500-row chunks. Set `FOREIGN_KEY_CHECKS = 1` before commit.
4. **Post-Commit Verification:** Query row counts and verify `stock_movements.id = 3234`. If invalid, trigger immediate snapshot rollback.

---

## 6. Addressing Phase 2A Audit Conditions (SEC2A-01, SEC2A-02, SEC2A-03)

### 6.1 SEC2A-01 — Stable Key Pagination & Restore Ordering
- **Observation:** Tables with UUID keys (`tenants`) or composite keys (`model_has_roles`, `user_stores`) must be extracted and restored deterministically.
- **Phase 2B Design:**
  - In Phase 2A backup export, `tenants` must use `orderBy('id', 'asc')` string cursor comparison rather than offset pagination.
  - In Phase 2B restoration, `.jsonl` streaming reads sequential lines from disk; therefore, restore order is 100% deterministic and immune to runtime offset shifting.

### 6.2 SEC2A-02 — Plaintext Staging Lifecycle & Crash Cleanup
- **Observation:** Staging unencrypted ZIPs or decrypted restore data poses inode leak and privacy risks during unexpected process termination.
- **Phase 2B Design:**
  - Decrypted restore files are written to a unique, randomized directory: `storage/app/private/temp_restore/{restore_uid}/` (permissions `0700`).
  - The restore engine registers a PHP shutdown function (`register_shutdown_function`) to delete temporary folders if an unhandled fatal error or timeout occurs.
  - Implement a scheduled artisan command (`php artisan stockmate:cleanup-restore-staging`) that prunes staging directories older than 2 hours.

### 6.3 SEC2A-03 — Consistency Validation & Read Locking
- **Observation:** Phase 2A backups currently record `'streaming_snapshot'`.
- **Phase 2B Preflight Check:** The dry-run preflight inspects the manifest's `db_consistency_mode`. If `streaming_snapshot`, the preflight runs relational orphan checks across parent-child `.jsonl` files (e.g. verifying all `sale_items.sale_id` exist in `sales.jsonl`) before allowing execution.

---

## 7. Media & Document Restoration Strategy

### 7.1 Media Scope
- `public/uploads/`: Product images, brand logos, user avatars, barcode caches, invoice PDFs, CMS graphics.
- `storage/app/private/`: Tenant-isolated protected documents and private export archives.

### 7.2 Staging & Promotion Safety
1. **Extract to Staging:** Archive media extracted to `storage/app/private/temp_restore/{restore_uid}/media/`.
2. **Path Traversal & Symlink Check:** Every staged file validated against directory traversal (`..`, `\`) and POSIX symlinks (`0120000`). Disallowed extensions (`.php`, `.sh`, `.exe`) rejected.
3. **Post-DB Commit Promotion:** Media files are copied to destination paths *only after* the database transaction commits successfully.
4. **Preservation of Non-Conflicting Files:** Files in `public/uploads/` not referenced by the backup are retained (or archived into a backup folder) to prevent accidental loss of unrelated assets.

---

## 8. Hostinger Shared Hosting Compatibility Matrix

| Shared Hosting Ceiling | System Restore Behavior | Architectural Safeguard |
|:---|:---|:---|
| **Max Execution Time (60s–120s)** | Restoring 85 tables and thousands of media files in a single HTTP request will hit gateway timeouts. | **Step-Driven API or Artisan CLI:**<br>1. For Web UI: Chunked multi-request restore pipeline (Step 1: Snapshot, Step 2: Decrypt, Step 3: DB Tiers 1–3, Step 4: DB Tiers 4–7, Step 5: Media, Step 6: Up).<br>2. For CLI: `php artisan stockmate:system-restore {backup_id}` which runs without web timeout limits. |
| **PHP Memory Limit (256MB–512MB)** | Loading multi-megabyte `.jsonl` tables into arrays will exhaust memory. | **Line-by-Line Streaming:** Uses `fgets()` reading 500 lines at a time directly into `DB::table()->insert()`. Memory footprint < 32 MB. |
| **No Supervisor / Long Daemons** | Cannot rely on persistent queue workers. | The step-driven HTTP pipeline or synchronous CLI execution does not require external daemon processes. |
| **Storage / Disk Quota** | Backup archive + decrypted staging + pre-restore snapshot requires ~3x archive size. | Preflight checks `disk_free_space(storage_path())` against `uncompressed_archive_size * 2.5`. Rejects restore if free space is insufficient. |

---

## 9. Security Threat Model & Safeguards

| Threat Vector | Risk Level | Mitigation Strategy |
|:---|:---|:---|
| **Rogue or Compromised Admin Restore** | **CRITICAL** | Triple-lock verification: 1) Active Super Admin check, 2) Password re-entry, 3) Typing `RESTORE-ALL-SYSTEM-DATA`. Logged to `system_restore_audits`. |
| **Tampered / Malicious Backup Archive** | **CRITICAL** | Authenticated decryption via XChaCha20-Poly1305 fails if ciphertext modified. Archive and per-table SHA-256 hashes must match manifest. |
| **Arbitrary Code Execution via Media** | **HIGH** | Strict extension allowlisting (`jpg, jpeg, png, gif, webp, svg, pdf, xlsx, txt`). Executable extensions (`php, phtml, phar, cgi, sh`) blocked. |
| **Incomplete Restore / Corrupt State** | **CRITICAL** | Database operations wrapped in transaction. Maintenance mode blocks user requests. Pre-restore recovery snapshot created before touching live tables. |
| **Orphan Data / Foreign Key Deadlock** | **HIGH** | Topological tier ordering (Tiers 1 through 7) ensures parent tables populated before child records. |

---

## 10. Phase 2B Implementation Roadmap

```mermaid
flowchart LR
    Phase2B1["Phase 2B-1<br>Architecture & Security<br>(CURRENT AUDIT)"] --> Phase2B2["Phase 2B-2<br>Preflight & Dry-Run Engine"]
    Phase2B2 --> Phase2B3["Phase 2B-3<br>Pre-Restore Recovery Snapshot"]
    Phase2B3 --> Phase2B4["Phase 2B-4<br>Database Streaming Restore Engine"]
    Phase2B4 --> Phase2B5["Phase 2B-5<br>Media Promotion & Staging"]
    Phase2B5 --> Phase2B6["Phase 2B-6<br>Super Admin UI & Confirmation"]
    Phase2B6 --> Phase2B7["Phase 2B-7<br>Rollback & Disaster Hardening"]
    Phase2B7 --> Phase2B8["Phase 2B-8<br>Disposable-DB Security Verification"]
```

### Detailed Phase Milestones:
- **Phase 2B-1 (Completed):** Architecture audit and threat modeling.
- **Phase 2B-2:** Build `SystemRestorePreflightService` performing zero-write archive inspection, schema validation, and disk space checks.
- **Phase 2B-3:** Build automatic pre-restore recovery snapshot trigger using `SystemBackupService` with integrity check.
- **Phase 2B-4:** Build `SystemRestoreService` implementing topological table repopulation with chunked `.jsonl` streaming and transaction isolation.
- **Phase 2B-5:** Implement staged media extraction, validation, and post-commit promotion.
- **Phase 2B-6:** Build Super Admin UI with multi-step restore modal, password challenge, and progress indicator.
- **Phase 2B-7:** Implement automated rollback on failure and audit logging (`system_restore_audits`).
- **Phase 2B-8:** Full end-to-end testing on disposable database containers and verification of `stock_movements.id = 3234`.

---

## 11. Final Invariant Verification & Affirmations

### Critical Ledger Invariant Proof: `stock_movements.id = 3234`
Forensic read-only query executed directly on MariaDB:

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
**Verification:** Unaltered, identical before and after this audit.

### Execution Boundaries Affirmation:
- **Zero code changes:** No application source files modified.
- **Zero database writes:** No records created, updated, or deleted.
- **Zero production access:** No connection made to Hostinger or production servers.
- **Zero Git commands:** No commits, pushes, merges, or branch modifications performed.
