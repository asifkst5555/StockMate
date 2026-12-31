# StockMate AI Copilot — Local Production-Like Docker QA Report

**Project:** `/Users/macminim4/Projects/StockMate`  
**Branch:** `feature/stockmate-ai-copilot` (base commit `f237d9b`, local uncommitted branch state preserved cleanly)  
**Date:** 2026-12-30  
**QA Verdict:** **LOCAL QA PASS** *(Staging and Production deployment remain explicitly blocked awaiting separate owner approval, live provider keys, and staging 100-user load verification.)*

---

## 1. Docker Environment & Container Status

An isolated production-like Docker Compose stack (`docker/docker-compose.qa.yml`, project `stockmate-ai-qa`) was provisioned using dedicated named volumes (`stockmate_qa_mysql_data`, `stockmate_qa_redis_data`, `stockmate_qa_bootstrap_cache`, `stockmate_qa_storage_logs`) and read-only container env mount (`docker/qa/.env.qa -> /var/www/html/.env:ro`).  
Host `.env`, existing local `mariadbd` (`3306`), and the existing `digital_inventory_pos_app` (`127.0.0.1:8000`) container remained completely untouched.

| Service | Container Name | Image | Status | Host Port Binding | Resource Snapshot |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `qa_app` | `stockmate_qa_app` | `stockmate-qa-php:8.2-fpm` (PHP 8.2, `pdo_mysql`, `redis`, `opcache`, `gd`, `intl`, `pcntl`, `zip`, `bcmath`) | Up (healthy) | `9000/tcp` (internal) | `0.01% CPU` / `67.37 MiB` |
| `qa_nginx` | `stockmate_qa_nginx` | `nginx:1.25-alpine` (`fastcgi_buffering off` for `/api/ai/`) | Up (healthy) | `127.0.0.1:8095->80/tcp` | `0.00% CPU` / `10.21 MiB` |
| `qa_mysql` | `stockmate_qa_mysql` | `mysql:8.0` (`8.0.46`) | Up (healthy) | `127.0.0.1:33086->3306/tcp` | `0.42% CPU` / `598.2 MiB` |
| `qa_redis` | `stockmate_qa_redis` | `redis:7-alpine` | Up (healthy) | `6379/tcp` (internal) | `2.55% CPU` / `11.22 MiB` |
| `qa_worker` | `stockmate_qa_worker` | `stockmate-qa-php:8.2-fpm` (`queue:work redis`) | Up | — | `0.13% CPU` / `42.46 MiB` |
| `qa_scheduler` | `stockmate_qa_scheduler` | `stockmate-qa-php:8.2-fpm` (`schedule:work`) | Up | — | `0.15% CPU` / `41.48 MiB` |

*(Teardown command when done inspecting: `docker compose -f docker/docker-compose.qa.yml down`)*

---

## 2. Local Application URL

- **Web / SPA URL:** `http://127.0.0.1:8095`
- **API Base URL:** `http://127.0.0.1:8095/api`
- **Super Admin AI Center:** `http://127.0.0.1:8095/admin/ai/dashboard`
- **Local Disposable QA Database:** `stockmate_ai_qa` (`127.0.0.1:33086`, non-production credentials)

---

## 3. MySQL Version & Strict SQL Mode

Verified inside `stockmate_qa_mysql`:
- **MySQL Version:** `8.0.46`
- **Active `@@sql_mode`:** `ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION`

---

## 4. Database Migration & Seeder Results

Ran cleanly against blank `stockmate_ai_qa` MySQL 8.0.46 database:
- **`php artisan migrate --force`:** All existing StockMate migrations and all 12 AI Copilot migrations (`2026_12_30_100001` through `2026_12_30_100012`) succeeded cleanly with zero SQL errors or FK constraint violations.
- **`php artisan db:seed --force`:** Seeded base StockMate countries, languages, permissions, roles, default stores/users (`superadmin@stockmate.com` and `admin@stockmate.com` QA accounts).
- **`php artisan db:seed --class=AiProviderDefaultsSeeder --force`:** Seeded 4 disabled providers (`openai`, `gemini`, `anthropic`, `groq`), 8 models, 7 feature routes (`copilot_chat`, `analytics_reasoning`, `report_summary`, `draft_generation`, `summarization`, `voice_stt`, `voice_tts`), and all 8 `ai_agent_configs` records. *(Note: enabled stub-mode / plan entitlements strictly inside the disposable QA DB for end-to-end verification without external API charges.)*
- **`php artisan db:seed --class=AiSaasModulesSeeder --force`:** Seeded `ai_suite` SaaS module, 4 features (`ai_copilot`, `ai_actions`, `ai_voice`, `ai_custom_instructions`), and 3 `saas_feature_dependencies`.
- **MySQL Strict-Mode Query Check:** All 12 AI business tools (`get_sales_summary`, `get_top_selling_products`, `get_inventory_alerts`, `get_stock_movements`, `get_warehouse_valuation`, `search_products_info`, `get_profit_and_loss`, `get_purchase_and_supplier_summary`, `get_expense_summary`, `get_customer_insights`, `get_cash_drawer_shifts`, `get_business_overview`) and `AiDashboardController::index()` executed with `ok=1` and HTTP `200` under `ONLY_FULL_GROUP_BY`.

