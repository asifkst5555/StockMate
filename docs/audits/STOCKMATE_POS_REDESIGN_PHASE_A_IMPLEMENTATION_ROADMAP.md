# StockMate POS — Phase A: Implementation Roadmap

**Current Status:** Phase A (Read-Only Audit) Complete — **Stopped for Explicit User Approval Before Phase B**

---

## Recommended Implementation Phases

### Phase B — Backend Warehouse POS Flag & POS Settings API
1. **Migration:** Add `pos_enabled` (`boolean`, default `true`) to `warehouses`.
2. **Model & Controller:** Update `Warehouse.php` (`$fillable`, `prepareAttributes()`), `WarehouseAPIController::index()` (support `?pos_enabled=1` filter), and `SettingAPIController` / `SettingRepository` (`getPosSettings` & `updatePosSettings` for `pos_grid_columns`, `pos_show_*` toggles, and `warehouses` `pos_enabled` updates).
3. **Backend Checkout Enforcement:** Enforce `pos_enabled = true` on POS sale (`CreateSaleRequest` / `SaleRepository`) and Hold (`CreateHoldRequest`) while keeping historical reads, purchases, transfers, and reports unaffected.
4. **Tests:** PHPUnit feature tests for POS settings persistence, `?pos_enabled=1` filtering, and 422 rejection when attempting a POS sale/hold against a disabled warehouse.

### Phase C — Frontend `Settings → POS Settings` Upgrade
1. Upgrade `resources/pos/src/components/settings/PosSetting.js` with:
   - **Product Grid Columns** selector (`2`, `3`, `4`, `5`, `6`).
   - **Product Display Visibility** switches (`Image`, `Name`, `Price`, `Stock Badge`, `SKU/Barcode`, `Brand`, `Category Filter`, `Brand Filter`).
   - **Warehouse POS Availability** switches (list tenant warehouses, toggle `pos_enabled` per warehouse).
2. Add Jest tests verifying settings load & `FormData` save payload.

### Phase D — Frontend 3-Column Responsive POS Screen Redesign
1. Refactor `PosMainPage.js` layout into Top Bar + Left Category Sidebar (`Category.js`) + Center (`Brand.js` + `Product.js` CSS Grid `repeat(N, minmax(0, 1fr))` respecting `pos_show_*` flags) + Right Cart/Checkout (`ProductCartList.js`, `CartItemMainCalculation.js`, `PaymentButton.js`) + Mobile Cart Drawer/Tab.
2. Update `WarehouseDropDown.js` to fetch/filter `pos_enabled` warehouses and handle disabled-default fallback.
3. Preserve all 4-price logic (`PosMultiPriceHelpers.js`), barcode scanning, hold/recent sales, split payments, and receipt printing.
4. Add Jest tests for 3-column layout, dynamic `2–6` grid columns, Show/Hide toggles, warehouse filtering, and mobile viewports.

### Phase E — Production Build, Full QA & Safe Hostinger Deployment
1. Run full PHPUnit + Jest suites + `npm run production`.
2. Backup Hostinger DB/code/assets, run the additive `pos_enabled` migration (`default true`), deploy, and run live smoke tests.

---

## Estimated Files & Database Changes
- **Database:** `1` additive migration (`warehouses.pos_enabled boolean default true`).
- **Backend (`~7` files):** `Warehouse.php`, `WarehouseAPIController.php`, `SettingAPIController.php`, `SettingRepository.php`, `CreateSaleRequest.php` / `CreateHoldRequest.php` (or `SaleRepository.php`), plus new `TenantPosEnabledWarehouse` rule & feature tests.
- **Frontend (`~7` files):** `PosSetting.js`, `PosMainPage.js`, `Category.js`, `Product.js`, `WarehouseDropDown.js`, `PosLayout.css` (imported directly in `PosMainPage.js`), plus Jest tests.
