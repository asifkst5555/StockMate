# StockMate Voice AI Latency Root Cause Report

> **Audit & Engineering Scope:** End-to-end Voice AI investigation on branch `feature/stockmate-ai-copilot` (HEAD `f237d9b`) measured against live local QA (`http://127.0.0.1:8095`) before optimization (`BEFORE`, `2026-12-31T04:34:53.257Z`) and after optimization (`AFTER`, `2026-12-31T04:45:07.881Z`). Production remained untouched; no API credentials, billing, or paid plans were altered.

---

## 1. Executive Summary

StockMate's local infrastructure (`Nginx` + `PHP 8.2-FPM` with OPcache + `MySQL` + `Redis`) was **not** the primary bottleneck: plain POS endpoints (`GET /api/today-sales-purchases-count`) respond in **`16–22 ms`**, and container utilization stayed minimal (`stockmate_qa_app`: `1.47% CPU / 107 MiB RAM`, `stockmate_qa_mysql`: `0.87% CPU / 590.5 MiB`, `stockmate_qa_redis`: `0.93% CPU / 42.52 MiB`, `stockmate_qa_nginx`: `0.00% CPU / 21.71 MiB`).

Instead, Voice AI latency was caused by a **compounding stack of 10 software architecture bottlenecks** plus **one genuine upstream Gemini free-tier TTS quota limit** (`limit: 10/day` on `gemini-2.5-flash-preview-tts`):

1. **Streaming Blocked Whenever Tools Were Present (`AICopilotOrchestrator.php`):** `AICopilotOrchestrator` disabled true provider streaming (`dispatchStream`) whenever `$tools !== []` (almost every chat turn!), forcing buffered `dispatchChat` waits so `ttft_ms` equaled `99.8%` of total stream duration (`BEFORE`: `2,457–6,724 ms`).
2. **Severe PHP/DB Request-Boot Overhead (`1,303–1,761 ms` per AI Request):** Every chat/tool/LiveVoice request re-queried `sadmin_settings` row-by-row without per-request memoization (`AIConfigurationService`), re-resolved DB roles/permissions 14× per schema build (`ToolRegistry::schemasForContext` calling `AiPermissionRegistry` / `AiUserAccessService` per tool), re-loaded accessible warehouses (`ToolArgumentValidator`), and re-queried `AgentRegistry` (`AiAgentConfig` + `AiPromptTemplate`) on every Live Voice tool call (`LiveVoiceSessionService`).
3. **Uncompressed High-Bitrate Browser Audio Capture & Missing VAD Auto-Stop (`CopilotDrawer.jsx`):** `MediaRecorder` used default bitrate (~64–128 kbps) without client Voice Activity Detection (`AnalyserNode`), waiting for manual tap/max timer and then waiting for a second manual Send click instead of auto-submitting after STT.
4. **Full-Reply Blocking TTS Wait (`CopilotDrawer.jsx`):** Voice mode waited for the entire LLM response to finish, then sent one large `/api/ai/voice/synthesize` request (`en_long`: `6,836 ms`, `373,050 B` WAV), instead of pipelining sentence-level synthesis during SSE streaming and prefetching the next sentence.
5. **No Voice Context Budget (`AICopilotOrchestrator.php` / `ConversationMemoryService.php`):** Voice turns carried the full 14–16-message conversation history (`2,955` input tokens on `bn_sales_tool`), inflating LLM TTFT and generating verbose markdown replies unsuitable for rapid TTS.
6. **Live Voice Sequential Startup, Sequential Tool Execution & Jittery Web Audio (`LiveVoiceClient.js`):**
   - `start()` waited for `POST /api/ai/voice/live/session` (`3,343 ms` BEFORE) **before** calling `navigator.mediaDevices.getUserMedia()` or initializing `AudioContext`.
   - Default browser sample rates (e.g., 48 kHz) used nearest-neighbor downsampling and dropped mic stream across reconnects.
   - Multi-tool Gemini Live function calls executed sequentially instead of `Promise.all(...)` (`568 ms + 631 ms = 1,199 ms` BEFORE).
