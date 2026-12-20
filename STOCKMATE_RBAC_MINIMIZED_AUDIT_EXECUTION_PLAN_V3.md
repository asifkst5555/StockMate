# STOCKMATE — FINAL OPTION A-MINIMIZED EXECUTION PLAN (V3 FINAL SAFETY CORRECTION)

**Project:** `/Users/macminim4/Projects/StockMate_Final`  
**Branch:** `fix/profit-calculation-and-user-role`  
**Baseline HEAD:** `69d79b7d579c14450138bf62db176d45f99558bf`  
**Supersedes:** [STOCKMATE_RBAC_MINIMIZED_AUDIT_EXECUTION_PLAN_V2.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_MINIMIZED_AUDIT_EXECUTION_PLAN_V2.md)  
**Target Audit SQL Package:** [STOCKMATE_RBAC_PRODUCTION_AUDIT_FINAL_QUERIES_V3.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_PRODUCTION_AUDIT_FINAL_QUERIES_V3.md)  
**Verified Client Binaries:** Remote `/usr/bin/mariadb-dump` (`12.3.4-MariaDB, client 10.20`), `/usr/bin/mariadb` (`12.3.4-MariaDB, client 15.2`); Local `OpenSSL 4.1.0` (`gpg` absent locally)  
**Status:** **PREPARATION & DOCUMENTATION ONLY — NO DB CONNECTION / NO SQL OR DUMP EXECUTED / NO DB OR USER CREATED**

---

## 1. Correction Scorecard (`1–9` Explicit Verdicts)

| # | Required V3 Safety Correction | Verdict | Resolution & Evidence |
|---|---|---|---|
| **1** | Eliminate contradiction between remote `mariadb-dump` file redirect and encrypted local staging | **`PASS`** | Removed `> rbac_10_tables_raw.sql` disk write completely. Replaced with stdout-only SSH streaming into local encrypted staging (`mariadb-dump ...` stdout -> SSHv2 transport -> local `gzip -c \| openssl enc -aes-256-cbc -pbkdf2`), so unencrypted raw SQL never lands on Hostinger's disk. |
| **2** | Design secure encrypted streaming workflow keeping raw SQL off Hostinger disk | **`PASS`** | Specified exact SSH-tunneled / stdout-piped `mariadb-dump \| gzip` stream encrypted locally with `OpenSSL 4.1.0` (`-pass file:` / `fd:3`, `chmod 700`/`600`, `umask 077`, FileVault-backed private staging dir), with zero intermediate unencrypted `.sql` files on Hostinger. |
| **3** | Specify exact source database read-only access prerequisite (do not assume SSH = DB access) | **`PASS`** | Explicitly distinguishes OS SSH authentication (`hostinger-stockmate`) from MariaDB authentication (`u776743488_pos`), forbids `.env` / app credential reuse, requires explicit `SELECT`-only source authorization, and provides the owner-executed hPanel Backup/phpMyAdmin fallback when shared hosting's 1-user-per-DB limit prevents adding a second DB user on `u776743488_pos`. |
| **4** | Separate source export access, audit import/sanitization access, and final audit `SELECT`-only access | **`PASS`** | Enforces a **3-Profile Access Separation Model** (`Profile 1: src_ro` on `u776743488_pos`, `Profile 2: staging_sanitization_rw` on local isolated staging / `u776743488_pos_audit` during Gate 2 only, `Profile 3: client_rbac_ro` on `u776743488_pos_audit` after hPanel `Read only` lock) with non-overlapping credential files and teardown timing. |
| **5** | Ensure sanitized audit DB can never be confused with production DB | **`PASS`** | Enforces distinct DB names (`u776743488_pos` vs `u776743488_pos_audit`), distinct hPanel username (`<ACTUAL_HPANEL_AUDIT_DB_USER>`), `--no-create-db` (`-n`), `[client_rbac_ro]` isolated option file, and mandatory pre-write/pre-audit SQL structural guards verifying `DATABASE() <> 'u776743488_pos'` AND **0** excluded business tables (`sales`, `purchases`, `personal_access_tokens`) exist in target schema. |
| **6** | Explicit 3-way parity checks (`Source T0`, `Exported DDL`, `Imported Schema`) | **`CONDITIONAL`** | Defined complete SQL & DDL verification across all 10 tables (`ENGINE`, `ROW_FORMAT`, `TABLE_COLLATION`, `CREATE_OPTIONS`, `COLUMN_TYPE`/`IS_NULLABLE`, ordered `STATISTICS` signatures, ordered `REFERENTIAL_CONSTRAINTS`+`KEY_COLUMN_USAGE` FK actions, and exact row counts) with hard blocking on mismatch. *(Marked `CONDITIONAL` strictly because live `T0` & import checks remain unexecuted in this prep-only phase.)* |
| **7** | Preserve all existing production records (zero production sanitization/updates) | **`PASS`** | Enforces strict `SELECT`-only contact on `u776743488_pos` (`Profile 1`), places sanitization strictly after structural `non-production` table guard inside disposable staging/audit DB, and requires post-run verification that `u776743488_pos` `.env`, grants, and row counts are untouched. |
| **8** | Add clear failure & recovery procedures for interrupted export, transfer, import, and cleanup | **`PASS`** | Added full deterministic runbook covering mid-stream export failure, checksum/decrypt corruption, partial import or failed sanitization transaction (`ROLLBACK` + drop/recreate disposable `u776743488_pos_audit` only), and incomplete teardown recovery. |
| **9** | Provide `PASS`/`CONDITIONAL`/`FAIL` scorecard & final `GO`/`NO-GO` recommendation | **`PASS`** | Included full per-correction verdicts, technical findings, and clear separation between V3 Plan readiness (`CONDITIONAL GO` for owner-gated preparation) and live audit/production deployment (`NO-GO`). |

