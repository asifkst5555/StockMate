# StockMate — Global Data Lifecycle & Transaction Correction Engine
## 2. Database Dependency Map (`DATABASE_DEPENDENCY_MAP.md`)

**Audit Date:** 2026-12-23  
**Scope:** Complete mapping of tables, foreign keys, `ON DELETE` rules, soft-delete posture, tenant/store isolation, stock ledger dependencies, and financial ledger dependencies across StockMate migrations and models.

---

### 1. Cross-Cutting Database Findings

1. **Soft Deletes (`deleted_at`):** **0 tables** currently implement `softDeletes()`.
2. **Tenant Isolation (`tenant_id`):**
   - Multi-tenant business tables carry `tenant_id` (`string`, referencing `tenants.id` with `ON UPDATE CASCADE ON DELETE CASCADE`), enforced at runtime via `BelongsToTenant` and `Multitenantable` (`app/Traits/Multitenantable.php`).
   - **Store-level isolation (`store_id`):** `stores` links `user_id` (owner) and `tenant_id`. `warehouses` has `store_id -> stores.id` with `ON DELETE RESTRICT` (`2026_12_05_190000`). Most operational tables (`sales`, `purchases`, `products`, `customers`, `suppliers`, `stock_movements`) isolate by `tenant_id` (where 1 `Store` = 1 `MultiTenant` `tenant_id`), while newer tables (`report_templates`, `import_jobs`, `export_jobs`, `store_pos_*_orders`, `roles`) carry both `tenant_id` and `store_id`.
3. **High-Risk `ON DELETE CASCADE` Graph:**
   - Nearly all 2022–2023 migrations used `onDelete('cascade')` on business foreign keys instead of `restrictOnDelete()`.
   - Only 2025–2026 subsystems (`warehouses.store_id`, `roles.owner_user_id`, `roles.store_id`, `purchase_payments`, `purchase_payment_allocations`) adopted `ON DELETE RESTRICT`.

---

### 2. Master Entity Dependency Map

