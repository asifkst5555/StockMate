# Phase 0.7 — Controlled Verification & Preservation Planning

**Date:** 2026-12-25  
**Repository Root:** `/Users/macminim4/Projects/StockMate`  
**Git Baseline:** `main` @ `54fe961be8fef291388567d2129a595b4fdf7956` (`0` staged, `97` modified, `0` deleted, `218` untracked `public/js/chunks/`, `116` untracked non-chunk files prior to this file)  
**Mode:** Strictly Read-Only Planning Document (zero code edits, zero migrations/seeders executed, zero database/cache/Git mutations)

---

## 1. Executive Recommendation

**Recommendation:** **`HOLD P0 CODE EDITS`** until the **Controlled Verification & Preservation Sequence (Phases 0.7-A through 0.7-D)** completes under explicit user approval:

1. **Pre-Verification Fix & Disposable DB Schema Parity:** Fix `CD-B-09` in [CashDrawerDeviceAPIController.php](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/CashDrawerDeviceAPIController.php#L226-L247), verify pending snapshot migration `2026_12_26_100001_add_historical_cash_drawer_snapshots.php` first inside an isolated disposable `digital_inventory_pos_test` MySQL clone, and then apply `2026_12_26_100001` cleanly to `digital_inventory_pos` (after taking a pre-migration backup for archival safety—never overwriting `digital_inventory_pos` with a full restore).
2. **Evidence Closure (`UNVERIFIED -> VERIFIED`):** Execute strictly partitioned tests across SQLite `:memory:` (`75` self-schema + `16` pure unit suites) and isolated disposable `digital_inventory_pos_test` MySQL (`35` `DatabaseTransactions` + `27` manual-cleanup DB suites + concurrency + scheduler), plus `104` Jest suites, `npm run production`, and Chrome QA against `digital_inventory_pos_test` (or isolated snapshot).
3. **Clean Workstream Preservation Commits (Option A):** Preserve all seven uncommitted workstreams into **3 atomic, asset-consistent commits** (`Commit 1`: `WS-1+2+4+5+6+7` + atomic Mix build; `Commit 2`: `WS-3` Recurring Expenses + atomic Mix build; `Commit 3`: Verification & Architecture Docs) while leaving the `176` superseded JS chunk files and `.phpunit.result.cache` untouched and uncommitted.
4. **Start P0 Security & Financial Remediation (`P0-1`–`P0-5`)** cleanly on top of a verified, conflict-free Git history.

### Verification Epistemic Legend
- **[VERIFIED FACT]:** Directly observed in repository files, `git` output, `public/mix-manifest.json`, `storage/logs/laravel.log`, or live `digital_inventory_pos` MySQL inspection.
- **[PROPOSED ACTION]:** Planned command, fix, test, or Git step awaiting explicit user authorization.
- **[UNRESOLVED ASSUMPTION]:** Runtime or environmental behavior not yet observed (e.g., whether all 153 PHPUnit files pass under MySQL `digital_inventory_pos_test`, or exact browser state on latest `f42f0c40` chunks).

---

## 2. Current Repository Baseline

- **[VERIFIED FACT]** `HEAD` = `54fe961be8fef291388567d2129a595b4fdf7956` on `main`; `staged = 0`; `deleted = 0`; `tracked modified = 97`; `untracked public/js/chunks/ = 218` (`21` active `.js` chunks in `public/mix-manifest.json` + `21` matching `.LICENSE.txt` + `176` superseded historical files); `untracked non-chunk = 116` (`101` baseline + `7` `docs/global-saas-audit/` + `8` `docs/architecture/phase-0-readiness/01..08`, becoming `117` with this report `09_`).
- **[VERIFIED FACT]** Local Docker `digital_inventory_pos_app` -> `mysql:8.0` (`digital_inventory_pos`, `192` migration rows):
  - `2026_12_24_000001–000005` (Lifecycle): **Ran (Batch 37)**
  - `2026_12_25_100001–100005` (Cash Drawer Core): **Ran (Batch 37)**
  - `2026_12_26_100001` (Cash Drawer Snapshots): **`Pending`** (`cash_counts.currency_code` / `cash_count_items.label` absent)
  - `2026_12_26_200001–200002` (Recurring Expenses): **Ran (Batches 38–39)**

---

## 3. Complete Seven-Workstream Ownership Matrix

Every modified (`97`) and untracked non-chunk (`116` pre-Phase-0.7) file belongs to one primary workstream or shared boundary below:

### WS-1: Lifecycle Governance, Approvals & Audit Trail (`9` Dedicated Modified, `7` Untracked)
- **Modified (Dedicated):** `app/Http/Controllers/API/LifecycleController.php`, `app/Models/LifecycleAuditLog.php`, `app/Services/Lifecycle/ApprovalWorkflowService.php`, `app/Services/Lifecycle/LifecycleAuditService.php`, `app/Services/Lifecycle/LifecycleOrchestratorService.php`, `resources/pos/src/shared/lifecycle/{LifecycleActionModal.jsx, LifecycleAuditViewer.jsx, lifecycleApi.js}`, `tests/Feature/Lifecycle/LifecycleRbacAuditAndApprovalTest.php`.
- **Untracked:** `resources/pos/src/shared/lifecycle/{ApprovalRequestDetailModal.jsx, AuditLogDetailModal.jsx, LifecycleGovernance.css, LifecycleJsonViewer.jsx, LifecyclePagination.jsx, lifecycleGovernanceHelpers.js}`, `resources/pos/src/__tests__/lifecycleGovernanceViewer.test.js`.
- **Shared Files Touched:** `app/Services/Lifecycle/Handlers/SaleLifecycleHandler.php` *(shared w/ WS-2)*, `resources/pos/src/routes.js`, `resources/pos/src/config/asideConfig.js`, Mix assets.

### WS-2: Cash Drawer, Terminals, Denominations & Shift Reconciliation (`25` Dedicated Modified, `40` Untracked)
- **Modified (Dedicated):** `app/Http/Controllers/API/{POSRegisterAPIController.php, SaleAPIController.php, SaleReturnAPIController.php, SalesPaymentAPIController.php, SettingAPIController.php}`, `app/Models/{POSRegister.php, PaymentMethod.php, Sale.php, SaleReturn.php, SalesPayment.php}`, `app/Repositories/{SaleRepository.php, SaleReturnRepository.php, SalesPaymentRepository.php, SettingRepository.php}`, `app/Services/SaleIdempotencyService.php`, `resources/pos/src/components/posRegister/PosCloseRegisterDetailsModel.js`, `components/sales/{SaleDetails.js, Sales.js}`, `components/settings/{PosSetting.js, PosSetting.css}`, `frontend/components/{PosMainPage.js, cart-product/paymentModel/CashPaymentModel.js, paymentSlipModal/SalePaymentSlipModal.js, register-detailsModal/RegisterDetailsModel.js}`, `store/action/salesAction.js`.
- **Untracked:**
  - Backend: `app/Http/Controllers/API/{CashDrawerDeviceAPIController.php, CashDrawerShiftAPIController.php, DenominationAPIController.php, PosTerminalAPIController.php}`, `app/Models/{CashCount.php, CashCountItem.php, CashDrawerDevice.php, CashDrawerEvent.php, CashDrawerMovement.php, CurrencyDenomination.php, PosRegisterShift.php, PosRegisterTerminal.php}`, `app/Services/CashDrawer/{CashDrawerReportService.php, CashDrawerSettingsService.php, CashDrawerShiftService.php, DenominationService.php}`.
  - Migrations (`6`): `2026_12_25_100001_create_cash_drawer_foundation_tables.php`, `2026_12_25_100002_add_cash_drawer_columns_to_existing_tables.php`, `2026_12_25_100003_seed_default_currency_denominations.php`, `2026_12_25_100004_seed_cash_drawer_permissions.php`, `2026_12_25_100005_add_idempotency_to_cash_drawer_events.php`, `2026_12_26_100001_add_historical_cash_drawer_snapshots.php`.
  - Frontend (`10`): `resources/pos/src/components/cashDrawer/{CashDrawer.css, CashInOutModal.jsx, DenominationCounter.jsx, ShiftClosingModal.jsx, ShiftOpeningModal.jsx, ShiftReconciliationView.jsx}`, `components/settings/CashDrawerSettingsSection.jsx`, `frontend/shared/{cashDrawerSettings.js, cashPaymentAllocation.js}`, `store/action/cashDrawerAction.js`.
  - Tests (`8`): `tests/Feature/CashDrawer{FinalAuditRemediationTest, PhaseAFoundationTest, PhaseBRemediationTest, ReportingIntegrationTest}.php`; `resources/pos/src/__tests__/{cashDrawerFinalAuditRemediation.test.js, cashDrawerPhaseA.test.js, cashDrawerPhaseB.test.js, cashDrawerReportingIntegration.test.js}`.

### WS-3: Recurring Expenses (`5` Dedicated Modified, `22` Untracked)
- **Modified (Dedicated):** `app/Console/Kernel.php`, `app/Http/Controllers/API/ExpenseAPIController.php`, `app/Models/Expense.php`, `app/Repositories/ExpenseRepository.php`, `resources/pos/src/components/expense/Expenses.js`.
- **Untracked:** `app/Console/Commands/ProcessRecurringExpensesCommand.php`, `app/Jobs/ProcessRecurringExpenseOccurrenceJob.php`, `app/Http/Controllers/API/RecurringExpenseAPIController.php`, `app/Http/Requests/{StoreRecurringExpenseRequest.php, UpdateRecurringExpenseRequest.php}`, `app/Models/{RecurringExpense.php, RecurringExpenseOccurrence.php}`, `app/Services/RecurringExpense/{RecurringExpenseExecutionService.php, RecurringExpenseScheduleCalculator.php, RecurringExpenseSchedulerService.php, RecurringExpenseService.php}`, `database/migrations/2026_12_26_200001–200002`, `resources/pos/src/components/expense/{ExpensesSecondaryNav.jsx, RecurringExpenseDetailModal.jsx, RecurringExpenseFormModal.jsx, RecurringExpenseHistory.jsx, RecurringExpenses.css, RecurringExpenses.jsx}`, `resources/pos/src/shared/recurringExpenses/recurringExpenseApi.js`, `tests/Feature/RecurringExpensesFeatureTest.php`, `resources/pos/src/__tests__/recurringExpensesUi.test.js`.

### WS-4: Reporting, Payment Report & Arabic RTL PDFs (`24` Dedicated Modified, `4` Untracked)
- **Modified (Dedicated):** `app/Exports/SaleReportExport.php`, `app/Http/Controllers/API/{ReportAPIController.php, UniversalDocumentController.php}`, `app/Services/Documents/DocumentDataService.php`, `app/Services/Reporting/SalesReportQueryService.php`, `lang/{ar,en}/messages.php`, `resources/views/excel/all-sale-report-excel.blade.php`, `resources/views/pdf/{sale-pdf.blade.php, sale-return-pdf.blade.php, universal-document-pdf.blade.php, ar/sale-pdf.blade.php}`, `resources/pos/src/components/report/{customer-report/customer-tab/SalePayment.js, registerReport/RegisterReport.js, saleReport/SaleReport.js, warehouseReport/SaleReturnTab.js}`, `components/sales/PrintDataSales.js`, `frontend/components/printModal/PrintData.js`, `shared/documents/{A4PrintLayout.jsx, DocumentActionMenu.jsx, DocumentPrintPreview.jsx, ThermalPrintLayout.jsx, UniversalPdfDownload.js}`, `store/action/totalSaleReportExcel.js`.
- **Untracked:** `app/Exports/PaymentReportExport.php`, `app/Services/Reporting/PaymentReportQueryService.php`, `resources/pos/src/components/report/paymentReport/PaymentReport.js`, `resources/views/excel/payment-report-excel.blade.php`.

### WS-5: Navigation Redesign & Secondary Navbars (`16` Dedicated Modified, `1` Untracked)
- **Modified (Dedicated):** `resources/pos/src/App.js`, `components/MasterLayout.js`, `components/header/{Header.js, QuickJumpSearch.jsx}`, `components/navigation/{ModuleSecondaryNav.css, ReportsSecondaryNav.jsx, SettingsSecondaryNav.jsx}`, `components/settings/SettingsDashboardCards.jsx`, `components/sidebar/{asideMenu.js, asideTopSubMenuItem.js}`, `resources/pos/src/__tests__/{authSettingsMenuEntitlement.test.js, masterLayoutWhiteScreenFix.test.js, phase2SuperAdminUi.test.js, rbacSidebarAndRouteAuthorizationUi.test.js, sidebarMenuLabels.test.js, topbarStoreSwitcher.test.js}`.
- **Untracked:** `resources/pos/src/__tests__/navigationRedesignPhase1to3.test.js`.

### WS-6: RBAC & Settings Cache Remediation (`2` Dedicated Modified, `1` Untracked)
- **Modified (Dedicated):** `app/Models/User.php`, `tests/Feature/P0RbacSqliteTest.php`.
- **Untracked:** `tests/Feature/SettingsAdminRbacTest.php`.

### WS-7: UI Theme Refinements & Shared Controls (`2` Dedicated Modified)
- **Modified (Dedicated):** `resources/pos/src/assets/css/stockmate-theme.css`, `resources/pos/src/assets/scss/custom/pages/_sidebar.scss`.

### Shared Files (`11` Modified) & Non-Code Docs/Artifacts (`41` Untracked Non-Chunk incl. Phase 0.7/0.8 + `218` Chunks)
- **Shared Source Modified (`11`):** `routes/api.php`, `app/Services/Lifecycle/Handlers/SaleLifecycleHandler.php`, `app/Services/Rbac/RoleTemplateRegistry.php`, `resources/pos/src/config/asideConfig.js`, `resources/pos/src/routes.js`, `resources/pos/src/constants/index.js`, `resources/pos/src/locales/en.json`, `resources/pos/src/shared/requestParam.js`, `resources/pos/src/shared/date-picker/StockMateDatePicker.jsx`, `resources/pos/src/shared/select/ThemedSelect.jsx`, `resources/pos/src/frontend/components/header/HeaderAllButton.js`.
- **Build & Runner Artifacts Modified (`3`):** `public/js/app.js`, `public/mix-manifest.json`, `.phpunit.result.cache` *(Total Modified: `9 + 25 + 5 + 24 + 16 + 2 + 2 + 11 + 3 = 97`)*.
- **Untracked Chunks (`218`):** `21` active `.js` chunks + `21` matching `.LICENSE.txt` + `176` superseded historical files in `public/js/chunks/`.
- **Docs (`39` untracked prior to Phase 0.7, `41` including `09_` & `10_`, `42` with `11_`):** `docs/data-lifecycle/*` (`4`), `docs/qa/*` (`22`), `docs/global-saas-audit/*` (`7`), `docs/architecture/phase-0-readiness/*` (`01_`–`11_`).

---

## 4. Shared-File Conflict & Exact Hunk Overlap Matrix

| Shared File | Exact Overlapping Workstreams & Hunks | Separation / Merge Safety Rule |
|---|---|---|
| `routes/api.php` | **WS-6:** lines `495, 500` (`edit_email_templates`/`edit_sms_templates`), lines `608–612` (`subscription_owner` on `payment-methods`), line `635` (`edit_sms_apis`)<br>**WS-3:** lines `24`, `559–577` (`recurring-expenses/*`)<br>**WS-2/WS-4:** lines `39–42`, `719`, `759`, `829–869` (`denominations`, `pos-terminals`, `cash-drawer/*`, `pos-shifts/*`, `payment-report*`) | Can be staged hunk-by-hunk (`git add -p`) if WS-6/WS-3 split from WS-2, OR committed together with WS-2/WS-4. |
| `app/Services/Lifecycle/Handlers/SaleLifecycleHandler.php` | **WS-1 + WS-2:** lines `321–363` (`createCompensatingSalesPayment` open-shift cash reversal) & lines `435–479` (`executeSaleReturn` open-shift cash refund restoration) | **Inseparable:** Both hunks query `PosRegisterShift` & `CashDrawerMovement` (`Schema::hasTable` guarded, logically part of WS-2). Keep WS-1 and WS-2 together. |
| `app/Services/Rbac/RoleTemplateRegistry.php` | **WS-6 + WS-2:** lines `110–111, 150–151, 172, 230` (4 cash drawer permissions) & lines `297–299` (`categorizePermission`) | Keep the 4 cash-drawer permission assignments coupled with WS-2 migration `2026_12_25_100004`. |
| `resources/pos/src/routes.js` | **WS-3:** lines `39–40, 479–500` (`/recurring-expenses*`)<br>**WS-4:** lines `63, 703–708` (`/report/report-payment`)<br>**WS-1/WS-5/WS-6:** lines `857–860` (`allowOwnerAccess` on `lifecycle-governance`, removing `MANAGE_SETTING`), line `972` (`accountOwnerOnly` on `payment-methods`) | Must match deployed backend routes; rebuild Mix whenever splitting. |
| `resources/pos/src/config/asideConfig.js` | **WS-5:** 4-group sidebar restructure, `prepareAdminMenuRoutes`, `Settings` / `Reports` consolidation<br>**WS-3:** lines `407–408, 426–439` (`Recurring Expenses`)<br>**WS-1/WS-4:** `lifecycle-governance`, `report-payment` | Rebuild Mix if any sub-entry is deferred; keep `asideConfig.js` and `routes.js` synchronized. |
| `resources/pos/src/constants/index.js` | **WS-2 + WS-4:** lines `140–147` (`DENOMINATIONS`..`PAYMENT_REPORT_EXCEL`) & lines `908–911` (`Permissions` 4 cash-drawer keys) | Couple with WS-2 + WS-4. |
| `resources/pos/src/locales/en.json` | **WS-5:** Menu labels (`Roles & Permissions`, `Purchase Returns`, `Sale Returns`, `People`, `SMS Gateway`, `Messaging & Templates`, `Why Choose Us`, `Legal Pages`, `Steps`)<br>**WS-2/WS-3:** New feature translation keys | Additive keys safe across commits; menu label renames belong with WS-5 (`sidebarMenuLabels.test.js`). |
| `resources/pos/src/shared/requestParam.js` | **WS-2 + WS-4:** lines `150–167` (`user_id`, `terminal_id`, `shift_id` filters) | Couple with WS-2 + WS-4 (`PaymentReport.js` + `ShiftReconciliationView.jsx`). |
| `StockMateDatePicker.jsx` & `ThemedSelect.jsx` | **WS-7 + WS-3:** `isInvalid` prop + styling (`StockMateDatePicker.jsx:66,118–122`; `ThemedSelect.jsx:23,50–83`) | Required by WS-3 (`RecurringExpenseFormModal.jsx`). Land WS-7 before or with WS-3. |
| `resources/pos/src/frontend/components/header/HeaderAllButton.js` | **WS-5 + WS-2:** `prepareUserMenuRoutes`, `resolveDefaultWorkspacePath`, `isPosOnlyUser` (`Logout` vs `Close POS`, tested by `navigationRedesignPhase1to3.test.js` test 7) mixed with Cash Drawer props (`drawerEnabled`, `hasOpenShift`, `onOpenCashInOut`) | **Inseparable without hunk surgery.** Include with `WS-5 + WS-2` in Option A Commit 1. |
| `public/js/app.js`, `public/mix-manifest.json`, `21` active chunks | **ALL frontend workstreams (WS-1..WS-5, WS-7)** | **Combined build output.** Under Option A, commit rebuilt `app.js`, `mix-manifest.json`, and active chunks atomically inside Commit 1 and Commit 2. |

---

## 5. Database & Migration Verification Plan

### 5.1 Isolated Test Database Architecture
Per [TestDatabaseGuard.php](file:///Users/macminim4/Projects/StockMate/tests/TestDatabaseGuard.php#L13-L35), PHPUnit **blocks** `digital_inventory_pos` and **only permits**:
- SQLite `:memory:` (default `phpunit.xml`)
- Approved disposable local MySQL DBs on `127.0.0.1` / `localhost` / `mysql`: **`digital_inventory_pos_test`**, `digital_inventory_pos_testing`, `digital_inventory_pos_restore_test`, `digital_inventory_pos_shadow_test`.

### 5.2 Exact Proposed Verification Commands (Serial Execution Only)

> [!IMPORTANT]
> **[PROPOSED ACTIONS — NOT YET EXECUTED]** Run only after explicit user approval.

1. **Snapshot Local `digital_inventory_pos` Before Touching Local Migration `2026_12_26_100001`:**
   ```bash
   docker exec digital_inventory_pos_mysql mysqldump -u root -p"$MYSQL_ROOT_PASSWORD" \
     --single-transaction --routines --triggers --hex-blob digital_inventory_pos \
     | gzip > storage/app/backups/local_pre_migration/digital_inventory_pos_pre_snapshot_$(date +%Y%m%d_%H%M%S).sql.gz
   ```
   *(Verify `gzip -t` and `-- Dump completed` footer.)*

2. **Create / Refresh Isolated Disposable Test DB `digital_inventory_pos_test` (Clone of Production-Parity + Local Schema):**
   ```bash
   # Drop/recreate disposable digital_inventory_pos_test and load verified dump
   # Or run full migrate:fresh --seed on clean digital_inventory_pos_test to validate fresh schema DDL
   docker exec -e DB_DATABASE=digital_inventory_pos_test digital_inventory_pos_app \
     php artisan migrate --force
   ```

3. **Execute Pending Cash Drawer Snapshot Migration (`2026_12_26_100001`) on `digital_inventory_pos_test` First, Then `digital_inventory_pos`:**
   ```bash
   docker exec digital_inventory_pos_app php artisan migrate --path=database/migrations/2026_12_26_100001_add_historical_cash_drawer_snapshots.php --force
   docker exec digital_inventory_pos_app php artisan migrate:status | tail -n 15
   ```
   **PASS Criteria:** Exit code `0`; `migrate:status` shows `2026_12_26_100001` as `Ran`; `Schema::hasColumn('cash_counts', 'currency_code')`, `currency_symbol`, and `cash_count_items.label` return `true`; existing `cash_counts` (`1` row) and `recurring_expenses` (`1` row) counts unchanged.

4. **CD-B-09 Fix & Verification (After Approval to Edit Code):**
   - Fix [CashDrawerDeviceAPIController.php](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/CashDrawerDeviceAPIController.php#L226-L247) so dotted-numeric literals failing `FILTER_VALIDATE_IP` are rejected instead of falling through to hostname regex, and IPv4-mapped IPv6 (`::ffff:127.0.0.1` / `169.254.*`) is unwrapped and checked against private/loopback rules.
   - Verify via `CashDrawerPhaseBRemediationTest` + new `999.999.1.1` / `::ffff:127.0.0.1` negative assertions (`422`).

---

## 6. QA Execution Matrix & Parallelism Plan

| # | Verification Suite / Target | Command | Parallel / Serial | PASS / FAIL Acceptance Criteria |
|---|---|---|---|---|
| **V1** | **PHP Syntax Lint** | `find app routes config database tests -name '*.php' -print0 \| xargs -0 -n 1 -P 4 php -l >/dev/null` | **Parallelizable** (read-only) | `0` syntax errors across all PHP files |
| **V2** | **Recurring Expenses Feature Suite** | `php -d memory_limit=512M vendor/bin/phpunit --do-not-cache-result tests/Feature/RecurringExpensesFeatureTest.php` | **Parallelizable** (`:memory:`) | `10 / 10` tests pass, `0` skipped/errors |
| **V3** | **RBAC & Settings Cache Suite** | `php -d memory_limit=512M vendor/bin/phpunit --do-not-cache-result tests/Feature/SettingsAdminRbacTest.php tests/Feature/P0RbacSqliteTest.php` | **Parallelizable** (`:memory:`) | All tests pass (`7 / 7` combined) |
| **V4** | **Cash Drawer & Lifecycle SQLite Suites** | `php -d memory_limit=512M vendor/bin/phpunit --do-not-cache-result tests/Feature/CashDrawerPhaseAFoundationTest.php tests/Feature/CashDrawerPhaseBRemediationTest.php tests/Feature/CashDrawerFinalAuditRemediationTest.php tests/Feature/CashDrawerReportingIntegrationTest.php tests/Feature/Lifecycle` | **Parallelizable** (`:memory:`) | `100%` pass (`35+` tests, `0` failures) |
| **V5** | **Full SQLite PHPUnit Baseline (`91` SQLite-Safe Files)** | Run strictly the `75` self-schema (`Schema::dropAllTables` / `Schema::create`) suites + `16` pure unit/file suites under `phpunit.xml` (`:memory:`), excluding the `62` MySQL-dependent suites routed to **V6** | **Serial** (memory/log clarity) | `91 / 91` SQLite-compatible suites pass (`0` failures); **NEVER** run `75` `Schema::dropAllTables` suites against MySQL `digital_inventory_pos_test` |
| **V6** | **Isolated MySQL Suites, Concurrency & Scheduler (`digital_inventory_pos_test`)** | Verify `DB_DATABASE=digital_inventory_pos_test` pre/post each step; (1) apply `2026_12_26_100001` on cloned `digital_inventory_pos_test`; (2) run `35` `DatabaseTransactions` + `27` manual-cleanup DB suites; (3) run parallel Cash Drawer + Lifecycle InnoDB harnesses + `recurring-expenses:process` + `queue:work --stop-when-empty`; (4) recreate `digital_inventory_pos_test` | **STRICTLY SERIAL** (shared MySQL DB state & row locks) | `DB_DATABASE=digital_inventory_pos_test` confirmed pre/post; `62 / 62` MySQL suites pass; `0` deadlocks/500s; `0` duplicate occurrences; Lifecycle `409` TOCTOU verified |
| **V7** | **Full Jest Suite (All 104 Files)** | `SKIP_PREFLIGHT_CHECK=true CI=true ./node_modules/.bin/react-scripts test --watchAll=false --roots resources/pos/src --testMatch "**/__tests__/**/*.test.js"` | **Parallelizable** (JSDOM, independent of DB) | `104 / 104` suites pass, `0` failures |
| **V8** | **Production Mix Asset Build + Manifest Parity** | `npm run production` + verify every `/js/chunks/*.js` key in `public/mix-manifest.json` exists under `public/js/chunks/` | **Serial** (writes `public/js/*` & `mix-manifest.json`) | Clean Webpack compile; `35 / 35` manifest chunks exist on disk (`21` untracked active + `14` committed) |
| **V9** | **Populated Headless Chrome QA (`digital_inventory_pos_test` or Immediate Snapshot)** | Walkthroughs against isolated `digital_inventory_pos_test`-backed app instance (never mutating `digital_inventory_pos` irreversibly) covering: Cash Drawer shift/blind close/denomination checkout, `PaymentReport`, Arabic RTL PDF + `include_denominations=1`, Lifecycle approve/reject, Recurring Expenses, Redesigned Sidebars | **Serial** (single browser/server session) | `0` console errors, `0` page errors, `0` unexpected `>=400` responses, `0px` horizontal overflow (`1440x900` & `390x844`), screenshots saved |

---

## 7. Safe Preservation & Commit Sequence (Option A — Atomic & Asset-Consistent)

Once **Section 6 (`V1`–`V9`)** passes and `CD-B-09` is resolved, preserve the working tree using **Option A** (3 atomic commits — avoiding `B-1` `HeaderAllButton.js` split failures and `B-2` stale Mix manifest intermediate states, while never running `git clean` on `public/js/chunks/`):

| Commit # | Workstreams Included | Exact Files & Exclusions | Pre-Commit Gate |
|---|---|---|---|
| **Commit 1** | **Core Platform Baseline (`WS-1 + WS-2 + WS-4 + WS-5 + WS-6 + WS-7` + Atomic Mix Assets)** | All `WS-1/2/4/5/6/7` code, migrations `2026_12_25_100001–100005` & `2026_12_26_100001`, shared files (`SaleLifecycleHandler.php`, `HeaderAllButton.js`, `RoleTemplateRegistry.php`, `constants/index.js`, `locales/en.json`, `requestParam.js`, `StockMateDatePicker.jsx`, `ThemedSelect.jsx`, `routes/api.php`, `asideConfig.js`, `routes.js` with WS-3 hunks deferred if splitting Commit 2), plus rebuilt `public/js/app.js`, `public/mix-manifest.json`, and the `21` active manifest `.js` chunks (+ `.LICENSE.txt`). **Exclude** `.phpunit.result.cache` and the `176` superseded chunks. | `V1`, `V3`, `V4`, `V5`, `V6`, `V7`, `V8` (verified zero missing manifest chunks), `V9` |
| **Commit 2** | **WS-3 (`Recurring Expenses` + Atomic Mix Assets)** | `Kernel.php`, `ExpenseAPIController.php`, `Expense.php`, `ExpenseRepository.php`, `Expenses.js`, `RecurringExpense*` backend/frontend, `routes/api.php` (`recurring-expenses`), `asideConfig.js` & `routes.js` (`recurring-expenses`), migrations `2026_12_26_200001–200002`, `RecurringExpensesFeatureTest.php`, `recurringExpensesUi.test.js`, plus rebuilt `app.js` / `mix-manifest.json` / `expenses.*.js` chunk. | `V2`, `V6` (scheduler + queue worker on `digital_inventory_pos_test`), `V7`, `V8`, `V9` (Recurring Expenses) |
| **Commit 3** | **Verification, QA & Architecture Documentation** | `docs/qa/*` (`22`), `docs/data-lifecycle/*` (`4`), `docs/global-saas-audit/*` (`7`), `docs/architecture/phase-0-readiness/*` (`11`). **Exclude** `.phpunit.result.cache` and the `176` superseded chunk files. | Documentation completeness check |

*(Note: If preferred, Commits 1 and 2 may also be combined into a single verified pre-P0 preservation baseline commit followed by Commit 3 for documentation, avoiding hunk-level splitting on `routes/api.php`, `asideConfig.js`, and `routes.js` entirely.)* Only after these commits are safely recorded should **P0 Security & Financial Remediation (`P0-1`–`P0-5`)** begin.

---

## 8. Risk & Rollback Plan for Local Verification

1. **Snapshot Migration (`2026_12_26_100001`) Rollback & Batch Safety (`B-4`):**
   - *Laravel Batch Behavior:* `DatabaseMigrationRepository::getMigrations($steps)` orders by `batch DESC, migration DESC`. If `2026_12_26_100001` fails before inserting into `migrations`, running `migrate:rollback --step=1` would roll back **Batch `39` (`2026_12_26_200002_create_recurring_expense_occurrences_table`)**, dropping `recurring_expense_occurrences`!
   - *Safe Procedure:* Test `2026_12_26_100001` on disposable `digital_inventory_pos_test` **first**. Take an archival backup of `digital_inventory_pos` before running `2026_12_26_100001` there, **never** restore a `.sql.gz` dump over shared `digital_inventory_pos`, and only execute `migrate:rollback --path=database/migrations/2026_12_26_100001_add_historical_cash_drawer_snapshots.php` after verifying `2026_12_26_100001` is recorded as Batch `40` in `migrations`.
2. **Test Database Contamination Risk:**
   - *Mitigation:* Never set `DB_DATABASE=digital_inventory_pos` in test env; `TestDatabaseGuard` rejects it fail-closed. Assert `DB::connection()->getDatabaseName() === 'digital_inventory_pos_test'` before and after every `V6` step.
   - *Rollback:* Drop and recreate disposable `digital_inventory_pos_test`.
3. **Asset Manifest Desync Risk:**
   - *Mitigation:* Never delete files from `public/js/chunks/` before committing or rebuilding.
   - *Rollback:* Re-running `npm run production` regenerates `public/js/app.js`, `public/mix-manifest.json`, and valid chunks deterministically from source.
4. **Hunk-Splitting Mistake Risk:**
   - *Mitigation:* Under Option A, only `routes/api.php`, `asideConfig.js`, and `routes.js` have `WS-3` hunks separated (or all 7 workstreams are committed together before Commit 3 Docs), eliminating `WS-1`/`WS-2`/`WS-4`/`WS-5`/`WS-6`/`WS-7` hunk-splitting entirely.

---

## 9. Final Approval Checklist (Gate Before Any Execution)

- [ ] User approves taking a fresh `mysqldump` backup of `digital_inventory_pos` and running `2026_12_26_100001_add_historical_cash_drawer_snapshots.php` locally.
- [ ] User approves fixing `CD-B-09` in `CashDrawerDeviceAPIController.php` before committing WS-2.
- [ ] User approves provisioning/refreshing disposable `digital_inventory_pos_test` for `V6` MySQL & concurrency verification.
- [ ] User approves running `V1`–`V9` verification suites and saving QA evidence/screenshots.
- [ ] User confirms preferred preservation commit grouping (4-commit split vs. unified pre-P0 preservation baseline) before any `git add` / `git commit`.
- [ ] Only after the above pass: authorize **Phase 1 (P0 Security & Financial Remediation)**.
