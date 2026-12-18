# StockMate POS — Phase A: Settings Gap Analysis (`Settings → POS Settings`)

**Existing Endpoint:** `GET /api/pos-settings`, `POST /api/pos-settings/update` (`SettingAPIController`, `SettingRepository`)  
**Existing Frontend:** `resources/pos/src/components/settings/PosSetting.js`  
**Existing Storage:** `settings` table (`tenant_id`, `key`, `value`) — automatically loaded into POS via `GET /api/settings` (`SettingAPIController::index`).

---

## 1. Existing vs Missing Settings

| Setting Key | Current Status | Proposed Storage & Default |
|---|---|---|
| `enable_pos_click_audio` | **Exists** (`'true'`/`'false'`) | Keep existing |
| `click_audio` | **Exists** (URL / MediaLibrary) | Keep existing |
| `show_pos_stock_product` | **Exists** (`'true'`/`'false'`) | Keep existing |
| `pos_grid_columns` | **Missing** (hardcoded CSS `16.66%`–`100%`) | `settings` key: `'2' \| '3' \| '4' \| '5' \| '6'` (default `'4'` or `'5'`) |
| `pos_show_product_image` | **Missing** (always shown) | `settings` key: `'true'`/`'false'` (default `'true'`) |
| `pos_show_product_name` | **Missing** (always shown) | `settings` key: `'true'`/`'false'` (default `'true'`) |
| `pos_show_product_price` | **Missing** (always shown) | `settings` key: `'true'`/`'false'` (default `'true'`) |
| `pos_show_stock_badge` | **Missing** (always shown) | `settings` key: `'true'`/`'false'` (default `'true'`) |
| `pos_show_sku` | **Missing** (always shown) | `settings` key: `'true'`/`'false'` (default `'true'`) |
| `pos_show_brand` | **Missing** (always shown) | `settings` key: `'true'`/`'false'` (default `'true'`) |
| `pos_show_category_filter` | **Missing** (always shown) | `settings` key: `'true'`/`'false'` (default `'true'`) |
| `pos_show_brand_filter` | **Missing** (always shown) | `settings` key: `'true'`/`'false'` (default `'true'`) |
| Per-Warehouse POS Availability (`pos_enabled`) | **Missing** (all tenant warehouses shown) | `warehouses.pos_enabled` boolean column (default `true` so existing stores break nothing!), managed from `Settings → POS Settings` via `pos_enabled_warehouses[]` or warehouse toggle endpoint. |

---

## 2. Reuse Strategy (No Duplicate Settings Page)
- Extend `SettingAPIController::getPosSettings()` and `SettingRepository::updatePosSettings()` to return/persist the new `pos_*` display keys in `settings` AND return/update the tenant's warehouses' `pos_enabled` flags in the same `Settings → POS Settings` UI.
- Because `PosMainPage.js` already calls `fetchSetting()` (`GET /api/settings`), all `pos_*` keys are immediately available in `settings.attributes` on POS boot with **zero extra HTTP requests**.
