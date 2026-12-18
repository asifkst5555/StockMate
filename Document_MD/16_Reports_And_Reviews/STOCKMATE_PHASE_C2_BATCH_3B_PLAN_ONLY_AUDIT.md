# STOCKMATE — C2 BATCH 3B FRONTEND RETURN WORKFLOWS
## CURRENT-SOURCE PLAN-ONLY AUDIT & IMPLEMENTATION PLAN

**Date:** 2026-11-25  
**Project:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Audit Mode:** Strictly Read-Only (Plan Only — Zero Code/Config/DB Modifications)  
**Target Scope:** Phase C2 Batch 3B (Frontend Sales Return & Purchase Return Workflows)  
**Baseline Compatibility:** Phase C1, C2 Batch 1, C2 Batch 2 (+ Expense delete microfix), and **C2 Batch 3A (Accepted & Frozen)**

---

## 1. Executive Summary & Audit Verdict

An independent, current-source inspection of `resources/pos/src/` and the accepted Batch 3A PHP backend contracts (`CreateSaleReturnRequest`, `UpdateSaleReturnRequest`, `CreatePurchaseReturnRequest`, `UpdatePurchaseReturnRequest`, `SaleReturnRepository`, `PurchaseReturnRepository`, `SaleReturnAPIController`, `PurchaseReturnAPIController`, `SaleItem`, `PurchaseItem`) shows that **C2 Batch 3B has critical active functional, validation, calculation, async-loading, and UI-backend contract defects**.

**Plan Verdict:** **FIXES REQUIRED BEFORE PRODUCTION RELEASE — AUTHORIZATION NEEDED FOR 3B-1 & 3B-2.**

Key conclusions:
1. **Batch 3A Backend Already Fixed Several Historical Items:** `PurchaseReturnItem.php` now outputs `'discount_value'` (fixing the historical `'discount_vale'` typo on existing return edits) and `SaleReturn::$rules` + form requests already validate `'note'` / `'notes'`, `status in:1,2`, `quantity gt:0`, and server-computed financial totals.
2. **Active Frontend–Backend Contract Mismatches Remain in Batch 3B:**
   - **Invalid Purchase Return Status (`Ordered = 3`):** `PurchaseReturnForm.js`, `CreatePurchaseReturn.js`, `EditPurchaseReturn.js`, and `EditPurchaseReturnForm.js` still import `saleStatusOptions` (which includes `{ id: 3, name: "status.filter.ordered.label" }`), triggering a guaranteed `422` from Batch 3A `CreatePurchaseReturnRequest` / `UpdatePurchaseReturnRequest` (`status in:1,2`).
   - **Zero-Quantity Return Lines Rejected `422`:** `CreateSaleReturn.js` (`L67`) and `editPurchaseReturnArray.js` (`L22`) initialize all original order items with `quantity: 0`, while `SaleReturnForm.js` (`L262`) and `PurchaseReturnForm.js` (`L224`) submit all `updateProducts` rows unmodified—failing Batch 3A `quantity gt:0` validation whenever a partial multi-line return leaves any item at `0`.
   - **Broken Purchase Return Warehouse Stock Display:** `PurchaseReturnForm.js` (`L323-331`) renders `<PurchaseReturnTable>` without passing `warehouseName`, causing `PurchaseTable.js` (`L113-121`) to resolve stock as `0`.
3. **Shared Calculation Bugs Impact Multiple Non-POS Forms:**
   - `calculateCartTotalTaxAmount()` (`calculation.js:44-57`) overwrites total order tax inside a loop by multiplying by the **last** item's `quantity`.
   - `calculateMainAmounts()` (`sharedMethod.js:186-208`) reads `inputValues.discount_value` instead of flat `inputValues.discount`, causing `ProductMainCalculation.js` to display `$0.00` discount and overstated order tax on `SaleReturnForm`, `PurchaseReturnForm`, `PurchaseForm`, and `TransferForm`.
   - **Zero C1 POS Regression Surface:** Exhaustive grep confirms `resources/pos/src/frontend/` (including `PosMainPage.js` and `CashPaymentModel.js`) has **zero callers** of `calculation.js`, `calculateMainAmounts`, `ProductTableBody`, `PurchaseTable`, `components/sales/ProductMainCalculation`, or `saleStatusOptions`.

---

## 2. Batch 3A Compatibility Review

