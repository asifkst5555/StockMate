# StockMate Phase 3.2.9 — Final Historical Disposition & Supplier Ledger Scope

- **Date:** 2026-12-19
- **Project:** `/Users/macminim4/Projects/StockMate_Final`
- **Branch:** `fix/profit-calculation-and-user-role`
- **Database Inspected (Read-Only):** `digital_inventory_pos` (`115` `purchases`, `9` `purchases_return`)
- **Cross-Checked Baseline Reports:**
  - [STOCKMATE_PHASE_3_2_2_FINAL_SUPPLIER_LEDGER_SPECIFICATION.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_PHASE_3_2_2_FINAL_SUPPLIER_LEDGER_SPECIFICATION.md)
  - [STOCKMATE_PHASE_3_2_4_HISTORICAL_SIGNOFF_AUDIT.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_PHASE_3_2_4_HISTORICAL_SIGNOFF_AUDIT.md)
  - [STOCKMATE_PHASE_3_2_5_CROSS_TENANT_OWNERSHIP_INVESTIGATION.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_PHASE_3_2_5_CROSS_TENANT_OWNERSHIP_INVESTIGATION.md)
  - [STOCKMATE_PHASE_3_2_6_FINAL_HISTORICAL_QUARANTINE_READINESS.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_PHASE_3_2_6_FINAL_HISTORICAL_QUARANTINE_READINESS.md)
  - [STOCKMATE_PHASE_3_2_7_OPERATOR_SIGNOFF_PACKAGE.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_PHASE_3_2_7_OPERATOR_SIGNOFF_PACKAGE.md)
  - [STOCKMATE_PHASE_3_2_8_HISTORICAL_PROVENANCE_REPORT.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_PHASE_3_2_8_HISTORICAL_PROVENANCE_REPORT.md)
  - [STOCKMATE_PHASE_3_2_8_PROVENANCE_REGISTER.csv](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_PHASE_3_2_8_PROVENANCE_REGISTER.csv)
- **Mode:** **STRICT READ-ONLY** (Zero source edits, zero migrations, zero DB mutations/backfills, zero Git/Production actions; Phase 3.3 not started)

---

## Final Decision

**HISTORICAL QA SCOPE RESOLVED — READY FOR IMPLEMENTATION PLANNING**

With provenance confirmed across all `53/53` local records (`43` `CONFIRMED_QA_SEED` + `10` `CONFIRMED_TEST_ARTIFACT`; `0` commercial records), local QA financial ambiguity is resolved cleanly **without fabricating payments or destroying inventory history**:
- **Groups A (`31`), B (`12`), and C (`2`):** Preserved intact in `purchases` / `purchases_return` along with all existing stock/FIFO movements, while **excluded from generating historical `purchase_payments`, `purchase_payment_allocations`, or cash `refund` ledger entries**. (`#86, #98, #110` remain `status = 3 ORDERED` open-order deposits with `0` stock movements.)
- **Group D (`8`):** Preserved with `purchases.tenant_id IS NULL` and **quarantined** from both the supplier ledger (enforced by composite FK) and tenant financial reporting.
- **Production Separation Enforced:** This disposition applies strictly to **local QA / dev data (`digital_inventory_pos`)**. Non-development (Staging / Production) targets MUST never inherit local QA assumptions and remain independently gated by `--dry-run` audit + real voucher sign-off.

---

## 1. Record-by-Record Disposition Policy (`53` Records)

