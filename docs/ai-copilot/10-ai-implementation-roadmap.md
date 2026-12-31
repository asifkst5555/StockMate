# 10 — AI Implementation Roadmap, File Proposal, Schema & Rollback Plan

> **Current Status:** Phases 0–3 Complete. **STOPPED AT PHASE 4 APPROVAL CHECKPOINT.**
> No application source files, migrations, composer/npm dependencies, or `.env` configs have been modified.

---

## 1. Phase-by-Phase Execution Plan (Phases 0–15)

| Phase | Scope | Key Deliverables / Gate |
| :--- | :--- | :--- |
| **Phase 0–3 (Done)** | Git safety audit, 3 reference repo audits, StockMate baseline audit, full architecture & planning docs | `docs/ai-copilot/01..12.md` |
| **Phase 4 (Current Gate)** | **User Approval Checkpoint** | Explicit approval of architecture, DB schema, packages, and file plan |
| **Phase 5** | AI Provider Infrastructure | `AIProviderInterface`, `OpenAIProvider`, `GeminiProvider`, `AnthropicProvider`, `OpenAICompatibleProvider`, `StubAIProvider`, `AIProviderManager`, `AIRequestRouter`, `AIFallbackManager`, `AIUsageTracker`, encrypted DB migrations + unit tests |
| **Phase 6** | Super Admin AI Control Center | `routes/sadmin.php` AI endpoints, `Sadmin/AI/*` controllers, React `/admin/ai/*` pages, masked secret rotation, connection test, routing, prompts, budgets, usage analytics |
| **Phase 7** | Animated StockMate AI Copilot UI | React `CopilotWidget` (adapted from `surma-agro` Lottie + CSS float/glow/bubble + `MasterLayout` integration + optional POS header toggle), SSE `ReadableStream` client, copy/regenerate/stop/feedback, mobile `visualViewport`, `prefers-reduced-motion` |
| **Phase 8** | Business-Aware AI Tools (Read-Only) | `ToolRegistry`, `ToolArgumentValidator`, deterministic tools wired to `ProfitCalculationService`, `UniversalReportService`, `SalesReportQueryService`, `StockMovementService`, `CashDrawerShiftService`, `Expense`, `Customer`, `Purchase` |
| **Phase 9** | AI Agents & Safe Actions | `AgentRegistry` (8 agents), `ai_action_proposals` confirmation workflow (`propose_product_draft`, `propose_purchase_draft`), audit logging |
| **Phase 10** | AI Memory & Executive Reporting | `ConversationMemoryService`, `SummarizeAIConversationJob`, conversation search/retention, `ai_store_settings` custom instructions, narrative report summaries |
| **Phase 11** | Voice AI (Bangla & English) | `VoiceProviderInterface`, OpenAI/Groq Whisper STT, Google Cloud / OpenAI TTS, React mic recorder, turn-based live voice & barge-in interruption |
| **Phase 12** | Subscription, SaaS Modules & Budgets | Seed `ai_copilot` / `ai_actions` / `ai_voice` in `SaasModule` & `SaasFeature`, `PlanFeatureService` integration, `AIBudgetGuard` (global/store/user/daily/monthly), alerts |
| **Phase 13** | Security & Performance Hardening | `PromptSanitizer`, `RedactionService`, `OutputValidator`, SSRF validator, rate limiters, circuit breaker, isolated queue config |
| **Phase 14** | Full QA & Regression Testing | Full PHPUnit suite (`142+` existing Feature + `18+` Unit + new AI tests), Jest frontend tests, Bangla/English & mobile viewport QA, load check |
| **Phase 15** | Documentation & Deployment Prep | Final admin/env/deployment/rollback runbooks in `docs/ai-copilot/`, OVH VPS PHP-FPM/Nginx SSE & Supervisor config guide |

---

## 2. Proposed New Folder & File Structure (Exact Proposal)

