# STOCKMATE AI — SECURITY & BILLING GAP REPORT

**Repository:** `/Users/macminim4/Projects/StockMate` (`feature/stockmate-ai-copilot`)  
**Audit Date:** 2026-12-31  
**Scope:** Multi-Tenant Security, AI Tool Authorization, Provider Secret Hygiene, Token Metering, Actual Provider Costing, and Customer AI Credit Economics  

---

## PART A: MULTI-TENANT SECURITY & RELIABILITY GAPS

### 1. Security Strengths Already Present
- **Tenant & User Scoping:** `CopilotConversationController` scopes conversations by `tenant_id` and `user_id` (`findAuthorizedConversation`); `LiveVoiceSessionService::getAuthorizedSession()` verifies `tenant_id` + `user_id`; `AICopilotContext::fromAuthenticatedUser()` resolves `tenant_id`, `storeId`, `authorizedStoreIds`, `authorizedTenantIds`, and `authorizedWarehouseIds` strictly from `Auth::user()` and `UserAuthorizationService` (never trusting client-supplied `tenant_id`).
- **API Key Encryption & Masking:** `AiProvider::setPlainApiKey()` encrypts via `SadminSetting::encryptSecret()`; `$hidden` hides `api_key_encrypted` and `custom_headers_encrypted`; `AiProviderResource` returns only `api_key_configured` and `maskedApiKey()`.
- **SSRF Protection:** `UrlSafetyValidator::validate()` enforces `https` (unless `ai.allow_local_providers` is enabled for `custom` / `openai_compatible`), blocks embedded `user:pass@`, blocks private/reserved IPs and `.local`/`.internal`/`localhost` hostnames, and resolves DNS via `gethostbynamel()`.
- **RBAC Tool Gating:** `ToolRegistry::schemasForContext()` and `ToolRegistry::execute()` double-check `AIToolInterface::requiredPermissions()` and agent `allowed_tools`; `ProductSearchAndMarginTool` and `BusinessOverviewTool` redact cost/margin/P&L when `!Product::canViewProductCost($user)`.
- **Confirmation & Replay Defense:** `ConfirmationManager::confirm()` uses `DB::transaction()` + `lockForUpdate()`, re-checks `tenant_id`, `user_id`, `status === pending`, `expires_at`, `plan_feature:ai_actions`, and action RBAC permissions, returning `409 Conflict` on replay.
- **Rate Limiting:** `RouteServiceProvider` configures `ai-chat` (default 20/min) and `ai-voice` (default 15/min) keyed by `tenant_id:user_id`, and `Handler.php` preserves HTTP `429` JSON responses.

---

### 2. Verified Security & Reliability Vulnerabilities / Gaps