### 2.1 Verified Already Fixed in Frozen Batch 3A Backend
- **`PurchaseReturnItem.php:135` (`discount_value`):** Existing purchase return items returned by `GET /purchases-return/{id}/edit` now expose `'discount_value'` (compatible with `editPurchaseReturnArray.js:19` during edit flows).
- **`SaleReturn` note/notes & financial rules (`CreateSaleReturnRequest.php:39-40`):** Both `'note'` and `'notes'` are accepted; `SaleReturn` financial totals (`grand_total`, `tax_amount`, item discounts/tax) are recalculated authoritatively server-side.
- **Purchase & Sale Return status rules (`CreatePurchaseReturnRequest.php:29`, `CreateSaleReturnRequest.php:29`):** Strictly `required|integer|in:1,2` (Received/Completed = `1`, Pending = `2`).
- **Purchase & Sale Return payment rules:**
  - `CreatePurchaseReturnRequest.php:30`: `payment_status` is `required|integer|in:1,2` (`PurchaseReturnForm.js:234` sends `2`).
  - `CreateSaleReturnRequest.php:30`: `payment_status` is `nullable|integer|in:1,2`; `SaleReturnRepository` preserves existing partial/paid amounts safely if `paid_amount` is `0`/omitted on non-PAID flows and rejects overpayments above `grand_total`.
- **Quota & Locking Enforcement:** Server rejects cumulative return quantities exceeding sold/received quantities (`422`), aggregates duplicate lines, and excludes self on update.

### 2.2 Frozen-Backend Boundary Observations (Keep Frozen in 3B Unless Explicitly Authorized)
1. **`PurchaseItem::prepareAttributes()` (`app/Models/PurchaseItem.php:131`):**
   - **Observation:** `PurchaseItem.php:131` still has `'discount_vale' => $this->discount_value,` (whereas only `PurchaseReturnItem.php` was fixed in Batch 3A).
   - **Impact on `CreatePurchaseReturn.js:55`:** When creating a purchase return from a Purchase (`GET /purchases/{id}`), `editPurchaseReturnArray.js:19` reads `product.discount_value`, which evaluates to `undefined`.
   - **Batch 3B Strategy (Zero Backend Touch):** Handle defensively in `editPurchaseReturnArray.js:19` via `Number(product.discount_value ?? product.discount_vale ?? 0)` without modifying `app/Models/PurchaseItem.php`.
2. **Cumulative Remaining Returnable Quantity on Original Sale / Purchase (`SaleItem.php:120-133`, `PurchaseItem.php:122-139`):**
   - **Observation:** `GET /sales/{id}` (`SaleAPIController::show`) and `GET /purchases/{id}` return `SaleItem` / `PurchaseItem` with original `quantity`, without a `returned_quantity` or `remaining_return_quantity` field.
   - **Impact:** `CreateSaleReturn.js:64` sets `sold_quantity: item.quantity`; client UI cannot warn ahead of submit when prior partial returns exist, relying on Batch 3A's `422` quota check.
   - **Batch 3B Strategy (Zero Backend Touch):** Keep frozen backend untouched; ensure `addSaleReturn` / `addPurchaseReturn` surface server `422` error toasts cleanly and do not wipe user form state on error. (If pre-populated remaining quantity in the UI is later desired, approve a tiny read-only micro-addition in `SaleItem`/`PurchaseItem` separately.)

---

## 3. Group A (`C2-B3-10`): Return Forms & Validation Findings

