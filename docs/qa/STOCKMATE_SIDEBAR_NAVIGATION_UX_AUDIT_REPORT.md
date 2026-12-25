# STOCKMATE — COMPLETE SIDEBAR & NAVIGATION UX AUDIT REPORT

**Audit Mode:** READ-ONLY AUDIT (No Implementation)  
**Verified Release Commit:** `54fe961be8fef291388567d2129a595b4fdf7956`  
**Repository:** `/Users/macminim4/Projects/StockMate`  
**Production Reference:** `https://pos.ddgbd.com`  
**Audit Date:** 2026-12-25  

---

## 1. Executive Summary

StockMate currently implements **seven distinct navigation surfaces** across two separate React SPA shells (`AdminApp` for `/user/*` store/tenant users and `SuperAdminApp` for `/admin/*` platform operators), orchestrated by `MasterLayout` (`resources/pos/src/components/MasterLayout.js`) and configured primarily in `resources/pos/src/config/asideConfig.js`.

While the visual shell (`stockmate-theme.css`, `ActiveStoreIndicator.css`, `ModuleSecondaryNav.css`) establishes a clean `265px` / `80px` sticky sidebar, independent scroll container, responsive mobile drawer, and topbar `QuickJumpSearch` (`⌘K`), the **information architecture, route-to-menu synchronization, RBAC parity, and label consistency** have drifted significantly as new modules were added (`DashboardPreferences`, `DashboardCustomization`, `FormFieldSetting`, `PosDisplayOrder`, `LifecycleAuditViewer`, `ImportWizardPage`, `CustomReportBuilderPage`, `CustomExportPage`, `SubscriptionPortal`, `ModuleRegistry`, `FeaturesRegistry`, `TenantEntitlements`).

### Key Findings at a Glance

| Severity / Classification | Count | Headline Findings |
|---|---:|---|
| **Must Fix** | 8 | Dead/cross-shell links (`Auth Settings` and `Trial Settings` inside `userMenu` pointing to `/admin/*`); expired Store Owner redirect in `App.js` routing to legacy `/user/manage-subscription/upgrade` instead of unified `/user/manage-subscription/portal`; `DashboardPreferences` gated by `MANAGE_SETTING` in sidebar/secondary nav while open to all users in `routes.js` and Header Profile dropdown; `Import Wizard` misplaced under `Reports`; raw DOM click listener leak and hardcoded `"reports"` search exception in `asideMenu.js`; `payment-methods` backend mutation gated by `manage_setting` while UI hides behind `adminOnly: true`; `SettingsSecondaryNav` and `AsideTopSubMenuItem` colliding on `/user/dashboard-preferences` and `/user/dashboard-customization`. |
| **High Priority** | 10 | 22 top-level `userMenu` entries with broken visual grouping (`Platform Overview` bleeds into Products/Sales/Purchases; `Platform Configuration` stops before Store/Payment Methods/Subscription); 7 orphaned report routes (including Profit & Loss, Register Report, Suppliers/Customers/Best Customers Reports, Top Selling, Product Quantity Alerts) absent from sidebar and `ReportsSecondaryNav`; `FormFieldSetting`, `Lifecycle & Approvals`, `Dual Screen Settings`, `Payment Methods` absent from `SettingsSecondaryNav`; redundant 10-card `SettingsDashboardCards` on `/user/settings` right beneath `SettingsSecondaryNav`; `adminMenu` has 19 flat items with 9 Front CMS pages crammed into `AsideTopSubMenuItem` topbar; `SystemBackupController` & `PaymentOperationsAPIController` exist on backend with no Super Admin UI navigation; inconsistent `admin/settings` split (`Auth`/`Trial` in sidebar + `SettingSidebar`, `Payment`/`Mail` only in `SettingSidebar`). |
| **Optional Improvement** | 6 | Label/typo cleanups (`Peoples` / `pepole.title`, `Warehouse` singular, `Purchases Returns`, `POS settings`, `Why choose us!`, `Step` singular, hardcoded non-i18n strings); POS `HeaderAllButton` permission mapping cleanup; `QuickJumpSearch` indexing of settings sub-pages & synonyms; Super Admin `+` Quick Create menu expansion; removal/deprecation of unused `components/manage-subscription/index.jsx`; keyboard arrow/escape support on sidebar groups and mobile drawer focus trap. |
| **Keep As Is** | 5 | `265px` / `80px` sticky sidebar geometry & independent scroll (`stockmate-theme.css`); `ReportsSecondaryNav` core 4 reports + warehouse/date/refresh bar; `SettingsSecondaryNav` retained core settings links; unified `SubscriptionPortal` architecture; backend `PlanFeatureService` + `CheckPlanFeature` + `EntitlementResolverService` enforcement. |

---

## 2. Identification of All Navigation Systems

| # | Navigation System | Source File(s) | Scope / Audience | Behavior & Notes |
|---|---|---|---|---|
| 1 | **Primary Left Sidebar** (`AsideDefault` -> `AsideMenu`) | `resources/pos/src/components/sidebar/asideDefault.js`, `asideMenu.js`, `resources/pos/src/config/asideConfig.js` | Super Admin (`adminMenu`) and Store Owner / Staff (`userMenu` filtered by `prepareUserMenuRoutes`) | `react-pro-sidebar` (`265px` expanded / `80px` collapsed on `>=1200px`). Includes logo, collapse button, Store Switcher (`userMenu` only), sidebar filter search input, collapsible section headers (`group`), single links, and 1-level `SubMenu` accordions. |
| 2 | **Mobile Navigation Drawer** | `resources/pos/src/components/MasterLayout.js`, `asideMenu.js`, `resources/pos/src/assets/css/stockmate-theme.css` (L1622–1683) | All authenticated desktop `<1200px` / tablet / mobile users | Same `ProSidebar` transformed off-canvas (`translateX(-105%)` -> `0` via `.open-menu`), triggered by hamburger button in `MasterLayout.js` (`d-xl-none`), closed via `.sm-sidebar-mobile-close`, backdrop `.bg-overlay`, or `location.pathname` change. |
| 3 | **Top Header Utility & Context Bar** (`Header`, `ActiveStoreIndicator`, `QuickJumpSearch`, `NotificationBellDropdown`) | `resources/pos/src/components/header/Header.js`, `ActiveStoreIndicator.jsx`, `QuickJumpSearch.jsx`, `components/notifications/NotificationBellDropdown.js` | All authenticated users (`ActiveStoreIndicator` & `POS` button hidden for Super Admin) | Sticky (`68px` min-height). Contains `QuickJumpSearch` (`⌘K`/`Ctrl+K`), Date/Time, `POS` launch/register-entry button, Fullscreen toggle, Notification Bell dropdown (links to `/user/notifications` & `/user/notification-settings` or `/admin/*`), and User Profile dropdown (`Profile`, `Dashboard Preferences`, `Change Password`, `Change Language`, `Manage Subscriptions` [owner only], `Logout`). |
| 4 | **Top Horizontal Context Sub-Bar** (`AsideTopSubMenuItem`) | `resources/pos/src/components/sidebar/asideTopSubMenuItem.js` | All authenticated users (hidden on `pos` fullscreen; partially suppressed for 8 settings/report prefixes) | Houses the `+` Quick Create dropdown (`Store`, `Sales`, `Purchase`, `Customer`, `Supplier`, `Product`, `Expense` for store users; `Store` only for Super Admin) AND renders horizontal nav tabs from `mainItems.items[]` or active `subMenu[]`. For Super Admin `/admin/front-cms/*`, renders a 9-tab horizontal bar with responsive `More` dropdown and mobile `d-lg-none` dropdown. |
| 5 | **Reports Secondary Nav** (`ReportsSecondaryNav`) | `resources/pos/src/components/navigation/ReportsSecondaryNav.jsx`, `ModuleSecondaryNav.css` | Store Owner & Staff on `/user/report*` routes with report permissions | Rendered by `MasterLayout` (`isReportRoute`). Houses Store-wide Warehouse selector (`useSelectedWarehouse`), 4 hardcoded report pills (`Warehouse Reports`, `Sale Reports`, `Stock Reports`, `Purchase Reports`), Date Range quick dropdown, and Refresh button. |
| 6 | **Settings Secondary Nav & Settings Cards** (`SettingsSecondaryNav`, `SettingsDashboardCards`) | `resources/pos/src/components/navigation/SettingsSecondaryNav.jsx`, `resources/pos/src/components/settings/SettingsDashboardCards.jsx` | Store Owner & Staff with `MANAGE_SETTING` (or `ROLES.ADMIN`) on 9 settings routes | `SettingsSecondaryNav` renders 9 pills above content. `SettingsDashboardCards` renders 10 large cards inside `/user/settings` (`Settings.js`) duplicating the same destinations plus `Form Field Settings`. |
| 7 | **Internal Module Sub-Sidebars & POS Workspace Nav** | `AdminSettings/SettingSidebar.jsx`, `front-cms/pages/PagesSidebar.jsx`, `frontend/components/header/PosHeader.js`, `HeaderAllButton.js` | Super Admin Settings/CMS Pages; Cashiers/Staff inside `/user/pos` | `SettingSidebar`: 5 vertical/horizontal tabs (`General`, `Trial Settings`, `Auth & Security`, `Payment Settings`, `Mail Settings`). `PagesSidebar`: 3 legal CMS tabs (`Terms`, `Privacy`, `Refund`). `PosHeader` + `HeaderAllButton`: standalone full-screen POS bar (`StoreSwitcher`, `CustomerDropdown`, `WarehouseDropDown`, `Customer Display` popup, `Hold List`, `Recent Sales`, `Register Details`/`Close Register`, `Fullscreen`, `Calculator`, `Close POS`/`Logout`). |

### Shared Components & Duplicated Navigation Implementations

1. **Duplicate Store Switchers:** `asideMenu.js` (L286–358) renders a Store Switcher inside the sidebar header AND `ActiveStoreIndicator.jsx` renders a second Store Switcher in the top navbar (`MasterLayout.js` L182). Both dispatch `changeStore(...)` from `storeAction.js` on the same `stores` Redux state.
2. **Triple Settings Navigation:** Store configuration items are simultaneously rendered in (a) `userMenu` `settings` submenu (`asideConfig.js`), (b) `SettingsSecondaryNav.jsx` (sticky secondary bar), and (c) `SettingsDashboardCards.jsx` (10-card grid at the top of `/user/settings`), with **three different item sets** (11 vs 9 vs 10 items).
3. **Dual Super Admin Settings Navigation:** `Auth Settings` and `Trial Settings` appear both as top-level items in `adminMenu` (`asideConfig.js`) AND inside `AdminSettings/SettingSidebar.jsx`, while `Payment Settings` and `Mail Settings` appear ONLY in `SettingSidebar.jsx` (listed only as `subTitles` in `adminMenu` for active-state highlighting).
4. **Dual Quick-Jump / Search Systems:** `asideMenu.js` has a sidebar filter input (`#search`) using DOM manipulation, while `Header.js` has `QuickJumpSearch.jsx` (`⌘K`) parsing `asideConfig` via `extractAuthorizedQuickJumpItems`.
5. **Dual Subscription Navigation:** `userMenu` has `Subscription` (`/user/manage-subscription/portal`) AND `Header.js` Profile dropdown has `Manage Subscriptions` (`/user/manage-subscription/portal`), while `GlobalSubscriptionBanner.jsx` also links there—good convergence—EXCEPT `App.js` L122 still redirects expired owners to legacy `/user/manage-subscription/upgrade`.