| ID | Severity | Vulnerability / Gap | Code Evidence | Risk Impact | Remediation |
|---|---|---|---|---|---|
| **SEC-01** | **Critical** | **Draft Execution Bypasses Plan Product Quotas & Core Repositories** | `ConfirmationManager::executeProductDraft()` and `executePurchaseDraft()` (`app/Services/AI/Agents/ConfirmationManager.php:129-269`) insert directly into `DB::table('main_products')`, `DB::table('products')`, `DB::table('purchases')`, and `DB::table('purchase_items')`. | Tenants can create unlimited products beyond `plan_limits.max_products` (`SubscriptionQuotaService`), bypass `BarcodeService` / `ProductRepository` / `PurchaseRepository` invariants, and skip `ProposeProductDraftTool` `unit_id` ownership validation. | Route `ConfirmationManager` execution strictly through `ProductRepository`, `PurchaseRepository`, and `SubscriptionQuotaService` inside the transaction. |
| **SEC-02** | **Critical** | **Untracked API Key File in Repository Root** | `git status` shows untracked `Ai/google_ai_studio_api_key.rtfd/TXT.rtf` in workspace root. | High risk of accidental `git add .` / commit exposing a live Google AI Studio key. | Owner must remove/move outside repo and add `Ai/` or `*.rtfd` to `.gitignore` (after key rotation if ever exposed). |
| **SEC-03** | **High** | **No Outbound PII / Secret Redaction Before External LLM Transmission** | `RedactionService` (`app/Services/AI/Security/RedactionService.php`) is called ONLY in `OutputValidator::cleanAssistantOutput()` and `AIUsageTracker` error/health logs—NOT in `AICopilotOrchestrator` on user inputs, `AiStoreSetting::custom_instructions`, or tool payloads (`customers.phone`, `notes`). | User-pasted secrets or sensitive customer PII/notes are transmitted in plaintext to external LLM vendors and retained in `ai_messages`. | Run `RedactionService` on sanitized user input (when secret patterns detected) and strip/mask unneeded PII fields in tool payloads before serialization to LLM. |
| **SEC-04** | **High** | **Cross-Store Leakage in `CustomerInsightsTool`** | `CustomerInsightsTool.php:51-77` filters `customers.tenant_id` and `sales.tenant_id`, **omitting** `authorizedStoreIds` / `resolveWarehouseScope()` filtering. | Branch-restricted managers/staff can query top customers and total spend across other stores/branches within the same tenant. | Apply `ToolArgumentValidator::resolveWarehouseScope($arguments, $context)` to `sales.warehouse_id` inside `CustomerInsightsTool`. |
| **SEC-05** | **High** | **Voice `ConnectionException` Causes Unhandled `TypeError`** | `OpenAIVoiceProvider.php:52,81`, `GroqWhisperVoiceProvider.php:49`, `GoogleCloudVoiceProvider.php:50,94` pass `$e` (`ConnectionException`) as 5th argument (`bool $toolUnsupported`) to `AIProviderException::__construct()`. | Any network timeout/connection error throws PHP `TypeError` instead of `AIProviderException`, breaking `VoiceService` fallback chain and leaking a 422/500 error. | Pass `previous: $e` (or `false, $e`) in all 5 locations. |
| **SEC-06** | **High** | **Subscription Grace Period vs. `PlanFeatureService` Mismatch** | `CheckSubscription.php:85-93` grants `GRACE_ACCESS`, while `PlanFeatureService::resolveActiveSubscription()` requires `end_date >= now()`. | Tenants in subscription grace period get `403` on all `plan_feature:ai_*` (and POS/inventory) routes despite `GRACE_ACCESS`. | Align `PlanFeatureService::resolveActiveSubscription()` with `SubscriptionAccessService` when `enforce_lifecycle_access=true`. |
| **SEC-07** | **Medium** | **Heuristic-Only Prompt Injection Defense & Unwrapped Untrusted Data** | `PromptSanitizer::detectInjectionAttempt()` checks 10 static English phrases and only stores `injection_flagged` in `AiMessage.metadata`. DB strings (`product.name`, `notes`) and `custom_instructions` are interpolated directly into system/tool text. | Indirect prompt injection via imported product/customer names or Bangla injection phrases is not mitigated structurally. | Wrap DB fields and `custom_instructions` in explicit untrusted-data delimiters; when `injection_flagged` is true, disable mutating tools for that turn or elevate logging/throttling. |
| **SEC-08** | **Medium** | **Streaming Fallback Concatenation & Pseudo-Streaming** | `AICopilotOrchestrator.php:130-141` runs blocking `dispatchChat()` on hop 0; `AIFallbackManager::dispatch()` passes `$onChunk` to primary and fallback on error. | Mid-stream failure after emitting deltas leaves partial primary text concatenated with fallback text in `CopilotDrawer`. Also hop-0 blocking ties up PHP-FPM workers longer before first byte. | Buffer/tag stream reset event (`event: reset`) on mid-stream retry/fallback, and stream text tokens on hop 0 while buffering tool-call JSON. |
| **SEC-09** | **Medium** | **Lack of Concurrent Budget Locking & Live Voice Slot Leak** | `AIBudgetGuard::evaluateRule()` runs non-atomic `SUM()` checks before LLM calls; `LiveVoiceSessionService` enforces concurrency via `Cache` keys (`TTL 3600s`). | Concurrent bursts can overshoot daily/monthly caps before `AIUsageTracker` writes; crashed browser sessions without `keepalive` `/end` hold tenant live voice slots until `expiresTs` (`300s`), and usage is never logged for abandoned live sessions. | Add atomic reservation (see Part B); store live sessions in DB or schedule reconciliation sweep to close expired live sessions and log elapsed usage. |
| **SEC-10** | **Low-Med** | **SSRF DNS Rebinding & `Sadmin` AI Audit Gaps** | `UrlSafetyValidator` resolves DNS at validation time (`gethostbynamel`), not via pinned IP/cURL resolve; `AiPromptAgentController` and `AiModelController` do not call `ModuleRegistryService::logAudit()`. | Theoretical TOCTOU DNS rebinding on custom provider URLs; prompt/agent/model edits lack entries in `AiLogsTab`'s Admin Audit Trail. | Add `SaasEntitlementAuditLog` audit calls to `AiModelController`, `AiPromptAgentController`, and `AiBudgetUsageController`; reject redirects (`allow_redirects => false`) in provider HTTP clients. |

