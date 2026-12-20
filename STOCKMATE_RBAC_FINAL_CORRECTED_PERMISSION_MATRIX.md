# STOCKMATE — FINAL CORRECTED PERMISSION MATRIX & ROLE TEMPLATE SPECIFICATION

**Project:** StockMate SaaS POS & Inventory (`/Users/macminim4/Projects/StockMate_Final`)  
**Branch:** `fix/profit-calculation-and-user-role`  
**Baseline HEAD:** `69d79b7d579c14450138bf62db176d45f99558bf`  
**Catalog Source:** Verified read-only against `digital_inventory_pos.permissions` (`109` active rows, IDs `1..87, 89..109, 111`; note IDs `88` and `110` do not exist in the table).

---

## 1. Verified 109-Permission Baseline Catalog

All `permissions` rows use `guard_name = 'web'`. There are **26 modules** partitioned into **83 granular child permissions** and **26 `manage_*` parent permissions** (`83 + 26 = 109`).

### 1.1 19 Full-CRUD Modules (19 × 5 = 95 Permissions)
| Module | `view_*` | `create_*` | `edit_*` | `delete_*` | `manage_*` (`Full Manage`) |
|---|---|---|---|---|---|
| `adjustments` | 3 (`view_adjustments`) | 1 (`create_adjustments`) | 2 (`edit_adjustments`) | 4 (`delete_adjustments`) | 84 (`manage_adjustments`) |
| `transfers` | 7 (`view_transfers`) | 5 (`create_transfers`) | 6 (`edit_transfers`) | 8 (`delete_transfers`) | 85 (`manage_transfers`) |
| `roles` | 11 (`view_roles`) | 9 (`create_roles`) | 10 (`edit_roles`) | 12 (`delete_roles`) | 86 (`manage_roles`) |
| `brands` | 15 (`view_brands`) | 13 (`create_brands`) | 14 (`edit_brands`) | 16 (`delete_brands`) | 87 (`manage_brands`) |
| `warehouses` | 19 (`view_warehouses`) | 17 (`create_warehouses`) | 18 (`edit_warehouses`) | 20 (`delete_warehouses`) | 89 (`manage_warehouses`) |
| `units` | 23 (`view_units`) | 21 (`create_units`) | 22 (`edit_units`) | 24 (`delete_units`) | 90 (`manage_units`) |
| `product_categories` | 27 (`view_product_categories`) | 25 (`create_product_categories`) | 26 (`edit_product_categories`) | 28 (`delete_product_categories`) | 91 (`manage_product_categories`) |
| `products` | 31 (`view_products`) | 29 (`create_products`) | 30 (`edit_products`) | 32 (`delete_products`) | 92 (`manage_products`) |
| `suppliers` | 35 (`view_suppliers`) | 33 (`create_suppliers`) | 34 (`edit_suppliers`) | 36 (`delete_suppliers`) | 93 (`manage_suppliers`) |
| `customers` | 39 (`view_customers`) | 37 (`create_customers`) | 38 (`edit_customers`) | 40 (`delete_customers`) | 94 (`manage_customers`) |
| `users` | 43 (`view_users`) | 41 (`create_users`) | 42 (`edit_users`) | 44 (`delete_users`) | 95 (`manage_users`) |
| `expense_categories` | 47 (`view_expense_categories`) | 45 (`create_expense_categories`) | 46 (`edit_expense_categories`) | 48 (`delete_expense_categories`) | 96 (`manage_expense_categories`) |
| `expenses` | 51 (`view_expenses`) | 49 (`create_expenses`) | 50 (`edit_expenses`) | 52 (`delete_expenses`) | 97 (`manage_expenses`) |
| `purchase` | 58 (`view_purchase`) | 56 (`create_purchase`) | 57 (`edit_purchase`) | 59 (`delete_purchase`) | 101 (`manage_purchase`) |
| `sale` | 62 (`view_sale`) | 60 (`create_sale`) | 61 (`edit_sale`) | 63 (`delete_sale`) | 102 (`manage_sale`) |
| `purchase_return` | 66 (`view_purchase_return`) | 64 (`create_purchase_return`) | 65 (`edit_purchase_return`) | 67 (`delete_purchase_return`) | 103 (`manage_purchase_return`) |
| `sale_return` | 70 (`view_sale_return`) | 68 (`create_sale_return`) | 69 (`edit_sale_return`) | 71 (`delete_sale_return`) | 104 (`manage_sale_return`) |
| `quotations` | 76 (`view_quotations`) | 74 (`create_quotations`) | 75 (`edit_quotations`) | 77 (`delete_quotations`) | 107 (`manage_quotations`) |
| `variations` | 82 (`view_variations`) | 80 (`create_variations`) | 81 (`edit_variations`) | 83 (`delete_variations`) | 111 (`manage_variations`) |

