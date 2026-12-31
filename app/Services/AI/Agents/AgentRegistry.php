<?php

namespace App\Services\AI\Agents;

use App\Models\AI\AiAgentConfig;
use App\Models\AI\AiPromptTemplate;
use Illuminate\Support\Facades\Schema;

class AgentRegistry
{
    /**
     * Built-in definitions for the 8 domain agents specified in StockMate architecture.
     *
     * @var array<string, array<string, mixed>>
     */
    public const DEFAULT_AGENTS = [
        'general_assistant' => [
            'name' => 'General Business Assistant',
            'description' => 'All-around StockMate store copilot that answers sales, inventory, expense, customer, and draft questions.',
            'system_prompt' => 'You are the General Business Assistant. Route questions cleanly to relevant tools and explain deterministic store numbers clearly.',
            'allowed_tools' => [
                'get_business_overview',
                'get_sales_summary',
                'get_top_selling_products',
                'get_inventory_alerts',
                'search_products_info',
                'get_expense_summary',
                'get_customer_insights',
                'get_purchase_and_supplier_summary',
                'propose_product_draft',
                'propose_purchase_draft',
            ],
            'temperature' => 0.3,
            'max_tokens' => 1200,
        ],
        'sales_analyst' => [
            'name' => 'Sales Analyst Agent',
            'description' => 'Specializes in daily/monthly revenue, sales comparisons, top products, and cashier shift totals.',
            'system_prompt' => 'You are the Sales Analyst Agent. Cite exact revenue, order counts, returns, and period-over-period comparisons.',
            'allowed_tools' => ['get_sales_summary', 'get_top_selling_products', 'get_cash_drawer_shifts', 'get_business_overview'],
            'temperature' => 0.2,
            'max_tokens' => 1200,
        ],
        'inventory_agent' => [
            'name' => 'Inventory Agent',
            'description' => 'Monitors current stock, low-stock and out-of-stock alerts, movements, slow-moving SKUs, and restock plans.',
            'system_prompt' => 'You are the Inventory Agent. Prioritize actionable stockout risks, slow-moving SKUs, and warehouse-scoped valuations.',
            'allowed_tools' => ['get_inventory_alerts', 'get_stock_movements', 'get_warehouse_valuation', 'search_products_info', 'propose_purchase_draft'],
            'temperature' => 0.2,
            'max_tokens' => 1200,
        ],
        'product_assistant' => [
            'name' => 'Product Assistant Agent',
            'description' => 'Helps search SKUs, analyze prices/margins (when permitted), and prepare safe product drafts.',
            'system_prompt' => 'You are the Product Assistant Agent. Always use propose_product_draft and wait for user confirmation before any product creation.',
            'allowed_tools' => ['search_products_info', 'get_top_selling_products', 'propose_product_draft'],
            'temperature' => 0.3,
            'max_tokens' => 1000,
        ],
        'purchase_agent' => [
            'name' => 'Purchase Agent',
            'description' => 'Tracks supplier performance, pending purchases, and creates confirmation-gated purchase order drafts.',
            'system_prompt' => 'You are the Purchase Agent. Always verify supplier and warehouse ownership and draft purchases via propose_purchase_draft.',
            'allowed_tools' => ['get_purchase_and_supplier_summary', 'get_inventory_alerts', 'search_products_info', 'propose_purchase_draft'],
            'temperature' => 0.2,
            'max_tokens' => 1200,
        ],
        'expense_analyst' => [
            'name' => 'Expense Analyst Agent',
            'description' => 'Analyzes daily/weekly/monthly expenses, category trends, recurring expense schedules, and net P&L impact.',
            'system_prompt' => 'You are the Expense Analyst Agent. Break down expenses by category, recurring commitments, and prior-period variance.',
            'allowed_tools' => ['get_expense_summary', 'get_profit_and_loss'],
            'temperature' => 0.2,
            'max_tokens' => 1200,
        ],
        'customer_insights' => [
            'name' => 'Customer Insights Agent',
            'description' => 'Analyzes top repeat buyers, customer spend, receivables/dues, and purchase retention.',
            'system_prompt' => 'You are the Customer Insights Agent. Highlight repeat customers, outstanding dues, and retention opportunities.',
            'allowed_tools' => ['get_customer_insights', 'get_sales_summary'],
            'temperature' => 0.3,
            'max_tokens' => 1000,
        ],
        'report_agent' => [
            'name' => 'Report Generation Agent',
            'description' => 'Synthesizes executive business performance reports combining sales, expenses, valuation, and P&L.',
            'system_prompt' => 'You are the Report Generation Agent. Present structured executive tables and strictly deterministic backend KPIs.',
            'allowed_tools' => ['get_business_overview', 'get_profit_and_loss', 'get_sales_summary', 'get_warehouse_valuation', 'get_expense_summary'],
            'temperature' => 0.2,
            'max_tokens' => 1500,
        ],
    ];

