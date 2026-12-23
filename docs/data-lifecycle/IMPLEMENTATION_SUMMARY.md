# StockMate Global Data Lifecycle & Transaction Correction Engine — Implementation Summary

**Branch:** `feature/global-data-lifecycle-engine`  
**Base Commit:** `e7dacd22d6669bd74f90c6eaa6f999bfd675c8a7` (`origin/main`)  
**Scope:** End-to-end backend, database FK hardening, centralized orchestrator, RBAC/subscription enforcement, financial reporting/register alignment, React POS UX, automated PHPUnit/Jest/MySQL test coverage, and release runbooks.

## 1. Core Architectural Components Delivered

### Central Lifecycle Engine (`app/Services/Lifecycle/`)
- `LifecycleOrchestratorService`: Central transactional coordinator enforcing RBAC, plan entitlements, tenant/store isolation, dependency inspection, pessimistic locking (`Cache::lock` + `DB::transaction` + `lockForUpdate`), maker-checker approval gating, immutable audit logging, and profitability cache invalidation.
- `DependencyInspectorService`: Tenant-scoped dependency analyzer across 28 entity types checking historical transactions, stock balances (including negative stock `< 0`), `InventoryCostLayer` FIFO dependencies, supplier ledger allocations, and default store configurations without N+1 queries.
- `LifecycleAuditService` & `AuditPayloadSanitizer`: Append-only audit writer (`LifecycleAuditLog` blocks updates/deletes via `LogicException`) recording sanitized before/after JSON snapshots, actor role, approval metadata, related transaction IDs, correlation ID, and stripped secrets/tokens/passwords.
- `ApprovalWorkflowService`: Maker-checker request lifecycle (`pending`, `approved`, `rejected`, `expired`), SHA-256 `target_state_hash` concurrency protection (`409 Conflict` if record mutates before approval), self-approval prohibition (`requested_by != reviewed_by`), and closed POS register detection.
- Domain Handlers (`app/Services/Lifecycle/Handlers/`):
  - `CatalogLifecycleHandler` (`main_product`, `product`, `product_category`, `brand`, `unit`, `base_unit`, `variation`, `expense_category`, `coupon_code`) — keeps `MainProduct` and child `Product` archive/restore states synchronized.
  - `PartyLifecycleHandler` (`customer`, `supplier`, `payment_method`, `tax`) — blocks P0 cascade deletes on customers/suppliers/payment methods; enables safe archive/restore on historically referenced payment methods.
  - `InventoryLifecycleHandler` (`warehouse`, `adjustment`, `transfer`) — validates multi-warehouse stock & FIFO layers before compensating reversal.
  - `SaleLifecycleHandler` (`sale`, `sales_payment`, `sale_return`, `quotation`, `hold`) — blocks hard-deleting posted sales/payments/returns; creates compensating negative `SalesPayment` entries and FIFO/stock reversals; enforces closed POS register maker-checker approval.
  - `PurchaseLifecycleHandler` (`purchase`, `purchase_return`) — blocks reversing purchases whose FIFO layers were already consumed (`qty_remaining < qty_in`) and recommends purchase return instead; respects `SupplierLedgerService` invariants.
  - `FinanceLifecycleHandler` (`expense`) — preserves financial history via `reversed` lifecycle state.
  - `AccessAndTenantLifecycleHandler` (`user`, `role`, `store`, `plan`) — prevents destructive cascade erasure of historical sales/registers/tenant stores when business records exist.

## 2. P0 Cascade & Data Integrity Mitigations

- **Customer:** `CustomerAPIController::destroy` now delegates to `LifecycleOrchestratorService` and MySQL FKs on `sales.customer_id`, `sales_return.customer_id`, `quotations.customer_id`, and `holds.customer_id` are hardened from `CASCADE` to `RESTRICT`.
- **User:** `UserAPIController::destroy` delegates to `LifecycleOrchestratorService` and FKs on `sales.user_id`, `pos_register.user_id`, `expenses.user_id`, and `stock_movements.user_id` are hardened to `RESTRICT`.
- **Store / Tenant:** `StoreAPIController::destroy`, `StoreRepository::deleteStore`, and `Sadmin\AdminAPIController::destroy` inspect `DependencyInspectorService` and block `forceDelete()` with HTTP `422` whenever historical business records exist.
- **Product / Inventory:** Negative stock (`quantity < 0`) and `InventoryCostLayer` history block hard deletion; `MainProduct` and child `Product` archive/restore are synchronized.
- **Posted Transactions:** Direct `DELETE` on `sales`, `sales-payments`, `sales-return`, `purchases`, `purchases-return`, `adjustments`, `transfers`, and `expenses` is blocked with `422` and `recommended_action: 'reverse'` (or `'void'`).
- **Immutability & Reporting:** Closed `pos_register` snapshots stay untouched; `ProfitCalculationService`, `DashboardAPIController`, `SalesReportQueryService`, `POSRegisterAPIController`, `ReportAPIController`, `WarehouseAPIController`, `CustomReportQueryService`, `UniversalReportService`, and `SupplierLedgerService` exclude `draft`/`pending_approval`/`voided`/`reversed` records from active KPIs while keeping historical rows visible via status filters/badges.

## 3. Frontend POS UX (`resources/pos/src/`)

- Reusable components in `resources/pos/src/shared/lifecycle/`:
  - `LifecycleActionModal`, `DependencySummary`, `ArchiveConfirmationModal`, `RestoreConfirmationModal`, `VoidConfirmationModal`, `ReversalConfirmationModal`, `ApprovalRequestModal`, `LifecycleStatusBadge`, `LifecycleAuditViewer`.
- Unified Active/Archived and Posted/Voided/Reversed toolbar filter integrated into `ReactDataTable` (`isLifecycleFilter`, `lifecycleMode`) and `requestParam`.
- Governance & Approvals screen registered at `/user/lifecycle-governance`.
- Compiled production bundle verified via `npm run prod` (`public/mix-manifest.json`).
