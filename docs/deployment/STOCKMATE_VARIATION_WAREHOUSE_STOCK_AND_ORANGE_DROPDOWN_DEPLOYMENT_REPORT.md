# STOCKMATE — VARIATION WAREHOUSE STOCK & ORANGE DROPDOWN DEPLOYMENT REPORT

**Deployment Timestamp (UTC):** `2026-12-03 16:50 UTC`  
**Production URL:** `https://pos.ddgbd.com`  
**Overlay Source:** `../Stock_Mate_variation_stock_display_fix`  
**SSH Alias:** `hostinger-stockmate`

---

## 1. Pre-Deployment Backup & Baseline Verification
- Verified `/home/u776743488/backups/pos_pre_deploy_20261203_155014`:
  - `db_backup_20261203_155014.sql.gz` (`gzip -t` passed)
  - `pos_ddgbd_app_20261203_155014.tar.gz` (`tar -tzf` passed)
  - `public_html_pos_20261203_155014.tar.gz` (`tar -tzf` passed)
- Verified `diff -u` of `Product.php` and `MainProductAPIController.php` against production: only the intended `warehouse_id` serialization and `show()` eager-loading hunks differed.
- Verified `public_overlay/js/app.js` preserves all production modules (`account/subscription`: 8, `form-field-settings`: 9, `import-jobs`: 10, `custom-reports`: 16, `pos-redesigned`: 117) and includes `sm-wh-dropdown` (24) and `sm-stock-breakdown-btn` (5).

---

## 2. Files Deployed
- **Laravel App (`/home/u776743488/pos_ddgbd_app`):**
  - `app/Models/Product.php` (`sha256: 776880af...`)
  - `app/Http/Controllers/API/MainProductAPIController.php` (`sha256: d125a6d7...`)
- **Public Assets (`/home/u776743488/domains/ddgbd.com/public_html/pos` & `pos_ddgbd_app/public`):**
  - `js/app.js` (`sha256: 0d1db36f...`, includes `WarehouseStockFilterDropdown.js`, `WarehouseStockBreakdownDrawer.js`, `WarehouseStockBreakdown.css`, `productWarehouseStockHelpers.js`, `Product.js`, `ProductDetail.js`)
  - `mix-manifest.json` (`"/js/app.js": "/js/app.js?id=1985f3d89196da2fa20d167cd6d75dfa"`)
- **Database & Migrations:** `0` migrations run, `0` warehouse or stock records modified. `.env`, `storage/`, `uploads/`, and all existing SaaS modules preserved.

---

## 3. Commands Executed on Production
- `tar -xzf /tmp/var_app.tar.gz -C /home/u776743488/pos_ddgbd_app`
- `tar -xzf /tmp/var_pub.tar.gz -C /home/u776743488/domains/ddgbd.com/public_html/pos`
- `tar -xzf /tmp/var_pub.tar.gz -C /home/u776743488/pos_ddgbd_app/public`
- `php artisan optimize:clear`
- `php artisan optimize`

---

## 4. Production Verification Results

| Check | Status | Evidence |
| :--- | :--- | :--- |
| `https://pos.ddgbd.com` & `/login` | **PASS** | `302` → `/login`; `/login` returns `HTTP/2 200` (`PHP/8.3.37`) |
| `mix-manifest.json` cache-busted `app.js` | **PASS** | Serves `/js/app.js?id=1985f3d89196da2fa20d167cd6d75dfa` |
| `MainProductAPIController::index()` stock totals | **PASS** | Page 1 (`15` roots, `50` variations): `home=1123 + rest=152 = total=1275` |
| `MainProductAPIController::show(2120)` (`HAF-0004`) | **PASS** | `2120` (`Home=144, Rest=0, Total=144`), `2121` (`Home=25, Rest=0, Total=25`), `2122` (`Home=0, Rest=0, Total=0`) |
| Tenant isolation (`MainProductAPIController::show`) | **PASS** | `CROSS_TENANT_MAIN_PRODUCT_BLOCKED=YES` |
| Post-deployment logs (`storage/logs/laravel.log`) | **PASS** | Zero errors after deployment (`16:50 UTC`) |
| Interactive Chrome UI QA (orange dropdown, Breakdown drawer) | **Manual QA Required** | Chrome DevTools MCP blocked on host macOS (`EPERM` on `DevToolsActivePort`); please hard-refresh `https://pos.ddgbd.com/user/products` in Chrome |

---

## 5. Rollback Instructions
If rollback is ever required (preserving any new sales/transactions):
1. Restore `/home/u776743488/pos_ddgbd_app/app/Models/Product.php`, `MainProductAPIController.php`, and `/home/u776743488/domains/ddgbd.com/public_html/pos` from `/home/u776743488/backups/pos_pre_deploy_20261203_155014/pos_ddgbd_app_20261203_155014.tar.gz` and `public_html_pos_20261203_155014.tar.gz`.
2. Run `php artisan optimize:clear && php artisan optimize`.
3. Do **not** restore the database dump if newer production sales exist.
