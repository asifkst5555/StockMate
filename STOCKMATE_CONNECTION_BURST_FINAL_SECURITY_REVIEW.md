# STOCKMATE — FINAL OPTIMIZATION SECURITY & REGRESSION REVIEW

**Date (UTC):** `2026-12-20 16:52 UTC`  
**Workspace:** `/Users/macminim4/Projects/StockMate_Final`  
**Branch & HEAD:** `fix/profit-calculation-and-user-role` @ `69d79b7d579c14450138bf62db176d45f99558bf`  
**Overall Local Optimization Security & Regression Verdict:** **PASS** *(Local Code & Verification Ready)*  
**Production Deployment Gate Status:** **NO-GO** *(External Pre-Deploy Audit & Fresh Backup Gates Pending)*

---

## Executive Findings Summary

During adversarial security and concurrency review of the connection-burst optimization diff, **4 implementation edge cases** were identified (**1 HIGH**, **2 MEDIUM**, **1 LOW/MEDIUM**), immediately fixed locally, covered by **5 new regression tests**, and re-verified across all SQLite (`6/6`), disposable MySQL (`10/10`), Jest (`7/7`), and Webpack production build (`exit code 0`) checks. Zero unresolved **BLOCKER**, **HIGH**, or **MEDIUM** code defects remain locally.

---

## Detailed Review Matrix

### 1. `requestBurstGuard.js` — Concurrency, Auth Isolation & Cancellation
| Check Area | Initial Finding | Severity | Remediation & Verification | Current Status |
|---|---|---|---|---|
| GET coalescing across auth changes | `resolveAuthHeader()` inspected only `config.headers.Authorization`; because `apiConfig.js` passes `isToken = true` (cookie/session auth) and `logoutAction`/`localQuickLogin` call raw `axios.post(...)`, `mutationEpoch` and header keys did not vary across cookie/token switches or 401 invalidation. | **HIGH** | Added `resolveDefaultAuthFingerprint()` (`Cookies.get('authToken')` + `localStorage.getItem(Tokens.ADMIN)`) and `bumpBurstGuardAuthEpoch()`, invoked on `401` ([axiosInterceptor.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/config/axiosInterceptor.js)) and inside `completeLogin` & `logoutAction` ([authAction.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/store/action/authAction.js)). Verified by `requestBurstGuard.test.js` Test #5. | **PASS** |
| AbortSignal / cancellation isolation | A request without `signal` could coalesce onto an in-flight GET whose caller held `AbortController` `signal`, risking unintended sibling cancellation on unmount. | **MEDIUM** | `canDedupeRequest()` now returns `false` whenever `config?.signal || config?.cancelToken` is present, and queued aborted GETs reject cleanly (`ERR_CANCELED`) while draining `waitQueue` without leaking `activeGetCount`. Verified by `requestBurstGuard.test.js` Test #6. | **PASS** |
| Mutation epoch invalidation | `POST`/`PUT`/`PATCH`/`DELETE` bump `mutationEpoch` and clear `inflightGetMap` synchronously before adapter dispatch. | **PASS** | Verified by `requestBurstGuard.test.js` Test #3. | **PASS** |
| Queue starvation / deadlock | `maxConcurrentGet = 4` FIFO queue drains on both resolve and reject (`finally`) and before returning on aborted tasks. | **PASS** | Verified across `12`-request burst in Test #1 and cancellation in Test #6. | **PASS** |
| Tenant / store switching | `POST change-store/{id}` executes immediately outside GET queue, awaits completion in `storeAction.js`, increments `mutationEpoch`, and resets `inflightGetMap` prior to reloading post-switch data. | **PASS** | Confirmed in [storeAction.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/store/action/storeAction.js) & `PosMainPage.js`. | **PASS** |
| Mutation bypass & retry policy | Mutating verbs bypass GET throttling completely and failed requests never auto-retry. | **PASS** | Verified in `requestBurstGuard.test.js` Test #3. | **PASS** |

