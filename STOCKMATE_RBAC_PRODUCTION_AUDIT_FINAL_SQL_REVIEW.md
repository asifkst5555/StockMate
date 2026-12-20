# STOCKMATE — FINAL RBAC SQL PRECISION REVIEW

**Project:** `/Users/macminim4/Projects/StockMate_Final`  
**Branch:** `fix/profit-calculation-and-user-role`  
**Baseline HEAD:** `69d79b7d579c14450138bf62db176d45f99558bf`  
**Reviewed Artifacts:**
- [STOCKMATE_RBAC_PRODUCTION_AUDIT_SQL_VALIDATION.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_PRODUCTION_AUDIT_SQL_VALIDATION.md)
- [STOCKMATE_RBAC_PRODUCTION_AUDIT_CORRECTED_QUERIES.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_PRODUCTION_AUDIT_CORRECTED_QUERIES.md)
- [STOCKMATE_RBAC_PRODUCTION_AUDIT_FINAL_GATE.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_PRODUCTION_AUDIT_FINAL_GATE.md)

---

## 1. Precision Findings Fixed (All 5 Remaining Defects)

### 1.1 Areas 1 & 2 — Duplicate Pivot Rows vs Distinct Valid Roles
- **Defect Found:**
  - In Query 1 of `STOCKMATE_RBAC_PRODUCTION_AUDIT_CORRECTED_QUERIES.md`, `SUM(CASE WHEN r.id IS NOT NULL AND r.guard_name = 'web' THEN 1 ELSE 0 END)` counted **raw `model_has_roles` rows** instead of `COUNT(DISTINCT r.id)`, and `user_stores` counted raw rows instead of distinct `store_id`s.
  - In Query 2, multi-role classification used `COUNT(DISTINCT r.id)`, **but** failed to detect duplicate `model_has_roles` (`raw_rows > distinct_role_ids`) or duplicate `model_has_permissions` (`raw_rows > distinct_perm_ids`), and `role_has_permissions` used `COUNT(*)` instead of `COUNT(DISTINCT permission_id)`.
- **Why It Matters:** If primary-key integrity on pivot tables was ever altered or duplicated in legacy production history, raw `1` sums inflate role counts or conflate duplicate pivot assignments of one role with holding multiple roles.
- **Precision Fix ([Queries 1 & 2](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_PRODUCTION_AUDIT_FINAL_QUERIES.md)):**
  - Added dedicated duplicate-pivot detectors (`1B` and inside `2`) comparing `COUNT(*)` vs `COUNT(DISTINCT ...)` across `model_has_roles`, `model_has_permissions`, `role_has_permissions`, and `user_stores`.
  - Classified role count and multi-role buckets strictly using `COUNT(DISTINCT r.id)` (`single_distinct_valid_role` vs `multiple_distinct_valid_roles`), never raw pivot row counts.

### 1.2 Area 3 — Structural Role Classification vs User-Specific Runtime Compatibility
- **Defect Found:** Query `3A` mixed structural `roles` table facts (`CUSTOM_TENANT_1_TO_1_STORE`) with runtime user compatibility (`RoleResolutionService`). In runtime PHP, a custom role tied `1:1` to Store A's `tenant_id` is **still incompatible** (`STORE_ROLE_MISMATCH` / `NO_STORE_MEMBERSHIP`) for any assigned user whose `users.tenant_id` points elsewhere, who lacks `user_stores` membership, or whose `Role::SUPER_ADMIN`/`Role::ADMIN` assignment supersedes Branch 3.
- **Precision Fix ([Queries 3A, 3B, 3C](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_PRODUCTION_AUDIT_FINAL_QUERIES.md)):**
  - **`3A` (Structural Only — Pre-`000001`):** Strictly classifies `roles` rows by schema properties (`name`, `guard_name`, `tenant_id`, and aggregated store/owner multiplicity), with zero runtime-compatibility claims.
  - **`3B` (User-Specific Runtime Assignment Pair Compatibility — Pre-`000001`):** Evaluates each `(user_id, role_id)` row against that specific user's `activeStore`, `userBelongsToStore()`, system-role precedence, and `isRoleCompatibleWithStore()` (`COMPATIBLE`, `SUPERSEDED_BY_SUPERADMIN_OR_ADMIN`, `INCOMPATIBLE_NO_STORE_MEMBERSHIP`, `INCOMPATIBLE_STORE_ROLE_MISMATCH`, `ESTIMATE_AMBIGUOUS_ACTIVE_STORE`).
  - **`3C` (Post-`000001` Structural Tiers):** Reports `Priority 1–4` structural tiers cleanly separated for post-migration verification.

