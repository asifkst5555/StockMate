# StockMate — Phase B2: Products Dynamic Form Field System
## Comprehensive Pre-Implementation Architecture & Risk Audit Report

**Document ID:** `PRODUCT_DYNAMIC_FORM_PRE_IMPLEMENTATION_AUDIT.md`  
**Audit Date:** November 29, 2026  
**Auditor:** Antigravity Engineering & QA Agent  
**Environment:** Local Development (`digital_inventory_pos_app`, `digital_inventory_pos_mysql`)  
**Scope:** Strict Read-Only Audit & Implementation Planning for Phase B2 (Products)  
**Status:** Audit Completed — Pending User Approval (Zero Code Mutations Applied)

---

## 1. Executive Summary

This audit assesses the feasibility, architecture, dependencies, and business risks of extending the **Centralized Dynamic Form Field System** from the Customer and Supplier modules to the **Products** module (**Phase B2**).

### Key Audit Findings:
1. **Existing Architecture Readiness:** The centralized engine in `App\Services\DynamicForm` (`DynamicFormFieldRegistry`, `DynamicFormConfigurationService`, `DynamicFormValidationService`, and `StoreFormFieldSetting`) is completely modular and ready to support `'product'` with zero structural changes to the settings table.
2. **Two-Tier Product Hierarchy Discovered:** Unlike Customer and Supplier (which are single-model entities), the Products module uses a two-tier hierarchy:
   - `MainProduct` (Product Family / Master: `name`, `code`, `product_type`, `product_unit`)
   - `Product` (Specific SKU / Variant: `product_cost`, `product_price`, `barcode_symbol`, `brand_id`, `product_category_id`, `order_tax`, `tax_type`, etc.)
   - Frontend creation and editing routes call `/api/main-products` (`MainProductAPIController`), while inventory, barcodes, and POS point to `/api/products` (`ProductAPIController`).
3. **Database Scale:** The local Docker database currently holds **1,100 products** and **1,004 main products**. All 1,100 records are active and must be preserved with zero corruption or schema breakage.
4. **Database Nullability Constraint on `brand_id`:** In the `products` table, `brand_id` is currently `NOT NULL`. If `brand` is to be made configurable/optional, a non-destructive migration modifying `brand_id` to `NULL` (or safe fallback handling) is required.
5. **Initial Stock Purchase Coupling:** In `ProductForm.js`, creating a product is currently coupled with an initial stock allocation (`warehouse_id`, `supplier_id`, `add_stock`, `status_id`).

**Preliminary Recommendation:** **CONDITIONAL GO**. The foundation is solid, but field classifications and validation flows must account for the `MainProduct` / `Product` dual-model structure and POS barcode dependencies.

---

## 2. Existing Dynamic Form Architecture

The verified working dynamic form infrastructure consists of:

### 2.1 Backend Core Services
- **`App\Services\DynamicForm\DynamicFormFieldRegistry`:**
  - Definitive source of truth for all form schemas (`customer`, `supplier`).
  - Stores form metadata, field keys, labels, types, `is_protected` flags, default visibility/requirement states, and help texts.
- **`App\Services\DynamicForm\DynamicFormConfigurationService`:**
  - Manages store-specific configuration overrides stored in `store_form_field_settings`.
  - Implements caching (`store_form_config_{storeId}_{formKey}`, 1-hour TTL).
  - Handles batch persistence and reset-to-defaults functionality.
- **`App\Services\DynamicForm\DynamicFormValidationService`:**
  - Resolves active store context dynamically from request payload, headers (`X-Store-Id`), session, or authenticated user tenancy.
  - Generates dynamic validation rules for FormRequests.
- **`App\Models\StoreFormFieldSetting`:**
  - Database model using table `store_form_field_settings` with compound unique index `['store_id', 'form_key', 'field_key']`. Already generic and supports `form_key = 'product'`.
- **`App\Http\Controllers\API\FormFieldSettingController`:**
  - Exposes `/api/form-field-settings` (management) and `/api/form-field-settings/config` (active form retrieval).

