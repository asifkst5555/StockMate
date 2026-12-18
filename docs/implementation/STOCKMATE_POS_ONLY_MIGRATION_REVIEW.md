# STOCKMATE — POS-ONLY MIGRATION REVIEW

**Audit Date:** 2026-12-03  
**Total Pending/Untracked Migrations in Workspace:** 20  
**Migrations Required for POS-Only Release:** **2** (18 excluded)

---

## Required Migrations (Deploy Before Frontend Assets)

### 1. `database/migrations/2026_12_02_195500_add_multi_price_fields_to_products_and_sale_items.php`
- **Tables & Columns Affected:**
  - `products`: adds nullable `double showroom_price` (after `product_price`), nullable `double wholesale_price` (after `showroom_price`)
  - `sale_items`: adds nullable `string('price_type', 20)` (after `product_id`), nullable `double product_cost` (after `product_price`)
- **Modifies Existing Production Data?** **No.** All 4 columns are `nullable` and guarded with `Schema::hasTable` and `! Schema::hasColumn` checks.
- **Reversible?** **Yes.** `down()` safely checks column existence and drops `showroom_price`, `wholesale_price`, `price_type`, `product_cost`.
- **Dependencies on Other Migrations:** Depends only on existing `products` and `sale_items` tables (already present in production).
- **Production Compatibility Risks:** Low. Nullable `ALTER TABLE ... ADD COLUMN` on `products` and `sale_items`; idempotent guards prevent duplicate-column errors.

### 2. `database/migrations/2026_12_03_131000_add_pos_enabled_to_warehouses_table.php`
- **Tables & Columns Affected:**
  - `warehouses`: adds `boolean('pos_enabled')->default(true)->after('is_default')`
- **Modifies Existing Production Data?** **No destructive changes.** Existing warehouses automatically default to `pos_enabled = true` (`1`), preserving all existing POS operations until an admin explicitly disables a warehouse.
- **Reversible?** **Yes.** `down()` checks `Schema::hasColumn('warehouses', 'pos_enabled')` and drops `pos_enabled`.
- **Dependencies on Other Migrations:** Depends only on existing `warehouses` table with `is_default` column (already present in production).
- **Production Compatibility Risks:** Very low. `warehouses` is a small table; `default(true)` ensures zero disruption to existing stores.

---

## Excluded Migrations (18 Files — Do NOT Include in POS-Only Release)
- `2026_11_27_000000_create_system_restore_commit_decisions_table.php` (System Restore)
- `2026_11_29_160000_create_store_dashboard_settings_and_categories_tables.php` (Store Dashboard)
- `2026_11_29_180000_create_store_form_field_settings_table.php` (Dynamic Forms)
- `2026_11_29_181000_make_customer_optional_columns_nullable.php` (Dynamic Forms)
- `2026_11_29_193000_make_supplier_optional_columns_nullable.php` (Dynamic Forms)
- `2026_11_29_200000_make_product_optional_columns_nullable.php` (Dynamic Forms)
- `2026_11_29_210000_create_product_imports_table.php` (Import Queue)
- `2026_11_29_210100_create_product_import_errors_table.php` (Import Queue)
- `2026_11_30_170000` through `2026_11_30_183000` (8 Subscription/Plan/Offer/Audit migrations)
- `2026_12_01_150000_add_performance_indexes.php` (Global performance indexes)
- `2026_12_02_220500_create_phase_4b1_reporting_and_import_tables.php` (Reporting & Import)
