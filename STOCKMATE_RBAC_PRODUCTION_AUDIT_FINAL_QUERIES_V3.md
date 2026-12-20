# STOCKMATE — PRODUCTION RBAC AUDIT FINAL QUERIES V3 (SELECT-ONLY)

**Project:** `/Users/macminim4/Projects/StockMate_Final`  
**Branch:** `fix/profit-calculation-and-user-role`  
**Baseline HEAD:** `69d79b7d579c14450138bf62db176d45f99558bf`  
**Compatibility Target:** **MySQL 8.0.46 (Verified Disposable Execution)**; statically compatible with **MySQL 5.7+ / MariaDB 10.2+** *(unavailable locally — marked `NOT TESTED`)*  
**Policy:** Strictly `SELECT`-only, zero PII, do not execute against production without explicit authorization.

---

## V3 Precision Update Summary (Relative to V2)
- **Area 1A (`roleless_with_orphaned_links_only` Fix):** Replaced overlapping `> 0` filters with **4 strictly mutually exclusive** subcategories partitioning `true_roleless_users` (`distinct_valid_web_roles = 0`), separating genuine orphan-only users (`raw_orphaned_role_links > 0 AND distinct_non_web_roles = 0`), non-`web`-only users (`raw_orphaned_role_links = 0 AND distinct_non_web_roles > 0`), users holding **both** (`raw_orphaned_role_links > 0 AND distinct_non_web_roles > 0`), and completely unlinked users (`raw_orphaned_role_links = 0 AND distinct_non_web_roles = 0`).
- **Executed Verification:** Every query (`0A–8B`) was executed against isolated synthetic disposable MySQL `8.0.46` databases (`rbac_v3_verify_pre_tmp` & `rbac_v3_verify_post_tmp`) with strict `ONLY_FULL_GROUP_BY` enabled; both temporary databases were dropped cleanly after verification.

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

## 1. Audit Area 1: Mutually Exclusive Roleless Breakdown vs Orphaned, Non-Web & Duplicate Links (`EXACT`)

### Category Definitions (Mutually Exclusive Subcategories of `true_roleless_users`)
Let `distinct_valid_web_roles = COUNT(DISTINCT r.id)` where `r.id IS NOT NULL AND r.guard_name = 'web'` for `model_type = 'App\Models\User'`:
1. **`roleless_no_role_links_at_all`:** `distinct_valid_web_roles = 0`, `raw_orphaned_role_links = 0`, `distinct_non_web_roles = 0` (includes users with zero rows in `model_has_roles` for `'App\Models\User'`; excludes anyone with an orphan or non-`web` role).
2. **`roleless_orphaned_links_only`:** `distinct_valid_web_roles = 0`, `raw_orphaned_role_links > 0`, `distinct_non_web_roles = 0` (includes ONLY users whose `model_has_roles` rows point solely to missing `roles.id`; excludes anyone with any valid `web` or non-`web` role).
3. **`roleless_non_web_roles_only`:** `distinct_valid_web_roles = 0`, `raw_orphaned_role_links = 0`, `distinct_non_web_roles > 0` (includes ONLY users holding non-`web` roles with zero orphaned links; excludes anyone with orphaned links or `web` roles).
4. **`roleless_both_orphaned_and_non_web`:** `distinct_valid_web_roles = 0`, `raw_orphaned_role_links > 0`, `distinct_non_web_roles > 0` (users holding BOTH at least one orphaned link AND at least one non-`web` role, with zero valid `web` roles).

*(Invariant: `roleless_no_role_links_at_all + roleless_orphaned_links_only + roleless_non_web_roles_only + roleless_both_orphaned_and_non_web = true_roleless_users`.)*

