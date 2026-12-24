# Production Rollback Runbook — StockMate Lifecycle Release (`694a6f0`)

- **Target Host:** `hostinger-stockmate`
- **Previous Known-Good Release:** `e7dacd22d6669bd74f90c6eaa6f999bfd675c8a7` (`release_e7dacd2_predeploy_<TS>`)

---

## 1. Golden Rule: Protect Live Transactions

> **NEVER blindly restore an older database snapshot or run destructive `migrate:rollback` if live POS sales, purchases, returns, payments, or reversals have occurred after deployment.** Always put the site in `php artisan down --retry=60` first, inspect post-deploy row timestamps (`created_at >= DEPLOY_TIME`), and select the least destructive recovery path below.

---

## 2. Recovery Mode Decision Matrix

| Incident Scenario | Recommended Strategy | Preserves Post-Deploy Sales/Purchases? | Requires Explicit Owner Authorization? |
| --- | --- | --- | --- |
| **1. Failed migration during deploy (`000001`–`000005` aborts mid-run)** | Keep site in `php artisan down`; restore pre-deploy DB dump + extract `e7dacd2` app/docroot backup cleanly (zero live traffic occurred). | N/A (still in maintenance window) | Yes (Release Lead) |
| **2. Missing Mix JS/CSS chunks or asset 404 after `up`** | Re-extract `docroot_public_html_pos` (`mix-manifest.json` + `js/`) or restore `docroot` assets cleanly without touching DB. | Yes (100%) | Operator / Release Lead |
| **3. Failed deployment extraction / HTTP 500 from PHP/Laravel cache / Login failure** | Try `php artisan optimize:clear && config:cache && route:cache`. If code bug persists and no DB writes depend on new code: **Application-Only Rollback** (restore `e7dacd2` app + `docroot` `js/`/`mix-manifest.json`, keep DB migrations intact or forward-fix). | Yes (100%) | Release Lead |
| **4. API authorization (`403`/`200` RBAC) regression or audit log error** | **Forward-fix** small policy/controller patch (migrations `000001`–`000005` are additive & backward-compatible with `e7dacd2` reads) OR **Application-Only Rollback** if pre-`694a6f0` app needs immediate restoration while `lifecycle_*` columns default cleanly (`is_active=1`, `lifecycle_state='posted'`). | Yes (100%) | Release Lead |
| **5. Broken POS checkout / broken sales or purchase history** | Inspect error logs + `2026_12_24_000003`/`000004` interaction. Notice `e7dacd2` writes work seamlessly with `DEFAULT 'posted'` & `ON DELETE RESTRICT`! **Application-Only Rollback** (`e7dacd2` code + assets) safely restores prior checkout code **without rolling back migrations or dropping DB data**. | Yes (100%) | Release Lead |
| **6. Incorrect stock balance or FIFO valuation caused by a bad reversal** | Put app in `down`, compare `lifecycle_audit_logs` & `stock_movements`, issue compensating correction / targeted forward-fix. Do **NOT** restore old DB snapshot if legitimate sales occurred after deploy without exporting/replaying those post-deploy invoices! | Yes (if forward-fixed/reconciled) | **Mandatory Owner + Tech Lead Sign-Off** |
| **7. Severe DB corruption or tenant-isolation data breach requiring full DB revert** | Place site in `down`; export all post-deploy rows (`sales`, `purchases`, `sales_payments`, `expenses`, `customers`) for manual replay/reconciliation; restore `u776743488_pos_<UTC_TS>.sql.gz` + `e7dacd2` code/assets ONLY with written owner sign-off. | Manual replay required for post-deploy transactions | **Mandatory Business Owner Sign-Off** |

---

## 3. Why Application-Only Rollback Is Usually Safe & Preferred Over `migrate:rollback`

1. Migrations `000001`–`000003` are **additive** (`lifecycle_*` tables + nullable/defaulted columns `is_active=1`, `lifecycle_state='posted'`). Existing `e7dacd2` code ignores unknown columns cleanly during reads/inserts!
2. Migration `000004` switches `CASCADE -> RESTRICT`. Rolling it back is unnecessary unless a legacy feature genuinely relied on blind cascading delete (none should!).
3. **Important Rollback Caveat (`2026_12_24_000002`):** Running `php artisan migrate:rollback --step=5` calls `000002::down()`, which **drops `products.archived_at`**, a column that **already existed on production before this release** (see `MIGRATION_SAFETY_REVIEW.md`). Avoid `migrate:rollback --step=5` on production; either leave the additive schema in place during an application-only rollback or restore the pre-deploy SQL snapshot inside maintenance mode.

---

## 4. Application-Only Rollback Commands (Fastest Safe Revert — Preserves All Live DB Data)

```bash
cd /home/u776743488/pos_ddgbd_app
php artisan down --retry=60

# Extract pre-deploy code/config tarball WITHOUT overwriting .env or storage
PRE_BACKUP="/home/u776743488/backups/release_694a6f0_predeploy_<UTC_TS>"
tar -xzf "$PRE_BACKUP/pos_ddgbd_app_code_config_<UTC_TS>.tar.gz" \
  --exclude="./.env" \
  -C /home/u776743488/pos_ddgbd_app

# Restore prior compiled JS & mix-manifest.json preserving uploads/ & storage symlink
tar -xzf "$PRE_BACKUP/docroot_public_html_pos_<UTC_TS>.tar.gz" \
  -C /home/u776743488/domains/ddgbd.com/public_html/pos ./js ./mix-manifest.json

php artisan optimize:clear
php artisan permission:cache-reset
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan up
```

## 5. Emergency Pre-Deploy Database Snapshot Restore (Only When Authorized)

```bash
# Prerequisites: maintenance mode ON + post-deploy transaction delta exported/accounted for + Owner sign-off
gunzip -c "$PRE_BACKUP/u776743488_pos_<UTC_TS>.sql.gz" | mysql --defaults-extra-file="$MYCNF" u776743488_pos
```
