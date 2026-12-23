# StockMate — Global Data Lifecycle & Transaction Correction Engine
## 7. Regression & Data Safety Test Plan (`REGRESSION_AND_DATA_SAFETY_TEST_PLAN.md`)

---

### 1. Test Strategy Overview

Verification must cover **Laravel Feature/Integration Tests (`tests/Feature/Lifecycle/`)**, **Concurrency/Locking Tests**, **React Jest Tests (`resources/pos/src/__tests__/`)**, and **Database Pre-Flight Integrity Checks** before production rollout.

---

### 2. Backend PHPUnit Test Matrix (`tests/Feature/Lifecycle/`)

#### 2.1 Master Data Protection & Archive/Restore Tests (`MasterLifecycleSafetyTest.php`)
- **Product & Variation:**
  - Hard-delete allowed ONLY when 0 items/movements/cost-layers/coupons and `ManageStock == 0`.
  - Hard-delete blocked (422 + `recommended_action: 'archive'`) when `ManageStock < 0` (negative stock fix!), `ManageStock > 0`, `InventoryCostLayer` exists, or any transaction item exists.
  - Deleting a `SINGLE_PRODUCT` via `DELETE /products/{id}` cleans up or blocks consistently without leaving an orphan `MainProduct`.
  - Archiving `MainProduct` hides all variations from POS & active pickers, while keeping them visible in historical `sales/{id}`, `purchases/{id}`, and `stock-report` / `profit-loss-report`.
  - Restoring archived `Product` enforces `SubscriptionQuotaService` and SKU uniqueness.
- **Customer & Supplier (P0 Cascade Prevention):**
  - Attempting `DELETE /customers/{id}` when customer has `Sale`, `SaleReturn`, `Quotation`, or `Hold` returns **422** and **preserves 100% of sales, sale_items, sales_payments, and returns**.
  - Archiving `Customer` removes them from POS customer search while keeping historical customer reports intact.
  - Attempting `DELETE /suppliers/{id}` with `Purchase`, `PurchaseReturn`, `PurchasePayment`, `PurchasePaymentAllocation`, `SupplierLedgerExclusion`, or `opening_balance > 0` returns **422**; archiving succeeds.
- **Users, Roles, Warehouses, PaymentMethods, Taxes, Categories, Brands, Units, Stores:**
  - Deleting a `User` who created `Sale`, `POSRegister`, `Expense`, or `StockMovement` returns **422** (must deactivate `status = 0` instead), preserving all historical `sales` and `pos_register` records.
  - `PaymentMethod` can be archived (`status = false`) even when used in past sales/purchases (fixes current blocker), and cannot be deleted if used in `purchase_payments`.
  - `Taxes::destroy` returns `422` (never `200 sendSuccess`) when an error occurs or tax is protected.
  - `StoreRepository::deleteStore` & `AdminAPIController::destroy` block `$tenant->forceDelete()` if any historical transactions exist; only `Store.status = false` archiving is allowed.

#### 2.2 Transaction Void & Compensating Reversal Tests (`TransactionReversalEngineTest.php`)
- **Sale Reversal:**
  - Reversing a `COMPLETED` paid `Sale` with 2 items + 2 `SalesPayment` rows:
    - Keeps `Sale` header (`lifecycle_state = 'reversed'`), `SaleItem` rows, and original `SalesPayment` rows intact.
    - Posts compensating `StockMovement` (`sale_reversal`) restoring exact `ManageStock` quantity.
    - Restores `InventoryCostLayer` using frozen `sale_items.product_cost`.
    - Posts compensating `SalesPayment` reversal entries (`entry_type = 'reversal'`).
    - Excludes reversed sale from `ProfitCalculationService` (`salesTotal`, `revenue`, `soldProductCost`, `paymentsReceived`), `SalesReportQueryService`, `DashboardAPIController`, and open `POSRegister` totals.
    - Blocks reversing a `Sale` that has an active `SaleReturn` (422).
- **Sale Return Reversal:**
  - Reversing a `RECEIVED` `SaleReturn` deducts stock (`sale_return_reversal`), reduces restored FIFO layer, resets `Sale.is_return` if no other active returns remain, and blocks if stock would go `< 0`.
- **Purchase Reversal:**
  - Reversing a `RECEIVED` `Purchase` with unconsumed stock & 0 active allocations posts `purchase_reversal`, neutralizes cost layer, and keeps `Purchase` + `PurchaseItem` intact (`lifecycle_state = 'reversed'`).
  - Blocks if active `PurchasePaymentAllocation` exists (`422`), if active `PurchaseReturn` exists (`422`), or if FIFO layer from that purchase was already consumed by a sale (`422`).
- **Purchase Return Reversal:**
  - Reversing a `COMPLETED` `PurchaseReturn` restores stock + exact `purchase_return_out_batch` cost snapshots and reverses supplier ledger settlement via `PurchasePaymentService`.