### 2.1 New Backend Files (`app/`)
```text
app/
├── Http/
│   ├── Controllers/
│   │   ├── AI/
│   │   │   ├── CopilotConversationController.php
│   │   │   ├── CopilotActionController.php
│   │   │   └── VoiceController.php
│   │   └── Sadmin/AI/
│   │       ├── AiDashboardController.php
│   │       ├── AiProviderController.php
│   │       ├── AiModelController.php
│   │       ├── AiRoutingController.php
│   │       ├── AiPromptController.php
│   │       ├── AiAgentToolController.php
│   │       ├── AiBudgetController.php
│   │       └── AiLogController.php
│   ├── Requests/AI/
│   │   ├── SendCopilotMessageRequest.php
│   │   ├── ConfirmAIActionRequest.php
│   │   ├── TranscribeVoiceRequest.php
│   │   ├── SynthesizeVoiceRequest.php
│   │   └── Sadmin/ (Provider, Model, Routing, Budget FormRequests)
│   └── Resources/AI/
│       ├── AiProviderResource.php (strict secret masking)
│       └── AiConversationResource.php
├── Jobs/AI/
│   ├── SummarizeAIConversationJob.php
│   └── PurgeExpiredAIConversationsJob.php
├── Models/AI/
│   ├── AiProvider.php
│   ├── AiModel.php
│   ├── AiFeatureRoute.php
│   ├── AiPromptTemplate.php
│   ├── AiAgentConfig.php
│   ├── AiStoreSetting.php
│   ├── AiConversation.php
│   ├── AiMessage.php
│   ├── AiActionProposal.php
│   ├── AiUsageLog.php
│   ├── AiBudgetRule.php
│   └── AiErrorLog.php
└── Services/AI/
    ├── Contracts/
    │   ├── AIProviderInterface.php
    │   ├── AIToolInterface.php
    │   ├── STTProviderInterface.php
    │   └── TTSProviderInterface.php
    ├── DTO/
    │   ├── AICopilotContext.php
    │   ├── AIRequestDTO.php
    │   ├── AIResponseDTO.php
    │   └── ToolResultDTO.php
    ├── Providers/
    │   ├── AIProviderManager.php
    │   ├── AIRequestRouter.php
    │   ├── AIFallbackManager.php
    │   ├── OpenAIProvider.php
    │   ├── GeminiProvider.php
    │   ├── AnthropicProvider.php
    │   ├── OpenAICompatibleProvider.php
    │   └── StubAIProvider.php
    ├── Orchestration/
    │   ├── AICopilotOrchestrator.php
    │   └── StreamingResponseHandler.php
    ├── Agents/
    │   ├── AgentRegistry.php
    │   └── BaseDomainAgent.php
    ├── Tools/
    │   ├── ToolRegistry.php
    │   ├── ToolArgumentValidator.php
    │   ├── ConfirmationManager.php
    │   ├── Sales/ (GetSalesSummaryTool, CompareSalesPeriodsTool, GetTopSellingProductsTool, GetSalesTrendsTool, GetPosShiftSummaryTool)
    │   ├── Inventory/ (GetCurrentStockTool, GetLowStockAlertsTool, GetStockMovementsTool, GetSlowMovingProductsTool, GetRestockRecommendationsTool, GetWarehouseValuationTool)
    │   ├── Products/ (SearchProductsTool, GetProductProfitabilityTool, ProposeProductDraftTool)
    │   ├── Purchases/ (GetPurchaseSummaryTool, GetPendingPurchasesTool, GetSupplierPerformanceTool, ProposePurchaseDraftTool)
    │   ├── Expenses/ (GetExpenseSummaryTool, GetRecurringExpensesTool, CompareExpensesTool)
    │   ├── Customers/ (GetCustomerInsightsTool, GetRepeatCustomersTool, GetCustomerPurchaseHistoryTool)
    │   └── Reports/ (GetProfitLossReportTool, GetBusinessPerformanceSummaryTool, PrepareReportPreviewTool)
    ├── Memory/
    │   └── ConversationMemoryService.php
    ├── Usage/
    │   ├── AIUsageTracker.php
    │   └── AIBudgetGuard.php
    ├── Voice/
    │   ├── VoiceService.php
    │   ├── VoiceProviderManager.php
    │   ├── OpenAIVoiceProvider.php
    │   ├── GroqWhisperProvider.php
    │   ├── GoogleCloudVoiceProvider.php
    │   └── StubVoiceProvider.php
    └── Security/
        ├── PromptSanitizer.php
        ├── RedactionService.php
        ├── OutputValidator.php
        └── UrlSafetyValidator.php
config/
└── ai.php
```

