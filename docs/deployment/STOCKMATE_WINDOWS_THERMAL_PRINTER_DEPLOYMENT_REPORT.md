# StockMate — Windows 80mm Thermal Printer Deployment Report

**Deployment Date:** 2026-12-02  
**Target Production:** `https://pos.ddgbd.com`  
**Previous Domain (Preserved Untouched):** `https://stockmate.pnextmedia.com`  
**Deployment Status:** **DEPLOYED & SOFTWARE-VERIFIED (Physical Xprinter XP-80 Test Pending Client)**

---

## 1. Pre-Deployment Backup Verification

Stored at `/home/u776743488/stockmate_backups/pre_thermal_printer_deploy_20261202/`:
- `app.js`: `8,203,512` bytes (`Dec 1 18:42 UTC`, readable, non-empty)
- `mix-manifest.json`: `6,313` bytes (`Dec 1 18:43 UTC`, readable, non-empty)

**Rollback Command (if ever needed):**
```bash
cp -p /home/u776743488/stockmate_backups/pre_thermal_printer_deploy_20261202/app.js /home/u776743488/domains/ddgbd.com/public_html/pos/js/app.js
cp -p /home/u776743488/stockmate_backups/pre_thermal_printer_deploy_20261202/mix-manifest.json /home/u776743488/domains/ddgbd.com/public_html/pos/mix-manifest.json
```

---

## 2. Deployed Files & SHA256 Verification

Only the two approved compiled frontend files were deployed:

| Local File | Production Destination | Size | SHA256 (Local = Production) |
|---|---|---|---|
| `public/js/app.js` | `/home/u776743488/domains/ddgbd.com/public_html/pos/js/app.js` | `8,205,203` bytes | `68b607fa66cc8aa443d741ec80c385a489c7ff477eb8eec4c17a30e547d22577` |
| `public/mix-manifest.json` | `/home/u776743488/domains/ddgbd.com/public_html/pos/mix-manifest.json` | `6,313` bytes | `4627f0a5ea5eec27188273b3e4b075ce08b0e43141a6a87439c5e3fdca8eb59a` |

---

## 3. Production HTTP & Asset Checks

- `GET https://pos.ddgbd.com/login`: `HTTP 200`
- `GET https://pos.ddgbd.com/js/app.js?id=675134ea83d24d5ec9a8283a245521b3`: `HTTP 200`, verified containing `thermal-80mm`, `80mm auto`, and `width: 72mm`.
- **Cache-Buster Note:** `/home/u776743488/pos_ddgbd_app/public/mix-manifest.json` (which was outside the 2-file deploy scope) still lists `id=46d7e681dc5e5aa6be98276f3d95c629`. Existing users who already cached `46d7e681...` (`max-age=604800`) may need a hard refresh (`Ctrl+F5`) or syncing `pos_ddgbd_app/public/mix-manifest.json` with `public_html/pos/mix-manifest.json`.

---

## 4. POS Checkout, Sales Reprint & A4 PDF QA

- **Automated Jest Suite (Pre-Deploy):** `17/17` suites, `137/137` tests passed (`thermalReceipt80mm.test.js` verified `PrintData` & `PrintDataSales` `80mm`/`72mm` layout, cashier name, invoice ref, monochrome logo, and clamped due).
- **Live Browser QA (`https://pos.ddgbd.com`, Visible Authenticated Chromium at `1440x900`):**
  - `/user/pos`: `hasPrintData: true`, `hasThermal80mmClass: true`, `has80mmPageRule: true` (`size: 80mm auto`), `has72mmWidthRule: true` (`width: 72mm`), `overflowX: false`, `consoleErrors: []`, `pageErrors: []`.
  - `/user/sales`: Loaded cleanly with `overflowX: false`, `consoleErrors: []`, `pageErrors: []` (`PrintDataSales` mounts on print action).
- **A4 PDF Invoice Verification:** `GET /api/sale-pdf-download/227` -> `HTTP 200` (returns `sale_pdf_url` cleanly; A4 invoice logic unchanged).

---

## 5. Database Integrity, Logs & Legacy Isolation

- **`u776743488_pos` Record Counts (100% Unchanged):**
  `users=11`, `stores=7`, `warehouses=13`, `products=1047`, `main_products=1047`, `sales=200`, `purchases=67`, `customers=89`, `suppliers=61`, `subscriptions=4`, `jobs=0`, `failed_jobs=0`.
- **Laravel Logs:** `/home/u776743488/pos_ddgbd_app/storage/logs/laravel.log` untouched (`2026-12-01 16:26:23 UTC`), zero new errors.
- **Old Domain & Parent Site:** `https://stockmate.pnextmedia.com/app/login` -> `HTTP 200`, untouched.

---

## 6. Remaining Physical Printer Tests (Client XP-80 Checklist)

*Physical Xprinter XP-80 hardware is at the client site and was not tested locally. Physical printer compatibility is pending client execution of the checklist below:*

- [ ] **Paid sale with change:** Print receipt where `Paid > Grand Total`; verify `80mm` width, monochrome logo, Invoice `#`, Cashier, Change, and `Due = 0.00`.
- [ ] **Partial payment & due:** Print receipt where `Paid < Grand Total`; verify Due shows exact remaining balance.
- [ ] **Sales receipt reprint:** Open `/user/sales` -> Action -> Print Receipt; verify identical `80mm` layout and Cashier display.
- [ ] **Long product names:** Print a receipt with a 40+ character SKU name; verify clean wrapping within `72mm` without clipping prices.
- [ ] **A4 PDF invoice:** Open `/user/sales` -> Download PDF; verify standard A4 invoice still generates cleanly.
- [ ] **80mm paper width & auto-cut:** Verify Chrome/Edge `80mm` paper size, `None` margins, `100%` scale, and XP-80 auto-cutter feed/cut behavior (plus `--kiosk-printing` if using silent mode).
