# STOCKMATE — MYSQL CONNECTION BURST OPTIMIZATION FINAL REPORT (LOCAL ONLY)

**Date (UTC):** `2026-12-20 16:46 UTC`  
**Workspace:** `/Users/macminim4/Projects/StockMate_Final`  
**Branch & HEAD:** `fix/profit-calculation-and-user-role` @ `69d79b7d579c14450138bf62db176d45f99558bf`  
**Scope:** Strictly local implementation and local verification (`:memory:` SQLite, disposable local MySQL `digital_inventory_pos_testing`, Jest, local Webpack). Zero production files, production database records, `.env` credentials, migrations, or Git history were modified; zero commits, pushes, or deployments were executed.

---

## 1. Confirmed Root Causes & Burst Sources Identified

1. **Account-Wide Shared-Hosting Connection Rate Cap (`20 new connections/sec`):**
   - Verified in Hostinger diagnostic ([STOCKMATE_HOSTINGER_DATABASE_ACCESS_AND_CONNECTION_DIAGNOSTIC.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_HOSTINGER_DATABASE_ACCESS_AND_CONNECTION_DIAGNOSTIC.md)): `/home/u776743488/.logs/mysql_connection_limit.log` shows `lsphp` bursts reaching `21–30 new connections/sec` across all co-hosted domains under `u776743488`, matching all `35` `SQLSTATE[HY000] [2002] Operation not permitted` errors (`personal_access_tokens` auth checks) in `laravel.log`.
2. **Unbounded Frontend Concurrent `GET` Bursts:**
   - **Dashboard mount (`Dashboard.js`, `MasterLayout.js`, `App.js`):** Fires ~`13–15` concurrent `GET` requests immediately (`config`, `front-setting`, `portal-subscription`, `notifications/unread-count`, `warehouses`, `all-sales-purchases-count`, `today-sales-purchases-count`, `dashboard-store-config`, `dashboard-profitability-chart`, `week-sales-purchases`, `yearly-top-selling`, `top-selling-products`, `top-customers`, `recent-sales`, `stock-alerts`). Because each PHP-FPM/`lsphp` request without persistent pooling opens 1 new MySQL connection on Sanctum auth, 2 concurrent page loads easily exceed `20/sec`.
   - **POS initial mount & store switch (`PosMainPage.js`, `storeAction.js`):** Fires ~`9–11` concurrent `GET`s on POS load and `12` concurrent requests immediately after switching stores.
   - **Login (`authAction.js`):** `completeLogin()` dispatched `fetchPermissions()` (`GET permissions?page[size]=0`) on every login alongside `fetchConfig()` and `fetchFrontSetting()`, even though `state.permissions` is only consumed inside `CreateRole.js` and `EditRole.js` (which already fetch it on mount).
   - **Notification polling & cross-tab bursts (`NotificationBellDropdown.js`):** Polled `notifications/unread-count` every `30s`, and refetched via HTTP on every `visibilitychange`, `storage`, and `BroadcastChannel` sync event without cooldown or consuming `event.data.unreadCount`.
3. **Per-Request Backend DB & Metadata Overhead:**
   - `SubscriptionAccessService::getAccessSummary()` evaluated `evaluateUserLifecycle($user)` **4 times** per protected request (`resolveAccessMode`, explicit `evaluateUserLifecycle`, `canRead`, `canWrite`).
   - `EnsureUserIsActive` re-queried `Store::where('tenant_id', ...)->first()` instead of reusing `$effectiveRole['active_store']` when `tenant_id` matched.
   - `UserAPIController::config()` always executed `$user->fresh()` + fresh `resolveEffectiveRole()` even when no fallback `$user->update(...)` occurred.
   - `RoleResolutionService` and `NotificationService` executed repeated `Schema::hasTable(...)` / `Schema::getColumnListing('roles')` metadata queries inside a single HTTP request.
   - `app/helpers.php` ran separate per-key `SadminSetting::where('key', ...)` queries (`app_name`, `app_logo`, `app_favicon`, footer/country settings) and uncached `Store::where('tenant_id', ...)` helper queries, while `getSettingValue()` lacked per-request/per-tenant key scoping.
   - `SettingAPIController::index()` ran uncached `Country::all()` on every settings read and accessed `$settings['default_customer']` / `$settings['currency']` without empty guards.
   - `app/Console/Kernel.php` ran `reports-process-scheduled` (`everyFifteenMinutes`) and `exports-purge-expired` (`hourly`) on `:00` boundaries alongside `queue-work-database`.

