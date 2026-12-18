# STOCKMATE POS REDESIGN — PHASE B WAREHOUSE SECURITY REPORT

## 1. Security Controls Implemented

### A. Mass-Assignment Protection
- `pos_enabled` is intentionally omitted from `App\Models\Warehouse::$fillable`.
- Attempting `Warehouse::create([..., 'pos_enabled' => false])` does **not** bypass default `pos_enabled = true`.
- `pos_enabled` is only mutated explicitly in:
  - `WarehouseAPIController::update()` (guarded by `edit_warehouses|manage_warehouses` + `UpdateWarehouseRequest` + tenant scope).
  - `SettingRepository::updatePosSettings()` (guarded by `manage_setting` + `TenantExists('warehouses')` validation + explicit `tenant_id` scoping).

### B. Tenant Isolation
- `App\Rules\TenantPosEnabledWarehouse` enforces `warehouses.tenant_id === Auth::user()->tenant_id` for all non-Super-Admin users (matching `App\Rules\TenantExists`).
- `SettingAPIController::updatePosSettings()` validates `pos_warehouses.*.id` with `TenantExists('warehouses')`, returning HTTP `422` if a tenant submits another tenant's warehouse ID.
- `SettingRepository::updatePosSettings()` additionally scopes the `Warehouse::where('id', $whId)` update by `tenant_id` when active.
- `WarehouseAPIController::update()` preserves `BelongsToTenant` global scope, preventing cross-tenant warehouse toggling (returning `403`/`404`).

### C. User Warehouse Authorization Preservation
- `WarehouseAPIController::index()` preserves existing `user_warehouses` filtering for non-admin users while applying `?pos_enabled=1` when requested.
- Only warehouses that are both **user-authorized** AND **POS-enabled** are returned for `?pos_enabled=1`.

### D. Request & Transactional Sale/Hold Enforcement
- **POS Holds:** `CreateHoldRequest` and `UpdateHoldRequest` unconditionally enforce `TenantPosEnabledWarehouse` on `warehouse_id`.
- **POS Sales:** `CreateSaleRequest` enforces `TenantPosEnabledWarehouse` on `warehouse_id` when POS checkout context (`is_pos`, `hold_ref_no`, `payment_details`) is present.
- **Race-Condition / Direct-Call Defense:** `SaleRepository::storeSale()` locks the target `Warehouse` row via `lockForUpdate()` inside `DB::transaction` before creating the `Sale` or deducting `ManageStock` / recording `StockMovement`, throwing `UnprocessableEntityHttpException` (`422`) if `pos_enabled` is `false`.
- **Non-Breaking Preservation:** Historical sales reads (`GET /api/sales`, `GET /api/sales/{id}`), non-POS sales, purchases, and transfers remain unaffected when a warehouse has `pos_enabled = false`.