### 2.2 New Frontend Files (`resources/pos/src/`)
```text
resources/pos/src/
├── components/AI/
│   ├── CopilotWidget.jsx          # Floating animated launcher + speech bubble + drawer (adapted from surma-agro)
│   ├── CopilotLauncher.jsx        # Lottie robot + CSS float/glow + SVG fallback + reduced-motion
│   ├── CopilotDrawer.jsx          # Desktop popover / Mobile visualViewport sheet
│   ├── CopilotMessageList.jsx     # Safe message bubbles, markdown/tables, copy/regenerate/feedback
│   ├── CopilotActionCard.jsx      # Pending confirmation preview card (Confirm / Cancel)
│   ├── CopilotVoiceControls.jsx   # Mic recorder, Bangla/English selector, barge-in TTS playback
│   ├── CopilotHistorySidebar.jsx  # Conversation search, new chat, clear/delete
│   ├── StoreAiSettingsModal.jsx   # Store-level custom instructions & language preference
│   └── copilot.css                # StockMate Orange (#F97316) + Navy (#092B48) themed adaptation of surma-agro CSS
├── components/admin/ai/
│   ├── AiControlCenter.jsx        # Super Admin AI Management container & sub-tabs
│   ├── AiDashboardTab.jsx
│   ├── AiProvidersTab.jsx
│   ├── AiModelsTab.jsx
│   ├── AiRoutingTab.jsx
│   ├── AiPromptsAgentsTab.jsx
│   ├── AiVoiceSettingsTab.jsx
│   ├── AiBudgetsUsageTab.jsx
│   └── AiLogsSecurityTab.jsx
├── store/action/aiCopilotAction.js
├── store/reducers/aiCopilotReducer.js
└── assets/lottie/stockmate-copilot.json (lightweight vector Lottie JSON, cached locally — no external CDN dependency)
```

---

## 3. Exact Existing Files Needing Modification (Minimal Touch Footprint)

| Existing File | Exact Surgical Modification |
| :--- | :--- |
| `composer.json` / `package.json` | Add `lottie-web` (`^5.13.0`) in `package.json` (no heavy PHP SDKs required — Laravel `Http` / `guzzlehttp/guzzle` is already installed!). |
| `routes/api.php` | Add `Route::prefix('ai')->middleware(['check_subscription', 'active_role', 'plan_feature:ai_copilot'])->group(...)` for tenant Copilot & Voice endpoints. |
| `routes/sadmin.php` | Add `Route::prefix('ai')->group(...)` inside existing `role:superadmin` group for AI Management endpoints. |
| `app/Services/PlanFeatureService.php` | Register `ai_copilot`, `ai_actions`, `ai_voice` feature keys in `FEATURE_PERMISSION_MAP` (optional permissions like `use_ai_copilot`, `execute_ai_actions`, `manage_ai_store_settings`). |
| `app/Console/Kernel.php` | Schedule `ai:purge-expired` daily via existing `scheduleInProcess()` guarded by `RestoreOperationalGuard`. |
| `resources/pos/src/components/MasterLayout.js` | Mount lazy-loaded `<CopilotWidget />` when `allConfigData?.entitlements?.ai_copilot === true` (does NOT touch `PosMainPage.js` checkout flow). |
| `resources/pos/src/frontend/components/header/PosHeader.js` *(optional)* | Optional compact header icon button inside POS to open Copilot modal without floating overlap over product grid/cart. |
| `resources/pos/src/adminRoutes.js` & `resources/pos/src/config/asideConfig.js` | Add `AI Management` entries to `adminMenu` and lazy route `/admin/ai/*` in `adminRoutes.js`. |
| `resources/pos/src/constants/index.js` & `store/reducers/index.js` | Add AI API endpoints & reducer registration. |

---

## 4. Database Changes Proposal (New Additive Tables Only — Zero Existing Table Alterations)

All tenant tables follow StockMate's exact types: `tenant_id` (`string(191)` indexed, matching `stancl/tenancy` UUID), `user_id` (`unsignedBigInteger`), `store_id` (`unsignedBigInteger`).

