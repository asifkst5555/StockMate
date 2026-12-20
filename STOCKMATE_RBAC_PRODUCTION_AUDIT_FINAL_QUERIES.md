# STOCKMATE — PRODUCTION RBAC AUDIT FINAL QUERIES (SELECT-ONLY)

**Project:** `/Users/macminim4/Projects/StockMate_Final`  
**Compatibility:** **MySQL 5.7+ / MySQL 8.0+ / MariaDB 10.2+** (no `WITH` CTEs; `ONLY_FULL_GROUP_BY`-compliant)  
**Verified Against:** Repo migrations (`users`, `stores`, `user_stores`, `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions`, `tenants`, `migrations`), `config/permission.php`, `RoleResolutionService.php`, `EnsureActiveRole.php`  
**Policy:** Strictly `SELECT`-only, zero PII, do not execute against production without explicit authorization.

---

## 0. Mandatory Preflight (`EXACT`)

```sql
-- 0A. Engine version & sql_mode (verify NO_BACKSLASH_ESCAPES is OFF for 'App\\Models\\User')
SELECT VERSION() AS db_version, @@sql_mode AS sql_mode;

-- 0B. Polymorphic model_type discovery
SELECT 'model_has_roles' AS pivot_table, model_type, COUNT(*) AS row_count
FROM model_has_roles GROUP BY model_type
UNION ALL
SELECT 'model_has_permissions' AS pivot_table, model_type, COUNT(*) AS row_count
FROM model_has_permissions GROUP BY model_type;

-- 0C. Guard distribution across roles & permissions
SELECT 'roles' AS tbl, guard_name, COUNT(*) AS row_count FROM roles GROUP BY guard_name
UNION ALL
SELECT 'permissions' AS tbl, guard_name, COUNT(*) AS row_count FROM permissions GROUP BY guard_name;
```

---

## 1. Audit Area 1: Valid Roleless Users vs Orphaned & Duplicate Links (`EXACT`)

```sql
-- 1A. Distinct valid-role vs orphaned/non-web user classification
SELECT
  COUNT(*) AS total_users,
  SUM(CASE WHEN COALESCE(vr.distinct_valid_web_roles, 0) = 0 THEN 1 ELSE 0 END) AS true_roleless_users,
  SUM(CASE WHEN COALESCE(vr.distinct_valid_web_roles, 0) = 0 AND u.status = 1 THEN 1 ELSE 0 END) AS true_roleless_active_users,
  SUM(CASE WHEN COALESCE(vr.distinct_valid_web_roles, 0) = 0 AND COALESCE(vr.raw_orphaned_role_links, 0) > 0 THEN 1 ELSE 0 END) AS roleless_with_orphaned_links_only,
  SUM(CASE WHEN COALESCE(vr.distinct_valid_web_roles, 0) = 0 AND COALESCE(vr.distinct_non_web_roles, 0) > 0 THEN 1 ELSE 0 END) AS roleless_with_non_web_roles_only,
  SUM(CASE WHEN COALESCE(vr.distinct_valid_web_roles, 0) = 0 AND COALESCE(us.distinct_user_stores, 0) > 0 THEN 1 ELSE 0 END) AS roleless_with_user_stores,
  SUM(CASE WHEN COALESCE(vr.distinct_valid_web_roles, 0) = 0 AND COALESCE(so.owned_store_cnt, 0) > 0 THEN 1 ELSE 0 END) AS roleless_owning_stores
FROM users u
LEFT JOIN (
  SELECT
    mhr.model_id,
    COUNT(DISTINCT CASE WHEN r.id IS NOT NULL AND r.guard_name = 'web' THEN r.id END) AS distinct_valid_web_roles,
    SUM(CASE WHEN r.id IS NULL THEN 1 ELSE 0 END) AS raw_orphaned_role_links,
    COUNT(DISTINCT CASE WHEN r.id IS NOT NULL AND r.guard_name <> 'web' THEN r.id END) AS distinct_non_web_roles
  FROM model_has_roles mhr
  LEFT JOIN roles r ON r.id = mhr.role_id
  WHERE mhr.model_type = 'App\\Models\\User'
  GROUP BY mhr.model_id
) vr ON vr.model_id = u.id
LEFT JOIN (
  SELECT user_id, COUNT(DISTINCT store_id) AS distinct_user_stores
  FROM user_stores
  GROUP BY user_id
) us ON us.user_id = u.id
LEFT JOIN (
  SELECT user_id, COUNT(*) AS owned_store_cnt
  FROM stores
  GROUP BY user_id
) so ON so.user_id = u.id;

-- 1B. Duplicate pivot assignment rows (detects non-PK duplicates separately from distinct role count)
SELECT
  (SELECT COALESCE(SUM(cnt - 1), 0) FROM (
     SELECT model_id, model_type, role_id, COUNT(*) AS cnt
     FROM model_has_roles GROUP BY model_id, model_type, role_id HAVING COUNT(*) > 1
   ) dup_mhr) AS duplicate_model_has_roles_extra_rows,
  (SELECT COALESCE(SUM(cnt - 1), 0) FROM (
     SELECT model_id, model_type, permission_id, COUNT(*) AS cnt
     FROM model_has_permissions GROUP BY model_id, model_type, permission_id HAVING COUNT(*) > 1
   ) dup_mhp) AS duplicate_model_has_permissions_extra_rows,
  (SELECT COALESCE(SUM(cnt - 1), 0) FROM (
     SELECT user_id, store_id, COUNT(*) AS cnt
     FROM user_stores GROUP BY user_id, store_id HAVING COUNT(*) > 1
   ) dup_us) AS duplicate_user_stores_extra_rows;
```
**Output & Limitation:** Exact separation of true roleless accounts (`distinct_valid_web_roles = 0`) from orphaned/non-`web` links and duplicate pivot anomalies (`1B`). `Pre-000001` safe.

---

## 2. Audit Area 2: Distinct Role & Direct Permission Assignment Matrix (`EXACT`)

