# STOCKMATE — MARIADB 12.3.4 ISOLATED RBAC COMPATIBILITY REPORT

**Project:** `/Users/macminim4/Projects/StockMate_Final`  
**Branch:** `fix/profit-calculation-and-user-role`  
**Baseline HEAD:** `69d79b7d579c14450138bf62db176d45f99558bf`  
**Test Date:** `2026-12-20`  
**SQL Package Tested:** [STOCKMATE_RBAC_PRODUCTION_AUDIT_FINAL_QUERIES_V3.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_PRODUCTION_AUDIT_FINAL_QUERIES_V3.md)  
**Migrations Tested:** `2026_12_20_000001`, `2026_12_20_000002`, `2026_12_20_000003`  
**Final MariaDB 12.3.4 Compatibility Verdict:** **`PASS`** *(Isolated Test Environment)*  
**Production Deployment Decision:** **`NO-GO`** *(Live Production DB Untouched & Unverified)*

---

## 1. MariaDB Version Verified

- **Image Used (Pre-Existing Local Image):** `mariadb:12.3` (`b34e1f2b9d36`, `MARIADB_VERSION=1:12.3.4+maria~ubu2404`)
- **Verified `SELECT VERSION()`:** **`12.3.4-MariaDB-ubu2404`**

---

## 2. Environment Isolation Proof & Cleanup

- **Temporary Container:** `stockmate_rbac_mariadb1234_verify_tmp` (`127.0.0.1:13307->3306/tcp`), zero shared volumes, zero mounts to repository/production files.
- **Temporary Disposable Databases Created Inside Container Only:**
  - `rbac_mdb_pre_tmp` (synthetic Pre-`000001` schema + fixtures without pivot PKs to test duplicate pivot detection)
  - `rbac_mdb_post_tmp` (synthetic Post-`000001` schema + 20-digit `BIGINT UNSIGNED` role IDs `18000000000000000005` / `...012` / `...099`, owner-global + inactive roles)
  - `rbac_mdb_mig_tmp` (executed the exact local PHP migration files `2026_12_20_000001..000003` via isolated runtime connection `mariadb_tmp`)
- **Existing Local & Production Systems:** Zero connections to Hostinger, `u776743488_pos`, `digital_inventory_pos`, or `digital_inventory_pos_testing` (`127.0.0.1:3306`).
- **Cleanup Executed:** `docker rm -f -v stockmate_rbac_mariadb1234_verify_tmp` verified via `docker ps -a` (only pre-existing workspace containers remain).

---

## 3. V3 SQL Package Query-by-Query Results (`MariaDB 12.3.4`, `ONLY_FULL_GROUP_BY` Active)

*(All `25` Pre-Migration statements + `2` Post-Migration statements extracted verbatim from [STOCKMATE_RBAC_PRODUCTION_AUDIT_FINAL_QUERIES_V3.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_PRODUCTION_AUDIT_FINAL_QUERIES_V3.md) executed with **`0` SQL errors** under `ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION`.)*