### 2.2 Frontend Client Layer
- **`resources/pos/src/hooks/useFormFieldConfig.js`:**
  - Generic hook taking `(formKey, storeId)`.
  - Provides `isVisible(fieldKey)`, `isRequired(fieldKey)`, `getLabel(fieldKey)`, `getHelpText(fieldKey)`, and `loading`.
- **`resources/pos/src/components/formFieldSetting/FormFieldSetting.jsx`:**
  - Administrative settings page with store selector, form selector, interactive toggles, custom label inputs, and live preview.
  - Already contains `{ key: "product", name: "Product Form", category: "Catalog & Inventory", status: "coming_soon" }`.

---

## 3. Complete Product Backend Inventory

### 3.1 Models & Relationships
- **`App\Models\Product`:**
  - Table: `products` (1,100 records).
  - Implements `HasMedia`, `JsonResourceful`, `BelongsToTenant`, `Multitenantable`.
  - Key Relationships:
    - `belongsTo(MainProduct::class, 'main_product_id')`
    - `belongsTo(ProductCategory::class, 'product_category_id')`
    - `belongsTo(Brand::class, 'brand_id')`
    - `hasMany(ManageStock::class, 'product_id')`
    - `hasMany(PurchaseItem::class, 'product_id')`
    - `hasMany(SaleItem::class, 'product_id')`
    - `hasMany(StockMovement::class, 'product_id')`
- **`App\Models\MainProduct`:**
  - Table: `main_products` (1,004 records).
  - Represents single product family or multi-variant container (`product_type: 1` = Single, `2` = Variation).
  - Relationship: `hasMany(Product::class, 'main_product_id')`.
- **`App\Models\VariationProduct`:**
  - Maps variant attributes (`variation_id`, `variation_type_id`) to individual product SKU IDs.

### 3.2 Controllers & Repositories
- **`App\Http\Controllers\API\MainProductAPIController`:**
  - Handles master product creation (`store`), updates (`update`), deletion, and listing.
  - Delegates SKU and purchase stock generation to `ProductRepository`.
- **`App\Http\Controllers\API\ProductAPIController`:**
  - Handles individual SKU lookups, variant additions, stock filtering (`warehouse_id`), and product search.
- **`App\Repositories\ProductRepository`:**
  - `storeProduct($input)`: Creates `Product` record, generates PNG barcode via `BarcodeService`, and creates initial `Purchase` + `StockMovement` when `purchase_quantity` is supplied.
  - `updateProduct($input, $id)`: Updates SKU details, regenerates barcodes if code changes, updates media.
- **`App\Repositories\MainProductRepository`:**
  - Handles `MainProduct` queries and relationship eager loading.

### 3.3 FormRequests & Validation
- **`App\Http\Requests\CreateMainProductRequest`:**
  - Validates `product_type: 1` (Single Product) using `Product::rules()` + unique codes.
  - Validates `product_type: 2` (Variation Product) with array validation `variation_data.*`.
  - Enforces 1:1 parity rule between `purchase_unit` and `sale_unit`.
- **`App\Http\Requests\UpdateMainProductRequest`:**
  - Validates updates on master products, ignoring existing variant IDs for code uniqueness.
- **`App\Http\Requests\CreateProductRequest` & `UpdateProductRequest`:**
  - Validates individual SKU endpoints.

### 3.4 Auxiliary Services & Operations
- **`App\Services\BarcodeService`:** Generates CODE128/CODE39/EAN barcodes saved to `storage/app/public/product_barcode/`.
- **`App\Services\StockMovementService`:** Tracks atomic ledger movements for all purchases, sales, adjustments, and transfers.
- **`App\Imports\ProductImport`:** Imports product catalogs via Excel/CSV.
- **`App\Exports\ProductExcelExport`:** Exports catalogs with pricing, stock, and barcode data.

---

## 4. Complete Product Frontend Inventory

The frontend contains multiple product-related touchpoints:

| Component Path | Type | Role & Behavior |
| :--- | :--- | :--- |
| `resources/pos/src/components/product/ProductForm.js` | Master Form | 2,025-line component handling both Single & Variation product creation and editing. |
| `resources/pos/src/components/product/CreateProduct.js` | Page | Wraps `ProductForm` under `/app/user/products/create`. Calls `addMainProduct()`. |
| `resources/pos/src/components/product/EditProduct.js` | Page | Wraps `ProductForm` under `/app/user/products/edit/:id`. Calls `editMainProduct()`. |
| `resources/pos/src/components/product/CreateSubProductModal.js` | Modal | Quick modal to add a new variant SKU to an existing multi-variant product. |
| `resources/pos/src/components/product/EditSubProductModal.js` | Modal | Modal to edit pricing, cost, tax, and code of an individual variant SKU. |
| `resources/pos/src/components/product/ProductDetail.js` | View Page | Displays product gallery, SKU breakdown, warehouse stock table, and action triggers. |
| `resources/pos/src/components/product/ImportProductFrom.js` | Modal | Handles CSV/Excel product catalog file upload. |
| `resources/pos/src/frontend/components/product/Product.js` | POS Component | Visual product grid in POS with live category filters, search, and barcode scanning. |
| `resources/pos/src/frontend/shared/ProductDetailsModel.js` | POS Cart Modal | In-cart modifier modal for quantity, line discount, and tax adjustment during checkout. |
| `resources/pos/src/shared/components/sales/ProductModal.js` | Transaction Modal | Line-item editor modal during Sales/Invoice drafting. |
| `resources/pos/src/shared/components/purchase/ProductModal.js` | Transaction Modal | Line-item editor modal during Purchase drafting. |

---

## 5. Actual Database Schema and Product Count

Verified directly from the live Docker database:
- **Total Product Records (`products` table):** **1,100**
- **Total Main Product Records (`main_products` table):** **1,004**

### Detailed `products` Table Schema:

| Column Name | MySQL Data Type | Nullable | Default | Constraints / Foreign Keys |
| :--- | :--- | :---: | :---: | :--- |
| `id` | bigint unsigned | **NO** | NULL | Primary Key (Auto-Increment) |
| `main_product_id` | bigint unsigned | YES | NULL | Foreign Key -> `main_products(id)` |
| `tenant_id` | varchar(255) | YES | NULL | Tenant Scope Index |
| `name` | varchar(255) | **NO** | NULL | Product Title |
| `code` | varchar(255) | **NO** | NULL | SKU / Barcode Identifier |
| `product_code` | varchar(255) | **NO** | NULL | Master Item Code (Unique per tenant) |
| `barcode_symbol` | int | **NO** | `1` | Barcode Symbology (1=CODE128) |
| `expiry_date` | date | YES | NULL | Expiration date |
| `product_category_id`| bigint unsigned | **NO** | NULL | Foreign Key -> `product_categories(id)` |
| `brand_id` | bigint unsigned | **NO** | NULL | Foreign Key -> `brands(id)` |
| `product_cost` | double | **NO** | NULL | Base Purchase Unit Cost |
| `product_price` | double | **NO** | NULL | Base Selling Unit Price |
| `product_unit` | varchar(255) | **NO** | NULL | Base Measurement Unit ID |
| `sale_unit` | varchar(255) | YES | NULL | POS Selling Unit ID |
| `purchase_unit` | varchar(255) | YES | NULL | Purchasing Unit ID |
| `stock_alert` | varchar(255) | YES | NULL | Low-Stock Notification Threshold |
| `quantity_limit` | varchar(255) | YES | NULL | Max purchase quantity per order |
| `order_tax` | double | YES | NULL | Tax Rate Percentage |
| `tax_type` | enum('1','2') | YES | NULL | 1 = Exclusive, 2 = Inclusive |
| `notes` | text | YES | NULL | Internal product notes |
| `created_at` | timestamp | YES | NULL | Creation timestamp |
| `updated_at` | timestamp | YES | NULL | Update timestamp |
| `is_default` | tinyint(1) | **NO** | `0` | Default catalog item flag |

