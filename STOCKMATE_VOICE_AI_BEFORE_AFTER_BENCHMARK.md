# StockMate Voice AI Before/After Benchmark Report

> **Environment:** Local Docker QA (`http://127.0.0.1:8095`) on `feature/stockmate-ai-copilot` (`f237d9b`).
> **BEFORE Run:** `2026-12-31T04:34:53.257Z` (`bench_before.json`).
> **AFTER Run:** `2026-12-31T04:45:07.881Z` (`bench_after.json`) + Supplemental `voice_mode`/Parallel Live run (`2026-12-31T04:46:46Z`).
> **Methodology:** Identical synthesized WAV audio clips (`en_short`: `102,330 B`, `en_long`: `373,050 B`, `bn_short`: `92,730 B`) and identical English & Bangla prompts run sequentially against live Gemini endpoints configured in QA (`gemini-3.5-flash-lite`, `gemini-2.5-flash-preview-tts`, `gemini-2.5-flash-native-audio-latest`). All values below are directly observed tool outputs.

---

## 1. Executive Comparison Summary

| Metric / Stage | BEFORE (ms) | AFTER (ms) | Delta | Speedup |
|---|---:|---:|---:|---:|
| **Live Voice Start (`POST /voice/live/session`)** | `3,343` | `779` | **`-2,564 ms`** | **`4.29x` (`-76.7%`)** |
| **Live Tool 1 (`get_sales_summary`)** | `568` | `171` | **`-397 ms`** | **`3.32x` (`-69.9%`)** |
| **Live Tool 2 (`get_inventory_alerts`)** | `631` | `130` | **`-501 ms`** | **`4.85x` (`-79.4%`)** |
| **Live 2 Tools Total (Seq BEFORE vs Parallel AFTER)** | `1,199` | `202` | **`-997 ms`** | **`5.94x` (`-83.2%`)** |
| **Live Voice End (`POST /voice/live/session/.../end`)** | `328` | `129` | **`-199 ms`** | **`2.54x` (`-60.7%`)** |
| **STT Average (EN Short/Long + BN Short)** | `2,642` | `1,736` | **`-906 ms`** | **`1.52x` (`-34.3%`)** |
| **STT P95** | `2,870` | `1,836` | **`-1,034 ms`** | **`1.56x` (`-36.0%`)** |
| **Stream AI TTFT (P50 / P95 / Avg)** | `2,786 / 6,724 / 3,758` | `1,386 / 2,372 / 1,713` | **`-1,400 / -4,352 / -2,045 ms`** | **`-50.3% / -64.7% / -54.4%`** |
| **Stream AI Total (P50 / P95 / Avg)** | `2,794 / 6,731 / 3,765` | `1,402 / 2,388 / 1,728` | **`-1,392 / -4,343 / -2,037 ms`** | **`-49.8% / -64.5% / -54.1%`** |
| **PHP/DB Request Overhead (`total - server`)** | `1,303–1,761` | `175–204` | **`-1,128 to -1,557 ms`** | **`~7.5x` (`-84% to -89%`)** |
| **End-to-End Voice Turn Avg (Audio -> STT -> AI -> TTS check)** | `11,122` | `4,242` | **`-6,880 ms`** | **`2.62x` (`-61.9%`)** |
| **TTS 429 Fail-Fast Avg (upstream cap hit)** | `1,348` (`1,247–1,439`) | `486` (`411–630`) | **`-862 ms`** | **`2.77x` (`-63.9%`)** |
| **POS Non-Interference (`GET /today-sales-purchases-count`)** | `22` baseline / `47` avg under voice | `16` baseline / `42` avg under voice | **`-5 to -6 ms`** | **All `200`, zero blocking** |

---

## 2. Detailed Stage-by-Stage Measurements

### A. Speech-to-Text (`POST /api/ai/voice/transcribe`, `gemini-3.5-flash-lite`)

