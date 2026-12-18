# STOCKMATE — SAFE IN-PLACE DEPLOYMENT RUNBOOK
## Hostinger Production Installation (`https://stockmate.pnextmedia.com`)

**Target Environment:** Hostinger Cloud / Shared Hosting (`stockmate.pnextmedia.com`)  
**Parent Domain:** `https://pnextmedia.com` (STRICT PROHIBITION: DO NOT MODIFY)  
**Release Commit:** `858ca048dd6cd505d950d652541e9005bcd35481`  
**Deployment Type:** In-Place Application Update (NOT a fresh install)  
**Date:** November 25, 2026  
**Auditor / DevOps Agent:** Independent Release Verification Agent (Google DeepMind Antigravity)  
**Execution Mode:** RUNBOOK SPECIFICATION ONLY (Zero Production Commands Executed by Agent)

---

## 1. Safety Principles & Operator Guidelines

1. **In-Place Update Only:** This procedure updates the existing application directory. It does NOT wipe the directory, recreate databases, or reset user data.
2. **Never Automatically Reset or Discard Production Files:**
   - `git reset --hard` — **STRICTLY PROHIBITED** (destroys server customizations, hotfixes, and configs).
   - `git clean -fd` — **STRICTLY PROHIBITED** (deletes untracked runtime files, uploads, and logs).
   - If local changes exist, stop and manually back them up before deciding how to proceed.
3. **Preserve User Files:** `public/uploads/` and `.env` must NEVER be overwritten, cleared, or deleted.
4. **Zero Production Secret Exposure:** Never display database passwords or API keys in terminal logs or documentation.
5. **Historical Invariant Protection:** `stock_movements.id = 3234` must remain permanently untouched.

---

## 2. Pre-Deployment Setup: Secure Backup Directory & Environment Discovery

Before starting, establish a verified backup directory outside the webroot and discover active system binary paths.

```bash
# 1. Discover active webroot (Placeholder: replace with actual absolute path)
WEBROOT="/home/<user>/domains/stockmate.pnextmedia.com/public_html"
cd "$WEBROOT" || { echo "ERROR: Cannot enter webroot"; exit 1; }

# 2. Establish and verify secure backup directory outside webroot
BACKUP_DIR="/home/<user>/backups"
mkdir -p "$BACKUP_DIR"
chmod 700 "$BACKUP_DIR"

# Verify write permission
touch "$BACKUP_DIR/.write_test" && rm -f "$BACKUP_DIR/.write_test" || {
  echo "FATAL: $BACKUP_DIR is not writable! Resolve permissions before proceeding."; exit 1;
}

# 3. Discover environment binary paths
PHP_BIN=$(which php)
COMPOSER_BIN=$(which composer 2>/dev/null || echo "")

echo "Discovered PHP:      $PHP_BIN ($($PHP_BIN -v | head -n 1))"
echo "Discovered Composer: ${COMPOSER_BIN:-'NOT FOUND IN PATH'}"
echo "Backup Directory:    $BACKUP_DIR"
```

---

## 3. Deployment Phase 1: Pre-Deployment Gates & Backups

### Step 1.1: Verify Pre-Flight Git Working State
```bash
cd "$WEBROOT"

# Check 1: Branch must be main
CURRENT_BRANCH=$(git branch --show-current)
echo "Current branch: $CURRENT_BRANCH"
if [ "$CURRENT_BRANCH" != "main" ]; then
  echo "FATAL: Not on 'main' branch (detected: $CURRENT_BRANCH or detached HEAD)! STOP."; exit 1;
fi

# Check 2: Inspect status for local modifications
git status --short
```
*Rule:* If `git status --short` reveals modified tracked files (e.g. customized `.htaccess` or configs):
- **STOP.** Do not use `git reset` or `git checkout -- .`.
- Manually back up the modified files: `cp <file> "$BACKUP_DIR/<file>.local_mod"`.
- If safe, stash with an explicit label: `git stash save "hostinger-pre-deploy-local-mods"`.

