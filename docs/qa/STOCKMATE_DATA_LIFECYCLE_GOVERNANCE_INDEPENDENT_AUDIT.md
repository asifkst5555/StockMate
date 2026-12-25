# STOCKMATE — Data Lifecycle Governance & Approvals: Independent Read-Only Functional Audit

**Audit Date:** 2026-12-25  
**Repository:** `/Users/macminim4/Projects/StockMate`  
**Git Branch:** `main`  
**Git HEAD:** `54fe961be8fef291388567d2129a595b4fdf7956` (working tree audited as-is, preserving all existing uncommitted Cash Drawer and reporting changes)  
**Audit Mode:** Strictly Read-Only (no source edits, no migrations executed, no database mutations, no API mutations, no production access, no commits/pushes)

---

## 1. Executive Summary

StockMate's **Data Lifecycle Governance & Approvals** module is **genuinely backed by a substantial server-side engine and frontend UI — it is NOT a UI-only stub**. A centralized backend framework (`LifecycleController`, `LifecycleOrchestratorService`, `ApprovalWorkflowService`, `LifecycleAuditService`, `DependencyInspectorService`, `AuditPayloadSanitizer`, and 7 domain handlers covering 28 entity types) integrates directly with legacy `destroy` controllers, FIFO/stock/payment compensating reversal flows, and a React governance console (`LifecycleAuditViewer`, `LifecycleActionModal`, `ReversalConfirmationModal`, `ApprovalRequestModal`).

However, independent code verification and safe isolated test execution show **confirmed architectural, transactional, security-alignment, and frontend-functional defects (`VERIFIED FAIL`)** that prevent immediate production sign-off of full Maker-Checker governance and approval workflows:

1. **Non-Atomic Approval Commit & Execution (`CRITICAL` / `HIGH`):** `LifecycleOrchestratorService::approveRequest()` commits `LifecycleApprovalRequest` as `approved` in DB transaction #1 and only *afterward* runs `$this->execute(...)`. Any execution failure (FIFO/stock block `422`, lock conflict `409`, or transient DB error) leaves the approval request permanently `approved` (subsequent retries fail with `409 Conflict`) while the business reversal never ran.
2. **Governance Disabled by Default & No Configuration UI (`HIGH`):** `config/lifecycle.php` sets `approval_workflow_enabled` to `false`, and `ApprovalWorkflowService` reads tenant setting `lifecycle_approval_enabled`, which has **zero UI controls or API settings exposure** (`SettingAPIController` does not surface it). By default, Maker-Checker triggers **only** for non-Admin reversals of sales linked to legacy `pos_register` rows (`isSaleInClosedRegister`), omitting `pos_register_shifts`, `sales_payment`, `sale_return`, `purchase`, `purchase_return`, `adjustment`, `transfer`, `expense`, `store`, and `user`.
3. **Broken Client-Side Self-Approval Guard + Incomplete Governance UI (`HIGH`):** `LifecycleAuditViewer.jsx` reads `loginUser?.id`, whereas `AuthController::buildAuthenticatedPayload()` + `authAction.js` store the user under `state.loginUser.user.id`. Consequently `isOwn` is always falsy in production (server `assertCanReview` still blocks self-review with `422`). Furthermore, `LifecycleAuditViewer.jsx` discards Laravel pagination metadata (silently truncating beyond page 1), lacks a request detail modal (hiding `requester`, `reviewer`, `payload_json`, `expires_at`, `review_note`), exposes no search/date-range filters, and enables `Reject` on own requests.
4. **Direct `PUT`/`PATCH` Update Bypasses on Financial & Inventory Documents (`HIGH`):** While `destroy()` routes through `LifecycleOrchestratorService`, `AdjustmentRepository::updateAdjustment`, `TransferRepository::updateTransfer`, `ExpenseRepository::update`, `SaleReturnRepository::updateSaleReturn`, and `PurchaseReturnRepository::updatePurchaseReturn` lack `lifecycle_state` (`voided`/`reversed`) guards — permitting API updates against already reversed/voided documents — and do not write `lifecycle_audit_logs` or check `ApprovalWorkflowService`. `SupplierAPIController::reversePayment` and `reverseAllocation` also bypass `ApprovalWorkflowService` and `LifecycleAuditService`.
5. **Cross-Store Scoping & Attribution Defects (`MEDIUM`):** `LifecycleController::approvals` and `auditLogs` filter strictly by `tenant_id` (not `store_id` for store-scoped users), and `ApprovalWorkflowService::createRequest` / `LifecycleAuditService::resolveStoreId` assign `store_id` using `Store::where('tenant_id', $tenantId)->value('id')` (always the tenant's first store rather than the record's actual store/warehouse).

---

## 2. Overall Audit Verdict

### **Verdict: `FAIL`** *(Not Ready for Production Sign-Off Without Targeted Remediation)*

- **Core Reversal & Archive Execution Engine:** Partially functional (`VERIFIED PASS` in isolated SQLite unit/feature tests for dependency blocking, archiving, compensating stock/FIFO/payment/expense reversals, and tenant/RBAC gates).
- **Maker-Checker Approval & Governance Console:** **`VERIFIED FAIL`** for production readiness due to split-transaction approval state corruption, broken `loginUser?.id` UI self-approval detection, unpaginated/feature-incomplete queue & audit viewer, legacy-only closed-register detection, unconfigurable `lifecycle_approval_enabled` gate, missing update-route lifecycle guards, and permission misalignment between frontend (`manage_setting`) and backend (`403`).

---

## 3. Frontend Functional Audit

Inspected files:
- `resources/pos/src/config/asideConfig.js` (`L717-734`)
- `resources/pos/src/routes.js` (`L830-839`)
- `resources/pos/src/components/settings/SettingsDashboardCards.jsx` (`L1-178`)
- `resources/pos/src/shared/lifecycle/LifecycleAuditViewer.jsx` (`L1-430`)
- `resources/pos/src/shared/lifecycle/LifecycleActionModal.jsx` (`L1-386`)
- `resources/pos/src/shared/lifecycle/ApprovalRequestModal.jsx` (`L1-45`)
- `resources/pos/src/shared/lifecycle/ReversalConfirmationModal.jsx` (`L1-88`)
- `resources/pos/src/shared/lifecycle/LifecycleStatusBadge.jsx` (`L1-62`)
- `resources/pos/src/shared/lifecycle/lifecycleApi.js` (`L1-49`)
- `resources/pos/src/store/action/authAction.js` (`L25-65`)

