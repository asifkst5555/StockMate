# StockMate H10.5.2.2-D13 — POS Null Tax Calculation Root Cause Audit

**Date:** 2026-12-07
**Worktree:** `/Users/macminim4/Projects/Stock_Mate_H10_5_2_2_D8_Verify`
**Mode:** Strictly Read-Only Investigation (no code, dependencies, build, or DB modified)
**Final Verdict:** **`ROOT CAUSE CONFIRMED — READY FOR FIX`**

---

## 1. Confirmed Root Cause & Exact Source Lines

- **File:** `resources/pos/src/frontend/shared/SharedMethod.js`
- **Functions:** `calculateTax` (`lines 13–21`) and `calculateProductCost` (`lines 24–29`):
  ```js
  // lines 13-21
  export const calculateTax = ( totalCost, finalCount ) => {
      if ( totalCost.tax_type == '2' || totalCost.tax_type == 2 ) {
          totalCost = +finalCount
      } else if ( totalCost.tax_type == 1 ) {
          let exclusiveTax = totalCost.tax_type == '1' || totalCost.tax_type == 1 ? parseFloat( finalCount ).toFixed( 2 ) * Number( totalCost.tax_value ) / Number( 100 ) : 0;
          totalCost = ( +finalCount + ( exclusiveTax ) );
      }
      return totalCost;
  };

  // lines 24-29
  export const calculateProductCost = ( product ) => {
      let finalCount = 0;
      finalCount = calculateDiscount( product );
      finalCount = calculateTax( product, finalCount );
      return +finalCount;
  };
  ```
- **Why `NULL` Produces `NaN`:**
  1. `calculateDiscount(product)` returns the numeric discounted price (`finalCount = 100` for `$100` with `0` discount).
  2. `calculateTax(product, 100)` only handles `tax_type == 2` and `tax_type == 1`.
  3. When `product.tax_type` is `null` or `undefined`, **neither** branch runs, so `calculateTax` returns the `totalCost` **parameter object** (`product`) instead of `+finalCount`.
  4. `calculateProductCost` then executes `return +finalCount;` on that object -> `+{...}` evaluates to **`NaN`**.

---

## 2. Business Rule Confirmation (Null Means Zero Tax, Not Type 1 or 2)

Confirmed across both backend and frontend:
- **Backend (`app/Repositories/SaleRepository.php:393-398`, `QuotationRepository.php:173-178`, `HoldRepository.php:183-188`):** Only `Sale::EXCLUSIVE` (`1`) and `Sale::INCLUSIVE` (`2`) apply tax; `null` applies `0` tax.
- **Frontend (`resources/pos/src/frontend/shared/PosMultiPriceHelpers.js:78-85` `computeTaxAmount`, `PrepareCartArray.js:11-19` `taxAmount`):** Explicitly return `0` tax when `taxType` is `null`/`undefined`.

---

## 3. Calculation Examples (`net_unit_cost = 100`, `discount_value = 0`, `tax_value = 10`)

| `tax_type` | Expected Unit Price | Actual Unit Price (Before Fix) |
|---|---:|---|
| `1` / `'1'` (Exclusive) | `110` | `110` (PASS) |
| `2` / `'2'` (Inclusive) | `100` | `100` (PASS) |
| `null` / `undefined` | `100` (`0` tax) | **`NaN`** (`calculateTax` returns object, `+obj === NaN`) |

---

## 4. Shared-Module Impact

`calculateProductCost` is called across **8 production modules** (in addition to Jest):
- `resources/pos/src/frontend/components/cart-product/ProductCartList.js:164` (`$ NaN` unit price & line subtotal)
- `resources/pos/src/frontend/components/PosMainPage.js:148` (`$ NaN` cart total & quantity updates)
- `resources/pos/src/frontend/shared/ProductDetailsModel.js:209, 220`
- `resources/pos/src/frontend/components/printModal/PrintData.js:229, 230, 238`
- `resources/pos/src/frontend/components/paymentSlipModal/SalePaymentSlipModal.js:192, 193, 201`
- `resources/pos/src/frontend/components/paymentSlipModal/PaymentSlipModal.js:203, 204, 212`
- `resources/pos/src/components/sales/PrintDataSales.js:214, 215, 223`
- `resources/pos/src/components/customerDisplay/customerDisplay.js:136, 151`

---

## 5. Minimal Proposed Fix, Tests & Risk Assessment

- **Minimal Fix (`resources/pos/src/frontend/shared/SharedMethod.js:13-21`):**
  ```js
  export const calculateTax = ( totalCost, finalCount ) => {
      if ( totalCost.tax_type == '2' || totalCost.tax_type == 2 ) {
          return +finalCount;
      } else if ( totalCost.tax_type == '1' || totalCost.tax_type == 1 ) {
          let exclusiveTax = parseFloat( finalCount ).toFixed( 2 ) * Number( totalCost.tax_value ) / Number( 100 );
          return ( +finalCount + ( exclusiveTax ) );
      }
      return +finalCount;
  };
  ```
- **Regression Tests Required:**
  1. Jest unit tests for `calculateTax` & `calculateProductCost` with `tax_type = null`, `undefined`, `1`, `'1'`, `2`, `'2'` (with and without `order_tax` / discounts).
  2. Rebuild `npm run prod` and re-run Chrome POS regression verifying `D12 Null Tax Widget` (`$100.00` unit/subtotal), `D12 Exclusive Tax Widget` (`$110.00`), `D12 Inclusive Tax Widget` (`$100.00`), and combined cart total (`$520.00` or `$310.00`).
- **Risk Assessment:** Very Low — returns `+finalCount` in the fallback path without altering `tax_type = 1` or `2` math or converting `null` into `1` or `2`.