| ID | File & Lines | Confirmed Defect | Backend / UX Impact | Planned Fix |
|---|---|---|---|---|
| **A-01** | `PurchaseReturnForm.js:16, 208-214`<br>`CreatePurchaseReturn.js:13, 38`<br>`EditPurchaseReturn.js:13, 32`<br>`EditPurchaseReturnForm.js:13, 32` | All four files import `saleStatusOptions` (`constants/index.js:863-867`), which contains `{ id: 3, name: "status.filter.ordered.label" }`. | Selecting `Ordered (3)` submits `status: 3` -> Batch 3A `status in:1,2` returns **`422`**. | Replace `saleStatusOptions` with `saleReturnStatusOptions` (or new `purchaseReturnStatusOptions` `[{ id: 1, name: "status.filter.received.label" }, { id: 2, name: "status.filter.pending.label" }]`). Remove dead `status == 3` badge checks in `PurchaseReturn.js:154`, `SaleReturn.js:136`, `PurchaseReturnDetails.js:191-198`, `SaleReturnDetails.js:184-190`. |
| **A-02** | `SaleReturnForm.js:149-152, 262`<br>`CreateSaleReturn.js:67`<br>`PurchaseReturnForm.js:115-117, 224`<br>`editPurchaseReturnArray.js:22` | `handleValidation()` only checks `updateProducts.some((p) => p.quantity > 0)`. Both forms then submit the **entire** `updateProducts` array, including rows initialized with `quantity: 0` or rows edited to `<= 0`. | Leaving 1+ items at `0` on a multi-item Sale/Purchase sends `quantity: 0` -> Batch 3A `quantity gt:0` rejects entire request with **`422`**. Also fails to block negative/NaN row quantities if another row is `> 0`. | 1) Validate every row is finite & `>= 0` (and for Sale Returns `<= sold_quantity`), AND at least one row has `quantity > 0`.<br>2) In `prepareFormData` / `prepareData`, filter payload items to `Number(item.quantity) > 0` before POST/PUT.<br>3) Guard empty `products`/`warehouse`/`customer`/`supplier`. |
| **A-03** | `PurchaseReturnForm.js:323-331` | `<PurchaseReturnTable>` omits `warehouseName={purchaseValue?.warehouse_id?.label}` (compare `PurchaseForm.js:363`) and passes `purchaseItem={singlePurchase && singlePurchase.purchase_return_items}` which `PurchaseTable.js` ignores (`singleProduct.isEdit` branch checks `singleProduct.stocks` instead). | `PurchaseTable.js:113-121` compares `item.name === undefined` -> displays **`stock = 0`** on every Purchase Return line item, misleading operators creating/editing returns. | Pass `warehouseName` (resolved from `purchaseValue.warehouse_id?.label` or `warehouses` lookup when `warehouse_id` is scalar/missing label) and normalize `stocks`/warehouse filtering consistently in `PurchaseTable.js`. |
| **A-04** | `editPurchaseReturnArray.js:19` | Reads `product.discount_value`, whereas `PurchaseItem::prepareAttributes()` (`PurchaseItem.php:131`) returns `'discount_vale'` on `CreatePurchaseReturn`. | Item discounts from original Purchase become `undefined` -> silently dropped in UI calculations and payload on `CreatePurchaseReturn`. | Read `Number(product.discount_value ?? product.discount_vale ?? 0)` in `editPurchaseReturnArray.js:19`. |
| **A-05** | `EditPurchaseReturnForm.js:35-56`<br>`EditPurchaseReturn.js:35-56`<br>`PurchaseReturnForm.js:230-235` | `EditPurchaseReturnForm` and `EditPurchaseReturn` are near-duplicate wrappers omitting `purchase_id` in `itemsValue`; `PurchaseReturnForm.js:232` passes `status: prepareData.status_id.value ? ...` without guarding scalar vs ReactSelect object cleanly on `status_id`/`warehouse_id`/`supplier_id`. | If `status_id` or `warehouse_id` shape differs after partial state update, payload falls back unpredictably; `purchase_id: ''` on `CreatePurchaseReturn` is cast via middleware, while edit relies on Batch 3A preserving `$purchaseReturn->purchase_id`. | Preserve `purchase_id` in `EditPurchaseReturn`/`EditPurchaseReturnForm` if present (`purchaseReturn.attributes.purchase_id ?? null`), normalize helper extractors (`extractSelectValue`), and check `PurchaseReturn.js:138` translation key (`received` vs `completed` — verify locale keys, keep consistent with `saleReturnStatusOptions`). |
| **A-06** | `SaleReturnForm.js:265-272` | Hardcodes `paid_amount: 0`, `payment_type: null`, and omits `payment_status` in `prepareFormData`, while `SaleReturnForm` exposes no payment status/amount inputs. Also `L107-120` checks `singleSale.status_id === 1 ? Received : Pending` without handling missing `status_id`. | Editing an already `PAID` or `PARTIAL` Sale Return works only because Batch 3A protects existing `paid_amount` when `0`/omitted on non-PAID payloads, but operators have no way to set `payment_status` at creation or inspect payment fields accurately. Also `status_id` fallback in `SaleReturnForm.js:116-120` assumes `1` vs non-`1`. | Ensure explicit status normalization (`Number(statusId) === 1 ? Received : Pending`), preserve existing `payment_status`/`paid_amount` metadata when editing (or avoid overwriting payment attributes unexpectedly), and surface server validation errors on failure. (Keep new payment UI out unless requested, or strictly align payload fields with Batch 3A `CreateSaleReturnRequest`.) |
| **A-07** | `SaleReturnForm.js:49-50, 293-305`<br>`PurchaseReturnForm.js:125-150`<br>`preparePurchaseReturnArray.js:1-29` | In `PurchaseReturnForm.js`, `warehouse_id` ReactSelect has `isWarehouseDisable={true}` (`L283`); adding ad-hoc products via `ProductSearch` only works cleanly if warehouse stock is loaded and `preparePurchaseReturnArray` defaults `quantity: 1`. Need guard when submitting with invalid `discount`/`tax_rate`/`shipping` (e.g. `tax_rate > 100` or negative). | Submitting `tax_rate > 100` or negative fees causes client/server mismatch (`422` from `max:100` / `min:0`). | Enforce finite non-negative `discount`, `shipping`, and `0 <= tax_rate <= 100` in client `handleValidation()` for both `SaleReturnForm` and `PurchaseReturnForm`. |

---

## 4. Group B (`C2-B3-11`): Redux Actions & Async Loading Findings

