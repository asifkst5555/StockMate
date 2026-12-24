# StockMate — Dynamic Form System Expansion Audit

**Date:** 2026-12-24  
**Scope:** Full-application form audit across existing Dynamic Forms, Master Data Forms, and Transaction Forms in `/Users/macminim4/Projects/StockMate`  
**Status:** Audit complete — classification and Warehouse Form specification verified against codebase

---

## 1. Executive Summary

StockMate's Dynamic Form architecture (`DynamicFormFieldRegistry`, `DynamicFormConfigurationService`, `DynamicFormValidationService`, `FormFieldSettingController`, `StoreFormFieldSetting`, `useFormFieldConfig.js`, and `FormFieldSetting.jsx`) currently powers four active forms (`customer`, `supplier`, `product`, `expense`), with `warehouse` shown as a `Planned` tab.

A complete inspection of all `app/Http/Requests/`, `app/Models/`, `database/migrations/`, and `resources/pos/src/components/` directories identified **22 distinct form workflows** (5 Dynamic Form candidates/active, 11 additional Master Data forms, and 6+ Transaction forms). Only forms with genuinely optional/customizable business metadata and non-destructive schema compatibility should be exposed in Dynamic Form Settings; accounting, inventory-ledger, RBAC, and tenant-linking forms must remain strictly system-controlled.

---

## 2. Summary Classification Matrix

| Classification | Forms | Rationale |
|---|---|---|
| **1. Recommended for Dynamic Form Settings** | `Customer`, `Supplier`, `Product`, `Expense`, **`Warehouse` (Phase 2 target)** | Multi-field master/operational entities with store-specific optional contact, address, classification, or description fields and clear protected-key boundaries. |
| **2. Recommended with Restricted Configuration** | `User / Staff`, `Store Profile`, `Coupon Code` | Core identity/auth/tenant/discount-math fields (`email`, `password`, `role_id`, `stores`, `code`, `discount`, `start_date`, `end_date`) must remain locked/protected; only auxiliary metadata (e.g., `phone` display/help, `alt_phone`, `website`, `description`, `bin_vat_number`, `tin_number`) is safe to customize. |
| **3. Not Recommended (Transaction-Critical / System-Controlled)** | `Purchases`, `Sales` (incl. POS), `Purchase Returns`, `Sale Returns`, `Quotations`, `Transfers`, `Adjustments`, `POS Holds`, `Sale Payments`, `POS Register` | Every field directly drives stock ledger (`manage_stocks`, `stock_movements`), COGS/FIFO valuation, tax/discount math, payment allocation, or warehouse/party foreign keys (`NOT NULL`). Hiding or altering requirement rules risks silent inventory corruption or accounting imbalance. |
| **4. Future Roadmap / Low-Complexity Single-Field Masters** | `Product Category`, `Brand`, `Unit`, `Base Unit`, `Expense Category`, `Variation`, `Tax`, `Currency`, `Payment Method` | Primarily 1–2 mandatory fields (`name`, `short_name`, `number`, `code`) plus optional image/description. Minimal benefit today; can be evaluated later only if custom metadata fields are added. Note: **Customer Group** does not currently exist in the StockMate codebase. |

---

## 3. Detailed Audit — Existing Dynamic Forms

### 3.1 Customer Form (`customer`) — Active (Classification 1)
- **Business Purpose:** Admin CRUD (`CustomerForm.js`) and POS Quick Customer modal (`frontend/components/customerModel/CustomerForm.js`).
- **Existing Fields:** `name` (protected), `email`, `phone`, `dob`, `country`, `city`, `address`.
- **Backend Validation & DB:** `CreateCustomerRequest` / `UpdateCustomerRequest` via `DynamicFormValidationService`; `make_customer_optional_columns_nullable` migration made `email`, `phone`, `country`, `city`, `address` nullable.
- **Dependencies:** `sales`, `sales_return`, `quotations`, `holds` (`ON DELETE RESTRICT`).
- **Status:** Active & verified.

### 3.2 Supplier Form (`supplier`) — Active (Classification 1)
- **Business Purpose:** Supplier onboarding and vendor ledger management (`SupplierForm.js`, `SupplierAPIController`).
- **Existing Fields:** `name` (protected), `email`, `phone`, `country`, `city`, `address`.
- **Backend Validation & DB:** `CreateSupplierRequest` / `UpdateSupplierRequest` via `DynamicFormValidationService`; `make_supplier_optional_columns_nullable` migration applied.
- **Dependencies:** `purchases`, `purchases_return`, `purchase_payments` (`ON DELETE RESTRICT`).
- **Status:** Active & verified.

