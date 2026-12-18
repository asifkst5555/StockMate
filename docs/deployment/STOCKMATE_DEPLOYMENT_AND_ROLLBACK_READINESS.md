# StockMate — Deployment & Rollback Readiness Audit

## 1. Current Deployment Topology (Verified Read-Only)

| Component | Verified Value |
| --- | --- |
| **GitHub Repo & Branch** | `https://github.com/asifkst5555/StockMate.git` (`main`) |
| **Deployed Production Commit** | `b4cea99` (`b4cea992e517726dffcdc42a3df3739be5b60a1d`) |
| **Local Uncommitted Changes** | `ActiveStoreIndicator.css`, `public/js/app.js`, `public/mix-manifest.json` (global store selector hover/focus fix, not yet committed/deployed) + untracked `stockMate_feature_doc/` & `stockmate_system_audit/` |
| **Hostinger Private App Dir** | `/home/u776743488/stockmate_app` |
| **Hostinger Public Web Root** | `/home/u776743488/domains/pnextmedia.com/public_html/stockmate` |
| **Parent Site (Out of Scope)** | `https://pnextmedia.com` (verified `HTTP/2 200`, untouched) |
| **SSH Access** | Non-interactive key-based SSH (`~/.ssh/id_ed25519_stockmate` → `u776743488@147.93.42.55:65002`) — working |
| **Runtime** | PHP `8.3.37` (`gd`, `imagick`, `mbstring`, `pdo_mysql`, `zip`), `APP_ENV=production`, `APP_DEBUG=false`, `FILESYSTEM_DISK=public`, `MEDIA_DISK=public`, `QUEUE_CONNECTION=database` |
| **Disk Usage** | `50%` used (`11T` free on `/home/u776743488`) |

---

## 2. Deployment & Operations Strengths
- Split `PUBLIC_PATH` storage root is now fixed in `config/filesystems.php` and verified under `php artisan config:cache`.
- `APP_DEBUG=false` and `APP_ENV=production` are properly configured in Hostinger `.env`.
- Key-based SSH deployment and timestamped rollback backups (`/home/u776743488/backups/stockmate_profile_fix_20261123_181948`) are operational.
- Zero destructive DB operations are required for current deployments.

---

## 3. Deployment & Rollback Risks Identified
1. **`symlink()` Disabled on Hostinger PHP:** Running `php artisan storage:link` throws `Call to undefined function Illuminate\Filesystem\symlink()` (confirmed in production `laravel.log` at `2026-11-23 12:36:31`). Do not run `storage:link` in deploy scripts.
2. **Manual Frontend Asset Sync Required:** Because Hostinger serves from `public_html/stockmate` while Git lives in `stockmate_app`, every frontend deploy must explicitly copy `public/js/app.js`, `public/mix-manifest.json` (and any updated `public/css/*` or `public/images/*`) into `public_html/stockmate/` and verify SHA-256 checksums.
3. **No Automated Database Backups or Restore Drills:** While manual file backups exist in `/home/u776743488/backups/`, there is no automated daily `mysqldump` + retention policy or verified restore procedure.
4. **No External Error Monitoring / Log Rotation:** `storage/logs/laravel.log` grows unbounded and errors are only discovered via manual SSH tailing.
5. **No Zero-Downtime Atomic Release Symlinks:** `git pull` updates files in place; pairing deployments with `php artisan down --secret=...` / `php artisan up` is recommended for multi-file security/schema updates.
6. **PHP Version Drift:** Local Docker runs PHP `8.2.36` while Hostinger runs PHP `8.3.37`; upgrade local Docker to PHP `8.3` to catch 8.3 deprecations before deploy.

---

## 4. Standard Rollback Readiness Checklist
Before every future production release:
1. Record `PREV_COMMIT=$(git rev-parse HEAD)` in a timestamped `/home/u776743488/backups/<release>_<TS>/` directory.
2. Back up `public_html/stockmate/js/app.js`, `public_html/stockmate/mix-manifest.json`, `public_html/stockmate/uploads/`, and take a `mysqldump` before any migration.
3. Rollback command sequence (code + assets, preserving all user uploads & DB data):
   - `cd /home/u776743488/stockmate_app && git reset --hard <PREV_COMMIT>`
   - Restore backed-up `app.js` and `mix-manifest.json` into `public_html/stockmate/`
   - `php artisan optimize:clear && php artisan config:cache && php artisan route:cache && php artisan view:cache`
   - Never roll back or wipe production database tables unless a migration explicitly failed before live writes.
