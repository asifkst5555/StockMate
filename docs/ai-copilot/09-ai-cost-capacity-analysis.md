# 09 — AI Cost, Capacity & Infrastructure Analysis

> **Target Production Infrastructure:** OVH VPS (`4 vCPU`, `8 GB RAM`, **No GPU**).
> **Future Concurrency Target:** ~`100` simultaneous active users.
> **Scope Disclaimer:** Figures below are **engineering estimates and capacity assumptions** derived from StockMate's verified runtime (`PHP 8.2`, `Laravel 10`, `database` queue, `file` cache/session in `.env.example`). Guaranteed production capacity **cannot** be claimed until load testing is executed on staging/target hardware.

---

## 1. Infrastructure & Concurrency Analysis (OVH 4 vCPU / 8 GB RAM)

### 1.1 Bottleneck 1: PHP-FPM Worker Exhaustion During Streaming (SSE)
- **Risk:** In classic PHP-FPM (`sync` blocking I/O), each open SSE chat stream holds **1 PHP-FPM worker** for the entire duration of the LLM response (`3–15 seconds`) and consumes `~30–50 MB` RAM per PHP-FPM child process.
- **Math for 8 GB RAM VPS:**
  - OS + MySQL/MariaDB (`~2.0–2.5 GB`) + Nginx + Redis + Queue Workers (`~0.8 GB`) leaves `~4.5–5.0 GB` for PHP-FPM.
  - At `~45 MB/worker`, safe `pm.max_children` is `~60–80` workers (already tight if POS checkout traffic shares the same pool!).
  - **100 simultaneous open SSE connections at 10s average duration** would saturate 60–80 PHP-FPM workers and **starve normal POS `/api/sales` requests** if unmitigated!

### 1.2 Mitigation Strategy (Mandatory for 100-User Target)
1. **Separate PHP-FPM Pool or Worker Isolation (Recommended):** Dedicated Nginx location `/api/ai/` routed to a bounded `php-fpm-ai` pool (e.g., `pm.max_children = 35`) so normal POS checkout (`php-fpm-pos` pool) **can never be starved** by slow LLM streams.
2. **Release Session/Lock Early:** API routes use stateless Sanctum tokens (`auth:sanctum`); call `session_write_close()` if any session exists before opening SSE streams, and never hold DB transactions open during LLM HTTP calls.
3. **Cache & Queue Driver Upgrade on VPS:** Switch `.env` on OVH VPS from `CACHE_DRIVER=file` / `QUEUE_CONNECTION=database` (shared-hosting fallback) to **Redis** (`CACHE_DRIVER=redis`, `QUEUE_CONNECTION=redis`) + **Supervisor** (`2–4` persistent `php artisan queue:work` processes on dedicated `ai` queue) so background summarization, usage aggregation, and scheduled reports never compete with POS checkout.
4. **Laravel Octane / Swoole (Optional Future Scale):** If AI concurrency grows beyond `50–100` concurrent SSE streams on 4 vCPU, Laravel Octane (Swoole/FrankenPHP) or an async Node/Go SSE proxy can handle hundreds of concurrent streams in `< 500 MB` RAM.
5. **Short Request Timeouts & Fast TTFT Models:** Set primary chat model to fast inference (`< 2.5s` TTFT, `< 8s` total stream), max output `1000–1500` tokens, and hard HTTP timeout `30s`.

### 1.3 Bandwidth Estimate (100 Active Users)
- **Text SSE Chat:** ~`2–5 KB` per reply -> 100 concurrent replies/10s ≈ `< 0.5 Mbps` (negligible).
- **Voice STT Uploads:** ~`100–250 KB` per 15s Opus/WebM voice clip; 20 concurrent uploads ≈ `3–4 Mbps` burst.
- **Voice TTS Audio:** ~`80–200 KB` MP3 per reply -> `< 2 Mbps` burst. Easily within standard OVH VPS `500 Mbps–1 Gbps` NIC.

---

## 2. External Provider Rate Limits & Quotas
- **RPM / TPM Constraints:** At `100` simultaneous users averaging `3` requests/min = `300 RPM` and `~2,500` tokens/req = `750,000 TPM` peak.
  - Entry-level free/Tier-1 API keys (e.g., Groq free tier or OpenAI Tier 1) will hit `429 Too Many Requests` at `300 RPM`.
  - **Mitigation:** Multi-provider load spreading + `AIFallbackManager` (e.g., Primary OpenAI Tier 2+/Gemini Paid -> Secondary Groq/OpenRouter) + per-user rate limit (`15 req/min`) + response caching for identical static/help queries.

---

## 3. Cost Modeling Scenarios *(Illustrative Estimates — Configurable in Admin)*

*Assumptions (illustrative blended rates; actual costs depend on configured provider pricing in `ai_models`):*
- Average Copilot turn (with tool schema + 6-turn history + 1 tool result + 300-token answer): **~2,200 input tokens + 350 output tokens**.
- Active store usage: `1,000` AI turns/month (moderate) vs `5,000` AI turns/month (heavy).

| Scenario | Blended Model Tier | Approx. Input / Output Rate (per 1M) | Est. Cost / Turn | Est. Cost / 1,000 Turns | Est. Cost / 5,000 Turns |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **Economy / Fast** | `gemini-2.5-flash` / `gpt-4o-mini` | ~$0.15 in / ~$0.60 out | ~$0.00054 | **~$0.54** | **~$2.70** |
| **Balanced Reasoning** | `gpt-4.1-mini` / `gemini-2.5-flash` | ~$0.40 in / ~$1.60 out | ~$0.00144 | **~$1.44** | **~$7.20** |
| **Premium Reasoning** | `claude-3-5-sonnet` / `gpt-4o` | ~$3.00 in / ~$15.00 out | ~$0.01185 | **~$11.85** | **~$59.25** |
| **Voice Add-On (100 min STT + 50k TTS chars)** | Whisper / OpenAI TTS | ~$0.006/min STT + ~$0.015/1k chars TTS | — | **~$1.35** | — |

### Cost Control Mechanisms Built Into StockMate
1. **Feature-Tiered Routing:** Route `copilot_chat` and `conversation_summarizer` to Economy/Fast tier (`~$0.54/1k turns`); reserve Premium tier strictly for explicit `analytics_reasoning` or Enterprise plans.
2. **Rolling Summary Memory:** Caps conversation history window at last `8–10` messages + compact `200`-token summary so input token cost stays flat regardless of chat length.
3. **Hard Budget Guards:** Per-plan monthly token/USD allowances + per-store hard caps + global circuit cap with automated `80%` / `95%` Super Admin alerts.
