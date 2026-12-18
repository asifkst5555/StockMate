# STOCKMATE POS REDESIGN — PHASE B SETTINGS API REPORT

## 1. Reused Endpoints

Phase B reuses the existing `Settings → POS Settings` API without introducing a parallel configuration system:

- `GET /api/pos-settings` (`SettingAPIController::getPosSettings`)
- `POST /api/pos-settings/update` (`SettingAPIController::updatePosSettings`)
- `GET /api/settings` (`SettingAPIController::index`)

---

## 2. Configuration Keys & Defaults

| Key | Allowed Values | Default |
|---|---|---|
| `pos_grid_columns` | Integer `2`, `3`, `4`, `5`, `6` | `'6'` |
| `pos_show_product_image` | Boolean / `'true'` / `'false'` / `'1'` / `'0'` | `'true'` |
| `pos_show_product_name` | Boolean / `'true'` / `'false'` / `'1'` / `'0'` | `'true'` |
| `pos_show_product_price` | Boolean / `'true'` / `'false'` / `'1'` / `'0'` | `'true'` |
| `pos_show_stock_badge` | Boolean / `'true'` / `'false'` / `'1'` / `'0'` | `'true'` |
| `pos_show_sku` | Boolean / `'true'` / `'false'` / `'1'` / `'0'` | `'false'` |
| `pos_show_brand` | Boolean / `'true'` / `'false'` / `'1'` / `'0'` | `'true'` |
| `pos_show_category_filter` | Boolean / `'true'` / `'false'` / `'1'` / `'0'` | `'true'` |
| `pos_show_brand_filter` | Boolean / `'true'` / `'false'` / `'1'` / `'0'` | `'true'` |

---

## 3. Warehouse Availability Integration

- `GET /api/pos-settings` includes `attributes.warehouses` containing the active tenant's warehouses (`id`, `name`, `is_default`, `pos_enabled`).
- `POST /api/pos-settings/update` accepts optional `pos_warehouses`:
  ```json
  {
    "pos_warehouses": [
      { "id": 1, "pos_enabled": true },
      { "id": 2, "pos_enabled": false }
    ]
  }
  ```
- Each entry is validated with `TenantExists('warehouses')` and `boolean`, and persisted to `warehouses.pos_enabled` within the active tenant.
- `GET /api/settings` returns all `pos_grid_columns` and `pos_show_*` keys merged with `SettingAPIController::POS_SETTING_DEFAULTS`.

---

## 4. Warehouse Resource Filter

- `GET /api/warehouses?pos_enabled=1` filters to warehouses where `pos_enabled = true`, while preserving tenant scoping and `user_warehouses` restrictions.
