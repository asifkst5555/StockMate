# STOCKMATE — PRODUCTION READ-ONLY COMPATIBILITY AUDIT

**Project:** `/Users/macminim4/Projects/StockMate_Final`  
**Branch:** `fix/profit-calculation-and-user-role`  
**Baseline HEAD:** `69d79b7d579c14450138bf62db176d45f99558bf`  
**Execution Date:** `2026-12-20`  
**Production Database Access Status:** **NOT AVAILABLE / NOT AUTHORIZED — LIVE AUDIT UNVERIFIED**

---

## 1. Access & Safety Statement

In strict compliance with authorization rules:
- Production database access was **not** explicitly provided or authorized in this session.
- No credentials were read, extracted, or used, and no remote database connection or Hostinger probe was attempted.
- Local or testing databases (`digital_inventory_pos`, `digital_inventory_pos_testing`) are **not** assumed to represent live production data and are not substituted for production record counts.
- No source code, tests, migrations, prior reports, git state, or database rows were modified.

Accordingly, **all live production record counts for Audit Areas 1–8 remain `UNVERIFIED`**, and production deployment is blocked until an authorized operator runs the read-only queries below against live production.

---

## 2. Read-Only Production Audit Specification & Risk Analysis (Areas 1–8)

*(All diagnostic queries below are strictly `SELECT`-only and omit emails, phones, password hashes, and PII.)*

### Audit Area 1: Legacy Roleless Users & Their Store/Owner Relationships

- **Exact Read-Only Query:**
  ```sql
  SELECT
    COUNT(*) AS total_users,
    SUM(CASE WHEN r.role_cnt IS NULL OR r.role_cnt = 0 THEN 1 ELSE 0 END) AS roleless_users,
    SUM(CASE WHEN (r.role_cnt IS NULL OR r.role_cnt = 0) AND u.status = 1 THEN 1 ELSE 0 END) AS active_roleless_users,
    SUM(CASE WHEN (r.role_cnt IS NULL OR r.role_cnt = 0) AND COALESCE(us.store_cnt, 0) > 0 THEN 1 ELSE 0 END) AS roleless_with_user_stores,
    SUM(CASE WHEN (r.role_cnt IS NULL OR r.role_cnt = 0) AND s_owned.owned_cnt > 0 THEN 1 ELSE 0 END) AS roleless_owning_stores
  FROM users u
  LEFT JOIN (
    SELECT model_id, COUNT(*) AS role_cnt
    FROM model_has_roles
    WHERE model_type = 'App\\Models\\User'
    GROUP BY model_id
  ) r ON r.model_id = u.id
  LEFT JOIN (
    SELECT user_id, COUNT(*) AS store_cnt
    FROM user_stores
    GROUP BY user_id
  ) us ON us.user_id = u.id
  LEFT JOIN (
    SELECT user_id, COUNT(*) AS owned_cnt
    FROM stores
    GROUP BY user_id
  ) s_owned ON s_owned.user_id = u.id;
  ```
- **Affected Record Counts:** `UNVERIFIED` (production DB access unavailable).
- **Risk Severity:** **High**
- **Blocks Deployment?** **Yes.** Under P0 (`EnsureActiveRole`, `User::hasPermissionTo()`, `AuthController::login()`, `UserAPIController::config()`), every active roleless user transitions immediately to `403 ROLE_ASSIGNMENT_PENDING` (`/pending-role`). Store owners lacking `admin` or staff lacking an active role would lose access until assigned.
- **Recommended Remediation (Not Executed):** Inspect anonymous user IDs & store links returned by the dry-run diagnostic; in P3, assign verified account owners (`stores.user_id`) or legitimate staff active compatible roles via authorized admin workflow (never auto-guess roles).

---

### Audit Area 2: Existing `model_has_roles` and `model_has_permissions` Assignments

- **Exact Read-Only Query:**
  ```sql
  SELECT
    (SELECT COUNT(*) FROM model_has_roles WHERE model_type = 'App\\Models\\User') AS total_user_role_links,
    (SELECT COUNT(*) FROM (
       SELECT model_id FROM model_has_roles
       WHERE model_type = 'App\\Models\\User'
       GROUP BY model_id HAVING COUNT(*) > 1
     ) multi_r) AS users_with_multiple_roles,
    (SELECT COUNT(*) FROM model_has_permissions WHERE model_type = 'App\\Models\\User') AS total_direct_user_permissions,
    (SELECT COUNT(DISTINCT model_id) FROM model_has_permissions WHERE model_type = 'App\\Models\\User') AS users_with_direct_permissions,
    (SELECT COUNT(DISTINCT mhp.model_id)
     FROM model_has_permissions mhp
     LEFT JOIN model_has_roles mhr
       ON mhr.model_id = mhp.model_id AND mhr.model_type = mhp.model_type
     WHERE mhp.model_type = 'App\\Models\\User' AND mhr.model_id IS NULL) AS direct_perm_only_no_role;
  ```
