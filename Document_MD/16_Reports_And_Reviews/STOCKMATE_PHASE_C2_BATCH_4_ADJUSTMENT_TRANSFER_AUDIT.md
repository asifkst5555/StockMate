# STOCKMATE — C2 BATCH 4 FRESH AUDIT
## Adjustment & Transfer Integrity — Audit Only

**Audit Date:** 2026-11-25
**Project:** `/Users/macminim4/Projects/digital-inventory-with-pos`
**Mode:** Strictly Read-Only (source inspection + read-only DB invariant queries; zero file edits, zero DB writes)
**Final Verdict:** **READY FOR IMPLEMENTATION** *(C2 Batch 4 remediation is clearly scoped and unblocked; the current Stock Adjustment and Warehouse Transfer modules contain **7 High**, **3 Medium**, and **1 Low** confirmed open defects that must be remediated in Batch 4 before production sign-off.)*

---

## 1. Executive Summary & Readiness Verdict

Following accepted C2 Batch 1 (`StockMovementService`, `ManageStock` uniqueness/locking, cross-tenant `TenantExists` guards, `reverseTransfer` destination-first rollback), Batch 2 (purchasing & audit-history delete protections), Batch 3A (return integrity), and Batch 3B/3B-3 (return frontend/QA fixes), a fresh source audit of **Stock Adjustments** and **Warehouse Transfers** confirms:

1. **Core Atomicity & Baseline Protections Are Intact:**
   - Every runtime stock mutation in `AdjustmentRepository`, `TransferRepository`, `ProductRepository`, and `ProductImport` routes through `StockMovementService` (no raw `ManageStock` quantity writes outside `StockMovementService` and DB seeders).
   - `StockMovementService::decrease()` and `StockMovementService::reverseTransfer()` protect against negative stock and phantom source credit when destination stock is consumed, and read-only checks on `digital_inventory_pos` show `0` negative `manage_stocks` rows and `0` `quantity_before + quantity_change != quantity_after` mismatches across all `1,855` `stock_movements` rows (`stock_movements.id = 3234` intact).
2. **High-Severity Open Gaps Remain in Both Modules:**
   - **Transfers Ignore Status Lifecycle (`Pending`/`Sent`/`Completed`):** `TransferRepository` immediately deducts source and credits destination even for `PENDING (3)` and `SENT (2)` transfers (confirmed in DB: `15` `stock_movements` rows linked to non-completed transfers), ignores status transitions on `updateTransfer()`, and `TransferAPIController::destroy()` unconditionally reverses both warehouses even on `PENDING`/`SENT` rows with missing/one-sided movements (risking phantom stock or spurious `422` errors).
   - **Update Concurrency & Lock-Ordering Gaps:** `TransferRepository::updateTransfer()` never calls `$stockService->lockStockRows()` before mutating items/removals; `AdjustmentRepository::updateAdjustmentItems()` omits removed `adjustment_items` (`$removeItemIds`) and stored `$exitAdjustmentItem->product_id` from pre-loop `lockStockRows()`.
   - **Duplicate Child Item ID Corruption:** Neither adjustments nor transfers reject duplicate `adjustment_item_id` / `transfer_item_id` entries on update, allowing sequential double-mutation of the same DB child row.
   - **Transfer Financial & Validation Mismatches:** `TransferRepository` trusts client `product_price`/`tax`/`discount`, `storeTransferItems()` crashes with `Undefined array key` when nullable `discount`/`tax_rate`/`shipping` are omitted, allows negative `discount` on create, `Transfer::$rules` validates `'notes'` instead of `'note'` and misses `in:1,2,3` on `status`, and `transfers/ProductModal.js` edits `product_cost`/`net_unit_cost` without updating `product_price` sent to the server.
   - **Granular RBAC & 1:1 Unit Parity Gaps:** `routes/api.php` guards `adjustments` and `transfers` only by coarse `manage_adjustments` / `manage_transfers`, letting users with read+create permissions execute `PUT`/`PATCH`/`DELETE` via API; neither repository invokes `StockMovementService::assertSupportedUnitParity()`.
   - **Frontend Crashes & Broken Async Delete/Redux Flows:** Direct edits at `/app/user/adjustments/:id` or `/app/user/transfers/:id` crash in `adjustMentReducer` / `transfersReducer` (`TypeError: state.map is not a function`); `TransferForm.js` throws `ReferenceError: error is not defined` on empty date; `AdjustmentTableBody.js` crashes (`Cannot read properties of null (reading 'quantity')`) on zero-stock products; `DeleteSaleAdjustMents.js` and `DeleteTransfer.js` close confirmation modals optimistically before API `DELETE` returns, masking `422` errors.

---

## 2. Scope Inspected (Files, Classes, Methods, Routes)

