# 02 — StockMate Baseline Architecture & Environment Audit

> **Audit Date:** 2026-12-30
> **Repository Path:** `/Users/macminim4/Projects/StockMate` *(Note: prompt referenced `/Users/ashifur/Projects/StockMate`; verified filesystem workspace on this Mac mini M4 is `/Users/macminim4/Projects/StockMate`.)*
> **Scope Classification:** Every file path, symbol, dependency, and Git output below was directly verified in the workspace.

---

## 1. Phase 0: Environment, Git & Safety Status

### 1.1 Development Runtime (Verified)
- **PHP:** `8.2.36` (`/opt/homebrew/Cellar/php@8.2/8.2.36/bin/php`)
- **Laravel:** `10.49.0` (`laravel/framework: ^10.23` in `composer.json`)
- **Composer:** `2.11.3`
- **Node.js / npm:** `v26.15.1` / `11.21.3` *(Note: `.nvmrc` exists; `package.json` declares `"engines": { "node": "16.x" }` and uses `laravel-mix: ^6.0.6` + `react-scripts: ^4.0.3`.)*

### 1.2 Git Repository State (Verified)
- **Remote (`origin`):** `git@github.com:asifkst5555/StockMate.git`
- **Current Branch:** `main` (`[origin/main: ahead 4, behind 8]`)
- **Latest Commit on `main`:** `f237d9b` — `fix(security): protect variation children and coupon updates`
- **Active Git Worktrees:**
  - `/Users/macminim4/Projects/StockMate` -> `f237d9b [main]`
  - `/Users/macminim4/Projects/StockMate/release4` -> `7de6c2e [r4-cash-drawer-register-compat]`
  - Prunable worktree refs: `/private/tmp/stockmate-production-readiness`, `/private/tmp/stockmate-release-4`, `/private/tmp/stockmate-release4-reconciliation`
- **Working Tree Status (Preserved Untouched):**
  - **134 modified tracked files (`M`)**, spanning `app/Http/Controllers/API/*`, `app/Http/Controllers/Sadmin/*`, `app/Http/Requests/*`, `app/Repositories/*`, `app/Services/*`, `app/Models/User.php`, `app/helpers.php`, `routes/api.php`, `package.json`, `public/js/app.js`, `public/mix-manifest.json`, `resources/pos/src/*`, and `tests/Feature/*`.
  - **300 untracked items (`??`)**, including `.nvmrc`, `babel.config.js`, `jest.config.js`, `release4/`, `resources/pos/src/__tests__/salesPageRegression.test.js`, `tests/__mocks__/`, 7 `tests/Feature/Phase1Gate*` & `SalesPageApiRegressionTest.php` files, and built webpack chunks under `public/js/chunks/`.
  - **Safety Guarantee:** Zero tracked or untracked files were modified, staged, or deleted during this audit.

---

## 2. Existing StockMate Architecture

### 2.1 Backend Stack & Conventions
- **Framework:** Laravel 10.49 (`PHP ^8.1`), repository pattern (`prettus/l5-repository: ^2.9`), query filtering (`spatie/laravel-query-builder: ^5.1`), PDF (`barryvdh/laravel-dompdf`, `carlos-meneses/laravel-mpdf`), Excel (`maatwebsite/excel`), Media (`spatie/laravel-medialibrary`), Payments (Stripe, PayPal, Razorpay, Paystack).
- **Authentication:** Laravel Sanctum (`laravel/sanctum: ^3.2`, token stored in `localStorage` as `auth_token` / cookie `authToken`, `SANCTUM_TTL=1440`). API routes use `['auth:sanctum', 'verified', 'active_user']`.
- **Route Split:**
  - `routes/web.php`: SPA catch-all routes (`/login`, `/register`, `/user/{any?}`, `/admin/{any?}` rendering `view('web.app')`), payment callbacks, legal pages.
  - `routes/api.php`: Tenant/Store APIs (`check_subscription`, `active_role`, granular `permission:*` and `plan_feature:*` middleware).
  - `routes/sadmin.php`: Super Admin APIs prefixed/guarded by `['auth:sanctum', 'role:superadmin', 'verified', 'active_user']` (mounted under `sadmin/*` via `RouteServiceProvider`).

