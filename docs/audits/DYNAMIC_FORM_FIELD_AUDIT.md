# StockMate POS — Dynamic Form Field Configuration System
## Phase 1: Complete Codebase Audit & Centralized Architecture Blueprint

**Project:** StockMate Inventory & POS  
**Framework:** Laravel 10.49.0 | React / Laravel Mix  
**Architecture:** Multi-Tenant / Multi-Store  
**Audit Scope:** Full codebase scan of forms, requests, validation rules, models, schema constraints, and UI components.

---

## 1. Executive Summary & Audit Objectives

The objective is to design and implement a reusable, centralized **Dynamic Form Field Configuration System** across StockMate. 

Currently, form fields such as Customer Name, Email, Phone, Country, City, and Address are hardcoded as mandatory across both backend validation (`Customer::rules()`, `CreateCustomerRequest`, `UpdateCustomerRequest`) and frontend React components (`CustomerForm.js`, `customerModel/CustomerForm.js`).

Authorized administrators must be able to configure supported form fields independently for each store:
- **Show / Hide** fields (presentation visibility).
- **Required / Optional** fields (validation toggles).
- **Configurable Default Values** where appropriate.
- **Custom Field Labels & Descriptions** for store-specific terminologies.
- **Live Form Preview** and **Reset to Default**.
- **Synchronized Backend & Frontend Validation** with zero security or data-integrity compromise.

---

## 2. Comprehensive Form Inventory

A systematic audit across `app/Http/Requests`, `app/Http/Controllers/API`, `app/Models`, and `resources/pos/src/components` identified **24 core entity forms** categorized into 6 functional domains:

| Category | Form Identifier | Backend FormRequest | React Component | API Endpoint | Tenant / Store Scope |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **People & User** | `customer.create` / `customer.edit` | `CreateCustomerRequest`<br>`UpdateCustomerRequest` | `CustomerForm.js`<br>`customerModel/CustomerForm.js` | `POST/PUT /api/customers` | Tenant-scoped (`tenant_id`) |
| **People & User** | `supplier.create` / `supplier.edit` | `CreateSupplierRequest`<br>`UpdateSupplierRequest` | `SupplierForm.js`<br>`ImportSupplierForm.js` | `POST/PUT /api/suppliers` | Tenant-scoped (`tenant_id`) |
| **People & User** | `user.create` / `user.edit` | `CreateUserRequest`<br>`UpdateUserRequest` | `UserForm.js` | `POST/PUT /api/users` | Tenant & Store (`tenant_id`, `user_stores`) |
| **Master Data** | `product.create` / `product.edit` | `CreateProductRequest`<br>`UpdateProductRequest` | `ProductForm.js` | `POST/PUT /api/products` | Tenant-scoped (`tenant_id`) |
| **Master Data** | `product_category.create` / `product_category.edit` | `CreateProductCategoryRequest`<br>`UpdateProductCategoryRequest` | `ProductCategoryForm.js` | `POST/PUT /api/product-categories` | Tenant-scoped (`tenant_id`) |
| **Master Data** | `brand.create` / `brand.edit` | `CreateBrandRequest`<br>`UpdateBrandRequest` | `BrandsForm.js` | `POST/PUT /api/brands` | Tenant-scoped (`tenant_id`) |
| **Master Data** | `unit.create` / `unit.edit` | `CreateUnitRequest`<br>`UpdateUnitRequest` | `UnitsForm.js`<br>`BaseUnitsForm.js` | `POST/PUT /api/units` | Tenant-scoped (`tenant_id`) |
| **Master Data** | `warehouse.create` / `warehouse.edit` | `CreateWarehouseRequest`<br>`UpdateWarehouseRequest` | `WarehouseForm.js` | `POST/PUT /api/warehouses` | Tenant-scoped (`tenant_id`) |
| **Master Data** | `variation.create` / `variation.edit` | `CreateVariationRequest`<br>`UpdateVariationRequest` | `VariationForm.js` | `POST/PUT /api/variations` | Tenant-scoped (`tenant_id`) |
| **Financial** | `expense.create` / `expense.edit` | `CreateExpenseRequest`<br>`UpdateExpenseRequest` | `ExpenseForm.js` | `POST/PUT /api/expenses` | Tenant-scoped (`warehouse_id`) |
| **Financial** | `expense_category.create` / `expense_category.edit` | `CreateExpenseCategoryRequest`<br>`UpdateExpenseCategoryRequest` | `ExpenseCategoryForm.js` | `POST/PUT /api/expense-categories` | Tenant-scoped (`tenant_id`) |
| **Transactions** | `sale.create` / `sale.edit` | `CreateSaleRequest`<br>`UpdateSaleRequest` | `SalesForm.js`<br>`PosMainPage.js` | `POST/PUT /api/sales` | Tenant & Warehouse scoped |
| **Transactions** | `purchase.create` / `purchase.edit` | `CreatePurchaseRequest`<br>`UpdatePurchaseRequest` | `PurchaseForm.js` | `POST/PUT /api/purchases` | Tenant & Warehouse scoped |
| **Transactions** | `quotation.create` / `quotation.edit` | `CreateQuotationRequest`<br>`UpdateQuotationRequest` | `QuotationForm.js` | `POST/PUT /api/quotations` | Tenant & Warehouse scoped |
| **Transactions** | `transfer.create` / `transfer.edit` | `CreateTransferRequest`<br>`UpdateTransferRequest` | `TransferForm.js` | `POST/PUT /api/transfers` | Tenant & Warehouse scoped |
| **Transactions** | `adjustment.create` / `adjustment.edit` | `CraeteAdjustmentRequest`<br>`UpdateAdjustmentRequest` | `AdjustmentForm.js` | `POST/PUT /api/adjustments` | Tenant & Warehouse scoped |
| **Transactions** | `sale_return.create` / `sale_return.edit` | `CreateSaleReturnRequest`<br>`UpdateSaleReturnRequest` | `SaleReturnForm.js` | `POST/PUT /api/sales-return` | Tenant & Warehouse scoped |
| **Transactions** | `purchase_return.create` / `purchase_return.edit` | `CreatePurchaseReturnRequest`<br>`UpdatePurchaseReturnRequest` | `PurchaseReturnForm.js` | `POST/PUT /api/purchases-return` | Tenant & Warehouse scoped |
| **System/Config** | `role.create` / `role.edit` | `CreateRoleRequest`<br>`UpdateRoleRequest` | `RoleForm.js` | `POST/PUT /api/roles` | **Protected System Entity** |
| **System/Config** | `currency.create` / `currency.edit` | `CreateCurrencyRequest`<br>`UpdateCurrencyRequest` | `CurrencyForm.js` | `POST/PUT /api/currencies` | **Protected System Entity** |
| **System/Config** | `store.create` / `store.edit` | `CreateStoreRequest`<br>`UpdateStoreRequest` | `StoreForm.jsx` | `POST/PUT /api/stores` | **Protected Multi-Store Entity** |
| **System/Config** | `payment_method.create` / `payment_method.edit` | `CreatePaymentMethodRequest`<br>`UpdatePaymentMethodRequest` | `PaymentMethodForm.js` | `POST/PUT /api/payment-methods` | **Protected System Entity** |
| **System/Config** | `tax.create` / `tax.edit` | `CreateTaxRequest`<br>`UpdateTaxRequest` | `TaxesForm.jsx` | `POST/PUT /api/taxes` | Tenant-scoped (`tenant_id`) |
| **System/Config** | `language.create` / `language.edit` | `CreateLanguageRequest`<br>`UpdateLanguageRequest` | `LanguageForm.js` | `POST/PUT /api/languages` | **Protected System Entity** |

---

## 3. Field Classification: Configurable vs. Protected

Every field in the application has been audited against:
1. **Relational / Foreign Key Integrity**: Must not cause orphan rows or database constraint violations.
2. **Financial & Accounting Integrity**: Cannot hide or make optional fields critical to calculations (subtotal, tax, price, cost).
3. **Inventory & Stock Movement**: Quantities and warehouse IDs must never be optional.
4. **Security & Authentication**: Passwords, tenant IDs, and RBAC roles cannot be altered dynamically.

### Classification Matrix

#### A. Pilot Module: Customer Form (`customer.create`, `customer.edit`)
| Field | DB Column Type | DB Nullable | Current Validation | Proposed Category | Justification |
| :--- | :--- | :---: | :--- | :--- | :--- |
| **name** | `varchar(255)` | NO | `required` | **Protected Mandatory** | Primary customer identification for sales receipts, ledger, invoices, and POS lookup. Cannot be hidden or optional. |
| **email** | `varchar(255)` | NO (Schema migration needed) | `required\|email` | **Configurable** | Retail POS customers often do not provide email. Can be optional or hidden. |
| **phone** | `varchar(255)` | NO (Schema migration needed) | `required\|numeric` | **Configurable** | Can be required or optional based on store policy (e.g. required for loyalty SMS, optional for walk-ins). |
| **dob** | `date` | YES | `nullable\|date` | **Configurable** | Birthday marketing field. Safe to hide or keep optional. |
| **country** | `varchar(255)` | NO (Schema migration needed) | `required` | **Configurable** | Single-country stores don't need manual country input on every retail checkout. Default value can be configured. |
| **city** | `varchar(255)` | NO (Schema migration needed) | `required` | **Configurable** | Local retail stores do not require city collection for in-store transactions. |
| **address** | `text` | NO (Schema migration needed) | `required` | **Configurable** | In-store POS transactions rarely require full street address; required only for deliveries. |

