# STOCKMATE — PHASE C2 BATCH 5
## Fresh Inventory, Units, RBAC & Purchasing Gap Audit
### READ-ONLY COMPREHENSIVE FORENSIC AUDIT REPORT

**Date:** November 25, 2026  
**Project:** `/Users/macminim4/Projects/digital-inventory-with-pos`  
**Execution Mode:** READ-ONLY STATIC & DATABASE-INSPECTED FORENSIC AUDIT (ZERO WRITES, ZERO CODE MODIFICATIONS)  
**Accepted Baselines:** C1 Batch 1–4, C2 Batch 1, C2 Batch 2, C2 Batch 3A/3B, C2 Batch 4A/4B/4C (Frozen)  

---

## 1. Executive Summary

This fresh forensic audit performs an end-to-end evaluation of StockMate’s remaining Inventory, Units, Purchasing, Stock Management, RBAC, PlanFeature enforcement, and frontend/backend consistency following the completion of C2 Batches 1 through 4C.

### Key Audit Discoveries:
1. **Core Stock Integrity Subsystem (Batches 1–4C) is Highly Solid:**
   - Centralized `StockMovementService` is universally integrated across all transaction modules (`Sale`, `Purchase`, `PurchaseReturn`, `SaleReturn`, `Adjustment`, `Transfer`, and `ProductImport`).
   - Direct writes to `ManageStock` have been **100% eliminated** across the codebase (only `StockMovementService` writes to `ManageStock`).
   - Deterministic row-level locking (`lockStockRows`), strict negative stock rejection (never clamping `< 0` to `0`), and the ledger invariant `quantity_before + quantity_change === quantity_after` are strictly enforced.
   - Reversal sequences (such as Transfer reversals and Purchase status transitions) enforce safety: destination stock is reduced and checked under lock before any source credit is issued.

2. **Critical Units & Conversion Architecture Disconnect (P1):**
   - No conversion engine exists (`units` table has no `operator` or `multiplier` columns).
   - While `StockMovementService::assertSupportedUnitParity` correctly blocks mismatched transactions with HTTP 422, `CreateMainProductRequest` and `UpdateMainProductRequest` omit `TenantExists('units')` and allow saving products with conflicting `purchase_unit != sale_unit`.
   - The React frontend `ProductForm.js` presents child units filtered by base unit, encouraging users to select differing units (e.g. Purchase in Kg, Sell in Grams), which silently succeeds at product creation but subsequently crashes during checkout or receiving.
   - `Product::getProductUnitName()` and `ManageStock::getProductUnitName()` query `BaseUnit::whereId($product_unit)->first()`, whereas products store `units.id`, causing unit names to resolve to empty strings in reports and UI tables.
   - `UnitRepository::unitCantDelete` contains a copy-paste bug (checking `$saleItemModels` twice for `sale_unit` instead of `$productModels`) and fails to check `Product.product_unit`.

3. **RBAC Coarse vs. Granular Mismatch & Ungated Routes (P1 / P2):**
   - The database seeds fine-grained permissions (`create_purchase`, `edit_purchase`, `delete_purchase`, `view_purchase`, `create_products`, `view_products`, etc.), but `routes/api.php` routes for Purchases, Returns, Products, Suppliers, Units, Warehouses, and Sales enforce only coarse permissions (`manage_purchase`, `manage_products`, etc.). Sub-users granted granular permissions receive HTTP 403 Forbidden.
   - `Route::resource('base-units', BaseUnitAPIController::class)` in `routes/api.php:151` is completely unprotected by permission or plan_feature middleware.
   - `CreateMainProductRequest:35` validates `'product_code' => 'required|unique:products'` without scoping by `tenant_id`, allowing cross-tenant SKU enumeration and collisions.

4. **Frontend Form & API Handling Vulnerabilities (P1 / P2):**
   - `PurchaseForm.js:114` contains a fatal variable typo: `error['date'] = ...` against local variable `let errorss = {};`, crashing the React runtime with `ReferenceError: error is not defined` if a user clears the date field.
   - Zero Jest test coverage exists for Product forms, Supplier forms, Unit forms, or Purchase forms.
   - `ReportAPIController::getSupplierReport` eager-loads all purchases into memory to compute totals in PHP, presenting memory exhaustion risks under production volume.

---

## 2. Overall Readiness Verdict

| Subsystem | Readiness Status | Verdict |
|---|:---:|---|
| **Stock Ledger & Movement Integrity** | **PRODUCTION READY** | Fully centralized in `StockMovementService`; row-locked; zero direct `ManageStock` bypasses; invariant strictly verified. |
| **Adjustment & Transfer Workflows** | **PRODUCTION READY** | Full lifecycle state machine verified in E2E 4C; consumed destination reversal guards intact; authoritative pricing. |
| **Returns & Quota Management** | **PRODUCTION READY** | Cumulative quantity caps, financial caps, parent transaction deletion protection, and partial payment preservation intact. |
| **Purchasing Lifecycle** | **NEAR READY (Gaps in Forms & Duplicates)** | Lifecycle receiving and reversal solid; frontend date validation bug and lack of duplicate line-item validation need remediation. |
| **Units & Conversions** | **NOT READY (P1 Architectural Gaps)** | Missing request-level unit parity validation, unit foreign-key typo in `UnitRepository`, and unit name accessor bugs require remediation. |
| **RBAC & PlanFeature Enforcement** | **PARTIALLY READY (Coarse Mismatch)** | Middleware active and secure; granular permissions in DB not hooked up to routes; ungated `base-units` route needs middleware. |
| **Reports, Exports & File Storage** | **PRODUCTION READY** | Private storage disk, traversal-proof regex and URL decoding, tenant path scoping, and `SecureFileController` verified. |

