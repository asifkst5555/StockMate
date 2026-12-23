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
        $expenses = Expense::with('warehouse', 'expenseCategory', 'user')->has('warehouse');
        if ($request->get('warehouse_id')) {
            $expenses->where('warehouse_id', $request->get('warehouse_id'));
        }
        $search = $request->filter['search'] ?? '';
        if (!empty($search)) {
            $expenses->where(function ($query) use ($search) {
                $query
                    ->where('title', 'LIKE', "%$search%")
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
        $input = $request->all();
        $expense = $this->expenseRepository->storeExpense($input);

        app(\App\Services\NotificationService::class)->notify([
            'tenant_id' => $expense->tenant_id,
            'category' => \App\Models\SystemNotification::CATEGORY_FINANCE,
            'event_type' => 'expense_created',
            'priority' => \App\Models\SystemNotification::PRIORITY_NORMAL,
            'title' => 'Expense Recorded',
            'message' => sprintf('Expense "%s" (%s) was recorded.', $expense->title ?? ($expense->reference_code ?? '#' . $expense->id), number_format((float) ($expense->amount ?? 0), 2)),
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

        return new ExpenseResource($expense);
    }

    /**
     * @throws ValidatorException
     */
    public function update(UpdateExpenseRequest $request, $id): ExpenseResource
    {
        $input = $request->all();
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
