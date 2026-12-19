# StockMate — Phase 3.2 Supplier Payment Ledger Architecture Review

- **Date:** 2026-12-19
- **Project:** `/Users/macminim4/Projects/StockMate_Final`
- **Branch:** `fix/profit-calculation-and-user-role`
- **HEAD:** `429c46942e28f8ad5ec50cbb36c5b99411d0592f`
- **Mode:** **READ-ONLY Architecture Investigation** (Zero source edits, zero migrations, zero DB mutations, zero commits/pushes/deployments)

---

## 1. Current Architecture (Observed Fact-Base)

### 1.1 Database Schema (`SHOW COLUMNS` Verified)
- **`suppliers`**: `id`, `tenant_id`, `name`, `email`, `phone`, `country`, `city`, `address`, `is_default`, timestamps. **No `opening_balance` column exists.**
- **`purchases`**: `id`, `tenant_id`, `date`, `supplier_id`, `warehouse_id`, `tax_rate`, `tax_amount`, `discount`, `shipping`, `grand_total`, `received_amount`, `paid_amount`, `partial_amount`, `payment_type`, `payment_status` (`1=PAID, 2=UNPAID, 3=PARTIAL`), `status` (`1=RECEIVED, 2=PENDING, 3=ORDERED`), `notes`, `reference_code`, `is_return`, timestamps.
- **`purchases_return`**: `id`, `tenant_id`, `date`, `supplier_id`, `warehouse_id`, `tax_rate`, `tax_amount`, `discount`, `shipping`, `grand_total`, `received_amount`, `paid_amount`, `payment_type`, `status` (`1=COMPLETED, 2=PENDING`), `payment_status` (`1=PAID, 2=UNPAID`), `notes`, `reference_code`, `purchase_id`, timestamps.
- **`sales_payments` (Customer Reference Pattern)**: `id`, `sale_id`, `reference`, `payment_date`, `payment_type`, `amount`, `received_amount`, timestamps. Handled by [SalesPayment.php](file:///Users/macminim4/Projects/StockMate_Final/app/Models/SalesPayment.php), [SalesPaymentAPIController.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/SalesPaymentAPIController.php), and [SalesPaymentRepository.php](file:///Users/macminim4/Projects/StockMate_Final/app/Repositories/SalesPaymentRepository.php). **No equivalent `purchase_payments` table exists.**

### 1.2 Purchase Payment Storage & Frontend Behavior
- **Creation & Edits ([PurchaseRepository.php](file:///Users/macminim4/Projects/StockMate_Final/app/Repositories/PurchaseRepository.php), [PurchaseForm.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/purchase/PurchaseForm.js)):**
  - `PurchaseForm.js` (lines 234–247) submits `received_amount: ''`, `paid_amount: ''`, and `partial_amount`.
  - [Purchases.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/purchase/Purchases.js#L88-L102) and [PurchaseDetails.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/purchase/PurchaseDetails.js#L517) infer paid amounts by status rather than always trusting `paid_amount`:
    - `payment_status == 1 (PAID)` -> treats `grand_total` as paid (`due = 0`) even when `paid_amount` is `null` or `0`.
    - `payment_status == 2 (UNPAID)` -> treats `paid = 0`, `due = grand_total`.
    - `payment_status == 3 (PARTIAL)` -> reads `partial_amount ?? paid_amount ?? 0`.
  - Live QA rows confirm inconsistent historical populations across those 3 columns (e.g., `PU_111617`: `paid_amount=2719.5, partial_amount=0`; `PU_111636`: `paid_amount=90.8, partial_amount=null`; `PU_111637`: `paid_amount=260, partial_amount=260`; `PU_111626`: `status=3 (ORDERED), partial_amount=28.25, paid_amount=28.25`).
  - **Broken UI Modal ([Purchases.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/purchase/Purchases.js#L413,L452-L455)):** `Purchases.js` passes `onShowPaymentClick` to the row action dropdown and renders `<ShowPayment />` without payment props, while [ShowPayment.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/shared/showPayment/ShowPayment.js) is hardcoded to `deleteSalePayment` and `EditPaymentModal` (Sales).
- **Supplier Opening Balance & Multi-Payment Importers:**
  - [OpeningBalanceImportHandler.php](file:///Users/macminim4/Projects/StockMate_Final/app/Services/Importing/Handlers/OpeningBalanceImportHandler.php#L207-L260) currently represents supplier opening payables by inserting synthetic `Purchase` rows (`reference_code = OB_SUPP_*`, `grand_total = opening_payable`, `paid_amount = 0`, `status = RECEIVED`, zero items/stock).
  - [HistoricalPurchasesAndReturnsImportHandler.php](file:///Users/macminim4/Projects/StockMate_Final/app/Services/Importing/Handlers/HistoricalPurchasesAndReturnsImportHandler.php#L309-L343) handles multi-payment imports by incrementing `purchases.paid_amount += amount` without creating child payment records.
- **Reports & Analytics:**
  - [ReportAPIController.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/ReportAPIController.php#L353-L450) (`getSupplierReport()`, `getSupplierInfo()`) returns only purchase/return counts and `grand_total` sums; [SuppliersReport.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/report/supplier-report/SuppliersReport.js) and [SupplierReportDetails.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/report/supplier-report/SupplierReportDetails.js) display zero paid/due/balance metrics.
  - [ProfitCalculationService.php](file:///Users/macminim4/Projects/StockMate_Final/app/Services/ProfitCalculationService.php#L34-L35,L157-L164) calculates P&L **Net Purchases** = `SUM(purchases.grand_total) - SUM(purchases_return.grand_total)` and **Payments Received** = `SUM(sales_payments.amount) + SUM(purchases_return.grand_total)`.

---

## 2. Identified Limitations

1. **Destructive Single-Row Overwrite:** Paying a purchase in installments or changing payment methods overwrites the single `payment_type` and `paid_amount` columns on `purchases`, erasing installment dates, amounts, references, and audit history.
2. **Column Semantic Drift:** `paid_amount`, `partial_amount`, and `received_amount` carry redundant and sometimes conflicting values (`0` vs `null` vs equal amounts), requiring status-dependent UI branching (`Purchases.js`, `purchase-pdf.blade.php`).
3. **Broken Purchase Payment Modal:** `ShowPayment` in `Purchases.js` opens an unpopulated Sales payment modal.
4. **No Supplier Payable Statement or Balance Metrics:** Supplier reports cannot answer how much is owed to a supplier (`Total Purchased - Paid - Returns`), whereas Customer Reports (`getCustomerReport`, `getCustomerInfo`) already calculate `total_paid_amount` and `total_due_amount`.
5. **Purchase Return / Overpayment / Advance Blind Spots:**
   - Returning goods on an **already-paid** purchase (`PU_111618` paid `$695.60`, `PR_111166` returned `$15.00` marked `received_amount=15, paid_amount=null`) cannot distinguish between *credit note reducing unpaid PO balance* vs *cash refund received back from supplier* vs *supplier advance credit* retained for future POs.
   - Advance deposits paid on `PENDING`/`ORDERED` POs (`PU_111626`: `status=3, paid=28.25`) cannot be tracked separately from post-receipt settlements.
6. **`OB_SUPP_*` Pollutes Operating Purchase Volume:** Modeling opening balance as a fake `Purchase` row causes historical opening AP to inflate `ProfitCalculationService` period purchase volume if dated inside a reporting range.
7. **Legacy `SalesPayment` Pitfalls to Avoid Copying Blindly:** Direct inspection of [SalesPaymentRepository.php](file:///Users/macminim4/Projects/StockMate_Final/app/Repositories/SalesPaymentRepository.php#L57-L97) and [SalesPaymentAPIController.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Controllers/API/SalesPaymentAPIController.php#L71-L100) shows three legacy gaps we must NOT replicate in Purchases: (a) no `lockForUpdate()` when summing payments, (b) no overpayment cap inside `storeSalePayment()`, and (c) hard `delete()` on payments instead of non-destructive reversals.

---

## 3. Architecture Options Comparison & Recommendation

| Criteria | **Option A: Header-Only + Computed Supplier Balance** | **Option B (Recommended): `purchase_payments` Child Ledger w/ Non-Destructive Reversals + `suppliers.opening_balance`** | **Option C: Full Double-Entry Sub-Ledger (`supplier_ledger_entries` + `purchase_payments` + M2M `payment_allocations`)** |
|---|---|---|---|
| **New Tables / Columns** | 0 tables; add `opening_balance` only | **1 table (`purchase_payments`) + 2 columns on `suppliers`** | 3–4 tables (`supplier_ledger_entries`, `purchase_payments`, `payment_allocations`, `supplier_advances`) |
| **Multi-Installment History** | Fails (overwrites single row) | **Supported cleanly** (1 row per payment/refund/reversal) | Supported |
| **Multi-PO Lump Payment** | Fails | **Supported via batched API** (N rows sharing `batch_reference` in 1 transaction) | Native M2M join table |
| **Advance Credit & Cash Refunds** | Fails | **Supported** (`entry_type`, nullable `purchase_id` & `purchase_return_id`) | Native |
| **Non-Destructive Audit Trail** | Fails | **Supported** (`status = 'reversed'` + counter `reversal` row via `reverses_payment_id`) | Native |
| **UI & Report Compatibility** | Low risk | **High compatibility** (PO header `paid_amount` / `payment_status` synced in transaction) | High complexity; large migration & sync surface |
| **Implementation Risk** | Low | **Low–Moderate (smallest complete ledger)** | High (over-engineered for current POS/ERP scope) |

### Why **Option B** Is Preferred
Option B is the **smallest architecture that guarantees full financial integrity**:
- Matches StockMate's existing `sales_payments` mental model while eliminating its concurrency, hard-delete, and overpayment flaws.
- Adds **only one new table** (`purchase_payments`) instead of 3–4 normalized GL tables, keeping queries fast and straightforward.
- Keeps `purchases.paid_amount` and `purchases.payment_status` synchronized as transactional cached aggregates so existing `Purchases.js`, `PurchaseResource`, `UniversalReportService`, PDFs, and `HistoricalPurchasesAndReturnsImportHandler` keep working cleanly.
- Eliminates a separate M2M `payment_allocations` table by storing **one `purchase_payments` row per allocated purchase inside a single atomic DB transaction** (grouped by `batch_reference`), with nullable `purchase_id` only for unallocated `advance` or `opening` credit settlements.

---

## 4. Recommended Target Schema (For Future Implementation Upon Approval)

### 4.1 `suppliers` Additive Columns
- `opening_balance` `DECIMAL(15, 2) NOT NULL DEFAULT 0.00` — Signed or typed convention: positive (`> 0`) represents **Opening Payable owed to supplier**; negative (`< 0`) represents **Opening Advance Credit held by supplier** (or store non-negative `opening_balance` + `opening_balance_type ENUM('payable','advance') DEFAULT 'payable'` — **`opening_balance` + `opening_balance_type`** is explicit and prevents sign mistakes in forms/exports).

### 4.2 New Table: `purchase_payments`
| Column | Type | Notes |
|---|---|---|
| `id` | `BIGINT UNSIGNED PK` | Auto-increment |
| `tenant_id` | `VARCHAR(255) NOT NULL` | Indexed; enforces strict `BelongsToTenant` isolation |
| `supplier_id` | `BIGINT UNSIGNED NOT NULL` | Indexed FK -> `suppliers.id` (`RESTRICT` on delete) |
| `purchase_id` | `BIGINT UNSIGNED NULL` | Indexed FK -> `purchases.id` (`RESTRICT` if active payments exist; NULL only for unallocated supplier `advance` / `opening_balance` settlement) |
| `purchase_return_id` | `BIGINT UNSIGNED NULL` | Indexed FK -> `purchases_return.id` (for `refund` received or return-credit offset) |
| `entry_type` | `VARCHAR(32) NOT NULL` | `'payment'` (cash/bank out to supplier), `'advance'` (unallocated prepayment), `'refund'` (cash/bank received back from supplier), `'reversal'` (immutable offset of prior row) |
| `reverses_payment_id` | `BIGINT UNSIGNED NULL` | Self-FK -> `purchase_payments.id` when `entry_type = 'reversal'` |
| `status` | `VARCHAR(24) NOT NULL DEFAULT 'posted'` | `'posted'` or `'reversed'` (set on original row when countered by a reversal) |
| `batch_reference` | `VARCHAR(64) NULL` | Links multiple PO rows paid in a single lump-sum supplier payout (`SPAY_...`) |
| `reference` | `VARCHAR(255) NULL` | Unique per tenant/row (`PPAY_111{id}`) or external cheque/bank ref |
| `payment_date` | `DATE NOT NULL` | Indexed for ledger/statement date filtering |
| `payment_type` | `BIGINT UNSIGNED NULL` | Tenant `payment_methods.id` |
| `amount` | `DECIMAL(15, 2) NOT NULL` | Positive for `'payment'`/`'advance'`/`'refund'`; negative or sign-normalized via `entry_type` (recommend **signed `cash_impact` or unsigned `amount` > 0 with strict direction rules** — unsigned `amount > 0` + explicit `entry_type` + `reversed` relation avoids accidental double-negatives!) |
| `notes` | `TEXT NULL` | Optional memo / reversal reason |
| `created_by` | `BIGINT UNSIGNED NULL` | Audit user ID |
| `created_at` / `updated_at` | `TIMESTAMP NULL` | Standard Laravel timestamps |

**Composite Indexes:** `(tenant_id, supplier_id, payment_date)`, `(purchase_id, entry_type, status)`, `(batch_reference)`.

---

## 5. Transaction Lifecycle Rules

1. **Purchase Created (`PENDING` or `ORDERED` with Deposit vs `RECEIVED`):**
   - Creating a purchase with `paid_amount > 0` / `partial_amount > 0` writes the Purchase row AND 1 `purchase_payments` row (`entry_type = 'payment'`, `amount <= grand_total`), setting `purchases.paid_amount = amount` and `payment_status` (`PAID` / `PARTIAL` / `UNPAID`).
   - Creating `UNPAID` inserts **0** `purchase_payments` rows.
2. **Subsequent / Installment Purchase Payment (`POST /api/purchase-payments`):**
   - Locks `Supplier` -> target `Purchase` row(s) (`ORDER BY id ASC`) -> existing `purchase_payments`.
   - Computes PO remaining payable = `max(0, purchase.grand_total - effective_paid - linked_unrefunded_returns)`. Rejects `amount <= 0` or `amount > remaining_payable` (`422`).
   - Allows paying a single PO, or batch-paying multiple POs (`allocations[]` summing `<= total_submitted`, any deliberate excess explicitly routed to `'advance'` ONLY if caller marks `allow_advance = true`; never silent overpayment).
3. **Non-Destructive Payment Deletion / Reversal (`POST /api/purchase-payments/{id}/reverse` or `DELETE` endpoint alias):**
   - **Never hard-deletes posted accounting rows.**
   - Inside `DB::transaction()` with lock on `Supplier` and parent `Purchase`: validates original row `status === 'posted'`, inserts a new `entry_type = 'reversal'` row (`reverses_payment_id = original.id`, `amount = original.amount`, `payment_date = today`), marks original `status = 'reversed'`, and recomputes parent `Purchase.paid_amount` & `payment_status`. Repeated reversal requests return `422` (`Already reversed`) or `200` idempotent replay if `Idempotency-Key` matches.
4. **Purchase Editing (`PUT /api/purchases/{id}`):**
   - Adding/editing line items updates `grand_total`, then recomputes `payment_status` strictly from active `SUM(purchase_payments)` (`>= grand_total` blocked if `grand_total` shrinks below active posted payments -> user must reverse excess payment first).
5. **Purchase Deletion (`DELETE /api/purchases/{id}`):**
   - Blocked (`422`) if posted non-reversed `purchase_payments` (or linked `PurchaseReturn`) exist; reverses safely once payments are reversed.
6. **Purchase Returns, Credits & Supplier Refunds:**
   - **Case A (Linked Purchase is Unpaid/Partial, `return_amount <= PO_due`):** Return reduces supplier payable (`Outstanding Payable` drops by `grand_total`); when `PurchaseReturn` `payment_status = PAID` (`supplier immediately refunded cash`), record a `purchase_payments` `entry_type = 'refund'` (`purchase_return_id = pr.id`).
   - **Case B (Linked Purchase Already Paid `PO_due == 0`):** If `PurchaseReturn.payment_status = PAID` (cash received back), record `entry_type = 'refund'` (cash neutralizes net spend; `PO_due` stays `0`). If `PurchaseReturn.payment_status = UNPAID` (supplier holds credit instead of cash refund), Net Supplier Statement drops cleanly by `PurchaseReturn.grand_total`, creating a **Supplier Advance Credit** equal to `Returns_Unrefunded_Credit` (usable to settle other POs or offset balance!).

---

## 6. Financial Formulas & Worked Accounting Examples

### 6.1 Authoritative Formulas (Per Supplier, Within Active Tenant)
- **Opening Payable ($OB_{pay}$)** = `opening_balance` if `opening_balance_type == 'payable'` (`0` if `'advance'`) + any legacy `OB_SUPP_*` unpaid purchase balance (until migrated).
- **Opening Advance ($OB_{adv}$)** = `opening_balance` if `opening_balance_type == 'advance'`, else `0`.
- **Total Purchase Payable ($P_{total}$)** = $\sum \text{purchases.grand\_total}$ *(for `status IN (RECEIVED, ...)` or active invoiced purchases — excluding synthetic `OB_SUPP_*` once migrated to `suppliers.opening_balance`)*.
- **Total Supplier Payments ($Pay_{net}$)** = $\sum (\text{payment} + \text{advance}) - \sum \text{reversal of payment/advance}$ *(i.e. all non-reversed `entry_type IN ('payment','advance')`)*.
- **Purchase Return Credits ($R_{total}$)** = $\sum \text{purchases\_return.grand\_total}$ *(where `status = COMPLETED`)*.
- **Supplier Cash Refunds ($Ref_{net}$)** = $\sum \text{non-reversed refund rows}$ *(cash/bank received back from supplier because of returns)*.
- **Supplier Statement Net Balance ($B_{stmt}$):**
  $$B_{stmt} = (OB_{pay} - OB_{adv}) + P_{total} - R_{total} - Pay_{net} + Ref_{net}$$
  - If $B_{stmt} > 0$: **Outstanding Payable Due to Supplier** $= B_{stmt}$, **Supplier Advance Credit** $= 0$.
  - If $B_{stmt} < 0$: **Outstanding Payable** $= 0$, **Supplier Advance Credit Available** $= |B_{stmt}|$.

*(Notice the beauty of the sign: a **Purchase Return** reduces payable `-R_total`, while receiving a **Cash Refund** from the supplier `+Ref_net` consumes that return credit so you don't double-reduce the supplier's balance!)*

### 6.2 Worked Debit/Credit Example (Supplier "Apex Dist")

*(Perspective: Supplier Payable Ledger — **Credit (+)** increases payable owed TO supplier; **Debit (-)** decreases payable owed TO supplier.)*

| # | Event | Debit (-) | Credit (+) | Running Payable / (Advance) Balance | Component Impact |
|---|---|---:|---:|---:|---|
| 1 | Opening Balance Payable | — | `$200.00` | `$200.00` | $OB_{pay} = 200$ |
| 2 | Purchase `PU_101` (Received) | — | `$500.00` | `$700.00` | $P_{total} = 500$ |
| 3 | Installment Payment #1 (Bank Transfer -> `PU_101`) | `$300.00` | — | `$400.00` | $Pay_{net} = 300$ (`PU_101` due = `$200`) |
| 4 | Purchase Return `PR_101` (`UNPAID` credit note on `PU_101`) | `$100.00` | — | `$300.00` | $R_{total} = 100$ (`PU_101` due = `$100`) |
| 5 | Purchase `PU_102` (Received) | — | `$400.00` | `$700.00` | $P_{total} = 900$ (`PU_102` due = `$400`) |
| 6 | Batched Cash Payment `$600` (`$100` to `PU_101` + `$400` to `PU_102` + `$100` unallocated Advance) | `$600.00` | — | `$100.00` | $Pay_{net} = 900$ (`PU_101` PAID, `PU_102` PAID, `$100` Advance) |
| 7 | Purchase Return `PR_102` (`$150` on paid `PU_102`, Supplier refunds `$150` cash) | `$150.00` *(return)* | `$150.00` *(cash refund)* | `$100.00` | $R_{total} = 250, Ref_{net} = 150$ (`$100` left on Opening Balance) |
| 8 | Reversal of `$100` unallocated Advance from #6 (bank bounce) | — | `$100.00` *(reversal)* | `$200.00` | $Pay_{net} = 800$ |
| 9 | Full Settlement of Opening Balance `$200` | `$200.00` | — | **`$0.00`** | $Pay_{net} = 1000$ |

**Reconciliation Check at Step 9:**
$$(200 - 0) + 900 - 250 - 1000 + 150 = \mathbf{\$0.00}$$
- Even mid-stream at **Step 6** (before Opening Balance paid, `$100` Advance unallocated): $200 + 900 - 100 - 900 + 0 = \$100.00$ net statement balance ($200$ Opening Balance due offset by $100$ unallocated advance).

---

## 7. Zero-Loss Migration Strategy

1. **Additive Migration Only:** Create `purchase_payments` table + `suppliers.opening_balance` + `suppliers.opening_balance_type` without dropping or altering existing `purchases` / `purchases_return` columns.
2. **Idempotent Backfill Command (`purchases:backfill-payments --dry-run`):**
   - For each `Purchase` without existing `purchase_payments` rows:
     - Determine authoritative historical paid amount using exact legacy precedence matching `Purchases.js` & DB audit:
       - If `payment_status == 1 (PAID)`: `coalesce(nullif(paid_amount, 0), grand_total)` (clamped to `<= grand_total`).
       - If `payment_status == 3 (PARTIAL)`: `coalesce(nullif(partial_amount, 0), paid_amount, 0)`.
       - If `payment_status == 2 (UNPAID)`: `0`.
     - If legacy paid amount `> 0`: insert **1** `purchase_payments` row (`entry_type='payment'`, `payment_date = purchase.date`, `payment_type = purchase.payment_type`, `amount = legacy_paid`, `reference = 'MIG_PO_' . purchase.id`) and normalize `purchases.paid_amount = legacy_paid` where `paid_amount` was `NULL`/`0`.
   - For each completed `PurchaseReturn` with `payment_status == 1 (PAID)` (cash refunded back, e.g., `PR_111166`, `PR_111172`): insert **1** `purchase_payments` row (`entry_type='refund'`, `purchase_return_id = pr.id`, `amount = coalesce(nullif(received_amount, 0), paid_amount, grand_total)`).
   - Optionally migrate `OB_SUPP_*` synthetic rows (`notes LIKE 'Opening Balance Payable%'` and 0 `purchase_items`) into `suppliers.opening_balance` (`+0.00` net change to statement balance) ONLY with dry-run signoff so `ProfitCalculationService` purchase metrics aren't double-counted.
3. **Post-Backfill Invariant Assertion:** Verify `ABS(purchases.paid_amount - SUM(posted purchase_payments for PO)) < 0.01` across 100% of rows before finishing migration.

---

## 8. API & UI Compatibility Plan

| Surface | Compatibility Handling |
|---|---|
| **`GET /api/purchases`, `show`, `PurchaseResource`** | Keep returning `grand_total`, `paid_amount`, `partial_amount`, `payment_status`, `payment_type`; append `due_amount` and optional `payments` array (`purchasePayments` relation) without removing any field. |
| **`POST/PUT /api/purchases`** | Continue supporting inline initial/edit payment fields on `CreatePurchase` / `EditPurchase`, writing/reconciling into `purchase_payments` transparently inside `DB::transaction()`. |
| **New Ledger Endpoints** | `GET /api/purchases/{purchase}/payments`, `POST /api/purchase-payments`, `POST /api/purchase-payments/{id}/reverse` (and `GET /api/supplier-ledger/{supplier}` + `opening_balance` support on `SupplierAPIController`). |
| **`Purchases.js` `ShowPayment`** | Wire `Purchases.js` to dedicated `PurchaseShowPayment` / `AddPurchasePaymentModal` backed by `/api/purchase-payments` (replacing the currently broken sales-only `ShowPayment` wiring). |
| **Supplier Reports & Exports** | Extend `getSupplierReport()` and `getSupplierInfo()` to **add** `opening_balance`, `total_paid_amount`, `total_refunded_amount`, `total_due_amount` / `statement_balance` while preserving existing `purchases_count`, `purchases_total_amount`, `purchases_returns_count`, `purchases_returns_total_amount`, `total_grand_amount`. Keep `ProfitCalculationService` purchase P&L intact (`grand_total - returns`). |
| **External CSV/Excel Importers** | Update `HistoricalPurchasesAndReturnsImportHandler::processSupplierPaymentOnPurchase()` to append a `purchase_payments` row + resync `purchases.paid_amount`, so `ImportReconciliationService` (`paid_amount_sum`) keeps passing cleanly. |

---

## 9. Security, Concurrency & Tenant Isolation

- **Tenant Scoping:** Apply `BelongsToTenant` and `Multitenantable` on `PurchasePayment`; validate foreign keys with `\App\Rules\TenantExists` (`supplier_id`, `purchase_id`, `purchase_return_id`, `payment_type`). Foreign-tenant supplier/purchase IDs must resolve via `whereKey(...)->firstOrFail()` -> HTTP `404`.
- **RBAC & Feature Gates:** Reuse existing permission middleware (`view_purchase|manage_purchase` for reads, `create_purchase|edit_purchase|manage_purchase` for payments/reversals, `manage_reports` read-only on supplier ledger reports) + `'plan_feature:inventory_management'`. Separate `reverse_purchase_payment` or `delete_purchase|manage_purchase` gate for reversals.
- **Deadlock-Free Lock Order & Atomicity:** Always acquire row locks inside `DB::transaction()` in fixed hierarchy: `Supplier` (`lockForUpdate`) -> `Purchases` ordered by `id ASC` (`lockForUpdate`) -> `PurchaseReturns` ordered by `id ASC` (`lockForUpdate`) -> `purchase_payments`.
- **Idempotency Reuse:** Protect `POST /api/purchase-payments` and `POST /api/purchase-payments/{id}/reverse` using [SaleIdempotencyService.php](file:///Users/macminim4/Projects/StockMate_Final/app/Services/SaleIdempotencyService.php) `executeGuarded()`, preventing double disbursements on retry (`200` + `X-Idempotency-Replayed: true`, `409` on payload conflict).

---

## 10. Testing Strategy, Risks & Rollback Plan

### Verification Plan (When Approved for Implementation)
1. **Backfill Verification Tests:** Migrate synthetic copies of all QA edge rows (`PU_111617`, `PU_111619`, `PU_111626`, `PU_111636`, `PR_111166`, `PR_111172`) -> assert zero paid/due drift.
2. **Feature & Financial Integrity Tests:** Partial payments across 3 installments, lump-sum multi-PO settlement, overpayment `422` rejection, unallocated advance creation, return reducing unpaid PO due vs paid-PO refund vs supplier advance credit, immutable payment reversal, `Idempotency-Key` replay & `409` conflict, concurrent/lock checks.
3. **Security Tests:** Cross-tenant `404` on `/api/purchases/{foreign}/payments`, `/api/purchase-payments/{foreign}/reverse`, `/api/supplier-ledger/{foreign}`, plus Cashier `403` enforcement.
4. **Frontend Jest & Playwright QA:** Test `AddPurchasePaymentModal`, `PurchaseShowPayment`, Supplier Report `Paid`/`Due`/`Balance` columns across desktop/laptop/tablet/mobile viewports.

### Key Risks & Rollback Plan
- **Risk 1 — Header/Child Drift:** Mitigated by disallowing direct external `paid_amount` writes outside transactional `PurchasePaymentService` sync helpers.
- **Risk 2 — `PurchaseReturn` Paid vs Unpaid Ambiguity:** Mitigated by migrating historical `PAID` returns as `refund` entries and explicitly labeling UI control (`"Refund Received"` vs `"Credit on Supplier Account"`).
- **Risk 3 — `OB_SUPP_*` Double-Counting:** Mitigated by filtering or converting `OB_SUPP_*` in a single atomic backfill pass.
- **Rollback Plan:** Because migrations are strictly additive (`purchase_payments` table + nullable/defaulted `suppliers.opening_balance*` columns) and `purchases` retains all existing header columns synced, application code can roll back immediately without dropping data, and `Schema::dropIfExists('purchase_payments')` + dropping the 2 `suppliers` columns cleanly restores pre-change schema if needed prior to ledger adoption.

---

## 11. Final Recommendation

Approve **Option B (`purchase_payments` child ledger with non-destructive `reversal` entries + `suppliers.opening_balance`/`opening_balance_type` + transactional `purchases` header sync)** as the target design before writing Phase 3.3 code or migrations. Option B resolves every AP accounting, UI modal, installment, refund, opening balance, and supplier balance gap using the smallest schema footprint while keeping 100% backward compatibility with existing StockMate APIs, importers, and FIFO/Profit engines.

*Stopped as requested. No source files, migrations, database records, or Git state were modified during this Phase 3.2 review.*
