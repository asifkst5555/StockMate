# StockMate SaaS — Phase 5H.1 Remediation Report
## Root Cause Analysis & Fixes for PERF-5H-01, TD-5H-01, ENV-5H-01 & POS Auth Import Bug

**Date:** 2026-11-30  
**Project:** `/Users/macminim4/Projects/Stock_Mate`  
**Phase:** 5H.1 — Master Remediation

---

## 1. Executive Summary

Phase 5H.1 investigated and remediated the three Phase 5H findings (`PERF-5H-01`, `TD-5H-01`, `ENV-5H-01`) and also uncovered and fixed a critical `Auth` facade import defect in 3 Phase 5B-modified POS controllers (`SaleAPIController`, `ProductAPIController`, `MainProductAPIController`) caught during legacy POS checkout testing.

---

## 2. Finding-by-Finding Remediation

### 2.1 PERF-5H-01 — PDF Download Timeout (**Status: FIXED**)
- **Root Cause:** 12 `pdfDownload` methods across 7 controllers (`SaleAPIController`, `QuotationAPIController`, `PurchaseAPIController`, `PurchaseReturnAPIController`, `SaleReturnAPIController`, `CustomerAPIController`, `SupplierAPIController`) called `Image::make(getStoreLogo())->encode('data-url')`. `getStoreLogo()` returns an HTTP URL (`http://localhost:8000/...`), causing `Intervention\Image` to perform an HTTP self-fetch back to single-threaded `php artisan serve` while it was already blocked handling `GET /api/sale-pdf-download/100` (>30s deadlock).
- **Files Modified:**
  - `app/helpers.php` (added `encodeStoreLogoDataUrl(?string $logoUrl = null): string`)
  - `resources/views/pdf/sale-pdf.blade.php` (guarded `<img src="{{ $companyLogo }}">` with `@if (!empty($companyLogo))`)
  - `app/Http/Controllers/API/SaleAPIController.php`
  - `app/Http/Controllers/API/QuotationAPIController.php`
  - `app/Http/Controllers/API/PurchaseAPIController.php`
  - `app/Http/Controllers/API/PurchaseReturnAPIController.php`
  - `app/Http/Controllers/API/SaleReturnAPIController.php`
  - `app/Http/Controllers/API/SupplierAPIController.php`
  - `app/Http/Controllers/API/CustomerAPIController.php`
- **Verification & Timings:**
  - `GET /api/sale-pdf-download/100` on `http://localhost:8000`: **HTTP 200 in `0.512s`** (down from >30s deadlock).
  - Downloaded PDF binary: **HTTP 200, `Content-Type: application/pdf`, `41,460` bytes, `%PDF-1.7` valid header**.
  - `GET /api/sale-pdf-download/999999` (missing sale): **HTTP 404 in `0.020s`**.
  - `SalePdfDownloadTest.php` (`2/2` PASS): verified missing logo returns `''` safely and local asset encodes to `data:image/...` without HTTP.
  - *Note:* PHP-FPM/Nginx was not tested separately because local Docker runs `php artisan serve`.

### 2.2 TD-5H-01 — Legacy POS Feature Tests Failing Under SQLite `:memory:` (**Status: PARTIALLY FIXED**)
- **Root Cause:** The 13 legacy POS feature tests assume a pre-migrated MySQL database (`digital_inventory_pos_test`, 92 tables, approved by `TestDatabaseGuard`), not an empty SQLite `:memory:` DB. However, `config/database.php` read `env('DB_DATABASE')` for the `sqlite` connection as well as `mysql`, causing `TestDatabaseGuard` to reject `sqlite.database = digital_inventory_pos_test` whenever `DB_DATABASE=digital_inventory_pos_test` was passed.
- **Files Modified:**
  - `config/database.php` (line 41: `sqlite.database` uses `':memory:'` when `DB_CONNECTION=mysql && APP_ENV=testing`).
- **Verification Results Against `digital_inventory_pos_test`:**
  - **11 of 13 files now PASS 100%** (`121/126` tests passing, `0` skipped).
  - **2 of 13 files have pre-existing non-SQLite failures:** `UserManagementSecurityTest` (`6/8` pass, 2 fail `422` on test DB seed state) and `BarcodeWorkflowTest` (`3/6` pass, 3 fail on barcode backfill/GD image state in container).

### 2.3 Bonus Critical Catch — Missing `Auth` Import in Phase 5B Controllers (**Status: FIXED**)
- **Root Cause:** Running `PhaseC1Batch4CheckoutTest.php` against `digital_inventory_pos_test` surfaced `Error: Class "App\Http\Controllers\API\Auth" not found` in `SaleAPIController::store()`, `ProductAPIController::store()`, and `MainProductAPIController::store()` where Phase 5B had used `Auth::user()` instead of `auth()->user()`.
- **Files Modified:** `SaleAPIController.php`, `ProductAPIController.php`, `MainProductAPIController.php` (switched `Auth::user()` -> `auth()->user()`).
- **Result:** Turned `PhaseC1Batch4CheckoutTest` (`0/7` -> `7/7` PASS), `PhaseC1Batch3PricingTest` (`1/5` -> `5/5` PASS), `PhaseC2Batch3ReturnsIntegrityTest` (`3/10` -> `10/10` PASS), and `PhaseC2Batch5ABackendTest` (`6/9` -> `9/9` PASS).

### 2.4 ENV-5H-01 — Chrome DevTools macOS Permission (**Status: BLOCKED — External OS TCC Permission**)
- **Root Cause:** `/Users/macminim4/Library/Application Support/Google/Chrome` is `drwx------` protected by macOS TCC, returning `EPERM: operation not permitted` on `DevToolsActivePort`.
- **Required User Action:** In macOS **System Settings > Privacy & Security > Files & Folders**, grant the terminal/IDE access to **Google Chrome** (or enable remote debugging on a separate user-approved Chrome session). Not bypassed automatically per safety rules.
