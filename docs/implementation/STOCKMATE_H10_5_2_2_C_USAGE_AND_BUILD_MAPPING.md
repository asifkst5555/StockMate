# StockMate H10.5.2.2-C — React Usage, Laravel Mix & Jest Mapping

**Audit Date:** 2026-12-07
**Worktree:** `/Users/macminim4/Projects/Stock_Mate_H10_5_2_2_C_Audit`
**Branch:** `audit/h10-5-2-2-c-react-images`
**Base Commit (`origin/main`):** `b56ce6fc9666cebd6d9773acc85d6ca6946d3807`

---

## 1. Runtime & Source Code References

### `brand_logo.png` (1 PHP backend + 14 React components = 15 runtime references)
- **PHP Backend (Dynamic URL):**
  - `app/Models/BusinessInformation.php:25`: `return $url ? $url : asset('images/brand_logo.png');` (default fallback for SuperAdmin CMS Business Information).
- **POS Cashier Screens:**
  - `resources/pos/src/frontend/components/product/ProductSearchbar.js:16`
  - `resources/pos/src/frontend/components/product/Product.js:6`
- **Admin Products & Brands & Categories:**
  - `resources/pos/src/components/product/Product.js:11`
  - `resources/pos/src/components/product/ProductDetail.js:10`
  - `resources/pos/src/components/brands/Brands.js:8`
  - `resources/pos/src/components/brands/BrandsForm.js:6`
  - `resources/pos/src/components/productCategory/CategoryProductsPage.js:40`
- **Admin Settings & Front CMS Forms:**
  - `resources/pos/src/components/admin/AdminSettings/SystemSettings.jsx:11`
  - `resources/pos/src/components/admin/front-cms/testimonials/TestimonialsForm.jsx:4`
  - `resources/pos/src/components/admin/front-cms/features/FeatureForm.jsx:7`
  - `resources/pos/src/components/admin/front-cms/steps/StepsForm.jsx:7`
  - `resources/pos/src/components/admin/front-cms/partners/PartnerForm.jsx:7`
  - `resources/pos/src/components/admin/front-cms/why-choose-us/WhyChooseUsForm.jsx:9`
  - `resources/pos/src/components/admin/front-cms/services/ServicesForm.jsx:8`

### `productCategory_logo.jpeg` (3 React components = 3 runtime references)
- `resources/pos/src/components/productCategory/ProductCategory.js:14`
- `resources/pos/src/components/productCategory/ProductCategoryForm.js:8`
- `resources/pos/src/components/productCategory/CategoryProductsPage.js:39`

---

## 2. Laravel Mix & Build Pipeline (`webpack.mix.js`, `package.json`)

- **`webpack.mix.js:33-35`:**
  - `mix.js('resources/pos/src/index.js', 'public/js/app.js').version();`
  - `mix.copyDirectory('resources/images', 'public/images');`
- **How Imports Resolve:**
  - React static ES imports (`import ... from '../../assets/images/brand_logo.png'`) are processed by Laravel Mix's Webpack asset loader, emitting `/images/brand_logo.png` and `/images/productCategory_logo.jpeg` into `public/images/` and recording them in `public/mix-manifest.json:40, 92`.
  - Meanwhile, `mix.copyDirectory('resources/images', 'public/images')` also copies `resources/images/{brand_logo.png,productCategory_logo.jpeg}` to `public/images/`.
  - **Key Implication:**
    - **In-place format-preserving optimization** (keeping `.jpeg` and `.png` filenames) requires **zero** React import changes, **zero** `BusinessInformation.php` changes, **zero** `webpack.mix.js` changes, and **zero** Jest mock changes (only syncing the optimized asset to the 3 copies and optionally updating `mix-manifest.json` on next build).
    - **Converting to `.webp`** requires updating 17 React imports + `BusinessInformation.php:25` + `productDetailRender.test.js:11` + rebuilding `npm run prod` (regenerating `public/js/app.js` and `public/js/chunks/*.js`).

---

## 3. Jest & Automated Test Impact

- **Explicit Mock (`resources/pos/src/__tests__/productDetailRender.test.js:11`):**
  `jest.mock("../assets/images/brand_logo.png", () => "brand_logo.png");`
- No explicit mock exists for `productCategory_logo.jpeg` (`NO_CATEGORY_LOGO_TEST_MOCKS`).
- `package.json` uses `react-scripts` (`@testing-library/react`, `@testing-library/jest-dom`); there is no custom `jest.config.*` overriding `moduleNameMapper`.
- **Impact:** Keeping `.png`/`.jpeg` filenames breaks **zero** Jest tests; renaming to `.webp` requires updating `productDetailRender.test.js:11`.
