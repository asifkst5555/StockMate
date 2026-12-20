# STOCKMATE — P0 RBAC SECURITY IMPLEMENTATION REPORT

**Project:** `/Users/macminim4/Projects/StockMate_Final`  
**Branch:** `fix/profit-calculation-and-user-role`  
**Baseline HEAD:** `69d79b7d579c14450138bf62db176d45f99558bf` (verified unchanged; zero commits, pushes, or deployments performed)  
**Scope:** Strictly **P0 Local Implementation Only** (P1/P2/P3 not started; role templates not exposed in UI/API; zero production DB/migration/backfill execution)

---

## 1. Executive Summary

All approved **P0 RBAC security gates (`P0-A` through `P0-E`)** have been implemented, hardened, and verified locally on `:memory:` SQLite, disposable MySQL (`digital_inventory_pos_testing`), and Jest + Webpack production build:

- **P0-A (Multi-Store Role Resolution):** Implemented `RoleResolutionService` and `RbacAuditService`, updated `Role::booted()` global scope, `User`, `AuthController::login()`, `UserAPIController::config()`, and `StoreAPIController::changeStore()`. Custom roles resolve deterministically by `owner_user_id` + nullable `store_id` (`store_specific` > `owner_global` > `legacy_tenant` > `system_preset`), never union across unrelated roles, reject foreign-owner/foreign-store switching (`403`), and restrict owner-global (`store_id = NULL`) management to Account Owners / full-store delegated admins / Super Admin.
- **P0-B (Flat Permission Pipeline & Creator Ceiling):** `RoleForm.js`, `CreateRoleRequest`, `UpdateRoleRequest`, `RoleRepository`, and `UserAuthorizationService` strictly enforce flat canonical integer/name permission payloads (`422` on nested payloads or unknown `web` guard permissions), enforce creator permission ceilings, block `superadmin` / `admin` / `system_preset_*` assignment by non-Super-Admins, enforce Decision 2B (`edit_expenses` opt-in requires Account Owner), and prevent direct `model_has_permissions` rows from bypassing role resolution.
- **P0-C (API Authorization Hardening):** Split CRUD route middleware per HTTP method across `brands`, `product-categories`, `variations`, `quotations`, `expenses` (exact Decision 2B split), `expense-categories`, and `customers`; stripped `manage_pos_screen` and `manage_dashboard` bypasses from reporting/valuation/export/import routes (`routes/api.php:557` / `UniversalDocumentController`); removed `manage_reports` from `GET /api/users` and `GET /api/users/{user}`; removed `view_purchase` from `get-purchase-product-report`; gated `store-backups/*` behind `role:superadmin|admin`; enforced `ManageStockAPIController::stockValuation()` and `WarehouseInventoryValuationService::getValuation()`; moved `import-jobs/*` to `ImportModuleRegistry` permissions; and redacted `product_cost` / `unit_cost` / profit fields across `Product`, `Sale`, `SaleReturn`, `ManageStock`, `ProductRepository::getFieldsSearchable()`, `DashboardAPIController`, `ReportAPIController`, `SaleAPIController`, `SaleReturnAPIController`, and `ManageStockAPIController`.
- **P0-D (Role-First User Provisioning):** Enforced mandatory active compatible `role_id` (`422` on missing/null/empty/inactive/archived/store-incompatible roles) across `CreateUserRequest`, `UpdateUserRequest`, `UserAPIController`, and `UserRepository` inside `DB::transaction()` with full rollback on failure; added `GET /api/roles/assignable` keeping staff provisioning operational on lower-tier plans while keeping `/api/roles*` behind `plan_feature:roles_permission`; and wired `UserForm.js` + `roleAction.js` with the **Create Role First** gate without exposing P2 role templates.
- **P0-E (Database Schema & Isolated Test Fixture):** Created 3 additive P0 migrations with `ON DELETE RESTRICT` foreign keys (`owner_user_id`, `store_id`), `rbac_audit_logs`, and the 8 granular report permissions (attached idempotently to `Role::ADMIN`); fixed `tests/Feature/Phase1SecurityRbacTest.php::buildInMemorySchema()` (`warehouses.store_id` + P0 `roles` / `rbac_audit_logs` columns) in isolation.

