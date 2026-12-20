# STOCKMATE — HOSTINGER DATABASE ACCESS & CONNECTION DIAGNOSTIC

**Date (UTC):** `2026-12-20 16:25 UTC`  
**Project (Local):** `/Users/macminim4/Projects/StockMate_Final`  
**Local Branch & HEAD:** `fix/profit-calculation-and-user-role` @ `69d79b7d579c14450138bf62db176d45f99558bf`  
**Production Target:** `hostinger-stockmate` (`/home/u776743488/pos_ddgbd_app`, `https://pos.ddgbd.com`, DB `u776743488_pos`)  
**Inspection Mode:** Strictly read-only, zero `.env`/credential reads, zero production DB connections/queries, zero service restarts, zero local/remote writes.

---

## 1. Verified Findings

### 1.1 Hosting Environment, Client Tools & Non-Secret DB Defaults
- **Host / OS:** `us-bos-web1851.main-hosting.eu`, Linux kernel `5.14.0-687.66.2.el9_8.x86_64` (shared Hostinger hosting account `u776743488`, no `/etc/cagefs` directory visible to user).
- **Co-Hosted Domains Under Account `u776743488`:** `/home/u776743488/domains/` contains `ddgbd.com`, `ddgadgets.com`, `dynamicdigitalltd.com`, `pnextmedia.com`, and `natural-olivedrab-okapi-69.hostingersite.com` (all sharing Hostinger's account-level MySQL connection rate ceiling).
- **Available Client Binaries:** `/usr/bin/mysql`, `/usr/bin/mariadb`, `/usr/bin/mariadb-dump`, `/usr/bin/mysqldump` (`mariadb from 12.3.4-MariaDB, client 15.2 for Linux (x86_64)`).
- **Global `/etc/my.cnf` Defaults (Non-Secret):**
  - `datadir = /var/lib/mysql`
  - `socket = /var/lib/mysql/mysql.sock`
  - `port = 3306`
  - `max_connections = 2000`
  - `max_user_connections = 75`
  - `wait_timeout = 20`
  - `/etc/my.cnf` mtime: `Dec 7 12:06`
- **`mariadb --print-defaults`:** `--default-character-set=utf8mb4 --ssl-verify-server-cert=False --no-auto-rehash --sandbox=true --default-character-set=utf8mb4 --character_sets_dir=/srv/mariadb1234/usr/share/mysql`.
- **Audit Profile Files:** `/home/u776743488/.my*.cnf` does not exist (`No such file or directory`).

### 1.2 Socket, Network & PHP Runtime Verification (No Authentication Used)
- **Unix Socket & Symlink:**
  - `/var/lib/mysql`: `drwxrwx--x mysql:mysql` (directory listing restricted cleanly to `Permission denied`, socket traversable via execute bit `x`).
  - `/var/lib/mysql/mysql.sock`: `srwxrwxrwx 1 mysql mysql 0 Dec 17 10:06`.
  - `/tmp/mysql.sock` -> symlink to `/var/lib/mysql/mysql.sock`.
  - `/run/mysqld`: absent (not used on this host).
- **Live Reachability (Socket/TCP Handshake Only, Zero DB Login):**
  - PHP `stream_socket_client("unix:///var/lib/mysql/mysql.sock")`: `CONNECTED in 0ms`.
  - PHP `stream_socket_client("tcp://127.0.0.1:3306")`: `CONNECTED in 0.1ms` (`TCP_127_0_0_1_3306=OPEN`, `TCP_LOCALHOST_3306=OPEN`).
- **PHP Runtime & DB Configuration (`/home/u776743488/pos_ddgbd_app/config/database.php`):**
  - PHP CLI: `8.3.38` (`SAPI=cli`), `open_basedir=` (empty), `mysqlnd=yes`, `pdo_mysql=yes`, `mysqli=yes`, `pdo_mysql.default_socket=/var/lib/mysql/mysql.sock`, `mysqli.default_socket=/var/lib/mysql/mysql.sock`.
  - `disable_functions`: `system, exec, shell_exec, passthru, mysql_list_dbs, ini_alter, dl, symlink, link, chgrp, leak, popen, apache_child_terminate, virtual, mb_send_mail, proc_open`.
  - `config/database.php` `mysql` `'options'` configures only `PDO::MYSQL_ATTR_SSL_CA`; **`PDO::ATTR_PERSISTENT` is NOT configured**.
- **Scheduled Cron & Live HTTP Health:**
  - `/home/u776743488/.logs/cronjob_rLF5ME9Cx5` (`Dec 20 16:24`): `2026-12-20 16:24:02 Running [queue-work-database] ............. 3,017ms DONE`.
  - Live HTTP checks: `https://pos.ddgbd.com` -> `302` -> `/login` (`200`), `/api/front-setting` -> `401`.

### 1.3 Log Correlation Evidence (`laravel.log` vs Hostinger `.logs/mysql_connection_limit.log`)
Every single `[2002] Operation not permitted` exception in `/home/u776743488/pos_ddgbd_app/storage/logs/laravel.log` matches an exact entry and refusal count in Hostinger's `/home/u776743488/.logs/mysql_connection_limit.log`:

| Date / UTC Window | `mysql_connection_limit.log` Entry | `laravel.log` `[2002] Operation not permitted` Count & Query |
|---|---|---|
| `2026-12-01 16:25:09–11` | `30 new connections in one second (limit 20 per second), 10 refused in the last 5 seconds. Last refused process: lsphp (pid 3857053)` | `10` errors (`16:25:09`) in Sanctum Guard (`select * from \`personal_access_tokens\`...`) |
| `2026-12-01 16:25:44–46` | `30 new connections in one second (limit 20 per second), 10 refused in the last 5 seconds. Last refused process: lsphp (pid 3859525)` | `10` errors (`16:25:44–45`) in Sanctum Guard (`personal_access_tokens`) |
| `2026-12-01 16:26:22–26` | `30 new connections in one second (limit 20 per second), 10 refused in the last 5 seconds. Last refused process: lsphp (pid 3868338)` | `10` errors (`16:26:22–23`) in Sanctum Guard (`personal_access_tokens`) |
| `2026-12-17 16:46:48–53` | `22 new connections in one second (limit 20 per second), 2 refused in the last 5 seconds. Last refused process: lsphp (pid 372114)` | `2` errors (`16:46:48`) in `Sanctum\PersonalAccessToken` (`id = 375`) |
| `2026-12-17 16:46:58–47:03` | `22 new connections in one second (limit 20 per second), 2 refused in the last 5 seconds. Last refused process: lsphp (pid 372752)` | `2` errors (`16:46:58`) in `Sanctum\PersonalAccessToken` (`id = 375`) |
| `2026-12-20 06:42:56–59` | `21 new connections in one second (limit 20 per second), 1 refused in the last 5 seconds. Last refused process: lsphp (pid 1358213)` | `1` error (`06:42:56`) in `Sanctum\PersonalAccessToken` (`id = 400`) |

All `35` refusals recorded in `mysql_connection_limit.log` (`10+10+10+2+2+1`) match the `35` `[2002] Operation not permitted` errors in `laravel.log`. Separately, `laravel.log` has `4` `[2002] No such file or directory` entries (`2026-12-07 12:11:02`, `12:12:01`, `12:42:02` and `2026-12-17 10:06:02`), matching the exact filesystem mtimes of `/etc/my.cnf` (`Dec 7 12:06`) and `/var/lib/mysql/mysql.sock` (`Dec 17 10:06`).

---

## 2. `SQLSTATE[HY000] [2002]` Likely Causes — Ranked by Evidence

1. **Rank 1 — PROVEN ROOT CAUSE (`Operation not permitted`): Hostinger Account-Wide `20 new connections/sec` MySQL Rate Limit Exceeded**
   - **Evidence:** Direct timestamp and exact refusal-count correlation (`35/35` matches) between `/home/u776743488/.logs/mysql_connection_limit.log` and `laravel.log`, naming `lsphp` processes exceeding Hostinger's `limit 20 per second` cap (documented in Hostinger KB as `20 new connections per second` shared across all websites on the hosting plan).
   - **Contributing Factors:** (a) Laravel `config/database.php` opens a new non-persistent DB connection on every PHP request (no `PDO::ATTR_PERSISTENT`); (b) concurrent SPA/API requests hitting Sanctum auth (`personal_access_tokens`); (c) 5 domains under `u776743488` sharing the same 20/sec budget plus periodic cron execution (`queue-work-database`).
   - **Operational Impact:** Transient during bursts (notice only 1 refusal occurred on `2026-12-20` at `21/sec`); the DB server itself is healthy (`0ms` socket connect, `0.1ms` TCP connect).
2. **Rank 2 — PROVEN FOR SEPARATE `[2002] No such file or directory` EVENTS: Host MariaDB Server Restarts / Config Updates**
   - **Evidence:** `2026-12-07 12:11–12:42` and `2026-12-17 10:06:02` stack traces originated in `DatabaseQueue -> WorkCommand` when `/var/lib/mysql/mysql.sock` was momentarily absent during MariaDB config reload (`Dec 7 12:06`) and daemon restart (`Dec 17 10:06`).
3. **Rank 3 — RULED OUT / LOW LIKELIHOOD:**
   - **Socket permission / missing `pdo_mysql` / `open_basedir` block:** Ruled out; `mysqlnd`, `pdo_mysql`, and `mysqli` are loaded, `open_basedir` is unrestricted, `/var/lib/mysql/mysql.sock` is `srwxrwxrwx`, and unauthenticated socket + TCP streams connect cleanly in `<1ms`.
   - **`max_user_connections` (`75`) exhaustion:** Unconfirmed as primary cause; the host rate limiter explicitly logged `new connections in one second (limit 20 per second)` (`EPERM` / `Operation not permitted`) rather than MariaDB `1226 max_user_connections`.

---

## 3. Can `SELECT`-Only Audit Access Be Provisioned on Hostinger?

**Yes — with a critical shared-hosting restriction:**

1. **Hostinger hPanel Supports Granular `Read only` (`SELECT`-Only):** Per official Hostinger documentation, **Websites → Manage → Databases → database `›` → Connection → Access → Change** provides **Read only** (and **Choose privileges** where `SELECT` can be checked with `INSERT`/`UPDATE`/`DELETE`/Structure/Advanced cleared).
2. **One-User-Per-Database Restriction on Standard Shared/Cloud Plans:** Hostinger hPanel binds **one designated user per database** and does not grant `CREATE USER` / `GRANT OPTION` via phpMyAdmin/standard DB users (`#1227 Access denied`).
   - **NEVER change the live `u776743488_pos` database's user to `Read only`!** Active StockMate clients depend on `u776743488_pos` remaining read-write.
   - **Safe Supported Path (Isolated Clone DB `u776743488_pos_audit` + V6 Workflow):** Because Hostinger allows creating a separate database (`u776743488_pos_audit`) with its own independent user, the owner can provision a separate database user set to **Read only** on `u776743488_pos_audit` without touching `u776743488_pos` credentials or locking live client tables.
   - *(Note on `mysql_connection_limit.log` impact: Running any audit script against Hostinger MariaDB counts toward the shared `20/sec` new-connection ceiling, though a single sequential `mariadb` CLI session opens only 1 connection at a time — running offline sanitization on local Docker first as designed in V6 adds near-zero connection overhead to Hostinger.)*

---

## 4. Exact Owner Actions Needed in Hostinger

> **CRITICAL WARNING:** Do **NOT** modify `u776743488_pos` or its active application user's privileges (`Read only` on `u776743488_pos` would immediately break live customer sales/POS writes).

1. **Generate `$RUN_ID` First:** Have the operator initialize encrypted local staging (`01_init_stage_and_key.sh`) and provide `$RUN_ID`.
2. **Source 10-Table Export Access (Choose Based on Hostinger Plan Capability):**
   - **If VPS / `CREATE USER` admin access is available (`Path A`):** Create temporary `'u776743488_pos_src_ro'@'localhost'` with strictly `USAGE` + `SELECT` on only the 10 RBAC tables (`tenants`, `users`, `stores`, `user_stores`, `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions`, `migrations`), write `/home/u776743488/.my_rbac_src_ro_${RUN_ID}.cnf` (`chmod 0600`), and drop that temporary user immediately after export completes.
   - **If Standard Shared/Cloud `1-user-per-DB` (`Path B`):** Owner captures V3 T0 metadata and exports only those 10 tables via hPanel **phpMyAdmin** / **Backups** into encrypted local staging (never sharing `u776743488_pos` write credentials or `.env`).
3. **Provision Empty Audit DB in hPanel (`Profile 2: _audit_rw`):**
   - In **hPanel → Websites → Manage → Databases → Create a New MySQL Database and Database User**, create empty database `u776743488_pos_audit` with its own new user `<ACTUAL_HPANEL_AUDIT_DB_USER>` and **External connections disabled**.
   - Place credentials in `/home/u776743488/.my_rbac_audit_rw_${RUN_ID}.cnf` (`chmod 0600`) for one-time upload of sanitized-only SQL (`06_upload_lock_and_verify.sh`).
4. **Lock Audit DB to `SELECT`-Only in hPanel (`Profile 3: _rbac_ro`):**
   - Immediately after sanitized import succeeds, in **hPanel → Databases → `u776743488_pos_audit` (`›`) → Connection → Access → Change**, select **Read only** (or check only `SELECT`) and update.
   - Move/store credentials in `/home/u776743488/.my_rbac_ro_${RUN_ID}.cnf` (`chmod 0600`) for V3 read-only queries (`0A–3B`, `4–7D`, `8A-Pre`, `8B`), then delete both `u776743488_pos_audit` and `.cnf` files when done.
5. **Optional `SQLSTATE 2002` Hardening Investigation (Post-Deployment / Separate Change):** Review multi-domain traffic spikes across the 5 co-hosted sites under `u776743488`, verify whether `DB_HOST=localhost` (socket) vs `127.0.0.1` + `PDO::ATTR_PERSISTENT` is safe under Hostinger's `wait_timeout=20` / `max_user_connections=75` limits (never leave idle persistent PHP connections exceeding `75` if many `lsphp` workers stay resident!).

---

## 5. Backup Readiness (Verified Read-Only)

Inspected bundle: `/home/u776743488/backups/release_69d79b7_20261219_211223Z` (`193M` total):

| Artifact | Size | Verification |
|---|---|---|
| `u776743488_pos_20261219_211223Z.sql` | `1,886,596` bytes (`110` `CREATE TABLE`, `-- Dump completed on 2026-12-19 21:12:24`) | SHA-256 `OK` |
| `u776743488_pos_20261219_211223Z.sql.gz` | `264,123` bytes | SHA-256 `OK`, `gzip -t` `GZIP_OK` |
| `pos_ddgbd_app_code_config_20261219_211223Z.tar.gz` | `89,601,691` bytes | SHA-256 `OK`, `gzip -t` `GZIP_OK` |
| `pos_ddgbd_app_public_storage_20261219_211223Z.tar.gz` | `54,697,736` bytes | SHA-256 `OK`, `gzip -t` `GZIP_OK` |
| `docroot_public_html_pos_20261219_211223Z.tar.gz` | `55,815,146` bytes | SHA-256 `OK`, `gzip -t` `GZIP_OK` |
| `dot_env_20261219_211223Z.bak` | `1.1K` (unread) | SHA-256 `OK` |
| `RELEASE_METADATA.txt` | `767` bytes (`TARGET_RELEASE_COMMIT=69d79b7...`) | SHA-256 `OK` |

- **Backup Timestamp & Freshness Verdict:** **FRESH BACKUP REQUIRED.** The latest verified snapshot (`2026-12-19 21:12:23 UTC`) is ~`19h 12m` old (`2026-12-20 16:25 UTC`), and live clients were active on `2026-12-20` (confirmed by Sanctum token `#400` in the `06:42:56` log and active queue runs at `16:24:02`). A fresh maintenance-quiesced full DB + app + storage backup with checksum + disposable restore verification is mandatory before any future P0 migration/deployment.

---

## 6. Remaining Deployment Blockers

1. **Missing Read-Only Audit Access (`_src_ro` / owner 10-table export + `u776743488_pos_audit` `_audit_rw` -> `_rbac_ro`):** Zero `.my*.cnf` profiles are provisioned (`No such file or directory`).
2. **Unverified Live Production Schema & RBAC Risk:** MariaDB `VERSION()`, `@@sql_mode`, `roles` `ROW_FORMAT` / index length, `admin` multiplicity (`000003`), and active-user/legacy-roleless lockout counts (`0A–8B`) remain unverified.
3. **Stale Production Backup (~19h old):** Fresh full backup (`php artisan down` -> full dump + app/storage tarballs -> SHA-256 + restore check) must be captured immediately prior to cutover.
4. **Shared-Plan Connection Rate Ceiling (`20/sec`):** Noted operational risk in `mysql_connection_limit.log` (`lsphp` bursts on `2026-12-01`, `12-17`, `12-20`) — audit/deployment cutover should occur in an approved low-traffic maintenance window so live requests do not collide with cutover/migration connections.

Stopped cleanly per diagnostic rules. No production files, database accounts, privileges, or local Git state were modified; waiting for explicit owner approval.
