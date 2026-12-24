# Purchase Variable Product Search Investigation

**Date:** 2026-12-24  
**Scope:** Read-only investigation of Purchase → Create Purchase product search not showing variable product variations (e.g. parent চিয়া সিড, SKUs `HAF-0079` / `HAF-0080`).  
**Status:** Investigation complete. **No source code, database records, stock, or migrations were changed.** Fix is pending approval.

---

## 1. Executive Summary

The primary cause is a **catalog truncation regression** introduced by commit `0275e56` (`fix: enforce safe pagination limits`, 2026-12-06).

- Purchase fetches its product picker with `GET /api/products?page[size]=0` (`resources/pos/src/store/action/productAction.js:158-172`).
- The new `getPageSize()` (`app/helpers.php:20-35`) rejects non-positive `page.size` values and falls back to `10`.
- `ProductAPIController::index()` calls `paginate($perPage)` (`app/Http/Controllers/API/ProductAPIController.php:57,139`) and, without an explicit sort/POS sort, order is `products.id desc` (`:133-135`).
- Result: Purchase now receives only the **newest 10 active products**. `ProductSearch` performs only local Fuse filtering over that already-fetched array and never calls the backend search endpoint (`resources/pos/src/shared/components/product-cart/search/ProductSearch.js:25-44,109-119`). Any variation outside those 10 rows cannot be found by name, variation label, or SKU.

Before `0275e56`, `getPageSize()` returned the raw `page.size` value (`0`), `paginate(0)` fell through to `BaseModel::getPerPage()` (`app/Models/BaseModel.php:24-35`), and the loose `page_size == 0` check returned `static::count()`, i.e. the full catalog. The frontend's `page[size]=0` convention worked by accident through that fallback.

Product Edit → Warehouse Inventory continues to show all variations because it calls `GET /api/main-products/{id}` via `fetchMainProduct()` (`productAction.js:395-411`; `EditProduct.js:121,131`), and `MainProductAPIController::show()` eager-loads **all** nested child `products` (`app/Http/Controllers/API/MainProductAPIController.php:90-107`; `app/Models/MainProduct.php:68-103,134-137`) without pagination.

Variation IDs, purchase selection payload, validation, and stock-in logic are structurally correct once the variation row is present. Parent/root SKU duplication (`HAF-0079` in `main_products` and on the first child in `products`) is permitted across tables and is **not** the cause of missing variations.

---

## 2. Root Cause Detail

### 2.1 The pagination regression

**Commit:** `0275e56b39b431367f4b48f4619f57bbadd3979e` — `fix: enforce safe pagination limits` (2026-12-06 22:25:22 +0600). Changed `app/helpers.php` and added `tests/Unit/GetPageSizeHelperTest.php`.

Before:

```php
function getPageSize($request)
{
    return $request->input('page.size', 10);
}
```

After (`app/helpers.php:20-35`):

```php
function getPageSize($request, int $default = 10, int $max = 100): int
{
    $rawSize = $request->input('page.size');

    if (! is_scalar($rawSize) || is_bool($rawSize)) {
        return $default;
    }

    $validated = filter_var($rawSize, FILTER_VALIDATE_INT);
    if ($validated === false || $validated < 1) {
        return $default;
    }

    return min($validated, $max);
}
```

Consequences:

- `page[size]=0` → `10`.
- `page[size]=101` or larger → `100`.
- Negative/malformed values → `10`.
- `tests/Unit/GetPageSizeHelperTest.php` explicitly asserts `zero and negative values` fall back to default `10`; this is now intentional security/performance behavior. Reverting it would reintroduce unbounded queries and fail that test.

### 2.2 Backend pagination flow

`ProductAPIController::index()` (`app/Http/Controllers/API/ProductAPIController.php:55-151`):

1. `$perPage = getPageSize($request);` (`:57`) → `10` for `page[size]=0`.
2. `applyMasterLifecycleFilter($products, $request, 'products', 'is_active');` (`:60`) → defaults to active rows only (`is_active = true OR NULL`) (`app/Http/Controllers/AppBaseController.php:86-108`).
3. Optional warehouse filter (`:66-85`) and server search (`:87-101`).
4. Eager-loads relations including `variationProduct.variation` and `variationProduct.variationType` (`:103-116`).
5. Without `sort`, orders by `products.id desc` (`:133-135`).
6. Calls `$products->paginate($perPage)` (`:139`) → returns `per_page = 10`, `total = N`, only newest 10 rows.

The endpoint **does** support server-side search, but not used by Purchase:

- Direct `search` query param: `ProductAPIController.php:87-101` (matches `products.name`, `products.code`, `products.product_code`, `mainProduct.name`, and `variationProduct.variationType.name`).
- `filter[search]` query param: `ProductRepository::$fieldSearchable` (`app/Repositories/ProductRepository.php:25-41`) includes `variationProduct.variationType.name`, handled by `JSONApiFilterCriteria` (`app/Repositories/Criteria/JSONApiFilterCriteria.php:32-48`) and `CustomSearchFilter` (`app/Filters/CustomSearchFilter.php:73-88`).
- Server ordering/filtering does not change the fact that Purchase never sends a search term; it always fetches only the first page.

### 2.3 Historical behavior (why `page[size]=0` used to work)

`BaseModel::getPerPage()` (`app/Models/BaseModel.php:24-35`):