| ID | File & Lines | Confirmed Defect | Impact | Planned Fix |
|---|---|---|---|---|
| **B-01** | `salesReturnAction.js:15-60, 62-91` | `fetchSalesReturn` (`L18-20`, `L48-50`, `L52-59`) and `fetchSaleReturn` (`L65-67`, `L79-81`, `L83-90`) dispatch `setLoading(true)` before the request and **only** dispatch `setLoading(false)` in `.then()`. Any error (`401`, `403`, `404`, `422`, `500`, network failure) enters `.catch()`, shows toast, and leaves `isLoading === true` forever. `addSaleReturn`, `editSaleReturn`, `deleteSaleReturn` swallow errors in `.catch()` (resolving `undefined`) so callers cannot tell success vs failure. | UI spinner / `TopProgressBar` / table skeleton stays stuck permanently on API failure; callers like `DeleteSaleReturn` cannot await failure vs success. | Dispatch `setLoading(false)` in both success and `.catch()` (or `try/finally`) when `isLoading` is enabled. For `addSaleReturn`, `editSaleReturn`, `deleteSaleReturn`, return boolean (`true` on success, `false` on error) or rethrow consistently + toggle `setSavingButton` / `isSaving` consistently where appropriate without breaking `ModelFooter` (`isSaving`). |
| **B-02** | `purchaseReturnAction.js:19-63, 65-94, 96-122, 124-149, 151-174` | All 5 thunks omit `return` / `await` on `apiConfig.get/post/put/delete(...)` (`L36, 71, 98, 127, 152`), returning `undefined` immediately from the thunk! Additionally, `fetchPurchasesReturn` (`L55-62`) and `fetchPurchaseReturn` (`L86-93`) omit `setLoading(false)` in `.catch()`. | 1) Dispatching any Purchase Return thunk cannot be `await`ed by callers (`DeletePurchaseReturn`, forms, Jest tests).<br>2) Failed list/detail fetches freeze `isLoading = true` indefinitely.<br>3) Errors are swallowed silently instead of returning `false`. | Add `async` + `return await apiConfig...` (or explicit `try { ... return true; } catch { ... return false; }`) to all 5 thunks, matching `posCashPaymentAction` pattern (`phaseC1Batch4Checkout.test.js:84+`). Always reset `setLoading(false)` in `.catch()` / `finally`. |

---

## 5. Group C (`C2-B3-12`): Calculation, Mutability & State Consistency Findings

| ID | File & Lines | Confirmed Defect | Numeric / Behavioral Example | Planned Fix |
|---|---|---|---|---|
| **C-01** | `resources/pos/src/shared/calculation/calculation.js:44-57` | `calculateCartTotalTaxAmount(carts, inputValue)` loops through `carts` and on **every** iteration overwrites `totalTax = (((+price - inputValue.discount) / 100) * +taxValue) * +cartItem.quantity;`. It multiplies the entire order-level tax by the **last** cart item's `quantity`! Contrast with `calculateCartTotalAmount` (`L67-73`) right below it: `(totalAmountAfterDiscount * taxRate) / 100` (never multiplied by `cartItem.quantity`). | Subtotal `$100`, Discount `$0`, Order Tax `10%`, last item qty `3` -> `calculateCartTotalTaxAmount` sends `tax_amount = 30.00` instead of `10.00` (while `grand_total` is `110.00` and server recomputes `10.00`). | Sum `sub_total` cleanly across valid cart items (`>= 0` fallback when empty), compute `totalAfterDiscount = Math.max(0, price - discount)` (or preserve existing `price - discount` semantics carefully), return `(totalAfterDiscount * taxRate) / 100` fixed to 2 decimals / float consistently without multiplying by `cartItem.quantity`. |
| **C-02** | `resources/pos/src/shared/sharedMethod.js:186-208` | `calculateMainAmounts(updateProducts, inputValues)` reads `inputValues.discount_value` instead of `inputValues.discount`, and ignores `inputValues.discount_type` differences across callers. Only `SalesForm.js` (`L234-240`) tracks `discount_type` + `discount_value` and syncs them into `saleValue.discount`; `SaleReturnForm`, `PurchaseReturnForm`, `PurchaseForm`, and `TransferForm` store the flat order discount only in `inputValues.discount`! | On `SaleReturnForm`, `PurchaseReturnForm`, `PurchaseForm`, `TransferForm`: user enters Discount `$10` -> `ProductMainCalculation.js:17` calls `calculateMainAmounts` -> shows **`Discount: $0.00`** and **`Order Tax`** calculated on full subtotal ignoring the `$10` discount, even while `Grand Total` row (`calculateCartTotalAmount`) subtracts `$10`! | Update `calculateMainAmounts(updateProducts, inputValues)` to support **both** schemas safely:<br>- When `inputValues.discount_type !== undefined` and `inputValues.discount_value !== undefined`, preserve percentage vs fixed computation for `SalesForm`.<br>- Otherwise (flat-discount forms: `SaleReturnForm`, `PurchaseReturnForm`, `PurchaseForm`, `TransferForm`), use `parseFloat(inputValues.discount) || 0`. |
| **C-03** | `resources/pos/src/shared/components/sales/ProductTableBody.js:48-50, 78, 116` | Direct React state mutations:<br>- `L78`: `quantity: item.quantity++ + 1` (SaleReturn increment)<br>- `L116`: `quantity: item.quantity-- - 1` (ALL callers decrement!)<br>- `L48-50`: `useEffect` mutates `singleProduct.sub_total = Number(subTotalCount(singleProduct));` directly on the prop object.<br>- Also `L140-155`: empty string becomes `Number("") === 0` cleanly, but manual typing and `+` button differ when `sold_quantity` is non-integer/fractional or prior returns exist. | Increment/decrement in StrictMode or rapid clicks double-mutates `item.quantity` in place, breaking React shallow diffing, `sub_total` re-calculation, and undo/edit state integrity. Note `L88-103` (normal sale increment) already uses immutable `const newQuantity = item.quantity + 1`. | Replace all `item.quantity++` / `item.quantity--` with immutable `Number(item.quantity) + 1` / `Math.max(0, Number(item.quantity) - 1)`, eliminate direct mutation of `singleProduct.sub_total` outside state setter (derive via pure helper or update immutably if needed), and guard `sold_quantity` check cleanly. |
| **C-04** | `resources/pos/src/shared/components/purchase/PurchaseTable.js:67, 81, 113-121, 151-162, 196` | 1) In-place mutations: `item.quantity++ + 1` (`L67`) and `item.quantity > 0.0 && item.quantity-- - 1` (`L81`, which also returns `false` when `quantity === 0`!).<br>2) `L113-121`: `useEffect` mutates `singleProduct.stock` directly and breaks when `warehouseName` is omitted (`PurchaseReturnForm`).<br>3) `L151-162`: when `singleProduct.isEdit` is true, renders `singleProduct.stocks` across **all** warehouses instead of filtering to the active warehouse!<br>4) Minor `className="px-4 px-4"` at `L196`. | Wrong/boolean `quantity` on decrement edge-case, mutated props, wrong stock badge across warehouses on edit, `stock = 0` on `PurchaseReturnForm`. | Use immutable `Number(item.quantity) + 1` and `Math.max(0, Number(item.quantity) - 1)` (minimum `0` in return mode, `1` or `0` safely), derive displayed stock immutably by `warehouseName` / `warehouse_id` in both create & edit modes without prop mutation. |

