# STOCKMATE — SUPER ADMIN FULL SYSTEM BACKUP & RESTORE
## Comprehensive Architecture & Security Audit (Phase 2)

**Execution Date:** 2026-11-26  
**Auditor:** Antigravity (Google DeepMind Agent)  
**Scope:** Architecture Audit & System Design ONLY (Local Development Environment)  
**Strict Safety Bounds:** Read-only inspection. No modifications to code, database, migrations, or React assets. No connection to Hostinger production. `stock_movements.id = 3234` preserved and untouched.

---

## 1. Executive Summary

StockMate is a multi-tenant Laravel + React POS and SaaS platform. While **Phase 1** established a store-scoped backup and restore system (`StoreBackupService` / `StoreRestoreService`) allowing individual Store Admins to create and safe-merge backups of their single store context, **Phase 2** addresses a fundamentally different requirement: **A Super Admin-only Full System Backup & Restore feature**.

A Super Admin Full System Backup must:
1. Snapshot the **entire platform state** across all tenants, stores, platform-level SaaS configurations, multi-gateway billing records, RBAC permissions, and CMS data.
2. Archive all uploaded business media (`public/uploads/`) and tenant-scoped private documents (`storage/app/private/`).
3. Maintain full referential integrity across 80+ database tables, preserving original primary keys, tenant UUIDs, polymorphic associations, foreign keys, and sensitive financial/inventory ledgers.
4. Support full platform disaster recovery and server-to-server migration without data corruption or orphan records.
5. Operate reliably within the resource constraints of Hostinger shared hosting (PHP memory limits, execution time ceilings, process killing, upload ceilings).

This audit provides the complete architectural blueprint, table classification, dependency graph, storage map, security safeguards, restore orchestration, UI/UX workflow, and Hostinger compatibility matrix.

---

## 2. Existing Application Architecture Audit

### 2.1 Multi-Tenant Model & Identity Hierarchy
- **Tenancy Architecture:** Implemented via Stancl Tenancy (`stancl/tenancy`) and custom traits (`Multitenantable`, `BelongsToTenant`).
- **Tenant Key:** `tenants.id` uses UUID format (e.g., `f58e82d5-2dd0-460a-be33-2a6b8cda9ad1`).
- **Store Key:** `stores.id` is an auto-incrementing integer. A tenant owns one or more stores (`stores.tenant_id -> tenants.id`).
- **User Ownership:** 
  - Global Super Admins have `users.tenant_id = NULL` and role `superadmin`.
  - Store Admins and staff have `users.tenant_id = {tenant_uuid}`.
  - Multi-store assignments are tracked in `user_stores` (`user_id`, `store_id`).
- **Context Switching:** Store-level operations resolve tenant context through `tenant()` or user `tenant_id`. Super Admin operations bypass tenant global scopes using `withoutGlobalScopes()`.

### 2.2 Table Population Summary
The live database contains **84 tables** spanning 7 distinct functional categories:
- **Total Tables:** 84
- **Tenant-Scoped Tables (containing `tenant_id`):** 36 tables
- **Store-Scoped Tables (containing `store_id`):** 4 tables (`tenants`, `user_stores`, `store_backups`, `store_restore_audits`)
- **Global / Shared Tables:** 44 tables (including SaaS plans, subscriptions, global currencies, countries, languages, CMS, migrations, spatie RBAC)

---

## 3. Database Backup Design & Coverage Matrix

### 3.1 Table Classification & Coverage Matrix

