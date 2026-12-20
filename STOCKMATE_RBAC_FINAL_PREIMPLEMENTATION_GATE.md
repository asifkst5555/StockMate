# STOCKMATE — FINAL PRE-IMPLEMENTATION RBAC DECISION GATE

**Project:** StockMate SaaS POS & Inventory (`/Users/macminim4/Projects/StockMate_Final`)  
**Branch:** `fix/profit-calculation-and-user-role`  
**Baseline HEAD:** `69d79b7d579c14450138bf62db176d45f99558bf`  
**Mode:** Strictly Read-Only Decision Closure & Pre-Implementation Gate  
**Reconciles:**
- [STOCKMATE_RBAC_FINAL_CORRECTED_IMPLEMENTATION_PLAN.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_FINAL_CORRECTED_IMPLEMENTATION_PLAN.md)
- [STOCKMATE_RBAC_FINAL_CORRECTED_PERMISSION_MATRIX.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_FINAL_CORRECTED_PERMISSION_MATRIX.md)
- [STOCKMATE_RBAC_FINAL_CORRECTED_REGRESSION_TEST_PLAN.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_FINAL_CORRECTED_REGRESSION_TEST_PLAN.md)
- [STOCKMATE_RBAC_IMPLEMENTATION_READINESS_REPORT.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_IMPLEMENTATION_READINESS_REPORT.md)

---

## 1. Closed Architecture & Policy Decisions (Decisions 2A–2E)

| Decision ID | Topic | Final Closed Policy |
|---|---|---|
| **2A** | **Historical Role Ownership** | Never blindly convert all historical roles into `owner-global` (`store_id = NULL`). Classify strictly from verified `model_has_roles`, `user_stores` memberships, `stores.user_id` ownership, and branch vs multi-store usage evidence: `store-specific` when branch-only evidence holds; `owner-global` ONLY when shared multi-store usage under the same verified `owner_user_id` is proven; leave ambiguous or orphaned records unchanged pending explicit operator review. |
| **2B** | **Manager Expenses Policy** | Default `Manager` template includes **`view_expenses` (`51`) and `create_expenses` (`49`) ONLY**. `edit_expenses` (`50`) is **excluded from default**, remains **opt-in**, and requires explicit Account Owner authorization. `delete_expenses` (`52`) and `manage_expenses` (`97`) are forbidden on Manager. Backend route middleware (`routes/api.php`) must be split per HTTP method (`GET` -> `view_expenses\|manage_expenses\|view_operational_reports\|manage_reports`; `POST` -> `create_expenses\|manage_expenses`; `PUT/PATCH` -> `edit_expenses\|manage_expenses`; `DELETE` -> `delete_expenses\|manage_expenses`). |
| **2C** | **Account Owner Deletion** | `AdminAPIController::destroy()` **blocks deletion (`422`) by default** while any stores, custom roles, staff users, or `model_has_roles`/`user_stores` assignments remain under the Account Owner. Exceptional deletion by `Role::SUPER_ADMIN` requires explicit audited confirmation, revokes all Sanctum tokens & sessions for the owner and staff, writes `owner_deletion_cleanup` snapshots to `rbac_audit_logs`, detaches assignments & removes custom roles/stores inside `DB::transaction()`, and deletes `$user`. `ON DELETE RESTRICT` prevents silent DB cascades, and Super Admin self/last-admin protections stay intact. |
| **2D** | **Production Data Verification** | Production schema, role assignments, and account `pos@hishn.com` ("The Lounge by Hishna") remain **UNVERIFIED**. Local `digital_inventory_pos` read-only counts MUST NOT be cited as production readiness. Only a read-only diagnostic dry-run command may be proposed for production; zero production backfill or repair is permitted in this phase. |
| **2E** | **Test Fixture Drift** | `tests/Feature/Phase1SecurityRbacTest.php::buildInMemorySchema()` (`lines 154-165`) omits `warehouses.store_id`, causing a pre-existing `:memory:` SQLite test failure. Fix via a separate, isolated test-fixture schema update (adding `warehouses.store_id` and P0/P1 test columns) without modifying any unrelated production migration. |

---

## 2. Reconciled Template Permission Sets, Canonical Names & Counts

