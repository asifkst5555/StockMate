# STOCKMATE — FINAL OPTION A-MINIMIZED EXECUTION PLAN

**Project:** `/Users/macminim4/Projects/StockMate_Final`  
**Branch:** `fix/profit-calculation-and-user-role`  
**Baseline HEAD:** `69d79b7d579c14450138bf62db176d45f99558bf`  
**Source Review:** [STOCKMATE_READ_ONLY_AUDIT_CLONE_SAFETY_REVIEW.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_READ_ONLY_AUDIT_CLONE_SAFETY_REVIEW.md)  
**Target Audit SQL Package:** [STOCKMATE_RBAC_PRODUCTION_AUDIT_FINAL_QUERIES_V3.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_PRODUCTION_AUDIT_FINAL_QUERIES_V3.md)  
**Status:** **PREPARATION PLAN ONLY — NO PRODUCTION CONNECTION / NO EXPORT / NO IMPORT / NO USER OR DB CREATED**

---

## 1. Authorized Scope (Exact 10 Tables)

Only these **10 tables** from `u776743488_pos` are included in the minimized RBAC audit copy (`u776743488_pos_audit`):

1. `tenants`
2. `users`
3. `stores`
4. `user_stores`
5. `roles`
6. `permissions`
7. `model_has_roles`
8. `model_has_permissions`
9. `role_has_permissions`
10. `migrations`

All other production tables (`personal_access_tokens`, `password_resets`, `sadmin_settings`, `settings`, `sms_settings`, `customers`, `suppliers`, `sales`, `purchases`, `expenses`, `subscriptions`, `system_backups`, etc.) are **excluded completely**.

---

## 2. Exact Table-by-Table Schema Preservation Checklist

Every table below **must** be created in `u776743488_pos_audit` from the live `CREATE TABLE` DDL extracted from `u776743488_pos` (preserving exact column types/lengths, nullability, `DEFAULT` values, `AUTO_INCREMENT`, `PRIMARY KEY`, `UNIQUE` / secondary indexes, `FOREIGN KEY` constraints + `ON UPDATE` / `ON DELETE` actions, `ENGINE`, `TABLE_COLLATION`, and `ROW_FORMAT`).

