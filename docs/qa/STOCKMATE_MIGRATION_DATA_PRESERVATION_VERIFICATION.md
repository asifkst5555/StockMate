# STOCKMATE — MIGRATION DATA PRESERVATION VERIFICATION

**Date:** 2026-12-25  
**Repository:** `/Users/macminim4/Projects/StockMate` (`main` @ `54fe961be8fef291388567d2129a595b4fdf7956`)  
**Verified Backup Source:** [`digital_inventory_pos_pre_migration_20261225_152930.sql.gz`](file:///Users/macminim4/Projects/StockMate/storage/app/backups/local_pre_migration/digital_inventory_pos_pre_migration_20261225_152930.sql.gz)  
**Temporary Verification Database:** `digital_inventory_pos_mig_verify` (created, migrated, verified, and dropped)  
**Original Local Database (`digital_inventory_pos`):** **Untouched** (all 10 migrations remain `Pending`)

**Final Verdict:** **`PASS`** — **Existing business data preserved 100%.**

---

## 1. Executive Summary

The verified pre-migration backup (`2,078,380` bytes gzip / `12,572,412` bytes SQL) was restored cleanly into an isolated temporary MySQL database (`digital_inventory_pos_mig_verify`), verified for pre-migration parity against `digital_inventory_pos`, migrated across all **10 pending migrations** (`2026_12_24_000001–000005` and `2026_12_25_100001–100005`), and compared **table-by-table, row-by-row, and column-by-column** against the unmodified original database:

- **Tables Compared:** All **`118`** original base tables (`missing_orig_tables = 0`, `removed_columns = 0`).
- **Deleted Rows:** **`0`** across all `118` tables.
- **Unexpected Value Changes Across Shared Columns:** **`0`** across all `117` business/system tables (the only cell diff was `personal_access_tokens` PK `803` `last_used_at` / `updated_at` advancing by live local app activity on the untouched `digital_inventory_pos` database at `09:33:17 UTC` vs `09:28:17 UTC` backup timestamp).
- **Financial & Inventory Integrity:** Every existing value across `sales`, `sale_items`, `sales_payments`, `payment_methods`, `purchases`, `purchase_items`, `sales_return`, `sale_return_items`, `purchases_return`, `purchases_return_items`, `adjustments`, `transfers`, `expenses`, `manage_stocks`, `stock_movements`, `pos_register`, and `settings` matched identically cell-for-cell.
- **Backup Restorability:** **Verified** — zero errors during gzip decompression, SQL import into `digital_inventory_pos_mig_verify`, or migration execution (`Batch 37` completed in ~`2.77s`).
- **Cleanup:** Dropped `digital_inventory_pos_mig_verify` after evidence collection; confirmed `digital_inventory_pos` still has all 10 migrations in `Pending` state.

---

## 2. Step-by-Step Verification Log

### 2.1 Backup Restore Parity (`digital_inventory_pos_mig_verify` Pre-Migration)

- Verified dump contains `NO_USE_OR_CREATE_DATABASE_DIRECTIVES` (`CREATE DATABASE` / `USE` absent) before import.
- Imported into empty `digital_inventory_pos_mig_verify` (`RESTORE_OK`).
- Pre-migration full-schema comparison: `orig_tables=118`, `temp_tables=118`, `missing_orig_tables=0`, `row_count_diff=0`, `deleted_rows=0`, `added_rows=0`, `added_cols=0`, `removed_cols=0`. Only live session token `personal_access_tokens.803` timestamps differed between backup time and live DB heartbeat.

### 2.2 Isolated Migration Execution (`digital_inventory_pos_mig_verify` Only)

Verified `DB_DATABASE=digital_inventory_pos_mig_verify` overrides Laravel connection inside `digital_inventory_pos_app` (`bootstrap/cache/config.php` absent), then executed all 10 migrations into Batch `37`:

- `2026_12_24_000001_create_lifecycle_audit_and_approval_tables` (`123ms DONE`)
- `2026_12_24_000002_add_archive_lifecycle_columns_to_master_tables` (`266ms DONE`)
- `2026_12_24_000003_add_document_lifecycle_columns_to_transaction_tables` (`219ms DONE`)
- `2026_12_24_000004_harden_foreign_keys_to_prevent_destructive_cascades` (`1,317ms DONE`)
- `2026_12_24_000005_seed_lifecycle_permissions` (`51ms DONE`)
- `2026_12_25_100001_create_cash_drawer_foundation_tables` (`566ms DONE`)
- `2026_12_25_100002_add_cash_drawer_columns_to_existing_tables` (`163ms DONE`)
- `2026_12_25_100003_seed_default_currency_denominations` (`22ms DONE`)
- `2026_12_25_100004_seed_cash_drawer_permissions` (`15ms DONE`)
- `2026_12_25_100005_add_idempotency_to_cash_drawer_events` (`37ms DONE`)

---

## 3. Comprehensive Table-by-Table Data Preservation Results

Every table below was verified by **primary-key identity parity AND cell-by-cell comparison across all shared columns**:

| Domain Group | Table | Orig Rows | Temp Post Rows | Shared Cols | Added Cols | Deleted / Changed Shared Cells |
|---|---|---|---|---|---|---|
| **Tenants & Users** | `tenants` | `167` | `167` | `5` | `0` | `0` / `0` |
| | `users` | `583` | `583` | `16` | `3` | `0` / `0` |
| | `stores` | `163` | `163` | `30` | `3` | `0` / `0` |
| **Customers & Suppliers** | `customers` | `101` | `101` | `12` | `4` | `0` / `0` |
| | `suppliers` | `139` | `139` | `16` | `4` | `0` / `0` |
| **Products, Categories & Brands** | `main_products` | `1006` | `1006` | `8` | `4` | `0` / `0` |
| | `products` | `1099` | `1099` | `29` | `2` | `0` / `0` |
| | `product_categories` | `181` | `181` | `6` | `4` | `0` / `0` |
| | `brands` | `542` | `542` | `7` | `4` | `0` / `0` |
| | `units` | `293` | `293` | `8` | `4` | `0` / `0` |
| | `base_units` | `180` | `180` | `6` | `4` | `0` / `0` |
| | `variations` | `1` | `1` | `6` | `4` | `0` / `0` |
| **Warehouses & Inventory** | `warehouses` | `97` | `97` | `17` | `3` | `0` / `0` |
| | `manage_stocks` | `999` | `999` | `8` | `0` | `0` / `0` |
| | `stock_movements` | `1866` | `1866` | `15` | `0` | `0` / `0` |
| | `inventory_cost_layers` | `0` | `0` | `13` | `2` | `0` / `0` |
| **Sales & Payments** | `sales` | `222` | `222` | `23` | `7` | `0` / `0` |
| | `sale_items` | `642` | `642` | `18` | `0` | `0` / `0` |
| | `sales_payments` | `223` | `223` | `9` | `12` | `0` / `0` |
| | `payment_methods` | `56` | `56` | `6` | `5` | `0` / `0` |
| **Purchases & Adjustments** | `purchases` | `120` | `120` | `21` | `7` | `0` / `0` |
| | `purchase_items` | `282` | `282` | `16` | `0` | `0` / `0` |
| | `adjustments` | `23` | `23` | `8` | `7` | `0` / `0` |
| | `adjustment_items` | `18` | `18` | `7` | `0` | `0` / `0` |
| | `transfers` | `24` | `24` | `15` | `7` | `0` / `0` |
| | `transfer_items` | `18` | `18` | `15` | `0` | `0` / `0` |
| | `expenses` | `80` | `80` | `12` | `7` | `0` / `0` |
| **Returns & Refunds** | `sales_return` | `18` | `18` | `19` | `9` | `0` / `0` |
| | `sale_return_items` | `12` | `12` | `18` | `0` | `0` / `0` |
| | `purchases_return` | `9` | `9` | `20` | `7` | `0` / `0` |
| | `purchases_return_items` | `3` | `3` | `16` | `0` | `0` / `0` |
| **POS Registers & Settings** | `pos_register` | `3` | `3` | `15` | `9` | `0` / `0` |
| | `settings` | `438` | `438` | `6` | `0` | `0` / `0` |
| | `sadmin_settings` | `45` | `45` | `5` | `0` | `0` / `0` |
| **Roles & Permissions** | `roles` | `35` | `35` | `18` | `0` | `0` / `0` |
| | `model_has_roles` | `1332` | `1332` | `3` | `0` | `0` / `0` |
| | `permissions` | `117` | `138` | `6` | `0` | `0` deleted / `0` changed (`+21` seeded) |
| | `role_has_permissions` | `578` | `646` | `2` | `0` | `0` deleted / `0` changed (`+68` seeded) |
| **Remaining 80 Business/System Tables** | `(all other 80 tables)` | matched | matched | all shared | `0–4` (`taxes`, `quotations`, `expense_categories`, `coupon_codes`) | `0` deleted / `0` changed (`migrations`: `180 -> 190`, `personal_access_tokens.803` live heartbeat noted above) |

---

## 4. Intentional Backfills, Seeded Tables & Schema/FK Changes Verified

### 4.1 Intentional Data Backfills (Separated from Existing Data)

All backfills occurred strictly on **newly added columns** (`0` existing columns altered):

1. **`lifecycle_state` (`2026_12_24_000003`):** `100%` of existing rows backfilled to `'posted'`: `sales` (`222`), `sales_return` (`18`), `purchases` (`120`), `purchases_return` (`9`), `adjustments` (`23`), `transfers` (`24`), `expenses` (`80`), `sales_payments` (`223`), `quotations` (`0`).
2. **`sales_payments.entry_type` (`2026_12_24_000003`):** All `223` rows set to `'payment'`.
3. **`payment_methods.drawer_impact_type` & `is_system_default` (`2026_12_25_100002`):** Classified all `56` existing methods cleanly without touching names/statuses (`10` `cash` system default, `27` `non_cash` system default, `19` custom `non_cash`).
4. **`sales_return.refund_payment_method_id` (`2026_12_25_100002`):** `15` non-null `payment_type` rows backfilled identically to `payment_type`; `3` null rows stayed `NULL`; `0` mismatches.
5. **Permissions & Grants (`2026_12_24_000005` & `2026_12_25_100004`):** `permissions` `+21` (`17` lifecycle + `4` Cash Drawer); `role_has_permissions` `+68` grants on preset roles (`0` existing grants removed).

### 4.2 New Tables Created (`10` Tables, `+29` Seeded Denomination Rows)

- `currency_denominations`: **`29`** seeded global template rows (`BDT`: `10`, `INR`: `9`, `USD`: `10`; `tenant_id = NULL`).
- `lifecycle_audit_logs`, `lifecycle_approval_requests`, `pos_register_terminals`, `pos_register_shifts`, `cash_counts`, `cash_count_items`, `cash_drawer_movements`, `cash_drawer_devices`, `cash_drawer_events`: created cleanly with `0` rows.

### 4.3 Foreign-Key & Schema Behavior Changes

- **FK Cascade Hardening (`2026_12_24_000004`):** All **`43`** legacy `ON DELETE CASCADE` foreign keys (across customers, users, suppliers, warehouses, products, categories, brands, sales, purchases, returns, adjustments, transfers, expenses) switched to **`ON DELETE RESTRICT`** (`DELETE_RULE: CASCADE -> RESTRICT`), preventing accidental cascading deletion of financial/inventory history while preserving all existing rows.
- **New Foreign Keys (`32` added):** Includes `sales_payments.shift_id -> pos_register_shifts` (`SET NULL`), `sales_return.shift_id -> pos_register_shifts` (`SET NULL`), `sales_return.refund_payment_method_id -> payment_methods` (`SET NULL`), and 29 FKs across the new Cash Drawer tables (`RESTRICT` on shifts/users for audit integrity, `SET NULL` on optional terminals/devices/cash counts, `CASCADE` on tenant/header ownership).

---

## 5. Cleanup & Original Database Integrity Confirmation

- Dropped `digital_inventory_pos_mig_verify` cleanly (`SHOW DATABASES` confirms only original schemas remain).
- Verified `docker exec digital_inventory_pos_app php artisan migrate:status` against `digital_inventory_pos`: all 10 migrations (`2026_12_24_000001–000005` and `2026_12_25_100001–100005`) remain **`Pending`**.
- Zero repository source, test, migration, or build files modified.

**Ready for your approval** to execute these verified migrations on the original local `digital_inventory_pos` database.