```php
$pageSize = request()->get('page_size');
if ($pageSize == 0) {
    $count = static::count();
    if ($count > 0) {
        return $count;
    }
}
return $this->perPage;
```

When `getPageSize()` returned `0`, Eloquent's `paginate(0)` treated `0` as falsy and called `$this->model->getPerPage()`. With no `page_size` query param, `null == 0` is true in PHP's loose comparison, so `getPerPage()` returned the full row count. Thus `page[size]=0` returned all rows before `0275e56`. Now `getPageSize()` returns `10`, so `paginate(10)` never reaches the fallback.

### 2.4 Why Product Edit → Warehouse Inventory shows variations

- `EditProduct.js:121,131` calls `fetchMainProduct(id)`.
- `productAction.js:395-411` calls `GET main-products/{id}`.
- `MainProductAPIController::show()` (`:90-107`) eager-loads `products.media`, `products.stock`, `products.stocks.warehouse`, `products.variationProduct.variation`, `products.variationProduct.variationType`.
- `MainProduct::products()` is `hasMany(Product::class)` (`app/Models/MainProduct.php:134-137`) with no pagination and no active filter.
- `MainProduct::prepareAttributes()` embeds all `products` rows (`:87-92`).
- `ProductWarehouseStockEditor` reads `mainProduct.attributes.products` (`resources/pos/src/components/product/ProductWarehouseStockEditor.js:21-24`) and shows every child variation with its per-warehouse stock.

This path is not affected by `getPageSize()`, so the discrepancy is expected.

---

## 3. Frontend Trace — Purchase and Other Consumers

### 3.1 Purchase flow

1. `PurchaseForm.js:105-107`:
   ```js
   useEffect(() => {
       purchaseValue.warehouse_id.value ? fetchAllProducts() : null
   }, [purchaseValue.warehouse_id]);
   ```
2. `productAction.js:158-172`:
   ```js
   export const fetchAllProducts = () => async (dispatch) => {
       apiConfig.get(`products?page[size]=0`)...
   };
   ```
   Dispatches payload to `productActionType.FETCH_ALL_PRODUCTS`, which populates Redux `products`.
3. `PurchaseForm.js:510-513` maps `products` and builds `customProducts` via `preparePurchaseProductArray(products)`.
4. `PurchaseForm.js:337-339` renders:
   ```jsx
   <ProductSearch values={purchaseValue} products={products} isAllProducts={true} ... />
   ```
5. `ProductSearch.js:25-37` maps each fetched API row:
   - `name` = `formatProductVariationLabel(item.attributes.name, item)` (parent name + variation type/pack size).
   - `variation_name` = `item.attributes.variation_product.variation_type_name` (or empty).
   - `code` = `item.attributes.code` (child SKU).
   - `product_code` = `item.attributes.product_code`.
   - `id` = `item.id` (child product ID).
6. `ProductSearch.js:39-44`: because `isAllProducts` is true, it does **not** filter by `stock > 0`; it simply maps `products`.
7. `ProductSearch.js:109-119`: `ReactSearchAutocomplete` runs Fuse locally with keys `['name', 'variation_name', 'code', 'product_code']`. There is **no backend request** on type, no pagination, no debounce/min-length server call.
8. Selection:
   - `handleOnSearch(string)` calls `onProductSearch(string)`; exact `attributes.code === code` check (`:51`) works only for rows in `products`.
   - `handleOnSelect(result)` calls `onProductSearch(result)`; exact `attributes.code === result.code` works only for rows in `products`.
   - If not found in `products`, `newId` is empty and the function returns without adding (`:54-76`).
   - If found, `searchPurchaseProduct(newId[0])` fetches single product detail (used by `purchaseProductReducer`) and the item added to `updateProducts` is `customProducts.find(element => element.product_id === targetId)` (`:67-71`). Because `customProducts` is derived from the same truncated `products` array, an unfetched variation cannot be selected even if its detail endpoint would return it.

### 3.2 Variation label mapping

- `VariationProduct::prepareAttributes()` (`app/Models/VariationProduct.php:47-57`) returns `variation_name` = `Variation.name` (group, e.g. `Pack Size`) and `variation_type_name` = `VariationType.name` (option, e.g. `১০০ গ্রাম`).
- `formatProductVariationLabel()` (`resources/pos/src/components/product/productWarehouseStockHelpers.js:140-175`) uses `variation_type_name` first, falling back to `pack_size`/`pack_size_unit`; e.g. parent `চিয়া সিড` + `১০০ গ্রাম` renders `চিয়া সিড — ১০০ গ্রাম`.
- `ProductSearch` uses `variation_type_name` for both display name and `variation_name` Fuse key. Verified by existing frontend label tests (`multilingualAndVariationPackSize.test.js`, `singleProductPackSize.test.js`; all passed, see §6.2).

### 3.3 Other affected call sites

`productAction.js:174-188` `fetchProductsByWarehouse()` also uses `products?page[size]=0&warehouse_id=${id}`. It is used by:

- `resources/pos/src/components/sales/SalesForm.js:140`
- `resources/pos/src/components/purchaseReturn/PurchaseReturnForm.js:109`
- `resources/pos/src/components/saleReturn/SaleReturnForm.js:142`
- `resources/pos/src/components/quotations/QuotationForm.js:95`
- `resources/pos/src/components/transfers/TransferForm.js:111`
- `resources/pos/src/components/adjustments/AdjustmentForm.js:57`
- `resources/pos/src/components/printBarcode/PrintBarcode.js:92`

