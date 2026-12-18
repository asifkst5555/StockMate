# STOCKMATE — C2 BATCH 3B-3 TARGETED MICROFIX VERIFICATION REPORT

**Date:** 2026-11-25
**Project:** `/Users/macminim4/Projects/digital-inventory-with-pos`
**Status / Verdict:** **PASS**

---

## 1. Summary & Root Cause Confirmed

During C2 Batch 3B-3 E2E verification, creating a Purchase Return from an existing Received Purchase failed with HTTP `404` (`"Purchase return item not found."`).

- **Root Cause:** `CreatePurchaseReturn.js` calls `editPurchaseReturnArray(purchases?.attributes?.purchase_items, purchases?.attributes?.warehouse_id, createPurchaseReturn)` with `createPurchaseReturn = true`. Previously, `editPurchaseReturnArray.js` unconditionally set `purchase_return_item_id: product.id` where `product.id` is the source `purchase_items.id` (`584` / `585`). The frozen Batch 3A backend rejects any non-null `purchase_return_item_id` during creation (`PurchaseReturnRepository.php`), returning HTTP `404 "Purchase return item not found."`.
- **Target Reference Parity:** `CreateSaleReturn.js` passes `id: item.id` and `sale_item_id: item.id` without sending `sale_return_item_id` on create, and `preparePurchaseReturnArray.js` initializes `purchase_return_item_id: ''` on standalone create.

---

## 2. Minimal Frontend Microfix Implemented

No backend PHP, migrations, `.env`, configuration, dependency, payment, Git, or production files were modified.

1. **`resources/pos/src/components/purchaseReturn/editPurchaseReturnArray.js` (line 29)**
   - Changed:
     ```js
     purchase_return_item_id: createPurchaseReturn ? '' : product.id,
     ```
   - Preserves `id: product.id`, `discount_value` (`Number(product.discount_value ?? product.discount_vale ?? 0)`), `quantity: createPurchaseReturn ? 0 : product.quantity`, `isEdit: true`, and warehouse-filtered `stocks`.
   - In create-from-purchase mode (`createPurchaseReturn = true`, used only by `CreatePurchaseReturn.js`), `purchase_return_item_id` is sent as `''` (normalized to `null` by Laravel middleware).
   - In edit mode (`createPurchaseReturn` omitted/`false`, used by `EditPurchaseReturn.js` and `EditPurchaseReturnForm.js`), `purchase_return_item_id` continues to preserve `product.id` (`purchases_return_items.id`).

2. **Focused Jest Regression Tests — `resources/pos/src/__tests__/phaseC2Batch3B2FormsTables.test.js`**
   - Updated the `editPurchaseReturnArray` unit test to verify both create mode (`createPurchaseReturn = true` -> `purchase_return_item_id === ''`, `quantity === 0`, preserved `id: 11`, `discount_value: 5.5`) and edit mode (`createPurchaseReturn` false/omitted -> `purchase_return_item_id === product.id`).
   - Added integration regression test: `PurchaseReturnForm wired with editPurchaseReturnArray omits source purchase_item id from purchase_return_item_id in create mode and preserves it in edit mode` (verifying create payload sends `purchase_return_items` length `1`, `purchase_return_item_id: ""`, `discount_value: 5`, untouched `0`-qty row filtered out; edit payload via `PUT` preserves `purchase_return_item_id: 901`).

3. **Production Asset Rebuild**
   - Rebuilt frontend bundle via `npm run production` (`public/js/app.js` updated before browser QA).

---

## 3. Automated Checks

### Jest Test Suite (Full Run After Final Edits)
Command executed:
```bash
node -e '
const createJestConfig = require("./node_modules/react-scripts/scripts/utils/createJestConfig");
const path = require("path");
const cfg = createJestConfig(p => require.resolve("react-scripts/" + p), path.resolve("resources/pos"), false);
console.log(JSON.stringify(cfg));
' > /tmp/stockmate-jest-config.json && npx jest --config /tmp/stockmate-jest-config.json && rm -f /tmp/stockmate-jest-config.json
```
Result:
- `PASS resources/pos/src/__tests__/phaseC2Batch3B2FormsTables.test.js`
- `PASS resources/pos/src/__tests__/phaseC1Batch4Checkout.test.js`
- `PASS resources/pos/src/__tests__/phaseBBarcodeUi.test.js`
- `PASS resources/pos/src/__tests__/phaseC1Batch2Exports.test.js`
- `PASS resources/pos/src/__tests__/phaseC2Batch3B1Core.test.js`
- **Test Suites:** `5 passed, 5 total`
- **Tests:** `34 passed, 34 total`
- **Snapshots:** `0 total`
- **Time:** `1.574 s`

