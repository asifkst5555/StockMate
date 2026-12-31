# STOCKMATE AI — PHASED IMPLEMENTATION ROADMAP

**Repository:** `/Users/macminim4/Projects/StockMate` (`feature/stockmate-ai-copilot`)  
**Audit Date:** 2026-12-31  
**Rule:** Audit-only roadmap. Implementation must reuse existing StockMate services/repositories and await explicit owner approval before any code or DB change.

---

## Phase 1: System Knowledge & Complete Software Guide
**Goal:** Enable StockMate AI to accurately explain every module, menu, setting, RBAC rule, subscription requirement, screen path, and troubleshooting workflow in English and Bangla without inventing features.

- **Existing Reusable Components:**
  - `resources/pos/src/config/asideConfig.js`, `routes.js`, `adminRoutes.js` (canonical route/menu/permission definitions)
  - `app/Services/Rbac/RoleTemplateRegistry.php`, `app/Services/PlanFeatureService.php`, `app/Services/Saas/ModuleRegistryService.php`
  - `app/Services/AI/Orchestration/AICopilotOrchestrator.php`, `AgentRegistry.php`, `ToolRegistry.php`
  - `resources/pos/src/components/AI/CopilotDrawer.jsx` (passes `current_path` & `page_title`)
- **Missing Components:**
  - `App\Services\AI\Knowledge\ModuleKnowledgeRegistry` (structured EN/BN metadata for all 24 modules, workflows, settings keys, RBAC requirements, troubleshooting FAQs, and deep links).
  - `GetSoftwareGuideTool` (`get_software_guide`, `read_only`), optional `system_guide` specialist agent (or merged into `general_assistant`), and safe Markdown + clickable in-app route card renderer in `CopilotDrawer.jsx`.
- **Backend Changes Required:**
  - Create `ModuleKnowledgeRegistry` and `GetSoftwareGuideTool`; register in `AppServiceProvider.php` (`ToolRegistry` singleton); filter returned navigation links by user's `hasPermissionTo()` and `PlanFeatureService::hasFeature()`.
  - Update `AICopilotOrchestrator::buildSystemPrompt()` to map `current_path` to the active module ID, permissions context, and explicit "no fabricated features" guardrail.
- **Frontend Changes Required:**
  - Add safe Markdown/table/link renderer in `CopilotDrawer.jsx` (whitelisting only internal `/user/*` links via React Router `navigate()`—no `javascript:` or arbitrary external links).
  - Expand `getContextSuggestions(pathname)` to cover warehouses, transfers, adjustments, quotations, suppliers, customers, recurring expenses, reports, import wizard, settings, and subscription portal.
- **Database Changes Required:** None required for v1 static/config-backed knowledge registry (optional future `ai_knowledge_articles` table if Super Admin editable help docs are desired).
- **Security Requirements:**
  - Never expose Super Admin routes (`/admin/*`), Super Admin settings, or features disabled/unauthorized for the tenant user as executable actions; explain upgrade/permission requirements safely.
- **Testing Requirements:**
  - PHPUnit feature tests verifying EN/BN guide retrieval, route-to-module resolution, and exclusion of Super Admin internals for tenant users.
  - Jest tests verifying safe rendering of Markdown tables and internal `/user/*` navigation buttons without XSS.
- **Dependencies:** None (purely additive).
- **Complexity Estimate:** **Low–Medium**.
- **Acceptance Criteria:** Asking "How do I create a purchase return?", "Why can't my cashier see cost?", or "স্টক অ্যাডজাস্টমেন্ট কীভাবে করবো?" returns accurate StockMate-specific steps, required permissions, and clickable navigation links in EN/BN.

---

## Phase 2: Unified AI Tool Registry & Secure Business Context
**Goal:** Harden the existing tool framework with risk classification, full audit trails, outbound PII redaction, core service/quota enforcement on drafts, and missing branch scoping.

- **Existing Reusable Components:**
  - `app/Services/AI/Contracts/AIToolInterface.php`, `ToolRegistry.php`, `ToolArgumentValidator.php`
  - `app/Services/AI/Agents/ConfirmationManager.php`, `app/Services/AI/Security/RedactionService.php`, `PromptSanitizer.php`
  - `app/Services/Subscription/SubscriptionQuotaService.php`, `app/Repositories/ProductRepository.php`, `PurchaseRepository.php`
