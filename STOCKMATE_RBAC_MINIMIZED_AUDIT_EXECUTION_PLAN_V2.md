# STOCKMATE — FINAL OPTION A-MINIMIZED EXECUTION PLAN (V2 TECHNICAL CORRECTION)

**Project:** `/Users/macminim4/Projects/StockMate_Final`  
**Branch:** `fix/profit-calculation-and-user-role`  
**Baseline HEAD:** `69d79b7d579c14450138bf62db176d45f99558bf`  
**Previous Plan Reviewed:** [STOCKMATE_RBAC_MINIMIZED_AUDIT_EXECUTION_PLAN.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_MINIMIZED_AUDIT_EXECUTION_PLAN.md)  
**Target Audit SQL Package:** [STOCKMATE_RBAC_PRODUCTION_AUDIT_FINAL_QUERIES_V3.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_PRODUCTION_AUDIT_FINAL_QUERIES_V3.md)  
**Verified Host Client Binary:** `/usr/bin/mariadb-dump` (`mariadb-dump from 12.3.4-MariaDB, client 10.20 for Linux (x86_64)`), `/usr/bin/mariadb` (`12.3.4-MariaDB, client 15.2`)  
**Status:** **PREPARATION PLAN ONLY — NO PRODUCTION CONNECTION / NO EXPORT / NO IMPORT / NO USER OR DB CREATED**

---

## 1. Correction Scorecard & Verification Verdicts

| # | Required Technical Correction | Verdict | Summary of Verification / Plan Change |
|---|---|---|---|
| **1** | Validate every `mariadb-dump` option against installed `12.3.4-MariaDB` client (`--set-gtid-purged`, `--routines`, `--events`) | **`PASS`** | Inspected live `/usr/bin/mariadb-dump --help` (`12.3.4-MariaDB`, read-only SSH, zero DB connection). Removed unsupported MySQL-only `--set-gtid-purged=OFF`; replaced invalid `--routines=0` / `--events=0` value arguments with valid MariaDB boolean flags `--skip-routines --skip-events`; added `--no-create-db` (`-n`) and `--create-options` (`-a`). |
| **2** | Use actual hPanel-generated database username in client config (never assume DB name = username) | **`PASS`** | Replaced `user=u776743488_pos_audit` with explicit `<ACTUAL_HPANEL_AUDIT_DB_USER>` decoupled from `database=u776743488_pos_audit`, and added `CURRENT_USER()` vs `DATABASE()` verification gate. |
| **3** | Strengthen `ROW_FORMAT` verification across Source `T0`, Exported DDL, and Imported Audit DB for all 10 tables | **`CONDITIONAL`** | Added mandatory 3-way parity matrix comparing all 10 tables (`ENGINE`, `ROW_FORMAT`, `TABLE_COLLATION`, `CREATE_OPTIONS` / DDL). Any mismatch **blocks** audit execution until resolved. *(Marked `CONDITIONAL` only because live `T0` execution cannot run during preparation-only phase.)* |
| **4** | Strengthen raw dump protection & cleanup language (no SSD/backup `shred` guarantees) | **`PASS`** | Replaced Hostinger-disk staging default with encrypted private local staging (`umask 077`, `chmod 700`/`600`, AES-256 encrypted archive, zero web-root/Git/app-dir placement, single-window retention), and explicitly states `rm -f` / `shred -u` cannot guarantee physical erasure on SSDs, CoW filesystems, journals, or Hostinger backups. |
| **5** | Validate sanitization SQL against exact source DDL (`NOT NULL`, lengths, `UNIQUE`, FKs) | **`PASS`** | Verified every sanitized/preserved column across `users`, `stores`, and `tenants` against repository migrations. Upgraded `tenants.store_id` to full `SHA2(CAST(id AS CHAR), 256)` (`77` chars `<= 255`), added `CAST(id AS CHAR)` typing, and added pre-sanitization `IS_NULLABLE` / sentinel collision guard. |
| **6** | Verify changing `tenants.store_id` does not invalidate any V3 audit query | **`PASS`** | Grepped all 813 lines of `STOCKMATE_RBAC_PRODUCTION_AUDIT_FINAL_QUERIES_V3.md` plus `RoleResolutionService.php` and `EnsureActiveRole.php`: `tenants` is joined **only** on `t.id` in Query `4`; zero V3 queries or RBAC resolution rules reference `tenants.store_id`. |
| **7** | Check actual index definitions (`SUB_PART`, order, `NON_UNIQUE`, `INDEX_TYPE`) and FK column mappings/actions (`UPDATE_RULE`, `DELETE_RULE`) post-import | **`PASS`** | Replaced coarse index-name grouping with full column-order/prefix/nullability/type signature on `information_schema.STATISTICS` and joined `REFERENTIAL_CONSTRAINTS` + `KEY_COLUMN_USAGE` ordered by `ORDINAL_POSITION` for exact FK column & action parity. |
| **8** | Verify all SQL commands against documented MariaDB client/server versions (`12.3.4-MariaDB` & `10.2+`) | **`PASS`** *(static verification)* | Confirmed `ONLY_FULL_GROUP_BY` compliance across every `GROUP BY`, safe `SHOW VARIABLES` handling for variables removed in MariaDB `10.3.1+`/`12.3.4` (`innodb_large_prefix`), standard `INFORMATION_SCHEMA` column compatibility, and explicit `T0` `NO_BACKSLASH_ESCAPES` gate. *(Live server `VERSION()` on `u776743488_pos` remains `UNVERIFIED` until Gate 2.)* |