### 1.3 Area 5A-2 — Elimination of Assumed Unique Scope When `store_cnt > 1`
- **Defect Found:** Query `5A-2` previously mapped `CASE WHEN st.store_cnt = 1 THEN st.single_store_id ELSE 0 END AS inferred_store_scope_id` for single-owner tenants with `store_cnt > 1`. Setting `store_scope_id = 0` (`owner_global`) when `store_cnt > 1` guesses ownership scope without usage evidence, violates Decision 2A ("No blind owner-global conversion"), and mixes **exact** `1:1` collisions with **estimated** multi-store collisions.
- **Precision Fix ([Queries 5A-1, 5A-2, 5A-3, 5B, 5C](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_PRODUCTION_AUDIT_FINAL_QUERIES.md)):**
  - **`5A-1` (Exact):** Duplicate `(COALESCE(tenant_id, ''), name, guard_name)` rows already existing in `roles`.
  - **`5A-2` (Exact Verified `1:1` Only):** Restricts strictly to `store_cnt = 1 AND owner_cnt = 1` (`single_store_id`), where `store_scope_id` is deterministic and exact.
  - **`5A-3` (Estimated / Ambiguous — Reported Separately):** Flags single-owner `store_cnt > 1` role name collisions **without** assigning `store_scope_id = 0`, explicitly labeled `ESTIMATE_AMBIGUOUS_MULTI_STORE_SCOPE` (requires operator P3 evidence classification).

### 1.4 Area 6B — Complete Classification of Owners, Non-Owner Staff, and Mixed Owner/Member Users
- **Defect Found:** Prior Query `6B` filtered `user_stores` with `LEFT JOIN stores s ON s.id = us.store_id AND s.user_id = us.user_id WHERE s.id IS NULL`. That excluded owned stores from the store count of **mixed users** (users who own `Store A` via `stores.user_id` AND also hold `user_stores` membership in `Store B` or `Store A + Store B`), misreporting their true accessible store footprint and hiding mixed owner/member profiles.
- **Precision Fix ([Queries 6A & 6B](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_PRODUCTION_AUDIT_FINAL_QUERIES.md)):**
  - Unions every distinct `(user_id, store_id)` from `stores.user_id` (`owned`) and `user_stores` (`member`), computing exact `owned_store_cnt`, `member_non_owned_store_cnt`, and `total_distinct_accessible_stores` per user.
  - Categorizes multi-store & owner footprints into mutually exclusive classes (`PURE_OWNER`, `NON_OWNER_STAFF`, `MIXED_OWNER_AND_MEMBER`), while preserving full mixed-store membership visibility and checking `ADMIN` vs `superadmin` vs custom-role store-switch readiness.

### 1.5 Area 8 — Exact Source Alignment, Tie-Breaking, Duplicate Pivots, Pre/Post Split & Honest Estimates
- **Defect Found:**
  1. In prior `8A`, `matching_store_cnt > 1` (`ESTIMATE_ALLOW_AMBIGUOUS_MULTI_STORE_TENANT`) was evaluated **after** `LOCKOUT_ADMIN_STORE_ROLE_MISMATCH`, `LOCKOUT_NO_STORE_MEMBERSHIP`, and `LOCKOUT_STAFF_STORE_ROLE_MISMATCH`. When `>1` store row shares a user's `tenant_id`, MySQL `Store::where('tenant_id', ...)->first()` has no `ORDER BY` (scan-order dependent), so `activeStore->user_id` and `activeStore->id` cannot be deterministically reproduced by `MIN(id)` in SQL. Ordering `matching_store_cnt > 1` *after* store-dependent lockouts wrongly presented estimated results as exact lockout counts!
  2. Prior `8A` used `MIN(r.id)` tie-breaking, which is exact **only** on pre-`000001` schemas (all compatible custom staff roles share Tier 3) and **wrong** on post-`000001` schemas where `RoleResolutionService::resolveEffectiveRole()` sorts by `sprintf('%d_%010d', $tier, $role->id)` (`Priority 1 > 2 > 3 > 4`, then lowest `r.id`).
  3. Prior `8A` did not emit a separate duplicate-pivot pre-check alongside lockout simulation, nor did it distinguish `EnsureActiveRole::handle()` (`$user->hasRole(Role::SUPER_ADMIN)` ignoring `is_active`/`archived_at`) from `resolveEffectiveRole()` Branch 1 (`isRoleActive($superAdminRole)`).
