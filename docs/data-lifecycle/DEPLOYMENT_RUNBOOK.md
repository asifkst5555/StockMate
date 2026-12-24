# Production Deployment Runbook — Hostinger Split-Directory Architecture

- **Target Release:** Branch `feature/global-data-lifecycle-engine`, Commit `694a6f0`
- **Production URL:** `https://pos.ddgbd.com`
- **SSH Target:** `hostinger-stockmate`
- **App Dir:** `/home/u776743488/pos_ddgbd_app` (non-public Laravel app, not a Git repo)
- **Doc Root:** `/home/u776743488/domains/ddgbd.com/public_html/pos` (`public/` target)

---

## 1. Host Capabilities & Architecture Constraints Verified

1. **No atomic symlink deployment (`current -> releases/...`) is configured:** `public_html/pos/index.php` hardcodes `require "/home/u776743488/pos_ddgbd_app/..."`, and `pos_ddgbd_app` is a flat directory with `700`/`755` permissions (`u776743488:o1009734581`). Therefore deployment uses **`php artisan down --retry=60`** + verified local artifact extraction + cache rebuild.
2. **No `composer install` or `npm run prod` on Hostinger:** `composer.json`/`composer.lock` and `package.json`/`package-lock.json` have **`0` changes** between `e7dacd2` and `694a6f0`. Existing production `vendor/` and pre-compiled Mix assets (`public/js/app.js`, `public/js/chunks/*`, `public/mix-manifest.json` from commit `694a6f0`) are used directly.
3. **Preserved Paths (Never Overwritten or Deleted):**
   - App Dir: `.env`, `storage/`, `vendor/`, `bootstrap/cache/` (rebuilt via artisan commands)
   - Doc Root: `uploads/`, `barcode-images/`, `assets/`, `images/`, `fonts/`, `import_demo_files/`, `index.php`, `.htaccess`, `robots.txt`, `storage` symlink (`-> /home/u776743488/pos_ddgbd_app/storage/app/public`)

---

## 2. Step 1 — Local Release Artifact Preparation (Run Locally After Approval)

```bash
cd /Users/macminim4/Projects/StockMate
git checkout feature/global-data-lifecycle-engine
# Confirm clean code baseline at release commit 694a6f0
git rev-parse --short HEAD

# Build 1) Laravel App Artifact (excludes .env, vendor, storage, public, node_modules, tests, .git, bootstrap/cache/*.php)
mkdir -p /tmp/stockmate_release_694a6f0
git archive --format=tar 694a6f0 \
  app bootstrap config database lang resources routes composer.json composer.lock artisan \
  | gzip -c > /tmp/stockmate_release_694a6f0/app_694a6f0.tar.gz

# Build 2) Compiled Frontend Asset Artifact ONLY (public/js, public/css if present, public/mix-manifest.json — excludes uploads/storage/index.php/.htaccess)
git archive --format=tar 694a6f0 public/js public/mix-manifest.json \
  | tar --strip-components=1 -x -f - -C /tmp/stockmate_release_694a6f0
tar -czf /tmp/stockmate_release_694a6f0/assets_694a6f0.tar.gz -C /tmp/stockmate_release_694a6f0 js mix-manifest.json
rm -rf /tmp/stockmate_release_694a6f0/js /tmp/stockmate_release_694a6f0/mix-manifest.json

cd /tmp/stockmate_release_694a6f0
shasum -a 256 app_694a6f0.tar.gz assets_694a6f0.tar.gz > ARTIFACT_SHA256.txt
```

Upload only `app_694a6f0.tar.gz`, `assets_694a6f0.tar.gz`, and `ARTIFACT_SHA256.txt` to `/home/u776743488/tmp_deploy_694a6f0/` via `scp`.

---

## 3. Step 2 — Mandatory Pre-Deploy Backup Gate

Execute `BACKUP_RESTORE_RUNBOOK.md` Section 1 in full before touching `pos_ddgbd_app`, `public_html/pos`, or `u776743488_pos`. Verify `sha256sum -c SHA256SUMS.txt` passes (`OK`).

---

## 4. Step 3 — Maintenance Window, Deploy, Migrate & Cache Rebuild

```bash
cd /home/u776743488/tmp_deploy_694a6f0
sha256sum -c ARTIFACT_SHA256.txt

cd /home/u776743488/pos_ddgbd_app
# 1. Enable maintenance mode cleanly (writes storage/framework/maintenance.php checked by public_html/pos/index.php)
php artisan down --retry=60

# 2. Extract Laravel application & config/migrations/routes/views without overwriting .env, vendor, or storage
tar -xzf /home/u776743488/tmp_deploy_694a6f0/app_694a6f0.tar.gz -C /home/u776743488/pos_ddgbd_app

# 3. Deploy compiled frontend Mix bundles (js/, js/chunks/, mix-manifest.json) preserving uploads/ and storage symlink
tar -xzf /home/u776743488/tmp_deploy_694a6f0/assets_694a6f0.tar.gz -C /home/u776743488/domains/ddgbd.com/public_html/pos

# 4. Enforce safe permissions & verify storage symlink intact
find /home/u776743488/pos_ddgbd_app/app /home/u776743488/pos_ddgbd_app/config /home/u776743488/pos_ddgbd_app/database /home/u776743488/pos_ddgbd_app/routes -type d -exec chmod 755 {} +
find /home/u776743488/pos_ddgbd_app/app /home/u776743488/pos_ddgbd_app/config /home/u776743488/pos_ddgbd_app/database /home/u776743488/pos_ddgbd_app/routes -type f -exec chmod 644 {} +
test -L /home/u776743488/domains/ddgbd.com/public_html/pos/storage

# 5. Clear stale e7dacd2 bootstrap cache BEFORE running migrations so config/lifecycle.php & new providers load cleanly
php artisan optimize:clear

# 6. Execute the 5 additive/FK-hardening lifecycle migrations (order: 2026_12_24_000001 -> 000005)
php artisan migrate --force

# 7. Rebuild Laravel & Spatie caches cleanly
php artisan permission:cache-reset
php artisan config:cache
php artisan route:cache
php artisan view:cache

# 8. Exit maintenance mode
php artisan up
```

---

## 5. Step 4 — Immediate Post-Deploy Health Checks

1. Verify `php artisan migrate:status | tail -n 10` shows all `5` migrations (`2026_12_24_000001`–`000005`) as `Ran`.
2. Verify `https://pos.ddgbd.com/` renders login & loads matching bundle hashes in `mix-manifest.json` (`HTTP 200`, `0` 404 chunk errors).
3. Verify `GET /api/lifecycle/sale/{existingId}/eligibility` returns `200` with `can_delete: false, recommended_action: "reverse"`.
4. Verify `GET /api/lifecycle/approvals` and `GET /api/lifecycle/audit-logs` respond `200` for Admin (`403` for Cashier).
5. Tail `storage/logs/laravel.log` (`tail -n 50`) for any PHP/SQL runtime exceptions.

## 6. Rollback Triggers

Trigger `ROLLBACK_RUNBOOK.md` immediately if:
- Any migration aborts (`migrate --force` non-zero exit),
- Persistent HTTP `500` or login failure on `/login` / `/api/config`,
- Missing Mix chunk (`404` on `/js/chunks/*.js`),
- Any unauthorized `200` or wrong `403` across the `5` predefined roles,
- Stock balance, FIFO cost layer, or tenant-isolation anomaly appears during `POST_DEPLOYMENT_QA.md`.