| Clip | Size (bytes) | BEFORE Total | AFTER Total | Delta | Transcript Fidelity Verified |
|---|---:|---:|---:|---:|---|
| `en_short` | `102,330` | `2,599 ms` | `1,836 ms` | **`-29.4%`** | `"What are today's total sales?"` (`en`, exact) |
| `en_long` | `373,050` | `2,870 ms` | `1,633 ms` | **`-43.1%`** | Full 21-word warehouse/revenue sentence (`en`, exact) |
| `bn_short` | `92,730` | `2,457 ms` | `1,740 ms` | **`-29.2%`** | `"আজকে মোট বিক্রি কত?"` (`bn`, accurate Bangla script) |
| **Summary** | — | Min `2,457` / P50 `2,599` / P95 `2,870` / Avg `2,642 ms` | Min `1,633` / P50 `1,740` / P95 `1,836` / Avg `1,736 ms` | **`-34.3% avg`** | `100%` HTTP 200 |

### B. Streaming Chat & Tool Calling (`POST /api/ai/conversations/{uuid}/stream`)

| Scenario | Lang | Metric | BEFORE (`ms`) | AFTER (`ms`) | Delta | Notes |
|---|---|---|---:|---:|---:|---|
| `en_help_direct` | EN | TTFT / Total | `2,457` / `2,463` | `1,180` / `1,196` | **`-52.0%` / `-51.4%`** | Server LLM `1,091 -> 1,013 ms`; PHP overhead `1,372 -> 183 ms` |
| `en_sales_tool` | EN | Tool 1 / TTFT / Total | `2,042` / `3,064` / `3,071` | `850` / `1,913` / `1,927` | **`-58.4%` / `-37.6%` / `-37.3%`** | Invoked `get_sales_summary`; PHP overhead `1,303 -> 204 ms` |
| `bn_help_direct` | BN | TTFT / Total | `2,786` / `2,794` | `1,386` / `1,402` | **`-50.3%` / `-49.8%`** | Server LLM `1,391 -> 1,227 ms`; PHP overhead `1,403 -> 175 ms` |
| `bn_sales_tool` | BN | Tool 1 / TTFT / Total | `2,834` / `6,724` / `6,731` | `1,248` / `2,372` / `2,388` | **`-56.0%` / `-64.7%` / `-64.5%`** | PHP overhead `1,761 -> 201 ms`; `2,955` input tokens |

**Supplemental `voice_mode: true` & Multi-Turn Comparison (Observed `04:46:46Z`):**
- Same EN prompt (`voice_mode: false`): `ttft: 1,499 ms`, `total: 1,989 ms`.
- Same EN prompt (`voice_mode: true`): `ttft: 1,270 ms` (`-15.3%`), **`total: 1,279 ms` (`-35.7%`)** (true streaming + concise spoken cap).
- Turn 5 of multi-turn Bangla conversation (`voice_mode: true`, tool-calling): `ttft: 3,413 ms`, `total: 3,421 ms` (HTTP `200`).

### C. End-to-End Voice Turn (`STT -> Stream AI -> TTS`)

| Turn | Stage Breakdown BEFORE (`ms`) | BEFORE Total | Stage Breakdown AFTER (`ms`) | AFTER Total | Delta |
|---|---|---:|---|---:|---:|
| `e2e_en` | STT `4,557` + AI `5,784` + TTS `1,405` (429) | **`11,747 ms`** | STT `1,488` + AI `2,357` + TTS `464` (429 fail-fast -> browser TTS fallback) | **`4,310 ms`** | **`-63.3%`** |
| `e2e_bn` | STT `1,857` + AI `7,389` + TTS `1,249` (429) | **`10,496 ms`** | STT `1,787` + AI `1,967` + TTS `420` (429 fail-fast -> browser TTS fallback) | **`4,174 ms`** | **`-60.2%`** |

### D. Text-to-Speech (`POST /api/ai/voice/synthesize`, `gemini-2.5-flash-preview-tts`) & Quota Reality