---

## 2. Technical Findings Driving V3 Corrections

1. **V2 Raw-File Contradiction Resolved:** V2 Section 3 wrote `> rbac_10_tables_raw.sql` on stdout redirection before encryption, contradicting V2 Section 8.2's prohibition against unencrypted raw PII on Hostinger storage. V3 eliminates any intermediate disk file on Hostinger by streaming `mariadb-dump` stdout directly over SSH into local gzip + OpenSSL `AES-256-CBC` (`-pbkdf2`).
2. **Host Binary & Encryption Tool Parity Verified:** Host `/usr/bin/mariadb-dump` (`12.3.4-MariaDB`) rejects MySQL `--set-gtid-purged=OFF` and `--routines=0`/`--events=0`; V3 retains verified `--skip-routines --skip-events --skip-triggers --skip-gtid --no-create-db --create-options`. Locally, `gpg` is absent (`OpenSSL 4.1.0` present), so V3 uses verified `openssl enc -aes-256-cbc -pbkdf2 -iter 100000 -salt -pass file:...` (avoiding stdin conflict with the SQL stream and avoiding CLI password exposure).
3. **SSH != MariaDB Authorization:** Validated SSH key access (`hostinger-stockmate`) only authenticates OS user `u776743488`. Reading `u776743488_pos` requires either an independently provisioned `SELECT`-only MariaDB credential (VPS/admin path) or owner-controlled hPanel Backup / phpMyAdmin 10-table export (shared hosting 1-user-per-DB path), **never** reading `/home/u776743488/pos_ddgbd_app/.env`.
4. **Database Mis-Targeting Guard:** Because the minimized copy contains **only** 10 tables and excludes `sales`, `purchases`, and `personal_access_tokens`, asserting both `DATABASE() <> 'u776743488_pos'` **and** absence of those excluded production tables guarantees no sanitization `UPDATE` can ever run against `u776743488_pos` even under alias/config confusion.

---

## 3. Authorized Scope (Exact 10 Tables) & Production Immutability Rule

Included tables **only**:
1. `tenants` · 2. `users` · 3. `stores` · 4. `user_stores` · 5. `roles` · 6. `permissions` · 7. `model_has_roles` · 8. `model_has_permissions` · 9. `role_has_permissions` · 10. `migrations`

