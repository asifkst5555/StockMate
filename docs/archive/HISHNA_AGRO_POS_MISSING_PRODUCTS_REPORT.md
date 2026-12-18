# HISHNA AGRO FOOD — POS MISSING PRODUCTS REPORT

**Tenant:** Hishna Agro Food (`05322b3a-3170-45e2-9ac7-c56ca23ab23f`)  
**Total Admin DB Products:** `80` (`id=2117`–`2196`)

---

## 1. Why Products Are Missing from POS

1. **Bug in `ProductAPIController::index()` (Line 80):**
   Unconstrained `'stock'` in `$products->with([...])` overwrites the `warehouse_id`-constrained `'stock'` closure (`lines 61–65`), causing `GET /api/products?warehouse_id=732` (Restaurant) to return Home (`731`) stock quantities in `attributes.stock`.
2. **POS Setting `show_pos_stock_product = "false"` (`Product.js:185-190`):**
   Hides all products where `attributes.stock.quantity <= 0`.

## 2. Exact Breakdown by Warehouse

- **Home Warehouse (`731`) — 29 visible / 51 hidden (`Home = 0`)**
  - All `29` products with `Home > 0` are visible; `51` products with `Home = 0` are hidden by `show_pos_stock_product = "false"`.
- **Restaurant Warehouse (`732`) — Expected: 27 visible / 53 hidden; Actual (due to Bug #1): shows the 29 Home-stocked products instead!**
  - **18 products have positive stock in Restaurant (`732`) but `0` in Home (`731`), so they are wrongly hidden in Restaurant POS (`stock_qty=0` from `731`):**
    - `2118` মরিচের গুঁড়া (কৌটা) ২০০ গ্রাম (`Rest=2, Home=0`)
    - `2126` জিরা গুঁড়া (কৌটা) ২০০ গ্রাম (`Rest=2, Home=0`)
    - `2130` মরিচের গুঁড়া (পাউস) ১০০ গ্রাম (`Rest=3, Home=0`)
    - `2132` মরিচের গুঁড়া (পাউস) ৫০০ গ্রাম (`Rest=1, Home=0`)
    - `2136` হলুদের গুঁড়া (পাউস) ২০০ গ্রাম (`Rest=6, Home=0`)
    - `2139` ধনিয়ার গুঁড়া (পাউস) ৫০ গ্রাম (`Rest=6, Home=0`)
    - `2141` ধনিয়ার গুঁড়া (পাউস) ২০০ গ্রাম (`Rest=12, Home=0`)
    - `2144` জিরার গুঁড়া (পাউস) ৫০ গ্রাম (`Rest=16, Home=0`)
    - `2145` জিরার গুঁড়া (পাউস) ১০০ গ্রাম (`Rest=30, Home=0`)
    - `2147` জিরার গুঁড়া (পাউস) ৫০০ গ্রাম (`Rest=1, Home=0`)
    - `2155` দেশি সরিষার তেল (ঘানি) ২০০ মিঃলিঃ (`Rest=10, Home=0`)
    - `2175` কালিজিরা মধু ৫০০ গ্রাম (`Rest=1, Home=0`)
    - `2177` বিন্নি চাল ৫০০ গ্রাম (`Rest=5, Home=0`)
    - `2181` বাটার অয়েল ঘি (`Rest=24, Home=0`)
    - `2189` অশগন্ধা মূল পাউডার (`Rest=9, Home=0`)
    - `2190` মরিঙ্গা পাউডার (`Rest=8, Home=0`)
    - `2191` আলকুশি পাউডার (`Rest=13, Home=0`)
    - `2192` মেথি পাউডার (`Rest=6, Home=0`)
  - **33 products have `0` stock in BOTH Home (`731`) and Restaurant (`732`)**, so they are hidden whenever `show_pos_stock_product = "false"`.
- **Pagination (`page[size]=30`):** When `show_pos_stock_product` is enabled (`"true"`), scrolling/Load More loads all `80` products across 3 pages (`30 + 30 + 20`).
