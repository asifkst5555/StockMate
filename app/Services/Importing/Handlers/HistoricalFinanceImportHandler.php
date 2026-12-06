<?php

namespace App\Services\Importing\Handlers;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ImportJob;
use App\Models\POSRegister;
use App\Models\Store;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Importing\ImportLineageService;
use App\Services\Importing\ImportModuleRegistry;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

class HistoricalFinanceImportHandler
{
    public function __construct(private ImportLineageService $lineageService)
    {
    }

    public function validateRow(array $row, string $module): void
    {
        if ($module === 'income') {
            throw new UnprocessableEntityHttpException(
                'Standalone income import is unsupported: StockMate has no incomes table; import historical sales or sales payments instead.'
            );
        }

        if ($module === 'expenses') {
            if (! isset($row['amount']) || ! is_numeric($row['amount']) || (float) $row['amount'] <= 0) {
                throw new \InvalidArgumentException('Expense amount must be greater than zero.');
            }
            return;
        }

        if ($module === 'cash_registers') {
            if (! isset($row['cash_in_hand']) || ! is_numeric($row['cash_in_hand'])) {
                throw new \InvalidArgumentException('cash_in_hand is required for cash register import.');
            }
        }
    }

    public function processRow(array $row, ImportJob $job, Store $store, string $duplicateStrategy): string
    {
        $this->validateRow($row, $job->module);
        $tenantId = (string) $job->tenant_id;

        if ($job->module === 'expenses') {
            return $this->processExpense($row, $job, $tenantId, $duplicateStrategy);
        }

        if ($job->module === 'cash_registers') {
            return $this->processCashRegister($row, $job, $tenantId, $duplicateStrategy);
        }

        throw new \InvalidArgumentException("Unsupported finance module: {$job->module}");
    }

    private function processExpense(array $row, ImportJob $job, string $tenantId, string $duplicateStrategy): string
    {
        $refCode = ! empty($row['reference_code'])
            ? trim((string) $row['reference_code'])
            : ('HIST_EXP_' . $job->id . '_' . ($row['__row_number'] ?? 0));

        $existing = Expense::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->where('reference_code', $refCode)
            ->first();

        if ($existing) {
            if ($duplicateStrategy === ImportModuleRegistry::DUPLICATE_REJECT) {
                throw new \InvalidArgumentException("Duplicate expense reference_code: {$refCode}");
            }
            return 'skipped';
        }

        $warehouse = Warehouse::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->when(! empty($row['warehouse_id']), fn ($q) => $q->whereKey((int) $row['warehouse_id']))
            ->when(empty($row['warehouse_id']) && ! empty($row['warehouse']), fn ($q) => $q->where('name', trim((string) $row['warehouse'])))
            ->first();

        if (! $warehouse) {
            throw new \InvalidArgumentException('Warehouse not found for expense.');
        }

        $categoryName = trim((string) ($row['category'] ?? 'General'));
        $category = ExpenseCategory::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->where('name', $categoryName)
            ->first();

        if (! $category) {
            $category = ExpenseCategory::create(['name' => $categoryName, 'tenant_id' => $tenantId]);
        }

        $expense = Expense::create([
            'tenant_id' => $tenantId,
            'date' => $row['date'] ?? date('Y-m-d'),
            'warehouse_id' => $warehouse->id,
            'expense_category_id' => $category->id,
            'user_id' => $job->user_id,
            'amount' => (float) $row['amount'],
            'reference_code' => $refCode,
            'title' => $row['title'] ?? $categoryName,
            'details' => $row['details'] ?? 'Historical Expense (Import #' . $job->id . ')',
        ]);

        $this->lineageService->recordCreated($job, Expense::class, $expense->id, [
            'reference_code' => $refCode,
            'amount' => (float) $expense->amount,
        ]);

        return 'created';
    }

    private function processCashRegister(array $row, ImportJob $job, string $tenantId, string $duplicateStrategy): string
    {
        $userId = (int) $job->user_id;
        if (! empty($row['staff_email'])) {
            $user = User::withoutGlobalScope('tenant')
                ->where('tenant_id', $tenantId)
                ->where('email', trim((string) $row['staff_email']))
                ->first();
            if ($user) {
                $userId = (int) $user->id;
            }
        }

        $closedAt = $row['closed_at'] ?? null;
        if ($closedAt) {
            $existing = POSRegister::withoutGlobalScope('tenant')
                ->where('tenant_id', $tenantId)
                ->where('user_id', $userId)
                ->where('closed_at', $closedAt)
                ->exists();

            if ($existing) {
                if ($duplicateStrategy === ImportModuleRegistry::DUPLICATE_REJECT) {
                    throw new \InvalidArgumentException("Duplicate cash register session at {$closedAt}.");
                }
                return 'skipped';
            }
        }

        $register = POSRegister::create([
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'cash_in_hand' => (float) $row['cash_in_hand'],
            'closed_at' => $closedAt ?? now(),
            'cash_in_hand_while_closing' => isset($row['cash_in_hand_while_closing']) ? (float) $row['cash_in_hand_while_closing'] : (float) $row['cash_in_hand'],
            'bank_transfer' => isset($row['bank_transfer']) ? (float) $row['bank_transfer'] : 0.0,
            'cheque' => isset($row['cheque']) ? (float) $row['cheque'] : 0.0,
            'other' => isset($row['other']) ? (float) $row['other'] : 0.0,
            'total_sale' => isset($row['total_sale']) ? (float) $row['total_sale'] : 0.0,
            'total_return' => isset($row['total_return']) ? (float) $row['total_return'] : 0.0,
            'total_amount' => isset($row['total_amount']) ? (float) $row['total_amount'] : (float) ($row['total_sale'] ?? 0.0),
            'notes' => $row['notes'] ?? 'Historical Cash Register (Import #' . $job->id . ')',
        ]);

        $this->lineageService->recordCreated($job, POSRegister::class, $register->id, [
            'user_id' => $userId,
            'total_sale' => (float) $register->total_sale,
            'closed_at' => (string) $register->closed_at,
        ]);

        return 'created';
    }
}