- **Absolute Production Preservation Rule:** `u776743488_pos` **MUST NEVER** receive `INSERT`, `UPDATE`, `DELETE`, `REPLACE`, `ALTER`, `CREATE`, `DROP`, `TRUNCATE`, or sanitization queries. Zero existing production records may be modified, locked beyond `--single-transaction` consistent snapshot reads, or cleaned up.

---

## 4. Source Read-Only Access Prerequisite & 3-Profile Access Separation

### 4.1 Explicit Source DB Prerequisite (Do Not Assume SSH = DB Access)

SSH access via `hostinger-stockmate` provides OS shell access only; it **does not** grant MariaDB access to `u776743488_pos`. Before Gate 2 export can occur, **one** of these owner-approved source mechanisms must exist (without reading `.env` or reusing write-capable application credentials):

- **Source Path A (Dedicated `SELECT`-Only Source User — VPS / Admin Privileges Available):**
  Owner provisions a temporary `SELECT`-only user `'u776743488_pos_src_ro'@'localhost'` holding strictly `USAGE` + `SELECT` on the 10 allowed tables of `u776743488_pos` (verify `--single-transaction` + `--no-tablespaces` + `--skip-triggers` + `--skip-routines` + `--skip-events` requires only `SELECT`, zero `LOCK TABLES` / `PROCESS` / write grants), configured briefly in owner-managed `chmod 600` `~/.my_rbac_src_ro.cnf` and revoked immediately after `T0` capture + streamed dump.
- **Source Path B (Owner Native Export — Shared Hostinger 1-User-Per-DB Constraint):**
  If Hostinger hPanel prevents adding a second `SELECT`-only user on `u776743488_pos`, **Antigravity CLI remains blocked from `u776743488_pos`**. The **owner** runs `T0` metadata capture + 10-table export directly via hPanel Backup / phpMyAdmin / private admin session into the owner's encrypted local staging directory, performs sanitization & 3-way schema check locally, imports **only sanitized SQL** into `u776743488_pos_audit`, switches `u776743488_pos_audit` to **Read only**, and authorizes Antigravity strictly for `Profile 3` (`client_rbac_ro`).

### 4.2 Strict 3-Profile Privilege & Credential Separation

| Profile | Role & Owner | Target Database | Permitted Operations | Option File / Identity | Active Window & Teardown |
|---|---|---|---|---|---|
| **Profile 1: Source Export (`src_ro`)** | Owner / Admin Only | `u776743488_pos` *(Source)* | `SELECT` only (`T0` metadata + 10-table `--single-transaction` dump stream) | `/home/u776743488/.my_rbac_src_ro.cnf` (`[client_src_ro]`) or hPanel native owner export | Gate 2 export window only (`< 30m`). Delete `.my_rbac_src_ro.cnf` + `DROP USER` immediately after checksum verify. |
| **Profile 2: Staging / Audit Load & Sanitization (`audit_stage_rw`)** | Owner / Admin Only | Isolated local staging DB *(Preferred)* **or** `u776743488_pos_audit` prior to RO lock | DDL (`CREATE TABLE`) + `INSERT` + sanitization `UPDATE` **on staging/audit copy ONLY** *(zero access to `u776743488_pos`)* | Local staging socket/admin OR hPanel `<ACTUAL_HPANEL_AUDIT_DB_USER>` prior to RO downgrade | Gate 2 load + sanitize only. Immediately shred/unlink temp local staging DB/files & switch hPanel user to **Read only**. |
| **Profile 3: Final V3 Audit (`client_rbac_ro`)** | Antigravity / Audit Operator | `u776743488_pos_audit` **ONLY** | `USAGE` + `SELECT` **only** (V3 SQL `0A–3B`, `4–7D`, `8A-Pre`, `8B`) | `/home/u776743488/.my_rbac_ro.cnf` (`[client_rbac_ro]`, user=`<ACTUAL_HPANEL_AUDIT_DB_USER>`) | Gate 3–4 audit window only. Delete `.my_rbac_ro.cnf` + delete `u776743488_pos_audit` in hPanel at Gate 5. |