---

## 2. Authorized Scope (Exact 10 Tables)

Only these **10 tables** from `u776743488_pos` are included in `u776743488_pos_audit`:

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

All secrets, token, PII-heavy business, and financial tables (`personal_access_tokens`, `password_resets`, `sadmin_settings`, `settings`, `sms_settings`, `customers`, `suppliers`, `sales`, `purchases`, `expenses`, `subscriptions`, `system_backups`, etc.) remain **100% excluded**.

---

## 3. Correction 1 Detail — Validated `mariadb-dump` Options (`12.3.4-MariaDB`)

Inspected directly against `/usr/bin/mariadb-dump --help` (`mariadb-dump from 12.3.4-MariaDB, client 10.20 for Linux (x86_64)`):

| V1 Option | `12.3.4-MariaDB` Status | V2 Corrected Option | Verified Behavior in `mariadb-dump 12.3.4 --help` |
|---|---|---|---|
| `--set-gtid-purged=OFF` | **INVALID (MySQL-only)** | *(Removed; optional `--skip-gtid` or omit)* | Unsupported in MariaDB `mariadb-dump`; causes unknown option failure. MariaDB uses boolean `--gtid` (default `FALSE`). |
| `--routines=0` | **INVALID VALUE SYNTAX** | `--skip-routines` | `--routines` (`-R`) is a pure boolean flag defaulting to `FALSE` (does not take `=0`). `--skip-routines` defensively disables even if enabled in `/etc/my.cnf`. |
| `--events=0` | **INVALID VALUE SYNTAX** | `--skip-events` | `--events` (`-E`) is a pure boolean flag defaulting to `FALSE` (does not take `=0`). `--skip-events` defensively disables. |
| `--single-transaction` | Valid (`FALSE` default) | `--single-transaction` | Consistent InnoDB snapshot; automatically disables `--lock-tables`. |
| `--quick` | Valid (`TRUE` default) | `--quick` | Streams rows directly without full-table memory buffering. |
| `--no-tablespaces` (`-y`) | Valid (`FALSE` default) | `--no-tablespaces` | Skips tablespace info (avoids needing `PROCESS` privilege on shared Hostinger). |
| `--skip-triggers` | Valid (`triggers TRUE` default) | `--skip-triggers` | Prevents dumping table triggers (`triggers` defaults `TRUE`). |
| `--hex-blob` | Valid (`FALSE` default) | `--hex-blob` | Hex-encodes binary columns cleanly. |
| `--default-character-set=utf8mb4` | Valid (`utf8mb4` default) | `--default-character-set=utf8mb4` | Ensures lossless `utf8mb4` dump encoding. |
| *(Added)* | Valid (`TRUE` default) | `--create-options` | Ensures MariaDB `CREATE TABLE` options (`ENGINE`, `AUTO_INCREMENT`, explicit `ROW_FORMAT`, etc.) are always emitted even if overridden globally. |
| *(Added)* | Valid (`FALSE` default) | `--no-create-db` | Suppresses `CREATE DATABASE` / `USE u776743488_pos;` headers so imports safely target only the selected staging/audit database. |

### Verified MariaDB `12.3.4` Export Command (Owner/Admin Session Only)

> Put `--defaults-file=...` **first** if using an option file (`mariadb-dump --help` requires `--defaults-file=#` / `--defaults-extra-file=#` / `--defaults-group-suffix=#` before remaining options). Never pass passwords on the CLI.

```bash
mariadb-dump \
  --defaults-file=/path/to/private_export_ro.cnf \
  --single-transaction \
  --quick \
  --no-tablespaces \
  --no-create-db \
  --create-options \
  --skip-triggers \
  --skip-routines \
  --skip-events \
  --skip-gtid \
  --hex-blob \
  --default-character-set=utf8mb4 \
  u776743488_pos \
  tenants users stores user_stores roles permissions \
  model_has_roles model_has_permissions role_has_permissions migrations \
  > rbac_10_tables_raw.sql
```

*(Because `--triggers` defaults ON and `events`/`routines`/`gtid` default OFF, `--skip-triggers --skip-routines --skip-events --skip-gtid` guarantees zero stored routines, events, triggers, or GTID session commands leak into the audit import even if local `/etc/my.cnf` sets them.)*

---

## 4. Exact Table-by-Table Schema Preservation Checklist

Every table **must** be created in `u776743488_pos_audit` from the live `CREATE TABLE` DDL captured from `u776743488_pos`, preserving exact column definitions, `NULL`/`NOT NULL`, defaults, `PRIMARY KEY`, secondary/unique indexes (exact column order, prefix `SUB_PART`, `INDEX_TYPE`), foreign keys (`UPDATE_RULE`, `DELETE_RULE`), `ENGINE`, `TABLE_COLLATION`, and `ROW_FORMAT`.

