# STOCKMATE — PRODUCTION MIGRATION COMPATIBILITY ANALYSIS

**Project:** `/Users/macminim4/Projects/StockMate_Final`  
**Branch:** `fix/profit-calculation-and-user-role`  
**Baseline HEAD:** `69d79b7d579c14450138bf62db176d45f99558bf`  
**Production DB Status:** **UNVERIFIED** (live production database was not accessed)

---

## 1. Migrations Under Review

1. [2026_12_20_000001_add_rbac_ownership_and_lifecycle_to_roles_table.php](file:///Users/macminim4/Projects/StockMate_Final/database/migrations/2026_12_20_000001_add_rbac_ownership_and_lifecycle_to_roles_table.php)
2. [2026_12_20_000002_create_rbac_audit_logs_table.php](file:///Users/macminim4/Projects/StockMate_Final/database/migrations/2026_12_20_000002_create_rbac_audit_logs_table.php)
3. [2026_12_20_000003_seed_granular_report_permissions.php](file:///Users/macminim4/Projects/StockMate_Final/database/migrations/2026_12_20_000003_seed_granular_report_permissions.php)

---

## 2. Static & Disposable-MySQL Compatibility Evidence

### 2.1 `2026_12_20_000001_add_rbac_ownership_and_lifecycle_to_roles_table.php`
- **Column & FK Type Alignment (Verified from Repo Base Migrations):**
  - `users.id` (`2014_10_12_000000_create_users_table.php:15`): `$table->id()` (`BIGINT UNSIGNED`).
  - `stores.id` (`2025_04_09_062858_create_stores_table.php:15`): `$table->id()` (`BIGINT UNSIGNED`).
  - `roles.id` (`2022_02_21_073634_create_permission_tables.php:36`): `$table->bigIncrements('id')` (`BIGINT UNSIGNED`).
  - New nullable columns `owner_user_id`, `store_id`, and `deactivated_by` are `unsignedBigInteger()->nullable()`, matching parent PK types for InnoDB FKs (`roles_owner_user_id_foreign` and `roles_store_id_foreign` with `ON DELETE RESTRICT`, `roles_deactivated_by_foreign` with `ON DELETE SET NULL`).
- **Additive Data Safety:**
  - All new ownership/lifecycle columns are `nullable` or safely defaulted (`is_active = true`, `is_system = false`, `is_system_preset = false`, `is_customized = false`).
  - Updates `is_system = true, is_active = true` ONLY for `WHERE name IN ('superadmin', 'admin') AND tenant_id IS NULL`. **Zero historical ownership backfill** occurs on custom tenant roles (`owner_user_id` and `store_id` stay `NULL`).
  - Secondary unique index `roles_owner_store_scope_name_guard_unique` (`owner_user_id`, `store_scope_id`, `name`, `guard_name`) keeps un-backfilled rows (`owner_user_id IS NULL`) non-colliding in MySQL/InnoDB because SQL `UNIQUE` permits multiple rows when `owner_user_id` is `NULL`.
- **Rollback Verification (Disposable MySQL `digital_inventory_pos_testing`):**
  - Tested `migrate:rollback --step=3 --force` and confirmed `000001::down()` drops foreign keys (`roles_deactivated_by_foreign`, `roles_store_id_foreign`, `roles_owner_user_id_foreign`) **before** `roles_owner_store_active_idx` and columns, avoiding MySQL error `#1553`.
- **UNVERIFIED Live Production Preconditions (Must Check Read-Only Before Executing):**
  1. **MySQL / MariaDB Version:** `ADD COLUMN store_scope_id BIGINT UNSIGNED GENERATED ALWAYS AS (COALESCE(store_id, 0)) VIRTUAL` + `ADD UNIQUE INDEX` requires MySQL `>= 5.7.6` or MariaDB `>= 10.2` (InnoDB virtual column indexing).
  2. **InnoDB Index Key Prefix Limit:** `roles_owner_store_scope_name_guard_unique (owner_user_id, store_scope_id, name, guard_name)` requires `innodb_large_prefix` / `ROW_FORMAT=DYNAMIC` if `name` and `guard_name` are `VARCHAR(255)` in `utf8mb4` (exceeds legacy 767-byte limit on `COMPACT`/`REDUNDANT` row formats).
  3. **Live `roles` Engine & Column Drift:** Production `roles`, `users`, and `stores` must use `InnoDB` (not `MyISAM`) and `BIGINT UNSIGNED` primary keys in live `information_schema.TABLES` / `COLUMNS`.
  4. **Existing Partial Columns/Indexes:** Verify live `roles` does not already contain conflicting column/index names from manual hotfixes.

### 2.2 `2026_12_20_000002_create_rbac_audit_logs_table.php`
- Creates standalone additive table `rbac_audit_logs` guarded by `Schema::hasTable('rbac_audit_logs')`.
- Uses unconstrained indexed integer columns (`owner_user_id`, `store_id`, `actor_user_id`, `target_role_id`, `target_user_id`) and `json('payload_json')`.
- **UNVERIFIED Live Production Precondition:** Confirm MySQL `>= 5.7.8` / MariaDB `>= 10.2.7` supports `JSON` column type (and `rbac_audit_logs` does not already exist).

### 2.3 `2026_12_20_000003_seed_granular_report_permissions.php`
- Idempotently inserts the 8 granular report permissions for `guard_name = config('auth.defaults.guard', 'web')` and attaches any missing entries to `roles` (`name = 'admin'`, `guard_name = 'web'`), flushing `PermissionRegistrar`.
- Preserves all existing permission IDs (`109` catalog intact) and `manage_reports` backward compatibility.
- **UNVERIFIED Live Production Preconditions:**
  1. Confirm live `permissions` columns include `display_name` (required on `insert`).
  2. Confirm whether live `roles` has one global `name = 'admin'` (`value('id')`) or multiple `admin` rows across tenants (if multiple per-tenant `admin` rows exist in production, `->value('id')` would only update the first matching row!).
  3. Confirm live `auth.defaults.guard` equals `'web'` and live permissions catalog parity.

---

## 3. Pre-Migration Read-Only Production Schema Verification SQL

Run these read-only checks on production before authorizing any migration:

```sql
-- 1. Engine version & row format / engine check
SELECT VERSION() AS db_version;
SELECT TABLE_NAME, ENGINE, ROW_FORMAT, TABLE_COLLATION
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('users', 'stores', 'roles', 'permissions', 'role_has_permissions', 'rbac_audit_logs');

-- 2. Primary key / column type & length check (verify BIGINT UNSIGNED + VARCHAR lengths)
SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND (
    (TABLE_NAME IN ('users', 'stores') AND COLUMN_NAME = 'id')
    OR (TABLE_NAME = 'roles' AND COLUMN_NAME IN ('id', 'name', 'guard_name', 'owner_user_id', 'store_id', 'store_scope_id'))
    OR (TABLE_NAME = 'permissions' AND COLUMN_NAME IN ('id', 'name', 'display_name', 'guard_name'))
  );

-- 3. Check for multiple 'admin' roles (critical for 2026_12_20_000003)
SELECT id, name, tenant_id, guard_name
FROM roles
WHERE LOWER(name) = 'admin';

-- 4. Check existing migrations table parity
SELECT migration, batch FROM migrations ORDER BY id DESC LIMIT 15;
```

---

## 4. Migration Safety Verdict

**Status:** **`CONDITIONAL / UNVERIFIED ON LIVE PRODUCTION`**  
Statics and disposable MySQL tests confirm the 3 migrations are structurally additive, non-destructive, reversible, and idempotent, **but cannot be certified safe for production execution until live production `VERSION()`, `ENGINE`/`ROW_FORMAT`, `permissions.display_name`, and `roles` `admin` multiplicity are inspected read-only.**