### Backend
- **Controllers:**
  - `app/Http/Controllers/API/AdjustmentAPIController.php` (`index`, `store`, `show`, `edit`, `update`, `destroy`)
  - `app/Http/Controllers/API/TransferAPIController.php` (`index`, `store`, `show`, `edit`, `update`, `destroy`)
  - `app/Http/Controllers/API/ProductAPIController.php` (`destroy`, `index`, `getAllProducts`)
  - `app/Http/Controllers/API/MainProductAPIController.php` (`destroy`)
  - `app/Http/Controllers/API/WarehouseAPIController.php` (`index`, `warehouseDetails`, `destroy`)
- **Repositories & Services:**
  - `app/Repositories/AdjustmentRepository.php` (`storeAdjustment`, `storeAdjustmentItems`, `updateAdjustment`, `updateAdjustmentItems`)
  - `app/Repositories/TransferRepository.php` (`storeTransfer`, `storeTransferItems`, `calculationTransferItems`, `updateTransfer`, `updateItem`, `updateTransferCalculation`)
  - `app/Repositories/ProductRepository.php` (`storeProduct`)
  - `app/Repositories/WarehouseRepository.php` (`warehouseCanDelete`)
  - `app/Services/StockMovementService.php` (`lockStockRows`, `assertPositiveQuantity`, `increase`, `decrease`, `applyDelta`, `adjust`, `transfer`, `reverseTransfer`, `reverse`, `hasRecordedMovement`, `recordMovement`, `assertSupportedUnitParity`)
  - `app/Services/PlanFeatureService.php` (`FEATURE_PERMISSION_MAP`, `hasFeature`, `getRestrictedPermissions`)
  - `app/Imports/ProductImport.php` (`collection`)
- **Requests, Models, Rules, Middleware, Routes, Migrations:**
  - `app/Http/Requests/CraeteAdjustmentRequest.php`, `UpdateAdjustmentRequest.php`, `CreateTransferRequest.php`, `UpdateTransferRequest.php`
  - `app/Models/Adjustment.php`, `AdjustmentItem.php`, `Transfer.php`, `TransferItem.php`, `ManageStock.php`, `Product.php`
  - `app/Rules/TenantExists.php`, `app/Traits/Multitenantable.php`, `app/Http/Middleware/CheckPlanFeature.php`
  - `routes/api.php` (`L164-180`, `L343-345`)
  - `database/migrations/2022_08_05_105849_create_adjustments_table.php`, `2022_08_05_110241_create_adjustment_items_table.php`, `2022_08_29_093912_create_transfers_table.php`, `2022_08_29_094749_create_transfer_items_table.php`, `2026_11_23_000001_add_tenant_isolation_and_stock_movements.php`

### Frontend
- **Adjustments:** `resources/pos/src/components/adjustments/{Adjustments.js, CreateAdjustment.js, EditAdjustMent.js, AdjustmentForm.js, AdjustMentDetail.js, DeleteSaleAdjustMents.js}`, `resources/pos/src/shared/components/adjustments/{AdjustmentRowTable.js, AdjustmentTableBody.js}`, `resources/pos/src/store/action/adjustMentAction.js`, `resources/pos/src/store/reducers/adjustMentReducer.js`, `resources/pos/src/shared/option-lists/AdjustmentType.json`, `resources/pos/src/shared/prepareArray/prepareSaleArray.js`
- **Transfers:** `resources/pos/src/components/transfers/{Transfers.js, CreateTransfer.js, EditTransfer.js, TransferForm.js, TransferDetails.js, DeleteTransfer.js}`, `resources/pos/src/shared/components/transfers/{TransfersTable.js, ProductModal.js}`, `resources/pos/src/shared/prepareArray/prepareTransferArray.js`, `resources/pos/src/store/action/transfersAction.js`, `resources/pos/src/store/reducers/transfersReducer.js`, `resources/pos/src/shared/option-lists/TransferStatusType.json`
- **Shared / Routing / Calc:** `resources/pos/src/shared/components/product-cart/search/ProductSearch.js`, `resources/pos/src/shared/calculation/calculation.js`, `resources/pos/src/shared/select/reactSelect.js`, `resources/pos/src/shared/action-buttons/DeleteModel.js`, `resources/pos/src/routes.js`, `resources/pos/src/config/asideConfig.js`, `resources/pos/src/constants/index.js`

---

## 3. Confirmed Fixed Findings (Verified in Current Source)

