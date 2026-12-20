# STOCKMATE — FULL RBAC, ROLE MANAGEMENT & USER AUTHORIZATION ARCHITECTURE AUDIT

**Project:** `/Users/macminim4/Projects/StockMate_Final`  
**Branch:** `fix/profit-calculation-and-user-role`  
**HEAD:** `69d79b7d579c14450138bf62db176d45f99558bf`  
**Audit Date:** 2026-12-20  
**Audit Mode:** **READ-ONLY** (zero source code edits, zero database writes, zero migrations/seeders, zero cache mutations)

---

## 1. Executive Summary

This audit evaluated StockMate's end-to-end Role-Based Access Control (RBAC), role lifecycle, user provisioning, authentication/role resolution, multi-tenant/multi-store isolation, SaaS plan-feature gating, frontend UI/UX, database integrity, and automated test coverage.

### Key Conclusions

1. **Why "Account Access Restricted — Role Assignment Pending" Occurs:**
   There are **two distinct, compounding mechanisms** in StockMate that cause an authenticated user to reach `PendingRoleAssignmentPage` (`"Role Assignment Pending"`):
   - **Mechanism A — Missing `model_has_roles` Assignment (Legacy / Unenforced Historical Creation):** Users created prior to `CreateUserRequest` enforcing `role_id` (or via direct SQL/imports/backup-restore skips) have `0` rows in `model_has_roles`. In the local MySQL database `digital_inventory_pos`, **67 of 583 users (11.5%)** have zero role assignments (`users_without_roles = 67`).
   - **Mechanism B — Multi-Store `Role` Tenant Global-Scope Mismatch (Active Code Defect):** `App\Models\Role::booted()` applies a `'tenant'` global scope (`whereNull('roles.tenant_id')->orWhere('roles.tenant_id', Auth::user()->tenant_id)`). During `POST /api/login`, `Auth::hasUser()` is `false`, so `$user->roles` ignores the scope and returns `has_role: true`. Immediately afterward, `GET /api/config` runs under `auth:sanctum` (`Auth::hasUser() === true`), where `Role`'s global scope **hides** any custom role whose `roles.tenant_id` differs from the user's currently active `users.tenant_id` (such as a role created under a sibling store owned by the same Store Admin, or after the user switches stores via `POST /api/change-store/{store}`). `GET /api/config` returns `has_role: false, roles: [], permissions: []`, and `AdminApp.js` immediately locks the user into **"Role Assignment Pending"**.
   - **Relevance to `pos@hishn.com` ("The Lounge by Hishna"):** The production account `pos@hishn.com` is not present in any local MySQL database (`digital_inventory_pos`, `digital_inventory_pos_test`, `digital_inventory_pos_testing`, `stockmate_staging_p2`, `stockmate_test`), so live production DB rows were not queried. However, archived deployment records (`docs/archive/LOUNGE_BY_HISHNA_MENU_DRY_RUN_AUDIT_REPORT.md` and `HISHNA_AGRO_IMPORT_RECONCILIATION_REPORT.md`) confirm that owner `admin@hishna.com` (User ID `1159`) owns **two** stores (`1062` "Lounge By Hishna", tenant `7b5237f6-b0b5-4f2b-a554-59a772aeefca`, and `1063` "Hishna Agro Food", tenant `05322b3a-3170-45e2-9ac7-c56ca23ab23f`). Therefore, `pos@hishn.com` is affected by either (i) missing `model_has_roles` pivot row, or (ii) a role created under `Hishna Agro Food` (or another store) assigned to a user active on `Lounge By Hishna` (or vice versa), triggering Mechanism B. This same defect is **actively reproducible** in the local `digital_inventory_pos` database on 4 seeded FreshMart multi-store users (`user_id` `549`, `550`, `553`, `554`).

2. **Role-First Business Workflow Gaps:**
   - **No Role Activation/Deactivation Lifecycle:** The `roles` table has **no `status` / `is_active` column**. Roles cannot be activated or deactivated, inactive roles cannot be prevented from assignment or revoked from active sessions, and `UserAuthorizationService` performs no role-status check.
   - **No "Create Role First" UI Gate:** In `resources/pos/src/components/users/UserForm.js`, if a tenant has zero assignable roles, no instructional empty state or redirect to `/user/roles/create` is shown.
   - **Silent Role Truncation (>10 Roles):** `fetchAllRoles()` calls `GET /api/roles?page[size]=0`, but `getPageSize()` clamps `< 1` to `10`, silently hiding roles beyond the 10th record in the user creation dropdown.

3. **Critical Security & Privilege-Escalation Findings:**
   - **Unintended `manage_*` Privilege Escalation in Role Creation/Update:** `RoleForm.js` sends `permissions` as `[{ id: <manage_*_id>, child_permission: [<child_ids>] }]`. Spatie's `HasPermissions::collectPermissions()` calls `collect($permissions)->flatten()`, which **flattens the parent `manage_*` ID together with child IDs**. Checking even `view_products` silently grants `manage_products` (allowing `create`, `edit`, and `delete` via API routes guarded by `permission:create_products|manage_products`).
   - **Broken Sub-User Role Permission Ceiling Check:** `UserAuthorizationService::assertCanManageRolePermissions()` only inspects top-level scalar items in `$permissions` and ignores nested `{ id, child_permission }` arrays. For a Store Admin, it queries all 109 permissions and passes without validating nested IDs; for a non-admin staff member with `manage_roles`, it loads all 109 permissions and falsely rejects valid requests with `403`.
   - **Unprotected Read Endpoints & Subscription/Plan Deadlock:** `GET /api/permissions`, `/api/settings`, `/api/brands`, `/api/product-categories`, `/api/units`, `/api/variations`, `/api/expense-categories`, `/api/taxes`, `/api/payment-methods` lack `permission:` middleware (several resource `index` routes are overridden outside their `permission:` groups). Conversely, `GET /api/roles` is gated by `plan_feature:roles_permission`, blocking user creation completely when a plan disables custom roles.

### Severity Breakdown
- **Critical:** 4 findings (`RBAC-CRIT-01` to `RBAC-CRIT-04`)
- **High:** 7 findings (`RBAC-HIGH-01` to `RBAC-HIGH-07`)
- **Medium:** 7 findings (`RBAC-MED-01` to `RBAC-MED-07`)
- **Low:** 4 findings (`RBAC-LOW-01` to `RBAC-LOW-04`)

---

## 2. Complete RBAC Architecture

### 2.1 Database Tables & Migrations

| Table | Key Columns | Constraints / FKs / Indexes | Relevant Migrations |
|---|---|---|---|
| `users` | `id`, `first_name`, `last_name`, `email` (unique), `phone`, `tenant_id` (nullable), `status` (`tinyint(1)`, default `1`), `store_limit_override`, `email_verified_at`, `is_default` | FK `users_tenant_id_foreign` -> `tenants(id)` (`ON DELETE CASCADE`) | `2014_10_12_000000_create_users_table.php`, `2022_03_05_064104_add_columns_in_users_table.php`, `2025_01_09_073625_add_tenant_id_field_on_users_table.php`, `2026_11_23_133500_add_store_limit_override_to_users_table.php` |
| `roles` | `id`, `name`, `tenant_id` (nullable), `display_name` (nullable), `guard_name` (default `'web'`), `created_at`, `updated_at` | FK `roles_tenant_id_foreign` -> `tenants(id)` (`ON DELETE CASCADE`). **No `status`, no `is_active`, no `store_id`, no DB unique `(tenant_id, name, guard_name)` index** | `2022_02_21_073634_create_permission_tables.php`, `2022_03_01_045721_add_display_name_into_permissions_and_roles.php`, `2025_02_28_101103_add_tenant_id_to_roles_table.php` |
| `permissions` | `id`, `name`, `display_name` (nullable), `guard_name` (default `'web'`), `created_at`, `updated_at` | PK `id`; **no unique index on `(name, guard_name)`** (commented out in migration) | `2022_02_21_073634_create_permission_tables.php`, `2022_03_01_045721_add_display_name_into_permissions_and_roles.php`, `2025_07_07_120230_run_generate_crud_permission_seeder.php` |
| `model_has_roles` | `role_id`, `model_type`, `model_id` | PK `(role_id, model_id, model_type)`; FK `role_id -> roles(id) ON DELETE CASCADE`; **no FK on `model_id -> users(id)`** | `2022_02_21_073634_create_permission_tables.php` |
| `model_has_permissions` | `permission_id`, `model_type`, `model_id` | PK `(permission_id, model_id, model_type)`; FK `permission_id -> permissions(id) ON DELETE CASCADE`; **no FK on `model_id -> users(id)`** | `2022_02_21_073634_create_permission_tables.php` |
| `role_has_permissions` | `permission_id`, `role_id` | PK `(permission_id, role_id)`; FKs to `permissions(id)` and `roles(id)` (`ON DELETE CASCADE`) | `2022_02_21_073634_create_permission_tables.php` |
| `tenants` | `id` (PK string), `store_id` (unique string), `data` (json) | PK `id`, Unique `tenants_email_unique(store_id)` | `2019_09_15_000010_create_tenants_table.php`, `2025_04_09_120119_rename_email_to_store_id_in_tenants_table.php` |
| `stores` | `id`, `name`, `tenant_id` (nullable), `user_id` (owner), `status` (`tinyint(1)`, default `1`), profile fields | FKs to `tenants(id)` & `users(id)` (`ON DELETE CASCADE`) | `2025_04_09_062858_create_stores_table.php`, `2025_05_01_110910_create_stores_and_user_stores_tables.php`, `2026_12_05_180000_add_profile_fields_to_stores_table.php` |
| `user_stores` | `id`, `user_id`, `store_id` | FKs `user_id -> users(id)` & `store_id -> stores(id)` (`ON DELETE CASCADE`) | `2025_04_16_051055_create_user_stores_table.php` |

### 2.2 Models, Traits, Guards, & Relationships

