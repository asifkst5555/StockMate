# STOCKMATE AI — RBAC & USER-WISE ACCESS CONTROL TEST REPORT

**Repository:** `/Users/macminim4/Projects/StockMate` (`feature/stockmate-ai-copilot`)  
**Date:** 2026-12-31  
**Test Environments:** PHPUnit (`:memory:` SQLite), Jest (`jsdom`), Laravel Mix Production Build, Live Local QA (`http://127.0.0.1:8095`, MySQL 8 + Headless Google Chrome)

---

## 1. Automated PHPUnit Test Results

Executed post-final-edit with `--do-not-cache-result`:

| Suite | Command | Result | Assertions | Notes |
|---|---|---|---|---|
| Unit AI | `php vendor/bin/phpunit --do-not-cache-result tests/Unit/AI` | **OK (`4 tests`)** | `18` | Deterministic math, sanitizer, validator, stub provider contracts |
| Feature AI (Phases 5–16) | `php vendor/bin/phpunit --do-not-cache-result tests/Feature/AI` | **OK (`45 tests`)** | `408` | Includes all 7 new tests in [Phase16UserWiseRbacAndSecurityTest.php](file:///Users/macminim4/Projects/StockMate/tests/Feature/AI/Phase16UserWiseRbacAndSecurityTest.php) plus Phases 5–15 |
| Core RBAC Security | `php vendor/bin/phpunit --do-not-cache-result tests/Feature/Phase1SecurityRbacTest.php` | **OK (`5 tests`)** | `29` | Existing platform role/permission & multi-tenant security tests |
| **Total PHPUnit Verified** | — | **54 passed / 0 failed** | **455** | Executed directly after final backend changes |

### Key Scenarios Covered in `Phase16UserWiseRbacAndSecurityTest`
1. **Role-Wise Permission Verification (`system_preset_*` + Custom Roles):**
   - Predefined Cashier (`system_preset_pos_operator`): allowed `search_products_info`; denied `get_profit_and_loss`, `get_expense_summary`, `propose_product_draft`; receives HTTP `403` on `PUT /api/ai/store-settings` and `GET /api/ai/user-access`.
   - Predefined Inventory Staff (`system_preset_inventory_staff`): allowed `get_inventory_alerts`; denied `get_expense_summary` (despite holding `view_operational_reports`) and `get_profit_and_loss`.
   - Predefined Manager (`system_preset_manager`): denied `get_profit_and_loss`; `get_business_overview` returns `pnl_redacted_by_rbac = true` and `pnl = null`.
   - Predefined Accountant (`system_preset_accountant`): allowed `get_profit_and_loss` and `get_expense_summary`; denied `propose_product_draft`.
   - Custom Roles (`Manager` with only `['view_sale', 'view_products']` and `Salesperson` with only `['view_pos_screen', 'view_sale', 'create_sale']`): proved ZERO role-name permission grants; denied inventory/P&L/expense/draft actions cleanly.
2. **Subscription Plan Module Gating:** Turning off `reports` on a tenant's plan blocks `system_preset_accountant` from `get_profit_and_loss` via AI even when DB role holds `view_profit_loss_reports`.
3. **User-Wise AI Settings Enforcement & Cross-Tenant Isolation:**
   - Cashier denied `GET /api/ai/user-access` and `PUT /api/ai/user-access/{id}` (`403`).
   - Tenant A owner targeting Tenant B user rejected (`403`).
   - Disabling `voice_enabled` blocks `/api/ai/voice/transcribe`, `/api/ai/voice/synthesize`, and `/api/ai/voice/live/session` (`403`).
   - Restricting `allowed_tools` blocks `get_inventory_alerts`.
   - Disabling `copilot_enabled` updates `GET /api/config` (`entitlements.ai_copilot = false`) and blocks `/api/ai/conversations` (`403`).
4. **Live Voice Unauthorized Tool Rejection:** Cashier executing `get_profit_and_loss` over active Live Voice `/api/ai/voice/live/session/{id}/tool-call` receives HTTP `403`.
5. **Confirmation Bypass Prevention & Quota Enforcement:**
   - Revoking `create_products` after creating a pending product draft causes `POST /api/ai/actions/{uuid}/confirm` to return HTTP `403` with `0` rows written.
   - Enabling `subscription.enforce_quotas = true` when `plan_limits.max_products = 1` blocks draft confirmation with HTTP `403` (`QUOTA_EXCEEDED`).
6. **Targeted Section 8 Security Regression Checks:**
   - `CustomerInsightsTool` filters customer sales strictly within authorized branch/warehouse IDs (excludes Branch 2 customers for Store 1 manager).
   - `RedactionService::redactOutboundPii()` masks phone numbers and emails (`[REDACTED_PHONE]`, `[REDACTED_EMAIL]`).
   - `OpenAIVoiceProvider` and `GroqWhisperVoiceProvider` throw `AIProviderException` (`connection_error`) on `ConnectionException` (no `TypeError`).
7. **Super Admin AI Permission Control Center API:**
   - Store owner denied `GET /api/sadmin/ai/permissions` (`403`).
   - Super Admin receives `200` with full structure (`roles`, `capabilities`, `tools`, `permissions`, `report_keys`, `users`, `audit_logs`), blocks direct mutation of `system_preset_manager` (`403`), updates editable custom role permissions (`200`), and records `rbac_audit_logs`.

---

## 2. Automated Jest Frontend Test Results

Command: `npx jest` across 7 targeted suites (`49` tests):

| Suite | Result | Verified Coverage |
|---|---|---|
| [aiControlCenter.test.js](file:///Users/macminim4/Projects/StockMate/resources/pos/src/__tests__/aiControlCenter.test.js) | **PASS** | Super Admin AI Control Center tabs including **Permissions & Access** (role matrix, custom role permission modal save, user-wise AI access save, audit log rendering) + Routing & Prompts/Agents |
| [aiCopilotWidget.test.js](file:///Users/macminim4/Projects/StockMate/resources/pos/src/__tests__/aiCopilotWidget.test.js) | **PASS** | Hides Copilot completely when `ai_access.copilot_enabled=false`, hides voice controls when `ai_access.voice_enabled=false`, hides Store AI settings from Cashiers, verifies Owner Store AI preferences |
| `posRedesignPhaseD2.test.js` | **PASS** | POS regression check |
| `phase5APosUiUxRemediation.test.js` | **PASS** | POS UI/UX layout regression check |
| `posSettingsPhaseC.test.js` | **PASS** | Existing Store Settings screen separation & validation |
| `settingsStoreProfileSeparation.test.js` | **PASS** | Tenant Settings UI profile safety |
| `rbacSidebarAndRouteAuthorizationUi.test.js` | **PASS** | Sidebar & SPA route permission filtering |
| **Total Jest Verified** | **7/7 suites (`49/49` tests)** | Executed cleanly after all frontend changes |

*(Production Mix Bundle Verification: `npx mix --production --no-progress` compiled cleanly with 0 errors and emitted updated hashed chunks `superadmin-ai.530a259d.js` and `ai-copilot-widget.3624f501.js`.)*

---

## 3. Live Local QA Verification (`http://127.0.0.1:8095`, MySQL 8 + Headless Google Chrome)

### 3.1 Live API & Database Persistence Checks (Non-Destructive + Restored)
- **`GET /api/sadmin/ai/permissions`:** HTTP `403` for `owner@freshmart.demo`; HTTP `200` for `superadmin@stockmate.com`, returning live QA roles (`superadmin`, `admin`, all 5 `system_preset_*` templates, `freshmart_branch_manager`, `freshmart_inventory_officer`, `freshmart_cashier`, `Admin Access`, and custom test roles), `capabilities`, `tools`, `permissions`, `users`, and `audit_logs`.
- **`PUT /api/sadmin/ai/permissions/roles/{system_preset_manager}`:** Returned HTTP `403` (preset protected).
- **`GET /api/config` Inspection across Live QA Roles:** Verified distinct `ai_access` profiles matching real DB permissions (`owner@freshmart.demo` -> all `14` tools, `storeSettings=true`, `teamAccess=true`; `manager.central@freshmart.demo` / `inventory@freshmart.demo` -> `storeSettings=false`, `teamAccess=false`; `cashier.central@freshmart.demo` -> `9` tools excluding P&L, Expenses, Warehouse Valuation, Purchase/Suppliers, Purchase Drafts, `storeSettings=false`, `teamAccess=false`).
- **Tenant User AI Access Round-Trip:**
  - `cashier.central@freshmart.demo` denied `GET /api/ai/user-access` and `PUT /api/ai/store-settings` (`403`).
  - `owner@freshmart.demo` denied cross-tenant user update targeting `admin@stockmate.com` (`403`) and saw only FreshMart tenant users in `GET /api/ai/user-access`.
  - Reversible override on `cashier.central@freshmart.demo`: `copilot_enabled=false` reflected on `/api/config` and returned `403` on `/api/ai/conversations`; `copilot_enabled=true, voice_enabled=false` returned `403` on `/api/ai/voice/synthesize`; restored original policy cleanly afterward (`entitlements.ai_copilot = true`).

### 3.2 Headless Google Chrome Browser Verification
- **Desktop (`1440x900`) Super Admin `/admin/ai/permissions`:** Rendered Role-Wise AI Permission Overview, AI Capabilities & Action Risk Matrix, Canonical Permissions Directory, User-Wise AI Access Controls, and Permission & AI Access Audit History with zero horizontal overflow.
- **Mobile (`375x812`) & Desktop Store Owner Copilot (`owner@freshmart.demo`):** `Store AI Preferences` + `Team User AI Access` rendered inside `375px` viewport with zero horizontal overflow.
- **POS Non-Interference (`/user/pos`):** Zero Copilot overlay/launcher rendered on POS screen.
- **Browser Health:** Zero uncaught JS runtime exceptions and zero HTTP `>= 400` network responses during UI flows.
