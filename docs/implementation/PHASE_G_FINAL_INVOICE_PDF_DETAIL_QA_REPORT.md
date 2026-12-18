# StockMate — Phase G: Final Invoice PDF & Detail Page QA Report

**Date:** 2026-12-04  
**Environment:** Isolated local Laravel server (`http://127.0.0.1:8099`) + isolated SQLite QA database (`/tmp/stockmate_phase_g.sqlite`, cleaned up after QA) + headless Chromium via Playwright (`playwright-core`) + macOS Quick Look (`qlmanage`) PDF rendering.  
**Production Impact:** None. Zero production connections, zero production database changes, zero deployments.

---

## Overall Status

**Status:** `ALL QA PASSED`

Both remaining Phase F gaps (`Download PDF` and `Standalone Invoice Detail /user/sales/detail/:id`) were investigated, root-caused, fixed locally where needed, and verified end-to-end in both **English** and **Bangla** with real browser downloads, rendered PDF visual inspection, direct URL refresh, back/forward navigation, and security/tenant-isolation tests.

---

## 1. PDF Route & Controller Findings

- **API Route:** `GET /api/sale-pdf-download/{sale}` (`routes/api.php:346`, `SaleAPIController::pdfDownload`), guarded by `permission:view_sale|manage_sale|manage_pos_screen|manage_reports`.
- **Protected Storage Delivery:** `ProtectedExportService::storePdf()` writes the PDF to the private `local_protected` disk (`{tenant_id}/exports/pdf/Sale-{ref}-{nonce}.pdf`) and returns an authenticated `/api/private-files/{path}` URL served by `SecureFileController::download()`.
- **Local Server Note:** `php -S ... -t public` intercepts URLs ending in `.pdf` as static 404s; `php artisan serve` (Laravel's router script) serves `/api/private-files/...pdf` properly.
- **Root Causes Found & Fixed for Bangla & Variation PDF Rendering:**
  1. **English `৳` Missing Glyph (`▯`):** `resources/views/pdf/sale-pdf.blade.php` `.icon-style` forced `DejaVu Sans`, which lacks the `৳` (`U+09F3`) glyph. Updated `.icon-style` to `'Arial-unicode-ms', freeserif, sans-serif`.
  2. **Bangla Shaping & Bold Glyph Fallback (`[?][?]`):** DomPDF lacks Indic/Bangla OpenType shaping, and mPDF's `FreeSerifBold.ttf` lacks the Bengali Unicode block (`U+0980..U+09FF`) while `FreeSerif.ttf` (regular) has full Bengali + `৳` support. Updated `generatePDF()` in `app/helpers.php` so `bn` uses `Mpdf` (`autoScriptToLang`, `autoLangToFont`, `default_font => 'freeserif'`) with bold HTML elements normalized to regular weight for `bn` only (leaving English DomPDF and Arabic mPDF untouched).
  3. **Bangla PDF Labels:** `lang/bn/messages.php` `pdf` keys were untranslated English strings; translated all `pdf` keys and `heading_discount`, `heading_total`, `sale_pdf` into Bangla, and ensured `SaleAPIController::pdfDownload()` calls `app()->setLocale($lang)`.
  4. **Variation & Pack Size Display:** Loaded `saleItems.product.variationProduct.variationType` in `SaleAPIController::pdfDownload()` and `saleInfo()`, and rendered variation name + Pack Size on both `sale-pdf.blade.php` and `SaleDetails.js`.

---

## 2. English PDF Test Results (`PASS`)

- **Trigger:** Clicked `Download PDF` on `SA_1111` in `/user/sales` via Playwright.
- **File Downloaded:** `Sale-SA_1111-80f6e2cdc39a825f.pdf` (`73,085` bytes, `application/pdf`, `%PDF-1.7`).
- **Verified Content (`ui_sale_en.pdf.png`):**
  - Store logo, reference `SA_1111`, Date `2026-12-04`, Payment Status `Paid`.
  - Customer Info (`Walk-In Customer`, `01711111111`, `Mirpur-10 Dhaka Bangladesh`, `walkin@stockmate.test`) & Company Info (`QA Store`, `VAT 5% : 5`, `Dhaka, Bangladesh`).
  - Line items with variation names & Pack Sizes:
    - `গুঁড়ের চিনি — Family Pack (1 kg)` | `৳ 350.00` | `2` | `৳ 700.00`
    - `গুঁড়ের চিনি — ১০০ গ্রাম (100 g)` | `৳ 70.00` | `2` | `৳ 140.00`
    - `গুঁড়ের চিনি — ২৫০ গ্রাম (250 g)` | `৳ 170.00` | `1` | `৳ 170.00`
  - Summary: `Order Tax: ৳ 50.00`, `Discount: ৳ 10.00`, `Shipping: ৳ 0.00`, `Paid Amount: ৳ 1,050.00`, `Total: ৳ 1,050.00`.

---

## 3. Bangla PDF Test Results (`PASS`)

- **Trigger:** Switched user language to `bn`, clicked `ডাউনলোড PDF` on `SA_1111`, and verified `generatePDF()` output (`57,985` bytes, `%PDF-1.7`).
- **Verified Content (`ui_sale_bn_final.pdf.png`):**
  - Bangla headers & labels (`তারিখ:`, `নম্বর:`, `পেমেন্ট অবস্থা: পরিশোধিত`, `ক্রেতার তথ্য`, `নাম`, `ফোন`, `ঠিকানা`, `ইমেইল`, `কোম্পানির তথ্য`, `পণ্য`, `একক মূল্য`, `পরিমাণ`, `ছাড়`, `ট্যাক্স`, `মোট`, `অর্ডার ট্যাক্স`, `ডেলিভারি চার্জ`, `পরিশোধিত পরিমাণ`, `মোট`) rendered cleanly with zero `[?]` boxes.
  - User-defined product & variation names (`গুঁড়ের চিনি`, `Family Pack`, `১০০ গ্রাম`, `২৫০ গ্রাম`) preserved verbatim, with `৳` currency symbol and all numeric totals (`৳ 1,050.00`) accurate.

---

## 4. PDF Content & Font Validation (`PASS`)

- Both `sale_en.pdf` (`71K`) and `sale_bn.pdf` (`57K`) are valid `%PDF-1.7` documents (`Content-Type: application/pdf`, non-zero size, no HTML error disguise).
- Visual inspection of rendered pages (`ui_sale_en.pdf.png` and `ui_sale_bn_final.pdf.png`) confirms zero missing glyphs (`▯` or `[?]`) and clean Bangla conjunct/matra shaping.

---

## 5. Standalone Invoice Detail Page (`/user/sales/detail/:id`) Results (`PASS`)

- **Permissions Discovery:** `Permissions.VIEW_SALES` in `resources/pos/src/constants/index.js` is `"view_sale"` (singular), which enables `View Sale` (`দেখুন বিক্রয়`) in `Sales` row `ActionDropDownButton`.
- **English (`/user/sales/detail/1`, `pg_03_detail_en.png` & `pg_06_detail_en_refresh.png`):**
  - Initial navigation and direct browser refresh (`page.reload()`) both loaded full invoice data for `SA_1111` (Customer Info, Company Info, Invoice Info, Payment Details, Order Tax `৳ 50.00 (5.00%)`, Discount `৳ 10.00`, Grand Total `৳ 1050.00`) and all 3 variations with Pack Sizes & SKUs (`Family Pack (1 kg) (HAF-3003)`, `১০০ গ্রাম (100 g) (HAF-3001)`, `২৫০ গ্রাম (250 g) (HAF-3002)`).
  - Browser Back (`-> /user/sales`) and Forward (`-> /user/sales/detail/1`) navigation succeeded.
- **Bangla (`/user/sales/detail/1`, `pg_05_detail_bn_refresh.png`):**
  - Direct URL refresh loaded full Bangla UI (`বিক্রয় বিস্তারিত : SA_1111`, `ক্রেতা INFO`, `কোম্পানি INFO`, `ইনভয়েস INFO`, `অর্ডার সারসংক্ষেপ`, `পেমেন্ট বিস্তারিত`, `অর্ডার ট্যাক্স`, `ছাড়`, `ডেলিভারি চার্জ`, `সর্বমোট`), preserving product/variation names and exact numeric totals.
- **Note on `SaleDetails.js` Actions:** `SaleDetails.js` provides a `Back` button; Print and Download PDF actions live in the `Sales` list `ActionDropDownButton` and `SalePaymentSlipModal` (verified in Phases F & G).

---

## 6. Security & Tenant Isolation Results (`PASS`)

| Check | Actor / Target | HTTP / Route Result | Status |
|---|---|---|---|
| Cross-tenant PDF download | `qa@stockmate.test` -> `/api/sale-pdf-download/2` (`other-tenant`) | `404 {"success":false,"message":"Sale not found."}` | `PASS` |
| Cross-tenant Sale Info | `qa@stockmate.test` -> `/api/sale-info/2` (`other-tenant`) | `404 {"success":false,"message":"Sale not found."}` | `PASS` |
| Non-existent Sale ID | `qa@stockmate.test` -> `/api/sale-info/99999` | `404 {"success":false,"message":"Sale not found."}` | `PASS` |
| Invalid Sale ID | `qa@stockmate.test` -> `/api/sale-info/abc` | `404 {"success":false,"message":"Sale not found."}` | `PASS` |
| Unauthorized sub-user PDF | `limited@stockmate.test` -> `/api/sale-pdf-download/1` | `403 {"success":false,"message":"User dose not have the right permission."}` | `PASS` |
| Unauthorized sub-user Info | `limited@stockmate.test` -> `/api/sale-info/1` | `403 {"success":false,"message":"User dose not have the right permission."}` | `PASS` |
| Unauthorized UI Detail Route | `limited@stockmate.test` -> `/user/sales/detail/1` | Redirected to `/user/dashboard` | `PASS` |

---

## 7. Screenshots & Downloaded PDF Evidence

- **Downloaded PDFs (Artifact Directory):**
  - `/Users/macminim4/.gemini/antigravity/brain/39d42bc6-74ed-4887-ae13-d4a92f9bdb0c/qa_pdfs/sale_en.pdf`
  - `/Users/macminim4/.gemini/antigravity/brain/39d42bc6-74ed-4887-ae13-d4a92f9bdb0c/qa_pdfs/sale_bn.pdf`
- **Rendered PDF Previews & Browser Screenshots:**
  - `ui_sale_en.pdf.png` (English PDF visual inspection)
  - `ui_sale_bn_final.pdf.png` (Bangla PDF visual inspection)
  - `pg_01_pdf_download_en.png` (English Sales UI PDF download)
  - `pg_02_pdf_download_bn.png` (Bangla Sales UI PDF download)
  - `pg_03_detail_en.png` (English Standalone Detail Page)
  - `pg_06_detail_en_refresh.png` (English Standalone Detail Direct Refresh)
  - `pg_05_detail_bn_refresh.png` (Bangla Standalone Detail Direct Refresh)

---

## 8. PHPUnit, Jest & Production Build Results

1. **PHPUnit (7 Feature Suites — `10/10` tests `PASS`):**
   - `MultilingualAndVariationPackSizeTest` (2 passed)
   - `SingleProductPackSizeTest` (1 passed)
   - `SingleToVariableConversionTest` (1 passed)
   - `SingleToVariableSafetyAuditTest` (2 passed)
   - `FinalPreDeploymentQATest` (1 passed)
   - `VariableProductLifecycleTest` (1 passed)
   - `SalePdfDownloadTest` (2 passed)
2. **Jest (7 Suites — `35/35` tests `PASS`):**
   - `multilingualAndVariationPackSize.test.js`
   - `singleProductPackSize.test.js`
   - `singleToVariableEvolution.test.js`
   - `multiPricePhase3PosCart.test.js`
   - `thermalReceipt80mm.test.js`
   - `salesStickyAction.test.js`
   - `actionDropDownRedesign.test.js`
3. **Production Build (`npm run production`):** `mix --production` exited `0` (4 existing `autoprefixer` `color-adjust` warnings only).

---

## 9. Changed Files

- `app/helpers.php` (`generatePDF()` Bangla mPDF + regular FreeSerif handling)
- `app/Http/Controllers/API/SaleAPIController.php` (`pdfDownload()` locale & variation eager-load; `saleInfo()` variation eager-load)
- `resources/views/pdf/sale-pdf.blade.php` (`৳` font fix, variation & Pack Size display, mPDF summary alignment)
- `lang/bn/messages.php` (Bangla translations for `pdf.*`, `heading_discount`, `heading_total`, `sale_pdf`)
- `resources/pos/src/components/sales/SaleDetails.js` (variation name & Pack Size display)

---

## 10. Remaining Issues

- None blocking for POS, Sales List, Receipt Modal, Download PDF (EN/BN), or Standalone Invoice Detail (EN/BN).
- Minor note (SQLite QA environment only): `/api/week-selling-purchases` uses MySQL `DATE_FORMAT()` and `/api/account/subscription` queries `plan_limits` in SQLite; production runs MySQL.