```sql
SELECT
  COUNT(*) AS total_users,
  SUM(CASE WHEN distinct_valid_roles = 1 AND distinct_valid_direct_perms = 0 THEN 1 ELSE 0 END) AS users_single_distinct_valid_role_only,
  SUM(CASE WHEN distinct_valid_roles > 1 AND distinct_valid_direct_perms = 0 THEN 1 ELSE 0 END) AS users_multiple_distinct_valid_roles_only,
  SUM(CASE WHEN distinct_valid_roles >= 1 AND distinct_valid_direct_perms > 0 THEN 1 ELSE 0 END) AS users_valid_role_plus_direct_perms,
  SUM(CASE WHEN distinct_valid_roles = 0 AND distinct_valid_direct_perms > 0 THEN 1 ELSE 0 END) AS users_direct_perms_only_no_valid_role,
  SUM(CASE WHEN distinct_valid_roles = 0 AND distinct_valid_direct_perms = 0 THEN 1 ELSE 0 END) AS users_neither_valid_role_nor_direct_perm,
  SUM(CASE WHEN has_admin_role = 1 AND admin_role_distinct_perms = 0 AND distinct_valid_direct_perms > 0 THEN 1 ELSE 0 END) AS admin_owners_using_direct_perm_fallback,
  SUM(CASE WHEN has_superadmin_role = 1 THEN 1 ELSE 0 END) AS superadmin_users,
  SUM(CASE WHEN raw_valid_role_rows > distinct_valid_roles THEN 1 ELSE 0 END) AS users_with_duplicate_valid_role_pivots,
  SUM(CASE WHEN raw_valid_perm_rows > distinct_valid_direct_perms THEN 1 ELSE 0 END) AS users_with_duplicate_direct_perm_pivots
FROM (
  SELECT
    u.id,
    COALESCE(ragg.distinct_valid_roles, 0) AS distinct_valid_roles,
    COALESCE(ragg.raw_valid_role_rows, 0) AS raw_valid_role_rows,
    COALESCE(ragg.has_admin_role, 0) AS has_admin_role,
    COALESCE(ragg.has_superadmin_role, 0) AS has_superadmin_role,
    COALESCE(ragg.admin_role_distinct_perms, 0) AS admin_role_distinct_perms,
    COALESCE(pagg.distinct_valid_direct_perms, 0) AS distinct_valid_direct_perms,
    COALESCE(pagg.raw_valid_perm_rows, 0) AS raw_valid_perm_rows
  FROM users u
  LEFT JOIN (
    SELECT
      mhr.model_id,
      COUNT(DISTINCT r.id) AS distinct_valid_roles,
      COUNT(*) AS raw_valid_role_rows,
      MAX(CASE WHEN r.name = 'admin' THEN 1 ELSE 0 END) AS has_admin_role,
      MAX(CASE WHEN r.name = 'superadmin' THEN 1 ELSE 0 END) AS has_superadmin_role,
      MAX(CASE WHEN r.name = 'admin' THEN COALESCE(rhp.distinct_perm_cnt, 0) ELSE 0 END) AS admin_role_distinct_perms
    FROM model_has_roles mhr
    INNER JOIN roles r ON r.id = mhr.role_id AND r.guard_name = 'web'
    LEFT JOIN (
      SELECT role_id, COUNT(DISTINCT permission_id) AS distinct_perm_cnt
      FROM role_has_permissions GROUP BY role_id
    ) rhp ON rhp.role_id = r.id
    WHERE mhr.model_type = 'App\\Models\\User'
    GROUP BY mhr.model_id
  ) ragg ON ragg.model_id = u.id
  LEFT JOIN (
    SELECT
      mhp.model_id,
      COUNT(DISTINCT p.id) AS distinct_valid_direct_perms,
      COUNT(*) AS raw_valid_perm_rows
    FROM model_has_permissions mhp
    INNER JOIN permissions p ON p.id = mhp.permission_id AND p.guard_name = 'web'
    WHERE mhp.model_type = 'App\\Models\\User'
    GROUP BY mhp.model_id
  ) pagg ON pagg.model_id = u.id
) user_acl;
```
**Output & Limitation:** Exact user-level separation; duplicate pivot rows never cause single-role users to be flagged as multi-role.

---

## 3. Audit Area 3: Structural Role Inventory vs User-Specific Runtime Compatibility

```sql
-- 3A. Structural Role Classification Only (Pre-000001; EXACT — does not claim per-user runtime compatibility)
SELECT
  CASE
    WHEN r.guard_name <> 'web' THEN 'STRUCT_NON_WEB_GUARD_ROLE'
    WHEN r.name = 'superadmin' THEN 'STRUCT_SYSTEM_SUPERADMIN'
    WHEN r.name = 'admin' AND r.tenant_id IS NULL THEN 'STRUCT_SYSTEM_ADMIN_GLOBAL'
    WHEN r.name = 'admin' AND r.tenant_id IS NOT NULL THEN 'STRUCT_SYSTEM_ADMIN_TENANT_VARIANT'
    WHEN r.tenant_id IS NULL THEN 'STRUCT_CUSTOM_NULL_TENANT'
    WHEN COALESCE(st.store_cnt, 0) = 0 THEN 'STRUCT_CUSTOM_ORPHAN_TENANT'
    WHEN st.store_cnt = 1 AND st.owner_cnt = 1 THEN 'STRUCT_CUSTOM_TENANT_SINGLE_STORE'
    ELSE 'STRUCT_CUSTOM_TENANT_MULTI_STORE'
  END AS structural_category,
  COUNT(*) AS role_count,
  COALESCE(SUM(COALESCE(asgn.distinct_users, 0)), 0) AS assigned_user_links
FROM roles r
LEFT JOIN (
  SELECT tenant_id, COUNT(DISTINCT id) AS store_cnt, COUNT(DISTINCT user_id) AS owner_cnt
  FROM stores WHERE tenant_id IS NOT NULL GROUP BY tenant_id
) st ON st.tenant_id = r.tenant_id
LEFT JOIN (
  SELECT role_id, COUNT(DISTINCT model_id) AS distinct_users
  FROM model_has_roles WHERE model_type = 'App\\Models\\User' GROUP BY role_id
) asgn ON asgn.role_id = r.id
GROUP BY structural_category
ORDER BY role_count DESC;
```

