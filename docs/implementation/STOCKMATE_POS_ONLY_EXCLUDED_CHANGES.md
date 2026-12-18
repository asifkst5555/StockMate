# STOCKMATE — POS-ONLY EXCLUDED CHANGES

All items below remain preserved in the local workspace and are **excluded** from `release/pos-redesign-only`:

1. **Subscription Plans, Offers, Quota & Customer Portal:**
   - 8 migrations (`2026_11_30_170000` through `2026_11_30_183000`)
   - `app/Services/Subscription/SubscriptionQuotaService.php` and quota calls in `StoreAPIController`, `WarehouseAPIController::store`, `SaleAPIController::store`
   - `CustomerSubscriptionPortalController`, `Sadmin/PlanAPIController`, `Sadmin/SubscriptionAPIController`, `CheckSubscription`, `routes/sadmin.php`
   - `resources/pos/src/store/action/subscriptionPortalAction.js` and its imports in `storeAction.js`
2. **Dynamic Form Fields & Nullable Schema Changes:**
   - 3 migrations (`2026_11_29_180000`–`200000`)
   - `FormFieldSettingController`, `CustomerForm.js` dynamic-form hooks, `CreateCustomerRequest` / `CreateSupplierRequest` / `CreateProductRequest` dynamic-form changes
3. **Product Import Queue & Unified Import Wizard:**
   - 3 migrations (`2026_11_29_210000`, `2026_11_29_210100`, `2026_12_02_220500`)
   - `ImportJobAPIController`, `config/queue.php`, `phase4B5ImportExportUi.test.js`
4. **Custom Reports & Store Dashboard Customization:**
   - `2026_11_29_160000_create_store_dashboard_settings_and_categories_tables.php`
   - `CustomReportAPIController`, `StoreDashboardController`, `SettingsDashboardCards.jsx`
5. **Global Performance Indexes & Backup/Restore:**
   - `2026_12_01_150000_add_performance_indexes.php`
   - `2026_11_27_000000_create_system_restore_commit_decisions_table.php`
6. **Documentation Reorganization & Local Dev Files:**
   - Root `.md` deletions and `Document_MD/` reorganization
   - `docker-compose.local.yml`, `.phpunit.result.cache`
   - All `STOCKMATE_*.md` audit/test/QA reports