| Entity (`Table`) | Inbound Foreign Keys (Who References It) | Outbound Foreign Keys | Current `ON DELETE` Risk | Archive / Active Fields |
|---|---|---|---|---|
| **MultiTenant** (`tenants`) | Almost all tenant tables (`brands`, `product_categories`, `units`, `base_units`, `warehouses`, `products`, `main_products`, `customers`, `suppliers`, `sales`, `purchases`, `adjustments`, `transfers`, `quotations`, `holds`, `expenses`, `expense_categories`, `stock_movements`, `pos_register`, `users`, `roles`, `stores`, `settings`, `taxes`, `payment_methods`, `transactions`, etc.) | — | **CRITICAL:** `$tenant->forceDelete()` cascades and erases an entire store's historical ledger & data. | None (`Store.status` boolean exists on `stores`). |
| **Store** (`stores`) | `warehouses.store_id` (`RESTRICT`), `roles.store_id` (`RESTRICT`), `user_stores.store_id` (`CASCADE`), `store_backups`, `store_restore_audits`, `store_dashboard_*`, `store_form_field_settings`, `report_*`, `export_jobs`, `import_jobs`, `product_imports`, `store_pos_*` (`CASCADE`) | `tenant_id -> tenants.id` (`CASCADE`), `user_id -> users.id` (`CASCADE`) | **HIGH:** Deleting `Store` via `StoreRepository::deleteStore` calls `$tenant->forceDelete()`. Deleting `User` cascades `stores`! | `status` (boolean). |
| **User** (`users`) | `sales.user_id` (`CASCADE`), `pos_register.user_id` (`CASCADE`), `stores.user_id` (`CASCADE`), `transactions.user_id` (`CASCADE`), `subscriptions.user_id` (`CASCADE`), `payment_intents.user_id` (`CASCADE`), `roles.owner_user_id` (`RESTRICT`), `roles.deactivated_by` (`SET NULL`), `expenses.user_id` (`SET NULL`), `payment_recovery_audits.actor_user_id` (`CASCADE`), `user_stores.user_id` (`CASCADE`), `report_*`, `import_jobs` (`CASCADE`) | `tenant_id -> tenants.id` (`CASCADE`) | **CRITICAL:** Deleting a `User` cascades and deletes `sales`, `pos_register`, `stores`, `subscriptions`, `transactions`, and `payment_recovery_audits`. | `status` (int `0/1`). |
| **Role** (`roles`) | `model_has_roles.role_id` (`CASCADE`), `role_has_permissions.role_id` (`CASCADE`) | `tenant_id -> tenants.id` (`CASCADE`), `owner_user_id -> users.id` (`RESTRICT`), `store_id -> stores.id` (`RESTRICT`), `deactivated_by -> users.id` (`SET NULL`) | **LOW (Guarded):** Controller blocks deleting system roles or assigned roles. | `is_active` (bool), `archived_at` (timestamp), `is_system`, `is_system_preset`. |
| **MainProduct** (`main_products`) | `products.main_product_id` (`CASCADE`), `variation_products.main_product_id` (`CASCADE`) | `tenant_id -> tenants.id` (`CASCADE`) | **HIGH:** Deleting `MainProduct` cascades to `products` & `variation_products` (and onward to `sale_items`, `stock_movements`, etc. if unguarded). | **None** on `main_products`! |
| **Product** (`products`) | `sale_items.product_id` (`CASCADE`), `purchase_items.product_id` (`CASCADE`), `sale_return_items.product_id` (`CASCADE`), `purchases_return_items.product_id` (`CASCADE`), `adjustment_items.product_id` (`CASCADE`), `transfer_items.product_id` (`CASCADE`), `quotation_items.product_id` (`CASCADE`), `hold_items.product_id` (`CASCADE`), `manage_stocks.product_id` (`CASCADE`), `stock_movements.product_id` (`CASCADE`), `variation_products.product_id` (`CASCADE`), `coupon_product.product_id` (`CASCADE`), `store_pos_product_orders.product_id` (`CASCADE`), `inventory_cost_layers.product_id` (no FK, indexed) | `main_product_id -> main_products.id` (`CASCADE`), `product_category_id -> product_categories.id` (`CASCADE`), `brand_id -> brands.id` (`CASCADE`), `warehouse_id -> warehouses.id` (`CASCADE` nullable), `tenant_id -> tenants.id` (`CASCADE`) | **HIGH:** Every downstream transaction line table has `ON DELETE CASCADE` on `product_id`. `inventory_cost_layers` has no FK (risk of orphan cost layers). | `is_active` (bool), `archived_at` (timestamp). |
| **ProductCategory** (`product_categories`) | `products.product_category_id` (`CASCADE`), `store_dashboard_categories.product_category_id` (`CASCADE`), `store_pos_category_orders.category_id` (`CASCADE`), `store_pos_product_orders.category_id` (`CASCADE`) | `tenant_id -> tenants.id` (`CASCADE`) | **HIGH:** DB `CASCADE` will wipe all products in category if controller guard fails. | None. |
| **Brand** (`brands`) | `products.brand_id` (`CASCADE`) | `tenant_id -> tenants.id` (`CASCADE`) | **HIGH:** DB `CASCADE` will wipe all products of brand if controller guard fails. | None. |
| **Unit** (`units`) & **BaseUnit** (`base_units`) | Referenced logically by `products.product_unit`, `sale_unit`, `purchase_unit`, `sale_items.sale_unit`, `purchase_items.purchase_unit` (no SQL FK; string/int column); `units.base_unit` | `tenant_id -> tenants.id` (`CASCADE`) | **LOW/MED:** No SQL FK cascade, but deleting a referenced unit breaks unit display in historical records (`Unit::findCachedArray`). | None (`base_units.is_default` boolean). |
| **Variation** (`variations`) & **VariationType** (`variation_types`) | `variation_types.variation_id` (`CASCADE`), `variation_products.variation_id` (`CASCADE`), `variation_products.variation_type_id` (`CASCADE`) | `tenant_id -> tenants.id` (`CASCADE`) | **MEDIUM:** Cascading `variation_products` detaches variation labels from `Product` SKUs. | None. |
| **Warehouse** (`warehouses`) | `sales`, `purchases`, `sales_return`, `purchases_return`, `adjustments`, `transfers` (`from_warehouse_id`, `to_warehouse_id`), `expenses`, `quotations`, `holds`, `manage_stocks`, `stock_movements`, `products` (all `CASCADE`); `inventory_cost_layers` (no FK) | `tenant_id -> tenants.id` (`CASCADE`), `store_id -> stores.id` (`RESTRICT`) | **HIGH:** DB `CASCADE` across every transaction & stock table if `warehouseCanDelete` is bypassed. | `status` (bool), `pos_enabled` (bool). |
| **Customer** (`customers`) | `sales.customer_id` (`CASCADE`), `sales_return.customer_id` (`CASCADE`), `quotations.customer_id` (`CASCADE`), `holds.customer_id` (`CASCADE`) | `tenant_id -> tenants.id` (`CASCADE`) | **CRITICAL:** `CustomerAPIController::destroy` has NO link check; DB `CASCADE` wipes all sales, items, payments, returns, quotes, holds! | None. |
| **Supplier** (`suppliers`) | `purchases.supplier_id` (`CASCADE`), `purchases_return.supplier_id` (`CASCADE`), `purchase_payments.[tenant_id, supplier_id]` (`RESTRICT`), `purchase_payment_allocations.[tenant_id, supplier_id]` (`RESTRICT`) | `tenant_id -> tenants.id` (`CASCADE`) | **MEDIUM:** `purchase_payments` & `purchase_payment_allocations` properly use `RESTRICT`, but `purchases` & `purchases_return` still use `CASCADE`. | None. |
| **ExpenseCategory** (`expense_categories`) | `expenses.expense_category_id` (`CASCADE`) | `tenant_id -> tenants.id` (`CASCADE`) | **HIGH:** DB `CASCADE` wipes expenses if guard fails. | None. |
| **PaymentMethod** (`payment_methods`) | `sales.payment_type`, `purchases.payment_type`, `sales_return.payment_type`, `purchases_return.payment_type`, `sales_payments.payment_type`, `purchase_payments.payment_type` (all `SET NULL`) | `tenant_id -> tenants.id` (`CASCADE`) | **LOW:** Uses `ON DELETE SET NULL`, which preserves rows but loses payment method attribution if deleted. | `status` (bool, currently blocked from toggling if used). |
| **Taxes** (`taxes`) | No SQL FK (tax rates copied as numeric snapshot `tax_rate` / `tax_value` on documents/items) | `tenant_id -> tenants.id` (`CASCADE`) | **LOW:** Snapshots exist on documents, though `taxes` lacks `is_active` separation vs delete. | `status` (bool `0/1`). |
| **CouponCode** (`coupon_codes`) | `coupon_product.coupon_code_id` (`CASCADE`) | `tenant_id -> tenants.id` (`CASCADE`) | **LOW/MED:** `coupon_product` cascades; historical discount attribution lacks FK link. | None. |

