# StockMate — Global Data Lifecycle & Transaction Correction Engine
## 4. Target Architecture (`DATA_LIFECYCLE_TARGET_ARCHITECTURE.md`)

---

### 1. Architectural Vision

Replace ad-hoc controller `destroy()` methods and direct `delete()` calls with a **Centralized Data Lifecycle & Transaction Correction Engine** (`App\Services\Lifecycle\...`) backed by:
1. **Uniform Lifecycle State Columns** (`is_active` / `archived_at` for masters; `lifecycle_state` for transactions).
2. **Database-Level Cascade Protection** (migrating dangerous `ON DELETE CASCADE` FKs on historical/financial tables to `ON DELETE RESTRICT`).
3. **Centralized `LifecycleOrchestratorService`** enforcing permissions, SaaS module entitlements, dependency graphs, locking order, maker-checker approvals, and immutable auditing in one atomic pipeline.
4. **Standardized API Contract & React UX** ("Can't Delete -> Explain Why -> Offer Archive / Reverse / Void").

---

### 2. Core Components & Service Topology

```mermaid
flowchart LR
    API["API Controllers / LifecycleController"] --> Gate["Authorization & Entitlement Gate\n(Permissions + PlanFeature + Tenant/Store)"]
    Gate --> Orch["LifecycleOrchestratorService"]
    Orch --> Policy["Entity Lifecycle Policy Registry\n(Master vs Transaction Rules)"]
    Orch --> Approval["ApprovalWorkflowService\n(Optional Maker-Checker Gate)"]
    Policy --> DepCheck["DependencyInspectorService\n(Tenant-Scoped Graph & Usage Counts)"]
    Policy --> Handlers["Domain Lifecycle Handlers\n(Product, Sale, Purchase, Return,\nAdjustment, Transfer, Expense,\nCustomer, Supplier, User, Store...)"]
    Handlers --> StockSvc["StockMovementService\n(Atomic Locks + Compensating Ledger)"]
    Handlers --> CostSvc["InventoryCostingService\n(FIFO Layers & Snapshots)"]
    Handlers --> LedgerSvc["PurchasePaymentService /\nSalesPaymentLedgerService"]
    Orch --> Audit["LifecycleAuditService\n(Immutable lifecycle_audit_logs)"]
    Orch --> Cache["ProfitCalculationService Cache\n+ NotificationService"]
```

#### 2.1 Backend Namespace Layout (`app/Services/Lifecycle/`)
- `LifecycleAction` (Enum/Constants): `HARD_DELETE`, `ARCHIVE`, `RESTORE`, `VOID`, `REVERSE`, `CORRECT`, `APPROVE`, `REJECT`.
- `LifecycleOrchestratorService`:
  - Entry point for all lifecycle mutations: `execute(string $entityType, int|string $id, string $action, User $actor, array $payload = []): LifecycleResult`.
  - Resolves target entity strictly within active `tenant_id` / authorized `store_id` (fail-closed).
  - Evaluates `EntityPolicyInterface` eligibility (`canHardDelete`, `canArchive`, `canRestore`, `canVoid`, `canReverse`, `canCorrect`).
  - Checks if maker-checker approval is required by tenant/store setting (`ApprovalWorkflowService`); if yes and caller lacks bypass or hasn't an approved request, creates a `lifecycle_approval_requests` record and returns `202 Accepted` (`status: 'pending_approval'`).
  - Wraps execution inside `DB::transaction()` with deterministic row locks (`lockForUpdate()`).
  - Writes immutable `LifecycleAuditLog` inside the same transaction.
  - Invalidates `ProfitCalculationService` cache and dispatches `NotificationService` alerts after commit.
- `DependencyInspectorService`:
  - Replaces `app/helpers.php::canDelete()` with a **tenant-scoped, store-aware dependency analyzer**.
  - Returns both boolean eligibility AND structured breakdown (`['sales' => 12, 'purchases' => 3, 'stock_quantity' => 15.0, 'negative_stock' => false]`) plus recommended alternative actions (`['archive']` or `['reverse']`).
