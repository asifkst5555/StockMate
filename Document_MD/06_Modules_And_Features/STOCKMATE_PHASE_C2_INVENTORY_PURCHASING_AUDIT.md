# STOCKMATE — PHASE C2 INVENTORY & PURCHASING INTEGRITY AUDIT REPORT

**Project:** StockMate — Laravel 10 + React 17 Multi-Tenant SaaS POS (`/Users/macminim4/Projects/digital-inventory-with-pos`)  
**Audit Date:** `2026-11-24`  
**Audit Mode:** **STRICTLY READ-ONLY** (Zero source, frontend, test, migration, `.env`, configuration, payment, or database modifications)  
**Baseline Preserved:** Phases A1, A2, A3.1–A3.8 (frozen), Phase B, P0, and C1.1–C1.8 (accepted & live-QA verified `8/8 PASS`)

---

## 1. Executive Summary

This read-only forensic audit examined StockMate's entire inventory and purchasing lifecycle (**C2.1–C2.9** + tenant isolation & RBAC) across backend models, repositories, controllers, FormRequests, helpers, imports, migrations, API routes, and React/Redux frontend workflows.

**Overall Finding:** While Phase C1 hardened checkout idempotency, pricing, reporting isolation, and `PlanFeature` gates, the underlying **inventory, purchasing, return, adjustment, transfer, supplier, and unit subsystems contain severe data-integrity defects**:

- **Phantom Stock & Silent Clamping (`C2-01`):** `manageStock()` (`app/helpers.php:178-180`) silently clamps negative stock to `0` while logging the unclamped `quantity_change` to `stock_movements`. Deleting or reducing a Transfer after destination stock has been sold recreates inventory out of thin air and permanently breaks ledger reconciliation.
- **Unlogged & Unprotected Mutations (`C2-02`, `C2-03`, `C2-10`):** 15+ stock mutation paths bypass `stock_movements` entirely, lack `lockForUpdate()`, or allow direct writes of negative quantities into `manage_stocks.quantity` (Purchase updates, Adjustment updates/deletions).
- **Broken Purchase Lifecycle (`C2-04`):** `PurchaseRepository::updatePurchase()` never evaluates status transitions (`PENDING`/`ORDERED` <-> `RECEIVED`), and `PurchaseAPIController::destroy()` deducts stock even when deleting a `PENDING`/`ORDERED` purchase that was never received.
- **Unlimited Over-Returns & Negative-Quantity Inversion (`C2-05`, `C2-06`):** Cumulative returned-quantity checks are commented out in `SaleReturnRepository` and completely absent in `PurchaseReturnRepository`; neither enforces `quantity > 0`, allowing negative quantities to invert stock arithmetic.
- **Catastrophic Supplier Delete Bug (`C2-07`):** `SupplierAPIController::destroy()` omits `return` before `$this->sendError(...)` (`L80`), so deleting an in-use supplier **always executes** and triggers DB `ON DELETE CASCADE`, permanently wiping all historical purchases and purchase returns without reversing stock.
- **Cross-Tenant Transfer Product & Unit Gaps (`C2-08`, `C2-19`):** `CreateTransferRequest`/`UpdateTransferRequest` do not validate `transfer_items.*.product_id` (falling back to unscoped `exists:products,id`), and unit fields (`base_unit`, `product_unit`, `sale_unit`, `purchase_unit`) lack `TenantExists` checks.
- **No Unit Conversion Engine (`C2-09`):** `units` has no `operator` or `conversion_factor` column; all inventory mutations treat `purchase_unit`, `sale_unit`, and `product_unit` as 1:1 base units.

### Audit Metrics & Summary Table

| Severity | Confirmed Bugs | Confirmed Risks | Potential Issues | Not Verified |
|---|---:|---:|---:|---:|
| **Critical** | 9 | 0 | 0 | 0 |
| **High** | 13 | 3 | 0 | 0 |
| **Medium** | 6 | 5 | 1 | 0 |
| **Low** | 0 | 1 | 3 | 0 |
| **Total** | **28** | **9** | **4** | **0** |

- **Total unique files inspected:** `156` (`92` backend models/controllers/repositories/requests/services/helpers/imports/migrations/routes + `64` frontend components/actions/shared utilities)
- **Total C2 routes inspected:** `42` route declarations (`125` expanded HTTP endpoints in `routes/api.php`)
- **Total existing test files inspected:** `22` (`21` in `tests/Feature/`, `1` in `tests/Unit/`)
- **Tests executed during this audit:** `0` destructive/mutating tests run; read-only DB schema & sanity queries executed against local `digital_inventory_pos` (`79` tables verified; `NEGATIVE_STOCK_ROWS = 0`)
- **Original database records changed:** **NO (`0` mutations)**
- **Source / configuration / test / migration files changed:** **NO (`0` changes)**
- **Production access occurred:** **NO**

---

## 2. Audit Scope and Restrictions

- **Scope:** C2.1 (Stock Movement Architecture), C2.2 (Negative Stock & Concurrency), C2.3 (Purchase Orders & Receiving), C2.4 (Purchase & Sales Returns), C2.5 (Stock Adjustments), C2.6 (Warehouse Transfers), C2.7 (Suppliers & Purchasing Data), C2.8 (Units & Conversions), C2.9 (Frontend/Backend Consistency), and Section 4 (Tenant Isolation, Permissions & `PlanFeature`).
- **Restrictions Honored:** Strictly read-only. Frozen phases A1, A2, A3.1–A3.8, Phase B, P0, and C1.1–C1.8 untouched. No migrations, seeders, backfills, cache clears, Git commits, pushes, or production access.

---

## 3. Architecture Overview

StockMate manages multi-tenant inventory using two core tables:
- **`manage_stocks`** (`id`, `tenant_id`, `warehouse_id`, `product_id`, `quantity: double!`, `alert: tinyint(1)!`): Current per-warehouse on-hand quantity. No DB-level `CHECK (quantity >= 0)` constraint. Uses `double` (binary float).
- **`stock_movements`** (`id`, `tenant_id`, `warehouse_id`, `product_id`, `type: varchar(50)!`, `quantity_change: double!`, `quantity_before: double!`, `quantity_after: double!`, `unit_cost: double`, `reference_type: varchar(100)`, `reference_id: bigint unsigned`, `note: text`, `user_id: bigint unsigned`): Append-only audit ledger added in `2026_11_23_000001_add_tenant_isolation_and_stock_movements.php`. Foreign keys on `warehouse_id` and `product_id` use `ON DELETE CASCADE`.
- **Transaction Tables:** `sales`/`sale_items`, `purchases`/`purchase_items`, `sales_return`/`sale_return_items`, `purchases_return`/`purchases_return_items`, `adjustments`/`adjustment_items`, `transfers`/`transfer_items`, `suppliers`, `units`, `base_units`. None of these models use `SoftDeletes`.
- **Mutation Architecture:** There is **no centralized Stock Service**. Instead, mutations are scattered across **30 distinct call sites** across `app/helpers.php::manageStock()`, 7 repositories, 6 API controllers, and 1 importer (`ProductImport`). No Eloquent observers, listeners, or queued jobs mutate stock.

---

## 4. Stock Movement Lifecycle

Complete trace of all **30** `manage_stocks.quantity` mutation sites:

| Workflow | Create | Update (Add / Edit / Remove Item) | Delete (`destroy`) |
|---|---|---|---|
| **Sales** | `lockForUpdate()` + `recordStockMovement('sale')` ✅ *(logs `product_price` as `unit_cost`)* | **No `lockForUpdate()`, no `StockMovement`**, null-stock bypass ❌ | `manageStock()` -> logged as `'manual'`, `reference=null` ⚠️ |
| **Purchases** | `manageStock('purchase')` only if `RECEIVED` ✅ | **Ignores status**, no `lockForUpdate()`, no `StockMovement` on edit/remove, negative stock allowed ❌ | **Deducts stock even if `PENDING`/`ORDERED`**, no `lockForUpdate()`, no `StockMovement` ❌ |
| **Sale Returns** | `lockForUpdate()` + `recordStockMovement('sale_return')` ✅ *(ignores status; Mail/SMS inside tx)* | **No `lockForUpdate()`, no `StockMovement`**, silent clamp to `0` ❌ | **No `lockForUpdate()`, no `StockMovement`**, silently skips deduction if stock < qty ❌ |
| **Purchase Returns** | **No `lockForUpdate()`, no `StockMovement`**, no qty > 0 or cumulative check ❌ | **No `lockForUpdate()`, no `StockMovement`**, null dereference / `0` stock bug ❌ | `manageStock()` -> logged as `'manual'`, `reference=null`, unconditionally resets `purchase.is_return=0` ⚠️ |
| **Adjustments** | `lockForUpdate()` + `recordStockMovement('adjustment_add'/'adjustment_sub')` ✅ *(no qty > 0 check)* | **No `lockForUpdate()`, no `StockMovement`**, negative stock allowed, warehouse switch corrupts stock ❌ | **No `lockForUpdate()`, no `StockMovement`**, negative stock allowed, broken `catch (Exception)` ❌ |
| **Transfers** | `lockForUpdate()` + `recordStockMovement('transfer_out'/'transfer_in')` ✅ *(ignores status)* | **Asymmetric**: `from_warehouse` direct update (no lock/log), `to_warehouse` via `manageStock('manual')`; silent clamp creates phantom stock ❌ | `manageStock('manual')` on both warehouses; **silent clamp on destination creates phantom stock**; broken `catch (Exception)` ❌ |
| **Product Create / Import** | `manageStock('manual')` **ignores `purchase_status`** ❌ | N/A | Hard-delete cascades & wipes `stock_movements` ❌ |

---

## 5. Stock Integrity Findings (C2.1)

- **`C2-02` (Critical):** 15+ stock mutation paths bypass `stock_movements` entirely (including `PurchaseReturnRepository::storePurchaseReturn`, all Sale/Purchase/Return/Adjustment updates, and Purchase/SaleReturn/Adjustment deletions). Reversals on delete are either unlogged or misclassified as unlinked `'manual'` movements, while hard-deleting parent transactions leaves dangling `(reference_type, reference_id)` pointers.
- **`C2-01` (Critical):** `manageStock()` (`app/helpers.php:178-196`) clamps negative stock to `0` but records the unclamped negative `quantity_change` in `stock_movements`, permanently violating `quantity_before + quantity_change == quantity_after`.
- **`C2-16` (High):** `stock_movements` has `ON DELETE CASCADE` on `product_id` and `warehouse_id`; `ProductAPIController::destroy()`, `MainProductAPIController::destroy()`, and `WarehouseRepository::warehouseCanDelete()` fail to check `AdjustmentItem`, `TransferItem`, `SaleReturnItem`, `PurchaseReturnItem`, `ManageStock`, and `StockMovement`, allowing permanent audit-trail erasure.
- **`C2-17` (High):** `ProductRepository::storeProduct()` (L171) and `ProductImport::collection()` (L182) credit stock even when `purchase_status` is `PENDING`/`ORDERED` and log `type='manual'` with null reference.
- **`C2-26` (Medium):** `SaleRepository::storeSale()` (L143), `SaleReturnRepository` (L140, L157), and `TransferRepository` (L134, L145) store retail `product_price` in `stock_movements.unit_cost` instead of `product_cost`.
- **`C2-37` (Medium — Potential Issue):** `recordStockMovement()` (`app/helpers.php:133-150`) sets `tenant_id` solely from `Auth::user()?->tenant_id` (storing `NULL` in CLI/job/Super Admin contexts) and executes `Schema::hasTable('stock_movements')` on every insert.

---

## 6. Negative Stock and Concurrency Findings (C2.2)

- **`C2-01` (Critical):** Silent negative-stock clamping in `manageStock()` (`app/helpers.php:178-180,198`) and `SaleReturnRepository::updateItem()` (L560-567) erases stock deficits and creates phantom inventory on Transfer delete/edit and Sale Return edits.
- **`C2-03` (Critical):** Direct negative stock writes with zero `>= 0` guard in `PurchaseRepository::updateItem()` (L364-371), `AdjustmentRepository::updateAdjustmentItems()` (L225-235, L255-271), and `AdjustmentAPIController::destroy()` (L87-100). `manage_stocks.quantity` also lacks a DB `CHECK (quantity >= 0)` constraint.
- **`C2-06` (Critical):** Missing `quantity > 0` validation on Sale Update, Sale Returns, Purchase Returns, Adjustments, and Transfer Updates lets negative quantities invert stock arithmetic and bypass negative-stock guards.
- **`C2-10` (High — Risk):** `lockForUpdate()` is missing across 15+ stock mutation paths (only `storeSale`, `storeSaleReturn`, `storeAdjustmentItems`, `storeTransferItems`, and `manageStock` lock rows). Multi-item operations also lock rows in arbitrary request order rather than canonical `(warehouse_id, product_id)` order, risking deadlocks.
- **`C2-11` (High):** `AdjustmentAPIController::destroy()` and `TransferAPIController::destroy()` omit `use Exception;`, so `catch (Exception $e)` resolves to `App\Http\Controllers\API\Exception` and **never rolls back failed transactions**.
- **`C2-12` (High):** Missing null checks and silent no-op branches on `$product`/`$existProductStock` in `SaleRepository::updateSale()`/`updateItem()`, `PurchaseRepository::updatePurchase()`, `PurchaseReturnRepository::updatePurchaseReturn()`/`updateItem()`, `SaleReturnAPIController::destroy()`, and `AdjustmentRepository::updateAdjustmentItems()`.
- **`C2-29` (Medium):** Duplicate `product_id` lines in the same sale bypass per-item `quantity_limit` checks (`SaleRepository.php:357-362,439-444`).
- **`C2-34` (Medium — Risk):** `SaleReturnRepository::storeSaleReturn()` (L165-227) executes synchronous Mail/HTTP SMS I/O inside an open DB transaction while holding `lockForUpdate()` row locks.

---

## 7. Purchase and Receiving Findings (C2.3)

- **`C2-04` (Critical):**
  1. `PurchaseRepository::updatePurchase()` (L211-383) never checks old vs. new `status`: transitioning `PENDING`/`ORDERED` -> `RECEIVED` adds **zero stock**; transitioning `RECEIVED` -> `PENDING`/`ORDERED` reverses **zero stock**; editing items on `PENDING`/`ORDERED` POs mutates `ManageStock`.
  2. `PurchaseAPIController::destroy()` (L121-150) unconditionally deducts stock even when deleting `PENDING`/`ORDERED` POs that were never received.
- **`C2-03` & `C2-12` & `C2-13` (Critical/High):** `PurchaseRepository::updateItem()` allows negative stock on quantity reduction; `updatePurchase()` silently deletes removed items when warehouse stock is insufficient; changing `warehouse_id` on edit leaves original warehouse stock unreversed.
- **`C2-33` (Medium — Risk):** Partial receipts are not supported (`purchase_items` has no `received_quantity` column); `Purchase::$rules['status']` lacks `in:1,2,3`; `purchase_items` lacks `required|array|min:1`; `product_cost` lacks `min:0`.
- **PASS:** `CreatePurchaseRequest` / `UpdatePurchaseRequest` properly tenant-scope `supplier_id`, `warehouse_id`, and non-null `purchase_items.*.product_id` via `TenantExists::scopeRules()`.

