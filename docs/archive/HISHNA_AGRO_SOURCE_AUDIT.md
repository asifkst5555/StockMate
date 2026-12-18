# Hishna Agro Food — Complete Catalog Source Audit & Dry-Run Report (Phases 1–5)

**Target Production Site:** `https://pos.ddgbd.com`  
**Target Store:** `Hishna Agro Food` (`store_id = 1063`)  
**Target Tenant ID:** `05322b3a-3170-45e2-9ac7-c56ca23ab23f`  
**Store Admin Account:** `admin@hishna.com` (`user_id = 1159`, `status = 1`, role `admin`)  
**Status:** **STOPPED AFTER PHASE 5 (DRY-RUN COMPLETE — AWAITING EXPLICIT USER APPROVAL FOR PHASES 6–9)**  
**Production Writes Executed:** **0** (100% read-only audit & dry-run)

---

## Phase 1 — Source Folder & Workbook Audit

**Source Directory:** `Hishna_Agro_food/`  
**Total Files Found:** **34** (`1` Excel workbook + `33` `.webp` images)

### 1.1 Excel Workbook (`product-list-with-price-2026.xlsx`)
- **File Size:** `75,901` bytes
- **Worksheets (`2`):**
  1. `CATAGORY LIST` (Pivot summary listing the 4 product categories: `গুড়া মসলা `, `চাল, ডাল ও খাদ্যশস্য`, `ভেষজ ও স্বাস্থ্য সুরক্ষা`, `শরিষার তেল, ঘি ও মধু`, plus `(blank)` and `Grand Total`)
  2. `Master List` (Primary product catalog, `HighestDataRow = 1005`, populated data in rows `1..83`):
     - **Row 1 (Headers):** `A: Item Name `, `B: Category `, `C: Stock @ Home`, `D: Stock @ Resturant`, `E: TOTAL STOCK `, `F: Costing `, `G: MRP`, `H: Wholesale `, `I: Showroom Price`, `J: STOCK VALUE @ COSTING`
     - **Rows 2–81 (`80` rows):** Valid product items with category and all 4 price fields populated.
     - **Rows 82–83 (`2` non-product/summary rows excluded):**
       - Row 82: `ডেলিভারি চার্জ` (empty category, empty stock, empty prices, `J82 = 0`)
       - Row 83: `ডিসকাউন্ট` (empty category, empty stock, empty prices, `J83 = =SUM(J1:J82)` = `92418.18`)

### 1.2 Image Files (`33` total `.webp` images)
All `33` image files were verified:
- **Format / MIME:** `image/webp` (`33/33`)
- **Dimensions:** `500x500` (`33/33`)
- **Duplicate SHA-256 Hashes:** `0` (all 33 files are unique)
- **Unused / Orphaned Product Images:** `0` (all 29 product images and 4 category images are mapped)

| Folder | Image Count | Mapped To |
|---|---:|---|
| `Category_Images/` | 4 | 4 StockMate `ProductCategory` records (`গুড়া মসলা`, `চাল, ডাল ও খাদ্যশস্য`, `ভেষজ ও স্বাস্থ্য সুরক্ষা`, `সরিষার তেল, ঘি ও মধু`) |
| `গুড়া_মসলা/` | 9 | 34 spice products (3 loose items have no dedicated `(লুজ)` image) |
| `চাল,ডাল_ও_খাদ্যশস্য/` | 5 | 7 grain/dal products (1 `মসুরের ডাল` item has no dedicated image) |
| `ভেষজ_ও_স্বাস্থ্য_সুরক্ষা/` | 10 | 13 herbal/health products |
| `সরিষার_তেল,ঘি_ও_ মধু/` | 5 | 18 oil/ghee/honey products (3 `দেশি+এলসি` oil & 1 `সরিষা ফুলের মধু` have no dedicated image) |
| **Total** | **33** | **4 Categories + 72 Matched Products (8 Unmatched Products)** |

---