### 1.2 2 View + Manage Modules (4 Permissions) & 5 Edit + Manage Modules (10 Permissions)
| Module | Granular Child Permission | `manage_*` (`Full Manage`) |
|---|---|---|
| `dashboard` | 54 (`view_dashboard`) | 99 (`manage_dashboard`) |
| `pos_screen` | 55 (`view_pos_screen`) | 100 (`manage_pos_screen`) |
| `setting` | 53 (`edit_setting`) | 98 (`manage_setting`) |
| `email_templates` | 72 (`edit_email_templates`) | 105 (`manage_email_templates`) |
| `reports` | 73 (`edit_reports`) | 106 (`manage_reports`) |
| `sms_templates` | 78 (`edit_sms_templates`) | 108 (`manage_sms_templates`) |
| `sms_apis` | 79 (`edit_sms_apis`) | 109 (`manage_sms_apis`) |

---

## 2. Sensitive Reporting & Financial Permission Extension (P0 Migration Addition)

Under the corrected architecture (§2F), unrestricted `manage_reports` (`106`) MUST NOT be assigned to `Manager` or `POS Operator`. Add **8 granular report permissions** in P0 (preserving `106` `manage_reports` for backward compatibility and Account Owner / confirmed Store Admin):

| Proposed Permission Name | Category (§2F) | Assigned to Store Admin (Opt-In/Confirmed) | Assigned to Manager | Assigned to POS Operator | Server-Side Endpoints & Redaction Rules |
|---|---|---|---|---|---|
| `view_operational_reports` | Operational Reports | Yes | **Yes** | No | `GET /api/warehouse-report`, `stock-report`, `stock-movements`, `product-stock-alerts`, `get-product-count`, `top-selling-product-report` (cost fields stripped unless user also holds cost perm). |
| `view_sales_reports` | Sales Performance Reports | Yes | **Yes** | No | `GET /api/today-sales-overall-report`, `get-sale-product-report`, `get-sale-return-product-report`, `register-report` (cost/profit fields stripped unless cost perm held). |
| `view_profit_loss_reports` | Profit & Loss `[SENSITIVE]` | Yes (Confirm) | **No** | No | `GET /api/profit-loss-report`, `GET /api/dashboard-profitability-chart`, dashboard profit/margin KPIs (`DashboardAPIController::canViewProfitMetrics()`). |
| `view_cost_margin_reports` | Product Cost & Margin `[SENSITIVE]` | Yes (Confirm) | **No** | No | `Product::canViewProductCost()`, `SaleResource` cost/margin fields, `get-purchase-product-report`, `get-purchase-return-product-report`. |
| `view_stock_valuation_reports` | Stock Valuation `[SENSITIVE]` | Yes (Confirm) | **No** | No | `GET /api/stock-valuation` (`ManageStockAPIController::stockValuation()` must enforce!). |
| `view_warehouse_valuation_reports` | Warehouse Valuation `[SENSITIVE]` | Yes (Confirm) | **No** | No | `GET /api/warehouse-inventory-valuation`, `warehouse-overview/{id}` valuation figures. |
| `view_customer_supplier_reports` | Customer & Supplier Reports `[SENSITIVE]` | Yes (Confirm) | **No** | No | `best-customers-report`, `customer-report`, `customer-payments-report`, `customer-info`, `supplier-report`, `supplier-purchases-report`, `supplier-purchases-return-report`, `supplier-report-info`, report PDF downloads. |
| `export_custom_reports` | Import/Export & Custom Reports `[SENSITIVE]` | Yes (Confirm) | **No** | No | `*-report-excel`, `reports/*` (`UniversalReportController`), `custom-reports/*` (`CustomReportAPIController`); imports remain module-permission gated (`ImportModuleRegistry`), never via `manage_pos_screen`/`manage_dashboard`. |

