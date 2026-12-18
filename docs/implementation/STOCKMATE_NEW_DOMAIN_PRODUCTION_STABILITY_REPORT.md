# StockMate — New Primary Domain Production Stabilization & Configuration Report

**Report Date:** 2026-12-01  
**Primary Domain:** `https://pos.ddgbd.com`  
**Previous Domain (Preserved Untouched):** `https://stockmate.pnextmedia.com`  
**Final Verdict:** **`PRODUCTION READY`** *(for normal shared-hosting POS traffic up to ~20 concurrent requests; `C=30` Hostinger LVE/MySQL socket ceiling documented separately)*

---

## 1. Primary Domain Verification

| Check | Observed Value | Status |
|---|---|---|
| **DNS Resolution (`dig +short pos.ddgbd.com`)** | `147.79.69.6`, `88.222.243.61` | **PASS** |
| **SSL Certificate** | `CN=pos.ddgbd.com`, Issuer: `Let's Encrypt (YE2)`, Valid `Dec 1 2026 – Mar 1 2027` | **PASS** |
| **Root HTTPS (`GET /`)** | `HTTP/2 302` -> `https://pos.ddgbd.com/login` | **PASS** |
| **Login Page (`GET /login`)** | `HTTP/2 200`, `PHP/8.3.37`, `platform: hostinger`, `panel: hpanel` | **PASS** |
| **HTML Asset References** | All `<link>` icons/manifest point to `https://pos.ddgbd.com/...`; `<script src="/js/app.js?id=0e1e200956e4fb9ba9784d164048c5d4">` | **PASS** |

---

## 2. Application Root Verification

- **Application Root:** `/home/u776743488/pos_ddgbd_app` (`drwxr-xr-x`)
- **Public Webroot:** `/home/u776743488/domains/ddgbd.com/public_html/pos` (`drwxr-xr-x`)
- **Storage Symlink:** `public_html/pos/storage -> /home/u776743488/pos_ddgbd_app/storage/app/public` (`lrwxrwxrwx`)
- **Front Controller (`public_html/pos/index.php`):** Loads `/home/u776743488/pos_ddgbd_app/vendor/autoload.php` and `bootstrap/app.php`.
- **PHP CLI:** `/opt/alt/php83/usr/bin/php` (`PHP 8.3.37 (cli) (NTS)`)
- **Laravel Environment:** `APP_ENV=production`, `APP_DEBUG=false`, `UPGRADE_MODE=false`, `DEMO_QUICK_LOGIN_ENABLED=false`

---

## 3. Database Identity & Integrity

- **Database Connection:** `mysql` (`DB_HOST=localhost`, `DB_PORT=3306`)
- **Database Schema:** `u776743488_pos` (`11.8.9-MariaDB-log`, `Uptime = 1,601,364s`, `Slow_queries = 0`, `Threads_running = 1`, `Threads_connected = 150`)
- **Record Counts (Verified Before & After Latest Audit — 100% Unchanged):**
  - `users`: `11` | `stores`: `7` | `warehouses`: `13`
  - `products`: `1,047` | `main_products`: `1,047`
  - `sales`: `200` | `purchases`: `67`
  - `customers`: `89` | `suppliers`: `61`
  - `subscriptions`: `4` | `jobs`: `0` | `failed_jobs`: `0`
- **Laravel Logs (`storage/logs/laravel.log`):** Last modified `Dec 1 16:26 UTC` (`660,869` bytes); zero new errors during or after the latest verification run.

---

## 4. Domain Configuration Audit & Status

No configuration changes were required during this audit because all domain settings were already aligned to `https://pos.ddgbd.com` with zero active references to `stockmate.pnextmedia.com`:

| Setting / Component | Verified Production Value |
|---|---|
| `APP_URL` | `https://pos.ddgbd.com` |
| Frontend API Base URL ([environment.js](file:///Users/macminim4/Projects/Stock_Mate/resources/pos/src/config/environment.js), [apiConfig.js](file:///Users/macminim4/Projects/Stock_Mate/resources/pos/src/config/apiConfig.js)) | `window.location.origin + '/api/'` (`timeout: 30000`) |
| `SANCTUM_STATEFUL_DOMAINS` | `pos.ddgbd.com` (Bearer requests bypass file-session locking via [ConditionalStatefulFrontendRequests.php](file:///Users/macminim4/Projects/Stock_Mate/app/Http/Middleware/ConditionalStatefulFrontendRequests.php)) |
| CORS (`config/cors.php`) | `paths: ["api/*", "sanctum/csrf-cookie"]`, `allowed_origins: ["*"]` |
| Session Cookie | `stockmate_pos_ddgbd_session`, `SESSION_DRIVER=file`, `SESSION_DOMAIN=""`, `SESSION_SECURE_COOKIE=true`, `SAME_SITE=lax`, `httponly` |
| Filesystem Public URL | `https://pos.ddgbd.com/uploads` |
| Password Reset & Email Verification | Relative `url('/reset-password/' . $token)` / `route(...)` resolving to `APP_URL=https://pos.ddgbd.com` |
| Payment Callbacks & Webhooks | Route-generated against `https://pos.ddgbd.com`; `0` `pnextmedia` hits in `app/`, `config/`, `resources/`, `routes/`, `bootstrap/cache/*.php`, `public_html/pos/js/app.js`, `settings`, and `sadmin_settings` |

---

## 5. Scheduler Status

Verified on `/home/u776743488/pos_ddgbd_app` using `/opt/alt/php83/usr/bin/php`:
- `artisan schedule:list` confirms all **4** scheduled tasks are registered as in-process `CallbackEvent`s (avoiding `proc_open`, which is disabled in Hostinger PHP):
  1. `queue-work-database` (`* * * * *`)
  2. `queue-prune-failed` (`30 2 * * *`)
  3. `sanctum-prune-expired` (`0 3 * * *`)
  4. `subscriptions-send-reminders` (`0 8 * * *`)
- `artisan schedule:run` executed cleanly: `Running [queue-work-database] ............. 3,018ms DONE` with zero `proc_open` errors in `laravel.log`.

---

## 6. Hostinger Cron Status

- **Status:** **VERIFIED ACTIVE (Every Minute `* * * * *`)**
- **Evidence (Observed Live via Production SSH):**
  - At `18:22:01 UTC`, Hostinger's cron daemon spawned **exactly one** `flock`-guarded process (`CRONJOBID:rLF5ME9Cx5`, PID `1430037`):
    `/usr/bin/flock -w 1 /tmp/cron_lock_rLF5ME9Cx5 timeout -s 9 1800 /opt/alt/php83/usr/bin/php /home/u776743488/pos_ddgbd_app/artisan schedule:run >/dev/null 2>&1`
  - Execution ran cleanly for ~3 seconds (`18:22:01 – 18:22:04 UTC`, matching `queue-work-database` `--stop-when-empty`) and exited before `18:22:05 UTC`.
  - `/home/u776743488/.logs/` contains only `cronjob_rLF5ME9Cx5` (`Dec 1 18:22`, `81` bytes), confirming **no duplicate cron jobs**.
  - `storage/logs/laravel.log` remained untouched (`2026-12-01 16:26:23 UTC`), confirming **zero new Laravel errors**.
  - Queue tables: `jobs = 0`, `failed_jobs = 0`.

---

## 7. Database Concurrency Findings

- **MariaDB Limits:** `max_connections = 2000`, `max_user_connections = 75`, `wait_timeout = 20`, `interactive_timeout = 20`, `Slow_queries = 0`, `Threads_running = 1`.
- **Concurrency Behavior:**
  - `C = 1, 5, 10, 20` and `30`-request sustained load: **100% `HTTP 200`**, `0` errors.
  - `C = 30` simultaneous burst: `20/30` `HTTP 200`, `10/30` `HTTP 422` (`SQLSTATE[HY000] [2002] Operation not permitted` on `personal_access_tokens`), caused by Hostinger CloudLinux LVE / MySQL Unix socket concurrency limits rather than SQL slowness.
  - No `PDO::ATTR_PERSISTENT` is enabled; `ConditionalStatefulFrontendRequests` prevents file-session lock serialization on Bearer API requests.

---

## 8. API & Frontend Health

All **26** non-destructive API endpoints and product media checks returned `HTTP 200` with `old_domain=False` (zero `pnextmedia` references):
- **Core & Dashboard:** `/api/config` (`550.0 ms`), `/api/stores` (`482.0 ms`), `/api/front-setting` (`507.9 ms`), `/api/today-sales-purchases-count` (`486.6 ms`), `/api/dashboard-store-config` (`533.6 ms`), `/api/top-selling-products` (`481.7 ms`), `/api/week-selling-purchases` (`466.7 ms`), `/api/stock-alerts` (`538.1 ms`).
- **Catalog & Media:** `/api/products?page[size]=5` (`509.6 ms`), `/api/main-products?page[size]=5` (`524.1 ms`), product image `https://pos.ddgbd.com/uploads/freshmart/products/rice-miniket-pack.webp` (`HTTP 200`, `457.4 ms`, `19,930` bytes).
- **Inventory & Stock:** `/api/stock-report?page[size]=5` (`505.4 ms`), `/api/stock-valuation?page[size]=5` (`484.5 ms`), `/api/stock-movements?page[size]=5` (`509.9 ms`), `/api/adjustments?page[size]=5` (`480.7 ms`).
- **Sales, Purchases, Parties & Reports:** `/api/sales?page[size]=5` (`540.8 ms`), `/api/purchases?page[size]=5` (`630.1 ms`), `/api/customers?page[size]=5` (`483.3 ms`), `/api/suppliers?page[size]=5` (`490.0 ms`), `/api/warehouse-report` (`481.2 ms`), `/api/profit-loss-report` (`472.8 ms`), `/api/today-sales-overall-report` (`464.6 ms`), `/api/top-selling-product-report` (`471.9 ms`), `/api/get-sale-product-report?page[size]=5` (`686.8 ms`), `/api/get-purchase-product-report?page[size]=5` (`475.2 ms`).
- **Subscription:** `/api/account/subscription` (`488.1 ms`), `/api/account/subscription/usage` (`481.2 ms`).

---

## 9. Authentication Verification

- `GET /` -> `HTTP 302` to `https://pos.ddgbd.com/login` (`HTTP 200`).
- `POST /api/login` (invalid credentials) -> `HTTP 422` (`542.4 ms`).
- `POST /api/logout` (temporary audit Bearer token) -> `HTTP 200` (`553.7 ms`, `{"success":true,"message":"Logout Successfully"}`).
- `GET /api/stores` (with revoked token) -> `HTTP 401` (`472.1 ms`).
- Cookie/CSRF headers on `/login` issue `XSRF-TOKEN` and `stockmate_pos_ddgbd_session` (`Secure`, `HttpOnly`, `SameSite=Lax`, host-scoped to `pos.ddgbd.com`).

---

## 10. Production Functional Test Results & Old-Domain Isolation

### Passed Tests (Verified Live on `https://pos.ddgbd.com` & Local Suites)
- **API Functional Sweep (`26/26` list/report endpoints):** All returned `HTTP 200` with zero `pnextmedia` references.
- **Tenant-Scoped Detail & Invoice PDF Workflows:**
  - `GET /api/products/804`: `HTTP 200` (`562.5 ms`)
  - `GET /api/sales/227`: `HTTP 200` (`476.4 ms`)
  - `GET /api/purchases/115`: `HTTP 200` (`494.1 ms`)
  - `GET /api/sale-pdf-download/227`: `HTTP 200` (`1,466.3 ms`, valid `sale_pdf_url` JSON response)
  - Product media `https://pos.ddgbd.com/uploads/freshmart/products/rice-miniket-pack.webp`: `HTTP 200` (`457.4 ms`, `19,930` bytes)
- **Cross-Tenant IDOR Isolation:** Requesting another tenant's `products/2116`, `sales/428`, `purchases/203`, and `sale-pdf-download/428` returned `HTTP 404`.
- **Auth & Session:** `POST /api/login` (invalid) -> `HTTP 422`; `POST /api/logout` -> `HTTP 200`; post-logout `GET /api/sales/428` / `/api/stores` -> `HTTP 401`.
- **Automated Regression Suites (Local):** Jest `16/16` suites (`132/132` tests) passed; SQLite-compatible PHPUnit suites (`Phase2StabilityAndStockReportTest`, `Phase6SubscriptionSecurityHardeningTest`, `Phase7TrialManagementTest`, `Phase7_1TrialSettingsTest`, `SalePdfDownloadTest` — `40/40` tests) passed.
- **Old Domain & Parent Site Isolation:**
  - `https://stockmate.pnextmedia.com/app/login`: `HTTP 200` (`1.057 s`), untouched.
  - `https://pnextmedia.com/`: `HTTP 200` (`1.020 s`), untouched.
  - `pos.ddgbd.com` has zero runtime dependencies on `stockmate.pnextmedia.com`.

### Automated Tests vs. Actual Visual Browser Verification
- **Automated API & Regression Tests (Verified):**
  - `26/26` list/report/dashboard/subscription GET endpoints + `4` tenant-scoped detail/PDF endpoints + `POST /api/logout` + Jest (`16/16` suites, `132/132` tests) + SQLite PHPUnit (`40/40` tests).
- **Actual Visual Browser Verification (Visible Authenticated Chromium Session — PASSED with Minor Non-Blocking Findings):**
  - Opened a visible Chromium window (`Google Chrome for Testing.app`), user passed `hcdn` and logged in manually at `https://pos.ddgbd.com/login`.
  - **Desktop `1440x900` (All 9 Routes Inspected):**
    - `/user/dashboard` (`Dashboard | StockMate`, `overflowX: false`, `brokenImages: []`)
    - `/user/products` (`Products | StockMate`, `overflowX: false`, `brokenImages: []`)
    - `/user/adjustments` (`Adjustments | StockMate`, `overflowX: false`, `brokenImages: []`)
    - `/user/pos` (`POS | StockMate`, `overflowX: false`, `brokenImages: []`, cart/customer/warehouse/Hold/Reset/Pay Now/product cards all rendered cleanly)
    - `/user/sales` (`Sales | StockMate`, `overflowX: false`, `brokenImages: []`)
    - `/user/purchases` (`Purchases | StockMate`, `overflowX: false`, `brokenImages: []`)
    - `/user/customers` (`Customers | StockMate`, `overflowX: false`, `brokenImages: []`)
    - `/user/suppliers` (`Suppliers | StockMate`, `overflowX: false`, `brokenImages: []`)
    - `/user/report/report-stock` (`Stock Reports | StockMate`, `overflowX: false`, `brokenImages: []`, `1-10 of 162`)
  - **Mobile Viewports (`375px`, `390px`, `430px`):**
    - `/user/dashboard`, `/user/products`, `/user/sales`, `/user/report/report-stock`: `overflowX: false` across all 3 widths (`375px`, `390px`, `430px`), `brokenImages: []`, responsive hamburger menu & stacked KPI cards verified.
    - `/user/pos`: Usable stacked layout with a minor **3px horizontal overflow** (`scrollWidth` `378/393/433` vs `375/390/430`).
    - `/user/products` at `390px`: Minor header page-title truncation (`"Pr"`) next to the store pill.
  - **Console / Network Audit During Visual QA:**
    - `pageErrors: []` (0 uncaught JS errors), `oldDomainRequests: []` (0 `pnextmedia` requests).
    - **Minor Asset Defect Found on `/user/pos`:** `settings.attributes.click_audio` in DB points to `http://127.0.0.1:8000/images/click_audio.mp3`, logging `net::ERR_CONNECTION_REFUSED` in the browser console.
  - **Screenshots Captured (in conversation scratch `screenshots/`):** `auth_desktop_dashboard.png`, `auth_desktop_products.png`, `auth_desktop_adjustments.png`, `auth_desktop_pos.png`, `auth_desktop_sales.png`, `auth_desktop_purchases.png`, `auth_desktop_customers.png`, `auth_desktop_suppliers.png`, `auth_desktop_stock_report.png`, `auth_mobile_375_dashboard.png`, `auth_mobile_375_pos.png`, `auth_mobile_390_products.png`, `auth_mobile_430_sales.png`.

---

## 11. Remaining Issues & Required Manual Actions

### Remaining Issues
1. **POS `click_audio` Localhost URL (Fixed Locally — Pending Deployment Approval):**
   - **Root Cause:** `settings` row `id=36` (`tenant=f58e82d5-2dd0-460a-be33-2a6b8cda9ad1`) in `u776743488_pos` stores `http://127.0.0.1:8000/images/click_audio.mp3` (while `id=6835` stores `https://pos.ddgbd.com/images/click_audio.mp3`, and `/home/u776743488/domains/ddgbd.com/public_html/pos/images/click_audio.mp3` exists at `7,960` bytes; zero other `127.0.0.1`/`localhost` values exist in `settings` or `sadmin_settings`).
   - **Local Fix Implemented:** Added `resolveClickAudioUrl()` in [SettingAPIController.php](file:///Users/macminim4/Projects/Stock_Mate/app/Http/Controllers/API/SettingAPIController.php) (`index()` and `getPosSettings()`) and `resolvePosAudioUrl()` in [SharedMethod.js](file:///Users/macminim4/Projects/Stock_Mate/resources/pos/src/frontend/shared/SharedMethod.js) (used by [ProductSearchbar.js](file:///Users/macminim4/Projects/Stock_Mate/resources/pos/src/frontend/components/product/ProductSearchbar.js) and [Product.js](file:///Users/macminim4/Projects/Stock_Mate/resources/pos/src/frontend/components/product/Product.js)) to normalize stale `127.0.0.1`/`localhost` URLs to the active production origin without altering unrelated store settings or mutating the database.
2. **Mobile POS Horizontal Overflow (`+3px`) (Fixed Locally — Pending Deployment Approval):**
   - **Root Cause:** On `<576px` viewports, `<Row>` in [PosHeader.js](file:///Users/macminim4/Projects/Stock_Mate/resources/pos/src/frontend/components/header/PosHeader.js) applied `-12px` horizontal margins inside `.pos-left-scs.px-1` (`4px` padding), overflowing the outer container by `3–4px`, and `<Nav>` in [HeaderAllButton.js](file:///Users/macminim4/Projects/Stock_Mate/resources/pos/src/frontend/components/header/HeaderAllButton.js) used `flex-nowrap` across 7 icon buttons.
   - **Local Fix Implemented:** Added `mx-0` to `<Row>` in `PosHeader.js` and `flex-wrap flex-sm-nowrap` to `<Nav>` in `HeaderAllButton.js`, preserving the desktop layout without hiding overflow globally.
3. **Shared-Hosting `C=30` Concurrency Ceiling (Platform Constraint):** Simultaneous bursts >= 30 requests hit Hostinger LVE/MySQL socket limits (`SQLSTATE[HY000] [2002] Operation not permitted`).
4. **Live Write-Path POS Checkout / Stock Deduction:** Not executed on live production per safety rules ("Do not create fake sales or purchases").

### Post-Deployment Verification (2026-12-02 — `https://pos.ddgbd.com`)
1. **Backup Confirmation (`/home/u776743488/stockmate_backups/pre_pos_ddgbd_minor_opt_20261202/`):**
   - `SettingAPIController.php` (`10,355` bytes), `app.js` (`8,203,120` bytes), `mix-manifest.json` (`6,313` bytes), `app_public_mix-manifest.json` (`6,313` bytes).
2. **Exact Deployed Files & SHA256 Verification (100% Match):**
   - `app/Http/Controllers/API/SettingAPIController.php`: `a3daffa0a7e1fa3bbbc7da503db0d2891410cac787b3a918c7f3e321f47825f5` (`11,226` bytes)
   - `public_html/pos/js/app.js`: `7cff64b08300c0b61d66b725e4362974100fdd0795a347054bde4c2f7acdf826` (`8,203,512` bytes)
   - `public_html/pos/mix-manifest.json` & `pos_ddgbd_app/public/mix-manifest.json`: `35cb1544fd22678388c5add56ab8cd6fcec32289ad1ea008467286c886ce8dc2` (`6,313` bytes)
3. **Laravel Verification:** `php -l` passed on `SettingAPIController.php`; `optimize:clear`, `config:cache`, `route:cache`, and `view:cache` all succeeded.
4. **Live Asset & API Verification:**
   - `/login` HTML serves `<script src="/js/app.js?id=46d7e681dc5e5aa6be98276f3d95c629"></script>`; `GET /js/app.js?id=46d7e681dc5e5aa6be98276f3d95c629` -> `HTTP 200`.
   - `GET /images/click_audio.mp3` -> `HTTP 200` (`7,960` bytes, `audio/mpeg`).
   - `GET /api/pos-settings` & `GET /api/settings` (NorthStar tenant) -> `HTTP 200`, `click_audio = https://pos.ddgbd.com/images/click_audio.mp3`.
5. **Post-Deployment Desktop & Mobile `/user/pos` Visual QA (Visible Authenticated Chromium):**
   - `1440px`: `scrollWidth=1440`, `overflowX=false`, `audioSrcs=["https://pos.ddgbd.com/images/click_audio.mp3", ...]`
   - `375px`: `scrollWidth=370`, `overflowX=false`
   - `390px`: `scrollWidth=385`, `overflowX=false`
   - `430px`: `scrollWidth=425`, `overflowX=false`
   - `consoleErrors: []`, `pageErrors: []`, `localhostRequests: []`.
6. **Database Integrity & Logs:** `u776743488_pos` row counts 100% unchanged (`sales=200`, `products=1047`, `purchases=67`, `users=11`, `stores=7`); `storage/logs/laravel.log` untouched (`2026-12-01 16:26:23 UTC`); `stockmate.pnextmedia.com` -> `HTTP 200`.
7. **Remaining Platform Constraint:** Hostinger shared-hosting `C=30` MySQL socket concurrency limit (`SQLSTATE[HY000] [2002] Operation not permitted`) remains a hosting-tier LVE ceiling.

---

## 12. Backup & Rollback Instructions

- **Verified Hostinger Backups:**
  - `/home/u776743488/stockmate_backups/pre_pos_ddgbd_phase2_20261201/` (`u776743488_pos_pre_phase2.sql.gz` `227 KB`, `phase2_files_backup.tar.gz` `3.2 KB`, `Console_Kernel.php.bak`)
  - `/home/u776743488/stockmate_backups/pre_pos_ddgbd_perf_opt_20261201_090819/` (`u776743488_pos_pre_opt.sql.gz` `221 KB`)
  - `/home/u776743488/stockmate_backups/pre_pos_ddgbd_migration_20261201_084113/` (`u776743488_stockmate_backup.sql.gz` `221 KB`)
- **Rollback Command (if reverting Phase 2 files):**
  ```bash
  cd /home/u776743488/pos_ddgbd_app
  tar -xzf /home/u776743488/stockmate_backups/pre_pos_ddgbd_phase2_20261201/phase2_files_backup.tar.gz -C /home/u776743488/pos_ddgbd_app
  cp /home/u776743488/stockmate_backups/pre_pos_ddgbd_phase2_20261201/Console_Kernel.php.bak app/Console/Kernel.php
  /opt/alt/php83/usr/bin/php artisan optimize:clear
  /opt/alt/php83/usr/bin/php artisan config:cache
  /opt/alt/php83/usr/bin/php artisan route:cache
  /opt/alt/php83/usr/bin/php artisan view:cache
  ```
