# 06 — AI Agent & Business Tool Catalog

> **Core Invariant:** Every financial, inventory, sales, purchase, customer, and expense figure returned by the AI Copilot MUST originate from StockMate's deterministic backend services and tenant-scoped queries. The LLM never guesses, extrapolates, or invents numbers, and never executes raw SQL.

---

## 1. Agent Architecture

Instead of monolithic prompts, `AICopilotOrchestrator` classifies/routes user intent through a centralized `AgentRegistry` to specialized domain agents. Each agent receives:
- Domain-specific system instructions
- Strictly scoped subset of authorized tools (filtered by `User::hasPermissionTo()`, `PlanFeatureService`, and `UserAuthorizationService` warehouse/store scopes)

| Agent Key | Responsibility | Primary Existing StockMate Services Reused |
| :--- | :--- | :--- |
| `general_assistant` | Platform navigation, mixed-domain queries, summarization, bilingual Bangla/English help | `UserAPIController::config` entitlements, read-only overview tools |
| `sales_analyst` | Daily/monthly sales, period comparisons, top-selling products, POS shift/register summaries, trends | `SalesReportQueryService`, `ProfitCalculationService`, `DashboardAPIController` queries, `CashDrawerShiftService` |
| `inventory_agent` | Stock levels, low/out-of-stock alerts, stock movement ledger, slow-moving SKUs, restock recommendations | `StockMovementService`, `ManageStock`, `WarehouseInventoryValuationService`, `InventoryCostingService` |
| `product_assistant` | Product/variation search, pricing/margin/profitability check, product draft creation (with confirmation) | `Product`, `MainProduct`, `ProfitCalculationService`, `ProductRepository` |
| `purchase_agent` | Purchase summaries, pending/ordered purchases, supplier dues/ledger & performance | `PurchaseRepository`, `PurchasePaymentService`, `Supplier` |
| `expense_analyst` | Daily/weekly/monthly expenses, category breakdown, recurring schedules, period comparisons | `ExpenseRepository`, `RecurringExpenseService`, `ProfitCalculationService` |
| `customer_insights` | Top customers, repeat-buyer analysis, customer due/payment & purchase history | `Customer`, `Sale`, `ReportAPIController` customer queries |
| `report_agent` | Multi-module executive summaries & report preparation (links to existing PDF/Excel exports) | `UniversalReportService`, `CustomReportQueryService`, `PaymentReportQueryService` |

---

## 2. Deterministic Business Tool Catalog

### 2.1 Sales Tools (Read-Only)
| Tool Name | Required Permission (`any`) | Plan Feature | Backing Service / Model | Inputs |
| :--- | :--- | :--- | :--- | :--- |
| `get_sales_summary` | `view_sales_reports`, `view_sale`, `manage_sale`, `manage_reports`, `view_dashboard` | `pos_management` | `SalesReportQueryService` + `ProfitCalculationService` | `start_date`, `end_date`, `warehouse_id?` |
| `compare_sales_periods` | `view_sales_reports`, `manage_reports` | `reports` | `ProfitCalculationService` | `period_a_start`, `period_a_end`, `period_b_start`, `period_b_end`, `warehouse_id?` |
| `get_top_selling_products` | `view_operational_reports`, `view_sales_reports`, `manage_reports`, `view_dashboard` | `pos_management` | `SalesReportQueryService` / `SaleItem` | `start_date`, `end_date`, `limit (1-20)`, `warehouse_id?` |
| `get_sales_trends` | `view_sales_reports`, `view_profit_loss_reports`, `manage_reports` | `reports` | `ProfitCalculationService::getProfitabilityChartSeries()` | `start_date`, `end_date`, `group_by (day/week/month)`, `warehouse_id?` |
| `get_pos_shift_summary` | `view_all_pos_shifts`, `view_pos_screen`, `manage_pos_screen`, `view_sales_reports` | `pos_management` | `CashDrawerShiftService` | `date?`, `shift_id?` |