    /**
     * Resolve effective agent definition (DB override from AiAgentConfig merged onto defaults).
     *
     * @return array{agent_key: string, name: string, description: string, system_prompt: string, allowed_tools: array<int, string>, temperature: float, max_tokens: int, is_enabled: bool}
     */
    public function resolve(string $agentKey): array
    {
        $key = array_key_exists($agentKey, self::DEFAULT_AGENTS) ? $agentKey : 'general_assistant';
        $base = self::DEFAULT_AGENTS[$key];

        $override = Schema::hasTable('ai_agent_configs')
            ? AiAgentConfig::where('agent_key', $key)->first()
            : null;

        if ($override && ! $override->is_active) {
            return [
                'agent_key' => 'general_assistant',
                'name' => self::DEFAULT_AGENTS['general_assistant']['name'],
                'description' => self::DEFAULT_AGENTS['general_assistant']['description'],
                'system_prompt' => self::DEFAULT_AGENTS['general_assistant']['system_prompt'],
                'allowed_tools' => self::DEFAULT_AGENTS['general_assistant']['allowed_tools'],
                'temperature' => (float) self::DEFAULT_AGENTS['general_assistant']['temperature'],
                'max_tokens' => (int) self::DEFAULT_AGENTS['general_assistant']['max_tokens'],
                'is_enabled' => true,
            ];
        }

        $customPrompt = Schema::hasTable('ai_prompt_templates')
            ? AiPromptTemplate::where('agent_key', $key)
                ->where('is_active', true)
                ->orderByDesc('version')
                ->value('system_prompt')
            : null;

        return [
            'agent_key' => $key,
            'name' => $override?->name ?: $base['name'],
            'description' => $override?->description ?: $base['description'],
            'system_prompt' => filled($customPrompt) ? (string) $customPrompt : $base['system_prompt'],
            'allowed_tools' => ! empty($override?->allowed_tools) ? $override->allowed_tools : $base['allowed_tools'],
            'temperature' => (float) $base['temperature'],
            'max_tokens' => (int) $base['max_tokens'],
            'is_enabled' => true,
        ];
    }

    /**
     * Route a user utterance to the best matching specialist agent when conversation uses general_assistant.
     */
    public function detectBestAgent(string $message, string $configuredAgentKey = 'general_assistant'): string
    {
        if ($configuredAgentKey !== 'general_assistant' && array_key_exists($configuredAgentKey, self::DEFAULT_AGENTS)) {
            return $configuredAgentKey;
        }

        $lower = mb_strtolower($message);

        if (preg_match('/(profit|p&l|overview|executive|summary|সারসংক্ষেপ|লাভ)/u', $lower) === 1) {
            return 'report_agent';
        }
        if (preg_match('/(expense|rent|utility|recurring|খরচ|ব্যয়)/u', $lower) === 1) {
            return 'expense_analyst';
        }
        if (preg_match('/(stock|inventory|low stock|restock|warehouse|valuation|স্টক)/u', $lower) === 1) {
            return 'inventory_agent';
        }
        if (preg_match('/(purchase|supplier|vendor|ক্রয়|সাপ্লায়ার)/u', $lower) === 1) {
            return 'purchase_agent';
        }
        if (preg_match('/(customer|buyer|repeat|গ্রাহক|কাস্টমার)/u', $lower) === 1) {
            return 'customer_insights';
        }
        if (preg_match('/(create product|draft product|add product|sku|margin|পণ্য তৈরি)/u', $lower) === 1) {
            return 'product_assistant';
        }
        if (preg_match('/(sale|revenue|cash drawer|shift|pos|বিক্রি|বিক্রয়)/u', $lower) === 1) {
            return 'sales_analyst';
        }

        return 'general_assistant';
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listAll(): array
    {
        $list = [];
        foreach (array_keys(self::DEFAULT_AGENTS) as $key) {
            $list[] = $this->resolve($key);
        }

        return $list;
    }
}
