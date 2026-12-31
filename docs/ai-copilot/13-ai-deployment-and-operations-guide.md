# StockMate AI Copilot — Deployment, Operations, Load Testing & Rollback Guide (Phase 14–15)

**Branch:** `feature/stockmate-ai-copilot`  
**Target Server Profile:** OVH VPS (4 vCPU, 8 GB RAM, No GPU — external API inference only)  
**Target Future Concurrency Goal:** ~100 simultaneous active users (requires staging load validation before claiming production capacity)

---

## 1. Environment Variables (`.env.example` / `.env`)

Add the following variables cleanly (never commit secrets or API keys to Git):

```env
# Global AI Switch & Policy Guardrails
AI_COPILOT_ENABLED=true
AI_ALLOW_LOCAL_PROVIDERS=false
AI_ALLOW_STUB_FALLBACK=false

# Timeouts, Retries & Orchestration Bounds
AI_DEFAULT_TIMEOUT=30
AI_DEFAULT_MAX_RETRIES=1
AI_DEFAULT_TEMPERATURE=0.3
AI_DEFAULT_MAX_TOKENS=1200
AI_MAX_TOOL_HOPS=5
AI_MAX_INPUT_CHARS=4000
AI_STREAMING_ENABLED=true

# Circuit Breaker
AI_CB_FAILURE_THRESHOLD=5
AI_CB_WINDOW_SECONDS=60
AI_CB_OPEN_SECONDS=120

# Memory & Data Retention
AI_RECENT_WINDOW=10
AI_SUMMARIZE_AFTER=16
AI_RETENTION_DAYS=90
AI_ACTION_TTL_MINUTES=15

# Per-Tenant:User Rate Limits (req/min)
AI_CHAT_RATE_LIMIT=20
AI_VOICE_RATE_LIMIT=15

# Voice AI Guardrails
AI_VOICE_ENABLED=true
AI_VOICE_MAX_AUDIO_KB=10240
AI_VOICE_MAX_SECONDS=60
AI_VOICE_MAX_TTS_CHARS=1500
```

Provider API keys (OpenAI, Gemini, Anthropic, Groq Whisper, Custom OpenAI-compatible) are **stored encrypted in `ai_providers`** via **Super Admin → AI Management**, encrypted with `SadminSetting::encryptSecret()` (Laravel `Crypt` tied to `APP_KEY`), and masked on all API/UI responses.

---

## 2. Database Migration & Initial Seeding (Staging / Production)

Run strictly additive migrations (12 new tables, zero destructive schema changes to existing StockMate tables):

```bash
php artisan migrate --path=database/migrations/2026_12_30_100001_create_ai_providers_table.php
# Or standard additive migrate after maintenance/backup check:
php artisan migrate
```

Seed default disabled provider metadata, configurable pricing entries, feature routes, and SaaS feature registry entries:

```bash
php artisan db:seed --class=AiProviderDefaultsSeeder
php artisan db:seed --class=AiSaasModulesSeeder
```

---

## 3. Provider Configuration Guide (Super Admin)

1. Navigate to **Super Admin → AI Management → Providers**.
2. Enable desired providers (e.g., OpenAI, Gemini, Anthropic, Groq Whisper), paste the API key (stored encrypted; only masked hint shown afterward), and click **Test Connection**.
3. Under **Feature Routing**, assign:
   - `copilot_chat`: Primary fast model (e.g. `gpt-4o-mini` / `gemini-2.5-flash`) + Fallback model (`claude-3-5-haiku` / secondary provider).
   - `summarization`: Low-cost fast model for background conversation compression.
   - `voice_stt`: `whisper-large-v3-turbo` (Groq) or `whisper-1` (OpenAI) for Bangla (`bn`) and English (`en`).
   - `voice_tts`: OpenAI TTS or Google Cloud TTS (`bn-IN-Standard-A` / `en-US-Standard-F`).
4. Under **Budgets**, configure at least one `global` monthly USD cap (`hard_stop=true`, `alert_threshold_pct=80`) and per-plan/tenant limits.
5. Note: `AI_ALLOW_LOCAL_PROVIDERS=false` blocks loopback/private-IP endpoints (`127.0.0.1`, `169.254.169.254`, `.internal`, `.local`) at URL save time and runtime via `UrlSafetyValidator`.

---

## 4. OVH VPS (4 vCPU / 8 GB RAM) Queue, Redis & PHP-FPM Recommendations

SSE streaming holds one PHP worker open during a 2–15s AI completion. Isolate AI workers from core POS checkout so heavy AI traffic never starves `/api/sales` or barcode POS requests:

### A. Dedicated `php-fpm-ai` Pool
Add a separate FPM pool (`/etc/php/8.2/fpm/pool.d/stockmate-ai.conf`):
```ini
[stockmate-ai]
user = www-data
group = www-data
listen = /run/php/php8.2-fpm-ai.sock
pm = dynamic
pm.max_children = 16
pm.start_servers = 4
pm.min_spare_servers = 2
pm.max_spare_servers = 6
pm.max_requests = 300
request_terminate_timeout = 65s
```
Route `/api/ai/` and `/api/sadmin/ai/` in Nginx to `unix:/run/php/php8.2-fpm-ai.sock` with SSE buffering disabled:
```nginx
location ^~ /api/ai/ {
    proxy_buffering off;
    fastcgi_buffering off;
    gzip off;
    fastcgi_read_timeout 70s;
    include fastcgi_params;
    fastcgi_pass unix:/run/php/php8.2-fpm-ai.sock;
}
```
Leave `/api/` (POS checkout, inventory, sales) on the main `[www]` pool (`pm.max_children = 24+`).