7. **HTTP 429 Retry Amplification + Missing Google Cloud Exception `$previous` TypeError (`VoiceService.php`, `AIFallbackManager.php`, `GoogleCloudVoiceProvider.php`):**
   - Both `VoiceService` and `AIFallbackManager` slept and retried the same rate-limited candidate on `HTTP 429`, turning instant upstream rate-limit rejections into `1,247–1,439 ms` stalls BEFORE failure.
   - `GoogleCloudVoiceProvider.php` (lines 48 and 80) passed a `ConnectionException` as argument #5 (`bool $sensitive = false`) instead of argument #6 (`?Throwable $previous`) to `new AIProviderException(...)`, causing a PHP `TypeError` crash on network timeout.
8. **Voice Routes Double-Throttled Inside `throttle:ai-chat` (`routes/api.php`):** `/api/ai/voice/*` sat inside `throttle:ai-chat` (`ai_security_chat_rate_limit = 20/min` in QA `sadmin_settings`), overriding `AI_VOICE_RATE_LIMIT=30` and prematurely returning `429 Too Many Attempts.` (`29 ms`) during mixed chat + voice + Live Voice bursts.
9. **Upstream Gemini Free-Tier TTS Quota (`10 req/day`, `~3 RPM`) & Uncached Repeats (`gemini-2.5-flash-preview-tts`):** Observed directly in QA `AiErrorLog` (`limit: 10, model: gemini-2.5-flash-tts, Generate content requests per day limit exceeded on Free Tier`), causing uncached repeated greetings/alerts to fail with HTTP 429 until micro-cache + browser `speechSynthesis` fallback were added.
10. **Model-Specific `thinkingConfig` Incompatibility Discovered in QA Telemetry (`GeminiVoiceProvider.php`):** During intermediate testing, sending `thinkingConfig.thinkingBudget: 0` to `gemini-3.5-flash-lite` triggered `HTTP 400: Request contains an invalid argument.` (without the word `"thinking"` in the body), causing `632–950 ms` wasted 400s before falling back to `gemini-3.1-flash-lite`. Restricting `thinkingBudget: 0` to `gemini-2.5*` and falling back cleanly on any HTTP 400 when `thinkingConfig` is present eliminated this completely.

---

## 2. Pipeline Breakdown (BEFORE Evidence)

| Pipeline Stage | BEFORE Measured Latency | Root Cause Verified in Code/Telemetry |
|---|---|---|
| POS Baseline (`GET /api/today-sales-purchases-count`) | `22 ms` | Nginx / PHP-FPM / OPcache / MySQL / Redis healthy; DB/PHP infra is not slow |
| Browser Audio Capture + Submit | Manual stop + manual click | No `24 kbps` bitrate hint, no `AnalyserNode` silence auto-stop, manual send step |
| `voice_stt` (`POST /api/ai/voice/transcribe`) | `2,457–2,870 ms` (`avg 2,642 ms`) | Verbose prompt + uncached boot queries + larger payload |
| Streaming AI Chat (`POST /api/ai/conversations/{uuid}/stream`) | `ttft: 2,457–6,724 ms`, `total: 2,463–6,731 ms` | Non-streaming buffered path used whenever tools existed; `1,303–1,761 ms` PHP/RBAC/setting query overhead |
| AI Tool Execution (Chat & Live Voice) | Live tools: `568 ms` & `631 ms` (`1,199 ms` seq) | Repeated `sadmin_settings`, `AgentRegistry`, RBAC, warehouse scope queries + sequential client dispatch |
| `voice_tts` (`POST /api/ai/voice/synthesize`) | `4,097–6,836 ms` (200), `1,247–1,439 ms` (429) | Full-reply blocking wait, zero repeat micro-cache, redundant retry delay on HTTP 429, Gemini preview TTS free-tier `10 req/day` / `~3 RPM` limit |
| Live Voice Session Start (`POST /api/ai/voice/live/session`) | `3,343 ms` | Uncached settings/RBAC/tool-schema/AgentRegistry DB boot before minting ephemeral token; client serialized mic + WebSocket |
| End-to-End Turn (`e2e_en` / `e2e_bn`) | `11,747 ms` / `10,496 ms` (`avg 11,122 ms`) | Serialized STT -> buffered AI+Tools -> retry-delayed TTS |