| Table Category | Tables Included | Tenant Scoped? | Special Considerations & Handling |
| :--- | :--- | :--- | :--- |
| **1. Global SaaS & Platform** | `tenants`, `stores`, `user_stores`, `domains`, `plans`, `plan_features`, `currencies`, `countries`, `states`, `languages`, `sadmin_settings`, `business_information` | Mixed (`tenants` is root) | Must restore first. `tenants.id` (UUID) is the primary relational root for all tenant data. |
| **2. Authentication & RBAC** | `users`, `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions`, `personal_access_tokens`, `password_reset_tokens` | Partial (`roles` has `tenant_id`, `permissions` is global) | Passwords remain bcrypt-hashed. `personal_access_tokens` should be excluded or invalidated during full restore to force re-authentication. |
| **3. Financial, Billing & Gateways** | `subscriptions`, `transactions`, `payment_methods`, `payment_intents`, `payment_lifecycle_events`, `payment_reconciliations`, `payment_recovery_audits`, `payment_webhook_events` | Mixed | Strict ledger tables. Must preserve exact amounts, currencies, gateway IDs, correlation tokens, and timestamps. Never alter or regenerate IDs. |
| **4. Inventory & Catalog** | `main_products`, `products`, `variation_types`, `variations`, `variation_products`, `product_categories`, `brands`, `base_units`, `units`, `taxes`, `manage_stocks`, `warehouses` | Yes (`tenant_id`) | Must preserve barcodes, base unit ratios, cost/price structures, and warehouse linkages. |
| **5. Core Commerce & POS** | `sales`, `sale_items`, `sales_payments`, `sales_return`, `sale_return_items`, `purchases`, `purchase_items`, `purchases_return`, `purchases_return_items`, `quotations`, `quotation_items`, `holds`, `hold_items`, `pos_register`, `coupon_codes`, `coupon_product`, `customers`, `suppliers` | Yes (`tenant_id`) | Strict relational trees: Sales -> Sale Items / Payments; Purchases -> Purchase Items. Foreign keys must be restored parent-first. |
| **6. Stock Ledger & Inventory Invariants** | `stock_movements`, `adjustments`, `adjustment_items`, `transfers`, `transfer_items` | Yes (`tenant_id`) | **CRITICAL:** `stock_movements.id = 3234` and the entire ledger must be dumped and restored verbatim. Never renumber auto-increments. |
| **7. Expenses, Communications & CMS** | `expense_categories`, `expenses`, `mail_templates`, `sms_settings`, `sms_templates`, `hero_section`, `front_cms`, `services`, `partners`, `why_choose_us`, `testimonials`, `features`, `steps`, `faqs`, `contact_us` | Mixed | CMS is global; SMS/Mail templates are tenant-customizable. |
| **8. Audit & Backup Management** | `store_backups`, `store_restore_audits`, `system_backups` *(proposed)*, `system_restore_audits` *(proposed)* | Yes / Global | Historical audit trail. |
| **9. Framework & Ephemeral (EXCLUDE)** | `jobs`, `failed_jobs`, `migrations` *(conditional)* | No | Ephemeral queues must be flushed/excluded to prevent stale job retries post-restore. |

---

### 3.2 Foreign Key Dependency Graph & Safe Restoration Order

To prevent foreign-key constraint violations during restoration without relying entirely on disabling `FOREIGN_KEY_CHECKS` (which risks silent orphan creation), tables must follow a topological restore order:

```mermaid
flowchart TD
    subgraph Phase1["1. Foundations & Root Entities"]
        C[countries] --> S[states]
        CU[currencies]
        L[languages]
        SS[sadmin_settings]
        P[plans] --> PF[plan_features]
        T[tenants]
    end

    subgraph Phase2["2. Core Tenant Structure & RBAC"]
        T --> ST[stores]
        T --> U[users]
        ST --> US[user_stores]
        U --> US
        PERM[permissions]
        T --> R[roles]
        R --> RHP[role_has_permissions]
        PERM --> RHP
        U --> MHR[model_has_roles]
        U --> MHP[model_has_permissions]
    end

    subgraph Phase3["3. Warehouses, Catalog & Financial Base"]
        T --> W[warehouses]
        T --> PM[payment_methods]
        T --> SUP[suppliers]
        T --> CUST[customers]
        T --> BU[base_units] --> UN[units]
        T --> PC[product_categories]
        T --> BR[brands]
        T --> MP[main_products]
    end

    subgraph Phase4["4. Products & Stock Records"]
        MP --> PROD[products]
        PC --> PROD
        BR --> PROD
        PROD --> MS[manage_stocks]
        W --> MS
    end

    subgraph Phase5["5. Commercial Transactions"]
        PROD --> PURCH[purchases]
        SUP --> PURCH
        PURCH --> PI[purchase_items]
        PROD --> PI

        PROD --> SALE[sales]
        CUST --> SALE
        SALE --> SI[sale_items]
        SALE --> SP[sales_payments]
        PM --> SP
    end

    subgraph Phase6["6. Stock Movement & Inventory Ledger"]
        SALE --> SM[stock_movements]
        PURCH --> SM
        PROD --> SM
        W --> SM

        T --> ADJ[adjustments] --> ADJI[adjustment_items]
        T --> TR[transfers] --> TRI[transfer_items]
    end
```

