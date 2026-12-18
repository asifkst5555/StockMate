# StockMate H10.5.2.2-D17 — Controlled POS Persistence, Pricing & Edit Modal Fix Report

**Date:** 2026-12-07
**Worktree:** `/Users/macminim4/Projects/Stock_Mate_H10_5_2_2_D8_Verify` (`verify/h10-5-2-2-d8-post-merge`)
**Base Commit (`main`):** `23dc1e15d8c1e457781c8cc4bd919c3c7336a045`
**Final Verdict:** **`PASS`**

---

## 1. Exact Source Changes

1. **Reversible Nullable Migration (`database/migrations/2026_12_07_000001_make_item_tax_type_nullable.php`):**
   - Makes `hold_items.tax_type`, `sale_items.tax_type`, and `quotation_items.tax_type` `nullable()` using `doctrine/dbal` (`$table->integer('tax_type')->nullable()->change()`), with `down()` reverting to `nullable(false)`.
   - Historical migrations untouched; existing non-null `1`/`2` records preserved; `NULL` remains `NULL`.
2. **Hold Restore (`resources/pos/src/frontend/components/holdListModal/HoldListModal.js:80`):**
   - Updated `tax_type: Number(items.tax_type)` to `tax_type: items.tax_type !== null && items.tax_type !== undefined ? Number(items.tax_type) : null,` so restoring a held null-tax item preserves `null` instead of coercing to `0`.
3. **POS Rounding (`resources/pos/src/frontend/components/PosMainPage.js:146-149`):**
   - Updated `calculateProductCost(updateQty).toFixed(2) * updateQty.quantity` to `Number((calculateProductCost(updateQty) * updateQty.quantity).toFixed(2))` so unit cost is multiplied by quantity before 2-decimal rounding.
4. **Product Edit Modal (`resources/pos/src/frontend/shared/ProductDetailsModel.js`):**
   - Added `resolveTaxTypeOption(rawTaxType)` returning `null` for `null`/`undefined` (only mapping `1` -> Exclusive, `2` -> Inclusive), replacing the broken chained ternaries in `useEffect` and `useState`.
   - Added optional chaining `taxType?.value` in `handleValidation`, `taxAmount`, and `onSaveDetailModal` (`newProduct.tax_type = taxType?.value ? Number(taxType.value) : null;`) so `tax_type = null` is preserved on open and save.
5. **Repaired Outdated Legacy Jest Suites:**
   - `resources/pos/src/__tests__/posRedesignPhaseD2.test.js`: added `storeAction` mock, modal mocks, `stores` reducer, and `beforeEach` `fetchBrandClickable.mockImplementation(...)` (for CRA `resetMocks: true`).
   - `resources/pos/src/__tests__/posRedesignPhaseD2_2.test.js`: restored `mockImplementation(...)` in `beforeEach` for `apiConfig` and `mock*` thunk mocks (for CRA `resetMocks: true`).
   - `resources/pos/src/__tests__/posRedesignPhaseD2_9.test.js`: updated `posSelectStyles` assertions to current `ORANGE_TOKENS` (`#FFEDD5`, `#C2410C`, `#FFF7ED`, `#FFFFFF`, `#1F2937`, `#F97316`).
6. **Added Regression Tests:**
   - `tests/Feature/NullTaxItemPersistenceTest.php`
   - `resources/pos/src/__tests__/posD17RoundingModalHold.test.js`
7. **Preserved D12–D14 Work:** `PrepareCartArray.js:35`, `SharedMethod.js:13-21`, `prepareCartArrayNullTax.test.js`, `sharedMethodNullTax.test.js`, and all D8–D16 reports intact.

---

## 2. Migration Up/Down Verification (Disposable MySQL 8)

Tested against `stockmate-h10-d17-mysql` (`stockmate_h10_d17_test` on `127.0.0.1:13306`):
- **After `up()`:** `hold_items.tax_type`, `sale_items.tax_type`, and `quotation_items.tax_type` -> `Type: int, Null: YES, Default: null`.
- **After `migrate:rollback --step=1` (`down()`):** all three -> `Type: int, Null: NO, Default: null`.
- **Re-applied `up()`:** all three -> `Type: int, Null: YES, Default: null`.

---

## 3. Hold, Sale & Quotation Persistence Results

- **PHPUnit (`NullTaxItemPersistenceTest`):** **PASS** (`2 passed` in `0.09 s`) — verified migration `up`/`down` and `HoldRepository`, `SaleRepository`, and `QuotationRepository` persisting `tax_type = null` with `tax_amount = 0` and `sub_total = 200` (even with `order_tax = 10`).
- **Live MySQL 8 Persistence (post-browser test):**
  - `hold_items`: `D17 Decimal Zero Tax` persisted `tax_type: null`, `tax_amount: 0`, `quantity: 3`, `sub_total: 37.02`.
  - `sale_items`: `D17 Null Tax Widget` persisted `tax_type: null`, `tax_value: 10`, `tax_amount: 0`, `quantity: 2`, `sub_total: 200`; `D17 Decimal Zero Tax` persisted `tax_type: null`, `tax_amount: 0`, `quantity: 3`, `sub_total: 37.02`.
  - `manage_stocks`: WH1 decremented cleanly for `SA_1111` (`10 -> 8`, `8 -> 5`).

---

## 4. Rounding Before / After (`$25.50 × 1.05 × 2`)

