# Phase 0.9 — Final Test Partition & Build Atomicity Audit

**Date:** 2026-12-25  
**Repository Root:** `/Users/macminim4/Projects/StockMate` (`main` @ `54fe961be8fef291388567d2129a595b4fdf7956`)  
**Mode:** Strictly Read-Only Audit (zero file/report edits, zero tests/builds/migrations executed, zero Git or DB mutations)

---

## 1. Executive Summary & Execution Readiness Verdict

**Verdict:** **`READY FOR CONTROLLED EXECUTION UPON USER APPROVAL`** *(provided `G-1`–`G-5` test partitioning and the isolated Mix build rule for Finding B are followed)*

This audit resolves both remaining pre-execution questions from Phase 0.8:
1. **Finding A (`156` vs `153` PHPUnit Discrepancy):** Verified that `tests/Unit/` (`18`) + `tests/Feature/` (`135`) contain **exactly `153` unique PHPUnit test files**. The `156` figure in Phase 0.8 resulted from adding `P-E` (`3` non-PHPUnit concurrency/CLI scheduler execution procedures) onto `75 + 16 + 35 + 27 = 153`. Static inspection of the `16` `P-B` files also uncovered **`2` indirect DB/HTTP tests** (`SystemBackupRestoreLockMutualExclusionTest`, `DemoStoreAdminQuickLoginTest`), **`1` stale scaffold test** (`Feature/ExampleTest`), and **`1` hybrid MySQL-invariant test** (`SystemRestoreMediaPromotionTest` inside `P-A`), yielding **5 clean mutually exclusive groups (`G-1`–`G-5`) summing to `153`**.
2. **Finding B (Mix Build & Commit Atomicity):** Verified that [webpack.mix.js](file:///Users/macminim4/Projects/StockMate/webpack.mix.js#L37) compiles directly from `resources/pos/src/index.js` on disk. Running `npm run production` in the current dirty working tree **would leak `WS-3` (`RecurringExpenses`, `ExpensesSecondaryNav`, `routes.js`, `asideConfig.js`) into Commit 1's compiled JS chunks**. Therefore, if splitting Commit 1 (`WS-1/2/4/5/6/7`) from Commit 2 (`WS-3`), an **isolated temporary `git worktree` build** for Commit 1 is **REQUIRED** (unless Commits 1 and 2 are combined into a single unified pre-P0 code preservation commit).

---

## 2. Finding A — Complete PHPUnit Inventory & Count Reconciliation (`153` Unique Files)

### 2.1 Reconciliation Arithmetic
- **[VERIFIED FACT]** `phpunit.xml` discovers `tests/Unit/*Test.php` (`18` files) and `tests/Feature/**/*Test.php` (`135` files) = **`153` unique PHPUnit suites**.
- **[VERIFIED FACT]** Non-PHPUnit PHP files under `tests/` (`6` files, excluded by `phpunit.xml` suffix `Test.php` / directory scope): `tests/CreatesApplication.php`, `tests/TestCase.php`, `tests/TestDatabaseGuard.php`, `tests/Support/ShadowAttestationValidator.php`, `tests/Support/ShadowPathSecurity.php`, `tests/concurrency_batch4a_test.php`.
- **[VERIFIED FACT]** Why Phase 0.8 summed to `156`: `P-A (75) + P-B (16) + P-C (35) + P-D (27) = 153` unique PHPUnit files; `P-E (3)` represents **non-PHPUnit runtime procedures** (Cash Drawer MySQL concurrency, proposed Lifecycle InnoDB concurrency, and Recurring Expenses CLI scheduler + `queue:work`).

### 2.2 Overlap & Indirect Database Access Findings
1. **Destructive Schema + `DatabaseTransactions` Overlap (`5` Files):**
   - `Phase7ManualSecurityVerificationTest`, `Phase7TrialManagementTest`, `Phase7_1TrialSettingsTest`: Wrap schema creation in `if (DB::connection()->getDriverName() === 'sqlite')` (or `Schema::hasTable`) + use `DatabaseTransactions` (safe on SQLite `:memory:` and MySQL, though intended for `:memory:` self-contained runs).
   - `ProductCategoryManagementTest`: Runs `createSqliteSchema()` (drops 24 tables) ONLY inside `if (DB::getDriverName() === 'sqlite' && !Schema::hasTable('tenants'))` + `DatabaseTransactions` (safe on both).
   - `SystemRestoreMediaPromotionTest`: Uses `DatabaseTransactions` + `if (!Schema::hasTable(...))` (no `dropAllTables`), **and asserts hardcoded `stock_movements.id = 3234` SHA-256 invariant from `digital_inventory_pos`** -> **Requires MySQL `digital_inventory_pos_test` (`G-3`), NOT empty SQLite `:memory:`**.
2. **Indirect DB/HTTP Access Missed in Phase 0.8 `P-B` (`2` Files):**
   - `tests/Feature/SystemBackupRestoreLockMutualExclusionTest.php`: Calls `Role::firstOrCreate()` and `User::firstOrCreate()` in `setUp()` without `Schema::create()` or `DatabaseTransactions` -> **Reclassified to `G-4` (MySQL DB-backed)**.
   - `tests/Feature/DemoStoreAdminQuickLoginTest.php`: Calls `GET /api/front-cms`, `POST /demo-quick-login` (`admin@stockmate.com`), `GET /api/front-setting` -> **Reclassified to `G-4` (requires populated MySQL `digital_inventory_pos_test`)**.
3. **Unconditional `Schema::dropAllTables()` / `Schema::dropIfExists()` Hazard (`43` Files):**
   - `43` files in `G-1` (including `RecurringExpensesFeatureTest`, `SettingsAdminRbacTest`, `LifecycleRbacAuditAndApprovalTest`, `TransactionReversalEngineTest`, `MasterLifecycleSafetyTest`) call `Schema::dropAllTables()` **without** checking `DB::getDriverName() === 'sqlite'`. Running any of them against MySQL `digital_inventory_pos_test` wipes all cloned tables.
4. **Tests Requiring Manual Review (`1` File):**
   - `tests/Feature/ExampleTest.php`: Asserts `$this->get('/')->assertStatus(200)`, whereas [routes/web.php:22](file:///Users/macminim4/Projects/StockMate/routes/web.php#L22) returns `302` redirect to `/login`.

### 2.3 Mutually Exclusive Partition Summary (`74 + 13 + 36 + 29 + 1 = 153`)

| Group | Unique Count | Runtime Target | Destructive on Persistent DB? |
|---|---:|---|---|
| **`G-1`: SQLite Self-Schema Suites** | **74** | SQLite `:memory:` ONLY | **YES (`43` unconditional drops)** — strictly prohibited on MySQL |
| **`G-2`: Pure Unit / File / Config Suites** | **13** | SQLite `:memory:` (parallel-safe) | No (zero DB queries) |
| **`G-3`: MySQL `DatabaseTransactions` Suites** | **36** | MySQL `digital_inventory_pos_test` (serial) | No (auto-rolled-back) |
| **`G-4`: MySQL Manual-Cleanup / HTTP-Seeded Suites** | **29** | MySQL `digital_inventory_pos_test` (serial; re-clone after) | Writes test rows; must re-clone `digital_inventory_pos_test` after group |
| **`G-5`: Manual Review Required** | **1** | Excluded from automated pass gate until triaged | No (`GET /` expects `200` vs `302`) |
| **Total Unique PHPUnit Suites** | **`153`** | — | **Zero duplicate membership** |
| **`G-6`: Non-PHPUnit Concurrency & CLI Harnesses** | *(3 procedures)* | Disposable `digital_inventory_pos_test` (serial; fresh clone each) | Mutates test clone; re-clone after each harness |

### 2.4 Complete Unique File List by Group (`153` Files)

#### `G-1` — SQLite Self-Schema Suites (`74` files — Run on `:memory:` ONLY)
`tests/Feature/AuthSettingsMenuEntitlementTest.php`, `tests/Feature/CashDrawerFinalAuditRemediationTest.php`, `tests/Feature/CashDrawerPhaseAFoundationTest.php`, `tests/Feature/CashDrawerPhaseBRemediationTest.php`, `tests/Feature/CashDrawerReportingIntegrationTest.php`, `tests/Feature/CheckoutTransactionBarcodeIoTest.php`, `tests/Feature/DashboardPreferencesTest.php`, `tests/Feature/DashboardRecentSalesOptimizationTest.php`, `tests/Feature/ExpenseManagementDynamicFormTest.php`, `tests/Feature/FinalPreDeploymentQATest.php`, `tests/Feature/GlobalNotificationSystemTest.php`, `tests/Feature/HishnaStoresPiecesUnitTest.php`, `tests/Feature/HishnaWarehouseStockEditAndImportTest.php`, `tests/Feature/HishnaWarehouseStockScopeTest.php`, `tests/Feature/Lifecycle/LifecycleRbacAuditAndApprovalTest.php`, `tests/Feature/Lifecycle/MasterLifecycleSafetyTest.php`, `tests/Feature/Lifecycle/TransactionReversalEngineTest.php`, `tests/Feature/MediaLibraryImageProcessingIntegrationTest.php`, `tests/Feature/MultilingualAndVariationPackSizeTest.php`, `tests/Feature/NullTaxItemPersistenceTest.php`, `tests/Feature/P0RbacSqliteTest.php`, `tests/Feature/Phase1SecurityRbacTest.php`, `tests/Feature/Phase1WarehouseFoundationTest.php`, `tests/Feature/Phase2ModuleRegistryTest.php`, `tests/Feature/Phase2StabilityAndStockReportTest.php`, `tests/Feature/Phase2WarehouseApiTest.php`, `tests/Feature/Phase6SubscriptionSecurityHardeningTest.php`, `tests/Feature/Phase7ManualSecurityVerificationTest.php`, `tests/Feature/Phase7TrialManagementTest.php`, `tests/Feature/Phase7_1TrialSettingsTest.php`, `tests/Feature/Phase8UniversalReportExportTest.php`, `tests/Feature/PhaseH2RouteAuthorizationTest.php`, `tests/Feature/PosRedesignPhaseBBackendTest.php`, `tests/Feature/PredefinedRoleTemplatesRbacTest.php`, `tests/Feature/ProductCategoryManagementTest.php`, `tests/Feature/ProductDeleteAdminComparisonTest.php`, `tests/Feature/ProductImageAndSaveRegressionTest.php`, `tests/Feature/ProductionCrossStoreRoleRemediationTest.php`, `tests/Feature/PurchaseCatalogApiTest.php`, `tests/Feature/ReceiptVariationDisplayTest.php`, `tests/Feature/RecurringExpensesFeatureTest.php`, `tests/Feature/SaleDeleteSafetyTest.php`, `tests/Feature/SettingsAdminRbacTest.php`, `tests/Feature/SettingsStoreProfileSeparationTest.php`, `tests/Feature/SingleProductPackSizeTest.php`, `tests/Feature/SingleToVariableConversionTest.php`, `tests/Feature/SingleToVariableSafetyAuditTest.php`, `tests/Feature/SingleVariationOptionBValidationTest.php`, `tests/Feature/StorageReconciliationAndCliTest.php`, `tests/Feature/StoreBrandingHeaderVerificationTest.php`, `tests/Feature/StoreLogoUploadTest.php`, `tests/Feature/StorePosDisplayOrderTest.php`, `tests/Feature/StoreProfileManagementTest.php`, `tests/Feature/SubscriptionCustomerPortalTest.php`, `tests/Feature/SubscriptionLifecycleEnforcementTest.php`, `tests/Feature/SubscriptionPhase3PrivateOffersHttpTest.php`, `tests/Feature/SubscriptionQuotaEnforcementTest.php`, `tests/Feature/SubscriptionRemindersTest.php`, `tests/Feature/SuperAdminProvisioningAndAccessTest.php`, `tests/Feature/SystemRestoreRecoveryCliAndPreflightTest.php`, `tests/Feature/UniversalDocumentPdfTest.php`, `tests/Feature/UserPhoneNormalizationTest.php`, `tests/Feature/VariableProductLifecycleTest.php`, `tests/Feature/WarehouseDynamicFormFieldTest.php`, `tests/Feature/WarehouseInventoryValuationTest.php`, `tests/Unit/BackupRetentionPolicyTest.php`, `tests/Unit/BackupRetentionServiceDecouplingTest.php`, `tests/Unit/LockedCapacityPreflightTest.php`, `tests/Unit/MultiPricePhase1FoundationTest.php`, `tests/Unit/MultiPricePhase2ProductAndVariationTest.php`, `tests/Unit/MultiPricePhase3PosCheckoutTest.php`, `tests/Unit/StagingGarbageCollectionTest.php`, `tests/Unit/SubscriptionPhase2DomainServicesTest.php`, `tests/Unit/SubscriptionPhase3SuperAdminTest.php`.

#### `G-2` — Pure Unit / File / Config Suites (`13` files — Parallel-safe on `:memory:`)
`tests/Feature/DotenvEditorDisabledTest.php`, `tests/Feature/MediaStagingServiceTest.php`, `tests/Feature/PublicPathConfigurationTest.php`, `tests/Feature/RestoreWriterLockProcessIsolationTest.php`, `tests/Feature/SalePdfDownloadTest.php`, `tests/Unit/AttestationTokenLifecycleTest.php`, `tests/Unit/DatabaseIsolationGuardTest.php`, `tests/Unit/ExampleTest.php`, `tests/Unit/GetPageSizeHelperTest.php`, `tests/Unit/ImageProcessingServiceTest.php`, `tests/Unit/MediaPromotionRollbackTest.php`, `tests/Unit/ShadowPathSecurityTest.php`, `tests/Unit/SubscriptionPhase1DatabaseFoundationTest.php`.

#### `G-3` — MySQL `DatabaseTransactions` Suites (`36` files — Serial on `digital_inventory_pos_test`)
`tests/Feature/ConnectionBurstOptimizationTest.php`, `tests/Feature/DynamicFormFieldSystemTest.php`, `tests/Feature/FifoLifecycleAndCacheIntegrityTest.php`, `tests/Feature/FinalSecurityHardeningTest.php`, `tests/Feature/FreshMartPostQaRemediationTest.php`, `tests/Feature/GlobalEmailVerificationSettingTest.php`, `tests/Feature/MultiPricePhase1to3LiveMySqlTest.php`, `tests/Feature/P0RbacSecurityTest.php`, `tests/Feature/Phase4B1FoundationTest.php`, `tests/Feature/Phase4B2ImportersTest.php`, `tests/Feature/Phase4B3HistoricalMigrationTest.php`, `tests/Feature/Phase4B4ReportingAndExportTest.php`, `tests/Feature/Phase4B5ApiIntegrationTest.php`, `tests/Feature/Phase4Step2aCustomerSupplierRouteAuthTest.php`, `tests/Feature/PosAllCategoriesPaginationTest.php`, `tests/Feature/ProductDynamicFormFieldTest.php`, `tests/Feature/ProductImportQueuePhase1Test.php`, `tests/Feature/ProductImportQueuePhase2Test.php`, `tests/Feature/ProductImportQueuePhase3Test.php`, `tests/Feature/ProductViewAndQuickPriceTest.php`, `tests/Feature/ProfitCalculationRegressionTest.php`, `tests/Feature/ProfitabilityDashboardComprehensiveTest.php`, `tests/Feature/SadminSubscriptionSearchFilterTest.php`, `tests/Feature/SalesReportRegressionTest.php`, `tests/Feature/SecurityAndPosAuditTest.php`, `tests/Feature/StoreBackupAndRestoreTest.php`, `tests/Feature/StoreBackupSecurityHardeningTest.php`, `tests/Feature/StoreDashboardSystemTest.php`, `tests/Feature/StoreLimitManagementTest.php`, `tests/Feature/SupplierDynamicFormFieldTest.php`, `tests/Feature/SystemRestoreMediaPromotionTest.php`, `tests/Feature/SystemRestoreOperationalQuiescenceTest.php`, `tests/Feature/UnifiedBackupRestoreLockMutualExclusionTest.php`, `tests/Feature/UserManagementSecurityTest.php`, `tests/Feature/UserRoleAndLoginRegressionTest.php`, `tests/Unit/SubscriptionStatusResolverTest.php`.

#### `G-4` — MySQL Manual-Cleanup / HTTP-Seeded Suites (`29` files — Serial on `digital_inventory_pos_test`; re-clone after)
`tests/Feature/BarcodeWorkflowTest.php`, `tests/Feature/CrossTenantChildIdorTest.php`, `tests/Feature/CustomSearchFilterIsolationTest.php`, `tests/Feature/DemoStoreAdminQuickLoginTest.php`, `tests/Feature/FilesystemCapacityServiceTest.php`, `tests/Feature/P0SecurityRemediationTest.php`, `tests/Feature/PaymentGatewayHardeningTest.php`, `tests/Feature/PaymentRemediationA34Test.php`, `tests/Feature/PaymentRemediationA36Test.php`, `tests/Feature/PaymentRemediationA38Test.php`, `tests/Feature/Phase31PurchasingRemediationTest.php`, `tests/Feature/Phase33SupplierLedgerTest.php`, `tests/Feature/PhaseC1Batch1SecurityTest.php`, `tests/Feature/PhaseC1Batch2SecurityTest.php`, `tests/Feature/PhaseC1Batch3PricingTest.php`, `tests/Feature/PhaseC1Batch4CheckoutTest.php`, `tests/Feature/PhaseC2Batch2PurchasingIntegrityTest.php`, `tests/Feature/PhaseC2Batch3ReturnsIntegrityTest.php`, `tests/Feature/PhaseC2Batch4BackendIntegrityTest.php`, `tests/Feature/PhaseC2Batch5ABackendTest.php`, `tests/Feature/PhaseC2EmergencyBatch1Test.php`, `tests/Feature/ProfileImageUploadTest.php`, `tests/Feature/SubscriptionAndPaymentSecurityTest.php`, `tests/Feature/SystemBackupFeatureTest.php`, `tests/Feature/SystemBackupHardeningTest.php`, `tests/Feature/SystemBackupRestoreLockMutualExclusionTest.php`, `tests/Feature/SystemBackupSecurityTest.php`, `tests/Feature/SystemRestoreFoundationTest.php`, `tests/Feature/SystemRestoreTransactionalTest.php`.

#### `G-5` — Manual Review Required (`1` file)
`tests/Feature/ExampleTest.php`.

---

## 3. Finding B — Mix Build & Commit Atomicity Audit

### 3.1 Exact Intended Source Scopes
- **Commit 1 (`WS-1 + WS-2 [incl. CD-B-09 fix] + WS-4 + WS-5 + WS-6 + WS-7`):**
  - Excludes all `27` `WS-3` files (`Kernel.php`, `ExpenseAPIController.php`, `Expense.php`, `ExpenseRepository.php`, `Expenses.js`, `22` untracked `RecurringExpense*` / `2026_12_26_200001–200002` files).
  - Shared files (`routes/api.php`, `asideConfig.js`, `routes.js`) **omit `WS-3` hunks** (`recurring-expenses` routes/sidebar/lazy imports).
- **Commit 2 (`WS-3 Recurring Expenses`):**
  - Adds all `27` `WS-3` files + `WS-3` hunks in `routes/api.php`, `asideConfig.js`, and `routes.js`.

### 3.2 Necessity of an Isolated Build Environment / Temporary `git worktree`
- **[VERIFIED FACT]** [webpack.mix.js](file:///Users/macminim4/Projects/StockMate/webpack.mix.js#L37) compiles `resources/pos/src/index.js` -> `routes.js` -> lazy chunks (`expenses`, `reports`, `lifecycle-governance`, etc.).
- **[VERIFIED FACT]** Currently on disk, `resources/pos/src/routes.js`, `asideConfig.js`, and `Expenses.js` contain `WS-3` (`RecurringExpenses`, `RecurringExpenseHistory`, `ExpensesSecondaryNav`), which produces `public/js/chunks/expenses.873b8754.js`.
- **Conclusion:** If **Commit 1** and **Commit 2** are separated, building Mix in the current working tree **would bundle `WS-3` frontend code into Commit 1** while Commit 1's backend lacks `/api/recurring-expenses`. **A controlled isolated build (e.g., temporary `git worktree` containing only Commit 1's staged source files + `node_modules` symlink/copy) IS STRICTLY NECESSARY** to compile Commit 1's exact `app.js`, `mix-manifest.json`, and active chunks without polluting it with `WS-3` or destroying `WS-3` in the primary working tree.
  *(Alternative: Combine Commit 1 + Commit 2 source into a single verified pre-P0 baseline commit; then no intermediate `WS-3`-free Mix build is needed at all.)*

### 3.3 Asset & Manifest Matching + Preservation Procedure (`NOT EXECUTED`)
1. **Isolated Commit 1 Build (if splitting Commit 1 vs Commit 2):**
   - Stage Commit 1 source files only (explicit file list + `git add -p` for `routes/api.php`, `asideConfig.js`, `routes.js`), or check out Commit 1 into a temporary worktree (`NOT EXECUTED`), run `npm run production` inside that clean tree, and copy `public/js/app.js`, `public/mix-manifest.json`, and ONLY the chunk `.js` + `.LICENSE.txt` files referenced by that `mix-manifest.json` into Commit 1.
   - **Critical Preservation Rule:** Never run `git clean` or `rm -rf public/js/chunks/` in the main working tree; all `176` historical chunks remain untouched on disk and excluded from `git add`.
2. **Final Commit 2 Build (`WS-3` Added):**
   - Run `npm run production` after Commit 2 source changes are in place.
   - Verify programmatically that `public/js/app.js` and all `35` `/js/chunks/*.js` entries in `public/mix-manifest.json` (including the `21` active untracked chunks + `.LICENSE.txt` + `14` committed chunks) exist on disk and match Commit 2's hashes (e.g., `expenses.873b8754.js` or updated hash).
3. **Preventing Accidental Inclusion of Dirty Files:**
   - Never use `git add -A` or `git add .`. Stage strictly via an explicit manifest/allowlist script excluding `.phpunit.result.cache` and any chunk not listed in `public/mix-manifest.json`.

### 3.4 Verification of Intermediate (Post-Commit 1) and Final (Post-Commit 2) States (`NOT EXECUTED`)
- **Intermediate State Verification (After Commit 1, Before Commit 2):**
  - Confirm `grep -rn "recurring-expenses" public/js/app.js public/js/chunks/expenses.*.js` (on Commit 1's active chunk) returns `0` matches.
  - Confirm every `/js/chunks/*.js` key in Commit 1's `public/mix-manifest.json` exists on disk.
  - Confirm `G-1` (minus `RecurringExpensesFeatureTest`), `G-2`, `G-3`, `G-4`, and Jest (minus `recurringExpensesUi.test.js`) pass on Commit 1's state.
- **Final State Verification (After Commit 2):**
  - Confirm `public/mix-manifest.json` `/js/chunks/expenses.*.js` reflects the newly compiled `WS-3` chunk and exists on disk alongside `public/js/app.js`.
  - Confirm full `G-1` (`74/74`), `G-2` (`13/13`), `G-3` (`36/36`), `G-4` (`29/29`), `G-6` (`3/3` concurrency/scheduler harnesses), Jest (`104/104`), and populated Chrome QA (`V9`) pass cleanly.

---

## 4. Database Safety & Remaining Blockers

- **Database Safety:** Shared `digital_inventory_pos` is protected fail-closed by [TestDatabaseGuard.php](file:///Users/macminim4/Projects/StockMate/tests/TestDatabaseGuard.php); `G-1` (`43` unconditional `dropAllTables()` suites) must execute **strictly** on `:memory:` SQLite, while `G-3`, `G-4`, and `G-6` execute **strictly serially** on disposable `digital_inventory_pos_test` with `DB_DATABASE=digital_inventory_pos_test` verified before and after every run.
- **Remaining Blockers Before Execution:**
  1. Explicit user approval on Phase 0.8 Gates `1–5` (`CD-B-09` fix, `2026_12_26_100001` snapshot migration on `digital_inventory_pos_test` -> `digital_inventory_pos`, `V1`–`V9` execution, and choice between **2-step split via isolated worktree build** vs **combined pre-P0 code commit**).
  2. Triage of `G-5` (`tests/Feature/ExampleTest.php` legacy `200` vs `302` assertion).
  3. Creation/execution of `G-6` Lifecycle InnoDB parallel worker harness against `digital_inventory_pos_test`.

**Final Execution Readiness Verdict:** **Planning & audit complete (`Phase 0`–`Phase 0.9`). Ready to execute controlled verification (`Gates 1–4`) upon explicit user approval.**