---

## 5. Secure Encrypted Streaming & Local Sanitization Workflow (Zero Raw Disk File on Hostinger)

All local temporary files reside exclusively inside a **FileVault-encrypted private local directory** outside `/Users/macminim4/Projects/StockMate_Final` (Git workspace), with `umask 077`, `chmod 700` directory, and `chmod 600` files. **Zero files are written to Hostinger's disk during dump.**

### Step 5.1 — Encrypted Local Staging Directory & Passphrase File (`umask 077`)

1. Owner creates a temporary private local staging dir outside Git (e.g., `$HOME/.stockmate_audit_stage_private`, `chmod 700`) and passphrase file `enc.key` (`chmod 600`) so `openssl enc` never exposes a key in `ps` or conflicts with `stdin` data.

### Step 5.2 — Capture `T0` Metadata + Stream Raw 10 Tables Over SSH -> Encrypted Local Archive

*(Under Source Path A with temporary `src_ro` verified `SELECT`-only on `u776743488_pos`; under Path B, owner performs equivalent `T0` capture + export directly in hPanel and moves export straight into encrypted local staging.)*

1. **Capture `T0` Read-Only Metadata** (saved locally as `t0_live_metadata.txt`, encrypted if desired, contains **zero PII**):
   ```bash
   ssh -o BatchMode=yes hostinger-stockmate \
     "mariadb --defaults-file=/home/u776743488/.my_rbac_src_ro.cnf --defaults-group-suffix=_src_ro -N -B u776743488_pos" \
     < t0_capture_queries.sql > t0_live_metadata.tsv
   ```
2. **Stream 10 Tables Directly Through SSH -> Local Gzip -> Local OpenSSL AES-256 (`0` bytes on Hostinger disk):**
   ```bash
   ssh -o BatchMode=yes hostinger-stockmate \
     "mariadb-dump --defaults-file=/home/u776743488/.my_rbac_src_ro.cnf --defaults-group-suffix=_src_ro \
       --single-transaction --quick --no-tablespaces --no-create-db --create-options \
       --skip-triggers --skip-routines --skip-events --skip-gtid --hex-blob \
       --default-character-set=utf8mb4 \
       u776743488_pos \
       tenants users stores user_stores roles permissions \
       model_has_roles model_has_permissions role_has_permissions migrations" \
     | gzip -c \
     | openssl enc -aes-256-cbc -pbkdf2 -iter 100000 -salt -pass file:"$STAGE_DIR/enc.key" \
       -out "$STAGE_DIR/rbac_10_tables_raw.sql.gz.enc"
   ```
3. **Immediate Profile 1 Teardown:** Verify non-empty archive + footer check by decrypting to stdout inside a pipe (`openssl enc -d ... | gzip -dc | tail -n 5 | grep -q "Dump completed"` — **zero unencrypted raw file written to disk!**), record SHA-256 of `.enc`, and immediately remove `.my_rbac_src_ro.cnf` and revoke/drop `u776743488_pos_src_ro`.

### Step 5.3 — Sanitize Inside Isolated Disposable Local Staging Container (`Zero Unsanitized PII Uploaded`)

