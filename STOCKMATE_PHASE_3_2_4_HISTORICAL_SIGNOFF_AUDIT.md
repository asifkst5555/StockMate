# StockMate Phase 3.2.4 — Historical Data Sign-Off & Pre-Implementation Audit

- **Date:** 2026-12-19
- **Project:** `/Users/macminim4/Projects/StockMate_Final`
- **Branch:** `fix/profit-calculation-and-user-role`
- **Reviewed Baseline:**
  - [STOCKMATE_PHASE_3_2_2_FINAL_SUPPLIER_LEDGER_SPECIFICATION.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_PHASE_3_2_2_FINAL_SUPPLIER_LEDGER_SPECIFICATION.md)
  - [STOCKMATE_PHASE_3_2_3_FINAL_IMPLEMENTATION_READINESS_REVIEW.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_PHASE_3_2_3_FINAL_IMPLEMENTATION_READINESS_REVIEW.md)
- **Mode:** **STRICT READ-ONLY** (Zero source edits, zero DB writes/migrations, zero Git/Production actions)

---

## Final Decision

**BLOCKED — MANUAL HISTORICAL INVESTIGATION REQUIRED**

While all `31` NULL-status purchases, `12` missing-`partial_amount` purchases, and `2` NULL-`paid_amount` returns have complete row-level evidence ready in the resolution manifest (`NOT APPROVED` awaiting operator sign-off), the **`8` legacy NULL-tenant purchases (`#332, #361, #410, #446, #478, #514, #550, #598`)** contain an unresolved **cross-tenant structural conflict** between their supplier/warehouse/store tenant (`c2b5_tA_*`) and their `purchase_items.product_id = 312` (`product_tenant_id = afa562da-b1d3-40e7-9889-8b44d7ed0379`), blocking composite `(tenant_id, purchase_id)` foreign keys and `tenant_id NOT NULL` migration steps until an operator verifies their disposition (`BLOCKED — MANUAL OWNER VERIFICATION REQUIRED`).

---

## 1. Task 1 — Complete Historical Resolution Manifest (`53` Records; All `NOT APPROVED`)

### 1.1 Bucket 1 — `31` Purchases with `payment_status IS NULL` and Non-Zero `paid_amount`
- **Evidence Across All 31 Rows:**
  - Every record (`#115`, `#174–#203`) has `status = 1 (RECEIVED)`, `paid_amount == received_amount == grand_total == SUM(purchase_items.sub_total)`, `partial_amount = NULL`, matching same-tenant `supplier_id`, same-tenant `warehouse_id`, same-tenant non-null `payment_type` (`#457 Cash`, `#1088/#1090/#1092 Credit / Debit Card`), and corresponding `stock_movements`. (`fifo_layers = 0` on all `31` because seeded prior to FIFO backfill.)
  - Three rows (`#174`, `#184`, `#194`) also have completed `PAID` Purchase Returns (`PR_11138`, `PR_11139`, `PR_11140`, `$12.40` each) on the same parent purchase.
