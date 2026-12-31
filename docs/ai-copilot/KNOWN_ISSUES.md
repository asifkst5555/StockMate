# StockMate AI Copilot — Known Issues & Blockers Register

## Pre-Existing Baseline Issues (Observed Prior to Phase 5, Unchanged)
1. **PHPUnit Feature Suite Memory Limit:** Running `php artisan test --testsuite=Feature` spawns a child process hitting PHP CLI's 128 MB default limit in `RouteFileRegistrar.php`. Workaround: invoke `php -d memory_limit=1024M ./vendor/bin/phpunit`.
2. **Pre-Existing SQLite `:memory:` Baseline Failures:** `tests/Unit/SubscriptionStatusResolverTest.php`, `MultiPricePhase1FoundationTest`, `MultiPricePhase3PosCheckoutTest`, `ShadowPathSecurityTest`, and pre-existing Feature tests using `DatabaseTransactions` or partial SQLite schemas continue to report pre-existing missing-table/environment errors under clean `:memory:` SQLite. All new AI Copilot Unit and Feature tests use self-contained schemas and pass 100%.
3. **Pre-Existing Jest Failures:** 5 pre-existing Jest suites (12 tests, including `hishnaProductEditWarehouseStock.test.js`, `salesStickyAction.test.js`, `storeSettingsLogoUpload.test.js`, etc.) fail on baseline `main` prior to AI Copilot changes; all 4 new `aiCopilotWidget.test.js` tests pass.
4. **Node.js Runtime for Laravel Mix 6:** Default system `node` is `v26.15.1`, whereas `.nvmrc` specifies `16.20.2` (installed at `/Users/macminim4/.nvm/versions/node/v16.20.2/bin`). Production Mix builds require Node `v16.20.2` on PATH.

## External Configuration & Staging Approval Required Before Live Rollout
1. **Live Provider API Keys:** No external OpenAI, Google Gemini/TTS, Anthropic, or Groq credentials were provisioned or billed during autonomous development; live chat/voice verification depends on `StubAIProvider` / `StubVoiceProvider` and `Http::fake()`. Super Admin must supply and test live keys in staging/production.
2. **100-Concurrent-User OVH VPS Load Testing:** OVH VPS capacity (`4 vCPU / 8 GB RAM`, no GPU) and the `100` concurrent user target remain unverified under real load until executed against a staging clone per `docs/ai-copilot/13-ai-deployment-and-operations-guide.md`.
3. **Uncommitted Working Tree:** All AI changes remain cleanly uncommitted on branch `feature/stockmate-ai-copilot` alongside the 134 pre-existing modified tracked files; staging/production git merge and `.env` / Nginx / `php-fpm-ai` pool deployment await explicit owner review.