### 2.1 Runtime Canonical-Name Resolution Rule
`RoleTemplateCatalog` MUST define all templates by **canonical permission names** and resolve live `permissions.id` (`guard_name = 'web'`) dynamically at runtime, failing loudly if any canonical permission name is missing. Hardcoded raw ID integers MUST NOT be relied upon in application logic. The IDs listed below correspond to the verified `109`-row catalog in local `digital_inventory_pos.permissions` (`1..87, 89..109, 111`; IDs `88` and `110` absent).

### 2.2 Arithmetic Reconciliation of `Manager` Default Count (`49/51 -> 48/50`)
Closing Decision **2B** removes `edit_expenses` (`50`) from `Manager` default (`view_expenses` + `create_expenses` only):
- Prior provisional total (`49` existing / `51` post-extension) included `edit_expenses` (`50`).
- Reconciled canonical total across **all 4 updated reports and this gate** is **`48` existing / `50` post-extension** (`-1` for `edit_expenses`). No placeholder permission was invented to artificially keep `49`.

### 2.3 Exact Reconciled Sets
| Template (`template_key`) | Existing 109-Catalog Count | Post-P0 Catalog Count (+8 Report Perms) | Exact Canonical Permissions & Verified DB IDs | Explicit Exclusions |
|---|---|---|---|---|
| **Store Admin** (`store_admin`) | **103 / 109** | **111 / 117** | All `view`, `create`, `edit`, `delete`, and `manage` permissions for 19 CRUD modules (`1..52, 56..71, 74..77, 80..87, 89..97, 101..104, 107, 111` = `95`), plus `setting` (`53, 98`), `dashboard` (`54, 99`), `pos_screen` (`55, 100`), `reports` (`73, 106`) = **`103`**, plus the `8` granular report perms (`+8` = **`111`**). **`[SENSITIVE]` confirmation required** for `roles`, `users`, `setting`, financial reports/exports, deletes. | `email_templates` (`72, 105`), `sms_templates` (`78, 108`), `sms_apis` (`79, 109`) excluded by default (opt-in within creator ceiling). Never grants `superadmin`, account-owner `admin`, or `subscription_owner`. |
| **Manager** (`manager`) | **48 / 109** *(Updated per 2B)* | **50 / 117** *(Updated per 2B)* | `adjustments` (`1,2,3`), `transfers` (`5,6,7`), `brands` (`13,14,15`), `warehouses` (`19`), `units` (`21,22,23`), `product_categories` (`25,26,27`), `products` (`29,30,31`), `suppliers` (`33,34,35`), `customers` (`37,38,39`), `expense_categories` (`47`), `expenses` (`49 create_expenses, 51 view_expenses`), `dashboard` (`54`), `pos_screen` (`55`), `purchase` (`56,57,58`), `sale` (`60,61,62`), `purchase_return` (`64,65,66`), `sale_return` (`68,69,70`), `quotations` (`74,75,76`), `variations` (`80,81,82`) = **`48`**; plus `view_operational_reports`, `view_sales_reports` (`+2` = **`50`**). | **0 `manage_*`, 0 `delete_*`**. Excludes `edit_expenses` (`50`, Account-Owner opt-in only), all `roles`, `users`, `setting`, `email/sms`, `edit_reports` (`73`), `manage_reports` (`106`), `view_profit_loss_reports`, `view_cost_margin_reports`, `view_stock_valuation_reports`, `view_warehouse_valuation_reports`, `view_customer_supplier_reports`, `export_custom_reports`. |
| **POS Operator** (`pos_operator`) | **8 / 109** | **8 / 117** | `view_warehouses` (`19`), `view_units` (`23`), `view_products` (`31`), `create_customers` (`37`), `view_customers` (`39`), `view_pos_screen` (`55`), `create_sale` (`60`), `view_sale` (`62`). | **0 `manage_*`, 0 `delete_*`, 0 `edit_*`**. Excludes cost (`canViewProductCost`), price override (`canOverrideProductPrice`), all reports, valuation, custom exports, imports, sale edits/deletes, register reports, settings, users, roles. |
| **Blank Custom Role** (`blank_custom`) | **0 / 109** | **0 / 117** | Empty initial selection (`[]`). | Creator ceiling and `Full Manage` distinct column enforced; any manual change marks `Custom Configuration`. |

---

## 3. Endpoint Authorization Policy (Mandated Pre-Template Hardening)

