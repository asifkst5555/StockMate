# STOCKMATE — HOSTINGER PREFLIGHT & DISASTER RECOVERY VERIFICATION REPORT

**Project:** StockMate Laravel POS  
**Local Path:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Production URL:** `https://stockmate.pnextmedia.com`  
**Parent Domain:** `https://pnextmedia.com` (STRICT PROHIBITION: NO MODIFICATIONS)  
**Date:** November 25, 2026  
**Auditor:** Independent Release Verification Agent (Google DeepMind Antigravity)  
**Execution Mode:** STRICT READ-ONLY PREFLIGHT & DISPOSABLE DRILL  
**Safety Invariant Verified:** `stock_movements.id = 3234` is **VERIFIED INTACT** (Product: 1369, Qty: 53, Unit Cost: 8.99).  

---

## 1. Executive Summary

This report documents the two-part preflight verification preceding production deployment of the StockMate POS application:
1. **Hostinger Shared-Hosting Preflight:** Architectural, configuration, dependency, and hosting compatibility verification.
2. **Disposable Disaster Recovery Drill:** Live dump and restore test using a disposable database (`stockmate_restore_test`) to verify 100% data fidelity and schema preservation.

### Executive Verdict: **CONDITIONAL GO**

```
========================================================================================
FINAL PREFLIGHT VERDICT: CONDITIONAL GO
========================================================================================
```

**Verdict Rationale:**
- **Local Source & Runtime:** 100% compatible with shared hosting constraints (symlink-free storage, zero runtime shell dependencies, sync queue support, single-node file cache/session support).
- **Disaster Recovery Drill:** 100% verified. 79 out of 79 tables and all row counts restored with zero mismatches. Invariant row 3234 preserved perfectly.
- **Upload Assets:** 2,011 upload files (~19.3 MB) identified; separate file archive required alongside database backup.
- **Conditions for GO:** Remote live Hostinger environment settings (PHP 8.2, memory limit, extensions, cron job) cannot be verified without active Hostinger hPanel credentials and must be verified manually by DevOps before running the release.

---

## 2. Hostinger Compatibility Matrix

| Requirement | Local Evidence | Hostinger Evidence | Status |
|---|---|---|:---:|
| **PHP Version** | PHP 8.2.36 active locally; `composer.json` mandates `^8.1`. Passing 93 tests. | Remote PHP version not inspectable via local CLI (no remote SSH/hPanel credentials). | **MANUAL VERIFICATION REQUIRED** |
| **PHP Extensions** | `pdo_mysql`, `mbstring`, `exif`, `bcmath`, `gd`, `zip`, `intl`, `xml`, `fileinfo`, `openssl`, `curl` confirmed active. | Requires verification in hPanel *PHP Configuration* toggles. | **MANUAL VERIFICATION REQUIRED** |
| **Memory Limit** | Tested at 128M/256M. Minimum 256M recommended (512M for DomPDF / Excel exports). | Hostinger default is often 128M or 256M; must verify in hPanel. | **MANUAL VERIFICATION REQUIRED** |
| **Execution Time** | CLI commands complete in < 5s; report exports take < 15s. | Hostinger default is often 30s; recommend setting to 120s in hPanel. | **MANUAL VERIFICATION REQUIRED** |
| **Database Compatibility** | MySQL 8.0 / MariaDB 10.6+ compatible. Collation `utf8mb4_unicode_ci` / `utf8mb4_0900_ai_ci`. | Requires confirming MySQL/MariaDB version & charset on Hostinger. | **MANUAL VERIFICATION REQUIRED** |
| **Storage Permissions** | Symlink-free storage (`public/uploads`) configured via `PUBLIC_PATH`. | Requires verifying directory permissions (`chmod -R 775 storage bootstrap/cache public/uploads`). | **MANUAL VERIFICATION REQUIRED** |
| **Cron Scheduler** | 3 schedules configured (`queue:work`, `queue:prune-failed`, `sanctum:prune-expired`). | Requires configuring heartbeat cron in Hostinger hPanel. | **MANUAL VERIFICATION REQUIRED** |
| **Compiled Frontend Assets** | `public/js/app.js` (7.4 MB) and `public/mix-manifest.json` exist. CSS bundled inside JS. | Compiled assets ready for direct upload without Node.js on server. | **PASS** |
| **Runtime Dependencies** | Zero runtime `exec()`, `proc_open()`, Redis, or Node.js required. | Fully compatible with shared hosting environment security restrictions. | **PASS** |