| # | Table | Repository Migration Baseline Columns & Key Constraints | Must Preserve Exactly |
|---|---|---|---|
| 1 | `tenants` | `id` (`VARCHAR(255)` PK), `store_id` (`VARCHAR(255)` UNIQUE, renamed from `email`), `created_at`, `updated_at`, `data` (`JSON` nullable) | PK (`id`), `UNIQUE` index on `store_id`, `ENGINE`, `TABLE_COLLATION`, `ROW_FORMAT` |
| 2 | `users` | `id` (`BIGINT UNSIGNED` AI PK), `first_name` (`VARCHAR(255)`), `last_name` (nullable), `email` (`VARCHAR(255)` UNIQUE), `phone` (nullable), `region` (nullable), `email_verified_at` (nullable), `password` (`VARCHAR(255)`), `tenant_id` (`VARCHAR(255)` nullable, FK `-> tenants.id` `CASCADE/CASCADE`), `remember_token` (nullable), `language` (`VARCHAR(255)` default `'en'`), `status` (`TINYINT(1)` default `1`), `store_limit_override` (`INT` nullable), `is_default` (`TINYINT(1)` default `0`), `created_at`, `updated_at` | PK (`id`), `UNIQUE` on `email`, FK `tenant_id -> tenants(id)`, `status` type/default, `ENGINE`, `TABLE_COLLATION`, `ROW_FORMAT` |
| 3 | `stores` | `id` (`BIGINT UNSIGNED` AI PK), `name` (`VARCHAR(255)`), `tenant_id` (`VARCHAR(255)` nullable, FK `-> tenants.id` `CASCADE/CASCADE`), `user_id` (`BIGINT UNSIGNED`, FK `-> users.id` `CASCADE/CASCADE`), `status` (`TINYINT(1)` default `1`), profile columns (`display_name`, `logo_path`, `description`, `phone`, `alt_phone`, `email`, `website`, `address_line`, `holding_number`, `area`, `city`, `postal_code`, `country`, `business_registration_number`, `bin_vat_number`, `tin_number`, `currency_id` [no FK], `invoice_header_text`, `invoice_footer_text`, `show_logo`, `show_address`, `show_contact`, `default_print_format`), `created_at`, `updated_at` | PK (`id`), FKs `tenant_id -> tenants(id)` and `user_id -> users(id)`, `ENGINE`, `TABLE_COLLATION`, `ROW_FORMAT` |
| 4 | `user_stores` | `id` (`BIGINT UNSIGNED` AI PK), `user_id` (`BIGINT UNSIGNED`, FK `-> users.id` `CASCADE/CASCADE`), `store_id` (`BIGINT UNSIGNED`, FK `-> stores.id` `CASCADE/CASCADE`), `created_at`, `updated_at` | PK (`id`), FKs `user_id -> users(id)` and `store_id -> stores(id)`, duplicate rows (if any exist without unique index) preserved verbatim for `1B`/`8B`, `ENGINE`, `ROW_FORMAT` |
| 5 | `roles` | `id` (`BIGINT UNSIGNED` AI PK), `name` (`VARCHAR`), `tenant_id` (`VARCHAR(255)` nullable, FK `-> tenants.id` `CASCADE/CASCADE`), `display_name` (nullable), `guard_name` (`VARCHAR` default `'web'`), `created_at`, `updated_at` *(pre-`000001` baseline; `config/permission.php` has `teams => false`, so `team_id` is absent unless created differently historically)* | PK (`id`), FK `tenant_id -> tenants(id)`, exact `VARCHAR` lengths of `name`/`guard_name`/`tenant_id` (critical for Query `7A`/`7B` `#1071` prefix math!), all existing indexes (`7C`), `ENGINE`, `TABLE_COLLATION`, `ROW_FORMAT` |
| 6 | `permissions` | `id` (`BIGINT UNSIGNED` AI PK), `name` (`VARCHAR`), `display_name` (nullable), `guard_name` (`VARCHAR` default `'web'`), `created_at`, `updated_at` | PK (`id`), exact `VARCHAR` lengths of `name`/`display_name`/`guard_name`, `ENGINE`, `TABLE_COLLATION`, `ROW_FORMAT` |
| 7 | `model_has_roles` | `role_id` (`BIGINT UNSIGNED`, FK `-> roles.id` `CASCADE`), `model_type` (`VARCHAR(255)`), `model_id` (`BIGINT UNSIGNED`); index `(model_id, model_type)`; composite PK `(role_id, model_id, model_type)` | Composite PK + index `model_has_roles_model_id_model_type_index`, FK `role_id -> roles(id)`, exact `model_type` backslash strings, `ENGINE`, `ROW_FORMAT` |
| 8 | `model_has_permissions` | `permission_id` (`BIGINT UNSIGNED`, FK `-> permissions.id` `CASCADE`), `model_type` (`VARCHAR(255)`), `model_id` (`BIGINT UNSIGNED`); index `(model_id, model_type)`; composite PK `(permission_id, model_id, model_type)` | Composite PK + index `model_has_permissions_model_id_model_type_index`, FK `permission_id -> permissions(id)`, exact `model_type` strings, `ENGINE`, `ROW_FORMAT` |
| 9 | `role_has_permissions` | `permission_id` (`BIGINT UNSIGNED`, FK `-> permissions.id` `CASCADE`), `role_id` (`BIGINT UNSIGNED`, FK `-> roles.id` `CASCADE`); composite PK `(permission_id, role_id)` | Composite PK, FKs `permission_id -> permissions(id)` and `role_id -> roles(id)`, `ENGINE`, `ROW_FORMAT` |
| 10 | `migrations` | `id` (`INT UNSIGNED` AI PK), `migration` (`VARCHAR(255)`), `batch` (`INT`) | PK (`id`), exact rows & order for Query `7D` (`ORDER BY id DESC LIMIT 20`), `ENGINE`, `ROW_FORMAT` |

> **Schema Verification Rule:** If live `u776743488_pos` contains any extra columns or indexes on these 10 tables from other repository migrations (or legacy production hotfixes), exporting via live `SHOW CREATE TABLE` / `mariadb-dump` preserves them automatically without schema drift.

---

## 3. Field-Level Sanitization Mapping (`users`, `stores`, and `tenants`)

Sanitization **must execute ONLY on the staged/audit copy** (never on live `u776743488_pos`, and before switching `u776743488_pos_audit` to `Read only`).

### 3.1 `users` Table Sanitization

