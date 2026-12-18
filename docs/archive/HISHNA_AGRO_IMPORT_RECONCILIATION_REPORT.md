# Hishna Agro Food — Production Import Reconciliation Report (Phases 6–9)

**Production Target:** `https://pos.ddgbd.com`  
**Store:** `Hishna Agro Food` (`store_id = 1063`, `status = 1`)  
**Tenant ID:** `05322b3a-3170-45e2-9ac7-c56ca23ab23f`  
**Store Admin:** `admin@hishna.com` (`user_id = 1159`, `status = 1`)  
**Source Workbook:** `Hishna_Agro_food/product-list-with-price-2026.xlsx`  
**Staging Cleanup:** `/tmp/hishna_import_source/` removed from production after verification.

---

## 1. Pre-Import Production Backup (Phase 6)
- **Backup File:** `/home/u776743488/backups/pos_ddgbd_pre_hishna_import_20261202_190024.sql.gz`
- **Size:** `229K`
- **Verification:** `gzip -t` passed (`GZIP_OK`); dump footer confirmed (`-- Dump completed on 2026-12-02 19:00:25`).

---

## 2. Import Reconciliation Counts (Phase 7 & 8)

| Entity / Metric | Created | Skipped | Failed | Notes |
|---|---:|---:|---:|---|
| **Product Categories** (`product_categories`) | 4 | 0 | 0 | `গুড়া মসলা`, `চাল, ডাল ও খাদ্যশস্য`, `ভেষজ ও স্বাস্থ্য সুরক্ষা`, `সরিষার তেল, ঘি ও মধু` |
| **Category Images** (`ProductCategory::PATH`) | 4 | 0 | 0 | All 4 `.webp` files verified on disk (`catsOk = 4`) |
| **Units** (`units`) | 3 | 0 | 0 | `Gram` (`g`), `ML` (`ml`), `Piece` (`pc`) scoped to tenant |
| **Brands** (`brands`) | 1 | 0 | 0 | `Hishna Agro Food` scoped to tenant |
| **Main Products** (`main_products`) | 80 | 0 | 0 | `HAF-0001` through `HAF-0080` |
| **Products** (`products`) | 80 | 0 | 0 | All 80 audited product rows (`Master List` R2–R81) |
| **Product Images Attached** (`Product::PATH` & `MainProduct::PATH`) | 72 | 0 | 0 | All 72 verified on disk (`prodsOk = 72`, `mainsOk = 72`) |
| **Products Imported Without Image** (`UNMATCHED`) | 8 | 0 | 0 | Imported cleanly with no fallback/wrong image |
| **Non-Product / Summary Rows Excluded** | — | 2 | 0 | Row 82 (`ডেলিভারি চার্জ`), Row 83 (`ডিসকাউন্ট`) |
| **Opening Stock Rows** (`manage_stocks`) | 0 | — | 0 | No fake opening stock created |

---

## 3. Production Database & Media Verification (Phase 9)

### 3.1 Category Distribution in Production DB
| Category | Category ID | Product Count |
|---|---:|---:|
| `গুড়া মসলা` | 435 | 37 |
| `চাল, ডাল ও খাদ্যশস্য` | 436 | 8 |
| `ভেষজ ও স্বাস্থ্য সুরক্ষা` | 437 | 13 |
| `সরিষার তেল, ঘি ও মধু` | 438 | 22 |
| **Total** | | **80** |

### 3.2 Spot-Checked Records & Preserved Prices
All four price fields (`product_cost`, `product_price` MRP, `showroom_price`, `wholesale_price`) were preserved without silent modification:
- `HAF-0001` (`মরিচের গুঁড়া (কৌটা) ১০০ গ্রাম`): Cost `35`, MRP `75`, Showroom `60`, Wholesale `55`, `has_image = true`
- `HAF-0033` (`মরিচের গুঁড়া (লুজ) ১০০০ গ্রাম`): Cost `175`, MRP `400`, Showroom `320`, Wholesale `250`, `has_image = false`
- `HAF-0048` (`দেশি+এলসি (৫০/৫০) সরিষার তেল (স্পিলার) ৫০০ মিঃলিঃ`): Cost `104.25`, MRP `125`, Showroom `100`, Wholesale `125.1`, `has_image = false`
- `HAF-0060` (`মসুরের ডাল ১০০০ গ্রাম`): Cost `146`, MRP `180`, Showroom `165`, Wholesale `155`, `has_image = false`
- `HAF-0064` (`আমনের চাল (হাফ ফাইবার) ১০০০ গ্রাম`): Cost `75`, MRP `110`, Showroom `88`, Wholesale `75`, `has_image = true`
- `HAF-0079` (`চিয়া সিড ১০০ গ্রাম`): Cost `56`, MRP `70`, Showroom `70`, Wholesale `65`, `has_image = true`
- `HAF-0080` (`চিয়া সিড ২৫০ গ্রাম`): Cost `140`, MRP `170`, Showroom `170`, Wholesale `165`, `has_image = true`

### 3.3 Disk & Public URL Verification
- Verified `4/4` category images, `72/72` `Product` images, and `72/72` `MainProduct` images exist on disk via `Media::getPath()`, e.g.:
  - Disk: `/home/u776743488/domains/ddgbd.com/public_html/pos/uploads/product/206/মরিচের_গুঁড়া_(কৌটা).webp`
  - Public URL: `https://pos.ddgbd.com/uploads/product/206/মরিচের_গুঁড়া_(কৌটা).webp`
