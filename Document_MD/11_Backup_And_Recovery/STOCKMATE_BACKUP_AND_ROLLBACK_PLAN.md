# STOCKMATE — BACKUP AND DISASTER RECOVERY PLAN
## Hostinger Production Installation (`https://stockmate.pnextmedia.com`)

**Project:** StockMate Laravel Inventory & POS  
**Target Environment:** Hostinger Production (`stockmate.pnextmedia.com`)  
**Parent Domain:** `https://pnextmedia.com` (STRICT PROHIBITION: UNTOUCHED)  
**Release Commit:** `858ca048dd6cd505d950d652541e9005bcd35481`  
**Date:** November 25, 2026  
**Auditor / DevOps Agent:** Independent Release Verification Agent (Google DeepMind Antigravity)  
**Execution Mode:** STRICT READ-ONLY DOCUMENTATION (Zero Backups Mutated During Audit)

---

## 1. Backup Strategy & Security Directives

### A. Strict Security Directives
1. **Never Expose Backups to Webroot:** Under no circumstances should database dumps, `.env` copies, or upload archives be stored inside `public_html/` or accessible via HTTP/HTTPS URLs.
2. **Dedicated, Verified Backup Directory:** All backups must be stored in a dedicated directory outside the webroot (e.g. `/home/<user>/backups/`).
3. **Verify Directory Existence and Permissions:** Do not assume `/home/<user>/backups/` exists. The operator must create it and restrict permissions (`chmod 700`) prior to running any backup.
4. **Zero Credentials in Documentation:** Never hardcode live database passwords or API secrets in scripts or logs.

---

## 2. Pre-Deployment Backup Procedures

Execute the following steps in an SSH terminal session before taking down the site or pulling code:

```bash
# 1. Establish and test backup directory
BACKUP_DIR="/home/<user>/backups"
mkdir -p "$BACKUP_DIR"
chmod 700 "$BACKUP_DIR"

# Verify write permission
touch "$BACKUP_DIR/.perm_test" && rm -f "$BACKUP_DIR/.perm_test" || {
  echo "FATAL: $BACKUP_DIR is not writable! Resolve permissions before proceeding."; exit 1;
}

TIMESTAMP=$(date +"%Y%m%d_%H%M%S")
WEBROOT="/home/<user>/domains/stockmate.pnextmedia.com/public_html"
cd "$WEBROOT" || exit 1
```

---

### A. Full Production MySQL Database Dump
Generate a compressed, single-transaction database dump:

```bash
# Export compressed MySQL dump
mysqldump --single-transaction --quick --routines --triggers \
  -h localhost -u <DB_USERNAME> -p'<DB_PASSWORD>' <DB_DATABASE> | gzip > "$BACKUP_DIR/db_backup_${TIMESTAMP}.sql.gz"

# Verify backup integrity
gzip -t "$BACKUP_DIR/db_backup_${TIMESTAMP}.sql.gz" && echo "Database backup GZIP integrity OK."

# Confirm non-zero file size
ls -lh "$BACKUP_DIR/db_backup_${TIMESTAMP}.sql.gz"
```
*hPanel Alternative:* If SSH is unavailable, log into hPanel -> **Files** -> **Backups** -> **Database Backups** and generate a point-in-time snapshot, or export via **phpMyAdmin** as a gzipped SQL file.

---

### B. User Uploads Archive (`public/uploads`)
Archive all brand logos, user avatars, setting files, and product images:

```bash
tar -czf "$BACKUP_DIR/uploads_backup_${TIMESTAMP}.tar.gz" public/uploads

# Verify archive readable and non-empty
tar -tzf "$BACKUP_DIR/uploads_backup_${TIMESTAMP}.tar.gz" | head -n 10
```

---

### C. Production Environment File (`.env`)
```bash
cp .env "$BACKUP_DIR/.env.backup_${TIMESTAMP}"
chmod 600 "$BACKUP_DIR/.env.backup_${TIMESTAMP}"

# Verify file exists and is non-empty
test -s "$BACKUP_DIR/.env.backup_${TIMESTAMP}" && echo ".env backup OK."
```

---

### D. Current Application Codebase Snapshot
Snapshot the application code before Git pull/merge:

```bash
tar --exclude='storage/framework/cache/*' \
    --exclude='storage/framework/sessions/*' \
    --exclude='storage/framework/views/*' \
    --exclude='storage/logs/*' \
    --exclude='public/uploads/*' \
    --exclude='node_modules' \
    -czf "$BACKUP_DIR/app_code_backup_${TIMESTAMP}.tar.gz" .

ls -lh "$BACKUP_DIR/app_code_backup_${TIMESTAMP}.tar.gz"
```

---

## 3. Realistic Recovery Categories & Rollback Protocol

The simplistic "three-minute rollback" has been replaced by four distinct, conditional recovery protocols based on when and how a defect is encountered.

---

### Scenario 1: Code-Only Rollback (Failure Occurred BEFORE Migrations)
- **Applicability:** Issue encountered during Git merge, Composer autoloading, or failed SQL pre-flight checks before `artisan migrate` was run.
- **Estimated Time:** Under 2 minutes.
- **Procedure:**
  ```bash
  cd "$WEBROOT"
  git checkout b4cea992e517726dffcdc42a3df3739be5b60a1d
  php -d memory_limit=512M composer dump-autoload -o
  php artisan config:clear && php artisan config:cache
  php artisan up
  ```

