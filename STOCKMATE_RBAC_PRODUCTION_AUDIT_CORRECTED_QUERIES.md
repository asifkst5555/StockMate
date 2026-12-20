# STOCKMATE — PRODUCTION RBAC AUDIT CORRECTED SQL QUERIES (READ-ONLY)

**Project:** `/Users/macminim4/Projects/StockMate_Final`  
**Compatibility Target:** **MySQL 5.7+ / MySQL 8.0+ / MariaDB 10.2+** (avoiding `WITH` CTEs so queries run identically on MySQL 5.7; safe under `ONLY_FULL_GROUP_BY`)  
**Execution Policy:** **Strictly `SELECT`-only.** Do not execute without explicit production authorization. Returns zero PII (no emails, names, phones, tokens, or passwords).

---

## Global MySQL Compatibility Notes

1. **Backslash Escaping (`NO_BACKSLASH_ESCAPES`):** Queries below filter `model_type = 'App\\Models\\User'`. Always run **Query `0A`** first to confirm the exact `sql_mode` and stored `model_type` literal in live production.
2. **Pre-`000001` vs Post-`000001` Queries:** Queries labeled `Pre-000001` use **only** columns present on the un-migrated production schema (`id`, `name`, `tenant_id`, `display_name`, `guard_name`). Queries labeled `Post-000001` inspect ownership/lifecycle columns added by `2026_12_20_000001`.
3. **Exact vs Estimate Counts:** All `COUNT(*)` / `COUNT(DISTINCT ...)` metrics below are **exact** for live data at query time, **except** where noted for `AMBIGUOUS_ACTIVE_STORE` (`>1` store sharing a single `tenant_id`, where Laravel `Store::where('tenant_id', ...)->first()` has no `ORDER BY`).

---

## 0. Mandatory Preflight: Engine Version, `sql_mode`, Polymorphic `model_type`, Guards

```sql
-- 0A. Engine & SQL mode check (exact)
SELECT VERSION() AS db_version, @@sql_mode AS sql_mode;

-- 0B. Polymorphic model_type and guard_name discovery (exact)
SELECT 'model_has_roles' AS pivot_table, model_type, COUNT(*) AS row_count
FROM model_has_roles
GROUP BY model_type
UNION ALL
SELECT 'model_has_permissions' AS pivot_table, model_type, COUNT(*) AS row_count
FROM model_has_permissions
GROUP BY model_type;

-- 0C. Guard distribution across roles & permissions (exact)
SELECT 'roles' AS tbl, guard_name, COUNT(*) AS row_count FROM roles GROUP BY guard_name
UNION ALL
SELECT 'permissions' AS tbl, guard_name, COUNT(*) AS row_count FROM permissions GROUP BY guard_name;
```
**Expected Output & Limitation:** Confirms whether every Spatie polymorphic record uses `App\Models\User` + `web` guard before interpreting Areas 1–8. Non-`App\Models\User` or non-`web` counts invalidate naive equality assumptions in subsequent queries.

---

## 1. Audit Area 1: Valid Roleless Users vs Orphaned/Invalid Role Links (Pre-`000001`)

```sql
SELECT
  COUNT(*) AS total_users,
  SUM(CASE WHEN COALESCE(vr.valid_web_roles, 0) = 0 THEN 1 ELSE 0 END) AS true_roleless_users,
  SUM(CASE WHEN COALESCE(vr.valid_web_roles, 0) = 0 AND u.status = 1 THEN 1 ELSE 0 END) AS true_roleless_active_users,
  SUM(CASE WHEN COALESCE(vr.valid_web_roles, 0) = 0 AND COALESCE(vr.orphaned_role_links, 0) > 0 THEN 1 ELSE 0 END) AS roleless_with_orphaned_role_links_only,
  SUM(CASE WHEN COALESCE(vr.valid_web_roles, 0) = 0 AND COALESCE(vr.non_web_roles, 0) > 0 THEN 1 ELSE 0 END) AS roleless_with_non_web_roles_only,
  SUM(CASE WHEN COALESCE(vr.valid_web_roles, 0) = 0 AND COALESCE(us.user_store_cnt, 0) > 0 THEN 1 ELSE 0 END) AS roleless_with_user_stores,
  SUM(CASE WHEN COALESCE(vr.valid_web_roles, 0) = 0 AND COALESCE(so.owned_store_cnt, 0) > 0 THEN 1 ELSE 0 END) AS roleless_owning_stores
FROM users u
LEFT JOIN (
  SELECT
    mhr.model_id,
    SUM(CASE WHEN r.id IS NOT NULL AND r.guard_name = 'web' THEN 1 ELSE 0 END) AS valid_web_roles,
    SUM(CASE WHEN r.id IS NULL THEN 1 ELSE 0 END) AS orphaned_role_links,
    SUM(CASE WHEN r.id IS NOT NULL AND r.guard_name <> 'web' THEN 1 ELSE 0 END) AS non_web_roles
  FROM model_has_roles mhr
  LEFT JOIN roles r ON r.id = mhr.role_id
  WHERE mhr.model_type = 'App\\Models\\User'
  GROUP BY mhr.model_id
) vr ON vr.model_id = u.id
LEFT JOIN (
  SELECT user_id, COUNT(*) AS user_store_cnt
  FROM user_stores
  GROUP BY user_id
) us ON us.user_id = u.id
LEFT JOIN (
  SELECT user_id, COUNT(*) AS owned_store_cnt
  FROM stores
  GROUP BY user_id
) so ON so.user_id = u.id;
```
**Expected Output & Limitation:** Exact separation of true roleless users (`valid_web_roles = 0`) from users holding only orphaned or non-`web` links. Works on MySQL 5.7+ / 8.0+ / MariaDB 10.2+.