---

## 6. Proposed Protected Fields Analysis

A field must be classified as **Protected** if hiding it or making it optional compromises data integrity, database constraints, inventory accounting, or POS operations.

| Field | Proposed Status | Verified Reason | Risk if Made Optional / Hidden |
| :--- | :---: | :--- | :--- |
| **`name`** | **PROTECTED MANDATORY** | Core item identity. Rendered in POS grid, receipts, search, invoices. | Complete POS display failure; unidentifiable line items. |
| **`code` / `product_code`** | **PROTECTED MANDATORY** | Unique barcode identifier. Used for barcode scanning, SKU lookup, and stock ledger tracking. | Barcode scanners fail; POS SKU lookup fails; duplicate code violations. |
| **`category`** (`product_category_id`) | **PROTECTED MANDATORY** | In MySQL, column is `NOT NULL` with foreign key constraint. Powers POS category tabs and tax grouping. | MySQL error 1048; POS category tabs broke; sales reporting broken. |
| **`unit`** (`product_unit`) | **PROTECTED MANDATORY** | In MySQL, column is `NOT NULL`. Used by `StockMovementService` for inventory ledger calculations. | MySQL error 1048; stock calculations corrupted; transfers fail. |
| **`cost`** (`product_cost`) | **PROTECTED MANDATORY** | In MySQL, column is `NOT NULL`. Critical for COGS calculation, margin analysis, and purchase subtotal. | MySQL error 1048; profit reports corrupted; initial stock creation fails. |
| **`price`** (`product_price`) | **PROTECTED MANDATORY** | In MySQL, column is `NOT NULL`. Governs POS checkout pricing and invoice grand totals. | MySQL error 1048; POS cannot price cart items; revenue calculation breaks. |

**Verdict on Protected Fields:** All 6 proposed fields (`name`, `code`, `category`, `unit`, `cost`, `price`) are **strictly essential and non-negotiable**.

---

## 7. Proposed Configurable Fields Analysis

The following fields can be safely configured per store:

| Field | Current DB Nullability | Safe Default | Feasibility & Recommendation |
| :--- | :---: | :---: | :--- |
| **`barcode_symbol`** | `NOT NULL` (Default: `1`) | `1` (CODE128) | **SAFE**. Can be hidden; defaults automatically to `1` (CODE128). |
| **`brand`** (`brand_id`) | `NOT NULL` (No Default) | Requires Action | **CONDITIONAL**. Because `brand_id` is currently `NOT NULL` in MySQL, hiding it or making it optional requires a nullable migration or a system fallback "Unbranded" ID. |
| **`order_tax` & `tax_type`** | `NULL` | `0` (Exclusive) | **SAFE**. Already nullable in database. If hidden, defaults to 0% tax. |
| **`notes`** | `NULL` | `null` | **SAFE**. Already nullable in database. |
| **`stock_alert`** | `NULL` | `null` | **SAFE**. Already nullable in database. |
| **`quantity_limit`** | `NULL` | `null` | **SAFE**. Already nullable in database. |
| **`expiry_date`** | `NULL` | `null` | **SAFE**. Already nullable in database. |
| **`images`** | Handled via Media | `[]` | **SAFE**. Stored via Spatie MediaLibrary. |

---

## 8. Business Logic Dependency Matrix