Therefore the same first-10 truncation can affect product pickers in Sales, Returns, Quotations, Transfers, Adjustments, and Print Barcode.

Additionally, `posAllProductAction.js` still contains legacy actions using `products?page[size]=0` (`:11-25`, `:27-52`), and numerous other Redux actions use `page[size]=0` for master data (product categories, brands, base units, units, customers, suppliers, warehouses, roles, permissions, payment methods, variations, etc.). Any endpoint that calls `getPageSize()` will now also return only the default 10 rows for those calls. A broader audit is recommended (see §8).

---

## 4. Data Model, Serialization, and Stock Relationships

### 4.1 Tables and relationships

- `main_products`: root/parent product record; fields `id`, `tenant_id`, `name`, `code`, `product_type` (`1 = Single`, `2 = Variable`). Created as `MainProduct` (`database/migrations/2023_12_22_064744_create_main_products_table.php`).
- `products`: sellable product rows. For variable products, each variation is a child `Product` row with `main_product_id` pointing to `main_products.id`. Child has its own `id`, `name`, `code` (SKU), `product_code` (barcode), price/cost fields, `is_active`.
- `variation_products`: join table mapping child `product_id` to `variation_id` and `variation_type_id` (`database/migrations/2023_12_21_090730_add_variation_products_table.php`; model also has `main_product_id`, `tenant_id` in fillable).
- `variations`: option group name (e.g. `Pack Size`).
- `variation_types`: option value under a variation (e.g. `১০০ গ্রাম`, `২৫০ গ্রাম`).

There is no `is_variation` column or query filter on `products`; `/api/products` returns sellable `products` rows (single products + child variations), not `main_products` roots. No variation exclusion filter is responsible for the missing variations.

### 4.2 How variations are created

- **Add variation path:** `VariableProductService::createChildVariation()` (`app/Services/Product/VariableProductService.php:250-340`):
  - `name` = `$mainProduct->name` (`:286`).
  - `code` = variation SKU (`:288`).
  - `product_code` = provided barcode or falls back to SKU (`:275-278,289`).
  - `main_product_id` = parent (`:286`), `is_active` from payload or true (`:280-282,310`).
  - Persists through `ProductRepository::storeProduct()` (`:314`).
  - Creates `VariationProduct` with `product_id`, `variation_id`, `variation_type_id`, `main_product_id` (`:316-322`).
- **Import path:** `ProductAndVariationImportHandler` (`app/Services/Importing/Handlers/ProductAndVariationImportHandler.php:126-179`):
  - Creates/finds `MainProduct`, creates child `Product` with `name`, generated/imported `code`, and `product_code = mainProduct->code` (`:148-165`, notably `:153`).
  - If variation fields present, creates `Variation`/`VariationType` and `VariationProduct` (`:167-179`).

Both paths produce normal `products` rows that are eligible for `/api/products`.

### 4.3 Serialization

- `ProductCollection` (`app/Http/Resources/ProductCollection.php`) uses `ProductResource` extending `BaseJsonResource`; `BaseJsonResource::toArray()` invokes `asJsonResourceWithRelationships()` (`app/Traits/HasJsonResourcefulData.php:33-57`), which embeds `attributes` from `Product::prepareAttributes()`.
- `Product::prepareAttributes()` (`app/Models/Product.php:266-338`) returns:
  - `name`, `code`, `product_code`, `main_product_id`, pricing/category/brand/unit fields, `is_active`, `stock`, `warehouse`, `in_stock`, etc. (`:288-327`).
  - `variation_product` only if the relation is loaded (`:333-335`), from `VariationProduct::prepareAttributes()` (`:47-57`).
- `ProductAPIController::index()` eager-loads `variationProduct.variation` and `variationProduct.variationType` (`:103-116`), so serialization of variations is complete when rows are included in the page.

### 4.4 Warehouse-specific stock

- On `/api/products` without warehouse filter: `ProductAPIController` eager-loads `stocks.warehouse` (`:103-111`) and `Product::prepareAttributes()` calls `warehouse($this->id)` (`:322`), which groups loaded `stocks` by warehouse and returns `[{warehouse_id, total_quantity, name}]` (`app/Models/Product.php:451-477`). `in_stock` sums `stocks` (`:482-491`).
- With `warehouse_id` filter: controller adds `whereHas('stock', ...)` and eager-loads `stock` scoped to that warehouse (`:66-80`), and sets `useWarehouseScopedInStock = true` (`:143-147`); `prepareAttributes` returns scoped `stock` and `in_stock` (`:321-326`).
- Purchase `fetchAllProducts()` does **not** pass `warehouse_id`, so `/api/products` returns all active products regardless of stock in the selected warehouse. `PurchaseTable` resolves displayed stock by matching `in_warehouse_stock` entries to the selected warehouse name or falling back to `stock` (`resources/pos/src/shared/components/purchase/PurchaseTable.js:126-133`). Once a row is selected, its warehouse stock is shown as expected.
- Product Edit builds `childProducts` from `mainProduct.attributes.products` and reads each child's `warehouse` array via `getSubProductWarehouseStock()` (`productWarehouseStockHelpers.js:5-16`, `ProductWarehouseStockEditor.js:21-24,75-117`). Because `main-products/{id}` includes all child rows, all variations and their per-warehouse stock are visible there.

---

## 5. Selection, Payload, Validation, and Save Logic