### 3.3 What Can Be Reused vs. What Requires New Architecture

| Component | Store Backup (Phase 1) Implementation | Super Admin Full Backup (Phase 2) Requirement | Reuse Assessment |
| :--- | :--- | :--- | :--- |
| **Query Scoping** | Hardcoded `$tenantId` and `$storeId` filters on 44 tables. | No tenant filter; dumps all 84 tables globally. | **Cannot reuse query loop directly.** Must build dedicated `SystemBackupService` querying full tables. |
| **Sanitization** | Strips payment secrets, SMTP passwords, and user password hashes. | Full disaster recovery requires preserving encrypted configs and bcrypt user credentials. | **Different requirements:** User passwords and credentials *must* be backed up (with archive encryption) to enable seamless full-system recovery. |
| **Archive Format** | ZIP containing `manifest.json`, `data/{table}.json`, `media/...` | SQL Dump + JSON Metadata + Media ZIP or single structured `.tar.gz`/`.zip`. | **Can adapt archive format:** Streaming chunked JSON or native `mysqldump` script + manifest. |
| **Zip Bomb Defense** | 500MB / 10,000 files / 50:1 ratio limits. | Full system contains all tenants; 500MB is too low for enterprise stores. | **Need configurable thresholds:** e.g., 5GB uncompressed ceiling, 100,000 files, ratio checks. |
| **Restore Strategy** | Safe Merge (inserts missing records only, skips existing). | Full Recovery Mode (restores exact point-in-time state). | **Cannot reuse safe merge.** Full restore requires staging DB or maintenance-mode atomic table replacement. |

---

## 4. Filesystem Storage Audit

### 4.1 Persistent Storage Locations

```
public/uploads/
├── brand_image/          [Persistent] Brand logos
├── feature_image/        [Persistent] SaaS landing page feature icons
├── freshmart/            [Persistent] Tenant-specific custom theme assets
├── main_product/         [Persistent] Catalog main product images
├── northstar/            [Persistent] Tenant-specific custom theme assets
├── partner_img/          [Persistent] SaaS landing page partner logos
├── product_barcode/      [Persistent] Generated 1D/2D barcode cache (re-generable but critical for offline speed)
├── sales/                [Persistent] Generated sales receipts and invoice PDFs
├── service_icon/         [Persistent] Front CMS service icons
├── settings/             [Persistent] System logos, favicon, store logos
├── step_image/           [Persistent] Front CMS onboarding steps
├── testimonial_image/    [Persistent] Front CMS testimonial avatars
├── user_image/           [Persistent] User and staff profile avatars
└── why_choose_image/     [Persistent] Front CMS graphics

storage/app/
├── private/              [CRITICAL] Tenant-isolated private documents (exports, payroll, tax forms)
│   ├── {tenant_uuid}/    Tenant private storage
│   └── tenants/          Protected IDOR-safe export directories
└── public/               Standard Laravel storage symlink targets
```

### 4.2 Exclusions (Ephemeral & Cache Files)
The following directories must **never** be included in the backup archive:
- `storage/framework/cache/` (application data cache)
- `storage/framework/sessions/` (active user sessions; prevents session hijacking and token pollution)
- `storage/framework/views/` (compiled Blade templates)
- `storage/logs/` (Laravel application logs; can be multi-gigabyte text files)
- `storage/app/private/temp_restore/` (temporary staging folders)
- `node_modules/`, `vendor/`, `.git/` (application runtime/code directories)

---

## 5. Security & Threat Assessment

### 5.1 Threat Matrix & Proposed Mitigations

