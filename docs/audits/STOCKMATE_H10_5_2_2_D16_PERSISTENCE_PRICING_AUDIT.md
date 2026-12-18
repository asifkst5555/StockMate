# StockMate H10.5.2.2-D16 — POS Hold/Sale Persistence & Pricing Compatibility Audit

**Date:** 2026-12-07
**Worktree:** `/Users/macminim4/Projects/Stock_Mate_H10_5_2_2_D8_Verify` (`verify/h10-5-2-2-d8-post-merge`)
**Base Commit (`main`):** `23dc1e15d8c1e457781c8cc4bd919c3c7336a045`
**Mode:** Strictly Read-Only Audit (D12–D14 changes preserved; no source, migration, DB, `.env`, or dependency changes)
**Final Verdict:** **`READY FOR CONTROLLED FIX`**

---

## 1. Confirmed Root Causes & Exact Source Locations

### 1.1 Hold & Sale Persistence (`tax_type = NULL` SQL Constraint Violation)
- **Root Cause:** Model validation rules already allow `tax_type` to be `nullable|numeric`, and backend calculation methods already treat `null` as zero tax (`0` tax amount), **but** the database columns `hold_items.tax_type`, `sale_items.tax_type`, and `quotation_items.tax_type` were created as `INT NOT NULL` (`Default: null`). When D12 (`PrepareCartArray.js:35`) preserved `tax_type: null` for null-tax products, `POST /api/holds` (and `POST /api/sales`) passed `tax_type = null` to `save()`, triggering `SQLSTATE[23000]: Integrity constraint violation: 1048 Column 'tax_type' cannot be null`.
- **Exact Source & Schema Locations:**
  - `database/migrations/2022_11_08_051309_create_hold_items_table.php:28` — `$table->integer('tax_type');` (`NOT NULL`)
  - `database/migrations/2022_03_08_055549_creat_sale_items_table.php:28` — `$table->integer('tax_type');` (`NOT NULL`)
  - `database/migrations/2022_09_15_053604_create_quotation_items_table.php:28` — `$table->integer('tax_type');` (`NOT NULL`)
  - `app/Models/HoldItem.php:81`, `app/Models/SaleItem.php:93`, `app/Models/QuotationItem.php:80` — `'tax_type' => 'nullable|numeric'`
  - `app/Repositories/HoldRepository.php:183-190`, `app/Repositories/SaleRepository.php:393-400`, `app/Repositories/QuotationRepository.php:173-180` — only branch on `Sale::EXCLUSIVE` (`1`) and `Sale::INCLUSIVE` (`2`), leaving `$perItemTaxAmount = 0` for `null`
  - `resources/pos/src/frontend/components/holdListModal/HoldListModal.js:80` — `tax_type: Number(items.tax_type)` coerces `null` to `0` on restore instead of preserving `null`

### 1.2 One-Cent Rounding Discrepancy (`$25.50 × 1.05 × 2`)
- **Root Cause:** Premature `.toFixed(2)` rounding on unit price in `PosMainPage.js` before multiplying by `quantity`.
- **Exact Reproduction (`$25.50`, `tax_type = 1`, `tax_value = 5`, `quantity = 2`):**
  1. `SharedMethod.js:24-29` (`calculateProductCost`) returns exact `26.775`.
  2. `ProductCartList.js:164-165` computes `itemSubtotal = itemPrice * singleProduct.quantity` = `26.775 * 2` = **`53.55`** (`$ 53.55`).
  3. `PosMainPage.js:146-149` computes `calculateProductCost(updateQty).toFixed(2) * updateQty.quantity`: in IEEE-754 float, `(26.775).toFixed(2)` evaluates to `"26.77"`, and `"26.77" * 2` = **`53.54`** (`$ 53.54`).
  4. Backend `SaleRepository.php:394, 404` & `HoldRepository.php:184, 194` compute `((25.50 * 5) / 100) * 2 = 2.55` -> `(25.50 + 1.275) * 2` = **`53.55`**.
  - Thus, `ProductCartList.js` and the backend both produce `53.55`, while `PosMainPage.js:148` diverges by `-0.01`.

