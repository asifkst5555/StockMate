# STOCKMATE — RBAC REMEDIATION & ROLE TEMPLATE IMPLEMENTATION PLAN

**Project:** `/Users/macminim4/Projects/StockMate_Final`  
**Branch:** `fix/profit-calculation-and-user-role` (`HEAD`: `69d79b7d579c14450138bf62db176d45f99558bf`)  
**Date:** 2026-12-20  
**Status:** Audit & Architecture Plan Only (Pending Approval — No Code or DB Changes Made)

---

## 1. Executive Summary

StockMate's RBAC architecture suffers from four critical defects and seven high-severity gaps across role scoping, permission persistence, role lifecycle, multi-store resolution, API endpoint protection, and role-first user creation UX. These defects directly explain the `"Account Access Restricted — Role Assignment Pending"` lockout experienced by multi-store and legacy users (including the `pos@hishn.com` / "The Lounge by Hishna" multi-store pattern), while also exposing a `manage_*` privilege-escalation flaw during role creation.

This plan defines a phased, backward-compatible remediation (`P0` → `P1` → `P2` → `P3`) that:
1. Fixes multi-store role resolution without weakening tenant isolation.
2. Eliminates `manage_*` privilege escalation from nested permission array flattening.
3. Adds a complete role lifecycle (`status` activation/deactivation, safe deletion/archival, duplication, cache invalidation).
4. Enforces the **Role First → Permission Configuration → User Creation → Role Assignment → Login → Authorized Workspace** workflow on both backend and frontend.
5. Introduces a **Hybrid Role Template System** (**Store Admin**, **Manager**, **POS Operator**) above the existing granular matrix while preserving 100% manual customization.
6. Classifies and hardens all API routes without breaking legitimate POS or Store Admin workflows.

---

## 2. Revalidated Audit Findings

All findings from [STOCKMATE_FULL_RBAC_ROLE_PERMISSION_AUDIT.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_FULL_RBAC_ROLE_PERMISSION_AUDIT.md) were revalidated directly against current source code and read-only local DB inspection (`digital_inventory_pos`):

### 2.1 Revalidated Issue Status

| ID | Finding | Revalidation Status |
|---|---|---|
| `RBAC-CRIT-01` | Multi-store `Role` global scope (`Role::booted()`) hides valid sibling-store roles on `/api/config` & `/api/change-store/{store}` | **Confirmed** (`app/Models/Role.php:47-58`, `UserAPIController::config:242`) |
| `RBAC-CRIT-02` | `RoleForm.js` nested `{ id, child_permission }` flattened by Spatie `collectPermissions()` grants `manage_*` when only `view_*` is selected | **Confirmed** (`RoleForm.js:135-157`, `RoleRepository.php:49,68`) |
| `RBAC-CRIT-03` | Missing role activation/deactivation lifecycle (`roles` has no `status`/`is_active` column) | **Confirmed** (`SHOW COLUMNS FROM roles`) |
| `RBAC-CRIT-04` | `UserAuthorizationService::assertCanManageRolePermissions()` ignores nested arrays, breaking sub-user role management and skipping nested ID validation | **Confirmed** (`UserAuthorizationService.php:291-319`) |
| `RBAC-HIGH-01` | Missing `"Create Role First"` gate in `UserForm.js` when 0 assignable roles exist | **Confirmed** (`UserForm.js:486-501`) |
| `RBAC-HIGH-02` | Unprotected `GET` endpoints (`/api/permissions`, `/api/settings`, `/api/brands`, `/api/product-categories`, `/api/units`, `/api/variations`, `/api/expense-categories`, `/api/taxes`, `/api/payment-methods`) | **Confirmed** (`routes/api.php:125,153,183,216,253,436,454,486,493`) |
| `RBAC-HIGH-03` | `GET /api/roles` gated by `plan_feature:roles_permission` blocks user creation when custom-role feature is off | **Confirmed** (`routes/api.php:159-161`) |
| `RBAC-HIGH-04` | Browser refresh clears `loginUser.roles` (`authReducer = {}`), breaking `/user/store` & `/user/payment-methods` for Store Admins | **Confirmed** (`AdminApp.js:39-40`, `App.js:122-131`) |
| `RBAC-HIGH-05` | Sibling store deletion cascades `tenants -> roles -> model_has_roles`, making other-store staff roleless | **Confirmed** (`StoreRepository.php:291-324`) |
| `RBAC-HIGH-06` | Direct `model_has_permissions` rows can bypass `!$hasRole` at API middleware despite `permissions: []` in `/api/config` | **Confirmed** (`40` rows in `model_has_permissions`, Spatie `hasPermissionTo()`) |
| `RBAC-HIGH-07` | `StoreRestoreService::restore()` silently skips missing `role_id` when restoring `model_has_roles`, creating active roleless users | **Confirmed** (`StoreRestoreService.php:629-665`) |
| **Additional Finding** | `routes/api.php:557` allows `manage_pos_screen` on `/api/*-report*` & `/api/custom-reports/*` & `/api/import-jobs/*`; `POST /api/customers` lacks `create_customers`; `RoleForm.js` lacks explicit `manage_*` vs `edit_*` mapping for `manage_*`-only modules (`reports`, `setting`, etc.) | **Confirmed** (`routes/api.php:301,557`, `GenerateCrudPermissionsSeeder.php:27`) |