The variation selection and purchase save flow is structurally correct once the variation row is present in the fetched list.

1. **Cart item creation:** `preparePurchaseProductArray()` (`resources/pos/src/shared/prepareArray/preparePurchaseArray.js:1-31`) maps each API row to `product_id: product.id`, `id: product.id`, plus stock/warehouse/pricing/unit fields. For a variation row, `product.id` is the **child `products.id`**, not `main_products.id`.
2. **PurchaseForm submit:** `prepareData()` (`PurchaseForm.js:223-231`) builds payload with `purchase_items: updateProducts` and `warehouse_id`.
3. **Request validation:** `CreatePurchaseRequest` (`app/Http/Requests/CreatePurchaseRequest.php:40-44`) validates:
   - `purchase_items` required array min 1.
   - `purchase_items.*.product_id` = `required|integer|distinct` + `TenantExists('products')`.
   - quantity > 0, cost numeric >= 0, purchase unit tenant-scoped.
   - Duplicate check in frontend `PurchaseForm.js:113-114` uses `product_id || id`.
4. **Repository save:** `PurchaseRepository::storePurchase()` (`app/Repositories/PurchaseRepository.php:67-168`):
   - Validates each `product_id` resolves to a `Product` (tenant-scoped), rejects archived/inactive product (`is_active !== null && !is_active`), validates unit parity (`:109-120`).
   - Creates `Purchase`, then `storePurchaseItems()` (`:125,240`).
   - If status is `RECEIVED`, increases `ManageStock` through `StockMovementService::increase()` using `(warehouse_id, savedPurchaseItem->product_id)` (`:127-152`), with purchase costing layers (`:155-166`).
5. No code substitutes a parent/main product for a child variation. Stock movement is keyed directly by the child `product_id`, so selecting variation `HAF-0079` / `HAF-0080` and saving a purchase would update that exact variation's stock in the selected warehouse.

**Related flow finding:** `ProductSearch.onProductSearch` calls `searchPurchaseProduct(newId[0])` (`ProductSearch.js:67`), which fetches `GET /products/{id}` and stores it in `purchaseProducts` (`purchaseProductAction.js`, `purchaseProductReducer.js`). However, the cart item actually added is `customProducts.find(element => element.product_id === targetId)` (`ProductSearch.js:68-71`), derived from the already-fetched `products` array. `PurchaseForm`'s `mapStateToProps` (`PurchaseForm.js:510-513`) also receives `purchaseProducts` but `PurchaseForm` does not use it to build `customProducts`. So the single-product fetch cannot rescue a variation missing from `products`; the initial truncated list is the gating defect.

---

## 6. SKU Collision and Parent vs Variation Business Rule Analysis

### 6.1 Is parent/child duplicate code permitted?

Yes. The parent/root code lives in a different table from child SKU codes:

- `main_products.code` (e.g. `HAF-0079`) is in `main_products`; `MainProduct::$rules` only validates images (`app/Models/MainProduct.php:41-43`). There is no cross-table uniqueness rule against `products.code`.
- Child variation SKUs live in `products.code`. Uniqueness is enforced per tenant within `products`:
  - `Product::$rules()` (`app/Models/Product.php:142-156`) declares `code` and `product_code` unique scoped to `tenant_id`.
  - `CreateProductRequest` / `UpdateProductRequest` also apply tenant-scoped unique rules on `products`.
  - `addVariation` request validation applies tenant-scoped unique rules on `products.code` and `products.product_code` (`ProductAPIController.php:315-330`).
  - `VariableProductService::validateBatchUniqueness()` (`:342-396`) checks duplicate/conflicting SKU/barcode within `products` for bulk/batch flows.
- Therefore root `HAF-0079` in `main_products` and first child `HAF-0079` in `products` are allowed. Sibling variants `HAF-0079` and `HAF-0080` are distinct `products.code` values.

**Import caveat:** `ProductAndVariationImportHandler` creates child products directly with `product_code = mainProduct->code` (`:153`) rather than running the add-variation validation, so multiple sibling variations from import can share the same `product_code` (e.g. parent/root code) even though their `code` SKUs must be distinct in normal operations. This can cause **multiple sibling matches** when matching by `product_code`/barcode-like fields, but it does not explain a missing variation or incorrect purchase stock attribution.

### 6.2 Does the collision cause incorrect matching?

- `/api/products` returns only `products` rows (children/single products), not `main_products` roots. Parent code is never a candidate row in Purchase search.
- Exact SKU match in `ProductSearch` compares `item.attributes.code === code` or `item.attributes.code === code.code` (`ProductSearch.js:51`). With `HAF-0079` stored on the child row, only that child product matches; `product_code` is a separate Fuse key.
- Fuse fuzzy search over `code`/`product_code`/names could return multiple suggestions if values overlap, but selecting by code still resolves the child SKU row and uses its `product.id`.
- Purchase save and stock-in use the selected child `product_id`; there is no parent-level substitution or name-based lookup in `CreatePurchaseRequest` or `PurchaseRepository`.
- **Conclusion:** The `HAF-0079` parent/root vs first-child duplication is permitted and is **not** the root cause of the missing variations or an incorrect purchase-item match.

### 6.3 Business rule: parent vs individual variation

