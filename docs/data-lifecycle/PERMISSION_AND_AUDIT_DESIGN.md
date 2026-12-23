# StockMate — Global Data Lifecycle & Transaction Correction Engine
## 5. Permission & Audit Design (`PERMISSION_AND_AUDIT_DESIGN.md`)

---

### 1. Permission Architecture

#### 1.1 Current State Alignment
StockMate uses Spatie Permissions (`roles`, `permissions`, `role_has_permissions`, `model_has_roles`) with:
- Single-effective-role resolution per store (`App\Services\Rbac\RoleResolutionService::resolveEffectiveRole`) — staff never union permissions from multiple roles or direct `model_has_permissions` bypasses.
- Predefined Role Templates (`App\Services\Rbac\RoleTemplateRegistry`: `system_preset_admin`, `system_preset_manager`, `system_preset_pos_operator`, `system_preset_inventory_staff`, `system_preset_accountant`).
- Granular CRUD permissions (`view_*`, `create_*`, `edit_*`, `delete_*`) + legacy `manage_*` read-only fallback (`AppBaseController::authorizeModuleAction`).
- SaaS plan/module enforcement (`CheckPlanFeature` middleware + `PlanFeatureService` + `EntitlementResolverService`).

#### 1.2 New Lifecycle Permissions Catalog

| Permission Key | Display Name | Scope / Allowed Operations | Default Role Templates |
|---|---|---|---|
| `delete_products` *(existing)* | Delete Products | Hard-delete **unreferenced** products/variations with 0 stock & 0 movements | `admin`, `system_preset_admin` ONLY |
| `archive_products` | Archive Products | Archive `MainProduct` or `Product` SKUs (`is_active = false`) | `admin`, `system_preset_admin`, `system_preset_manager`, `system_preset_inventory_staff` |
| `restore_products` | Restore Products | Restore archived products/variations (subject to quota & SKU uniqueness) | `admin`, `system_preset_admin`, `system_preset_manager` |
| `archive_master_data` | Archive Master Records | Archive/deactivate Categories, Brands, Units, Variations, Customers, Suppliers, Warehouses, Expense Categories, Payment Methods, Taxes, Coupons | `admin`, `system_preset_admin`, `system_preset_manager` |
| `restore_master_data` | Restore Master Records | Restore archived master records | `admin`, `system_preset_admin`, `system_preset_manager` |
| `void_sales` | Void Sales & Holds | Void eligible draft/pending or same-shift open-register sales (`Sale`), void/discard `Quotation` / `Hold` | `admin`, `system_preset_admin`, `system_preset_manager` |
| `reverse_sales` | Reverse Posted Sales | Create compensating reversal for posted/completed `Sale`, `SaleReturn`, and `SalesPayment` | `admin`, `system_preset_admin`, `system_preset_manager` (or requires approval) |
| `void_purchases` | Void Purchases | Void `PENDING`/`ORDERED` purchases and pending purchase returns | `admin`, `system_preset_admin`, `system_preset_manager` |
| `reverse_purchases` | Reverse Posted Purchases | Create compensating reversal for `RECEIVED` `Purchase`, `PurchaseReturn`, and supplier `PurchasePayment`/`Allocation` | `admin`, `system_preset_admin`, `system_preset_manager` |
| `reverse_inventory_transactions` | Reverse Inventory Transactions | Reverse posted `Adjustment` and `Transfer` documents (compensating `StockMovement` + FIFO layer restoration) | `admin`, `system_preset_admin`, `system_preset_manager`, `system_preset_inventory_staff` (with approval optional) |
| `manage_stock_adjustments` *(complement existing `*_adjustments`)* | Manage Stock Adjustments | Create/post/correct inventory adjustments & warehouse stock imports | `admin`, `system_preset_admin`, `system_preset_manager`, `system_preset_inventory_staff` |
| `reverse_expenses` | Void / Reverse Expenses | Void or reverse posted `Expense` records | `admin`, `system_preset_admin`, `system_preset_accountant`, `system_preset_manager` |
| `approve_sensitive_operations` | Approve Sensitive Operations | Approve or reject maker-checker requests (`lifecycle_approval_requests`) | `admin`, `system_preset_admin` (optionally `system_preset_manager` for cashier voids) |
| `view_lifecycle_audit_logs` | View Lifecycle Audit Logs | Read-only inspection of `lifecycle_audit_logs` for the active store/tenant | `admin`, `system_preset_admin`, `system_preset_accountant` |