| # | Table | Migration-Verified Columns & Constraints | Non-Negotiable Preservation Targets |
|---|---|---|---|
| 1 | `tenants` | `id` (`VARCHAR(255)` PK), `store_id` (`VARCHAR(255)` `NOT NULL UNIQUE`), `created_at`, `updated_at`, `data` (`JSON`/MariaDB `LONGTEXT` nullable) | PK (`id`), `UNIQUE` index on `store_id`, `ENGINE`, `TABLE_COLLATION`, `ROW_FORMAT` |
| 2 | `users` | `id` (`BIGINT UNSIGNED` AI PK), `first_name` (`VARCHAR(255)` `NOT NULL`), `last_name` (`VARCHAR(255)` nullable), `email` (`VARCHAR(255)` `NOT NULL UNIQUE`), `phone` (`VARCHAR(255)` nullable), `region` (`VARCHAR(255)` nullable), `email_verified_at` (`TIMESTAMP` nullable), `password` (`VARCHAR(255)` `NOT NULL`), `tenant_id` (`VARCHAR(255)` nullable, FK `-> tenants(id)` `CASCADE/CASCADE`), `remember_token` (`VARCHAR(100)` nullable), `language` (`VARCHAR(255)` default `'en'`), `status` (`TINYINT(1)` default `1`), `store_limit_override` (`INT` nullable), `is_default` (`TINYINT(1)` default `0`), `created_at`, `updated_at` | PK (`id`), `UNIQUE` on `email`, FK `users_tenant_id_foreign`, exact `status`/`tenant_id` values, `ENGINE`, `TABLE_COLLATION`, `ROW_FORMAT` |
| 3 | `stores` | `id` (`BIGINT UNSIGNED` AI PK), `name` (`VARCHAR(255)` `NOT NULL`), `tenant_id` (`VARCHAR(255)` nullable, FK `-> tenants(id)` `CASCADE/CASCADE`), `user_id` (`BIGINT UNSIGNED` `NOT NULL`, FK `-> users(id)` `CASCADE/CASCADE`), `status` (`TINYINT(1)` default `1`), profile columns (`display_name`, `logo_path`, `description`, `phone`, `alt_phone`, `email`, `website`, `address_line`, `holding_number`, `area`, `city`, `postal_code`, `country`, `business_registration_number`, `bin_vat_number`, `tin_number`, `currency_id` [no FK], `invoice_header_text`, `invoice_footer_text`, `show_logo`, `show_address`, `show_contact`, `default_print_format`), `created_at`, `updated_at` | PK (`id`), FKs `tenant_id -> tenants(id)` and `user_id -> users(id)`, `ENGINE`, `TABLE_COLLATION`, `ROW_FORMAT` |
| 4 | `user_stores` | `id` (`BIGINT UNSIGNED` AI PK), `user_id` (`BIGINT UNSIGNED`, FK `-> users(id)` `CASCADE/CASCADE`), `store_id` (`BIGINT UNSIGNED`, FK `-> stores(id)` `CASCADE/CASCADE`), `created_at`, `updated_at` | PK (`id`), FKs `user_id -> users(id)` and `store_id -> stores(id)`, exact rows (including any duplicate `(user_id, store_id)` rows), `ENGINE`, `ROW_FORMAT` |
| 5 | `roles` | `id` (`BIGINT UNSIGNED` AI PK), `name` (`VARCHAR` `NOT NULL`), `tenant_id` (`VARCHAR(255)` nullable, FK `-> tenants(id)` `CASCADE/CASCADE`), `display_name` (`VARCHAR` nullable), `guard_name` (`VARCHAR` `NOT NULL` default `'web'`), `created_at`, `updated_at` *(pre-`000001`; `config/permission.php` has `'teams' => false`)* | PK (`id`), FK `tenant_id -> tenants(id)`, exact `VARCHAR` lengths & collations (for `#1071` check), all existing indexes, `ENGINE`, `ROW_FORMAT` |
| 6 | `permissions` | `id` (`BIGINT UNSIGNED` AI PK), `name` (`VARCHAR` `NOT NULL`), `display_name` (`VARCHAR` nullable), `guard_name` (`VARCHAR` `NOT NULL` default `'web'`), `created_at`, `updated_at` | PK (`id`), exact `VARCHAR` lengths/collations, `ENGINE`, `ROW_FORMAT` |
| 7 | `model_has_roles` | `role_id` (`BIGINT UNSIGNED`, FK `-> roles(id)` `CASCADE`), `model_type` (`VARCHAR(255)`), `model_id` (`BIGINT UNSIGNED`); secondary index `(model_id, model_type)`; PK `(role_id, model_id, model_type)` | Composite PK + secondary index, FK `role_id -> roles(id)`, verbatim `model_type` backslash strings, `ENGINE`, `ROW_FORMAT` |
| 8 | `model_has_permissions` | `permission_id` (`BIGINT UNSIGNED`, FK `-> permissions(id)` `CASCADE`), `model_type` (`VARCHAR(255)`), `model_id` (`BIGINT UNSIGNED`); secondary index `(model_id, model_type)`; PK `(permission_id, model_id, model_type)` | Composite PK + secondary index, FK `permission_id -> permissions(id)`, verbatim `model_type` strings, `ENGINE`, `ROW_FORMAT` |
| 9 | `role_has_permissions` | `permission_id` (`BIGINT UNSIGNED`, FK `-> permissions(id)` `CASCADE`), `role_id` (`BIGINT UNSIGNED`, FK `-> roles(id)` `CASCADE`); PK `(permission_id, role_id)` | Composite PK, FKs `permission_id -> permissions(id)` & `role_id -> roles(id)`, `ENGINE`, `ROW_FORMAT` |
| 10 | `migrations` | `id` (`INT UNSIGNED` AI PK), `migration` (`VARCHAR(255)`), `batch` (`INT`) | PK (`id`), exact rows/order for Query `7D`, `ENGINE`, `ROW_FORMAT` |

---

## 5. Corrections 5 & 6 Detail — DDL-Validated Sanitization & `tenants.store_id` Verification