### 2.2 Revalidated Local DB Baseline (`digital_inventory_pos`, Read-Only)
*(Local dev/QA database only — does NOT represent production data; `pos@hishn.com` does not exist locally.)*
- `583` users (`583` active): **`67`** users without roles (`64` `C2B5SubA_*` test/legacy records + `3` non-`c2b5` records: `8322`, `9184`, `9852`).
- **`816`** orphaned `model_has_roles` rows (`role_id = 2`, missing user); `0` missing role.
- **`40`** `model_has_permissions` rows (**`32`** orphaned, **`8`** on `C2B5SubA` users).
- **`4`** cross-tenant role mismatches (`549`, `550`, `553`, `554`).

---

## 3. Root Cause Analysis

1. **Why "Role Assignment Pending" Happens:**
   - **Legacy / Unassigned Users:** Prior to `CreateUserRequest` enforcing `role_id`, users could be created (or restored via `StoreRestoreService`) without a `model_has_roles` entry.
   - **Multi-Store `Role` Global Scope Collision:** Custom roles were given `roles.tenant_id` (a single branch store's tenant), and `Role::booted()` added a global scope filtering `roles.tenant_id = Auth::user()->tenant_id`. Because `Auth::hasUser()` is `false` on `POST /api/login` and `true` on `GET /api/config`, any multi-store user whose active `users.tenant_id` does not match their assigned `roles.tenant_id` (e.g., created under sibling store or after `POST /api/change-store/{store}`) passes login and is immediately locked out on `/api/config`.
2. **Why Permission Escalation Happens in Role Creation:**
   - `PermissionRepository::getPermission()` groups permissions under `manage_*` parents, and `RoleForm.js` has only `View / Create / Update / Delete` checkboxes (no explicit `manage_*` toggle). Because `reports`, `setting`, `email_templates`, `sms_templates`, `sms_apis`, `brands`, `product_categories`, `variations`, `expense_categories`, `expenses`, and `quotations` rely on `manage_*` in `routes/api.php`, `RoleForm.js` sent `{ id: parent_manage_id, child_permission: [...] }`. Spatie's `collect()->flatten()` flattened the parent ID on *all* modules — silently granting `manage_products`, `manage_users`, `manage_sale`, etc., whenever a user checked only `view_*`.

---

## 4. Proposed Architecture

### 4.1 Role Ownership & Multi-Store Resolution Strategy

**Core Principle:** Roles belong to a **Business / Account Owner (`owner_user_id`)** and may optionally be scoped to a **specific branch store (`store_id`)** or valid across **all stores owned by that Account Owner (`store_id IS NULL`)** — they must NEVER disappear because an authenticated user switched their active branch store!

1. **Remove `Role::booted()` `'tenant'` Global Scope:**
   - Do **not** filter `$user->roles()` by `Auth::user()->tenant_id` at the Eloquent global-scope level.
   - Instead, enforce **authorized owner/store isolation** explicitly in:
     - `RoleAPIController::index/show/update/destroy/statusUpdate`
     - `UserAuthorizationService::assertRoleAssignableByTenantUser()` & `assertRoleAccessibleByActor()`
     - `AuthController::login()` & `UserAPIController::config()` & `EnsureUserHasActiveRole` middleware
2. **Explicit Role Ownership Columns:**
   - `roles.owner_user_id` (`unsignedBigInteger`, nullable FK -> `users.id` `ON DELETE CASCADE`): `NULL` for system roles (`superadmin`, `admin`), set to the Store Admin's `users.id` for all custom roles.
   - `roles.store_id` (`unsignedBigInteger`, nullable FK -> `stores.id` `ON DELETE SET NULL`): Optional branch restriction. `NULL` = usable across any store owned by `owner_user_id`; non-null = valid only when user is assigned to that `store_id`.
   - `roles.status` (`tinyint(1)`, default `1`): `1 = Active`, `0 = Inactive`.
   - Keep `roles.tenant_id` nullable for backward compatibility, changing its FK or `StoreRepository::deleteStore()` guard so deleting a branch store **does not** cascade-delete roles still assigned to users of other stores.
3. **Resolving Active Roles & Permissions Across Stores (`RoleResolutionService`):**
   - Given `$user`:
     - If `$user->hasRole(Role::SUPER_ADMIN)` -> active role = `superadmin`, full platform access.
     - Else fetch `$user->roles()->where('roles.status', 1)->get()`.
     - Filter out any custom role whose `owner_user_id` does not match the owning `Store Admin` of `$user`'s active store (prevents cross-tenant leakage even if a DB row were corrupted!), and if `role.store_id !== null`, verify `$user` has access to that `store_id` (`user_stores`).
     - If **0 active valid roles** remain -> `has_role = false`, `roles = []`, `permissions = []` (even if direct rows exist in `model_has_permissions`!).
4. **Browser Refresh Resilience:**
   - `AdminApp.js`, `MasterLayout.js`, `Header.js`, and `asideMenu.js` must determine `isAdmin` / `isSuperAdmin` / `activeRole` from `allConfigData` (`allConfigData.role`, `allConfigData.roles`, `allConfigData.is_super_admin`), NOT `loginUser.roles` (which is empty after browser refresh).

### 4.2 Role Lifecycle Strategy

| Action | Proposed Behavior |
|---|---|
| **Create Role** | Accepts `name`, optional `store_id` (null = all owner's stores), `status` (default `1`), `template_key` (metadata/audit only), and flat `permissions` (IDs or names). Validates uniqueness per `(owner_user_id, name, guard_name)` and enforces creator's permission ceiling. |
| **Edit / Rename Role** | Blocks system roles (`superadmin`, `admin`) and blocks non-SuperAdmins from editing their own assigned role. Recomputes exact permissions, calls `PermissionRegistrar::forgetCachedPermissions()`. |
| **Activate / Deactivate Role** | New endpoint `POST /api/roles/{role}/status` (`edit_roles|manage_roles`). Deactivating (`status = 0`) immediately prevents assigning the role in `POST/PUT /api/users` (`422`) and blocks users holding that role via `EnsureUserHasActiveRole` middleware (`403 ROLE_INACTIVE`) + `/api/config` returning `has_role: false, role_status: 'inactive'` (without deleting historical `model_has_roles` records). |
| **Duplicate Role** | New endpoint `POST /api/roles/{role}/duplicate` (or UI prefill `"Duplicate"` action) clones permissions into a new editable role (`Copy of <Name>`), validated against actor's current permission ceiling. |
| **Delete Role (Safe Lifecycle Recommendation)** | **Block hard delete while `model_has_roles` count `> 0`** (preserving current safety + recommending **Deactivate** or **Reassign Users First**). Add a safe **"Reassign & Delete / Deactivate"** modal in `Role.js` that shows assigned user count, offers 1-click **Deactivate Role** (preserving historical audit references) or bulk-reassigning affected users to another active role before deletion. |
| **Store Deletion Protection** | `StoreRepository::deleteStore()` must check if any role with `roles.tenant_id = $store->tenant_id` (or `roles.store_id = $store->id`) is assigned to users of other stores before deleting the store/tenant. |

---

## 5. Role Template System Architecture

### 5.1 Architectural Options Comparison

| Criterion | Option A: Static App-Level Config | Option B: DB-Backed Global Catalog | **Option C: Hybrid (Recommended)** |
|---|---|---|---|
| **Security & Integrity** | High (code-reviewed, immutable, zero DB tampering risk) | Medium (requires extra admin CRUD & integrity guards) | **High** (built-in templates live in versioned PHP/JSON config, resolved against live `permissions` table) |
| **Maintainability & Versioning** | Very High (tracked in Git, easy diff/tests) | Lower (requires data migrations to update presets) | **Very High** (code-defined canonical presets + DB-stored role `template_key` metadata) |
| **Multi-Industry Scalability** | Moderate (requires code deploy for new industry packs) | High | **High** (starts with versioned built-in presets; supports future `role_templates` DB overrides/packs cleanly) |
| **Customization** | Full at role-creation time (copied into `role_has_permissions`) | Full | **Full** (selecting a template populates checkboxes; user customizes freely; DB persists actual `role_has_permissions` + optional `template_key` & `is_customized` flag) |
| **Backward Compatibility** | 100% | Needs migration/seeder | **100%** (existing roles unaffected; `template_key` nullable) |
| **Subscription Compatibility** | Filtered by `PlanFeatureService` at UI & runtime | Same | **Same** — templates and subscription entitlements remain strictly decoupled |

**Recommendation: Option C (Hybrid Architecture).**  
Define the 3 built-in templates (**Store Admin**, **Manager**, **POS Operator**) in a dedicated backend registry `App\Services\Rbac\RoleTemplateRegistry` (single source of truth), expose them via `GET /api/role-templates` (filtered by the actor's own permissions and current plan's visible module list, while **never** granting permissions solely because a plan feature is enabled), and optionally store `roles.template_key` (`nullable string`) + `roles.is_customized` (`boolean`) for UX display ("Based on Manager · Custom Configuration"). Actual authorization always reads `role_has_permissions` — never from the template at runtime.

### 5.2 Template UX & Matrix Modernization

1. **Above the Existing Matrix (`Choose a Role Template`):**
   - Render 3 responsive cards: **Store Admin**, **Manager**, **POS Operator** (plus **"Blank Custom Role"** reset option).
   - Each card displays: Role Name, Short Description, Access Level badge, Main Capabilities, Restricted Capabilities, Recommended Use Case, and Selected border/check indicator.
   - Selecting a card **populates the matrix checkboxes client-side**, updates the selected count badge and module summary, and **never auto-saves**.
   - Any manual checkbox change after selecting a template switches the subtle badge to **`Custom Configuration`** (without forcing retention of template defaults).
2. **Collapsible Functional Categories + Explicit `Manage` Control:**
   - Group the 26 modules into collapsible functional categories (`Overview`, `POS & Sales`, `Catalog & Inventory`, `Purchasing & Suppliers`, `Expenses`, `Reporting`, `Administration`, `Communications`) while keeping the exact `Select All / View / Create / Update / Delete` grid + an explicit **`Full Manage`** column/toggle for 4-CRUD modules (so `View` never silently grants `manage_*`).

---

## 6. User Provisioning Architecture (Role-First Workflow)

### Entry Points Audit & Required Hardening

| Entry Point | Required Change |
|---|---|
| **`POST /api/users` (`UserAPIController::store`)** | Wrap `SubscriptionQuotaService::assertCanCreate()` inside `UserRepository::storeUser()` `DB::beginTransaction()`. Validate `role_id` is required, active (`status = 1`), non-admin (`!= admin/superadmin`), owned by the actor's Account Owner (`owner_user_id`), compatible with assigned `stores` (`role.store_id === null` or in `$input['stores']`), and within actor's permission ceiling. |
| **`PUT/PATCH /api/users/{user}` (`UserAPIController::update`)** | Require `role_id` if target user currently has **0** active roles (prevents leaving legacy roleless users roleless after edit). Re-validate store-to-role compatibility when `stores` changes. |
| **`POST /api/register` (`AuthController::register`)** | Keep hardcoded `Role::ADMIN` inside transaction; also create `UserStore` pivot record for the initial store. |
| **`POST /api/sadmin/admin-users` (`AdminAPIController::store`)** | Catch `\Throwable` (not only `\Exception`), validate `$plan` non-null cleanly, and create `UserStore` pivot. |
| **`POST /api/store-backups/restore` (`StoreRestoreService`)** | Restore owner roles before `model_has_roles`, never silently skip missing roles to leave active roleless users (fail or mark user inactive with audit warning). |
| **Frontend `UserForm.js` / `CreateUser.js` / `EditUser.js`** | Fetch all active assignable roles (`GET /api/roles?active_only=1&per_page=all` or `/api/roles/options`). If **0 active roles exist**: block submission, render a clear **"Create a Role First"** alert + button to `/user/roles/create`. Fix `UserForm.js` `disabled` check to include `stores`, fix `setErrors({})`, fix `EditUser.js` ID-match loading guard, and display Role & Stores in `UserDetail.js`. |

---

## 7. Complete API Route Classification & Authorization Strategy

*(Evaluated across all groups in [routes/api.php](file:///Users/macminim4/Projects/StockMate_Final/routes/api.php) and [routes/sadmin.php](file:///Users/macminim4/Projects/StockMate_Final/routes/sadmin.php).)*

| Route Group / Endpoints | Classification | Current Protection | Required Remediation |
|---|---|---|---|
| `POST /api/login`, `register`, `forgot-password`, `reset-password`, `validate-auth-token`, `front-cms`, `languages`, `webhooks/*` | **Public** | Throttled / signed webhooks | Keep public; apply `PlanFeatureService::getRestrictedPermissions()` in `AuthController::login()`. |
| `POST /api/logout`, `GET /api/edit-profile`, `POST /api/update-profile`, `PATCH /api/change-password`, `POST /api/change-language`, `GET /api/config`, `GET /api/front-setting`, `GET /api/languages*`, `GET/PATCH/POST/DELETE /api/notifications*` | **Authenticated (Bootstrap / Self-Service)** | `auth:sanctum, verified, active_user` (+ `check_subscription` allowlist on `/api/config`, `/api/front-setting`, `/api/edit-profile`) | **Keep accessible to roleless users** so `PendingRoleAssignmentPage`, profile/logout, and language work without redirect loops. (`notifications` already scoped via `SystemNotification::forUser()`). |
| `GET/POST /api/subscriptions*`, `/api/plans`, `/api/current-plan`, `/api/compare/*`, `/api/account/subscription*`, `/api/stripe|paypal|razorpay|paystack/*` | **Subscription-Owner Only** | `subscription_owner` (`Role::ADMIN` or `SUPER_ADMIN`) | Keep as-is; strictly blocks sub-users and roleless users. |
| `GET /api/stores`, `POST /api/change-store/{store}` | **Store-Scoped Authenticated** | `check_subscription` + controller `authorizeStoreAccess()` | Add `active_role` middleware (except Store Admin owner); ensure switching store preserves owner-scoped role. |
| `POST/PUT/DELETE /api/stores`, `POST /api/change-status/{store}`, `/api/store-backups*` | **Store Admin Only** | Controller `hasRole(Role::ADMIN)` / `SUPER_ADMIN` | Keep Store Admin / Super Admin only. |
| `GET /api/roles` | **Permission-Protected + Active Role** | `permission:view_roles|manage_roles|create_users|edit_users|manage_users` + **`plan_feature:roles_permission` (BUG)** | **Remove `plan_feature:roles_permission` from `GET /api/roles`** (keep it on `POST/PUT/PATCH/DELETE /api/roles`), add `active_role` middleware, support `?active_only=1` and uncapped/high limit (`200`) for user dropdowns. |
| `GET /api/role-templates` (new) | **Permission-Protected** | `active_role` + `permission:create_roles|edit_roles|manage_roles` + `plan_feature:roles_permission` | Returns built-in template definitions filtered by actor permissions. |
| `GET /api/permissions` | **Permission-Protected (Currently Unprotected!)** | **NONE** (only `check_subscription`) | Restrict to `active_role` + `permission:view_roles|create_roles|edit_roles|manage_roles` (note: remove eager `dispatch(fetchPermissions())` from `authAction.js` on login for non-role-admins; fetch on `CreateRole`/`EditRole`). |
| `GET /api/settings`, `GET /api/taxes`, `GET /api/payment-methods`, `GET /api/form-field-settings/config` | **Operational Read (POS + Settings)** | **NONE** (only `check_subscription`) | Require `active_role` + `permission:manage_setting|edit_setting|manage_pos_screen|view_pos_screen|create_sale|manage_sale|create_purchase|manage_purchase|manage_expenses` (blocks roleless users without breaking POS). Also verify `SettingAPIController::index` masks secrets (already masked via `TENANT_SECRET_KEYS`). |
| `GET /api/brands`, `GET /api/product-categories`, `GET /api/units`, `GET /api/variations` | **Inventory / POS Lookup Read (Currently Unprotected!)** | **NONE** (overridden outside resource groups) | Require `active_role` + `permission:view_<m>|manage_<m>|manage_pos_screen|view_products|manage_products|manage_purchase|manage_sale` (so POS Operator & Inventory staff work, roleless users get `403`). |
| `GET /api/expense-categories` | **Expense Lookup Read (Currently Unprotected!)** | **NONE** | Require `active_role` + `permission:view_expense_categories|manage_expense_categories|manage_expenses|manage_reports`. |
| `POST /api/customers` | **Permission + Plan-Gated** | `permission:manage_customers` | Expand to `permission:create_customers|manage_customers` (+ `view_customers|manage_customers|...` on `show`) so POS Operator / Manager can use `create_customers` without `manage_customers`. |
| `POST/PUT/DELETE` on `product-categories`, `brands`, `variations`, `quotations`, `expenses`, `expense-categories` | **Permission + Plan-Gated** | `permission:manage_*` only | Expand to granular `create_*|manage_*`, `edit_*|manage_*`, `delete_*|manage_*` so **Manager** gets create/edit without `delete_*`. |
| `GET /api/profit-loss-report`, `warehouse-inventory-valuation`, `stock-valuation`, `custom-reports/*`, `import-jobs/*` | **Financial / Admin Reports (Currently Allows `manage_pos_screen` at Route Level!)** | `permission:manage_reports|manage_dashboard|manage_pos_screen` (`routes/api.php:557`) | **Split sensitive financial/custom-report/import routes out of `manage_pos_screen`** -> require `permission:manage_reports` (or `manage_dashboard` where appropriate), leaving ONLY `today-sales-overall-report` & `register-entry/close/details` for `manage_pos_screen`. |
| `POST /api/documents/pdf`, `POST/GET/PUT/DELETE /api/reports/*` | **Controller-Enforced Permission** | Controller checks (`UniversalDocumentController`, `UniversalReportService`) | Add `active_role` middleware; keep per-module controller checks. |
| `routes/sadmin.php` (`/api/sadmin/*`) | **Super Admin Only** | `auth:sanctum, role:superadmin, verified, active_user` | Keep unchanged (`Role::SUPER_ADMIN` only). |

---

## 8. Database Migration & Backward Compatibility

### 8.1 Additive Schema Migration (Safe & Reversible)
1. **`roles` table additions:**
   - `owner_user_id` (`unsignedBigInteger`, nullable, indexed, FK -> `users.id` `ON DELETE CASCADE`)
   - `store_id` (`unsignedBigInteger`, nullable, indexed, FK -> `stores.id` `ON DELETE SET NULL`)
   - `status` (`tinyint(1)`, not null, default `1`)
   - `template_key` (`varchar(64)`, nullable)
   - `is_customized` (`tinyint(1)`, not null, default `0`)
2. **Backfill (`up()` migration, non-destructive):**
   - For all existing roles where `name NOT IN ('superadmin', 'admin')` and `tenant_id IS NOT NULL`, populate `owner_user_id = (SELECT user_id FROM stores WHERE stores.tenant_id = roles.tenant_id LIMIT 1)`.
   - Set `status = 1` for all existing roles.
3. **FK Safety on `roles.tenant_id`:**
   - Replace `ON DELETE CASCADE` on `roles.tenant_id` with `ON DELETE SET NULL` (or validate in `StoreRepository::deleteStore()` before deletion) so deleting a branch store never silently wipes out roles used by another branch.
4. **Compatibility:**
   - `RoleRepository` accepts BOTH legacy `[{ id, child_permission }]` (if any external/test caller uses it — **without** flattening `id` if `child_permission` is present unless explicitly flagged!) AND new flat `[id, ...]` / `[name, ...]`.
   - Existing roles without `template_key` continue to work identically.

---

## 9. Exact Files & Functions Expected to Change

- **New Files:**
  - `database/migrations/2026_12_xx_000001_add_owner_status_and_template_to_roles.php`
  - `app/Services/Rbac/RoleTemplateRegistry.php`
  - `app/Services/Rbac/RoleResolutionService.php`
  - `app/Http/Middleware/EnsureUserHasActiveRole.php`
  - `app/Http/Controllers/API/RoleTemplateController.php`
  - `resources/pos/src/components/roles/RoleTemplateSelector.js`
  - `resources/pos/src/shared/auth/landingRoute.js`
- **Modified Backend:**
  - `app/Models/Role.php` (`booted()`, `rules()`, `prepareAttributes()`, `owner()`, `store()`, `scopeActive()`)
  - `app/Services/UserAuthorizationService.php` (`assertRoleAssignableByTenantUser()`, `assertRoleAccessibleByActor()`, `assertCanManageRolePermissions()`, `authorizedOwnerIds()`)
  - `app/Repositories/RoleRepository.php` (`storeRole()`, `updateRole()`, `normalizePermissionInput()`)
  - `app/Repositories/UserRepository.php` (`storeUser()`, `updateUser()`, `getUsers()`)
  - `app/Repositories/StoreRepository.php` (`deleteStore()`)
  - `app/Repositories/AdminRepository.php` (`storeAdmin()` — `\Throwable` + `UserStore`)
  - `app/Services/StoreRestoreService.php` (`restore()`)
  - `app/Http/Controllers/API/AuthController.php` (`login()`, `demoStoreAdminLogin()`, `quickLogin()`, `register()`)
  - `app/Http/Controllers/API/UserAPIController.php` (`store()`, `update()`, `config()`)
  - `app/Http/Controllers/API/RoleAPIController.php` (`index()`, `store()`, `update()`, `destroy()`, `statusUpdate()`, `duplicate()`)
  - `app/Http/Requests/CreateRoleRequest.php`, `UpdateRoleRequest.php`, `CreateUserRequest.php`, `UpdateUserRequest.php`
  - `app/Http/Kernel.php`, `app/Exceptions/Handler.php`, `app/helpers.php` (`getPageSize()`)
  - `routes/api.php`
- **Modified Frontend:**
  - `resources/pos/src/App.js`, `AdminApp.js`, `routes.js`, `config/asideConfig.js`
  - `resources/pos/src/components/MasterLayout.js`, `header/Header.js`, `sidebar/asideMenu.js`, `auth/Login.js`, `auth/PendingRoleAssignmentPage.js`
  - `resources/pos/src/components/roles/Role.js`, `CreateRole.js`, `EditRole.js`, `RoleForm.js`
  - `resources/pos/src/components/users/User.js`, `CreateUser.js`, `EditUser.js`, `UserForm.js`, `UserDetail.js`
  - `resources/pos/src/store/action/authAction.js`, `roleAction.js`, `userAction.js`

---

## 10. Phased Implementation Plan (P0 → P1 → P2 → P3) & Dependencies

### Dependency Analysis & Ordering
- **P0 must precede P1 & P2:** Fixing `Role::booted()` global scope (`RBAC-CRIT-01`) and nested permission flattening (`RBAC-CRIT-02` / `RBAC-CRIT-04`) is a prerequisite before launching role templates or role deactivation, otherwise newly created **POS Operator** or **Manager** roles would still silently grant `manage_*` or disappear across stores!
- **P1 precedes P2 (or ships alongside P2 UI):** Role activation (`roles.status`), `EnsureUserHasActiveRole` middleware, and `"Create Role First"` gate form the foundation for safe role-first user creation.
- **P3 runs last and strictly separately:** Reconciling historical roleless users (`67` locally) and orphaned pivots (`816`/`32`) requires operator-approved maintenance scripts and DB backups, completely separate from application code deploys.

### Phase Breakdown & Rollback

| Priority | Phase | Scope | Rollback Strategy |
|---|---|---|---|
| **P0** | **Critical Security & Multi-Store Role Resolution** | 1) Additive migration (`owner_user_id`, `store_id`, `status`, `template_key`, `is_customized` + backfill + safe `tenant_id` FK); 2) Remove `Role::booted()` `'tenant'` global scope & introduce `RoleResolutionService`; 3) Fix nested permission flattening in `RoleRepository` / `RoleForm` + `assertCanManageRolePermissions()`; 4) Add `EnsureUserHasActiveRole` middleware & tighten unprotected `GET` routes + remove `manage_pos_screen` from sensitive P&L/valuation routes; 5) Unify `PlanFeatureService` in `AuthController::login()`. | Revert code commit + `php artisan migrate:rollback --step=1` (additive columns only). |
| **P1** | **Role-First Provisioning & Role Lifecycle** | 1) Role activation/deactivation (`POST /api/roles/{role}/status`), duplicate role, safe delete/reassign modal; 2) Enforce `role.status = 1` & owner/store match in `UserAuthorizationService` + `CreateUser`/`UpdateUser`; 3) Move `SubscriptionQuotaService` inside `storeUser()` transaction; 4) Remove `plan_feature:roles_permission` deadlock from `GET /api/roles` & fix `fetchAllRoles()` pagination; 5) Implement `"Create Role First"` UI gate, fix `EditUser.js` stale state & `UserForm.js` `stores` dirty-check, fix `AdminApp.js` refresh resilience (`allConfigData`), guard `StoreRepository::deleteStore()` & `StoreRestoreService`. | Feature-branch revert; rebuild Mix assets. |
| **P2** | **Professional Role Template System & UX** | 1) Implement `RoleTemplateRegistry` (`store_admin`, `manager`, `pos_operator`) & `GET /api/role-templates`; 2) Granularize `routes/api.php` (`customers`, `brands`, `product-categories`, `variations`, `quotations`, `expenses`) and `routes.js`/`asideConfig.js` list routes (`view_*|manage_*`) so `Manager` & `POS Operator` work with strict least-privilege; 3) Build `RoleTemplateSelector` cards, collapsible category matrix, explicit `Full Manage` toggle, and `Custom Configuration` badge; 4) Add Role/Stores to `UserDetail.js`. | Hide template selector component if needed; persisted roles remain standard `roles` + `role_has_permissions` rows. |
| **P3** | **Legacy Data Classification & Reconciliation (Separate Ops Task)** | 1) Production read-only audit query for `pos@hishn.com` and any roleless/orphaned records; 2) Create dry-run + audited artisan command to classify legacy roleless users (test fixtures vs. real staff like `pos@hishn.com`), clean up orphaned `model_has_roles`/`model_has_permissions`, and remove unapproved direct permissions — **never auto-assigning default roles** without admin selection. | Full pre-execution DB backup (`mysqldump` + checksum) prior to any production data command. |

---

## 11. Security Risks & Mitigations

| Risk | Mitigation |
|---|---|
| Removing `Role::booted()` global scope could expose roles cross-tenant if a controller forgets scoping | Centralize scoping in `RoleAPIController` (`owner_user_id`), `UserAuthorizationService`, and `RoleResolutionService` (verifies `role.owner_user_id === store.user_id` at resolution time) + negative cross-tenant PHPUnit tests. |
| Changing `RoleForm` payload breaks `manage_*`-only modules (`reports`, `setting`, `brands`, etc.) | Explicit `manage_*` vs CRUD toggle in matrix + P0/P2 route granularization verified by full feature matrix tests. |
| Deactivating a role could lock out a Store Admin's own account or leave active Sanctum tokens usable | Block deactivating `superadmin`/`admin` or actor's own assigned role; enforce `EnsureUserHasActiveRole` on every API request so existing tokens are immediately denied (`403`). |
| Tightening `GET /api/settings`, `/api/taxes`, `/api/payment-methods`, `/api/brands` could break POS | Include `manage_pos_screen|view_pos_screen` and relevant operational read permissions on lookup `GET` endpoints, verified with POS Operator E2E/Jest/Feature tests. |
