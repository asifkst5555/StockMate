# StockMate — Unified Database QA Report

**Project:** `/Users/macminim4/Projects/StockMate` (branch `feature/stockmate-ai-copilot`)  
**Unified QA URL:** `http://127.0.0.1:8095`  
**Unified QA MySQL:** `stockmate_qa_mysql` (`127.0.0.1:33086`, MySQL `8.0.46`, `ONLY_FULL_GROUP_BY` strict mode)  
**Date:** 2026-12-30  

> **Security & Preservation Note:** Both existing Docker environments (`stockmate_final` / `digital_inventory_pos_*` and `stockmate-ai-qa` / `stockmate_qa_*`), all Docker volumes (`digital-inventory-with-pos_digital_inventory_pos_mysql_data`, `stockmate-ai-qa_stockmate_qa_mysql_data`, etc.), the existing `stockmate_ai_qa` database, and the original `digital_inventory_pos` database remain completely intact and unmodified. No secrets or credentials are printed in this report.

---

## 1. Original Database Identified

Inspection of running/exited Docker containers, volumes, host MariaDB (`127.0.0.1:3306`), and `.env` confirmed the authoritative original StockMate application database:

| Environment | Container / Service | Host/Port | Engine & Version | Database(s) Inspected | Authoritative? |
|---|---|---|---|---|---|
| `stockmate_final` (Docker) | `digital_inventory_pos_app` (`Up`, bound `/Users/macminim4/Projects/StockMate`) + `digital_inventory_pos_mysql` (`Exited 255` 2 days ago) | Docker volume `digital-inventory-with-pos_digital_inventory_pos_mysql_data` (`6.087 GB` incl. binlogs; `digital_inventory_pos` dir `96.6 MB`) | MySQL `8.0.46` | **`digital_inventory_pos`** (`130` tables, `192` migrations through `2026_12_26_200002`, `583` users, `167` tenants, `1099` products, `223` sales, `120` purchases) | **YES (Primary Source of Truth)** |
| Host MariaDB (macOS) | `mariadbd` (PID `1036`) | `127.0.0.1:3306` | MariaDB | `stockmate_r4_compatibility` (`13` users, `8` tenants, `130` tables), `stockmate_restore_test` (`120` tables), `stockmate_stage` (`2` users, `1` tenant) | No (older host compatibility/staging copies) |
| `stockmate-ai-qa` (Docker) | `stockmate_qa_mysql` | `127.0.0.1:33086` | MySQL `8.0.46` | `stockmate_ai_qa` (`142` tables, `2` seeded users, `0` products) | No (initial clean AI QA DB; preserved untouched) |

To inspect and back up `digital_inventory_pos` with zero writes to the original Docker volume, `digital-inventory-with-pos_digital_inventory_pos_mysql_data` was mounted strictly **read-only (`:ro`)** into a helper container, copied (excluding binlogs) into a temporary isolated ext4 volume, dumped cleanly, and then the temporary inspection container and copy volume were removed cleanly.

---

## 2. Backup Location and Verification

- **Backup Directory:** `/Users/macminim4/Backups/StockMate_Original_DB_PreUnified_20261230/`
- **Files Created:**
  - `digital_inventory_pos_20261230.sql` (`12 MB`, `130` `CREATE TABLE` statements, footer `-- Dump completed on 2026-12-30 18:12:59`)
  - `digital_inventory_pos_20261230.sql.gz` (`2.0 MB`)
  - `SHA256SUMS.txt` (`85 B`)
  - `mysqldump.stderr.log`
- **Verification Results:**
  - `shasum -a 256 -c SHA256SUMS.txt`: `digital_inventory_pos_20261230.sql: OK`, `digital_inventory_pos_20261230.sql.gz: OK`
  - `gzip -t digital_inventory_pos_20261230.sql.gz`: exited `0` (valid)
  - Logical SQL restore verification into `stockmate_qa_unified` completed with exit code `0`, `0` SQL errors, `130` tables restored, and exact row-count parity across all inspected tables.

---

## 3. Unified QA Database Configuration