### 5.1 Pre-Sanitization DDL & Sentinel Check (Mandatory Before Running `UPDATE`)

Run against the **staging/audit copy only** (`SELECT DATABASE()` must **NOT** be `u776743488_pos`):

```sql
-- Verify target database is NOT production, and inspect nullability / max lengths of columns about to be sanitized
SELECT DATABASE() AS current_db;

SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, CHARACTER_MAXIMUM_LENGTH
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND (
    (TABLE_NAME = 'users' AND COLUMN_NAME IN ('id', 'first_name', 'last_name', 'email', 'phone', 'region', 'password', 'remember_token', 'email_verified_at'))
    OR (TABLE_NAME = 'stores' AND COLUMN_NAME IN ('id', 'name', 'display_name', 'logo_path', 'description', 'phone', 'alt_phone', 'email', 'website',
         'address_line', 'holding_number', 'area', 'city', 'postal_code', 'country',
         'business_registration_number', 'bin_vat_number', 'tin_number', 'invoice_header_text', 'invoice_footer_text'))
    OR (TABLE_NAME = 'tenants' AND COLUMN_NAME IN ('id', 'store_id', 'data'))
  )
ORDER BY TABLE_NAME, ORDINAL_POSITION;

-- Check zero pre-existing sentinel collisions on UNIQUE columns (must return 0)
SELECT
  (SELECT COUNT(*) FROM users WHERE email LIKE 'audit_user_%@sanitized.local') AS existing_sentinel_user_emails,
  (SELECT COUNT(*) FROM tenants WHERE store_id LIKE 'audit_tenant_%') AS existing_sentinel_tenant_store_ids;
```

### 5.2 DDL-Validated Field-Level Sanitization Mapping (`users`, `stores`, `tenants`)

Every replacement value was checked against exact repository migration nullability, length limits, `UNIQUE` constraints, and foreign-key dependencies:

1. **`users` (no sanitized column is an FK target; `email` is `NOT NULL UNIQUE` `VARCHAR(255)`):**
   - `first_name` (`VARCHAR(255) NOT NULL`) -> `CONCAT('User_', CAST(id AS CHAR))` *(max 25 chars)*
   - `last_name` (`VARCHAR(255) NULL`) -> `NULL`
   - `email` (`VARCHAR(255) NOT NULL UNIQUE`) -> `CONCAT('audit_user_', CAST(id AS CHAR), '@sanitized.local')` *(max 47 chars; deterministic & globally unique per `id`)*
   - `phone` (`VARCHAR(255) NULL`), `region` (`VARCHAR(255) NULL`), `remember_token` (`VARCHAR(100) NULL`), `email_verified_at` (`TIMESTAMP NULL`) -> `NULL`
   - `password` (`VARCHAR(255) NOT NULL`) -> `'$2y$10$SANITIZEDAUDITONLYHASH0000000000000000000000000000000'` *(60 chars `<= 255`)*
   - **Immutable in `users`:** `id`, `tenant_id`, `status`, `language`, `store_limit_override`, `is_default`, `created_at`, `updated_at`
2. **`stores` (no sanitized column has a `UNIQUE` index or FK target):**
   - `name` (`VARCHAR(255) NOT NULL`) -> `CONCAT('Store_', CAST(id AS CHAR))` *(max 26 chars)*
   - `display_name`, `logo_path`, `description`, `phone`, `alt_phone`, `email`, `website`, `address_line`, `holding_number`, `area`, `city`, `postal_code`, `country`, `business_registration_number`, `bin_vat_number`, `tin_number`, `invoice_header_text`, `invoice_footer_text` *(all explicitly `nullable()` in `2026_12_05_180000_add_profile_fields_to_stores_table.php`)* -> `NULL`
   - **Immutable in `stores`:** `id`, `tenant_id`, `user_id`, `status`, `currency_id`, `show_logo`, `show_address`, `show_contact`, `default_print_format`, `created_at`, `updated_at`
3. **`tenants` (`store_id` is `VARCHAR(255) NOT NULL UNIQUE`; `data` is nullable JSON/`LONGTEXT`; neither is an FK target):**
   - `store_id` (`VARCHAR(255) NOT NULL UNIQUE`) -> `CONCAT('audit_tenant_', SHA2(CAST(id AS CHAR), 256))` *(77 chars `<= 255`, full 256-bit SHA2 deterministic uniqueness instead of truncated 24-char hex)*
   - `data` (`nullable`) -> `NULL`
   - **Immutable in `tenants`:** `id` (`VARCHAR(255) PK`, referenced by FKs on `users`, `stores`, `roles`)

> **Guard for Non-Standard Live Columns:** If the Section 5.1 `IS_NULLABLE` check finds any column on `u776743488_pos_audit` unexpectedly altered to `NOT NULL` in historical production DDL, substitute a deterministic non-PII non-null sentinel (e.g., `''` or `'SANITIZED'`) instead of `NULL` before running `UPDATE`.

### 5.3 Sanitization SQL Script (Staging / Audit DB ONLY — Never Production `u776743488_pos`)

```sql
-- Execute ONLY after verifying SELECT DATABASE() is the isolated staging or u776743488_pos_audit DB!
START TRANSACTION;

UPDATE users SET
  first_name = CONCAT('User_', CAST(id AS CHAR)),
  last_name = NULL,
  email = CONCAT('audit_user_', CAST(id AS CHAR), '@sanitized.local'),
  phone = NULL,
  region = NULL,
  password = '$2y$10$SANITIZEDAUDITONLYHASH0000000000000000000000000000000',
  remember_token = NULL,
  email_verified_at = NULL;

UPDATE stores SET
  name = CONCAT('Store_', CAST(id AS CHAR)),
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
  store_id = CONCAT('audit_tenant_', SHA2(CAST(id AS CHAR), 256)),
  data = NULL;

COMMIT;
```