| Column(s) | Action | Deterministic Replacement | Rationale |
|---|---|---|---|
| `first_name` | **SANITIZE** | `CONCAT('User_', id)` | Removes personal first names; satisfies `NOT NULL`. |
| `last_name` | **SANITIZE** | `NULL` | Removes personal last names (nullable column). |
| `email` | **SANITIZE** | `CONCAT('audit_user_', id, '@sanitized.local')` | Removes PII emails while satisfying `NOT NULL UNIQUE` constraint cleanly per row. |
| `phone` | **SANITIZE** | `NULL` | Removes phone numbers (nullable; no unique DB index in migration). |
| `region` | **SANITIZE** | `NULL` | Removes geographic/personal attribute (nullable; unused in V3 SQL). |
| `password` | **SANITIZE** | `'$2y$10$SANITIZEDAUDITONLYHASH0000000000000000000000000000000'` | Strips all bcrypt/credential hashes while keeping `NOT NULL` string validity. |
| `remember_token` | **SANITIZE** | `NULL` | Removes remember tokens (nullable). |
| `email_verified_at` | **SANITIZE** | `NULL` *(or fixed sentinel)* | Removes email verification timestamps (nullable; unused in V3 SQL). |
| `id`, `tenant_id`, `status`, `language`, `store_limit_override`, `is_default`, `created_at`, `updated_at` | **KEEP UNCHANGED** | *(original values)* | Required RBAC keys/state or non-PII operational metadata. |

### 3.2 `stores` Table Sanitization

| Column(s) | Action | Deterministic Replacement | Rationale |
|---|---|---|---|
| `name` | **SANITIZE** | `CONCAT('Store_', id)` | Removes business/owner names; satisfies `NOT NULL` (`stores.name` is not read by V3 SQL). |
| `display_name` | **SANITIZE** | `NULL` | Removes public store brand name. |
| `logo_path`, `description` | **SANITIZE** | `NULL` | Removes branding paths & business descriptions. |
| `phone`, `alt_phone`, `email`, `website` | **SANITIZE** | `NULL` | Removes store contact PII. |
| `address_line`, `holding_number`, `area`, `city`, `postal_code`, `country` | **SANITIZE** | `NULL` | Removes physical store address PII. |
| `business_registration_number`, `bin_vat_number`, `tin_number` | **SANITIZE** | `NULL` | Removes statutory tax/registration identifiers. |
| `invoice_header_text`, `invoice_footer_text` | **SANITIZE** | `NULL` | Removes free-text headers/footers that often hold proprietor phone/address notes. |
| `id`, `tenant_id`, `user_id`, `status`, `currency_id`, `show_logo`, `show_address`, `show_contact`, `default_print_format`, `created_at`, `updated_at` | **KEEP UNCHANGED** | *(original values)* | Required RBAC keys/ownership or non-PII configuration booleans/IDs. |

### 3.3 `tenants` Table Preventive Check (`store_id` & `data`)

Migration `2025_04_09_120119_rename_email_to_store_id_in_tenants_table.php` renamed `tenants.email` to `tenants.store_id` (`NOT NULL UNIQUE`), and `tenants.data` is a `JSON` blob:
- **`tenants.id`:** **MUST REMAIN UNCHANGED** (PK & FK parent of `users`, `stores`, `roles`).
- **`tenants.store_id`:** Sanitize to `CONCAT('audit_tenant_', SUBSTRING(SHA2(id, 256), 1, 24))` *(guarantees uniqueness and `VARCHAR(255)` fit in case legacy rows still hold an owner email in `store_id`)*.
- **`tenants.data`:** Set to `NULL` *(removes any embedded tenant email/owner JSON metadata; unused by V3 SQL)*.

---

## 4. Fields That MUST Remain Unchanged (RBAC Accuracy Invariants)

The following fields **must not** be modified, renumbered, trimmed, lowercased, or converted between `NULL` and `''`:

| Table | Immutable Fields | Exact RBAC / V3 Audit Purpose |
|---|---|---|
| `tenants` | `id` | FK parent verification in Query `4` (`roles_missing_tenant`, `users_missing_tenant`). |
| `users` | `id`, `tenant_id`, `status` | PK/FK joins (`stores.user_id`, `user_stores.user_id`, `model_has_roles.model_id`), exact `tenant_id` string/`NULL`/`''` parity (`3B`, `5C`, `6A`, `8A-Pre`), active filter `u.status = 1` (`1A`, `6B`, `8A-Pre`). |
| `stores` | `id`, `tenant_id`, `user_id` | `MIN(id)` single/first-store tie-breakers (`3B`, `8A-Pre`), store-tenant cardinality (`3A`, `5A-2`, `5A-3`, `5B`, `8B`), owner identity (`1A`, `3B`, `6A`, `6B`, `8A-Pre`). |
| `user_stores` | `id`, `user_id`, `store_id` | Store membership (`3B`, `6A`, `6B`, `8A-Pre`), orphan detection (`4`), duplicate pivot detection (`1B`, `8B`). |
| `roles` | `id`, `name`, `guard_name`, `tenant_id`, `display_name` | Lowest-numeric-ID tie-breaker (`8A-Pre`), system role names (`superadmin`, `admin`, `7D`), guard filter (`0C`, `1A–8B`), `VARCHAR` column lengths (`7B`), tenant scoping (`3A–5C`, `8A-Pre`). |
| `permissions` | `id`, `name`, `guard_name`, `display_name` | Direct-permission & `role_has_permissions` joins (`2`), report permission inventory (`7D`), `display_name` / column type check (`7B`). |
| `model_has_roles` | `role_id`, `model_type`, `model_id` *(+ `team_id` if present)* | Role assignments, exact `'App\Models\User'` escape matching (`0B`, `1A–8B`), duplicate/orphan counts (`1B`, `4`, `8B`). |
| `model_has_permissions` | `permission_id`, `model_type`, `model_id` *(+ `team_id` if present)* | Direct permissions, `ADMIN` fallback detection (`2`), orphan/duplicate counts (`1B`, `4`). |
| `role_has_permissions` | `permission_id`, `role_id` | Permission counts (`2`, `8A-Pre`), orphan checks (`4`). |
| `migrations` | `id`, `migration`, `batch` | Applied migration verification (`7D`). |