- Parent (`main_products`) is the catalog/grouping record; child `products` rows (including variations) are the sellable/purchasable SKUs with their own stock, pricing, SKU, and archive state.
- Purchase selection is child-product-based; no UI/backend path selects the root as a purchasable SKU in Purchase.
- Expected detection of parent name `চিয়া সিড` in Purchase search comes from the child row's `attributes.name` (set to parent name, or formatted child label) and `variation_product.variation_type_name`. Both are returned by `/api/products` when the child row is in the response.

---

## 7. Other Checks Requested

| Area | Finding |
|---|---|
| Pagination | `page[size]=0` now coerced to `10` (`app/helpers.php:20-35`). Max size capped at `100`. `ProductAPIController::index` paginates with `paginate($perPage)` and orders newest first (`:133-139`). This is the primary root cause. |
| Minimum length / debounce | `ProductSearch` has no server request/debounce/min-length logic; it runs Fuse over the already-fetched `products` array (`ProductSearch.js:25-119`). The only practical minimum-length effect is Fuse matching local keys; there is no backend search call to debounce. No debounce bug contributes to the defect. |
| Active / archived filters | `/api/products` defaults to `lifecycle_filter=active` (`AppBaseController.php:86-108`), excluding inactive/archived `products`; `main-products/{id}` nested `products` relation does not filter inactive children, so archived variations still show in Product Edit. `PurchaseRepository::storePurchase()` also rejects archived products (`:113-117`). If the cited variations are archived/inactive in production, they would be independently hidden from `/products`; production state is not accessible here (see §9 BLOCKED). |
| Warehouse filtering | `fetchAllProducts()` does not pass `warehouse_id`; `/api/products` returns all active products and includes all-warehouse stock breakdown. `fetchProductsByWarehouse()` does pass `warehouse_id`, and API restricts to rows with a matching `manage_stocks` row. Purchase display resolves selected warehouse from `in_warehouse_stock` or default `stock` (`PurchaseTable.js:126-133`). |
| `is_variation` / variation exclusion | No `is_variation` column/filter exists in schema/code. `/api/products` does not exclude variation children; they are ordinary `products` rows. The only exclusion affecting them is pagination and the lifecycle active filter. |
| Serialization | `Product::prepareAttributes()` includes `variation_product` from `VariationProduct::prepareAttributes()`; controller eager-loads `variationProduct.variation`/`variationType`. Serialization works for returned rows; not a cause. |
| Variation ID payload / save logic | Cart maps `product.id` → `product_id`/`id`; request validates `TenantExists('products')`; repository checks product active/unit parity and increases stock for that exact child product. Structurally correct. |
| Parent vs individual variation rule | Parent is grouping/main table; child variations are independent purchasable SKUs. No parent substitution in payload/stock. |

---

## 8. Reproduction Evidence and Automated Tests

### 8.1 Read-only local verification

- Static inspection of `getPageSize()` before/after `0275e56` and `BaseModel::getPerPage()` confirms pre-regression full-catalog behavior vs current default `10`.
- Read-only local dev simulation (non-production) against the local tenant catalog with **162 products**:
  - `GET /api/products?page[size]=0` → `per_page = 10`, `last_page = 17`, `total = 162`, returned count `10` (newest rows only).
  - `GET /api/products?page[size]=10` → `per_page = 10`, count `10`.
  - `GET /api/products?page[size]=100` → `per_page = 100`, `last_page = 2`, count `100`.
- Local dev `variation_products` currently has `0` rows, so a full live variation-selection reproduction with local variation fixtures was not possible; evidence for variation behavior comes from static path tracing, repository tests/fixtures, and existing automated tests below.
- Archived Hishna audit (`docs/archive/HISHNA_VARIATION_WAREHOUSE_STOCK_AUDIT.md`, dated Dec 3 2026) recorded **80 sellable SKU rows** for that store, including the two cited চিয়া সিড variations (rows 79/80 at that snapshot). Under current pagination, only the newest 10 active rows would be returned (i.e., at least 70 of those 80 rows would be outside the Purchase picker if all remain active and no newer rows exist). Whether the two cited rows are currently inside or outside the newest-10 window, or inactive, requires production verification (BLOCKED §9).

### 8.2 Existing automated tests executed (no source changes)

**PHPUnit (Laravel):**

| Test | Result | Notes |
|---|---|---|
| `tests/Unit/GetPageSizeHelperTest.php` | **PASS (7 tests)** | Confirms `page.size=0`, `'0'`, negative, malformed fall back to default `10`; valid 1..100 accepted; >100 clamped. This is the intended safety contract. |
| `tests/Feature/PosAllCategoriesPaginationTest.php` | **FAIL before assertions** | SQLite in-memory harness: `no such table: users` (test uses `DatabaseTransactions` without creating schema in this local harness). Not caused by this investigation. |
| `tests/Feature/FinalPreDeploymentQATest.php` | **FAIL before assertions** | `no such column: base_units.tenant_id` in minimal schema. Not caused by this investigation. |
| `tests/Feature/VariableProductLifecycleTest.php` | **FAIL before assertions** | `no such column: roles.tenant_id`. Not caused by this investigation. |
| `tests/Feature/HishnaWarehouseStockEditAndImportTest.php` | **2 passed, 2 failed** | Failures: `no such table: permissions` (schema/harness issue). Passing tests do not rely on >10-row catalog. |
| `tests/Feature/MultilingualAndVariationPackSizeTest.php` | **1 passed, 1 failed** | Failure: `no such table: purchases` (schema issue). |
| `tests/Feature/SingleVariationOptionBValidationTest.php` | **FAIL before assertions** | `no such table: sales_return` (schema issue). |

