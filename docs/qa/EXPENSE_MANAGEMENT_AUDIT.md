# StockMate — Expense Management & Dynamic Expense Form Audit Report

**Date:** 2026-12-24  
**Scope:** Local development audit of Expense Management (backend, database, reporting, frontend) and Dynamic Form Field Settings architecture  
**Status:** Audit complete — no production resources accessed or modified

---

## 1. Executive Summary

The existing StockMate Expense Management module strictly treats every expense as a warehouse-bound record with a mandatory title. This constraint is enforced across all three tiers (database schema, backend validation/queries/exports, and frontend UI). Meanwhile, the Dynamic Form Field Settings subsystem already provides a reusable, store-isolated configuration and validation engine (`DynamicFormFieldRegistry`, `DynamicFormConfigurationService`, `DynamicFormValidationService`, `FormFieldSettingController`, `StoreFormFieldSetting`, and frontend `useFormFieldConfig` + `FormFieldSetting.jsx`), currently wired for `customer`, `supplier`, and `product`, with `warehouse` marked as Planned.

Extending Dynamic Form Field Settings to `expense` and relaxing `warehouse_id` and `title` to optional requires coordinated updates across schema, validation, serialization, listing/report queries, and React components, without duplicating configuration logic or altering historical expense rows.

---

## 2. Investigation of Mandatory Questions

### Q1. Is Warehouse currently required by frontend, backend, database, or all three?

**Answer: All three (database, backend, and frontend).**

1. **Database (`database/migrations/2022_03_09_105321_create_expenses_table.php`):**
   - `warehouse_id` is defined as `$table->unsignedBigInteger('warehouse_id');` (NOT NULL) with a foreign key referencing `warehouses(id)`.
   - `database/migrations/2026_12_24_000004_harden_foreign_keys_to_prevent_destructive_cascades.php` hardened that foreign key from `ON DELETE CASCADE` to `ON DELETE RESTRICT` while preserving `ON UPDATE` and checking non-null orphans (`WHERE t.warehouse_id IS NOT NULL AND r.id IS NULL`).
   - `database/migrations/2022_05_13_111052_add_title_field_in_expenses.php` added `title` as nullable (`$table->string('title')->nullable()`), and `database/migrations/2025_07_18_050720_add_new_column_add_user_id_to_expenses_table.php` added `user_id` as nullable (`ON DELETE SET NULL`).
   - `database/migrations/2026_11_23_000001_add_tenant_isolation_and_stock_movements.php` added `tenant_id` (nullable string, indexed, FK to `tenants.id`). Note that `expenses` does **not** have a `store_id` column; store isolation operates through `tenant_id` (`BelongsToTenant`, `Multitenantable`) and `Store.tenant_id`.

2. **Backend (`app/Models/Expense.php`, `CreateExpenseRequest.php`, `UpdateExpenseRequest.php`, `ExpenseAPIController.php`):**
   - `Expense::$rules` defines:
     - `'date' => 'required|date'`
     - `'warehouse_id' => 'required|exists:warehouses,id'`
     - `'expense_category_id' => 'required|exists:expense_categories,id'`
     - `'amount' => 'required|numeric'`
     - `'title' => 'required'`
   - `CreateExpenseRequest` and `UpdateExpenseRequest` pass `Expense::$rules` through `TenantExists::scopeRules($rules, ['warehouse_id' => 'warehouses', 'expense_category_id' => 'expense_categories'])`, forcing `warehouse_id` to be `required|integer|TenantExists('warehouses')`.
   - `Expense::prepareAttributes()` accesses `$this->warehouse->name` directly without null-safe navigation (`?->`), which throws an error whenever `warehouse_id` is `null`.
   - `ExpenseAPIController::index()` queries `Expense::with('warehouse', 'expenseCategory', 'user')->has('warehouse')` — the `.has('warehouse')` clause drops any row where `warehouse_id IS NULL`.
   - `ExpenseAPIController::store()` and `update()` pass `$request->all()` directly into repository `storeExpense` / `update`, lacking `tenant_id`/`id` exclusion and hidden-field preservation (`preserveHiddenFields`).

