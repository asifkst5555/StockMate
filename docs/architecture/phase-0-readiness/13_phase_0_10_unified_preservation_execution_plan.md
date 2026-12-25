# Phase 0.10 — Unified Preservation Execution Plan (Option B)

**Date:** 2026-12-25  
**Repository Root:** `/Users/macminim4/Projects/StockMate` (`main` @ `54fe961be8fef291388567d2129a595b4fdf7956`)  
**Mode:** Strictly Read-Only Planning Document (zero source/asset/DB/Git actions executed)  
**Notice:** **ALL commands, staging steps, and build/test procedures in this document are PROPOSED ONLY (`NOT EXECUTED`).**

---

## 1. Final Recommended Strategy (Unified Pre-P0 Preservation — Option B)

Adopt **two clean, atomic preservation commits** on `main` (or a preservation branch, per explicit user choice) **after** closing the remaining pre-commit verification gaps and **before** starting P0 Security & Financial Remediation (`P0-1`–`P0-5`):

1. **Commit 1 — Unified Pre-P0 Code, Migrations, Tests & Assets (`WS-1` through `WS-7`):**
   - Preserves all seven existing workstreams together (`WS-1` Lifecycle Governance, `WS-2` Cash Drawer + `CD-B-09` fix, `WS-3` Recurring Expenses, `WS-4` Reporting & Arabic RTL PDFs, `WS-5` Navigation Redesign, `WS-6` RBAC & Settings Cache Remediation, `WS-7` UI Theme & Shared Controls).
   - Eliminates `WS-3` contamination risk in intermediate builds, eliminates `HeaderAllButton.js` (`B-1`) and `SaleLifecycleHandler.php` split risks, requires zero `git add -p` hunk surgery on `routes/api.php` / `asideConfig.js` / `routes.js`, and requires zero temporary `git worktree` builds.
2. **Commit 2 — Architecture, Audit & QA Documentation:**
   - Commits all `46` verified documentation files across `docs/data-lifecycle/`, `docs/qa/` (including newly captured QA reports/screenshots), `docs/global-saas-audit/`, and `docs/architecture/phase-0-readiness/` (`01_`–`13_`).
3. **Zero Deletion Policy:** All `176` historical/superseded chunk files in `public/js/chunks/` and `.phpunit.result.cache` remain **untouched on disk** and **excluded from staging/commits**.

---

## 2. Exact Inclusion & Exclusion Scope

### 2.1 Commit 1 — Unified Code & Assets Scope (`213` Total Files = `96` Modified + `75` Untracked Non-Chunk + `42` Active Mix Chunk/License Files)

- **Tracked Modified (`96` files):**
  - **WS-1 (`9`):** `LifecycleController.php`, `LifecycleAuditLog.php`, `ApprovalWorkflowService.php`, `LifecycleAuditService.php`, `LifecycleOrchestratorService.php`, `LifecycleActionModal.jsx`, `LifecycleAuditViewer.jsx`, `lifecycleApi.js`, `LifecycleRbacAuditAndApprovalTest.php`.
  - **WS-2 (`25`):** `POSRegisterAPIController.php`, `SaleAPIController.php`, `SaleReturnAPIController.php`, `SalesPaymentAPIController.php`, `SettingAPIController.php`, `POSRegister.php`, `PaymentMethod.php`, `Sale.php`, `SaleReturn.php`, `SalesPayment.php`, `SaleRepository.php`, `SaleReturnRepository.php`, `SalesPaymentRepository.php`, `SettingRepository.php`, `SaleIdempotencyService.php`, `PosCloseRegisterDetailsModel.js`, `SaleDetails.js`, `Sales.js`, `PosSetting.js`, `PosSetting.css`, `PosMainPage.js`, `CashPaymentModel.js`, `SalePaymentSlipModal.js`, `RegisterDetailsModel.js`, `salesAction.js` *(plus the `CD-B-09` fix in `CashDrawerDeviceAPIController.php` & `CashDrawerPhaseBRemediationTest.php` once approved)*.
  - **WS-3 (`5`):** `app/Console/Kernel.php`, `ExpenseAPIController.php`, `Expense.php`, `ExpenseRepository.php`, `Expenses.js`.
  - **WS-4 (`24`):** `SaleReportExport.php`, `ReportAPIController.php`, `UniversalDocumentController.php`, `DocumentDataService.php`, `SalesReportQueryService.php`, `lang/ar/messages.php`, `lang/en/messages.php`, `resources/views/excel/all-sale-report-excel.blade.php`, `resources/views/pdf/{sale-pdf, sale-return-pdf, universal-document-pdf, ar/sale-pdf}.blade.php`, `SalePayment.js`, `RegisterReport.js`, `SaleReport.js`, `SaleReturnTab.js`, `PrintDataSales.js`, `PrintData.js`, `A4PrintLayout.jsx`, `DocumentActionMenu.jsx`, `DocumentPrintPreview.jsx`, `ThermalPrintLayout.jsx`, `UniversalPdfDownload.js`, `totalSaleReportExcel.js`.
  - **WS-5 (`16`):** `App.js`, `MasterLayout.js`, `Header.js`, `QuickJumpSearch.jsx`, `ModuleSecondaryNav.css`, `ReportsSecondaryNav.jsx`, `SettingsSecondaryNav.jsx`, `SettingsDashboardCards.jsx`, `asideMenu.js`, `asideTopSubMenuItem.js`, and `6` Jest files (`authSettingsMenuEntitlement`, `masterLayoutWhiteScreenFix`, `phase2SuperAdminUi`, `rbacSidebarAndRouteAuthorizationUi`, `sidebarMenuLabels`, `topbarStoreSwitcher`).
  - **WS-6 (`2`):** `app/Models/User.php`, `tests/Feature/P0RbacSqliteTest.php`.
  - **WS-7 (`2`):** `stockmate-theme.css`, `_sidebar.scss`.
  - **Shared Source (`11`):** `routes/api.php`, `SaleLifecycleHandler.php`, `RoleTemplateRegistry.php`, `asideConfig.js`, `routes.js`, `constants/index.js`, `locales/en.json`, `requestParam.js`, `StockMateDatePicker.jsx`, `ThemedSelect.jsx`, `HeaderAllButton.js`.
  - **Mix Entry & Manifest (`2`):** `public/js/app.js`, `public/mix-manifest.json`.