- **Conflict / Missing Evidence:** [Purchases.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/purchase/Purchases.js#L88) currently renders `payment_status == NULL` as `UNPAID ($0 paid)`, directly contradicting `paid_amount == received_amount == grand_total` stored in DB and exported by `UniversalReportService`. Explicit sign-off is required before switching status to `PAID (1)`.

| ID | Ref | Tenant | Date | Supplier | WH | Grand | Paid | Recv | PM | Items (Sum) | Ret | Recommended Action | Approval Status |
|---:|---|---|---|---|---:|---:|---:|---:|---|---|---:|---|---|
| 115 | `PU_111115` | `afa562da…` | 2026-11-23 | #204 QA Controlled Supplier Ltd | #339 | $4000.00 | $4000.00 | $4000.00 | #457 Cash | 1 ($4000.00) | 0 | `mark_paid` + `backfill_amount` | `NOT APPROVED` |
| 174 | `PO_111174` | `f58e82d5…` | 2026-11-07 | #283 UNFI Northeast Distribution | #1 | $624.60 | $624.60 | $624.60 | #1088 Credit / Debit Card | 5 ($624.60) | 1 | `mark_paid` + `backfill_amount` | `NOT APPROVED` |
| 175 | `PO_111175` | `f58e82d5…` | 2026-11-08 | #284 Sysco Metro New York | #1 | $373.80 | $373.80 | $373.80 | #1088 Credit / Debit Card | 5 ($373.80) | 0 | `mark_paid` + `backfill_amount` | `NOT APPROVED` |
| 176 | `PO_111176` | `f58e82d5…` | 2026-11-09 | #285 C&S Wholesale Grocers | #1 | $337.20 | $337.20 | $337.20 | #1088 Credit / Debit Card | 5 ($337.20) | 0 | `mark_paid` + `backfill_amount` | `NOT APPROVED` |
| 177 | `PO_111177` | `f58e82d5…` | 2026-11-10 | #286 KeHE Distributors East | #1 | $482.70 | $482.70 | $482.70 | #1088 Credit / Debit Card | 5 ($482.70) | 0 | `mark_paid` + `backfill_amount` | `NOT APPROVED` |
| 178 | `PO_111178` | `f58e82d5…` | 2026-11-11 | #287 Liberty Coca-Cola Beverages NY | #1 | $307.80 | $307.80 | $307.80 | #1088 Credit / Debit Card | 5 ($307.80) | 0 | `mark_paid` + `backfill_amount` | `NOT APPROVED` |
| 179 | `PO_111179` | `f58e82d5…` | 2026-11-12 | #288 PepsiCo Northeast Direct | #1 | $367.80 | $367.80 | $367.80 | #1088 Credit / Debit Card | 5 ($367.80) | 0 | `mark_paid` + `backfill_amount` | `NOT APPROVED` |
| 180 | `PO_111180` | `f58e82d5…` | 2026-11-13 | #289 Procter & Gamble Retail Supply | #1 | $373.20 | $373.20 | $373.20 | #1088 Credit / Debit Card | 5 ($373.20) | 0 | `mark_paid` + `backfill_amount` | `NOT APPROVED` |
| 181 | `PO_111181` | `f58e82d5…` | 2026-11-14 | #290 Hunts Point Fresh Produce Co-Op | #1 | $501.60 | $501.60 | $501.60 | #1088 Credit / Debit Card | 5 ($501.60) | 0 | `mark_paid` + `backfill_amount` | `NOT APPROVED` |
| 182 | `PO_111182` | `f58e82d5…` | 2026-11-15 | #283 UNFI Northeast Distribution | #1 | $620.70 | $620.70 | $620.70 | #1088 Credit / Debit Card | 5 ($620.70) | 0 | `mark_paid` + `backfill_amount` | `NOT APPROVED` |
| 183 | `PO_111183` | `f58e82d5…` | 2026-11-16 | #284 Sysco Metro New York | #1 | $586.50 | $586.50 | $586.50 | #1088 Credit / Debit Card | 5 ($586.50) | 0 | `mark_paid` + `backfill_amount` | `NOT APPROVED` |
| 184 | `PO_111184` | `5f26af71…` | 2026-11-07 | #291 UNFI Northeast Distribution | #293 | $624.60 | $624.60 | $624.60 | #1090 Credit / Debit Card | 5 ($624.60) | 1 | `mark_paid` + `backfill_amount` | `NOT APPROVED` |
| 185 | `PO_111185` | `5f26af71…` | 2026-11-08 | #292 Sysco Metro New York | #293 | $373.80 | $373.80 | $373.80 | #1090 Credit / Debit Card | 5 ($373.80) | 0 | `mark_paid` + `backfill_amount` | `NOT APPROVED` |
| 186 | `PO_111186` | `5f26af71…` | 2026-11-09 | #293 C&S Wholesale Grocers | #293 | $337.20 | $337.20 | $337.20 | #1090 Credit / Debit Card | 5 ($337.20) | 0 | `mark_paid` + `backfill_amount` | `NOT APPROVED` |
| 187 | `PO_111187` | `5f26af71…` | 2026-11-10 | #294 KeHE Distributors East | #293 | $482.70 | $482.70 | $482.70 | #1090 Credit / Debit Card | 5 ($482.70) | 0 | `mark_paid` + `backfill_amount` | `NOT APPROVED` |
| 188 | `PO_111188` | `5f26af71…` | 2026-11-11 | #295 Liberty Coca-Cola Beverages NY | #293 | $307.80 | $307.80 | $307.80 | #1090 Credit / Debit Card | 5 ($307.80) | 0 | `mark_paid` + `backfill_amount` | `NOT APPROVED` |
| 189 | `PO_111189` | `5f26af71…` | 2026-11-12 | #296 PepsiCo Northeast Direct | #293 | $367.80 | $367.80 | $367.80 | #1090 Credit / Debit Card | 5 ($367.80) | 0 | `mark_paid` + `backfill_amount` | `NOT APPROVED` |
| 190 | `PO_111190` | `5f26af71…` | 2026-11-13 | #297 Procter & Gamble Retail Supply | #293 | $373.20 | $373.20 | $373.20 | #1090 Credit / Debit Card | 5 ($373.20) | 0 | `mark_paid` + `backfill_amount` | `NOT APPROVED` |
| 191 | `PO_111191` | `5f26af71…` | 2026-11-14 | #298 Hunts Point Fresh Produce Co-Op | #293 | $501.60 | $501.60 | $501.60 | #1090 Credit / Debit Card | 5 ($501.60) | 0 | `mark_paid` + `backfill_amount` | `NOT APPROVED` |
| 192 | `PO_111192` | `5f26af71…` | 2026-11-15 | #291 UNFI Northeast Distribution | #293 | $620.70 | $620.70 | $620.70 | #1090 Credit / Debit Card | 5 ($620.70) | 0 | `mark_paid` + `backfill_amount` | `NOT APPROVED` |
| 193 | `PO_111193` | `5f26af71…` | 2026-11-16 | #292 Sysco Metro New York | #293 | $586.50 | $586.50 | $586.50 | #1090 Credit / Debit Card | 5 ($586.50) | 0 | `mark_paid` + `backfill_amount` | `NOT APPROVED` |
| 194 | `PO_111194` | `42446254…` | 2026-11-07 | #299 UNFI Northeast Distribution | #560 | $624.60 | $624.60 | $624.60 | #1092 Credit / Debit Card | 5 ($624.60) | 1 | `mark_paid` + `backfill_amount` | `NOT APPROVED` |
| 195 | `PO_111195` | `42446254…` | 2026-11-08 | #300 Sysco Metro New York | #560 | $373.80 | $373.80 | $373.80 | #1092 Credit / Debit Card | 5 ($373.80) | 0 | `mark_paid` + `backfill_amount` | `NOT APPROVED` |
| 196 | `PO_111196` | `42446254…` | 2026-11-09 | #301 C&S Wholesale Grocers | #560 | $337.20 | $337.20 | $337.20 | #1092 Credit / Debit Card | 5 ($337.20) | 0 | `mark_paid` + `backfill_amount` | `NOT APPROVED` |
| 197 | `PO_111197` | `42446254…` | 2026-11-10 | #302 KeHE Distributors East | #560 | $482.70 | $482.70 | $482.70 | #1092 Credit / Debit Card | 5 ($482.70) | 0 | `mark_paid` + `backfill_amount` | `NOT APPROVED` |
| 198 | `PO_111198` | `42446254…` | 2026-11-11 | #303 Liberty Coca-Cola Beverages NY | #560 | $307.80 | $307.80 | $307.80 | #1092 Credit / Debit Card | 5 ($307.80) | 0 | `mark_paid` + `backfill_amount` | `NOT APPROVED` |
| 199 | `PO_111199` | `42446254…` | 2026-11-12 | #304 PepsiCo Northeast Direct | #560 | $367.80 | $367.80 | $367.80 | #1092 Credit / Debit Card | 5 ($367.80) | 0 | `mark_paid` + `backfill_amount` | `NOT APPROVED` |
| 200 | `PO_111200` | `42446254…` | 2026-11-13 | #305 Procter & Gamble Retail Supply | #560 | $373.20 | $373.20 | $373.20 | #1092 Credit / Debit Card | 5 ($373.20) | 0 | `mark_paid` + `backfill_amount` | `NOT APPROVED` |
| 201 | `PO_111201` | `42446254…` | 2026-11-14 | #306 Hunts Point Fresh Produce Co-Op | #560 | $501.60 | $501.60 | $501.60 | #1092 Credit / Debit Card | 5 ($501.60) | 0 | `mark_paid` + `backfill_amount` | `NOT APPROVED` |
| 202 | `PO_111202` | `42446254…` | 2026-11-15 | #299 UNFI Northeast Distribution | #560 | $620.70 | $620.70 | $620.70 | #1092 Credit / Debit Card | 5 ($620.70) | 0 | `mark_paid` + `backfill_amount` | `NOT APPROVED` |
| 203 | `PO_111203` | `42446254…` | 2026-11-16 | #300 Sysco Metro New York | #560 | $586.50 | $586.50 | $586.50 | #1092 Credit / Debit Card | 5 ($586.50) | 0 | `mark_paid` + `backfill_amount` | `NOT APPROVED` |

### 1.2 Bucket 2 — `12` `PARTIAL` (`payment_status = 3`) Purchases with `partial_amount IS NULL`
- **Evidence Across All 12 Rows:** `paid_amount == received_amount == 50% of grand_total`, valid same-tenant `supplier_id`/`warehouse_id`/`payment_type`, `3` items (`items_subtotal_sum + $50/$200 shipping = grand_total`), `0` returns. Rows `#86, #98, #110` have `status = 3 (ORDERED)` (`0` stock movements -> `DepositHeldOnOpenOrders`).
- **Conflict / Missing Evidence:** `partial_amount IS NULL` causes `purchase-pdf.blade.php` to print `$0.00` paid (`Purchases.js` prints 50%). Requires operator confirmation to sync `partial_amount = paid_amount` and backfill `paid_amount`.

| ID | Ref | Tenant | Date | PO Status | Supplier | WH | Grand | Paid | Partial | Recv | PM | Items (Sum) | Recommended Action | Approval Status |
|---:|---|---|---|---|---:|---:|---:|---:|---|---:|---|---|---|---:|
| 77 | `PU-FMC-0002` | `afa562da…` | 2026-10-28 | `1 (RECEIVED)` | #163 Meghna Edible Oil Distributors | #339 | $12436.00 | $6218.00 | `NULL` | $6218.00 | #462 Card / Bank Transfer | 3 ($12236.00) | `backfill_amount` | `NOT APPROVED` |
| 80 | `PU-FMC-0005` | `afa562da…` | 2026-11-03 | `1 (RECEIVED)` | #166 Pran-RFL Kushtia Distribution | #339 | $7602.00 | $3801.00 | `NULL` | $3801.00 | #457 Cash | 3 ($7552.00) | `backfill_amount` | `NOT APPROVED` |
| 83 | `PU-FMC-0008` | `afa562da…` | 2026-11-09 | `1 (RECEIVED)` | #169 Kazi Poultry & Eggs Hub | #339 | $37510.00 | $18755.00 | `NULL` | $18755.00 | #462 Card / Bank Transfer | 3 ($37310.00) | `backfill_amount` | `NOT APPROVED` |
| 86 | `PU-FMC-0011` | `afa562da…` | 2026-11-15 | `3 (ORDERED)` | #172 Padma Fresh Produce Traders | #339 | $23950.00 | $11975.00 | `NULL` | $11975.00 | #457 Cash | 3 ($23750.00) | `backfill_amount` *(open-order deposit)* | `NOT APPROVED` |
| 89 | `PU-FMB-0002` | `98169c81…` | 2026-10-28 | `1 (RECEIVED)` | #175 Meghna Edible Oil Distributors | #340 | $5520.00 | $2760.00 | `NULL` | $2760.00 | #468 Card / Bank Transfer | 3 ($5320.00) | `backfill_amount` | `NOT APPROVED` |
| 92 | `PU-FMB-0005` | `98169c81…` | 2026-11-03 | `1 (RECEIVED)` | #178 Pran-RFL Kushtia Distribution | #340 | $3118.00 | $1559.00 | `NULL` | $1559.00 | #463 Cash | 3 ($3068.00) | `backfill_amount` | `NOT APPROVED` |
| 95 | `PU-FMB-0008` | `98169c81…` | 2026-11-09 | `1 (RECEIVED)` | #181 Kazi Poultry & Eggs Hub | #340 | $14760.00 | $7380.00 | `NULL` | $7380.00 | #468 Card / Bank Transfer | 3 ($14560.00) | `backfill_amount` | `NOT APPROVED` |
| 98 | `PU-FMB-0011` | `98169c81…` | 2026-11-15 | `3 (ORDERED)` | #184 Padma Fresh Produce Traders | #340 | $9700.00 | $4850.00 | `NULL` | $4850.00 | #463 Cash | 3 ($9500.00) | `backfill_amount` *(open-order deposit)* | `NOT APPROVED` |
| 101 | `PU-FMM-0002` | `7b1b41ee…` | 2026-10-28 | `1 (RECEIVED)` | #187 Meghna Edible Oil Distributors | #341 | $7116.00 | $3558.00 | `NULL` | $3558.00 | #474 Card / Bank Transfer | 3 ($6916.00) | `backfill_amount` | `NOT APPROVED` |
| 104 | `PU-FMM-0005` | `7b1b41ee…` | 2026-11-03 | `1 (RECEIVED)` | #190 Pran-RFL Kushtia Distribution | #341 | $4298.00 | $2149.00 | `NULL` | $2149.00 | #469 Cash | 3 ($4248.00) | `backfill_amount` | `NOT APPROVED` |
| 107 | `PU-FMM-0008` | `7b1b41ee…` | 2026-11-09 | `1 (RECEIVED)` | #193 Kazi Poultry & Eggs Hub | #341 | $21130.00 | $10565.00 | `NULL` | $10565.00 | #474 Card / Bank Transfer | 3 ($20930.00) | `backfill_amount` | `NOT APPROVED` |
| 110 | `PU-FMM-0011` | `7b1b41ee…` | 2026-11-15 | `3 (ORDERED)` | #196 Padma Fresh Produce Traders | #341 | $13500.00 | $6750.00 | `NULL` | $6750.00 | #469 Cash | 3 ($13300.00) | `backfill_amount` *(open-order deposit)* | `NOT APPROVED` |

### 1.3 Bucket 3 — `2` `PurchaseReturn` Records with `paid_amount IS NULL`
*(Also noted globally: `#167 PR_111167` has `status = 2 PENDING, payment_status = 2 UNPAID, received_amount = 0, paid_amount = NULL` -> validly unpaid/pending, `skip`.)*

| ID | Ref | Tenant | Date | Parent Purchase | Supplier | WH | Grand | Recv | Paid | Status / PayStatus | PM | Evidence & Conflict | Recommended Action | Approval Status |
|---:|---|---|---|---|---:|---:|---:|---:|---|---|---|---|---|---|
| 166 | `PR_111166` | `1945c6ec…` | 2026-12-13 | `#618 PU_111618` (`$695.60 PAID`) | #1196 QA Metro Foods Wholesale | #3299 | $15.00 | $15.00 | `NULL` | `1 (COMPLETED)` / `1 (PAID)` | #2606 Bank Transfer | `received_amount == grand_total`; parent already paid; `paid_amount` left `NULL` by seeder | `backfill_amount` (`refund` `$15.00`) | `NOT APPROVED` |
| 171 | `PR_111171` | `1945c6ec…` | 2026-12-19 | `#631 PU_111631` (`$61.50 PAID`) | #1195 QA Apex Tech Distribution | #3299 | $19.80 | $19.80 | `NULL` | `1 (COMPLETED)` / `1 (PAID)` | #2604 Cash | `received_amount == grand_total`; parent already paid; `paid_amount` left `NULL` | `backfill_amount` (`refund` `$19.80`) | `NOT APPROVED` |

---

## 2. Task 2 — Tenant Ownership Investigation (`8` NULL-Tenant Purchases)

### Direct Inspection of All `8` Records (`#332, #361, #410, #446, #478, #514, #550, #598`)

Every single record exhibits **identical cross-tenant contamination** (created 2026-11-25/26 without `tenant_id` populated, zero payments, zero references, zero stock movements, zero FIFO layers, zero linked returns, zero import/notification records):

| ID | Created At | Purchase Fields (`ref, grand, paid, pay_status, status`) | Supplier (`ID / Name / Tenant`) | Warehouse (`ID / Name / Tenant`) | Linked Store (`ID / User`) | `purchase_items` Product (`ItemID / ProductID / Code / Product Tenant`) | Conflicts / Classification | Recommended Action / Approval |
|---:|---|---|---|---|---|---|---|---|
| 332 | 2026-11-25 15:08:11 | `ref=NULL, grand=$100, paid=NULL, ps=NULL, st=1` | `#518 C2B5Sup_A_2nd3c4lc` (`c2b5_tA_2nd3c4lc`) | `#1544 C2B5WH_A_2nd3c4lc` (`c2b5_tA_2nd3c4lc`) | `#2221 / user #2604` (`c2b5_tA_2nd3c4lc`) | `#614 / prod #312 FMC-001` (**`afa562da-b1d3-40e7-9889-8b44d7ed0379`**) | **CROSS-TENANT ITEM CONFLICT** (Supplier/WH/Store in `c2b5_tA_*` vs Product `#312` in `afa562da…`; orphan test artifact) | `require_manual_review` (**`BLOCKED — MANUAL OWNER VERIFICATION REQUIRED`**) / `NOT APPROVED` |
| 361 | 2026-11-25 15:10:54 | `ref=NULL, grand=$100, paid=NULL, ps=NULL, st=1` | `#595 C2B5Sup_A_gfpfkwws` (`c2b5_tA_gfpfkwws`) | `#1798 C2B5WH_A_gfpfkwws` (`c2b5_tA_gfpfkwws`) | `#2451 / user #2917` (`c2b5_tA_gfpfkwws`) | `#642 / prod #312 FMC-001` (**`afa562da-b1d3-40e7-9889-8b44d7ed0379`**) | Same cross-tenant conflict & zero movement/payment trail | `require_manual_review` (**`BLOCKED — MANUAL OWNER VERIFICATION REQUIRED`**) / `NOT APPROVED` |
| 410 | 2026-11-25 15:29:13 | `ref=NULL, grand=$100, paid=NULL, ps=NULL, st=1` | `#702 C2B5Sup_A_hcwnizoo` (`c2b5_tA_hcwnizoo`) | `#2138 C2B5WH_A_hcwnizoo` (`c2b5_tA_hcwnizoo`) | `#2785 / user #3354` (`c2b5_tA_hcwnizoo`) | `#690 / prod #312 FMC-001` (**`afa562da-b1d3-40e7-9889-8b44d7ed0379`**) | Same cross-tenant conflict & zero movement/payment trail | `require_manual_review` (**`BLOCKED — MANUAL OWNER VERIFICATION REQUIRED`**) / `NOT APPROVED` |
| 446 | 2026-11-25 15:40:09 | `ref=NULL, grand=$100, paid=NULL, ps=NULL, st=1` | `#788 C2B5Sup_A_2vnpdmbm` (`c2b5_tA_2vnpdmbm`) | `#2427 C2B5WH_A_2vnpdmbm` (`c2b5_tA_2vnpdmbm`) | `#3052 / user #3713` (`c2b5_tA_2vnpdmbm`) | `#725 / prod #312 FMC-001` (**`afa562da-b1d3-40e7-9889-8b44d7ed0379`**) | Same cross-tenant conflict & zero movement/payment trail | `require_manual_review` (**`BLOCKED — MANUAL OWNER VERIFICATION REQUIRED`**) / `NOT APPROVED` |
| 478 | 2026-11-25 16:02:27 | `ref=NULL, grand=$100, paid=NULL, ps=NULL, st=1` | `#871 C2B5Sup_A_nxr170cm` (`c2b5_tA_nxr170cm`) | `#2689 C2B5WH_A_nxr170cm` (`c2b5_tA_nxr170cm`) | `#3290 / user #4032` (`c2b5_tA_nxr170cm`) | `#756 / prod #312 FMC-001` (**`afa562da-b1d3-40e7-9889-8b44d7ed0379`**) | Same cross-tenant conflict & zero movement/payment trail | `require_manual_review` (**`BLOCKED — MANUAL OWNER VERIFICATION REQUIRED`**) / `NOT APPROVED` |
| 514 | 2026-11-25 16:02:37 | `ref=NULL, grand=$100, paid=NULL, ps=NULL, st=1` | `#957 C2B5Sup_A_fc6yoznr` (`c2b5_tA_fc6yoznr`) | `#2965 C2B5WH_A_fc6yoznr` (`c2b5_tA_fc6yoznr`) | `#3512 / user #4340` (`c2b5_tA_fc6yoznr`) | `#791 / prod #312 FMC-001` (**`afa562da-b1d3-40e7-9889-8b44d7ed0379`**) | Same cross-tenant conflict & zero movement/payment trail | `require_manual_review` (**`BLOCKED — MANUAL OWNER VERIFICATION REQUIRED`**) / `NOT APPROVED` |
| 550 | 2026-11-25 16:02:55 | `ref=NULL, grand=$100, paid=NULL, ps=NULL, st=1` | `#1043 C2B5Sup_A_a5pku8tt` (`c2b5_tA_a5pku8tt`) | `#3241 C2B5WH_A_a5pku8tt` (`c2b5_tA_a5pku8tt`) | `#3734 / user #4648` (`c2b5_tA_a5pku8tt`) | `#826 / prod #312 FMC-001` (**`afa562da-b1d3-40e7-9889-8b44d7ed0379`**) | Same cross-tenant conflict & zero movement/payment trail | `require_manual_review` (**`BLOCKED — MANUAL OWNER VERIFICATION REQUIRED`**) / `NOT APPROVED` |
| 598 | 2026-11-26 12:59:20 | `ref=NULL, grand=$100, paid=NULL, ps=NULL, st=1` | `#1153 C2B5Sup_A_s02byyd8` (`c2b5_tA_s02byyd8`) | `#3592 C2B5WH_A_s02byyd8` (`c2b5_tA_s02byyd8`) | `#4455 / user #5509` (`c2b5_tA_s02byyd8`) | `#873 / prod #312 FMC-001` (**`afa562da-b1d3-40e7-9889-8b44d7ed0379`**) | Same cross-tenant conflict & zero movement/payment trail | `require_manual_review` (**`BLOCKED — MANUAL OWNER VERIFICATION REQUIRED`**) / `NOT APPROVED` |

- **Root Cause Observation:** All 8 rows were leftover PHPUnit test inserts (`C2B5Sup_A_*` / `C2B5WH_A_*`) targeting a pre-existing FreshMart SKU (`product_id=312` in `afa562da…`) without setting `purchases.tenant_id`. Because parent (`supplier`/`warehouse`) and child (`purchase_items.product_id`) belong to two different tenants, they **must NOT** be auto-assigned to `c2b5_tA_*` without operator approval (`assign_tenant` + fixing item OR explicit quarantine/archival).

---

## 3. Task 3 — Backfill Safety & Resolution Manifest Specification

### 3.1 Proposed `--resolution-manifest` JSON Structure
```json
{
  "manifest_version": "1.0",
  "environment": "local_dev_or_target_name",
  "approved_by": "<operator_id_or_name>",
  "approved_at": "<ISO-8601 timestamp>",
  "resolutions": {
    "purchases": {
      "115": { "action": "mark_paid_and_backfill_amount", "payment_status": 1, "paid_amount": 4000.00, "approved": false },
      "77":  { "action": "backfill_amount_and_sync_partial", "payment_status": 3, "paid_amount": 6218.00, "approved": false },
      "332": { "action": "require_manual_review", "target_tenant_id": null, "approved": false }
    },
    "purchase_returns": {
      "166": { "action": "backfill_refund_amount", "refund_amount": 15.00, "approved": false },
      "171": { "action": "backfill_refund_amount", "refund_amount": 19.80, "approved": false }
    }
  }
}
```
- **Hard Gate:** `--commit` must fail fast (`exit 1`) if **any** record from `--dry-run` ambiguity export is missing from `resolutions`, has `approved !== true`, or has `action === "require_manual_review"` / `action === "skip"` without an explicit disposition compatible with NOT NULL tenant composite FKs.

### 3.2 Validation Checklist Results
1. **Dry-Run Export Completeness:** Must scan 100% of `purchases` and `purchases_return` across ALL tenants (`withoutGlobalScopes()`), emitting Rules `R2, R3, R4-null-partial, R5, R7, R8, R9, R10`, `NULL tenant_id`, `OB_SUPP_*`, and PurchaseReturn `paid_amount = NULL` / mismatch rows.
2. **Snapshot Preservation:** Before modifying any header column (`payment_status`, `partial_amount`, `paid_amount`, `tenant_id`), insert original row state JSON into non-destructive `supplier_ledger_migration_backups`.
3. **Idempotency:** Deterministic `reference` (`MIG_PO_{id}`, `MIG_PR_REFUND_{id}`) + `UNIQUE(tenant_id, reference)` + inside-transaction existence checks guarantee `0` duplicate inserts across repeated runs.
4. **Composite Tenant-Scoped FK Prerequisites:** Composite `(tenant_id, purchase_id)` FKs **CANNOT** be created cleanly while `purchases` contains `NULL tenant_id` rows (`#332..#598`) if referenced by `NOT NULL` allocation keys; Step 1 must add `UNIQUE(tenant_id, id)` indexes on `suppliers`/`purchases`/`purchases_return`, resolve the `8` rows first per operator sign-off, and only then enable composite FKs.
5. **Non-Destructive Rollback:** Dropping `purchase_payment_allocations`, `purchase_payments`, `suppliers.opening_balance*` and restoring `supplier_ledger_migration_backups` reverts DB state cleanly without deleting or corrupting original `purchases` or `purchases_return` records.

---

## 4. Final Blockers Before Phase 3.3

1. **Blocker 1 (Task 2):** Manual owner verification and disposition approval for the **`8` `NULL`-tenant purchases (`#332, #361, #410, #446, #478, #514, #550, #598`)** with cross-tenant `product_id = 312`.
2. **Blocker 2 (Task 1):** Explicit operator sign-off (`approved: true`) in the manifest for:
   - `31` `NULL`-status purchases (`#115`, `#174–#203`),
   - `12` `PARTIAL` missing-`partial_amount` purchases (`#77, #80, #83, #86, #89, #92, #95, #98, #101, #104, #107, #110`, including `3` `ORDERED` deposits),
   - `2` `PurchaseReturn` `NULL`-`paid_amount` rows (`#166`, `#171`).
3. **Blocker 3 (Target Environment):** Run `--dry-run` against the target environment's live schema before any production release, because UI-created rows (`PurchaseForm.js`) on another DB could surface additional `R2/R3` rows not present in local dev data.

*Stopped after creating this report. Zero code, database, migration, or Git modifications were made.*
