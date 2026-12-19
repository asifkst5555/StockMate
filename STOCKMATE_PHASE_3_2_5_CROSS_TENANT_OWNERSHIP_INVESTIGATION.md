# StockMate Phase 3.2.5 — Cross-Tenant Legacy Purchase Ownership Investigation

- **Date:** 2026-12-19
- **Project:** `/Users/macminim4/Projects/StockMate_Final`
- **Branch:** `fix/profit-calculation-and-user-role`
- **Database Inspected (Read-Only):** `digital_inventory_pos` (`115` `purchases`, `324` `purchase_items`)
- **Mode:** **STRICT READ-ONLY** (Zero source edits, zero DB writes/migrations/reassignments, zero Git/Production actions)
- **Reviewed Baseline:**
  - [STOCKMATE_PHASE_3_2_3_FINAL_IMPLEMENTATION_READINESS_REVIEW.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_PHASE_3_2_3_FINAL_IMPLEMENTATION_READINESS_REVIEW.md)
  - [STOCKMATE_PHASE_3_2_4_HISTORICAL_SIGNOFF_AUDIT.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_PHASE_3_2_4_HISTORICAL_SIGNOFF_AUDIT.md)

---

## Final Decision

**PARTIALLY RESOLVED — MANUAL REVIEW REQUIRED**