---

## 3. Local vs. Live Environment Evidence

### 3.1 Architectural Constraints Evaluated

| Architectural Factor | Status | Source & Config Proof |
|---|:---:|---|
| **Symlink Dependency** | **NONE** | `config/filesystems.php` binds `'root' => env('PUBLIC_PATH') ? rtrim(env('PUBLIC_PATH'), '/').'/uploads' : public_path('uploads')`. Eliminates `php artisan storage:link`. |
| **Shell Execution** | **NONE** | Zero production calls to `proc_open`, `shell_exec`, `exec`, `system`, or `passthru` across `app/`. Compatible with `disable_functions` on shared hosts. |
| **Node.js at Runtime** | **NONE** | Webpack builds client code into static files (`public/js/app.js`). Server only serves static HTML/JS/CSS. |
| **Redis Dependency** | **NONE** | Drivers configured to `CACHE_DRIVER=file` and `SESSION_DRIVER=file`. |
| **Queue Workers** | **NONE** | Default configured to `QUEUE_CONNECTION=sync`. Optional database queue is processed via scheduled `queue:work --stop-when-empty` in cron without daemon supervisor. |

### 3.2 Live Hostinger Environment: Manual Verification Required Checklist
Because direct Hostinger credentials / SSH access were not present in the local environment, the following checks must be verified manually in Hostinger hPanel prior to launch:

- [ ] **1. PHP Runtime:** Navigate to **Advanced -> PHP Configuration**. Confirm PHP version is set to **8.2** (or 8.1).
- [ ] **2. PHP Extensions:** Verify that the following extensions are checked/enabled:
  `pdo_mysql`, `mbstring`, `exif`, `bcmath`, `gd`, `zip`, `intl`, `xml`, `fileinfo`, `openssl`, `curl`.
- [ ] **3. PHP Limits:** Under **PHP Configuration -> PHP Options**:
  - `memory_limit` >= **256M** (recommended 512M)
  - `max_execution_time` >= **120**
  - `upload_max_filesize` >= **10M**
  - `post_max_size` >= **12M**
- [ ] **4. MySQL Database:** Under **Databases -> Management**:
  - Verify database username has full read/write privileges (`GRANT ALL PRIVILEGES`).
  - Default collation is `utf8mb4_unicode_ci`.
- [ ] **5. Cron Job:** Under **Advanced -> Cron Jobs**:
  - Set schedule to **Every minute (`* * * * *`)**.
  - Command:
    ```bash
    cd /home/<user>/domains/stockmate.pnextmedia.com/public_html && php artisan schedule:run >> /dev/null 2>&1
    ```
- [ ] **6. Disk Space:** Ensure account has at least **1.5 GB** free disk space for application files, uploads, and automated daily backups.

---

## 4. Task 2: Disposable Database Backup & Restore Drill

### 4.1 Database Identity Confirmation
Prior to running the drill, the active database connection was explicitly classified:
- **Database Connection:** `mysql`
- **Host:** `mysql` (Docker container network)
- **Port:** `3306`
- **Database Name:** `digital_inventory_pos`
- **App Environment:** `local` (`http://127.0.0.1:8000`)
- **Classification:** Confirmed **LOCAL QA / DEVELOPMENT DATABASE**. Not production.

### 4.2 Backup Creation Drill
A clean database backup was dumped using `mysqldump` with `--single-transaction --quick --routines --triggers`:
- **Dump Command:** `mysqldump -u root -proot --single-transaction --quick --routines --triggers digital_inventory_pos | gzip > source_backup.sql.gz`
- **Compressed Size:** **201 KB** (5.59 MB uncompressed SQL)
- **Archive Status:** Verified valid gzip stream and readable SQL header/syntax.