---

### 3. Transactional & Ledger Entity Dependency Map

| Entity (`Table`) | Child / Dependent Tables | Stock & Cost Layer Dependencies | Financial & Register Dependencies | Current Posting States |
|---|---|---|---|---|
| **Sale** (`sales`) | `sale_items` (`CASCADE`), `sales_payments` (`CASCADE`), `sales_return.sale_id` (`CASCADE`) | `StockMovement` (`reference_type=Sale::class`, polymorphic), `InventoryCostLayer` (FIFO consumed on `storeSale` / `updateSale`; `sale_delete_reversal` on delete) | `sales_payments`, `POSRegister` (time/user window aggregation), `ProfitCalculationService` (gross sales, COGS from `sale_items.product_cost`, payments received) | `status`: `1=COMPLETED`, `2=PENDING`, `3=ORDERED`; `payment_status`: `1=PAID`, `2=UNPAID`, `3=PARTIAL_PAID`; `is_return` |
| **SaleItem** (`sale_items`) | — | `product_cost` snapshot frozen at sale time for COGS | Feeds `ProfitCalculationService` revenue & COGS | Inherits `Sale` |
| **SalesPayment** (`sales_payments`) | — | None | `sales.paid_amount`, `sales.payment_status`, `POSRegister` shift cash/bank totals, `ProfitCalculationService.payments_received` | None (no `status` or `reversed` entry) |
| **SaleReturn** (`sales_return`) | `sale_return_items` (`CASCADE`) | `StockMovement` (`sale_return` when `RECEIVED`, `sale_return_delete_reversal` on delete), `InventoryCostLayer` (restored when `RECEIVED`) | `sales.is_return`, `ProfitCalculationService` (deducted from revenue & COGS), `POSRegister.refunded_cash` | `status`: `1=RECEIVED`, `2=PENDING`; `payment_status`: `1=PAID`, `2=UNPAID` |
| **Purchase** (`purchases`) | `purchase_items` (`CASCADE`), `purchases_return.purchase_id` (`CASCADE`), `purchase_payment_allocations.[tenant_id, purchase_id]` (`RESTRICT`) | `StockMovement` (`purchase` when `RECEIVED`), `InventoryCostLayer` (purchase layer created when `RECEIVED`, synced on update, deleted on delete) | `purchase_payment_allocations`, `SupplierLedgerService`, `ProfitCalculationService` (purchases total) | `status`: `1=RECEIVED`, `2=PENDING`, `3=ORDERED`; `payment_status`: `1=PAID`, `2=UNPAID`, `3=PARTIAL`; `is_return` |
| **PurchaseReturn** (`purchases_return`) | `purchases_return_items` (`CASCADE`), `purchase_payments.[tenant_id, purchase_return_id]` (`RESTRICT`), `purchase_payment_allocations.[tenant_id, purchase_return_id]` (`RESTRICT`) | `StockMovement` (`purchase_return` when `COMPLETED`), `InventoryCostLayer` (FIFO consumed + `purchase_return_out_batch` snapshots) | `PurchasePayment` (`ENTRY_REFUND`), `PurchasePaymentAllocation` (`TYPE_RETURN_CREDIT`), `SupplierLedgerService` | `status`: `1=COMPLETED`, `2=PENDING`; `payment_status`: `1=PAID`, `2=UNPAID` |
| **PurchasePayment** (`purchase_payments`) | `purchase_payment_allocations.payment_id` (`RESTRICT`), `purchase_payments.reverses_payment_id` (`RESTRICT`, self-FK) | None | `SupplierLedgerService`, `purchases.paid_amount` / `payment_status` | `entry_type`: `payment \| refund \| reversal`; `status`: `posted \| reversed` |
| **PurchasePaymentAllocation** (`purchase_payment_allocations`) | `purchase_payment_allocations.reverses_allocation_id` (`RESTRICT`, self-FK) | None | `SupplierLedgerService`, `purchases.paid_amount` / `payment_status` | `allocation_type`: `payment \| opening_advance \| return_credit \| reversal`; `status`: `posted \| reversed` |
| **Adjustment** (`adjustments`) | `adjustment_items` (`CASCADE`) | `StockMovement` (`adjustment_add` / `adjustment_sub`), `InventoryCostLayer` (addition layers + `adjustment_out_batch` snapshots) | `WarehouseInventoryValuationService`, `ProfitCalculationService` cache invalidation | **None** (always immediately posted) |
| **Transfer** (`transfers`) | `transfer_items` (`CASCADE`) | `StockMovement` (`transfer_out`, `transfer_in`, `transfer_reversal_*`), `InventoryCostLayer` (`transfer_out_batch` snapshots + destination layers) | `WarehouseInventoryValuationService` | `status`: `1=COMPLETED`, `2=SENT`, `3=PENDING` |
| **Quotation** (`quotations`) | `quotation_items` (`CASCADE`) | None (does not reserve or mutate `ManageStock`) | None (`is_sale_created` tracks conversion to `Sale`) | `status`: `1=SENT`, `2=PENDING` |
| **Hold** (`holds`) | `hold_items` (`CASCADE`) | None (does not reserve or mutate `ManageStock`) | None (POS parked cart) | `status` (int) |
| **Expense** (`expenses`) | — | None | `ProfitCalculationService` (operating expenses -> `net_profit`) | **None** (always posted) |
| **POSRegister** (`pos_register`) | — | None | Aggregates `Sale` & `SalesPayment` & `SaleReturn` by `user_id` + `[created_at, closed_at]` window | Open (`closed_at IS NULL`) vs Closed (`closed_at IS NOT NULL`) |
| **ManageStock** (`manage_stocks`) | — | Mutated exclusively by `StockMovementService` under `lockForUpdate()` | Inventory valuation reports | Current qty + `alert` bool |
| **StockMovement** (`stock_movements`) | — | Append-only ledger (`quantity_before + quantity_change = quantity_after`) | Audit & valuation reference (`unit_cost`) | Immutable (except DB cascade on `product_id`/`warehouse_id`/`tenant_id`!) |
| **InventoryCostLayer** (`inventory_cost_layers`) | — | FIFO batches (`quantity_initial`, `quantity_remaining`) + `*_out_batch` snapshots | COGS (`consumeFifo`), valuation | Active (`quantity_remaining > 0`) vs Exhausted (`0`) |
| **Plan** (`plans`) & **Subscription** (`subscriptions`) | `plan_features`, `plan_limits`, `plan_entitlements`, `private_plan_offers` (`CASCADE`); `subscriptions.plan_id` (`CASCADE`), `subscriptions.transaction_id` (`CASCADE`), `subscription_audit_logs` | — | `Transaction`, `PaymentIntent`, `PaymentWebhookEvent`, `PaymentLifecycleEvent`, `PaymentReconciliation` | `Subscription.status`: `0=INACTIVE, 1=ACTIVE, 2=PENDING, 3=REJECTED` + `SubscriptionLifecycleService` effective states |