---

## 2. Audit Area 2: `model_has_roles` & `model_has_permissions` Classification

```sql
SELECT
  COUNT(*) AS total_users,
  SUM(CASE WHEN valid_role_cnt = 1 AND valid_direct_perm_cnt = 0 THEN 1 ELSE 0 END) AS users_single_valid_role_only,
  SUM(CASE WHEN valid_role_cnt > 1 AND valid_direct_perm_cnt = 0 THEN 1 ELSE 0 END) AS users_multi_valid_roles_only,
  SUM(CASE WHEN valid_role_cnt >= 1 AND valid_direct_perm_cnt > 0 THEN 1 ELSE 0 END) AS users_valid_role_plus_direct_perms,
  SUM(CASE WHEN valid_role_cnt = 0 AND valid_direct_perm_cnt > 0 THEN 1 ELSE 0 END) AS users_direct_perms_only_no_valid_role,
  SUM(CASE WHEN valid_role_cnt = 0 AND valid_direct_perm_cnt = 0 THEN 1 ELSE 0 END) AS users_no_valid_role_no_direct_perm,
  SUM(CASE WHEN has_admin_role = 1 AND admin_role_perm_cnt = 0 AND valid_direct_perm_cnt > 0 THEN 1 ELSE 0 END) AS admin_owners_relying_on_direct_perms,
  SUM(CASE WHEN has_superadmin_role = 1 THEN 1 ELSE 0 END) AS superadmin_users
FROM (
  SELECT
    u.id,
    COALESCE(ragg.valid_role_cnt, 0) AS valid_role_cnt,
    COALESCE(ragg.has_admin_role, 0) AS has_admin_role,
    COALESCE(ragg.has_superadmin_role, 0) AS has_superadmin_role,
    COALESCE(ragg.admin_role_perm_cnt, 0) AS admin_role_perm_cnt,
    COALESCE(pagg.valid_direct_perm_cnt, 0) AS valid_direct_perm_cnt
  FROM users u
  LEFT JOIN (
    SELECT
      mhr.model_id,
      COUNT(DISTINCT r.id) AS valid_role_cnt,
      MAX(CASE WHEN r.name = 'admin' THEN 1 ELSE 0 END) AS has_admin_role,
      MAX(CASE WHEN r.name = 'superadmin' THEN 1 ELSE 0 END) AS has_superadmin_role,
      MAX(CASE WHEN r.name = 'admin' THEN COALESCE(rhp.perm_cnt, 0) ELSE 0 END) AS admin_role_perm_cnt
    FROM model_has_roles mhr
    INNER JOIN roles r ON r.id = mhr.role_id AND r.guard_name = 'web'
    LEFT JOIN (
      SELECT role_id, COUNT(*) AS perm_cnt FROM role_has_permissions GROUP BY role_id
    ) rhp ON rhp.role_id = r.id
    WHERE mhr.model_type = 'App\\Models\\User'
    GROUP BY mhr.model_id
  ) ragg ON ragg.model_id = u.id
  LEFT JOIN (
    SELECT
      mhp.model_id,
      COUNT(DISTINCT p.id) AS valid_direct_perm_cnt
    FROM model_has_permissions mhp
    INNER JOIN permissions p ON p.id = mhp.permission_id AND p.guard_name = 'web'
    WHERE mhp.model_type = 'App\\Models\\User'
    GROUP BY mhp.model_id
  ) pagg ON pagg.model_id = u.id
) user_acl;
```
**Expected Output & Limitation:** Exact user partition without pivot-orphan contamination. Explicitly highlights `admin_owners_relying_on_direct_perms` (`RoleResolutionService.php:326` fallback) and `users_direct_perms_only_no_valid_role` (blocked by P0 `User::hasPermissionTo()`).

