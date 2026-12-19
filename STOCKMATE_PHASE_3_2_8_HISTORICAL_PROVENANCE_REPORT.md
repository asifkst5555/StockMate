# StockMate Phase 3.2.8 — Historical Data Provenance Investigation

- **Date:** 2026-12-19
- **Project:** `/Users/macminim4/Projects/StockMate_Final`
- **Branch:** `fix/profit-calculation-and-user-role`
- **Database Inspected (Read-Only):** `digital_inventory_pos`
- **Companion CSV Register:** [STOCKMATE_PHASE_3_2_8_PROVENANCE_REGISTER.csv](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_PHASE_3_2_8_PROVENANCE_REGISTER.csv) (`1` header + `53` data rows)
- **Mode:** **STRICT READ-ONLY** (`0` code, migration, DB, test, Git, or Production changes; `0` payments or refunds approved)

---

## Final Decision

**PROVENANCE ESTABLISHED — FINANCIAL SIGN-OFF STILL REQUIRED**

Forensic cross-verification of `digital_inventory_pos`, seeders, PHPUnit tests, repositories, and archived QA test reports establishes **exact code-level provenance for `53 / 53` (`100%`) records** in the local dataset (`43` **`CONFIRMED_QA_SEED`** + `10` **`CONFIRMED_TEST_ARTIFACT`**, `0` `UNKNOWN_PROVENANCE`, `0` external commercial transactions).  
**However**, zero external bank statements, payment receipts, or cash vouchers exist (`0` `PAYMENT_EVIDENCE_CONFIRMED`), and Groups A–C retain internal DB/UI/PDF field contradictions (`31` `PAYMENT_EVIDENCE_CONFLICTING`, `12` `DATABASE_FIELDS_ONLY`, `2` `REFUND_EVIDENCE_UNCONFIRMED`). Consistent with Phase 3.2.8 rules, **no historical payment or refund is auto-approved**, and operator financial sign-off remains mandatory before any Phase 3.3 `--commit` backfill.

---

## 1. Classification Matrix (`53` Records)

| Group | Count | Provenance Classification | Financial Evidence Classification | Operator Review Required? |
|---|---:|---|---|:---:|
| **Group A (`#115`)** | `1` | `CONFIRMED_TEST_ARTIFACT` *(QA API test)* | `PAYMENT_EVIDENCE_CONFLICTING` *(DB paid=$4,000 vs `payment_status=NULL`)* | **YES (`53/53`)** |
| **Group A (`#174–#203`)** | `30` | `CONFIRMED_QA_SEED` *(`NorthStarUsaThreeStoreSeeder`)* | `PAYMENT_EVIDENCE_CONFLICTING` *(DB paid=grand vs `payment_status=NULL`)* | **YES** |
| **Group B (`#77..#110`)** | `12` | `CONFIRMED_QA_SEED` *(`FreshMartDemoSeeder`)* | `DATABASE_FIELDS_ONLY` *(DB fields agree at 50%; `partial_amount=NULL` breaks PDF; `#86/#98/#110` ORDERED deposits)* | **YES** |
| **Group C (`#166 PR_111166`)** | `1` | `CONFIRMED_QA_SEED` *(`LocalQaSeeder`)* | `REFUND_EVIDENCE_UNCONFIRMED` *(`received_amount=$15.00`, `paid_amount=NULL`, no bank slip)* | **YES** |
| **Group C (`#171 PR_111171`)** | `1` | `CONFIRMED_TEST_ARTIFACT` *(Phase 1 Stress Test API)* | `REFUND_EVIDENCE_UNCONFIRMED` *(`received_amount=$19.80`, `paid_amount=NULL`, no cash slip)* | **YES** |
| **Group D (`#332..#598`)** | `8` | `CONFIRMED_TEST_ARTIFACT` *(`PhaseC2Batch5ABackendTest`)* | `NOT_APPLICABLE` *(all financial amounts `NULL`, 0 movements/FIFO/returns)* | **YES (quarantine sign-off)** |
| **Total** | **`53`** | **`43` `CONFIRMED_QA_SEED` + `10` `CONFIRMED_TEST_ARTIFACT`** | **`31` Conflicting / `12` DB-Only / `2` Unconfirmed / `8` N/A** | **`53 / 53` YES** |