---

## 5. Critical & High Audit Issue Reproduction vs Post-Fix Verification

Every issue flagged during the technical audit was empirically reproduced on live MySQL 8.0.46 prior to fixing, patched locally, and re-verified on MySQL 8.0.46 + PHPUnit + Live Chrome:

| Issue | Severity | Initial MySQL Reproduction (Pre-Fix) | Verified Result After Local Fix |
| :--- | :--- | :--- | :--- |
| **`ConfirmationManager::executeProductDraft()` MySQL FK failure** | Critical | `SQLSTATE[23000]: 1452 Cannot add or update a child row` (`products_product_category_id_foreign`, missing `product_code`, `product_unit`, `main_products`) | Creates tenant-scoped default category/unit/MainProduct if absent and saves inactive draft `products` (`is_active=0`); **`product_confirm_id=2 status=executed`** on MySQL + `purchase_items` inserted on PO drafts |
| **`VoiceProviderManager` capability filter mismatch** | Critical | `resolveStt()` & `resolveTts()` resolved `gpt-4o-mini` (`chat` model) instead of STT/TTS models | Fixed `resolveCandidates('voice_stt', 'stt')` and `('voice_tts', 'tts')`; resolves **`stt=gpt-4o-mini-transcribe`**, **`tts=gpt-4o-mini-tts`** |
| **`VoiceProviderManager` stub null-deref & `VoiceService::recordError()` unknown `$exception` arg** | Critical | Threw `ErrorException: Attempt to read property "driver" on null` and `recordError` had invalid `exception:` named arg | Null-safe stub guard + aligned `recordError()` args; **`voice_error_handled=upstream_502 logs=1`** cleanly written to `ai_error_logs` |
| **`AgentRegistry::resolve()` `is_enabled` mismatch & unseeded agents** | High | DB `AiAgentConfig` had `is_active`, causing `sales_analyst` to downgrade to **`general_assistant`**; `ai_agent_configs=0` | Checks `is_active`, loads active agent prompt templates, seeds all 8 agents; **`agents=8`**, **`agent_resolved=sales_analyst`** |
| **Summarizer & Voice route key mismatch** | High | `ConversationMemoryService` used `'summarization'`, seeder had `'conversation_summarizer'` & omitted voice routes | Standardized `'summarization'` across `config/ai.php` & seeder, added `'voice_stt'` & `'voice_tts'` |
| **`AIBudgetGuard` `SCOPE_PLAN` cross-tenant leak** | High | Plan-scoped rule blocked Store Admin A due to `$500` spend by unrelated tenant | `SCOPE_PLAN` now scopes `ai_usage_logs` by `$context->tenantId` |
| **Live Browser Bug: React Router v6 `:tab?` optional param on `/admin/ai/*`** | High (New Live UI Catch) | Chrome navigation to `/admin/ai/dashboard` silently redirected to `/admin/dashboard` because React Router v6 rejects `:tab?` | Split `adminRoutes.js` into `"ai"` + `"ai/:tab"`; `/admin/ai/dashboard` & `/admin/ai/prompts` render cleanly |
| **Tool lifecycle filters, runtime settings wiring, `CopilotDrawer` URLs & `.env.example`** | Medium | Sub-queries missed `lifecycle_state` / warehouse scope; `sadmin_settings` unused dynamically; hardcoded `/api/ai/...`; missing `.env.example` AI vars | Fixed tool queries, added `AIConfigurationService`, fixed `CopilotDrawer.jsx` `environment.URL` + proposal button state + 403/429 SSE JSON parsing, updated `.env.example` |

---

## 6. Fixes Applied (Files Modified & Created)

