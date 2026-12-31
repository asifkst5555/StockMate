# 12 — AI Copilot Risk Register & Mitigations

> **Purpose:** Identify technical, security, financial, UX, and operational risks before any code is written, with concrete architectural controls.

---

| ID | Risk | Likelihood | Impact | Mitigation Strategy |
| :--- | :--- | :--- | :--- | :--- |
| **R-01** | **PHP-FPM Worker Starvation on 4 vCPU / 8 GB OVH VPS** — Long SSE streams block workers needed for POS checkout. | High | Critical | Separate `php-fpm-ai` pool from `php-fpm-pos`; enforce `30s` timeouts; cap per-user rate; never hold DB locks/transactions during LLM HTTP calls; use Redis queue/cache in production. |
| **R-02** | **LLM Hallucinates Financial or Stock Numbers** — AI invents profit, stock, or sales totals. | Medium | High | Strict grounded-tool architecture: all numbers fetched by deterministic backend services (`ProfitCalculationService`, `StockMovementService`, `UniversalReportService`). System prompt enforces citing only tool output; `OutputValidator` checks tool-grounding flags. |
| **R-03** | **Cross-Tenant or Unauthorized Role Data Exposure** — Sub-user sees profit margins or another store's data. | Low | Critical | Server-side `AICopilotContext` only; `Multitenantable` global scopes; tool list dynamically filtered by `User::hasPermissionTo()` and `UserAuthorizationService` warehouse bounds. |
| **R-04** | **Prompt Injection Triggers Unintended Data Change** — Malicious product note or user input coerces write action. | Medium | High | Zero arbitrary SQL; write tools produce `ai_action_proposals` requiring explicit authenticated user confirmation (`POST /confirm`); critical financial postings (POS sales, invoice voids, role edits) excluded completely. |
| **R-05** | **Uncontrolled API Cost / Token Runaway** — Loop or abusive user drains provider balance. | Medium | High | Hard max `5` tool hops/turn; rolling summary caps history length; `AIBudgetGuard` enforces global, per-plan, per-store, and per-user limits; 80%/95% alerts; instant Super Admin kill-switch. |
| **R-06** | **Provider Outage or Rate Limit (`429`/`5xx`)** | High | Medium | Multi-provider `AIFallbackManager` chain + cache circuit breaker + deterministic friendly degraded message (`POS` unaffected). |
| **R-07** | **API Key Leakage in Logs, Git, or Admin UI** | Low | Critical | AES-256 encrypted DB column; masked `*_configured` API responses; `RedactionService` scrubs headers/secrets from logs; zero keys in `.env.example` or docs. |
| **R-08** | **POS Terminal Interference / UI Clutter** | Medium | High | `PosMainPage.js` is outside `MasterLayout`; floating launcher lives in `MasterLayout` only (with optional non-intrusive POS header icon trigger if enabled). `pointer-events: none` wrapper avoids blocking page clicks. |
| **R-09** | **Uncommitted Workspace Conflicts** — 134 modified + 300 untracked files already exist in `/Users/macminim4/Projects/StockMate`. | High | Medium | Never run destructive Git commands; keep AI code strictly modular in new `AI/` directories and minimal surgical hooks into existing files. |
| **R-10** | **Bangla Voice Recognition / Pronunciation Gaps** | Medium | Medium | Modular `VoiceProviderManager` separates STT & TTS from LLM chat so best-in-class Bangla engines (`Google Cloud` / `Whisper`) can be selected independently; always display editable transcript before or alongside send. |
| **R-11** | **Laravel Mix / Node 16 Build Compatibility** (`package.json` uses React 17 + Mix 6, while `surma-agro` used Vite 8) | Medium | Low | Build AI UI strictly in React 17 + Bootstrap 5 + `lottie-web` compatible with StockMate's existing Laravel Mix 6 webpack build (`npm run prod` / `npm test` Jest). |
| **R-12** | **Hostinger vs OVH VPS Scheduler Differences** | Low | Medium | Keep `Kernel::scheduleInProcess()` compatibility while recommending Redis + Supervisor workers for OVH VPS production deployment. |
