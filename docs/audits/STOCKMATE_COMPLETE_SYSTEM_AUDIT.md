# StockMate — Complete System-Wide Functional & Production Readiness Audit

**Audit Date:** 2026-11-24  
**Scope:** Read-only end-to-end audit (zero code, DB, or production modifications performed)  
**Local Project:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Production URL:** `https://stockmate.pnextmedia.com` (HEAD `b4cea99`, PHP `8.3.37`, `APP_ENV=production`, `APP_DEBUG=false`)  
**Final Verdict:** **NOT READY** (Critical security, multi-tenant isolation, billing bypass, and barcode printing failures exist)

---

## 1. Executive Summary

StockMate is a substantial Laravel 10 + React 17 + MySQL multi-tenant Inventory & POS SaaS platform (`61` controllers, `67` models, `52` repositories, `69` form requests, `129` migrations, `629` React JS/JSX files, `964` seeded products across `6` stores/tenants). Core happy-path workflows—authentication, profile image upload (recently hardened in `b4cea99`), store limit enforcement (`StoreLimitService`), and basic CRUD—are structurally in place and backed by `46` passing PHPUnit tests.

However, deep forensic inspection combined with live local and read-only production verification revealed **critical, production-blocking failures** across five domains:

1. **Multi-Tenant Isolation Bypasses (Critical):** `CustomSearchFilter` injects ungrouped top-level `OR` clauses (and accepts arbitrary client `filter[search_fields]`), breaking `tenant_id` scoping on `GET /api/users`, `GET /api/roles`, and `GET /api/products`. Child/line-item models (`SalesPayment`, `SaleItem`, `PurchaseItem`, `AdjustmentItem`, `TransferItem`, `QuotationItem`, `HoldItem`, `SaleReturnItem`, `PurchaseReturnItem`, `Media`) lack `Multitenantable`, enabling cross-tenant modification and deletion via IDOR.
2. **SaaS Billing & Payment Bypasses (Critical):** `POST /api/subscription` accepts client-supplied `status` and `user_id` into `SubscriptionRepository::createSubscription()`, allowing any user to self-activate any paid plan for free (`status=1`). All 4 payment controllers (`Stripe`, `PayPal`, `Razorpay`, `Paystack`) trust client-supplied `amount`, lack replay protection, and omit payment status verification. `CheckSubscription` permits almost all `GET` endpoints indefinitely after expiry.
3. **Unvalidated File Uploads & Publicly Exposed Exports (Critical):** `POST /api/settings`, `POST /api/pos-settings/update`, `POST /api/dual-screen-settings/update`, and `POST /api/subscription` (`attachment`) have **zero file validation** and write directly to `public/uploads/`. Product/Brand/Category/User uploads allow `svg` (stored XSS) with no max size. All generated PDFs and Excel exports are saved to unauthenticated `public/uploads/` (some on non-tenant-scoped paths), bypassing the already-implemented `SecureFileController`.
4. **Barcode Generation, Printing & POS Scanner Failures (Critical):**
   - **0 of 964** products in production (and only **1 of 964** locally) have barcode PNG files on disk—all three store seeders skip `generateBarcode()`, so `Product::barcode_url` returns `HTTP/2 404` everywhere.
   - `PrintBarcode` has no individual-product print entry point, `PrintTable.js` corrupts bulk quantities via a stale `[qty]` effect dependency, Custom Barcode direct Print has a React state race condition printing empty images, and global `@page` CSS collisions (`20mm` vs `2in 1in`) plus missing label height classes break all 10 paper layouts.
   - POS barcode scanning fails for products beyond Page 1 (first 30 items) because remote search filters `mainProduct.name` instead of `code`/`product_code`, never searches `product_code` (numeric EAN/UPC), lacks an `Enter` handler, and can double-add items.
5. **Inventory, POS & Financial Integrity Bugs (Critical/High):**
   - `CashPaymentModel.js:128` destructures `{ paymentErrors }` from an Array, completely bypassing POS payment validation; no double-submit lock exists and checkout clears cart state before the API responds.
   - `manageStock()` silently clamps negative stock to `0` while logging the unclamped delta; `TransferRepository`, `PurchaseRepository::updatePurchase`, `AdjustmentRepository::updateAdjustmentItems`, and `SaleRepository::updateSale` lack `lockForUpdate()`, skip `recordStockMovement()`, or ignore order `status`.
   - `SupplierAPIController::destroy()` omits `return` before `$this->sendError(...)`, deleting in-use suppliers; `POST /payment-methods/{id}` and `POST /stores/{id}` use wrong HTTP methods (`405`).

---