### 2.2 Inventory Tools (Read-Only)
| Tool Name | Required Permission (`any`) | Plan Feature | Backing Service / Model | Inputs |
| :--- | :--- | :--- | :--- | :--- |
| `get_current_stock` | `view_products`, `manage_products`, `view_operational_reports`, `manage_reports` | `inventory_management` | `ManageStock` (tenant + warehouse scoped) | `search?`, `product_id?`, `warehouse_id?`, `limit (1-25)` |
| `get_low_stock_alerts` | `view_products`, `manage_products`, `view_operational_reports`, `manage_reports`, `view_dashboard` | `inventory_management` | `ManageStock` + `Product.stock_alert` | `warehouse_id?`, `include_out_of_stock (bool)`, `limit (1-30)` |
| `get_stock_movements` | `view_operational_reports`, `manage_reports`, `manage_products` | `inventory_management` | `StockMovement` / `StockMovementService` | `product_id?`, `warehouse_id?`, `start_date?`, `end_date?`, `type?`, `limit` |
| `get_slow_moving_products` | `view_operational_reports`, `manage_reports`, `manage_products` | `reports` | Deterministic join: `ManageStock` (> 0) vs `SaleItem` velocity over `days` | `days (30/60/90)`, `warehouse_id?`, `limit (1-20)` |
| `get_restock_recommendations` | `view_products`, `manage_products`, `create_purchase`, `manage_purchase` | `inventory_management` | Deterministic avg daily sales velocity × `lead_days` minus current stock | `warehouse_id?`, `lead_days (default 14)`, `limit (1-20)` |
| `get_warehouse_valuation` | `view_warehouse_valuation_reports`, `view_stock_valuation_reports`, `manage_reports` | `reports` | `WarehouseInventoryValuationService` | `warehouse_id?` |

### 2.3 Product Tools (Read & Draft-Write)
| Tool Name | Mode | Required Permission (`any`) | Plan Feature | Backing Service / Model |
| :--- | :--- | :--- | :--- | :--- |
| `search_products` | Read | `view_products`, `manage_products`, `view_pos_screen` | `inventory_management` | `Product` / `MainProduct` (barcode, code, name) |
| `get_product_profitability` | Read | `view_profit_loss_reports`, `view_cost_margin_reports`, `manage_reports` *(never exposed to staff without cost/margin permission!)* | `reports` | `ProfitCalculationService` + `SaleItem` (`product_cost` vs net price) |
| `propose_product_draft` | **Write (Confirmation Required)** | `create_products`, `manage_products` | `inventory_management` + `ai_actions` | Creates `ai_action_proposals` (`status=pending_confirmation`); upon user confirm, invokes `ProductRepository` + `SubscriptionQuotaService::assertCanCreate('products')` |

### 2.4 Purchase & Supplier Tools (Read & Draft-Write)
| Tool Name | Mode | Required Permission (`any`) | Plan Feature | Backing Service / Model |
| :--- | :--- | :--- | :--- | :--- |
| `get_purchase_summary` | Read | `view_purchase`, `manage_purchase`, `manage_reports` | `inventory_management` | `Purchase` + `PurchaseReturn` |
| `get_pending_purchases` | Read | `view_purchase`, `manage_purchase` | `inventory_management` | `Purchase` (`status` ordered/pending) |
| `get_supplier_performance` | Read | `view_suppliers`, `manage_suppliers`, `view_customer_supplier_reports`, `manage_reports` | `inventory_management` | `Supplier` + `Purchase` + `PurchasePaymentService` ledger |
| `propose_purchase_draft` | **Write (Confirmation Required)** | `create_purchase`, `manage_purchase` | `inventory_management` + `ai_actions` | Creates `ai_action_proposals` (`status=pending_confirmation`) with supplier, warehouse, items, unit costs; executes via `PurchaseRepository` only after confirmation |

