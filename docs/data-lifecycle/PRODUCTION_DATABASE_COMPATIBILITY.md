# Production Database Compatibility Audit (`u776743488_pos`)

- **Audit Timestamp:** `2026-12-24 11:37 +06:00` (`2026-12-24T05:37Z`)
- **Target Host & DB:** `hostinger-stockmate` -> `u776743488_pos` (**READ-ONLY audit; zero mutations executed**)
- **Engine / Charset:** `12.3.4-MariaDB-log` (`InnoDB`, `ROW_FORMAT=Dynamic`, `utf8mb4` / `utf8mb4_unicode_ci`)
- **Audit Method:** Bootstrapped Laravel read-only CLI query via `Illuminate\Support\Facades\DB` & `Schema` + `information_schema` inspection; `.env` was never opened, read, or printed; no customer PII or credentials inspected or output.

---

## 1. Schema & Row Count Compatibility

- **Total Current Production Tables (`u776743488_pos` SQL dump check):** `118` tables.
- **New Tables Required by `2026_12_24_000001`:** `lifecycle_audit_logs` and `lifecycle_approval_requests` — **both currently absent** (`MISSING_TABLES=["lifecycle_audit_logs","lifecycle_approval_requests"]`), zero name conflicts.
- **Verified Live Row Counts Across Target Tables:**
  - Master tables: `main_products=1084`, `products=1128`, `product_categories=109`, `brands=461`, `units=56`, `base_units=31`, `variations=2`, `customers=161`, `suppliers=63`, `expense_categories=33`, `coupon_codes=0`, `warehouses=16`, `payment_methods=47`, `taxes=0`, `users=13`, `stores=8`, `plans=3`.
  - Transaction & ledger tables: `sales=310` (all `status=1`), `sales_payments=306`, `sales_return=13`, `purchases=70` (`status 1=58, 2=6, 3=6`), `purchases_return=3`, `adjustments=21`, `transfers=25`, `expenses=70`, `quotations=0`, `holds=0`, `pos_register=6` (`open=6, closed=0`), `manage_stocks=1221`, `stock_movements=2426`, `inventory_cost_layers=4`, `subscriptions=4`, `transactions=0`.
  - RBAC tables: `permissions=117`, `roles=12` (`admin`, `superadmin`, `system_preset_admin`, `system_preset_manager`, `system_preset_pos_operator`, `system_preset_inventory_staff`, `system_preset_accountant`, `freshmart_branch_manager`, `freshmart_cashier`, `freshmart_inventory_officer`, `Md. Abdur Rahman`, `The Lounge by Hishna`).

---

## 2. Existing Columns, Constraints, and Legacy Data Checks

| Check | Result | Compatibility Impact |
| --- | --- | --- |
| Existing archive columns (`000002`) | `products.is_active`, `products.archived_at` already exist (`0` inactive, `0` archived); all other target columns absent | Migration uses `if (! Schema::hasColumn(...))` so only `archived_by` and `archive_reason` are added to `products`; zero conflict on `up()`. *(See Migration Review for `down()` caveat on `products.archived_at`.)* |
| Existing transaction columns (`000003`) | `EXISTING_TX_COLS=[]` across all `9` transaction tables; `inventory_cost_layers` lacks `status`/`reversed_at` | Clean additive migration with safe backfill defaults (`lifecycle_state='posted'`, `entry_type='payment'`, `status='active'`). |
| Existing lifecycle permissions (`000005`) | `EXISTING_LIFECYCLE_PERMS=[]` (`0` of `17` present) | Safe idempotent insert + role assignment for `admin` + predefined `system_preset_*` roles (preserving `system_preset_pos_operator` unchanged). |
| Orphan record scan across all `43` FK pairs (`000004`) | **`ORPHANS=[]` (`0` orphaned records across every pair)** | All `43` `ALTER TABLE ... ON DELETE RESTRICT` constraints can apply without hitting FK data errors. |
| Foreign key current rules (`000004`) | **All `43` target FKs exist in `u776743488_pos` and are `CASCADE / CASCADE`** | Predictable 1:1 `DROP FOREIGN KEY` + `ADD CONSTRAINT ... ON DELETE RESTRICT ON UPDATE CASCADE` hardening on MariaDB InnoDB. |
| Negative stock & negative FIFO layers | `NEG_STOCK=0`, `NEG_LAYERS=0` | Clean starting ledger state. |
| Index key length / InnoDB format | All sampled tables use `InnoDB` + `ROW_FORMAT=Dynamic`, `utf8mb4_unicode_ci` | Composite indexes (largest: `lal_tenant_entity_idx` `<= 1532 bytes`) are well within `InnoDB` `3072`-byte limit. |

---

## 3. Verdict

**PASS — COMPATIBLE:** Production `u776743488_pos` (`12.3.4-MariaDB-log`) has `0` orphan rows, `0` column name collisions on `up()`, `0` negative stocks/FIFO layers, and all `43` target cascade FKs verified present and eligible for `ON DELETE RESTRICT` hardening.