## 2. System Architecture & Codebase Inventory

| Layer | Count / Implementation | Key Observations |
| --- | --- | --- |
| **Backend Controllers** | `61` (`app/Http/Controllers/`) | `API/` (tenant + auth), `Sadmin/` (Super Admin), root (`StoreAPIController`, 4 payment controllers) |
| **Eloquent Models** | `67` (`app/Models/`) | Single-DB multi-tenancy via `App\Traits\Multitenantable`; Stancl multi-DB tenancy is partially wired (creates/drops DBs) but unused at runtime |
| **Repositories & Services** | `52` repositories + `StoreLimitService`, `UserAuthorizationService` | Core business logic concentrated in repositories; inconsistent `DB::beginTransaction()` + `lockForUpdate()` usage |
| **Form Requests** | `69` (`app/Http/Requests/`) | Only `CreateTransferRequest`/`UpdateTransferRequest` scope FK `exists` by `tenant_id`; `UpdateUserProfileRequest` is properly hardened |
| **Database Migrations** | `129` (`database/migrations/`) | Missing secondary indexes on high-traffic filter/join columns (`date`, `reference_code`, `status`, `(tenant_id, code)`) |
| **Frontend (React 17 + Redux)** | `629` `.js`/`.jsx` files (`resources/pos/src/`) | Compiled via Laravel Mix (`npm run production`); `redux-persist` persists `loginUser`, `cart`, `updateLanguage` |
| **PHP Extensions (Verified)** | Local: `gd`, `mbstring`, `pdo_mysql`, `zip`; Prod: `gd`, `imagick`, `mbstring`, `pdo_mysql`, `zip` | Image/barcode extensions are healthy in both environments |
| **Production Environment** | Hostinger (`b4cea99`, PHP `8.3.37`, `APP_DEBUG=false`, `QUEUE_CONNECTION=database`) | `Tenants=6`, `Stores=6`, `Users=10`, `Products=964`, `Sales=194`, `Plans=1`, `Subscriptions=2`, `jobs_pending=0`, `jobs_failed=0` |

---

## 3. Audit Status Distribution (95 Features Audited)

| Status | Count | Share | Meaning |
| --- | :---: | :---: | --- |
| **PASS** | 21 | 22.1% | Implemented and verified via runtime/tests/live HTTP |
| **PARTIAL** | 34 | 35.8% | Works only under specific conditions or has material defects |
| **FAIL** | 24 | 25.3% | Implemented but broken in core workflow or security |
| **MISSING** | 10 | 10.5% | Not implemented anywhere in backend or frontend |
| **UI ONLY** | 3 | 3.2% | Visible in UI/config but not enforced or backed by API |
| **BACKEND ONLY** | 2 | 2.1% | Backend endpoint exists with zero frontend integration |
| **NOT VERIFIED** | 1 | 1.1% | Hardware-dependent (physical thermal/A4 printer output) |
| **Total Audited** | **95** | **100%** | Full breakdown in `STOCKMATE_FEATURE_STATUS_MATRIX.md` |

---

## 4. Local vs. Production Comparison

| Dimension | Local (`127.0.0.1:8000`) | Production (`https://stockmate.pnextmedia.com`) | Delta / Risk |
| --- | --- | --- | --- |
| **Git Commit** | `b4cea99` (+ uncommitted store selector CSS polish) | `b4cea99` | Uncommitted CSS hover fix is local-only |
| **PHP Version** | PHP `8.2.36` (Docker) | PHP `8.3.37` (Hostinger) | Minor version drift; PHP 8.3 deprecation vigilance needed |
| **PHP Extensions** | `gd`, `mbstring`, `pdo_mysql`, `zip` | `gd`, `imagick`, `mbstring`, `pdo_mysql`, `zip` | Both support `BarcodeGeneratorPNG` |
| **Product Barcode Files** | `1` file (`barcode-PR_804.png`) / `964` products | `0` files / `964` products (`HTTP/2 404`) | **Both broken** for all seeded products |
| **Profile Images (`user_image/`)** | `0` local files (cleaned after tests) | `1` file (`admin@stockmate.com`, `HTTP/2 200`) | Fixed & verified in `b4cea99` |
| **`storage:link` / `symlink()`** | Symlink exists (`public/storage`) | `symlink()` disabled in PHP (`laravel.log` error); pre-created symlink exists | Never run `php artisan storage:link` on Hostinger |
| **Queue Connection** | `sync` (default) | `QUEUE_CONNECTION=database` (`0` pending, `0` failed) | No `ShouldQueue` jobs exist yet; `Kernel.php` schedules `queue:work` |
| **`APP_DEBUG` / `DEMO_QUICK_LOGIN`** | Local dev | `APP_DEBUG=false`, `APP_ENV=production` | Good baseline; `Handler.php` still exposes exception messages on JSON 422 |