| ID | Control / Requirement | Status | Source Evidence |
|---|---|---|---|
| **C2-E2** | Transfer deletion deducts destination first and aborts `422` if destination stock was consumed (no phantom source credit) | **FIXED** | `app/Services/StockMovementService.php:326-365`; `app/Http/Controllers/API/TransferAPIController.php:95-138` |
| **C2-E4** | Adjustment deletion reverses `Addition` (`-qty`) / `Subtraction` (`+qty`) via `StockMovementService::reverse()`, preventing negative stock (`422`), never clamping `< 0` | **FIXED** | `app/Http/Controllers/API/AdjustmentAPIController.php:84-133`; `app/Services/StockMovementService.php:131-185, 370-392` |
| **C2-E7** | Cross-tenant `warehouse_id`, `from_warehouse_id`, `to_warehouse_id`, `product_id` blocked via `TenantExists` & `Multitenantable` | **FIXED** *(for tenant users; see F-11 for Super Admin)* | `app/Rules/TenantExists.php:17-71`; `CraeteAdjustmentRequest.php:23-32`; `UpdateAdjustmentRequest.php:23-32`; `CreateTransferRequest.php:26-44`; `UpdateTransferRequest.php:26-44`; `TransferRepository.php:76-81, 116-119, 231-233, 246-249` |
| **C2-B1** | Same-warehouse transfer (`from_warehouse_id == to_warehouse_id`) blocked; changing adjustment/transfer warehouse(s) on update rejected `422`; `manage_stocks` unique index `(warehouse_id, product_id)` enforced | **FIXED** | `CreateTransferRequest.php:35`; `TransferRepository.php:72-74, 228-236`; `AdjustmentRepository.php:117-119`; `2026_11_23_000001_...php:80-82` |
| **C2-B2** | Product/MainProduct/Warehouse deletion blocked when `Adjustment`, `AdjustmentItem`, `Transfer`, `TransferItem`, `StockMovement`, or active `ManageStock > 0` exists | **FIXED** | `ProductAPIController.php:133-151`; `MainProductAPIController.php:182-205`; `WarehouseRepository.php:43-73` |
| **SEC-A2** | Parent-scoped child update (`adjustmentItems()->whereKey(...)`, `transferItems()->whereKey(...)`) rejects cross-parent/cross-tenant child IDs with `404` | **FIXED** | `AdjustmentRepository.php:178-181, 217`; `TransferRepository.php:282, 319-324` |

---

## 4. Confirmed Open Findings

### A. Transfer Findings

| ID | Severity | Finding & Impact | Exact Source Evidence |
|---|---|---|---|
| **F-01** | **HIGH** | **Transfer Status Lifecycle Ignored (`Completed=1`, `Sent=2`, `Pending=3`) & Phantom Reversal Risk on Delete/Update:** `TransferRepository::storeTransferItems()` (`L128-134`) and `updateTransfer()` (`L264-270`) immediately call `$stockService->transfer()` — deducting `from_warehouse_id` AND crediting `to_warehouse_id` — regardless of whether `status` is `COMPLETED (1)`, `SENT (2)`, or `PENDING (3)`. Meanwhile, `updateTransferCalculation()` (`L393-397`) updates `status` without reconciling stock movements across status changes, and `TransferAPIController::destroy()` (`L115-125`) unconditionally calls `$stockService->reverseTransfer()` without checking `status` or recorded movements. Deleting an unmoved `PENDING` transfer (such as historical seeded records `transfers.id = 28, 31, 34` in `digital_inventory_pos`) or a source-only `SENT` transfer (`27, 30, 33`) either fails `422` or creates phantom stock in `from_warehouse_id`. Moreover, `Transfer::$rules` (`L113`) uses `'status' => 'integer'` (not `required\|in:1,2,3`), allowing `status = null` or arbitrary integers. | `app/Models/Transfer.php:81-85, 113`; `app/Repositories/TransferRepository.php:84-91, 125-134, 263-270, 393-397`; `app/Http/Controllers/API/TransferAPIController.php:115-125`; DB `digital_inventory_pos` (`NON_COMPLETED_TRANSFERS_WITH_MOVEMENTS = 15`) |
| **F-02** | **HIGH** | **Missing Multi-Item Lock Pre-Ordering in `TransferRepository::updateTransfer()`:** Unlike `storeTransferItems()` (`L123`) and `TransferAPIController::destroy()` (`L113`), `updateTransfer()` never calls `$stockService->lockStockRows($pairs)` upfront across all kept, added, and removed items before entering item mutation/reversal loops (`L244-298`). Concurrent multi-item transfer updates referencing overlapping warehouses/products in opposite order can deadlock. | `app/Repositories/TransferRepository.php:219-312` |
| **F-03** | **HIGH** | **Duplicate `transfer_item_id` or Duplicate `product_id` Rows Corrupt Updates:** `UpdateTransferRequest` does not validate `transfer_items.*.transfer_item_id` (`nullable\|integer\|distinct`) or guard duplicate `product_id` lines. Submitting the same `transfer_item_id` twice causes `updateItem()` (`L314-362`) to run sequential `transfer`/`reverseTransfer` deltas on the same DB row using updated intermediate quantities while overwriting the single record. | `app/Repositories/TransferRepository.php:244-278, 314-362`; `app/Http/Requests/UpdateTransferRequest.php:39-46` |
| **F-04** | **HIGH** | **Transfer Pricing, Missing-Key Crash, Negative Discount & Client-Trusted Totals:** (1) `TransferRepository::calculationTransferItems()` (`L169-214`) trusts client `product_price` without reading `Product` or checking `product_price >= 0`, ignores invalid `tax_type` (`not in 1,2`) / `discount_type` (`not in 1,2`), and `TransferItem::$rules` (`L73-84`) leaves `product_price`, `tax_type`, `discount_type` `nullable` even though `transfer_items.tax_type` and `discount_type` are `NOT NULL` DB columns. (2) `storeTransferItems()` (`L143-158`) indexes `$input['discount']`, `$input['tax_rate']`, and `$input['shipping']` without `?? 0` (throwing `Undefined array key` -> `422` when nullable fields are omitted) and omits `$input['discount'] >= 0` (present at `L376` on update), allowing negative discount to inflate `grand_total`. (3) `Transfer::$rules` (`L112`) validates `'notes'` instead of `'note'`. | `app/Repositories/TransferRepository.php:141-214, 371-400`; `app/Models/Transfer.php:112`; `app/Models/TransferItem.php:73-84`; `database/migrations/2022_08_29_094749_create_transfer_items_table.php:28,31` |