---

## 3. Exact Permission Mapping per Built-In Role Template

> **Critical Enforcement Rule:** Every template is defined in `RoleTemplateCatalog` by **canonical permission names** and resolved dynamically against the live `permissions` catalog (`guard_name = 'web'`) at runtime (never guessed raw IDs). In the Role Editor UI, selections populate flat integer permission IDs without auto-saving and without silently selecting `manage_*`, and all permissions remain bounded by creator permission ceiling and `PlanFeatureService` runtime entitlements.

### Summary Table
| Template Option | `template_key` | Existing 109-Catalog Count | Post-P0 Catalog Count (+8 Report Perms) | Includes `manage_*`? | Includes `delete_*`? | Explicit Confirmation / Notes |
|---|---|---|---|---|---|---|
| **1. Store Admin** | `store_admin` | **103 / 109** (Default)<br>*(6 external comms/API gateway perms unchecked by default; opt-in within creator ceiling)* | **111 / 117** (Default)<br>*(103 + 8 granular report perms)* | Yes (23 of 26; excludes `105, 108, 109` by default) | Yes (all 19 CRUD deletes) | **Yes** (`[SENSITIVE]` confirmation for `roles`, `users`, `setting`, financial reports/exports, deletes) |
| **2. Manager** | `manager` | **48 / 109** *(Updated per Decision 2B)*<br>*(Requires P0 route granularization for 6 modules + `dashboard` + `pos_screen`; `edit_expenses` 50 excluded from default)* | **50 / 117** *(Updated per Decision 2B)*<br>*(48 + `view_operational_reports` + `view_sales_reports`)* | **0 / 26 (ZERO)** | **0 / 19 (ZERO)** | No (`edit_expenses` 50 is Account-Owner opt-in only) |
| **3. POS Operator** | `pos_operator` | **8 / 109**<br>*(Requires P0 `view_pos_screen` + `create_customers` route split)* | **8 / 117** | **0 / 26 (ZERO)** | **0 / 19 (ZERO)** | No |
| **4. Blank Custom Role** | `blank_custom` | **0 / 109** | **0 / 117** | User-selected | User-selected | Triggered if user checks any `[SENSITIVE]` perm |

*(Note on Manager count reconciliation: Prior readiness report stated `49 / 51` when `edit_expenses` [50] was tentatively included. Closing Decision 2B restricts Manager default `expenses` strictly to `view_expenses` [51] and `create_expenses` [49], making `edit_expenses` [50] an Account-Owner opt-in, so exact verified canonical totals are **48 existing / 50 post-extension**.)*

---

### 3.1 Template A: Store Admin (`store_admin`)
**Purpose:** Delegated Store Administrator managing day-to-day store operations, staff, roles, and reporting within creator & subscription boundaries.  
**Hard Exclusions:** Never grants `superadmin`, never grants account-owner `admin` identity, never grants subscription/billing portal access (`subscription_owner`), never grants store creation/deletion (`stores` owner routes), and never grants any permission the creator does not hold.