---

### Step 1.2: Generate Pre-Deployment Backups
```bash
TIMESTAMP=$(date +"%Y%m%d_%H%M%S")

# 1. Back up existing .env
cp .env "$BACKUP_DIR/.env.backup_${TIMESTAMP}"
chmod 600 "$BACKUP_DIR/.env.backup_${TIMESTAMP}"

# 2. Archive public/uploads
tar -czf "$BACKUP_DIR/uploads_backup_${TIMESTAMP}.tar.gz" public/uploads

# 3. Snapshot existing application codebase (excluding runtime cache & uploads)
tar --exclude='storage/framework/cache/*' \
    --exclude='storage/framework/sessions/*' \
    --exclude='storage/framework/views/*' \
    --exclude='storage/logs/*' \
    --exclude='public/uploads/*' \
    --exclude='node_modules' \
    -czf "$BACKUP_DIR/app_code_backup_${TIMESTAMP}.tar.gz" .

# 4. Create full MySQL database dump (via SSH or hPanel phpMyAdmin)
mysqldump --single-transaction --quick --routines --triggers \
  -h localhost -u <DB_USER> -p'<DB_PASS>' <DB_NAME> | gzip > "$BACKUP_DIR/db_backup_${TIMESTAMP}.sql.gz"

# 5. Verify database backup integrity
gzip -t "$BACKUP_DIR/db_backup_${TIMESTAMP}.sql.gz" && echo "Database backup VERIFIED."
```

---

### Step 1.3: Mandatory SQL Pre-Flight Verification (Gate 9)
Execute the three queries in MySQL. All three must return `0`:
```sql
-- Check 1: Blank transaction IDs
SELECT COUNT(*) FROM transactions WHERE transaction_id IS NULL OR transaction_id = '';
-- MUST RETURN: 0

-- Check 2: Duplicate transaction IDs per type
SELECT transaction_id, type, COUNT(*) FROM transactions GROUP BY transaction_id, type HAVING COUNT(*) > 1;
-- MUST RETURN: Empty set (0 rows)

-- Check 3: Duplicate transaction IDs on subscriptions
SELECT transaction_id, COUNT(*) FROM subscriptions WHERE transaction_id IS NOT NULL GROUP BY transaction_id HAVING COUNT(*) > 1;
-- MUST RETURN: Empty set (0 rows)
```
*Rule:* If any query returns a non-zero count, **STOP IMMEDIATELY**. Do not proceed to maintenance mode or migrations.

---

## 4. Deployment Phase 2: Maintenance Mode with Dynamic Secret

Generate a cryptographically secure one-time secret. Never hardcode or commit this secret.

```bash
cd "$WEBROOT"

# Generate 32-character random bypass secret
DEPLOY_SECRET=$($PHP_BIN -r 'echo bin2hex(random_bytes(16));')

# Put application into maintenance mode
$PHP_BIN artisan down --secret="$DEPLOY_SECRET" --render="errors::503"

echo "================================================================="
echo "APPLICATION IN MAINTENANCE MODE"
echo "Bypass URL for testing: https://stockmate.pnextmedia.com/$DEPLOY_SECRET"
echo "================================================================="
```

---

## 5. Deployment Phase 3: Codebase Update (Method Specific)

### Option A: Direct SSH Deployment (Recommended if SSH is Active)
```bash
cd "$WEBROOT"

# 1. Fetch latest commits from remote origin
git fetch origin

# 2. Verify target commit
git log -1 origin/main --oneline
# Expected output: 858ca04 feat: harden StockMate POS, inventory, payments and security

# 3. Verify fast-forward compatibility
git merge-base --is-ancestor HEAD origin/main || {
  echo "FATAL: Local branch has diverged from origin/main! STOP."; exit 1;
}

# 4. Fast-forward merge
git merge --ff-only origin/main
```