---

## 6. Shared Caller Impact & C1 POS Regression Isolation Analysis

Every caller of modified shared modules across `resources/pos/src/` was mapped via `grep`:

| Shared Symbol / File | All Callers Found in Codebase | Expected Behavior Impact | C1 / Cross-Module Regression Risk |
|---|---|---|---|
| `calculation.js`: `calculateCartTotalTaxAmount` | 1. `SaleReturnForm.js:258`<br>2. `PurchaseReturnForm.js:223`<br>3. `SalesForm.js:371`<br>4. `PurchaseForm.js:223`<br>5. `TransferForm.js:222`<br>6. `QuotationForm.js:195`<br>**(`src/frontend/` POS: 0 callers)** | Fixes broken `* cartItem.quantity` multiplication on `tax_amount` payload sent by all 6 back-office forms so `tax_amount` matches `grand_total` tax in `calculateCartTotalAmount` (`(subTotal - discount) * tax_rate / 100`). | **Low / Positive Fix.** Previously sent inflated `tax_amount` when last line item qty > 1 on `Sales`, `Purchases`, `Transfers`, `Quotations`, and `Returns`. **POS checkout untouched (0 callers).** |
| `sharedMethod.js`: `calculateMainAmounts` | 1. `components/sales/ProductMainCalculation.js:17` *(rendered by `SalesForm`, `SaleReturnForm`, `PurchaseReturnForm`, `PurchaseForm`, `TransferForm`)*<br>2. `SalesForm.js:234` | Preserves exact `discount_type` / `discount_value` logic when `discount_type` is defined (`SalesForm`), while falling back to `inputValues.discount` for flat-discount forms (`SaleReturnForm`, `PurchaseReturnForm`, `PurchaseForm`, `TransferForm`). Note `quotations/ProductMainCalculation.js` already computes `(sum - inputValues.discount) * tax_rate / 100` directly and does not call `calculateMainAmounts`. | **Low if branched explicitly on `discount_type` presence.** Must test both `SalesForm` (`discount_type` 1% / 2 fixed) AND flat `discount` forms in Jest. **POS checkout untouched (0 callers).** |
| `ProductTableBody.js` (`ProductRowTable`) | 1. `SaleReturnForm.js:392`<br>2. `SalesForm.js:455`<br>3. `QuotationForm.js` | Removing `item.quantity-- - 1` (`L116`) & `item.quantity++ + 1` (`L78`) and avoiding direct prop mutation preserves exact UX for `SalesForm` and `QuotationForm` while fixing state corruption and React StrictMode bugs. | **Low–Medium** (shared table used in back-office Sales & Quotations). Requires explicit check on `SalesForm` min qty (`1` for sales vs `0` allowed during editing for return lines). **POS checkout untouched.** |
| `PurchaseTable.js` | 1. `PurchaseReturnForm.js:323`<br>2. `PurchaseForm.js:355` | Immutable +/- qty (`Math.max`), warehouse-scoped stock display in edit & return modes (`warehouseName` passed from `PurchaseReturnForm`). Also ensure `PurchaseForm` decrement keeps `>= 1` vs `PurchaseReturnForm` allowing `>= 0` (since partial return can zero an item!). | **Low–Medium** (shared with `PurchaseForm`). Must verify `PurchaseForm` add/edit stock & qty +/- still behave identically. |
| `DeleteModel.js` | Used by `DeleteSaleReturn.js`, `DeletePurchaseReturn.js`, and 20+ other delete modals (`DeleteTax.jsx`, `DeleteExpense.js`, etc.) | Add optional `isDeleting = false` (or `disabled`) prop to `DeleteModel.js` defaulting to `false`: disables confirm/cancel + Escape handling during in-flight async delete. Zero signature break for all existing callers. | **Minimal.** Existing modals not passing `isDeleting` behave 100% identically. |
| `saleStatusOptions` | Keep `saleStatusOptions` (`id: 1,2,3`) untouched for `EditSale.js` / `SalesForm.js`. Stop using it in `PurchaseReturn*`. | `PurchaseReturn*` uses `saleReturnStatusOptions` (or equivalent 2-option constant `[1, 2]`). | **Zero risk** to `SalesForm` / `EditSale`. |