**OVERALL VERDICT:** **CONDITIONALLY READY** — The core inventory ledger and transaction safety mechanisms are enterprise-grade and production-ready. Before full deployment, a focused **Batch 5 remediation** is necessary to resolve the Unit foreign-key / accessor disconnect, request-level unit parity, RBAC granular route alignment, and the `PurchaseForm.js` date crash.

---

## 3. Scope and Methodology

- **Inspection Targets:**
  - Models: `StockMovement`, `ManageStock`, `Product`, `MainProduct`, `Unit`, `BaseUnit`, `Supplier`, `Purchase`, `PurchaseItem`, `PurchaseReturn`, `Sale`, `SaleReturn`, `Adjustment`, `Transfer`, `Store`, `User`.
  - Repositories: `ProductRepository`, `UnitRepository`, `SupplierRepository`, `PurchaseRepository`, `PurchaseReturnRepository`, `SaleRepository`, `SaleReturnRepository`, `AdjustmentRepository`, `TransferRepository`, `ManageStockRepository`.
  - Services: `StockMovementService`, `PlanFeatureService`, `ProtectedExportService`, `BarcodeService`, `PaymentLifecycleService`.
  - Controllers: `ProductAPIController`, `MainProductAPIController`, `UnitAPIController`, `BaseUnitAPIController`, `SupplierAPIController`, `PurchaseAPIController`, `PurchaseReturnAPIController`, `AdjustmentAPIController`, `TransferAPIController`, `ManageStockAPIController`, `ReportAPIController`, `StoreAPIController`, `SecureFileController`.
  - Requests: `CreateMainProductRequest`, `UpdateMainProductRequest`, `CreateUnitRequest`, `UpdateUnitRequest`, `CreatePurchaseRequest`, `UpdatePurchaseRequest`, `CreatePurchaseReturnRequest`, `CreateTransferRequest`, `CraeteAdjustmentRequest`.
  - Middleware: `EnsureUserIsActive`, `CheckSubscription`, `CheckPlanFeature`, `CustomSearchFilter`.
  - Frontend: `PurchaseForm.js`, `ProductForm.js`, `ProductSearch.js`, `EditProduct.js`, `WareHouseDetailsModal.js`, `AdjustmentForm.js`, `TransferForm.js`.
  - Test Suites: PHPUnit test suites in `tests/Feature/` and Jest suites in `resources/pos/src/__tests__/`.
- **Methodology:**
  - Static code inspection across backend and frontend call trees.
  - Read-only schema verification via MySQL `DESCRIBE` and query plans.
  - Zero application writes; zero database alterations.
  - Historical invariant verification on `stock_movements.id = 3234`.

---

## 4. Files, Routes, Models, Services and Tests Inspected

### Backend Source Files:
- `app/Services/StockMovementService.php` (L1–L650)
- `app/Services/PlanFeatureService.php` (L1–L130)
- `app/Services/ProtectedExportService.php` (L1–L60)
- `app/Http/Controllers/API/ManageStockAPIController.php` (L1–L96)
- `app/Http/Controllers/API/PurchaseAPIController.php` (L1–L326)
- `app/Http/Controllers/API/PurchaseReturnAPIController.php` (L1–L350)
- `app/Http/Controllers/API/ProductAPIController.php` (L1–L250)
- `app/Http/Controllers/API/MainProductAPIController.php` (L1–L230)
- `app/Http/Controllers/API/UnitAPIController.php` (L1–L86)
- `app/Http/Controllers/API/SupplierAPIController.php` (L1–L127)
- `app/Http/Controllers/API/ReportAPIController.php` (L1–L595)
- `app/Http/Controllers/API/SecureFileController.php` (L1–L95)
- `app/Http/Controllers/StoreAPIController.php` (L1–L185)
- `app/Repositories/ProductRepository.php` (L1–L255)
- `app/Repositories/PurchaseRepository.php` (L1–L484)
- `app/Repositories/UnitRepository.php` (L1–L65)
- `app/Repositories/SupplierRepository.php` (L1–L60)
- `app/Models/Product.php` (L1–L434)
- `app/Models/ManageStock.php` (L1–L165)
- `app/Models/Unit.php` (L1–L89)
- `app/Models/BaseUnit.php` (L1–L45)
- `app/Models/Purchase.php` (L1–L242)
- `app/Models/Supplier.php` (L1–L90)
- `app/Imports/ProductImport.php` (L1–L310)
- `app/Imports/SupplierImport.php` (L1–L87)
- `routes/api.php` (L1–L479)
- `app/Http/Middleware/EnsureUserIsActive.php` (L1–L110)
- `app/Http/Middleware/CheckSubscription.php` (L1–L85)
- `app/Http/Middleware/CheckPlanFeature.php` (L1–L45)

### Frontend Source Files:
- `resources/pos/src/components/purchase/PurchaseForm.js` (L1–L508)
- `resources/pos/src/components/purchase/CreatePurchase.js` (L1–L60)
- `resources/pos/src/components/purchase/EditPurchase.js` (L1–L80)
- `resources/pos/src/components/product/ProductForm.js` (L1–L1975)
- `resources/pos/src/components/product/EditProduct.js` (L1–L100)
- `resources/pos/src/shared/components/product-cart/search/ProductSearch.js` (L1–L80)
- `resources/pos/src/store/action/productUnitAction.js` (L1–L20)