### Option B: Hostinger hPanel Git Deployment Tool
If deploying via Hostinger hPanel's Git interface:
1. Navigate to hPanel -> **Advanced** -> **Git**.
2. Select the repository linked to `stockmate.pnextmedia.com`.
3. Confirm branch is set to `main`.
4. Click **Deploy** / **Pull**.
5. Once complete, return to SSH terminal to verify:
   ```bash
   git rev-parse HEAD
   # Must return: 858ca048dd6cd505d950d652541e9005bcd35481
   ```

---

## 6. Deployment Phase 4: Dependency & Autoload Handling

### Critical Composer Safety Rule:
`composer.json` and `composer.lock` **did not change** in commit `858ca04`. Running a full `composer install` is **unnecessary** and risks shared hosting memory exhaustion.

```bash
cd "$WEBROOT"

# Verify current vendor state
if [ -d "vendor" ] && [ -f "vendor/autoload.php" ]; then
  echo "Vendor directory exists. Generating optimized classmap for new application classes..."
  
  # Option 1: Fast classmap rebuild with memory override (PREFERABLE)
  $PHP_BIN -d memory_limit=512M ${COMPOSER_BIN:-composer} dump-autoload -o --no-interaction
  
else
  echo "Vendor directory missing or incomplete. Performing full production install..."
  $PHP_BIN -d memory_limit=512M ${COMPOSER_BIN:-composer} install --no-dev --optimize-autoloader --no-interaction
fi
```
*Note on Scripts:* `composer dump-autoload` triggers `post-autoload-dump` (`@php artisan package:discover`). Because migrations have not run yet, verify that `package:discover` completes without error.

---

## 7. Deployment Phase 5: Database Migrations Execution

```bash
cd "$WEBROOT"

# 1. Check current migration baseline
$PHP_BIN artisan migrate:status

# 2. Execute pending payment migrations
$PHP_BIN artisan migrate --force

# 3. Confirm all six migrations are recorded as 'Ran'
$PHP_BIN artisan migrate:status
```