### B. Adjustment Findings

| ID | Severity | Finding & Impact | Exact Source Evidence |
|---|---|---|---|
| **F-05** | **HIGH** | **Incomplete Pre-Loop Lock Ordering & Stale `product_id` Locking in `AdjustmentRepository::updateAdjustmentItems()`:** `lockStockRows($pairs)` (`L152-157`) locks only submitted `$input['adjustment_items']` using submitted `$item['product_id']`. It fails to include: (a) `$oldItem->product_id` of **removed** items (`$removeItemIds`, reversed out of sorted order at `L222`), and (b) `$exitAdjustmentItem->product_id` when an existing `adjustment_item_id` is submitted with a different `product_id` (line `196` mutates `$exitAdjustmentItem->product_id`, not `$item['product_id']`, while leaving the UI-supplied mismatch unchecked/silently ignored). | `app/Repositories/AdjustmentRepository.php:144-238` (`L152-157, L178-210, L215-234`) |
| **F-06** | **HIGH** | **Duplicate `adjustment_item_id` Corrupts Cumulative Delta on Update:** `UpdateAdjustmentRequest` lacks `distinct` / `integer` validation on `adjustment_items.*.adjustment_item_id`. Submitting the same `adjustment_item_id` twice mutates the same `AdjustmentItem` row twice with compounding stock deltas (`oldSigned` -> `qty1`, then `qty1` -> `qty2`). | `app/Repositories/AdjustmentRepository.php:159-213`; `app/Http/Requests/UpdateAdjustmentRequest.php:29-34` |

### C. Security, RBAC, Unit Parity & Stock Architecture Findings