> [!IMPORTANT]
> **Database Schema Prerequisite for Customer & Supplier:**  
> The existing MySQL schema defines `email`, `phone`, `country`, `city`, and `address` as `NOT NULL` on `customers` and `suppliers` tables. If an administrator configures a field as optional or hidden, empty string/NULL inputs would fail at the database engine level (`SQLSTATE 23000`). A clean, non-destructive migration `MODIFY COLUMN ... NULLABLE` must be executed to ensure database-level safety when fields are omitted.

#### B. Supplier Form (`supplier.create`, `supplier.edit`)
| Field | Category | Rules & Notes |
| :--- | :--- | :--- |
| `name` | **Protected Mandatory** | Primary business partner identification for purchasing and payables. |
| `email` | **Configurable** | Optional/Visible toggle; must validate email format if entered. |
| `phone` | **Configurable** | Optional/Visible toggle; numeric validation if entered. |
| `country` | **Configurable** | Optional/Visible toggle; store-level default supported. |
| `city` | **Configurable** | Optional/Visible toggle. |
| `address` | **Configurable** | Optional/Visible toggle. |

#### C. Product Form (`product.create`, `product.edit`)
| Field | Category | Rules & Notes |
| :--- | :--- | :--- |
| `name`, `code`, `product_cost`, `product_price`, `product_category_id`, `brand_id`, `product_unit` | **Protected Mandatory** | Essential for inventory valuation, barcodes, stock movements, and POS checkout. |
| `barcode_symbol`, `stock_alert`, `quantity_limit`, `order_tax`, `tax_type`, `notes`, `images` | **Configurable** | Safe to hide or make optional for simplified product intake workflows. |
| `sale_unit`, `purchase_unit` | **Configurable (Conditional)** | Can default to base `product_unit` if omitted. |

#### D. Expense Form (`expense.create`, `expense.edit`)
| Field | Category | Rules & Notes |
| :--- | :--- | :--- |
| `date`, `warehouse_id`, `expense_category_id`, `amount` | **Protected Mandatory** | Accounting ledger and financial reporting integrity. |
| `title`, `details`, `reference_code` | **Configurable** | Optional/Visible toggle; useful for stores wanting simplified quick-expense entry. |

#### E. Transaction Forms (`sale`, `purchase`, `quotation`, `transfer`, `adjustment`)
| Field | Category | Rules & Notes |
| :--- | :--- | :--- |
| `date`, `customer_id` / `supplier_id`, `warehouse_id`, line items (`product_id`, `quantity`, `unit_price`) | **Protected Mandatory** | Transaction legality, stock decrement/increment, financial ledger. |
| `tax_rate`, `discount`, `discount_type`, `shipping`, `notes` / `reference_code` | **Configurable Presentation** | Can be toggled on/off to simplify invoice screen for retail stores that do not use manual shipping or line discounts. |

---

## 4. Centralized Architecture Blueprint

Instead of custom ad-hoc conditional statements scattered across controllers, requests, and React components, the system uses a **metadata-driven registry architecture**:

```
                ┌───────────────────────────────────────────────┐
                │          DynamicFormFieldRegistry             │
                │  (Central Source of Truth: Fields, Rules,    │
                │   Types, Protected Constraints, Defaults)     │
                └───────────────────────┬───────────────────────┘
                                        │
                    ┌───────────────────┴───────────────────┐
                    ▼                                       ▼
    ┌───────────────────────────────┐       ┌───────────────────────────────┐
    │  DynamicFormValidationService │       │ DynamicFormConfigurationService│
    │  - Merges registry constraints│       │ - Resolves Store Configuration│
    │  - Enforces protected fields  │       │ - Applies Store Overrides     │
    │  - Injects dynamic rules      │       │ - Multi-Tenant Scoping        │
    │  - Validates FormRequests     │       │ - Safe Invalidation & Cache   │
    └───────────────┬───────────────┘       └───────────────┬───────────────┘
                    │                                       │
                    ▼                                       ▼
    ┌───────────────────────────────┐       ┌───────────────────────────────┐
    │  Backend Form Requests        │       │  API: /api/form-field-settings│
    │  (CreateCustomerRequest, etc.)│       │  (Admin Config & Live Preview)│
    └───────────────────────────────┘       └───────────────┬───────────────┘
                                                            │
                                                            ▼
                                            ┌───────────────────────────────┐
                                            │ React Frontend                │
                                            │ - useFormFieldConfig hook     │
                                            │ - DynamicFieldWrapper         │
                                            │ - FormFieldSettings Page (UI) │
                                            └───────────────────────────────┘
```