```sql
-- 3B. User-Specific Runtime Assignment Pair Compatibility (Pre-000001; MIXED Exact / Estimated for >1 store per tenant)
SELECT
  pair_compatibility,
  COUNT(*) AS distinct_user_role_pairs
FROM (
  SELECT DISTINCT
    u.id AS user_id,
    r.id AS role_id,
    CASE
      WHEN r.name = 'superadmin' THEN 'SYSTEM_SUPERADMIN_ALWAYS_ACTIVE'
      WHEN COALESCE(sys_u.has_superadmin, 0) = 1 THEN 'SUPERSEDED_BY_USER_SUPERADMIN_ROLE'
      WHEN r.name = 'admin' THEN
        CASE
          WHEN COALESCE(st_cnt.matching_store_cnt, 0) > 1 THEN 'ESTIMATE_ADMIN_AMBIGUOUS_ACTIVE_STORE'
          WHEN active_st.id IS NULL THEN 'COMPATIBLE_ADMIN_NO_ACTIVE_STORE'
          WHEN active_st.user_id = u.id THEN 'COMPATIBLE_ADMIN_OWNED_STORE'
          WHEN (COALESCE(usm.distinct_stores, 0) > 0 AND EXISTS (
            SELECT 1 FROM user_stores us_c WHERE us_c.user_id = u.id AND us_c.store_id = active_st.id
          )) OR (COALESCE(usm.distinct_stores, 0) = 0 AND u.tenant_id = active_st.tenant_id) THEN 'COMPATIBLE_ADMIN_ASSIGNED_STORE'
          ELSE 'INCOMPATIBLE_ADMIN_FOREIGN_STORE'
        END
      WHEN COALESCE(sys_u.has_admin, 0) = 1 THEN 'SUPERSEDED_BY_USER_ADMIN_ROLE'
      WHEN COALESCE(st_cnt.matching_store_cnt, 0) > 1 THEN 'ESTIMATE_STAFF_AMBIGUOUS_ACTIVE_STORE'
      WHEN active_st.id IS NULL THEN 'INCOMPATIBLE_NO_ACTIVE_STORE'
      WHEN active_st.user_id <> u.id AND NOT (
        (COALESCE(usm.distinct_stores, 0) > 0 AND EXISTS (
          SELECT 1 FROM user_stores us_c WHERE us_c.user_id = u.id AND us_c.store_id = active_st.id
        )) OR (COALESCE(usm.distinct_stores, 0) = 0 AND u.tenant_id = active_st.tenant_id)
      ) THEN 'INCOMPATIBLE_NO_STORE_MEMBERSHIP'
      WHEN r.tenant_id IS NOT NULL AND r.tenant_id <> '' AND r.tenant_id = active_st.tenant_id THEN 'COMPATIBLE_LEGACY_TENANT_ROLE'
      WHEN (r.tenant_id IS NULL OR r.tenant_id = '') AND active_st.user_id = u.id THEN 'COMPATIBLE_PRE_000001_ONLY_OWNER_NULL_TENANT'
      ELSE 'INCOMPATIBLE_STORE_ROLE_MISMATCH'
    END AS pair_compatibility
  FROM users u
  INNER JOIN model_has_roles mhr ON mhr.model_id = u.id AND mhr.model_type = 'App\\Models\\User'
  INNER JOIN roles r ON r.id = mhr.role_id AND r.guard_name = 'web'
  LEFT JOIN (
    SELECT mhr2.model_id,
           MAX(CASE WHEN r2.name = 'superadmin' THEN 1 ELSE 0 END) AS has_superadmin,
           MAX(CASE WHEN r2.name = 'admin' THEN 1 ELSE 0 END) AS has_admin
    FROM model_has_roles mhr2
    INNER JOIN roles r2 ON r2.id = mhr2.role_id AND r2.guard_name = 'web'
    WHERE mhr2.model_type = 'App\\Models\\User'
    GROUP BY mhr2.model_id
  ) sys_u ON sys_u.model_id = u.id
  LEFT JOIN (
    SELECT tenant_id, COUNT(*) AS matching_store_cnt, MIN(id) AS first_store_id
    FROM stores WHERE tenant_id IS NOT NULL GROUP BY tenant_id
  ) st_cnt ON st_cnt.tenant_id = u.tenant_id
  LEFT JOIN (
    SELECT user_id, MIN(id) AS first_owned_store_id FROM stores GROUP BY user_id
  ) own_st ON own_st.user_id = u.id
  LEFT JOIN stores active_st ON active_st.id = CASE
    WHEN u.tenant_id IS NOT NULL AND u.tenant_id <> '' AND st_cnt.first_store_id IS NOT NULL THEN st_cnt.first_store_id
    WHEN COALESCE(sys_u.has_admin, 0) = 1 THEN own_st.first_owned_store_id
    ELSE NULL
  END
  LEFT JOIN (
    SELECT user_id, COUNT(DISTINCT store_id) AS distinct_stores FROM user_stores GROUP BY user_id
  ) usm ON usm.user_id = u.id
) pairs
GROUP BY pair_compatibility
ORDER BY distinct_user_role_pairs DESC;
```

```sql
-- 3C. Post-000001 Only (run ONLY after 2026_12_20_000001): Role Precedence Tier Distribution (EXACT)
SELECT
  CASE
    WHEN r.is_active = 0 OR r.archived_at IS NOT NULL THEN 'INACTIVE_OR_ARCHIVED'
    WHEN r.name IN ('superadmin', 'admin') THEN 'SYSTEM_IDENTITY'
    WHEN r.is_system_preset = 1 THEN 'PRIORITY_4_SYSTEM_PRESET'
    WHEN r.owner_user_id IS NOT NULL AND r.store_id IS NOT NULL THEN 'PRIORITY_1_STORE_SPECIFIC'
    WHEN r.owner_user_id IS NOT NULL AND r.store_id IS NULL THEN 'PRIORITY_2_OWNER_GLOBAL'
    WHEN r.tenant_id IS NOT NULL THEN 'PRIORITY_3_LEGACY_TENANT'
    ELSE 'INCOMPATIBLE_NULL_SCOPE'
  END AS post_000001_tier,
  COUNT(*) AS role_count
FROM roles r
GROUP BY post_000001_tier;
```