---

## PART B: TOKEN METERING, ACTUAL PROVIDER COST & CUSTOMER CREDIT BILLING GAP REPORT

### 1. Current Implementation vs. Target Billing Model

StockMate's prompt defines a **three-layer billing architecture**:
- **A. Provider Usage:** Real cost paid by StockMate to AI providers (Google, OpenAI, Anthropic, Groq, Azure, Bedrock).
- **B. Customer AI Credits:** StockMate's internal customer billing unit (NOT `1 credit = 1 token`).
- **C. Customer Payment:** Revenue collected from subscription plans or credit top-up packages.

**Current Reality in Code (`AiUsageLog`, `AiModel`, `AIUsageTracker`, `AIBudgetGuard`, `AiBudgetRule`):**
- Only **Layer A (partial estimate)** and **simple threshold caps (`AiBudgetRule`)** exist.
- **Layer B (Customer AI Credits)** and **Layer C (AI Credit Revenue & Margin)** are **100% absent**.

---

### 2. Gap Analysis: Metering & OpenTelemetry GenAI Semantic Conventions

| Required Metering Dimension | Current Field / Behavior | Gap Status | Required Schema / Implementation |
|---|---|---|---|
| **Provider & Model** | `ai_usage_logs.provider`, `ai_usage_logs.model` | **Present** | Map to OTel `gen_ai.system` & `gen_ai.request.model` / `gen_ai.response.model`. |
| **Input & Output Tokens** | `tokens_in`, `tokens_out` (`unsignedInteger`) | **Present** (Text only; 0 on `voice_live`) | Map to `gen_ai.usage.input_tokens` & `gen_ai.usage.output_tokens`. Populate for Live Voice via Gemini `usageMetadata` when available. |
| **Cached Tokens** | Discarded (`rawUsage` not persisted) | **Missing** | Add `cached_tokens` (`gen_ai.usage.cache_read_input_tokens`) & `cache_creation_tokens`; parse Gemini `cachedContentTokenCount`, OpenAI `prompt_tokens_details.cached_tokens`, Anthropic `cache_read_input_tokens`. |
| **Reasoning Tokens** | Discarded (`GeminiProvider` skips `thought: true` text; `thoughtsTokenCount` dropped) | **Missing** | Add `reasoning_tokens`; parse Gemini `thoughtsTokenCount` and OpenAI `completion_tokens_details.reasoning_tokens` (billed at output or reasoning rate). |
| **Audio Input / Output Usage** | `audio_seconds`, `tts_chars` | **Present** (STT/TTS/Live duration) | Add `audio_input_tokens` & `audio_output_tokens` for multimodal/Live APIs billed per token rather than per second. |
| **Image Usage** | Not tracked | **Missing** | Add `image_input_count`, `image_output_count` for Vision/OCR receipt or product scans. |
| **Actual vs. Estimated Usage** | `AIResponseDTO` takes `0` if stream omits usage; no flag | **Missing** | Add `is_usage_estimated` (`bool`); implement character/duration estimator fallback ONLY when provider omits usage (e.g., interrupted streams). |
| **Provider API Cost & Pricing Version** | `estimated_cost_usd` (`decimal(12,6)`) computed from mutable `ai_models` row | **Partial / Mutable** | Editing `AiModel` rates alters future estimates without version history; add `provider_cost_usd`, `provider_reported_cost_usd`, `pricing_version`, `currency` (`USD`), `exchange_rate` (`decimal(12,6)`). |
| **Tenant / User / Agent / Action** | `tenant_id`, `store_id`, `user_id`, `agent_key`, `feature_key` | **Present** | Add `action_type` / `tool_names` summary and `channel` (`chat|stream|voice_stt|voice_tts|voice_live`). |
| **Request ID & Duplicate Prevention** | None (`ai_usage_logs` has auto-increment `id` only) | **Missing** | Add `request_id` (UUID, unique per upstream LLM call) + `turn_id` + `trace_id` / `span_id` (OTel). |
| **Customer Credit Deduction** | None | **Missing** | Add `credits_charged` (`decimal(14,4)`) & `credit_ledger_id` FK. |