### 3.3 Product Form (`product`) — Active (Classification 1)
- **Business Purpose:** Single & Variable product catalog management (`ProductForm.js`, `CreateSubProductModal`, `EditSubProductModal`, `QuickPriceEditModal`).
- **Existing Fields:** Protected: `name`, `code`, `product_category_id`, `product_unit`. Configurable: `product_cost`, `product_price`, `showroom_price`, `wholesale_price`, `brand_id`, `barcode_symbol`, `order_tax`, `tax_type`, `notes`, `stock_alert`.
- **Backend Validation & DB:** `CreateProductRequest`, `UpdateProductRequest`, `CreateMainProductRequest`, `UpdateMainProductRequest`.
- **Dependencies:** Stock ledger, FIFO cost layers, sale/purchase items.
- **Status:** Active & verified.

### 3.4 Expense Form (`expense`) — Active (Classification 1)
- **Business Purpose:** Store-level and warehouse-specific operating expense tracking (`ExpenseForm.js`).
- **Existing Fields:** Protected: `date`, `expense_category_id`, `amount`. Configurable: `title`, `warehouse_id`, `user_id`, `details`.
- **Backend Validation & DB:** `CreateExpenseRequest` / `UpdateExpenseRequest`; `2026_12_25_000001_make_expenses_warehouse_id_nullable` applied.
- **Dependencies:** Profit & Loss (`ProfitCalculationService`), Dashboard KPIs, Expense reports/exports.
- **Status:** Active & verified.

### 3.5 Warehouse Form (`warehouse`) — Currently `Planned` -> Implement in Phase 2 (Classification 1)
- **Business Purpose:** Multi-warehouse location creation & editing per store (`WarehouseForm.js`, `CreateWarehouse.js`, `EditWarehouse.js`, `WarehouseAPIController`).
- **Actual Codebase Fields Discovered (`Warehouse.php` + `WarehouseForm.js`):**
  - `name` — Warehouse Name (`string`, `NOT NULL`, `unique:warehouses,name,{id},id,tenant_id,{tenantId}`) -> **Protected Mandatory** (`is_protected => true`).
  - `code` — Warehouse Code (`string(50)`, `nullable`, auto-uppercased, `unique` per `tenant_id` via `uniq_warehouses_tenant_code`) -> Configurable (`default_visible => true`, `default_required => false`), uniqueness always enforced when non-empty.
  - `warehouse_type` — Warehouse Type (`select`: `branch`, `retail`, `backroom`, `distribution`, `storage`, `central`, `pos`, `godown`; DB default `'branch'`) -> Configurable (`default_visible => true`, `default_required => false`).
  - `phone` — Phone Number (`string`, currently `NOT NULL` in `2022_03_02_125151_create_warehouse_table.php`, `numeric`) -> Configurable after nullable migration (`default_visible => true`, `default_required => false`).
  - `email` — Email Address (`string`, `nullable`, `email`, `unique` per `tenant_id`) -> Configurable (`default_visible => true`, `default_required => false`), email format & uniqueness enforced when non-empty.
  - `address` — Street / Warehouse Address (`string(500)`, `nullable`) -> Configurable (`default_visible => true`, `default_required => false`).
  - `city` — City (`string`, currently `NOT NULL` in DB) -> Configurable after nullable migration (`default_visible => true`, `default_required => false`).
  - `zip_code` — Zip Code (`string`, `nullable`, `numeric`) -> Configurable (`default_visible => true`, `default_required => false`).
  - `country` — Country (`string`, currently `NOT NULL` in DB) -> Configurable after nullable migration (`default_visible => true`, `default_required => false`).
  - System-controlled operational/tenant fields (NOT configurable in Dynamic Form Settings): `store_id` (Parent Store, `ON DELETE RESTRICT`), `status` (Active toggle), `pos_enabled` (POS checkout toggle).
  - *Note:* Fields mentioned as generic possibilities in discovery (`Contact Person`, `Description`) do **not** exist in the StockMate `warehouses` schema or `WarehouseForm.js` and are intentionally **not** invented.
