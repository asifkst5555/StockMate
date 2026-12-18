# StockMate — Lounge By Hishna Final 83-Product Variable Conversion Report

**Date:** 2026-12-04  
**Target Store:** `Lounge By Hishna` (Store ID: `1062`)  
**Tenant ID:** `7b5237f6-b0b5-4f2b-a554-59a772aeefca`  
**Admin User:** `admin@hishna.com` (User ID: `1159`)  
**Final Status:** **`ALL 83 PRODUCTS CONVERTED & VERIFIED`**

---

## 1. Executive Summary & Exact Scope Breakdown

All **83** existing products in Store `1062` are now Variable Products (`product_type = 2`, `0` Single Products remaining, `0` failed/skipped conversions, `0` duplicate Parent Products or Variations):

| Group | Count | Assigned Variation | Notes |
|---|---:|---|---|
| Excel `Menu Items` (`1:1`) | `30` | `1:1` | Exact match to attached Excel (`Menu Items` rows with `1:1`) |
| Excel `Menu Items` (`1:2`) | `28` | `1:2` | Exact match to attached Excel (`Menu Items` rows with `1:2`)* |
| Remaining Non-Beverage (incl. `2` Breakfast Combos) | `18` | `1:1` | `LBH-008`–`009` (`Breakfast Combos`, no Portion column) + `LBH-010`–`019` (`Lunch & Dinner`) + `LBH-071`–`076` (`Parcel Delivery`) |
| `Beverage` Category (`id=434`) | `7` | `1 pcs` | `LBH-077`–`LBH-083` (`Mojo`, `Mojo Can`, `Fanta`, `Coca Cola`, `Sprite`, `MUM Water 500 ml`, `MUM Water 1000 ml`) |
| **Total** | **`83`** | **`48` × `1:1`, `28` × `1:2`, `7` × `1 pcs`** | **`ok=83, fail=0`** |

> *Note on Excel `1:1` vs `1:2` count: Direct parsing of `The_Lounge_by_Hishna_Menu_Extract.xlsx` (`Menu Items` sheet, 58 rows) confirms **`30` items have Portion `1:1`** and **`28` items have Portion `1:2`** (rather than 34 / 24). Per the Final Rule ("The attached Excel determines the 58 menu items' exact portions"), all 58 items were mapped strictly from the Excel rows (`30` × `1:1`, `28` × `1:2`).*

---

## 2. Backups & Integrity Verification

- **Pre-Conversion Backup (82 Single → Variable):**
  - `/home/u776743488/backups/hishna_conv_20261204_094345/db_backup.sql.gz` (`241K`, `gzip -t` OK, `SHA-256: f9256a2e89b3d21256306a29ee1ce18bb960d241fe8bd1501b3b24d5dbad27ee`)
- **Pre-`1:2` Final Mapping Backup:**
  - `/home/u776743488/backups/hishna_final_conv_20261204_094820/db_backup.sql.gz` (`241K`, `gzip -t` OK, `SHA-256: 44d31a8c40199f6e1ae0586f75d1d7dda4b42edf238eb542b4943c72a0bc7b5c`)

---

## 3. Data Preservation & Isolation Verification

- **Product & MainProduct Counts:** `83` `main_products` (`product_type = 2`), `83` `products`, `83` `variation_products` (`0` duplicates).
- **Existing Variable Product Preserved:** `LBH-076` (`Moong Daal`, `id=2109`, `Parcel Delivery`) retained its original `VariationProduct` (`1:1`).
- **Prices:** All `58` Excel prices verified `0` BDT difference; all `25` remaining database prices unchanged.
- **SKUs & Barcodes:** All `83` SKUs (`LBH-001`–`LBH-083`) and barcodes (`894200001`–`894200083`) preserved unchanged.
- **Stock Preservation:** `83` `manage_stocks` rows, total quantity `82,997` unchanged (`0` direct stock mutations).
- **Historical Transactions:** `2` sales (`SA_111431` `৳300`, `SA_111432` `৳180`), `2` `sale_items` (`product_id=2050`, `product_id=2035`), `0` purchases preserved intact.
- **Tenant Isolation:** Other tenants' `products` (`1,044`) and `main_products` (`1,001`) untouched.

---

## 4. Complete 83-Product Final Mapping & Verification Table

