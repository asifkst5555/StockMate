# StockMate POS — Production Stability, Performance & Optimization Audit

**Audit Date:** 2026-12-01  
**Production URL:** `https://pos.ddgbd.com`  
**Legacy Rollback URL (Preserved Untouched):** `https://stockmate.pnextmedia.com/app/login`  
**Application Root (Hostinger):** `/home/u776743488/pos_ddgbd_app`  
**Public Webroot (Hostinger):** `/home/u776743488/domains/ddgbd.com/public_html/pos`  
**Local Source Workspace:** `/Users/macminim4/Projects/Stock_Mate`  
**Database Schema:** `u776743488_pos` (`localhost`)

---

## 1. Executive Summary & Overall Verdict

**Verdict: `CONDITIONALLY STABLE`**

The StockMate POS deployment at `https://pos.ddgbd.com` previously suffered from severe intermittent stalls, sluggish reloads, and spiky multi-widget latency under Hostinger shared-hosting constraints. Our root-cause investigation identified four concrete systemic causes rather than isolated server flakiness:

1. **Broken Frontend Cache Busting (`app.blade.php`):** `<script src="/js/app.js?t={{ time() }}"></script>` appended the current Unix epoch on every HTML request, forcing browsers to bypass CDN/HTTP caching and re-download the unsplit `7.9 MB` (`2.74 MB` Brotli) JavaScript bundle on every hard navigation or refresh.
2. **Severe N+1 Query Multiplication in Core Listings:** Listing endpoints ran `87–154` SQL queries per 10-row page (`main-products`, `products`, `sales`, `purchases`), while `PurchaseAPIController::index()` always executed three unguarded `->get()->count()` full-table/filtered checks even when `$search` was empty, and `/api/stock-alerts` executed `34` queries.
3. **Missing Multi-Tenant Composite Indexes:** High-frequency lookups on `sadmin_settings`, `settings`, `sales`, `purchases`, `manage_stocks`, `products`, and `main_products` relied on full scans, single-column `tenant_id` scans, or `Using filesort`.
4. **Sanctum Stateful Session Contention & Unbounded External HTTP Timeout:** Sending `Referer` from `pos.ddgbd.com` (`SANCTUM_STATEFUL_DOMAINS=pos.ddgbd.com`) activated `EnsureFrontendRequestsAreStateful` + `SESSION_DRIVER=file` across parallel dashboard XHR requests, nearly doubling concurrent wall time (`789.7 ms` vs `1,517.1 ms`). Separately, `SaleRepository::storeSale()` instantiated `new \GuzzleHttp\Client()` without timeouts during SMS notification delivery.

Safe, reversible optimizations were implemented, built, and deployed:
- **Database indexing** (`2026_12_01_150000_add_performance_indexes.php`, executed in `86 ms`) eliminated table scans on `sadmin_settings` (`58 -> 1` examined rows) and `Using filesort` on `sales`.
- **SQL query reductions** dropped query counts by **76% on `/api/main-products` (`154 -> 37`)**, **89.5% on `/api/products` (`124 -> 13`)**, **91.9% on `/api/sales` (`124 -> 10`)**, **52.9% on `/api/stock-alerts` (`34 -> 16`)**, and **33.3% on `/api/purchases` (`87 -> 58`)**.
- **Mix asset versioning & frontend runtime hardening** enabled `Cache-Control: public, max-age=604800` with Brotli compression on `/js/app.js?id=0e1e200956e4fb9ba9784d164048c5d4`, added `30,000 ms` Axios timeouts, reduced `Header` clock polling from `1s` to `30s`, and removed unnecessary per-route CSS reloads in `App.js`.

**Why `CONDITIONALLY STABLE` (not `STABLE`):**
- Hostinger shared-hosting ceilings remain (single resident `lsphp` worker observed at baseline, MariaDB `max_user_connections = 75`, `wait_timeout = 20`, disabled `proc_open`/`exec`/`shell_exec`/`symlink`).
- Hostinger hPanel scheduled cron (`php artisan schedule:run`) is not yet configured (SSH `crontab` binary is absent), meaning queued jobs such as `ProcessProductImportJob` will sit in `jobs` until a cron trigger is added in hPanel.
- `SANCTUM_STATEFUL_DOMAINS=pos.ddgbd.com` still engages file-backed session locking on browser API requests, adding latency under burst concurrency.
- Pre-existing defect discovered in `ManageStockAPIController::stockReport()` (`whereHas('warehouse')` called with 1 argument throws HTTP `422` `ArgumentCountError`).
- Live interactive Chrome DevTools verification post-optimization was blocked by macOS `EPERM` reading Chrome's `DevToolsActivePort` (server/HTTP/API/log/DB/unit-test checks all ran and passed, except `stock-report` noted above).

