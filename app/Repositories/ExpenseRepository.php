<?php

namespace App\Repositories;

use App\Models\Expense;
use App\Models\Setting;
use Exception;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Class ExpenseRepository
 */
class ExpenseRepository extends BaseRepository
{
    /**
     * @var array
     */
    protected $fieldSearchable = [
        'date',
        'amount',
        'details',
        'reference_code',
        'created_at',
        'title',
    ];

    public function getAvailableRelations(): array
    {
        return array_values(Expense::$availableRelations);
    }

    /**
     * Return searchable fields
     */
    public function getFieldsSearchable(): array
    {
        return $this->fieldSearchable;
    }

    /**
     * Configure the Model
     **/
    public function model()
    {
        return Expense::class;
    }

    /**
     * @return LengthAwarePaginator|Collection|mixed
     */
    public function storeExpense($input)
    {
        try {
            DB::beginTransaction();
            $safeInput = Arr::only((array) $input, [
                'date',
                'warehouse_id',
                'expense_category_id',
                'amount',
                'details',
                'title',
                'user_id',
            ]);
            $expense = $this->create($safeInput);
            $referenceCode = getSettingValue('expense_code') . '_11' . $expense->id;
            $expense->update(['reference_code' => $referenceCode]);
            DB::commit();

            return $expense;
        } catch (Exception $e) {
            DB::rollBack();
            throw new UnprocessableEntityHttpException($e->getMessage());
        }
    }

    /**
     * Create a normal Expense record from an automated/queued recurring occurrence
     * using explicit tenant scoping (safe without an authenticated HTTP session).
     */
    public function storeGeneratedExpense(array $attributes, string $tenantId): Expense
    {
        return DB::transaction(function () use ($attributes, $tenantId): Expense {
            $prefix = (string) (Setting::withoutGlobalScope('tenant')
                ->where('tenant_id', $tenantId)
                ->where('key', 'expense_code')
                ->value('value') ?: 'EX');

            $expense = new Expense($attributes);
            $expense->tenant_id = $tenantId;
            $expense->save();

            $expense->reference_code = $prefix . '_11' . $expense->id;
            $expense->save();

            return $expense->fresh(['warehouse', 'expenseCategory', 'user']);
        });
    }
}