---

## 2. Forensic Evidence Across All 12 Investigation Dimensions

### 2.1 `created_by` & User Identity, Timestamps, and Audit Logs
- **Schema Fact:** Neither `purchases` nor `purchases_return` has a `created_by` column (`SHOW COLUMNS` confirms `id, tenant_id, date, ..., notes, reference_code, created_at, updated_at`). User identity is instead captured in `stock_movements.user_id` (`bigint`) when inventory workflows execute:
  - `#115` (`2026-11-23 07:56:20`): `stock_movements.user_id = 547` (`owner@freshmart.demo` in `afa562da…` `FreshMart Central`).
  - `#174–#203` (`2026-11-23 09:44:04–06`): `stock_movements.user_id = 2` (`admin@stockmate.com`, owner of NorthStar Stores `1`, `387`, `816`).
  - `#77–#110` (`2026-11-23 07:45:37–38`): RECEIVED rows (`9/12`) have `stock_movements.user_id = 548 / 549 / 550` (`manager.central@`, `manager.bheramara@`, `manager.mirpur@freshmart.demo`); `ORDERED` rows (`#86, #98, #110`) have `0` stock movements (`null`).
  - `#166` (`2026-12-19 08:42:03`) & `#171` (`2026-12-19 09:42:45`): `stock_movements.user_id = 4777` (`test@stockmate.com`, QA Admin in `1945c6ec…`).
  - `#332..#598` (`2026-11-25 15:08:11` – `2026-11-26 12:59:20`): `0` `stock_movements` (bypassed repository & auth).
- **Import Jobs & Audits:** `import_jobs` (`0` rows), `import_job_records` (`0` rows), `import_job_errors` (`0` rows), `transactions` (`0` rows), and `product_imports` (`2` unrelated failed rows for tenant `42446254…` on `2026-11-29`) confirm **none** of the `53` records originated from file imports.