---

## 2. Production Environment & Hostinger Resource Audit

| Metric / Setting | Observed Production Value | Assessment |
|---|---|---|
| Host CPU Cores (`nproc`) | `64` (shared host node) | Shared multi-tenant host CPU |
| Host RAM (`free -m`) | `514,831 MB` total, `317,686 MB` used, `64,297 MB` free, `197,145 MB` available | Healthy host memory headroom |
| Host Swap (`free -m`) | `257,415 MB` total, `227,560 MB` free | Minimal swap pressure |
| Disk (`/home/u776743488`) | `21T` total, `11T` used, `11T` avail (`50%`) | Ample storage |
| Inodes (`df -i`) | `351,438,848` total, `184,875,341` used (`53%`) | Healthy inode availability |
| PHP Binary & Version | `/opt/alt/php83/usr/bin/php` (`PHP 8.3.37`) | Supported runtime |
| Active User Workers (`ps -u u776743488`) | Single resident `lsphp` worker (`PID 1052994`, `RSS 54060 KB`) | Low concurrency ceiling per shared account |
| `memory_limit` / `post_max_size` / `upload_max_filesize` | `2048M` / `2048M` / `2048M` | Generous per-request limit |
| `max_execution_time` / `max_input_time` | `0` / `-1` (CLI; LiteSpeed SAPI enforces web request caps) | Web hangs risk LVE worker saturation |
| `realpath_cache_size` | `4096K` | Properly sized for Laravel |
| OPcache Configuration | `opcache.enable=On`, `memory_consumption=256M`, `max_accelerated_files=16229`, `validate_timestamps=On` | Enabled and healthy |
| Disabled PHP Functions Impact | `proc_open` disabled (`php artisan about` throws `LogicException`) | Blocks Symfony `Process`-based Artisan commands (`exec`/`shell_exec`/`symlink` also restricted) |

---

## 3. Database & Query Performance Audit

### MariaDB 11.8.9 Server Configuration (`11.8.9-MariaDB-log`)

| Variable / Status | Observed Value | Implication |
|---|---|---|
| `max_connections` (global) | `2000` | Server-wide cap |
| `max_user_connections` | `75` | Hard per-user DB connection cap — long PHP hangs exhaust this quickly |
| `wait_timeout` / `interactive_timeout` | `20s` / `20s` | Short idle connection lifetime |
| `innodb_buffer_pool_size` | `107,803,049,984` (~`100.4 GiB`) | Shared DB node buffer pool |
| `slow_query_log` / `long_query_time` | `ON` / `3.000000s` | Server-wide `Slow_queries = 948` |
| `query_cache_type` | `OFF` | Modern MariaDB default; relies on proper indexing |
| `table_open_cache` | `51200` | Adequate |
| Connection Status Snapshot | `Threads_connected = 114`, `Threads_running = 1`, `Max_used_connections = 422`, `Aborted_clients = 2,150,678`, `Aborted_connects = 151,879` | High host-wide churn reinforces need for short queries |

### Schema Index Optimization (`2026_12_01_150000_add_performance_indexes.php`)

