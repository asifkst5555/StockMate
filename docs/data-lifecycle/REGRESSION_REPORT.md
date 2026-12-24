# Regression Report — Global Data Lifecycle & Transaction Correction Engine

## 1. Backend PHPUnit Regression Results

### A. SQLite In-Memory CI & Lifecycle Baseline (16 Suites)

Executed after all final edits (`php -d memory_limit=1G vendor/bin/phpunit --no-interaction <file>`):

| Suite | Tests | Assertions | Status |
| --- | --- | --- | --- |
| `tests/Feature/DotenvEditorDisabledTest.php` | 1 | 5 | PASS |
| `tests/Feature/PhaseH2RouteAuthorizationTest.php` | 5 | 30 | PASS |
| `tests/Feature/ProductCategoryManagementTest.php` | 3 | 24 | PASS |
| `tests/Feature/StoreLogoUploadTest.php` | 1 | 29 | PASS |
| `tests/Feature/StoreProfileManagementTest.php` | 3 | 25 | PASS |
| `tests/Feature/Phase1WarehouseFoundationTest.php` | 3 | 23 | PASS |
| `tests/Feature/Phase2WarehouseApiTest.php` | 1 | 11 | PASS |
| `tests/Feature/UniversalDocumentPdfTest.php` | 4 | 16 | PASS |
| `tests/Feature/Phase8UniversalReportExportTest.php` | 3 | 38 | PASS |
| `tests/Feature/PosRedesignPhaseBBackendTest.php` | 4 | 40 | PASS |
| `tests/Feature/ProductDeleteAdminComparisonTest.php` | 5 | 32 | PASS |
| `tests/Feature/PredefinedRoleTemplatesRbacTest.php` | 5 | 62 | PASS |
| `tests/Feature/SaleDeleteSafetyTest.php` | 1 | 15 | PASS |
| `tests/Feature/Lifecycle/MasterLifecycleSafetyTest.php` | 4 | 44 | PASS |
| `tests/Feature/Lifecycle/TransactionReversalEngineTest.php` | 4 | 38 | PASS |
| `tests/Feature/Lifecycle/LifecycleRbacAuditAndApprovalTest.php` | 6 | 50 | PASS |
| **SQLite CI Total (16 suites)** | **53** | **482** | **PASS** |

- **Unit Suite (`tests/Unit`, SQLite):** `143` tests, `615` assertions — `140` passed, `1` pre-existing error (`SubscriptionStatusResolverTest` missing `currencies` table), `2` pre-existing failures (`ShadowPathSecurityTest` macOS `/var -> /private/var` symlink message, `SubscriptionPhase2DomainServicesTest` eligibility message mismatch). Zero lines changed in those unit files relative to `main` (`e7dacd22`).
- **Full Unfiltered `vendor/bin/phpunit` under SQLite `:memory:`:** `1061` tests, `2812` assertions (`542` errors, `93` failures, `6` skipped) due to MySQL-dependent feature suites whose full migrations/tables are not provisioned in SQLite `:memory:` (plus `WarehouseInventoryValuationTest`, which drops/recreates a minimal SQLite schema without `roles.tenant_id`).

### B. MySQL 8.0 Suites (16 Suites)

- **Result:** **`118/118` tests (`1,020` assertions) passed across all `16` MySQL 8.0 feature suites (`16/16` suites passed `100%`)**.
- **Root Cause & Closure of `PhaseC2Batch4BackendIntegrityTest` (`test_26`, `test_30`, `test_38`):**
  - **Root cause (Classification: A + B — Test setup anti-pattern + intentional single-effective-role security policy):** `App\Models\User::hasPermissionTo()` and `App\Services\Rbac\RoleResolutionService::resolveEffectiveRole()` intentionally resolve permissions strictly from the user's single active store-compatible role and ignore direct `model_has_permissions` assignments on non-admin staff accounts. Legacy tests `test_26_server_authoritative_transfer_pricing`, `test_30_transfer_granular_rbac`, and `test_38_adjustment_granular_rbac` attached permissions via direct `$user->givePermissionTo(...)` instead of `$role->syncPermissions(...)`, causing `PermissionMiddleware` and `AppBaseController::authorizeModuleAction()` to return `403` as designed.
  - **Fix applied (`tests/Feature/PhaseC2Batch4BackendIntegrityTest.php`):** Updated `test_26`, `test_30`, and `test_38` to grant permissions through their store-scoped custom roles (`owner_user_id`, `store_id`, `is_active = 1`) via `syncPermissions(...)`, and added explicit negative assertions in `test_30` and `test_38` verifying that direct `model_has_permissions` grants still return `403` when absent from the active effective role. No production RBAC rules or `RoleTemplateRegistry` boundaries were loosened.

## 2. Intentional Legacy Test Contract & Isolation Updates

