# STOCKMATE — PRODUCTION PRE-DEPLOY BACKUP REPORT

**Date (UTC):** `2026-12-03 15:50:14 UTC`  
**Hostinger SSH Alias:** `hostinger-stockmate` (`u776743488@147.93.42.55:65002`)  
**PHP Version:** `PHP 8.3.37 (cli)`  
**Backup Directory:** `/home/u776743488/backups/pos_pre_deploy_20261203_155014`  
**Deployment Status:** **STOPPED AFTER VERIFIED BACKUPS — NO CODE DEPLOYED, NO MIGRATIONS RUN**

---

## 1. Environment & Path Verification
- **Laravel Application Path:** `/home/u776743488/pos_ddgbd_app` (non-Git deployment directory; `512M` on disk)
- **Public POS Document Root:** `/home/u776743488/domains/ddgbd.com/public_html/pos` (`67M` on disk)
- **MySQL Access:** Verified (`103` tables in production schema; credentials never logged or printed)
- **SSH Config:** Added `Host hostinger-stockmate` to `~/.ssh/config` (`HostName 147.93.42.55`, `Port 65002`, `User u776743488`, `IdentityFile ~/.ssh/id_ed25519_stockmate`, `IdentitiesOnly yes`) while preserving existing `Host github.com` configuration.

---

## 2. Backup Files & Verification Results

| Backup Artifact | Path | Size | Integrity Check |
| :--- | :--- | :--- | :--- |
| **MySQL Database** | `/home/u776743488/backups/pos_pre_deploy_20261203_155014/db_backup_20261203_155014.sql.gz` | `239K` | `test -s`, `test -r`, `gzip -t` passed; tail confirms `-- Dump completed on 2026-12-03 15:50:15` |
| **Laravel App (`.env`, `storage/`, code)** | `/home/u776743488/backups/pos_pre_deploy_20261203_155014/pos_ddgbd_app_20261203_155014.tar.gz` | `195M` | `test -s`, `test -r`, `tar -tzf` passed |
| **Public POS Files & Assets** | `/home/u776743488/backups/pos_pre_deploy_20261203_155014/public_html_pos_20261203_155014.tar.gz` | `51M` | `test -s`, `test -r`, `tar -tzf` passed |

- **Total Backup Size:** `245M`
- **Public Exposure:** Stored strictly outside `public_html` under `/home/u776743488/backups/`.
- **Existing Backups:** Untouched.
