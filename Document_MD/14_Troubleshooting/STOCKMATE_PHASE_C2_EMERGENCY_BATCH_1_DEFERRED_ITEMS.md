# STOCKMATE — PHASE C2 EMERGENCY + BATCH 1 DEFERRED ITEMS

**Project:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Date:** `2026-11-24`  
**Companion Report:** [STOCKMATE_PHASE_C2_EMERGENCY_BATCH_1_IMPLEMENTATION_REPORT.md](file:///Users/macminim4/Projects/digital-inventory-with-pos/STOCKMATE_PHASE_C2_EMERGENCY_BATCH_1_IMPLEMENTATION_REPORT.md)

---

## 1. Items Requiring Explicit Migration Approval (Not Executed in Batch 1)

1. **Database-Level `CHECK (quantity >= 0)` on `manage_stocks`** (`C2-03`): Application-level enforcement is now active across all `StockMovementService` paths; adding a MySQL `CHECK` constraint requires a migration.
2. **Binary `double` -> `DECIMAL(15, 4)` Migration on `manage_stocks` & `stock_movements`** (`C2-32`): Eliminates IEEE 754 fractional precision drift at the storage layer.
3. **Foreign-Key `ON DELETE RESTRICT` Hardening** (`C2-07`, `C2-16`):
   - `purchases.supplier_id` & `purchases_return.supplier_id` (currently `ON DELETE CASCADE`; application-level guard is now fixed in `SupplierAPIController::destroy()`).
   - `stock_movements.product_id` & `stock_movements.warehouse_id` (currently `ON DELETE CASCADE`).
4. **Unit Conversion Engine Schema** (`C2-09` future architecture): Adding `operator` (`*`/`/`) and `conversion_factor` (`DECIMAL(15,6) > 0`) columns to `units`, plus UI and cost/price conversion math. Currently safely blocked by E8 1:1 parity enforcement.
5. **Soft-Deletes / Void Status & Reversal Idempotency Column** (`C2-02`, Sec 4.3): Adding `deleted_at` or `status = VOIDED` to transactional tables so historical `stock_movements` references never point to hard-deleted IDs.

---

## 2. Business Decisions Required Before Future Batches

1. **Partial Purchase Receiving (`C2-33`):** Decide whether StockMate should support item-level partial receiving (`purchase_items.received_quantity`) or keep order-level `PENDING` / `ORDERED` / `RECEIVED` semantics.
2. **Transfer & Return Status Semantics (`C2-14`):** Decide whether `PENDING` / `SENT` transfers and `PENDING` returns should defer stock movement until `COMPLETED` / `RECEIVED` (requires coordinated frontend & backend update in Batch 4/5) or restrict UI status options.
3. **Unit Conversion Support (`C2-09`):** Decide whether to build full multi-unit conversion (e.g., Buy in Box = 12 pcs, Sell in Piece) or keep 1:1 unit parity permanently.
4. **Supplier Payables Ledger (`C2-38`):** Decide whether to add a `purchase_payments` child table and `suppliers.opening_balance`.

---

## 3. Historical Data Reconciliation Requirements (Not Run — Read-Only Preservation)

1. **Residual QA `stock_movements.id = 3234`** (from prior Phase C1 live QA sale `id=546`): Intentionally left untouched per prior strict instructions; can be cleaned up on explicit approval.
2. **Pre-Existing Products with `purchase_unit != sale_unit`:** Before production rollout of E8, run a read-only audit query on production to identify any existing products configured with mismatched `purchase_unit` and `sale_unit`.
3. **Historical Ledger Drift:** Historical `stock_movements` rows created before Batch 1 were not rewritten or backfilled.

---

## 4. Intentionally Deferred C2 Batch 2–5 Work

- **Deferred to C2 Batch 2 (Purchasing & Suppliers):**
  - `C2-16`: Product/MainProduct/Warehouse delete guards for `AdjustmentItem`, `TransferItem`, `SaleReturnItem`, `PurchaseReturnItem`, `ManageStock`, `StockMovement`.
  - `C2-17`: `ProductRepository::storeProduct()` & `ProductImport::collection()` `purchase_status` gating and `'purchase'` movement reference attribution.
  - `C2-18` (`import-suppliers`): Move `POST /api/import-suppliers` inside `permission:manage_suppliers`.
  - `C2-28`: `SupplierImport` single-batch transaction, email regex, international phone support, CSV formula sanitization.
  - `C2-33`: `Purchase::$rules['status']` (`in:1,2,3`), `purchase_items` (`required|array|min:1`), `product_cost` (`min:0`).
  - `C2-35`: Restrict/scope `SettingAPIController::clearCache()` so tenant users cannot flush global cache.
- **Deferred to C2 Batch 3 (Returns Polish):**
  - `C2-27`: Fix `SaleReturnAPIController::markAsPaid()` updating `payment_status` instead of `status`.
  - `C2-34`: Move Mail/SMS dispatch in `SaleReturnRepository::storeSaleReturn()` outside the DB transaction (post-commit).
  - `C2-15` FormRequest layer: Add `TenantExists` for `purchase_id` / `sale_id` directly in return FormRequests (already enforced in repositories in E6).
- **Deferred to C2 Batch 4 (Transfers, Adjustments & Tenancy Polish):**
  - `C2-14`: Status-driven stock state machine for Transfers (`PENDING` / `SENT` / `COMPLETED`) and Returns.
  - `C2-29`: Aggregate duplicate `product_id` rows in `SaleRepository` before checking `quantity_limit`.
  - `C2-36` (backend): Replace unscoped `exists:` in item model `$rules` and require non-null `*.product_id` in `TenantExists::scopeRules()`.
- **Deferred to C2 Batch 5 (Units, RBAC Routes & Frontend Consistency):**
  - `C2-18` (`base-units`): Apply `permission:manage_units` + `plan_feature:inventory_management` to `base-units` mutations.
  - `C2-19` / `C2-20` / `C2-30` / `C2-39`: `Product` unit `TenantExists` rules, `UnitRepository::unitCantDelete()` copy-paste fix, `Product::prepareProducts()` `[1]` -> `['name']`, tenant-scoped `unique:products`, `SaleItem` unit relation.
  - `C2-21`–`C2-25`, `C2-31`, `C2-36` (frontend), `C2-41`: Frontend tax/discount/stock-sum calculation fixes, immutable quantity controls, `PurchaseForm`/`TransferForm` `errorss['date']` crash fix, modal premature close & `isSaving` fixes, stuck `isLoading` `.catch()` fixes, `PurchaseReturnForm` `warehouseName` prop, `TransferForm` controlled fields, `unitsAction` `warehouseActionType` fix.
  - `C2-40`: Review 6 unguarded read-only dropdown `GET` routes.
