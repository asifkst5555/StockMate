# 04 — Super Admin AI Management Panel Specification

> **Integration Target:** StockMate Super Admin SPA (`resources/pos/src/SuperAdminApp.js`, `adminRoutes.js`, `asideConfig.js` -> `adminMenu`) and Laravel `routes/sadmin.php` (`role:superadmin`).
> **Visual Alignment:** Uses StockMate's existing Bootstrap 5 + `--sm-primary` (`#F97316`) / `--sm-navy` (`#092B48`) Super Admin card/table/tab design system.

---

## 1. Navigation & Menu Structure

Add a dedicated `AI Management` submenu group inside `adminMenu` (`resources/pos/src/config/asideConfig.js`) under `Platform Control` (permission: `superadmin` only):

```text
AI Management (/admin/ai/*)
├── AI Dashboard          (/admin/ai/dashboard)
├── Providers & API Keys  (/admin/ai/providers)
├── Models & Pricing      (/admin/ai/models)
├── Routing & Fallback    (/admin/ai/routing)
├── Default & Feature AI  (/admin/ai/feature-settings)
├── Prompts & Guardrails  (/admin/ai/prompts)
├── Agents & Tools        (/admin/ai/agents-tools)
├── Voice AI Settings     (/admin/ai/voice)
├── Usage & Cost Analytics(/admin/ai/usage)
├── Budgets & Quotas      (/admin/ai/budgets)
├── Error & Audit Logs    (/admin/ai/logs)
└── Security Settings     (/admin/ai/security)
```

