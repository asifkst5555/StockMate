# HISHNA AGRO FOOD — POS PRODUCT VISIBILITY PRODUCTION DEPLOYMENT REPORT

**Deployment Status:** **DEPLOYED & VERIFIED**  
**Deployment Timestamp (UTC):** `2026-12-03 17:44 UTC`  
**Production URL:** `https://pos.ddgbd.com`  
**SSH Alias:** `hostinger-stockmate`  
**Overlay Source:** `../Stock_Mate_pos_regression_fix`  
**Tenant / Store:** `Hishna Agro Food` (`admin@hishna.com`, Store ID: `1063`, Tenant ID: `05322b3a-3170-45e2-9ac7-c56ca23ab23f`)

---

## 1. Pre-Deployment Backup & Parity Verification

- **Verified Backup:** `/home/u776743488/backups/pos_pre_deploy_20261203_155014`
  - `db_backup_20261203_155014.sql.gz` (`239K`, `gzip -t` passed)
  - `pos_ddgbd_app_20261203_155014.tar.gz` (`195M`, `tar -tzf` passed)
  - `public_html_pos_20261203_155014.tar.gz` (`51M`, `tar -tzf` passed)
- **Production-Matched Diffs:** Confirmed `diff -u` against live production `Product.php` and `ProductAPIController.php` contained only the approved POS visibility (`in_stock_only`) and warehouse-scoped `in_stock` (`useWarehouseScopedInStock`) hunks, preserving `MainProductAPIController.php` and all production features.
- **Frontend Feature Parity (`public_overlay/js/app.js`):** Verified presence of all existing SaaS modules and previous deployments (`account/subscription`: 8, `form-field-settings`: 9, `import-jobs`: 10, `custom-reports`: 16, `pos-redesigned`: 117, `sm-wh-dropdown`: 24, `sm-stock-breakdown-btn`: 5) alongside `in_stock_only` and `pos_enabled`.

---

## 2. Deployed Files & Cache Operations

- **Laravel App (`/home/u776743488/pos_ddgbd_app`):**
  - `app/Models/Product.php` (`sha256: 05ef64ca74ec44550c42de84bf95a70f9a3978adabc085613fd093c4f913f7e3`)
  - `app/Http/Controllers/API/ProductAPIController.php` (`sha256: 09c0f0317323f49d529047f2a52bf8268d7306d5227690a0191eaaf9cf8174a8`)
- **Public Assets (`/home/u776743488/domains/ddgbd.com/public_html/pos` & `pos_ddgbd_app/public`):**
  - `js/app.js` (`sha256: df65412d78261b332b6828fedb3b3c985d0368b3df1ad61e62bd5a05805e1898`)
  - `mix-manifest.json` (`"/js/app.js": "/js/app.js?id=bde1cf49901cff4ee6a00da268368f5e"`)
- **Cache Commands:** `php artisan optimize:clear` (all `DONE`) and `php artisan optimize` (`config 13ms DONE`, `routes 48ms DONE`).
- **Database Safety:** `0` migrations, `0` seeders, `0` stock/warehouse/transaction modifications; `.env`, `storage/`, and `uploads/` preserved.

---

## 3. Live Production Verification Results (`2026-12-03 17:44 UTC`)

| Check | Status | Live Production Evidence |
|---|---|---|
| HTTPS & Mix Manifest | **PASS** | `https://pos.ddgbd.com` (`302` → `/login`, `HTTP/2 200`, `PHP/8.3.37`); `/mix-manifest.json` serves `/js/app.js?id=bde1cf49901cff4ee6a00da268368f5e` |
| Restaurant (`732`) POS (`in_stock_only=1`) | **PASS** | Returns **`27` SKUs** (`meta.total = 27`), `sum(in_stock) = 240` (all 27 positive-stock SKUs on Page 1 instead of 2) |
| Home (`731`) POS (`in_stock_only=1`) | **PASS** | Returns **`29` SKUs** (`meta.total = 29`), `sum(in_stock) = 1,328` |
| Zero-Stock Setting (`in_stock_only=0`) | **PASS** | Returns all **`80` SKUs** for `731` (`1,328` units) and `732` (`240` units), with `in_stock` strictly warehouse-scoped (`sum(in_stock) === sum(stock.quantity)`) |
| `HAF-0004`, `HAF-0005`, `HAF-0006` | **PASS** | Home (`731`): `144`, `25`, `0`; Restaurant (`732`): `0`, `0`, `0` |
| Search Filter (`filter[search]=হলুদের`, `731`) | **PASS** | Returns `4` matching SKUs: `HAF-0004`, `HAF-0005`, `HAF-0018`, `HAF-0019` |
| POS Warehouses (`pos_enabled=true`) | **PASS** | Returns only `731` (`Home`) and `732` (`Restaurant`); disabled `730` (`warehouse`) excluded |
| Tenant Isolation | **PASS** | Cross-tenant `warehouse_id` returns `0` products; cross-tenant `MainProductAPIController::show(1687)` throws `ModelNotFoundException` |
| Admin `MainProductAPIController::show(2120)` | **PASS** | Returns combined `in_stock` (`144`, `25`, `0`) + per-warehouse breakdown (`Home` / `Restaurant`) intact |
| Post-Deployment Logs (`laravel.log`) | **PASS** | Zero errors after `17:44 UTC` deployment |

---

## 4. Local Tests & Build

- **PHPUnit** (`HishnaWarehouseStockScopeTest.php` + `PosRedesignPhaseBBackendTest.php`): `OK (3 tests, 39 assertions)`
- **Jest** (`hishnaMultiWarehousePos.test.js` + `hishnaVariationWarehouseStockDisplay.test.js`): `Test Suites: 2 passed, 2 total | Tests: 11 passed, 11 total`
- **Mix Build** (`npm run production`): `webpack compiled with 4 warnings` (exit code `0`)

---

## 5. Remaining Manual QA

- Hard-refresh `https://pos.ddgbd.com/user/pos` in Chrome as `admin@hishna.com` (`Store 1063`):
  1. Confirm Restaurant (`732`, default) displays all `27` in-stock products immediately.
  2. Switch warehouse to Home (`731`) and confirm all `29` in-stock products display with Home stock quantities, and confirm disabled `warehouse (730)` is absent from the dropdown.
  3. Hard-refresh `https://pos.ddgbd.com/user/products` to confirm the Admin Product List, orange **Warehouse Stock View** dropdown, and **Breakdown** drawer remain intact.
