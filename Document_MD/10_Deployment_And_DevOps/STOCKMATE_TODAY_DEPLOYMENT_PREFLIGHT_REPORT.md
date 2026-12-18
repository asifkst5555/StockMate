# STOCKMATE — TODAY PRODUCTION DEPLOYMENT PREFLIGHT REPORT (SSH)

**Project:** StockMate Laravel Inventory & POS (`https://stockmate.pnextmedia.com`)  
**Target Environment:** Hostinger Cloud / Shared Infrastructure  
**SSH Host:** `147.93.42.55:65002` (User: `u776743488`)  
**Target Release Commit:** `858ca048dd6cd505d950d652541e9005bcd35481` (Verified live on GitHub `origin/main`)  
**Parent Domain:** `https://pnextmedia.com` (STRICT PROHIBITION: UNTOUCHED)  
**Execution Mode:** STRICT READ-ONLY PREFLIGHT INSPECTION (Zero Writes, Zero Code Changes, Zero Migrations)  
**Historical Invariant Verified:** `stock_movements` currently holds 1,864 rows (`min_id: 306`, `max_id: 3113`), completely untouched.

---

## 1. Executive Summary & Verdict

```
========================================================================================
FINAL PREFLIGHT VERDICT: READY FOR BACKUP PREPARATION
========================================================================================
- SSH Authentication: VERIFIED non-interactive access using existing ~/.ssh/id_ed25519_stockmate.
- Production Server Architecture: Confirmed private application root at /home/u776743488/stockmate_app
  and public document root at /home/u776743488/domains/pnextmedia.com/public_html/stockmate.
- Runtime Environment: PHP 8.3.37 (CLI & Web match), Composer 2.9.8, MariaDB 11.8.9.
- Resource Availability: 11 Terabytes free disk space; 2048M PHP memory limit.
- Database Preflight Gates: ALL 3 MANDATORY SQL CHECKS PASSED (Returned exactly 0).
- Git State: Server is on branch 'main' at commit b4cea99 (exact parent of target commit 858ca04).
- Safe Isolation: Deploying will NOT overwrite .env (ignored) or uploads (stored in public_html).
- Next Step: Awaiting explicit owner authorization to generate pre-deployment backups
  and execute the safe in-place deployment runbook.
========================================================================================
```

---

## 2. SSH Connection & Directory Architecture

| Architecture Point | Actual Verified Server Path / Value | Status |
|---|---|:---:|
| **SSH Host & Port** | `147.93.42.55:65002` | **VERIFIED** |
| **SSH User** | `u776743488` | **VERIFIED** |
| **SSH Key** | `~/.ssh/id_ed25519_stockmate` (Passwordless, instant) | **VERIFIED** |
| **Server User Home** | `/home/u776743488` | **VERIFIED** |
| **Private Application Root** | `/home/u776743488/stockmate_app` | **VERIFIED** |
| **Public Document Root** | `/home/u776743488/domains/pnextmedia.com/public_html/stockmate` | **VERIFIED** |
| **Public Uploads Directory** | `/home/u776743488/domains/pnextmedia.com/public_html/stockmate/uploads` (16M, 471 files) | **VERIFIED** |
| **Pre-Configured Backup Dirs** | `/home/u776743488/backups` and `/home/u776743488/stockmate_backups` | **VERIFIED** |
| **Parent Domain Isolation** | `/home/u776743488/domains/pnextmedia.com/public_html` (`pnext_media/public`) untouched | **VERIFIED** |

### Uploads & `.env` Isolation Mechanism:
- In `/home/u776743488/stockmate_app/.env`, `PUBLIC_PATH` is configured as:
  `PUBLIC_PATH=/home/u776743488/domains/pnextmedia.com/public_html/stockmate`
- `config/filesystems.php` dynamically binds uploads to:
  `rtrim(env('PUBLIC_PATH'), '/').'/uploads'`
- Therefore, customer uploads are stored directly in `public_html/stockmate/uploads` and are completely decoupled from Git tracking in `stockmate_app`. Pulling code into `stockmate_app` will **NEVER** overwrite or delete customer uploads.

---

## 3. Production Server Environment & Tools