1. **`ai_providers`** — `id`, `slug (unique)`, `name`, `driver`, `base_url`, `api_key_encrypted (text, nullable)`, `custom_headers_encrypted (text, nullable)`, `timeout_seconds (smallint)`, `max_retries (tinyint)`, `is_active (bool)`, `health_status (string)`, `last_tested_at (timestamp)`, `last_error (text, nullable)`, `timestamps`.
2. **`ai_models`** — `id`, `ai_provider_id (FK)`, `model_key`, `display_name`, `capabilities (json)`, `context_window (int)`, `max_output_tokens (int)`, `input_cost_per_1m (decimal 12,6)`, `output_cost_per_1m (decimal 12,6)`, `audio_input_cost_per_min (decimal 12,6)`, `audio_output_cost_per_1k_chars (decimal 12,6)`, `is_active (bool)`, `sort_order`, `timestamps`.
3. **`ai_feature_routes`** — `id`, `feature_key (unique)`, `primary_model_id (FK ai_models)`, `fallback_model_ids (json)`, `temperature (decimal 3,2)`, `max_tokens (int)`, `streaming_enabled (bool)`, `is_active (bool)`, `timestamps`.
4. **`ai_prompt_templates`** — `id`, `key`, `agent_key`, `version (int)`, `system_prompt (longText)`, `guardrails (json)`, `is_active (bool)`, `updated_by (FK users)`, `timestamps`.
5. **`ai_agent_configs`** — `id`, `agent_key (unique)`, `name`, `description`, `allowed_tools (json)`, `is_active (bool)`, `timestamps`.
6. **`ai_store_settings`** — `id`, `tenant_id (unique)`, `store_id (nullable FK stores)`, `custom_instructions (text, nullable)`, `preferred_language (string 10)`, `voice_auto_play (bool)`, `tone (string)`, `updated_by`, `timestamps`.
7. **`ai_conversations`** — `id`, `uuid (unique)`, `tenant_id (index)`, `store_id (nullable)`, `user_id (FK users)`, `title`, `agent_key`, `rolling_summary (text, nullable)`, `summary_through_message_id (nullable)`, `status (active|archived)`, `last_message_at`, `expires_at (nullable)`, `timestamps`.
8. **`ai_messages`** — `id`, `ai_conversation_id (FK cascade)`, `role (user|assistant|tool|system)`, `content (longText)`, `tool_calls (json, nullable)`, `tool_name (nullable)`, `metadata (json, nullable)`, `provider (nullable)`, `model (nullable)`, `tokens_in (int)`, `tokens_out (int)`, `latency_ms (int)`, `feedback (up|down|null)`, `feedback_note (nullable)`, `timestamps`.
9. **`ai_action_proposals`** — `id`, `uuid (unique)`, `tenant_id (index)`, `store_id (nullable)`, `user_id (FK users)`, `ai_conversation_id (FK)`, `tool_name`, `arguments_json (json)`, `preview_summary (json)`, `status (pending|confirmed|cancelled|expired|executed|failed)`, `result_json (json, nullable)`, `expires_at`, `confirmed_at (nullable)`, `executed_at (nullable)`, `timestamps`.
10. **`ai_usage_logs`** — `id`, `tenant_id (nullable index)`, `store_id (nullable)`, `user_id (nullable)`, `ai_conversation_id (nullable)`, `feature_key`, `agent_key (nullable)`, `provider`, `model`, `tokens_in (int)`, `tokens_out (int)`, `audio_seconds (decimal 10,2)`, `tts_chars (int)`, `duration_ms (int)`, `estimated_cost_usd (decimal 12,6)`, `status (success|fallback|error|budget_blocked)`, `fallback_used (bool)`, `error_code (nullable)`, `created_at`.
11. **`ai_budget_rules`** — `id`, `scope_type (global|plan|tenant|user)`, `scope_id (string, nullable)`, `monthly_budget_usd (decimal 12,2, nullable)`, `monthly_token_limit (bigint, nullable)`, `daily_request_limit (int, nullable)`, `daily_voice_minutes_limit (int, nullable)`, `alert_threshold_pct (tinyint default 80)`, `hard_stop (bool default true)`, `is_active (bool)`, `timestamps`.
12. **`ai_error_logs`** — `id`, `tenant_id (nullable)`, `user_id (nullable)`, `feature_key`, `provider`, `model`, `http_status (nullable)`, `error_code (nullable)`, `message (text)`, `trace_id`, `created_at`.

*(Plus 1 database seeder adding `ai_copilot` module & `ai_copilot` / `ai_actions` / `ai_voice` features into `saas_modules` and `saas_features`, and seeding default providers/models/agents without any API keys.)*

---

## 5. Rollback Strategy

1. **Instant Feature Kill-Switch (Zero Downtime):** Disable `ai_copilot` in Super Admin `Modules & Entitlements` (or set `AI_COPILOT_ENABLED=false` in `.env`). Launcher disappears and AI routes return `403` immediately while POS/inventory/sales continue unaffected.
2. **Code Rollback:** All AI backend code lives under isolated `AI/` namespaces and additive routes. Reverting the AI commits or disabling route registration restores pre-AI behavior cleanly.
3. **Database Rollback:** All 12 new `ai_*` tables are strictly additive with **zero** foreign-key mutations on existing POS/inventory/sales tables; `php artisan migrate:rollback --step=<n>` cleanly removes AI tables without touching core data.
