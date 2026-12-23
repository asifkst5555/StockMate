# StockMate — Global Data Lifecycle & Transaction Correction Engine
## 1. Current State Audit (`DATA_LIFECYCLE_CURRENT_STATE_AUDIT.md`)

**Audit Date:** 2026-12-23  
**Scope:** Read-only architecture and code audit of `/Users/macminim4/Projects/StockMate` (Laravel backend + React POS frontend).  
**Safety Posture:** Zero source code, database, migration, or `.env` modifications performed.

---

### 1. Executive Summary

StockMate currently exhibits a **split-maturity lifecycle architecture**:
- **Recent domains** (`PurchasePaymentService` / `SupplierLedgerService`, `StockMovementService`, `InventoryCostingService`, `PlanAPIController::destroy`, `RoleAPIController::destroy`, and `ImportLineageService`) implement strong row-level locking (`lockForUpdate()`), compensating reversals (`PurchasePayment::ENTRY_REVERSAL`, `PurchasePaymentAllocation::TYPE_REVERSAL`), immutable audit logs (`rbac_audit_logs`, `subscription_audit_logs`, `saas_entitlement_audit_logs`), and structured 422 responses.
- **Core master and transactional domains** (`Product` / `MainProduct`, `Customer`, `Sale`, `SaleReturn`, `SalesPayment`, `Purchase`, `PurchaseReturn`, `Adjustment`, `Transfer`, `Expense`, `Quotation`, `Hold`, `Warehouse`, `User`, `Store`) still rely on **hard SQL `DELETE`** (`Model::delete()` / `Repository::delete()`), **zero `SoftDeletes`** (`deleted_at` does not exist on any model in `app/Models/`), and **legacy `ON DELETE CASCADE` foreign keys** created in 2022–2023 migrations.

As a result, StockMate faces severe data-integrity, financial-reporting, and UX risks whenever users attempt to correct mistakes or clean up records.

---

### 2. Platform-Wide Structural Findings

1. **Zero Soft Deletes Anywhere (`SoftDeletes` = 0 models)**
   - A repository-wide scan of `app/Models/` and `database/migrations/` confirms **no model uses `Illuminate\Database\Eloquent\SoftDeletes`** and **no table has a `deleted_at` column**.
   - Every deletion is either blocked with an error or executes a permanent `DELETE FROM ...` row removal.

2. **Dangerous `ON DELETE CASCADE` Foreign Keys on Historical & Financial Tables**
   - Legacy migrations define `onDelete('cascade')` on parent-child and master-transaction foreign keys:
     - `customers` → `sales`, `sales_return`, `quotations`, `holds`
     - `warehouses` → `sales`, `purchases`, `sales_return`, `purchases_return`, `adjustments`, `transfers`, `expenses`, `quotations`, `holds`, `manage_stocks`, `stock_movements`
     - `products` → `sale_items`, `purchase_items`, `sale_return_items`, `purchases_return_items`, `adjustment_items`, `transfer_items`, `quotation_items`, `hold_items`, `manage_stocks`, `stock_movements`, `variation_products`, `coupon_product`, `store_pos_product_orders`
     - `product_categories` / `brands` → `products` (`onDelete('cascade')`!)
     - `expense_categories` → `expenses` (`onDelete('cascade')`!)
     - `sales` → `sale_items`, `sales_payments`, `sales_return`
     - `purchases` → `purchase_items`, `purchases_return` (whereas `purchase_payment_allocations` uses `restrictOnDelete()`)
     - `users` → `sales` (`user_id`), `pos_register`, `stores`
     - `tenants` → nearly all tenant-scoped tables (`onDelete('cascade')`)
   - **Critical Risk:** If an application-level guard is missing or bypassed (e.g., `CustomerAPIController::destroy`, `StoreRepository::deleteStore`, `AdminAPIController::destroy`), MySQL silently cascades and erases historical invoices, line items, payments, and stock ledger rows.