- **Untracked Non-Chunk Source, Migrations & Tests (`75` files):**
  - **WS-1 (`7`):** `ApprovalRequestDetailModal.jsx`, `AuditLogDetailModal.jsx`, `LifecycleGovernance.css`, `LifecycleJsonViewer.jsx`, `LifecyclePagination.jsx`, `lifecycleGovernanceHelpers.js`, `lifecycleGovernanceViewer.test.js`.
  - **WS-2 (`40`):** `4` controllers (`CashDrawerDeviceAPIController`, `CashDrawerShiftAPIController`, `DenominationAPIController`, `PosTerminalAPIController`), `8` models (`CashCount`, `CashCountItem`, `CashDrawerDevice`, `CashDrawerEvent`, `CashDrawerMovement`, `CurrencyDenomination`, `PosRegisterShift`, `PosRegisterTerminal`), `4` services (`CashDrawerReportService`, `CashDrawerSettingsService`, `CashDrawerShiftService`, `DenominationService`), `6` migrations (`2026_12_25_100001–100005`, `2026_12_26_100001`), `6` `components/cashDrawer/*`, `CashDrawerSettingsSection.jsx`, `cashDrawerSettings.js`, `cashPaymentAllocation.js`, `cashDrawerAction.js`, `4` CashDrawer PHPUnit + `4` CashDrawer Jest files.
  - **WS-3 (`22`):** `ProcessRecurringExpensesCommand.php`, `ProcessRecurringExpenseOccurrenceJob.php`, `RecurringExpenseAPIController.php`, `StoreRecurringExpenseRequest.php`, `UpdateRecurringExpenseRequest.php`, `RecurringExpense.php`, `RecurringExpenseOccurrence.php`, `4` `Services/RecurringExpense/*`, `2` migrations (`2026_12_26_200001–200002`), `6` `components/expense/*`, `recurringExpenseApi.js`, `RecurringExpensesFeatureTest.php`, `recurringExpensesUi.test.js`.
  - **WS-4 (`4`):** `PaymentReportExport.php`, `PaymentReportQueryService.php`, `PaymentReport.js`, `payment-report-excel.blade.php`.
  - **WS-5 (`1`):** `navigationRedesignPhase1to3.test.js`.
  - **WS-6 (`1`):** `SettingsAdminRbacTest.php`.
- **Active Mix Chunks (`42` untracked files = `21` active `.js` + `21` matching `.LICENSE.txt`):**
  - Exact filenames read dynamically from `public/mix-manifest.json` after the final `npm run production` pass (currently: `admin-app.a16b6c50.js`, `expenses.873b8754.js`, `inventory-ops.dc56d12f.js`, `lifecycle-governance.f42f0c40.js`, `people.ad84302a.js`, `products.80607c41.js`, `purchases.c6733b9f.js`, `quotations.b7789bb9.js`, `reports.0fbe9338.js`, `sales.5c16352e.js`, `settings-admin.7e8e152c.js`, `superadmin-audit.21c7bf88.js`, `superadmin-cms.66f2c2d4.js`, `superadmin-core.c035db3d.js`, `superadmin-modules.f39f74dc.js`, `superadmin-offers.b5e4f852.js`, `superadmin-plans.0bc53fdd.js`, `superadmin-settings.179630bb.js`, `superadmin-shared.eb59ccaa.js`, `superadmin-subscriptions.c81d9f94.js`, `superadmin-users.4820d9e8.js` + their `21` `.LICENSE.txt` companions; `14` other manifest chunks are already committed on `HEAD`).

