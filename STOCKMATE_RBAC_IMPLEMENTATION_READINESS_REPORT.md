# STOCKMATE — FINAL RBAC IMPLEMENTATION READINESS REPORT

**Project:** StockMate SaaS POS & Inventory (`/Users/macminim4/Projects/StockMate_Final`)  
**Branch:** `fix/profit-calculation-and-user-role`  
**Baseline HEAD:** `69d79b7d579c14450138bf62db176d45f99558bf`  
**Execution Mode:** Read-Only Verification & Architecture Readiness Gate (Zero code/DB/migration mutations performed).

---

## 1. Readiness Verdict Summary by Architecture Area

| Architecture Area | Status | Controlling Rationale |
|---|---|---|
| **1. Role Ownership, Multi-Store Isolation & Switching** | **PASS (Design)** | Verified `'tenant'` global scope defect in `app/Models/Role.php:47-58`; corrected schema (`owner_user_id` + nullable `store_id`) and deterministic `RoleResolutionService` resolve multi-store refresh/switching without permission unioning or cross-owner leakage. |
| **2. Database Foreign-Key & Deletion Lifecycle** | **PASS (Design)** | Rejected unsafe `store_id ON DELETE SET NULL` and `owner_user_id ON DELETE CASCADE`. Both FKs lock to `ON DELETE RESTRICT` with explicit transactional cleanup in `StoreRepository::deleteStore()` and `AdminAPIController::destroy()`. |
| **3. Legacy Role Backfill & Integrity Classification** | **PASS (Design)** | Rejected `LIMIT 1` heuristic and blind `owner-global` conversion; classifies via verified assignments, `user_stores` membership, ownership, and branch vs cross-store evidence (`store-specific` vs `owner-global` vs unchanged `ambiguous`/`orphaned`). Local `digital_inventory_pos` verified read-only (`30` roles); production remains `UNVERIFIED`. |
| **4. Permission Payload Normalization & Creator Ceiling** | **PASS (Design)** | Verified nested-array escalation in `RoleForm.js:135-157`, `RoleRepository.php:49,68`, and `UserAuthorizationService.php:276-319`. Replaced with strict flat `permissions: int[]` validation + explicit `Full Manage` UI column + server-side ceiling. |
| **5. Least-Privilege Role Templates (`Store Admin`, `Manager`, `POS Operator`)** | **CONDITIONAL PASS** *(P0 Gate Required)* | Exact permission sets verified against live `109`-row `permissions` table. **Condition:** Templates `Manager` and `POS Operator` MUST NOT be enabled until P0 splits `manage_*`-only routes (`brands`, `product_categories`, `variations`, `quotations`, `expenses`, `expense_categories`, `customers`, `dashboard`, `pos_screen`), strips `manage_pos_screen` from `routes/api.php:557` & `PUT/DELETE sales`, and secures `ManageStockAPIController::stockValuation()`. |
| **6. Sensitive Financial & Valuation Reporting** | **CONDITIONAL PASS** *(P0 Gate Required)* | Verified `Product::canViewProductCost()`, `DashboardAPIController::canViewProfitMetrics()`, `ReportAPIController::getProfitLossReport()`, and `WarehouseInventoryValuationService::getValuation()` already check cost/report privileges, **while** `ManageStockAPIController::stockValuation()` (`lines 110-134`) and `routes/api.php:557` (`permission:manage_reports\|manage_dashboard\|manage_pos_screen`) currently expose valuation & exports to POS/dashboard roles. Requires P0 fix + 8 granular report permissions. |
| **7. Role-First User Provisioning & Subscription Deadlock** | **PASS (Design)** | Verified `CreateUserRequest`, `UpdateUserRequest`, `UserRepository`, `StoreRestoreService`, and `GET /api/roles` `plan_feature:roles_permission` deadlock (`routes/api.php:171`). Solved via `GET /api/roles/assignable` preset separation + mandatory `role_id` + transactional assignment + `Create Role First` UI gate. |
| **8. Role Lifecycle & Token Revocation** | **PASS (Design)** | Verified `UserAuthorizationService::revokeUserSessionsAndTokens()` exists for immediate Sanctum/session revocation upon role deactivation, permission shrink, or reassignment; hard delete blocked when `model_has_roles` > 0. |
| **9. Pre-Existing Baseline Code & Test Environment** | **CONDITIONAL PASS** *(1 Pre-Existing Test Issue Noted)* | Targeted Jest (`4 suites, 14/14 passed`) and MySQL testing suites (`UserRoleAndLoginRegressionTest`, `UserManagementSecurityTest`, `PhaseH2RouteAuthorizationTest`) pass; `Phase1SecurityRbacTest` has 1 pre-existing schema failure (`warehouses.store_id` missing in `:memory:` schema builder) unrelated to our read-only review. |

---

## 2. All Critical Corrections & Resolved Contradictions

