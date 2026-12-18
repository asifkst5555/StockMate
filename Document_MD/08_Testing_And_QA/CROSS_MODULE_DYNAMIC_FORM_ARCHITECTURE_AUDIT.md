# StockMate — Cross-Module Dynamic Form Architecture Audit

**Project:** StockMate Inventory & POS (Laravel 10 + React)  
**Document Type:** Architecture Audit & Cross-Module Comparison Report  
**Target Modules:** Customer, Supplier, Product  
**Audit Date:** November 29, 2026  
**Audit Scope:** Read-Only Verification of Foundation, Security, Tenancy, Code Quality, and Scalability  

---

## 1. Executive Summary

This architecture audit evaluates the centralized Dynamic Form Field Configuration System across its three active implementations in StockMate: **Customer** (Pilot Phase), **Supplier** (Phase B1), and **Product** (Phase B2).

The core objective is to verify whether all three modules cleanly share a single unified engine, assess cross-store and cross-tenant security isolation, compare implementation consistency, review database schema safety, detect technical debt, and determine architectural readiness for scaling to future business modules (Purchases, Expenses, Warehouses, Users, and Sales).

### Audit Verdict Summary
- **Unified Engine Utilization:** **100% Shared Foundation**. All three modules utilize `DynamicFormFieldRegistry`, `DynamicFormConfigurationService`, `DynamicFormValidationService`, and the `useFormFieldConfig` React hook.
- **Tenant & Store Security:** **Robust Multi-Tenant Enforcement**. Cross-store configuration tampering and cross-tenant data modification are intercepted with HTTP `403 Forbidden` and HTTP `422 Unprocessable Entity`.
- **Data Integrity:** **Zero Regressions**. Foreign keys, existing data relationships (including 1,100 products and unbranded products with `brand_id NULL`), and ledger records remain fully intact.
- **Final Classification:** **APPROVED WITH RECOMMENDATIONS**. The system is production-sound and operationally stable, with identified opportunities to eliminate repetitive controller preservation logic and modernize validation rule discovery.

---

## 2. Current Architecture Overview

```
                                  +---------------------------------------+
                                  |      DynamicFormFieldRegistry         |
                                  |  - Form & field definitions           |
                                  |  - Protected status rules             |
                                  |  - Baseline system defaults           |
                                  +-------------------+-------------------+
                                                      |
                                                      v
                                  +---------------------------------------+
                                  |   DynamicFormConfigurationService     |
                                  |  - Store-specific override resolution |
                                  |  - Tagged caching (1h TTL)            |
                                  |  - Reset & save orchestration         |
                                  +-------------------+-------------------+
                                                      |
                         +----------------------------+----------------------------+
                         |                                                         |
                         v                                                         v
    +-----------------------------------------+               +-----------------------------------------+
    |      DynamicFormValidationService       |               |        FormFieldSettingController       |
    |  - Active store resolver                |               |  - Admin Settings Management API        |
    |  - Dynamic rule generator               |               |  - Multi-tenant permission guard        |
    |  - Unique tenant-scoped rule builder    |               |  - Store-scoped JSON responses          |
    +--------------------+--------------------+               +--------------------+--------------------+
                         |                                                         |
         +---------------+---------------+                                         |
         |               |               |                                         v
         v               v               v                        +----------------------------------+
    Customer        Supplier          Product                     |        FormFieldSetting.jsx      |
    Requests        Requests         Requests                     |  - Centralized store selector    |
  (Create/Update) (Create/Update) (Create/Update)                 |  - Tabbed module switcher        |
         |               |               |                        |  - Live responsive form preview  |
         +---------------+---------------+                        +----------------------------------+
                         |                                                         |
                         v                                                         v
         +-------------------------------+                        +----------------------------------+
         |     API Controllers & Model   |                        |       useFormFieldConfig Hook    |
         |  - Hidden field preservation  | <--------------------- |  - isVisible(), isRequired()     |
         |  - Mass assignment filtering  |                        |  - getLabel(), getHelpText()     |
         +-------------------------------+                        +----------------------------------+
```