---

## 3. Complete Current Sidebar & Navigation Inventory

### 3A. Store Owner / Staff Sidebar (`userMenu` in `resources/pos/src/config/asideConfig.js`)

> **Legend:** `Status`: Active / Buggy / Misplaced / Dead / Hidden. `Opens`: Page / Submenu / Popup.

| # | Current Label (`en.json` / Literal) | Parent Menu (`group`) | Submenu Label | Route / URL | Component (`routes.js`) | Actual Business Functionality | Required Permissions (`asideConfig.js` / `routes.js`) | Required Plan Feature (`planFeature` / `featureKey`) | Roles Allowed | Status & Opens |
|---|---|---|---|---|---|---|---|---|---|---|
| 1 | `Dashboard` (`dashboard.title`) | *(Top)* (`Platform Overview`) | — | `/user/dashboard` | `Dashboard` (`components/dashboard/Dashboard.js`) | Store KPI summary cards, profitability chart, weekly sales/purchases, top products/customers, stock alerts, dynamic promo banners/categories. | `view_dashboard` \| `manage_dashboard` | None (Core) | Any active role with permission | Active — Page |
| 2 | `Notifications` (`notifications.title`) | *(Top)* (`Platform Overview`) | — | `/user/notifications` (path match: `/user/notification-settings`) | `NotificationsPage` / `NotificationSettingsPage` | In-app notification inbox, mark read/clear, unread badge sync, per-category notification preferences. | `""` (All active-role users) | None | All active-role non-SuperAdmin users | Active — Page (also in Header Bell) |
| 3 | `Products` (`products.title`) | `Products` (no `group` — bleeds under `Platform Overview`) | `Products` | `/user/products` | `Product` (`components/product/Product.js`) | Main/variable product catalog, quick pricing, stock levels, import/export Excel, archive/restore. | `view_products` \| `create_products` \| `edit_products` \| `delete_products` \| `manage_products` | `inventory_management` | Owner, Admin, Manager, POS Operator (view), Inventory Staff, Accountant | Active — Submenu -> Page |
| 4 | `Products` | `Products` | `Product Categories` | `/user/product-categories` | `ProductCategory` (+ `:categoryId/products`) | Product category CRUD, image thumbnails, drill-down to category products. | `view_product_categories` \| `create_*` \| `edit_*` \| `delete_*` \| `manage_*` | `inventory_management` | Owner, Admin, Manager, Inventory Staff | Active — Page |
| 5 | `Products` | `Products` | `Variations` | `/user/variations` | `Variation` | Product variation attributes & types (e.g., Size, Color, Pack) used by variable products. | `view_variations` \| `create_*` \| `edit_*` \| `delete_*` \| `manage_*` | `inventory_management` | Owner, Admin, Manager, Inventory Staff | Active — Page |
| 6 | `Products` | `Products` | `Brands` | `/user/brands` | `Brands` | Brand catalog CRUD and logo management. | `view_brands` \| `create_*` \| `edit_*` \| `delete_*` \| `manage_*` | `inventory_management` | Owner, Admin, Manager, Inventory Staff | Active — Page |
| 7 | `Products` | `Products` | `Units` | `/user/units` | `Units` | Measurement/sale/purchase units linked to base units. | `view_units` \| `create_*` \| `edit_*` \| `delete_*` \| `manage_*` | `inventory_management` | Owner, Admin, Manager, Inventory Staff | Active — Page |
| 8 | `Products` | `Products` | `Base Units` | `/user/base-units` | `BaseUnits` | Base unit definitions (e.g., Piece, Kilogram, Meter). | `view_units` \| `create_*` \| `edit_*` \| `delete_*` \| `manage_*` | `inventory_management` | Owner, Admin, Manager, Inventory Staff | Active — Page |
| 9 | `Products` | `Products` | `Print Barcode` | `/user/print/barcode` | `PrintBarcode` | Barcode label generator & sheet printer for products/warehouses. | `create_products` \| `edit_products` \| `manage_products` | `inventory_management` | Owner, Admin, Manager, Inventory Staff | Active — Page |
| 10 | `Adjustments` (`adjustments.title`) | *(Top)* (no `group`) | — | `/user/adjustments` | `Adjustments` | Manual stock additions/subtractions per warehouse with audit trail. | `view_adjustments` \| `create_*` \| `edit_*` \| `delete_*` \| `manage_*` | `adjustments` | Owner, Admin, Manager, Inventory Staff | Active — Page |
| 11 | `Quotations` (`quotations.title`) | *(Top)* (no `group`) | — | `/user/quotations` | `Quotations` | Customer price quotes, PDF generation, and one-click conversion to Sale (`/user/quotations/Create_sale/:id`). | `view_quotations` \| `create_*` \| `edit_*` \| `delete_*` \| `manage_quotation` | `pos_management` | Owner, Admin, Manager, Accountant (view) | Active — Page |
| 12 | `Purchases` (`purchases.title`) | `Purchases` (no `group`) | `Purchases` | `/user/purchases` | `Purchases` | Supplier purchase orders, receiving stock, PDF export, lifecycle void/reverse. | `view_purchases` \| `create_*` \| `edit_*` \| `delete_*` \| `manage_purchase` | `inventory_management` | Owner, Admin, Manager, Inventory Staff, Accountant (view) | Active — Submenu -> Page |
| 13 | `Purchases` | `Purchases` | `Purchases Returns` | `/user/purchase-return` | `PurchaseReturn` | Returning purchased stock back to suppliers and adjusting payable/inventory. | `view_purchase_return` \| `create_*` \| `edit_*` \| `delete_*` \| `manage_*` | `inventory_management` | Owner, Admin, Manager, Inventory Staff, Accountant (view) | Active (awkward label) — Page |
| 14 | `Sales` (`sales.title`) | `Sales` (no `group`) | `Sales` | `/user/sales` | `Sales` | Sales ledger, invoice details, payment capture, PDF download, lifecycle void/reverse. | `view_sales` \| `create_*` \| `edit_*` \| `delete_*` \| `manage_sale` | `pos_management` | Owner, Admin, Manager, POS Operator, Accountant (view) | Active — Submenu -> Page |
| 15 | `Sales` | `Sales` | `Sales Returns` | `/user/sale-return` | `SaleReturn` | Customer sales returns and refunds, stock restoration. | `view_sale_return` \| `create_*` \| `edit_*` \| `delete_*` \| `manage_*` | `pos_management` | Owner, Admin, Manager, POS Operator, Accountant (view) | Active — Page |
| 16 | `Transfers` (`transfers.title`) | *(Top)* (no `group`) | — | `/user/transfers` | `Transfers` | Inter-warehouse stock transfers (`From Warehouse` -> `To Warehouse`). | `view_transfers` \| `create_*` \| `edit_*` \| `delete_*` \| `manage_transfers` | `inventory_management` | Owner, Admin, Manager, Inventory Staff | Active — Page |
| 17 | `Expenses` (`expenses.title`) | `Expenses` (no `group`) | `Expenses` | `/user/expenses` | `Expenses` | Operational expense recording by category and warehouse. | `view_expenses` \| `create_*` \| `edit_*` \| `delete_*` \| `manage_expenses` | None | Owner, Admin, Manager, Accountant | Active — Submenu -> Page |
| 18 | `Expenses` | `Expenses` | `Expense Categories` | `/user/expense-categories` | `ExpenseCategory` | Expense category taxonomy CRUD. | `view_expense_categories` \| `create_*` \| `edit_*` \| `delete_*` \| `manage_*` | None | Owner, Admin, Accountant | Active — Page |
| 19 | `Peoples` (`pepole.title`) | `Peoples` (no `group`) | `Suppliers` | `/user/suppliers` | `Suppliers` (+ `suppliers/:id/ledger`) | Supplier directory, opening balance, supplier ledger, payments & credit application. | `view_suppliers` \| `create_*` \| `edit_*` \| `delete_*` \| `manage_*` | `inventory_management` | Owner, Admin, Manager, Inventory Staff (view), Accountant (view) | Active (typos/bad label) — Submenu -> Page |
| 20 | `Peoples` | `Peoples` | `Customers` | `/user/customers` | `Customers` | Customer directory, contact details, import customers. | `view_customers` \| `create_*` \| `edit_*` \| `delete_*` \| `manage_*` | `pos_management` | Owner, Admin, Manager, POS Operator, Accountant (view) | Active — Page |
| 21 | `Peoples` | `Peoples` | `Users` | `/user/users` | `User` | Store staff user CRUD, role assignment, store assignment, status toggle, password change. | `view_users` \| `create_*` \| `edit_*` \| `delete_*` \| `manage_user` | None | Owner, Admin (or staff with `*_users`) | Active — Page |
| 22 | `Roles/Permissions` (`roles.permissions.title`) | *(Top)* (no `group`) | — | `/user/roles` | `Role` | Custom role creation/cloning, predefined templates viewer, grouped permission matrix. | `view_roles` \| `create_*` \| `edit_*` \| `delete_*` \| `manage_roles` | `roles_permission` | Owner, Admin | Active — Page |
| 23 | `Warehouse` (`warehouse.title`) | *(Top)* (no `group`) | — | `/user/warehouses` (`items` bug: `/user/warehouse`) | `Warehouses` (+ `WarehouseDetail`) | Warehouse CRUD, active status toggle, warehouse stock overview. | `view_warehouses` \| `create_*` \| `edit_*` \| `delete_*` \| `manage_warehouses` | `inventory_management` | Owner, Admin, Manager (view), Inventory Staff (view), Accountant (view) | Active (singular label + `items.to` typo) — Page |
| 24 | `Reports` (`reports.title`) | `Reports` (no `group`) | `Warehouse Reports` | `/user/report/report-warehouse` | `WarehouseReport` | Warehouse-level inventory valuation, sales/purchases/returns/expenses tabs. | `view_operational_reports` \| `manage_reports` | `reports` | Owner, Admin, Manager, Inventory Staff, Accountant | Active — Submenu -> Page |
| 25 | `Reports` | `Reports` | `Sale Reports` | `/user/report/report-sale` | `SaleReport` | Sales analytics, summary KPIs, customer/warehouse filters, Excel export. | `view_sales_reports` \| `manage_reports` | `reports` | Owner, Admin, Manager, Accountant | Active — Page |
| 26 | `Reports` | `Reports` | `Stock Reports` | `/user/report/report-stock` | `StockReport` (+ `report-detail-stock/:id`) | Current product stock levels by warehouse and per-product stock movement detail. | `view_operational_reports` \| `manage_reports` | `reports` | Owner, Admin, Manager, Inventory Staff, Accountant | Active — Page |
| 27 | `Reports` | `Reports` | `Purchase Reports` | `/user/report/report-purchase` | `PurchaseReport` | Purchase order & cost report by warehouse and date range. | `view_cost_margin_reports` \| `manage_purchase` \| `manage_reports` | `reports` | Owner, Admin, Accountant | Active — Page |
| 28 | `Reports` | `Reports` | `Custom Report Builder` | `/user/report/custom-builder` | `CustomReportBuilderPage` | Dynamic multi-module report builder with aggregations, metrics, saved templates, and preview. | `export_custom_reports` \| `manage_reports` | `reports` | Owner, Admin, Accountant | Active — Page |
| 29 | `Reports` | `Reports` | `Custom Data Export` | `/user/report/custom-export` | `CustomExportPage` | Filtered CSV/Excel/PDF data exporter & scheduled export jobs. | `export_custom_reports` \| `manage_reports` | `reports` | Owner, Admin, Accountant | Active — Page |
| 30 | `Reports` | `Reports` | `Import Wizard` | `/user/import-wizard` | `ImportWizardPage` | Bulk CSV/Excel data import wizard (products, categories, brands, units, customers, suppliers, warehouses, adjustments, transfers, purchases, sales, expenses) with preview, reconcile, rollback. | 19 module `create_*`/`manage_*` permissions | None (`planFeature` omitted) | Owner, Admin, authorized staff | **Misplaced** (Data operation, not a Report) — Page |
| 31 | `Templates` (`template.title`) | `Templates` (no `group`) | `Email Templates` | `/user/email-templates` | `EmailTemplates` | Transactional email subject/body templates & active status toggles. | `edit_email_templates` \| `manage_email_templates` | `emails_support` | Owner, Admin | Active — Submenu -> Page |
| 32 | `Templates` | `Templates` | `SMS Templates` | `/user/sms-templates` | `SmsTemplates` | Transactional SMS body templates & active status toggles. | `edit_sms_templates` \| `manage_sms_templates` | `sms_support` | Owner, Admin | Active — Page |
| 33 | `Templates` | `Templates` | `SMS API` | `/user/sms-api` | `SmsApi` | Outbound SMS gateway URL, mobile/message payload keys, and active toggle. | `edit_sms_apis` \| `manage_sms_api` | `sms_support` | Owner, Admin | Active (gateway config inside Templates) — Page |
| 34 | `POS` (`header.pos.title`) | *(Hidden from Sidebar)* | — | `/user/pos` | `PosMainPage` | Fullscreen POS terminal (`class: "d-none"` + filtered out in `asideMenu.js` L495, surfaced via Header `POS` button and `QuickJumpSearch`). | `view_pos_screen` \| `manage_pos_screen` | `pos_management` | Owner, Admin, Manager, POS Operator | Active — Header Button / QuickJump |
| 35 | `Auth Settings` (literal) | *(Top)* (`Platform Configuration`) | — | `/admin/auth-settings` | `AuthSettings` (**in `adminRoutes.js` only!**) | Platform-wide auth & email verification settings (Super Admin only). | `manage_setting` | `auth_settings` (usually `false` for tenants) | **Dead/Broken for Store users** (`SuperAdminApp` redirects non-superadmin to `/login`) | **Buggy / Dead Cross-Shell Entry** |
| 36 | `Trial Settings` (literal) | *(Top)* (`Platform Configuration`) | — | `/admin/trial-settings` | `TrialSettings` (**in `adminRoutes.js` only!**) | Platform-wide trial rules (Super Admin only). | `manage_setting` | `trial_settings` + `superAdminOnly: true` | None inside `userMenu` (always filtered out) | **Dead Code in `userMenu`** |
| 37 | `Settings` (`settings.title`) | `Settings` (`Platform Configuration`) | `Settings` | `/user/settings` | `Settings` | Active Store profile summary card, default customer/warehouse/date format, currency position, Clear Cache, plus `SettingsDashboardCards`. | `manage_setting` | None | Owner, Admin | Active — Submenu -> Page |
| 38 | `Settings` | `Settings` | `Dashboard Preferences` | `/user/dashboard-preferences` | `DashboardPreferences` | Personal user default date range, default warehouse, layout density, widget toggles, auto-refresh. | Sidebar: `manage_setting` / `routes.js`: `""` | None | Any active user via Profile Menu; only `manage_setting` sees it in Sidebar | **Permission Mismatch** — Page |
| 39 | `Settings` | `Settings` | `Dashboard Customization` | `/user/dashboard-customization` | `DashboardCustomization` | Store hero banner & up to 8 dynamic promotional category tiles. | Sidebar: `manage_setting` / `routes.js`: `manage_dashboard` \| `manage_setting` | None | Owner, Admin (or `manage_dashboard` via direct link) | **Permission Mismatch** — Page |
| 40 | `Settings` | `Settings` | `Form Field Settings` | `/user/form-field-settings` | `FormFieldSetting` | Store-wise field visibility, mandatory flags, and custom labels for Customer, Supplier, Product, Expense, Warehouse forms. | `manage_setting` | None | Owner, Admin | Active (missing from `SettingsSecondaryNav`) — Page |
| 41 | `Settings` | `Settings` | `Prefixes` | `/user/prefixes` | `Prefixes` | Reference number prefixes (`PU`, `PR`, `SL`, `SR`, `EX`, etc.). | `manage_setting` | None | Owner, Admin | Active — Page |
| 42 | `Settings` | `Settings` | `Receipt Settings` | `/user/receipt-settings` | `ReceiptSettings` | Thermal/invoice receipt toggles (warehouse, customer, address, barcode, note). | `manage_setting` | None | Owner, Admin | Active — Page |
| 43 | `Settings` | `Settings` | `Taxes` | `/user/taxes` | `Taxes` | Store tax rates CRUD and active status toggles. | `manage_setting` | None | Owner, Admin | Active — Page |
| 44 | `Settings` | `Settings` | `POS settings` | `/user/pos-settings` | `PosSetting` | POS terminal defaults, printer/sound/barcode/rounding/shortcut options. | `manage_setting` | `pos_management` | Owner, Admin | Active (inconsistent casing) — Page |
| 45 | `Settings` | `Settings` | `POS Display Order` | `/user/pos-display-order` | `PosDisplayOrder` | Drag-and-drop category and per-category product sort order on POS screen. | `manage_setting` | `pos_management` | Owner, Admin | Active — Page |
| 46 | `Settings` | `Settings` | `Backup & Restore` | `/user/backup-restore` | `StoreBackup` | Store-level backup archive generation, download, dry-run, Safe Merge restore & audit log. | `manage_setting` + `accountOwnerOnly: true` (Backend: `role:superadmin\|admin`) | None | Account Owner (`admin`) only | Active — Page |
| 47 | `Settings` | `Settings` | `Lifecycle & Approvals` | `/user/lifecycle-governance` | `LifecycleAuditViewer` | Sensitive operation approval queue (void/reverse/archive) and lifecycle audit trail. | `view_lifecycle_audit` \| `approve_sensitive_operations` \| `manage_setting` | None | Owner, Admin, Manager/Accountant (if granted `view_lifecycle_audit`) | Active (missing from `SettingsSecondaryNav` & `SettingsDashboardCards`) — Page |
| 48 | `Stores` (`store.title`) | *(Top)* (no `group` — bleeds into `Platform Configuration`) | — | `/user/store` | `Store` (`components/store/index.jsx`) | Store/branch directory, create store, edit store profile, activate/deactivate, delete store. | `adminOnly: true`, `permission: ""` (plus `asideMenu.js` check) | None | Account Owner (`ROLES.ADMIN`) only | Active — Page |
| 49 | `Payment Methods` (`payment.methods.title`) | *(Top)* (no `group`) | — | `/user/payment-methods` | `PaymentMethod` | Custom payment methods CRUD & active/archive toggle. | `adminOnly: true`, `permission: ""` (Backend mutations: `manage_setting`) | None | Account Owner (`ROLES.ADMIN`) only | Active (UI/API gate mismatch) — Page |
| 50 | `Dual Screen Settings` (`dual.screen.settings.title`) | *(Top)* (no `group`) | — | `/user/dual-screen-settings` | `DualScreenSetting` | Customer-facing display header text & promotional carousel images. | `manage_setting` | `pos_management` | Owner, Admin | Active — Page |
| 51 | `Subscription` (`subscription.portal.title`) | *(Top)* (no `group`) | — | `/user/manage-subscription/portal` | `SubscriptionPortal` | Unified subscription & billing portal (Status, Usage Quotas, Available Plans, Private Offers, History, Payments). | `accountOwnerOnly: true`, `permission: ""` | None (Bypassed for expired owners except `App.js` redirect bug) | Account Owner (`ROLES.ADMIN`, `!is_sub_user`) | Active — Page |