- **Precision Fix ([Queries 8A-Pre, 8A-Post, 8B](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_PRODUCTION_AUDIT_FINAL_QUERIES.md)):**
  - Separated **`8A-Pre`** (Pre-`000001` schema) and **`8A-Post`** (Post-`000001` schema with exact `Priority 1 > 2 > 3 > 4` + zero-padded ID sorting via `MIN(CONCAT(tier, '_', LPAD(CAST(r.id AS CHAR), 10, '0')))`).
  - Placed `ESTIMATE_AMBIGUOUS_ACTIVE_STORE` (`matching_store_cnt > 1`) **immediately after** `SUPERADMIN` and `NO_ROLE_ASSIGNED` (before any `active_st`-dependent `userBelongsToStore` / `isRoleCompatibleWithStore` checks), guaranteeing SQL never reports estimated lockouts as exact counts.
  - Added **`8B`** explicitly reporting duplicate `user_stores` rows, duplicate `model_has_roles` rows, and multi-store `tenants` (`Store::first()` non-determinism count).

---

## 2. Exact vs Estimated Output Guarantee Matrix

| Query | Output Classification | Estimation Caveat / Limitation |
|---|---|---|
| `0A–0C` | **EXACT** | `NO_BACKSLASH_ESCAPES` SQL mode affects literal matching; check `0A` first. |
| `1A–1B` | **EXACT** | Counts distinct `web` roles, orphaned `role_id`s, and duplicate `model_has_roles` / `user_stores` rows separately. |
| `2` | **EXACT** | Strict `COUNT(DISTINCT ...)` user bucketing + separate duplicate pivot counters. |
| `3A` | **EXACT** | Structural `roles` table inventory only (not runtime user compatibility). |
| `3B` | **MIXED** (`EXACT` except ambiguous `activeStore` rows) | Rows whose user `tenant_id` matches `>1` `stores` row are quarantined into `ESTIMATE_AMBIGUOUS_ACTIVE_STORE`. |
| `3C` | **EXACT** (Post-`000001` only) | Uses `owner_user_id`, `store_id`, `is_active`, `archived_at`, `is_system_preset`. |
| `4` | **EXACT** | Covers all Spatie pivots, `user_stores`, `stores.user_id`, and `tenants` orphans. |
| `5A-1`, `5A-2`, `5B`, `5C` | **EXACT** | Zero store-join multiplication; `5A-2` restricted strictly to `store_cnt = 1 AND owner_cnt = 1`. |
| `5A-3` | **ESTIMATED / AMBIGUOUS** | Reports `store_cnt > 1` same-owner name collisions without inventing `store_scope_id = 0`. |
| `6A`, `6B` | **EXACT** | Unions owned + assigned stores accurately for `PURE_OWNER`, `NON_OWNER_STAFF`, and `MIXED_OWNER_AND_MEMBER`. |
| `7A–7D` | **EXACT** | Directly inspects MySQL version, `ROW_FORMAT`, column types, `admin` multiplicity, permissions, and `migrations`. |
| `8A-Pre`, `8A-Post`, `8B` | **MIXED** (Exact for all `<= 1` store-per-tenant users; **Estimated** for `> 1` store-per-tenant users) | Multi-store-per-tenant `Store::first()` order cannot be deterministically reproduced by SQL; quarantined in `ESTIMATE_AMBIGUOUS_ACTIVE_STORE`. |
