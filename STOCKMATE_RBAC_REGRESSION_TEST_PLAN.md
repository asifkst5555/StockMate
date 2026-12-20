# STOCKMATE — RBAC REGRESSION & SECURITY TEST PLAN

**Project:** `/Users/macminim4/Projects/StockMate_Final`  
**Branch:** `fix/profit-calculation-and-user-role` (`HEAD`: `69d79b7d579c14450138bf62db176d45f99558bf`)  
**Date:** 2026-12-20  
**Scope:** Backend PHPUnit (Feature/Unit), Frontend Jest, and Post-Implementation Browser Verification Plan

---

## 1. Test Environment & Safety Rules

- **Database Isolation:** All PHPUnit tests MUST comply with [tests/TestDatabaseGuard.php](file:///Users/macminim4/Projects/StockMate_Final/tests/TestDatabaseGuard.php): run strictly on `:memory:` SQLite or approved disposable MySQL test DB (`digital_inventory_pos_testing`) with `DatabaseTransactions`. Never target `digital_inventory_pos` or production.
- **Pre-existing Baseline Note:** [Phase1SecurityRbacTest.php](file:///Users/macminim4/Projects/StockMate_Final/tests/Feature/Phase1SecurityRbacTest.php) currently has 1 pre-existing schema-stub failure (`warehouses.store_id` missing in its `buildInMemorySchema()`) that should be updated alongside P0/P1 work.

---

## 2. Backend PHPUnit Regression Matrix (`tests/Feature/`)

### 2.1 Role Templates & Exact Permission Persistence (`RoleTemplateAndPermissionTest.php`)
1. **Template Catalog Endpoint (`GET /api/role-templates`):**
   - Store Admin receives `store_admin`, `manager`, `pos_operator` with exact IDs matching live `permissions` table.
   - Sub-user with `manage_roles` but without `manage_setting` receives templates capped/flagged within their own permission ceiling (cannot request `manage_setting`).
   - Unauthenticated / Cashier without role-management permission receives `403`.
2. **Exact Least-Privilege Persistence (Negative Escalation):**
   - Creating a role from **POS Operator** template persists **exact** 8 permissions (`manage_pos_screen`, `view_pos_screen`, `view_products`, `view_customers`, `create_customers`, `view_sale`, `create_sale`, `view_warehouses`) and **zero** `manage_products`, `manage_sale`, `manage_customers`, `manage_reports`, `manage_users`, `manage_roles`, `manage_setting`.
   - Creating a role with `view_products` ONLY (even if legacy nested payload `{ id: manage_products_id, child_permission: [view_products_id] }` is sent) **does NOT** grant `manage_products` (`POST /api/products` -> `403`; `Product::canViewProductCost()` -> `false`; POS price override -> `403`).
   - Creating a role from **Manager** template persists exact non-destructive permissions with **zero** `delete_*`, `*_users`, `*_roles`, `*_setting`, `edit_reports`.
3. **Sub-User Role Permission Ceiling (`RBAC-CRIT-04`):**
   - Staff with `manage_roles` + `view_products` + `create_products` CAN create a role with `view_products` (`201`) and CANNOT create a role with `manage_setting` or `delete_products` (`403`).
   - Tampered/non-existent permission IDs return `422`/`403` cleanly.
4. **Template Customization & Subscription Independence:**
   - Selecting `pos_operator` and removing `create_customers` or adding `view_quotations` saves customized permissions accurately (`is_customized = true`).
   - Enabling a subscription feature does not grant template permissions not persisted in `role_has_permissions`.

### 2.2 Role-First User Creation & Inactive Role Rejection (`UserRoleAndLoginRegressionTest.php`)
5. **Missing / Null / Empty / Invalid `role_id`:** `POST /api/users` returns `422` and creates 0 `users` rows.
6. **Inactive Role Rejection (`RBAC-CRIT-03`):**
   - `POST /api/users` and `PUT /api/users/{id}` with `role.status = 0` return `422` (`Selected role is inactive`).
7. **Admin / Super Admin Escalation Prevention:** Tenant actor assigning `admin` or `superadmin` role returns `403`.
8. **Cross-Tenant & Store-Scoped Role Rejection:**
   - Tenant A assigning Tenant B role returns `403`.
   - Assigning a branch-restricted role (`role.store_id = Store A`) to a user assigned only to `Store B` returns `422`/`403`.
9. **Quota Lock Inside Transaction:** Concurrent/quota-limit `POST /api/users` rolls back cleanly with `403 QUOTA_EXCEEDED` and leaves zero orphaned `users` or `model_has_roles`.
10. **Role Listing When `roles_permission` Feature Disabled & >10 Roles (`RBAC-HIGH-03`, `RBAC-MED-01`):**
    - Store Admin on a plan with `roles_permission = 0` can still `GET /api/roles` (`200`) to select existing active roles for user creation, while `POST/PUT/DELETE /api/roles` returns `403`.
    - Store Admin with `15` active roles receives all `15` in `GET /api/roles?per_page=all` (or `page[size]=100`).
11. **Super Admin Bootstrap & Registration:**
    - `POST /api/register` creates user with `Role::ADMIN` + `Store` + `MultiTenant` + `UserStore`.
    - `POST /api/sadmin/admin-users` and `POST /api/sadmin/super-admins` succeed for Super Admin and return `403` for Store Admin.

### 2.3 Multi-Store Login, Store Switching & Browser Refresh (`MultiStoreRbacResolutionTest.php`)
12. **Multi-Store Role Resolution (`RBAC-CRIT-01`):**
    - Store Admin owns Store 1 (`T1`) and Store 2 (`T2`). Creates custom role R while active on Store 1. Creates Staff User U assigned to Store 2 (`user.tenant_id = T2`) with Role R.
    - Verify `POST /api/login` returns `has_role: true`, `roles: R.name`, non-empty `permissions`.
    - Verify `GET /api/config` (with `auth:sanctum` active!) returns **`has_role: true`**, `roles: [R.name]`, matching `permissions` — **NOT** `has_role: false`.
13. **Store Switching (`POST /api/change-store/{store}`):**
    - Staff user assigned to Store 1 and Store 2 switches active store to Store 2; subsequent `GET /api/config` and permitted APIs (`GET /api/products`, `POST /api/sales`) succeed with `200`, while unauthorized Store 3 returns `403`.
14. **Cross-Owner Role Corruption Defense:**
    - Even if a DB record were manually linked across different Account Owners, `RoleResolutionService` denies the foreign role (`has_role: false`, `403`).

### 2.4 Role Lifecycle, Deactivation, Deletion & Cache (`RoleLifecycleTest.php`)
15. **Role Deactivation While Users Assigned:**
    - Store Admin deactivates Role R (`POST /api/roles/{id}/status`).
    - Existing user holding Role R logs in (`POST /api/login`) -> `has_role: false`, `permissions: []`.
    - Existing user's previously issued Sanctum token calling `GET /api/products` or `POST /api/sales` immediately receives `403` (`EnsureUserHasActiveRole`).
    - Store Admin reactivates Role R -> user regains exact permissions without re-assignment.
16. **Role Deletion & Sibling Store Deletion Protection (`RBAC-HIGH-05`):**
    - `DELETE /api/roles/{id}` blocked (`422`) while `model_has_roles` count `> 0`; succeeds (`200`) after users are reassigned to another active role.
    - `DELETE /api/stores/{store2}` blocked (`422`) if any role tied to Store 2 is assigned to active users of Store 1.
17. **Permission Cache Invalidation:**
    - Updating Role R (`PUT /api/roles/{id}`) to remove `create_sale` immediately returns `403` on the next `POST /api/sales` request using the same user's existing token.
18. **System Role Protection:** Cannot rename, deactivate, or delete `superadmin` (`id=1`) or `admin` (`id=2`).

### 2.5 API Security, Direct Permissions & Restore Hardening (`ApiAuthorizationHardeningTest.php`)
19. **Legacy Roleless User & Direct `model_has_permissions` Bypass Prevention (`RBAC-HIGH-06`):**
    - Legacy user with `0` roles AND a direct row in `model_has_permissions` (e.g. `manage_transfers`) gets `has_role: false, permissions: []` on `/api/login` & `/api/config` AND receives `403` on `/api/transfers`, `/api/settings`, `/api/permissions`, `/api/taxes`, `/api/payment-methods`, `/api/brands`, `/api/product-categories`, `/api/units`, `/api/expense-categories`.
    - Roleless user STILL succeeds (`200`) on `/api/config`, `/api/front-setting`, `/api/edit-profile`, `POST /api/logout`.
20. **POS Operator vs Financial Reports (`RBAC-HIGH-02`):**
    - POS Operator receives `200` on `/api/settings`, `/api/taxes`, `/api/payment-methods`, `/api/brands`, `/api/product-categories`, `/api/customers`, `/api/products`, `POST /api/sales`, `GET /api/today-sales-overall-report`, `GET /api/get-register-details`.
    - POS Operator receives **`403`** on `/api/profit-loss-report`, `/api/warehouse-inventory-valuation`, `/api/stock-valuation`, `/api/custom-reports/modules`, `/api/import-jobs/modules`, `/api/users`, `/api/roles`, `PUT /api/settings`, `DELETE /api/sales/{id}`, `POST /api/products`.
21. **Subscription Restrictions:**
    - When plan disables `pos_management`, `AuthController::login` & `GET /api/config` both omit `manage_pos_screen`, and `POST /api/sales` returns `403`.
22. **Store Restore Role Integrity (`RBAC-HIGH-07`):**
    - Restoring a store backup restores owner roles first and never activates a user with `0` roles.

---

## 3. Frontend Jest Test Matrix (`resources/pos/src/__tests__/`)

1. **`RoleTemplateSelector` & `RoleForm` (`roleTemplateAndMatrix.test.js`):**
   - Renders 3 template cards (`Store Admin`, `Manager`, `POS Operator`).
   - Selecting `POS Operator` populates exact 8 child/POS permissions, updates permission count badge, and **does NOT** auto-save.
   - Toggling an extra permission switches badge to `Custom Configuration`.
   - Checking `view_products` only submits `[view_products_id]` (never `manage_products_id`).
   - Submitting edited role preserves manual customizations and disables Save while request is in flight.
2. **`Role` List (`roleLifecycleUi.test.js`):**
   - Displays Active/Inactive badge, assigned user count, status toggle action, and delete-blocked reassignment guidance.
3. **`UserForm`, `CreateUser`, `EditUser`, `UserDetail` (`roleFirstUserWorkflow.test.js`):**
   - When 0 active roles exist: `UserForm` renders `"Create Role First"` card with button to `/user/roles/create` and disables user submission.
   - When only inactive roles exist: inactive roles are unselectable / blocked with explanation.
   - In `EditUser`: ignores stale Redux `users` record for a different `id`; changing ONLY `stores` checkboxes enables the Save button.
   - `UserDetail` renders assigned role badge (or `"No Role Assigned"`) and store names.
4. **Auth Guards & Browser Refresh (`pendingRoleAndProfitUi.test.js` + `authRefreshResilience.test.js`):**
   - Browser refresh simulation (`loginUser = {}` while `allConfigData = { role: 'admin', roles: ['admin'], has_role: true, permissions: [...] }`): Store Admin retains access to `/user/store` and `/user/payment-methods` without `403 Access Denied`.
   - Roleless user (`has_role: false`) renders `PendingRoleAssignmentPage` (`Role Assignment Pending`).
   - User with deactivated role (`role_status: 'inactive'`) renders clear recovery message.
   - Clicking `"Check Access Again"` after role assignment redirects to allowed workspace (e.g. `/user/pos` for POS Operator) without hitting `/user/dashboard` `Access Denied`.

---

## 4. End-to-End Browser Verification Checklist (Post-Implementation QA)

Using a disposable QA tenant (cleaned up after verification, never touching production):
1. Create a new Store Admin -> verify zero custom roles -> visit `/user/users/create` -> confirm **"Create Role First"** blocker + link to `/user/roles/create`.
2. Open `/user/roles/create` -> select **POS Operator** template -> verify matrix selection & count -> customize 1 permission -> verify **`Custom Configuration`** badge -> save role -> verify DB `role_has_permissions` contains exact IDs without `manage_products`.
3. Create Cashier user with that active role across 2 stores -> log in as Cashier -> verify landing on `/user/pos`, checkout works, price override/cost hidden, `/user/profit-loss-report` shows `Access Denied`, store switch to Store 2 keeps role active, browser refresh (`F5`) preserves workspace.
4. Deactivate Cashier's role -> refresh / click in Cashier session -> verify immediate access revocation + recovery screen.
5. Reactivate role -> verify workspace access restores cleanly.
