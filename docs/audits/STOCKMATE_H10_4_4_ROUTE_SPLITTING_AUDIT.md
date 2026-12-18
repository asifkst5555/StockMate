# StockMate H10.4.4-A — Admin CRUD Route Splitting Audit (READ-ONLY)

**Audit Worktree:** `/Users/macminim4/Projects/Stock_Mate_H10_4_4_Audit` (`audit/h10-4-4-admin-routes-locales`)  
**Baseline `origin/main` SHA:** `7cd8ea11dbf802f5e6e5be0a3ea8a5ec72170eac` (H10.4.3 PR #12 merged)  
**Target Chunk:** `public/js/chunks/admin-app.79310230.js` (**3,649,516 B** raw / **725,996 B** gz)

---

## 1. Why `admin-app` Is Currently 3.65 MB Raw (726 KB Gzip)

`resources/pos/src/App.js:21` lazily loads `AdminApp` (`admin-app`), which statically imports `route` from `resources/pos/src/routes.js`. While H10.4.1 converted `29` routes (Reports, Email Templates, Subscription Portal, Import/Export, Store Backup, Dashboard) to `React.lazy`, **`83` static eager imports** remain in `routes.js` (`L3–115`). Consequently, a POS cashier visiting `/user/pos` downloads:
- All Sales, Sale Returns, Purchases, and Purchase Returns CRUD pages & modals.
- All Product, Variation, Category, Brand, Unit, BaseUnit, and PrintBarcode pages.
- All Warehouse, Adjustment, Transfer, Quotation, Expense, Customer, Supplier, User, Role, Language, Currency, Store, SMS, and Settings pages.
- Libraries inside `admin-app.79310230.js`: `react-data-table-component` (`rdt_Table`), `react-phone-input-2` + `libphonenumber-js`, `swiper`, `react-select`, and full `lodash` (via `CreateSubProductModal.js:10`).

---

## 2. Route-to-Chunk Dependency Matrix

| Domain Group | `routes.js` Components | Current State | Recommended H10.4.4 State |
|---|---|---|---|
| **POS Checkout & Display** | `PosMainPage`, `PrintData`, `CustomerDisplay` | Eager (`admin-app`) | **Keep Eager** (`admin-app`) — zero extra hop for cashiers |
| **Profile & Notifications** | `UpdateProfile`, `NotificationsPage`, `NotificationSettingsPage` | Eager (`admin-app`) | Keep eager or light shell |
| **Sales & Returns (`9` routes)** | `Sales`, `CreateSale`, `EditSale`, `SaleDetails`, `SaleReturn`, `CreateSaleReturn`, `EditSaleReturn`, `EditSaleReturnFromSale`, `SaleReturnDetails` | Eager (`admin-app`) | **Lazy (`sales` chunk)** |
| **Purchases & Returns (`9` routes)** | `Purchases`, `CreatePurchase`, `EditPurchase`, `PurchaseDetails`, `PurchaseReturn`, `CreatePurchaseReturn`, `EditPurchaseReturn`, `EditPurchaseReturnForm`, `PurchaseReturnDetails` | Eager (`admin-app`) | **Lazy (`purchases` chunk)** |
| **Products & Catalog (`11` routes)** | `Product`, `CreateProduct`, `EditProduct`, `ProductDetail`, `ProductCategory`, `CategoryProductsPage`, `Brands`, `Units`, `BaseUnits`, `Variation`, `PrintBarcode` | Eager (`admin-app`) | **Lazy (`products` chunk)** |
| **Customers & Suppliers (`6` routes)** | `Customers`, `CreateCustomer`, `EditCustomer`, `Suppliers`, `CreateSupplier`, `EditSupplier` | Eager (`admin-app`) | **Lazy (`people` chunk)** |
| **Inventory Ops (`10` routes)** | `Warehouses`, `CreateWarehouse`, `EditWarehouse`, `WarehouseDetail`, `Adjustments`, `CreateAdjustment`, `EditAdjustMent`, `Transfers`, `CreateTransfer`, `EditTransfer` | Eager (`admin-app`) | **Lazy (`inventory-ops` chunk)** |
| **Quotations (`5` routes)** | `Quotations`, `CreateQuotation`, `EditQuotation`, `CreateQuotationSale`, `QuotationDetails` | Eager (`admin-app`) | **Lazy (`quotations` chunk)** |
| **Expenses (`4` routes)** | `Expenses`, `CreateExpense`, `EditExpense`, `ExpenseCategory` | Eager (`admin-app`) | **Lazy (`expenses` chunk)** |
| **Settings, Users, Roles, SMS, Languages (`23` routes)** | `Settings`, `DashboardCustomization`, `FormFieldSetting`, `Prefixes`, `ReceiptSettings`, `Taxes`, `PosSetting`, `PaymentMethod`, `DualScreenSetting`, `Currencies`, `Store`, `Role*`, `User*`, `Language*`, `Sms*` | Eager (`admin-app`) | **Lazy (`settings-admin` / `users-roles` chunks)** |
| **Dashboard, Reports, Email Templates, Subscription, Backup** | `29` existing lazy routes | Already Lazy | **Keep Lazy** |

---

## 3. Security, Permissions & Multi-Tenant Safety

- **No Security Boundary Change:** `AdminApp.js:21-45` (`prepareRoutes(config)`), `ProtectedRoute` (`sharedMethod.js:92`), `SubscriptionAccountGuard`, and Laravel's backend `role_or_permission` / `tenant` middleware remain 100% authoritative.
- **ChunkErrorBoundary & Suspense:** `AdminApp.js` already wraps `<Routes>` in `<ChunkErrorBoundary>` + `<Suspense fallback={<TopProgressBar isLoading={true} />}>` (H10.4.1), so splitting the remaining `77` Admin CRUD routes requires **zero** new routing infrastructure.
- **POS Checkout Stability:** Keeping `PosMainPage`, `PrintData`, and `CustomerDisplay` eager inside `admin-app` guarantees cashiers never hit an extra network chunk fetch when opening `/user/pos` or printing receipts.