- **Missing Components:**
  - Risk tier metadata on `AIToolInterface` (`read_only`, `safe_draft`, `confirmation_required`, `high_risk`), `AiToolAuditLog` (or `ai_tool_executions` audit logging), outbound PII redactor before LLM calls, and `AbortError` closure fix + `/api/ai/store-settings` UI.
- **Backend Changes Required:**
  - Extend `AIToolInterface` with `riskLevel(): string` and `moduleKey(): string`.
  - Refactor `ConfirmationManager::executeProductDraft()` and `executePurchaseDraft()` to use `ProductRepository` / `PurchaseRepository` and enforce `SubscriptionQuotaService::assertCanCreateProduct()` (and validate `unit_id` ownership).
  - Fix `CustomerInsightsTool` to enforce `ToolArgumentValidator::resolveWarehouseScope()` / `authorizedStoreIds` on `sales` joins.
  - Apply `RedactionService` + structural XML/JSON boundaries on untrusted DB strings and user inputs before LLM calls; tighten `PromptSanitizer` handling when `detectInjectionAttempt()` triggers.
  - Fix `AICopilotOrchestrator` hop-0 pseudo-streaming (stream text deltas while buffering tool-call deltas).
- **Frontend Changes Required:**
  - Fix `CopilotDrawer.jsx` `AbortError` `streamingText` ref bug (`streamingTextRef`).
  - Add Store AI Settings modal/drawer tab wired to `GET/PUT /api/ai/store-settings` (gated by `ai_custom_instructions` for custom prompt instructions).
- **Database Changes Required:** Optional `ai_tool_audit_logs` table (or columns on `ai_usage_logs` / `lifecycle_audit_logs` for tool execution audit).
- **Security Requirements:**
  - Zero raw `DB::table` writes bypassing `SubscriptionQuotaService` or `Multitenantable` models; strict `RedactionService` coverage on outbound payloads.
- **Testing Requirements:**
  - PHPUnit tests verifying product draft confirmation fails with `403`/`422` when product quota is reached, `CustomerInsightsTool` respects branch store assignment, and outbound secrets/PII are masked.
- **Dependencies:** Phase 1 optional; independent core hardening.
- **Complexity Estimate:** **Medium**.
- **Acceptance Criteria:** All 14 existing tools pass risk classification, audit logging, store-scope isolation, quota enforcement, and true streaming without breaking Phase 5–14 regressions.

---

## Phase 3: Reports & Business Intelligence
**Goal:** Expand deterministic BI coverage to branch comparisons, staff performance, payment/cash summaries, anomaly detection, and scheduled/custom report execution.

- **Existing Reusable Components:**
  - `ProfitCalculationService`, `SalesReportQueryService`, `PaymentReportQueryService`, `WarehouseInventoryValuationService`, `UniversalReportService`, `CustomReportQueryService`, `ReportTemplateService`
- **Missing Components:**
  - `GetBranchComparisonTool`, `GetStaffPerformanceTool`, `GetPaymentSummaryTool`, `DetectBusinessAnomaliesTool`, `RunSavedReportTool`.
  - Fixes to `CustomReportQueryService` (`store_id` scoping across all modules, `calculated_metrics` for `products`/`inventory_stock`/`customers`/`suppliers`, `pos_registers` date column handling) and `ReportScheduleService` recipient delivery.
- **Backend Changes Required:**
  - Build the 5 new read-only tools wrapping `SalesReportQueryService`, `PaymentReportQueryService`, `ProfitCalculationService`, and `CustomReportQueryService`.
  - Compute deterministic anomalies (e.g., sudden sales drop vs 7-day average, margin erosion/negative margin SKUs, spike in returns/voids, cash variance spikes).
  - Add tools to `report_agent`, `sales_analyst`, `general_assistant` in `AgentRegistry`.
- **Frontend Changes Required:**
  - Render formatted BI tables and optional "Open Full Report" / "Export PDF/XLSX" action links in `CopilotDrawer.jsx`.
- **Database Changes Required:** None for read tools (report tables already exist).
- **Security Requirements:**
  - Enforce `view_sales_reports`, `view_profit_loss_reports`, `view_cost_margin_reports`, `view_all_pos_shifts`, and `Product::canViewProductCost($user)` per metric. Never expose another branch's KPIs to store-restricted staff.