#### 1.3 Multi-Layer Enforcement Model (Defense-in-Depth)
UI visibility (`resources/pos/src/constants/index.js` + `getPermission()`) is **never** trusted alone. Every lifecycle operation passes 5 backend gates:
1. **Route Middleware Gate:** `auth:sanctum`, `verified`, `active_user`, `check_subscription`, `active_role`, `plan_feature:<module>`, and `permission:<specific_lifecycle_permission>`.
2. **SaaS Module / Feature Entitlement Gate:** `EntitlementResolverService` / `PlanFeatureService` confirms the tenant's active subscription plan includes the target module (`pos_management`, `inventory_management`, `adjustments`, `roles_permission`, `reports`).
3. **Tenant & Store Boundary Gate:** Target model resolved strictly inside `tenant_id` (and `store_id` for `Warehouse`, `Store`, `Role`, `ImportJob`). Cross-tenant IDs always fail closed with `404`/`403`.
4. **Privilege-Escalation & Role Guard:**
   - Only `superadmin` or account owner (`admin`) can deactivate/archive a Store or Store Admin user.
   - A maker (requester) **cannot approve their own** `lifecycle_approval_requests` row (`approver_id !== requested_by`), enforced in `ApprovalWorkflowService`.
   - `manage_*` legacy permissions **do not** grant destructive `delete_*` or `reverse_*` rights when granular permissions exist (extending `AppBaseController::authorizeModuleAction`).
5. **Domain Policy & Ledger Integrity Gate:** Even if a user holds `delete_*` or `reverse_*`, `DependencyInspectorService` and domain handlers block operations that would violate stock non-negativity, FIFO layer integrity, or dependent return/allocation invariants.

---

### 2. Maker-Checker Approval Workflow (`ApprovalWorkflowService`)

Configurable per Store (`store_settings` / `settings` JSON or dedicated keys):
- **Toggleable Rules (per store, off by default for zero friction on existing solo-owner stores; configurable for multi-staff retail/pharmacy/restaurant/wholesale):**
  - `require_approval_for_sale_void` (bool)
  - `require_approval_for_sale_reverse` (bool)
  - `require_approval_for_closed_register_reversal` (bool, recommended `true`)
  - `require_approval_for_purchase_reverse` (bool)
  - `require_approval_for_adjustment_above_value` (numeric threshold, e.g., `500.00`)
  - `require_approval_for_expense_reverse` (bool)
- **Owner / Bypass Rule:** Store Owner (`Role::ADMIN` without delegated restriction) or `SuperAdmin` can execute directly (still logged in `lifecycle_audit_logs` with `approval_mode = 'direct_owner'`), while staff triggers `lifecycle_approval_requests` (`status = 'pending'`).
- **Stale-State Protection:** Each approval request stores a `target_state_hash` (e.g., `updated_at` + key totals/quantities). On `approve()`, `ApprovalWorkflowService` re-validates eligibility and `target_state_hash` under `lockForUpdate()` before executing the reversal.

#### 2.1 `lifecycle_approval_requests` Schema
| Column | Type | Notes |
|---|---|---|
| `id` | `bigint unsigned PK` | |
| `tenant_id` | `string` (indexed) | Tenant scope |
| `store_id` | `bigint unsigned nullable` (indexed) | Store scope |
| `entity_type` | `string(64)` | Canonical entity key (`sale`, `purchase`, `adjustment`, etc.) |
| `entity_id` | `bigint unsigned` | Target primary key |
| `action` | `string(32)` | `void`, `reverse`, `archive`, `hard_delete`, `correct` |
| `payload_json` | `json nullable` | Non-sensitive parameters & reason |
| `reason` | `string(500)` | Mandatory business reason |
| `target_state_hash` | `string(64)` | Optimistic concurrency guard |
| `status` | `string(24)` | `pending \| approved \| rejected \| cancelled \| expired` |
| `requested_by` | `bigint unsigned` | Maker user ID |
| `requested_role` | `string(100) nullable` | Maker's resolved role name |
| `reviewed_by` | `bigint unsigned nullable` | Checker user ID (`!= requested_by`) |
| `reviewed_role` | `string(100) nullable` | Checker's resolved role name |
| `review_note` | `string(500) nullable` | Approver/rejecter note |
| `reviewed_at` | `timestamp nullable` | |
| `expires_at` | `timestamp nullable` | Auto-expire stale requests |
| `created_at` / `updated_at` | `timestamps` | |