### 1.1 Group A — `31` Records (`#115`, `#174–#203`)
- **Classification:** QA/test historical purchase records (`#115` = `CONFIRMED_TEST_ARTIFACT` from 2026-11-23 FreshMart QA workflow test; `#174–#203` = `CONFIRMED_QA_SEED` from [NorthStarUsaThreeStoreSeeder.php](file:///Users/macminim4/Projects/StockMate_Final/database/seeders/NorthStarUsaThreeStoreSeeder.php#L455-L486)).
- **Inventory Disposition:** **PRESERVE.** Keep all existing `purchases` (`#115, #174–#203`), `purchase_items`, linked seeded returns (`PR_11138 #38`, `PR_11139 #39`, `PR_11140 #40`), and `stock_movements` (`1` movement on `#115` by `user_id=547`; `5` movements each on `#174–#203` by `user_id=2`) untouched.
- **Supplier Ledger Disposition:** **EXCLUDE CASH BACKFILL.** Do **NOT** create `purchase_payments` or `purchase_payment_allocations` entries from `purchases.paid_amount` (`$4,000.00` on `#115`, `$307.80–$624.60` on `#174–#203`) or `received_amount`. Record as `qa_historical_payment_excluded`.

### 1.2 Group B — `12` Records (`#77, #80, #83, #86, #89, #92, #95, #98, #101, #104, #107, #110`)
- **Classification:** QA seed records (`CONFIRMED_QA_SEED` from [FreshMartDemoSeeder.php](file:///Users/macminim4/Projects/StockMate_Final/database/seeders/FreshMartDemoSeeder.php#L527-L612) across FreshMart tenants `afa562da…`, `98169c81…`, `7b1b41ee…`).
- **Inventory Disposition:**
  - **RECEIVED (`9` rows: `#77, #80, #83, #89, #92, #95, #101, #104, #107`):** **PRESERVE** original purchases, `3` `purchase_items`/PO, and `3` `stock_movements`/PO (`user_id = 548/549/550`).
  - **ORDERED Deposits (`3` rows: `#86 PU-FMC-0011`, `#98 PU-FMB-0011`, `#110 PU-FMM-0011`):** **KEEP IN ORIGINAL OPEN-ORDER STATE (`status = 3 ORDERED`).** Do **NOT** synthesize received inventory movements (`stock_movements = 0`) and do **NOT** create settled payment or ledger cash entries (`$11,975.00`, `$4,850.00`, `$6,750.00` remain non-ledger QA deposit fields only).
- **Supplier Ledger Disposition:** **EXCLUDE PAYMENT BACKFILL.** Do **NOT** create `purchase_payments` or `purchase_payment_allocations` rows from `paid_amount` / `received_amount`.
- **Verified `$200.00` Shipping & `$150.00` Discount Reconciliation:** Confirmed by both live DB columns and `FreshMartDemoSeeder.php#L552-L554` (`tax_rate = 0`, `tax_amount = 0`, all `12` rows have `shipping = $200.00`):
  - **9 rows (`#77, #83, #86, #89, #95, #98, #101, #107, #110`):** `shipping = +$200.00`, `discount = $0.00` -> `grand_total - SUM(items.sub_total) = +$200.00`.
  - **3 rows (`#80 PU-FMC-0005`, `#92 PU-FMB-0005`, `#104 PU-FMM-0005`):** `shipping = +$200.00`, `discount = -$150.00` -> `grand_total - SUM(items.sub_total) = +$50.00`.

### 1.3 Group C — `2` Purchase Returns (`#166 PR_111166` & `#171 PR_111171`)
- **Classification:** QA/test return records (`#166` `$15.00` = `CONFIRMED_QA_SEED` via [LocalQaSeeder.php#L1058-L1095](file:///Users/macminim4/Projects/StockMate_Final/database/seeders/LocalQaSeeder.php#L1058-L1095); `#171` `$19.80` = `CONFIRMED_TEST_ARTIFACT` via `POST /api/purchases-return` in Phase 1 Stress Test).
- **Inventory Disposition:** **PRESERVE.** Keep both return headers, return items, physical `stock_movements` (`purchase_return`, `user_id = 4777`), and FIFO `purchase_return_out_batch` effects (`Layer #44` `2 @ $7.50` on `#166`; `Layers #80/#81` `2 @ $7.50`, `1 @ $4.80` on `#171`).
- **Supplier Ledger Disposition:** **EXCLUDE REFUND BACKFILL.** Do **NOT** create `purchase_payments` `entry_type = 'refund'` cash entries (`0` synthetic refund rows).
- **Confirmed Repository Defect Documented (Fix in Phase 3.3):** In [PurchaseReturnRepository.php#L616-L622](file:///Users/macminim4/Projects/StockMate_Final/app/Repositories/PurchaseReturnRepository.php#L616-L622), `storePurchaseReturn()` automatically sets `$purchaseReturnInputArray['received_amount'] = $prepared['order']['grand_total']` when `payment_status === PurchaseReturn::PAID`, **without setting `paid_amount`**, whenever a caller (API or seeder) omits `paid_amount`. Update flow ([L1115-L1116](file:///Users/macminim4/Projects/StockMate_Final/app/Repositories/PurchaseReturnRepository.php#L1115-L1116)) similarly unsets blank `paid_amount`. Phase 3.3 must fix this by routing paid return refunds through `PurchasePaymentService` (`entry_type = 'refund'`) and keeping `paid_amount` synchronized.

### 1.4 Group D — `8` Test Artifacts (`#332, #361, #410, #446, #478, #514, #550, #598`)
- **Classification:** `CONFIRMED_TEST_ARTIFACT` ([PhaseC2Batch5ABackendTest.php#L381-L419](file:///Users/macminim4/Projects/StockMate_Final/tests/Feature/PhaseC2Batch5ABackendTest.php#L381-L419)).
- **Quarantine Disposition:** **KEEP `purchases.tenant_id IS NULL`. PRESERVE RECORDS.** Never invent or assign a fabricated tenant (`c2b5_tA_*` would still collide with cross-tenant child `purchase_items.product_id = 312` owned by `afa562da…`). Exclude completely from supplier ledger tables and all tenant financial/purchase/inventory reporting.

---

## 2. Core Technical Policies

### 2.1 Separation of Cash Ledger vs. Physical Inventory History
1. Physical stock (`manage_stocks`, `stock_movements`, `inventory_cost_layers`) and supplier financial cash settlement (`purchase_payments`, `purchase_payment_allocations`) represent **distinct accounting domains**.
2. No `stock_movements`, `manage_stocks`, `inventory_cost_layers`, `purchases`, or `purchases_return` inventory effects may be deleted, reversed, or zeroed out simply because a transaction came from a seeder (`FreshMartDemoSeeder`, `NorthStarUsaThreeStoreSeeder`, `LocalQaSeeder`) or QA stress test.

### 2.2 Local QA Visibility vs. Supplier Ledger Exclusion Policy
- **Groups A, B, C (`45` records):** Remain visible in local QA `Purchases`, `Purchase Returns`, `Stock Reports`, `FIFO Valuation`, and `P&L / Dashboard` accrual totals (`digital_inventory_pos` QA baseline continuity).
- **Ledger Invariant Consequence (Required in Phase 3.3 Planning):** Because Groups A (`31`) and B (`12`) keep legacy `purchases.paid_amount > 0` while creating **`0`** `purchase_payments` / `purchase_payment_allocations` rows—and Group C (`2`) creates **`0`** `'refund'` rows—**excluded historical QA rows MUST carry an explicit cutover/exclusion marker** (e.g., `ledger_excluded_at` / manifest exclusion table or `WHERE id NOT IN (...)` pre-ledger scope) so automated ledger Invariant 2 (`purchases.paid_amount == SUM(allocations)`) and statement balance assertions (`B_stmt`) apply strictly to **in-scope ledger transactions**, preventing false invariant failures without rewriting QA `paid_amount` columns!
- **Group D (`8` records):** Excluded from **BOTH** the supplier ledger (via `tenant_id IS NULL` + composite FK `(tenant_id, purchase_id) -> purchases(tenant_id, id)`) **AND** tenant purchase/financial/child metadata (`VariableProductService.php:60` and `canDelete()` `PurchaseItem` queries scoped via `whereHas('purchase', ...)` in Phase 3.3).

### 2.3 Genuine Opening Balance Process (Without These `53` Records)
- **Zero Synthetic Derivation:** Real supplier `opening_balance` (`payable` or `advance`) MUST NEVER be inferred from legacy `purchases.paid_amount`, `OB_SUPP_*` heuristics, or any of these `53` QA/test records.
- **Authoritative Onboarding Workflow:**
  1. New or live tenants establish supplier opening balances **only** via explicit operator/accountant input (verified supplier statement / trial balance) stored on `suppliers`: `opening_balance >= 0`, `opening_balance_type IN ('payable', 'advance')`, `opening_balance_date`, `opening_balance_notes`, `opening_balance_updated_by`.
  2. Any unverified legacy real-world vendor balance discovered in Staging/Production remains outside automatic backfill (`status = UNRESOLVED_MANUAL_OPENING_BALANCE`) until reconciled against external statements and explicitly entered/signed off.

---

## 3. Tenant-Specific Ledger Migration Scope (`digital_inventory_pos` vs. Production)

### 3.1 Local `digital_inventory_pos` Tenant Breakdown (`115` Purchases, `9` Returns)
| Tenant Scope | Purchases (`IDs`) | Returns (`IDs`) | Ledger Backfill Scope (Phase 3.3 Design) |
|---|---:|---:|---|
| **`NULL` (`Group D`)** | `8` (`#332..#598`) | `0` | **OUT OF SCOPE / QUARANTINED** (`tenant_id IS NULL`, composite FK blocked) |
| **`c2b5_tA_*` (`16` PHPUnit test tenants)** | `24` (`#334..#602`) | `0` | **OUT OF SCOPE / TEST ARTIFACTS** (`$0` paid, unit/report tests) |
| **FreshMart (`afa562da…`, `98169c81…`, `7b1b41ee…`)** | `37` (`#76..#115`: includes `#115` + `12` Group B + `24` other demo POs) | `0` | **QA INVENTORY PRESERVED; CASH BACKFILL EXCLUDED** *(pre-cutover demo/QA rows kept outside `purchase_payments` unless explicitly opted in)* |
| **NorthStar (`f58e82d5…`, `5f26af71…`, `42446254…`)** | `32` (`#174–#203` Group A + `#614–#615`) | `3` (`#38–#40`) | **QA INVENTORY PRESERVED; CASH BACKFILL EXCLUDED** *(no synthetic `purchase_payments` from Group A)* |
| **QA Flagship (`1945c6ec…`, `test@stockmate.com`)** | `14` (`#617–#637`, clean statuses) | `6` (`#166,#167,#171,#172,#173,#175`) | **Group C (`#166, #171`) REFUND BACKFILL EXCLUDED**; remaining clean Phase 3 / QA purchases (`#617..#637`) & returns (`#172,#173,#175`) eligible ONLY under explicit QA test-ledger seeding/verification rules (`#167` stays `PENDING/UNPAID`). |

### 3.2 Local QA vs. Production / Non-Development Rules
- **Strict Environment Boundary:** Local QA dispositions **DO NOT APPLY** to Staging or Production.
- **Production Mandate:** Every Production/Staging tenant MUST undergo an independent `php artisan supplier-ledger:backfill --dry-run` audit:
  - Production ambiguity rows (`R2`, `R3`, `R4`, `R5`, `R7`, `R9`, `R10`, `NULL tenant_id`, `NULL paid_amount`) MUST be assumed to represent **potential real customer financial history** unless proven otherwise.
  - Real unresolved supplier balances stay excluded from automatic backfill until verified against actual bank statements, vendor invoices, or credit notes with named operator sign-off (`approved_by`, `approved_at`, ticket reference).

---

## 4. Safe Dry-Run & Ledger Migration Preflight Rules

1. **Dry-Run Output (`--dry-run`):** Scans 100% of `purchases`, `purchases_return`, and `OB_SUPP_*` across all tenants (`withoutGlobalScopes()`) and outputs a deterministic per-tenant report classifying every record into:
   - `QUARANTINED_NULL_TENANT` (`#332..#598`),
   - `EXCLUDED_QA_OR_TEST_POLICY` (`Group A/B/C` in local QA, or explicitly marked exclusions),
   - `UNRESOLVED_REQUIRES_EXTERNAL_EVIDENCE` (any Production/unknown ambiguity row without external proof),
   - `CLEAN_VERIFIED_CANDIDATE` (explicitly matching non-conflicting records in operator manifest).
2. **Hard-Stop Preflight Gates Before Any `--commit`:**
   - Refuse (`exit 1`) on: any unscanned/missing manifest entry; any `approved !== true` candidate inside active backfill set; any `tenant_id IS NULL` row without explicit `quarantine_exclude` disposition; any cross-tenant FK mismatch; any duplicate/conflicting reference; any negative `CreditAvail < -0.01`; or any SQL Invariant `1–5B` failure across **ledger-in-scope** records.
   - Always write original pre-migration column snapshots into non-destructive `supplier_ledger_migration_backups` before touching any header or inserting any ledger row.

---

## 5. Remaining Implementation Planning Items (Before Phase 3.3 Starts)

1. **Ledger Cutover / Exclusion Design (`Invariant 2` & `B_stmt`):** Finalize the schema flag/exclusion table mechanism so excluded QA purchases (`#115`, `#174–#203`, `#77..#110`) and returns (`#166`, `#171`) can keep legacy `paid_amount`/`received_amount` fields visible for QA reports without failing ledger Invariant 2 (`0` `purchase_payments` rows).
2. **Phase 3.3 Code Prerequisites Identified:**
   - Fix [PurchaseReturnRepository.php#L616-L622](file:///Users/macminim4/Projects/StockMate_Final/app/Repositories/PurchaseReturnRepository.php#L616-L622) (`PAID` returns leaving `paid_amount = NULL`).
   - Scope child `PurchaseItem` queries in [VariableProductService.php#L60](file:///Users/macminim4/Projects/StockMate_Final/app/Services/Product/VariableProductService.php#L60) and `canDelete()` callers via `whereHas('purchase', ...)` (`tenant_id NOT NULL`).
   - Fix [PhaseC2Batch5ABackendTest.php#L381-L419](file:///Users/macminim4/Projects/StockMate_Final/tests/Feature/PhaseC2Batch5ABackendTest.php#L381-L419) (`$this->productA->id` + `DatabaseTransactions`).
3. **Production Voucher Gate:** Obtain real vendor statements/receipts separately before any future non-dev backfill.

---

## 6. Final Recommendation

Approve this disposition policy as the **authoritative local QA & ledger-scope baseline** and advance from **Phase 3.2.x Audits** to **Phase 3.3 Implementation Planning** (Step 1: Option B+ DDL + composite FKs + exclusion-aware invariants + repository fixes + isolated test suites; **zero** historical payment fabrication for Groups A–D).

*Stopped after creating this report. No Phase 3.3 implementation, source edits, database changes, migrations, or Git actions were performed.*