- `EntityLifecycleHandlerInterface` + Domain Handlers:
  - `CatalogLifecycleHandler` (`MainProduct`, `Product`, `ProductCategory`, `Brand`, `Unit`, `BaseUnit`, `Variation`, `Taxes`, `PaymentMethod`, `CouponCode`, `ExpenseCategory`)
  - `PartyLifecycleHandler` (`Customer`, `Supplier`)
  - `SaleLifecycleHandler` (`Sale`, `SalesPayment`, `SaleReturn`, `Quotation`, `Hold`)
  - `PurchaseLifecycleHandler` (`Purchase`, `PurchaseReturn`, `PurchasePayment`, `PurchasePaymentAllocation`)
  - `InventoryLifecycleHandler` (`Adjustment`, `Transfer`, `Warehouse`)
  - `FinanceLifecycleHandler` (`Expense`, `POSRegister`)
  - `AccessAndTenantLifecycleHandler` (`User`, `Role`, `Store`, `Plan`)
- `LifecycleAuditService`:
  - Writes append-only rows to `lifecycle_audit_logs` (blocks `updating` and `deleting` in Eloquent `booted()` like `SaasEntitlementAuditLog` and `SubscriptionAuditLog`).
- `ApprovalWorkflowService`:
  - Configurable per-tenant/store maker-checker policy (e.g., require manager/owner approval for `reverse_sale`, `void_sale`, `reverse_purchase`, `reverse_expense`, `stock_adjustment > threshold`).

---

### 3. Standardized Lifecycle State Models

#### 3.1 Master Entities (Archive / Restore Pattern)
Add uniform archive metadata columns (where missing) to master tables:
- `is_active` (`boolean`, default `true`, indexed)
- `archived_at` (`timestamp`, nullable)
- `archived_by` (`unsignedBigInteger`, nullable, FK `users.id` `nullOnDelete`)
- `archive_reason` (`string(500)`, nullable)

Applied to: `main_products` (syncing/aggregating with `products.is_active`), `product_categories`, `brands`, `units`, `base_units`, `variations`, `customers`, `suppliers`, `expense_categories`, `coupon_codes`. (Existing fields on `warehouses.status`, `payment_methods.status`, `taxes.status`, `roles.is_active/archived_at`, `users.status`, `stores.status`, `plans.is_active` are normalized through a shared `Archivable` model contract/interface.)

**Query Behavior:**
- Active workflows (POS product search, new sale customer picker, new purchase supplier picker, category/brand dropdowns) filter `is_active = true` by default (`scopeActive()`).
- Historical views, reports, detail pages, and ledger screens **do NOT filter out archived masters** so historical invoices/reports never lose names, SKUs, or categories!
- List management endpoints accept `?status=active|archived|all` (matching `ProductAPIController::index` `include_archived` pattern, standardized across modules).

#### 3.2 Transactional Entities (Document Lifecycle State Pattern)
Add uniform lifecycle columns to transactional tables (`sales`, `sales_return`, `purchases`, `purchases_return`, `adjustments`, `transfers`, `expenses`, `quotations`, `sales_payments`):
- `lifecycle_state` (`string(32)`, default `'posted'` or `'draft'`, indexed):
  - `draft` — Editable, unposted; does not affect stock/financial ledgers.
  - `pending_approval` — Submitted for maker-checker approval; does not affect ledgers until approved.
  - `posted` — Finalized operational document (mapped alongside existing operational `status` like `Sale::COMPLETED` / `Purchase::RECEIVED` / `Transfer::COMPLETED` / `PENDING` / `ORDERED`).
  - `voided` — Invalidated prior to/at settlement without ledger effect (or same-day unfulfilled cancellation).
  - `reversed` — Posted transaction whose stock/cost/financial impact has been neutralized by a linked compensating reversal record.
- `voided_at` / `reversed_at` (`timestamp`, nullable)
- `voided_by` / `reversed_by` (`unsignedBigInteger`, nullable)
- `lifecycle_reason` (`string(500)`, nullable)
- `reverses_id` (`unsignedBigInteger`, nullable, self-FK) / `reversed_by_id` (`unsignedBigInteger`, nullable)

**Backward Compatibility with Existing `status` Constants:**
- Existing integer `status` columns (`Sale::COMPLETED=1, PENDING=2, ORDERED=3`; `Purchase::RECEIVED=1, PENDING=2, ORDERED=3`; `Transfer::COMPLETED=1, SENT=2, PENDING=3`) remain untouched for API consumers, while `lifecycle_state` cleanly tracks document integrity (`draft | pending_approval | posted | voided | reversed`).
- All reporting queries (`ProfitCalculationService`, `SalesReportQueryService`, `SupplierLedgerService`, `DashboardAPIController`, `POSRegisterAPIController`, `CustomReportQueryService`, `UniversalReportService`) filter `whereNotIn('lifecycle_state', ['draft', 'pending_approval', 'voided', 'reversed'])` (or show voided/reversed explicitly in audit/exception reports, and never double-count compensating entries!).