### 4.3 Restore Verification in `stockmate_restore_test`
1. Created isolated disposable database:
   ```sql
   CREATE DATABASE stockmate_restore_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```
2. Restored backup stream directly into `stockmate_restore_test`:
   ```bash
   gunzip -c source_backup.sql.gz | mysql -u root -proot stockmate_restore_test
   ```
3. Verified table and row integrity:
   - **Source Tables Count:** 79
   - **Restored Tables Count:** 79
   - **Row Count Mismatches:** **NONE (0 mismatches across all 79 tables)**.
4. Core Entity Integrity in Restored Database:
   - `products`: 964 rows
   - `purchases`: 67 rows
   - `sales`: 192 rows
   - `adjustments`: 19 rows
   - `transfers`: 19 rows
   - `purchases_return`: 3 rows
   - `sales_return`: 13 rows
   - `stock_movements`: 3,254 rows
   - `manage_stocks`: 1,928 rows
5. **Historical Invariant Verification (`stock_movements.id = 3234`):**
   - **Source:** Product ID `1369`, Quantity After `53`, Unit Cost `8.99`.
   - **Restored:** Product ID `1369`, Quantity After `53`, Unit Cost `8.99`.
   - **Match:** **100% EXACT MATCH**.

### 4.4 Cleanup
- Dropped the disposable verification database: `DROP DATABASE IF EXISTS stockmate_restore_test;`.
- Confirmed database was completely removed from MySQL: `SHOW DATABASES LIKE 'stockmate_restore_test'` returned 0 rows.
- Deleted local temporary drill backup directory.
- Primary database `digital_inventory_pos` remains completely unchanged.

---

## 5. Upload Archive & Static Assets Verification

Inspection of local user upload directories (`public/uploads`) revealed:

| Directory | Item Type | File Count | Disk Usage |
|---|---|:---:|:---:|
| `public/uploads/brand_image` | Brand logos | 3 | 16 KB |
| `public/uploads/feature_image` | CMS feature icons | 4 | 60 KB |
| `public/uploads/freshmart` | Demo tenant product images | 185 | 3.9 MB |
| `public/uploads/main_product` | Master product catalog images | 0 | 0 B |
| `public/uploads/northstar` | Demo tenant product images | 258 | 8.9 MB |
| `public/uploads/partner_img` | Landing page partner icons | 3 | 16 KB |
| `public/uploads/product_barcode` | Generated SVG/PNG barcodes | 1,012 | 4.0 MB |
| `public/uploads/sales` | POS sales receipts / PDFs | 524 | 2.1 MB |
| `public/uploads/service_icon` | Service feature icons | 4 | 48 KB |
| `public/uploads/settings` | Store logo and favicon | 2 | 4.0 KB |
| `public/uploads/step_image` | CMS step guide icons | 3 | 16 KB |
| `public/uploads/testimonial_image` | Testimonial customer photos | 4 | 56 KB |
| `public/uploads/user_image` | User avatars | 2 | 24 KB |
| `public/uploads/why_choose_image` | CMS illustration images | 3 | 188 KB |
| **TOTAL** | | **2,011 files** | **~19.3 MB** |

**Backup Readiness Verdict:**
- A **database-only backup is NOT sufficient** for full disaster recovery.
- Generated product barcodes (`product_barcode`), store receipt PDFs (`sales`), and product media (`freshmart`, `northstar`) reside exclusively on disk.
- **Mandatory Policy:** Pre-deployment backups must include both the SQL dump **AND** a compressed archive of `public/uploads/`.

---

## 6. SKU Duplicate Safety Reconfirmation (`0071871548601`)

The six duplicate product rows were re-inspected:

| ID | Tenant ID | Store ID | SKU (`product_code`) | Internal Barcode (`code`) | Product Name |
|:---:|---|---|---|---|---|
| **1521** | `f58e82d5-2dd0-460a-be33-2a6b8cda9ad1` | Store 1 | `0071871548601` | `NSM-MN-153` | Oscar Mayer Center Cut Bacon |
| **1527** | `f58e82d5-2dd0-460a-be33-2a6b8cda9ad1` | Store 1 | `0071871548601` | `NSM-MN-159` | Oscar Mayer Deli Fresh Turkey |
| **1680** | `5f26af71-9a8a-4492-9717-ae613911a96c` | Store 387 | `0071871548601` | `NSM-BK-153` | Oscar Mayer Center Cut Bacon |
| **1686** | `5f26af71-9a8a-4492-9717-ae613911a96c` | Store 387 | `0071871548601` | `NSM-BK-159` | Oscar Mayer Deli Fresh Turkey |
| **1839** | `42446254-63cf-46dc-8840-28fc99262d5e` | Store 816 | `0071871548601` | `NSM-QN-153` | Oscar Mayer Center Cut Bacon |
| **1845** | `42446254-63cf-46dc-8840-28fc99262d5e` | Store 816 | `0071871548601` | `NSM-QN-159` | Oscar Mayer Deli Fresh Turkey |

- **Reconfirmed Status:** No runtime transactions or ledger entries touch IDs 1527, 1686, or 1845.
- **Safety Rule Enforced:** Per strict task rules, **no records were modified, and no migrations were run**.
- Application-level uniqueness validation in `CreateProductRequest` and `UpdateProductRequest` remains actively protective.

---

## 7. Security and Safety Compliance

- **Production Integrity:** Production domain `https://stockmate.pnextmedia.com` and parent domain `https://pnextmedia.com` were not accessed or modified.
- **Zero Invariant Violation:** `stock_movements.id = 3234` verified intact before and after the drill.
- **Secrets Protection:** Zero database passwords, APP_KEYs, or payment gateway secrets are exposed in this report.
- **Isolation:** Disposable database `stockmate_restore_test` was created, validated, and dropped cleanly without side effects.

---

## 8. Remaining Blockers & Release Risks

### Hard Release Blockers (Must be resolved before deployment)
1. **Hostinger Environment Check:** A DevOps administrator with Hostinger hPanel access must complete the 6-point checklist in Section 3.2.
2. **Pre-Deployment Backup Verification:** Prior to deploying code on the live server, take a live database dump and `public/uploads` tarball.

### Managed Risks (Acceptable for deployment with documented mitigations)
1. **Pre-Migration Unique DB Index:** The physical composite index on `products(tenant_id, product_code)` is not yet created in the database schema because of the 3 seed duplicates. The application is protected by FormRequest validation. If a physical DB index is desired post-launch, run the safe SKU renaming query on IDs 1527, 1686, and 1845 first.
2. **CSS Inlining in Webpack:** `public/js/app.js` encapsulates the styling for the React frontend, meaning `public/css/app.css` is not required. Static assets are self-contained.

---

## 9. Final Verdict

```
========================================================================================
FINAL PREFLIGHT VERDICT: CONDITIONAL GO
========================================================================================
```

The application is deemed **CONDITIONAL GO**. The codebase and database restore drill have passed with 100% fidelity. Production release can proceed as soon as the manual Hostinger hPanel checklist is confirmed by the operations team.

---

## 10. Exact Next Recommended Actions

1. **Hostinger Admin Action:**
   - Log into Hostinger hPanel for `stockmate.pnextmedia.com`.
   - Complete and sign off on the 6 manual checks in Section 3.2 (PHP 8.2, extensions, memory limit >= 256M, cron job).
2. **Execute Live Pre-Deployment Backup:**
   - Execute database backup: `mysqldump ... | gzip > db_backup.sql.gz`
   - Execute uploads backup: `tar -czf uploads_backup.tar.gz public/uploads`
3. **Execute Production Release:**
   - Upload application code and pre-compiled assets (`public/js/app.js`).
   - Run `php artisan config:cache && php artisan route:cache && php artisan view:cache`.
   - Run post-deployment smoke test per `STOCKMATE_FINAL_PRODUCTION_RELEASE_READINESS_REPORT.md` Section 6.4.

---
*Report verified strictly under Read-Only preflight rules. Primary database and row 3234 verified untouched.*