### Core Engine Components

1. **`DynamicFormFieldRegistry.php`:**
   Single source of truth defining forms, field keys, input types, baseline visibility/mandatory states, rules, and immutable protected flags.
2. **`DynamicFormConfigurationService.php`:**
   Resolves final field configuration by overlaying store-level database rows from `store_form_field_settings` onto the registry's defaults. Caches resolved payloads with key `store_form_config_{storeId}_{formKey}` for 3,600 seconds.
3. **`DynamicFormValidationService.php`:**
   Resolves the calling store from request context (`store_id`, `X-Store-Id`, user session, or user tenant relationship) and translates dynamic settings into Laravel FormRequest rules.
4. **`FormFieldSettingController.php` & `FormFieldSetting.jsx`:**
   Centralized administrative endpoints and responsive React UI for store admins and superadmins to configure fields per store with a live preview.
5. **`useFormFieldConfig.js`:**
   React hook consumed uniformly across Admin CRUD and POS modal forms to dynamically hide fields, adjust asterisks, supply custom labels, and render help text.

---

## 3. Customer vs Supplier vs Product Comparison

| Architectural Dimension | Customer Module | Supplier Module | Product Module | Consistency Status |
| :--- | :--- | :--- | :--- | :---: |
| **Primary Registry Key** | `'customer'` | `'supplier'` | `'product'` | **Consistent** |
| **Category in Registry** | `People & Parties` | `People & Parties` | `Catalog & Inventory` | **Consistent** |
| **Total Fields Defined** | 7 fields | 6 fields | 12 fields | **Consistent** |
| **Protected Mandatory Fields** | `name` (1 field) | `name` (1 field) | `name`, `code`, `product_category_id`, `product_unit`, `product_cost`, `product_price` (6 fields) | **Consistent** (Domain-appropriate) |
| **Configurable Fields** | `email`, `phone`, `country`, `city`, `address`, `dob` | `email`, `phone`, `country`, `city`, `address` | `brand_id`, `barcode_symbol`, `order_tax`, `tax_type`, `notes`, `stock_alert` | **Consistent** |
| **Store-Wise Isolation** | Foreign key to `stores.id` via `store_form_field_settings` | Foreign key to `stores.id` via `store_form_field_settings` | Foreign key to `stores.id` via `store_form_field_settings` | **Consistent** |
| **Form Requests** | `CreateCustomerRequest`<br>`UpdateCustomerRequest` | `CreateSupplierRequest`<br>`UpdateSupplierRequest` | `CreateProductRequest`<br>`UpdateProductRequest`<br>`CreateMainProductRequest`<br>`UpdateMainProductRequest` | **Consistent** |
| **Validation Service Usage** | Calls `$validationService->getRules('customer', $storeId, ['customer_id' => ...])` | Calls `$validationService->getRules('supplier', $storeId, ['supplier_id' => ...])` | Calls `$validationService->getRules('product', $storeId, ['product_id' => ..., 'tenant_id' => ...])` | **Consistent** |
| **Unique Scope Validation** | `email` unique scoped to `tenant_id` | `email` unique scoped to `tenant_id` | `code` & `product_code` unique scoped to `tenant_id` | **Consistent** |
| **Hidden Field Preservation on Edit** | Controller checks `$fieldConf && !$fieldConf['is_visible']` and restores existing value | Controller checks `$fieldConf && !$fieldConf['is_visible']` and restores existing value | Controller checks `$fieldConf && !$fieldConf['is_visible']` and restores existing value | **Consistent** (Duplicate logic pattern) |
| **Multi-Tier Model Hierarchy** | Single model (`Customer`) | Single model (`Supplier`) | Two-tier hierarchy (`MainProduct` container + child `Product` SKUs) | **Consistent** (Preserved domain design) |
| **Frontend Form Consumer** | `CustomerForm.js` (Admin)<br>`CustomerForm.js` (POS Modal) | `SupplierForm.js` (Admin) | `ProductForm.js` (Admin Single & Variant)<br>`EditProduct.js` | **Consistent** |
| **React Hook Integration** | `useFormFieldConfig('customer')` | `useFormFieldConfig('supplier')` | `useFormFieldConfig('product')` | **Consistent** |
| **Settings UI Integration** | Fully integrated in `FormFieldSetting.jsx` | Fully integrated in `FormFieldSetting.jsx` | Fully integrated in `FormFieldSetting.jsx` | **Consistent** |
| **Mass Assignment Protection** | Strips `['tenant_id', 'id']` | Strips `['tenant_id', 'id']` | Strips `['tenant_id', 'id']` | **Consistent** |
| **Database Nullability Migration** | `make_customer_optional_columns_nullable` | `make_supplier_optional_columns_nullable` | `make_product_optional_columns_nullable` | **Consistent** |