```sql
-- 1A. Distinct valid-role vs mutually exclusive roleless subcategories
SELECT
  COUNT(*) AS total_users,
  SUM(CASE WHEN COALESCE(vr.distinct_valid_web_roles, 0) = 0 THEN 1 ELSE 0 END) AS true_roleless_users,
  SUM(CASE WHEN COALESCE(vr.distinct_valid_web_roles, 0) = 0
            AND COALESCE(vr.raw_orphaned_role_links, 0) = 0
            AND COALESCE(vr.distinct_non_web_roles, 0) = 0 THEN 1 ELSE 0 END) AS roleless_no_role_links_at_all,
  SUM(CASE WHEN COALESCE(vr.distinct_valid_web_roles, 0) = 0
            AND COALESCE(vr.raw_orphaned_role_links, 0) > 0
            AND COALESCE(vr.distinct_non_web_roles, 0) = 0 THEN 1 ELSE 0 END) AS roleless_orphaned_links_only,
  SUM(CASE WHEN COALESCE(vr.distinct_valid_web_roles, 0) = 0
            AND COALESCE(vr.raw_orphaned_role_links, 0) = 0
            AND COALESCE(vr.distinct_non_web_roles, 0) > 0 THEN 1 ELSE 0 END) AS roleless_non_web_roles_only,
  SUM(CASE WHEN COALESCE(vr.distinct_valid_web_roles, 0) = 0
            AND COALESCE(vr.raw_orphaned_role_links, 0) > 0
            AND COALESCE(vr.distinct_non_web_roles, 0) > 0 THEN 1 ELSE 0 END) AS roleless_both_orphaned_and_non_web,
  SUM(CASE WHEN COALESCE(vr.distinct_valid_web_roles, 0) = 0 AND u.status = 1 THEN 1 ELSE 0 END) AS true_roleless_active_users,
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

-- 1B. Duplicate pivot rows detected separately from distinct role count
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

---

## 2. Audit Area 2: Distinct Role & Direct Permission Matrix (`EXACT`)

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

---

## 3. Audit Area 3: Structural Role Inventory vs User-Specific Runtime Compatibility

```sql
-- 3A. Structural Role Classification Only (Pre-000001; EXACT)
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

-- 3B. User-Specific Runtime Assignment Pair Compatibility (Pre-000001; EXACT except AMBIGUOUS_ACTIVE_STORE)
SELECT
  pair_compatibility,
  CASE WHEN pair_compatibility LIKE 'ESTIMATE_%' THEN 'ESTIMATE' ELSE 'EXACT' END AS certainty,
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
          WHEN u.tenant_id IS NOT NULL AND u.tenant_id <> '' AND COALESCE(st_cnt.matching_store_cnt, 0) > 1
            THEN 'ESTIMATE_ADMIN_AMBIGUOUS_ACTIVE_STORE'
          WHEN active_st.id IS NULL THEN 'COMPATIBLE_ADMIN_NO_ACTIVE_STORE'
          WHEN active_st.user_id = u.id THEN 'COMPATIBLE_ADMIN_OWNED_STORE'
          WHEN (COALESCE(usm.distinct_stores, 0) > 0 AND EXISTS (
            SELECT 1 FROM user_stores us_c WHERE us_c.user_id = u.id AND us_c.store_id = active_st.id
          )) OR (COALESCE(usm.distinct_stores, 0) = 0 AND u.tenant_id IS NOT NULL AND u.tenant_id = active_st.tenant_id)
            THEN 'COMPATIBLE_ADMIN_ASSIGNED_STORE'
          ELSE 'INCOMPATIBLE_ADMIN_FOREIGN_STORE'
        END
      WHEN COALESCE(sys_u.has_admin, 0) = 1 THEN 'SUPERSEDED_BY_USER_ADMIN_ROLE'
      WHEN u.tenant_id IS NOT NULL AND u.tenant_id <> '' AND COALESCE(st_cnt.matching_store_cnt, 0) > 1
        THEN 'ESTIMATE_STAFF_AMBIGUOUS_ACTIVE_STORE'
      WHEN active_st.id IS NULL THEN 'INCOMPATIBLE_NO_ACTIVE_STORE'
      WHEN active_st.user_id <> u.id AND NOT (
        (COALESCE(usm.distinct_stores, 0) > 0 AND EXISTS (
          SELECT 1 FROM user_stores us_c WHERE us_c.user_id = u.id AND us_c.store_id = active_st.id
        )) OR (COALESCE(usm.distinct_stores, 0) = 0 AND u.tenant_id IS NOT NULL AND u.tenant_id = active_st.tenant_id)
      ) THEN 'INCOMPATIBLE_NO_STORE_MEMBERSHIP'
      WHEN r.tenant_id IS NOT NULL AND r.tenant_id <> '' AND r.tenant_id = active_st.tenant_id
        THEN 'COMPATIBLE_LEGACY_TENANT_ROLE'
      WHEN (r.tenant_id IS NULL OR r.tenant_id = '') AND active_st.user_id = u.id
        THEN 'COMPATIBLE_PRE_000001_ONLY_OWNER_NULL_TENANT'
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
    SELECT tenant_id, COUNT(*) AS matching_store_cnt, MIN(id) AS single_store_id
    FROM stores WHERE tenant_id IS NOT NULL GROUP BY tenant_id
  ) st_cnt ON st_cnt.tenant_id = u.tenant_id
  LEFT JOIN (
    SELECT user_id, MIN(id) AS first_owned_store_id FROM stores GROUP BY user_id
  ) own_st ON own_st.user_id = u.id
  LEFT JOIN stores active_st ON active_st.id = CASE
    WHEN u.tenant_id IS NOT NULL AND u.tenant_id <> '' AND COALESCE(st_cnt.matching_store_cnt, 0) = 1 THEN st_cnt.single_store_id
    WHEN (u.tenant_id IS NULL OR u.tenant_id = '' OR COALESCE(st_cnt.matching_store_cnt, 0) = 0)
         AND COALESCE(sys_u.has_admin, 0) = 1 THEN own_st.first_owned_store_id
    ELSE NULL
  END
  LEFT JOIN (
    SELECT user_id, COUNT(DISTINCT store_id) AS distinct_stores FROM user_stores GROUP BY user_id
  ) usm ON usm.user_id = u.id
) pairs
GROUP BY pair_compatibility, certainty
ORDER BY distinct_user_role_pairs DESC;