> The feature-test failures occur in test setup/assertions before reaching the behaviors under investigation; they are SQLite/minimal-schema harness gaps and also why these suites are not in the verified SQLite CI list (`.github/workflows/ci.yml:48-72`). They should not be interpreted as pass/fail signal for this defect, and existing CI-compatible suites were not all relevant to Purchase search.

**Jest (frontend, run with `babel-preset-react-app` transform as documented in repo reports):**

| Test file | Result | Relevant coverage |
|---|---|---|
| `resources/pos/src/__tests__/phaseC2Batch5BFrontend.test.js` | **PASS (14 tests)** | `ProductSearch` adds a new simple product and blocks duplicate with toast (`:266-319`); PurchaseForm duplicate validation. Uses simple products only, not variations outside first page. |
| `resources/pos/src/__tests__/multilingualAndVariationPackSize.test.js` | **PASS** | `formatProductVariationLabel`, pack size, variation tab labels. |
| `resources/pos/src/__tests__/singleProductPackSize.test.js` | **PASS** | Pack size variation display. |
| `resources/pos/src/__tests__/productEditWorkspaceUpgrade.test.js` | **PASS** | Product edit workspace variation display. |
| `resources/pos/src/__tests__/hishnaVariationWarehouseStockDisplay.test.js` | **PASS** | Per-warehouse variation stock calculation/display and warehouse breakdown. |
| `resources/pos/src/__tests__/posAllCategoriesPagination.test.js` | **PASS** | Server pagination/search URL (`page[size]=24`, `filter[search]`, append/dedupe). |
| `resources/pos/src/__tests__/phaseBBarcodeUi.test.js` | **PASS** | POS `ProductSearchbar` component/barcode UI. |

**Frontend total:** 7 Jest suites passed, **45 tests passed**, 0 failed.

### 8.3 Test matrix

| Scenario | Expected behavior | Current result / evidence | Coverage gap / status |
|---|---|---|---|
| Simple product search (Purchase) | Active simple product appears in picker and can be selected; search by name/SKU works. | Works if row is among newest 10 returned; missing if older than newest 10. Jest `ProductSearch` simple-product add/duplicate test passes. | No test with >10 products proving an old simple product is still searchable in Purchase. |
| Variable parent search (`চিয়া সিড`) | Typing parent name matches child variation labels via formatted `name`/`variation_name`; multiple variations shown. | Local Fuse can match if child rows are in `products`; parent name alone returns all returned children sharing parent name. If child rows are not in newest 10, none appear. | No live variation data locally; production/current fixture check BLOCKED. No test asserts parent name finds variation across >10 rows. |
| Variation name search (`১০০ গ্রাম` / `২৫০ গ্রাম`) | Typing variation type name displays matching variation(s), e.g. `চিয়া সিড — ১০০ গ্রাম`. | `variation_type_name` is included in mapped `name`/`variation_name`; works only for rows present in fetched `products`. Backend `filter[search]`/`search` supports it but Purchase never calls it. | No Purchase integration test for variation-name search outside first page. |
| Variation SKU search (`HAF-0079` / `HAF-0080`) | Exact SKU entry/select finds the variation child product and adds it to cart. | `ProductSearch` compares `attributes.code` only inside fetched array; absent if row is outside newest 10. Pos/backend server search can find by SKU, Purchase cannot. | No test with variation SKU outside first page; blocked locally by no local variation rows. |
| Warehouse-specific stock | Selected variation shows correct quantity for chosen warehouse; purchase form allows selection regardless of zero stock (since purchase adds stock). | `fetchAllProducts` returns all active rows without warehouse filter; `PurchaseTable` resolves warehouse stock from `in_warehouse_stock`/`stock`; Product Edit shows all children with per-warehouse quantities. Truncation can drop rows in `fetchProductsByWarehouse` forms. | Helper tests pass; feature warehouse tests blocked by SQLite schema; need regression test with >10 rows and warehouse filter. |
| Purchase selection | Clicking result/typing exact SKU adds child variation (`product_id`/`id` = child product id) to `updateProducts`, blocks duplicates, shows label/stock. | Structurally works for fetched rows; Jest covers simple product add/block; no variation-specific test. | Missing variation selection test; current bug blocks selection for unfetched rows. |
| Purchase save | Submit sends child `product_id`; backend validates tenant/product active/unit; creates purchase item; RECEIVED increases stock for selected warehouse + child product. | Static trace confirms correct path (`CreatePurchaseRequest.php:41`; `PurchaseRepository.php:111-168`; `preparePurchaseArray.js:12,25`). No code changes; no live production purchase created. | Feature test `FinalPreDeploymentQATest` blocked locally by schema; add SQLite-compatible test for variation purchase save + stock attribution. |
| POS search | POS search finds variations across full catalog via server search/pagination/barcode scan. | POS uses `fetchBrandClickable` with `filter[search]`, `page[size]=24`, `pos_sort=1` (`PosMainPage.js:356-377,578-608`), server search fields include variation type name, and `/products/by-barcode` searches full tenant products (`ProductAPIController.php:1006-1054`). Jest POS pagination/barcode tests pass. Legacy `posAllProduct` `page[size]=0` actions remain unused in active PosMainPage flow. | Backend POS/feature tests blocked by SQLite schema locally; add regression test for POS variation search with >24 products and by-barcode. |
| Pagination / min-length / debounce | Search should not depend on first-page truncation; no server debounce needed for local-only search if catalog complete; if server search adopted, debounce/abort races tested. | Root cause is pagination; no debounce logic in Purchase `ProductSearch`. | Test `GetPageSizeHelperTest` covers safety default but no test asserts full-catalog fetch semantics for `page[size]=0` (and changing that helper is not recommended). |
| Active/archived | Archived variation excluded from `/products` and rejected on purchase save; Product Edit may still show archived children in nested view. | Code confirms active filter on `/products` and repository rejection; conditional secondary discrepancy if production variations inactive. | Production state BLOCKED; add regression test for archived variation visibility vs purchase rejection. |

