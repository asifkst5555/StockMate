# StockMate — Lounge By Hishna Option B Implementation Validation & Conversion Plan

**Date:** 2026-12-04  
**Target Store:** `Lounge By Hishna` (Store ID: `1062`, Tenant: `7b5237f6-b0b5-4f2b-a554-59a772aeefca`, Admin: `admin@hishna.com`)  
**Mode:** **VALIDATION ONLY — Zero production changes executed**

---

## 1. Architecture & Single-Variation Validation Summary

1. **Single-Variation Variable Product Support (`VERIFIED`):**
   - `ConvertSingleToVariableRequest.php` (`line 19`) defines `'new_variations' => 'nullable|array|max:100'`.
   - `VariableProductService::convertSingleToVariable()` (`lines 95–195`) supports `new_variations = []`: it locks `MainProduct`, resolves/creates `Variation` (`Variant`, `id=2` in Store 1062) + `VariationType` (`1:1` or `1:2`), creates `VariationProduct` linking the **existing** `Product` (`product_id`, `main_product_id`, `code`, `product_code`, `product_price`, `image`, `manage_stocks`, `sale_items` untouched), and updates `main_products.product_type = 2`.
   - Production Store `1062` already has an active 1-variation Variable Product (`LBH-076` `Moong Daal`, `product_id=2109`, `product_type=2`, `Variant = 1:1`), confirming live store compatibility.

2. **Isolated Local End-to-End Test (`PASS`):**
   - Added and ran `tests/Feature/SingleVariationOptionBValidationTest.php` (`1/1 PASS`, `0.51s`, isolated SQLite `:memory:`):
     - Converted Single Products (`1:1` with existing historical `SaleItem`, and `1:2`) into 1-variation Variable Products (`new_variations = []`).
     - Verified original `Product ID`, `MainProduct ID`, `SKU`, `barcode`, `product_price`, `manage_stocks`, and historical `SaleItem` remained intact.
     - Verified POS search (`/api/products`), POS checkout (`/api/sales`), stock deduction (`1000 → 998`, `1000 → 999`, unrelated `1000` untouched), Invoice Detail (`/api/sale-info/{id}`), Sales list (`/api/sales`), and Sale PDF (`/api/sale-pdf-download/{id}`) all worked cleanly.

3. **Scope Breakdown (`60` Matched Items + `23` Untouched Items):**
   - **Convertible with Exact Excel Portion (`58` items):** `34` × `1:1` + `24` × `1:2`.
   - **Breakfast Combos (`2` items — `LBH-008`, `LBH-009`):** `Breakfast Combos` worksheet has **no `Portion` column** (only `Included Items` description). Per rules, **no portion name is invented** — recommended to **HOLD (keep as Single Products)** unless you specify a portion label (e.g. `1:1`).
   - **Slash-Spacing Matches (`3` items — `LBH-067`, `LBH-068`, `LBH-069`):** Matched explicitly without renaming existing DB names (`Cappuccino (Hot / Cold)`, `Caramel Latte (Hot / Cold)`, `Americano (Hot / Cold)`).
   - **Existing Historical Sale Impact:** `SA_111432` (`product_id=2035`, `LBH-002 Classic Beef Bhuna`) is preserved intact because `product_id` does not change. (`SA_111431` is on `LBH-017` which is outside the 60 Excel items.)
   - **Additional `23` Products (`LBH-010`–`LBH-019`, `LBH-071`–`LBH-083`):** Left 100% untouched.

---

## 2. Product-by-Product Conversion Plan (`60` Matched Items)

