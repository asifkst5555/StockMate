# StockMate Phase 3.2.3 — Final Supplier Ledger Implementation Readiness Review

- **Date:** 2026-12-19
- **Project:** `/Users/macminim4/Projects/StockMate_Final`
- **Branch:** `fix/profit-calculation-and-user-role`
- **Reviewed Baseline:** [STOCKMATE_PHASE_3_2_2_FINAL_SUPPLIER_LEDGER_SPECIFICATION.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_PHASE_3_2_2_FINAL_SUPPLIER_LEDGER_SPECIFICATION.md)
- **Mode:** **STRICT READ-ONLY** (Zero source edits, zero migrations, zero DB writes, zero Git state changes)

---

## Final Readiness Decision

**READY FOR PHASE 3.3 AFTER HISTORICAL SIGN-OFF**

Every architectural, constraint, concurrency, status-transition, and source-dependency question is resolved below. No additional schema redesign is needed; Phase 3.3 implementation can proceed deterministically once the historical sign-off manifest (`31` NULL-status purchases, `12` PARTIAL missing-`partial_amount` purchases, `2` NULL-`paid_amount` returns, plus the `8` legacy `purchases.tenant_id IS NULL` rows) is explicitly approved.

---

## 1. Resolution of Validation Questions 1–7

### Q1 — Opening Advance & Opening Payable Source Tracking and Auditability
- **Gap Identified:** `suppliers.opening_balance` + `opening_balance_type` alone lacks audit metadata and mutation protection if an admin lowers `opening_balance` after allocations have already consumed it.
- **Exact Resolution:**
  - Add `opening_balance` (`DECIMAL(15,2) DEFAULT 0.00`), `opening_balance_type` (`VARCHAR(16) DEFAULT 'payable'`), `opening_balance_date` (`DATE NULL`), `opening_balance_notes` (`TEXT NULL`), and `opening_balance_updated_by` (`BIGINT UNSIGNED NULL`) on `suppliers`.
  - Enforce inside `SupplierRepository` under `Supplier::whereKey($id)->lockForUpdate()`:
    - Block changing `opening_balance_type` (`422`) whenever any `status = 'posted'` `opening_advance` allocation OR `target_type = 'opening_payable'` allocation exists for that supplier.
    - Block lowering an `'advance'` `opening_balance` below `SUM(posted 'opening_advance' allocations)`.
    - Block lowering a `'payable'` `opening_balance` below `SUM(posted 'opening_payable' allocations)`.
  - Each application of `opening_advance` writes an immutable `purchase_payment_allocations` row (`allocation_type='opening_advance'`, `created_by`, timestamps, optional notes).

### Q2 — Cash Refund Reversal Lifecycle (`PurchaseReturn`, `CreditAvail`, Statement Balance)
- **Trace when Cash Refund `#R1` (`entry_type='refund'`, `purchase_return_id=PR_k`, `$150`) is reversed (`POST /api/purchase-payments/{#R1}/reverse`):**
  1. Lock `Supplier -> Purchases ASC -> PurchaseReturns ASC -> purchase_payments -> purchase_payment_allocations`.
  2. Mark `#R1.status = 'reversed'` and insert `#R2` (`entry_type='reversal'`, `reverses_payment_id=#R1.id`, `amount=150.00`).
  3. Recompute active posted cash refunds on `PR_k` (`= 0`) -> update `PR_k`: `received_amount = 0`, `paid_amount = 0`, `payment_status = PurchaseReturn::UNPAID (2)`. **`PR_k.status` stays `COMPLETED (1)`** because physical inventory was genuinely returned to the supplier; only the cash refund failed.
  4. **Pool & Balance Reconciliation:** `CashIn_net` drops `$150 -> $0`, so `CreditAvail` increases `+$150` and `B_stmt` decreases `-$150` (reflecting `$150` credit owed by supplier). No automatic re-allocation is guessed; operator may subsequently allocate that `$150` `return_credit` to any open PO.
  5. **Completed Return Deletion/Reversal Guard:** `PurchaseReturnAPIController::destroy()` / `updatePurchaseReturn()` (`COMPLETED -> PENDING`) MUST block (`422`) while any `status = 'posted'` cash `'refund'` OR cross-PO `return_credit` allocation references that return, or if removing the return's unallocated credit would drive `CreditAvail < -0.01`.