### 8.4 Existing test coverage gaps

1. No test creates **>10 products** and verifies Purchase's `fetchAllProducts()` returns the full catalog or can find a variation outside the newest 10.
2. No frontend test covers `ProductSearch` with variation rows, variation `variation_type_name` search, variation SKU selection, or `product_id` mapping.
3. No automated test covers `products?page[size]=0` behavior regression after `0275e56`; `GetPageSizeHelperTest` only asserts the new safe default, while `VariableProductLifecycleTest.php:201-206` still calls `page[size]=0` but seeds only 2 child products, so it passes even with the 10-row truncation.
4. No test asserts warehouse-specific stock in Purchase picker/cart for a variation outside the first 10.
5. No test verifies Purchase save of a variation product ID through API validation and stock movement (existing `FinalPreDeploymentQATest` variation checks are blocked in local SQLite harness and test sales checkout, not purchase save).
6. No frontend test verifies multi-page aggregation for `fetchAllProducts`/`fetchProductsByWarehouse` or stale response handling when warehouse changes quickly.

---

## 9. Minimal Fix Recommendation (Pending Approval)

### 9.1 Recommended minimal fix

Keep `getPageSize()` security behavior (`0`/invalid → default `10`, max `100`) and fix the **frontend catalog fetch** to page through explicit pages:

- Update `fetchAllProducts()` and `fetchProductsByWarehouse()` in `resources/pos/src/store/action/productAction.js:158-188` to request `page[size]=100&page[number]=1..last_page` and concatenate `response.data.data` rows (using `meta.last_page` or until an empty page).
- Preserve `warehouse_id` in `fetchProductsByWarehouse()`.
- Add safety guards:
  - Deduplicate by product `id` in case of boundary overlap.
  - Handle error responses without clearing existing valid product state unexpectedly.
  - Bound maximum pages/requests and ignore stale responses if warehouse changes while a multi-page fetch is in flight (or serialize/cancel via request token).
  - Keep `ProductSearch` behavior unchanged (it can then search the complete catalog).
- This single change fixes Purchase and the other `fetchProductsByWarehouse` consumers listed in §3.3. Also audit/deprecate legacy `posAllProductAction.js` `page[size]=0` actions if any call site still invokes them.

Why not just revert `getPageSize()`:

- Would restore unbounded response behavior and break `GetPageSizeHelperTest`/security intent of `0275e56`; DoS/performance risk for large catalogs. Not recommended.

### 9.2 Alternative (stronger long-term option)

Add debounced server-side search to Purchase `ProductSearch` using the existing backend search support (`GET /api/products?search=<term>&warehouse_id=...&page[size]=...` or `filter[search]`) and select the returned child row directly. This avoids loading the entire catalog into the browser and scales to large tenants, but is a larger change because Purchase currently builds `customProducts`/selection from the full `products` array and other forms rely on the same full-catalog assumption. Could be considered if catalogs grow large or if payload size is a concern after the minimal fix.

### 9.3 Do not change

- Do not change Product/API ordering, variation serialization, or purchase payload/stock logic—they are not defective.
- Do not reintroduce `page[size]=0` unbounded backend behavior.
- Do not add an `is_variation` exclusion—none exists and variations are intentionally returned as `products`.

---

## 10. Regression Plan (After Fix Approval)

### 10.1 Automated tests to add

**Backend (PHPUnit, SQLite-compatible schema or verified CI suite):**
1. Seed >10 active products including a simple product, variable parent children/variations with distinct SKUs (`HAF-0079`, `HAF-0080`), and archived variation.
2. Verify `/api/products?page[size]=100&page[number]=N` returns deterministic pages (`id desc`, no duplicates/missing across pages) and includes variations with correct `variation_product.variation_type_name`.
3. Verify `filter[search]` and direct `search` find the variation by parent name, variation name/type name, and child SKU, with correct pagination/warehouse filtering; verify tenant isolation.
4. Verify default lifecycle excludes archived variation while `include_archived`/appropriate lifecycle filter includes it when requested.
5. Verify creating a purchase with a child variation `product_id` (RECEIVED status) succeeds and increases only that variation's warehouse stock; archived variation purchase is rejected.
6. Ensure test harness uses `RefreshDatabase`/complete schema (do not replicate current minimal-schema failures).