### 1.3 Product Edit Modal (`ProductDetailsModel.js`) Defaulting `NULL` to `Inclusive (2)`
- **Root Cause:** Broken chained ternary with an always-truthy object literal `{ value: 2, ... }` in both `useEffect` and `useState`, plus unconditional `Number(taxType.value)` on save.
- **Exact Locations (`resources/pos/src/frontend/shared/ProductDetailsModel.js`):**
  - `lines 63-69` (`useEffect`) and `lines 127-135` (`useState`): `product.tax_type == 1 ? { value: 1, ... } : { value: 2, ... } || product.tax_type == 2 ? ... : ...` — because `{ value: 2, ... }` is truthy, `null` always resolves to `{ value: 2, label: "Inclusive" }` and the `||` branch is dead code.
  - `line 87` (`handleValidation`): `taxType.value === '1'` assumes `taxType` is non-null.
  - `line 216` (`onSaveDetailModal`): `newProduct.tax_type = Number(taxType.value);` overwrites `null` with `2` on save.

### 1.4 Legacy POS Jest Failures (`posRedesignPhaseD2`, `posRedesignPhaseD2_2`, `posRedesignPhaseD2_9`)
- **Root Cause:** Outdated test mocks and stale theme color assertion — **not** a missing `redux-thunk` dependency and **not** an application regression.
- **Exact Findings:**
  - `package.json:78` has `"redux-thunk": "^2.4.1"`, and all 3 test files configure `applyMiddleware(thunk)`.
  - `posRedesignPhaseD2.test.js:193`: `TypeError: Cannot read properties of undefined (reading 'then')` from an outdated/missing action mock returning `undefined` instead of a Promise.
  - `posRedesignPhaseD2_2.test.js:186, 246, 269`: `Actions must be plain objects. Instead, the actual type was: 'undefined'` — an action creator mock returns `undefined` rather than a plain object or thunk function.
  - `posRedesignPhaseD2_9.test.js:54`: `posSelectStyles.option(..., { isSelected: true }).backgroundColor` expected `"#ff6b00"` but received `"#FFEDD5"` after a later orange theme update.

---

## 2. Current Database Constraints & Policy Decisions

| Table | Column | Current Schema | Model `$rules` | Should `NULL` Remain `NULL`? |
|---|---|---|---|---|
| `products` | `tax_type` | `INT NULL` | `nullable` | Yes (`NULL` = zero tax) |
| `hold_items` | `tax_type` | `INT NOT NULL` | `nullable\|numeric` | **Yes** — align schema to `INT NULL` |
| `sale_items` | `tax_type` | `INT NOT NULL` | `nullable\|numeric` | **Yes** — align schema to `INT NULL` |
| `quotation_items` | `tax_type` | `INT NOT NULL` | `nullable\|numeric` | **Yes** — align schema to `INT NULL` |

- **Why `NULL` must remain `NULL` (not normalized to `1` or `2`):** Products can have `order_tax = 10` with `tax_type = NULL` (observed in D15 `D15 Null Tax Widget`). Normalizing `tax_type = NULL` to `1` (`Exclusive`) would erroneously charge `10%` tax in `HoldRepository`/`SaleRepository`. Zero-tax representation (`tax_type = NULL` -> `$perItemTaxAmount = 0`) is already established in `HoldRepository`, `SaleRepository`, `QuotationRepository`, `PrepareCartArray.js`, and `SharedMethod.js`.

---

## 3. Recommended Minimal Fixes

1. **Database Migration (Single Idempotent Additive Migration):**
   - Alter `hold_items.tax_type`, `sale_items.tax_type`, and `quotation_items.tax_type` to `INT NULL` (guarded with `DB::getDriverName() === 'mysql'` like `2026_11_29_200000_make_product_optional_columns_nullable.php`, with `Schema::hasTable` / `Schema::hasColumn` checks).
2. **Hold Restore (`resources/pos/src/frontend/components/holdListModal/HoldListModal.js:80`):**
   - Change `tax_type: Number(items.tax_type)` to:
     `tax_type: items.tax_type !== null && items.tax_type !== undefined ? Number(items.tax_type) : null,`