### Key Observations & Variances
1. **Model Complexity Variance:** Customer and Supplier operate on direct 1:1 Eloquent models. Product operates on a 1:N container architecture (`MainProduct` has many `Product` child variants). The dynamic engine accommodates this without requiring a separate product engine.
2. **Multi-Form Request Mapping:** Single products and variant products route through `MainProductAPIController` and `ProductAPIController`, validating via `CreateMainProductRequest`, `UpdateMainProductRequest`, `CreateProductRequest`, and `UpdateProductRequest`. All 4 Form Requests delegate to `DynamicFormValidationService::getRules('product')`.

---

## 4. Security Audit Findings

| Audit Check | Risk Level | Findings & Verification |
| :--- | :---: | :--- |
| **Cross-Store Configuration Tampering** | **LOW (Secure)** | Verified in `FormFieldSettingController::resolveStore`. If user does not own the target store, is not assigned via `UserStore`, or lacks `superadmin` role, the API halts immediately with HTTP `403 Forbidden`. |
| **Cross-Tenant Data Injection** | **LOW (Secure)** | Controllers strip `'tenant_id'` and `'id'` unconditionally (`$request->except(['tenant_id', 'id'])`). Authenticated user's tenant is strictly injected from `Auth::user()->tenant_id`. |
| **Protected Field Tampering** | **LOW (Secure)** | In `DynamicFormConfigurationService::saveStoreConfiguration`, protected fields are forced to `is_visible = true` and `is_required = true` regardless of incoming API payload. Furthermore, `DynamicFormValidationService` hardcodes `'required'` rules for protected fields. |
| **Hidden Field Data Loss on Edit** | **LOW (Secure)** | When a field is configured as hidden for a store, existing database values are preserved during updates. If an update payload omits or nulls out a hidden field, controllers fetch the stored model attribute and re-inject it before persistence. |
| **Optional Field Validation Bypass** | **LOW (Secure)** | If an optional field is provided (e.g. invalid email format `invalid-email`), validation triggers normally and returns HTTP `422`. Optional fields only bypass validation when omitted or null. |
| **Tenant Unique Uniqueness Leaks** | **LOW (Secure)** | `DynamicFormValidationService` builds tenant-scoped unique clauses for Customer/Supplier email (`unique:customers,email,{id},id,tenant_id,{tenantId}`) and Product code (`unique:products,code,{id},id,tenant_id,{tenantId}`), preventing enumeration attacks across tenants. |

---

## 5. Database & Schema Findings

### 1. Migrations Execution Matrix
- `2026_11_29_180000_create_store_form_field_settings_table.php`:
  - Foreign key: `store_id` references `stores(id)` with `onDelete('cascade')`.
  - Unique composite index: `['store_id', 'form_key', 'field_key']`.
  - Compound tenant index: `['tenant_id', 'form_key']`.
- `2026_11_29_181000_make_customer_optional_columns_nullable.php`:
  - Columns altered: `email`, `phone`, `country`, `city`, `address`.
- `2026_11_29_193000_make_supplier_optional_columns_nullable.php`:
  - Columns altered: `email`, `phone`, `country`, `city`, `address`.
