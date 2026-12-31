# 11 — AI Copilot Testing Strategy

> **Baseline Verification:** StockMate currently has `142` Feature tests (`tests/Feature/`) and `18` Unit tests (`tests/Unit/`) using SQLite `:memory:` (`phpunit.xml`), plus Jest tests (`jest.config.js`).
> **Golden Rule:** Never weaken, skip, or modify unrelated existing tests. Run full existing regression tests before Phase 5 and after every implementation phase.

---

## 1. Test Pyramid & Isolation Rules

- **No Live External API Calls in CI/PHPUnit:** All automated backend tests use `StubAIProvider`, `StubVoiceProvider`, or `Http::fake()` so tests are 100% deterministic, fast, and offline-safe.
- **SQLite `:memory:` Compatibility:** Every new `ai_*` migration must work identically on both MySQL/MariaDB 12.x and SQLite `:memory:`.

---

## 2. Required Test Suites

### 2.1 Backend Unit Tests (`tests/Unit/AI/`)
1. **Provider & Routing (`AIProviderManagerTest`, `AIRequestRouterTest`):**
   - Resolves feature-specific route -> store override -> global default.
   - Credential encryption & decryption round-trip on `AiProvider` model.
   - `UrlSafetyValidator` blocks private/metadata IPs (`169.254.169.254`, `127.0.0.1`) unless explicitly permitted.
2. **Fallback & Circuit Breaker (`AIFallbackManagerTest`):**
   - Primary 500/429/timeout falls back to Priority 2; 401/403 fails fast and marks health degraded.
   - Tool-unsupported 400 error retries cleanly on fallback.
   - Circuit breaker opens after 5 failures and short-circuits for TTL.
3. **Security & Sanitization (`PromptSanitizerTest`, `RedactionServiceTest`, `OutputValidatorTest`):**
   - Strips `<think>`, `<reasoning>` tags; redacts bearer tokens/secrets; rejects oversized payloads.
4. **Usage & Cost Math (`AIUsageTrackerTest`, `AIBudgetGuardTest`):**
   - Accurate cost computation from configurable `ai_models` rates; daily/monthly/global/store budget enforcement and `80%` alert threshold firing.

### 2.2 Backend Feature Tests (`tests/Feature/AI/`)
1. **Super Admin AI Panel (`SadminAiManagementTest`):**
   - Non-superadmin (Store Admin, Cashier) gets `403` on all `/api/sadmin/ai/*` routes.
   - `GET /api/sadmin/ai/providers` never leaks plaintext `api_key`; returns `api_key_configured` & masked suffix.
   - Key rotation & key clearing preserve/clear properly; `POST /test` uses `Http::fake()`.
2. **Tenant Isolation & RBAC (`AiTenantIsolationTest`, `AiAuthorizationTest`):**
   - Store A user cannot view, stream, delete, or confirm Store B's `ai_conversations` or `ai_action_proposals`.
   - User without `view_profit_loss_reports` cannot invoke `get_profit_loss_report` or `get_product_profitability` tools (even if requested in prompt!).
   - Roleless or suspended user is blocked by `active_role` / `active_user`.
3. **Subscription & Module Gating (`AiSubscriptionEntitlementTest`):**
   - Plan without `ai_copilot` returns `403`; tenant override (`ENABLE` / `DISABLE` / `LIMIT`) overrides plan as expected.
   - Disabling `ai_copilot` blocks new requests while preserving historical `ai_conversations` and `ai_usage_logs`.
   - `READ_ONLY` lifecycle mode blocks `POST /api/ai/actions/{uuid}/confirm`.
4. **Grounded Business Tools (`AiBusinessToolsTest`):**
   - Verifies `get_sales_summary`, `get_low_stock_alerts`, `get_profit_loss_report`, `get_expense_summary`, `get_purchase_summary`, `get_customer_insights`, `get_pos_shift_summary` return exact numbers matching `ProfitCalculationService` / DB fixtures.
   - Verifies `warehouse_ids` scoping from `UserAuthorizationService` is respected.
5. **Confirmation & Action Workflow (`AiActionConfirmationTest`):**
   - `propose_product_draft` creates `pending` proposal without inserting into `products`.
   - Confirming creates the product via `ProductRepository`, enforces `SubscriptionQuotaService`, and logs audit entry.
   - Expired (`> 15m`) or already-confirmed proposals return `422/409` (no double execution).
6. **Streaming, Memory & Voice (`AiStreamingTest`, `AiMemoryTest`, `AiVoiceTest`):**
   - SSE `StreamedResponse` emits `status`, `delta`, `done` headers (`text/event-stream`).
   - Long conversation triggers `SummarizeAIConversationJob`.
   - Bangla (`bn`) and English (`en`) STT/TTS validation, file size/MIME rejection, temp audio cleanup verified.

### 2.3 Frontend Jest & Browser/Mobile QA (`resources/pos/src/__tests__/`)
1. `copilotWidget.test.js`:
   - Launcher hidden when `entitlements.ai_copilot` is false.
   - Open/close state, Escape key close, click-outside close, suggested prompt chip click, Stop/Regenerate/Copy actions, action proposal Confirm/Cancel UI.
   - Bangla RTL/UTF-8 rendering & `<think>` stripping.
   - Reduced motion (`prefers-reduced-motion`) & mobile viewport class verification.
2. **Manual / Playwright QA Gate (Phase 14):**
   - Verify POS checkout (`PosMainPage`) suffers zero layout overlap or latency regression.
   - Verify `375px` mobile keyboard open/close (`visualViewport`), desktop `1440px`, and Bangla/English voice round-trip.
