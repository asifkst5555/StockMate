# Phase 0.5 — Workstream Preservation & Release Preparation Plan

**Date:** 2026-12-25  
**Repository Root:** `/Users/macminim4/Projects/StockMate`  
**Git Branch:** `main`  
**Git HEAD Commit:** `54fe961be8fef291388567d2129a595b4fdf7956`  
**Assessment Mode:** Strictly Read-Only (zero source, asset, cache, config, DB, or Git mutations)

---

## 1. Fresh Git & Asset Inventory Summary

| Metric | Fresh Count | Notes |
|---|---:|---|
| **Staged Files** | **`0`** | Git index is empty |
| **Tracked Modified Files** | **`97`** | Includes source, tests, translations, `public/js/app.js`, `public/mix-manifest.json`, `.phpunit.result.cache` |
| **Untracked Non-Chunk Files** | **`114`** | Backend/frontend code, `8` migrations, `13` test suites, `39` QA/audit/readiness docs (`01_`–`06_` from Phase 0 included) |
| **Untracked `public/js/chunks/` Files** | **`218`** | `21` active `.js` chunks referenced by `public/mix-manifest.json` + `21` matching `.LICENSE.txt` files + `176` superseded historical chunks/licenses |
| **Total `public/mix-manifest.json` Chunk Entries** | **`35`** | `14` already committed on `HEAD` (`dashboard`, `email-templates`, `import-export`, `locale-*`, `store-backup`, `subscription-portal`, `superadmin-app`) + `21` untracked active chunks |