---

### Scenario 2: Code Rollback with Additive Schema Preserved (Post-Migration Defect)
- **Applicability:** Migrations completed successfully, but critical frontend, UI, or non-database application regressions emerge post-deployment.
- **Critical Schema Rule:** All 6 release migrations are **purely additive** (new tables `payment_intents`, `payment_webhook_events`, etc., and nullable column additions). Older code (`b4cea99`) **can run safely on top of this newly migrated database**.
- **Financial Data Protection Directive:** **DO NOT DROP NEW PAYMENT TABLES.** If live customer transactions or webhook events were processed post-deployment, rolling back migrations will permanently delete customer transaction records!
- **Procedure:**
  ```bash
  cd "$WEBROOT"
  php artisan down
  # Roll back codebase only; leave database tables intact
  git checkout b4cea992e517726dffcdc42a3df3739be5b60a1d
  php -d memory_limit=512M composer dump-autoload -o
  php artisan config:clear && php artisan config:cache
  php artisan route:clear && php artisan route:cache
  php artisan up
  ```
- **Webhook Delivery Implications:**
  - Reverting code to `b4cea99` un-registers the new `/api/v1/payment-webhooks/*` routes.
  - Payment providers (Stripe/PayPal) attempting webhook delivery will receive HTTP 404.
  - Standard providers automatically retry failed deliveries for 24–72 hours with exponential backoff.
  - **Do NOT manually pause provider webhooks** unless a documented, provider-specific SOP is established. The retries will succeed once the hardened release is redeployed.

---

### Scenario 3: Partial Migration Failure (MySQL Implicit Commit Recovery)
- **Applicability:** `php artisan migrate --force` halted midway with an exception.
- **Root Cause & Mechanics:** In MySQL, DDL statements (`CREATE TABLE`, `ALTER TABLE`) execute an **implicit commit**. They cannot be rolled back via database transactions. If Migration 4 fails, Migrations 1–3 are committed, but Migration 4's partial alterations remain unrecorded in Laravel's `migrations` table.
- **Directives:**
  - **DO NOT** blindly run `php artisan migrate:rollback --force`.
  - **DO NOT** blindly re-run `php artisan migrate --force`.
- **Procedure:**
  1. Keep application in maintenance mode.
  2. Inspect migration status: `php artisan migrate:status`.
  3. Inspect MySQL physical schema to evaluate the failure point.
  4. Restore the clean database baseline from the verified pre-deployment dump:
     ```bash
     gunzip < "$BACKUP_DIR/db_backup_${TIMESTAMP}.sql.gz" | mysql -h localhost -u <DB_USER> -p'<DB_PASS>' <DB_NAME>
     ```
  5. Revert application code if necessary: `git checkout b4cea992e517726dffcdc42a3df3739be5b60a1d`.
  6. Rebuild cache: `php artisan config:clear && php artisan config:cache`.
  7. Bring application back up once restored: `php artisan up`.

---

### Scenario 4: Full Disaster Recovery (Catastrophic Filesystem / Database Corruption)
- **Applicability:** Server filesystem corruption, accidental directory deletion, or unrecoverable database corruption.
- **Estimated Time:** 10 to 20 minutes (depending on database dump size and host I/O).
- **Procedure:**
  1. Ensure maintenance mode is active (or serve temporary 503 static index.html).
  2. Restore application code from snapshot:
     ```bash
     cd /home/<user>/domains/stockmate.pnextmedia.com
     tar -xzf "$BACKUP_DIR/app_code_backup_${TIMESTAMP}.tar.gz"
     ```
  3. Restore user uploads from archive:
     ```bash
     tar -xzf "$BACKUP_DIR/uploads_backup_${TIMESTAMP}.tar.gz" -C "$WEBROOT/"
     ```
  4. Restore `.env` file:
     ```bash
     cp "$BACKUP_DIR/.env.backup_${TIMESTAMP}" "$WEBROOT/.env"
     chmod 600 "$WEBROOT/.env"
     ```
  5. Restore MySQL database from pre-deployment dump:
     ```bash
     gunzip < "$BACKUP_DIR/db_backup_${TIMESTAMP}.sql.gz" | mysql -h localhost -u <DB_USER> -p'<DB_PASS>' <DB_NAME>
     ```
  6. Reset permissions and rebuild caches:
     ```bash
     cd "$WEBROOT"
     chmod -R 775 storage bootstrap/cache
     chmod -R 755 public/uploads
     php artisan config:clear && php artisan config:cache
     php artisan route:clear && php artisan route:cache
     php artisan up
     ```
  7. **Verify Critical Historical Invariant:**
     ```bash
     mysql -h localhost -u <DB_USER> -p'<DB_PASS>' <DB_NAME> \
       -e "SELECT id, product_id, quantity_after, unit_cost FROM stock_movements WHERE id = 3234;"
     # MUST RETURN: id=3234, quantity_after=53, unit_cost=8.99
     ```
