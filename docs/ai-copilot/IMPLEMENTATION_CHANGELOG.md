# StockMate AI Copilot — Implementation Changelog

## Baseline (Pre-Phase 5)
- **Date:** 2026-12-30
- **Git Branch:** Created `feature/stockmate-ai-copilot` from `main` (`f237d9b`) preserving all 134 modified tracked files and existing untracked items.
- **Documentation Added:** 12 architecture documents + 4 continuous tracking documents under `docs/ai-copilot/`.

## Phase 5 — AI Provider Infrastructure
- Added `config/ai.php` with timeouts, retries, circuit breaker, memory retention, action TTL, rate limits, voice guardrails, and feature routing keys.
- Created migrations `2026_12_30_100001`–`100005` (`ai_providers`, `ai_models`, `ai_feature_routes`, `ai_usage_logs`, `ai_error_logs`).
- Implemented models (`AiProvider`, `AiModel`, `AiFeatureRoute`, `AiUsageLog`, `AiErrorLog`) reusing `SadminSetting::encryptSecret()` / `decryptSecretIfNeeded()`.
- Implemented `AIProviderInterface`, DTOs (`AIRequestDTO`, `AIResponseDTO`, `AIToolCallDTO`, `AIHealthResultDTO`, `AIRouteCandidateDTO`), `UrlSafetyValidator` (SSRF defense), `RedactionService`, 5 provider adapters (`OpenAIProvider`, `GeminiProvider`, `AnthropicProvider`, `OpenAICompatibleProvider`, `StubAIProvider`), `AIProviderManager`, `AIRequestRouter`, `AIFallbackManager`, `AIUsageTracker`, and `AiProviderDefaultsSeeder`.

## Phase 6 — Super Admin AI Control Center
- Created migrations `2026_12_30_100006`–`100008` (`ai_prompt_templates`, `ai_agent_configs`, `ai_budget_rules`) and models (`AiPromptTemplate`, `AiAgentConfig`, `AiBudgetRule`).
- Implemented `AiProviderResource` (masked API key secrets), `SaveAiProviderRequest`, `SaveAiModelRequest`, and 6 Super Admin controllers (`AiDashboardController`, `AiProviderController`, `AiModelController`, `AiRoutingController`, `AiPromptAgentController`, `AiBudgetUsageController`) under `routes/sadmin.php`.
- Built `resources/pos/src/components/admin/ai/AiControlCenter.jsx` + `aiAdminApi.js`, registered `/admin/ai/:tab?` in `adminRoutes.js` and `AI Management` in `asideConfig.js`.

## Phase 7 — Animated StockMate AI Copilot UI & SSE Backend
- Created migrations `2026_12_30_100009`–`100011` (`ai_conversations`, `ai_messages`, `ai_store_settings`) and models (`AiConversation`, `AiMessage`, `AiStoreSetting`).
- Implemented `AICopilotContext`, `PromptSanitizer`, `OutputValidator`, `AICopilotOrchestrator`, `CopilotConversationController` (CRUD, sync chat, SSE streaming, feedback, store AI settings), and `ai-chat` / `ai-voice` rate limiters in `RouteServiceProvider`.
- Built animated floating launcher & drawer UI (`CopilotWidget.jsx`, `CopilotLauncher.jsx`, `CopilotDrawer.jsx`, `copilot.css`, `stockmate-copilot.json` with `lottie-web@^5.13.0`), lazy-mounted in `MasterLayout.js` (leaving standalone `PosMainPage.js` untouched).

## Phase 8 — Deterministic Business Tool Integration
- Created `AIToolInterface`, `ToolResultDTO`, `ToolArgumentValidator`, `ToolRegistry` (registered as singleton in `AppServiceProvider`), and 12 deterministic domain tools (`SalesSummaryTool`, `TopProductsTool`, `InventoryHealthTool`, `StockMovementsTool`, `WarehouseValuationTool`, `ProductSearchAndMarginTool`, `ProfitLossTool`, `PurchaseAndSupplierTool`, `ExpenseSummaryTool`, `CustomerInsightsTool`, `CashDrawerShiftTool`, `BusinessOverviewTool`) reusing StockMate services (`ProfitCalculationService`, `WarehouseInventoryValuationService`, `CashDrawerReportService`, `RecurringExpenseService`).
- Wired bounded multi-hop tool execution into `AICopilotOrchestrator`.

## Phase 9 — Domain Agents & Safe Actions
- Created migration `2026_12_30_100012` (`ai_action_proposals`) and `AiActionProposal` model.
- Implemented `AgentRegistry` (8 domain agents + intent routing + DB config overrides), `ProposeProductDraftTool`, `ProposePurchaseDraftTool`, `ConfirmationManager` (transactional row locking, expiry, ownership, permission re-verification, replay protection), and `CopilotActionController` (`/api/ai/actions/*`).

## Phase 10 — Conversation Memory, Summarization & Retention
- Implemented `ConversationMemoryService` (token-budgeted recent window, rolling summarization, retention purge), `SummarizeAIConversationJob`, `PurgeExpiredAiDataCommand` (`ai:purge-expired`), and daily scheduler registration in `app/Console/Kernel.php`.

## Phase 11 — Bangla & English Voice AI
- Implemented `STTProviderInterface`, `TTSProviderInterface`, `StubVoiceProvider`, `OpenAIVoiceProvider`, `GroqWhisperVoiceProvider`, `GoogleCloudVoiceProvider`, `VoiceProviderManager`, `VoiceService`, and `VoiceController` (`/api/ai/voice/transcribe` & `/api/ai/voice/synthesize`).
- Enhanced `CopilotDrawer.jsx` with Bangla/English auto-detect mic input, auto-play spoken reply toggle, and audio barge-in stop handling.

## Phase 12 — SaaS Module, Plan & Budget Enforcement
- Updated `PlanFeatureService::FEATURE_PERMISSION_MAP` with `ai_copilot`, `ai_actions`, `ai_voice`, `ai_custom_instructions`.
- Created `AiSaasModulesSeeder` registering `ai_suite`, the 4 AI features, and `saas_feature_dependencies`.
- Implemented `AIBudgetGuard` (global kill switch, plan entitlements, global/plan/tenant/user USD & token/request/voice limits, 80% alert deduplication, preserving historical records when disabled) and integrated it into orchestrator & voice pipelines plus `ai_custom_instructions` gating in `CopilotConversationController`.

## Phase 13–15 — Security Hardening, QA & Deployment Docs
- Hardened `PromptSanitizer` against prompt-template injection markers (`<|im_start|>`, `<|system|>`) and updated `app/Exceptions/Handler.php` so `ThrottleRequestsException` returns proper HTTP `429` with rate-limit headers instead of `422`.
- Created full adversarial test coverage (`Phase13SecurityHardeningTest.php`), ran full regression comparisons, rebuilt Mix production assets, and authored `docs/ai-copilot/13-ai-deployment-and-operations-guide.md`.