| Endpoint / Module | Closed Authorization Policy |
|---|---|
| `routes/api.php:557` Reports / Valuation / Exports / Custom Reports / Imports | **Strip `manage_pos_screen` and `manage_dashboard`.** Gate each subgroup strictly by its 8 granular report perms (`view_operational_reports`, `view_sales_reports`, `view_profit_loss_reports`, `view_stock_valuation_reports`, `view_warehouse_valuation_reports`, `view_customer_supplier_reports`, `export_custom_reports`) or `manage_reports`. Move `import-jobs/*` out of `reports` and gate solely via `ImportModuleRegistry` module permissions. |
| `ManageStockAPIController::stockValuation()` (`lines 110-134`) | Enforce `Product::canViewProductCost($user)` / `view_stock_valuation_reports\|manage_reports` in controller + route (`403` otherwise). |
| `ReportAPIController` (`stockAlerts`, `getSellingProductReport`, `getTodaySalesOverallReport`) | Strip `product_cost` and profit fields when actor lacks cost permission; `getProfitLossReport` remains restricted to `view_profit_loss_reports\|manage_reports\|ADMIN\|SUPER_ADMIN`. |
| `GET /api/users`, `GET /api/users/{user}` | **Remove `manage_reports` bypass.** Require `view_users\|manage_users`. |
| `brands`, `product-categories`, `variations`, `quotations`, `expense-categories`, `customers`, `expenses` | Split `manage_*`-only routes into per-HTTP-method granular checks (`view_*`, `create_*`, `edit_*`, `delete_*`, `manage_*`). Specifically `expenses`: `GET` (`view_expenses\|manage_expenses\|view_operational_reports\|manage_reports`), `POST` (`create_expenses\|manage_expenses`), `PUT/PATCH` (`edit_expenses\|manage_expenses`), `DELETE` (`delete_expenses\|manage_expenses`). |
| `dashboard/*` & `DashboardAPIController` | Allow `view_dashboard\|manage_dashboard`; `canViewProfitMetrics()` continues hiding profit/margin charts unless `view_profit_loss_reports\|manage_reports\|ADMIN\|SUPER_ADMIN`. |
| `sales`, `holds`, `register-entry`, `register-close`, `get-register-details`, `register-report` | Allow `view_pos_screen` on frontline POS (`POST /sales`, `capture-payment`, `holds`, own `register-entry`/`close`/`details`, `products/by-barcode`); **remove `manage_pos_screen`** from `PUT /sales`, `DELETE /sales/{id}/payment`, and `GET /register-report`. |
| `GET /api/roles/assignable` vs `/api/roles*` | `GET /api/roles/assignable` requires `create_users\|edit_users\|manage_users` (no `plan_feature:roles_permission`; returns plan-bounded system presets on basic plans or owner active roles when enabled). Custom role CRUD (`GET/POST/PUT/DELETE /api/roles`, `/api/role-templates`) keeps `plan_feature:roles_permission`. |
| `store-backups/*` (`StoreBackupController`) | Gate explicitly behind `role_or_permission:admin\|manage_setting` (plus `superadmin` where applicable); currently lacks permission middleware (`routes/api.php:121-128`). |

---

## 4. Database Migration Dependencies & Sequencing

1. **Migration A (`roles` ownership, scope, lifecycle & MySQL/SQLite unique index):**
   - Add `owner_user_id` (`FK -> users.id ON DELETE RESTRICT`), `store_id` (`FK -> stores.id ON DELETE RESTRICT`), `is_active`, `is_system`, `is_system_preset`, `template_key`, `is_customized`, `archived_at`, `deactivated_at`, `deactivated_by`.
   - Driver-safe uniqueness (`owner_scope_id = COALESCE(owner_user_id, 0)`, `store_scope_id = COALESCE(store_id, 0)` + unique `(owner_scope_id, store_scope_id, name, guard_name)`).
   - **Dependency:** Must run before `RoleResolutionService`, role lifecycle APIs, and `AdminAPIController` / `StoreRepository` delete checks.
2. **Migration B (`rbac_audit_logs`):**
   - Append-only audit log table (`unconstrained` historical target IDs + JSON snapshots) so delete/deactivation/backfill history survives role removal.
3. **Migration C (8 Granular Report Permissions + System Preset Roles):**
   - Idempotently seed the 8 granular report permissions (`guard_name = 'web'`) and `system_preset_manager` / `system_preset_pos_operator` read-only preset roles.
   - **Dependency:** Must run before `RoleTemplateCatalog` enables `Manager` or `POS Operator` report presets.
