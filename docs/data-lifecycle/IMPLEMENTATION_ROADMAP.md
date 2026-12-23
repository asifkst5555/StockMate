# StockMate — Global Data Lifecycle & Transaction Correction Engine
## 6. Implementation Roadmap (`IMPLEMENTATION_ROADMAP.md`)

**Constraint:** This roadmap covers Phase 2+ execution after explicit Phase 1 approval. Zero code or database changes have been made in Phase 1.

---

### 1. Phase Overview & Dependencies

```mermaid
flowchart LR
    P2A["Phase 2A: Foundation Schema,\nAudit Log & Foreign Key Hardening"] --> P2B["Phase 2B: Lifecycle Engine Core,\nPermissions & Dependency Inspector"]
    P2B --> P2C["Phase 2C: Master Data Archive/Restore\n& Cascade Bug Fixes (Customer/User/Product)"]
    P2B --> P2D["Phase 2D: Transaction Void & Reversal\n(Sales, Purchases, Returns, Transfers,\nAdjustments, Expenses, Payments)"]
    P2D --> P2E["Phase 2E: Reports, Register &\nProfit Service Alignment"]
    P2C --> P2F["Phase 2F: Maker-Checker Approvals\n& React POS Lifecycle UI"]
    P2E --> P2F
    P2F --> P2G["Phase 2G: Regression, Safety Audit\n& Production Rollout"]
```

---

### 2. Detailed Implementation Phases

#### Phase 2A — Database Foundation, Audit Schema & Foreign Key Hardening
- **Complexity:** Medium-High (requires pre-flight orphan check on production before altering FKs).
- **Database Migrations (Additive + Safe FK Replacement):**
  1. Create `lifecycle_audit_logs` and `lifecycle_approval_requests` tables.
  2. Add `is_active` (`default true`), `archived_at`, `archived_by`, `archive_reason` to: `main_products`, `product_categories`, `brands`, `units`, `base_units`, `variations`, `customers`, `suppliers`, `expense_categories`, `coupon_codes`.
  3. Add `lifecycle_state` (`default 'posted'`), `voided_at`, `reversed_at`, `voided_by`, `reversed_by`, `lifecycle_reason`, `reverses_id` to: `sales`, `sales_return`, `purchases`, `purchases_return`, `adjustments`, `transfers`, `expenses`, `quotations`, `sales_payments` (plus `entry_type` on `sales_payments`).
  4. **FK Cascade Hardening Migration (Critical Safety Step):**
     - Replace `onDelete('cascade')` with `onDelete('restrict')` on:
       - `sales.customer_id`, `sales_return.customer_id`, `quotations.customer_id`, `holds.customer_id`
       - `sales.user_id`, `pos_register.user_id`
       - `sale_items.product_id`, `purchase_items.product_id`, `sale_return_items.product_id`, `purchases_return_items.product_id`, `adjustment_items.product_id`, `transfer_items.product_id`, `quotation_items.product_id`, `stock_movements.product_id`, `manage_stocks.product_id`
       - `sales.warehouse_id`, `purchases.warehouse_id`, `sales_return.warehouse_id`, `purchases_return.warehouse_id`, `adjustments.warehouse_id`, `transfers.from_warehouse_id`, `transfers.to_warehouse_id`, `expenses.warehouse_id`, `stock_movements.warehouse_id`
       - `products.product_category_id`, `products.brand_id`, `expenses.expense_category_id`
       - `sales_payments.sale_id`, `sales_return.sale_id`, `purchases_return.purchase_id`
     - *Pre-flight safety rule:* Migration first runs read-only orphan detection / logs or skips cleanly on SQLite test driver if needed; must be tested on a cloned MySQL dump before production!

