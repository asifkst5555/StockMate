# StockMate — Phase B1: Suppliers Dynamic Form Field System
## Pre-Implementation Architecture & Codebase Audit Report

**Document ID:** `SUPPLIER_DYNAMIC_FORM_PRE_IMPLEMENTATION_AUDIT.md`  
**Date:** November 29, 2026  
**Auditor:** Antigravity Engineering & QA Agent  
**Environment:** Local Development (`digital_inventory_pos_app`, `digital_inventory_pos_mysql`)  
**Scope:** Phase B1 Pre-Implementation Codebase Inspection

---

## 1. Executive Summary

This audit assesses the readiness of StockMate to extend the **Centralized Dynamic Form Field System** from the completed **Customer** pilot to the **Suppliers** module.

### Core Architecture Identification:
- The centralized dynamic form engine consists of:
  - `App\Services\DynamicForm\DynamicFormFieldRegistry` — Definitive registry of configurable form keys, schemas, and protected fields.
  - `App\Services\DynamicForm\DynamicFormConfigurationService` — Store-specific configuration resolution, caching, persistence, and reset logic.
  - `App\Services\DynamicForm\DynamicFormValidationService` — Request-time store resolution and dynamic validation rule generation for FormRequests.
  - `App\Models\StoreFormFieldSetting` — Storage model using composite unique key `['store_id', 'form_key', 'field_key']`.
  - `resources/pos/src/hooks/useFormFieldConfig.js` — Reusable React hook for dynamic visibility, requirement indicators, and custom labels.
  - `resources/pos/src/components/formFieldSetting/FormFieldSetting.jsx` — Administrative settings management and live preview UI.

**Conclusion:** The existing architecture is fully generic and ready to accommodate `'supplier'` with zero duplicate engines.

---

## 2. Supplier Codebase Inspection

### 2.1 Database Schema & Nullability Analysis
Table: `suppliers`
- Database Driver: MySQL 8.0
- Total Existing Records: **133 suppliers** (Intact, must remain untouched)
- Column Schema:

| Field | Type | Current Nullable | Required Action for Dynamic System |
| :--- | :--- | :---: | :--- |
| `id` | bigint unsigned | NO (PRI) | System key (Protected) |
| `tenant_id` | varchar(255) | YES (MUL) | Multi-tenancy key (Protected) |
| `name` | varchar(255) | NO | **Protected Mandatory** (Cannot be hidden or optional) |
| `email` | varchar(255) | NO | **Must alter to NULL** (Configurable: visible/required) |
| `phone` | varchar(255) | NO | **Must alter to NULL** (Configurable: visible/required) |
| `country` | varchar(255) | NO | **Must alter to NULL** (Configurable: visible/required) |
| `city` | varchar(255) | NO | **Must alter to NULL** (Configurable: visible/required) |
| `address` | text | NO | **Must alter to NULL** (Configurable: visible/required) |
| `is_default`| tinyint(1) | NO (Def 0) | System flag (Preserved) |
| `created_at`| timestamp | YES | System timestamp |
| `updated_at`| timestamp | YES | System timestamp |

> [!IMPORTANT]
> Because `email`, `phone`, `country`, `city`, and `address` currently have `Null: NO` in MySQL, creating or updating a supplier with an empty optional/hidden field would trigger MySQL error `1048: Column cannot be null`.  
> A dedicated non-destructive migration `database/migrations/2026_11_29_193000_make_supplier_optional_columns_nullable.php` will be created with defensive rollback sanitization.

### 2.2 Backend FormRequests & Model Rules
- **Model:** `App\Models\Supplier`
  - Fillable: `['tenant_id', 'name', 'email', 'phone', 'country', 'city', 'address']`.
  - Static rules currently hardcode:
    ```php
    'name' => 'required',
    'email' => 'required|email|unique:suppliers,email,NULL,id,tenant_id,' . Auth::user()->tenant_id,
    'phone' => 'required|numeric',
    'country' => 'required',
    'city' => 'required',
    'address' => 'required',
    ```