**Explicit C1 POS Checkout Confirmation:**
- Searched `resources/pos/src/frontend/` for `calculateMainAmounts`, `calculateCartTotalTaxAmount`, `calculateCartTotalAmount`, `PurchaseTable`, `ProductTableBody`, `ProductRowTable`, `ProductMainCalculation`, `saleStatusOptions` -> **0 matches**. C1 POS cart & `CashPaymentModel.js` have completely separate calculation logic and submit guards (`isSubmitting` tested in `phaseC1Batch4Checkout.test.js`).

---

## 7. Group D (`C2-B3-13`): Delete Modal Async Handling Findings

| ID | File & Lines | Confirmed Defect | Impact | Planned Fix |
|---|---|---|---|---|
| **D-01** | `DeleteSaleReturn.js:10-13`<br>`DeletePurchaseReturn.js:10-13`<br>`DeleteModel.js:6-41` | 1) `DeleteSaleReturn.deleteSaleClick` executes `deleteSaleReturn(onDelete.id); onClickDeleteModel(false);` synchronously.<br>2) `DeletePurchaseReturn.deleteClick` executes `deletePurchaseReturn(onDelete.id); onClickDeleteModel(false);` synchronously.<br>3) `DeleteModel` renders `<SweetAlert>` with no `isDeleting` / in-flight lock, allowing duplicate clicks or Escape dismissal mid-request and immediately closing the confirmation modal even if Batch 3A returns **`422`** (e.g., deleting a Received return whose reversal would drive warehouse stock negative, or deleting a failed network request). | Modal disappears immediately claiming/implying completion before server responds, or closes while a `422` failure toast is shown behind it; double-click can fire duplicate `DELETE` requests. | 1) Add local `const [isDeleting, setIsDeleting] = useState(false);` in `DeleteSaleReturn` and `DeletePurchaseReturn` (guarded against double invoke).<br>2) Make `deleteSaleClick` / `deleteClick` `async`: `await` the return value of `deleteSaleReturn(id)` / `deletePurchaseReturn(id)`, keep modal open (or reset `isDeleting = false`) if `ok === false`, and call `onClickDeleteModel(false)` **only** when `ok === true`.<br>3) Pass optional `isDeleting` to `DeleteModel.js` to block confirm/Escape while in-flight. |

---

## 8. Recommended Small Implementation Sub-Batches

To preserve stability across shared components and isolate test verification, implement Batch 3B in three small, sequential sub-batches:

### Sub-Batch 3B-1: Shared Calculation, Redux Async & Delete Modal Safety
**Files:**
- `resources/pos/src/shared/calculation/calculation.js`
- `resources/pos/src/shared/sharedMethod.js`
- `resources/pos/src/store/action/salesReturnAction.js`
- `resources/pos/src/store/action/purchaseReturnAction.js`
- `resources/pos/src/shared/action-buttons/DeleteModel.js`
- `resources/pos/src/components/saleReturn/DeleteSaleReturn.js`
- `resources/pos/src/components/purchaseReturn/DeletePurchaseReturn.js`

**Goal:** Fix order tax & flat discount UI/payload calculations cleanly without breaking `SalesForm` percentage discounts; fix `setLoading(false)` in all error paths and return boolean outcomes from return thunks; make delete confirmation await server result safely.

