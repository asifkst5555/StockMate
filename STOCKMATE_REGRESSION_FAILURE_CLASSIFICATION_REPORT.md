# STOCKMATE — REGRESSION FAILURE CLASSIFICATION & REMEDIATION REPORT

**Project:** `/Users/macminim4/Projects/StockMate_Final`  
**Branch:** `fix/profit-calculation-and-user-role`  
**Baseline HEAD:** `69d79b7d579c14450138bf62db176d45f99558bf`

---

## 1. Classification Matrix (All Reported Non-Passing Cases Investigated Against `HEAD`)

Categories:
- **A:** Introduced by current RBAC changes
- **B:** Pre-existing baseline (`HEAD 69d79b7d`) failure
- **C:** Test fixture / environment issue
- **D:** Genuine unresolved product defect

| Suite & Failing Case | Primary Category | Root-Cause & `HEAD` Evidence | Action Taken | Post-Fix Result |
|---|---|---|---|---|
| **1. `MultiPricePhase1FoundationTest`** (`3` errors at lines `208, 261, 308`) & **`MultiPricePhase2ProductAndVariationTest`** (`2` errors at lines `127, 269`) | **A + C** *(Test Fixture Incompatible With P0 `Product::canViewProductCost()`)* | `git diff HEAD -- tests/Unit/MultiPricePhase1FoundationTest.php tests/Unit/MultiPricePhase2ProductAndVariationTest.php` was empty; P0 modified [Product.php](file:///Users/macminim4/Projects/StockMate_Final/app/Models/Product.php#L196-L219) to call `$user->resolveEffectiveRoleCached()` instead of `$user->hasRole()` / `$user->can()`. Legacy anonymous mock `mockUserWithAccess()` overrode only `hasRole()` & `can()` without `resolveEffectiveRoleCached()`, hitting absent `roles` table in SQLite `:memory:`. | Implemented `resolveEffectiveRoleCached()` inside `mockUserWithAccess()` in both unit test files matching `RoleResolutionService` output cleanly without modifying `Product.php` or relaxing cashier/unauth assertions. | **FIXED — `PASS`** (`8/8`, 68 assertions; `4/4`, 43 assertions) |
| **2. `Phase8UniversalReportExportTest`** (`1/3` error at line `205`: `test_full_dataset_sales_export_beyond_pagination_respects_tenant_isolation_and_grouping`) | **A + C** *(Test Fixture Assigned Direct Perm Without Role)* | `git diff HEAD -- tests/Feature/Phase8UniversalReportExportTest.php app/Services/Reporting/UniversalReportService.php` was empty. Legacy `makeUser()` attached `manage_reports` via `$user->givePermissionTo('manage_reports')` with no `Role`. Under P0 `User::hasPermissionTo()`, roleless users are intentionally denied (`AuthorizationException`). | Updated `makeUser()` in [Phase8UniversalReportExportTest.php](file:///Users/macminim4/Projects/StockMate_Final/tests/Feature/Phase8UniversalReportExportTest.php#L163-L176) to create & assign an active tenant-scoped `Role` carrying `$perms`, without weakening `User::hasPermissionTo()` or `UniversalReportService`. | **FIXED — `PASS`** (`3/3`, 38 assertions) |
| **3. `SubscriptionStatusResolverTest`** (`1/3` SQLite error: `no such table: currencies`) | **C** *(Environment: Requires Full MySQL Schema, Not Default SQLite `:memory:`)* | `git diff HEAD -- tests/Unit/SubscriptionStatusResolverTest.php` is empty. Uses `DatabaseTransactions` without SQLite schema builder; ran under disposable MySQL `digital_inventory_pos_testing` -> passed 100%. | No code change needed; documented MySQL test target requirement. | **VERIFIED ON MYSQL — `PASS`** (`3/3`, 12 assertions) |
| **4. `Phase2StabilityAndStockReportTest`** (`1/5` failure at line `514`: `test_console_schedule_uses_in_process_callbacks_for_shared_hosting`) | **B** *(Pre-Existing Baseline `HEAD` Mismatch)* | `git diff HEAD -- app/Console/Kernel.php tests/Feature/Phase2StabilityAndStockReportTest.php` is empty. `HEAD:app/Console/Kernel.php` schedules `6` `scheduleInProcess()` callbacks (`queue-work-database`, `queue-prune-failed`, `sanctum-prune-expired`, `subscriptions-send-reminders`, `reports-process-scheduled`, `exports-purge-expired`), while `HEAD` test asserts `assertCount(4, $events)`. Unrelated to RBAC. | Preserved untouched per strict preservation rules. | **PRE-EXISTING BASELINE (`4/5`, stock report & middleware `4/4` PASS)** |
| **5. `CrossTenantChildIdorTest`** (`1/5` error at line `192`: `ppa_tenant_po_fk` on `purchases` delete) | **B** *(Pre-Existing Baseline `HEAD` FK Restriction)* | `git diff HEAD -- tests/Feature/CrossTenantChildIdorTest.php` is empty. Commit `2026_12_19_000003_add_supplier_ledger_schema` (`HEAD` ancestor, line `134`) added composite FK `ppa_tenant_po_fk` (`ON DELETE RESTRICT`) without updating `tearDown()` in `CrossTenantChildIdorTest`. Cross-tenant IDOR assertions (`4/4`) all pass; unrelated to RBAC. | Preserved untouched. | **PRE-EXISTING BASELINE (`4/5`, 39 assertions)** |
| **6. `ShadowPathSecurityTest`** (`1` failure at line `63`: `/var` symlink on macOS) | **B + C** *(Pre-Existing `HEAD` + macOS `/var -> /private/var` Symlink)* | `git diff HEAD -- tests/Unit/ShadowPathSecurityTest.php` is empty. macOS resolves `/var` as a symlink before sandbox boundary check, returning `'Symlink detected in existing path component: /var'` instead of `'escapes sandbox root'`. Unrelated to RBAC. | Preserved untouched. | **PRE-EXISTING BASELINE / OS ENV** |
| **7. `SubscriptionPhase2DomainServicesTest`** (`1` failure at line `541`: `'Your account already has an active subscription.'` vs `'not eligible for a trial'`) | **B** *(Pre-Existing Baseline `HEAD` Message Mismatch)* | `git diff HEAD -- tests/Unit/SubscriptionPhase2DomainServicesTest.php` is empty. Domain exception message already differed from test assertion at `HEAD 69d79b7d`. Unrelated to RBAC. | Preserved untouched. | **PRE-EXISTING BASELINE** |
| **8. `ProfileImageUploadTest` (`1/4` at line `67`) & `ProductDynamicFormFieldTest` (`2/15` at lines `161, 294`)** | **B** *(Pre-Existing Baseline `HEAD` Defects)* | Previously verified in [STOCKMATE_RBAC_P0_BASELINE_FAILURE_RECONCILIATION.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_P0_BASELINE_FAILURE_RECONCILIATION.md): WebP ULID naming & `is_protected=false` existed at `HEAD` ancestor `afe1302`. | Preserved untouched. | **PRE-EXISTING BASELINE** |

---

## 2. Summary Verdict

- **Genuine P0 RBAC Product Regressions (`Category D`):** **`0`**
- **RBAC-Triggered Test Fixture Updates Fixed Cleanly (`MultiPricePhase1FoundationTest`, `MultiPricePhase2ProductAndVariationTest`, `Phase8UniversalReportExportTest`):** **`3 / 3` suites now `100% PASS`** without weakening security or assertions.
- **Re-Verified Core P0 Suites After Final Edits:** `P0RbacSqliteTest` (`3/3`, 79 assertions), `P0RbacSecurityTest` (`6/6`, 206 assertions on MySQL).
