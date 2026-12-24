# StockMate — Purchase Management 60/40 Redesign Browser QA Report

**Date:** 2026-12-24  
**Target URL:** `http://localhost:8000` (local Docker Nginx/PHP 8.2.36 + MySQL `digital_inventory_pos`)  
**Browser:** Headless Google Chrome (`/Applications/Google Chrome.app/Contents/MacOS/Google Chrome`) controlled via DevTools Protocol (`browser_qa.mjs`)  
**Test Account:** `owner@freshmart.demo` (`162` active main products, `18` categories, `16` brands, stocked Warehouse `339`, largely unstocked Warehouse `342`)

---

## 1. Functional & Layout Browser Checks

| Check | Observed Browser Result | Status |
|---|---|---|
| **Login & Authentication** | Signed in at `/login` -> navigated to `/user/purchases/create` | PASS |
| **Header & Purchase Info Bar** | Displayed `Create Purchase`, subtitle `"Select warehouse and supplier, browse inventory by category, and build your purchase order."`, `Back` button, and horizontal 3-field info bar (`Date`, `Warehouse`, `Supplier`) | PASS |
| **60/40 Workspace Proportions** | Measured `.purchase-workspace` children at `1440px` and `1280px`: Left Catalog **`59%`**, Right Purchase Order **`39%`**, `sideBySide: true`, 2-column product grid inside left panel | PASS |
| **Mandatory 1:1 Square Images** | Measured 6 product card image containers (`.purchase-product-image`): every box **`179 × 179 px`** (`ratio: 1`, `object-fit: contain`), zero stretching/cropping; List View image box **`ratio: 1`**; Order item thumbnail **`ratio: 1` (`object-fit: contain`)** | PASS |
| **Catalog Controls & Counts** | `162 products`, `24` cards initially, `17` Brand options (`All Brands` + `16` brands), `19` Category pills (`All Products` + `18` categories), Type & Sort selects, Grid/List toggle | PASS |
| **Card Quantity & Order Panel Sync** | Incremented card qty to `2` on `Fruit Cake Slice Pack` (`৳ 72.00`), clicked `+ Add` -> Right Panel updated `1 item`, subtotal & Grand Total `৳ 144.00`, Cost `৳ 72.00`, Warehouse stock `65 pc`, square thumbnail rendered | PASS |
| **Edit Purchase (`/user/purchases/edit/76`)** | Loaded existing `3 items` (`Miniket Rice 1kg`, `Miniket Rice 5kg`, `Nazirshail Rice 1kg`) with square thumbnails (`hasThumbImg: true`), preserved `Grand Total: ৳ 9350.00`, alongside 24-card left catalog | PASS |
| **Unstocked Warehouse (`342`) & Enter Fast-Add** | Switching to `Central Retail Floor` kept all `162` products visible (`0 in stock`); SKU Enter added directly without form submit | PASS |
| **Console & Network Health** | `0` console errors, `0` uncaught page exceptions, `0` failed API/asset requests (`HTTP >= 400`) | PASS |

---

## 2. Responsive Viewport Verification

Screenshots captured during live verification (`qa_60_40_desktop_1440.png`, `qa_60_40_tablet_768.png`, `qa_60_40_mobile_390.png`, `qa_60_40_edit_1440.png`):

| Device / Viewport | Dimensions | Two-Column / Stacked | Catalog Grid Columns | Image Ratio | Horizontal Overflow |
|---|---|---|---:|---:|---|
| **Desktop** | `1440 × 900` | Side-by-side (`59% / 39%`) | `2` | `1 : 1` | None (`scrollWidth: 1435 <= 1440`) |
| **Laptop** | `1280 × 800` | Side-by-side (`59% / 39%`) | `2` | `1 : 1` | None (`scrollWidth: 1275 <= 1280`) |
| **Tablet** | `768 × 1024` | Stacked (`100%`) | `2` | `1 : 1` | None (`scrollWidth: 763 <= 768`) |
| **Mobile** | `390 × 844` | Stacked (`100%`) | `1` | `1 : 1` | None (`scrollWidth: 390 <= 390`) |
| **Small Mobile** | `360 × 780` | Stacked (`100%`) | `1` | `1 : 1` | None (`scrollWidth: 360 <= 360`) |

---

## 3. Known Notes & Production Safety

- Local DB inspection (`FreshMart` demo dataset) contains no multi-variation `product_type = 2` records in `products`; interactive Variation Picker Modal rendering (`CHIA-100` / `CHIA-250`) and child `products.id` selection were verified end-to-end in `PurchaseCatalogApiTest` and `purchaseProductCatalog.test.js`.
- No production SSH, `.env`, database, Git commit, push, merge, tag, or deploy actions were executed.
