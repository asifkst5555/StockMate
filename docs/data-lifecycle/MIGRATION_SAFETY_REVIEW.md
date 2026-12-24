# Migration Safety Review (`2026_12_24_000001` – `2026_12_24_000005`)

- **Review Timestamp:** `2026-12-24 11:39 +06:00`
- **Target Release Commit:** `694a6f0`
- **Verified Engines:** Disposable MySQL `8.0` (`up`, `rollback --step=5`, `re-up`, plus backup/restore drill) and production read-only schema audit on `12.3.4-MariaDB-log` (`u776743488_pos`).

---

## 1. Per-Migration Risk & Schema Assessment

| Order | Migration | Tables Created / Modified | Columns / Constraints / Indexes Added | Existing Data Dependency | Rollback Behavior (`down()`) & Info-Loss Risk | Locking / Downtime & Execution Risk |
| --- | --- | --- | --- | --- | --- | --- |
| 1 | `2026_12_24_000001_create_lifecycle_audit_and_approval_tables` | Creates `lifecycle_audit_logs`, `lifecycle_approval_requests` | PKs, tenant/store/entity/action/status/expires/correlation indexes (`lal_*`, `lar_*`) | None (`Schema::hasTable` guarded) | Drops both new tables (`DropIfExists`). **Low risk** before feature usage; if rolled back after usage, audit & approval records are lost. | **Low** (< 0.2s metadata-only `CREATE TABLE`). |
| 2 | `2026_12_24_000002_add_archive_lifecycle_columns_to_master_tables` | Modifies `10` full-archive tables (`main_products`, `product_categories`, `brands`, `units`, `base_units`, `variations`, `customers`, `suppliers`, `expense_categories`, `coupon_codes`) & `6` metadata-only tables (`products`, `warehouses`, `payment_methods`, `taxes`, `users`, `stores`) | Adds `is_active` (`default 1` + `*_is_active_idx`), `archived_at`, `archived_by`, `archive_reason` (guarded by `hasColumn`) | Production `products` already has `is_active` & `archived_at`; `up()` safely skips them | Drops `archive_reason`, `archived_by`, `archived_at`, and `is_active` (with index drop). **CAVEAT:** `down()` also drops pre-existing `products.archived_at` (currently `0` non-null rows in prod). | **Low** (< 0.5s; max table `1,128` rows under `InnoDB`). Runs inside maintenance window. |
| 3 | `2026_12_24_000003_add_document_lifecycle_columns_to_transaction_tables` | Modifies `9` transaction tables (`sales`, `sales_return`, `purchases`, `purchases_return`, `adjustments`, `transfers`, `expenses`, `quotations`, `sales_payments`) + `inventory_cost_layers` | Adds `lifecycle_state` (`default 'posted'`), `voided_at/by`, `reversed_at/by`, `lifecycle_reason`, `reverses_id`; `sales_payments.entry_type/reverses_payment_id`; `inventory_cost_layers.status/reversed_at` + indexes; backfills `NULL -> 'posted'`/`'payment'` | Legacy rows get `'posted'`/`'payment'`/`'active'` automatically (`0` incompatible rows in prod) | Drops added columns & indexes cleanly (`try/catch` index drops). Reversing after users void/reverse transactions discards state tags (compensating rows remain in ledger tables). | **Low** (< 0.5s; max table `310` sales rows in prod). |
| 4 | `2026_12_24_000004_harden_foreign_keys_to_prevent_destructive_cascades` | Modifies FKs across `25` parent/child tables (`43` constraint pairs total; MySQL/MariaDB only) | Replaces `ON DELETE CASCADE` with `ON DELETE RESTRICT` while preserving `UPDATE_RULE` (`CASCADE`) | **Zero orphans verified (`ORPHANS=[]`)** in `u776743488_pos`; aborts with `RuntimeException` if any orphan count > `0` before altering FKs | Reverses order and converts `RESTRICT` -> `CASCADE` via `findForeignKey()`. **No row data lost on rollback.** | **Low-Medium** (~1s on `1,128`–`2,426` rows, acquires metadata locks during FK swap; **must run inside `php artisan down`**). |
| 5 | `2026_12_24_000005_seed_lifecycle_permissions` | Reads/writes `permissions`, `roles`, `role_has_permissions` | Seeds `17` granular lifecycle permissions and attaches mapped sets to `admin`, `system_preset_admin`, `system_preset_manager`, `system_preset_inventory_staff`, `system_preset_accountant`; resets Spatie cache | Preserves `system_preset_pos_operator` and existing custom roles untouched | Deletes only the `17` seeded permissions & pivot rows from `role_has_permissions`/`model_has_permissions`; clears cache. **No existing permissions lost.** | **Low** (< 0.2s; `117` permissions, `12` roles). |

---

## 2. MariaDB 12.3.4 Compatibility Notes

- `DB::getDriverName()` returns `'mysql'` on both MySQL `8.0` and MariaDB `12.3.4`.
- The exact `information_schema.KEY_COLUMN_USAGE JOIN information_schema.REFERENTIAL_CONSTRAINTS` metadata query in `2026_12_24_000004::findForeignKey()` was executed read-only against production `12.3.4-MariaDB-log` and returned all `43` constraints (`CONSTRAINT_NAME:CASCADE/CASCADE`) cleanly.
- Disposable MySQL `8.0` verification (`digital_inventory_pos_testing`): `migrate --force` -> `db:seed --force` -> `migrate:rollback --step=5 --force` -> `migrate --force` passed with zero errors and preserved seeded `users` (`2`) and `stores` (`1`).

## 3. Verdict

**PASS — SAFE WITH MAINTENANCE WINDOW & SNAPSHOT GATE:** Ordered cleanly (`000001` -> `000005`), orphan-guarded prior to FK swaps, and tested up/down cleanly. Avoid raw `migrate:rollback --step=5` after live use if preserving `products.archived_at` or post-release audit/reversal history is required (use application-level rollback or database restoration rules per `ROLLBACK_RUNBOOK.md`).
