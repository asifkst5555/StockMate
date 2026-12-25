<?php

namespace App\Models;

use App\Traits\Multitenantable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

class RecurringExpense extends BaseModel
{
    use HasFactory, BelongsToTenant, Multitenantable;

    public const FREQUENCY_DAILY = 'daily';
    public const FREQUENCY_WEEKLY = 'weekly';
    public const FREQUENCY_MONTHLY = 'monthly';
    public const FREQUENCY_YEARLY = 'yearly';

    public const FREQUENCIES = [
        self::FREQUENCY_DAILY,
        self::FREQUENCY_WEEKLY,
        self::FREQUENCY_MONTHLY,
        self::FREQUENCY_YEARLY,
    ];

    public const STATUS_ACTIVE = 'active';
    public const STATUS_PAUSED = 'paused';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_COMPLETED = 'completed';

    public const STATUSES = [
        self::STATUS_ACTIVE,
        self::STATUS_PAUSED,
        self::STATUS_CANCELLED,
        self::STATUS_COMPLETED,
    ];

    protected $table = 'recurring_expenses';

    protected $fillable = [
        'tenant_id',
        'store_id',
        'warehouse_id',
        'expense_category_id',
        'assigned_user_id',
        'created_by_user_id',
        'updated_by_user_id',
        'title',
        'amount',
        'frequency',
        'day_of_week',
        'day_of_month',
        'month_of_year',
        'timezone',
        'start_date',
        'end_date',
        'next_occurrence_date',
        'last_generated_date',
        'status',
        'description',
        'notes',
        'paused_at',
        'cancelled_at',
        'completed_at',
        'last_error_at',
        'last_error_message',
    ];

    protected $casts = [
        'store_id' => 'integer',
        'warehouse_id' => 'integer',
        'expense_category_id' => 'integer',
        'assigned_user_id' => 'integer',
        'created_by_user_id' => 'integer',
        'updated_by_user_id' => 'integer',
        'amount' => 'decimal:2',
        'day_of_week' => 'integer',
        'day_of_month' => 'integer',
        'month_of_year' => 'integer',
        'start_date' => 'date:Y-m-d',
        'end_date' => 'date:Y-m-d',
        'next_occurrence_date' => 'date:Y-m-d',
        'last_generated_date' => 'date:Y-m-d',
        'paused_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'completed_at' => 'datetime',
        'last_error_at' => 'datetime',
    ];

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'store_id', 'id')->withoutGlobalScope('tenant');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'warehouse_id', 'id');
    }

    public function expenseCategory(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id', 'id');
    }

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id', 'id')->withoutGlobalScope('tenant');
    }

    public function createdByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id', 'id')->withoutGlobalScope('tenant');
    }

    public function updatedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id', 'id')->withoutGlobalScope('tenant');
    }

    public function occurrences(): HasMany
    {
        return $this->hasMany(RecurringExpenseOccurrence::class, 'recurring_expense_id', 'id');
    }
}
