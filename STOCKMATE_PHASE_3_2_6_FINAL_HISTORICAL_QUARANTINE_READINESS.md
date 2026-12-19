# StockMate Phase 3.2.6 — Final Historical Quarantine & Ledger Migration Readiness Review

- **Date:** 2026-12-19
- **Project:** `/Users/macminim4/Projects/StockMate_Final`
- **Branch:** `fix/profit-calculation-and-user-role`
- **Reviewed Reference Reports (Read Completely):**
  - [STOCKMATE_PHASE_3_2_2_FINAL_SUPPLIER_LEDGER_SPECIFICATION.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_PHASE_3_2_2_FINAL_SUPPLIER_LEDGER_SPECIFICATION.md)
  - [STOCKMATE_PHASE_3_2_3_FINAL_IMPLEMENTATION_READINESS_REVIEW.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_PHASE_3_2_3_FINAL_IMPLEMENTATION_READINESS_REVIEW.md)
  - [STOCKMATE_PHASE_3_2_4_HISTORICAL_SIGNOFF_AUDIT.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_PHASE_3_2_4_HISTORICAL_SIGNOFF_AUDIT.md)
  - [STOCKMATE_PHASE_3_2_5_CROSS_TENANT_OWNERSHIP_INVESTIGATION.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_PHASE_3_2_5_CROSS_TENANT_OWNERSHIP_INVESTIGATION.md)
- **Mode:** **STRICT READ-ONLY** (Zero source, migration, application DB, test, Git, or Production changes; composite FK tests ran exclusively on in-memory SQLite and a disposable MySQL test database `__tmp_phase326_fk_verify` that was dropped immediately afterward)

---

## Final Decision

**BLOCKED — MANUAL HISTORICAL SIGN-OFF REQUIRED**

**Executive Summary:**  
All technical architecture questions for Phase 3.3 are now verified closed:
1. **8-Record Quarantine Policy Defined:** Purchases `#332, #361, #410, #446, #478, #514, #550, #598` remain preserved in `purchases` with `tenant_id IS NULL` (zero fake tenant assignment, zero ledger/financial backfill) and are excluded from supplier ledger migration and financial reporting.
2. **Composite FK Design Empirically Verified (`8/8` Checks PASS on MySQL `8.0.46` & SQLite `3.54.1`):** Adding `UNIQUE (tenant_id, id)` on `purchases` and `FOREIGN KEY (tenant_id, purchase_id) REFERENCES purchases (tenant_id, id) ON DELETE RESTRICT` on `purchase_payment_allocations` coexists cleanly with `tenant_id IS NULL` rows, enforces tenant isolation, allows `opening_payable` (`purchase_id IS NULL`), **physically rejects** any ledger allocation against `#332..#598`, and rolls back non-destructively.
3. **Child-Record (`PurchaseItem`) Isolation Audited:** Financial reports, supplier ledgers, and inventory valuation are unaffected by `#332..#598`; 4 secondary `PurchaseItem` query sites (`VariableProductService.php:60` + `canDelete()` callers) require `whereHas('purchase', ...)` tenant-scoping in Phase 3.3.

**Why Still `BLOCKED — MANUAL HISTORICAL SIGN-OFF REQUIRED`:** Zero historical records (`0/53`) have explicit operator approval (`approval_status = NOT APPROVED`) yet. Until an operator formally approves both the 8-record quarantine policy and the resolution dispositions for the remaining `45` financial ambiguity records (`31` NULL-status purchases + `12` missing-`partial_amount` purchases + `2` `PurchaseReturn` `paid_amount = NULL` rows), Phase 3.3 migration/backfill execution must remain blocked.

---

## 1. Finalized 8-Record Quarantine Policy (`#332, #361, #410, #446, #478, #514, #550, #598`)

### Policy Invariants
- **Preserve `purchases.tenant_id IS NULL`:** Never invent tenant ownership or overwrite historical columns on these `8` rows.
- **Exclude from Supplier Ledger & Backfill:** Because `paid_amount = NULL`, `received_amount = NULL`, `payment_status = NULL`, `payment_type = NULL`, `0` FIFO layers, `0` stock movements, and `0` returns exist, **no** `purchase_payments` or `purchase_payment_allocations` rows are generated for them.
- **Physical DB Isolation:** Because `purchase_payment_allocations.tenant_id` is `NOT NULL` and has composite FK `(tenant_id, purchase_id) -> purchases(tenant_id, id)`, **no tenant (`c2b5_tA_*` or `afa562da…`) can attach allocations to `#332..#598`** while their `purchases.tenant_id` stays `NULL`.