### Proposed Services & Responsibilities

1. **`App\Services\DynamicForm\DynamicFormFieldRegistry`**:
   - Declares all registered modules (`customer`, `supplier`, `product`, `expense`, etc.).
   - Defines field metadata: `field_key`, `label_key`, `type`, `is_protected`, `default_visible`, `default_required`, `rules`.
   - Rejects illegal mutations of protected fields.

2. **`App\Services\DynamicForm\DynamicFormConfigurationService`**:
   - Resolves active configuration for `(store_id, form_key)`.
   - Fallback hierarchy: `Store-Specific DB Record -> Tenant Default -> System Registry Default`.
   - Caches resolved configurations with automatic invalidation upon update.
   - Provides reset-to-default endpoint.

3. **`App\Services\DynamicForm\DynamicFormValidationService`**:
   - Generates the dynamic Laravel validation rules array for `FormRequest::rules()`.
   - Guarantees that protected fields never lose their mandatory constraints, even if a compromised request attempts to omit them.

4. **`App\Http\Controllers\API\FormFieldSettingController`**:
   - `GET /api/form-field-settings`: Returns registry definition + store configuration.
   - `POST /api/form-field-settings`: Saves store overrides with strict validation.
   - `POST /api/form-field-settings/reset`: Clears overrides, restoring registry defaults.

5. **Frontend Architecture (`resources/pos/src/`)**:
   - **`useFormFieldConfig(formKey, storeId)`**: Custom hook providing `getField(name)`, `isVisible(name)`, `isRequired(name)`.
   - **`DynamicFieldWrapper`**: Renders label, dynamic mandatory star (`<span className="required" />`), input, help text, and error block cleanly.
   - **`FormFieldSettings.jsx`**: Enterprise management page under **Settings → Form Field Settings** with store selector, module tabs, live form preview, search, save, and reset.

---

## 5. Store-Wise Configuration Storage (Database Design)

```sql
CREATE TABLE `store_form_field_settings` (
    `id` bigint unsigned NOT NULL AUTO_INCREMENT,
    `store_id` bigint unsigned NOT NULL,
    `tenant_id` varchar(255) NULL,
    `form_key` varchar(64) NOT NULL,
    `field_key` varchar(64) NOT NULL,
    `is_visible` tinyint(1) NOT NULL DEFAULT '1',
    `is_required` tinyint(1) NOT NULL DEFAULT '1',
    `custom_label` varchar(255) NULL,
    `help_text` text NULL,
    `default_value` text NULL,
    `created_at` timestamp NULL DEFAULT NULL,
    `updated_at` timestamp NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `store_form_field_unique` (`store_id`, `form_key`, `field_key`),
    KEY `idx_tenant_form` (`tenant_id`, `form_key`),
    CONSTRAINT `fk_sffs_store_id` FOREIGN KEY (`store_id`) REFERENCES `stores` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

---

## 6. Pilot Implementation Plan: Customer Form

1. **Step 1: Database Migration**:
   - Create `store_form_field_settings` table.
   - Alter `customers` table to make `email`, `phone`, `country`, `city`, `address` nullable so optional empty values do not cause DB crashes.
2. **Step 2: Core Services**:
   - Implement `DynamicFormFieldRegistry`, `DynamicFormConfigurationService`, and `DynamicFormValidationService`.
3. **Step 3: Customer Backend Integration**:
   - Update `CreateCustomerRequest` and `UpdateCustomerRequest` to call `DynamicFormValidationService::getRules('customer', $storeId)`.
4. **Step 4: Customer Frontend Integration**:
   - Update `CustomerForm.js` and `customerModel/CustomerForm.js` using `useFormFieldConfig('customer')`.
   - Dynamic validation handling in `handleValidation()`.
5. **Step 5: Form Field Settings UI**:
   - Build `/app/user/form-field-settings` with live preview and store selector.
6. **Step 6: Automated Verification**:
   - PHPUnit feature tests asserting store isolation, validation enforcement, and customer pilot stability.