1. Start an ephemeral local Docker MariaDB `12.3` container (`127.0.0.1`-bound only, no host mounts, no `public` ports) with an isolated staging DB `rbac_sanitize_stage` (`Profile 2` only).
2. Pipe decrypted stream directly from memory into the isolated local container (`openssl enc -d ... | gzip -dc | docker exec -i ... mariadb rbac_sanitize_stage`) — **again, zero unencrypted `.sql` file hits disk**.
3. Run the **Target-Isolation Guard** (`DATABASE() = 'rbac_sanitize_stage'`, `excluded_business_tables = 0`), verify DDL (`IS_NULLABLE`, lengths, zero sentinel collisions), then execute the **Sanitization Transaction** (`users`, `stores`, `tenants.store_id` + `tenants.data`) inside `rbac_sanitize_stage`.
4. Verify Section 7.2 `unsanitized_users_cnt = 0`, `unsanitized_stores_cnt = 0`, `unsanitized_tenants_cnt = 0`, **and** apply any explicit `ROW_FORMAT=<T0_ROW_FORMAT>` alignment needed per Section 6.2.
5. Dump **sanitized-only** `rbac_10_tables_sanitized.sql` from `rbac_sanitize_stage`, verify `CREATE TABLE` list = exact 10 tables and zero `CREATE DATABASE` / `USE` statements, destroy the raw `.sql.gz.enc` + ephemeral local container, then import `rbac_10_tables_sanitized.sql` into Hostinger `u776743488_pos_audit` and switch `<ACTUAL_HPANEL_AUDIT_DB_USER>` to **Read only**!

---

## 6. Explicit 3-Way Schema Parity & Anti-Confusion Verification

### 6.1 Mandatory Anti-Confusion Guards (Before ANY Staging Write OR Final Audit Query)

Run inside target connection (`Profile 2` before sanitizing, AND `Profile 3` before V3 audit):

```sql
-- MUST return database <> 'u776743488_pos', non_rbac_prod_tables_cnt = 0, and exact_10_rbac_tables_cnt = 10
SELECT
  DATABASE() AS active_database,
  CURRENT_USER() AS active_db_user,
  (SELECT COUNT(*) FROM information_schema.TABLES
   WHERE TABLE_SCHEMA = DATABASE()
     AND TABLE_NAME IN ('sales', 'purchases', 'expenses', 'customers', 'personal_access_tokens', 'settings')) AS non_rbac_prod_tables_cnt,
  (SELECT COUNT(*) FROM information_schema.TABLES
   WHERE TABLE_SCHEMA = DATABASE()
     AND TABLE_NAME IN (
       'tenants', 'users', 'stores', 'user_stores', 'roles',
       'permissions', 'model_has_roles', 'model_has_permissions',
       'role_has_permissions', 'migrations'
     )) AS exact_10_rbac_tables_cnt;
```
- **Hard Abort:** If `active_database = 'u776743488_pos'` OR `non_rbac_prod_tables_cnt > 0`, **ABORT IMMEDIATELY** — connection is pointing at production or a non-minimized schema!

### 6.2 Explicit 3-Way `Source T0` vs `Exported DDL` vs `Imported Audit DB` Parity Checklist