| # | Product ID | Main ID | VarProd ID | VarType ID | SKU | Product Name | DB Category | Match Status | Excel Portion | Assigned Variation | Price (BDT) | Stock |
|---:|---:|---:|---:|---:|---|---|---|---|---|---|---:|---:|
| 1 | 2034 | 2034 | 98 | 13 | `LBH-001` | Special Bhuna Khichuri | BreakFast | Excel Menu Item | 1:1 | `1:1` | ৳40.00 | 1,000 |
| 2 | 2035 | 2035 | 99 | 13 | `LBH-002` | Classic Beef Bhuna | BreakFast | Excel Menu Item | 1:1 | `1:1` | ৳180.00 | 999 |
| 3 | 2036 | 2036 | 100 | 13 | `LBH-003` | Fried Egg | BreakFast | Excel Menu Item | 1:1 | `1:1` | ৳20.00 | 1,000 |
| 4 | 2037 | 2037 | 101 | 13 | `LBH-004` | Begun Bhaji | BreakFast | Excel Menu Item | 1:1 | `1:1` | ৳15.00 | 1,000 |
| 5 | 2038 | 2038 | 102 | 13 | `LBH-005` | Alu Bhorta | BreakFast | Excel Menu Item | 1:1 | `1:1` | ৳20.00 | 1,000 |
| 6 | 2039 | 2039 | 103 | 13 | `LBH-006` | Mixed Vegetable Bhaji | BreakFast | Excel Menu Item | 1:1 | `1:1` | ৳20.00 | 1,000 |
| 7 | 2040 | 2040 | 104 | 13 | `LBH-007` | Ruti | BreakFast | Excel Menu Item | 1:1 | `1:1` | ৳15.00 | 1,000 |
| 8 | 2041 | 2041 | 105 | 13 | `LBH-008` | Special Bhuna Khichuri Combo | BreakFast | Excel Combo (No Portion) | — | `1:1` | ৳85.00 | 1,000 |
| 9 | 2042 | 2042 | 106 | 13 | `LBH-009` | Beef Bhuna Khichuri Combo | BreakFast | Excel Combo (No Portion) | — | `1:1` | ৳120.00 | 1,000 |
| 10 | 2043 | 2043 | 107 | 13 | `LBH-010` | Steamed Rice | Lunch & Dinner | Remaining (Non-Beverage) | — | `1:1` | ৳25.00 | 1,000 |
| 11 | 2044 | 2044 | 108 | 13 | `LBH-011` | Mutton Kosha | Lunch & Dinner | Remaining (Non-Beverage) | — | `1:1` | ৳200.00 | 1,000 |
| 12 | 2045 | 2045 | 109 | 13 | `LBH-012` | Beef Bhuna | Lunch & Dinner | Remaining (Non-Beverage) | — | `1:1` | ৳180.00 | 1,000 |
| 13 | 2046 | 2046 | 110 | 13 | `LBH-013` | Chicken Curry (Sonali) | Lunch & Dinner | Remaining (Non-Beverage) | — | `1:1` | ৳135.00 | 1,000 |
| 14 | 2047 | 2047 | 111 | 13 | `LBH-014` | Rui Mach Bhuna | Lunch & Dinner | Remaining (Non-Beverage) | — | `1:1` | ৳100.00 | 1,000 |
| 15 | 2048 | 2048 | 112 | 13 | `LBH-015` | Plain Daal | Lunch & Dinner | Remaining (Non-Beverage) | — | `1:1` | ৳20.00 | 1,000 |
| 16 | 2049 | 2049 | 113 | 13 | `LBH-016` | Rice, Daal, Vegetable, Chicken (Sonali) Combo | Lunch & Dinner | Remaining (Non-Beverage) | — | `1:1` | ৳120.00 | 1,000 |
| 17 | 2050 | 2050 | 114 | 13 | `LBH-017` | Rice, Daal, Vegetable, Fish Combo | Lunch & Dinner | Remaining (Non-Beverage) | — | `1:1` | ৳120.00 | 998 |
| 18 | 2051 | 2051 | 115 | 13 | `LBH-018` | Rice, Daal, Vegetable, Beef Combo | Lunch & Dinner | Remaining (Non-Beverage) | — | `1:1` | ৳130.00 | 1,000 |
| 19 | 2052 | 2052 | 116 | 13 | `LBH-019` | Rice, Daal, Vegetable, Mutton Combo | Lunch & Dinner | Remaining (Non-Beverage) | — | `1:1` | ৳150.00 | 1,000 |
| 20 | 2053 | 2053 | 117 | 13 | `LBH-020` | Kacchi Biryani (Basmati) | Biryani | Excel Menu Item | 1:1 | `1:1` | ৳250.00 | 1,000 |
| 21 | 2054 | 2054 | 118 | 13 | `LBH-021` | Kacchi Biryani (Chinigura) | Biryani | Excel Menu Item | 1:1 | `1:1` | ৳200.00 | 1,000 |
| 22 | 2055 | 2055 | 119 | 13 | `LBH-022` | Chicken Biryani (With Egg) | Biryani | Excel Menu Item | 1:1 | `1:1` | ৳180.00 | 1,000 |
| 23 | 2056 | 2056 | 120 | 13 | `LBH-023` | Morog Polao (With Egg) | Biryani | Excel Menu Item | 1:1 | `1:1` | ৳160.00 | 1,000 |
| 24 | 2057 | 2057 | 121 | 13 | `LBH-024` | Traditional Beef Tehari | Biryani | Excel Menu Item | 1:1 | `1:1` | ৳100.00 | 1,000 |
| 25 | 2058 | 2058 | 122 | 13 | `LBH-025` | Plain Polao | Biryani | Excel Menu Item | 1:1 | `1:1` | ৳70.00 | 1,000 |
| 26 | 2059 | 2059 | 123 | 13 | `LBH-026` | Royal Chicken Roast | Biryani | Excel Menu Item | 1:1 | `1:1` | ৳120.00 | 1,000 |
| 27 | 2060 | 2060 | 124 | 13 | `LBH-027` | Signature Jali Kebab | Biryani | Excel Menu Item | 1:1 | `1:1` | ৳50.00 | 1,000 |
| 28 | 2061 | 2061 | 125 | 15 | `LBH-028` | Thai Fried Rice | Thai Food | Excel Menu Item | 1:2 | `1:2` | ৳200.00 | 1,000 |
| 29 | 2062 | 2062 | 126 | 15 | `LBH-029` | Crispy Thai Chicken | Thai Food | Excel Menu Item | 1:2 | `1:2` | ৳160.00 | 1,000 |
| 30 | 2063 | 2063 | 127 | 15 | `LBH-030` | Thai Chicken Masala | Thai Food | Excel Menu Item | 1:2 | `1:2` | ৳220.00 | 1,000 |
| 31 | 2064 | 2064 | 128 | 15 | `LBH-031` | Chicken Manchurian | Thai Food | Excel Menu Item | 1:2 | `1:2` | ৳220.00 | 1,000 |
| 32 | 2065 | 2065 | 129 | 15 | `LBH-032` | Cashew Nut Salad | Thai Food | Excel Menu Item | 1:2 | `1:2` | ৳250.00 | 1,000 |
| 33 | 2066 | 2066 | 130 | 15 | `LBH-033` | Thai Soup | Thai Food | Excel Menu Item | 1:2 | `1:2` | ৳250.00 | 1,000 |
| 34 | 2067 | 2067 | 131 | 15 | `LBH-034` | Tom Yum Soup | Thai Food | Excel Menu Item | 1:2 | `1:2` | ৳350.00 | 1,000 |
| 35 | 2068 | 2068 | 132 | 13 | `LBH-035` | Masala Fried Rice, Chicken Fry, Cold Drinks | Thai Food | Excel Menu Item | 1:1 | `1:1` | ৳200.00 | 1,000 |
| 36 | 2069 | 2069 | 133 | 15 | `LBH-036` | Crab Fry | Sea Food | Excel Menu Item | 1:2 | `1:2` | ৳200.00 | 1,000 |
| 37 | 2070 | 2070 | 134 | 15 | `LBH-037` | Crab Masala | Sea Food | Excel Menu Item | 1:2 | `1:2` | ৳250.00 | 1,000 |
| 38 | 2071 | 2071 | 135 | 15 | `LBH-038` | Squid Fry (Calamari) | Sea Food | Excel Menu Item | 1:2 | `1:2` | ৳200.00 | 1,000 |
| 39 | 2072 | 2072 | 136 | 15 | `LBH-039` | Octopus Fry | Sea Food | Excel Menu Item | 1:2 | `1:2` | ৳400.00 | 1,000 |
| 40 | 2073 | 2073 | 137 | 15 | `LBH-040` | Pomfret Fry | Sea Food | Excel Menu Item | 1:2 | `1:2` | ৳200.00 | 1,000 |
| 41 | 2074 | 2074 | 138 | 15 | `LBH-041` | Lotia Fry | Sea Food | Excel Menu Item | 1:2 | `1:2` | ৳200.00 | 1,000 |
| 42 | 2075 | 2075 | 139 | 15 | `LBH-042` | Prawn Fry/Masala (4 pcs) | Sea Food | Excel Menu Item | 1:2 | `1:2` | ৳350.00 | 1,000 |
| 43 | 2076 | 2076 | 140 | 15 | `LBH-043` | Seafood Fried Rice | Sea Food | Excel Menu Item | 1:2 | `1:2` | ৳330.00 | 1,000 |
| 44 | 2077 | 2077 | 141 | 15 | `LBH-044` | Hishna Special Seafood Bucket | Sea Food | Excel Menu Item | 1:2 | `1:2` | ৳700.00 | 1,000 |
| 45 | 2078 | 2078 | 142 | 13 | `LBH-045` | Crispy Chicken Burger | Fast Food | Excel Menu Item | 1:1 | `1:1` | ৳150.00 | 1,000 |
| 46 | 2079 | 2079 | 143 | 13 | `LBH-046` | Chicken Cheese Burger | Fast Food | Excel Menu Item | 1:1 | `1:1` | ৳200.00 | 1,000 |
| 47 | 2080 | 2080 | 144 | 13 | `LBH-047` | Naga Chicken Burger | Fast Food | Excel Menu Item | 1:1 | `1:1` | ৳210.00 | 1,000 |
| 48 | 2081 | 2081 | 145 | 15 | `LBH-048` | Fried Chicken (2 pcs) | Fast Food | Excel Menu Item | 1:2 | `1:2` | ৳160.00 | 1,000 |
| 49 | 2082 | 2082 | 146 | 15 | `LBH-049` | Chicken Wings (4 pcs) | Fast Food | Excel Menu Item | 1:2 | `1:2` | ৳140.00 | 1,000 |
| 50 | 2083 | 2083 | 147 | 15 | `LBH-050` | Chicken Popcorn | Fast Food | Excel Menu Item | 1:2 | `1:2` | ৳180.00 | 1,000 |
| 51 | 2084 | 2084 | 148 | 15 | `LBH-051` | Fried Momo (4 pcs) | Fast Food | Excel Menu Item | 1:2 | `1:2` | ৳120.00 | 1,000 |
| 52 | 2085 | 2085 | 149 | 15 | `LBH-052` | Naga Special Momo (4 Pcs) | Fast Food | Excel Menu Item | 1:2 | `1:2` | ৳150.00 | 1,000 |
| 53 | 2086 | 2086 | 150 | 13 | `LBH-053` | Chicken Shawarma Wrap | Fast Food | Excel Menu Item | 1:1 | `1:1` | ৳180.00 | 1,000 |
| 54 | 2087 | 2087 | 151 | 15 | `LBH-054` | Chicken Chowmein | Fast Food | Excel Menu Item | 1:2 | `1:2` | ৳220.00 | 1,000 |
| 55 | 2088 | 2088 | 152 | 15 | `LBH-055` | Creamy Chicken Pasta | Fast Food | Excel Menu Item | 1:2 | `1:2` | ৳150.00 | 1,000 |
| 56 | 2089 | 2089 | 153 | 15 | `LBH-056` | Oven Baked Pasta | Fast Food | Excel Menu Item | 1:2 | `1:2` | ৳180.00 | 1,000 |
| 57 | 2090 | 2090 | 154 | 15 | `LBH-057` | Red Sauce Pasta | Fast Food | Excel Menu Item | 1:2 | `1:2` | ৳200.00 | 1,000 |
| 58 | 2091 | 2091 | 155 | 15 | `LBH-058` | French Fries | Fast Food | Excel Menu Item | 1:2 | `1:2` | ৳120.00 | 1,000 |
| 59 | 2092 | 2092 | 156 | 15 | `LBH-059` | Masala Fries | Fast Food | Excel Menu Item | 1:2 | `1:2` | ৳140.00 | 1,000 |
| 60 | 2093 | 2093 | 157 | 15 | `LBH-060` | Cheesy Fries | Fast Food | Excel Menu Item | 1:2 | `1:2` | ৳180.00 | 1,000 |
| 61 | 2094 | 2094 | 158 | 13 | `LBH-061` | Regular Meat Box | Fast Food | Excel Menu Item | 1:1 | `1:1` | ৳150.00 | 1,000 |
| 62 | 2095 | 2095 | 159 | 13 | `LBH-062` | Lime Soda | Drinks | Excel Menu Item | 1:1 | `1:1` | ৳100.00 | 1,000 |
| 63 | 2096 | 2096 | 160 | 13 | `LBH-063` | Virgin Mojito | Drinks | Excel Menu Item | 1:1 | `1:1` | ৳150.00 | 1,000 |
| 64 | 2097 | 2097 | 161 | 13 | `LBH-064` | Fresh Juice (Seasonal Fruits) | Drinks | Excel Menu Item | 1:1 | `1:1` | ৳150.00 | 1,000 |
| 65 | 2098 | 2098 | 162 | 13 | `LBH-065` | KitKat Milkshake | Drinks | Excel Menu Item | 1:1 | `1:1` | ৳200.00 | 1,000 |
| 66 | 2099 | 2099 | 163 | 13 | `LBH-066` | Oreo Milkshake | Drinks | Excel Menu Item | 1:1 | `1:1` | ৳200.00 | 1,000 |
| 67 | 2100 | 2100 | 164 | 13 | `LBH-067` | Cappuccino (Hot / Cold) | Drinks | Excel Menu Item | 1:1 | `1:1` | ৳180.00 | 1,000 |
| 68 | 2101 | 2101 | 165 | 13 | `LBH-068` | Caramel Latte (Hot / Cold) | Drinks | Excel Menu Item | 1:1 | `1:1` | ৳180.00 | 1,000 |
| 69 | 2102 | 2102 | 166 | 13 | `LBH-069` | Americano (Hot / Cold) | Drinks | Excel Menu Item | 1:1 | `1:1` | ৳180.00 | 1,000 |
| 70 | 2103 | 2103 | 167 | 13 | `LBH-070` | Regular Coffee | Drinks | Excel Menu Item | 1:1 | `1:1` | ৳80.00 | 1,000 |
| 71 | 2104 | 2104 | 168 | 13 | `LBH-071` | Luchi | Parcel Delivery | Remaining (Non-Beverage) | — | `1:1` | ৳10.00 | 1,000 |
| 72 | 2105 | 2105 | 169 | 13 | `LBH-072` | Cholar Dal | Parcel Delivery | Remaining (Non-Beverage) | — | `1:1` | ৳20.00 | 1,000 |
| 73 | 2106 | 2106 | 170 | 13 | `LBH-073` | Duck Meat (8 pcs) | Parcel Delivery | Remaining (Non-Beverage) | — | `1:1` | ৳250.00 | 1,000 |
| 74 | 2107 | 2107 | 171 | 13 | `LBH-074` | Egg Curry | Parcel Delivery | Remaining (Non-Beverage) | — | `1:1` | ৳30.00 | 1,000 |
| 75 | 2108 | 2108 | 172 | 13 | `LBH-075` | Beef Kala Vuna (Chittagong Style) | Parcel Delivery | Remaining (Non-Beverage) | — | `1:1` | ৳200.00 | 1,000 |
| 76 | 2109 | 2109 | 96 | 13 | `LBH-076` | Moong Daal | Parcel Delivery | Remaining (Non-Beverage) | — | `1:1` | ৳30.00 | 1,000 |
| 77 | 2110 | 2110 | 173 | 14 | `LBH-077` | Mojo | Beverage | Remaining (Beverage) | — | `1 pcs` | ৳20.00 | 1,000 |
| 78 | 2111 | 2111 | 174 | 14 | `LBH-078` | Mojo Can | Beverage | Remaining (Beverage) | — | `1 pcs` | ৳50.00 | 1,000 |
| 79 | 2112 | 2112 | 175 | 14 | `LBH-079` | Fanta | Beverage | Remaining (Beverage) | — | `1 pcs` | ৳25.00 | 1,000 |
| 80 | 2113 | 2113 | 176 | 14 | `LBH-080` | Coca Cola | Beverage | Remaining (Beverage) | — | `1 pcs` | ৳25.00 | 1,000 |
| 81 | 2114 | 2114 | 177 | 14 | `LBH-081` | Sprite | Beverage | Remaining (Beverage) | — | `1 pcs` | ৳25.00 | 1,000 |
| 82 | 2115 | 2115 | 178 | 14 | `LBH-082` | MUM Water 500 ml | Beverage | Remaining (Beverage) | — | `1 pcs` | ৳20.00 | 1,000 |
| 83 | 2116 | 2116 | 179 | 14 | `LBH-083` | MUM Water 1000 ml | Beverage | Remaining (Beverage) | — | `1 pcs` | ৳30.00 | 1,000 |
