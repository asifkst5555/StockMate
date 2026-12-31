# STOCKMATE AI — RBAC & USER-WISE ACCESS CONTROL IMPLEMENTATION REPORT

**Repository:** `/Users/macminim4/Projects/StockMate` (`feature/stockmate-ai-copilot`)  
**Date:** 2026-12-31  
**Local QA Environment Verified:** `http://127.0.0.1:8095`  
**Production Impact:** **NONE**

---

## 1. Executive Summary

Implemented end-to-end, multi-layered Role-Based and User-Wise Access Control for StockMate AI strictly built on the existing StockMate RBAC infrastructure ([RoleResolutionService.php](file:///Users/macminim4/Projects/StockMate/app/Services/Rbac/RoleResolutionService.php), [RoleTemplateRegistry.php](file:///Users/macminim4/Projects/StockMate/app/Services/Rbac/RoleTemplateRegistry.php), Spatie `permissions`/`roles`/`role_has_permissions`, [UserAuthorizationService.php](file:///Users/macminim4/Projects/StockMate/app/Services/UserAuthorizationService.php), [PlanFeatureService.php](file:///Users/macminim4/Projects/StockMate/app/Services/PlanFeatureService.php), and [RbacAuditService.php](file:///Users/macminim4/Projects/StockMate/app/Services/Rbac/RbacAuditService.php)).

No competing permission system or artificial role-name shortcuts were introduced, and all enforcement occurs server-side at routes, middleware, budgets/voice guards, runtime AI tool execution, business calculation scoping, and draft confirmation — never merely by hiding frontend buttons.

---

## 2. Backend Authorization Architecture

### 2.1 Centralized Permission & Risk Matrix ([AiPermissionRegistry.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Security/AiPermissionRegistry.php))
- Maps Sections `3A–3H` onto 13 capability groups, 14 AI tools, canonical StockMate permissions, action risk levels (`READ_ONLY`, `DRAFT`, `CONFIRMATION_REQUIRED`, `HIGH_RISK`), report scopes (`sales`, `profit_loss`, `expenses`, `inventory`, `customers_suppliers`, `shifts`), and SaaS entitlement keys (`ai_copilot`, `ai_actions`, `ai_voice`, `ai_custom_instructions`).
- Provides human-readable descriptions for canonical StockMate permissions via `describePermission()` / `describeAllAiRelevantPermissions()`.
- `resolveSecurityContext(User $user)` combines `User::resolveEffectiveRoleCached()` with `PlanFeatureService::getRestrictedPermissions($user)`, guaranteeing that disabling a paid module (e.g., `reports`, `inventory_management`, `roles_permission`) automatically revokes those permissions inside AI execution too.

### 2.2 User-Wise AI Access Control Service ([AiUserAccessService.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Security/AiUserAccessService.php))
- Persists per-user AI access policies tenant-safely in existing `settings` rows (`tenant_id`, key `ai_user_policy:{user_id}`), avoiding invasive schema changes across environments while remaining natively tenant-isolated.
- Supports per-user configuration of:
  - `copilot_enabled` (boolean or inherit)
  - `voice_enabled` (boolean or inherit)
  - `custom_instructions_enabled` (boolean or inherit)
  - `allowed_capabilities` (array or inherit)
  - `allowed_tools` (array or inherit)
  - `report_access` (array or inherit)
- Enforces **strict narrowing only**: enabling `voice_enabled` or `custom_instructions_enabled` fails with HTTP `422` if the user's active subscription plan excludes that feature; store admins cannot touch Super Admin accounts or other tenants (`403`); all updates log to `rbac_audit_logs` (`ai_user_access_updated`).

### 2.3 Multi-Layer Route, Middleware, Budget, Voice & Runtime Enforcement
- **Middleware (`ai_access` — [EnforceAiAccess.php](file:///Users/macminim4/Projects/StockMate/app/Http/Middleware/EnforceAiAccess.php) registered in [Kernel.php](file:///Users/macminim4/Projects/StockMate/app/Http/Kernel.php) and applied in [api.php](file:///Users/macminim4/Projects/StockMate/routes/api.php)):**
  - Enforces user-wise `copilot_enabled` across `/api/ai/*` routes (`403 AI_USER_ACCESS_DISABLED`) and user-wise `voice_enabled` across `/api/ai/voice/*` (`403 AI_VOICE_USER_DISABLED`), stacked cleanly alongside `active_role` and `plan_feature:*`.
- **Budget & Voice Guard ([AIBudgetGuard.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Usage/AIBudgetGuard.php)):** Re-checks user-wise Copilot and Voice flags inside `assertAllowed()` for defense in depth even outside HTTP controllers.
- **Tool Execution Runtime ([ToolRegistry.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Tools/ToolRegistry.php)):** `userCanExecute()` enforces (1) active role, (2) user-wise AI policy (`copilot_enabled`, `allowed_tools`, `allowed_capabilities`, `report_access`), (3) `ai_actions` plan feature for mutating tools, and (4) canonical RBAC permissions minus subscription-restricted permissions — zero role-name assumptions for staff/manager/cashier/accountant roles. Logs unauthorized attempts and sensitive tool runs.
- **Live Voice Tool Calls ([LiveVoiceSessionService.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Voice/LiveVoiceSessionService.php)):** Converts permission/policy/entitlement rejections on `executeToolCall()` into explicit HTTP `403` `AIProviderException` responses.
- **Store AI Preferences & Team Access Controllers ([CopilotConversationController.php](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/AI/CopilotConversationController.php), [AiUserAccessController.php](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/AI/AiUserAccessController.php)):**
  - `GET/PUT /api/ai/store-settings` strictly authorizes `can_edit_store_settings` via `AiUserAccessService::resolveEffectiveAccess()` (`SuperAdmin`, verified `Role::ADMIN`, or `manage_setting`/`edit_setting` permission — HTTP `403` for Cashier/Manager without setting permission) and gates `voice_auto_play` and `custom_instructions` by both plan features and user policy.
  - `GET/PUT /api/ai/user-access*` guarded by route middleware `role_or_permission:superadmin|admin|manage_users|edit_users|manage_roles|edit_roles|manage_setting` and tenant isolation (`UserAuthorizationService::authorizedTenantIds()`).
- **Frontend Auth Config Payload ([UserAPIController.php](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/UserAPIController.php)):** Merges user-wise AI toggles into `entitlements` and exposes `ai_access` metadata on `GET /api/config`.
- **Super Admin Permission & RBAC API ([AiPermissionController.php](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/Sadmin/AI/AiPermissionController.php), [sadmin.php](file:///Users/macminim4/Projects/StockMate/routes/sadmin.php)):** Adds `GET /api/sadmin/ai/permissions`, `PUT /api/sadmin/ai/permissions/roles/{role}` (reusing `UserAuthorizationService` + `RoleRepository` + `revokeUsersHoldingRole`), and `PUT /api/sadmin/ai/permissions/users/{user}`. Protected behind `role:superadmin`.

---

## 3. Targeted Security Hardening Implemented (Prompt Section 8)

All five audit findings listed in Section 8 were re-inspected; targeted security fixes were applied strictly where needed to prevent unauthorized AI data exposure, quota bypasses, or unhandled runtime exceptions while preserving existing behavior:

1. **`ConfirmationManager` Security, Quota & Ownership Hardening ([ConfirmationManager.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Agents/ConfirmationManager.php), [ProposeProductDraftTool.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Tools/ProposeProductDraftTool.php)):**
   - Confirmation re-verifies active role, `AiUserAccessService::isToolAllowedByPolicy()`, `PlanFeatureService` restricted permissions, and canonical permissions (`manage_products|create_products`, `manage_purchase|create_purchase`) so revoking permissions after draft creation blocks confirmation (`403`).
   - Enforces `SubscriptionQuotaService::assertCanCreate($actor, SubscriptionQuotaService::RESOURCE_PRODUCTS)` inside `confirm()` before `create_product_draft`.
   - Re-validates `supplier_id`, `warehouse_id` (plus store ownership), and line item `product_id` ownership against `$context->tenantId` inside `executePurchaseDraft()`, and `warehouse_id` ownership inside `executeProductDraft()`; `ProposeProductDraftTool` also validates optional `unit_id` ownership (`tenant_id` or global `null`).
2. **Tool Permission & Branch Isolation Hardening ([ExpenseSummaryTool.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Tools/ExpenseSummaryTool.php), [BusinessOverviewTool.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Tools/BusinessOverviewTool.php), [CustomerInsightsTool.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Tools/CustomerInsightsTool.php), [ProductSearchAndMarginTool.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Tools/ProductSearchAndMarginTool.php), [InventoryHealthTool.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Tools/InventoryHealthTool.php)):**
   - Removed `view_operational_reports` from `ExpenseSummaryTool::requiredPermissions()` so Inventory Staff cannot inspect store expenses without expense/P&L/full-report permissions.
   - `BusinessOverviewTool` now independently checks `ToolRegistry::userCanExecute()` for `salesTool`, `inventoryTool`, `expenseTool`, and `ProfitLossTool`, redacting disallowed subsections (`*_redacted_by_rbac = true`).
   - `CustomerInsightsTool` now enforces `ToolArgumentValidator::resolveWarehouseScope()` on `sales.warehouse_id`, preventing branch-restricted staff from seeing other branches' customer spend.
   - Cost/margin visibility checks honor plan-restricted permissions in addition to `Product::canViewProductCost()`.
3. **Supplier Ledger Consistency ([PurchaseAndSupplierTool.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Tools/PurchaseAndSupplierTool.php)):**
   - Applies warehouse/branch scope consistently inside the `$topSuppliers` left-join on `purchases`, excludes `supplier_ledger_exclusions` records when present, and credits approved `purchases_return` balances when schema columns exist.
4. **Outbound PII Redaction ([RedactionService.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Security/RedactionService.php), [AICopilotOrchestrator.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Orchestration/AICopilotOrchestrator.php)):**
   - Added `RedactionService::redactOutboundPii()` masking email addresses (`[REDACTED_EMAIL]`), phone numbers (`[REDACTED_PHONE]`), and credentials before appending tool payloads to outbound LLM conversation history when `ai_security_redaction_enabled` is enabled.
5. **Voice Provider Network Exception Fix ([OpenAIVoiceProvider.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Voice/OpenAIVoiceProvider.php), [GroqWhisperVoiceProvider.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Voice/GroqWhisperVoiceProvider.php)):**
   - Fixed the 5th-argument `ConnectionException` `TypeError` (passing `false, $e` into `AIProviderException::__construct` instead of passing `\Throwable` into `bool $toolUnsupported`).

---

## 4. Frontend Super Admin & Tenant UI Extensions

1. **Super Admin AI Control Center — Permissions & Access Tab ([AiControlCenter.jsx](file:///Users/macminim4/Projects/StockMate/resources/pos/src/components/admin/ai/AiControlCenter.jsx), [AiPermissionsTab.jsx](file:///Users/macminim4/Projects/StockMate/resources/pos/src/components/admin/ai/tabs/AiPermissionsTab.jsx), [aiAdminApi.js](file:///Users/macminim4/Projects/StockMate/resources/pos/src/components/admin/ai/aiAdminApi.js)):**
   - Integrated directly as a new `Permissions & Access` tab inside the existing Control Center (`/admin/ai/permissions`, zero duplicate dashboards).
   - Includes Role-Wise AI Permission Overview matrix, Capability & Action Risk Reference table, Searchable & Capability-Filtered Canonical Permissions Directory with descriptions, Inline Custom Role Permission Editor Modal (`Edit Permissions` protected on system/preset templates), User-Wise AI Access Controls editor, and `rbac_audit_logs` Permission & AI Access Audit History table.
2. **Store Copilot UI — Authorized Visibility & Team Access ([CopilotWidget.jsx](file:///Users/macminim4/Projects/StockMate/resources/pos/src/components/AI/CopilotWidget.jsx), [CopilotDrawer.jsx](file:///Users/macminim4/Projects/StockMate/resources/pos/src/components/AI/CopilotDrawer.jsx)):**
   - Enforces `allConfigData.ai_access` toggles (`copilot_enabled`, `voice_enabled`, `custom_instructions_enabled`, `can_edit_store_settings`, `can_manage_user_access`).
   - Filters contextual quick-suggestion chips by permitted capabilities (`allowedCapabilities`).
   - Surfaces **Team User AI Access** inside the existing Store AI Preferences pane only when `can_manage_user_access` is true (`/api/ai/user-access`), keeping Cashiers excluded and exposing zero global provider credentials or billing data.

---

## 5. Files Modified / Added

### Backend Added
- [AiPermissionRegistry.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Security/AiPermissionRegistry.php)
- [AiUserAccessService.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Security/AiUserAccessService.php)
- [EnforceAiAccess.php](file:///Users/macminim4/Projects/StockMate/app/Http/Middleware/EnforceAiAccess.php)
- [AiUserAccessController.php](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/AI/AiUserAccessController.php)
- [AiPermissionController.php](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/Sadmin/AI/AiPermissionController.php)

### Backend Modified
- [Kernel.php](file:///Users/macminim4/Projects/StockMate/app/Http/Kernel.php)
- [api.php](file:///Users/macminim4/Projects/StockMate/routes/api.php)
- [sadmin.php](file:///Users/macminim4/Projects/StockMate/routes/sadmin.php)
- [UserAPIController.php](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/API/UserAPIController.php)
- [CopilotConversationController.php](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/AI/CopilotConversationController.php)
- [AiPromptAgentController.php](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/Sadmin/AI/AiPromptAgentController.php)
- [ToolRegistry.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Tools/ToolRegistry.php)
- [ConfirmationManager.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Agents/ConfirmationManager.php)
- [AIBudgetGuard.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Usage/AIBudgetGuard.php)
- [AICopilotOrchestrator.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Orchestration/AICopilotOrchestrator.php)
- [LiveVoiceSessionService.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Voice/LiveVoiceSessionService.php)
- [OpenAIVoiceProvider.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Voice/OpenAIVoiceProvider.php)
- [GroqWhisperVoiceProvider.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Voice/GroqWhisperVoiceProvider.php)
- [RedactionService.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Security/RedactionService.php)
- [ExpenseSummaryTool.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Tools/ExpenseSummaryTool.php)
- [BusinessOverviewTool.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Tools/BusinessOverviewTool.php)
- [CustomerInsightsTool.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Tools/CustomerInsightsTool.php)
- [PurchaseAndSupplierTool.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Tools/PurchaseAndSupplierTool.php)
- [ProposeProductDraftTool.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Tools/ProposeProductDraftTool.php)
- [ProductSearchAndMarginTool.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Tools/ProductSearchAndMarginTool.php)
- [InventoryHealthTool.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Tools/InventoryHealthTool.php)

### Frontend Added / Modified + Built Chunks
- [AiPermissionsTab.jsx](file:///Users/macminim4/Projects/StockMate/resources/pos/src/components/admin/ai/tabs/AiPermissionsTab.jsx) *(new)*
- [AiControlCenter.jsx](file:///Users/macminim4/Projects/StockMate/resources/pos/src/components/admin/ai/AiControlCenter.jsx)
- [aiAdminApi.js](file:///Users/macminim4/Projects/StockMate/resources/pos/src/components/admin/ai/aiAdminApi.js)
- [CopilotWidget.jsx](file:///Users/macminim4/Projects/StockMate/resources/pos/src/components/AI/CopilotWidget.jsx)
- [CopilotDrawer.jsx](file:///Users/macminim4/Projects/StockMate/resources/pos/src/components/AI/CopilotDrawer.jsx)
- [mix-manifest.json](file:///Users/macminim4/Projects/StockMate/public/mix-manifest.json) (`superadmin-ai.530a259d.js`, `ai-copilot-widget.3624f501.js`)

### Tests Added / Updated
- [Phase16UserWiseRbacAndSecurityTest.php](file:///Users/macminim4/Projects/StockMate/tests/Feature/AI/Phase16UserWiseRbacAndSecurityTest.php) *(new)*
- [aiControlCenter.test.js](file:///Users/macminim4/Projects/StockMate/resources/pos/src/__tests__/aiControlCenter.test.js)
- [aiCopilotWidget.test.js](file:///Users/macminim4/Projects/StockMate/resources/pos/src/__tests__/aiCopilotWidget.test.js)

---

## 6. Remaining Security Gaps & Notes

1. **`ConfirmationManager` Direct SQL vs Full Lifecycle Repositories:**
   `ConfirmationManager::executeProductDraft()` and `executePurchaseDraft()` still use schema-guarded SQL inserts rather than invoking `MainProductRepository`/`ProductRepository`/`PurchaseRepository` directly so minimal test schemas without media/barcode sub-tables remain compatible; full repository delegation (barcode generation, initial stock records, strict lifecycle service hooks) should be completed when AI draft proposals evolve to full transaction workflows in Roadmap Phase 4.
2. **Legacy Duplicate `app/Services/Ai/` Directory:**
   Left untouched; clean up duplicate lowercase directory if present on case-insensitive macOS vs case-sensitive Linux containers before production deployment.
3. **Provider-Reported Prompt/User Input PII & Audit Persistence:**
   `RedactionService::redactOutboundPii()` masks emails, phones, and credentials on outbound tool results before external LLM calls. Note that user-typed free text in `messages` (`rawMessage`) is sanitized via `PromptSanitizer` rather than scrubbed for phone numbers (in case a user legitimately searches by customer phone).
4. **Demo Role Seed Permissions (`FreshMartDemoSeeder`):**
   QA database custom role `freshmart_inventory_officer` holds `manage_reports` and `freshmart_cashier` holds `manage_products` as originally seeded by `FreshMartDemoSeeder`. Because enforcement follows assigned database permissions rather than role-name stereotypes, owners/superadmins can narrow those custom roles or assign per-user AI policies anytime via the new UI.

---

## 7. Backend Enforcement Confirmation

**Confirmed:** Every authorization rule (role validity, active store membership, subscription plan features, plan-restricted permission stripping, per-user AI Copilot/Voice/tool/report policies, branch/warehouse isolation, tenant boundaries, and draft confirmation checks) is enforced **server-side** in Laravel middleware, controllers, `AIBudgetGuard`, `ToolRegistry`, `ConfirmationManager`, and tool queries — frontend visibility only mirrors server capabilities and cannot bypass backend `403` guards.

**Safety:** Production untouched; Git branch `feature/stockmate-ai-copilot` intact with zero commits, pushes, merges, resets, checkouts, or stashes; API keys, provider billing, subscription prices, and credit balances untouched.