| Area | Status | Observed Evidence & Notes |
|---|---|---|
| **Sidebar navigation & route registration** | `VERIFIED PASS` *(with permission mismatch)* | Registered under sidebar group `"Analytics, Data & Governance"` at `/user/lifecycle-governance` (`asideConfig.js:717-734`) and React route `"lifecycle-governance"` rendering `<LifecycleAuditViewer />` (`routes.js:830-839`). Not placed in `SettingsDashboardCards.jsx` (`L1-178`). Both frontend configs require `[VIEW_LIFECYCLE_AUDIT, APPROVE_SENSITIVE_OPERATIONS, MANAGE_SETTING]`, whereas backend rejects `manage_setting`-only users (`403`). |
| **Approval Requests tab & API connection** | `VERIFIED PASS` | Connected to `GET /api/lifecycle/approvals`, `POST /api/lifecycle/approvals/{id}/approve`, and `POST /api/lifecycle/approvals/{id}/reject` via `lifecycleApi.js:34-44`. **NOT a stub.** |
| **Immutable Audit Trail tab & snapshot modal** | `VERIFIED PASS` | Lazy-loads `GET /api/lifecycle/audit-logs` when switching to `"audit"` tab (`LifecycleAuditViewer.jsx:71-75`). `"Inspect"` button opens modal displaying `actor_name`, `actor_role`, `correlation_id`, `before_values`, `after_values`, and `related_transaction_ids` (`L354-420`). |
| **Status / entity / action filters & Refresh Queue** | `VERIFIED PASS` | Approvals tab has status filter (`pending`, `approved`, `rejected`, `""` All Statuses — missing `expired` option despite backend `STATUS_EXPIRED` constant) and `"Refresh Queue"` button calling `loadApprovals` (`L142-160`). Audit tab has free-text `entityFilter`, `actionFilter` (`hard_delete`, `archive`, `restore`, `void`, `reverse`, `correct` — missing `approval_requested`, `approval_approved`, `approval_rejected`), and `"Apply"` button (`L263-286`). |
| **Empty states, loading states & API error handling** | `VERIFIED PASS` | Both tabs render `<Spinner />` while loading and centered muted empty-state messages when empty (`L162-171`, `L288-296`). API failures dispatch error toasts; review modal catches errors into inline `<Alert variant="danger">` (`L42-49, 60-67, 102-109, 344`). `LifecycleActionModal` displays dependency-check retry UI (`L213-227`). |
| **Pagination & search** | `VERIFIED FAIL` | Backend `approvals()` and `auditLogs()` return Laravel `LengthAwarePaginator` (`{ data: [...], current_page, last_page, total, per_page }`). `LifecycleAuditViewer.jsx:40, 58` sets `setApprovals(res?.data?.data \|\| res?.data \|\| [])` and discards pagination metadata entirely. There are **no pagination controls**, **no page-size selector**, **no search input**, and **no date-range inputs** (`start_date`, `end_date`, `entity_id`, approval `entity_type` supported by backend are not exposed). |
| **Approval request detail view** | `VERIFIED FAIL` | Backend `approvals()` eager-loads `requester` and `reviewer` and returns `entity_reference`, `payload_json`, `requested_role`, `reviewed_role`, `review_note`, `reviewed_at`, `expires_at`. None of these fields are displayed in the Approvals table (`L174-249`), and there is no `"View Details"` modal for requests (unlike `"Inspect"` on Audit logs). |
| **Approval/rejection controls & self-approval UI** | `VERIFIED FAIL` | `LifecycleAuditViewer.jsx:113` sets `const currentUserId = loginUser?.id;`. In real sessions, `authAction.js:52-54` stores `AuthController::buildAuthenticatedPayload()` (`{ token, user: { id, ... }, roles, permissions }`), so `loginUser?.id` is `undefined` (masked in `lifecycleActionModal.test.js:389`, which mocks `loginUser: { id: 1 }`). Thus `Approve` is never disabled on own requests in production UI, and `Reject` (`L232-243`) is never disabled for `isOwn` even though backend forbids self-rejection (`422`). Rejection note also lacks client-side `minLength={2}` validation (backend enforces `min:2`). |
| **Permission-based visibility** | `VERIFIED FAIL` | Frontend navigation (`asideConfig.js:723-726`, `routes.js:833-836`) and `LifecycleActionModal.jsx:187-189` treat `manage_setting` as an authorized governance permission, but `LifecycleController::approvals()` (`L76`), `auditLogs()` (`L134`), and `ApprovalWorkflowService::assertCanReview()` (`L121`) do **not** allow `manage_setting`, producing 403 errors for users holding `manage_setting` without `approve_sensitive_operations` or `view_lifecycle_audit`. Furthermore, inside `LifecycleAuditViewer.jsx`, users with only `view_lifecycle_audit` (such as `system_preset_accountant`) still see active `Approve`/`Reject` buttons on pending requests (blocked server-side with `403`). |
| **Entity module wiring** | `VERIFIED PASS` | `grep` confirmed 24 delete components across `resources/pos/src/components/` (`Sales.js`, `Purchase`, `Adjustments`, `Transfers`, `Expense`, `SaleReturn`, `PurchaseReturn`, `Quotation`, `Product`, `MainProduct`, `ProductCategory`, `Brands`, `Units`, `BaseUnits`, `Variation`, `Warehouse`, `Customer`, `Supplier`, `User`, `Role`, `Store`, `Tax`, `PaymentMethod`, `ExpenseCategory`) wire into `LifecycleActionModal`. |
| **Responsive layout** | `VERIFIED PASS` *(code-level)* | Uses Bootstrap `container-fluid`, `d-flex flex-wrap gap-2`, and `table-responsive` (`LifecycleAuditViewer.jsx:117-173, 297`); not visually browser-tested in this read-only audit. |

---

## 4. Backend / API Inventory

All lifecycle routes are registered in `routes/api.php:784-794` inside `auth:sanctum` (API auth group) + `active_role` + `throttle:60,1` middleware.

| Endpoint | HTTP method | Purpose | Authentication | Authorization | Status |
|---|---|---|---|---|---|
| `/api/lifecycle/approvals` | `GET` | List tenant approval requests (paginated; filters: `status`, `entity_type`) | `auth:sanctum`, `active_role` | `Role::SUPER_ADMIN`, `Role::ADMIN`, or `approve_sensitive_operations` or `view_lifecycle_audit` (`LifecycleController.php:76`) | `VERIFIED PASS` *(missing store scope & `manage_setting` alignment)* |
| `/api/lifecycle/approvals/{approvalRequestId}/approve` | `POST` | Approve pending request & execute target action (`whereNumber`) | `auth:sanctum`, `active_role` | `Role::SUPER_ADMIN`, `Role::ADMIN`, or `approve_sensitive_operations`; blocks cross-tenant (`403`) & self-approval (`422`) (`ApprovalWorkflowService.php:120-133`) | `VERIFIED FAIL` *(split-transaction commits `approved` before `execute()`)* |
| `/api/lifecycle/approvals/{approvalRequestId}/reject` | `POST` | Reject pending request with mandatory `note` (`min:2, max:500`) | `auth:sanctum`, `active_role` | Same as `approve` (`ApprovalWorkflowService.php:120-133`) | `VERIFIED PASS` |
| `/api/lifecycle/audit-logs` | `GET` | Paginated audit trail (`entity_type`, `entity_id`, `action`, `start_date`, `end_date`) | `auth:sanctum`, `active_role` | `Role::SUPER_ADMIN`, `Role::ADMIN`, or `view_lifecycle_audit` (`LifecycleController.php:134`) | `VERIFIED PASS` *(missing store scope & `manage_setting` alignment)* |
| `/api/lifecycle/{entity}/{id}/eligibility` | `GET` | Inspect dependencies, eligible flags, & `requires_approval_for_reverse` | `auth:sanctum`, `active_role` | Handler `authorize(..., 'view')` + plan feature + tenant scoping | `VERIFIED PASS` |
| `/api/lifecycle/{entity}/{id}/archive` | `POST` | Soft-archive active master/entity record (`reason` optional) | `auth:sanctum`, `active_role` | Handler `authorize(..., 'archive')` + plan feature + tenant scoping | `VERIFIED PASS` |
| `/api/lifecycle/{entity}/{id}/restore` | `POST` | Restore archived master/entity record (quota-checked on `store`, `user`, `warehouse`) | `auth:sanctum`, `active_role` | Handler `authorize(..., 'restore')` + plan feature + tenant scoping | `VERIFIED PASS` |
| `/api/lifecycle/{entity}/{id}/void` | `POST` | Non-destructive void with `reason` (`required|min:2|max:500`) | `auth:sanctum`, `active_role` | Handler `authorize(..., 'void')` + Maker-Checker gate | `VERIFIED PASS` |
| `/api/lifecycle/{entity}/{id}/reverse` | `POST` | Compensating financial/inventory reversal with `reason` (`required|min:2|max:500`) | `auth:sanctum`, `active_role` | Handler `authorize(..., 'reverse')` + Maker-Checker gate | `VERIFIED PASS` |
| Legacy `DELETE /api/*/{id}` (24 controllers + `/sales/{id}/payment`) | `DELETE` | Delegates to `LifecycleOrchestratorService::execute(..., HARD_DELETE)` | `auth:sanctum` + route `permission:*` & `plan_feature:*` | Controller/route middleware + Handler `authorize(..., 'hard_delete')` + dependency block (`422`) | `VERIFIED PASS` |

---

## 5. Maker-Checker Workflow Analysis

### End-to-End Intended Flow vs Actual Behaviour

1. **Maker submits sensitive action (`POST /api/lifecycle/{entity}/{id}/{action}`):**
   - `LifecycleOrchestratorService::execute()` (`L72-154`) authorizes the action, checks `reason`, evaluates `ApprovalWorkflowService::requiresApproval()`, validates eligibility (`can_reverse`/`can_void`/`can_delete`) so ineligible records are blocked before queuing (`422`), creates `LifecycleApprovalRequest` (`status = 'pending'`) inside `DB::transaction`, writes an `approval_requested` row to `lifecycle_audit_logs`, and returns HTTP `202 Accepted` (`LifecycleResult::pendingApproval`). **`VERIFIED PASS`**
