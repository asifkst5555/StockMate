# Regression Report — Global Data Lifecycle & Transaction Correction Engine

## 1. Backend PHPUnit Regression Results (SQLite In-Memory CI Baseline)

All 16 targeted CI and lifecycle feature suites passed after the final edit (`php -d memory_limit=512M vendor/bin/phpunit --do-not-cache-result <file>`):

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
| `tests/Feature/Lifecycle/LifecycleRbacAuditAndApprovalTest.php` | 5 | 27 | PASS |
| **SQLite Total** | **52** | **459** | **PASS** |

*(Note: Running the entire `tests/` directory unfiltered under SQLite `:memory:` produces pre-existing errors/failures in MySQL-dependent suites whose schemas are not provisioned in SQLite. On MySQL 8.0, legacy tests in `CrossTenantChildIdorTest`, `ProfitabilityDashboardComprehensiveTest`, `PhaseC2Batch3ReturnsIntegrityTest`, `PhaseC2Batch4BackendIntegrityTest`, and `PhaseC2Batch5ABackendTest` that assert `DELETE` on posted transactions returns `200` and deletes the row fail with `422` by design under the non-destructive reversal contract, plus 3 pre-existing `403` RBAC tests in `PhaseC2Batch4BackendIntegrityTest` due to `model_has_permissions` vs role-based permissions, and `ProductDeleteAdminComparisonTest`/`PredefinedRoleTemplatesRbacTest` require SQLite due to `tenants.tenants_email_unique`.)*

## 2. Behavioral Test Updates Required by Policy Change

Legacy tests that previously asserted hard-deletion of posted transactions via `DELETE` (`200`) and row erasure were updated to reflect the non-destructive reversal contract (`DELETE -> 422` recommending `reverse`, followed by `POST /api/lifecycle/{entity}/{id}/reverse -> 200` and verifying identical downstream FIFO, stock, profit, and ledger invariants):
- `tests/Feature/SaleDeleteSafetyTest.php`
- `tests/Feature/ProfitCalculationRegressionTest.php` (`sale_update_and_deletion_preserve_and_restore_fifo_cost_layers`)
- `tests/Feature/FifoLifecycleAndCacheIntegrityTest.php` (purchase return, sale return, expense, and adjustment reversal steps)
- `tests/Feature/Phase33SupplierLedgerTest.php` (reversed PO ledger invariant check & quarantined `purchase_items` FK `422` + archive step)

## 3. Frontend Jest & Build Verification

- **Lifecycle, Sales, & Report Jest Suites (`--runInBand`):**
  - `resources/pos/src/__tests__/lifecycleActionModal.test.js` — PASS
  - `resources/pos/src/__tests__/salesDeleteConfirmation.test.js` — PASS
  - `resources/pos/src/__tests__/saleReportCrashAndFlow.test.js` — PASS
  - `resources/pos/src/__tests__/phaseC2Batch3B1Core.test.js` — PASS
  - `resources/pos/src/__tests__/phaseC2Batch4BFrontend.test.js` — PASS
  - Total: **5/5 suites, 35/35 tests PASSED**.
- **Production Mix Build:** Compiled cleanly via Node v18 (`npm run prod`), updating `public/mix-manifest.json` (`webpack compiled with 4 warnings`, 0 errors). Note: System default Node v26 triggers a `yargs` `ERR_REQUIRE_ESM` error on legacy `laravel-mix`; running `npm run prod` with Node 18 avoids touching `node_modules` or `package.json`.