### Modified AI / Integration Files (Zero Unrelated Business Logic Changed)
- `app/Services/AI/Agents/ConfirmationManager.php`
- `app/Services/AI/Tools/ProposeProductDraftTool.php`
- `app/Services/AI/Tools/ProposePurchaseDraftTool.php`
- `app/Services/AI/Agents/AgentRegistry.php`
- `app/Services/AI/Voice/VoiceProviderManager.php`
- `app/Services/AI/Voice/VoiceService.php`
- `app/Services/AI/Usage/AIBudgetGuard.php`
- `app/Services/AI/Orchestration/AICopilotOrchestrator.php`
- `app/Services/AI/Memory/ConversationMemoryService.php`
- `app/Services/AI/Tools/PurchaseAndSupplierTool.php`
- `app/Services/AI/Tools/ExpenseSummaryTool.php`
- `app/Services/AI/Tools/InventoryHealthTool.php`
- `app/Http/Controllers/AI/CopilotConversationController.php`
- `app/Providers/RouteServiceProvider.php`
- `config/ai.php`
- `database/seeders/AiProviderDefaultsSeeder.php`
- `.env.example`
- `resources/pos/src/adminRoutes.js`
- `resources/pos/src/components/AI/CopilotDrawer.jsx`
- `tests/Feature/AI/Phase5ProviderInfrastructureTest.php`

### New Files Created
- `app/Services/AI/Config/AIConfigurationService.php` (centralized `sadmin_settings` + `config/ai.php` resolver)
- `tests/Feature/AI/Phase14AuditRemediationRegressionTest.php` (3 strict-schema, voice, agent & plan-budget regression tests)
- `docker/docker-compose.qa.yml`, `docker/qa/Dockerfile`, `docker/qa/.env.qa`, `docker/qa/mysql/my.cnf`, `docker/qa/nginx/default.conf` (isolated local QA Docker stack)
- `docs/ai-copilot/screenshots/01..06`, `07-sadmin-ai-dashboard.png`, `08-sadmin-ai-agents-prompts.png`

---

## 7. PHPUnit, Jest, Mix Build & Route Verification Results

| Check | Result | Notes |
| :--- | :--- | :--- |
| **`tests/Unit/AI`** (`phpunit`) | **4 / 4 PASS (18 assertions)** | Ran after all fixes |
| **`tests/Feature/AI`** (`phpunit`) | **34 / 34 PASS (268 assertions)** | Includes new `Phase14AuditRemediationRegressionTest` (3 tests); ran after all fixes |
| **AI Copilot Widget Jest** (`aiCopilotWidget.test.js`) | **4 / 4 PASS (1 suite)** | Ran after `CopilotDrawer.jsx` update |
| **Full Jest Suite** (`npm test -- --watchAll=false`) | **101 / 106 suites PASS (552 / 564 tests)** | Exact pre-existing baseline failure set (5 suites / 12 tests); **zero new regressions** |
| **Mix Production Build** (`webpack --mode=production`, Node `v16.20.2`) | **PASS (`0` webpack errors)** | Rebuilt `public/js/app.js` (1.8M), `ai-copilot-widget.7e6465ac.js`, `superadmin-ai.7e55cc0b.js`, `public/mix-manifest.json` |
| **Redis Queue Worker (`qa_worker`)** | **PASS (`27.82 ms`)** | `SummarizeAIConversationJob` consumed via Redis -> populated `rolling_summary` (`248` chars) in MySQL |
| **Scheduler (`qa_scheduler`) & CLI Retention** | **PASS** | `schedule:work` executed periodic tasks cleanly; `php artisan ai:purge-expired --days=90` succeeded |

---

## 8. Browser QA Screenshots & Live Findings

Executed headless Google Chrome (`puppeteer-core`) against `http://127.0.0.1:8095`:
- **Console Errors:** `0` | **Uncaught Page Errors:** `0` | **HTTP `>= 400` Network Errors:** `0`
- Verified Flows & Screenshots (`docs/ai-copilot/screenshots/`):
  - `01-login-page.png`: Clean SPA login screen (`1,077 ms`).
  - `02-dashboard-copilot-launcher.png`: Store Admin dashboard renders with animated orange/navy floating Copilot launcher (`1,595 ms`).
  - `03-copilot-drawer-open.png`: Smooth Copilot drawer launch & suggested prompts.
  - `04-copilot-bangla-sse-reply.png`: Live SSE Bangla chat (`"আজকের বিক্রি কত?"` -> Bangla Copilot response rendered cleanly in `619 ms` over nginx unbuffered SSE + `Escape` closes cleanly).
  - `05-pos-screen-noninterference.png`: Standalone `/user/pos` checkout & register screen renders cleanly with zero floating Copilot overlap (`posPageNoCopilotLauncher: true`).
  - `06-mobile-copilot-drawer.png`: `375x812` mobile viewport fits drawer inside screen bounds cleanly (`mobileDrawerFitsViewport: true`).
  - `07-sadmin-ai-dashboard.png`: Super Admin Control Center (`/admin/ai/dashboard`) displays live MySQL KPI cards & sidebar menu.
  - `08-sadmin-ai-agents-prompts.png`: Prompts & Agents tab renders all 8 seeded Domain Agents with active switches & Versioned System Prompt editor.