*(Implemented in React as a clean tabbed/sub-navigated workspace or dedicated submenu entries matching StockMate's existing `Modules & Entitlements` and `Billing & Subscriptions` patterns, lazy-loaded in webpack chunk `superadmin-ai`.)*

---

## 2. Screen-by-Screen Functional Specification

### 2.1 AI Dashboard (`/admin/ai/dashboard`)
- **KPI Cards:** Active Providers / Healthy Count, Total Requests (24h / 30d), Input + Output Tokens, Estimated Cost (USD), Error Rate (%), Fallback Trigger Rate (%), P95 Latency (ms).
- **Charts (ECharts):** Daily token consumption & cost trend (30d), provider distribution breakdown, top-consuming stores/tenants.
- **Quick Health Matrix:** Live status pills (`Healthy`, `Degraded`, `Circuit Open`, `Disabled`) per configured provider with one-click **Test All Connections**.

### 2.2 Provider & API Configuration (`/admin/ai/providers`)
- **CRUD Table:** Provider Name, Driver (`openai`, `gemini`, `anthropic`, `openai_compatible`, `custom`), Base URL, Status Toggle (`is_active`), Health Status, Last Tested At, Key Configured Badge (`Configured` / `Not Set`).
- **Add/Edit Modal:**
  - `name`, `slug`, `driver`, `base_url`
  - `api_key`: password input; **never returned in GET payloads**. API returns `api_key_configured: bool` and `api_key_masked: "sk-...4f9a"` (last 4 chars only, matching/extending `SadminSettingAPIController::getPaymentSettings()`). Supports explicit **Rotate Key** and **Clear Key** actions.
  - `timeout_seconds` (default 30, range 5–120), `max_retries` (default 1, range 0–3), `organization_id` / `custom_headers_json` (encrypted).
  - **Test Connection Button:** Calls `POST /api/sadmin/ai/providers/{id}/test` with minimal 1-token health check, reporting HTTP status, latency ms, and sanitized error message.

### 2.3 Model Management & Pricing (`/admin/ai/models`)
- **Model Registry Table:** Linked Provider, Model ID (`gpt-4o-mini`, `gemini-2.5-flash`, `claude-3-5-sonnet-latest`, etc.), Display Name, Capabilities (`chat`, `streaming`, `tools`, `vision`, `stt`, `tts`), Context Window, Max Output Tokens, Input Cost / 1M tokens, Output Cost / 1M tokens, Audio Cost / min, Active Toggle.
- **Model Sync / Manual Entry:** Allows Super Admin to update pricing metadata whenever provider pricing changes without code deployments.

### 2.4 Default AI Settings & Feature-Specific Routing (`/admin/ai/feature-settings` & `/admin/ai/routing`)
- **Global Defaults:** Default Chat Provider/Model, Default Temperature (`0.0–1.0`), Default Max Output Tokens, Streaming Enabled (`bool`), Default Request Timeout.
- **Feature-Specific Matrix:** Independent primary model + fallback chain (Priority 1, Priority 2, Priority 3) + temperature + max_tokens per StockMate feature key:
  - `copilot_chat` (General store copilot)
  - `analytics_reasoning` (Profit/sales/expense deep queries)
  - `report_summary` (Executive report summarization)
  - `draft_generation` (Product/purchase draft assistance)
  - `conversation_summarizer` (Background cheap model for rolling summaries)
  - `voice_stt` (Speech-to-text Bangla/English)
  - `voice_tts` (Text-to-speech Bangla/English)

### 2.5 Prompt Management (`/admin/ai/prompts`)
- **Versioned System Prompts:** Edit base StockMate Copilot instructions, per-agent prompt templates, Bangla/English bilingual instruction rules, and safety disclaimers.
- **Preview & Rollback:** Stores `version` history (`ai_prompt_templates`) so Super Admin can roll back a prompt change without touching code.
- **Toggleable Guardrails:** Enforce grounded-numbers-only rule, disallow SQL/code disclosure, strip `<think>` blocks, response conciseness rules.

### 2.6 Agent & Tool Management (`/admin/ai/agents-tools`)
- **Agent Toggle List:** Enable/disable each specialized agent (`Sales Analyst`, `Inventory Agent`, `Product Assistant`, `Purchase Agent`, `Expense Analyst`, `Customer Insights`, `Report Agent`, `General Assistant`), set allowed tools per agent, and inspect required StockMate RBAC permissions.
- **Tool Governance Table:** Tool Key, Mode (`read` / `write_draft`), Required Permission, Required Plan Feature, Confirmation Required (`bool`), Rate Limit / min, Active Toggle.

### 2.7 Voice AI Settings (`/admin/ai/voice`)
- Global Voice Enable/Disable, Supported Languages (`en`, `bn`, `auto`), STT Provider/Model, TTS Provider/Model, Default Voices (English + Bangla), Max Audio Upload Size (MB), Max Recording Duration (seconds, e.g. 60s), Auto-Play Spoken Replies Default (`off` by default for POS quietness).

### 2.8 Usage Analytics, Cost Management & Budgets (`/admin/ai/usage` & `/admin/ai/budgets`)
- **Usage Explorer:** Filter by date range, Store/Tenant, User, Provider, Model, Feature, Status (`success`, `error`, `fallback`, `budget_blocked`). Export CSV.
- **Budget & Quota Controls:**
  - **Global Monthly Spend Cap (USD)** + alert threshold % (e.g., 80%, 95%) -> notifies Super Admin via `NotificationService`.
  - **Per-Plan AI Quotas:** Monthly requests, monthly token cap, daily voice minutes, max concurrent/minute rate, `ai_copilot` / `ai_actions` / `ai_voice` flags.
  - **Per-Store Budget Overrides:** Custom monthly USD cap, daily request limit, or emergency AI kill-switch per store/tenant.

### 2.9 Error Logs & Security Settings (`/admin/ai/logs` & `/admin/ai/security`)
- **Error Logs:** Timestamp, Store ID, User ID, Feature, Provider, Model, Error Code, Latency, Sanitized Exception Message (never logs prompts with sensitive PII or raw API keys).
- **Security Controls:** Prompt max character limit, per-user rate limit (`req/min`), max tool hops per turn, PII/secret redaction toggles, audit retention days (`ai_retention_days`), conversation auto-purge policy, confirmation expiry minutes (`15m`).

---

## 3. Super Admin API Endpoints (`routes/sadmin.php` under `role:superadmin`)

| Method | URI | Purpose |
| :--- | :--- | :--- |
| `GET` | `/api/sadmin/ai/dashboard` | KPI metrics, provider health, 30d usage series |
| `GET/POST` | `/api/sadmin/ai/providers` | List / create provider (secrets masked on GET) |
| `PUT/DELETE` | `/api/sadmin/ai/providers/{id}` | Update / delete provider |
| `POST` | `/api/sadmin/ai/providers/{id}/toggle` | Enable / disable provider |
| `POST` | `/api/sadmin/ai/providers/{id}/rotate-key` | Rotate or clear encrypted API key |
| `POST` | `/api/sadmin/ai/providers/{id}/test` | Connectivity & latency check |
| `GET/POST/PUT` | `/api/sadmin/ai/models` | Manage models & token/audio pricing metadata |
| `GET/PUT` | `/api/sadmin/ai/routing` | Feature routing & fallback priority chains |
| `GET/PUT` | `/api/sadmin/ai/prompts` | Manage versioned agent/system prompts |
| `GET/PUT` | `/api/sadmin/ai/agents-tools` | Enable/disable agents, tools & confirmation policies |
| `GET/PUT` | `/api/sadmin/ai/voice-settings` | Global Bangla/English voice AI config |
| `GET/PUT` | `/api/sadmin/ai/budgets` | Global, per-plan, and per-store budgets/quotas |
| `GET` | `/api/sadmin/ai/usage` | Filterable usage & cost analytics |
| `GET` | `/api/sadmin/ai/logs` | Provider error logs & AI action audit trail |
| `GET/PUT` | `/api/sadmin/ai/security` | Rate limits, retention, redaction, guardrails |