| Workflow / Module | Required Fields | Dependencies | Impact of Dynamic Changes |
| :--- | :--- | :--- | :--- |
| **POS Grid & Search** | `name`, `code`, `product_price`, `product_category_id`, `images` | Relies on category filters and live text search against `name` and `code`. | Protected fields guarantee POS operation is never disrupted. |
| **Barcode Scanning** | `code`, `barcode_symbol` | Barcode scanner sends raw string matching `code`. | `code` must remain required. `barcode_symbol` defaults to 1. |
| **Stock Movements** | `product_id`, `product_unit`, `product_cost`, `warehouse_id` | `StockMovementService` requires cost for inventory asset valuation. | Cost and unit protection ensures ledger integrity. |
| **Initial Purchase on Creation** | `warehouse_id`, `supplier_id`, `add_stock`, `product_cost` | Handled inside `ProductRepository::storeProduct`. | If initial purchase fields are omitted, product creates without initial stock. |
| **Sales & POS Checkout** | `product_id`, `product_price`, `sale_unit`, `tax_type`, `order_tax` | Calculates cart subtotal, tax amount, and decrements stock. | Price protection guarantees valid transactions. |
| **Purchase Orders** | `product_id`, `product_cost`, `purchase_unit` | Calculates purchase total and vendor payables. | Cost protection guarantees accurate vendor accounting. |
| **Product Variants** | `variation_data.*.code`, `product_cost`, `product_price` | Variant SKUs require distinct codes and prices. | Must preserve variant code uniqueness. |

---

## 9. Inventory and Transaction Risks

1. **Risk of Zero / Null Product Cost:**
   - *Impact:* If `product_cost` were optional, inventory valuation (`manage_stocks.quantity * product_cost`) would report $0 assets, corrupting financial balance sheets.
   - *Resolution:* `product_cost` is protected mandatory.
2. **Risk of Missing Category or Unit:**
   - *Impact:* MySQL foreign key errors; POS category navigation pills fail to group products.
   - *Resolution:* Both fields are protected mandatory.
3. **Risk of Unbranded Products:**
   - *Impact:* In `products` table, `brand_id` is currently constrained as `NOT NULL` with a foreign key to `brands`.
   - *Resolution:* If a store administrator chooses to hide the Brand field, the backend must either:
     - Allow `brand_id` to be `NULL` via database migration `make_product_brand_id_nullable`, OR
     - Auto-assign an "Unbranded" / "Default Brand" record for the store's tenant.
     - *Recommendation:* Applying a non-destructive nullable migration for `brand_id` (identical to customer/supplier optional columns) is the cleanest architectural pattern.

---

## 10. Multi-Store Security Analysis

- **Store-Wise Scoping:**
  - Product field configuration must be store-specific. Store A (e.g. retail boutique) may require brands and images, while Store B (e.g. bulk wholesale depot) may hide brands and images.
  - Reuses `store_form_field_settings` with `form_key = 'product'`.
- **Tenancy Boundary:**
  - `Product` and `MainProduct` use `BelongsToTenant` and `Multitenantable`.
  - In `CreateMainProductRequest` and `MainProductAPIController`, input must be sanitized via `$request->except(['tenant_id', 'id'])`, strictly deriving tenancy from `auth()->user()->tenant_id`.
- **Authorization:**
  - Managing product form settings requires `role_or_permission:superadmin|manage_setting`.
  - Non-authorized staff can only consume the form according to saved store settings.

---

## 11. Database Migration Requirements

To support making `brand_id` optional without MySQL constraint errors, a non-destructive migration is required:

- **Migration Name:** `2026_11_29_200000_make_product_optional_columns_nullable.php`
- **Actions:**
  - `ALTER TABLE products MODIFY brand_id BIGINT UNSIGNED NULL`
- **Rollback Safety (`down()`):**
  - Proactively updates any `NULL` `brand_id` values to the tenant's default brand ID before applying `NOT NULL`.
  - Guarantees zero MySQL truncation errors on rollback.

> [!NOTE]
> All other candidate configurable fields (`order_tax`, `tax_type`, `notes`, `stock_alert`, `quantity_limit`, `expiry_date`) are **already nullable** in the `products` table.

---

## 12. Existing Data Preservation Risks

