# 01 — Reference Project Audit & Comparison Report

> **Audit Basis:** Direct read-only source inspection of temporary clones in `/tmp/ref-audit/` (`maccento`, `SettleANZ`, `surma-agro`). No secrets or credentials were copied or recorded.
> **Scope Classification:** Facts below are **Verified** from source files inspected; recommendations are **Architectural Recommendations** for StockMate.

---

## 1. Executive Summary

Three existing Laravel reference projects from the same engineering portfolio were audited to extract proven patterns, identify anti-patterns to avoid, and establish the primary visual/interaction baseline for StockMate's AI Copilot:

1. **`surma-agro`** — Primary **UI/UX & Animated Floating Assistant** reference. Features a decoupled, GPU-accelerated Lottie floating robot launcher (`surma-chat-widget-root`), delayed-appearance Intercom/Drift-style speech bubble loop, click-bounce micro-interaction, `visualViewport` mobile keyboard handling, `prefers-reduced-motion` support, tab-visibility animation pausing, and structured thinking/welcome-card states.
2. **`maccento`** — Primary **Provider Abstraction, Usage Logging & Internal Admin Assistant** reference. Features an explicit `AiProvider` interface + `AiProviderManager` supporting OpenRouter, Groq, OpenAI, Gemini, and a deterministic `StubAiProvider`, an `ai_usage_logs` table recording tokens and latency, and a page-context-aware `AdminAssistantService` + `ChatOrchestrator`.
3. **`SettleANZ`** — Primary **Multi-Provider AI Service & Knowledge/Prompt Governance** reference. Features `AiEmailService` with Anthropic Claude (`anthropic-version: 2023-06-01`), OpenAI, Gemini, and DeepSeek adapters, `WebsiteAssistantService` with OpenAI `/responses` + web-search tool fallback retry logic, structured JSON output generation (`AiKnowledgeGenerateService`), and an `AdminAiSettingsController` / `AiAdminAssistantService` command router.

---

## 2. Detailed Reference Project Breakdown

### 2.1 `asifkst5555/surma-agro`

**Verified Files Inspected:**
- `resources/views/components/chatbot.blade.php`
- `resources/css/chatbot.css` (857 lines)
- `resources/js/chatbot.js` (727 lines)
- `app/Services/WebsiteAssistantService.php` (225 lines)
- `app/Http/Controllers/Admin/AiSettingController.php` (213 lines)
- `app/Http/Controllers/Api/ChatSessionController.php` (63 lines)
- `app/Http/Controllers/Api/ChatMessageController.php` (42 lines)
- `resources/views/admin/ai-settings/api-connection.blade.php`
- `package.json` (`lottie-web: ^5.13.0`, Vite 8, Tailwind CSS)

**AI & Backend Architecture:**
- **Providers:** Single `WebsiteAssistantService` supporting OpenAI-compatible `/chat/completions` (defaulting to Groq `https://api.groq.com/openai/v1` with `qwen/qwen3-32b`) and Google Gemini (`generativelanguage.googleapis.com`, `x-goog-api-key` header, `generateContent`).
- **Config & Key Management:** Stored in flat `settings` key-value rows (`ai_openai_base_url`, `ai_openai_api_key`, `ai_openai_model`, `ai_assistant_*`). **Gap:** `ai_openai_api_key` is stored without explicit model encryption in `AiSettingController`; admin input blanks preserve existing key and supports `ai_openai_api_key_clear`.
- **Fallback & Reasoning Strip:** If API key is empty or call fails, falls back to deterministic `keywordFallback()`. Strips `<think>`, `<thinking>`, `<reasoning>`, `[INST]`, and ```` ```think ```` blocks both server-side (`stripReasoning()`) and client-side (`surmaStripThinkBlocks()`).
- **Streaming / Voice:** None. Uses synchronous `POST /api/chat/message/{conversationId}` JSON request/response.

**Animated Floating Assistant & UI Architecture (Primary Design Reference):**
- **Root Shell:** `.surma-chat-widget-root` fixed at `right: calc(24px + env(safe-area-inset-right, 0px))` and `bottom: calc(24px + env(safe-area-inset-bottom, 0px))` with `pointer-events: none` so underlying page interactions remain unblocked; interactive children set `pointer-events: auto`.
- **Animated Icon & Launcher:**
  - `#ai-chat-widget-interaction-wrapper` handles hover (`scale(1.05)`), active (`scale(0.97)`), and dynamic `.is-clicked` bounce keyframe (`surma-click-bounce` 0.4s).
  - `#ai-chat-widget` (72×72px desktop, 64×64px tablet/mobile) runs dual CSS keyframe loops: `surma-robot-float` (`translateY(0 -> -6px)` 3s) and `surma-robot-glow` (`drop-shadow` teal pulse 4s).
  - Lazy-loads `lottie-web` dynamically via `import('lottie-web')` and fetches animation JSON once (cached in memory), rendering SVG Lottie inside `#surma-lottie-container` (launcher), `#surma-lottie-head-container` (header), and `#surma-lottie-welcome-container` (greeting card), with inline SVG fallback (`#surma-lottie-fallback`) on `data_failed` or fetch error.
  - **Lifecycle Optimization:** `visibilitychange` listener pauses all Lottie instances and stops the speech bubble timer when `document.hidden` is true.