- **Default Selected Permissions (103 existing IDs):**
  - `adjustments` (5): `1, 2, 3, 4, 84` `[delete/manage tagged sensitive]`
  - `transfers` (5): `5, 6, 7, 8, 85`
  - `roles` (5): `9, 10, 11, 12, 86` **`[SENSITIVE: Confirmation Required]`**
  - `brands` (5): `13, 14, 15, 16, 87`
  - `warehouses` (5): `17, 18, 19, 20, 89`
  - `units` (5): `21, 22, 23, 24, 90`
  - `product_categories` (5): `25, 26, 27, 28, 91`
  - `products` (5): `29, 30, 31, 32, 92` *(grants cost + price override)*
  - `suppliers` (5): `33, 34, 35, 36, 93`
  - `customers` (5): `37, 38, 39, 40, 94`
  - `users` (5): `41, 42, 43, 44, 95` **`[SENSITIVE: Confirmation Required]`**
  - `expense_categories` (5): `45, 46, 47, 48, 96`
  - `expenses` (5): `49, 50, 51, 52, 97`
  - `setting` (2): `53, 98` **`[SENSITIVE: Confirmation Required]`**
  - `dashboard` (2): `54, 99`
  - `pos_screen` (2): `55, 100`
  - `purchase` (5): `56, 57, 58, 59, 101`
  - `sale` (5): `60, 61, 62, 63, 102`
  - `purchase_return` (5): `64, 65, 66, 67, 103`
  - `sale_return` (5): `68, 69, 70, 71, 104`
  - `reports` (2): `73, 106` **`[SENSITIVE: P&L / Cost / Valuation / Export]`** (+ all 8 granular report perms post-P0)
  - `quotations` (5): `74, 75, 76, 77, 107`
  - `variations` (5): `80, 81, 82, 83, 111`
- **Excluded by Default (Opt-In Only with `[SENSITIVE]` Warning, 6 IDs):**
  - `email_templates`: `72 (edit_email_templates)`, `105 (manage_email_templates)`
  - `sms_templates`: `78 (edit_sms_templates)`, `108 (manage_sms_templates)`
  - `sms_apis`: `79 (edit_sms_apis)`, `109 (manage_sms_apis)` *(holds external SMS gateway API credentials/keys)*

---

### 3.2 Template B: Manager (`manager`) — Genuinely Least-Privilege
**Purpose:** Supervise store inventory, purchasing, sales, returns, adjustments, transfers, quotations, and non-financial operational performance without destructive delete, price override, cost/P&L exposure, or user/role/setting administration.

**P0 Route Prerequisite Gate:** Must NOT receive `manage_*` on `brands`, `product_categories`, `variations`, `quotations`, `expenses`, `expense_categories`, `customers`, `dashboard`, `pos_screen`, or `reports`! P0 splits those route groups to honor `view_*`/`create_*`/`edit_*` first.

