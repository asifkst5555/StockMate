# Production Release Checklist — Data Lifecycle & Transaction Correction Engine

- [x] Branch `feature/global-data-lifecycle-engine` created from verified `origin/main` (`e7dacd22d6669bd74f90c6eaa6f999bfd675c8a7`) without discarding user work
- [x] P0 cascade protections verified (`Customer`, `User`, `Store`/`MultiTenant`, `Product`)
- [x] MySQL `ON DELETE RESTRICT` FK hardening migration (`2026_12_24_000004`) verified up & down on MySQL 8.0
- [x] Posted transaction hard-deletes blocked with HTTP `422` across `Sale`, `SalesPayment`, `SaleReturn`, `Purchase`, `PurchaseReturn`, `Adjustment`, `Transfer`, `Expense`
- [x] Compensating reversal engine reuses `StockMovementService`, `InventoryCostingService`, `PurchasePaymentService`, `SupplierLedgerService`
- [x] Append-only `lifecycle_audit_logs` and secret sanitization verified
- [x] Maker-Checker `lifecycle_approval_requests` (closed POS register gate, self-approval block, state hash concurrency protection) verified
- [x] RBAC permissions & `RoleTemplateRegistry` presets synchronized without silently elevating existing sub-users
- [x] Reporting (`ProfitCalculationService`, `DashboardAPIController`, `SalesReportQueryService`, `POSRegisterAPIController`, `ReportAPIController`, `WarehouseAPIController`, `CustomReportQueryService`, `UniversalReportService`, `SupplierLedgerService`) aligned
- [x] React `LifecycleActionModal`, `DependencySummary`, `Archive/Restore/Void/Reversal/Approval` modals, `LifecycleStatusBadge`, `LifecycleAuditViewer`, and Active/Archived/Voided/Reversed table filters integrated
- [x] Production frontend assets compiled (`npm run prod` / `public/mix-manifest.json`)
- [x] Zero secrets, credentials, or `.env` files committed
- [ ] **Manual Release Gate (Requires User Approval):** Merge `feature/global-data-lifecycle-engine` to `main`, push to origin, take pre-migration production DB snapshot, and run `php artisan migrate --force`