---

## 5. Module-by-Module High-Level Findings

- **Super Admin (Phase 2):** Dashboard, Store Admin CRUD, Super Admin role protection, and `store_limit_override` work; however, `Sadmin\SubscriptionAPIController::updateStatus()` breaks on unlimited plans (`no_of_stores = -1`) and has an `=` assignment bug (`:105`), `getPaymentSettings()` leaks live secret keys, `DotenvEditor` is vulnerable to newline injection, and deactivating a Store Admin does not block their sub-users.
- **Store Admin & Branch Management (Phase 3):** Store creation and activation limits are enforced via `StoreLimitService`; however, `PUT/PATCH /stores/{id}` is broken from the UI (`storeAction.js:70` sends `POST`), `changeStore` allows switching into disabled (`status=0`) stores and navigates to dead `/dashboard`, and switching stores does not clear `cart` or tenant Redux slices.
- **Products (Phase 4):** Core CRUD works for simple products, but `MainProductAPIController::index` crashes on `?warehouse_id=` (missing `stock()` relation), `MainProductAPIController::update` overwrites `product_code` with `code`, `CreateMainProductRequest` lacks tenant-scoped SKU uniqueness, and `ProductImport` increments stock even for `pending`/`ordered` rows.
- **Barcode & Printing (Phase 5):** **FAIL** — see `STOCKMATE_BARCODE_PRINTING_AUDIT.md`.
- **Inventory (Phase 6):** Basic sale deduction, purchase receipt addition, and transfer tests pass, but `manageStock()` silently clamps negative stock, edit/delete paths across Adjustments/Transfers/Purchases/Sales omit `lockForUpdate()` and `recordStockMovement()`, Transfers ignore `PENDING`/`SENT` status, and Stock Ledger/Valuation endpoints are Backend-Only.
- **POS & Sales (Phase 7):** Basic checkout and split-payment tests pass, but `CashPaymentModel.js:128` bypasses validation, double-click checkout is unprotected, cart clears before API confirmation, `ProductDetailsModel.js` produces `NaN` cost, `SaleReturnRepository` has cumulative return checks commented out, and `POSRegisterAPIController` hardcodes Cash ID `1` and overwrites `today_sales_payment_amount`.
- **Purchases & Suppliers (Phase 8):** Purchase creation works for `RECEIVED`, but edit/delete ignore `status`, `SupplierAPIController::destroy` deletes in-use suppliers due to missing `return`, and Supplier Balance/Payables are missing.
- **Customers & CRM (Phase 9):** Basic CRUD works, but Customer due calculations ignore `SaleReturn` credits, Best Customers ignores `whereYear`, and Customer PDF exports write to unauthenticated `public/uploads/`.
- **Expenses & Financial Reports (Phase 10):** Expense RBAC works, but Profit & Loss lacks `warehouse_id` filter and `net_profit`, misclassifies `purchase_returns` as `payments_received`, uses current `product_cost` (N+1), and `TodaySalesOverallReport` hardcodes payment method IDs `1..4`.
- **Subscriptions & SaaS Billing (Phase 11):** **FAIL** — self-activation bypass, payment amount tampering, replayable callbacks, UI-only plan feature flags, and missing user/product limits & grace periods.
- **Authentication & Security (Phase 12):** Login, logout token revocation, demo quick-login restrictions, and profile image upload validation pass; however, `CustomSearchFilter`, child-item/media IDORs, unvalidated settings/subscription uploads, `GET /api/settings` secret exposure, and `localStorage`+JS cookie token storage are critical/high blockers.

---

## 6. Report Index

1. `STOCKMATE_COMPLETE_SYSTEM_AUDIT.md` (this report)
2. `STOCKMATE_FEATURE_STATUS_MATRIX.md`
3. `STOCKMATE_BARCODE_PRINTING_AUDIT.md`
4. `STOCKMATE_SECURITY_TENANT_ISOLATION_AUDIT.md`
5. `STOCKMATE_PRODUCTION_READINESS_AUDIT.md`
6. `STOCKMATE_BUGS_AND_ROOT_CAUSES.md`
7. `STOCKMATE_MISSING_FEATURES_AND_GAPS.md`
8. `STOCKMATE_TEST_COVERAGE_REPORT.md`
9. `STOCKMATE_DEPLOYMENT_AND_ROLLBACK_READINESS.md`
10. `STOCKMATE_RECOMMENDED_FIX_ROADMAP.md`
