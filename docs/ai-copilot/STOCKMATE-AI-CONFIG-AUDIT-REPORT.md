# STOCKMATE AI — COMPLETE CONFIGURATION AUDIT & FIX REPORT

**Environment:** Local Docker QA (`http://127.0.0.1:8095`)
**Branch:** `feature/stockmate-ai-copilot`
**Scope:** Local QA verification & configuration remediation only (no production changes, no commits/pushes/deployments, no secret exposure).

---

## 1. Root Cause Analysis

Two distinct root causes blocked real Tenant Copilot execution with Google Gemini:

1. **Deprecated Seeded Model (`HTTP 404`)**
   - `database/seeders/AiProviderDefaultsSeeder.php` seeded `gemini-2.5-flash` (`ai_models.id = 5`, `is_active = 1`) and mapped all five active text routes (`copilot_chat`, `analytics_reasoning`, `report_summary`, `draft_generation`, `summarization`) to it directly or as primary fallback (with `gpt-4o-mini` / `claude-3-5-sonnet-latest` providers inactive without API keys).
   - Once `Google Gemini` (`ai_providers.id = 2`) was activated with the Google AI Studio API key, Google's v1beta API rejected `models/gemini-2.5-flash:generateContent` / `:streamGenerateContent` with:
     `HTTP 404: models/gemini-2.5-flash is no longer available to new users.`
   - Because `AIFallbackManager` treated any non-retryable failure (including single-model `404`) by marking provider health degraded and passing raw exception text up through `CopilotConversationController`, the Tenant Copilot UI displayed raw provider HTTP 404 error details and marked Gemini degraded.

2. **Gemini 3.x Tool-Calling `thoughtSignature` & Multi-Tool History Defect (`HTTP 400`)**
   - Switching routing to `gemini-3.5-flash-lite` (`ai_models.id = 9`) and `gemini-3.1-flash-lite` (`ai_models.id = 10`) initially passed simple `maxTokens=8` health checks, **but real business Copilot queries requiring tool execution failed on Turn 2 (`hop >= 1`) with `HTTP 400`**:
     `[gemini] HTTP 400: Function call is missing a thought_signature in functionCall parts.`
   - Root cause in PHP adapters:
     - `GeminiProvider::parseResponse()` and `GeminiProvider::stream()` parsed `functionCall` parts into `AIToolCallDTO`, dropping the sibling `thoughtSignature` field emitted by Gemini 3.x.
     - `AICopilotOrchestrator` serialized tool calls into conversation history without `thought_signature`.
     - `GeminiProvider::buildBody()` emitted `functionCall` parts without `thoughtSignature` and placed consecutive `tool` role responses in separate `role: user` blocks rather than grouping parallel `functionResponse` parts into a single `user` turn.

3. **Additional Configuration & UI/Backend Mismatches Found**
   - `AiModals.jsx` listed `["audio_in", "audio_out"]` in `CAPABILITY_OPTIONS`, whereas `SaveAiModelRequest.php` validates `capabilities.*` against `chat,streaming,tools,json_mode,vision,stt,tts` (causing HTTP 422 if audio capability chips were selected).
   - `AiRoutingTab.jsx` did not expose an editable Fallback Model control in the UI, and displayed `"Google Gemini: gemini-..."` which truncated the model key in the compact select trigger.
   - `AiModelController` and `AiRoutingController` did not prevent Super Admin from activating or routing traffic to known deprecated Gemini models (`gemini-2.5-flash`, `gemini-2.0-flash`, `gemini-1.5-flash`, `gemini-1.5-pro`).
   - Retry in `CopilotDrawer.jsx` after a failed request could append duplicate user messages cleanly unless deduplicated in both React state and `AICopilotOrchestrator`.

---

## 2. Affected Routes & Configurations

Inspected tables (`ai_providers`, `ai_models`, `ai_feature_routes`, `ai_store_settings`), `config/ai.php`, `database/seeders/AiProviderDefaultsSeeder.php`, Super Admin controllers/UI, Orchestrator/Providers, and Tenant Copilot UI/SSE endpoints.

Deprecated `gemini-2.5-flash` references were found in:
- QA DB `ai_models.id = 5` (`is_active = 1`)
- QA DB `ai_feature_routes`: `copilot_chat`, `analytics_reasoning`, `report_summary`, `draft_generation`, `summarization`
- `database/seeders/AiProviderDefaultsSeeder.php`
- `resources/pos/src/components/admin/ai/components/AiModals.jsx` (driver sublabel text)

