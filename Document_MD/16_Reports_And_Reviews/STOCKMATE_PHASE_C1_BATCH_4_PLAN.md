# STOCKMATE — PHASE C1 BATCH 4 IMPLEMENTATION PLAN (C1.7 & C1.8)

**Project:** StockMate — Laravel 10 + React 17 Multi-Tenant SaaS POS (`/Users/macminim4/Projects/digital-inventory-with-pos`)  
**Batch Scope:** C1.7 (Checkout Double-Submit & Idempotency) & C1.8 (Successful Checkout Before Cart Clearing)  
**Date:** `2026-11-24`  
**Status:** **PLAN ONLY — WAITING FOR REVIEW & APPROVAL** *(Zero application files modified)*

---

## 1. Exact Findings & Affected Files

Derived from [STOCKMATE_PHASE_C_GAP_ANALYSIS.md](file:///Users/macminim4/Projects/digital-inventory-with-pos/STOCKMATE_PHASE_C_GAP_ANALYSIS.md) and [STOCKMATE_PHASE_C_P0_VALIDATION_REPORT.md](file:///Users/macminim4/Projects/digital-inventory-with-pos/STOCKMATE_PHASE_C_P0_VALIDATION_REPORT.md):

### C1.7 — Checkout Double-Submit & Idempotency Protection
- **Backend:**
  - [app/Http/Controllers/API/SaleAPIController.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Http/Controllers/API/SaleAPIController.php#L103-L128): `store(CreateSaleRequest $request)` has zero `Idempotency-Key` header/payload handling or duplicate-submission lock.
- **Frontend:**
  - [resources/pos/src/frontend/components/cart-product/paymentModel/CashPaymentModel.js](file:///Users/macminim4/Projects/digital-inventory-with-pos/resources/pos/src/frontend/components/cart-product/paymentModel/CashPaymentModel.js#L560-L565): Submit and Submit & Print `<button>` elements have no `disabled` / `isSubmitting` guard. (Also line `128` has dead `const { paymentErrors } = validatePaymentDetails();` destructuring.)
  - [resources/pos/src/store/action/pos/posCashPaymentAction.js](file:///Users/macminim4/Projects/digital-inventory-with-pos/resources/pos/src/store/action/pos/posCashPaymentAction.js#L13-L65): `.catch()` (`:57-64`) never dispatches `setLoading(false)`, leaving the global loader permanently stuck after any checkout error, and does not return a boolean/promise outcome to callers.

### C1.8 — Successful Checkout Before Cart Clearing (and Hold-List Clearing)
- **Frontend:**
  - [resources/pos/src/frontend/components/PosMainPage.js](file:///Users/macminim4/Projects/digital-inventory-with-pos/resources/pos/src/frontend/components/PosMainPage.js#L601-L643): `onCashPayment()` fires async `posCashPaymentAction(...)` without awaiting its result and **synchronously** executes `setCashPayment(false)` (`:619`), resets `cartItemValue` discounts/tax/shipping (`:620-626`), resets `cashPaymentValue` notes/payment status/split payments (`:627-639`), and clears `cartProductIds` (`:641`). Only `setUpdateProducts([])` is deferred to `.then()` (`posCashPaymentAction.js:41`).
  - [resources/pos/src/frontend/components/cart-product/PaymentButton.js](file:///Users/macminim4/Projects/digital-inventory-with-pos/resources/pos/src/frontend/components/cart-product/PaymentButton.js#L181-L205) & [resources/pos/src/store/action/pos/HoldListAction.js](file:///Users/macminim4/Projects/digital-inventory-with-pos/resources/pos/src/store/action/pos/HoldListAction.js#L70-L91): `onConfirmHoldList()` synchronously clears `setUpdateProducts([])` (`:193`), closes the hold modal (`:192`), and resets `cartItemValue` (`:194-200`) immediately after `dispatch(addHoldList(datalist))`, before the hold API responds.

---

## 2. Root Causes & Security / Business Impact

1. **Duplicate Sales & Double Stock Deduction (C1.7):** Rapid double-clicks on Submit / Submit & Print or network retries fire multiple `POST /api/sales` requests. Without a frontend submit lock and server-side `Idempotency-Key` guard, StockMate creates duplicate `sales` and `sales_payments` rows and deducts `manage_stocks` twice.
2. **Stuck Loader on Checkout Failure (C1.7):** Any `422` validation error, `500` server error, or network timeout leaves `IS_LOADING = true` indefinitely, freezing the POS terminal until page reload.
3. **Silent POS Cart & Order State Loss (C1.8):** On a failed checkout, the payment modal closes and all cashier-entered order discounts, taxes, shipping, notes, and split payments vanish; on a failed Hold, the **entire cart** is permanently wiped.

---

## 3. Proposed Implementation

### A. Backend — Safe Tenant-Scoped `Idempotency-Key` Guard (Zero Schema Migrations)
1. **Create `app/Services/SaleIdempotencyService.php`** (injected into `SaleAPIController::store()`):
   - Reads optional `Idempotency-Key` HTTP header (trimmed, max 128 chars, alphanumeric/`-`/`_`/`.`). If omitted, checkout proceeds normally for backward compatibility.
   - Builds a strict tenant- and user-scoped cache key: `pos_sale_idempotency:{tenant_id}:{user_id}:{sha256($key)}`.
   - Computes a canonical `payload_hash` (SHA-256 of normalized `customer_id`, `warehouse_id`, `discount`, `tax_rate`, `shipping`, `payment_status`, `sale_items`, `payment_details`).
   - Acquires an atomic `Cache::lock("pos_sale_idempotency_lock:{$scopeKey}", 30)`:
     - If lock cannot be acquired -> returns `409 Conflict` (`'Checkout request is already being processed. Please wait.'`).
   - Inside the lock:
     - Checks if `$scopeKey` already exists in Cache:
       - If payload hash differs -> returns `409 Conflict` (`'Idempotency key has already been used with a different checkout payload.'`).
       - If payload hash matches -> loads the existing `Sale` via tenant-scoped `Sale::find($cached['sale_id'])` and returns `new SaleResource($existingSale)` (HTTP `200`, zero duplicate sale, zero duplicate `SalesPayment`, zero double stock deduction).
     - Otherwise executes `$sale = $this->saleRepository->storeSale($input)` and hold cleanup.
     - On success: stores `['sale_id' => $sale->id, 'payload_hash' => $payloadHash]` in Cache (TTL 24h) and returns `new SaleResource($sale)` (HTTP `201`).
     - On any exception (`422`, `500`, etc.): stores **nothing** in Cache and releases the lock in `finally`, allowing immediate safe retry after fixing the error.

### B. Frontend — Submit Lock, Idempotency Key Lifecycle & Post-2xx State Clearing
1. **`resources/pos/src/store/action/pos/posCashPaymentAction.js`:**
   - Accept optional `idempotencyKey` and `onSuccess` callback (and return `Promise<boolean>` resolving `true` on 2xx and `false` on error).
   - Pass `{ headers: idempotencyKey ? { 'Idempotency-Key': idempotencyKey } : {} }` to `apiConfig.post(url, detailsCash, config)`.
   - Inside `.then()`: dispatch `POS_CASH_PAYMENT`, success toast, `setUpdateProducts([])`, invoke `onSuccess?.()`, open receipt modal if `printSlip`, refresh products/holds, and `setLoading(false)`.
   - Inside `.catch()`: dispatch error toast (with safe fallback message for network errors where `response` is undefined) AND **always** `if (isLoading) dispatch(setLoading(false))`, returning `false` without clearing cart or order state.
2. **`resources/pos/src/frontend/components/PosMainPage.js` & `CashPaymentModel.js`:**
   - Maintain `isSubmittingCheckout` state + `checkoutIdempotencyKeyRef` (generated via crypto/UUID per checkout attempt; reused on retry of the same failed attempt; cleared/regenerated on confirmed 2xx checkout or cart edit).
   - Guard `onCashPayment` so concurrent clicks while `isSubmittingCheckout === true` are ignored.
   - Move `setCashPayment(false)`, `setCartItemValue(...)`, `setCashPaymentValue(...)`, `dispatch(fetchTax())`, and `setCartProductIds("")` strictly inside the `onSuccess` callback of `posCashPaymentAction` (only executed after HTTP 2xx!).
   - In `CashPaymentModel.js`: accept `isSubmitting` prop and disable Submit, Submit & Print, and Cancel buttons while `isSubmitting === true` (showing submitting state cleanly). Preserve all existing cash/card/split-payment behavior.
3. **`resources/pos/src/store/action/pos/HoldListAction.js` & `PaymentButton.js` (C1.8 Hold-List):**
   - Return `Promise<boolean>` (`true` on 2xx, `false` on error) from `addHoldList`.
   - In `PaymentButton.js`: add `isHolding` submit lock, `await dispatch(addHoldList(datalist))`, and clear `setIsHold(false)`, `setUpdateProducts([])`, `setCartItemValue(...)`, and refresh hold list **only** when `succeeded === true` (preserving cart & discounts on hold failure).

---

## 4. Required Regression Tests

### Backend PHPUnit (`tests/Feature/PhaseC1Batch4CheckoutTest.php`)
1. **Idempotent retry returns original sale without duplicate sale/payment/stock deduction:** Two sequential `POST /api/sales` with identical `Idempotency-Key` and payload -> 1st returns `201`, 2nd returns `200` with identical `sale.id`, only `1` `Sale` row, `1` `SalesPayment` row, and stock decremented once.
2. **Same `Idempotency-Key` with different payload returns `409 Conflict`:** Prevents accidental key reuse for a different cart.
3. **Failed `422` checkout does not poison the `Idempotency-Key`:** Submitting a failing payload (e.g., negative discount or insufficient stock) returns `422` and releases the key so a corrected retry with the same key succeeds (`201`).
4. **Tenant isolation of `Idempotency-Key`:** Tenant A and Tenant B using the same `Idempotency-Key` string remain completely isolated (`201` for each, zero cross-tenant sale replay).
5. **Backward compatibility without `Idempotency-Key`:** Requests omitting the header still succeed (`201`).

### Frontend Jest (`resources/pos/src/__tests__/phaseC1Batch4Checkout.test.js`)
1. **Submit lock prevents double-submit:** Clicking Submit twice rapidly in `CashPaymentModel` while `isSubmitting=true` fires only a single request and disables submit buttons.
2. **Checkout failure (`422` / `500` / network error) preserves cart/order state and resets loader:** `posCashPaymentAction` dispatches `setLoading(false)` on `.catch()`, displays error toast, does NOT call `setUpdateProducts([])`, and does NOT invoke `onSuccess` (keeping modal, discounts, taxes, shipping, notes, and split payments intact).
3. **Checkout success (`201`) sends `Idempotency-Key` header and clears cart/order state via `onSuccess`:** Verifies `Idempotency-Key` header is sent, `setUpdateProducts([])` and `onSuccess` run, and `setLoading(false)` is dispatched.
4. **Hold-list failure preserves cart and discounts; success clears cart:** Tests `addHoldList` returning `false` on error (cart & discounts preserved) vs `true` on 2xx (cart cleared).

---

## 5. Dependencies & Risks

- **Dependencies:** Relies on Laravel's configured `Cache` driver (`file`/`database`/`redis` in local/prod) supporting `Cache::lock()` and `Cache::put()`. Zero DB migrations required.
- **Risks & Mitigations:**
  - *Risk:* Reusing a stale `Idempotency-Key` after the cashier modifies the cart between a failed attempt and a retry could trigger `409` if payload changed. *Mitigation:* On failure (`422`/`500`), backend does **not** persist the key, and frontend clears `checkoutIdempotencyKeyRef` whenever cart/order payload changes or after 2xx success.
  - *Risk:* Changing `posCashPaymentAction` signature could affect other callers. *Mitigation:* All new parameters (`options = { idempotencyKey, onSuccess }`) are appended as optional trailing arguments with safe defaults, preserving 100% backward compatibility.
  - *Risk:* Live browser visual testing of POS checkout remains `NOT VERIFIED` until Chrome DevTools is unblocked; all behavior will be rigorously verified via PHPUnit + Jest + `npm run production`.

---

## 6. Verification Commands

1. **PHP Syntax Lint:** `php -l` on `SaleIdempotencyService.php`, `SaleAPIController.php`, `PhaseC1Batch4CheckoutTest.php`.
2. **Targeted Backend Tests:** `vendor/bin/phpunit tests/Feature/PhaseC1Batch4CheckoutTest.php` on disposable `stockmate_test_isolated`.
3. **Full Isolated PHPUnit Suite:** `vendor/bin/phpunit` on disposable `stockmate_test_isolated` (dropped post-run; expect `113/113` PASS).
4. **Frontend Jest Suite:** All tests in `resources/pos/src/__tests__/*.test.js` (expect `19/19` PASS).
5. **Frontend Production Build:** `npm run production` (exit code `0`).
6. **Safety Check:** `git status --short .env` empty; persistent DB, A1/A2/P0, frozen A3–A3.8, Phase B, and Batch 1–3 untouched.

---

**Status:** Plan complete. Stopping here and waiting for your review and explicit approval before starting **Batch 4 (C1.7 & C1.8)** implementation.
