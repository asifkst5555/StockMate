# StockMate H10.5.2.2-D11 — POS React Runtime Error Root Cause Audit

**Date:** 2026-12-07
**Worktree:** `/Users/macminim4/Projects/Stock_Mate_H10_5_2_2_D8_Verify` (`verify/h10-5-2-2-d8-post-merge`)
**Verified `main` Commit:** `23dc1e15d8c1e457781c8cc4bd919c3c7336a045`
**Final Verdict:** **`ROOT CAUSE CONFIRMED — READY FOR FIX`**

---

## 1. Exact Source Location & Execution Path

- **Bundle Location:** `public/js/chunks/admin-app.02b03fee.js:2:66796`
  `tax_type:e.attributes.tax_type.value?Number(e.attributes.tax_type.value):e.attributes.tax_type`
- **Exact Source File & Line:** `resources/pos/src/frontend/shared/PrepareCartArray.js:35`:
  ```js
  tax_type: product.attributes.tax_type.value ? Number(product.attributes.tax_type.value) : product.attributes.tax_type,
  ```
- **Execution Path:**
  1. Navigating to `/user/pos` renders `PosMainPage` (`resources/pos/src/frontend/components/PosMainPage.js`).
  2. `PosMainPage.js:1261` calls `prepareCartArray(posAllProducts)` (and `ProductSearchbar.js:117` calls `prepareCartArray([product])`).
  3. When `GET /api/products` returns any product whose `tax_type` is `null` or `undefined`, `PrepareCartArray.js:35` accesses `.value` on `null`, throwing `TypeError: Cannot read properties of null (reading 'value')`, which triggers the React ErrorBoundary.

---

## 2. Confirmed Root Cause & Reproducible Conditions

- **Root Cause:** **Null state / missing optional-chaining guard in frontend cart preparation (`PrepareCartArray.js:35`)** on a **valid nullable database column** (`database/migrations/2022_03_03_094656_create_product_table.php:41` defines `$table->enum('tax_type', [1, 2])->nullable()`).
- **Reproducible Failure Condition:** Any tenant product record with `tax_type = NULL` (e.g., `D10 Synthetic Widget` or imported/API-created products where `tax_type` is omitted) returned by `GET /api/products` crashes `/user/pos` immediately on render.
- Note: Lines 25, 26, 43, and 44 of `PrepareCartArray.js` already use optional chaining (`?.`), whereas line 35 omitted it.

---

## 3. Proposed Minimal Fix & Required Regression Tests

- **Files Requiring Modification (only 1 source file + rebuilt bundle):**
  - `resources/pos/src/frontend/shared/PrepareCartArray.js:35`:
    ```js
    tax_type: product?.attributes?.tax_type?.value
        ? Number(product.attributes.tax_type.value)
        : (product?.attributes?.tax_type ?? null),
    ```
  - Rebuild `npm run prod` (`public/js/app.js`, `public/mix-manifest.json`, and updated `admin-app.*.js` chunk).
- **Regression Tests Required:**
  1. Jest unit test covering `prepareCartArray` with `tax_type: null`, `tax_type: undefined`, `tax_type: 1`, and `tax_type: { value: 2 }`.
  2. Re-run D10 Chrome regression on `/user/pos` (product grid load, search, category filter, and add-to-cart).
- **Risk Assessment:** Very Low — strictly adds a null-safe optional-chaining guard matching the existing scalar/object handling in `PrepareCartArray.js:35`.
