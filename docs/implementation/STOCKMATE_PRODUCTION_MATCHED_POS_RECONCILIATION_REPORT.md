# STOCKMATE — PRODUCTION-MATCHED POS RELEASE RECONCILIATION REPORT

**Reconciliation Date:** 2026-12-03  
**Source Workspace:** `/Users/macminim4/Projects/Stock_Mate` (preserved untouched)  
**Isolated Staging Overlay:** `/Users/macminim4/Projects/Stock_Mate_prod_matched_release`  
**Target Production:** `https://pos.ddgbd.com` (`/home/u776743488/pos_ddgbd_app` & `/home/u776743488/domains/ddgbd.com/public_html/pos`)  
**Status:** **STOPPED — AWAITING FINAL DEPLOYMENT APPROVAL (ZERO PRODUCTION CHANGES EXECUTED)**

---

## 1. Production vs. Local Workspace Baseline Comparison

SHA256 & line-by-line `diff -u` comparison against `/home/u776743488/pos_ddgbd_app` proved that `/Users/macminim4/Projects/Stock_Mate` matches the live Nov 29 – Dec 2 production baseline:
- **Byte-for-byte identical on production & local:**
  - `app/Models/Product.php` (`4a6e4a1b...`) — includes `showroom_price`, `wholesale_price`, `canViewProductCost`, `Unit::findCachedArray`, `BaseUnit::findCachedArray`
  - `app/Models/SaleItem.php` (`821dfa10...`) — includes `price_type`, `product_cost`, `Unit::findCachedArray`
  - `routes/api.php` (`05df643d...`) — includes Subscription Portal, Dynamic Forms, Import Jobs, Custom Reports, POS Settings
- **Files differing ONLY on POS Redesign / `pos_enabled` hunks:**
  1. `app/Http/Controllers/API/SettingAPIController.php` — adds `POS_SETTING_DEFAULTS`, `resolveClickAudioUrl`, `pos_grid_columns` / `pos_show_*` / `warehouses` in `getPosSettings` & `updatePosSettings`
  2. `app/Http/Controllers/API/WarehouseAPIController.php` — preserves `SubscriptionQuotaService::assertCanCreate` in `store()`, adds `pos_enabled` filter in `index()` and `pos_enabled` save in `update()`
  3. `app/Repositories/SettingRepository.php` — preserves `ImageProcessingService::attachToMediaCollection` in `updateSettings()` & `updateDualScreenSettings()`, adds `pos_grid_columns` / `pos_show_*` / `pos_warehouses` persistence in `updatePosSettings()`
  4. `app/Repositories/SaleRepository.php` — preserves multi-price & tenant checks, adds `isPosSale` `pos_enabled` lock-for-update warehouse check
  5. `app/Models/Warehouse.php` — adds `'pos_enabled' => 'boolean'` cast and `prepareAttributes()` field
  6. `app/Rules/TenantPosEnabledWarehouse.php` — *new* validation rule (`MISSING_PROD`)
  7. `app/Http/Requests/CreateSaleRequest.php` — adds `TenantPosEnabledWarehouse` rule for POS sales
  8. `app/Http/Requests/CreateHoldRequest.php` — adds `TenantPosEnabledWarehouse` rule
  9. `app/Http/Requests/UpdateHoldRequest.php` — adds `TenantPosEnabledWarehouse` rule
  10. `app/Http/Requests/UpdateWarehouseRequest.php` — adds `'pos_enabled' => ['sometimes', 'boolean']`

---

## 2. Frontend Bundle Compatibility (`public/js/app.js`)

Token occurrence counts verified parity of all live production features plus the new POS Redesign & Orange Theme:

| Feature / Marker | Production `app.js` | Local `public/js/app.js` | Status |
| :--- | :---: | :---: | :--- |
| Subscription Portal (`account/subscription`) | `8` | `8` | Preserved |
| Dynamic Forms (`form-field-settings`) | `9` | `9` | Preserved |
| Import Wizard (`import-jobs`) | `10` | `10` | Preserved |
| Custom Report Builder (`custom-reports`) | `16` | `16` | Preserved |
| POS Redesign (`pos-redesigned`) | `0` | `117` | Added |
| Circular Red Remove (`pos-cart-item__remove-btn`) | `0` | `5` | Added |
| POS Settings Orange (`pos-settings-page`) | `0` | `20` | Added |
| Orange `Show` Label (`pos-display-toggle-card__state--show`) | `0` | `2` | Added |

---

## 3. Migration Safety Review

- **Already Ran on Production (Do NOT re-run):** `2026_12_02_195500_add_multi_price_fields_to_products_and_sale_items.php` (`[11] Ran`)
- **Only Pending Migration:** `database/migrations/2026_12_03_131000_add_pos_enabled_to_warehouses_table.php`
  - `up()`: Guards with `if (! Schema::hasColumn('warehouses', 'pos_enabled'))`, adds `boolean('pos_enabled')->default(true)->after('is_default')`. All existing warehouses default to `true` (`1`), preserving existing POS workflows without altering data.
  - `down()`: Guards with `if (Schema::hasColumn('warehouses', 'pos_enabled'))`, drops `pos_enabled`. Fully reversible.

---

## 4. Tests & Build Results (`/Users/macminim4/Projects/Stock_Mate`)
- **POS Jest Suites:** `7 passed, 7 total` (`34 passed, 34 total` tests)
- **POS Backend PHPUnit (`PosRedesignPhaseBBackendTest`):** `4 passed` (`0.23s`)
- **Production Mix Build (`npm run production`):** Previously verified exited with code `0` (`webpack compiled with 4 warnings` — pre-existing `autoprefixer` `color-adjust` warnings)
- **Test Environment Limitation:** MySQL-dependent Feature tests (`BarcodeWorkflowTest`, `PhaseC1Batch4CheckoutTest`, `ProductViewAndQuickPriceTest`) fail locally under `phpunit.xml`'s `sqlite :memory:` default (`no such table: tenants`) and require a MySQL test database.

---

## 5. Proposed Deployment File List (`../Stock_Mate_prod_matched_release`)
- **To `/home/u776743488/pos_ddgbd_app` (`app_overlay` — 11 files):**
  - `app/Http/Controllers/API/SettingAPIController.php`
  - `app/Http/Controllers/API/WarehouseAPIController.php`
  - `app/Repositories/SettingRepository.php`
  - `app/Repositories/SaleRepository.php`
  - `app/Models/Warehouse.php`
  - `app/Rules/TenantPosEnabledWarehouse.php`
  - `app/Http/Requests/CreateSaleRequest.php`
  - `app/Http/Requests/CreateHoldRequest.php`
  - `app/Http/Requests/UpdateHoldRequest.php`
  - `app/Http/Requests/UpdateWarehouseRequest.php`
  - `database/migrations/2026_12_03_131000_add_pos_enabled_to_warehouses_table.php`
- **To `/home/u776743488/domains/ddgbd.com/public_html/pos` (`public_overlay` — 2 files):**
  - `js/app.js`
  - `mix-manifest.json`
  *(And also update `/home/u776743488/pos_ddgbd_app/public/js/app.js` and `mix-manifest.json` to keep both in sync.)*

---

## 6. Remaining Risks
1. `2026_12_03_131000_add_pos_enabled_to_warehouses_table.php` must run before serving the updated `SettingAPIController.php` and `app.js`.
2. Automated Chrome DevTools QA on this host is blocked by macOS `EPERM` on `DevToolsActivePort`; live browser verification on `https://pos.ddgbd.com` will need manual browser inspection or host permission grant.