### 5.4 Verification That Changing `tenants.store_id` Does Not Affect V3 Audit Queries (`PASS`)

Verified across all 813 lines of [STOCKMATE_RBAC_PRODUCTION_AUDIT_FINAL_QUERIES_V3.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_PRODUCTION_AUDIT_FINAL_QUERIES_V3.md), [RoleResolutionService.php](file:///Users/macminim4/Projects/StockMate_Final/app/Services/Rbac/RoleResolutionService.php), and [EnsureActiveRole.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Middleware/EnsureActiveRole.php):
- In V3 SQL `0A–8B`, `tenants` is referenced **only** in Query `4` (`roles r LEFT JOIN tenants t ON t.id = r.tenant_id` and `users u LEFT JOIN tenants t ON t.id = u.tenant_id`).
- **Zero** V3 queries read `tenants.store_id` or `tenants.data`.
- **Zero** code paths in `RoleResolutionService.php` or `EnsureActiveRole.php` read `tenants.store_id`.
- *(Note: Non-V3 application code in `UserRepository::update()` reads `$user->tenant?->store_id`, which is outside RBAC V3 SQL scope and unaffected for the V3 read-only audit.)*

---

## 6. Correction 3 Detail — Strict `T0` Metadata Capture & 3-Way Blocking `ROW_FORMAT` Gate

### 6.1 Live `T0` Capture on `u776743488_pos` (`SELECT`-Only, MariaDB-Compatible)

```sql
SELECT VERSION() AS live_db_version, NOW() AS snapshot_timestamp_t0;
SELECT @@GLOBAL.sql_mode AS global_sql_mode, @@SESSION.sql_mode AS session_sql_mode;

-- SHOW VARIABLES avoids #1193 Unknown system variable error on variables removed in MariaDB 10.3.1+/12.3.4 (e.g. innodb_large_prefix)
SHOW VARIABLES WHERE Variable_name IN (
  'version',
  'version_comment',
  'innodb_default_row_format',
  'innodb_file_per_table',
  'innodb_large_prefix',
  'character_set_server',
  'collation_server'
);

SELECT TABLE_NAME, ENGINE, ROW_FORMAT, TABLE_COLLATION, CREATE_OPTIONS
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN (
    'tenants', 'users', 'stores', 'user_stores', 'roles',
    'permissions', 'model_has_roles', 'model_has_permissions',
    'role_has_permissions', 'migrations'
  )
ORDER BY TABLE_NAME;
```

### 6.2 Mandatory 3-Way `ROW_FORMAT`, `ENGINE` & `COLLATION` Gate (All 10 Tables)

Before authorizing any V3 audit query on `u776743488_pos_audit`, compare **every one of the 10 tables** across three artifacts:

1. **Artifact A (`Source T0`):** Live `u776743488_pos` `information_schema.TABLES` (`ENGINE`, `ROW_FORMAT`, `TABLE_COLLATION`, `CREATE_OPTIONS`).
2. **Artifact B (`Exported DDL`):** Exact `CREATE TABLE` table-option clauses inside the `.sql` dump (`ENGINE=...`, `DEFAULT CHARSET=...`, `COLLATE=...`, explicit or omitted `ROW_FORMAT=...`).
3. **Artifact C (`Imported Audit DB`):** Live `u776743488_pos_audit` `information_schema.TABLES` (`ENGINE`, `ROW_FORMAT`, `TABLE_COLLATION`, `CREATE_OPTIONS`).

**HARD BLOCK RULE:**
- If **any** of the 10 tables differs in `ENGINE`, `ROW_FORMAT`, or `TABLE_COLLATION` across `(A) Source T0`, `(B) Exported DDL`, and `(C) Imported Audit DB` (for example, `Source T0` shows `ROW_FORMAT = Compact` or `Redundant` while `Exported DDL` omitted explicit `ROW_FORMAT=...` and `Imported Audit DB` defaulted to `Dynamic`), **STOP AND BLOCK AUDIT EXECUTION** until resolved:
  1. **Resolution Path 1 (Preferred):** Inject the exact missing `ROW_FORMAT=<T0_ROW_FORMAT>` table option into the `CREATE TABLE` statement of the audit dump and re-import into `u776743488_pos_audit` so `(A) == (B) == (C)` for all 10 tables.
  2. **Resolution Path 2 (If Server Disallows Legacy Format Override):** Document the exact `T0` mismatch per table and require written owner sign-off classifying Query `7A` `ROW_FORMAT` parity as **`BLOCKED` / overridden by Artifact A (`Source T0`)** — never present `u776743488_pos_audit`'s defaulted `Dynamic` as live `u776743488_pos` evidence.

---

## 7. Correction 7 & 8 Detail — MariaDB-Verified Pre/Post-Import Integrity Verification SQL

All SQL below is strictly `SELECT`-only, `ONLY_FULL_GROUP_BY`-compliant, and verified for **MariaDB 10.2–12.3.4** (`12.3.4-MariaDB` client/server).

### 7.1 Capture Baseline Schema Signatures on `u776743488_pos` at `T0` AND Verify identically on `u776743488_pos_audit`

```sql
-- A. Table Engine, Row Format & Collation (compare 10-row output A vs C identically)
SELECT TABLE_NAME, ENGINE, ROW_FORMAT, TABLE_COLLATION, CREATE_OPTIONS
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN (
    'tenants', 'users', 'stores', 'user_stores', 'roles',
    'permissions', 'model_has_roles', 'model_has_permissions',
    'role_has_permissions', 'migrations'
  )
ORDER BY TABLE_NAME;

-- B. Exact Index Definitions (checks index name, uniqueness, type, exact ordered columns, prefix SUB_PART, nullability)
SELECT
  TABLE_NAME,
  INDEX_NAME,
  NON_UNIQUE,
  INDEX_TYPE,
  GROUP_CONCAT(
    CONCAT(
      SEQ_IN_INDEX, ':', COLUMN_NAME,
      CASE WHEN SUB_PART IS NOT NULL THEN CONCAT('(', CAST(SUB_PART AS CHAR), ')') ELSE '' END,
      ':', COALESCE(NULLABLE, '')
    )
    ORDER BY SEQ_IN_INDEX
    SEPARATOR ','
  ) AS exact_index_signature
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME IN (
    'tenants', 'users', 'stores', 'user_stores', 'roles',
    'permissions', 'model_has_roles', 'model_has_permissions',
    'role_has_permissions', 'migrations'
  )
GROUP BY TABLE_NAME, INDEX_NAME, NON_UNIQUE, INDEX_TYPE
ORDER BY TABLE_NAME, INDEX_NAME;

-- C. Exact Foreign-Key Definitions & Referential Actions (checks constraint name, ordered FK/ref columns, UPDATE_RULE, DELETE_RULE)
SELECT
  rc.TABLE_NAME,
  rc.CONSTRAINT_NAME,
  rc.REFERENCED_TABLE_NAME,
  rc.UPDATE_RULE,
  rc.DELETE_RULE,
  GROUP_CONCAT(
    CONCAT(kcu.ORDINAL_POSITION, ':', kcu.COLUMN_NAME, '->', kcu.REFERENCED_COLUMN_NAME)
    ORDER BY kcu.ORDINAL_POSITION
    SEPARATOR ','
  ) AS exact_fk_column_mapping
FROM information_schema.REFERENTIAL_CONSTRAINTS rc
INNER JOIN information_schema.KEY_COLUMN_USAGE kcu
  ON kcu.CONSTRAINT_SCHEMA = rc.CONSTRAINT_SCHEMA
 AND kcu.TABLE_NAME = rc.TABLE_NAME
 AND kcu.CONSTRAINT_NAME = rc.CONSTRAINT_NAME
 AND kcu.REFERENCED_TABLE_NAME IS NOT NULL
WHERE rc.CONSTRAINT_SCHEMA = DATABASE()
  AND rc.TABLE_NAME IN (
    'tenants', 'users', 'stores', 'user_stores', 'roles',
    'permissions', 'model_has_roles', 'model_has_permissions',
    'role_has_permissions', 'migrations'
  )
GROUP BY rc.TABLE_NAME, rc.CONSTRAINT_NAME, rc.REFERENCED_TABLE_NAME, rc.UPDATE_RULE, rc.DELETE_RULE
ORDER BY rc.TABLE_NAME, rc.CONSTRAINT_NAME;

-- D. Exact 10-Table Row Counts (must match 1:1 between Source T0 and u776743488_pos_audit)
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

### 7.2 Post-Import Audit-DB Gate Checks (Must Pass on `u776743488_pos_audit` Before V3 Audit Begins)

```sql
-- 1. Confirm ONLY the 10 allowed tables exist in u776743488_pos_audit (unexpected_table_count MUST = 0)
SELECT COUNT(*) AS unexpected_table_count
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME NOT IN (
    'tenants', 'users', 'stores', 'user_stores', 'roles',
    'permissions', 'model_has_roles', 'model_has_permissions',
    'role_has_permissions', 'migrations'
  );

-- 2. Confirm ZERO unsanitized PII / credential fields remain (all 3 counters MUST = 0)
SELECT
  (SELECT COUNT(*) FROM users
   WHERE first_name <> CONCAT('User_', CAST(id AS CHAR))
      OR last_name IS NOT NULL
      OR email <> CONCAT('audit_user_', CAST(id AS CHAR), '@sanitized.local')
      OR phone IS NOT NULL
      OR region IS NOT NULL
      OR remember_token IS NOT NULL
      OR email_verified_at IS NOT NULL
      OR password <> '$2y$10$SANITIZEDAUDITONLYHASH0000000000000000000000000000000') AS unsanitized_users_cnt,
  (SELECT COUNT(*) FROM stores
   WHERE name <> CONCAT('Store_', CAST(id AS CHAR))
      OR display_name IS NOT NULL OR logo_path IS NOT NULL OR description IS NOT NULL
      OR phone IS NOT NULL OR alt_phone IS NOT NULL OR email IS NOT NULL OR website IS NOT NULL
      OR address_line IS NOT NULL OR holding_number IS NOT NULL OR area IS NOT NULL
      OR city IS NOT NULL OR postal_code IS NOT NULL OR country IS NOT NULL
      OR business_registration_number IS NOT NULL OR bin_vat_number IS NOT NULL
      OR tin_number IS NOT NULL OR invoice_header_text IS NOT NULL
      OR invoice_footer_text IS NOT NULL) AS unsanitized_stores_cnt,
  (SELECT COUNT(*) FROM tenants
   WHERE data IS NOT NULL
      OR store_id <> CONCAT('audit_tenant_', SHA2(CAST(id AS CHAR), 256))) AS unsanitized_tenants_cnt;
```

---

## 8. Corrections 2 & 4 Detail — Provisioning, Raw Dump Protection & Cleanup

### 8.1 Separate Audit DB & Actual hPanel Username Checklist (`Correction 2`)

1. Confirm available MySQL/MariaDB database slot and storage quota in Hostinger hPanel.
2. Create dedicated database `u776743488_pos_audit` in hPanel and record the **actual hPanel-assigned MySQL/MariaDB username** (`<ACTUAL_HPANEL_AUDIT_DB_USER>` — **never** assume username equals database name `u776743488_pos_audit`).
3. Import the already-sanitized 10-table SQL into `u776743488_pos_audit` (or sanitize in `u776743488_pos_audit` immediately if remote staging was unavoidable), then set `<ACTUAL_HPANEL_AUDIT_DB_USER>` in Hostinger hPanel (`Databases -> Connection -> Access -> Change`) to **Read only** (`SELECT` only, zero `INSERT`/`UPDATE`/`DELETE`/`Structure`/`Advanced`), with `External connections` disabled.
4. Create `/home/u776743488/.my_rbac_ro.cnf` (`chmod 600`) with the exact hPanel username:
   ```ini
   [client_rbac_ro]
   user=<ACTUAL_HPANEL_AUDIT_DB_USER>
   password=<ACTUAL_HPANEL_AUDIT_DB_PASSWORD>
   socket=/var/lib/mysql/mysql.sock
   database=u776743488_pos_audit
   ```
5. Pre-audit `SELECT`-only verification over SSH (`hostinger-stockmate`):
   ```bash
   mariadb --defaults-file=/home/u776743488/.my_rbac_ro.cnf --defaults-group-suffix=_rbac_ro \
     -e "SELECT CURRENT_USER(), DATABASE(); SHOW GRANTS FOR CURRENT_USER();"
   ```
   Confirm `DATABASE()` is `u776743488_pos_audit`, `CURRENT_USER()` matches `<ACTUAL_HPANEL_AUDIT_DB_USER>@localhost`, and `SHOW GRANTS` permits **only** `USAGE` + `SELECT` on `` `u776743488_pos_audit`.* ``.

### 8.2 Raw Dump Protection, Retention & Honest Cleanup Procedure (`Correction 4`)

1. **Encrypted Private Staging (Strongly Preferred):**
   - Perform `mariadb-dump` -> temporary raw SQL -> local isolated sanitization inside an encrypted local admin volume (e.g., macOS FileVault encrypted volume / AES-256 encrypted directory with `umask 077`, `chmod 700` dir, `chmod 600` files) so un-sanitized production rows (`users`, `stores`, `tenants`) never remain unencrypted on shared Hostinger disk.
   - If dumped briefly on Hostinger before transfer, encrypt immediately (`gpg -c --cipher-algo AES256` or encrypted archive) inside a `chmod 700` directory outside web/app paths, download over SCP/SFTP, and unlink the remote raw copy immediately.
2. **Prohibited Locations:** Never place raw or sanitized `.sql` files inside `/home/u776743488/domains/ddgbd.com/public_html/`, `/home/u776743488/pos_ddgbd_app/`, `/tmp` (shared temp), or `/Users/macminim4/Projects/StockMate_Final` (Git workspace).
3. **Controlled Retention:** Maximum lifetime of raw pre-sanitized SQL = single Gate 2 staging window (`< 1 hour`). Delete raw SQL immediately after verifying Section 7.2 (`unsanitized_*_cnt = 0`).
4. **Honest Teardown & SSD/Backup Limitation:**
   - Remove `.my_rbac_ro.cnf` (`rm -f /home/u776743488/.my_rbac_ro.cnf && test ! -f /home/u776743488/.my_rbac_ro.cnf`), remove any temporary `.sql` files and staging dirs (`rm -f` / `shred -u`), and delete `u776743488_pos_audit` in Hostinger hPanel (`Databases` UI, verifying its linked hPanel user is removed and only `u776743488_pos` remains).
   - **Mandatory Disclaimer:** `rm -f` and `shred -u` only unlink and best-effort overwrite OS file blocks; they **cannot guarantee physical erasure** on SSD/NVMe wear-leveling blocks, copy-on-write filesystems, filesystem journals, or automated Hostinger platform backups/snapshots taken during the retention window. Avoiding unencrypted raw PII placement on shared Hostinger storage in the first place is the primary control.

---

## 9. V3 Audit Query Applicability & Minimized-Copy Limitations

Reference: [STOCKMATE_RBAC_PRODUCTION_AUDIT_FINAL_QUERIES_V3.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_PRODUCTION_AUDIT_FINAL_QUERIES_V3.md)

| V3 Query Section | Eligible on `u776743488_pos_audit`? | Classification | Explicit Limitations & Conditions |
|---|---|---|---|
| **0A** (`VERSION()`, `@@sql_mode`) | **YES** *(must match `T0`)* | `EXACT` only if verified vs `T0` | Stop if `NO_BACKSLASH_ESCAPES` is active or `sql_mode` / server version diverges from `T0`. |
| **0B**, **0C** (`model_type`, `guard_name`) | **YES** | `EXACT` (as of `T0`) | Unmodified columns on `model_has_roles`, `model_has_permissions`, `roles`, `permissions`. |
| **1A**, **1B** (Roleless & duplicate pivots) | **YES** | `EXACT` (as of `T0`) | Mutually exclusive 4-way partition preserved identically. |
| **2** (Roles & direct permissions matrix) | **YES** | `EXACT` (as of `T0`) | Reads unmodified ACL relationships & role permissions. |
| **3A** (Structural role inventory) | **YES** | `EXACT` (as of `T0`) | Unmodified `roles`, `stores`, `model_has_roles`. |
| **3B** (User-specific runtime pair compatibility) | **YES** | `EXACT` except `ESTIMATE_*_AMBIGUOUS_ACTIVE_STORE` (`ESTIMATE`) | Multi-store tenant ambiguity remains `ESTIMATE`. |
| **3C** (Post-`000001` tiers) | **NO — DO NOT RUN** | `UNVERIFIED` | Requires post-`000001` columns absent in pre-migration schema. |
| **4** (11 orphan & FK checks) | **YES** | `EXACT` (as of `T0`) | Only touches the 10 included tables (`tenants.id` preserved). |
| **5A-1**, **5A-2**, **5B**, **5C** (Duplicates & cross-tenant) | **YES** | `EXACT` (as of `T0`) | Pre-aggregated store counts; zero multiplication. |
| **5A-3** (Multi-store scope ambiguity) | **YES** | **`ESTIMATE`** | Never infers `store_scope_id` for `store_cnt > 1`. |
| **6A**, **6B** (Owners, staff, mixed access) | **YES** | `EXACT` (as of `T0`) | Anonymous numeric IDs only; PII columns unused. |
| **7A** (`ENGINE`, `ROW_FORMAT`, `COLLATION`) | **YES** *(gated by Correction 3)* | `CONDITIONAL` unless 3-way `ROW_FORMAT` gate passes | `rbac_audit_logs` absent pre-`000002` (expected). Any `T0` vs audit `ROW_FORMAT` mismatch blocks relying on audit `7A`! |
| **7B**, **7C**, **7D** (Column types, `roles` indexes, `admin`/perms/`migrations`) | **YES** | `EXACT` (as of `T0`) | All lengths, indexes, `roles`, `permissions`, `migrations` preserved verbatim. |
| **8A-Pre** (Pre-`000001` lockout simulation) | **YES** | `EXACT` except `ESTIMATE_AMBIGUOUS_ACTIVE_STORE` (`ESTIMATE`) | SQL simulation only; excludes active Sanctum tokens (`personal_access_tokens` intentionally excluded). |
| **8A-Post** (Post-`000001` lockout simulation) | **NO — DO NOT RUN** | `UNVERIFIED` | Requires post-`000001` `roles` columns. |
| **8B** (Multi-store & duplicate pivot detector) | **YES** | `EXACT` (as of `T0`) | Preserved verbatim (`stores`, `user_stores`, `model_has_roles`). |

---

## 10. Owner Approval Checkpoints

| Checkpoint | Gate Owner | Mandatory Sign-Off Criteria |
|---|---|---|
| **Gate 1 — V2 Plan & DB Slot Approval** | Project Owner | Approves `V2` plan (`10` tables, encrypted staging, actual hPanel username pattern) and confirms free Hostinger DB slot/quota. |
| **Gate 2 — `T0` Metadata, Dump, Sanitization & 3-Way `ROW_FORMAT` Gate** | Owner / DB Admin | Captures `T0` metadata (`VERSION()`, `sql_mode`, `TABLES`, `STATISTICS`, `REFERENTIAL_CONSTRAINTS`, row counts); exports via verified `mariadb-dump 12.3.4` flags; sanitizes PII cleanly; passes Section 6.2 3-way `ROW_FORMAT` parity + Section 7.1/7.2 index/FK/zero-PII verification; deletes raw dump. |
| **Gate 3 — hPanel `Read only` Lock & `.my_rbac_ro.cnf`** | Owner | Sets `<ACTUAL_HPANEL_AUDIT_DB_USER>` to **Read only** (`SELECT` only) on `u776743488_pos_audit`, disables external IP access, places `chmod 600` `~/.my_rbac_ro.cnf`, and verifies `SHOW GRANTS` = `SELECT` on `u776743488_pos_audit.*` only. |
| **Gate 4 — Authorized Pre-Migration V3 Audit Execution** | Owner -> Antigravity | Owner grants explicit audit run approval; Antigravity executes `0A–3B`, `4–7D`, `8A-Pre`, `8B` (skipping `3C` & `8A-Post`) and reports `EXACT`/`ESTIMATE`/`UNVERIFIED` results without PII. |
| **Gate 5 — Cleanup & Audit DB Teardown** | Owner | Deletes `~/.my_rbac_ro.cnf`, temp staging artifacts, and `u776743488_pos_audit` in hPanel; confirms only `u776743488_pos` remains and `.env` was never accessed. |
| **Gate 6 — Production Deployment Gate** | Owner | **Production deployment remains `NO-GO`** pending audit findings review and separate P1/P3/migration authorization. |

---

*Prepared strictly as a read-only planning correction. Verified `mariadb-dump` CLI flags against installed `12.3.4-MariaDB` binary help without opening any database connection or accessing credentials/secrets. Zero exports, imports, DB/user creations, privilege changes, source edits, or Git mutations occurred. Branch `fix/profit-calculation-and-user-role` and `HEAD` `69d79b7d579c14450138bf62db176d45f99558bf` remain intact.*