3. **Frontend (`ExpenseForm.js`, `EditExpense.js`):**
   - `ExpenseForm.js`:
     - `handleValidation()` rejects empty `warehouse_id` and empty `title` via a single-branch `if / else if` chain (and skips validating `date`).
     - `ModelFooter` sets `addDisabled={!expenseValue.warehouse_id || !expenseValue.expense_category_id || !expenseValue.amount}`.
     - `prepareData()` reads `prepareData.warehouse_id.value` without null checks, which throws a `TypeError` when `warehouse_id` is empty/null.
     - Edit `disabled` check reads `singleExpense[0].warehouse_id.value === expenseValue.warehouse_id.value` without optional chaining (`?.value`).
     - `ReactSelect` for `warehouse_id` omits `isRequired` (which in `resources/pos/src/shared/select/reactSelect.js` causes the red `*` required indicator to render because `reactSelect.js` renders `<span className='required' />` whenever `isRequired` is falsy) and omits `isClearable`, preventing users from clearing a selected warehouse.
     - `Expense Title` renders `<span className='required' />` unconditionally.
   - `EditExpense.js`:
     - Maps `warehouse_id: { value: expense.attributes.warehouse_id, label: expense.attributes.warehouse_name }` unconditionally even when `warehouse_id` is null, and calls paginated `fetchWarehouses()` / `fetchExpenseCategories()` instead of `fetchAllWarehouses()` / `fetchAllExpenseCategories()`.

---

### Q2. What happens to reports and filters when an expense has no warehouse?

1. **Profit & Loss & Dashboard KPIs (`app/Services/ProfitCalculationService.php`):**
   - `computeProfitLossSummary()` (line 153) queries `Expense::whereHas('warehouse')->whereBetween('date', [$startDate, $endDate])`.
   - `computeProfitabilityChartSeries()` (line 315) queries `Expense::query()->whereHas('warehouse')->whereBetween('date', [$startDate, $endDate])`.
   - **Impact:** Store-level expenses (`warehouse_id IS NULL`) are silently excluded from Dashboard `today_expense_count`, `all_expense_count`, Profit & Loss `expenses` / `net_profit`, and Profitability Chart `expenses` / `net_profit` series when `warehouseId` is `null` (All / Store-wide).
   - When a specific `$warehouseId` is selected, `->where('warehouse_id', $warehouseId)` correctly scopes to that warehouse only.

2. **Expense Listing & Warehouse Report Expenses Tab (`ExpenseAPIController.php`, `Expenses.js`, `ExpensesTab.js`):**
   - `ExpenseAPIController::index()` uses `->has('warehouse')`, excluding store-level expenses from both `/user/expenses` and the Warehouse Report `ExpensesTab` when `warehouse_id` is `'all'` or omitted.
   - `Expenses.js` and `ExpensesTab.js` display `row.warehouse_name` directly, which would render blank when `warehouse_id` is `null` unless a clear store-level indicator is rendered.
   - `ExpenseAPIController::index()` `warehouse_id` filter checks `if ($request->get('warehouse_id'))`, which does not guard against `'all'` / `'null'` strings nor support filtering explicitly for store-level expenses (`'store_level'`).

3. **Expense Excel Export (`app/Exports/ExpenseWarehouseReportExport.php`, `resources/views/excel/expense-report-excel.blade.php`):**
   - `ExpenseWarehouseReportExport::view()` uses `Expense::lifecycleActive()->with('warehouse', 'expenseCategory', 'user')->has('warehouse')`, silently excluding store-level expenses when exporting all expenses (`warehouse_id` unset or `'null'`/`'all'`).
   - `expense-report-excel.blade.php` already handles null warehouse safely (`{{$expense->warehouse ? $expense->warehouse->name : ''}}`), though displaying `'Store-level'` when `$expense->warehouse` is null improves clarity.

4. **Custom Reports & Universal Documents (`UniversalReportService.php`, `DocumentDataService.php`):**
   - `UniversalReportService` (`expenses` module) does **not** filter by `has('warehouse')` and safely uses `$e->warehouse?->name ?? ''`.
   - `DocumentDataService::fromExpense()` safely checks `$expense->warehouse ? [...] : null` and `$expense->title ?: ($expense->expenseCategory?->name ?? 'Expense Entry')`.

---

### Q3. Can the current dynamic form configuration architecture support Expense without duplicating unnecessary code?

**Answer: Yes.**