4. **Test-Fixture Isolation (Decision 2E):**
   - Update `tests/Feature/Phase1SecurityRbacTest.php::buildInMemorySchema()` to add `warehouses.store_id` and new test `roles` columns separately; zero changes to unrelated production migrations.

---

## 5. Legacy Backfill & Classification Policy

- **Local Observed Baseline (`digital_inventory_pos`, read-only):** `583` users (`67` roleless), `30` roles (`2` null-tenant system roles, `28` `1:1` tenant-to-store roles), `816` orphaned `model_has_roles`, `32` orphaned `model_has_permissions`, `8` direct `model_has_permissions` on users, `4` cross-tenant `model_has_roles`, `1` zero-permission role (`id=1 superadmin`).
- **Evidence-Based Classification Buckets (Zero `LIMIT 1`, No Blind Owner-Global):**
  1. `SYSTEM_ROLE`: `superadmin`, `admin` (`owner_user_id = NULL`, `store_id = NULL`).
  2. `STORE_SPECIFIC_VERIFIED`: `1:1` verified owner + all assigned users belong exclusively to Store `S` -> map `owner_user_id = S.user_id, store_id = S.id`.
  3. `OWNER_GLOBAL_VERIFIED`: verified single owner with `>= 2` stores + verified shared multi-store `user_stores`/assignment evidence -> map `owner_user_id = S.user_id, store_id = NULL`.
  4. `AMBIGUOUS_REQUIRES_OPERATOR_REVIEW` & `ORPHANED_REQUIRES_OPERATOR_REVIEW`: **Untouched**, reported in dry-run output for operator resolution.
  5. `ROLELESS_USERS`: **Never** auto-assigned a guessed role; remain blocked on `PendingRoleAssignmentPage` until an authorized administrator assigns an active compatible role.

---

## 6. Security Test Acceptance Criteria (All 10 Mandated Checks)

Every criterion below is mapped in [STOCKMATE_RBAC_FINAL_CORRECTED_REGRESSION_TEST_PLAN.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_FINAL_CORRECTED_REGRESSION_TEST_PLAN.md) and MUST pass on `:memory:` SQLite **and** disposable MySQL `digital_inventory_pos_testing` (plus Jest UI tests) before P2 rollout:

1. **Store Admin ceiling:** Cannot grant permissions beyond own effective ceiling (`T-PAY-03`), nor assign `superadmin`/`admin` (`T-PAY-04`), nor grant nested escalation arrays (`T-PAY-01`, `T-PAY-02`).
2. **Subscription bounds:** Role templates & presets never bypass `plan_feature:*` restrictions (`T-SUB-01`), while `GET /api/roles/assignable` keeps staff provisioning functional on multi-user lower plans.
3. **Manager restrictions:** Zero `DELETE` access across all modules (`T-MGR-01`), zero P&L / product cost / margin / stock & warehouse valuation (`T-MGR-02`), zero `PUT/DELETE /expenses` by default, and `edit_expenses` opt-in locked to Account Owner authorization (`T-MGR-04`).
4. **POS Operator restrictions:** Checkout, barcode, hold, customer add, and own register succeed (`T-POS-01`), while price override (`T-POS-02`), reports, product cost, `stock-valuation`, `warehouse-inventory-valuation`, `import-jobs`, and exports return `403` (`T-POS-03`).
5. **No direct permission bypass:** Direct `model_has_permissions` rows cannot authorize access when role is missing/inactive or override active role bounds (`T-DIRECT-01`).
6. **No cross-role unioning:** Legacy multi-role rows resolve deterministically by active-store precedence without unioning permissions across unrelated roles (`T-MS-03`).
7. **Immediate session invalidation:** Deactivating or shrinking a role immediately revokes Sanctum tokens and blocks subsequent requests (`T-LIFE-01`).
8. **Store-switch isolation:** Store switching keeps valid owner-global access (`T-MS-01`), blocks foreign/store-locked switching (`T-MS-02`, `T-MS-04`), and preserves Store Admin refresh (`T-MS-05`).
9. **Mandatory active compatible role on create/edit:** Missing, null, inactive, archived, or store-incompatible `role_id` fails transactionally with `422` (`T-PROV-01`, `T-PROV-02`, `T-PROV-03`) and UI shows `Create Role First`.
10. **Legacy roleless block:** Roleless accounts remain blocked (`403 ROLE_ASSIGNMENT_PENDING` / `/pending-role`) until an authorized admin assigns an active role (`T-LEGACY-01`).