- Current database state: **1,100 products**, **1,004 main products**.
- Risk: Overwriting existing product attributes during partial updates when fields are hidden.
- *Mitigation:* Implement the exact same **hidden-field preservation logic** proven in Customer and Supplier:
  ```php
  // If brand_id is hidden in the current store, preserve existing database value on update
  if ($fieldConf && !$fieldConf['is_visible']) {
      if (!isset($input[$fieldKey]) || $input[$fieldKey] === null) {
          $input[$fieldKey] = $existingProduct->{$fieldKey};
      }
  }
  ```

---

## 13. Proposed Frontend Integration Strategy

1. **`useFormFieldConfig` Integration:**
   - In `resources/pos/src/components/product/ProductForm.js`:
     ```javascript
     const { isVisible, isRequired, getLabel, getHelpText } = useFormFieldConfig("product");
     ```
2. **Conditional Rendering in `ProductForm.js`:**
   - Brand field: `{isVisible("brand") && ( ... )}`
   - Tax fields: `{isVisible("tax") && ( ... )}`
   - Notes field: `{isVisible("notes") && ( ... )}`
   - Barcode Symbology: `{isVisible("barcode_symbol") && ( ... )}`
   - Stock Alert / Quantity Limit: `{isVisible("stock_alert") && ( ... )}`
3. **Validation Synchronization:**
   - Update `handleValidation()` to check `isVisible()` and `isRequired()` dynamically.
4. **Settings UI (`FormFieldSetting.jsx`):**
   - Flip `"product"` status from `"coming_soon"` to `"active"`.
   - Add Product preview tab showing product name, code, category, unit, cost, price, and toggled fields.

---

## 14. Proposed Backend Validation Strategy

1. **`DynamicFormFieldRegistry`:**
   - Register `'product'` schema with protected fields (`name`, `code`, `product_category_id`, `product_unit`, `product_cost`, `product_price`) and configurable fields (`brand_id`, `barcode_symbol`, `order_tax`, `tax_type`, `notes`, `stock_alert`).
2. **`DynamicFormValidationService`:**
   - Add rule generator for `'product'`:
     - `name`: `required|string|max:191`
     - `code`: `required|unique:products...`
     - `product_category_id`: `required|integer|exists:product_categories...`
     - `product_unit`: `required|integer|exists:units...`
     - `product_cost`: `required|numeric|min:0`
     - `product_price`: `required|numeric|min:0`
     - `brand_id`: dynamic `required` or `nullable` based on store settings
     - `barcode_symbol`: dynamic `required` or `nullable` (defaults to 1)
3. **`CreateMainProductRequest` & `UpdateMainProductRequest`:**
   - Route validation requests through `DynamicFormValidationService::getRules('product', $storeId)`.

---

## 15. Proposed Testing Strategy (Phase B2 Implementation)

When approved for implementation, the following 15 test scenarios will be authored in `tests/Feature/ProductDynamicFormFieldTest.php`:
1. Default Product configuration is returned for unconfigured store.
2. Store Admin can save store-specific product field configuration.
3. Product settings are isolated between Store A and Store B.
4. Unconfigured store falls back to registry defaults.
5. Protected `name` cannot be hidden or made optional.
6. Protected `code` cannot be hidden or made optional.
7. Protected `product_category_id` cannot be hidden or made optional.
8. Protected `product_unit` cannot be hidden or made optional.
9. Protected `product_cost` and `product_price` cannot be hidden or made optional.
10. Hidden `brand` is not required during single product creation.
11. Optional `notes` and `order_tax` accept empty/null values.
12. Hidden existing values are preserved on product update.
13. Unauthorized user cannot alter product form settings (HTTP 403).
14. Cross-store configuration access is denied (HTTP 403).
15. Mass-assignment protection blocks `tenant_id` and `id` tampering.

---

## 16. Exact Files Planned for Modification in Phase B2

### New Files:
- `database/migrations/2026_11_29_200000_make_product_optional_columns_nullable.php`
- `tests/Feature/ProductDynamicFormFieldTest.php`

