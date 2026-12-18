# StockMate H10.4.5 — Optimization Roadmap

**Baseline:** `origin/main` @ `5972129d6d24c63ca0ab79eff3caf24d6f7625e2`

---

## Phase H10.4.5 — CSS Extraction, LTR/RTL Split & Dashboard Moment Cleanup *(Recommended Next)*
- **Scope:**
  - Remove redundant `import "moment/min/locales.min";` in `resources/pos/src/components/dashboard/TopSellingProduct.js:14` (removes `135` Moment locales from `dashboard` chunk).
  - Extract LTR and RTL stylesheets into separate cacheable CSS files (`public/css/app.css` / `public/css/app-rtl.css`) or dynamic CSS chunks instead of inlining `349 KB` of both LTR & RTL CSS inside `public/js/app.js`.
  - Add `<link rel="preconnect">` and `&display=swap` for Poppins in `resources/views/web/app.blade.php:15`.
- **Expected Measurable Impact:** Removes `~349 KB` raw inline CSS from `app.js` and `~200+ KB` raw Moment locales from `dashboard`.
- **Risk:** Medium (CSS cascade order must be visually verified in both LTR and `ar` RTL modes).
- **Backend / DB Changes:** None.

## Phase H10.4.6 — Image Asset Optimization & Dependency Cleanup
- **Scope:**
  - Compress/resize `support-img-{1,2,3}.jpeg` (`21.45 MB` -> `<1 MB`), `choose-bg.png` (`1.50 MB`), and favicons (`371.5 KB`).
  - Replace `import { upperCase } from "lodash"` in `CreateSubProductModal.js:10` with `.toUpperCase()` / `lodash/upperCase`.
  - Remove unused `faker` and `fortawesome` from `package.json`.
- **Risk:** Low–Medium.
- **Backend / DB Changes:** None.

## Phase H10.4.7 — POS Runtime Memoization & Listener Cleanup
- **Scope:**
  - Memoize POS product grid cards (`React.memo`) and audit the `5` unmatched `addEventListener` calls for long-shift memory hygiene.
  - Evaluate debounced product search and paginated dropdown alternatives for `25` `page[size]=0` endpoints.
- **Risk:** Low–Medium.
- **Backend / DB Changes:** None for memoization/listeners; optional for future pagination refinements.