---

## 4. Audit Area 4: Orphaned Assignments & FK Compatibility (`EXACT`)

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
**Output & Limitation:** Exact orphan pivot counts. Pair with `0B` to catch unexpected polymorphic `model_type` strings.

---

## 5. Audit Area 5: Duplicate Roles vs Ambiguous Ownership (Zero Store-Join Multiplication)

```sql
-- 5A-1. Exact Duplicate Roles in Current (tenant_id, name, guard_name) Space (NO store join; EXACT)
SELECT COALESCE(tenant_id, '<NULL>') AS role_tenant_id, name, guard_name, COUNT(DISTINCT id) AS dup_role_count
FROM roles
GROUP BY COALESCE(tenant_id, '<NULL>'), name, guard_name
HAVING COUNT(DISTINCT id) > 1;

-- 5A-2. Exact Verified 1:1 Store-Scope Collision Check (ONLY store_cnt = 1 AND owner_cnt = 1; EXACT)
SELECT
  st.single_owner_id AS verified_owner_user_id,
  st.single_store_id AS verified_store_id,
  r.name,
  r.guard_name,
  COUNT(DISTINCT r.id) AS exact_colliding_role_count
FROM roles r
INNER JOIN (
  SELECT tenant_id, MIN(user_id) AS single_owner_id, MIN(id) AS single_store_id
  FROM stores
  WHERE tenant_id IS NOT NULL
  GROUP BY tenant_id
  HAVING COUNT(DISTINCT id) = 1 AND COUNT(DISTINCT user_id) = 1
) st ON st.tenant_id = r.tenant_id
WHERE r.name NOT IN ('superadmin', 'admin')
GROUP BY st.single_owner_id, st.single_store_id, r.name, r.guard_name
HAVING COUNT(DISTINCT r.id) > 1;

-- 5A-3. ESTIMATED / AMBIGUOUS Collision Risk for Single-Owner Tenants with store_cnt > 1 (DOES NOT ASSUME store_scope_id = 0)
SELECT
  st.single_owner_id AS inferred_owner_user_id,
  r.tenant_id,
  st.store_cnt,
  r.name,
  r.guard_name,
  COUNT(DISTINCT r.id) AS role_count_in_ambiguous_tenant,
  'ESTIMATE_AMBIGUOUS_MULTI_STORE_SCOPE' AS certainty_label
FROM roles r
INNER JOIN (
  SELECT tenant_id, MIN(user_id) AS single_owner_id, COUNT(DISTINCT id) AS store_cnt
  FROM stores
  WHERE tenant_id IS NOT NULL
  GROUP BY tenant_id
  HAVING COUNT(DISTINCT user_id) = 1 AND COUNT(DISTINCT id) > 1
) st ON st.tenant_id = r.tenant_id
WHERE r.name NOT IN ('superadmin', 'admin')
GROUP BY st.single_owner_id, r.tenant_id, st.store_cnt, r.name, r.guard_name;

-- 5B. Ambiguous Tenant Ownership Summary (Pre-aggregated stores -> zero row multiplication; EXACT)
SELECT
  COALESCE(st.tenant_id, '<NULL>') AS tenant_id,
  st.store_cnt,
  st.owner_cnt AS distinct_owner_cnt,
  COALESCE(rc.custom_role_cnt, 0) AS custom_role_cnt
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
) rc ON rc.tenant_id = st.tenant_id
WHERE st.tenant_id IS NULL OR st.store_cnt > 1 OR st.owner_cnt > 1;

-- 5C. Cross-Tenant User Role Assignment Rows (non-system roles only; EXACT)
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
**Output & Limitation:** Never guesses `store_scope_id = 0` when `store_cnt > 1`; separates exact `1:1` collisions (`5A-2`) from ambiguous multi-store candidates (`5A-3`).

---

## 6. Audit Area 6: Owners, Non-Owner Staff & Mixed Owner/Member Multi-Store Access (`EXACT`, `ONLY_FULL_GROUP_BY`-Safe)

```sql
-- 6A. Classification & store-access footprint across ALL users with store ownership or user_stores membership
SELECT
  user_store_class,
  COUNT(*) AS user_count,
  SUM(CASE WHEN total_distinct_accessible_stores > 1 THEN 1 ELSE 0 END) AS multi_store_users,
  SUM(CASE WHEN total_distinct_accessible_stores > 1 AND has_admin = 0 AND has_superadmin = 0 THEN 1 ELSE 0 END) AS multi_store_without_admin_or_superadmin,
  SUM(CASE WHEN owned_store_cnt > 0 AND has_admin = 0 AND has_superadmin = 0 THEN 1 ELSE 0 END) AS owners_missing_admin_or_superadmin,
  SUM(CASE WHEN foreign_tenant_risk = 1 THEN 1 ELSE 0 END) AS users_whose_tenant_id_misses_accessible_stores