| Parity Dimension | Artifact A (`Source T0` — `u776743488_pos`) | Artifact B (`Exported DDL` — Dump Stream) | Artifact C (`Imported Audit DB` — `u776743488_pos_audit`) | Blocking Rule |
|---|---|---|---|---|
| **1. Server Version & `sql_mode`** | `VERSION()`, `@@GLOBAL.sql_mode`, `SHOW VARIABLES` (`innodb_default_row_format`, `innodb_file_per_table`, `character_set_server`) | Header `-- Server version` & `SET` directives | Query `0A` (`VERSION()`, `@@sql_mode`) | Stop if `NO_BACKSLASH_ESCAPES` ON or `ONLY_FULL_GROUP_BY` / engine mismatch invalidates `0A`. |
| **2. Table `ENGINE`, `ROW_FORMAT`, `COLLATION` (All 10 Tables)** | `information_schema.TABLES` (`ENGINE`, `ROW_FORMAT`, `TABLE_COLLATION`, `CREATE_OPTIONS`) | Exact `CREATE TABLE ... ENGINE=... ROW_FORMAT=... COLLATE=...` clauses | `information_schema.TABLES` on `u776743488_pos_audit` | **HARD BLOCK:** Any mismatch across A, B, C (e.g., `Compact` in `T0` vs default `Dynamic` in C) halts audit until `ROW_FORMAT` is matched or Query `7A` marked `BLOCKED`. |
| **3. Column Types, Lengths & Nullability** | `information_schema.COLUMNS` (`COLUMN_NAME`, `COLUMN_TYPE`, `IS_NULLABLE`, `COLLATION_NAME`) | Exact column specs in `CREATE TABLE` | `information_schema.COLUMNS` on `u776743488_pos_audit` | **HARD BLOCK:** Must match 1:1 across all 10 tables (`roles.name`, `roles.guard_name`, `roles.tenant_id`, `permissions.display_name` critical for `7B`). |
| **4. Index Definitions** | `information_schema.STATISTICS` grouped signature (`NON_UNIQUE`, `INDEX_TYPE`, `SEQ_IN_INDEX:COLUMN_NAME(SUB_PART):NULLABLE`) | Exact `PRIMARY KEY`, `UNIQUE KEY`, `KEY` lines | `information_schema.STATISTICS` signature on `u776743488_pos_audit` | **HARD BLOCK:** Every index signature must match 1:1 (not merely index count). |
| **5. Foreign Keys & Actions** | `REFERENTIAL_CONSTRAINTS` JOIN `KEY_COLUMN_USAGE` (`CONSTRAINT_NAME`, ordered `COLUMN->REF_COLUMN`, `UPDATE_RULE`, `DELETE_RULE`) | Exact `CONSTRAINT ... FOREIGN KEY ... REFERENCES ... ON DELETE ... ON UPDATE ...` | `REFERENTIAL_CONSTRAINTS` JOIN `KEY_COLUMN_USAGE` on `u776743488_pos_audit` | **HARD BLOCK:** Zero missing FKs or altered `ON DELETE`/`ON UPDATE` rules permitted. |
| **6. Exact Row Counts** | 10-table `UNION ALL COUNT(*)` at `T0` | Row counts inside dump | 10-table `UNION ALL COUNT(*)` on `u776743488_pos_audit` | **HARD BLOCK:** All 10 row counts must match `T0` 1:1. |
| **7. Zero-PII Confirmation** | *(Live PII remains untouched on `u776743488_pos`)* | Local staging sanitized cleanly before export | `unsanitized_users_cnt = 0`, `unsanitized_stores_cnt = 0`, `unsanitized_tenants_cnt = 0` | **HARD BLOCK:** Audit blocked if any counter `> 0`. |

---

## 7. Failure & Recovery Procedures (Interrupted Operations)

| Failure Scenario | Detection Signal | Safe Recovery Procedure (Zero Production Impact) |
|---|---|---|
| **1. Interrupted / Failed Export** (`mariadb-dump` exits `!= 0`, SSH drops mid-stream, missing `-- Dump completed` footer) | Non-zero shell exit code; pipe validation `grep -q "Dump completed"` fails; Hostinger session timeout. | 1. **Never** import a partial stream.<br>2. Delete the incomplete local `.sql.gz.enc` (`rm -f`).<br>3. Check Hostinger SSH dir to confirm zero stray dump files were created; remove `.my_rbac_src_ro.cnf` if aborting for the day.<br>4. Restart fresh Step 5.2 export cleanly (`T0` snapshot timestamp resets cleanly). |
| **2. Interrupted Transfer or Corrupted Encrypted Stream** (hPanel/SCP disconnect or `openssl` decryption/gzip integrity error) | SHA-256 mismatch; `openssl enc -d \| gzip -t` exits `!= 0`. | 1. Delete corrupted destination file (`rm -f`).<br>2. Do not retry partial resume on encrypted streams.<br>3. Verify source staging/container state and re-stream / re-upload complete file from clean encrypted archive. |
| **3. Interrupted Import or Failed Sanitization** (`u776743488_pos_audit` half-loaded, DDL error, `UPDATE` rollback, or parity/PII gate fails) | Section 6.2 parity mismatch; row count mismatch; SQL `ERROR` or `ROLLBACK`; `unsanitized_*_cnt > 0`. | 1. Verify zero operations touched `u776743488_pos`.<br>2. **Do NOT** patch rows ad-hoc in `u776743488_pos_audit` and **do NOT** switch user to `Read only` to run queries.<br>3. Drop/delete the disposable `u776743488_pos_audit` database in Hostinger hPanel (or recreate staging DB locally after verifying `DATABASE() <> 'u776743488_pos'`), inspect the failed DDL/constraint log in local staging, fix the staging script, and restart cleanly from Step 5.3. |
| **4. Interrupted Cleanup / Residual Artifacts** (temp `.my_rbac_*` file remains, `src_ro` user still exists, `u776743488_pos_audit` still present, or local staging container/key left open) | Teardown check fails: `test ! -f ~/.my_rbac_ro.cnf`, `test ! -f ~/.my_rbac_src_ro.cnf`, `docker ps -a`, hPanel DB list, or `enc.key` / `.sql.gz.enc` still on disk. | 1. Re-run cleanup idempotently: `rm -f` local encrypted dumps, passphrase file `enc.key`, `~/.my_rbac_ro.cnf`, `~/.my_rbac_src_ro.cnf`; `docker rm -f -v` staging container.<br>2. Delete `u776743488_pos_audit` in hPanel (`Databases`) and verify only `u776743488_pos` remains; if VPS `src_ro` was created, run `REVOKE ALL PRIVILEGES, GRANT OPTION` + `DROP USER`.<br>3. Note honestly that `rm -f`/`shred -u` cannot guarantee physical erasure on SSD wear-leveling, journals, or backups (which is why unencrypted raw SQL must never touch Hostinger disk). |