- **FormRequests:**
  - `App\Http\Requests\CreateSupplierRequest`: Calls `Supplier::rules()`.
  - `App\Http\Requests\UpdateSupplierRequest`: Calls `Supplier::rules()` with route id exclusion for email.
- **Controller:** `App\Http\Controllers\API\SupplierAPIController`
  - `store()`: Uses `$request->all()`. Needs input sanitization to block mass-assignment of `tenant_id` and `id`, binding `auth()->user()->tenant_id`.
  - `update()`: Uses `$request->all()`. Needs input sanitization and hidden-field preservation logic.

### 2.3 Frontend Entry Points
- **Single Master Form Component:** `resources/pos/src/components/supplier/SupplierForm.js`
- **Consumer Pages:**
  1. `resources/pos/src/components/supplier/CreateSupplier.js` (Route: `/admin/pos/suppliers/create`)
  2. `resources/pos/src/components/supplier/EditSupplier.js` (Route: `/admin/pos/suppliers/edit/:id`)
- **Other Components Audited:**
  - `ImportSupplierForm.js`: Handles CSV upload only; does not collect individual form inputs.
  - POS / Purchases: No separate modal found (unlike Customer which has a live POS checkout modal).

---

## 3. Planned Modifications

| Layer | File Path | Scope of Change |
| :--- | :--- | :--- |
| **Migration** | `database/migrations/2026_11_29_193000_make_supplier_optional_columns_nullable.php` | Alter `email`, `phone`, `country`, `city`, `address` to `NULL`. Reversible with NULL sanitization. |
| **Registry** | `app/Services/DynamicForm/DynamicFormFieldRegistry.php` | Register `'supplier'` form definition with `name` (protected) and configurable fields (`email`, `phone`, `country`, `city`, `address`). |
| **Validation** | `app/Services/DynamicForm/DynamicFormValidationService.php` | Add dynamic rule generation for `supplier` supporting tenant-scoped unique email checks. |
| **FormRequest** | `app/Http/Requests/CreateSupplierRequest.php` | Inject `DynamicFormValidationService::getRules('supplier', $storeId)`. |
| **FormRequest** | `app/Http/Requests/UpdateSupplierRequest.php` | Inject `DynamicFormValidationService::getRules('supplier', $storeId, ['supplier_id' => $id])`. |
| **Controller** | `app/Http/Controllers/API/SupplierAPIController.php` | Sanitize mass-assignment inputs; preserve hidden field values on edit. |
| **Frontend Form**| `resources/pos/src/components/supplier/SupplierForm.js` | Integrate `useFormFieldConfig('supplier')` for dynamic visibility, requirements, and labels. |
| **Settings UI** | `resources/pos/src/components/formFieldSetting/FormFieldSetting.jsx` | Activate `supplier` from "coming_soon" to "active"; add Supplier preview mode. |
| **Testing** | `tests/Feature/SupplierDynamicFormFieldTest.php` | Full automated test suite covering all 15 scenarios. |

---

## 4. Architectural Compatibility & Risk Assessment

1. **Risk:** Breaking Supplier CSV Import (`SupplierImport`).  
   *Mitigation:* `SupplierImport` reads values directly and creates models through Laravel Excel. Widening columns to nullable in the database makes imports *more* resilient, not less.
2. **Risk:** Unconfigured Stores.  
   *Mitigation:* `DynamicFormFieldRegistry::getDefaultSettings('supplier')` provides safe baseline defaults identical to legacy requirements.
3. **Risk:** Cross-Tenant Data Leakage or Tampering.  
   *Mitigation:* `tenant_id` is stripped from request inputs in `SupplierAPIController::store()` and enforced from `auth()->user()->tenant_id`.

**Verdict:** Zero architectural blockers identified. Proceeding to implementation.
