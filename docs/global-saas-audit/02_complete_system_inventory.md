# Document 2 — Complete System Inventory

**Repository:** `/Users/macminim4/Projects/StockMate`  
**Inventory Scope:** Complete backend (`app/`, `routes/`, `database/`), frontend (`resources/pos/src/`), scheduler/jobs, and external integrations observed in source files.

---

## 1. Architectural Dependency Map

```mermaid
flowchart TB
    subgraph Client["React 17 SPA (resources/pos/src)"]
        Login["Auth & Locale Shell (App.js)"]
        TenantUI["Tenant Workspace (AdminApp.js / routes.js)"]
        SadminUI["Super Admin Console (SuperAdminApp.js / adminRoutes.js)"]
        Redux["Redux Store + Axios Burst/Interceptor"]
    end

    subgraph Routing["HTTP Routing & Middleware (app/Http)"]
        WebRoutes["routes/web.php + routes/upgrade.php"]
        ApiRoutes["routes/api.php (auth:sanctum, verified, active_user, check_subscription)"]
        SadminRoutes["routes/sadmin.php (auth:sanctum, role:superadmin)"]
        Webhooks["Public Signed Webhooks (/api/webhooks/*)"]
    end

    subgraph Governance["Cross-Cutting Governance Services"]
        RBAC["RoleResolutionService + UserAuthorizationService + Spatie Permission"]
        Entitlements["PlanFeatureService + EntitlementResolverService + ModuleRegistryService"]
        Subscriptions["SubscriptionLifecycleService + AccessService + QuotaService + TrialService"]
        Lifecycle["LifecycleOrchestratorService + ApprovalWorkflowService + LifecycleAuditService"]
        TenantScope["Multitenantable Global Scope + Store/Warehouse Checks"]
    end

    subgraph Domain["Core Domain Services & Repositories"]
        POS["POS & Sales (SaleRepository, SaleReturnRepository, SalesPaymentRepository)"]
        CashDrawer["Cash Drawer (CashDrawerShiftService, DenominationService)"]
        Inventory["Inventory & Costing (StockMovementService, InventoryCostingService)"]
        Purchasing["Purchasing & Ledger (PurchaseRepository, SupplierLedgerService)"]
        Finance["Expenses & Recurring (ExpenseRepository, RecurringExpenseExecutionService)"]
        Reporting["Reporting & Docs (ProfitCalculationService, UniversalReportService, CustomReportQueryService, DocumentDataService)"]
        ImportExport["Import/Export (ImportOrchestratorService, CustomExportService, ProtectedExportService)"]
        Backup["Backup/Restore (StoreBackupService, SystemBackupService, RestoreOperationalGuard)"]
    end

    subgraph Data["Persistence & Async Runtime"]
        MySQL[("Single MySQL/MariaDB DB (Row-Level tenant_id)")]
        Storage[("Public Uploads + local_protected Private Storage")]
        Queue["Database Queue + Hostinger In-Process Cron (app/Console/Kernel.php)"]
    end

    Client --> WebRoutes & ApiRoutes & SadminRoutes
    ApiRoutes --> RBAC & Entitlements & Subscriptions & TenantScope
    SadminRoutes --> Entitlements & Subscriptions & Backup
    Webhooks --> Subscriptions
    POS & Purchasing & Inventory --> Inventory & Lifecycle
    POS --> CashDrawer
    Finance --> Lifecycle
    Reporting --> POS & Purchasing & Finance & Inventory
    Domain --> MySQL & Storage
    ImportExport & Finance & Reporting --> Queue
```

---

## 2. Business & Platform Modules Inventory

