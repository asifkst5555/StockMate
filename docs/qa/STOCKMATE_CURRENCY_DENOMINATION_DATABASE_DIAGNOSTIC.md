# STOCKMATE — CURRENCY DENOMINATIONS DATABASE ERROR DIAGNOSTIC

**Date:** 2026-12-25  
**Repository:** `/Users/macminim4/Projects/StockMate` (`main` @ `54fe961be8fef291388567d2129a595b4fdf7956`)  
**Reported Error:**  
`SQLSTATE[42S02]: Base table or view not found: 1146 Table 'digital_inventory_pos.currency_denominations' doesn't exist`  
**Investigation Mode:** Strict read-only inspection (no migrations executed, no schema/records modified, no code edited, no production access).

---

## 1. Exact Root Cause

The error is caused by **unapplied Cash Drawer migrations** on the active local Docker MySQL development database (`digital_inventory_pos`):

1. **Unapplied Migrations (`Pending`):** All five Cash Drawer migrations (`2026_12_25_100001` through `2026_12_25_100005`) have **never been executed** against `digital_inventory_pos` (all show `Pending` in `php artisan migrate:status` inside the running `digital_inventory_pos_app` container).
2. **UI Mutation Endpoint Trigger:** Read endpoints (`GET /api/pos-settings` and `GET /api/denominations`) guard against a missing table via `Schema::hasTable('currency_denominations')` inside [`DenominationService::getStoreCatalog()`](file:///Users/macminim4/Projects/StockMate/app/Services/CashDrawer/DenominationService.php#L172-L178), returning an empty list silently so Cash Drawer Settings can render. However, write/mutation endpoints in [`DenominationAPIController.php`](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/DenominationAPIController.php#L77-L166) query `CurrencyDenomination` directly without a table check. Saving a custom denomination (`POST /api/denominations`) or clicking Restore Defaults (`POST /api/denominations/reset-defaults`) immediately triggers SQL error `1146`.

This is **not** caused by a wrong database connection, a partial/failed migration rollback, or a mismatch in model/table/scope naming.

---

## 2. Diagnostic Evidence

### 2.1 Active Local Database Connection & Container Topology (No Secrets Exposed)

Inspected via Laravel runtime configuration inside `digital_inventory_pos_app` (`docker ps` showed two local containers running: `digital_inventory_pos_app` on `127.0.0.1:8000` and `digital_inventory_pos_mysql` on `127.0.0.1:3306`):

| Setting | Observed Value |
|---|---|
| `app.env` | `local` |
| `database.default` | `mysql` |
| Driver | `mysql` |
| Host | `mysql` (Docker Compose service name) |
| Port | `3306` |
| Active Database (`getDatabaseName()`) | `digital_inventory_pos` |

*Note:* Running `php artisan` directly from the macOS host raises `SQLSTATE[HY000] [2002] php_network_getaddresses: getaddrinfo for mysql failed` because `mysql` only resolves inside the Docker Compose bridge network (`digital_inventory_pos_app`), not on the host OS unless targeting `127.0.0.1`.

### 2.2 Exact Laravel Log Proof (`storage/logs/laravel.log`)

[`laravel.log`](file:///Users/macminim4/Projects/StockMate/storage/logs/laravel.log#L139484-L139498) captured the exact failure during local UI usage:

- `2026-12-25 09:18:56 UTC` (`15:18:56 +06:00`) & `2026-12-25 09:20:54 UTC` (`15:20:54 +06:00`):  
  `DenominationAPIController->store()` line `77` (`CurrencyDenomination::updateOrCreate(...)`) executed:  
  `select * from currency_denominations where (tenant_id = f58e82d5-2dd0-460a-be33-2a6b8cda9ad1 and currency_id = 2 and value_minor = 10000) limit 1`  
  and failed with `1146 Table 'digital_inventory_pos.currency_denominations' doesn't exist`.
- Earlier trace at line `124876` also recorded `delete from currency_denominations` from [`DenominationAPIController::resetDefaults()`](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/DenominationAPIController.php#L164-L166).

### 2.3 Migration Status (`docker exec digital_inventory_pos_app php artisan migrate:status`)

- **Latest executed migration:** Batch `36` — `2026_12_25_000002_make_warehouse_optional_columns_nullable` (`Ran`).
- **Pending Cash Drawer migrations (all 5 unapplied):**
  1. `2026_12_25_100001_create_cash_drawer_foundation_tables` — **`Pending`**
  2. `2026_12_25_100002_add_cash_drawer_columns_to_existing_tables` — **`Pending`**
  3. `2026_12_25_100003_seed_default_currency_denominations` — **`Pending`**
  4. `2026_12_25_100004_seed_cash_drawer_permissions` — **`Pending`**
  5. `2026_12_25_100005_add_idempotency_to_cash_drawer_events` — **`Pending`**
- **Also `Pending` (Data Lifecycle migrations):**
  - `2026_12_24_000001_create_lifecycle_audit_and_approval_tables` through `2026_12_24_000005_seed_lifecycle_permissions` (all 5 **`Pending`**). Note that Cash Drawer shift reconciliation ([`CashDrawerShiftService::reconcileShift()`](file:///Users/macminim4/Projects/StockMate/app/Services/CashDrawer/CashDrawerShiftService.php#L632-L648)) calls `LifecycleAuditService::record()`, which writes to `lifecycle_audit_logs` (`2026_12_24_000001`), and `POSRegisterAPIController::getRegisterData()` / `CashDrawerShiftService` scope active sales via `Sale::lifecycleActive()`.

### 2.4 Local Database Schema Inspection (`digital_inventory_pos`)

Checked read-only inside `digital_inventory_pos_app` against `digital_inventory_pos`:

- **Cash Drawer tables present (`8 / 8` missing):**
  - `currency_denominations`: **missing**
  - `pos_register_terminals`: **missing**
  - `pos_register_shifts`: **missing**
  - `cash_counts`: **missing**
  - `cash_count_items`: **missing**
  - `cash_drawer_movements`: **missing**
  - `cash_drawer_devices`: **missing**
  - `cash_drawer_events`: **missing**
- **Cash Drawer extension columns present (`7 / 7` missing):**
  - `payment_methods.drawer_impact_type`: **missing**
  - `pos_register.shift_id`: **missing**
  - `sales_payments.shift_id`, `sales_payments.tendered_amount`: **missing**
  - `sales_return.shift_id`: **missing**
  - `cash_drawer_events.payload_hash`, `cash_drawer_movements.payload_hash`: **missing**
- **Cash Drawer permissions seeded (`4 / 4` missing):**
  - `open_cash_drawer_manual`, `record_cash_drawer_in_out`, `view_all_pos_shifts`, `approve_shift_reconciliation`: **all missing**.
- **Prerequisite tables & FK compatibility:**
  - `currencies` exists (`id=1 INR`, `id=2 USD`, `id=3 BDT`; `id` is `bigint unsigned`) and `tenants` exists (`167` rows; `id` is `varchar(255)`, `utf8mb4`, `utf8mb4_unicode_ci`).
  - `warehouses.id`, `users.id`, `pos_register.id` are `bigint unsigned` (`InnoDB`, `utf8mb4_unicode_ci`).
  - All foreign keys and types defined in [`2026_12_25_100001_create_cash_drawer_foundation_tables.php`](file:///Users/macminim4/Projects/StockMate/database/migrations/2026_12_25_100001_create_cash_drawer_foundation_tables.php#L14-L41) match the local MySQL schema cleanly.

### 2.5 Model, Tenant Scope, Relationship & API Query Verification

- [`CurrencyDenomination.php`](file:///Users/macminim4/Projects/StockMate/app/Models/CurrencyDenomination.php#L14-L53): Uses `$table = 'currency_denominations'`, belongsTo `Currency::class` (`currency_id`), and defines `scopeForCurrencyAndTenant()` (`currency_id` + `tenant_id` or `NULL`).
- [`DenominationService.php`](file:///Users/macminim4/Projects/StockMate/app/Services/CashDrawer/DenominationService.php#L106-L216): Resolves store currency from tenant setting `'currency'` (fallback `USD` / first currency) and queries `currency_denominations` by `currency_id` + `(tenant_id = ? OR tenant_id IS NULL)`, guarded by `Schema::hasTable('currency_denominations')`.
- [`SettingAPIController::getPosSettings()`](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/SettingAPIController.php#L298-L315) & [`DenominationAPIController::index()`](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/DenominationAPIController.php#L18-L45): Call `DenominationService::getStoreCatalog()` (safe no-op when table is absent).
- [`DenominationAPIController`](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/DenominationAPIController.php#L77-L166): `store()` (line `77`), `update()` (line `109`), and `resetDefaults()` (line `164`) query `CurrencyDenomination` without a missing-table check, throwing `SQLSTATE[42S02]` when triggered in Cash Drawer Settings.

---

## 3. Affected Components

Because **all 8 Cash Drawer tables**, **all 7 extension columns**, and **all 4 Cash Drawer permissions** are unapplied in `digital_inventory_pos`, every runtime Cash Drawer write/read path beyond default-OFF settings is affected:

- **Cash Drawer Settings UI:** Custom denomination creation (`POST /api/denominations`), denomination toggling (`PUT /api/denominations/{id}`), denomination reset (`POST /api/denominations/reset-defaults`), terminal provisioning (`POST /api/pos-terminals`), and device upsert/health (`POST /api/cash-drawer/device-settings`).
- **POS Shift & Ledger Operations:** Shift open/close/current/reconciliation (`pos_register_shifts`), Cash In/Out (`cash_drawer_movements`), cash counts (`cash_counts`, `cash_count_items`), and drawer audit events (`cash_drawer_events`).
- **Reconciliation & Lifecycle Audit:** `POST /api/pos-shifts/{id}/reconcile` (`lifecycle_audit_logs` from pending `2026_12_24_000001`).

---

## 4. Safest Recommended Remediation (For Approval Before Execution)

1. **Take a safety backup/dump of local MySQL `digital_inventory_pos`** prior to migrating (`mysqldump` inside `digital_inventory_pos_mysql` to a local ignored backup path).
2. **Verify pending migration order & run migrations inside the Docker app container** (not directly on host where `mysql` DNS does not resolve):
   - Preview exact pending list & SQL without applying:
     `docker exec digital_inventory_pos_app php artisan migrate:status`
     `docker exec digital_inventory_pos_app php artisan migrate --pretend`
   - After reviewing `--pretend` output (confirming both `2026_12_24_*` Data Lifecycle and `2026_12_25_100001–100005` Cash Drawer migrations are intended for this local DB), run:
     `docker exec digital_inventory_pos_app php artisan migrate`
   - Clear permission & config caches inside the container:
     `docker exec digital_inventory_pos_app php artisan permission:cache-reset`
   *(If only Cash Drawer migrations should be applied first without `2026_12_24_*`, note that `CashDrawerShiftService::reconcileShift()` audits into `lifecycle_audit_logs` from `2026_12_24_000001` and `Sale`/`SaleReturn` queries depend on `2026_12_24_*` schema; applying all pending local migrations together keeps Cash Drawer + Lifecycle consistent.)*
3. **Post-migration verification:**
   - Re-run `docker exec digital_inventory_pos_app php artisan migrate:status` and confirm `2026_12_25_100001`–`100005` all show `Ran`.
   - Confirm `currency_denominations` is populated for `INR`, `USD`, and `BDT` (`2026_12_25_100003`) and test opening POS Settings -> Cash Drawer Settings (`GET /api/denominations`, toggling/adding a custom denomination).
4. **Optional defensive hardening (if desired later):** Add graceful `422`/`503` handling or `Schema::hasTable('currency_denominations')` checks in `DenominationAPIController` (`store`, `update`, `resetDefaults`) so unmigrated environments surface a clear setup message instead of an unhandled SQL exception.