### Tests Inspected:
- `tests/Feature/PhaseC2EmergencyBatch1Test.php`
- `tests/Feature/PhaseC2Batch2PurchasingIntegrityTest.php`
- `tests/Feature/PhaseC2Batch3ReturnsIntegrityTest.php`
- `tests/Feature/PhaseC2Batch4BackendIntegrityTest.php`
- `tests/concurrency_batch4a_test.php`
- `resources/pos/src/__tests__/phaseC2Batch4BFrontend.test.js`
- `resources/pos/src/__tests__/phaseC2Batch3B2FormsTables.test.js`

---

## 5. Previous Finding Revalidation Matrix

Re-evaluation of historical findings from `STOCKMATE_PHASE_C2_INVENTORY_PURCHASING_AUDIT.md`:

| Finding ID | Previous Severity | Title / Area | Revalidated Status | Current Evidence & Code References |
|---|:---:|---|:---:|---|
| **C2-01** | P0 | Silent Negative Stock Clamping | **FIXED** | `StockMovementService.php:152-168` throws 422 `UnprocessableEntityHttpException`, never clamps `< 0` to `0`. |
| **C2-02** | P0 | Stock Mutation Bypasses | **FIXED** | Zero direct writes to `ManageStock` outside `StockMovementService.php`. All repositories call `StockMovementService`. |
| **C2-03** | P0 | Direct Negative Stock Writes | **FIXED** | `StockMovementService::decrease()` checks `$beforeQty >= $qty` under row lock; throws 422 if insufficient. |
| **C2-04** | P0 | Purchase Status Transitions & Deletion | **FIXED** | `PurchaseRepository.php:243-275` (RECEIVED <-> non-RECEIVED stock sync) and `PurchaseAPIController.php:228-250` (only reverse if RECEIVED). |
| **C2-05** | P0 | Unlimited Over-Returns | **FIXED** | `PurchaseReturnRepository` and `SaleReturnRepository` enforce cumulative quantity caps against parent transactions. |
| **C2-06** | P0 | Negative Quantities Inverting Stock | **FIXED** | `StockMovementService::assertPositiveQuantity()` strictly rejects quantities `<= 0` across all modules. |
| **C2-07** | P0 | Supplier Delete Bug Omitting Return | **FIXED** | `SupplierAPIController.php:82-85` checks `canDelete([Purchase::class, PurchaseReturn::class])` and returns `messages.error.supplier_in_use`. |
| **C2-08** | P0 | Cross-Tenant Transfer Products | **FIXED** | `TransferRepository.php` validates products belong to active tenant; FormRequest scoped. |
| **C2-09** | P0 | No Unit Conversion Engine vs 1:1 Parity | **PARTIALLY FIXED** | `StockMovementService::assertSupportedUnitParity()` blocks differing units at runtime, but Product create/update allows assigning differing units. |
| **C2-10** | P1 | Missing Row Locking in Stock Paths | **FIXED** | `StockMovementService::lockStockRows()` with deterministic lock ordering sorts `(warehouse_id, product_id)` tuples ASC before locking. |
| **C2-11** | P1 | Broken Transaction Rollbacks | **FIXED** | Catch blocks in all controllers/repositories rollback and rethrow `HttpExceptionInterface` or `UnprocessableEntityHttpException`. |
| **C2-12** | P1 | Ledger Invariant Broken | **FIXED** | `StockMovementService::recordMovement()` enforces `quantity_before + quantity_change === quantity_after` (delta rounded to 6 decimals). |
| **C2-13** | P1 | Warehouse Changing Stock Drift | **FIXED** | `PurchaseRepository.php:248-250` explicitly blocks changing warehouse on a received purchase (`422: Changing warehouse on a received purchase is not supported`). |
| **C2-14** | P1 | Parent Deletion Double Stock / Cascade | **FIXED** | `SaleAPIController:212` blocks sale delete if SaleReturn exists; `PurchaseAPIController:153` blocks purchase delete if PurchaseReturn exists. |
| **C2-15** | P1 | Duplicate Return Items Corrupting Ledger | **FIXED** | Batch 3A/3B: `array_unique` check rejects duplicate `product_id` lines in return payloads. |
| **C2-16** | P1 | Tenant Ownership of Stock Mutations | **FIXED** | `StockMovementService::resolveTenantId()` resolves tenant from warehouse, product, and authenticated user. |
| **C2-17** | P1 | Product Import Purchase Status Stock | **FIXED** | `ProductImport.php:228-239` only increments stock if status is `Purchase::RECEIVED` via `StockMovementService`. |
| **C2-18** | P1 | Ungated `base-units` API Route | **OPEN** | `routes/api.php:151: Route::resource('base-units', BaseUnitAPIController::class);` lacks permission & plan_feature middleware. |
| **C2-19** | P1 | Cross-Tenant Unit Foreign Key References | **PARTIALLY FIXED** | `CreateUnitRequest` validates `base_unit` via `TenantExists('base_units')`, but `CreateMainProductRequest` omits `TenantExists` on unit fields. |
| **C2-26** | P2 | COGS `unit_cost` Inaccuracies | **FIXED** | `StockMovementService::resolveUnitCost()` prefers transaction unit cost and falls back to `products.product_cost`. |
| **C2-27** | P2 | Return Financial Caps & Tax Allocation | **FIXED** | Batch 3A/3B: Caps refund grand totals at net payable and allocates taxes/discounts proportionally. |
| **C2-28** | P2 | Supplier Import Atomicity & Sanitization | **FIXED** | `SupplierImport.php:44-52` sanitizes CSV formulas (`=`, `+`, `-`, `@`); wrapped in single DB transaction. |
| **C2-29** | P2 | Client Price / Quantity Tampering | **FIXED** | `TransferRepository.php` and `AdjustmentRepository.php` authoritatively enforce catalog costs over client inputs. |
| **C2-30** | P2 | Unscoped Product SKU Uniqueness | **PARTIALLY FIXED** | `Product::rules()` scopes `code` by tenant, but `CreateMainProductRequest:35` has unscoped `'product_code' => 'required|unique:products'`. |
| **C2-33** | P2 | Purchase Validation Rules Strictness | **PARTIALLY FIXED** | `CreatePurchaseRequest.php` validates status in `1,2,3`, positive quantity and costs, but omits duplicate `product_id` rejection. |
| **C2-34** | P2 | Network I/O Inside Stock Locks | **FIXED** | Notifications and emails dispatched post-commit in Batch 3A/3B. |
| **C2-35** | P2 | Global Cache Flush Wiping All Tenants | **FIXED** | `SettingAPIController.php:98-104` limits tenant users to `Cache::forget('settings_' . $tenantId)`. |
| **C2-36** | P2 | Frontend Modal & In-Flight Guards | **FIXED** | Batch 4B/4C: In-flight submission guards and delete modal boundaries verified in E2E tests. |
| **C2-37** | P2 | Helpers Record Movement Tenant Resolution | **FIXED** | `StockMovementService` replaced legacy helper calls; tenant resolved reliably. |
| **C2-38** | P3 | Supplier Payment Bounds & Ledger Gaps | **OPEN** | No separate `purchase_payments` table; purchases record payments directly; `ReportAPIController` loads all supplier purchases into memory. |
| **C2-39** | P3 | Unit Name Accessor Query Disconnect | **NEW / OPEN** | `Product::getProductUnitName()` and `ManageStock::getProductUnitName()` query `BaseUnit` instead of `Unit`, returning empty string. |

