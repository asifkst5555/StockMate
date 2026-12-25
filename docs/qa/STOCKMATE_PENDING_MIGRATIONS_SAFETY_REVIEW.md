# STOCKMATE — PENDING MIGRATIONS SAFETY REVIEW (2026-12-24 & 2026-12-25)

**Date:** 2026-12-25  
**Repository:** `/Users/macminim4/Projects/StockMate` (`main` @ `54fe961be8fef291388567d2129a595b4fdf7956`)  
**Target Environment:** Local Docker development container (`digital_inventory_pos_app` -> `digital_inventory_pos_mysql`, database `digital_inventory_pos`, `app.env = local`)  
**Mode:** Strict read-only inspection (0 migrations executed, 0 backups written, 0 schema/data changes, 0 code changes, 0 production access).

## Recommendation: **CONDITIONAL GO** (NO-GO until Backup Taken -> GO After Pre-Migration Dump)

- **Schema & Data Readiness:** **PASS** — All 10 pending migrations were read in full; prerequisite MySQL tables (`tenants`, `currencies`, `warehouses`, `users`, `pos_register`) match FK column types (`InnoDB`, `utf8mb4_unicode_ci`, `varchar(255)` / `bigint unsigned`); **0 orphan records** exist across all 43 FK pairs in `2026_12_24_000004` or `sales_return.payment_type` in `2026_12_25_100002`.
- **Blocking Pre-Condition:** **No current restorable backup of `digital_inventory_pos` exists** (latest archive in [`storage/app/backups/system/`](file:///Users/macminim4/Projects/StockMate/storage/app/backups/system/) is from `2026-12-18`, predating migration batches `17–36`). Execution is **NO-GO** until a verified `mysqldump` snapshot of `digital_inventory_pos` is captured and verified, after which all 10 pending migrations are **GO** to run together in order.

---

## 1. Environment & Production Isolation Confirmation

Verified read-only inside running Docker containers (`docker ps`: `digital_inventory_pos_app` on `127.0.0.1:8000` and `digital_inventory_pos_mysql` `mysql:8.0` on `127.0.0.1:3306`):

- **`app.env`:** `local`
- **`database.default`:** `mysql` (`driver: mysql`, `host: mysql`, `port: 3306`, `database: digital_inventory_pos`)
- **Production Isolation:** Confirmed local container targets only Docker internal host `mysql` -> `digital_inventory_pos`. No production `.env`, Hostinger host, or production database was accessed; no credentials or secrets were printed or recorded.

---

## 2. Full Inventory & Impact Analysis of All 10 Pending Migrations

### Batch Group A — Data Lifecycle & FK Hardening (`2026_12_24_*`)

| # | Migration File | Purpose & Scope | DDL / Data / Permission Impact | Risk & Rollback Notes |
|---|---|---|---|---|
| 1 | [`2026_12_24_000001_create_lifecycle_audit_and_approval_tables.php`](file:///Users/macminim4/Projects/StockMate/database/migrations/2026_12_24_000001_create_lifecycle_audit_and_approval_tables.php) | Creates `lifecycle_audit_logs` and `lifecycle_approval_requests` tables. | **DDL:** 2 new InnoDB tables + composite/single indexes (`lal_tenant_entity_idx`, `lal_tenant_action_created_idx`, `lar_tenant_status_entity_idx`, `lar_tenant_target_status_idx`). **Data/Perms:** None. **Destructive:** None on `up()`. | Low risk. `down()` drops both tables. Required by `CashDrawerShiftService::reconcileShift()` (`LifecycleAuditService::record()`). |
| 2 | [`2026_12_24_000002_add_archive_lifecycle_columns_to_master_tables.php`](file:///Users/macminim4/Projects/StockMate/database/migrations/2026_12_24_000002_add_archive_lifecycle_columns_to_master_tables.php) | Adds archive metadata columns across 16 master/reference tables (`is_active`, `archived_at`, `archived_by`, `archive_reason` on 10 tables; metadata-only 3 columns on `products`, `warehouses`, `payment_methods`, `taxes`, `users`, `stores`). | **DDL:** Additive nullable columns + `*_is_active_idx` indexes (guarded by `Schema::hasColumn`). **Data/Perms:** Default `is_active = 1` on new column. **Destructive:** None on `up()`. | Low risk. Guards existing `is_active` columns. `down()` drops added columns/indexes. |
| 3 | [`2026_12_24_000003_add_document_lifecycle_columns_to_transaction_tables.php`](file:///Users/macminim4/Projects/StockMate/database/migrations/2026_12_24_000003_add_document_lifecycle_columns_to_transaction_tables.php) | Adds document lifecycle columns (`lifecycle_state`, `voided_at`, `reversed_at`, `voided_by`, `reversed_by`, `lifecycle_reason`, `reverses_id`) across 9 transaction tables, `entry_type`/`reverses_payment_id` on `sales_payments`, and `status`/`reversed_at` on `inventory_cost_layers`. | **DDL:** Additive columns + indexes (`*_lifecycle_state_idx`, `sales_payments_entry_type_idx`, `sales_payments_reverses_id_idx`, `icl_status_idx`). **Data Update:** Backfills `lifecycle_state = 'posted'` where `NULL` (`sales`: 222 rows, `sales_return`: 18, `sales_payments`: 223, etc.) and `sales_payments.entry_type = 'payment'` where `NULL`. **Destructive:** None on `up()`. | Low-Medium risk (table metadata locks during `ALTER` on small local tables). Required by `Sale::lifecycleActive()` and `SaleReturn::lifecycleActive()` queries used in register/shift summaries. `down()` drops columns. |
| 4 | [`2026_12_24_000004_harden_foreign_keys_to_prevent_destructive_cascades.php`](file:///Users/macminim4/Projects/StockMate/database/migrations/2026_12_24_000004_harden_foreign_keys_to_prevent_destructive_cascades.php) | Converts legacy `ON DELETE CASCADE` FKs to `ON DELETE RESTRICT` across 43 parent-child table pairs (customers, users, suppliers, warehouses, products, categories, brands, sales, purchases, adjustments, transfers, expenses). | **DDL:** Drops and re-adds 43 foreign keys changing `DELETE_RULE` from `CASCADE` to `RESTRICT` (`UPDATE_RULE` preserved). **Data Update:** None (aborts via `RuntimeException` if any orphans exist). **Live DB Check:** Verified **0 orphan rows** across all 43 pairs and confirmed **43** `CASCADE` FKs present. **Destructive:** None. | **Medium operational note:** Non-transactional DDL in MySQL (`ALTER TABLE` commits implicitly). Zero-orphan pre-check passed, so mid-loop abort risk is eliminated. `down()` restores `CASCADE`. |
| 5 | [`2026_12_24_000005_seed_lifecycle_permissions.php`](file:///Users/macminim4/Projects/StockMate/database/migrations/2026_12_24_000005_seed_lifecycle_permissions.php) | Seeds 17 lifecycle permissions (`archive_*`, `restore_*`, `void_*`, `reverse_*`, `manage_stock_adjustments`, `approve_sensitive_operations`, `view_lifecycle_audit`) and assigns role-permission defaults. | **Permissions/Data:** Inserts into `permissions` (`web` guard) and `role_has_permissions` for existing roles named `admin`, `system_preset_admin`, `system_preset_manager`, `system_preset_inventory_staff`, `system_preset_accountant`, and clears Spatie permission cache. | Low risk. Existing custom/tenant roles (`freshmart_*`, `RoleCreatePurchase_*`) are untouched. `down()` removes those 17 permissions and pivot rows. |

### Batch Group B — Cash Drawer Foundation & Phase B Remediation (`2026_12_25_100001–100005`)

| # | Migration File | Purpose & Scope | DDL / Data / Permission Impact | Risk & Rollback Notes |
|---|---|---|---|---|
| 6 | [`2026_12_25_100001_create_cash_drawer_foundation_tables.php`](file:///Users/macminim4/Projects/StockMate/database/migrations/2026_12_25_100001_create_cash_drawer_foundation_tables.php) | Creates all 8 normalized Cash Drawer tables: `currency_denominations`, `pos_register_terminals`, `pos_register_shifts`, `cash_counts`, `cash_count_items`, `cash_drawer_movements`, `cash_drawer_devices`, `cash_drawer_events`. | **DDL:** 8 new InnoDB tables (`utf8mb4_unicode_ci`), unique keys (`cd_tenant_currency_minor_unique`, `prt_tenant_code_unique`, `prs_active_terminal_lock_unique`, `prs_active_cashier_lock_unique`, `cdm_tenant_actor_idem_unique`, `cdd_tenant_terminal_unique`), secondary indexes, and 22 foreign keys referencing `tenants`, `currencies`, `warehouses`, `pos_register`, `users`, and sibling Cash Drawer tables. **Data/Perms:** None. | Low risk. Verified parent columns (`tenants.id` `varchar(255)`, `currencies.id`/`warehouses.id`/`users.id`/`pos_register.id` `bigint unsigned`) match exactly. `down()` drops the 8 tables in reverse dependency order. |
| 7 | [`2026_12_25_100002_add_cash_drawer_columns_to_existing_tables.php`](file:///Users/macminim4/Projects/StockMate/database/migrations/2026_12_25_100002_add_cash_drawer_columns_to_existing_tables.php) | Adds Cash Drawer integration columns on `payment_methods` (`56` rows), `sales_payments` (`223` rows), `sales_return` (`18` rows), and `pos_register` (`3` rows). | **DDL:** Additive columns, `sp_shift_type_idx`, `sr_shift_idx`, `pr_active_user_lock_unique`, FKs (`sales_payments.shift_id -> pos_register_shifts.id`, `sales_return.shift_id -> pos_register_shifts.id`, `sales_return.refund_payment_method_id -> payment_methods.id`). **Data Updates:** Classifies `payment_methods` (`drawer_impact_type`, `is_system_default`); sets `sales_return.refund_payment_method_id = payment_type` where `NULL`. **Live DB Check:** Verified **0 orphan `sales_return.payment_type` IDs**. | Low risk. Requires `pos_register_shifts` from `100001` before running so `sales_payments.shift_id` and `sales_return.shift_id` FKs are created. `down()` cleanly drops FKs, indexes, and columns. |
| 8 | [`2026_12_25_100003_seed_default_currency_denominations.php`](file:///Users/macminim4/Projects/StockMate/database/migrations/2026_12_25_100003_seed_default_currency_denominations.php) | Seeds global (`tenant_id = NULL`) currency denominations for `BDT`, `USD`, `EUR`, `GBP`, `INR` matching existing rows in `currencies`. | **Data:** Inserts default notes/coins into `currency_denominations` (`INR`, `USD`, `BDT` exist in local `currencies`; skips duplicates). **Destructive:** None on `up()`. | Low risk. `down()` deletes `WHERE tenant_id IS NULL` rows (leaves tenant-custom rows intact). |
| 9 | [`2026_12_25_100004_seed_cash_drawer_permissions.php`](file:///Users/macminim4/Projects/StockMate/database/migrations/2026_12_25_100004_seed_cash_drawer_permissions.php) | Seeds 4 Cash Drawer permissions (`open_cash_drawer_manual`, `record_cash_drawer_in_out`, `view_all_pos_shifts`, `approve_shift_reconciliation`) and assigns to preset roles. | **Permissions/Data:** Inserts into `permissions` (`web` guard) and `role_has_permissions` for `admin`, `system_preset_admin`, `system_preset_manager` (all 4), `system_preset_pos_operator` (`open_cash_drawer_manual`), and `system_preset_accountant` (`view_all_pos_shifts`); resets Spatie cache. | Low risk. Account Owner-only Payment Methods restriction is unaffected. `down()` deletes these 4 permissions and pivot rows. |
| 10 | [`2026_12_25_100005_add_idempotency_to_cash_drawer_events.php`](file:///Users/macminim4/Projects/StockMate/database/migrations/2026_12_25_100005_add_idempotency_to_cash_drawer_events.php) | Adds `payload_hash` (`varchar(64)`) to `cash_drawer_events` and `cash_drawer_movements`, and unique constraint `cde_tenant_actor_idem_unique` on `['tenant_id', 'actor_user_id', 'idempotency_key']`. | **DDL:** 2 additive nullable columns + 1 unique index. **Data/Perms:** None (`cash_drawer_events` is newly created and empty). **Destructive:** None on `up()`. | Low risk. `down()` drops unique index and `payload_hash` in separate `Schema::table()` closures (verified rollback/re-apply in PHPUnit). |

---

## 3. Dependency & Execution Order Verification

The lexicographical filename order executed by `php artisan migrate` matches all schema dependencies cleanly:

1. **`2026_12_24_000001–000005` run first:** Establish `lifecycle_audit_logs` (needed when Cash Drawer reconciliations call `LifecycleAuditService::record()`), master/transaction lifecycle columns (needed for `Sale::lifecycleActive()` / `SaleReturn::lifecycleActive()`), FK cascade hardening (`0` orphans verified), and lifecycle permissions.
2. **`2026_12_25_100001` runs before `100002–100005`:**
   - `100002` checks `Schema::hasTable('pos_register_shifts')` before attaching FKs on `sales_payments.shift_id` and `sales_return.shift_id` (requires `100001` first).
   - `100003` seeds `currency_denominations` created in `100001`.
   - `100004` has no table ordering conflict with `100001–100003` and runs cleanly before `100005`.
   - `100005` adds `payload_hash` and `cde_tenant_actor_idem_unique` to `cash_drawer_events` & `cash_drawer_movements` created in `100001`.
3. **Rollback Order (`migrate:rollback`):** If rolled back immediately after running, all 10 migrations share one batch and revert cleanly in reverse order (`100005 -> 100004 -> 100003 -> 100002 -> 100001 -> 000005 -> 000004 -> 000003 -> 000002 -> 000001`), respecting all FK drops before table drops.

---

## 4. Captured `php artisan migrate --pretend` Output (`digital_inventory_pos_app`)

Executed `docker exec digital_inventory_pos_app php artisan migrate --pretend` cleanly (exit code `0`). Full output summary (`184` lines in run log):

### Observed DDL Emitted

- **`2026_12_24_000001_create_lifecycle_audit_and_approval_tables`**: Emitted full `CREATE TABLE lifecycle_audit_logs (...)` + 11 `ALTER TABLE ... ADD INDEX` statements, and `CREATE TABLE lifecycle_approval_requests (...)` + 12 `ALTER TABLE ... ADD INDEX` statements.
- **`2026_12_25_100001_create_cash_drawer_foundation_tables`**: Emitted full `CREATE TABLE` + index + FK statements for all 8 tables (`currency_denominations`, `pos_register_terminals`, `pos_register_shifts`, `cash_counts`, `cash_count_items`, `cash_drawer_movements`, `cash_drawer_devices`, `cash_drawer_events`), verifying valid MySQL 8 SQL generation matching `utf8mb4_unicode_ci`.

### Technical Note on Migrations `000002–000005` & `100002–100005` Under `--pretend`

In Laravel 10, `Connection::pretend()` intercepts `SELECT` queries too (`DB::select()` returns `[]`), so `Schema::hasTable(...)` calls evaluate to `false` during `--pretend`:
- Migrations creating new tables guarded by `if (! Schema::hasTable(...))` (`000001`, `100001`) evaluated `! false === true` and emitted all `CREATE TABLE` SQL.
- Migrations altering or seeding tables guarded by `if (! Schema::hasTable(...)) continue/return` (`000002`, `000003`, `000004`, `000005`, `100002`, `100003`, `100004`, `100005`) emitted their `information_schema.tables` probe queries and skipped their closures during pretend mode.
- **Direct Pre-Flight Verification Performed to Compensate:** Because `--pretend` skipped those closures, read-only SQL checks were run directly against live `digital_inventory_pos`:
  - Confirmed `0` orphan records across all 43 FK pairs in `000004` (all 43 currently `ON DELETE CASCADE`).
  - Confirmed `0` orphan `sales_return.payment_type` values vs `payment_methods.id` for `100002`.
  - Confirmed `0` existing Cash Drawer columns/tables that could conflict with `100001–100005`.

```text
Key excerpt from docker exec digital_inventory_pos_app php artisan migrate --pretend:
  2026_12_24_000001_create_lifecycle_audit_and_approval_tables ............... create table `lifecycle_audit_logs`, create table `lifecycle_approval_requests`
  2026_12_24_000002..000005 ................................................. information_schema.tables checks (pretend-mode Schema::hasTable short-circuit)
  2026_12_25_100001_create_cash_drawer_foundation_tables ..................... create table `currency_denominations`, `pos_register_terminals`, `pos_register_shifts`, `cash_counts`, `cash_count_items`, `cash_drawer_movements`, `cash_drawer_devices`, `cash_drawer_events` (+ all indexes & FKs)
  2026_12_25_100002..100005 ................................................. information_schema.tables checks (pretend-mode Schema::hasTable short-circuit)
```

---

## 5. Local Backup Verification & Mandatory Pre-Migration Backup Plan

### Current Backup Status

- **Restorable Up-to-Date Backup Found:** **NO**
- Inspected [`storage/app/backups/system/`](file:///Users/macminim4/Projects/StockMate/storage/app/backups/system/): only contains legacy `.smb` backup archives dated `2026-11-27` and `2026-12-18` (prior to migration batches `17–36` run between `2026-12-19` and `2026-12-25`). No `.sql`, `.sql.gz`, or `.dump` snapshot of current `digital_inventory_pos` exists.
- Confirmed `/usr/bin/mysqldump` is installed inside `digital_inventory_pos_mysql`.

### Pre-Migration Backup & Restore Plan (Required Before Running `migrate`)

1. **Create Timestamped Pre-Migration Dump** (outside Git working tree, reading credentials inside container environment without exposing secrets in shell arguments or logs):
   - Dump `digital_inventory_pos` inside `digital_inventory_pos_mysql` using `mysqldump --single-transaction --routines --triggers --hex-blob` compressed to an untracked backup path (e.g., `/tmp/digital_inventory_pos_pre_cd_migrate_20261225.sql.gz`).
2. **Verify Restorability Before Migrating:**
   - Confirm non-zero compressed size and valid gzip integrity (`gzip -t`), and verify dump footer contains `-- Dump completed`.
3. **Execute Pending Migrations Inside Container:**
   - Run `docker exec digital_inventory_pos_app php artisan migrate`
   - Clear permission/config caches: `docker exec digital_inventory_pos_app php artisan permission:cache-reset`
4. **Post-Migration Sanity Checks:**
   - Verify `docker exec digital_inventory_pos_app php artisan migrate:status` shows all 10 migrations as `Ran`.
   - Verify `currency_denominations` contains seeded defaults for `INR`, `USD`, `BDT` (`BDT`/`USD`/`INR`), and verify Cash Drawer Settings UI custom denomination save succeeds.
5. **Restore Procedure (If Needed):**
   - Decompress snapshot and restore into `digital_inventory_pos` inside `digital_inventory_pos_mysql` (after stopping queue/app writes, and dropping any newly created batch-37 tables if performing a full point-in-time restore).

---

## 6. Final GO / NO-GO Decision

- **Current Status:** **NO-GO** until Step 1 & Step 2 of Section 5 (verified local `mysqldump` snapshot) are executed.
- **Post-Backup Status:** **GO** to execute `docker exec digital_inventory_pos_app php artisan migrate` and `permission:cache-reset` against local `digital_inventory_pos`.

Waiting for your explicit approval before taking the local backup and running migrations.