- **Spatie Config ([config/permission.php](file:///Users/macminim4/Projects/StockMate_Final/config/permission.php)):**
  - `models.role` = `App\Models\Role`
  - `models.permission` = `Spatie\Permission\Models\Permission` (note: `App\Models\Permission` extends `BaseModel`, not Spatie's `Permission`, and is used for JSON:API serialization in `PermissionRepository` & `Role::prepareAttributes()`)
  - `teams` = `false` (multi-tenancy is NOT implemented via Spatie Teams; it is custom-implemented via `roles.tenant_id` + `Role::booted()` global scope + `UserAuthorizationService`)
  - `cache.key` = `'spatie.permission.cache'`, `expiration_time` = `24 hours`, `store` = `'default'`
- **Auth Guard ([config/auth.php](file:///Users/macminim4/Projects/StockMate_Final/config/auth.php)):**
  - `defaults.guard` = `'web'` (`session` driver, `eloquent` provider `App\Models\User`).
  - `Role::$guard_name = 'web'`. API routes use `auth:sanctum` (`Laravel\Sanctum\HasApiTokens` on `User`), while Spatie's `getDefaultGuardName()` resolves `'web'` unless overridden, matching all `109` permissions (`guard_name = 'web'`) and `30` roles (`guard_name = 'web'`).
- **System Roles vs. Tenant Roles ([app/Models/Role.php](file:///Users/macminim4/Projects/StockMate_Final/app/Models/Role.php)):**
  - `Role::SUPER_ADMIN` (`'superadmin'`, `id = 1`, `tenant_id = null`): Global platform owner (`users.tenant_id = null`). Exempted from `CheckSubscription`, `CheckPlanFeature`, `MultiTenantMiddleware`, `EnsureUserIsActive` store/owner checks, and `AppBaseController::authorizeModuleAction()`. Has `0` rows in `role_has_permissions` (relies on explicit `hasRole('superadmin')` / `role:superadmin` checks).
  - `Role::ADMIN` (`'admin'`, `id = 2`, `tenant_id = null`): Global Store Admin / Account Owner role shared across all business owners. Seeded with all `109` permissions (`role_has_permissions`). Owns `stores` via `stores.user_id` and `subscriptions` via `subscriptions.user_id`.
  - **Custom Store/Tenant Roles:** Created by Store Admins (`RoleRepository::storeRole`), scoped via `roles.tenant_id` to whichever store's `tenant_id` was active on `Auth::user()->tenant_id` at creation time.
- **Tenant Scoping Traits:**
  - [app/Traits/Multitenantable.php](file:///Users/macminim4/Projects/StockMate_Final/app/Traits/Multitenantable.php) (used by `User`): When `Auth::hasUser()` is true, strictly filters `users.tenant_id = Auth::user()->tenant_id`.
  - `App\Models\Role::booted()` (custom scope overriding `BelongsToTenant`): Filters `roles.tenant_id IS NULL OR roles.tenant_id = Auth::user()->tenant_id`.

### 2.3 Middleware, Services, Controllers, & Frontend Mapping

- **Middleware Aliases ([app/Http/Kernel.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Kernel.php)):**
  - `auth:sanctum` -> Sanctum token / stateful SPA authentication
  - `verified` -> `EnsureEmailIsVerified`
  - `active_user` -> `EnsureUserIsActive` (rejects inactive users, inactive Store Admin owners, and disabled stores with 401/403 + token revocation)
  - `check_subscription` -> `CheckSubscription` (enforces subscription lifecycle or legacy active subscription check; exempts `superadmin` and GET allowlist `/api/config`, `/api/permissions`, `/api/front-setting`, `/api/edit-profile`, `/api/languages*`)
  - `subscription_owner` -> `EnsureSubscriptionAccountOwner` (allows `superadmin` or `Role::ADMIN` matching `resolveSubscriptionOwnerId()`)
  - `plan_feature` -> `CheckPlanFeature` (delegates to `PlanFeatureService::hasFeature()` -> `EntitlementResolverService::resolveFeature()`)
  - `role`, `permission`, `role_or_permission` -> Spatie middlewares (`Spatie\Permission\Middlewares\*`)
- **Authorization Services & Controllers:**
  - [app/Services/UserAuthorizationService.php](file:///Users/macminim4/Projects/StockMate_Final/app/Services/UserAuthorizationService.php): Authorized store/tenant resolution (`authorizedStoreIds`, `authorizedTenantIds`), role assignment guard (`assertRoleAssignableByTenantUser`), target lookup/mutation guards (`findAuthorizedTenantUserOrFail`, `assertCanMutateTenantUser`, `assertRoleAccessibleByActor`, `assertSuperAdminCanMutateTarget`), session/token revocation (`revokeUserSessionsAndTokens`), and role permission delegation ceiling (`assertCanManageRolePermissions`).
  - [app/Http/Controllers/AppBaseController.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/AppBaseController.php): `authorizeModuleAction($module, $action)` helper.
  - Controllers: `AuthController`, `UserAPIController`, `RoleAPIController`, `PermissionController`, `Sadmin\AdminAPIController`, `StoreAPIController`.
- **Frontend Components:**
  - Routing & Guards: [App.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/App.js), [AdminApp.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/AdminApp.js), [routes.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/routes.js), [asideConfig.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/config/asideConfig.js), [PendingRoleAssignmentPage.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/auth/PendingRoleAssignmentPage.js)
  - User Management: [User.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/users/User.js), [CreateUser.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/users/CreateUser.js), [EditUser.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/users/EditUser.js), [UserForm.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/users/UserForm.js), [UserDetail.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/users/UserDetail.js)
  - Role Management: [Role.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/roles/Role.js), [CreateRole.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/roles/CreateRole.js), [EditRole.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/roles/EditRole.js), [RoleForm.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/roles/RoleForm.js)

---

## 3. User Creation Workflow Audit

### All User Creation & Mutation Entry Points

| Entry Point | Route / Mechanism | Role Validation | Store / Tenant Scope | Transaction |
|---|---|---|---|---|
| **1. Tenant Staff Creation** | `POST /api/users` (`UserAPIController::store`) | `CreateUserRequest`: `required|integer|exists:roles,id`. `assertRoleAssignableByTenantUser()` blocks `admin`/`superadmin`, foreign tenants, and permission escalation. **Does not check role status; does not match `role.tenant_id` to assigned store.** | `assertStoresAuthorized()` validates store ownership. `storeUser()` sets `user.tenant_id = $storeIds[0]->tenant_id`. | Quota check runs **outside** `storeUser()` `DB::beginTransaction()`. |
| **2. Tenant Staff Edit** | `PUT/PATCH/POST /api/users/{user}` (`UserAPIController::update`) | `UpdateUserRequest`: `sometimes|required|integer|exists:roles,id`. Preserves existing role if `role_id` omitted (so a roleless user edited without `role_id` remains roleless). | Updates `user_stores` and may overwrite `user.tenant_id` to `$storeIds[0]` tenant, potentially mismatching `role.tenant_id`. | `DB::beginTransaction()` inside `updateUser()`. |
| **3. Public Self-Registration** | `POST /api/register` (`AuthController::register`) | Hardcoded `$user->assignRole(Role::ADMIN)`. Ignores client `role_id`/`tenant_id`/`status`. | Creates `Store` + `MultiTenant` + `Subscription` + `defaultSettings` (missing `UserStore` pivot). | `DB::beginTransaction()`. |
| **4. Super Admin Creates Store Admin** | `POST /api/sadmin/admin-users` (`AdminAPIController::store`) | Hardcoded `$user->assignRole(Role::ADMIN)`. Route gated by `role:superadmin`. | Creates `Store` + `MultiTenant` + `Subscription` + `defaultSettings`. Crashes if `$plan` is null (`catch (Exception)` misses `\Error`). | `DB::beginTransaction()`. |
| **5. Super Admin Creates Super Admin** | `POST /api/sadmin/super-admins` (`AdminAPIController::storeSuperAdmin`) | Hardcoded `$user->assignRole(Role::SUPER_ADMIN)`. | `tenant_id = null`. | `DB::beginTransaction()`. |
| **6. Store Backup Restore** | `POST /api/store-backups/restore` (`StoreRestoreService::restore`) | **Bypass Risk:** Restores `users` first; when restoring `model_has_roles`, if the `role_id` no longer exists or fails tenant check, it `$skipped++` silently — leaving a **roleless user** in `users`. | Forces `tenant_id = $targetStore->tenant_id`. | Single restore transaction. |
| **7. Invitation / Bulk User Creation** | N/A | Not implemented in codebase (`routes/api.php`, `ImportJobAPIController` supports products/customers/suppliers, not users). | N/A | N/A |

### Verification Checklist (Phase 2)

1. **Can a user be created without a role?**
   - Via `POST /api/users`: **No** (`CreateUserRequest` enforces `role_id => required|integer|exists:roles,id`, plus controller guard).
   - Via `StoreRestoreService`: **Yes**, if `model_has_roles` row is missing or skipped due to missing `role_id` (`app/Services/StoreRestoreService.php:629-665`).
2. **Can a user be created with an inactive role?**
   - **Yes (Conceptually Missing):** There is no `status`/`is_active` column on `roles`, so deactivated roles do not exist and cannot be blocked.
3. **Can a user receive a role from another store (same owner)?**
   - **Yes — AND IT BREAKS LOGIN/CONFIG.** `UserAuthorizationService::assertRoleAssignableByTenantUser()` permits any role whose `tenant_id` is in `authorizedTenantIds($actor)` (all stores owned by the Store Admin). If Role R was created under Store A (`T_A`) and User U is created for Store B (`T_B`), `user.tenant_id` becomes `T_B` while `role.tenant_id` is `T_A`. On `/api/config`, `Role`'s global scope hides Role R -> **"Role Assignment Pending"**.
4. **Can a user receive a role from another tenant (different owner)?**
   - **No** via `POST /api/users` (`assertRoleAssignableByTenantUser` rejects foreign `tenant_id` with `403`).
   - **Yes** if a role has `tenant_id = NULL` (only `superadmin` and `admin` should have `NULL`, and those are blocked by name check; however, there is no DB constraint preventing a non-admin role from having `tenant_id = NULL`).
5. **Does backend validate role if frontend validation is bypassed?**
   - Yes for `POST /api/users` (`422` missing/non-existent, `403` admin/superadmin/foreign tenant), except for role activation status (not implemented) and intra-owner store-to-role matching.
6. **Does role assignment persist correctly?**
   - Yes via Spatie `$user->assignRole($assignedRole)` / `$user->syncRoles([$assignedRole])`.
7. **Does editing a user accidentally remove role assignments?**
   - No on `PUT/PATCH /api/users/{user}` (`syncRoles` is only called `if (isset($input['role_id']))`). However, editing a user's `stores` in `UserForm.js` **without changing any other field** leaves the Save button **disabled** (`UserForm.js:79-87` omits `stores` from the `disabled` dirty-check), and updating `stores` on the backend can change `user.tenant_id` without re-validating `role.tenant_id`!
8. **Can a user become roleless after role deletion/deactivation?**
   - Via `DELETE /api/roles/{role}`: Blocked if `model_has_roles` count `> 0`.
   - Via **Store Deletion** (`StoreRepository::deleteStore()`): **YES.** If a user in Store 1 holds a role whose `roles.tenant_id` belongs to Store 2, deleting Store 2 (`$tenant->forceDelete()`) cascades `tenants -> roles -> model_has_roles`, silently making the Store 1 user **roleless**!
9. **Are transactions used to prevent partially created users?**
   - Yes in `UserRepository::storeUser()`, `AuthController::register()`, and `AdminRepository::storeAdmin()`. However, `SubscriptionQuotaService::assertCanCreate()` runs **before** `DB::beginTransaction()` in `UserAPIController::store()`, bypassing `lockForUpdate()`.
10. **Are validation errors properly returned to the frontend?**
    - **Partially broken:** `app/Exceptions/Handler.php:67-73` strips `$exception->errors()` and returns only `{ success: false, message: $firstError[0] }`. `userAction.js` only dispatches a generic toast and never maps field errors back into `UserForm.js`.

---

## 4. Role Lifecycle Audit

| Lifecycle Action | Implementation | Key Findings |
|---|---|---|
| **Create Role** | `POST /api/roles` -> `RoleAPIController::store` -> `CreateRoleRequest` -> `RoleRepository::storeRole` | **1)** `RoleForm.js` submits nested `{ id, child_permission: [...] }`; Spatie `givePermissionTo()` flattens it, **silently assigning parent `manage_*` permission even when only `view_*` is selected**.<br>**2)** `assertCanManageRolePermissions()` fails to parse nested arrays (broken for staff with `manage_roles`, skips nested ID validation for admins).<br>**3)** `Role::rules()` uses `Auth::user()->tenant_id` (breaks if `tenant_id` is null).<br>**4)** `Role::booted()` sets `tenant_id` to active store only. |
| **Edit Role** | `PUT/PATCH /api/roles/{role}` -> `RoleAPIController::update` -> `UpdateRoleRequest` -> `RoleRepository::updateRole` | **1)** Same nested-array flattening bug (`syncPermissions()` grants `manage_*`).<br>**2)** `EditRole.js` `mergeRolePermissions()` ignores `manage_*` selection state and overwrites `RoleForm` state whenever `[singleRole]` re-renders.<br>**3)** `UpdateRoleRequest` allows renaming if unique within `$targetTenantId`, while `assertCanManageRolePermissions()` blocks reserved names `'superadmin'`/`'admin'` and blocks non-SuperAdmins from editing their own assigned role. |
| **Delete Role** | `DELETE /api/roles/{role}` -> `RoleAPIController::destroy` | Blocks `superadmin`/`admin` (`403`) and blocks if `model_has_roles` count `> 0` (`422`), then calls `forgetCachedPermissions()`. Error message uses `$role->display_name` which can be `null` (`RoleRepository` sets it on store/update, but legacy/test roles have `null`). |
| **Activate / Deactivate Role** | **NOT IMPLEMENTED** | No `status` / `is_active` column in `roles`, no endpoints, no middleware/login/config filtering, no UI controls. |
| **Assign / Remove Permissions** | Via `RoleRepository::storeRole` / `updateRole` (`givePermissionTo` / `syncPermissions`) | Cache invalidated via `app(PermissionRegistrar::class)->forgetCachedPermissions()`. **However**, `PlanFeatureService` restrictions are NOT enforced when assigning permissions to a role (an admin can assign `manage_pos_screen` to a role even if their plan lacks `pos_management`, though runtime `/api/config` and `CheckPlanFeature` strip/block it). |
| **Duplicate Roles** | Not implemented | No UI or API endpoint to clone an existing role. |
| **Default Role Handling** | `superadmin` & `admin` seeded in `DefaultUserSeeder` | `Role::prepareAttributes()` marks `is_default = ($name === 'superadmin' || $name === 'admin')`. Store registration/admin creation assigns `admin`. **No default non-admin staff roles** exist when a Store Admin's plan disables `roles_permission`. |
| **Role Inheritance** | Not supported | Flat role-to-permission model; however, `manage_*` acts as a de facto wildcard/parent in `routes/api.php` (`permission:create_x|manage_x`) and `AppBaseController::authorizeModuleAction()`. |

### Permission Consistency & Escalation Check
- **Inconsistent Permission Identifiers:**
  - `routes/api.php:188`, `:216`, `:436`, `:454`, `:486`, `:493` expose `GET` endpoints outside `permission:` middleware (`product-categories`, `units`, `expense-categories`, `taxes`, `payment-methods`, `settings`), whereas `routes.js` and `asideConfig.js` gate their UI pages behind `manage_*`.
  - `routes.js:510-529` leaves `report/best-customers`, `report/customers`, `report/customers/details/:id`, `store`, and `payment-methods` with `permission: ""` in frontend routing, while `routes/api.php:393` requires `permission:manage_reports|manage_dashboard|manage_pos_screen` for customer report APIs.
  - `routes/api.php:66` (`PUT/DELETE /api/notifications*`) and `POST /api/documents/pdf` / `POST /api/reports/*` rely on controller-level checks rather than route middleware.
- **Privilege Escalation Vectors:**
  1. **UI Role Creation `manage_*` Auto-Grant (`RBAC-CRIT-02`):** Selecting `view_users` or `view_products` in `RoleForm.js` grants `manage_users` or `manage_products`, giving full create/edit/delete API access.
  2. **Orphaned / Direct `model_has_permissions` (`RBAC-HIGH-06`):** `UserAPIController::config` returns `permissions: []` when `!$hasRole`, hiding the workspace behind "Role Assignment Pending", yet Spatie's `permission:` middleware still grants API access if a user holds direct permissions in `model_has_permissions` (40 rows exist in local DB).

---

## 5. Login & Role Resolution Audit

### Complete Authentication & Resolution Sequence

```
POST /api/login (AuthController::login)
  1. Lookup User::withoutGlobalScope('tenant')->whereRaw('lower(email) = ?', ...)
  2. Verify Hash::check($password, $user->password)
  3. Verify email_verified_at (if enabled) and $user->status == 1
  4. Resolve roles: $user->roles->pluck('name')   [NOTE: Auth::hasUser() is FALSE -> Role 'tenant' global scope NOT applied!]
  5. $hasRole = !empty($roleNames); $userPermissions = $hasRole ? $user->getAllPermissions() : []
     [BUG: PlanFeatureService::getRestrictedPermissions() is NOT subtracted here!]
  6. Issue Sanctum token + return { token, user, roles, has_role, permissions }

Frontend completeLogin() (authAction.js)
  7. Store token in localStorage & authToken cookie; dispatch LOGIN_USER
  8. If roles == 'superadmin' -> /admin/dashboard
     Else if !hasRole || userPermissions.length === 0 -> /user/access-pending
     Else -> first mapped route (or /user/dashboard)
  9. Dispatch fetchConfig() -> GET /api/config

GET /api/config (UserAPIController::config) [auth:sanctum, verified, active_user, check_subscription]
  10. Auth::user() IS SET (Auth::hasUser() === true)
  11. EnsureUserIsActive checks $user->status, owner->status, activeStore->status
  12. CheckSubscription allows GET api/config even when expired/restricted
  13. $roleNames = $user->roles->pluck('name')   [BUG: Role 'tenant' global scope IS ACTIVE -> filters roles.tenant_id IS NULL OR roles.tenant_id = $user->tenant_id!]
  14. If $hasRole: resolve $storeModal via Store / UserStore; else skip
  15. $userPermissions = $hasRole ? $user->getAllPermissions() - getRestrictedPermissions($user) : []
  16. Return { roles, role, has_role, permissions, entitlements, is_expired, is_super_admin, is_sub_user, store_modal }

Frontend AdminApp.js
  17. If configLoaded && (!hasValidRole || allConfigData?.has_role === false) -> <PendingRoleAssignmentPage mode="pending_role" />
  18. Else filter routes by config permissions + entitlements + loginUser.roles [BUG: loginUser.roles is undefined after browser refresh!]
  19. If zero executable routes -> <PendingRoleAssignmentPage mode="no_permissions" />
  20. Unknown/unauthorized route -> <PendingRoleAssignmentPage mode="access_denied" />
```

### 5.3 Root Cause Matrix for "Role Assignment Pending"

| Potential Cause | Status in Codebase / DB | Details |
|---|---|---|
| Missing `model_has_roles` row | **CONFIRMED (Active in DB)** | `67 / 583` users in `digital_inventory_pos` have 0 rows in `model_has_roles`. Occurs from legacy user creation before `role_id` was required, direct SQL/seeder scripts, or backup restore skips. |
| `role.tenant_id` ≠ `user.tenant_id` (Multi-store mismatch) | **CONFIRMED (Active Code & DB Bug)** | `Role::booted()` global scope filters `roles.tenant_id = Auth::user()->tenant_id` during `/api/config` (`Auth::hasUser() === true`), hiding valid sibling-store roles. Confirmed in 4 FreshMart users (`549, 550, 553, 554`) and applies directly to multi-store owners like `admin@hishna.com` (`Lounge By Hishna` + `Hishna Agro Food`). |
| Store switcher (`change-store`) breaks staff roles | **CONFIRMED (Active Code Bug)** | Calling `POST /api/change-store/{store}` updates `users.tenant_id` to the new store; `Role` global scope immediately hides the staff user's role on the next request, locking them in `PendingRoleAssignmentPage`. |
| Role deleted via store `tenant` cascade | **CONFIRMED (Schema Risk)** | Deleting a sibling store cascades `tenants -> roles -> model_has_roles`, leaving staff in other stores roleless. |
| Pivot record inactive / Role inactive | **N/A (Not Implemented)** | `roles` and `model_has_roles` have no `status`/`is_active` column. |
| Wrong guard on role resolver | **Not Triggered** | All 30 roles and 109 permissions in DB use `guard_name = 'web'`, matching `User::$guard_name` fallback `'web'`. (However, `roles` has no guard validation on API creation if custom guards were introduced.) |
| Stale permission cache | **Low Risk / Handled** | `RoleRepository` and `RoleAPIController::destroy` call `forgetCachedPermissions()`. Note: `UserRepository::storeUser` / `updateUser` do not explicitly clear cache, though `assignRole`/`syncRoles` syncs the relation directly. |
| `Login.js` already-authenticated redirect | **CONFIRMED (Minor UI Bug)** | `Login.js:60-65` redirects any logged-in non-dashboard user visiting `/login` to `/user/access-pending` (though `AdminApp.js` redirects `/user/access-pending` to `fallbackAllowedPath` once `config` is loaded). |
| Plan feature restriction stripping all permissions | **Triggers `no_permissions` mode** | If `getRestrictedPermissions()` strips all permissions of a role, `AdminApp.js` renders `"No Active Permissions Assigned"` (`mode="no_permissions"`). |

---

## 6. Database Integrity Findings (Read-Only Inspection)

Executed read-only SQL queries (`SET SESSION TRANSACTION READ ONLY`) against local MySQL `digital_inventory_pos`:

| Integrity Check | Exact Count | Affected IDs / Details |
|---|---|---|
| **Total Users** | `583` (`583` active, `0` inactive) | — |
| **Total Roles / Permissions** | `30` roles / `109` permissions | All `guard_name = 'web'` |
| **Users Without Roles** | **`67`** | `64` `C2B5SubA_*` test/legacy records (`id`s `2594`–`5523`) + `3` non-`c2b5` records: `8322` (`staff_cKx3Q40A@example.com`), `9184` (`staff_ugTBfTLQ@example.com`), `9852` (`tinker_test_6b09bbc00ff7a@example.com`, `tenant_id = NULL`) |
| **Users With Multiple Roles** | `0` | Clean |
| **Orphaned `model_has_roles` (missing user)** | **`816`** | `role_id = 2` rows pointing to deleted `model_id`s (`2446`–`5495`). Cause: no FK from `model_has_roles.model_id` to `users.id` |
| **Orphaned `model_has_roles` (missing role)** | `0` | Clean |
| **Non-standard `model_type` in `model_has_roles`** | `0` | All `1,332` rows use `App\Models\User` |
| **Direct User Permissions (`model_has_permissions`)** | `40` total (**`32` orphaned**, **`8` attached**) | `32` rows reference deleted users (`2544`–`5487`); `8` rows attached to `C2B5SubA` test users (`2553, 2866, 3303, 3662, 3981, 4289, 4597, 5458` with `permission_id = 85` `manage_transfers`) |
| **Orphaned `role_has_permissions`** | `0` | Clean |
| **Cross-Tenant Role Assignments (`role.tenant_id` ≠ `user.tenant_id` and not in `user_stores`)** | **`4`** | `549` (`manager.bheramara@freshmart.demo`), `550` (`manager.mirpur@freshmart.demo`), `553` (`cashier.bheramara@freshmart.demo`), `554` (`cashier.mirpur@freshmart.demo`) — all assigned `role_id` `163`/`165` (`tenant_id = afa562da-...`) while `user.tenant_id` is Bheramara/Mirpur tenant |
| **Non-Admin Users Without `user_stores`** | **`3`** | `8322`, `9184`, `9852` (same 3 non-`c2b5` roleless users) |
| **Store Admins Without Owned `stores`** | **`3`** | `8321` (`storeadmin_sj2AKCmg@example.com`), `9183` (`storeadmin_KehWk7a9@example.com`), `10792` (`storeadmin_D5qb2IEK@example.com`) |
| **Roles Without Tenant Ownership (`tenant_id IS NULL`)** | `2` (`superadmin` `id=1`, `admin` `id=2`) | Expected system roles; `0` non-system roles have `tenant_id IS NULL` |
| **Roles With Orphaned `tenant_id`** | `0` | Clean (FK `ON DELETE CASCADE` enforces) |
| **Duplicate Role Names Within Tenant Scope** | `0` | Clean in data, though **DB lacks a `UNIQUE (tenant_id, name, guard_name)` constraint** |
| **Roles With 0 Permissions** | `1` (`superadmin` `id=1`) | Expected for Super Admin (`hasRole('superadmin')` bypass); `admin` (`id=2`) and `Admin Access` (`id=1138`) hold all `109` permissions |
| **Missing System Roles** | `0` | `superadmin` (`id=1`) and `admin` (`id=2`) both exist |
| **Database Schema Gaps** | `3` | 1) `roles` lacks `status`/`is_active` and `store_id`; 2) `roles` lacks `UNIQUE(tenant_id, name, guard_name)`; 3) `permissions` lacks `UNIQUE(name, guard_name)` |

