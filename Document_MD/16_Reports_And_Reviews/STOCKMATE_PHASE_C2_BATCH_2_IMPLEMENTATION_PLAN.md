# STOCKMATE — PHASE C2 BATCH 2 IMPLEMENTATION PLAN

**Project:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Plan Date:** `2026-11-25`  
**Baseline Status:** Phase C1 (`8/8` live QA) accepted; C2 Emergency Protections E1–E8 + C2 Batch 1 **PROVISIONALLY ACCEPTED** (`123/123` PHPUnit / `1,130` assertions, `19/19` Jest, `4/4` real multi-process InnoDB concurrency PASS).  
**Planning Mode:** **STRICTLY READ-ONLY** (Zero source, test, migration, `.env`, or database changes made during preparation)

---

## 1. Batch 2 Objectives & Boundaries

C2 Batch 2 closes the remaining **Product creation/import stock gaps (`C2-17`)**, **Product & Warehouse deletion audit-trail erasure (`C2-16`)**, **Supplier RBAC/import/cache integrity (`C2-18`, `C2-28`, `C2-35`, `C2-38`)**, and **Purchase validation residual risks (`C2-33`)** using **code-only changes with zero schema migrations**, while preserving all provisionally accepted Batch 1 and C1 code untouched.

---

## SECTION A — Code-Only Fixes (Implementable Without Migrations)