### 3B. Orphaned / Unlinked `/user/*` Routes (Exist in `routes.js`, Absent from `userMenu` Sidebar)

| # | Route (`routes.js`) | Component | Business Functionality | Current Entry Point(s) | Permissions / Plan Feature | Classification |
|---|---|---|---|---|---|---|
| O1 | `/user/report/profit-loss` | `ProfitLossReport` | Gross/net profit, sales, purchases, expenses, payments received/sent, COGS breakdown. | Dashboard KPI card (`TodaySalePurchaseCount.js`) & `ProfitabilityAnalysisChart.js` "View P&L" button ONLY. | `view_profit_loss_reports` \| `manage_reports`; `reports` | **Orphaned in Sidebar & Reports Nav** — Must Fix / High Priority |
| O2 | `/user/report/report-top-selling-products` | `TopSellingProductsReport` | Top-selling products report with Excel export. | **None** in UI (zero `<Link>` or `navigate()` calls in `resources/pos/src`). | `view_operational_reports` \| `manage_reports`; `reports` | **Unreachable Orphan** |
| O3 | `/user/report/report-product-quantity` | `ProductQuantityReport` | Product stock quantity alert report per warehouse. | **None** in UI. | `view_operational_reports` \| `manage_reports`; `reports` | **Unreachable Orphan** |
| O4 | `/user/report/suppliers` (+ `details/:id`) | `SuppliersReport` / `SupplierReportDetails` | Supplier purchase/return totals & drill-down. | `SupplierLedger.js` links to `details/:id` only; index has **no** sidebar/nav entry. | `view_customer_supplier_reports` \| `manage_reports`; `reports` | **Orphaned Index** |
| O5 | `/user/report/customers` (+ `details/:id`) | `CustomersReport` / `CustomerReportDetails` | Customer sales/quotations/returns/payments report & drill-down. | **None** to `/user/report/customers` in UI. | `view_customer_supplier_reports` \| `manage_reports`; `reports` | **Unreachable Orphan** |
| O6 | `/user/report/best-customers` | `BestCustomerReport` | Best customers ranking & PDF export. | **None** in UI. | `view_customer_supplier_reports` \| `manage_reports`; `reports` | **Unreachable Orphan** |
| O7 | `/user/report/register` | `RegisterReport` | POS shift/register open/close history, cash-in-hand & sales by user. | **None** in UI. | `view_sales_reports` \| `manage_reports`; `reports` | **Unreachable Orphan** |
| O8 | `/user/manage-subscription` | `<Navigate replace to="/user/manage-subscription/portal" />` | Legacy route redirect; `components/manage-subscription/index.jsx` is **obsolete/unused**. | Legacy bookmarks only. | Account Owner only | Obsolete component (`index.jsx`), redirect route Keep As Is |
| O9 | `/user/manage-subscription/upgrade` | `UpgradePlan` | Legacy plan grid; **still hit by `App.js` L122 expired redirect!** | `App.js` expired redirect (`is_expired == true`). | Account Owner only | **Buggy Duplicate Flow** (Must Fix -> redirect to Portal) |
| O10 | `/user/compare-plan/:id` | `ComparePlan` | Plan comparison, proration calculation, store downgrade selector & payment gateway checkout. | Triggered from `PublicPlanCatalog` ("Choose Plan") inside Portal. | Account Owner only | Active Child Flow (Keep As Is, keep out of sidebar) |
| O11 | `/user/manage-subscription/portal/plans` & `.../offers` | `PortalPublicPlanCatalog` / `PortalPrivateOfferSection` | Standalone route wrappers around portal tabs. | Direct URL only (Portal uses tabs on `/portal`). | Account Owner only | Active Sub-routes (Keep out of sidebar) |
| O12 | `/user/customer-display` | `CustomerDisplay` | Live dual-screen customer cart & promotional carousel window. | `window.open('/user/customer-display')` in POS `HeaderAllButton.js`. | `""` | Active Popup Window (Keep out of sidebar) |
| O13 | `/user/payment-success`, `/user/payment-failed`, `/user/payment` | `PaymentSuccess`, `PaymentFailed`, `PrintData` | Payment gateway return screens & POS receipt print view. | Gateway callbacks & POS print. | `""` | Active Utility Routes (Keep out of sidebar) |
| O14 | `/user/profile/edit`, `/user/notification-settings` | `UpdateProfile`, `NotificationSettingsPage` | User profile editor and notification preference matrix. | Header Profile dropdown & Notification Bell dropdown. | `""` | Active Utility Routes (Keep out of sidebar) |