---

### 3. Dependency Graph (Critical Chains)

```mermaid
flowchart TD
    Tenant["MultiTenant (tenants)"] -->|CASCADE| Store["Store (stores)"]
    Store -->|RESTRICT| WH["Warehouse (warehouses)"]
    User["User (users)"] -->|CASCADE| Sale["Sale (sales)"]
    User -->|CASCADE| PosReg["POSRegister (pos_register)"]
    Customer["Customer (customers)"] -->|CASCADE - UNGUARDED!| Sale
    Customer -->|CASCADE| SR["SaleReturn (sales_return)"]
    Customer -->|CASCADE| Quote["Quotation (quotations)"]
    Customer -->|CASCADE| Hold["Hold (holds)"]

    MainProd["MainProduct (main_products)"] -->|CASCADE| Prod["Product / SKU (products)"]
    Cat["ProductCategory"] -->|CASCADE| Prod
    Brand["Brand"] -->|CASCADE| Prod
    Prod -->|CASCADE| SaleItem["SaleItem (sale_items)"]
    Prod -->|CASCADE| PurchItem["PurchaseItem (purchase_items)"]
    Prod -->|CASCADE| Stock["ManageStock (manage_stocks)"]
    Prod -->|CASCADE| Mov["StockMovement (stock_movements)"]

    Sale -->|CASCADE| SaleItem
    Sale -->|CASCADE| SalePay["SalesPayment (sales_payments)"]
    Sale -->|CASCADE| SR

    Supplier["Supplier (suppliers)"] -->|CASCADE| Purch["Purchase (purchases)"]
    Supplier -->|RESTRICT| PP["PurchasePayment (purchase_payments)"]
    Supplier -->|RESTRICT| PPA["PurchasePaymentAllocation"]
    Purch -->|CASCADE| PurchItem
    Purch -->|CASCADE| PR["PurchaseReturn (purchases_return)"]
    Purch -->|RESTRICT| PPA
    PR -->|RESTRICT| PP
    PR -->|RESTRICT| PPA
```