-- 3C. Post-000001 Only: Role Precedence Tier Structural Distribution (EXACT)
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

---

## 5. Audit Area 5: Duplicate Roles vs Ambiguous Ownership (Zero Store-Join Multiplication)

```sql
-- 5A-1. Exact Duplicate Roles in Current (tenant_id, name, guard_name) Space (NO store join; EXACT)
SELECT COALESCE(tenant_id, '<NULL>') AS role_tenant_id, name, guard_name, COUNT(DISTINCT id) AS dup_role_count
FROM roles
GROUP BY COALESCE(tenant_id, '<NULL>'), name, guard_name
HAVING COUNT(DISTINCT id) > 1;

-- 5A-2. Exact Verified 1:1 Store-Scope Collisions ONLY (store_cnt = 1 AND owner_cnt = 1; EXACT)
SELECT
  st.single_owner_id AS verified_owner_user_id,
  st.single_store_id AS verified_store_id,
  r.name,
  r.guard_name,
  COUNT(DISTINCT r.id) AS exact_colliding_role_count
FROM roles r
INNER JOIN (
  SELECT tenant_id, MIN(user_id) AS single_owner_id, MIN(id) AS single_store_id
  FROM stores WHERE tenant_id IS NOT NULL
  GROUP BY tenant_id HAVING COUNT(DISTINCT id) = 1 AND COUNT(DISTINCT user_id) = 1
) st ON st.tenant_id = r.tenant_id
WHERE r.name NOT IN ('superadmin', 'admin')
GROUP BY st.single_owner_id, st.single_store_id, r.name, r.guard_name
HAVING COUNT(DISTINCT r.id) > 1;

-- 5A-3. Separate Ambiguous Multi-Store Scope Report (store_cnt > 1; DOES NOT INFER store_scope_id; ESTIMATE)
SELECT
  st.single_owner_id AS inferred_owner_user_id,
  r.tenant_id,
  st.store_cnt,
  r.name,
  r.guard_name,
  COUNT(DISTINCT r.id) AS role_count_in_multi_store_tenant,
  'ESTIMATE_AMBIGUOUS_STORE_SCOPE_DO_NOT_ASSUME_OWNER_GLOBAL' AS certainty_label
FROM roles r
INNER JOIN (
  SELECT tenant_id, MIN(user_id) AS single_owner_id, COUNT(DISTINCT id) AS store_cnt
  FROM stores WHERE tenant_id IS NOT NULL
  GROUP BY tenant_id HAVING COUNT(DISTINCT user_id) = 1 AND COUNT(DISTINCT id) > 1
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
  FROM stores GROUP BY tenant_id
) st
LEFT JOIN (
  SELECT tenant_id, COUNT(DISTINCT id) AS custom_role_cnt
  FROM roles WHERE name NOT IN ('superadmin', 'admin') GROUP BY tenant_id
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

---

## 6. Audit Area 6: Owners, Non-Owner Staff & Mixed Owner/Member Multi-Store Access (`EXACT`, `ONLY_FULL_GROUP_BY`-Safe)

```sql
-- 6A. Complete user store-footprint classification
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
  LEFT JOIN (SELECT user_id, COUNT(*) AS owned_store_cnt FROM stores GROUP BY user_id) own_s ON own_s.user_id = u.id
  LEFT JOIN (
    SELECT us.user_id, COUNT(DISTINCT us.store_id) AS member_non_owned_cnt
    FROM user_stores us INNER JOIN stores s ON s.id = us.store_id
    WHERE s.user_id <> us.user_id GROUP BY us.user_id
  ) mem_non ON mem_non.user_id = u.id
  LEFT JOIN (
    SELECT user_id, COUNT(DISTINCT store_id) AS total_distinct_stores
    FROM (SELECT user_id, id AS store_id FROM stores UNION SELECT user_id, store_id FROM user_stores) ua
    GROUP BY user_id
  ) tot_s ON tot_s.user_id = u.id
  LEFT JOIN (
    SELECT mhr.model_id,
      MAX(CASE WHEN r.name = 'admin' AND r.guard_name = 'web' THEN 1 ELSE 0 END) AS has_admin,
      MAX(CASE WHEN r.name = 'superadmin' AND r.guard_name = 'web' THEN 1 ELSE 0 END) AS has_superadmin
    FROM model_has_roles mhr INNER JOIN roles r ON r.id = mhr.role_id
    WHERE mhr.model_type = 'App\\Models\\User' GROUP BY mhr.model_id
  ) ra ON ra.model_id = u.id
) cls
GROUP BY user_store_class;