### 2.2 Multi-Tenancy & Store Isolation
- **Package:** `stancl/tenancy: ^3.8` (`config/tenancy.php`) with `App\Models\MultiTenant`, `App\Resolvers\MultiTenantResolver`, and `App\Http\Middleware\MultiTenantMiddleware`.
- **Single-DB Tenant Scoping:** Business models use `App\Traits\Multitenantable` and `BelongsToTenant`, automatically adding `WHERE <table>.tenant_id = Auth::user()->tenant_id` global scope and auto-populating `tenant_id` on `saving`.
- **Multi-Store Ownership:** A Store Admin (`Role::ADMIN`) owns 1+ `Store` rows (`stores.user_id` -> `users.id`, `stores.tenant_id` -> UUID string). Sub-users are linked to stores via `user_stores` (`UserStore`) and switch active store via `POST /api/change-store/{store}`, which updates `users.tenant_id`.
- **Warehouse-Level Authorization:** `App\Services\UserAuthorizationService` resolves `authorizedStoreIds()`, `authorizedTenantIds()`, and warehouse access boundaries for tenant users.

### 2.3 Roles, Permissions & RBAC
- **Package:** `spatie/laravel-permission: ^5.8` overridden cleanly in `App\Models\User` via `App\Services\Rbac\RoleResolutionService`.
- **Single Active Role Model:** `User::resolveEffectiveRoleCached()` resolves the user's single active compatible role for the active `tenant_id` (preventing inactive roles, role unioning, or cross-owner leakage).
- **Middleware:** `EnsureActiveRole` (`active_role`), `EnsureUserIsActive` (`active_user`), `EnsureSubscriptionAccountOwner` (`subscription_owner`), `role:superadmin`, `permission:...`, and `role_or_permission:...`.
- **Granular Permissions:** Reports and modules enforce granular permissions (e.g., `view_dashboard`, `view_operational_reports`, `view_sales_reports`, `view_profit_loss_reports`, `view_cost_margin_reports`, `view_stock_valuation_reports`, `view_warehouse_valuation_reports`, `view_customer_supplier_reports`, `export_custom_reports`, `manage_reports`).

### 2.4 Subscription, SaaS Module Registry & Entitlements
- **Lifecycle Enforcement:** `CheckSubscription` (`check_subscription`) integrates with `SubscriptionAccessService` (`FULL_ACCESS`, `GRACE_ACCESS`, `READ_ONLY`, `RESTRICTED` when `config('subscription.enforce_lifecycle_access')` is enabled; legacy active-date check otherwise). In `READ_ONLY` mode, safe GETs succeed while mutations return `403 SUBSCRIPTION_READ_ONLY`.
- **Dynamic SaaS Registry:**
  - `saas_modules` (`SaasModule`): hierarchical module registry (`is_core`, `is_active`).
  - `saas_features` (`SaasFeature`): feature flags with transitive `dependencies` (`saas_feature_dependencies`), `permission_keys`, and `legacy_plan_feature_column`.
  - `plan_entitlements` (`PlanEntitlement`) + legacy `plan_features` (`PlanFeature`): boolean enablement + `limit_value` per `Plan`.
  - `tenant_entitlement_overrides` (`TenantEntitlementOverride`): store-level or owner-level `ENABLE`, `DISABLE`, or `LIMIT` overrides with optional `expires_at` and audit logging (`SaasEntitlementAuditLog`).
- **Resolution Pipeline:** `PlanFeatureService` + `EntitlementResolverService` (`CheckPlanFeature` middleware `plan_feature:<key>`) evaluate entitlements server-side and expose `entitlements` + filtered `permissions` in `GET /api/config` (`UserAPIController::config()`).
- **Quota System:** `SubscriptionQuotaService` evaluates `plan_limits` + tenant limit overrides across 7 resources (`stores`, `products`, `customers`, `suppliers`, `warehouses`, `users`, `monthly_sales`).

### 2.5 Core Business Modules & Reusable Domain Services
| Domain | Key Controllers / Models | Reusable Backend Services (DO NOT DUPLICATE) |
| :--- | :--- | :--- |
| **Profit & P&L** | `DashboardAPIController`, `ReportAPIController` | `App\Services\ProfitCalculationService` (Single Source of Truth for Gross Sales, Returns, FIFO COGS, Gross Profit, Operating Expenses, Net Profit) |
| **Sales & POS** | `SaleAPIController`, `SalesPaymentAPIController`, `HoldAPIController`, `POSRegisterAPIController`, `CashDrawerShiftAPIController` | `SaleIdempotencyService`, `SaleLifecycleHandler`, `CashDrawerShiftService`, `SalesReportQueryService` |
| **Inventory & Products** | `ProductAPIController`, `MainProductAPIController`, `ManageStockAPIController`, `AdjustmentAPIController`, `TransferAPIController` | `StockMovementService` (locked atomic stock & ledger), `InventoryCostingService`, `WarehouseInventoryValuationService` |
| **Purchases & Suppliers** | `PurchaseAPIController`, `PurchaseReturnAPIController`, `SupplierAPIController` | `PurchasePaymentService` |
| **Expenses & Recurring** | `ExpenseAPIController`, `RecurringExpenseAPIController`, `ExpenseCategoryAPIController` | `RecurringExpenseService` |
| **Reporting & Exports** | `UniversalReportController`, `CustomReportAPIController`, `ReportAPIController` | `UniversalReportService`, `CustomReportQueryService`, `PaymentReportQueryService`, `SalesReportQueryService`, `ReportAuthorizationService`, `WarehouseInventoryValuationService` |
| **Lifecycle & Audit** | `LifecycleController` (`/api/lifecycle/*`) | `App\Services\Lifecycle\*` (archive, restore, void, reverse, approval workflows, audit logs) |
| **Notifications** | `NotificationAPIController` | `App\Services\NotificationService` |

