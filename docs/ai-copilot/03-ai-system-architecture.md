# 03 — StockMate AI Copilot System Architecture

> **Status:** Proposed Architecture (Phases 3–4 Approval Checkpoint).
> **Design Principles:** Modularity, Strict Tenant & RBAC Isolation, Deterministic Financial Grounding, Non-Blocking POS Safety, Multi-Provider Resilience, API-First Inference for OVH VPS (4 vCPU / 8 GB RAM / No GPU).

---

## 1. High-Level Architecture Diagram

```mermaid
flowchart TB
    subgraph Client["React 17 SPA (Laravel Mix)"]
        Launcher["Animated Copilot Launcher (MasterLayout / Safe POS Toggle)"]
        Drawer["Copilot Chat Window (SSE Stream + Voice Mic/Speaker + Action Confirm)"]
        SAdminUI["Super Admin AI Control Center (/admin/ai/*)"]
    end

    subgraph Edge["Laravel 10 API Edge (Sanctum + RBAC + Tenancy)"]
        MW["auth:sanctum -> verified -> active_user -> check_subscription -> active_role -> plan_feature:ai_copilot -> throttle"]
        ChatCtrl["AI/CopilotController (Session, Message, SSE Stream, Confirm, Feedback)"]
        VoiceCtrl["AI/VoiceController (STT Transcribe, TTS Synthesize)"]
        AdminCtrl["Sadmin/AI/* Controllers (Providers, Models, Routing, Budgets, Logs)"]
    end

    subgraph CoreAI["app/Services/AI/ Modular Core"]
        Orch["Orchestration/AICopilotOrchestrator"]
        Router["Providers/AIRequestRouter + AIFallbackManager"]
        Agents["Agents/AgentRegistry (Sales, Inventory, Product, Purchase, Expense, Customer, Report, General)"]
        Tools["Tools/ToolRegistry + ToolArgumentValidator + ConfirmationManager"]
        Memory["Memory/ConversationMemoryService (Summary + Retention)"]
        Usage["Usage/AIUsageTracker + AIBudgetGuard"]
        Sec["Security/PromptSanitizer + OutputValidator + RedactionService"]
        VoiceSvc["Voice/VoiceService (Whisper/STT + TTS Adapters)"]
    end

    subgraph StockMateServices["Existing Deterministic StockMate Services (Reused)"]
        ProfitSvc["ProfitCalculationService"]
        ReportSvc["UniversalReportService / SalesReportQueryService"]
        StockSvc["StockMovementService / WarehouseInventoryValuationService"]
        AuthSvc["UserAuthorizationService / EntitlementResolverService"]
        LifecycleSvc["Lifecycle / Product / Expense Services"]
    end

    subgraph Providers["External Inference Providers (HTTPS API)"]
        OpenAI["OpenAI / Azure OpenAI"]
        Gemini["Google Gemini"]
        Claude["Anthropic Claude"]
        Compat["OpenAI-Compatible (Groq, OpenRouter, DeepSeek, Ollama/vLLM)"]
    end

    Drawer -->|"HTTPS + Bearer"| MW
    SAdminUI -->|"role:superadmin"| AdminCtrl
    MW --> ChatCtrl
    MW --> VoiceCtrl
    ChatCtrl --> Orch
    VoiceCtrl --> VoiceSvc
    Orch --> Sec
    Orch --> Usage
    Orch --> Memory
    Orch --> Agents
    Agents --> Tools
    Tools --> StockMateServices
    Orch --> Router
    Router --> Providers
```

---

## 2. Core Architectural Layers

### 2.1 Tenant & Authorization Boundary (`Zero-Trust LLM`)
1. Every tenant AI request enters through StockMate's standard middleware pipeline:
   `auth:sanctum` -> `verified` -> `active_user` -> `check_subscription` -> `active_role` -> `plan_feature:ai_copilot` -> per-user/store AI rate limiter.
2. `AICopilotContext` (immutable DTO) is constructed **exclusively server-side** from `Auth::user()`, `Auth::user()->tenant_id`, `SubscriptionOwnershipResolver`, and `UserAuthorizationService::authorizedStoreIds()` / warehouse scopes.
3. **Invariant:** Model-generated tool arguments NEVER supply `tenant_id`, `store_id` outside authorized scope, `user_id`, or permission overrides. Every tool executes inside the authenticated user's exact Eloquent/RBAC context.
4. **POS Isolation:** Critical POS checkout (`POST /api/sales`), stock deductions (`StockMovementService`), and cash drawer operations (`CashDrawerShiftService`) have **zero** runtime dependency on AI availability.

### 2.2 Multi-Provider Abstraction (`app/Services/AI/Providers/`)
- `AIProviderInterface`:
  - `supportsStreaming(): bool`
  - `supportsTools(): bool`
  - `chat(AIRequest $request): AIResponse`
  - `stream(AIRequest $request, callable $onChunk): AIResponse`
  - `testConnection(AIModel $model): AIHealthResult`