| Threat Vector | Severity | Vulnerability Description | Mandatory Mitigation |
| :--- | :--- | :--- | :--- |
| **Unauthorized Access (IDOR / Privilege Escalation)** | **CRITICAL** | Store Admin or external user invokes Super Admin backup endpoints. | Strict route middleware: `auth:sanctum`, `role:superadmin`, `active_user`. Dedicated `SystemBackupPolicy` verifying `isSuperAdmin()`. |
| **Credential & Secret Exposure** | **HIGH** | Full system backup archive contains DB credentials, mail secrets, and bcrypt passwords. | Archives stored strictly in `storage/backups/system/` (outside `public_html`). AES-256-GCM encryption on archive files using application master key or admin-provided passphrase. |
| **Arbitrary File Overwrite (Traversal)** | **CRITICAL** | Malicious archive containing `../../.env` or `../../index.php` uploaded during restore. | Enforce POSIX symlink detection (`($attr >> 16) & 0170000 === 0120000`), canonical path resolution against staging root, and strict filename sanitization. |
| **Denial of Service (Zip Bomb / Disk Exhaustion)** | **HIGH** | Compressed archive expands to 100GB, exhausting Hostinger inode or disk quotas. | Pre-extraction inspection of uncompressed size (`statIndex`), entry count, and compression ratio before decompression. |
| **Incomplete Restore / Corrupt State** | **CRITICAL** | Process killed by PHP timeout midway through restore, leaving database half-populated and stores broken. | 1. Mandatory pre-restore snapshot.<br>2. Maintenance mode activation (`php artisan down`).<br>3. Transaction-wrapped or dual-database staging before swapping. |
| **Audit Tampering** | **MEDIUM** | Attacker creates or deletes backups without leaving an audit log. | Immutable database audit table `system_backup_audits` logging actor ID, IP address, user agent, backup UID, action type, and status. |

---

## 6. Full System Restore Architecture

### 6.1 The Challenge of Full System Restoration
Restoring a single store (Phase 1) is relatively safe because it uses `safe_merge` to insert missing tenant rows while the rest of the application runs. 

In contrast, a **Full System Restore** impacts **every tenant, user, product, sale, and payment** across the entire installation. Performing a full database wipe and reload while the application is actively serving requests will cause:
- Race conditions (orders placed while tables are dropped).
- Orphan records (foreign keys referencing tables being recreated).
- Lock timeouts and HTTP 500 errors.

### 6.2 Recommended 8-Step Full System Restore Workflow

```mermaid
sequenceDiagram
    autonumber
    actor SA as Super Admin
    participant API as SystemRestoreService
    participant Disk as Private Staging
    participant DB as MariaDB Database
    participant App as Laravel Application

    SA->>API: Initiate Restore (Upload Archive + Confirm)
    API->>API: Verify Super Admin Role & Password Re-entry
    API->>Disk: Inspect Archive (Checksum, Zip Bomb, Traversal)
    API->>App: Enable Maintenance Mode (php artisan down)
    API->>Disk: Create Pre-Restore Safety Snapshot
    API->>Disk: Extract media and data to storage/app/private/temp_restore/{uid}
    API->>DB: DB::transaction() or Database Staging Replay
    loop In Topological Order (Phase 1 to 6)
        API->>DB: Truncate / Re-populate Tables with Original Primary Keys
    end
    API->>Disk: Promote Staged Media to public/uploads/ and storage/app/private/
    API->>DB: DB::commit()
    API->>App: Flush Caches (cache:clear, config:clear, route:clear)
    API->>App: Disable Maintenance Mode (php artisan up)
    API->>SA: Restore Complete (Audit Logged)
```

### 6.3 Interruption & Failure Recovery
- If restore fails **before DB transaction commit**: `DB::rollBack()` runs automatically. Maintenance mode is deactivated, and temporary staging files are deleted.
- If restore fails **due to a hard PHP timeout / memory crash**: The application remains in maintenance mode displaying a recovery message. The Super Admin can trigger automatic rollback to the pre-restore snapshot via CLI (`php artisan stockmate:restore-snapshot {snapshot_id}`) or from the Super Admin recovery screen.

---

## 7. Super Admin UI/UX Design

The proposed Super Admin Full System Backup interface will integrate seamlessly into the existing Super Admin dashboard under:

**Super Admin Panel → Settings → System Backup & Restore** (`/app/admin/system-backup`)

### 7.1 Proposed Component Breakdown
1. **Header & Status Banner:**
   - Active System Status (Normal / Maintenance Mode).
   - Storage Health Card: Total Disk Usage, Free Disk Space, Inode usage, Last Backup Timestamp.