| Query Section | Schema Fixture | Result | Observed Verification Output Summary |
|---|---|---|---|
| `0A–0C` | `pre_tmp` | **PASS** | Confirmed `12.3.4-MariaDB-ubu2404`, `ONLY_FULL_GROUP_BY` ON, `'App\Models\User'` (`mhr=16, mhp=3`), `web` vs `api` guard split. |
| `1A` | `pre_tmp` | **PASS** | `total_users=15`, `true_roleless_users=5`: mutually exclusive split `2` (no links) + `1` (orphan-only) + `1` (non-web-only) + `1` (both orphan + non-web) = `5`. |
| `1B` | `pre_tmp` | **PASS** | Detected `duplicate_model_has_roles_extra_rows=1`, `duplicate_model_has_permissions_extra_rows=1`, `duplicate_user_stores_extra_rows=1`. |
| `2` | `pre_tmp` | **PASS** | `single=8`, `multi=1`, `role+perm=1`, `direct_only=1`, `admin_fallback=1`, duplicate pivot users isolated cleanly (`dup_role_users=1`, `dup_perm_users=1`). |
| `3A` | `pre_tmp` | **PASS** | Classified all 6 seeded structural role categories without runtime assumptions. |
| `3B` | `pre_tmp` | **PASS** | Classified all 7 distinct user-role pair outcomes; quarantined `T_AMB` into `ESTIMATE_STAFF_AMBIGUOUS_ACTIVE_STORE=1`. |
| `3C` | `post_tmp` | **PASS** | Reported `SYSTEM_IDENTITY=2, P1=3, P2=2, INACTIVE_OR_ARCHIVED=2, INCOMPATIBLE_NULL_SCOPE=1`. |
| `4` | `pre_tmp` | **PASS** | Reported `orphan_mhr_missing_role=2`, `stores_missing_owner_user=1`, all other orphan checks `0`. |
| `5A-1–5A-3`, `5B`, `5C` | `pre_tmp` | **PASS** | `5A-1=[]`, `5A-2=[]`, `5A-3` flagged `T_AMB` (`store_cnt=2`, `ESTIMATE_AMBIGUOUS_STORE_SCOPE_DO_NOT_ASSUME_OWNER_GLOBAL`), `5B` summary clean, `5C` `cross_tenant=1`. |
| `6A–6B` | `pre_tmp` | **PASS** | `PURE_OWNER=2`, `MIXED_OWNER_AND_MEMBER=1` (User 10 across owned Store 10 + member Store 2), `NON_OWNER_STAFF=2`, `UNASSIGNED=10`. |
| `7A–7D` | `pre_tmp` | **PASS** | Inspected `InnoDB`, `Dynamic` row format, `bigint(20) unsigned` PKs, `roles` indexes, `admin role_id=2`. |
| `8A-Pre` | `pre_tmp` | **PASS** | `ALLOW_ADMIN=3, ALLOW_STAFF_ACTIVE=2, ALLOW_SUPERADMIN=1, DEGRADED_ZERO_PERMS=1, ESTIMATE_AMBIGUOUS_ACTIVE_STORE=1, LOCKOUT_NO_ROLE_ASSIGNED=5, LOCKOUT_NO_STORE_MEMBERSHIP=1, WARNING_PRE_000001_PASS_BREAKS_POST_000001=1`. |
| `8A-Post` | `post_tmp` | **PASS** | Verified User 16 owner-global fallback via inactive `admin` -> `ALLOW_STAFF_ACTIVE=2`; verified User 17 20-digit `BIGINT UNSIGNED` ordering (`18000000000000000012` beat `...099` and Tier 2 `...005`) -> `DEGRADED_ALLOW_ZERO_EFFECTIVE_PERMS=1`; `LOCKOUT_ROLE_INACTIVE=1`, `LOCKOUT_STAFF_STORE_ROLE_MISMATCH=1`. |
| `8B` | `pre_tmp` | **PASS** | `ambiguous_multi_store_tenants=1, duplicate_user_store_pairs=1, duplicate_model_role_pairs=1`. |

---

## 4. Exact Local RBAC Migration Compatibility (`2026_12_20_000001–000003` on `MariaDB 12.3.4`)

| Migration / Check | Result | Observed Evidence on `12.3.4-MariaDB-ubu2404` |
|---|---|---|
| **`000001::up()`** | **PASS** | Added all columns, `roles_owner_user_id_foreign` (`RESTRICT`/`RESTRICT`), `roles_store_id_foreign` (`RESTRICT`/`RESTRICT`), `roles_deactivated_by_foreign` (`SET NULL`/`CASCADE`), `roles_owner_store_active_idx`, `VIRTUAL GENERATED` column `store_scope_id`, and unique index `roles_owner_store_scope_name_guard_unique`. Left `LegacyCustom` (`owner_user_id=NULL`, `store_id=NULL`) un-backfilled (`store_scope_id=0`); marked `admin`/`superadmin` `is_system=1`. |
| **Virtual Column & Unique Index Enforcement** | **PASS** | Multiple un-backfilled rows (`owner_user_id=NULL`) coexisted; same owner `store_id=NULL` (`scope=0`) vs `store_id=1` (`scope=1`) coexisted; duplicate `(owner=1, store_id=NULL, name='OwnerGlobalDup', guard='web')` rejected cleanly (`UNIQUE_INDEX_ENFORCED=YES`). |
| **`ON DELETE RESTRICT` Enforcement** | **PASS** | Deleting referenced `stores.id=1` failed cleanly due to `roles_store_id_foreign` (`ON_DELETE_RESTRICT_STORE=YES`). |
| **`000002::up()` (`JSON` Column)** | **PASS** | Created `rbac_audit_logs` (`payload_json` as `longtext` with `CHECK (json_valid(\`payload_json\`))`); valid JSON inserted cleanly, malformed `'{not-valid-json'` rejected (`JSON_VALID_ENFORCED=YES`). |
| **`000003::up()` (8 Report Perms)** | **PASS** | Inserted all 8 report perms and attached all 8 to `admin` (`MIG_ADMIN_PERMS=8`). |
| **Idempotency (`up()` x2)** | **PASS** | Re-invoking `up()` on all 3 migrations succeeded with `0` errors (`IDEMPOTENCY_RERUN=OK`). |
| **Rollback (`000003->down()`, `000002->down()`, `000001->down()`)** | **PASS** | Rolled back cleanly with **zero `#1553` FK-index drop errors**; `roles` restored to base 7 columns (`id,name,tenant_id,display_name,guard_name,created_at,updated_at`). |
| **Partial Recovery Edge Case (`000001`)** | **OBSERVED & VERIFIED** | When `store_scope_id` exists without `roles_owner_store_scope_name_guard_unique`, re-running `000001::up()` skipped adding the missing unique index (`PARTIAL_RECOVERY_INDEX_SKIPPED_CONFIRMED=YES`); manual recovery `ALTER TABLE roles ADD UNIQUE INDEX ...` from [STOCKMATE_RBAC_MIGRATION_000001_PARTIAL_RECOVERY_GUIDE.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_MIGRATION_000001_PARTIAL_RECOVERY_GUIDE.md) restored it cleanly (`MANUAL_RECOVERY_INDEX_RESTORED=YES`). |

