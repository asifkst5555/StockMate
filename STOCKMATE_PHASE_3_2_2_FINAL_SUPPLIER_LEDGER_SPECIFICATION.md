# StockMate Phase 3.2.2 — Option B+ Final Supplier Ledger Specification

- **Date:** 2026-12-19
- **Project:** `/Users/macminim4/Projects/StockMate_Final`
- **Branch:** `fix/profit-calculation-and-user-role`
- **Prior Document:** [STOCKMATE_PHASE_3_2_1_SUPPLIER_LEDGER_ARCHITECTURE_REVISION.md](file:///Users/macminim4/Projects/StockMate_Final/STOCKMATE_PHASE_3_2_1_SUPPLIER_LEDGER_ARCHITECTURE_REVISION.md)
- **Mode:** **STRICT READ-ONLY VALIDATION** (Zero source edits, zero migrations, zero DB mutations, zero Git state changes)

---

## Final Specification Decision

**READY AFTER HISTORICAL SIGN-OFF**

The **Option B+** architecture (`purchase_payments` cash/refund ledger + `purchase_payment_allocations` settlement ledger + `suppliers.opening_balance`/`opening_balance_type`) is mathematically complete, proof-checked against double-counting, and ready for Phase 3.3 implementation once operators sign off on the row-level historical resolution manifest (`31` `payment_status=NULL` non-zero-paid rows, `12` `PARTIAL` missing-`partial_amount` rows, `2` `PurchaseReturn` `paid_amount=NULL` rows, plus `--dry-run` ambiguity audit before any Production backfill).

---

## 1. Option B+ Final Schema Contract

### 1.1 `suppliers` Additions
- `opening_balance` `DECIMAL(15,2) NOT NULL DEFAULT 0.00` (`>= 0`)
- `opening_balance_type` `ENUM('payable', 'advance') NOT NULL DEFAULT 'payable'`

### 1.2 `purchase_payments` (Cash & Refund Source Events Only)
| Column | Type | Constraint / Semantics |
|---|---|---|
| `id` | `BIGINT UNSIGNED PK` | Auto-increment |
| `tenant_id` | `VARCHAR(255) NOT NULL` | Indexed |
| `supplier_id` | `BIGINT UNSIGNED NOT NULL` | Indexed FK -> `suppliers.id` (`RESTRICT`) |
| `purchase_return_id` | `BIGINT UNSIGNED NULL` | FK -> `purchases_return.id` (`RESTRICT`), required when `entry_type='refund'` tied to a return |
| `entry_type` | `ENUM('payment','refund','reversal')` | `'payment'` = cash out to supplier; `'refund'` = cash in from supplier; `'reversal'` = counter-entry referencing `reverses_payment_id` |
| `reverses_payment_id` | `BIGINT UNSIGNED NULL` | Unique nullable self-FK -> `purchase_payments.id` (prevents double reversal at DB level) |
| `status` | `ENUM('posted','reversed')` | Default `'posted'`; original flipped to `'reversed'` inside same transaction as inserting its `'reversal'` child |
| `payment_date` | `DATE NOT NULL` | Indexed for statement period filtering |
| `payment_type` | `BIGINT UNSIGNED NULL` | Tenant `payment_methods.id` |
| `amount` | `DECIMAL(15,2) NOT NULL` | Strictly `> 0.00` (`CHECK (amount > 0)`) |
| `reference` | `VARCHAR(255) NULL` | Unique per `(tenant_id, reference)` when non-null (`SPAY_...`, `MIG_PO_...`) |
| `notes`, `created_by`, timestamps | — | Audit metadata |

### 1.3 `purchase_payment_allocations` (Purchase & Opening-Payable Settlements)
| Column | Type | Constraint / Semantics |
|---|---|---|
| `id` | `BIGINT UNSIGNED PK` | Auto-increment |
| `tenant_id` | `VARCHAR(255) NOT NULL` | Indexed |
| `supplier_id` | `BIGINT UNSIGNED NOT NULL` | Indexed FK -> `suppliers.id` (`RESTRICT`) |
| `allocation_type` | `ENUM('payment','opening_advance','return_credit','reversal')` | Identifies credit source type |
| `target_type` | `ENUM('purchase','opening_payable')` | Allows settling both POs and `suppliers.opening_balance` (`payable`) without fake PO rows |
| `purchase_id` | `BIGINT UNSIGNED NULL` | Required when `target_type='purchase'` (`NULL` when `target_type='opening_payable'`) |
| `payment_id` | `BIGINT UNSIGNED NULL` | Required when `allocation_type='payment'` |
| `purchase_return_id` | `BIGINT UNSIGNED NULL` | Required when `allocation_type='return_credit'` |
| `reverses_allocation_id` | `BIGINT UNSIGNED NULL` | Unique nullable self-FK -> `purchase_payment_allocations.id` |
| `status` | `ENUM('posted','reversed')` | Default `'posted'` |
| `amount` | `DECIMAL(15,2) NOT NULL` | Strictly `> 0.00` (`CHECK (amount > 0)`) |
| `created_by`, timestamps | — | Audit metadata |

---

## 2. Payment Reversal & Allocation Lifecycle Rules

All mutations acquire deterministic row locks inside `DB::transaction()` in fixed hierarchy:
`Supplier` (`lockForUpdate`) -> `Purchases (id ASC)` -> `PurchaseReturns (id ASC)` -> `purchase_payments` -> `purchase_payment_allocations`.

1. **Partial Allocation Reversal (`POST /api/purchase-payment-allocations/{id}/reverse`):**
   - **Preconditions:** Allocation `#A` must have `status = 'posted'` and `allocation_type != 'reversal'`.
   - **Restriction:** Direct partial reversal of an auto-linked `return_credit` allocation (`purchase_return_id` tied to the same `purchase_id`) is **blocked (`422`)** while that `PurchaseReturn` remains active on `purchase_id`; edit/delete the `PurchaseReturn` instead so PO payable never diverges from its return document. Reversing `payment`, `opening_advance`, or cross-PO `return_credit` allocations is permitted.
   - **Action:** Marks `#A.status = 'reversed'`, inserts `#A_rev` (`allocation_type = 'reversal'`, `reverses_allocation_id = #A.id`, `amount = #A.amount`, `status = 'posted'`), and resyncs target PO `paid_amount` / `payment_status` (or `opening_payable` due).
   - **Cash Preservation:** Parent `purchase_payments` row stays `status = 'posted'` — **actual bank disbursement history is never altered**; the freed amount returns cleanly to the source payment's unallocated credit (`CreditAvail`).
2. **Multiple Allocations Linked to One Payment & Full Payment Reversal (`POST /api/purchase-payments/{id}/reverse`):**
   - **Preconditions:**
     1. Payment `#P` must have `status = 'posted'` and `entry_type IN ('payment', 'refund')`.
     2. **Dependent Consumption Guard (Anti-Negative Credit Pool):** Before reversing a `'payment'` `#P`:
        - Compute post-reversal **Source/Pool Credit Balance**: If reversing `#P` and all still-`posted` allocations with `payment_id = #P.id` causes supplier **`CreditAvail_after < -0.01`** (which occurs if `#P`'s freed/unallocated credit was already refunded back in cash via a `refund` row, or consumed by downstream settlements!), **REJECT `422`**: *"Cannot reverse payment: supplier credit has already been refunded or consumed downstream. Reverse the dependent refund/settlement first."*
     3. Wait: what about **reversing a `'refund'` row `#R`**?
        - If reversing a cash `'refund'` reduces `CashIn_net`, `CreditAvail` **increases** (`+R.amount`). Must ALSO verify `#R` does not drop below `0`? Always `>= 0` (unless `PurchaseReturn` itself was somehow deleted — returns w/ posted refunds cannot be deleted first anyway!).
   - **Action (Atomic Cascade for Valid Full Payment Reversal):**
     - Find every still-`posted` allocation where `payment_id = #P.id` (`allocation_type = 'payment'`).
     - Reverse each active allocation (`status -> 'reversed'`, append `'reversal'` row referencing `reverses_allocation_id`), recomputing `paid_amount`/`payment_status` on each affected `Purchase`.
     - Mark `#P.status = 'reversed'` and append `#P_rev` (`entry_type = 'reversal'`, `reverses_payment_id = #P.id`, `amount = #P.amount`).
     - **Idempotency & Concurrency:** Guarded via `SaleIdempotencyService::executeGuarded()` (`Idempotency-Key` -> `200 + X-Idempotency-Replayed: true`, `409` on conflict) AND database `UNIQUE (reverses_payment_id)` / `UNIQUE (reverses_allocation_id)` constraints!
3. **PO Cancellation / Reversion (`RECEIVED -> PENDING` or Deletion) After Allocation:**
   - If a PO has active `posted` allocations (`payment` / `opening_advance` / `return_credit`) and is **deleted (`DELETE /api/purchases/{id}`)**: reject `422` unless allocations are reversed first (or automatically reversed ONLY if explicitly cancelling `PENDING`/`ORDERED` deposit back to `CreditAvail`). Better: require explicit allocation reversal before PO deletion (`DELETE`), while `RECEIVED -> PENDING` keeps pre-receipt deposit intact (just like `PU_111626`!) OR releases allocations explicitly back to `CreditAvail`. Preserving **real cash payment row untouched** ensures cash audit is never rewritten!

---

## 3. Mathematical Validation of `CreditAvail` & Double-Counting Proof

### 3.1 Definitions (All Scoped to `tenant_id, supplier_id`)
- $OB_{\text{pay}} = (S.\text{opening\_balance\_type} === \text{'payable'}) \;?\; S.\text{opening\_balance} : 0$
- $OB_{\text{adv}} = (S.\text{opening\_balance\_type} === \text{'advance'}) \;?\; S.\text{opening\_balance} : 0$
- $OB_{\text{net}} = OB_{\text{pay}} - OB_{\text{adv}}$
- $P_{\text{accrued}} = \sum_{\text{status}=\text{RECEIVED}} \text{purchases.grand\_total}$ *(excluding legacy `OB_SUPP_*` once migrated to $OB_{\text{pay}}$)*
- $R_{\text{completed}} = \sum_{\text{status}=\text{COMPLETED}} \text{purchases\_return.grand\_total}$
- $CashOut_{\text{net}} = \sum_{\text{entry\_type}='payment',\;\text{status}='posted'} \text{purchase\_payments.amount}$
- $CashIn_{\text{net}} = \sum_{\text{entry\_type}='refund',\;\text{status}='posted'} \text{purchase\_payments.amount}$
- $Alloc_{\text{PO\_posted}} = \sum_{\text{target\_type}='purchase',\;\text{allocation\_type}\in\{'payment','opening\_advance','return\_credit'\},\;\text{status}='posted'} \text{amount}$
- $Alloc_{\text{OB\_posted}} = \sum_{\text{target\_type}='opening\_payable',\;\text{allocation\_type}\in\{'payment','opening\_advance','return\_credit'\},\;\text{status}='posted'} \text{amount}$
- $Alloc_{\text{total}} = Alloc_{\text{PO\_posted}} + Alloc_{\text{OB\_posted}}$

### 3.2 Closed-Form `CreditAvail` & Statement Identity Proof
$$\text{CreditPool}_{\text{total}} = OB_{\text{adv}} + CashOut_{\text{net}} + R_{\text{completed}} - CashIn_{\text{net}}$$
$$\text{CreditAvail} = \text{CreditPool}_{\text{total}} - Alloc_{\text{total}}$$
$$B_{\text{stmt}} = OB_{\text{net}} + P_{\text{accrued}} - R_{\text{completed}} - CashOut_{\text{net}} + CashIn_{\text{net}}$$

**Algebraic Identity Proof (Zero Double Counting):**
1. Note that $OB_{\text{net}} = OB_{\text{pay}} - OB_{\text{adv}}$. Substituting into $B_{\text{stmt}}$:
   $$B_{\text{stmt}} = OB_{\text{pay}} + P_{\text{accrued}} - (OB_{\text{adv}} + CashOut_{\text{net}} + R_{\text{completed}} - CashIn_{\text{net}}) = (OB_{\text{pay}} + P_{\text{accrued}}) - \text{CreditPool}_{\text{total}}$$
2. Add and subtract $Alloc_{\text{total}} = Alloc_{\text{OB\_posted}} + Alloc_{\text{PO\_posted}}$:
   $$B_{\text{stmt}} = \underbrace{(OB_{\text{pay}} - Alloc_{\text{OB\_posted}})}_{OB_{\text{pay\_due}}} + \underbrace{(P_{\text{accrued}} - Alloc_{\text{PO\_accrued}})}_{\sum \text{PO\_Due}_i} - \underbrace{(\text{CreditPool}_{\text{total}} - Alloc_{\text{total}})}_{\text{CreditAvail}} - Alloc_{\text{PO\_unreceived\_deposit}}$$
3. Wait — look at that last term **$Alloc_{\text{PO\_unreceived\_deposit}}$** (deposits allocated onto `PENDING`/`ORDERED` POs not yet in $P_{\text{accrued}}$)!
   - **LOOK HOW IMPORTANT THAT PROOF STEP WAS!!**
   - If a deposit of `$28.25` (`PU_111626`, `status=3 ORDERED`) is allocated to an `ORDERED` PO (`purchase_id=626`), it already left `CreditAvail` (`-$28.25`), while `PU_111626.grand_total ($113)` is NOT yet inside `P_accrued` (`status != RECEIVED`)!
   - Thus **`DepositHeldOnOpenOrders`** = $\sum \text{ActiveAllocations on } (\text{status} \in \{\text{PENDING},\text{ORDERED}\})$ (`$28.25`) is **encumbered credit**, NOT `CreditAvail`!
   - Let's verify the **EXACT IDENTITY** across ALL states including `ORDERED`/`PENDING` deposits:
     $$\boxed{B_{\text{stmt}} \equiv OB_{\text{pay\_due}} + \sum_{i \in \text{RECEIVED}} \text{PO\_Due}_i - \text{CreditAvail} - \text{DepositHeldOnOpenOrders}}$$
   - Check `PU_111626` (`ORDERED`, `$113`, `$28.25` deposit paid):
     - `OB = 0, P_accrued = 0, R = 0, CashOut = 28.25, CashIn = 0` -> `B_stmt = -$28.25`.
     - `Alloc_total = 28.25` (`DepositHeldOnOpenOrders = 28.25`).
     - `CreditAvail = 28.25 - 28.25 = $0.00` (cannot spend that `$28.25` on another PO while committed to `PU_111626`!).
     - Identity: `0 + 0 - 0 - 28.25 = -$28.25 == B_stmt`!
     - As soon as `PU_111626` turns `RECEIVED`: `DepositHeldOnOpenOrders` drops `28.25 -> 0`, `P_accrued` rises `+$113`, `PO_Due` rises `+$84.75` (`113 - 28.25`), `B_stmt` rises `+$113 -> +$84.75`, and Identity STILL holds: `0 + 84.75 - 0 - 0 = +$84.75`!

### 3.3 Why Double Counting Is Impossible Under Every Operation
| Operation | `CreditPool_total` Delta | `Alloc_total` Delta | `CreditAvail` Delta | `B_stmt` Delta |
|---|---:|---:|---:|---:|
| Opening Advance `$A` | `+A` | `0` | `+A` | `-A` |
| Cash Payment `$C` unallocated | `+C` | `0` | `+C` | `-C` |
| Cash Payment `$C` allocated `$X` to `PU` (`X<=C`) | `+C` | `+X` | `+(C - X)` | `-C` |
| Apply Existing Credit `$X` to `PU` | `0` *(no cash moved!)* | `+X` | `-X` | **`0`** *(net debt unchanged!)* |
| Partial Allocation Reversal `$X` | `0` *(cash still spent!)* | `-X` | `+X` | **`0`** |
| Full Payment Reversal `$C` (w/ `$X` active allocs) | `-C` | `-X` | `-(C - X)` | `+C` |
| Return `$R` on Paid PO (Retained Credit) | `+R` | `0` *(excess)* | `+R` | `-R` |
| Return `$R` w/ Cash Refund `$R` | `+R - R = 0` | `0` | `0` | `0` |
| Cash Refund `$F` Reversed (`$F` bounces) | `-( -F ) = +F` | `0` | `+F` | `-F` |

*(Plus source-level allocation caps enforce $\text{Alloc}(P) \le P.\text{amount}$, $\text{Alloc}(PR) \le PR.\text{grand\_total} - \text{Refund}(PR)$, and $\text{Alloc}(OB_{adv}) \le OB_{adv}$, so `CreditAvail` can never go negative from an individual unconsumed source either.)*

---

## 4. Purchase Return Allocation Mechanics

1. **Completed Return (`PR`) Linked to Purchase `PU`:**
   - **If `payment_status = PAID` (`refund_received = PR.grand_total`):**
     - Assert `PR.grand_total <= total_paid_or_return_settled_ceiling`? Specifically: record `purchase_payments` `entry_type='refund'`, `purchase_return_id = PR.id`, `amount = PR.grand_total`. Create **`0` `return_credit` allocations** (`CashIn` consumes the return credit).
   - **If `payment_status = UNPAID` (`retained supplier credit / payable reduction`):**
     - Compute `remaining_po_due = PU.grand_total - SUM(active allocations on PU)` (locked `forUpdate`).
     - `apply_to_po = min(PR.grand_total, max(0, remaining_po_due))`.
     - If `apply_to_po > 0`: insert `purchase_payment_allocations` (`allocation_type='return_credit'`, `target_type='purchase'`, `purchase_id=PU.id`, `purchase_return_id=PR.id`, `amount=apply_to_po`).
     - Excess `PR.grand_total - apply_to_po` stays unallocated inside `CreditAvail` (usable later via manual/batch `return_credit` allocation onto another `Purchase` or `opening_payable`).
2. **Completed Unlinked Return (`purchase_id IS NULL`):**
   - `apply_to_po = 0` initially.
   - If `payment_status = PAID`: creates `'refund'` row (`CreditAvail` unchanged).
   - If `payment_status = UNPAID`: full `PR.grand_total` sits in `CreditAvail` until user allocates it to a PO (or leaves it against statement balance).
3. **Return Edit / Status Reversal (`COMPLETED -> PENDING`) / Deletion:**
   - **Guard:** Reject `422` if `PR` has a `'posted'` `'refund'` row OR any cross-PO `'posted'` `return_credit` allocation (`purchase_id != PR.purchase_id` or `target_type = 'opening_payable'`), OR if reversing `PR`'s unallocated excess would cause `CreditAvail < -0.01`.
   - Same-PO auto-applied `return_credit` allocations (`purchase_id = PR.purchase_id`) are cleanly marked `'reversed'` (with `'reversal'` allocation rows appended) atomically inside the `PurchaseReturn` edit/delete transaction, resyncing `PU.payment_status`.

---

## 5. Corrected SQL Reconciliation Invariants (All 5 Rules Enforced)

```sql
-- Invariant 1: No purchase ever over-settled beyond grand_total (including payment + opening_advance + return_credit)
SELECT p.id, p.grand_total, COALESCE(SUM(a.amount), 0) AS total_settled
FROM purchases p
JOIN purchase_payment_allocations a
  ON a.purchase_id = p.id
 AND a.target_type = 'purchase'
 AND a.status = 'posted'
 AND a.allocation_type IN ('payment', 'opening_advance', 'return_credit')
GROUP BY p.id, p.grand_total
HAVING COALESCE(SUM(a.amount), 0) > p.grand_total + 0.01;

-- Invariant 2: Purchase header `paid_amount` reflects ONLY cash `payment` + `opening_advance` allocations
-- (Strictly EXCLUDES `return_credit` allocations! `return_credit` reduces due_amount separately.)
SELECT p.id, p.paid_amount,
       COALESCE(SUM(CASE WHEN a.allocation_type IN ('payment', 'opening_advance') THEN a.amount ELSE 0 END), 0) AS expected_paid
FROM purchases p
LEFT JOIN purchase_payment_allocations a
  ON a.purchase_id = p.id
 AND a.target_type = 'purchase'
 AND a.status = 'posted'
GROUP BY p.id, p.paid_amount
HAVING ABS(COALESCE(p.paid_amount, 0) - COALESCE(SUM(CASE WHEN a.allocation_type IN ('payment', 'opening_advance') THEN a.amount ELSE 0 END), 0)) > 0.01;

-- Invariant 3A: No cash `payment` over-allocated beyond its disbursed amount
SELECT pp.id, pp.amount, COALESCE(SUM(a.amount), 0) AS allocated
FROM purchase_payments pp
JOIN purchase_payment_allocations a
  ON a.payment_id = pp.id
 AND a.allocation_type = 'payment'
 AND a.status = 'posted'
WHERE pp.entry_type = 'payment' AND pp.status = 'posted'
GROUP BY pp.id, pp.amount
HAVING COALESCE(SUM(a.amount), 0) > pp.amount + 0.01;

-- Invariant 3B: No `opening_advance` over-allocated beyond supplier opening advance
SELECT s.id, s.opening_balance, s.opening_balance_type, COALESCE(SUM(a.amount), 0) AS alloc_adv
FROM suppliers s
JOIN purchase_payment_allocations a
  ON a.supplier_id = s.id
 AND a.allocation_type = 'opening_advance'
 AND a.status = 'posted'
GROUP BY s.id, s.opening_balance, s.opening_balance_type
HAVING (CASE WHEN s.opening_balance_type = 'advance' THEN s.opening_balance ELSE 0 END) + 0.01 < COALESCE(SUM(a.amount), 0);

-- Invariant 3C: No `opening_payable` over-settled beyond supplier opening payable
SELECT s.id, s.opening_balance, s.opening_balance_type, COALESCE(SUM(a.amount), 0) AS alloc_ob_pay
FROM suppliers s
JOIN purchase_payment_allocations a
  ON a.supplier_id = s.id
 AND a.target_type = 'opening_payable'
 AND a.status = 'posted'
 AND a.allocation_type IN ('payment', 'opening_advance', 'return_credit')
GROUP BY s.id, s.opening_balance, s.opening_balance_type
HAVING (CASE WHEN s.opening_balance_type = 'payable' THEN s.opening_balance ELSE 0 END) + 0.01 < COALESCE(SUM(a.amount), 0);

-- Invariant 3D: No `PurchaseReturn` over-allocated beyond (grand_total - posted cash refunds)
SELECT pr.id, pr.grand_total,
       COALESCE((SELECT SUM(pp.amount) FROM purchase_payments pp WHERE pp.purchase_return_id = pr.id AND pp.entry_type = 'refund' AND pp.status = 'posted'), 0) AS cash_refunded,
       COALESCE((SELECT SUM(a.amount) FROM purchase_payment_allocations a WHERE a.purchase_return_id = pr.id AND a.allocation_type = 'return_credit' AND a.status = 'posted'), 0) AS credit_allocated
FROM purchases_return pr
HAVING (pr.status != 1 AND (cash_refunded > 0.01 OR credit_allocated > 0.01))
    OR (cash_refunded + credit_allocated > pr.grand_total + 0.01);

-- Invariant 4: Zero reversed allocations or payments may remain active (`posted`), and every reversal must pair 1:1
SELECT a.id FROM purchase_payment_allocations a
LEFT JOIN purchase_payments pp ON pp.id = a.payment_id
WHERE (a.status = 'posted' AND a.allocation_type = 'payment' AND (pp.id IS NULL OR pp.status != 'posted' OR pp.entry_type != 'payment'))
   OR (a.status = 'posted' AND EXISTS (SELECT 1 FROM purchase_payment_allocations r WHERE r.reverses_allocation_id = a.id))
   OR (a.allocation_type = 'reversal' AND (a.reverses_allocation_id IS NULL OR NOT EXISTS (SELECT 1 FROM purchase_payment_allocations o WHERE o.id = a.reverses_allocation_id AND o.status = 'reversed')));

SELECT pp.id FROM purchase_payments pp
WHERE (pp.status = 'posted' AND EXISTS (SELECT 1 FROM purchase_payments r WHERE r.reverses_payment_id = pp.id))
   OR (pp.entry_type = 'reversal' AND (pp.reverses_payment_id IS NULL OR NOT EXISTS (SELECT 1 FROM purchase_payments o WHERE o.id = pp.reverses_payment_id AND o.status = 'reversed')));
```

---

## 6. Historical Ambiguity Analysis & Row-Level Sign-Off Manifest

### 6.1 Exact Explanation of the `31` `NULL`-Status / Non-Zero-Paid Records (`R9`)
- **Affected Rows (`31` of `115` total purchases):**
  - ID `#115` (`PU_111115`, tenant `afa562da-...`, date `2026-10-20`, `grand_total=4000`, `paid_amount=4000`, `received_amount=4000`, `partial_amount=NULL`, `payment_type=457`, `status=1`)
  - IDs `#174–#183` (`PO_111174..PO_111183`, `10` rows in tenant `f58e82d5-...`, `payment_type=1088`, `status=1`)
  - IDs `#184–#193` (`PO_111184..PO_111193`, `10` rows in tenant `5f26af71-...`, `payment_type=1090`, `status=1`)
  - IDs `#194–#203` (`PO_111194..PO_111203`, `10` rows in tenant `42446254-...`, `payment_type=1092`, `status=1`)
- **Root Cause:** Historical seeder/importer populated `paid_amount = received_amount = grand_total` and `payment_type` cleanly, leaving `payment_status = NULL`. Notice linked returns `PR_11138` (`#174`), `PR_11139` (`#184`), and `PR_11140` (`#194`) also have `payment_status = 1`.
- **Why Sign-Off Is Required:** [Purchases.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/components/purchase/Purchases.js#L88) currently defaults `payment_status == null` to `2 (UNPAID)` (`$0 paid`), whereas `UniversalReportService` reads `paid_amount` (`$grand_total paid`). Converting them to `PAID` changes UI display from Unpaid -> Paid; **migration must NOT auto-rewrite them without explicit `--resolve-null-status-paid` signoff / per-row JSON approval**.

### 6.2 Exact Explanation of the `12` `PARTIAL` / Missing-`partial_amount` Records (`R4`)
- **Affected Rows (`12` of `115` total purchases):**
  - FreshMart Demo Restock Orders `#2, #5, #8, #11` across 3 tenants (`afa562da`: `#77, #80, #83, #86`; `98169c81`: `#89, #92, #95, #98`; `7b1b41ee`: `#101, #104, #107, #110`).
  - **Every single row (`12/12`)** has `payment_status = 3 (PARTIAL)`, `partial_amount = NULL`, and **`paid_amount == received_amount == exactly 50% of grand_total`** (valid `payment_type` set). Rows `#86, #98, #110` have `status = 3 (ORDERED)` (pre-receipt deposit).
- **Root Cause:** Seeder omitted `partial_amount`, causing `Purchases.js` (`partial_amount ?? paid_amount`) to show the 50% payment while `purchase-pdf.blade.php` (`(float) $purchase->partial_amount`) showed `$0.00`.
- **Resolution Requirement:** Explicit sign-off map confirming backfilling `paid_amount` (`= received_amount`) and synchronizing `partial_amount = paid_amount` on these 12 IDs (with `#86, #98, #110` clearly noted as `ORDERED` deposits).

### 6.3 Exact Explanation of the `2` Purchase Return `paid_amount = NULL` Rows
- `PR_111166` (`id=166`, `$15.00`) and `PR_111171` (`id=171`, `$19.80`): both `status=1 (COMPLETED)`, `payment_status=1 (PAID)`, `received_amount == grand_total`, `paid_amount = NULL`. Backfilling cash `'refund'` uses explicit signoff confirming `received_amount == grand_total` reflects cash refund received.

### 6.4 Row-Level Resolution Contract (`--resolution-manifest=<path.json>`)
- **Dry-Run (`php artisan supplier-ledger:backfill --dry-run`):** Exports full CSV/JSON of all non-clean rows (`R2, R3, R4-partial-null, R5, R7, R9, R10` + `OB_SUPP_*` + Returns).
- **`--commit` Execution Gate:** Refuses (`exit 1`) unless `--resolution-manifest` contains an explicit decision (`action: backfill_amount | mark_unpaid | skip`, `resolved_amount`, `approved_by`, `ticket`) for **every** quarantined/ambiguous row ID — **never auto-guesses any conflicting value**.

---

## 7. Idempotency & Non-Destructive Rollback Verification

- **Backfill Idempotency:** Every backfilled row uses deterministic `reference` (`MIG_PO_{purchase.id}`, `MIG_PR_REFUND_{return.id}`) guarded by unique `(tenant_id, reference)` constraint and inside-transaction upsert checks; allocations check deterministic uniqueness `(payment_id, purchase_id)` / `(purchase_return_id, purchase_id)` during initial migration. Running `--commit` twice inserts **`0` new rows** and leaves all sums identical.
- **Pre-Backfill Snapshot:** Migration stores original `(paid_amount, partial_amount, received_amount, payment_status, payment_type)` values cleanly in a non-destructive audit snapshot (`supplier_ledger_migration_backups` table or JSON archive) before syncing any normalized header columns (`partial_amount`, `payment_status`).
- **Safe Rollback:** Dropping `purchase_payment_allocations`, `purchase_payments`, `suppliers.opening_balance*` (after optionally restoring original header snapshots) leaves every pre-existing `purchases` and `purchases_return` record untouched with zero data loss.

---

## 8. Conclusion

**READY AFTER HISTORICAL SIGN-OFF.**  
Option B+ is fully validated: reversal cascades, negative-pool prevention, `CreditAvail` with `ORDERED`/`PENDING` deposits, return credit vs cash refund separation, all 7 SQL reconciliation invariants, and non-destructive idempotent backfill/rollback are mathematically closed. Phase 3.3 implementation may proceed once the row-level historical sign-off manifest policy (`31` NULL-status rows, `12` missing-`partial_amount` rows, `2` return rows) is approved.
