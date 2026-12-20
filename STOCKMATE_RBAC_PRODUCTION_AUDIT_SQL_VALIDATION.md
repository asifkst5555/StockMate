# STOCKMATE — PRODUCTION RBAC AUDIT SQL VALIDATION

**Project:** `/Users/macminim4/Projects/StockMate_Final`  
**Branch:** `fix/profit-calculation-and-user-role`  
**Baseline HEAD:** `69d79b7d579c14450138bf62db176d45f99558bf`  
**Review Scope:** Strict Read-Only Validation of [STOCKMATE_RBAC_PRODUCTION_READ_ONLY_AUDIT.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_PRODUCTION_READ_ONLY_AUDIT.md), [STOCKMATE_RBAC_PRODUCTION_MIGRATION_COMPATIBILITY.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_PRODUCTION_MIGRATION_COMPATIBILITY.md), and [STOCKMATE_RBAC_PRODUCTION_DEPLOYMENT_GATE.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_PRODUCTION_DEPLOYMENT_GATE.md)

---

## 1. Executive Review Summary

All diagnostic queries from the prior reports were audited line-by-line against repository migrations, `config/permission.php`, [User.php](file:///Users/macminim4/Projects/StockMate_Final/app/Models/User.php), [Store.php](file:///Users/macminim4/Projects/StockMate_Final/app/Models/Store.php), [RoleResolutionService.php](file:///Users/macminim4/Projects/StockMate_Final/app/Services/Rbac/RoleResolutionService.php), [EnsureActiveRole.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Middleware/EnsureActiveRole.php), and the three P0 migrations (`2026_12_20_000001`, `000002`, `000003`).

**Eight SQL correctness gaps** were identified in the initial draft queries and corrected in [STOCKMATE_RBAC_PRODUCTION_AUDIT_CORRECTED_QUERIES.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_PRODUCTION_AUDIT_CORRECTED_QUERIES.md):

| Area | Critical Defect Found in Prior SQL | Impact if Executed Uncorrected | Resolution |
|---|---|---|---|
| **Area 1** | Counted raw `model_has_roles` without joining `roles` or filtering `guard_name = 'web'`. | Orphaned `model_has_roles` rows (missing `roles.id`) or non-`web` guard links falsely hid roleless users. | Separated valid `web`-guard role links from orphaned/non-`web` links. |
| **Area 2** | Counted raw `model_has_roles` / `model_has_permissions` pivots without joining `users`, `roles`, or `permissions`. | Mixed orphaned pivot noise with real users; omitted active-role vs direct-permission-only vs multi-role split and `ADMIN` empty-role fallback nuance. | Added user/role/permission-joined classification across 5 mutually exclusive user buckets. |
| **Area 3** | Approximated compatibility via `LEFT JOIN stores` without separating `superadmin`/`admin` or P0 precedence tiers (`store_specific` > `owner_global` > `legacy_tenant` > `system_preset`). | Misclassified system roles (`superadmin`, `admin`) and multi-store `roles.tenant_id` collisions; queried post-`000001` assumptions before migration. | Built pre-`000001` exact classification matching `RoleResolutionService` Branches 1–3 plus post-`000001` tier query. |
| **Area 4** | Assumed `model_type = 'App\\Models\\User'` without verifying live polymorphic values; omitted `role_has_permissions`, `user_stores`, and `tenants` orphans. | Would miss alternative `model_type` strings or `NO_BACKSLASH_ESCAPES` mode issues and miss FK/pivot blockers. | Added `DISTINCT model_type` preflight + full pivot & FK orphan queries. |
| **Area 5** | Query `5B` joined `roles` directly to `stores` before `GROUP BY`, multiplying rows when `tenant_id` mapped to `>1` store. | A single custom role in a 2-store tenant produced `dup_count = 2` (false duplicate alert!). | Separated duplicate-role detection (zero store join) from aggregated tenant ambiguity (`stores_by_tenant`). |
| **Area 6** | Query selected ungrouped `u.tenant_id` inside `HAVING` (`ONLY_FULL_GROUP_BY` error in MySQL 5.7.5+/8.0) and missed non-owner multi-store staff (`user_stores > 1`). | Query would fail on strict MySQL servers and miss multi-store staff lockouts. | Replaced with `ONLY_FULL_GROUP_BY`-safe derived tables covering both owners (`6A`) and multi-store staff (`6B`). |
| **Area 7** | Did not test `000001` `store_scope_id` half-applied state (`hasColumn` skips unique index) or highlight `000003`'s `->value('id')` single-`admin` update limit. | Multiple `admin` rows would leave extra `admin` roles without the 8 new granular report permissions. | Added exact schema/multiplicity/version/idempotency audit queries and verified all 3 migrations' source code. |
| **Area 8** | Approximated lockout risk with simplified `r.tenant_id = u.tenant_id`, ignoring missing `stores` rows (`$activeStore = null`), `user_stores` `NO_STORE_MEMBERSHIP`, `null`-`tenant_id` owner transition across `000001`, and zero-permission single-role suppression. | Under-counted `STORE_ROLE_MISMATCH` and `NO_STORE_MEMBERSHIP` lockouts and missed `empty`-role/suppressed-role lockouts. | Replaced with branch-exact `RoleResolutionService` + `EnsureActiveRole` simulation queries distinguishing pre-`000001` vs post-`000001`. |

---

## 2. Schema & Model Verification Evidence (From Repository Files)

Every table and column referenced in the corrected SQL suite was verified against repository migrations and [config/permission.php](file:///Users/macminim4/Projects/StockMate_Final/config/permission.php):

- **`users` (`2014_10_12_000000`, `2022_03_05_064104`, `2022_05_10_104622`, `2025_01_09_073625`, `2026_11_23_133500`):**
  - Verified columns used: `id` (`BIGINT UNSIGNED`), `status` (`TINYINT(1)`), `tenant_id` (`VARCHAR(255)` nullable), `email_verified_at`. No `deleted_at` (no `SoftDeletes` on `User`).
- **`stores` (`2025_04_09_062858`):**
  - Verified columns used: `id` (`BIGINT UNSIGNED`), `name`, `tenant_id` (`VARCHAR(255)` nullable), `user_id` (`BIGINT UNSIGNED`), `status` (`TINYINT(1)`). No `deleted_at`.
- **`user_stores` (`2025_04_16_051055`):**
  - Verified columns used: `id`, `user_id` (`BIGINT UNSIGNED`), `store_id` (`BIGINT UNSIGNED`).
- **`roles` (`2022_02_21_073634`, `2022_03_01_045721`, `2025_02_28_101103`):**
  - Verified pre-`000001` columns: `id` (`BIGINT UNSIGNED`), `name`, `tenant_id` (`VARCHAR(255)` nullable), `display_name`, `guard_name`.
  - Verified post-`000001` added columns: `owner_user_id`, `store_id`, `store_scope_id` (MySQL `VIRTUAL`), `is_active`, `is_system`, `is_system_preset`, `template_key`, `is_customized`, `archived_at`, `deactivated_at`, `deactivated_by`.
- **`permissions` (`2022_02_21_073634`, `2022_03_01_045721`):**
  - Verified columns used: `id` (`BIGINT UNSIGNED`), `name`, `display_name`, `guard_name`.
- **Spatie Pivots (`2022_02_21_073634`, `config/permission.php` -> `teams = false`):**
  - `model_has_roles`: `role_id`, `model_type`, `model_id`
  - `model_has_permissions`: `permission_id`, `model_type`, `model_id`
  - `role_has_permissions`: `permission_id`, `role_id`
- **Polymorphic `model_type` & `guard_name`:**
  - `App\Models\User` does not configure custom `Relation::morphMap` (`AppServiceProvider` verified clean), so standard rows use `'App\Models\User'` (`guard_name = 'web'`), subject to Area 0 preflight verification.

---

## 3. Detailed Review by Audit Area (1–8)

### Area 1 — Legacy Roleless Users & Store/Owner Relationships
- **Code Rule:** `RoleResolutionService::resolveEffectiveRole()` loads `$user->roles()->withoutGlobalScope('tenant')->get()`, which in Spatie runs `INNER JOIN model_has_roles` on `roles.id = model_has_roles.role_id` where `model_type = 'App\Models\User'` (filtered by `'web'` guard unless `SUPER_ADMIN` / `ADMIN` fallback). Orphaned `model_has_roles` rows (`roles.id IS NULL`) yield **zero** Eloquent `Role` models!
- **Validation Fix:** Count `valid_web_roles` (`r.id IS NOT NULL AND r.guard_name = 'web'`) separately from `orphaned_role_links` (`r.id IS NULL`) and `non_web_roles` (`r.id IS NOT NULL AND r.guard_name <> 'web'`). A user with `valid_web_roles = 0` and `orphaned_role_links > 0` IS roleless at runtime and MUST be reported as locked out.

### Area 2 — `model_has_roles` & `model_has_permissions` Assignments
- **Code Rule:** `User::hasPermissionTo()` and `User::getAllPermissions()` delegate exclusively to `RoleResolutionService::resolveEffectiveRole()`. Direct `model_has_permissions` rows are **ignored** for all staff roles; only `Role::SUPER_ADMIN` (if `roles.permissions` empty) and `Role::ADMIN` (legacy unit-test fallback if `admin.permissions` empty, `RoleResolutionService.php:326`) read `$user->permissions()`.
- **Validation Fix:** Partition existing `users` into 5 exact buckets (valid single role, valid multiple roles, valid role + direct perms, direct-perm-only with zero valid roles, neither) and count orphan pivot rows separately.

### Area 3 — Role Compatibility Rules & Resolution Priority
- **Code Rule (`RoleResolutionService.php:200-245`, `355-430`):**
  - Branch 1: `name = 'superadmin'` (`resolveEffectiveRole` bypasses store scoping).
  - Branch 2: `name = 'admin'` (requires `activeStore === null || userBelongsToStore($user, $activeStore)`).
  - Branch 3 (`isRoleCompatibleWithStore`):
    - **Priority 1 (`store_specific`):** post-`000001` where `owner_user_id = activeStore.user_id AND store_id = activeStore.id AND userBelongsToStore`.
    - **Priority 2 (`owner_global`):** post-`000001` where `owner_user_id = activeStore.user_id AND store_id IS NULL AND userBelongsToStore`.
    - **Priority 3 (`legacy_tenant`):** un-backfilled custom role (`owner_user_id IS NULL`) where `activeStore !== null` AND `role.tenant_id = activeStore.tenant_id` (or special pre-`000001` fallback when `role.tenant_id` empty AND `activeStore.user_id = user.id`).
    - **Priority 4 (`system_preset`):** post-`000001` where `is_system_preset = 1` AND `(activeStore === null || userBelongsToStore)`.
- **Limitation of Pre-Migration Production SQL:** Before `000001` runs, `owner_user_id`, `store_id`, `is_active`, `archived_at`, and `is_system_preset` do **not** exist in production `roles`. Corrected Queries provide `3A` (safe pre-`000001` compatibility projection) and `3B` (post-`000001` priority distribution query).

### Area 4 — Orphan Detection & Polymorphic Safety
- **Validation Fix:** Always execute `0A` (`SELECT model_type, COUNT(*) FROM model_has_roles GROUP BY model_type` and same for `model_has_permissions`) FIRST to verify exact `model_type` literal and confirm MySQL `NO_BACKSLASH_ESCAPES` behavior. Audit all 8 orphan/broken-FK paths (`model_has_roles` -> `users`/`roles`, `model_has_permissions` -> `users`/`permissions`, `role_has_permissions` -> `roles`/`permissions`, `user_stores` -> `users`/`stores`, `stores` -> `users`, `users`/`roles`/`stores` -> `tenants`).

### Area 5 — Row Multiplication Fix & Duplicate vs Ambiguous Ownership
- **Validation Fix:**
  - `5A` queries `roles` **without** joining `stores` to detect true duplicate `(COALESCE(tenant_id, ''), name, guard_name)` rows, and uses a pre-aggregated derived subquery (`GROUP BY tenant_id`) to detect future `(inferred_owner_id, store_scope_id, name, guard_name)` collisions before `roles_owner_store_scope_name_guard_unique` is populated in P3.
  - `5B` aggregates `stores` by `tenant_id` **first** (`COUNT(DISTINCT id)`, `COUNT(DISTINCT user_id)`), then left-joins to `roles`, eliminating all store-join row multiplication.
  - `5C` detects cross-tenant `model_has_roles` assignments strictly on non-system roles (`name NOT IN ('superadmin', 'admin')`).

### Area 6 — Multi-Store Owner Access & Non-Owner Multi-Store Staff
- **Validation Fix:**
  - Fixed `ONLY_FULL_GROUP_BY` error by wrapping store/user lookups in grouped subqueries (`stores_per_owner` joined to `users` and `model_has_roles`).
  - Added exact check for **owner active-tenant spoofing/mismatch** (`owner.tenant_id` pointing to a store owned by a *different* `user_id` without `user_stores`) and **multi-store owners lacking `Role::ADMIN`**.
  - Added `6B` covering **multi-store staff** (`user_stores` count `> 1`) who only hold a single-store `legacy_tenant` role and would hit `STORE_ROLE_MISMATCH` upon `POST /api/change-store/{store}`.

### Area 7 — Static Source Audit of All 3 P0 Migrations
Validated directly against the PHP source of:
1. [2026_12_20_000001_add_rbac_ownership_and_lifecycle_to_roles_table.php](file:///Users/macminim4/Projects/StockMate_Final/database/migrations/2026_12_20_000001_add_rbac_ownership_and_lifecycle_to_roles_table.php)
2. [2026_12_20_000002_create_rbac_audit_logs_table.php](file:///Users/macminim4/Projects/StockMate_Final/database/migrations/2026_12_20_000002_create_rbac_audit_logs_table.php)
3. [2026_12_20_000003_seed_granular_report_permissions.php](file:///Users/macminim4/Projects/StockMate_Final/database/migrations/2026_12_20_000003_seed_granular_report_permissions.php)

Key findings documented in the compatibility checks (`7A–7D`):
- **`000003::up()` `->value('id')` Multiplicity Limitation:** `DB::table('roles')->where('name', 'admin')->where('guard_name', $guard)->value('id')` updates only the **first** `'admin'` role row if multiple per-tenant `'admin'` rows exist in production.
- **`000003` Guard Assumption:** Uses `config('auth.defaults.guard', 'web')` and inserts `'display_name'`; production must verify `'web'` guard + `permissions.display_name` column presence.
- **`000001` Generated Column & Index Idempotency:** Virtual column `store_scope_id` (`COALESCE(store_id, 0)`) + unique index `roles_owner_store_scope_name_guard_unique` requires MySQL `>= 5.7.6` or MariaDB `>= 10.2`, InnoDB `DYNAMIC`/`COMPRESSED` (`ROW_FORMAT`) for `utf8mb4` `varchar(255)` index key length (`2056` bytes > `767`), and assumes `ADD COLUMN` + `ADD UNIQUE INDEX` do not fail midway (re-running `up()` checks `! Schema::hasColumn('roles', 'store_scope_id')` only).
- **`000002` JSON Type:** `rbac_audit_logs.payload_json` requires MySQL `>= 5.7.8` (or MariaDB `>= 10.2.7`).

### Area 8 — Lockout-Risk Diagnostic Matching `RoleResolutionService` & `EnsureActiveRole`
- **Validation Fix:** Replaced naive `r.tenant_id = u.tenant_id` equality with full branch-accurate simulation (`8A` exact active-user state breakdown):
  1. Computes `resolved_active_store` deterministically per user (`stores.tenant_id = u.tenant_id`, else for `ADMIN` owners `MIN(s.id)` where `s.user_id = u.id`), explicitly flagging ambiguous multi-store-per-tenant cases (`stores_matching_user_tenant > 1`) where `Store::first()` is order-dependent!
  2. Evaluates `userBelongsToStore(user, active_store)` faithfully: `(active_store.user_id = u.id) OR (has_user_stores > 0 AND user_store_match = 1) OR (has_user_stores = 0 AND u.tenant_id = active_store.tenant_id)`.
  3. Distinguishes every exact `EnsureActiveRole` / `RoleResolutionService` outcome for active (`status = 1`) users:
     - `ALLOW_SUPERADMIN`
     - `ALLOW_ADMIN` vs `LOCKOUT_ADMIN_STORE_MISMATCH`
     - `LOCKOUT_NO_ROLE_ASSIGNED`
     - `LOCKOUT_NO_STORE_MEMBERSHIP`
     - `LOCKOUT_ROLE_INACTIVE` *(post-`000001` only)*
     - `LOCKOUT_STAFF_STORE_ROLE_MISMATCH` (including `roles.tenant_id` mismatch AND `active_store IS NULL` missing store row!)
     - `DEGRADED_ALLOW_ZERO_EFFECTIVE_PERMS` (passes `EnsureActiveRole` with `has_role = true`, but selected single lowest-ID compatible role has `0` permissions in `role_has_permissions`, causing UI `No Active Permissions Assigned` / `403` across modules!)
     - `WARNING_PRE_TO_POST_000001_NULL_TENANT_OWNER_ROLE` (owner holding a `tenant_id IS NULL` custom role that passes pre-`000001` line 231, then locks out immediately when `000001` adds `owner_user_id` unless resolved!)