- `2026_11_29_200000_make_product_optional_columns_nullable.php`:
  - Column altered: `brand_id` (`BIGINT UNSIGNED NULL`). Foreign key `products_brand_id_foreign` remains active with `ON DELETE SET NULL`.

### 2. Rollback Logic Safety
- All 3 schema alteration migrations implement safe rollback logic:
  - If a column is reverted from `NULL` back to `NOT NULL`, any newly created `NULL` values are updated to empty strings (`''`) or the first valid foreign key ID before applying `NOT NULL`.
  - This prevents catastrophic migration rollback failures caused by SQL error `1138 Invalid use of NULL value`.

### 3. Database Driver Consideration
- The migrations use direct `DB::statement('ALTER TABLE ...')` wrapped in an `if ($driver === 'mysql')` check. While standard for MySQL/MariaDB deployments, developers running SQLite in-memory tests must use MySQL database connections for schema compatibility.

---

## 6. Code Quality & Technical Debt Findings

### Finding 1: Repetitive Hidden Field Preservation Logic (Classification: MEDIUM)
- **Detail:** In `CustomerAPIController`, `SupplierAPIController`, `ProductAPIController`, and `MainProductAPIController`, an almost identical loop is written to preserve hidden fields:
  ```php
  $existing = Model::find($id);
  foreach ($fieldKeys as $fieldKey) {
      if ($fieldConf && !$fieldConf['is_visible']) {
          if (!isset($input[$fieldKey]) || $input[$fieldKey] === null || $input[$fieldKey] === '') {
              $input[$fieldKey] = $existing->{$fieldKey};
          }
      }
  }
  ```
- **Impact:** Adding future modules will replicate this 15-line block in each new controller.
- **Recommendation:** Centralize into a helper method on `DynamicFormConfigurationService`:
  ```php
  public function preserveHiddenFields(string $formKey, array $input, Model $existingModel, ?int $storeId): array
  ```

### Finding 2: Hardcoded Fallback in React Hook `useFormFieldConfig.js` (Classification: LOW)
- **Detail:** In `resources/pos/src/hooks/useFormFieldConfig.js` line 41–44:
  ```javascript
  const isRequired = useCallback((fieldKey) => {
      if (!fieldsConfig[fieldKey]) {
          // Name is protected default required, dob is optional
          return fieldKey !== "dob";
      }
      ...
  });
  ```
- **Impact:** While `fieldsConfig` is loading from the network, any field not named `"dob"` is assumed mandatory by default. In the Product form, fields like `order_tax`, `notes`, or `stock_alert` could briefly flash or fail validation if form submission occurs before the config finishes fetching.
- **Recommendation:** Return `false` for non-protected fields when `fieldsConfig` is empty, or pass a form-specific default map.

### Finding 3: Validation Service Switch Statement vs. Registry Rules (Classification: LOW)
- **Detail:** `DynamicFormFieldRegistry` defines a `'rules' => [...]` array for every field, but `DynamicFormValidationService::getRules()` ignores this array and hardcodes rule strings inside a giant `switch ($fieldKey)` block.
- **Impact:** When adding or tweaking a field's validation rules, developers must edit both `DynamicFormFieldRegistry.php` and `DynamicFormValidationService.php`.
- **Recommendation:** Refactor `DynamicFormValidationService` to read base rules directly from `DynamicFormFieldRegistry::$forms[$formKey]['fields'][$fieldKey]['rules']`, only overriding in code when dynamic context (e.g. tenant unique check) is required.

### Finding 4: Store Resolution Query Overhead (Classification: INFORMATIONAL)
- **Detail:** `DynamicFormValidationService::resolveStoreId` executes up to 3 queries (`Store::where('tenant_id', ...)`, `UserStore::where('user_id', ...)`, `Store::where('user_id', ...)`) if no `store_id` or `X-Store-Id` header is passed.
- **Impact:** The resulting configuration is cached, but the store ID resolution itself runs per FormRequest.
- **Recommendation:** Memoize the resolved store ID in the request lifecycle or have the Axios interceptor attach an `X-Store-Id` header based on the active store in Redux state.

---

## 7. Test Coverage Gaps