FROM (
  SELECT
    u.id AS user_id,
    COALESCE(own_s.owned_store_cnt, 0) AS owned_store_cnt,
    COALESCE(mem_non.member_non_owned_cnt, 0) AS member_non_owned_cnt,
    COALESCE(tot_s.total_distinct_stores, 0) AS total_distinct_accessible_stores,
    COALESCE(ra.has_admin, 0) AS has_admin,
    COALESCE(ra.has_superadmin, 0) AS has_superadmin,
    CASE
      WHEN COALESCE(own_s.owned_store_cnt, 0) > 0 AND COALESCE(mem_non.member_non_owned_cnt, 0) > 0 THEN 'MIXED_OWNER_AND_MEMBER'
      WHEN COALESCE(own_s.owned_store_cnt, 0) > 0 THEN 'PURE_OWNER'
      WHEN COALESCE(mem_non.member_non_owned_cnt, 0) > 0 THEN 'NON_OWNER_STAFF'
      ELSE 'UNASSIGNED_TO_ANY_STORE'
    END AS user_store_class,
    CASE
      WHEN u.tenant_id IS NOT NULL AND u.tenant_id <> ''
       AND COALESCE(tot_s.total_distinct_stores, 0) > 0
       AND NOT EXISTS (
         SELECT 1
         FROM (
           SELECT user_id, id AS store_id, tenant_id FROM stores
           UNION
           SELECT us.user_id, s.id AS store_id, s.tenant_id
           FROM user_stores us INNER JOIN stores s ON s.id = us.store_id
         ) all_acc
         WHERE all_acc.user_id = u.id AND all_acc.tenant_id = u.tenant_id
       ) THEN 1 ELSE 0
    END AS foreign_tenant_risk
  FROM users u
  LEFT JOIN (
    SELECT user_id, COUNT(*) AS owned_store_cnt FROM stores GROUP BY user_id
  ) own_s ON own_s.user_id = u.id
  LEFT JOIN (
    SELECT us.user_id, COUNT(DISTINCT us.store_id) AS member_non_owned_cnt
    FROM user_stores us
    INNER JOIN stores s ON s.id = us.store_id
    WHERE s.user_id <> us.user_id
    GROUP BY us.user_id
  ) mem_non ON mem_non.user_id = u.id
  LEFT JOIN (
    SELECT user_id, COUNT(DISTINCT store_id) AS total_distinct_stores
    FROM (
      SELECT user_id, id AS store_id FROM stores
      UNION
      SELECT user_id, store_id FROM user_stores
    ) ua
    GROUP BY user_id
  ) tot_s ON tot_s.user_id = u.id
  LEFT JOIN (
    SELECT
      mhr.model_id,
      MAX(CASE WHEN r.name = 'admin' AND r.guard_name = 'web' THEN 1 ELSE 0 END) AS has_admin,
      MAX(CASE WHEN r.name = 'superadmin' AND r.guard_name = 'web' THEN 1 ELSE 0 END) AS has_superadmin
    FROM model_has_roles mhr
    INNER JOIN roles r ON r.id = mhr.role_id
    WHERE mhr.model_type = 'App\\Models\\User'
    GROUP BY mhr.model_id
  ) ra ON ra.model_id = u.id
) cls
GROUP BY user_store_class;

-- 6B. Multi-store owners detail (anonymous IDs only; EXACT)
SELECT
  so.user_id AS owner_user_id,
  so.owned_store_cnt,
  COALESCE(u.status, 0) AS owner_status,
  COALESCE(ra.has_admin, 0) AS has_admin_role,
  COALESCE(ra.distinct_custom_roles, 0) AS distinct_custom_roles
FROM (
  SELECT user_id, COUNT(*) AS owned_store_cnt FROM stores GROUP BY user_id HAVING COUNT(*) > 1
) so
LEFT JOIN users u ON u.id = so.user_id
LEFT JOIN (
  SELECT
    mhr.model_id,
    MAX(CASE WHEN r.name = 'admin' AND r.guard_name = 'web' THEN 1 ELSE 0 END) AS has_admin,
    COUNT(DISTINCT CASE WHEN r.name NOT IN ('admin', 'superadmin') AND r.guard_name = 'web' THEN r.id END) AS distinct_custom_roles
  FROM model_has_roles mhr
  INNER JOIN roles r ON r.id = mhr.role_id
  WHERE mhr.model_type = 'App\\Models\\User'
  GROUP BY mhr.model_id
) ra ON ra.model_id = so.user_id;
```
**Output & Limitation:** Accurately preserves total accessible stores for `MIXED_OWNER_AND_MEMBER`, `PURE_OWNER`, and `NON_OWNER_STAFF` without `ONLY_FULL_GROUP_BY` violations.

---

## 7. Audit Area 7: P0 Migration Source & Schema Readiness Checks (`EXACT`)

```sql
-- 7A. Engine, version, row_format, JSON & VIRTUAL column readiness
SELECT VERSION() AS db_version;
SELECT TABLE_NAME, ENGINE, ROW_FORMAT, TABLE_COLLATION
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN ('users', 'stores', 'roles', 'permissions', 'role_has_permissions', 'rbac_audit_logs');

-- 7B. Exact column types & lengths against 2026_12_20_000001 / 000003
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

-- 7C. Existing indexes on roles (checks partial-migration or duplicate index name collisions)
SELECT INDEX_NAME, NON_UNIQUE, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS columns_list
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'roles'
GROUP BY INDEX_NAME, NON_UNIQUE;

-- 7D. 2026_12_20_000003 Admin role multiplicity, guard_name, and report permission state
SELECT id AS role_id, name, tenant_id, guard_name FROM roles WHERE LOWER(name) = 'admin';
SELECT id AS perm_id, name, guard_name FROM permissions
WHERE name IN (
  'view_operational_reports', 'view_sales_reports', 'view_profit_loss_reports',
  'view_cost_margin_reports', 'view_stock_valuation_reports',
  'view_warehouse_valuation_reports', 'view_customer_supplier_reports', 'export_custom_reports'
);
SELECT migration, batch FROM migrations ORDER BY id DESC LIMIT 20;
```

---

## 8. Audit Area 8: Branch-Exact Lockout Simulation (`EnsureActiveRole` + `RoleResolutionService`)

### 8.1 Pre-`000001` Schema Simulation (`8A-Pre`, Safe Before Running Migrations)

```sql
SELECT
  lockout_bucket,
  bucket_certainty,
  COUNT(*) AS active_user_count
