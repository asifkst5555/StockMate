# StockMate — Phase F: POS & Invoice Browser QA Report

**Date:** 2026-12-04  
**Environment:** Isolated local PHP 8.2.36 server (`http://127.0.0.1:8099`) + isolated SQLite QA database (`/tmp/stockmate_phase_f.sqlite`, cleaned up after QA) + headless Chromium via Playwright (`playwright-core`).  
**Production Impact:** None. Zero production connections, zero production database changes, zero deployments.

---

## 1. Overall Status

**Status:** `PARTIALLY VERIFIED`

- **Verified (`PASS`):**
  - POS redirect root cause identified & resolved in isolated QA environment.
  - English POS UI, Search (parent name, variation name, SKU, barcode), Cart, Multi-variation Checkout, and Stock Deduction.
  - Bangla POS UI & Pack Size localization (`500 g` -> `৫০০ গ্রাম`, `1 kg` -> `১ কেজি`) with user-defined product/variation names preserved verbatim.
  - POS Print Slip preview (`Invoice POS` modal via `Submit & Print`).
  - Sales List (`EN` & `BN`) and Sale Receipt / Invoice Modal (`EN` & `BN`) for multi-variation sale `_1111`.
  - Automated test suites: PHPUnit (`7 suites, 10/10 tests PASS`), Jest (`7 suites, 35/35 tests PASS`), and Laravel Mix production build (`npm run production`, `exit 0`).
- **Not Verified (`NOT VERIFIED`):**
  - `Download PDF` (`/api/sale-pdf/{id}`) binary output in browser.
  - Standalone `/user/sales/detail/:id` page (not exposed in the `Sales` table row action menu, which exposes `Download PDF` and `Download Receipt`).

---

## 2. Phase 1 — Root Cause Analysis (POS Redirect & Phase E Errors)

1. **`/user/pos` Redirect to `/user/dashboard`:**
   - In `app/Services/PlanFeatureService.php`, `FEATURE_PERMISSION_MAP` maps `'pos_management' => ['manage_pos_screen']`.
   - The minimal Phase E/initial SQLite `plan_features` schema had column `pos` instead of `pos_management`, causing `PlanFeatureService::getRestrictedPermissions()` to strip `manage_pos_screen` from `/api/config` `permissions`.
   - `prepareRoutes(config)` in `resources/pos/src/AdminApp.js` strips routes whose permission is absent from `config`, so `/user/pos` fell through to `<Route path="*" element={<Navigate replace to="/user/dashboard" />} />`.
   - **Fix in isolated QA DB:** Added `pos_management`, `reports`, `emails_support`, `sms_support`, `adjustments`, and `roles_permission` (`= 1`) to `plan_features`. Verified `/api/config` returned `manage_pos_screen`.

2. **POS `TypeError: Cannot read properties of null (reading 'value')`:**
   - `resources/pos/src/frontend/shared/PrepareCartArray.js` line 32 reads `product.attributes.tax_type.value`. Seeded QA `products` initially had `tax_type = NULL`.
   - **Fix in isolated QA DB:** Set `tax_type = 1` and `order_tax = 0` on all QA `products` rows.

3. **SQLite Schema Gaps in Isolated QA DB:**
   - Added missing `purchases_return`, `plan_limits`, and `expenses` tables, `holds.warehouse_id`, and `sales.discount_type`, `sales.discount_value`, `sales.barcode_symbol`.

4. **`Sales` Table Empty on First Direct Navigation:**
   - `Sales.js` guards `itemsValue` with `currencySymbol && paymentMethods.length >= 0 && sales.length >= 0` inside `useEffect(..., [sales])`. Navigating to `/user/pos` before `/user/sales` ensures `frontSetting.value.currency_symbol` is populated in Redux before `sales` arrives.

---

## 3. Playwright Browser QA Results

### Screen / Flow Matrix

| Flow | Language | Status | Evidence / Screenshot |
|---|---|---|---|
| POS Load & Product Cards | English | `PASS` | `pf_01_pos_en.png` |
| POS Search (parent, variation, SKU, barcode) | English | `PASS` | Dropdown matched `গুঁড়ের চিনি`, `২৫০ গ্রাম`, `HAF-3003`, `BC-3001` |
| POS Cart & Qty Adjustment | English | `PASS` | `pf_02_pos_cart_en.png` (`Total QTY: 5.00`, `Total: ৳ 1010.00`) |
| POS Checkout (`_1111`) | English | `PASS` | `pf_02_pos_checkout_en.png` (`Sale created successfully`) |
| POS Print Slip (`Submit & Print`, `_1112`) | English | `PASS` | `pf_07_print_preview.png` (`Invoice POS`, `Print`, `Close`) |
| POS UI & Pack Size Localization | Bangla (`bn`) | `PASS` | `pf_03_pos_bn.png` (`৫০০ গ্রাম`, `১ কেজি`; product/variation names untouched) |
| Sales List (`/user/sales`) | English | `PASS` | `pf_04_sales_en.png` (`_1112`, `_1111`, `Total ৳ 1310.00`) |
| Sales List (`/user/sales`) | Bangla (`bn`) | `PASS` | `pf_04_sales_bn.png` (`রেফারেন্স`, `সর্বমোট`, `পরিশোধিত`, `মোট ৳ 1310.00`) |
| Sale Receipt Modal (`_1111`) | English | `PASS` | `pf_05_invoice_en.png` (`Invoice POS`, 3 variation lines totaling `৳ 1010.00`) |
| Sale Receipt Modal (`_1111`) | Bangla (`bn`) | `PASS` | `pf_06_invoice_bn.png` (`ইনভয়েস POS`, `তারিখ:২০২৬-১২-০৪`, `মোট পরিমাণ`, `সর্বমোট`) |
| Download PDF (`/api/sale-pdf/{id}`) | EN / BN | `NOT VERIFIED` | Not clicked in browser |
| Standalone `/user/sales/detail/:id` | EN / BN | `NOT VERIFIED` | Row dropdown exposes `Download PDF` and `Download Receipt` only |