### A1. Product Creation Stock Status Handling (`C2-17` — Part 1)
- **Target File & Method:** [ProductRepository.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Repositories/ProductRepository.php#L100-L176) (`storeProduct()`)
- **Current Defect:**
  - Line 171 calls `manageStock($purchaseStock['warehouse_id'], $product->id, $purchaseStock['quantity'])` unconditionally even when `purchase_status` is `Purchase::PENDING` (`2`) or `Purchase::ORDERED` (`3`).
  - Logs `type = 'manual'`, `reference_type = null`, `reference_id = null`, `unit_cost = null` instead of `'purchase'` linked to `$purchase->id`.
  - Does not validate `$purchaseStock['quantity'] > 0` or `Warehouse`/`Supplier` active-tenant ownership.
- **Proposed Code-Only Fix:**
  1. Validate `$purchaseStock['quantity'] > 0` via `StockMovementService::assertPositiveQuantity()`.
  2. Verify `$purchaseStock['warehouse_id']` and `$purchaseStock['supplier_id']` resolve under active tenant scope (`Warehouse::whereKey()->first()`, `Supplier::whereKey()->first()`).
  3. Only increment stock when `(int) ($purchase->status ?? Purchase::RECEIVED) === Purchase::RECEIVED`, calling:
     ```php
     app(StockMovementService::class)->increase(
         (int) $purchaseStock['warehouse_id'],
         (int) $product->id,
         (float) $purchaseStock['quantity'],
         'purchase',
         Purchase::class,
         (int) $purchase->id,
         (float) $product->product_cost,
         'Initial product purchase (' . $purchase->reference_code . ')'
     );
     ```
  4. When status is `PENDING` or `ORDERED`, create the `Purchase` and `PurchaseItem` records with **zero** stock increment and **zero** movement row.

### A2. Product Import Stock Status Handling (`C2-17` — Part 2)
- **Target File & Method:** [ProductImport.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Imports/ProductImport.php#L172-L225) (`collection()`)
- **Current Defect:**
  - Line 182 calls `manageStock($warehouse->id, $product->id, $purchaseStock['quantity'])` **before** parsing `$row[17]` (`received` / `ordered` / `pending`) and **before** creating `$purchase` at line 199.
  - Pending/ordered product imports prematurely credit stock and log unlinked `'manual'` movements.
- **Proposed Code-Only Fix:**
  1. Parse `$status` (`received` -> `Purchase::RECEIVED`, `ordered` -> `Purchase::ORDERED`, default -> `Purchase::PENDING`) and create `$purchase` + `PurchaseItem` + `reference_code` **first**.
  2. Validate `(float) $purchaseStock['quantity'] > 0`.
  3. Call `StockMovementService::increase(..., 'purchase', Purchase::class, (int) $purchase->id, (float) $product->product_cost, 'Product import purchase (' . $purchase->reference_code . ')')` **only** when `$status === Purchase::RECEIVED`.
- **Result for `C2-17`:** Eliminates the last 2 direct `manageStock()` callers in `app/`, achieving **100% migration** of all application stock mutation call sites to `StockMovementService`.

### A3. Product, MainProduct & Warehouse Deletion Protection (`C2-16`)
- **Target Files & Methods:**
  - [ProductAPIController.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Http/Controllers/API/ProductAPIController.php#L129-L160) (`destroy()`)
  - [MainProductAPIController.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Http/Controllers/API/MainProductAPIController.php#L175-L213) (`destroy()`)
  - [WarehouseRepository.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Repositories/WarehouseRepository.php#L43-L55) (`warehouseCanDelete()`)
- **Current Defect:**
  - `ProductAPIController::destroy()` and `MainProductAPIController::destroy()` only check `PurchaseItem` and `SaleItem`—omitting `AdjustmentItem`, `TransferItem`, `SaleReturnItem`, `PurchaseReturnItem`, `ManageStock` (non-zero quantity), and `StockMovement`. Deleting such a product triggers DB `ON DELETE CASCADE` on `stock_movements` and permanently erases audit history.
  - `MainProductAPIController::destroy()` (L193–195) returns early inside `DB::beginTransaction()` **without calling `DB::rollBack()`** if variation #2 fails `canDelete` after variation #1 was already deleted!
  - `WarehouseRepository::warehouseCanDelete()` only checks `Sale` and `Purchase`—omitting `Adjustment`, `Transfer` (`from_warehouse_id` & `to_warehouse_id`), `SaleReturn`, `PurchaseReturn`, `ManageStock` (non-zero), and `StockMovement`.
- **Proposed Code-Only Fix:**
  1. Expand product delete checks in both `ProductAPIController::destroy()` and `MainProductAPIController::destroy()` to block deletion if ANY of the following exist for `product_id`:
     - `PurchaseItem`, `SaleItem`, `PurchaseReturnItem`, `SaleReturnItem`, `AdjustmentItem`, `TransferItem`, `StockMovement`, or `ManageStock` with `quantity > 0`.
  2. In `MainProductAPIController::destroy()`: check **all** child `$products` *before* deleting any barcode file or child product, and always `DB::rollBack()` before returning an error response. Also verify `Product::whereKey($id)->firstOrFail()` / `MainProduct::whereKey($id)->firstOrFail()`.
  3. Expand `WarehouseRepository::warehouseCanDelete($id)` to check:
     - `Sale`, `Purchase`, `SaleReturn`, `PurchaseReturn`, `Adjustment`, `StockMovement` (`warehouse_id`), `Transfer` (`from_warehouse_id` OR `to_warehouse_id`), and `ManageStock` (`warehouse_id` with `quantity > 0`).

### A4. Supplier Integrity Follow-Ups (`C2-18`, `C2-28`, `C2-35`)
- **Target Files & Methods:**
  - [routes/api.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/routes/api.php#L217-L221): Move `Route::post('import-suppliers', [SupplierAPIController::class, 'importSuppliers'])` **inside** `Route::middleware('permission:manage_suppliers')`.
  - [SupplierImport.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Imports/SupplierImport.php#L17-L74):
    1. Move `DB::beginTransaction()` / `DB::commit()` **outside** the per-row `foreach` loop so any invalid row rolls back the entire chunk cleanly (zero partial commits).
    2. Replace legacy TLD regex `[a-z]{2,6}` (L31) with `filter_var($email, FILTER_VALIDATE_EMAIL)` (supporting modern TLDs like `.company`, `.digital`).
    3. Relax phone validation from `'numeric'` to a safe phone format rule (`regex:/^[0-9+\-\s().]{6,25}$/`) so valid international numbers are accepted.
    4. Sanitize CSV formula-injection prefixes (`=`, `+`, `-`, `@`, `\t`, `\r`) on string fields (`name`, `country`, `city`, `address`).
  - [SettingAPIController.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Http/Controllers/API/SettingAPIController.php#L93-L98) (`clearCache()`):
    - Prevent tenant users from invoking global `Artisan::call('cache:clear')` (which flushes other tenants' `SaleIdempotencyService` and `PaymentMonitoringService` caches). Restrict global `cache:clear` to Super Admin only (or return `403` for non-Super-Admin / clear only tenant-scoped settings cache keys).

### A5. Purchase Lifecycle Residual Validation Risks (`C2-33`, `C2-38`)
- **Target Files & Methods:**
  - [CreatePurchaseRequest.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Http/Requests/CreatePurchaseRequest.php), [UpdatePurchaseRequest.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Http/Requests/UpdatePurchaseRequest.php)
  - [Purchase.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Models/Purchase.php#L101-L116) & [PurchaseItem.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Models/PurchaseItem.php#L78-L92)
- **Current Residual Risks:**
  - `Purchase::$rules['status']` is `'integer|required'` without `in:1,2,3` (arbitrary integers accepted, bypassing `RECEIVED`/`PENDING`/`ORDERED`).
  - `purchase_items` is not validated as `required|array|min:1`.
  - `PurchaseItem::$rules['product_cost']` allows negative costs (`'nullable|numeric'`).
  - `Purchase::$rules['paid_amount']` / `received_amount` / `discount` / `shipping` / `tax_rate` allow negative values in FormRequest.
- **Proposed Code-Only Fix:**
  - Constrain `status` to `required|integer|in:1,2,3`, `purchase_items` to `required|array|min:1`, `purchase_items.*.product_id` to required + `TenantExists('products')`, `purchase_items.*.quantity` to `required|numeric|gt:0`, `purchase_items.*.product_cost` to `required|numeric|min:0`, and `discount`/`shipping`/`paid_amount`/`received_amount` to `nullable|numeric|min:0`.
  - *(Note: Does NOT touch accepted Batch 1 `PurchaseRepository` lifecycle logic or `StockMovementService`.)*

---

## SECTION B — Changes Requiring Explicit Migration Approval (NOT Included in Batch 2)

Do **not** execute any of the following without separate, explicit migration approval:

| # | Schema Change Required | Finding / Verification Ref | Why Migration Approval Is Required |
|---|---|---|---|
| **M1** | Add `deleted_at` (`SoftDeletes`) or `voided_at` to `sales`, `purchases`, `sales_return`, `purchases_return`, `adjustments`, `transfers` | V2, `C2-02` | Eliminates dangling `(reference_type, reference_id)` pointers in `stock_movements` when transactions are cancelled/deleted. |
| **M2** | Alter `stock_movements` FKs (`product_id`, `warehouse_id`) from `ON DELETE CASCADE` to `ON DELETE RESTRICT` | V2, `C2-16` | Database-level guarantee that audit ledger rows can never be cascade-deleted even by direct SQL or ORM bypass. |
| **M3** | Alter `purchases.supplier_id` & `purchases_return.supplier_id` FKs from `ON DELETE CASCADE` to `ON DELETE RESTRICT` | E1, `C2-07` | Database-level backstop reinforcing `SupplierAPIController::destroy()`. |
| **M4** | Add `CHECK (quantity >= 0)` on `manage_stocks` & migrate `double` -> `DECIMAL(15, 4)` on `manage_stocks` / `stock_movements` | `C2-03`, `C2-32` | Eliminates binary floating-point drift and adds DB-level negative-stock guard. |
| **M5** | Optional `reversed_movement_id` on `stock_movements` | V2 | Links reversal rows directly to the exact original `stock_movements.id`. |

---

## SECTION C — Business Decisions Requiring Clarification

Before scheduling future batches or migrations, please confirm:

1. **`SettingAPIController::clearCache()` Behavior (`C2-35`):** Should `GET /api/cache-clear` be restricted to Super Admin (`403` for Store Admins), or should it remain `200` for Store Admins while only clearing safe tenant-specific caches (never calling global `Artisan::call('cache:clear')`)? *(Recommended: allow `200` no-op/tenant-scoped clear for Store Admins or restrict global `cache:clear` to Super Admin so Store Admin UI doesn't break while protecting cross-tenant idempotency caches.)*
2. **Partial Purchase Receiving (`C2-33`):** Do you want StockMate to stay order-level (`PENDING` / `ORDERED` / `RECEIVED`) or add item-level partial receiving (`purchase_items.received_quantity` — requires migration)?
3. **Supplier Payables Ledger (`C2-38`):** Is scalar `purchases.paid_amount` / `payment_status` sufficient for now, or do you plan a `purchase_payments` child table + `suppliers.opening_balance`?
4. **Historical Residual QA Row (`stock_movements.id = 3234`):** Leave untouched permanently, or approve single-row cleanup in a separate maintenance action?

---

## SECTION D — Work Intentionally Deferred to C2 Batches 3–5

- **C2 Batch 3 (Returns Polish & Defense-in-Depth):**
  - `C2-27`: Fix `SaleReturnAPIController::markAsPaid()` updating `payment_status` instead of `status`.
  - `C2-34`: Move Mail/SMS dispatch in `SaleReturnRepository::storeSaleReturn()` outside the DB transaction (post-commit).
  - `C2-15` (FormRequest layer): Add `TenantExists` on `purchase_id`/`sale_id` in return FormRequests.
  - V4 (Returns): Call `StockMovementService::assertSupportedUnitParity()` in `SaleReturnRepository` and `PurchaseReturnRepository`.
- **C2 Batch 4 (Transfers, Adjustments & Service Hardening):**
  - `C2-14`: Status-driven stock state machine for Transfers (`PENDING` / `SENT` / `COMPLETED`) and Returns.
  - `C2-29`: Aggregate duplicate `product_id` rows in `SaleRepository` before checking `quantity_limit`.
  - `C2-36` (backend): Replace unscoped `exists:` in item model `$rules`.
  - V1 hardening (if separately approved): Assert `DB::transactionLevel() > 0` and warehouse/product tenant match inside `StockMovementService`.
- **C2 Batch 5 (Units, RBAC Routes & Frontend Consistency):**
  - `C2-18` (`base-units`): Apply `permission:manage_units` + `plan_feature:inventory_management` to `base-units` mutations.
  - `C2-19`, `C2-20`, `C2-30`, `C2-39`: `Product`/`MainProduct` unit `TenantExists` rules, `UnitRepository::unitCantDelete()` copy-paste fix, `Product::prepareProducts()` `[1]` -> `['name']` fix, tenant-scoped `unique:products`, `SaleItem` unit relation.
  - `C2-21`–`C2-25`, `C2-31`, `C2-36` (frontend), `C2-41`: Frontend calculation (`calculateCartTotalTaxAmount`, `calculateMainAmounts`, `Product.js` stock sum), immutable quantity controls, `PurchaseForm`/`TransferForm` `errorss['date']` fix, premature modal closes, `isSaving` modal buttons, stuck `isLoading` `.catch()` fixes, `PurchaseReturnForm` `warehouseName`, `TransferForm` controlled fields, `unitsAction` `warehouseActionType`.

---

## 2. Required Automated Tests & Regression Coverage for C2 Batch 2

Create `tests/Feature/PhaseC2Batch2PurchasingIntegrityTest.php` covering:
1. **Product Create (`C2-17`):**
   - `POST /api/products` with `purchase_status = PENDING` or `ORDERED` -> `Purchase` created, `manage_stocks` unchanged (`0`), `0` `'purchase'` movements.
   - `POST /api/products` with `purchase_status = RECEIVED` -> `manage_stocks` incremented once, `StockMovement` logged with `type = 'purchase'`, `reference_type = Purchase::class`, `reference_id = $purchase->id`, `unit_cost = product_cost`.
2. **Product Import (`C2-17`):**
   - Importing a product row with `status = pending` / `ordered` -> `0` stock added.
   - Importing a product row with `status = received` -> stock incremented once with `type = 'purchase'` linked to `Purchase::class`.
3. **Product / MainProduct / Warehouse Deletion Protection (`C2-16`):**
   - Deleting a Product that has an `AdjustmentItem`, `TransferItem`, or `StockMovement` (even with 0 `PurchaseItem`/`SaleItem`) -> rejected; `stock_movements` preserved.
   - Deleting a `MainProduct` where variation #2 has a `StockMovement` -> rejected AND variation #1 is rolled back (not deleted).
   - Deleting a `Warehouse` that has a `Transfer`, `Adjustment`, or `StockMovement` (even with 0 `Sale`/`Purchase`) -> rejected; `stock_movements` preserved.
   - Deleting a clean unused Product / Warehouse -> succeeds.
4. **Supplier Integrity (`C2-18`, `C2-28`, `C2-35`):**
   - `POST /api/import-suppliers` without `manage_suppliers` permission -> `403`.
   - `SupplierImport` with 1 valid row + 1 invalid row -> atomic rollback (`0` rows committed); valid `.company` TLD and `+1-555-0100` phone accepted; CSV formula prefix sanitized.
   - `GET /api/cache-clear` as Store Admin -> does NOT flush another tenant's `SaleIdempotencyService` cache key.
5. **Purchase Validation (`C2-33`):**
   - Invalid `status = 99`, empty `purchase_items = []`, negative `product_cost = -5`, negative `discount = -1` -> rejected with `422`.
6. **Full Regression Suite (Isolated Disposable DB):**
   - PHP lint (`php -l`) on all modified/added files.
   - Full isolated PHPUnit suite (`123` existing tests + new Batch 2 tests — `0` failures, `0` errors).
   - Existing Jest suite (`19/19` PASS).
   - Original `digital_inventory_pos` confirmed 100% unchanged.

---

**Status:** Plan complete. Zero files modified, zero migrations executed, zero implementation started. Stopping here and waiting for your explicit approval before beginning C2 Batch 2.