| # | Product ID / Main ID | SKU / Barcode | Parent Product Name (DB) | Excel Portion | Excel Price | StockMate Price | Existing Stock | Proposed Variable Product Structure | Conflicts / Notes |
|---:|---|---|---|---|---:|---:|---:|---|---|
| 1 | 2034 / 2034 | `LBH-001` / `894200001` | Special Bhuna Khichuri | `1:1` | ৳40.00 | ৳40.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:1` (keep ID/SKU/price/stock) | None |
| 2 | 2035 / 2035 | `LBH-002` / `894200002` | Classic Beef Bhuna | `1:1` | ৳180.00 | ৳180.00 | 999 | Variable (`product_type=2`), 1 Variation: `Variant = 1:1` (keep ID/SKU/price/stock) | Historical Sale #432 (qty 1) |
| 3 | 2036 / 2036 | `LBH-003` / `894200003` | Fried Egg | `1:1` | ৳20.00 | ৳20.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:1` (keep ID/SKU/price/stock) | None |
| 4 | 2037 / 2037 | `LBH-004` / `894200004` | Begun Bhaji | `1:1` | ৳15.00 | ৳15.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:1` (keep ID/SKU/price/stock) | None |
| 5 | 2038 / 2038 | `LBH-005` / `894200005` | Alu Bhorta | `1:1` | ৳20.00 | ৳20.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:1` (keep ID/SKU/price/stock) | None |
| 6 | 2039 / 2039 | `LBH-006` / `894200006` | Mixed Vegetable Bhaji | `1:1` | ৳20.00 | ৳20.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:1` (keep ID/SKU/price/stock) | None |
| 7 | 2040 / 2040 | `LBH-007` / `894200007` | Ruti | `1:1` | ৳15.00 | ৳15.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:1` (keep ID/SKU/price/stock) | None |
| 8 | 2053 / 2053 | `LBH-020` / `894200020` | Kacchi Biryani (Basmati) | `1:1` | ৳250.00 | ৳250.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:1` (keep ID/SKU/price/stock) | None |
| 9 | 2054 / 2054 | `LBH-021` / `894200021` | Kacchi Biryani (Chinigura) | `1:1` | ৳200.00 | ৳200.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:1` (keep ID/SKU/price/stock) | None |
| 10 | 2055 / 2055 | `LBH-022` / `894200022` | Chicken Biryani (With Egg) | `1:1` | ৳180.00 | ৳180.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:1` (keep ID/SKU/price/stock) | None |
| 11 | 2056 / 2056 | `LBH-023` / `894200023` | Morog Polao (With Egg) | `1:1` | ৳160.00 | ৳160.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:1` (keep ID/SKU/price/stock) | None |
| 12 | 2057 / 2057 | `LBH-024` / `894200024` | Traditional Beef Tehari | `1:1` | ৳100.00 | ৳100.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:1` (keep ID/SKU/price/stock) | None |
| 13 | 2058 / 2058 | `LBH-025` / `894200025` | Plain Polao | `1:1` | ৳70.00 | ৳70.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:1` (keep ID/SKU/price/stock) | None |
| 14 | 2059 / 2059 | `LBH-026` / `894200026` | Royal Chicken Roast | `1:1` | ৳120.00 | ৳120.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:1` (keep ID/SKU/price/stock) | None |
| 15 | 2060 / 2060 | `LBH-027` / `894200027` | Signature Jali Kebab | `1:1` | ৳50.00 | ৳50.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:1` (keep ID/SKU/price/stock) | None |
| 16 | 2061 / 2061 | `LBH-028` / `894200028` | Thai Fried Rice | `1:2` | ৳200.00 | ৳200.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:2` (keep ID/SKU/price/stock) | None |
| 17 | 2062 / 2062 | `LBH-029` / `894200029` | Crispy Thai Chicken | `1:2` | ৳160.00 | ৳160.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:2` (keep ID/SKU/price/stock) | None |
| 18 | 2063 / 2063 | `LBH-030` / `894200030` | Thai Chicken Masala | `1:2` | ৳220.00 | ৳220.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:2` (keep ID/SKU/price/stock) | None |
| 19 | 2064 / 2064 | `LBH-031` / `894200031` | Chicken Manchurian | `1:2` | ৳220.00 | ৳220.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:2` (keep ID/SKU/price/stock) | None |
| 20 | 2065 / 2065 | `LBH-032` / `894200032` | Cashew Nut Salad | `1:2` | ৳250.00 | ৳250.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:2` (keep ID/SKU/price/stock) | None |
| 21 | 2066 / 2066 | `LBH-033` / `894200033` | Thai Soup | `1:2` | ৳250.00 | ৳250.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:2` (keep ID/SKU/price/stock) | None |
| 22 | 2067 / 2067 | `LBH-034` / `894200034` | Tom Yum Soup | `1:2` | ৳350.00 | ৳350.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:2` (keep ID/SKU/price/stock) | None |
| 23 | 2068 / 2068 | `LBH-035` / `894200035` | Masala Fried Rice, Chicken Fry, Cold Drinks | `1:1` | ৳200.00 | ৳200.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:1` (keep ID/SKU/price/stock) | None |
| 24 | 2069 / 2069 | `LBH-036` / `894200036` | Crab Fry | `1:2` | ৳200.00 | ৳200.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:2` (keep ID/SKU/price/stock) | None |
| 25 | 2070 / 2070 | `LBH-037` / `894200037` | Crab Masala | `1:2` | ৳250.00 | ৳250.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:2` (keep ID/SKU/price/stock) | None |
| 26 | 2071 / 2071 | `LBH-038` / `894200038` | Squid Fry (Calamari) | `1:2` | ৳200.00 | ৳200.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:2` (keep ID/SKU/price/stock) | None |
| 27 | 2072 / 2072 | `LBH-039` / `894200039` | Octopus Fry | `1:2` | ৳400.00 | ৳400.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:2` (keep ID/SKU/price/stock) | None |
| 28 | 2073 / 2073 | `LBH-040` / `894200040` | Pomfret Fry | `1:2` | ৳200.00 | ৳200.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:2` (keep ID/SKU/price/stock) | None |
| 29 | 2074 / 2074 | `LBH-041` / `894200041` | Lotia Fry | `1:2` | ৳200.00 | ৳200.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:2` (keep ID/SKU/price/stock) | None |
| 30 | 2075 / 2075 | `LBH-042` / `894200042` | Prawn Fry/Masala (4 pcs) | `1:2` | ৳350.00 | ৳350.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:2` (keep ID/SKU/price/stock) | None |
| 31 | 2076 / 2076 | `LBH-043` / `894200043` | Seafood Fried Rice | `1:2` | ৳330.00 | ৳330.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:2` (keep ID/SKU/price/stock) | None |
| 32 | 2077 / 2077 | `LBH-044` / `894200044` | Hishna Special Seafood Bucket | `1:2` | ৳700.00 | ৳700.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:2` (keep ID/SKU/price/stock) | None |
| 33 | 2078 / 2078 | `LBH-045` / `894200045` | Crispy Chicken Burger | `1:1` | ৳150.00 | ৳150.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:1` (keep ID/SKU/price/stock) | None |
| 34 | 2079 / 2079 | `LBH-046` / `894200046` | Chicken Cheese Burger | `1:1` | ৳200.00 | ৳200.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:1` (keep ID/SKU/price/stock) | None |
| 35 | 2080 / 2080 | `LBH-047` / `894200047` | Naga Chicken Burger | `1:1` | ৳210.00 | ৳210.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:1` (keep ID/SKU/price/stock) | None |
| 36 | 2081 / 2081 | `LBH-048` / `894200048` | Fried Chicken (2 pcs) | `1:2` | ৳160.00 | ৳160.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:2` (keep ID/SKU/price/stock) | None |
| 37 | 2082 / 2082 | `LBH-049` / `894200049` | Chicken Wings (4 pcs) | `1:2` | ৳140.00 | ৳140.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:2` (keep ID/SKU/price/stock) | None |
| 38 | 2083 / 2083 | `LBH-050` / `894200050` | Chicken Popcorn | `1:2` | ৳180.00 | ৳180.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:2` (keep ID/SKU/price/stock) | None |
| 39 | 2084 / 2084 | `LBH-051` / `894200051` | Fried Momo (4 pcs) | `1:2` | ৳120.00 | ৳120.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:2` (keep ID/SKU/price/stock) | None |
| 40 | 2085 / 2085 | `LBH-052` / `894200052` | Naga Special Momo (4 Pcs) | `1:2` | ৳150.00 | ৳150.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:2` (keep ID/SKU/price/stock) | None |
| 41 | 2086 / 2086 | `LBH-053` / `894200053` | Chicken Shawarma Wrap | `1:1` | ৳180.00 | ৳180.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:1` (keep ID/SKU/price/stock) | None |
| 42 | 2087 / 2087 | `LBH-054` / `894200054` | Chicken Chowmein | `1:2` | ৳220.00 | ৳220.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:2` (keep ID/SKU/price/stock) | None |
| 43 | 2088 / 2088 | `LBH-055` / `894200055` | Creamy Chicken Pasta | `1:2` | ৳150.00 | ৳150.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:2` (keep ID/SKU/price/stock) | None |
| 44 | 2089 / 2089 | `LBH-056` / `894200056` | Oven Baked Pasta | `1:2` | ৳180.00 | ৳180.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:2` (keep ID/SKU/price/stock) | None |
| 45 | 2090 / 2090 | `LBH-057` / `894200057` | Red Sauce Pasta | `1:2` | ৳200.00 | ৳200.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:2` (keep ID/SKU/price/stock) | None |
| 46 | 2091 / 2091 | `LBH-058` / `894200058` | French Fries | `1:2` | ৳120.00 | ৳120.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:2` (keep ID/SKU/price/stock) | None |
| 47 | 2092 / 2092 | `LBH-059` / `894200059` | Masala Fries | `1:2` | ৳140.00 | ৳140.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:2` (keep ID/SKU/price/stock) | None |
| 48 | 2093 / 2093 | `LBH-060` / `894200060` | Cheesy Fries | `1:2` | ৳180.00 | ৳180.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:2` (keep ID/SKU/price/stock) | None |
| 49 | 2094 / 2094 | `LBH-061` / `894200061` | Regular Meat Box | `1:1` | ৳150.00 | ৳150.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:1` (keep ID/SKU/price/stock) | None |
| 50 | 2095 / 2095 | `LBH-062` / `894200062` | Lime Soda | `1:1` | ৳100.00 | ৳100.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:1` (keep ID/SKU/price/stock) | None |
| 51 | 2096 / 2096 | `LBH-063` / `894200063` | Virgin Mojito | `1:1` | ৳150.00 | ৳150.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:1` (keep ID/SKU/price/stock) | None |
| 52 | 2097 / 2097 | `LBH-064` / `894200064` | Fresh Juice (Seasonal Fruits) | `1:1` | ৳150.00 | ৳150.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:1` (keep ID/SKU/price/stock) | None |
| 53 | 2098 / 2098 | `LBH-065` / `894200065` | KitKat Milkshake | `1:1` | ৳200.00 | ৳200.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:1` (keep ID/SKU/price/stock) | None |
| 54 | 2099 / 2099 | `LBH-066` / `894200066` | Oreo Milkshake | `1:1` | ৳200.00 | ৳200.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:1` (keep ID/SKU/price/stock) | None |
| 55 | 2100 / 2100 | `LBH-067` / `894200067` | Cappuccino (Hot / Cold) | `1:1` | ৳180.00 | ৳180.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:1` (keep ID/SKU/price/stock) | Slash-spacing match (`Cappuccino (Hot/Cold)` ↔ `Cappuccino (Hot / Cold)`); keep DB name |
| 56 | 2101 / 2101 | `LBH-068` / `894200068` | Caramel Latte (Hot / Cold) | `1:1` | ৳180.00 | ৳180.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:1` (keep ID/SKU/price/stock) | Slash-spacing match (`Caramel Latte (Hot/Cold)` ↔ `Caramel Latte (Hot / Cold)`); keep DB name |
| 57 | 2102 / 2102 | `LBH-069` / `894200069` | Americano (Hot / Cold) | `1:1` | ৳180.00 | ৳180.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:1` (keep ID/SKU/price/stock) | Slash-spacing match (`Americano (Hot/Cold)` ↔ `Americano (Hot / Cold)`); keep DB name |
| 58 | 2103 / 2103 | `LBH-070` / `894200070` | Regular Coffee | `1:1` | ৳80.00 | ৳80.00 | 1,000 | Variable (`product_type=2`), 1 Variation: `Variant = 1:1` (keep ID/SKU/price/stock) | None |
| 59 | 2041 / 2041 | `LBH-008` / `894200008` | Special Bhuna Khichuri Combo | *(None — Combo)* | ৳85.00 | ৳85.00 | 1,000 | HOLD — Keep Single Product (`product_type=1`) unless portion approved | No Portion column in `Breakfast Combos` sheet |
| 60 | 2042 / 2042 | `LBH-009` / `894200009` | Beef Bhuna Khichuri Combo | *(None — Combo)* | ৳120.00 | ৳120.00 | 1,000 | HOLD — Keep Single Product (`product_type=1`) unless portion approved | No Portion column in `Breakfast Combos` sheet |

---

**STOPPING AT APPROVAL GATE.** No production changes have been executed. Please confirm if you approve converting the `58` items (`34` × `1:1`, `24` × `1:2`) and whether the `2` Breakfast Combos (`LBH-008`, `LBH-009`) should remain Single Products or receive a specific portion label.