### Screenshot Paths (Artifact Directory)

- `/Users/macminim4/.gemini/antigravity/brain/39d42bc6-74ed-4887-ae13-d4a92f9bdb0c/pf_01_pos_en.png`
- `/Users/macminim4/.gemini/antigravity/brain/39d42bc6-74ed-4887-ae13-d4a92f9bdb0c/pf_02_pos_cart_en.png`
- `/Users/macminim4/.gemini/antigravity/brain/39d42bc6-74ed-4887-ae13-d4a92f9bdb0c/pf_02_pos_checkout_en.png`
- `/Users/macminim4/.gemini/antigravity/brain/39d42bc6-74ed-4887-ae13-d4a92f9bdb0c/pf_03_pos_bn.png`
- `/Users/macminim4/.gemini/antigravity/brain/39d42bc6-74ed-4887-ae13-d4a92f9bdb0c/pf_04_sales_en.png`
- `/Users/macminim4/.gemini/antigravity/brain/39d42bc6-74ed-4887-ae13-d4a92f9bdb0c/pf_04_sales_bn.png`
- `/Users/macminim4/.gemini/antigravity/brain/39d42bc6-74ed-4887-ae13-d4a92f9bdb0c/pf_05_invoice_en.png`
- `/Users/macminim4/.gemini/antigravity/brain/39d42bc6-74ed-4887-ae13-d4a92f9bdb0c/pf_06_invoice_bn.png`
- `/Users/macminim4/.gemini/antigravity/brain/39d42bc6-74ed-4887-ae13-d4a92f9bdb0c/pf_07_print_preview.png`

---

## 4. Stock Deduction Verification (SQLite)

Checked `manage_stocks` before and after checkout `_1111` (`2 x HAF-3003 @ 350`, `2 x HAF-3001 @ 70`, `1 x HAF-3002 @ 170 = ৳ 1010.00`):

| Product ID | Name | Code | Before | After (`_1111`) | Delta |
|---:|---|---|---:|---:|---:|
| 1 | `Pure Honey / খাঁটি মধু` | `HAF-2001` | `20.0` | `20.0` | `0` (unrelated) |
| 2 | `গুঁড়ের চিনি` (`১০০ গ্রাম`) | `HAF-3001` | `25.0` | `23.0` | `-2` |
| 3 | `গুঁড়ের চিনি` (`২৫০ গ্রাম`) | `HAF-3002` | `15.0` | `14.0` | `-1` |
| 4 | `গুঁড়ের চিনি` (`Family Pack`) | `HAF-3003` | `10.0` | `8.0` | `-2` |
| 5 | `মসুরের ডাল` | `HAF-4001` | `40.0` | `40.0` | `0` (unrelated) |

---

## 5. Console & Network Errors Observed

- **Zero uncaught JS runtime errors** on `/user/pos` and `/user/sales` once `tax_type` was populated on QA products.
- **SQLite-specific HTTP 422 on `/api/week-selling-purchases`:**
  - `SQLSTATE[HY000]: General error: 1 no such function: DATE_FORMAT` (MySQL-only `DATE_FORMAT()` in dashboard chart query when running against SQLite).
- **UI Observation (Minor):**
  - On POS product cards (`pf_01_pos_en.png`, `pf_03_pos_bn.png`), the variation/pack pill slightly clips longer multi-word English variation names such as `Family Pack` (`Fam... Pac...`).

---

## 6. Automated Test & Build Results

1. **PHPUnit (7 Feature Suites — `10/10` tests `PASS`):**
   - `MultilingualAndVariationPackSizeTest`: 2 passed
   - `SingleProductPackSizeTest`: 1 passed
   - `SingleToVariableConversionTest`: 1 passed
   - `SingleToVariableSafetyAuditTest`: 2 passed
   - `FinalPreDeploymentQATest`: 1 passed
   - `VariableProductLifecycleTest`: 1 passed
   - `SalePdfDownloadTest`: 2 passed

2. **Jest (7 Suites — `35/35` tests `PASS`):**
   - `multilingualAndVariationPackSize.test.js`
   - `singleProductPackSize.test.js`
   - `singleToVariableEvolution.test.js`
   - `multiPricePhase3PosCart.test.js`
   - `thermalReceipt80mm.test.js`
   - `salesStickyAction.test.js`
   - `actionDropDownRedesign.test.js`

3. **Production Build (`npm run production`):**
   - `mix --production` exited `0` (`webpack compiled with 4 warnings` — existing `autoprefixer` `color-adjust` deprecation warnings only).