### Sub-Batch 3B-2: Return Forms, Status Options, Zero-Qty Filtering, Warehouse Stock & Immutable Table State
**Files:**
- `resources/pos/src/shared/components/sales/ProductTableBody.js`
- `resources/pos/src/shared/components/purchase/PurchaseTable.js`
- `resources/pos/src/components/purchaseReturn/editPurchaseReturnArray.js`
- `resources/pos/src/components/purchaseReturn/PurchaseReturnForm.js`
- `resources/pos/src/components/purchaseReturn/CreatePurchaseReturn.js`
- `resources/pos/src/components/purchaseReturn/EditPurchaseReturn.js`
- `resources/pos/src/components/purchaseReturn/EditPurchaseReturnForm.js`
- `resources/pos/src/components/purchaseReturn/PurchaseReturn.js`
- `resources/pos/src/components/purchaseReturn/PurchaseReturnDetails.js`
- `resources/pos/src/components/saleReturn/SaleReturnForm.js`
- `resources/pos/src/components/saleReturn/SaleReturn.js`
- `resources/pos/src/components/saleReturn/SaleReturnDetails.js`

**Goal:** Eliminate invalid `status = 3` (`Ordered`) option across Purchase Return UI; filter `quantity === 0` rows before submit while validating `>= 0` and at least 1 `> 0`; pass `warehouseName` & handle warehouse stock safely in `PurchaseTable`; add `discount_value ?? discount_vale` defensive fallback; fix `item.quantity++`/`--` and prop mutations in both shared tables; enforce `0..100` tax rate & non-negative shipping/discount client guards.

### Sub-Batch 3B-3: Jest Test Suite, Production Build & Disposable-DB Live Browser QA
**Files:**
- New Jest suite: `resources/pos/src/__tests__/phaseC2Batch3BReturnsUi.test.js`

**Goal:** Add full automated Jest coverage for all 3B-1 & 3B-2 fixes, re-run all existing Jest suites (`phaseBBarcodeUi`, `phaseC1Batch2Exports`, `phaseC1Batch4Checkout`), compile production assets (`npm run production`), and run isolated Chrome browser QA against a **disposable test database only**.

---

## 9. Verification Plan — Automated Jest Unit & Integration Tests

Existing Jest test infrastructure uses `@testing-library/react` (`^12.1.2`), `@testing-library/jest-dom`, Redux `createStore`, and mocked `apiConfig` (pattern verified in `phaseBBarcodeUi.test.js`, `phaseC1Batch2Exports.test.js`, `phaseC1Batch4Checkout.test.js`).

Create `resources/pos/src/__tests__/phaseC2Batch3BReturnsUi.test.js` covering:
1. **`calculateCartTotalTaxAmount` (`calculation.js`):**
   - Multi-item cart with `quantity > 1` on last item (`qty=3`, `sub_total=100`, `discount=20`, `tax_rate=10`): asserts `calculateCartTotalTaxAmount` returns `8.00` (not `24.00`), matching `(calculateCartTotalAmount - shipping - (subTotal - discount))`.
2. **`calculateMainAmounts` (`sharedMethod.js`):**
   - Flat-discount mode (`SaleReturnForm`, `PurchaseReturnForm`, `PurchaseForm`, `TransferForm` — no `discount_type` key, `discount: "15.00"`, `tax_rate: "10"`): asserts `discountAmount === 15` and `taxCal` equals `((subTotal - 15) * 10) / 100`.
   - `SalesForm` percentage & fixed discount mode (`discount_type: 1, discount_value: 10`): asserts backward compatibility for `SalesForm`.
3. **`ProductTableBody` & `PurchaseTable` immutability and warehouse stock:**
   - `+` and `-` quantity clicks produce updated quantities without mutating original state objects, floor safely at `0` (for return mode) or `1` (normal mode), and display matched warehouse stock when `warehouseName` is passed.
4. **`editPurchaseReturnArray` compatibility:**
   - Handles both Batch 3A `'discount_value'` (edit path) and `PurchaseItem`'s `'discount_vale'` (create-from-purchase path) cleanly without `NaN` / `undefined`.
5. **Redux Thunks (`salesReturnAction` & `purchaseReturnAction`):**
   - `fetchSalesReturn`, `fetchSaleReturn`, `fetchPurchasesReturn`, `fetchPurchaseReturn` dispatch `setLoading(false)` even when `apiConfig.get` rejects (`422` / `500` / network error).
   - `addPurchaseReturn`, `editPurchaseReturn`, `deletePurchaseReturn`, `addSaleReturn`, `editSaleReturn`, `deleteSaleReturn` return awaitable promises resolving `true` on success and `false` on rejected API calls while dispatching error toast.
6. **Delete Confirmation Modals (`DeleteSaleReturn` & `DeletePurchaseReturn`):**
   - When delete action resolves `false` (`422`), `onClickDeleteModel(false)` is **not** called and button re-enables.
   - When delete action resolves `true`, `onClickDeleteModel(false)` is called once; double-clicks while in-flight trigger only one API call.