- **Database Constraints Found:** `warehouses.phone`, `warehouses.country`, and `warehouses.city` are `NOT NULL` in `2022_03_02_125151_create_warehouse_table.php`. A non-destructive migration is required to make those three columns nullable before allowing stores to hide or make them optional.
- **Inventory/Accounting Dependencies:** `manage_stocks`, `stock_movements`, `sales`, `purchases`, `sales_return`, `purchases_return`, `adjustments`, `transfers`, `quotations`, `expenses`, `holds` (`ON DELETE RESTRICT`). Warehouse `id`, `store_id`, `status`, `pos_enabled`, and `code` uniqueness must remain strictly intact.
- **Dynamic Safety & Priority:** **Safe (Priority: Immediate — Phase 2)**.

---

## 4. Detailed Audit — Potential Master Data Forms

### 4.1 User / Staff Form (`UserForm.js`, `CreateUserRequest`, `UpdateUserRequest`)
- **Classification:** **2. Recommended with Restricted Configuration** (Future / Low-Medium Priority)
- **Business Purpose:** Provision tenant staff accounts with store access and RBAC roles.
- **Existing Fields:** `first_name`, `last_name`, `email` (unique global), `phone` (numeric, normalized E.164, unique global), `password`, `confirm_password`, `role_id` (`exists:roles,id`), `stores` (required array), `custom_permissions`, `image`.
- **DB & Security Constraints:** Auth credentials (`email`, `password`), RBAC (`role_id`, `custom_permissions`), and tenant access (`stores`) are security-critical. Only `last_name`, `phone` (if nullable migration added), or `image` could ever be relaxed; `email`, `first_name`, `password`, `role_id`, `stores` must stay locked.

### 4.2 Customer Group Form
- **Classification:** **N/A (Not Present in Codebase)**
- **Audit Finding:** Inspected `app/Models/`, `app/Http/Requests/`, `database/migrations/`, and `resources/pos/src/components/`. StockMate has no `customer_groups` table, model, or form.

### 4.3 Store Profile Form (`StoreForm.jsx`, `CreateStoreRequest`, `UpdateStoreRequest`)
- **Classification:** **2. Recommended with Restricted Configuration** (Future Roadmap)
- **Existing Fields:** `name` (required), `display_name`, `description`, `phone`, `alt_phone`, `email`, `website`, `address_line`, `holding_number`, `area`, `city`, `postal_code`, `country`, `business_registration_number`, `bin_vat_number`, `tin_number`, `receipt_footer`, `logo`.
- **Safety Analysis:** All fields except `name` are already nullable. Useful for hiding regional tax IDs (`bin_vat_number`, `tin_number`, `holding_number`) per store, though `StoreForm` is tenant-admin-only and already cleanly groups optional fields.

### 4.4 Coupon Code Form (`StoreCouponCodeRequest`, `UpdateCouponCodeRequest`, `CouponCode.php`)
- **Classification:** **2. Recommended with Restricted Configuration** (Future Roadmap)
- **Existing Fields:** `name`, `code` (unique), `products`, `start_date`, `end_date`, `how_many_time_can_use`, `discount_type`, `discount`.
- **Safety Analysis:** Every existing column is `NOT NULL` and discount-math critical; only `description` (if added later) or custom labels would be safe.

### 4.5 Simple Single/Two-Field Master Forms
- **Product Category (`ProductCategoryForm.js`, `CreateProductCategoryRequest`):** `name` (unique per tenant), optional `image`. **Classification 4 (Future Roadmap)** — single required identifier; hiding `name` is invalid, `image` is already optional.
- **Brand (`BrandForm.js`, `CreateBrandRequest`):** `name` (unique per tenant), optional `image`. **Classification 4 (Future Roadmap)**.
- **Unit (`UnitForm.js`, `CreateUnitRequest`):** `name` (unique per tenant), `short_name` (required), `base_unit` (`TenantExists('base_units')`). **Classification 4 (Future Roadmap)** — all 3 fields are inventory conversion critical.
- **Base Unit (`BaseUnitForm.js`, `CreateBaseUnitRequest`):** `name` (unique per tenant). **Classification 4 (Future Roadmap)**.
- **Expense Category (`ExpenseCategoryForm.js`, `CreateExpenseCategoryRequest`):** `name` (unique per tenant), `description` (nullable). **Classification 4 (Future Roadmap)** — `name` is mandatory; `description` is already optional (and not even rendered in the modal currently).
- **Variation (`VariationForm.js`, `CreateVariationRequest`):** `name` (unique per tenant) + variation types. **Classification 4 (Future Roadmap)**.
- **Tax (`TaxesForm.js`, `CreateTaxRequest`), Currency (`CurrencyForm.js`, `CreateCurrencyRequest`), Payment Method (`PaymentMethodForm.js`, `CreatePaymentMethodRequest`):** System/accounting configuration tables (`name`, `number`/`rate`, `code`, `symbol`). **Classification 3 / 4** — not suitable for cashier/store hiding.