3. **Transaction Deletion Erases Document Headers While Leaving Orphan Ledger References**
   - `SaleAPIController::destroy`, `PurchaseAPIController::destroy`, `SaleReturnAPIController::destroy`, `PurchaseReturnAPIController::destroy`, `TransferAPIController::destroy`, and `AdjustmentAPIController::destroy` all create compensating `StockMovement` rows (`sale_delete_reversal`, `purchase_delete_reversal`, etc.) and then **hard-delete the parent document**.
   - Consequences:
     - `stock_movements.reference_id` points to a deleted `Sale`/`Purchase`/`Transfer`/`Adjustment` primary key (dangling polymorphic reference).
     - `InventoryCostLayer` creates new `sale_delete_reversal` / `purchase_return_delete_reversal` layers, while the originating `Sale`/`Purchase` disappears from reports and invoice lists.
     - Closed `POSRegister` shift snapshots (`total_sale`, `total_return`, `total_amount` in `pos_register`) become permanently inconsistent with live `sales` sums.
     - `ProfitCalculationService` reports silently shift backward in time whenever a `Sale`, `Purchase`, `Expense`, or `SalesPayment` is deleted.

4. **No Document State Machine for `Void` / `Reversed` / `Draft` vs `Posted`**
   - Documents have operational statuses (`Sale::COMPLETED=1, PENDING=2, ORDERED=3`; `Purchase::RECEIVED=1, PENDING=2, ORDERED=3`; `Transfer::COMPLETED=1, SENT=2, PENDING=3`; `SaleReturn::RECEIVED=1, PENDING=2`; `PurchaseReturn::COMPLETED=1, PENDING=2`), **but no `VOIDED`, `REVERSED`, or `CANCELLED` lifecycle state**.
   - Even `PENDING` or `ORDERED` documents have no formal `cancel/void` transition separate from `DELETE`.

5. **Inconsistent `Archive` vs `Delete` Support**
   - **Only `Product` (child SKU), `Role`, `Warehouse`, `Plan`, `Taxes`, `PaymentMethod`, `Store`, `User`, `SaasModule`, `SaasFeature`** have an `is_active` / `status` / `archived_at` toggle.
   - `MainProduct` itself has **no `is_active` or `archived_at` column** — only child `products` rows have `is_active` + `archived_at` (`2026_12_04_040000_add_status_to_products_table.php`), and `MainProductAPIController::index` does **not** filter by archived state.
   - `Customer`, `Supplier`, `ProductCategory`, `Brand`, `Unit`, `BaseUnit`, `Variation`, `ExpenseCategory` have **zero archive/deactivate capability**.

6. **Cross-Tenant `canDelete()` Gap in `app/helpers.php`**
   - `canDelete(array $models, string $columnName, int $id): bool` runs `$model::where($columnName, $id)->exists()`.
   - For models using `Multitenantable` (`SaleItem` does **not** use `Multitenantable`; `PurchaseItem` does **not** use `Multitenantable`; `AdjustmentItem`, `TransferItem`, `QuotationItem`, `HoldItem`, `SaleReturnItem`, `PurchaseReturnItem` do **not** use `Multitenantable`), `canDelete()` relies on integer auto-increment IDs not colliding — unless a Super Admin or console/queue context has no `Auth::user()` or `tenant_id` scope is inactive, in which case it is unscoped.

7. **Fragmented Audit Logging**
   - Audit tables exist only for specific subsystems:
     - `rbac_audit_logs` (`RbacAuditService`)
     - `subscription_audit_logs` (`SubscriptionAuditService`)
     - `saas_entitlement_audit_logs` (`ModuleRegistryService`)
     - `payment_recovery_audits` / `payment_lifecycle_events`
     - `store_restore_audits` / `system_restore_audits`
   - **No centralized audit log exists** for product deletes/archives, sale/purchase voids or edits, stock adjustments, transfers, customer/supplier mutations, expense deletions, or user deletions.

---

### 3. Module-by-Module Current State Audit

#### 3.1 Products & Variations (`MainProduct`, `Product`, `Variation`, `VariationType`, `VariationProduct`)
- **Controllers:** `MainProductAPIController`, `ProductAPIController`, `VariationAPIController`.
- **Who can delete:** `permission:delete_products` (and `plan_feature:inventory_management`). Only `superadmin`, `admin`, and `system_preset_admin` hold `delete_products`. `VariationAPIController::destroy` requires `delete_variations|manage_variations`.
- **Delete guards:**
  - `MainProductAPIController::destroy`: Checks `PurchaseItem` (tenant-scoped), `SaleItem`, `PurchaseReturnItem`, `SaleReturnItem`, `AdjustmentItem`, `TransferItem`, `QuotationItem`, `HoldItem`, `StockMovement`, and `ManageStock::where('quantity', '>', 0)`.
  - `ProductAPIController::destroy`: Same checks + blocks deleting last variation of a `VARIATION_PRODUCT`.
