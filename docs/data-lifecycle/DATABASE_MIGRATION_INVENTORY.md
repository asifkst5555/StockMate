# StockMate Data Lifecycle — Database Migration Inventory

All schema changes reside in `database/migrations/2026_12_24_*` and are reversible via `down()`.

## 1. Migration List

| Order | Migration File | Purpose | Tables Affected | Reversible (`down`) |
| --- | --- | --- | --- | --- |
| 1 | `2026_12_24_000001_create_lifecycle_audit_and_approval_tables.php` | Creates append-only audit log and maker-checker approval queue tables | `lifecycle_audit_logs`, `lifecycle_approval_requests` | Yes (drops both tables) |
| 2 | `2026_12_24_000002_add_archive_lifecycle_columns_to_master_tables.php` | Adds `is_active`, `archived_at`, `archived_by`, `archive_reason` on master tables (and archive metadata columns on `products`, `warehouses`, `payment_methods`, `taxes`, `users`, `stores`) | `main_products`, `product_categories`, `brands`, `units`, `base_units`, `variations`, `customers`, `suppliers`, `expense_categories`, `coupon_codes`, `products`, `warehouses`, `payment_methods`, `taxes`, `users`, `stores` | Yes (drops added columns and indexes) |
| 3 | `2026_12_24_000003_add_document_lifecycle_columns_to_transaction_tables.php` | Adds `lifecycle_state`, `voided_at`, `reversed_at`, `voided_by`, `reversed_by`, `lifecycle_reason`, `reverses_id`; adds `entry_type` & `reverses_payment_id` on `sales_payments`; adds `status` & `reversed_at` on `inventory_cost_layers` | `sales`, `sales_return`, `purchases`, `purchases_return`, `adjustments`, `transfers`, `expenses`, `quotations`, `sales_payments`, `inventory_cost_layers` | Yes (drops added columns and indexes) |
| 4 | `2026_12_24_000004_harden_foreign_keys_to_prevent_destructive_cascades.php` | MySQL preflight orphan check followed by dynamic conversion of historical/master `ON DELETE CASCADE` constraints to `ON DELETE RESTRICT` | `sales`, `sales_return`, `purchases`, `purchases_return`, `adjustments`, `transfers`, `quotations`, `holds`, `expenses`, `pos_register`, `stock_movements`, `sales_payments`, `purchase_payments`, `manage_stocks`, `products`, `sale_items`, `purchase_items`, `sale_return_items`, `purchase_return_items`, `adjustment_items`, `transfer_items`, `stores`, `subscriptions`, `user_stores`, etc. | Yes (restores prior cascade FK rules recorded on conversion) |
| 5 | `2026_12_24_000005_seed_lifecycle_permissions.php` | Seeds granular lifecycle permissions & maps them to `admin` and `system_preset_*` roles | `permissions`, `role_has_permissions` | Yes (removes seeded lifecycle permissions) |

## 2. Cascade Exception Register (Intentionally Retained)

Pure child line/pivot or ephemeral draft tables retain parent cascade behavior where appropriate and guarded by higher-level API blocking:
- `quotation_items -> quotations` (when eligible un-converted draft quotation is hard deleted)
- `hold_items -> holds` (ephemeral POS holds)
- `role_has_permissions -> roles`
- `coupon_product -> coupon_codes`
- `variation_products -> products/main_products` (when eligible unreferenced catalog item is deleted)