### Q3 — Database Uniqueness Constraints Allowing Legitimate Partial / Multiple Allocations
- **Critical Trap Avoided:** Never add `UNIQUE(payment_id, purchase_id)` or `UNIQUE(purchase_return_id, purchase_id)` on `purchase_payment_allocations`—partial allocations over time and allocate -> reverse -> re-allocate workflows legitimately create multiple rows for the same `(payment_id, purchase_id)` pair.
- **Exact Final Schema Constraints (MySQL 8.0.46 + SQLite Compatible):**
  - On `purchase_payments`:
    - `UNIQUE (tenant_id, reference)` *(allows multiple `NULL`s in MySQL & SQLite)*
    - `UNIQUE (reverses_payment_id)` *(blocks concurrent/duplicate payment reversals at DB level)*
    - Composite indexes: `(tenant_id, supplier_id, payment_date)`, `(tenant_id, supplier_id, entry_type, status)`, `(purchase_return_id, status)`
  - On `purchase_payment_allocations`:
    - `UNIQUE (reverses_allocation_id)` *(blocks concurrent/duplicate allocation reversals at DB level)*
    - Composite indexes: `(tenant_id, supplier_id, status)`, `(tenant_id, purchase_id, target_type, status)`, `(payment_id, status)`, `(purchase_return_id, status)`
  - **Use `VARCHAR(32)` + `CHECK` / validation instead of `ENUM`** so Doctrine DBAL & SQLite test suites run identically to MySQL 8 without enum alteration issues.
  - **Use `ON DELETE RESTRICT`** on `supplier_id`, `purchase_id`, and `purchase_return_id` FKs (replacing legacy `sales_payments` `ON DELETE CASCADE`) so DB foreign keys prohibit bypassing payment deletion guards.

### Q4 — Deterministic PO Status Transition Rules (`RECEIVED -> PENDING/ORDERED` & Deletion)
- **Transition `RECEIVED -> PENDING` or `RECEIVED -> ORDERED` in `PurchaseRepository::updatePurchase()`:**
  1. **Block (`422`)** if ANY `status = 'posted'` `return_credit` allocation OR linked `PurchaseReturn` exists for this PO (`purchase_id = PO.id`).
  2. **Block (`422`)** if the same update shrinks `grand_total` below `SUM(active posted allocations on PO)` (must reverse excess payment/advance allocations first).
  3. **Allow** when ONLY cash `payment` / `opening_advance` allocations exist (`<= grand_total`): stock & FIFO layers reverse via `StockMovementService` / `InventoryCostingService`, posted cash disbursement in `purchase_payments` remains intact, and active allocations persist as **`DepositHeldOnOpenOrders`** (just like QA `PU_111626`). Operators can manually reverse an unreceived deposit allocation back into `CreditAvail` if desired.
- **PO Deletion (`DELETE /api/purchases/{id}` in `PurchaseAPIController::destroy()`):**
  - **Block (`422`)** whenever ANY `status = 'posted'` allocation exists (`purchase_id = $id`, regardless of `status` `RECEIVED`/`PENDING`/`ORDERED`), requiring explicit allocation reversal first so cash payment history is never silently orphaned or cascaded.

### Q5 — Complete SQL Invariants & Open-Order Deposit Coverage
All 4 invariants from Phase 3.2.2 hold plus **Invariant 5 (Discriminant Integrity & Universal Balance Identity)**:
```sql
-- Invariant 5A: Referential tuple integrity on allocation discriminants
SELECT id FROM purchase_payment_allocations
WHERE (allocation_type = 'payment' AND payment_id IS NULL)
   OR (allocation_type = 'return_credit' AND purchase_return_id IS NULL)
   OR (target_type = 'purchase' AND purchase_id IS NULL)
   OR (target_type = 'opening_payable' AND purchase_id IS NOT NULL)
   OR amount <= 0;

-- Invariant 5B: Universal Supplier Statement Identity (ABS <= 0.02 per supplier):
-- B_stmt = OB_net + P_accrued - R_completed - CashOut_net + CashIn_net
-- MUST EQUAL: OB_pay_due + SUM(RECEIVED PO_Due_i) - CreditAvail - DepositHeldOnOpenOrders
```
Where `purchases.paid_amount` equals strictly `SUM(posted 'payment' + 'opening_advance' allocations)` (never including `'return_credit'`), and `CreditPool_total` includes `OB_adv + CashOut_net + R_completed - CashIn_net`.