Executed idempotent migration [2026_12_01_150000_add_performance_indexes.php](file:///Users/macminim4/Projects/Stock_Mate/database/migrations/2026_12_01_150000_add_performance_indexes.php) on `u776743488_pos` (`86 ms` total execution time). Nine composite/lookup indexes were added:

- `sadmin_settings`: `sadmin_settings_key_idx` (`key`)
- `settings`: `settings_tenant_key_idx` (`tenant_id`, `key`)
- `sales`: `sales_tenant_created_idx` (`tenant_id`, `created_at`), `sales_tenant_date_idx` (`tenant_id`, `date`)
- `purchases`: `purchases_tenant_created_idx` (`tenant_id`, `created_at`), `purchases_tenant_date_idx` (`tenant_id`, `date`)
- `manage_stocks`: `manage_stocks_tenant_alert_idx` (`tenant_id`, `alert`)
- `products`: `products_tenant_name_idx` (`tenant_id`, `name`)
- `main_products`: `main_products_tenant_created_idx` (`tenant_id`, `created_at`)

### `EXPLAIN` Execution Plan Comparison (Measured Before vs After)

| Query Target | BEFORE (`type` / `key` / `rows` / `Extra`) | AFTER (`type` / `key` / `rows` / `Extra`) |
|---|---|---|
| `settings` (`tenant_id` + `key`) | `type=ref`, `key=settings_tenant_id_foreign`, `rows=46`, `Using index condition; Using where` | `type=ref`, `key=settings_tenant_key_idx`, `rows=1`, `Using index condition` |
| `sadmin_settings` (`key`) | `type=ALL`, `key=NULL`, `rows=58`, `Using where` | `type=ref`, `key=sadmin_settings_key_idx`, `rows=1`, `Using index condition` |
| `sales` listing (`tenant_id` + `ORDER BY created_at`) | `type=ref`, `key=sales_tenant_id_foreign`, `rows=4`, `Using index condition; Using where; Using filesort` | `type=ref`, `key=sales_tenant_created_idx`, `rows=4`, `Using where` (`filesort` eliminated) |
| `manage_stocks` alerts (`tenant_id` + `alert`) | `type=ref`, `key=manage_stocks_tenant_id_index`, `rows=83`, `Using index condition; Using where` | `type=ref`, `key=manage_stocks_tenant_alert_idx`, `rows=1`, `Using index condition` |

---

## 4. Backend API N+1 Query & Bottleneck Elimination

### Implemented Fixes

1. **Tenant-Scoped Per-Request Unit Memoization:** Added `findCachedArray($id)` (auto-flushed via `saved` / `deleted` model events) in [Unit.php](file:///Users/macminim4/Projects/Stock_Mate/app/Models/Unit.php) and [BaseUnit.php](file:///Users/macminim4/Projects/Stock_Mate/app/Models/BaseUnit.php), replacing repeated per-row queries in [SaleItem.php](file:///Users/macminim4/Projects/Stock_Mate/app/Models/SaleItem.php), [PurchaseItem.php](file:///Users/macminim4/Projects/Stock_Mate/app/Models/PurchaseItem.php), [MainProduct.php](file:///Users/macminim4/Projects/Stock_Mate/app/Models/MainProduct.php), and [Product.php](file:///Users/macminim4/Projects/Stock_Mate/app/Models/Product.php).
2. **Eager-Loading Guards & In-Memory Collection Computation:** Added `relationLoaded(...)` checks and in-memory `stocks` / `payments` aggregation in [MainProduct.php](file:///Users/macminim4/Projects/Stock_Mate/app/Models/MainProduct.php), [Product.php](file:///Users/macminim4/Projects/Stock_Mate/app/Models/Product.php), and [Sale.php](file:///Users/macminim4/Projects/Stock_Mate/app/Models/Sale.php).
3. **Controller Eager Loading & Search Guarding:** Updated [MainProductAPIController.php](file:///Users/macminim4/Projects/Stock_Mate/app/Http/Controllers/API/MainProductAPIController.php), [ProductAPIController.php](file:///Users/macminim4/Projects/Stock_Mate/app/Http/Controllers/API/ProductAPIController.php), [SaleAPIController.php](file:///Users/macminim4/Projects/Stock_Mate/app/Http/Controllers/API/SaleAPIController.php), [PurchaseAPIController.php](file:///Users/macminim4/Projects/Stock_Mate/app/Http/Controllers/API/PurchaseAPIController.php) (guarded empty `$search !== ''` and replaced `->get()->count()` with `->exists()`), and [DashboardAPIController.php](file:///Users/macminim4/Projects/Stock_Mate/app/Http/Controllers/API/DashboardAPIController.php) (`stockAlerts` eager load with `$stock->unsetRelation('product')` to prevent circular JSON serialization).

### Kernel Request Profiler Comparison (Before vs After)

| Endpoint | BEFORE (`SQL#` / `SQL ms` / `Total ms`) | AFTER (`SQL#` / `SQL ms` / `Total ms`) | Query Reduction |
|---|---|---|---|
| `/api/main-products?page[size]=10` | `154` / `24.26 ms` / `56.48 ms` | `37` / `5.82 ms` / `26.91 ms` | **-76.0% SQL** |
| `/api/products?page[size]=10` | `124` / `19.18 ms` / `43.47 ms` | `13` / `2.06 ms` / `13.65 ms` | **-89.5% SQL** |
| `/api/sales?page[size]=10` | `124` / `19.57 ms` / `55.27 ms` | `10` / `1.57 ms` / `16.32 ms` | **-91.9% SQL** |
| `/api/purchases?page[size]=10` | `87` / `26.95 ms` / `65.43 ms` | `58` / `9.39 ms` / `33.83 ms` | **-33.3% SQL** |
| `/api/stock-alerts` | `34` / `5.44 ms` / `27.07 ms` | `16` / `3.42 ms` / `72.02 ms` | **-52.9% SQL** |
| `/api/warehouse-report` | `10` / `4.96 ms` / `10.46 ms` | `10` / `2.04 ms` / `6.29 ms` | Faster DB execution |
| `/api/customers?page[size]=10` | `4` / `1.28 ms` / `8.52 ms` | `4` / `0.78 ms` / `4.77 ms` | Clean baseline |
| `/api/suppliers?page[size]=10` | `4` / `2.25 ms` / `7.42 ms` | `4` / `0.74 ms` / `4.02 ms` | Clean baseline |
| `/api/account/subscription` | `18` / `7.76 ms` / `19.64 ms` | `18` / `3.02 ms` / `10.04 ms` | Faster DB execution |
| `/api/account/subscription/usage` | `14` / `3.72 ms` / `9.04 ms` | `14` / `2.65 ms` / `5.23 ms` | Faster DB execution |

---

## 5. Middleware, Session Contention & Sanctum Latency Findings

API routes in [Kernel.php](file:///Users/macminim4/Projects/Stock_Mate/app/Http/Kernel.php) run `EnsureFrontendRequestsAreStateful`, `ThrottleRequests:api`, and `SubstituteBindings`. Because `.env` sets `SANCTUM_STATEFUL_DOMAINS=pos.ddgbd.com` and `SESSION_DRIVER=file`, any API request carrying `Referer: https://pos.ddgbd.com/...` acquires and releases a PHP file session lock even when authenticated with a stateless Bearer token.

- **Measured BEFORE (10 concurrent dashboard API calls WITHOUT `Referer`):** `WALL_TIME = 789.7 ms` (all HTTP `200`, individual requests `496.3 ms – 772.3 ms`).
- **Measured BEFORE (10 concurrent dashboard API calls WITH `Referer: https://pos.ddgbd.com/user/dashboard`):** `WALL_TIME = 1,517.1 ms` (`/api/today-sales-purchases-count` spiked to `1,504.0 ms`), roughly **2x slower** solely due to file-session locking across parallel React dashboard fetches.
- **Measured AFTER (10 concurrent dashboard API calls WITHOUT `Referer`):** `WALL_TIME = 769.5 ms` (all HTTP `200`, individual requests `462.1 ms – 756.8 ms`).

This remains intentionally documented rather than altered in `.env` so stateful web flows are not unexpectedly changed without explicit approval; removing `pos.ddgbd.com` from `SANCTUM_STATEFUL_DOMAINS` (since React uses `Authorization: Bearer`) or switching sessions to DB/Redis (unavailable on shared host) would remove the file lock penalty.

---

## 6. External HTTP Calls, Queues, Scheduler & Timeout Hardening

1. **SMS Gateway Timeout Fix ([SaleRepository.php](file:///Users/macminim4/Projects/Stock_Mate/app/Repositories/SaleRepository.php#L194)):** Replaced unbounded `new \GuzzleHttp\Client()` in `storeSale()` with `new \GuzzleHttp\Client(['timeout' => 5, 'connect_timeout' => 5])`, matching [SaleReturnRepository.php](file:///Users/macminim4/Projects/Stock_Mate/app/Repositories/SaleReturnRepository.php#L239). This prevents stalled third-party SMS endpoints from tying up Hostinger `lsphp` workers for minutes.
2. **MediaLibrary Synchronous Conversions:** Updated live `.env` on Hostinger to set `QUEUE_CONVERSIONS_BY_DEFAULT=false` and rebuilt Laravel caches, ensuring uploaded product/brand media thumbnails convert immediately rather than waiting on a queue worker.
3. **Queue & Cron Limitation:** `QUEUE_CONNECTION=database` is active and `ProcessProductImportJob` implements `ShouldQueue`. `php artisan schedule:list` defines four scheduled commands (`queue:work database --stop-when-empty --max-time=50 --timeout=45 --tries=3 --backoff=10`, `queue:prune-failed`, `sanctum:prune-expired`, `subscriptions:send-reminders`). Because `crontab` is absent in Hostinger SSH, **a Hostinger hPanel cron job running `php artisan schedule:run` every minute is still required** for background product imports and subscription reminder automation. Current queue tables: `jobs = 0`, `failed_jobs = 0`.

---

## 7. Frontend Asset Caching, Bundle & React Render Optimization

1. **Root Cause Fixed in [app.blade.php](file:///Users/macminim4/Projects/Stock_Mate/resources/views/web/app.blade.php#L20):** Changed `<script src="/js/app.js?t={{ time() }}"></script>` to `<script src="{{ mix('js/app.js') }}"></script>`. Live HTML at `https://pos.ddgbd.com/login` now serves `/js/app.js?id=0e1e200956e4fb9ba9784d164048c5d4`.
2. **Live CDN & Cache Verification (`GET https://pos.ddgbd.com/js/app.js?id=0e1e200956e4fb9ba9784d164048c5d4`):**
   - `HTTP 200` in `523.2 ms` (`Server: hcdn`, `Content-Encoding: br`)
   - Disk size: `7.9 MB` (`mix-manifest.json` `6.2 KB`); over-the-wire Brotli size: `2,742,387` bytes (`2.62 MiB`)
   - Headers: `Cache-Control: public, max-age=604800` (7 days), `Expires: Tue, 08 Dec 2026 09:17:25 GMT`, `ETag: "7d2b70-6b0e8f23-40e62dbc203e6720;br"`, `Vary: Accept-Encoding`
3. **Client Network Timeouts ([apiConfig.js](file:///Users/macminim4/Projects/Stock_Mate/resources/pos/src/config/apiConfig.js), [apiConfigWithoutToken.js](file:///Users/macminim4/Projects/Stock_Mate/resources/pos/src/config/apiConfigWithoutToken.js)):** Added `timeout: 30000` (`30s`) to prevent hung promises during transient network or server pauses.
4. **React Render Efficiency ([Header.js](file:///Users/macminim4/Projects/Stock_Mate/resources/pos/src/components/header/Header.js), [App.js](file:///Users/macminim4/Projects/Stock_Mate/resources/pos/src/App.js)):**
   - Reduced top-bar clock `setInterval` from `1000 ms` to `30000 ms`, cutting unnecessary full-header React re-renders by `30x`.
   - Changed `App.js` `selectCSS()` `useEffect` dependency from `[location.pathname]` to `[updatedLanguage]`, preventing CSS stylesheet swaps from re-running on every client-side route navigation.

---

## 8. Cache Configuration & Laravel Optimization State

Confirmed on `/home/u776743488/pos_ddgbd_app`:
- Route count: `525` routes compiled cleanly.
- `bootstrap/cache/` contains `config.php`, `packages.php`, `routes-v7.php`, and `services.php` rebuilt after `.env` and PHP deployments via `config:cache`, `route:cache`, and `view:cache`.

---

## 9. End-to-End Controlled Load, Latency & Concurrency Benchmarks

All production HTTP checks used single-user sequential or controlled 10-call dashboard bursts (`errors = 0` across all optimized endpoints except the pre-existing `stock-report` bug documented in Section 10).

### Auth & Serial API Latency (External HTTPS from Client, 5 Runs Each After Optimization)

| Operation / Endpoint | Runs | Avg Latency | P95 Latency | HTTP Errors |
|---|---|---|---|---|
| `POST /api/login` (3 sequential logins) | `3` | `[651.7, 646.5, 573.2] ms` | — | `0` |
| `GET /api/main-products?page[size]=10` | `5` | `576.6 ms` | `629.1 ms` | `0` |
| `GET /api/products?page[size]=10` | `5` | `635.4 ms` | `739.3 ms` | `0` |
| `GET /api/sales?page[size]=10` | `5` | `865.2 ms` | `1,532.1 ms` | `0` |
| `GET /api/purchases?page[size]=10` | `5` | `667.2 ms` (down from `1,213 / 858 ms` before) | `707.0 ms` | `0` |
| `GET /api/stock-alerts` | `5` | `868.1 ms` | `1,567.5 ms` | `0` |
| `GET /api/warehouse-report` | `5` | `508.5 ms` (down from `1,096 / 662 ms` before) | `595.6 ms` | `0` |

### Concurrent 10-Call Dashboard Burst (After Optimization, Stateless Bearer)

- **Wall Time:** `769.5 ms` (`10/10` HTTP `200`, `0` errors)
- **Breakdown:** `config` (`482.0 ms`), `stores` (`756.8 ms`), `front-setting` (`606.1 ms`), `today-sales-purchases-count` (`476.5 ms`), `dashboard-store-config` (`704.8 ms`), `top-selling-products` (`469.7 ms`), `week-selling-purchases` (`462.1 ms`), `stock-alerts` (`579.4 ms`), `account/subscription` (`548.1 ms`), `account/subscription/usage` (`467.4 ms`).

### Additional Report Endpoints Verified (After Optimization, Single Call)

- `profit-loss-report`: `HTTP 200` (`553.5 ms`, `252` bytes)
- `today-sales-overall-report`: `HTTP 200` (`715.1 ms`, `508` bytes)
- `top-selling-product-report`: `HTTP 200` (`509.6 ms`, `1,732` bytes)
- `stock-valuation?page[size]=10`: `HTTP 200` (`462.7 ms`, `537` bytes)
- `get-sale-product-report?page[size]=10`: `HTTP 200` (`548.5 ms`, `548` bytes)
- `get-purchase-product-report?page[size]=10`: `HTTP 200` (`540.0 ms`, `564` bytes)
- `stock-report?page[size]=10`: `HTTP 422` (`495.9 ms`) — pre-existing code defect (see Section 10).

---

## 10. Pre-Existing Defects & Operational Limitations Discovered

1. **`ManageStockAPIController::stockReport()` ArgumentCountError (HTTP 422):**  
   In [ManageStockAPIController.php](file:///Users/macminim4/Projects/Stock_Mate/app/Http/Controllers/API/ManageStockAPIController.php#L33-L46), both branches call `$this->manageStockRepository->whereHas('warehouse')` with one argument, whereas `Prettus\Repository\Eloquent\BaseRepository::whereHas()` requires two arguments (`ArgumentCountError`). Left untouched to keep scope strictly within approved performance optimization; requires a targeted bugfix (`whereHas('warehouse', fn () => ...)` or Eloquent query).
2. **`helpers.php::getLogo()` Filesystem URL Check:**  
   [helpers.php](file:///Users/macminim4/Projects/Stock_Mate/app/helpers.php#L273) uses `File::exists(asset($logoImage))` / `file_get_contents(asset($logoImage))`, passing an HTTP URL into local filesystem / URL wrappers. Left flagged for follow-up cleanup (`public_path(...)` local check).
3. **Single Monolithic `app.js` Bundle (`7.9 MB` / `2.74 MB` Brotli):**  
   First-time cold browser loads on slow mobile connections still parse ~`7.9 MB` of uncompressed JS because Laravel Mix builds a single bundle without route-level code splitting.
4. **Shared Hosting Platform Constraints:**  
   `proc_open`, `exec`, `shell_exec`, and `symlink` are disabled; MariaDB caps user concurrency at `max_user_connections = 75` (`wait_timeout = 20`); single resident `lsphp` worker scales conservatively under burst concurrency.

---

## 11. Production Data Integrity, Error Logs & Old Deployment Isolation

- **Database Record Counts (`u776743488_pos`, Verified Post-Optimization):**
  - `users`: `11`
  - `stores`: `7`
  - `products`: `1,047`
  - `sales`: `198`
  - `purchases`: `67`
  - `customers`: `89`
  - `suppliers`: `61`
  - `jobs`: `0` | `failed_jobs`: `0`
- **Routing & Legacy Deployment Isolation:**
  - `https://pos.ddgbd.com/` -> `HTTP 302` redirect to `https://pos.ddgbd.com/login` (`HTTP 200`).
  - `https://stockmate.pnextmedia.com/app/login` -> `HTTP 200` (`862.2 ms`), untouched and operational.
- **Laravel Log Audit (`/home/u776743488/pos_ddgbd_app/storage/logs/laravel.log`):**
  - `574` lines (`89 KB`). Every entry on `2026-12-01` traced directly to audit/verification commands:
    - `09:03:03`: `php artisan about` (`proc_open` disabled)
    - `09:03:36`: diagnostic `SHOW VARIABLES` quoting syntax error
    - `09:12:38 – 09:13:36`: temporary `Recursion detected` on `/api/stock-alerts` before adding `$stock->unsetRelation('product')` (verified clean afterward: `HTTP 200`, `16` queries, `0` errors across all subsequent serial and concurrent tests)
    - `09:16:07`: `ManageStockAPIController::stockReport()` line 45 `ArgumentCountError` during report audit probe.

---

## 12. Verification Scope & Browser Check Limitation

| Check | Status | Details |
|---|---|---|
| PHP Syntax Lint (`php -l`) | **PASS (`15/15` files)** | Zero syntax errors across all modified backend PHP files and migration |
| Frontend Jest Test Suite | **PASS (`16/16` suites, `132/132` tests)** | `SKIP_PREFLIGHT_CHECK=true npx react-scripts test --roots resources/pos/src --testMatch='**/__tests__/**/*.test.js' --watchAll=false --runInBand --no-color` (`4.045 s`) |
| Mix Production Build (`npm run prod`) | **PASS** | Compiled updated JS bundle and `mix-manifest.json` (`0e1e200956e4fb9ba9784d164048c5d4`) |
| Database Migration & `EXPLAIN` | **PASS** | `2026_12_01_150000_add_performance_indexes` (`86 ms`); `ALL`/`filesort` removed |
| Live API Profiler, Serial P95 & 10-Concurrent | **PASS** | Verified on live `pos.ddgbd.com` (`0` errors on all optimized endpoints) |
| Live CDN Cache Headers (`/js/app.js?id=...`) | **PASS** | `HTTP 200`, `Cache-Control: public, max-age=604800`, Brotli `2,742,387` bytes |
| Post-Opt Interactive Chrome DevTools QA | **BLOCKED (macOS `EPERM`)** | `chrome_devtools` MCP could not read `~/Library/Application Support/Google/Chrome/DevToolsActivePort` (`EPERM`); requires granting macOS Files & Folders permission to run live Chromium console/cache verification |

*(Note: Backend PHPUnit feature suites were not re-executed during this production audit turn.)*

---

## 13. Complete Change Inventory & Rollback Procedure

### Modified / Added Files

- **Database Migration:** [2026_12_01_150000_add_performance_indexes.php](file:///Users/macminim4/Projects/Stock_Mate/database/migrations/2026_12_01_150000_add_performance_indexes.php)
- **Backend Models:** [Unit.php](file:///Users/macminim4/Projects/Stock_Mate/app/Models/Unit.php), [BaseUnit.php](file:///Users/macminim4/Projects/Stock_Mate/app/Models/BaseUnit.php), [SaleItem.php](file:///Users/macminim4/Projects/Stock_Mate/app/Models/SaleItem.php), [PurchaseItem.php](file:///Users/macminim4/Projects/Stock_Mate/app/Models/PurchaseItem.php), [MainProduct.php](file:///Users/macminim4/Projects/Stock_Mate/app/Models/MainProduct.php), [Product.php](file:///Users/macminim4/Projects/Stock_Mate/app/Models/Product.php), [Sale.php](file:///Users/macminim4/Projects/Stock_Mate/app/Models/Sale.php)
- **Backend Controllers & Repositories:** [MainProductAPIController.php](file:///Users/macminim4/Projects/Stock_Mate/app/Http/Controllers/API/MainProductAPIController.php), [ProductAPIController.php](file:///Users/macminim4/Projects/Stock_Mate/app/Http/Controllers/API/ProductAPIController.php), [SaleAPIController.php](file:///Users/macminim4/Projects/Stock_Mate/app/Http/Controllers/API/SaleAPIController.php), [PurchaseAPIController.php](file:///Users/macminim4/Projects/Stock_Mate/app/Http/Controllers/API/PurchaseAPIController.php), [DashboardAPIController.php](file:///Users/macminim4/Projects/Stock_Mate/app/Http/Controllers/API/DashboardAPIController.php), [SaleRepository.php](file:///Users/macminim4/Projects/Stock_Mate/app/Repositories/SaleRepository.php)
- **Frontend & Blade:** [app.blade.php](file:///Users/macminim4/Projects/Stock_Mate/resources/views/web/app.blade.php), [apiConfig.js](file:///Users/macminim4/Projects/Stock_Mate/resources/pos/src/config/apiConfig.js), [apiConfigWithoutToken.js](file:///Users/macminim4/Projects/Stock_Mate/resources/pos/src/config/apiConfigWithoutToken.js), [Header.js](file:///Users/macminim4/Projects/Stock_Mate/resources/pos/src/components/header/Header.js), [App.js](file:///Users/macminim4/Projects/Stock_Mate/resources/pos/src/App.js)
- **Server Config & Compiled Public Assets:** `/home/u776743488/pos_ddgbd_app/.env` (`QUEUE_CONVERSIONS_BY_DEFAULT=false`), `/home/u776743488/domains/ddgbd.com/public_html/pos/js/app.js`, `/home/u776743488/domains/ddgbd.com/public_html/pos/mix-manifest.json`

### Pre-Optimization Backup Snapshot

Stored securely (`chmod 600` on sensitive files) on Hostinger at:  
`/home/u776743488/stockmate_backups/pre_pos_ddgbd_perf_opt_20261201_090819`
- `u776743488_pos_pre_opt.sql.gz` (`221 KB`)
- `modified_php_backup.tar.gz` (`21 KB`)
- `app.js` (`7.9 MB`), `mix-manifest.json` (`6.2 KB`), `app.blade.php` (`1.1 KB`), `.env.bak`

### Instant Rollback Steps (If Ever Required)

1. Restore PHP files, `.env`, and public assets:
   ```bash
   cd /home/u776743488/pos_ddgbd_app
   tar -xzf /home/u776743488/stockmate_backups/pre_pos_ddgbd_perf_opt_20261201_090819/modified_php_backup.tar.gz -C /home/u776743488/pos_ddgbd_app
   cp /home/u776743488/stockmate_backups/pre_pos_ddgbd_perf_opt_20261201_090819/app.blade.php resources/views/web/app.blade.php
   cp /home/u776743488/stockmate_backups/pre_pos_ddgbd_perf_opt_20261201_090819/.env.bak .env
   cp /home/u776743488/stockmate_backups/pre_pos_ddgbd_perf_opt_20261201_090819/app.js /home/u776743488/domains/ddgbd.com/public_html/pos/js/app.js
   cp /home/u776743488/stockmate_backups/pre_pos_ddgbd_perf_opt_20261201_090819/mix-manifest.json /home/u776743488/domains/ddgbd.com/public_html/pos/mix-manifest.json
   ```
2. Roll back only the index migration (preserving all transactional POS data):
   ```bash
   /opt/alt/php83/usr/bin/php artisan migrate:rollback --step=1 --force
   /opt/alt/php83/usr/bin/php artisan optimize:clear
   /opt/alt/php83/usr/bin/php artisan config:cache
   /opt/alt/php83/usr/bin/php artisan route:cache
   /opt/alt/php83/usr/bin/php artisan view:cache
   ```

---

## 14. Prioritized Recommendations & Production Sign-Off Checklist

1. **[P1 — Ops] Configure Hostinger hPanel Cron:** Add a 1-minute cron in Hostinger hPanel pointing to `/opt/alt/php83/usr/bin/php /home/u776743488/pos_ddgbd_app/artisan schedule:run >/dev/null 2>&1` so `ProcessProductImportJob`, failed-job pruning, Sanctum token cleanup, and subscription reminders execute reliably.
2. **[P1 — Bugfix] Fix `ManageStockAPIController::stockReport()`:** Fix the single-argument `whereHas('warehouse')` calls on lines `34` and `45` so `/api/stock-report` stops returning HTTP `422`.
3. **[P2 — Concurrency] Evaluate Removing `pos.ddgbd.com` from `SANCTUM_STATEFUL_DOMAINS`:** Because the React SPA authenticates via `Bearer` token (`apiConfig.js`), bypassing stateful file-session locking on `/api/*` eliminates the `2x` parallel dashboard latency overhead (`1,517 ms -> ~770 ms`).
4. **[P2 — Bundle Size] Split Heavy Frontend Vendor Modules:** Move POS-only libraries (`echarts`, `chart.js`, print/PDF dependencies) into dynamic `import()` chunks in a future frontend release to trim initial cold-load JS parsing below `7.9 MB`.
5. **[P3 — Interactive Browser Sign-Off]:** Grant Chrome Files & Folders access in macOS System Settings and run a quick live visual reload check on `https://pos.ddgbd.com/login` and `/user/dashboard` to confirm zero runtime console warnings/errors in Chrome.