### B. Redis & Queue Worker Supervisor
Ensure `CACHE_DRIVER=redis`, `SESSION_DRIVER=redis` (or existing), and run a dedicated summarization queue worker (`--queue=default`):
```ini
[program:stockmate-ai-worker]
command=php /var/www/stockmate/artisan queue:work --sleep=2 --tries=2 --timeout=60 --memory=128
autostart=true
autorestart=true
numprocs=2
```
Scheduler cron (`ai:purge-expired`) runs daily at `03:15` guarded by `RestoreOperationalGuard`.

---

## 5. 100-Simultaneous-User Load Testing Plan (Staging Only)

**Important Notice:** Offline mock tests confirm application logic correctness, NOT production 100-user VPS throughput. Complete staging load validation before advertising 100 simultaneous users:

1. **Test Scenarios (k6 / Locust against staging clone of 4 vCPU / 8 GB RAM VPS):**
   - **Scenario A (Sustained Mixed Traffic):** 100 virtual users: 80 running normal POS sales/inventory browsing + 20 active AI chat/voice turns every 20s (max ~15–20 concurrent SSE streams).
   - **Scenario B (Burst AI Stress):** 40 concurrent SSE streaming requests hitting `POST /api/ai/conversations/{uuid}/stream` against stubbed/sandbox provider delay (1.5s latency).
2. **Pass Thresholds:**
   - Core `POST /api/sales` p95 latency stays **< 250 ms** and **0% 5xx** errors throughout AI bursts.
   - `/api/ai/*` p95 time-to-first-token (TTFT) **< 1,500 ms**, zero PHP-FPM `max_children` exhaustion.
   - System RAM utilization stays **< 6.5 GB / 8 GB** (zero OOM kills), CPU < 80%.
   - Upstream provider RPM/TPM tier limits verified against burst traffic before production unlock.

---

## 6. Security Checklist

- [x] Identity (`user_id`, `tenant_id`, `store_id`, authorized `warehouse_ids`) derived exclusively server-side (`AICopilotContext::fromAuthenticatedUser`).
- [x] RBAC checked both at tool-schema generation AND tool execution (`ToolRegistry::execute`), plus action confirmation (`ConfirmationManager::confirm`).
- [x] Cashier (`view_pos_screen` only) blocked from `get_profit_and_loss`, `get_warehouse_valuation`, and redacted of `product_cost` / `margin_pct`.
- [x] Blind-closing cash drawer redaction delegated to `CashDrawerReportService`.
- [x] SSRF validation (`UrlSafetyValidator`) + encrypted API keys (`SadminSetting::encryptSecret`) + output secret/tag scrubbing (`OutputValidator`, `RedactionService`).
- [x] Confirmation-gated draft actions (`ai_action_proposals`) with row locks (`lockForUpdate`), 15-minute expiry, and replay prevention (`409 Conflict`).
- [x] Rate limiting (`throttle:ai-chat`, `throttle:ai-voice`, `Handler.php` returning HTTP `429`) + hard monthly/daily USD/token budgets (`AIBudgetGuard`).
- [x] Historical conversations & logs preserved cleanly when subscription entitlements or kill-switches disable AI.

---

## 7. Cost Control & Monitoring

- **Cost Monitor:** Super Admin → **AI Management → Usage Analytics & Dashboard** tracks tokens, audio seconds, TTS chars, and USD estimates per store/model/feature.
- **Emergency Kill Switch:** Set `AI_COPILOT_ENABLED=false` in `.env` (plus `php artisan config:cache`) or toggle **Global AI Enabled = Off** in Super Admin settings to halt external inference instantly with zero code changes and zero data loss.
- **Error Diagnostics:** Check Super Admin → **AI Management → Error Logs** (`ai_error_logs`, secret-redacted) and `storage/logs/ai-retention-cron.log`.

---

## 8. Troubleshooting Guide

| Symptom | Likely Cause | Fix |
| :--- | :--- | :--- |
| Launcher icon missing in UI | Store plan lacks `ai_copilot` entitlement | Enable `ai_copilot` in Plan Entitlements (`AiSaasModulesSeeder`) and reload `/api/config` |
| SSE streams arrive all at once | Nginx/FastCGI proxy buffering enabled | Add `fastcgi_buffering off; proxy_buffering off;` for `/api/ai/` |
| `429 budget_exceeded` | Global, tenant, or user monthly/daily limit reached | Review `ai_budget_rules` & `ai_usage_logs` in Super Admin → AI Management |
| `503 No active AI provider` | All configured providers disabled or keys missing | Configure/test API key in Super Admin → Providers |
| Mix build error on deploy node | System Node > v16 | Build assets using Node `v16.20.2` (`nvm use 16.20.2 && npm run prod`) |

---

## 9. Rollback Strategy

Because all AI changes are strictly modular (`app/Services/AI/`, `app/Http/Controllers/AI/`, `app/Http/Controllers/Sadmin/AI/`, `app/Models/AI/`, `resources/pos/src/components/AI/`, and 12 additive `2026_12_30_100001..100012` tables):

1. **Instant Feature Disable (Zero Downtime, Preserves Data):**
   - Toggle `ai_copilot_enabled = 0` in Super Admin → AI Management, OR set `AI_COPILOT_ENABLED=false`.
2. **Code Rollback:**
   - Checkout pre-AI release tag / `main` (`f237d9b`) and rebuild assets (`npm run prod`). Existing StockMate tables, sales, inventory, and POS registers remain untouched.
3. **Optional Database Rollback (Only if full schema removal desired):**
   ```bash
   php artisan migrate:rollback --path=database/migrations/2026_12_30_100012_create_ai_action_proposals_table.php
   # Repeat down in reverse order 100012 -> 100001 (drops only ai_* tables)
   ```