| ID | Severity | Finding & Impact | Exact Source Evidence |
|---|---|---|---|
| **F-07** | **HIGH** | **Backend Granular RBAC Bypass & `PlanFeatureService` Granular Permission Gap:** `routes/api.php` gates all CRUD routes on `transfers` (`L178-180`) and `adjustments` (`L343-345`) solely with coarse `permission:manage_transfers` / `permission:manage_adjustments`. Seeders (`FreshMartDemoSeeder`) and React routes/tables assign granular `view_*`, `create_*`, `edit_*`, `delete_*` permissions (e.g., granting `manage_adjustments + view_adjustments + create_adjustments` without `edit_adjustments`/`delete_adjustments`). Any such sub-user can directly call `PUT`/`PATCH`/`DELETE` `/api/adjustments/{id}` or `/api/transfers/{id}`. Similarly, `PlanFeatureService::FEATURE_PERMISSION_MAP` (`L30, L32`) only restricts `manage_transfers` / `manage_adjustments`, omitting the 8 granular permissions. | `routes/api.php:178-180, 343-345`; `app/Services/PlanFeatureService.php:30, 32`; `database/seeders/FreshMartDemoSeeder.php:209-210, 224-225`; `resources/pos/src/routes.js:263-276, 538-551`; `Adjustments.js:145-152`; `Transfers.js:185-192` |
| **F-08** | **HIGH** | **1:1 Unit Parity Not Enforced in Adjustments or Transfers:** Unlike `SaleRepository`, `PurchaseRepository`, `SaleReturnRepository`, and `PurchaseReturnRepository`, neither `AdjustmentRepository` nor `TransferRepository` invokes `StockMovementService::assertSupportedUnitParity()` (`StockMovementService.php:461-521`). Products with mismatched `purchase_unit != sale_unit` can be adjusted/transferred despite `AdjustmentItem` displaying `sale_unit` (`AdjustmentItem.php:97-104`) and `prepareTransferArray.js` (`L9-13`) displaying `purchase_unit`. Meanwhile, `transfers/ProductModal.js:239-247` displays an active `"Purchase Unit"` selector (triggered because `prepareTransferArray` omits `newItem`, so `singleProduct.newItem !== ""` is `true` in `TransfersTable.js:41`), whose selection is silently dropped by `TransferRepository`. | `app/Repositories/AdjustmentRepository.php`; `app/Repositories/TransferRepository.php`; `app/Services/StockMovementService.php:461-521`; `app/Models/AdjustmentItem.php:97-104`; `resources/pos/src/shared/components/transfers/TransfersTable.js:40-43`; `ProductModal.js:239-247` |
| **F-09** | **MEDIUM** | **`StockMovementService::increase()` Relies on `Auth::user()` for `ManageStock.tenant_id`:** While `recordMovement()` resolves `tenant_id` via explicit parameter -> `Auth::user()?->tenant_id` -> `Warehouse::withoutGlobalScope('tenant')`, `StockMovementService::increase()` (`L103-107`) calls `ManageStock::create([...])` without passing `tenant_id`. Under `Multitenantable::saving()`, if `SUPER_ADMIN` (`tenant_id = null`) or a non-auth job creates a new destination `ManageStock` row, `manage_stocks.tenant_id` stays `NULL` (or takes the wrong tenant), hiding stock from `Multitenantable`-scoped queries. | `app/Services/StockMovementService.php:103-107, 434-437`; `app/Traits/Multitenantable.php:18-22` |
| **F-10** | **MEDIUM** | **Index Filter Gaps (`AdjustmentAPIController::index`, `TransferAPIController::index`):** `TransferAPIController::index()` (`L38-40`) filters only `status` (no `from_warehouse_id` / `to_warehouse_id` filter) and uses capitalized `$transfers->Where(...)`; `AdjustmentAPIController::index()` (`L36-42`) mutates `$this->adjustmentRepository` filter state without resetting criteria explicitly. *(Both remain tenant-isolated via `Multitenantable`.)* | `app/Http/Controllers/API/AdjustmentAPIController.php:32-47`; `app/Http/Controllers/API/TransferAPIController.php:32-47` |
| **F-11** | **LOW** | **Super Admin Missing Cross-Tenant Consistency Check on Adjustment/Transfer Entities:** `TenantExists` (`L37`) exempts `Role::SUPER_ADMIN`. If a Super Admin submits warehouses and products from different tenants in a single adjustment or transfer, neither `AdjustmentRepository` nor `TransferRepository` asserts matching `tenant_id` across `from_warehouse`, `to_warehouse`, and line `product_id`s. | `app/Rules/TenantExists.php:37-45`; `app/Repositories/AdjustmentRepository.php`; `app/Repositories/TransferRepository.php` |

### D. Frontend Findings (Adjustments & Transfers)