---

## 5. Production MariaDB Metadata Capture Requirements (Mandatory at Snapshot Time `T0`)

Because importing tables into `u776743488_pos_audit` can mask implicit `ROW_FORMAT` or server defaults if live DDL omits an explicit `ROW_FORMAT=...` clause, the **owner/operator must record these exact read-only values from `u776743488_pos` at snapshot time `T0`** alongside the export:

```sql
-- Execute read-only against u776743488_pos at export time T0 and save output with audit ticket
SELECT VERSION() AS live_db_version, NOW() AS snapshot_timestamp_t0;
SELECT @@GLOBAL.sql_mode AS global_sql_mode, @@SESSION.sql_mode AS session_sql_mode;
SHOW VARIABLES WHERE Variable_name IN (
  'version', 'version_comment', 'innodb_default_row_format',
  'innodb_file_per_table', 'innodb_large_prefix',
  'character_set_server', 'collation_server'
);
SELECT TABLE_NAME, ENGINE, ROW_FORMAT, TABLE_COLLATION, CREATE_OPTIONS
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = 'u776743488_pos'
  AND TABLE_NAME IN (
    'tenants', 'users', 'stores', 'user_stores', 'roles',
    'permissions', 'model_has_roles', 'model_has_permissions',
    'role_has_permissions', 'migrations'
  )
ORDER BY TABLE_NAME;
```

**Why this is mandatory:** If `roles` in `u776743488_pos` currently runs on `ROW_FORMAT=Compact` or `Redundant` (which triggers `#1071` on the `2056`-byte unique index in `2026_12_20_000001`), a dump whose `CREATE TABLE roles` omits explicit `ROW_FORMAT=` will re-create `roles` in `u776743488_pos_audit` with the server default `Dynamic` — making Query `7A` on the clone falsely look safe unless `T0` `CREATE_OPTIONS` / `ROW_FORMAT` was preserved!

---

## 6. Exact Export, Sanitization & Import Procedure (Owner / Admin Execution Only)

> **Critical Safety Rule:** Never store raw or unsanitized `.sql` dumps inside `/home/u776743488/pos_ddgbd_app/` or `/home/u776743488/domains/ddgbd.com/public_html/`. Use a temporary private directory outside all web roots and Git repositories (e.g., `/home/u776743488/.rbac_audit_tmp` with `chmod 700`), or stage sanitization locally in an encrypted/private admin environment.

### Step 6.1 — Export Only the 10 Tables from `u776743488_pos` (`T0`)

Using `mariadb-dump` (with the owner's administrative hPanel/export credentials in the owner's secure session; **never** pass password on CLI or read `.env` via Antigravity):

```bash
mariadb-dump \
  --single-transaction \
  --quick \
  --no-tablespaces \
  --skip-triggers \
  --routines=0 \
  --events=0 \
  --hex-blob \
  --set-gtid-purged=OFF \
  --default-character-set=utf8mb4 \
  u776743488_pos \
  tenants users stores user_stores roles permissions \
  model_has_roles model_has_permissions role_has_permissions migrations \
  > rbac_10_tables_raw.sql
```

*(Note: `--no-tablespaces` avoids requiring `PROCESS` privilege on shared hosting; standard `mariadb-dump` output preserves `ENGINE`, `AUTO_INCREMENT`, `CHARSET`/`COLLATE`, `PRIMARY KEY`, secondary indexes, `FOREIGN KEY` constraints, and emits `/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */` so any existing orphan rows in `u776743488_pos` load faithfully without failing FK checks mid-import!)*