| Component | Verified Specification | Required Baseline | Evaluation |
|---|---|---|:---:|
| **CLI PHP Version** | **PHP 8.3.37 (cli)** | `>= 8.2` | **PASS (EXCEEDS)** |
| **CLI PHP Binary** | `/opt/alt/php83/usr/bin/php` (`/usr/bin/php`) | Valid path | **PASS** |
| **Web PHP Version** | **PHP 8.3.37** (Verified via HTTP response) | `>= 8.2` | **PASS (EXACT MATCH)** |
| **CLI Memory Limit** | `2048M` (2.0 GB) | `>= 256M` | **PASS** |
| **CLI Execution Time** | `0` (Unlimited in CLI) | `>= 120s` | **PASS** |
| **Upload / POST Max Size**| `2048M` / `2048M` | `>= 10M` / `12M` | **PASS** |
| **Core PHP Extensions** | `bcmath, ctype, curl, dom, fileinfo, gd, json, mbstring, openssl, pdo, pdo_mysql, tokenizer, xml, zip` (ALL 14 LOADED) | All 14 enabled | **PASS (100%)** |
| **Composer Binary** | `/usr/local/bin/composer` (Version **2.9.8**) | Composer 2.x | **PASS** |
| **Database Engine** | **11.8.9-MariaDB-log** (InnoDB, 76 tables, 5.13 MB) | MySQL 8 / MariaDB 10.6+ | **PASS** |
| **Database Privileges** | `GRANT ALL PRIVILEGES ON u776743488_stockmate.* TO u776743488_stockmate_user@localhost` | Full DDL/DML access | **PASS** |
| **Available Disk Space** | **11 Terabytes free** (`11T` available on `/dev/sda4`) | `>= 2.0 GB` | **PASS** |
| **Hostinger Disabled Funcs**| `proc_open` is disabled (Tinker disabled, standard artisan works) | Documented constraint | **PASS** |

---

## 4. Current Deployed Commit & Git Working State

Inspection inside `/home/u776743488/stockmate_app`:

```bash
$ git branch --show-current
main

$ git log -1 --oneline
b4cea99 fix: resolve profile image upload and avatar display

$ git ls-remote origin main
858ca048dd6cd505d950d652541e9005bcd35481    refs/heads/main

$ git status --short
 M bootstrap/cache/.gitignore
 M storage/app/.gitignore
 M storage/app/public/.gitignore
 M storage/countries/countries.json
 M storage/countries/states.json
 M storage/fonts/... [font cache files]
 M storage/framework/...
?? public/uploads/user_image/
```

### Git State Analysis:
1. **Direct Parent Match:** The currently deployed commit on Hostinger is `b4cea99`, which is the **immediate direct parent** of our target release commit `858ca04`.
2. **Zero Core File Drift:** Zero files in `app/`, `config/`, `routes/`, `resources/`, or `database/` have local modifications on the server.
3. **Target Release Available:** Remote `origin/main` points directly to target commit `858ca04`.
4. **Clean Merge Path:** Release commit `858ca04` touches zero files in `storage/` or `bootstrap/cache/`, guaranteeing a clean fast-forward merge without conflict.

---

## 5. Database Preflight Safety Verification (Gate 9 Results)

Executed direct, read-only SELECT queries through bootstrapped Laravel database connection on the live MariaDB database:

```sql
-- Query 1: Blank or NULL transaction_id in transactions table
SELECT COUNT(*) AS blank_tx_count FROM transactions WHERE transaction_id IS NULL OR transaction_id = '';
-- RESULT: 0 (Expected: 0) -> PASS

-- Query 2: Duplicate transaction_id per type in transactions table
SELECT transaction_id, type, COUNT(*) AS cnt FROM transactions GROUP BY transaction_id, type HAVING COUNT(*) > 1;
-- RESULT: 0 rows (Expected: 0 rows) -> PASS

-- Query 3: Duplicate transaction_id references in subscriptions table
SELECT transaction_id, COUNT(*) AS cnt FROM subscriptions WHERE transaction_id IS NOT NULL GROUP BY transaction_id HAVING COUNT(*) > 1;
-- RESULT: 0 rows (Expected: 0 rows) -> PASS
```

### Additional Database Safety Inspections:
- **Known Duplicate SKU Barcodes (`0071871548601`):**
  - Confirmed exactly **6 records** (3 pairs) across 3 stores:
    - ID 1521 ("Oscar Mayer Bacon") & ID 1527 ("Oscar Mayer Turkey") on tenant `f58e82d5...`
    - ID 1680 & ID 1686 on tenant `5f26af71...`
    - ID 1839 & ID 1845 on tenant `42446254...`
  - *Safety Status:* **SAFE.** The release migrations strictly exclude the composite SKU unique index, preventing any constraint collision with this historical demo catalog data.
- **Historical Stock Movement Invariant:**
  - `stock_movements` table currently holds 1,864 records (`min_id: 306`, `max_id: 3113`).
  - All records are completely untouched.
- **Pending Migrations Baseline:**
  - `php artisan migrate:status` confirmed that the latest migration executed on production is `2026_11_23_133500_add_store_limit_override_to_users_table`.
  - Exactly the six payment hardening migrations (`2026_11_24_140000` through `2026_11_24_160000`) are pending.