FROM (
  SELECT
    u.id,
    CASE
      -- Ambiguous multi-store tenant check comes BEFORE any active_st-dependent check (Store::first() is unordered!)
      WHEN COALESCE(ru.has_superadmin, 0) = 1 THEN 'ALLOW_SUPERADMIN'
      WHEN COALESCE(ru.has_admin, 0) = 0 AND COALESCE(ru.valid_staff_roles, 0) = 0 THEN 'LOCKOUT_NO_ROLE_ASSIGNED'
      WHEN u.tenant_id IS NOT NULL AND u.tenant_id <> '' AND COALESCE(st_cnt.matching_store_cnt, 0) > 1
        THEN 'ESTIMATE_AMBIGUOUS_ACTIVE_STORE'

      -- Branch 2: Admin owner (activeStore is now deterministic: 0 or 1 row)
      WHEN COALESCE(ru.has_admin, 0) = 1 THEN
        CASE
          WHEN active_st.id IS NOT NULL
           AND active_st.user_id <> u.id
           AND NOT (
             (COALESCE(usm.distinct_stores, 0) > 0 AND EXISTS (
               SELECT 1 FROM user_stores us_chk WHERE us_chk.user_id = u.id AND us_chk.store_id = active_st.id
             ))
             OR (COALESCE(usm.distinct_stores, 0) = 0 AND u.tenant_id IS NOT NULL AND u.tenant_id = active_st.tenant_id)
           ) THEN 'LOCKOUT_ADMIN_STORE_ROLE_MISMATCH'
          ELSE 'ALLOW_ADMIN'
        END

      -- Branch 3b: Non-admin userBelongsToStore check
      WHEN active_st.id IS NOT NULL
       AND active_st.user_id <> u.id
       AND NOT (
         (COALESCE(usm.distinct_stores, 0) > 0 AND EXISTS (
           SELECT 1 FROM user_stores us_chk WHERE us_chk.user_id = u.id AND us_chk.store_id = active_st.id
         ))
         OR (COALESCE(usm.distinct_stores, 0) = 0 AND u.tenant_id IS NOT NULL AND u.tenant_id = active_st.tenant_id)
       ) THEN 'LOCKOUT_NO_STORE_MEMBERSHIP'

      -- Branch 3c: Compatible pre-000001 staff role lookup
      WHEN COALESCE(comp.compatible_role_count, 0) = 0 THEN 'LOCKOUT_STAFF_STORE_ROLE_MISMATCH'

      -- Transition warning: relies solely on pre-000001 empty role.tenant_id + store owner rule (breaks after 000001!)
      WHEN COALESCE(comp.tenant_matched_role_count, 0) = 0 AND COALESCE(comp.owner_null_tenant_fallback_count, 0) > 0
        THEN 'WARNING_PRE_000001_PASS_BREAKS_POST_000001'

      -- Selected single lowest-ID compatible role has zero permissions
      WHEN COALESCE(sel_perm.distinct_perm_cnt, 0) = 0 THEN 'DEGRADED_ALLOW_ZERO_EFFECTIVE_PERMS'

      ELSE 'ALLOW_STAFF_ACTIVE'
    END AS lockout_bucket,
    CASE
      WHEN COALESCE(ru.has_superadmin, 0) = 0
       AND (COALESCE(ru.has_admin, 0) = 1 OR COALESCE(ru.valid_staff_roles, 0) > 0)
       AND u.tenant_id IS NOT NULL AND u.tenant_id <> '' AND COALESCE(st_cnt.matching_store_cnt, 0) > 1
        THEN 'ESTIMATE'
      ELSE 'EXACT'
    END AS bucket_certainty
  FROM users u
  LEFT JOIN (
    SELECT
      mhr.model_id,
      MAX(CASE WHEN r.name = 'superadmin' THEN 1 ELSE 0 END) AS has_superadmin,
      MAX(CASE WHEN r.name = 'admin' THEN 1 ELSE 0 END) AS has_admin,
      COUNT(DISTINCT CASE WHEN r.name NOT IN ('superadmin', 'admin') THEN r.id END) AS valid_staff_roles
    FROM model_has_roles mhr
    INNER JOIN roles r ON r.id = mhr.role_id AND r.guard_name = 'web'
    WHERE mhr.model_type = 'App\\Models\\User'
    GROUP BY mhr.model_id
  ) ru ON ru.model_id = u.id
  LEFT JOIN (
    SELECT tenant_id, COUNT(*) AS matching_store_cnt, MIN(id) AS single_store_id
    FROM stores WHERE tenant_id IS NOT NULL GROUP BY tenant_id
  ) st_cnt ON st_cnt.tenant_id = u.tenant_id
  LEFT JOIN (
    SELECT user_id, MIN(id) AS first_owned_store_id FROM stores GROUP BY user_id
  ) own_st ON own_st.user_id = u.id
  LEFT JOIN stores active_st ON active_st.id = CASE
    WHEN u.tenant_id IS NOT NULL AND u.tenant_id <> '' AND st_cnt.matching_store_cnt = 1 THEN st_cnt.single_store_id
    WHEN COALESCE(ru.has_admin, 0) = 1 THEN own_st.first_owned_store_id
    ELSE NULL
  END
  LEFT JOIN (
    SELECT user_id, COUNT(DISTINCT store_id) AS distinct_stores FROM user_stores GROUP BY user_id
  ) usm ON usm.user_id = u.id
  LEFT JOIN (
    SELECT
      mhr.model_id,
      COUNT(DISTINCT r.id) AS compatible_role_count,
      SUM(CASE WHEN st_res.id IS NOT NULL AND r.tenant_id IS NOT NULL AND r.tenant_id <> '' AND r.tenant_id = st_res.tenant_id THEN 1 ELSE 0 END) AS tenant_matched_role_count,
      SUM(CASE WHEN (r.tenant_id IS NULL OR r.tenant_id = '') AND st_res.id IS NOT NULL AND st_res.user_id = u2.id THEN 1 ELSE 0 END) AS owner_null_tenant_fallback_count,
      MIN(r.id) AS selected_single_role_id
    FROM users u2
    INNER JOIN model_has_roles mhr ON mhr.model_id = u2.id AND mhr.model_type = 'App\\Models\\User'
    INNER JOIN roles r ON r.id = mhr.role_id AND r.guard_name = 'web' AND r.name NOT IN ('superadmin', 'admin')
    INNER JOIN (
      SELECT tenant_id, MIN(id) AS single_store_id
      FROM stores WHERE tenant_id IS NOT NULL GROUP BY tenant_id HAVING COUNT(*) = 1
    ) sc2 ON sc2.tenant_id = u2.tenant_id
    INNER JOIN stores st_res ON st_res.id = sc2.single_store_id
    WHERE (
      (r.tenant_id IS NOT NULL AND r.tenant_id <> '' AND r.tenant_id = st_res.tenant_id)
      OR ((r.tenant_id IS NULL OR r.tenant_id = '') AND st_res.user_id = u2.id)
    )
    GROUP BY mhr.model_id
  ) comp ON comp.model_id = u.id
  LEFT JOIN (
    SELECT role_id, COUNT(DISTINCT permission_id) AS distinct_perm_cnt
    FROM role_has_permissions GROUP BY role_id
  ) sel_perm ON sel_perm.role_id = comp.selected_single_role_id
  WHERE u.status = 1
) sim
GROUP BY lockout_bucket, bucket_certainty
ORDER BY active_user_count DESC;
```

### 8.2 Post-`000001` Schema Simulation (`8A-Post`, Run ONLY After `2026_12_20_000001` Migrates)

Includes `is_active`, `archived_at`, `owner_user_id`, `store_id`, `is_system_preset`, exact `EnsureActiveRole` vs `resolveEffectiveRole()` `superadmin` inactive detection, and exact **Priority 1 > 2 > 3 > 4 + lowest `r.id`** tie-breaking:

```sql
SELECT
  lockout_bucket,
  bucket_certainty,
  COUNT(*) AS active_user_count