---

### 4. Compensating Reversal Mechanics (No History Erasure)

#### 4.1 Sale Reversal Flow (`SaleLifecycleHandler::reverse`)
1. Lock `Sale` row (`lockForUpdate()`). Reject if `lifecycle_state` is already `voided` or `reversed`.
2. Check dependent `SaleReturn` rows (`whereNotIn('lifecycle_state', ['voided', 'reversed'])`): if active returns exist, block with HTTP 422 (`SALE_HAS_ACTIVE_RETURNS`).
3. Lock `ManageStock` rows deterministically for `(warehouse_id, product_id)`.
4. For each `SaleItem`:
   - Restore FIFO cost layer via `InventoryCostingService::restoreLayer` using frozen `sale_items.product_cost`.
   - Record compensating `StockMovement` (`type = 'sale_reversal'`, `+quantity`, `reference_type = Sale::class`, `reference_id = $sale->id`).
5. For each active `SalesPayment` on the sale:
   - Do **NOT** delete the `SalesPayment` row. Mark it `lifecycle_state = 'reversed'` and create a compensating `SalesPayment` reversal row (`entry_type = 'reversal'`, `reverses_payment_id = $payment->id`, `amount = -$payment->amount` or unsigned amount with `entry_type = 'reversal'` excluded from positive sum and tracked cleanly in register/payment ledgers).
6. Update `Sale`: `lifecycle_state = 'reversed'`, `reversed_at = now()`, `reversed_by = $actor->id`, `lifecycle_reason = $reason`, `paid_amount = 0` (or keep original `grand_total` for historical audit + `net_amount = 0` / query filter excludes `reversed` from active revenue). *Recommended:* Keep `Sale.grand_total` intact for immutable invoice audit and exclude `lifecycle_state IN ('voided', 'reversed')` from revenue/COGS sums, OR post a linked Credit Note/Reversal record so gross vs reversed totals are both reportable!
   - **Recommended Hybrid:** Keep original `Sale.grand_total` untouched (immutable historical record!), set `Sale.lifecycle_state = 'reversed'`, and record compensating `SalesPayment` reversal + `StockMovement` reversal. Reports filter active sales (`lifecycle_state = 'posted'`) for Net Revenue, and a dedicated "Voided & Reversed Transactions Report" surfaces all reversed sales.
7. If `Sale` was linked to a `Quotation` (`quotation_id`), optionally reopen/note linkage cleanly.
8. If `POSRegister` shift is currently **open** for that cashier, `getRegisterData()` excludes `voided`/`reversed` sales and includes reversal cash outflow accurately. If the register shift is **already closed**, require `reverse_closed_register_sale` / manager approval and create a cash-drawer variance/adjustment note rather than silently altering the historical `pos_register` snapshot!

#### 4.2 Purchase Reversal Flow (`PurchaseLifecycleHandler::reverse`)
1. Lock `Supplier`, `Purchase`, eligible `PurchaseReturn`s, and `ManageStock`.
2. Block if active `PurchaseReturn` exists or if unlinked return pool would fall below existing returns.
3. Block if active posted `PurchasePaymentAllocation` exists (`PurchasePaymentService::guardAndDetachPurchaseOnDelete` logic — reverse allocations first).
4. If `status === Purchase::RECEIVED`:
   - Verify FIFO layers created by this purchase still have `quantity_remaining == quantity_initial` (or verify whether consumed layers can be safely unwound). If a layer was already consumed by a `Sale`, **block direct Purchase Reversal** with a clear message: *"Stock from this purchase has already been sold or transferred; create a Purchase Return or Stock Adjustment instead"* (unless an explicit override/adjustment flow is used).
   - Post `purchase_reversal` in `StockMovement` and deactivate/zero-out the purchase's `InventoryCostLayer` (never physically delete if consumed; mark `reversed`).