---

## 3. Audit Area 3: Role Compatibility with `RoleResolutionService` Rules

```sql
-- 3A. Pre-000001 Role Classification matching RoleResolutionService Branches 1–3 (exact, zero row multiplication)
SELECT
  CASE
    WHEN r.guard_name <> 'web' THEN 'NON_WEB_GUARD_ROLE'
    WHEN r.name = 'superadmin' THEN 'SYSTEM_SUPERADMIN'
    WHEN r.name = 'admin' AND r.tenant_id IS NULL THEN 'SYSTEM_ADMIN'
    WHEN r.name = 'admin' AND r.tenant_id IS NOT NULL THEN 'TENANT_SCOPED_ADMIN_VARIANT'
    WHEN r.tenant_id IS NULL THEN 'UNMAPPED_NULL_TENANT_CUSTOM_ROLE'
    WHEN COALESCE(st.store_cnt, 0) = 0 THEN 'ORPHANED_TENANT_CUSTOM_ROLE'
    WHEN st.store_cnt = 1 AND st.owner_cnt = 1 THEN 'LEGACY_TENANT_1_TO_1_STORE'
    ELSE 'AMBIGUOUS_MULTI_STORE_TENANT_ROLE'
  END AS p0_role_classification,
  COUNT(*) AS role_count,
  COALESCE(SUM(COALESCE(asgn.user_cnt, 0)), 0) AS total_role_assignments
FROM roles r
LEFT JOIN (
  SELECT tenant_id, COUNT(DISTINCT id) AS store_cnt, COUNT(DISTINCT user_id) AS owner_cnt
  FROM stores
  WHERE tenant_id IS NOT NULL
  GROUP BY tenant_id
) st ON st.tenant_id = r.tenant_id
LEFT JOIN (
  SELECT role_id, COUNT(DISTINCT model_id) AS user_cnt
  FROM model_has_roles
  WHERE model_type = 'App\\Models\\User'
  GROUP BY role_id
) asgn ON asgn.role_id = r.id
GROUP BY p0_role_classification
ORDER BY role_count DESC;
```

```sql
-- 3B. Post-000001 Only (run ONLY after 2026_12_20_000001 has migrated): Role Precedence Tiers
SELECT
  CASE
    WHEN r.is_active = 0 OR r.archived_at IS NOT NULL THEN 'INACTIVE_OR_ARCHIVED'
    WHEN r.name IN ('superadmin', 'admin') THEN 'SYSTEM_IDENTITY'
    WHEN r.is_system_preset = 1 THEN 'PRIORITY_4_SYSTEM_PRESET'
    WHEN r.owner_user_id IS NOT NULL AND r.store_id IS NOT NULL THEN 'PRIORITY_1_STORE_SPECIFIC'
    WHEN r.owner_user_id IS NOT NULL AND r.store_id IS NULL THEN 'PRIORITY_2_OWNER_GLOBAL'
    WHEN r.tenant_id IS NOT NULL THEN 'PRIORITY_3_LEGACY_TENANT'
    ELSE 'INCOMPATIBLE_NULL_SCOPE'
  END AS resolved_tier,
  COUNT(*) AS role_count
FROM roles r
GROUP BY resolved_tier;
```
**Expected Output & Limitation:** `3A` executes cleanly pre-`000001` and identifies `TENANT_SCOPED_ADMIN_VARIANT`, `UNMAPPED_NULL_TENANT_CUSTOM_ROLE` (which loses compatibility once `000001` adds `owner_user_id`!), `ORPHANED_TENANT_CUSTOM_ROLE`, and `AMBIGUOUS_MULTI_STORE_TENANT_ROLE` without duplicating rows. `3B` applies only post-`000001`.

---

## 4. Audit Area 4: Orphaned Assignments & FK Compatibility