- **Exact Included Permissions (48 existing IDs + 2 post-P0 report IDs = 50):**
  - `adjustments` (3): `1 (create_adjustments), 2 (edit_adjustments), 3 (view_adjustments)` — *excludes `4, 84`*
  - `transfers` (3): `5 (create_transfers), 6 (edit_transfers), 7 (view_transfers)` — *excludes `8, 85`*
  - `brands` (3): `13 (create_brands), 14 (edit_brands), 15 (view_brands)` *(P0 split req.)* — *excludes `16, 87`*
  - `warehouses` (1): `19 (view_warehouses)` — *excludes `17, 18, 20, 89`*
  - `units` (3): `21 (create_units), 22 (edit_units), 23 (view_units)` — *excludes `24, 90`*
  - `product_categories` (3): `25 (create_product_categories), 26 (edit_product_categories), 27 (view_product_categories)` *(P0 split req.)* — *excludes `28, 91`*
  - `products` (3): `29 (create_products), 30 (edit_products), 31 (view_products)` — *excludes `32, 92` (prevents delete, cost view, price override)*
  - `suppliers` (3): `33 (create_suppliers), 34 (edit_suppliers), 35 (view_suppliers)` — *excludes `36, 93`*
  - `customers` (3): `37 (create_customers), 38 (edit_customers), 39 (view_customers)` *(P0 split req.)* — *excludes `40, 94`*
  - `expense_categories` (1): `47 (view_expense_categories)` — *excludes `45, 46, 48, 96`*
  - `expenses` (2): `49 (create_expenses), 51 (view_expenses)` *(P0 split req.)* — *excludes `50 (edit_expenses — Account Owner opt-in only)`, `52 (delete_expenses)`, `97 (manage_expenses)`*
  - `dashboard` (1): `54 (view_dashboard)` *(P0 route `view_dashboard` req.; profit chart stays hidden)* — *excludes `99`*
  - `pos_screen` (1): `55 (view_pos_screen)` *(P0 route `view_pos_screen` req.)* — *excludes `100`*
  - `purchase` (3): `56 (create_purchase), 57 (edit_purchase), 58 (view_purchase)` — *excludes `59, 101` (blocks `Product::canViewProductCost()`)*
  - `sale` (3): `60 (create_sale), 61 (edit_sale), 62 (view_sale)` — *excludes `63, 102`*
  - `purchase_return` (3): `64 (create_purchase_return), 65 (edit_purchase_return), 66 (view_purchase_return)` — *excludes `67, 103`*
  - `sale_return` (3): `68 (create_sale_return), 69 (edit_sale_return), 70 (view_sale_return)` — *excludes `71, 104`*
  - `quotations` (3): `74 (create_quotations), 75 (edit_quotations), 76 (view_quotations)` *(P0 split req.)* — *excludes `77, 107`*
  - `variations` (3): `80 (create_variations), 81 (edit_variations), 82 (view_variations)` *(P0 split req.)* — *excludes `83, 111`*
  - **Post-P0 Granular Reports (2):** `view_operational_reports`, `view_sales_reports` — *strictly excludes `edit_reports` (73), `manage_reports` (106), P&L, cost/margin, stock/warehouse valuations, user/customer sensitive reports, and bulk exports.*
- **Verification of All 8 Mandated Review Modules (`§2E`):**
  `manage_products`, `manage_product_categories`, `manage_brands`, `manage_variations`, `manage_quotations`, `manage_expenses`, `manage_reports`, and `manage_purchase` are **ALL EXCLUDED** from `Manager`.

---

### 3.3 Template C: POS Operator (`pos_operator`)
**Purpose:** Daily POS checkout, barcode scanning, customer selection / quick walk-in add, sales & payment capture, hold carts, and own cash-register shift entry/close.

**P0 Route Prerequisite Gate:** Must NOT receive `manage_pos_screen` (`100`) because `routes/api.php:557` currently opens all reports + `stock-valuation` + `custom-reports` + `import-jobs` to `manage_pos_screen`, and `routes/api.php:364` opens `PUT /sales` + `DELETE /sales/{id}/payment` to `manage_pos_screen`. P0 updates frontline POS endpoints (`holds` read/create, `register-entry`, `register-close`, `get-register-details`, `products/by-barcode`) to accept `view_pos_screen` (`55`) and splits `POST /api/customers` to `create_customers` (`37`).

- **Exact Included Permissions (8 existing IDs):**
  - `19` (`view_warehouses`) — Select POS warehouse
  - `23` (`view_units`) — Unit labels on POS catalog
  - `31` (`view_products`) — Product search & lookup (`cost` stripped, price override disabled)
  - `37` (`create_customers`) — Quick walk-in customer add at POS *(P0 split req.)*
  - `39` (`view_customers`) — Customer dropdown selection
  - `55` (`view_pos_screen`) — POS terminal, barcode scan, holds, own shift register *(P0 route update req.)*
  - `60` (`create_sale`) — Checkout sale creation & payment capture
  - `62` (`view_sale`) — Own/recent POS receipt lookup & reprint
