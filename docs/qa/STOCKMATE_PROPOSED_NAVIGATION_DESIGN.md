# STOCKMATE — PROPOSED NAVIGATION DESIGN SPECIFICATION (FOR APPROVAL)

**Status:** PROPOSED DESIGN — AWAITING EXPLICIT USER APPROVAL (No Implementation)  
**Verified Release Baseline:** `54fe961be8fef291388567d2129a595b4fdf7956`  
**Audit Reference:** [STOCKMATE_SIDEBAR_NAVIGATION_UX_AUDIT_REPORT.md](file:///Users/macminim4/Projects/StockMate/docs/qa/STOCKMATE_SIDEBAR_NAVIGATION_UX_AUDIT_REPORT.md)  
**Geometry & Route Guarantees:** Preserves all existing URLs (`routes.js`, `adminRoutes.js`), all existing features, and the `265px` expanded / `80px` collapsed sticky sidebar shell (`stockmate-theme.css`).

---

## Design Principles & Disposition Legend

Every existing menu item and route is accounted for below using one of six explicit dispositions:
- **Kept unchanged** — Same parent, label, route, and behavior.
- **Renamed** — Same route and function, clearer/consistent label.
- **Moved** — Same route and function, relocated to a more accurate parent or group.
- **Grouped under a submenu** — Consolidated into a logical collapsible `SubMenu` without changing its route.
- **Consolidated with another entry** — Duplicate navigation element merged into a single canonical entry point.
- **Hidden conditionally** — Dynamically omitted based on RBAC permissions, `accountOwnerOnly`/`adminOnly`, or SaaS `planFeature`/`entitlements`.

> **Important Technical Note on Internal `name` Keys vs. Displayed `title` Labels:**  
> Existing unit tests (`rbacSidebarAndRouteAuthorizationUi.test.js`, `sidebarMenuLabels.test.js`, `phase2SuperAdminUi.test.js`) assert internal `item.name` identifiers (e.g., `"settings"`, `"Pepoles"`, `"Transactions"`). Where a display label changes, localization keys (`locales/en.json` + sibling locales) will be updated first, and any internal `name` changes will be coordinated with their test assertions in the implementation PR.

---

## 1. Complete Proposed Super Admin Sidebar Tree (`adminMenu`)

Separated cleanly into **4 distinct domains**: **SaaS Overview**, **SaaS Management**, **Platform Control**, and **System & Content** (`12` top-level nodes replacing `19` flat items; `Front CMS` and `Platform Settings` become collapsible `SubMenu`s instead of overflowing the top navbar or duplicating `SettingSidebar`).

```text
Super Admin Sidebar (/admin/*) — 265px Expanded / 80px Collapsed
├── [Group: SaaS Overview]
│   ├── Dashboard                             → /admin/dashboard
│   └── Notifications                         → /admin/notifications (badge; links to /admin/notification-settings)
│
├── [Group: SaaS Management]
│   ├── Users & Tenants                       → /admin/users (Tenant Admins + "Manage Super Admins" modal)
│   ├── Plans & Offers (SubMenu)
│   │   ├── Plans                             → /admin/plans
│   │   └── Private Offers                    → /admin/private-offers
│   └── Billing & Subscriptions (SubMenu)
│       ├── Subscriptions                     → /admin/subscriptions
│       ├── Cash Payments                     → /admin/cash-payments
│       ├── Transactions                      → /admin/transactions
│       └── Subscription Audit Logs           → /admin/subscription-audit-logs
│
├── [Group: Platform Control]
│   └── Modules & Entitlements (SubMenu)      [or keep 3 flat items if preferred — see §8]
│       ├── Modules                           → /admin/modules
│       ├── Features                          → /admin/features
│       └── Tenant Overrides                  → /admin/tenant-entitlements
│
└── [Group: System & Content]
    ├── Front CMS (SubMenu)
    │   ├── Hero Section                      → /admin/front-cms/hero-section
    │   ├── Services                          → /admin/front-cms/services
    │   ├── Partners                          → /admin/front-cms/partners
    │   ├── Why Choose Us                     → /admin/front-cms/why-choose-us
    │   ├── Testimonials                      → /admin/front-cms/testimonials
    │   ├── FAQs                              → /admin/front-cms/faqs
    │   ├── Features                          → /admin/front-cms/features
    │   ├── Steps                             → /admin/front-cms/steps
    │   └── Legal Pages                       → /admin/front-cms/pages/terms-conditions (tabs: Terms, Privacy, Refund)
    ├── Inquiries                             → /admin/inquiries
    ├── Localization (SubMenu)
    │   ├── Currencies                        → /admin/currencies
    │   └── Languages                         → /admin/languages
    └── Platform Settings (SubMenu)
        ├── General Settings                  → /admin/settings
        ├── Auth & Security                   → /admin/auth-settings
        ├── Trial Settings                    → /admin/trial-settings
        ├── Payment Gateways                  → /admin/payment-settings
        └── Mail & SMTP                       → /admin/mail-settings
```

> **Note on Unlinked Backend Capabilities (`SystemBackupController` & `PaymentOperationsAPIController`):**  
> `routes/sadmin.php` defines `sadmin/system-backups*` and `sadmin/payment-operations/*` with no frontend routes in `adminRoutes.js`. Because this proposal preserves existing functionality without building new pages out of scope, they remain API-only in Phases 1–3; if UI pages are built later, `Payment Ops Review` slots cleanly under `Billing & Subscriptions` and `System Backups` under `System & Content`.

---

## 2. Complete Proposed Store Owner / Admin Sidebar Tree (`userMenu`)

Reorganized into **6 explicit functional groups** (every item belongs to an explicit `group`, preventing visual group bleed). Reduces top-level sidebar clutter from **22** items (with 2 broken `/admin/*` links) to **16 clean top-level nodes** (for a full Account Owner) while restoring all **7 orphaned report pages** and retaining all required Reports and Settings items.

```text
Store Owner / Admin Sidebar (/user/*) — 265px Expanded / 80px Collapsed
│   [Top Header Bar: ActiveStoreIndicator + QuickJumpSearch (⌘K) + POS Button + Bell + Profile]
│
├── [Group: Overview]
│   ├── Dashboard                             → /user/dashboard
│   └── Notifications                         → /user/notifications (badge; links to /user/notification-settings)
│
├── [Group: Sales & POS]
│   └── Sales (SubMenu)
│       ├── Sales                             → /user/sales
│       ├── Sale Returns                      → /user/sale-return
│       └── Quotations                        → /user/quotations
│   (POS Terminal                             → /user/pos — stays in Header CTA + QuickJumpSearch, hidden in sidebar)
│
├── [Group: Catalog & Inventory]
│   ├── Products (SubMenu)
│   │   ├── Products                          → /user/products
│   │   ├── Product Categories                → /user/product-categories
│   │   ├── Variations                        → /user/variations
│   │   ├── Brands                            → /user/brands
│   │   ├── Units                             → /user/units
│   │   ├── Base Units                        → /user/base-units
│   │   └── Print Barcode                     → /user/print/barcode
│   └── Inventory (SubMenu)
│       ├── Warehouses                        → /user/warehouses
│       ├── Adjustments                       → /user/adjustments
│       └── Transfers                         → /user/transfers
│
├── [Group: Purchases, Finance & People]
│   ├── Purchases (SubMenu)
│   │   ├── Purchases                         → /user/purchases
│   │   └── Purchase Returns                  → /user/purchase-return
│   ├── Expenses (SubMenu)
│   │   ├── Expenses                          → /user/expenses
│   │   └── Expense Categories                → /user/expense-categories
│   └── People (SubMenu)
│       ├── Customers                         → /user/customers
│       ├── Suppliers                         → /user/suppliers
│       └── Users                             → /user/users
│
├── [Group: Analytics, Data & Governance]
│   ├── Reports (SubMenu)
│   │   ├── Warehouse Reports                 → /user/report/report-warehouse        [Retained Core + SecondaryNav]
│   │   ├── Sale Reports                      → /user/report/report-sale             [Retained Core + SecondaryNav]
│   │   ├── Stock Reports                     → /user/report/report-stock            [Retained Core + SecondaryNav]
│   │   ├── Purchase Reports                  → /user/report/report-purchase         [Retained Core + SecondaryNav]
│   │   ├── Profit & Loss                     → /user/report/profit-loss             [Restored from Orphan]
│   │   ├── Register Report                   → /user/report/register                [Restored from Orphan]
│   │   ├── Top Selling Products              → /user/report/report-top-selling-products [Restored from Orphan]
│   │   ├── Stock Alerts                      → /user/report/report-product-quantity [Restored from Orphan]
│   │   ├── Customer Reports                  → /user/report/customers               [Restored from Orphan]
│   │   ├── Best Customers                    → /user/report/best-customers          [Restored from Orphan]
│   │   ├── Supplier Reports                  → /user/report/suppliers               [Restored from Orphan]
│   │   ├── Custom Report Builder             → /user/report/custom-builder
│   │   └── Custom Data Export                → /user/report/custom-export
│   ├── Import Wizard                         → /user/import-wizard                  [Moved out of Reports]
│   └── Lifecycle & Approvals                 → /user/lifecycle-governance           [Moved out of Settings]
│
└── [Group: Store & Configuration]
    ├── Roles & Permissions                   → /user/roles
    ├── Messaging & Templates (SubMenu)
    │   ├── Email Templates                   → /user/email-templates
    │   ├── SMS Templates                     → /user/sms-templates
    │   └── SMS Gateway                       → /user/sms-api
    ├── Settings (SubMenu)
    │   ├── General Settings                  → /user/settings                       [Retained Required]
    │   ├── Prefixes                          → /user/prefixes                       [Retained Required]
    │   ├── Receipt Settings                  → /user/receipt-settings               [Retained Required]
    │   ├── Taxes                             → /user/taxes                          [Retained Required]
    │   ├── POS Settings                      → /user/pos-settings                   [Retained Required]
    │   ├── POS Display Order                 → /user/pos-display-order
    │   ├── Dual Screen Settings              → /user/dual-screen-settings           [Moved into Settings]
    │   ├── Payment Methods                   → /user/payment-methods                [Moved into Settings; Owner only]
    │   ├── Form Field Settings               → /user/form-field-settings
    │   ├── Dashboard Customization           → /user/dashboard-customization
    │   ├── Dashboard Preferences             → /user/dashboard-preferences          [Personal; see §3 & §11]
    │   └── Backup & Restore                  → /user/backup-restore                 [Retained Required; Owner only]
    ├── Stores                                → /user/store                          [Owner only]
    └── Subscription                          → /user/manage-subscription/portal     [Owner only; Unified Portal]
```

> **Note on `Dashboard Preferences` (`/user/dashboard-preferences`):**  
> Because `routes.js` (`permission: ""`) and `Header.js` Profile dropdown allow **every active-role user** (including Cashiers, Inventory Staff, Accountants, and Managers) to customize their personal dashboard view, keeping `Dashboard Preferences` inside `Settings` (with `permission: ""`) would cause non-admin staff to see a top-level `Settings` accordion containing only `Dashboard Preferences`.  
> **Proposed Rule:** Keep `Dashboard Preferences` in the **Header Profile Dropdown** (for all non-SuperAdmin users) AND inside `Settings` / `SettingsSecondaryNav` **only** when the user also holds `MANAGE_SETTING` (or `ROLES.ADMIN`), while ensuring `MasterLayout.js` shows `SettingsSecondaryNav` on `/user/dashboard-preferences` **only** for users with `MANAGE_SETTING` (and never renders `AsideTopSubMenuItem`'s duplicate bar for any user on `/user/dashboard-preferences`). That gives all staff personal access via Header + Dashboard button without showing an awkward 1-item `Settings` sidebar folder!

---

## 3. Staff & Role-Specific Visibility Rules

Every group header in `asideMenu.js` is rendered **only if at least one visible menu item exists in that group**, so restricted staff never see empty headers.

| Role (`RoleTemplateRegistry` / Runtime) | Default Landing Path | Visible Sidebar Groups & Items | Hidden Items |
|---|---|---|---|
| **Super Admin** (`superadmin`) | `/admin/dashboard` | Full `adminMenu` (12 top-level nodes across 4 groups). | Entire `userMenu`, `ActiveStoreIndicator`, Header `POS` button, Profile `Dashboard Preferences` & `Manage Subscriptions`. |
| **Store Owner / Root Admin** (`admin`, `is_account_owner: true`) | `/user/dashboard` | All 6 `userMenu` groups & 16 top-level nodes (subject to active subscription `entitlements`). | `adminMenu`; expired owners redirected to `/user/manage-subscription/portal`. |
| **Delegated Store Admin** (`system_preset_admin`, `is_sub_user: true`) | `/user/dashboard` | Same as Store Owner **EXCEPT** Account-Owner-only items. | `Stores` (`/user/store`), `Subscription` (`/user/manage-subscription/portal`), `Settings > Payment Methods`, `Settings > Backup & Restore`, Profile `Manage Subscriptions`. |
| **Manager** (`system_preset_manager`) | `/user/dashboard` | **Overview:** `Dashboard`, `Notifications`. **Sales & POS:** `Sales` (`Sales`, `Sale Returns`, `Quotations`). **Catalog & Inventory:** `Products` (all 7), `Inventory` (`Warehouses` [view], `Adjustments`, `Transfers`). **Purchases, Finance & People:** `Purchases` (`Purchases`, `Purchase Returns`), `Expenses` (`Expenses`), `People` (`Customers`, `Suppliers`). **Analytics & Data:** `Reports` (`Warehouse Reports`, `Sale Reports`, `Stock Reports`, `Top Selling Products`, `Stock Alerts`), `Import Wizard`, `Lifecycle & Approvals`. | `Expense Categories`, `Users`, `Roles & Permissions`, `Messaging & Templates`, `Settings`, `Stores`, `Subscription`, `Purchase Reports` / `Profit & Loss` / `Custom Builder` / `Custom Export`. |
| **POS Operator / Cashier** (`system_preset_pos_operator`) | `/user/dashboard` (or `/user/pos` if no `view_dashboard`) | **Overview:** `Dashboard`, `Notifications`. **Sales & POS:** `Sales` (`Sales`, `Sale Returns`). **Catalog & Inventory:** `Products` (`Products` only), `Inventory` (`Warehouses` [view] — *Wait: Cashiers hold `view_warehouses` for POS dropdown! See §11*). **Purchases, Finance & People:** `People` (`Customers` only). *(Header `POS` button visible; `Dashboard Preferences` in Profile menu).* | `Quotations`, `Product Categories`/`Brands`/`Units`/`Variations`/`Print Barcode`, `Adjustments`, `Transfers`, `Purchases`, `Expenses`, `Suppliers`, `Users`, `Reports`, `Import Wizard`, `Lifecycle & Approvals`, `Roles`, `Messaging`, `Settings`, `Stores`, `Subscription`. |
| **Inventory Staff** (`system_preset_inventory_staff`) | `/user/dashboard` | **Overview:** `Dashboard`, `Notifications`. **Catalog & Inventory:** `Products` (all 7), `Inventory` (`Warehouses` [view], `Adjustments`, `Transfers`). **Purchases, Finance & People:** `Purchases` (`Purchases`, `Purchase Returns`), `People` (`Suppliers` only). **Analytics & Data:** `Reports` (`Warehouse Reports`, `Stock Reports`, `Top Selling Products`, `Stock Alerts`), `Import Wizard`. | `POS`, `Sales`, `Sale Returns`, `Quotations`, `Customers`, `Expenses`, `Users`, `Sale/Purchase/Profit-Loss/Register/Customer/Custom Reports`, `Lifecycle & Approvals`, `Roles`, `Messaging`, `Settings`, `Stores`, `Subscription`. |
| **Accountant** (`system_preset_accountant`) | `/user/dashboard` | **Overview:** `Dashboard`, `Notifications`. **Sales & POS:** `Sales` (`Sales`, `Sale Returns`, `Quotations`). **Catalog & Inventory:** `Products` (`Products` only), `Inventory` (`Warehouses` [view]). **Purchases, Finance & People:** `Purchases` (`Purchases`, `Purchase Returns`), `Expenses` (`Expenses`, `Expense Categories`), `People` (`Customers`, `Suppliers`). **Analytics & Data:** `Reports` (all 13 reports including `Profit & Loss`, `Purchase Reports`, `Customer/Supplier Reports`, `Custom Builder`, `Custom Export`), `Lifecycle & Approvals`. | `POS`, `Product Categories`/`Brands`/`Units`/`Variations`/`Print Barcode`, `Adjustments`, `Transfers`, `Users`, `Import Wizard`, `Roles`, `Messaging`, `Settings`, `Stores`, `Subscription`. |
| **Limited Custom Role** (e.g., `VIEW_SALES_REPORTS` only) | First valid route (`/user/report/report-sale`) | **Overview:** `Notifications`. **Analytics & Data:** `Reports` (`Sale Reports` only). | All other groups & items. |
| **Roleless / Zero-Permission** | `/user/access-pending` | None (`PendingRoleAssignmentPage`). | Full workspace hidden. |

> **Important Cashier / Accountant `Warehouses` Check:**  
> In `RoleTemplateRegistry`, `system_preset_pos_operator` and `system_preset_accountant` hold `view_warehouses` so warehouse dropdowns populate in POS and Reports—they do NOT create/edit warehouses. Under current `asideConfig.js`, they **already** see `Warehouse` in the sidebar! Keeping `permission: [VIEW_WAREHOUSES, CREATE_WAREHOUSES, EDIT_WAREHOUSES, DELETE_WAREHOUSES, MANAGE_WAREHOUSES]` preserves current visibility (or optionally `CREATE/EDIT/DELETE/MANAGE_WAREHOUSES` can be evaluated later if read-only roles shouldn't see the `Warehouses` management table; in Phases 1–3 we preserve current `VIEW_WAREHOUSES` visibility so no existing functionality is hidden unexpectedly).

---

## 4. Exact Parent Menu & Submenu Labels

### 4A. Store Workspace (`userMenu`) Labels (English `en.json` Targets)

- **Group Headers:** `Overview`, `Sales & POS`, `Catalog & Inventory`, `Purchases, Finance & People`, `Analytics, Data & Governance`, `Store & Configuration`
- **Overview:** `Dashboard`, `Notifications`
- **Sales:** `Sales`, `Sale Returns`, `Quotations`
- **Products:** `Products`, `Product Categories`, `Variations`, `Brands`, `Units`, `Base Units`, `Print Barcode`
- **Inventory:** `Warehouses`, `Adjustments`, `Transfers`
- **Purchases:** `Purchases`, `Purchase Returns`
- **Expenses:** `Expenses`, `Expense Categories`
- **People:** `Customers`, `Suppliers`, `Users`
- **Reports:** `Warehouse Reports`, `Sale Reports`, `Stock Reports`, `Purchase Reports`, `Profit & Loss`, `Register Report`, `Top Selling Products`, `Stock Alerts`, `Customer Reports`, `Best Customers`, `Supplier Reports`, `Custom Report Builder`, `Custom Data Export`
- **Standalone under Analytics, Data & Governance:** `Import Wizard`, `Lifecycle & Approvals`
- **Store & Configuration:** `Roles & Permissions`; **Messaging & Templates** (`Email Templates`, `SMS Templates`, `SMS Gateway`); **Settings** (`General Settings`, `Prefixes`, `Receipt Settings`, `Taxes`, `POS Settings`, `POS Display Order`, `Dual Screen Settings`, `Payment Methods`, `Form Field Settings`, `Dashboard Customization`, `Dashboard Preferences`, `Backup & Restore`); `Stores`; `Subscription`

### 4B. Super Admin (`adminMenu`) Labels (English `en.json` Targets)

- **Group Headers:** `SaaS Overview`, `SaaS Management`, `Platform Control`, `System & Content`
- **SaaS Overview:** `Dashboard`, `Notifications`
- **SaaS Management:** `Users & Tenants`; **Plans & Offers** (`Plans`, `Private Offers`); **Billing & Subscriptions** (`Subscriptions`, `Cash Payments`, `Transactions`, `Subscription Audit Logs`)
- **Platform Control:** **Modules & Entitlements** (`Modules`, `Features`, `Tenant Overrides`)
- **System & Content:** **Front CMS** (`Hero Section`, `Services`, `Partners`, `Why Choose Us`, `Testimonials`, `FAQs`, `Features`, `Steps`, `Legal Pages`); `Inquiries`; **Localization** (`Currencies`, `Languages`); **Platform Settings** (`General Settings`, `Auth & Security`, `Trial Settings`, `Payment Gateways`, `Mail & SMTP`)

---

## 5. Current Label → Proposed Label Mapping

| Context | Current Label (`asideConfig.js` / `en.json`) | Proposed Label | Disposition | Rationale |
|---|---|---|---|---|
| Store | `Dashboard` (`dashboard.title`) | `Dashboard` | Kept unchanged | Standard, concise. |
| Store | `Notifications` (`notifications.title`) | `Notifications` | Kept unchanged | Clear and standard. |
| Store | `Products` (`products.title`) + 7 children | `Products` + same 7 child labels | Kept unchanged | Well-understood catalog terminology. |
| Store | `Adjustments` (`adjustments.title`) | `Adjustments` | Grouped under submenu (`Inventory`) | Logical inventory action. |
| Store | `Transfers` (`transfers.title`) | `Transfers` | Grouped under submenu (`Inventory`) | Logical inventory action. |
| Store | `Warehouse` (`warehouse.title`) | `Warehouses` | Renamed + Grouped under submenu (`Inventory`) | Matches plural convention of all sibling entity lists. |
| Store | `Quotations` (`quotations.title`) | `Quotations` | Grouped under submenu (`Sales`) | Quotations convert directly into Sales. |
| Store | `Purchases Returns` (`purchases.return.title`) | `Purchase Returns` | Renamed | Fixes double plural ("Purchases Returns"). |
| Store | `Sales Returns` (`sales-return.title`) | `Sale Returns` | Renamed | Aligns with `Sale Reports` and `Purchase Returns`. |
| Store | `Peoples` (`pepole.title`) | `People` | Renamed | Fixes English grammar error and misspelled locale key. |
| Store | `Roles/Permissions` (`roles.permissions.title`) | `Roles & Permissions` | Renamed | Consistent punctuation with `"Backup & Restore"`, `"Lifecycle & Approvals"`. |
| Store | `Templates` (`template.title`) | `Messaging & Templates` | Renamed | Menu includes `SMS API` gateway config, not just templates. |
| Store | `SMS API` (`sms-api.title`) | `SMS Gateway` | Renamed | Replaces developer jargon `"API"` with business term. |
| Store | `Warehouse Reports`, `Sale Reports`, `Stock Reports`, `Purchase Reports` | Same 4 labels | Kept unchanged | Explicit requirement; matches `ReportsSecondaryNav`. |
| Store | `Custom Report Builder`, `Custom Data Export`, `Import Wizard` | Same labels (localized via `en.json` keys) | Kept labels; `Import Wizard` Moved | Adds i18n keys; moves `Import Wizard` out of `Reports`. |
| Store | `Settings` (child inside `Settings` parent) | `General Settings` | Renamed | Eliminates `Settings > Settings`; matches `SettingsDashboardCards`. |
| Store | `POS settings` (`pos.settings.title`) | `POS Settings` | Renamed | Fixes lowercase `"s"` inconsistency. |
| Store | `Prefixes`, `Receipt Settings`, `Taxes`, `POS Display Order`, `Backup & Restore`, `Dashboard Preferences`, `Dashboard Customization`, `Form Field Settings` | Same labels | Kept unchanged | Clear and aligned with requirements. |
| Store | `Lifecycle & Approvals` (literal) | `Lifecycle & Approvals` (localized) | Moved out of `Settings` | Prevents non-admin Managers/Accountants from seeing a 1-item `Settings` menu. |
| Store | `Dual Screen Settings`, `Payment Methods` | Same labels | Grouped under submenu (`Settings`) | Both are store configuration pages, reducing top-level bloat. |
| Store | `Stores` (`store.title`), `Subscription` (`subscription.portal.title`) | `Stores`, `Subscription` | Kept unchanged | High-visibility owner controls. |
| Store | `Auth Settings`, `Trial Settings` (in `userMenu`) | *(Removed from `userMenu`)* | Moved/Fixed (Super Admin only) | Dead/broken cross-shell links to `/admin/*`. |
| Super Admin | `Users` (`users.title`) | `Users & Tenants` | Renamed | Distinguishes tenant/platform user management from Store staff. |
| Super Admin | `Subscription Audit Trail` | `Subscription Audit Logs` | Renamed + Grouped (`Billing & Subscriptions`) | Matches domain terminology & `SubscriptionAuditLogs`. |
| Super Admin | `Why choose us!` (`front-cms.why.choose.us.title`) | `Why Choose Us` | Renamed + Grouped (`Front CMS`) | Removes exclamation mark and fixes Title Case. |
| Super Admin | `Step` (`front.cms.step.title`) | `Steps` | Renamed + Grouped (`Front CMS`) | Matches plural siblings (`Services`, `Partners`, `FAQs`, `Features`). |
| Super Admin | `Pages` (`front-cms.pages.title`) | `Legal Pages` | Renamed + Grouped (`Front CMS`) | Clarifies destination (Terms, Privacy, Refund policies). |
| Super Admin | `Auth Settings`, `Trial Settings`, `Settings`, `Payment Settings`, `Mail Settings` | `Platform Settings` → `General Settings`, `Auth & Security`, `Trial Settings`, `Payment Gateways`, `Mail & SMTP` | Consolidated & Grouped under submenu | Unifies all 5 platform settings currently split across `adminMenu` and `SettingSidebar.jsx`. |

---

## 6. Current Route → Proposed Menu Location Mapping

Every active route in `routes.js` and `adminRoutes.js` maps cleanly with **zero route renames**:

### 6A. Store Workspace (`routes.js`)

| Route (`/user/...`) | Current Location | Proposed Location | Disposition |
|---|---|---|---|
| `/user/dashboard` | Top (`Platform Overview`) | `Overview > Dashboard` | Kept unchanged (explicit group) |
| `/user/notifications`, `/user/notification-settings` | Top (`Platform Overview`) + Bell | `Overview > Notifications` + Bell | Kept unchanged |
| `/user/pos` | Hidden (`d-none`) + Header `POS` button | Hidden in sidebar + Header `POS` button + `⌘K` | Kept unchanged |
| `/user/sales`, `/user/sales/create`, `/user/sales/edit/:id`, `/user/sales/detail/:id` | `Sales > Sales` | `Sales & POS > Sales > Sales` | Kept unchanged (explicit group) |
| `/user/sale-return`, `/user/sale-return/*`, `/user/sales/return/*` | `Sales > Sales Returns` | `Sales & POS > Sales > Sale Returns` | Renamed |
| `/user/quotations`, `/user/quotations/*` | Top-level `Quotations` | `Sales & POS > Sales > Quotations` | Grouped under submenu (`Sales`) |
| `/user/products`, `/user/products/*` | `Products > Products` | `Catalog & Inventory > Products > Products` | Kept unchanged |
| `/user/product-categories`, `/user/product-categories/:id/products` | `Products > Product Categories` | `Catalog & Inventory > Products > Product Categories` | Kept unchanged |
| `/user/variations` | `Products > Variations` | `Catalog & Inventory > Products > Variations` | Kept unchanged |
| `/user/brands` | `Products > Brands` | `Catalog & Inventory > Products > Brands` | Kept unchanged |
| `/user/units` | `Products > Units` | `Catalog & Inventory > Products > Units` | Kept unchanged |
| `/user/base-units` | `Products > Base Units` | `Catalog & Inventory > Products > Base Units` | Kept unchanged |
| `/user/print/barcode` | `Products > Print Barcode` | `Catalog & Inventory > Products > Print Barcode` | Kept unchanged |
| `/user/warehouses`, `/user/warehouse/create\|edit\|detail` | Top-level `Warehouse` (`items` bug `/user/warehouse`) | `Catalog & Inventory > Inventory > Warehouses` | Renamed + Grouped under submenu |
| `/user/adjustments`, `/user/adjustments/*` | Top-level `Adjustments` | `Catalog & Inventory > Inventory > Adjustments` | Grouped under submenu |
| `/user/transfers`, `/user/transfers/*` | Top-level `Transfers` | `Catalog & Inventory > Inventory > Transfers` | Grouped under submenu |
| `/user/purchases`, `/user/purchases/*` | `Purchases > Purchases` | `Purchases, Finance & People > Purchases > Purchases` | Kept unchanged |
| `/user/purchase-return`, `/user/purchase-return/*`, `/user/purchases/return/*` | `Purchases > Purchases Returns` | `Purchases, Finance & People > Purchases > Purchase Returns` | Renamed |
| `/user/expenses`, `/user/expenses/*` | `Expenses > Expenses` | `Purchases, Finance & People > Expenses > Expenses` | Kept unchanged |
| `/user/expense-categories` | `Expenses > Expense Categories` | `Purchases, Finance & People > Expenses > Expense Categories` | Kept unchanged |
| `/user/customers`, `/user/customers/*` | `Peoples > Customers` | `Purchases, Finance & People > People > Customers` | Parent renamed |
| `/user/suppliers`, `/user/suppliers/*`, `/user/suppliers/:id/ledger` | `Peoples > Suppliers` | `Purchases, Finance & People > People > Suppliers` | Parent renamed |
| `/user/users`, `/user/users/*` | `Peoples > Users` | `Purchases, Finance & People > People > Users` | Parent renamed |
| `/user/report/report-warehouse` | `Reports > Warehouse Reports` + `ReportsSecondaryNav` | `Analytics, Data & Governance > Reports > Warehouse Reports` + `ReportsSecondaryNav` | Kept unchanged |
| `/user/report/report-sale` | `Reports > Sale Reports` + `ReportsSecondaryNav` | `Analytics, Data & Governance > Reports > Sale Reports` + `ReportsSecondaryNav` | Kept unchanged |
| `/user/report/report-stock`, `/user/report/report-detail-stock/:id` | `Reports > Stock Reports` + `ReportsSecondaryNav` | `Analytics, Data & Governance > Reports > Stock Reports` + `ReportsSecondaryNav` | Kept unchanged |
| `/user/report/report-purchase` | `Reports > Purchase Reports` + `ReportsSecondaryNav` | `Analytics, Data & Governance > Reports > Purchase Reports` + `ReportsSecondaryNav` | Kept unchanged |
| `/user/report/profit-loss` | **Orphan** (Dashboard link only) | `Analytics, Data & Governance > Reports > Profit & Loss` (+ `ReportsSecondaryNav` "More") | Restored to sidebar |
| `/user/report/register` | **Orphan** (Unreachable) | `Analytics, Data & Governance > Reports > Register Report` (+ `ReportsSecondaryNav` "More") | Restored to sidebar |
| `/user/report/report-top-selling-products` | **Orphan** (Unreachable) | `Analytics, Data & Governance > Reports > Top Selling Products` | Restored to sidebar |
| `/user/report/report-product-quantity` | **Orphan** (Unreachable) | `Analytics, Data & Governance > Reports > Stock Alerts` | Restored to sidebar |
| `/user/report/customers`, `/user/report/customers/details/:id` | **Orphan** (Unreachable) | `Analytics, Data & Governance > Reports > Customer Reports` | Restored to sidebar |
| `/user/report/best-customers` | **Orphan** (Unreachable) | `Analytics, Data & Governance > Reports > Best Customers` | Restored to sidebar |
| `/user/report/suppliers`, `/user/report/suppliers/details/:id` | **Orphan** (Ledger link only) | `Analytics, Data & Governance > Reports > Supplier Reports` | Restored to sidebar |
| `/user/report/custom-builder` | `Reports > Custom Report Builder` | `Analytics, Data & Governance > Reports > Custom Report Builder` | Kept unchanged |
| `/user/report/custom-export` | `Reports > Custom Data Export` | `Analytics, Data & Governance > Reports > Custom Data Export` | Kept unchanged |
| `/user/import-wizard` | `Reports > Import Wizard` | `Analytics, Data & Governance > Import Wizard` | Moved out of `Reports` |
| `/user/lifecycle-governance` | `Settings > Lifecycle & Approvals` | `Analytics, Data & Governance > Lifecycle & Approvals` | Moved out of `Settings` |
| `/user/roles`, `/user/roles/*` | Top-level `Roles/Permissions` | `Store & Configuration > Roles & Permissions` | Renamed |
| `/user/email-templates`, `/user/email-templates/:id` | `Templates > Email Templates` | `Store & Configuration > Messaging & Templates > Email Templates` | Parent renamed |
| `/user/sms-templates`, `/user/sms-templates/:id` | `Templates > SMS Templates` | `Store & Configuration > Messaging & Templates > SMS Templates` | Parent renamed |
| `/user/sms-api` | `Templates > SMS API` | `Store & Configuration > Messaging & Templates > SMS Gateway` | Renamed |
| `/user/settings` | `Settings > Settings` + `SettingsSecondaryNav` | `Store & Configuration > Settings > General Settings` + `SettingsSecondaryNav` | Renamed |
| `/user/prefixes` | `Settings > Prefixes` + `SettingsSecondaryNav` | `Store & Configuration > Settings > Prefixes` + `SettingsSecondaryNav` | Kept unchanged |
| `/user/receipt-settings` | `Settings > Receipt Settings` + `SettingsSecondaryNav` | `Store & Configuration > Settings > Receipt Settings` + `SettingsSecondaryNav` | Kept unchanged |
| `/user/taxes` | `Settings > Taxes` + `SettingsSecondaryNav` | `Store & Configuration > Settings > Taxes` + `SettingsSecondaryNav` | Kept unchanged |
| `/user/pos-settings` | `Settings > POS settings` + `SettingsSecondaryNav` | `Store & Configuration > Settings > POS Settings` + `SettingsSecondaryNav` | Renamed |
| `/user/pos-display-order` | `Settings > POS Display Order` + `SettingsSecondaryNav` | `Store & Configuration > Settings > POS Display Order` + `SettingsSecondaryNav` | Kept unchanged |
| `/user/dual-screen-settings` | Top-level `Dual Screen Settings` | `Store & Configuration > Settings > Dual Screen Settings` + `SettingsSecondaryNav` | Grouped under `Settings` |
| `/user/payment-methods` | Top-level `Payment Methods` | `Store & Configuration > Settings > Payment Methods` + `SettingsSecondaryNav` | Grouped under `Settings` |
| `/user/form-field-settings` | `Settings > Form Field Settings` | `Store & Configuration > Settings > Form Field Settings` + `SettingsSecondaryNav` | Added to `SettingsSecondaryNav` |
| `/user/dashboard-customization` | `Settings > Dashboard Customization` + `SettingsSecondaryNav` | `Store & Configuration > Settings > Dashboard Customization` + `SettingsSecondaryNav` | Fixed permission & double bar |
| `/user/dashboard-preferences` | `Settings > Dashboard Preferences` + Profile + `SettingsSecondaryNav` | Profile Menu (all staff) + `Settings > Dashboard Preferences` (`MANAGE_SETTING`) | Fixed permission & double bar |
| `/user/backup-restore` | `Settings > Backup & Restore` + `SettingsSecondaryNav` | `Store & Configuration > Settings > Backup & Restore` + `SettingsSecondaryNav` | Kept unchanged (Owner only) |
| `/user/store` | Top-level `Stores` | `Store & Configuration > Stores` | Kept top-level (Owner only) |
| `/user/manage-subscription/portal` (+ `/plans`, `/offers`, `/upgrade`, `/compare-plan/:id`) | Top-level `Subscription` + Profile + Banner | `Store & Configuration > Subscription` (Unified Portal; `App.js` redirect fixed to `/portal`) | Kept top-level (Owner only) |
| `/user/customer-display`, `/user/profile/edit`, `/user/payment`, `/user/payment-success`, `/user/payment-failed` | Utility / Popup / Callback | Utility / Popup / Callback (excluded from sidebar) | Kept unchanged |

### 6B. Super Admin (`adminRoutes.js`)

| Route (`/admin/...`) | Current Location | Proposed Location | Disposition |
|---|---|---|---|
| `/admin/dashboard` | `Platform Overview > Dashboard` | `SaaS Overview > Dashboard` | Kept unchanged |
| `/admin/notifications`, `/admin/notification-settings` | `Platform Overview > Notifications` + Bell | `SaaS Overview > Notifications` + Bell | Kept unchanged |
| `/admin/users`, `/admin/users/*` | `Platform Overview > Users` | `SaaS Management > Users & Tenants` | Renamed + Moved group |
| `/admin/plans`, `/admin/plans/*` | `Subscriptions & Billing > Plans` | `SaaS Management > Plans & Offers > Plans` | Grouped under submenu |
| `/admin/private-offers` | `Subscriptions & Billing > Private Offers` | `SaaS Management > Plans & Offers > Private Offers` | Grouped under submenu |
| `/admin/subscriptions`, `/admin/cash-payments`, `/admin/transactions`, `/admin/subscription-audit-logs` | 4 flat items in `Subscriptions & Billing` | `SaaS Management > Billing & Subscriptions > *` | Grouped under submenu |
| `/admin/modules`, `/admin/features`, `/admin/tenant-entitlements` | 3 flat items in `Modules & Entitlements` | `Platform Control > Modules & Entitlements > *` | Grouped under submenu |
| `/admin/front-cms/*` (all 9 CMS routes + `pages/*`) | `Platform Configuration > Front CMS` (9 topbar tabs) | `System & Content > Front CMS > *` (9 sidebar `SubMenu` items) | Converted to sidebar `SubMenu` |
| `/admin/inquiries` | `Platform Configuration > Inquiries` | `System & Content > Inquiries` | Moved group |
| `/admin/currencies`, `/admin/languages`, `/admin/languages/:id` | 2 flat items in `Platform Configuration` | `System & Content > Localization > Currencies` / `Languages` | Grouped under submenu |
| `/admin/settings`, `/admin/auth-settings`, `/admin/trial-settings`, `/admin/payment-settings`, `/admin/mail-settings` | `Auth` & `Trial` flat in sidebar + `Settings` (`Payment`/`Mail` only in `SettingSidebar`) | `System & Content > Platform Settings > General Settings / Auth & Security / Trial Settings / Payment Gateways / Mail & SMTP` (synced with `SettingSidebar`) | Consolidated into submenu |

---

## 7. Features That Should Remain Top-Level (And Why)

1. **`Dashboard`** (Store & Super Admin): Primary executive landing view and KPI hub; requires zero-click sidebar visibility.
2. **`Notifications`** (Store & Super Admin): Hosts the live unread count badge (`sm-sidebar-notif-badge`) and is universal to all authenticated roles.
3. **`POS` (Header CTA + QuickJump)**: Must remain 1 click away from any store page via the Header `POS` pill (and `⌘K`) without cluttering the sidebar.
4. **`Import Wizard`** (Store — promoted from `Reports`): Imports data across 19 operational and master-data modules; users looking to import products/customers/opening stock do not expect it inside `Reports`.
5. **`Lifecycle & Approvals`** (Store — promoted from `Settings`): Used daily by Managers (`approve`/`view_lifecycle_audit`) and Accountants; keeping it in `Settings` forces non-admin staff to see a misleading 1-item `Settings` menu.
6. **`Roles & Permissions`** (Store): Core security & RBAC access control workspace; distinct from day-to-day store configuration.
7. **`Stores`** (Store Owner only): Multi-branch owners manage store creation, activation, and store profiles frequently; also aligns with `Settings > Manage All Stores`.
8. **`Subscription`** (Store Owner only): Unified billing/quota/plan portal (`/user/manage-subscription/portal`); keeping it top-level guarantees immediate discoverability during trials, grace periods, and quota limits.
9. **Super Admin `Users & Tenants` & `Inquiries`**: Both are high-frequency operational queues (tenant management / lead inquiries) that benefit from single-click top-level access.

---

## 8. Features That Should Become Submenus (And Why)

1. **Store `Inventory` (`Warehouses`, `Adjustments`, `Transfers`):** All three govern physical warehouse stock locations and movements. Grouping them trims 3 top-level items down to 1 cohesive parent while preserving per-child permissions (`adjustments` vs `inventory_management`).
2. **Store `Sales` (`Sales`, `Sale Returns`, `Quotations`):** Quotations convert directly into Sales (`/user/quotations/Create_sale/:id`); placing `Quotations` alongside `Sales` and `Sale Returns` completes the quote-to-cash lifecycle in one submenu.
3. **Store `Settings` absorbing `Dual Screen Settings` & `Payment Methods`:** Both are one-time or infrequent store configuration pages (`pos_management` display config & tender method setup). Moving them into `Settings` (and `SettingsSecondaryNav`) eliminates top-level configuration sprawl while keeping `Stores` and `Subscription` top-level.
4. **Super Admin `Plans & Offers` (`Plans`, `Private Offers`):** Pricing catalog and targeted promotional offers belong to the same commercial pricing workflow.
5. **Super Admin `Billing & Subscriptions` (`Subscriptions`, `Cash Payments`, `Transactions`, `Subscription Audit Logs`):** Consolidates 4 billing/audit queues from 4 top-level rows into 1 clean submenu.
6. **Super Admin `Modules & Entitlements` (`Modules`, `Features`, `Tenant Overrides`):** Consolidates 3 SaaS entitlement registry screens into 1 dedicated `Platform Control` submenu.
7. **Super Admin `Front CMS` (9 CMS sections):** Converting `items[]` from topbar `AsideTopSubMenuItem` into a proper sidebar `SubMenu` eliminates the crowded 9-tab horizontal overflow bar and mobile `"More"` dropdown.
8. **Super Admin `Localization` (`Currencies`, `Languages`) & `Platform Settings` (`General`, `Auth & Security`, `Trial Settings`, `Payment Gateways`, `Mail & SMTP`):** Eliminates the split where `Auth`/`Trial` appeared in the sidebar while `Payment`/`Mail` were hidden inside `SettingSidebar.jsx`.

---

## 9. Duplicate Navigation Elements to Remove or Consolidate

| Duplicate Element | Current Locations | Proposed Consolidation | Impact |
|---|---|---|---|
| **Store Switcher** | (1) Sidebar header `.sm-sidebar-store-bar` (`asideMenu.js` L286–358) AND (2) Top header `ActiveStoreIndicator.jsx` | **Remove `.sm-sidebar-store-bar` from `asideMenu.js`**, keeping `ActiveStoreIndicator` in the sticky top navbar. | Reclaims ~92px of vertical sidebar height; works even when sidebar is collapsed (`80px`) or on mobile without opening the drawer. *(Update `sidebarMenuLabels.test.js` store-switcher assertion accordingly.)* |
| **Broken Cross-Shell Settings in `userMenu`** | `Auth Settings` & `Trial Settings` duplicated in both `userMenu` and `adminMenu` (`asideConfig.js`) | **Remove from `userMenu`** completely; keep exclusively in `adminMenu > Platform Settings`. | Eliminates dead `/admin/*` redirects for store admins. *(Update `authSettingsMenuEntitlement.test.js`.)* |
| **Double Horizontal Bars on Settings Pages** | `AsideTopSubMenuItem` + `SettingsSecondaryNav` both render on `/user/dashboard-preferences` & `/user/dashboard-customization` | **Synchronize `AsideTopSubMenuItem` exclusion list** with `MasterLayout`'s `isSettingsRoute` + `isReportRoute` (or retire redundant `items`/`subMenu` echo in `AsideTopSubMenuItem` once `Front CMS` moves to sidebar `SubMenu`). | Eliminates stacked duplicate horizontal navigation bars. |
| **Triple Store Settings Nav (`Settings` submenu vs `SettingsSecondaryNav` vs `SettingsDashboardCards`)** | 11 items in sidebar vs 9 pills in `SettingsSecondaryNav` vs 10 large cards in `SettingsDashboardCards` | **Align `SettingsSecondaryNav` to cover all 12 Settings sub-pages** (filtered by `isMenuEntryAllowed`), and make `SettingsDashboardCards` **collapsible or compact** (and entitlement/role-filtered!) on `/user/settings` so Store Profile & General Settings appear immediately above the fold. | Single source of truth across sidebar, secondary bar, and hub cards; zero unauthorized cards. |
| **Dual Super Admin Settings Nav** | `Auth` & `Trial` in sidebar + `SettingSidebar`; `Payment` & `Mail` only in `SettingSidebar` | **Mirror all 5 items in `adminMenu > Platform Settings` SubMenu** AND keep `SettingSidebar` as an optional in-card secondary nav (or keep synced 1:1). | Complete 1:1 discoverability in sidebar and `⌘K` Quick Jump. |
| **Dual Subscription Upgrade Redirect** | `App.js` redirects expired owners to `/user/manage-subscription/upgrade` while portal lives at `/user/manage-subscription/portal` | **Update `App.js` `allowedPaths` and expired redirect to `/user/manage-subscription/portal`**; deprecate/remove dead `components/manage-subscription/index.jsx` (keeping `/upgrade` and `/compare-plan/:id` routes working). | Unified subscription portal experience. |

---

## 10. Mobile Navigation Structure (`< 1200px` / `< 768px` / `< 576px`)

1. **Off-Canvas Drawer (`stockmate-theme.css` L1622–1683 — Preserved):**
   - Triggered by the top-left hamburger button in `MasterLayout.js` (`d-xl-none`).
   - Slides in as a `265px` (`max-width: min(85vw, 265px)`) fixed drawer (`100dvh`) with `.bg-overlay` backdrop, close button (`.sm-sidebar-mobile-close`), and auto-close on `location.pathname` change.
   - **Enhancements:** Add `Escape` key handler, `aria-expanded` on group headers & `SubMenu` toggles, `role="dialog"` / `aria-modal="true"` when open on `<1200px`, and `inert` / `visibility: hidden` when closed off-canvas so keyboard focus cannot tab into hidden drawer links.
2. **Mobile Top Header (`< 768px`):**
   - Left: Hamburger (`d-xl-none`) + `+` Quick Create (`AsideTopSubMenuItem`).
   - Center/Right: Compact `ActiveStoreIndicator` (store name only, `max-width: 146px`, dropdown spans full width `left: 12px; right: 12px`), `QuickJumpSearch` icon trigger opening mobile overlay search bar, `POS` CTA button, Notification Bell, and User Avatar dropdown.
   - Removing `AsideTopSubMenuItem`'s redundant CMS mobile dropdown (`Front CMS` moves to sidebar drawer) simplifies the mobile header down to clean utility controls.
3. **Mobile Secondary Bars (`ReportsSecondaryNav` & `SettingsSecondaryNav`):**
   - Retain existing `ModuleSecondaryNav.css` responsive wrap (`@media (max-width: 991px)`) where the horizontally scrollable pill strip (`overflow-x: auto`) stacks cleanly below the Warehouse selector / Module badge.

---

## 11. Permission & Subscription/Module Visibility Rules

1. **Single Authoritative Filter (`isMenuEntryAllowed` in `asideConfig.js`):**
   - Every sidebar item, `SubMenu` item, `ReportsSecondaryNav` item, `SettingsSecondaryNav` item, `SettingsDashboardCards` item, and `QuickJumpSearch` entry MUST pass `isMenuEntryAllowed(entry, permissions, allConfigData, loginUser)`.
   - Rules enforced in order:
     1. `superAdminOnly` → only `ROLES.SUPER_ADMIN` or `allConfigData.is_super_admin === true`.
     2. `accountOwnerOnly` → only `ROLES.ADMIN && !is_sub_user && is_account_owner !== false` (or Super Admin).
     3. `adminOnly` → only `ROLES.ADMIN` (or Super Admin).
     4. `featureKey` / `planFeature` → blocked when `allConfigData.is_expired === true` or `allConfigData.entitlements[key] === false` (Super Admin exempt).
     5. `permission` → `hasPermissionAccess(entry.permission, permissions)`.
2. **Submenu Granular Inheritance:**
   - Parent `SubMenu` items keep `permission: ""` and `planFeature: undefined` (or omit them) and compute visibility dynamically from `subMenu.filter(child => isMenuEntryAllowed(...))`. If `0` children are allowed, the parent `SubMenu` is omitted automatically.
   - Example: `Inventory` SubMenu (`Warehouses`, `Adjustments`, `Transfers`) checks `inventory_management` on `Warehouses` & `Transfers` and `adjustments` on `Adjustments`. If a plan disables `adjustments` but enables `inventory_management`, `Inventory` stays visible with `Warehouses` + `Transfers`!
3. **Specific Permission Alignments Required in Implementation:**
   - `DashboardPreferences`: `permission: ""` in `routes.js` and Header Profile menu; in sidebar/secondary nav, only show inside `Settings` when `MANAGE_SETTING` is present (so non-admin staff use the Profile Menu & Dashboard button without seeing an empty/single-item `Settings` sidebar menu).
   - `DashboardCustomization`: align sidebar & `SettingsSecondaryNav` permission to `[Permissions.MANAGE_DASHBOARD, Permissions.MANAGE_SETTING]` (matching `routes.js` & `routes/api.php`).
   - `PaymentMethod`: align backend `routes/api.php` L552 or frontend `routes.js`/`asideConfig.js` — recommended: keep `adminOnly: true` (Account Owner only) in UI AND tighten `routes/api.php` `payment-methods` mutations (`store`, `update`, `destroy`, `changeStatus`) to `role:superadmin|admin` (or allow `MANAGE_SETTING` in both UI & API; **confirming with user: recommended is keeping Account Owner only if `payment-methods` is financial tender setup, or `manage_setting` if delegated admins should manage it**).
   - `HeaderAllButton.js` (`Close POS`): replace legacy `mapPermissionToRoute` with `resolveDefaultWorkspacePath(config, allConfigData, loginUser)` and check `config.includes(Permissions.VIEW_POS_SCREEN) || config.includes(Permissions.MANAGE_POS_SCREEN)` for single-permission Cashiers.

---

## 12. Phase 1–3 Implementation Breakdown, Affected Files & Regression Risks

| Phase | Scope & Tasks | Affected Files (Planned) | Regression Risks & Mitigation |
|---|---|---|---|
| **Phase 1: Critical Fixes & RBAC / Redirect Parity** *(Must Fix)* | 1. Fix `App.js` expired redirect (`/user/manage-subscription/portal`) & `allowedPaths`.<br>2. Remove `Auth Settings` & `Trial Settings` from `userMenu` in `asideConfig.js`.<br>3. Fix `DashboardPreferences` & `DashboardCustomization` permission parity in `asideConfig.js`, `MasterLayout.js`, `SettingsSecondaryNav.jsx`.<br>4. Filter `SettingsDashboardCards.jsx` via `isMenuEntryAllowed`.<br>5. Sync `AsideTopSubMenuItem.js` exclusion list with `MasterLayout.js` (`isSettingsRoute` / `isReportRoute`).<br>6. Replace raw DOM listener leak & `"reports"` search hack in `asideMenu.js` with React-controlled `openSubMenus` state and segment-aware active matching.<br>7. Update `HeaderAllButton.js` `Close POS` fallback to `resolveDefaultWorkspacePath`.<br>8. Align `PaymentMethod` UI/API policy (pending owner decision: Account Owner vs `manage_setting`). | `resources/pos/src/App.js`<br>`resources/pos/src/config/asideConfig.js`<br>`resources/pos/src/components/MasterLayout.js`<br>`resources/pos/src/components/sidebar/asideMenu.js`<br>`resources/pos/src/components/sidebar/asideTopSubMenuItem.js`<br>`resources/pos/src/components/navigation/SettingsSecondaryNav.jsx`<br>`resources/pos/src/components/settings/SettingsDashboardCards.jsx`<br>`resources/pos/src/frontend/components/header/HeaderAllButton.js`<br>*(Optional API alignment: `routes/api.php`)*<br>Tests: `authSettingsMenuEntitlement.test.js`, `rbacSidebarAndRouteAuthorizationUi.test.js` | **Risk:** `authSettingsMenuEntitlement.test.js` currently asserts `Auth Settings` appears in `userMenu` when `entitlements.auth_settings === true`. **Mitigation:** Update test to verify `/admin/*` routes are strictly excluded from `userMenu`.<br>**Risk:** Controlled `SubMenu` state in `react-pro-sidebar` behaves slightly differently on initial mount. **Mitigation:** Unit test expand/collapse on route load, search input, and route transitions (`/sales` ↔ `/sale-return`). |
| **Phase 2: Information Architecture & Submenu Reorganization** *(High Priority)* | 1. Apply 6 explicit `group` labels across all `userMenu` entries.<br>2. Group `Inventory` (`Warehouses`, `Adjustments`, `Transfers`), `Sales` (`Sales`, `Sale Returns`, `Quotations`), and move `Import Wizard` & `Lifecycle & Approvals` under `Analytics, Data & Governance`.<br>3. Move `Dual Screen Settings` & `Payment Methods` into `Settings` submenu + `SettingsSecondaryNav.jsx` + `Form Field Settings` into `SettingsSecondaryNav.jsx`.<br>4. Restore all 7 orphaned reports to `Reports` submenu (retaining top 4 first) + add `"More"` dropdown in `ReportsSecondaryNav.jsx` (optional or keep top 4 clean pills + sidebar access).<br>5. Streamline `Settings.js` (`SettingsDashboardCards` collapsible/compact).<br>6. Reorganize `adminMenu` into 4 groups with `Plans & Offers`, `Billing & Subscriptions`, `Modules & Entitlements`, `Front CMS` (sidebar `SubMenu`), `Localization`, and `Platform Settings` (all 5 settings).<br>7. Remove duplicate `.sm-sidebar-store-bar` from `asideMenu.js` (relying on `ActiveStoreIndicator`). | `resources/pos/src/config/asideConfig.js`<br>`resources/pos/src/components/sidebar/asideMenu.js`<br>`resources/pos/src/components/sidebar/asideTopSubMenuItem.js`<br>`resources/pos/src/components/navigation/SettingsSecondaryNav.jsx`<br>`resources/pos/src/components/navigation/ReportsSecondaryNav.jsx`<br>`resources/pos/src/components/settings/Settings.js`<br>`resources/pos/src/components/settings/SettingsDashboardCards.jsx`<br>Tests: `sidebarMenuLabels.test.js`, `rbacSidebarAndRouteAuthorizationUi.test.js`, `phase2SuperAdminUi.test.js` | **Risk:** Existing Jest tests check `item.name` (`"Pepoles"`, `"dual-screen-settings"`, `"payment-methods"`) and `.sm-sidebar-store-toggle` in `asideMenu.js`. **Mitigation:** Preserve internal `name` slugs where safe or update tests in lockstep; update `sidebarMenuLabels.test.js` after removing duplicate sidebar store switcher.<br>**Risk:** Long `Reports` (13 items) or `Settings` (12 items) submenu scroll height. **Mitigation:** Keep `overscroll-behavior: contain` independent sidebar scroll and collapsed groups. |
| **Phase 3: Label Polish, i18n, QuickJump & Accessibility** *(Optional Improvement)* | 1. Add missing `en.json` + sibling locale keys (`bn.json`, `ar.json`, etc.) and update labels (`People`, `Warehouses`, `Purchase Returns`, `Sale Returns`, `POS Settings`, `Roles & Permissions`, `Messaging & Templates`, `SMS Gateway`, `General Settings`, `Why Choose Us`, `Steps`, `Legal Pages`, `Users & Tenants`).<br>2. Enhance `QuickJumpSearch.jsx` (`extractAuthorizedQuickJumpItems`) to index Super Admin `Platform Settings` & `Front CMS` sub-routes + aliases.<br>3. Add `aria-expanded`, mobile drawer `role="dialog"` / `Escape` / `inert`, and RTL `[dir="rtl"]` `80px` flyout CSS fixes.<br>4. Remove unused `components/manage-subscription/index.jsx` after verifying zero imports. | `resources/pos/src/locales/*.json`<br>`resources/pos/src/config/asideConfig.js`<br>`resources/pos/src/components/header/QuickJumpSearch.jsx`<br>`resources/pos/src/components/sidebar/asideMenu.js`<br>`resources/pos/src/assets/scss/custom/pages/_sidebar.scss`<br>`resources/pos/src/assets/css/stockmate-theme.css`<br>Delete unused `resources/pos/src/components/manage-subscription/index.jsx` | **Risk:** Missing translation keys in non-English locales (`bn.json`, `ar.json`, etc.). **Mitigation:** Add English fallback keys to all 10 locale JSON files and provide Bangla/Arabic translations where needed; `IntlProvider` falls back safely. |

---

## Decision Points Requested Before Implementation Approval

1. **`PaymentMethod` (`/user/payment-methods`) Role Scope:** Keep restricted to **Account Owner (`adminOnly: true`)** (tightening backend `routes/api.php` L552 mutations to match), **OR** allow **Delegated Store Admins** with `MANAGE_SETTING`?
2. **Duplicate Sidebar Store Switcher (`.sm-sidebar-store-bar`):** Confirm removal from `asideMenu.js` in favor of the sticky topbar `ActiveStoreIndicator.jsx` (reclaims ~92px sidebar height).
3. **`ReportsSecondaryNav` Scope:** Keep **only the 4 required core pills** (`Warehouse Reports`, `Sale Reports`, `Stock Reports`, `Purchase Reports`) in the top bar while exposing the other 9 reports in the sidebar `Reports` submenu, **OR** add a `"More Reports ▾"` dropdown on the right of `ReportsSecondaryNav`?
4. **Approval to Proceed:** Please confirm approval of the proposed Super Admin and Store Owner/Admin trees (or request any adjustments) before Phase 1 implementation begins.
