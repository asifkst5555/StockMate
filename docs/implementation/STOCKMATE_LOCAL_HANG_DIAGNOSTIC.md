# StockMate Local Hang / Freeze Diagnostic Report

**Date:** 2026-12-02  
**Mode:** Strictly Read-Only Investigation (no containers restarted, no processes killed, no caches/DB/queues cleared, no code modified)

---

## 1. Executive Summary & Root Cause

**Confirmed Root Cause:**  
[docker-compose.local.yml](file:///Users/macminim4/Projects/Stock_Mate/docker-compose.local.yml) runs the Laravel backend via `php artisan serve --host=0.0.0.0 --port=8000` (`php -S 0.0.0.0:8000`) with **`PHP_CLI_SERVER_WORKERS` unset (single-process, single-threaded PHP CLI server)** and `max_execution_time=0` (unlimited).

Because the StockMate React SPA issues multiple concurrent XHR/asset requests on page load, navigation, and filtering, the single `php -S` worker strictly serializes every HTTP request one-by-one. Any slow request, browser keep-alive socket hold, or burst of concurrent requests blocks all other requests behind it, producing intermittent UI hangs and 30-second Axios timeouts (`timeout: 30000` in [apiConfig.js](file:///Users/macminim4/Projects/Stock_Mate/resources/pos/src/config/apiConfig.js)).

**Are recent Phase 4B / Subscription Search & Filter changes the cause?**  
**No.** All `SubscriptionRepository::searchAdminSubscriptions` queries execute in **0.71 ms – 12.71 ms** on the local `digital_inventory_pos` database, with no MySQL locks, no N+1 user queries, and no React `useEffect` infinite loop.

---

## 2. Diagnostic Evidence

### A. Docker, PHP Server & System Resources
- **`docker inspect`:**
  - `digital_inventory_pos_app`: `Status=running`, `Restarts=0`
  - `digital_inventory_pos_mysql`: `Status=running`, `Restarts=0`, `Health=healthy`
- **`docker stats --no-stream`:**
  - `digital_inventory_pos_app`: `CPU 0.03%`, `MEM 163.8 MiB / 7.748 GiB (2.06%)`, **`PIDS = 2`**
  - `digital_inventory_pos_mysql`: `CPU 0.68%`, `MEM 631.5 MiB / 7.748 GiB (7.96%)`, `PIDS = 46`
- **`docker top digital_inventory_pos_app`:**
  - PID `747`: `php artisan serve --host=0.0.0.0 --port=8000`
  - PID `892`: `/usr/local/bin/php -S 0.0.0.0:8000 .../server.php` (only **1** worker process)
- **PHP Runtime (`php:8.2-cli` with `pcntl` installed):**
  - `max_execution_time=0`
  - `memory_limit=128M`
  - `PHP_CLI_SERVER_WORKERS=` (unset)
- **Host Disk & Memory:** `/System/Volumes/Data` `75%` used (`51 GiB` available); healthy free/purgeable RAM.

### B. MySQL Process List, Connections, Locks & Queues
- `SHOW FULL PROCESSLIST`: Only `event_scheduler` (Daemon) and the diagnostic `SHOW FULL PROCESSLIST` query — **0** locked or long-running queries.
- `Threads_connected = 1` out of `max_connections = 151` (no connection exhaustion).
- `innodb_lock_wait_timeout = 50`, `slow_query_log = OFF`.
- Queue & row counts in `digital_inventory_pos`: `jobs = 0`, `failed_jobs = 0`, `subscriptions = 114`, `users = 583`.

### C. Laravel Logs (`storage/logs/laravel.log`)
- Latest entries are from `testing.ERROR` (SQLite unit/feature test runs) and `local.ERROR` (`getaddrinfo for mysql failed` when `artisan` was run on the macOS host instead of inside the `digital_inventory_pos_app` container). No local runtime deadlock or infinite-loop exceptions from `php artisan serve`.

### D. Reproduction & Timing
1. **Single Requests (`http://127.0.0.1:8000`):**
   - `GET /login` → `HTTP 200` in `0.0457s`
   - `GET /js/app.js` → `HTTP 200` in `0.0531s`
   - `POST /api/login` (`admin@stockmate.com`) → `HTTP 200`
   - `GET /api/config` → `HTTP 200` in `0.0256s`
   - `GET /api/stores` & `GET /api/today-sales-purchases-count` (`admin@stockmate.com`) → `HTTP 403` in `0.014s–0.015s` (expected: `admin@stockmate.com` subscription `#1` expired on `2026-11-29 23:59:59`, handled cleanly without reload loops by [axiosInterceptor.js](file:///Users/macminim4/Projects/Stock_Mate/resources/pos/src/config/axiosInterceptor.js)).
2. **Concurrent Request Test (6 simultaneous `GET /api/config` requests):**
   - `req1`: `0.0219s`
   - `req2`: `0.0405s`
   - `req3`: `0.0595s`
   - `req4`: `0.0800s`
   - `req6`: `0.0995s`
   - `req5`: `0.1192s`
   - **Finding:** Every concurrent request is strictly serialized in ~20ms increments because only 1 `php -S` worker exists.
3. **Subscription Query Benchmarks (`SubscriptionRepository::searchAdminSubscriptions` on `digital_inventory_pos`):**
   - `all` (114 rows + `status_counts` + `plans`): `12.71ms`
   - `search_name` (`FreshMart`): `3.68ms`
   - `search_email` (`owner@freshmart.demo`): `2.82ms`
   - `status_expired`: `1.69ms`
   - `status_active`: `1.65ms`
   - `combined` (`ACTIVE` + `payment_type=1` + `min_amount=10` + `billing_type=paid`): `0.71ms`
   - `page2`: `1.58ms`

---

## 3. Comparison to Previous Hostinger Issue
This is **different** from Hostinger:
- Hostinger's issue involved shared-hosting PHP-FPM / `proc_open` restrictions.
- Locally, the container uses `php:8.2-cli` with `pcntl` enabled, and the hang/serialization is caused by running `php artisan serve` without `PHP_CLI_SERVER_WORKERS` (1 single worker process).

---

## 4. Recommended Minimal Fix
1. In [docker-compose.local.yml](file:///Users/macminim4/Projects/Stock_Mate/docker-compose.local.yml), add `environment: PHP_CLI_SERVER_WORKERS: 4` (or `8`) to the `app` service so `php artisan serve` forks multiple concurrent workers using the already-installed `pcntl` extension.
2. Optionally set `max_execution_time=60` in the local `app` container PHP command/ini so a stuck request cannot hold a worker indefinitely (`max_execution_time=0` is currently set).

*(No files or containers were modified during this diagnostic. Awaiting your approval before applying the fix.)*
