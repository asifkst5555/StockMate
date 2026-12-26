<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\AppBaseController;
use App\Http\Requests\CreateExpenseCategoryRequest;
use App\Http\Requests\UpdateExpenseCategoryRequest;
use App\Http\Resources\ExpenseCategoryCollection;
use App\Http\Resources\ExpenseCategoryResource;
use App\Models\Expense;
use App\Repositories\ExpenseCategoryRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Prettus\Validator\Exceptions\ValidatorException;

/**
 * Class ExpenseCategoryAPIController
 */
class ExpenseCategoryAPIController extends AppBaseController
{
    /** @var ExpenseCategoryRepository */
    private $expenseCategoryRepository;

    public function __construct(ExpenseCategoryRepository $expenseCategoryRepository)
    {
        $this->expenseCategoryRepository = $expenseCategoryRepository;
    }

    public function index(Request $request): ExpenseCategoryCollection
    {
        $perPage = getPageSize($request);
        $this->expenseCategoryRepository->scopeQuery(function ($query) use ($request) {
            $this->applyMasterLifecycleFilter($query, $request, 'expense_categories', 'is_active');

            return $query;
        });
        $expenseCategories = $this->expenseCategoryRepository->paginate($perPage);
        ExpenseCategoryResource::usingWithCollection();

        return new ExpenseCategoryCollection($expenseCategories);
    }

    /**
     * @throws ValidatorException
     */
    public function store(CreateExpenseCategoryRequest $request): ExpenseCategoryResource
    {
        $input = Arr::only($request->validated(), ['name', 'description']);
        $expenseCategory = $this->expenseCategoryRepository->create($input);

        return new ExpenseCategoryResource($expenseCategory);
    }

    public function show($id): ExpenseCategoryResource
    {
        $expenseCategory = $this->expenseCategoryRepository->find($id);

        return new ExpenseCategoryResource($expenseCategory);
    }

    /**
     * @throws ValidatorException
     */
    public function update(UpdateExpenseCategoryRequest $request, $id): ExpenseCategoryResource
    {
        $input = Arr::only($request->validated(), ['name', 'description']);
        $expenseCategory = $this->expenseCategoryRepository->update($input, $id);

        return new ExpenseCategoryResource($expenseCategory);
    }

    public function destroy($id): JsonResponse
    {
        return app(\App\Services\Lifecycle\LifecycleOrchestratorService::class)
            ->execute(
                'expense_category',
                $id,
                \App\Services\Lifecycle\LifecycleAction::HARD_DELETE,
                auth()->user()
            )
            ->toJsonResponse();
    }
}