-- 6B. Multi-store owners & mixed owner/member detail (anonymous IDs only; EXACT)
SELECT
  acc.user_id,
  COALESCE(own_s.owned_store_cnt, 0) AS owned_store_cnt,
  COALESCE(mem_all.member_store_cnt, 0) AS member_store_cnt,
  acc.total_distinct_stores,
  COALESCE(u.status, 0) AS user_status,
  COALESCE(ra.has_admin, 0) AS has_admin_role,
  COALESCE(ra.has_superadmin, 0) AS has_superadmin_role,
  COALESCE(ra.distinct_custom_roles, 0) AS distinct_custom_roles
FROM (
  SELECT user_id, COUNT(DISTINCT store_id) AS total_distinct_stores
  FROM (SELECT user_id, id AS store_id FROM stores UNION SELECT user_id, store_id FROM user_stores) ua
  GROUP BY user_id HAVING COUNT(DISTINCT store_id) > 1
) acc
LEFT JOIN users u ON u.id = acc.user_id
LEFT JOIN (SELECT user_id, COUNT(*) AS owned_store_cnt FROM stores GROUP BY user_id) own_s ON own_s.user_id = acc.user_id
LEFT JOIN (SELECT user_id, COUNT(DISTINCT store_id) AS member_store_cnt FROM user_stores GROUP BY user_id) mem_all ON mem_all.user_id = acc.user_id
LEFT JOIN (
  SELECT mhr.model_id,
    MAX(CASE WHEN r.name = 'admin' AND r.guard_name = 'web' THEN 1 ELSE 0 END) AS has_admin,
    MAX(CASE WHEN r.name = 'superadmin' AND r.guard_name = 'web' THEN 1 ELSE 0 END) AS has_superadmin,
    COUNT(DISTINCT CASE WHEN r.name NOT IN ('admin', 'superadmin') AND r.guard_name = 'web' THEN r.id END) AS distinct_custom_roles
  FROM model_has_roles mhr INNER JOIN roles r ON r.id = mhr.role_id
  WHERE mhr.model_type = 'App\\Models\\User' GROUP BY mhr.model_id
) ra ON ra.model_id = acc.user_id;
```

---

## 7. Audit Area 7: P0 Migration Schema & Source Readiness (`EXACT`)

```sql
-- 7A. Engine, version, row_format, collation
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