2. **Checker inspects pending queue & approves or rejects:**
   - Eligible checkers (`SUPER_ADMIN`, `ADMIN`, or `approve_sensitive_operations`) inspect via `/api/lifecycle/approvals` and call `approve` or `reject`. **`VERIFIED PASS`** (backend; UI fails to disable self-approve).
3. **Self-approval / self-rejection prevention:**
   - `ApprovalWorkflowService::assertCanReview()` (`L131-133`) enforces `(int) $request->requested_by === (int) $reviewer->id` -> throws `422 UnprocessableEntityHttpException` for **both** `approve` and `reject`. Note: `Admin` (`Role::ADMIN`, Account Owner) and `Super Admin` are **not** exempt from self-approval if they created a request (e.g., with `force_approval`), though normally `requiresApproval()` bypasses them on submission (`L27`). **`VERIFIED PASS`** (backend); **`VERIFIED FAIL`** (UI `loginUser?.id` mismatch).
4. **Unauthorized reviewer prevention:**
   - `assertCanReview()` (`L120-129`) enforces `SUPER_ADMIN`, `ADMIN`, or `approve_sensitive_operations`, plus tenant equality (`! SUPER_ADMIN && request->tenant_id !== reviewer->tenant_id` -> `403 AuthorizationException`). **`VERIFIED PASS`**
5. **Concurrent approvals & idempotency:**
   - `approveRequest()` (`L229-230`) wraps `LifecycleApprovalRequest::whereKey($approvalRequestId)->lockForUpdate()->firstOrFail()` inside `DB::transaction`. Two concurrent checkers cannot both transition `pending -> approved`; the second transaction blocks on row lock and then hits `assertCanReview()` -> `409 Conflict ("Approval request is already approved.")`. **`VERIFIED PASS`** *(for duplicate execution prevention)*
   - Already `approved` / `rejected` / `expired` requests cannot be approved or rejected again (`409 Conflict`). Expiration (`expires_at` past) auto-marks `STATUS_EXPIRED` and throws `409 Conflict` (`L139-142`). **`VERIFIED PASS`**
   - **Duplicate submission race condition (`VERIFIED FAIL`):** `ApprovalWorkflowService::createRequest()` (`L88-96`) checks for an existing `pending` request via plain `first()` without `lockForUpdate()`, and table `lifecycle_approval_requests` (`2026_12_24_000001:41-64`) has **no unique constraint** for active pending requests. Two concurrent Maker submissions can both pass `first()` and insert duplicate `pending` requests.
6. **CRITICAL DEFECT — Approval & Execution Are NOT Atomic (`VERIFIED FAIL`):**
   - In `LifecycleOrchestratorService::approveRequest()` (`L228-289`), DB transaction #1 commits `status = 'approved'`, `reviewed_by`, `reviewed_at`, and audit event `approval_approved` (`L244-273`), and closes (`L274`).
   - Only **after** commit does `L279-287` invoke `$this->execute(..., bypassApprovalGate: true, approvedRequest: $approvalRequest)`.
   - If `$this->execute()` fails (returns `422` such as insufficient warehouse stock on a purchase reversal, returns `409 LIFECYCLE_LOCK_CONFLICT` from `Cache::lock`, or throws any exception), **transaction #1 is NOT rolled back**. The request remains permanently `approved` in the database, cannot be retried (`409`), and the target record was never reversed.
7. **Target state tampering / drift detection (`ApprovalWorkflowService.php:146-166`):**
   - `assertTargetStateUnchanged()` checks SHA-256 of `['id', 'updated_at', 'status', 'payment_status', 'lifecycle_state', 'grand_total', 'is_active']`. While `updated_at` catches direct row updates (`LifecycleRbacAuditAndApprovalTest` verifies `409`), child mutations that do not touch the parent's `updated_at` (e.g., closing a POS register, or direct inserts/edits to `sale_items` / `sales_payments`) are **not** included in `computeTargetStateHash()`.
8. **Trigger scope (`ApprovalWorkflowService.php:20-54`):**
   - `config/lifecycle.php:17` defaults `approval_workflow_enabled` to `false`.
   - When `lifecycle_approval_enabled` is not explicitly enabled in DB/env, Maker-Checker triggers **only** for `sale` + `reverse` + `isSaleInClosedRegister($record)` (non-Admin actors). Furthermore, `isSaleInClosedRegister()` (`L176-189`) checks ONLY legacy `pos_register` (`created_at`/`closed_at`), **not** `pos_register_shifts`.

---

## 6. Financial and Inventory Governance Matrix