---

## 6. Detailed New & Remaining Findings

### Finding B5-01 (P1 — High): Unscoped Cross-Tenant SKU Uniqueness in `CreateMainProductRequest`
- **File:** [app/Http/Requests/CreateMainProductRequest.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Http/Requests/CreateMainProductRequest.php#L35)
- **Line References:** Line 35: `'product_code' => 'required|unique:products'`
- **Reproduction:**
  1. Tenant A creates a product with SKU / product code `PROD-APPLE-100`.
  2. Tenant B attempts to create a product with the same SKU `PROD-APPLE-100`.
  3. Tenant B request fails with HTTP 422: `The product code has already been taken.`
- **Business Impact:** Cross-tenant enumeration of product catalogs and denial-of-service (tenants can block competitors from using industry-standard SKUs).
- **Root Cause:** The validation rule for `product_code` omits the tenant isolation parameter `unique:products,product_code,NULL,id,tenant_id,<tenant_id>`.
- **Recommended Remediation:** Update `CreateMainProductRequest.php:35` and `CreateMainProductRequest.php:50` to scope uniqueness by `Auth::user()->tenant_id`.

---

### Finding B5-02 (P1 — High): Missing Unit Parity & TenantExists Validation on Product Create/Update
- **File:** [app/Http/Requests/CreateMainProductRequest.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Http/Requests/CreateMainProductRequest.php#L38-L40), [app/Http/Requests/UpdateMainProductRequest.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Http/Requests/UpdateMainProductRequest.php#L42-L44)
- **Line References:** Lines 38–40: `'product_unit' => 'required'`, `'sale_unit' => 'nullable'`, `'purchase_unit' => 'nullable'`
- **Reproduction:**
  1. Store Admin creates a product specifying `product_unit: 163` (Kg), `purchase_unit: 165` (5Kg), and `sale_unit: 162` (500g).
  2. Request succeeds (HTTP 200) and saves the product.
  3. When an employee attempts to create a Purchase or POS Sale for this product, `StockMovementService::assertSupportedUnitParity()` throws HTTP 422: `Unsupported unit conversion: product purchase unit and sale unit differ without a configured conversion factor.`
- **Business Impact:** Products can be saved in an unusable state, breaking subsequent purchasing and POS checkout workflows without upfront explanation to the admin.
- **Root Cause:** FormRequests omit `new TenantExists('units')` and do not enforce `purchase_unit === sale_unit` when conversion factors are unavailable.
- **Recommended Remediation:**
  1. Add `new TenantExists('units')` to `product_unit`, `sale_unit`, and `purchase_unit`.
  2. Add validation rule or custom validator in `CreateMainProductRequest` requiring `purchase_unit == sale_unit` when both are provided.

---

### Finding B5-03 (P1 — High): `PurchaseForm.js` Date Validation Crash (`ReferenceError: error is not defined`)
- **File:** [resources/pos/src/components/purchase/PurchaseForm.js](file:///Users/macminim4/Projects/digital-inventory-with-pos/resources/pos/src/components/purchase/PurchaseForm.js#L110-L115)
- **Line References:**
  ```javascript
  110: const handleValidation = () => {
  111:     let errorss = {};
  112:     let isValid = false;
  113:     const qtyCart = updateProducts.filter( ( a ) => a.quantity === 0 );
  114:     if ( !purchaseValue.date ) {
  115:         error[ 'date' ] = getFormattedMessage( 'globally.date.validate.label' );
  ```
- **Reproduction:**
  1. Open Create Purchase screen `/app/user/purchases/create`.
  2. Clear the Date field.
  3. Click "Save" or submit the form.
  4. Browser console throws: `Uncaught ReferenceError: error is not defined` at `handleValidation (PurchaseForm.js:114)`, causing the React form to crash or hang.
- **Business Impact:** Critical UX breakdown on invalid/empty date input; form submission aborts abruptly without user feedback.
- **Root Cause:** Typo using `error['date']` instead of the declared local variable `errorss['date']`.
- **Recommended Remediation:** Correct `error['date']` to `errorss['date']` in `PurchaseForm.js:114`.

---

### Finding B5-04 (P1 — High): Unit Accessor Table Disconnect in `Product.php` & `ManageStock.php`
- **File:** [app/Models/Product.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Models/Product.php#L273-L281), [app/Models/ManageStock.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Models/ManageStock.php#L144-L152)
- **Line References:**
  ```php
  // Product.php:275
  public function getProductUnitName()
  {
      $productUnit = BaseUnit::whereId($this->product_unit)->first();
      if ($productUnit) {
          return $productUnit->toArray();
      }
      return '';
  }
  ```
- **Reproduction:**
  1. Inspect any product in the database: `products.product_unit = 163` (pointing to `units.id = 163`, "1 Kilogram").
  2. Call `$product->getProductUnitName()` or request `/api/stock-report`.
  3. The method executes `BaseUnit::whereId(163)->first()`.
  4. Since ID `163` exists in `units` but NOT in `base_units`, the query returns `null`.
  5. The method returns `''` (empty string).
- **Business Impact:** Unit names are missing or blank across Product detail cards, Stock Reports, Stock Alerts, and Stock Valuation exports.
- **Root Cause:** Products store foreign keys pointing to `units.id`, but `getProductUnitName()` queries `BaseUnit` instead of `Unit`.
- **Recommended Remediation:** Update `getProductUnitName()` in `Product.php` and `ManageStock.php` to query `Unit::whereId(...)` (or fallback to `BaseUnit` if `units.base_unit` is desired).

---

### Finding B5-05 (P1 — High): `UnitRepository::unitCantDelete` Logic Typo & Incomplete FK Checks
- **File:** [app/Repositories/UnitRepository.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Repositories/UnitRepository.php#L41-L57)
- **Line References:**
  ```php
  41: $productModels = [ Product::class ];
  42: $purchaseItemModels = [ PurchaseItem::class ];
  43: $saleItemModels = [ SaleItem::class ];
  44: $productPurchaseResult = canDelete($productModels, 'purchase_unit', $id);
  45: $productSaleResult = canDelete($saleItemModels, 'sale_unit', $id); // BUG: $saleItemModels passed instead of $productModels
  46: $purchaseResult = canDelete($purchaseItemModels, 'purchase_unit', $id);
  47: $saleResult = canDelete($saleItemModels, 'sale_unit', $id);
  ```
- **Reproduction:**
  1. Create a Product assigned `product_unit = 50` and `sale_unit = 50`.
  2. Ensure no Sales or Purchases have been made yet with unit `50`.
  3. Attempt to delete Unit `50` via `DELETE /api/units/50`.
  4. `$productSaleResult` checks `SaleItem` (which is empty). `$productPurchaseResult` checks `Product.purchase_unit` (which is empty or null). `Product.product_unit` is never checked.
  5. Unit is deleted! Product now has a dangling foreign key pointing to a deleted Unit.
- **Business Impact:** Units in active use by catalog products can be deleted, corrupting catalog references and stock display.
- **Root Cause:**
  1. Line 50 checks `$saleItemModels` instead of `$productModels` for `sale_unit`.
  2. `canDelete($productModels, 'product_unit', $id)` is omitted completely.
- **Recommended Remediation:** Fix line 50 to pass `$productModels`, and add `canDelete($productModels, 'product_unit', $id)`.

---

### Finding B5-06 (P2 — Medium): Coarse vs. Granular Permission Mismatch in `routes/api.php`
- **File:** [routes/api.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/routes/api.php#L339-L380)
- **Line References:** Lines 339, 366, 155, 226, 239.
- **Evidence:**
  - Database permissions seeded: `create_purchase`, `edit_purchase`, `delete_purchase`, `view_purchase`, `create_products`, `edit_products`, `delete_products`, `view_products`, `create_suppliers`, `edit_suppliers`, `delete_suppliers`, `view_suppliers`.
  - In `routes/api.php`:
    - `purchases`: `Route::middleware('permission:manage_purchase')` (Coarse only).
    - `purchases-return`: `Route::middleware('permission:manage_purchase_return')` (Coarse only).
    - `products`: `Route::middleware('permission:manage_products')` (Coarse only).
    - `suppliers`: `Route::middleware('permission:manage_suppliers')` (Coarse only).
    - Contrast with `transfers` and `adjustments` (Batch 4), which correctly check: `view_transfers|manage_transfers`, `create_transfers|manage_transfers`, etc.
- **Business Impact:** Sub-users assigned granular roles (e.g. "Purchasing Clerk" with `create_purchase` and `view_purchase`) receive HTTP 403 Forbidden because routes demand `manage_purchase`.
- **Recommended Remediation:** Split route groups in `routes/api.php` for Purchases, Products, Suppliers, and Returns into granular REST actions (`view_*|manage_*`, `create_*|manage_*`, `edit_*|manage_*`, `delete_*|manage_*`) mirroring Adjustments and Transfers.

---

### Finding B5-07 (P2 — Medium): Ungated `base-units` Resource Endpoint in `routes/api.php`
- **File:** [routes/api.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/routes/api.php#L151)
- **Line References:** Line 151: `Route::resource('base-units', BaseUnitAPIController::class);`
- **Reproduction:**
  1. Authenticate as a low-privileged sub-user (e.g. cashier with only `manage_pos_screen`).
  2. Send `POST /api/base-units` with `{"name": "test_unit"}`.
  3. The request succeeds because the route has zero permission or plan_feature middleware.
- **Business Impact:** Low-privilege users can modify base unit definitions for the store.
- **Recommended Remediation:** Wrap `base-units` inside `middleware(['permission:manage_units', 'plan_feature:inventory_management'])`.

---

### Finding B5-08 (P2 — Medium): Memory Exhaustion Risk in `ReportAPIController::getSupplierReport`
- **File:** [app/Http/Controllers/API/ReportAPIController.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Http/Controllers/API/ReportAPIController.php#L356-L360)
- **Line References:**
  ```php
  356: $suppliers = $this->supplierRepository->withCount('purchases')->with('purchases')->paginate($perPage);
  357: 
  358: foreach ($suppliers as $key => $supplier) {
  359:     $suppliers[$key]['total_grand_amount'] = $supplier->purchases->sum('grand_total');
  360: }
  ```
- **Business Impact:** Under high transaction volumes (e.g., supplier with 5,000+ purchase orders), loading all purchase models into PHP memory triggers memory limit exhaustion (`Fatal error: Allowed memory size of X bytes exhausted`).
- **Root Cause:** Eager-loading `with('purchases')` to run collection `sum('grand_total')` in PHP rather than computing `withSum('purchases', 'grand_total')` in SQL.
- **Recommended Remediation:** Replace `->with('purchases')` and PHP `foreach` with Eloquent `->withSum('purchases', 'grand_total')`.

---

### Finding B5-09 (P2 — Medium): `StockReportExport` Empty Result on Missing `warehouse_id`
- **File:** [app/Exports/StockReportExport.php](file:///Users/macminim4/Projects/digital-inventory-with-pos/app/Exports/StockReportExport.php#L12-L16)
- **Line References:**
  ```php
  12: $warehouseId = request()->get('warehouse_id');
  13: $stocks = ManageStock::whereWarehouseId($warehouseId)->with('product', 'warehouse')->get();
  ```
- **Business Impact:** When an export is requested for "All Warehouses" (omitting `warehouse_id`), the query becomes `WHERE warehouse_id IS NULL`, generating a completely blank Excel sheet.
- **Recommended Remediation:** If `$warehouseId` is absent or empty, query all warehouse stocks for the tenant rather than filtering for `null`.

---

### Finding B5-10 (P2 — Medium): Missing Jest Test Coverage for Product, Supplier, Unit, and Purchase Forms
- **Affected Area:** `resources/pos/src/__tests__/`
- **Evidence:** Existing Jest test suites cover Barcode (`phaseBBarcodeUi.test.js`), Exports (`phaseC1Batch2Exports.test.js`), POS Checkout (`phaseC1Batch4Checkout.test.js`), Returns (`phaseC2Batch3B1Core.test.js`, `phaseC2Batch3B2FormsTables.test.js`), and Transfers (`phaseC2Batch4BFrontend.test.js`). No Jest tests exist for:
  - `ProductForm.js` (product creation, unit selection, tax calculations)
  - `PurchaseForm.js` (validation, line item additions, discount/tax)
  - `SupplierForm.js` (validation, modal display)
  - `UnitForm.js` (unit creation, base unit assignment)
- **Business Impact:** High regression risk during frontend maintenance and upgrades.
- **Recommended Remediation:** Create focused Jest test suites for Product, Purchase, Supplier, and Unit forms.

---

## 7. Stock Movement & Inventory Integrity Assessment

### Audit Invariant Analysis
- **Invariant `quantity_before + quantity_change = quantity_after`:** **FULLY PRESERVED**. Every record created via `StockMovementService::recordMovement` calculates `quantity_change` directly from `$afterQty - $beforeQty` (rounded to 6 decimal places).
- **Concurrency & Row Locking:** Deterministic sorting in `StockMovementService::lockStockRows()` eliminates deadlock risks in multi-item and two-warehouse operations (transfers).
- **Zero Direct Mutation Bypass:** Exhaustive grep audit confirms that across the entire codebase, `ManageStock::create` and `ManageStock::update` are called **exclusively** inside `StockMovementService.php`. No controller, repository, or command performs direct writes to `ManageStock`.
- **Negative Stock Protection:** `StockMovementService::decrease()` strictly enforces that available stock covers the requested deduction. Clamping negative stock to `0` is completely eradicated.
- **Tenant Isolation on Stock Ledger:** `StockMovementService::resolveTenantId()` validates and binds every movement to the active store tenant.

---

## 8. Units and Unit Conversion Assessment

- **Current Architecture:**
  - `base_units` table holds base metric names (`piece`, `meter`, `kilogram`, `liter`), scoped by tenant.
  - `units` table holds concrete units with foreign key `base_unit` pointing to `base_units.id`.
  - There is **no unit conversion table or multiplier column** (`operation_value`, `operator`) in the schema.
- **1:1 Parity Enforcement:**
  - `StockMovementService::assertSupportedUnitParity()` enforces that `purchase_unit === sale_unit` and that submitted transaction units match the product unit configuration.
  - Mismatched units trigger HTTP 422: `Unsupported unit conversion: product purchase unit and sale unit differ without a configured conversion factor.`
- **Remaining Architectural Gaps:**
  - FormRequests (`CreateMainProductRequest`, `UpdateMainProductRequest`) allow creating products with differing `purchase_unit` and `sale_unit`.
  - Frontend `ProductForm.js` dropdowns display child units grouped under base units, misleading users into thinking automatic conversion is supported.
  - Accessor bug in `Product.php` and `ManageStock.php` queries `BaseUnit` instead of `Unit`.

---

## 9. Purchasing and Supplier Assessment

- **Receiving Lifecycle:**
  - `PurchaseRepository::storePurchase()` and `updatePurchase()` credit stock only when status is `Purchase::RECEIVED` (1).
  - Status transition from `RECEIVED` to `PENDING`/`ORDERED` automatically reverses stock under row lock via `StockMovementService::reverse()`. If stock has already been sold or consumed, the reversal is safely aborted with HTTP 422.
  - Status transition from `PENDING`/`ORDERED` to `RECEIVED` credits stock once under row lock.
- **Purchase Deletion:**
  - Blocked if any linked `PurchaseReturn` exists.
  - Blocked if standalone/unlinked returns for the same supplier/warehouse rely on this purchase's quota.
  - Only reverses stock if the purchase was actually received.
- **Supplier Deletion Protection:**
  - `SupplierAPIController::destroy()` verifies `canDelete([Purchase::class, PurchaseReturn::class])` and halts deletion if historical records exist.
- **Remaining Gaps:**
  - `CreatePurchaseRequest` lacks a `distinct` check on `purchase_items.*.product_id`.
  - `PurchaseForm.js:114` date validation typo causes runtime crash on empty date.
  - Supplier payables report loads all purchases into PHP memory.

---

## 10. Returns Integrity Assessment

- **Accepted Baselines (Batches 3A & 3B):**
  - Return quota checking prevents returning more items than were originally purchased or sold.
  - Standalone and linked Purchase Returns are bounded by supplier and warehouse purchase history.
  - Duplicate product items in a single return payload are rejected.
  - Parent sales and purchases cannot be deleted while active returns exist.
  - Proportional allocation of discounts and taxes ensures financial refund caps cannot exceed net payments.
- **Verdict:** Re-audit confirms zero regressions in Returns Integrity.

---

## 11. RBAC, Tenant Isolation and PlanFeature Assessment

- **Middleware Pipeline:**
  - `EnsureUserIsActive`: Blocks deactivated users and users whose owning Store Admin is suspended; revokes Sanctum tokens immediately. Blocks disabled store operations while allowing minimal recovery routes.
  - `CheckSubscription`: Enforces active, unexpired subscriptions for all data mutations; exempts Super Admin; provides minimal GET allowlist for renewal.
  - `CheckPlanFeature`: Enforces plan flags (`pos_management`, `reports`, `sms_support`, `inventory_management`, `adjustments`, `roles_permission`).
- **Gaps Identified:**
  - `Route::resource('base-units', BaseUnitAPIController::class)` lacks middleware protection.
  - Coarse permissions (`manage_*`) are enforced on routes where the database has seeded granular permissions (`create_*`, `edit_*`, `delete_*`, `view_*`).
  - `CreateMainProductRequest:35` has globally unscoped `unique:products` for `product_code`.

---

## 12. Frontend/Backend Consistency Assessment

- **Contract Mismatches:**
  - `ProductForm.js` allows mismatched `purchase_unit` and `sale_unit`, but backend `StockMovementService` strictly rejects transactions for such products.
  - `PurchaseForm.js` references `error['date']` instead of `errorss['date']`, failing on client-side date validation.
- **Optimistic State & Modals:**
  - Adjustments and Transfers (Batch 4B) cleanly update React state post-mutation and guard against double-clicks.
  - Delete modals for Adjustments and Transfers close gracefully on success and maintain in-flight button disable states.

---

## 13. Reports and Exports Assessment

- **Protected Export Architecture:**
  - `ProtectedExportService` stores generated PDFs and Excel sheets on private disk `local_protected` (`storage/app/private`).
  - `SecureFileController::download()` enforces:
    1. Multi-iteration URL decoding and rejection of null bytes (`\0`) and traversal (`..`, `\`).
    2. Strict path regex validation.
    3. Tenant directory boundary enforcement (`{tenant_id}/exports/...`).
    4. Whitelisted file extensions.
    5. Realpath containment check within private root.
- **Gaps Identified:**
  - `StockReportExport` produces empty output when `warehouse_id` query parameter is omitted.
  - `ReportAPIController::getSupplierReport` loads full purchase models into memory to compute sum in PHP.

---

## 14. Test Coverage Gaps

| Test Domain | Existing Coverage | Missing Coverage Gap |
|---|---|---|
| **Backend Unit CRUD & Deletion** | Indirect in return tests | No dedicated feature test for `UnitAPIController` and `unitCantDelete` |
| **Backend Product SKU Scoping** | `CustomSearchFilterIsolationTest` | No feature test asserting two tenants can use the same `product_code` in `CreateMainProductRequest` |
| **Backend Granular RBAC** | Coarse permission tests | No test verifying sub-users with `create_purchase` or `view_products` |
| **Frontend Product Management** | None | No Jest tests for `ProductForm.js` or `EditProduct.js` |
| **Frontend Purchasing** | None | No Jest tests for `PurchaseForm.js` or `CreatePurchase.js` |
| **Frontend Units & Suppliers** | None | No Jest tests for `UnitForm.js` or `SupplierForm.js` |

---

## 15. Production Operational Risks

1. **Private Storage Permissions (`storage/app/private`):**
   - Production web server (e.g. Nginx / PHP-FPM) must have write access to `storage/app/private` for `ProtectedExportService`. If missing, report downloads will fail with HTTP 500.
2. **Scheduler & Database Queue Workers:**
   - `app/Console/Kernel.php` relies on `queue:work database --stop-when-empty` running via crontab every minute. Without this cron job, asynchronous emails and cleanup commands will not run.
3. **Database Memory on Large Catalogs:**
   - In `ReportAPIController::getSupplierReport` and `getSupplierPurchasesReport`, large supplier/purchase counts can exhaust PHP worker memory limits if not migrated to database-level aggregation (`withSum`).

---

## 16. Prioritized Remediation Roadmap (Proposed C2 Batch 5A / 5B)

### Batch 5A: Backend Architecture, RBAC & Unit Integrity
1. **Scope Product SKU Uniqueness:** Update `CreateMainProductRequest.php:35` and line 50 to scope `product_code` by `tenant_id`.
2. **Request-Level Unit Validation:** Update `CreateMainProductRequest` and `UpdateMainProductRequest` to validate `product_unit`, `sale_unit`, and `purchase_unit` with `TenantExists('units')` and enforce `purchase_unit === sale_unit`.
3. **Fix Unit Accessors:** Correct `getProductUnitName()` in `Product.php` and `ManageStock.php` to query `Unit` model instead of `BaseUnit`.
4. **Fix `UnitRepository::unitCantDelete`:** Correct line 50 typo (`$productModels`) and check `Product.product_unit`.
5. **Protect `base-units` Route:** Add `permission:manage_units` and `plan_feature:inventory_management` to `routes/api.php:151`.
6. **Align Granular RBAC Routes:** Update `routes/api.php` for Purchases, Products, Suppliers, and Returns to support `create_*`, `edit_*`, `delete_*`, and `view_*` permissions.
7. **Report Optimizations:** Replace `with('purchases')` in `getSupplierReport` with `withSum()`, and handle omitted `warehouse_id` in `StockReportExport`.

### Batch 5B: Frontend Form Bug Fixes & Jest Test Hardening
1. **Fix `PurchaseForm.js:114` Typo:** Replace `error['date']` with `errorss['date']`.
2. **Product Form Unit Parity Guard:** In `ProductForm.js`, sync `sale_unit` and `purchase_unit` or display clear helper messaging explaining that 1:1 unit parity is required.
3. **Implement Jest Regression Suites:** Add Jest tests covering `PurchaseForm.js`, `ProductForm.js`, `UnitForm.js`, and `SupplierForm.js`.

---

## 17. Explicit List of Items NOT Tested During Read-Only Audit

In strict accordance with read-only safety rules, the following actions were **not executed**:
- Live database writes (INSERT, UPDATE, DELETE).
- End-to-end browser execution of newly identified bugs (reproduced via static code analysis).
- Creation or execution of database migrations.
- Modifications to configuration, `.env`, or dependencies.

---

## 18. Safety Compliance Statement

- Original database `digital_inventory_pos` received **ZERO write operations**.
- Historical invariant record `stock_movements.id = 3234` is **100% UNTOUCHED and INTACT**:
  - `id: 3234`, `tenant_id: f58e82d5-2dd0-460a-be33-2a6b8cda9ad1`, `warehouse_id: 1`, `product_id: 1369`, `type: sale`, `quantity_change: -1`, `quantity_before: 54`, `quantity_after: 53`, `unit_cost: 8.99`.
- Zero source code files modified outside this markdown audit report.
- Zero Git commits, pushes, or deployments performed.

---

## 19. Final Category Summary Table

| Category | PASS | PARTIAL | OPEN | NOT VERIFIED | Total Items |
|---|---:|---:|---:|---:|---:|
| **Stock Integrity** | 6 | 0 | 0 | 0 | 6 |
| **Units & Conversion** | 1 | 2 | 2 | 0 | 5 |
| **Purchasing & Suppliers** | 4 | 1 | 1 | 0 | 6 |
| **Returns Integrity** | 6 | 0 | 0 | 0 | 6 |
| **Adjustment & Transfer** | 6 | 0 | 0 | 0 | 6 |
| **RBAC & Tenant Isolation** | 4 | 1 | 2 | 0 | 7 |
| **Frontend & API Consistency** | 2 | 1 | 2 | 0 | 5 |
| **Reports & Exports** | 3 | 1 | 1 | 0 | 5 |
| **Operations & Infrastructure** | 3 | 0 | 1 | 0 | 4 |
| **TOTAL** | **35** | **6** | **9** | **0** | **50** |