5. Set `Purchase.lifecycle_state = 'reversed'`, `reversed_at`, `reversed_by`, `lifecycle_reason`.

#### 4.3 Adjustment & Transfer Reversal Flow
- **Adjustment:** Reverse addition/subtraction stock & FIFO layers (`adjustment_reversal` in `StockMovement`), keep `Adjustment` + `AdjustmentItem` rows intact with `lifecycle_state = 'reversed'`.
- **Transfer:** Re-use `StockMovementService::reconcileTransferItem` + `InventoryCostingService` snapshot restoration (`transfer_reversal_out` / `transfer_reversal_in`), keep `Transfer` + `TransferItem` rows intact with `lifecycle_state = 'reversed'`. Destination stock consumption still blocks reversal with 422!

#### 4.4 Expense & Master Record Protection
- **Expense:** Mark `lifecycle_state = 'reversed'` (or `'voided'`), keep row & receipt intact, exclude from `ProfitCalculationService` active expenses.
- **Customer / Supplier / User / Warehouse / Product / Category / Brand / Unit / PaymentMethod:**
  - `DELETE /api/{resource}/{id}` delegates to `LifecycleOrchestratorService`:
    - If **0 dependencies** and user has `delete_*`: executes **Hard Delete** + writes `LifecycleAuditLog` (`before_snapshot`).
    - If **referenced** (e.g., Customer has sales, Product has movements, User created sales): returns structured **HTTP 422** with:
      ```json
      {
        "success": false,
        "error_code": "RECORD_REFERENCED_ARCHIVE_RECOMMENDED",
        "message": "Cannot permanently delete \"Amir Hossain\" because 14 sales and 2 sale returns reference this customer.",
        "dependencies": { "sales": 14, "sale_returns": 2 },
        "recommended_action": "archive",
        "allowed_actions": ["archive"]
      }
      ```
  - Dedicated endpoints (`POST /api/lifecycle/{entity}/{id}/archive`, `restore`, `void`, `reverse`, `correct`) + convenience module endpoints (`PATCH /api/products/{id}/archive`, etc.) provide clean one-click alternatives in the UI.

---

### 5. Standardized API & Frontend Architecture

#### 5.1 Unified Backend Endpoints
- `GET /api/lifecycle/{entity}/{id}/eligibility` — Returns allowed actions (`hard_delete`, `archive`, `restore`, `void`, `reverse`), dependency counts, and whether approval is required.
- `POST /api/lifecycle/{entity}/{id}/archive` — `{ reason }`
- `POST /api/lifecycle/{entity}/{id}/restore` — `{ reason }`
- `POST /api/lifecycle/{entity}/{id}/void` — `{ reason }`
- `POST /api/lifecycle/{entity}/{id}/reverse` — `{ reason, reversal_date?, refund_method? }`
- `GET /api/lifecycle/approvals` — Pending/historical maker-checker requests for store managers/owners.
- `POST /api/lifecycle/approvals/{requestId}/approve` & `.../reject` — `{ decision_note }`.
- `GET /api/lifecycle/audit-logs` — Tenant/store-scoped filterable audit trail viewer.
- Existing `DELETE /api/{resource}/{id}` endpoints remain 100% backward-compatible in URL/verb, internally routed through `LifecycleOrchestratorService` (performing hard delete only if eligible, or returning structured 422 with `recommended_action`).

#### 5.2 React Frontend Architecture (`resources/pos/src/`)
- Replace ad-hoc `Delete*.js` components with a unified **`LifecycleActionModal`** + **`useLifecycleAction`** hook integrated with `InteractionProvider`:
  - Calls `eligibility` or handles structured `422` response.
  - Displays clear dependency summary ("Used in 14 sales and 2 returns") and one-click **"Archive Instead"** button for masters or **"Reverse Transaction"** (with mandatory reason input) for posted transactions.
  - Adds an **Active / Archived / All** filter pill to master lists (`Products`, `Customers`, `Suppliers`, `Categories`, `Brands`, `Units`, `Warehouses`, `Payment Methods`, `Expense Categories`, `Users`).
  - Adds **Voided / Reversed** status badges and filter options to transaction lists (`Sales`, `Purchases`, `Sale Returns`, `Purchase Returns`, `Adjustments`, `Transfers`, `Expenses`).
  - Adds **Approval Queue** & **Lifecycle Audit Log** screens under Store Settings / Audit section.