### Production Build
Command executed: `npm run production`
- Exited with code `0` (`webpack compiled with 4 warnings` — pre-existing autoprefixer `color-adjust` CSS warnings in `style.css` and `style.rtl.css`, zero JS errors).

---

## 4. Isolated End-to-End Browser Verification (Tests A–E)

- **Environment:** Isolated disposable database `stockmate_c2b3b3_microfix` cloned from `digital_inventory_pos`, served on isolated container `digital_inventory_pos_qa_app` (`http://127.0.0.1:8001`, PHP built-in server with `-d variables_order=EGPCS` connected strictly to `stockmate_c2b3b3_microfix`), driven via HeadlessChrome (`155.0.8059.84`) over CDP on `127.0.0.1:9223`.
- **Disposable Fixtures (Tenant `afa562da-b1d3-40e7-9889-8b44d7ed0379`, Store `474`, Warehouse `339`, Supplier `162`):**
  - Disposable QA admin user (`qa.b3b3@stockmate.local`, user ID `2245`, `status = 1`, active store/subscription).
  - Products: `QARETA` (`id = 2178`, cost `60`, initial stock `50`) and `QARETB` (`id = 2179`, cost `30`, initial stock `30`).
  - Received Purchase `QA_PU_REC_1` (`id = 305`, `status = 1`, `discount = 0`, `grand_total = 505`): item `584` (`QARETA qty = 6`, `discount_value = 5`, `sub_total = 355`) + item `585` (`QARETB qty = 5`, `discount_value = 0`, `sub_total = 150`).
  - Ordered Purchase `QA_PU_ORD_1` (`id = 306`, `status = 3`, `grand_total = 180`): item `586` (`QARETA qty = 3`).
- **Browser Health:** `consoleErrors: []`, `pageExceptions: []`.