| ID | Severity | Finding & Impact | Exact Source Evidence |
|---|---|---|---|
| **F-12** | **HIGH** | **Reducer Crashes on Direct Edit/Create (`TypeError: state.map is not a function`):** Both `adjustMentReducer.js` (`L3-15`) and `transfersReducer.js` (`L3-15`) share a single `state` between list arrays (`FETCH_*`) and single resource objects (`FETCH_ADJUSTMENT`, `FETCH_TRANSFER`, `ADD_*`, initial `{}`). Navigating directly to `/app/user/adjustments/:id` or `/app/user/transfers/:id` sets `state` to an object `{type, id, attributes}`; saving calls `EDIT_*`, executing `state.map(...)` on a non-array object and throwing an unhandled `TypeError`. | `resources/pos/src/store/reducers/adjustMentReducer.js:3-17`; `resources/pos/src/store/reducers/transfersReducer.js:3-17` |
| **F-13** | **HIGH** | **Uncaught UI Crashes & Server/UI Calculation Divergence (`TransferForm`, `AdjustmentTableBody`, `transfers/ProductModal`):** (1) `TransferForm.js:120` references undeclared `error['date']` inside `let errorss = {};`, throwing `ReferenceError: error is not defined` if date is empty. (2) `AdjustmentTableBody.js:47, 70, 111` reads `pro.attributes.stock.quantity` without null check; because `AdjustmentForm` passes `isAllProducts={true}`, selecting a product with no `ManageStock` row (`stock: null`) and editing quantity, clicking `+`, or switching method throws `TypeError: Cannot read properties of null (reading 'quantity')` (and `Math.min(undefined, ...)` yields `NaN`). (3) `transfers/ProductModal.js:148-159` updates `newProduct.product_cost` and `net_unit_cost` when editing unit cost, **never updating `product_price` or `net_unit_price`** read by `TransferRepository::calculationTransferItems()`, causing UI totals and server-calculated DB totals to diverge. | `resources/pos/src/components/transfers/TransferForm.js:116-120`; `resources/pos/src/shared/components/adjustments/AdjustmentTableBody.js:45-77, 109-120`; `resources/pos/src/shared/components/transfers/ProductModal.js:147-166` |
| **F-14** | **HIGH** | **Optimistic Delete Modals & Non-Awaitable / Broken-Loading Redux Thunks:** Mirroring the pre-Batch-3B-1 return bugs: `DeleteSaleAdjustMents.js:10-13` and `DeleteTransfer.js:10-13` close `DeleteModel` immediately without awaiting deletion or passing `isDeleting`, hiding backend `422` reversal errors ("insufficient stock available to reverse") behind a closed modal and permitting double clicks. `fetchAdjustments`, `fetchAdjustment`, `fetchTransfers`, `fetchTransfer` omit `dispatch(setLoading(false))` in `.catch()` (infinite loading spinner on API failure). `fetchTransfers`, `addTransfer`, `fetchTransfer`, `deletetransfer` do not `await`/`return` promises. `editTransfer` (`transfersAction.js:132`) shows wrong toast key `"sale.success.edit.message"`. | `resources/pos/src/components/adjustments/DeleteSaleAdjustMents.js:10-18`; `resources/pos/src/components/transfers/DeleteTransfer.js:10-19`; `resources/pos/src/store/action/adjustMentAction.js:16-87, 149-172`; `resources/pos/src/store/action/transfersAction.js:15-181` |
| **F-15** | **MEDIUM** | **In-Place Mutations, Missing Upper Stock Bound, & Controlled Form Defects:** (1) `TransfersTable.js:67, 81` (`item.quantity++ + 1`, `item.quantity-- - 1`), `AdjustmentTableBody.js:117, 119` (`item.quantity++`), and `transfers/ProductModal.js:147-166` (`newProduct = product; ...`) mutate React state in place. `AdjustmentTableBody.js:106-125` unexpectedly increments quantity when switching Adjustment Type (`onMethodChange`). (2) `TransfersTable.js` lacks a source-warehouse stock upper bound on `+` or input change. (3) `TransferForm.js:398, 405` passes only `defaultValue` (not `value`) to Status `ReactSelect`, omits `value={transferValue.notes}` on `<textarea name='notes'>` (hiding existing notes in Edit Transfer), omits `key` on `<TransfersTable>` (`L318`), and does not validate `tax_rate`, `discount`, `shipping`, or `quantity <= 0 / NaN`. (4) `AdjustmentForm.js` calls `setErrors("")` (`L117, 124`), renders no `notes` input despite sending `note`, checks only `quantity === 0` (`L83`), and `AdjustmentTableBody.js:215-219` puts `onClick` on `<FontAwesomeIcon>` instead of `<button type="button">`. (5) `EditTransfer.js:49, 64` reads nonexistent `item.short_name` and `item.sale_unit` from `TransferItem`. (6) `ProductModal.js:47` calls `.toFixed(2)` on string `netUnitCost`, crashing if reopened/edited as a string. | `TransfersTable.js:63-108, 173`; `AdjustmentTableBody.js:98-126, 215-219`; `transfers/ProductModal.js:47, 147-166`; `TransferForm.js:118-140, 318, 395-408`; `AdjustmentForm.js:83, 117, 124, 133`; `EditTransfer.js:49, 64` |

---

## 5. Regression & Architecture Coverage Check (Scope C)

- **All Stock Mutation Paths Checked:** Across `app/`, every runtime write to `manage_stocks.quantity` goes through `StockMovementService` (`AdjustmentRepository`, `TransferRepository`, `SaleRepository`, `PurchaseRepository`, `SaleReturnRepository`, `PurchaseReturnRepository`, `ProductRepository::storeProduct`, `ProductImport::collection`). Only demo seeders (`FreshMartDemoSeeder`, `NorthStarUsaThreeStoreSeeder`, `ExistingAdminThreeStoreGrocerySeeder`) write `ManageStock` directly during seeding.
- **Database Movement Invariant Check (Read-Only):**
  - `digital_inventory_pos`: `NEGATIVE_STOCK_COUNT=0`, `MOVEMENT_INVARIANT_MISMATCH=0`, `ADJUSTMENTS_COUNT=19` (`19` items), `TRANSFERS_COUNT=19` (`19` items; statuses: `7` Completed, `6` Sent, `6` Pending), `NON_COMPLETED_TRANSFERS_WITH_MOVEMENTS=15`, `ROW_3234` verified untouched.
- **Compatibility with C2 Batch 1–3:** Fixing Adjustments and Transfers requires zero schema changes for Batch 4A core protections (note: if product `note` persistence on `adjustments` is desired, `adjustments` table currently lacks a `note` column — defer any schema change unless authorized separately, or remove dead `note` UI state on `AdjustmentForm`).

