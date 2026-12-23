# Lifecycle State Transition Matrix

## 1. Master Data Entities

Allowed states: `active` -> `archived` -> `active` (restored), or `active` -> `permanently_deleted` (only when `can_delete === true`).

| Entity Type | Hard Delete Eligible When | Archive Allowed | Restore Allowed | Special Rules |
| --- | --- | --- | --- | --- |
| `main_product` / `product` | Zero sales/purchases/returns/adjustments/transfers/quotations/holds/stock_movements/`InventoryCostLayer` and zero `ABS(manage_stocks.quantity)` (blocks negative stock) | Yes | Yes (re-checks product quota if enforced) | Syncs parent `MainProduct` and child `Product` rows together; blocks deleting last variation of variation product |
| `customer` | Zero `sales`, `sales_return`, `quotations`, `holds`, and not store `default_customer` | Yes | Yes | P0 cascade prevented (`sales.customer_id` RESTRICT) |
| `supplier` | Zero `purchases`, `purchases_return`, `purchase_payments`, `purchase_payment_allocations`, and `opening_balance == 0` | Yes | Yes | Protects AP ledger & supplier statement integrity |
| `warehouse` | Zero stock, movements, sales, purchases, adjustments, transfers, expenses, and not `default_warehouse` | Yes | Yes | Enforces `RESOURCE_WAREHOUSES` quota on restore |
| `product_category`, `brand`, `unit`, `base_unit`, `variation`, `expense_category`, `coupon_code` | Zero product / expense / coupon references (`is_default` protected for `base_unit`) | Yes | Yes | Hidden from active selection dropdowns when archived |
| `payment_method`, `tax` | Zero sales, purchases, returns, payments (`payment_method`); unused (`tax`) | Yes (`status = false`) | Yes (`status = true`) | Fixes legacy blocker that prevented disabling used payment methods |
| `user` | Zero sales, purchases, expenses, `pos_register` shifts, movements, audit logs, owned stores; not self or last Super Admin | Yes (`status = 0`) | Yes (`status = 1`) | Preserves attribution on historical invoices & shifts |
| `role` | Not `super_admin`/`admin`/system preset; zero assigned users | Planned metadata | Planned metadata | Audited via `LifecycleAuditService` + `RbacAuditService` |
| `store` | Zero tenant sales/purchases/returns/stock_movements/customers/suppliers/products; not active session or pending subscription payment | Yes (`status = 0`) | Yes (`status = 1`) | `forceDelete()` blocked `422` when any tenant history exists |
| `plan` | Zero `subscriptions` and `private_plan_offers` | Yes (`is_active = false`) | Yes (`is_active = true`) | Protected via DB lock in `PlanAPIController::destroy` |

## 2. Transactional Documents

Canonical states: `draft` -> `posted` -> `voided` | `reversed`, or `pending_approval` -> `voided` | `reversed` | `posted`.

| Entity Type | `hard_delete` | `void` Allowed When | `reverse` Allowed When | Idempotency & Stock/Ledger Behavior |
| --- | --- | --- | --- | --- |
| `sale` | Always blocked `422` | Unposted or unpaid draft without active `SaleReturn` | Completed (`status = 1`), zero active `SaleReturn`, not already `voided`/`reversed` | Restores `ManageStock` + `InventoryCostLayer`, posts negative compensating `SalesPayment` entries, requires approval if in closed `pos_register` |
| `sales_payment` | Always blocked `422` | Not applicable | Posted positive payment (`entry_type = 'payment'`, not `reversed`) | Posts negative `-amount` `entry_type = 'reversal'` row and recalculates parent `Sale` `paid_amount` & `payment_status` |
| `sale_return` | Blocked `422` | Unreceived return (`status != RECEIVED`) | Received (`status == RECEIVED`) and destination stock sufficient | Reverses returned stock and reduces/marks source FIFO layers reversed; updates parent `Sale.is_return` |
| `purchase` | Blocked `422` | Pending/ordered (`status != RECEIVED`) without allocations | Received (`status == RECEIVED`), zero linked returns, zero active payment allocations, and zero consumed FIFO layer quantity (`qty_remaining == qty_in`) | If stock already sold/consumed, reversal is blocked `422` with recommendation to create a Purchase Return |
| `purchase_return` | Blocked `422` | Pending return | Completed return without active cash refund or cross-PO credit allocation | Restores consumed batch FIFO snapshots, reverses stock, and reverses same-PO return credit via `PurchasePaymentService` |
| `adjustment` | Blocked `422` | Not used | Posted (`lifecycle_state != reversed`) with sufficient stock for additions | Reverses addition cost layers or restores subtraction FIFO batch snapshots |
| `transfer` | Blocked `422` | Pending (`status != COMPLETED`) | Completed (`status == COMPLETED`) with consistent destination stock & movements | Reconciles `from_warehouse` and `to_warehouse` stock & FIFO layers via `TransferRepository` |
| `expense` | Blocked `422` | Not used | Posted (`lifecycle_state != reversed`) | Marks `lifecycle_state = 'reversed'` with reason and timestamp while keeping row in ledger |
| `quotation` | Allowed ONLY on draft/unconverted quotations | Sent/pending quotation without linked sale | Use `void` | Preserves converted quotations & audit record |
| `hold` | Allowed (ephemeral draft) | Allowed | Not applicable | Audited upon removal |