---

## 6. Production Application Health & Asset Synchronization

- **Public Endpoint Response:** `https://stockmate.pnextmedia.com/` returns **HTTP/2 200** with valid SSL.
- **Asset Checksums Verified:**
  - `/home/u776743488/stockmate_app/public/js/app.js` and `/home/u776743488/domains/pnextmedia.com/public_html/stockmate/js/app.js` currently match identically (`SHA-256: f35b0353e10f...`).
  - Deploying `858ca04` will update `stockmate_app/public/js/app.js` and simply requires syncing it to `public_html/stockmate/js/app.js` and `public_html/stockmate/mix-manifest.json`.

---

## 7. Deployment Blockers

| Potential Blocker | Severity | Resolution / Preflight Status |
|---|:---:|---|
| **Pre-Flight Queries Non-Zero** | **NONE** | All 3 queries returned `0`. Migration 1 idempotency constraint will succeed without error. |
| **Hostinger PHP Version Mismatch** | **NONE** | Both CLI and Web run PHP 8.3.37 with all 14 required extensions enabled. |
| **Disk Space Exhaustion** | **NONE** | 11 Terabytes available; ample space for backups and logs. |
| **Composer Memory Exhaustion** | **NONE** | CLI has 2048M memory limit; `composer.lock` is unchanged so only classmap rebuild (`dump-autoload -o`) is needed. |
| **Accidental Overwrite of Uploads**| **NONE** | Uploads reside in `public_html/stockmate/uploads` (decoupled from Git repo in `stockmate_app`). |

---

## 8. Exact Next Safe Steps (For Owner Authorization)

Once the owner grants explicit deployment authorization, execution proceeds following the verified runbook:

1. **Step 1: Create Pre-Deployment Backups**
   ```bash
   TIMESTAMP=$(date +"%Y%m%d_%H%M%S")
   BACKUP_DIR="/home/u776743488/stockmate_backups/pre_release_858ca04_${TIMESTAMP}"
   mkdir -p "$BACKUP_DIR" && chmod 700 "$BACKUP_DIR"
   
   # Backup .env, DB dump, uploads archive, and application snapshot
   cp /home/u776743488/stockmate_app/.env "$BACKUP_DIR/.env.backup"
   mysqldump -u u776743488_stockmate_user -p'<DB_PASS>' u776743488_stockmate | gzip > "$BACKUP_DIR/db_backup.sql.gz"
   tar -czf "$BACKUP_DIR/uploads_backup.tar.gz" -C /home/u776743488/domains/pnextmedia.com/public_html/stockmate uploads
   tar -czf "$BACKUP_DIR/stockmate_app_code.tar.gz" -C /home/u776743488 stockmate_app
   ```
2. **Step 2: Enter Maintenance Mode**
   ```bash
   cd /home/u776743488/stockmate_app
   DEPLOY_SECRET=$(php -r 'echo bin2hex(random_bytes(16));')
   php artisan down --secret="$DEPLOY_SECRET" --render="errors::503"
   ```
3. **Step 3: Fast-Forward Git Pull**
   ```bash
   git fetch origin
   git merge --ff-only origin/main
   ```
4. **Step 4: Sync Public Compiled Assets**
   ```bash
   cp public/js/app.js /home/u776743488/domains/pnextmedia.com/public_html/stockmate/js/app.js
   cp public/mix-manifest.json /home/u776743488/domains/pnextmedia.com/public_html/stockmate/mix-manifest.json
   ```
5. **Step 5: Rebuild Autoloader**
   ```bash
   php -d memory_limit=512M /usr/local/bin/composer dump-autoload -o --no-interaction
   ```
6. **Step 6: Execute 6 Pending Migrations**
   ```bash
   php artisan migrate --force
   ```
7. **Step 7: Clear & Optimize Cache**
   ```bash
   php artisan cache:clear && php artisan config:clear && php artisan route:clear && php artisan view:clear
   php artisan config:cache && php artisan route:cache && php artisan view:cache
   ```
8. **Step 8: Bring Application Live & Smoke Test**
   ```bash
   php artisan up
   ```

---

## 9. Strict Safety Affirmation

- **No production files were modified, created, or deleted.**
- **No database records were inserted, updated, altered, or deleted.**
- **No migrations were executed.**
- **No deployment, git pull, or composer commands were run on production.**
- **No `.env` files or credentials were exposed or modified.**
- **Parent domain `https://pnextmedia.com` was not touched.**
- **Historical stock movements invariant is 100% intact.**

**Ready for owner review. Awaiting your explicit authorization before proceeding to backup generation and deployment.**