---

## 7. Production-Only Verification Requirements

- **Before Any Production Code/Backfill Rollout:** Run a strictly **read-only** diagnostic Artisan command (`rbac:audit-role-ownership --dry-run` + schema check) on production to inspect:
  - Live `permissions` table canonical names & IDs (confirm parity with local 109 catalog).
  - Exact `roles`, `model_has_roles`, `model_has_permissions`, `user_stores`, and `users` counts, including account `pos@hishn.com` ("The Lounge by Hishna").
  - Whether any custom role in production has `>1` store per `tenant_id`, cross-owner `model_has_roles`, or direct `model_has_permissions`.
- **Zero Production Writes Now:** No production backfill, migration, or data repair may occur without operator sign-off on the dry-run report.

---

## 8. Rollback & Recovery Plan

1. **Application Rollback:** Additive schema migrations (`roles` nullable/defaulted metadata columns, `rbac_audit_logs`, new report permissions) preserve backward compatibility with existing `tenant_id` and `manage_*` columns, allowing immediate code rollback without destructive schema drops.
2. **Staged Feature Switches:** Gate `enforce_strict_role_first`, `use_owner_scoped_roles`, and `role_templates_enabled` via `config/rbac.php` flags for controlled environment rollout.
3. **Database & Audit Recovery:** Snapshot pre-backfill `roles`, `model_has_roles`, and `model_has_permissions` tables before any operator-approved P3 execution; every P1/P3 mutation writes an immutable recovery payload to `rbac_audit_logs`.

---

## 9. Remaining Blockers & Final Pre-Implementation Gate Verdict

### Open Pre-Implementation Blockers (Must Clear During P0/Prod Audit)
1. **P0 Security Gate Required Before Template Exposure:** `brands`, `product-categories`, `variations`, `quotations`, `expenses`, `expense-categories`, `customers`, `dashboard`, `pos_screen`, `GET /api/users`, `routes/api.php:557`, and `ManageStockAPIController::stockValuation()` MUST be fixed in P0 before `Manager` or `POS Operator` templates are exposed in UI/API.
2. **Production Database State UNVERIFIED:** Cannot verify `pos@hishn.com` or production role ownership distribution until the read-only production dry-run runs.
3. **SQLite Test Schema Drift:** `Phase1SecurityRbacTest::buildInMemorySchema()` must add `warehouses.store_id` in its isolated test-fixture fix before full PHPUnit `:memory:` green gate can be claimed.

### Final Classification by Area
| Architecture Area | Final Gate Classification |
|---|---|
| 1. Role Ownership, Multi-Store Isolation & Store Switching Architecture | **PASS** |
| 2. Database Foreign Keys (`ON DELETE RESTRICT`) & Deletion Lifecycles (Decisions 2C) | **PASS** |
| 3. Evidence-Based Backfill & Dry-Run Policy (Decision 2A) | **PASS** |
| 4. Flat Permission Pipeline & Creator Ceiling Enforcement | **PASS** |
| 5. Role-First Provisioning, Role Lifecycle & Subscription Deadlock Fix | **PASS** |
| 6. Role Templates (`Store Admin` 103/111, `Manager` 48/50 per 2B, `POS Operator` 8/8, `Blank` 0) | **CONDITIONAL PASS** *(Blocked on P0 route/controller split before enabling)* |
| 7. Financial & Valuation Reporting Separation | **CONDITIONAL PASS** *(Blocked on P0 `routes/api.php:557` + `stockValuation()` fix + 8 report perms)* |
| 8. Test Fixture Compatibility (`Phase1SecurityRbacTest` SQLite drift — Decision 2E) | **CONDITIONAL PASS** *(Requires isolated test-fixture update during P0)* |
| 9. Production Database & `pos@hishn.com` Root Cause Verification (Decision 2D) | **UNVERIFIED** *(Requires read-only production diagnostic dry-run before any P3 repair)* |

**GATE STATUS:** Ready for **P0 implementation ONLY** upon explicit user approval. Do not implement templates (`P2`) before P0 route hardening passes all negative tests, and do not execute any production repair before production dry-run verification.