---

## 7. Security Vulnerabilities & Permission Matrix (Phase 6)

| # | Scenario | Backend Behavior | Frontend Behavior | Verdict / Gap |
|---|---|---|---|---|
| 1 | User with valid active role | Passes `auth:sanctum`, `permission:*`, `check_subscription`, `plan_feature:*`. | Renders permitted routes & sidebar items. | **PASS** (unless multi-store `role.tenant_id != user.tenant_id` — **FAIL**). |
| 2 | User with no role | `/api/login` & `/api/config` return `has_role: false, permissions: []`. Protected endpoints return `403`. | Renders `PendingRoleAssignmentPage` (`"Role Assignment Pending"`). | **PARTIAL** — unprotected `GET` endpoints (`settings`, `permissions`, `units`, `product-categories`, `taxes`, `payment-methods`) still return `200`, and direct `model_has_permissions` would bypass `!$hasRole`. |
| 3 | User with inactive role | **Not supported** — `roles` has no `status` column. | **Not supported** — no inactive role state. | **FAIL (Missing Feature)**. |
| 4 | User with deleted role | `RoleAPIController::destroy` blocks deleting roles with assigned users (`422`). **However**, deleting a sibling store cascades `tenants -> roles -> model_has_roles`, leaving users roleless. | `PendingRoleAssignmentPage` on next `/api/config`. | **PARTIAL / GAP** on store cascade deletion. |
| 5 | User with role from another store (same owner) | `POST /api/users` **allows** it; `/api/config` **hides** the role via `Role::booted()` global scope (`has_role: false`)! | Immediately locked on `"Role Assignment Pending"`. | **CRITICAL FAIL (`RBAC-CRIT-01`)**. |
| 6 | User with role from another tenant (different owner) | `assertRoleAssignableByTenantUser()` blocks with `403`. | Not listed in `GET /api/roles`. | **PASS**. |
| 7 | Store Admin creating a new user | Allowed (`201`) with valid non-admin role and owned stores. | Works if `<= 10` roles exist and `roles_permission` plan feature is enabled. | **PARTIAL** — fails if plan disables `roles_permission` or if `> 10` roles exist. |
| 8 | Store Admin creating user without selecting role | `CreateUserRequest` & controller reject with `422`. | `UserForm.js` validates `role_id` on submit, but lacks a "Create Role First" blocker when 0 roles exist. | **PARTIAL**. |
| 9 | Store Admin assigning unauthorized permissions | `assertCanManageRolePermissions()` skips nested `{ id, child_permission }` arrays; `RoleRepository` flattens and grants `manage_*`! | `RoleForm.js` only shows non-restricted `manage_*` modules, but checking `view_*` sends parent `manage_*` ID! | **CRITICAL FAIL (`RBAC-CRIT-02` & `RBAC-HIGH-01`)**. |
| 10 | Super Admin access | `routes/sadmin.php` protected by `role:superadmin`. Exempted from `check_subscription` & `plan_feature`. | Uses `SuperAdminApp.js` & `adminMenu`. | **PASS**. |
| 11 | Role deactivation while users assigned | **Not implemented.** | **Not implemented.** | **FAIL (Missing Feature)**. |
| 12 | Role deletion while users assigned | Blocked with `422` (`role_cant_delete`) in `RoleAPIController::destroy`. | Shows error toast and keeps role. | **PASS** (except null `display_name` formatting). |
| 13 | User role reassignment | `PUT/PATCH /api/users/{user}` updates `syncRoles([$assignedRole])`. | `EditUser.js` + `UserForm.js` updates role; **fails to clear stale Redux user or enable Save when only `stores` changes**. | **PARTIAL (`RBAC-MED-04`, `RBAC-MED-05`)**. |
| 14 | Session after permission changes | `RoleRepository` calls `forgetCachedPermissions()`; backend enforces new permissions immediately on next request. Frontend `config` updates only on reload or `"Check Access Again"`. | Frontend retains old `config` Redux state until `fetchConfig()` or page reload (API still blocks with `403`). | **PASS** (backend authoritative). |
| 15 | API access without permission | Blocked `403` on permission-guarded routes; **exposed `200`** on `GET /api/settings`, `/api/permissions`, `/api/product-categories`, `/api/units`, `/api/expense-categories`, `/api/taxes`, `/api/payment-methods`. | Toast error on `403`. | **FAIL (`RBAC-HIGH-02`)**. |
| 16 | Direct URL access without permission | SPA renders `AdminApp.js` wildcard -> `PendingRoleAssignmentPage mode="access_denied"`. | Shows `403 • Restricted Route` + `Go to Allowed Workspace`. (**Bug:** after page refresh, `loginUser.roles` is `undefined`, locking Store Admins out of `/user/store` and `/user/payment-methods`!) | **PARTIAL (`RBAC-HIGH-04`)**. |
| 17 | Subscription-restricted permissions | `CheckPlanFeature` returns `403`; `UserAPIController::config` strips restricted permissions. | `AdminApp.js` & `asideConfig.js` hide feature routes/menus. (**Bug:** `AuthController::login` doesn't strip restricted permissions; `GET /api/roles` blocks user creation when `roles_permission` is false.) | **PARTIAL (`RBAC-HIGH-03`, `RBAC-MED-03`)**. |

---

## 8. UI/UX Audit Findings (Phase 7)

| Screen | Required UX vs. Actual Implementation |
|---|---|
| **Role List** (`Role.js`) | Shows role name, `"System Role"` badge (for `is_default`), created date, edit/delete actions. **Missing:** Active/Inactive status badge & toggle, assigned user count, permission summary, search/empty-state guidance. |
| **Create Role** (`CreateRole.js`, `RoleForm.js`) | Matrix of `manage_*` modules with `Select All`, `View`, `Create`, `Update`, `Delete` checkboxes + selected counter. **Defects:** 1) Auto-sends parent `manage_*` ID even when only `View` is checked; 2) No active/inactive status toggle; 3) `div onClick={onSubmit}` around `<input type="submit">` risks double submission; 4) No inline field errors from backend `422`. |
| **Edit Role** (`EditRole.js`, `RoleForm.js`) | Pre-populates permissions from `matchedRole`. **Defects:** 1) `[singleRole]` dependency resets unsaved checkbox changes on parent re-renders; 2) `EditRole.js` ignores `manage_*` flag during merge and re-grants `manage_*` on save; 3) Can mount stale `roles[0]` before `fetchRole(id)` completes. |
| **User List** (`User.js`) | Displays `"No Role Assigned"` warning badge for roleless users without crashing. **Defect:** Store badge matches `stores` list, which may be empty if `stores` hasn't loaded yet. |
| **Create User** (`CreateUser.js`, `UserForm.js`) | **Missing Role-First Workflow:** 1) When 0 custom roles exist, `ReactSelect` silently shows `"No option"` instead of a **"Create Role First"** banner + button to `/user/roles/create`; 2) `fetchAllRoles()` only loads 10 roles max (`page[size]=0` -> `10`); 3) Multi-store roles lack store/tenant labels; 4) `addDisabled={!userValue.first_name}` does not require `role_id` & `stores` before clicking Save; 5) `setErrors("")` mutates object state to string; 6) Backend `422` field errors (e.g. duplicate email/phone) are not mapped to form inputs. |
| **Edit User** (`EditUser.js`, `UserForm.js`) | **Defects:** 1) `disabled` Save button check omits `stores` (`UserForm.js:79-87`), preventing store-only edits; 2) Mounts stale user data if `users.length === 1` before `fetchUser(id)` resolves; 3) No explicit warning badge when editing a legacy roleless user. |
| **User Details** (`UserDetail.js`) | **Incomplete:** Does NOT display the user's assigned **Role** or **Assigned Stores** at all. |
| **Role Assignment Pending** (`PendingRoleAssignmentPage.js`) | Clean responsive card showing `pending_role`, `no_permissions`, or `access_denied` with user email, `"Check Access Again"`, `"Sign Out"`, and `"Go to Allowed Workspace"` (in `access_denied`). **Minor UX Gap:** If `"Check Access Again"` succeeds while on `/user/dashboard` for a non-dashboard user (e.g. Cashier), `AdminApp.js` switches to `access_denied` rather than auto-redirecting to `fallbackAllowedPath`. |