*Important Notice on Failure:*
If `migrate --force` throws an exception, **STOP IMMEDIATELY**. Do not blindly run `migrate:rollback`. Follow the [Partial Migration Failure Recovery Protocol](#scenario-3-partial-migration-failure) below.

---

## 8. Deployment Phase 6: Cache Optimization & Permissions

```bash
cd "$WEBROOT"

# 1. Flush stale cache manifests
$PHP_BIN artisan cache:clear
$PHP_BIN artisan config:clear
$PHP_BIN artisan route:clear
$PHP_BIN artisan view:clear

# 2. Rebuild optimized production cache manifests
$PHP_BIN artisan config:cache
$PHP_BIN artisan route:cache
$PHP_BIN artisan view:cache

# 3. Verify directory permissions
chmod -R 775 storage bootstrap/cache
chmod -R 755 public/uploads
```

---

## 9. Deployment Phase 7: Application Live & Smoke Verification

```bash
cd "$WEBROOT"

# Bring application out of maintenance mode
$PHP_BIN artisan up
echo "Application is now LIVE."
```

### Mandatory Verification Checklist (Smoke Tests):
1. **Public Landing Page:** Visit `https://stockmate.pnextmedia.com/` (HTTP 200, pricing cards render, zero 500 errors).
2. **Super Admin Dashboard:** Visit `https://stockmate.pnextmedia.com/#/admin/dashboard` (Admin login works, dashboard statistics load).
3. **POS Checkout Workflow:** Visit `https://stockmate.pnextmedia.com/#/app/pos` (Cart loads products, payment modal opens).
4. **Historical Invariant Verification:**
   ```bash
   mysql -h localhost -u <DB_USER> -p'<DB_PASS>' <DB_NAME> \
     -e "SELECT id, product_id, quantity_after, unit_cost FROM stock_movements WHERE id = 3234;"
   # MUST RETURN: id=3234, quantity_after=53, unit_cost=8.99
   ```

---

## 10. Conditional Rollback & Recovery Procedures

The previously proposed "three-minute rollback" has been replaced with four realistic, conditional operational recovery procedures:

```mermaid
flowchart TD
    Issue["Deployment Issue Detected"] --> CheckType{"When Did It Fail?"}
    CheckType -->|"Before Migrations"| R1["Scenario 1: Code-Only Rollback (< 2 mins)"]
    CheckType -->|"During Migration (Error)"| R3["Scenario 3: Partial Migration Recovery (Restore DB)"]
    CheckType -->|"After Migrations (Clean DB)"| R2["Scenario 2: Code Rollback + Additive DB Intact"]
    CheckType -->|"Data Corruption / Fatal"| R4["Scenario 4: Full Disaster Recovery Restore (10-15 mins)"]
```

---

### Scenario 1: Code-Only Rollback (Failed Before Migrations)
- **Condition:** Issue occurred during Git merge, Composer, or pre-flight checks before `migrate` was run.
- **Procedure:**
  ```bash
  cd "$WEBROOT"
  git checkout b4cea992e517726dffcdc42a3df3739be5b60a1d
  $PHP_BIN -d memory_limit=512M composer dump-autoload -o
  $PHP_BIN artisan config:clear && $PHP_BIN artisan config:cache
  $PHP_BIN artisan up
  ```

---

### Scenario 2: Application Code Rollback with Additive Schema Intact (Post-Migration)
- **Condition:** Migrations completed successfully, but critical frontend or API regressions are discovered post-deployment.
- **Important Schema Rule:** Because all 6 migrations are **purely additive** (new tables and nullable columns), older application code (`b4cea99`) **can run safely on the newly migrated database**.
- **Important Data Rule:** **DO NOT DROP NEW PAYMENT TABLES** if live customer transactions, webhook events, or audit records were created. Rolling back tables permanently destroys financial records!
- **Procedure:**
  ```bash
  cd "$WEBROOT"
  $PHP_BIN artisan down
  # Roll back code only to previous stable release
  git checkout b4cea992e517726dffcdc42a3df3739be5b60a1d
  $PHP_BIN -d memory_limit=512M composer dump-autoload -o
  $PHP_BIN artisan config:clear && $PHP_BIN artisan config:cache
  $PHP_BIN artisan route:clear && $PHP_BIN artisan route:cache
  $PHP_BIN artisan up
  ```
  *Webhook Note:* Reverting to `b4cea99` removes the `/api/v1/payment-webhooks/*` routes. Incoming webhooks will receive HTTP 404 until redeployment. Do not disable provider webhooks unless following provider-specific maintenance guides.

---

### Scenario 3: Partial Migration Failure
- **Condition:** `php artisan migrate --force` failed midway through execution.
- **Risk:** Due to MySQL implicit commits, some DDL changes are committed while the failed migration is unrecorded. Blind `migrate:rollback` will NOT clean up unrecorded DDL changes.
- **Procedure:**
  1. Keep application in maintenance mode.
  2. Inspect migration status: `$PHP_BIN artisan migrate:status`.
  3. **Do not guess manual DDL.** Restore database schema from pre-deployment backup:
     ```bash
     gunzip < "$BACKUP_DIR/db_backup_${TIMESTAMP}.sql.gz" | mysql -h localhost -u <DB_USER> -p'<DB_PASS>' <DB_NAME>
     ```
  4. Revert code to `b4cea99` if necessary.
  5. Clear caches: `$PHP_BIN artisan cache:clear && $PHP_BIN artisan config:clear`.
  6. Investigate migration failure log before re-attempting.

---

### Scenario 4: Full Disaster Recovery Restore
- **Condition:** Catastrophic failure, broken filesystem, or data corruption.
- **Procedure:** Refer to [STOCKMATE_BACKUP_AND_ROLLBACK_PLAN.md](file:///Users/macminim4/Projects/digital-inventory-with-pos/STOCKMATE_BACKUP_AND_ROLLBACK_PLAN.md) Section 4.
