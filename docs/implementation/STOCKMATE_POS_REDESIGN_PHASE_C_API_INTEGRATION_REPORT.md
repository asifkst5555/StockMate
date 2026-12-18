# STOCKMATE POS REDESIGN — PHASE C API INTEGRATION REPORT

## 1. Endpoints Used

- **Load:** `GET /api/pos-settings` (`fetchPosSetting`)
- **Save:** `POST /api/pos-settings/update` (`editPosSetting`)

No parallel endpoints or extra settings tables were introduced.

---

## 2. Verified `GET /api/pos-settings` Response Contract

```json
{
  "data": {
    "type": "settings",
    "attributes": {
      "enable_pos_click_audio": "false",
      "click_audio": "http://localhost:8000/images/click_audio.mp3",
      "show_pos_stock_product": "false",
      "pos_grid_columns": "6",
      "pos_show_product_image": "true",
      "pos_show_product_name": "true",
      "pos_show_product_price": "true",
      "pos_show_stock_badge": "true",
      "pos_show_sku": "false",
      "pos_show_brand": "true",
      "pos_show_category_filter": "true",
      "pos_show_brand_filter": "true",
      "warehouses": [
        { "id": 1, "name": "Main Warehouse", "is_default": true, "pos_enabled": true },
        { "id": 2, "name": "Secondary Warehouse", "is_default": false, "pos_enabled": false }
      ]
    }
  }
}
```

---

## 3. `POST /api/pos-settings/update` Payload Contract

Submitted as `multipart/form-data` (`FormData`) to support optional `click_audio` MP3 file uploads alongside Phase B keys:

- `enable_pos_click_audio`: `"true"` | `"false"`
- `show_pos_stock_product`: `"true"` | `"false"`
- `click_audio`: optional `File` (when newly selected and audio enabled)
- `pos_grid_columns`: `"2"` | `"3"` | `"4"` | `"5"` | `"6"`
- `pos_show_product_image`: `"true"` | `"false"`
- `pos_show_product_name`: `"true"` | `"false"`
- `pos_show_product_price`: `"true"` | `"false"`
- `pos_show_stock_badge`: `"true"` | `"false"`
- `pos_show_sku`: `"true"` | `"false"`
- `pos_show_brand`: `"true"` | `"false"`
- `pos_show_category_filter`: `"true"` | `"false"`
- `pos_show_brand_filter`: `"true"` | `"false"`
- `pos_warehouses[i][id]`: warehouse numeric ID
- `pos_warehouses[i][pos_enabled]`: `"1"` | `"0"` (normalized to `'1'`/`'0'` so Laravel's `boolean` validation rule accepts `multipart/form-data` values cleanly)

---

## 4. State & Error Handling

- Draft state (`isDirty`) prevents background Redux updates from overwriting unsaved user edits.
- On `editPosSetting` failure (`422`, `401`, network error), the error toast and inline alert are shown, `isDirty` remains `true`, and the user's draft is preserved.
- On `editPosSetting` success, `fetchPosSetting(false)` refreshes Redux `posSettings` from the confirmed backend response.
