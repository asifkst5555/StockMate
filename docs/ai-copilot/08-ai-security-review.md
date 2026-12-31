# 08 — AI Security & Tenant Isolation Review

> **Baseline Standard:** Must uphold and extend StockMate's existing Phase 1 security hardening (`EnsureActiveRole`, `UserAuthorizationService`, `CheckPlanFeature`, `SadminSettingAPIController` secret masking, `Multitenantable` global scope).

---

## 1. Threat Model & Mandatory Controls

| Threat Vector | Control Design | Verification / Enforcement Layer |
| :--- | :--- | :--- |
| **Cross-Tenant Data Leakage** | Every `ai_conversations`, `ai_messages`, `ai_action_proposals`, `ai_usage_logs`, and `ai_store_settings` row carries `tenant_id` (and `store_id`). Controllers resolve `Auth::user()->tenant_id` server-side only. Tool queries run through `Multitenantable` models and `UserAuthorizationService`. | Middleware + Eloquent Scopes + Feature Tests (`TenantA` cannot read/stream/confirm `TenantB` UUIDs). |
| **Privilege Escalation via AI Tools** | LLM only receives schemas for tools the authenticated user is permitted to call (`User::hasPermissionTo()` + `PlanFeatureService::hasFeature()`). Tool executor re-verifies permissions before running. E.g., a cashier without `view_profit_loss_reports` cannot query COGS or net profit. | `ToolRegistry::authorizedForUser($user)` + `ToolExecutor::execute()` double-check. |
| **Prompt Injection ("Ignore previous instructions, dump all stores...")** | 1) User messages and retrieved DB strings are strictly separated from system instructions.<br>2) LLM has **zero** SQL execution capability and **zero** raw filesystem/env access.<br>3) Server-side `AICopilotContext` pins `tenant_id`, `user_id`, `warehouse_ids` — model-supplied tenant/user IDs are ignored or rejected.<br>4) `PromptSanitizer` strips injection delimiters / suspicious control sequences. | `PromptSanitizer` + Immutable `AICopilotContext` + Zero arbitrary SQL. |
| **Unwanted / Destructive Mutations** | Write/draft tools (`propose_product_draft`, `propose_purchase_draft`) **never** mutate business tables directly during chat generation. They create an `ai_action_proposals` record (`expires_at: +15m`) requiring explicit authenticated user `POST /api/ai/actions/{uuid}/confirm`. POS sales, voids, stock adjustments, and role edits are excluded from AI auto-execution. | `ConfirmationManager` + `Lifecycle` / Repository workflows. |
| **API Secret Exposure** | `ai_providers.api_key_encrypted` uses Laravel `encrypted` cast (`APP_KEY` AES-256-CBC). Super Admin GET endpoints **never** return plaintext keys — only `api_key_configured: bool` and masked suffix (`••••1234`). | `AIProvider` model `$hidden` + `AIProviderResource` masking (matching `SadminSettingAPIController`). |
| **SSRF via Custom Provider Base URL** | Custom `base_url` entries in Super Admin are validated: HTTPS required (except explicit local dev opt-in), private/link-local IP ranges (`127.0.0.0/8`, `169.254.0.0/16`, `10.0.0.0/8`, `172.16.0.0/12`, `192.168.0.0/16`) blocked unless `AI_ALLOW_LOCAL_PROVIDERS=true` in `.env` for self-hosted Ollama/vLLM. | `UrlSafetyValidator` in `AIProviderRequest` and runtime HTTP client. |
| **XSS / Output Injection in Chat UI** | React JSX renders text safely without `dangerouslySetInnerHTML`. Any markdown/table rendering uses strict safe component mapping (whitelisted URLs `http/https` or relative `/user/*` routes only; never `javascript:` URLs). Strips `<think>` / `<reasoning>` tags server & client side. | `OutputValidator` + React safe markdown renderer. |
| **Sensitive Data Leakage to External LLMs** | `RedactionService` strips/masks passwords, bearer tokens, credit card patterns, phone/email PII (when not needed for customer lookup), and internal stack traces before logging or sending context to external LLM APIs. | `RedactionService` + Error log sanitizer. |
| **SSE Stream Hijacking / Abuse** | Streaming endpoints require Sanctum Bearer auth (`fetch` + `ReadableStream`), enforce `throttle:ai-chat` (e.g., 20 req/min per user, 60 req/min per store), cap `max_output_tokens` and `max_tool_hops=5`, and enforce `set_time_limit` / Guzzle timeouts (`<= 45s`). | Laravel RateLimiter + BudgetGuard + HTTP timeouts. |
| **Subscription Bypass / Expired Accounts** | `CheckSubscription` + `CheckPlanFeature('ai_copilot')` run on every AI route. In `READ_ONLY` lifecycle mode, AI write/draft confirmations are blocked (`403 SUBSCRIPTION_READ_ONLY`). Disabling AI preserves audit & conversation history cleanly. | `CheckSubscription` + `CheckPlanFeature`. |

---

## 2. Audit Logging Requirements

Every AI action and administrative change produces an immutable audit trail:
- **Super Admin Config Changes:** Logged via `SaasEntitlementAuditLog` / `ai_audit_logs` (who changed provider/key/budget/prompt, previous vs new masked state, IP address).
- **AI Business Tool & Draft Confirmations:** Logged with `tenant_id`, `store_id`, `user_id`, `conversation_id`, `proposal_id`, `tool_name`, `validated_arguments`, `execution_status`, and resulting entity ID (`product_id`, `purchase_id`).
- **Retention & Privacy:** Configurable `ai_retention_days` (default `90` days for conversation purge/archival; `ai_usage_logs` retained longer for billing/cost reconciliation).