- **BEFORE (First 3 calls within Google Free-Tier Daily Limit of 10 req/day):**
  - `en_short` (`29` chars -> `102,330 B` WAV): **`4,097 ms`** (`200`)
  - `en_long` (`135` chars -> `373,050 B` WAV): **`6,836 ms`** (`200`)
  - `bn_short` (`20` chars -> `92,730 B` WAV): **`4,416 ms`** (`200`)
  - `bn_long` (`93` chars): `1,439 ms` (`429`), `en_short_repeat`: `1,357 ms` (`429`), `bn_short_repeat`: `1,247 ms` (`429`).
- **AFTER:**
  - Google Cloud's free-tier quota on `gemini-2.5-flash-tts` (**10 requests/day total**) remained exhausted in QA (`AiErrorLog` exact error: `limit: 10, model: gemini-2.5-flash-tts, Generate content requests per day limit exceeded on Free Tier`).
  - Therefore `tts_repeat` and `AFTER` TTS calls could not hit live upstream `200` on the same free API key, **but** our fail-fast 429 optimization eliminated wasted retry stalls (`1,247–1,439 ms` -> **`411–630 ms`**, `-63.9%` avg) and frontend `CopilotDrawer.jsx` seamlessly hands spoken audio off to `window.speechSynthesis` so voice output never hangs.
  - Note: Cache micro-caching (`ai:voice_tts:v1:...` for phrases `<= 400` chars) and `voice_tts` behavior with mocked upstream `200` + `429` fail-fast are verified in `Phase11VoiceAiTest` and `Phase17VoiceLatencyOptimizationTest`.

### E. Live Voice Session & Parallel Tools (`POST /api/ai/voice/live/*`)

| Step | BEFORE (`ms`) | AFTER Single (`ms`) | AFTER Parallel (`Promise.all`, `ms`) | Delta |
|---|---:|---:|---:|---:|
| Ephemeral Session Start | `3,343` (`200`) | `779` (`200`) | `687` (`200`) | **`-76.7% to -79.4%`** |
| `get_sales_summary` tool callback | `568` (`200`) | `171` (`200`) | `202` (`[200, 200]` both combined) | **`-69.9%` single / `-83.2%` pair** |
| `get_inventory_alerts` tool callback | `631` (`200`) | `130` (`200`) | *(included in `202` above)* | **`-79.4%`** |
| Session End + Telemetry Persist | `328` (`200`) | `129` (`200`) | `131` (`200`) | **`-60.1% to -60.7%`** |

### F. Concurrent POS Non-Interference & QA Container Resource Usage

- **Concurrent Check (`POS` during simultaneous `2x` voice bursts):**
  - BEFORE: `pos_baseline_ms: 22 ms`, `pos_during_voice`: `29–73 ms` (`p50: 31 ms, p95: 73 ms, avg: 47 ms`, `4/4 HTTP 200`).
  - AFTER: `pos_baseline_ms: 16 ms`, `pos_during_voice`: `25–60 ms` (`p50: 36 ms, p95: 60 ms, avg: 42 ms`, `4/4 HTTP 200`).
- **Docker Container Stats (`docker stats --no-stream`):**
  - `stockmate_qa_app`: `1.47% CPU`, `107 MiB / 7.748 GiB (1.35%)`
  - `stockmate_qa_mysql`: `0.87% CPU`, `590.5 MiB / 7.748 GiB (7.44%)`
  - `stockmate_qa_redis`: `0.93% CPU`, `42.52 MiB / 7.748 GiB (0.54%)`
  - `stockmate_qa_nginx`: `0.00% CPU`, `21.71 MiB / 7.748 GiB (0.27%)`
  - *Capacity honesty note:* Single-host QA concurrency was tested cleanly with concurrent POS + dual voice bursts; high-volume load tests (e.g., 50–100 concurrent users) were **not** run and must not be assumed without dedicated load testing.