| Operation | Approval Required? | Required Permissions (Server-Side) | Server-Side Enforced? | Can Bypass Lifecycle / Approval System? | Financial & Inventory Consistency | Historical Records Preserved? |
|---|---|---|---|---|---|---|
| **Sale reversal (`sale` `reverse`)** | Conditional: **Yes** for non-Admin if `isSaleInClosedRegister()` (legacy `pos_register`) OR `lifecycle_approval_enabled=true`. Default **No** for Admin/Open shift/Modern `PosRegisterShift` without legacy `pos_register`. | `reverse_sales`, `void_sales`, `delete_sale`, or `manage_sale` + plan `pos_management` (`SaleLifecycleHandler.php:93`) | `VERIFIED PASS` | **Partial (`VERIFIED FAIL`)**: `DELETE /api/sales/{id}` routes via orchestrator, and `SaleRepository::updateSale` blocks `voided`/`reversed` (`L1158`) & logs `CORRECT` audit (`L1278`). However, `updateSale` does not route edits through `ApprovalWorkflowService`, and `isSaleInClosedRegister()` misses closed `pos_register_shifts` if no legacy `pos_register` matches. | `VERIFIED PASS` (restores FIFO layers, reverses stock movements, posts negative compensating `SalesPayment` + `CashDrawerMovement` if open shift, invalidates P&L cache) | `VERIFIED PASS` (`lifecycle_state='reversed'`, `sales_payments` preserved) |
| **Sale void / hard delete (`sale` `void` / `delete`)** | `void`: Conditional (`lifecycle_approval_enabled`). `delete`: blocked for posted/referenced sales (`422`); allowed for draft/unreferenced only. | `void_sales`, `delete_sale`, `manage_sale` | `VERIFIED PASS` | **No** for `DELETE` (`SaleAPIController::destroy` uses orchestrator). | `VERIFIED PASS` | `VERIFIED PASS` |
| **Customer payment reversal (`sales_payment` `reverse`)** | Conditional (`lifecycle_approval_enabled=true` only; **NOT** triggered by `isSaleInClosedRegister`) | `reverse_sales`, `edit_sale`, or `manage_sale` (`SaleLifecycleHandler.php:98`) | `VERIFIED PASS` | **Partial (`VERIFIED FAIL`)**: `DELETE /api/sales/{id}/payment` uses orchestrator (`SalesPaymentAPIController::deletePayment`). `POST /api/sales/{salesPayment}/payment` (`SalesPaymentRepository::updateSalePayment`) blocks `voided`/`reversed` & closed registers (`L342,349,404`), but bypasses `ApprovalWorkflowService` on open-shift edits and writes `CashDrawerMovement` without `LifecycleAuditLog`. | `VERIFIED PASS` (compensating negative `SalesPayment`, `CashDrawerMovement::TYPE_PAYMENT_REVERSAL` for open shift cash, recalculates `Sale.paid_amount` & `payment_status`) | `VERIFIED PASS` |
| **Purchase reversal / void / delete (`purchase`)** | Conditional (`lifecycle_approval_enabled=true` only; default `false`) | `reverse_purchases`, `void_purchases`, `delete_purchase`, `manage_purchase` + plan `inventory_management` (`PurchaseLifecycleHandler.php:60-61`) | `VERIFIED PASS` | **Partial (`VERIFIED FAIL`)**: `DELETE` uses orchestrator; `PurchaseRepository::updatePurchase` blocks `voided`/`reversed` (`L294`), but `PUT/PATCH /api/purchases/{id}` can edit received items/prices without `ApprovalWorkflowService` or `LifecycleAuditLog`. | `VERIFIED PASS` (blocks if FIFO consumed / active allocations exist / unlinked return coverage broken; restores stock & marks layers `reversed`) | `VERIFIED PASS` |
| **Supplier payment / allocation reversal** | **No** (`NOT` integrated with Lifecycle) | `create_purchase`, `edit_purchase`, or `manage_purchase` + plan `inventory_management` (`routes/api.php:432-436`) | `VERIFIED PASS` (permission + lock) | **Yes (`VERIFIED FAIL` governance gap)**: `SupplierAPIController::reversePayment` (`L428`) and `reverseAllocation` (`L479`) execute directly via `PurchasePaymentService` with idempotency, completely outside `ApprovalWorkflowService` and `LifecycleAuditService`. | `VERIFIED PASS` (creates compensating ledger rows & syncs `Purchase` payment summary) | `VERIFIED PASS` (append-only `PurchasePayment` rows) |
| **Stock adjustments (`adjustment`)** | Conditional (`lifecycle_approval_enabled=true` only; default `false`) | `reverse_inventory_transactions`, `delete_adjustments`, `manage_adjustments` + plan `adjustments` (`InventoryLifecycleHandler.php:68`) | `VERIFIED PASS` | **Yes (`VERIFIED FAIL`)**: `AdjustmentRepository::updateAdjustment` (`L229`) has **NO `lifecycle_state` check** (can mutate already-reversed adjustments via `PUT /api/adjustments/{id}`), no `ApprovalWorkflowService`, and no `LifecycleAuditLog`. | `VERIFIED PASS` for Lifecycle `reverse` | `VERIFIED PASS` for Lifecycle `reverse`; `VERIFIED FAIL` on `updateAdjustment` |
| **Inventory transfers (`transfer`)** | Conditional (`lifecycle_approval_enabled=true` only; default `false`) | `reverse_inventory_transactions`, `delete_transfers`, `manage_transfers` + plan `inventory_management` (`InventoryLifecycleHandler.php:77`) | `VERIFIED PASS` | **Yes (`VERIFIED FAIL`)**: `TransferRepository::updateTransfer` (`L310`) has **NO `lifecycle_state` check**, no `ApprovalWorkflowService`, and no `LifecycleAuditLog`. | `VERIFIED PASS` for Lifecycle `reverse` | `VERIFIED PASS` for Lifecycle `reverse`; `VERIFIED FAIL` on `updateTransfer` |
| **Sale returns & Purchase returns (`sale_return`, `purchase_return`)** | Conditional (`lifecycle_approval_enabled=true` only; default `false`) | `reverse_sales`/`delete_sale_return`/`manage_sale_return` or `reverse_purchases`/`delete_purchase_return`/`manage_purchase_return` | `VERIFIED PASS` | **Yes (`VERIFIED FAIL`)**: `SaleReturnRepository::updateSaleReturn` (`L761`) and `PurchaseReturnRepository::updatePurchaseReturn` (`L833`) check `lifecycle_state` only on *other* records, **never** on the target return being updated! Also no `ApprovalWorkflowService` or `LifecycleAuditLog`. | `VERIFIED PASS` for Lifecycle `reverse` (`FifoLifecycleAndCacheIntegrityTest` not runnable on SQLite) | `VERIFIED PASS` for Lifecycle `reverse`; `VERIFIED FAIL` on direct updates |
| **Expenses (`expense`)** | Conditional (`lifecycle_approval_enabled=true` only; default `false`) | `reverse_expenses`, `delete_expenses`, `manage_expenses` (`FinanceLifecycleHandler.php:29`) | `VERIFIED PASS` *(no `assertPlanFeature` check)* | **Yes (`VERIFIED FAIL`)**: `ExpenseRepository` (`L1-68`) uses `BaseRepository::update()` with **NO `lifecycle_state` guard**, no `ApprovalWorkflowService`, and no `LifecycleAuditLog`. | `VERIFIED PASS` (Lifecycle `reverse` sets `lifecycle_state='reversed'`) | `VERIFIED PASS` for Lifecycle `reverse`; `VERIFIED FAIL` on direct updates |
| **Cash Drawer adjustments & shift reconciliation** | Dedicated Maker-Checker (outside `LifecycleOrchestratorService`) | `approve_shift_reconciliation` (`reconcile`); `manage_pos_screen` / `view_all_pos_shifts` (cross-cashier `recordMovement`) | `VERIFIED PASS` | **Partial (`VERIFIED FAIL` nuance)**: `CashDrawerShiftService::reconcileShift` (`L557-560,590-592`) blocks cashiers from self-approving and blocks same-supervisor dispute resolution, **EXCEPT `SUPER_ADMIN` and `ADMIN` explicitly bypass self-approval** (`! $isOwnerOrSuperAdmin`). Cash drawer `cash_in`/`cash_out` movements do not write `LifecycleAuditLog` (`auditService->record` is called only on `reconcileShift`, `L627`). | `VERIFIED PASS` (append-only `cash_drawer_movements`; disputed count/variance locked) | `VERIFIED PASS` |
| **Master data (`user`, `role`, `store`, `warehouse`, `product`, `customer`, `supplier`, etc.)** | `store` & `user` conditional (`lifecycle_approval_enabled=true`); others no approval | Per-module `archive_*` / `restore_*` / `delete_*` / `manage_*` | `VERIFIED PASS` | `RoleAPIController::destroy` (`L477`), `UserAPIController::destroy`, `StoreRepository::deleteStore` (`L298`), and master controllers route through Lifecycle/DependencyInspector. | `VERIFIED PASS` | `VERIFIED PASS` (blocks hard delete on historical references; archives cleanly) |

---

## 7. Immutable Audit Trail Analysis

Inspected files: `LifecycleAuditLog.php` (`L1-76`), `LifecycleAuditService.php` (`L1-97`), `AuditPayloadSanitizer.php` (`L1-53`), `config/lifecycle.php` (`L25-44`), `database/migrations/2026_12_24_000001` (`L10-38`).

| Requirement | Status | Verified Findings |
|---|---|---|
| **Actor & approver identity** | `VERIFIED PASS` | Records `actor_user_id`, `actor_name`, `actor_role`, `approved_by_user_id`, `approved_by_role` (`LifecycleAuditService.php:63-81`). |
| **Tenant & store identity** | `VERIFIED FAIL` *(store attribution flaw)* | `tenant_id` is recorded accurately, but `resolveStoreId()` (`LifecycleAuditService.php:87-96`) falls back to `Store::where('tenant_id', $tenantId)->value('id')` whenever handlers do not pass `store_id` — which returns the tenant's **first** store rather than the transaction's store/warehouse in multi-store tenants. |
| **Action type, entity type/ID, reference, reason** | `VERIFIED PASS` | Captures `action`, `entity_type`, `entity_id` (string up to 64), `entity_reference`, `reason` (`mb_substr(..., 0, 500)`). Note: `SaleRepository::updateSale` (`L1281`) catches audit exceptions silently (`try/catch (\Throwable) {}`). |
| **Before/after snapshots & related IDs** | `VERIFIED PASS` | `LifecycleOrchestratorService::execute()` captures `$before = $this->snapshotModel($lockedRecord)` (`password` and `remember_token` stripped in `L330-335`) and `$after` via `fresh()` or handler `after_snapshot`, plus `related_transaction_ids`. |
| **Timestamp & timezone** | `VERIFIED PASS` | `created_at` (`UPDATED_AT = null`) set via `now()` (`Laravel` app timezone) and cast to `datetime`. |
| **Approval reference & correlation ID** | `VERIFIED PASS` *(with correlation caveat)* | Links `approval_request_id` cleanly. However, `LifecycleAuditService.php:58` generates a fresh `Str::uuid()` per `record()` call when `X-Correlation-ID` header is absent — meaning `approval_requested`, `approval_approved`, and the executed action (`reverse`) get **different** `correlation_id` values unless the client sends `X-Correlation-ID`. |
| **Application API edit/delete prevention** | `VERIFIED PASS` | No `PUT`/`PATCH`/`DELETE` routes exist for `audit-logs`, and `LifecycleAuditLog::booted()` (`L48-56`) throws `\LogicException('Lifecycle audit logs are immutable.')` on Eloquent `updating` and `deleting` events. |
| **Tamper-proof DB enforcement** | `VERIFIED FAIL` | **Not tamper-proof at the database layer.** `2026_12_24_000001` creates a standard MySQL table with **no** `BEFORE UPDATE` / `BEFORE DELETE` triggers, no `REVOKE UPDATE, DELETE` SQL grants, and no cryptographic hash chaining (`prev_hash`/`row_hash`). Raw SQL or `DB::table('lifecycle_audit_logs')->delete()` succeeds unimpeded. (Report claim rule: immutability holds **only** through Eloquent and missing API mutation routes.) |
| **Tenant isolation on inspection** | `VERIFIED PASS` | `LifecycleController::auditLogs()` (`L142-144`) enforces `where('tenant_id', $user->tenant_id)` for all non-`SUPER_ADMIN` users. |
| **Sensitive data sanitization** | `VERIFIED PASS` | `AuditPayloadSanitizer` (`L13-51`) recursively redacts any key containing case-insensitive substrings from `config('lifecycle.audit_sensitive_keys')` (`password`, `remember_token`, `api_key`, `secret`, `webhook_secret`, `stripe_*`, `paypal_*`, `razorpay_*`, `paystack_secret`, `token`, `authorization`, `cvv`, `card_number`, `pin`) to `'[REDACTED]'` and truncates strings > 2000 chars. Caveat: `related_transaction_ids` and `reason` do not pass through `AuditPayloadSanitizer`. |