- **Affected Record Counts:** `UNVERIFIED` (production DB access unavailable).
- **Risk Severity:** **High**
- **Blocks Deployment?** **Yes.** P0 disables direct `model_has_permissions` bypasses (`User::hasPermissionTo()` reads strictly from the single resolved active role). Any live user relying on direct user permissions or expecting multi-role permission unioning will lose those permissions on deploy.
- **Recommended Remediation (Not Executed):** Identify users with direct `model_has_permissions` or multiple `model_has_roles` during P3 dry-run; fold intentional direct permissions into valid active store roles (subject to creator ceiling) and purge stale direct-permission rows cleanly with `rbac_audit_logs` snapshots.

---

### Audit Area 3: Role Tenant/Store Ownership Compatibility with P0 Resolution Logic

- **Exact Read-Only Query:**
  ```sql
  SELECT
    r.id AS role_id,
    r.name AS role_name,
    r.tenant_id,
    r.guard_name,
    COUNT(DISTINCT s.id) AS matching_stores_by_tenant,
    COUNT(DISTINCT s.user_id) AS distinct_owners_by_tenant,
    COUNT(DISTINCT mhr.model_id) AS assigned_users
  FROM roles r
  LEFT JOIN stores s ON s.tenant_id = r.tenant_id
  LEFT JOIN model_has_roles mhr ON mhr.role_id = r.id AND mhr.model_type = 'App\\Models\\User'
  GROUP BY r.id, r.name, r.tenant_id, r.guard_name
  ORDER BY matching_stores_by_tenant DESC, r.id ASC;
  ```
- **Affected Record Counts:** `UNVERIFIED` (production DB access unavailable).
- **Risk Severity:** **High**
- **Blocks Deployment?** **Yes.** Un-backfilled custom roles resolve in `RoleResolutionService::isRoleCompatibleWithStore()` strictly when `role.tenant_id === activeStore.tenant_id` (`null` or mismatched `tenant_id` resolves incompatible -> `STORE_ROLE_MISMATCH`). Moreover, multi-store users whose custom role was tied only to Store A's `tenant_id` cannot use that role in Store B until P3 classifies and backfills verified `owner_user_id` + nullable `store_id`.
- **Recommended Remediation (Not Executed):** Run P3 read-only classification (`SYSTEM_ROLE`, `STORE_SPECIFIC_VERIFIED`, `OWNER_GLOBAL_VERIFIED`, `AMBIGUOUS_REQUIRES_OPERATOR_REVIEW`, `ORPHANED_REQUIRES_OPERATOR_REVIEW`) and obtain operator approval before writing `owner_user_id`/`store_id`.

---

### Audit Area 4: Existing Orphaned Assignments & Foreign-Key Compatibility

- **Exact Read-Only Query:**
  ```sql
  SELECT
    (SELECT COUNT(*) FROM model_has_roles mhr
     LEFT JOIN users u ON u.id = mhr.model_id
     WHERE mhr.model_type = 'App\\Models\\User' AND u.id IS NULL) AS orphaned_mhr_missing_user,
    (SELECT COUNT(*) FROM model_has_roles mhr
     LEFT JOIN roles r ON r.id = mhr.role_id
     WHERE r.id IS NULL) AS orphaned_mhr_missing_role,
    (SELECT COUNT(*) FROM model_has_permissions mhp
     LEFT JOIN users u ON u.id = mhp.model_id
     WHERE mhp.model_type = 'App\\Models\\User' AND u.id IS NULL) AS orphaned_mhp_missing_user,
    (SELECT COUNT(*) FROM model_has_permissions mhp
     LEFT JOIN permissions p ON p.id = mhp.permission_id
     WHERE p.id IS NULL) AS orphaned_mhp_missing_perm,
    (SELECT COUNT(*) FROM stores s
     LEFT JOIN users u ON u.id = s.user_id
     WHERE u.id IS NULL) AS stores_with_missing_owner;
  ```