1. **Rejected `roles.store_id ON DELETE SET NULL` (Critical Fix):** Prior plan `§8.1` allowed `SET NULL` on store delete. Since `store_id = NULL` grants access across **all** stores owned by `owner_user_id`, store deletion would silently escalate a single-store role to multi-store access. Corrected to `ON DELETE RESTRICT` + explicit role assignment/archival check before store deletion.
2. **Rejected `roles.owner_user_id ON DELETE CASCADE` (Critical Fix):** Deleting an Account Owner would silently cascade-delete roles and `model_has_roles` history. Corrected to `ON DELETE RESTRICT` + explicit transactional teardown + `rbac_audit_logs` snapshot in `AdminAPIController::destroy()`.
3. **Rejected `LIMIT 1` Backfill & Blind Owner-Global Conversion (Data Safety Fix):** Replaced arbitrary `LIMIT 1` and blanket `store_id = NULL` defaults with deterministic evidence-based classification (`store-specific` vs `owner-global` vs `ambiguous`/`orphaned` left unchanged) + mandatory dry-run report.
4. **Removed All `manage_*` Permissions from `Manager` Template & Enforced Decision 2B (Security Fix):** Prior matrix included `manage_product_categories`, `manage_brands`, `manage_variations`, `manage_quotations`, `manage_expenses`, and `manage_reports` in `Manager`, which in current `routes/api.php` actually grants `DELETE` + P&L + cost valuation + bulk exports! Corrected Manager to **0 `manage_*`, 0 `delete_*`**, and restricted `expenses` default strictly to `view_expenses` + `create_expenses` (`edit_expenses` excluded from default; Account-Owner opt-in only) -> **48 existing / 50 post-extension**, strictly `view/create/edit` ONLY after P0 splits those routes.
5. **Removed `manage_pos_screen` from `POS Operator` & Valuation/Report Routes (Security Fix):** Prior matrix overlooked that `routes/api.php:557` allows `manage_pos_screen` across `/api/stock-valuation`, `/warehouse-inventory-valuation`, `/custom-reports/*`, `/import-jobs/*`, and Excel exports, and `routes/api.php:364` allows `manage_pos_screen` to edit/delete sale payments. Corrected POS Operator to **`view_pos_screen` (55)** + 7 granular `view_*/create_*` IDs after P0 route cleanup.
6. **Resolved `GET /api/roles` Subscription Deadlock Without Weakening Paywall:** Instead of removing `plan_feature:roles_permission` from custom role management (`GET /api/roles`), introduced `GET /api/roles/assignable` (allowed for `create_users|edit_users|manage_users`, returning read-only plan-bounded system presets on basic plans and owner custom roles on advanced plans).
7. **Resolved Local Catalog Count Discrepancy (`109` DB Rows, Gaps at IDs `88` & `110`):** Verified live `digital_inventory_pos.permissions` has `109` rows numbered `1..87, 89..109, 111` (all `guard_name = 'web'`). Templates reference verified IDs only.

---

## 3. Exact Template Permission Summary

| Template Key | Display Name | Existing Catalog Count (109-row DB) | Post-P0 Catalog Count (+8 Granular Report Perms) | Key Boundaries & Gates |
|---|---|---|---|---|
| `store_admin` | **Store Admin** | **103 / 109** *(Excludes `72, 105, 78, 108, 79, 109` by default)* | **111 / 117** | Not `superadmin`, not Account Owner `admin`; creator ceiling enforced; `[SENSITIVE]` confirmation required for `roles`, `users`, `setting`, financial reports/exports, and deletes. |
| `manager` | **Manager** | **48 / 109** | **50 / 117** *(+`view_operational_reports`, `view_sales_reports`)* | **0 `manage_*`, 0 `delete_*`**. `expenses`: `view_expenses` + `create_expenses` only (`edit_expenses` opt-in requires Account Owner authorization). Cannot view product cost, override POS prices, view P&L, view stock/warehouse valuation, export custom reports, or administer users/roles/settings. Requires P0 route split first. |
| `pos_operator` | **POS Operator** | **8 / 109** (`19, 23, 31, 37, 39, 55, 60, 62`) | **8 / 117** | **0 `manage_*`, 0 `delete_*`, 0 `edit_*`**. POS terminal, barcode scan, holds, quick walk-in customer add, sale create/payment, own shift register. Zero cost, price override, or financial reports. Requires P0 route cleanup first. |
| `blank_custom` | **Blank Custom Role** | **0 / 109** | **0 / 117** | Starts empty; `Full Manage` is an explicit separate column; manual edits to any template flip indicator to `Custom Configuration`. |

*(Exact per-ID breakdown and API Endpoint Authorization Matrix are documented in `STOCKMATE_RBAC_FINAL_CORRECTED_PERMISSION_MATRIX.md`.)*

---

## 4. Verified Read-Only Database Baseline (`digital_inventory_pos`)

