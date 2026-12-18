# StockMate — Complete Product Pricing System Audit Report
## Four Price Fields: Costing, MRP, Showroom Price & Wholesale

**Audit Date:** 2026-12-02  
**Mode:** Read-Only Architecture & Codebase Audit (Zero files modified, zero DB mutations)  
**Reference Workbook:** `/Users/macminim4/Downloads/product-list-with-price-2026.xlsx` (`Master List` sheet)

---

## A. Executive Summary
- **Overall Implementation Status:** **`PARTIAL` (2 of 4 prices supported)**
- **Does StockMate already support 4 prices?** **No.** StockMate currently supports only `product_cost` (`Costing`) and `product_price` (`MRP` / selling price). `Showroom Price` and `Wholesale Price` do not exist in the database, APIs, React UI, POS terminal, or Excel import/export.
- **Main Blockers:**
  1. Missing `showroom_price` and `wholesale_price` columns on `products` (and `price_type` / `product_cost` snapshot columns on `sale_items`).
  2. `Product::prepareAttributes()` exposes `product_cost` to all authenticated users (including POS cashiers).
  3. `SaleRepository::prepareSaleItemArray()` only validates submitted prices against `products.product_price` (rejecting other tiers as `Unauthorized product price override` unless the user has `manage_products`).
  4. `ReportAPIController` calculates historical `gross_profit` using live `products.product_cost` instead of a historical cost snapshot on `sale_items`.
  5. `ProductImport` / `ProductImportQueueService` / `ProductExcelExport` use positional columns and do not support `Wholesale` or `Showroom Price` (nor `Master List`'s trailing-space headers and blank rows).
- **Risk Level:** **Medium-High** (requires careful backward-compatible nullable columns, server-side tier validation, and RBAC cost masking so existing products and POS checkout never break).

---

## B. Database Findings

| Required Price | Existing DB Column | Table | Status | Notes |
|---|---|---|---|---|
| **Costing** | `product_cost` | `products` (`double`, NOT NULL) | **COMPLETE** | Also stored on `purchase_items.product_cost` & `purchases_return_items.product_cost`; missing from `sale_items` |
| **MRP** | `product_price` | `products` (`double`, NOT NULL) | **COMPLETE** | Also stored on `sale_items.product_price` / `net_unit_price`, `sale_return_items`, `quotation_items`, `hold_items`, `transfer_items` |
| **Showroom Price** | — | — | **MISSING** | Needs nullable `decimal(15,2)` / `double` `showroom_price` on `products` |
| **Wholesale** | — | — | **MISSING** | Needs nullable `decimal(15,2)` / `double` `wholesale_price` on `products` |

### Product Variations & Schema Architecture
- `main_products` (`id`, `tenant_id`, `name`, `code`, `product_unit`, `product_type`) holds parent metadata with **no price columns**.
- `variation_products` (`product_id`, `variation_id`, `variation_type_id`, `main_product_id`) is a pure pivot table with **no price columns**.
- **Key Insight:** Every single product AND every variation SKU has its own row in `products`. Adding `showroom_price` and `wholesale_price` (nullable) to `products` supports **both single products and per-variation pricing** with zero duplicate tables.

---

## C. Backend Findings
- **Models:** [Product.php](file:///Users/macminim4/Projects/Stock_Mate/app/Models/Product.php) (`$fillable`, `$rules`, `$casts`, `prepareAttributes()`), [MainProduct.php](file:///Users/macminim4/Projects/Stock_Mate/app/Models/MainProduct.php), [SaleItem.php](file:///Users/macminim4/Projects/Stock_Mate/app/Models/SaleItem.php).
- **Validation:** [CreateProductRequest.php](file:///Users/macminim4/Projects/Stock_Mate/app/Http/Requests/CreateProductRequest.php) and [UpdateProductRequest.php](file:///Users/macminim4/Projects/Stock_Mate/app/Http/Requests/UpdateProductRequest.php) delegate to `DynamicFormValidationService`, while `Product::$rules` requires `product_cost` and `product_price`.
- **Sales & Pricing:** [SaleRepository.php](file:///Users/macminim4/Projects/Stock_Mate/app/Repositories/SaleRepository.php#L297-L333) enforces server-side price validation against `$product->product_price` and checks `canOverrideProductPrice()` (`SUPER_ADMIN` or `manage_products`).
- **Returns:** [SaleReturnRepository.php](file:///Users/macminim4/Projects/Stock_Mate/app/Repositories/SaleReturnRepository.php#L307-L410) defaults to original `sale_items.product_price` (preserving historical transaction price).
- **Reports & Profit ([ReportAPIController.php](file:///Users/macminim4/Projects/Stock_Mate/app/Http/Controllers/API/ReportAPIController.php#L522-L532)):** Computes `$productCost += $saleItem->product->product_cost * $saleItem->quantity`, meaning historical profit changes retroactively if `products.product_cost` is updated today.

---

## D. Frontend Findings
- **Product Create/Edit ([ProductForm.js](file:///Users/macminim4/Projects/Stock_Mate/resources/pos/src/components/product/ProductForm.js)):** Single-product and variation sections render only `product_cost` and `product_price`.
- **Variation Quick-Edit ([EditSubProductModal.js](file:///Users/macminim4/Projects/Stock_Mate/resources/pos/src/components/product/EditSubProductModal.js)):** Edits only `product_cost` and `product_price`.
- **Product Listing & Detail ([Product.js](file:///Users/macminim4/Projects/Stock_Mate/resources/pos/src/components/product/Product.js), [ProductDetail.js](file:///Users/macminim4/Projects/Stock_Mate/resources/pos/src/components/product/ProductDetail.js)):** Listing displays `product_price`; Detail displays `product_cost` and `product_price`.
- **POS Terminal (`resources/pos/src/frontend/components/`):** Displays and adds `product_price` only; no tier selector UI exists.

---

## E. POS Pricing Findings (8-Point Check)
1. **Always one default selling price?** **Yes** (`products.product_price`).
2. **Existing price type selection?** **No** (`MISSING`).
3. **Can POS select MRP / Showroom / Wholesale?** **No** (`MISSING`).
4. **Customer/channel price mapping?** **No** (`MISSING`).
5. **Can staff change prices without authorization?** **No** — `SaleRepository::canOverrideProductPrice()` rejects overrides with `Unauthorized product price override.` unless `SUPER_ADMIN` or `manage_products`.
6. **Can discounts override price controls?** **Bounded** — `SaleRepository` rejects percentage `<0` or `>100`, and fixed discounts `<0` or `> product_price`.
7. **Are price changes recorded in line items?** **Yes** — `sale_items.product_price` and `net_unit_price` store the sold price.
8. **Do historical invoices preserve original price?** **Yes** (`sale_items.product_price` is stored at sale time; however, **cost** is not snapshotted on `sale_items`).

---

## F. Excel Import / Export Findings
- **Workbook Analysis (`product-list-with-price-2026.xlsx`, `Master List`):**
  - `1,005` rows (`82` populated products, `922` trailing blank rows).
  - Headers contain trailing whitespace (`"Item Name "`, `"Category "`, `"TOTAL STOCK "`, `"Costing "`, `"MRP"`, `"Wholesale "`, `"Showroom Price"`).
  - `2` rows have `null` prices; `29` decimal values; no `SKU`/`Code`/`Brand`/`Unit` columns; separate warehouse stock columns (`Stock @ Home`, `Stock @ Resturant`).
- **Existing Importers ([ProductImport.php](file:///Users/macminim4/Projects/Stock_Mate/app/Imports/ProductImport.php), [ProductImportQueueService.php](file:///Users/macminim4/Projects/Stock_Mate/app/Services/ProductImportQueueService.php)):**
  - Read positional indices (`$row[5] = product_cost`, `$row[6] = product_price`), require `code`, `brand`, `base_unit`, `sale_unit`, `purchase_unit`, `tax_type`, and reject existing names/codes instead of updating.
  - **Cannot** import `Wholesale` or `Showroom Price` or `Master List` directly without an additive header-aware mapping mode.
- **Existing Exporter ([ProductExcelExport.php](file:///Users/macminim4/Projects/Stock_Mate/app/Exports/ProductExcelExport.php), [product-excel-export.blade.php](file:///Users/macminim4/Projects/Stock_Mate/resources/views/excel/product-excel-export.blade.php)):**
  - Exports only `product_price`; omits `product_cost`, `wholesale_price`, and `showroom_price`.

---

## G. Security Findings
- **`product_cost` Exposure (`BROKEN` / `PARTIAL`):** `Product::prepareAttributes()` returns `product_cost` to all authenticated users, including POS cashiers who only have `manage_pos_screen`. Must be gated by `manage_products` / `manage_purchase` / `manage_reports` (or `view_product_cost` permission).
- **Price Tier Authorization (`MISSING`):** When POS adds `MRP` / `Showroom` / `Wholesale` selection, `SaleRepository` must validate `price_type` against the matching server-side column (falling back to `product_price` if a tier is `null`) rather than requiring `manage_products` override permission.
- **Tenant Isolation:** `BelongsToTenant` + `resolveTenantScopedProduct()` in `SaleRepository` already enforce tenant isolation.

---

## H. Test Coverage Audit
- **Existing Coverage:** [PhaseC1Batch3PricingTest.php](file:///Users/macminim4/Projects/Stock_Mate/tests/Feature/PhaseC1Batch3PricingTest.php) covers server-side `product_price` override blocking; `ProductImportQueuePhase1–3Test.php` cover queued imports with 2 prices.
- **Missing Coverage (All 15 Required Audit Tests Need New/Extended Cases):**
  1. Create product with 4 prices (`MISSING`)
  2. Independent update of each price (`MISSING`)
  3. Variation 4-price storage (`MISSING`)
  4. Product list 4-price display (`MISSING`)
  5. Import with 4 price columns + blank/null rows (`MISSING`)
  6. Export with 4 price columns (`MISSING`)
  7. POS MRP selection (`PARTIAL`)
  8. POS Showroom Price selection (`MISSING`)
  9. POS Wholesale Price selection (`MISSING`)
  10. Unauthorized `product_cost` visibility masking (`MISSING`)
  11. Negative/non-numeric price validation (`PARTIAL`)
  12. Backward compatibility when `showroom_price`/`wholesale_price` is `null` (`MISSING`)
  13. Historical invoice price & cost snapshot preservation (`PARTIAL` — price covered, cost snapshot `MISSING`)
  14. Return/refund pricing consistency (`PARTIAL` — covered in `PhaseC2Batch3ReturnsIntegrityTest`)
  15. Tenant isolation (`COMPLETE` for existing 2 prices; needs 4-price extension)

---

## I. Gap Classification Summary

| Area / Component | Classification | File / Symbol Evidence |
|---|---|---|
| `products.product_cost` & `products.product_price` | **COMPLETE** | `database/migrations/2022_03_03_094656_create_product_table.php` |
| `products.showroom_price` & `products.wholesale_price` | **MISSING** | `products` schema |
| `sale_items.product_price` historical snapshot | **COMPLETE** | `database/migrations/2022_03_08_055549_creat_sale_items_table.php` |
| `sale_items.product_cost` & `price_type` snapshot | **MISSING** | `sale_items` schema |
| Historical profit calculation | **BROKEN** (uses live cost) | `ReportAPIController.php:522-532` |
| `product_cost` RBAC masking in API | **BROKEN** (exposed to all) | `Product.php:235` (`prepareAttributes`) |
| POS price tier selector (`MRP`/`Showroom`/`Wholesale`) | **MISSING** | `PosMainPage.js`, `SaleRepository.php:300-312` |
| 4-Price Excel Import (`Master List`) & Export | **MISSING** | `ProductImport.php`, `ProductImportQueueService.php`, `ProductExcelExport.php` |

---

## J. Phased Implementation Roadmap (No Code Changes Started)

1. **Phase 1 — Database & Model Compatibility:**
   - *Files:* New additive migration (`products`: nullable `showroom_price`, `wholesale_price`; `sale_items`: nullable `product_cost`, `price_type`), `Product.php`, `SaleItem.php`, `CreateProductRequest.php`, `UpdateProductRequest.php`.
   - *Acceptance:* Existing products with `null` showroom/wholesale prices continue working; all 4 prices stored independently.
2. **Phase 2 — Product Create / Edit / Details / List:**
   - *Files:* `ProductForm.js`, `ProductDetail.js`, `Product.js`, `DynamicFormField` config.
   - *Acceptance:* All 4 prices editable independently; `product_cost` hidden from unauthorized roles.
3. **Phase 3 — Product Variations:**
   - *Files:* `ProductForm.js` (variation table), `EditSubProductModal.js`, `MainProductAPIController.php`.
   - *Acceptance:* Each variation row in `products` stores and edits its own 4 prices independently.
4. **Phase 4 — POS Price Selection & Permission Controls:**
   - *Files:* `SaleRepository.php`, `PosMainPage.js`, `ProductCartList.js`, `Product.js` (POS), `Product.php` (mask `product_cost` for cashier-only users).
   - *Acceptance:* Cashier can switch `MRP` / `Showroom` / `Wholesale` (fallback to `MRP` if null) without arbitrary price-override permission; `sale_items` records `price_type` + `product_cost` snapshot.
5. **Phase 5 — Excel Import / Export:**
   - *Files:* `ProductImport.php`, `ProductImportQueueService.php`, `ProductExcelExport.php`, `product-excel-export.blade.php`, frontend import/export UI.
   - *Acceptance:* Trims headers (`"Costing "`, `"Wholesale "`), skips blank rows (`922` trailing rows), validates decimals, imports/updates all 4 prices cleanly.
6. **Phase 6 — Reports & Historical Profit Consistency:**
   - *Files:* `ReportAPIController.php`, profit/valuation exports.
   - *Acceptance:* Historical profit uses `sale_items.product_cost ?? product->product_cost` (preserving legacy rows).
7. **Phase 7 — Regression Testing & Production Readiness:**
   - *Files:* Extend `PhaseC1Batch3PricingTest.php`, `ProductImportQueuePhase1–3Test.php`, Jest tests.
   - *Acceptance:* All 15 audit test scenarios pass; zero regressions on existing StockMate POS/SaaS flows.
