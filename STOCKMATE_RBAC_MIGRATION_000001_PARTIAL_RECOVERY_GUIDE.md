# STOCKMATE — MIGRATION 000001 PARTIAL RECOVERY GUIDE

**Target Migration:** [2026_12_20_000001_add_rbac_ownership_and_lifecycle_to_roles_table.php](file:///Users/macminim4/Projects/StockMate_Final/database/migrations/2026_12_20_000001_add_rbac_ownership_and_lifecycle_to_roles_table.php)  
**Policy:** **Documentation Only — DO NOT execute against production without explicit authorization and backup verification.**

---

## 1. Failure Mechanism Being Addressed

In [lines 94–97](file:///Users/macminim4/Projects/StockMate_Final/database/migrations/2026_12_20_000001_add_rbac_ownership_and_lifecycle_to_roles_table.php#L94-L97) of `2026_12_20_000001::up()`:

```php
if (DB::getDriverName() === 'mysql' && ! Schema::hasColumn('roles', 'store_scope_id')) {
    DB::statement('ALTER TABLE `roles` ADD COLUMN `store_scope_id` BIGINT UNSIGNED GENERATED ALWAYS AS (COALESCE(`store_id`, 0)) VIRTUAL AFTER `store_id`');
    DB::statement('ALTER TABLE `roles` ADD UNIQUE INDEX `roles_owner_store_scope_name_guard_unique` (`owner_user_id`, `store_scope_id`, `name`, `guard_name`)');
}
```

Because MySQL/MariaDB implicitly auto-commits each `ALTER TABLE` DDL statement:
1. All new columns (`owner_user_id`, `store_id`, lifecycle flags, and `store_scope_id`) can commit successfully.
2. The second statement (`ADD UNIQUE INDEX roles_owner_store_scope_name_guard_unique`) can fail (e.g., `#1071 Specified key was too long` on `ROW_FORMAT=COMPACT`/`REDUNDANT`, lock wait timeout, or duplicate non-null key error).
3. Laravel does **not** record `2026_12_20_000001` in `migrations` because `up()` threw an exception.
4. On a subsequent `php artisan migrate`, `Schema::hasColumn('roles', 'store_scope_id')` evaluates **true**, so the `if` block is **skipped**, leaving the unique index missing while marking `2026_12_20_000001` as migrated!

---

## 2. Step 1 — Inspect Actual Schema, Index & Migration State (Read-Only)

Run these read-only queries before taking any recovery action:

```sql
-- A. Check table engine, row format & MySQL/MariaDB version
SELECT VERSION() AS db_version;
SELECT TABLE_NAME, ENGINE, ROW_FORMAT, TABLE_COLLATION
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'roles';

-- B. Inspect existing columns on roles
SELECT COLUMN_NAME, COLUMN_TYPE, EXTRA, IS_NULLABLE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'roles'
ORDER BY ORDINAL_POSITION;

-- C. Inspect existing indexes and foreign keys on roles
SELECT INDEX_NAME, NON_UNIQUE, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS indexed_columns
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'roles'
GROUP BY INDEX_NAME, NON_UNIQUE;

SELECT CONSTRAINT_NAME, REFERENCED_TABLE_NAME, DELETE_RULE, UPDATE_RULE
FROM information_schema.REFERENTIAL_CONSTRAINTS
WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'roles';

-- D. Check migrations table state
SELECT id, migration, batch
FROM migrations
WHERE migration LIKE '2026_12_%'
ORDER BY id DESC;

-- E. Check for any unexpected duplicate non-null scope collisions
SELECT owner_user_id, store_scope_id, name, guard_name, COUNT(*) AS cnt
FROM roles
WHERE owner_user_id IS NOT NULL
GROUP BY owner_user_id, store_scope_id, name, guard_name
HAVING COUNT(*) > 1;
```

---

## 3. Step 2 — Identify Which Artifact Is Missing

| Observed State in Step 1 | Diagnosis |
|---|---|
| `store_scope_id` **present**, `roles_owner_store_scope_name_guard_unique` **absent**, `2026_12_20_000001` **absent** from `migrations` | Exact partial-DDL failure after `ADD COLUMN store_scope_id`. |
| `store_scope_id` **present**, `roles_owner_store_scope_name_guard_unique` **absent**, `2026_12_20_000001` **present** in `migrations` | Prior partial run was re-run and skipped the unique index silently. |
| `roles_owner_store_active_idx` **absent** | Earlier index statement inside `try/catch` failed (likely `#1071` key length or lock error). |
| `ROW_FORMAT` is `Compact` or `Redundant` with `varchar(255)` `utf8mb4` | Root cause of `#1071 Specified key was too long` (2056 bytes > 767-byte limit). |

---

## 4. Step 3 — Why Blind Rollback (`php artisan migrate:rollback`) Must NOT Be Executed

1. **Wrong-Migration Rollback Hazard:** When `000001` fails during `up()`, Laravel does **not** insert `2026_12_20_000001` into `migrations`. Running `php artisan migrate:rollback --step=1` would roll back the **preceding unrelated migration** (e.g., `2026_12_19_000004`) instead of `000001`!
2. **Data-Loss Hazard:** If `000001` later got marked migrated and new ownership/lifecycle data was written into `roles`, running `down()` drops `owner_user_id`, `store_id`, `is_active`, `archived_at`, and `rbac_audit_logs`, permanently destroying RBAC metadata.
3. **Partial DDL State Drift:** `down()` assumes `000001` ran to completion; blindly reversing partial columns/FKs without inspecting live `information_schema` risks orphan state or unrelated table side effects.

---

## 5. Step 4 — Mandatory Approval & Backup Checks Before Any Future Recovery

1. **Explicit Operator Approval:** Obtain written operator sign-off after reviewing Step 1 outputs.
2. **Verified Logical Snapshot Backup:** Take a verified point-in-time snapshot (`mysqldump` of full DB plus explicit table backup of `roles`, `role_has_permissions`, `model_has_roles`, and `migrations`) and verify restore integrity before touching DDL.
3. **Maintenance Window:** Put the application in maintenance mode (`php artisan down`) so no concurrent role mutations occur during `ALTER TABLE`.

---

## 6. Step 5 — Safe Forward Recovery Procedure (Only After Steps 1–4 Clear)

Do **not** drop existing columns or recreate indexes blindly:

1. **Verify Row Format (only if Step 1 shows `Compact`/`Redundant`):**
   Convert `roles` cleanly to `ROW_FORMAT=DYNAMIC` (`ALTER TABLE roles ROW_FORMAT=DYNAMIC;` — requires MySQL `>= 5.7` / `innodb_large_prefix` or MariaDB `>= 10.2.2`) so `2056`-byte `utf8mb4` unique keys succeed without altering column lengths or losing data.
2. **Ensure Composite Lookup Index Exists (only if Step 1C shows `roles_owner_store_active_idx` missing):**
   ```sql
   -- Execute ONLY if roles_owner_store_active_idx is absent in information_schema.STATISTICS
   ALTER TABLE `roles`
     ADD INDEX `roles_owner_store_active_idx` (`owner_user_id`, `store_id`, `is_active`, `archived_at`);
   ```
3. **Ensure Unique Scope Index Exists (only if Step 1C shows `roles_owner_store_scope_name_guard_unique` missing AND Step 1E returned 0 duplicates):**
   ```sql
   -- Execute ONLY if roles_owner_store_scope_name_guard_unique is absent in information_schema.STATISTICS
   -- Never execute if an index with different name already covers (owner_user_id, store_scope_id, name, guard_name)
   ALTER TABLE `roles`
     ADD UNIQUE INDEX `roles_owner_store_scope_name_guard_unique` (`owner_user_id`, `store_scope_id`, `name`, `guard_name`);
   ```
4. **Ensure System Flags Were Applied (idempotent):**
   Confirm `WHERE name IN ('superadmin', 'admin') AND tenant_id IS NULL` rows have `is_system = 1, is_active = 1`.
5. **Reconcile `migrations` Record:**
   - If `2026_12_20_000001` was **absent** from `migrations` and all columns + indexes from Steps 1–3 are now verified present, run `php artisan migrate --force` (if `store_scope_id` was already present, confirm via `migrations` record insertion at current batch or complete pending `000002` / `000003`) and verify via Step 1 queries that every FK, index, column, and `migrations` row matches 100%.
6. **Avoid Duplicate Indexes:** Always check `information_schema.STATISTICS` by **both** `INDEX_NAME` and exact `indexed_columns` list before adding any index (`SHOW INDEX FROM roles`).