| # | Module | Registry Key (`saas_modules` / `saas_features`) | Backend Controllers | Core Services / Repositories | Frontend Entry (`routes.js` / `adminRoutes.js`) |
|---|---|---|---|---|---|
| 1 | **Dashboard & Analytics** | `core` (core, always enabled) | `DashboardAPIController`, `StoreDashboardController`, `DashboardPreferenceController` | `ProfitCalculationService`, `DashboardPreferenceService` | `dashboard`, `dashboard-customization`, `dashboard-preferences` |
| 2 | **Sales & POS** | `pos` / `pos_management` | `SaleAPIController`, `SalesPaymentAPIController`, `SaleReturnAPIController`, `HoldAPIController`, `QuotationAPIController`, `CouponCodeAPIController`, `PosDisplayOrderController` | `SaleRepository`, `SalesPaymentRepository`, `SaleReturnRepository`, `HoldRepository`, `QuotationRepository`, `CouponCodeRepository`, `SaleIdempotencyService`, `PosDisplayOrderService` | `pos`, `sales/*`, `sale-return/*`, `quotations/*`, `customer-display`, `pos-settings`, `pos-display-order`, `dual-screen-settings` |
| 3 | **Cash Drawer & Terminals** | *Unregistered* (uses `plan_feature:pos_management`) | `POSRegisterAPIController`, `CashDrawerShiftAPIController`, `CashDrawerDeviceAPIController`, `DenominationAPIController`, `PosTerminalAPIController` | `POSRegisterRepository`, `CashDrawerShiftService`, `CashDrawerReportService`, `CashDrawerSettingsService`, `DenominationService` | POS Register modals, `cashDrawer/*`, `CashDrawerSettingsSection` |
| 4 | **Products & Catalog** | `inventory` / `inventory_management` | `MainProductAPIController`, `ProductAPIController`, `ProductCategoryAPIController`, `BrandAPIController`, `VariationAPIController`, `UnitAPIController`, `BaseUnitAPIController` | `MainProductRepository`, `ProductRepository`, `VariableProductService`, `BarcodeService`, `ImageProcessingService`, `HishnaPiecesUnitService` | `products/*`, `brands`, `product-categories`, `variations`, `units`, `base-units`, `print/barcode` |
| 5 | **Inventory & Warehousing** | `inventory` / `inventory_management`, `adjustments` | `WarehouseAPIController`, `ManageStockAPIController`, `TransferAPIController`, `AdjustmentAPIController` | `StockMovementService`, `InventoryCostingService`, `WarehouseRepository`, `ManageStockRepository`, `TransferRepository`, `AdjustmentRepository` | `warehouses/*`, `transfers/*`, `adjustments/*` |
| 6 | **Purchases & Supplier Ledger** | `inventory` / `inventory_management` | `PurchaseAPIController`, `PurchaseReturnAPIController`, `SupplierAPIController` | `PurchaseRepository`, `PurchaseReturnRepository`, `SupplierRepository`, `PurchasePaymentService`, `SupplierLedgerService` | `purchases/*`, `purchase-return/*`, `suppliers/*`, `suppliers/:id/ledger` |
| 7 | **Expenses & Categories** | *Unregistered* (no `plan_feature`) | `ExpenseAPIController`, `ExpenseCategoryAPIController` | `ExpenseRepository`, `ExpenseCategoryRepository` | `expenses/*`, `expense-categories` |
| 8 | **Recurring Expenses** | *Unregistered* (no `plan_feature`) | `RecurringExpenseAPIController` | `RecurringExpenseService`, `RecurringExpenseSchedulerService`, `RecurringExpenseExecutionService`, `RecurringExpenseScheduleCalculator` | `recurring-expenses`, `recurring-expenses/history` |
| 9 | **People (Customers & Users)** | Customers: `pos_management`; Users: *Unregistered* | `CustomerAPIController`, `UserAPIController`, `RoleAPIController`, `PermissionController` | `CustomerRepository`, `UserRepository`, `RoleRepository`, `PermissionRepository`, `RoleResolutionService`, `RoleTemplateRegistry`, `UserAuthorizationService`, `RbacAuditService` | `customers/*`, `users/*`, `roles/*` |
| 10 | **Reports & Exports** | `reports` / `reports` | `ReportAPIController`, `UniversalReportController`, `CustomReportAPIController`, `UniversalDocumentController`, `SecureFileController` | `SalesReportQueryService`, `PaymentReportQueryService`, `CustomReportQueryService`, `CustomExportService`, `UniversalReportService`, `WarehouseInventoryValuationService`, `ReportAuthorizationService`, `ReportModuleRegistry`, `DocumentDataService`, `ProtectedExportService` | `report/*`, `report/custom-export`, `report/custom-builder` |
| 11 | **Import Wizard** | *Unregistered* (permission-gated) | `ImportJobAPIController`, `ProductAPIController` (legacy product import) | `ImportOrchestratorService`, `ImportModuleRegistry`, `ImportLineageService`, `ImportReconciliationService`, `SpreadsheetImportParser`, 6 handlers, `ProductImportQueueService` | `import-wizard` |
| 12 | **Lifecycle Governance** | *Unregistered* (role/permission-gated) | `LifecycleController` | `LifecycleOrchestratorService`, `ApprovalWorkflowService`, `LifecycleAuditService`, `DependencyInspectorService`, `AuditPayloadSanitizer`, 7 entity handlers | `lifecycle-governance` |
| 13 | **Store Settings & Dynamic Forms** | *Unregistered* (some POS subroutes `pos_management`) | `SettingAPIController`, `FormFieldSettingController`, `PaymentMethodAPIController`, `TaxesAPIController`, `StoreAPIController` | `SettingRepository`, `StoreRepository`, `StoreLimitService`, `DynamicFormConfigurationService`, `DynamicFormFieldRegistry`, `DynamicFormValidationService` | `settings`, `store`, `prefixes`, `receipt-settings`, `taxes`, `form-field-settings`, `payment-methods` |
| 14 | **Messaging & Notifications** | `communications` / `emails_support`, `sms_support` | `MailTemplateAPIController`, `SmsTemplateAPIController`, `SmsSettingAPIController`, `NotificationAPIController` | `MailRepository`, `SmsTemplateRepository`, `SmsSettingRepository`, `NotificationService` | `email-templates/*`, `sms-templates/*`, `sms-api`, `notifications`, `notification-settings` |
| 15 | **Store Backup & Restore** | *Unregistered* (`role:superadmin\|admin`) | `StoreBackupController` | `StoreBackupService`, `StoreRestoreService`, `RestoreWriterLock` | `backup-restore` |
| 16 | **Tenant Subscription & Billing** | Core Account Owner Portal | `SubscriptionAPIController`, `CustomerSubscriptionPortalController`, `Stripe/Paypal/Razorpay/PaystackPaymentController`, `PaymentWebhookController` | `SubscriptionRepository`, `SubscriptionAccessService`, `SubscriptionLifecycleService`, `SubscriptionQuotaService`, `SubscriptionTrialService`, `SubscriptionPricingService`, `PrivatePlanOfferService`, `PaymentIntentService`, `PaymentLifecycleService` | `manage-subscription/*`, `compare-plan/:id`, `payment-success`, `payment-failed` |
| 17 | **Super Admin Control Center** | Platform Authority (`role:superadmin`) | `Sadmin\*` (`AdminAPIController`, `DashboardAPIController`, `PlanAPIController`, `SubscriptionAPIController`, `PrivatePlanOfferAPIController`, `ModuleRegistryController`, `FeatureRegistryController`, `TenantEntitlementController`, `PaymentOperationsAPIController`, `SystemBackupController`, `SadminSettingAPIController`, `CurrencyAPIController`, `LanguageAPIController`, `FrontCMSAPIController`, etc.) | `ModuleRegistryService`, `EntitlementResolverService`, `SystemBackupService`, `SystemRestoreService`, `SystemRestorePreflightService`, `SystemRestoreCrashRecoveryService`, `RestoreOperationalGuard`, `PaymentMonitoringService`, `SubscriptionAuditService`, `SubscriptionGracePeriodService`, `SubscriptionReminderService` | `/admin/*`: `dashboard`, `users/*`, `subscriptions`, `transactions`, `cash-payments`, `plans/*`, `private-offers`, `subscription-audit-logs`, `modules`, `features`, `tenant-entitlements`, `settings`, `mail-settings`, `auth-settings`, `payment-settings`, `trial-settings`, `front-cms/*`, `inquiries`, `languages/*`, `currencies` |

