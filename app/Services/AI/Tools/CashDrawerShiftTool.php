<?php

namespace App\Services\AI\Tools;

use App\Services\AI\Contracts\AIToolInterface;
use App\Services\AI\DTO\AICopilotContext;
use App\Services\AI\DTO\ToolResultDTO;
use App\Services\CashDrawer\CashDrawerReportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class CashDrawerShiftTool implements AIToolInterface
{
    public function __construct(
        private readonly CashDrawerReportService $cashDrawerReportService,
        private readonly ToolArgumentValidator $validator,
    ) {
    }

    public function name(): string
    {
        return 'get_cash_drawer_shifts';
    }

    public function description(): string
    {
        return 'Retrieve POS register shift reconciliation report with automatic blind-closing redaction and cashier shift access controls.';
    }

    public function parametersSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'period' => ['type' => 'string', 'enum' => ['today', 'yesterday', 'week', 'month', 'custom']],
                'start_date' => ['type' => 'string'],
                'end_date' => ['type' => 'string'],
                'warehouse_id' => ['type' => 'integer'],
                'status' => ['type' => 'string', 'enum' => ['open', 'closed_pending_review', 'reconciled', 'disputed']],
            ],
        ];
    }

    public function requiredPermissions(): array
    {
        return ['view_pos_screen', 'manage_pos_screen', 'view_all_pos_shifts', 'view_sales_reports', 'manage_reports'];
    }

    public function isMutating(): bool
    {
        return false;
    }

    public function execute(array $arguments, AICopilotContext $context): ToolResultDTO
    {
        if (! Schema::hasTable('pos_register_shifts')) {
            return new ToolResultDTO(true, $this->name(), ['shifts' => []], 'Cash drawer shift table not initialized.');
        }

        $range = $this->validator->resolveDateRange($arguments, 'today');
        $scope = $this->validator->resolveWarehouseScope($arguments, $context);

        $req = Request::create('/api/cash-drawer/reports', 'GET', array_filter([
            'store_id' => $context->storeId,
            'start_date' => $range['start'],
            'end_date' => $range['end'],
            'warehouse_id' => $scope['warehouse_id'],
            'status' => $arguments['status'] ?? null,
        ], fn ($v) => $v !== null && $v !== ''));

        $report = $this->cashDrawerReportService->buildReport($context->user, $context->tenantId, $req);

        return new ToolResultDTO(
            true,
            $this->name(),
            $report,
            sprintf('Retrieved cash drawer shift report for %s to %s.', $range['start'], $range['end'])
        );
    }
}