---

## 8. Sales/Purchase Return Findings (C2.4)

- **`C2-05` (Critical):** Cumulative returned-quantity validation is **commented out** in `SaleReturnRepository::storeSaleReturnItems()` (L273-292) and `updateSaleReturn()` (L453-467), and **completely absent** in `PurchaseReturnRepository::storePurchaseReturn()` (L96-114) and `updatePurchaseReturn()` (L262-281). Multiple return requests (or duplicate item rows) can repeatedly return the same sale/purchase without limit.
- **`C2-06` (Critical):** Negative return quantities invert stock changes (negative Purchase Return adds stock; negative Sale Return subtracts stock into negatives).
- **`C2-15` (High):** `purchase_id` is not validated with `TenantExists('purchases')` on Purchase Returns (allowing cross-tenant/unrelated `purchase_id` persistence and not filtering original `PurchaseItem` by `purchase_id`); `sale_id` is not validated in `CreateSaleReturnRequest`/`UpdateSaleReturnRequest` and is mutable on `updateSaleReturn()`.
- **`C2-14` (High):** Return statuses (`PENDING` vs `COMPLETED`/`RECEIVED`) are ignored—both repositories mutate stock immediately even when `status = PENDING`.
- **`C2-27` (Medium):** `SaleReturnAPIController::markAsPaid()` (L224-240) updates `status = 1` instead of `payment_status` and lacks a null check.

---

## 9. Adjustment Findings (C2.5)

- **`C2-03` (Critical):** `AdjustmentRepository::updateAdjustmentItems()` (L225-235, L255-271) and `AdjustmentAPIController::destroy()` (L87-100) allow negative stock when reducing/removing/deleting `METHOD_ADDITION` items, and silently skip stock deduction when adding a new subtraction item for a missing `ManageStock` row (L209-217).
- **`C2-02` & `C2-10` (Critical/High):** `updateAdjustmentItems()` and `AdjustmentAPIController::destroy()` bypass `recordStockMovement()` and omit `lockForUpdate()`.
- **`C2-13` (High):** `AdjustmentRepository::updateAdjustment()` (L161-168) saves the new `warehouse_id` before calling `updateAdjustmentItems()`, reversing old items against the wrong warehouse.
- **`C2-06` (Critical):** `CraeteAdjustmentRequest`/`UpdateAdjustmentRequest` do not validate `adjustment_items.*.quantity > 0`, `method_type in:1,2`, or non-null `product_id`.
- **`C2-11` (High):** Missing `use Exception;` in `AdjustmentAPIController.php` breaks `DB::rollBack()` on `destroy()`.
- **PASS:** `AdjustmentRepository::storeAdjustment()` create flow properly wraps in a transaction, uses `lockForUpdate()`, rejects negative stock for positive subtraction quantities, and logs `StockMovement`.

---

## 10. Warehouse Transfer Findings (C2.6)

- **`C2-01` (Critical):** `TransferAPIController::destroy()` (L98-116), `TransferRepository::updateTransfer()` (L292-314), and `updateItem()` (L348-382) reverse destination stock via `manageStock($toWarehouseId, $pid, -$qty)` without checking destination availability. `manageStock()` silently clamps destination to `0` while crediting `+$qty` back to source—**duplicating inventory**.
- **`C2-08` (Critical):** `CreateTransferRequest` and `UpdateTransferRequest` do not validate `transfer_items.*.product_id`; `TransferItem::$rules` uses unscoped `exists:products,id`, allowing cross-tenant product IDs in transfers.
- **`C2-14` (High):** Transfer statuses (`COMPLETED=1`, `SENT=2`, `PENDING=3`) are ignored in stock accounting—stock moves immediately from source to destination even when `PENDING` or `SENT`.
- **`C2-13` (High):** Changing `from_warehouse_id` or `to_warehouse_id` in `TransferRepository::updateTransfer()` (L243-316, L416-420) adjusts items against old warehouses and then overwrites warehouse IDs without migrating stock.
- **`C2-02` & `C2-10` & `C2-11` (Critical/High):** `updateTransfer()` updates source stock without `lockForUpdate()` or `recordStockMovement()`, logs destination/reversal movements as unlinked `'manual'`, lacks `quantity > 0` validation on update, and `TransferAPIController::destroy()` omits `use Exception;`.
- **PASS:** Same-warehouse and cross-tenant warehouse checks on create/update pass; create flow uses transaction + `lockForUpdate()` + dual `StockMovement` logs; repeated status changes do not duplicate stock.

---

## 11. Supplier Findings (C2.7)

- **`C2-07` (Critical):** `SupplierAPIController::destroy()` (L73-85) is missing `return` before `$this->sendError(__('messages.error.supplier_in_use'))` (L80) and omits `PurchaseReturn::class` from `$purchaseModel`. Deleting an in-use supplier **always succeeds** and cascades (`ON DELETE CASCADE`) to permanently destroy all linked `purchases`, `purchase_items`, `purchases_return`, and `purchases_return_items`.
- **`C2-18` (High):** `POST /api/import-suppliers` (`routes/api.php:221`) sits outside `permission:manage_suppliers`, letting any authenticated tenant user bulk-import suppliers.
- **`C2-28` (Medium):** `SupplierImport::collection()` (L17-52) wraps `DB::beginTransaction()`/`DB::commit()` inside the per-row `foreach` loop (leaving partial commits on failure), rejects valid TLDs longer than 6 characters (`[a-z]{2,6}`), rejects formatted international phone numbers (`numeric`), and lacks CSV formula-injection sanitization.
- **`C2-35` (Medium — Risk):** While suppliers themselves are not cached, tenant-accessible `SettingAPIController::clearCache()` (L93-98) executes global `Artisan::call('cache:clear')`, flushing all tenants' idempotency and payment deduplication caches.
- **`C2-38` (Low — Risk):** No `opening_balance` or `purchase_payments` ledger exists; `purchases.paid_amount` / `partial_amount` lack `min:0` / `<= grand_total` validation.

---

## 12. Unit Conversion Findings (C2.8)

