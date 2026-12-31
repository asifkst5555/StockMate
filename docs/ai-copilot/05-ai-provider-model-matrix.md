# 05 — AI Provider & Model Matrix

> **Purpose:** Define the unified provider adapter matrix, capability flags, protocol normalization, and configurable pricing metadata structure for StockMate AI Copilot.
> **Rule:** Model prices change frequently; StockMate will store pricing in `ai_models` (editable in Super Admin) and **never** hardcode static billing rates in application logic.

---

## 1. Supported Provider Drivers

| Driver Key | Protocol / Auth | Base URL Default | Streaming | Tool Calling | Voice STT | Voice TTS | Notes |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| `openai` | REST `/chat/completions`, `Authorization: Bearer` | `https://api.openai.com/v1` | SSE (`stream: true`, `stream_options.include_usage`) | Yes (Native `tools`) | Yes (`/audio/transcriptions`) | Yes (`/audio/speech`) | Reference standard for tools + voice |
| `gemini` | REST `:generateContent` / `:streamGenerateContent?alt=sse`, `x-goog-api-key` header | `https://generativelanguage.googleapis.com/v1beta` | SSE (`alt=sse`) | Yes (`functionDeclarations`) | Multimodal audio input (`inlineData`) | Via Cloud TTS / multimodal adapter | Prefer `x-goog-api-key` header over query param (`surma-agro` pattern) |
| `anthropic` | REST `/messages`, `x-api-key` + `anthropic-version: 2023-06-01` | `https://api.anthropic.com/v1` | SSE (`stream: true`) | Yes (`tools` / `tool_use`) | No | No | Top-level `system` string; strict alternating user/assistant messages |
| `openai_compatible` | OpenAI `/chat/completions` (`Authorization: Bearer`) | Provider-specific (Groq, OpenRouter, DeepSeek, Together, Mistral) | SSE | Model-dependent (with auto tool-strip fallback) | Provider-dependent (e.g., Groq Whisper) | Provider-dependent | Covers Groq, OpenRouter, DeepSeek, Fireworks, vLLM, Ollama |
| `custom` | Configurable OpenAI-compatible HTTP endpoint + custom headers | Admin-defined HTTPS URL (SSRF-validated) | Configurable | Configurable | Configurable | Configurable | Supports private/self-hosted inference gateways |
| `stub` | In-process deterministic adapter | N/A | Simulated | Simulated | Stub | Stub | Used in PHPUnit/CI and zero-key environments |

---

## 2. Recommended Workload-to-Model Tiering Matrix

| Feature Key | Primary Role | Recommended Model Tier (Examples — Configurable in Admin) | Fallback Tier | Target Max Latency |
| :--- | :--- | :--- | :--- | :--- |
| `copilot_chat` | Everyday POS/store owner Q&A, navigation, quick tool lookup | Fast/low-cost tool-capable model (`gpt-4o-mini`, `gemini-2.5-flash`, `claude-3-5-haiku-latest`, or Groq Llama 3.3 70B) | Secondary fast provider | < 2.5s TTFT |
| `analytics_reasoning` | Multi-period sales/profit comparison, anomaly explanation, restock reasoning | Mid/high reasoning tool-capable model (`gpt-4.1-mini` / `gpt-4o`, `gemini-2.5-pro` / `2.5-flash`, `claude-3-5-sonnet-latest`) | Fast tier model | < 4.0s TTFT |
| `report_summary` | Narrative executive summary over deterministic report JSON | Fast structured model (`gemini-2.5-flash`, `gpt-4o-mini`) | Secondary fast model | < 3.0s |
| `draft_generation` | Product draft JSON, purchase order draft proposals | Strict JSON/tool-capable model (`gpt-4o-mini`, `gemini-2.5-flash`) | Secondary JSON-capable model | < 3.0s |
| `conversation_summarizer` | Background rolling summary of long chats | Ultra-low-cost model (`gpt-4o-mini`, `gemini-2.5-flash-lite`, Groq Llama 8B) | Skip/truncate cleanly | Async queue |
| `voice_stt` | Bangla (`bn`) + English (`en`) speech transcription | OpenAI `gpt-4o-mini-transcribe` / `whisper-1`, Groq `whisper-large-v3-turbo`, or Google Cloud STT | Secondary STT provider | < 2.0s |
| `voice_tts` | Bangla (`bn`) + English (`en`) spoken synthesis | OpenAI `gpt-4o-mini-tts` / `tts-1`, Google Cloud TTS (`bn-IN` / `bn-BD` + `en-US`), ElevenLabs (optional) | Browser `SpeechSynthesis` fallback (when available) | < 2.0s |

---

## 3. Normalized Provider Interface Contract

All provider adapters under `app/Services/AI/Providers/` will implement `App\Services\AI\Contracts\AIProviderInterface`:

- **Normalized Input (`AIRequestDTO`):**
  - `model` (string)
  - `systemPrompt` (string)
  - `messages` (array of `{role, content, tool_calls?, tool_call_id?}`)
  - `tools` (array of normalized `ToolDefinitionDTO`, empty if model does not support tools)
  - `temperature` (float, 0.0–1.0)
  - `maxTokens` (int)
  - `timeoutSeconds` (int)
  - `jsonMode` (bool)
  - `metadata` (`trace_id`, `feature_key` — never tenant PII)
- **Normalized Output (`AIResponseDTO`):**
  - `content` (string)
  - `toolCalls` (array of `ToolCallDTO {id, name, arguments}`)
  - `finishReason` (`stop`, `tool_calls`, `length`, `error`)
  - `provider` (string)
  - `model` (string)
  - `tokensIn` (int)
  - `tokensOut` (int)
  - `durationMs` (int)
  - `rawUsage` (array)

---

## 4. Provider Resilience & Fallback Policy (`AIFallbackManager`)

1. **Retryable Failures:** Network timeout, HTTP `408`, `429` (rate limit), `500`, `502`, `503`, `504`, or malformed empty response.
2. **Non-Retryable Failures (Fail Fast, Do Not Cascade):** HTTP `400` invalid request schema (except tool-unsupported error), `401`/`403` invalid API key (triggers health degradation + Super Admin alert), content-policy block.
3. **Tool-Unsupported Fallback (`SettleANZ` Pattern):** If a configured OpenAI-compatible model rejects `tools` with 400/404/422, mark capability warning and fall back to next tool-capable model in chain (never silently pretend tools ran).
4. **Circuit Breaker:** Using Laravel Cache, if a provider fails `5` consecutive requests within `60s`, mark `degraded` for `120s` and route directly to Priority 2 fallback so users experience zero multi-timeout hangs.
5. **Configurable Pricing Schema (`ai_models`):**
   - `input_cost_per_1m` (`decimal(12,6)`)
   - `output_cost_per_1m` (`decimal(12,6)`)
   - `audio_input_cost_per_min` (`decimal(12,6)`)
   - `audio_output_cost_per_1k_chars` (`decimal(12,6)`)
   - Cost calculation formula in `AIUsageTracker`:
     `cost = (tokens_in / 1_000_000) * input_cost_per_1m + (tokens_out / 1_000_000) * output_cost_per_1m`.
