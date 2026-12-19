# StockMate Phase 3.2.1 — Supplier Ledger Architecture Revision

- **Date:** 2026-12-19
- **Project:** `/Users/macminim4/Projects/StockMate_Final`
- **Branch:** `fix/profit-calculation-and-user-role`
- **Prior Document:** [STOCKMATE_PHASE_3_2_SUPPLIER_LEDGER_ARCHITECTURE_REVIEW.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_PHASE_3_2_SUPPLIER_LEDGER_ARCHITECTURE_REVIEW.md)
- **Mode:** **STRICT READ-ONLY REVISION** (Zero source edits, zero migrations, zero DB mutations, zero Git state changes)

---

## Final Decision

**Option B Approved with Additional Component (`purchase_payment_allocations`) — Revised Option B+**

Option B from Phase 3.2 cannot remain a single `purchase_payments` table without risking **double-counting supplier advances** and failing clean partial reversals on multi-PO batches. Separating **Cash/Refund Events (`purchase_payments`)** from **Purchase Settlements (`purchase_payment_allocations`)** yields a **2-table ledger** that guarantees zero double counting by construction while remaining materially simpler than Option C (3–4 redundant ledger/credit tables).

---

## 1. Historical Payment Backfill & Precedence Audit

### 1.1 Contradictions Observed Across Existing Code & Data
Direct inspection across [Purchases.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/purchase/Purchases.js#L88-L102), [PurchaseDetails.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/purchase/PurchaseDetails.js#L502-L520), [PurchaseForm.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/purchase/PurchaseForm.js#L234-L247), [PurchaseRepository.php](file:///Users/macminim4/Projects/StockMate_Final/app/Repositories/PurchaseRepository.php), [PurchaseResource.php](file:///Users/macminim4/Projects/StockMate_Final/app/Http/Resources/PurchaseResource.php), [purchase-pdf.blade.php](file:///Users/macminim4/Projects/StockMate_Final/resources/views/pdf/purchase-pdf.blade.php#L249-L262), [purchase-report-excel.blade.php](file:///Users/macminim4/Projects/StockMate_Final/resources/views/excel/purchase-report-excel.blade.php#L31), [UniversalReportService.php](file:///Users/macminim4/Projects/StockMate_Final/app/Services/Reporting/UniversalReportService.php#L302-L309), and [HistoricalPurchasesAndReturnsImportHandler.php](file:///Users/macminim4/Projects/StockMate_Final/app/Services/Importing/Handlers/HistoricalPurchasesAndReturnsImportHandler.php#L100-L120,L309-L343) uncovered **five conflicting interpretations**:

| Surface | Paid Amount Logic Used Today | Failure / Divergence |
|---|---|---|
| **`PurchaseForm.js` (Create/Edit UI)** | Always submits `paid_amount: ''`, `received_amount: ''`, `partial_amount: X` | UI-created `PAID` rows store `paid_amount = NULL` in DB |
| **`Purchases.js` & `PurchaseDetails.js`** | `status==1 -> grand_total`; `status==2 or null -> 0`; `status==3 -> partial_amount ?? paid_amount ?? 0` | Treats `payment_status=NULL` w/ `paid_amount=4000` as `$0` paid; ignores `paid_amount < grand_total` when `status==1` |
| **`purchase-pdf.blade.php` & `ar/purchase-pdf`** | `status==1 -> grand_total`; `status==3 -> (float) partial_amount` | Renders `$0.00` paid on all 12 rows where `paid_amount > 0` & `partial_amount IS NULL` |
| **`UniversalReportService` & `purchase-report-excel`** | `(float) ($purchase->paid_amount ?? 0)` | Renders `$0.00` paid on UI-created `PAID` purchases (`paid_amount=NULL`) |
| **`HistoricalPurchasesAndReturnsImportHandler`** | Writes `paid_amount` & increments `paid_amount += amount`; leaves `partial_amount=NULL` | Matches DB `paid_amount` but disagrees with `purchase-pdf` when `PARTIAL` |

### 1.2 Live Local DB Audit (`digital_inventory_pos`, All `115` Purchases & `9` Returns)

| Classification Bucket | Count | Observed Columns | Risk Level |
|---|---:|---|---|
| `payment_status=1 (PAID)` & `paid_amount ≈ grand_total` | `21` | `paid_amount == grand_total` | Unambiguous |
| `payment_status=2 (UNPAID)` & all pay cols `0`/`NULL` | `14` | `paid=0, partial=0/NULL` | Unambiguous |
| `payment_status=3 (PARTIAL)` & `paid ≈ partial` (`>0, <grand`) | `3` | `PU_111619, PU_111623, PU_111626` | Unambiguous |
| `payment_status=3 (PARTIAL)`, `paid_amount > 0`, `partial_amount IS NULL` | `12` | e.g., `PU-FMC-0002` (`12436 / 6218 / NULL`) | Low-Risk Determinable (`PDF` previously wrong) |
| **`payment_status IS NULL` w/ `paid_amount > 0`** | **`31`** | e.g., `PU_111115` (`4000 / 4000 / NULL / NULL`) | **HIGH AMBIGUITY** (`Purchases.js` shows `$0`; DB says `$4,000`) |
| `payment_status IS NULL` w/ all pay cols `0`/`NULL` | `34` | Unpaid legacy/draft rows | Normalize `status -> 2` |
| `payment_status=1 (PAID)` w/ `paid_amount IS NULL/0` | `0` *(local)* / **UI-possible** | Expected in real UI usage (`PurchaseForm.js`) | Determinable UI-Paid (`grand_total`) |
| **`payment_status=1 (PAID)` w/ `0 < paid_amount < grand_total`** | `0` *(local)* / **Critical edge** | Stale/conflicting API edit | **CRITICAL AMBIGUITY (DO NOT GUESS)** |
| `status IN (2,3)` (`PENDING`/`ORDERED`) w/ payments | `7` | e.g., `PU_111626` (`status=3, paid=28.25`), `PU-FMC-0010` (`status=2, paid=14206`) | Deposit / Prepayment before receipt |
| `OB_SUPP_*` synthetic opening rows | `0` *(local)* | Created if Opening Balance Importer ran | Handle via explicit conversion flag |
| **Purchase Returns (`payment_status=1`, `paid_amount IS NULL`, `received_amount=grand_total`)** | **`2`** | `PR_111166` (`15`), `PR_111171` (`19.8`) | Refund paid via `received_amount` |

### 1.3 Authoritative Migration Precedence Table (Never Silently Guess Conflicts)

Resolving the contradiction from Phase 3.2 (`payment_status=PAID` vs `0 < paid_amount < grand_total`):

| Rule # | Condition (`status`, `paid_amount`, `partial_amount`, `received_amount`) | Classification | Migration Action |
|---|---|---|---|
| **R1** | `payment_status = 1` AND `paid_amount ≈ grand_total` (`<=0.01` diff) | **CLEAN PAID** | Backfill `grand_total`; set `paid_amount = grand_total` |
| **R2** | `payment_status = 1` AND `COALESCE(paid_amount,0)==0` AND `COALESCE(partial_amount,0)==0` AND `COALESCE(received_amount,0)==0` | **UI-CREATED PAID** | Because `PurchaseForm.js` clears `paid_amount=''` on PAID saves, backfill `grand_total` ONLY if `created_at` has `payment_type IS NOT NULL` or mark in dry-run log for signoff |
| **R3** | `payment_status = 1` AND **`0 < COALESCE(paid_amount, partial_amount, received_amount) < grand_total - 0.01`** | **AMBIGUOUS CONFLICT** | **HALT / QUARANTINE.** Never auto-promote to `grand_total` OR silently downgrade to `paid_amount`. Require operator resolution per row in `--resolution-map=<json>` (or explicit `--conflict-policy=trust-status|trust-amount`) |
| **R4** | `payment_status = 3` AND `0 < COALESCE(partial_amount, paid_amount, received_amount) < grand_total` AND non-null values agree (`<=0.01`) | **CLEAN PARTIAL** | Backfill `coalesce(nullif(partial_amount,0), nullif(paid_amount,0), received_amount)` |
| **R5** | `payment_status = 3` AND (`paid_amount` vs `partial_amount` vs `received_amount` differ by `>0.01`, OR all `<=0`, OR `>= grand_total`) | **AMBIGUOUS PARTIAL** | **QUARANTINE** for manual resolution |
| **R6** | `payment_status = 2` AND all pay columns `<= 0.01` | **CLEAN UNPAID** | `0` payment rows inserted |
| **R7** | `payment_status = 2` AND any pay column `> 0.01` | **AMBIGUOUS UNPAID** | **QUARANTINE** (`UNPAID` contradicts non-zero column) |
| **R8** | `payment_status IS NULL` AND all pay columns `<= 0.01` | **NULL -> UNPAID** | Set `payment_status = 2`; `0` payment rows |
| **R9** | **`payment_status IS NULL` AND `COALESCE(paid_amount, received_amount) > 0.01`** | **LEGACY PAID WITHOUT STATUS** *(31 local rows)* | Report in dry-run manifest; requires explicit `--approve-null-status-paid` signoff to backfill `paid_amount` + update `payment_status` to `1` or `3` |
| **R10** | Any row w/ `COALESCE(paid_amount, partial_amount, received_amount) > grand_total + 0.01` | **HISTORICAL OVERPAY** | **QUARANTINE.** Exceeds PO; excess may be supplier advance |

**Purchase Returns Precedence:**
- `status = COMPLETED (1)` AND `payment_status = PAID (1)`: cash refund = `coalesce(nullif(paid_amount,0), nullif(received_amount,0), grand_total)` if non-null/matching `grand_total`; if `0 < value < grand_total`, flag **AMBIGUOUS**; if `payment_status = UNPAID (2)` with `received_amount > 0`, flag **AMBIGUOUS**.

---

## 2. Supplier Advance Application Lifecycle

### Why Single-Table Option B Failed Here
If `purchase_payments` stores BOTH an `advance` row (`$100`) and a subsequent `payment` row (`$100`) when applying that advance to `PU_1`, any sum over `purchase_payments` would record **`$200` paid out** when only **`$100`** cash left the bank.

### Option B+ Separation of Concerns
- **`purchase_payments`** = Immutable ledger of **monetary & credit-source events** (`payment` = cash out, `refund` = cash in, `reversal` = offset of cash event). `purchase_id` is **dropped or omitted** from `purchase_payments`; PO links live exclusively in `purchase_payment_allocations`.
- **`purchase_payment_allocations`** = Immutable **settlement links** assigning available credit (`allocation_type`: `'payment' | 'return_credit' | 'opening_advance' | 'reversal'`) to specific `purchase_id` invoices (`amount > 0`, or `reverses_allocation_id`). **Allocations NEVER enter cash disbursement totals or Statement Balance.**

### Complete Advance Lifecycle Trace (Worked Table)
Suppose Supplier "Apex" starts with `$0.00` balance:

| Step | Event | `purchase_payments` Row(s) | `purchase_payment_allocations` Row(s) | `CashOut_net` | `CreditAvail` | `PU_1 Due` | Statement Balance (`B_stmt`) |
|---|---|---|---|---:|---:|---:|---:|
| **1** | Create Supplier Advance `$100` (Bank Transfer) | `#P1`: `payment`, `status=posted`, `$100` | *(none)* | `$100` | **`$100`** | — | **`-$100`** *(Supplier holds `$100` credit)* |
| **2** | Advance stays unallocated | *(no change)* | *(no change)* | `$100` | `$100` | — | **`-$100`** |
| **3** | Create Received Purchase `PU_1` (`$150`, UNPAID) | *(none)* | *(none)* | `$100` | `$100` | `$150` | **`+$50`** *(150 PO - 100 cash)* |
| **4** | Apply `$60` of Advance `#P1` to `PU_1` (partial application) | *(none — zero cash moved!)* | `#A1`: `type=payment`, `payment_id=#P1`, `purchase_id=PU_1`, `$60` | `$100` *(NO double count!)* | **`$40`** | **`$90`** | **`+$50`** *(Invariant: `90 - 40 = 50`)* |
| **5** | Apply remaining `$40` of Advance `#P1` to `PU_1` | *(none)* | `#A2`: `type=payment`, `payment_id=#P1`, `purchase_id=PU_1`, `$40` | `$100` | **`$0`** | **`$50`** | **`+$50`** *(Invariant: `50 - 0 = 50`)* |
| **6** | **Reverse `#P1` (`$100` check bounced!)** | `#P2`: `reversal`, `reverses_payment_id=#P1`, `$100`; mark `#P1 status='reversed'` | Auto-reverse `#A1` (`$60`) & `#A2` (`$40`) (`#A3, #A4`: `type=reversal`, mark `#A1,#A2 reversed`); resync `PU_1` to `UNPAID ($0 paid)` | **`$0`** | **`$0`** | **`$150`** | **`+$150`** |
| **7** | *(Alternative Step 6)* **`PU_1` cancelled (`RECEIVED -> PENDING`/deleted) while `$100` was applied (`#A1,#A2` active):** | `#P1` stays `posted ($100)` *(real cash already left!)* | Reverse `#A1` (`$60`) & `#A2` (`$40`) (`type=reversal`); block PO deletion until cancelled/reversed cleanly | **`$100`** | **`$100`** *(advance restored!)* | `$0` *(not accrued)* | **`-$100`** |

**Result:** No double counting can ever occur because cash disbursed changes ONLY in Step 1 (`+$100`) and Step 6 (`-$100`), never during allocation steps (Steps 4, 5, 7).

---

## 3. Multi-PO Batch Payment Architecture

### Batch Mechanics (`POST /api/purchase-payments` with `allocations[]`)
Suppose Supplier has `PU_A` (`$100` due) and `PU_B` (`$400` due), and accountant disburses **one `$650.00` check**:
1. **Atomic Validation (inside `DB::transaction()` under `Supplier -> Purchases ASC` `lockForUpdate()`):**
   - `total_payment_amount` = `650.00` (`> 0`).
   - Every allocation item `[purchase_id, amount]` must satisfy `amount > 0`, purchase belongs to `(tenant_id, supplier_id)`, and `amount <= PO_Due_i` (reject `422` otherwise).
   - $\sum \text{allocations} = 100 + 400 = 500.00 \le 650.00$. If $\sum \text{allocations} > \text{total\_payment\_amount}$, reject `422`.
   - Unallocated remainder (`650 - 500 = 150.00`): rejected `422` UNLESS `allow_unallocated_advance = true` (explicit consent, preventing accidental overpayment!).
2. **Writes in Single Transaction:**
   - Insert **1** row in `purchase_payments`: `#P10` (`entry_type='payment'`, `amount=650.00`, `reference='SPAY_...'`).
   - Insert **2** rows in `purchase_payment_allocations`: `#A10` (`payment_id=#P10`, `purchase_id=PU_A`, `amount=100.00`), `#A11` (`payment_id=#P10`, `purchase_id=PU_B`, `amount=400.00`).
   - Resync `PU_A` (`paid=100, PAID`) and `PU_B` (`paid=400, PAID`).
   - Remaining unallocated on `#P10`: `650 - (100 + 400) = $150.00` (`CreditAvail`).
3. **Partial Reversal of ONE Allocation (`#A11` `$400` misapplied to `PU_B` -> `POST /api/purchase-payment-allocations/{id}/reverse`):**
   - Marks `#A11` `status='reversed'`, inserts `#A12` (`type='reversal'`, `reverses_allocation_id=#A11`, `amount=400`), resyncs `PU_B` (`paid=0, UNPAID`).
   - `#P10` stays `posted ($650)` — **real bank disbursement stays `$650`**; `CreditAvail` increases `150 -> $550` (`$150 + $400`).
4. **Full Batch Reversal (`#P10` check bounced -> `POST /api/purchase-payments/{id}/reverse`):**
   - Locks `#P10`, all active allocations referencing `#P10` (`#A10`, `#A11`), and affected POs (`PU_A`, `PU_B`).
   - Inserts reversal allocations for every still-posted allocation tied to `#P10`, marks `#P10` reversed + inserts reversal `#P11`, and resyncs `PU_A` (`due=100`) and `PU_B` (`due=400`). Note: if `#P10` had partial allocations already consumed by other valid operations or partially refunded, or if `#P10`'s unallocated portion was already applied to `PU_C`, full reversal cleanly reverses `PU_A`, `PU_B`, `PU_C` together in sorted `purchase_id ASC` lock order!
5. **Duplicate Requests & Concurrency:**
   - Guard both `POST /api/purchase-payments` and `POST /api/.../reverse` with `SaleIdempotencyService::executeGuarded()` (`Idempotency-Key`, atomic `Cache::lock`, SHA-256 payload hash -> `200 + X-Idempotency-Replayed: true` on replay, `409` on conflict).
   - Fixed lock hierarchy `Supplier -> Purchases (id ASC) -> PurchaseReturns (id ASC) -> purchase_payments -> purchase_payment_allocations` eliminates deadlocks & concurrent double-allocation past `remaining_credit` or `PO_Due`.

**Proof of Reconciliation:** For any payment `#P`,
$$\text{P.amount} \equiv \sum \text{ActiveAllocations}(P) + \text{UnallocatedRemainder}(P)$$
holds unconditionally as a numeric sum inside the locked transaction (`650 = (100 + 400) + 150`; after reversing `#A11`: `650 = 100 + 550`; after full reversal: `0 = 0 + 0`).

---

## 4. Purchase Return & Refund Scenarios (Worked Verification)

Suppose Supplier starts at `B_stmt = $0.00` unless noted:

### Scenario 4.1 — Unpaid Purchase Return (`PU_1 = $500 UNPAID`, Return `PR_1 = $150` w/o Cash Refund)
- `PU_1` received (`$500`), `CashOut=0`, `PR_1` completed (`$150`, `payment_status=UNPAID`, `purchase_id=PU_1`).
- **Auto Allocation:** System inserts `#A1` (`type='return_credit'`, `purchase_return_id=PR_1`, `purchase_id=PU_1`, `amount = min(150, PU_1_Due=500) = 150`).
- **State:** `PU_1_Due = 500 - 150 = $350`; `CreditAvail = (0 + 150 - 0) - 150 = $0`; **`B_stmt = 500 - 150 - 0 + 0 = $350`**.

### Scenario 4.2 — Partially Paid Purchase Return (`PU_2 = $500`, Paid `$400`, Return `PR_2 = $150` UNPAID Credit)
- Before return: `Alloc(payment) = 400`, `PU_2_Due = 100`, `B_stmt = +100`.
- On `PR_2` completed (`$150`, `payment_status=UNPAID`, `purchase_id=PU_2`):
  - **Auto Allocation:** Capped strictly at remaining PO due `min(150, 100) = $100` (`#A2`: `type='return_credit'`, `purchase_return_id=PR_2`, `purchase_id=PU_2`, `amount=100`).
  - **Remaining `$50` return credit** stays unallocated!
- **State:** `PU_2_Due = 500 - (400 + 100) = $0` (`PAID`/settled); `CreditAvail = (400 + 150 - 0) - (400 + 100) = $50`; **`B_stmt = 500 - 150 - 400 + 0 = -$50`** (`-$50 = 0 - 50` exact match!).

### Scenario 4.3 — Fully Paid Purchase Return with Cash Refund (`PU_3 = $500` Paid `$500`, Return `PR_3 = $150` Cash Refunded)
- Before return: `CashOut = 500`, `Alloc = 500`, `PU_3_Due = 0`, `B_stmt = 0`.
- On `PR_3` completed (`$150`, `payment_status=PAID`, cash refund `$150` received):
  - Insert `purchase_payments`: `#P3` (`entry_type='refund'`, `purchase_return_id=PR_3`, `amount=150`).
  - **Allocations added:** **NONE** (`PU_3_Due` is already `$0`, and cash returned settled the return credit!).
- **State:** `PU_3_Due = 0`; `CreditAvail = (500 + 150 - 150) - 500 = $0`; **`B_stmt = 500 - 150 - 500 + 150 = $0.00`**.

### Scenario 4.4 — Fully Paid Purchase Return with Retained Supplier Credit (`PU_4 = $500` Paid `$500`, Return `PR_4 = $150` UNPAID Credit)
- Before return: `CashOut = 500`, `Alloc = 500`, `PU_4_Due = 0`, `B_stmt = 0`.
- On `PR_4` completed (`$150`, `payment_status=UNPAID` — supplier grants account credit instead of cash):
  - `CashIn = 0`. No allocation to `PU_4` (due is `0`).
- **State:** `PU_4_Due = 0`; `CreditAvail = (500 + 150 - 0) - 500 = $150`; **`B_stmt = 500 - 150 - 500 + 0 = -$150.00`**.

### Scenario 4.5 — Supplier Credit from 4.4 Applied to Another Purchase (`PU_5 = $200`)
- Create `PU_5` (`$200`, `UNPAID`) -> `B_stmt = -150 + 200 = +$50`, `PU_5_Due = 200`, `CreditAvail = 150`.
- Apply `$150` retained credit from `PR_4` to `PU_5`:
  - Insert `#A5` (`type='return_credit'`, `purchase_return_id=PR_4`, `purchase_id=PU_5`, `amount=150`).
- **State:** `CashOut` unchanged (`$500`), `CashIn` unchanged (`$0`); `PU_5_Due = 200 - 150 = $50`; `CreditAvail = (500 + 150 - 0) - (500 + 150) = $0`; **`B_stmt = (500 + 200) - 150 - 500 + 0 = +$50.00`** (`50 - 0 = 50`).

### Scenario 4.6 — Cash Refund Reversal (from Scenario 4.3, supplier's `$150` refund check bounces)
- Reverse `#P3` (`entry_type='reversal'`, `reverses_payment_id=#P3`, `amount=150`; mark `#P3 reversed`) -> `CashIn_net` drops `150 -> 0`.
- **State immediately:** `PU_3_Due = 0`; `CreditAvail = (500 + 150 - 0) - 500 = $150`; **`B_stmt = 500 - 150 - 500 + 0 = -$150.00`**! The `$150` automatically becomes available supplier credit again.

*(Edge note: If an unlinked return or a return with `payment_status=PAID` on an UNPAID PO occurs — unusual, e.g., supplier sends `$150` cash refund even though PO `#1` wasn't paid yet — `B_stmt` remains exact: `$500 - $150 - $0 + $150 = $500` still owed! Validate return refund <= `min(PR.grand_total, total_paid_or_credit_settled)` if cash refunds shouldn't happen on unpaid POs.)*

---

## 5. Schema, Complexity & Authoritative Statement Formula

### Why Option B+ (`2` Tables) Beats Option C (`3–4` Tables)
- **Option B+ Schema:** `purchase_payments` (`entry_type IN ('payment','refund','reversal')`, `status`, `reverses_payment_id`, `purchase_return_id`, `payment_date`, `payment_type`, `amount`, `reference`, `tenant_id`, `supplier_id`) + `purchase_payment_allocations` (`allocation_type IN ('payment','return_credit','opening_advance','reversal')`, `status`, `payment_id`, `purchase_return_id`, `purchase_id`, `reverses_allocation_id`, `amount`, `tenant_id`, `supplier_id`) + `suppliers.opening_balance` & `opening_balance_type`.
- **Compared to Option C:** Option C adds a duplicate `supplier_ledger_entries` GL journal AND a `supplier_advances` table that must stay synchronized with payments, returns, and allocations — introducing 3 extra mutation points for drift. Option B+ computes **Statement Balance**, **PO Due**, **Opening Balance Due**, and **Unallocated Credit** deterministically from the 2 source-of-truth tables with **zero sync tables** (besides keeping `purchases.paid_amount` / `payment_status` as UI cache columns).

### Authoritative Formulas (Mathematically Closed Against Double Counting)
1. **Total Purchase Payable ($P_{\text{accrued}}$):** `SUM(grand_total)` of `purchases` with `status = RECEIVED` *(deposits paid on `PENDING`/`ORDERED` POs live in `CashOut_net` and offset automatically once received)*.
2. **Purchase Return Credits ($R_{\text{completed}}$):** `SUM(grand_total)` of `purchases_return` with `status = COMPLETED`.
3. **Total Supplier Cash Paid ($CashOut_{\text{net}}$):** `SUM(amount)` of `purchase_payments` where `entry_type = 'payment'` AND `status = 'posted'`.
4. **Total Supplier Cash Refunds ($CashIn_{\text{net}}$):** `SUM(amount)` of `purchase_payments` where `entry_type = 'refund'` AND `status = 'posted'`.
5. **Opening Balance ($OB_{\text{net}}$):** `opening_balance` (if `'payable'`) or `-opening_balance` (if `'advance'`).
6. **Authoritative Supplier Statement Balance ($B_{\text{stmt}}$):**
   $$B_{\text{stmt}} = OB_{\text{net}} + P_{\text{accrued}} - R_{\text{completed}} - CashOut_{\text{net}} + CashIn_{\text{net}}$$
   - **Outstanding Payable:** $\max(0,\; B_{\text{stmt}})$
   - **Supplier Advance Credit (Net Balance):** $\max(0,\; -B_{\text{stmt}})$
   - **Unallocated Credit Available to Apply (`CreditAvail`):**
     $$\text{CreditAvail} = (CashOut_{\text{net}} + OB_{\text{adv}} + R_{\text{completed}} - CashIn_{\text{net}}) - \sum \text{ActiveAllocations}$$
7. **Per-Purchase Outstanding Due:**
   $$\text{PO\_Due}_i = \max\left(0,\; \text{grand\_total}_i - \sum \text{ActiveAllocations}(\text{purchase\_id}=i)\right)$$

### Mandatory SQL Reconciliation Invariants
Every transaction and migration backfill must pass these invariants (`0` violations):

```sql
-- 1. Universal Balance Sheet Identity per supplier:
--    B_stmt == OB_pay_due + SUM(PO_Due_i for RECEIVED) - CreditAvail
-- 2. No purchase ever over-allocated:
SELECT p.id, p.grand_total, COALESCE(SUM(a.amount),0) AS allocated
FROM purchases p
JOIN purchase_payment_allocations a ON a.purchase_id = p.id AND a.status = 'posted'
WHERE a.allocation_type != 'reversal'
GROUP BY p.id, p.grand_total
HAVING COALESCE(SUM(a.amount),0) > p.grand_total + 0.01;

-- 3. No single payment ever over-allocated beyond cash disbursed:
SELECT pp.id, pp.amount, COALESCE(SUM(a.amount),0) AS allocated
FROM purchase_payments pp
JOIN purchase_payment_allocations a ON a.payment_id = pp.id AND a.status = 'posted'
WHERE pp.entry_type = 'payment' AND pp.status = 'posted' AND a.allocation_type = 'payment'
GROUP BY pp.id, pp.amount
HAVING COALESCE(SUM(a.amount),0) > pp.amount + 0.01;

-- 4. Header aggregate parity (purchases.paid_amount == posted non-return allocations or payment allocations):
SELECT p.id, p.paid_amount, COALESCE(SUM(CASE WHEN a.allocation_type='payment' THEN a.amount ELSE 0 END),0) AS alloc_paid
FROM purchases p
LEFT JOIN purchase_payment_allocations a ON a.purchase_id = p.id AND a.status = 'posted'
GROUP BY p.id, p.paid_amount
HAVING ABS(COALESCE(p.paid_amount,0) - COALESCE(SUM(CASE WHEN a.allocation_type='payment' THEN a.amount ELSE 0 END),0)) > 0.01;
```

*(Note: Keep `purchases.paid_amount` strictly synced to `payment`+`opening_advance` allocations rather than mixing `return_credit` into `paid_amount`, while exposing `returned_credit_amount` / `due_amount = grand_total - paid_amount - return_credit_allocated` cleanly so Cash Paid != Return Credit!)*

---

## 6. Revised Migration & Safe Rollback Strategy

1. **Dry-Run Pre-Flight (`php artisan supplier-ledger:audit`):**
   - Outputs JSON + CSV **Historical Ambiguity Report** classifying every row across Rules `R1–R10`.
   - Zero DB writes during dry run. Fails immediately with list of quarantined IDs if any `R3`, `R5`, `R7`, `R9`, or `R10` exists without an explicit `--resolution-map` / policy flag.
2. **`OB_SUPP_*` Handling:**
   - Detect `purchases` where `reference_code LIKE 'OB_SUPP_%'` AND `0` `purchase_items` AND `0` `inventory_cost_layers`.
   - If present, convert unpaid `OB_SUPP_*` amount into `suppliers.opening_balance` + soft-archive/tag or exclude `OB_SUPP_*` from `P_accrued` via an `is_opening_balance` flag/scope — guaranteeing **$0.00 change** to supplier statement balance and preventing future double counting in P&L!
3. **Idempotent Backfill Execution:**
   - Assigns deterministic `reference = 'MIG_PO_' . $purchase->id` (and `'MIG_PR_REFUND_' . $pr->id`) with a unique partial/scoped index or pre-check on `(tenant_id, reference)` so running backfill twice creates **0 duplicate rows**.
   - Migrates `PENDING`/`ORDERED` deposits (`7` local rows) cleanly: inserts `purchase_payments` (`entry_type='payment'`) + `'payment'` allocation tied to the PO (which moves seamlessly into `P_accrued` upon `RECEIVED`, or releases if cancelled).
   - Creates matching `'return_credit'` allocations for completed `UNPAID` returns linked to unpaid/partial purchases up to `min(PR.grand_total, PO_Due)`.
4. **Before/After Financial Checksum:**
   - Verify per-tenant & per-supplier checksums before commit inside transaction batches: `SUM(PO_Due)` and `SUM(CashOut)` match agreed resolved pre-migration baseline; verify all 4 SQL invariants above return `0` rows.
5. **Non-Destructive Rollback:**
   - Because `purchases` and `purchases_return` original columns are never dropped (and historical rows can preserve a backup JSON snapshot in `import_lineages` or backup table before header sync normalization), rolling back application code works immediately, and `Schema::dropIfExists('purchase_payment_allocations')`, `Schema::dropIfExists('purchase_payments')`, dropping `opening_balance`/`opening_balance_type` restores pre-migration DDL cleanly without losing original PO/Return rows.

---

## 7. Summary Conclusion

- **Approved Design:** **Option B Approved with Additional Component (`purchase_payment_allocations`) — Revised Option B+**.
- **Prerequisite Before Phase 3.3 Implementation:** Obtain signoff on the **Historical Ambiguity Policy** (`31` rows with `payment_status=NULL, paid_amount>0`, `12` rows with `payment_status=3, partial_amount=NULL`, and `R2/R3` UI vs DB conflict precedence in Section 1.3).

*Stopped as requested. No code files, migrations, database records, or Git state were changed.*