### Deterministic Quarantine Manifest (Unmodified in DB; Awaiting Approval)

| `purchase_id` | `reason` | `evidence_reference` | `exclusion_from_ledger` | `exclusion_from_financial_reports` | `approval_status` |
|---:|---|---|---:|---:|---|
| `332` | Orphan PHPUnit test artifact (`tenant_id IS NULL`, child `purchase_items#614` references `product_id=312` in `afa562da…` while supplier `#518` / WH `#1544` belong to `c2b5_tA_2nd3c4lc`); 0 movements/payments/FIFO | [PhaseC2Batch5ABackendTest.php#L381-L419](file:///Users/macminim4/Projects/StockMate_Final/tests/Feature/PhaseC2Batch5ABackendTest.php#L381-L419); [Purchase.php#L82-L100](file:///Users/macminim4/Projects/StockMate_Final/app/Models/Purchase.php#L82-L100); `created_at=2026-11-25 15:08:11` | `true` | `true` | `NOT APPROVED` |
| `361` | Orphan PHPUnit test artifact (`tenant_id IS NULL`, child `#642` -> `product_id=312` vs supplier `#595` / WH `#1798` in `c2b5_tA_gfpfkwws`); 0 movements/payments/FIFO | [PhaseC2Batch5ABackendTest.php#L381-L419](file:///Users/macminim4/Projects/StockMate_Final/tests/Feature/PhaseC2Batch5ABackendTest.php#L381-L419); `created_at=2026-11-25 15:10:54` | `true` | `true` | `NOT APPROVED` |
| `410` | Orphan PHPUnit test artifact (`tenant_id IS NULL`, child `#690` -> `product_id=312` vs supplier `#702` / WH `#2138` in `c2b5_tA_hcwnizoo`); 0 movements/payments/FIFO | [PhaseC2Batch5ABackendTest.php#L381-L419](file:///Users/macminim4/Projects/StockMate_Final/tests/Feature/PhaseC2Batch5ABackendTest.php#L381-L419); `created_at=2026-11-25 15:29:13` | `true` | `true` | `NOT APPROVED` |
| `446` | Orphan PHPUnit test artifact (`tenant_id IS NULL`, child `#725` -> `product_id=312` vs supplier `#788` / WH `#2427` in `c2b5_tA_2vnpdmbm`); 0 movements/payments/FIFO | [PhaseC2Batch5ABackendTest.php#L381-L419](file:///Users/macminim4/Projects/StockMate_Final/tests/Feature/PhaseC2Batch5ABackendTest.php#L381-L419); `created_at=2026-11-25 15:40:09` | `true` | `true` | `NOT APPROVED` |
| `478` | Orphan PHPUnit test artifact (`tenant_id IS NULL`, child `#756` -> `product_id=312` vs supplier `#871` / WH `#2689` in `c2b5_tA_nxr170cm`); 0 movements/payments/FIFO | [PhaseC2Batch5ABackendTest.php#L381-L419](file:///Users/macminim4/Projects/StockMate_Final/tests/Feature/PhaseC2Batch5ABackendTest.php#L381-L419); `created_at=2026-11-25 16:02:27` | `true` | `true` | `NOT APPROVED` |
| `514` | Orphan PHPUnit test artifact (`tenant_id IS NULL`, child `#791` -> `product_id=312` vs supplier `#957` / WH `#2965` in `c2b5_tA_fc6yoznr`); 0 movements/payments/FIFO | [PhaseC2Batch5ABackendTest.php#L381-L419](file:///Users/macminim4/Projects/StockMate_Final/tests/Feature/PhaseC2Batch5ABackendTest.php#L381-L419); `created_at=2026-11-25 16:02:37` | `true` | `true` | `NOT APPROVED` |
| `550` | Orphan PHPUnit test artifact (`tenant_id IS NULL`, child `#826` -> `product_id=312` vs supplier `#1043` / WH `#3241` in `c2b5_tA_a5pku8tt`); 0 movements/payments/FIFO | [PhaseC2Batch5ABackendTest.php#L381-L419](file:///Users/macminim4/Projects/StockMate_Final/tests/Feature/PhaseC2Batch5ABackendTest.php#L381-L419); `created_at=2026-11-25 16:02:55` | `true` | `true` | `NOT APPROVED` |
| `598` | Orphan PHPUnit test artifact (`tenant_id IS NULL`, child `#873` -> `product_id=312` vs supplier `#1153` / WH `#3592` in `c2b5_tA_s02byyd8`); 0 movements/payments/FIFO | [PhaseC2Batch5ABackendTest.php#L381-L419](file:///Users/macminim4/Projects/StockMate_Final/tests/Feature/PhaseC2Batch5ABackendTest.php#L381-L419); `created_at=2026-11-26 12:59:20` | `true` | `true` | `NOT APPROVED` |

---

## 2. Child-Record (`PurchaseItem`) Isolation Audit & Required Changes (Not Implemented)

`PurchaseItem` ([PurchaseItem.php](file:///Users/macminim4/Projects/StockMate_Final/app/Models/PurchaseItem.php#L55-L60)) has no `tenant_id` column and does not use `Multitenantable`. Audit of every `PurchaseItem` query in `app/`:

| Category / Location | Impact from Quarantined `#614..#873` | Required Phase 3.3 Tenant-Safe Change (Do Not Implement Yet) |
|---|---|---|
| **Product Purchase Counts (Tenant Metadata):** [VariableProductService.php#L60](file:///Users/macminim4/Projects/StockMate_Final/app/Services/Product/VariableProductService.php#L60) (`PurchaseItem::where('product_id', $originalProduct->id)->count()`) | **AFFECTED:** Inflates `history_counts.purchases` for `#312` (`afa562da…`) from `1` (`PU-FMC-0001`) to `9` (`+8` phantom quarantined test rows). *(Same unscoped pattern applies to sibling line counts `59`, `61–68`.)* | Scope via parent purchase: `PurchaseItem::where('product_id', $originalProduct->id)->whereHas('purchase', fn ($q) => $q->whereNotNull('purchases.tenant_id')->where('purchases.tenant_id', $originalProduct->tenant_id))->count()`. |
| **Product / MainProduct Delete Guards (Tenant API):** [ProductAPIController.php#L669](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/ProductAPIController.php#L669), [MainProductAPIController.php#L253](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/MainProductAPIController.php#L253) -> `canDelete()` ([helpers.php#L145-L156](file:///Users/macminim4/Projects/StockMate_Final/app/helpers.php#L145-L156)) | **LATENT LEAK:** Runs `PurchaseItem::where('product_id', $id)->exists()` without checking `purchases.tenant_id`. (`#312` already has real purchase `#76`, so net outcome is unchanged for `#312`, but any other product linked only to a quarantined/cross-tenant `PurchaseItem` would be falsely blocked.) | Replace `PurchaseItem` in `canDelete()` with explicit `->whereHas('purchase', fn ($q) => $q->whereNotNull('purchases.tenant_id')->where('purchases.tenant_id', $product->tenant_id))` check. |
| **Unit Delete Guard (Tenant API):** [UnitRepository.php#L47](file:///Users/macminim4/Projects/StockMate_Final/app/Repositories/UnitRepository.php#L47) (`canDelete([PurchaseItem::class, ...], 'purchase_unit', $id)`) | **LATENT LEAK:** Matches `PurchaseItem::where('purchase_unit', $id)` without `whereHas('purchase', ...)` (`PurU_*` units in `c2b5_tA_*` remain blocked from deletion; `afa562da…` units unaffected). | Scope `PurchaseItem` existence check through `whereHas('purchase', fn ($q) => $q->whereNotNull('purchases.tenant_id')->where('purchases.tenant_id', $unit->tenant_id))`. |
| **Tenant-Scoped `PurchaseItem` Lookups:** [PurchaseAPIController.php#L236-L250](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/PurchaseAPIController.php#L236-L250), [PurchaseReturnRepository.php#L157](file:///Users/macminim4/Projects/StockMate_Final/app/Repositories/PurchaseReturnRepository.php#L157), [PurchaseRepository.php#L567](file:///Users/macminim4/Projects/StockMate_Final/app/Repositories/PurchaseRepository.php#L567) | **SAFE (Authenticated):** Parent `$remainingReceivedIds` / `$eligiblePurchaseIds` / `whereHas('purchase')` enforce `purchases.tenant_id = Auth::user()->tenant_id`. | Add `whereNotNull('purchases.tenant_id')` guard if ever invoked in unauthenticated CLI/queue paths. |
| **Supplier Reports (`getSupplierReport`, `getSupplierPurchasesReport`, `getSupplierInfo`)**: [ReportAPIController.php#L353-L453](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/ReportAPIController.php#L353-L453) | **NO IMPACT / NO LEAK:** `Purchase` + `Supplier` apply `Multitenantable` (`tenant_id = Auth::user()->tenant_id`). `#332..#598` (`tenant_id IS NULL`) never match. | Keep explicit `WHERE purchases.tenant_id = :tenant_id` (excluding `NULL`) in all new Phase 3.3 SQL supplier ledger queries. |
| **Financial Summaries & Exports (`P&L`, Dashboard, UniversalExport):** [ProfitCalculationService.php#L135-L165](file:///Users/macminim4/Projects/StockMate_Final/app/Services/ProfitCalculationService.php#L135-L165), [UniversalReportService.php#L291-L310](file:///Users/macminim4/Projects/StockMate_Final/app/Services/Reporting/UniversalReportService.php#L291-L310) | **NO IMPACT / NO LEAK:** All queries filter `Purchase` by authenticated tenant or explicit `where('tenant_id', $tenantId)`. | Retain explicit `whereNotNull('tenant_id')` on any aggregate/backfill script. |
| **Inventory Valuation (`ManageStock`, `InventoryCostLayer`, `StockMovement`):** | **NO IMPACT / NO LEAK:** `0` stock movements, `0` FIFO layers, and `0` `ManageStock` records exist for `#332..#598` or `c2b5_tA_*` WH + `#312`. | None required beyond test isolation (`DatabaseTransactions` on `PhaseC2Batch5ABackendTest`). |

---

## 3. Composite Foreign-Key Design Validation (Isolated Disposable Schema Proof)

Tested `purchase_payment_allocations(tenant_id, purchase_id) -> purchases(tenant_id, id)` (`ON DELETE RESTRICT ON UPDATE CASCADE`) on two isolated disposable schemas (**SQLite `3.54.1` `:memory:`** and temporary **MySQL `8.0.46` `__tmp_phase326_fk_verify`**, dropped cleanly in `finally`; application & `digital_inventory_pos_testing` databases untouched):

| Verification Check | SQLite `3.54.1` Result | MySQL `8.0.46` (`InnoDB`) Result |
|---|---|---|
| Multiple legacy `purchases.tenant_id IS NULL` rows allowed under `UNIQUE (tenant_id, id)` | **PASS** | **PASS** |
| Composite FK DDL creation (`tenant_id NOT NULL`, `purchase_id NULL` -> `purchases(tenant_id, id)`) | **PASS** | **PASS** |
| Valid same-tenant purchase allocation (`tA`, `#76`) | **PASS** | **PASS** |
| Valid `opening_payable` allocation (`tA`, `purchase_id IS NULL` via `MATCH SIMPLE`) | **PASS** | **PASS** |
| Cross-tenant PO allocation rejected (`tA` -> `tB` PO `#77`) | **PASS** (`SQLSTATE[23000]` `19`) | **PASS** (`SQLSTATE[23000]` `1452`) |
| **Quarantined `NULL`-tenant PO allocation rejected** (`c2b5_tA_2nd3c4lc` -> `#332`) | **PASS** (`SQLSTATE[23000]` `19`) | **PASS** (`SQLSTATE[23000]` `1452`) |
| `ON DELETE RESTRICT` blocks deleting allocated PO `#76` | **PASS** | **PASS** |
| Reverse-order rollback (`DROP` child -> `DROP` parent -> `DROP` unique indexes) preserves `NULL`-tenant rows | **PASS** (`2/2` rows preserved) | **PASS** (`2/2` rows preserved) |

### Validated Migration & Rollback Order
1. **Forward Order:** Keep `purchases.tenant_id`, `suppliers.tenant_id`, and `purchases_return.tenant_id` nullable -> add `UNIQUE KEY (tenant_id, id)` on `suppliers`, `purchases`, `purchases_return` -> create `purchase_payments` (`tenant_id NOT NULL`, FKs `(tenant_id, supplier_id)` & `purchase_return_id`) -> create `purchase_payment_allocations` (`tenant_id NOT NULL`, `purchase_id NULL`, FKs `(tenant_id, supplier_id)` & `(tenant_id, purchase_id)` `ON DELETE RESTRICT`).
2. **Rollback Order:** `DROP TABLE purchase_payment_allocations` -> `DROP TABLE purchase_payments` -> drop `UNIQUE (tenant_id, id)` indexes (plus optional snapshot header restore from `supplier_ledger_migration_backups`) -> zero legacy `purchases` or `purchases_return` rows altered or lost.

---

## 4. Finalized 53-Record Historical Sign-Off Manifest

| Group | Exact Record IDs (`53` Total) | Historical Evidence | Proposed Disposition | Required Operator Approval | Blocks Ledger Migration? | Safely Quarantinable? | Approval Status |
|---|---|---|---|:---:|:---:|:---:|---|
| **G1: `31` `NULL`-Status Non-Zero-Paid Purchases (`R9`)** | `#115` (`PU_111115`, `$4,000`), `#174–#183` (`10` rows `PO_111174..183`), `#184–#193` (`10` rows `PO_111184..193`), `#194–#203` (`10` rows `PO_111194..203`) | `status=1`, `paid_amount == received_amount == grand_total == SUM(items)`, valid same-tenant supplier/WH/PM; `#174,#184,#194` also have completed `PAID` returns | `mark_paid_and_backfill_amount` (sync `payment_status=1` + backfill `MIG_PO_{id}`) | Explicit per-row `approved=true` (`UI changes UNPAID -> PAID`) | **Yes** (until approved/resolved; missing entry aborts `--commit`) | Not recommended (real demo/tenant purchases w/ stock movements & returns) | `NOT APPROVED` |
| **G2: `12` `PARTIAL` Missing-`partial_amount` Purchases (`R4`)** | `#77, #80, #83, #86, #89, #92, #95, #98, #101, #104, #107, #110` (`#86, #98, #110` are `status=3 ORDERED`) | `payment_status=3`, `partial_amount=NULL`, `paid_amount == received_amount == 50% of grand_total`, valid supplier/WH/PM (`3` items + shipping) | `backfill_amount_and_sync_partial` (sync `partial_amount=paid_amount`; note `#86,#98,#110` as open-order deposits) | Explicit per-row `approved=true` (`PDF changes $0 -> 50%`) | **Yes** (until approved/resolved) | No (active FreshMart tenant POs) | `NOT APPROVED` |
| **G3: `2` `PurchaseReturn` `paid_amount IS NULL` Rows** | `#166` (`PR_111166`, `$15.00`, PM `#2606`), `#171` (`PR_111171`, `$19.80`, PM `#2604`) | `status=1 (COMPLETED)`, `payment_status=1 (PAID)`, `received_amount == grand_total`, linked to paid parents `#618` / `#631` (`#167 PR_111167` is `PENDING/UNPAID/0` -> `skip`) | `backfill_refund_amount` (`MIG_PR_REFUND_{id}` `entry_type='refund'`) | Explicit per-row `approved=true` | **Yes** (until approved/resolved) | No (completed cash refunds affecting `CashIn_net`) | `NOT APPROVED` |
| **G4: `8` `NULL`-Tenant Quarantined Test Purchases** | `#332, #361, #410, #446, #478, #514, #550, #598` | `PhaseC2Batch5ABackendTest` artifacts; `paid_amount=NULL`, `payment_status=NULL`, `0` movements, `0` FIFO layers, `0` returns; cross-tenant `product_id=312` (`afa562da…`) vs `c2b5_tA_*` supplier/WH | `quarantine_exclude` (keep `purchases.tenant_id IS NULL`; `0` ledger rows created) | Explicit manifest approval of `quarantine_exclude` (`approved=true`) | **Yes** until manifest approves `quarantine_exclude`; **DDL-Compatible Without Fake Ownership** | **Yes** (verified isolated by `tenant_id IS NULL` + composite FK) | `NOT APPROVED` |

---

## 5. Final Migration Preflight Contract & Hard-Stop Conditions

`php artisan supplier-ledger:backfill --dry-run` (all tenants, `withoutGlobalScopes()`) MUST run first, followed by `--commit --resolution-manifest=<approved.json>`. `--commit` runs inside a locked DB transaction (after storing pre-mutation JSON snapshots in `supplier_ledger_migration_backups`) and **MUST ABORT (`exit 1`, full transaction rollback)** if ANY of these `9` hard-stop conditions triggers:

1. **Unreviewed Historical Record:** Any record emitted by `--dry-run` (`R2`, `R3`, `R4-null-partial`, `R5`, `R7`, `R9`, `R10`, `OB_SUPP_*`, `PurchaseReturn` `paid_amount = NULL` / mismatch, or `purchases.tenant_id IS NULL`) is omitted from `--resolution-manifest`.
2. **Missing Approval Manifest Entry:** Any `purchases` / `purchase_returns` / `legacy_null_tenant` ID in the ambiguity set lacks an explicit manifest object containing `action` and `approved`.
3. **Missing Operator Approval:** Any manifest entry has `approved !== true`, empty `approved_by`, or empty/invalid ISO-8601 `approved_at`.
4. **Unresolved Ownership Conflict:** Any `purchases.tenant_id IS NULL` row carries `action = "require_manual_review"` or attempts `assign_tenant` without verified matching `purchase_items` product tenant parity.
5. **Cross-Tenant Relationship Detected:** Any backfillable purchase/return has mismatched non-null `tenant_id` across `purchase` <-> `supplier` <-> `warehouse` <-> `purchase_items.product` <-> `purchase_payments`.
6. **Duplicate Ledger Reference:** Any deterministic backfill reference (`MIG_PO_{id}`, `MIG_PR_REFUND_{id}`) conflicts with an existing row having different `(supplier_id, amount, entry_type)` (true identical re-run skips idempotently; payload conflict aborts).
7. **Invalid Payment / Allocation Relationship:** Any proposed allocation violates `amount <= 0`, `Alloc(PO) > grand_total + 0.01`, `Alloc(P) > P.amount + 0.01`, `Alloc(PR) + Refund(PR) > PR.grand_total + 0.01`, or targets a quarantined (`tenant_id IS NULL`) purchase.
8. **Negative Supplier Credit Pool:** Post-backfill `CreditAvail < -0.01` for any `(tenant_id, supplier_id)`.
9. **Unreconciled Statement Balance:** Post-backfill Invariants `1–5B` ([STOCKMATE_PHASE_3_2_2](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_PHASE_3_2_2_FINAL_SUPPLIER_LEDGER_SPECIFICATION.md#L160-L236) & [STOCKMATE_PHASE_3_2_3](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_PHASE_3_2_3_FINAL_IMPLEMENTATION_READINESS_REVIEW.md#L60-L76)) return `> 0` violations or `ABS(B_stmt - RHS) > 0.02`.

### Expected `--dry-run` / Preflight Contract Output (JSON + Non-Zero Exit on Blocker)
```json
{
  "preflight_status": "BLOCKED",
  "database": "target_db_name",
  "scanned": { "purchases": 115, "purchase_returns": 9 },
  "buckets": {
    "quarantined_null_tenant": [332, 361, 410, 446, 478, 514, 550, 598],
    "r9_null_status_paid": [115, 174, "...", 203],
    "r4_partial_null_partial_amount": [77, 80, 83, 86, 89, 92, 95, 98, 101, 104, 107, 110],
    "purchase_returns_null_paid_amount": [166, 171],
    "r2_r3_r5_r7_r10_other": []
  },
  "hard_stop_violations": [
    { "code": "MISSING_OPERATOR_APPROVAL", "count": 53 }
  ],
  "can_commit": false
}
```
On **any** hard-stop violation during `--commit`: throw before writing (or roll back the entire `DB::transaction()` immediately on post-check invariant failure), print the failing violation codes & offending IDs to STDERR, leave `supplier_ledger_migration_backups` / `purchases` / ledger tables untouched, and return `exit 1`.

---

## 6. Unresolved Risks

1. **Operator Sign-Off Pending (`53/53` Records `NOT APPROVED`):** Backfill cannot run until explicit operator approval covers the `8` quarantined records and `45` financial ambiguity records (`31 + 12 + 2`).
2. **Test Hygiene Gap Still Live in Codebase:** Until [PhaseC2Batch5ABackendTest.php#L381-L419](file:///Users/macminim4/Projects/StockMate_Final/tests/Feature/PhaseC2Batch5ABackendTest.php#L381-L419) is updated in Phase 3.3 (`$this->productA->id` instead of `Product::first()->id`, plus DB transaction isolation), any unrolled-back test execution could still insert new `NULL`-tenant `c2b5` rows.
3. **Unscoped Child Metadata Queries (`VariableProductService.php:60`, `canDelete()`):** Must be tightened in Phase 3.3 so quarantined `purchase_items` cannot inflate `history_counts.purchases` or trigger false delete locks.
4. **Target Environment Drift:** Production/staging databases may contain `R2`/`R3`/`R5` rows absent from local dev, requiring target `--dry-run` inspection before any release `--commit`.

---

*Stopped after completing this Phase 3.2.6 readiness review. Zero source, migration, application DB, test, Git, or Production modifications were performed.*
