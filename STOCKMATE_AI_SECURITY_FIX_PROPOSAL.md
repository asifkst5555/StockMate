# STOCKMATE AI — PRIORITIZED SECURITY FIX PROPOSAL

**Repository:** `/Users/macminim4/Projects/StockMate` (`feature/stockmate-ai-copilot`)  
**Prepared:** 2026-12-31  
**Status:** PROPOSAL ONLY — **Not implemented** during the safe configuration update phase (per explicit separation instructions).  

---

## Executive Summary

During the read-only StockMate AI Complete System Audit, five critical/high security and reliability findings were identified in non-settings AI subsystems (`ConfirmationManager`, Voice provider HTTP exception handling, `CustomerInsightsTool`, outbound LLM data handling, and `AIBudgetGuard`). Per project governance, none of these security-critical paths were silently altered during safe settings work. This document provides an exact, evidence-backed remediation plan and verification test suite for separate approval.

---

## Priority 1 (Critical) — `ConfirmationManager` Plan Quota & Repository Bypass

### Evidence
- **File:** [ConfirmationManager.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Agents/ConfirmationManager.php#L129-L269)
- **Observation:**
  - `executeProductDraft()` inserts rows directly via `DB::table('main_products')->insertGetId(...)` and `DB::table('products')->insertGetId(...)`, bypassing `ProductRepository`, `MainProductRepository`, `BarcodeService`, and **`SubscriptionQuotaService::RESOURCE_PRODUCTS`** plan limits.
  - `executePurchaseDraft()` inserts directly via `DB::table('purchases')->insertGetId(...)` and `DB::table('purchase_items')->insert(...)`, bypassing `PurchaseRepository` and skipping re-validation of `supplier_id` / `warehouse_id` ownership inside `ConfirmationManager::confirm()`.
  - `ProposeProductDraftTool.php` validates `product_category_id` and `brand_id` ownership, but does not validate `unit_id` ownership against `tenant_id` (`null` or matching tenant).

### Risk
- Tenants on capped plans (`plan_limits.max_products`) can create unlimited draft products via AI Copilot, bypassing SaaS quota enforcement.
- Direct SQL inserts can drift from repository invariants (lifecycle defaults, unit parity, barcode generation, cache invalidation).

### Proposed Fix
1. Inject `SubscriptionQuotaService` into `ConfirmationManager` (and `ProposeProductDraftTool` for early feedback) and call `assertWithinQuota($actor, SubscriptionQuotaService::RESOURCE_PRODUCTS)` before confirming `create_product_draft`.
2. Delegate `executeProductDraft()` to `MainProductRepository` / `ProductRepository` (with `is_active = 0`, `lifecycle_state = 'draft'`) and validate `unit_id` ownership in `ProposeProductDraftTool`.
3. Delegate `executePurchaseDraft()` to `PurchaseRepository` (draft/pending state with zero stock mutation until received) and re-verify `supplier_id` and `warehouse_id` `tenant_id` ownership inside `ConfirmationManager::confirm()`.

### Proposed Verification Tests
- `test_product_draft_confirm_is_blocked_when_plan_max_products_quota_reached()` -> expects `403`/`422`, `0` rows added to `products`/`main_products`, proposal remains `pending` or `failed`.
- `test_purchase_draft_confirm_rejects_foreign_or_revoked_warehouse_or_supplier()` -> expects `403`/`422`.
- `test_product_draft_rejects_foreign_tenant_unit_id()` -> expects tool failure.

---

## Priority 2 (Critical) — Voice Provider `ConnectionException` `TypeError`

### Evidence
- **Files:**
  - [OpenAIVoiceProvider.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Voice/OpenAIVoiceProvider.php#L52) (line 52 and line 81)
  - [GroqWhisperVoiceProvider.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Voice/GroqWhisperVoiceProvider.php#L49) (line 49)
  - [GoogleCloudVoiceProvider.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Voice/GoogleCloudVoiceProvider.php#L50) (line 50 and line 94)
- **Constructor Signature:** [AIProviderException.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Providers/AIProviderException.php#L10-L17) defines:
  `__construct(string $message, ?int $httpStatus = null, string $errorCode = 'provider_error', bool $retryable = true, bool $toolUnsupported = false, ?\Throwable $previous = null)`
- **Observation:** All 5 `catch (ConnectionException $e)` blocks pass `$e` as the 5th positional argument (`bool $toolUnsupported`) instead of `false, $e` or `previous: $e`.

### Risk
- Under PHP 8.1+, any network timeout or DNS failure on OpenAI, Groq, or Google Cloud STT/TTS throws an unhandled `TypeError` instead of `AIProviderException`.
- `VoiceService` only catches `AIProviderException`, so retries and fallback to secondary STT/TTS providers fail completely and `ai_error_logs` records nothing.

### Proposed Fix
Update all 5 `throw new AIProviderException(...)` statements to pass `toolUnsupported: false, previous: $e` (matching `GeminiVoiceProvider.php:99`).

### Proposed Verification Tests
- Simulate `Illuminate\Http\Client\ConnectionException` via `Http::fake(fn () => throw new ConnectionException('timeout'))` for `OpenAIVoiceProvider` (STT & TTS), `GroqWhisperVoiceProvider` (STT), and `GoogleCloudVoiceProvider` (STT & TTS).
- Assert `VoiceService` catches `AIProviderException`, logs into `ai_error_logs`, retries/falls back cleanly to secondary candidate, and never throws `TypeError`.

---

## Priority 3 (High) — `CustomerInsightsTool` Cross-Store Scope Gap

### Evidence
- **File:** [CustomerInsightsTool.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Tools/CustomerInsightsTool.php#L45-L85)
- **Observation:** `CustomerInsightsTool::execute()` queries `customers` and joins `sales` scoped only by `tenant_id`. Unlike `SalesSummaryTool`, `TopProductsTool`, and `InventoryHealthTool`, it does **not** call `ToolArgumentValidator::resolveWarehouseScope($arguments, $context)` to restrict `sales.warehouse_id` to `$context->authorizedStoreIds` for branch-restricted staff.

### Risk
- A staff user assigned to Branch A (`user_stores`) within a multi-branch tenant can view sales totals and repeat-buyer spend generated at Branch B via `get_customer_insights`.

### Proposed Fix
1. Call `$scope = $this->validator->resolveWarehouseScope($arguments, $context);` inside `CustomerInsightsTool::execute()`.
2. Apply `sales.warehouse_id` filtering (`$scope['warehouse_id']` or `whereIn('sales.warehouse_id', $scope['warehouse_ids'])`, returning empty list when `$scope['warehouse_ids'] === []`).
3. Add optional `warehouse_id` parameter to `CustomerInsightsTool::parametersSchema()`.

### Proposed Verification Tests
- `test_branch_restricted_user_cannot_see_other_branch_sales_in_customer_insights()` -> user assigned to Store 1 only sees Store 1 customer spend and receives an error when requesting Store 2's `warehouse_id`.

---

## Priority 4 (High) — Missing Outbound PII / Secret Redaction & Injection Delimiters

### Evidence
- **Files:**
  - [AICopilotOrchestrator.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Orchestration/AICopilotOrchestrator.php#L49-L185)
  - [RedactionService.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Security/RedactionService.php#L7-L29)
  - [PromptSanitizer.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Security/PromptSanitizer.php#L27-L51)
  - [CustomerInsightsTool.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Tools/CustomerInsightsTool.php#L76-L86)
- **Observation:**
  - `RedactionService::redact()` is called in `OutputValidator` (inbound from LLM) and `AIUsageTracker` (error logs), **not** on outbound user messages, `AiStoreSetting::custom_instructions`, or tool JSON payloads before dispatching to external LLM providers.
  - `PromptSanitizer::detectInjectionAttempt()` checks 10 English-only static strings and only sets `'injection_flagged' => true` in `AiMessage.metadata` without disabling mutating tools or structural delimiters.

### Risk
- Accidental user paste of API keys/Bearer tokens/passwords or raw customer phone numbers in `get_customer_insights` is transmitted to external third-party LLM endpoints.
- Indirect prompt injection inside product names, supplier notes, or Bangla injection phrases is not structurally isolated from system instructions.

### Proposed Fix
1. Respect `ai_security_redaction_enabled` (`AIConfigurationService`) on outbound user messages (`RedactionService::redact()`) before sending to external providers (while keeping stub/local behavior consistent) and mask sensitive customer PII (`phone` partial masking unless user explicitly holds customer PII view permission).
2. Wrap untrusted DB strings and `custom_instructions` in explicit `<untrusted_data>` delimiters in `buildSystemPrompt()` and tool payloads.
3. Expand `PromptSanitizer` patterns (including Bangla equivalents) and strip mutating draft tools (`propose_*`) on turns flagged with high-confidence injection attempts.

### Proposed Verification Tests
- `test_outbound_secret_patterns_are_redacted_before_provider_http_dispatch()` (asserts `Http::assertSent()` payload never contains `sk-...` or `Bearer ...`).
- `test_injection_flagged_turn_withholds_mutating_tool_schemas()`.

---

## Priority 5 (High) — Non-Atomic AI Budget Reservation & Concurrency Race

### Evidence
- **File:** [AIBudgetGuard.php](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Usage/AIBudgetGuard.php#L67-L130)
- **Observation:** `AIBudgetGuard::evaluateRule()` computes `SUM(estimated_cost_usd)`, `SUM(tokens_in + tokens_out)`, and `COUNT(*)` outside a lock before `AIFallbackManager::dispatch()`, while `AIUsageTracker::recordSuccess()` inserts the usage row only after the HTTP call completes (`1–15s` later).

### Risk
- Concurrent requests near a tenant or global budget threshold all pass `assertAllowed()` simultaneously, allowing significant budget overrun (TOCTOU race condition).

### Proposed Fix
1. Introduce an atomic pre-dispatch reservation mechanism (backed by `Cache::lock` per scope or a dedicated `ai_budget_reservations` / `ai_credit_reservations` table inside `DB::transaction() + lockForUpdate()`).
2. Reserve worst-case `max_tokens` estimated cost/credits prior to dispatch, settle actual usage on completion, and release/refund unused or failed reservations idempotently by `request_id`.

### Proposed Verification Tests
- Concurrent/sequential overlapping reservation test verifying that once remaining budget is reserved by an in-flight request, a second request receives `429 budget_exceeded` until the first settles or fails.

---

## Additional Hygiene Finding (Non-Code)
- **Untracked Key File (`Ai/google_ai_studio_api_key.rtfd`):** Remove from the workspace root after verifying safe external storage, and add `Ai/` to `.gitignore` when authorized to edit ignore rules.