7. **Form Validation & Status Options (`PurchaseReturnForm` & `SaleReturnForm`):**
   - `PurchaseReturnForm` status dropdown offers **only** `Received (1)` and `Pending (2)` (never `Ordered (3)`).
   - Multi-item return with 1st item `qty = 2` and 2nd item `qty = 0` passes validation and submits **only** the `qty = 2` item (`sale_return_items` / `purchase_return_items` length `1`).
   - All-zero return (`qty = 0` on all rows) fails validation and prevents submission.
8. **Regression Runs (Mandatory):**
   - Re-run `phaseBBarcodeUi.test.js`, `phaseC1Batch2Exports.test.js`, and `phaseC1Batch4Checkout.test.js` (`react-scripts test --watchAll=false`).
   - Re-run existing PHPUnit suite (`PhaseC2Batch3ReturnsIntegrityTest` etc.) against disposable test DB to confirm zero backend drift.

---

## 10. Verification Plan — Local Disposable-DB Browser QA

> **DB Safety Rule:** Run ONLY against an isolated disposable test database (e.g., cloned/seeded test schema) with a locally built bundle (`npm run production`). **NEVER** point QA at the original/live DB or `https://stockmate.pnextmedia.com`.

1. **Purchase Return Create & Edit (From Purchase):**
   - Navigate to `/app/user/purchases`, trigger Create Purchase Return on a multi-item Received Purchase with an item discount.
   - Verify Status dropdown shows only `Received` and `Pending` (no `Ordered`).
   - Verify item warehouse stock reflects the active warehouse (`!= 0` when stock exists).
   - Leave one item at `qty = 0`, set another item `qty = 1`, set flat `discount` and `tax_rate`, check UI `Order Tax`, `Discount`, and `Grand Total` in `ProductMainCalculation` match payload & server response.
   - Submit Pending (`2`) -> verify `201`, no stock movement; edit `/app/user/purchase-return/edit/:id` to Received (`1`) -> verify stock decreases once.
2. **Sale Return Create & Edit (From Sale):**
   - Navigate to `/app/user/sales`, trigger Create Sale Return on a multi-item Completed Sale.
   - Enter partial quantity on 1 item, leave other item at `0`, set flat order `discount` + `tax_rate`, confirm `ProductMainCalculation` & `tax_amount` agree.
   - Submit Pending (`2`), then edit to Received (`1`) -> verify stock increases once and `SaleReturnDetails` shows accurate status and totals.
3. **Delete Modal Failure (`422`) vs Success:**
   - Attempt to delete a Received Sale Return after selling stock below returned qty (so backend returns `422`).
   - Verify SweetAlert error toast appears and confirmation modal does not silently close with a false success state; retry/delete an eligible Pending return and confirm modal closes cleanly after `200` and list updates without frozen top progress bar.
4. **Error-State Loader Recovery (`403`/`500` Simulation):**
   - Intercept/fail return fetch once in DevTools / QA route -> verify `TopProgressBar` / spinner clears cleanly and app remains interactive.
5. **Cross-Caller Smoke Checks:**
   - Open `SalesForm` (create sale with percentage discount + multi-qty order tax), `PurchaseForm`, `TransferForm`, and POS Checkout (`/app/user/pos`) -> confirm totals, payment, and checkout work with zero regressions.

---

## 11. Out-of-Scope Items Preserved

- No changes to frozen **C1**, **C2 Batch 1**, **C2 Batch 2**, or **C2 Batch 3A** PHP backend files (`SaleReturnRepository`, `PurchaseReturnRepository`, `SaleReturn`, `PurchaseReturn`, `PurchaseReturnItem`, `Create*Request`, `Update*Request`, controllers, routes, migrations).
- `PurchaseItem.php:131` `'discount_vale'` typo stays untouched unless separately authorized; `editPurchaseReturnArray.js` compensates safely client-side.
- Remaining returnable quantity exposure on `GET /sales/{id}` / `GET /purchases/{id}` (`SaleItem` / `PurchaseItem`) is out of Batch 3B frontend-only scope; client surfaces Batch 3A `422` messages cleanly without losing form edits.

---

## 12. Audit Restrictions & Safety Confirmations

Confirmed complied with throughout this audit:
- **Zero code, test, config, or `.env` files edited** during this audit (`STOCKMATE_PHASE_C2_BATCH_3B_PLAN_ONLY_AUDIT.md` is the sole new artifact).
- **Zero package installations or dependency changes** (`package.json`, `composer.json` untouched).
- **Zero database queries, migrations, seeds, or mutating commands executed** against any database; historical row `stock_movements.id=3234` untouched.
- **Zero Git operations** (no commits, checkouts, branches, or pushes).
- **Zero payment gateway changes and zero production access** (`https://stockmate.pnextmedia.com` untouched).
