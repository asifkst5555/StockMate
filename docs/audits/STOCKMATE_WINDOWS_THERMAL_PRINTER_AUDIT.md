# StockMate — Windows Thermal Printer Implementation Audit

**Audit Date:** 2026-12-02  
**Target Production:** `https://pos.ddgbd.com`  
**Target Client Hardware:** Windows 10/11 PC + Xprinter XP-80 (`80mm` thermal paper, `~72mm` printable width)  
**Mode:** Audit Only (zero files modified, zero production changes)

---

## 1. Existing Printing & Receipt Architecture

### 1.1 Frontend POS Checkout & Reprint Flow
- **Library:** `react-to-print` (`^2.14.6` in [package.json](file:///Users/macminim4/Projects/Stock_Mate/package.json#L71)) — invokes browser `window.print()` inside a hidden iframe/print container.
- **POS Checkout Receipt:**
  - [PosMainPage.js](file:///Users/macminim4/Projects/Stock_Mate/resources/pos/src/frontend/components/PosMainPage.js#L631-L763): Captures `preparePrintData` before `posCashPaymentAction()` completes, opens [PaymentSlipModal.js](file:///Users/macminim4/Projects/Stock_Mate/resources/pos/src/frontend/components/paymentSlipModal/PaymentSlipModal.js) when `printSlip` is enabled, and triggers `useReactToPrint` on [PrintData.js](file:///Users/macminim4/Projects/Stock_Mate/resources/pos/src/frontend/components/printModal/PrintData.js).
- **Historical Sale Reprint:**
  - [Sales.js](file:///Users/macminim4/Projects/Stock_Mate/resources/pos/src/components/sales/Sales.js#L177-L196): Opens [SalePaymentSlipModal.js](file:///Users/macminim4/Projects/Stock_Mate/resources/pos/src/frontend/components/paymentSlipModal/SalePaymentSlipModal.js) and prints via `useReactToPrint` on [PrintDataSales.js](file:///Users/macminim4/Projects/Stock_Mate/resources/pos/src/components/sales/PrintDataSales.js).
- **Other Print Consumers:** [PrintBarcode.js](file:///Users/macminim4/Projects/Stock_Mate/resources/pos/src/components/printBarcode/PrintBarcode.js) and [RegisterReport.js](file:///Users/macminim4/Projects/Stock_Mate/resources/pos/src/components/report/registerReport/RegisterReport.js) also use `react-to-print`.

### 1.2 Backend PDF Generation
- **Library:** `barryvdh/laravel-dompdf` (`^2.0` in [composer.json](file:///Users/macminim4/Projects/Stock_Mate/composer.json#L13)).
- **Endpoint & Template:** [SaleAPIController.php::pdfDownload()](file:///Users/macminim4/Projects/Stock_Mate/app/Http/Controllers/API/SaleAPIController.php#L273-L293) renders [sale-pdf.blade.php](file:///Users/macminim4/Projects/Stock_Mate/resources/views/pdf/sale-pdf.blade.php) (and `resources/views/pdf/ar/sale-pdf.blade.php` for Arabic) as an **A4 multi-column invoice PDF** (`Sale-{reference_code}.pdf`), not an 80mm thermal receipt.

### 1.3 Print CSS & Page Dimensions Audit (Critical Findings)
1. **Global `20mm` Page Margins Break 80mm Rolls:**
   [frontend.css](file:///Users/macminim4/Projects/Stock_Mate/resources/pos/src/assets/css/frontend.css#L853-L856) sets:
   ```css
   @page {
     size: auto;
     margin: 20mm;
   }
   ```
   On an `80mm` thermal roll (`72mm` printable width), `20mm` left + `20mm` right margins leave only `40mm` of usable width, causing severe wrapping/clipping.
2. **No 80mm Container Width or Thermal Typography Rules:**
   [pdf.scss](file:///Users/macminim4/Projects/Stock_Mate/resources/pos/src/assets/scss/frontend/pdf.scss) and [PrintData.js](file:///Users/macminim4/Projects/Stock_Mate/resources/pos/src/frontend/components/printModal/PrintData.js) lack `@page { size: 80mm auto; margin: 2mm 3mm; }` and `.print-data { width: 72mm; max-width: 72mm; }` rules, and use large screen paddings (`8px 15px`) and `24px` headings.

### 1.4 Receipt Fields Compliance (`PrintData.js` & `PrintDataSales.js`)

| Required Field | Status in `PrintData.js` / `PrintDataSales.js` | Notes |
|---|---|---|
| Store logo & business info | **Present** | Controlled by `show_logo_in_receipt`, `show_address`, `show_email`, `show_phone`, `taxes` |
| Receipt / invoice number | **Present (Bottom)** | `reference_code` + optional `barcode_url` (`show_barcode_in_receipt`) rendered at bottom; should also appear near top header |
| Date & time | **Present** | `getFormattedDate` + `moment().format("hh:mm A")` |
| Cashier information | **MISSING** | Neither `PrintData.js` nor `PrintDataSales.js` renders the cashier/user name |
| Customer information | **Present** | Controlled by `show_customer` |
| Product name, qty, price | **Present** | Includes optional product code (`show_product_code`) & per-item tax (`show_tax`) |
| Subtotal, discount, tax, grand total | **Present** | All rendered in summary section |
| Payment method & paid amount | **Present** | Rendered in payment table |
| Change amount | **Present (with minor edge case)** | `pos.change-return.label` (`changeReturn`) is shown; payment table due column computes `grandTotal - paid_amount` without clamping at `0` |
| Footer message | **Present** | `show_note` + `settings.attributes.notes` |

---

## 2. Windows 10/11 + Xprinter XP-80 Compatibility & Architecture Comparison

| Criteria | 1. Browser 80mm Printing (`react-to-print` + Thermal CSS) | 2. PDF-Based Receipt Printing (DomPDF 80mm PDF) | 3. Local Windows Bridge (QZ Tray / ESC/POS Agent) |
|---|---|---|---|
| **Windows 10/11 + Chrome/Edge** | Native support via Windows printer spooler | Opens PDF viewer + print dialog | Requires local service + `wss://localhost` cert |
| **Xprinter XP-80 (`80mm`)** | Full support via official Xprinter Windows driver | Works, but blurry rasterization on 203 DPI | Native 203 DPI text + ESC/POS commands |
| **Silent / 1-Click Printing** | Supported via Chrome/Edge `--kiosk-printing` shortcut | Not silent without kiosk flags | Native silent printing |
| **Cash Drawer / Auto-Cut** | Auto-cut via XP-80 Windows driver "Cut after print"; cash drawer via driver "Open drawer before/after print" | Same as browser (driver-level) | Direct `ESC p` / `GS V` commands |
| **Multi-Language (EN/AR/BN)** | Crisp browser font rendering (Unicode) | Requires embedded TTFs in DomPDF | Limited by printer codepages unless rasterized |
| **Hostinger Server Load** | **Zero** (100% client-side) | High (`lsphp` CPU/RAM per sale) | Zero server load |
| **SaaS Deployment Friction** | **Zero** (works out of the box) | Medium | High (per-PC agent + cert + licensing) |

### Recommended Architecture for StockMate SaaS
**Adopt Option 1 (Browser-Based 80mm Thermal Printing via `react-to-print` + Dedicated 80mm `@media print` CSS)** as the primary production solution:
- Zero server load on Hostinger shared hosting, zero client daemon maintenance, full Unicode support, and native Windows 10/11 Xprinter XP-80 driver compatibility (including automatic paper cut and cash-drawer kick via Windows Printer Preferences).
- Keep `barryvdh/laravel-dompdf` (`sale-pdf-download`) strictly for A4 downloadable invoices.
- Option 3 (local ESC/POS bridge) can be deferred as an optional future enterprise add-on if a client ever needs drawer kick without printing.

---

## 3. Required Windows Client Setup & Driver Requirements

1. **Driver Installation (Client Windows 10/11 PC):**
   - Install the official **Xprinter XP-80 Windows Driver** (USB or Ethernet/LAN port).
   - Set **XP-80** as the default Windows printer on the POS terminal.
2. **Printer Preferences (Windows Control Panel -> Devices and Printers -> Xprinter XP-80 -> Printing Preferences):**
   - **Paper Size:** Select `80(72.1) x 297 mm` or `80 x 3276 mm` (continuous roll).
   - **Auto Cutter:** Enable `Feed and Cut` after document.
   - **Cash Drawer (if connected via RJ11):** Enable `Open Cash Drawer 1 Before Printing` in driver settings.
3. **Browser Configuration (Chrome / Microsoft Edge):**
   - **Standard Mode:** On first print, select `Xprinter XP-80`, Paper Size `80mm`, Margins `None` (or `Minimum`), Scale `100%`, and uncheck `Headers and footers`. Chrome/Edge remembers these settings per printer.
   - **Silent 1-Click Kiosk Mode (Recommended for Dedicated POS Counters):** Create a dedicated POS desktop shortcut for Chrome or Edge with:
     `--kiosk-printing` (e.g., `"C:\Program Files\Google\Chrome\Application\chrome.exe" --kiosk-printing https://pos.ddgbd.com/user/pos`).

---

## 4. Risks & Compatibility Limitations

1. **Global `@page { margin: 20mm }` Conflict:** Must be scoped or overridden for thermal receipts (`@page thermal80 { size: 80mm auto; margin: 2mm 3mm; }` or `.print-data` print stylesheet) without breaking A4 reports (`RegisterReport.js`) or barcode labels (`PrintBarcode.js`).
2. **Logo Contrast on 203 DPI Thermal Paper:** Color/transparent PNG logos can dither poorly; thermal CSS should apply `max-width: 48mm; height: auto; filter: grayscale(100%) contrast(120%);` on print.
3. **Chrome/Edge Print Dialog Without `--kiosk-printing`:** Standard browsers cannot silently bypass the OS print dialog for security reasons unless launched with `--kiosk-printing`.
4. **Long Product Names / Narrow 72mm Width:** Font sizes (`11px–12px` body, `14px–16px` store title) and `word-break: break-word` are needed so SKU names wrap cleanly without clipping prices.

---

## 5. Phased Implementation & Testing Plan (Awaiting Approval)

1. **Phase 1 — Receipt Component & Thermal CSS Hardening (Frontend Only):**
   - Override `@page` margins for thermal receipts (`80mm` width, `2mm 3mm` margins, `72mm` printable container) inside `PrintData.js` and `PrintDataSales.js` (leaving `RegisterReport` and `PrintBarcode` untouched).
   - Add **Cashier name** (`first_name` + `last_name` on POS checkout; `user_name` on `Sales` reprint), move/duplicate **Receipt/Invoice `#` (`reference_code`)** near the top header, and clamp the payment table due amount (`Math.max(0, grandTotal - paid_amount)`).
   - Add Jest unit tests verifying all required receipt fields render cleanly.
2. **Phase 2 — Optional Store Thermal Setting (If Needed):**
   - Optionally add a `receipt_paper_size` (`80mm` default / `58mm` / `A4`) toggle in POS Settings; not required for initial 80mm rollout.
3. **Phase 3 — Build, Deploy & Windows XP-80 Live Verification:**
   - Run Jest + `npm run prod`, deploy with backup, and test live on Windows 10/11 Chrome & Edge with Xprinter XP-80 (normal print + `--kiosk-printing` silent print + Sales reprint + cash drawer/auto-cut).

*Awaiting your approval before implementing Phase 1.*
