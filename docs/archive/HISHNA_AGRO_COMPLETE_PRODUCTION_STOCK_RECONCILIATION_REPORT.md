# HISHNA AGRO FOOD — COMPLETE PRODUCTION STOCK RECONCILIATION AUDIT

**Conclusion:** **FULL MATCH**  
**Audit Timestamp (UTC):** `2026-12-03 17:02:19 UTC`  
**Production Snapshot Timestamp (UTC):** `2026-12-03 17:00:37 UTC`  
**Production URL:** `https://pos.ddgbd.com`  
**Tenant / User:** `Hishna Agro Food` (`admin@hishna.com`, User ID: `1159`, Tenant ID: `05322b3a-3170-45e2-9ac7-c56ca23ab23f`)  
**Store ID:** `1063`  
**Authorized Warehouses:** Home (`731`), Restaurant (`732`)  
**Other / Unused Warehouse:** `warehouse` (`730`)  
**Excel Source:** `/Users/macminim4/Downloads/product-list-with-price-2026.xlsx` (Sheet: `Master List`, SHA-256: `bd7397677c0c4126a2ce7d7be9ef1072636b53b2b5a812a0bfcad8a85a45add9`, byte-identical to workspace copy `Hishna_Agro_food/product-list-with-price-2026.xlsx`)

---

## 1. Final Reconciliation Summary

| Metric | Excel | Production | Difference (`Prod - Excel`) |
|---|---:|---:|---:|
| Home Warehouse Total (ID `731`) | 1,328 | 1,328 | 0 |
| Restaurant Warehouse Total (ID `732`) | 240 | 240 | 0 |
| Combined Stock | 1,568 | 1,568 | 0 |
| Positive Stock SKU Count | 47 | 47 | 0 |
| Zero Stock SKU Count | 33 | 33 | 0 |

- **Matched SKUs:** `80 / 80` (`100%`)
- **Mismatched SKUs:** `0`
- **Missing SKUs (Excel vs DB):** `0`
- **Duplicate SKUs / Duplicate Excel Rows:** `0`
- **Cost & MRP Discrepancies:** `0` (`product_cost` and `product_price` match Excel `Costing` and `MRP` on all `80` SKUs)

---

## 2. Production Structure Verification

- **Root Products (`main_products`):** `37`
  - Variable root products (`product_type = 2`): `19` (`62` child variation SKUs)
  - Single root products (`product_type = 1`): `18` (`18` child SKUs)
- **Child SKU Records (`products`):** `80` (`HAF-0001` through `HAF-0080`)
- **Stock Records (`manage_stocks`):** `160` (`80` in Home `731`, `80` in Restaurant `732`, `0` in Warehouse `730`)
- **Transaction Counts (Production):** `sales = 0`, `purchases = 0`, `transfers = 0`, `adjustments = 0`, `sales_return = 0`, `purchases_return = 0`, `holds = 0`

---

## 3. Additional Integrity & Anomaly Checks

| Check | Result | Detail |
|---|---|---|
| Excel SKUs missing from production | **0** | All 80 product rows (`Master List` R2–R81) matched 1-to-1 |
| Production SKUs missing from Excel | **0** | All 80 `HAF-0001`–`HAF-0080` matched 1-to-1 |
| Duplicate SKUs in DB / Duplicate Excel rows | **0** | Every `products.code` and normalized Excel item name is unique |
| Incorrect variation-to-root relationships | **0** | All 19 variable roots sum cleanly from their 62 child variations |
| Products assigned to unexpected warehouses | **0** | `0` stock rows in warehouse `730` or any unauthorized warehouse |
| Negative stock / Missing stock records | **0** | Every SKU has non-negative `manage_stocks` rows for both `731` and `732` |
| Cross-tenant contamination in `730`/`731`/`732` | **0** | Zero `manage_stocks` rows belonging to other tenants |
| Root-level vs variation-level total mismatch | **0** | No double-counting; all 37 root totals equal the sum of their child SKUs |
| Non-inventory rows in Excel (`Master List` R82–R83) | **2 footer rows** | `ডেলিভারি চার্জ ` (R82) and `ডিসকাউন্ট` (R83) have `None` category, stock, cost, and MRP; excluded from inventory SKU count |

---

## 4. Matching Methodology & Limitations

- **Excel Workbook Filename & Structure:** The prompt referenced `product-list-with-price-2026(1).xlsx`, and the user attached `/Users/macminim4/Downloads/product-list-with-price-2026.xlsx`. `Master List` contains **no SKU/product code column** (`Item Name`, `Category`, `Stock @ Home`, `Stock @ Resturant`, `TOTAL STOCK`, `Costing`, `MRP`, `Wholesale`, `Showroom Price`, `STOCK VALUE @ COSTING`).
- **Primary Matching Strategy:** Because Excel lacked a SKU column, rows were matched using Unicode NFC-normalized Bengali product name + variation pack size, then cross-verified 100% against `Costing` and `MRP`:
  - **72 SKUs:** Matched by exact normalized `Item Name` ↔ `products.name`.
  - **8 Single SKUs (`HAF-0060`, `HAF-0068`, `HAF-0069`, `HAF-0070`, `HAF-0073`, `HAF-0074`, `HAF-0075`, `HAF-0076`):** Excel includes the trailing pack weight (`১০০০ গ্রাম`, `২০০ গ্রাম`, `১০০ গ্রাম`) whereas `products.name` omits the weight; all 8 matched uniquely by normalized base name and were confirmed by exact Costing, MRP, Home qty, and Restaurant qty.
- **Read-Only Guarantee:** All production database checks ran via read-only `SELECT`/`COUNT` queries over SSH (`hostinger-stockmate`). Zero database writes, adjustments, migrations, or application changes were performed.

---

## 5. Deliverables

- Excel Audit Report (9 sheets): `HISHNA_AGRO_COMPLETE_PRODUCTION_STOCK_RECONCILIATION_REPORT.xlsx`
- Markdown Audit Report: `HISHNA_AGRO_COMPLETE_PRODUCTION_STOCK_RECONCILIATION_REPORT.md`