**Explicit `ROW_FORMAT` Guard:** Check `rbac_10_tables_raw.sql` against the `T0` `information_schema.TABLES` capture from Section 5:
- If any table in `u776743488_pos` has a non-default `ROW_FORMAT` (e.g., `Compact` or `Redundant`) that `SHOW CREATE TABLE` omitted from `CREATE_OPTIONS`, append `ROW_FORMAT=<T0_ROW_FORMAT>` in the `CREATE TABLE` options of `u776743488_pos_audit` (or record the discrepancy prominently as an audit override for Query `7A`).

### Step 6.2 — Import into Temporary Staging / Audit DB (`u776743488_pos_audit`) & Sanitize BEFORE Read-Only Lock

1. Create `u776743488_pos_audit` in Hostinger hPanel (**BEFORE** switching its user to `Read only`, or import/sanitize in an isolated local staging MariaDB first and re-export the sanitized `.sql` — **local/isolated sanitization before upload is preferred** so raw PII never lands in `u776743488_pos_audit` even momentarily!).
2. Run **Pre-Import Integrity Check** (Section 7.1) on the dump header/table list.
3. Import `rbac_10_tables_raw.sql` into the isolated staging/audit schema (`mariadb ... u776743488_pos_audit < rbac_10_tables_raw.sql` or hPanel phpMyAdmin import).
4. Execute the **exact sanitization `UPDATE`s** on the **staging/audit copy only** (verify `SELECT DATABASE()` = staging/`u776743488_pos_audit`, **NEVER** `u776743488_pos`!):

```sql
-- SANITIZATION SCRIPT — RUN ONLY AGAINST STAGING / AUDIT DB, NEVER PRODUCTION u776743488_pos
START TRANSACTION;

UPDATE users SET
  first_name = CONCAT('User_', id),
  last_name = NULL,
  email = CONCAT('audit_user_', id, '@sanitized.local'),
  phone = NULL,
  region = NULL,
  password = '$2y$10$SANITIZEDAUDITONLYHASH0000000000000000000000000000000',
  remember_token = NULL,
  email_verified_at = NULL;

UPDATE stores SET
  name = CONCAT('Store_', id),
  display_name = NULL,
  logo_path = NULL,
  description = NULL,
  phone = NULL,
  alt_phone = NULL,
  email = NULL,
  website = NULL,
  address_line = NULL,
  holding_number = NULL,
  area = NULL,
  city = NULL,
  postal_code = NULL,
  country = NULL,
  business_registration_number = NULL,
  bin_vat_number = NULL,
  tin_number = NULL,
  invoice_header_text = NULL,
  invoice_footer_text = NULL;

UPDATE tenants SET
  store_id = CONCAT('audit_tenant_', SUBSTRING(SHA2(id, 256), 1, 24)),
  data = NULL;

COMMIT;
```

5. If staged locally first: export the **sanitized** 10-table SQL (`rbac_10_tables_sanitized.sql`), immediately shred/delete `rbac_10_tables_raw.sql`, and import `rbac_10_tables_sanitized.sql` into Hostinger `u776743488_pos_audit`.
6. If sanitized in `u776743488_pos_audit` directly: immediately shred/delete `rbac_10_tables_raw.sql` on disk **and** immediately change the `u776743488_pos_audit` user in Hostinger hPanel to **`Read only` (`SELECT` only)**.

---

## 7. Pre-Import and Post-Import Integrity Verification SQL

### 7.1 Pre-Import Verification (On Live/Dump Before Loading Audit DB)

1. **Exact 10-table inventory in dump** (verify shell/read-only check shows **only** the 10 expected `CREATE TABLE` statements and **zero** excluded tables):
   ```bash
   grep -E '^CREATE TABLE ' rbac_10_tables_sanitized.sql
   ```
2. **Baseline row counts from `u776743488_pos` at `T0`** (`SELECT`-only):
   ```sql
   SELECT 'tenants' AS tbl, COUNT(*) AS cnt FROM tenants
   UNION ALL SELECT 'users', COUNT(*) FROM users
   UNION ALL SELECT 'stores', COUNT(*) FROM stores
   UNION ALL SELECT 'user_stores', COUNT(*) FROM user_stores
   UNION ALL SELECT 'roles', COUNT(*) FROM roles
   UNION ALL SELECT 'permissions', COUNT(*) FROM permissions
   UNION ALL SELECT 'model_has_roles', COUNT(*) FROM model_has_roles
   UNION ALL SELECT 'model_has_permissions', COUNT(*) FROM model_has_permissions
   UNION ALL SELECT 'role_has_permissions', COUNT(*) FROM role_has_permissions
   UNION ALL SELECT 'migrations', COUNT(*) FROM migrations;
   ```