#### Phase 2B — Core Lifecycle Engine, Permissions & Dependency Inspector
- **Complexity:** Medium.
- **New Backend Files:**
  - `app/Services/Lifecycle/LifecycleAction.php`
  - `app/Services/Lifecycle/LifecycleResult.php`
  - `app/Services/Lifecycle/DependencyInspectorService.php`
  - `app/Services/Lifecycle/LifecycleAuditService.php`
  - `app/Services/Lifecycle/AuditPayloadSanitizer.php`
  - `app/Services/Lifecycle/ApprovalWorkflowService.php`
  - `app/Services/Lifecycle/LifecycleOrchestratorService.php`
  - `app/Services/Lifecycle/Contracts/EntityLifecycleHandlerInterface.php`
  - `app/Http/Controllers/API/LifecycleController.php`
  - `app/Models/LifecycleAuditLog.php`, `app/Models/LifecycleApprovalRequest.php`
  - `app/Traits/HasLifecycleState.php`, `app/Traits/Archivable.php`
- **Permission Seeding Migration:**
  - Seed new permissions (`archive_products`, `restore_products`, `archive_master_data`, `restore_master_data`, `void_sales`, `reverse_sales`, `void_purchases`, `reverse_purchases`, `reverse_inventory_transactions`, `manage_stock_adjustments`, `reverse_expenses`, `approve_sensitive_operations`, `view_lifecycle_audit_logs`).
  - Update `app/Services/Rbac/RoleTemplateRegistry.php` & attach new permissions to existing `admin` / `system_preset_*` roles safely without overwriting custom role customizations.

#### Phase 2C — Master Data Archive/Restore & Immediate P0 Cascade Fixes
- **Complexity:** Medium.
- **Affected Controllers & Repositories:**
  - `CustomerAPIController::destroy` → Block if `Sale`, `SaleReturn`, `Quotation`, or `Hold` exists; offer `archive`.
  - `UserAPIController::destroy` → Block if `Sale`, `POSRegister`, `Expense`, `StockMovement`, `Store`, `Subscription`, `Role.owner_user_id` exists; offer deactivate (`status = 0`).
  - `StoreAPIController::destroy` / `StoreRepository::deleteStore` & `Sadmin/AdminAPIController::destroy` → Block `$tenant->forceDelete()` whenever any operational/subscription/transaction row exists; archive (`Store.status = false`) instead.
  - `ProductAPIController` & `MainProductAPIController` → Fix `< 0` stock check (`!= 0`), add `InventoryCostLayer` + `CouponCode` + `StorePosProductOrder` dependency checks, clean up orphan `MainProduct` on single-product delete, add `MainProduct` archive/restore + cascade/filter in `MainProductAPIController::index`, guard `bulkVariationStatus`.
  - `ProductCategoryAPIController`, `BrandAPIController`, `UnitAPIController`, `BaseUnitAPIController`, `VariationAPIController`, `WarehouseAPIController`, `SupplierAPIController`, `ExpenseCategoryAPIController`, `PaymentMethodAPIController` (fix `changeStatus` blocker + add `PurchasePayment` check), `TaxesAPIController` (fix `sendSuccess` bug in `catch`), `CouponCodeAPIController`.
- **Active Query Scoping:** Update POS & form lookup endpoints (`Product`, `Customer`, `Supplier`, `ProductCategory`, `Brand`, `Unit`, `Warehouse`, `PaymentMethod`, `ExpenseCategory`) to default to active records while keeping historical detail/report endpoints unfiltered.