---

## 8. Security and Multi-Tenant Isolation

- **Tenant Isolation (`VERIFIED PASS`):**
  - `LifecycleController::approvals()` (`L86-88`) and `auditLogs()` (`L142-144`) scope queries to `$user->tenant_id` for all non-`SUPER_ADMIN` callers.
  - `ApprovalWorkflowService::assertCanReview()` (`L125-127`) rejects cross-tenant review (`approve`/`reject`) with `403 AuthorizationException`.
  - Domain handlers (`BaseLifecycleHandler::resolveTenantScopedQuery`, `SaleLifecycleHandler::resolveRecord` for `sales_payment`) filter records by `$actor->tenant_id` before any dependency inspection or mutation, preventing IDOR against foreign tenants' record IDs. Verified by `LifecycleRbacAuditAndApprovalTest::test_rbac_and_cross_tenant_isolation_block_unauthorized_requests`.
- **Store / Branch Isolation (`VERIFIED FAIL`):**
  - Neither `LifecycleController::approvals()` nor `auditLogs()` scopes results by the user's assigned `store_id` (`UserStore`) when a tenant owns multiple stores. Any user within a multi-store tenant who holds `view_lifecycle_audit` or `approve_sensitive_operations` can view and approve/reject lifecycle requests belonging to **other stores in the same tenant** (compounded by `createRequest` setting `store_id` to the tenant's first store).
- **Role & Permission Enforcement (`VERIFIED PASS` backend / `VERIFIED FAIL` UI alignment):**
  - Seeded permissions (`2026_12_24_000005`: 17 permissions) map `approve_sensitive_operations` + `view_lifecycle_audit` to `admin`, `system_preset_admin`, `system_preset_manager`; `archive_products` + `manage_stock_adjustments` to `system_preset_inventory_staff`; and `reverse_expenses` + `view_lifecycle_audit` to `system_preset_accountant`.
  - Server-side `LifecycleController` + Handlers enforce permissions independently of UI hiding.
  - Defect: `asideConfig.js:726`, `routes.js:836`, and `LifecycleActionModal.jsx:188` treat `manage_setting` as valid for Lifecycle Governance, but backend `LifecycleController` (`L76, 134`) and `assertCanReview()` (`L121`) deny `manage_setting`-only actors with HTTP `403`.
- **Maker-Checker Separation (`VERIFIED PASS` in Lifecycle backend; `VERIFIED FAIL` in UI & Cash Drawer Admin bypass):**
  - `ApprovalWorkflowService::assertCanReview()` blocks same-user approval/rejection (`422`), and `LifecycleAuditViewer.jsx` fails to disable `Approve` due to `loginUser?.id` bug (and omits `disabled={isOwn}` on `Reject`).
  - `CashDrawerShiftService::reconcileShift()` (`L557-560, 590-592`) explicitly exempts `SUPER_ADMIN` and `ADMIN` from same-user reconciliation/dispute separation.
- **Mass Assignment & Validation (`VERIFIED PASS`):**
  - `LifecycleController` validates strict subsets (`reason`, `note`/`notes`), sanitizes `payload_json`, and never exposes `approve` / `reject` status or `lifecycle_state` via request mass-assignment (`LifecycleApprovalRequest::create` sets explicit fields; handlers use `forceFill` on specific columns).
- **Race Conditions (`VERIFIED PASS` for Checker `approveRequest`; `VERIFIED FAIL` for Maker `createRequest`):**
  - Checker `approveRequest` uses `DB::transaction` + `lockForUpdate()` on `LifecycleApprovalRequest`.
  - Maker `createRequest` checks for duplicate `pending` rows without a row/table lock or DB unique constraint, allowing concurrent duplicate pending requests.
- **Blind-Close Financial Data Exposure (`VERIFIED PASS` in Cash Drawer; `NOT APPLICABLE` in Lifecycle):**
  - `CashDrawerShiftAPIController` redacts 10 expected-cash keys when blind-closing is active for non-privileged roles (`L18-29, 55-63`), while `LifecycleAuditViewer` requires `view_lifecycle_audit` or `approve_sensitive_operations`.

---

## 9. Database Integrity

Inspected migrations (`2026_12_24_000001` through `2026_12_24_000005`; **none executed during audit**):

- **Tables & Indexes (`2026_12_24_000001`):**
  - `lifecycle_audit_logs`: columns & composite indexes `lal_tenant_entity_idx (tenant_id, entity_type, entity_id)` and `lal_tenant_action_created_idx (tenant_id, action, created_at)`. No `updated_at`.
  - `lifecycle_approval_requests`: columns & composite indexes `lar_tenant_status_entity_idx (tenant_id, status, entity_type)` and `lar_tenant_target_status_idx (tenant_id, entity_type, entity_id, status)`.
- **Foreign Keys & Cascade Hardening (`2026_12_24_000004`):**
  - `2026_12_24_000004` converts 38 MySQL foreign keys across customers, users, suppliers, warehouses, products, categories, brands, expenses, sales, purchases, adjustments, and transfers from `ON DELETE CASCADE` to `ON DELETE RESTRICT` (aborting cleanly if orphan rows exist).
  - **Gap 1:** `2026_12_24_000004` exits early on non-MySQL (`if (DB::getDriverName() !== 'mysql') return;`), so SQLite integration tests rely exclusively on application-level guards.
  - **Gap 2:** Neither `lifecycle_audit_logs` nor `lifecycle_approval_requests` defines database-level foreign keys (`approval_request_id` on `lifecycle_audit_logs` has an index, no FK; `tenant_id`/`store_id`/`actor_user_id`/`requested_by`/`reviewed_by` have no FKs — partially intentional so historical logs outlive deletions, though `approval_request_id` referencing `lifecycle_approval_requests.id` could safely use `RESTRICT`).
- **Missing Unique / Check Constraints:**
  - `lifecycle_approval_requests` has **no** unique constraint or generated-column uniqueness guard preventing duplicate `pending` rows for the same `(tenant_id, entity_type, entity_id, action)`.
  - `status` (`lifecycle_approval_requests`) and `lifecycle_state` (`sales`, `purchases`, etc. in `2026_12_24_000003`) are `VARCHAR` columns without DB-level `CHECK` / `ENUM` constraints.
- **Transaction Boundaries:**
  - `LifecycleOrchestratorService::execute()` (`L174-209`) runs `resolveRecord(..., true)` (`lockForUpdate`), handler mutation, and `LifecycleAuditService::record()` atomically inside `DB::transaction` guarded by `Cache::lock("lifecycle:{$entityType}:{$id}:{$action}", 15)`.
  - `LifecycleOrchestratorService::approveRequest()` (`L228-289`) breaks atomicity across two separate operations (commits `approved` status first, then calls `execute()` outside that transaction).

---

## 10. Existing Test Results

Only safe isolated SQLite `:memory:` PHPUnit tests and mocked-API Jest tests were executed. **No tests were run against `digital_inventory_pos` or any MySQL database.**

### Executed Commands & Observed Outcomes

