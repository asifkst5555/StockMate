<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Http\Requests\CreateExpenseRequest;
use App\Http\Requests\UpdateExpenseRequest;
use App\Http\Resources\ExpenseCollection;
use App\Http\Resources\ExpenseResource;
use App\Models\Expense;
use App\Models\Warehouse;
use App\Repositories\ExpenseRepository;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Prettus\Validator\Exceptions\ValidatorException;

/**
 * Class ExpenseAPIController
 */
class ExpenseAPIController extends AppBaseController
{
    /** @var ExpenseRepository */
    private $expenseRepository;

    public function __construct(ExpenseRepository $expenseRepository)
    {
        $this->expenseRepository = $expenseRepository;
    }

    public function index(Request $request): ExpenseCollection
    {
        $perPage = getPageSize($request);
        $relations = ['warehouse', 'expenseCategory', 'user'];
        if (Schema::hasTable('recurring_expense_occurrences')) {
            $relations[] = 'recurringOccurrence:id,recurring_expense_id,expense_id';
        }
        $expenses = Expense::with($relations);

        $rawWarehouse = $request->get('warehouse_id');
        if ($rawWarehouse !== null && $rawWarehouse !== '' && $rawWarehouse !== 'null' && $rawWarehouse !== 'all') {
            if (in_array((string) $rawWarehouse, ['store_level', 'none'], true)) {
                $expenses->whereNull('warehouse_id');
            } elseif (is_numeric($rawWarehouse) && (int) $rawWarehouse > 0) {
                $expenses->where('warehouse_id', (int) $rawWarehouse);
            }
        }

        $search = $request->filter['search'] ?? '';
        if (!empty($search)) {
            $expenses->where(function ($query) use ($search) {
                $query
                    ->where('title', 'LIKE', "%$search%")
                    ->orWhere('reference_code', 'LIKE', "%$search%")
                    ->orWhereHas('user', function (Builder $q) use ($search) {
                        $q->where(DB::raw("CONCAT(first_name, ' ', last_name)"), 'LIKE', "%$search%");
                    })
                    ->orWhereHas('warehouse', function (Builder $q) use ($search) {
                        $q->where('name', 'LIKE', "%$search%");
                    })
                    ->orWhereHas('expenseCategory', function (Builder $q) use ($search) {
                        $q->where('name', 'LIKE', "%$search%");
                    });
            });
        }
        $this->applyTransactionLifecycleFilter($expenses, $request, 'expenses');
        $expenses = $expenses->paginate($perPage);
        ExpenseResource::usingWithCollection();

        return new ExpenseCollection($expenses);
    }

    public function store(CreateExpenseRequest $request): ExpenseResource
    {
        $input = $request->except(['tenant_id', 'id', 'reference_code']);
        $input['warehouse_id'] = !empty($input['warehouse_id']) ? (int) $input['warehouse_id'] : null;
        $input['user_id'] = !empty($input['user_id']) ? (int) $input['user_id'] : null;

        $expense = $this->expenseRepository->storeExpense($input);

        app(\App\Services\NotificationService::class)->notify([
            'tenant_id' => $expense->tenant_id,
            'category' => \App\Models\SystemNotification::CATEGORY_FINANCE,
            'event_type' => 'expense_created',
            'priority' => \App\Models\SystemNotification::PRIORITY_NORMAL,
            'title' => 'Expense Recorded',
            'message' => sprintf('Expense "%s" (%s) was recorded.', $expense->title ?: ($expense->reference_code ?? '#' . $expense->id), number_format((float) ($expense->amount ?? 0), 2)),
            'action_url' => '/user/expenses',
            'entity_type' => 'expense',
            'entity_id' => $expense->id,
            'required_permission' => 'manage_expenses',
        ]);

        return new ExpenseResource($expense);
    }

    public function show($id): ExpenseResource
    {
        $expense = $this->expenseRepository->find($id);
        if (Schema::hasTable('recurring_expense_occurrences')) {
            $expense->loadMissing('recurringOccurrence:id,recurring_expense_id,expense_id');
        }

        return new ExpenseResource($expense);
    }

    /**
     * @throws ValidatorException
     */
    public function update(UpdateExpenseRequest $request, $id): ExpenseResource
    {
        $existingExpense = Expense::findOrFail($id);
        $input = $request->except(['tenant_id', 'id', 'reference_code']);
        if (array_key_exists('warehouse_id', $input)) {
            $input['warehouse_id'] = !empty($input['warehouse_id']) ? (int) $input['warehouse_id'] : null;
        }
        if (array_key_exists('user_id', $input)) {
            $input['user_id'] = !empty($input['user_id']) ? (int) $input['user_id'] : null;
        }

        /** @var \App\Services\DynamicForm\DynamicFormConfigurationService $configService */
        $configService = app(\App\Services\DynamicForm\DynamicFormConfigurationService::class);
        $input = $configService->preserveHiddenFields(
            'expense',
            $input,
            $existingExpense,
            $request->filled('store_id') ? (int) $request->input('store_id') : null
        );

        $expense = $this->expenseRepository->update($input, $id);

        return new ExpenseResource($expense);
    }

    public function destroy($id): JsonResponse
    {
        return app(\App\Services\Lifecycle\LifecycleOrchestratorService::class)
            ->execute(
                'expense',
                $id,
                \App\Services\Lifecycle\LifecycleAction::HARD_DELETE,
                auth()->user()
            )
            ->toJsonResponse();
    }
}
