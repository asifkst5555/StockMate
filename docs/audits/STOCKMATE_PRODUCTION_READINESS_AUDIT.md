# StockMate — Production Readiness & Performance Audit (Phase 15 & Scoring)

**Final Production Readiness Verdict:** **NOT READY**

---

## 1. Production Readiness Scorecard

| # | Dimension | Score (/10) | Status | Key Justification |
| --- | --- | :---: | :---: | --- |
| 1 | **Functional Completeness** | 6.5 / 10 | PARTIAL | Broad feature surface, but barcode printing, store edit, payment-method edit, supplier delete guard, and P&L are broken |
| 2 | **Barcode & Printing** | 2.0 / 10 | FAIL | 0/964 prod PNGs (`404`), no single-product print, broken bulk qty, custom print race, broken `@page` CSS, broken POS scan |
| 3 | **POS Reliability** | 4.5 / 10 | FAIL | Payment validation bypassed (`CashPaymentModel.js:128`), no double-submit lock, premature cart clear, `NaN` cost edit, broken register totals |
| 4 | **Inventory Accuracy** | 4.5 / 10 | FAIL | Silent negative stock clamping, missing `lockForUpdate()` & ledger logs on edit/delete, Purchase/Transfer ignore status |
| 5 | **Multi-Tenancy & Data Isolation** | 3.5 / 10 | FAIL | `CustomSearchFilter` ungrouped `OR`, child-item/payment/media IDORs, unscoped FKs, shared public export paths |
| 6 | **Security** | 3.5 / 10 | FAIL | Unvalidated file uploads in Settings/Subscriptions, `svg` XSS, `GET /api/settings` secret leak, `localStorage`+JS cookie tokens |
| 7 | **Financial Accuracy** | 4.0 / 10 | FAIL | P&L lacks `net_profit` & branch filter, misclassifies purchase returns, N+1 current-cost COGS; Customer/Supplier dues incomplete |
| 8 | **Subscription Management** | 2.5 / 10 | FAIL | Free self-activation bypass, payment amount tampering, `CheckSubscription` GET bypass, UI-only plan features, `-1` unlimited bug |
| 9 | **Frontend Quality** | 5.5 / 10 | PARTIAL | Clean StockMate branding & profile fix (`b4cea99`), but 405 actions, dead routes, Redux type collisions, stuck loaders, stale `changeStore` state |
| 10 | **API Reliability** | 5.0 / 10 | PARTIAL | `Handler.php` collapses errors to 422, missing `use Exception` fatals in 4 controllers/repos, `MainProduct` `stock()` crash |
| 11 | **Performance** | 4.0 / 10 | PARTIAL | Severe N+1 in `Product::prepareAttributes()` (~11–13 queries/row) & `Sale`/`Purchase`/`Report`; missing DB indexes on core filters |
| 12 | **Backup & Recovery** | 6.0 / 10 | PARTIAL | Manual timestamped Hostinger backups exist (`/home/u776743488/backups/...`), but no automated scheduled DB/uploads backup or restore drill |
| 13 | **Test Coverage** | 5.0 / 10 | PARTIAL | 46/46 passing tests cover auth/RBAC/store limits/profile images, but 0 tests for barcode printing, payments, subscriptions, P&L, or frontend |
| 14 | **Deployment Readiness** | 7.0 / 10 | PARTIAL | Key-based Hostinger SSH, split `PUBLIC_PATH` fixed under `config:cache`, `APP_DEBUG=false`; blocked by code defects above |
| — | **Overall Score** | **4.5 / 10** | **NOT READY** | Critical security, billing, tenancy, and barcode blockers preclude safe multi-tenant production onboarding |

---

## 2. Production Performance, Reliability & Infrastructure Findings

### 2.1 Database Indexing Gaps
Core tables lack composite indexes on high-cardinality filter/join columns:
- `sales`: missing indexes on `(tenant_id, date)`, `reference_code`, `status`, `payment_status`, `created_at`.
- `purchases`, `sales_return`, `purchases_return`, `expenses`, `transfers`, `adjustments`: missing indexes on `(tenant_id, date)`, `reference_code`, `status`, `created_at`.
- `products`: missing indexes on `(tenant_id, code)`, `(tenant_id, product_code)`, `name`, `expiry_date`.
- `sales_payments`: missing index on `payment_date`; `manage_stocks`: missing `(tenant_id, alert)`; `pos_register`: missing `(user_id, closed_at)`.

### 2.2 Severe N+1 Query Hotspots
- `app/Models/Product.php:219-261` (`prepareAttributes`): Fires **11–13 queries per product** (`load()`, `mainProduct->image_url`, `productCategory`, `brand`, `BaseUnit`, `Unit` x2, `stock`, `warehouse()`, `inStock()`, `variationProduct`). Loading `GET /api/products?page[size]=0` for 300+ products triggers **3,000+ SQL queries** per request.
- `Sale::prepareAttributes`, `Purchase::prepareAttributes`, `ReportAPIController::getProfitLossReport` (`$saleItem->product` inside loop), and `stockAlerts()` (`Product` + `BaseUnit` inside `foreach`) all trigger N+1 queries.

### 2.3 Concurrency & Inventory Consistency
- Only create-sale, create-adjustment, and create-transfer use `lockForUpdate()`; **all update and delete operations** on Sales, Purchases, Adjustments, Transfers, and Returns lack row-level locks (`lockForUpdate()`), creating race conditions under concurrent POS cashiers or simultaneous stock edits.
- No idempotency key on `POST /api/sales` (double-click or retry creates duplicate sales and double stock deduction).

### 2.4 Queues, Scheduler & Static Caches
- Production `.env` sets `QUEUE_CONNECTION=database`, and `app/Console/Kernel.php:20` schedules `queue:work database --stop-when-empty`, yet **zero** jobs, mailables, or exports implement `ShouldQueue` (synchronous mail/SMS inside DB transactions can fail and roll back sales/returns).
- `app/helpers.php:29-93,289-320` stores tenant settings/logo/tenantId in PHP `static` variables, risking cross-tenant state leakage in long-lived workers or after `changeStore()`.

### 2.5 Offline POS / LAN Synchronization
- **MISSING:** Zero IndexedDB, Service Worker, or offline queue code exists. StockMate requires live connectivity for all POS operations; `localStorage` is used only for auth tokens, language, `redux-persist`, and same-browser dual-screen `cart-sync`.

### 2.6 Hostinger Environment Notes (Read-Only Verified)
- PHP `8.3.37`, `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://stockmate.pnextmedia.com`, `PUBLIC_PATH=/home/u776743488/domains/pnextmedia.com/public_html/stockmate`, `FILESYSTEM_DISK=public`, `MEDIA_DISK=public`.
- `symlink()` is disabled in Hostinger PHP (`laravel.log` error on `storage:link`); avoid running `php artisan storage:link` on production.
- No automated log rotation or external error monitoring (Sentry/Bugsnag) is configured.