### Q6 — MySQL 8, Tenant-Scoped FKs, Row Locks & Idempotency Implementability
- **Verified Environment (`digital_inventory_pos`):** MySQL `8.0.46` (`InnoDB`, `utf8mb4_unicode_ci`), default Cache driver `file` (`FileStore` implements `Illuminate\Contracts\Cache\LockProvider`, verified compatible with [SaleIdempotencyService.php](file:///Users/macminim4/Projects/StockMate_Final/app/Services/SaleIdempotencyService.php)).
- **Composite Tenant FK Prerequisite Discovered:** Currently `suppliers`, `purchases`, and `purchases_return` only have `PRIMARY KEY (id)` and single-column `KEY (tenant_id)`—**they do NOT have `(tenant_id, id)` unique indexes**. To enforce true composite tenant-scoped foreign keys `(tenant_id, supplier_id) -> suppliers(tenant_id, id)` and `(tenant_id, purchase_id) -> purchases(tenant_id, id)`:
  1. Add `UNIQUE KEY (tenant_id, id)` on `suppliers`, `purchases`, and `purchases_return` first.
  2. Resolve the **`8` existing legacy `purchases` rows with `tenant_id IS NULL`** (`id IN (332, 361, 410, 446, 478, 514, 550, 598)`, each `$100`, referencing valid suppliers `#518..#1153` and warehouses `#1544..#3592`) BEFORE enabling composite FKs on `purchase_payment_allocations`.
- **Deadlock Prevention Order:** `Supplier (lockForUpdate)` -> `Purchases ORDER BY id ASC` -> `PurchaseReturns ORDER BY id ASC` -> `purchase_payments ORDER BY id ASC` -> `purchase_payment_allocations`.

### Q7 — Missing Source-Level Dependencies Identified in Existing Codebase
Phase 3.3 MUST update these exact files alongside adding `PurchasePayment` services:
1. **`purchases` with `tenant_id IS NULL` (`8` rows):** Backfill/reconcile `tenant_id` from linked supplier/warehouse in preflight.
2. **[ImportReconciliationService.php](file:///Users/macminim4/Projects/StockMate_Final/app/Services/Importing/ImportReconciliationService.php#L175-L195):** Job rollback currently resets `purchases.paid_amount = 0` directly without reversing child ledger rows; must also support reversing `PurchasePayment` / `PurchasePaymentAllocation` entities created by imports.
3. **[HistoricalPurchasesAndReturnsImportHandler.php](file:///Users/macminim4/Projects/StockMate_Final/app/Services/Importing/Handlers/HistoricalPurchasesAndReturnsImportHandler.php#L100-L120,L309-L343):** Must route imported PO initial payments & subsequent `processSupplierPaymentOnPurchase()` payments through the new `PurchasePaymentService` so imported payments have real `purchase_payments` + `purchase_payment_allocations` rows and `ImportReconciliationService::paid_amount_sum` continues reconciling identically.
4. **[OpeningBalanceImportHandler.php](file:///Users/macminim4/Projects/StockMate_Final/app/Services/Importing/Handlers/OpeningBalanceImportHandler.php#L207-L260):** Route new supplier opening payable imports to `suppliers.opening_balance` (or tag `OB_SUPP_*` cleanly so they aren't conflated with `P_accrued`).
5. **[DocumentDataService.php](file:///Users/macminim4/Projects/StockMate_Final/app/Services/Documents/DocumentDataService.php#L260-L295) & [purchase-pdf.blade.php](file:///Users/macminim4/Projects/StockMate_Final/resources/views/pdf/purchase-pdf.blade.php#L249-L262) & [ar/purchase-pdf.blade.php](file:///Users/macminim4/Projects/StockMate_Final/resources/views/pdf/ar/purchase-pdf.blade.php#L243-L253):** Update `purchase-pdf` / `ar/purchase-pdf` to use unified `paid_amount` (`coalesce(paid_amount, partial_amount)`) and extend `DocumentDataService::fromPurchase()` with `'payment' => ['paid', 'return_credit', 'due']`.
6. **[Purchases.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/purchase/Purchases.js#L413,L452-L455):** Replace broken sales-only `<ShowPayment />` wiring with real Purchase Payments / Allocation modal.
7. **[SupplierAPIController.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/SupplierAPIController.php#L95-L110):** Extend `destroy()` guard to block supplier deletion if `opening_balance > 0` or posted `purchase_payments` / `purchase_payment_allocations` exist.
8. **[ReportAPIController.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/ReportAPIController.php#L353-L450) & [UniversalReportService.php](file:///Users/macminim4/Projects/StockMate_Final/app/Services/Reporting/UniversalReportService.php#L302-L310):** Expose `opening_balance`, `total_paid_amount`, `total_return_credit_amount`, `total_refunded_amount`, `advance_credit`, and `due_amount`/`statement_balance` without removing existing JSON keys. *(Note: Keep `ProfitCalculationService::getProfitLossSummary()` accrual P&L metrics untouched.)*

---

## 2. Historical Sign-Off Requirements (Preserved Unchanged)

Zero silent auto-guessing. The `--commit` backfill CLI must require an explicit operator-approved `--resolution-manifest=<file.json>` covering:
1. **`31` `NULL`-status / non-zero-paid purchases (`R9`):** `#115` (`$4,000`), `#174–#183` (`10` rows), `#184–#193` (`10` rows), `#194–#203` (`10` rows) — all `paid_amount == received_amount == grand_total`.
2. **`12` `PARTIAL` / missing-`partial_amount` purchases (`R4`):** `#77, #80, #83, #86, #89, #92, #95, #98, #101, #104, #107, #110` (`FreshMart` demo orders `#2, #5, #8, #11` across 3 tenants; `paid_amount == received_amount == 50%`, `#86/#98/#110` `status=3 ORDERED`).
3. **`2` `PurchaseReturn` rows w/ `paid_amount IS NULL`:** `#166` (`PR_111166`, `$15.00`) and `#171` (`PR_111171`, `$19.80`), both `status=1, payment_status=1, received_amount == grand_total`.
4. **`8` legacy `purchases` rows w/ `tenant_id IS NULL`:** `#332, #361, #410, #446, #478, #514, #550, #598` (`grand_total=100, paid_amount=null, payment_status=null`).

---

## 3. Required Phase 3.3 Implementation Sequence

1. **Step 1 — Schema Prerequisites & Audit Snapshot Migration:** Add `UNIQUE(tenant_id, id)` on `suppliers`/`purchases`/`purchases_return`; add `opening_balance*` columns on `suppliers`; create `purchase_payments`, `purchase_payment_allocations`, and `supplier_ledger_migration_backups` (`CHECK`, `UNIQUE(reverses_*)`, `RESTRICT` FKs).
2. **Step 2 — Historical Audit & Signed Backfill Command (`--dry-run` -> `--commit --resolution-manifest`):** Resolve the `8` null-tenant purchases + back up original header values + idempotently backfill `31 + 12 + 2` approved historical records + assert Invariants `1–5` return `0` violations.
3. **Step 3 — Core Ledger Domain Service (`PurchasePaymentService`):** Implement atomic locked payment creation, multi-PO batch allocation, advance application, partial allocation reversal, full payment reversal (w/ negative-pool guard), refund & refund reversal, return-credit auto-allocation, and `Idempotency-Key` guard reuse.
4. **Step 4 — Existing Purchase / Return / Supplier / Importer Integration:** Integrate `PurchaseRepository`, `PurchaseAPIController::destroy()`, `PurchaseReturnRepository`, `PurchaseReturnAPIController::destroy()`, `SupplierRepository`/`SupplierAPIController`, `HistoricalPurchasesAndReturnsImportHandler`, and `ImportReconciliationService`.
5. **Step 5 — Reports, PDFs & Frontend UI:** Update `ReportAPIController`, `DocumentDataService`, `purchase-pdf.blade.php`, `UniversalReportService`, replace `Purchases.js` empty `<ShowPayment />` with functional Purchase Payments/Allocations & Supplier Ledger UI (including `SupplierReportDetails` statement cards).
6. **Step 6 — Verification Suite:** Run full PHPUnit feature/concurrency/security tests, SQL invariant checks, existing Phase 1–3.1 regression suites, Jest tests, Mix build, and Playwright viewport QA.

---

## 4. Required Tests, SQL Checks, Risks & Rollback

- **Required Test Coverage:** Overpayment `422`; partial & multi-PO batch payout (`allocations[]` + remainder advance); partial allocation reversal preserving cash row; full payment reversal blocked when `CreditAvail` consumed downstream; return on unpaid/partial/paid PO (cash refund vs retained credit vs credit applied to next PO vs cash refund reversal); `RECEIVED -> PENDING` w/ deposit vs blocked w/ `return_credit`; `DELETE purchase` blocked when allocations exist; opening-balance type/amount guard; `Idempotency-Key` replay (`200`) & conflict (`409`); cross-tenant `404` and Cashier `403`.
- **SQL Verification:** Run all 5 SQL invariants (`Section 5` of Phase 3.2.2 + `Invariant 5A/5B` above) asserting `0` violating rows across all tenants.
- **Risks & Non-Destructive Rollback:** Main risks are missed header-sync bypasses (mitigated by routing all purchase/return/importer writes through `PurchasePaymentService`) and historical `NULL`-status display shift (mitigated by explicit sign-off manifest + `supplier_ledger_migration_backups` table). Because migrations are strictly additive and original PO/Return rows retain all legacy columns synced, rolling back Phase 3.3 requires only restoring backed-up header snapshots if desired and dropping `purchase_payment_allocations`, `purchase_payments`, and the additive `suppliers` columns with zero loss of purchases or inventory history.

*Stopped after completing this readiness review. Zero files edited, zero migrations/DB writes run.*