## Phase 2 — Production Store & Tenant Verification

Verified directly via read-only query on Hostinger production (`pos_ddgbd_app`):
- **User:** `admin@hishna.com` (`id = 1159`, `status = 1`, `tenant_id = 05322b3a-3170-45e2-9ac7-c56ca23ab23f`, role = `admin` with `manage_products`, `manage_product_categories`, `manage_brands`, `manage_units`, `manage_reports`)
- **Store:** `Hishna Agro Food` (`id = 1063`, `status = 1`, `user_id = 1159`)
- **Existing Store Records Before Import:**
  - `product_categories`: `0`
  - `main_products`: `0`
  - `products`: `0`
  - `brands`: `0`
  - `units`: `0`

---

## Phase 3 & 4 — Category, Product, Price & Image Mapping Rules

### 3.1 Category Normalization & Mapping
Excel `CATAGORY LIST` uses `শরিষার তেল, ঘি ও মধু` while `Master List` rows 39–60 use `সরিষার তেল, ঘি ও মধু`. Additionally, source folder names use NFD-decomposed Bengali characters (`গুড়া`), while Excel cells use NFC/mixed forms (`গুড়া`). All names are normalized via Unicode `Normalizer::FORM_C`:

| Canonical Category Name | Dry-Run Action | Product Count | Category Image |
|---|---|---:|---|
| `গুড়া মসলা` | `CREATE` | 37 | `Category_Images/গুড়া_মসলা.webp` |
| `সরিষার তেল, ঘি ও মধু` | `CREATE` | 22 | `Category_Images/সরিষার_তেল_ঘি_ও_মধু.webp` |
| `ভেষজ ও স্বাস্থ্য সুরক্ষা` | `CREATE` | 13 | `Category_Images/ভেষজ_ও_স্বাস্থ্য_সুরক্ষা.webp` |
| `চাল, ডাল ও খাদ্যশস্য` | `CREATE` | 8 | `Category_Images/চাল_ডাল_খাদ্যশস্য.webp` |

### 3.2 Price Column Mapping
| Excel Column | StockMate DB Column | Notes |
|---|---|---|
| `F: Costing ` | `product_cost` | Rounded to 2 decimals where formulas produce repeating fractions |
| `G: MRP` | `product_price` | Base retail MRP |
| `I: Showroom Price` | `showroom_price` | Excel formula `=G-(G*0.2)` on rows 2–60, 65–66, 78–79; manual values elsewhere |
| `H: Wholesale ` | `wholesale_price` | Rounded to 2 decimals where formulas produce repeating fractions |
| `C/D/E (Stock)` | **NOT IMPORTED** | Preserved as reference only; no fake opening stock will be created |

### 3.3 Units & SKU Plan
- **SKUs:** Deterministic `HAF-0001` through `HAF-0080`
- **Units (`BelongsToTenant` scoped, `0` existing in store):**
  - `Gram` (for `গ্রাম` items)
  - `ML` (for `মিঃলিঃ` items)
  - `Piece` (for `আঊশ এর চাল` which omits weight in the Excel name)
- **Brand:** Default store brand `Hishna Agro Food` (to be created once for tenant `05322b3a-3170-45e2-9ac7-c56ca23ab23f` if required by `products.brand_id` FK)

---

## Phase 5 — Dry-Run Audit & Exception Review

### 5.1 Dry-Run Action Summary
- **Categories to Create:** `4` (`0` existing, `0` skipped)
- **Products to Create:** `80` (`0` existing, `0` updates, `0` skipped from valid rows)
- **Non-Product Rows Excluded:** `2` (Row 82 `ডেলিভারি চার্জ`, Row 83 `ডিসকাউন্ট`)
- **Image Match Breakdown (`80` products):**
  - `EXACT_BASE` (1:1 unique image): **11** products
  - `SHARED_PACK_SIZE` (same product across multiple pack sizes/processing types sharing 1 image): **61** products
  - `UNMATCHED` (no dedicated image in source folder): **8** products