---

## 9. Root Cause of Role Assignment Pending (`pos@hishn.com` / Multi-Store Analysis)

- **Local DB Verification:** `pos@hishn.com` does not exist in any local MySQL database (`digital_inventory_pos`, `digital_inventory_pos_test`, `digital_inventory_pos_testing`, `stockmate_staging_p2`, `stockmate_test`). Per strict read-only rules, production was not modified or probed.
- **Confirmed Architectural Causes:** `PendingRoleAssignmentPage` displays `"Account Access Restricted / Role Assignment Pending"` **exclusively** when `allConfigData.has_role === false` (or `!hasValidRole`). Given that `admin@hishna.com` owns **two** stores (`1062` Lounge By Hishna, tenant `7b5237f6-b0b5-4f2b-a554-59a772aeefca`, and `1063` Hishna Agro Food, tenant `05322b3a-3170-45e2-9ac7-c56ca23ab23f`, per archived deployment records), `pos@hishn.com` reached this screen for one of two exact reasons:
  1. **No row in `model_has_roles`:** `pos@hishn.com` was created before commit `efdfb95` (when `CreateUserRequest` did not require `role_id`) or via an administrative script/restore without `assignRole()`, leaving `model_has_roles` empty; **OR**
  2. **Cross-store `roles.tenant_id` mismatch (`RBAC-CRIT-01`):** `pos@hishn.com` has a valid role in `model_has_roles` whose `roles.tenant_id` belongs to `Hishna Agro Food` (`05322b3a-3170-45e2-9ac7-c56ca23ab23f`) while `pos@hishn.com`'s `users.tenant_id` is `Lounge By Hishna` (`7b5237f6-b0b5-4f2b-a554-59a772aeefca`) (or vice versa after switching stores). `POST /api/login` succeeded with `has_role: true`, and `GET /api/config` immediately hid the role via `Role::booted()`'s `'tenant'` global scope, returning `has_role: false`.