- **Weaknesses / Bugs Found:**
  1. **Negative stock blind spot:** Checks `ManageStock::where('quantity', '>', 0)` instead of `!= 0`. A SKU with negative stock (`< 0`) could pass the stock check.
  2. **Missing `InventoryCostLayer` & `CouponCode` (`coupon_product`) & `StorePosProductOrder` checks:** `InventoryCostLayer` is not in `$linkedItemModels`.
  3. **Orphan `MainProduct` risk:** Calling `DELETE /api/products/{id}` on a `SINGLE_PRODUCT` deletes `Product` + `VariationProduct` without deleting its parent `MainProduct` (leaving an empty `MainProduct` with 0 child `products`).
  4. **Archive asymmetry:** `PATCH /api/products/{product}/archive` (`toggleVariationArchive`) and `POST /api/products/bulk-variation-status` (`bulkVariationStatus`) exist only for child `Product` rows, gated under `edit_products|manage_products`. `MainProduct` cannot be archived as a whole, and `MainProductAPIController::index` still returns products whose variations are all archived.
  5. **`bulkVariationStatus` bypasses row-level checks:** Runs `Product::whereIn('id', $ids)->update(...)` in bulk without validating individual records or active holds/quotations.
  6. **Error UX:** Returns generic `__('messages.error.product_cant_deleted')` without telling the user *why* (e.g., "Used in 14 sales, 3 purchases, and has 12 units in stock") or offering a one-click **Archive instead** flow.

#### 3.2 Purchases & Purchase Items (`Purchase`, `PurchaseItem`)
- **Controller / Repo:** `PurchaseAPIController`, `PurchaseRepository`.
- **Who can delete:** `permission:delete_purchase|manage_purchase` + `plan_feature:inventory_management`.
- **Current behavior:**
  - `PurchaseAPIController::destroy` locks supplier + eligible `RECEIVED` purchases + target purchase, blocks if `PurchaseReturn` is linked (`purchase_id`), blocks if unlinked supplier+warehouse return pool would exceed remaining received purchases, reverses stock via `StockMovementService::reverse` (only if `status === RECEIVED`), reverses `InventoryCostLayer` (`reverseSourceLayers`), calls `PurchasePaymentService::guardAndDetachPurchaseOnDelete` (blocks if active posted `PurchasePaymentAllocation` exists; otherwise sets `purchase_id = null` and tags notes on historical/reversed allocations), and **hard-deletes** the `Purchase` (cascading `purchase_items`).
- **Weaknesses:**
  1. **Hard-delete destroys financial document history:** Even when allowed, `Purchase` and `PurchaseItem` are permanently erased, breaking `stock_movements` (`reference_id`), `inventory_cost_layers` references, and historical purchase reports.
  2. **FIFO layer erasure on delete:** `reverseSourceLayers(Purchase::class, $purchase->id)` executes `$deleteQuery->delete()` on `inventory_cost_layers` even if some quantity from that purchase layer was already consumed by a `Sale`! That means `StockMovementService::reverse` blocks only if current warehouse total stock `< qty`, NOT if other purchases topped up stock after a sale already consumed this specific purchase's cost layer.
  3. **In-place mutation on `updatePurchase`:** Allows editing quantities, prices, items, and status (`RECEIVED` ↔ `PENDING`/`ORDERED`) on an already-posted purchase without an immutable revision/correction trail.

#### 3.3 Sales & Sale Items (`Sale`, `SaleItem`)
- **Controller / Repo:** `SaleAPIController`, `SaleRepository`.
- **Who can delete:** `permission:delete_sale|manage_sale` + `plan_feature:pos_management`.
- **Current behavior:**
  - `SaleAPIController::destroy` locks `Sale`, blocks if `SaleReturn::where('sale_id', $sale->id)->exists()`, locks `ManageStock`, restores `InventoryCostLayer` (`restoreLayer` using `saleItem->product_cost`), reverses stock via `StockMovementService::reverse('sale_delete_reversal')`, deletes barcode PNG, **hard-deletes `Sale`**, and sends a notification.
