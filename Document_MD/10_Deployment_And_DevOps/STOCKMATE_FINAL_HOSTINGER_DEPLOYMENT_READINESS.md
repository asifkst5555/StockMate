# STOCKMATE — FINAL HOSTINGER DEPLOYMENT READINESS REPORT

**Project:** StockMate Laravel POS  
**Production URL:** `https://stockmate.pnextmedia.com`  
**Parent Domain:** `https://pnextmedia.com` (STRICT PROHIBITION: UNTOUCHED)  
**Deployment Target:** Existing Hostinger Production Installation (In-Place Update)  
**Date:** November 25, 2026  
**Auditor / DevOps Agent:** Independent Release Verification Agent (Google DeepMind Antigravity)  
**Execution Mode:** STRICT AUDIT & PREPARATION ONLY (Zero Remote Operations, Zero Production Modifications)  
**Historical Invariant Check:** `stock_movements.id = 3234` is **VERIFIED INTACT** (`product_id = 1369`, `quantity_after = 53`, `unit_cost = 8.99`).  

---

## 1. Executive Verdict & Status

```
========================================================================================
FINAL HOSTINGER DEPLOYMENT STATUS: BLOCKED FOR HOSTINGER DEPLOYMENT
Reason: Pending manual verification of Hostinger hPanel settings and pre-deployment live server backups.
========================================================================================
```

### Safety Principles Enforced
- **In-Place Application Update:** This is an update to an active, existing production application. It is **NOT** a fresh install.
- **Zero Data Loss:** Existing production database records, `.env` file, and `public/uploads` directory must remain completely intact.
- **No Destructive Git Commands:** `git reset --hard` and `git clean -fd` are strictly prohibited on the production server.
- **No Global Permission Overwrites:** Replaced blind `chmod -R 775` with targeted ownership and directory permissions.

---

## 2. Hostinger Compatibility Status: Verified vs. Pending

| System Requirement | Local Test Proof | Live Hostinger Status | Status Classification |
|---|---|---|:---:|
| **PHP Runtime** | PHP 8.2.36 active locally; 114 tests pass | Must be verified in hPanel | **PENDING MANUAL VERIFICATION** |
| **PHP Extensions** | `bcmath`, `gd`, `pdo_mysql`, `mbstring`, `zip`, `xml` verified | Must be verified in hPanel | **PENDING MANUAL VERIFICATION** |
| **PHP Limits** | Tested with `memory_limit >= 256M` | Must be set in hPanel PHP Options | **PENDING MANUAL VERIFICATION** |
| **Database Privileges** | MySQL 8.0, 79 tables, charset utf8mb4 | User privileges must be confirmed | **PENDING MANUAL VERIFICATION** |
| **Symlink Dependency** | Storage path binds to `public/uploads` via `PUBLIC_PATH` (Zero symlinks) | Works out of the box on shared hosting | **INDEPENDENTLY VERIFIED** |
| **Shell Functions** | Zero calls to `exec()`, `shell_exec()`, `proc_open()` across `app/` | Works with shared host `disable_functions` | **INDEPENDENTLY VERIFIED** |
| **Runtime Node.js** | Production Webpack bundle (`public/js/app.js`, 7.4 MB) pre-compiled | No server-side Node.js build required | **INDEPENDENTLY VERIFIED** |
| **Cron Scheduler** | 3 schedules configured in Console Kernel | Heartbeat cron must be active in hPanel | **PENDING MANUAL VERIFICATION** |

---

## 3. Hostinger hPanel Manual Verification Checklist (For Server Administrator)

Before approving deployment, log into Hostinger hPanel for `stockmate.pnextmedia.com` and verify:

- [ ] **1. PHP Configuration:** Set to **PHP 8.2** (or 8.1) under *Advanced -> PHP Configuration*.
- [ ] **2. PHP Extensions:** Ensure `pdo_mysql`, `mbstring`, `exif`, `bcmath`, `gd`, `zip`, `intl`, `xml`, `fileinfo`, `openssl`, `curl` are enabled.
- [ ] **3. PHP Options:**
  - `memory_limit` >= **256M** (recommended **512M** for PDF receipt rendering).
  - `max_execution_time` >= **120** seconds.
  - `upload_max_filesize` >= **10M**.
  - `post_max_size` >= **12M**.
