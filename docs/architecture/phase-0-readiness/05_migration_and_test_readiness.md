# Phase 0 — Database, Migration & Test Readiness

**Scope:** Read-only validation of all migrations (including uncommitted pending batches), database compatibility/rollback safety, PHPUnit/Jest test coverage, and CI gaps.  
**Safety Confirmation:** Zero migrations, seeders, backups, or mutating test suites were executed.

---

## 1. Pending & Uncommitted Migrations Audit

Inspection of `database/migrations/` and QA execution logs (`docs/qa/STOCKMATE_LOCAL_CASH_DRAWER_MIGRATION_EXECUTION_REPORT.md`, `docs/qa/STOCKMATE_PENDING_MIGRATIONS_SAFETY_REVIEW.md`) reveals two distinct migration groups:

1. **Already Executed in Local Docker Dev (`digital_inventory_pos`, Batch `37`), NOT Yet Deployed to Production:**
   - `2026_12_24_000001_create_lifecycle_audit_and_approval_tables.php` *(committed)*
   - `2026_12_24_000002_add_archive_lifecycle_columns_to_master_tables.php` *(committed)*
   - `2026_12_24_000003_add_document_lifecycle_columns_to_transaction_tables.php` *(committed)*
   - `2026_12_24_000004_harden_foreign_keys_to_prevent_destructive_cascades.php` *(committed)*
   - `2026_12_24_000005_seed_lifecycle_permissions.php` *(committed)*
   - `2026_12_25_100001_create_cash_drawer_foundation_tables.php` *(untracked)*
   - `2026_12_25_100002_add_cash_drawer_columns_to_existing_tables.php` *(untracked)*
   - `2026_12_25_100003_seed_default_currency_denominations.php` *(untracked)*
   - `2026_12_25_100004_seed_cash_drawer_permissions.php` *(untracked)*
   - `2026_12_25_100005_add_idempotency_to_cash_drawer_events.php` *(untracked)*
2. **Unexecuted Everywhere (Not Run Locally, Not Committed, Not Deployed):**
   - `2026_12_26_100001_add_historical_cash_drawer_snapshots.php` *(untracked)*
   - `2026_12_26_200001_create_recurring_expenses_table.php` *(untracked)*
   - `2026_12_26_200002_create_recurring_expense_occurrences_table.php` *(untracked)*

*(Note: `2026_12_25_000001_make_expenses_warehouse_id_nullable.php` and `2026_12_25_000002_make_warehouse_optional_columns_nullable.php` are already committed on `HEAD`.)*

---

## 2. Migration Dependency, Safety & Compatibility Matrix

| Batch / Order | Migration(s) | Dependencies | Additive vs. Destructive | Duplicate / Conflict Risks | Rollback Safety |
|---|---|---|---|---|---|
| **1 (Lifecycle)** | `2026_12_24_000001–000005` | Existing core tables; `000005` targets `system_preset_*` roles from `2026_12_23_180000` | Additive tables/columns + backfills `lifecycle_state = 'posted'` + converts 43 FKs `CASCADE -> RESTRICT` | `000004` aborts via `RuntimeException` if orphan FK rows exist on target production DB; non-transactional DDL in MySQL (`ALTER TABLE` implicit commit). | Safe if pre-checked for 0 orphans; `down()` drops tables/columns and restores `CASCADE` FKs. |
| **2 (Cash Drawer Core)** | `2026_12_25_100001–100005` | `100002` requires `pos_register_shifts` from `100001` for FKs; `100003` requires `currencies` + `currency_denominations`; `100004` relies on `system_preset_*` roles (`2026_12_23_180000`); `100005` alters `cash_drawer_events` & `cash_drawer_movements` from `100001` | Additive tables (8), additive columns on `payment_methods`/`sales_payments`/`sales_return`/`pos_register`, seeds denominations & 4 permissions | `100005` adds `cde_tenant_actor_idem_unique` without `hasIndex` guard (safe once after `100001`, fails if re-run manually). `100002` requires 0 orphan `sales_return.payment_type` IDs on production. | Safe; `down()` reverses in `100005 -> 100001` order, respecting FK order. `100003::down()` deletes only `tenant_id IS NULL` rows. |
| **3 (Cash Drawer Snapshots)** | `2026_12_26_100001` | Requires `cash_counts` & `cash_count_items` (`100001`) | Additive nullable columns (`currency_code`, `currency_symbol`, `label`) | Guarded with `Schema::hasColumn()` checks — zero conflict risk. | Fully reversible (`down()` drops added columns). |
| **4 (Recurring Expenses)** | `2026_12_26_200001–200002` | `200001` requires `stores`, `warehouses`, `expense_categories`, `users`; `200002` requires `recurring_expenses` (`200001`) and `expenses` | Additive (`recurring_expenses`, `recurring_expense_occurrences`) | Guarded with `if (Schema::hasTable(...)) return;`. `200001` defines `tenant_id` without a FK to `tenants`, and `store_id` uses `ON DELETE CASCADE` (whereas `2026_12_24_000004` hardened core operational tables to `RESTRICT`). | Fully reversible (`down()` drops `200002` then `200001`). |
| **Future P1/P2/P3** | `sessions` (if `SESSION_DRIVER=database`), `stock_movements` indexes, `SaasModuleRegistrySeeder` extensions | P0-3 / P2-1 / P3-2 | Additive | Ensure idempotent `updateOrCreate` / `hasIndex` guards and run `PermissionRegistrar::forgetCachedPermissions()` after permission seeders/migrations. | Standard additive rollback. |

