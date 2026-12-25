# Phase 0 — Current Repository Baseline & Working Tree Inventory

**Validation Date:** 2026-12-25  
**Repository Root:** `/Users/macminim4/Projects/StockMate`  
**Current Git Branch:** `main`  
**Current HEAD Commit:** `54fe961be8fef291388567d2129a595b4fdf7956`  
**Git Stashes:** None (`git stash list` returned empty)  
**Assessment Mode:** Strictly Read-Only (zero source, configuration, database, permission, cache, or Git mutations)

---

## 1. Git Baseline vs. Earlier Audit Snapshot

Comparison of the live working tree against the figures recorded in [01_executive_audit_report.md](file:///Users/macminim4/Projects/StockMate/docs/global-saas-audit/01_executive_audit_report.md) and [STOCKMATE_GIT_SAFETY_SNAPSHOT_2026_12_25.md](file:///Users/macminim4/Projects/StockMate/docs/qa/STOCKMATE_GIT_SAFETY_SNAPSHOT_2026_12_25.md):

| Metric | Safety Snapshot (`20:44`) | Global SaaS Audit (`22:11+`) | Current Phase 0 Baseline | Delta Explanation |
|---|---:|---:|---:|---|
| **Git Branch** | `main` | `main` | `main` | Unchanged |
| **HEAD Commit Hash** | `54fe961be8fef291388567d2129a595b4fdf7956` | `54fe961be8fef291388567d2129a595b4fdf7956` | `54fe961be8fef291388567d2129a595b4fdf7956` | Unchanged |
| **Staged Files** | `0` | `0` | **`0`** | Index remains clean |
| **Tracked Modified Files** | `89` | `97` | **`97`** | Exact match (`+9,133` / `-2,046` lines across 97 files) |
| **Untracked Non-Chunk Files** | `76` | `101` | **`108`** | `+7` files are the 7 untracked audit reports in `docs/global-saas-audit/01_*.md`–`07_*.md` |
| **Untracked Public JS Chunks (`public/js/chunks/`)** | `180` | `218` | **`218`** | Exact match |
| **Total Untracked Files** | `256` | `319` | **`326`** | `108` non-chunk + `218` chunk/license files |

> [!IMPORTANT]
> No existing application files were altered, staged, or reset during Phase 0. Aside from the 7 audit reports in `docs/global-saas-audit/` (which account for the `101 -> 108` untracked non-chunk delta), the entire working tree is identical to the baseline recorded in the Global SaaS Audit.

---

## 2. Active Uncommitted Workstreams Inventory

Analysis of `git status --porcelain=v1 -uall` and `git diff --stat` confirms **7 active uncommitted engineering workstreams** plus QA documentation and generated webpack Mix artifacts:

### 2.1 Lifecycle Governance, Approvals & Audit Trail
- **Tracked Modified (10):**
  - `app/Http/Controllers/API/LifecycleController.php` (`+255` lines — date validation, `LIKE` escaping, KPIs/pagination)
  - `app/Models/LifecycleAuditLog.php` (`+5`)
  - `app/Services/Lifecycle/ApprovalWorkflowService.php` (`+79`)
  - `app/Services/Lifecycle/Handlers/SaleLifecycleHandler.php` (`+93`)
  - `app/Services/Lifecycle/LifecycleAuditService.php` (`+170`)
  - `app/Services/Lifecycle/LifecycleOrchestratorService.php` (`+263`)
  - `resources/pos/src/shared/lifecycle/LifecycleActionModal.jsx`, `LifecycleAuditViewer.jsx` (`+1198/-...`), `lifecycleApi.js`
  - `tests/Feature/Lifecycle/LifecycleRbacAuditAndApprovalTest.php` (`+382`)
- **Untracked (7):**
  - `resources/pos/src/shared/lifecycle/{ApprovalRequestDetailModal.jsx, AuditLogDetailModal.jsx, LifecycleGovernance.css, LifecycleJsonViewer.jsx, LifecyclePagination.jsx, lifecycleGovernanceHelpers.js}`
  - `resources/pos/src/__tests__/lifecycleGovernanceViewer.test.js`

### 2.2 Cash Drawer, Terminals, Denominations & Shift Reconciliation
- **Tracked Modified (selected core):**
  - Backend: `app/Http/Controllers/API/{POSRegisterAPIController.php, SaleAPIController.php, SaleReturnAPIController.php, SalesPaymentAPIController.php, SettingAPIController.php}`, `app/Models/{POSRegister.php, PaymentMethod.php, Sale.php, SaleReturn.php, SalesPayment.php}`, `app/Repositories/{SaleRepository.php (+765), SaleReturnRepository.php (+135), SalesPaymentRepository.php (+629), SettingRepository.php (+25)}`, `app/Services/SaleIdempotencyService.php`, `routes/api.php`.
  - Frontend: `PosMainPage.js`, `CashPaymentModel.js`, `HeaderAllButton.js`, `SalePaymentSlipModal.js`, `RegisterDetailsModel.js`, `PosCloseRegisterDetailsModel.js`, `PosSetting.js`, `PosSetting.css`, `SaleDetails.js`, `Sales.js`, `salesAction.js`, `locales/en.json`.
- **Untracked Backend & Migrations (23):**
  - Controllers: `app/Http/Controllers/API/{CashDrawerDeviceAPIController.php, CashDrawerShiftAPIController.php, DenominationAPIController.php, PosTerminalAPIController.php}`
  - Models: `app/Models/{CashCount.php, CashCountItem.php, CashDrawerDevice.php, CashDrawerEvent.php, CashDrawerMovement.php, CurrencyDenomination.php, PosRegisterShift.php, PosRegisterTerminal.php}`
  - Services: `app/Services/CashDrawer/{CashDrawerReportService.php, CashDrawerSettingsService.php, CashDrawerShiftService.php, DenominationService.php}`
  - Migrations (6): `2026_12_25_100001_create_cash_drawer_foundation_tables.php`, `2026_12_25_100002_add_cash_drawer_columns_to_existing_tables.php`, `2026_12_25_100003_seed_default_currency_denominations.php`, `2026_12_25_100004_seed_cash_drawer_permissions.php`, `2026_12_25_100005_add_idempotency_to_cash_drawer_events.php`, `2026_12_26_100001_add_historical_cash_drawer_snapshots.php`
- **Untracked Frontend & Tests (18):**
  - `resources/pos/src/components/cashDrawer/{CashDrawer.css, CashInOutModal.jsx, DenominationCounter.jsx, ShiftClosingModal.jsx, ShiftOpeningModal.jsx, ShiftReconciliationView.jsx}`
  - `resources/pos/src/components/settings/CashDrawerSettingsSection.jsx`
  - `resources/pos/src/frontend/shared/{cashDrawerSettings.js, cashPaymentAllocation.js}`
  - `resources/pos/src/store/action/cashDrawerAction.js`
  - `tests/Feature/{CashDrawerFinalAuditRemediationTest.php, CashDrawerPhaseAFoundationTest.php, CashDrawerPhaseBRemediationTest.php, CashDrawerReportingIntegrationTest.php}`
  - `resources/pos/src/__tests__/{cashDrawerFinalAuditRemediation.test.js, cashDrawerPhaseA.test.js, cashDrawerPhaseB.test.js, cashDrawerReportingIntegration.test.js}`

### 2.3 Recurring Expenses (Automated Scheduler & Queue Execution)
- **Tracked Modified (5):**
  - `app/Console/Kernel.php` (`+14` — registers `recurring-expenses:process` every 5 minutes)
  - `app/Http/Controllers/API/ExpenseAPIController.php` (`+10` — eager-loads `recurringOccurrence`)
  - `app/Models/Expense.php` (`+16` — `recurringOccurrence()` relation + summary accessors)
  - `app/Repositories/ExpenseRepository.php` (`+24` — `storeGeneratedExpense()`)
  - `resources/pos/src/components/expense/Expenses.js` (`+22` — embeds `ExpensesSecondaryNav` + badge)
- **Untracked (20):**
  - Command & Job: `app/Console/Commands/ProcessRecurringExpensesCommand.php`, `app/Jobs/ProcessRecurringExpenseOccurrenceJob.php`
  - Controller & Requests: `app/Http/Controllers/API/RecurringExpenseAPIController.php`, `app/Http/Requests/{StoreRecurringExpenseRequest.php, UpdateRecurringExpenseRequest.php}`
  - Models: `app/Models/{RecurringExpense.php, RecurringExpenseOccurrence.php}`
  - Services: `app/Services/RecurringExpense/{RecurringExpenseExecutionService.php, RecurringExpenseScheduleCalculator.php, RecurringExpenseSchedulerService.php, RecurringExpenseService.php}`
  - Migrations (2): `2026_12_26_200001_create_recurring_expenses_table.php`, `2026_12_26_200002_create_recurring_expense_occurrences_table.php`
  - Frontend & Tests: `resources/pos/src/components/expense/{ExpensesSecondaryNav.jsx, RecurringExpenseDetailModal.jsx, RecurringExpenseFormModal.jsx, RecurringExpenseHistory.jsx, RecurringExpenses.css, RecurringExpenses.jsx}`, `resources/pos/src/shared/recurringExpenses/recurringExpenseApi.js`, `tests/Feature/RecurringExpensesFeatureTest.php`, `resources/pos/src/__tests__/recurringExpensesUi.test.js`

### 2.4 Reporting, Payment Report & Arabic RTL PDFs
- **Tracked Modified (15):**
  - Backend: `app/Exports/SaleReportExport.php`, `app/Http/Controllers/API/{ReportAPIController.php, UniversalDocumentController.php}`, `app/Services/Documents/DocumentDataService.php`, `app/Services/Reporting/SalesReportQueryService.php`, `lang/{ar,en}/messages.php`
  - Views: `resources/views/excel/all-sale-report-excel.blade.php`, `resources/views/pdf/{sale-pdf.blade.php, sale-return-pdf.blade.php, universal-document-pdf.blade.php, ar/sale-pdf.blade.php}`
  - Frontend: `RegisterReport.js`, `SaleReport.js`, `SalePayment.js`, `SaleReturnTab.js`, `PrintData.js`, `PrintDataSales.js`, `A4PrintLayout.jsx`, `ThermalPrintLayout.jsx`, `DocumentActionMenu.jsx`, `DocumentPrintPreview.jsx`, `UniversalPdfDownload.js`, `totalSaleReportExcel.js`
- **Untracked (4):**
  - `app/Exports/PaymentReportExport.php`, `app/Services/Reporting/PaymentReportQueryService.php`, `resources/pos/src/components/report/paymentReport/PaymentReport.js`, `resources/views/excel/payment-report-excel.blade.php`

### 2.5 Navigation Redesign & Secondary Navbars
- **Tracked Modified (14):**
  - `resources/pos/src/App.js`, `routes.js`, `config/asideConfig.js`, `components/MasterLayout.js`, `components/header/{Header.js, QuickJumpSearch.jsx}`, `components/navigation/{ModuleSecondaryNav.css, ReportsSecondaryNav.jsx, SettingsSecondaryNav.jsx}`, `components/settings/SettingsDashboardCards.jsx`, `components/sidebar/{asideMenu.js, asideTopSubMenuItem.js}`, `constants/index.js`, `shared/requestParam.js`
  - Modified Jest suites: `authSettingsMenuEntitlement.test.js`, `masterLayoutWhiteScreenFix.test.js`, `phase2SuperAdminUi.test.js`, `rbacSidebarAndRouteAuthorizationUi.test.js`, `sidebarMenuLabels.test.js`, `topbarStoreSwitcher.test.js`
- **Untracked (1):** `resources/pos/src/__tests__/navigationRedesignPhase1to3.test.js`

### 2.6 RBAC & Settings Cache Remediation
- **Tracked Modified (3):**
  - `app/Models/User.php` (`+31` — checks `$effective['permissions']` before `filterPermission()`)
  - `app/Services/Rbac/RoleTemplateRegistry.php` (`+9`)
  - `tests/Feature/P0RbacSqliteTest.php` (`+78`)
- **Untracked (1):** `tests/Feature/SettingsAdminRbacTest.php`

### 2.7 UI Theme Refinements & Shared Controls
- **Tracked Modified (4):**
  - `resources/pos/src/assets/css/stockmate-theme.css`, `resources/pos/src/assets/scss/custom/pages/_sidebar.scss`
  - `resources/pos/src/shared/date-picker/StockMateDatePicker.jsx`, `resources/pos/src/shared/select/ThemedSelect.jsx`

### 2.8 Documentation & Compiled Assets
- **Untracked QA / Audit Docs (32):**
  - `docs/data-lifecycle/` (4 files)
  - `docs/qa/` (21 files)
  - `docs/global-saas-audit/` (7 files)
- **Tracked & Untracked Compiled Assets:**
  - Modified: `public/js/app.js`, `public/mix-manifest.json`, `.phpunit.result.cache`
  - Untracked: `218` files in `public/js/chunks/` (consisting of active manifest-referenced `.js` bundles, `.LICENSE.txt` files, and superseded historical hashed chunks from earlier Mix builds).

---

## 3. Working Tree Preservation Notes

1. **Do Not Clean Untracked Files Blindly:** Untracked files contain **36+ production backend/frontend source files, 8 migrations, and 13 test suites** across Cash Drawer, Recurring Expenses, Payment Reports, and Lifecycle Governance alongside 218 Mix chunk artifacts.
2. **Exclude `.phpunit.result.cache` & Stale Chunks When Staging Later:** Only the exact chunk filenames referenced in `public/mix-manifest.json` belong in release commits; superseded historical chunks and `.phpunit.result.cache` should not be committed.
3. **High-Contention Overlapping Files:** Any future P0/P1 implementation touching `routes/api.php`, `app/Models/User.php`, `app/Http/Controllers/API/SettingAPIController.php`, `app/Http/Controllers/API/ExpenseAPIController.php`, `app/Repositories/SaleRepository.php`, `app/Repositories/SaleReturnRepository.php`, `app/Repositories/SalesPaymentRepository.php`, `resources/pos/src/App.js`, `resources/pos/src/config/asideConfig.js`, or `resources/pos/src/routes.js` must coordinate carefully with the uncommitted workstreams above.
