# STOCKMATE — DEDICATED READ-ONLY MARIADB USER SETUP GUIDE

**Project:** `/Users/macminim4/Projects/StockMate_Final`  
**Branch:** `fix/profit-calculation-and-user-role`  
**Baseline HEAD:** `69d79b7d579c14450138bf62db176d45f99558bf`  
**Hostinger SSH Alias:** `hostinger-stockmate` (`u776743488@us-bos-web1851.main-hosting.eu`)  
**Target Database:** `u776743488_pos`  
**Status:** **PREPARATION GUIDE ONLY — ZERO USERS CREATED / ZERO PRIVILEGES CHANGED / ZERO QUERIES EXECUTED**

---

## 1. Non-Sensitive Host & Hostinger Platform Findings

### 1.1 Hostinger SSH Environment Defaults (Verified Read-Only, Without Reading `.env`)
- **MariaDB Socket:** `/var/lib/mysql/mysql.sock` (`srwxrwxrwx mysql:mysql`)
- **Server Client Config (`/etc/my.cnf` / `/etc/my.cnf.d/*.cnf`):** `port = 3306`, `socket = /var/lib/mysql/mysql.sock`, `proxy_protocol_networks = localhost`, SSL certs present under `/var/lib/mysql/ssl/`.
- **Existing `~/.my.cnf`:** Absent (`/home/u776743488/.my.cnf` does not exist).
- **Host Binary Metadata:** `12.3.4-MariaDB` client & server metadata (`/usr/bin/mysql`, `/usr/bin/mariadb`, `/usr/local/sbin/mysqld`).

### 1.2 Hostinger Privilege Management Constraint (Granular `SELECT`-Only Support)
- **Yes, granular `SELECT`-only privileges are supported** in Hostinger **hPanel** (`Websites` → `Manage site` → `Databases` → database `›` → `Connection` → `Access` → `Change` → **Read only**, or **Choose privileges** → Data: `SELECT` only, clearing `INSERT`, `UPDATE`, `DELETE`, `Structure`, and `Advanced`).
- **Important Hostinger Shared/Cloud Limitation:** Standard Hostinger shared/cloud plans enforce a **one-database-user-per-database** rule in hPanel and do **not** allow creating a second independent user on the exact same pre-existing `u776743488_pos` database through hPanel, nor do standard shared accounts hold `CREATE USER` / `GRANT OPTION` privileges.

---

## 2. Recommended Provisioning Options (Owner Review Only — Not Executed)

### Option A — Recommended on Shared/Cloud Hostinger: Dedicated Read-Only Clone Database (`Zero Production Impact`)
Because hPanel binds one user per database:
1. Take a fresh backup snapshot of `u776743488_pos` and import it into a **separate disposable audit database** (e.g. `u776743488_pos_audit`) via Hostinger hPanel (`Databases`), which generates its own independent database user.
2. In hPanel for that audit database, open `Connection` → `Access` → `Change` and set it to **Read only** (`SELECT` only, unchecking all write/structure/admin privileges).
3. Restrict external IP access in `External connections` (keep closed if auditing strictly over SSH `hostinger-stockmate` via `/var/lib/mysql/mysql.sock`).
4. This keeps live `u776743488_pos` credentials completely untouched, guarantees zero lock contention or accidental writes on production, and cleanly isolates `.env`.

### Option B — Direct `SELECT`-Only User on `u776743488_pos` (Only If Owner Has Admin / `GRANT OPTION` / VPS Privileges)
If the owner has administrative MariaDB `CREATE USER` + `GRANT OPTION` access (e.g., Hostinger VPS or elevated DB admin), the **exact minimal SQL statements** for owner review are below (**DO NOT EXECUTE** without explicit owner authorization and verified pre-change DB snapshot):

```sql
-- 1. Create a dedicated audit user restricted strictly to localhost (Unix socket over SSH)
--    If connecting over 127.0.0.1 TCP / SSH tunnel instead of socket, use '127.0.0.1' instead of 'localhost'.
--    Never use wildcard host '%'.
CREATE USER 'u776743488_pos_ro'@'localhost'
  IDENTIFIED BY '<REPLACE_WITH_STRONG_GENERATED_PASSWORD>';

-- 2. Grant strictly SELECT on the target database ONLY (zero INSERT/UPDATE/DELETE/DDL/GRANT OPTION)
--    information_schema metadata for u776743488_pos is automatically readable for tables with SELECT privilege.
GRANT SELECT ON `u776743488_pos`.* TO 'u776743488_pos_ro'@'localhost';

-- 3. Optional connection resource bounds (prevents runaway session impact)
ALTER USER 'u776743488_pos_ro'@'localhost'
  WITH MAX_USER_CONNECTIONS 2
       MAX_QUERIES_PER_HOUR 200;

-- 4. Verify grants strictly show USAGE + SELECT on `u776743488_pos`.* ONLY
SHOW GRANTS FOR 'u776743488_pos_ro'@'localhost';
```

> **Host & Scope Restriction Rationale:**
> - **Database scope:** Locked to `` `u776743488_pos`.* `` (never `*.*`).
> - **Host scope:** Locked to `'localhost'` (Unix socket `/var/lib/mysql/mysql.sock` accessed only inside authenticated `hostinger-stockmate` SSH session) or `'127.0.0.1'` (local loopback / SSH tunnel). Avoid `'%'` or public IP exposure.
> - **Post-audit teardown (after audit finishes):**
>   ```sql
>   REVOKE ALL PRIVILEGES, GRANT OPTION FROM 'u776743488_pos_ro'@'localhost';
>   DROP USER 'u776743488_pos_ro'@'localhost';
>   ```

---

## 3. Secure MySQL / MariaDB Client Configuration (After Owner Provisions Account)

Never pass database passwords on the command line (`-p<password>` exposes secrets in `ps` and shell history) and never touch `/home/u776743488/pos_ddgbd_app/.env`:

1. Create a dedicated read-only MariaDB option file on `hostinger-stockmate` with `0600` permissions:
   ```ini
   # File: /home/u776743488/.my_rbac_ro.cnf  (chmod 600)
   [client_rbac_ro]
   user=u776743488_pos_ro
   password=<DEDICATED_RO_PASSWORD>
   socket=/var/lib/mysql/mysql.sock
   database=u776743488_pos
   ```
   *(If connecting via `127.0.0.1` loopback / SSH tunnel, replace `socket=...` with `host=127.0.0.1`, `port=3306`, and `ssl`.)*
2. Verify least-privilege identity **before** executing Query `0A`:
   ```bash
   mariadb --defaults-file=/home/u776743488/.my_rbac_ro.cnf --defaults-group-suffix=_rbac_ro \
     -e "SELECT CURRENT_USER(), DATABASE(); SHOW GRANTS FOR CURRENT_USER();"
   ```
   Proceed **only** if `SHOW GRANTS` confirms `SELECT` on `u776743488_pos.*` (or `u776743488_pos_audit.*`) with zero write/DDL grants.
3. After the audit completes, delete `/home/u776743488/.my_rbac_ro.cnf` (`rm -f`) and revoke/drop the temporary audit user/database.

---

## 4. Safety & Preservation Verification

- Application `.env` was **never** read; zero passwords or secrets accessed or displayed.
- Zero `CREATE USER`, `GRANT`, privilege changes, or RBAC audit queries executed.
- Zero source files, migration files, tests, production files, or database records modified.
- Local Git state remains untouched on branch `fix/profit-calculation-and-user-role` at `HEAD` `69d79b7d579c14450138bf62db176d45f99558bf`.

Stopped cleanly and waiting for owner approval.