### Production Pre-Flight Requirements
1. **Orphan Pre-Check on Production Read-Only Snapshot/Before Cutover:** Verify `0` orphan rows across all 43 FK pairs (`2026_12_24_000004`) and `sales_return.payment_type -> payment_methods.id` (`2026_12_25_100002`) before running `php artisan migrate --force` in production.
2. **Isolated MySQL Test Environment:** Required to verify MySQL 8/MariaDB DDL, `lockForUpdate()` InnoDB row locking, `1062` unique collision handling, `CustomReportQueryService` `DATE_FORMAT`, and `2026_12_24_000004` + `100001–100005` + `200001–200002` together on a clean database (`digital_inventory_pos_test` / CI MySQL service, never shared dev/prod). Notice `tests/TestDatabaseGuard.php` already restricts approved test databases to `digital_inventory_pos_test`, `digital_inventory_pos_testing`, `digital_inventory_pos_restore_test`, `digital_inventory_pos_shadow_test`.

---

## 3. Existing Test & CI Coverage Audit

### 3.1 Inventory Counts (Verified)
- **PHPUnit Files:** **`153`** total (`18` in `tests/Unit/`, `135` in `tests/Feature/`)
- **Jest Test Files:** **`104`** in `resources/pos/src/__tests__/`
- **CI Execution (`.github/workflows/ci.yml`):** Executes **only `14`** of `153` PHPUnit suites (**~9.2%**), **0** MySQL tests, **0** of `104` Jest suites, and **0** frontend production builds. `package.json` lacks a `"test"` script.

### 3.2 Finding-to-Test Coverage & Gap Matrix