- [ ] **4. MySQL Privileges:** Verify database user has `SELECT, INSERT, UPDATE, DELETE, CREATE, DROP, INDEX, ALTER, LOCK TABLES`.
- [ ] **5. Cron Heartbeat:** Under *Advanced -> Cron Jobs*, verify schedule is set to `* * * * *` with command:
  ```bash
  cd /home/<user>/domains/stockmate.pnextmedia.com/public_html && php artisan schedule:run >> /dev/null 2>&1
  ```
- [ ] **6. Free Disk Space:** Confirm at least **1.5 GB** free space exists for releases and database snapshots.

---

## 4. Production Deployment Runbook (Safe In-Place Update)

### Step 1: Pre-Deployment Safety Backups (On Server)
```bash
# 1. Put existing application into maintenance mode
cd /home/<user>/domains/stockmate.pnextmedia.com/public_html
php artisan down --secret="stockmate-release-2026"

# 2. Create timestamped database backup
TIMESTAMP=$(date +"%Y%m%d_%H%M%S")
mkdir -p /home/<user>/backups/stockmate_${TIMESTAMP}
mysqldump -u <db_user> -p<db_password> --single-transaction --quick --routines --triggers <db_name> | gzip > /home/<user>/backups/stockmate_${TIMESTAMP}/db_backup.sql.gz

# 3. Create upload assets archive
tar -czf /home/<user>/backups/stockmate_${TIMESTAMP}/uploads_backup.tar.gz uploads

# 4. Backup existing .env file
cp .env /home/<user>/backups/stockmate_${TIMESTAMP}/env.backup
```

### Step 2: Codebase Update (Non-Destructive)
```bash
# 1. Fetch latest changes from GitHub
git fetch origin main

# 2. Fast-forward merge (DO NOT use git reset --hard)
git merge origin/main --ff-only

# 3. Install composer dependencies (no dev packages)
composer install --no-dev --optimize-autoloader
```

### Step 3: Reviewed Migration Execution
Refer to `STOCKMATE_PRODUCTION_MIGRATION_EXECUTION_PLAN.md` before running migrations:
```bash
# Run pending safe migrations (if authorized by owner)
php artisan migrate --force
```

### Step 4: Cache Optimization & Permissions
```bash
# 1. Clear stale caches and rebuild production cache manifests
php artisan config:cache
php artisan route:cache
php artisan view:cache

# 2. Set targeted permissions (DO NOT blindly chmod -R 775 everything)
chmod -R 775 storage bootstrap/cache
chmod -R 755 public/uploads
```

### Step 5: Disable Maintenance Mode & Smoke Test
```bash
# 1. Bring application back online
php artisan up

# 2. Verify login and POS functionality
# 3. Verify ledger invariant:
mysql -u <db_user> -p<db_password> <db_name> -e "SELECT id, product_id, quantity_after, unit_cost FROM stock_movements WHERE id = 3234;"
```

---

## 5. Non-Destructive Rollback Plan

If critical defects or uncaught regressions emerge post-deployment:
1. **Enable Maintenance Mode:**
   ```bash
   php artisan down
   ```
2. **Revert Application Code Non-Destructively:**
   ```bash
   git revert --no-edit HEAD
   # Or checkout previous specific commit hash without wiping untracked files
   git checkout b4cea99 -- app/ resources/ routes/ config/ database/ public/js/
   ```
3. **Database Rollback Decision Point:**
   - If migrations caused schema failures or corrupt transactions, restore database from pre-deployment snapshot:
     ```bash
     gunzip < /home/<user>/backups/stockmate_${TIMESTAMP}/db_backup.sql.gz | mysql -u <db_user> -p<db_password> <db_name>
     ```
4. **Rebuild Cache:**
   ```bash
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   ```
5. **Verify Historical Row 3234:**
   ```bash
   mysql -u <db_user> -p<db_password> <db_name> -e "SELECT id, product_id, quantity_after FROM stock_movements WHERE id = 3234;"
   ```
6. **Disable Maintenance Mode:**
   ```bash
   php artisan up
   ```

---
*No remote Hostinger operations have been executed. Standing by for manual checklist completion and user authorization.*