### 5.2 Unmatched Products (`8` Items — Decision Needed Before Phase 6)
1. **Loose Spices (`3` items, `গুড়া মসলা`):**
   - Row 34: `মরিচের গুঁড়া (লুজ) ১০০০ গ্রাম`
   - Row 35: `হলুদের গুঁড়া (লুজ) ১০০০ গ্রাম`
   - Row 36: `ধনিয়ার গুঁড়া (লুজ) ১০০০ গ্রাম`
   - *Reason:* Only `(কৌটা)` and `(পাউস)` images exist in `গুড়া_মসলা/`.
2. **50/50 Blended Mustard Oil (`3` items, `সরিষার তেল, ঘি ও মধু`):**
   - Row 49: `দেশি+এলসি (৫০/৫০) সরিষার তেল (স্পিলার) ৫০০ মিঃলিঃ`
   - Row 50: `দেশি+এলসি (৫০/৫০) সরিষার তেল (স্পিলার) ১০০০ মিঃলিঃ`
   - Row 51: `দেশি+এলসি (৫০/৫০) সরিষার তেল (স্পিলার) ৫০০০ মিঃলিঃ`
   - *Reason:* Only `দেশি_সরিষার_তেল.webp` exists.
3. **Mustard Flower Honey (`1` item, `সরিষার তেল, ঘি ও মধু`):**
   - Row 60: `সরিষা ফুলের মধু ৫০০ গ্রাম`
   - *Reason:* Only `কালোজিরা_ফুলের_মধু.webp`, `লিচু_ফুলের_মধু.webp`, and `সুন্দরবনের_মধু.webp` exist.
4. **Masoor Dal (`1` item, `চাল, ডাল ও খাদ্যশস্য`):**
   - Row 61: `মসুরের ডাল ১০০০ গ্রাম`
   - *Reason:* No `মসুরের_ডাল.webp` image exists in `চাল,ডাল_ও_খাদ্যশস্য/`.

*(Default safe behavior if approved as-is: import these 8 products without an image so no misleading/wrong image is attached, OR let us know if you want fallback images assigned.)*

### 5.3 Price Anomalies Flagged for Review (`4` Rows)
| Excel Row | Product Name | Anomaly Observed in Source Excel |
|---:|---|---|
| 49 | `দেশি+এলসি (৫০/৫০) সরিষার তেল (স্পিলার) ৫০০ মিঃলিঃ` | `Wholesale (125.10) > MRP (125.00)` (due to `=F49*1.2`) |
| 65 | `আমনের চাল (হাফ ফাইবার) ১০০০ গ্রাম` | `Wholesale (75.00) == Costing (75.00)` (0% wholesale margin) |
| 80 | `চিয়া সিড ১০০ গ্রাম` | `Showroom (70.00) == MRP (70.00)` |
| 81 | `চিয়া সিড ২৫০ গ্রাম` | `Showroom (170.00) == MRP (170.00)` |

---

## Generated Deliverables
1. [HISHNA_AGRO_SOURCE_AUDIT.md](file:///Users/macminim4/Projects/Stock_Mate/HISHNA_AGRO_SOURCE_AUDIT.md) — This complete Phase 1–5 audit & dry-run report.
2. [HISHNA_AGRO_PRODUCT_IMPORT_MAPPING.xlsx](file:///Users/macminim4/Projects/Stock_Mate/HISHNA_AGRO_PRODUCT_IMPORT_MAPPING.xlsx) — Full Excel mapping workbook (`Summary`, `Categories`, `Products_Import_Mapping`, `Non_Product_Rows`).
3. [HISHNA_AGRO_IMAGE_MAPPING.csv](file:///Users/macminim4/Projects/Stock_Mate/HISHNA_AGRO_IMAGE_MAPPING.csv) — UTF-8 CSV mapping all 80 products and 4 categories to their image paths & match statuses.