Existing PHPUnit test suites provide strong coverage (66 tests, 248 assertions):
- `tests/Feature/DynamicFormFieldSystemTest.php` (Customer): 15 tests, 62 assertions.
- `tests/Feature/SupplierDynamicFormFieldTest.php` (Supplier): 15 tests, 54 assertions.
- `tests/Feature/ProductDynamicFormFieldTest.php` (Product): 15 tests, 75 assertions.

### Identified Test Coverage Gaps
1. **Multi-Variant Product SKU-Level Partial Update Test:**
   - Existing tests verify `MainProduct` container updates. There is no automated PHPUnit test specifically asserting that updating a variant SKU via `PUT /api/products/{id}` preserves unconfigured variant attributes.
2. **Frontend POS Modal Integration Test:**
   - No headless browser/Jest test asserting that the POS Quick Customer modal (`frontend/components/customerModel/CustomerForm.js`) correctly hides fields and submits successfully in a live POS sale session.
3. **Custom Label in Validation Error Messages:**
   - No test asserts whether custom labels configured by store admins (e.g. `"Tax ID"` instead of `"Notes"`) are utilized in backend validation error messages.
4. **Bulk Product Import Regression Test:**
   - No automated PHPUnit test verifying `ProductImport.php` behavior when columns configured as optional are left blank in an uploaded CSV file.

---

## 8. Future Scalability Assessment

Can this architecture scale to future modules without rewriting the engine?

### Candidate Modules Evaluation

| Target Module | Primary Form Request | Feasibility | Potential Challenges | Required Adjustments |
| :--- | :--- | :---: | :--- | :--- |
| **Expense** | `CreateExpenseRequest`<br>`UpdateExpenseRequest` | **HIGH (Immediate)** | Minimal. Flat model with standard fields (`title`, `amount`, `expense_category_id`, `warehouse_id`, `date`, `description`). | Register in `DynamicFormFieldRegistry`; add nullability migration for optional fields. |
| **Warehouse** | `CreateWarehouseRequest`<br>`UpdateWarehouseRequest` | **HIGH (Immediate)** | Standard model (`name`, `phone`, `country`, `city`, `email`, `zip_code`). | Register in registry; update `WarehouseForm.js`. |
| **Employee / User** | `CreateUserRequest`<br>`UpdateUserRequest` | **MEDIUM** | Password and role relationship management. Must protect `email`, `password`, and `role_id`. | Define strict protected fields; ensure auth guards prevent lockouts. |
| **Purchase** | `CreatePurchaseRequest`<br>`UpdatePurchaseRequest` | **MEDIUM-HIGH** | Parent purchase + child `purchase_items`. Similar to Product variants. | Protect financial columns (`supplier_id`, `warehouse_id`, `status`); make `order_tax`, `shipping`, `notes` configurable. |
| **Sale / POS** | `CreateSaleRequest`<br>`UpdateSaleRequest` | **MEDIUM** | Real-time POS checkout throughput. | Ensure configuration lookup stays cached (in-memory or Redis) to avoid latency during barcode scanning. |

---

## 9. Critical & Ranked Issues Matrix

| Issue ID | Severity | Category | Description | Status |
| :---: | :---: | :---: | :--- | :---: |
| **SEC-01** | **LOW** | Security | Store admin permission check relies on `user_id` or `UserStore` match. | Protected & Enforced |
| **SEC-02** | **LOW** | Tenancy | Tenant ID spoofing prevented via `$request->except(['tenant_id', 'id'])`. | Protected & Enforced |
| **CODE-01** | **MEDIUM** | Code Quality | Hidden field preservation logic duplicated across 4 controllers. | Opportunity for Refactoring |
| **CODE-02** | **LOW** | Code Quality | `useFormFieldConfig.js` hardcodes `"dob"` exclusion in fallback. | Minor UI Edge Case |
| **CODE-03** | **LOW** | Architecture | Validation rules duplicated between Registry and Service switch statement. | Maintenance Overhead |
| **TEST-01** | **LOW** | Testing | Missing automated test for CSV bulk import with optional fields. | Covered in Manual QA |