- **Explicitly Excluded:** All `manage_*` (0/26), all `delete_*` (0/19), all `edit_*` (0/24), `dashboard`, `reports`, `stock-valuation`, `warehouse-inventory-valuation`, `profit-loss-report`, `users`, `roles`, `setting`, `purchase`, `suppliers`, `adjustments`, `transfers`, `expenses`, `quotations`, `email/sms`.

---

## 4. API Endpoint Authorization Matrix (Target P0/P1 State)

| Route Group (`routes/api.php` / `sadmin.php`) | Auth / Scope | Required Permission(s) | Subscription Gate | Current Vulnerability Fixed in P0/P1 |
|---|---|---|---|---|
| `POST /api/login`, `register`, `forgot-password`, `reset-password` | Public (`throttle`) | None (`register` creates `Role::ADMIN`) | None | `AuthController::login` uses deterministic `RoleResolutionService` |
| `GET /api/config`, `edit-profile`, `update-profile`, `change-password`, `notifications*` | `auth:sanctum, verified, active_user` | Authenticated active user (returns `role_status` & `permissions`) | `check_subscription` (on `config`) | Fixes `'tenant'` scope hiding multi-store role on refresh/store-switch |
| `POST /api/change-store/{store}`, `stores*` | `auth:sanctum, active_user, check_subscription` | Store owner (`stores.user_id`) or `UserStore` membership + valid active role for target store | `check_subscription` | Rejects store switch (`403`) if target store has no active role for staff |
| `GET /api/roles/assignable` | `auth + check_subscription + active_role` | `create_users\|edit_users\|manage_users` (or `Role::ADMIN`) | None *(returns presets on basic plan, owner roles on advanced plan)* | Resolves lower-tier role-first provisioning deadlock without bypassing `roles_permission` |
| `GET /api/roles`, `GET /api/roles/{role}`, `GET /api/role-templates` | `auth + check_subscription + active_role` | `view_roles\|manage_roles` | `plan_feature:roles_permission` | Enforces owner/store scope; hides `superadmin`/`admin` |
| `POST /api/roles`, `PUT/PATCH /api/roles/{role}`, `POST /api/roles/{role}/duplicate`, `PATCH /api/roles/{role}/status`, `POST /api/roles/{role}/reassign`, `DELETE /api/roles/{role}` | `auth + check_subscription + active_role` | `create_roles\|manage_roles` / `edit_roles\|manage_roles` / `delete_roles\|manage_roles` | `plan_feature:roles_permission` | Flat `permissions` validation + creator ceiling + immediate token revocation |
| `GET /api/users`, `GET /api/users/{user}` | `auth + check_subscription + active_role` | `view_users\|manage_users` | `check_subscription` | Removes `manage_reports` from `/api/users` |
| `POST /api/users`, `PUT/PATCH/POST /api/users/{user}`, `users/status/{id}`, `change-user-password`, `DELETE /api/users/{id}` | `auth + check_subscription + active_role` | `create_users\|manage_users` / `edit_users\|manage_users` / `delete_users\|manage_users` | `check_subscription` + `SubscriptionQuotaService` | Enforces mandatory active `role_id`, store match, creator role ceiling, transaction |
| `brands`, `product-categories`, `variations`, `quotations`, `expenses`, `expense-categories`, `customers` | `auth + check_subscription + active_role` | Granular per HTTP method (`view_*` read, `create_*` POST, `edit_*` PUT/PATCH, `delete_*` DELETE, `manage_*` full) — specifically `expenses`: `GET` -> `view_expenses\|manage_expenses\|view_operational_reports\|manage_reports`; `POST` -> `create_expenses\|manage_expenses`; `PUT/PATCH` -> `edit_expenses\|manage_expenses`; `DELETE` -> `delete_expenses\|manage_expenses` | `inventory_management` / `pos_management` / none (`expenses`) | Eliminates `manage_*`-only routes and ensures Manager default (`view_expenses` + `create_expenses`) cannot edit or delete expenses |
| `GET /api/products*`, `products/by-barcode`, `products/generate-barcode` | `auth + check_subscription + active_role` | `view_products\|manage_products\|view_pos_screen\|manage_pos_screen\|...`; generate-barcode: `create_products\|edit_products\|manage_products` | `check_subscription` | `Product::canViewProductCost()` strips `product_cost` for Manager & POS |
| `POST /api/sales`, `capture-payment`, `GET /api/sales*` | `auth + check_subscription + active_role` | Store: `create_sale\|manage_sale\|view_pos_screen\|manage_pos_screen`; Read: `view_sale\|manage_sale\|view_pos_screen\|manage_pos_screen\|view_sales_reports\|manage_reports`; Edit/Delete payment: `edit_sale\|manage_sale` (NOT `pos_screen`!) | `pos_management` | Removes `manage_pos_screen` from sale edit & payment deletion; blocks price override for Manager/POS |
| `holds*`, `register-entry`, `register-close`, `get-register-details` | `auth + check_subscription + active_role` | `view_pos_screen\|manage_pos_screen\|manage_sale` (`register-details/{otherUser}` restricted to `manage_pos_screen\|manage_sale\|view_sales_reports\|ADMIN`) | `pos_management` | POS Operator uses own register cleanly with `view_pos_screen` |
| `register-report` | `auth + check_subscription + active_role` | `view_sales_reports\|manage_reports` (NOT `manage_pos_screen`!) | `reports` | Blocks POS Operator from store-wide register reports |
| `dashboard/*` | `auth + check_subscription + active_role` | `view_dashboard\|manage_dashboard` (`canViewProfitMetrics()` gates profitability chart/KPIs to `view_profit_loss_reports\|manage_reports\|ADMIN`) | `check_subscription` | Manager gets dashboard view without profit/margin figures |
| Operational & Sales Reports (`warehouse-report`, `stock-report`, `stock-movements`, `stock-alerts`, `top-selling`, `get-sale-product-report`, `today-sales-overall-report`) | `auth + check_subscription + active_role` | `view_operational_reports\|view_sales_reports\|manage_reports` *(note: `today-sales-overall-report` / POS cashier shift summary redacted if POS endpoint separated)* | `reports` | Strips `manage_pos_screen` & `manage_dashboard`; redacts cost fields |
| Profit/Loss & Cost/Valuation Reports (`profit-loss-report`, `stock-valuation`, `warehouse-inventory-valuation`, `get-purchase-product-report`) | `auth + check_subscription + active_role` | `view_profit_loss_reports` / `view_stock_valuation_reports` / `view_warehouse_valuation_reports` / `view_cost_margin_reports` / `manage_reports` | `reports` | Closes `ManageStockAPIController::stockValuation()` exposure to `manage_pos_screen` |
| `custom-reports/*`, `reports/preview`, `reports/export`, `*-report-excel` | `auth + check_subscription + active_role` | `export_custom_reports\|manage_reports` | `reports` | Closes `manage_pos_screen`/`manage_dashboard` bypass on bulk data exports |
| `import-jobs/*` | `auth + check_subscription + active_role` | Module-specific permission via `ImportModuleRegistry` (`create_products`, etc. — remove `manage_reports`/`manage_pos_screen` fallback) | Module plan feature | Prevents report/POS users from running bulk imports |
| `settings*`, `taxes*`, `payment-methods*`, `store-backups*`, `form-field-settings*` | `auth + check_subscription + active_role` | `manage_setting\|edit_setting` (`store-backups` & `form-field-settings` explicit `ADMIN\|manage_setting`) | `check_subscription` (`pos_management` for POS settings) | Protects `store-backups` (currently unguarded by permission middleware!) |
| `/sadmin/*` (`AdminAPIController`, `plans`, `subscriptions`, etc.) | `auth:sanctum, active_user, role:superadmin` | `Role::SUPER_ADMIN` | Platform | Strictly unreachable by Store Admin / Account Owner / Staff |
