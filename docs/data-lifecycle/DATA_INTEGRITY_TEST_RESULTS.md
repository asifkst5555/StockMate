# Data Integrity Test Results

## 1. MySQL 8.0 Real-Database Verification (`digital_inventory_pos_test`)

Verified against real MySQL 8.0 InnoDB foreign keys, full production migration stack (including `2026_12_24_000001..000005`), and `seed --force`:

| Test Suite | Tests | Assertions | Status | Integrity Areas Covered |
| --- | --- | --- | --- | --- |
| `tests/Feature/ProfitCalculationRegressionTest.php` | 5 | 42 | PASS | FIFO COGS, discounted sales, return-date COGS reversal, transfers, sale update & compensating reversal layer restoration (`10.0` qty preserved) |
| `tests/Feature/FifoLifecycleAndCacheIntegrityTest.php` | 7 | 117 | PASS | Purchase/sale return reversals, dashboard/P&L cache invalidation, adjustment addition/subtraction batch snapshot restoration, partial consumed batch blocking |
| `tests/Feature/Phase33SupplierLedgerTest.php` | 4 | 89 | PASS | Option B+ supplier ledger invariants (`verifyInvariants` = 0 violations), unscoped FK quarantine + archive flow, reversed PO accounting integrity |
| `tests/Feature/Lifecycle/MasterLifecycleSafetyTest.php` | 4 | 44 | PASS | P0 cascade blocks on `Customer`, `User`, `Store`/`MultiTenant`, negative stock & `InventoryCostLayer` product guards, parent-child catalog archive/restore sync, archived barcode/catalog/transaction guards, used payment method archiving |
| `tests/Feature/Lifecycle/TransactionReversalEngineTest.php` | 4 | 38 | PASS | Consumed-FIFO purchase reversal block, unconsumed PO reversal, compensating negative `SalesPayment` rows, duplicate reversal idempotency block, expense reversal, immutable closed POS register snapshot, P&L & report exclusion accuracy |
| `tests/Feature/Lifecycle/LifecycleRbacAuditAndApprovalTest.php` | 5 | 27 | PASS | RBAC `403`, cross-tenant IDOR isolation, plan feature `403` enforcement, closed-shift Maker-Checker (`202` queue -> self-approve block -> stale hash `409` -> second reviewer `approve`/`reject` -> `reversed`), append-only audit log `LogicException`, secret redaction |
| `tests/Feature/SaleDeleteSafetyTest.php` | 1 | 15 | PASS | `DELETE /api/sales/{id}` blocked `422` (`recommended_action: reverse`), non-destructive reversal preserving DB row & restoring stock (`8 -> 10`), idempotent duplicate reversal block |
| `tests/Feature/PhaseC2Batch2PurchasingIntegrityTest.php` | 7 | 41 | PASS | Purchase creation, status transition, supplier ledger & costing integrity under MySQL 8.0 |
| **MySQL Total** | **37** | **413** | **PASS** | Zero InnoDB FK violations, zero orphan rows, zero double counting |

## 2. Schema Migration & FK Hardening Preflight (MySQL 8.0)

- Executed full migration forward pass (`php artisan migrate --force`) + `db:seed --force` on disposable MySQL 8.0 databases (`digital_inventory_pos_test` and `digital_inventory_pos_testing`).
- Ran read-only orphan scan on staging MySQL clone (`stockmate_staging_p2`): `0` orphans across `sales.customer_id`, `sales.user_id`, `pos_register.user_id`, `sale_items.product_id`, `purchase_items.product_id`, `stock_movements.product_id`, `stock_movements.warehouse_id`, and `sales_payments.sale_id`.
- Queried `information_schema.REFERENTIAL_CONSTRAINTS` confirming `DELETE_RULE = 'RESTRICT'` across all hardened FKs including `sales_customer_id_foreign`, `sales_user_id_foreign`, `pos_register_user_id_foreign`, `sales_return_customer_id_foreign`, `quotations_customer_id_foreign`, `quotations_warehouse_id_foreign`, `holds_customer_id_foreign`, `purchases_*`, `stock_movements_*`, `stores_user_id_foreign`, and `subscriptions_*`.
- Executed clean rollback (`php artisan migrate:rollback --step=5 --force`) and forward re-migration on `digital_inventory_pos_testing`, verifying existing seeded `users` (`2`) and base `permissions` (`117`) were preserved intact.
- Dropped disposable MySQL test databases after verification; production & local dev databases untouched.