---

## 6. Existing Test Coverage & Gaps

### Existing Tests Found
- **Backend Feature Tests:**
  - `tests/Feature/PhaseC2EmergencyBatch1Test.php`:
    - `test_e2_transfer_reversal_blocked_when_destination_stock_consumed_and_valid_reversal_works` (`L488-590`)
    - `test_e3_e4_stock_movement_service_atomic_rollback_and_no_silent_clamping` (`L593+`)
    - `test_e4_adjustment_negative_stock_and_delete_rollback_protection` (`L798-839`)
    - `test_e7_cross_tenant_transfer_product_and_warehouse_rejected` (`L842-903`)
  - `tests/Feature/FreshMartPostQaRemediationTest.php`:
    - `test_phase1_cross_tenant_destination_warehouse_transfer_is_rejected` (`L186-233`)
    - `test_phase3_stock_movements_logged_for_adjustment_transfer_and_sale_return` (`L293-375`)
  - `tests/Feature/SecurityAndPosAuditTest.php`:
    - `test_stock_transfer_blocks_same_warehouse_and_moves_stock_between_warehouses` (`L357-413`)
  - `tests/Feature/PhaseC2Batch2PurchasingIntegrityTest.php`:
    - `test_c216_product_main_product_and_warehouse_delete_protects_audit_history` (`L353+`)
- **Frontend Jest Tests:**
  - **ZERO Jest tests** cover Adjustments or Transfers (`resources/pos/src/__tests__/phaseC2Batch3B1Core.test.js` mentions `TransferForm` only in a calculation comment at `L98`).

### Critical Missing Tests
1. **Backend:** Transfer status lifecycle (`Pending` / `Sent` / `Completed` create, status transitions on update, delete of `Pending`/`Sent` vs `Completed`); multi-item update lock ordering (`TransferRepository::updateTransfer`, `AdjustmentRepository::updateAdjustmentItems` with removed items and duplicate child IDs); transfer server-side pricing/validation (`negative discount`, omitted nullable `discount`/`tax_rate`/`shipping`, invalid `status`/`tax_type`/`discount_type`, client `product_price` spoofing); granular RBAC (`edit_*`/`delete_*`/`create_*` enforcement on API endpoints); `assertSupportedUnitParity` rejection for mismatched-unit products on adjustments & transfers; `ManageStock.tenant_id` resolution when `SUPER_ADMIN` creates destination stock; Super Admin cross-tenant consistency rejection.
2. **Frontend (Jest):** `adjustMentReducer` & `transfersReducer` direct-route `EDIT_*`/`DELETE_*` state safety; `DeleteSaleAdjustMents` & `DeleteTransfer` keeping modal open on `422` and locking `isDeleting`; `TransferForm` empty-date validation + `tax_rate`/`discount`/`shipping`/`qty` validation + `notes` controlled value; `transfers/ProductModal` updating `product_price`/`net_unit_price` cleanly without mutating props; `AdjustmentTableBody` null-stock (`stock: null`) handling and method-switch behavior without incrementing `quantity` or mutating state.
3. **Browser E2E (Disposable DB Only, Pending Authorization):** Concurrent multi-item transfer/adjustment updates, Chrome E2E across Create/Edit/Delete for both Adjustments and Transfers, and UI-vs-DB movement verification.

---

## 7. Potential Risks Requiring Runtime Verification

1. **Transfer Status Semantics Product Rule Alignment:** Historical `FreshMartDemoSeeder` records show `COMPLETED (1)` moving both warehouses, `SENT (2)` moving `transfer_out` only (`27, 30, 33`), and `PENDING (3)` having `0` movements (`28, 31, 34`), whereas `NorthStarUsaThreeStoreSeeder` / `ExistingAdminThreeStoreGrocerySeeder` (`61..69`) recorded both `transfer_out` and `transfer_in` for statuses `1, 2, 3`. Before implementing status-gated stock transitions in Batch 4A, confirm the intended transition rule for legacy `Pending`/`Sent` rows (e.g., use `StockMovementService::hasRecordedMovement()` / movement existence reconciliation on update/delete so legacy data remains reversible without phantom stock).
2. **`TransferForm` `ProductModal` Unit Cost vs Product Price Intent:** Confirm whether warehouse Transfers are valued at `product_cost` (with `ProductModal` disabled or updating `product_price` server-authoritatively/validated) vs editable transfer unit price (`product_price`) matching `TransferRepository::calculationTransferItems()`.

---

## 8. Recommended Implementation Batches