-- 7C. Existing indexes on roles (detect partial-run or naming collisions)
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
      WHEN COALESCE(ru.has_superadmin, 0) = 1 THEN 'ALLOW_SUPERADMIN'
      WHEN COALESCE(ru.has_admin, 0) = 0 AND COALESCE(ru.valid_staff_roles, 0) = 0 THEN 'LOCKOUT_NO_ROLE_ASSIGNED'
      WHEN act.is_ambiguous_tenant_store = 1 THEN 'ESTIMATE_AMBIGUOUS_ACTIVE_STORE'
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
      WHEN active_st.id IS NOT NULL
       AND active_st.user_id <> u.id
       AND NOT (
         (COALESCE(usm.distinct_stores, 0) > 0 AND EXISTS (
           SELECT 1 FROM user_stores us_chk WHERE us_chk.user_id = u.id AND us_chk.store_id = active_st.id
         ))
         OR (COALESCE(usm.distinct_stores, 0) = 0 AND u.tenant_id IS NOT NULL AND u.tenant_id = active_st.tenant_id)
       ) THEN 'LOCKOUT_NO_STORE_MEMBERSHIP'
      WHEN COALESCE(comp.compatible_role_count, 0) = 0 THEN 'LOCKOUT_STAFF_STORE_ROLE_MISMATCH'
      WHEN COALESCE(comp.tenant_matched_role_count, 0) = 0 AND COALESCE(comp.owner_null_tenant_fallback_count, 0) > 0
        THEN 'WARNING_PRE_000001_PASS_BREAKS_POST_000001'
      WHEN COALESCE(sel_perm.distinct_perm_cnt, 0) = 0 THEN 'DEGRADED_ALLOW_ZERO_EFFECTIVE_PERMS'
      ELSE 'ALLOW_STAFF_ACTIVE'
    END AS lockout_bucket,
    CASE WHEN act.is_ambiguous_tenant_store = 1 AND COALESCE(ru.has_superadmin, 0) = 0 AND (COALESCE(ru.has_admin, 0) = 1 OR COALESCE(ru.valid_staff_roles, 0) > 0)
      THEN 'ESTIMATE' ELSE 'EXACT' END AS bucket_certainty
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
    SELECT
      u_act.id AS user_id,
      CASE WHEN u_act.tenant_id IS NOT NULL AND u_act.tenant_id <> '' AND COALESCE(sc.matching_store_cnt, 0) > 1 THEN 1 ELSE 0 END AS is_ambiguous_tenant_store,
      CASE
        WHEN u_act.tenant_id IS NOT NULL AND u_act.tenant_id <> '' AND COALESCE(sc.matching_store_cnt, 0) = 1 THEN sc.single_store_id
        WHEN (u_act.tenant_id IS NULL OR u_act.tenant_id = '' OR COALESCE(sc.matching_store_cnt, 0) = 0)
             AND COALESCE(ra_act.has_admin, 0) = 1 THEN os.first_owned_store_id
        ELSE NULL
      END AS active_store_id
    FROM users u_act
    LEFT JOIN (SELECT tenant_id, COUNT(*) AS matching_store_cnt, MIN(id) AS single_store_id FROM stores WHERE tenant_id IS NOT NULL GROUP BY tenant_id) sc ON sc.tenant_id = u_act.tenant_id
    LEFT JOIN (SELECT user_id, MIN(id) AS first_owned_store_id FROM stores GROUP BY user_id) os ON os.user_id = u_act.id
    LEFT JOIN (
      SELECT mhr_a.model_id, MAX(CASE WHEN r_a.name = 'admin' THEN 1 ELSE 0 END) AS has_admin
      FROM model_has_roles mhr_a INNER JOIN roles r_a ON r_a.id = mhr_a.role_id AND r_a.guard_name = 'web'
      WHERE mhr_a.model_type = 'App\\Models\\User' GROUP BY mhr_a.model_id
    ) ra_act ON ra_act.model_id = u_act.id
  ) act ON act.user_id = u.id
  LEFT JOIN stores active_st ON active_st.id = act.active_store_id
  LEFT JOIN (SELECT user_id, COUNT(DISTINCT store_id) AS distinct_stores FROM user_stores GROUP BY user_id) usm ON usm.user_id = u.id
  LEFT JOIN (
    SELECT
      mhr.model_id,
      COUNT(DISTINCT r.id) AS compatible_role_count,
      SUM(CASE WHEN active_st2.id IS NOT NULL AND r.tenant_id IS NOT NULL AND r.tenant_id <> '' AND r.tenant_id = active_st2.tenant_id THEN 1 ELSE 0 END) AS tenant_matched_role_count,
      SUM(CASE WHEN (r.tenant_id IS NULL OR r.tenant_id = '') AND active_st2.id IS NOT NULL AND active_st2.user_id = u2.id THEN 1 ELSE 0 END) AS owner_null_tenant_fallback_count,
      MIN(r.id) AS selected_single_role_id
    FROM users u2
    INNER JOIN model_has_roles mhr ON mhr.model_id = u2.id AND mhr.model_type = 'App\\Models\\User'
    INNER JOIN roles r ON r.id = mhr.role_id AND r.guard_name = 'web' AND r.name NOT IN ('superadmin', 'admin')
    INNER JOIN (
      SELECT
        u_act2.id AS user_id,
        CASE
          WHEN u_act2.tenant_id IS NOT NULL AND u_act2.tenant_id <> '' AND COALESCE(sc2.matching_store_cnt, 0) = 1 THEN sc2.single_store_id
          WHEN (u_act2.tenant_id IS NULL OR u_act2.tenant_id = '' OR COALESCE(sc2.matching_store_cnt, 0) = 0)
               AND COALESCE(ra_act2.has_admin, 0) = 1 THEN os2.first_owned_store_id
          ELSE NULL
        END AS active_store_id
      FROM users u_act2
      LEFT JOIN (SELECT tenant_id, COUNT(*) AS matching_store_cnt, MIN(id) AS single_store_id FROM stores WHERE tenant_id IS NOT NULL GROUP BY tenant_id) sc2 ON sc2.tenant_id = u_act2.tenant_id
      LEFT JOIN (SELECT user_id, MIN(id) AS first_owned_store_id FROM stores GROUP BY user_id) os2 ON os2.user_id = u_act2.id
      LEFT JOIN (
        SELECT mhr_a2.model_id, MAX(CASE WHEN r_a2.name = 'admin' THEN 1 ELSE 0 END) AS has_admin
        FROM model_has_roles mhr_a2 INNER JOIN roles r_a2 ON r_a2.id = mhr_a2.role_id AND r_a2.guard_name = 'web'
        WHERE mhr_a2.model_type = 'App\\Models\\User' GROUP BY mhr_a2.model_id
      ) ra_act2 ON ra_act2.model_id = u_act2.id
      WHERE NOT (u_act2.tenant_id IS NOT NULL AND u_act2.tenant_id <> '' AND COALESCE(sc2.matching_store_cnt, 0) > 1)
    ) act2 ON act2.user_id = u2.id
    INNER JOIN stores active_st2 ON active_st2.id = act2.active_store_id
    WHERE (
      (r.tenant_id IS NOT NULL AND r.tenant_id <> '' AND r.tenant_id = active_st2.tenant_id)
      OR ((r.tenant_id IS NULL OR r.tenant_id = '') AND active_st2.user_id = u2.id)
    )
    GROUP BY mhr.model_id
  ) comp ON comp.model_id = u.id
  LEFT JOIN (SELECT role_id, COUNT(DISTINCT permission_id) AS distinct_perm_cnt FROM role_has_permissions GROUP BY role_id) sel_perm ON sel_perm.role_id = comp.selected_single_role_id
  WHERE u.status = 1
) sim
GROUP BY lockout_bucket, bucket_certainty
ORDER BY active_user_count DESC;
```

### 8.2 Post-`000001` Schema Simulation (`8A-Post`, Run ONLY After `2026_12_20_000001` Migrates)

```sql
SELECT
  lockout_bucket,
  bucket_certainty,
  COUNT(*) AS active_user_count
