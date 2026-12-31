<?php

namespace App\Services\AI\Tools;

use App\Models\Expense;
use App\Services\AI\Contracts\AIToolInterface;
use App\Services\AI\DTO\AICopilotContext;
use App\Services\AI\DTO\ToolResultDTO;
use App\Services\RecurringExpense\RecurringExpenseService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ExpenseSummaryTool implements AIToolInterface
{
    public function __construct(
        private readonly ToolArgumentValidator $validator,
        private readonly ?RecurringExpenseService $recurringService = null,
    ) {
    }

    public function name(): string
    {
        return 'get_expense_summary';
    }

    public function description(): string
    {
        return 'Get store expenses by category, comparison vs prior period, and active recurring expense schedules.';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'period' => ['type' => 'string', 'enum' => ['today', 'yesterday', 'week', 'month', 'last_month', 'last_30_days', 'custom']],
                'start_date' => ['type' => 'string'],
                'end_date' => ['type' => 'string'],
                'warehouse_id' => ['type' => 'integer'],
                'include_recurring' => ['type' => 'boolean'],
            ],
        ];
    }

    public function requiredPermissions(): array
    {
        return ['manage_expenses', 'view_expenses', 'view_profit_loss_reports', 'manage_reports'];
    }

    public function isMutating(): bool
    {
        return false;
    }

    public function execute(array $arguments, AICopilotContext $context): ToolResultDTO
    {
        $range = $this->validator->resolveDateRange($arguments, 'month');
        $scope = $this->validator->resolveWarehouseScope($arguments, $context);

        $query = Expense::withoutGlobalScopes()
            ->where('expenses.tenant_id', $context->tenantId)
            ->whereDate('expenses.date', '>=', $range['start'])
            ->whereDate('expenses.date', '<=', $range['end']);

        if (Schema::hasColumn('expenses', 'lifecycle_state')) {
            $query->where(function ($q) {
                $q->whereNotIn('expenses.lifecycle_state', ['draft', 'pending_approval', 'voided', 'reversed'])
                    ->orWhereNull('expenses.lifecycle_state');
            });
        }
        if ($scope['warehouse_id'] !== null) {
            $query->where('expenses.warehouse_id', $scope['warehouse_id']);
        } elseif ($scope['warehouse_ids'] !== null && $scope['warehouse_ids'] !== []) {
            $query->where(function ($q) use ($scope) {
                $q->whereIn('expenses.warehouse_id', $scope['warehouse_ids'])->orWhereNull('expenses.warehouse_id');
            });
        }

        $total = round((float) (clone $query)->sum('expenses.amount'), 2);
        $count = (int) (clone $query)->count();

        $byCategory = (clone $query)
            ->leftJoin('expense_categories', 'expense_categories.id', '=', 'expenses.expense_category_id')
            ->selectRaw("COALESCE(expense_categories.name, 'Uncategorized') as category_name, COUNT(expenses.id) as entries, SUM(expenses.amount) as category_total")
            ->groupBy('expense_categories.name')
            ->orderByDesc('category_total')
            ->get()
            ->map(fn ($r) => [
                'category' => (string) $r->category_name,
                'entries' => (int) $r->entries,
                'total' => round((float) $r->category_total, 2),
            ])->all();

        $prevEnd = Carbon::parse($range['start'])->subDay();
        $prevStart = $prevEnd->copy()->subDays($range['days'] - 1);
        $prevQuery = Expense::withoutGlobalScopes()
            ->where('tenant_id', $context->tenantId)
            ->whereDate('date', '>=', $prevStart->toDateString())
            ->whereDate('date', '<=', $prevEnd->toDateString());
        if (Schema::hasColumn('expenses', 'lifecycle_state')) {
            $prevQuery->where(function ($q) {
                $q->whereNotIn('lifecycle_state', ['draft', 'pending_approval', 'voided', 'reversed'])
                    ->orWhereNull('lifecycle_state');
            });
        }
        if ($scope['warehouse_id'] !== null) {
            $prevQuery->where('warehouse_id', $scope['warehouse_id']);
        } elseif ($scope['warehouse_ids'] !== null && $scope['warehouse_ids'] !== []) {
            $prevQuery->where(function ($q) use ($scope) {
                $q->whereIn('warehouse_id', $scope['warehouse_ids'])->orWhereNull('warehouse_id');
            });
        }
        $prevTotal = round((float) $prevQuery->sum('amount'), 2);

        $recurringSummary = null;
        if (($arguments['include_recurring'] ?? true) && Schema::hasTable('recurring_expenses') && $this->recurringService) {
            try {
                $res = $this->recurringService->listSchedules($context->user, ['per_page' => 5]);
                $recurringSummary = $res['summary'] ?? null;
            } catch (\Throwable) {
                $recurringSummary = null;
            }
        }

        return new ToolResultDTO(
            true,
            $this->name(),
            [
                'currency' => $context->currencySymbol,
                'period' => $range,
                'entries_count' => $count,
                'total_expenses' => $total,
                'previous_period_expenses' => $prevTotal,
                'delta' => round($total - $prevTotal, 2),
                'by_category' => $byCategory,
                'recurring_summary' => $recurringSummary,
            ],
            sprintf('Expenses %s to %s: %s%s across %d entries.', $range['start'], $range['end'], $context->currencySymbol, number_format($total, 2), $count)
        );
    }
}
