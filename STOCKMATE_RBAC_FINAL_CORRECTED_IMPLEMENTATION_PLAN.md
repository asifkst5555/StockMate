# STOCKMATE — FINAL CORRECTED RBAC ARCHITECTURE & IMPLEMENTATION PLAN

**Project:** StockMate SaaS POS & Inventory (`/Users/macminim4/Projects/StockMate_Final`)  
**Branch:** `fix/profit-calculation-and-user-role`  
**Baseline HEAD:** `69d79b7d579c14450138bf62db176d45f99558bf`  
**Mode:** Read-Only Architecture Correction & Implementation-Readiness Plan  
**Supersedes / Corrects:** Contradictions and unsafe recommendations identified in `STOCKMATE_RBAC_REMEDIATION_IMPLEMENTATION_PLAN.md` and `STOCKMATE_ROLE_TEMPLATE_PERMISSION_MATRIX.md`.

---

## 1. Executive Summary

This corrected implementation plan resolves all architectural, security, database-integrity, and least-privilege contradictions from the earlier RBAC remediation draft before any source code edits or migrations are executed.

### Mandatory Corrections Incorporated
1. **Multi-Store Ownership & Isolation (`roles`):** Custom roles belong to an Account Owner (`owner_user_id`, FK to `users.id`) and are either **owner-global** (`store_id = NULL`) or **store-specific** (`store_id = <id>`). Active role resolution uses deterministic single-role precedence for the active store without unioning permissions across unrelated roles/stores and without vanishing on `POST /api/change-store/{store}`.
2. **Foreign-Key Safety (`ON DELETE RESTRICT`):** Rejects `roles.store_id ON DELETE SET NULL` (because `NULL` means all owner stores and would silently widen a branch role into a multi-store role upon store deletion) and rejects `roles.owner_user_id ON DELETE CASCADE` (which would silently destroy role history). Both FKs use `ON DELETE RESTRICT` with transactional pre-checks, reassignment/archival, and audit logging.
3. **Deterministic Evidence-Based Backfill (No `LIMIT 1`, No Blind Owner-Global Conversion):** Replaces `LIMIT 1` store lookup with deterministic evidence-based classification (`roles.tenant_id -> stores.tenant_id -> stores.user_id`, assigned users' `user_stores` memberships, and branch vs multi-store usage evidence) plus an immutable dry-run classification report leaving any ambiguous or orphaned rows untouched for operator review.
4. **Permanent Elimination of Nested Permission Flattening & Escalation:** Normalizes role permission payloads to flat integer IDs across `RoleForm.js`, `RoleRepository.php`, and `UserAuthorizationService.php`, validates every ID against the live `permissions` table by canonical name/ID, enforces backend creator permission ceilings, and adds an explicit `Full Manage` (`manage_*`) UI column instead of silently coupling `manage_*` with `view_*`.
5. **Genuinely Least-Privilege `Manager` & `POS Operator` Templates + Financial Report Separation:** Excludes all `manage_*` and `delete_*` permissions from `Manager` (`48` existing / `50` post-report extension; `expenses` limited to `view_expenses` + `create_expenses` only, with `edit_expenses` Account-Owner opt-in) and `POS Operator` (`8` existing / `8` post-extension), splits `manage_*`-only routes in `routes/api.php` (`brands`, `product_categories`, `variations`, `quotations`, `expenses`, `expense_categories`, `customers`, `dashboard`, `pos_screen`), and removes `manage_pos_screen` and `manage_dashboard` from all reporting/valuation/custom-export/import routes (`routes/api.php:557`) and `ManageStockAPIController::stockValuation()`.
6. **Subscription / Role-Listing Deadlock Resolution:** Separates `GET /api/roles/assignable` (allowed for `create_users|edit_users|manage_users` + `Role::ADMIN` without `plan_feature:roles_permission`, returning read-only plan-bounded system preset roles on lower tiers and active owner roles when custom roles are enabled) from custom role CRUD (`GET/POST/PUT/DELETE /api/roles`, `GET /api/role-templates`, gated by `plan_feature:roles_permission`).
7. **Complete Role Lifecycle & Immediate Token Revocation:** Deactivating or deleting/archiving a role clears Spatie permission cache and immediately revokes active Sanctum tokens and sessions (`UserAuthorizationService::revokeUserSessionsAndTokens()`) for affected users. Hard deletion of any assigned role (`model_has_roles` count > 0) is blocked.

---

## 2. Revalidated Root Causes & Critical Corrections

| ID | Area | Verified Code Evidence | What Was Wrong / Contradictory | Final Corrected Design |
|---|---|---|---|---|
| **CORR-01** | Role Multi-Store Scope | `app/Models/Role.php:47-58` (`'tenant'` global scope filters `tenant_id IS NULL OR tenant_id = Auth::user()->tenant_id`) | Switching stores changes `user.tenant_id`, causing custom roles created in Store A to disappear in Store B and `$user->roles` in `UserAPIController::config()` to evaluate empty -> `/pending-role` redirect. | Replace runtime custom-role filtering with `owner_user_id` + nullable `store_id` via `RoleResolutionService`; bypass `'tenant'` global scope during auth/config role lookup; enforce active-store owner & store compatibility. |
| **CORR-02** | Foreign Key Safety | Prior draft `§8.1` proposed `store_id ON DELETE SET NULL` and `owner_user_id ON DELETE CASCADE` | `SET NULL` converts a store-locked role into an owner-global role on store deletion (privilege escalation). `CASCADE` destroys audit trail and role records silently. | Use `ON DELETE RESTRICT` on both `roles.store_id` and `roles.owner_user_id`. Enforce explicit reassignment/archival and audit snapshots inside `StoreRepository::deleteStore()` and `AdminAPIController::destroy()`. |
| **CORR-03** | Role Backfill | Prior draft `§8.1` proposed `LIMIT 1` lookup on `stores` | Arbitrary `LIMIT 1` guesses ownership if a `tenant_id` maps to >1 store/owner or 0 stores. | Run deterministic classification (`1:1` unique verified `stores.user_id` vs `AMBIGUOUS` vs `ORPHANED`). Auto-backfill ONLY verified `1:1` rows after dry-run report approval; leave ambiguous/orphaned rows unchanged for operator review. |
| **CORR-04** | Nested Permission Flattening | `RoleForm.js:135-157`, `RoleRepository.php:49,68`, `UserAuthorizationService.php:276-319` | `RoleForm` sends `[{id: manageId, child_permission: [childIds]}]`. `givePermissionTo` flattens the object (silently granting `manage_*`), and `assertCanManageRolePermissions()` resolves `$numericIds = []` -> loads all 109 permissions -> skips ceiling check! | Accept flat canonical `permissions: int[]` ONLY (reject nested arrays/objects with `422`); validate IDs exist in `permissions`; enforce backend creator ceiling (`actor` must hold every requested permission unless `SUPER_ADMIN` or `ADMIN` within plan); explicitly expose `Full Manage` column in UI. |
| **CORR-05** | Manager Least-Privilege | `STOCKMATE_ROLE_TEMPLATE_PERMISSION_MATRIX.md §4.2` granted `manage_product_categories`, `manage_brands`, `manage_variations`, `manage_quotations`, `manage_expenses`, `manage_reports`; `routes/api.php:129,184,278,393,439,445` only check `manage_*` | Those `manage_*` permissions currently authorize `DELETE` endpoints, and `manage_reports` authorizes P&L (`ReportAPIController::getProfitLossReport`), product cost (`Product::canViewProductCost`), stock/warehouse valuations, and bulk exports. | Exclude ALL `manage_*` and `delete_*` from Manager. Split those 6 route groups + `customers`, `dashboard`, `pos_screen` in P0 before template rollout. Separate operational/sales reports from P&L, cost/margin, and valuations. |
| **CORR-06** | POS Operator Exposure | `routes/api.php:557` (`permission:manage_reports\|manage_dashboard\|manage_pos_screen`), `ManageStockAPIController::stockValuation()` (lines `110-134`), `routes/api.php:364` (`edit_sale\|manage_pos_screen`) | Any user with `manage_pos_screen` can query `/api/stock-valuation` (`cost_valuation`, `potential_profit`), `/api/custom-reports/*`, `/api/import-jobs/*`, Excel/PDF exports, and edit/delete sale payments (`DELETE /api/sales/{id}/payment`). | Strip `manage_pos_screen` and `manage_dashboard` from `routes/api.php:557`, `PUT /api/sales`, `DELETE /api/sales/{id}/payment`, and `GET /api/register-report`. Add explicit `Product::canViewProductCost()` check to `stockValuation()`. Update frontline POS routes to work with `view_pos_screen` (no `manage_pos_screen`). |
| **CORR-07** | Subscription Deadlock | `routes/api.php:171` (`GET /api/roles` requires `plan_feature:roles_permission`) | Simply removing `plan_feature:roles_permission` from `GET /api/roles` weakens custom-role plan gating; keeping it blocks lower-tier plans from selecting any role during role-first user creation. | Keep `GET/POST/PUT/DELETE /api/roles` and `GET /api/role-templates` behind `plan_feature:roles_permission`; add `GET /api/roles/assignable` (no `plan_feature:roles_permission`, requires `create_users\|edit_users\|manage_users`) returning owner roles (if plan permits) or bounded system preset roles (on basic plans). |
| **CORR-08** | Pending Role Root Cause | `AuthController::login` / `UserAPIController::config` / `User::prepareAttributes` + unguarded staff creation + `Role` `'tenant'` scope | Account reaches `PendingRoleAssignmentPage` whenever resolved active role array is empty (legacy roleless user such as `67` users in local `digital_inventory_pos`, deactivated/missing role, `store_id` mismatch, or `Role` `'tenant'` scope hiding custom role after store switch/login). | Deterministic `RoleResolutionService` + `config()` returning explicit `role_status`, `active_role`, `permissions`, `role_block_reason`; hard role-first requirement in `CreateUserRequest` / `UpdateUserRequest` / `UserRepository`; `PendingRoleAssignmentPage` shows recovery details without auto-granting a fallback role. |

---

## 3. Role Ownership, Multi-Store Isolation & Deterministic Resolution Architecture

### 3.1 Role Classification Model
Every row in `roles` MUST fall into exactly one of three mutually exclusive ownership classes:

| Class | `name` / Identity | `owner_user_id` | `store_id` | `is_system` | Assignability & Boundaries |
|---|---|---|---|---|---|
| **Platform Super Admin** | `superadmin` | `NULL` | `NULL` | `true` | Assignable ONLY by an existing `superadmin` via Super Admin endpoints (`/sadmin/*`). Never shown in store role forms/templates. |
| **Account / Store Owner** | `admin` | `NULL` | `NULL` | `true` | Assigned automatically at store-owner registration (`AuthController::register`), Super Admin tenant-owner creation (`AdminRepository`), or owner-provisioned admin flow. Represents `stores.user_id` ownership. Never selectable as a staff template or assignable by delegated Store Admins. |
| **Owner Custom / Delegated Role** | Owner-defined (never `superadmin`/`admin`) | `<owner_user_id>` (Required) | `NULL` (all owner stores) OR `<store_id>` (single store) | `false` | Isolated to `owner_user_id`. Store-specific roles (`store_id != NULL`) are valid ONLY inside that store (`stores.id = roles.store_id` AND `stores.user_id = roles.owner_user_id`). |
| **System Assignable Presets (Lower-Tier Plans Only)** | `system_preset_manager`, `system_preset_pos_operator` | `NULL` | `NULL` | `true` (`is_system_preset = true`) | Read-only fallback assignable via `GET /api/roles/assignable` ONLY when the account's subscription lacks `roles_permission` (`plan_feature:roles_permission` disabled). Never editable or deletable by tenants; effective permissions are still clipped by `PlanFeatureService::getRestrictedPermissions()`. |

### 3.2 Deterministic Active Role Selection (`RoleResolutionService`)
Because Spatie's `model_has_roles` table is many-to-many, StockMate enforces two complementary invariants:
1. **Write-Time Invariant (Primary Role Assignment):** Staff provisioning (`UserRepository::storeUser` / `updateUser` / `UserAPIController`) ALWAYS uses `syncRoles([$role->id])` after verifying role ownership, store compatibility, and `is_active = true`. Direct permissions (`model_has_permissions`) are forbidden for store/staff users (and cleared on role update/sync to close `RBAC-HIGH-06`).
2. **Read-Time Deterministic Resolver (No Permission Unioning Across Roles):**
   Given authenticated `$user` and resolved `$activeStore` (from `$user->tenant_id` matched to `stores.tenant_id`):
   1. **Super Admin:** If `$user->hasRole(Role::SUPER_ADMIN)` (queried without `roles`'s `'tenant'` scope): immediately active platform Super Admin.
   2. **Account Owner (`Role::ADMIN`):** If `$user->hasRole(Role::ADMIN)`:
      - Verify `$activeStore` belongs to `$user` (`stores.user_id === $user->id`) OR `$user` is explicitly assigned via `UserStore` where `stores.user_id === $user->id` lineage matches owner scope. (Prevents cross-tenant hijack if `tenant_id` ever points outside owned/assigned stores.)
      - Resolves `Role::ADMIN` with full owner authority bounded by `PlanFeatureService::getRestrictedPermissions()`.
   3. **Staff / Delegated Users:**
      - Verify user holds active store membership (`UserStore::where('user_id', $user->id)->where('store_id', $activeStore->id)->exists()`). If `$activeStore` has no `UserStore` record for non-owner staff, return `NO_ACTIVE_STORE_MEMBERSHIP` -> **0 permissions**.
      - Fetch candidate roles via `$user->roles()->withoutGlobalScope('tenant')` filtering:
        - `roles.is_active = true`
        - `roles.archived_at IS NULL`
        - `roles.name NOT IN ('superadmin', 'admin')`
        - Either:
          - Custom role belonging to active store's owner: `roles.owner_user_id === $activeStore->user_id` AND (`roles.store_id IS NULL` OR `roles.store_id === $activeStore->id`); OR
          - System preset role (`roles.is_system_preset = true`) when account's active plan does not include `roles_permission` (or legacy active assignment to preset).
      - **Deterministic Precedence (if legacy data has >1 qualifying active role):**
        - **Priority 1:** Store-specific role (`roles.store_id === $activeStore->id`).
        - **Priority 2:** Owner-global role (`roles.store_id IS NULL AND roles.owner_user_id === $activeStore->user_id`).
        - **Priority 3:** System preset role (`roles.is_system_preset = true`).
        - **Tie-breaker within same priority:** Lowest `roles.id` (logged as warning `MULTI_ROLE_TIEBREAK` for admin reconciliation; permissions of the other duplicate roles are **NEVER unioned**).
      - **Resulting Permissions:** Strictly `$selectedRole->permissions` minus `PlanFeatureService::getRestrictedPermissions($activeOwner)`.
      - **If `0` qualifying roles exist:** Return `$activeRole = null`, `$permissions = []`, and explicit diagnostic `role_block_reason`:
        - `NO_ROLE_ASSIGNED` (no rows in `model_has_roles`)
        - `ROLE_INACTIVE` (all assigned roles have `is_active = false` or `archived_at != null`)
        - `STORE_ROLE_MISMATCH` (assigned role is locked to another `store_id` or `owner_user_id`)
        - `NO_STORE_MEMBERSHIP` (staff lacks `UserStore` row for active store)

### 3.3 Store Switching Behavior (`POST /api/change-store/{store}`)
In `StoreAPIController::changeStore()`:
1. Verify `$targetStore` exists and belongs to `$user` (`stores.user_id === $user->id` or `UserStore` membership).
2. For non-owner/non-superadmin staff: invoke `RoleResolutionService::resolveActiveRoleForStore($user, $targetStore)`.
   - If `$targetStore` resolves an active owner-global role (`store_id = NULL`, same `owner_user_id`) or a role scoped to `$targetStore->id`: switch succeeds, permission cache is respected, new `/api/config` returns active role + permissions cleanly on browser refresh.
   - If `$targetStore` resolves NO active role (e.g., user only has a role restricted to Store A): **reject store switch with `403`** (`"You do not have an active role assigned for the selected store."`) so the user is never dropped into a broken `/pending-role` session mid-navigation.

---

## 4. Database Migration Design & Safe Foreign-Key Strategy

### 4.1 Schema Changes (`roles` + `rbac_audit_logs`)
Create two additive, reversible migrations (no destructive drops of existing columns until legacy consumers are updated):

**Migration 1: Enhance `roles` table**
- `owner_user_id` (`BIGINT UNSIGNED NULL`, after `tenant_id`, FK `roles_owner_user_id_foreign` -> `users(id)` **`ON DELETE RESTRICT`** `ON UPDATE CASCADE`).
- `store_id` (`BIGINT UNSIGNED NULL`, after `owner_user_id`, FK `roles_store_id_foreign` -> `stores(id)` **`ON DELETE RESTRICT`** `ON UPDATE CASCADE`).
- `is_active` (`BOOLEAN NOT NULL DEFAULT 1`, after `guard_name`).
- `is_system` (`BOOLEAN NOT NULL DEFAULT 0`, after `is_active`).
- `is_system_preset` (`BOOLEAN NOT NULL DEFAULT 0`, after `is_system`).
- `template_key` (`VARCHAR(50) NULL`, after `display_name`).
- `is_customized` (`BOOLEAN NOT NULL DEFAULT 0`, after `template_key`).
- `archived_at` (`TIMESTAMP NULL`, after `is_customized`).
- `deactivated_at` (`TIMESTAMP NULL`, after `archived_at`).
- `deactivated_by` (`BIGINT UNSIGNED NULL`, after `deactivated_at`, FK -> `users(id)` `ON DELETE SET NULL` — safe here because `deactivated_by` is purely an actor metadata reference, NOT an access scope!).
- **Unique Index Fix for MySQL `NULL` Semantics:**
  Because MySQL treats `(owner_user_id, NULL, 'Manager', 'web')` as distinct duplicates across multiple rows if `store_id` is nullable, add a deterministic generated column (MySQL 5.7+/8.0) or sentinel:
  - `owner_scope_id` (`BIGINT UNSIGNED GENERATED ALWAYS AS (COALESCE(owner_user_id, 0)) STORED`)
  - `store_scope_id` (`BIGINT UNSIGNED GENERATED ALWAYS AS (COALESCE(store_id, 0)) STORED`)
  - Drop existing `(name, guard_name)` / `(tenant_id, name, guard_name)` unique index (inspect exact index name first via `SHOW INDEX FROM roles` during P0 implementation) and add **`UNIQUE INDEX roles_owner_store_name_guard_unique (owner_scope_id, store_scope_id, name, guard_name)`**.
  - Wait: SQLite `:memory:` compatibility check! Note PHPUnit uses SQLite `:memory:` in some suites (`Phase1SecurityRbacTest`, `PhaseH2RouteAuthorizationTest`) — SQLite supports `GENERATED ALWAYS AS (...) VIRTUAL` or we enforce `(owner_user_id, store_id, name, guard_name)` uniqueness in `RoleRepository`/`RoleService` as well + conditional migration logic checking `DB::getDriverName()`. Note also existing SQLite schema drift in `tests/Feature/Phase1SecurityRbacTest.php` (`buildInMemorySchema` omits `warehouses.store_id`): fix that test fixture separately without modifying unrelated production migrations. That guarantees 100% pass rate on both MySQL 8 and SQLite `:memory:`.

**Migration 2: `rbac_audit_logs` table**
- Immutable append-only audit table (`id`, `tenant_id`, `owner_user_id`, `store_id`, `actor_user_id`, `event_type`, `target_role_id` [unconstrained integer so audit persists after role deletion], `target_user_id` [unconstrained integer], `payload_json`, `created_at`).
- Logs: `role_created`, `role_updated`, `role_duplicated`, `role_activated`, `role_deactivated`, `role_archived`, `role_deleted`, `role_reassigned`, `user_role_assigned`, `user_role_changed`, `store_role_cleanup`, `owner_deletion_cleanup`.

**Migration 3: Seed Granular Report Permissions**
- Add the new least-privilege report permissions (verified non-colliding IDs after `111`, see Matrix §2):
  - `view_operational_reports`
  - `view_sales_reports`
  - `view_profit_loss_reports`
  - `view_cost_margin_reports`
  - `view_stock_valuation_reports`
  - `view_warehouse_valuation_reports`
  - `view_customer_supplier_reports`
  - `export_custom_reports`
- Keep `manage_reports` (106) as parent aggregate permission (`edit_reports` 73 preserved for backward compatibility) so existing Store Admin / legacy `manage_reports` roles do not break while `Manager` and `POS Operator` get strict least-privilege separation.

### 4.2 Why `ON DELETE RESTRICT` + Explicit Lifecycle Beats `SET NULL` / `CASCADE`
1. **Store Deletion (`StoreRepository::deleteStore()`):**
   - Wrap entire deletion in `DB::transaction()`.
   - Reject (`422`) if `UserStore::where('store_id', $storeId)->exists()`.
   - Query `Role::withoutGlobalScope('tenant')->where('store_id', $storeId)`:
     - If any role has `DB::table('model_has_roles')->where('role_id', $role->id)->exists()` -> **REJECT (`422`)**: `"Cannot delete store while users are assigned to store-specific roles. Reassign affected users first."`
     - For unassigned store-specific roles (`assigned_users === 0`): write snapshot (`role_id`, `name`, `permissions`, `owner_user_id`, `store_id`) to `rbac_audit_logs` (`event_type = 'store_role_cleanup'`), detach `role_has_permissions`, delete the unassigned store-specific role row, THEN delete `$tenant` and `$store` (`StoreRepository::deleteStore` currently forgets `$store->delete()` — fix that consistency bug while preserving `AdminAPIController::destroy` behavior!).
   - **Never** set `store_id = NULL` on store deletion.
2. **Account Owner Deletion (`AdminAPIController::destroy()`):**
   - Wrap in `DB::transaction()` and preserve all Super Admin platform protections (`assertSuperAdminCanMutateTarget`, cannot delete self or last active Super Admin).
   - **Default Behavior — Block Deletion While Entities Remain:** Reject (`422`) deletion while any stores, custom roles, staff users, or active `model_has_roles` / `user_stores` assignments remain under that Account Owner.
   - **Exceptional Audited Cleanup Path (Explicit Super Admin Confirmation Only):** When an explicit audited account-decommissioning flag is confirmed by `Role::SUPER_ADMIN`: revoke Sanctum tokens and sessions for the owner and all affected staff, snapshot all owner roles and assignments into `rbac_audit_logs` (`owner_deletion_cleanup`), detach `model_has_roles` and `role_has_permissions`, delete owner's custom roles, delete stores/tenant DBs, and THEN delete `$user`.
   - Because `roles.owner_user_id` uses `ON DELETE RESTRICT`, no bug or raw `User::delete()` can ever silently cascade-delete role history without going through the explicit lifecycle service.

---

## 5. Deterministic Role Ownership Backfill & Dry-Run Classification

Before enforcing `owner_user_id NOT NULL` on custom roles in application validation, run a **read-only dry-run artisan command** (`php artisan rbac:audit-role-ownership --dry-run`) producing a structured JSON/Markdown classification report. Production records remain UNVERIFIED and untouched pending a production-only dry-run review.

### 5.1 Deterministic Evidence-Based Classification Rules (Zero `LIMIT 1`, No Blind Owner-Global Conversion)
Never blindly convert all historical roles into owner-global (`store_id = NULL`) roles. Classify each row strictly by verified ownership, store membership, and usage evidence:
1. `SYSTEM_ROLE`: `name IN ('superadmin', 'admin')` AND `tenant_id IS NULL` -> Keep `owner_user_id = NULL`, `store_id = NULL`, `is_system = true`, `is_active = true`.
2. `STORE_SPECIFIC_VERIFIED`: Custom role (`tenant_id IS NOT NULL`) where:
   - `roles.tenant_id` resolves deterministically (`1:1`) to a verified store `S` and owner `S.user_id`, AND
   - Assigned users (`model_has_roles`) belong exclusively to store `S` (or `0` users assigned and no cross-store `user_stores` usage under `S.user_id`).
   - Target mapping: `owner_user_id = S.user_id`, **`store_id = S.id`** (branch-only isolation preserved).
3. `OWNER_GLOBAL_VERIFIED`: Custom role (`tenant_id IS NOT NULL`) where:
   - Verified single `owner_user_id = S.user_id` owns `>= 2` stores, AND verified `model_has_roles` + `user_stores` / historical audit evidence confirms shared active assignment across `>= 2` stores owned by the same `owner_user_id`.
   - Target mapping: `owner_user_id = S.user_id`, **`store_id = NULL`**.
4. `AMBIGUOUS_REQUIRES_OPERATOR_REVIEW`: `tenant_id` maps to `>1` distinct `stores.id` or `>1` distinct `stores.user_id`, or assigned users span conflicting owners/stores without clear branch vs multi-store evidence. **DO NOT GUESS.** Leave unchanged pending explicit operator review.
5. `ORPHANED_REQUIRES_OPERATOR_REVIEW`: `tenant_id` has `0` matching rows in `stores`, OR `stores.user_id` is missing/deleted in `users`, OR custom role has `tenant_id IS NULL`. **DO NOT GUESS.** Leave unchanged pending explicit operator review.

### 5.2 Legacy User & Assignment Reconciliation Policy (Read-Only Default)
- **Never auto-assign a guessed default role** to existing roleless users (`67` users in local `digital_inventory_pos`).
- Classify existing data via read-only command (`rbac:reconcile-dry-run`):
  - `ROLELESS_USERS`: active/inactive staff vs orphaned test rows; remain blocked on `PendingRoleAssignmentPage` until an Admin explicitly assigns an active role.
  - `ORPHANED_MHR` / `ORPHANED_MHP`: rows in `model_has_roles` / `model_has_permissions` whose `model_id` no longer exists in `users` (`816` / `32` in local DB) -> safe operator-approved orphan purge command (logged to `rbac_audit_logs`).
  - `DIRECT_MHP_STAFF`: users holding direct `model_has_permissions` (`8` in local DB) -> report for review; revoke direct staff permissions once verified roles cover intended access.
  - `CROSS_TENANT_MHR`: assignments where `users.tenant_id != roles.tenant_id` (`4` in local DB) -> classify whether multi-store same owner (valid once `owner_user_id` is set!) vs true cross-owner leak (must detach).

---

## 6. Permanent Permission Payload & Creator Ceiling Architecture

### 6.1 Normalized Flat Payload (`RoleForm.js`, `RoleRepository.php`, `UserAuthorizationService.php`)
- **Frontend (`RoleForm.js`):**
  - Replace nested `[{ id: parentId, child_permission: selectedChildIds }]` submission with flat integer array: `permissions: selectedPermissionIds` (deduplicated sorted array of integer IDs `1..N`).
  - Render **5 explicit columns** in the permission matrix: `Full Manage`, `View`, `Create`, `Update`, `Delete` (plus `Select All` row/global controls).
  - Unchecking/checking `View` or `Create` NEVER silently adds `manage_*`. If a child permission requires `view_*` in UI convenience, that's visual/client convenience only (server never coerces `manage_*`). `Full Manage` must be explicitly checked if desired.
  - Checking `Full Manage` displays clear helper tooltip: *"Grants full control including delete and sensitive actions."*
- **Backend Request (`CreateRoleRequest.php`, `UpdateRoleRequest.php`):**
  - `permissions` validation rule: `required|array|min:1`, `'permissions.*' => ['required', 'integer', 'distinct', 'exists:permissions,id']`.
  - Reject any non-scalar/nested array item in `permissions.*` with HTTP `422`.
  - Reject reserved role names (`superadmin`, `admin`, case-insensitive/whitespace-normalized).
- **Backend Repository & Service (`RoleRepository.php`, `UserAuthorizationService.php`):**
  - `assertCanManageRolePermissions(User $actor, array $permissionIds)`:
    1. Reject empty or non-integer values (`throw AuthorizationException` / `422`).
    2. Load `$requested = Permission::whereIn('id', $permissionIds)->get(['id', 'name'])`; verify `count === count(array_unique($permissionIds))`.
    3. If `$actor->hasRole(Role::SUPER_ADMIN)` -> allow.
    4. If `$actor->hasRole(Role::ADMIN)` -> allow all store-assignable permissions (after denying any future platform-only permission and keeping plan restrictions checked dynamically at runtime by `PlanFeatureService`).
    5. Otherwise (delegated Store Admin creating/editing a role): load `$actorPermNames = $actor->getAllPermissions()->pluck('name')->all()`; verify EVERY requested permission exists in `$actorPermNames`! If ANY permission exceeds actor's own effective permissions -> **HTTP `403` (`"Cannot assign permissions outside your own authority."`)**.
  - Sync via `syncPermissions($requestedPermissions)` ONLY (never `givePermissionTo` with nested structures).
  - Always call `app(PermissionRegistrar::class)->forgetCachedPermissions()` and revoke tokens of users assigned to an edited/deactivated role inside `DB::afterCommit()`.

---

## 7. Role-First User Provisioning & Role Lifecycle

### 7.1 Role-First User Creation Workflow (`CreateUser.js`, `UserForm.js`, `CreateUserRequest.php`, `UserAPIController`, `UserRepository`)
1. **Frontend Gate (`CreateUser.js` / `UserForm.js`):**
   - Calls `GET /api/roles/assignable?store_id=<activeStoreId>`.
   - If response returns `0` assignable active roles:
     - **Disable/hide user creation form submission** and display prominent **"Create Role First"** card explaining: *"No active roles exist for this store yet. Create an active role and configure its permissions before creating staff users."*
     - Provide direct CTA button navigating to `/user/roles/create` (if actor has `create_roles|manage_roles` & `roles_permission`) or telling staff to contact Account Owner.
   - If active roles exist: `role_id` is **required** (cannot be blank/empty/placeholder). Show role summary badge (`Store-Specific` vs `All Owned Stores`, status `Active`).
2. **Backend Authoritative Validation (`CreateUserRequest.php`, `UpdateUserRequest.php`, `UserAuthorizationService.php`, `UserRepository.php`):**
   - `role_id` is **`required|integer|exists:roles,id`** on `CreateUserRequest` (`UserAPIController::store`).
   - On `UpdateUserRequest` (`UserAPIController::update`): `role_id` is `required` when editing a staff user who currently has no valid active role, and `sometimes|required|integer|exists:roles,id` for normal staff edits so an omitted `role_id` can never strip a role or validate an invalid null.
   - Inside `UserAuthorizationService::assertRoleAssignableByActor(User $actor, int $roleId, array $targetStoreIds)`:
     1. Reject `Role::SUPER_ADMIN` unless `$actor->hasRole(Role::SUPER_ADMIN)`.
     2. Reject `Role::ADMIN` via staff endpoint (`UserAPIController` only provisions staff; `AdminRepository` handles `ADMIN` account owners).
     3. Verify `role->is_active === true` AND `role->archived_at === null`.
     4. Verify `role->owner_user_id === $resolvedOwnerId` (for custom roles) OR `role->is_system_preset === true` (when `roles_permission` feature is off on plan).
     5. Verify store compatibility: if `role->store_id !== null`, ALL `$targetStoreIds` assigned to the user MUST equal `[(int) $role->store_id]`! (A user assigned to Store A + Store B cannot receive a role locked exclusively to Store A.)
     6. Verify **creator role ceiling**: `$actor` must hold every permission granted by `$role` (unless `$actor` is `SUPER_ADMIN` or `ADMIN`). Prevents a low-privilege `create_users` clerk from creating a user with a higher-privilege `Store Admin` role!
   - Execute `User::create`, `UserStore` attachment, and `syncRoles([$role->id])` inside **`DB::transaction()`**. Clear direct `model_has_permissions` (`syncPermissions([])`) so no residual direct permission bypass exists.
3. **Store Restore Workflow (`StoreRestoreService.php`):**
   - Remove silent skip on missing roles; if restored user lacks a resolvable active role in target owner/store scope, either map deterministically from backup's recreated active role within the same transaction or mark the restored staff user with `status = 0` (disabled) + `restore_warnings` requiring explicit admin role assignment before login. Never create active roleless staff silently.

### 7.2 Complete Role Lifecycle Operations
- **Create (`POST /api/roles`):** Requires `create_roles|manage_roles` + `plan_feature:roles_permission`. Sets `owner_user_id`, optional `store_id`, `is_active = true`, `template_key`, `is_customized`, syncs flat validated permissions, logs `role_created`.
- **Edit (`PUT/PATCH /api/roles/{role}`):** Requires `edit_roles|manage_roles` + `plan_feature:roles_permission`. Rejects `is_system` roles (`superadmin`, `admin`, system presets). Validates creator ceiling + store scope change (cannot lock `store_id` to Store B if assigned users belong to Store A). On permission diff, clears Spatie cache + revokes tokens of currently assigned users so privilege revocations take effect immediately! Logs `role_updated`.
- **Duplicate (`POST /api/roles/{role}/duplicate`):** Clones permissions (filtered by creator ceiling), sets `is_active = true`, `archived_at = null`, unique copy name, `template_key` preserved, `is_customized = true`.
- **Activate / Deactivate (`PATCH /api/roles/{role}/status`):**
  - Rejects `is_system` roles (`403`/`422`).
  - **Deactivate (`is_active = false`):** Sets `deactivated_at = now()`, `deactivated_by = $actor->id`, clears Spatie cache, calls `revokeUserSessionsAndTokens()` for EVERY user assigned to that role, logs `role_deactivated`. Affected users with no other valid active role are immediately locked out with `403 ROLE_ASSIGNMENT_PENDING` and routed to `PendingRoleAssignmentPage`.
  - **Activate (`is_active = true`):** Clears `deactivated_at`, `deactivated_by`, clears Spatie cache, logs `role_activated`.
- **Delete (`DELETE /api/roles/{role}`):**
  - Rejects `is_system` roles.
  - Checks `model_has_roles` count > 0 -> **blocks hard deletion (`422 ROLE_IN_USE`)** and instructs actor to reassign users or archive/deactivate.
  - If 0 users assigned -> snapshots to `rbac_audit_logs` (`role_deleted`), detaches permissions, deletes row, clears cache.
- **Reassign & Archive (`POST /api/roles/{role}/reassign`):** Atomic transaction moving assigned users to a validated active target role (`same owner_user_id`, compatible `store_id`), revoking tokens of reassigned users, optionally archiving/deactivating old role, logging `role_reassigned`.

---

## 8. Professional Role Template System Design

### 8.1 Recommended Architecture: Option C (Hybrid Code-Defined Catalog + DB Versioning/Audit Metadata)
- **Built-in Template Definitions (`App\Services\Rbac\RoleTemplateCatalog`):** Static, version-controlled PHP catalog defining the 3 built-in templates (`store_admin`, `manager`, `pos_operator`) + `blank_custom` option using **canonical permission names** (`view_products`, etc.) — **never hardcoded raw DB IDs** — resolved dynamically against `permissions` (`guard_name = 'web'`) at runtime (failing loudly if any canonical permission is missing).
- **Database Persistence (`roles.template_key`, `roles.is_customized`, `roles.is_active`):** Records which template seeded a role and whether the administrator customized permissions afterwards, without tying runtime authorization to template drift.
- **Why Hybrid Beats Pure Static or Pure DB:**
  1. **Security:** Cannot be tampered with via DB injection or mis-seeded tenant rows; creator ceiling & `PlanFeatureService` still bound everything.
  2. **Maintainability & Versioning:** Template definitions live alongside route/permission changes in Git + PHPUnit tests assert exact counts/permissions.
  3. **Zero Side Effects on Existing Roles:** Updating a template preset in code never alters already-saved custom tenant roles.

### 8.2 UX Specification (`RoleForm.js`)
- Above the permission matrix, render **Choose a Role Template** with **4 cards** in StockMate's orange (`#F97316` / `#FFF7ED` / `#FED7AA`) SaaS theme:
  1. **Store Admin** — *Full store operations & delegated administration* (shows `[SENSITIVE]` warning + explicit confirmation checkbox before save; defaults to 103/109 store permissions excluding 6 comms/API gateway permissions, OR 111/117 with 8 granular report perms post-P0).
  2. **Manager** — *Least-privilege daily store supervisor* (48 existing granular `view/create/edit` permissions with `expenses` limited to `view_expenses` + `create_expenses` only + 2 operational/sales report perms post-P0 = 50 total; `edit_expenses` opt-in requires Account Owner authorization; 0 `manage_*`, 0 `delete_*`, 0 P&L/cost/valuation).
  3. **POS Operator** — *Frontline checkout & register cashier* (8 granular permissions; 0 `manage_*`, 0 `delete_*`, 0 cost/price-override/financial reports).
  4. **Blank Custom Role** — *Start from zero permissions (`0 selected`)*.
- **Interactive Behavior:**
  - Selecting a template immediately populates the matrix checkboxes and displays a **Template Capability Summary** (`Includes` vs `Restricted` bullets) + selected count badge (`X selected`). Never auto-saves!
  - Checking or unchecking any checkbox after picking a built-in template sets `is_customized = true` and shows a subtle **`Custom Configuration`** badge next to the template indicator.
  - Permission matrix organizes all 26+ modules into **collapsible functional categories** (e.g., *POS & Sales*, *Catalog & Inventory*, *Purchasing & Suppliers*, *Adjustments & Transfers*, *Expenses & Finance*, *Reports & Analytics*, *Users & Roles*, *Store Settings & Messaging*) with 5 explicit columns: `Full Manage`, `View`, `Create`, `Update`, `Delete`.
  - Filtering by **Creator Ceiling & Plan Features**: permissions the actor lacks or plan disables are visually marked/locked so the UI mirrors authoritative backend validation.

---

## 9. Phased Implementation Plan & Dependencies

> **Critical Ordering Rule:** P0 security & route granularization MUST complete and pass tests BEFORE P2 activates the `Manager` and `POS Operator` templates, because `brands`, `product_categories`, `variations`, `quotations`, `expenses`, `expense_categories`, `customers`, `dashboard`, and `pos_screen` currently lack split route middleware in `routes/api.php`.

### Phase 0 (P0) — Critical Authorization, Payload & Route Hardening
1. **Normalized Flat Permission Pipeline & Creator Ceiling:**
   - Fix `RoleForm.js`, `CreateRoleRequest.php`, `UpdateRoleRequest.php`, `RoleRepository.php`, `UserAuthorizationService::assertCanManageRolePermissions()`.
2. **Route & Controller Granularization + Report/POS Separation:**
   - `routes/api.php`: remove `manage_pos_screen` & `manage_dashboard` from line `557` reports/valuation/custom-reports/import-jobs group; remove `manage_pos_screen` from `PUT /sales`, `DELETE /sales/{id}/payment`, `GET /register-report`; remove `manage_reports` from `GET /users`; split `brands`, `product-categories`, `variations`, `quotations`, `expenses`, `expense-categories`, `customers` (`store/update/destroy`) into `view_* | create_* | edit_* | delete_*`; allow `view_dashboard` on dashboard widgets (`DashboardAPIController` continues hiding profit metrics via `canViewProfitMetrics()`); allow `view_pos_screen` on POS terminal actions (`holds`, `register-entry`, `register-close`, `get-register-details`, `today-sales-overall-report` non-cost summary).
   - `ManageStockAPIController::stockValuation()`: enforce `Product::canViewProductCost($user)` (`403` otherwise).
   - `ReportAPIController`: enforce cost redaction on `stockAlerts()` & `getSellingProductReport()`, route P&L/exports through granular report permissions once seeded, gate `StoreBackupController` routes behind `role_or_permission:admin|manage_setting`.
3. **Database Schema & Dry-Run Ownership Audit:**
   - Run `migrations` adding `owner_user_id` (`ON DELETE RESTRICT`), `store_id` (`ON DELETE RESTRICT`), `is_active`, `is_system`, `is_system_preset`, `template_key`, `is_customized`, `archived_at`, `deactivated_at`, `deactivated_by`, unique scope columns, `rbac_audit_logs`, and the 8 granular report permissions.
   - Run read-only `rbac:audit-role-ownership --dry-run` before any backfill write.

### Phase 1 (P1) — Multi-Store Resolution, Role Lifecycle & Role-First User Provisioning
1. Implement `App\Services\Rbac\RoleResolutionService` and remove `'tenant'` global scope blind filtering for custom roles (`app/Models/Role.php`), fixing `/api/login`, `/api/config` (`UserAPIController::config`), `User::prepareAttributes()`, and `POST /api/change-store/{store}`.
2. Add `EnsureActiveRole` middleware on tenant API workspace routes (`403 ROLE_ASSIGNMENT_PENDING` when active role cannot be resolved) and `authAction.js` / `ProtectedRoute.js` refresh persistence.
3. Implement `GET /api/roles/assignable` separating assignable role lookup from `plan_feature:roles_permission` custom role CRUD; seed `system_preset_manager` and `system_preset_pos_operator`.
4. Implement full role lifecycle endpoints (`PATCH /roles/{role}/status`, `POST /roles/{role}/duplicate`, `POST /roles/{role}/reassign`, safe `DELETE /roles/{role}`) with immediate `revokeUserSessionsAndTokens()` + cache flush.
5. Implement `StoreRepository::deleteStore()` and `AdminAPIController::destroy()` `ON DELETE RESTRICT`-compliant cleanup + audit logging.
6. Enforce role-first provisioning across `CreateUserRequest`, `UpdateUserRequest`, `UserRepository`, `StoreRestoreService`, and frontend `CreateUser.js` / `UserForm.js` ("Create Role First" gate).

### Phase 2 (P2) — Professional Role Template System & Matrix UX
1. Implement `App\Services\Rbac\RoleTemplateCatalog` (`store_admin`, `manager`, `pos_operator`) and `GET /api/role-templates`.
2. Update `RoleForm.js`, `CreateRole.js`, `EditRole.js`, `Role.js` with the 4 template cards, `Custom Configuration` badge, collapsible functional categories, 5-column matrix (`Full Manage`, `View`, `Create`, `Update`, `Delete`), `[SENSITIVE]` confirmation dialog, and role status/reassignment modals.
3. Update `asideConfig.js` and frontend route guards to match granular `view_*` / `view_operational_reports` / `view_sales_reports` / `view_profit_loss_reports` checks instead of `manage_*`.

### Phase 3 (P3) — Operator-Approved Legacy Reconciliation & Hardening
1. Execute operator-approved ownership backfill for verified `1:1` rows (`rbac:backfill-role-ownership`) and isolate any remaining ambiguous rows.
2. Execute operator-approved orphan cleanup (`orphaned model_has_roles`, `orphaned model_has_permissions`, staff direct `model_has_permissions` removal) with `rbac_audit_logs` records.
3. Expose Roleless Legacy User queue in Admin UI (`User.js` filter: `Role Missing / Inactive`) for explicit admin role assignment.

---

## 10. Key Risks, Backward Compatibility & Rollback Strategy

- **Backward Compatibility:** Keeping existing `manage_*` permission names (109 baseline IDs unchanged) guarantees existing custom roles with `manage_products` or `manage_reports` continue working while new templates use strictly least-privilege granular IDs. Adding `view_*` alongside `manage_*` in `routes/api.php` avoids breaking legacy roles.
- **POS & Dashboard Refresh Continuity:** Separating `canViewProfitMetrics()` in `DashboardAPIController` from `view_dashboard` keeps Manager dashboards working without leaking profit/cost, and fixing `UserAPIController::config()` stops refresh loops for Store Admins.
- **Rollback Strategy:**
  - Feature flag `config('rbac.enforce_strict_role_first')` and `config('rbac.use_owner_scoped_roles')` allow staged rollout after migration/backfill.
  - Because schema migrations are purely additive (`roles` new columns + `rbac_audit_logs` + new report permission rows) and `tenant_id` is preserved during transition, application rollback (`git revert` / release pointer switch) requires zero destructive down-migrations.
  - Database-level FK `ON DELETE RESTRICT` remains safe even if rolled back, while operator-only backfill runs only after verified dry-run output snapshot.
