# Production Release Baseline — Global Data Lifecycle & Transaction Correction Engine

- **Audit Timestamp:** `2026-12-24 11:38 +06:00` (`2026-12-24T05:38Z`)
- **Production URL / Environment:** `https://pos.ddgbd.com` (`hostinger-stockmate`, PHP `8.3.38` CLI, `12.3.4-MariaDB-log`)
- **Local Workspace:** `/Users/macminim4/Projects/StockMate`
- **Target Release Commit (Code):** `694a6f0` (`feature/global-data-lifecycle-engine`)

---

## 1. Git Repository & Branch State

| Property | Verified Value |
| --- | --- |
| Current Branch | `feature/global-data-lifecycle-engine` |
| Feature Branch HEAD (`code`) | `694a6f0` |
| `main` / `origin/main` HEAD | `e7dacd22d6669bd74f90c6eaa6f999bfd675c8a7` (`e7dacd2`) |
| Merge Base (`main` vs feature) | `e7dacd22d6669bd74f90c6eaa6f999bfd675c8a7` |
| Ahead / Behind `main` (at `694a6f0`) | **7 commits ahead**, **0 commits behind** |
| Deployed Production Commit | `e7dacd22d6669bd74f90c6eaa6f999bfd675c8a7` (confirmed via `RELEASE_METADATA.txt` in `release_e7dacd2_predeploy_20261223_172742Z`) |
| Composer / NPM Lockfile Changes | **None** (`0` changes in `composer.json`, `composer.lock`, `package.json`, `package-lock.json`) |

*(Note: `git log --oneline e7dacd22..694a6f0` contains 7 commits on `feature/global-data-lifecycle-engine`:)*

| Commit | Subject |
| --- | --- |
| `0551b07` | `feat(lifecycle): add DB foundation, FK hardening, lifecycle engine, and audit/approval API` |
| `bd4d0d5` | `feat(lifecycle): integrate master/transaction handlers and reporting alignment` |
| `279c123` | `feat(lifecycle): add React lifecycle UX, compiled assets, integration tests, and docs` |
| `9b2c3ba` | `fix(lifecycle): harden sale/purchase active guards, 409 conflicts, exports, and FK restrictions` |
| `a02700f` | `fix(lifecycle): align React audit viewer, master filters, compiled assets, and verification docs` |
| `a59804a` | `fix(lifecycle): finalize MySQL 8.0 regression closure, RBAC & return quota alignment` |
| `694a6f0` | `test(rbac): align transfer and adjustment granular RBAC fixtures with single-effective-role policy` |

*(Plus Phase 10 release-readiness documentation commits under `docs/data-lifecycle/` if committed after `694a6f0`.)*

---

## 2. Production Host Directory Layout (`hostinger-stockmate`)

| Path | Role | Verified State |
| --- | --- | --- |
| `/home/u776743488/pos_ddgbd_app` | Non-public Laravel application | Not a `.git` checkout; synced directory containing `app/`, `bootstrap/cache/`, `config/`, `database/`, `routes/`, `storage/`, `vendor/`, `.env` |
| `/home/u776743488/domains/ddgbd.com/public_html/pos` | Public Apache document root | `index.php` requires `/home/u776743488/pos_ddgbd_app/{vendor/autoload.php,bootstrap/app.php}`, checks `/home/u776743488/pos_ddgbd_app/storage/framework/maintenance.php`; holds `js/`, `css/`, `mix-manifest.json`, `uploads/`, `assets/`, `images/`, `fonts/`, `barcode-images/` |
| `/home/u776743488/domains/ddgbd.com/public_html/pos/storage` | Storage symlink | Symlink -> `/home/u776743488/pos_ddgbd_app/storage/app/public` (`is_link = true`) |
| `/home/u776743488/backups/` | Pre-deploy backup archive | Latest baseline: `release_e7dacd2_predeploy_20261223_172742Z` (`265 MB`, SHA256 verified OK) |
| `/home/u776743488` Disk Capacity | Host storage headroom | `21 TB` total, `11 TB` available (`52%` used) |

---

## 3. Scope Inventory (`e7dacd22..694a6f0` — 259 Files Changed)

- **Migrations Added (5):** `2026_12_24_000001` through `2026_12_24_000005` under `database/migrations/`.
- **Config Added (1):** `config/lifecycle.php`.
- **Models & Traits Added/Updated:**
  - Added: `LifecycleAuditLog`, `LifecycleApprovalRequest`, `App\Traits\Archivable`, `App\Traits\HasLifecycleState`.
  - Updated: `MainProduct`, `ProductCategory`, `Brand`, `Unit`, `BaseUnit`, `Variation`, `Customer`, `Supplier`, `ExpenseCategory`, `Adjustment`, `Expense`, `Purchase`, `PurchaseReturn`, `Quotation`, `Sale`, `SaleReturn`, `SalesPayment`, `Transfer`.
- **Central Lifecycle Engine (`app/Services/Lifecycle/`):**
  - Core: `LifecycleAction`, `LifecycleResult`, `LifecycleOrchestratorService`, `DependencyInspectorService`, `LifecycleAuditService`, `ApprovalWorkflowService`, `AuditPayloadSanitizer`.
  - Handlers: `BaseLifecycleHandler`, `CatalogLifecycleHandler`, `PartyLifecycleHandler`, `SaleLifecycleHandler`, `PurchaseLifecycleHandler`, `InventoryLifecycleHandler`, `FinanceLifecycleHandler`, `AccessAndTenantLifecycleHandler`, `Contracts/EntityLifecycleHandlerInterface`.
- **Controllers, Repositories, Exports & Domain Services Updated:**
  - Added: `App\Http\Controllers\API\LifecycleController` (`routes/api.php` prefix `lifecycle`, `active_role` + `throttle:60,1`).
  - Updated: `AppBaseController` + `25` API controllers + `AdminAPIController` + `StoreAPIController`; `PurchaseRepository`, `PurchaseReturnRepository`, `SaleRepository`, `SaleReturnRepository`, `StoreRepository`; `ProfitCalculationService`, `SalesReportQueryService`, `CustomReportQueryService`, `UniversalReportService`, `InventoryCostingService`, `PurchasePaymentService`, `SupplierLedgerService`, `ImportReconciliationService`, `RoleTemplateRegistry`, and `13` Excel exports.
- **React / Compiled Assets Updated:**
  - Added shared lifecycle UX under `resources/pos/src/shared/lifecycle/` (`LifecycleActionModal`, `DependencySummary`, `ArchiveConfirmationModal`, `RestoreConfirmationModal`, `VoidConfirmationModal`, `ReversalConfirmationModal`, `ApprovalRequestModal`, `LifecycleStatusBadge`, `LifecycleAuditViewer`, `lifecycleApi.js`).
  - Updated `38` entity table/delete wrappers, `asideConfig.js`, `routes.js`, `constants/index.js`, `requestParam.js`, `ReactDataTable.js`.
  - Pre-compiled production Mix assets included: `public/js/app.js`, updated hashed bundles under `public/js/chunks/`, and `public/mix-manifest.json`.
- **Test Suites Added/Updated:**
  - Added `3` PHPUnit suites under `tests/Feature/Lifecycle/` (`MasterLifecycleSafetyTest`, `TransactionReversalEngineTest`, `LifecycleRbacAuditAndApprovalTest`) and `resources/pos/src/__tests__/lifecycleActionModal.test.js`.
  - Aligned `11` legacy PHPUnit feature suites cleanly with the non-destructive reversal & single-role RBAC contracts.