| Test | Scenario | Request / Status | Submitted `purchase_return_item_id` & Items | DB & Stock Movement Outcome | Verdict |
|---|---|---|---|---|---|
| **Test A** | Received Purchase (`305`) -> Pending Return | `POST /api/purchases-return` -> **HTTP `201`** | `purchase_return_items.length === 1` (`QARETB` qty-0 filtered); `product_id: 2178`, `id: 584`, `quantity: 2`, `discount_value: 5`, `purchase_return_item_id: ""`, `purchase_id: 305`, `status: 2`, `grand_total: "115.00"` | Created header `purchases_return.id = 55` (`PR_11155`, `status = 2`) & item `purchases_return_items.id = 55` (`discount_value = 5`, `sub_total = 110`); `QARETA` stock unchanged (`50 -> 50`), `0` stock movements | **PASS** |
| **Test B** | Received Purchase (`305`) -> Received Return | `POST /api/purchases-return` -> **HTTP `201`** | `purchase_return_items.length === 1` (`QARETA` qty-0 filtered); `product_id: 2179`, `id: 585`, `quantity: 2`, `purchase_return_item_id: ""`, `purchase_id: 305`, `status: 1`, `grand_total: "60.00"` | Created header `purchases_return.id = 56` (`PR_11156`, `status = 1`) & item `purchases_return_items.id = 56`; `QARETB` stock `30 -> 28` (`-2`); movement `stock_movements.id = 3237` (`type: "purchase_return"`, `quantity_change: -2`, `quantity_before: 30`, `quantity_after: 28`, `reference_id: 56`) | **PASS** |
| **Test C** | Ordered Purchase (`306`) blocked | `POST /api/purchases-return` -> **HTTP `422`** | Status dropdown options verified as `["Received", "Pending"]` (`hasOrderedOption: false`); submitted `purchase_id: 306`, `quantity: 1`; backend message: `"Cannot return items from a purchase that has not been received."` | `countsDelta: { headers: 0, items: 0 }`; `QARETA` stock unchanged (`50 -> 50`), `0` stock movements | **PASS** |
| **Test D** | Edit Existing Purchase Return (`/app/user/purchase-return/edit/55`) | `PUT /api/purchases-return/55` -> **HTTP `200`** | Edit payload preserved `id: 55` and `purchase_return_item_id: 55`; updated `status: 1` (`Received`) and `notes: "Verified edit preserve purchase_return_item_id"` | `itemIdBeforeEdit: 55 === itemIdAfterEdit: 55` (`itemsCountAfterEdit: 1`, no duplicate row); `dbStatusAfterEdit: 1`; `QARETA` stock `50 -> 48` (`-2`); movement `stock_movements.id = 3238` (`type: "purchase_return"`, `quantity_change: -2`, `quantity_before: 50`, `quantity_after: 48`, `reference_id: 55`, `note: "Purchase return completed (PR_11155)"`) | **PASS** |
| **Test E** | Standalone Purchase Return Create (Pending) & Edit (Received) | Create `POST /api/purchases-return` -> **HTTP `201`**; Edit `PUT /api/purchases-return/57` -> **HTTP `200`** | Create sent `product_id: 2179`, `quantity: 1`, `purchase_return_item_id: ""`, `status: 2`; Edit sent `id: 57`, `purchase_return_item_id: 57`, `status: 1` | Create: `purchases_return.id = 57`, `purchases_return_items.id = 57`, `QARETB` stock `28 -> 28` (`0` movements). Edit: `itemIdAfterEdit: 57`, `itemsCountAfterEdit: 1`, `dbStatusAfterEdit: 1`, `QARETB` stock `28 -> 27` (`-1`), movement `stock_movements.id = 3239` (`quantity_change: -1`, `quantity_before: 28`, `quantity_after: 27`, `reference_id: 57`) | **PASS** |

*(Note: In an earlier pre-reset test run, seeding `QA_PU_REC_1` with an inconsistent header `discount = 5` while `grand_total = 505` triggered the Batch 3A pro-rata net refundable validation on standalone `QARETB` `30.00 > 29.72`, confirming server-side pro-rata discount enforcement. Setting header `discount = 0` on `QA_PU_REC_1` aligned the fixture so Test E validated cleanly.)*

---

## 5. Cleanup & Original Database Integrity Confirmation

All disposable QA resources were removed and the original database verified untouched:

- Removed disposable container `digital_inventory_pos_qa_app`.
- Dropped disposable database `stockmate_c2b3b3_microfix`; `SHOW DATABASES;` shows only `digital_inventory_pos`, `information_schema`, `mysql`, `performance_schema`, `sys`.
- Stopped temporary headless Chrome process and removed `/tmp/stockmate-qa-chrome-profile`.
- Active DB inside `digital_inventory_pos_app`: `ORIGINAL_DB=digital_inventory_pos`.
- Row counts match frozen pre-edit baseline identically:
  `{"sales":192,"purchases":67,"sales_return":13,"purchases_return":3,"stock_movements":1855,"manage_stocks":977}`
- Disposable user/products absent: `QA_USER_EXISTS=NO`, `QA_PRODUCTS_EXISTS=NO`.
- Historical row `stock_movements.id = 3234` verified intact (`MAX_STOCK_MOVEMENT_ID=3234`):
  `{"id":3234,"tenant_id":"f58e82d5-2dd0-460a-be33-2a6b8cda9ad1","warehouse_id":1,"product_id":1369,"type":"sale","quantity_change":-1,"quantity_before":54,"quantity_after":53,"unit_cost":8.99,"reference_type":"App\\Models\\Sale","reference_id":546,"note":null,"user_id":2,"created_at":"2026-11-24 16:07:04","updated_at":"2026-11-24 16:07:04"}`

---

## 6. Final Verdict

**PASS** — The targeted microfix resolves the create-from-Purchase HTTP `404` regression while preserving edit-mode `purchase_return_item_id`, standalone Purchase Return creation/editing, zero-quantity row filtering, `discount_value` propagation, Purchase Return status options, and all 34 Jest assertions across 5 suites.