---

## 10. Missing Test Coverage (Phase 8)

### Executed Safe Test Runs (Read-Only / Transaction-Rolled-Back)

1. `tests/Feature/PhaseH2RouteAuthorizationTest.php` (SQLite `:memory:`): **5 passed, 30 assertions**
2. `tests/Feature/UserRoleAndLoginRegressionTest.php` (`digital_inventory_pos_testing`, `DatabaseTransactions`): **3 passed, 48 assertions**
3. `tests/Feature/UserManagementSecurityTest.php` (`digital_inventory_pos_testing`, `DatabaseTransactions`): **8 passed, 60 assertions**
4. `tests/Feature/Phase1SecurityRbacTest.php` (SQLite `:memory:`): **4 passed, 1 pre-existing failure** (`test_warehouse_cross_tenant_mass_assignment_and_isolation_are_enforced` fails because its `buildInMemorySchema()` stub lacks `warehouses.store_id`).
5. Jest targeted RBAC suites (`authSettingsMenuEntitlement`, `pendingRoleAndProfitUi`, `masterLayoutWhiteScreenFix`, `phase1RoleWarehouseUi`): **4 suites passed, 14 / 14 tests passed**.

### Missing Automated Test Coverage

- **Backend Missing Tests:**
  - Multi-store staff user assigned a sibling-store role (`role.tenant_id` ≠ `user.tenant_id`) logging in and calling `GET /api/config` & business endpoints.
  - Staff user switching active store via `POST /api/change-store/{store}` and retaining role + permissions.
  - Role activation/deactivation lifecycle (assigning inactive role -> `422`; logging in / calling APIs with deactivated role -> blocked).
  - `RoleForm` payload vs `RoleRepository::storeRole`/`updateRole` proving `view_products` **does not** grant `manage_products` or `create_products`.
  - Non-admin staff with `manage_roles` creating/updating roles within their permission ceiling via UI payload shape.
  - Store Admin user creation when `> 10` roles exist and when `roles_permission` plan feature is disabled.
  - Deleting a store (`StoreRepository::deleteStore`) when a role under that store is assigned to users in another store.
  - `StoreRestoreService` restoring backups with missing/foreign roles.
  - Unprotected `GET` endpoints (`/api/settings`, `/api/permissions`, `/api/taxes`, `/api/payment-methods`, `/api/units`, `/api/product-categories`, `/api/expense-categories`) rejecting roleless users.
- **Frontend Missing Jest Tests:**
  - `UserForm.js` "Create Role First" empty state when 0 assignable roles exist.
  - `UserForm.js` edit mode enabling Save when only `stores` changes.
  - `EditUser.js` preventing stale user hydration when `users` reducer holds another user.
  - `RoleForm.js` sending explicit granular permissions without auto-granting `manage_*`.
  - `AdminApp.js` browser refresh resilience (`loginUser` empty `{}` with `allConfigData` populated) for `/user/store` and `/user/payment-methods`.

---

## 11. Critical / High / Medium / Low Issue List

### CRITICAL Issues

