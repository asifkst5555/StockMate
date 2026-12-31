# STOCKMATE AI — USER-WISE PERMISSION & ACCESS CONTROL MATRIX

**Repository:** `/Users/macminim4/Projects/StockMate` (`feature/stockmate-ai-copilot`)  
**Prepared:** 2026-12-31  
**Authoritative Registry:** [AiPermissionRegistry.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Security/AiPermissionRegistry.php) & [RoleTemplateRegistry.php](file:///Users/macminim4/Projects/StockMate/app/Services/Rbac/RoleTemplateRegistry.php)

---

## 1. Access Control Evaluation Order (No Role-Name Shortcuts)

StockMate AI NEVER grants privileges based solely on staff role names (`Manager`, `Sales Manager`, `Salesperson`, `Cashier`, `Inventory Manager`, `Purchase Manager`, `Accountant`, etc.). Every request and tool call evaluates all 6 security layers in order:

1. **Authentication & User Status:** Valid Sanctum session + active verified user (`EnsureUserIsActive`, `EnsureEmailIsVerified`).
2. **Active Compatible Role Resolution:** Single-role precedence in [RoleResolutionService.php](file:///Users/macminim4/Projects/StockMate/app/Services/Rbac/RoleResolutionService.php) (`EnsureActiveRole`) — rejects inactive/archived/unassigned roles or store mismatches (`403`). Zero multi-role unioning and zero `model_has_permissions` staff bypasses.
3. **Subscription Entitlements (`PlanFeatureService` + `EntitlementResolverService`):** Enforces `ai_copilot`, `ai_actions`, `ai_voice`, `ai_custom_instructions`, and strips plan-disabled module permissions (`reports`, `inventory_management`, `adjustments`, `roles_permission`, `pos_management`) via `PlanFeatureService::getRestrictedPermissions($user)`.
4. **User-Wise AI Access Policy (`AiUserAccessService`):** Strict narrowing intersection (`settings` key `ai_user_policy:{user_id}`) controlling per-user Copilot toggle, Voice toggle, Custom Instructions toggle, allowed capabilities, allowed tools, and report scopes. Never escalates beyond role permissions or plan entitlements.
5. **Canonical Spatie Permission Match (`role_has_permissions` minus plan-restricted permissions):** Root Account Owner (`Role::ADMIN`, verified `userBelongsToStore`) and `Role::SUPER_ADMIN` follow existing StockMate ownership semantics within subscription bounds; **all** predefined templates (`system_preset_*`) and custom roles depend strictly on assigned Spatie permissions.
6. **Tenant, Store/Warehouse Scope & Action Confirmation (`AICopilotContext`, `ToolArgumentValidator`, `ConfirmationManager`):** Isolates `tenant_id`, restricts `warehouse_id` to authorized `store_id`s, enforces `SubscriptionQuotaService` on confirmation, and requires explicit user confirmation for all mutations.

---

## 2. Action Risk Classification (`ToolRiskLevel`)

| Risk Level | Definition | Runtime Controls | Current Tools / Capabilities |
|---|---|---|---|
| `READ_ONLY` | Deterministic lookup or KPI calculation; zero database mutation | Auth + Active Role + Tenant/Warehouse Scope + Plan + User Policy + Any-Of Permission | `get_sales_summary`, `get_top_selling_products`, `get_profit_and_loss`, `get_expense_summary`, `get_inventory_alerts`, `get_stock_movements`, `get_warehouse_valuation`, `search_products_info`, `get_customer_insights`, `get_purchase_and_supplier_summary`, `get_cash_drawer_shifts`, `get_business_overview`, `ai_chat`, `ai_voice` |
| `DRAFT` | Creates an inert `AiActionProposal` without altering live catalog, stock, or ledgers | All `READ_ONLY` checks + `ai_actions` subscription feature + Tenant FK ownership validation + Sensitive tool audit log | `propose_product_draft`, `propose_purchase_draft` |
| `CONFIRMATION_REQUIRED` | Persists draft entity or store preference after explicit user trigger | Re-validates proposal ownership, expiry, `ai_actions` plan feature, `AiUserAccessService`, current RBAC permission (fails `403` if revoked after draft), `SubscriptionQuotaService::RESOURCE_PRODUCTS`, and foreign key ownership | `ConfirmationManager::confirm()` (`create_product_draft`, `create_purchase_draft`), `PUT /api/ai/store-settings` (`store_ai_settings`) |
| `HIGH_RISK` | Cross-user/role governance or platform-wide AI control | Stricter RBAC (`manage_users`/`manage_roles`/`manage_setting` or `superadmin`), cross-tenant block, `rbac_audit_logs` entry, session token revocation on role edits | `PUT /api/ai/user-access/{user}`, `PUT /api/sadmin/ai/permissions/roles/{role}`, `PUT /api/sadmin/ai/permissions/users/{user}`, Super Admin `/api/sadmin/ai/*` |

*(Direct unconfirmed sales/refund/expense/adjustment/stock-transfer execution tools are intentionally NOT exposed in the AI tool registry.)*

---

## 3. Centralized Capability & Tool Matrix (Sections 3A–3H)

| Capability Key | Section | Description | Risk | Plan Feature | Required Canonical Permissions (Any-Of) | Linked Tools |
|---|---|---|---|---|---|---|
| `ai_chat` | A. AI Chat | Copilot drawer, workflow help, store chat | `READ_ONLY` | `ai_copilot` | *(Any active store role with `ai_copilot`)* | — |
| `ai_voice` | A. AI Chat | Bangla/English STT, TTS, Live Voice | `READ_ONLY` | `ai_voice` | *(Any active store role with `ai_voice` + user voice toggle)* | — |
| `reports_sales` | B. Reports | Sales totals, comparisons, top items | `READ_ONLY` | `ai_copilot` | `manage_reports`, `view_sales_reports`, `view_sale`, `manage_sale` | `get_sales_summary`, `get_top_selling_products` |
| `reports_profit` | B. Reports | Profit & Loss (P&L), COGS, gross/net profit | `READ_ONLY` | `ai_copilot` | `manage_reports`, `view_profit_loss_reports`, `view_cost_margin_reports` | `get_profit_and_loss` |
| `reports_expenses` | E. Accounting | Expenses by category & recurring schedules | `READ_ONLY` | `ai_copilot` | `manage_expenses`, `view_expenses`, `view_profit_loss_reports`, `manage_reports` | `get_expense_summary` |
| `reports_inventory` | C. Inventory | Stock search, alerts, movements, valuation | `READ_ONLY` | `ai_copilot` | `manage_products`, `view_products`, `view_pos_screen`, `manage_pos_screen`, `view_adjustments`, `manage_adjustments`, `view_transfers`, `manage_transfers`, `view_operational_reports`, `view_stock_valuation_reports`, `view_warehouse_valuation_reports`, `view_cost_margin_reports`, `manage_reports` | `search_products_info`, `get_inventory_alerts`, `get_stock_movements`, `get_warehouse_valuation` *(val also checks cost/valuation perms)* |
| `reports_customers_suppliers` | D. Sales/Purchase | Customer insights, POs & supplier dues | `READ_ONLY` | `ai_copilot` | `manage_customers`, `view_customers`, `view_customer_supplier_reports`, `manage_suppliers`, `view_suppliers`, `manage_purchase`, `view_purchase`, `view_cost_margin_reports`, `manage_reports` | `get_customer_insights`, `get_purchase_and_supplier_summary` |
| `staff_operations` | F. Operations | POS register shifts & executive overview *(sub-sections redacted per-tool RBAC)* | `READ_ONLY` | `ai_copilot` | `view_all_pos_shifts`, `view_pos_screen`, `manage_pos_screen`, `view_sales_reports`, `manage_dashboard`, `view_operational_reports`, `manage_reports` | `get_cash_drawer_shifts`, `get_business_overview` |
| `product_drafts` | C. Inventory | Propose & confirm new draft product | `CONFIRMATION_REQUIRED` | `ai_actions` | `manage_products`, `create_products` | `propose_product_draft` |
| `purchase_drafts` | D. Purchase | Propose & confirm draft purchase order | `CONFIRMATION_REQUIRED` | `ai_actions` | `manage_purchase`, `create_purchase` | `propose_purchase_draft` |
| `store_ai_settings` | G. Settings | View/update store AI language, tone, custom instructions (`ai_custom_instructions`) | `CONFIRMATION_REQUIRED` | `ai_copilot` | `manage_setting`, `edit_setting` *(or verified Root `Role::ADMIN`)* | `GET/PUT /api/ai/store-settings` |
| `user_ai_access` | G. Settings | View/configure team user AI policies | `HIGH_RISK` | `ai_copilot` | `manage_users`, `edit_users`, `manage_roles`, `edit_roles`, `manage_setting` | `GET/PUT /api/ai/user-access*` |
| `sadmin_ai_management` | H. Super Admin | Providers, models, routing, prompts, budgets, logs, platform RBAC | `HIGH_RISK` | *(Platform)* | `superadmin` role (`routes/sadmin.php`) | `/api/sadmin/ai/*` |

---

## 4. Role-Wise AI Access Across All Database & Codebase Roles

Verified against [RoleTemplateRegistry.php](file:///Users/macminim4/Projects/StockMate/app/Services/Rbac/RoleTemplateRegistry.php), live `stockmate_qa_unified` database roles (`/api/sadmin/ai/permissions`), and PHPUnit `Phase16UserWiseRbacAndSecurityTest`:

| Role Name | Source / Scope | Assigned Perms (QA DB) | AI Chat / Voice | Sales Report Tools | P&L (`get_profit_and_loss`) | Expenses (`get_expense_summary`) | Product / Warehouse Cost | Product Draft (`propose_product_draft`) | Purchase Draft (`propose_purchase_draft`) | Store AI Settings | Team / Sadmin RBAC |
|---|---|---|---|---|---|---|---|---|---|---|---|
| `superadmin` (`Role::SUPER_ADMIN`) | Platform Root | All (`superadmin`) | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Yes | Full Platform Control (`/api/sadmin/ai/*`) |
| `admin` (`Role::ADMIN`) | Root Account / Store Owner | `138` (`role_has_permissions`) + owner scope | Plan-gated | Plan-gated | Plan-gated | Plan-gated | Yes | Plan (`ai_actions`) | Plan (`ai_actions`) | Yes | Own-Tenant Team AI Access (`/api/ai/user-access`) |
| `system_preset_admin` | Predefined Template (`admin`) | `138` | Plan-gated | Yes | Yes | Yes | Yes | Plan (`ai_actions`) | Plan (`ai_actions`) | Yes | Own-Store Team AI Access (`manage_users`/`manage_roles`/`manage_setting`) |
| `system_preset_manager` | Predefined Template (`manager`) | `70` | Plan-gated | Yes | **No** (P&L redacted in overview; tool denied) | Yes (`view_expenses`) | **No** (`cost_included=false`) | Plan (`create_products`) | Plan (`create_purchase`) | **No** | **No** |
| `system_preset_pos_operator` | Predefined Template (`pos_operator` / Cashier) | `16` | Plan-gated | Yes (`view_sale`) | **No** | **No** | **No** | **No** | **No** | **No** (`403`) | **No** (`403`) |
| `system_preset_inventory_staff` | Predefined Template (`inventory_staff`) | `31` | Plan-gated | **No** | **No** | **No** (tightened) | **No** | Plan (`create_products`) | Plan (`create_purchase`) | **No** | **No** |
| `system_preset_accountant` | Predefined Template (`accountant`) | `28` | Plan-gated | Yes (`view_sale`, `view_sales_reports`) | Yes (`view_profit_loss_reports`) | Yes (`view_expenses`) | Yes (`view_cost_margin_reports`, `view_warehouse_valuation_reports`) | **No** | **No** | **No** | **No** |
| `freshmart_branch_manager` | QA Custom Tenant Role (`FreshMartDemoSeeder`) | `48` *(has `manage_reports`, `manage_products`, `manage_expenses`)* | Plan-gated | Yes | Yes *(assigned `manage_reports`)* | Yes *(assigned `manage_expenses`)* | Yes | Yes | Yes | **No** (`403`) | **No** (`403`) |
| `freshmart_inventory_officer` | QA Custom Tenant Role (`FreshMartDemoSeeder`) | `26` *(assigned `manage_reports`, `manage_products`, `manage_purchase`)* | Plan-gated | Yes *(via `manage_reports`)* | Yes *(via `manage_reports`)* | Yes *(via `manage_reports`)* | Yes | Yes | Yes | **No** (`403`) | **No** (`403`) |
| `freshmart_cashier` | QA Custom Tenant Role (`FreshMartDemoSeeder`) | `10` *(assigned `manage_sale`, `manage_pos_screen`, `manage_products`, `manage_customers`)* | Plan-gated | Yes (`manage_sale`) | **No** | **No** | Yes *(note: seeder assigned `manage_products` to `freshmart_cashier`)* | Yes *(via assigned `manage_products`; controllable via User-Wise AI Policy or Role Editor)* | **No** | **No** (`403`) | **No** (`403`) |
| Custom Restricted Roles (e.g., `Manager`, `Salesperson`, `Purchase Manager`, `RoleViewPurchase_*`, `RoleCreatePurchase_*`) | Tenant Custom Roles (`Phase16` & QA DB) | Explicit assigned subset | Plan-gated | Strict per assigned perm | **Only if** `view_profit_loss_reports` / `view_cost_margin_reports` / `manage_reports` assigned | **Only if** `view_expenses` / `manage_expenses` / `view_profit_loss_reports` / `manage_reports` assigned | Strict `canViewProductCost()` | **Only if** `create_products` / `manage_products` | **Only if** `create_purchase` / `manage_purchase` | **Only if** `manage_setting` / `edit_setting` | **Only if** `manage_users` / `edit_users` / `manage_roles` / `edit_roles` / `manage_setting` |

> [!NOTE]
> Look at `freshmart_cashier` and `freshmart_inventory_officer` in QA DB: they demonstrate that access follows **actual database permissions** rather than role names (`FreshMartDemoSeeder` seeded `freshmart_cashier` with `manage_products` and `freshmart_inventory_officer` with `manage_reports`). Administrators can tighten either the custom role permissions in the Role Editor or per-user AI tool policies in User-Wise AI Access Controls without affecting other stores.