- `AIProviderManager`: Resolves configured provider records from `ai_providers` (with encrypted `api_key`, `base_url`, `timeout_seconds`, `max_retries`, `extra_headers`).
- `AIRequestRouter`: Resolves target provider + model in priority order:
  1. Store-specific override (if permitted)
  2. Feature-specific route (`ai_feature_routes`, e.g., `copilot_chat`, `analytics_reasoning`, `report_summary`, `draft_generation`, `stt`, `tts`)
  3. Global default active provider/model (`ai_settings`)
- `AIFallbackManager`: Ordered fallback chain per feature (`priority 1 -> 2 -> 3`). Handles HTTP 429/5xx/timeouts with bounded retries, strips unsupported tool schemas on secondary fallback if configured (learned from `SettleANZ`), and opens a short-lived circuit breaker in cache when a provider repeatedly fails.
- `StubAIProvider`: Deterministic offline provider for PHPUnit feature tests and local dev without API keys (learned from `maccento`).

### 2.3 Orchestration & Grounded Tool Calling (`app/Services/AI/Orchestration/`)
1. **Pre-Flight Checks:**
   - Verify subscription entitlement (`ai_copilot`) and `CheckSubscription` access mode (note: in `READ_ONLY` mode, write/draft tools are blocked; read-only insights may optionally be allowed or gated by policy).
   - `AIBudgetGuard::assertWithinLimits()` checks global monthly budget, per-store monthly/daily quota, per-user daily limit, and feature quota.
   - `PromptSanitizer` validates length (`<= 4000` chars), strips control characters, and wraps user text cleanly.
2. **System Context Construction:**
   - Injects store currency, timezone, active store display name, user's allowed modules/permissions summary, optional store custom AI instructions, and rolled-up conversation summary + last `N` turns (`Memory`).
3. **Bounded Tool-Call Loop (Max 4–5 tool hops per turn):**
   - LLM receives **only** the JSON tool schemas permitted by the user's `hasPermissionTo()` and `plan_feature` entitlements (e.g., a cashier without `view_profit_loss_reports` never sees profit/margin tools!).
   - LLM selects a tool -> `ToolArgumentValidator` validates types/dates/IDs -> `ToolExecutor` invokes StockMate's deterministic services (`ProfitCalculationService`, `UniversalReportService`, etc.) -> returns structured JSON result -> LLM narrates the exact verified numbers.
   - **Write / Draft Separation:** Read-only tools execute immediately. Mutating/draft tools (e.g. `create_product_draft`, `create_purchase_draft`) generate a `PendingAIAction` record (`ai_action_proposals` table) with an explicit expiry (`15 min`) and return a structured confirmation card to the UI. Execution only proceeds after `POST /api/ai/actions/{uuid}/confirm` by the authorized user.
4. **Post-Flight Processing:**
   - `OutputValidator` strips any leaked `<think>` blocks, validates no raw SQL/secret patterns appear, and attaches deterministic data citations (`source_tool`, `period`, `store_name`).
   - `AIUsageTracker` writes an immutable `ai_usage_logs` record (`tokens_in`, `tokens_out`, `estimated_cost_usd`, `duration_ms`, `status`, `fallback_used`).

### 2.4 Streaming Architecture (SSE over Laravel + Nginx/PHP-FPM)
- Endpoint: `POST /api/ai/conversations/{uuid}/stream` returning `Symfony\Component\HttpFoundation\StreamedResponse` (`Content-Type: text/event-stream`, `Cache-Control: no-cache`, `X-Accel-Buffering: no`).
- Emits structured SSE events:
  - `event: status` (`{"phase":"analyzing"|"tool_call"|"generating","tool":"..."}`)
  - `event: delta` (`{"text":"..."}`)
  - `event: action_proposal` (`{"proposal_id":"...","summary":...}`)
  - `event: done` (`{"message_id":123,"usage":{...}}`)
  - `event: error` (`{"code":"...","message":"...","retryable":true}`)
- Frontend uses `fetch()` + `ReadableStream` (`TextDecoder`) with `AbortController` so the user can click **Stop Response** at any time (and `POST` supports `Authorization: Bearer <token>` seamlessly, unlike native `EventSource` which cannot send Bearer headers!).
- Graceful fallback to standard JSON `POST /api/ai/conversations/{uuid}/messages` if streaming is disabled or proxy-buffered.

### 2.5 Memory & Context Management (No Vector DB Overhead)
- **Why No Vector DB:** StockMate's business data is structured relational POS/inventory/accounting data (SQL queries via existing services are exact and real-time; vector embeddings of live stock levels or daily sales would be stale and inaccurate).
- **Conversation Memory:** Stored in `ai_conversations` + `ai_messages` strictly scoped by `(tenant_id, user_id)`. Long conversations (> 16 messages or > ~4,000 input tokens) trigger a queued background job (`SummarizeAIConversationJob`) that updates `ai_conversations.rolling_summary` so context stays compact and cheap.
- **Store Instructions:** Optional per-store preferences (`tone`, `language_preference`, `business_context_note`) stored in `ai_store_settings`.

---

## 3. SaaS Integration Blueprint

