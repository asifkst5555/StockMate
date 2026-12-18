# STOCKMATE — POS-ONLY RELEASE RISK REPORT

## 1. Test & Build Verification Observed
- **POS Jest Suites (7 suites, 34 tests):** `7 passed, 7 total` (`posSettingsPhaseC`, `posRedesignPhaseD2_9`, `posRedesignPhaseD2_3`, `posRedesignPhaseD2_2`, `posRedesignPhaseD2`, `multiPricePhase3PosCart`, `phaseC1Batch4Checkout`).
- **POS Backend PHPUnit (`PosRedesignPhaseBBackendTest`):** `4 passed` (migration `pos_enabled`, warehouse filter/toggle, POS settings get/update/defaults/tenant isolation, POS sale/hold warehouse restriction).
- **MySQL-dependent PHPUnit Suites (`BarcodeWorkflowTest`, `PhaseC1Batch4CheckoutTest`, `ProductViewAndQuickPriceTest`):** Failed locally under `phpunit.xml`'s `sqlite :memory:` default (`SQLSTATE[HY000]: General error: 1 no such table: tenants`); these require the MySQL test database environment.

## 2. Key Risks & Mitigations
1. **Shared-File Contamination Risk (HIGH if not isolated):**
   - `WarehouseAPIController.php`, `SaleAPIController.php`, and `storeAction.js` currently contain calls to `SubscriptionQuotaService` / `subscriptionPortalAction` which depend on excluded `2026_11_30_*` tables/actions.
   - **Mitigation:** Surgical hunk extraction in the isolated `release/pos-redesign-only` worktree, followed by rebuilding `public/js/app.js` inside that clean worktree so no un-deployed imports exist in the bundle.
2. **Migration Ordering Risk (MEDIUM):**
   - `SettingAPIController::getPosSettings()` queries `warehouses.pos_enabled`, and `SaleRepository` reads/writes `products.showroom_price`, `products.wholesale_price`, `sale_items.price_type`, `sale_items.product_cost`.
   - **Mitigation:** Run both POS migrations (`2026_12_02_195500` and `2026_12_03_131000`) **before** deploying/serving the new frontend bundle and backend controllers.
3. **Hostinger `proc_open` Disabled / PHP 8.3:**
   - Avoid any artisan commands requiring `proc_open`; use `php artisan migrate`, `php artisan optimize:clear`, `php artisan optimize`.
4. **Live Browser QA Blocked on This Host (`EPERM`):**
   - Chrome DevTools MCP is blocked by macOS `DevToolsActivePort` permissions; live QA on `https://pos.ddgbd.com` will require manual browser verification or granting macOS host permissions.