**Frontend (Jest/RTL):**
1. Mock paginated `/products` responses (e.g., 162 or >100 products) and assert `fetchAllProducts()` and `fetchProductsByWarehouse(warehouseId)` fetch all pages, preserve `warehouse_id`, aggregate/deduplicate rows, and handle error/stale responses.
2. Render `ProductSearch` with a variation row located outside first 10 (and with parent name + `variation_type_name` + SKU); search by parent name, variation name `১০০ গ্রাম`, and SKU `HAF-0079`; assert selection adds `product_id`/`id` = child product ID, displays formatted label, blocks duplicate, and does not rely on first page.
3. Test Purchase form renders selected variation and displays selected-warehouse stock; submit payload includes `purchase_items[].product_id` = child ID.
4. If server-side search option chosen: test debounce/min-length, query encoding, race/stale response cancellation, and selection of a result not present in local `products`.
5. POS regression: search by variation name/SKU across >24 products, barcode endpoint lookup, and pagination appends without duplicates.

### 10.2 Manual QA matrix (post-fix, staging/local first)

- Purchase search: simple product; variable parent name; variation name; variation SKU; duplicate selection blocked; selected cart row shows expected warehouse stock.
- Purchase save: RECEIVED and PENDING statuses for a variation; confirm `purchase_items.product_id` equals selected variation child ID and only chosen warehouse stock changes for RECEIVED.
- Product Edit → Warehouse Inventory: all variations and per-warehouse quantities still display.
- Other affected forms: Sales, Purchase Return, Sale Return, Quotation, Transfer, Adjustment, Print Barcode can find older products/variations and complete save.
- POS: variation search/pagination/barcode scan.
- Active/archived: archived variation is excluded from Purchase search and rejected on purchase save; confirm intended Product Edit visibility.

### 10.3 Verification commands

- `php artisan test tests/Unit/GetPageSizeHelperTest.php` (must remain green)
- New/updated backend feature tests (via project's verified SQLite-compatible setup/CI)
- Jest command (as used in repo docs):
  `NODE_ENV=test npx jest --roots resources/pos/src --testEnvironment jsdom --runInBand --transform='{"^.+\\.[jt]sx?$":["babel-jest",{"presets":["babel-preset-react-app"]}],"^.+\\.css$":"<rootDir>/node_modules/react-scripts/config/jest/cssTransform.js","^(?!.*\\.(js|jsx|mjs|cjs|ts|tsx|css|json)$)":"<rootDir>/node_modules/react-scripts/config/jest/fileTransform.js"}' <test files>`

---

## 11. Production Risk Assessment

### 11.1 Current defect risk

- **Functional impact:** Users cannot select variations (or any products) outside the newest 10 active products in Purchase Create/Edit and likely other `fetchProductsByWarehouse` forms. They may be blocked from recording purchases for those variations or may choose a wrong available SKU.
- **Data integrity:** No evidence of corrupted stock or incorrect purchase saving when a valid item is selected; backend validates tenant/product/active/unit and writes stock by exact child `product_id`. The defect is a missing-choice/truncation issue, not silent mis-posting.
- **Scope:** `getPageSize()` is a shared helper. Any endpoint still called with `page[size]=0` via frontend actions (master data categories, brands, units, customers, suppliers, roles, permissions, etc.) may also be truncated to 10. This broader blast radius should be audited before/with the fix, even though the reported symptom is Purchase variations.
- **Secondary conditional risk:** If production variations are archived/inactive, they are intentionally excluded from `/products` but still visible in `main-products/{id}` nested children; this may confuse users comparing Product Edit vs Purchase. Confirm intended behavior/UI messaging.

### 11.2 Fix risk (when approved)

- **Low risk for frontend page-through fix** if implemented with explicit page size (`<=100`) and safeguards. Risks: multiple requests per form open, large catalog payload/memory, stale multi-page responses when warehouse changes, duplicate rows across page boundaries, error handling for partial page failures. Mitigate with request token/abort, dedupe, bounded loop, and tests.
- **Server-side search alternative** has better scalability but higher implementation risk (debounce/race/cancellation, selection logic changes across forms, test coverage).
- **Do not revert pagination safety defaults**; that would increase DoS/response-size risk and break existing tests.

### 11.3 Production-only verification — BLOCKED

The following could not be verified from local/repo read-only access because it requires authorized production database/API inspection; they are explicitly **BLOCKED**, not assumed:

1. Current active product count and ordering for the affected tenant; whether `HAF-0079`/`HAF-0080` (or their parent SKU) exist in `products`, their current IDs relative to the newest 10 active IDs, and whether they are within page 1 of `GET /api/products?page[size]=0`.
2. `is_active`/`archived_at` state of the cited child variations and any newer active products that may push them out of page 1.
3. Whether `variation_products` rows for the cited variations are linked correctly and whether API returns `variation_product.variation_type_name` as expected in production.
4. Actual production UI/API request path to confirm no proxy/cache/other tenant-level filter changes the response.

Recommended read-only checks for an authorized operator after approval (do not run mutations): query product counts/status/IDs for the tenant via existing read-only admin/reporting or a scoped read-only database session; compare `/api/products?page[size]=10&page[number]=1` vs `page[number]=2` and `/api/products?search=HAF-0079`; inspect `main-products/{id}` child list. Do not expose customer data or credentials in shared outputs.

---

## 12. Decision Requested

Approval is requested for one of the following before any code changes:

1. **Recommended:** implement bounded paginated full-catalog fetching in `productAction.js` (`fetchAllProducts` / `fetchProductsByWarehouse`) with regression tests.
2. Choose server-side debounced search for Purchase picker (larger change) and/or include broader `page[size]=0` master-data audit in the same fix.
3. Confirm whether archived-variation visibility difference (Product Edit shows nested archived rows vs Purchase excludes them) needs separate UX handling.

No source code was modified during this investigation.