- **Weaknesses:**
  1. **Silent cascade erasure of `sales_payments`:** `sales_payments.sale_id` has `onDelete('cascade')`. `SaleAPIController::destroy` **never checks `SalesPayment`**, never records a payment reversal/refund, and silently wipes out all payment records!
  2. **No `PENDING` vs `COMPLETED` distinction:** Even a `COMPLETED` paid POS sale can be hard-deleted with no reason code, no void status, and no maker-checker approval.
  3. **`POSRegister` shift desynchronization:** Deleting a sale during or after a POS shift corrupts `pos_register` shift totals (`total_sale`, `total_amount`) because `pos_register` has no foreign key or void-aware exclusion.
  4. **Quotation flag left stale:** If a `Sale` was created from a `Quotation` (`quotation.is_sale_created = true`), deleting the `Sale` does not reset or link back to the `Quotation`.
  5. **In-place `updateSale`:** Allows editing customer, warehouse, items, prices, and payments (`SalesPayment::whereNotIn('id', ...)->delete()`) on a completed invoice without immutable correction history. Also, changing `warehouse_id` on `updateSale` restores/deducts against the *new* `$input['warehouse_id']` rather than the original `$sale->warehouse_id`!

#### 3.4 Sales Returns & Purchase Returns (`SaleReturn`, `SaleReturnItem`, `PurchaseReturn`, `PurchaseReturnItem`)
- **Controllers / Repos:** `SaleReturnAPIController`, `SaleReturnRepository`, `PurchaseReturnAPIController`, `PurchaseReturnRepository`.
- **Who can delete:** `delete_sale_return|manage_sale_return` / `delete_purchase_return|manage_purchase_return`.
- **Current behavior:**
  - Both check `status === RECEIVED/COMPLETED`, reverse `ManageStock` and `InventoryCostLayer`, update parent `Sale.is_return` / `Purchase.is_return`, reverse supplier ledger return credit (`PurchasePaymentService::guardAndReverseReturnSettlementForMutation`), and **hard-delete** the return document.
- **Weaknesses:**
  1. **Hard-delete removes credit/refund audit trail** for `SaleReturn` (customer refund amounts in `sales_return.paid_amount` vanish without a refund reversal entry, corrupting `POSRegister` historical cash calculations).
  2. `PurchaseReturnAPIController::destroy` leaves compensating `PurchasePayment` / `PurchasePaymentAllocation` reversals pointing to `purchase_return_id = null` with a text tag `[Deleted Return ...]` because the parent `purchases_return` row was deleted.

#### 3.5 Inventory, Warehouse Stock, Adjustments & Transfers (`ManageStock`, `StockMovement`, `InventoryCostLayer`, `Adjustment`, `Transfer`)
- **Controllers / Repos:** `ManageStockAPIController`, `AdjustmentAPIController`, `AdjustmentRepository`, `TransferAPIController`, `TransferRepository`, `StockMovementService`, `InventoryCostingService`.
- **Current behavior:**
  - `ManageStock` has no direct delete endpoint (only updated via `StockMovementService`).
  - `AdjustmentAPIController::destroy` and `TransferAPIController::destroy` carefully reverse stock and FIFO cost layers/snapshots, then **hard-delete** the `Adjustment` or `Transfer` header and items (`onDelete('cascade')`).
- **Weaknesses:**
  1. **Hard-deletion of posted Adjustments and Transfers** removes the very document that `stock_movements.reference_id` and `inventory_cost_layers.source_id` reference!
  2. `Adjustment` has **no status lifecycle** (every adjustment is immediately posted on creation; no Draft / Pending Approval / Posted / Voided states) and **no reason code** (`damage`, `expiry`, `shrinkage`, `count_variance`, `opening_stock`, `correction`).
  3. **Direct warehouse stock import (`applyWarehouseStockImport`)** mutates stock via `StockMovementService` under `create_adjustments`, without a dedicated approval gate.

#### 3.6 Quotations & Holds (`Quotation`, `QuotationItem`, `Hold`, `HoldItem`)
- **Controllers:** `QuotationAPIController`, `HoldAPIController`.
- **Current behavior:**
  - `QuotationAPIController::destroy` hard-deletes any `Quotation` with **zero check** for `is_sale_created` or permission checks beyond route middleware.
  - `HoldAPIController::destroy` hard-deletes any `Hold` inside a transaction (`SaleAPIController::store` also auto-deletes `Hold` when converted to a `Sale`).
- **Weaknesses:**
  - Deleting a converted `Quotation` (`is_sale_created = true`) erases quote-to-sale conversion history.
  - Holds have no audit trail when deleted by a cashier (important for restaurant/retail POS theft prevention: ring up cart, hold, void/delete hold).