| Suite | Command | Result | Exact Coverage Observed |
|---|---|---|---|
| **PHPUnit — Lifecycle RBAC, Audit & Approval** | `./vendor/bin/phpunit tests/Feature/Lifecycle/LifecycleRbacAuditAndApprovalTest.php` | **`VERIFIED PASS`** (`6 tests, 50 assertions`) | 1. RBAC & cross-tenant isolation; 2. Closed register Maker-Checker workflow & immutable audit sanitization; 3. Audit payload sanitizer strips secrets/credentials; 4. Stale `target_state_hash` -> `409 Conflict` & rejection with note; 5. Disabled plan feature blocks with `403`; 6. Five predefined role templates enforce RBAC & audit fields. |
| **PHPUnit — Master Lifecycle Safety** | `./vendor/bin/phpunit tests/Feature/Lifecycle/MasterLifecycleSafetyTest.php` | **`VERIFIED PASS`** (`4 tests, 44 assertions`) | Customer/User/Store/Product delete-blocking (`422`), archive/restore, barcode exclusion when archived, payment method archival, blocked sale creation on archived entities. |
| **PHPUnit — Transaction Reversal Engine** | `./vendor/bin/phpunit tests/Feature/Lifecycle/TransactionReversalEngineTest.php` | **`VERIFIED PASS`** (`4 tests, 38 assertions`) | Purchase FIFO-consumed block & unconsumed reversal, Sale/Payment/Expense reversals & closed register snapshot + P&L recalculation, Transfer & Adjustment reversals, duplicate reversal blocking (`422`). |
| **PHPUnit — Sale Delete Safety** | `./vendor/bin/phpunit tests/Feature/SaleDeleteSafetyTest.php` | **`VERIFIED PASS`** (`1 test, 15 assertions`) | Existing sale delete safety regression check passed. |
| **PHPUnit — Cash Drawer Final Audit Remediation** | `./vendor/bin/phpunit tests/Feature/CashDrawerFinalAuditRemediationTest.php` | **`VERIFIED PASS`** (`5 tests, 69 assertions`) | Open/closed shift cash payment updates, compensating cash drawer movements, blind-close & register authorization checks. |
| **PHPUnit — FIFO Lifecycle & Cache Integrity** | `./vendor/bin/phpunit tests/Feature/FifoLifecycleAndCacheIntegrityTest.php` | **`NOT VERIFIED`** *(7 errors, 0 assertions)* | Fails immediately in `setUp()` on SQLite (`no such table: tenants`) because this suite expects a live MySQL schema; not run on MySQL per safety rules. |
| **Jest — Data Lifecycle UX Components** | `SKIP_PREFLIGHT_CHECK=true CI=true ./node_modules/.bin/react-scripts test --watchAll=false --roots resources/pos/src --testMatch "**/__tests__/**/*.test.js" --testPathPattern="lifecycleActionModal"` | **`VERIFIED PASS`** (`1 suite, 8 tests`) | Blocked product inspection & archive, unreferenced hard delete, restore, posted sale reversal & `202` pending approval modal, failed inspection retry UI, status badges, `requires_approval_for_reverse` + draft void, and `LifecycleAuditViewer` reject note & snapshot modal (with mocked `loginUser: { id: 1 }`). |

### Critical Test Coverage Gaps Identified

1. **Failed execution after approval (`approveRequest` split-transaction failure):** No test verifies rollback/recovery if `execute()` throws or returns `422` after `LifecycleApprovalRequest` is marked `approved`.
2. **Concurrent duplicate pending Maker submissions & concurrent Checker approvals:** `lockForUpdate` in `approveRequest()` and race condition in `createRequest()` have no concurrency test.
3. **Real Redux `loginUser.user.id` shape in Jest:** `lifecycleActionModal.test.js:389` mocks `{ id: 1 }` instead of `{ token, user: { id: 1 }, roles, permissions }`, masking the production self-approval UI defect.
4. **Pagination, expired approvals, and `LifecycleAuditViewer` detail/filtering flows:** Not tested in Jest (`LifecycleAuditViewer` only has 1 test verifying reject & inspect).
5. **Cross-store isolation within a multi-store tenant:** `LifecycleRbacAuditAndApprovalTest` tests cross-tenant isolation, not Store A vs Store B isolation within one tenant.
6. **Direct `PUT` update bypasses against `voided`/`reversed` Adjustment, Transfer, Expense, SaleReturn, PurchaseReturn:** Untested.
7. **Modern `PosRegisterShift` closed-shift detection in `ApprovalWorkflowService::isSaleInClosedRegister`:** Only legacy `POSRegister` is tested.

---

## 11. Findings Ranked Critical / High / Medium / Low

### Critical

- **[CRIT-01] `approveRequest()` Splits Approval Status Commit and Execution Across Unprotected Boundary (`VERIFIED FAIL`)**
  - **Location:** `app/Services/Lifecycle/LifecycleOrchestratorService.php:228-289`
  - **Detail:** DB transaction #1 (`L228-274`) sets `LifecycleApprovalRequest.status = 'approved'`, records `approval_approved`, and commits. Afterward (`L279-287`), `$this->execute(..., bypassApprovalGate: true)` runs outside transaction #1. If execution returns `422` (e.g., FIFO layer consumed after request submission, insufficient warehouse stock, payment allocation added) or `409` (`LIFECYCLE_LOCK_CONFLICT`) or throws an exception, the approval request stays permanently `approved` with zero execution and cannot be retried (`409`).

### High

- **[HIGH-01] Direct `PUT`/`PATCH` Updates Bypass `lifecycle_state` Guards & Audit Trail on 5 Transaction Types (`VERIFIED FAIL`)**
  - **Location:** `app/Repositories/AdjustmentRepository.php:229`, `app/Repositories/TransferRepository.php:310`, `app/Repositories/ExpenseRepository.php:1-68`, `app/Repositories/SaleReturnRepository.php:761`, `app/Repositories/PurchaseReturnRepository.php:833`; also `app/Http/Controllers/API/SupplierAPIController.php:428,479` & `app/Services/SupplierLedger/PurchasePaymentService.php:666,711`
  - **Detail:** Editing an already `voided` or `reversed` Adjustment, Transfer, Expense, SaleReturn, or PurchaseReturn is **not blocked** in their update repository methods (unlike `SaleRepository::updateSale` and `PurchaseRepository::updatePurchase`), allowing silent post-reversal ledger/stock mutation without `LifecycleAuditLog` or Maker-Checker approval. Supplier payment/allocation reversals also bypass `ApprovalWorkflowService` and `LifecycleAuditService`.
- **[HIGH-02] Closed-Shift Maker-Checker Only Checks Legacy `pos_register` & Governance Toggle Has No UI/Controller Exposure (`VERIFIED FAIL`)**
  - **Location:** `app/Services/Lifecycle/ApprovalWorkflowService.php:20-54, 176-189`; `config/lifecycle.php:17`; `app/Http/Controllers/API/SettingAPIController.php` (absent)
  - **Detail:** `approval_workflow_enabled` defaults to `false`, and no UI or API setting exists to manage `lifecycle_approval_enabled`. Out-of-the-box, Maker-Checker triggers **only** for `sale` + `reverse` matching legacy `pos_register` rows (`isSaleInClosedRegister`), ignoring `pos_register_shifts` (when a shift has no matching `pos_register` range), `sales_payment`, `sale_return`, `purchase`, `adjustment`, `transfer`, and `expense`. Additionally, `Role::ADMIN` unconditionally bypasses `requiresApproval()` (`L27`).
- **[HIGH-03] `LifecycleAuditViewer.jsx` Reads Wrong Redux User Path (`loginUser?.id`), Breaking Client-Side Self-Approval Guard (`VERIFIED FAIL`)**
  - **Location:** `resources/pos/src/shared/lifecycle/LifecycleAuditViewer.jsx:17, 113, 213-244`; `resources/pos/src/store/action/authAction.js:52-54`; `app/Http/Controllers/API/AuthController.php:76-90`
  - **Detail:** Redux `state.loginUser` stores `{ token, user: { id, ... }, roles, permissions }`, not `{ id, ... }`. `loginUser?.id` is always `undefined`, so `isOwn` is always false in production and the `Approve` button is never disabled for a user's own request. Moreover, `Reject` (`L232`) has no `disabled={isOwn}` at all, despite backend `assertCanReview()` blocking self-rejection (`422`).