---

## 3. Route Groups Inventory

- **`routes/api.php` (Prefix `/api`, middleware `api` — `ConditionalStatefulFrontendRequests`, `ThrottleRequests:api` [150/min], `SubstituteBindings`):**
  - Public: `GET languages`, `POST login`, `POST register` (`throttle:10,1`), `POST forgot-password` (`throttle:5,1`), `POST reset-password`, `GET front-cms`, `POST validate-auth-token`, `POST webhooks/{stripe,paypal,razorpay,paystack}`.
  - Authenticated (`auth:sanctum`, `verified`, `active_user`): `POST logout`, `notifications/*`, `notification-preferences`, `subscription_owner` routes (`subscriptions*`, `plans`, `current-plan`, `compare/{plan}`, `account/subscription*`, `{stripe,paypal,razorpay,paystack}/generate-session`).
  - Active Subscription Group (`check_subscription`): `stores*`, `store-backups*`, `brands`, `dashboard*`, `permissions`, `roles*`, `product-categories`, `warehouses`, `units`, `base-units`, `products`, `main-products`, `variations`, `transfers`, `customers`, `users`, `suppliers` + ledger/payments, `sales` + payments, `documents/pdf`, `reports/*`, `holds`, `quotations`, `mail-templates`, `sms-templates`, `sales-return`, `expense-categories`, `expenses`, `recurring-expenses`, `taxes`, `settings`, `pos-display-order/*`, `payment-methods`, `form-field-settings/*`, `sms-settings`, `purchases`, `adjustments`, `purchases-return`, `custom-reports/*`, `import-jobs/*`, `config`, `lifecycle/*` (`throttle:60,1`), `get-register-details`/`register-entry`/`register-close`/`register-report`, `denominations`, `pos-terminals`, `cash-drawer/*`, `pos-shifts/*`, `coupon-codes`, `front-setting`, `private-files/{path}`.