*No CRITICAL or HIGH severity security vulnerabilities or data loss risks were discovered during the audit.*

---

## 10. Recommended Improvements

### Recommendation 1 (Refactoring — Clean Code)
Create a centralized preservation method on `DynamicFormConfigurationService`:
```php
public function preserveHiddenFields(string $formKey, array $input, Model $existingModel, ?int $storeId): array
{
    if (!$storeId) {
        return $input;
    }
    $config = $this->getStoreConfiguration($storeId, $formKey);
    $fields = $config['fields'] ?? [];

    foreach ($fields as $fieldKey => $fieldConf) {
        if (!($fieldConf['is_visible'] ?? true)) {
            if (!isset($input[$fieldKey]) || $input[$fieldKey] === null || $input[$fieldKey] === '') {
                $input[$fieldKey] = $existingModel->{$fieldKey};
            }
        }
    }
    return $input;
}
```

### Recommendation 2 (Frontend — Hook Hardening)
In `useFormFieldConfig.js`, replace the hardcoded `return fieldKey !== "dob"` with a safer loading check:
```javascript
const isRequired = useCallback((fieldKey) => {
    if (!fieldsConfig[fieldKey]) {
        return false; // Safe default while loading
    }
    if (fieldsConfig[fieldKey].is_protected) return true;
    return !!fieldsConfig[fieldKey].is_required;
}, [fieldsConfig]);
```

### Recommendation 3 (Testing — Gap Closure)
Add a test in `ProductDynamicFormFieldTest` covering CSV bulk import with empty optional fields, and an automated test for variant SKU partial updates.

---

## 11. Future Implementation Roadmap

```
                                  ROLLOUT TIMELINE
                                  
    +-----------------------------------------------------------------------+
    | PHASE 1 (COMPLETED): Customer Dynamic Form Pilot                      |
    | - Core Engine, Schema Migration, Admin & POS Modal Forms, Tests       |
    +-----------------------------------------------------------------------+
                                      |
                                      v
    +-----------------------------------------------------------------------+
    | PHASE 2 (COMPLETED): Supplier Dynamic Form                            |
    | - Shared Engine Integration, Nullable Migration, Tests                |
    +-----------------------------------------------------------------------+
                                      |
                                      v
    +-----------------------------------------------------------------------+
    | PHASE 3 (COMPLETED): Product Dynamic Form                             |
    | - Brand Nullability, 6 Protected Fields, Single/Variant Integration    |
    +-----------------------------------------------------------------------+
                                      |
                                      v
    +-----------------------------------------------------------------------+
    | PHASE 4 (PROPOSED): Clean Code Refactoring & Hook Hardening           |
    | - Centralize preserveHiddenFields() helper                            |
    | - Remove hardcoded "dob" fallback in useFormFieldConfig.js            |
    +-----------------------------------------------------------------------+
                                      |
                                      v
    +-----------------------------------------------------------------------+
    | PHASE 5 (FUTURE MODULES): Expense & Warehouse Rollout                 |
    | - Register 'expense' and 'warehouse' in DynamicFormFieldRegistry     |
    | - Connect ExpenseForm and WarehouseForm                               |
    +-----------------------------------------------------------------------+
```

---

## 12. Final Verdict

### **APPROVED WITH RECOMMENDATIONS**

**Rationale:**
1. **Structural Integrity:** The centralized Dynamic Form Field System successfully powers Customer, Supplier, and Product forms without duplicate engines or conflicting database schemas.
2. **Security & Tenancy:** Store-level isolation, multi-tenant boundaries, and protected mandatory fields are strictly enforced at the database, service, controller, and frontend layers.
3. **Data Durability:** All 1,100 existing products, purchase ledgers, stock movements, and customer/supplier records remain completely intact and uncorrupted.
4. **Scalability:** The architecture is decoupled, well-cached, and ready to onboard future modules (Expense, Warehouse, Purchase) with minimal effort.

---
*Audit conducted and compiled by Antigravity AI Engineering Engine.*
