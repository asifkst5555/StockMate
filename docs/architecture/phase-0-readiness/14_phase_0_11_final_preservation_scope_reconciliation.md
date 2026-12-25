# Phase 0.11 — Final Preservation Scope Reconciliation

**Date:** 2026-12-25  
**Repository Root:** `/Users/macminim4/Projects/StockMate` (`main` @ `54fe961be8fef291388567d2129a595b4fdf7956`)  
**Mode:** Strictly Read-Only Reconciliation (zero source, asset, build, test, migration, DB, or Git actions executed)  
**Notice:** Phase 0.10 Option B is accepted in principle, **operational execution remains NOT YET APPROVED**.

---

## Executive Summary & Final GO / NO-GO Recommendation

- **Reconciled Working Tree Baseline:** `staged=0`, `modified=97`, `deleted=0`, `untracked_chunks=218`, `untracked_non_chunks=121`.
- **Reconciliation Totals (100% Accounted, 0 Unexplained Files):**
  - **Commit 1 (Unified Code, Migrations, Tests & Active Assets): `213` existing files** = `96` tracked modified (out of `97`) + `75` untracked non-chunk (`54` application source + `8` migrations + `13` tests) + `42` untracked active Mix chunk/license files (`21` `.js` + `21` `.LICENSE.txt`).
  - **Commit 2 (Documentation & QA Evidence): `46` existing untracked files** = `28` documentation files (`13` phase-0 readiness + `7` global SaaS audit + `8` architecture/design/implementation/release docs) + `18` QA evidence files (`4` `docs/data-lifecycle/` + `14` `docs/qa/` verification/audit/diagnostic reports). *(If additional Phase 0.11 runtime QA screenshots/reports are produced under Gate 3, they belong in Commit 2 under explicit Gate 4 review.)*
  - **Explicitly Excluded & Untouched on Disk:** `.phpunit.result.cache` (`1` tracked modified file), `176` untracked historical/superseded chunk files (`88` `.js` + `88` `.LICENSE.txt`), plus `.gitignore`-excluded environment files, runtime logs, SQL dumps, `.sql.gz` backups, and `.smb` archives.
- **GO / NO-GO Verdict:**
  - **Scope & Accounting Readiness:** **GO** — `100%` of `97` modified tracked files, `98` `mix-manifest.json` keys, `218` untracked chunk files, and `121` untracked non-chunk files are reconciled with zero orphans or unexplained files.
  - **Operational Execution Readiness:** **NO-GO pending Gate 1–4 Approvals** — Execution cannot begin until Gate 1 (`CD-B-09` fix, verified **still unapplied** in current working tree), Gate 2 (`digital_inventory_pos_test` isolation + `2026_12_26_100001` snapshot migration), Gate 3 (test/build/QA parity), and Gate 4 (explicit staging & commits) receive independent approval.

---

## 1. Tracked File Accounting (`97` Modified Tracked Files vs `96` Commit 1 Scope)

### 1.1 Exact Excluded Tracked Path & Reason
- **Excluded Tracked Modified File (`1`):** `.phpunit.result.cache`
- **Verification:** `git ls-files --error-unmatch .phpunit.result.cache` confirms it is tracked in Git (`HEAD`), while `git check-ignore -v .phpunit.result.cache` confirms it is `NOT IGNORED` (`.gitignore` ignores `/.phpunit.cache`, not `.phpunit.result.cache`).
- **Why Excluded:** `.phpunit.result.cache` is a local machine test-runner cache file updated automatically by PHPUnit runs. Committing it creates noisy merge conflicts and pollutes Commit 1. It must remain **unstaged/excluded** during Commit 1 and left untouched (`--` never `git checkout`/deleted here without separate instruction).