---

## 9. Live HTTP API & Existing POS Regression Results

Verified live over Docker Nginx (`http://127.0.0.1:8095/api/...`):
- **Auth & Isolation:** `POST /api/login` (`200`), Super Admin AI endpoints (`200` on `/dashboard`, `/providers`, `/routing`, `/prompts-agents`, `/budgets`), Store Admin blocked (`403` on `/api/sadmin/ai/dashboard`), `GET /api/config` returns `entitlements.ai_copilot = 1`, `ai_voice = 1`.
- **AI Copilot & Voice:** `POST /api/ai/conversations` (`200`, `62 ms`), EN message (`200`, `44.1 ms`), BN message (`200`, `42.1 ms`), SSE stream (`200`, `41.6 ms`, `event: delta` + `event: done`), TTS synthesize (`200`, `44.9 ms`).
- **Existing POS / ERP Smoke (`200 OK`):** `/today-sales-purchases-count` (`25.9 ms`), `/warehouses` (`24.6 ms`), `/products` (`21.8 ms`), `/main-products` (`15.3 ms`), `/purchases` (`17.0 ms`), `/sales` (`22.7 ms`), `/expenses` (`14.3 ms`), `/suppliers` (`16.5 ms`), `/customers` (`16.0 ms`), `/cash-drawer/reports` (`200`), `/profit-loss-report?warehouse_id=1` (`200`).

---

## 10. Performance Measurements

- **SPA Login First Load:** `1,077 ms`
- **Store Admin Dashboard (with Copilot Lazy Chunk):** `1,595 ms`
- **Live Bangla SSE Chat Turn (Nginx -> PHP-FPM -> Stub -> MySQL/Redis):** `619 ms` browser round-trip (`41.6 ms` server curl)
- **Single MySQL Aggregate Query (`ai_usage_logs` 30d):** `4.05 ms`
- **`get_business_overview` Tool Execution on MySQL:** `44.05 ms`
- **Redis Queue `SummarizeAIConversationJob` Latency:** `27.82 ms`
- **Total 6-Container QA Footprint:** ~`771 MiB` RAM (`qa_app` `67.4 MiB`, `qa_nginx` `10.2 MiB`, `qa_mysql` `598.2 MiB`, `qa_redis` `11.2 MiB`, `qa_worker` `42.5 MiB`, `qa_scheduler` `41.5 MiB`), CPU < `3%`.
- **Concurrency Note:** As required, 100 simultaneous active users on the target OVH VPS (`4 vCPU / 8 GB RAM`, no GPU) is **not** claimed until staging load testing runs against live provider latency.

---

## 11. Remaining Issues / Staging Prerequisites

1. **External Live Provider Keys Not Active:** Live OpenAI / Gemini / Anthropic / Groq API credentials were not provisioned in local QA (offline `StubAIProvider` / `StubVoiceProvider` verified runtime paths without paid spend). Super Admin must enter & click **Test Connection** on live keys in staging.
2. **Pre-Existing Baseline Suites:** The 5 pre-existing failing Jest suites (`552/564`) and pre-existing SQLite `:memory:` baseline PHPUnit failures remain untouched outside AI Copilot scope.
3. **100-User Staging Load Test & Git Commit Cleanup:** Still required before production cutover; uncommitted AI changes coexist cleanly alongside the preserved pre-Phase-5 working-tree modifications on `feature/stockmate-ai-copilot`.

---

## 12. Final Verdict

### **LOCAL QA PASS**

- All previously identified Critical and High defects have been reproduced on MySQL 8.0.46 strict mode, fixed cleanly, verified by regression tests and live headless Chrome browser QA (`0` console/page/HTTP errors), and confirmed non-disruptive to StockMate's existing POS and ERP modules.
- **Staging and Production deployment remain explicitly BLOCKED until separately approved by the project owner.**
