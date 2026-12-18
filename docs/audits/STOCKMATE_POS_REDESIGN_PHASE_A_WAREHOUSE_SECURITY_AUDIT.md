# StockMate POS — Phase A: Warehouse Architecture & Security Audit

---

## 1. Verified Existing Behavior
- **Table & Model (`warehouses`, `App\Models\Warehouse`):** Scoped by `BelongsToTenant` + `Multitenantable`. Columns: `id, tenant_id, name, phone, country, city, email, zip_code, is_default, created_at, updated_at`.
- **No Per-User Warehouse Pivot:** `App\Models\User` has no `user_warehouses` table; authorization is enforced via tenant isolation (`tenant_id`) and Spatie permissions (`manage_pos_screen`, `manage_sale`, `manage_warehouses`).
- **POS Dropdown (`WarehouseDropDown.js`):** Fetches `GET /api/warehouses` (`WarehouseAPIController::index`) and displays all tenant warehouses; `PosMainPage.js` initializes `selectedOption` from `settings.attributes.default_warehouse`.
- **Sale & Hold Validation:** `CreateSaleRequest` and `CreateHoldRequest` validate `warehouse_id` only with `TenantExists('warehouses')` (`app/Http/Requests/CreateSaleRequest.php:28`, `CreateHoldRequest.php:25`). `SaleRepository::storeSale()` deducts stock via `StockMovementService` under row locks.

---

## 2. Proposed POS Warehouse Availability Design (`warehouses.pos_enabled`)
1. **Schema Addition (1 backward-compatible column):**
   - Migration: add `pos_enabled` (`boolean`, `default(true)`) to `warehouses` so **all existing warehouses remain POS-enabled by default** (zero breakage for existing stores).
   - Expose `pos_enabled` in `Warehouse::$fillable` and `Warehouse::prepareAttributes()`.
2. **POS Dropdown Filtering:**
   - Support `GET /api/warehouses?pos_enabled=1` (or filter in `WarehouseDropDown.js` + `GET /api/warehouses?pos_enabled=1` for POS) so disabled warehouses never appear in the POS warehouse dropdown, while Purchases, Transfers, Stock Adjustments, Warehouses CRUD, and Reports continue seeing **all** tenant warehouses!
   - Guard against disabling the **last** POS-enabled warehouse if desired (or show clear warning in POS if 0 warehouses are enabled).
3. **Fallback When Selected / Default Warehouse Is Disabled:**
   - In `PosMainPage.js`, if `settings.attributes.default_warehouse` (or a loaded Held Sale's `warehouse_id`) is not in the active `pos_enabled` warehouse list, automatically fall back to the first `pos_enabled` warehouse and notify the cashier with a toast — never silently submit a disabled warehouse!
4. **Backend Enforcement (Critical Security Requirement):**
   - Add a `TenantPosEnabledWarehouse` validation rule (or check inside `CreateSaleRequest` / `CreateHoldRequest` / `SaleRepository::storeSale` when `is_pos` or POS route is used, and/or on `pos-cash-payment` / `holds` routes) verifying `warehouses.id = $warehouseId` AND `warehouses.tenant_id = $tenantId` AND `warehouses.pos_enabled = true`.
   - **Important Distinction:** Do NOT block normal Admin/Backoffice `Sale` reads (`SaleAPIController@index/@show`), `Purchase`, `Transfer`, or `Reports` when a warehouse has `pos_enabled = false`. Existing sales history remains 100% readable!
5. **Race Conditions & Checkout Safety:**
   - Inside `SaleRepository::storeSale()` DB transaction, re-check `Warehouse::whereKey($warehouseId)->where('pos_enabled', true)->lockForUpdate()->exists()` (or shared lock) alongside `StockMovementService::lockStockRows()` so an admin disabling a warehouse concurrently with an in-flight POS checkout fails cleanly with a 422 message rather than creating a sale on a disabled warehouse.
