<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreRecurringExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];
        foreach ([
            'warehouse_id',
            'assigned_user_id',
            'store_id',
            'end_date',
            'day_of_week',
            'day_of_month',
            'month_of_year',
            'timezone',
            'description',
            'notes',
        ] as $key) {
            if ($this->has($key) && $this->input($key) === '') {
                $normalized[$key] = null;
            }
        }
        if (! empty($normalized)) {
            $this->merge($normalized);
        }
    }

    public function rules(): array
    {
        return [
            'title' => 'required|string|max:191',
            'expense_category_id' => 'required|integer|min:1',
            'amount' => 'required|numeric|gt:0|max:999999999.99',
            'frequency' => 'required|in:daily,weekly,monthly,yearly',
            'day_of_week' => 'required_if:frequency,weekly|nullable|integer|between:0,6',
            'day_of_month' => 'required_if:frequency,monthly,yearly|nullable|integer|between:1,31',
            'month_of_year' => 'required_if:frequency,yearly|nullable|integer|between:1,12',
            'start_date' => 'required|date_format:Y-m-d',
            'end_date' => 'nullable|date_format:Y-m-d|after_or_equal:start_date',
            'timezone' => 'nullable|string|timezone:all',
            'store_id' => 'nullable|integer|min:1',
            'warehouse_id' => 'nullable|integer|min:1',
            'assigned_user_id' => 'nullable|integer|min:1',
            'description' => 'nullable|string|max:2000',
            'notes' => 'nullable|string|max:2000',
        ];
    }
}