- **[HIGH-04] Frontend Missing Pagination, Request Detail Modal, Search, Date Filters, & Status Options (`VERIFIED FAIL`)**
  - **Location:** `resources/pos/src/shared/lifecycle/LifecycleAuditViewer.jsx:33-64, 142-286`
  - **Detail:** `loadApprovals` and `loadAuditLogs` overwrite state with `res?.data?.data` without storing `current_page` / `last_page` / `total`, silently truncating lists beyond 1 page. Approval rows omit requester/reviewer names, `entity_reference`, `expires_at`, `review_note`, and `payload_json`, and provide no inspect modal. Audit logs lack date-range (`start_date`/`end_date`) and `entity_id` inputs even though `LifecycleController::auditLogs()` implements them.

### Medium

- **[MED-01] Permission Mismatch Between Frontend (`manage_setting`) and Backend (`approve_sensitive_operations` / `view_lifecycle_audit`) (`VERIFIED FAIL`)**
  - **Location:** `resources/pos/src/config/asideConfig.js:723-726`; `resources/pos/src/routes.js:833-836`; `resources/pos/src/shared/lifecycle/LifecycleActionModal.jsx:188`; `app/Http/Controllers/API/LifecycleController.php:76, 134`; `app/Services/Lifecycle/ApprovalWorkflowService.php:121`
  - **Detail:** Users with `manage_setting` (without `approve_sensitive_operations`/`view_lifecycle_audit`) see the Lifecycle menu & route and `"Approval Workflow"` badge hints, then fail with HTTP `403` on API calls. Conversely, `view_lifecycle_audit`-only users (e.g., `system_preset_accountant`) see active `Approve`/`Reject` buttons in the queue UI before receiving `403`.
- **[MED-02] Multi-Store Scope Missing on Approvals/Audit Queries & Wrong `store_id` Attribution (`VERIFIED FAIL`)**
  - **Location:** `app/Http/Controllers/API/LifecycleController.php:86-94, 142-144`; `app/Services/Lifecycle/ApprovalWorkflowService.php:65-67`; `app/Services/Lifecycle/LifecycleAuditService.php:87-96`
  - **Detail:** Both endpoints filter solely by `tenant_id`, allowing users in one branch to inspect/approve requests for another branch in multi-store tenants, while `createRequest()` and `LifecycleAuditService::resolveStoreId()` always resolve to the tenant's first `stores.id` rather than the record's actual store/warehouse.
- **[MED-03] Maker Duplicate Pending Request Race Condition & Incomplete `target_state_hash` (`VERIFIED FAIL`)**
  - **Location:** `app/Services/Lifecycle/ApprovalWorkflowService.php:88-96, 154-166`; `database/migrations/2026_12_24_000001:41-64`
  - **Detail:** No DB unique index or pessimistic lock guards `createRequest()` against simultaneous duplicate submissions; and `computeTargetStateHash()` excludes child records (`sale_items`, `paid_amount`, `payments`, `pos_register.closed_at`), missing state changes that don't bump parent `updated_at`.
- **[MED-04] Database-Level Audit Log Immutability & FK Coverage Limitations (`VERIFIED FAIL`)**
  - **Location:** `app/Models/LifecycleAuditLog.php:48-56`; `database/migrations/2026_12_24_000001:10-38`; `database/migrations/2026_12_24_000004:82-84`
  - **Detail:** `lifecycle_audit_logs` has no DB-level `UPDATE`/`DELETE` trigger or hash chain (raw DB queries bypass Eloquent `booted()` hooks), and no FK on `approval_request_id`.
- **[MED-05] `correlation_id` Fails to Link Lifecycle Stages Without Client Header & Cash Drawer Admin Self-Reconciliation Bypass (`VERIFIED FAIL`)**
  - **Location:** `app/Services/Lifecycle/LifecycleAuditService.php:58`; `app/Services/CashDrawer/CashDrawerShiftService.php:557-560, 590-592`
  - **Detail:** Each `LifecycleAuditService::record()` call creates a random UUID when `X-Correlation-ID` is absent; and `CashDrawerShiftService::reconcileShift()` allows `ADMIN` / `SUPER_ADMIN` to self-approve or self-resolve disputes on shifts they operated as cashier.
- **[MED-06] Missing `assertPlanFeature` on `FinanceLifecycleHandler` (`expense`) & Missing Client-Side Rejection Min-Length Validation**
  - **Location:** `app/Services/Lifecycle/Handlers/FinanceLifecycleHandler.php:27-32`; `resources/pos/src/shared/lifecycle/LifecycleAuditViewer.jsx:345-355`

---

## 12. Exact Source File Paths and Line References

- Frontend:
  - `resources/pos/src/config/asideConfig.js:717-734`
  - `resources/pos/src/routes.js:830-839`
  - `resources/pos/src/components/settings/SettingsDashboardCards.jsx:1-178`
  - `resources/pos/src/shared/lifecycle/LifecycleAuditViewer.jsx:17, 33-64, 113, 142-286, 213-244, 345-420`
  - `resources/pos/src/shared/lifecycle/LifecycleActionModal.jsx:1-386` (permissions `L185-189`, inspect retry `L213-227`)
  - `resources/pos/src/shared/lifecycle/ApprovalRequestModal.jsx:1-45`
  - `resources/pos/src/shared/lifecycle/ReversalConfirmationModal.jsx:1-88`
  - `resources/pos/src/shared/lifecycle/lifecycleApi.js:1-49`
  - `resources/pos/src/store/action/authAction.js:43-54`
  - `resources/pos/src/__tests__/lifecycleActionModal.test.js:389`
- Backend:
  - `routes/api.php:428-448, 784-794`
  - `config/lifecycle.php:1-45`
  - `app/Http/Controllers/API/AuthController.php:68-112`
  - `app/Http/Controllers/API/LifecycleController.php:1-164`
  - `app/Services/Lifecycle/LifecycleOrchestratorService.php:48-70, 72-215, 222-289, 291-318, 330-339`
  - `app/Services/Lifecycle/ApprovalWorkflowService.php:20-54, 64-116, 118-144, 146-189`
  - `app/Services/Lifecycle/LifecycleAuditService.php:17-96`
  - `app/Services/Lifecycle/AuditPayloadSanitizer.php:7-52`
  - `app/Services/Lifecycle/Handlers/SaleLifecycleHandler.php:85-109, 121-205, 311-365`
  - `app/Services/Lifecycle/Handlers/PurchaseLifecycleHandler.php:55-68, 101-175`
  - `app/Services/Lifecycle/Handlers/InventoryLifecycleHandler.php:49-83`
  - `app/Services/Lifecycle/Handlers/FinanceLifecycleHandler.php:25-68`
  - `app/Models/LifecycleAuditLog.php:1-76` (`booted()` `L48-56`)
  - `app/Models/LifecycleApprovalRequest.php:1-65`
  - `app/Repositories/SaleRepository.php:1158-1166, 1276-1290`
  - `app/Repositories/PurchaseRepository.php:294-296`
  - `app/Repositories/AdjustmentRepository.php:229-268`
  - `app/Repositories/TransferRepository.php:310-365`
  - `app/Repositories/ExpenseRepository.php:1-68`
  - `app/Repositories/SaleReturnRepository.php:761-815`
  - `app/Repositories/PurchaseReturnRepository.php:833-865`
  - `app/Http/Controllers/API/SupplierAPIController.php:428-529`
  - `app/Services/CashDrawer/CashDrawerShiftService.php:541-648`
- Migrations:
  - `database/migrations/2026_12_24_000001_create_lifecycle_audit_and_approval_tables.php:1-73`
  - `database/migrations/2026_12_24_000002_add_archive_lifecycle_columns_to_master_tables.php:1-118`
  - `database/migrations/2026_12_24_000003_add_document_lifecycle_columns_to_transaction_tables.php:1-149`
  - `database/migrations/2026_12_24_000004_harden_foreign_keys_to_prevent_destructive_cascades.php:1-166`
  - `database/migrations/2026_12_24_000005_seed_lifecycle_permissions.php:1-149`

---

## 13. Non-Destructive Reproduction Steps (Audit / Verification Only)