---

## 3. Provider & Cost Review (Bangla + English)

> **Policy Note:** No API keys, provider selections, billing plans, or production routes were altered. Changing models/providers or upgrading quotas requires explicit approval.

### Currently Active in QA (`AiProvider` id=2: `gemini`, `timeout=30`, `max_retries=1`)
- **`copilot_chat` & `voice_stt`:** `gemini-3.5-flash-lite` (fallback `gemini-3.1-flash-lite`)
  - **Observed STT accuracy & latency (post-fix):** Bangla `1,740 ms` (`"আজকে মোট বিক্রি কত?"`), English short `1,836 ms`, English long `1,633 ms`. Good Bangla/English accuracy on free tier with zero HTTP 400 after removing incompatible `thinkingBudget: 0`.
  - **Observed Streaming AI latency (post-fix):** Direct Bangla `1,402 ms`, Direct English `1,196 ms`, Tool-calling English `1,927 ms`, Tool-calling Bangla `2,388 ms`.
- **`voice_tts`:** `gemini-2.5-flash-preview-tts` (no active fallback configured on QA)
  - **Finding:** Produces natural Bangla/English PCM->WAV (`92–373 KB`), **but** is slow (`4.1–6.8 s` per call) and severely throttled on Gemini Free Tier (**10 requests/day**, ~3 RPM in observed QA `AiErrorLog`). Completely unsuitable as sole TTS provider for active POS stores on free tier.
- **`voice_live`:** `gemini-2.5-flash-native-audio-latest`
  - **Finding:** True bidirectional low-latency speech-to-speech over `BidiGenerateContentConstrained` WebSocket once session starts (`779 ms` server session mint + parallel client start). Tool callbacks execute in `130–202 ms`.

### Recommended Provider & Tier Decisions (Approval Required Before Switching)
| Capability | Current QA Route | Bottleneck / Cost Finding | Recommended Option (Requires Approval) |
|---|---|---|---|
| **Voice TTS (High Volume / Low Latency)** | `gemini-2.5-flash-preview-tts` (Free Tier: 10 RPD, `4.1–6.8 s`) | Daily cap exhausted in <10 turns; multi-second synthesis latency | 1) **Primary option (Paid API):** Configure Google Cloud TTS (`Standard`/`WaveNet`, `bn-IN` & `en-US`, ~`$4/1M chars`, `<400 ms` MP3) or OpenAI `tts-1` / `gpt-4o-mini-tts` (English) with fallback to Gemini/Browser TTS. <br>2) **Zero-cost interim:** Already implemented client `window.speechSynthesis` fallback on `429`/`503` + 10-min server cache for short prompts `<=400` chars. |
| **Voice STT (High Volume / Bangla)** | `gemini-3.5-flash-lite` (`1.6–1.8 s`) | Solid accuracy; ~1.6–1.8s minimum due to LLM multimodal inference | Keep `gemini-3.5-flash-lite` (paid tier removes RPM/RPD caps), or evaluate Groq `whisper-large-v3-turbo` (`groq` inactive in QA; paid/key required, typically `<500 ms` on audio). Verify Bangla punctuation quality vs Gemini before switching. |
| **Live Bidirectional Voice** | `gemini-2.5-flash-native-audio-latest` | Best conversational UX (single roundtrip audio+audio); constrained by free-tier concurrent/RPM quotas in production | Keep on paid Gemini tier with fallback to pipelined SSE + client STT/TTS (`CopilotDrawer`). |