### 1.2 `CD-B-09` Status in Current Working Tree
- **Target Files Already Exist Untracked (`??`):**
  1. [app/Http/Controllers/API/CashDrawerDeviceAPIController.php](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/CashDrawerDeviceAPIController.php) (currently untracked #003)
  2. [tests/Feature/CashDrawerPhaseBRemediationTest.php](file:///Users/macminim4/Projects/StockMate/tests/Feature/CashDrawerPhaseBRemediationTest.php) (currently untracked #118)
- **Does the `CD-B-09` Fix Already Exist?** **NO — CONFIRMED UNAPPLIED.**
  - Direct inspection of [CashDrawerDeviceAPIController.php:200-255](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/CashDrawerDeviceAPIController.php#L200-L255) proves:
    - Lines `241-247` allow dotted-numeric invalid IPv4 addresses (e.g., `999.999.1.1`) to fail `FILTER_FLAG_IPV4` and pass `FILTER_VALIDATE_DOMAIN` + RFC hostname regex.
    - Lines `226-239` check only `::`, `::1`, and `fe80::/10` (`inet_pton` / `unpack`), omitting IPv4-mapped IPv6 literals (e.g., `::ffff:127.0.0.1`, `::ffff:169.254.169.254`).
  - Direct inspection of [CashDrawerPhaseBRemediationTest.php:909-950](file:///Users/macminim4/Projects/StockMate/tests/Feature/CashDrawerPhaseBRemediationTest.php#L909-L950) confirms existing test coverage tests `http://192.168.1.50`, `192.168.1.50; rm -rf /`, `127.0.0.1`, `localhost`, `169.254.169.254`, and `::1`, but lacks `999.999.1.1` and `::ffff:127.0.0.1` negative assertions.
- **Impact on File Counts:** Applying `CD-B-09` under Gate 1 **modifies two already-existing untracked files** rather than adding new paths, keeping Commit 1's path count (`213`) unchanged. Neither file is among the `97` tracked modified files.

### 1.3 Complete Inventory of All `97` Modified Tracked Files

| # | Tracked Modified Path | Workstream | Disposition |
|---:|---|---|---|
| 01 | `.phpunit.result.cache` | Local runner state | **EXCLUDE** |
| 02 | `app/Console/Kernel.php` | WS-3 Recurring Expenses | Commit 1 |
| 03 | `app/Exports/SaleReportExport.php` | WS-4 Reporting & RTL PDFs | Commit 1 |
| 04 | `app/Http/Controllers/API/ExpenseAPIController.php` | WS-3 Recurring Expenses | Commit 1 |
| 05 | `app/Http/Controllers/API/LifecycleController.php` | WS-1 Lifecycle Governance | Commit 1 |
| 06 | `app/Http/Controllers/API/POSRegisterAPIController.php` | WS-2 Cash Drawer | Commit 1 |
| 07 | `app/Http/Controllers/API/ReportAPIController.php` | WS-4 Reporting & RTL PDFs | Commit 1 |
| 08 | `app/Http/Controllers/API/SaleAPIController.php` | WS-2 Cash Drawer | Commit 1 |
| 09 | `app/Http/Controllers/API/SaleReturnAPIController.php` | WS-2 Cash Drawer | Commit 1 |
| 10 | `app/Http/Controllers/API/SalesPaymentAPIController.php` | WS-2 Cash Drawer | Commit 1 |
| 11 | `app/Http/Controllers/API/SettingAPIController.php` | WS-2 Cash Drawer | Commit 1 |
| 12 | `app/Http/Controllers/API/UniversalDocumentController.php` | WS-4 Reporting & RTL PDFs | Commit 1 |
| 13 | `app/Models/Expense.php` | WS-3 Recurring Expenses | Commit 1 |
| 14 | `app/Models/LifecycleAuditLog.php` | WS-1 Lifecycle Governance | Commit 1 |
| 15 | `app/Models/POSRegister.php` | WS-2 Cash Drawer | Commit 1 |
| 16 | `app/Models/PaymentMethod.php` | WS-2 Cash Drawer | Commit 1 |
| 17 | `app/Models/Sale.php` | WS-2 Cash Drawer | Commit 1 |
| 18 | `app/Models/SaleReturn.php` | WS-2 Cash Drawer | Commit 1 |
| 19 | `app/Models/SalesPayment.php` | WS-2 Cash Drawer | Commit 1 |
| 20 | `app/Models/User.php` | WS-6 RBAC & Settings Cache | Commit 1 |
| 21 | `app/Repositories/ExpenseRepository.php` | WS-3 Recurring Expenses | Commit 1 |
| 22 | `app/Repositories/SaleRepository.php` | WS-2 Cash Drawer | Commit 1 |
| 23 | `app/Repositories/SaleReturnRepository.php` | WS-2 Cash Drawer | Commit 1 |
| 24 | `app/Repositories/SalesPaymentRepository.php` | WS-2 Cash Drawer | Commit 1 |
| 25 | `app/Repositories/SettingRepository.php` | WS-2 Cash Drawer | Commit 1 |
| 26 | `app/Services/Documents/DocumentDataService.php` | WS-4 Reporting & RTL PDFs | Commit 1 |
| 27 | `app/Services/Lifecycle/ApprovalWorkflowService.php` | WS-1 Lifecycle Governance | Commit 1 |
| 28 | `app/Services/Lifecycle/Handlers/SaleLifecycleHandler.php` | Shared (WS-1 / WS-2) | Commit 1 |
| 29 | `app/Services/Lifecycle/LifecycleAuditService.php` | WS-1 Lifecycle Governance | Commit 1 |
| 30 | `app/Services/Lifecycle/LifecycleOrchestratorService.php` | WS-1 Lifecycle Governance | Commit 1 |
| 31 | `app/Services/Rbac/RoleTemplateRegistry.php` | Shared (WS-1 / WS-2 / WS-6) | Commit 1 |
| 32 | `app/Services/Reporting/SalesReportQueryService.php` | WS-4 Reporting & RTL PDFs | Commit 1 |
| 33 | `app/Services/SaleIdempotencyService.php` | WS-2 Cash Drawer | Commit 1 |
| 34 | `lang/ar/messages.php` | WS-4 Reporting & RTL PDFs | Commit 1 |
| 35 | `lang/en/messages.php` | WS-4 Reporting & RTL PDFs | Commit 1 |
| 36 | `public/js/app.js` | Shared Mix Entry Bundle | Commit 1 |
| 37 | `public/mix-manifest.json` | Shared Mix Manifest | Commit 1 |
| 38 | `resources/pos/src/App.js` | WS-5 Navigation Redesign | Commit 1 |
| 39 | `resources/pos/src/__tests__/authSettingsMenuEntitlement.test.js` | WS-5 Navigation Redesign | Commit 1 |
| 40 | `resources/pos/src/__tests__/masterLayoutWhiteScreenFix.test.js` | WS-5 Navigation Redesign | Commit 1 |
| 41 | `resources/pos/src/__tests__/phase2SuperAdminUi.test.js` | WS-5 Navigation Redesign | Commit 1 |
| 42 | `resources/pos/src/__tests__/rbacSidebarAndRouteAuthorizationUi.test.js` | WS-5 Navigation Redesign | Commit 1 |
| 43 | `resources/pos/src/__tests__/sidebarMenuLabels.test.js` | WS-5 Navigation Redesign | Commit 1 |
| 44 | `resources/pos/src/__tests__/topbarStoreSwitcher.test.js` | WS-5 Navigation Redesign | Commit 1 |
| 45 | `resources/pos/src/assets/css/stockmate-theme.css` | WS-7 UI Theme & Shared Controls | Commit 1 |
| 46 | `resources/pos/src/assets/scss/custom/pages/_sidebar.scss` | WS-7 UI Theme & Shared Controls | Commit 1 |
| 47 | `resources/pos/src/components/MasterLayout.js` | WS-5 Navigation Redesign | Commit 1 |
| 48 | `resources/pos/src/components/expense/Expenses.js` | WS-3 Recurring Expenses | Commit 1 |
| 49 | `resources/pos/src/components/header/Header.js` | WS-5 Navigation Redesign | Commit 1 |
| 50 | `resources/pos/src/components/header/QuickJumpSearch.jsx` | WS-5 Navigation Redesign | Commit 1 |
| 51 | `resources/pos/src/components/navigation/ModuleSecondaryNav.css` | WS-5 Navigation Redesign | Commit 1 |
| 52 | `resources/pos/src/components/navigation/ReportsSecondaryNav.jsx` | WS-5 Navigation Redesign | Commit 1 |
| 53 | `resources/pos/src/components/navigation/SettingsSecondaryNav.jsx` | WS-5 Navigation Redesign | Commit 1 |
| 54 | `resources/pos/src/components/posRegister/PosCloseRegisterDetailsModel.js` | WS-2 Cash Drawer | Commit 1 |
| 55 | `resources/pos/src/components/report/customer-report/customer-tab/SalePayment.js` | WS-4 Reporting & RTL PDFs | Commit 1 |
| 56 | `resources/pos/src/components/report/registerReport/RegisterReport.js` | WS-4 Reporting & RTL PDFs | Commit 1 |
| 57 | `resources/pos/src/components/report/saleReport/SaleReport.js` | WS-4 Reporting & RTL PDFs | Commit 1 |
| 58 | `resources/pos/src/components/report/warehouseReport/SaleReturnTab.js` | WS-4 Reporting & RTL PDFs | Commit 1 |
| 59 | `resources/pos/src/components/sales/PrintDataSales.js` | WS-4 Reporting & RTL PDFs | Commit 1 |
| 60 | `resources/pos/src/components/sales/SaleDetails.js` | WS-2 Cash Drawer | Commit 1 |
| 61 | `resources/pos/src/components/sales/Sales.js` | WS-2 Cash Drawer | Commit 1 |
| 62 | `resources/pos/src/components/settings/PosSetting.css` | WS-2 Cash Drawer | Commit 1 |
| 63 | `resources/pos/src/components/settings/PosSetting.js` | WS-2 Cash Drawer | Commit 1 |
| 64 | `resources/pos/src/components/settings/SettingsDashboardCards.jsx` | WS-5 Navigation Redesign | Commit 1 |
| 65 | `resources/pos/src/components/sidebar/asideMenu.js` | WS-5 Navigation Redesign | Commit 1 |
| 66 | `resources/pos/src/components/sidebar/asideTopSubMenuItem.js` | WS-5 Navigation Redesign | Commit 1 |
| 67 | `resources/pos/src/config/asideConfig.js` | Shared (WS-1 / WS-3 / WS-4 / WS-5) | Commit 1 |
| 68 | `resources/pos/src/constants/index.js` | Shared (WS-2 / WS-4 / WS-5) | Commit 1 |
| 69 | `resources/pos/src/frontend/components/PosMainPage.js` | WS-2 Cash Drawer | Commit 1 |
| 70 | `resources/pos/src/frontend/components/cart-product/paymentModel/CashPaymentModel.js` | WS-2 Cash Drawer | Commit 1 |
| 71 | `resources/pos/src/frontend/components/header/HeaderAllButton.js` | Shared (WS-2 / WS-5) | Commit 1 |
| 72 | `resources/pos/src/frontend/components/paymentSlipModal/SalePaymentSlipModal.js` | WS-2 Cash Drawer | Commit 1 |
| 73 | `resources/pos/src/frontend/components/printModal/PrintData.js` | WS-4 Reporting & RTL PDFs | Commit 1 |
| 74 | `resources/pos/src/frontend/components/register-detailsModal/RegisterDetailsModel.js` | WS-2 Cash Drawer | Commit 1 |
| 75 | `resources/pos/src/locales/en.json` | Shared (WS-2 / WS-4 / WS-5) | Commit 1 |
| 76 | `resources/pos/src/routes.js` | Shared (WS-1 / WS-3 / WS-4 / WS-5) | Commit 1 |
| 77 | `resources/pos/src/shared/date-picker/StockMateDatePicker.jsx` | Shared (WS-4 / WS-7) | Commit 1 |
| 78 | `resources/pos/src/shared/documents/A4PrintLayout.jsx` | WS-4 Reporting & RTL PDFs | Commit 1 |
| 79 | `resources/pos/src/shared/documents/DocumentActionMenu.jsx` | WS-4 Reporting & RTL PDFs | Commit 1 |
| 80 | `resources/pos/src/shared/documents/DocumentPrintPreview.jsx` | WS-4 Reporting & RTL PDFs | Commit 1 |
| 81 | `resources/pos/src/shared/documents/ThermalPrintLayout.jsx` | WS-4 Reporting & RTL PDFs | Commit 1 |
| 82 | `resources/pos/src/shared/documents/UniversalPdfDownload.js` | WS-4 Reporting & RTL PDFs | Commit 1 |
| 83 | `resources/pos/src/shared/lifecycle/LifecycleActionModal.jsx` | WS-1 Lifecycle Governance | Commit 1 |
| 84 | `resources/pos/src/shared/lifecycle/LifecycleAuditViewer.jsx` | WS-1 Lifecycle Governance | Commit 1 |
| 85 | `resources/pos/src/shared/lifecycle/lifecycleApi.js` | WS-1 Lifecycle Governance | Commit 1 |
| 86 | `resources/pos/src/shared/requestParam.js` | Shared (WS-2 / WS-4) | Commit 1 |
| 87 | `resources/pos/src/shared/select/ThemedSelect.jsx` | Shared (WS-4 / WS-7) | Commit 1 |
| 88 | `resources/pos/src/store/action/salesAction.js` | WS-2 Cash Drawer | Commit 1 |
| 89 | `resources/pos/src/store/action/totalSaleReportExcel.js` | WS-4 Reporting & RTL PDFs | Commit 1 |
| 90 | `resources/views/excel/all-sale-report-excel.blade.php` | WS-4 Reporting & RTL PDFs | Commit 1 |
| 91 | `resources/views/pdf/ar/sale-pdf.blade.php` | WS-4 Reporting & RTL PDFs | Commit 1 |
| 92 | `resources/views/pdf/sale-pdf.blade.php` | WS-4 Reporting & RTL PDFs | Commit 1 |
| 93 | `resources/views/pdf/sale-return-pdf.blade.php` | WS-4 Reporting & RTL PDFs | Commit 1 |
| 94 | `resources/views/pdf/universal-document-pdf.blade.php` | WS-4 Reporting & RTL PDFs | Commit 1 |
| 95 | `routes/api.php` | Shared (WS-1 / WS-2 / WS-3 / WS-4) | Commit 1 |
| 96 | `tests/Feature/Lifecycle/LifecycleRbacAuditAndApprovalTest.php` | WS-1 Lifecycle Governance | Commit 1 |
| 97 | `tests/Feature/P0RbacSqliteTest.php` | WS-6 RBAC & Settings Cache | Commit 1 |

**Tracked Totals:** `97` modified total `- 1` excluded (`.phpunit.result.cache`) = **`96` Commit 1 files**.

---

## 2. Mix Asset Accounting (`public/mix-manifest.json` & `public/js/chunks/`)

### 2.1 Reconciliation Summary
Inspecting [public/mix-manifest.json](file:///Users/macminim4/Projects/StockMate/public/mix-manifest.json) shows **`98` total keys**:
- **`61` Non-JS Image Assets** (`/images/*`): all `61` exist on disk and are `COMMITTED` on `HEAD` (`0` modified, `0` untracked).
- **`37` JavaScript Manifest Entries:**
  - `1` Mix entry bundle (`public/js/app.js` -> `MODIFIED`; matching `public/js/app.js.LICENSE.txt` is `COMMITTED` unmodified).
  - `1` custom JS file (`public/assets/js/custom/custom.js` -> `COMMITTED`, no `.LICENSE.txt`).
  - `35` code-split chunks (`public/js/chunks/*.js`):
    - **`14` `COMMITTED` on `HEAD` (`unmodified`):** their source modules were not altered in `WS-1`–`WS-7`, so webpack produced identical content hashes to `HEAD`. `5` of these have committed `.LICENSE.txt` companions and `9` (`superadmin-app` + `8` `locale-*` bundles) do not emit `.LICENSE.txt` files.
    - **`21` `UNTRACKED` active JS chunks (`21` `.js` + `21` `.LICENSE.txt` = `42` untracked active files):** their bundle hashes changed because `WS-1`–`WS-7` modified shared or chunk-specific React/SCSS/locale code.

### 2.2 Complete Inventory of All `37` JS Manifest Entries & License Files

| # | Manifest Key | Disk Path | JS Git Status | `.LICENSE.txt` Status | Commit 1 Action |
|---:|---|---|---|---|---|
| 01 | `/js/app.js` | `public/js/app.js` | `MODIFIED` | `COMMITTED` (unmodified) | Stage JS (`app.js` #36 above) |
| 02 | `/assets/js/custom/custom.js` | `public/assets/js/custom/custom.js` | `COMMITTED` | `NONE` | Already on `HEAD` |
| 03 | `/js/chunks/admin-app.a16b6c50.js` | `public/js/chunks/admin-app.a16b6c50.js` | `UNTRACKED` | `UNTRACKED` | Stage JS + `.LICENSE.txt` |
| 04 | `/js/chunks/superadmin-app.5e4eec72.js` | `public/js/chunks/superadmin-app.5e4eec72.js` | `COMMITTED` | `NONE` | Already on `HEAD` |
| 05 | `/js/chunks/locale-ar.51304985.js` | `public/js/chunks/locale-ar.51304985.js` | `COMMITTED` | `NONE` | Already on `HEAD` |
| 06 | `/js/chunks/locale-bn.942d0ba7.js` | `public/js/chunks/locale-bn.942d0ba7.js` | `COMMITTED` | `NONE` | Already on `HEAD` |
| 07 | `/js/chunks/locale-cn.59c05070.js` | `public/js/chunks/locale-cn.59c05070.js` | `COMMITTED` | `NONE` | Already on `HEAD` |
| 08 | `/js/chunks/locale-fr.ccc256db.js` | `public/js/chunks/locale-fr.ccc256db.js` | `COMMITTED` | `NONE` | Already on `HEAD` |
| 09 | `/js/chunks/locale-gr.eca25df1.js` | `public/js/chunks/locale-gr.eca25df1.js` | `COMMITTED` | `NONE` | Already on `HEAD` |
| 10 | `/js/chunks/locale-sp.993416d0.js` | `public/js/chunks/locale-sp.993416d0.js` | `COMMITTED` | `NONE` | Already on `HEAD` |
| 11 | `/js/chunks/locale-tr.d05e6fa7.js` | `public/js/chunks/locale-tr.d05e6fa7.js` | `COMMITTED` | `NONE` | Already on `HEAD` |
| 12 | `/js/chunks/locale-vi.6e4c5c6b.js` | `public/js/chunks/locale-vi.6e4c5c6b.js` | `COMMITTED` | `NONE` | Already on `HEAD` |
| 13 | `/js/chunks/dashboard.d3c47d83.js` | `public/js/chunks/dashboard.d3c47d83.js` | `COMMITTED` | `COMMITTED` | Already on `HEAD` |
| 14 | `/js/chunks/products.80607c41.js` | `public/js/chunks/products.80607c41.js` | `UNTRACKED` | `UNTRACKED` | Stage JS + `.LICENSE.txt` |
| 15 | `/js/chunks/settings-admin.7e8e152c.js` | `public/js/chunks/settings-admin.7e8e152c.js` | `UNTRACKED` | `UNTRACKED` | Stage JS + `.LICENSE.txt` |
| 16 | `/js/chunks/inventory-ops.dc56d12f.js` | `public/js/chunks/inventory-ops.dc56d12f.js` | `UNTRACKED` | `UNTRACKED` | Stage JS + `.LICENSE.txt` |
| 17 | `/js/chunks/people.ad84302a.js` | `public/js/chunks/people.ad84302a.js` | `UNTRACKED` | `UNTRACKED` | Stage JS + `.LICENSE.txt` |
| 18 | `/js/chunks/store-backup.1c882e23.js` | `public/js/chunks/store-backup.1c882e23.js` | `COMMITTED` | `COMMITTED` | Already on `HEAD` |
| 19 | `/js/chunks/lifecycle-governance.f42f0c40.js` | `public/js/chunks/lifecycle-governance.f42f0c40.js` | `UNTRACKED` | `UNTRACKED` | Stage JS + `.LICENSE.txt` |
| 20 | `/js/chunks/expenses.873b8754.js` | `public/js/chunks/expenses.873b8754.js` | `UNTRACKED` | `UNTRACKED` | Stage JS + `.LICENSE.txt` |
| 21 | `/js/chunks/purchases.c6733b9f.js` | `public/js/chunks/purchases.c6733b9f.js` | `UNTRACKED` | `UNTRACKED` | Stage JS + `.LICENSE.txt` |
| 22 | `/js/chunks/sales.5c16352e.js` | `public/js/chunks/sales.5c16352e.js` | `UNTRACKED` | `UNTRACKED` | Stage JS + `.LICENSE.txt` |
| 23 | `/js/chunks/reports.0fbe9338.js` | `public/js/chunks/reports.0fbe9338.js` | `UNTRACKED` | `UNTRACKED` | Stage JS + `.LICENSE.txt` |
| 24 | `/js/chunks/import-export.9e494f99.js` | `public/js/chunks/import-export.9e494f99.js` | `COMMITTED` | `COMMITTED` | Already on `HEAD` |
| 25 | `/js/chunks/email-templates.026c38f2.js` | `public/js/chunks/email-templates.026c38f2.js` | `COMMITTED` | `COMMITTED` | Already on `HEAD` |
| 26 | `/js/chunks/quotations.b7789bb9.js` | `public/js/chunks/quotations.b7789bb9.js` | `UNTRACKED` | `UNTRACKED` | Stage JS + `.LICENSE.txt` |
| 27 | `/js/chunks/superadmin-settings.179630bb.js` | `public/js/chunks/superadmin-settings.179630bb.js` | `UNTRACKED` | `UNTRACKED` | Stage JS + `.LICENSE.txt` |
| 28 | `/js/chunks/subscription-portal.040bb255.js` | `public/js/chunks/subscription-portal.040bb255.js` | `COMMITTED` | `COMMITTED` | Already on `HEAD` |
| 29 | `/js/chunks/superadmin-core.c035db3d.js` | `public/js/chunks/superadmin-core.c035db3d.js` | `UNTRACKED` | `UNTRACKED` | Stage JS + `.LICENSE.txt` |
| 30 | `/js/chunks/superadmin-users.4820d9e8.js` | `public/js/chunks/superadmin-users.4820d9e8.js` | `UNTRACKED` | `UNTRACKED` | Stage JS + `.LICENSE.txt` |
| 31 | `/js/chunks/superadmin-subscriptions.c81d9f94.js` | `public/js/chunks/superadmin-subscriptions.c81d9f94.js` | `UNTRACKED` | `UNTRACKED` | Stage JS + `.LICENSE.txt` |
| 32 | `/js/chunks/superadmin-plans.0bc53fdd.js` | `public/js/chunks/superadmin-plans.0bc53fdd.js` | `UNTRACKED` | `UNTRACKED` | Stage JS + `.LICENSE.txt` |
| 33 | `/js/chunks/superadmin-offers.b5e4f852.js` | `public/js/chunks/superadmin-offers.b5e4f852.js` | `UNTRACKED` | `UNTRACKED` | Stage JS + `.LICENSE.txt` |
| 34 | `/js/chunks/superadmin-audit.21c7bf88.js` | `public/js/chunks/superadmin-audit.21c7bf88.js` | `UNTRACKED` | `UNTRACKED` | Stage JS + `.LICENSE.txt` |
| 35 | `/js/chunks/superadmin-modules.f39f74dc.js` | `public/js/chunks/superadmin-modules.f39f74dc.js` | `UNTRACKED` | `UNTRACKED` | Stage JS + `.LICENSE.txt` |
| 36 | `/js/chunks/superadmin-cms.66f2c2d4.js` | `public/js/chunks/superadmin-cms.66f2c2d4.js` | `UNTRACKED` | `UNTRACKED` | Stage JS + `.LICENSE.txt` |
| 37 | `/js/chunks/superadmin-shared.eb59ccaa.js` | `public/js/chunks/superadmin-shared.eb59ccaa.js` | `UNTRACKED` | `UNTRACKED` | Stage JS + `.LICENSE.txt` |

### 2.3 Disk Inventory of `public/js/chunks/` (`379` Total Files)
- **Tracked on `HEAD` (`161` files):** `14` active manifest `.js` + `5` active manifest `.LICENSE.txt` + `142` older historical files already committed in Git history.
- **Untracked (`218` files):**
  - **`42` Active Manifest Files (STAGE IN COMMIT 1):** the `21` untracked `.js` files + `21` matching `.LICENSE.txt` files listed in rows 03, 14–17, 19–23, 26–27, 29–37 above.
  - **`176` Superseded Historical Files (DO NOT STAGE, DO NOT DELETE):** `88` `.js` + `88` `.LICENSE.txt` from intermediate working-tree builds across `admin-app` (`18`), `expenses` (`12`), `reports` (`8`), `sales` (`6`), `inventory-ops`/`lifecycle-governance`/`products`/`purchases`/`quotations` (`4` each), `people` (`2`), and `settings-admin` + `10` `superadmin-*` chunks (`10` each).
  - **Note on Gate 3 Rebuild:** Running `npm run production` under Gate 3 only changes chunk hashes if Gate 1 edits JS/SCSS (Gate 1 touches PHP controller + PHP test only). Regardless, Commit 1 staging under Gate 4 must resolve active chunk filenames **programmatically from `public/mix-manifest.json`** at staging time.

---

## 3. Non-Chunk Untracked File Accounting (`121` Files)

### 3.1 Classification Breakdown
- **Application source:** `54` -> **Commit 1** (`app/` controllers, requests, commands, jobs, models, services, exports; `resources/pos/src/` components, shared modules, actions; `resources/views/excel/`)
- **Migration:** `8` -> **Commit 1** (`6` Cash Drawer `2026_12_25_100001–100005` + `2026_12_26_100001`; `2` Recurring Expenses `2026_12_26_200001–200002`)
- **Test:** `13` -> **Commit 1** (`7` Jest `.test.js` files + `6` PHPUnit `.php` files)
- **Documentation:** `28` -> **Commit 2** (`13` Phase 0 readiness reports + `7` Global SaaS Audit reports + `8` architecture/design/implementation/release/safety docs under `docs/qa/`)
- **QA evidence:** `18` -> **Commit 2** (`4` `docs/data-lifecycle/` CI/PR/QA verification reports + `14` `docs/qa/` audit/re-audit/QA/migration-execution/diagnostic verification reports)
- **Other / Unexplained:** **`0`** (all `121` files are accounted for; `0` files excluded in this group)

*(Arithmetic check: `54 + 8 + 13 = 75` Commit 1 untracked non-chunk files; `28 + 18 = 46` Commit 2 documentation/QA files; `75 + 46 = 121`.)*

### 3.2 Complete Inventory of All `121` Untracked Non-Chunk Files

| # | Path | Category | Workstream | Target |
|---:|---|---|---|---|
| 001 | `app/Console/Commands/ProcessRecurringExpensesCommand.php` | Application source | WS-3 | Commit 1 |
| 002 | `app/Exports/PaymentReportExport.php` | Application source | WS-4 | Commit 1 |
| 003 | `app/Http/Controllers/API/CashDrawerDeviceAPIController.php` | Application source | WS-2 | Commit 1 |
| 004 | `app/Http/Controllers/API/CashDrawerShiftAPIController.php` | Application source | WS-2 | Commit 1 |
| 005 | `app/Http/Controllers/API/DenominationAPIController.php` | Application source | WS-2 | Commit 1 |
| 006 | `app/Http/Controllers/API/PosTerminalAPIController.php` | Application source | WS-2 | Commit 1 |
| 007 | `app/Http/Controllers/API/RecurringExpenseAPIController.php` | Application source | WS-3 | Commit 1 |
| 008 | `app/Http/Requests/StoreRecurringExpenseRequest.php` | Application source | WS-3 | Commit 1 |
| 009 | `app/Http/Requests/UpdateRecurringExpenseRequest.php` | Application source | WS-3 | Commit 1 |
| 010 | `app/Jobs/ProcessRecurringExpenseOccurrenceJob.php` | Application source | WS-3 | Commit 1 |
| 011 | `app/Models/CashCount.php` | Application source | WS-2 | Commit 1 |
| 012 | `app/Models/CashCountItem.php` | Application source | WS-2 | Commit 1 |
| 013 | `app/Models/CashDrawerDevice.php` | Application source | WS-2 | Commit 1 |
| 014 | `app/Models/CashDrawerEvent.php` | Application source | WS-2 | Commit 1 |
| 015 | `app/Models/CashDrawerMovement.php` | Application source | WS-2 | Commit 1 |
| 016 | `app/Models/CurrencyDenomination.php` | Application source | WS-2 | Commit 1 |
| 017 | `app/Models/PosRegisterShift.php` | Application source | WS-2 | Commit 1 |
| 018 | `app/Models/PosRegisterTerminal.php` | Application source | WS-2 | Commit 1 |
| 019 | `app/Models/RecurringExpense.php` | Application source | WS-3 | Commit 1 |
| 020 | `app/Models/RecurringExpenseOccurrence.php` | Application source | WS-3 | Commit 1 |
| 021 | `app/Services/CashDrawer/CashDrawerReportService.php` | Application source | WS-2 | Commit 1 |
| 022 | `app/Services/CashDrawer/CashDrawerSettingsService.php` | Application source | WS-2 | Commit 1 |
| 023 | `app/Services/CashDrawer/CashDrawerShiftService.php` | Application source | WS-2 | Commit 1 |
| 024 | `app/Services/CashDrawer/DenominationService.php` | Application source | WS-2 | Commit 1 |
| 025 | `app/Services/RecurringExpense/RecurringExpenseExecutionService.php` | Application source | WS-3 | Commit 1 |
| 026 | `app/Services/RecurringExpense/RecurringExpenseScheduleCalculator.php` | Application source | WS-3 | Commit 1 |
| 027 | `app/Services/RecurringExpense/RecurringExpenseSchedulerService.php` | Application source | WS-3 | Commit 1 |
| 028 | `app/Services/RecurringExpense/RecurringExpenseService.php` | Application source | WS-3 | Commit 1 |
| 029 | `app/Services/Reporting/PaymentReportQueryService.php` | Application source | WS-4 | Commit 1 |
| 030 | `database/migrations/2026_12_25_100001_create_cash_drawer_foundation_tables.php` | Migration | WS-2 | Commit 1 |
| 031 | `database/migrations/2026_12_25_100002_add_cash_drawer_columns_to_existing_tables.php` | Migration | WS-2 | Commit 1 |
| 032 | `database/migrations/2026_12_25_100003_seed_default_currency_denominations.php` | Migration | WS-2 | Commit 1 |
| 033 | `database/migrations/2026_12_25_100004_seed_cash_drawer_permissions.php` | Migration | WS-2 | Commit 1 |
| 034 | `database/migrations/2026_12_25_100005_add_idempotency_to_cash_drawer_events.php` | Migration | WS-2 | Commit 1 |
| 035 | `database/migrations/2026_12_26_100001_add_historical_cash_drawer_snapshots.php` | Migration | WS-2 | Commit 1 |
| 036 | `database/migrations/2026_12_26_200001_create_recurring_expenses_table.php` | Migration | WS-3 | Commit 1 |
| 037 | `database/migrations/2026_12_26_200002_create_recurring_expense_occurrences_table.php` | Migration | WS-3 | Commit 1 |
| 038 | `docs/architecture/phase-0-readiness/01_current_repository_baseline.md` | Documentation | Phase 0 | Commit 2 |
| 039 | `docs/architecture/phase-0-readiness/02_findings_validation_matrix.md` | Documentation | Phase 0 | Commit 2 |
| 040 | `docs/architecture/phase-0-readiness/03_security_and_financial_risk_assessment.md` | Documentation | Phase 0 | Commit 2 |
| 041 | `docs/architecture/phase-0-readiness/04_subscription_rbac_and_saas_readiness.md` | Documentation | Phase 0 | Commit 2 |
| 042 | `docs/architecture/phase-0-readiness/05_migration_and_test_readiness.md` | Documentation | Phase 0 | Commit 2 |
| 043 | `docs/architecture/phase-0-readiness/06_final_implementation_readiness_plan.md` | Documentation | Phase 0 | Commit 2 |
| 044 | `docs/architecture/phase-0-readiness/07_workstream_preservation_and_release_plan.md` | Documentation | Phase 0 | Commit 2 |
| 045 | `docs/architecture/phase-0-readiness/08_final_preservation_and_evidence_reconciliation.md` | Documentation | Phase 0 | Commit 2 |
| 046 | `docs/architecture/phase-0-readiness/09_phase_0_7_controlled_verification_and_preservation_plan.md` | Documentation | Phase 0 | Commit 2 |
| 047 | `docs/architecture/phase-0-readiness/10_phase_0_7_independent_plan_review.md` | Documentation | Phase 0 | Commit 2 |
| 048 | `docs/architecture/phase-0-readiness/11_phase_0_8_execution_readiness_checklist.md` | Documentation | Phase 0 | Commit 2 |
| 049 | `docs/architecture/phase-0-readiness/12_phase_0_9_test_partition_and_build_atomicity_audit.md` | Documentation | Phase 0 | Commit 2 |
| 050 | `docs/architecture/phase-0-readiness/13_phase_0_10_unified_preservation_execution_plan.md` | Documentation | Phase 0 | Commit 2 |
| 051 | `docs/data-lifecycle/CI_RUN_34_FAILURE_ANALYSIS.md` | QA evidence | WS-1 / CI | Commit 2 |
| 052 | `docs/data-lifecycle/POST_DEPLOYMENT_MANUAL_QA_REPORT.md` | QA evidence | WS-1 | Commit 2 |
| 053 | `docs/data-lifecycle/PRODUCTION_AUTHENTICATED_BROWSER_QA_REPORT.md` | QA evidence | WS-1 | Commit 2 |
| 054 | `docs/data-lifecycle/PR_20_POST_MERGE_VERIFICATION.md` | QA evidence | WS-1 | Commit 2 |
| 055 | `docs/global-saas-audit/01_executive_audit_report.md` | Documentation | Global Audit | Commit 2 |
| 056 | `docs/global-saas-audit/02_complete_system_inventory.md` | Documentation | Global Audit | Commit 2 |
| 057 | `docs/global-saas-audit/03_super_admin_and_rbac_blueprint.md` | Documentation | Global Audit | Commit 2 |
| 058 | `docs/global-saas-audit/04_subscription_and_entitlement_blueprint.md` | Documentation | Global Audit | Commit 2 |
| 059 | `docs/global-saas-audit/05_security_and_tenant_isolation_report.md` | Documentation | Global Audit | Commit 2 |
| 060 | `docs/global-saas-audit/06_implementation_roadmap.md` | Documentation | Global Audit | Commit 2 |
| 061 | `docs/global-saas-audit/07_evidence_and_verification_register.md` | Documentation | Global Audit | Commit 2 |
| 062 | `docs/qa/STOCKMATE_CASH_DRAWER_ARCHITECTURE_AUDIT.md` | Documentation | WS-2 | Commit 2 |
| 063 | `docs/qa/STOCKMATE_CASH_DRAWER_FINAL_AUDIT_REMEDIATION_REPORT.md` | Documentation | WS-2 | Commit 2 |
| 064 | `docs/qa/STOCKMATE_CASH_DRAWER_FINAL_REMEDIATION_INDEPENDENT_REAUDIT.md` | QA evidence | WS-2 | Commit 2 |
| 065 | `docs/qa/STOCKMATE_CASH_DRAWER_FINANCIAL_RESEARCH_AND_DESIGN.md` | Documentation | WS-2 | Commit 2 |
| 066 | `docs/qa/STOCKMATE_CASH_DRAWER_PHASE_B_FINAL_AUDIT.md` | QA evidence | WS-2 | Commit 2 |
| 067 | `docs/qa/STOCKMATE_CASH_DRAWER_PHASE_B_FINAL_INDEPENDENT_REAUDIT.md` | QA evidence | WS-2 | Commit 2 |
| 068 | `docs/qa/STOCKMATE_CASH_DRAWER_PHASE_B_REMEDIATION_REPORT.md` | Documentation | WS-2 | Commit 2 |
| 069 | `docs/qa/STOCKMATE_CASH_DRAWER_REPORTING_ARCHITECTURE_AUDIT.md` | QA evidence | WS-4 / WS-2 | Commit 2 |
| 070 | `docs/qa/STOCKMATE_CASH_DRAWER_REPORTING_FINAL_INDEPENDENT_AUDIT.md` | QA evidence | WS-4 / WS-2 | Commit 2 |
| 071 | `docs/qa/STOCKMATE_CASH_DRAWER_REPORTING_IMPLEMENTATION_REPORT.md` | Documentation | WS-4 / WS-2 | Commit 2 |
| 072 | `docs/qa/STOCKMATE_CASH_DRAWER_REPORTING_QA_REPORT.md` | QA evidence | WS-4 / WS-2 | Commit 2 |
| 073 | `docs/qa/STOCKMATE_CONSOLIDATED_RELEASE_AND_DEPLOYMENT_REPORT.md` | Documentation | Shared Release | Commit 2 |
| 074 | `docs/qa/STOCKMATE_CURRENCY_DENOMINATION_DATABASE_DIAGNOSTIC.md` | QA evidence | WS-2 | Commit 2 |
| 075 | `docs/qa/STOCKMATE_DATA_LIFECYCLE_GOVERNANCE_INDEPENDENT_AUDIT.md` | QA evidence | WS-1 | Commit 2 |
| 076 | `docs/qa/STOCKMATE_GIT_SAFETY_SNAPSHOT_2026_12_25.md` | QA evidence | Preservation | Commit 2 |
| 077 | `docs/qa/STOCKMATE_LOCAL_CASH_DRAWER_MIGRATION_EXECUTION_REPORT.md` | QA evidence | WS-2 | Commit 2 |
| 078 | `docs/qa/STOCKMATE_MIGRATION_DATA_PRESERVATION_VERIFICATION.md` | QA evidence | WS-2 | Commit 2 |
| 079 | `docs/qa/STOCKMATE_PENDING_MIGRATIONS_SAFETY_REVIEW.md` | Documentation | Shared / DB | Commit 2 |
| 080 | `docs/qa/STOCKMATE_PRE_MIGRATION_BACKUP_VERIFICATION.md` | QA evidence | WS-2 | Commit 2 |
| 081 | `docs/qa/STOCKMATE_PROPOSED_NAVIGATION_DESIGN.md` | Documentation | WS-5 | Commit 2 |
| 082 | `docs/qa/STOCKMATE_RECURRING_EXPENSES_ARCHITECTURE_REPORT.md` | Documentation | WS-3 | Commit 2 |
| 083 | `docs/qa/STOCKMATE_SIDEBAR_NAVIGATION_UX_AUDIT_REPORT.md` | QA evidence | WS-5 | Commit 2 |
| 084 | `resources/pos/src/__tests__/cashDrawerFinalAuditRemediation.test.js` | Test | WS-2 | Commit 1 |
| 085 | `resources/pos/src/__tests__/cashDrawerPhaseA.test.js` | Test | WS-2 | Commit 1 |
| 086 | `resources/pos/src/__tests__/cashDrawerPhaseB.test.js` | Test | WS-2 | Commit 1 |
| 087 | `resources/pos/src/__tests__/cashDrawerReportingIntegration.test.js` | Test | WS-2 / WS-4 | Commit 1 |
| 088 | `resources/pos/src/__tests__/lifecycleGovernanceViewer.test.js` | Test | WS-1 | Commit 1 |
| 089 | `resources/pos/src/__tests__/navigationRedesignPhase1to3.test.js` | Test | WS-5 | Commit 1 |
| 090 | `resources/pos/src/__tests__/recurringExpensesUi.test.js` | Test | WS-3 | Commit 1 |
| 091 | `resources/pos/src/components/cashDrawer/CashDrawer.css` | Application source | WS-2 | Commit 1 |
| 092 | `resources/pos/src/components/cashDrawer/CashInOutModal.jsx` | Application source | WS-2 | Commit 1 |
| 093 | `resources/pos/src/components/cashDrawer/DenominationCounter.jsx` | Application source | WS-2 | Commit 1 |
| 094 | `resources/pos/src/components/cashDrawer/ShiftClosingModal.jsx` | Application source | WS-2 | Commit 1 |
| 095 | `resources/pos/src/components/cashDrawer/ShiftOpeningModal.jsx` | Application source | WS-2 | Commit 1 |
| 096 | `resources/pos/src/components/cashDrawer/ShiftReconciliationView.jsx` | Application source | WS-2 | Commit 1 |
| 097 | `resources/pos/src/components/expense/ExpensesSecondaryNav.jsx` | Application source | WS-3 | Commit 1 |
| 098 | `resources/pos/src/components/expense/RecurringExpenseDetailModal.jsx` | Application source | WS-3 | Commit 1 |
| 099 | `resources/pos/src/components/expense/RecurringExpenseFormModal.jsx` | Application source | WS-3 | Commit 1 |
| 100 | `resources/pos/src/components/expense/RecurringExpenseHistory.jsx` | Application source | WS-3 | Commit 1 |
| 101 | `resources/pos/src/components/expense/RecurringExpenses.css` | Application source | WS-3 | Commit 1 |
| 102 | `resources/pos/src/components/expense/RecurringExpenses.jsx` | Application source | WS-3 | Commit 1 |
| 103 | `resources/pos/src/components/report/paymentReport/PaymentReport.js` | Application source | WS-4 | Commit 1 |
| 104 | `resources/pos/src/components/settings/CashDrawerSettingsSection.jsx` | Application source | WS-2 | Commit 1 |
| 105 | `resources/pos/src/frontend/shared/cashDrawerSettings.js` | Application source | WS-2 | Commit 1 |
| 106 | `resources/pos/src/frontend/shared/cashPaymentAllocation.js` | Application source | WS-2 | Commit 1 |
| 107 | `resources/pos/src/shared/lifecycle/ApprovalRequestDetailModal.jsx` | Application source | WS-1 | Commit 1 |
| 108 | `resources/pos/src/shared/lifecycle/AuditLogDetailModal.jsx` | Application source | WS-1 | Commit 1 |
| 109 | `resources/pos/src/shared/lifecycle/LifecycleGovernance.css` | Application source | WS-1 | Commit 1 |
| 110 | `resources/pos/src/shared/lifecycle/LifecycleJsonViewer.jsx` | Application source | WS-1 | Commit 1 |
| 111 | `resources/pos/src/shared/lifecycle/LifecyclePagination.jsx` | Application source | WS-1 | Commit 1 |
| 112 | `resources/pos/src/shared/lifecycle/lifecycleGovernanceHelpers.js` | Application source | WS-1 | Commit 1 |
| 113 | `resources/pos/src/shared/recurringExpenses/recurringExpenseApi.js` | Application source | WS-3 | Commit 1 |
| 114 | `resources/pos/src/store/action/cashDrawerAction.js` | Application source | WS-2 | Commit 1 |
| 115 | `resources/views/excel/payment-report-excel.blade.php` | Application source | WS-4 | Commit 1 |
| 116 | `tests/Feature/CashDrawerFinalAuditRemediationTest.php` | Test | WS-2 | Commit 1 |
| 117 | `tests/Feature/CashDrawerPhaseAFoundationTest.php` | Test | WS-2 | Commit 1 |
| 118 | `tests/Feature/CashDrawerPhaseBRemediationTest.php` | Test | WS-2 | Commit 1 |
| 119 | `tests/Feature/CashDrawerReportingIntegrationTest.php` | Test | WS-2 / WS-4 | Commit 1 |
| 120 | `tests/Feature/RecurringExpensesFeatureTest.php` | Test | WS-3 | Commit 1 |
| 121 | `tests/Feature/SettingsAdminRbacTest.php` | Test | WS-6 | Commit 1 |

*(Note: Once created, this report `docs/architecture/phase-0-readiness/14_phase_0_11_final_preservation_scope_reconciliation.md` adds `+1` Documentation file to Commit 2, bringing `non_chunks` to `122` and Commit 2 to `47`.)*

---

## 4. Database, Backup & Environment Exclusion Scope

### 4.1 Verified Ignored Files (Never Staged or Committed)
Verified via `.gitignore`, `storage/logs/.gitignore`, and `storage/app/.gitignore` (`git check-ignore -v`):
- **Environment & Secrets:** `.env` (ignored via `.gitignore` line 8 `.env`; `.env.*` ignored with `!.env.example`).
- **Logs:** `storage/logs/laravel.log` (ignored via `storage/logs/.gitignore` line 1 `*`).
- **Local Pre-Migration SQL Backups:**
  - Existing files in `storage/app/backups/local_pre_migration/`:
    - `digital_inventory_pos_pre_migration_20261225_152930.sql.gz` (`2,078,380` bytes)
    - `digital_inventory_pos_pre_recurring_20261225_213526.sql.gz` (`2,131,248` bytes)
  - Ignored via both `*.sql.gz` (`.gitignore` line 17) and `storage/app/.gitignore` line 1 (`*`).
- **Application Backups (`.smb`):** `7` files under `storage/app/backups/system/*.smb` (ignored via `storage/app/.gitignore`).

### 4.2 Proposed Backup Location & Recovery Boundaries (`NOT EXECUTED`)
- **Proposed Pre-Execution Backup Path (Gate 2):** `storage/app/backups/local_pre_migration/digital_inventory_pos_pre_snapshot_<YYYYMMDD_HHMMSS>.sql.gz` (ignored by Git via `*.sql.gz` and `storage/app/.gitignore`).
  - Must pass `gzip -t` and end with `-- Dump completed` before Gate 2 migration execution.
- **Explicit Database Boundary:**
  - **Shared Development DB:** `digital_inventory_pos` (configured in `.env`: `DB_CONNECTION=mysql`, `DB_HOST=mysql`, `DB_PORT=3306`, `DB_DATABASE="digital_inventory_pos"`). Only archival dump + **single additive migration** (`2026_12_26_100001_add_historical_cash_drawer_snapshots.php`) after disposable DB verification. **Zero mutating test suites (`Schema::dropAllTables()`, `G-3`, `G-4`, `G-6`, Chrome QA) may ever run against `digital_inventory_pos`.**
  - **Disposable Test DB:** `digital_inventory_pos_test` (created/cloned solely for verification). Used exclusively for pre-testing `2026_12_26_100001`, serial `G-3` (`36` files) & `G-4` (`29` files), `G-6` concurrency/scheduler runs (`fresh clone per procedure`), and Chrome QA `V9`. Dropped/recreated cleanly after verification.
- **Recovery Rule (`B-4`):**
  - **Never restore a `.sql.gz` dump blindly over `digital_inventory_pos`.**
  - **Never run blind `php artisan migrate:rollback --step=1`.** Inspect `SELECT id, migration, batch FROM migrations ORDER BY id DESC LIMIT 5` first; if only `2026_12_26_100001` needs reversal, target `--path=database/migrations/2026_12_26_100001_add_historical_cash_drawer_snapshots.php` after confirming its exact batch.

---

## 5. Independent Approval Gate Separation

Approval of any single gate authorizes **only** that gate and **never** implies approval of subsequent gates:

| Gate | Standalone Scope | Prerequisite | Explicit Output Needed Before Next Gate |
|---|---|---|---|
| **Gate 1** | Apply `CD-B-09` fix in `CashDrawerDeviceAPIController.php` (invalid dotted-numeric IPv4 + IPv4-mapped IPv6 unwrap) + add negative assertions in `CashDrawerPhaseBRemediationTest.php`. | Current read-only baseline intact | Reconciled diff of `CD-B-09` fix only + targeted PHPUnit check on isolated SQLite `:memory:` (`NO` shared DB touch) |
| **Gate 2** | Archival gzipped dump of `digital_inventory_pos`; create disposable `digital_inventory_pos_test` clone; verify `2026_12_26_100001` on `digital_inventory_pos_test`, then apply to `digital_inventory_pos`. | Gate 1 decision recorded; `gzip -t` verified | Confirmed `DB_DATABASE=digital_inventory_pos_test` test pass + `migrations` batch record on `digital_inventory_pos` |
| **Gate 3** | Run `php -l`, ESLint, `G-1`/`G-2` (`87` SQLite `:memory:`), `G-5` triage (`ExampleTest.php`), serial `G-3`/`G-4`/`G-6` strictly on `digital_inventory_pos_test`, full Jest (`104`), `npm run production`, manifest check, and `V9` Chrome QA on test DB. | Gate 2 completed & `digital_inventory_pos_test` isolated | Pass/fail ledger, manifest-to-chunk parity log (`0` errors), Chrome QA `docs/qa/` report |
| **Gate 4** | Stage by explicit pathspec (`git diff --cached --name-only` audited) and create **Commit 1** (`213` code/asset files or updated manifest chunks if rebuilt) and **Commit 2** (`47+` docs/QA files), leaving `.phpunit.result.cache` & `176` historical chunks untouched. | Gate 3 verified clean | Clean `git log -2`, `git status --porcelain=v1 -uall` showing only `.phpunit.result.cache` & untouched historical chunks |
| **Gate 5** | Separate authorization to start **Phase 1 (P0 Security & Financial Remediation `P0-1`–`P0-5`)**. | Gate 4 preserved commits on branch | Explicit user prompt authorizing Phase 1 scope |