- `DynamicFormFieldRegistry` stores form definitions in a single static `$forms` map. Adding `'expense'` to `$forms` immediately enables `/api/form-field-settings/forms`, `/api/form-field-settings`, `/api/form-field-settings/reset`, and `/api/form-field-settings/config`.
- `DynamicFormConfigurationService` (`getStoreConfiguration`, `saveStoreConfiguration`, `preserveHiddenFields`, `resetToDefault`, caching) is completely form-agnostic and driven by `DynamicFormFieldRegistry`.
- `DynamicFormValidationService::getRules()` builds Laravel validation rules dynamically from the resolved store configuration. Expense field keys (`date`, `title`, `warehouse_id`, `expense_category_id`, `user_id`, `amount`, `details`) have **zero key name collisions** with existing `customer`, `supplier`, or `product` fields (`name`, `email`, `phone`, `dob`, `country`, `city`, `address`, `code`, `product_category_id`, `product_unit`, `product_cost`, `product_price`, `showroom_price`, `wholesale_price`, `brand_id`, `barcode_symbol`, `order_tax`, `tax_type`, `stock_alert`, `quantity_limit`, `expiry_date`, `notes`).
- `routes/api.php` line 596 (`GET form-field-settings/config`) currently lists `create_products|edit_products|...|create_quotations|edit_quotations|manage_quotations` in its `role_or_permission` middleware, omitting `create_expenses|edit_expenses|manage_expenses`. Adding `create_expenses|edit_expenses|manage_expenses` (while intentionally **excluding** `view_expenses`-only so existing `P0RbacSecurityTest` narrow-staff assertions remain intact) enables cashiers/staff with expense creation/edit rights to load store expense form configuration.
- Frontend `useFormFieldConfig.js` works directly for `'expense'` once `DEFAULT_REQUIRED_MAP` includes `expense: ["date", "expense_category_id", "amount"]` and protected-field checks are scoped by module/config (`is_protected`) rather than hardcoded globally for product/customer fields only.
- Frontend `FormFieldSetting.jsx` renders tabs from `AVAILABLE_FORMS` and dynamically builds the table and live preview from `fields`. Adding `expense` before `warehouse` (which stays `coming_soon` / `Planned`) and tailoring the Live Preview mode labels (`Admin` / `Expense Form`) avoids duplicating any configuration UI.

---

### Q4. How are field visibility, mandatory status, custom labels and help text stored per store?

- Persisted in `store_form_field_settings` (`database/migrations/2026_11_29_180000_create_store_form_field_settings_table.php`) with columns:
  `store_id` (FK -> `stores.id`, `ON DELETE CASCADE`), `tenant_id`, `form_key`, `field_key`, `is_visible`, `is_required`, `custom_label`, `help_text`, `default_value`, and unique key `store_form_field_unique (store_id, form_key, field_key)`.
- Merged over `DynamicFormFieldRegistry::getDefaultSettings($formKey)` by `DynamicFormConfigurationService::resolveConfiguration()` and cached under `store_form_config_{$storeId}_{$formKey}` (TTL 3600s).
- `is_protected => true` fields cannot be hidden or made optional on save, read, validation, or frontend rendering.
- `FormFieldSettingController::resolveStore()` verifies store ownership (`store.user_id`), assignment (`user_stores`), or `superadmin` role, enforcing per-store authorization and isolation.

---

### Q5. Are there existing expenses or historical records that could be affected?

- **Schema migration safety:** Making `expenses.warehouse_id` nullable is strictly widening (`NOT NULL` -> `NULL`). Existing rows with valid `warehouse_id` remain completely untouched.
- **Null-safe & hidden-field update safety:**
  - `Expense` columns `date`, `expense_category_id`, and `amount` are `NOT NULL` in the schema and must remain protected (`is_protected => true`) so hiding/making optional cannot trigger SQL integrity errors or bypass accounting validation.
  - `title`, `warehouse_id`, `user_id`, and `details` are nullable in the schema (after the `warehouse_id` migration) and configurable in Dynamic Form Settings.
  - Calling `DynamicFormConfigurationService::preserveHiddenFields('expense', $input, $existingExpense, $storeId)` in `ExpenseAPIController::update()` guarantees that editing an expense when any of `title`, `warehouse_id`, `user_id`, or `details` is hidden preserves its historical DB value instead of overwriting it with `null`.
- **Deletion / dependency checks:** `WarehouseRepository::warehouseCanDelete()` and `DependencyInspectorService` check `where('warehouse_id', $warehouseId)` and `where('expense_category_id', $categoryId)`, which remain unaffected by `warehouse_id = NULL` rows.
- **Expense Categories (`ExpenseCategoryAPIController`, `ExpenseCategory.php`, `ExpenseCategoryForm.js`):** Tenant-scoped (`Multitenantable`, `Archivable`), unique `name` per `tenant_id`; requires `name` and preserves existing relationships cleanly.

---

## 3. Audit File Inventory Summary

