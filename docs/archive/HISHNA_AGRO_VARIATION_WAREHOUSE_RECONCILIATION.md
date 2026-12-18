# Hishna Agro Food — Variation & Warehouse Stock Reconciliation Report

**Production Target:** `https://pos.ddgbd.com`  
**Store:** `Hishna Agro Food` (`store_id = 1063`, `status = 1`)  
**Tenant ID:** `05322b3a-3170-45e2-9ac7-c56ca23ab23f`  
**Store Admin:** `admin@hishna.com` (`user_id = 1159`, `status = 1`)  
**Source Workbook:** `Hishna_Agro_food/product-list-with-price-2026.xlsx` (`Master List` rows `2–81`)  
**Staging Cleanup:** `/tmp/hishna_migration/` removed from production after verification.

---

## 1. Execution Counts (Created / Updated / Skipped / Failed)

| Operation | Created | Updated | Skipped | Removed (Empty Shells) | Failed |
|---|---:|---:|---:|---:|---:|
| **Warehouses** (`Home` id `731`, `Restaurant` id `732`) | 2 | 0 | 0 | 0 | 0 |
| **Variation Parents** (`main_products`, `product_type = 2`) | 0 | 19 | 0 | — | 0 |
| **Single Products** (`main_products`, `product_type = 1`) | 0 | 0 | 18 (preserved) | — | 0 |
| **Pack-Size Variation Links** (`variation_products`) | 62 | 0 | 0 | — | 0 |
| **Products Reparented** (`products.main_product_id`) | 0 | 43 | 37 (preserved) | — | 0 |
| **Duplicate Empty `MainProduct` Shells** | — | — | — | 43 (FK-verified) | 0 |
| **Opening Stock Movements** (`stock_movements`, `type = opening_stock`) | 56 | 0 | 0 | — | 0 |
| **Zero-Quantity Stock Rows** (`manage_stocks`, `quantity = 0`) | 104 | 0 | 0 | — | 0 |

*(Existing `Product` IDs, SKUs `HAF-0001`–`HAF-0080`, 4 prices, categories, units, brand, and warehouse `id = 730` `"warehouse"` were preserved without deletion or modification.)*

---

## 2. Production Database Verification Results

### 2.1 Parent Products & Variations
- **Parent `MainProduct` Count:** **`37`** (`19` variation parents with `product_type = 2` + `18` single products with `product_type = 1`)
- **Preserved `Product` / SKU Count:** **`80`** (`HAF-0001`–`HAF-0080`)
- **Linked Variation SKUs (`variation_products`):** **`62`** (linked to `Variation = "Pack Size"` and pack-size `VariationType` values)
- **Duplicate Product Codes / Names:** **`0`** / **`0`**

### 2.2 Warehouses & Opening Stock Totals
| Warehouse | Warehouse ID | Excel Column | Verified DB `manage_stocks` Sum | Non-Zero SKUs (`stock_movements`) | Zero-Qty SKUs (`manage_stocks = 0`) |
|---|---:|---|---:|---:|---:|
| `Home` | 731 | `C: Stock @ Home` | **1,328** | 29 | 51 |
| `Restaurant` | 732 | `D: Stock @ Resturant` | **240** | 27 | 53 |
| `warehouse` (existing) | 730 | *(untouched)* | **0** | 0 | 0 |
| **Combined (`Home` + `Restaurant`)** | | `E: TOTAL STOCK` | **1,568** | **56** | **104** |

### 2.3 Ledger, Price & Media Integrity
- **Stock Movements (`opening_stock`):** **`56`** movements totaling **`1,568`** units, **`0`** duplicate `(warehouse_id, product_id)` movements.
- **Per-SKU Stock Reconciliation vs Excel (`80 × 2` warehouse pairs):** **`0` mismatches**.
- **Per-SKU 4-Price Reconciliation vs Excel (`product_cost`, `product_price`, `wholesale_price`, `showroom_price`):** **`0` mismatches**.
- **Media Files Verified on Disk (`Media::getPath()`):**
  - Category images: **`4`**
  - Product images: **`72`**
  - Parent `MainProduct` images: **`31`** (`37` parents minus `6` unmatched-image parents)