```sql
SELECT
  (SELECT COUNT(*) FROM model_has_roles mhr LEFT JOIN users u ON u.id = mhr.model_id
   WHERE mhr.model_type = 'App\\Models\\User' AND u.id IS NULL) AS orphan_mhr_missing_user,
  (SELECT COUNT(*) FROM model_has_roles mhr LEFT JOIN roles r ON r.id = mhr.role_id
   WHERE r.id IS NULL) AS orphan_mhr_missing_role,
  (SELECT COUNT(*) FROM model_has_permissions mhp LEFT JOIN users u ON u.id = mhp.model_id
   WHERE mhp.model_type = 'App\\Models\\User' AND u.id IS NULL) AS orphan_mhp_missing_user,
  (SELECT COUNT(*) FROM model_has_permissions mhp LEFT JOIN permissions p ON p.id = mhp.permission_id
   WHERE p.id IS NULL) AS orphan_mhp_missing_permission,
  (SELECT COUNT(*) FROM role_has_permissions rhp LEFT JOIN roles r ON r.id = rhp.role_id
   WHERE r.id IS NULL) AS orphan_rhp_missing_role,
  (SELECT COUNT(*) FROM role_has_permissions rhp LEFT JOIN permissions p ON p.id = rhp.permission_id
   WHERE p.id IS NULL) AS orphan_rhp_missing_permission,
  (SELECT COUNT(*) FROM user_stores us LEFT JOIN users u ON u.id = us.user_id
   WHERE u.id IS NULL) AS orphan_user_stores_missing_user,
  (SELECT COUNT(*) FROM user_stores us LEFT JOIN stores s ON s.id = us.store_id
   WHERE s.id IS NULL) AS orphan_user_stores_missing_store,
  (SELECT COUNT(*) FROM stores s LEFT JOIN users u ON u.id = s.user_id
   WHERE u.id IS NULL) AS stores_missing_owner_user,
  (SELECT COUNT(*) FROM roles r LEFT JOIN tenants t ON t.id = r.tenant_id
   WHERE r.tenant_id IS NOT NULL AND t.id IS NULL) AS roles_missing_tenant,
  (SELECT COUNT(*) FROM users u LEFT JOIN tenants t ON t.id = u.tenant_id
   WHERE u.tenant_id IS NOT NULL AND t.id IS NULL) AS users_missing_tenant;
```
**Expected Output & Limitation:** Exact integer orphan counts across every RBAC pivot and FK target (`users`, `stores`, `roles`, `permissions`, `tenants`). Must be paired with Query `0B` in case unexpected `model_type` values exist.

---

## 5. Audit Area 5: Duplicate Roles vs Ambiguous Ownership (Zero Row Multiplication)

```sql
-- 5A-1. Exact Duplicate Roles in Current (tenant_id, name, guard_name) Space (NO store join)
SELECT COALESCE(tenant_id, '<NULL>') AS role_tenant_id, name, guard_name, COUNT(DISTINCT id) AS dup_role_count
FROM roles
GROUP BY COALESCE(tenant_id, '<NULL>'), name, guard_name
HAVING COUNT(DISTINCT id) > 1;

-- 5A-2. Future Unique Index Collision Check if Backfilled by Verified 1:1 Store Owner
-- Checks whether two different roles sharing name+guard map to the same inferred owner_user_id with NULL store_id or same store_id
SELECT
  st.single_owner_id AS inferred_owner_user_id,
  CASE WHEN st.store_cnt = 1 THEN st.single_store_id ELSE 0 END AS inferred_store_scope_id,
  r.name,
  r.guard_name,
  COUNT(DISTINCT r.id) AS colliding_role_count
FROM roles r
INNER JOIN (
  SELECT tenant_id, COUNT(DISTINCT id) AS store_cnt, COUNT(DISTINCT user_id) AS owner_cnt,
         MIN(user_id) AS single_owner_id, MIN(id) AS single_store_id
  FROM stores
  WHERE tenant_id IS NOT NULL
  GROUP BY tenant_id
  HAVING COUNT(DISTINCT user_id) = 1
) st ON st.tenant_id = r.tenant_id
WHERE r.name NOT IN ('superadmin', 'admin')
GROUP BY st.single_owner_id, CASE WHEN st.store_cnt = 1 THEN st.single_store_id ELSE 0 END, r.name, r.guard_name
HAVING COUNT(DISTINCT r.id) > 1;

-- 5B. Ambiguous Ownership on Tenants & Roles (Pre-aggregated stores -> zero multiplication)
SELECT
  COALESCE(st.tenant_id, r_amb.tenant_id, '<NULL>') AS tenant_id,
  COALESCE(st.store_cnt, 0) AS store_cnt,
  COALESCE(st.owner_cnt, 0) AS distinct_owner_cnt,
  COALESCE(r_amb.custom_role_cnt, 0) AS custom_role_cnt
FROM (
  SELECT tenant_id, COUNT(DISTINCT id) AS store_cnt, COUNT(DISTINCT user_id) AS owner_cnt
  FROM stores
  GROUP BY tenant_id
) st
LEFT JOIN (
  SELECT tenant_id, COUNT(DISTINCT id) AS custom_role_cnt
  FROM roles
  WHERE name NOT IN ('superadmin', 'admin')
  GROUP BY tenant_id
) r_amb ON r_amb.tenant_id = st.tenant_id
WHERE st.tenant_id IS NULL
   OR st.store_cnt > 1
   OR st.owner_cnt > 1;

-- 5C. Cross-Tenant / Cross-Store User Role Assignments (non-system roles only)
SELECT
  COUNT(*) AS cross_tenant_assignment_rows,
  COUNT(DISTINCT mhr.model_id) AS affected_users
FROM model_has_roles mhr
INNER JOIN users u ON u.id = mhr.model_id
INNER JOIN roles r ON r.id = mhr.role_id
WHERE mhr.model_type = 'App\\Models\\User'
  AND r.guard_name = 'web'
  AND r.name NOT IN ('superadmin', 'admin')
  AND (r.tenant_id IS NULL OR COALESCE(u.tenant_id, '') <> r.tenant_id);
```
**Expected Output & Limitation:** `5A-1` and `5A-2` eliminate all join multiplication; `5B` separates multi-store/multi-owner tenants from duplicate roles; `5C` gives exact row + distinct-user cross-tenant mismatch counts.