### 3C. Super Admin Sidebar (`adminMenu` in `resources/pos/src/config/asideConfig.js`)

All 19 items in `adminMenu` have `permission: ""` except `Auth Settings` and `Trial Settings` (`permission: Permissions.MANAGE_SETTING`, bypassed for `ROLES.SUPER_ADMIN` in `isMenuEntryAllowed`).

| # | Current Label | Current `group` | Route / URL | Component (`adminRoutes.js`) | Actual Business Functionality | Status & Notes |
|---|---|---|---|---|---|---|
| 1 | `Dashboard` | `Platform Overview` | `/admin/dashboard` | `AdminDashboard` | Active users, subscriptions, earnings KPIs, earning & plan distribution charts, recent users. | Active |
| 2 | `Notifications` | `Platform Overview` | `/admin/notifications` | `NotificationsPage` | Global/Super Admin notification inbox & unread badge. | Active |
| 3 | `Users` | `Platform Overview` | `/admin/users` | `Users` (`admin/users/index.jsx`) | Tenant Admin accounts CRUD, email verify, status toggle, store limit override, password reset, plus "Manage Super Admins" modal (`sadmin/super-admins`). | Active (Note: mixes tenant customers & platform super-admins in one screen) |
| 4 | `Plans` | `Subscriptions & Billing` | `/admin/plans` | `Plans` | SaaS subscription plans CRUD, trial days, store limits, feature flags, default/active/public toggles. | Active |
| 5 | `Private Offers` | `Subscriptions & Billing` | `/admin/private-offers` | `PrivateOffers` | Targeted discount/offer codes assigned to specific tenants. | Active |
| 6 | `Cash Payments` | `Subscriptions & Billing` | `/admin/cash-payments` | `CashPayments` | Manual/offline subscription payment proof review (Approve / Reject). | Active |
| 7 | `Subscriptions` | `Subscriptions & Billing` | `/admin/subscriptions` | `Subscriptions` | Active/expired tenant subscriptions, assign/extend/revoke trial, extend grace, suspend/reactivate/cancel. | Active |
| 8 | `Subscription Audit Trail` | `Subscriptions & Billing` | `/admin/subscription-audit-logs` | `SubscriptionAuditLogs` | Read-only immutable log of subscription lifecycle & admin actions. | Active |
| 9 | `Transactions` | `Subscriptions & Billing` | `/admin/transactions` | `Transactions` | Platform subscription payment transactions ledger. | Active |
| 10 | `Modules` | `Modules & Entitlements` | `/admin/modules` | `ModuleRegistry` | Global SaaS module registry (`saas_modules`) create/edit/toggle active status. | Active |
| 11 | `Features` | `Modules & Entitlements` | `/admin/features` | `FeaturesRegistry` | Global SaaS feature registry (`saas_features`), dependencies, toggle active status. | Active |
| 12 | `Tenant Overrides` | `Modules & Entitlements` | `/admin/tenant-entitlements` | `TenantEntitlements` | Per-owner/per-store feature/module enable/disable overrides + entitlement audit log tab (`sadmin/entitlement-audit-logs`). | Active |
| 13 | `Currencies` | `Platform Configuration` | `/admin/currencies` | `Currencies` | Platform currency catalog CRUD. | Active |
| 14 | `Languages` | `Platform Configuration` | `/admin/languages` | `Language` (+ `EditLanguageData`) | System languages CRUD, active toggle, and translation key editor. | Active |
| 15 | `Inquiries` | `Platform Configuration` | `/admin/inquiries` | `Inquiries` | Public landing page "Contact Us" inquiry submissions list & delete. | Active (Content/CRM, not Configuration) |
| 16 | `Front CMS` | `Platform Configuration` | `/admin/front-cms/hero-section` (+ 8 sub-paths) | `HeroSection`, `Services`, `Partners`, `WhyChooseUs`, `FAQs`, `Testimonials`, `Features`, `Steps`, `TermsAndConditions`/`PrivacyPolicy`/`RefundPolicy` | Public landing site content editor. All 9 sections live in `items[]` rendered by `AsideTopSubMenuItem` topbar instead of a sidebar `subMenu`. | Active (Poor UX in topbar) |
| 17 | `Auth Settings` | `Platform Configuration` | `/admin/auth-settings` | `AuthSettings` | Global email verification toggle (`AuthSecuritySettings`). **Also inside `SettingSidebar.jsx`**. | Duplicate with Settings |
| 18 | `Trial Settings` | `Platform Configuration` | `/admin/trial-settings` | `TrialSettings` | Global self-serve trial rules, default trial plan, cooldowns. **Also inside `SettingSidebar.jsx`**. | Duplicate with Settings |
| 19 | `Settings` | `Platform Configuration` | `/admin/settings` (+ `payment-settings`, `mail-settings`) | `AdminSettings`, `PaymentSettings`, `MailSettings` | App name/logo/favicon, default currency/country, landing page toggle, cache clear + `SettingSidebar.jsx` links to Trial, Auth, Payment Gateways, Mail/SMTP. | Active (Inconsistent with #17/#18) |

### 3D. Unlinked Super Admin Backend Capabilities (`routes/sadmin.php`)

1. **`SystemBackupController` (`sadmin/system-backups*`)** — Full platform encrypted backup creation, listing, download, verification, and deletion exists in `routes/sadmin.php` (L145–151), but has **no route in `adminRoutes.js`** and **no entry in `adminMenu`**.
2. **`PaymentOperationsAPIController` (`sadmin/payment-operations/*`)** — Payment webhook failure review queue, webhook requeue, reconciliation resolution, and lifecycle event review exist in `routes/sadmin.php` (L114–117), but have **no route in `adminRoutes.js`** and **no entry in `adminMenu`**.

---

## 4. Role-Wise Navigation Maps

StockMate has two top-level shells plus 5 predefined store role templates (`App\Services\Rbac\RoleTemplateRegistry`) and custom store roles:

| Role / Persona | Shell & Entry Path | Visible Top-Level Sidebar Items | Hidden / Blocked Items | Header & Secondary Nav Differences |
|---|---|---|---|---|
| **Super Admin** (`superadmin`) | `SuperAdminApp` -> `/admin/dashboard` | 19 items across 4 groups (`Platform Overview` [3], `Subscriptions & Billing` [6], `Modules & Entitlements` [3], `Platform Configuration` [7]). | All `/user/*` store routes & `ActiveStoreIndicator` & `POS` button. | Topbar `+` button only offers **Store** (`CreateGlobalStoreModal`). Profile dropdown omits `Dashboard Preferences` & `Manage Subscriptions`. `Front CMS` expands into 9 horizontal tabs in `AsideTopSubMenuItem`. |
| **Store Owner / Root Admin** (`admin`, `is_account_owner: true`) | `AdminApp` -> `/user/dashboard` | All 20 valid `userMenu` sections (Dashboard, Notifications, Products [7], Adjustments, Quotations, Purchases [2], Sales [2], Transfers, Expenses [2], Peoples [3], Roles, Warehouse, Reports [7], Templates [3], Settings [11], Stores, Payment Methods, Dual Screen Settings, Subscription) — gated only by active plan `entitlements`. | `Trial Settings` (`superAdminOnly`), `Auth Settings` (when `entitlements.auth_settings !== true`). | Full `ActiveStoreIndicator` + sidebar Store Switcher; `+` Quick Create has all 7 entries (`Store`, `Sale`, `Purchase`, `Customer`, `Supplier`, `Product`, `Expense`); Header has `POS` button + `Manage Subscriptions` in Profile menu. |
| **Delegated Store Admin** (`system_preset_admin`, `is_sub_user: true`) | `AdminApp` -> `/user/dashboard` | Same as Store Owner **EXCEPT** hidden: `Stores`, `Payment Methods`, `Subscription`, and `Backup & Restore` inside `Settings`. | `Stores`, `Payment Methods`, `Subscription` (`/user/manage-subscription/*`), `Backup & Restore`. | `+` Quick Create hides `Store`; Header Profile dropdown hides `Manage Subscriptions`; `GlobalSubscriptionBanner` never calls `/api/account/subscription`. |
| **Manager** (`system_preset_manager`) | `AdminApp` -> `/user/dashboard` | Dashboard, Notifications, Products (7), Adjustments, Quotations, Purchases (2), Sales (2), Transfers, Expenses (`Expenses` only, no `Expense Categories`), Peoples (`Suppliers`, `Customers`), Warehouse, Reports (`Warehouse`, `Sale`, `Stock` only), Lifecycle & Approvals (*WAIT: `view_lifecycle_audit` IS in Manager preset, so `Settings` menu opens showing ONLY `Lifecycle & Approvals`!*). | `Roles`, `Templates`, `Users`, `Expense Categories`, `Purchase/Custom Reports`, `Settings` (other 10 items), `Stores`, `Payment Methods`, `Dual Screen`, `Subscription`. | **UX Trap:** Because `Lifecycle & Approvals` lives inside `Settings`, a Manager with `view_lifecycle_audit` sees a top-level `Settings` menu containing a single item (`Lifecycle & Approvals`)! |
| **POS Operator / Cashier** (`system_preset_pos_operator`) | `AdminApp` -> `/user/dashboard` (or `/user/pos` if no `view_dashboard`) | `Dashboard`, `Notifications`, `Products` (`Products` only), `Sales` (`Sales`, `Sales Returns`), `Peoples` (`Customers` only). | `Adjustments`, `Quotations`, `Purchases`, `Transfers`, `Expenses`, `Suppliers`, `Users`, `Roles`, `Warehouse`, `Reports`, `Templates`, `Settings`, `Stores`, `Payment Methods`, `Dual Screen`, `Subscription`. | Header shows `POS` button (and `Dashboard Preferences` in Profile menu, though missing from sidebar). Inside `/user/pos`, uses `PosHeader` + `HeaderAllButton` (`Close POS` -> `/user/dashboard` or `Logout` if single permission). |
| **Inventory Staff** (`system_preset_inventory_staff`) | `AdminApp` -> `/user/dashboard` | `Dashboard`, `Notifications`, `Products` (7), `Adjustments`, `Purchases` (2), `Transfers`, `Peoples` (`Suppliers` only), `Warehouse`, `Reports` (`Warehouse`, `Stock`, `Import Wizard`). | `Quotations`, `Sales`, `Customers`, `Users`, `Expenses`, `Roles`, `Sale/Purchase/Custom Reports`, `Templates`, `POS`, `Settings`, `Stores`, `Subscription`. | Header hides `POS` button; `+` Quick Create shows `Purchase`, `Product` only. |
| **Accountant** (`system_preset_accountant`) | `AdminApp` -> `/user/dashboard` | `Dashboard`, `Notifications`, `Products` (`Products` only), `Quotations`, `Purchases` (2), `Sales` (2), `Expenses` (2), `Peoples` (`Suppliers`, `Customers`), `Warehouse`, `Reports` (`Warehouse`, `Sale`, `Stock`, `Purchase`, `Custom Report Builder`, `Custom Data Export`), `Settings` (`Lifecycle & Approvals` only!). | `Adjustments`, `Transfers`, `Users`, `Roles`, `Templates`, `POS`, admin `Settings`, `Stores`, `Payment Methods`, `Subscription`. | Notice `Accountant` holds `view_profit_loss_reports`, **yet has NO sidebar/ReportsNav link to `/user/report/profit-loss`!** Also sees `Settings -> Lifecycle & Approvals` alone. |
| **Limited Custom Role** (e.g., `VIEW_SALES_REPORTS` only) | `AdminApp` -> `/user/report/report-sale` | `Notifications`, `Reports` (`Sale Reports` only). | Everything else (`resolveDefaultWorkspacePath` lands directly on `/user/report/report-sale`). | `ReportsSecondaryNav` shows only `Sale Reports` pill; Warehouse selector hidden if no warehouse/operational report permission. |
| **Roleless / Zero-Permission User** (`has_role: false` or `permissions: []`) | `AdminApp` -> `/user/access-pending` | None — full-screen `PendingRoleAssignmentPage` (`mode="pending_role"` or `"no_permissions"`). | Entire workspace & sidebar blocked. | Only "Check Access Again" and "Sign Out" buttons. |

---

## 5. Current vs. Proposed Menu Hierarchy

### 5A. Side-by-Side Comparison

| Dimension | Current State | Proposed State |
|---|---|---|
| **Store User Top-Level Structure** | 22 mixed items; only 2 groups (`Platform Overview` on 2 items, `Platform Configuration` on 3 items); 17 items ungrouped so they bleed visually into neighboring groups; `Import Wizard` buried in Reports; `Auth Settings` & `Trial Settings` broken cross-shell links; 7 report pages orphaned; Settings split across `Settings` submenu + 3 separate top-level items (`Stores`, `Payment Methods`, `Dual Screen Settings`). | **6 clean functional groups** (11–14 visible top-level nodes max for full admin, dynamically pruned per role/plan): **1. Overview** (`Dashboard`, `Notifications`), **2. Sales & POS** (`POS` [header + quick access], `Sales & Quotations` [Sales, Sales Returns, Quotations]), **3. Catalog & Inventory** (`Products & Catalog` [Products, Categories, Variations, Brands, Units, Base Units, Print Barcode], `Stock Operations` [Adjustments, Transfers, Warehouses]), **4. Purchasing & Parties** (`Purchases` [Purchases, Purchase Returns], `Expenses` [Expenses, Expense Categories], `Directory` [Customers, Suppliers, Team Users]), **5. Analytics & Data** (`Reports` [Warehouse, Sale, Stock, Purchase, Profit & Loss, Top Selling, Quantity Alerts, Register, Customer/Supplier Reports, Custom Report Builder, Custom Data Export], `Data Import` [Import Wizard], `Governance & Audit` [Lifecycle & Approvals]), **6. Store & Settings** (`Access Control` [Roles & Permissions], `Templates & Messaging` [Email Templates, SMS Templates, SMS Gateway], `Configuration` [General Settings, Prefixes, Receipt Settings, Taxes, POS Settings, POS Display Order, Dual Screen Settings, Payment Methods, Dashboard Customization, Dashboard Preferences, Form Field Settings, Backup & Restore], `Stores & Branches`, `Subscription`). |
| **Super Admin Top-Level Structure** | 19 flat items across 4 groups (`Platform Overview`, `Subscriptions & Billing`, `Modules & Entitlements`, `Platform Configuration`). `Front CMS` has 9 sub-pages forced into top header tabs; `Auth`/`Trial` duplicated in sidebar & `SettingSidebar` while `Payment`/`Mail` are hidden inside `SettingSidebar`; `Inquiries` mixed into `Platform Configuration`; `Users` mixes Tenant Admins and Super Admins. | **4 clearly separated SaaS, Platform Control & System groups** (~12–14 clean top-level nodes): **1. SaaS Overview** (`Dashboard`, `Notifications`), **2. SaaS Management & Billing** (`Tenants & Users`, `Plans & Pricing` [Plans, Private Offers], `Billing & Operations` [Subscriptions, Cash Payments, Transactions, Subscription Audit Logs]), **3. Platform Control & Entitlements** (`Modules & Features` [Modules, Features, Tenant Overrides]), **4. System & Content** (`CMS & Inquiries` [collapsible `Front CMS` submenu with its 9 sections + `Inquiries`], `Localization` [Currencies, Languages], `System Settings` [Unified submenu or entry to General, Auth & Security, Trial Rules, Payment Gateways, Mail/SMTP], plus future-ready slot for `System Backups` & `Payment Ops Review`). |

### 5B. Proposed Navigation Hierarchy (Mermaid Diagram)

```mermaid
flowchart LR
    ROOT["StockMate Navigation Shell"] --> STORE["Store Workspace (/user/*)"]
    ROOT --> SADMIN["Super Admin Console (/admin/*)"]

    subgraph STORE_NAV["Store Owner & Staff Sidebar (265px / 80px)"]
        direction TB
        G1["Overview"] --> G1A["Dashboard"]
        G1 --> G1B["Notifications"]

        G2["Sales & POS"] --> G2A["Sales (Sales, Sales Returns, Quotations)"]
        G2 --> G2B["POS Terminal (Header CTA + QuickJump)"]

        G3["Catalog & Inventory"] --> G3A["Catalog (Products, Categories, Variations, Brands, Units, Base Units, Print Barcode)"]
        G3 --> G3B["Inventory Ops (Warehouses, Adjustments, Transfers)"]

        G4["Purchasing, Finance & Parties"] --> G4A["Purchases (Purchases, Purchase Returns)"]
        G4 --> G4B["Expenses (Expenses, Expense Categories)"]
        G4 --> G4C["People & Parties (Customers, Suppliers, Users)"]

        G5["Analytics, Data & Governance"] --> G5A["Reports (Warehouse, Sale, Stock, Purchase, Profit & Loss, Register, Top Selling, Alerts, Party Reports, Custom Builder, Custom Export)"]
        G5 --> G5B["Import Wizard"]
        G5 --> G5C["Lifecycle & Approvals"]

        G6["Store & System Config"] --> G6A["Roles & Permissions"]
        G6 --> G6B["Messaging & Templates (Email Templates, SMS Templates, SMS Gateway)"]
        G6 --> G6C["Settings (General, Prefixes, Receipt Settings, Taxes, POS Settings, POS Display Order, Dual Screen, Payment Methods, Form Fields, Dashboard Customization, Dashboard Preferences, Backup & Restore)"]
        G6 --> G6D["Stores"]
        G6 --> G6E["Subscription (Unified Portal)"]
    end

    subgraph SADMIN_NAV["Super Admin Sidebar (265px / 80px)"]
        direction TB
        SA1["SaaS Overview"] --> SA1A["Dashboard"]
        SA1 --> SA1B["Notifications"]

        SA2["SaaS Management"] --> SA2A["Users & Tenants"]
        SA2 --> SA2B["Plans & Offers (Plans, Private Offers)"]
        SA2 --> SA2C["Billing & Subscriptions (Subscriptions, Cash Payments, Transactions, Audit Trail)"]

        SA3["Platform Control"] --> SA3A["Entitlements (Modules, Features, Tenant Overrides)"]

        SA4["System & Content"] --> SA4A["Front CMS (Collapsible Submenu: 9 Sections)"]
        SA4 --> SA4B["Inquiries"]
        SA4 --> SA4C["Localization (Currencies, Languages)"]
        SA4 --> SA4D["Platform Settings (General, Auth & Security, Trial Rules, Payment Gateways, Mail / SMTP)"]
    end

    STORE --> STORE_NAV
    SADMIN --> SADMIN_NAV
```

---

## 6. Recommended Submenu Structure

### 6A. Store Workspace (`userMenu`) — Submenu Architecture

1. **Group: `Overview`**
   - `Dashboard` (`/user/dashboard`)
   - `Notifications` (`/user/notifications`) — keep unread badge; remove duplicate `path` ambiguity.
2. **Group: `Sales & POS`**
   - `Sales` (submenu): `Sales` (`/user/sales`), `Sales Returns` (`/user/sale-return`), `Quotations` (`/user/quotations`) — keeps Quotations next to Sales since Quotations convert directly into Sales (`/user/quotations/Create_sale/:id`).
   - *(Header + QuickJump)*: `POS` (`/user/pos`) — preserve fullscreen POS workflow without sidebar clutter.
3. **Group: `Catalog & Inventory`**
   - `Products` (submenu): `Products`, `Product Categories`, `Variations`, `Brands`, `Units`, `Base Units`, `Print Barcode` *(Keep As Is — cohesive 7-item catalog group)*.
   - `Inventory` (submenu): `Warehouses` (`/user/warehouses`), `Stock Adjustments` (`/user/adjustments`), `Stock Transfers` (`/user/transfers`) — consolidates 3 separate top-level items into 1 logical warehouse/stock group (while preserving `planFeature: "adjustments"` vs `"inventory_management"` per child!).
4. **Group: `Purchases & Finance`**
   - `Purchases` (submenu): `Purchases` (`/user/purchases`), `Purchase Returns` (`/user/purchase-return`).
   - `Expenses` (submenu): `Expenses` (`/user/expenses`), `Expense Categories` (`/user/expense-categories`).
   - `People` (submenu): `Customers`, `Suppliers`, `Users` *(renamed from `Peoples`)*.
5. **Group: `Analytics & Data`**
   - `Reports` (submenu — **preserves top 4 first**):
     - **Core Reports (also in `ReportsSecondaryNav`):** `Warehouse Reports`, `Sale Reports`, `Stock Reports`, `Purchase Reports`
     - **Financial & Operational Reports (restored from orphaned `routes.js`):** `Profit & Loss`, `Register Report`, `Top Selling Products`, `Stock Alerts`, `Customer Reports`, `Best Customers`, `Supplier Reports`
     - **Custom Tools:** `Custom Report Builder`, `Custom Data Export`
   - `Import Wizard` (`/user/import-wizard`) — **promoted out of Reports** into its own top-level entry under `Analytics & Data` (or `Catalog & Inventory` / `Data Management`) because it imports operational records across 19 modules.
   - `Lifecycle & Approvals` (`/user/lifecycle-governance`) — **promoted out of Settings** so Managers & Accountants with `view_lifecycle_audit` don't see a `Settings` menu with 1 item.
6. **Group: `Administration & Settings`**
   - `Roles & Permissions` (`/user/roles`)
   - `Messaging & Templates` (submenu): `Email Templates`, `SMS Templates`, `SMS Gateway`
   - `Settings` (submenu — **retains all 6 required core settings + store configuration**):
     - `General Settings` (`/user/settings`)
     - `Prefixes` (`/user/prefixes`)
     - `Receipt Settings` (`/user/receipt-settings`)
     - `Taxes` (`/user/taxes`)
     - `POS Settings` (`/user/pos-settings`)
     - `POS Display Order` (`/user/pos-display-order`)
     - `Dual Screen Settings` (`/user/dual-screen-settings`) *(moved into Settings)*
     - `Payment Methods` (`/user/payment-methods`) *(moved into Settings)*
     - `Form Field Settings` (`/user/form-field-settings`)
     - `Dashboard Customization` (`/user/dashboard-customization`)
     - `Dashboard Preferences` (`/user/dashboard-preferences`) *(visible to all users if kept in Profile menu, or clearly labeled personal)*
     - `Backup & Restore` (`/user/backup-restore`) *(Account Owner only)*
   - `Stores` (`/user/store`) *(Account Owner only — keep top-level for multi-branch clarity)*
   - `Subscription` (`/user/manage-subscription/portal`) *(Account Owner only — unified portal)*

### 6B. Super Admin (`adminMenu`) — Submenu Architecture

1. **Group: `SaaS Overview`**: `Dashboard`, `Notifications`
2. **Group: `SaaS Management`**:
   - `Users & Tenants` (`/admin/users`)
   - `Plans & Offers` (submenu): `Plans` (`/admin/plans`), `Private Offers` (`/admin/private-offers`)
   - `Billing & Subscriptions` (submenu): `Subscriptions` (`/admin/subscriptions`), `Cash Payments` (`/admin/cash-payments`), `Transactions` (`/admin/transactions`), `Subscription Audit Logs` (`/admin/subscription-audit-logs`)
3. **Group: `Platform Control`**:
   - `Modules & Entitlements` (submenu): `Modules` (`/admin/modules`), `Features` (`/admin/features`), `Tenant Overrides` (`/admin/tenant-entitlements`)
4. **Group: `System & Content`**:
   - `Front CMS` (proper sidebar `subMenu` instead of 9-tab topbar): `Hero Section`, `Services`, `Partners`, `Why Choose Us`, `Testimonials`, `FAQs`, `Features`, `Steps`, `Legal Pages` (`/admin/front-cms/pages/terms-conditions`)
   - `Inquiries` (`/admin/inquiries`)
   - `Localization` (submenu): `Currencies` (`/admin/currencies`), `Languages` (`/admin/languages`)
   - `Platform Settings` (submenu matching `SettingSidebar.jsx` 1:1): `General Settings` (`/admin/settings`), `Auth & Security` (`/admin/auth-settings`), `Trial Settings` (`/admin/trial-settings`), `Payment Gateways` (`/admin/payment-settings`), `Mail / SMTP` (`/admin/mail-settings`)

---

## 7. Recommended Label Changes (With Reasons)

| Scope | Current Label (`key`) | Proposed Label | Reason | Priority |
|---|---|---|---|---|
| Store Sidebar | `Peoples` (`pepole.title`) | `People` (or `Contacts & Users`) | Fixes grammatical error ("Peoples") and misspelled locale key (`pepole.title`). | **High Priority** |
| Store Sidebar | `Warehouse` (`warehouse.title`) | `Warehouses` | Matches plural convention of all sibling entity menus (`Products`, `Customers`, `Suppliers`, `Users`, `Brands`, `Units`). | **High Priority** |
| Store Sidebar | `Purchases Returns` (`purchases.return.title`) | `Purchase Returns` | Fixes double plural ("Purchases Returns"); matches singular-noun modifier pattern (`Purchase Reports`, `Sale Reports`). | **Optional Improvement** |
| Store Sidebar | `Sales Returns` (`sales-return.title`) | `Sale Returns` | Aligns with `Sale Reports` and `Purchase Returns`. | **Optional Improvement** |
| Store Sidebar | `POS settings` (`pos.settings.title`) | `POS Settings` | Fixes inconsistent lowercase `"settings"` vs `"Receipt Settings"`, `"Dual Screen Settings"`. | **Optional Improvement** |
| Store Sidebar | `Roles/Permissions` (`roles.permissions.title`) | `Roles & Permissions` | Cleaner SaaS punctuation; matches `"Backup & Restore"` and `"Lifecycle & Approvals"`. | **Optional Improvement** |
| Store Sidebar | `Templates` (`template.title`) | `Messaging & Templates` | Menu currently contains `SMS API` (gateway credentials), which is not a template. | **Optional Improvement** |
| Store Sidebar | `SMS API` (`sms-api.title`) | `SMS Gateway` | Developer-oriented `"API"` terminology replaced with merchant-friendly `"SMS Gateway"`. | **Optional Improvement** |
| Store Sidebar | `Settings` (child inside `Settings` parent) | `General Settings` | Parent and first child both say `"Settings"` (`Settings > Settings`). `SettingsDashboardCards.jsx` already uses `"General Settings"`. | **High Priority** |
| Store Sidebar | `Auth Settings`, `Trial Settings`, `Import Wizard`, `Custom Report Builder`, `Custom Data Export`, `Lifecycle & Approvals` | Convert hardcoded English strings to `en.json` + all locale keys | Currently bypass `locales/*.json` translation files (`bn.json`, `ar.json`, etc.). | **High Priority** |
| Super Admin | `Why choose us!` (`front-cms.why.choose.us.title`) | `Why Choose Us` | Removes exclamation mark and fixes title casing for professional admin UI. | **Optional Improvement** |
| Super Admin | `Step` (`front.cms.step.title`) | `Onboarding Steps` (or `Steps`) | Matches plural naming of `Services`, `Partners`, `Testimonials`, `FAQs`, `Features`, `Pages`. | **Optional Improvement** |
| Super Admin | `Users` (`users.title`) | `Tenant Users` (or `Accounts & Users`) | Clarifies distinction from Store Staff (`Users`) and reflects that it manages account owners + Super Admins. | **Optional Improvement** |
| Quick Create (`+`) | `Stores`, `Sales`, `Purchase`, `Customer`, `Supplier`, `Product`, `Expense` | Consistent `"New Store"`, `"New Sale"`, `"New Purchase"`, `"New Customer"`, `"New Supplier"`, `"New Product"`, `"New Expense"` | Currently mixes plurals (`Stores`, `Sales`) with singulars (`Purchase`, `Customer`), and `Stores` button creates a single store. | **Optional Improvement** |

---

## 8. Duplicate Navigation Findings

1. **Store Switcher Duplicated in Sidebar & Header (`Must Fix` / `High Priority`):**
   - `resources/pos/src/components/sidebar/asideMenu.js` (L286–358) renders `.sm-sidebar-store-bar` inside the sidebar header, while `resources/pos/src/components/header/ActiveStoreIndicator.jsx` renders `.sm-active-store-slot` inside the top navbar (`MasterLayout.js` L182). Both perform the exact same `changeStore()` action and waste `~92px` of vertical sidebar space above the menu search bar.
   - **Recommendation:** **High Priority** — Keep `ActiveStoreIndicator` in the sticky top header (always visible even when sidebar is collapsed to `80px` or on mobile without opening the drawer) and remove the redundant `.sm-sidebar-store-bar` from `asideMenu.js` to reclaim vertical space for navigation items.
2. **Triple Settings Navigation (`High Priority`):**
   - Settings links appear in: (1) `asideConfig.js` `settings.subMenu` (11 items), (2) `SettingsSecondaryNav.jsx` (9 items), and (3) `SettingsDashboardCards.jsx` rendered at the top of `/user/settings` (`Settings.js` L266, 10 cards).
   - **Recommendation:** **High Priority** — Make `SettingsSecondaryNav.jsx` the single consistent horizontal navigation bar across **all** settings sub-pages (including `Form Field Settings`, `Dual Screen Settings`, `Payment Methods`) and either convert `SettingsDashboardCards.jsx` into a compact quick-jump section or remove its redundancy on `/user/settings` so `General Settings` form isn't pushed below the fold by 10 large cards.
3. **Dual Super Admin Settings Entry Points (`High Priority`):**
   - `Auth Settings` and `Trial Settings` are top-level sidebar items in `adminMenu` AND tabs in `AdminSettings/SettingSidebar.jsx`, whereas `Payment Settings` and `Mail Settings` are ONLY in `SettingSidebar.jsx`.
   - **Recommendation:** **High Priority** — Unify all 5 (`General`, `Auth & Security`, `Trial Settings`, `Payment Gateways`, `Mail / SMTP`) under a single `Platform Settings` sidebar `SubMenu` (mirroring `SettingSidebar.jsx`).
4. **Dual Subscription Flows (`Must Fix`):**
   - `App.js` L122 redirects expired Store Owners to `/user/manage-subscription/upgrade` (`UpgradePlan`) while `Header.js`, `asideConfig.js`, `GlobalSubscriptionBanner.jsx`, and `routes.js` (`manage-subscription` redirect) all point to `/user/manage-subscription/portal` (`SubscriptionPortal`). Moreover, `/user/manage-subscription/portal` is missing from `App.js` L110 `allowedPaths`, blocking expired owners from using the portal!
   - Also `resources/pos/src/components/manage-subscription/index.jsx` is dead/obsolete code (`routes.js` redirects `/user/manage-subscription` to `/portal`).
   - **Recommendation:** **Must Fix** — Update `App.js` `allowedPaths` and expired redirect target to `/user/manage-subscription/portal`.
5. **`AsideTopSubMenuItem` + `SettingsSecondaryNav` Double Bar (`Must Fix`):**
   - `MasterLayout.js` renders `SettingsSecondaryNav` on `/user/dashboard-preferences` and `/user/dashboard-customization`, while `AsideTopSubMenuItem.js` L409–416 fails to exclude those paths (and `/user/form-field-settings`), causing two horizontal tab bars to appear simultaneously.
   - **Recommendation:** **Must Fix** — Synchronize the exclusion predicate between `MasterLayout.js` (`isSettingsRoute`) and `AsideTopSubMenuItem.js` (or remove redundant `items`/`subMenu` echo in `AsideTopSubMenuItem` for non-CMS pages).
6. **Subscription Portal & Profile Dropdown (`Keep As Is`):**
   - Sidebar `Subscription` + Header Profile `Manage Subscriptions` + `GlobalSubscriptionBanner` all target `/user/manage-subscription/portal` for Account Owners only. This is helpful, consistent redundancy.

---

## 9. Permission & Module Visibility Findings (Frontend vs. Backend)

| # | Area / File | Finding | Backend Enforcement Verified | Classification |
|---|---|---|---|---|
| 1 | `asideConfig.js` L682–718 (`Auth Settings`, `Trial Settings` in `userMenu`) | Both entries sit inside `userMenu` with `/admin/*` URLs. `Trial Settings` has `superAdminOnly: true` (dead code in `userMenu`). `Auth Settings` lacks `superAdminOnly: true` and relies solely on `entitlements.auth_settings !== true`. If `auth_settings` were ever enabled for a tenant, clicking it would navigate into `SuperAdminApp` which kicks the user to `/login` (`SuperAdminApp.js` L16). | `routes/sadmin.php` L78, L88 enforces `role:superadmin`. | **Must Fix** |
| 2 | `DashboardPreferences` (`asideConfig.js` L748, `MasterLayout.js` L63, `SettingsSecondaryNav.jsx` L66 vs `routes.js` L435 & `Header.js` L275) | `routes.js` has `permission: ""` and `Header.js` exposes `Dashboard Preferences` in the Profile dropdown to **all** non-SuperAdmin staff. `routes/api.php` L183 gates `dashboard-preferences` only with `active_role`. Yet `asideConfig.js`, `MasterLayout.js`, and `SettingsSecondaryNav.jsx` require `Permissions.MANAGE_SETTING`, hiding `SettingsSecondaryNav` and the sidebar item from staff who legitimately use it. | `routes/api.php` L183 (`active_role`, scoped to `Auth::user()`). | **Must Fix** |
| 3 | `DashboardCustomization` (`asideConfig.js` L756, `SettingsSecondaryNav.jsx` L73 vs `routes.js` L430) | `routes.js` allows `[MANAGE_DASHBOARD, MANAGE_SETTING]` and `routes/api.php` L173 allows `superadmin\|manage_dashboard\|manage_setting`. However, `asideConfig.js` and `SettingsSecondaryNav.jsx` only check `Permissions.MANAGE_SETTING`, hiding it from users who have `manage_dashboard` without `manage_setting`. | `routes/api.php` L173 (`role_or_permission:superadmin\|manage_dashboard\|manage_setting`). | **High Priority** |
| 4 | `PaymentMethod` (`asideConfig.js` L861, `routes.js` L938 vs `routes/api.php` L552) | UI (`asideConfig.js`, `asideMenu.js` L425, `routes.js`) gates `/user/payment-methods` with `adminOnly: true, permission: ""`, blocking `system_preset_admin` delegated admins. Backend `routes/api.php` L552 gates `payment-methods` CRUD with `permission:manage_setting` (which `system_preset_admin` possesses). | `routes/api.php` L552 (`permission:manage_setting`). | **Must Fix** (Align UI & Backend policy) |
| 5 | `Store` (`asideConfig.js` L844, `asideMenu.js` L424, `routes.js` L933 vs `StoreAPIController.php` L59) | UI hides `/user/store` via `adminOnly: true` AND duplicates the check in `asideMenu.js` L424. Backend `StoreAPIController::store` enforces `Role::ADMIN` (`403`), while `index` returns assigned stores (`active_role` needed for store switcher). Redundant check in `asideMenu.js` should rely on `asideConfig` + `isMenuEntryAllowed`. | `StoreAPIController.php` L59 (`$user->hasRole(Role::ADMIN)`). | **Optional Improvement** |
| 6 | `ImportWizardPage` (`asideConfig.js` L600, `routes.js` L721) | Has no `planFeature` check. That is intentional if importing expenses/customers/products respects individual permissions, though a user with only `create_products` sees Import Wizard even if `inventory_management` is disabled on their plan (backend `ImportJobAPIController` should be checked/kept aligned with `create_*` permissions). | `routes/api.php` L754 checks 19 granular permissions; `ImportModuleRegistry` filters allowed modules. | **Keep As Is** (verify module list matches `entitlements`) |
| 7 | `SettingsDashboardCards.jsx` | Renders all 10 cards unconditionally without calling `isMenuEntryAllowed`! Thus a user who reaches `/user/settings` sees links to `Backup & Restore` (even if not owner? No, owner-only for `admin`, though delegated `system_preset_admin` with `manage_setting` sees `Backup & Restore` card and gets a 403/Access Denied on click!) and `POS Settings` / `POS Display Order` even if `pos_management` plan feature is disabled. | Backend `checkPlanFeature` (`pos_management`) and `role:superadmin\|admin` (`store-backups`) block API calls, causing runtime errors if clicked. | **Must Fix** |
| 8 | `ReportsSecondaryNav.jsx` L69–76 | Properly filters `reportNavItems` via `isMenuEntryAllowed`, AND checks `canFetchWarehouses` before calling `fetchAllWarehouses()`. Good pattern! | `routes/api.php` L655–699 enforces granular `view_*_reports` + `plan_feature:reports`. | **Keep As Is** |
| 9 | `AdminApp.js` L41–46 & `Header.js` L295 | `AdminApp` strips `manage-subscription` and `compare-plan` routes for sub-users (`is_sub_user`), and `MasterLayout.js` L91 guards `fetchPortalSubscription` behind `isAccountOwner`, preventing sub-user 403 toasts. | `routes/api.php` L90, L105 (`subscription_owner` middleware). | **Keep As Is** |
| 10 | `HeaderAllButton.js` (POS `Close POS` / `Logout` button L42–75) | Uses legacy `mapPermissionToRoute` + `config.includes("manage_pos_screen")` instead of `resolveDefaultWorkspacePath(config, allConfigData, loginUser)`. Cashiers holding `view_pos_screen` (instead of `manage_pos_screen`) plus `view_dashboard` may get misrouted or miss the `Logout` fallback if single-permission. | Backend POS routes accept `view_pos_screen\|manage_pos_screen`. | **High Priority** |

---

## 10. UX/UI Problems with File References

1. **Broken Group Boundaries in `userMenu` (`asideConfig.js` L50–900, `asideMenu.js` L427–436):**
   - `userMenu` only sets `group: "Platform Overview"` on `dashboard` & `notifications`, and `group: "Platform Configuration"` on `Auth Settings`, `Trial Settings`, & `settings`. Because `asideMenu.js` renders a header whenever `mainItems.group && mainItems.group !== prevGroup`, items 3–23 (`Products` through `Templates`) have no group header and visually belong to `"Platform Overview"`, while items 27–30 (`Stores`, `Payment Methods`, `Dual Screen`, `Subscription`) visually fall under `"Platform Configuration"`. Collapsing `"Platform Configuration"` hides `Settings` while leaving `Stores`, `Payment Methods`, `Dual Screen`, and `Subscription` floating below it. (**High Priority**)
2. **DOM Manipulation & Event Listener Leak in `asideMenu.js` (L133–235):**
   - `asideMenu.js` manipulates `.myDIV`, `.pro-item-content`, `.pro-arrow-wrapper`, `.closed`, `.openMenu` directly via `document.getElementsByClassName`, hardcodes `|| postName === "reports"` (L163) so `"Reports"` always stays visible during unrelated searches, and attaches `element[index].addEventListener("click", ...)` inside `useEffect([location.pathname])` without cleanup—leaking click handlers on every route navigation. (**Must Fix**)
3. **Substring Active-Route Matching Bugs (`asideMenu.js` L470, L518; `asideTopSubMenuItem.js` L432):**
   - Using `location.pathname.includes(subMainItems.to)` causes `/user/purchases/return/:id` to match `/user/purchases` and `/user/sales/return/:id` to match `/user/sales`, and `/user/warehouses` (`items[0].to` is `/user/warehouse`, mismatching `/user/warehouses`) fails exact matching in `AsideTopSubMenuItem`. Also `asideMenu.js` checks stale unused properties (`stockPath`, `topSellingPath`, `supplierReportPath`, `profitLossReportPath`, etc. from an older flat report structure) that no longer exist in `asideConfig.js`. (**High Priority**)
4. **Sidebar Search Limitations (`asideMenu.js` L98–129, `QuickJumpSearch.jsx` L10–47):**
   - Sidebar search (`#search`) filters top-level groups by matching `newRoute` titles, then uses DOM classes to hide non-matching children; it fails to highlight matching sub-items cleanly when `group` headers are hidden (`!searchTerm`), and does not search `SettingsDashboardCards` or `SettingSidebar` sub-tabs (e.g., `Payment Settings`, `Mail Settings`, `Auth`, `Trial` for Super Admin if collapsed). Meanwhile `QuickJumpSearch` (`⌘K`) ignores Super Admin `items[]` beyond `item.to` (so `Payment Settings`, `Mail Settings`, and 8 of 9 `Front CMS` pages are invisible to `⌘K`!). (**High Priority**)
5. **Dual Horizontal Bars & Redundant 10-Card Grid (`MasterLayout.js` L61–73, `asideTopSubMenuItem.js` L409–416, `Settings.js` L266):**
   - Visiting `/user/dashboard-preferences` or `/user/dashboard-customization` renders **both** `AsideTopSubMenuItem`'s `"Settings"` link AND `SettingsSecondaryNav`'s 9 pills.
   - Visiting `/user/settings` displays `SettingsSecondaryNav` (9 pills) + `SettingsDashboardCards` (10 large cards) above the actual Store Profile & General Settings form, pushing the primary form below the first viewport on `1366×768` laptops. (**Must Fix** / **High Priority**)
6. **Topbar `AsideTopSubMenuItem` Noise & Mobile Collapse (`asideTopSubMenuItem.js` L95–200, `stockmate-theme.css` L1762–1768):**
   - For every non-report, non-settings page (e.g. `Products`, `Sales`, `Users`, `Plans`), `AsideTopSubMenuItem` displays the current route label as a horizontal tab in the top header—which is then hidden on `<576px` (`stockmate-theme.css` L1763) and shows as a blank space next to `+` Quick Create on desktop. On `/admin/front-cms/*`, 9 CMS tabs overflow into a `"More"` dropdown on medium screens and switch to a separate `d-lg-none` dropdown on `<992px`. (**High Priority**)
7. **22-Item Scroll Depth on Store Sidebar (`asideConfig.js`):**
   - With `sm-sidebar-store-bar` (`~92px`) + logo (`70px`) + search bar (`~60px`), only ~`480px` remains for menu items on a `768px` laptop screen. Expanding `Products` (7 items), `Reports` (7 items), or `Settings` (11 items) forces extensive vertical scrolling even with `overscroll-behavior: contain`. Consolidating ungrouped items (`Adjustments` + `Transfers` + `Warehouses`, `Dual Screen` + `Payment Methods` into `Settings`) and removing the duplicate sidebar store switcher frees ~`92px` vertical height and cuts top-level items from 22 to ~14. (**High Priority**)
8. **Mobile Drawer & Collapsed Sidebar Accessibility (`asideMenu.js`, `stockmate-theme.css`, `_sidebar.scss`):**
   - Group collapse buttons (`.sm-sadmin-nav-group` in `asideMenu.js` L563) lack `aria-expanded` attributes.
   - Mobile drawer (`.aside-menu-container.open-menu`) lacks `role="dialog"`, `aria-modal="true"`, Escape-key close handler, and focus management; when closed on `<1200px`, sidebar links remain in the tab order off-screen (`transform: translateX(-105%)` without `visibility: hidden` or `inert`).
   - Collapsed (`80px`) hover flyout (`_sidebar.scss` L138–151) uses `position: fixed; left: 82px; margin-top: -44px;` which does not flip for `[dir="rtl"]` (`ar` locale) and relies on `:hover` only (inaccessible via keyboard focus). (**High Priority** / **Optional Improvement**)
9. **Hardcoded Unlocalized Labels (`asideConfig.js`, `ReportsSecondaryNav.jsx`, `SettingsSecondaryNav.jsx`):**
   - `ReportsSecondaryNav` and `SettingsSecondaryNav` hardcode English titles (`"Warehouse Reports"`, `"Configuration"`, `"Settings"`) instead of using `intl.formatMessage` / `en.json` keys, breaking `bn` / `ar` / multi-language consistency. (**Optional Improvement**)

---

## 11. Risk Assessment

| Risk | Likelihood | Impact | Mitigation |
|---|---|---|---|
| **Breaking existing RBAC/Entitlement tests (`rbacSidebarAndRouteAuthorizationUi.test.js`, `authSettingsMenuEntitlement.test.js`)** | High | High | Existing Jest tests assert exact `asideConfig` `name` and `to` shapes (`"Pepoles"`, `"settings"`, `"payment-methods"`, `"dual-screen-settings"`, `"Auth Settings"`). Update test expectations **only** where structure intentionally changes, or preserve route paths (`to`) and internal keys carefully. |
| **Exposing gated pages in `SettingsDashboardCards` or `SettingsSecondaryNav`** | Medium | High | Filter every card/pill with `isMenuEntryAllowed(entry, permissions, allConfigData, loginUser)` so UI never presents links that fail with `403` on the backend. |
| **Expired Store Owner lock-out on Subscription Portal** | High (currently broken in `App.js`) | High | Add `/user/manage-subscription/portal` (and `/portal/*`) to `App.js` `allowedPaths` and update expired redirect target from `/upgrade` to `/portal`. Keep `/upgrade` route working for deep links. |
| **Broken bookmarks or external links if URLs change** | High (if routes renamed) | High | **Do NOT rename any existing routes.** All reorganizations happen in menu grouping, `SubMenu` nesting, `ReportsSecondaryNav` / `SettingsSecondaryNav` completeness, and labels. |
| **CSS regression on `265px` / `80px` shell, RTL (`ar`), or mobile drawer** | Medium | Medium | Preserve `--sm-sidebar-width: 265px`, `--sm-sidebar-collapsed-width: 80px`, sticky header, and `.sm-app-shell` flex layout; verify RTL flyouts and `<1200px` drawer across `1440px`, `1280px`, `768px`, and `375px`. |
| **react-pro-sidebar `SubMenu` state conflict after removing raw DOM hacks** | Medium | Medium | Replace raw DOM class toggling in `asideMenu.js` with controlled React state (`openSubMenus` keyed by route/menu name) synced to `location.pathname` and `searchTerm`. |

---

## 12. Implementation Phases & Dependencies

> **Note:** No implementation has been performed. This phased plan awaits explicit user approval.

### Phase 1 — Critical Bug Fixes & RBAC / Redirect Alignment (**Must Fix** — Zero Structural Risk)
1. **Fix `App.js` expired subscription redirect:** Add `/user/manage-subscription/portal` to `allowedPaths` and redirect expired Account Owners to `/user/manage-subscription/portal`.
2. **Remove dead/cross-shell `Auth Settings` & `Trial Settings` from `userMenu`** in `asideConfig.js` (keep only in `adminMenu`).
3. **Fix `DashboardPreferences` & `DashboardCustomization` permission parity:** Align `asideConfig.js`, `MasterLayout.js` (`isSettingsRoute`), and `SettingsSecondaryNav.jsx` with `routes.js` (`DashboardPreferences`: `permission: ""` or personal flag; `DashboardCustomization`: `[MANAGE_DASHBOARD, MANAGE_SETTING]`).
4. **Fix `SettingsDashboardCards.jsx` entitlement/role filtering:** Filter cards with `isMenuEntryAllowed` and add `Lifecycle & Approvals` (or separate it cleanly).
5. **Fix `MasterLayout` / `AsideTopSubMenuItem` double horizontal bar:** Synchronize exclusion paths so `SettingsSecondaryNav` and `AsideTopSubMenuItem` never render together on `/user/dashboard-preferences`, `/user/dashboard-customization`, `/user/form-field-settings`, `/user/lifecycle-governance`.
6. **Align `PaymentMethod` backend vs. UI authorization** (decide whether `system_preset_admin` should access `payment-methods` or backend should require `role:superadmin|admin`) and verify `HeaderAllButton.js` `Close POS` redirect uses `resolveDefaultWorkspacePath`.
7. **Replace raw DOM listener leak & hardcoded `"reports"` check in `asideMenu.js`** with controlled `SubMenu` open state and segment-aware active route matching (`pathname === to || pathname.startsWith(to + "/")`, prioritizing longest match for `/sales/return` vs `/sales` and `/purchases/return` vs `/purchases`).

### Phase 2 — Information Architecture & Submenu Reorganization (**High Priority**)
1. **Apply complete functional grouping to `userMenu`** (6 groups: `Overview`, `Sales & POS`, `Catalog & Inventory`, `Purchases & Finance`, `Analytics & Data`, `Administration & Settings`) so every top-level item has an explicit `group` and collapsing a group never leaves orphaned trailing items.
2. **Relocate misplaced items & restore orphaned reports:**
   - Move `Import Wizard` out of `Reports` into top-level `Analytics & Data` (or `Data Management`).
   - Move `Lifecycle & Approvals` out of `Settings` into `Analytics & Data` (so Managers/Accountants don't see a 1-item `Settings` menu).
   - Move `Dual Screen Settings` and `Payment Methods` into `Settings` submenu (keeping exact routes `/user/dual-screen-settings` and `/user/payment-methods`).
   - Group `Warehouses`, `Adjustments`, `Transfers` under `Inventory` submenu (preserving per-child `planFeature` & `permission`).
   - Group `Quotations` under `Sales` submenu (keeping `Sales`, `Sales Returns`, `Quotations`).
   - Add orphaned report routes (`Profit & Loss`, `Register Report`, `Top Selling Products`, `Product Quantity Alerts`, `Customer Reports`, `Best Customers`, `Supplier Reports`) to `Reports` submenu while keeping `Warehouse Reports`, `Sale Reports`, `Stock Reports`, `Purchase Reports` at the top.
3. **Update `SettingsSecondaryNav.jsx`** to include `Form Field Settings`, `Dual Screen Settings`, and `Payment Methods` (permission-filtered), and streamline `Settings.js` so `SettingsDashboardCards` doesn't duplicate the secondary bar vertically.
4. **Update `ReportsSecondaryNav.jsx`** to keep the 4 core report pills (`Warehouse Reports`, `Sale Reports`, `Stock Reports`, `Purchase Reports`) prominent and optionally offer a `"More Reports"` dropdown for the remaining report routes.
5. **Reorganize `adminMenu` (Super Admin):**
   - Separate into `SaaS Overview`, `SaaS Management`, `Platform Control`, `System & Content`.
   - Convert `Front CMS` from 9 topbar `items[]` into a collapsible sidebar `SubMenu`.
   - Unify `General Settings`, `Auth Settings`, `Trial Settings`, `Payment Settings`, and `Mail Settings` under a single `Platform Settings` sidebar `SubMenu` matching `SettingSidebar.jsx`.
   - Remove redundant sidebar store switcher in `asideMenu.js` (relying on `ActiveStoreIndicator` in the sticky topbar).

### Phase 3 — Label Polish, Localization, QuickJump & Accessibility (**Optional Improvement**)
1. Fix labels & i18n keys across `en.json` and sibling locale files (`Peoples` -> `People`, `Warehouse` -> `Warehouses`, `Purchases Returns` -> `Purchase Returns`, `POS settings` -> `POS Settings`, `Why choose us!` -> `Why Choose Us`, `Step` -> `Onboarding Steps`, `Settings > General Settings`, localize hardcoded strings in `asideConfig.js` / `SecondaryNav`).
2. Expand `QuickJumpSearch.jsx` (`extractAuthorizedQuickJumpItems`) to index Super Admin `Platform Settings` sub-tabs and `Front CMS` sub-routes + common search aliases.
3. Add `aria-expanded` on collapsible groups, `role="dialog"` / `Escape` / `inert` handling on the mobile drawer, and RTL flyout CSS positioning for `80px` collapsed mode.
4. Remove obsolete `components/manage-subscription/index.jsx` (after confirming zero test/route imports) and consider surfacing Super Admin `System Backups` & `Payment Ops Queue` UIs if needed.

---

## 13. Regression Test Plan

### A. Automated Frontend Unit & Integration Tests (Jest / React Testing Library)
1. **Sidebar Menu Preparation & RBAC Matrix (`rbacSidebarAndRouteAuthorizationUi.test.js`):**
   - Verify `prepareUserMenuRoutes` for: Account Owner, Delegated Store Admin (`system_preset_admin`), Manager, POS Operator, Inventory Staff, Accountant, Single-Report Custom User, Expired Subscription Owner, and Plan-Restricted (`pos_management: false`, `reports: false`, `adjustments: false`, `inventory_management: false`, `roles_permission: false`) tenants.
   - Assert **zero** `/admin/*` routes appear in `userMenu` output for any tenant role.
   - Assert `Import Wizard` is outside `Reports`, `Lifecycle & Approvals` is outside `Settings`, and orphaned reports respect their respective granular `view_*_reports` permissions.
2. **Secondary Navigation & Double-Bar Guard (`masterLayoutWhiteScreenFix.test.js` / new nav tests):**
   - Assert `SettingsSecondaryNav` renders on all settings routes including `/user/form-field-settings`, `/user/dual-screen-settings`, `/user/payment-methods`, `/user/dashboard-preferences`, `/user/dashboard-customization`, and `AsideTopSubMenuItem` renders **no** duplicate tab row on any of them.
   - Assert `SettingsDashboardCards` hides `Backup & Restore` for non-owners and hides `POS Settings` / `POS Display Order` when `pos_management === false`.
3. **Expired Subscription Redirect (`App.js`):**
   - Assert expired `ROLES.ADMIN` (`is_sub_user: false`) lands on `/user/manage-subscription/portal` (not `/upgrade`) and can browse portal tabs without redirect loops.
4. **Sidebar & QuickJump Interaction (`asideMenu.js`, `QuickJumpSearch.jsx`):**
   - Assert search filtering expands matching groups and resets cleanly on clear without hiding `"Reports"` when searching `"Tax"`.
   - Assert navigating from `/user/sales` -> `/user/sale-return` highlights `Sale Returns` (not `Sales`), and `/user/purchases` -> `/user/purchase-return` highlights `Purchase Returns`.
   - Assert zero leaked click listeners across repeated route changes.

### B. Automated Backend Feature Tests (PHPUnit)
1. Run existing RBAC & entitlement suites (`php artisan test`) to verify zero regressions on `PlanFeatureService`, `CheckPlanFeature`, `RoleTemplateRegistry`, `UserAuthorizationService`, `StoreBackupController`, `PaymentMethodAPIController`, and `DashboardPreferenceController`.
2. Add/verify test case for `payment-methods` POST/PUT/DELETE authorization parity with UI rules.

### C. Manual / Browser Responsive & Accessibility Verification
1. **Desktop Expanded (`1440×900` & `1280×720`):** Verify `265px` sticky sidebar scrolls independently from main content, group collapse/expand works cleanly, and active left-border indicator aligns on all submenus.
2. **Desktop Collapsed (`80px`):** Toggle collapse button; verify icons remain centered, hover/focus flyouts open cleanly (both LTR `en` and RTL `ar`), and main content expands smoothly.
3. **Tablet / Mobile (`768×1024` & `375×812`):** Verify hamburger opens drawer, `Escape` / backdrop / close button / route navigation closes drawer, `ActiveStoreIndicator` works in topbar without sidebar store duplication, and `ReportsSecondaryNav` / `SettingsSecondaryNav` wrap cleanly without horizontal overflow.
4. **Keyboard Navigation:** Tab through topbar `QuickJumpSearch` (`⌘K`), sidebar groups, `SubMenu` triggers, and links; verify visible `#F97316` focus outlines (`:focus-visible`) and Enter/Space activation.
5. **Cross-Role Walkthrough:** Log in sequentially as Super Admin, Store Owner, Delegated Admin, Manager, POS Cashier, Inventory Staff, and Accountant; confirm zero 403/404 pages are reachable from any visible menu, card, secondary bar, or `⌘K` Quick Jump result.