- **Affected Record Counts:** `UNVERIFIED` (production DB access unavailable).
- **Risk Severity:** **Medium**
- **Blocks Deployment?** **Yes (for FK cleanup/backfill; migration `000001` leaves `owner_user_id`/`store_id` NULL so it does not trip FKs directly).** Any orphaned `stores.user_id` or missing `roles` row would fail later P3 backfill (`roles_owner_user_id_foreign` / `roles_store_id_foreign` `ON DELETE RESTRICT`) unless isolated into `ORPHANED_REQUIRES_OPERATOR_REVIEW`.
- **Recommended Remediation (Not Executed):** Snapshot and purge orphaned `model_has_roles`/`model_has_permissions` in P3 after operator approval; manually resolve any `stores` lacking a valid `users.id` owner.

---

### Audit Area 5: Duplicate or Ambiguous Role Ownership

- **Exact Read-Only Query:**
  ```sql
  -- 5A. Tenants mapping to >1 store or >1 owner
  SELECT tenant_id, COUNT(*) AS store_cnt, COUNT(DISTINCT user_id) AS owner_cnt
  FROM stores
  GROUP BY tenant_id
  HAVING COUNT(*) > 1 OR COUNT(DISTINCT user_id) > 1 OR tenant_id IS NULL;

  -- 5B. Duplicate role names within the same tenant/owner scope
  SELECT COALESCE(s.user_id, 0) AS inferred_owner_id, r.tenant_id, r.name, r.guard_name, COUNT(*) AS dup_count
  FROM roles r
  LEFT JOIN stores s ON s.tenant_id = r.tenant_id
  GROUP BY inferred_owner_id, r.tenant_id, r.name, r.guard_name
  HAVING COUNT(*) > 1;

  -- 5C. Cross-tenant / cross-owner model_has_roles mismatches
  SELECT COUNT(*) AS cross_tenant_user_role_assignments
  FROM model_has_roles mhr
  JOIN users u ON u.id = mhr.model_id AND mhr.model_type = 'App\\Models\\User'
  JOIN roles r ON r.id = mhr.role_id
  WHERE r.tenant_id IS NOT NULL
    AND COALESCE(u.tenant_id, '') <> r.tenant_id;
  ```
- **Affected Record Counts:** `UNVERIFIED` (production DB access unavailable).
- **Risk Severity:** **High**
- **Blocks Deployment?** **Yes.** Cross-tenant `model_has_roles` (`5C`) immediately fail P0's `isRoleCompatibleWithStore()` (`STORE_ROLE_MISMATCH`), locking affected users out or failing multi-store switches unless resolved. Duplicate role names under the same owner + scope (`5B`) would also collide with `roles_owner_store_scope_name_guard_unique` once backfilled in P3.
- **Recommended Remediation (Not Executed):** Classify multi-store / cross-tenant roles via P3 dry-run; rename or merge duplicate role rows before populating `owner_user_id` / `store_id`.

---

### Audit Area 6: Multi-Store Account Resolution & Account-Owner Access

- **Exact Read-Only Query:**
  ```sql
  SELECT
    s.user_id AS owner_user_id,
    COUNT(DISTINCT s.id) AS store_count,
    MAX(CASE WHEN EXISTS (
      SELECT 1 FROM model_has_roles mhr
      JOIN roles r ON r.id = mhr.role_id
      WHERE mhr.model_type = 'App\\Models\\User'
        AND mhr.model_id = s.user_id
        AND r.name = 'admin'
    ) THEN 1 ELSE 0 END) AS owner_has_admin_role,
    MAX(CASE WHEN u.tenant_id IN (SELECT tenant_id FROM stores s2 WHERE s2.user_id = s.user_id) THEN 1 ELSE 0 END) AS owner_active_tenant_valid
  FROM stores s
  LEFT JOIN users u ON u.id = s.user_id
  GROUP BY s.user_id
  HAVING COUNT(DISTINCT s.id) > 1
     OR owner_has_admin_role = 0
     OR owner_active_tenant_valid = 0;
  ```
- **Affected Record Counts:** `UNVERIFIED` (production DB access unavailable).
- **Risk Severity:** **Critical**
- **Blocks Deployment?** **Yes.** `RoleResolutionService::resolveEffectiveRole()` preserves `Role::ADMIN` across all stores owned by `stores.user_id`, provided the owner holds `Role::ADMIN` and `userBelongsToStore()` matches. Any store owner lacking `Role::ADMIN` (or pointing `users.tenant_id` to an unrelated store) or any multi-store staff relying on a store-specific custom role across two stores will experience store-switch/refresh rejections (`403`).
- **Recommended Remediation (Not Executed):** Confirm every multi-store owner holds `Role::ADMIN` (or active `owner_global` role) and inspect multi-store staff (`user_stores` count `> 1`) prior to rollout.

