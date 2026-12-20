# STOCKMATE — ROLE TEMPLATE PERMISSION MATRIX & CATALOG SPECIFICATION

**Project:** `/Users/macminim4/Projects/StockMate_Final`  
**Branch:** `fix/profit-calculation-and-user-role` (`HEAD`: `69d79b7d579c14450138bf62db176d45f99558bf`)  
**Date:** 2026-12-20  
**Mode:** Read-Only Architecture & Matrix Specification

---

## 1. Existing Permission Catalog (`109` Permissions Across `26` Modules)

Every permission identifier below was verified directly against the local MySQL `permissions` table (`guard_name = 'web'`), [DefaultPermissionsSeeder.php](file:///Users/macminim4/Projects/StockMate_Final/database/seeders/DefaultPermissionsSeeder.php), [GenerateCrudPermissionsSeeder.php](file:///Users/macminim4/Projects/StockMate_Final/database/seeders/GenerateCrudPermissionsSeeder.php), and [constants/index.js](file:///Users/macminim4/Projects/StockMate_Final/resources/pos/src/constants/index.js).

> **Note:** `manage_currency` and `manage_language` were explicitly removed by `GenerateCrudPermissionsSeeder`. Super Admin administration (`routes/sadmin.php`) is guarded by `role:superadmin`, NOT by rows in `permissions`.

### 1.1 Module Type & Sensitivity Classification

| # | Functional Group | Module Key | Parent Permission | Child Permissions | Module Shape | Sensitivity Tier | Plan Feature Key |
|---|---|---|---|---|---|---|---|
| 1 | Overview | `dashboard` | `manage_dashboard` (`99`) | `view_dashboard` (`54`) | View-only | Standard | — |
| 2 | POS & Sales | `pos_screen` | `manage_pos_screen` (`100`) | `view_pos_screen` (`55`) | View-only | Operational | `pos_management` |
| 3 | POS & Sales | `sale` | `manage_sale` (`102`) | `view_sale` (`62`), `create_sale` (`60`), `edit_sale` (`61`), `delete_sale` (`63`) | 4-CRUD | High (`delete_sale`) | `pos_management` |
| 4 | POS & Sales | `sale_return` | `manage_sale_return` (`104`) | `view_sale_return` (`70`), `create_sale_return` (`68`), `edit_sale_return` (`69`), `delete_sale_return` (`71`) | 4-CRUD | High | `pos_management` |
| 5 | POS & Sales | `quotations` | `manage_quotations` (`107`) | `view_quotations` (`76`), `create_quotations` (`74`), `edit_quotations` (`75`), `delete_quotations` (`77`) | 4-CRUD | Operational | `pos_management` |
| 6 | POS & Sales | `customers` | `manage_customers` (`94`) | `view_customers` (`39`), `create_customers` (`37`), `edit_customers` (`38`), `delete_customers` (`40`) | 4-CRUD | PII / High (`delete_customers`) | `pos_management` |
| 7 | Catalog & Inventory | `products` | `manage_products` (`92`) | `view_products` (`31`), `create_products` (`29`), `edit_products` (`30`), `delete_products` (`32`) | 4-CRUD | **Critical Cost/Price (`manage_products` exposes `product_cost` & price override)** | `inventory_management` |
| 8 | Catalog & Inventory | `product_categories` | `manage_product_categories` (`91`) | `view_product_categories` (`27`), `create_product_categories` (`25`), `edit_product_categories` (`26`), `delete_product_categories` (`28`) | 4-CRUD | Standard | `inventory_management` |
| 9 | Catalog & Inventory | `brands` | `manage_brands` (`87`) | `view_brands` (`15`), `create_brands` (`13`), `edit_brands` (`14`), `delete_brands` (`16`) | 4-CRUD | Standard | `inventory_management` |
| 10 | Catalog & Inventory | `units` | `manage_units` (`90`) | `view_units` (`23`), `create_units` (`21`), `edit_units` (`22`), `delete_units` (`24`) | 4-CRUD | Standard | `inventory_management` |
| 11 | Catalog & Inventory | `variations` | `manage_variations` (`111`) | `view_variations` (`82`), `create_variations` (`80`), `edit_variations` (`81`), `delete_variations` (`83`) | 4-CRUD | Standard | `inventory_management` |
| 12 | Catalog & Inventory | `warehouses` | `manage_warehouses` (`89`) | `view_warehouses` (`19`), `create_warehouses` (`17`), `edit_warehouses` (`18`), `delete_warehouses` (`20`) | 4-CRUD | High (`delete_warehouses`) | `inventory_management` |
| 13 | Catalog & Inventory | `adjustments` | `manage_adjustments` (`84`) | `view_adjustments` (`3`), `create_adjustments` (`1`), `edit_adjustments` (`2`), `delete_adjustments` (`4`) | 4-CRUD | High (stock mutation) | `adjustments` |
| 14 | Catalog & Inventory | `transfers` | `manage_transfers` (`85`) | `view_transfers` (`7`), `create_transfers` (`5`), `edit_transfers` (`6`), `delete_transfers` (`8`) | 4-CRUD | High (inter-warehouse stock) | `inventory_management` |
| 15 | Purchasing | `suppliers` | `manage_suppliers` (`93`) | `view_suppliers` (`35`), `create_suppliers` (`33`), `edit_suppliers` (`34`), `delete_suppliers` (`36`) | 4-CRUD | Financial / PII | `inventory_management` |
| 16 | Purchasing | `purchase` | `manage_purchase` (`101`) | `view_purchase` (`58`), `create_purchase` (`56`), `edit_purchase` (`57`), `delete_purchase` (`59`) | 4-CRUD | **High (cost exposure via `manage_purchase`)** | `inventory_management` |
| 17 | Purchasing | `purchase_return` | `manage_purchase_return` (`103`) | `view_purchase_return` (`66`), `create_purchase_return` (`64`), `edit_purchase_return` (`65`), `delete_purchase_return` (`67`) | 4-CRUD | Financial / High | `inventory_management` |
| 18 | Expenses | `expense_categories` | `manage_expense_categories` (`96`) | `view_expense_categories` (`47`), `create_expense_categories` (`45`), `edit_expense_categories` (`46`), `delete_expense_categories` (`48`) | 4-CRUD | Standard | — |
| 19 | Expenses | `expenses` | `manage_expenses` (`97`) | `view_expenses` (`51`), `create_expenses` (`49`), `edit_expenses` (`50`), `delete_expenses` (`52`) | 4-CRUD | Financial | — |
| 20 | Reporting | `reports` | `manage_reports` (`106`) | `edit_reports` (`73`) | Edit-only | **Critical Financial (exposes P&L, product cost, valuation, all users list)** | `reports` |
| 21 | Administration | `users` | `manage_users` (`95`) | `view_users` (`43`), `create_users` (`41`), `edit_users` (`42`), `delete_users` (`44`) | 4-CRUD | **Critical Security** | — |
| 22 | Administration | `roles` | `manage_roles` (`86`) | `view_roles` (`11`), `create_roles` (`9`), `edit_roles` (`10`), `delete_roles` (`12`) | 4-CRUD | **Critical Security** | `roles_permission` |
| 23 | Administration | `setting` | `manage_setting` (`98`) | `edit_setting` (`53`) | Edit-only | **Critical System/Payment Config** | — |
| 24 | Communications | `email_templates` | `manage_email_templates` (`105`) | `edit_email_templates` (`72`) | Edit-only | Admin | `emails_support` |
| 25 | Communications | `sms_templates` | `manage_sms_templates` (`108`) | `edit_sms_templates` (`78`) | Edit-only | Admin | `sms_support` |
| 26 | Communications | `sms_apis` | `manage_sms_apis` (`109`) | `edit_sms_apis` (`79`) | Edit-only | **Critical Credential Config** | `sms_support` |

---

## 2. Parent (`manage_*`) vs. Child (`view_*`/`create_*`/`edit_*`/`delete_*`) Semantics

Inspection of the current codebase reveals **three distinct authorization behaviors** that any Role Template system MUST respect:

1. **Parent `manage_*` as Module-Wide Wildcard (`routes/api.php`, `Product.php`, `SaleRepository.php`):**
   - Route middleware uses `permission:create_products|manage_products`, `permission:edit_sale|manage_sale`, `permission:delete_users|manage_users`, etc.
   - `Product::canViewProductCost()` ([app/Models/Product.php:207](file:///Users/macminim4/Projects/StockMate_Final/app/Models/Product.php#L207)) grants product cost visibility to `manage_products`, `manage_purchase`, or `manage_reports` — **NOT** `view_products`!
   - `SaleRepository::canOverrideProductPrice()` ([app/Repositories/SaleRepository.php:273](file:///Users/macminim4/Projects/StockMate_Final/app/Repositories/SaleRepository.php#L273)) grants POS/sale price override ONLY to `manage_products` — **NOT** `view_products` or `manage_pos_screen`!
   - Therefore, **granting `manage_products` to a POS Operator would leak product cost AND allow arbitrary price overrides**, and **granting `manage_*` when only `view_*` was checked (`RBAC-CRIT-02`) is a critical privilege escalation bug**.

2. **Modules Without Granular Route Enforcement (`routes/api.php`, `routes.js`, `asideConfig.js`):**
   - `dashboard`, `pos_screen`, `reports`, `setting`, `email_templates`, `sms_templates`, `sms_apis` ONLY check `manage_*` in `routes/api.php`, `routes.js`, and `asideConfig.js` (e.g., `reports` has no `view_reports` permission; `routes/api.php:557` checks `manage_reports`).
   - `brands`, `product_categories`, `variations`, `expense_categories`, `expenses`, `quotations` currently check `manage_*` in `routes/api.php` (no granular `create_*`/`edit_*`/`delete_*` route middleware yet).
   - `customers` `POST/PUT/DELETE` ([routes/api.php:301](file:///Users/macminim4/Projects/StockMate_Final/routes/api.php#L301)) currently checks `manage_customers` only (so `create_customers` requires aligning `routes/api.php` to `create_customers|manage_customers` in P0/P2!).

3. **Frontend Sidebar & List Route Gating (`asideConfig.js`, `routes.js`):**
   - Currently `asideConfig.js` checks `Permissions.MANAGE_*` for sidebar visibility and `routes.js` checks `Permissions.MANAGE_*` for list pages (`/user/products`, `/user/sales`, `/user/customers`, `/user/warehouses`, etc.).
   - Under the remediated architecture (Phase P0/P2):
     - Sidebar & list routes for granular modules must accept `manage_<m> || view_<m> || create_<m> || edit_<m>`.
     - `RoleForm.js` + `RoleRepository` must persist **explicit** permission IDs (a dedicated `manage_*` / "Full Module Control" flag or explicit `manage_*` mapping ONLY for modules/templates that intentionally grant `manage_*`, NEVER via Spatie flattening `p.id` when only `view_*` is checked).

---

## 3. Built-In Role Template Comparison

| Dimension | Template A: **Store Admin** | Template B: **Manager** | Template C: **POS Operator** |
|---|---|---|---|
| **Template Key** | `store_admin` | `manager` | `pos_operator` |
| **Access Level** | Full Store Operations & Local Admin | Operational Supervisor (No Security/System Config, No Deletes) | Frontline Checkout & POS Only |
| **Recommended Use Case** | Delegated branch/store administrator or co-owner managing staff, roles, and settings | Store/floor manager supervising inventory, purchasing, sales, customers, and reports | Cashier / counter staff operating POS register and checkout |
| **Total Permissions** | `109 / 109` store-level permissions *(filtered at save-time by creator's own permissions; never includes Super Admin platform access)* | `73 / 109` permissions | `8 / 109` permissions |
| **Users & Roles** | Full (`manage_users` + CRUD, `manage_roles` + CRUD; subject to non-escalation & non-admin rules) | **None** | **None** |
| **System Settings / SMS / Email** | Full (`manage_setting`, `edit_setting`, templates, `sms_apis`) | **None** | **None** |
| **Dashboard & Reports** | Full (`manage_dashboard`, `view_dashboard`, `manage_reports`, `edit_reports`) | `manage_dashboard`, `view_dashboard`, `manage_reports` *(no `edit_reports`)* | **None** *(POS today-summary & register only)* |
| **POS & Sales** | Full POS, Sales, Sale Returns, Quotations, Customers | POS, Sales (`view/create/edit`, no delete), Sale Returns (`view/create/edit`, no delete), Quotations (`view/create/edit`, no delete), Customers (`view/create/edit`, no delete) | `manage_pos_screen`, `view_pos_screen`, `view_sale`, `create_sale`, `view_customers`, `create_customers` |
| **Products & Inventory** | Full Products, Categories, Brands, Units, Variations, Warehouses, Adjustments, Transfers | View/Create/Edit Products/Categories/Brands/Units/Variations/Adjustments/Transfers + View Warehouses *(no `delete_*`)* | `view_products` ONLY *(read-only catalog/barcode lookup; **no `manage_products`**, no cost, no price override)* |
| **Purchasing & Suppliers** | Full Suppliers, Purchases, Purchase Returns | View/Create/Edit Suppliers, Purchases, Purchase Returns *(no `delete_*`)* | **None** |
| **Expenses** | Full Expense Categories & Expenses | View/Create/Edit Expenses + View Expense Categories *(no `delete_*`)* | **None** |
| **Destructive Deletes** | Permitted within store scope | **Blocked (`0` `delete_*` permissions)** | **Blocked (`0` `delete_*` permissions)** |
| **Platform Super Admin** | **Strictly Prohibited** | **Strictly Prohibited** | **Strictly Prohibited** |

---

## 4. Exact Least-Privilege Permission Mapping Per Template

### 4.1 Template A: `Store Admin` (`store_admin`)

**Purpose:** Manage day-to-day operations, staff, roles, and store settings for authorized stores within the account owner's tenant scope.  
**Creator Ceiling Rule:** If created by the Store Owner (`Role::ADMIN`), all 109 store-scoped permissions are assignable (runtime `PlanFeatureService` still gates paid SaaS modules). If created by a delegated sub-user with `manage_roles`, any permissions not held by that creator are disabled and stripped/blocked by `assertCanManageRolePermissions()`.  
**Platform Restrictions:** Never grants `Role::SUPER_ADMIN`, never grants `Role::ADMIN` (Account Owner billing/store creation exclusivity remains tied to `Role::ADMIN`), and never grants cross-tenant access.

**Exact Permission Set (`109` permissions — all 26 store modules):**
- `adjustments`: `manage_adjustments`, `view_adjustments`, `create_adjustments`, `edit_adjustments`, `delete_adjustments`
- `brands`: `manage_brands`, `view_brands`, `create_brands`, `edit_brands`, `delete_brands`
- `customers`: `manage_customers`, `view_customers`, `create_customers`, `edit_customers`, `delete_customers`
- `dashboard`: `manage_dashboard`, `view_dashboard`
- `email_templates`: `manage_email_templates`, `edit_email_templates`
- `expense_categories`: `manage_expense_categories`, `view_expense_categories`, `create_expense_categories`, `edit_expense_categories`, `delete_expense_categories`
- `expenses`: `manage_expenses`, `view_expenses`, `create_expenses`, `edit_expenses`, `delete_expenses`
- `pos_screen`: `manage_pos_screen`, `view_pos_screen`
- `product_categories`: `manage_product_categories`, `view_product_categories`, `create_product_categories`, `edit_product_categories`, `delete_product_categories`
- `products`: `manage_products`, `view_products`, `create_products`, `edit_products`, `delete_products`
- `purchase`: `manage_purchase`, `view_purchase`, `create_purchase`, `edit_purchase`, `delete_purchase`
- `purchase_return`: `manage_purchase_return`, `view_purchase_return`, `create_purchase_return`, `edit_purchase_return`, `delete_purchase_return`
- `quotations`: `manage_quotations`, `view_quotations`, `create_quotations`, `edit_quotations`, `delete_quotations`
- `reports`: `manage_reports`, `edit_reports`
- `roles`: `manage_roles`, `view_roles`, `create_roles`, `edit_roles`, `delete_roles`
- `sale`: `manage_sale`, `view_sale`, `create_sale`, `edit_sale`, `delete_sale`
- `sale_return`: `manage_sale_return`, `view_sale_return`, `create_sale_return`, `edit_sale_return`, `delete_sale_return`
- `setting`: `manage_setting`, `edit_setting`
- `sms_apis`: `manage_sms_apis`, `edit_sms_apis`
- `sms_templates`: `manage_sms_templates`, `edit_sms_templates`
- `suppliers`: `manage_suppliers`, `view_suppliers`, `create_suppliers`, `edit_suppliers`, `delete_suppliers`
- `transfers`: `manage_transfers`, `view_transfers`, `create_transfers`, `edit_transfers`, `delete_transfers`
- `units`: `manage_units`, `view_units`, `create_units`, `edit_units`, `delete_units`
- `users`: `manage_users`, `view_users`, `create_users`, `edit_users`, `delete_users`
- `variations`: `manage_variations`, `view_variations`, `create_variations`, `edit_variations`, `delete_variations`
- `warehouses`: `manage_warehouses`, `view_warehouses`, `create_warehouses`, `edit_warehouses`, `delete_warehouses`

---

### 4.2 Template B: `Manager` (`manager`)

**Purpose:** Supervise daily store operations, inventory, purchasing, sales, customers, and operational reports without user/role administration, system settings, or destructive deletes.

**Exact Permission Set (`73` permissions):**

| Module | Included Exact Permissions | Excluded Permissions (Why) |
|---|---|---|
| `dashboard` | `manage_dashboard`, `view_dashboard` | None |
| `pos_screen` | `manage_pos_screen`, `view_pos_screen` | None |
| `products` | `view_products`, `create_products`, `edit_products` *(+ `manage_products` ONLY until price-override/delete separation is split, OR **recommended**: keep `view/create/edit_products` once P0/P2 separates `delete_products` from `manage_products` in `routes/api.php` & `routes.js`)* | `delete_products` *(no unrestricted deletion)*; `manage_products` *(excluded in P0/P2 once list route accepts `view_products`, or documented explicitly if store wants manager price-override)* |
| `product_categories` | `manage_product_categories`, `view_product_categories`, `create_product_categories`, `edit_product_categories` | `delete_product_categories` |
| `brands` | `manage_brands`, `view_brands`, `create_brands`, `edit_brands` | `delete_brands` |
| `units` | `view_units`, `create_units`, `edit_units` | `delete_units`, `manage_units` |
| `variations` | `manage_variations`, `view_variations`, `create_variations`, `edit_variations` | `delete_variations` |
| `warehouses` | `view_warehouses` | `manage_warehouses`, `create_warehouses`, `edit_warehouses`, `delete_warehouses` *(cannot create/delete warehouses)* |
| `adjustments` | `view_adjustments`, `create_adjustments`, `edit_adjustments` | `delete_adjustments`, `manage_adjustments` *(remember `authorizeModuleAction` checks granular `create/edit/delete`!)* |
| `transfers` | `view_transfers`, `create_transfers`, `edit_transfers` | `delete_transfers`, `manage_transfers` |
| `suppliers` | `view_suppliers`, `create_suppliers`, `edit_suppliers` | `delete_suppliers`, `manage_suppliers` |
| `purchase` | `view_purchase`, `create_purchase`, `edit_purchase` | `delete_purchase`, `manage_purchase` |
| `purchase_return` | `view_purchase_return`, `create_purchase_return`, `edit_purchase_return` | `delete_purchase_return`, `manage_purchase_return` |
| `customers` | `view_customers`, `create_customers`, `edit_customers` | `delete_customers`, `manage_customers` |
| `quotations` | `manage_quotations`, `view_quotations`, `create_quotations`, `edit_quotations` | `delete_quotations` |
| `sale` | `view_sale`, `create_sale`, `edit_sale` | `delete_sale`, `manage_sale` |
| `sale_return` | `view_sale_return`, `create_sale_return`, `edit_sale_return` | `delete_sale_return`, `manage_sale_return` |
| `expense_categories` | `view_expense_categories` | `manage_expense_categories`, `create/edit/delete_expense_categories` |
| `expenses` | `manage_expenses`, `view_expenses`, `create_expenses`, `edit_expenses` | `delete_expenses` |
| `reports` | `manage_reports` | `edit_reports` *(Note: if `manage_reports` is toggled off in UI, financial P&L & cost valuation are hidden; included by default for business performance supervision per requirement)* |
| `users` | **None** | All `users` permissions |
| `roles` | **None** | All `roles` permissions |
| `setting` | **None** | All `setting` permissions |
| `email_templates`, `sms_templates`, `sms_apis` | **None** | All template/API credential permissions |

> **Important Backend Dependency (Addressed in Remediation Plan):**
> Currently `routes/api.php` enforces `manage_*` (without `create_*|edit_*`) on `product_categories`, `brands`, `variations`, `quotations`, `expenses`, and `customers` (`POST/PUT`), and `routes.js`/`asideConfig.js` check `manage_*` for list pages. In **P0/P2**, updating `routes/api.php` to accept `view_*|create_*|edit_*|manage_*` on non-destructive actions (while reserving `delete_*|manage_*` for delete endpoints) ensures **Manager** cannot bypass `delete_*` restrictions via `manage_*`! Until P0/P2 splits those routes, `Manager` omits `manage_*` on every 4-CRUD route that already supports granular checks (`products`, `warehouses`, `units`, `adjustments`, `transfers`, `suppliers`, `purchase`, `purchase_return`, `sale`, `sale_return`).

---

### 4.3 Template C: `POS Operator` (`pos_operator`)

**Purpose:** Operate the POS terminal, scan barcodes, look up products, select/add customers for checkout, create sales, hold carts, and manage own POS register session with strict least-privilege.

**Exact Permission Set (`8` permissions):**

| Permission ID | Permission Name | Purpose in POS Workflow | Verified Backend/Frontend Behavior |
|---|---|---|---|
| `100` | `manage_pos_screen` | Unlocks `/user/pos`, `holds`, `register-entry`, `register-close`, `get-register-details`, `today-sales-overall-report`, `sales.store` (POS checkout), `products/by-barcode`, `products/generate-barcode` | **Required** by `routes/api.php:361,388,633`, `routes.js:400`, `asideConfig.js:476` |
| `55` | `view_pos_screen` | Granular POS screen view marker in Role Matrix | Keeps POS Screen checked visually in `RoleForm` |
| `31` | `view_products` | Product catalog & barcode lookup | **Does NOT grant `manage_products`**: `Product::canViewProductCost()` returns `false` (hides `product_cost` & profit), `SaleRepository::canOverrideProductPrice()` returns `false` (blocks arbitrary price tampering), and `POST/PUT/DELETE /api/products` returns `403` |
| `39` | `view_customers` | Search/select customers in POS dropdown | `CustomerResource` returns customer lookup attributes; `PUT/DELETE /api/customers` blocked (`403`) |
| `37` | `create_customers` | Quick-create walk-in customer from POS `CustomerForm` modal *(optional/recommended; admin can uncheck for read-only customer lookup)* | Requires adding `create_customers|manage_customers` to `POST /api/customers` in `routes/api.php:301` (P0/P2) |
| `62` | `view_sale` | View POS receipts & recent sales | `GET /api/sales`, `sale-info`, `sale-pdf-download` (`403` on `edit_sale` & `delete_sale`) |
| `60` | `create_sale` | Create completed POS sales & capture initial payment | `POST /api/sales` & `capture-payment` (`403` on `PUT/DELETE /api/sales`) |
| `19` | `view_warehouses` | Select active POS branch warehouse in POS dropdown | `GET /api/warehouses` (`403` on create/edit/delete warehouse) |

**Explicitly Excluded from `POS Operator` (`101` permissions excluded):**
- **No `manage_products`, `create_products`, `edit_products`, `delete_products`** (prevents cost viewing, price overrides, and catalog tampering)
- **No `manage_sale`, `edit_sale`, `delete_sale`, `manage_sale_return`, `*_sale_return`** (prevents post-sale void/delete/refund fraud)
- **No `manage_reports`, `edit_reports`** (AND in P0, `manage_pos_screen` is removed from `profit-loss-report`, `stock-valuation`, `warehouse-inventory-valuation`, `custom-reports/*`, and `import-jobs/*` route middleware in `routes/api.php:557`)
- **No `manage_users`, `*_users`, `manage_roles`, `*_roles`**
- **No `manage_setting`, `edit_setting`, `manage_sms_*`, `manage_email_templates`**
- **No `manage_warehouses`, `create/edit/delete_warehouses`, `manage_suppliers`, `*_suppliers`, `manage_purchase`, `*_purchase`, `manage_adjustments`, `*_adjustments`, `manage_transfers`, `*_transfers`, `manage_expenses`, `*_expenses`**
- **No `manage_dashboard`, `view_dashboard`** (POS Operator lands directly on `/user/pos`, matching `authAction.js:80` & `App.js:70`)

---

## 5. Verification Rules for Role Template Persistence

1. **Zero Implicit Parent Grant:** Saving a role from **POS Operator** (`view_products`, `view_customers`, `create_customers`, `view_sale`, `create_sale`, `view_warehouses`, `manage_pos_screen`, `view_pos_screen`) MUST write **exactly those 8 `permission_id`s** into `role_has_permissions` — never `92` (`manage_products`), `102` (`manage_sale`), `94` (`manage_customers`), or `89` (`manage_warehouses`).
2. **Flat Normalized Payload:** Frontend `RoleForm` sends `permissions: [100, 55, 31, 39, 37, 62, 60, 19]` (flat integer IDs or canonical permission names), NOT `[{ id: parent_id, child_permission: [...] }]`.
3. **Explicit `manage_*` Control:** Modules that only have `manage_*` + `edit_*`/`view_*` (`dashboard`, `pos_screen`, `reports`, `setting`, `email_templates`, `sms_templates`, `sms_apis`) expose explicit selection in the matrix; 4-CRUD modules have an explicit **"Full Manage"** toggle (separate from `View`, `Create`, `Update`, `Delete`) so admins see clearly when `manage_*` is granted vs. granular CRUD only.
4. **Creator Ceiling Enforcement:** `UserAuthorizationService::assertCanManageRolePermissions()` verifies every requested permission ID exists in `permissions` and is a subset of `$actor->getAllPermissions()`.
5. **Subscription Independence:** Role templates never grant permissions outside the catalog and never bypass `PlanFeatureService` / `CheckPlanFeature` at runtime.
