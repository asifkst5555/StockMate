# Phase 0.8 — Execution Readiness Checklist & Corrected Preservation Specification

**Date:** 2026-12-25  
**Repository Root:** `/Users/macminim4/Projects/StockMate` (`main` @ `54fe961be8fef291388567d2129a595b4fdf7956`)  
**Scope:** Final corrected preservation plan & execution readiness checklist resolving Phase 0.7 Review findings `B-1` through `B-4` and ownership-count reconciliation.  
**Notice:** **ALL commands listed in this document are PROPOSED ONLY (`NOT EXECUTED`).**

---

## 1. Corrected Preservation Strategy (Option A — Atomic & Asset-Consistent)

1. **Resolve `B-1` (`HeaderAllButton.js`):** Keep [HeaderAllButton.js](file:///Users/macminim4/Projects/StockMate/resources/pos/src/frontend/components/header/HeaderAllButton.js) inside the same preservation unit (**Commit 1**) as **WS-5** (`navigationRedesignPhase1to3.test.js`) and **WS-2** (Cash Drawer).
   - *Why required:* `navigationRedesignPhase1to3.test.js` (`test 7`, lines `306–359`) explicitly renders `HeaderAllButton` to assert `Logout` (for `view_pos_screen`-only cashiers) vs `Close POS` with safe workspace redirect (`data-redirect="/user/sales"`), while `HeaderAllButton.js` simultaneously accepts Cash Drawer props (`drawerEnabled`, `cashInOutEnabled`, `hasOpenShift`, `canCashInOut`, `canManualOpenDrawer`, `onOpenCashInOut`, `onRequestManualOpenDrawer`).
   - *Required regression checks (`NOT EXECUTED`):* `navigationRedesignPhase1to3.test.js`, `cashDrawerPhaseB.test.js`, plus live Chrome POS header check for both cashier-only and multi-role users.
2. **Resolve `B-2` (Atomic Mix Assets):** Adopt **Option A**—never defer `public/js/app.js`, `public/mix-manifest.json`, and active chunks to a separate trailing commit:
   - **Commit 1** commits `WS-1 + WS-2 (incl. CD-B-09 fix) + WS-4 + WS-5 + WS-6 + WS-7` **together with** its freshly compiled `public/js/app.js`, `public/mix-manifest.json`, and the `21` active `.js` chunks (+ `21` `.LICENSE.txt` files).
   - **Commit 2** commits `WS-3 (Recurring Expenses)` **together with** its freshly compiled `public/js/app.js`, `public/mix-manifest.json`, and updated `expenses.*.js` chunk.
   - **Commit 3** commits documentation (`docs/qa/*`, `docs/data-lifecycle/*`, `docs/global-saas-audit/*`, `docs/architecture/phase-0-readiness/*`).
   - *Preservation Guarantee:* All `21` active chunks + `21` `.LICENSE.txt` files are committed cleanly; all `176` historical chunks and `.phpunit.result.cache` remain untouched and uncommitted.
3. **Resolve `B-3` (Strict Test Partition):** Never run any of the `75` `Schema::dropAllTables()` tests against MySQL `digital_inventory_pos_test`, and never run any of the `62` MySQL-dependent suites under SQLite `:memory:`.
4. **Resolve `B-4` (Rollback Safety):** Never restore a backup over shared `digital_inventory_pos`; validate `2026_12_26_100001` and mutating Chrome QA against disposable `digital_inventory_pos_test` first.

---

## 2. Final Reconciled Workstream Ownership Matrix (`97` Modified + `119` Untracked Non-Chunk)

| Unit / Workstream | Tracked Modified (`97` exact) | Untracked Non-Chunk (`119` incl. `11_` report) |
|---|---:|---:|
| **WS-1: Lifecycle Governance** | **9** (`LifecycleController`, `LifecycleAuditLog`, `ApprovalWorkflowService`, `LifecycleAuditService`, `LifecycleOrchestratorService`, `LifecycleActionModal.jsx`, `LifecycleAuditViewer.jsx`, `lifecycleApi.js`, `LifecycleRbacAuditAndApprovalTest.php`) | **7** (`ApprovalRequestDetailModal.jsx`, `AuditLogDetailModal.jsx`, `LifecycleGovernance.css`, `LifecycleJsonViewer.jsx`, `LifecyclePagination.jsx`, `lifecycleGovernanceHelpers.js`, `lifecycleGovernanceViewer.test.js`) |
| **WS-2: Cash Drawer** | **25** (`POSRegisterAPIController`, `SaleAPIController`, `SaleReturnAPIController`, `SalesPaymentAPIController`, `SettingAPIController`, `POSRegister`, `PaymentMethod`, `Sale`, `SaleReturn`, `SalesPayment`, `SaleRepository`, `SaleReturnRepository`, `SalesPaymentRepository`, `SettingRepository`, `SaleIdempotencyService`, `PosCloseRegisterDetailsModel.js`, `SaleDetails.js`, `Sales.js`, `PosSetting.{js,css}`, `PosMainPage.js`, `CashPaymentModel.js`, `SalePaymentSlipModal.js`, `RegisterDetailsModel.js`, `salesAction.js`) | **40** (`4` CashDrawer/Terminal/Denomination controllers, `8` models, `4` services, `6` migrations `2026_12_25_100001–100005` + `2026_12_26_100001`, `6` `components/cashDrawer/*`, `CashDrawerSettingsSection.jsx`, `cashDrawerSettings.js`, `cashPaymentAllocation.js`, `cashDrawerAction.js`, `4` CashDrawer PHPUnit + `4` CashDrawer Jest files) |
| **WS-3: Recurring Expenses** | **5** (`Console/Kernel.php`, `ExpenseAPIController.php`, `Expense.php`, `ExpenseRepository.php`, `Expenses.js`) | **22** (`ProcessRecurringExpensesCommand`, `ProcessRecurringExpenseOccurrenceJob`, `RecurringExpenseAPIController`, `2` Requests, `2` Models, `4` Services, `2` migrations `2026_12_26_200001–200002`, `6` `components/expense/*`, `recurringExpenseApi.js`, `RecurringExpensesFeatureTest.php`, `recurringExpensesUi.test.js`) |
| **WS-4: Reporting & Arabic RTL PDFs** | **24** (`SaleReportExport`, `ReportAPIController`, `UniversalDocumentController`, `DocumentDataService`, `SalesReportQueryService`, `lang/{ar,en}/messages.php`, `all-sale-report-excel.blade.php`, `4` PDF blades, `SalePayment.js`, `RegisterReport.js`, `SaleReport.js`, `SaleReturnTab.js`, `PrintDataSales.js`, `PrintData.js`, `A4PrintLayout.jsx`, `DocumentActionMenu.jsx`, `DocumentPrintPreview.jsx`, `ThermalPrintLayout.jsx`, `UniversalPdfDownload.js`, `totalSaleReportExcel.js`) | **4** (`PaymentReportExport.php`, `PaymentReportQueryService.php`, `PaymentReport.js`, `payment-report-excel.blade.php`) |
| **WS-5: Navigation Redesign** | **16** (`App.js`, `MasterLayout.js`, `Header.js`, `QuickJumpSearch.jsx`, `ModuleSecondaryNav.css`, `ReportsSecondaryNav.jsx`, `SettingsSecondaryNav.jsx`, `SettingsDashboardCards.jsx`, `asideMenu.js`, `asideTopSubMenuItem.js`, `6` Nav Jest suites) | **1** (`navigationRedesignPhase1to3.test.js`) |
| **WS-6: RBAC & Cache** | **2** (`User.php`, `P0RbacSqliteTest.php`) | **1** (`SettingsAdminRbacTest.php`) |
| **WS-7: UI Theme** | **2** (`stockmate-theme.css`, `_sidebar.scss`) | **0** |
| **Shared Source Files** | **11** (`routes/api.php`, `SaleLifecycleHandler.php`, `RoleTemplateRegistry.php`, `asideConfig.js`, `routes.js`, `constants/index.js`, `locales/en.json`, `requestParam.js`, `StockMateDatePicker.jsx`, `ThemedSelect.jsx`, `HeaderAllButton.js`) | **0** |
| **Build, Cache & Docs** | **3** (`public/js/app.js`, `public/mix-manifest.json`, `.phpunit.result.cache`) | **44** (`docs/data-lifecycle/*` [4], `docs/qa/*` [22], `docs/global-saas-audit/*` [7], `docs/architecture/phase-0-readiness/*` [11 incl. this file]) |
| **Total** | **`97`** *(exact)* | **`119`** *(+ `218` untracked chunks = `337` total untracked)* |

---

## 3. Commit Dependency Map (Option A)

```mermaid
flowchart LR
    G["Gate 0: CD-B-09 Fix + Isolated MySQL V1-V9 + 2026_12_26_100001 Verified"] --> C1["Commit 1: WS-1+2+4+5+6+7<br/>+ HeaderAllButton.js + 6 Migrations<br/>+ Atomic Mix Build (app.js, manifest, 21 active chunks)"]
    C1 --> C2["Commit 2: WS-3 Recurring Expenses<br/>+ 2 Migrations (200001-200002)<br/>+ Rebuilt Atomic Mix Build"]
    C2 --> C3["Commit 3: QA, Audit & Readiness Docs<br/>(Excludes .phpunit.result.cache & 176 superseded chunks)"]
    C3 --> P0["Phase 1: P0 Security & Financial Remediation (P0-1..P0-5)"]
```

---

## 4. Complete Test Isolation Matrix (`153` PHPUnit Files + `104` Jest Files)

| Partition | File Count | Target DB / Runtime | Exact Scope & Isolation Rules |
|---|---:|---|---|
| **P-A: SQLite Self-Schema (`Schema::dropAllTables` / `Schema::create`)** | **75** | SQLite `:memory:` (`phpunit.xml`) | Includes `RecurringExpensesFeatureTest`, `SettingsAdminRbacTest`, `P0RbacSqliteTest`, all `4` `CashDrawer*Test`, all `3` `Lifecycle/*Test`, `Phase1/2/6/7/8*Test`, `SubscriptionCustomerPortal/Lifecycle/Quota/RemindersTest`, `Unit/{BackupRetention*, LockedCapacityPreflight, MultiPricePhase*, StagingGarbageCollection, SubscriptionPhase2/3}`. *(Note: 5 files also import `DatabaseTransactions`: `Phase7ManualSecurityVerificationTest`, `Phase7TrialManagementTest`, `Phase7_1TrialSettingsTest`, `ProductCategoryManagementTest`, `SystemRestoreMediaPromotionTest`.)* **PROHIBITED against MySQL `digital_inventory_pos_test`.** |
| **P-B: Pure Unit / Config / File Tests** | **16** | SQLite `:memory:` (`phpunit.xml`) | `DemoStoreAdminQuickLoginTest`, `DotenvEditorDisabledTest`, `ExampleTest` (Feature & Unit), `MediaStagingServiceTest`, `PublicPathConfigurationTest`, `RestoreWriterLockProcessIsolationTest`, `SalePdfDownloadTest`, `SystemBackupRestoreLockMutualExclusionTest`, `AttestationTokenLifecycleTest`, `DatabaseIsolationGuardTest`, `GetPageSizeHelperTest`, `ImageProcessingServiceTest`, `MediaPromotionRollbackTest`, `ShadowPathSecurityTest`, `SubscriptionPhase1DatabaseFoundationTest`. Safe in parallel. |
| **P-C: MySQL `DatabaseTransactions` Suites** | **35** | MySQL **`digital_inventory_pos_test`** (cloned from `digital_inventory_pos`) | `ConnectionBurstOptimizationTest`, `DynamicFormFieldSystemTest`, `FifoLifecycleAndCacheIntegrityTest`, `FinalSecurityHardeningTest`, `FreshMartPostQaRemediationTest`, `GlobalEmailVerificationSettingTest`, `MultiPricePhase1to3LiveMySqlTest`, `P0RbacSecurityTest`, `Phase4B1..4B5*Test`, `Phase4Step2aCustomerSupplierRouteAuthTest`, `PosAllCategoriesPaginationTest`, `ProductDynamicFormFieldTest`, `ProductImportQueuePhase1..3Test`, `ProductViewAndQuickPriceTest`, `ProfitCalculationRegressionTest`, `ProfitabilityDashboardComprehensiveTest`, `SadminSubscriptionSearchFilterTest`, `SalesReportRegressionTest`, `SecurityAndPosAuditTest`, `StoreBackupAndRestoreTest`, `StoreBackupSecurityHardeningTest`, `StoreDashboardSystemTest`, `StoreLimitManagementTest`, `SupplierDynamicFormFieldTest`, `SystemRestoreOperationalQuiescenceTest`, `UnifiedBackupRestoreLockMutualExclusionTest`, `UserManagementSecurityTest`, `UserRoleAndLoginRegressionTest`, `SubscriptionStatusResolverTest`. **Run strictly serially.** |
| **P-D: MySQL Manual-Cleanup Feature Suites** | **27** | MySQL **`digital_inventory_pos_test`** (recreate clone after run) | `BarcodeWorkflowTest`, `CrossTenantChildIdorTest`, `CustomSearchFilterIsolationTest`, `FilesystemCapacityServiceTest`, `P0SecurityRemediationTest`, `PaymentGatewayHardeningTest`, `PaymentRemediationA34/A36/A38Test`, `Phase31PurchasingRemediationTest`, `Phase33SupplierLedgerTest`, `PhaseC1Batch1..4*Test`, `PhaseC2Batch2..5A*Test`, `PhaseC2EmergencyBatch1Test`, `ProfileImageUploadTest`, `SubscriptionAndPaymentSecurityTest`, `SystemBackup{Feature,Hardening,Security}Test`, `SystemRestore{Foundation,Transactional}Test`. **Run strictly serially; re-clone `digital_inventory_pos_test` afterward.** |
| **P-E: Concurrency & Scheduler Isolation** | **3** harnesses | MySQL **`digital_inventory_pos_test`** (fresh clone per harness) | (1) Cash Drawer concurrent payment/shift harness; (2) New Lifecycle Governance InnoDB parallel worker harness (`approveRequest` contention + TOCTOU `409`); (3) Recurring Expenses `recurring-expenses:process` + `queue:work --stop-when-empty` (`QUEUE_CONNECTION=database`) smoke test. **Never overlap concurrently.** |
| **P-F: Frontend Jest Suites** | **104** | JSDOM (`react-scripts test`) | All `104` files in `resources/pos/src/__tests__/*.test.js`. Parallelizable; independent of DB. |

---

## 5. Database Safety Checklist (Pre/Post Every Mutating Step — `NOT EXECUTED`)

- [ ] **Identity Guard Before Run:** Verify `DB::connection()->getDatabaseName() === 'digital_inventory_pos_test'` (for `P-C`/`P-D`/`P-E` tests) and confirm [TestDatabaseGuard.php](file:///Users/macminim4/Projects/StockMate/tests/TestDatabaseGuard.php) rejects `digital_inventory_pos`.
- [ ] **Shared Dev Backup (Archival Only):** Capture timestamped `mysqldump` of `digital_inventory_pos` (`gzip -t` + `-- Dump completed` verified) prior to running `2026_12_26_100001` locally. **Never restore a full backup over `digital_inventory_pos`.**
- [ ] **Snapshot Migration First on Disposable DB:** Run `php artisan migrate --path=database/migrations/2026_12_26_100001_add_historical_cash_drawer_snapshots.php --force` on `digital_inventory_pos_test` first (`NOT EXECUTED`), confirm columns `cash_counts.currency_code`, `cash_counts.currency_symbol`, `cash_count_items.label` exist, then apply to `digital_inventory_pos`.
- [ ] **Identity & Row-Count Guard After Run:** Verify `digital_inventory_pos` table row counts (`recurring_expenses = 1`, `cash_counts = 1`, `lifecycle_audit_logs = 5`) are intact and `digital_inventory_pos_test` is dropped/recreated cleanly between `P-D`/`P-E` runs.

---

## 6. Build & Asset Consistency Checklist (`NOT EXECUTED`)

- [ ] Run ESLint on modified React files (`0` errors).
- [ ] Run `npm run production` (`NOT EXECUTED`) cleanly inside Commit 1 scope (and again in Commit 2 if `WS-3` is separate).
- [ ] Run programmatic manifest parity verification (`NOT EXECUTED`):
  - Every `/js/chunks/*.js` path in `public/mix-manifest.json` (`35` entries) resolves to an existing non-empty file in `public/js/chunks/`.
  - `public/js/app.js` exists and matches `mix-manifest.json["/js/app.js"]`.
  - All `21` untracked active `.js` chunks and `21` `.LICENSE.txt` files are staged with the commit.
  - All `176` historical chunks and `.phpunit.result.cache` remain untouched and untracked/uncommitted.

---

## 7. Rollback & Recovery Procedure (Safe Local Recovery)

1. **Laravel Batch Behavior (`B-4`):** [DatabaseMigrationRepository::getMigrations($steps)](file:///Users/macminim4/Projects/StockMate/vendor/laravel/framework/src/Illuminate/Database/Migrations/DatabaseMigrationRepository.php#L62-L71) queries `ORDER BY batch DESC, migration DESC LIMIT $steps`. On `digital_inventory_pos`, Batch `38` = `2026_12_26_200001` and Batch `39` = `2026_12_26_200002` (`recurring_expense_occurrences`). If `2026_12_26_100001` fails mid-execution *before* inserting a Batch `40` record, running `php artisan migrate:rollback --step=1` would **drop `recurring_expense_occurrences` (Batch `39`)**.
2. **Safe Rollback Rule:**
   - For `digital_inventory_pos_test` (disposable): **drop and recreate `digital_inventory_pos_test`** from the clean `mysqldump` snapshot on any test or migration failure.
   - For `digital_inventory_pos`: verify `2026_12_26_100001` on `digital_inventory_pos_test` first; only if already recorded as Batch `40` in `digital_inventory_pos.migrations` and rollback is required, inspect `SELECT id, migration, batch FROM migrations ORDER BY id DESC LIMIT 5` first and roll back via `--path=database/migrations/2026_12_26_100001_add_historical_cash_drawer_snapshots.php` (`NOT EXECUTED`). **Never** restore a full `.sql.gz` dump over `digital_inventory_pos`.
3. **Asset Rollback:** Re-run `npm run production` (`NOT EXECUTED`) if any manifest hash mismatches.

---

## 8. Exact Approval Gates Before Execution

| Gate | Required Explicit User Approval | Unlock Condition |
|---|---|---|
| **Gate 1 (Code Fix)** | Approve fixing `CD-B-09` in [CashDrawerDeviceAPIController.php](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/CashDrawerDeviceAPIController.php#L226-L247) + adding unit test assertion | Only edits `CashDrawerDeviceAPIController` + `CashDrawerPhaseBRemediationTest` |
| **Gate 2 (Local DB & Test Clone)** | Approve creating disposable `digital_inventory_pos_test` + running `2026_12_26_100001` on `digital_inventory_pos_test`, then `digital_inventory_pos` (after archival dump) | `digital_inventory_pos_test` passes `2026_12_26_100001` + `DB_DATABASE` verified |
| **Gate 3 (Verification Execution)** | Approve running `P-A`/`P-B` (SQLite), `P-C`/`P-D`/`P-E` (MySQL `digital_inventory_pos_test`), `P-F` (104 Jest), ESLint, `npm run production`, and Chrome QA (`digital_inventory_pos_test`) | `100%` pass criteria met + Chrome screenshots archived |
| **Gate 4 (Preservation Commits)** | Approve staging & committing Option A (**Commit 1**, **Commit 2**, **Commit 3**) excluding `.phpunit.result.cache` & `176` historical chunks | Manifest parity `35/35` verified + `git status` clean of code diffs |
| **Gate 5 (Start P0)** | Authorize **Phase 1 (P0 Security & Financial Remediation `P0-1`–`P0-5`)** | Gates 1–4 complete |