---

## 2. Database Migrations Created (Local Disposable Testing DB Only — NOT Production-Executed)

| Migration | Purpose | Safety Constraints |
|---|---|---|
| [2026_12_20_000001_add_rbac_ownership_and_lifecycle_to_roles_table.php](file:///Users/macminim4/Projects/StockMate_Final/database/migrations/2026_12_20_000001_add_rbac_ownership_and_lifecycle_to_roles_table.php) | Adds `owner_user_id`, `store_id`, `is_active`, `is_system`, `is_system_preset`, `template_key`, `is_customized`, `archived_at`, `deactivated_at`, `deactivated_by`, composite lookup index, and MySQL virtual `store_scope_id` unique index. | `ON DELETE RESTRICT` on `owner_user_id` and `store_id`; preserves `tenant_id`; performs zero historical role ownership backfill. |
| [2026_12_20_000002_create_rbac_audit_logs_table.php](file:///Users/macminim4/Projects/StockMate_Final/database/migrations/2026_12_20_000002_create_rbac_audit_logs_table.php) | Creates append-only `rbac_audit_logs` table with unconstrained historical target IDs and `payload_json`. | Additive only; reversible `down()`. |
| [2026_12_20_000003_seed_granular_report_permissions.php](file:///Users/macminim4/Projects/StockMate_Final/database/migrations/2026_12_20_000003_seed_granular_report_permissions.php) | Idempotently seeds the 8 granular report permissions (`view_operational_reports`, `view_sales_reports`, `view_profit_loss_reports`, `view_cost_margin_reports`, `view_stock_valuation_reports`, `view_warehouse_valuation_reports`, `view_customer_supplier_reports`, `export_custom_reports`) on guard `web` and grants them to `admin` (`Role::ADMIN`). | Idempotent; flushes `PermissionRegistrar` cache. |

*(Executed ONLY against local disposable `digital_inventory_pos_testing` via `migrate:fresh --seed`. Production database was never touched.)*

---

## 3. Files Changed and Reason for Each Change

### A. P0-A: Role Ownership & Multi-Store Resolution
- [RoleResolutionService.php](file:///Users/macminim4/Projects/StockMate_Final/app/Services/Rbac/RoleResolutionService.php) *(new)*: Deterministic single-role resolver (`resolveEffectiveRole`), `resolveActiveStore`, `resolveOwnerUserIdForActor`, `resolveActorOwnerIds`, `canActorManageOwnerGlobalRoles`, `isRoleCompatibleWithStore`, `userBelongsToStore`, and `ensureAssignableSystemPresets`.
- [RbacAuditService.php](file:///Users/macminim4/Projects/StockMate_Final/app/Services/Rbac/RbacAuditService.php) *(new)*: Appends immutable RBAC lifecycle events to `rbac_audit_logs`.
- [Role.php](file:///Users/macminim4/Projects/StockMate_Final/app/Models/Role.php): Updated `'tenant'` global scope to support owner-scoped multi-store roles safely; added P0 ownership/lifecycle fillable & cast fields.
- [User.php](file:///Users/macminim4/Projects/StockMate_Final/app/Models/User.php): Overrode `hasPermissionTo()` and `getAllPermissions()` via request-scoped `resolveEffectiveRoleCached()` (cleared on `unsetRelation`/`setRelation` for `'roles'`/`'permissions'`) so permissions resolve strictly from the single active compatible role without unioning or direct-permission bypasses; updated `prepareAttributes()`.
- [EnsureUserIsActive.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Middleware/EnsureUserIsActive.php): Uses `resolveEffectiveRoleCached()` for Super Admin exemption while keeping live `Store` status enforcement intact.
- [AuthController.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/AuthController.php): Login payload uses `RoleResolutionService::resolveEffectiveRole()` and emits `role_status` / `role_block_reason`.
- [StoreAPIController.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/StoreAPIController.php): `changeStore()` blocks switching (`403`) if the non-Super-Admin actor lacks an active compatible role in the target store.

### B. P0-B: Flat Permission Pipeline & Creator Ceiling
- [UserAuthorizationService.php](file:///Users/macminim4/Projects/StockMate_Final/app/Services/UserAuthorizationService.php): Added `resolveAndValidateCanonicalPermissions()` (rejects nested payloads / unknown permissions with `422`), updated `assertCanManageRolePermissions()` (creator ceiling, reserved role names, Decision 2B `edit_expenses` Account-Owner restriction, branch-admin `store_id = NULL` restriction), updated `assertRoleAccessibleByActor()`, and added `revokeUsersHoldingRole()`.
- [CreateRoleRequest.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Requests/CreateRoleRequest.php) & [UpdateRoleRequest.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Requests/UpdateRoleRequest.php): Scoped role name uniqueness by `(owner_user_id, store_id, guard_name)` with legacy `tenant_id` fallback.
- [RoleRepository.php](file:///Users/macminim4/Projects/StockMate_Final/app/Repositories/RoleRepository.php): Replaced `givePermissionTo` with `syncPermissions($resolvedPermissions)`, enforced `guard_name = 'web'` & `is_active`, and logged `role_created` / `role_updated` audits.
- [RoleForm.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/roles/RoleForm.js): Submits flat deduplicated integer `permissions: number[]` (eliminating nested `{id, child_permission}` payloads) and displays live selected permission count badge.

### C. P0-C: API Authorization & Cost/Profit Redaction
- [routes/api.php](file:///Users/macminim4/Projects/StockMate_Final/routes/api.php):
  - `store-backups/*`: Protected behind `role:superadmin|admin`.
  - `brands`, `product-categories`, `variations`, `quotations`, `expense-categories`, `customers`: Split per HTTP method (`view_*` GET, `create_*` POST, `edit_*` PUT/PATCH, `delete_*` DELETE, keeping `manage_*` alternatives; `GET /customers/{customer}` separated from dropdown `GET /customers`).
  - `expenses`: Exact Decision 2B split (`GET`: `view_expenses|manage_expenses|view_operational_reports|manage_reports`; `POST`: `create_expenses|manage_expenses`; `PUT/PATCH`: `edit_expenses|manage_expenses`; `DELETE`: `delete_expenses|manage_expenses`).
  - `dashboard/*`: Operational widgets allow `view_dashboard|manage_dashboard`; `dashboard-profitability-chart` restricted to `superadmin|admin|view_profit_loss_reports|manage_reports`.
  - `sales`, `holds`, `register-entry`, `register-close`, `get-register-details`, `register-report`: Enabled frontline POS with `view_pos_screen`; removed `manage_pos_screen` from `PUT /sales`, `DELETE /sales/{id}/payment`, and `GET /register-report`.
  - `GET /api/users`, `GET /api/users/{user}`: Removed `manage_reports` bypass (`view_users|manage_users` only).
  - Reports, valuation, exports, custom reports, imports: Split across the 8 granular report permissions + `manage_reports`; removed `manage_pos_screen` and `manage_dashboard`; removed `view_purchase` from `get-purchase-product-report` / `get-purchase-return-product-report`; gated `import-jobs/*` via `ImportModuleRegistry` permissions.
- [ManageStockAPIController.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/ManageStockAPIController.php): Enforced `Product::canViewProductCost($user) || $user->can('view_stock_valuation_reports')` in `stockValuation()`, hid `unit_cost` in `stockMovements()`, and guarded `products.product_cost LIKE` search in `stockReport()`.
- [WarehouseInventoryValuationService.php](file:///Users/macminim4/Projects/StockMate_Final/app/Services/Reporting/WarehouseInventoryValuationService.php): Allows `view_warehouse_valuation_reports` alongside `Product::canViewProductCost()`.
- [Product.php](file:///Users/macminim4/Projects/StockMate_Final/app/Models/Product.php) & [ProductRepository.php](file:///Users/macminim4/Projects/StockMate_Final/app/Repositories/ProductRepository.php): Added `view_cost_margin_reports` to `canViewProductCost()`, optimized via `resolveEffectiveRoleCached()`, and excluded `product_cost` from `ProductRepository::getFieldsSearchable()` when unauthorized (closing filter/sort inference).
- [Sale.php](file:///Users/macminim4/Projects/StockMate_Final/app/Models/Sale.php), [SaleReturn.php](file:///Users/macminim4/Projects/StockMate_Final/app/Models/SaleReturn.php), [ManageStock.php](file:///Users/macminim4/Projects/StockMate_Final/app/Models/ManageStock.php), [SaleAPIController.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/SaleAPIController.php), [SaleReturnAPIController.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/SaleReturnAPIController.php), [ReportAPIController.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/ReportAPIController.php), [DashboardAPIController.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/DashboardAPIController.php): Hid `product_cost` and profit metrics/summaries when actor lacks cost or `view_profit_loss_reports` permissions.
- [POSRegisterAPIController.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/POSRegisterAPIController.php): Restricted `getRegisterDetails($otherUser)` inspection for cashiers lacking `manage_pos_screen|manage_sale|view_sales_reports|manage_reports`.
- [ImportModuleRegistry.php](file:///Users/macminim4/Projects/StockMate_Final/app/Services/Importing/ImportModuleRegistry.php) & [ImportJobAPIController.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/ImportJobAPIController.php): Removed `create_customers` / `manage_pos_screen` import shortcuts and enforced module permissions on all `ImportJobAPIController` actions.
- [UniversalDocumentController.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/UniversalDocumentController.php): Removed `manage_dashboard` bypass on `document_type = 'report'` and aligned granular report/sale permissions.
- [PlanFeatureService.php](file:///Users/macminim4/Projects/StockMate_Final/app/Services/PlanFeatureService.php): Added `view_pos_screen` to `pos_management` and the 8 granular report permissions to `reports`.

### D. P0-D: Role-First Provisioning & `/api/roles/assignable`
- [RoleAPIController.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/RoleAPIController.php): Added `assignable()` (returns active owner custom roles when `roles_permission` enabled, or plan-bounded system presets `system_preset_manager` / `system_preset_pos_operator` when disabled, plus `meta.requires_create_role_first`); enforced ownership/store scoping on `index()`, `store()`, `update()`, `destroy()`; revokes affected users' tokens on `update()`; logs `role_deleted` audits.
- [UserAPIController.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/UserAPIController.php): Enforces store-compatible active `role_id` on `store()` and `update()` (structured `ValidationException` `422`), and `config()` returns deterministic `role_status`, `role_block_reason`, `resolved_from`, and resolved `permissions`.
- [CreateUserRequest.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Requests/CreateUserRequest.php) & [UpdateUserRequest.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Requests/UpdateUserRequest.php): Required valid integer `role_id` on create and when editing a user without an active role.
- [UserRepository.php](file:///Users/macminim4/Projects/StockMate_Final/app/Repositories/UserRepository.php): Enforces transactional creation/update with `syncRoles([$assignedRole])`, `syncPermissions([])`, active/non-protected role checks, and `RbacAuditService` logs.
- [roleAction.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/store/action/roleAction.js) & [UserForm.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/users/UserForm.js): Fetches `GET /api/roles/assignable` and renders the **Create Role First** gate disabling submission when zero assignable roles exist.

### E. P0-E: Tests, Fixtures & Pre-Existing Unrelated Files
- [Phase1SecurityRbacTest.php](file:///Users/macminim4/Projects/StockMate_Final/tests/Feature/Phase1SecurityRbacTest.php): Isolated SQLite fixture update adding `warehouses.store_id`, `roles` ownership/lifecycle columns, and `rbac_audit_logs`.
- [UserManagementSecurityTest.php](file:///Users/macminim4/Projects/StockMate_Final/tests/Feature/UserManagementSecurityTest.php): Updated `manage_reports`-only actor expectation on `GET /api/users` from `200` to `403`.
- [Phase4Step2aCustomerSupplierRouteAuthTest.php](file:///Users/macminim4/Projects/StockMate_Final/tests/Feature/Phase4Step2aCustomerSupplierRouteAuthTest.php): Removed `view_customers` from dropdown-only `$posUser` in `test_dropdown_only_roles_cannot_access_customer_or_supplier_show_endpoints` so `GET /api/customers/{id}` enforces `view_customers|manage_customers` while rejecting `manage_pos_screen`/`create_sale`/`manage_setting` (`403`).
- [P0RbacSqliteTest.php](file:///Users/macminim4/Projects/StockMate_Final/tests/Feature/P0RbacSqliteTest.php), [P0RbacSecurityTest.php](file:///Users/macminim4/Projects/StockMate_Final/tests/Feature/P0RbacSecurityTest.php), [p0RbacUi.test.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/__tests__/p0RbacUi.test.js): Comprehensive P0 security regression suites across SQLite, MySQL, and Jest.
- **Preserved Pre-Existing Modified/Untracked Files:** All pre-existing POS/pagination/QA changes (`ProductAPIController` pagination tie-breaker, `JSONApiFilterCriteria`, `JSONApiSortingCriteria`, `PosMainPage.js`, `Category.js`, `Product.js`, `ProductSearchbar.js`, `posAllProductAction.js`, `posAllProductReducres.js`, `totalProductRecordReducer.js`, `hishnaMultiWarehousePos.test.js`, `posAllCategoriesPagination.test.js`, `PosAllCategoriesPaginationTest.php`, `SeedLocalQaCommand.php`, `LocalQaSeeder.php`, `public/uploads/*` deletions, and all existing `STOCKMATE_*.md` reports) were preserved untouched.

---

## 4. Verification Summary & Safety Confirmations

- **SQLite (`:memory:`):** `5/5` targeted suites passed (`17/17` tests, `162` assertions).
- **Disposable MySQL (`digital_inventory_pos_testing`):** `13/13` suites passed (`72/72` tests, `722` assertions).
- **Frontend Jest (`react-scripts test`):** `6/6` targeted suites passed (`31/31` tests).
- **Frontend Production Build (`webpack --config=node_modules/laravel-mix/setup/webpack.config.js`):** Compiled updated `public/mix-manifest.json` and bundles cleanly (4 pre-existing CSS autoprefixer deprecation warnings).
- **Safety & Scope Confirmation:**
  - Branch remains `fix/profit-calculation-and-user-role` at HEAD `69d79b7d579c14450138bf62db176d45f99558bf`.
  - No `git commit`, `git push`, `git reset`, `git stash`, or deployment occurred.
  - No production database changes, production migrations, or production backfills/repairs were executed.
  - P1, P2 (role template UI/API), and P3 were NOT started.

---

## 5. Exact `git diff --stat` and Final `git status --short`

### `git diff --stat`
```text
 .phpunit.result.cache                              |   2 +-
 app/Http/Controllers/API/AuthController.php        |  11 +-
 .../Controllers/API/DashboardAPIController.php     |  10 +-
 .../Controllers/API/ImportJobAPIController.php     |  61 +++++
 .../Controllers/API/ManageStockAPIController.php   |  26 +-
 .../Controllers/API/POSRegisterAPIController.php   |  12 +
 app/Http/Controllers/API/ProductAPIController.php  |   5 +
 app/Http/Controllers/API/ReportAPIController.php   |  14 +-
 app/Http/Controllers/API/RoleAPIController.php     | 245 +++++++++++++++--
 app/Http/Controllers/API/SaleAPIController.php     |   7 +
 .../Controllers/API/SaleReturnAPIController.php    |   8 +
 .../API/UniversalDocumentController.php            |  11 +-
 app/Http/Controllers/API/UserAPIController.php     |  39 ++-
 app/Http/Controllers/StoreAPIController.php        |   9 +
 app/Http/Middleware/EnsureUserIsActive.php         |   3 +-
 app/Http/Requests/CreateRoleRequest.php            |  57 +++-
 app/Http/Requests/UpdateRoleRequest.php            |  30 +++
 app/Http/Requests/UpdateUserRequest.php            |  18 +-
 app/Models/ManageStock.php                         |   9 +-
 app/Models/Product.php                             |  17 +-
 app/Models/Role.php                                |  71 ++++-
 app/Models/Sale.php                                |  11 +-
 app/Models/SaleReturn.php                          |  11 +-
 app/Models/User.php                                |  87 ++++++-
 .../Criteria/JSONApiFilterCriteria.php             |   4 +-
 .../Criteria/JSONApiSortingCriteria.php            |   5 +-
 app/Repositories/ProductRepository.php             |   4 +
 app/Repositories/RoleRepository.php                |  47 +++-
 app/Repositories/UserRepository.php                |  40 ++-
 app/Services/Importing/ImportModuleRegistry.php    |   4 +-
 app/Services/PlanFeatureService.php                |  14 +-
 .../WarehouseInventoryValuationService.php         |   2 +-
 app/Services/UserAuthorizationService.php          | 290 ++++++++++++++++++---
 public/js/app.js                                   |   2 +-
 public/mix-manifest.json                           |   6 +-
 public/uploads/feature_image/.DS_Store             | Bin 6148 -> 0 bytes
 .../src/__tests__/hishnaMultiWarehousePos.test.js  |   4 +-
 resources/pos/src/components/roles/RoleForm.js     |  36 +--
 resources/pos/src/components/users/UserForm.js     | 112 ++++++--
 resources/pos/src/frontend/components/Category.js  |   9 +
 .../pos/src/frontend/components/PosMainPage.js     |  32 ++-
 .../pos/src/frontend/components/product/Product.js |  61 +++--
 .../components/product/ProductSearchbar.js         |  10 +
 .../src/store/action/pos/posAllProductAction.js    |  78 ++++--
 resources/pos/src/store/action/roleAction.js       |  34 +++
 .../store/reducers/pos/posAllProductReducres.js    |  23 +-
 .../store/reducers/totalProductRecordReducer.js    |   4 +-
 routes/api.php                                     | 274 ++++++++++++-------
 tests/Feature/Phase1SecurityRbacTest.php           |  26 +-
 .../Phase4Step2aCustomerSupplierRouteAuthTest.php  |   2 +-
 tests/Feature/UserManagementSecurityTest.php       |   5 +-
 51 files changed, 1594 insertions(+), 308 deletions(-)
```

### Final `git status --short`
```text
 M .phpunit.result.cache
 M app/Http/Controllers/API/AuthController.php
 M app/Http/Controllers/API/DashboardAPIController.php
 M app/Http/Controllers/API/ImportJobAPIController.php
 M app/Http/Controllers/API/ManageStockAPIController.php
 M app/Http/Controllers/API/POSRegisterAPIController.php
 M app/Http/Controllers/API/ProductAPIController.php
 M app/Http/Controllers/API/ReportAPIController.php
 M app/Http/Controllers/API/RoleAPIController.php
 M app/Http/Controllers/API/SaleAPIController.php
 M app/Http/Controllers/API/SaleReturnAPIController.php
 M app/Http/Controllers/API/UniversalDocumentController.php
 M app/Http/Controllers/API/UserAPIController.php
 M app/Http/Controllers/StoreAPIController.php
 M app/Http/Middleware/EnsureUserIsActive.php
 M app/Http/Requests/CreateRoleRequest.php
 M app/Http/Requests/UpdateRoleRequest.php
 M app/Http/Requests/UpdateUserRequest.php
 M app/Models/ManageStock.php
 M app/Models/Product.php
 M app/Models/Role.php
 M app/Models/Sale.php
 M app/Models/SaleReturn.php
 M app/Models/User.php
 M app/Repositories/Criteria/JSONApiFilterCriteria.php
 M app/Repositories/Criteria/JSONApiSortingCriteria.php
 M app/Repositories/ProductRepository.php
 M app/Repositories/RoleRepository.php
 M app/Repositories/UserRepository.php
 M app/Services/Importing/ImportModuleRegistry.php
 M app/Services/PlanFeatureService.php
 M app/Services/Reporting/WarehouseInventoryValuationService.php
 M app/Services/UserAuthorizationService.php
 M public/js/app.js
 M public/mix-manifest.json
 D public/uploads/feature_image/.DS_Store
 M resources/pos/src/__tests__/hishnaMultiWarehousePos.test.js
 M resources/pos/src/components/roles/RoleForm.js
 M resources/pos/src/components/users/UserForm.js
 M resources/pos/src/frontend/components/Category.js
 M resources/pos/src/frontend/components/PosMainPage.js
 M resources/pos/src/frontend/components/product/Product.js
 M resources/pos/src/frontend/components/product/ProductSearchbar.js
 M resources/pos/src/store/action/pos/posAllProductAction.js
 M resources/pos/src/store/action/roleAction.js
 M resources/pos/src/store/reducers/pos/posAllProductReducres.js
 M resources/pos/src/store/reducers/totalProductRecordReducer.js
 M routes/api.php
 M tests/Feature/Phase1SecurityRbacTest.php
 M tests/Feature/Phase4Step2aCustomerSupplierRouteAuthTest.php
 M tests/Feature/UserManagementSecurityTest.php
?? STOCKMATE_ALL_CATEGORIES_FINAL_VERIFICATION_REPORT.md
?? STOCKMATE_ALL_CATEGORIES_HANDOFF_REPORT.md
?? STOCKMATE_FINAL_GITHUB_HOSTINGER_DEPLOYMENT_REPORT.md
?? STOCKMATE_FULL_RBAC_ROLE_PERMISSION_AUDIT.md
?? STOCKMATE_POS_ALL_CATEGORIES_FIX_REPORT.md
?? STOCKMATE_RBAC_FINAL_CORRECTED_IMPLEMENTATION_PLAN.md
?? STOCKMATE_RBAC_FINAL_CORRECTED_PERMISSION_MATRIX.md
?? STOCKMATE_RBAC_FINAL_CORRECTED_REGRESSION_TEST_PLAN.md
?? STOCKMATE_RBAC_FINAL_PREIMPLEMENTATION_GATE.md
?? STOCKMATE_RBAC_IMPLEMENTATION_READINESS_REPORT.md
?? STOCKMATE_RBAC_P0_IMPLEMENTATION_REPORT.md
?? STOCKMATE_RBAC_P0_SECURITY_REVIEW.md
?? STOCKMATE_RBAC_P0_TEST_RESULTS.md
?? STOCKMATE_RBAC_REGRESSION_TEST_PLAN.md
?? STOCKMATE_RBAC_REMEDIATION_IMPLEMENTATION_PLAN.md
?? STOCKMATE_ROLE_TEMPLATE_PERMISSION_MATRIX.md
?? app/Console/Commands/SeedLocalQaCommand.php
?? app/Services/Rbac/
?? database/migrations/2026_12_20_000001_add_rbac_ownership_and_lifecycle_to_roles_table.php
?? database/migrations/2026_12_20_000002_create_rbac_audit_logs_table.php
?? database/migrations/2026_12_20_000003_seed_granular_report_permissions.php
?? database/seeders/LocalQaSeeder.php
?? public/js/chunks/admin-app.489f6879.js
?? public/js/chunks/admin-app.489f6879.js.LICENSE.txt
?? public/js/chunks/settings-admin.66b70d62.js
?? public/js/chunks/settings-admin.66b70d62.js.LICENSE.txt
?? resources/pos/src/__tests__/p0RbacUi.test.js
?? resources/pos/src/__tests__/posAllCategoriesPagination.test.js
?? tests/Feature/P0RbacSecurityTest.php
?? tests/Feature/P0RbacSqliteTest.php
?? tests/Feature/PosAllCategoriesPaginationTest.php
```