FROM (
  SELECT
    u.id,
    CASE
      WHEN COALESCE(ru.active_superadmin_cnt, 0) > 0 THEN 'ALLOW_SUPERADMIN'
      WHEN COALESCE(ru.any_superadmin_cnt, 0) > 0 AND COALESCE(ru.active_superadmin_cnt, 0) = 0
        THEN 'WARNING_INACTIVE_SUPERADMIN_MIDDLEWARE_ALLOW_CONFIG_BLOCK'
      WHEN COALESCE(ru.any_admin_cnt, 0) = 0 AND COALESCE(ru.any_staff_cnt, 0) = 0 THEN 'LOCKOUT_NO_ROLE_ASSIGNED'
      WHEN act.is_ambiguous_tenant_store = 1 THEN 'ESTIMATE_AMBIGUOUS_ACTIVE_STORE'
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
    CASE WHEN act.is_ambiguous_tenant_store = 1 AND COALESCE(ru.active_superadmin_cnt, 0) = 0
              AND (COALESCE(ru.any_admin_cnt, 0) > 0 OR COALESCE(ru.any_staff_cnt, 0) > 0)
      THEN 'ESTIMATE' ELSE 'EXACT' END AS bucket_certainty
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
    FROM model_has_roles mhr INNER JOIN roles r ON r.id = mhr.role_id AND r.guard_name = 'web'
    WHERE mhr.model_type = 'App\\Models\\User' GROUP BY mhr.model_id
  ) ru ON ru.model_id = u.id
  LEFT JOIN (
    SELECT
      u_act.id AS user_id,
      CASE WHEN u_act.tenant_id IS NOT NULL AND u_act.tenant_id <> '' AND COALESCE(sc.matching_store_cnt, 0) > 1 THEN 1 ELSE 0 END AS is_ambiguous_tenant_store,
      CASE
        WHEN u_act.tenant_id IS NOT NULL AND u_act.tenant_id <> '' AND COALESCE(sc.matching_store_cnt, 0) = 1 THEN sc.single_store_id
        WHEN (u_act.tenant_id IS NULL OR u_act.tenant_id = '' OR COALESCE(sc.matching_store_cnt, 0) = 0)
             AND COALESCE(ra_act.any_admin_cnt, 0) = 1 THEN os.first_owned_store_id
        ELSE NULL
      END AS active_store_id
    FROM users u_act
    LEFT JOIN (SELECT tenant_id, COUNT(*) AS matching_store_cnt, MIN(id) AS single_store_id FROM stores WHERE tenant_id IS NOT NULL GROUP BY tenant_id) sc ON sc.tenant_id = u_act.tenant_id
    LEFT JOIN (SELECT user_id, MIN(id) AS first_owned_store_id FROM stores GROUP BY user_id) os ON os.user_id = u_act.id
    LEFT JOIN (
      SELECT mhr_a.model_id, MAX(CASE WHEN r_a.name = 'admin' THEN 1 ELSE 0 END) AS any_admin_cnt
      FROM model_has_roles mhr_a INNER JOIN roles r_a ON r_a.id = mhr_a.role_id AND r_a.guard_name = 'web'
      WHERE mhr_a.model_type = 'App\\Models\\User' GROUP BY mhr_a.model_id
    ) ra_act ON ra_act.model_id = u_act.id
  ) act ON act.user_id = u.id
  LEFT JOIN stores active_st ON active_st.id = act.active_store_id
  LEFT JOIN (SELECT user_id, COUNT(DISTINCT store_id) AS distinct_stores FROM user_stores GROUP BY user_id) usm ON usm.user_id = u.id
  LEFT JOIN (
    SELECT bt.model_id, bt.compatible_role_count, MIN(c2.role_id) AS selected_single_role_id
    FROM (
      SELECT model_id, COUNT(DISTINCT role_id) AS compatible_role_count, MIN(priority_tier) AS min_priority_tier
      FROM (
        SELECT DISTINCT mhr_c.model_id, r_c.id AS role_id,
          CASE
            WHEN r_c.owner_user_id IS NOT NULL AND active_st_c.id IS NOT NULL AND r_c.store_id IS NOT NULL AND r_c.store_id = active_st_c.id THEN 1
            WHEN r_c.owner_user_id IS NOT NULL AND r_c.store_id IS NULL THEN 2
            WHEN r_c.is_system_preset = 1 THEN 4
            ELSE 3
          END AS priority_tier
        FROM users u_c
        INNER JOIN model_has_roles mhr_c ON mhr_c.model_id = u_c.id AND mhr_c.model_type = 'App\\Models\\User'
        INNER JOIN roles r_c ON r_c.id = mhr_c.role_id AND r_c.guard_name = 'web' AND r_c.is_active = 1 AND r_c.archived_at IS NULL AND r_c.name NOT IN ('superadmin', 'admin')
        INNER JOIN (
          SELECT u_act_c.id AS user_id,
            CASE
              WHEN u_act_c.tenant_id IS NOT NULL AND u_act_c.tenant_id <> '' AND COALESCE(sc_c.matching_store_cnt, 0) = 1 THEN sc_c.single_store_id
              WHEN (u_act_c.tenant_id IS NULL OR u_act_c.tenant_id = '' OR COALESCE(sc_c.matching_store_cnt, 0) = 0) AND COALESCE(ra_act_c.any_admin_cnt, 0) = 1 THEN os_c.first_owned_store_id
              ELSE NULL
            END AS active_store_id
          FROM users u_act_c
          LEFT JOIN (SELECT tenant_id, COUNT(*) AS matching_store_cnt, MIN(id) AS single_store_id FROM stores WHERE tenant_id IS NOT NULL GROUP BY tenant_id) sc_c ON sc_c.tenant_id = u_act_c.tenant_id
          LEFT JOIN (SELECT user_id, MIN(id) AS first_owned_store_id FROM stores GROUP BY user_id) os_c ON os_c.user_id = u_act_c.id
          LEFT JOIN (
            SELECT mhr_ac.model_id, MAX(CASE WHEN r_ac.name = 'admin' THEN 1 ELSE 0 END) AS any_admin_cnt
            FROM model_has_roles mhr_ac INNER JOIN roles r_ac ON r_ac.id = mhr_ac.role_id AND r_ac.guard_name = 'web'
            WHERE mhr_ac.model_type = 'App\\Models\\User' GROUP BY mhr_ac.model_id
          ) ra_act_c ON ra_act_c.model_id = u_act_c.id
          WHERE NOT (u_act_c.tenant_id IS NOT NULL AND u_act_c.tenant_id <> '' AND COALESCE(sc_c.matching_store_cnt, 0) > 1)
        ) act_c ON act_c.user_id = u_c.id
        LEFT JOIN stores active_st_c ON active_st_c.id = act_c.active_store_id
        WHERE (
          r_c.is_system_preset = 1
          OR (r_c.owner_user_id IS NOT NULL AND active_st_c.id IS NOT NULL AND active_st_c.user_id IS NOT NULL AND r_c.owner_user_id = active_st_c.user_id AND (r_c.store_id IS NULL OR r_c.store_id = active_st_c.id))
          OR (r_c.owner_user_id IS NULL AND COALESCE(r_c.is_system_preset, 0) = 0 AND active_st_c.id IS NOT NULL AND r_c.tenant_id IS NOT NULL AND r_c.tenant_id <> '' AND r_c.tenant_id = active_st_c.tenant_id)
        )
      ) cr_t GROUP BY model_id
    ) bt
    INNER JOIN (
      SELECT DISTINCT mhr_c2.model_id, r_c2.id AS role_id,
        CASE
          WHEN r_c2.owner_user_id IS NOT NULL AND active_st_c2.id IS NOT NULL AND r_c2.store_id IS NOT NULL AND r_c2.store_id = active_st_c2.id THEN 1
          WHEN r_c2.owner_user_id IS NOT NULL AND r_c2.store_id IS NULL THEN 2
          WHEN r_c2.is_system_preset = 1 THEN 4
          ELSE 3
        END AS priority_tier
      FROM users u_c2
      INNER JOIN model_has_roles mhr_c2 ON mhr_c2.model_id = u_c2.id AND mhr_c2.model_type = 'App\\Models\\User'
      INNER JOIN roles r_c2 ON r_c2.id = mhr_c2.role_id AND r_c2.guard_name = 'web' AND r_c2.is_active = 1 AND r_c2.archived_at IS NULL AND r_c2.name NOT IN ('superadmin', 'admin')
      INNER JOIN (
        SELECT u_act_c2.id AS user_id,
          CASE
            WHEN u_act_c2.tenant_id IS NOT NULL AND u_act_c2.tenant_id <> '' AND COALESCE(sc_c2.matching_store_cnt, 0) = 1 THEN sc_c2.single_store_id
            WHEN (u_act_c2.tenant_id IS NULL OR u_act_c2.tenant_id = '' OR COALESCE(sc_c2.matching_store_cnt, 0) = 0) AND COALESCE(ra_act_c2.any_admin_cnt, 0) = 1 THEN os_c2.first_owned_store_id
            ELSE NULL
          END AS active_store_id
        FROM users u_act_c2
        LEFT JOIN (SELECT tenant_id, COUNT(*) AS matching_store_cnt, MIN(id) AS single_store_id FROM stores WHERE tenant_id IS NOT NULL GROUP BY tenant_id) sc_c2 ON sc_c2.tenant_id = u_act_c2.tenant_id
        LEFT JOIN (SELECT user_id, MIN(id) AS first_owned_store_id FROM stores GROUP BY user_id) os_c2 ON os_c2.user_id = u_act_c2.id
        LEFT JOIN (
          SELECT mhr_ac2.model_id, MAX(CASE WHEN r_ac2.name = 'admin' THEN 1 ELSE 0 END) AS any_admin_cnt
          FROM model_has_roles mhr_ac2 INNER JOIN roles r_ac2 ON r_ac2.id = mhr_ac2.role_id AND r_ac2.guard_name = 'web'
          WHERE mhr_ac2.model_type = 'App\\Models\\User' GROUP BY mhr_ac2.model_id
        ) ra_act_c2 ON ra_act_c2.model_id = u_act_c2.id
        WHERE NOT (u_act_c2.tenant_id IS NOT NULL AND u_act_c2.tenant_id <> '' AND COALESCE(sc_c2.matching_store_cnt, 0) > 1)
      ) act_c2 ON act_c2.user_id = u_c2.id
      LEFT JOIN stores active_st_c2 ON active_st_c2.id = act_c2.active_store_id
      WHERE (
        r_c2.is_system_preset = 1
        OR (r_c2.owner_user_id IS NOT NULL AND active_st_c2.id IS NOT NULL AND active_st_c2.user_id IS NOT NULL AND r_c2.owner_user_id = active_st_c2.user_id AND (r_c2.store_id IS NULL OR r_c2.store_id = active_st_c2.id))
        OR (r_c2.owner_user_id IS NULL AND COALESCE(r_c2.is_system_preset, 0) = 0 AND active_st_c2.id IS NOT NULL AND r_c2.tenant_id IS NOT NULL AND r_c2.tenant_id <> '' AND r_c2.tenant_id = active_st_c2.tenant_id)
      )
    ) c2 ON c2.model_id = bt.model_id AND c2.priority_tier = bt.min_priority_tier
    GROUP BY bt.model_id, bt.compatible_role_count
  ) comp ON comp.model_id = u.id
  LEFT JOIN (SELECT role_id, COUNT(DISTINCT permission_id) AS distinct_perm_cnt FROM role_has_permissions GROUP BY role_id) sel_perm ON sel_perm.role_id = comp.selected_single_role_id
  WHERE u.status = 1
) sim
GROUP BY lockout_bucket, bucket_certainty
ORDER BY active_user_count DESC;
```

### 8.3 Companion Non-Determinism & Duplicate Pivot Detector (`8B`, `EXACT`)

```sql
SELECT
  (SELECT COUNT(*) FROM (SELECT tenant_id FROM stores WHERE tenant_id IS NOT NULL GROUP BY tenant_id HAVING COUNT(*) > 1) amb_t) AS ambiguous_multi_store_tenants,
  (SELECT COUNT(*) FROM (SELECT user_id, store_id FROM user_stores GROUP BY user_id, store_id HAVING COUNT(*) > 1) dup_us) AS duplicate_user_store_pairs,
  (SELECT COUNT(*) FROM (SELECT model_id, model_type, role_id FROM model_has_roles GROUP BY model_id, model_type, role_id HAVING COUNT(*) > 1) dup_mhr) AS duplicate_model_role_pairs;
```