---

## 6. Audit Area 6: Multi-Store Owner & Multi-Store Staff Resolution (`ONLY_FULL_GROUP_BY`-Safe)

```sql
-- 6A. Multi-store owners & owner-access integrity
SELECT
  so.owner_user_id,
  so.owned_store_count,
  CASE WHEN u.id IS NULL THEN 0 ELSE 1 END AS owner_user_exists,
  COALESCE(u.status, 0) AS owner_status,
  COALESCE(ra.has_admin_role, 0) AS has_admin_role,
  COALESCE(ra.has_superadmin_role, 0) AS has_superadmin_role,
  COALESCE(ra.other_valid_roles, 0) AS other_valid_roles,
  CASE
    WHEN u.tenant_id IS NULL OR u.tenant_id = '' THEN 'NULL_TENANT_FALLS_BACK_TO_FIRST_OWNED_STORE'
    WHEN owner_tenant_store.owner_match = 1 THEN 'OWNED_ACTIVE_STORE'
    ELSE 'FOREIGN_OR_ORPHAN_TENANT_ID_RISK'
  END AS owner_active_store_status
FROM (
  SELECT user_id AS owner_user_id, COUNT(*) AS owned_store_count
  FROM stores
  GROUP BY user_id
) so
LEFT JOIN users u ON u.id = so.owner_user_id
LEFT JOIN (
  SELECT
    mhr.model_id,
    MAX(CASE WHEN r.name = 'admin' AND r.guard_name = 'web' THEN 1 ELSE 0 END) AS has_admin_role,
    MAX(CASE WHEN r.name = 'superadmin' AND r.guard_name = 'web' THEN 1 ELSE 0 END) AS has_superadmin_role,
    SUM(CASE WHEN r.name NOT IN ('admin', 'superadmin') AND r.guard_name = 'web' THEN 1 ELSE 0 END) AS other_valid_roles
  FROM model_has_roles mhr
  INNER JOIN roles r ON r.id = mhr.role_id
  WHERE mhr.model_type = 'App\\Models\\User'
  GROUP BY mhr.model_id
) ra ON ra.model_id = so.owner_user_id
LEFT JOIN (
  SELECT s.tenant_id, s.user_id, 1 AS owner_match
  FROM stores s
  WHERE s.tenant_id IS NOT NULL
  GROUP BY s.tenant_id, s.user_id
) owner_tenant_store ON owner_tenant_store.tenant_id = u.tenant_id AND owner_tenant_store.user_id = so.owner_user_id
WHERE so.owned_store_count > 1
   OR u.id IS NULL
   OR COALESCE(ra.has_admin_role, 0) = 0
   OR (u.tenant_id IS NOT NULL AND u.tenant_id <> '' AND owner_tenant_store.owner_match IS NULL);

-- 6B. Multi-store staff (non-owners assigned to >1 store via user_stores) lacking owner-global/admin access
SELECT
  COUNT(*) AS multi_store_staff_count,
  SUM(CASE WHEN COALESCE(ra.has_admin_or_superadmin, 0) = 0 THEN 1 ELSE 0 END) AS multi_store_staff_without_admin_role
FROM (
  SELECT us.user_id, COUNT(DISTINCT us.store_id) AS assigned_stores
  FROM user_stores us
  LEFT JOIN stores s ON s.id = us.store_id AND s.user_id = us.user_id
  WHERE s.id IS NULL
  GROUP BY us.user_id
  HAVING COUNT(DISTINCT us.store_id) > 1
) ms
LEFT JOIN (
  SELECT mhr.model_id,
         MAX(CASE WHEN r.name IN ('admin', 'superadmin') AND r.guard_name = 'web' THEN 1 ELSE 0 END) AS has_admin_or_superadmin
  FROM model_has_roles mhr
  INNER JOIN roles r ON r.id = mhr.role_id
  WHERE mhr.model_type = 'App\\Models\\User'
  GROUP BY mhr.model_id
) ra ON ra.model_id = ms.user_id;
```
**Expected Output & Limitation:** `6A` returns one row per at-risk or multi-store owner without `ONLY_FULL_GROUP_BY` violations or PII. `6B` identifies multi-store staff who currently lack an owner-global/admin role and will fail switching stores until P3 converts/assigns an `owner_global` role.