---

## 8. Final V3 Audit Execution & Client Config Guard (Profile 3)

Once **Gate 1–3** pass cleanly:

1. `/home/u776743488/.my_rbac_ro.cnf` (`chmod 600`) contains **only** Profile 3:
   ```ini
   [client_rbac_ro]
   user=<ACTUAL_HPANEL_AUDIT_DB_USER>
   password=<ACTUAL_HPANEL_AUDIT_DB_PASSWORD>
   socket=/var/lib/mysql/mysql.sock
   database=u776743488_pos_audit
   ```
2. Mandatory pre-audit grant & isolation gate:
   ```bash
   mariadb --defaults-file=/home/u776743488/.my_rbac_ro.cnf --defaults-group-suffix=_rbac_ro \
     -e "SELECT CURRENT_USER(), DATABASE(); SHOW GRANTS FOR CURRENT_USER();"
   ```
   Proceed **only** if `DATABASE()` = `u776743488_pos_audit`, `SHOW GRANTS` = strictly `USAGE` + `SELECT` on `` `u776743488_pos_audit`.* ``, Section 6.1 returns `non_rbac_prod_tables_cnt = 0` & `exact_10_rbac_tables_cnt = 10`, and Section 6.2 passes 3-way parity + zero-PII checks.
3. Execute **pre-migration V3 SQL queries ONLY** (`0A–3B`, `4–7D`, `8A-Pre`, `8B` — **skip `3C` and `8A-Post`**).
4. Execute **Gate 5 Teardown** immediately upon finishing V3 report generation.

---

## 9. Final GO / NO-GO Recommendation

- **V3 Execution Plan Status:** **`CONDITIONAL GO` (For Owner-Supervised Preparation & Read-Only Staging Only)**
  - Conditionally approved once Owner confirms: (a) Source Path A (`SELECT`-only source credential) or Source Path B (owner native export) without touching `.env`, (b) free Hostinger DB slot for `u776743488_pos_audit`, (c) Section 6.2 3-way `ROW_FORMAT` & schema parity across all 10 tables, and (d) `unsanitized_*_cnt = 0` prior to Profile 3 audit authorization.
- **Live Production RBAC Audit Results:** **`UNVERIFIED`**
- **Production Deployment / Migrations (`2026_12_20_000001–000003`):** **`NO-GO`**

---

*Strictly prepared as a documentation-only safety correction. Zero production DB connections, zero SQL queries or `mariadb-dump` executions, zero DB/user creations, zero `GRANT`/privilege mutations, zero `.env`/credential reads, and zero source/migration/Git changes occurred. Local branch `fix/profit-calculation-and-user-role` and `HEAD` `69d79b7d579c14450138bf62db176d45f99558bf` remain untouched.*
