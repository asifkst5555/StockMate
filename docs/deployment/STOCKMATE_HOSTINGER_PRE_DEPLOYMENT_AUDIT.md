# StockMate — Hostinger Pre-Deployment Audit

**Date:** 2026-12-03  
**Target Domain:** `https://pos.ddgbd.com`  
**Local Git Branch / HEAD:** `main` @ `3459372` (`fix(backup): decouple retention service from quarantined crash recovery`)  
**Remote Hostinger App:** `/home/u776743488/pos_ddgbd_app` (no `.git` directory; deployed via rsync/archive)  
**Remote Public Docroot:** `/home/u776743488/domains/ddgbd.com/public_html/pos`

---

## 1. Local Code & Dependency Compatibility
- **Hostinger PHP:** `PHP 8.3.37 (cli)` with `pdo_mysql`, `mbstring`, `bcmath`, `gd`, `zip`, `intl`, `openssl`, `fileinfo`, `xml`, `curl`, `Zend OPcache`.
- **Hostinger `disable_functions`:** `system, exec, shell_exec, passthru, mysql_list_dbs, ini_alter, dl, symlink, link, chgrp, leak, popen, apache_child_terminate, virtual, mb_send_mail, proc_open`.
- **Laravel Framework:** `10.49.0` (compatible with PHP 8.3; `app/Console/Kernel.php` uses `scheduleInProcess` to avoid `proc_open`).
- **Composer (`composer validate --no-check-all --strict`):** Valid `composer.json` (lockfile warning only; no new Composer packages were added today).
- **Frontend Production Bundle:** `public/js/app.js` (`8.0 MB`), `public/mix-manifest.json` (`6.2 KB`), `npm run prod` exited with `0`.
- **Debug / Localhost Leak Scan:** `CLEAN` — zero `dd(`, `dump(`, `127.0.0.1:8000`, or `localhost:8000` references in any Phase 4B, Subscription, or Product files.

---

## 2. Changes Included in This Deployment
1. **Multi-Price & Product List / Detail Fixes:**
   - `2026_12_02_195500_add_multi_price_fields_to_products_and_sale_items.php`
   - `app/Http/Controllers/API/ProductAPIController.php` (`quickUpdatePrices` + Cost RBAC)
   - `routes/api.php` (`PATCH products/{product}/quick-prices`, `custom-reports/exports`, `import-jobs/*`)
   - `resources/pos/src/components/product/Product.js`, `ProductDetail.js`, `QuickPriceEditModal.js`, `productPriceHelpers.js`
   - `resources/pos/src/shared/action-buttons/ActionButton.js`
   - `resources/pos/src/store/action/productAction.js`
2. **Phase 4B Import/Export & Custom Reporting System:**
   - `2026_12_02_220500_create_phase_4b1_reporting_and_import_tables.php`
   - `app/Services/Importing/*`, `app/Services/Reporting/*`, `app/Jobs/ProcessImportJob.php`, `app/Jobs/GenerateCustomExportJob.php`, `app/Console/Commands/ProcessScheduledReportsCommand.php`, `app/Console/Commands/PurgeExpiredExportsCommand.php`, `app/Console/Kernel.php`
   - `app/Http/Controllers/API/ImportJobAPIController.php`, `app/Http/Controllers/API/CustomReportAPIController.php`
   - `app/Models/ImportJob.php`, `ImportJobError.php`, `ImportJobLineage.php`, `ExportJob.php`, `ReportTemplate.php`, `ReportSchedule.php`
   - `resources/views/pdf/custom-report-pdf.blade.php`
   - `resources/pos/src/components/importExport/*`, `routes.js`, `asideConfig.js`
3. **Super Admin Subscriptions (Status Resolver, Portal Dropdown, Search/Filters) & Table Stability:**
   - `app/Models/Subscription.php`, `app/Services/Subscription/SubscriptionLifecycleService.php`, `app/Repositories/SubscriptionRepository.php`, `app/Http/Controllers/Sadmin/SubscriptionAPIController.php`
   - `resources/pos/src/components/admin/subscriptions/index.jsx`, `SubscriptionActionDropdown.jsx`, `SubscriptionFilterBar.jsx`, `resources/pos/src/store/action/admin/subscriptionAction.js`
   - `resources/pos/src/shared/table/useTableScrollDetection.js`

---

## 3. Excluded Local-Only Files (Never Deployed)
- `.env`, `docker-compose.local.yml`, `docker/`, `tests/`, `scratch/`, `*.md` audit docs, `node_modules/`.
- Existing production `.env`, `storage/app`, `uploads/`, `storage` symlink, and database credentials on Hostinger will be 100% preserved.