- **Testing Requirements:**
  - MySQL strict-mode + SQLite tests verifying exact parity between AI tool outputs and `ReportAPIController` / `ProfitCalculationService` / `PaymentReportQueryService`.
- **Dependencies:** Phase 2 (`ToolRegistry` v2 + RBAC hardening).
- **Complexity Estimate:** **Medium**.
- **Acceptance Criteria:** Copilot answers branch-vs-branch revenue, cashier shift/sales totals, payment method split, and margin anomalies using 100% deterministic service calculations.

---

## Phase 4: Product, Inventory, Sales & Purchase Actions
**Goal:** Enable end-to-end operational assistance across Catalog, Inventory, POS/Sales, and Purchasing using confirmation-gated workflows that strictly preserve core business rules.

- **Existing Reusable Components:**
  - `ProductAPIController` / `ProductRepository` / `VariableProductService` / `BarcodeService`
  - `AdjustmentRepository`, `SaleRepository`, `SalesPaymentRepository`, `SaleReturnRepository`, `QuotationRepository`, `HoldRepository`, `PurchaseRepository`, `PurchaseReturnRepository`, `SaleIdempotencyService`, `LifecycleOrchestratorService`
- **Missing Components:**
  - Read tools: `SearchSalesAndInvoicesTool`, `GetQuotationsAndHoldsTool`, `GetProductExpiryAndBatchTool` (using `products.expiry_date` & `InventoryCostLayer`).
  - Confirmation tools & `ConfirmationManager` handlers: `ProposeProductUpdateTool`, `ProposeStockAdjustmentTool`, `ProposeQuotationDraftTool`, `ProposePurchaseReceiveTool`, `ProposeDueCollectionTool`, `ProposeReturnDraftTool`.
- **Backend Changes Required:**
  - Every `ConfirmationManager` handler delegates to the corresponding Repository/Service inside `DB::transaction` with `Idempotency-Key` generation, 1:1 unit parity checks, FIFO costing (`InventoryCostingService`), and `CheckSubscription` `READ_ONLY` blocking.
  - High-risk operations (`propose_stock_adjustment`, `propose_due_collection`, `propose_return_draft`) tagged `high_risk` with mandatory itemized diff summary and supervisor approval check (`ApprovalWorkflowService`) if configured.
- **Frontend Changes Required:**
  - Upgrade `CopilotDrawer.jsx` confirmation cards to display structured line-item tables, risk badges (`Draft` vs `High-Risk Confirmation`), expiry countdowns, and post-execution deep links (`/user/sales/detail/:id`, `/user/products/detail/:id`).
- **Database Changes Required:** Add `risk_level` and `idempotency_key` columns to `ai_action_proposals`.
- **Security Requirements:**
  - Re-verify permissions, active store/warehouse scope, `plan_feature:*`, and `READ_ONLY` subscription state at BOTH proposal creation and `confirm()` execution; prevent POS bypass or negative stock.
- **Testing Requirements:**
  - Feature tests verifying FIFO layer updates, stock ledger parity, idempotent replay blocking (`409`), cross-tenant denial (`403`), and maker-checker approval triggers.
- **Dependencies:** Phase 2 & Core Repositories.
- **Complexity Estimate:** **High**.
- **Acceptance Criteria:** Users can look up any invoice/quote/hold/expiry item and safely confirm product updates, stock adjustments, quotations, PO receiving, or due collections with zero divergence from UI/API workflows.

---

## Phase 5: Accounting, Finance, Warehouse & Staff Operations
**Goal:** Complete functional coverage across Expenses, Recurring Expenses, Supplier Ledger (Option B+), Transfers, Staff/Approvals, and Tenant Subscription/Settings.

- **Existing Reusable Components:**
  - `PurchaseAndSupplierTool` (needs alignment with `SupplierLedgerService` & `PurchasePaymentService`)
  - `ExpenseRepository`, `RecurringExpenseService`, `TransferRepository`, `CashDrawerShiftService`, `ApprovalWorkflowService`, `PlanFeatureService`, `SubscriptionQuotaService`, `Setting`
- **Missing Components:**
  - Read tools: `GetSupplierLedgerTool` (`SupplierLedgerService`), `ListWarehousesTool`, `GetPendingApprovalsTool`, `GetStaffRolesSummaryTool`, `GetTenantSubscriptionStatusTool`, `GetStoreSettingsSummaryTool`.
  - Confirmation tools: `ProposeExpenseDraftTool`, `ProposeRecurringExpenseTool`, `ProposeStockTransferTool`, `ProposeSupplierPaymentTool`, `ProposeCashInOutTool`.