#### 3.7 Customers & Suppliers (`Customer`, `Supplier`)
- **Controllers:** `CustomerAPIController`, `SupplierAPIController`.
- **Current behavior:**
  - **CRITICAL DEFECT — `CustomerAPIController::destroy($id)`:** Only checks `getSettingValue('default_customer') == $id`. **Does NOT check `Sale`, `SaleReturn`, `Quotation`, or `Hold`!** Because `sales.customer_id`, `sales_return.customer_id`, `quotations.customer_id`, and `holds.customer_id` all have `ON DELETE CASCADE`, deleting a customer **catastrophically cascades and deletes all historical sales, sale items, sale payments, sale returns, quotations, and holds for that customer** without reversing stock!
  - `SupplierAPIController::destroy($id)`: Checks `canDelete([Purchase, PurchaseReturn, PurchasePayment, PurchasePaymentAllocation], 'supplier_id', $id)` and `opening_balance > 0`. Blocks with 422 if in use. However, does not check `SupplierLedgerExclusion`, and has **no Archive/Deactivate option** for suppliers with historical purchases.

#### 3.8 Expenses & Expense Categories (`Expense`, `ExpenseCategory`)
- **Controllers:** `ExpenseAPIController`, `ExpenseCategoryAPIController`.
- **Current behavior:**
  - `ExpenseAPIController::destroy($id)`: Directly calls `$this->expenseRepository->delete($id)` — immediate hard delete with **zero protection**, **zero status/approval check**, **zero reversal record**, and **zero audit log**.
  - `ExpenseCategoryAPIController::destroy($id)`: Checks `canDelete([Expense::class], 'expense_category_id', $id)`.
- **Weaknesses:**
  - Any user with `delete_expenses` (or `manage_expenses`) can permanently erase historical financial expenses, silently altering historical P&L reports (`ProfitCalculationService`).
  - No `is_active` / archive option on `ExpenseCategory`.

#### 3.9 Master Catalog & Settings (`ProductCategory`, `Brand`, `Unit`, `BaseUnit`, `Taxes`, `PaymentMethod`, `CouponCode`, `Warehouse`, `Store`)
- **`ProductCategoryAPIController::destroy`**: Checks `canDelete([Product::class], 'product_category_id', $id)`. Note: `store_dashboard_categories` and `store_pos_category_orders` have `onDelete('cascade')`. No archive option.
- **`BrandAPIController::destroy`**: Checks `canDelete([Product::class], 'brand_id', $id)`. No archive option.
- **`UnitAPIController::destroy` / `BaseUnitAPIController::destroy`**: `UnitRepository::unitCantDelete` checks `Product`, `PurchaseItem` (excluding `supplier_ledger_exclusions`), `PurchaseReturnItem`, `SaleItem`, `SaleReturnItem`. `BaseUnitRepository::baseUnitCantDelete` checks `Product` and `Unit`. Missing check: `default_base_unit` check exists, but no archive option.
- **`TaxesAPIController::destroy`**: **Zero usage check**; catches `Exception` and erroneously calls `$this->sendSuccess($e->getMessage())` (HTTP 200!).
- **`PaymentMethodAPIController::destroy`**: Checks `sales`, `purchases`, `salesReturn`, `purchasesReturn`, `salesPayments`, **but does NOT check `purchase_payments`** (`pp_payment_method_fk` has `nullOnDelete()`). Also `changeStatus()` blocks *deactivating* a used payment method (`cannot_change_status_used_payment_method`), forcing users to keep obsolete payment methods active forever!
- **`CouponCodeAPIController::destroy`**: Hard-deletes `CouponCode` (`coupon_product` cascades) with no check for usage in historical sales/discounts and no archive option.
- **`WarehouseAPIController::destroy`**: Checks `default_warehouse`, `Sale`, `Purchase`, `SaleReturn`, `PurchaseReturn`, `Adjustment`, `Expense`, `Quotation`, `Hold`, `StockMovement`, `Transfer`, and `ManageStock.quantity > 0` (again misses `quantity < 0` and `InventoryCostLayer`). Supports `toggleStatus` (`status` boolean), which is good, though `pos_enabled` and `status` aren't uniformly enforced across non-POS transfers/purchases.
- **`StoreAPIController::destroy` -> `StoreRepository::deleteStore`**: Checks active store, `UserStore`, and pending `Subscription`. **If those pass, calls `$tenant->forceDelete()` which cascades and erases ALL historical business data for that store!**

