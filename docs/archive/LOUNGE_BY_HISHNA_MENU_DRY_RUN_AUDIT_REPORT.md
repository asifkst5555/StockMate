# StockMate — Lounge By Hishna Menu Import & Variation Dry-Run Audit Report

**Date:** 2026-12-04  
**Target Store:** `Lounge By Hishna` (Store ID: `1062`, Status: `1`, `pos_enabled: 1`)  
**Tenant ID:** `7b5237f6-b0b5-4f2b-a554-59a772aeefca`  
**Admin User:** `admin@hishna.com` (User ID: `1159`, Language: `en`)  
**Source File:** `/Users/macminim4/Downloads/The_Lounge_by_Hishna_Menu_Extract.xlsx`  
**Mode:** **READ-ONLY DRY-RUN AUDIT (Zero production writes executed)**

---

## A. Excel Summary

- **Total Worksheets:** `3` (`Menu Items`, `Breakfast Combos`, `Notes`)
  - `Menu Items`: `58` data rows (Menu No. `1–7`, `20–70`; merged cells: `0`)
  - `Breakfast Combos`: `2` data rows (`Combo - 1`, `Combo - 2`; merged cells: `0`)
  - `Notes`: `3` metadata rows (`Extraction note`: items `8–19` omitted from QR image; `Portion note`: `1:1` or `1:2`; `Currency`: BDT `৳`)
- **Total Menu Categories in Excel:** `6` (`Breakfast`, `Biryani`, `Thai Cuisine`, `Seafood`, `Fast Food`, `Drinks`)
- **Total Distinct Menu Items:** `60` (`58` Menu Items + `2` Breakfast Combos)
- **Total Expected Variations:** `58` portions in `Menu Items` (`34` × `1:1`, `24` × `1:2`; each item has **exactly 1** portion in Excel — no item has multiple portion rows) + `2` combos without a Portion column (`Combo - 1`, `Combo - 2`).
- **Total Price Entries:** `60` (all present, numeric, in BDT `৳`, zero missing or decimal-rounded prices).

---

## B. Existing Database Audit (Store `1062` / Tenant `7b5237f6-b0b5-4f2b-a554-59a772aeefca`)

- **Existing Main Products / Products:** `83` `main_products` and `83` `products` (`LBH-001` through `LBH-083`, barcodes `894200001`–`894200083`).
- **Existing Variations:** `1` Variation (`id=2`, `Variant`), `1` Variation Type (`id=13`, `1:1`), `1` Variable Product (`id=2109`, `Moong Daal`, `LBH-076`, `Parcel Delivery`, `1:1`, `৳30`). All other `82` products are Single Products (`product_type = 1`).
- **Existing Categories (`9`):** `BreakFast` (`418`), `Lunch & Dinner` (`427`), `Biryani` (`428`), `Thai Food` (`429`), `Sea Food` (`430`), `Fast Food` (`431`), `Drinks` (`432`), `Parcel Delivery` (`433`), `Beverage` (`434`).
- **Existing Brand / Unit / Warehouse:** Brand `Lounge By Hishna` (`795`), Unit `Piece (pc)` (`359`), Warehouse `warehouse` (`729`, `pos_enabled: 1`).
- **Existing Stock & Transactions:** `83` `manage_stocks` rows (all `83` non-zero), `2` existing sales (`SA_111431` `৳300`, `SA_111432` `৳180`), `0` purchases.
- **SKU Collision Check (`LOUNGE-MENU-%`):** `0` collisions (`LBH-001`–`LBH-083` are in use).

---

## C. Duplicate & Price Audit (`60 / 60` Already Exist in Store `1062`)

Every single menu item in the Excel file **already exists** in Store `1062` with **0 price differences**:

- **Exact Name + Exact Price Matches:** `57 / 60` (`LBH-001`–`LBH-009`, `LBH-020`–`LBH-066`, `LBH-070`) — **0 BDT price delta**.
- **Normalized Name + Exact Price Matches:** `3 / 60` (spacing around `/` only):
  - `Cappuccino (Hot/Cold)` (`1:1`, `৳180`) ↔ `LBH-067` `Cappuccino (Hot / Cold)` (`৳180`)
  - `Caramel Latte (Hot/Cold)` (`1:1`, `৳180`) ↔ `LBH-068` `Caramel Latte (Hot / Cold)` (`৳180`)
  - `Americano (Hot/Cold)` (`1:1`, `৳180`) ↔ `LBH-069` `Americano (Hot / Cold)` (`৳180`)