- **Speech Bubble:** `.surma-chat-bubble` floats above the robot (`bottom: 96px`), cycles every 15s (3s initial delay -> 5s visible -> 10s wait), hides immediately when chat opens, and opens the panel on click.
- **Chat Panel Open/Close:** `.surma-chat-panel` (380×max 650px desktop, 360px tablet, full-screen `100dvh` / `--visual-viewport-height` on mobile `<= 640px`). Animates via `opacity` + `translateY(20px) scale(0.95)` over `250ms cubic-bezier(0.16, 1, 0.3, 1)` on desktop, and `translateY(100%) -> 0` slide-up sheet on mobile.
- **Loading & Empty States:**
  - Welcome card (`.welcome-card`) with avatar, status badge, greeting text, and clickable suggested-question chips (`data-suggestion`).
  - Thinking bubble (`.surma-chat-msg.thinking`) with animated 3-dot bounce (`surma-chat-thinking`) and spinner in submit button (`.surma-btn-loading`).
  - Inline non-blocking reset confirmation bar (`.surma-chat-confirm`) instead of `window.confirm()`.
- **Accessibility & Mobile:** `aria-expanded`, `aria-controls`, `role="log"`, `aria-live="polite"`, `Escape` key close, click-outside close, `Enter` submit / `Shift+Enter` newline, auto-expanding textarea, `16px` mobile input font-size (prevents iOS Safari zoom), `44px+` touch targets, `env(safe-area-inset-*)`, `visualViewport` keyboard offset tracking, and `@media (prefers-reduced-motion: reduce)` disabling all transitions/animations.

---

### 2.2 `asifkst5555/maccento`

**Verified Files Inspected:**
- `config/ai.php` (40 lines)
- `app/Services/AI/AiProviderManager.php` (114 lines)
- `app/Services/AI/Providers/AiProvider.php`, `OpenAiProvider.php`, `GeminiProvider.php`, `OpenRouterProvider.php`, `GroqProvider.php`, `StubAiProvider.php`
- `app/Services/AdminAssistantService.php` (251 lines)
- `app/Services/ChatOrchestrator.php` (761 lines)
- `app/Http/Controllers/AdminAssistantController.php` (84 lines)
- `app/Models/AiUsageLog.php` & `database/migrations/2026_03_02_000006_create_ai_usage_logs_table.php`
- `app/Models/ApiIntegrationSetting.php` & `resources/views/admin/partials/api-integrations-form.blade.php`
- `resources/views/layouts/panel.blade.php` (admin assistant CSS/HTML/JS)

**Strengths & Reusable Patterns:**
- **Clean Provider Contract (`AiProvider`):** Decouples orchestration (`AdminAssistantService`, `ChatOrchestrator`) from HTTP client calls; returns standardized payload (`content`, `model`, `tokens_in`, `tokens_out`, `duration_ms`).
- **Deterministic `StubAiProvider`:** Allows CI/testing and graceful degradation when API keys are unconfigured.
- **Usage Tracking (`ai_usage_logs`):** Logs `conversation_id`, `provider`, `model`, `tokens_in`, `tokens_out`, `estimated_cost`, `duration_ms`.
- **Page-Context-Aware Internal Admin Copilot:** `AdminAssistantController::message()` accepts `page_title`, `page_heading`, `current_path` from the UI and injects authenticated user role + current screen into the system prompt, persisting conversations per user (`admin-user-{id}`).
- **Pulse Ring Launcher (`panel-assistant-launch`):** Pure CSS dual-ring pulse (`::before`/`::after`) that stops pulsing when `aria-expanded="true"`.