- **Before (D15):** `ProductCartList.js` row showed `$ 53.55`, while `PosMainPage.js:148` (`(26.775).toFixed(2) * 2`) produced `$ 53.54` (1-cent discrepancy).
- **After (D17):** `PosMainPage.js:148` (`Number((26.775 * 2).toFixed(2))`) produces **`$ 53.55`**, matching both `ProductCartList.js` (`$ 53.55`) and backend `SaleRepository` / `HoldRepository` (`53.55`).

---

## 5. Product Edit Modal Results

- **Before (D15):** Opening `Edit` on a `tax_type = NULL` product defaulted `Tax Type` to `Inclusive` (`2`) and overwrote `tax_type` on save.
- **After (D17):** Opening `Edit` on `D17 Null Tax Widget` (`tax_type = NULL`) displays placeholder `Choose Tax Type`; clicking `Save` preserves `tax_type: null` and `$ 100.00` unit / `$ 200.00` line subtotal. `tax_type = 1` and `2` remain preserved.

---

## 6. Jest, PHP Syntax & Production Build Results

- **All 13 POS / Cart / Repaired Legacy / D17 Jest Suites:** **PASS** — `13 passed, 13 total` suites; `63 passed, 63 total` tests in `2.53 s` (`SKIP_PREFLIGHT_CHECK=true CI=true npx react-scripts test --runInBand`).
- **`php -l`:** No syntax errors in `database/migrations/2026_12_07_000001_make_item_tax_type_nullable.php` and `tests/Feature/NullTaxItemPersistenceTest.php`.
- **`git diff --check`:** `DIFF_CHECK_OK`.
- **`npm run prod`:** **PASS** (`webpack compiled with 4 warnings` — pre-existing `autoprefixer` warnings; 0 errors), emitting `public/js/app.js` and `public/js/chunks/admin-app.610d3c2b.js` (+ `.LICENSE.txt`) in `public/mix-manifest.json`.

---

## 7. Chrome Browser Regression Evidence (`http://127.0.0.1:18095`)

Verified against disposable MySQL 8 container `stockmate-h10-d17-mysql` (`stockmate_h10_d17_test` on `127.0.0.1:13306`, synthetic data only, hard reload `ignoreCache: true` loading `admin-app.610d3c2b.js` HTTP `200`):
- **Rounding Parity:** `D17 Low Stock Item` (`$25.50`, `tax_type=1`, `order_tax=5`) at qty `2`: Row `$ 53.55`, Cart `Sub Total: $ 53.55`, Cart `Total: $ 53.55`. Blocked at qty `3` (`"No more quantity available."`).
- **Product Edit Modal:** `D17 Null Tax Widget` showed placeholder `Choose Tax Type`, saved `$ 100.00` / `$ 200.00`.
- **Hold & Restore (`tax_type = NULL`):** `D17 Null Tax Widget` (`$ 200.00`) + `D17 Decimal Zero Tax` (`$ 37.02`) -> `POST /api/holds` HTTP **`201`**; restored cleanly (`D17 VIP Customer`, `Total QTY: 5.00`, `$ 237.02`).
- **Mixed-Tax, Multi-Price, Discount, Warehouse & Category Filters:** Combined cart `$ 447.02` (`7.00` qty), `Showroom: $ 95.00` -> `MRP: $ 100.00`, order discount `10` -> `$ 437.02`, warehouse switch `1 <-> 2`, category filter `D17 Electronics` / `All Categories` all passed.
- **Synthetic Cash Sale (Disposable DB Only):** `D17 Null Tax Widget` (qty 2) + `D17 Decimal Zero Tax` (qty 3) = `$ 237.02`; `Pay Now` with `Cash` & `Amount: 250` -> `Change Return: $ 12.98`; `Submit` -> `POST /api/sales` HTTP **`201`** (`SA_1111` verified in `Recent Sales` & Dashboard). *(Note: `Submit` creates the sale with toast confirmation; `Submit & Print` opens `PaymentSlipModal`.)*
- **Diagnostics:** **0** StockMate app console errors; **0** HTTP `4xx/5xx` network errors across 73 session requests; **0** React ErrorBoundary appearances (Chrome extension `chrome-extension://` messages unrelated).
- **Screenshots:**
  - Restored Hold Cart: `/Users/macminim4/.gemini/antigravity/brain/30d8899a-b602-4f88-86c6-725a9d128fcd/.system_generated/steps/152/media_0.png`
  - Post-Sale Submission: `/Users/macminim4/.gemini/antigravity/brain/30d8899a-b602-4f88-86c6-725a9d128fcd/.system_generated/steps/340/media_0.png`

---

## 8. Cleanup Status & Final Git Status

- Laravel dev server stopped (`127.0.0.1:18095` free); `stockmate-h10-d17-mysql` + volume removed (`127.0.0.1:13306` free); `.env` preserved; production never accessed; all D12–D14 work preserved.
- `git status --short`:
  - `M .phpunit.result.cache`
  - `M public/js/app.js`, `M public/mix-manifest.json`
  - `M resources/pos/src/frontend/components/PosMainPage.js`, `M HoldListModal.js`, `M PrepareCartArray.js`, `M ProductDetailsModel.js`, `M SharedMethod.js`
  - `M resources/pos/src/__tests__/posRedesignPhaseD2.test.js`, `posRedesignPhaseD2_2.test.js`, `posRedesignPhaseD2_9.test.js`
  - `?? database/migrations/2026_12_07_000001_make_item_tax_type_nullable.php`
  - `?? tests/Feature/NullTaxItemPersistenceTest.php`, `?? resources/pos/src/__tests__/posD17RoundingModalHold.test.js` (+ D12/D14 tests, chunk files, and D8–D17 reports)