### 2. Caching & Long-Running Worker Isolation
| Check Area | Initial Finding | Severity | Remediation & Verification | Current Status |
|---|---|---|---|---|
| Long-running CLI worker & Stancl tenancy isolation | In-process queue/cron workers (`app()->runningInConsole()`) where `Auth::check()` is `false` would have resolved `'cli:guest:...'` across consecutive tenant jobs in `getSettingValue()`, `getSadminSettingValue()`, and `getActiveStore()`. | **MEDIUM** | Bypassed process static caches whenever `app()->runningInConsole() && ! app()->runningUnitTests()`, and scoped web/test keys by Stancl `tenancy()->initialized ? tenant('id') : 'no-tenancy'`, `Auth::id()`, `user->tenant_id`, and `spl_object_id(request())`. Verified by `test_helpers_isolate_tenant_settings_and_active_store_across_switches`. | **PASS** |
| Cache invalidation after settings updates | `SadminSetting::booted()` increments `SadminSetting::$cacheVersion` and clears `Cache::forget(PUBLIC_CACHE_KEY)` on `saved`/`deleted`. | **PASS** | Verified by `test_sadmin_public_settings_cache_invalidates_immediately_on_model_save`. Direct `DB::table('sadmin_settings')` mutations outside Eloquent remain bound by the 300s TTL (**LOW** informational note). | **PASS** (*LOW note*) |
| Permissions / roles freshness | RBAC role & permission evaluation remains uncached across HTTP requests; `RoleResolutionService` and `NotificationService` memoize only table/column schema existence per `(request(), database.default)`. | **PASS** | Verified across `P0RbacSqliteTest`, `P0RbacSecurityTest`, and `UserManagementSecurityTest`. | **PASS** |
| Sensitive data exclusion | `getSadminSettingValue()` filters `whereNotIn('key', SadminSetting::SECRET_KEYS)` out of `sadmin_public_settings_v1` and keeps decrypt paths non-cached in shared file cache. | **PASS** | Verified by `test_sadmin_public_cache_strictly_excludes_payment_secret_keys`. | **PASS** |

### 3. Notification Polling & Cross-Tab Sync
| Check Area | Initial Finding | Severity | Remediation & Verification | Current Status |
|---|---|---|---|---|
| Duplicate cross-tab `storage` trigger | Tab 2 received `BroadcastChannel` `unreadCount` cleanly, then `storage` event fired immediately after `localStorage.setItem('stockmate_notif_sync', String(Date.now()))` and triggered an unnecessary HTTP GET. | **LOW** | Updated [notificationHelpers.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/notifications/notificationHelpers.js) to write `{ unreadCount, ts }` JSON and [NotificationBellDropdown.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/notifications/NotificationBellDropdown.js) `handleStorage` to apply valid numeric `unreadCount` directly (`0` extra HTTP calls). Verified by Test #7. | **PASS** |
| Polling, visibility cooldown & unmount cleanup | `60s` interval, `15s` background cooldown, in-flight promise lock (`unreadInflightRef`), and unmount cleanup (`isMountedRef.current = false`, interval/listeners/`BroadcastChannel.close()`). | **PASS** | Verified by `requestBurstGuard.test.js` Tests #4 & #7 and `globalNotificationSystem.test.js`. | **PASS** |

