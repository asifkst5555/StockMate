# StockMate H10.4.2 — Global Lodash (`_`) Dependency Audit

**Audit Date:** 2026-12-06  
**Worktree:** `/Users/macminim4/Projects/Stock_Mate_H10_4_2_Lodash` (`fix/h10-4-2-lodash-dependencies`)  
**Baseline `origin/main` SHA:** `64c722855ad6485e941d18891752591bab673eaf` (includes PR #10 H10.4.1 merge)  
**Status:** **AUDIT COMPLETE — READY FOR MINIMAL REMEDIATION (Option B)**

---

## 1. Executive Summary

During the H10.4.1 isolated browser smoke test, `ReferenceError: _ is not defined` fired on `/login`, `/register`, and `/user/dashboard`. A full static audit of `resources/pos/src/` reveals **46 source files** (`45` Redux action files + `1` shared helper) calling `_.isEmpty` (`49` call sites) or `_.cloneDeep` (`1` call site) **without** importing `lodash`. Because the POS SPA entry (`resources/pos/src/index.js`) does not import `resources/js/bootstrap.js`, `window._` is never defined at runtime, and `public/js/app.js` contains **0** bytes of `lodash`.

---

## 2. Exact Root Cause

1. `resources/js/bootstrap.js:1` defines `window._ = require('lodash');`, but `webpack.mix.js:33` compiles `resources/pos/src/index.js` directly — `resources/pos/src/index.js` never imports `resources/js/bootstrap.js`.
2. On `/login` and `/register`, `fetchLanguages()` in `resources/pos/src/store/action/languageAction.js:18` executes `!_.isEmpty(filter)` without importing `lodash`, immediately throwing `ReferenceError: _ is not defined`.
3. `lodash` (`^4.17.19`) is currently listed in `devDependencies` (`package.json:21`) rather than `dependencies`.
4. **8 existing Jest test files** (`resources/pos/src/__tests__/`) mask this production bug by manually setting `global._ = _` or `global._ = require("lodash")`.

---

## 3. Complete List of Affected Files (`46` Files, `50` Call Sites)

### A. Shared Helper (`1` file, `1` call site: `_.cloneDeep`)
1. `resources/pos/src/shared/sharedMethod.js` — `L51` (`_.cloneDeep`)

### B. Tenant / Admin Redux Actions (`37` files, `41` call sites: `_.isEmpty`)
2. `resources/pos/src/store/action/adjustMentAction.js` — `L25`
3. `resources/pos/src/store/action/allSalePurchaseAction.js` — `L11`
4. `resources/pos/src/store/action/baseUnitsAction.js` — `L27`
5. `resources/pos/src/store/action/bestCustomerReport.js` — `L17`
6. `resources/pos/src/store/action/brandsAction.js` — `L22`
7. `resources/pos/src/store/action/currencyAction.js` — `L21`
8. `resources/pos/src/store/action/customerAction.js` — `L25`
9. `resources/pos/src/store/action/customerReportAction.js` — `L17`, `L66`
10. `resources/pos/src/store/action/emailTemplatesAction.js` — `L21`
11. `resources/pos/src/store/action/expenseAction.js` — `L23`
12. `resources/pos/src/store/action/expenseCategoryAction.js` — `L26`
13. `resources/pos/src/store/action/languageAction.js` — `L18`
14. `resources/pos/src/store/action/paymentQuantityReport.js` — `L15`
15. `resources/pos/src/store/action/plansAction.js` — `L16`, `L107`
16. `resources/pos/src/store/action/productAction.js` — `L25`, `L334`
17. `resources/pos/src/store/action/productCategoryAction.js` — `L26`
18. `resources/pos/src/store/action/profitAndLossReportAction.js` — `L19`
19. `resources/pos/src/store/action/purchaseAction.js` — `L23`
20. `resources/pos/src/store/action/quotationAction.js` — `L25`
21. `resources/pos/src/store/action/roleAction.js` — `L23`
22. `resources/pos/src/store/action/salesAction.js` — `L25`
23. `resources/pos/src/store/action/settingAction.js` — `L19`
24. `resources/pos/src/store/action/smsTemplatesAction.js` — `L17`
25. `resources/pos/src/store/action/stockDetailsPurchaseRetrunAction.js` — `L16`
26. `resources/pos/src/store/action/stockDetailsSaleReturnAction.js` — `L16`
27. `resources/pos/src/store/action/stockDetailsSaleTabAction.js` — `L16`
28. `resources/pos/src/store/action/stockDetilsPurchaseAction.js` — `L16`
29. `resources/pos/src/store/action/stockReportAction.js` — `L16`
30. `resources/pos/src/store/action/supplierAction.js` — `L29`
31. `resources/pos/src/store/action/supplierPurchaseReportAction.js` — `L20`, `L63`
32. `resources/pos/src/store/action/suppliersReportAction.js` — `L17`
33. `resources/pos/src/store/action/topSellingReportAction.js` — `L16`
34. `resources/pos/src/store/action/transfersAction.js` — `L23`
35. `resources/pos/src/store/action/unitsAction.js` — `L27`
36. `resources/pos/src/store/action/userAction.js` — `L23`
37. `resources/pos/src/store/action/variationAction.js` — `L18`
38. `resources/pos/src/store/action/warehouseAction.js` — `L24`

### C. SuperAdmin Redux Actions (`6` files, `6` call sites: `_.isEmpty`)
39. `resources/pos/src/store/action/admin/adminUsersAction.js` — `L28`
40. `resources/pos/src/store/action/admin/cashPaymentsAction.js` — `L21`
41. `resources/pos/src/store/action/admin/inquiriesAction.js` — `L20`
42. `resources/pos/src/store/action/admin/plansAction.js` — `L26`
43. `resources/pos/src/store/action/admin/transactionAction.js` — `L18`
44. `resources/pos/src/store/action/admin/frontCMS/frontCMSAction.js` — `L21`

### D. POS Redux Actions (`2` files, `2` call sites: `_.isEmpty`)
45. `resources/pos/src/store/action/pos/HoldListAction.js` — `L15`
46. `resources/pos/src/store/action/pos/posRegisterDetailsAction.js` — `L106`

---

## 4. Missing vs. Existing Imports

- **Missing imports:** `46` non-test files use `_.isEmpty` (`49` times) or `_.cloneDeep` (`1` time) without importing `lodash`.
- **Existing imports:** Only `1` non-test file imports from `lodash`: `resources/pos/src/components/product/CreateSubProductModal.js:10` (`import { upperCase } from "lodash";`), which has `0` bare `_.` usages.
- **Secondary Mix entry (`resources/assets/js/custom.js`):** Contains `0` lodash/`_` references.

---

## 5. Webpack & Bundle Analysis

- `public/js/app.js` currently has **0** occurrences of `__lodash_hash_undefined__` (Lodash is **not** bundled in `app.js` at all).
- Because `CreateSubProductModal.js:10` uses a named import (`import { upperCase } from "lodash";`), Webpack pulls full `lodash` (`73,015 B` minified `lodash.min.js`) into `admin-app.aced3338.js`, NOT into `app.js` or `superadmin-*` chunks.
- Under H10.4.1 route splitting, `languageAction.js` and `sharedMethod.js` execute in `app.js`, while report/POS/SuperAdmin actions execute inside lazy chunks (`reports`, `email-templates`, `admin-app`, `superadmin-*`). None of them have a global `_` available.

---

## 6. Comparison of Remediation Strategies

| Option | Runtime Reliability | Bundle Size & Duplication | Tree Shaking | React.lazy / H10.4.1 & Jest Compatibility | Maintainability |
|---|---|---|---|---|---|
| **A. `import _ from "lodash"` in all 46 files** | High | Adds full `lodash` (`73,015 B` raw) to `app.js` | Poor (full lodash) | Works in lazy chunks & Jest | Good |
| **B. Per-method imports (`lodash/isEmpty`, `lodash/cloneDeep`)** *(Recommended)* | **High** | **Minimal (`~10–15 KB` minified vs `73 KB`)** | **Optimal** | **Works in `app.js`, all lazy chunks, & Jest** | **Best** |
| **C. Webpack `ProvidePlugin`** | Medium (Webpack only) | Full `lodash` if mapped to `lodash` | Poor unless mapped per-path | **Breaks standalone Jest** without `global._` | Hides undeclared globals |
| **D. Global `window._` in `index.js`** | Medium (init-order dependent) | Adds full `73 KB` `lodash` to `app.js` | None | **Breaks standalone Jest** & relies on side effects | Poor |

---

## 7. Recommended Minimal Implementation (Option B)

1. In the **45 Redux action files** listed in Section 3 (B, C, D):
   - Add `import isEmpty from "lodash/isEmpty";`
   - Replace `_.isEmpty(` with `isEmpty(` (`49` call sites).
2. In `resources/pos/src/shared/sharedMethod.js`:
   - Add `import cloneDeep from "lodash/cloneDeep";`
   - Replace `_.cloneDeep(` (`L51`) with `cloneDeep(`.
3. *(Optional / Low Risk)* In `resources/pos/src/components/product/CreateSubProductModal.js:10`, `import { upperCase } from "lodash";` can remain untouched for minimal diff or be left as-is.
4. *(Note on `package.json`)* Moving `"lodash": "^4.17.19"` from `devDependencies` to `dependencies` is clean hygiene for CI/CD, though `npm install` in standard builds installs both; keep `package.json` untouched unless approved.

---

## 8. Expected Bundle-Size Impact

- **Full `lodash.min.js`:** `73,015 B` (`~24 KB` gzip)
- **Per-function modules:** `node_modules/lodash/isEmpty.js` (`2,000 B` source) + `node_modules/lodash/cloneDeep.js` (`679 B` source) + shared internal helpers (`~10–15 KB` minified total, `~4–5 KB` gzip).
- Adding `lodash/isEmpty` + `lodash/cloneDeep` to `app.js` will add only **~10–15 KB raw (~4–5 KB gzip)** to `public/js/app.js` (vs `+73 KB` raw for full `lodash`), keeping the H10.4.1 **~71% gzip** reduction intact.

---

## 9. Regression Test Plan

1. **Production Build:** Run `npm run production` and confirm `0` errors and `public/js/app.js` size increase <= `~15 KB` raw.
2. **Static Verification:** Re-run the `resources/pos/src/` AST/regex scan to confirm **0** remaining undeclared `_.` references.
3. **Isolated Browser Smoke Test (Playwright + `/tmp/stockmate_smoke.sqlite`):**
   - Verify `/login`, `/register`, `/user/dashboard`, `/user/pos`, `/user/report/report-sale`, `/user/email-templates`, and `/admin/dashboard` produce **0** `ReferenceError: _ is not defined` `pageerror` events.
4. **PHPUnit:** Re-run targeted PHPUnit suites to confirm no backend regressions.

---

## 10. Risks & Rollback Strategy

- **Risks:** Very low — `lodash/isEmpty` and `lodash/cloneDeep` are identical implementations to `_.isEmpty` and `_.cloneDeep` in `lodash@4.17.19`.
- **Rollback:** Single-commit revert (`git revert <sha>`) restores all 46 files and compiled `public/js/` assets cleanly.