### 7.2 Post-Import Verification (Read-Only on `u776743488_pos_audit` After Sanitization & `Read only` Lock)

```sql
-- 1. Confirm ONLY the 10 tables exist in audit DB & compare ENGINE / ROW_FORMAT / COLLATION vs T0
SELECT TABLE_NAME, ENGINE, ROW_FORMAT, TABLE_COLLATION
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
ORDER BY TABLE_NAME;

-- 2. Confirm indexes & FKs are fully preserved
SELECT TABLE_NAME, INDEX_NAME, NON_UNIQUE, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS cols
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE()
GROUP BY TABLE_NAME, INDEX_NAME, NON_UNIQUE
ORDER BY TABLE_NAME, INDEX_NAME;

SELECT CONSTRAINT_NAME, TABLE_NAME, REFERENCED_TABLE_NAME, UPDATE_RULE, DELETE_RULE
FROM information_schema.REFERENTIAL_CONSTRAINTS
WHERE CONSTRAINT_SCHEMA = DATABASE()
ORDER BY TABLE_NAME, CONSTRAINT_NAME;

-- 3. Confirm exact row counts match T0 baseline on u776743488_pos
SELECT 'tenants' AS tbl, COUNT(*) AS cnt FROM tenants
UNION ALL SELECT 'users', COUNT(*) FROM users
UNION ALL SELECT 'stores', COUNT(*) FROM stores
UNION ALL SELECT 'user_stores', COUNT(*) FROM user_stores
UNION ALL SELECT 'roles', COUNT(*) FROM roles
UNION ALL SELECT 'permissions', COUNT(*) FROM permissions
UNION ALL SELECT 'model_has_roles', COUNT(*) FROM model_has_roles
UNION ALL SELECT 'model_has_permissions', COUNT(*) FROM model_has_permissions
UNION ALL SELECT 'role_has_permissions', COUNT(*) FROM role_has_permissions
UNION ALL SELECT 'migrations', COUNT(*) FROM migrations;

-- 4. Confirm ZERO unsanitized PII / secrets remain in users, stores, tenants (all violation counts MUST = 0)
SELECT
  (SELECT COUNT(*) FROM users WHERE first_name <> CONCAT('User_', id) OR last_name IS NOT NULL
      OR email <> CONCAT('audit_user_', id, '@sanitized.local') OR phone IS NOT NULL
      OR region IS NOT NULL OR remember_token IS NOT NULL
      OR password <> '$2y$10$SANITIZEDAUDITONLYHASH0000000000000000000000000000000') AS unsanitized_users_cnt,
  (SELECT COUNT(*) FROM stores WHERE name <> CONCAT('Store_', id) OR display_name IS NOT NULL
      OR logo_path IS NOT NULL OR description IS NOT NULL OR phone IS NOT NULL OR alt_phone IS NOT NULL
      OR email IS NOT NULL OR website IS NOT NULL OR address_line IS NOT NULL
      OR holding_number IS NOT NULL OR area IS NOT NULL OR city IS NOT NULL
      OR postal_code IS NOT NULL OR country IS NOT NULL OR business_registration_number IS NOT NULL
      OR bin_vat_number IS NOT NULL OR tin_number IS NOT NULL
      OR invoice_header_text IS NOT NULL OR invoice_footer_text IS NOT NULL) AS unsanitized_stores_cnt,
  (SELECT COUNT(*) FROM tenants WHERE data IS NOT NULL
      OR store_id NOT LIKE 'audit_tenant_%') AS unsanitized_tenants_cnt;
```

**Gate:** All `unsanitized_*_cnt` values **must equal `0`**, all 10 row counts **must equal `T0`**, and all FKs/indexes **must match `T0`** before Antigravity CLI is authorized to connect.

---

## 8. Separate Audit DB & `SELECT`-Only Account Provisioning Checklist (Hostinger hPanel)

1. Verify at least 1 free MySQL/MariaDB database slot and sufficient quota exist in Hostinger hPanel.
2. Create dedicated database `u776743488_pos_audit` with its own auto-generated independent username and strong random password (never reuse `u776743488_pos` credentials).
3. Load and sanitize the 10-table audit copy, and run Section 7.2 Post-Import Verification.
4. In Hostinger hPanel: `Websites` -> `Manage site` -> `Databases` -> `u776743488_pos_audit` -> `Connection` -> `Access` -> `Change` -> select **Read only** (or `Choose privileges` -> check `SELECT` **only**; uncheck `INSERT`, `UPDATE`, `DELETE`, `Structure`, `Advanced`).
5. Ensure `External connections` remains disabled (no remote IP allowlist needed when connecting strictly inside `hostinger-stockmate` SSH via `/var/lib/mysql/mysql.sock`).
6. Write credentials on `hostinger-stockmate` strictly to `/home/u776743488/.my_rbac_ro.cnf` (`chmod 600`):
   ```ini
   [client_rbac_ro]
   user=u776743488_pos_audit
   password=<DEDICATED_AUDIT_DB_PASSWORD>
   socket=/var/lib/mysql/mysql.sock
   database=u776743488_pos_audit
   ```