#### 3.10 Users, Roles, Super Admin & Subscriptions (`User`, `Role`, `Subscription`, `Plan`, `Transaction`)
- **`UserAPIController::destroy`**: Uses `UserAuthorizationService::assertCanMutateTenantUser` (blocks self-delete, Store Admin deletion by sub-users), then calls `$target->delete()` (hard delete). **Risk:** `sales.user_id` and `pos_register.user_id` have `ON DELETE CASCADE`! Deleting a cashier user **cascades and deletes all their historical `sales` and `pos_register` shifts!**
- **`Sadmin/AdminAPIController::destroy`**: Calls `$tenant->forceDelete()` on every store owned by the Store Admin and then `$user->delete()`. **Catastrophic cascade** across `subscriptions`, `transactions`, `stores`, and all tenant operational tables.
- **`RoleAPIController::destroy`**: Well-protected! Blocks `superadmin`, `admin`, `is_system`, `is_system_preset`, and assigned roles (`model_has_roles`), and writes to `rbac_audit_logs`. However, has **deactivate (`is_active`/`archived_at`) schema columns** (`2026_12_20_000001`), which is great to align with.
- **`Sadmin/PlanAPIController::destroy`**: Well-protected! Blocks deletion if any `Subscription` or `PrivatePlanOffer` references the plan, returning structured 422 JSON with `error_code`, counts, and `can_deactivate: true`.
- **`Sadmin/SubscriptionAPIController`**: Uses `SubscriptionLifecycleService`, `SubscriptionAuditService` (immutable `subscription_audit_logs`), and state transitions (`suspend`, `reactivate`, `cancel`, `extendTrial`, `revokeTrial`, `extendGrace`). No delete endpoint exists on subscriptions (good!).

---

### 4. Summary of Critical Weaknesses

| Severity | Finding | Current Impact |
|---|---|---|
| **P0 — Critical** | `CustomerAPIController::destroy` has no reference guard + `sales.customer_id` has `ON DELETE CASCADE` | Deleting any customer permanently erases all their sales, items, payments, returns, quotations, and holds without reversing stock. |
| **P0 — Critical** | `UserAPIController::destroy` hard-deletes users + `sales.user_id` & `pos_register.user_id` have `ON DELETE CASCADE` | Deleting a cashier/staff user permanently erases all sales and register shifts they created. |
| **P0 — Critical** | `StoreRepository::deleteStore` & `AdminAPIController::destroy` call `$tenant->forceDelete()` | Permanently cascades and destroys all historical financial/inventory records for an entire store/tenant. |
| **P0 — Critical** | `SaleAPIController::destroy` cascades `sales_payments` & corrupts `pos_register` | Paid sales vanish along with payment records; register shift totals become wrong; no void/reversal trail. |
| **P1 — High** | All 6 transaction types (`Sale`, `Purchase`, `SaleReturn`, `PurchaseReturn`, `Transfer`, `Adjustment`) + `Expense` hard-delete posted documents | Breaks `stock_movements.reference_id` integrity, erases historical financial records, and distorts historical P&L reports. |
| **P1 — High** | `PurchaseAPIController::destroy` deletes `inventory_cost_layers` even if partially consumed | Can corrupt FIFO cost history when later sales already consumed from that purchase batch. |
| **P1 — High** | `SaleRepository::updateSale` allows mutating completed invoices and changing `warehouse_id` inconsistently | Modifies posted revenue/COGS in-place without an immutable credit/reversal trail. |
| **P1 — High** | `Product` / `MainProduct` lacks unified archive/restore, misses `InventoryCostLayer` & `< 0` stock checks, and leaves orphan `MainProduct` on single-SKU delete | Users face confusing delete errors (`product_cant_deleted`), archived parent products remain visible, or negative-stock SKUs get deleted. |
| **P2 — Medium** | `TaxesAPIController::destroy` returns `sendSuccess()` on exception; `PaymentMethodAPIController::changeStatus` blocks deactivating used methods | Misleading error handling; obsolete payment methods cannot be retired. |
| **P2 — Medium** | No centralized immutable audit trail or maker-checker approval workflow across operational modules | Impossible to trace who deleted/edited/voided a sale, expense, stock adjustment, or customer, or why. |