Executed under `SET SESSION TRANSACTION READ ONLY` (no records modified):
- `total_users`: **583**
- `users_without_roles`: **67**
- `orphaned_model_has_roles`: **816**
- `orphaned_model_has_permissions`: **32**
- `users_with_direct_model_has_permissions`: **8**
- `roles_without_tenant` (`roles.tenant_id IS NULL`): **2** (`id=1 superadmin`, `id=2 admin`)
- `custom_roles_ambiguous_stores`: **0** (all **28** non-system roles in local DB map `1:1` to 1 store and 1 `stores.user_id`)
- `cross_tenant_model_has_roles`: **4**
- `roles_with_zero_permissions`: **1** (`id=1 superadmin`, which uses `superadmin` role check rather than `role_has_permissions`)
- **Production Database Status:** **UNVERIFIED** (read-only checks ran solely against local `digital_inventory_pos`; production row counts and schema state must be inspected via dry-run command on production prior to P3 execution).

---

## 5. Implementation & Test Acceptance Criteria

1. **Zero Escalation:** Passing nested arrays to `POST/PUT /api/roles`, checking `view_*` in UI, or having a lower-privilege actor attempt to assign `manage_*`/`superadmin`/`admin` returns HTTP `403`/`422` and zero unintended grants.
2. **All Negative Matrix Cases Green:** Manager cannot `DELETE` any resource or access P&L / cost / stock valuation; POS Operator cannot override prices, view costs, hit `/api/stock-valuation`, or mutate historical sales; Store Admin cannot escalate to `superadmin` or account-owner `admin` or cross tenants.
3. **Multi-Store Continuity:** Custom owner-global role survives `POST /api/change-store/{store}` and browser refresh without redirecting to `/pending-role`; store-locked role rejects access/switching to foreign stores.
4. **Immediate Revocation & FK Safety:** Deactivating a role invalidates active Sanctum tokens immediately; deleting a store with assigned store-specific roles is rejected (`ON DELETE RESTRICT`); creating a staff user without an active compatible role is impossible via API or UI.
5. **Dual-Env Test Pass:** Full regression suites pass on both `:memory:` SQLite and `digital_inventory_pos_testing`, plus Jest unit tests pass cleanly with zero regressions on POS checkout, register, and barcode scan.

---

## 6. Closed Decisions & Remaining Pre-Implementation Items

All open policy questions (1–5) from the initial readiness pass are now **CLOSED**:
1. **Historical Role Ownership (Closed — Decision 2A):** Never blindly convert historical roles to owner-global. Classify deterministically from verified role assignments, `user_stores` memberships, `stores.user_id` ownership, and historical usage (`owner-global` only when shared multi-store usage under the same owner is proven; `store-specific` when branch-only evidence holds; leave ambiguous/orphaned records untouched for explicit operator review).
2. **Manager `expenses` Policy (Closed — Decision 2B):** Default strictly `view_expenses` (51) + `create_expenses` (49). `edit_expenses` (50) remains opt-in requiring explicit Account Owner authorization; no `delete_expenses` or `manage_expenses`. Backend route policy split per HTTP method. Exact Manager canonical total = **48 existing / 50 post-extension**.
3. **Account Owner Deletion (Closed — Decision 2C):** Block deletion by default while staff, roles, or assignments remain; allow deletion only after explicit audited cleanup & token revocation with Super Admin platform protections intact (`ON DELETE RESTRICT` prevents silent cascades).
4. **Production Database State (Closed — Decision 2D):** Production schema, role assignments, and `pos@hishn.com` remain **UNVERIFIED**. Only a read-only diagnostic dry-run is permitted; zero production backfill/repair in this phase.
5. **SQLite `warehouses.store_id` Schema Drift (Closed — Decision 2E):** Documented in `tests/Feature/Phase1SecurityRbacTest.php` (`buildInMemorySchema()`, lines `154-165` missing `store_id` on `warehouses`). Fix via a separate isolated test-fixture correction without altering unrelated production migrations.

---

## 7. Deliverables Inventory & Verification Gate Confirmation

### New Report Files Created
1. `STOCKMATE_RBAC_FINAL_CORRECTED_IMPLEMENTATION_PLAN.md`
2. `STOCKMATE_RBAC_FINAL_CORRECTED_PERMISSION_MATRIX.md`
3. `STOCKMATE_RBAC_FINAL_CORRECTED_REGRESSION_TEST_PLAN.md`
4. `STOCKMATE_RBAC_IMPLEMENTATION_READINESS_REPORT.md`

### Strict Read-Only Compliance Confirmation
- No application source code was modified.
- No database migrations were created or executed.
- No database records, roles, permissions, or users were modified or seeded.
- No commit, push, merge, deployment, stash, reset, or discard was performed.
- All pre-existing uncommitted changes and all prior audit/plan files were preserved untouched.