- **New Items Missing from Database:** **`0`**
- **Existing Store `1062` Products Not in Excel (`23` items):**
  - `LBH-010`–`LBH-019` (`Lunch & Dinner`: `Steamed Rice`, `Mutton Kosha`, `Beef Bhuna`, `Chicken Curry (Sonali)`, `Rui Mach Bhuna`, `Plain Daal`, and 4 combos — corresponding to Menu No. `8–19` noted as missing in Excel `Notes`)
  - `LBH-071`–`LBH-076` (`Parcel Delivery`: `Luchi`, `Cholar Dal`, `Duck Meat (8 pcs)`, `Egg Curry`, `Beef Kala Vuna (Chittagong Style)`, `Moong Daal`)
  - `LBH-077`–`LBH-083` (`Beverage`: `Mojo`, `Mojo Can`, `Fanta`, `Coca Cola`, `Sprite`, `MUM Water 500 ml`, `MUM Water 1000 ml`)

---

## D. Mismatch & Conflict Report

1. **Architecture / Type Mismatch (Partial Match — Requires Decision):**
   - All `60` Excel items already exist in Store `1062` as **Single Products** (`product_type = 1`) without `1:1` or `1:2` `VariationProduct` records, whereas the prompt asks for each menu item to have its Excel portion (`1:1` or `1:2`) as a Variation under a Variable Product.
   - Creating `60` brand-new `LOUNGE-MENU-XXXX` Variable Products alongside `LBH-001`–`LBH-070` would **duplicate all 60 menu items** in the POS.
   - Converting existing `LBH-*` Single Products to Variable Products (using `Single → Variable Evolution` with existing portion `1:1` or `1:2` — and adding `1:2` to `VariationType` alongside existing `1:1`) would attach the portion label cleanly **without** duplicating items, changing prices, or touching stock (`83` rows) or sales (`SA_111431`, `SA_111432`), **except** `Single → Variable Evolution` currently enforces adding at least 1 *new* variation unless we only want `1:1` / `1:2` stored or wait for multi-portion menus.
2. **Category Naming Differences (Minor):**
   - Excel `Breakfast` ↔ DB `BreakFast` (`418`)
   - Excel `Thai Cuisine` ↔ DB `Thai Food` (`429`)
   - Excel `Seafood` ↔ DB `Sea Food` (`430`)
3. **Minor Name Spacing Differences (`3` items):**
   - `Cappuccino (Hot/Cold)` vs `Cappuccino (Hot / Cold)` (`LBH-067`)
   - `Caramel Latte (Hot/Cold)` vs `Caramel Latte (Hot / Cold)` (`LBH-068`)
   - `Americano (Hot/Cold)` vs `Americano (Hot / Cold)` (`LBH-069`)
4. **Combo Items (`2` items):**
   - `Special Bhuna Khichuri Combo` (`LBH-008`, `৳85`) and `Beef Bhuna Khichuri Combo` (`LBH-009`, `৳120`) have no `Portion` column in Excel (`Included Items` description only).
5. **Inventory Tracking Note:**
   - Existing `83` products in Store `1062` all have non-zero `manage_stocks` rows (`warehouse_id = 729`). StockMate POS filters out `0`-stock items unless `show_pos_stock_product === 'true'` in store settings.

---

## E. Proposed Import Plan (Pending Your Explicit Decision)

- **New Parent Products to Create:** `0` (all `60` Excel items already exist in Store `1062`)
- **New Variations to Create:** `0` (until you choose one of the options below)
- **Existing Records Matched & Skipped (Read-Only):** `60` (`57` exact + `3` normalized) + `23` extra existing products untouched (`83` total)
- **Conflicts Requiring Manual Approval:** `60` existing Single Products (`LBH-001`–`LBH-009`, `LBH-020`–`LBH-070`) that match Excel names and prices 100% but do not carry `1:1` / `1:2` variation records.

### Recommended Options for Your Approval
1. **Option A (Recommended — Keep Existing `LBH-*` Single Products As-Is):** No duplicate creation; all `60` items are already live in Store `1062` POS with exact Excel prices. Only add `1:1` / `1:2` variations later if an item actually gains a second portion (e.g., both `1:1` and `1:2`).
2. **Option B (Attach `1:1` / `1:2` Portion Metadata to Existing `LBH-*` Products):** Keep `LBH-001`–`LBH-070` IDs, prices, and stock intact, and convert/tag them with their Excel portion (`1:1` / `1:2`) — requires confirming how single-portion Variable Products should be handled.
3. **Option C (Create Separate `LOUNGE-MENU-0001`..`0060` Variable Products):** Not recommended, as it would create `60` duplicate items alongside `LBH-001`–`LBH-070`.

**STOPPING AT APPROVAL GATE.** No production records were modified. Please confirm how you would like to proceed.