FROM (
  SELECT
    u.id,
    CASE
      -- EnsureActiveRole bypasses on $user->hasRole('superadmin') while resolveEffectiveRole checks isRoleActive()
      WHEN COALESCE(ru.active_superadmin_cnt, 0) > 0 THEN 'ALLOW_SUPERADMIN'
      WHEN COALESCE(ru.any_superadmin_cnt, 0) > 0 AND COALESCE(ru.active_superadmin_cnt, 0) = 0
        THEN 'WARNING_INACTIVE_SUPERADMIN_BYPASSED_IN_MIDDLEWARE_BLOCKED_IN_CONFIG'
      WHEN COALESCE(ru.any_admin_cnt, 0) = 0 AND COALESCE(ru.any_staff_cnt, 0) = 0 THEN 'LOCKOUT_NO_ROLE_ASSIGNED'
      WHEN u.tenant_id IS NOT NULL AND u.tenant_id <> '' AND COALESCE(st_cnt.matching_store_cnt, 0) > 1
        THEN 'ESTIMATE_AMBIGUOUS_ACTIVE_STORE'
      WHEN COALESCE(ru.active_admin_cnt, 0) > 0 THEN
        CASE
          WHEN active_st.id IS NOT NULL
           AND active_st.user_id <> u.id
           AND NOT (
             (COALESCE(usm.distinct_stores, 0) > 0 AND EXISTS (
               SELECT 1 FROM user_stores us_chk WHERE us_chk.user_id = u.id AND us_chk.store_id = active_st.id
             ))
             OR (COALESCE(usm.distinct_stores, 0) = 0 AND u.tenant_id IS NOT NULL AND u.tenant_id = active_st.tenant_id)
           ) THEN 'LOCKOUT_ADMIN_STORE_ROLE_MISMATCH'
          ELSE 'ALLOW_ADMIN'
        END
      WHEN COALESCE(ru.any_admin_cnt, 0) > 0 AND COALESCE(ru.active_admin_cnt, 0) = 0 AND COALESCE(ru.any_staff_cnt, 0) = 0
        THEN 'LOCKOUT_ROLE_INACTIVE'
      WHEN active_st.id IS NOT NULL
       AND active_st.user_id <> u.id
       AND NOT (
         (COALESCE(usm.distinct_stores, 0) > 0 AND EXISTS (
           SELECT 1 FROM user_stores us_chk WHERE us_chk.user_id = u.id AND us_chk.store_id = active_st.id
         ))
         OR (COALESCE(usm.distinct_stores, 0) = 0 AND u.tenant_id IS NOT NULL AND u.tenant_id = active_st.tenant_id)
       ) THEN 'LOCKOUT_NO_STORE_MEMBERSHIP'
      WHEN COALESCE(ru.active_staff_cnt, 0) = 0 THEN 'LOCKOUT_ROLE_INACTIVE'
      WHEN COALESCE(comp.compatible_role_count, 0) = 0 THEN 'LOCKOUT_STAFF_STORE_ROLE_MISMATCH'
      WHEN COALESCE(sel_perm.distinct_perm_cnt, 0) = 0 THEN 'DEGRADED_ALLOW_ZERO_EFFECTIVE_PERMS'
      ELSE 'ALLOW_STAFF_ACTIVE'
    END AS lockout_bucket,
    CASE
      WHEN COALESCE(ru.active_superadmin_cnt, 0) = 0
       AND (COALESCE(ru.any_admin_cnt, 0) > 0 OR COALESCE(ru.any_staff_cnt, 0) > 0)
       AND u.tenant_id IS NOT NULL AND u.tenant_id <> '' AND COALESCE(st_cnt.matching_store_cnt, 0) > 1
        THEN 'ESTIMATE'
      ELSE 'EXACT'
    END AS bucket_certainty
  FROM users u
  LEFT JOIN (
    SELECT
      mhr.model_id,
      MAX(CASE WHEN r.name = 'superadmin' THEN 1 ELSE 0 END) AS any_superadmin_cnt,
      MAX(CASE WHEN r.name = 'superadmin' AND r.is_active = 1 AND r.archived_at IS NULL THEN 1 ELSE 0 END) AS active_superadmin_cnt,
      MAX(CASE WHEN r.name = 'admin' THEN 1 ELSE 0 END) AS any_admin_cnt,
      MAX(CASE WHEN r.name = 'admin' AND r.is_active = 1 AND r.archived_at IS NULL THEN 1 ELSE 0 END) AS active_admin_cnt,
      COUNT(DISTINCT CASE WHEN r.name NOT IN ('superadmin', 'admin') THEN r.id END) AS any_staff_cnt,
      COUNT(DISTINCT CASE WHEN r.name NOT IN ('superadmin', 'admin') AND r.is_active = 1 AND r.archived_at IS NULL THEN r.id END) AS active_staff_cnt
    FROM model_has_roles mhr
    INNER JOIN roles r ON r.id = mhr.role_id AND r.guard_name = 'web'
    WHERE mhr.model_type = 'App\\Models\\User'
    GROUP BY mhr.model_id
  ) ru ON ru.model_id = u.id
  LEFT JOIN (
    SELECT tenant_id, COUNT(*) AS matching_store_cnt, MIN(id) AS single_store_id
    FROM stores WHERE tenant_id IS NOT NULL GROUP BY tenant_id
  ) st_cnt ON st_cnt.tenant_id = u.tenant_id
  LEFT JOIN (
    SELECT user_id, MIN(id) AS first_owned_store_id FROM stores GROUP BY user_id
  ) own_st ON own_st.user_id = u.id
  LEFT JOIN stores active_st ON active_st.id = CASE
    WHEN u.tenant_id IS NOT NULL AND u.tenant_id <> '' AND st_cnt.matching_store_cnt = 1 THEN st_cnt.single_store_id
    WHEN COALESCE(ru.active_admin_cnt, 0) > 0 THEN own_st.first_owned_store_id
    ELSE NULL
  END
  LEFT JOIN (
    SELECT user_id, COUNT(DISTINCT store_id) AS distinct_stores FROM user_stores GROUP BY user_id
  ) usm ON usm.user_id = u.id
  LEFT JOIN (
    SELECT
      mhr.model_id,
      COUNT(DISTINCT r.id) AS compatible_role_count,
      CAST(SUBSTRING_INDEX(MIN(CONCAT(
        CASE
          WHEN r.owner_user_id IS NOT NULL AND st_res.id IS NOT NULL AND r.store_id = st_res.id THEN '1'
          WHEN r.owner_user_id IS NOT NULL AND r.store_id IS NULL THEN '2'
          WHEN r.is_system_preset = 1 THEN '4'
          ELSE '3'
        END,
        '_',
        LPAD(CAST(r.id AS CHAR), 10, '0')
      )), '_', -1) AS UNSIGNED) AS selected_single_role_id
    FROM users u2
    INNER JOIN model_has_roles mhr ON mhr.model_id = u2.id AND mhr.model_type = 'App\\Models\\User'
    INNER JOIN roles r ON r.id = mhr.role_id
      AND r.guard_name = 'web'
      AND r.is_active = 1
      AND r.archived_at IS NULL
      AND r.name NOT IN ('superadmin', 'admin')
    LEFT JOIN (
      SELECT tenant_id, MIN(id) AS single_store_id
      FROM stores WHERE tenant_id IS NOT NULL GROUP BY tenant_id HAVING COUNT(*) = 1
    ) sc2 ON sc2.tenant_id = u2.tenant_id
    LEFT JOIN stores st_res ON st_res.id = sc2.single_store_id
    WHERE (
      -- Priority 4: System preset (compatible when active_store IS NULL or userBelongsToStore already verified outside)
      r.is_system_preset = 1
      -- Priority 1 & 2: Owner-scoped custom role
      OR (
        r.owner_user_id IS NOT NULL
        AND st_res.id IS NOT NULL
        AND st_res.user_id = r.owner_user_id
        AND (r.store_id IS NULL OR r.store_id = st_res.id)
      )
      -- Priority 3: Legacy un-backfilled tenant custom role (no pre-000001 empty-tenant fallback once 000001 columns exist)
      OR (
        r.owner_user_id IS NULL
        AND COALESCE(r.is_system_preset, 0) = 0
        AND st_res.id IS NOT NULL
        AND r.tenant_id IS NOT NULL AND r.tenant_id <> ''
        AND r.tenant_id = st_res.tenant_id
      )
    )
    GROUP BY mhr.model_id
  ) comp ON comp.model_id = u.id
  LEFT JOIN (
    SELECT role_id, COUNT(DISTINCT permission_id) AS distinct_perm_cnt
    FROM role_has_permissions GROUP BY role_id
  ) sel_perm ON sel_perm.role_id = comp.selected_single_role_id
  WHERE u.status = 1
) sim
GROUP BY lockout_bucket, bucket_certainty
ORDER BY active_user_count DESC;
```

### 8.3 Companion Diagnostic: Non-Determinism & Duplicate Pivot Detector (`8B`, `EXACT`)

```sql
SELECT
  (SELECT COUNT(*) FROM (SELECT tenant_id FROM stores WHERE tenant_id IS NOT NULL GROUP BY tenant_id HAVING COUNT(*) > 1) amb_t) AS ambiguous_multi_store_tenants,
  (SELECT COUNT(*) FROM (SELECT user_id, store_id FROM user_stores GROUP BY user_id, store_id HAVING COUNT(*) > 1) dup_us) AS duplicate_user_store_pairs,
  (SELECT COUNT(*) FROM (SELECT model_id, model_type, role_id FROM model_has_roles GROUP BY model_id, model_type, role_id HAVING COUNT(*) > 1) dup_mhr) AS duplicate_model_role_pairs;
```
**Limitations:**
- `8A-Pre` and `8A-Post` mark every active user whose `u.tenant_id` matches `>1` store row as `ESTIMATE_AMBIGUOUS_ACTIVE_STORE` (`bucket_certainty = 'ESTIMATE'`) rather than fabricating an exact count from `MIN(id)`.
- Neither query returns PII (`users.id` is aggregated strictly into counts).