---

## 5. Detailed Audit — Transaction Forms

All transactional forms share strict stock-ledger, financial-posting, and foreign-key invariants (`NOT NULL` FKs + `ON DELETE RESTRICT` + lifecycle state machine):

| Form | Request / Model | Critical Fields & Dependencies | Classification |
|---|---|---|---|
| **Purchases** | `CreatePurchaseRequest`, `UpdatePurchaseRequest`, `Purchase` | `date`, `supplier_id`, `warehouse_id`, `status`, `purchase_items.*` (`product_id`, `quantity`, `product_cost`), tax/discount/shipping/paid_amount. Drives `manage_stocks`, `stock_movements`, FIFO `inventory_cost_layers`, and Supplier Ledger. | **3. Not Recommended** |
| **Sales & POS Checkout** | `CreateSaleRequest`, `UpdateSaleRequest`, `Sale` | `date`, `customer_id`, `warehouse_id` (`TenantPosEnabledWarehouse`), `status`, `payment_status`, `sale_items.*`, tax/discount/shipping/payments. Drives stock deduction, COGS, Profit & Loss, and POS Register. | **3. Not Recommended** |
| **Purchase Returns** | `CreatePurchaseReturnRequest`, `UpdatePurchaseReturnRequest`, `PurchaseReturn` | `date`, `supplier_id`, `warehouse_id`, `status`, `payment_status`, `purchase_return_items.*`. Reverses stock & supplier payable. | **3. Not Recommended** |
| **Sale Returns** | `CreateSaleReturnRequest`, `UpdateSaleReturnRequest`, `SaleReturn` | `date`, `customer_id`, `warehouse_id`, `status`, `sale_return_items.*`. Reverses stock & COGS (`ProfitCalculationService`). | **3. Not Recommended** |
| **Quotations** | `CreateQuotationRequest`, `UpdateQuotationRequest`, `Quotation` | `date`, `customer_id`, `warehouse_id`, `status`, `quotation_items.*`. Converts directly into `Sale`. | **3. Not Recommended** |
| **Stock Transfers** | `CreateTransferRequest`, `UpdateTransferRequest`, `Transfer` | `date`, `from_warehouse_id`, `to_warehouse_id` (`different:from_warehouse_id`), `status`, `transfer_items.*`. Moves physical inventory across warehouses. | **3. Not Recommended** |
| **Stock Adjustments** | `CraeteAdjustmentRequest`, `UpdateAdjustmentRequest`, `Adjustment` | `date`, `warehouse_id`, `adjustment_items.*` (`product_id`, `quantity`, `method_type`). Directly increments/decrements `manage_stocks` + `stock_movements`. | **3. Not Recommended** |
| **POS Holds & Sale Payments & POS Register** | `CreateHoldRequest`, `CreateSalePaymentRequest`, `CreatePOSRegisterRequest` | `reference_code`, `warehouse_id` (`TenantPosEnabledWarehouse`), `amount`, `payment_type`, `cash_in_hand`. Strictly cash/session/register critical. | **3. Not Recommended** |

*Note on Transaction Notes/Details:* Optional `notes`/`note` text fields on transactions are already nullable and optional by default; exposing entire transaction forms to Dynamic Form Settings introduces unnecessary risk of disabling required warehouse/party/line-item validations.

---

## 6. Recommended Roadmap

1. **Immediate (Phase 2 — This Task):** Implement **Warehouse Form (`warehouse`)** in Dynamic Form Field Settings with safe nullable schema migration for `phone`, `country`, `city`, protected `name`, tenant-unique `code`/`email`, `preserveHiddenFields` on update, and full `WarehouseForm.js` + `FormFieldSetting.jsx` live preview integration.
2. **Next Candidates (Low Risk, Restricted Mode):**
   - `Store Profile` (customizable optional tax/address lines while keeping `name` protected).
   - `User / Staff` (restricted mode: allow customizing labels/help text and optionally `last_name` or `phone` only if `users` schema is made nullable, while locking `first_name`, `email`, `password`, `role_id`, `stores`).
3. **Keep Restricted (Never Dynamic):** All inventory/financial Transaction forms (`Purchase`, `Sale`, `Returns`, `Transfer`, `Adjustment`, `Quotation`, `Hold`, `Payments`, `POSRegister`).