---

### 3. Immutable Audit Trail Design (`lifecycle_audit_logs`)

Modeled after StockMate's existing immutable audit tables (`rbac_audit_logs`, `subscription_audit_logs`, `saas_entitlement_audit_logs`), `LifecycleAuditLog` strictly blocks `updating` and `deleting` events at the Eloquent layer and uses no `UPDATE`/`DELETE` endpoints.

#### 3.1 `lifecycle_audit_logs` Schema
| Column | Type | Description |
|---|---|---|
| `id` | `bigint unsigned PK` | Sequential audit ID |
| `tenant_id` | `string nullable` (indexed) | Tenant ID (`tenants.id`) |
| `store_id` | `bigint unsigned nullable` (indexed) | Store ID (`stores.id`) |
| `actor_user_id` | `bigint unsigned nullable` (indexed) | Authenticated actor (`users.id`, `nullOnDelete` so deleting an unreferenced user never breaks audit logs) |
| `actor_name` | `string(191) nullable` | Snapshot of actor full name at event time (survives future user changes) |
| `actor_role` | `string(100) nullable` | Resolved effective role (`admin`, `system_preset_manager`, etc.) |
| `entity_type` | `string(64)` (indexed) | Canonical entity (`product`, `main_product`, `sale`, `purchase`, `adjustment`, `transfer`, `customer`, `supplier`, `expense`, `user`, `store`, etc.) |
| `entity_id` | `string(64)` (indexed) | Record ID (string to support UUID/string tenant IDs too) |
| `entity_reference` | `string(191) nullable` | Human-readable snapshot (`reference_code`, `sku`, `email`, `name`) |
| `action` | `string(40)` (indexed) | `hard_delete`, `archive`, `restore`, `void`, `reverse`, `correct`, `approval_requested`, `approval_approved`, `approval_rejected` |
| `reason` | `string(500) nullable` | Mandatory for void/reverse/archive/delete; validated non-empty for sensitive actions |
| `before_values` | `json nullable` | Sanitized before-state snapshot |
| `after_values` | `json nullable` | Sanitized after-state snapshot |
| `related_transaction_ids` | `json nullable` | Array of linked IDs (`stock_movement_ids`, `reversal_payment_id`, `cost_layer_ids`, `return_ids`, `register_id`) |
| `approval_request_id` | `bigint unsigned nullable` | Linked `lifecycle_approval_requests.id` if maker-checker approved |
| `approved_by_user_id` | `bigint unsigned nullable` | Checker user ID (snapshot) |
| `approved_by_role` | `string(100) nullable` | Checker role snapshot |
| `ip_address` | `string(45) nullable` | Client IP |
| `user_agent` | `string(500) nullable` | Truncated user-agent |
| `created_at` | `timestamp` (indexed) | Immutable event timestamp (`UPDATED_AT = null`) |

#### 3.2 Sensitive Data Redaction & Security Rules
A centralized `AuditPayloadSanitizer` **MUST** filter `before_values` and `after_values` before persisting:
- **Never log:** `password`, `remember_token`, `api_key`, `secret`, `webhook_secret`, `stripe_*`, `paypal_*`, `razorpay_*`, `paystack_*`, card numbers, CVV, OTPs, authorization headers, session tokens, or raw `.env` values.
- **Mask PII when appropriate:** Only store operationally needed metadata (e.g., `name`, `code`, `grand_total`, `status`, `lifecycle_state`, `quantity`), never raw payment gateway credentials or tokens.
- **Immutability:**
  - `const UPDATED_AT = null;`
  - `static::updating(fn () => throw new LogicException('LifecycleAuditLog records are immutable.'));`
  - `static::deleting(fn () => throw new LogicException('LifecycleAuditLog records cannot be deleted.'));`
  - **No `ON DELETE CASCADE` from `tenants` or `users` on `lifecycle_audit_logs`!** Use nullable `tenant_id` / `actor_user_id` without cascade so audit logs survive even if an empty sandbox store or test user is deleted.