1. **Module & Feature Registration:**
   - Add `ai_copilot` module under `saas_modules` and granular `saas_features`:
     - `ai_copilot` (core chat & insights)
     - `ai_actions` (draft & confirmed workflow actions — depends on `ai_copilot`)
     - `ai_voice` (Bangla/English STT & TTS — depends on `ai_copilot`)
     - `ai_custom_instructions` (per-store AI instructions — depends on `ai_copilot`)
2. **Plan & Override Integration:** Managed natively through StockMate's existing `/admin/plans`, `/admin/modules`, `/admin/features`, and `/admin/tenant-entitlements` (`EntitlementResolverService`) PLUS dedicated AI budget/quota limits per plan/store.
3. **Graceful Deactivation:** Disabling `ai_copilot` on a plan or tenant immediately hides the launcher and returns `403` on AI endpoints while **preserving** all `ai_conversations`, `ai_messages`, and `ai_usage_logs` for audit and reactivation.

---

## 4. Animated StockMate AI Copilot UI Specification (Adapted from `surma-agro`)

### 4.1 Visual & Brand Adaptation
- **Primary Reference:** `surma-agro` (`chatbot.blade.php` + `chatbot.css` + `chatbot.js`), re-engineered as modular React 17 components inside `MasterLayout.js` (NOT blindly copied).
- **Theme Alignment (`stockmate-theme.css`):**
  - Header & Primary Accent: StockMate Navy (`#092B48`) header with StockMate Orange (`#F97316` / `#EA580C`) user bubbles, send button, focus rings, and soft orange/amber glow (`rgba(249, 115, 22, 0.35)`).
  - Surface & Typography: `#FFFFFF` panel surface, `#F8FAFC` message log background, `#17212B` text, `#E2E8F0` borders, and native `:lang(bn)` Bengali font stack.

### 4.2 Launcher & Animation Mechanics
- **Non-Blocking Root Container (`.sm-copilot-root`):** `position: fixed; right: calc(24px + env(safe-area-inset-right, 0px)); bottom: calc(24px + env(safe-area-inset-bottom, 0px)); z-index: 1045; pointer-events: none;` (interactive children `pointer-events: auto`).
- **Animated Icon (`CopilotLauncher.jsx`):**
  - Lazy-loaded `lottie-web` (`import('lottie-web')`) playing local vector `stockmate-copilot.json` inside `64×64px` (desktop) / `56×56px` (mobile) button, with inline crisp SVG fallback on load failure.
  - Smooth GPU-friendly CSS loops: `sm-copilot-float` (`translateY(0 -> -5px)` over `3.2s`) and subtle glow pulse (`drop-shadow` orange/navy aura over `4s`).
  - Hover `scale(1.05)`, active `scale(0.97)`, click bounce (`0.4s`).
  - **Resource Saving:** Pauses Lottie and timers when `document.hidden` is true (`visibilitychange`), and disables all transitions/animations under `@media (prefers-reduced-motion: reduce)`.
- **Contextual Speech Bubble (Optional / Dismissible):** Lightweight tooltip bubble (`"Need store insights?"`), auto-hidden once opened or dismissed per session so repeat POS/admin users aren't annoyed.
- **POS Screen Non-Interference:** Because `PosMainPage.js` renders outside `MasterLayout.js`, the floating launcher never overlaps the POS cart, numpad, or payment buttons. An optional compact trigger icon in `PosHeader.js` can open the Copilot drawer on demand without occupying corner screen space.

### 4.3 Chat Window & Interaction Capabilities
- **Open/Close Transitions:** Desktop (`390px` wide, `max-height: 640px` anchored above launcher) opens with `240ms cubic-bezier(0.16, 1, 0.3, 1)` `translateY(16px) scale(0.96) -> 0 / 1`. Mobile (`<= 640px`) opens as a full-screen slide-up sheet tracking `window.visualViewport` (`--sm-vv-height`, `--sm-vv-offset-top`) so the iOS/Android soft keyboard never hides the composer.
- **Header & Status:** Online/offline connectivity indicator (`navigator.onLine` + provider health), conversation switcher/history drawer, New Conversation button, Clear Confirmation inline bar, Minimize & Close (`Escape` / click-outside).
- **Conversation & Message Features:**
  - Streaming SSE token-by-token rendering + typing/tool-status pill (`"Checking today's sales..."`) + **Stop Response** (`AbortController`).
  - Per-message actions: **Copy**, **Regenerate**, **Thumbs Up / Down Feedback** (persisted to `ai_messages.feedback`), **Listen (TTS)** button.
  - Welcome card with **context-aware suggested prompts** tailored to current route (e.g., on `/user/sales` -> *"Summarize today's sales vs yesterday"*; on `/user/products` -> *"Which products are low on stock?"*).
  - Inline **Action Confirmation Card** (`Confirm` / `Cancel`) for safe draft actions.
  - Keyboard accessibility: `aria-expanded`, `aria-controls`, `role="log"`, `aria-live="polite"`, `Enter` submit / `Shift+Enter` newline, `16px` mobile input font size, `>= 44px` touch targets.