> [!CAUTION]
> **Critical Asset Rule:** The `21` untracked `.js` chunks (and `21` `.LICENSE.txt` files) currently referenced in [public/mix-manifest.json](file:///Users/macminim4/Projects/StockMate/public/mix-manifest.json) are **NOT disposable** while `public/mix-manifest.json` is kept—deleting them would immediately break production SPA chunk loading (`404`). Conversely, the `176` superseded chunk/license files are unreferenced by `mix-manifest.json`, and `.phpunit.result.cache` is a local runner cache artifact. Do **not** delete anything before release staging; any future clean-up or commit must preserve manifest parity or run a fresh `npm run production`.

---

## 2. Workstream-by-Workstream Analysis

### WS-1: Lifecycle Governance, Approvals & Audit Trail
- **Scope:** Atomic approval execution & TOCTOU `target_state_hash` verification, request/audit detail modals (`ApprovalRequestDetailModal`, `AuditLogDetailModal`, `LifecycleJsonViewer`, `LifecyclePagination`), debounced search/date-range/LIKE-escaped backend queries, pill-tab UI polish, and sanitization of sensitive credentials in `LifecycleAuditLog`.
- **Modified Files (10):**
  - `app/Http/Controllers/API/LifecycleController.php`
  - `app/Models/LifecycleAuditLog.php`
  - `app/Services/Lifecycle/ApprovalWorkflowService.php`
  - `app/Services/Lifecycle/Handlers/SaleLifecycleHandler.php` *(shared with WS-2)*
  - `app/Services/Lifecycle/LifecycleAuditService.php`
  - `app/Services/Lifecycle/LifecycleOrchestratorService.php`
  - `resources/pos/src/shared/lifecycle/{LifecycleActionModal.jsx, LifecycleAuditViewer.jsx, lifecycleApi.js}`
  - `tests/Feature/Lifecycle/LifecycleRbacAuditAndApprovalTest.php`
- **Untracked Files (7):**
  - `resources/pos/src/shared/lifecycle/{ApprovalRequestDetailModal.jsx, AuditLogDetailModal.jsx, LifecycleGovernance.css, LifecycleJsonViewer.jsx, LifecyclePagination.jsx, lifecycleGovernanceHelpers.js}`
  - `resources/pos/src/__tests__/lifecycleGovernanceViewer.test.js`
- **Shared Files Touched by Other Workstreams:** `SaleLifecycleHandler.php` (WS-2 cash return compensation), `routes.js` & `asideConfig.js` (WS-5 allowOwnerAccess / permission alignment), `public/js/app.js` + `mix-manifest.json` + `lifecycle-governance.f42f0c40.js`.
- **Related Migrations:** Committed `2026_12_24_000001`–`000005` (executed in local Docker dev Batch `37` per [STOCKMATE_LOCAL_CASH_DRAWER_MIGRATION_EXECUTION_REPORT.md](file:///Users/macminim4/Projects/StockMate/docs/qa/STOCKMATE_LOCAL_CASH_DRAWER_MIGRATION_EXECUTION_REPORT.md), **not yet deployed to production**).
- **Existing Tests & Verification Evidence:**
  - `tests/Feature/Lifecycle` (`18 passed` in SQLite `:memory:` per [STOCKMATE_GIT_SAFETY_SNAPSHOT_2026_12_25.md](file:///Users/macminim4/Projects/StockMate/docs/qa/STOCKMATE_GIT_SAFETY_SNAPSHOT_2026_12_25.md)).
  - Jest `lifecycleActionModal.test.js` + `lifecycleGovernanceViewer.test.js` passed (`84` tests across 13 suites in JSDOM).
  - Headless Chrome verified empty-state rendering, tab spacing, and `200 OK` API calls on `/user/lifecycle-governance`.
- **Outstanding Issues / Incomplete Work:**
  1. [STOCKMATE_DATA_LIFECYCLE_GOVERNANCE_INDEPENDENT_AUDIT.md](file:///Users/macminim4/Projects/StockMate/docs/qa/STOCKMATE_DATA_LIFECYCLE_GOVERNANCE_INDEPENDENT_AUDIT.md) noted `config/lifecycle.php` defaults `approval_workflow_enabled = false` with no Settings UI toggle (`SettingAPIController`).
  2. P0-4 / F-18 & F-19 gaps remain: `Role::ADMIN` bypasses maker-checker approvals (`ApprovalWorkflowService.php:27`), `SaleRepository::updateSale()` swallows audit exceptions, and `SaleReturn`/`PurchaseReturn`/`Adjustment`/`Transfer`/`Expense` `update` paths still lack `lifecycle_state` immutability checks.
  3. **MySQL InnoDB concurrency** for `LifecycleOrchestratorService` and **populated Chrome approve/reject round-trips** remain `NOT VERIFIED`.
- **Dependencies:** Requires `2026_12_24_000001–000005` on target DB; `SaleLifecycleHandler` open-shift refund reversal depends on WS-2 (`2026_12_25_100001–100005`).
- **Release Readiness:** **`CONDITIONAL`** (Reversal/audit UI polish is verified in SQLite/JSDOM, but populated browser flows, MySQL InnoDB concurrency, and P0-4 update-path immutability remain open).
- **Recommended Isolation Strategy:** Commit `Lifecycle` backend/frontend together with WS-2/WS-4 (or immediately after WS-2 migrations) so `SaleLifecycleHandler` and `lifecycle-governance` Mix chunk stay synchronized; follow with P0-4 immutability hardening before enabling `approval_workflow_enabled`.

---

### WS-2: Cash Drawer, Terminals, Denominations & Shift Reconciliation
- **Scope:** Normalized 8-table Cash Drawer foundation, integer minor-unit (`* 100`) accounting, DB-enforced single open shift per terminal/cashier (`active_terminal_lock`, `active_cashier_lock`), denomination catalog & `CashCount` historical snapshots, blind-close redaction, shift reconciliation & maker-checker variance approval, POS checkout split-tender & change allocation, and register authorization hardening (`getRegisterDetails`).
- **Modified Files (26 dedicated + 6 shared):**
  - Backend: `app/Http/Controllers/API/{POSRegisterAPIController.php, SaleAPIController.php, SaleReturnAPIController.php, SalesPaymentAPIController.php, SettingAPIController.php}`, `app/Models/{POSRegister.php, PaymentMethod.php, Sale.php, SaleReturn.php, SalesPayment.php}`, `app/Repositories/{SaleRepository.php, SaleReturnRepository.php, SalesPaymentRepository.php, SettingRepository.php}`, `app/Services/SaleIdempotencyService.php`
  - Frontend: `resources/pos/src/components/posRegister/PosCloseRegisterDetailsModel.js`, `components/sales/{SaleDetails.js, Sales.js}`, `components/settings/{PosSetting.js, PosSetting.css}`, `frontend/components/{PosMainPage.js, cart-product/paymentModel/CashPaymentModel.js, header/HeaderAllButton.js, paymentSlipModal/SalePaymentSlipModal.js, register-detailsModal/RegisterDetailsModel.js}`, `store/action/salesAction.js`
  - Shared: `routes/api.php`, `app/Services/Lifecycle/Handlers/SaleLifecycleHandler.php`, `app/Services/Rbac/RoleTemplateRegistry.php`, `resources/pos/src/constants/index.js`, `resources/pos/src/shared/requestParam.js`, `resources/pos/src/locales/en.json`
- **Untracked Files (40):**
  - Controllers (4): `CashDrawerDeviceAPIController.php`, `CashDrawerShiftAPIController.php`, `DenominationAPIController.php`, `PosTerminalAPIController.php`
  - Models (8): `CashCount.php`, `CashCountItem.php`, `CashDrawerDevice.php`, `CashDrawerEvent.php`, `CashDrawerMovement.php`, `CurrencyDenomination.php`, `PosRegisterShift.php`, `PosRegisterTerminal.php`
  - Services (4): `CashDrawer/{CashDrawerReportService.php, CashDrawerSettingsService.php, CashDrawerShiftService.php, DenominationService.php}`
  - Migrations (6): `2026_12_25_100001`–`100005`, `2026_12_26_100001`
  - Frontend (10): `components/cashDrawer/{CashDrawer.css, CashInOutModal.jsx, DenominationCounter.jsx, ShiftClosingModal.jsx, ShiftOpeningModal.jsx, ShiftReconciliationView.jsx}`, `components/settings/CashDrawerSettingsSection.jsx`, `frontend/shared/{cashDrawerSettings.js, cashPaymentAllocation.js}`, `store/action/cashDrawerAction.js`
  - Tests (8): `tests/Feature/CashDrawer{FinalAuditRemediationTest, PhaseAFoundationTest, PhaseBRemediationTest, ReportingIntegrationTest}.php`; `resources/pos/src/__tests__/cashDrawer{FinalAuditRemediation, PhaseA, PhaseB, ReportingIntegration}.test.js`
- **Related Migrations:** `2026_12_25_100001–100005` (executed in local Docker dev Batch `37`), plus `2026_12_26_100001_add_historical_cash_drawer_snapshots.php` (**unexecuted everywhere**). Requires `2026_12_24_000001–000005` first!
- **Existing Tests & Verification Evidence:**
  - `35/35` Cash Drawer & Lifecycle PHPUnit tests passed in SQLite (`CashDrawerPhaseAFoundationTest`, `PhaseBRemediationTest`, `FinalAuditRemediationTest`, `ReportingIntegrationTest`).
  - Isolated MySQL concurrency tests passed on disposable `digital_inventory_pos_test` clone ([STOCKMATE_CASH_DRAWER_FINAL_REMEDIATION_INDEPENDENT_REAUDIT.md](file:///Users/macminim4/Projects/StockMate/docs/qa/STOCKMATE_CASH_DRAWER_FINAL_REMEDIATION_INDEPENDENT_REAUDIT.md)).
  - Jest `cashDrawerPhaseA/B`, `cashDrawerFinalAuditRemediation`, `cashDrawerReportingIntegration` passed.
- **Outstanding Issues / Incomplete Work:**
  1. **Unexecuted Migration (`2026_12_26_100001`):** Has not been executed locally yet (required for `cash_counts.currency_code`, `currency_symbol`, `cash_count_items.label`).
  2. **`CD-B-09` Fail (`CashDrawerDeviceAPIController.php:241-247`):** Malformed IPv4 (`999.999.1.1`) falls through to RFC-1123 hostname regex; IPv4-mapped IPv6 (`::ffff:127.0.0.1`) bypasses loopback check.
  3. **P0-4 (`SalesPaymentRepository::storeSalePayment` & `SaleRepository` payment hard-delete):** `storeSalePayment()` still lacks `Idempotency-Key` & closed-shift lock, and `SaleRepository` still hard-deletes `SalesPayment` rows on `UNPAID` / replacement edits.
  4. **Live Browser QA Pending:** Populated Chrome verification of blind-close modal, denomination checkout, and `ShiftReconciliationView` after latest Mix build is `NOT VERIFIED`.
- **Dependencies:** **Must stay coupled with WS-4 (Reporting & Arabic RTL PDFs)** and **WS-1 (`2026_12_24_*` + `SaleLifecycleHandler`)** because `SaleAPIController`, `SaleRepository`, `SaleReturnRepository`, `PosCloseRegisterDetailsModel`, `constants/index.js`, and `RoleTemplateRegistry` cross-reference Cash Drawer & Payment Reporting tightly.
- **Release Readiness:** **`CONDITIONAL`** (Strong SQLite/MySQL backend tests, but requires executing `2026_12_26_100001`, fixing `CD-B-09` + P0-4 gaps, and live browser QA before production release).
- **Recommended Isolation Strategy:** Release together with WS-4 and WS-1 migrations as one cohesive **Operations / Cash Drawer / Reporting / Lifecycle** release train (after pre-migration production backup & orphan FK check), keeping `pos_cash_drawer_enabled` default `'false'` until store rollout.

---

### WS-3: Recurring Expenses (Automated Scheduler & Queue Execution)
- **Scope:** Scheduled daily/weekly/monthly/yearly recurring expense generation (`recurring_expenses`, `recurring_expense_occurrences`), timezone-aware calendar calculator, idempotent occurrence reservation (`Cache::lock` + `lockForUpdate` + DB unique `(recurring_expense_id, occurrence_date)`), queued execution (`ProcessRecurringExpenseOccurrenceJob`), retry/failure tracking, `ExpensesSecondaryNav` + `RecurringExpenses` / `RecurringExpenseHistory` UI.
- **Modified Files (5 dedicated + 3 shared):**
  - Dedicated: `app/Console/Kernel.php`, `app/Http/Controllers/API/ExpenseAPIController.php`, `app/Models/Expense.php`, `app/Repositories/ExpenseRepository.php`, `resources/pos/src/components/expense/Expenses.js`
  - Shared: `routes/api.php`, `resources/pos/src/config/asideConfig.js`, `resources/pos/src/routes.js` *(plus `StockMateDatePicker.jsx` / `ThemedSelect.jsx` `isInvalid` prop in WS-7)*
- **Untracked Files (22):**
  - Backend (11): `app/Console/Commands/ProcessRecurringExpensesCommand.php`, `app/Jobs/ProcessRecurringExpenseOccurrenceJob.php`, `app/Http/Controllers/API/RecurringExpenseAPIController.php`, `app/Http/Requests/{StoreRecurringExpenseRequest.php, UpdateRecurringExpenseRequest.php}`, `app/Models/{RecurringExpense.php, RecurringExpenseOccurrence.php}`, `app/Services/RecurringExpense/{RecurringExpenseExecutionService.php, RecurringExpenseScheduleCalculator.php, RecurringExpenseSchedulerService.php, RecurringExpenseService.php}`
  - Migrations (2): `2026_12_26_200001_create_recurring_expenses_table.php`, `2026_12_26_200002_create_recurring_expense_occurrences_table.php`
  - Frontend (7): `resources/pos/src/components/expense/{ExpensesSecondaryNav.jsx, RecurringExpenseDetailModal.jsx, RecurringExpenseFormModal.jsx, RecurringExpenseHistory.jsx, RecurringExpenses.css, RecurringExpenses.jsx}`, `resources/pos/src/shared/recurringExpenses/recurringExpenseApi.js`
  - Tests (2): `tests/Feature/RecurringExpensesFeatureTest.php`, `resources/pos/src/__tests__/recurringExpensesUi.test.js`
- **Related Migrations:** `2026_12_26_200001` & `2026_12_26_200002` (**unexecuted everywhere**).
- **Existing Tests & Verification Evidence:**
  - Comprehensive test definitions exist (`10` feature tests in `RecurringExpensesFeatureTest.php`, plus `recurringExpensesUi.test.js`).
  - **Gap:** No standalone QA execution report exists in `docs/qa/` confirming live MySQL migration execution, queue worker execution in local Docker, or live Chrome browser QA of `/user/recurring-expenses`.
- **Outstanding Issues / Incomplete Work:**
  1. Migrations `2026_12_26_200001–200002` are unexecuted locally and unverified against live MySQL.
  2. `routes/api.php` registers `/api/recurring-expenses*` without `plan_feature:` gating (F-15) and `2026_12_26_200001` uses `store_id -> ON DELETE CASCADE` (whereas WS-1 hardened core tables to `RESTRICT`).
  3. Live browser walkthrough & `Kernel.php` in-process cron runtime check are pending.
- **Dependencies:** Depends on `StockMateDatePicker.jsx` / `ThemedSelect.jsx` (`isInvalid` prop from WS-7) and `asideConfig.js` / `routes.js` (WS-5), plus `LifecycleAuditService` (`2026_12_24_000001`). **Completely independent of Cash Drawer (`2026_12_25_100001–100005`).**
- **Release Readiness:** **`CONDITIONAL`** (Clean architecture & strong unit/feature tests, but migrations not yet executed locally and zero documented MySQL/browser QA run).
- **Recommended Isolation Strategy:** **Can be cleanly isolated as an independent PR/release** after WS-5 (`asideConfig.js`/`routes.js`) and WS-7 (`isInvalid` props) or bundled after running `2026_12_26_200001–200002` in isolated MySQL + Jest + PHPUnit + Chrome QA.

---

### WS-4: Reporting, Payment Report & Arabic RTL PDFs
- **Scope:** Dedicated Payment Report (`/user/report/payment`, `PaymentReportQueryService`, `PaymentReportExport`), Sales Report SQL anti-duplication (`leftJoinSub`), `SaleReportExport` alignment, Universal PDF `include_denominations=1` toggle, and Arabic RTL `ar/sale-pdf.blade.php` cash-tendered/change/split-payment/denomination rendering.
- **Modified Files (24):**
  - Backend: `app/Exports/SaleReportExport.php`, `app/Http/Controllers/API/{ReportAPIController.php, UniversalDocumentController.php}`, `app/Services/Documents/DocumentDataService.php`, `app/Services/Reporting/SalesReportQueryService.php`, `lang/{ar,en}/messages.php`
  - Views: `resources/views/excel/all-sale-report-excel.blade.php`, `resources/views/pdf/{sale-pdf.blade.php, sale-return-pdf.blade.php, universal-document-pdf.blade.php, ar/sale-pdf.blade.php}`
  - Frontend: `components/report/{customer-report/customer-tab/SalePayment.js, registerReport/RegisterReport.js, saleReport/SaleReport.js, warehouseReport/SaleReturnTab.js}`, `components/sales/PrintDataSales.js`, `frontend/components/printModal/PrintData.js`, `shared/documents/{A4PrintLayout.jsx, DocumentActionMenu.jsx, DocumentPrintPreview.jsx, ThermalPrintLayout.jsx, UniversalPdfDownload.js}`, `store/action/totalSaleReportExcel.js`
- **Untracked Files (4):**
  - `app/Exports/PaymentReportExport.php`, `app/Services/Reporting/PaymentReportQueryService.php`, `resources/pos/src/components/report/paymentReport/PaymentReport.js`, `resources/views/excel/payment-report-excel.blade.php`
- **Shared Files Touched by Other Workstreams:** `routes/api.php`, `resources/pos/src/routes.js`, `resources/pos/src/config/asideConfig.js`, `resources/pos/src/constants/index.js`, `resources/pos/src/shared/requestParam.js`.
- **Related Migrations:** Reads `sales_payments.shift_id`, `tendered_amount`, `change_amount`, `entry_type`, `lifecycle_state`, and `cash_counts` from WS-1 (`2026_12_24_000003`) & WS-2 (`2026_12_25_100001–100002`, `2026_12_26_100001`).
- **Existing Tests & Verification Evidence:**
  - `CashDrawerReportingIntegrationTest` (`6/6` pass), `Phase8UniversalReportExportTest` (`3/3` pass), `SalePdfDownloadTest` (`2/2` pass), Jest `cashDrawerReportingIntegration.test.js` & `thermalReceipt80mm.test.js` pass.
- **Outstanding Issues / Incomplete Work:**
  1. Live Chrome visual verification of Arabic RTL PDF (`ar/sale-pdf.blade.php`), `include_denominations=1` toggle, and populated `PaymentReport` after latest Mix build is `NOT VERIFIED`.
  2. Unrelated to Cash Drawer: `SalesReportQueryService.php` retains unescaped `LIKE` (F-11) and `DocumentDataService` sits alongside `UniversalReportService` store IDOR (F-05).
- **Dependencies:** **Hard dependency on WS-2 & WS-1** (`PaymentReportQueryService` & `DocumentDataService` reference `shift`, `tendered_amount`, `change_amount`, `entry_type`, `lifecycle_state`, `CashCount` snapshots).
- **Release Readiness:** **`CONDITIONAL`** (Must deploy alongside WS-2; requires live Chrome PDF/RTL visual check).
- **Recommended Isolation Strategy:** **Preserve strictly coupled with WS-2 (Cash Drawer)**; never deploy WS-4 before WS-2 migrations (`100001–100002`, `100001` snapshots) are applied.

---

### WS-5: Navigation Redesign & Secondary Navigation
- **Scope:** Consolidation of Tenant (`userMenu`) and Super Admin (`adminMenu`) sidebars into 4 semantic groups (`prepareAdminMenuRoutes`, `prepareUserMenuRoutes`), `ReportsSecondaryNav`, `SettingsSecondaryNav`, `SettingsDashboardCards`, `QuickJumpSearch`, `MasterLayout` dynamic settings/reports header bars, `accountOwnerOnly` enforcement on Payment Methods, and localization label cleanup (`locales/en.json`).
- **Modified Files (18):**
  - `resources/pos/src/App.js`, `MasterLayout.js`, `header/{Header.js, QuickJumpSearch.jsx}`, `navigation/{ModuleSecondaryNav.css, ReportsSecondaryNav.jsx, SettingsSecondaryNav.jsx}`, `settings/SettingsDashboardCards.jsx`, `sidebar/{asideMenu.js, asideTopSubMenuItem.js}`, `config/asideConfig.js` *(shared)*, `routes.js` *(shared)*
  - Modified Jest suites (6): `authSettingsMenuEntitlement.test.js`, `masterLayoutWhiteScreenFix.test.js`, `phase2SuperAdminUi.test.js`, `rbacSidebarAndRouteAuthorizationUi.test.js`, `sidebarMenuLabels.test.js`, `topbarStoreSwitcher.test.js`
- **Untracked Files (1):**
  - `resources/pos/src/__tests__/navigationRedesignPhase1to3.test.js`
- **Related Migrations:** None.
- **Existing Tests & Verification Evidence:**
  - All 6 modified Jest suites + `navigationRedesignPhase1to3.test.js` passed in JSDOM (`STOCKMATE_GIT_SAFETY_SNAPSHOT_2026_12_25.md`).
- **Outstanding Issues / Incomplete Work:**
  1. `asideConfig.js` & `routes.js` also embed routes/menu entries for WS-2 (`PaymentReport`), WS-3 (`RecurringExpenses`), and WS-1 (`lifecycle-governance`).
  2. `asideConfig.js:1421` still permits unknown `planFeature` keys via `hasOwnProperty` check (F-23).
  3. Live multi-viewport Chrome QA across the redesigned Super Admin & Tenant sidebars is not documented as completed after latest Mix build.
- **Dependencies:** Can be released cleanly **either first** (if Recurring Expenses & Payment Report links are omitted/re-added in their respective PRs) **or bundled** with WS-2/WS-4/WS-6.
- **Release Readiness:** **`READY`** *(for JSDOM/UI structure once `asideConfig.js`/`routes.js` entries for unreleased features are kept consistent with backend routes and rebuilt via Mix)*.
- **Recommended Isolation Strategy:** If releasing separately before WS-2/WS-3, extract only WS-5 changes and defer adding `/user/recurring-expenses` and `/user/report/payment` entries in `asideConfig.js` / `routes.js` until WS-2/WS-3 ship, followed by `npm run production`.

---

### WS-6: RBAC & Settings Cache Remediation
- **Scope:** Bypass stale `spatie.permission.cache` for granted active-role permissions in `User::hasPermissionTo()`, enforce `subscription_owner` on `payment-methods` mutations in `routes/api.php`, add `edit_email_templates` / `edit_sms_apis` permissions, and add Cash Drawer permissions to `RoleTemplateRegistry` presets.
- **Modified Files (3 dedicated + 2 shared):**
  - `app/Models/User.php`
  - `app/Services/Rbac/RoleTemplateRegistry.php` *(shared with WS-2 cash-drawer permissions)*
  - `tests/Feature/P0RbacSqliteTest.php`
  - Shared: `routes/api.php` (`payment-methods` `subscription_owner` + `edit_email_templates`/`edit_sms_apis`), `resources/pos/src/routes.js` (`payment-methods` `accountOwnerOnly`)
- **Untracked Files (1):**
  - `tests/Feature/SettingsAdminRbacTest.php`
- **Related Migrations:** `2026_12_25_100004_seed_cash_drawer_permissions.php` (needed for the 4 new permissions referenced in `RoleTemplateRegistry`).
- **Existing Tests & Verification Evidence:**
  - `P0RbacSqliteTest` (`4/4` pass) and `SettingsAdminRbacTest` (`3` test methods covering owner vs delegated admin vs restricted staff + stale Spatie cache for `manage_setting`).
- **Outstanding Issues / Incomplete Work:**
  1. `F-10` remains `PARTIALLY_FIXED`: `User::hasPermissionTo()` (`app/Models/User.php:162`) still throws `PermissionDoesNotExist` on stale cache when checking an *ungranted* newly seeded permission; `RoleRepository`/`UserRepository` still flush cache pre-commit; `PermissionRepository` omits lifecycle + cash-drawer permissions.
- **Dependencies:** `RoleTemplateRegistry` cash-drawer permission additions tie to WS-2 migration `100004`; `User.php`, `routes/api.php` (`subscription_owner` on `payment-methods`), and `SettingsAdminRbacTest` are standalone.
- **Release Readiness:** **`READY` (for existing scope)** — safe to commit/preserve ahead of P0/P2, provided the remaining `F-10` cache-exception fix (`try/catch PermissionDoesNotExist`) is completed in P2-3 (or P0-3).
- **Recommended Isolation Strategy:** Isolate `User.php`, `routes/api.php` (`payment-methods` + email/sms edit), `P0RbacSqliteTest.php`, and `SettingsAdminRbacTest.php` early as a clean RBAC hotfix; keep the 4 cash-drawer permissions in `RoleTemplateRegistry` paired with WS-2 (`100004`).

---

### WS-7: UI Theme Refinements & Shared Controls
- **Scope:** Sidebar RTL flyout alignment (`_sidebar.scss`), theme styling polish (`stockmate-theme.css`), and `isInvalid` validation state support on `StockMateDatePicker.jsx` and `ThemedSelect.jsx`.
- **Modified Files (4):**
  - `resources/pos/src/assets/css/stockmate-theme.css`
  - `resources/pos/src/assets/scss/custom/pages/_sidebar.scss`
  - `resources/pos/src/shared/date-picker/StockMateDatePicker.jsx`
  - `resources/pos/src/shared/select/ThemedSelect.jsx`
- **Untracked Files:** None.
- **Related Migrations:** None.
- **Existing Tests & Verification Evidence:** Existing `stockMateDatePicker.test.js` & Jest component suite; `isInvalid` props are consumed by WS-3 (`RecurringExpenseFormModal.jsx`).
- **Outstanding Issues:** None blocking (RTL directional CSS properties in `stockmate-theme.css` remain a P4-2 item).
- **Dependencies:** Needed by WS-3 (`RecurringExpenseFormModal.jsx` passes `isInvalid`) and WS-5 (sidebar RTL flyout).
- **Release Readiness:** **`READY`**.
- **Recommended Isolation Strategy:** Safe to land immediately alongside WS-5 (or ahead of WS-3), triggering a single frontend Mix rebuild.

---

### WS-8: Documentation, QA Registers & Build/Cache Artifacts (Discovered Non-Code Work)
- **Scope:**
  - `docs/data-lifecycle/` (`4` untracked files: `CI_RUN_34_FAILURE_ANALYSIS.md`, `POST_DEPLOYMENT_MANUAL_QA_REPORT.md`, `PRODUCTION_AUTHENTICATED_BROWSER_QA_REPORT.md`, `PR_20_POST_MERGE_VERIFICATION.md`)
  - `docs/qa/` (`22` untracked files: Cash Drawer audits/remediations, migration safety reviews, navigation specs, recurring expenses architecture, git safety snapshot)
  - `docs/global-saas-audit/` (`7` untracked files: `01_`–`07_`)
  - `docs/architecture/phase-0-readiness/` (`6` untracked files from Phase 0 + this Phase 0.5 report)
  - Build & runner outputs: `public/js/app.js`, `public/mix-manifest.json`, `218` untracked `public/js/chunks/*`, `.phpunit.result.cache`.
- **Release Readiness:** Documentation = **`READY`** (archive/commit selectively per repo convention); `.phpunit.result.cache` & `176` superseded `public/js/chunks/*` = **Exclude from release commits** (keep `21` active manifest `.js` chunks + `.LICENSE.txt` or rebuild cleanly with `npm run production` after final code separation).

---

## 3. Shared File & Cross-Workstream Dependency Matrix

| Shared File | Owning / Overlapping Workstreams | Conflict / Coupling Risk | Handling Rule |
|---|---|---|---|
| `routes/api.php` | WS-2 (Cash Drawer + Payment Report), WS-3 (Recurring Expenses), WS-6 (`payment-methods` `subscription_owner`, email/sms) | **High** | Split hunk-by-hunk if releasing WS-6/WS-3 separately, or keep intact in unified staging PR. |
| `app/Services/Lifecycle/Handlers/SaleLifecycleHandler.php` | WS-1 (Lifecycle), WS-2 (open-shift cash return reversal) | **High** | **Must keep WS-1 + WS-2 coupled.** |
| `app/Services/Rbac/RoleTemplateRegistry.php` | WS-6 (RBAC), WS-2 (4 cash drawer permissions) | **Medium** | Only include the 4 cash-drawer permission lines when `2026_12_25_100004` is included. |
| `resources/pos/src/config/asideConfig.js` | WS-5 (Nav Redesign), WS-1 (`lifecycle`), WS-2 (`PaymentReport`), WS-3 (`RecurringExpenses`) | **High** | Keep menu routes aligned with deployed backend routes; rebuild Mix after any split. |
| `resources/pos/src/routes.js` | WS-5 (Nav Redesign), WS-2 (`PaymentReport`), WS-3 (`RecurringExpenses`), WS-6 (`accountOwnerOnly`) | **High** | Do not expose `/user/recurring-expenses` or `/user/report/payment` routes without their backend controllers/migrations. |
| `resources/pos/src/constants/index.js` | WS-2 (Cash Drawer API URLs + perms), WS-4 (`PAYMENT_REPORT` URLs) | **Medium** | Couple WS-2 + WS-4. |
| `resources/pos/src/locales/en.json` | WS-5 (Menu label normalization), WS-2 (Cash Drawer keys) | **Medium** | Merge carefully; harmless if additive keys are kept, must match `asideConfig.js` labels. |
| `resources/pos/src/shared/requestParam.js` | WS-2 + WS-4 (`user_id`, `terminal_id`, `shift_id` filters) | **Low** | Keep with WS-2 / WS-4. |
| `resources/pos/src/shared/date-picker/StockMateDatePicker.jsx` & `ThemedSelect.jsx` | WS-7 (Theme/Controls), WS-3 (`isInvalid` props) | **Low** | Land WS-7 before or with WS-3. |
| `public/js/app.js`, `public/mix-manifest.json`, `public/js/chunks/*` | **ALL frontend workstreams** (WS-1, WS-2, WS-3, WS-4, WS-5, WS-7) | **Critical** | Compiled assets belong to the **combined** working tree; any partial branch/PR separation **requires** re-running `npm run production` on that branch so `mix-manifest.json` matches its chunk files. |

---

## 4. Migration Sequencing & Compatibility Plan

```mermaid
flowchart LR
    M0["HEAD Committed Migrations<br/>(through 2026_12_25_000002)"] --> M1["Batch A (Committed, Un-deployed):<br/>2026_12_24_000001..000005<br/>Lifecycle + FK RESTRICT + 17 Perms"]
    M1 --> M2["Batch B (Untracked, Local Batch 37):<br/>2026_12_25_100001..100005<br/>Cash Drawer Foundation + 4 Perms + Idempotency"]
    M2 --> M3["Batch C (Untracked, Unexecuted Everywhere):<br/>2026_12_26_100001<br/>Historical Cash Drawer Snapshots"]
    M1 --> M4["Batch D (Untracked, Unexecuted Everywhere):<br/>2026_12_26_200001..200002<br/>Recurring Expenses + Occurrences"]
```

1. **Strict Sequential Order:** `Batch A (2026_12_24_000001–000005)` -> `Batch B (2026_12_25_100001–100005)` -> `Batch C (2026_12_26_100001)`. `Batch D (2026_12_26_200001–200002)` has no schema dependency on Batches B/C, only on `stores`/`warehouses`/`expense_categories`/`users`/`expenses` (plus `LifecycleAuditLog` from `Batch A` at runtime).
2. **Pre-Migration Safety Checks:** Before executing `Batch A` + `Batch B` on staging/production, take a full `mysqldump` backup and run read-only orphan checks for the 43 FK pairs (`2026_12_24_000004`) and `sales_return.payment_type` (`2026_12_25_100002`).
3. **Cache Reset Requirement:** `Batch A (000005)` and `Batch B (100004)` seed `21` permissions; execute `php artisan permission:cache-reset` (or clear `www-data` file cache) after migration on single-node servers.

---

## 5. Complete Workstream Coupling & Recommended Release Boundaries

### Workstreams That MUST Be Preserved Together
1. **WS-2 (Cash Drawer) + WS-4 (Reporting & Arabic RTL PDFs) + WS-1 (`SaleLifecycleHandler` & `2026_12_24_*`):** Separating Cash Drawer from Payment/Sales/Receipt Reporting or Lifecycle reversal handlers will break `SaleAPIController`, `SaleRepository`, `SaleReturnRepository`, `DocumentDataService`, `PaymentReportQueryService`, and `SaleLifecycleHandler`.
2. **WS-7 (`StockMateDatePicker` / `ThemedSelect` `isInvalid`) before/with WS-3 (Recurring Expenses):** `RecurringExpenseFormModal.jsx` depends directly on the `isInvalid` UI props added in WS-7.
3. **Combined Frontend Build Artifacts (`app.js`, `mix-manifest.json`, `21` active chunks):** Never split compiled assets across partial branches—always regenerate via `npm run production` on each release branch/commit.

### Recommended Logical Release Sequence (Before P0 Security Remediation)

| Release Step | Included Workstreams | Pre-Release Verification Gate | Status Target |
|---|---|---|---|
| **Step 1 — RBAC & Theme/Nav Foundation** *(Optional Split)* | WS-6 (core RBAC cache + `payment-methods` owner guard, minus WS-2 perm names) + WS-7 (`StockMateDatePicker`, `ThemedSelect`, CSS) + WS-5 (Navigation Redesign, minus WS-2/WS-3 routes) | Jest nav/RBAC suites + `SettingsAdminRbacTest` + `P0RbacSqliteTest` + fresh `npm run production` | `READY` after split + rebuild |
| **Step 2 — Operations, Cash Drawer, Reporting & Lifecycle Release** *(Coupled Core)* | WS-1 (Lifecycle) + WS-2 (Cash Drawer + `CD-B-09` fix) + WS-4 (Reporting & Arabic RTL PDFs) + `Batch A/B/C` migrations | Execute `2026_12_26_100001` in isolated MySQL; run full Cash Drawer + Lifecycle MySQL concurrency tests + populated Chrome QA (POS checkout, blind close, PaymentReport, Arabic PDF) | `CONDITIONAL -> READY` |
| **Step 3 — Recurring Expenses Release** | WS-3 (`RecurringExpenses` + `Batch D` migrations) | Execute `2026_12_26_200001–200002` in isolated MySQL; run `RecurringExpensesFeatureTest` on MySQL + `recurringExpensesUi.test.js` + populated Chrome QA + queue worker smoke test | `CONDITIONAL -> READY` |
| **Step 4 — P0 Security & Financial Remediation** | P0-1, P0-2, P0-3, P0-4, P0-5 (per Phase 0 Report `06`) | Runs cleanly against committed Steps 1–3 with zero merge conflict on `SaleRepository`, `ExpenseAPIController`, `SettingAPIController`, or `routes/api.php` | Planned next phase |

> [!TIP]
> **Alternative Single-Baseline Preservation Option:** If team velocity prefers not to untangle `routes/api.php`, `asideConfig.js`, and `routes.js` across Steps 1–3 manually, preserve the entire tested working tree onto a dedicated staging integration commit/PR (after fixing `CD-B-09`, executing `2026_12_26_100001` + `200001–200002` in isolated MySQL, running populated Chrome QA, and excluding `.phpunit.result.cache` + `176` superseded chunks), and **immediately follow with P0 Security Remediation before any production deployment.**

---

## 6. Recommended Release Preparation Checklist (Awaiting User Approval)

1. **Do NOT run `git clean` or delete `public/js/chunks/`.** Wait until staging/PR creation and exclude only `.phpunit.result.cache` and the `176` unreferenced chunk files (or run a fresh `npm run production` on clean staged code).
2. **Resolve the 2 small pre-commit blockers on existing work:**
   - Fix `CD-B-09` IPv4/IPv6 validation in `CashDrawerDeviceAPIController.php:226-247`.
   - Confirm `2026_12_26_100001` and `2026_12_26_200001–200002` execute cleanly in an isolated MySQL test DB (`digital_inventory_pos_test`) cloned from `digital_inventory_pos`.
3. **Complete Pending Runtime QA:**
   - Run populated Chrome QA for Cash Drawer blind-close, Payment Report, Arabic RTL sale PDF (`include_denominations=1`), Lifecycle Approvals, and Recurring Expenses.
   - Run isolated MySQL InnoDB concurrency tests for Lifecycle Governance (`LifecycleOrchestratorService`) and Recurring Expenses (`RecurringExpenseSchedulerService`).
4. **Stage & Commit Existing Workstreams Cleanly** (Steps 1–3 above, or unified pre-P0 baseline) **only after explicit user instruction**, then begin **Phase 1 (P0 Security Hotfixes)**.
