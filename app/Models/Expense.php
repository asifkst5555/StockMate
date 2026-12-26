<?php

namespace App\Models;

use App\Traits\HasJsonResourcefulData;
use App\Traits\HasLifecycleState;
use App\Traits\InvalidatesProfitCache;
use App\Traits\Multitenantable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * App\Models\Expense
 *
 * @property int $id
 * @property string $date
 * @property int|null $warehouse_id
 * @property int $expense_category_id
 * @property float $amount
 * @property string|null $details
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \App\Models\ExpenseCategory|null $expenseCategory
 * @property-read \App\Models\Warehouse|null $warehouse
 *
 * @method static \Illuminate\Database\Eloquent\Builder|Expense newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|Expense newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|Expense query()
 * @method static \Illuminate\Database\Eloquent\Builder|Expense whereAmount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Expense whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Expense whereDate($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Expense whereDetails($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Expense whereExpenseCategoryId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Expense whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Expense whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Expense whereWarehouseId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Expense whereReferenceCode($value)
 *
 * @property string|null $reference_code
 * @property string|null $title
 *
 * @method static \Illuminate\Database\Eloquent\Builder|Expense whereTitle($value)
 *
 * @mixin \Eloquent
 */
class Expense extends BaseModel
{
    use HasFactory, HasJsonResourcefulData, BelongsToTenant, Multitenantable, InvalidatesProfitCache, HasLifecycleState;

    protected $table = 'expenses';

    const JSON_API_TYPE = 'expenses';

    protected $fillable = [
        'date',
        'warehouse_id',
        'expense_category_id',
        'amount',
        'reference_code',
        'details',
        'title',
        'user_id',
    ];

    public static $rules = [
        'date' => 'required|date',
        'warehouse_id' => 'nullable|integer|exists:warehouses,id',
        'expense_category_id' => 'required|integer|exists:expense_categories,id',
        'amount' => 'required|numeric|gt:0',
        'title' => 'nullable|string|max:191',
        'user_id' => 'nullable|integer|exists:users,id',
        'details' => 'nullable|string',
    ];

    public $casts = [
        'date' => 'date',
    ];

    public function prepareLinks(): array
    {
        return [
            'self' => route('expenses.show', $this->id),
        ];
    }

    public function prepareAttributes(): array
    {
        $userName = '';
        if ($this->user) {
            $userName = $this->user->first_name . ' ' . $this->user->last_name;
        }

        $fields = [
            'date' => $this->date,
            'warehouse_id' => $this->warehouse_id,
            'expense_category_id' => $this->expense_category_id,
            'amount' => $this->amount,
            'details' => $this->details,
            'reference_code' => $this->reference_code,
            'warehouse_name' => $this->warehouse?->name,
            'is_store_level' => $this->warehouse_id === null,
            'expense_category_name' => $this->expenseCategory?->name,
            'title' => $this->title,
            'user_id' => $this->user_id,
            'user_name' => $userName,
            'lifecycle_state' => $this->lifecycle_state ?? 'posted',
            'reversed_at' => $this->reversed_at ?? null,
            'lifecycle_reason' => $this->lifecycle_reason ?? null,
            'created_at' => $this->created_at,
        ];

        if ($this->relationLoaded('recurringOccurrence') && $this->recurringOccurrence) {
            $fields['is_recurring_generated'] = true;
            $fields['recurring_expense_id'] = (int) $this->recurringOccurrence->recurring_expense_id;
            $fields['recurring_occurrence_id'] = (int) $this->recurringOccurrence->id;
        } else {
            $fields['is_recurring_generated'] = false;
            $fields['recurring_expense_id'] = null;
            $fields['recurring_occurrence_id'] = null;
        }

        return $fields;
    }

    public function recurringOccurrence(): HasOne
    {
        return $this->hasOne(RecurringExpenseOccurrence::class, 'expense_id', 'id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id', 'id');
    }

    public function expenseCategory(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id', 'id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id')->withoutGlobalScope('tenant');
    }

    /**
     * @var string[]
     */
    public static $availableRelations = [
        'warehouse_id' => 'warehouse',
        'expense_category_id' => 'expenseCategory',
    ];
}