---

### 3. Gap Analysis: Credit Economics, Lifecycle & Ledger

| Requirement | Current State | Gap & Design Requirement |
|---|---|---|
| **Immutable Credit Ledger** | **Missing** | Introduce `ai_credit_wallets` (cached current balances: `plan_credits_remaining`, `purchased_credits_remaining`, `promo_credits_remaining`, `reserved_credits`) + append-only `ai_credit_ledger` (`id`, `uuid`, `tenant_id`, `wallet_id`, `entry_type`: `plan_grant|purchase|promo|reservation|settlement|refund|expiry|admin_adjustment`, `credit_bucket`, `delta_credits`, `balance_after`, `request_id`, `reference_type`, `reference_id`, `actor_id`, `expires_at`, `metadata`, `created_at`). Enforce immutability via Eloquent `updating`/`deleting` guards (matching `SaasEntitlementAuditLog`). |
| **Credit Reservation & Settlement** | **Missing** | Before calling `AIFallbackManager`, reserve worst-case `max_tokens` credit ceiling inside `DB::transaction` + `lockForUpdate()` (`ai_credit_reservations` with `request_id`, `status`: `reserved|settled|refunded|expired`). On completion, settle exact credits from actual tokens/audio + active model's credit multiplier, and release/refund unused reserved credits. |
| **Failed Requests & Retries** | `AIUsageTracker::recordError` logs `estimated_cost_usd = 0`; retries are un-linked | On failed request (`all_providers_failed`), `refundReservation()` restores 100% of reserved credits to the exact source bucket. Retries within a single `request_id` never reserve twice; fallback model cost uses the actual serving model's rate (`fallback_used = true`). |
| **Plan Allowances vs. Purchased vs. Promo** | `ai_budget_rules` only caps USD/tokens/requests; no allowances or wallets | Deduction waterfall order: (1) `plan_allowance` (expires end of billing cycle) -> (2) `promotional` (earliest `expires_at` first) -> (3) `purchased` (never expires or long expiry). |
| **Credit Expiry & Admin Adjustments** | **Missing** | Scheduled daily job (`ai:expire-credits`) writes immutable `expiry` debit entries for expired plan/promo grants; Super Admin UI allows auditable credit grants/debits with mandatory `reason`. |
| **Profit & Gross Margin Reports** | **Missing** (Dashboard shows only `estimated_cost_30d_usd`) | Track `ai_credit_packages` / plan AI allocation revenue in `payment_currency` & `USD` (`exchange_rate`), compare `Customer AI Revenue` vs `Actual Provider Cost` by tenant, plan, feature, and model to report **Gross Profit & Gross Margin %** in Super Admin AI Control Center. |

---

### 4. Proposed Credit Economics Model (Reference Design)

1. **Decouple Credits from Raw Tokens:** Define **1 StockMate AI Credit = $0.001 USD wholesale benchmark value** (or configurable `credit_unit_usd` in `sadmin_settings`), priced to customer packages at target gross margin (e.g., **65%–75% gross margin**):
   - Example: Retail **10,000 Credits Pack = $15.00 USD** ($0.0015/credit) or **৳1,800 BDT**.
   - Model credit rates (`ai_credit_rates` per `ai_model_id` or tier multiplier):
     - Economy tier (`gemini-3.5-flash-lite`, `gpt-4o-mini`): ~**1 credit per 1,000 weighted tokens** (provider cost ~$0.00025–$0.00054 -> 64%–83% gross margin).
     - Premium tier (`claude-3-5-sonnet`, `gpt-4o`): ~**12–20 credits per 1,000 weighted tokens** (provider cost ~$0.009–$0.012 -> 60%+ margin protected!).
     - Voice STT/TTS/Live: ~**10 credits / minute STT**, **20 credits / 1k TTS chars**, **25 credits / minute Live Voice** (calibrated against `audio_input_cost_per_min` + token usage).
2. **Minimum Charge & Rounding:** Set minimum 1 credit (or fractional `0.01` precision in `decimal(14,4)`) per successful non-cached response, 0 credits on `StubAIProvider` or failed requests.
3. **Dual Guardrail:** Keep `AiBudgetRule` (`monthly_budget_usd` global/tenant safety cap) alongside `CreditLedgerService` so a misconfigured promotional credit cannot exceed StockMate's global provider spend ceiling.
