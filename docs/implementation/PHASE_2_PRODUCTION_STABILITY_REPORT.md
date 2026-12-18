# StockMate POS — Phase 2 Production Stability & Performance Report

**Report Date:** 2026-12-01  
**Production URL:** `https://pos.ddgbd.com`  
**Legacy Rollback URL (Preserved Untouched):** `https://stockmate.pnextmedia.com/app/login`  
**Application Root (Hostinger):** `/home/u776743488/pos_ddgbd_app`  
**Public Webroot (Hostinger):** `/home/u776743488/domains/ddgbd.com/public_html/pos`  
**Database Schema:** `u776743488_pos` (`localhost`, MariaDB `11.8.9`)

---

## 1. Final Verdict: `CONDITIONALLY STABLE`

All Phase 2 code defects and runtime bottlenecks have been resolved, deployed with backups, and verified live on `https://pos.ddgbd.com`:
- **Stock Report API (`/api/stock-report`)** HTTP `422 ArgumentCountError` is fixed and verified live across pagination, warehouse filtering, null-warehouse handling, and search (`HTTP 200`).
- **Sanctum Session Contention** is eliminated for Bearer-authenticated SPA requests via [ConditionalStatefulFrontendRequests.php](file:///Users/macminim4/Projects/Stock_Mate/app/Http/Middleware/ConditionalStatefulFrontendRequests.php), cutting 10-call concurrent dashboard wall time (with `Referer: https://pos.ddgbd.com/user/dashboard`) from **`1,517.1 ms` -> `526.0 ms`** (`-65.3%`).
- **Laravel Scheduler (`proc_open` Restriction)** was uncovered during live verification: `php artisan schedule:run` previously logged `LogicException: The Process class relies on proc_open, which is not available on your PHP installation`. Converting [Kernel.php](file:///Users/macminim4/Projects/Stock_Mate/app/Console/Kernel.php) to in-process `CallbackEvent`s (`Artisan::call()`) resolved this cleanly (`Running [queue-work-database] ... 3,024ms DONE`).
- **Controlled Load & Concurrency:** `0` server errors at `C=1`, `C=5`, `C=10`, `C=20`, and `30`-request sustained load.

**Why `CONDITIONALLY STABLE` (not `STABLE`):**
1. **Manual Hostinger hPanel Cron Setup Pending:** `crontab` is absent in SSH (`which: no crontab`) and `storage/logs/queue-cron.log` does not yet exist; the 1-minute cron trigger must be added in Hostinger hPanel UI for automated background queue/reminder execution.
2. **Shared-Hosting `C=30` Burst Ceiling:** At `30` simultaneous requests (`C=30`), `20/30` returned `HTTP 200` and `10/30` returned `HTTP 422` (`SQLSTATE[HY000] [2002] Operation not permitted`) due to Hostinger CloudLinux LVE / MySQL socket concurrency limits.

---

## 2. Root Causes & Fixes Implemented

### 2.1 Stock Report API (`HTTP 422 ArgumentCountError`)
- **Root Cause:** `ManageStockAPIController::stockReport()` previously called `$this->manageStockRepository->whereHas('warehouse')` with 1 argument, whereas `Prettus\Repository\Eloquent\BaseRepository::whereHas($relation, $closure)` requires 2 arguments.
- **Fix ([ManageStockAPIController.php](file:///Users/macminim4/Projects/Stock_Mate/app/Http/Controllers/API/ManageStockAPIController.php#L26-L76)):**
  - Passed the required closure: `->whereHas('warehouse', function ($query) {})`.
  - Eager-loaded `warehouse`, `product.productCategory`, `product.brand`, `product.mainProduct.media`, and `product.media` to prevent N+1 queries.
  - Added safe handling for `warehouse_id` (`null`, `undefined`, `all`, empty) and `search` (`code`, `name`, `product_cost`, `product_price`, `productCategory.name`), preserving tenant isolation.
- **Live Verification (`https://pos.ddgbd.com`):**
  - `GET /api/stock-report?page[size]=5&page[number]=1`: `HTTP 200` (`813.3 ms`, `meta.total=163`, `data_count=5`)
  - `GET /api/stock-report?page[size]=5&page[number]=2`: `HTTP 200` (`458.7 ms`, `meta.total=163`, `data_count=5`)
  - `GET /api/stock-report?warehouse_id=341&page[size]=5`: `HTTP 200` (`534.9 ms`, `meta.total=162`, `data_count=5`)
  - `GET /api/stock-report?warehouse_id=null&page[size]=5`: `HTTP 200` (`507.7 ms`, `meta.total=163`, `data_count=5`)
  - `GET /api/stock-report?search=a&page[size]=5`: `HTTP 200` (`572.7 ms`, `meta.total=153`, `data_count=5`)

### 2.2 Session Performance & Sanctum Contention
- **Audit Findings:**
  - `.env` sets `SANCTUM_STATEFUL_DOMAINS=pos.ddgbd.com` and `SESSION_DRIVER=file`.
  - Under `EnsureFrontendRequestsAreStateful`, any API request with `Referer: https://pos.ddgbd.com/...` started a file-backed PHP session (`FileSessionHandler` `flock`), serializing parallel React dashboard XHR requests (`789.7 ms` without `Referer` vs `1,517.1 ms` with `Referer`).
- **Fix ([ConditionalStatefulFrontendRequests.php](file:///Users/macminim4/Projects/Stock_Mate/app/Http/Middleware/ConditionalStatefulFrontendRequests.php), [Kernel.php](file:///Users/macminim4/Projects/Stock_Mate/app/Http/Kernel.php#L43)):**
  - Replaced `EnsureFrontendRequestsAreStateful` in the `api` middleware group with `ConditionalStatefulFrontendRequests`, which skips cookie/session startup when `filled($request->bearerToken())` is true, while delegating non-Bearer requests to `parent::handle()`.
  - Safe for Hostinger shared hosting (requires no Redis or DB session migration, preserves `web` session/CSRF flows, and rejects invalid Bearer tokens with `HTTP 401` without falling back to cookies).

### 2.3 Database Connection Stability
- **MariaDB Configuration (`u776743488_pos`):**
  - `max_connections = 2000`, `max_user_connections = 75`, `wait_timeout = 20`, `interactive_timeout = 20`, `slow_query_log = ON`, `long_query_time = 3.0s`.
  - `config/database.php`: No `PDO::ATTR_PERSISTENT` configured (avoids idle connection hoarding against `max_user_connections = 75`).
  - Transaction audit across `app/Repositories/` and `app/Http/Controllers/` showed balanced `beginTransaction()` / `commit()` / `rollBack()` usage across core POS workflows (only minor legacy mismatches in `CustomerImport` / `RoleRepository`).
  - Post-load DB snapshot: `Slow_queries = 0`, `Threads_running = 1`, `Threads_connected = 84–113` (server-wide), `Max_used_connections = 422`.

### 2.4 Laravel Scheduler & Hostinger Cron
- **Audit Finding:**
  - Hostinger PHP CLI `disable_functions` blocks `proc_open`, `exec`, `shell_exec`, `passthru`, `popen`, `symlink`.
  - Running `php artisan schedule:run` with `$schedule->command(...)` printed `25ms DONE` to stdout but silently threw `Symfony\Component\Process\Exception\LogicException` (`The Process class relies on proc_open`) in `laravel.log`.
  - `crontab` is not installed in SSH (`which: no crontab`), and `storage/logs/queue-cron.log` was absent.
- **Fix ([Kernel.php](file:///Users/macminim4/Projects/Stock_Mate/app/Console/Kernel.php)):**
  - Converted all 4 scheduled tasks (`queue-work-database`, `queue-prune-failed`, `sanctum-prune-expired`, `subscriptions-send-reminders`) to in-process `CallbackEvent`s via `scheduleInProcess()` using `Artisan::call()` and `->name(...)` for cache-mutex `withoutOverlapping()`.
  - Verified live on Hostinger: `php artisan schedule:run` executed `queue-work-database` in `3,024ms DONE` with zero `laravel.log` errors.
- **Required Hostinger hPanel Cron Command (1-minute interval `* * * * *`):**
  ```bash
  /opt/alt/php83/usr/bin/php /home/u776743488/pos_ddgbd_app/artisan schedule:run >/dev/null 2>&1
  ```

---

## 3. Before / After Performance & Load Benchmarks

### 3.1 10-Call Concurrent Dashboard Burst (Bearer Auth)
| Condition | Phase 1 (Before) | Phase 2 (After) | Change |
|---|---|---|---|
| **Without `Referer`** | `769.5 ms` wall (`10/10` HTTP `200`) | `614.6 ms` wall (`8` HTTP `200`, `2` HTTP `403` owner-only subscription routes) | `-20.1%` wall time |
| **With `Referer: https://pos.ddgbd.com/user/dashboard`** | `1,517.1 ms` wall (file-session lock) | **`526.0 ms` wall** (`avg=452.4 ms`, `p95=499.0 ms`) | **`-65.3%` wall time** |

### 3.2 Concurrency Sweep & Sustained Load (`https://pos.ddgbd.com`, With `Referer`)
Endpoints rotated: `/api/today-sales-purchases-count`, `/api/products?page[size]=10`, `/api/sales?page[size]=10`, `/api/purchases?page[size]=10`, `/api/stock-report?page[size]=10`.

| Concurrency | Requests | Wall Time | Avg Latency | P95 Latency | HTTP `200` | HTTP `422` (`2002 EPERM`) | HTTP `429` / `5xx` |
|---|---|---|---|---|---|---|---|
| `C = 1` | `1` | `514.2 ms` | `513.6 ms` | `513.6 ms` | `1` | `0` | `0 / 0` |
| `C = 5` | `5` | `636.2 ms` | `538.5 ms` | `617.8 ms` | `5` | `0` | `0 / 0` |
| `C = 10` | `10` | `928.1 ms` | `749.0 ms` | `895.1 ms` | `10` | `0` | `0 / 0` |
| `C = 20` | `20` | `1,557.4 ms` | `832.8 ms` | `948.9 ms` | `20` | `0` | `0 / 0` |
| `C = 30` (Run 1) | `30` | `1,218.7 ms` | `962.3 ms` | `1,148.4 ms` | `20` | `10` | `0 / 0` |
| `C = 30` (Run 2) | `30` | `1,313.5 ms` | `1,107.0 ms` | `1,300.5 ms` | `20` | `10` | `0 / 0` |
| **Sustained (`5 x 6`)** | `30` | `10,643.8 ms` | `751.6 ms` | `1,713.1 ms` | `30` | `0` | `0 / 0` |

### 3.3 Auth & Server Resource Telemetry Under Load
- **Auth Checks:** `POST /api/login` (invalid credentials) -> `HTTP 422` (`528.3 ms`); `POST /api/logout` (temporary token) -> `HTTP 200` (`538.1 ms`); subsequent `GET /api/stock-report` with revoked token -> `HTTP 401`.
- **Hostinger Server Telemetry During Burst:**
  - `lsphp` scaled from `1` resident worker to `4` workers (`54–60 MB` RSS each).
  - Host RAM: `514,831 MB` total, `203,779 MB` available; host 1m/5m/15m load average: `19.90, 20.03, 21.46` (64-core shared node).
  - API rate limiter (`RouteServiceProvider`): `150` requests/minute per user/IP (`0` `429`s triggered in controlled runs).

---

## 4. Regression, Security & Data Integrity Results

| Check | Result | Scope / Notes |
|---|---|---|
| **PHP Lint (`php -l`)** | **PASS (`5/5` files)** | `app/Console/Kernel.php`, `app/Http/Kernel.php`, `ManageStockAPIController.php`, `ConditionalStatefulFrontendRequests.php`, `Phase2StabilityAndStockReportTest.php` |
| **Frontend Jest Suite** | **PASS (`16/16` suites, `132/132` tests)** | `3.433 s` |
| **Phase 2 Regression Suite** | **PASS (`5/5` tests, `31` assertions)** | [Phase2StabilityAndStockReportTest.php](file:///Users/macminim4/Projects/Stock_Mate/tests/Feature/Phase2StabilityAndStockReportTest.php): `stock-report` pagination, `warehouse_id`/`null`/search filters, tenant isolation & `401`, Bearer session bypass & invalid-Bearer `401`, in-process schedule events |
| **Self-Contained SQLite Feature Suites** | **PASS (`40/40` tests, `198` assertions)** | `Phase2StabilityAndStockReportTest`, `Phase6SubscriptionSecurityHardeningTest`, `Phase7TrialManagementTest`, `Phase7_1TrialSettingsTest`, `SalePdfDownloadTest` |
| **Legacy MySQL-Dependent Feature Suites** | **NOT RUNNABLE ON SQLITE** | Suites expecting pre-migrated MySQL tables (`CrossTenantChildIdorTest`, etc.) failed with `SQLSTATE[HY000]: no such table: tenants` under `phpunit.xml` SQLite `:memory:` |
| **Production Data Integrity (`u776743488_pos`)** | **PASS (100% Unchanged)** | `users=11`, `stores=7`, `products=1047`, `sales=198`, `purchases=67`, `customers=89`, `suppliers=61`, `jobs=0`, `failed_jobs=0` |
| **Legacy Deployment Isolation** | **PASS** | `https://stockmate.pnextmedia.com/app/login` returned `HTTP 200` (`0.738 s`), untouched |

---

## 5. Deployment Safety, Backups & Rollback

- **Migrations:** Zero new database migrations in Phase 2.
- **Production Backup Directory:** `/home/u776743488/stockmate_backups/pre_pos_ddgbd_phase2_20261201/`
  - `u776743488_pos_pre_phase2.sql.gz` (`227 KB`, `chmod 600`)
  - `phase2_files_backup.tar.gz` (`3.2 KB`)
  - `Console_Kernel.php.bak`
- **Cache Rebuild Verified:** `optimize:clear`, `config:cache`, `route:cache`, `view:cache` all succeeded on Hostinger.
- **Rollback Commands (If Needed):**
  ```bash
  cd /home/u776743488/pos_ddgbd_app
  tar -xzf /home/u776743488/stockmate_backups/pre_pos_ddgbd_phase2_20261201/phase2_files_backup.tar.gz -C /home/u776743488/pos_ddgbd_app
  cp /home/u776743488/stockmate_backups/pre_pos_ddgbd_phase2_20261201/Console_Kernel.php.bak app/Console/Kernel.php
  /opt/alt/php83/usr/bin/php artisan optimize:clear
  /opt/alt/php83/usr/bin/php artisan config:cache
  /opt/alt/php83/usr/bin/php artisan route:cache
  /opt/alt/php83/usr/bin/php artisan view:cache
  ```
