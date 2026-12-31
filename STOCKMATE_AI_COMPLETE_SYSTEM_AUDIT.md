# STOCKMATE AI — COMPLETE SYSTEM AUDIT

**Project:** StockMate Multi-Tenant POS, Inventory, Accounting & Business Management SaaS  
**Repository:** `/Users/macminim4/Projects/StockMate`  
**Branch:** `feature/stockmate-ai-copilot` (HEAD `f237d9b`, uncommitted working tree preserved)  
**Audit Mode:** Read-Only Architectural, Security, Billing, Capability & QA Audit (No Code/DB/Production Changes)  
**Audit Date:** 2026-12-31  

---

## 1. Executive Summary

StockMate is a mature **Laravel 10 + React 17** multi-tenant SaaS platform using **shared-database `tenant_id` isolation** (`Stancl\Tenancy` + `App\Traits\Multitenantable`), **store-scoped deterministic single-role RBAC** (`App\Services\Rbac\RoleResolutionService`), a **dynamic SaaS module/entitlement engine** (`App\Services\Saas\EntitlementResolverService`, `App\Services\PlanFeatureService`), **FIFO inventory costing** (`InventoryCostingService`), an **Option B+ Supplier Ledger** (`SupplierLedgerService`, `PurchasePaymentService`), a **Cash Drawer & POS Register Shift engine** (`CashDrawerShiftService`), **Recurring Expenses**, a **Global Data Lifecycle Engine** (`LifecycleOrchestratorService`), and a **Universal Report & Import Wizard** framework.

On top of this baseline, `feature/stockmate-ai-copilot` already implements a **substantial v1 StockMate AI Copilot foundation** (Phases 5–14 in `docs/ai-copilot/IMPLEMENTATION_PROGRESS.md`):
- **12 AI tables** (`2026_12_30_100001`–`100012`), **11 AI models** (`app/Models/AI/*`), **5 text provider adapters** (`OpenAIProvider`, `GeminiProvider`, `AnthropicProvider`, `OpenAICompatibleProvider`, `StubAIProvider`), **4 voice provider adapters** (`GeminiVoiceProvider`, `OpenAIVoiceProvider`, `GroqWhisperVoiceProvider`, `GoogleCloudVoiceProvider`, plus `StubVoiceProvider`), and **Gemini Live WebSocket** ephemeral-token orchestration (`LiveVoiceSessionService`, `LiveVoiceClient.js`).
- **8 domain agents** (`AgentRegistry`), **14 registered tools** (`ToolRegistry`: 12 read-only business intelligence tools + 2 confirmation-gated draft tools), **SSE streaming** (`CopilotConversationController::streamMessage`), **rolling summarization memory** (`ConversationMemoryService`, `SummarizeAIConversationJob`), **Super Admin AI Control Center** (`AiControlCenter.jsx` + 6 `Sadmin\AI` controllers), and **animated orange/navy Copilot UI** (`CopilotWidget.jsx`, `CopilotLauncher.jsx`, `CopilotDrawer.jsx`).

### Core Audit Verdict
StockMate AI has strong security and multi-tenant primitives for **12 analytics queries and 2 draft proposals**, **but it is not yet an "All-in-One Business Copilot."** Evolution to an all-in-one assistant faces **six structural gaps**:

1. **Zero Software Guide / System Knowledge Layer:** The Copilot receives only `Current Page: <path>` in `AICopilotOrchestrator::buildSystemPrompt()`. There is no module/screen registry, workflow guide, settings explainer, role/permission explainer, or troubleshooting knowledge base.
2. **Narrow Tool Coverage (14 tools vs. 30+ StockMate modules):** No tools exist for invoice/sale detail lookup, due collection, sale/purchase returns, quotations, holds, stock transfers, stock adjustments, recurring expense management, customer/supplier CRUD drafts, employee/role/shift inspection, subscription/quota guidance, store/POS settings guidance, or in-app navigation.
3. **Draft Execution Bypasses Core Business Services & Quotas:** `ConfirmationManager::executeProductDraft()` and `executePurchaseDraft()` insert directly via `DB::table('products')` / `DB::table('purchases')`, bypassing `ProductRepository`, `PurchaseRepository`, `BarcodeService`, and **`SubscriptionQuotaService::RESOURCE_PRODUCTS`** plan product limits.
4. **No Customer AI Credit Ledger & Incomplete Provider Costing:** `AiUsageLog` + `AiBudgetRule` track estimated USD and raw `tokens_in`/`tokens_out` only—there is no immutable credit wallet/ledger, no credit reservation/settlement/refund lifecycle, no customer credit packages or gross margin analytics, no cached/reasoning/image token columns, and no currency/FX or idempotent `request_id`.
5. **Voice Adapter Runtime Bugs & Missing Channels:** `OpenAIVoiceProvider`, `GroqWhisperVoiceProvider`, and `GoogleCloudVoiceProvider` pass `$e` (`ConnectionException`) as the 5th positional argument (`bool $toolUnsupported`) to `AIProviderException::__construct()`, which triggers a PHP `TypeError` on network failures; Live Voice only supports Gemini (`general_assistant`'s 10 tools, excluding `get_profit_and_loss`, `get_warehouse_valuation`, `get_stock_movements`, and `get_cash_drawer_shifts`); and `GoogleCloudVoiceProvider` fails with Google AI Studio API keys (requires GCP OAuth2).
6. **UI/Backend Disconnects & Pseudo-Streaming:** `CopilotConversationController` exposes `getStoreSettings`/`updateStoreSettings` (`ai_custom_instructions`), but no React UI calls them; `AICopilotOrchestrator` runs non-streaming `dispatchChat()` on hop 0 whenever tools are enabled and replays whitespace chunks; and `AiModelModal` / `AiAgentModal` omit audio pricing and `allowed_tools` editors.

---

## 2. Existing StockMate Architecture

| Layer | Implementation Details (Verified Evidence) |
|---|---|
| **Backend Framework** | Laravel `^10.23`, PHP `^8.1` (`composer.json`), Sanctum `^3.2`, Spatie Permission `^5.8`, Stancl Tenancy `^3.8`, Prettus L5-Repository `^2.9`, Maatwebsite Excel `^3.1`, DomPDF `^2.0` / mPDF `^2.1`, Stripe/PayPal/Razorpay/Paystack SDKs. |
| **HTTP Middleware Pipeline** | Global (`app/Http/Kernel.php`): `TrustProxies`, `HandleCors`, `RestoreQuiescenceGuardMiddleware`, `PreventRequestsDuringMaintenance`, `ValidatePostSize`, `TrimStrings`, `ConvertEmptyStringsToNull`. API group: `ConditionalStatefulFrontendRequests` (skips session/CSRF when Bearer token present), `throttle:api` (150/min), `SubstituteBindings`. Aliases: `auth`, `verified`, `active_user`, `active_role`, `multi_tenant`, `check_subscription`, `subscription_owner`, `plan_feature`, `role`, `permission`, `role_or_permission`, `set_language`. |
| **Multi-Tenancy** | Shared-DB `tenant_id` scoping via `App\Traits\Multitenantable` + `BelongsToTenant` across ~30 business models (`User` also uses `Multitenantable`). `stores` maps `tenant_id` -> `user_id` (Account Owner); `user_stores` grants multi-store staff membership. Note: `multi_tenant` middleware (`MultiTenantMiddleware`) is registered in `Kernel.php` but unused on routes; `StoreAPIController::changeStore()` updates `users.tenant_id`. |
| **RBAC** | Single effective role per user+store resolved by `App\Services\Rbac\RoleResolutionService` and cached on `App\Models\User` (`resolveEffectiveRoleCached`), overriding Spatie's multi-role unioning and blocking direct `model_has_permissions` for staff. Store-specific > Owner-global > Legacy tenant > System preset (`RoleTemplateRegistry`: `system_preset_admin`, `manager`, `pos_operator`, `inventory_staff`, `accountant`). Delegated escalation guarded by `UserAuthorizationService`. |
| **SaaS Entitlements** | Legacy `plan_features` + `plan_limits` complemented by dynamic registry (`saas_modules`, `saas_features`, `saas_feature_dependencies`, `plan_entitlements`, `tenant_entitlement_overrides`, immutable `saas_entitlement_audit_logs`) resolved in `EntitlementResolverService` + `PlanFeatureService` and enforced via `CheckPlanFeature` (`plan_feature:*`) and `CheckSubscription` (`check_subscription`). |
| **Frontend Architecture** | React `^17.0.2`, Redux `^4.1.2` + `redux-persist` + `redux-thunk`, React Router `^6.3.0`, Bootstrap `^5.1.3` / `react-bootstrap-v5`, `react-intl` (`en` + lazy `bn`, `ar`, `cn`, `fr`, `gr`, `sp`, `tr`, `vi`), `echarts`, `lottie-web@^5.13.0`, Laravel Mix `^6.0.6` (requires Node `16.x`, `.nvmrc` = `16.20.2`). Orange/Navy theme (`stockmate-theme.css`: `--sm-primary: #F97316`, `--sm-navy: #092B48`). |
| **Background Processing & Cron** | `app/Console/Kernel.php` schedules in-process commands (`queue:work database --stop-when-empty` every minute, `recurring-expenses:process` every 5m, `reports:process-scheduled` every 15m, `exports:purge-expired` hourly, `ai:purge-expired` daily 03:15, `subscriptions:send-reminders` daily 08:00), gated by `RestoreOperationalGuard::isQuiescingOrQuiesced()`. |

---

## 3. Complete Module Inventory

*(Full per-module capability & AI integration matrix is provided in [STOCKMATE_AI_MODULE_CAPABILITY_MATRIX.md](file:///Users/macminim4/Projects/StockMate/STOCKMATE_AI_MODULE_CAPABILITY_MATRIX.md). Summary below.)*

| # | Module | Status | Key Controllers / Services | Key Tables / Models |
|---|---|---|---|---|
| 1 | **Auth, Profile & Active Store** | Full | `AuthController`, `UserAPIController`, `StoreAPIController`, `EnsureUserIsActive`, `EnsureActiveRole` | `users`, `stores`, `user_stores`, `tenants` |
| 2 | **RBAC & User Management** | Full | `RoleAPIController`, `UserAPIController`, `PermissionController`, `RoleResolutionService`, `UserAuthorizationService` | `roles`, `permissions`, `model_has_roles`, `role_has_permissions` |
| 3 | **SaaS Plans, Subscriptions & Entitlements** | Full (with lifecycle grace/feature nuance) | `PlanAPIController`, `SubscriptionAPIController`, `CustomerSubscriptionPortalController`, `TenantEntitlementController`, `ModuleRegistryController`, `FeatureRegistryController`, `PlanFeatureService`, `EntitlementResolverService`, `SubscriptionQuotaService` | `plans`, `plan_features`, `plan_limits`, `subscriptions`, `saas_modules`, `saas_features`, `plan_entitlements`, `tenant_entitlement_overrides`, `private_plan_offers` |
| 4 | **Products, Variations & Catalog** | Full | `ProductAPIController`, `MainProductAPIController`, `ProductCategoryAPIController`, `BrandAPIController`, `UnitAPIController`, `BaseUnitAPIController`, `VariationAPIController`, `VariableProductService`, `BarcodeService` | `main_products`, `products`, `variations`, `variation_types`, `variation_products`, `product_categories`, `brands`, `units`, `base_units` |
| 5 | **Inventory Stock, FIFO & Valuation** | Full (1:1 unit parity enforced) | `ManageStockAPIController`, `StockMovementService`, `InventoryCostingService`, `WarehouseInventoryValuationService` | `manage_stocks`, `stock_movements`, `inventory_cost_layers` |
| 6 | **Warehouses, Transfers & Adjustments** | Full | `WarehouseAPIController`, `TransferAPIController`, `AdjustmentAPIController`, `WarehouseStockImportService` | `warehouses`, `transfers`, `transfer_items`, `adjustments`, `adjustment_items` |
| 7 | **POS, Terminals, Holds & Coupons** | Full | `PosMainPage.js`, `PosTerminalAPIController`, `PosDisplayOrderController`, `HoldAPIController`, `CouponCodeAPIController` | `pos_register_terminals`, `holds`, `hold_items`, `coupon_codes`, `store_pos_category_orders`, `store_pos_product_orders` |
| 8 | **Cash Drawer & POS Register Shifts** | Full (hardware kick via local client bridge) | `CashDrawerShiftAPIController`, `POSRegisterAPIController`, `CashDrawerDeviceAPIController`, `DenominationAPIController`, `CashDrawerShiftService`, `CashDrawerReportService`, `DenominationService` | `pos_register`, `pos_register_shifts`, `cash_drawer_movements`, `cash_drawer_devices`, `cash_drawer_events`, `cash_counts`, `cash_count_items`, `currency_denominations` |
| 9 | **Sales, Payments & Sales Returns** | Full | `SaleAPIController`, `SalesPaymentAPIController`, `SaleReturnAPIController`, `SaleRepository`, `SalesPaymentRepository`, `SaleReturnRepository`, `SaleIdempotencyService` | `sales`, `sale_items`, `sales_payments`, `sales_return`, `sale_return_items` |
| 10 | **Quotations** | Full (`create()` stub unused) | `QuotationAPIController`, `QuotationRepository` | `quotations`, `quotation_items` |
| 11 | **Purchases & Purchase Returns** | Full | `PurchaseAPIController`, `PurchaseReturnAPIController`, `PurchaseRepository`, `PurchaseReturnRepository` | `purchases`, `purchase_items`, `purchases_return`, `purchases_return_items` |
| 12 | **Customers** | Full (no standalone credit pool ledger) | `CustomerAPIController`, `CustomerRepository`, `CustomerImport` | `customers` |
| 13 | **Suppliers & Option B+ Ledger** | Full | `SupplierAPIController`, `SupplierLedgerService`, `PurchasePaymentService` | `suppliers`, `purchase_payments`, `purchase_payment_allocations`, `supplier_ledger_exclusions` |
| 14 | **Expenses & Recurring Expenses** | Full | `ExpenseAPIController`, `ExpenseCategoryAPIController`, `RecurringExpenseAPIController`, `RecurringExpenseService`, `RecurringExpenseSchedulerService`, `RecurringExpenseExecutionService` | `expenses`, `expense_categories`, `recurring_expenses`, `recurring_expense_occurrences` |
| 15 | **Accounting / General Ledger / Bank** | **Partial / Missing** | Operational P&L (`ProfitCalculationService`) & payment reports (`PaymentReportQueryService`) exist; **no Chart of Accounts, Journal Entries, Bank Accounts, or Bank Reconciliation module** | None for GL/Bank; operational figures in `sales`, `sales_payments`, `purchases`, `purchase_payments`, `expenses` |
| 16 | **Employee / Attendance / Payroll** | **Missing (Shifts only)** | Staff managed as `users` + `roles` + `pos_register_shifts`; **no HR attendance, leave, or payroll tables** | `users`, `pos_register_shifts` |
| 17 | **Dashboard & Preferences** | Full | `DashboardAPIController`, `StoreDashboardController`, `DashboardPreferenceController`, `ProfitCalculationService` | `store_dashboard_settings`, `store_dashboard_categories`, `user_dashboard_preferences` |
| 18 | **Standard, Custom & Universal Reports** | Partial gaps in Custom Builder | `ReportAPIController`, `CustomReportAPIController`, `UniversalReportController`, `CustomReportQueryService`, `UniversalReportService`, `ReportScheduleService` | `report_templates`, `report_schedules`, `export_jobs` |
| 19 | **Unified Import Wizard & Legacy Imports** | Partial (4 registry/handler mismatches) | `ImportJobAPIController`, `ImportOrchestratorService`, `ImportModuleRegistry`, `ImportReconciliationService`, `ProductImportQueueService` | `import_jobs`, `import_job_errors`, `import_job_records`, `product_imports`, `product_import_errors` |
| 20 | **Global Data Lifecycle & Approvals** | Full | `LifecycleController`, `LifecycleOrchestratorService`, `ApprovalWorkflowService`, `DependencyInspectorService` | `lifecycle_audit_logs`, `lifecycle_approval_requests` |
| 21 | **Notifications** | Partial (no push or daily/weekly digests) | `NotificationAPIController`, `NotificationService` | `system_notifications`, `notification_preferences` |
| 22 | **Settings, Mail/SMS Templates & Forms** | Partial (`Sms/Mail` CRUD stubs; unmasked SMS secret) | `SettingAPIController`, `FormFieldSettingController`, `SmsSettingAPIController`, `SmsTemplateAPIController`, `MailTemplateAPIController`, `SadminSettingAPIController` | `settings`, `store_form_field_settings`, `sms_settings`, `sms_templates`, `mail_templates`, `sadmin_settings` |
| 23 | **Backups & System Restore** | Full (System Restore is CLI-only) | `StoreBackupController`, `SystemBackupController`, `StoreBackupService`, `StoreRestoreService`, `SystemBackupService`, `SystemRestoreService` | `store_backups`, `store_restore_audits`, `system_backups`, `system_restore_audits` |
| 24 | **Front CMS, Payment Webhooks & StockMate AI** | Full (AI partial vs All-in-One target) | `FrontCMSAPIController`, `PaymentWebhookController`, `CopilotConversationController`, `CopilotActionController`, `VoiceController`, `VoiceLiveController`, `Sadmin\AI\*` | `ai_*` tables (`100001`–`100012`), `payment_intents`, `payment_webhook_events` |

---

## 4. Existing AI Architecture

### 4.1 Database Schema (`database/migrations/2026_12_30_100001`–`100012`)
1. `ai_providers`: encrypted API key & custom headers via `SadminSetting::encryptSecret`, `driver`, `base_url`, `timeout_seconds`, `max_retries`, `is_active`, `is_default`, `health_status`, `last_tested_at`, `last_error`.
2. `ai_models`: FK `ai_provider_id`, `model_key`, `capabilities` JSON (`chat`, `streaming`, `tools`, `json_mode`, `vision`, `stt`, `tts`, `live_voice`), `context_window`, `max_output_tokens`, `input_cost_per_1m`, `output_cost_per_1m`, `audio_input_cost_per_min`, `audio_output_cost_per_1k_chars`.
3. `ai_feature_routes`: `feature_key` (`copilot_chat`, `analytics_reasoning`, `report_summary`, `draft_generation`, `summarization`, `voice_stt`, `voice_tts`, `voice_live`), `primary_model_id`, `fallback_model_ids` JSON, `temperature`, `max_tokens`, `streaming_enabled`, `is_active`.
4. `ai_usage_logs`: `tenant_id`, `store_id`, `user_id`, `ai_conversation_id`, `feature_key`, `agent_key`, `provider`, `model`, `tokens_in`, `tokens_out`, `audio_seconds`, `tts_chars`, `duration_ms`, `estimated_cost_usd`, `status`, `fallback_used`, `error_code`, `created_at`.
5. `ai_error_logs`: `tenant_id`, `user_id`, `feature_key`, `provider`, `model`, `http_status`, `error_code`, `message`, `trace_id`, `created_at`.
6. `ai_prompt_templates`: `key`, `agent_key`, `version`, `system_prompt`, `guardrails`, `is_active`, `updated_by`.
7. `ai_agent_configs`: `agent_key`, `name`, `description`, `allowed_tools` JSON, `is_active`, `sort_order`.
8. `ai_budget_rules`: `scope_type` (`global|plan|tenant|user`), `scope_id`, `monthly_budget_usd`, `monthly_token_limit`, `daily_request_limit`, `daily_voice_minutes_limit`, `alert_threshold_pct`, `hard_stop`, `is_active`.
9. `ai_conversations`: `uuid`, `tenant_id`, `store_id`, `user_id`, `title`, `agent_key`, `rolling_summary`, `summary_through_message_id`, `status` (`active|archived`), `last_message_at`, `expires_at`.
10. `ai_messages`: `ai_conversation_id`, `role`, `content`, `tool_calls`, `tool_name`, `metadata`, `provider`, `model`, `tokens_in`, `tokens_out`, `latency_ms`, `feedback`, `feedback_note`.
11. `ai_store_settings`: `tenant_id` unique, `store_id`, `custom_instructions`, `preferred_language`, `voice_auto_play`, `tone`, `updated_by`.
12. `ai_action_proposals`: `uuid`, `tenant_id`, `store_id`, `user_id`, `ai_conversation_id`, `ai_message_id`, `agent_key`, `action_type`, `title`, `summary`, `payload_json`, `status` (`pending|executed|cancelled|expired|failed`), `expires_at`, `confirmed_at`, `confirmed_by`, `executed_at`, `result_json`, `error_message`.

### 4.2 Request Lifecycle & Orchestration
1. Tenant endpoints under `routes/api.php` (`['auth:sanctum', 'verified', 'active_user', 'check_subscription', 'active_role', 'plan_feature:ai_copilot', 'throttle:ai-chat']`):
   - `GET/POST/DELETE /api/ai/conversations*`, `POST /api/ai/conversations/{uuid}/messages`, `POST /api/ai/conversations/{uuid}/stream` (`CopilotConversationController`)
   - `GET /api/ai/actions`, plus `POST /api/ai/actions/{uuid}/confirm|cancel` gated by `plan_feature:ai_actions` (`CopilotActionController`)
   - `POST /api/ai/voice/transcribe`, `synthesize`, `live/session*` gated by `['plan_feature:ai_voice', 'throttle:ai-voice']` (`VoiceController`, `VoiceLiveController`).
2. `AICopilotOrchestrator::handleMessage()`:
   - Calls `AIBudgetGuard::assertAllowed($context, 'copilot_chat')`.
   - Sanitizes user input (`PromptSanitizer`) and logs `injection_flagged` metadata.
   - Detects specialist agent via regex (`AgentRegistry::detectBestAgent`).
   - Builds system prompt (`copilot_system_base` template + `AiStoreSetting::custom_instructions` + `rolling_summary` + `Active Store` + `Current Page`), recent window (`ConversationMemoryService`), and permitted tool schemas (`ToolRegistry::schemasForContext`).
   - Runs tool loop up to `max_tool_hops` (default 5) via `AIFallbackManager` -> `AIRequestRouter` -> `AIProviderManager`.
   - Strips `<think>`/`<reasoning>` tags and redacts API keys (`OutputValidator` -> `RedactionService`).
   - Persists assistant message, links `AiActionProposal` records, and dispatches `SummarizeAIConversationJob` when threshold exceeded.

---

## 5. All-in-One AI Capability Matrix

| Capability Domain | Required Scope | Current Status | Gap Summary |
|---|---|---|---|
| **A. System Guide & Software Help** | Module/menu explanations, settings help, step-by-step workflows (POS, purchases, returns, adjustments, transfers, accounting, RBAC), screen navigation, troubleshooting | **Missing** | Only `current_path` string passed to system prompt; no documentation registry, workflow metadata, permission-aware guide tool, or UI navigation links. |
| **B. Business Intelligence & Reports** | Daily/weekly/monthly sales, gross/net profit, expenses, purchases, valuation, low/out-of-stock, slow-moving, customer/supplier dues, cash/bank summaries, branch/staff performance, anomalies | **Partial (~70%)** | 12 deterministic tools cover core KPIs, P&L, valuation, expenses, top products, customer top buyers, supplier dues, shifts. **Missing:** branch-to-branch comparison tool, staff/cashier sales performance tool, bank/payment-method breakdown tool, anomaly detection tool, scheduled/custom report runner tool. |
| **C. Product & Inventory Assistant** | Product creation/editing drafts, SKU/barcode help, categories/brands, descriptions, pricing/margin, stock lookup, stock adjustment, reorder, batch/expiry, import, supplier matching | **Partial (~40%)** | `search_products_info`, `get_inventory_alerts` (includes 14-day restock math), `propose_product_draft` exist. **Missing:** product edit draft, category/brand lookup/draft, stock adjustment draft, barcode lookup tool, expiry lookup (`products.expiry_date`), product import guidance/matching. |
| **D. Sales, POS & Purchase Assistant** | Sales history, invoice search, customer lookup, summaries, POs, purchase receiving, purchase/sale returns, discounts, payment status, due collection, transaction explanation | **Partial (~30%)** | `get_sales_summary`, `get_purchase_and_supplier_summary`, `propose_purchase_draft` exist. **Missing:** invoice/sale detail lookup, customer due/history lookup, quotation/hold tools, purchase receiving tool, sale/purchase return tools, due collection/payment draft, discount/coupon lookup. |
| **E. Accounting & Finance Assistant** | Income, expenses, recurring expenses, cash management, bank transactions, receivables, payables, P&L, financial summaries, reconciliation | **Partial (~35%)** | `get_profit_and_loss`, `get_expense_summary`, `get_cash_drawer_shifts` exist. **Missing:** expense creation draft, recurring expense create/pause/summary actions, supplier payment/credit application drafts, customer receivables breakdown, cash-in/out proposal; **Platform gap:** no Chart of Accounts/GL/Bank module in StockMate. |
| **F. Warehouse & Supplier Assistant** | Warehouse stock lookup, stock transfers, warehouse comparisons, supplier info, supplier dues, purchase history, availability, reorder | **Partial (~45%)** | `get_warehouse_valuation`, `get_inventory_alerts`, `get_stock_movements`, `get_purchase_and_supplier_summary`. **Missing:** warehouse list/comparison tool, stock transfer proposal tool, supplier ledger detail (`SupplierLedgerService`) tool, PO status/history per supplier. |
| **G. Staff & Operations Assistant** | Employee info, roles & permissions, attendance/shifts, staff performance, operational summaries, task guidance | **Minimal (~15%)** | Only `get_cash_drawer_shifts` exists. **Missing:** staff/role lookup tool, cashier sales/shift performance tool, pending lifecycle approval requests tool (`ApprovalWorkflowService`), operational task guidance. **Platform gap:** no HR attendance/payroll module. |
| **H. Subscription & Settings Assistant** | Subscription status, plan limits, module availability, branch/user limits, store settings, configuration/upgrade guidance | **Missing (0%)** | No AI tools read `PlanFeatureService`, `SubscriptionQuotaService`, `SubscriptionAccessService`, or `Setting` (must stay strictly tenant-scoped, never Super Admin data). |

---

## 6. Existing Working Capabilities

Verified by direct code inspection and automated test execution (`tests/Unit/AI`: 4/4 pass; `tests/Feature/AI`: 35/35 pass; AI Jest suites: 10/10 pass):
- Encrypted provider credentials (`SadminSetting::encryptSecret`), masked API keys (`AiProviderResource`), and SSRF validation (`UrlSafetyValidator`).
- Multi-provider text chat/streaming (`OpenAI`, `Gemini` including `thoughtSignature` multi-hop tool calls, `Anthropic`, `OpenAICompatible`, `Stub`).
- Feature-based routing + fallback chain + Redis/cache circuit breaker (`AIRequestRouter`, `AIFallbackManager`).
- Tenant-isolated conversations & messages (`AiConversation`, `AiMessage`), rolling summary memory (`ConversationMemoryService`, `SummarizeAIConversationJob`), and 90-day retention command (`ai:purge-expired`).
- 12 read-only RBAC-checked deterministic business tools + 2 confirmation-gated draft tools (`AiActionProposal` + `ConfirmationManager` with `lockForUpdate()`, expiry, and replay `409` defense).
- Subscription plan gating (`ai_copilot`, `ai_actions`, `ai_voice`, `ai_custom_instructions`) and dependency cascading (`AiSaasModulesSeeder`).
- Hard/soft budget rules (`AIBudgetGuard`: global, plan, tenant, user scopes) preserving historical records when disabled.
- Super Admin AI Control Center (`AiControlCenter.jsx` across 7 tabs) and floating animated Copilot drawer (`CopilotWidget.jsx`, `CopilotLauncher.jsx`, `CopilotDrawer.jsx`) hidden on `/user/pos`.

---

## 7. Partially Implemented Capabilities

1. **AI Voice Pipeline:** STT (`GeminiVoiceProvider`, `OpenAIVoiceProvider`, `GroqWhisperVoiceProvider`, `GoogleCloudVoiceProvider`), TTS (`GeminiVoiceProvider`, `OpenAIVoiceProvider`, `GoogleCloudVoiceProvider`), and Live Voice (`LiveVoiceSessionService` + `LiveVoiceClient.js`) exist, **but** 3 voice adapters have a `ConnectionException` `TypeError` bug, Google Cloud TTS/STT fails with AI Studio keys, Live Voice is Gemini-only and restricted to `general_assistant` (missing 4 of 12 read tools), and `docs/ai-copilot/STOCKMATE-AI-CONFIG-AUDIT-REPORT.md` confirmed only stub fallback worked for STT/TTS in QA without OpenAI/Groq keys.
2. **Real-Time Streaming:** `stream()` works on providers, **but** `AICopilotOrchestrator` runs non-streaming `dispatchChat()` on hop 0 whenever `$toolSchemas` is non-empty (nearly all Copilot turns), then pseudo-streams by splitting the completed text on whitespace.
3. **Store AI Settings (`ai_store_settings`):** Backend endpoints (`GET/PUT /api/ai/store-settings`) and `ai_custom_instructions` gating work, **but** zero React UI exists to view or edit store tone, preferred language, auto-play, or custom instructions.
4. **Super Admin AI Control Center:** UI manages providers, models, routing, prompts, agents, budgets, and logs, **but** `AiModelModal` omits audio pricing inputs (`audio_input_cost_per_min`, `audio_output_cost_per_1k_chars`), `AiAgentModal` omits `allowed_tools` editing, and there is no credit package/rate/margin UI.
5. **Action Draft Execution:** `ConfirmationManager` handles product and purchase drafts safely with locks/expiry, **but** writes directly to `DB::table('products')` / `DB::table('purchases')` instead of core Repositories/Services, bypassing `SubscriptionQuotaService` product limits.

---

## 8. Missing Capabilities

1. **System Guide & Knowledge Base:** Structured module/screen registry, workflow step-by-step guides, settings/RBAC explainers, troubleshooting KB, and deep-link navigation actions (`/user/...`).
2. **Customer AI Credit Economy & Ledger:** Immutable credit transaction ledger, credit wallets, credit packages, plan monthly allowances, promotional credits, expiry, reservation/settlement/refund on retries/failures, and gross margin profit analytics.
3. **OpenTelemetry GenAI & Actual Provider Cost Tracking:** `request_id` idempotency, `cached_tokens`, `reasoning_tokens`, `image_count`, `provider_reported_cost`, `currency`/`exchange_rate`, `pricing_version`, `is_usage_estimated`.
4. **Operational Copilot Actions & Read Tools:** Sale/invoice lookup, returns, quotations, holds, transfers, stock adjustments, expenses/recurring expenses, supplier payments, due collections, branch/staff comparisons, subscription/quota/settings inspection, anomaly alerts.
5. **Universal Provider Gaps:** Native Azure OpenAI adapter, AWS Bedrock adapter, Embeddings interface/vector store, Vision/Image multimodal inputs in chat, OpenAI Realtime Voice adapter.
6. **Pre-Send PII/Secret Redaction & Output Streaming Sanitizer:** Outbound tool/user context is not scrubbed by `RedactionService` before reaching external LLM APIs; streaming deltas are not filtered through `RedactionService` chunk-by-chunk (only `<think>` stripping on client).

---

## 9. AI Tool Registry Audit

Inspected `app/Services/AI/Tools/ToolRegistry.php`, `ToolArgumentValidator.php`, `AppServiceProvider.php`, and all 14 tool classes:

| Tool Name | Class | Risk Class | Permissions (`requiredPermissions()`) | Tenant & Warehouse Scoping | Gaps / Findings |
|---|---|---|---|---|---|
| `get_business_overview` | `BusinessOverviewTool` | Read Only | `manage_dashboard`, `manage_reports`, `view_sales_reports`, `view_operational_reports`, `manage_sale` | Tenant + `resolveWarehouseScope`; redacts P&L unless cost/P&L permitted | Calls `SalesSummaryTool`, `InventoryHealthTool`, `ExpenseSummaryTool`, `ProfitCalculationService` |
| `get_sales_summary` | `SalesSummaryTool` | Read Only | `manage_reports`, `view_sales_reports`, `view_sale`, `manage_sale` | Tenant + `resolveWarehouseScope` + excludes draft/voided/reversed | Aggregates `sales` + `sales_return`; no cashier/payment-method breakdown |
| `get_top_selling_products` | `TopProductsTool` | Read Only | `manage_reports`, `view_sales_reports`, `view_sale`, `manage_sale` | Tenant + `resolveWarehouseScope` | Joins `sale_items` + `sales` + `products` |
| `get_inventory_alerts` | `InventoryHealthTool` | Read Only | `manage_products`, `view_products`, `view_operational_reports`, `manage_reports` | Tenant + `resolveWarehouseScope` | Returns `cost_hidden_by_rbac`; restock uses static 14-day heuristic; ignores `products.expiry_date` |
| `search_products_info` | `ProductSearchAndMarginTool` | Read Only | `manage_products`, `view_products`, `view_pos_screen`, `manage_pos_screen` | Tenant + `resolveWarehouseScope`; redacts cost/margin if `!Product::canViewProductCost` | Does not return multi-tier prices (`showroom_price`, `wholesale_price`), category, brand, or `expiry_date` |
| `get_stock_movements` | `StockMovementsTool` | Read Only | `manage_products`, `view_products`, `view_operational_reports`, `manage_reports` | Tenant + `resolveWarehouseScope` | Queries `StockMovement` |
| `get_warehouse_valuation` | `WarehouseValuationTool` | Read Only | `view_cost_margin_reports`, `view_warehouse_valuation_reports`, `view_stock_valuation_reports`, `manage_reports` | Delegates to `WarehouseInventoryValuationService` | Note: `WarehouseInventoryValuationService` checks `canViewProductCost` OR `view_warehouse_valuation_reports` |
| `get_profit_and_loss` | `ProfitLossTool` | Read Only | `manage_reports`, `view_profit_loss_reports`, `view_cost_margin_reports` | Delegates to `ProfitCalculationService` | Fixed `Revenue` key lookup (`ProfitLossTool.php:63`) |
| `get_purchase_and_supplier_summary` | `PurchaseAndSupplierTool` | Read Only | `manage_purchase`, `view_purchase`, `manage_suppliers`, `view_suppliers`, `view_cost_margin_reports`, `manage_reports` | Tenant + `resolveWarehouseScope` | Does not include Option B+ `SupplierLedgerService` opening balances/credits (`Supplier` dues computed from `purchases` only!) |
| `get_expense_summary` | `ExpenseSummaryTool` | Read Only | `manage_expenses`, `view_expenses`, `view_operational_reports`, `manage_reports` | Tenant + `resolveWarehouseScope` + `warehouse_id IS NULL` | Integrates `RecurringExpenseService::listSchedules` |
| `get_customer_insights` | `CustomerInsightsTool` | Read Only | `manage_customers`, `view_customers`, `view_customer_supplier_reports`, `manage_reports` | Tenant on `customers` & `sales` | **No `warehouse_id` / `store_id` filter** on sales join; exposes `customers.phone` |
| `get_cash_drawer_shifts` | `CashDrawerShiftTool` | Read Only | `view_pos_screen`, `manage_pos_screen`, `view_all_pos_shifts`, `view_sales_reports`, `manage_reports` | Delegates to `CashDrawerReportService` | Preserves blind-closing redaction |
| `propose_product_draft` | `ProposeProductDraftTool` | Safe Draft -> Confirm | `manage_products`, `create_products` + `ai_actions` | Validates category/brand `tenant_id`; **does not check `unit_id` ownership or product quota** | `ConfirmationManager::executeProductDraft()` inserts raw `DB::table` rows bypassing `ProductRepository` & `SubscriptionQuotaService` |
| `propose_purchase_draft` | `ProposePurchaseDraftTool` | Safe Draft -> Confirm | `manage_purchase`, `create_purchase` + `ai_actions` | Validates supplier, product, warehouse `tenant_id` | `ConfirmationManager::executePurchaseDraft()` inserts raw `DB::table` rows bypassing `PurchaseRepository` |

**Missing Tool Registry Metadata:** `AIToolInterface` lacks `riskLevel()` (`read_only|safe_draft|confirmation_required|high_risk`), `requiresConfirmation()`, `moduleKey()`, `idempotencyRequired()`, and structured `Audit` event emission per read-tool execution (`ToolRegistry::execute` does not write an audit log for tool calls—only `AiMessage.tool_calls` stores `{tool, ok, summary, error}`).

---

## 10. Business Data Access Audit

- **Direct Database Access:** The AI model **never** receives SQL execution capability or DB credentials. All queries run inside PHP tool classes (`ToolRegistry`).
- **Consistency with Core Services:**
  - *Compliant:* `ProfitLossTool` (`ProfitCalculationService`), `WarehouseValuationTool` (`WarehouseInventoryValuationService`), `CashDrawerShiftTool` (`CashDrawerReportService`), `ExpenseSummaryTool` (`RecurringExpenseService`).
  - *Divergent / Duplicated Logic:*
    - `PurchaseAndSupplierTool` calculates supplier dues via raw `SUM(purchases.grand_total) - SUM(purchases.paid_amount)` instead of `SupplierLedgerService`, which ignores `opening_balance`, `purchase_payment_allocations`, `purchase_returns`, and `supplier_ledger_exclusions`!
    - `ConfirmationManager::executeProductDraft()` and `executePurchaseDraft()` bypass `ProductRepository` / `PurchaseRepository`, `BarcodeService`, `SubscriptionQuotaService`, and `NotificationService`.
    - `CustomerInsightsTool` queries `customers` + `sales` across the whole `tenant_id` without `authorizedStoreIds` warehouse filtering when a multi-store staff member has restricted store access.

---

## 11. Provider Compatibility Matrix

Inspected `app/Services/AI/Providers/*`, `app/Services/AI/Voice/*`, `config/ai.php`, and `database/seeders/AiProviderDefaultsSeeder.php`:

| Provider / Target | Driver in Code | Text Chat | Structured Output (JSON) | Tool Calling | Streaming (SSE) | Embeddings | STT | TTS | Live Voice |
|---|---|---|---|---|---|---|---|---|---|
| **Google Gemini** | `gemini` (`GeminiProvider`, `GeminiVoiceProvider`) | Yes | Yes (`responseMimeType`) | Yes (`thoughtSignature` supported) | Yes | **No** | Yes (`inline_data`) | Yes (`responseModalities: AUDIO` + PCM->WAV) | Yes (`BidiGenerateContentConstrained` + ephemeral token) |
| **OpenAI** | `openai` (`OpenAIProvider`, `OpenAIVoiceProvider`) | Yes | Yes (`json_object`) | Yes | Yes | **No** | Yes (`whisper-1` / `gpt-4o-mini-transcribe`; *`TypeError` bug on `ConnectionException`*) | Yes (`audio/speech`; *`TypeError` bug on `ConnectionException`*) | **No** (Realtime API unimplemented) |
| **Anthropic Claude** | `anthropic` (`AnthropicProvider`) | Yes | **Partial** (no JSON mode flag; `jsonMode` ignored in `buildPayload`) | Yes (`tool_use` / `tool_result`) | Yes | **No** | No | No | No |
| **DeepSeek** | `openai_compatible` (`OpenAICompatibleProvider`) | Compatible (untested) | Compatible | Compatible (model-dependent) | Compatible | **No** | No | No | No |
| **Groq** | `openai_compatible` + `GroqWhisperVoiceProvider` | Yes | Compatible | Yes | Yes | **No** | Yes (*`TypeError` bug on `ConnectionException`*) | No | No |
| **Azure OpenAI** | **Missing** | **No** (fails: needs `api-key` header, `api-version` query, deployment path) | No | No | No | **No** | No | No | No |
| **AWS Bedrock** | **Missing** | **No** (fails: needs AWS SigV4 + Converse API) | No | No | No | **No** | No | No | No |
| **Other OpenAI-Compatible** (OpenRouter/Together/vLLM/Ollama) | `openai_compatible` / `custom` | Yes (`AI_ALLOW_LOCAL_PROVIDERS` for HTTP/local) | Compatible | Compatible (`toolUnsupported` auto-strip fallback) | Yes | **No** | Only if `/audio/transcriptions` matches | Only if `/audio/speech` matches | No |

---

## 12. Token & Credit Billing Audit & 13. Actual Provider Cost Tracking Audit

*(Full deep dive in [STOCKMATE_AI_SECURITY_AND_BILLING_GAP_REPORT.md](file:///Users/macminim4/Projects/StockMate/STOCKMATE_AI_SECURITY_AND_BILLING_GAP_REPORT.md).)*

### Summary of Metering & Cost Gaps
- **Tracked today (`ai_usage_logs` + `AIUsageTracker`):** `tenant_id`, `store_id`, `user_id`, `ai_conversation_id`, `feature_key`, `agent_key`, `provider`, `model`, `tokens_in`, `tokens_out`, `audio_seconds`, `tts_chars`, `duration_ms`, `estimated_cost_usd` (computed post-call via `AiModel::estimateCost()`), `status`, `fallback_used`, `error_code`, `created_at`.
- **Missing Metering Fields (OTel GenAI & Actual Cost Parity):**
  - `request_id` / `idempotency_key` (duplicate prevention) and `trace_id` / `span_id` (OpenTelemetry `gen_ai.*` semantic conventions).
  - `cached_tokens` / `cache_creation_tokens`, `reasoning_tokens` (Gemini `thoughtsTokenCount` / OpenAI `completion_tokens_details.reasoning_tokens` / Anthropic cache tokens are discarded even though `rawUsage` is captured on `AIResponseDTO`!).
  - `image_count` / `image_tokens`.
  - `is_usage_estimated` flag (when streaming omits usage or provider returns `0` tokens—e.g. `GeminiProvider::stream()` does not estimate fallback tokens if `usageMetadata` is omitted, and `LiveVoiceSessionService` logs only `duration_seconds`, ignoring token/audio input-output split!).
  - `provider_cost_usd` (actual provider-reported or exact rate-card cost at `pricing_version`), `currency`, `exchange_rate`.
- **Missing Billing & Credit Architecture:**
  - **Zero separation** between (A) Provider Cost, (B) Customer AI Credits, and (C) Customer Revenue.
  - No `ai_credit_wallets`, `ai_credit_ledger` (immutable double-entry/append-only ledger), `ai_credit_packages`, `ai_credit_rates`, credit reservation (`hold` -> `settle` -> `release/refund`), plan monthly credit grants, purchased/promotional credits, credit expiry, admin adjustments, or revenue/gross-margin reports.

---

## 14. Super Admin Control Center Audit

Inspected `routes/sadmin.php`, `app/Http/Controllers/Sadmin/AI/*`, and `resources/pos/src/components/admin/ai/*`:

| Capability | Backend Status | Frontend UI (`AiControlCenter.jsx`) Status | Gaps |
|---|---|---|---|
| **Dashboard & Monitoring** | `AiDashboardController@index` (KPIs, 30d daily trend, top 10 tenants, voice metrics) | `AiDashboardTab.jsx` | No revenue/credit/margin KPIs; `top_tenants` from backend is not rendered in `AiDashboardTab.jsx`! |
| **Providers & Keys** | `AiProviderController` (CRUD, toggle, rotate/clear key, `testConnection`, `testVoice`, audit logs) | `AiProvidersTab.jsx`, `AiModals.jsx` | Complete; secrets encrypted & masked. |
| **Models & Pricing** | `AiModelController` (CRUD, toggle, deprecated model guard) | `AiModelsTab.jsx`, `AiModals.jsx` | `AiModelModal` **missing** `audio_input_cost_per_min` & `audio_output_cost_per_1k_chars` fields; no `cached_input_cost_per_1m` / `pricing_version`. |
| **Routing & Voice/Global Settings** | `AiRoutingController` (feature routes + 22 `sadmin_settings` keys) | `AiRoutingTab.jsx` | Only exposes 1 fallback dropdown UI (`fallback_model_ids[0]`, though preserves tail); no capability-validation warning when routing non-tool model to `copilot_chat`. |
| **Agents & Prompts** | `AiPromptAgentController` (versioned prompts, activate, agent update) | `AiPromptsAgentsTab.jsx`, `AiAgentModal` | `AiAgentModal` **missing `allowed_tools` editor**; `AiPromptTemplate.guardrails` not editable in UI; `AiPromptAgentController` lacks `SaasEntitlementAuditLog` audit calls. |
| **Budgets & Usage** | `AiBudgetUsageController` (budget CRUD, paginated/filtered usage logs) | `AiBudgetsUsageTab.jsx` | Missing `daily_voice_minutes_limit` input in `AiBudgetsUsageTab.jsx`; `STATUS_FILTER_OPTIONS` misses `budget_blocked`; **no credit packages, credit rates, customer quota wallets, or profit/margin tab**. |
| **Logs & Audit** | `AiBudgetUsageController@logs` | `AiLogsTab.jsx` | Complete with UI + backend secret redaction. |

---

## 15. Multi-Tenant Security Audit

*(Full security analysis in [STOCKMATE_AI_SECURITY_AND_BILLING_GAP_REPORT.md](file:///Users/macminim4/Projects/StockMate/STOCKMATE_AI_SECURITY_AND_BILLING_GAP_REPORT.md).)*

### Critical & High Security Findings
1. **Unredacted Outbound Context to External Providers (High):** `RedactionService` is applied on `OutputValidator` and `AIUsageTracker::recordError()`, **not** on user messages or DB tool results (`customers.phone`, `notes`, `email`) before transmission to external LLM APIs.
2. **Draft Execution Bypasses Plan Quotas & Core Validation (High):** `ConfirmationManager::executeProductDraft()` bypasses `SubscriptionQuotaService::RESOURCE_PRODUCTS`, allowing tenants to exceed plan product caps via AI drafts.
3. **Cross-Store Leak in `CustomerInsightsTool` & `ProposeProductDraftTool` `unit_id` (Medium-High):** `CustomerInsightsTool` aggregates `sales` across the whole `tenant_id` without checking `authorizedStoreIds` for branch-restricted staff; `ProposeProductDraftTool` checks `product_category_id` and `brand_id` ownership, **not** `warehouse_id` (optional in `ConfirmationManager`) or `unit_id` vs `ProposeProductDraftTool`.
4. **Prompt Injection Defense is Heuristic Only (Medium):** `PromptSanitizer::detectInjectionAttempt()` checks 10 static English substrings and **only sets a metadata flag** (`injection_flagged`); it does not wrap untrusted DB fields (`product.name`, `supplier.name`, `custom_instructions`) in structural delimiters or enforce stricter output/tool confirmation rules when flagged.
5. **Streaming Partial Fallback Concatenation & Budget Race (Medium):** Mid-stream failure after partial SSE output concatenates fallback output on top of partial primary chunks; `AIBudgetGuard` lacks atomic locking (`SELECT SUM` race under concurrency).
6. **Live Voice Ephemeral Token & Rate Limit Gaps (Low-Medium):** `VoiceLiveController::executeToolCall` is under `throttle:ai-voice` (15/min) — a multi-tool voice turn can quickly hit 429 or conversely `LiveVoiceSessionService::startSession` has no active session reconciliation if client crashes without calling `/end` (relies on TTL).
7. **Uncommitted Key File in Repo Root (`Ai/google_ai_studio_api_key.rtfd`) (Critical Hygiene):** Untracked `Ai/` directory exists inside repository root. Must never be committed or exposed.

---

## 16. Voice AI Audit

- **STT/TTS (`VoiceController`, `VoiceService`, `VoiceProviderManager`):**
  - Supports Bangla (`bn`), English (`en`), and `auto` detection; validates non-empty audio, MIME types, max KB (`10240`), max TTS chars (`1500`).
  - **Bug:** `OpenAIVoiceProvider`, `GroqWhisperVoiceProvider`, and `GoogleCloudVoiceProvider` throw `TypeError` on `ConnectionException` due to missing `false` arg before `$e` in `AIProviderException::__construct()`.
  - **Provider Limitation:** `GoogleCloudVoiceProvider` uses `?key=` against `speech.googleapis.com` / `texttospeech.googleapis.com`, which fails (`401 OAuth2 required`) with Google AI Studio keys.
- **Live Voice (`VoiceLiveController`, `LiveVoiceSessionService`, `LiveVoiceClient.js`):**
  - Uses server-minted ephemeral tokens (`/v1alpha/auth_tokens`), enforces global (`100`) and per-tenant (`15`) concurrency caps via `Cache::lock`, executes tools server-side (`/live/session/{id}/tool-call`), and persists transcript turns on `/end`.
  - **Gaps:** Gemini-only (no OpenAI Realtime); `LiveVoiceSessionService` restricts Live Voice to `general_assistant` (excludes `get_profit_and_loss`, `get_warehouse_valuation`, `get_stock_movements`, `get_cash_drawer_shifts`); frontend uses deprecated `ScriptProcessorNode`; no reconnection replay of turns or live budget heartbeat mid-session (budget checked only at `startSession`).

---

## 17. UI/UX Audit

- **Design System Alignment:** `copilot.css` and `ai-design-system.css` strictly follow StockMate's Orange (`#F97316` / `#F45B0B`) and Executive Navy (`#092B48` / `#123B5D`) tokens, with `prefers-reduced-motion` static fallback and mobile safe-area responsiveness (`375px`+ supported).
- **POS Non-Interference:** `CopilotWidget` mounts inside `MasterLayout.js`, so standalone `/user/pos` (`PosMainPage.js`) remains unobstructed.
- **UX Gaps Found:**
  1. **Page Context Awareness is Superficial:** `CopilotDrawer` passes `current_path` and `page_title`, and `getContextSuggestions()` maps 4 URL groups (sales/pos, product/stock, expense/purchase, default). It does not know active store/warehouse filter, open entity ID (e.g. `/user/sales/detail/42`), or offer in-chat navigation buttons.
  2. **No Markdown/Table Renderer:** `CopilotDrawer.jsx` renders `{stripThinkBlocks(m.content)}` as plain text inside a `<div>`—markdown tables, bold headers, bullet lists, and clickable `/user/*` navigation links returned by LLMs render as raw markdown syntax (`| col |`, `**bold**`).
  3. **AbortError Closure Bug (`CopilotDrawer.jsx:408`):** `if (streamingText)` reads stale initial state `""`, losing partial streamed text on user Stop.
  4. **Missing Store AI Settings UI:** `voiceAutoPlay` in `CopilotDrawer` is local component state only; `/api/ai/store-settings` (`custom_instructions`, `preferred_language`, `tone`, `voice_auto_play`) is unwired in React.
  5. **Action Proposal Cards:** Confirmation cards show only `title`, `summary`, `Confirm`/`Cancel` buttons—no editable preview fields (e.g., adjusting price/qty before confirming) and no direct link to the created `/user/products/detail/:id` or `/user/purchases/detail/:id`.

---

## 18. Testing and QA Results

### Verified Directly in This Audit Session (2026-12-31)
| Suite / Check | Command / Scope | Result | Real vs. Mocked / Synthetic |
|---|---|---|---|
| **PHPUnit AI Unit** | `php -d memory_limit=1024M ./vendor/bin/phpunit --do-not-cache-result tests/Unit/AI` | **4 / 4 PASS (18 assertions)** | Pure unit logic (`UrlSafetyValidator`, `RedactionService`, `AiModel::estimateCost`) |
| **PHPUnit AI Feature** | `php -d memory_limit=1024M ./vendor/bin/phpunit --do-not-cache-result tests/Feature/AI` | **35 / 35 PASS (291 assertions)** | SQLite `:memory:` synthetic tenant schemas + `StubAIProvider` / `StubVoiceProvider` / `Http::fake()` |
| **PHPUnit Security Reg.** | `php -d memory_limit=1024M ./vendor/bin/phpunit --do-not-cache-result tests/Feature/Phase1SecurityRbacTest.php` | **5 / 5 PASS (29 assertions)** | SQLite `:memory:` RBAC regression |
| **Jest AI Frontend** | `npx jest resources/pos/src/__tests__/aiCopilotWidget.test.js resources/pos/src/__tests__/aiControlCenter.test.js --watchAll=false` | **2 suites, 10 / 10 PASS** | jsdom + mocked `apiConfig`, `fetch`, `lottie-web`, Redux state |
| **Local QA HTTP Probe** | `curl -s -i http://127.0.0.1:8095/` | **UNVERIFIED (Sandbox Blocked)** | Sandbox proxy returned `400 Direct IP access is not allowed` |

### Previously Recorded Evidence (`docs/ai-copilot/`, Not Re-Executed Live Here)
- `docs/ai-copilot/LOCAL-DOCKER-QA-REPORT.md`, `UNIFIED-DATABASE-QA-REPORT.md`, `STOCKMATE-AI-CONFIG-AUDIT-REPORT.md` document prior MySQL 8.0.46 Docker QA (`stockmate_qa_unified`, `142` tables) and real Google AI Studio Gemini `3.5-flash-lite` / `3.1-flash-lite` text + tool calling verification, while confirming STT/TTS used `StubVoiceProvider` in QA and **100-concurrent-user OVH VPS load testing remains UNVERIFIED**.
- **Pre-existing non-AI baseline failures** documented in `docs/ai-copilot/KNOWN_ISSUES.md` (5 Jest suites / 12 tests, SQLite `:memory:` missing-table failures in legacy PHPUnit suites).

---

## 19. Critical Issues (Prioritized)

| ID | Severity | Issue | Location |
|---|---|---|---|
| **C-01** | **Critical** | `ConfirmationManager::executeProductDraft()` bypasses `SubscriptionQuotaService` product limits and `ProductRepository` / `PurchaseRepository` domain rules | `app/Services/AI/Agents/ConfirmationManager.php` |
| **C-02** | **Critical** | No Customer AI Credit Wallet/Ledger, reservation/settlement, or Profit/Margin analytics (only estimated USD caps) | `app/Models/AI/AiUsageLog.php`, `AIBudgetGuard.php`, `AIUsageTracker.php` |
| **C-03** | **Critical** | PHP `TypeError` on `ConnectionException` in 3 Voice providers (`$e` passed to `bool $toolUnsupported`) | `OpenAIVoiceProvider.php:52,81`, `GroqWhisperVoiceProvider.php:49`, `GoogleCloudVoiceProvider.php:50,94` |
| **C-04** | **High** | Zero System Knowledge / Software Guide layer (cannot explain StockMate workflows, settings, RBAC, or troubleshoot) | `AICopilotOrchestrator.php`, `AgentRegistry.php`, `ToolRegistry` |
| **C-05** | **High** | Unredacted outbound PII/notes sent to external LLM APIs; prompt injection only logs metadata flag | `AICopilotOrchestrator.php`, `PromptSanitizer.php`, `RedactionService.php` |
| **C-06** | **High** | `PurchaseAndSupplierTool` diverges from Option B+ `SupplierLedgerService` (ignores opening balances, allocations, returns) | `app/Services/AI/Tools/PurchaseAndSupplierTool.php` |
| **C-07** | **High** | `CustomerInsightsTool` lacks branch/store scoping for multi-store restricted staff | `app/Services/AI/Tools/CustomerInsightsTool.php` |
| **C-08** | **High** | Untracked `Ai/google_ai_studio_api_key.rtfd` in repo root | `Ai/` |
| **C-09** | **Medium** | `AICopilotOrchestrator` pseudo-streams hop 0 (`dispatchChat` + whitespace split) instead of true token streaming | `app/Services/AI/Orchestration/AICopilotOrchestrator.php:130-141` |
| **C-10** | **Medium** | Missing frontend UI for `/api/ai/store-settings`, `allowed_tools` editor, audio pricing fields, and Markdown table rendering | `CopilotDrawer.jsx`, `AiModals.jsx` |

---

## 20. Recommended Architecture

Evolve the existing StockMate AI codebase **without replacing working foundations**:
1. **System Knowledge Layer (`App\Services\AI\Knowledge\`):** Build a structured `ModuleKnowledgeRegistry` (synced with `asideConfig.js`, `routes.js`, `RoleTemplateRegistry`, `SaasModule`/`SaasFeature`), searchable workflow/troubleshooting playbooks (EN + BN), and a read-only `get_software_guide` / `resolve_navigation_target` tool.
2. **Risk-Tiered Unified Tool Registry (`ToolRegistry` v2):** Extend `AIToolInterface` with `riskLevel()` (`read_only`, `safe_draft`, `confirmation_required`, `high_risk`), `moduleKey()`, `idempotent()`, and `AIToolAuditLogger`. Route all write confirmations in `ConfirmationManager` through **core Repositories & Services** (`ProductRepository`, `PurchaseRepository`, `ExpenseRepository`, `AdjustmentRepository`, `TransferRepository`, `SaleRepository`, `RecurringExpenseService`, `SubscriptionQuotaService`, `LifecycleOrchestratorService`).
3. **Universal Provider & Capability Hub:** Extend `AIProviderInterface` cleanly (or add `EmbeddingProviderInterface`, `VisionCapability`) + add `AzureOpenAIProvider` and `BedrockProvider`, plus OpenAI Realtime support in `LiveVoiceSessionService`.
4. **OTel-Compatible Usage + Double-Entry AI Credit Ledger:** Expand `ai_usage_logs` with OTel `gen_ai.*` + cached/reasoning/image/request_id/pricing_version/actual-vs-estimated fields, and introduce `ai_credit_wallets`, `ai_credit_ledger`, `ai_credit_packages`, `ai_credit_rates`, and atomic `CreditReservationService`.
5. **Streaming & UX Upgrade:** True token-level streaming on tool-capable hops (buffering tool-call deltas while streaming text deltas), safe React Markdown/table/action-link renderer, and Tenant Store AI Settings panel.
6. **OVH VPS Scale Readiness:** Redis cache/queue + dedicated `php-fpm-ai` pool (`/api/ai/`) as documented in `docs/ai-copilot/09-ai-cost-capacity-analysis.md`.

---

## 21. Implementation Roadmap (9 Phases)

*(Detailed per-phase technical breakdown is in [STOCKMATE_AI_IMPLEMENTATION_ROADMAP.md](file:///Users/macminim4/Projects/StockMate/STOCKMATE_AI_IMPLEMENTATION_ROADMAP.md).)*
1. **Phase 1:** System Knowledge & Complete Software Guide (`ModuleKnowledgeRegistry`, EN/BN help KB, `get_software_guide` tool, UI deep links)
2. **Phase 2:** Unified AI Tool Registry & Secure Business Context (Risk tiers, audit trail, outbound PII redaction, core service/quota delegation in `ConfirmationManager`, `CustomerInsightsTool` store scope)
3. **Phase 3:** Reports & Business Intelligence (Branch comparison, staff performance, payment/bank summaries, anomaly detection, Custom Report Builder fixes)
4. **Phase 4:** Product, Inventory, Sales & Purchase Actions (Invoice/return/quotation/hold read tools, product edit/adjustment/due-collection/purchase-receive confirmation workflows)
5. **Phase 5:** Accounting, Finance, Warehouse & Staff Operations (`SupplierLedgerService` integration, expense/recurring-expense drafts, stock transfer proposals, role/approval/subscription/settings tools)
6. **Phase 6:** Universal Provider & Model Routing (Azure OpenAI, AWS Bedrock, Embeddings, Vision, Anthropic JSON mode, true streaming with tools)
7. **Phase 7:** Token Metering, Customer Credits & Profit Analytics (OTel GenAI schema, immutable credit ledger, reservation/settlement/refund, packages & gross margin dashboard)
8. **Phase 8:** Voice AI Integration & Business Actions (Fix `ConnectionException` `TypeError`, expand Live Voice tools beyond `general_assistant`, AudioWorklet, OpenAI Realtime option, mid-session budget/slot cleanup)
9. **Phase 9:** Advanced Intelligence, Proactive Alerts & Recommendations (Anomaly/stockout/expiry/due alerts integrated with `NotificationService`, smart reorder & pricing insights)

---

## 22. Dependencies and Risks

- **External API Keys & Pricing Drift:** Live Gemini, OpenAI, Anthropic, Groq, Azure, and Bedrock integrations require valid credentials and accurate `ai_models` pricing sync (`pricing_version`).
- **Infrastructure Bottleneck:** Running 100 concurrent SSE users on an OVH `4 vCPU / 8 GB RAM` VPS without Redis + separate `php-fpm-ai` pool will starve POS checkout (`/api/sales`).
- **Platform Domain Boundaries:** StockMate lacks native Double-Entry Accounting/Bank Accounts, HR Attendance/Payroll, and Lot/Batch Expiry—AI must never fabricate these and must clearly state scope limits.
- **Uncommitted Branch State:** `feature/stockmate-ai-copilot` carries 134+ pre-existing modified tracked files alongside untracked AI files; careful commit/merge hygiene is mandatory before deployment.

---

## 23. Estimated Development Complexity

| Scope | Estimate | Rationale |
|---|---|---|
| **Phases 1–3 (Knowledge + Tool Hardening + BI)** | **Medium** | Reuses existing `ToolRegistry`, `AgentRegistry`, and reporting services. |
| **Phases 4–5 (Transactional Actions & Operations)** | **High** | Requires strict mapping to core Repositories, `StockMovementService`, `PurchasePaymentService`, `LifecycleOrchestratorService`, and `SubscriptionQuotaService` with full RBAC & maker-checker testing. |
| **Phases 6–7 (Providers + OTel Metering + Credit Ledger)** | **High** | New immutable ledger tables, concurrency-safe reservation/settlement, Stripe/gateway credit package checkout integration, and Bedrock/Azure adapters. |
| **Phase 8 (Voice Hardening + Expanded Live Tools)** | **Medium** | Targeted bug fixes, AudioWorklet migration, and tool expansion. |
| **Phase 9 (Proactive Alerts & Recommendations)** | **Medium** | Builds on `NotificationService`, scheduled jobs, and BI tools. |

---

## 24. Final Recommendations

1. **Fix Immediate Production Safety Bugs First:** Patch the 3 Voice `ConnectionException` `TypeError` bugs, remove `Ai/` secret file from the working directory, route `ConfirmationManager` through `ProductRepository`/`PurchaseRepository` + `SubscriptionQuotaService`, and fix `CustomerInsightsTool` + `PurchaseAndSupplierTool`.
2. **Ship System Guide & Unified Tool Registry Next (Phases 1–2):** Gives immediate 100% module guidance value in EN & BN with zero write risk.
3. **Implement Credit Ledger Before Public Monetization (Phase 7):** Do not bill customers for AI credits using `AiUsageLog::estimated_cost_usd` alone; build an atomic reservation-and-settlement credit ledger separated from actual provider costs.
4. **Upgrade UI Rendering & Store AI Settings:** Add safe Markdown/table rendering, fix `AbortError` closure loss, and expose `/api/ai/store-settings` in React.
5. **Run Real-Provider & 100-User Staging Load QA:** Before production release, validate real provider calls (including STT/TTS) and Redis + `php-fpm-ai` concurrency on OVH staging.