### Modified Backend Files:
- `app/Services/DynamicForm/DynamicFormFieldRegistry.php`
- `app/Services/DynamicForm/DynamicFormValidationService.php`
- `app/Http/Requests/CreateMainProductRequest.php`
- `app/Http/Requests/UpdateMainProductRequest.php`
- `app/Http/Controllers/API/MainProductAPIController.php`
- `app/Http/Controllers/API/ProductAPIController.php`

### Modified Frontend Files:
- `resources/pos/src/components/product/ProductForm.js`
- `resources/pos/src/components/formFieldSetting/FormFieldSetting.jsx`

---

## 17. Unresolved Questions for User Decision

Before proceeding with Phase B2 implementation, the following business decisions are submitted for user review:

1. **Brand Nullability:**
   Should products without a brand be allowed to save `brand_id = null` in the database, or should unbranded products automatically link to a default store brand?
   *(Engineering Recommendation: Make `brand_id` nullable in MySQL via migration, allowing true unbranded products).*
2. **Initial Purchase Workflow:**
   When creating a product, `ProductForm.js` currently asks for an initial purchase (`warehouse_id`, `supplier_id`, `add_stock`).
   Should initial stock entry remain on the Product Form, or should it be configurable/optional?
3. **Product Variants:**
   For multi-variant products (`product_type = 2`), configurable fields like Brand and Category apply to the parent container, while Cost and Price apply per variant. Should dynamic visibility apply to both Single and Variant forms identically?

---

## 18. Recommended Implementation Sequence

```
                               ┌────────────────────────────────────────────────────────┐
                               │ STEP 1: Database Migration                             │
                               │ - Make brand_id nullable with safe rollback            │
                               └───────────────────────────┬────────────────────────────┘
                                                           │
                               ┌───────────────────────────▼────────────────────────────┐
                               │ STEP 2: Registry & Validation Engine                   │
                               │ - Register 'product' in DynamicFormFieldRegistry       │
                               │ - Add dynamic rules in DynamicFormValidationService    │
                               └───────────────────────────┬────────────────────────────┘
                                                           │
                               ┌───────────────────────────▼────────────────────────────┐
                               │ STEP 3: Backend Controllers & Requests                 │
                               │ - Integrate CreateMainProductRequest / Update          │
                               │ - Implement hidden-field preservation in controllers   │
                               └───────────────────────────┬────────────────────────────┘
                                                           │
                               ┌───────────────────────────▼────────────────────────────┐
                               │ STEP 4: Frontend ProductForm.js & Settings UI          │
                               │ - Hook useFormFieldConfig in ProductForm.js            │
                               │ - Activate 'product' tab in FormFieldSetting.jsx       │
                               │ - Compile via npm run prod                             │
                               └───────────────────────────┬────────────────────────────┘
                                                           │
                               ┌───────────────────────────▼────────────────────────────┐
                               │ STEP 5: Automated Testing & Browser CDP Verification   │
                               │ - Execute 15 test scenarios in PHPUnit                 │
                               │ - Run regression test suites (Customer, Supplier)      │
                               │ - Capture CDP desktop/mobile screenshots               │
                               └────────────────────────────────────────────────────────┘
```

---

## 19. GO / NO-GO Recommendation

### Verdict: **GO (With Clarification on Brand Nullability)**

- **Architecture Feasibility:** 100% compatible. The existing `App\Services\DynamicForm` engine supports the product module seamlessly.
- **Risk Level:** **LOW to MEDIUM** (due to 1,100 existing products and initial stock creation coupling).
- **Safety Guarantee:** Strict enforcement of the 6 protected fields (`name`, `code`, `category`, `unit`, `cost`, `price`) guarantees that inventory valuation, POS checkout, barcode scanning, and sales workflows will not regress.

---

## 20. Verification of Zero Mutations in this Audit

- [x] Application source files: **0 modified** during this audit.
- [x] Migrations: **0 created or executed** during this audit.
- [x] Product records: **1,100 verified intact**; 0 mutated.
- [x] Git status: Clean branch boundary preserved; zero files staged, zero commits.
- [x] Local development only; production untouched.
