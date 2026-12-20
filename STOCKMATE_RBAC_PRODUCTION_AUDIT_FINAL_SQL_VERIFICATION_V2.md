# STOCKMATE — FINAL RBAC SQL VERIFICATION V2

**Project:** `/Users/macminim4/Projects/StockMate_Final`  
**Branch:** `fix/profit-calculation-and-user-role`  
**Baseline HEAD:** `69d79b7d579c14450138bf62db176d45f99558bf`  
**SQL Target Audited:** [STOCKMATE_RBAC_PRODUCTION_AUDIT_FINAL_QUERIES_V2.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_PRODUCTION_AUDIT_FINAL_QUERIES_V2.md)

---

## 1. Line-by-Line Verification Against Source Implementation

### 1.1 `RoleResolutionService.php` & `EnsureActiveRole.php` Alignment

| Implementation Rule | Source Location | V2 Query Verification |
|---|---|---|
| Super Admin middleware bypass | [EnsureActiveRole.php:27](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Middleware/EnsureActiveRole.php#L27) (`$user->hasRole(Role::SUPER_ADMIN)`) vs [RoleResolutionService.php:288](file:///Users/macminim4/Projects/StockMate_Final/app/Services/Rbac/RoleResolutionService.php#L288) (`isRoleActive`) | Verified: `8A-Pre` grants `ALLOW_SUPERADMIN`; `8A-Post` separates active `superadmin` (`ALLOW_SUPERADMIN`) from inactive/archived `superadmin` (`WARNING_INACTIVE_SUPERADMIN_MIDDLEWARE_ALLOW_CONFIG_BLOCK`). |
| `resolveActiveStore()` tenant lookup + `ADMIN`-only owner fallback | [RoleResolutionService.php:60-83](file:///Users/macminim4/Projects/StockMate_Final/app/Services/Rbac/RoleResolutionService.php#L60-L83) (`$isAdmin` -> `orderBy('id')->first()`) & [line 284](file:///Users/macminim4/Projects/StockMate_Final/app/Services/Rbac/RoleResolutionService.php#L284) (`$assignedRoles->firstWhere('name', Role::ADMIN)`) | Verified: V2 uses the **exact same** `active_store_id` resolution in BOTH outer simulation and inner `comp` tables (`3B`, `8A-Pre`, `8A-Post`): non-empty `u.tenant_id` matching `1` store -> `single_store_id`; `>1` stores -> quarantined to `ESTIMATE_AMBIGUOUS_ACTIVE_STORE`; `0`/empty `u.tenant_id` -> `MIN(id)` owned store **only** when `any_admin_cnt = 1`, else `NULL`. Confirmed non-admins do **not** get an invented owner fallback in `resolveActiveStore()`. |
| `userBelongsToStore()` | [RoleResolutionService.php:247-266](file:///Users/macminim4/Projects/StockMate_Final/app/Services/Rbac/RoleResolutionService.php#L247-L266) | Verified: `(active_st.user_id = u.id) OR (distinct_stores > 0 AND user_stores match) OR (distinct_stores = 0 AND u.tenant_id = active_st.tenant_id)`. |
| `isRoleCompatibleWithStore()` (`Pre-000001` vs `Post-000001`) | [RoleResolutionService.php:200-245](file:///Users/macminim4/Projects/StockMate_Final/app/Services/Rbac/RoleResolutionService.php#L200-L245) | Verified: `8A-Pre` models `!$hasCols` (including line 231 empty-`tenant_id` owner fallback flagged in `WARNING_PRE_000001_PASS_BREAKS_POST_000001`), while `8A-Post` models `$hasCols` (omitting line 231, requiring `active_st.user_id IS NOT NULL` + `owner_user_id = active_st.user_id` for custom roles, allowing `is_system_preset = 1` when `activeStore === null`). |
| Role priority + lowest numeric `id` tie-breaking | [RoleResolutionService.php:384-403](file:///Users/macminim4/Projects/StockMate_Final/app/Services/Rbac/RoleResolutionService.php#L384-L403) (`1` store_specific, `2` owner_global, `3` legacy_tenant, `4` system_preset, then lowest `role.id`) | Verified: `8A-Post` eliminates 10-char `LPAD` truncation risk on `BIGINT UNSIGNED` (`roles.id` up to 20 digits) by selecting `MIN(priority_tier)` first and then `MIN(role_id)` natively on `BIGINT UNSIGNED`. |

---

## 2. Migration Minimum Version & Engine Compatibility Audit (`Audit Area 7`)

| Migration | Feature Used | MySQL Min Version | MariaDB Min Version | Engine / Format / Recovery Constraints |
|---|---|---|---|---|
| `2026_12_20_000001` | `owner_user_id` / `store_id` (`ON DELETE RESTRICT`), `deactivated_by` (`ON DELETE SET NULL`) | `5.5+` | `5.5+` | `roles`, `users`, `stores` MUST use **`InnoDB`** (`MyISAM` ignores/fails FKs). Target PKs verified `BIGINT UNSIGNED`. |
| `2026_12_20_000001` | `ADD COLUMN store_scope_id BIGINT UNSIGNED GENERATED ALWAYS AS (COALESCE(store_id, 0)) VIRTUAL` + `ADD UNIQUE INDEX` | **`5.7.6`** *(InnoDB virtual index)* | **`10.2.0`** *(MariaDB `<10.2` lacks InnoDB virtual column indexing)* | `roles_owner_store_scope_name_guard_unique` (`~2056` bytes in `utf8mb4` `varchar(255)`) requires **`ROW_FORMAT=DYNAMIC` or `COMPRESSED`** (`innodb_large_prefix = ON` on 5.7.6; default on 5.7.7+/8.0+/MariaDB 10.2.2+). Fails with `#1071` on `COMPACT`/`REDUNDANT` (767-byte cap). |
| `2026_12_20_000001` | Partial migration recovery | All | All | `000001::up()` gates both `ADD COLUMN store_scope_id` and `ADD UNIQUE INDEX` under `! Schema::hasColumn('roles', 'store_scope_id')`. Because MySQL/MariaDB DDL auto-commits per statement, if `ADD COLUMN` succeeds and `ADD UNIQUE INDEX` fails, re-running `up()` skips index creation unless `000001::down()` or manual inspection runs first. |
| `2026_12_20_000001` | System flag update | All | All | Sets `is_system = true` ONLY `WHERE name IN ('superadmin', 'admin') AND tenant_id IS NULL`. Any tenant-scoped `'admin'` rows retain `is_system = false`. |
| `2026_12_20_000002` | `$table->json('payload_json')->nullable()` | **`5.7.8`** *(native `JSON` type)* | **`10.2.7`** *(`JSON` alias + `JSON_VALID`)* | Guarded by `Schema::hasTable('rbac_audit_logs')` (fully idempotent). Fails on MySQL `<= 5.7.7` or MariaDB `< 10.2.7`. |
| `2026_12_20_000003` | Insert 8 report perms (`display_name`, `$guard`) + attach to `roles.name = 'admin'` via `->value('id')` | All | All | Requires `permissions.display_name` column (`2022_03_01_045721`). `->value('id')` updates only the **first** `admin` role if multiple `'admin'` rows exist (check Query `7D`). Re-running `up()` is idempotent for perms and that first `admin` row. |

---

## 3. SQL Engine, `ONLY_FULL_GROUP_BY`, Assumptions & Certainty Ledger

- **Syntax Compatibility (`MySQL 5.7+`, `MySQL 8.0+`, `MariaDB 10.2+`):** Zero `WITH` CTEs, zero window functions, zero `JSON_TABLE`; pure `SQL-92`/`MySQL 5.7` derived tables.
- **`ONLY_FULL_GROUP_BY` Compliance:** Every non-aggregated expression in `SELECT` across all `0A–8B` queries is either present in its `GROUP BY` clause (`COALESCE(tenant_id, '<NULL>')` repeated identically in `SELECT` and `GROUP BY`) or computed via an aggregated subquery join.
- **Assumption & Certainty Table:**

| Assumption | Status | Query Handling |
|---|---|---|
| `model_type` equals `'App\Models\User'` & `NO_BACKSLASH_ESCAPES` is OFF | **UNVERIFIED** | Checked first by Queries `0A–0B`. |
| `guard_name` equals `'web'` | **UNVERIFIED** | Checked by Query `0C`; non-`web` roles isolated in `1A` and `3A`. |
| `stores.tenant_id` maps `1:1` to `Store` (`Store::first()` deterministic) | **UNVERIFIED** | Users matching `>1` store row per `tenant_id` are marked **`ESTIMATE`** (`ESTIMATE_AMBIGUOUS_ACTIVE_STORE`). |
| Multi-store single-owner `store_cnt > 1` role name collisions | **ESTIMATE** | Quarantined in `5A-3` (`ESTIMATE_AMBIGUOUS_STORE_SCOPE_DO_NOT_ASSUME_OWNER_GLOBAL`), separate from `EXACT` `5A-2`. |
| All other counts (`1A–1B`, `2`, `3A`, `3C`, `4`, `5A-1`, `5A-2`, `5B`, `5C`, `6A–6B`, `7A–7D`, `8B`, non-ambiguous `8A-Pre`/`8A-Post`) | **EXACT** *(once executed live)* | Verified without join multiplication or duplicate pivot inflation. |