| Finding / Domain | Existing Related Test Files | Verified Coverage Gaps |
|---|---|---|
| **F-01, F-02, F-04, F-05** (Tenant Isolation & IDOR) | `P0SecurityRemediationTest`, `CrossTenantChildIdorTest`, `Phase8UniversalReportExportTest`, `UniversalDocumentPdfTest` | Missing cross-tenant `tenant_id` injection tests on `units`, `base-units`, `brands`, `product-categories`, `expense-categories`, `taxes`, `payment-methods`, `variations`; missing `VariationRepository::update()` child `VariationType` IDOR test; missing `CouponCodeAPIController::update()` query-builder bypass test; missing `UniversalReportController` foreign `store_id` IDOR test. |
| **F-03, F-06, F-07, F-08, F-09, F-11** (Security, Secrets, Auth, Errors) | `DotenvEditorDisabledTest`, `StoreLogoUploadTest`, `UserManagementSecurityTest`, `StoreBackupSecurityHardeningTest`, `CheckoutTransactionBarcodeIoTest` | Missing `routes/upgrade.php` 404 verification; missing string-path logo injection tests on `SettingAPIController`/`SadminSettingAPIController`; missing `mail_password` redaction & `DotenvEditor` `\n` injection tests; missing token revocation on password reset/change & role downgrade; missing `/api/login` `429` throttle test; missing `changeStore()` -> `store-backups` session precedence test; missing `Handler::render()` 500/LIKE wildcard tests. |
| **F-10** (RBAC & Cache) | `P0RbacSecurityTest`, `P0RbacSqliteTest`, `SettingsAdminRbacTest`, `Phase1SecurityRbacTest`, `PredefinedRoleTemplatesRbacTest` | Missing stale-Spatie-cache test for *ungranted* newly seeded permissions; missing `PermissionRepository::getExtraGranularPermissions()` check for 17 lifecycle + 4 cash-drawer permissions; missing post-commit cache flush verification. |
| **F-12 – F-17** (Subscriptions, Entitlements, Billing, Sadmin) | `SubscriptionLifecycleEnforcementTest`, `SubscriptionQuotaEnforcementTest`, `SubscriptionCustomerPortalTest`, `Phase6SubscriptionSecurityHardeningTest`, `Phase2ModuleRegistryTest`, `PaymentGatewayHardeningTest`, `PaymentRemediationA34/A36/A38Test`, `SadminSubscriptionSearchFilterTest` | Missing `GRACE_PERIOD` + `CheckPlanFeature` + `/api/config` E2E test; missing `PlanRepository::updatePlan()` -> `plan_entitlements` sync test; missing `formatPlan()` feature key assertions & `getPlans()` active/public tests; missing route `plan_feature` coverage matrix (`GET /api/units`, expenses, etc.); missing Paystack/Razorpay/PayPal dispute `assertWebhookOwnership` tests & inactive-plan checkout tests; missing `Sadmin\DashboardAPIController` accuracy test; missing `PaymentSettings.jsx` Jest test. |
| **F-18, F-19** (Financial & Lifecycle Integrity) | `CashDrawerFinalAuditRemediationTest`, `TransactionReversalEngineTest`, `LifecycleRbacAuditAndApprovalTest`, `PhaseC2Batch2PurchasingIntegrityTest`, `PhaseC2Batch3ReturnsIntegrityTest`, `PhaseC2Batch4BackendIntegrityTest` | Missing post-reversal update rejection tests for `SaleReturn`, `PurchaseReturn`, `Adjustment`, `Transfer`, `Expense`; missing test that `SaleRepository::updateSale` preserves reversed `SalesPayment` audit rows; missing `SalesPaymentRepository::storeSalePayment` idempotency + closed-shift tests; missing delegated `admin` approval workflow test & `LifecycleAuditService` failure propagation test; missing MySQL InnoDB concurrency tests for Lifecycle Governance. |
| **F-20 – F-24** (Reporting, Scale, i18n, UI) | `WarehouseInventoryValuationTest`, `Phase4B4ReportingAndExportTest`, `HishnaStoresPiecesUnitTest`, `authSettingsMenuEntitlement.test.js`, `stockMateDatePicker.test.js` | Missing FIFO-layer per-warehouse valuation divergence test; missing SQLite/MySQL `CustomReportQueryService` date grouping test; missing `best-customers` cross-year test; missing N+1 query-count tests; missing `/api/health` test; missing multi-locale `<IntlProvider>` Jest tests; missing fail-closed `asideConfig.js` unknown `planFeature` test. |

### 3.3 Safe Execution Classification
- **Pending Local Execution (Do Not Run Against Shared Dev DB):** All tests using MySQL connections, `RefreshDatabase`/`Schema::dropAllTables()` without verifying SQLite `:memory:` isolation, and populated Chrome browser workflows.
- **Recommended First Safe Validation Environment:** Dedicated CI/local isolated MySQL test DB (`digital_inventory_pos_test`) + SQLite `:memory:` PHPUnit + JSDOM Jest (`react-scripts test --watchAll=false`).