#### Phase 2D — Transactional Void & Compensating Reversal Engine
- **Complexity:** High (core accounting & stock ledger accuracy).
- **Affected Controllers, Repositories & Services:**
  - `SaleAPIController::destroy` & `SaleRepository` → Replace hard delete on completed sales with `SaleLifecycleHandler::reverse` / `void`; prevent silent `sales_payments` deletion; update `SalesPaymentAPIController::deletePayment` to post compensating `SalesPayment` reversal; lock warehouse changes on `updateSale`.
  - `SaleReturnAPIController::destroy` & `SaleReturnRepository` → Replace hard delete of `RECEIVED` returns with `reverse`.
  - `PurchaseAPIController::destroy` & `PurchaseRepository` → Replace hard delete of `RECEIVED`/allocated purchases with `reverse`; verify FIFO layer consumption before reversing `Purchase` so consumed batches cannot be silently deleted (`InventoryCostingService`).
  - `PurchaseReturnAPIController::destroy` → Replace hard delete of `COMPLETED` returns with `reverse`, preserving `PurchasePayment` / `PurchasePaymentAllocation` links.
  - `AdjustmentAPIController::destroy` & `TransferAPIController::destroy` → Replace hard delete of posted adjustments/transfers with `reverse`, keeping `StockMovement.reference_id` valid.
  - `ExpenseAPIController::destroy` → Replace hard delete of posted expenses with `reverse`/`void`.
  - `QuotationAPIController::destroy` & `HoldAPIController::destroy` → Block deleting converted quotations (`is_sale_created = true`); audit hold discards.
  - `ImportReconciliationService` → Align import rollback compensating reversals with `lifecycle_state = 'reversed'` instead of mutating `grand_total = 0` directly where appropriate.

#### Phase 2E — Reporting, POS Register & Profit Service Alignment
- **Complexity:** Medium.
- **Affected Files:**
  - `app/Services/ProfitCalculationService.php` → Exclude `lifecycle_state IN ('draft', 'pending_approval', 'voided', 'reversed')` from revenue, COGS, purchases, returns, expenses, and payments received.
  - `app/Services/Reporting/SalesReportQueryService.php`, `CustomReportQueryService.php`, `UniversalReportService.php`, `WarehouseInventoryValuationService.php`.
  - `app/Http/Controllers/API/DashboardAPIController.php`, `ReportAPIController.php`, `WarehouseAPIController.php` (`warehouseReport`), `ManageStockAPIController.php`, `POSRegisterAPIController.php` (`getRegisterData`, `closeRegister`).
  - `app/Services/SupplierLedger/SupplierLedgerService.php` → Ensure reversed/voided `Purchase` and `PurchaseReturn` rows are excluded cleanly alongside existing `supplier_ledger_exclusions`.
  - Add new **Voided & Reversed Transactions Report** & **Lifecycle Audit Report** endpoints.

#### Phase 2F — Maker-Checker Approvals & React POS Frontend UX
- **Complexity:** Medium-High.
- **Affected Frontend Files (`resources/pos/src/`):**
  - `constants/index.js` — Add new `Permissions` constants and `apiBaseURL` lifecycle endpoints.
  - Shared components: Create `shared/lifecycle/LifecycleActionModal.jsx`, `shared/lifecycle/ArchiveFilterBar.jsx`, `shared/lifecycle/LifecycleStatusBadge.jsx`, `hooks/useLifecycleAction.js`.
  - Replace/upgrade `DeleteMainProduct.js`, `DeleteProduct.js`, `DeleteCustomer.js`, `DeleteSupplier.js`, `DeleteSale.js`, `DeletePurchase.js`, `DeleteSaleReturn.js`, `DeletePurchaseReturn.js`, `DeleteTransfer.js`, `DeleteSaleAdjustMents.js`, `DeleteExpense.js`, `DeleteWarehouse.js`, `DeleteUser.js`, `DeletePaymentMethod.js`, `DeleteTax.jsx`, `DeleteProductCategory.js`, `DeleteBrands.js`, `DeleteUnits.js`, `DeleteBaseUnits.js`, `DeleteVariation.js`, `DeleteStore.jsx`.
  - Update list pages (`Product.js`, `Sales.js`, `Purchases.js`, `Customers.js`, `Suppliers.js`, `Expenses.js`, etc.) to show `Active / Archived` or `Posted / Voided / Reversed` filters & badges.
  - Add **Pending Approvals** and **Lifecycle Audit Log** views under Settings / Audit navigation.
  - Build production bundle via `npm run prod` (Webpack Mix) only in Phase 2F.