**Gaps / Anti-Patterns to Avoid in StockMate:**
- `AiProviderManager` reads keys only from `.env`/`config('ai.*')` at runtime, even though `ApiIntegrationSetting` has DB columns (`openai_api_key`, `openrouter_api_key`, `gemini_api_key`).
- `api-integrations-form.blade.php` renders plaintext API keys in `type="text"` inputs (`value="{{ $settings->openai_api_key }}"`) with no masking or encryption.
- `OpenAiProvider` / `GeminiProvider` hardcode one global `config('ai.default_model')` per provider rather than feature-specific model routing or retry/fallback chains.
- `estimated_cost` in `AdminAssistantService` and `ChatOrchestrator` is hardcoded to `0`.
- `AdminAssistantService` uses `textContent` (safe against XSS) but lacks markdown/table formatting, streaming, feedback, or tool execution.

---

### 2.3 `asifkst5555/SettleANZ`

**Verified Files Inspected:**
- `config/assistant.php` (11 lines)
- `app/Services/WebsiteAssistantService.php` (887 lines)
- `app/Services/AiEmailService.php` (777 lines)
- `app/Services/AiAdminAssistantService.php` (351 lines)
- `app/Services/AiKnowledgeGenerateService.php` (168 lines)
- `app/Http/Controllers/Admin/AdminAiSettingsController.php` (239 lines)
- `app/Http/Controllers/Admin/AiAssistantController.php` (159 lines)
- `resources/views/admin/partials/ai-copilot.blade.php` (272 lines)
- `resources/js/site.js` & `resources/css/site/base.css`
- `database/migrations/2026_07_08_000013_create_ai_conversations_table.php` & `000014_create_ai_messages_table.php`

**Strengths & Reusable Patterns:**
- **Anthropic Claude Support (`AiEmailService`):** Implements `x-api-key` + `anthropic-version: 2023-06-01` against `https://api.anthropic.com/v1/messages` with system prompt separation and message normalization.
- **Multi-Stage Fallback Retry (`WebsiteAssistantService::askStandardProvider`):** Attempts primary call -> retries without tools if provider returns 400/404/422 tool-use error -> retries with trimmed context and lower temperature (`0.2`) -> falls back to rule-based/static response.
- **Structured JSON Output (`AiKnowledgeGenerateService`):** Demonstrates `response_format: ['type' => 'json_object']` for structured entity generation.
- **Admin AI Settings Separation:** Dedicated admin views for `api-connection`, `chat-appearance`, `response-behavior`, `content-rules`, `custom-prompts`, and `knowledge-base`.
- **RBAC Guard on AI Routes:** Checks `$request->user()?->hasPermission('settings.view')` / `ai_operations.view`.