**Confirmed Origin:** All `8` `NULL`-tenant purchases (`#332, #361, #410, #446, #478, #514, #550, #598`) are **verified PHPUnit test artifacts** created by `Tests\Feature\PhaseC2Batch5ABackendTest::test_unit_deletion_reference_protection()` ([PhaseC2Batch5ABackendTest.php](file:///Users/macminim4/Projects/StockMate_Final/tests/Feature/PhaseC2Batch5ABackendTest.php#L381-L419)) during historical unrolled-back local test runs on `2026-11-25` and `2026-11-26`.  
**Unresolved Conflict:** While the header/supplier/warehouse/store/unit ownership matches ephemeral test tenants `c2b5_tA_<token>` (`100%` confirmed), each child `purchase_items` row still carries `product_id = 312` (`Miniket Rice 1kg` / `FMC-001`, belonging to tenant `afa562da-b1d3-40e7-9889-8b44d7ed0379`) due to an unscoped `Product::first()->id` fixture call—so blindly assigning `purchases.tenant_id = c2b5_tA_<token>` without operator sign-off on the cross-tenant child item would leave cross-tenant item contamination in `purchase_items`.

---

## 1. Confirmed Root Cause (Code-Level + Database Evidence)

Two independent code behaviors in [PhaseC2Batch5ABackendTest.php](file:///Users/macminim4/Projects/StockMate_Final/tests/Feature/PhaseC2Batch5ABackendTest.php#L409-L418), [Purchase.php](file:///Users/macminim4/Projects/StockMate_Final/app/Models/Purchase.php#L82-L100), and [Multitenantable.php](file:///Users/macminim4/Projects/StockMate_Final/app/Traits/Multitenantable.php#L10-L23) explain every anomalous column:

1. **Why `purchases.tenant_id` Stored `NULL` (Despite Test Passing `'tenant_id' => $this->tenantAId`):**
   - `PhaseC2Batch5ABackendTest::test_unit_deletion_reference_protection()` ran `Purchase::withoutGlobalScopes()->create(['tenant_id' => $this->tenantAId, 'supplier_id' => $this->supplierA->id, 'warehouse_id' => $this->warehouseA->id, 'date' => now(), 'status' => Purchase::RECEIVED, 'grand_total' => 100])` (`lines 409–412`).
   - Unlike `Supplier::$fillable`, `Warehouse::$fillable`, and `Unit::$fillable`, **`App\Models\Purchase::$fillable` ([Purchase.php](file:///Users/macminim4/Projects/StockMate_Final/app/Models/Purchase.php#L82-L100)) omits `'tenant_id'`**, causing Eloquent mass-assignment to discard `'tenant_id' => $this->tenantAId`.
   - `Multitenantable::saving()` only auto-populates `tenant_id` when `Auth::hasUser()` is true ([Multitenantable.php](file:///Users/macminim4/Projects/StockMate_Final/app/Traits/Multitenantable.php#L18-L22)). Because `test_unit_deletion_reference_protection()` had **no `Sanctum::actingAs(...)`**, `purchases.tenant_id` remained `NULL`. *(By contrast, sibling test `test_supplier_report_aggregation_optimization()` at lines `489–499`, which created `c2b5` purchases `#334/#335`, `#363/#364`, ..., `#600/#601` for `$100.50` / `$250.25`, called `Sanctum::actingAs($this->adminA)` first, so `Multitenantable` populated `purchases.tenant_id = c2b5_tA_*`.)*

2. **Why `purchase_items.product_id = 312` (`Miniket Rice 1kg`, `afa562da-b1d3-40e7-9889-8b44d7ed0379`):**
   - Line `414` executed `'product_id' => $product = Product::first()->id` with no authenticated user (`Auth::hasUser() === false`) and no tenant filter.
   - `SELECT * FROM products ORDER BY id LIMIT 1` returned **`products.id = 312`** (`MIN(products.id)` in `digital_inventory_pos`, created `2026-11-23 07:45:37` for tenant `afa562da-b1d3-40e7-9889-8b44d7ed0379`).
   - Meanwhile, every `c2b5_tA_<token>` tenant had its own isolated products created at the exact same timestamp (`SeedProd_<token>` and `P_<token>`, e.g., `#2434` / `#2435` for `2nd3c4lc`), proving `#312` is a fixture lookup defect, **not** a genuine business transaction or production data importer failure.

3. **Why Zero Financial / Inventory Footprint Exists:**
   - All `8` purchases were inserted via raw `Eloquent::create()` (bypassing `PurchaseRepository`, `StockMovementService`, and `InventoryCostingService`), leaving `paid_amount = NULL`, `received_amount = NULL`, `payment_status = NULL`, `payment_type = NULL`, `reference_code = NULL`, `0` `stock_movements`, `0` `inventory_cost_layers`, `0` `manage_stocks` entries, and `0` `purchases_return` rows.

---

## 2. Historical Import Logs, Audit Trails & Scope Across All `115` Purchases

### 2.1 Import & Audit Trail Inspection
- `import_jobs` (`0` rows), `import_job_records` (`0` rows), `import_job_errors` (`0` rows), `transactions` (`0` rows), `jobs` (`0` rows), `failed_jobs` (`0` rows), `export_jobs` (`0` rows).
- `product_imports` (`2` rows, IDs `#1–#2` on `2026-11-29 17:15:47` & `17:16:04` for tenant `42446254…`, `real_e2e_import.csv`, both `failed`), `product_import_errors` (`4` rows) — completely unrelated to `#332..#598`.
- `system_notifications` (`55` rows; `0` matching `c2b5`), `storage/app/` contains no import CSVs referencing `332..598` or `c2b5`, and `laravel.log` shows no import trail for these IDs.

### 2.2 Global Scan of All `115` Purchases & `324` `purchase_items`
- **Cross-tenant mismatch query across ALL `324` `purchase_items` and `115` `purchases`:**
  - Header/item cross-tenant mismatches (`purchase.tenant_id != product.tenant_id` OR `purchase.tenant_id != supplier.tenant_id` OR `purchase.tenant_id != warehouse.tenant_id` OR `supplier.tenant_id != unit.tenant_id`): **exact count = `8`** (exclusively `#332, #361, #410, #446, #478, #514, #550, #598`).
  - `purchases` with `tenant_id IS NULL`: **exact count = `8`** (exclusively those same `8` rows).
  - Total occurrences of `purchase_items.product_id = 312`: **`9` items**: `#75` (`purchase_id = 76 PU-FMC-0001`, legitimate `afa562da-b1d3-40e7-9889-8b44d7ed0379` purchase) + the **`8` test items** (`#614, #642, #690, #725, #756, #791, #826, #873`).
  - **Conclusion on Product Mapping Scope:** The `Product::first()->id` cross-tenant defect affects **ONLY these `8` test purchases** (`0` real business purchases affected).

---

## 3. Row-by-Row Evidence Matrix

All `8` rows share identical quantitative attributes (`grand_total = 100`, `status = 1 (RECEIVED)`, `paid_amount = NULL`, `received_amount = NULL`, `partial_amount = NULL`, `payment_status = NULL`, `payment_type = NULL`, `reference_code = NULL`, `quantity = 10`, `product_cost = 10`, `net_unit_cost = 10`, `sub_total = 100`, `tax_type = 1`, `discount_type = 1`, `0` stock movements, `0` FIFO layers, `0` ManageStock rows, `0` purchase returns).

| Purchase ID | Created At (`purchases` / `unit` / `prod` match) | Test Token / Header Tenant (`supplier`, `warehouse`, `store`, `unit`, `base_unit`) | Supplier (`ID / Name`) | Warehouse (`ID / Name`) | Store (`stores.id / tenants.store_id`) | Purchase Item (`ID / qty / sub_total / purchase_unit`) | Product Conflict (`product_id=312` Tenant vs Own Tenant Product IDs) | Confidence (Header Origin) | Safe Handling Recommendation |
|---:|---|---|---|---|---|---|---|---|---|
| **332** | `2026-11-25 15:08:11` | `2nd3c4lc` -> `c2b5_tA_2nd3c4lc` | `#518` `C2B5Sup_A_2nd3c4lc` | `#1544` `C2B5WH_A_2nd3c4lc` | `#2221` (`C2B5 Store A 2nd3c4lc`) / `c2b5_sA_2nd3c4lc` | `#614` / `10` / `$100` / `#903 PurU_2nd3c4lc` (base `#1413 Kg_2nd3c4lc`) | `#312 FMC-001` (`afa562da…`) vs own `#2434`, `#2435` | **High (Code-Verified)** for `c2b5_tA_2nd3c4lc` test origin; **Unresolved** child item conflict | **Quarantine & Exclude** (`leave tenant_id = NULL`, `skip` ledger) |
| **361** | `2026-11-25 15:10:54` | `gfpfkwws` -> `c2b5_tA_gfpfkwws` | `#595` `C2B5Sup_A_gfpfkwws` | `#1798` `C2B5WH_A_gfpfkwws` | `#2451` (`C2B5 Store A gfpfkwws`) / `c2b5_sA_gfpfkwws` | `#642` / `10` / `$100` / `#1125 PurU_gfpfkwws` (base `#1585 Kg_gfpfkwws`) | `#312 FMC-001` (`afa562da…`) vs own `#2660`, `#2661` | **High (Code-Verified)** for `c2b5_tA_gfpfkwws` test origin; **Unresolved** child item conflict | **Quarantine & Exclude** (`leave tenant_id = NULL`, `skip` ledger) |
| **410** | `2026-11-25 15:29:13` | `hcwnizoo` -> `c2b5_tA_hcwnizoo` | `#702` `C2B5Sup_A_hcwnizoo` | `#2138` `C2B5WH_A_hcwnizoo` | `#2785` (`C2B5 Store A hcwnizoo`) / `c2b5_sA_hcwnizoo` | `#690` / `10` / `$100` / `#1397 PurU_hcwnizoo` (base `#1783 Kg_hcwnizoo`) | `#312 FMC-001` (`afa562da…`) vs own `#2972`, `#2973` | **High (Code-Verified)** for `c2b5_tA_hcwnizoo` test origin; **Unresolved** child item conflict | **Quarantine & Exclude** (`leave tenant_id = NULL`, `skip` ledger) |
| **446** | `2026-11-25 15:40:09` | `2vnpdmbm` -> `c2b5_tA_2vnpdmbm` | `#788` `C2B5Sup_A_2vnpdmbm` | `#2427` `C2B5WH_A_2vnpdmbm` | `#3052` (`C2B5 Store A 2vnpdmbm`) / `c2b5_sA_2vnpdmbm` | `#725` / `10` / `$100` / `#1643 PurU_2vnpdmbm` (base `#1967 Kg_2vnpdmbm`) | `#312 FMC-001` (`afa562da…`) vs own `#3240`, `#3241` | **High (Code-Verified)** for `c2b5_tA_2vnpdmbm` test origin; **Unresolved** child item conflict | **Quarantine & Exclude** (`leave tenant_id = NULL`, `skip` ledger) |
| **478** | `2026-11-25 16:02:27` | `nxr170cm` -> `c2b5_tA_nxr170cm` | `#871` `C2B5Sup_A_nxr170cm` | `#2689` `C2B5WH_A_nxr170cm` | `#3290` (`C2B5 Store A nxr170cm`) / `c2b5_sA_nxr170cm` | `#756` / `10` / `$100` / `#1871 PurU_nxr170cm` (base `#2139 Kg_nxr170cm`) | `#312 FMC-001` (`afa562da…`) vs own `#3472`, `#3473` | **High (Code-Verified)** for `c2b5_tA_nxr170cm` test origin; **Unresolved** child item conflict | **Quarantine & Exclude** (`leave tenant_id = NULL`, `skip` ledger) |
| **514** | `2026-11-25 16:02:37` | `fc6yoznr` -> `c2b5_tA_fc6yoznr` | `#957` `C2B5Sup_A_fc6yoznr` | `#2965` `C2B5WH_A_fc6yoznr` | `#3512` (`C2B5 Store A fc6yoznr`) / `c2b5_sA_fc6yoznr` | `#791` / `10` / `$100` / `#2112 PurU_fc6yoznr` (base `#2309 Kg_fc6yoznr`) | `#312 FMC-001` (`afa562da…`) vs own `#3735`, `#3736` | **High (Code-Verified)** for `c2b5_tA_fc6yoznr` test origin; **Unresolved** child item conflict | **Quarantine & Exclude** (`leave tenant_id = NULL`, `skip` ledger) |
| **550** | `2026-11-25 16:02:55` | `a5pku8tt` -> `c2b5_tA_a5pku8tt` | `#1043` `C2B5Sup_A_a5pku8tt` | `#3241` `C2B5WH_A_a5pku8tt` | `#3734` (`C2B5 Store A a5pku8tt`) / `c2b5_sA_a5pku8tt` | `#826` / `10` / `$100` / `#2353 PurU_a5pku8tt` (base `#2479 Kg_a5pku8tt`) | `#312 FMC-001` (`afa562da…`) vs own `#3998`, `#3999` | **High (Code-Verified)** for `c2b5_tA_a5pku8tt` test origin; **Unresolved** child item conflict | **Quarantine & Exclude** (`leave tenant_id = NULL`, `skip` ledger) |
| **598** | `2026-11-26 12:59:20` | `s02byyd8` -> `c2b5_tA_s02byyd8` | `#1153` `C2B5Sup_A_s02byyd8` | `#3592` `C2B5WH_A_s02byyd8` | `#4455` (`C2B5 Store A s02byyd8`) / `c2b5_sA_s02byyd8` | `#873` / `10` / `$100` / `#2623 PurU_s02byyd8` (base `#2684 Kg_s02byyd8`) | `#312 FMC-001` (`afa562da…`) vs own `#4337`, `#4338` | **High (Code-Verified)** for `c2b5_tA_s02byyd8` test origin; **Unresolved** child item conflict | **Quarantine & Exclude** (`leave tenant_id = NULL`, `skip` ledger) |

> **Evidence Note:** Every tenant mapping above (`c2b5_tA_<token>`) is established directly via **normalized foreign keys + matching `created_at` timestamps + matching random 8-char tokens** across `suppliers`, `warehouses`, `stores`, `units`, and `base_units`—zero proximity or ID-range guessing was used.

---

## 4. Confirmed Evidence vs. Unresolved Conflicts & Handling Options

| Item | Classification | Detail |
|---|---|---|
| Header origin (`c2b5_tA_<token>` ephemeral test tenant) | **Confirmed** | Same exact 8-character token & creation second across `suppliers`, `warehouses`, `stores`, `units`, `base_units`, plus verbatim match with `PhaseC2Batch5ABackendTest.php#L409-L418`. |
| Why `purchases.tenant_id` is `NULL` | **Confirmed** | `Purchase::$fillable` lacks `'tenant_id'`, and the test omitted `Sanctum::actingAs(...)`. |
| Why `product_id = 312` was linked | **Confirmed** | Test line `414` ran unscoped `Product::first()->id`, selecting `MIN(products.id) = 312` (`afa562da…`), not an actual transaction involving tenant `afa562da…`. |
| Cross-tenant child `purchase_items` link | **Unresolved Conflict** | Assigning `purchases.tenant_id = c2b5_tA_<token>` alone leaves `purchase_items.product_id = 312` pointing to `afa562da…`; remapping `product_id` or deleting rows would mutate historical records without operator authorization. |

### Option Evaluation (Safe Disposition)
1. **Assign `purchases.tenant_id = c2b5_tA_<token>` as-is:** **NOT SAFE alone**—leaves cross-tenant `purchase_items.product_id = 312` (`afa562da…`) inside a `c2b5_tA_<token>` purchase header.
2. **Quarantine Outside the Ledger Migration & Preserve Unresolved (`RECOMMENDED`):** Keep `purchases.tenant_id IS NULL` untouched in `purchases`, record all `8` IDs in the operator resolution manifest (`action: "quarantine_exclude"`, zero ledger backfill), and exclude `purchases.tenant_id IS NULL` from all ledger queries.
3. **Preserve Unresolved Pending Operator Test-Artifact Cleanup Decision:** If an operator later authorizes purging leftover `c2b5_%` PHPUnit test tenants in local/staging dev, these `8` test rows disappear with their parent `suppliers` / `warehouses`; never invent ownership automatically.

---

## 5. Additional Validation: Composite Tenant FKs, Migration Strategy & Report Isolation

### 5.1 Can Composite Tenant-Scoped FKs Coexist with `purchases.tenant_id IS NULL`?
**Yes — Verified Compatibility (MySQL 8.0.46 InnoDB & SQLite):**
- `SHOW COLUMNS FROM purchases LIKE 'tenant_id'` confirms `purchases.tenant_id` is `varchar(255) NULL DEFAULT NULL`.
- Adding `UNIQUE KEY purchases_tenant_id_id_unique (tenant_id, id)` on `purchases` (and likewise on `suppliers` and `purchases_return`) **succeeds even when `8` rows have `tenant_id IS NULL`**, because SQL / MySQL 8 InnoDB / SQLite allow multiple `NULL` keys under `UNIQUE (tenant_id, id)`.
- Keep `purchases.tenant_id` **nullable** (do **NOT** run `MODIFY tenant_id VARCHAR(255) NOT NULL` on legacy `purchases`).
- On the new child table `purchase_payment_allocations (tenant_id VARCHAR(255) NOT NULL, purchase_id BIGINT UNSIGNED NULL)`:
  - Composite FK `FOREIGN KEY (tenant_id, purchase_id) REFERENCES purchases (tenant_id, id) ON DELETE RESTRICT ON UPDATE CASCADE` **cannot ever link to `#332..#598`** while their `purchases.tenant_id` remains `NULL`, because `(non_null_tenant, 332..598)` does not exist in `purchases(tenant_id, id)`. Thus the DB FK enforces quarantine physically without inventing `tenant_id`!

### 5.2 Migration Strategy Without Inventing Tenant Ownership
1. **Step 1 (DDL):** Keep `purchases.tenant_id` nullable; add `UNIQUE (tenant_id, id)` on `purchases`, `suppliers`, and `purchases_return`; create `purchase_payments` and `purchase_payment_allocations` with composite tenant-scoped FKs.
2. **Step 2 (Manifest & Backfill):** Extend the `--resolution-manifest` contract so `--dry-run` classifies `purchases.tenant_id IS NULL` separately as `LEGACY_NULL_TENANT_QUARANTINE`. Require explicit operator manifest approval (`action: "quarantine_exclude"`, `approved: true`) rather than forcing `assign_tenant`.
3. **Ledger Filtering Invariant:** Every Phase 3.3 ledger, payment, and statement calculation query against `purchases` must include `WHERE purchases.tenant_id = :tenant_id` (`NOT NULL`), guaranteeing `NULL`-tenant quarantined rows never enter `P_accrued`, `CashOut`, or `B_stmt`.
4. *(Separate future hygiene item, outside Phase 3.2.5):* Fix `PhaseC2Batch5ABackendTest.php#L414` (`'product_id' => $this->productA->id` instead of `Product::first()->id`) and wrap the test class in `DatabaseTransactions` so future runs stop generating `NULL`-tenant rows.

### 5.3 Confirmation: Can Unresolved Records Leak Into Another Tenant's Reports or Ledger?
- **Primary Purchase, Supplier, Dashboard, P&L, and Export Queries — CANNOT LEAK (`Confirmed Safe`):**
  - `Purchase` uses `Multitenantable` (`where('purchases.tenant_id', Auth::user()->tenant_id)`).
  - Verified safe across:
    - [ReportAPIController.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/ReportAPIController.php#L353-L453) (`getSupplierReport()`, `getSupplierPurchasesReport()`, `getSupplierInfo()` — `Supplier` + `Purchase` tenant scopes exclude `tenant_id IS NULL`),
    - [ProductPurchaseReportExport.php](file:///Users/macminim4/Projects/StockMate_Final/app/Exports/ProductPurchaseReportExport.php#L10-L18) & [PurchaseAPIController.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/PurchaseAPIController.php#L363-L382) (`getPurchaseProductReport()` — queries `Purchase` first, so tenant `afa562da…` querying `product_id = 312` never sees `purchases.tenant_id IS NULL`),
    - [UniversalReportService.php](file:///Users/macminim4/Projects/StockMate_Final/app/Services/Reporting/UniversalReportService.php#L291-L310) (explicit `->where('tenant_id', $tenantId)` even with `withoutGlobalScopes()`),
    - `ProfitCalculationService`, `DashboardAPIController`, and `getSupplierGrandTotalFilterIds()` ([helpers.php](file:///Users/macminim4/Projects/StockMate_Final/app/helpers.php#L248-L262)).
- **Secondary Non-Financial Metadata Caveat Found (No Financial / Ledger Impact):**
  - `PurchaseItem` ([PurchaseItem.php](file:///Users/macminim4/Projects/StockMate_Final/app/Models/PurchaseItem.php#L55-L60)) does not have a `tenant_id` column or `Multitenantable` scope. Consequently:
    - `VariableProductService` ([VariableProductService.php](file:///Users/macminim4/Projects/StockMate_Final/app/Services/Product/VariableProductService.php#L60)) counts `PurchaseItem::where('product_id', 312)->count() = 9` instead of `1` (`8` orphan test items + `1` genuine `PU-FMC-0001`),
    - `ProductAPIController::destroy()` ([ProductAPIController.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/ProductAPIController.php#L669-L679)) uses unscoped `PurchaseItem::class` in `canDelete()` (zero impact on `#312` because `#76 PU-FMC-0001` already protects `#312` from deletion), and
    - Any future unauthenticated CLI/queue code invoking `Purchase::withoutGlobalScopes()` or `Supplier::with('purchases')` without `Auth::hasUser()` MUST explicitly filter `whereNotNull('purchases.tenant_id')->where('purchases.tenant_id', $tenantId)`.

---

*Stopped after producing this investigation report. Zero source edits, zero database modifications, zero migrations, and zero Git/Production actions were performed.*