#### Phase 2G — Regression Testing, Production Migration Dry-Run & Deployment
- **Complexity:** Medium.
- Execute full PHPUnit + Jest test suites + MySQL FK pre-flight orphan audit + staging dry-run before production deployment.

---

### 3. Backward Compatibility Strategy

1. **API Route & Payload Compatibility:**
   - Existing `DELETE /api/{module}/{id}` routes stay active! When a record is unreferenced/unposted, `DELETE` continues returning `200 OK` (`success: true`). When referenced/posted, it returns `422` with clear message + `error_code` + `recommended_action` (e.g., `"archive"` or `"reverse"`).
   - Existing `status` integer constants (`Sale::COMPLETED`, `Purchase::RECEIVED`, etc.) remain unchanged; `lifecycle_state` is an additive field defaulting to `'posted'` for all existing rows so zero existing integrations break.
   - `ProductAPIController::index` continues honoring `include_archived=1` while also supporting unified `lifecycle_filter=active|archived|all`.
2. **Legacy Data Backfill:**
   - Migration backfills `lifecycle_state = 'posted'` on existing transactional rows and `is_active = true` on existing master rows.
   - Existing `stock_movements` rows created by past deletions (`*_delete_reversal`) remain untouched and readable.

---

### 4. Rollback Strategy

- **Database Migrations:** Every schema migration has an explicit `down()` method (dropping added columns/tables and restoring prior FK definitions if needed before data writes).
- **Feature Flag Safety (`config/lifecycle.php` / env-driven flags):**
  - `LIFECYCLE_STRICT_REVERSE_ENABLED` (toggle between legacy delete vs non-destructive reverse during staged canary verification if an emergency rollback is needed before FK tightening).
  - `LIFECYCLE_APPROVAL_WORKFLOW_ENABLED` (defaults to `false` per store until explicitly enabled by Store Admin).
- **Deployment Sequence:**
  1. Take full pre-deployment database backup (`StoreBackupService` / `SystemBackupService` + mysqldump).
  2. Run read-only orphan/integrity pre-flight script on production clone before FK `RESTRICT` migration.
  3. Deploy code + additive schema migrations (`lifecycle_audit_logs`, `is_active`, `lifecycle_state`).
  4. Verify reports & POS checkout.
  5. Apply FK `RESTRICT` hardening migration after zero-orphan verification.

---

### 5. High-Risk Areas & Mitigations

| Risk | Severity | Mitigation |
|---|---|---|
| **Production DB has existing orphan FKs** (e.g., `sale_items` pointing to deleted `product_id` or `sales` pointing to deleted `customer_id`) that would fail `ALTER TABLE ... ADD CONSTRAINT ... RESTRICT` | **High** | Run a read-only SQL orphan-detection script on a production snapshot first; quarantine/resolve any pre-existing orphans before applying `RESTRICT` FKs. |
| **Report query performance / missed `lifecycle_state` filter** causing reversed sales/expenses to still appear in one of the 15+ report/dashboard endpoints | **High** | Introduce global/named Eloquent scopes (`scopeLifecycleActive()`) and centralize report queries, plus write automated assertions across EVERY dashboard KPI, P&L, CustomReport, UniversalReport, and Excel export. |
| **Closed `POSRegister` shift reconciliation mismatch** if a prior-day sale is reversed | **High** | Block silent mutation of closed registers; require `approve_sensitive_operations` and log reversal against the current open shift / register adjustment ledger with explicit variance note. |
| **FIFO `InventoryCostLayer` mismatch** when reversing a `Purchase` whose stock was already sold | **High** | Enforce layer remaining check (`quantity_remaining >= layer_qty_to_reverse`) and guide users to create a Purchase Return or Stock Adjustment instead. |
| **SQLite vs MySQL migration syntax differences** in automated tests (`tests/Feature/`) | **Medium** | Guard MySQL-specific `ALTER` / `CHECK` / FK drop syntax with `DB::getDriverName() === 'mysql'` (matching `2026_12_19_000003_add_supplier_ledger_schema.php`). |