- **`routes/sadmin.php` (Prefix `/api/sadmin`, middleware `api`):**
  - Authenticated (`auth:sanctum`, `verified`, `active_user`): `GET languages/translation/{language}`.
  - Super Admin (`role:superadmin` + above): `dashboard`, `admin-users*`, `super-admins*`, `plans*`, `private-offers*`, `currencies*`, `languages*`, `settings`, `payment-settings`, `mail-settings`, `trial-settings`, `cache-clear`, `transactions`, `cash-payments`, `subscriptions*` (assign/extend/revoke trial, extend grace, suspend, reactivate, cancel, history), `subscription-audit-logs*`, `payment-operations/*`, `hero-section`, `pages`, `services`, `contact-us`, `partners`, `business-information`, `why-choose-us`, `testimonials`, `steps`, `features`, `faqs`, `system-backups*`, `modules*`, `features*`, `plans/{plan}/entitlements`, `tenant-entitlements*`, `entitlement-audit-logs`, `documents/pdf`, `reports/*`.
- **`routes/web.php` + `routes/upgrade.php`:**
  - SPA views (`/`, `/login`, `/register`, `/forgot-password`, `/reset-password/*`, `/user/*`, `/admin/*`, `/app/*` 301 redirects).
  - Email verification (`/email/verify/{id}` signed, `/email-verify`), public CMS legal/contact pages, `change-language`, gateway redirect callbacks (`stripe/*`, `paypal/*`, `razorpay/*`, `paystack/*`), `POST /demo-quick-login` (`throttle:10,1`), local-only `POST /local-quick-login`.
  - Unauthenticated upgrade routes in [upgrade.php](file:///Users/macminim4/Projects/StockMate/routes/upgrade.php): `GET /upgrade-to-v1-2-0`, `GET /upgrade/database`.
- **`routes/tenant.php`:** Present as Stancl template; **disabled** (`TenancyServiceProvider::mapRoutes()` commented out).

---

## 4. Database Tables & Model Isolation Classification

### 4.1 Models with `Multitenantable` + `BelongsToTenant` (46 Models)
- **`tenant_id` in `$fillable` (40):** `Adjustment`, `BaseUnit`, `Brand`, `CashCount`, `CashDrawerDevice`, `CashDrawerEvent`, `CashDrawerMovement`, `Customer`, `ExpenseCategory`, `ExportJob`, `ImportJob`, `ImportJobError`, `ImportJobRecord`, `InventoryCostLayer`, `MailTemplate`, `MainProduct`, `ManageStock`, `POSRegister`, `PaymentMethod`, `PosRegisterShift`, `PosRegisterTerminal`, `Product`, `ProductCategory`, `PurchasePayment`, `PurchasePaymentAllocation`, `Quotation`, `RecurringExpense`, `RecurringExpenseOccurrence`, `ReportSchedule`, `ReportTemplate`, `Sale`, `Setting`, `SmsSetting`, `SmsTemplate`, `StockMovement`, `StoreBackup`, `StoreRestoreAudit`, `Supplier`, `Taxes`, `Transfer`, `Unit`, `User`, `Variation`, `Warehouse`. *(Note: 44 named models total in this group).*
- **`tenant_id` NOT in `$fillable` (6):** `CouponCode`, `Expense`, `Hold`, `Purchase`, `PurchaseReturn`, `SaleReturn`.
- **`Multitenantable` only (2):** `ProductImport`, `ProductImportError`.
- **`BelongsToTenant` + custom `addGlobalScope('tenant')` (1):** `Role`.

### 4.2 Tenant/Store-Scoped Models Using Manual Scoping Only (No `Multitenantable`, 17 Models)
`Store`, `StoreDashboardSetting`, `StoreDashboardCategory`, `StoreFormFieldSetting`, `StorePosCategoryOrder`, `StorePosProductOrder`, `CurrencyDenomination`, `LifecycleApprovalRequest`, `LifecycleAuditLog`, `SystemNotification`, `NotificationPreference`, `PaymentIntent`, `PrivatePlanTarget`, `TenantEntitlementOverride`, `Transaction`, `UserStore`, `UserDashboardPreference`.

### 4.3 Child Line-Item & Pivot Models (Scoped via Parent FK, 12 Models)
`AdjustmentItem`, `CashCountItem`, `HoldItem`, `PurchaseItem`, `PurchaseReturnItem`, `QuotationItem`, `SaleItem`, `SaleReturnItem`, `SalesPayment`, `TransferItem`, `VariationProduct`, `VariationType` *(vulnerable in `VariationRepository::update`)*.

### 4.4 Central / Platform / SaaS Models (Unscoped, 35 Models)
`MultiTenant`, `BaseModel`, `BusinessInformation`, `ContactUs`, `Country`, `Currency`, `Faq`, `Feature`, `Language`, `Partner`, `PaymentLifecycleEvent`, `PaymentReconciliation`, `PaymentRecoveryAudit`, `PaymentWebhookEvent`, `Permission`, `Plan`, `PlanEntitlement`, `PlanFeature`, `PlanLimit`, `PrivatePlanOffer`, `SaasEntitlementAuditLog`, `SaasFeature`, `SaasModule`, `SadminSetting`, `Service`, `State`, `Step`, `Subscription`, `SubscriptionAuditLog`, `SubscriptionReminderLog`, `SupplierLedgerExclusion`, `SystemBackup`, `SystemRestoreAudit`, `SystemRestoreCommitDecision`, `Testimonial`, `WhyChooseUs`.

### 4.5 Pending / Unexecuted Local Migrations
- `2026_12_25_100001_create_cash_drawer_foundation_tables.php` (`currency_denominations`, `pos_register_terminals`, `pos_register_shifts`, `cash_counts`, `cash_count_items`, `cash_drawer_movements`, `cash_drawer_devices`, `cash_drawer_events`)
- `2026_12_25_100002_add_cash_drawer_columns_to_existing_tables.php`
- `2026_12_25_100003_seed_default_currency_denominations.php`
- `2026_12_25_100004_seed_cash_drawer_permissions.php`
- `2026_12_25_100005_add_idempotency_to_cash_drawer_events.php`
- `2026_12_26_100001_add_historical_cash_drawer_snapshots.php`
- `2026_12_26_200001_create_recurring_expenses_table.php` (`recurring_expenses`)
- `2026_12_26_200002_create_recurring_expense_occurrences_table.php` (`recurring_expense_occurrences`)

---

## 5. Background Jobs, Console Commands & Scheduler Inventory

### 5.1 Queued Jobs (`app/Jobs/`)
- `ProcessProductImportJob` — Async chunked product/variation CSV import (`product_import_store_{$storeId}` lock, validates user/store/tenant, logs user in/out for `Multitenantable`).
- `ProcessImportJob` — Unified Import Wizard async runner (`ImportOrchestratorService`).
- `GenerateCustomExportJob` — Async XLSX/CSV custom report generator (`CustomExportService`).
- `ProcessRecurringExpenseOccurrenceJob` — Executes single reserved recurring expense occurrence (`RecurringExpenseExecutionService`).
- `Middleware/RestoreQuiescenceQueueMiddleware` — Global `Bus::pipeThrough` middleware halting/re-queuing jobs when `RestoreOperationalGuard` is quiescing or quiesced.

### 5.2 Scheduled Tasks (`app/Console/Kernel.php`, In-Process for `proc_open`-Restricted Hosting)
| Schedule Name | Command | Frequency | Quiescence Guard |
|---|---|---|---|
| `queue-work-database` | `queue:work connection=database --stop-when-empty --max-time=50 --timeout=45 --tries=3 --backoff=10` | Every minute (`withoutOverlapping(2)`) | Yes |
| `recurring-expenses-process` | `recurring-expenses:process --batch=100 --max-per-schedule=31` | Every 5 minutes (`withoutOverlapping(5)`) | Yes |
| `reports-process-scheduled` | `reports:process-scheduled` | Every 15 min (`7,22,37,52 * * * *`) | Yes |
| `exports-purge-expired` | `exports:purge-expired` | Hourly at `:17` | Yes |
| `queue-prune-failed` | `queue:prune-failed --hours=168` | Daily `02:30` | Yes |
| `sanctum-prune-expired` | `sanctum:prune-expired --hours=24` | Daily `03:00` | Yes |
| `subscriptions-send-reminders` | `subscriptions:send-reminders` | Daily `08:00` (gated by `subscription.reminders_enabled`) | Yes |

### 5.3 All Artisan Commands (`app/Console/Commands/` — 18 Commands)
`BackfillProductBarcodesCommand`, `ForceHishnaStoresPiecesUnit`, `PaymentDeadLettersCommand`, `PaymentReconciliationCommand`, `PaymentReviewQueueCommand`, `ProcessRecurringExpensesCommand`, `ProcessScheduledReportsCommand`, `PurgeExpiredExportsCommand`, `SendSubscriptionRemindersCommand`, `SystemAuditStorageCommand`, `SystemBackupPruneCommand`, `SystemCleanupStaleArtifactsCommand`, `SystemRestoreCommand`, `SystemRestoreQuiesceCommand`, `SystemRestoreQuiescenceStatusCommand`, `SystemRestoreRecoverCommand`, `SystemRestoreResumeCommand`, `SystemRestoreStatusCommand`.

---

## 6. External Integrations

- **Payment Gateways:** Stripe (`stripe/stripe-php ^16.4`), PayPal (`srmklive/paypal ^3.0`), Razorpay (`razorpay/razorpay ^2.9`), Paystack (`yabacon/paystack-php ^2.2`), plus Manual/Cash payment approval.
- **SMS / Mail:** Generic configurable HTTP SMS gateway (`SmsSetting`, `SmsTemplate`) and Laravel SMTP (`MailTemplate`, `DotenvEditor`).
- **Storage & Documents:** Local public/private disks (`local_protected`), optional AWS S3 (`league/flysystem-aws-s3-v3 ^3.0`, `s3_protected`, `s3_temp`), `barryvdh/laravel-dompdf`, `carlos-meneses/laravel-mpdf` (Arabic RTL `XBRiyaz`), `maatwebsite/excel`, `picqer/php-barcode-generator`, `spatie/laravel-medialibrary`.
- **Missing Integrations:** No courier/shipping APIs, external accounting sync (Xero/QuickBooks), e-commerce storefront webhooks, APM/Sentry, or local Bangladesh mobile-wallet gateways (bKash/Nagad/SSLCommerz).