---

## 7. Audit Area 7: Three P0 Migrations Schema & Data Pre-Flight Queries

```sql
-- 7A. Engine, version, row format, and JSON/VIRTUAL column readiness (MySQL >= 5.7.8 recommended; DYNAMIC row format required)
SELECT VERSION() AS db_version;
SELECT TABLE_NAME, ENGINE, ROW_FORMAT, TABLE_COLLATION
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('users', 'stores', 'roles', 'permissions', 'role_has_permissions', 'rbac_audit_logs');

-- 7B. Exact column types & lengths against 000001 / 000003 requirements
SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND (
    (TABLE_NAME IN ('users', 'stores') AND COLUMN_NAME = 'id')
    OR (TABLE_NAME = 'roles' AND COLUMN_NAME IN ('id', 'name', 'guard_name', 'tenant_id', 'display_name',
         'owner_user_id', 'store_id', 'store_scope_id', 'is_active', 'is_system', 'is_system_preset',
         'template_key', 'is_customized', 'archived_at', 'deactivated_at', 'deactivated_by'))
    OR (TABLE_NAME = 'permissions' AND COLUMN_NAME IN ('id', 'name', 'display_name', 'guard_name'))
  );

-- 7C. Existing indexes on roles (detect partial-run or name collisions)
SELECT INDEX_NAME, NON_UNIQUE, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS columns_list
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'roles'
GROUP BY INDEX_NAME, NON_UNIQUE;

-- 7D. 000003 Admin role multiplicity & granular permission pre-existence
SELECT id AS role_id, name, tenant_id, guard_name FROM roles WHERE LOWER(name) = 'admin';
SELECT id AS perm_id, name, guard_name FROM permissions
WHERE name IN (
  'view_operational_reports', 'view_sales_reports', 'view_profit_loss_reports',
  'view_cost_margin_reports', 'view_stock_valuation_reports',
  'view_warehouse_valuation_reports', 'view_customer_supplier_reports', 'export_custom_reports'
);
SELECT migration, batch FROM migrations ORDER BY id DESC LIMIT 20;
```
**Expected Output & Limitation:** `GROUP_CONCAT` is default max 1024 bytes (plenty for `roles` index columns). Directly audits `000003`'s single-row `value('id')` limitation when multiple `'admin'` rows exist, `permissions.display_name` presence, and `000001` FK/index compatibility.

---

## 8. Audit Area 8: Branch-Exact Lockout Diagnostic (`RoleResolutionService` + `EnsureActiveRole`)

This query simulates **every** runtime branch of `EnsureActiveRole::handle()`, `RoleResolutionService::resolveActiveStore()`, `userBelongsToStore()`, and `resolveEffectiveRole()` on the **current pre-`000001` production schema** (including detecting owners whose `null`-`tenant_id` custom role passes pre-`000001` line 231 and will lock out post-`000001`):