Legacy tests whose destructive `DELETE -> 200` expectations conflicted with the non-destructive void/reversal contract were updated to verify `DELETE -> 422` (`recommended_action: void|reverse`) followed by `/api/lifecycle/{entity}/{id}/void|reverse -> 200` and full stock/FIFO/ledger reconciliation:
- `tests/Feature/SaleDeleteSafetyTest.php`
- `tests/Feature/ProfitCalculationRegressionTest.php`
- `tests/Feature/FifoLifecycleAndCacheIntegrityTest.php`
- `tests/Feature/Phase33SupplierLedgerTest.php`
- `tests/Feature/CrossTenantChildIdorTest.php` (also updated `tearDown()` delete order for `stores_user_id_foreign RESTRICT` and `ppa_tenant_po_fk RESTRICT`)
- `tests/Feature/ProfitabilityDashboardComprehensiveTest.php`
- `tests/Feature/PhaseC2Batch3ReturnsIntegrityTest.php`
- `tests/Feature/PhaseC2Batch4BackendIntegrityTest.php` (transfer lifecycle tests `13`, `14`, `15`, `17`)
- `tests/Feature/PhaseC2Batch5ABackendTest.php`

MySQL 8.0 isolation fixes (using unique `tenants.store_id` values matching `tenants_email_unique`, existing `superadmin`/`admin` roles, `currency_id` checks on `plans`, and DB transaction rollbacks while keeping full SQLite compatibility):
- `tests/Feature/ProductDeleteAdminComparisonTest.php`
- `tests/Feature/PredefinedRoleTemplatesRbacTest.php`

## 3. Frontend Jest & Build Verification

- **Targeted Lifecycle, Sales, RBAC & Report Jest Suites (`--runInBand`, CSS `moduleNameMapper`):**
  - `resources/pos/src/__tests__/lifecycleActionModal.test.js` — PASS
  - `resources/pos/src/__tests__/salesDeleteConfirmation.test.js` — PASS
  - `resources/pos/src/__tests__/predefinedRoleTemplatesUi.test.js` — PASS
  - `resources/pos/src/__tests__/profitabilityDashboard.test.js` — PASS
  - `resources/pos/src/__tests__/saleReportCrashAndFlow.test.js` — PASS
  - Total: **5/5 suites, 21/21 tests PASSED**.
- **Full Jest Suite (`--roots resources/pos/src`, CSS `moduleNameMapper`):**
  - **86/92 suites passed, 434/445 tests passed**.
  - **6 pre-existing `main` suite failures (0 diff lines vs `e7dacd22`):**
    1. `storeSettingsLogoUpload.test.js` — missing `<Router>` context wrapper in test.
    2. `productActionAndQuickPriceUi.test.js` — missing mock intl message `globally.view.tooltip.label`.
    3. `salesStickyAction.test.js` — legacy static delete-modal text assertions after `DeleteSale` delegated to `InteractionProvider` in `d85d76d`.
    4. `hishnaProductEditWarehouseStock.test.js` — pre-existing warehouse dropdown text assertion from `25bd4b0`.
    5. `phase3ProductImageGallery.test.js` — `jest.mock()` factory scope restriction (`File` reference).
    6. `phase2AnalyticsDashboard.test.js` — ESM `echarts/core.js` import under CJS Jest transform.
- **Production Mix Build:** Compiled cleanly on Node v18 (`webpack compiled with 4 warnings`, 0 errors; `public/js/app.js` and `public/mix-manifest.json` unchanged/up-to-date). Default Node v26 hits legacy `laravel-mix`/`yargs` `ERR_REQUIRE_ESM`.

## 4. Release Hygiene & Known Limitations

- **Syntax & Secret Scans:** `php -l` passed across `app`, `routes`, `config`, `database`, and `tests`; `git diff --check` passed cleanly; source diff scan detected zero leaked secrets or credentials.
- **Known Environment Limitations & Remaining Baseline Failures:**
  - `npm run prod` and Jest require Node v18 (`~/.nvm/versions/node/v18.20.8`) rather than system Node v26.
  - Unfiltered `vendor/bin/phpunit` on SQLite fails on MySQL-dependent feature tests whose full migrations only run on MySQL 8.0; `tests/Unit` has `3` unchanged pre-existing SQLite/macOS failures (`SubscriptionStatusResolverTest`, `ShadowPathSecurityTest`, `SubscriptionPhase2DomainServicesTest`).
  - `6` untouched pre-existing legacy Jest suites (`storeSettingsLogoUpload.test.js`, `productActionAndQuickPriceUi.test.js`, `salesStickyAction.test.js`, `hishnaProductEditWarehouseStock.test.js`, `phase3ProductImageGallery.test.js`, `phase2AnalyticsDashboard.test.js`) fail identically to `main`.
  - All `16` MySQL 8.0 lifecycle, FIFO, ledger, RBAC, IDOR, returns, and transfer/adjustment feature suites now pass `100%` (`118/118` tests, `1,020` assertions).
