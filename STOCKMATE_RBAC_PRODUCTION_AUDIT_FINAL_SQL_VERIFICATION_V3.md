# STOCKMATE — FINAL RBAC V3 SQL VERIFICATION REPORT

**Project:** `/Users/macminim4/Projects/StockMate_Final`  
**Branch:** `fix/profit-calculation-and-user-role`  
**Baseline HEAD:** `69d79b7d579c14450138bf62db176d45f99558bf`  
**SQL Target Audited:** [STOCKMATE_RBAC_PRODUCTION_AUDIT_FINAL_QUERIES_V3.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_PRODUCTION_AUDIT_FINAL_QUERIES_V3.md)

---

## 1. Five-Domain Separation (Strictly Distinguished)

| Domain | Observed Verification State |
|---|---|
| **1. Static SQL Review** | **COMPLETE** — Verified line-by-line against [RoleResolutionService.php](file:///Users/macminim4/Projects/StockMate_Final/app/Services/Rbac/RoleResolutionService.php), [EnsureActiveRole.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Middleware/EnsureActiveRole.php), [config/permission.php](file:///Users/macminim4/Projects/StockMate_Final/config/permission.php), and migrations (`2026_12_20_000001..000003`); Area `1A` overlap defect fixed in V3. |
| **2. Disposable Database Execution (`MySQL 8.0.46`)** | **PASSED** — Executed every V3 query (`0A–8B`) against isolated synthetic temporary databases (`rbac_v3_verify_pre_tmp` & `rbac_v3_verify_post_tmp`, dropped cleanly afterward) with strict `ONLY_FULL_GROUP_BY` enabled (`0` SQL errors). Existing `digital_inventory_pos` and `digital_inventory_pos_testing` records were not modified. |
| **3. Unavailable Engine/Version Tests (`MySQL 5.7`, `MariaDB`)** | **`NOT TESTED`** — Neither MySQL `5.7` nor MariaDB (`>= 10.2.7`) binaries or running Docker daemon are available locally. Only MySQL `5.7+`/`MariaDB 10.2+` syntax compatibility (no `WITH` CTEs, no window functions) was statically checked. |
| **4. Production Schema Verification** | **`UNVERIFIED`** — Live production database access is unavailable/unauthorized; production DB engine version, `ROW_FORMAT`, `sql_mode`, `permissions.display_name`, and `admin` multiplicity remain unknown. |
| **5. Production Data Verification** | **`UNVERIFIED`** — Live production table rows were not accessed or queried. |

---

## 2. Area 1A Classification Precision Correction

- **V2 Defect Corrected:** V2 `1A` computed `roleless_with_orphaned_links_only` via `raw_orphaned_role_links > 0` without checking `distinct_non_web_roles = 0`, and `roleless_with_non_web_roles_only` via `distinct_non_web_roles > 0` without checking `raw_orphaned_role_links = 0`. A user holding both an orphaned link AND a non-`web` role was double-counted in both `"_only"` columns.
- **V3 Synthetic Fixture Proof (`MySQL 8.0.46`):** With `15` synthetic users (`5` roleless):
  - `true_roleless_users = 5`
  - `roleless_no_role_links_at_all = 2` (users 2, 7)
  - `roleless_orphaned_links_only = 1` (user 3)
  - `roleless_non_web_roles_only = 1` (user 4)
  - `roleless_both_orphaned_and_non_web = 1` (user 5)
  - Sum check: `2 + 1 + 1 + 1 = 5` (zero overlap, zero inflation).

---

## 3. Disposable Database Execution Record (Exact Observed Results)

**Engine Executed:** MySQL `8.0.46` (`127.0.0.1:3306`)  
**SQL Mode Enforced:** `ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION`  
**Other Target Engines:** MySQL `5.7` = **`NOT TESTED`** *(unavailable locally)*; MariaDB (`>= 10.2.7`) = **`NOT TESTED`** *(unavailable locally)*

| Query ID | Schema Fixture | Observed Execution Result | Errors | Certainty | Verification Note |
|---|---|---|---|---|---|
| `0A` | `pre_tmp` | `PASS` (`8.0.46`, `ONLY_FULL_GROUP_BY` active) | None | `EXACT` | Confirmed engine & `sql_mode`. |
| `0B` | `pre_tmp` | `PASS` (`mhr=16`, `mhp=3`, `'App\Models\User'`) | None | `EXACT` | Confirmed backslash escaping without `NO_BACKSLASH_ESCAPES`. |
| `0C` | `pre_tmp` | `PASS` (`roles web=7, api=1`, `perms web=2, api=1`) | None | `EXACT` | Verified multi-guard separation. |
| `1A` | `pre_tmp` | `PASS` (`roleless=5`: `2+1+1+1`, active=`5`) | None | `EXACT` | Verified mutually exclusive orphan/non-`web`/both partitioning. |
| `1B` | `pre_tmp` | `PASS` (`dup_mhr=1, dup_mhp=1, dup_us=1`) | None | `EXACT` | Detected extra duplicate pivot rows cleanly. |
| `2` | `pre_tmp` | `PASS` (`single=8, multi=1, role+perm=1, direct_only=1, admin_fallback=1, dup_role_users=1, dup_perm_users=1`) | None | `EXACT` | Confirmed duplicate pivot on User 1 stayed in `single_distinct_valid_role_only`. |
| `3A` | `pre_tmp` | `PASS` (6 structural buckets matching seeded roles) | None | `EXACT` | Zero runtime compatibility assumptions. |
| `3B` | `pre_tmp` | `PASS` (7 pair buckets; `T_AMB` quarantined to `ESTIMATE_STAFF_AMBIGUOUS_ACTIVE_STORE=1`) | None | `MIXED` (`EXACT` / `ESTIMATE`) | Verified `RoleResolutionService` pair compatibility + superseded rows. |
| `3C` | `post_tmp` | `PASS` (`SYSTEM_IDENTITY=2, P1=3, P2=2, INACTIVE=2, INCOMPAT=1`) | None | `EXACT` | Verified Post-`000001` precedence tiers. |
| `4` | `pre_tmp` | `PASS` (`orphan_mhr_missing_role=2, stores_missing_owner_user=1`, others `0`) | None | `EXACT` | Confirmed orphan pivot & missing owner store detection. |
| `5A-1` | `pre_tmp` | `PASS` (`0` rows — no dup roles seeded) | None | `EXACT` | Zero join multiplication. |
| `5A-2` | `pre_tmp` | `PASS` (`0` rows — `1:1` stores only) | None | `EXACT` | Checked strictly `store_cnt = 1 AND owner_cnt = 1`. |
| `5A-3` | `pre_tmp` | `PASS` (`T_AMB`: `store_cnt=2`, labeled `ESTIMATE_AMBIGUOUS_STORE_SCOPE_DO_NOT_ASSUME_OWNER_GLOBAL`) | None | `ESTIMATE` | Did not infer `store_scope_id = 0` when `store_cnt > 1`. |
| `5B` | `pre_tmp` | `PASS` (`<NULL>` store=1, `T_AMB` store=2) | None | `EXACT` | Pre-aggregated store summary. |
| `5C` | `pre_tmp` | `PASS` (`cross_tenant_assignment_rows=1, affected_users=1`) | None | `EXACT` | Detected non-system `OwnerNullTenant` cross-tenant assignment. |
| `6A` | `pre_tmp` | `PASS` (`PURE_OWNER=2, MIXED_OWNER_AND_MEMBER=1, NON_OWNER_STAFF=2, UNASSIGNED=10`) | None | `EXACT` | Mixed user 10 counted accurately across Store 10 + Store 2. |
| `6B` | `pre_tmp` | `PASS` (`user 8: owned=3, member=0, total=3`; `user 10: owned=1, member=1, total=2`) | None | `EXACT` | `ONLY_FULL_GROUP_BY` clean. |
| `7A–7D` | `pre_tmp` | `PASS` (`InnoDB`, `Dynamic`, `bigint unsigned`, `admin role_id=2`) | None | `EXACT` | Verified `information_schema` & `roles` index/admin queries. |
| `8A-Pre` | `pre_tmp` | `PASS` (`ALLOW_ADMIN=3, ALLOW_STAFF=2, ALLOW_SUPERADMIN=1, DEGRADED_ZERO_PERMS=1, ESTIMATE_AMBIG=1, LOCKOUT_NO_ROLE=5, LOCKOUT_NO_STORE=1, WARNING_PRE_TO_POST=1`) | None | `MIXED` (`EXACT` + `ESTIMATE`) | Verified minimal-fixture `ADMIN` behavior & `WARNING_PRE_000001_PASS_BREAKS_POST_000001`. |
| `8A-Post` | `post_tmp` | `PASS` (`ALLOW_STAFF_ACTIVE=2` [User 1 + User 16 owner_global via inactive-admin `own_st` fallback!], `DEGRADED_ALLOW_ZERO_EFFECTIVE_PERMS=1` [User 17 `BIGINT 18000000000000000012` beat `...099` & Tier 2 `...005`!], `LOCKOUT_ROLE_INACTIVE=1`, `LOCKOUT_STAFF_STORE_ROLE_MISMATCH=1`, `ALLOW_SUPERADMIN=1`, `LOCKOUT_NO_ROLE=12`) | None | `MIXED` (`EXACT` + `ESTIMATE`) | Verified unified `resolveActiveStore()` owner-global fallback and full 20-digit `BIGINT UNSIGNED` tie-breaking. |
| `8B` | `pre_tmp` | `PASS` (`ambiguous_tenants=1, dup_us=1, dup_mhr=1`) | None | `EXACT` | Exact anomaly counts. |