**Gaps / Anti-Patterns to Avoid in StockMate:**
- `AiAdminAssistantService` parses admin actions using brittle regex (`preg_match('/send\s+.../')`) and directly executes side effects (creating download tokens and sending emails) without explicit user confirmation or tool-argument schema validation.
- `ai-copilot.blade.php` uses `innerHTML` with regex link replacement without HTML-escaping first (unlike `surma-agro`'s `surmaEscapeHtml`), creating potential XSS risk if model output contains HTML.
- `AiEmailService` and `WebsiteAssistantService` duplicate HTTP provider code instead of sharing one unified provider layer.
- `ai_conversations` and `ai_messages` use `user_id` without tenant isolation (SettleANZ is single-tenant).

---

## 3. Cross-Project Comparison Matrix

| Capability | `surma-agro` | `maccento` | `SettleANZ` | StockMate Target Architecture |
| :--- | :--- | :--- | :--- | :--- |
| **Provider Abstraction** | Inline in `WebsiteAssistantService` (Groq/OpenAI + Gemini) | `AiProvider` interface + `AiProviderManager` (OpenAI, OpenRouter, Groq, Gemini, Stub) | Split across `WebsiteAssistantService` + `AiEmailService` (adds Claude, DeepSeek) | Unified `AIProviderInterface` + `AIProviderManager` + OpenAI, Gemini, Anthropic Claude, OpenAI-Compatible/Local |
| **Credential Storage** | DB `settings` table, unencrypted, password input masked | `.env` + unencrypted `api_integration_settings`, plaintext text inputs | DB `site_settings` + `.env`, unencrypted | Encrypted DB (`Crypt::encryptString` / `encrypted` cast) + masked API response (`*_configured` boolean, never plaintext) matching StockMate `SadminSettingAPIController` |
| **Fallback & Retry** | API failure -> keyword fallback | Missing key -> `StubAiProvider` | Tool-error retry -> simplified retry -> rule-based fallback | Configurable `AIFallbackManager` chain + per-provider timeouts/retries + deterministic non-AI safe error |
| **Streaming (SSE)** | No | No | No | Server-Sent Events (`StreamedResponse`) with fallback to non-streaming JSON |
| **Voice (STT / TTS)** | None | None | None | Modular `VoiceProviderInterface` (Bangla + English STT/TTS via API) |
| **Usage & Cost Tracking** | None | `ai_usage_logs` (`tokens_in`, `tokens_out`, `duration_ms`, `estimated_cost=0`) | Metadata JSON on `ai_messages` | Full `ai_usage_logs` + configurable model pricing metadata + store/user/global budgets |
| **Business Tools / Agents** | Keyword FAQ only | Lead extraction + package pricing calculator | Regex command router (`AiAdminAssistantService`) | Schema-validated tool registry backed by StockMate services (`ProfitCalculationService`, `UniversalReportService`, etc.) + confirmation gates |
| **Floating Assistant UI** | **Best-in-class:** Lottie + CSS float/glow + speech bubble + mobile `visualViewport` + `prefers-reduced-motion` | Pure CSS pulse launcher + side drawer | Static WebP icon + simple panel | **Adapt `surma-agro` architecture** into modular React 17 components matching StockMate `--sm-primary` (`#F97316`) / `--sm-navy` (`#092B48`) theme |
| **Multi-Tenancy** | Single tenant | Single tenant | Single tenant | Strict `tenant_id` (`MultiTenantMiddleware` / `BelongsToTenant` / `UserAuthorizationService`) isolation |

---

## 4. Reuse vs. Redesign Decision Summary

### Patterns to Reuse & Adapt
1. **From `surma-agro`:** Floating root (`pointer-events: none` container / `pointer-events: auto` controls), lazy-loaded Lottie + SVG fallback, CSS idle float + subtle glow + click-bounce, periodic non-intrusive speech bubble with close/open suspension, `document.hidden` pause, `visualViewport` mobile full-screen sheet, `@media (prefers-reduced-motion: reduce)`, HTML-escaping (`escapeHtml`) before markdown/link formatting, thinking indicator, welcome card with suggested prompt chips, and `<think>` block stripping.
2. **From `maccento`:** `AiProvider` interface + manager pattern, `StubAiProvider` for automated tests, `ai_usage_logs` schema concept (tokens + latency + cost), and injecting current UI route/page heading context into the internal copilot.
3. **From `SettleANZ`:** Anthropic Claude (`x-api-key`, `anthropic-version`) adapter pattern, multi-stage fallback retry when a model rejects optional tools, segmented Super Admin AI settings IA (`API Connection`, `Model & Feature Routing`, `Prompts & Behavior`, `Security & Limits`), and strict RBAC checks on every AI endpoint.

### Patterns to Redesign / Reject
- **Reject** plaintext credential storage/display (`maccento` `api-integrations-form.blade.php`) -> Replace with Laravel `encrypted` casts and StockMate's `*_configured` masking convention.
- **Reject** regex command matching and unconfirmed mutations (`SettleANZ` `AiAdminAssistantService`) -> Replace with structured tool definitions, Laravel FormRequest/schema validation, RBAC permission verification, and explicit user confirmation tokens for any write/draft action.
- **Reject** unescaped `innerHTML` (`SettleANZ` `ai-copilot.blade.php`) -> Render safely in React JSX (inherently XSS-safe) with sanitized markdown rendering.
- **Reject** hardcoded single-model config and `$0` cost logging -> Replace with DB-backed `ai_providers` + `ai_models` + `ai_feature_routes` + configurable pricing metadata.
