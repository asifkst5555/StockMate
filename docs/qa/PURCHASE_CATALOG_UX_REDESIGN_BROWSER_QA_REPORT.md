# StockMate — Purchase Product Catalog Redesign Browser QA Report

**Date:** 2026-12-24  
**Target Environment:** `http://localhost:8000` (local Docker Nginx/PHP 8.2.36 + MySQL `digital_inventory_pos`)  
**Browser:** Headless Google Chrome (`/Applications/Google Chrome.app/Contents/MacOS/Google Chrome`) controlled via DevTools Protocol (`browser_qa.mjs`)  
**Seeded Account:** `owner@freshmart.demo` (`162` main products, `18` categories, `16` brands, stocked Warehouse `339: Central Main Warehouse` `162/162`, mostly unstocked Warehouse `342: Central Retail Floor` `1/162`)

---

## 1. End-to-End Browser Verification Results

| Scenario | Observed Chrome Behavior | Status |
|---|---|---|
| **Initial State (No Warehouse Selected)** | Warning notice displayed (`hasWarehouseNotice: true`), `Stock Status` `<ThemedSelect />` disabled (`stockDropdownDisabled: true`), cards show `Select warehouse` instead of leaking global stock, `0` broken images | PASS |
| **Unstocked Warehouse (`342: Central Retail Floor`) — All Products** | `Stock Status` enabled automatically; all **`162 products`** visible; unstocked items display crisp **`Stock: 0`** | PASS |
| **Warehouse `342` — `In Stock` Filter** | Filtered server-side cleanly to **`1 products`** (`cardCount: 1`), showing **`Stock: 10 (Low)`** | PASS |
| **Warehouse `342` — `Out of Stock` Filter** | Filtered server-side cleanly to **`161 products`** (`1 + 161 = 162`), displaying **`Stock: 0`** | PASS |
| **Warehouse Switch (`342` → `339: Central Main Warehouse`)** | `Clear Filters` reset back to `162 products`; switching to `Central Main Warehouse` refreshed stock pills dynamically (`Stock: 0` → **`Stock: 65`**) | PASS |
| **Card Quantity + Add + Order Panel Totals** | Incremented card qty to `2` (`Fruit Cake Slice Pack`, Net Cost `৳ 72.00`), clicked `+ Add` → Right panel showed `1 item`, subtotal & Grand Total **`৳ 144.00`**; removed cleanly with trash button | PASS |
| **Grid vs List Views & `1:1` Square Images** | All card image boxes measured `ratio: 1` (`object-fit: contain`); toggling **List View** kept `is-list-view`, **`imgRatio: 1`**, and **`Stock: 65`** visible | PASS |
| **Edit Purchase (`/user/purchases/edit/76`)** | Preserved **`3 items`** (`Miniket Rice 1kg Stock: 258 1kg`, `Miniket Rice 5kg Stock: 112 5kg`, `Nazirshail Rice 1kg Stock: 205 1kg`) and **`Grand Total: ৳ 9350.00`** alongside left catalog (`Stock: 65`) | PASS |
| **Console & Network Health** | **`0`** console errors, **`0`** uncaught runtime page exceptions, **`0`** HTTP `>= 400` API or asset failures | PASS |

---

## 2. Responsive Layout Verification

Screenshots inspected (`qa_redesign_desktop_1440.png`, `qa_redesign_tablet_768.png`, `qa_redesign_mobile_390.png`, `qa_redesign_edit_1440.png`):

| Viewport | Dimensions | Two-Column / Stacked | Image Aspect Ratio | Horizontal Overflow |
|---|---|---|---:|---|
| **Desktop** | `1440 × 900` | 60/40 side-by-side (`PurchaseProductCatalog` left, sticky `PurchaseOrderPanel` right) | `1 : 1` | None |
| **Tablet** | `768 × 1024` | 1-column stack with horizontally scrollable category pills | `1 : 1` (`squareRatio: 1`) | None (`scrollWidth: 763 <= 768`) |
| **Mobile** | `390 × 844` | Single-column controls & product cards, touch-friendly controls | `1 : 1` (`squareRatio: 1`) | None (`scrollWidth: 390 <= 390`) |

---

## 3. Known Limitations & Test Data Notes

- **Multi-Variation Records in Local Seed:** As verified in the local MySQL database (`FreshMart` demo dataset), all `162` seeded products have single child records (`product_type = 1`, `vp_count = 0`). Interactive Variation Picker rendering, child `products.id` selection, and child-specific `Stock: 8` / `Stock: 0` differentiation were thoroughly verified via PHPUnit (`PurchaseCatalogApiTest`) and Jest (`purchaseProductCatalog.test.js`).
- **Git & Environment Confirmation:** Local-only changes; no commits, pushes, merges, tags, migrations, or production changes occurred.