### 2.2 Reference-Number Generation Patterns (`settings.purchase_code`)
[PurchaseRepository.php#L244](file:///Users/macminim4/Projects/StockMate_Final/app/Repositories/PurchaseRepository.php#L244) generates `$purchase->reference_code = getSettingValue('purchase_code') . '_111' . $purchase->id`:
- `#115` -> `PU_111115` (`settings.purchase_code = 'PU'` in `afa562da…`) — authentic `PurchaseRepository::storePurchase()` output from `POST /api/purchases`.
- `#174–#203` -> `PO_111174..PO_111203` (`settings.purchase_code = 'PO'` in NorthStar tenants `f58e82d5…`, `5f26af71…`, `42446254…`) — authentic `PurchaseRepository::storePurchase()` output called by `NorthStarUsaThreeStoreSeeder`.
- `#77–#110` -> `PU-FMC-0002..PU-FMM-0011` (`FreshMartDemoSeeder` explicit `sprintf('PU-%s-%04d', ...)` without `PurchaseRepository`).
- `#166, #171` -> `PR_111166`, `PR_111171` (`settings.purchase_return_code = 'PR'` in `1945c6ec…`) via `PurchaseReturnRepository::storePurchaseReturn()`.
- `#332..#598` -> `reference_code = NULL` (raw `Purchase::withoutGlobalScopes()->create(...)` in PHPUnit bypassing `storePurchaseItems()`).

### 2.3 Exact Group-by-Group Source Code & Document Proof

1. **Group A — `#115` (`PU_111115`, `CONFIRMED_TEST_ARTIFACT`):**
   - Directly documented in [FRESHMART_BUSINESS_WORKFLOW_TEST_REPORT.md#L18](file:///Users/macminim4/Projects/StockMate_Final/FRESHMART_BUSINESS_WORKFLOW_TEST_REPORT.md#L18) (`POST /api/purchases` creating `purchases.id = 115`, `notes = 'QA Controlled Purchase +50'`, Supplier `#204 QA Controlled Supplier Ltd`, Product `#804 QA-CTRL-001`).
   - Why `payment_status = NULL`: Test payload sent `paid_amount = 4000`, `received_amount = 4000` without `payment_status`. Zero `Purchase`-typed `inventory_cost_layers` (`layers #32/#33` with `source_id=115` are `App\Models\Adjustment`, not `Purchase`).

2. **Group A — `#174–#203` (`30` rows, `CONFIRMED_QA_SEED`):**
   - Directly generated by [NorthStarUsaThreeStoreSeeder.php#L455-L486](file:///Users/macminim4/Projects/StockMate_Final/database/seeders/NorthStarUsaThreeStoreSeeder.php#L455-L486): `10` per branch (`Manhattan`, `Brooklyn`, `Queens`), matching exact `notes` (`Weekly wholesale restock — {branch}`), `5` items/PO, `5` `stock_movements`/PO (`user_id = 2`), PM `#1088/#1090/#1092` (`Credit / Debit Card`), and seeded returns `PR_11138` (`#174`), `PR_11139` (`#184`), `PR_11140` (`#194`).
   - **Code cause of `payment_status = NULL`:** `NorthStarUsaThreeStoreSeeder.php#L474-L484` omitted `'payment_status'` from its `storePurchase()` array, leaving `payment_status = NULL` in DB while writing `paid_amount = received_amount = grand_total`.
   - Zero `Purchase`-typed `inventory_cost_layers` (`layers #45, #104, #107` matching IDs `199, 174, 175` belong to `SaleReturn`/`purchase_return_*` in QA tenant `1945c6ec…`, seeded prior to Dec FIFO rollout).

3. **Group B — `#77..#110` (`12` rows, `CONFIRMED_QA_SEED`):**
   - Directly generated by [FreshMartDemoSeeder.php#L527-L612](file:///Users/macminim4/Projects/StockMate_Final/database/seeders/FreshMartDemoSeeder.php#L527-L612): matching `notes` (`FreshMart Demo Restock Order #2/#5/#8/#11`), `paid_amount == received_amount == round(grand_total * 0.5, 2)`, `payment_status = 3 (PARTIAL)`, and `'partial_amount'` omitted from the `Purchase::create()` attribute array (`line 557`).
   - `9` `RECEIVED` rows (`status = 1`) have `3` `stock_movements` each (`user_id = 548/549/550`); **`#86`, `#98`, `#110`** have `status = 3 (ORDERED)` (`0` stock movements -> open-order deposits `DepositHeldOnOpenOrders`). All `12` have `0` `inventory_cost_layers` (`2026-11-23` pre-FIFO).

4. **Group C — `#166` (`CONFIRMED_QA_SEED`) & `#171` (`CONFIRMED_TEST_ARTIFACT`):**
   - **`#166 PR_111166` (`$15.00`):** Created by [LocalQaSeeder.php#L1058-L1095](file:///Users/macminim4/Projects/StockMate_Final/database/seeders/LocalQaSeeder.php#L1058-L1095) (`notes = 'QA-SEED-PR-01'`) calling `PurchaseReturnRepository::storePurchaseReturn()` with `payment_status = 1 PAID`, PM `#2606 Bank Transfer`, omitting `paid_amount`. Executed real `stock_movements` (`user_id = 4777`) and consumed FIFO Layer `#44` (`2 @ $7.50`).
   - **`#171 PR_111171` (`$19.80`):** Created via live `POST /api/purchases-return` (`user_id = 4777`, `notes = 'QA-STRESS-094244-PR1'`) during Phase 1 Stress Test ([STOCKMATE_INVENTORY_LIFECYCLE_STRESS_TEST.md#L29](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_INVENTORY_LIFECYCLE_STRESS_TEST.md#L29)). Executed real `stock_movements` (`2` items) and FIFO `purchase_return_out_batch` layers (`#80` `2 @ $7.50`, `#81` `1 @ $4.80`).
   - **Code cause of `paid_amount = NULL`:** [PurchaseReturnRepository.php#L616-L618](file:///Users/macminim4/Projects/StockMate_Final/app/Repositories/PurchaseReturnRepository.php#L616-L618) sets `received_amount = grand_total` when `payment_status = PAID` without defaulting `paid_amount`.

5. **Group D — `#332, #361, #410, #446, #478, #514, #550, #598` (`8` rows, `CONFIRMED_TEST_ARTIFACT`):**
   - Created directly via Eloquent in [PhaseC2Batch5ABackendTest.php#L381-L419](file:///Users/macminim4/Projects/StockMate_Final/tests/Feature/PhaseC2Batch5ABackendTest.php#L381-L419) (`test_unit_deletion_reference_protection()`); `0` `stock_movements`, `0` FIFO layers, `0` payments, `0` returns. Full detail in [STOCKMATE_PHASE_3_2_5](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_PHASE_3_2_5_CROSS_TENANT_OWNERSHIP_INVESTIGATION.md).

---

## 3. Additional Group B Investigation: Exact `$50.00` / `$200.00` Variance Explanation

Verified simultaneously in `digital_inventory_pos` and [FreshMartDemoSeeder.php#L552-L554](file:///Users/macminim4/Projects/StockMate_Final/database/seeders/FreshMartDemoSeeder.php#L552-L554):

$$\text{grand\_total} = \text{SUM}(\text{purchase\_items.sub\_total}) - \text{discount} + \text{shipping} + \text{tax\_amount}$$

Across all `12` records: `tax_rate = 0.00`, `tax_amount = 0.00`, item-level `tax_amount = 0.00`, item-level `discount_amount = 0.00`, and **`shipping = $200.00`**. The exact difference splits strictly into two deterministic cases (`0.00` unexplained variance):

| Purchase IDs | Ref Pattern | Items Subtotal Sum | `shipping` | `discount` | `tax_amount` | `grand_total` | Exact Difference (`grand_total - items_sub`) | Explanation |
|---|---|---:|---:|---:|---:|---:|---:|---|
| `#77, #83, #86` (`FMC`), `#89, #95, #98` (`FMB`), `#101, #107, #110` (`FMM`) (`9` rows) | Orders `#2, #8, #11` (`p % 4 != 0`) | `$12,236`..`$37,310` | **`+$200.00`** | `$0.00` | `$0.00` | `items + $200.00` | **`+$200.00`** | Documented flat **`$200.00` shipping** charge (`shipping = 200`), zero discount/tax. |
| `#80` (`PU-FMC-0005`), `#92` (`PU-FMB-0005`), `#104` (`PU-FMM-0005`) (`3` rows) | Order `#5` (`p = 4`, `p % 4 == 0`) | `$7,552`, `$3,068`, `$4,248` | **`+$200.00`** | **`-$150.00`** | `$0.00` | `items + $50.00` | **`+$50.00`** | Documented **`+$200.00` shipping** minus **`$150.00` order discount** (`+$200 - $150 = +$50.00`). |

---

## 4. Why No Payment or Refund Is Auto-Approved & Next Gate

- Establishing `CONFIRMED_QA_SEED` / `CONFIRMED_TEST_ARTIFACT` provenance explains *why* every column looks the way it does in local `digital_inventory_pos`, **not** whether DB amounts should be rewritten without operator authorization—especially because:
  1. `0/53` rows have external bank statements, receipts, or vouchers (`0` `PAYMENT_EVIDENCE_CONFIRMED`).
  2. In Groups A & B, `Purchases.js` / `purchase-pdf.blade.php` UI output contradicts DB columns (`payment_status = NULL` / `partial_amount = NULL`).
  3. On non-dev databases (Staging/Production), `--dry-run` ambiguity rows could come from real user transactions, never from `LocalQaSeeder`/`FreshMartDemoSeeder`.
- All `53` rows in [STOCKMATE_PHASE_3_2_8_PROVENANCE_REGISTER.csv](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_PHASE_3_2_8_PROVENANCE_REGISTER.csv) retain `requires_operator_review = YES`.

*Stopped after producing both deliverables. Zero files edited, zero DB writes/backfills performed, and Phase 3.3 has not started.*