---

### 4. Cascading Deletion Risk Classification

1. **Tier 1 — Catastrophic Ledger Erasure (Immediate Remediation Required):**
   - `customers` → `sales` / `sales_return` / `quotations` / `holds`
   - `users` → `sales` / `pos_register` / `stores` / `subscriptions` / `transactions`
   - `tenants` → all business tables
   - `sales` → `sales_payments` / `sale_items` / `sales_return`
   - `purchases` → `purchase_items` / `purchases_return`
   - `products` → `sale_items` / `purchase_items` / `stock_movements` / `manage_stocks`
   - `warehouses` → all transactional tables & `stock_movements`
2. **Tier 2 — Financial Distortion:**
   - `expenses` (no protection, no void state)
   - `product_categories` → `products` (`CASCADE`)
   - `brands` → `products` (`CASCADE`)
   - `expense_categories` → `expenses` (`CASCADE`)
3. **Tier 3 — Protected at DB Level (Reference Model):**
   - `purchase_payments` and `purchase_payment_allocations` use composite `['tenant_id', ...]` foreign keys with `restrictOnDelete()` and `CHECK` constraints (`pp_amount_positive`, `ppa_amount_positive`).
   - `warehouses.store_id`, `roles.owner_user_id`, `roles.store_id` use `onDelete('restrict')`.