2. **Action Bar:**
   - **"Create Full System Backup"** (Modal: options to include/exclude media, set description, encrypt archive).
   - **"Upload & Restore Backup"** (Restricted modal with multi-step confirmation).
3. **Backup History Table:**
   - Columns: Backup ID, Date/Time, File Size, DB Record Count, Media File Count, Checksum (SHA-256), Status, Actions.
   - Actions: Inspect Manifest, Verify Checksum, Download, Delete.
4. **Destructive Restore Modal (Safety First):**
   - Step 1: Upload Archive & Run Dry-Run Pre-Flight Inspection (validates versions, tables, disk space).
   - Step 2: System Warning Banner ("This action will place the entire platform into Maintenance Mode and replace all tenant data").
   - Step 3: Type confirmation phrase: `RESTORE-ALL-SYSTEM-DATA` + Super Admin Password.
   - Step 4: Progress Bar with live status updates (Creating Pre-Snapshot -> Extracting -> Restoring Tables -> Finalizing).

---

## 8. Hostinger Shared Hosting Compatibility Assessment

Hostinger shared/business hosting imposes specific resource boundaries that govern how backup and restore must be engineered:

| Resource Constraint | Hostinger Shared Limits | Architectural Impact | Solution / Engineering Design |
| :--- | :--- | :--- | :--- |
| **PHP `max_execution_time`** | Typically 60–120s (web requests) | Creating a multi-gigabyte ZIP or dumping 1M records in one HTTP request will hit 504 Gateway Timeout. | **Chunked / Queue-backed Processing:** Implement backup generation via chunked database iteration (`chunk(500)`). Support asynchronous generation via Laravel Queues or chunked HTTP step execution. |
| **PHP `memory_limit`** | 256MB – 512MB | Loading entire database tables or entire files into PHP memory will crash (`Allowed memory size exhausted`). | **Stream Processing:** Stream JSON table exports directly to disk file handles. Never buffer raw images in memory. |
| **PHP `upload_max_filesize`** | Typically 128MB – 256MB | Large full-system backup files cannot be uploaded in a single standard multipart form post. | **Chunked File Uploads:** Use Resumable.js or slice-based multi-part upload for restore archives, reassembling on the server. |
| **`mysqldump` / `exec()` Availability** | Often disabled (`exec`, `system`, `proc_open` restricted on shared tiers) | Cannot rely exclusively on external `mysqldump` CLI binaries. | **Pure PHP Database Dumper:** The core implementation must use Eloquent/DB streaming chunks as primary, with native `mysqldump` as an optional performance accelerator if `exec()` is available. |
| **Disk Space / Inodes** | Varies by plan (e.g. 50GB – 200GB) | Accumulating unpruned backups will rapidly exhaust hosting storage. | **Automated Retention Policy:** Keep last 5 daily backups, 2 weekly backups, and auto-prune older snapshots with audit tracking. |

---

## 9. Proposed Architecture Components (Services, Models, Routes)

### 9.1 Database Tables (Migration Plan)
```sql
-- 1. system_backups table
CREATE TABLE `system_backups` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `backup_uid` VARCHAR(64) NOT NULL UNIQUE,
    `user_id` INT UNSIGNED NOT NULL,
    `filename` VARCHAR(255) NOT NULL,
    `disk` VARCHAR(50) NOT NULL DEFAULT 'local',
    `file_path` VARCHAR(255) NOT NULL,
    `file_size` BIGINT UNSIGNED NOT NULL DEFAULT 0,
    `table_counts` JSON NULL,
    `media_counts` JSON NULL,
    `checksum` VARCHAR(64) NOT NULL,
    `manifest` JSON NULL,
    `is_encrypted` BOOLEAN NOT NULL DEFAULT FALSE,
    `status` ENUM('pending', 'in_progress', 'completed', 'failed', 'verified') NOT NULL DEFAULT 'pending',
    `error_message` TEXT NULL,
    `created_at` TIMESTAMP NULL,
    `updated_at` TIMESTAMP NULL,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
);

-- 2. system_restore_audits table
CREATE TABLE `system_restore_audits` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `restore_uid` VARCHAR(64) NOT NULL UNIQUE,
    `backup_uid` VARCHAR(64) NULL,
    `user_id` INT UNSIGNED NOT NULL,
    `source_filename` VARCHAR(255) NOT NULL,
    `tables_restored` JSON NULL,
    `media_files_restored` INT UNSIGNED NOT NULL DEFAULT 0,
    `pre_restore_snapshot_path` VARCHAR(255) NULL,
    `status` ENUM('started', 'completed', 'failed', 'rolled_back') NOT NULL,
    `failure_reason` TEXT NULL,
    `ip_address` VARCHAR(45) NULL,
    `user_agent` TEXT NULL,
    `created_at` TIMESTAMP NULL,
    `updated_at` TIMESTAMP NULL,
    FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
);
```