*(Note: Mocked unit tests in `tests/Feature/AI/Phase5ProviderInfrastructureTest.php` use `Http::fake()` against synthetic endpoint fixtures; they do not hit live APIs or seed deprecated live defaults.)*

---

## 3. Exact Changes Made

### Backend & Config
- [ai.php](file:///Users/macminim4/Projects/StockMate/config/ai.php): Added `deprecated_models` registry (`gemini-2.5-flash`, `gemini-2.0-flash`, `gemini-1.5-flash`, `gemini-1.5-pro`).
- [AiProviderDefaultsSeeder.php](file:///Users/macminim4/Projects/StockMate/database/seeders/AiProviderDefaultsSeeder.php): Retired `gemini-2.5-flash`, added/seeded `gemini-3.5-flash-lite` (default, active) and `gemini-3.1-flash-lite` (active alternative), and updated all text default feature routes (`copilot_chat`, `analytics_reasoning`, `report_summary`, `draft_generation`, `summarization`) to use them.
- [AIToolCallDTO.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/DTO/AIToolCallDTO.php): Added optional `?string $thoughtSignature = null`.
- [GeminiProvider.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Providers/GeminiProvider.php): Captured `thoughtSignature` (`thought_signature` fallback) in both `stream()` and `parseResponse()`, re-attached `thoughtSignature` in `buildBody()`, skipped `thought: true` internal text chunks in responses/SSE, and grouped consecutive `tool` responses into a single `user` turn with multiple `functionResponse` parts.
- [AICopilotOrchestrator.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Orchestration/AICopilotOrchestrator.php): Persisted `thought_signature` in tool-call history entries across hops and reused an immediately preceding unmatched `user` turn on retry so history never duplicates user prompts.
- [AIProviderException.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Providers/AIProviderException.php): Added `toClientSafeMessage()` for clean, secret-free tenant-facing error messages.
- [AIFallbackManager.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Providers/AIFallbackManager.php): Prevented single-model HTTP `404` from prematurely tripping the provider-wide circuit breaker when a healthy fallback model on the same provider exists; degrades provider health if all candidates fail.
- [CopilotConversationController.php](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/AI/CopilotConversationController.php): Used `toClientSafeMessage()` for synchronous JSON errors and SSE `error` events.
- [AiModelController.php](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/Sadmin/AI/AiModelController.php): Blocked activating or creating active deprecated models with HTTP `422` validation message while still permitting deactivation (`is_active: false`).
- [AiRoutingController.php](file:///Users/macminim4/Projects/StockMate/app/Http/Controllers/Sadmin/AI/AiRoutingController.php): Blocked routing any feature to deprecated or inactive models (`HTTP 422`).

### Frontend UI
- [AiModals.jsx](file:///Users/macminim4/Projects/StockMate/resources/pos/src/components/admin/ai/components/AiModals.jsx): Updated `DRIVER_OPTIONS` Gemini sublabel to `"Gemini 3.5 Flash Lite & 3.1 Flash Lite"` and aligned `CAPABILITY_OPTIONS` to `["chat", "streaming", "tools", "json_mode", "vision", "stt", "tts"]`.
- [AiRoutingTab.jsx](file:///Users/macminim4/Projects/StockMate/resources/pos/src/components/admin/ai/tabs/AiRoutingTab.jsx): Added `Fallback Model` selector alongside `Primary Model`, filtered dropdown choices to active models, and formatted options so full model keys (`gemini-3.5-flash-lite`, `gemini-3.1-flash-lite`) display cleanly without truncation.
- [AiModelsTab.jsx](file:///Users/macminim4/Projects/StockMate/resources/pos/src/components/admin/ai/tabs/AiModelsTab.jsx): Added visual `Deprecated` badge for retired Gemini models.
- [CopilotDrawer.jsx](file:///Users/macminim4/Projects/StockMate/resources/pos/src/components/AI/CopilotDrawer.jsx) & [copilot.css](file:///Users/macminim4/Projects/StockMate/resources/pos/src/components/AI/copilot.css): Added inline **Retry** button on error cards that re-sends without duplicating user bubbles.

### Tests Updated
- [Phase5ProviderInfrastructureTest.php](file:///Users/macminim4/Projects/StockMate/tests/Feature/AI/Phase5ProviderInfrastructureTest.php): Updated `AiModel::count()` expectation from `8` to `9` to match the updated seeder.
- [Phase6SadminAiManagementTest.php](file:///Users/macminim4/Projects/StockMate/tests/Feature/AI/Phase6SadminAiManagementTest.php): Switched valid test creation to `gemini-3.5-flash-lite` and added assertion blocking active creation of `gemini-2.5-flash` (`422`).

---

## 4. Before / After Model Routing Table (QA DB)

| Feature Key | Before Primary | Before Fallbacks | After Primary | After Fallbacks | Status |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `copilot_chat` | `gpt-4o-mini` (#1, inactive prov) | `gemini-2.5-flash` (#5, 404) | `gemini-3.5-flash-lite` (#9) | `gemini-3.1-flash-lite` (#10) | Active / Verified |
| `analytics_reasoning` | `claude-3-5-sonnet-latest` (#6, inactive prov) | `gpt-4o-mini` (#1), `gemini-2.5-flash` (#5) | `gemini-3.5-flash-lite` (#9) | `gemini-3.1-flash-lite` (#10) | Active / Verified |
| `report_summary` | `gemini-2.5-flash` (#5, 404) | `gpt-4o-mini` (#1) | `gemini-3.5-flash-lite` (#9) | `gemini-3.1-flash-lite` (#10) | Active / Verified |
| `draft_generation` | `gpt-4o-mini` (#1, inactive prov) | `gemini-2.5-flash` (#5, 404) | `gemini-3.5-flash-lite` (#9) | `gemini-3.1-flash-lite` (#10) | Active / Verified |
| `summarization` | `gemini-2.5-flash` (#5, 404) | `gpt-4o-mini` (#1) | `gemini-3.5-flash-lite` (#9) | `gemini-3.1-flash-lite` (#10) | Active / Verified |
| `voice_stt` | `gpt-4o-mini-transcribe` (#3, inactive prov) | `whisper-large-v3-turbo` (#8, inactive prov) | `gpt-4o-mini-transcribe` (#3) | `whisper-large-v3-turbo` (#8) | Unchanged (No real STT key active; QA uses stub fallback) |
| `voice_tts` | `gpt-4o-mini-tts` (#4, inactive prov) | `[]` | `gpt-4o-mini-tts` (#4) | `[]` | Unchanged (No real TTS key active; QA uses stub fallback) |

*Deprecated model `gemini-2.5-flash` (`id = 5`) set to `is_active = false`, `is_default = false`.*

---

## 5. Provider & Model Connection Test Results (Real Google AI Studio API)

- **Provider:** `Google Gemini` (`ai_providers.id = 2`, `is_active = true`, final `health_status = healthy`, API key encrypted and masked).
- **`gemini-3.5-flash-lite` (`POST /api/sadmin/ai/providers/2/test`):** **PASS** — `HTTP 200`, `ok: true`, latency `3399 ms`, `"Gemini connection verified."`, provider `health_status = healthy`.
- **`gemini-3.1-flash-lite` (`POST /api/sadmin/ai/providers/2/test`):** **PASS** — `HTTP 200`, `ok: true`, latency `688 ms`, `"Gemini connection verified."`, provider `health_status = healthy`. *(Note: one earlier probe timed out at `15002 ms`; keep fallback active between both models).*
- **`gemini-2.5-flash` activation/routing guard:** **PASS (Blocked as required)** — `PATCH /api/sadmin/ai/models/5/toggle` returned `HTTP 422`; `PUT /api/sadmin/ai/routing/route` targeting model #5 returned `HTTP 422`.

---

## 6. Real Text AI & Feature Execution Results (QA DB + Live Gemini API)

- **Tenant Copilot English + Tools (`copilot_chat`, `POST /api/ai/conversations/{uuid}/messages`):** **PASS** — `HTTP 200`, served by `gemini` / `gemini-3.5-flash-lite`, executed real tools (`get_sales_summary`, `get_warehouse_valuation`), returned store-scoped sales figures (`NorthStar Market – Queens`), `2168` tokens in, `238` tokens out, `4082 ms`.
- **Tenant Copilot Bangla SSE Streaming (`POST /api/ai/conversations/{uuid}/stream`):** **PASS** — `HTTP 200`, `text/event-stream`, emitted `status`, `delta` (Bangla response chunks), and `done` events without errors.
- **Agent Execution (`report_agent`):** **PASS** — Executed `get_business_overview` tool cleanly with `gemini-3.5-flash-lite` and formatted executive summary (`HTTP 200`).
- **Draft Generation (`propose_product_draft`):** **PASS** — Generated 1 confirmation-gated action proposal (`draft_proposals_count: 1`) with `gemini-3.5-flash-lite`, immediately cancelled cleanly in QA.
- **Summarization (`summarization`, `ConversationMemoryService::summarizeNow`):** **PASS** — Summarized 14 conversation turns using `gemini-3.5-flash-lite` into concise bullet summary (`summarized: true`, `summary_through_id: 64`).
- **Gemini 3.1 Flash Lite (`copilot_chat` direct verification):** **PASS** — Routed `copilot_chat` temporarily to `gemini-3.1-flash-lite`, returned `HTTP 200` (`"VERIFIED31"`), then restored primary to `gemini-3.5-flash-lite`.
- **Primary Failure & Automatic Fallback:** **PASS** — Created temporary synthetic model `gemini-nonexistent-qa-test` as primary with `gemini-3.1-flash-lite` as fallback; primary hit `HTTP 404` and transparently fell back to `gemini-3.1-flash-lite` (`HTTP 200`, `fallback_used: true`, `"FALLBACK_OK"`, provider stayed `healthy`), then deleted synthetic test model and restored route.
- **Routing Persistence & RBAC:** **PASS** — Updated routes persisted across `GET /api/sadmin/ai/routing` and browser reload; Tenant Admin calling `/api/sadmin/ai/providers` returned `HTTP 403`.

---

## 7. Voice Capabilities Audit (STT, TTS & Live Voice)

Explicit separation between QA stub behavior and real provider capability:

| Capability | Architectural Findings | Real Provider Test Result | Status |
| :--- | :--- | :--- | :--- |
| **Voice Input (STT)** (`/api/ai/voice/transcribe`) | `VoiceProviderManager` routes `voice_stt` (`gpt-4o-mini-transcribe` -> `whisper-large-v3-turbo`), both inactive in QA. `GoogleCloudVoiceProvider` targets `speech.googleapis.com/v1`, which requires GCP OAuth2 rather than a Google AI Studio key. | QA `/api/ai/voice/transcribe` returned `HTTP 200` ONLY via **`StubVoiceProvider`** (`provider: "stub"`, `model: "stub-stt"`, static phrase `"Summarize today sales report."`) because QA config has `allow_stub_fallback = true`. Real Gemini STT is **not implemented** in `GeminiProvider`. | **Unsupported / Stub-only in QA** (requires active OpenAI/Groq key + STT model or GCP OAuth) |
| **Voice Output (TTS)** (`/api/ai/voice/synthesize`) | `VoiceProviderManager` routes `voice_tts` (`gpt-4o-mini-tts`), inactive in QA. Direct test of `GoogleCloudVoiceProvider::synthesize()` using the configured Google AI Studio API key against `texttospeech.googleapis.com/v1` failed. | 1) QA `/api/ai/voice/synthesize` returned `ID3...STUB_AUDIO_en` via **`StubVoiceProvider`**. 2) Direct call to `GoogleCloudVoiceProvider` with the AI Studio key returned **`HTTP 401`**: `API keys are not supported by this API. Expected OAuth2 access token`. | **Unsupported / Stub-only in QA** (requires active OpenAI TTS key or GCP OAuth) |
| **Live Voice (Realtime Bidirectional Audio)** | Codebase (`routes/api.php`, `GeminiProvider.php`, `CopilotDrawer.jsx`) contains no WebSocket/WebRTC `BidiGenerateContent` Live API client or endpoint. | Not implemented in current architecture. | **Not supported** |

---

## 8. Browser QA Results (`http://127.0.0.1:8095`)

Executed headless Chrome CDP suite (`qa_browser_cdp_audit.js`) against rebuilt `public/js/app.js`:
- **Super Admin Routing & Models UI (`1440x900`):** Both `gemini-3.5-flash-lite` (Primary) and `gemini-3.1-flash-lite` (Fallback) render cleanly without truncation; `Gemini 2.5 Flash` shows `Deprecated` badge and inactive switch; `Google Gemini` provider shows `healthy` and masked key with zero raw secret leakage; zero horizontal overflow (`overflowX: false`).
- **Tenant Copilot Live Desktop (`1440x900`):** Opened StockMate AI launcher -> sent `"What is my store sales status today?"` -> received real Gemini 3.5 Flash Lite sales response for NorthStar Market – Queens (`assistantCount: 1, errorCount: 0`).
- **POS Checkout Screen (`/user/pos`):** Verified `overflowX: false`, launcher hidden on POS screen (`launcherVisible: false`), zero interference with checkout buttons.
- **Mobile (`375x812`):** Copilot drawer opened cleanly with `overflowX: false`.
- **Console / Page / Network Errors:** `0` console errors, `0` uncaught exceptions, `0` HTTP >= 400 errors during browser session.

Artifacts captured:
- `audit-qa-sadmin-routing.png`
- `audit-qa-sadmin-providers.png`
- `audit-qa-sadmin-models.png`
- `audit-qa-copilot-desktop-live.png`
- `audit-qa-copilot-mobile-live.png`
- `audit-qa-pos-screen.png`

---

## 9. Automated Regression Suite Results

Run after final code edits:
- **PHPUnit AI Unit Tests (`./vendor/bin/phpunit tests/Unit/AI`):** **PASS** — `4 tests, 18 assertions`.
- **PHPUnit AI Feature Tests (`./vendor/bin/phpunit tests/Feature/AI`):** **PASS** — `34 tests, 269 assertions` (Phases 5–14).
- **Jest AI Frontend Tests (`npx jest resources/pos/src/__tests__/aiCopilotWidget.test.js resources/pos/src/__tests__/aiControlCenter.test.js`):** **PASS** — `2 suites, 9 tests`.
- **Frontend Production Build (`npx mix --production --no-progress` on Node `v16.20.2`):** **PASS** — compiled cleanly (`public/js/app.js`, `public/mix-manifest.json`).

---

## 10. Remaining Risks & Recommendations

1. **Voice STT/TTS in Production:** Production (where `AI_ALLOW_STUB_FALLBACK` must remain `false`) will return `503 No configured Speech-to-Text/Text-to-Speech provider available` until an OpenAI key (for `gpt-4o-mini-transcribe` / `gpt-4o-mini-tts`) or Groq key (for `whisper-large-v3-turbo`) is activated, or `GeminiProvider` / OAuth2 Google Cloud Speech support is implemented.
2. **External Latency Spikes:** `gemini-3.1-flash-lite` exhibited occasional upstream latency spikes (`15002 ms` timeout in one probe, `688 ms` in another). Keeping `gemini-3.5-flash-lite` as primary with `gemini-3.1-flash-lite` as fallback mitigates single-model transient issues.
3. **Production Migration Note:** Deployments to environments seeded earlier should run the updated `AiProviderDefaultsSeeder` or disable legacy `gemini-2.5-flash` and update `ai_feature_routes` via Super Admin Control Center -> Routing & Settings.

---

## 11. Files & Database Records Changed in This Audit Task

### Modified Source / Test / Config Files
- `config/ai.php`
- `database/seeders/AiProviderDefaultsSeeder.php`
- `app/Services/AI/DTO/AIToolCallDTO.php`
- `app/Services/AI/Providers/GeminiProvider.php`
- `app/Services/AI/Providers/AIProviderException.php`
- `app/Services/AI/Providers/AIFallbackManager.php`
- `app/Services/AI/Orchestration/AICopilotOrchestrator.php`
- `app/Http/Controllers/AI/CopilotConversationController.php`
- `app/Http/Controllers/Sadmin/AI/AiModelController.php`
- `app/Http/Controllers/Sadmin/AI/AiRoutingController.php`
- `resources/pos/src/components/admin/ai/components/AiModals.jsx`
- `resources/pos/src/components/admin/ai/tabs/AiRoutingTab.jsx`
- `resources/pos/src/components/admin/ai/tabs/AiModelsTab.jsx`
- `resources/pos/src/components/AI/CopilotDrawer.jsx`
- `resources/pos/src/components/AI/copilot.css`
- `tests/Feature/AI/Phase5ProviderInfrastructureTest.php`
- `tests/Feature/AI/Phase6SadminAiManagementTest.php`
- Rebuilt frontend artifacts: `public/js/app.js`, `public/mix-manifest.json`, `public/js/chunks/*`

### QA Database Records Updated (`stockmate_qa_app`)
- `ai_providers.id = 2` (`gemini`): `health_status = 'healthy'`, encrypted key preserved.
- `ai_models.id = 5` (`gemini-2.5-flash`): `is_active = false`, `is_default = false`.
- `ai_models.id = 9` (`gemini-3.5-flash-lite`): `is_active = true`, `is_default = true`.
- `ai_models.id = 10` (`gemini-3.1-flash-lite`): created (`is_active = true`, `is_default = false`).
- `ai_feature_routes` (`copilot_chat`, `analytics_reasoning`, `report_summary`, `draft_generation`, `summarization`): updated to `primary_model_id = 9`, `fallback_model_ids = [10]`, `is_active = true`.