### 2.5 Expense Tools (Read-Only)
| Tool Name | Required Permission (`any`) | Plan Feature | Backing Service / Model | Inputs |
| :--- | :--- | :--- | :--- | :--- |
| `get_expense_summary` | `view_expenses`, `manage_expenses`, `view_operational_reports`, `manage_reports` | *(core)* | `Expense` + `ExpenseCategory` | `period (today/week/month/custom)`, `start_date?`, `end_date?`, `warehouse_id?` |
| `get_recurring_expenses` | `view_expenses`, `manage_expenses` | *(core)* | `RecurringExpenseService` | `status? (active/paused)`, `upcoming_days?` |
| `compare_expenses` | `view_expenses`, `manage_expenses`, `manage_reports` | `reports` | `Expense` period aggregation | `period_a_start`, `period_a_end`, `period_b_start`, `period_b_end` |

### 2.6 Customer Tools (Read-Only)
| Tool Name | Required Permission (`any`) | Plan Feature | Backing Service / Model | Inputs |
| :--- | :--- | :--- | :--- | :--- |
| `get_customer_insights` | `view_customers`, `manage_customers`, `view_customer_supplier_reports`, `manage_reports` | `pos_management` | `Customer` + `Sale` aggregates | `start_date?`, `end_date?`, `limit` |
| `get_repeat_customers` | `view_customers`, `manage_customers`, `view_customer_supplier_reports`, `manage_reports` | `pos_management` | `Sale` grouped by `customer_id` (`count >= 2`) | `start_date?`, `end_date?`, `min_orders (default 2)`, `limit` |
| `get_customer_purchase_history` | `view_customers`, `manage_customers`, `view_sale` | `pos_management` | `Sale` + `SaleReturn` + `SalesPayment` | `customer_id` or `search`, `limit` |

### 2.7 Report Tools (Read-Only)
| Tool Name | Required Permission (`any`) | Plan Feature | Backing Service / Model | Inputs |
| :--- | :--- | :--- | :--- | :--- |
| `get_profit_loss_report` | `view_profit_loss_reports`, `manage_reports` | `reports` | `ProfitCalculationService::getProfitLossSummary()` | `start_date`, `end_date`, `warehouse_id?` |
| `get_business_performance_summary` | `view_dashboard`, `manage_dashboard`, `manage_reports` *(sub-sections filtered by granular permissions)* | `reports` | Combines `ProfitCalculationService`, `SalesReportQueryService`, `ManageStock`, `Expense` | `period (today/7d/30d/month)` |
| `prepare_report_preview` | `export_custom_reports`, `manage_reports` | `reports` | `UniversalReportService::preview()` | `module (sales/purchases/expenses/stock)`, `filters` |

---

## 3. Confirmation Workflow for Safe Actions

```mermaid
sequenceDiagram
    participant U as Authorized Store User
    participant UI as StockMate Copilot UI
    participant API as CopilotController
    participant LLM as AI Provider
    participant Store as ai_action_proposals

    U->>UI: "Create a draft product Organic Rice 5kg at 450 BDT"
    UI->>API: POST /api/ai/conversations/{id}/stream
    API->>LLM: Prompt + propose_product_draft schema
    LLM-->>API: tool_call propose_product_draft(...)
    API->>API: Validate args + check create_products + check quota
    API->>Store: Insert PendingAIAction (expires in 15m, status=pending)
    API-->>UI: SSE event: action_proposal (diff/preview card)
    UI-->>U: Shows Confirm & Create / Cancel buttons
    U->>UI: Clicks "Confirm & Create"
    UI->>API: POST /api/ai/actions/{proposal_id}/confirm
    API->>API: Re-verify auth, tenant_id, permission, status=pending, not expired
    API->>Store: Execute via ProductRepository inside DB transaction + AuditLog
    API-->>UI: 200 OK + created product reference link
```

- **Strict Rules:**
  - Confirmations are bound to `(id, tenant_id, user_id)` — another user or tenant cannot confirm someone else's proposal.
  - Financial posting actions (completing a POS sale, voiding an invoice, approving cash-drawer reconciliation, modifying user roles, or deleting records) are **never** exposed as direct AI mutations; AI can only navigate or explain the existing `LifecycleController` / POS workflow.