### 9.2 Backend Classes & Services
- `App\Models\SystemBackup`: Model for tracking system-wide backup archives (global, no `Multitenantable` trait).
- `App\Models\SystemRestoreAudit`: Model for recording full platform restore executions.
- `App\Services\SystemBackupService`: Global engine that dumps all 84 tables, creates `manifest.json`, packages `public/uploads` and `storage/app/private`, computes SHA-256, and stores outside webroot.
- `App\Services\SystemRestoreService`: Global restore engine that validates archives, manages maintenance mode, creates pre-restore snapshots, and safely repopulates database tables in topological dependency order.
- `App\Http\Controllers\Sadmin\SystemBackupController`: API controller handling create, list, download, inspect, verify, restore, and delete endpoints.
- `App\Policies\SystemBackupPolicy`: Authorization policy ensuring only `superadmin` role users can invoke operations.

### 9.3 API Routes (`routes/sadmin.php`)
```php
Route::middleware(['auth:sanctum', 'role:superadmin', 'verified', 'active_user'])->group(function () {
    Route::get('system-backups', [SystemBackupController::class, 'index']);
    Route::post('system-backups', [SystemBackupController::class, 'store']);
    Route::get('system-backups/{systemBackup}/download', [SystemBackupController::class, 'download']);
    Route::post('system-backups/inspect', [SystemBackupController::class, 'inspect']);
    Route::post('system-backups/verify/{systemBackup}', [SystemBackupController::class, 'verify']);
    Route::post('system-backups/restore', [SystemBackupController::class, 'restore']);
    Route::get('system-backups/audits', [SystemBackupController::class, 'audits']);
    Route::delete('system-backups/{systemBackup}', [SystemBackupController::class, 'destroy']);
});
```

---

## 10. Phased Implementation Roadmap

When authorized by the project owner, implementation should proceed in four controlled phases:

- **Phase 2A — Backend Foundation & Safe Dumper:**
  - Create migrations for `system_backups` and `system_restore_audits`.
  - Implement `SystemBackupService` with topological table iteration, chunking, manifest generation, and SHA-256 hashing.
  - Implement `SystemBackupController` endpoints and RBAC policies.
  - Automated tests verifying complete multi-tenant table dumping.
- **Phase 2B — Restore Engine & Safety Gates:**
  - Implement `SystemRestoreService` with pre-restore snapshotting, maintenance mode toggling, zip bomb defense, and topological table repopulation.
  - Build atomic rollback mechanisms for unexpected database errors.
  - Integration tests verifying full disaster recovery without data corruption.
- **Phase 2C — Super Admin Frontend Interface:**
  - Create React components under `resources/pos/src/components/admin/SystemBackup/`.
  - Register route `/app/admin/system-backup` in `adminRoute` and `asideConfig.js`.
  - Add multi-language localization keys (`en.json`).
  - Compile production assets (`npm run prod`).
- **Phase 2D — Verification & Invariant Testing:**
  - Verify `stock_movements.id = 3234` and ledger integrity across full backup and restore cycles.
  - Execute full test suite (223+ tests) to ensure zero regressions.

---

## 11. Final Recommendation

The proposed architecture cleanly separates **Store-Wise Backups** (tenant-isolated safe merges) from **Full System Backups** (global disaster recovery and hosting migration). By utilizing chunked table streaming, topological dependency ordering, pre-restore snapshots, and strict Super Admin RBAC boundaries, the system will achieve production-grade resilience while remaining fully compatible with Hostinger's shared hosting environment.