```sql
SELECT
  lockout_bucket,
  COUNT(*) AS active_user_count
FROM (
  SELECT
    u.id,
    CASE
      -- 1. EnsureActiveRole / Branch 1: Super Admin (always allowed pre-000001)
      WHEN COALESCE(ru.has_superadmin, 0) = 1 THEN 'ALLOW_SUPERADMIN'

      -- 2. Branch 2: Account / Store Owner (Role::ADMIN)
      WHEN COALESCE(ru.has_admin, 0) = 1 THEN
        CASE
          WHEN active_st.active_store_id IS NOT NULL
           AND active_st.active_store_owner_id <> u.id
           AND NOT (
             (COALESCE(usm.total_user_store_rows, 0) > 0 AND EXISTS (
               SELECT 1 FROM user_stores us_chk WHERE us_chk.user_id = u.id AND us_chk.store_id = active_st.active_store_id
             ))
             OR (COALESCE(usm.total_user_store_rows, 0) = 0 AND u.tenant_id IS NOT NULL AND u.tenant_id = active_st.active_store_tenant_id)
           ) THEN 'LOCKOUT_ADMIN_STORE_ROLE_MISMATCH'
          ELSE 'ALLOW_ADMIN'
        END

      -- 3a. Non-admin: No valid web role assigned -> NO_ROLE_ASSIGNED
      WHEN COALESCE(ru.valid_staff_roles, 0) = 0 THEN 'LOCKOUT_NO_ROLE_ASSIGNED'

      -- 3b. Non-admin: Active store exists, userBelongsToStore = false -> NO_STORE_MEMBERSHIP
      WHEN active_st.active_store_id IS NOT NULL
       AND active_st.active_store_owner_id <> u.id
       AND NOT (
         (COALESCE(usm.total_user_store_rows, 0) > 0 AND EXISTS (
           SELECT 1 FROM user_stores us_chk WHERE us_chk.user_id = u.id AND us_chk.store_id = active_st.active_store_id
         ))
         OR (COALESCE(usm.total_user_store_rows, 0) = 0 AND u.tenant_id IS NOT NULL AND u.tenant_id = active_st.active_store_tenant_id)
       ) THEN 'LOCKOUT_NO_STORE_MEMBERSHIP'

      -- 3c. Non-admin: Pre-000001 compatible role lookup (matches active_store.tenant_id OR empty-tenant owner rule line 231)
      WHEN COALESCE(comp.compatible_role_count, 0) = 0 THEN 'LOCKOUT_STAFF_STORE_ROLE_MISMATCH'

      -- 3d. Special Post-000001 Transition Trap: passes ONLY via pre-000001 line 231 (empty role.tenant_id + store owner) -> locks out immediately after 000001!
      WHEN COALESCE(comp.tenant_matched_role_count, 0) = 0 AND COALESCE(comp.owner_null_tenant_fallback_count, 0) > 0
        THEN 'WARNING_PASSES_PRE_000001_BREAKS_POST_000001_NULL_TENANT_ROLE'

      -- 3e. Ambiguous active store estimation caveat (multiple stores share u.tenant_id)
      WHEN COALESCE(st_cnt.matching_store_cnt, 0) > 1 THEN 'ESTIMATE_ALLOW_AMBIGUOUS_MULTI_STORE_TENANT'

      -- 3f. Selected lowest-ID single compatible role has 0 permissions (UI shows No Active Permissions Assigned)
      WHEN COALESCE(sel_perm.selected_role_perm_cnt, 0) = 0 THEN 'DEGRADED_ALLOW_ZERO_EFFECTIVE_PERMS'

      ELSE 'ALLOW_STAFF_ACTIVE'
    END AS lockout_bucket
  FROM users u
  -- Valid roles held by user (guard_name = 'web')
  LEFT JOIN (
    SELECT
      mhr.model_id,
      MAX(CASE WHEN r.name = 'superadmin' THEN 1 ELSE 0 END) AS has_superadmin,
      MAX(CASE WHEN r.name = 'admin' THEN 1 ELSE 0 END) AS has_admin,
      SUM(CASE WHEN r.name NOT IN ('superadmin', 'admin') THEN 1 ELSE 0 END) AS valid_staff_roles
    FROM model_has_roles mhr
    INNER JOIN roles r ON r.id = mhr.role_id AND r.guard_name = 'web'
    WHERE mhr.model_type = 'App\\Models\\User'
    GROUP BY mhr.model_id
  ) ru ON ru.model_id = u.id
  -- Count of stores matching u.tenant_id (checks Store::first() ambiguity)
  LEFT JOIN (
    SELECT tenant_id, COUNT(*) AS matching_store_cnt, MIN(id) AS first_store_id
    FROM stores
    WHERE tenant_id IS NOT NULL
    GROUP BY tenant_id
  ) st_cnt ON st_cnt.tenant_id = u.tenant_id
  -- Owned store fallback (only for Role::ADMIN when u.tenant_id is empty/unmatched)
  LEFT JOIN (
    SELECT user_id, MIN(id) AS first_owned_store_id
    FROM stores
    GROUP BY user_id
  ) own_st ON own_st.user_id = u.id
  -- Resolved activeStore matching RoleResolutionService::resolveActiveStore()
  LEFT JOIN stores active_st ON active_st.id = CASE
    WHEN u.tenant_id IS NOT NULL AND u.tenant_id <> '' AND st_cnt.first_store_id IS NOT NULL THEN st_cnt.first_store_id
    WHEN COALESCE(ru.has_admin, 0) = 1 THEN own_st.first_owned_store_id
    ELSE NULL
  END
  -- UserStore membership count per user
  LEFT JOIN (
    SELECT user_id, COUNT(*) AS total_user_store_rows
    FROM user_stores
    GROUP BY user_id
  ) usm ON usm.user_id = u.id
  -- Pre-000001 compatible roles per user against active_st
  LEFT JOIN (
    SELECT
      mhr.model_id,
      u2.tenant_id AS user_tenant_id,
      st_res.id AS resolved_store_id,
      st_res.tenant_id AS resolved_store_tenant_id,
      st_res.user_id AS resolved_store_owner_id,
      COUNT(DISTINCT r.id) AS compatible_role_count,
      SUM(CASE WHEN st_res.id IS NOT NULL AND r.tenant_id IS NOT NULL AND r.tenant_id <> '' AND r.tenant_id = st_res.tenant_id THEN 1 ELSE 0 END) AS tenant_matched_role_count,
      SUM(CASE WHEN (r.tenant_id IS NULL OR r.tenant_id = '') AND st_res.id IS NOT NULL AND st_res.user_id = mhr.model_id THEN 1 ELSE 0 END) AS owner_null_tenant_fallback_count,
      MIN(r.id) AS selected_single_role_id
    FROM users u2
    INNER JOIN model_has_roles mhr ON mhr.model_id = u2.id AND mhr.model_type = 'App\\Models\\User'
    INNER JOIN roles r ON r.id = mhr.role_id AND r.guard_name = 'web' AND r.name NOT IN ('superadmin', 'admin')
    LEFT JOIN (
      SELECT tenant_id, MIN(id) AS first_store_id FROM stores WHERE tenant_id IS NOT NULL GROUP BY tenant_id
    ) sc2 ON sc2.tenant_id = u2.tenant_id
    LEFT JOIN stores st_res ON st_res.id = sc2.first_store_id
    WHERE (
      (st_res.id IS NOT NULL AND r.tenant_id IS NOT NULL AND r.tenant_id <> '' AND r.tenant_id = st_res.tenant_id)
      OR ((r.tenant_id IS NULL OR r.tenant_id = '') AND st_res.id IS NOT NULL AND st_res.user_id = u2.id)
    )
    GROUP BY mhr.model_id, u2.tenant_id, st_res.id, st_res.tenant_id, st_res.user_id
  ) comp ON comp.model_id = u.id
  -- Effective permission count on the single selected lowest-ID compatible role
  LEFT JOIN (
    SELECT role_id, COUNT(*) AS selected_role_perm_cnt
    FROM role_has_permissions
    GROUP BY role_id
  ) sel_perm ON sel_perm.role_id = comp.selected_single_role_id
  WHERE u.status = 1
) sim
GROUP BY lockout_bucket
ORDER BY active_user_count DESC;
```

**Expected Output & Limitation:**
- **Exact Counts:** All buckets except `ESTIMATE_ALLOW_AMBIGUOUS_MULTI_STORE_TENANT` and `DEGRADED_ALLOW_ZERO_EFFECTIVE_PERMS` (when `comp` mixes `tenant_matched` + `owner_null_tenant` roles; pre-000001 both share the same priority tier so `MIN(r.id)` is exact!).
- **Estimate Caveat (`>1` store per `tenant_id`):** When `stores.tenant_id` matches `>1` store row, `Store::first()` depends on MySQL physical scan order rather than `MIN(id)`. Any non-zero count in `ESTIMATE_ALLOW_AMBIGUOUS_MULTI_STORE_TENANT` requires manual inspection of those tenants.
- **Post-`000001` Note:** Once `000001` has executed on production, add `AND r.is_active = 1 AND r.archived_at IS NULL` and `Priority 1 > 2 > 3 > 4` ordering (`RoleResolutionService::resolveEffectiveRole()`) if checking post-migration before P3 backfill.