- **`C2-09` (Critical):** `units` table has no `operator` or `conversion_factor` column. All stock mutations ignore `purchase_unit`, `sale_unit`, and `product_unit` differences and treat quantities as 1:1 base units.
- **`C2-19` (High):** `base_unit` (`Unit.php:53`), `product_unit`/`sale_unit`/`purchase_unit` (`Product.php:146-148`, `CreateMainProductRequest.php:38-40`, `UpdateMainProductRequest.php:42-44`), and item `sale_unit`/`purchase_unit` lack `TenantExists` validation, permitting cross-tenant or bogus unit IDs.
- **`C2-20` (High):** `UnitRepository::unitCantDelete()` (L52-55) has a copy-paste bug checking `$saleItemModels` twice and never checking `Product.sale_unit`; `Product::prepareProducts()` (L350) executes `array_values($this->getProductUnitName())[1]` which returns `tenant_id` (column #2 of `base_units`) instead of `name` and throws fatal `TypeError` if `getProductUnitName()` returns `''`.
- **`C2-30` (Medium):** `UpdateProductRequest.php:24` and `CreateMainProductRequest.php:35,50` use unscoped global `unique:products` rules, enabling cross-tenant SKU collisions.
- **`C2-32` (Medium — Risk):** `manage_stocks.quantity` and `stock_movements` use binary `double` (IEEE 754 float), risking fractional precision drift (`1.0 - 0.3 - 0.3 - 0.3 < 0.1`).
- **`C2-39` (Low — Potential Issue):** `SaleItem::getSaleUnitAttribute()` (L101-109) runs an N+1 query per line item and mutates the integer FK into an array.

---

## 13. Frontend/Backend Consistency Findings (C2.9)

- **`C2-04` & `C2-14` (Critical/High):** `PurchaseForm`, `PurchaseReturnForm`, `SaleReturnForm`, and `TransferForm` expose editable status selectors (`Pending`, `Ordered`, `Sent`, `Received`, `Completed`) that contradict backend stock behavior.
- **`C2-21` (High):**
  1. `calculateCartTotalTaxAmount()` (`calculation.js:44-57`) multiplies total order tax by the last item's `quantity` and reads stale `cartItem.sub_total`.
  2. `calculateMainAmounts()` (`sharedMethod.js:186-208`) reads `inputValues.discount_value` instead of `inputValues.discount`, displaying `0.00` discount on Purchase, Return, and Transfer summary cards while Grand Total subtracts `discount`.
  3. Variable product list stock reducer (`Product.js:119-125`) resets accumulated stock sum to `0` whenever any variation has `in_stock === 0`.
- **`C2-22` (High):**
  1. Direct state mutation (`item.quantity++` / `item.quantity--`) in `AdjustmentTableBody.js` (`onMethodChange` L117, L119 inadvertently increments quantity; `compareQty` undefined produces `NaN`), `PurchaseTable.js`, `TransfersTable.js`, and `ProductTableBody.js`.
  2. `ReferenceError: error is not defined` on empty date in `PurchaseForm.js:113` and `TransferForm.js:119`.
- **`C2-23` (High):**
  1. `UnitsForm.js`, `BaseUnitsForm.js`, and `ImportSupplierForm.js` close modals and wipe input synchronously before API confirmation (and `editUnit`/`editBaseUnit` double-toggle the modal).
  2. `stockReportAction.js` has an empty `.catch()` block leaving spinner stuck; all 8 inventory/purchasing `fetch*` Redux actions omit `setLoading(false)` in `.catch()`.
- **`C2-24` (High — Risk):** `ModelFooter` (without `link`) ignores `isSaving`, and `unitsAction`, `baseUnitsAction`, `addImportSupplier` never dispatch `setSavingButton`.
- **`C2-25` (High — Risk):** Negative quantities pasted into Purchase, Return, Adjustment, and Transfer forms bypass client validation (`=== 0` or `.some(p => p.quantity > 0)`).
- **`C2-31` (Medium):** `PurchaseReturnForm.js` omits `warehouseName` prop to `PurchaseTable` (zeroing displayed stock); `TransferForm.js` leaves `notes`/`status` uncontrolled on edit and `editTransfer` displays `"sale.success.edit.message"`; `unitsAction.js:70` references undefined `warehouseActionType`.
- **`C2-36` (Medium — Risk):** All 8 `Delete*.js` modals close prematurely without an in-flight guard; frontend lacks stock/return/discount/tax/shipping bounds matching backend (while Sale Return `<= sold_quantity` is enforced only on frontend).
- **`C2-41` (Low — Potential Issue):** Unsafe optional chaining in `StockAlert.js:39-49`; redundant `fetchAllSuppliers`/`fetchAllWarehouses` on pagination/sort in `PurchaseReturn.js:49-53`.
- **PASS:** Full-page forms (`Purchase`, `PurchaseReturn`, `SaleReturn`, `Adjustment`, `Transfer`, `Supplier`) properly disable submit via `isSaving`; same-warehouse transfer guard and `stockAlertAction` `.catch()` pass.

---

## 14. Tenant Isolation and Permission Findings (Section 4)

- **`C2-08` (Critical):** `CreateTransferRequest`/`UpdateTransferRequest` omit `transfer_items.*.product_id` tenant validation (falling back to unscoped `exists:products,id`).
- **`C2-18` (High):** `Route::resource('base-units', ...)` (`routes/api.php:151`) lacks both `permission:manage_units` and `plan_feature:inventory_management`; `POST /api/import-suppliers` (`routes/api.php:221`) lacks `permission:manage_suppliers`.
- **`C2-15` & `C2-19` (High):** `purchase_id` on Purchase Returns, `sale_id` on Sale Returns, and all unit fields (`base_unit`, `product_unit`, `sale_unit`, `purchase_unit`) lack `TenantExists` validation.
- **`C2-30` (Medium):** Unscoped global `unique:products` in `UpdateProductRequest:24` and `CreateMainProductRequest:35,50`.
- **`C2-36` (Medium — Risk):** Item model `$rules` retain unscoped `exists:` rules; `TenantExists::scopeRules()` places item `*.product_id` in `$nullableFields`.
- **`C2-40` (Low — Potential Issue):** 6 read-only dropdown index routes (`GET /brands`, `/product-categories`, `/warehouses`, `/units`, `/variations`, `/suppliers`) lack `permission:`/`plan_feature:` middleware (tenant-scoped via `Multitenantable`).
- **PASS:** All C1 `PlanFeature` gates (`inventory_management`, `adjustments`, `reports`, `pos_management`), `auth:sanctum`/`verified`/`active_user`/`check_subscription`, and `manage_reports` read/write splits remain intact.

---

## 15. Existing Test Coverage

Inspected all `21` Feature test files (`115` PHPUnit tests) and `1` Unit test file:
- **Covered (Prior Phases):** Cross-tenant search filters (A1), cross-tenant child IDOR (A2), payment gateways (A3), barcodes (B), P0 security, C1.1–C1.8 (report isolation, `manage_reports` RBAC, `PlanFeature`, private exports, sale pricing & negative discounts, checkout idempotency).
- **Zero Existing Automated Coverage For:** Stock movement ledger reconciliation, negative-stock prevention on Purchase/Adjustment/Transfer/Return updates & deletions, Purchase status lifecycle (`PENDING`/`ORDERED` <-> `RECEIVED`), cumulative over-return limits, negative return/adjustment quantities, Transfer destination reversal & cross-tenant `product_id`, `SupplierAPIController::destroy()` cascade protection, `base-units`/`import-suppliers` RBAC, and unit conversion/deletion guards.

---

## 16. Detailed Finding Register

*(All 41 verified findings with exact file paths, methods, lines, severity, priority, classification, reproduction, impact, test coverage, and recommended remediation.)*

| ID | Pri / Sev | Class | Feature | File / Method / Lines | Actual vs Expected & Remediation |
|---|---|---|---|---|---|
| **C2-01** | P0 / Critical | CONFIRMED BUG | C2.1, C2.2, C2.6 | `app/helpers.php::manageStock()` L175-218; `TransferAPIController::destroy()` L98-116; `TransferRepository::updateTransfer()` L292-314, `updateItem()` L348-382; `SaleReturnRepository::updateItem()` L560-567 | **Actual:** Clamps `< 0` stock to `0` silently while logging unclamped `quantity_change`; deleting a transfer after destination sells stock recreates phantom stock in source. **Expected:** Reject `< 0` with 422, roll back transaction, and guarantee `after == before + change`. **Test:** None. |
| **C2-02** | P0 / Critical | CONFIRMED BUG | C2.1 | `SaleRepository` L484-573; `PurchaseRepository` L276-372; `PurchaseAPIController::destroy()` L127-141; `PurchaseReturnRepository` L97-355; `SaleReturnRepository` L513-572; `SaleReturnAPIController::destroy()` L143-151; `AdjustmentRepository` L187-269; `AdjustmentAPIController::destroy()` L89-100; `TransferRepository` L277-278 | **Actual:** 15+ mutation paths bypass `stock_movements`; delete reversals either unlogged or logged as `'manual'` with null reference; hard deletes orphan references. **Expected:** Route all stock mutations through a centralized `StockService` logging typed, referenced movements/reversals. **Test:** None. |
| **C2-03** | P0 / Critical | CONFIRMED BUG | C2.2, C2.3, C2.5 | `PurchaseRepository::updateItem()` L364-371; `AdjustmentRepository::updateAdjustmentItems()` L225-235, L255-271; `AdjustmentAPIController::destroy()` L87-100; `2022_06_01_100610_create_manage_stocks_table.php` L26 | **Actual:** Direct subtraction writes negative `manage_stocks.quantity` with no `>= 0` guard or DB `CHECK` constraint. **Expected:** Validate `>= 0` under `lockForUpdate()` and reject with 422; add DB `CHECK (quantity >= 0)`. **Test:** None. |
| **C2-04** | P0 / Critical | CONFIRMED BUG | C2.3, C2.9 | `PurchaseRepository::updatePurchase()` L211-383; `PurchaseAPIController::destroy()` L121-150; `PurchaseForm.js` L432-438 | **Actual:** `updatePurchase` ignores status transitions (`PENDING`/`ORDERED` -> `RECEIVED` adds 0 stock; editing `PENDING` POs mutates stock); `destroy()` deducts stock for unreceived POs. **Expected:** Track old vs. new status and only credit/reverse stock on `RECEIVED` transitions/deletes. **Test:** None. |
| **C2-05** | P0 / Critical | CONFIRMED BUG | C2.4 | `SaleReturnRepository::storeSaleReturnItems()` L258-293, `updateSaleReturn()` L431-468; `PurchaseReturnRepository::storePurchaseReturn()` L96-114, `updatePurchaseReturn()` L262-281 | **Actual:** Cumulative returned-qty check commented out in `SaleReturnRepository` and completely absent in `PurchaseReturnRepository`. Repeat returns exceed original qty. **Expected:** Lock parent Sale/Purchase (`lockForUpdate()`), sum prior + incoming return qty per product, reject if `> original_qty`. **Test:** None. |
| **C2-06** | P0 / Critical | CONFIRMED BUG | C2.2, C2.4, C2.5 | `PurchaseReturnRepository` L96-114; `SaleReturnRepository` L109-163; `AdjustmentRepository` L81-147; `SaleRepository::updateSale()` L439-495; `TransferRepository::updateTransfer()` L255-288; `CraeteAdjustmentRequest` L21-28 | **Actual:** No `quantity > 0` check; negative quantities invert stock arithmetic (negative purchase return adds stock; negative sale return/addition drives stock negative). **Expected:** Enforce `required|numeric|gt:0` in FormRequests and repositories. **Test:** None. |
| **C2-07** | P0 / Critical | CONFIRMED BUG | C2.7 | `app/Http/Controllers/API/SupplierAPIController.php::destroy()` L73-85; `purchases` & `purchases_return` migrations | **Actual:** Missing `return` on L80 (`$this->sendError(...)`) + omits `PurchaseReturn::class`; deletes in-use supplier and `ON DELETE CASCADE` wipes all purchases & purchase returns. **Expected:** Add `return`, check `PurchaseReturn::class`, restrict FK deletes. **Test:** None. |
| **C2-08** | P0 / Critical | CONFIRMED BUG | C2.6, Sec 4 | `CreateTransferRequest.php` L23-44; `UpdateTransferRequest.php` L23-44; `TransferItem.php` L74 | **Actual:** `transfer_items.*.product_id` not validated in FormRequest; `TransferItem::$rules` uses unscoped `exists:products,id`. **Expected:** Add `TenantExists('products')` + `quantity > 0` in Transfer FormRequests & item rules. **Test:** None. |
| **C2-09** | P0 / Critical | CONFIRMED BUG | C2.8 | `app/Models/Unit.php` L41-46; all inventory repositories | **Actual:** `units` lacks `operator`/`conversion_factor`; all stock mutations treat `purchase_unit`/`sale_unit`/`product_unit` as 1:1. **Expected:** Add validated positive conversion factors and convert all stock deltas to `base_unit` (or enforce 1:1 unit parity until implemented). **Test:** None. |
| **C2-10** | P1 / High | CONFIRMED RISK | C2.2 | 15+ update/delete/return paths in `SaleRepository`, `PurchaseRepository`, `PurchaseReturnRepository`, `SaleReturnRepository`, `AdjustmentRepository`, `TransferRepository` & controllers | **Actual:** Missing `lockForUpdate()` enables concurrent overselling/lost updates; multi-item locking lacks deterministic `(warehouse_id, product_id)` order (deadlock risk). **Expected:** Lock all `ManageStock` rows in deterministic order inside transactions. **Test:** None. |
| **C2-11** | P1 / High | CONFIRMED BUG | C2.2, C2.5, C2.6 | `AdjustmentAPIController.php` L1-17, L107-110; `TransferAPIController.php` L1-17, L123-126 | **Actual:** Missing `use Exception;`; `catch (Exception $e)` never catches `\Exception`, skipping `DB::rollBack()`. **Expected:** Use `DB::transaction()` or `catch (\Throwable $e)`. **Test:** None. |
| **C2-12** | P1 / High | CONFIRMED BUG | C2.2, C2.3, C2.4 | `SaleRepository` L485, L558-566; `PurchaseRepository` L278; `PurchaseReturnRepository` L270, L340-347; `SaleReturnAPIController::destroy()` L145; `AdjustmentRepository` L209-217, L226-263 | **Actual:** Null `$product` skips stock deduction (oversell) or creates `0`-qty row / crashes; insufficient stock silently skips reversal while still deleting item/return. **Expected:** Throw 422 on missing/insufficient stock and compute exact deltas. **Test:** None. |
| **C2-13** | P1 / High | CONFIRMED BUG | C2.3, C2.5, C2.6 | `PurchaseRepository::updateItem()` L361-372; `AdjustmentRepository::updateAdjustment()` L161-168; `TransferRepository::updateTransfer()` L243-316, L416-420 | **Actual:** Changing `warehouse_id` / `from_warehouse_id` / `to_warehouse_id` on edit leaves old warehouse stock unreversed and corrupts new warehouse stock. **Expected:** Forbid warehouse changes on edit or atomically reverse old warehouse and apply new warehouse. **Test:** None. |
| **C2-14** | P1 / High | CONFIRMED BUG | C2.4, C2.6, C2.9 | `TransferRepository` L108-181; `PurchaseReturnRepository` L96-114; `SaleReturnRepository` L109-163; `TransferForm.js`, `PurchaseReturnForm.js`, `SaleReturnForm.js` | **Actual:** Backend mutates stock unconditionally even when `status` is `PENDING` or `SENT`, contradicting UI status dropdowns. **Expected:** Implement status-driven stock state machine or restrict UI statuses. **Test:** None. |
| **C2-15** | P1 / High | CONFIRMED BUG | C2.4, Sec 4 | `CreatePurchaseReturnRequest.php`, `UpdatePurchaseReturnRequest.php`, `CreateSaleReturnRequest.php`, `UpdateSaleReturnRequest.php`, `PurchaseReturnRepository.php` L83-101, `SaleReturnRepository.php` L420-444 | **Actual:** `purchase_id` not validated via `TenantExists` (raw cross-tenant ID persisted); `sale_id` not validated in FormRequest and mutable on update. **Expected:** Validate `purchase_id`/`sale_id` via `TenantExists`, enforce parent match, make immutable on update. **Test:** None. |
| **C2-16** | P1 / High | CONFIRMED BUG | C2.1 | `2026_11_23_000001_add_tenant_isolation_and_stock_movements.php` L104-105; `ProductAPIController::destroy()` L129-160; `MainProductAPIController::destroy()` L175-213; `WarehouseRepository::warehouseCanDelete()` L43-55 | **Actual:** `stock_movements` has `ON DELETE CASCADE`; Product/Warehouse delete guards omit Adjustments, Transfers, Returns, ManageStock, StockMovements. **Expected:** Check all inventory/movement tables before delete and restrict FK cascades. **Test:** None. |
| **C2-17** | P1 / High | CONFIRMED BUG | C2.1, C2.3 | `ProductRepository::storeProduct()` L171; `ProductImport::collection()` L182-199 | **Actual:** Credits stock even when `purchase_status != RECEIVED` and logs `type='manual'`, `reference=null`. **Expected:** Gate on `Purchase::RECEIVED` and log `'purchase'` with `Purchase::class` and `$purchase->id`. **Test:** None. |
| **C2-18** | P1 / High | CONFIRMED BUG | C2.7, Sec 4 | `routes/api.php` L151 (`base-units`), L221 (`import-suppliers`) | **Actual:** `base-units` CRUD lacks `permission:manage_units` & `plan_feature:inventory_management`; `POST import-suppliers` lacks `permission:manage_suppliers`. **Expected:** Move both inside their respective middleware groups. **Test:** None. |
| **C2-19** | P1 / High | CONFIRMED BUG | C2.8, Sec 4 | `Unit.php` L53; `Product.php` L146-148; `CreateMainProductRequest.php` L38-40; `UpdateMainProductRequest.php` L42-44; `SaleItem.php` L86; `PurchaseItem.php` L88 | **Actual:** Unit FKs (`base_unit`, `product_unit`, `sale_unit`, `purchase_unit`) lack `TenantExists` validation, allowing cross-tenant or bogus IDs. **Expected:** Enforce `TenantExists('base_units'|'units')` and unit-family consistency. **Test:** None. |
| **C2-20** | P1 / High | CONFIRMED BUG | C2.8 | `UnitRepository::unitCantDelete()` L52-55; `Product::prepareProducts()` L350 | **Actual:** Copy-paste bug never checks `Product.sale_unit` before deleting a unit; `prepareProducts()` indexes `array_values(...)[1]` returning `tenant_id` instead of `name` and throwing `TypeError` on missing unit. **Expected:** Fix `$productModels` check and access `['name'] ?? null`. **Test:** None. |
| **C2-21** | P1 / High | CONFIRMED BUG | C2.9 | `calculation.js` L44-57; `sharedMethod.js` L186-208; `Product.js` L119-125 | **Actual:** Tax multiplied by last item's qty; summary card reads `discount_value` instead of `discount` (always displays `0.00`); variable product stock sum resets to `0` if any variation has `0` stock. **Expected:** Fix formulas and reducer sum. **Test:** None. |
| **C2-22** | P1 / High | CONFIRMED BUG | C2.9 | `AdjustmentTableBody.js` L68-77, L117-119; `PurchaseTable.js` L67,81; `TransfersTable.js` L67,81; `ProductTableBody.js` L78,116; `PurchaseForm.js` L113; `TransferForm.js` L119 | **Actual:** Direct `item.quantity++`/`--` state mutation (`onMethodChange` increments qty; `compareQty` undefined yields `NaN`); `ReferenceError: error is not defined` on empty date. **Expected:** Use immutable updates and fix `errorss['date']`. **Test:** None. |
| **C2-23** | P1 / High | CONFIRMED BUG | C2.9 | `UnitsForm.js` L95-106; `BaseUnitsForm.js` L48-59; `ImportSupplierForm.js` L58-68; `stockReportAction.js` L44-46; 8 `fetch*` actions | **Actual:** Modals close/clear before API response (plus double-toggle on edit); empty `.catch()` in `stockReportAction` and missing `setLoading(false)` in `.catch()` across 8 fetch actions leave spinners stuck. **Expected:** Close only on `.then()` and reset loading in `.catch()`. **Test:** None. |
| **C2-24** | P1 / High | CONFIRMED RISK | C2.9 | `modelFooter.js` L38-48; `unitsAction.js` L97-140; `baseUnitsAction.js` L81-135; `supplierAction.js` L195-209; `ImportSupplierForm.js` L100 | **Actual:** Modal submit buttons ignore `isSaving`; unit/base-unit/import actions never dispatch `setSavingButton`, permitting double submits. **Expected:** Wire `isSaving` and `setSavingButton(true/false)`. **Test:** None. |
| **C2-25** | P1 / High | CONFIRMED RISK | C2.9 | `PurchaseForm.js` L112; `AdjustmentForm.js` L83; `TransferForm.js` L118; `PurchaseReturnForm.js` L115-117; `SaleReturnForm.js` L150-152 | **Actual:** Client checks only `=== 0` or `.some(p => p.quantity > 0)`, allowing pasted negative quantities. **Expected:** Validate `.every(p => Number(p.quantity) > 0)`. **Test:** None. |
| **C2-26** | P2 / Medium | CONFIRMED BUG | C2.1 | `SaleRepository.php` L143; `SaleReturnRepository.php` L140, L157; `TransferRepository.php` L134, L145 | **Actual:** Stores retail `product_price` in `stock_movements.unit_cost` instead of `product_cost`. **Expected:** Record `$product->product_cost`. **Test:** None. |
| **C2-27** | P2 / Medium | CONFIRMED BUG | C2.4 | `SaleReturnAPIController::markAsPaid()` L224-240 | **Actual:** Updates `status = 1` instead of `payment_status` and lacks null check. **Expected:** Update `payment_status` using `findOrFail`. **Test:** None. |
| **C2-28** | P2 / Medium | CONFIRMED BUG | C2.7 | `SupplierImport.php` L17-74; `Supplier.php` L62-72 | **Actual:** Per-row transaction commits leave partial imports on failure; email regex rejects >6-char TLDs; `numeric` rejects international phones; no CSV formula sanitization. **Expected:** Single-batch transaction, Laravel `email` rule, flexible phone regex, formula sanitization. **Test:** None. |
| **C2-29** | P2 / Medium | CONFIRMED BUG | C2.2 | `SaleRepository::storeSaleItems()` L357-362, `updateSale()` L439-444 | **Actual:** `quantity_limit` checked per line item rather than aggregated per `product_id`. **Expected:** Aggregate quantities by `product_id` before validating limits. **Test:** None. |
| **C2-30** | P2 / Medium | CONFIRMED BUG | C2.8, Sec 4 | `UpdateProductRequest.php` L24; `CreateMainProductRequest.php` L35, L50 | **Actual:** Unscoped global `unique:products` rules cause cross-tenant SKU collisions/enumeration. **Expected:** Scope uniqueness by `tenant_id`. **Test:** None. |
| **C2-31** | P2 / Medium | CONFIRMED BUG | C2.9 | `PurchaseReturnForm.js` L323-331; `TransferForm.js` L398, L405-408; `transfersAction.js` L132; `unitsAction.js` L70 | **Actual:** Missing `warehouseName` zeros displayed stock; uncontrolled `notes`/`status` on transfer edit + wrong toast; undefined `warehouseActionType` throws `ReferenceError`. **Expected:** Pass `warehouseName`, bind controlled props, fix toast & action type. **Test:** None. |
| **C2-32** | P2 / Medium | CONFIRMED RISK | C2.8 | `2022_06_01_100610_create_manage_stocks_table.php` L26; `2026_11_23_000001_add_tenant_isolation_and_stock_movements.php` L93-95 | **Actual:** Binary `double` causes IEEE 754 drift on fractional quantities. **Expected:** Migrate to `DECIMAL(15,4)` and fixed-scale arithmetic. **Test:** None. |
| **C2-33** | P2 / Medium | CONFIRMED RISK | C2.3 | `Purchase.php` L101-116; `PurchaseItem.php` L78-92; `CreatePurchaseRequest.php`, `UpdatePurchaseRequest.php` | **Actual:** No partial receiving; `status` not constrained to `in:1,2,3`; `purchase_items` not `required|array|min:1`; `product_cost` allows negatives. **Expected:** Tighten validation rules and document/implement partial receipts if required. **Test:** None. |
| **C2-34** | P2 / Medium | CONFIRMED RISK | C2.2, C2.4 | `SaleReturnRepository::storeSaleReturn()` L165-227 | **Actual:** Sends Mail & synchronous HTTP SMS before `DB::commit()`, holding `lockForUpdate()` locks across network I/O. **Expected:** Dispatch notifications after `DB::commit()`. **Test:** None. |
| **C2-35** | P2 / Medium | CONFIRMED RISK | C2.7 | `SettingAPIController::clearCache()` L93-98 | **Actual:** Tenant endpoint runs global `Artisan::call('cache:clear')`, wiping other tenants' idempotency & payment dedup caches. **Expected:** Restrict or scope cache invalidation per tenant. **Test:** None. |
| **C2-36** | P2 / Medium | CONFIRMED RISK | Sec 4, C2.9 | Item model `$rules` (`PurchaseItem`, `SaleItem`, `SaleReturnItem`, `PurchaseReturnItem`, `AdjustmentItem`, `ManageStock`); `TenantExists.php` L60-71; `DeleteModel.js` & 8 `Delete*.js` | **Actual:** Unscoped `exists:` in item models; nullable `*.product_id` in `TenantExists::scopeRules()`; delete modals close prematurely with no in-flight guard; missing frontend bounds parity. **Expected:** Scope item rules, require non-null `product_id`, guard delete modals. **Test:** None. |
| **C2-37** | P2 / Medium | POTENTIAL ISSUE | C2.1 | `app/helpers.php::recordStockMovement()` L133-150 | **Actual:** Relies solely on `Auth::user()?->tenant_id` (null in CLI/jobs) and calls `Schema::hasTable()` on every insert. **Expected:** Fallback to model `tenant_id` and remove per-call `Schema::hasTable()`. **Test:** None. |
| **C2-38** | P3 / Low | CONFIRMED RISK | C2.7 | `suppliers` migration; `Purchase.php` L81-116; `ReportAPIController::getSupplierInfo()` L435-447 | **Actual:** No supplier opening balance / `purchase_payments` ledger; `paid_amount`/`partial_amount` lack `min:0`/`<= grand_total` validation. **Expected:** Validate payment bounds; consider payables ledger if required. **Test:** None. |
| **C2-39** | P3 / Low | POTENTIAL ISSUE | C2.8 | `SaleItem::getSaleUnitAttribute()` L101-109 | **Actual:** Runs N+1 `Unit::whereId()` query and mutates FK int into array. **Expected:** Use proper Eloquent `belongsTo` relationship. **Test:** None. |
| **C2-40** | P3 / Low | POTENTIAL ISSUE | Sec 4 | `routes/api.php` L93, L133, L145, L152, L176, L220 | **Actual:** 6 read-only dropdown `GET` routes lack `permission:`/`plan_feature:` middleware (tenant-scoped via `Multitenantable`). **Expected:** Confirm dropdown intent or apply union permissions. **Test:** None. |
| **C2-41** | P3 / Low | POTENTIAL ISSUE | C2.9 | `StockAlert.js` L39-49; `PurchaseReturn.js` L49-53 | **Actual:** Missing optional chaining on `alert.stock.warehouse.name`; redundant supplier/warehouse fetches on pagination/sort. **Expected:** Add optional chaining and move dropdown fetches to mount effect. **Test:** None. |

---

## 17. Risk and Severity Summary

- **P0 — Critical (9 Confirmed Bugs):** `C2-01` through `C2-09` directly enable phantom inventory creation, negative stock corruption, unlogged mutations, unlimited over-returns, cascading destruction of purchase history on supplier delete, cross-tenant transfer product injection, and broken unit/purchase-receiving accounting.
- **P1 — High (13 Confirmed Bugs, 3 Confirmed Risks):** `C2-10` through `C2-25` expose concurrency races, broken transaction rollbacks (`catch (Exception)`), warehouse-switch stock drift, status/stock contradictions, RBAC bypasses (`base-units`, `import-suppliers`), cross-tenant unit references, and high-impact frontend calculation/crash/loader defects.
- **P2 — Medium (6 Confirmed Bugs, 5 Confirmed Risks, 1 Potential Issue):** `C2-26` through `C2-37` cover COGS `unit_cost` accuracy, `markAsPaid`, supplier import atomicity, float precision, cross-tenant SKU uniqueness, global cache clear, and UI parity.
- **P3 — Low (1 Confirmed Risk, 3 Potential Issues):** `C2-38` through `C2-41` cover supplier payment bounds, N+1 unit accessor, dropdown route permissions, and minor UI polish.

---

## 18. Recommended C2 Implementation Batches

*(Recommendations only — DO NOT start any batch without explicit approval.)*

### C2 Batch 1 — Centralized Stock Service, Negative-Stock Protection & Transaction Integrity
- **Findings Included:** `C2-01`, `C2-02`, `C2-03`, `C2-10`, `C2-11`, `C2-12`, `C2-16`, `C2-26`, `C2-37`
- **Files Likely Affected:** New `app/Services/StockMovementService.php` (or `InventoryStockService.php`), `app/helpers.php`, `SaleRepository.php`, `SaleAPIController.php`, `AdjustmentAPIController.php`, `TransferAPIController.php`, `ProductAPIController.php`, `MainProductAPIController.php`, `WarehouseRepository.php`, optional migration for `CHECK (quantity >= 0)` & `RESTRICT` FKs (requires explicit migration approval).
- **Dependencies:** None (foundational batch; all subsequent C2 batches build on this centralized service).
- **Regression Risks:** Changing `manageStock()` from silent clamp to 422 exception may surface existing edge cases where callers expect silent clamp; must preserve C1.5 pricing, C1.6 discount, and C1.7 idempotency tests.
- **Required Automated Tests:** Isolated PHPUnit tests for ledger invariant (`SUM(quantity_change) == manage_stocks.quantity`), negative-stock rejection on every update/delete path, `lockForUpdate()` serialization, rollback verification on `Adjustment`/`Transfer` delete, and Product/Warehouse delete protection.
- **Required Isolated Browser Tests:** POS sale create/delete and stock report ledger check on disposable clone.
- **Acceptance Criteria:** Zero silent clamping anywhere; 100% of stock mutations logged with accurate `before`/`after`/`change`/`unit_cost`/`reference`; 100% of prior 115 PHPUnit + 19 Jest tests pass.

### C2 Batch 2 — Purchase Receiving Lifecycle & Supplier Integrity
- **Findings Included:** `C2-04`, `C2-07`, `C2-13` (purchase part), `C2-17`, `C2-18` (`import-suppliers`), `C2-28`, `C2-33`, `C2-35`, `C2-38`
- **Files Likely Affected:** `PurchaseRepository.php`, `PurchaseAPIController.php`, `CreatePurchaseRequest.php`, `UpdatePurchaseRequest.php`, `Purchase.php`, `PurchaseItem.php`, `ProductRepository.php`, `ProductImport.php`, `SupplierAPIController.php`, `SupplierImport.php`, `Supplier.php`, `SettingAPIController.php`, `routes/api.php`.
- **Dependencies:** C2 Batch 1 (uses centralized `StockMovementService`).
- **Regression Risks:** Purchase status transition logic must handle `PENDING`/`ORDERED` -> `RECEIVED` and `RECEIVED` -> `PENDING`/`ORDERED` cleanly without breaking existing `RECEIVED` create/edit workflows.
- **Required Automated Tests:** PHPUnit tests for `PENDING`/`ORDERED` create (0 stock change), `PENDING -> RECEIVED` update (+stock once), `RECEIVED -> PENDING` reversal (blocked if insufficient stock), deleting `PENDING` vs `RECEIVED` PO, `SupplierAPIController::destroy()` blocking in-use supplier (with purchases or purchase returns), `POST /api/import-suppliers` 403 without `manage_suppliers`, atomic `SupplierImport` rollback.
- **Required Isolated Browser Tests:** Create `Pending` PO -> verify stock unchanged -> edit to `Received` -> verify stock incremented once -> attempt deleting supplier with PO -> verify blocked with error toast.
- **Acceptance Criteria:** Purchase stock matches lifecycle state 100%; in-use suppliers cannot be deleted; `import-suppliers` RBAC enforced.

### C2 Batch 3 — Sales Returns & Purchase Returns Integrity (Cumulative Limits & Linkage)
- **Findings Included:** `C2-05`, `C2-06` (return part), `C2-14` (return part), `C2-15`, `C2-27`, `C2-34`
- **Files Likely Affected:** `SaleReturnRepository.php`, `SaleReturnAPIController.php`, `CreateSaleReturnRequest.php`, `UpdateSaleReturnRequest.php`, `PurchaseReturnRepository.php`, `PurchaseReturnAPIController.php`, `CreatePurchaseReturnRequest.php`, `UpdatePurchaseReturnRequest.php`, `SaleReturnItem.php`, `PurchaseReturnItem.php`.
- **Dependencies:** C2 Batch 1.
- **Regression Risks:** Locking parent `Sale`/`Purchase` rows and enforcing cumulative return checks must preserve valid partial returns (e.g., returning 2 of 5, then 3 of 5, then rejecting 1 more).
- **Required Automated Tests:** PHPUnit tests for cumulative Sale Return & Purchase Return limits across multiple requests and duplicate lines, negative/zero return quantity rejection, cross-tenant `purchase_id`/`sale_id` rejection, return edit/delete reversal with insufficient-stock protection, `markAsPaid()` updating `payment_status`, and post-commit notification dispatch.
- **Required Isolated Browser Tests:** Partial sale return followed by over-return attempt on disposable clone.
- **Acceptance Criteria:** Impossible to over-return cumulatively or submit `quantity <= 0`; all return mutations locked and logged.

### C2 Batch 4 — Adjustments & Warehouse Transfers Integrity + Tenancy Hardening
- **Findings Included:** `C2-06` (adjustment/transfer part), `C2-08`, `C2-13` (adjustment/transfer part), `C2-14` (transfer part), `C2-29`, `C2-36` (backend rules)
- **Files Likely Affected:** `AdjustmentRepository.php`, `AdjustmentAPIController.php`, `CraeteAdjustmentRequest.php`, `UpdateAdjustmentRequest.php`, `TransferRepository.php`, `TransferAPIController.php`, `CreateTransferRequest.php`, `UpdateTransferRequest.php`, `TransferItem.php`, `TenantExists.php`, `SaleRepository.php` (`quantity_limit` aggregation).
- **Dependencies:** C2 Batch 1.
- **Regression Risks:** Transfer status state machine (`PENDING` / `SENT` / `COMPLETED`) changes behavior for existing `PENDING`/`SENT` transfers—coordinate with frontend `TransferForm.js` expectations.
- **Required Automated Tests:** PHPUnit tests for Adjustment add/sub create/edit/delete negative-stock rejection & warehouse-change guard, Transfer cross-tenant `product_id` rejection, Transfer delete/reduction blocked when destination stock was already sold (zero phantom stock), Transfer status transitions, and `quantity_limit` aggregation.
- **Required Isolated Browser Tests:** Create/edit/delete Adjustment and Transfer flows on disposable clone.
- **Acceptance Criteria:** Zero phantom stock on transfer reversal; cross-tenant transfer products blocked (`422`); all adjustment/transfer mutations locked and logged.

### C2 Batch 5 — Units, RBAC Routes & Frontend/Backend Consistency
- **Findings Included:** `C2-09` *(decision required: implement conversion factors via migration OR enforce 1:1 parity)*, `C2-18` (`base-units`), `C2-19`, `C2-20`, `C2-21`, `C2-22`, `C2-23`, `C2-24`, `C2-25`, `C2-30`, `C2-31`, `C2-32` *(if decimal migration approved)*, `C2-36` (frontend delete modals & bounds), `C2-39`, `C2-40`, `C2-41`
- **Files Likely Affected:** `routes/api.php`, `Unit.php`, `UnitRepository.php`, `Product.php`, `UpdateProductRequest.php`, `CreateMainProductRequest.php`, `calculation.js`, `sharedMethod.js`, `Product.js`, `AdjustmentTableBody.js`, `PurchaseTable.js`, `TransfersTable.js`, `ProductTableBody.js`, `PurchaseForm.js`, `PurchaseReturnForm.js`, `TransferForm.js`, `UnitsForm.js`, `BaseUnitsForm.js`, `ImportSupplierForm.js`, `modelFooter.js`, `DeleteModel.js`, `stockReportAction.js`, `unitsAction.js`, `baseUnitsAction.js`, `transfersAction.js`, and 8 `fetch*` actions.
- **Dependencies:** C2 Batches 1–4 (so frontend status/validation aligns with finalized backend contracts).
- **Regression Risks:** High surface area in React POS forms; requires `npm run production` build check and Jest unit tests for calculation/form/action fixes.
- **Required Automated Tests:** PHPUnit tests for `base-units` RBAC + `PlanFeature`, cross-tenant unit rejection, `unitCantDelete()` protecting `Product.sale_unit`, `Product::prepareProducts()` safe unit name, tenant-scoped SKU uniqueness; Jest tests for `calculateCartTotalTaxAmount`, `calculateMainAmounts`, `Product.js` stock sum, `UnitsForm`/`BaseUnitsForm` modal error handling, and `fetch*` loading recovery.
- **Required Isolated Browser Tests:** Purchase/Return/Adjustment/Transfer form calculations, Unit edit modal error retention, and variable product stock display on disposable clone.
- **Acceptance Criteria:** Frontend totals/displays match backend 100%; zero stuck loaders or premature modal closes; `base-units` & unit tenancy hardened.

---

## 19. Unverified Areas and Limitations

1. **Multi-Process Concurrent Stress Testing:** Concurrency races (`C2-10`) and deadlock ordering were verified by source-code inspection of transaction/locking boundaries, not by live parallel MySQL load testing.
2. **Database Schema Migrations Not Executed:** Recommendations involving schema changes (`CHECK (quantity >= 0)`, `DECIMAL(15,4)` quantity columns, `ON DELETE RESTRICT` on `stock_movements`/`purchases`, or `units.conversion_factor`) require explicit migration approval and careful compatibility review against existing data.
3. **Production Hostinger Environment:** Production DB settings (`sql_mode`, InnoDB isolation level) and cache driver behavior remain unverified (local-only audit).

---

## 20. Final Readiness Verdict & Safety Check

**Verdict:** **NOT READY FOR PRODUCTION INVENTORY/PURCHASING SIGN-OFF** until at least P0/Critical findings (`C2-01` through `C2-09`) and P1/High transaction/RBAC defects (`C2-10` through `C2-25`) are remediated through controlled, test-backed C2 batches.

### Final Safety Check
- **No production access:** Confirmed.
- **No `.env` modifications:** Confirmed.
- **No source code modifications:** Confirmed.
- **No test modifications:** Confirmed.
- **No migrations executed:** Confirmed.
- **No original database modifications:** Confirmed (read-only schema & sanity queries only).
- **No payment module changes:** Confirmed.
- **No commits, pushes, or deployment:** Confirmed.
- **No Phase C2 implementation started:** Confirmed.

Stopping here and waiting for your review and approval before implementing any Phase C2 batch.