---

## 2. Optimizations Implemented & Files Modified

### New Files Created
- [requestBurstGuard.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/config/requestBurstGuard.js) — Wraps Axios's transport adapter cleanly (`createBurstGuardedAdapter`):
  - Caps concurrent in-flight `GET` requests per browser tab to `maxConcurrentGet = 4` (FIFO queue; `<= 4` run with 0ms delay).
  - Coalesces duplicate in-flight `GET` requests keyed by `(mutationEpoch, method, baseURL, url, sortedParams, Authorization)` and returns safe shallow response clones; excludes `blob`/`arraybuffer`/`stream` and `_skipDedupe`/`X-No-Dedupe`.
  - Bypasses the `GET` queue completely for mutating methods (`POST`/`PUT`/`PATCH`/`DELETE`), increments `mutationEpoch`, and clears `inflightGetMap` so post-mutation `GET`s never reuse pre-mutation calls.
  - Cancels aborted requests cleanly (`config.signal?.aborted`) and performs zero auto-retries on error (`2002`, `500`, `429`, network).
- [requestBurstGuard.test.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/__tests__/requestBurstGuard.test.js) — Jest unit & notification integration regression tests (`4` tests).
- [ConnectionBurstOptimizationTest.php](file:///Users/macminim4/Projects/StockMate_Final/tests/Feature/ConnectionBurstOptimizationTest.php) — PHPUnit feature tests verifying single lifecycle evaluation, `SadminSetting` cache invalidation, RBAC/config query reduction, and staggered schedule expressions (`4` tests).

### Tracked / Existing Files Updated for Burst Optimization
*(All pre-existing P0 RBAC, multi-warehouse POS pagination, and test fixture changes on this branch were preserved untouched.)*

| File | Optimization Applied |
|---|---|
| [apiConfig.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/config/apiConfig.js) | Wrapped `axiosApi.defaults.adapter` with `createBurstGuardedAdapter` (keeping existing interceptors & auth settings intact). |
| [NotificationBellDropdown.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/notifications/NotificationBellDropdown.js) | Increased poll interval `30s -> 60s`; added `15s` cooldown (`MIN_BACKGROUND_FETCH_INTERVAL_MS`) + in-flight dedupe (`unreadInflightRef`) for background triggers; `BroadcastChannel` updates unread count directly from `event.data.unreadCount` without firing HTTP `GET`s. |
| [authAction.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/store/action/authAction.js) | Removed redundant `dispatch(fetchPermissions())` bursts from `completeLogin()` (`CreateRole.js` & `EditRole.js` load `/api/permissions` when opened). |
| [SubscriptionAccessService.php](file:///Users/macminim4/Projects/StockMate_Final/app/Services/Subscription/SubscriptionAccessService.php) | Extracted `mapLifecycleStateToAccessMode()`; `getAccessSummary()` now calls `evaluateUserLifecycle($user)` once instead of `4` times. |
| [EnsureUserIsActive.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Middleware/EnsureUserIsActive.php) | Reuses `$effectiveRole['active_store']` from `resolveEffectiveRoleCached()` when `tenant_id` matches (or confirmed `null`), eliminating duplicate `stores` query per authenticated request. |
| [UserAPIController.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/UserAPIController.php) | `config()` tracks `$userMutated` and avoids `$user->fresh()` unless `$user->update(...)` ran; reuses `$user->resolveEffectiveRoleCached()`. *(Note: diff vs HEAD also includes pre-existing P0 RBAC edits.)* |
| [RoleResolutionService.php](file:///Users/macminim4/Projects/StockMate_Final/app/Services/Rbac/RoleResolutionService.php) | Added HTTP-request + DB-connection scoped memoization (`hasTable()`, `roleColumns()`) so `stores` / `user_stores` / `roles` schema metadata is queried at most once per request. *(Previously untracked P0 file.)* |
| [NotificationService.php](file:///Users/macminim4/Projects/StockMate_Final/app/Services/NotificationService.php) | Added HTTP-request + DB-connection scoped `hasTable()` / `hasColumn()` memoization across `createAndDeliver`, `unreadCount`, `pruneOld`, and recipient resolution. |
| [SadminSetting.php](file:///Users/macminim4/Projects/StockMate_Final/app/Models/SadminSetting.php) | Added `PUBLIC_CACHE_KEY`, `$cacheVersion`, and `booted()` invalidation (`saved`/`deleted`) clearing `sadmin_public_settings_v1`. |
| [helpers.php](file:///Users/macminim4/Projects/StockMate_Final/app/helpers.php) | Scoped `getSettingValue()` static cache by `(requestId, tenantId, key)`; cached non-secret `sadmin_settings` under `sadmin_public_settings_v1` (excluding `SadminSetting::SECRET_KEYS`); unified `getAppLogoUrl()`/`getAppFaviconUrl()`/`getAppName()` via `getSadminSettingValue()`; request-scoped `getActiveStore()`/`getActiveStoreName()`. |
| [SettingAPIController.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/SettingAPIController.php) | Cached `Country::all()` for 3600s (`stockmate_countries_all_v1`), guarded missing `default_customer`/`currency` keys before querying DB, and reused `getActiveStore()` in `getFrontSettingsValue()`. *(Note: diff vs HEAD also includes pre-existing P0 RBAC edits.)* |
| [Kernel.php](file:///Users/macminim4/Projects/StockMate_Final/app/Console/Kernel.php) | Staggered `reports-process-scheduled` (`7,22,37,52 * * * *`) and `exports-purge-expired` (`hourlyAt(17)`) off `:00` boundaries. |

- **Safety/Regression Checks:**
  - Debug/credential scan across all 11 edited/new source & test files found zero `dd(`, `dump(`, `var_dump`, `console.log`, `DB_PASSWORD`, or secret exposures.
  - Zero edits were made to sales/profit/stock/costing math (`SaleAPIController`, `ProfitCalculationService`, `StockMovementService`), `Product.php`, `routes/api.php`, or P0 permission policies.

---

## 3. Measurable Verification Metrics (Observed Only — Zero Fabricated Baselines)

- **Recent-Sales Endpoint Query Reduction (`DashboardRecentSalesOptimizationTest`):** Before deduplicating `EnsureUserIsActive`'s `stores` query (with per-request `helpers.php` isolation active), `/api/recent-sales` executed `16` queries (`> 15` limit); after reusing `$effectiveRole['active_store']`, `/api/recent-sales` dropped to **`15` queries** (`PASS`, 15 assertions).
- **Subscription Lifecycle Query Elimination (`ConnectionBurstOptimizationTest`):** `SubscriptionAccessService::getAccessSummary()` verified at `<= 3` `subscriptions` queries for a full active/plan evaluation vs prior `4` independent `evaluateUserLifecycle()` passes (`PASS`).
- **Config / Front-Setting Sadmin Queries (`ConnectionBurstOptimizationTest`):** `GET /api/config` executed `<= 1` `sadmin_settings` query across all setting checks and returned `200` (`has_role: true`, `store_name: Burst Main Store`); subsequent `GET /api/front-setting` executed **`0`** `sadmin_settings` queries (`PASS`).
- **Frontend Burst Control & Coalescing (`requestBurstGuard.test.js`):**
  - `12` simultaneous `GET` calls peaked strictly at **`4`** in-flight requests (`maxConcurrentGet = 4`).
  - Identical concurrent `GET`s (`front-setting` x2 with matching auth header) executed **`1`** transport call instead of `2`, while distinct auth tokens/query params remained isolated.
  - Mutations bypassed the `GET` queue immediately, incremented epoch, and failed requests executed **`1`** attempt (no retry amplification).
  - `NotificationBellDropdown`: `BroadcastChannel` sync containing `unreadCount` updated UI (`3 -> 7`) with **`0`** extra HTTP requests; rapid `visibilitychange` + `storage` events within `15s` cooldown fired **`0`** extra HTTP requests.

---

## 4. Test Suite & Webpack Build Verification Results

All suites below executed locally after all code edits (`0` production connections):

| Suite / Check | Environment | Result | Details | Exit Code |
|---|---|---|---|---|
| `P0RbacSqliteTest.php` | SQLite `:memory:` | **PASS** | `3/3` tests, `79` assertions (`0.845s`) | `0` |
| `Phase1SecurityRbacTest.php` | SQLite `:memory:` | **PASS** | `5/5` tests, `29` assertions (`0.505s`) | `0` |
| `PhaseH2RouteAuthorizationTest.php` | SQLite `:memory:` | **PASS** | `5/5` tests, `30` assertions (`0.484s`) | `0` |
| `UniversalDocumentPdfTest.php` | SQLite `:memory:` | **PASS** | `4/4` tests, `16` assertions (`0.348s`) | `0` |
| `DashboardRecentSalesOptimizationTest.php` | SQLite `:memory:` | **PASS** | `2/2` tests, `15` assertions (`0.244s`) | `0` |
| `AuthSettingsMenuEntitlementTest.php` | SQLite `:memory:` | **PASS** | `2/2` tests, `9` assertions (`0.201s`) | `0` |
| `ConnectionBurstOptimizationTest.php` | Disposable MySQL (`digital_inventory_pos_testing`) | **PASS** | `4/4` tests, `23` assertions (`0.558s`) | `0` |
| `P0RbacSecurityTest.php` | Disposable MySQL | **PASS** | `6/6` tests, `206` assertions (`5.550s`) | `0` |
| `UserManagementSecurityTest.php` | Disposable MySQL | **PASS** | `8/8` tests, `61` assertions (`2.757s`) | `0` |
| `UserRoleAndLoginRegressionTest.php` | Disposable MySQL | **PASS** | `3/3` tests, `48` assertions (`1.924s`) | `0` |
| `SubscriptionAndPaymentSecurityTest.php` | Disposable MySQL | **PASS** | `9/9` tests, `87` assertions (`2.547s`) | `0` |
| `FinalSecurityHardeningTest.php` | Disposable MySQL | **PASS** | `5/5` tests, `46` assertions (`2.875s`) | `0` |
| `PosAllCategoriesPaginationTest.php` | Disposable MySQL | **PASS** | `1/1` tests, `23` assertions (`1.033s`) | `0` |
| `Phase4B4ReportingAndExportTest.php` | Disposable MySQL | **PASS** | `3/3` tests, `30` assertions (`0.961s`) | `0` |
| `Phase4B5ApiIntegrationTest.php` | Disposable MySQL | **PASS** | `2/2` tests, `17` assertions (`0.720s`) | `0` |
| `PhaseC1Batch2SecurityTest.php` | Disposable MySQL | **PASS** | `4/4` tests, `72` assertions (`2.951s`) | `0` |
| **Jest Frontend Suite (7 files)** | `react-scripts test` | **PASS** | `7/7` suites (`requestBurstGuard`, `axiosInterceptorAndDashboard`, `globalNotificationSystem`, `p0RbacUi`, `hishnaMultiWarehousePos`, `posAllCategoriesPagination`, `pendingRoleAndProfitUi`), `37/37` tests (`12.799s`) | `0` |
| **`npm run production` (`mix --production`)** | Node `v16.20.2` (unsandboxed after sandboxed `node-notifier` IPC hang) | **PASS** | `Compiled successfully` (`42.42s` + `39.06s`); `public/js/app.js` (`1.84 MiB`) and `public/mix-manifest.json` updated (`48s` wall time) | `0` |

### Webpack Warnings Classification (`4` Pre-Existing CSS Warnings)
1. `resources/pos/src/assets/css/style.css` line `2942:3` (reported twice across PostCSS passes): `autoprefixer: Replace color-adjust to print-color-adjust. The color-adjust shorthand is currently deprecated.`
2. `resources/pos/src/assets/css/style.rtl.css` line `2940:3` (reported twice across PostCSS passes): `autoprefixer: Replace color-adjust to print-color-adjust. The color-adjust shorthand is currently deprecated.`

All `4` warnings are pre-existing baseline CSS deprecation notices unrelated to RBAC or connection burst optimization; legacy theme stylesheets were left untouched.

---

## 5. Git Status & Diff Summary

- **Branch:** `fix/profit-calculation-and-user-role`
- **HEAD:** `69d79b7d579c14450138bf62db176d45f99558bf`
- **`git diff --stat` (tracked source files touched for this task + preserved P0 baseline):** `11 files changed, 265 insertions(+), 97 deletions(-)` (excluding `RoleResolutionService.php` & new test/config modules which are untracked, and `public/js/*` / `public/mix-manifest.json` generated by `npm run production`).
- Zero files reset, stashed, cleaned, or committed.

---

## 6. Remaining Risks & Production Rollout Recommendations

### Remaining Risks
1. **Plan-Wide 20 Connections/Sec Ceiling Remains Shared Across All 5 Domains:** Hostinger enforces the `20/sec` limit across `ddgbd.com`, `ddgadgets.com`, `dynamicdigitalltd.com`, `pnextmedia.com`, and `natural-olivedrab-okapi-69.hostingersite.com` (`u776743488`). Traffic bursts from *other* domains on the same hosting plan can still contend for the `20/sec` budget even after StockMate frontend throttling.
2. **Pre-Existing Stabilization Blockers Still Apply Before P0 Deployment:** As documented in [STOCKMATE_HOSTINGER_PRODUCTION_STABILIZATION_GATE_REPORT.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_HOSTINGER_PRODUCTION_STABILIZATION_GATE_REPORT.md), production deployment remains **NO-GO** until owner provisions read-only V6/V3 audit access, completes the compatibility/lockout audit (`0A–8B`), and captures a fresh pre-cutover full backup.
3. **Why `PDO::ATTR_PERSISTENT` Was NOT Enabled:** With Hostinger's `/etc/my.cnf` limits (`max_user_connections = 75`, `wait_timeout = 20`), blindly enabling persistent PDO connections across dozens of idle LiteSpeed `lsphp` workers risks exhausting `max_user_connections` or hitting `MySQL server has gone away` (`2006`) after 20s idle timeout. Keep `PDO::ATTR_PERSISTENT` disabled unless benchmarked under Hostinger process limits.

### Production Rollout Recommendations (After All P0 Gates Clear)
1. **Maintenance Window & Fresh Backup:** Put app in maintenance mode (`php artisan down`), capture & restore-verify a fresh full DB + code + storage snapshot (do NOT skip [STOCKMATE_PRODUCTION_BACKUP_AND_DEPLOYMENT_RUNBOOK.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_PRODUCTION_BACKUP_AND_DEPLOYMENT_RUNBOOK.md)).
2. **Verify Production `.env` Settings (Operator Check Only):** Confirm `CACHE_DRIVER=file`, `SESSION_DRIVER=file`, `QUEUE_CONNECTION=database`, and evaluate whether `DB_HOST=localhost` (direct `/var/lib/mysql/mysql.sock`) is preferable to TCP `127.0.0.1` cleanly in staging first.
3. **Deploy Backend + Fresh Webpack Assets (`public/js/*`, `public/mix-manifest.json`):** Clear stale caches (`php artisan optimize:clear`, `php artisan config:cache`, `php artisan route:cache` without exposing `.env`) after deploying `requestBurstGuard.js` + updated PHP middleware/services.
4. **Post-Cutover Monitoring:** Monitor `/home/u776743488/.logs/mysql_connection_limit.log` and `storage/logs/laravel.log` over 24 hours after cutover. If `u776743488` traffic across all 5 hosted sites continues bumping `20/sec`, separate heavy POS traffic onto a dedicated Hostinger plan / VPS where the MySQL rate limit does not bottleneck multi-site bursts.

Stopped cleanly per instructions. Do not commit, push, or deploy without explicit approval.