- **Backend Changes Required:**
  - Fix `PurchaseAndSupplierTool` to source dues from `SupplierLedgerService` instead of raw `purchases` subtraction.
  - Implement confirmation handlers using `ExpenseRepository`, `RecurringExpenseService`, `TransferRepository` (locking both warehouses deterministically), `PurchasePaymentService` (with `Idempotency-Key`), and `CashDrawerShiftService`.
  - Ensure `GetTenantSubscriptionStatusTool` and `GetStoreSettingsSummaryTool` redact all `TENANT_SECRET_KEYS` and never read `sadmin_settings` or `ai_providers`.
- **Frontend Changes Required:**
  - Render subscription quota progress bars or upgrade links in chat responses; add `allowed_tools` multi-select editor in `AiAgentModal` (`AiControlCenter.jsx`).
- **Database Changes Required:** None (uses `ai_action_proposals` + existing business tables).
- **Security Requirements:**
  - Strict separation of tenant vs Super Admin data; employee privacy (never expose password hashes, tokens, or other users' private chats); `approve_shift_reconciliation` / `manage_purchase` / `create_transfers` permission gates.
- **Testing Requirements:**
  - Tests verifying `SupplierLedgerService` parity, transfer reversal safety, secret redaction in settings summaries, and blocked Super Admin leakage.
- **Dependencies:** Phase 2 & Phase 4 (`risk_level` / `idempotency_key` on `ai_action_proposals`).
- **Complexity Estimate:** **High**.
- **Acceptance Criteria:** AI handles Option B+ supplier balances/payments, expenses & recurring schedules, inter-warehouse transfers, pending approvals, and subscription quota inquiries accurately.

---

## 6. Phase 6: Universal Provider & Model Routing
**Goal:** Achieve full universal provider compatibility, capability-aware routing, true streaming with tools, embeddings, and multimodal vision inputs.

- **Existing Reusable Components:**
  - `AIProviderInterface`, `AIProviderManager`, `AIRequestRouter`, `AIFallbackManager`, `OpenAIProvider`, `GeminiProvider`, `AnthropicProvider`, `OpenAICompatibleProvider`
- **Missing Components:**
  - `AzureOpenAIProvider` (`api-key` header, `api-version`, deployment URLs) and `BedrockProvider` (AWS SigV4 + Converse API).
  - `EmbeddingProviderInterface` (and vector storage/retrieval for future RAG if needed) + Vision attachment handling in `AIRequestDTO` and providers.
  - `AnthropicProvider` structured JSON output enforcement; `AiModelModal` audio/cached pricing inputs.
- **Backend Changes Required:**
  - Refactor `AICopilotOrchestrator` + `AIFallbackManager` so streaming requests stream text deltas immediately even when tools are attached, buffering only tool-call JSON fragments and suppressing fallback stream corruption if partial output was already sent (buffer/rollback marker or deterministic fallback framing).
  - Enforce capability matching (`tools`, `streaming`, `json_mode`, `vision`, `embeddings`) in `AIRequestRouter` and `AiRoutingController` validation.
- **Frontend Changes Required:**
  - Add Azure & Bedrock driver options in `AiModals.jsx`; expose `audio_input_cost_per_min`, `audio_output_cost_per_1k_chars`, `cached_input_cost_per_1m`, and multi-fallback ordering in `AiRoutingTab.jsx`; optional image upload button in `CopilotDrawer.jsx` for vision-capable models (e.g., invoice/receipt/product photo scan).
- **Database Changes Required:** Add driver metadata / `auth_config_encrypted` (for AWS region/IAM or Azure deployment/api-version) on `ai_providers`; add `cached_input_cost_per_1m`, `reasoning_cost_per_1m`, `image_cost_per_unit`, `pricing_version` on `ai_models`.
- **Security Requirements:**
  - SSRF checks via `UrlSafetyValidator` on Azure endpoints; encrypt AWS/Azure credentials at rest with `SadminSetting::encryptSecret` and mask in `AiProviderResource`; strict image MIME/size validation.
- **Testing Requirements:**
  - Unit & HTTP-faked contract tests for Azure OpenAI, AWS Bedrock, Anthropic tool+JSON mode, embeddings, vision, and true tool-hop streaming.
- **Dependencies:** Existing provider layer.
- **Complexity Estimate:** **High**.
- **Acceptance Criteria:** Super Admin can configure Gemini, OpenAI, Anthropic, DeepSeek, Groq, Azure OpenAI, AWS Bedrock, or custom OpenAI-compatible gateways with accurate capability routing and zero secret leakage.

---

## Phase 7: Token Metering, Customer Credits & Profit Analytics
**Goal:** Separate actual provider cost from customer AI credits and revenue using an OpenTelemetry-aligned metering schema and an immutable credit ledger.

- **Existing Reusable Components:**
  - `AiUsageLog`, `AiBudgetRule`, `AIUsageTracker`, `AIBudgetGuard`, `AiBudgetsUsageTab.jsx`, `AiDashboardTab.jsx`
  - Existing payment gateways (`Stripe`, `PayPal`, `Razorpay`, `Paystack`, `PaymentIntent`, `PaymentWebhookEvent`)
- **Missing Components:**
  - OTel GenAI usage fields (`request_id`, `trace_id`, `cached_tokens`, `reasoning_tokens`, `image_count`, `provider_cost_usd`, `currency`, `exchange_rate`, `pricing_version`, `is_usage_estimated`).
  - Immutable Credit Ledger tables (`ai_credit_wallets`, `ai_credit_ledger`, `ai_credit_packages`, `ai_credit_rates`, `ai_credit_reservations`).
  - `CreditLedgerService` (`reserve` -> `settle` -> `refund`/`expire`), `CreditPackageCheckoutService`, and Super Admin Profit & Gross Margin Analytics API/UI.
- **Backend Changes Required:**
  - Capture `cached_tokens`, `reasoning_tokens`, and provider-reported usage across `OpenAIProvider`, `GeminiProvider` (`cachedContentTokenCount`, `thoughtsTokenCount`), `AnthropicProvider` (`cache_read_input_tokens`, `cache_creation_input_tokens`), and `LiveVoiceSessionService`.
  - Implement atomic `reserveCredits()` before `AIFallbackManager::dispatch()` (with `Idempotency-Key` / `request_id`), `settleCredits()` on completion (including fallback model credit rate), and `refundReservation()` on failure/error.
  - Integrate monthly plan credit allowances on subscription renewal/activation, promotional grants, purchased top-up packs, credit expiry cron job, and Super Admin adjustments.
- **Frontend Changes Required:**
  - Tenant Copilot credit balance indicator & low-credit warning + top-up link (`SubscriptionPortal`).
  - Super Admin AI Control Center tabs/sections for Credit Packages, Credit Conversion Rates, Tenant Wallets/Adjustments, and Gross Margin / Profit Report (`Revenue - Provider Cost`).
- **Database Changes Required:**
  - Alter `ai_usage_logs` (additive OTel & actual-cost columns + unique `request_id`).
  - Create `ai_credit_wallets`, `ai_credit_ledger` (immutable: throw `\LogicException` on update/delete like `SaasEntitlementAuditLog`), `ai_credit_packages`, `ai_credit_rates`, `ai_credit_reservations`.
- **Security Requirements:**
  - `DB::transaction` + `lockForUpdate()` on wallet balance & reservation settlement; idempotent `request_id` prevents double-charge on retries; ledger rows strictly immutable; non-SuperAdmins never see raw provider costs or platform margins.
- **Testing Requirements:**
  - Concurrency/race tests on simultaneous requests near 0 credits, retry/fallback settlement tests, full refund on failed provider call, expiry batch tests, and margin calculation tests.
- **Dependencies:** Phase 6 (accurate model pricing & multi-provider usage extraction).
- **Complexity Estimate:** **High**.
- **Acceptance Criteria:** Every AI text, tool, image, and voice call maps 1:1 to a `request_id`, reconciles provider cost vs customer credits burned vs package/plan revenue, and guarantees zero silent negative balances or double deductions.

---

## Phase 8: Voice AI Integration & Business Actions
**Goal:** Make Bangla & English STT, TTS, and Live Voice reliable in production and capable of executing all authorized business tools.

- **Existing Reusable Components:**
  - `VoiceController`, `VoiceLiveController`, `VoiceService`, `VoiceProviderManager`, `LiveVoiceSessionService`, `GeminiVoiceProvider`, `OpenAIVoiceProvider`, `GroqWhisperVoiceProvider`, `GoogleCloudVoiceProvider`, `LiveVoiceClient.js`
- **Missing Components:**
  - Positional argument fix in 3 voice adapters (`ConnectionException` -> `AIProviderException` `previous: $e`).
  - Live Voice expanded toolset (beyond `general_assistant`), `AudioWorkletNode` mic pipeline, OpenAI Realtime adapter option, and server-side live session cost/credit metering (`tokens_in`/`tokens_out` + audio seconds).
- **Backend Changes Required:**
  - Fix `OpenAIVoiceProvider.php:52,81`, `GroqWhisperVoiceProvider.php:49`, `GoogleCloudVoiceProvider.php:50,94`.
  - Add GCP OAuth2 Service Account support OR clearly deprecate/warn on `GoogleCloudVoiceProvider` when only an AI Studio API key is set.
  - Allow `LiveVoiceSessionService` to expose all authorized read-only + confirmation-draft tools for the user (`ToolRegistry::schemasForContext($context)` filtered by safe voice-capable tools) and integrate `CreditLedgerService` mid-session/on-end.
- **Frontend Changes Required:**
  - Replace deprecated `ScriptProcessorNode` in `LiveVoiceClient.js` with `AudioWorkletNode` (with graceful fallback); improve live caption + proposal confirmation UX in Bangla & English.
- **Database Changes Required:** Optional `ai_voice_sessions` table (moving active session state out of volatile `Cache` for auditability).
- **Security Requirements:**
  - Ephemeral token only; per-tenant & global concurrency caps; `voice_live` tool execution rate limit decoupled from chat or sized for multi-tool voice turns; immediate audio buffer disposal.
- **Testing Requirements:**
  - Regression tests for `ConnectionException` handling across all voice providers, Bangla/English live tool calls (`get_profit_and_loss`, `get_warehouse_valuation`), and concurrent session limits.
- **Dependencies:** Phase 2 (`ToolRegistry` v2) & Phase 7 (`CreditLedgerService`).
- **Complexity Estimate:** **Medium**.
- **Acceptance Criteria:** Live Voice and STT/TTS operate reliably in EN & BN with real OpenAI/Groq/Gemini credentials, handle network timeouts via clean fallback without `TypeError`, and execute authorized business tools + confirmation drafts.

---

## Phase 9: Advanced Intelligence, Proactive Alerts & Recommendations
**Goal:** Turn StockMate AI from a reactive chat assistant into a proactive business copilot surfaced through notifications and dashboard insights.

- **Existing Reusable Components:**
  - `NotificationService`, `SystemNotification`, `DashboardAPIController`, `app/Console/Kernel.php`
  - Phase 3 BI tools + `InventoryHealthTool`, `ProfitLossTool`
- **Missing Components:**
  - Scheduled `ai:generate-proactive-insights` job (daily store digest, imminent stockout / `expiry_date` alerts, overdue receivables/payables, abnormal margin drops, recurring expense failures).
  - Proactive Copilot "Briefing / Alerts" drawer cards with 1-click deep-dive prompts or draft PO generation.
- **Backend Changes Required:**
  - Create opt-in per-tenant proactive analysis service respecting `ai_store_settings`, `PlanFeatureService`, and `CreditLedgerService` (or included in plan allowance), emitting `SystemNotification` records with `action_url` deep links.
- **Frontend Changes Required:**
  - Optional "Daily AI Briefing" badge/card in `CopilotDrawer.jsx` welcome screen and `Dashboard.js` (respecting `UserDashboardPreference`).
- **Database Changes Required:** `ai_proactive_insights` table (tenant-scoped, deduped by `insight_key` + `date`, dismiss/action status).
- **Security Requirements:**
  - Role-gated notifications (`required_permission` on `SystemNotification`, so cashiers never receive P&L/cost alerts); tenant isolation on background jobs.
- **Testing Requirements:**
  - Background job tests verifying RBAC-filtered notifications, credit/budget guard compliance, and zero cross-tenant leakage.
- **Dependencies:** Phases 2, 3, 5, and 7.
- **Complexity Estimate:** **Medium**.
- **Acceptance Criteria:** Entitled stores receive accurate, role-appropriate daily briefings, restock/expiry nudges, and anomaly alerts backed strictly by deterministic StockMate data.