- **Unified QA Database Name:** `stockmate_qa_unified` (created cleanly inside `stockmate_qa_mysql` with `utf8mb4` / `utf8mb4_unicode_ci`, preserving `stockmate_ai_qa` and original volumes).
- **Updated QA Config:** [`docker/qa/.env.qa`](file:///Users/macminim4/Projects/StockMate/docker/qa/.env.qa) switched `DB_DATABASE=stockmate_qa_unified`.
- **Recreated Services:** `qa_app`, `qa_worker`, and `qa_scheduler` recreated against `stockmate_qa_unified`; verified `DB::connection()->getDatabaseName() === 'stockmate_qa_unified'`.

---

## 4. Data Restoration Results

- Restored `digital_inventory_pos_20261230.sql` into `stockmate_qa_unified`.
- Post-restore table count: **130 tables** (matches source `130` tables).
- All primary keys, foreign keys, user password hashes, tenant UUIDs, store mappings, product/stock rows, purchases, sales, and expense records preserved cleanly.

---

## 5. Migration & Seeder Results

Running `php artisan migrate:status` against restored `stockmate_qa_unified` showed `192` already-applied migrations (up to `2026_12_26_200002_create_recurring_expense_occurrences_table`) and `13` pending migrations:

1. `2026_12_26_100001_add_historical_cash_drawer_snapshots` (`16 ms`) — additive nullable columns on `cash_counts` & `cash_count_items`.
2. `2026_12_30_100001_create_ai_providers_table` through `2026_12_30_100012_create_ai_action_proposals_table` — all **12 AI Copilot schema migrations** (`12 ms`–`56 ms` each, `0` errors).

Idempotent AI seeders executed cleanly (without running `DatabaseSeeder`, leaving original users and business data untouched):
- `Database\Seeders\AiProviderDefaultsSeeder`: seeded `4` AI providers (`openai`, `gemini`, `anthropic`, `groq`, disabled by default), `8` AI models, `7` feature routes, and `8` agent configurations.
- `Database\Seeders\AiSaasModulesSeeder`: seeded SaaS module `ai_suite` and features `ai_copilot`, `ai_actions`, `ai_voice`, `ai_custom_instructions` (with `default_enabled = false`).
- Before enabling AI entitlements on existing QA plans, testing `GET /api/ai/conversations` as `owner@freshmart.demo` returned HTTP **`403`** (`"Your current subscription plan does not include access to this feature."`), verifying SaaS plan gating.
- Using `App\Services\Saas\EntitlementResolverService::syncPlanEntitlements()` (audited via `saas_entitlement_audit_logs` under `superadmin@stockmate.com`), AI features `ai_copilot`, `ai_actions`, `ai_voice`, `ai_custom_instructions` were enabled inside `stockmate_qa_unified` for Plan `1477` (`Test 7 Days Plan`) and Plan `1478` (`QA Unrestricted Plan`).

Total tables after migrations: **142 tables** (`205` applied migrations).

---

## 6. Original Login Verification

All tested original accounts logged in successfully via `POST http://127.0.0.1:8095/api/login` using their original existing password hashes (no password resets, no replacement users):

| Original Account | Role(s) | Tenant ID | Login HTTP | `/api/config` HTTP | `/api/ai/conversations` HTTP | `/api/products` Check |
|---|---|---|---|---|---|---|
| `superadmin@stockmate.com` | `superadmin` | `NULL` | `200` | `200` | `200` | `403` (correct Super Admin POS isolation) |
| `admin@stockmate.com` | `admin` | `f58e82d5-2dd0-460a-be33-2a6b8cda9ad1` | `200` | `200` | `200` | `200` (`159` products) |
| `owner@freshmart.demo` | `admin` | `afa562da-b1d3-40e7-9889-8b44d7ed0379` | `200` | `200` | `200` | `200` (`162` products) |
| `manager.central@freshmart.demo` | `freshmart_branch_manager` | `afa562da-b1d3-40e7-9889-8b44d7ed0379` | `200` | `200` | `200` | `200` (`162` products) |
| `inventory@freshmart.demo` | `freshmart_inventory_officer` | `afa562da-b1d3-40e7-9889-8b44d7ed0379` | `200` | `200` | `200` | `200` (`162` products) |
| `cashier.central@freshmart.demo` | `freshmart_cashier` | `afa562da-b1d3-40e7-9889-8b44d7ed0379` | `200` | `200` | `200` | `200` (`162` products) |

---

## 7. Business Data Count Comparison (Source vs Restored & Migrated Unified QA DB)

| Metric / Table | Source (`digital_inventory_pos`) | Unified QA (`stockmate_qa_unified` Post-Migration) | Delta / Match |
|---|---:|---:|---|
| Users (`users`) | `583` | `583` | Exact Match (`0`) |
| Tenants (`tenants`) | `167` | `167` | Exact Match (`0`) |
| Stores (`stores`) | `163` | `163` | Exact Match (`0`) |
| Products (`products`) | `1,099` | `1,099` | Exact Match (`0`) |
| Categories (`product_categories`) | `181` | `181` | Exact Match (`0`) |
| Warehouses (`warehouses`) | `97` | `97` | Exact Match (`0`) |
| Suppliers (`suppliers`) | `139` | `139` | Exact Match (`0`) |
| Purchases (`purchases`) | `120` | `120` | Exact Match (`0`) |
| Purchase Items (`purchase_items`) | `282` | `282` | Exact Match (`0`) |
| Sales (`sales`) | `223` | `223` | Exact Match (`0`) |
| Sale Items (`sale_items`) | `645` | `645` | Exact Match (`0`) |
| Expenses (`expenses`) | `80` | `80` | Exact Match (`0`) |
| Inventory Records (`manage_stocks`) | `999` | `999` | Exact Match (`0`) |
| Total Tables | `130` | `142` | `+12` AI Copilot tables |
| Applied Migrations | `192` | `205` | `+13` (`1` cash drawer snapshot + `12` AI tables) |

---

## 8. AI Copilot, Voice, Defect Fix & Regression QA Results

### 8.1 Defect Found & Fixed During Unified DB QA
- **Finding:** Testing `get_profit_and_loss` against FreshMart's real historical sales/expenses (`2026-11-01` to `2026-12-30`) showed `Net Sales ৳0.00` even though `Gross Profit ৳5,902.00` and `get_sales_summary` net sales were `৳31,908.00`. Root cause: [`ProfitLossTool.php`](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Tools/ProfitLossTool.php#L63-L78) looked up `$pnl['net_sales'] ?? $pnl['total_sales']`, whereas `ProfitCalculationService::getProfitLossSummary()` returns `'Revenue'` (and `'sales'`).
- **Fix:** Updated [`ProfitLossTool.php`](file:///Users/macminim4/Projects/StockMate/app/Services/AI/Tools/ProfitLossTool.php#L63) to check `$pnl['Revenue'] ?? $pnl['net_sales'] ?? $pnl['total_sales'] ?? $pnl['sales'] ?? 0`.
- **Re-verified Output:** `P&L 2026-11-01 to 2026-12-30: Net Sales ৳31,908.00, Gross Profit ৳5,902.00, Expenses ৳130,100.00, Net Profit ৳-124,198.00.`

### 8.2 AI Copilot, Tools, Drafts, Voice & Tenant Isolation Checks
- **Super Admin AI Control Center API:** All 8 endpoints (`/api/sadmin/ai/dashboard`, `/providers`, `/models`, `/routing`, `/prompts-agents`, `/budgets`, `/usage`, `/logs`) returned HTTP `200` for `superadmin@stockmate.com` and HTTP `403` for `owner@freshmart.demo`.
- **English & Bangla Chat + SSE:** Created conversation (`owner@freshmart.demo`); `POST /messages` (`en` & `bn`) returned HTTP `200` with Bangla Unicode reply cleanly; `POST /stream` streamed `2,190` bytes of `event: status` and `event: delta` SSE frames (`HTTP 200`, `StubAIProvider` offline mode).
- **Tenant Isolation:** Cross-tenant `GET` and `POST` against `owner@freshmart.demo`'s conversation UUID using `admin@stockmate.com`'s bearer token both returned HTTP `404`.
- **Deterministic Business Tools (All 12 Read-Only Tools on Real FreshMart Data):** All `12` tools (`get_sales_summary`, `get_top_selling_products`, `get_inventory_alerts`, `get_stock_movements`, `get_warehouse_valuation` = `৳1,617,194.00` across `13,002.00` units, `search_products_info`, `get_profit_and_loss` = `৳31,908.00` net sales / `৳5,902.00` gross profit, `get_purchase_and_supplier_summary` = `10 POs totaling ৳187,200.00`, `get_expense_summary` = `৳130,100.00` across `15` entries, `get_customer_insights`, `get_cash_drawer_shifts`, `get_business_overview`) executed with `ok=true`.
- **Cashier RBAC Restriction:** `get_profit_and_loss`, `get_expense_summary`, and `propose_purchase_draft` returned blocked/denied for `cashier.central@freshmart.demo`.
- **Draft Proposals & Confirmation (MySQL Strict Mode):** Verified within a rollback-safe transaction over real FreshMart FKs (`product_category_id`, `brand_id`, `product_unit`, `warehouse_id`, `supplier_id`):
  - `propose_product_draft` -> `ConfirmationManager::confirm()` -> `status=executed`, `product_id=4679`, `draft_only=true`.
  - `propose_purchase_draft` -> `ConfirmationManager::confirm()` -> `status=executed`, `purchase_id=650`, `items_created=1`, `grand_total=390`.
  - `ConfirmationManager::cancel()` -> `status=cancelled`.
- **Voice Routing (Bangla & English):** `VoiceProviderManager::resolveStt()` routed to `StubVoiceProvider` (`stub-stt`); `resolveTts()` routed to `StubVoiceProvider` (`stub-tts`); `VoiceService::synthesizeSpeech()` succeeded (`audio/mpeg`, `23` bytes) for both `bn` and `en`.

### 8.3 Existing POS Regression & Automated Test Suites
- **Existing POS API Endpoints (`owner@freshmart.demo`):** `/api/products`, `/api/sales`, `/api/purchases`, `/api/expenses`, `/api/customers`, `/api/suppliers`, `/api/warehouses`, and `/api/today-sales-purchases-count` all returned HTTP `200` with FreshMart's exact tenant datasets.
- **PHPUnit AI Suites (post-fix, SQLite `:memory:` isolation):**
  - `vendor/bin/phpunit tests/Unit/AI`: **4 passed, 4 total** (`18 assertions`).
  - `vendor/bin/phpunit tests/Feature/AI`: **34 passed, 34 total** (`268 assertions`).
- **Jest AI Suite:** `npx jest resources/pos/src/__tests__/aiCopilotWidget.test.js --watchAll=false`: **4 passed, 4 total** (1 pre-existing React `act(...)` console warning inside `CopilotDrawer` test).
- **Live Headless Chrome Browser QA (`http://127.0.0.1:8095`):**
  - Logged in via UI as `owner@freshmart.demo`, `admin@stockmate.com`, and `superadmin@stockmate.com`.
  - Verified Store Dashboard launcher (`.sm-copilot-launcher`), Bangla SSE reply inside `#sm-copilot-panel`, `Escape` drawer close, `/user/products`, `/user/pos` non-interference (`posNoCopilotLauncher: true`), `/admin/ai/dashboard` (`StockMate AI Control Center`), and `/admin/ai/prompts` (`Sales Analyst Agent` + 8 agents).
  - **Console Errors:** `0` | **Page Errors:** `0` | **HTTP >=400 Errors:** `0`.

---

## 9. Remaining Issues & Current Limitations

1. **Offline AI Provider Stub Mode:** In QA (`docker/qa/.env.qa`), `AI_ALLOW_STUB_FALLBACK=true` is active and all 4 external providers (`openai`, `gemini`, `anthropic`, `groq`) remain disabled with no external API keys set. Live LLM completions and real audio STT/TTS require entering valid provider API keys via Super Admin -> AI Management -> Providers (plus enabling desired providers).
2. **Legacy `stockmate_final` MySQL Container State:** `digital_inventory_pos_mysql` remains in its pre-existing `Exited (255)` state from 2 days ago (not modified/restarted/deleted; host `mariadbd` currently binds `127.0.0.1:3306`), while `digital_inventory_pos_app` remains running cleanly on `127.0.0.1:8000` and all original volumes remain intact.
3. **Production/Staging:** Completely untouched; no deployment or remote push has been executed.