### Backend Files Audited
- `app/Models/Expense.php`
- `app/Models/ExpenseCategory.php`
- `app/Models/StoreFormFieldSetting.php`
- `app/Http/Controllers/API/ExpenseAPIController.php`
- `app/Http/Controllers/API/ExpenseCategoryAPIController.php`
- `app/Http/Controllers/API/FormFieldSettingController.php`
- `app/Http/Controllers/API/ReportAPIController.php`
- `app/Http/Controllers/API/DashboardAPIController.php`
- `app/Http/Controllers/API/WarehouseAPIController.php`
- `app/Http/Requests/CreateExpenseRequest.php`
- `app/Http/Requests/UpdateExpenseRequest.php`
- `app/Repositories/ExpenseRepository.php`
- `app/Repositories/WarehouseRepository.php`
- `app/Exports/ExpenseWarehouseReportExport.php`
- `app/Services/ProfitCalculationService.php`
- `app/Services/Reporting/UniversalReportService.php`
- `app/Services/Reporting/ReportModuleRegistry.php`
- `app/Services/Documents/DocumentDataService.php`
- `app/Services/DynamicForm/DynamicFormFieldRegistry.php`
- `app/Services/DynamicForm/DynamicFormConfigurationService.php`
- `app/Services/DynamicForm/DynamicFormValidationService.php`
- `app/Services/Lifecycle/Handlers/FinanceLifecycleHandler.php`
- `app/Services/Importing/Handlers/HistoricalFinanceImportHandler.php`
- `resources/views/excel/expense-report-excel.blade.php`
- `routes/api.php`
- `database/migrations/2022_03_09_105321_create_expenses_table.php`
- `database/migrations/2022_05_13_111052_add_title_field_in_expenses.php`
- `database/migrations/2025_07_18_050720_add_new_column_add_user_id_to_expenses_table.php`
- `database/migrations/2026_11_23_000001_add_tenant_isolation_and_stock_movements.php`
- `database/migrations/2026_11_29_180000_create_store_form_field_settings_table.php`
- `database/migrations/2026_12_24_000004_harden_foreign_keys_to_prevent_destructive_cascades.php`

### Frontend Files Audited
- `resources/pos/src/components/expense/ExpenseForm.js`
- `resources/pos/src/components/expense/CreateExpense.js`
- `resources/pos/src/components/expense/EditExpense.js`
- `resources/pos/src/components/expense/Expenses.js`
- `resources/pos/src/components/expense-category/ExpenseCategoryForm.js`
- `resources/pos/src/components/report/warehouseReport/ExpensesTab.js`
- `resources/pos/src/components/report/warehouseReport/WarehouseReport.js`
- `resources/pos/src/components/formFieldSetting/FormFieldSetting.jsx`
- `resources/pos/src/components/formFieldSetting/FormFieldSetting.css`
- `resources/pos/src/hooks/useFormFieldConfig.js`
- `resources/pos/src/shared/select/reactSelect.js`
- `resources/pos/src/shared/components/modelFooter.js`
- `resources/pos/src/shared/requestParam.js`
- `resources/pos/src/store/action/expenseAction.js`
- `resources/pos/src/store/action/expenseExcelAction.js`

---

## 4. Recommended Implementation Plan

1. **Database Migration:** Add a safe migration making `expenses.warehouse_id` nullable without touching any historical data.
2. **Dynamic Form Backend:** Register `'expense'` in `DynamicFormFieldRegistry`, add expense field rule handling in `DynamicFormValidationService`, and allow `create_expenses|edit_expenses|manage_expenses` on `GET form-field-settings/config`.
3. **Expense Backend & Validation:** Update `Expense::$rules`, `Expense::prepareAttributes()` (null-safe warehouse & category), `CreateExpenseRequest`, `UpdateExpenseRequest`, and `ExpenseAPIController` (`index`, `store`, `update` with mass-assignment protection and `preserveHiddenFields`).
4. **Reporting & Exports:** Remove `.has('warehouse')` / `whereHas('warehouse')` from `ExpenseAPIController::index()`, `ProfitCalculationService`, and `ExpenseWarehouseReportExport` when no specific warehouse filter is applied, while preserving strict `warehouse_id` filtering when a warehouse is selected.
5. **Frontend Dynamic Form & Expense UI:** Extend `useFormFieldConfig.js` and `FormFieldSetting.jsx` (add Expense Form tab + preview), upgrade `ExpenseForm.js`, `EditExpense.js`, `Expenses.js`, `ExpensesTab.js`, and `expenseExcelAction.js` with responsive layout, optional warehouse & title, clearable selects, custom labels, help text, and safe store-level display.
6. **Regression Verification:** Add comprehensive PHPUnit and Jest suites covering all 14 required scenarios, plus lint and production build verification.