---

## 5. SQL Mode Compatibility & Differences vs `MySQL 8.0.46`

- **`ONLY_FULL_GROUP_BY` Compatibility:** Enabled by default on `MariaDB 12.3.4`; all `0A–8B` queries pass cleanly.
- **`NO_BACKSLASH_ESCAPES` Behavior:** Explicitly tested by appending `NO_BACKSLASH_ESCAPES` to `@@sql_mode` on `MariaDB 12.3.4` -> Area `1A` misclassified all 15 users (`true_roleless_users=15`) because `'App\\Models\\User'` no longer matched `'App\Models\User'`. Confirms Query `0A` MUST verify `NO_BACKSLASH_ESCAPES` is OFF before running Areas `1–8`.
- **Observed Differences vs `MySQL 8.0.46`:**
  1. **`JSON` Column Metadata:** MySQL `8.0.46` reports `DATA_TYPE = 'json'`; MariaDB `12.3.4` reports `COLUMN_TYPE = 'longtext'`, `DATA_TYPE = 'longtext'` backed by `CHECK (json_valid(\`payload_json\`))`. Runtime JSON validation still enforces valid JSON on inserts.
  2. **`information_schema.COLUMNS` Integer Display Widths:** MySQL `8.0.46` reports `bigint unsigned`; MariaDB `12.3.4` reports `bigint(20) unsigned`.
  3. **`information_schema.STATISTICS` FK Indexes:** MariaDB `12.3.4` lists explicit FK index names (`roles_owner_user_id_foreign`, `roles_store_id_foreign`, `roles_deactivated_by_foreign`, `roles_tenant_id_foreign`).

---

## 6. Failed / Untested Cases & Recommendations Only

- **Failed Cases (`MariaDB 12.3.4`):** `0` V3 query failures; `0` migration `up()`/`down()` failures (`1` script fixture setup error fixed before final clean run when inserting into `rbac_audit_logs` without `event_type`).
- **Remaining Untested Engine:** **MySQL `5.7`** remains `NOT TESTED` locally (not relevant if production is confirmed MariaDB `12.3.4`, though live `SELECT VERSION()` via Query `0A` is still required).
- **Recommendations Only (No Code/Migration Changes Made):**
  1. If future migration hardening is approved, decouple `roles_owner_store_scope_name_guard_unique` existence check in `2026_12_20_000001::up()` from `Schema::hasColumn('roles', 'store_scope_id')` using `information_schema.STATISTICS` so interrupted runs auto-heal cleanly on retry.
  2. Before running `2026_12_20_000003` in production, verify Query `7D` shows only one `'admin'` role (or update `000003` if multiple `'admin'` rows exist).

---

## 7. Production Safety Confirmation & Final Decision

- Confirmed Hostinger production, `u776743488_pos`, `.env`, `digital_inventory_pos`, `digital_inventory_pos_testing`, application code, migrations, tests, and POS pagination changes remained **100% untouched**.
- Temporary container `stockmate_rbac_mariadb1234_verify_tmp` and all temporary databases/volumes were removed cleanly.
- **MariaDB 12.3.4 Isolated Compatibility Verdict:** **`PASS`**
- **Production Deployment Decision:** **`NO-GO`** *(live production schema and data remain `UNVERIFIED` pending separately authorized read-only Query `0A–8B` execution)*.

Stopped cleanly. Awaiting explicit authorization.