### 2.6 Frontend Architecture
- **Stack:** React `17.0.2`, Redux `4.1.2` + `redux-thunk`, React Router v6 (`react-router-dom: ^6.3.0`), Bootstrap `5.1.3` / `react-bootstrap-v5`, `react-intl: ^5.25.1` (multi-language + RTL), `@fortawesome/react-fontawesome`, `echarts` / `chart.js`, compiled via **Laravel Mix 6** (`public/js/app.js` + code-split chunks in `public/js/chunks/`).
- **Entry & Shells:**
  - `resources/pos/src/App.js`: Loads config (`/api/config`), locale messages, theme CSS (`stockmate-orange-ui.css`, `stockmate-theme.css`), routes to `AdminApp` (`/user/*`) or `SuperAdminApp` (`/admin/*`).
  - `resources/pos/src/components/MasterLayout.js`: Shared shell for tenant/admin pages (sidebar `AsideDefault`, header `Header`, `ActiveStoreIndicator`, `GlobalSubscriptionBanner`).
  - `resources/pos/src/frontend/components/PosMainPage.js`: Standalone full-screen POS checkout terminal (`<Container>`) **outside** `MasterLayout` — critical so any AI widget never interferes with POS scanning/checkout unless explicitly invoked.
  - `resources/pos/src/config/asideConfig.js`: Defines `userMenu` (permission + `planFeature` gated) and `adminMenu` (`SaaS Overview`, `SaaS Management`, `Platform Control`, etc.).
- **Official Theme Tokens (`stockmate-theme.css`):**
  - Primary Orange: `--sm-primary: #F97316`, hover `#EA580C`, light `#FFF7ED`, border `#FED7AA`.
  - Brand Navy: `--sm-navy: #092B48`, hover `#123B5D`, light `#EAF1F7`.
  - Surface/Text: `--sm-background: #F8FAFC`, `--sm-surface: #FFFFFF`, `--sm-text: #17212B`, `--sm-muted: #64748B`, `--sm-border: #E2E8F0`.
  - Includes explicit Bengali font stack (`Noto Sans Bengali`, `Hind Siliguri`, etc.) for `:lang(bn)`.

### 2.7 Queue, Scheduler & Testing Baseline
- **Queue (`config/queue.php`):** Default `database` (`QUEUE_CONNECTION=database`, `after_commit: true`, `retry_after: 300`, `failed_jobs` driver `database-uuids`).
- **Scheduler (`app/Console/Kernel.php`):** Uses `scheduleInProcess()` (`Artisan::call()`) for Hostinger shared-hosting compatibility where `proc_open` may be disabled, guarded by `RestoreOperationalGuard::isQuiescingOrQuiesced()`. Runs `queue:work --stop-when-empty --max-time=50 --timeout=45 --tries=3` every minute. *(Target production OVH VPS 4 vCPU / 8 GB RAM supports dedicated `supervisor` queue workers in addition to scheduler fallback.)*
- **Existing Tests:** `142` Feature test files (`tests/Feature/`) and `18` Unit test files (`tests/Unit/`), configured in `phpunit.xml` with SQLite `:memory:`, `QUEUE_CONNECTION=sync`, `CACHE_DRIVER=array`. Jest configured via `jest.config.js` (`npm test`) for React unit/regression tests.

---

## 3. Existing AI Capabilities Audit

**Verified Finding:** Based on a codebase-wide search across `app/`, `config/`, `routes/`, and `resources/pos/src/`, **StockMate currently has ZERO AI capabilities, AI providers, AI models, chat tables, or assistant UI components.** The entire AI Copilot ecosystem will be designed greenfield on top of StockMate's existing SaaS, RBAC, tenancy, and deterministic reporting services.