#### `[RBAC-CRIT-01]` Multi-Store `Role` Global Scope Causes False "Role Assignment Pending" Lockout
- **Severity:** Critical
- **Exact File & Function:** [app/Models/Role.php](file:///Users/macminim4/Projects/StockMate_Final/app/Models/Role.php#L47-L58) (`Role::booted()`), [app/Http/Controllers/API/UserAPIController.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/UserAPIController.php#L242-L245) (`UserAPIController::config()`), [app/Http/Controllers/StoreAPIController.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/StoreAPIController.php#L183) (`StoreAPIController::changeStore()`)
- **Evidence:**
  - `Role::booted()` registers global scope `'tenant'`: when `Auth::hasUser()` is true, it adds `whereNull('roles.tenant_id')->orWhere('roles.tenant_id', Auth::user()->tenant_id)`.
  - `UserAuthorizationService::assertRoleAssignableByTenantUser()` allows assigning any role from `authorizedTenantIds($actor)` (all stores owned by the Store Admin).
  - Local DB `digital_inventory_pos` contains 4 users (`549`, `550`, `553`, `554`) where `users.tenant_id` ≠ `roles.tenant_id`.
- **Actual Behavior:** During `POST /api/login`, `Auth::hasUser()` is `false`, so `$user->roles` returns the assigned role (`has_role: true`). On the immediate `GET /api/config` request (and all subsequent authenticated requests), `Auth::hasUser()` is `true`, so `Role`'s global scope **filters out** the user's assigned role! `GET /api/config` returns `has_role: false, roles: [], permissions: []`, and `AdminApp.js` locks the user into **"Role Assignment Pending"**. Similarly, any staff user switching stores via `POST /api/change-store/{store}` is immediately locked out.
- **Expected Behavior:** An authenticated user's assigned role (`model_has_roles`) must ALWAYS resolve for their authorized business/store scope, and switching between authorized stores must never strip their role.
- **Recommended Solution:** Scope custom roles to the **Account Owner (`owner_user_id`)** and/or explicitly support a `role_stores` / `owner_user_id` + `store_id` model, and **never** apply a request-active `tenant_id` global scope to `$user->roles()` / Spatie `PermissionRegistrar` resolution (only apply tenant/owner filtering when *listing/managing* assignable roles in `RoleAPIController` and `UserAuthorizationService`).

#### `[RBAC-CRIT-02]` Selecting Any Granular Permission in Role UI Silently Grants Full `manage_*` Privilege Escalation
- **Severity:** Critical
- **Exact File & Function:** [resources/pos/src/components/roles/RoleForm.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/roles/RoleForm.js#L135-L157) (`onSubmit()`, `onEdit()`), [app/Repositories/RoleRepository.php](file:///Users/macminim4/Projects/StockMate_Final/app/Repositories/RoleRepository.php#L49-L70) (`storeRole()`, `updateRole()`), [vendor/spatie/laravel-permission/src/Traits/HasPermissions.php](file:///Users/macminim4/Projects/StockMate_Final/vendor/spatie/laravel-permission/src/Traits/HasPermissions.php#L317-L337) (`collectPermissions()`)
- **Evidence:** `RoleForm.js` builds `permissions` as `[{ id: p.id, child_permission: selected }]` where `p.id` is the `manage_*` permission ID (from `PermissionRepository::getPermission`). `RoleRepository` passes `$input['permissions']` directly to `$role->givePermissionTo()` / `$role->syncPermissions()`, which calls `collect($permissions)->flatten()`.
- **Actual Behavior:** Checking **only** `view_products` (or `view_users`, `view_sale`, `view_roles`) sends `{ id: 92, child_permission: [31] }`, which Spatie flattens to `[92, 31]` — assigning **`manage_products` (ID 92)** to the role! Since backend API routes use `permission:create_products|manage_products` and `delete_products|manage_products`, a "View Only" user gains full create/edit/delete permissions.
- **Expected Behavior:** Only the explicitly selected permission IDs (`child_permission` and/or explicit `manage_*` when all CRUD actions or module-level management are intentionally granted) must be assigned to the role.
- **Recommended Solution:** Update `RoleForm.js` and `RoleRepository` to accept and persist a flat, validated list of explicitly selected permission IDs/names, and add `manage_*` only when explicitly toggled (or align route/controller permissions cleanly without auto-flattening parent IDs).

#### `[RBAC-CRIT-03]` Missing Role Activation/Deactivation Lifecycle (`roles.status` Absent)
- **Severity:** Critical (against core business requirement)
- **Exact File & Function:** `database/migrations/2022_02_21_073634_create_permission_tables.php`, [app/Models/Role.php](file:///Users/macminim4/Projects/StockMate_Final/app/Models/Role.php), [app/Http/Controllers/API/RoleAPIController.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/RoleAPIController.php), [app/Services/UserAuthorizationService.php](file:///Users/macminim4/Projects/StockMate_Final/app/Services/UserAuthorizationService.php#L125-L153) (`assertRoleAssignableByTenantUser()`)
- **Evidence:** `SHOW COLUMNS FROM roles` confirms `roles` has only `id, name, tenant_id, display_name, guard_name, created_at, updated_at`.
- **Actual Behavior:** Administrators cannot activate or deactivate roles; inactive roles cannot be blocked from user creation/assignment; deactivated roles cannot be prevented from granting permissions at login/API authorization.
- **Expected Behavior:** Add `status` (boolean/tinyint, default `1`) to `roles`, add activate/deactivate endpoints and UI toggle, prevent assigning inactive roles in `CreateUser`/`UpdateUser` (`422`), and exclude inactive roles from active role/permission resolution (`AuthController`, `UserAPIController::config`, and Spatie/middleware authorization).
- **Recommended Solution:** Add additive migration adding `roles.status` (`default 1`) + `roles.owner_user_id`, enforce active-role checks in `UserAuthorizationService`, `AuthController::login`, `UserAPIController::config`, and a custom permission/role resolution layer (or Gate::before / middleware check).

#### `[RBAC-CRIT-04]` `UserAuthorizationService::assertCanManageRolePermissions()` Breaks on UI Nested Permission Payload
- **Severity:** Critical
- **Exact File & Function:** [app/Services/UserAuthorizationService.php](file:///Users/macminim4/Projects/StockMate_Final/app/Services/UserAuthorizationService.php#L276-L319) (`assertCanManageRolePermissions()`)
- **Evidence:** Lines 291-299 iterate `$permissions` with `is_numeric($perm)` / `is_string($perm)`. When `RoleForm.js` submits `[['id' => 92, 'child_permission' => [31]]]`, both `$numericIds` and `$permNames` remain `[]`, causing `Permission::query()->get(['id', 'name'])` to return **all 109 permissions**.
- **Actual Behavior:**
  1) For a Store Admin (`admin` role holding all 109 permissions), unknown/tampered nested IDs bypass `assertCanManageRolePermissions()` completely (until Spatie throws an unhandled exception -> `422` generic error).
  2) For any non-admin staff member granted `manage_roles` / `create_roles` (without possessing all 109 permissions), **every role creation/update from the UI fails with `403`** (`You cannot grant permissions that you do not possess`), even when creating a single-permission role within their own ceiling!
- **Expected Behavior:** Recursively/explicitly parse and validate every submitted permission ID/name against `permissions` and the actor's permission ceiling.
- **Recommended Solution:** Normalize `$permissions` cleanly (or switch UI/API contract to flat `permission_ids` per `[RBAC-CRIT-02]`) before validating existence and delegation ceiling.

---

### HIGH Issues

#### `[RBAC-HIGH-01]` Role-First Workflow Missing "Create Role First" UI Gate & Empty State
- **Severity:** High
- **Exact File & Function:** [resources/pos/src/components/users/UserForm.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/users/UserForm.js#L486-L501) (`UserForm`)
- **Evidence:** `ReactSelect` filters `roles` for non-admin roles, with no check for `assignableRoles.length === 0`.
- **Actual Behavior:** When no active non-admin role exists, the Create User form still renders normally with an empty dropdown (`"No option"`) and an enabled Save button, failing only after full form entry.
- **Expected Behavior:** When zero active assignable roles exist, block user creation on the UI with a clear `"Create Role First"` callout and direct navigation button to `/user/roles/create` (if user has `create_roles`/`manage_roles`) or instructions to contact the Store Admin.
- **Recommended Solution:** Add an explicit zero-active-roles guard banner in `UserForm.js` (and `CreateUser.js`) that disables user submission and links to `/user/roles/create`.

#### `[RBAC-HIGH-02]` Multiple Read API Endpoints Lack `permission:` Middleware (Accessible to Roleless / Restricted Users)
- **Severity:** High
- **Exact File & Function:** [routes/api.php](file:///Users/macminim4/Projects/StockMate_Final/routes/api.php#L125), [L153](file:///Users/macminim4/Projects/StockMate_Final/routes/api.php#L153), [L183](file:///Users/macminim4/Projects/StockMate_Final/routes/api.php#L183), [L216](file:///Users/macminim4/Projects/StockMate_Final/routes/api.php#L216), [L253](file:///Users/macminim4/Projects/StockMate_Final/routes/api.php#L253), [L436](file:///Users/macminim4/Projects/StockMate_Final/routes/api.php#L436), [L454](file:///Users/macminim4/Projects/StockMate_Final/routes/api.php#L454), [L486](file:///Users/macminim4/Projects/StockMate_Final/routes/api.php#L486), [L493](file:///Users/macminim4/Projects/StockMate_Final/routes/api.php#L493)
- **Evidence:** `GET /api/permissions`, `/api/settings`, `/api/brands`, `/api/product-categories`, `/api/units`, `/api/variations`, `/api/expense-categories`, `/api/taxes`, `/api/payment-methods` sit directly inside `check_subscription` without any `permission:` middleware (and `product-categories`, `units`, `expense-categories` `Route::get` lines explicitly override `Route::resource`'s middleware-protected `index`).
- **Actual Behavior:** A roleless user ("Role Assignment Pending") or unauthorized cashier with a valid token can fetch store settings, payment methods, taxes, expense categories, and permission schemas via direct API requests.
- **Expected Behavior:** Every non-bootstrapping API endpoint must enforce role/permission authorization (`has_role` + appropriate `view_*`/`manage_*` or POS/sale operational permissions).
- **Recommended Solution:** Add a middleware ensuring authenticated tenant users have an active role (for business routes), and wrap the unprotected `GET` routes with appropriate `permission:` (and `plan_feature:`) middleware covering legitimate POS/dropdown consumers.

#### `[RBAC-HIGH-03]` `GET /api/roles` Gated by `plan_feature:roles_permission` Deadlocks User Creation on Lower Plans
- **Severity:** High
- **Exact File & Function:** [routes/api.php](file:///Users/macminim4/Projects/StockMate_Final/routes/api.php#L159-L161)
- **Evidence:** `Route::middleware(['permission:view_roles|manage_roles|create_users|edit_users|manage_users', 'plan_feature:roles_permission'])->group(...)` wraps `GET /api/roles`.
- **Actual Behavior:** If a Store Admin's subscription plan has `roles_permission = 0`, `POST /api/users` is still permitted, yet `GET /api/roles` returns `403`. The Create User dropdown is empty and user creation becomes impossible.
- **Expected Behavior:** Reading assignable roles for user creation (`create_users|edit_users|manage_users`) must remain available (or provide system-seeded non-admin default roles), while `plan_feature:roles_permission` should gate *creating/editing/deleting custom roles* (`POST/PUT/PATCH/DELETE /api/roles`).
- **Recommended Solution:** Separate `GET /api/roles` (for `create_users|edit_users|manage_users` without `plan_feature:roles_permission`, or alongside default staff roles) from custom-role mutation routes.

#### `[RBAC-HIGH-04]` Browser Refresh Clears `loginUser.roles`, Breaking Store & Payment-Method Access for Store Admins
- **Severity:** High
- **Exact File & Function:** [resources/pos/src/AdminApp.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/AdminApp.js#L39-L40), [resources/pos/src/App.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/App.js#L122-L131), [resources/pos/src/store/reducers/authReducer.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/store/reducers/authReducer.js)
- **Evidence:** `authReducer` initializes `state = {}` and is only populated on `LOGIN_USER`. On browser reload, `App.js` only calls `fetchConfig()` (`allConfigData`), leaving `loginUser` as `{}`. `AdminApp.js:39-40` checks `if (loginUser.roles !== ROLES.ADMIN && route.path === "store") return;` (and same for `"payment-methods"`). Also `AdminApp.js:18`, `MasterLayout.js:40`, `Header.js:76`, `asideMenu.js:264` rely on `loginUser.roles`.
- **Actual Behavior:** After any browser refresh (`F5`), `loginUser.roles` is `undefined`, so Store Admins lose `/user/store` and `/user/payment-methods` routes and see **403 Access Denied**.
- **Expected Behavior:** Role checks in `AdminApp.js` and layout components should read authoritatively from `allConfigData.role` / `allConfigData.roles` / `allConfigData.is_super_admin` (falling back to `loginUser?.roles`).
- **Recommended Solution:** Hydrate `isAdmin` / `isSuperAdmin` / `activeRole` from `allConfigData` (returned by `GET /api/config`) across `AdminApp.js`, `MasterLayout.js`, `Header.js`, and `asideMenu.js`.

#### `[RBAC-HIGH-05]` Deleting a Sibling Store Cascades `tenants -> roles -> model_has_roles`, Making Other-Store Users Roleless
- **Severity:** High
- **Exact File & Function:** [app/Repositories/StoreRepository.php](file:///Users/macminim4/Projects/StockMate_Final/app/Repositories/StoreRepository.php#L291-L324) (`deleteStore()`), `database/migrations/2025_02_28_101103_add_tenant_id_to_roles_table.php`
- **Evidence:** `roles.tenant_id` has `ON DELETE CASCADE` to `tenants.id`, and `model_has_roles.role_id` has `ON DELETE CASCADE` to `roles.id`. `deleteStore()` only checks `UserStore::where('store_id', $store->id)->exists()`.
- **Actual Behavior:** If a user belongs to Store 1 (`T1`) and holds a role created under Store 2 (`T2`), deleting Store 2 (`$tenant->forceDelete()`) cascades and deletes the role + `model_has_roles` rows, leaving Store 1's user completely roleless.
- **Expected Behavior:** Store deletion must block if any user holds a role owned by that store/tenant (or roles must be owned at account-owner level, not deleted with a single branch tenant).
- **Recommended Solution:** Move custom role ownership to `owner_user_id` (Store Admin) or check `model_has_roles` across roles of `$tenant->id` before allowing `deleteStore()`.

#### `[RBAC-HIGH-06]` Direct `model_has_permissions` Bypass & `816`/`32` Orphaned Pivot Rows
- **Severity:** High
- **Exact File & Function:** [app/Http/Controllers/API/UserAPIController.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/UserAPIController.php#L292-L294) (`config()`), Spatie `HasPermissions::hasPermissionTo()`
- **Evidence:** Local DB contains `816` orphaned `model_has_roles` rows and `40` `model_has_permissions` rows (`32` orphaned, `8` on active `C2B5SubA` users).
- **Actual Behavior:** `AuthController::login` and `UserAPIController::config` return `permissions: []` when `!$hasRole`, yet Spatie's `permission:` middleware still returns `true` for any permission present in `model_has_permissions`. Meanwhile, deleting users outside Eloquent leaves orphaned pivot rows that could attach to future IDs if IDs are ever reset.
- **Expected Behavior:** Users without an active role must have **zero** effective permissions on both UI and backend APIs, and `model_has_permissions` should not grant backdoor access without an active role.
- **Recommended Solution:** Enforce active-role presence in authorization middleware (`EnsureUserHasActiveRole` or gate hook) and clean up orphaned pivot rows safely during a dedicated maintenance task.

#### `[RBAC-HIGH-07]` `StoreRestoreService` Can Restore Users Without Roles
- **Severity:** High
- **Exact File & Function:** [app/Services/StoreRestoreService.php](file:///Users/macminim4/Projects/StockMate_Final/app/Services/StoreRestoreService.php#L629-L665) (`restore()`)
- **Evidence:** Restores `users` table first, then restores `model_has_roles` while silently doing `$skipped++; continue;` if `$roleExists` is false.
- **Actual Behavior:** Restoring a backup whose roles were deleted or changed creates active `users` rows with zero rows in `model_has_roles`.
- **Expected Behavior:** Restore should preserve/recreate tenant roles before `model_has_roles`, or deactivate/flag users whose role could not be restored instead of silently leaving active roleless accounts.
- **Recommended Solution:** Ensure backup/restore validates and restores tenant roles before `model_has_roles` and reports/blocks orphaned user restores.

---

### MEDIUM Issues

#### `[RBAC-MED-01]` `getPageSize()` Clamps `roles?page[size]=0` to `10` (Truncating Role Dropdown)
- **Severity:** Medium
- **Exact File & Function:** [app/helpers.php](file:///Users/macminim4/Projects/StockMate_Final/app/helpers.php#L19-L33) (`getPageSize()`), [resources/pos/src/store/action/roleAction.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/store/action/roleAction.js#L152-L168) (`fetchAllRoles()`)
- **Evidence:** `fetchAllRoles()` requests `roles?page[size]=0`; `getPageSize()` rejects `$validated < 1` and returns `$default = 10`.
- **Actual Behavior:** `UserForm.js` receives at most 10 roles; roles 11+ are invisible during user creation/editing.
- **Expected Behavior:** Support an explicit `all` / `page[size]=0` handling (capped safely, e.g., `200`) or dedicated `/api/roles/options` endpoint returning all active assignable roles.

#### `[RBAC-MED-02]` `AuthController::login` Does Not Subtract Plan-Restricted Permissions
- **Severity:** Medium
- **Exact File & Function:** [app/Http/Controllers/API/AuthController.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/AuthController.php#L101-L106) (`login()`), vs. [app/Http/Controllers/API/UserAPIController.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/UserAPIController.php#L292-L301) (`config()`)
- **Evidence:** `config()` calls `PlanFeatureService::getRestrictedPermissions($user)` and diffs them out; `AuthController::login()` does not.
- **Actual Behavior:** `POST /api/login` returns restricted permissions, causing `authAction.js` to navigate to a feature route (e.g. `/user/dashboard` or `/user/pos`) right before `fetchConfig()` removes them and flashes `Access Denied`.
- **Expected Behavior:** Apply `PlanFeatureService::getRestrictedPermissions($user)` consistently in `AuthController::login`, `demoStoreAdminLogin`, and `quickLogin`.

#### `[RBAC-MED-03]` `AuthController::register` Omits `UserStore` Pivot & `AdminRepository::storeAdmin` Misses `\Error`
- **Severity:** Medium
- **Exact File & Function:** [app/Http/Controllers/API/AuthController.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/AuthController.php#L276-L287) (`register()`), [app/Repositories/AdminRepository.php](file:///Users/macminim4/Projects/StockMate_Final/app/Repositories/AdminRepository.php#L79-L120) (`storeAdmin()`)
- **Evidence:** `register()` creates `Store` and `MultiTenant` without `UserStore::create(...)`. `storeAdmin()` catches `Exception $e` rather than `Throwable $e` when `$plan` could be null.
- **Actual Behavior:** Newly registered Store Admins lack a `user_stores` record (relying on fallback logic in `StoreAPIController::index`), and missing default plans throw an uncaught `\Error`.
- **Expected Behavior:** Create `UserStore` pivot consistently and catch `Throwable` for clean rollback.

#### `[RBAC-MED-04]` `UserForm.js` Save Button Remains Disabled When Only `stores` Changes on Edit
- **Severity:** Medium
- **Exact File & Function:** [resources/pos/src/components/users/UserForm.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/users/UserForm.js#L79-L87) (`disabled`)
- **Evidence:** `disabled` compares `first_name`, `last_name`, `email`, `phone`, `image`, and `role_id`, omitting `stores` / `selectStore`.
- **Actual Behavior:** Editing a user solely to add/remove stores keeps the Save button disabled.
- **Expected Behavior:** Compare normalized `stores` arrays in `disabled` so store assignment changes enable Save.

#### `[RBAC-MED-05]` `EditUser.js` & `EditRole.js` Stale Redux State & Unstable Effect Dependencies
- **Severity:** Medium
- **Exact File & Function:** [resources/pos/src/components/users/EditUser.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/users/EditUser.js#L13-L40), [resources/pos/src/components/roles/EditRole.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/roles/EditRole.js#L29-L41), [resources/pos/src/components/roles/RoleForm.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/roles/RoleForm.js#L19-L24)
- **Evidence:** `EditUser` mounts `<UserForm>` whenever `users.length === 1` without checking `String(users[0].id) === String(id)`. `EditRole` creates a fresh `itemsValue` array every render while `RoleForm`'s `useEffect` watches `[singleRole]`.
- **Actual Behavior:** Navigating to edit a user after a 1-item user search can hydrate the wrong user; clicking checkboxes in `EditRole` can reset if `roles`/`permissions` re-render.
- **Expected Behavior:** Gate form mounting on matching `id` (`!isLoading && matchedItem && String(matchedItem.id) === String(id)`) and stabilize `RoleForm` initialization.

#### `[RBAC-MED-06]` Validation Field Errors Stripped by `Handler.php` & Ignored by `userAction.js`/`roleAction.js`
- **Severity:** Medium
- **Exact File & Function:** [app/Exceptions/Handler.php](file:///Users/macminim4/Projects/StockMate_Final/app/Exceptions/Handler.php#L67-L73) (`render()`), [resources/pos/src/store/action/userAction.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/store/action/userAction.js#L109-L138), [resources/pos/src/components/users/UserForm.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/users/UserForm.js#L106)
- **Evidence:** `Handler.php` discards `$exception->errors()` on `ValidationException`; `UserForm.js` also calls `setErrors("")` (overwriting error object with empty string).
- **Actual Behavior:** Users only see a single generic toast message (`firstError[0]`) instead of per-field validation feedback.
- **Expected Behavior:** Preserve `errors` bag in `422` JSON responses (without breaking existing `message` field) and map server field errors into form state.

#### `[RBAC-MED-07]` Quota Check Runs Outside DB Transaction in `UserAPIController::store`
- **Severity:** Medium
- **Exact File & Function:** [app/Http/Controllers/API/UserAPIController.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/UserAPIController.php#L74-L87), [app/Services/Subscription/SubscriptionQuotaService.php](file:///Users/macminim4/Projects/StockMate_Final/app/Services/Subscription/SubscriptionQuotaService.php#L84-L87)
- **Evidence:** `assertCanCreate()` checks `if (DB::transactionLevel() > 0)` before `lockForUpdate()`, while `UserAPIController::store()` calls it before `UserRepository::storeUser()` opens the transaction.
- **Actual Behavior:** Concurrent `POST /api/users` requests can race past `max_users` quota limits.
- **Expected Behavior:** Execute `assertCanCreate()` inside the `DB::transaction()` around user creation.

---

### LOW Issues

#### `[RBAC-LOW-01]` `roles` and `permissions` Tables Lack Composite Unique Constraints at DB Level
- **Severity:** Low
- **Exact File & Function:** `database/migrations/2022_02_21_073634_create_permission_tables.php`
- **Evidence:** `SHOW CREATE TABLE roles` and `SHOW CREATE TABLE permissions` show no unique index on `(tenant_id, name, guard_name)` or `(name, guard_name)`.
- **Actual Behavior:** Uniqueness relies solely on Laravel request validation; concurrent requests or seeders could insert duplicates.
- **Expected Behavior:** Enforce unique `(owner_user_id, tenant_id, name, guard_name)` / `(name, guard_name)` at the database level after normalizing existing data.

#### `[RBAC-LOW-02]` `UserDetail.js` Omits Assigned Role and Stores
- **Severity:** Low
- **Exact File & Function:** [resources/pos/src/components/users/UserDetail.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/users/UserDetail.js#L63-L86)
- **Evidence:** Table displays only `first_name`, `last_name`, `email`, `phone`, `created_at`.
- **Actual Behavior:** Administrators inspecting User Details cannot see the user's assigned role or assigned stores.
- **Expected Behavior:** Render Role (with status / `"No Role Assigned"` badge) and Assigned Stores in `UserDetail.js`.

#### `[RBAC-LOW-03]` `Login.js` Redirects Authenticated Non-Dashboard Users to `/user/access-pending`
- **Severity:** Low
- **Exact File & Function:** [resources/pos/src/components/auth/Login.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/auth/Login.js#L53-L68)
- **Evidence:** `else if (Array.isArray(config) && config.length > 0) { navigate("/user/access-pending"); }`
- **Actual Behavior:** An already-authenticated Cashier visiting `/login` is briefly sent to `/user/access-pending` before `AdminApp.js` redirects them to `/user/pos`.
- **Expected Behavior:** Reuse a shared `resolveLandingRoute(permissions, allConfigData, loginUser)` helper across `Login.js`, `App.js`, `authAction.js`, and `AdminApp.js`.

#### `[RBAC-LOW-04]` `RoleForm.js` Wraps Submit `<input>` in `<div onClick>` Without Saving/Disabled State
- **Severity:** Low
- **Exact File & Function:** [resources/pos/src/components/roles/RoleForm.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/roles/RoleForm.js#L351-L371)
- **Evidence:** `<div onClick={onEdit}><input type='submit' .../></div>` without `disabled={isSaving}` or form `onSubmit`.
- **Actual Behavior:** Pressing Enter or double-clicking Save can trigger duplicate `POST`/`PATCH` requests, and `RoleAPIController::destroy` passes null `$role->display_name` when `display_name` is missing.
- **Expected Behavior:** Use standard `<Form onSubmit={...}>` with loading/disabled state and `display_name ?? name` fallback.

---

## 12. Recommended Fix Architecture

To satisfy the core role-first requirement cleanly while fixing multi-store lockouts and privilege escalation without breaking existing tenants:

1. **Decouple Role Ownership from Active Request Store (`owner_user_id` + `status`):**
   - Add `owner_user_id` (nullable `unsignedBigInteger` FK -> `users.id`, referencing the Store Admin account owner), `store_id` (nullable `unsignedBigInteger` FK -> `stores.id`, optional store restriction), and `status` (`tinyint(1)`, default `1`) to `roles`.
   - Backfill `owner_user_id` for existing custom roles from `stores.user_id` via `roles.tenant_id = stores.tenant_id`.
   - **Remove** the `'tenant'` global scope from `App\Models\Role::booted()` so `$user->roles()` and Spatie's `PermissionRegistrar` NEVER silently drop valid roles when `Auth::user()->tenant_id` changes across sibling stores. Enforce role visibility/assignment strictly in `RoleAPIController`, `UserAuthorizationService`, and `UserRepository`.
2. **Role Activation & Enforcement:**
   - Add `POST /api/roles/{role}/status` (or `toggle-status`) for Store Admins (protected by `permission:edit_roles|manage_roles` and `UserAuthorizationService`).
   - Filter inactive roles (`status = 1`) in:
     - Assignable role dropdown (`GET /api/roles?active_only=1` and `UserAuthorizationService::assertRoleAssignableByTenantUser()` -> `422` if inactive).
     - `AuthController::login()`, `UserAPIController::config()`, and a request-level check (`active_role` middleware or Gate check) so a user with only an inactive role receives `has_role: false`, `permissions: []`, and is blocked from APIs (`403`) + shown a clear message on `PendingRoleAssignmentPage`.
3. **Fix Granular Permission Assignment (`RoleForm` + `RoleRepository` + `UserAuthorizationService`):**
   - Update `RoleForm.js` + `RoleRepository` to send and persist **only** the explicitly checked permission IDs (never auto-flattening the parent `manage_*` ID when only `view_*` is checked).
   - Add an explicit `"Full Manage"` toggle or compute `manage_*` ONLY if explicitly selected, and fix `UserAuthorizationService::assertCanManageRolePermissions()` to validate flat/normalized permission IDs accurately.
4. **Role-First User Creation Workflow (Backend + Frontend):**
   - Separate `GET /api/roles` read access for `create_users|edit_users|manage_users` from `plan_feature:roles_permission` (or provide active assignable roles safely), and fix `getPageSize()` / `fetchAllRoles()` so >10 roles are never truncated.
   - In `UserForm.js`: if `activeAssignableRoles.length === 0`, block creation and display a clear **"Create a Role First"** card/CTA linking to `/user/roles/create`.
   - Fix `UserForm.js` `disabled` check (`stores` included), `setErrors({})`, `EditUser.js` ID-match loading guard, `UserDetail.js` role/store display, and `AdminApp.js` refresh resilience (`allConfigData` instead of `loginUser.roles`).
5. **Lock Down Unprotected APIs & Clean Up DB Orphans (Separate Data Hygiene Step):**
   - Add `EnsureUserHasActiveRole` / `permission:` middleware to `/api/settings`, `/api/permissions`, `/api/product-categories`, `/api/units`, `/api/expense-categories`, `/api/taxes`, `/api/payment-methods`, `/api/brands`, `/api/variations` (ensuring POS/cashier read access uses `manage_pos_screen|view_sale|...` where genuinely needed by POS).
   - Unify `PlanFeatureService::getRestrictedPermissions()` in `AuthController::login()`.

---

## 13. Safe Implementation Phases

| Phase | Scope | Risk / Rollback Notes |
|---|---|---|
| **Phase 1: Schema & Role Resolution Repair** | Additive migration (`roles.owner_user_id`, `roles.status` default `1`, optional `roles.store_id`); backfill `owner_user_id` from `stores`; remove `Role::booted()` `'tenant'` global scope; fix `AuthController::login()` + `UserAPIController::config()` to filter `status = 1`. | **High-impact fix** — immediately resolves multi-store "Role Assignment Pending" without altering user passwords or permissions. Reversible by migration rollback. |
| **Phase 2: Permission Assignment & Escalation Fix** | Fix `RoleForm.js`, `EditRole.js`, `RoleRepository`, and `UserAuthorizationService::assertCanManageRolePermissions()` so `view_*` does not silently grant `manage_*` and sub-users with `manage_roles` work properly. | Audit existing custom roles before/after to ensure intentionally `manage_*`-only roles retain expected access. |
| **Phase 3: Role Activation Lifecycle & User Creation Hardening** | Add role status toggle API & UI (`Role.js`, `RoleForm.js`), enforce `role.status === 1` in `UserAuthorizationService` & `active_role` middleware, move `SubscriptionQuotaService` inside `storeUser()` transaction, fix `fetchAllRoles()` pagination & `plan_feature` separation on `GET /api/roles`, guard `StoreRepository::deleteStore()` and `StoreRestoreService`. | Additive and fail-closed. |
| **Phase 4: Frontend Role-First UX & Refresh Resilience** | Implement `"Create Role First"` empty state in `UserForm.js`, fix `EditUser.js` ID-match & `stores` dirty-check, fix `AdminApp.js` / `MasterLayout.js` / `Login.js` to use `allConfigData` + shared landing resolver, add role/store display to `UserDetail.js`, preserve `errors` bag in `Handler.php`. | Rebuild Mix production assets after changes. |
| **Phase 5: Endpoint Hardening & Read-Only DB Hygiene** | Add missing `permission:` middleware on unprotected `GET` routes; after explicit approval & backup, inspect/remediate the `67` roleless users, `816` orphaned `model_has_roles`, `40` `model_has_permissions`, and `pos@hishn.com` in production via an audited, reversible artisan command. | **Never** run mass DB cleanups without a verified backup and operator sign-off. |

---

## 14. Files and Functions Expected to Change

- **Database Migrations (New):**
  - `database/migrations/2026_12_xx_xxxxxx_add_owner_and_status_to_roles_table.php`
- **Backend Models & Services:**
  - [app/Models/Role.php](file:///Users/macminim4/Projects/StockMate_Final/app/Models/Role.php): `booted()`, `rules()`, `prepareAttributes()`, `owner()`, `scopeActive()`
  - [app/Services/UserAuthorizationService.php](file:///Users/macminim4/Projects/StockMate_Final/app/Services/UserAuthorizationService.php): `assertRoleAssignableByTenantUser()`, `assertRoleAccessibleByActor()`, `assertCanManageRolePermissions()`, `authorizedOwnerIds()`
  - [app/Repositories/RoleRepository.php](file:///Users/macminim4/Projects/StockMate_Final/app/Repositories/RoleRepository.php): `storeRole()`, `updateRole()`
  - [app/Repositories/UserRepository.php](file:///Users/macminim4/Projects/StockMate_Final/app/Repositories/UserRepository.php): `storeUser()`, `updateUser()`, `getUsers()`
  - [app/Repositories/StoreRepository.php](file:///Users/macminim4/Projects/StockMate_Final/app/Repositories/StoreRepository.php): `deleteStore()`
  - [app/Services/StoreRestoreService.php](file:///Users/macminim4/Projects/StockMate_Final/app/Services/StoreRestoreService.php): `restore()`
- **Backend Controllers, Middleware, Requests, & Routing:**
  - [app/Http/Controllers/API/AuthController.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/AuthController.php): `login()`, `demoStoreAdminLogin()`, `quickLogin()`, `register()`
  - [app/Http/Controllers/API/UserAPIController.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/UserAPIController.php): `store()`, `update()`, `config()`
  - [app/Http/Controllers/API/RoleAPIController.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/RoleAPIController.php): `index()`, `store()`, `update()`, `destroy()`, `statusUpdate()` (new)
  - [app/Http/Middleware/EnsureUserHasActiveRole.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Kernel.php) (new middleware + kernel alias)
  - [app/Exceptions/Handler.php](file:///Users/macminim4/Projects/StockMate_Final/app/Exceptions/Handler.php): `render()` (`ValidationException` field `errors`)
  - [app/helpers.php](file:///Users/macminim4/Projects/StockMate_Final/app/helpers.php): `getPageSize()`
  - [routes/api.php](file:///Users/macminim4/Projects/StockMate_Final/routes/api.php): `roles` read vs mutation middleware, unprotected `GET` routes
- **Frontend Source:**
  - [resources/pos/src/AdminApp.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/AdminApp.js)
  - [resources/pos/src/App.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/App.js)
  - [resources/pos/src/components/auth/Login.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/auth/Login.js)
  - [resources/pos/src/components/auth/PendingRoleAssignmentPage.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/auth/PendingRoleAssignmentPage.js)
  - [resources/pos/src/components/MasterLayout.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/MasterLayout.js)
  - [resources/pos/src/components/roles/Role.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/roles/Role.js), `EditRole.js`, `RoleForm.js`
  - [resources/pos/src/components/users/UserForm.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/users/UserForm.js), `EditUser.js`, `UserDetail.js`
  - [resources/pos/src/store/action/authAction.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/store/action/authAction.js), `roleAction.js`, `userAction.js`

---

## 15. Regression Test Plan

| Test Category | Target Suite | Scenarios to Verify |
|---|---|---|
| **Role-First User Creation (Backend)** | `tests/Feature/UserRoleAndLoginRegressionTest.php` | Missing/empty/null/inactive/foreign-tenant/admin/superadmin `role_id` rejected (`422`/`403`); valid active role persists with `UserStore` and owner quota transaction lock; >10 roles returned in role selector endpoint; user creation works even when `roles_permission` feature restricts *custom role creation*. |
| **Granular Permission & Escalation (Backend)** | `tests/Feature/Phase1SecurityRbacTest.php` & `UserManagementSecurityTest.php` | Role granted `view_products` only does **not** receive `manage_products` (`POST/PUT/DELETE /api/products` returns `403`); staff with `manage_roles` can create roles within their own permission ceiling and is blocked (`403`) above ceiling; tampered/unknown nested IDs rejected (`403`/`422`). |
| **Role Lifecycle & Deactivation (Backend)** | `tests/Feature/RoleLifecycleTest.php` (new) | Activate/deactivate role; inactive role cannot be assigned (`422`); user with deactivated role sees `has_role: false, permissions: []` on `/api/login` & `/api/config` and receives `403` on business APIs; deleting store blocked if role is in use by another store's user. |
| **Multi-Store Role Resolution & Switcher (Backend)** | `tests/Feature/UserRoleAndLoginRegressionTest.php` | Multi-store user (like Hishna / FreshMart pattern) assigned sibling-store role resolves `has_role: true` and correct permissions in both `/api/login` and `/api/config`; calling `POST /api/change-store/{store}` preserves role and permissions; legacy roleless user with `model_has_permissions` cannot bypass API routes. |
| **Endpoint Protection Matrix (Backend)** | `tests/Feature/PhaseH2RouteAuthorizationTest.php` | Roleless user and unauthorized cashier receive `403` on `/api/settings`, `/api/permissions`, `/api/taxes`, `/api/payment-methods`, `/api/expense-categories`; authorized POS/admin users retain access. |
| **Role-First UI & Auth Guards (Jest)** | `resources/pos/src/__tests__/rbacRoleFirstWorkflow.test.js` (new) & `pendingRoleAndProfitUi.test.js` | `UserForm` renders `"Create Role First"` blocker when 0 active roles exist; `UserForm` enables Save when only `stores` changes; `EditUser` ignores stale Redux user; `RoleForm` sends explicit child permissions only; `AdminApp` preserves `/user/store` & `/user/payment-methods` for Store Admin after hard refresh (`loginUser = {}`). |