### 4. Backend Middleware, Subscription, RBAC, Financials & Cron
| Check Area | Finding | Severity | Verification Evidence | Status |
|---|---|---|---|---|
| Subscription access correctness | `SubscriptionAccessService::getAccessSummary()` evaluates `evaluateUserLifecycle($user)` once via `mapLifecycleStateToAccessMode()`, preserving all access modes (`FULL_ACCESS`, `GRACE_ACCESS`, `READ_ONLY`, `RESTRICTED`). | **PASS** | `ConnectionBurstOptimizationTest`, `SubscriptionAndPaymentSecurityTest` (`9/9`). | **PASS** |
| Middleware behavior (`EnsureUserIsActive`) | Reuses `$effectiveRole['active_store']` only when `resolvedStore === null` or `(string) $resolvedStore->tenant_id === (string) $user->tenant_id`, preserving owner suspension and disabled-store checks. | **PASS** | `FinalSecurityHardeningTest` (`5/5`), `UserManagementSecurityTest` (`8/8`), `DashboardRecentSalesOptimizationTest` (`2/2`, `15` queries). | **PASS** |
| Sales / stock / financial isolation | Zero edits to sales checkout, stock movements, costing layers, profit calculation, or multi-tenant criteria. | **PASS** | `Phase4B4` (`3/3`), `Phase4B5` (`2/2`), `PhaseC1Batch2` (`4/4`), `PosAllCategoriesPaginationTest` (`1/1`). | **PASS** |
| RBAC regression | All granular permissions, store-scoped role isolation, creator ceilings, and roleless denials remain intact. | **PASS** | `P0RbacSqliteTest` (`3/3`), `P0RbacSecurityTest` (`6/6`), `UserRoleAndLoginRegressionTest` (`3/3`), `Phase1SecurityRbacTest` (`5/5`), `PhaseH2RouteAuthorizationTest` (`5/5`), `p0RbacUi.test.js`. | **PASS** |
| Cron schedule & overlap | `queue-work-database` stays every minute; `reports-process-scheduled` (`7,22,37,52 * * * *`) and `exports-purge-expired` (`17 * * * *`) staggered off `:00` with `withoutOverlapping(10)`. | **PASS** | `ConnectionBurstOptimizationTest::test_console_schedule_staggers_heavy_jobs_away_from_top_of_minute_boundary`. *(Pre-existing baseline `Phase2StabilityAndStockReportTest` `assertCount(4)` mismatch untouched.)* | **PASS** |

---

## Re-Verification Summary (Executed After Final Security Fixes)

- **SQLite (`:memory:`):** `6 / 6` suites, `21 / 21` tests, `178` assertions (`exit code 0`):
  - `P0RbacSqliteTest` (`3/3`), `Phase1SecurityRbacTest` (`5/5`), `PhaseH2RouteAuthorizationTest` (`5/5`), `UniversalDocumentPdfTest` (`4/4`), `DashboardRecentSalesOptimizationTest` (`2/2`), `AuthSettingsMenuEntitlementTest` (`2/2`).
- **Disposable MySQL (`digital_inventory_pos_testing`, `127.0.0.1:3306`):** `10 / 10` suites, `47 / 47` tests, `628` assertions (`exit code 0`):
  - `ConnectionBurstOptimizationTest` (`6/6`, `38` assertions, `0.744s`), `P0RbacSecurityTest` (`6/6`), `UserManagementSecurityTest` (`8/8`), `UserRoleAndLoginRegressionTest` (`3/3`), `SubscriptionAndPaymentSecurityTest` (`9/9`), `FinalSecurityHardeningTest` (`5/5`), `PosAllCategoriesPaginationTest` (`1/1`), `Phase4B4ReportingAndExportTest` (`3/3`), `Phase4B5ApiIntegrationTest` (`2/2`), `PhaseC1Batch2SecurityTest` (`4/4`).
- **Frontend Jest (`react-scripts test`):** `7 / 7` suites, `40 / 40` tests (`9.924s`, `exit code 0`), including all `7` cases in [requestBurstGuard.test.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/__tests__/requestBurstGuard.test.js).
- **Production Webpack (`npm run production`):** `exit code 0` (`49s`, ran outside sandbox after sandboxed `node-notifier` IPC hang); compiled cleanly with the `4` pre-existing CSS `autoprefixer` deprecation warnings in `style.css:2942:3` and `style.rtl.css:2940:3`.

---

## External Production Gate Reminder

Local optimization changes pass security and regression review (**PASS** locally), while live production deployment remains **NO-GO** until owner provisions read-only V6/V3 audit access, completes the compatibility/lockout audit (`0A–8B`), and captures a fresh pre-cutover backup per [STOCKMATE_HOSTINGER_PRODUCTION_STABILIZATION_GATE_REPORT.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_HOSTINGER_PRODUCTION_STABILIZATION_GATE_REPORT.md).

Stopped cleanly and awaiting owner approval.