### 2.2 Commit 2 — Documentation Scope (`46+` files)
- `docs/data-lifecycle/` (`4` files)
- `docs/qa/` (`22` existing files + any newly added Phase 0.10 execution QA logs/screenshots)
- `docs/global-saas-audit/` (`7` files)
- `docs/architecture/phase-0-readiness/` (`13` files: `01_`–`13_`)

### 2.3 Strictly Excluded Files (Never Stage or Delete)
- `.phpunit.result.cache` (tracked local test-runner cache — leave unstaged/uncommitted).
- `176` superseded historical files in `public/js/chunks/` (and any older hashes superseded by a final `npm run production` rebuild — leave untouched on disk, never stage, never `rm`, never `git clean`).
- Any local backups/logs/env files (`storage/app/backups/local_pre_migration/*.sql.gz`, `storage/logs/laravel.log`, `.env` — already excluded via `.gitignore`).
- Any unexpected/unexplained untracked files discovered during staging diff review (must halt staging if found).

---

## 3. Complete Pre-Commit Verification Sequence (`NOT EXECUTED`)

Execute strictly in order only after explicit user approval:

1. **Step 1 — Fix `CD-B-09` (Gate 1):**
   - Patch [CashDrawerDeviceAPIController.php:226-247](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/CashDrawerDeviceAPIController.php#L226-L247) (reject dotted-numeric invalid IPv4 like `999.999.1.1` & unwrap IPv4-mapped IPv6 `::ffff:127.0.0.1` / `::ffff:169.254.*`) + add assertions in `CashDrawerPhaseBRemediationTest.php`.
2. **Step 2 — Isolated DB & Migration Parity (Gate 2):**
   - Take archival backup of `digital_inventory_pos` (`mysqldump ... | gzip`, verify `gzip -t` + `-- Dump completed`).
   - Create/refresh disposable `digital_inventory_pos_test` clone; verify `DB_DATABASE=digital_inventory_pos_test`.
   - Run `2026_12_26_100001_add_historical_cash_drawer_snapshots.php` on `digital_inventory_pos_test` first (`PASS`), then apply to `digital_inventory_pos` (`Batch 40`).
3. **Step 3 — Partitioned Backend & Frontend Suites (Gate 3):**
   - **Lint:** `php -l` across `app routes config database tests` + ESLint on modified React files (`0` errors).
   - **SQLite `:memory:` (`G-1` `74` files + `G-2` `13` files = `87` files):** Run under `phpunit.xml` (`DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`). Confirm `87/87` pass (`0` failures).
   - **Triage `G-5` (`1` file):** Inspect `tests/Feature/ExampleTest.php` (`200` vs `302` redirect) — record disposition without mixing unrelated edits unless user approves.
   - **MySQL Serial (`G-3` `36` files -> `G-4` `29` files):** Verify `DB_DATABASE=digital_inventory_pos_test` pre/post; run `G-3` serially (`36/36` pass); run `G-4` serially (`29/29` pass), then drop & recreate `digital_inventory_pos_test`.
   - **Concurrency & Scheduler (`G-6` `3` procedures, fresh `digital_inventory_pos_test` clone per procedure):** (a) Cash Drawer parallel payment/shift concurrency; (b) Lifecycle InnoDB parallel worker contention & TOCTOU `409`; (c) Recurring Expenses `recurring-expenses:process` + `queue:work --stop-when-empty` (`0` duplicates, `generated` status verified). Drop & recreate `digital_inventory_pos_test` cleanly afterward.
   - **Full Jest (`104/104`):** `SKIP_PREFLIGHT_CHECK=true CI=true ./node_modules/.bin/react-scripts test --watchAll=false --roots resources/pos/src --testMatch "**/__tests__/**/*.test.js"`.
4. **Step 4 — Production Mix Build & Populated Chrome QA (Gate 3 continued):**
   - Run `npm run production` (`NOT EXECUTED`).
   - Run programmatic manifest parity check: confirm `public/js/app.js` and all `35` `/js/chunks/*.js` paths in `public/mix-manifest.json` exist on disk and are non-empty.
   - Run populated Headless Chrome QA (`V9`) against `digital_inventory_pos_test`-backed app instance covering Cash Drawer shift/blind close, `PaymentReport`, Arabic RTL PDF + `include_denominations=1`, Lifecycle approve/reject, Recurring Expenses, and Redesigned Sidebars (`0` console/page/HTTP `>=400` errors, screenshots saved to `docs/qa/`).

---

## 4. Failure Handling & Recovery Procedure

- **If a PHPUnit (`G-1`–`G-4`) or Jest test fails:** Do **NOT** run `git reset`, `git checkout`, or `git restore`. Inspect the failure, fix only with user approval, and re-run the affected partition + build. Existing uncommitted changes remain 100% preserved.
- **If `2026_12_26_100001` fails on `digital_inventory_pos_test`:** Drop and recreate `digital_inventory_pos_test`; fix before touching `digital_inventory_pos`.
- **If `2026_12_26_100001` fails or needs rollback on `digital_inventory_pos`:** Never restore a `.sql.gz` backup over `digital_inventory_pos` and never run blind `migrate:rollback --step=1`. Inspect `SELECT id, migration, batch FROM migrations ORDER BY id DESC LIMIT 5` first, and only roll back `--path=database/migrations/2026_12_26_100001_add_historical_cash_drawer_snapshots.php` if confirmed recorded as Batch `40`.
- **If `npm run production` fails or manifest mismatches:** Fix the JS/SCSS build issue in source and re-run `npm run production`; never manually delete files from `public/js/chunks/`.

---

## 5. Exact Git Staging, Diff Audit & Commit Procedure (`NOT EXECUTED`)

### 5.1 Staging Review & Manifest-Driven Asset Selection (Commit 1)
1. Confirm clean index before starting: `git diff --cached --name-only` is empty.
2. Stage **explicitly by pathspec** (never `git add -A` or `git add .`):
   - All `96` modified files (explicitly omitting `.phpunit.result.cache`).
   - All `75` untracked non-chunk code/migration/test files.
   - Read `public/mix-manifest.json` programmatically (`python3` / `node`) to extract all `/js/chunks/*.js` entries (`35` total), filter to those currently untracked (`21` `.js` files + matching `21` `.LICENSE.txt` files), and stage ONLY those `42` chunk/license files.
3. **Final Staged Diff Verification (Mandatory Before `git commit`):**
   - `git diff --cached --name-only` must **NOT** contain `.phpunit.result.cache`, `docs/`, `storage/`, `.env`, or any chunk absent from `public/mix-manifest.json`.
   - `git status --porcelain=v1 -uall` after staging Commit 1 must show **ONLY** `.phpunit.result.cache` (` M`), documentation files (`?? docs/...`), and the `176+` superseded `public/js/chunks/*` files (`??`) remaining unstaged.
   - Cross-check staged count (`213` = `96 + 75 + 42` if Mix hashes unchanged, or updated active chunk count if rebuild emitted new hashes).
4. **Commit 1 Message (Proposed):**
   `feat(pos): preserve lifecycle governance, cash drawer, recurring expenses, reporting, rbac & nav redesign`
5. **Commit 2 (Documentation):**
   - Explicitly stage `docs/data-lifecycle/`, `docs/qa/`, `docs/global-saas-audit/`, `docs/architecture/phase-0-readiness/`.
   - Verify `git diff --cached --name-only` contains **only** `docs/**`.
   - Commit Message (Proposed): `docs(audit): add global saas audit, qa verification & phase 0 readiness reports`
6. **Post-Commit Verification:**
   - Run `git status --porcelain=v1 -uall`: confirm **only** `.phpunit.result.cache` and the untouched `176+` historical `public/js/chunks/*` files remain unstaged/untracked, and `public/mix-manifest.json` matches committed `public/js/chunks/*` 100%.

---

## 6. Explicit Approval Gates & Final Execution Checklist

| Gate | Scope | Status |
|---|---|---|
| **Gate 1** | Approve `CD-B-09` fix in `CashDrawerDeviceAPIController.php` + regression test | **Awaiting User Approval** |
| **Gate 2** | Approve archival `digital_inventory_pos` backup + `digital_inventory_pos_test` clone + `2026_12_26_100001` migration | **Awaiting User Approval** |
| **Gate 3** | Approve running `G-1`/`G-2` (SQLite `:memory:`), `G-3`/`G-4`/`G-6` (`digital_inventory_pos_test`), `104` Jest suites, `npm run production`, manifest check, and Chrome QA (`V9`) | **Awaiting User Approval** |
| **Gate 4** | Approve staging & committing **Commit 1 (Unified Code & Assets)** and **Commit 2 (Documentation)** while preserving `.phpunit.result.cache` & historical chunks untouched | **Awaiting User Approval** |
| **Gate 5** | Authorize **Phase 1 (P0 Security & Financial Remediation `P0-1`–`P0-5`)** against clean preserved baseline | **Awaiting User Approval** |
