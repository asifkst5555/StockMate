# STOCKMATE — HOSTINGER SSH PRODUCTION STABILIZATION GATE REPORT

**Date (UTC):** `2026-12-20 16:19 UTC`  
**Project (Local):** `/Users/macminim4/Projects/StockMate_Final`  
**Local Branch & HEAD:** `fix/profit-calculation-and-user-role` @ `69d79b7d579c14450138bf62db176d45f99558bf`  
**Production Target:** `hostinger-stockmate` (`/home/u776743488/pos_ddgbd_app`, `/home/u776743488/domains/ddgbd.com/public_html/pos`, DB `u776743488_pos`)  
**Phase 4 Deployment Gate Decision:** **NO-GO / STOPPED (Phase 5 Deployment NOT Executed)**

---

## Executive Gate Summary

| Phase | Scope | Result | Summary |
|---|---|---|---|
| **Phase 1** | SSH & Read-Only Server Inspection | **PASS** (with log/runtime findings) | SSH verified; runtime versions, paths, disk space, HTTP responses, and `laravel.log` error headers captured without `.env` reads or app DB access. |
| **Phase 2** | Production Data Protection | **CONDITIONAL / GAP** | Complete `2026-12-19 21:12:23 UTC` (`release_69d79b7_20261219_211223Z`) full backup passed `sha256sum -c` (`7/7 OK`) and `gzip -t` (`4/4 OK`), but is ~19h old relative to `2026-12-20 16:19 UTC`; a fresh pre-cutover snapshot + restore test is required before any future deployment. |
| **Phase 3** | Production DB & RBAC Compatibility | **BLOCKED** | Zero owner-authorized read-only DB credentials exist (`ls /home/u776743488/.my*.cnf` -> `No such file or directory`). Live SQL mode, `ROW_FORMAT`, `admin` multiplicity, and roleless/orphan/multi-store risk remain **UNVERIFIED**. |
| **Phase 4** | Deployment Gate | **STOP / NO-GO** | Halted per gate policy because Phase 3 read-only access is unavailable and Phase 2 lacks a fresh pre-deployment backup. |
| **Phase 5** | Production Deployment | **NOT EXECUTED** | Zero production files, DB tables/rows, caches, `.env`, or Git commits modified. |

---

## Phase 1 — SSH Connection & Read-Only Inspection

### Executed Commands
1. `ssh -o BatchMode=yes -o ConnectTimeout=15 hostinger-stockmate '...'` (read-only metadata, migration file count/tail, `df -h`, directory listings, `~/.my*.cnf` check, truncated `laravel.log` headers; exit code `0`).
2. `ssh -o BatchMode=yes -o ConnectTimeout=15 hostinger-stockmate '...'` (HTTP checks, PHP `disable_functions`, `backups/release_69d79b7_20261219_211223Z` checksums & `gzip -t`, non-data SQL dump header/footer, `2026-12-20` log error lines; exit code `0`).

### Verified Observations
- **SSH Identity & Time:** `u776743488` on `us-bos-web1851.main-hosting.eu` (`Sun Dec 20 16:18:42 UTC 2026`).
- **Application & Web Root Paths:**
  - App directory: `/home/u776743488/pos_ddgbd_app` (`NO_GIT_IN_PROD_APP`; `app/Services/Rbac` does not exist; `routes/api.php` mtime `2026-12-19 21:10:25 +0000`, `52,661` bytes).
  - Public docroot: `/home/u776743488/domains/ddgbd.com/public_html/pos` (`index.php` `2026-12-01 08:47:49 +0000`, `storage` symlink -> `/home/u776743488/pos_ddgbd_app/storage/app/public`).
  - Cached Laravel artifacts (`bootstrap/cache/`): `config.php`, `routes-v7.php`, `packages.php`, `services.php` (mtime `Dec 19 21:20`).
  - Prior release record (`RELEASE_METADATA.txt` in `release_69d79b7_20261219_211223Z`): `PREVIOUS_BASELINE_COMMIT=556490f24c94ca85b3e00e38d9ed35cc0b8d91c3`, `TARGET_RELEASE_COMMIT=69d79b7d579c14450138bf62db176d45f99558bf`.
- **Runtime Software Versions:**
  - PHP CLI: `PHP 8.3.38 (cli) (built: Dec 15 2026 00:00:00) (NTS)`
  - PHP `disable_functions`: `system, exec, shell_exec, passthru, mysql_list_dbs, ini_alter, dl, symlink, link, chgrp, leak, popen, apache_child_terminate, virtual, mb_send_mail, proc_open`
  - Composer: `Composer version 2.9.8 2026-05-13 09:28:38`
  - Laravel Framework (`Application::VERSION`): `10.49.0`
  - MariaDB CLI binary: `mariadb from 12.3.4-MariaDB, client 15.2 for Linux (x86_64) using EditLine wrapper`
  - Database server version: **UNVERIFIED via live query** (no read-only DB connection authorized); historical pre-deploy metadata from `2026-12-19 21:12:24 UTC` recorded `12.3.4-MariaDB-log`.
- **Production Migration Files (`171` total `.php` files):**
  - Latest file on server: `2026_12_19_000004_register_historical_qa_ledger_exclusions.php`.
  - P0 RBAC migrations (`2026_12_20_000001`, `000002`, `000003`) are **not deployed** on production.
  - Note: Production DB `migrations` table was **not queried** (requires Phase 3 DB access); `RELEASE_METADATA.txt` snapshot from `2026-12-19 21:12:23Z` recorded `migrations=167` pre-deploy.
- **Disk Space:**
  - `/dev/sda4`: `21T` total, `11T` used, `11T` avail (`52%` used) mounted on `/home/u776743488`.