1. **Batch 4A — Backend Adjustment & Transfer Integrity, Concurrency & RBAC (PHP + Feature Tests)**
   - Enforce transfer `status` lifecycle & movement-aware reconciliation/reversal (using `hasRecordedMovement()` for safe legacy compatibility).
   - Add upfront `lockStockRows()` covering all added/kept/removed/existing items in `TransferRepository::updateTransfer()` and `AdjustmentRepository::updateAdjustmentItems()`.
   - Reject duplicate `adjustment_item_id` / `transfer_item_id` (and enforce FormRequest `distinct`/`integer` rules).
   - Harden `TransferRepository` pricing/validation (`?? 0` defaults, non-negative `product_price`/`discount`/`shipping`, valid `status in:1,2,3`, `tax_type in:1,2`, `discount_type in:1,2`, `'note'` rule fix, server-authoritative or bounded `product_price`).
   - Enforce granular route middleware (`view_*`/`create_*`/`edit_*`/`delete_*` with `manage_*` compatibility where applicable) and include granular permissions in `PlanFeatureService`.
   - Call `$stockService->assertSupportedUnitParity($product, null)` in both repositories and pass resolved `tenant_id` explicitly to `ManageStock::create()` in `StockMovementService::increase()`; verify same-tenant integrity for `SUPER_ADMIN`.
   - Add comprehensive PHPUnit Feature tests (run strictly in an isolated test/disposable DB after `phpunit.xml`/env verification).
2. **Batch 4B — Frontend Adjustment & Transfer Fixes, Redux/Delete Parity & Jest Suite**
   - Fix `adjustMentReducer.js` and `transfersReducer.js` to guard `Array.isArray(state)` cleanly on `EDIT_*` / `DELETE_*` (mirroring Batch 3B-1).
   - Make `adjustMentAction` & `transfersAction` awaitable with `.catch()` `setLoading(false)` resets, fix `editTransfer` toast key, and update `DeleteSaleAdjustMents` / `DeleteTransfer` to await thunks and keep `DeleteModel` open on failure with `isDeleting` lock.
   - Fix `TransferForm.js` (`errorss['date']`, numeric/qty/tax/discount/shipping validation, controlled `status` `value` & `notes` `value`, `<TransfersTable key={...}>`), `TransfersTable.js` (remove `++`/`--` mutations, enforce source stock max), `transfers/ProductModal.js` (update `product_price`/`net_unit_price` cleanly without mutation, guard `.toFixed(2)` and unit display), `EditTransfer.js` (`short_name` / unit fallback), `AdjustmentForm.js` (`setErrors({})`, `qty <= 0` validation), and `AdjustmentTableBody.js` (`stock === null` guard, remove `item.quantity++` in `onMethodChange`, `<button type="button">` delete handler, unique keys).
   - Add focused Jest unit/integration tests covering all fixed Adjustment & Transfer components/actions/reducers.
3. **Batch 4C — Isolated Disposable-DB Verification & Chrome E2E QA**
   - Strictly after 4A + 4B approval, clone `digital_inventory_pos` into a disposable database and execute end-to-end Chrome + API + concurrency verification for Adjustments and Transfers, preserving `digital_inventory_pos` and `stock_movements.id = 3234`.

---

## 9. Read-Only Verification Evidence Executed in This Audit

- Source inspection of all Adjustment, Transfer, `StockMovementService`, `TenantExists`, `PlanFeatureService`, `ProductImport`, `routes/api.php`, `Product`/`Warehouse` delete controllers, migrations, Redux actions/reducers, and existing test suites listed in Section 2.
- Read-only `SELECT` integrity check on `digital_inventory_pos`:
  ```text
  DB=digital_inventory_pos
  NEGATIVE_STOCK_COUNT=0
  MOVEMENT_INVARIANT_MISMATCH=0
  ADJUSTMENTS_COUNT=19, ITEMS=19
  TRANSFERS_COUNT=19, ITEMS=19
  TRANSFER_BY_STATUS=[{"status":1,"cnt":7},{"status":2,"cnt":6},{"status":3,"cnt":6}]
  MOVEMENTS_BY_TYPE=[{"type":"adjustment","cnt":9},{"type":"adjustment_add","cnt":3},{"type":"adjustment_sub","cnt":6},{"type":"manual","cnt":1},{"type":"opening_stock","cnt":933},{"type":"purchase","cnt":223},{"type":"purchase_return","cnt":3},{"type":"sale","cnt":638},{"type":"sale_return","cnt":12},{"type":"transfer_in","cnt":12},{"type":"transfer_out","cnt":15}]
  NON_COMPLETED_TRANSFERS_WITH_MOVEMENTS=15
  ROW_3234={"id":3234,"tenant_id":"f58e82d5-2dd0-460a-be33-2a6b8cda9ad1","warehouse_id":1,"product_id":1369,"type":"sale","quantity_change":-1,"quantity_before":54,"quantity_after":53,"unit_cost":8.99,"reference_type":"App\\Models\\Sale","reference_id":546,"note":null,"user_id":2,"created_at":"2026-11-24 16:07:04","updated_at":"2026-11-24 16:07:04"}
  ```
