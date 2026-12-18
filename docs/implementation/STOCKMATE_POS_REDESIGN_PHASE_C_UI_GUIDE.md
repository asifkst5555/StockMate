# STOCKMATE POS REDESIGN — PHASE C UI GUIDE

## Navigation
`Settings → POS Settings` (existing route, sidebar item, `<MasterLayout>`, `<TabTitle>`, and `<HeaderTitle>` preserved).

## Page Structure (3 Sections)

### 1. Section A — POS Warehouse Availability
- **Title:** `POS Warehouse Availability`
- **Description:** `Choose which warehouses can be used for POS sales.`
- **Controls:** Each tenant warehouse card displays:
  - Warehouse name
  - `Default` badge (if `is_default === true`)
  - `Enabled` / `Disabled` status badge
  - Switch toggle (`Enable <Warehouse Name> for POS`)
- **Warnings:**
  - If a default warehouse is toggled OFF: displays a yellow warning explaining that the default warehouse is disabled for POS and POS will not fall back to an unauthorized warehouse.
  - If all warehouses are toggled OFF: displays a red warning explaining that POS sales and holds cannot proceed until at least one authorized warehouse is enabled.

### 2. Section B — Product Grid Layout
- **Title:** `Product Grid Layout`
- **Description:** `Choose how many products appear in each row of the POS product grid.`
- **Control:** `Products Grid Columns` segmented radio group (`2 Columns`, `3 Columns`, `4 Columns`, `5 Columns`, `6 Columns`) with `Selected: X Columns` badge. Default: `6`.

### 3. Section C — POS Display Options
- **Title:** `POS Display Options`
- **Description:** `Choose which product information and filters are visible on the POS screen.`
- **Product Information Toggles:**
  - `Product Image` (`pos_show_product_image`, default ON)
  - `Product Name` (`pos_show_product_name`, default ON)
  - `Product Price` (`pos_show_product_price`, default ON)
  - `Stock Badge` (`pos_show_stock_badge`, default ON)
  - `SKU / Barcode` (`pos_show_sku`, default OFF)
  - `Brand Name` (`pos_show_brand`, default ON)
- **Product Filters Toggles:**
  - `Category Filter` (`pos_show_category_filter`, default ON)
  - `Brand Filter` (`pos_show_brand_filter`, default ON)
- **Existing POS Audio & Out-of-Stock Fields:** Preserved in Section C (`Enable POS Click Audio`, `POS Click Sound`, `Show Out of Stock Product in POS`).

## Actions
- **Save Settings:** Primary button, disabled until changes are made and disabled during save (`Saving...`).
- **Reset to Defaults:** Secondary button opening a confirmation dialog before restoring grid (`6`) and display defaults (`pos_show_sku: OFF`, others `ON`) without modifying warehouse availability.