- **HTTP Health & `laravel.log` Observations:**
  - `curl -sI https://pos.ddgbd.com` -> `HTTP/2 302` (`location: https://pos.ddgbd.com/login`).
  - `GET /login` -> `HTTP 200`; `GET /api/front-setting` -> `HTTP 401`.
  - `/home/u776743488/pos_ddgbd_app/storage/logs/laravel.log` (`842K`, updated `Dec 20 06:42`) shows recent DB socket/network error headers: `[2026-12-20 06:42:56] production.ERROR: SQLSTATE[HY000] [2002] Operation not permitted (Connection: mysql, SQL: select * from \`per...`, `[2026-12-17 16:46:48/58] ... Operation not permitted`, `[2026-12-17 10:06:02] ... No such file or directory`, and `[2026-12-05 05:20:44] The Process class relies on proc_open, which is not available on your PHP instal...`.

---

## Phase 2 — Production Data Protection Review

### Latest Full Backup Bundle Inspected
Path: `/home/u776743488/backups/release_69d79b7_20261219_211223Z` (`TIMESTAMP_UTC=20261219_211223Z`, `193M` total):
- `u776743488_pos_20261219_211223Z.sql` (`1,886,596` bytes, `110` `CREATE TABLE` statements, `-- Dump completed on 2026-12-19 21:12:24`)
- `u776743488_pos_20261219_211223Z.sql.gz` (`264,123` bytes) -> `gzip -t`: **GZIP_OK**
- `pos_ddgbd_app_code_config_20261219_211223Z.tar.gz` (`89,601,691` bytes) -> `gzip -t`: **GZIP_OK**
- `pos_ddgbd_app_public_storage_20261219_211223Z.tar.gz` (`54,697,736` bytes) -> `gzip -t`: **GZIP_OK**
- `docroot_public_html_pos_20261219_211223Z.tar.gz` (`55,815,146` bytes) -> `gzip -t`: **GZIP_OK**
- `dot_env_20261219_211223Z.bak` (`1.1K`, untouched / unread)
- `RELEASE_METADATA.txt` & `SHA256SUMS.txt` (`sha256sum -c SHA256SUMS.txt`: all `7/7` files **OK**)

### Backup & Rollback Assessment
- **Freshness Gap:** The verified archive (`2026-12-19 21:12:23 UTC`) predates any `2026-12-20` production transactions (~19 hours stale at inspection time). Deploying P0 RBAC later **must** be preceded by a fresh maintenance-quiesced full DB dump + app/storage snapshot (not the 10-table RBAC audit copy).
- **Restore & Rollback Preparedness:** Rollback documentation exists in [STOCKMATE_PRODUCTION_BACKUP_AND_DEPLOYMENT_RUNBOOK.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_PRODUCTION_BACKUP_AND_DEPLOYMENT_RUNBOOK.md) and partial-DDL recovery guidance in [STOCKMATE_RBAC_MIGRATION_000001_PARTIAL_RECOVERY_GUIDE.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_RBAC_MIGRATION_000001_PARTIAL_RECOVERY_GUIDE.md). Live disposable restore verification of the Dec 19/Dec 20 dump has not yet been executed.

---

## Phase 3 — Production Compatibility (BLOCKED)

- **Access Check:** `ls -la /home/u776743488/.my*.cnf` returned `ls: cannot access '/home/u776743488/.my*.cnf': No such file or directory`.
- **Policy Enforcement:** `.env` was not read and application DB credentials were not used.
- **Unverified Gate Items (Must Clear Before Phase 4/5):**
  1. Live MariaDB `VERSION()`, `@@sql_mode` (`ONLY_FULL_GROUP_BY`, `NO_BACKSLASH_ESCAPES`).
  2. Live `roles` / `permissions` / `users` / `stores` / `tenants` schema (`ENGINE`, `ROW_FORMAT`, FK & unique-index length compatibility for `2026_12_20_000001..000003`).
  3. Live `admin` role multiplicity for `2026_12_20_000003` (`->value('id')`).
  4. Exact production `roleless`, orphaned pivot, direct-permission-only, and multi-store owner/staff lockout counts (V3 queries `0A–8B` via V6 workflow in [STOCKMATE_PRODUCTION_AUDIT_OPERATOR_HANDOFF_V6.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_PRODUCTION_AUDIT_OPERATOR_HANDOFF_V6.md)).

---

## Phase 4 Gate Blocker & Required Owner Actions

**Deployment remains STRICTLY NO-GO until the following blockers are resolved:**

1. **Provision Read-Only Audit Access (Phase 3 Blocker):** Provision the V6 access profiles (`_src_ro` / owner export + `u776743488_pos_audit` `_audit_rw` -> `_rbac_ro` `SELECT`-only) as documented in [STOCKMATE_PRODUCTION_AUDIT_OPERATOR_HANDOFF_V6.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_PRODUCTION_AUDIT_OPERATOR_HANDOFF_V6.md), without sharing `.env` or application write credentials.
2. **Execute Read-Only V3 Compatibility & Lockout Audit:** Run V3 sections `0A–3B`, `4–7D`, `8A-Pre`, `8B` and review any affected active/legacy users before cutover.
3. **Verify `2026-12-20 06:42:56` `Operation not permitted` DB Error:** Confirm with Hostinger/owner why `laravel.log` logged `SQLSTATE[HY000] [2002] Operation not permitted` (`CLI cron` vs `web FPM` socket/host permissions) so post-deploy PHP/artisan tasks do not fail unexpectedly.
4. **Capture & Verify Fresh Pre-Deployment Full Backup (Phase 2 Requirement):** Put app into maintenance mode (`php artisan down`), capture a new full DB + code + storage snapshot with `SHA256SUMS.txt` immediately before any approved Phase 5 cutover, and verify restore before running `2026_12_20_000001..000003`.