7. Pre-audit `SELECT`-only proof check over SSH:
   ```bash
   mariadb --defaults-file=/home/u776743488/.my_rbac_ro.cnf --defaults-group-suffix=_rbac_ro \
     -e "SELECT CURRENT_USER(), DATABASE(); SHOW GRANTS FOR CURRENT_USER();"
   ```
   **Stop immediately** if `SHOW GRANTS` shows any database other than `u776743488_pos_audit` or any privilege beyond `USAGE` + `SELECT`.

---

## 9. Cleanup & Sensitive Temporary-File Handling Procedure

1. **During Staging:** Keep any dump files strictly in `chmod 700` private storage outside web roots (`public_html/`) and outside `/home/u776743488/pos_ddgbd_app/` and Git worktrees.
2. **Immediately After Sanitization & Import:** Shred/delete `rbac_10_tables_raw.sql` and `rbac_10_tables_sanitized.sql` (`shred -u` where available, or `rm -f` + verify absence).
3. **Immediately After V3 Audit Sign-Off:**
   - Delete `/home/u776743488/.my_rbac_ro.cnf` (`rm -f /home/u776743488/.my_rbac_ro.cnf && test ! -f /home/u776743488/.my_rbac_ro.cnf`).
   - Delete temporary directory `/home/u776743488/.rbac_audit_tmp` if created.
   - Delete `u776743488_pos_audit` via Hostinger hPanel `Databases` (which automatically drops its 1:1 linked user).
   - Verify in hPanel that only production `u776743488_pos` remains and `.env` timestamp/contents were never touched.

---

## 10. V3 Audit Query Applicability & Limitations on Minimized Copy

Reference: [STOCKMATE_RBAC_PRODUCTION_AUDIT_FINAL_QUERIES_V3.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_PRODUCTION_AUDIT_FINAL_QUERIES_V3.md)

| V3 Query Section | Runs on `u776743488_pos_audit`? | Certainty Classification | Known Limitations & Caveats |
|---|---|---|---|
| **0A** (`VERSION()`, `@@sql_mode`) | **YES** *(compare vs `T0`)* | `EXACT` *(if verified against `T0`)* | Reports server `VERSION()` and session/global `sql_mode`; verify session `sql_mode` matches `u776743488_pos` at `T0`. |
| **0B**, **0C** (`model_type` & `guard_name`) | **YES** | `EXACT` (at `T0`) | Reads `model_has_roles`, `model_has_permissions`, `roles`, `permissions` — 100% preserved. |
| **1A**, **1B** (Mutually exclusive roleless & duplicate pivots) | **YES** | `EXACT` (at `T0`) | Reads `users`, `model_has_roles`, `model_has_permissions`, `roles`, `user_stores`, `stores` — 100% preserved (`u.status`, `u.id`, `s.user_id` intact). |
| **2** (Distinct role & direct-perm matrix) | **YES** | `EXACT` (at `T0`) | Reads `users`, `model_has_roles`, `roles`, `role_has_permissions`, `model_has_permissions`, `permissions` — 100% preserved. |
| **3A** (Structural role classification) | **YES** | `EXACT` (at `T0`) | Reads `roles`, `stores`, `model_has_roles` — 100% preserved. |
| **3B** (User-specific runtime pair compatibility) | **YES** | `EXACT` except `ESTIMATE_*_AMBIGUOUS_ACTIVE_STORE` (`ESTIMATE`) | Cannot disambiguate `Store::first()` when one `tenant_id` owns `>1` store without runtime header/session context. |
| **3C** (Post-`000001` tier distribution) | **NO — DO NOT RUN** | `UNVERIFIED` pre-migration | Requires post-`000001` columns (`is_active`, `archived_at`, `is_system_preset`, `owner_user_id`, `store_id`) absent in production pre-migration schema. |
| **4** (11 orphan & FK checks) | **YES** | `EXACT` (at `T0`) | All 11 subqueries reference only the 10 included tables (`model_has_roles`, `model_has_permissions`, `role_has_permissions`, `user_stores`, `stores`, `roles`, `permissions`, `users`, `tenants`). |
| **5A-1**, **5A-2**, **5B**, **5C** (Duplicates & cross-tenant) | **YES** | `EXACT` (at `T0`) | Reads `roles`, `stores`, `model_has_roles`, `users` — 100% preserved. |
| **5A-3** (Multi-store scope ambiguity) | **YES** | **`ESTIMATE`** | Never infers `store_scope_id` for `store_cnt > 1` tenants. |
| **6A**, **6B** (Owners, staff & mixed footprint) | **YES** | `EXACT` (at `T0`) | Anonymous IDs only; zero PII needed or printed. |
| **7A** (`ENGINE`, `ROW_FORMAT`, `COLLATION`) | **YES** *(must cross-check `T0`)* | `CONDITIONAL` unless `T0` `ROW_FORMAT` verified | `rbac_audit_logs` is absent pre-`000002` (expected); new `CREATE TABLE` DDL without explicit `ROW_FORMAT` can adopt default `Dynamic` and mask `Compact`/`Redundant` `#1071` risk in `u776743488_pos`. |
| **7B**, **7C**, **7D** (Columns, `roles` indexes, `admin`/perms/`migrations`) | **YES** | `EXACT` (at `T0`) | Exact `VARCHAR` lengths, indexes, `roles` `admin` rows, report permissions, and last 20 `migrations` preserved verbatim. |
| **8A-Pre** (Pre-`000001` lockout simulation) | **YES** | `EXACT` except `ESTIMATE_AMBIGUOUS_ACTIVE_STORE` (`ESTIMATE`) | SQL simulation of `EnsureActiveRole` + `RoleResolutionService`; not proof of live Sanctum token state or HTTP route behavior (`personal_access_tokens` excluded). |
| **8A-Post** (Post-`000001` lockout simulation) | **NO — DO NOT RUN** | `UNVERIFIED` pre-migration | Requires post-`000001` columns (`owner_user_id`, `store_id`, `is_active`, `archived_at`, `is_system_preset`). |
| **8B** (Ambiguous multi-store & duplicate pivot detector) | **YES** | `EXACT` (at `T0`) | Reads `stores`, `user_stores`, `model_has_roles` — 100% preserved. |