---

### Audit Area 7: Three New Migrations Safety vs Production Schema & Data

See full analysis in [STOCKMATE_RBAC_PRODUCTION_MIGRATION_COMPATIBILITY.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_PRODUCTION_MIGRATION_COMPATIBILITY.md).

- **Summary:** Statically verified additive (`owner_user_id = NULL`, `store_id = NULL`, `ON DELETE RESTRICT`, no backfill) against repo base migrations (`users.id`, `stores.id`, `roles.id` are all `BIGINT UNSIGNED`), **but live production MySQL version (`>= 5.7.6` for `VIRTUAL` generated column), `roles` row format/charset, current `migrations` table batch state, and live `admin`/permission rows remain `UNVERIFIED`**. Blocks deployment until verified.

---

### Audit Area 8: Potential Login Lockouts or Post-Deployment Access Loss

- **Exact Read-Only Query:**
  ```sql
  SELECT
    SUM(CASE WHEN u.status = 1 AND COALESCE(mhr_cnt.cnt, 0) = 0 THEN 1 ELSE 0 END) AS blocked_roleless_active_users,
    SUM(CASE WHEN u.status = 1 AND COALESCE(mhr_cnt.cnt, 0) > 0 AND COALESCE(valid_mhr.cnt, 0) = 0 THEN 1 ELSE 0 END) AS blocked_tenant_mismatch_users,
    SUM(CASE WHEN u.status = 1 AND COALESCE(mhr_cnt.cnt, 0) = 0 AND COALESCE(mhp_cnt.cnt, 0) > 0 THEN 1 ELSE 0 END) AS blocked_direct_perm_only_users,
    SUM(CASE WHEN u.status = 1 AND r_empty.empty_role_user = 1 THEN 1 ELSE 0 END) AS active_users_with_zero_perm_role
  FROM users u
  LEFT JOIN (
    SELECT model_id, COUNT(*) AS cnt FROM model_has_roles WHERE model_type = 'App\\Models\\User' GROUP BY model_id
  ) mhr_cnt ON mhr_cnt.model_id = u.id
  LEFT JOIN (
    SELECT mhr.model_id, COUNT(*) AS cnt
    FROM model_has_roles mhr
    JOIN users u2 ON u2.id = mhr.model_id AND mhr.model_type = 'App\\Models\\User'
    JOIN roles r ON r.id = mhr.role_id
    WHERE r.name IN ('superadmin', 'admin')
       OR (r.tenant_id IS NOT NULL AND r.tenant_id = u2.tenant_id)
    GROUP BY mhr.model_id
  ) valid_mhr ON valid_mhr.model_id = u.id
  LEFT JOIN (
    SELECT model_id, COUNT(*) AS cnt FROM model_has_permissions WHERE model_type = 'App\\Models\\User' GROUP BY model_id
  ) mhp_cnt ON mhp_cnt.model_id = u.id
  LEFT JOIN (
    SELECT mhr.model_id,
           MAX(CASE WHEN COALESCE(rhp.perm_cnt, 0) = 0 AND r.name NOT IN ('superadmin', 'admin') THEN 1 ELSE 0 END) AS empty_role_user
    FROM model_has_roles mhr
    JOIN roles r ON r.id = mhr.role_id
    LEFT JOIN (SELECT role_id, COUNT(*) AS perm_cnt FROM role_has_permissions GROUP BY role_id) rhp ON rhp.role_id = r.id
    WHERE mhr.model_type = 'App\\Models\\User'
    GROUP BY mhr.model_id
  ) r_empty ON r_empty.model_id = u.id;
  ```
- **Affected Record Counts:** `UNVERIFIED` (production DB access unavailable).
- **Risk Severity:** **Critical**
- **Blocks Deployment?** **Yes.** Any active user falling into `blocked_roleless_active_users`, `blocked_tenant_mismatch_users`, or `blocked_direct_perm_only_users` can authenticate at `/api/login` (`role_status = 'pending'`), see `/api/config` + sanitized `/api/front-setting`, and will be denied access (`403`) across all business endpoints (`/api/units`, `/api/taxes`, `/api/payment-methods`, `/api/currencies`, `/api/settings`, `/api/stores`, `/api/permissions`, `/api/form-field-settings/config`, `/api/edit-profile`, and all permission-gated modules) until remediated.
- **Recommended Remediation (Not Executed):** Execute the read-only query in maintenance pre-check; notify/remediate affected tenant accounts in P3 before enabling P0 enforcement in production.