*(Do NOT run against production or development `digital_inventory_pos` data; use code inspection or an isolated test harness only.)*

1. **Reproduce `[CRIT-01]` (Approved-but-unexecuted request in isolated PHPUnit test):**
   - Maker creates a reversal `LifecycleApprovalRequest` for an unconsumed `Purchase` (`status = 'pending'`).
   - Consume part of the purchase's inventory (changing `inventory_cost_layers.quantity_remaining` without touching `purchases.updated_at` so `target_state_hash` stays identical).
   - Checker calls `POST /api/lifecycle/approvals/{id}/approve`.
   - Observed result: `PurchaseLifecycleHandler` throws/blocks with `422` inside `$this->execute()`, while DB transaction #1 has already committed `lifecycle_approval_requests.status = 'approved'` and an `approval_approved` audit entry. Re-attempting `approve` returns `409 ("Approval request is already approved.")`.
2. **Reproduce `[HIGH-03]` (UI self-approval button enabled for requester):**
   - Authenticate via `POST /api/login` (`AuthController::buildAuthenticatedPayload()` puts user object under `data.user`), populating Redux `state.loginUser = { token, user: { id: 10 }, ... }`.
   - Have user `#10` submit an approval request (`requested_by = 10`) and open `/user/lifecycle-governance`.
   - Observed result: `LifecycleAuditViewer.jsx:113` evaluates `loginUser?.id` -> `undefined`; `isOwn` is falsy, leaving `Approve` clickable (clicking it still triggers server `422` from `ApprovalWorkflowService::assertCanReview()`).
3. **Reproduce `[HIGH-01]` (Updating an already-reversed Adjustment/Transfer/Expense):**
   - Reverse an Adjustment (`POST /api/lifecycle/adjustment/{id}/reverse`) so `lifecycle_state = 'reversed'`.
   - Call `PUT /api/adjustments/{id}` (`AdjustmentAPIController::update` -> `AdjustmentRepository::updateAdjustment`).
   - Observed result: Because `updateAdjustment()` lacks a `lifecycle_state` guard, the edit succeeds and mutates stock/records on a reversed document with no `LifecycleAuditLog`.
4. **Reproduce `[MED-01]` (`manage_setting` 403 mismatch):**
   - Assign a role with `manage_setting` only (without `approve_sensitive_operations` or `view_lifecycle_audit`).
   - Observed result: Sidebar & `/user/lifecycle-governance` route allow navigation (`asideConfig.js:726`, `routes.js:836`), then both `GET /api/lifecycle/approvals` and `GET /api/lifecycle/audit-logs` return HTTP `403`.

---

## 14. Recommended Remediation Phases

### Phase 1 — Transactional Integrity & Data Mutation Guards (Mandatory Pre-Production Blockers)
1. **Unify `approveRequest()` + `execute()` inside one `DB::transaction`** (or revert/mark `failed` on execution failure inside a single transaction/savepoint boundary) so an approval request never ends in `approved` when business execution fails.
2. **Add `lifecycle_state` (`voided`/`reversed`) guards** to `AdjustmentRepository::updateAdjustment`, `TransferRepository::updateTransfer`, `SaleReturnRepository::updateSaleReturn`, `PurchaseReturnRepository::updatePurchaseReturn`, and `ExpenseRepository`, and log `CORRECT` audit events uniformly.
3. **Fix `ApprovalWorkflowService::createRequest()` concurrency & `isSaleInClosedRegister()`:** Add `lockForUpdate()` / active-pending uniqueness enforcement, and include `pos_register_shifts` (`closed` / `reconciled` / `disputed`) alongside legacy `pos_register` and child payments/sale returns.

### Phase 2 — Governance Frontend Fixes & Permission Alignment
1. **Fix `LifecycleAuditViewer.jsx`:** Use `loginUser?.user?.id ?? loginUser?.id`, disable both `Approve` and `Reject` when `isOwn`, hide action buttons when actor lacks `approve_sensitive_operations` (or `ADMIN`/`SUPER_ADMIN`), enforce `minLength={2}` on Reject notes, add full pagination controls (`current_page`, `last_page`, `total`), add a Request Detail inspection modal (`requester`, `reviewer`, `payload_json`, `expires_at`, `review_note`), and expose `start_date`, `end_date`, `entity_id`, and `expired` filter controls.
2. **Align permissions** across `asideConfig.js`, `routes.js`, `LifecycleActionModal.jsx`, and `LifecycleController` (either remove `manage_setting` from governance UI routes/hints or explicitly grant `view_lifecycle_audit` only to intended governance roles).
3. **Expose `lifecycle_approval_enabled` setting** in Store/POS Governance Settings UI + `SettingAPIController` with tenant-owner authorization.

### Phase 3 — Hardening, Store Scoping & Test Expansion
1. Enforce optional/branch-level `store_id` resolution and filtering in `LifecycleController`, `ApprovalWorkflowService`, and `LifecycleAuditService`.
2. Expand `computeTargetStateHash()` to include key child aggregates (`paid_amount`, item counts/checksums, linked register shift status) and propagate a consistent `correlation_id` across approval creation, decision, and execution.
3. Optionally route `SupplierAPIController::reversePayment` / `reverseAllocation` through `LifecycleAuditService` + `ApprovalWorkflowService`, and add DB-level `BEFORE UPDATE/DELETE` triggers on `lifecycle_audit_logs` on MySQL.
4. Add automated PHPUnit + Jest tests for all 7 identified coverage gaps (especially split-transaction failure recovery, concurrent submissions, `loginUser.user.id` Redux shape, pagination, and post-reversal `PUT` update blocks).

---

## 15. Explicit List of Unverified Items (`NOT VERIFIED`)

The following items could not be verified dynamically under read-only constraints and remain **`NOT VERIFIED`** at runtime:

1. **MySQL-only execution of `FifoLifecycleAndCacheIntegrityTest`** (`tests/Feature/FifoLifecycleAndCacheIntegrityTest.php` errored 7/7 in SQLite `:memory:` due to missing MySQL schema setup; skipped on `digital_inventory_pos` per strict safety rules).
2. **Production / live MySQL migration state & `2026_12_24_000004` orphan-FK check:** No migrations or database queries were executed against MySQL (`digital_inventory_pos` or staging), so live MySQL FK hardening (`ON DELETE RESTRICT`) and seeded permission rows on the local MySQL instance are not verified at runtime.
3. **Live browser rendering & end-to-end network interaction of `/user/lifecycle-governance`** (no bundle rebuild or Playwright/browser session run; frontend audited via static code inspection and mocked Jest unit/component suite).
4. **Cross-module UI behavior for all 24 `LifecycleActionModal` callers** (only `lifecycleActionModal.test.js` mocked tests + caller `grep` wiring verified; individual module Redux refresh flows post-reversal not executed in browser).
5. **Production `.env` overrides** (`LIFECYCLE_APPROVAL_WORKFLOW_ENABLED`, `LIFECYCLE_STRICT_REVERSE_ENABLED`, queue/cache driver behavior under concurrent multi-worker `Cache::lock`) — `.env` was not accessed per strict safety rules.

---

## Final Safety Verification

- **Git branch:** `main`
- **Git HEAD before:** `54fe961be8fef291388567d2129a595b4fdf7956`
- **Git HEAD after:** `54fe961be8fef291388567d2129a595b4fdf7956` (verified unchanged)
- **Application source files changed:** None (only this report file created)
- **Migrations executed:** None
- **Database records modified:** None
- **Production accessed:** None
- **Commits, pushes, or deployments:** None
- **Exact report path:** `docs/qa/STOCKMATE_DATA_LIFECYCLE_GOVERNANCE_INDEPENDENT_AUDIT.md`

---

## Final Production Readiness Recommendation

**Recommendation: Do NOT release Data Lifecycle Governance & Maker-Checker Approvals as production-complete yet (`FAIL`).** While the underlying entity dependency inspection, non-destructive archival, and compensating financial/inventory reversal handlers work reliably in isolated SQLite tests, **remediation of Phase 1 (`approveRequest()` transaction atomicity, `PosRegisterShift` closed-shift detection, and post-reversal `PUT` update blocks) and Phase 2 (`LifecycleAuditViewer.jsx` `loginUser.user.id` fix, pagination, request detail view, and `manage_setting` permission alignment) is required first.**