- **Adjustment & Transfer Reversal:**
  - Reversing `Adjustment` and `Transfer` preserves parent documents (`lifecycle_state = 'reversed'`) so `stock_movements.reference_id` remains resolvable; blocks `Transfer` reversal if destination stock was consumed (`422`).
- **Expense Void / Reversal:**
  - Reversing an `Expense` preserves the row (`lifecycle_state = 'reversed'`) and excludes it from `ProfitCalculationService::getProfitLossSummary()` and `getProfitabilityChartSeries()`.

#### 2.3 Permission, Tenant Isolation & Entitlement Tests (`LifecycleSecurityAndRbacTest.php`)
- Cross-tenant IDOR tests: Store A user attempting `archive`, `restore`, `void`, `reverse`, or `eligibility` on Store B entity ID returns `404` / `403`.
- Granular permission enforcement:
  - `POS Operator` (`system_preset_pos_operator`) cannot void/reverse sales, archive products, or delete customers (`403`).
  - `Inventory Staff` can archive products (`archive_products`) and reverse adjustments if granted, but cannot delete products (`delete_products`) or reverse sales (`403`).
  - `Manager` cannot approve their own maker-checker request (`403`/`422`).
  - `PlanFeature` disabled (e.g., `inventory_management = false` or `pos_management = false`) blocks lifecycle mutations (`403`).

#### 2.4 Audit Trail Immutability & Redaction Tests (`LifecycleAuditLogTest.php`)
- Verify every `hard_delete`, `archive`, `restore`, `void`, `reverse`, `correct`, and `approval_*` action writes a `lifecycle_audit_logs` row with `tenant_id`, `store_id`, `actor_user_id`, `actor_role`, `entity_type`, `entity_id`, `reason`, `before_values`, `after_values`, `related_transaction_ids`, and `created_at`.
- Verify `LifecycleAuditLog::update()` and `LifecycleAuditLog::delete()` throw `LogicException`.
- Verify `AuditPayloadSanitizer` strips `password`, `remember_token`, payment gateway secrets, and tokens from `before_values`/`after_values`.

#### 2.5 Concurrency & Idempotency Tests (`LifecycleConcurrencyTest.php`)
- Double-submit / concurrent `reverse` requests on the same `Sale` or `Purchase` result in exactly ONE reversal (second returns `422` "Already reversed", never double-restores stock!).
- Concurrent `Sale` + `Product archive` or `SaleReturn` + `Sale reverse` respects deterministic lock ordering (`Sale -> SaleReturn -> ManageStock`).

---

### 3. Existing Regression Suites to Re-Run in Full

All existing related tests in `tests/Feature/` must pass with zero regressions:
- `FifoLifecycleAndCacheIntegrityTest.php`
- `SaleDeleteSafetyTest.php`
- `ProductDeleteAdminComparisonTest.php`
- `Phase33SupplierLedgerTest.php`
- `PhaseC2Batch2PurchasingIntegrityTest.php`
- `PhaseC2Batch3ReturnsIntegrityTest.php`
- `PhaseC2Batch4BackendIntegrityTest.php`
- `PhaseC2Batch5ABackendTest.php`
- `ProfitCalculationRegressionTest.php`
- `ProfitabilityDashboardComprehensiveTest.php`
- `PredefinedRoleTemplatesRbacTest.php`
- `P0RbacSecurityTest.php`
- `CrossTenantChildIdorTest.php`
- `Phase4B5ApiIntegrationTest.php` (import rollback compatibility)

---

### 4. Frontend Jest Test Plan (`resources/pos/src/__tests__/`)

- `lifecycleActionModal.test.js`: Verifies 422 `RECORD_REFERENCED_ARCHIVE_RECOMMENDED` triggers one-click "Archive Instead" UX; verifies mandatory reason validation on Reverse/Void.
- `archiveFilterAndBadges.test.js`: Verifies `Active / Archived` filter pills and `Voided / Reversed` badges render cleanly and respect `Permissions.*`.
- Re-run existing `salesDeleteConfirmation.test.js`, `p0RbacUi.test.js`, `rbacSidebarAndRouteAuthorizationUi.test.js`, `profitabilityDashboard.test.js`.

---

### 5. Database Pre-Flight Verification (Before Production FK Migration)

Run read-only integrity queries on a staging clone of production to confirm 0 orphaned rows before changing `ON DELETE CASCADE` to `ON DELETE RESTRICT`:
- `sales.customer_id NOT IN (SELECT id FROM customers)`
- `sales.user_id NOT IN (SELECT id FROM users)`
- `sale_items.product_id NOT IN (SELECT id FROM products)`
- `purchase_items.product_id NOT IN (SELECT id FROM products)`
- `stock_movements.product_id NOT IN (SELECT id FROM products)`
- `stock_movements.warehouse_id NOT IN (SELECT id FROM warehouses)`
- `sales_payments.sale_id NOT IN (SELECT id FROM sales)`
- `manage_stocks.quantity < 0` (identify any pre-existing negative stock rows).