3. **Cart Subtotal Rounding (`resources/pos/src/frontend/components/PosMainPage.js:146-149`):**
   - **Rounding Policy Recommendation:** Multiply unrounded unit cost by `quantity` per line item, and round to 2 decimal places at the line-subtotal / cart-subtotal / grand-total boundary (matching `ProductCartList.js:165` and backend `SaleRepository.php:404` / `HoldRepository.php:194`).
   - Change `PosMainPage.js:148` from `calculateProductCost(updateQty).toFixed(2) * updateQty.quantity` to `Number((calculateProductCost(updateQty) * updateQty.quantity).toFixed(2))` (and ensure `ProductCartList.js:165` / `subTotal` sum cleanly without float drift).
4. **Product Edit Modal (`resources/pos/src/frontend/shared/ProductDetailsModel.js`):**
   - Fix `useEffect` (`lines 63-69`) and `useState` (`lines 127-135`) to return `null` when `product.tax_type` is `null`/`undefined` (only mapping `1` -> Exclusive and `2` -> Inclusive).
   - Guard `handleValidation` (`line 87`: `taxType?.value`) and `onSaveDetailModal` (`line 216`: `newProduct.tax_type = taxType?.value ? Number(taxType.value) : null;`), and make the Tax Type `ReactSelect` `isClearable` or preserve `null` when untouched.

---

## 4. Migration Risks & Backward Compatibility

- **Migration Risks:** Low. Converting `INT NOT NULL` -> `INT NULL` is metadata-only/online in MySQL 8 (`ALGORITHM=INSTANT`/`INPLACE` depending on row format) and does not rewrite existing non-null `1`/`2` rows.
- **Down Migration:** Before reverting to `NOT NULL`, any `NULL` rows would need `UPDATE ... SET tax_type = 1 WHERE tax_type IS NULL AND tax_amount = 0` (or similar), or omit destructive down-conversion if unsafe.
- **Backward Compatibility:** Existing `sale_items`, `hold_items`, and `quotation_items` rows (`1` or `2`), receipts (`PaymentSlipModal`, `SalePaymentSlipModal`, `thermalReceipt80mm`), and reports remain 100% unchanged; new `NULL` rows yield `tax_amount = 0`, matching backend `sum('sub_total')` and `tax_amount` aggregations.

---

## 5. Required Regression Tests

1. **PHPUnit Feature/Repository Tests:**
   - `HoldRepository`: create hold with `tax_type = null` (including `order_tax = 10`), verify DB stores `tax_type = NULL`, `tax_amount = 0`, and `sub_total = net_unit_price * quantity`.
   - `SaleRepository`: create sale with `tax_type = null` (including `order_tax = 10`), verify DB stores `tax_type = NULL`, `tax_amount = 0`, and `sub_total = net_unit_price * quantity`.
   - `QuotationRepository`: create quotation with `tax_type = null`, verify `tax_type = NULL` and `tax_amount = 0`.
2. **Jest Tests:**
   - `PosMainPage` / `ProductCartList` rounding parity for `$25.50 × 1.05 × 2` (`53.55` in both row and cart `subTotal`).
   - `ProductDetailsModel`: opening & saving a `tax_type = null` item preserves `tax_type: null` and `0` tax.
   - `HoldListModal`: restoring a held item with `tax_type: null` preserves `null` (not `0`).
3. **Chrome Verification:**
   - Hold & restore cart containing `tax_type = NULL` product (`POST /api/holds` `200/201`).
   - Verify `$25.50 × 1.05 × 2` shows `$ 53.55` in both row and `Sub Total` / `Total`.
   - Open & save `Edit` modal on `D15 Null Tax Widget` and verify `tax_type` remains null/zero-tax.

---

## 6. Recommended Implementation Sequence

1. Add nullable migration for `hold_items.tax_type`, `sale_items.tax_type`, and `quotation_items.tax_type`.
2. Apply minimal frontend fixes in `HoldListModal.js:80`, `PosMainPage.js:148`, and `ProductDetailsModel.js` (and rebuild `npm run prod` once on Node 22).
3. Add PHPUnit + Jest regression tests covering steps 1–2.
4. Run PHPUnit, focused POS Jest suites, `npm run prod`, and Chrome POS verification against a disposable MySQL 8 DB.
5. Separately (in a test-debt cleanup task), update the outdated mocks/color assertion in `posRedesignPhaseD2*`.