**Minimized-Copy Scope Limitations:**
- **Snapshot Freshness (`T0`):** Any production registrations, role edits, or store changes occurring after `T0` are unseen; pre-cutover delta verification will be required before any future P1/P3 step.
- **Excluded SaaS Context:** `subscriptions`, `plans`, `warehouses`, and `personal_access_tokens` are intentionally excluded; plan-gating limits (`roles_permission`) and active API session counts are outside V3 SQL audit scope.

---

## 11. Owner Approval Checkpoints (Strict Gated Execution)

| Checkpoint | Gate Owner | Required Evidence Before Advancing |
|---|---|---|
| **Gate 1 — Plan & Slot Sign-Off** | Project Owner | Owner approves `Option A-Minimized` (10 tables + sanitization mapping) and confirms free Hostinger DB slot/quota. |
| **Gate 2 — Export, `T0` Metadata & Sanitization** | Owner / DB Admin | Owner captures `T0` `VERSION()`, `sql_mode`, `ROW_FORMAT`, row counts; exports 10 tables; loads & sanitizes copy; shreds raw dump; verifies Section 7.2 shows `0` unsanitized rows and exact `T0` row-count/FK/index parity. |
| **Gate 3 — `Read only` Account & SSH Config** | Owner | Owner sets `u776743488_pos_audit` user to **Read only** (`SELECT`-only) in hPanel and provisions `chmod 600` `/home/u776743488/.my_rbac_ro.cnf` with zero `.env` exposure. |
| **Gate 4 — Authorized V3 Audit Execution** | Owner -> Antigravity | Owner issues explicit go-ahead; Antigravity verifies `SHOW GRANTS` = `SELECT` on `u776743488_pos_audit.*` only and runs V3 pre-migration queries (`0A–3B`, `4–7D`, `8A-Pre`, `8B` — skipping `3C` & `8A-Post`). |
| **Gate 5 — Post-Audit Teardown** | Owner | Owner removes `~/.my_rbac_ro.cnf`, deletes `u776743488_pos_audit` in hPanel, and confirms only `u776743488_pos` remains. |
| **Gate 6 — Deployment Decision** | Owner | **Production deployment remains `NO-GO`** until audit findings, P1/P3 remediation plan (if needed), and separate migration approval are completed. |

---

*Prepared strictly as a read-only planning document. No production database connection, export, import, user/database creation, SQL execution, credential inspection, or source/migration/Git modification was performed. Local branch `fix/profit-calculation-and-user-role` and `HEAD` `69d79b7d579c14450138bf62db176d45f99558bf` remain preserved.*
